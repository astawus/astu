<?php

namespace Tests\Feature;

use App\Models\GradingRule;
use App\Models\GradingScale;
use App\Models\NotificationTemplate;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_administrator_registers_a_school_with_defaults_and_admin_account(): void
    {
        $this->seedAccessControl();
        $platformAdmin = $this->platformAdmin();

        $response = $this->actingAs($platformAdmin)->post(route('platform.schools.store'), [
            'name' => 'Bole Secondary School',
            'code' => 'BSS-01',
            'type' => 'secondary',
            'region' => 'Addis Ababa',
            'city' => 'Addis Ababa',
            'address' => 'Bole sub-city, Woreda 03',
            'admin_name' => 'Almaz Bekele',
            'admin_email' => 'almaz@example.test',
            'admin_phone' => '+251911000111',
        ]);

        $school = School::query()->where('code', 'BSS-01')->firstOrFail();

        $response->assertRedirect(route('platform.schools.show', $school));

        $this->assertSame('active', $school->status);
        $this->assertSame(500.0, (float) $school->setting('lms_access_fee'));
        $this->assertSame(50.0, (float) $school->setting('promotion_min_average'));
        $this->assertSame(75.0, (float) $school->setting('promotion_min_attendance'));
        $this->assertTrue((bool) $school->setting('attendance_absence_alert'));

        $admin = User::query()->where('email', 'almaz@example.test')->firstOrFail();
        $this->assertSame($school->id, $admin->school_id);
        $this->assertTrue($admin->hasRole('school_admin'));
        $this->assertTrue($admin->must_change_password);

        $this->assertSame(6, GradingScale::query()->where('school_id', $school->id)->firstOrFail()->rules()->count());
        $this->assertSame(6, GradingRule::query()->count());

        $this->assertTrue(NotificationTemplate::query()
            ->where('school_id', $school->id)
            ->where('slug', 'attendance_absence')
            ->where('channel', 'sms')
            ->exists());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'school.registered',
            'school_id' => $school->id,
        ]);
    }

    public function test_school_admin_cannot_register_another_school(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $schoolAdmin = $this->userWithRole($school, 'school_admin');

        $this->actingAs($schoolAdmin)
            ->post(route('platform.schools.store'), [
                'name' => 'Unauthorised School',
                'code' => 'UNAUTH-1',
                'type' => 'secondary',
                'admin_name' => 'Someone Else',
                'admin_email' => 'someone@example.test',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('schools', ['code' => 'UNAUTH-1']);
    }

    public function test_school_code_must_be_unique(): void
    {
        $this->seedAccessControl();
        $platformAdmin = $this->platformAdmin();

        School::factory()->create(['code' => 'DUP-1']);

        $this->actingAs($platformAdmin)
            ->post(route('platform.schools.store'), [
                'name' => 'Duplicate Code School',
                'code' => 'DUP-1',
                'type' => 'secondary',
                'admin_name' => 'Test Admin',
                'admin_email' => 'unique@example.test',
            ])
            ->assertSessionHasErrors('code');
    }
}
