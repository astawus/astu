<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\StudentRosterService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class StudentRosterTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rosterFixture(): array
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Roster Academy']);
        $otherSchool = School::factory()->create(['name' => 'Foreign Academy']);
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $year = $structure['year'];
        $year->update([
            'name' => '2026/2027',
            'is_current' => true,
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
        ]);

        $grade = $structure['grade'];
        $sectionA = $structure['section'];
        $sectionA->update(['name' => 'A']);
        $sectionB = Section::factory()->forGrade($grade)->create([
            'school_id' => $school->id,
            'name' => 'B',
        ]);
        $subjectMath = $structure['subject'];
        $subjectCivics = Subject::factory()->create([
            'school_id' => $school->id,
            'grade_level_id' => null,
            'name' => 'Civics',
            'code' => 'CIV-ROSTER',
        ]);

        $grade10 = GradeLevel::factory()->grade(10)->create(['school_id' => $school->id]);
        $section10 = Section::factory()->forGrade($grade10)->create([
            'school_id' => $school->id,
            'name' => 'A',
        ]);
        $subjectPhysics = Subject::factory()->forGrade($grade10)->create([
            'school_id' => $school->id,
            'name' => 'Physics',
            'code' => 'PHY-ROSTER',
        ]);

        $teacherMale = Teacher::factory()->forSchool($school)->create([
            'first_name' => 'Dawit',
            'middle_name' => null,
            'last_name' => 'Alemu',
            'gender' => 'male',
            'marital_status' => 'married',
        ]);
        $teacherMiss = Teacher::factory()->forSchool($school)->create([
            'first_name' => 'Hana',
            'middle_name' => null,
            'last_name' => 'Bekele',
            'gender' => 'female',
            'marital_status' => 'unmarried',
        ]);
        $teacherMrs = Teacher::factory()->forSchool($school)->create([
            'first_name' => 'Selam',
            'middle_name' => null,
            'last_name' => 'Girma',
            'gender' => 'female',
            'marital_status' => 'married',
        ]);

        $sectionA->update(['class_teacher_id' => $teacherMale->id]);
        $sectionB->update(['class_teacher_id' => $teacherMiss->id]);
        $section10->update(['class_teacher_id' => $teacherMrs->id]);

        $previousYear = AcademicYear::factory()->create([
            'school_id' => $school->id,
            'name' => '2024/2025',
            'start_date' => '2024-09-01',
            'end_date' => '2025-06-30',
            'is_current' => false,
            'status' => 'active',
        ]);

        $hanna = $this->enrolledStudent($school, $year, $grade, $sectionA, [
            'first_name' => 'Hanna',
            'middle_name' => 'Meron',
            'last_name' => 'Tesfaye',
            'student_number' => 'RST-001',
            'registration_number' => 'REG-A-001',
            'gender' => 'female',
            'status' => 'active',
            'photo_path' => 'students/photos/hanna.jpg',
        ]);
        Storage::disk('local')->put('students/photos/hanna.jpg', 'fake-image-bytes');
        $hanna->activeEnrollment?->update(['roll_number' => '09A-01']);
        $guardianHanna = Guardian::factory()->create([
            'full_name' => 'Guardian Hanna',
            'phone' => '+251911000001',
        ]);
        $hanna->guardians()->attach($guardianHanna->id, ['relationship' => 'mother', 'is_primary' => true]);

        $bekele = $this->enrolledStudent($school, $year, $grade, $sectionB, [
            'first_name' => 'Bekele',
            'middle_name' => null,
            'last_name' => 'Kebede',
            'student_number' => 'RST-002',
            'registration_number' => null,
            'gender' => 'male',
            'status' => 'active',
        ]);
        $bekele->activeEnrollment?->update(['roll_number' => '09B-01']);
        $guardianBekele = Guardian::factory()->create([
            'full_name' => 'Guardian Bekele',
            'phone' => '+251911000002',
        ]);
        $bekele->guardians()->attach($guardianBekele->id, ['relationship' => 'father', 'is_primary' => true]);

        $sara = $this->enrolledStudent($school, $year, $grade10, $section10, [
            'first_name' => 'Sara',
            'middle_name' => null,
            'last_name' => 'Lemma',
            'student_number' => 'RST-010',
            'registration_number' => 'REG-A-010',
            'gender' => 'female',
            'status' => 'active',
        ]);
        $guardianSara = Guardian::factory()->create([
            'full_name' => 'Guardian Sara',
            'phone' => '+251911000010',
        ]);
        $sara->guardians()->attach($guardianSara->id, ['relationship' => 'mother', 'is_primary' => true]);

        $dawit = $this->enrolledStudent($school, $year, $grade, $sectionA, [
            'first_name' => 'Dawit',
            'middle_name' => null,
            'last_name' => 'Hailu',
            'student_number' => 'RST-003',
            'registration_number' => 'REG-A-003',
            'gender' => 'male',
            'status' => 'transferred',
        ]);
        $dawit->activeEnrollment?->update([
            'status' => 'transferred',
            'left_on' => '2026-12-01',
        ]);
        $guardianDawit = Guardian::factory()->create([
            'full_name' => 'Guardian Dawit',
            'phone' => '+251911000003',
        ]);
        $dawit->guardians()->attach($guardianDawit->id, ['relationship' => 'father', 'is_primary' => true]);

        $yonas = $this->enrolledStudent($school, $previousYear, $grade, $sectionA, [
            'first_name' => 'Yonas',
            'middle_name' => null,
            'last_name' => 'Abebe',
            'student_number' => 'RST-004',
            'registration_number' => null,
            'gender' => 'male',
            'status' => 'archived',
            'photo_path' => 'students/photos/yonas.jpg',
        ]);
        Storage::disk('local')->put('students/photos/yonas.jpg', 'archived-image-bytes');
        $yonas->activeEnrollment?->update([
            'status' => 'completed',
            'left_on' => '2025-06-30',
        ]);
        $guardianYonas = Guardian::factory()->create([
            'full_name' => 'Guardian Yonas',
            'phone' => '+251911000004',
        ]);
        $yonas->guardians()->attach($guardianYonas->id, ['relationship' => 'mother', 'is_primary' => true]);
        $yonas->delete();
        $yonas = Student::withoutGlobalScopes()->withTrashed()->findOrFail($yonas->id);

        $mimi = $this->enrolledStudent($school, $previousYear, $grade, $sectionA, [
            'first_name' => 'Mimi',
            'middle_name' => null,
            'last_name' => 'Zewde',
            'student_number' => 'RST-005',
            'registration_number' => 'REG-A-005',
            'gender' => 'female',
            'status' => 'graduated',
        ]);
        $mimi->activeEnrollment?->update([
            'status' => 'completed',
            'left_on' => '2025-06-30',
        ]);

        $otherStructure = $this->academicSetup($otherSchool);
        $otherTeacher = Teacher::factory()->forSchool($otherSchool)->create([
            'first_name' => 'Foreign',
            'last_name' => 'Teacher',
        ]);
        $otherStudent = $this->enrolledStudent(
            $otherSchool,
            $otherStructure['year'],
            $otherStructure['grade'],
            $otherStructure['section'],
            [
                'first_name' => 'Cross',
                'middle_name' => null,
                'last_name' => 'Schoolchild',
                'student_number' => 'OTH-001',
                'registration_number' => 'OTH-REG-001',
                'gender' => 'male',
                'status' => 'active',
                'photo_path' => 'students/photos/cross.jpg',
            ],
        );
        Storage::disk('local')->put('students/photos/cross.jpg', 'foreign-image-bytes');

        return [
            'school' => $school,
            'otherSchool' => $otherSchool,
            'admin' => $admin,
            'year' => $year,
            'previousYear' => $previousYear,
            'term' => $structure['term'],
            'grade' => $grade,
            'grade10' => $grade10,
            'sectionA' => $sectionA,
            'sectionB' => $sectionB,
            'section10' => $section10,
            'subjectMath' => $subjectMath,
            'subjectCivics' => $subjectCivics,
            'subjectPhysics' => $subjectPhysics,
            'teacherMale' => $teacherMale,
            'teacherMiss' => $teacherMiss,
            'teacherMrs' => $teacherMrs,
            'hanna' => $hanna->fresh(),
            'bekele' => $bekele->fresh(),
            'sara' => $sara->fresh(),
            'dawit' => $dawit->fresh(),
            'yonas' => $yonas,
            'mimi' => $mimi->fresh(),
            'otherStructure' => $otherStructure,
            'otherTeacher' => $otherTeacher,
            'otherStudent' => $otherStudent,
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function zipEntries(string $contents): array
    {
        $path = tempnam(sys_get_temp_dir(), 'student_roster_test_');
        $this->assertNotFalse($path);
        file_put_contents($path, $contents);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'The export is not a readable ZIP/XLSX archive.');

        $entries = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            $entries[$name] = $zip->getFromIndex($index);
        }

        $zip->close();
        @unlink($path);

        return $entries;
    }

    /**
     * @return list<list<string>>
     */
    protected function parseCsv(TestResponse $response): array
    {
        $contents = trim($response->streamedContent());
        if ($contents === '') {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', $contents) ?: [];

        return array_map(fn (string $line) => str_getcsv($line), array_values($lines));
    }

    public function test_master_roster_defaults_to_current_year_with_required_columns_and_export_links(): void
    {
        $fixture = $this->rosterFixture();

        $response = $this->actingAs($fixture['admin'])->get(route('students.roster'));

        $response->assertOk()
            ->assertSee('Roster Academy student master register')
            ->assertSee('Print roster')
            ->assertSee('Export CSV')
            ->assertSee('Export Excel')
            ->assertSee('Export PDF')
            ->assertSee('Photograph')
            ->assertSee('Student ID')
            ->assertSee('Registration no.')
            ->assertSee('Full name')
            ->assertSee('Gender')
            ->assertSee('Grade')
            ->assertSee('Section')
            ->assertSee('Guardian telephone')
            ->assertSee('Academic status')
            ->assertSee('Hanna Meron Tesfaye')
            ->assertSee('REG-A-001')
            ->assertSee('+251911000001')
            ->assertSee('Bekele Kebede')
            ->assertSee('RST-002')
            ->assertSee('Sara Lemma')
            ->assertSee('REG-A-010')
            ->assertSee('Dawit Hailu')
            ->assertSee('09A-01')
            ->assertSee('Academic year: 2026/2027')
            ->assertSee('for="rosterAcademicYear"', false)
            ->assertSee('for="rosterGrade"', false)
            ->assertSee('for="rosterSection"', false)
            ->assertSee('for="rosterSubject"', false)
            ->assertSee('for="rosterClassTeacher"', false)
            ->assertSee('for="rosterGender"', false)
            ->assertSee('for="rosterEnrollmentStatus"', false)
            ->assertSee('for="rosterStudentStatus"', false)
            ->assertSee('for="rosterSearch"', false)
            ->assertSee('students/roster/export', false)
            ->assertSee('format=csv', false)
            ->assertSee('format=xlsx', false)
            ->assertSee('format=pdf', false)
            ->assertSee('academic_year_id='.$fixture['year']->id, false)
            ->assertSee('data-print', false)
            ->assertDontSee('Mimi Zewde')
            ->assertDontSee('Yonas Abebe')
            ->assertDontSee('Cross Schoolchild');

        $this->actingAs($fixture['admin'])
            ->get(route('students.index'))
            ->assertOk()
            ->assertSee(route('students.roster'), false)
            ->assertSee('Master roster');
    }

    public function test_roster_filters_by_year_grade_section_subject_and_class_teacher_with_honorifics(): void
    {
        $fixture = $this->rosterFixture();
        $admin = $fixture['admin'];

        $this->actingAs($admin)
            ->get(route('students.roster', ['academic_year_id' => $fixture['previousYear']->id]))
            ->assertOk()
            ->assertSee('Mimi Zewde')
            ->assertSee('Yonas Abebe')
            ->assertSee('Academic year: 2024/2025')
            ->assertDontSee('Hanna Meron Tesfaye')
            ->assertDontSee('Sara Lemma');

        $this->actingAs($admin)
            ->get(route('students.roster', ['grade_level_id' => $fixture['grade10']->id]))
            ->assertOk()
            ->assertSee('Sara Lemma')
            ->assertSee('Grade: Grade 10')
            ->assertDontSee('Hanna Meron Tesfaye')
            ->assertDontSee('Bekele Kebede')
            ->assertDontSee('Dawit Hailu');

        $this->actingAs($admin)
            ->get(route('students.roster', ['section_id' => $fixture['sectionB']->id]))
            ->assertOk()
            ->assertSee('Bekele Kebede')
            ->assertSee('Section: Grade 9 B')
            ->assertDontSee('Hanna Meron Tesfaye')
            ->assertDontSee('Sara Lemma')
            ->assertDontSee('Dawit Hailu');

        // Grade-specific subject filter limits the roster to that subject's grade.
        $this->actingAs($admin)
            ->get(route('students.roster', ['subject_id' => $fixture['subjectPhysics']->id]))
            ->assertOk()
            ->assertSee('Sara Lemma')
            ->assertSee('Subject: Physics')
            ->assertDontSee('Hanna Meron Tesfaye')
            ->assertDontSee('Bekele Kebede')
            ->assertDontSee('Dawit Hailu');

        $this->actingAs($admin)
            ->get(route('students.roster', ['subject_id' => $fixture['subjectMath']->id]))
            ->assertOk()
            ->assertSee('Hanna Meron Tesfaye')
            ->assertSee('Bekele Kebede')
            ->assertSee('Dawit Hailu')
            ->assertDontSee('Sara Lemma');

        // A school-wide subject without a grade does not narrow the roster.
        $this->actingAs($admin)
            ->get(route('students.roster', ['subject_id' => $fixture['subjectCivics']->id]))
            ->assertOk()
            ->assertSee('Hanna Meron Tesfaye')
            ->assertSee('Bekele Kebede')
            ->assertSee('Sara Lemma')
            ->assertDontSee('Cross Schoolchild');

        $this->actingAs($admin)
            ->get(route('students.roster', ['class_teacher_id' => $fixture['teacherMale']->id]))
            ->assertOk()
            ->assertSee('Hanna Meron Tesfaye')
            ->assertSee('Dawit Hailu')
            ->assertSee('Class teacher: Mr. Dawit Alemu')
            ->assertDontSee('Bekele Kebede')
            ->assertDontSee('Sara Lemma');

        $this->actingAs($admin)
            ->get(route('students.roster', ['class_teacher_id' => $fixture['teacherMiss']->id]))
            ->assertOk()
            ->assertSee('Bekele Kebede')
            ->assertSee('Class teacher: Miss Hana Bekele')
            ->assertDontSee('Hanna Meron Tesfaye');

        $this->actingAs($admin)
            ->get(route('students.roster', ['class_teacher_id' => $fixture['teacherMrs']->id]))
            ->assertOk()
            ->assertSee('Sara Lemma')
            ->assertSee('Class teacher: Mrs. Selam Girma')
            ->assertDontSee('Hanna Meron Tesfaye');

        $combined = [
            'academic_year_id' => $fixture['year']->id,
            'grade_level_id' => $fixture['grade']->id,
            'section_id' => $fixture['sectionA']->id,
            'subject_id' => $fixture['subjectMath']->id,
            'class_teacher_id' => $fixture['teacherMale']->id,
            'gender' => 'female',
            'enrollment_status' => 'active',
            'student_status' => 'active',
            'q' => 'Hanna',
        ];

        $combinedResponse = $this->actingAs($admin)->get(route('students.roster', $combined));

        $combinedResponse->assertOk()
            ->assertSee('Hanna Meron Tesfaye')
            ->assertSee('Academic year: 2026/2027')
            ->assertSee('Grade: Grade 9')
            ->assertSee('Section: Grade 9 A')
            ->assertSee('Subject: Mathematics')
            ->assertSee('Class teacher: Mr. Dawit Alemu')
            ->assertSee('Gender: Female')
            ->assertSee('Enrollment status: Active')
            ->assertSee('Student status: Active')
            ->assertSee('Search: Hanna')
            ->assertDontSee('Bekele Kebede');

        foreach ($combined as $key => $value) {
            $combinedResponse->assertSee($key.'='.$value, false);
        }
    }

    public function test_roster_filters_by_gender_statuses_and_includes_historical_archived_students(): void
    {
        $fixture = $this->rosterFixture();
        $admin = $fixture['admin'];

        $this->actingAs($admin)
            ->get(route('students.roster', ['gender' => 'female']))
            ->assertOk()
            ->assertSee('Hanna Meron Tesfaye')
            ->assertSee('Sara Lemma')
            ->assertSee('Gender: Female')
            ->assertDontSee('Bekele Kebede')
            ->assertDontSee('Dawit Hailu');

        $this->actingAs($admin)
            ->get(route('students.roster', ['enrollment_status' => 'transferred']))
            ->assertOk()
            ->assertSee('Dawit Hailu')
            ->assertSee('Enrollment status: Transferred')
            ->assertDontSee('Hanna Meron Tesfaye')
            ->assertDontSee('Bekele Kebede')
            ->assertDontSee('Sara Lemma');

        $this->actingAs($admin)
            ->get(route('students.roster', ['enrollment_status' => 'active']))
            ->assertOk()
            ->assertSee('Hanna Meron Tesfaye')
            ->assertSee('Bekele Kebede')
            ->assertSee('Sara Lemma')
            ->assertDontSee('Dawit Hailu');

        $this->actingAs($admin)
            ->get(route('students.roster', ['student_status' => 'active']))
            ->assertOk()
            ->assertSee('Hanna Meron Tesfaye')
            ->assertSee('Bekele Kebede')
            ->assertSee('Sara Lemma')
            ->assertDontSee('Dawit Hailu');

        $this->actingAs($admin)
            ->get(route('students.roster', ['student_status' => 'transferred']))
            ->assertOk()
            ->assertSee('Dawit Hailu')
            ->assertDontSee('Hanna Meron Tesfaye');

        // Archived students remain available in historical rosters, including soft-deleted records.
        $historical = $this->actingAs($admin)->get(route('students.roster', [
            'academic_year_id' => $fixture['previousYear']->id,
        ]));

        $historical->assertOk()
            ->assertSee('Mimi Zewde')
            ->assertSee('Yonas Abebe')
            ->assertSee('+251911000004')
            ->assertDontSee('href="'.route('students.show', $fixture['yonas']).'"', false)
            ->assertSee('href="'.route('students.show', $fixture['mimi']).'"', false);

        $this->actingAs($admin)
            ->get(route('students.roster', [
                'academic_year_id' => $fixture['previousYear']->id,
                'student_status' => 'archived',
            ]))
            ->assertOk()
            ->assertSee('Yonas Abebe')
            ->assertSee('Student status: Archived')
            ->assertDontSee('Mimi Zewde');

        $this->actingAs($admin)
            ->get(route('students.roster', [
                'academic_year_id' => $fixture['previousYear']->id,
                'student_status' => 'graduated',
            ]))
            ->assertOk()
            ->assertSee('Mimi Zewde')
            ->assertDontSee('Yonas Abebe');

        $this->actingAs($admin)
            ->get(route('students.roster', [
                'academic_year_id' => $fixture['previousYear']->id,
                'student_status' => 'active',
            ]))
            ->assertOk()
            ->assertSee('No students match the selected roster filters for this academic year.')
            ->assertDontSee('Mimi Zewde')
            ->assertDontSee('Yonas Abebe');

        $service = app(StudentRosterService::class);
        $currentRows = $service->rows($service->resolveFilters([], $fixture['school']->id), $fixture['school']->id)
            ->keyBy('student_number');

        $this->assertSame('REG-A-001', $currentRows['RST-001']['registration_number']);
        $this->assertSame('REG-A-001', $currentRows['RST-001']['registration_number_raw']);
        $this->assertSame('RST-002', $currentRows['RST-002']['registration_number']);
        $this->assertNull($currentRows['RST-002']['registration_number_raw']);
        $this->assertTrue($currentRows['RST-001']['has_photo']);
        $this->assertFalse($currentRows['RST-002']['has_photo']);
        $this->assertSame('+251911000001', $currentRows['RST-001']['guardian_telephone']);
        $this->assertSame('Grade 9', $currentRows['RST-001']['grade']);
        $this->assertSame('A', $currentRows['RST-001']['section']);
        $this->assertSame('Active', $currentRows['RST-001']['academic_status_label']);

        $historicalRows = $service->rows(
            $service->resolveFilters(['academic_year_id' => $fixture['previousYear']->id], $fixture['school']->id),
            $fixture['school']->id,
        )->keyBy('student_number');

        $this->assertTrue($historicalRows['RST-004']['is_trashed']);
        $this->assertSame('RST-004', $historicalRows['RST-004']['registration_number']);
        $this->assertNull($historicalRows['RST-004']['registration_number_raw']);
        $this->assertSame('Archived', $historicalRows['RST-004']['academic_status_label']);
        $this->assertSame('Completed', $historicalRows['RST-004']['enrollment_status_label']);
        $this->assertTrue($historicalRows['RST-004']['has_photo']);
        $this->assertSame('2024/2025', $historicalRows['RST-004']['academic_year']);
        $this->assertFalse($historicalRows['RST-005']['is_trashed']);
        $this->assertSame('Graduated', $historicalRows['RST-005']['academic_status_label']);
    }

    public function test_roster_search_matches_names_registration_numbers_ids_and_guardians(): void
    {
        $fixture = $this->rosterFixture();
        $admin = $fixture['admin'];

        $cases = [
            'Hanna' => 'Hanna Meron Tesfaye',
            'Meron' => 'Hanna Meron Tesfaye',
            'REG-A-010' => 'Sara Lemma',
            'RST-002' => 'Bekele Kebede',
            '+251911000001' => 'Hanna Meron Tesfaye',
            'Guardian Bekele' => 'Bekele Kebede',
        ];

        foreach ($cases as $search => $expected) {
            $response = $this->actingAs($admin)->get(route('students.roster', ['q' => $search]));

            $response->assertOk()
                ->assertSee($expected)
                ->assertSee('Search: '.$search);

            if ($expected !== 'Hanna Meron Tesfaye') {
                $response->assertDontSee('Hanna Meron Tesfaye');
            }
            if ($expected !== 'Bekele Kebede') {
                $response->assertDontSee('Bekele Kebede');
            }
            if ($expected !== 'Sara Lemma') {
                $response->assertDontSee('Sara Lemma');
            }
        }

        $this->actingAs($admin)
            ->get(route('students.roster', [
                'academic_year_id' => $fixture['previousYear']->id,
                'q' => 'Yonas',
            ]))
            ->assertOk()
            ->assertSee('Yonas Abebe')
            ->assertDontSee('Mimi Zewde');

        $this->actingAs($admin)
            ->get(route('students.roster', ['q' => 'Schoolchild']))
            ->assertOk()
            ->assertSee('No students match the selected roster filters for this academic year.')
            ->assertDontSee('Cross Schoolchild');

        $this->actingAs($admin)
            ->get(route('students.roster', [
                'academic_year_id' => $fixture['year']->id,
                'section_id' => $fixture['sectionB']->id,
                'gender' => 'female',
            ]))
            ->assertOk()
            ->assertSee('No students match the selected roster filters for this academic year.')
            ->assertDontSee('Bekele Kebede');
    }

    public function test_roster_rejects_invalid_and_foreign_filters_and_enforces_permissions_and_tenant_scope(): void
    {
        $fixture = $this->rosterFixture();
        $admin = $fixture['admin'];
        $school = $fixture['school'];
        $otherSchool = $fixture['otherSchool'];
        $otherStructure = $fixture['otherStructure'];

        $foreign = [
            'academic_year_id' => $otherStructure['year']->id,
            'grade_level_id' => $otherStructure['grade']->id,
            'section_id' => $otherStructure['section']->id,
            'subject_id' => $otherStructure['subject']->id,
            'class_teacher_id' => $fixture['otherTeacher']->id,
        ];

        foreach ($foreign as $key => $value) {
            $this->actingAs($admin)
                ->get(route('students.roster', [$key => $value]))
                ->assertNotFound();

            $this->actingAs($admin)
                ->get(route('students.roster.export', [$key => $value, 'format' => 'csv']))
                ->assertNotFound();

            $this->actingAs($admin)
                ->get(route('students.roster', [$key => '999999']))
                ->assertNotFound();
        }

        $this->actingAs($admin)
            ->get(route('students.roster', ['academic_year_id' => 'not-a-number']))
            ->assertNotFound();

        foreach ([
            ['gender' => 'unsupported'],
            ['enrollment_status' => 'pending'],
            ['student_status' => 'expelled'],
        ] as $invalidStatus) {
            $this->actingAs($admin)
                ->get(route('students.roster', $invalidStatus))
                ->assertNotFound();

            $this->actingAs($admin)
                ->get(route('students.roster.export', $invalidStatus + ['format' => 'csv']))
                ->assertNotFound();
        }

        $this->actingAs($admin)
            ->get(route('students.roster.export', ['format' => 'docx']))
            ->assertNotFound();

        $teacher = $this->userWithRole($school, 'teacher');
        $librarian = $this->userWithRole($school, 'librarian');
        $parent = $this->userWithRole($school, 'parent');
        $studentUser = $this->userWithRole($school, 'student');

        $this->actingAs($teacher)->get(route('students.roster'))->assertOk();
        $this->actingAs($teacher)->get(route('students.roster.export', ['format' => 'csv']))->assertForbidden();
        $this->actingAs($librarian)->get(route('students.roster'))->assertOk();
        $this->actingAs($librarian)->get(route('students.roster.export', ['format' => 'csv']))->assertForbidden();

        foreach ([$parent, $studentUser] as $forbidden) {
            $this->actingAs($forbidden)->get(route('students.roster'))->assertForbidden();
            $this->actingAs($forbidden)->get(route('students.roster.export', ['format' => 'csv']))->assertForbidden();
        }

        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $this->actingAs($otherAdmin)
            ->get(route('students.roster'))
            ->assertOk()
            ->assertSee('Foreign Academy student master register')
            ->assertSee('Cross Schoolchild')
            ->assertDontSee('Hanna Meron Tesfaye')
            ->assertDontSee('Roster Academy student master register');

        $this->actingAs($otherAdmin)
            ->get(route('students.roster', ['academic_year_id' => $fixture['year']->id]))
            ->assertNotFound();

        // Photo routes remain tenant-scoped and support archived (soft-deleted) roster rows.
        $photo = $this->actingAs($admin)->get(route('students.photo', $fixture['yonas']));
        $photo->assertOk();
        $this->assertSame(
            'archived-image-bytes',
            file_get_contents($photo->baseResponse->getFile()->getPathname()),
        );

        $this->actingAs($admin)
            ->get(route('students.photo', $fixture['otherStudent']))
            ->assertNotFound();
    }

    public function test_roster_csv_export_applies_filters_and_contains_required_columns(): void
    {
        $fixture = $this->rosterFixture();
        $admin = $fixture['admin'];
        $headers = [
            'Student identification number',
            'Registration number',
            'Full name',
            'Gender',
            'Grade',
            'Section',
            'Guardian name',
            'Guardian telephone',
            'Academic status',
            'Enrollment status',
            'Academic year',
            'Roll number',
            'Photograph',
        ];

        $response = $this->actingAs($admin)->get(route('students.roster.export', ['format' => 'csv']));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', strtolower((string) $response->headers->get('content-type')));
        $this->assertStringContainsString(
            'student-roster-'.Str::slug($fixture['year']->name).'.csv',
            (string) $response->headers->get('content-disposition'),
        );

        $rows = $this->parseCsv($response);
        $this->assertSame($headers, $rows[0] ?? []);
        $this->assertCount(5, $rows);

        $byStudentId = collect(array_slice($rows, 1))->keyBy(0);
        $this->assertSame('REG-A-001', $byStudentId['RST-001'][1]);
        $this->assertSame('Hanna Meron Tesfaye', $byStudentId['RST-001'][2]);
        $this->assertSame('Female', $byStudentId['RST-001'][3]);
        $this->assertSame('Grade 9', $byStudentId['RST-001'][4]);
        $this->assertSame('A', $byStudentId['RST-001'][5]);
        $this->assertSame('Guardian Hanna', $byStudentId['RST-001'][6]);
        $this->assertSame('+251911000001', $byStudentId['RST-001'][7]);
        $this->assertSame('Active', $byStudentId['RST-001'][8]);
        $this->assertSame('Active', $byStudentId['RST-001'][9]);
        $this->assertSame('2026/2027', $byStudentId['RST-001'][10]);
        $this->assertSame('09A-01', $byStudentId['RST-001'][11]);
        $this->assertSame('Yes', $byStudentId['RST-001'][12]);

        // Registration number falls back to the student identification number.
        $this->assertSame('RST-002', $byStudentId['RST-002'][1]);
        $this->assertSame('No', $byStudentId['RST-002'][12]);

        $this->assertArrayNotHasKey('RST-004', $byStudentId);
        $this->assertArrayNotHasKey('RST-005', $byStudentId);
        $this->assertArrayNotHasKey('OTH-001', $byStudentId);

        $filtered = $this->actingAs($admin)->get(route('students.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'subject_id' => $fixture['subjectPhysics']->id,
            'format' => 'csv',
        ]));
        $filtered->assertOk();
        $filteredRows = $this->parseCsv($filtered);
        $this->assertCount(2, $filteredRows);
        $this->assertSame('RST-010', $filteredRows[1][0]);
        $this->assertSame('REG-A-010', $filteredRows[1][1]);
        $this->assertSame('Sara Lemma', $filteredRows[1][2]);

        $historical = $this->actingAs($admin)->get(route('students.roster.export', [
            'academic_year_id' => $fixture['previousYear']->id,
            'format' => 'csv',
        ]));
        $historical->assertOk();
        $historicalRows = $this->parseCsv($historical);
        $historicalIds = array_column(array_slice($historicalRows, 1), 0);
        $this->assertContains('RST-004', $historicalIds);
        $this->assertContains('RST-005', $historicalIds);
        $this->assertNotContains('RST-001', $historicalIds);

        $empty = $this->actingAs($admin)->get(route('students.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'q' => 'NoSuchStudentName',
            'format' => 'csv',
        ]));
        $empty->assertOk();
        $emptyRows = $this->parseCsv($empty);
        $this->assertCount(1, $emptyRows);
        $this->assertSame($headers, $emptyRows[0]);
    }

    public function test_roster_xlsx_export_contains_workbook_entries_and_filtered_rows(): void
    {
        $fixture = $this->rosterFixture();
        $admin = $fixture['admin'];

        $response = $this->actingAs($admin)->get(route('students.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'section_id' => $fixture['sectionA']->id,
            'format' => 'xlsx',
        ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type'),
        );
        $this->assertStringContainsString(
            'student-roster-'.Str::slug($fixture['year']->name).'.xlsx',
            (string) $response->headers->get('content-disposition'),
        );

        $content = $response->getContent();
        $this->assertStringStartsWith('PK', $content);

        $entries = $this->zipEntries($content);
        foreach ([
            '[Content_Types].xml',
            '_rels/.rels',
            'xl/workbook.xml',
            'xl/_rels/workbook.xml.rels',
            'xl/styles.xml',
            'xl/worksheets/sheet1.xml',
        ] as $entry) {
            $this->assertArrayHasKey($entry, $entries);
        }

        $sheet = $entries['xl/worksheets/sheet1.xml'];
        $this->assertNotFalse(simplexml_load_string($sheet));
        $this->assertStringContainsString('Student identification number', $sheet);
        $this->assertStringContainsString('Registration number', $sheet);
        $this->assertStringContainsString('Guardian telephone', $sheet);
        $this->assertStringContainsString('Academic status', $sheet);
        $this->assertStringContainsString('Photograph', $sheet);
        $this->assertStringContainsString('RST-001', $sheet);
        $this->assertStringContainsString('REG-A-001', $sheet);
        $this->assertStringContainsString('Hanna Meron Tesfaye', $sheet);
        $this->assertStringContainsString('+251911000001', $sheet);
        $this->assertStringContainsString('RST-003', $sheet);
        $this->assertStringContainsString('Dawit Hailu', $sheet);
        $this->assertStringContainsString('Student roster', $entries['xl/workbook.xml']);
        $this->assertStringNotContainsString('RST-002', $sheet);
        $this->assertStringNotContainsString('Sara Lemma', $sheet);
        $this->assertStringNotContainsString('Yonas Abebe', $sheet);
        $this->assertStringNotContainsString('OTH-001', $sheet);
        $this->assertStringNotContainsString('Schoolchild', $sheet);

        $empty = $this->actingAs($admin)->get(route('students.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'q' => 'NoSuchStudentName',
            'format' => 'xlsx',
        ]));
        $empty->assertOk();
        $emptySheet = $this->zipEntries($empty->getContent())['xl/worksheets/sheet1.xml'];
        $this->assertStringContainsString('Student identification number', $emptySheet);
        $this->assertStringNotContainsString('RST-001', $emptySheet);
        $this->assertStringNotContainsString('Hanna', $emptySheet);
    }

    public function test_roster_pdf_export_and_printable_template_render_master_register_data(): void
    {
        $fixture = $this->rosterFixture();
        $admin = $fixture['admin'];

        $response = $this->actingAs($admin)->get(route('students.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'grade_level_id' => $fixture['grade']->id,
            'section_id' => $fixture['sectionA']->id,
            'class_teacher_id' => $fixture['teacherMale']->id,
            'format' => 'pdf',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString(
            'student-roster-'.Str::slug($fixture['year']->name).'.pdf',
            (string) $response->headers->get('content-disposition'),
        );

        $empty = $this->actingAs($admin)->get(route('students.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'q' => 'NoSuchStudentName',
            'format' => 'pdf',
        ]));
        $empty->assertOk();
        $this->assertStringStartsWith('%PDF-', $empty->getContent());

        $service = app(StudentRosterService::class);
        $filters = $service->resolveFilters([
            'academic_year_id' => $fixture['year']->id,
            'grade_level_id' => $fixture['grade']->id,
            'section_id' => $fixture['sectionA']->id,
            'class_teacher_id' => $fixture['teacherMale']->id,
        ], $fixture['school']->id);
        $rows = $service->rows($filters, $fixture['school']->id);

        $html = view('students.pdf.roster', [
            'school' => $fixture['school'],
            'filters' => $filters,
            'filterSummary' => $service->filterSummary($filters),
            'rows' => $rows,
            'photoFiles' => [
                $fixture['hanna']->id => Storage::disk('local')->path('students/photos/hanna.jpg'),
            ],
            'logoPath' => null,
            'generatedAt' => now(),
        ])->render();

        $this->assertStringContainsString('STUDENT MASTER REGISTER', $html);
        $this->assertStringContainsString('scope="col"', $html);
        $this->assertStringContainsString('scope="row"', $html);
        $this->assertStringContainsString('Photograph of Hanna Meron Tesfaye', $html);
        $this->assertStringContainsString('Hanna Meron Tesfaye', $html);
        $this->assertStringContainsString('REG-A-001', $html);
        $this->assertStringContainsString('+251911000001', $html);
        $this->assertStringContainsString('Class teacher: Mr. Dawit Alemu', $html);
        $this->assertStringContainsString('Academic year: 2026/2027', $html);
        $this->assertStringContainsString('Dawit Hailu', $html);
        $this->assertStringContainsString('No photo', $html);
        $this->assertStringNotContainsString('Bekele Kebede', $html);
        $this->assertStringNotContainsString('Sara Lemma', $html);
        $this->assertStringNotContainsString('Yonas Abebe', $html);
    }

    public function test_authoritative_roster_controls_attendance_exam_and_results_rosters(): void
    {
        $fixture = $this->rosterFixture();
        $admin = $fixture['admin'];

        $exam = Exam::factory()->create([
            'school_id' => $fixture['school']->id,
            'academic_year_id' => $fixture['year']->id,
            'academic_term_id' => $fixture['term']->id,
            'grade_level_id' => $fixture['grade']->id,
            'section_id' => $fixture['sectionA']->id,
            'subject_id' => $fixture['subjectMath']->id,
            'title' => 'Authoritative Roster Exam',
            'status' => 'draft',
        ]);

        $excluded = ['Dawit Hailu', 'Bekele Kebede', 'Sara Lemma', 'Mimi Zewde', 'Yonas Abebe', 'Cross Schoolchild'];

        $examPage = $this->actingAs($admin)->get(route('exams.show', $exam));
        $examPage->assertOk()->assertSee('Hanna Meron Tesfaye');
        foreach ($excluded as $name) {
            $examPage->assertDontSee($name);
        }

        $attendancePage = $this->actingAs($admin)->get(route('attendance.mark', [
            'section_id' => $fixture['sectionA']->id,
            'subject_id' => $fixture['subjectMath']->id,
        ]));
        $attendancePage->assertOk()->assertSee('Hanna Meron Tesfaye');
        foreach ($excluded as $name) {
            $attendancePage->assertDontSee($name);
        }

        $resultsPage = $this->actingAs($admin)->get(route('results.index', [
            'academic_year_id' => $fixture['year']->id,
            'grade_level_id' => $fixture['grade']->id,
            'section_id' => $fixture['sectionA']->id,
        ]));
        $resultsPage->assertOk()->assertSee('Hanna Meron Tesfaye');
        foreach ($excluded as $name) {
            $resultsPage->assertDontSee($name);
        }

        // Submitting an attendance sheet for a non-roster student is rejected.
        $this->actingAs($admin)->post(route('attendance.store'), [
            'section_id' => $fixture['sectionA']->id,
            'subject_id' => $fixture['subjectMath']->id,
            'date' => today()->toDateString(),
            'statuses' => [$fixture['dawit']->id => 'present'],
        ])->assertStatus(422);

        // Without a current academic year the mark sheet exposes no cross-year roster.
        $fixture['year']->update(['is_current' => false]);

        $this->actingAs($admin)
            ->get(route('attendance.mark', [
                'section_id' => $fixture['sectionA']->id,
                'subject_id' => $fixture['subjectMath']->id,
            ]))
            ->assertOk()
            ->assertDontSee('Hanna Meron Tesfaye')
            ->assertDontSee('Dawit Hailu');
    }
}
