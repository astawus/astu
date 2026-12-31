<?php

namespace Tests\Feature;

use App\Http\Controllers\TimetableController;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\TimetableSession;
use App\Services\TimetableService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class TimetablePdfTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    protected function timetableFixture(): array
    {
        $this->seedAccessControl();

        $school = School::factory()->create([
            'name' => 'Sunrise Academy',
            'code' => 'SUN',
            'address' => '12 Main Street',
            'city' => 'Addis Ababa',
            'telephone' => '+251911000000',
            'official_email' => 'office@sunrise.test',
        ]);
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Hanna',
            'middle_name' => null,
            'last_name' => 'Tesfaye',
            'student_number' => 'TTP-001',
        ]);

        $male = Teacher::factory()->forSchool($school)->create([
            'first_name' => 'Abebe',
            'middle_name' => null,
            'last_name' => 'Kassa',
            'gender' => 'male',
            'marital_status' => null,
        ]);
        $unmarriedFemale = Teacher::factory()->forSchool($school)->create([
            'first_name' => 'Hana',
            'middle_name' => null,
            'last_name' => 'Mekonnen',
            'gender' => 'female',
            'marital_status' => 'unmarried',
        ]);
        $marriedFemale = Teacher::factory()->forSchool($school)->create([
            'first_name' => 'Kalkidan',
            'middle_name' => null,
            'last_name' => 'Bekele',
            'gender' => 'female',
            'marital_status' => 'married',
        ]);

        $classroom = Classroom::query()->create([
            'school_id' => $school->id,
            'name' => 'Room A',
            'capacity' => 40,
        ]);

        TimetableSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'teacher_id' => $male->id,
            'classroom_id' => $classroom->id,
            'day_of_week' => 1,
            'start_time' => '08:00:00',
            'end_time' => '08:45:00',
        ]);
        TimetableSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'teacher_id' => $unmarriedFemale->id,
            'classroom_id' => $classroom->id,
            'day_of_week' => 2,
            'start_time' => '08:00:00',
            'end_time' => '08:45:00',
        ]);
        TimetableSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'teacher_id' => $marriedFemale->id,
            'classroom_id' => $classroom->id,
            'day_of_week' => 3,
            'start_time' => '09:00:00',
            'end_time' => '09:45:00',
        ]);

        $parentUser = $this->userWithRole($school, 'parent');
        $guardian = Guardian::factory()->verified()->create([
            'user_id' => $parentUser->id,
            'phone' => '+251911110001',
        ]);
        $student->guardians()->attach($guardian->id, [
            'relationship' => 'Mother',
            'is_primary' => true,
            'is_emergency' => false,
        ]);

        return [
            'school' => $school,
            'admin' => $admin,
            'parent' => $parentUser,
            'student' => $student,
            'male' => $male,
            'unmarriedFemale' => $unmarriedFemale,
            'marriedFemale' => $marriedFemale,
            ...$structure,
        ];
    }

    public function test_teacher_titles_follow_gender_and_marital_status(): void
    {
        $fixture = $this->timetableFixture();

        $this->assertSame('Mr. Abebe Kassa', $fixture['male']->titledName());
        $this->assertSame('Miss Hana Mekonnen', $fixture['unmarriedFemale']->titledName());
        $this->assertSame('Mrs. Kalkidan Bekele', $fixture['marriedFemale']->titledName());

        $other = Teacher::factory()->forSchool($fixture['school'])->create([
            'first_name' => 'Sam',
            'middle_name' => null,
            'last_name' => 'Riley',
            'gender' => 'other',
        ]);
        $this->assertNull($other->salutation());
        $this->assertSame('Sam Riley', $other->titledName());
    }

    public function test_school_timetable_is_printable_and_downloadable_as_pdf_with_titled_teachers(): void
    {
        $fixture = $this->timetableFixture();
        $sectionId = $fixture['section']->id;

        $this->actingAs($fixture['admin'])
            ->get(route('timetable.index', ['section_id' => $sectionId]))
            ->assertOk()
            ->assertSee('Mr. Abebe Kassa')
            ->assertSee('Miss Hana Mekonnen')
            ->assertSee('Mrs. Kalkidan Bekele')
            ->assertSee(route('timetable.pdf', ['section_id' => $sectionId]), false);

        $pdf = $this->actingAs($fixture['admin'])
            ->get(route('timetable.pdf', ['section_id' => $sectionId]));

        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $this->assertStringContainsString('attachment;', (string) $pdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());

        $sessions = TimetableSession::query()
            ->where('section_id', $sectionId)
            ->with(['subject', 'teacher', 'classroom'])
            ->get();
        $rendered = view('timetable.pdf.timetable', [
            'school' => $fixture['school'],
            'year' => $fixture['year'],
            'section' => $fixture['section'],
            'days' => TimetableController::DAYS,
            'slots' => app(TimetableService::class)->grid($sessions),
            'sessionCount' => $sessions->count(),
            'generatedAt' => now(),
        ])->render();

        $this->assertStringContainsString('Mr. Abebe Kassa', $rendered);
        $this->assertStringContainsString('Miss Hana Mekonnen', $rendered);
        $this->assertStringContainsString('Mrs. Kalkidan Bekele', $rendered);
        $this->assertStringContainsString('Mathematics', $rendered);
        $this->assertStringContainsString('Room A', $rendered);
        $this->assertStringContainsString('Sunrise Academy', $rendered);
    }

    public function test_parent_can_download_child_timetable_pdf_and_tenant_isolation_is_enforced(): void
    {
        $fixture = $this->timetableFixture();

        $this->actingAs($fixture['parent'])
            ->get(route('portal.parent.timetable', $fixture['student']))
            ->assertOk()
            ->assertSee('Mr. Abebe Kassa')
            ->assertSee('Miss Hana Mekonnen')
            ->assertSee('Mrs. Kalkidan Bekele')
            ->assertSee(route('portal.parent.timetable.pdf', $fixture['student']), false);

        $pdf = $this->actingAs($fixture['parent'])
            ->get(route('portal.parent.timetable.pdf', $fixture['student']));

        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());

        $unrelatedStudent = $this->enrolledStudent($fixture['school'], $fixture['year'], $fixture['grade'], $fixture['section']);

        $this->actingAs($fixture['parent'])
            ->get(route('portal.parent.timetable.pdf', $unrelatedStudent))
            ->assertForbidden();

        $this->actingAs($fixture['parent'])
            ->get(route('timetable.pdf', ['section_id' => $fixture['section']->id]))
            ->assertForbidden();

        $otherSchool = School::factory()->create();
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');
        $otherStructure = $this->academicSetup($otherSchool);
        $otherSection = Section::factory()->forGrade($otherStructure['grade'])->create([
            'name' => 'Other',
        ]);

        $this->actingAs($otherAdmin)
            ->get(route('timetable.pdf', ['section_id' => $otherSection->id]))
            ->assertOk();

        $this->actingAs($otherAdmin)
            ->get(route('timetable.pdf', ['section_id' => $fixture['section']->id]))
            ->assertNotFound();
    }
}
