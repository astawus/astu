<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\School;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TimetableSession;
use App\Services\SchoolOnboardingService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class OnboardingAndEmptyStatesTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Complete every setup step the school administrator checklist tracks.
     */
    private function completeSchoolSetup(School $school): void
    {
        $setup = $this->academicSetup($school);
        $teacher = Teacher::factory()->forSchool($school)->create();
        $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);

        $feeType = FeeType::query()->create([
            'school_id' => $school->id,
            'name' => 'Tuition',
            'code' => 'TUIT',
            'category' => 'tuition',
            'is_active' => true,
        ]);

        FeeStructure::query()->create([
            'school_id' => $school->id,
            'fee_type_id' => $feeType->id,
            'academic_year_id' => $setup['year']->id,
            'grade_level_id' => $setup['grade']->id,
            'name' => 'Grade tuition',
            'amount' => 1500,
            'currency' => 'ETB',
            'billing_period' => 'annual',
            'is_active' => true,
        ]);

        TimetableSession::query()->create([
            'school_id' => $school->id,
            'academic_year_id' => $setup['year']->id,
            'section_id' => $setup['section']->id,
            'subject_id' => $setup['subject']->id,
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'start_time' => '08:00:00',
            'end_time' => '08:45:00',
        ]);
    }

    public function test_school_onboarding_checklist_tracks_completion_and_ignores_inactive_records(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $service = app(SchoolOnboardingService::class);

        $otherSchool = School::factory()->create();
        $this->completeSchoolSetup($otherSchool);

        AcademicYear::factory()->create([
            'school_id' => $school->id,
            'name' => '2019/2020',
            'start_date' => '2019-09-01',
            'end_date' => '2020-06-30',
            'is_current' => false,
            'status' => 'active',
        ]);

        $teacher = Teacher::factory()->forSchool($school)->create(['status' => 'inactive']);
        $student = Student::factory()->forSchool($school)->create(['status' => 'inactive']);

        $feeType = FeeType::query()->create([
            'school_id' => $school->id,
            'name' => 'Tuition',
            'code' => 'TUIT',
            'category' => 'tuition',
            'is_active' => true,
        ]);

        $feeStructure = FeeStructure::query()->create([
            'school_id' => $school->id,
            'fee_type_id' => $feeType->id,
            'name' => 'Inactive tuition',
            'amount' => 1500,
            'currency' => 'ETB',
            'billing_period' => 'annual',
            'is_active' => false,
        ]);

        $initial = $service->checklist($school, $admin);

        $this->assertSame([
            'academic_year',
            'academic_structure',
            'subjects',
            'teachers',
            'students',
            'fees',
            'timetable',
        ], array_column($initial['steps'], 'key'));
        $this->assertTrue($initial['visible']);
        $this->assertSame(0, $initial['completed']);
        $this->assertSame(7, $initial['total']);
        $this->assertSame(0, $initial['percent']);
        $this->assertSame(0, $initial['width']);
        $this->assertFalse(collect($initial['steps'])->contains('complete', true));

        $setup = $this->academicSetup($school);
        $teacher->update(['status' => 'active']);
        $student->update(['status' => 'active']);

        $partial = $service->checklist($school, $admin);

        $this->assertTrue($partial['visible']);
        $this->assertSame(5, $partial['completed']);
        $this->assertSame(7, $partial['total']);
        $this->assertSame(71, $partial['percent']);
        $this->assertSame(70, $partial['width']);
        $this->assertFalse(collect($partial['steps'])->firstWhere('key', 'fees')['complete']);
        $this->assertFalse(collect($partial['steps'])->firstWhere('key', 'timetable')['complete']);

        $feeStructure->update(['is_active' => true, 'academic_year_id' => $setup['year']->id]);

        TimetableSession::query()->create([
            'school_id' => $school->id,
            'academic_year_id' => $setup['year']->id,
            'section_id' => $setup['section']->id,
            'subject_id' => $setup['subject']->id,
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'start_time' => '08:00:00',
            'end_time' => '08:45:00',
        ]);

        $complete = $service->checklist($school, $admin);

        $this->assertFalse($complete['visible']);
        $this->assertSame(7, $complete['completed']);
        $this->assertSame(7, $complete['total']);
        $this->assertSame(100, $complete['percent']);
        $this->assertSame(100, $complete['width']);
        $this->assertTrue(collect($complete['steps'])->every(fn (array $step): bool => $step['complete']));
    }

    public function test_school_dashboard_renders_permission_aware_onboarding_checklist_and_hides_it_when_complete(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $finance = $this->userWithRole($school, 'finance_officer');
        $principal = $this->userWithRole($school, 'principal');

        $response = $this->actingAs($admin)
            ->get(route('school.dashboard'))
            ->assertOk()
            ->assertSee('School setup checklist')
            ->assertSee('0 of 7 complete')
            ->assertSee('Set the current academic year')
            ->assertSee('Create grades and sections')
            ->assertSee('Register subjects')
            ->assertSee('Add teachers')
            ->assertSee('Admit students')
            ->assertSee('Configure fee structures')
            ->assertSee('Build the timetable')
            ->assertSee('aria-label="School setup progress"', false)
            ->assertSee('aria-valuenow="0"', false)
            ->assertSee('href="'.route('academic.index').'"', false)
            ->assertSee('href="'.route('teachers.create').'"', false)
            ->assertSee('href="'.route('students.create').'"', false)
            ->assertSee('href="'.route('finance.fees.index').'"', false)
            ->assertSee('href="'.route('timetable.index').'"', false)
            ->assertSee('class="empty-state-illustration" aria-hidden="true"', false)
            ->assertSee('class="empty-illustration-svg"', false);

        $html = (string) $response->getContent();
        $this->assertDoesNotMatchRegularExpression('/\sstyle="/i', $html);
        $this->assertDoesNotMatchRegularExpression('/\son(?:click|submit|change|input|load|error|keyup|keydown)="/i', $html);

        $this->actingAs($finance)
            ->get(route('school.dashboard'))
            ->assertOk()
            ->assertSee('School setup checklist')
            ->assertSee('0 of 1 complete')
            ->assertSee('Configure fee structures')
            ->assertDontSee('Set the current academic year')
            ->assertDontSee('Add teachers')
            ->assertDontSee('Build the timetable');

        $this->actingAs($principal)
            ->get(route('school.dashboard'))
            ->assertOk()
            ->assertDontSee('School setup checklist');

        $this->completeSchoolSetup($school);

        $this->actingAs($admin)
            ->get(route('school.dashboard'))
            ->assertOk()
            ->assertDontSee('School setup checklist');
    }

    public function test_representative_empty_states_render_illustrated_accessible_markup(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        $screens = [
            'students' => [route('students.index'), 'No students match this filter.', 'M40 66c0-10'],
            'invoices' => [route('finance.invoices.index'), 'No invoices match this filter.', 'M34 36h72'],
            'teachers' => [route('teachers.index'), 'No teachers recorded yet.', 'M40 66c0-10'],
        ];

        foreach ($screens as $context => [$url, $message, $variantPath]) {
            $response = $this->actingAs($admin)->get($url)->assertOk()->assertSee($message);

            $html = (string) $response->getContent();

            $this->assertStringContainsString('class="empty-state"', $html, $context.': empty-state wrapper is missing.');
            $this->assertStringContainsString('class="empty-state-illustration" aria-hidden="true"', $html, $context.': illustration wrapper is not hidden.');
            $this->assertStringContainsString('class="empty-illustration-svg"', $html, $context.': SVG illustration is missing.');
            $this->assertStringContainsString($variantPath, $html, $context.': expected illustration variant was not rendered.');
            $this->assertDoesNotMatchRegularExpression('/\sstyle="/i', $html, $context.': empty state contains inline styles.');
        }
    }

    public function test_all_views_use_the_illustrated_empty_state_component_and_every_variant_renders_accessible_svg(): void
    {
        $componentUsages = 0;

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $contents = $file->getContents();
            $componentUsages += preg_match_all('/<x-empty-state\b/', $contents);

            $this->assertDoesNotMatchRegularExpression(
                '/<div class="empty-state">/',
                $contents,
                $file->getPathname().' still contains legacy empty-state markup.'
            );
        }

        $this->assertGreaterThan(100, $componentUsages);

        foreach (['generic', 'students', 'calendar', 'finance', 'exams', 'courses', 'messages', 'platform', 'security', 'library'] as $variant) {
            $html = view('partials.empty-illustration', ['variant' => $variant])->render();

            $this->assertStringContainsString('<svg class="empty-illustration-svg"', $html, $variant.' illustration is missing.');
            $this->assertStringContainsString('aria-hidden="true"', $html, $variant.' illustration is not hidden from assistive technology.');
            $this->assertStringContainsString('focusable="false"', $html, $variant.' illustration can receive keyboard focus.');
            $this->assertStringNotContainsString('style=', $html, $variant.' illustration contains inline styles.');
        }
    }
}
