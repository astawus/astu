<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\School;
use App\Services\StudentNumberGenerator;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SettingsAndRateLimitTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    protected function schoolPayload(School $school, array $overrides = []): array
    {
        return array_merge([
            'name' => $school->name,
            'address' => $school->address ?: 'Bole Road',
            'city' => $school->city,
            'region' => $school->region,
            'promotion_min_average' => 50,
            'promotion_min_attendance' => 80,
            'lms_access_fee' => 500,
            'currency' => 'ETB',
            'student_number_format' => StudentNumberGenerator::DEFAULT_FORMAT,
        ], $overrides);
    }

    public function test_student_number_format_is_validated_used_and_locked_after_issuance(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'SPS']);
        $admin = $this->userWithRole($school, 'school_admin');

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Student number format')
            ->assertSee('{CODE}-{YEAR}-{SEQ:4}')
            ->assertSee('SPS-'.date('Y').'-0001');

        // A format without a sequence placeholder would collide.
        $this->actingAs($admin)
            ->post(route('settings.school.update'), $this->schoolPayload($school, [
                'student_number_format' => 'STU-{YEAR}',
            ]))
            ->assertSessionHasErrors('student_number_format');

        // Unknown placeholders are rejected.
        $this->actingAs($admin)
            ->post(route('settings.school.update'), $this->schoolPayload($school, [
                'student_number_format' => '{FOO}-{SEQ:3}',
            ]))
            ->assertSessionHasErrors('student_number_format');

        // Sequence padding outside 1..10 is rejected.
        $this->actingAs($admin)
            ->post(route('settings.school.update'), $this->schoolPayload($school, [
                'student_number_format' => 'STU-{SEQ:20}',
            ]))
            ->assertSessionHasErrors('student_number_format');

        $this->assertSame(
            StudentNumberGenerator::DEFAULT_FORMAT,
            $school->fresh()->setting('student_number_format')
        );

        // A valid format is normalised to upper case and persisted before issuance.
        $this->actingAs($admin)
            ->post(route('settings.school.update'), $this->schoolPayload($school, [
                'student_number_format' => 'stu/{code}/{seq:5}',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $school->refresh();
        $this->assertSame('STU/{CODE}/{SEQ:5}', $school->setting('student_number_format'));
        $this->assertTrue(AuditLog::query()->where('action', 'settings.school_updated')->exists());

        $number = app(StudentNumberGenerator::class)->next($school);
        $this->assertSame('STU/SPS/00001', $number);

        // Once a number has been issued the format is locked in the UI and on submit.
        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Locked: student numbers have already been issued');

        $this->actingAs($admin)
            ->post(route('settings.school.update'), $this->schoolPayload($school, [
                'student_number_format' => 'NEW-{SEQ:3}',
            ]))
            ->assertSessionHasErrors('student_number_format');

        $this->assertSame('STU/{CODE}/{SEQ:5}', $school->fresh()->setting('student_number_format'));

        // Re-saving other settings while keeping the locked format is allowed.
        $this->actingAs($admin)
            ->post(route('settings.school.update'), $this->schoolPayload($school, [
                'name' => 'Renamed School',
                'student_number_format' => 'STU/{CODE}/{SEQ:5}',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Renamed School', $school->fresh()->name);
        $this->assertSame('STU/{CODE}/{SEQ:5}', $school->fresh()->setting('student_number_format'));

        // The next generated number continues the sequence with the locked format.
        $this->assertSame('STU/SPS/00002', app(StudentNumberGenerator::class)->next($school->fresh()));
    }

    public function test_heavy_endpoints_are_rate_limited_per_user(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($admin)
                ->get(route('analytics.index'))
                ->assertOk();
        }

        $this->actingAs($admin)
            ->get(route('analytics.index'))
            ->assertStatus(429);

        // A different user has an independent bucket.
        $otherAdmin = $this->userWithRole($school, 'principal');
        $this->actingAs($otherAdmin)
            ->get(route('analytics.index'))
            ->assertOk();

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($admin)
                ->get(route('students.export'))
                ->assertOk();
        }

        $this->actingAs($admin)
            ->get(route('students.export'))
            ->assertStatus(429);
    }
}
