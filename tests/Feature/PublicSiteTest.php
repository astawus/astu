<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_home_page_lists_only_active_schools(): void
    {
        $active = School::factory()->create(['name' => 'Alpha Secondary School']);
        School::factory()->inactive()->create(['name' => 'Beta Hidden School']);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('Alpha Secondary School')
            ->assertDontSee('Beta Hidden School');
    }

    public function test_public_school_page_is_visible_for_active_schools_only(): void
    {
        $active = School::factory()->create(['name' => 'Visible School']);
        $inactive = School::factory()->inactive()->create();

        $this->get(route('public.school', $active))
            ->assertOk()
            ->assertSee('Visible School');

        $this->get(route('public.school', $inactive))->assertNotFound();
    }

    public function test_certificate_verification_reports_valid_and_invalid_numbers(): void
    {
        $school = School::factory()->create(['name' => 'Verify Academy']);
        $student = Student::factory()->forSchool($school)->create(['first_name' => 'Meron']);

        Certificate::query()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'type' => 'transcript',
            'title' => 'Academic Transcript',
            'verification_number' => 'VER-2026-0001',
            'issued_at' => now(),
        ]);

        $this->get(route('public.verify', 'VER-2026-0001'))
            ->assertOk()
            ->assertSee('VER-2026-0001')
            ->assertSee('Meron')
            ->assertSee('Verify Academy')
            ->assertSee('Certificate verified');

        $this->get(route('public.verify', 'VER-UNKNOWN'))
            ->assertOk()
            ->assertSee('VER-UNKNOWN')
            ->assertSee('Certificate not found')
            ->assertDontSee('Verify Academy');
    }
}
