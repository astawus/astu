<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class ResultRosterExportTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array{
     *     school: School,
     *     admin: User,
     *     year: AcademicYear,
     *     term: AcademicTerm,
     *     grade: mixed,
     *     section: Section,
     *     sectionB: Section,
     *     ready: Student,
     *     pending: Student
     * }
     */
    protected function rosterFixture(): array
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Roster Academy']);
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $structure['section']->update(['name' => 'A']);
        $sectionB = Section::factory()->forGrade($structure['grade'])->create([
            'school_id' => $school->id,
            'name' => 'B',
        ]);

        $ready = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Hanna',
            'last_name' => 'Tesfaye',
            'student_number' => 'ROS-001',
            'gender' => 'female',
        ]);
        $pending = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $sectionB, [
            'first_name' => 'Bekele',
            'last_name' => 'Kebede',
            'student_number' => 'ROS-002',
            'gender' => 'male',
        ]);

        $ready->activeEnrollment?->update(['roll_number' => '09A-01']);
        $pending->activeEnrollment?->update(['roll_number' => '09B-01']);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'title' => 'Roster Midterm',
            'exam_date' => $structure['year']->start_date->copy()->addDays(20)->toDateString(),
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $ready->id,
            'marks_obtained' => 80,
            'is_absent' => false,
        ]);

        // A draft exam must not count towards published assessments or readiness.
        $draftExam = Exam::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $sectionB->id,
            'subject_id' => $structure['subject']->id,
            'title' => 'Draft Assessment',
            'status' => 'draft',
            'published_at' => null,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $draftExam->id,
            'school_id' => $school->id,
            'student_id' => $pending->id,
            'marks_obtained' => 95,
            'is_absent' => false,
        ]);

        $presentDate = $structure['year']->start_date->copy()->addDays(5)->toDateString();
        $absentDate = $structure['year']->start_date->copy()->addDays(6)->toDateString();

        foreach ([[$presentDate, 'present'], [$absentDate, 'absent']] as [$date, $status]) {
            $session = AttendanceSession::factory()->create([
                'school_id' => $school->id,
                'academic_year_id' => $structure['year']->id,
                'academic_term_id' => $structure['term']->id,
                'grade_level_id' => $structure['grade']->id,
                'section_id' => $structure['section']->id,
                'subject_id' => $structure['subject']->id,
                'date' => $date,
            ]);

            AttendanceRecord::factory()->create([
                'attendance_session_id' => $session->id,
                'school_id' => $school->id,
                'student_id' => $ready->id,
                'status' => $status,
            ]);
        }

        return [
            'school' => $school,
            'admin' => $admin,
            ...$structure,
            'sectionB' => $sectionB,
            'ready' => $ready,
            'pending' => $pending,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function zipEntries(string $contents): array
    {
        $path = tempnam(sys_get_temp_dir(), 'roster_test_');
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

    public function test_results_index_shows_roster_export_links_preserving_filters(): void
    {
        $fixture = $this->rosterFixture();

        $response = $this->actingAs($fixture['admin'])->get(route('results.index', [
            'academic_year_id' => $fixture['year']->id,
            'academic_term_id' => $fixture['term']->id,
            'grade_level_id' => $fixture['grade']->id,
            'section_id' => $fixture['section']->id,
            'q' => 'Hanna',
        ]));

        $response->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('Export PDF')
            ->assertSee('results/roster/export', false)
            ->assertSee('format=xlsx', false)
            ->assertSee('format=pdf', false)
            ->assertSee('grade_level_id='.$fixture['grade']->id, false)
            ->assertSee('section_id='.$fixture['section']->id, false)
            ->assertSee('q=Hanna', false);
    }

    public function test_roster_excel_export_contains_filtered_students_and_readiness_columns(): void
    {
        $fixture = $this->rosterFixture();

        // Another school's student must never appear in this school's roster.
        $otherSchool = School::factory()->create(['name' => 'Other Roster School']);
        $otherStructure = $this->academicSetup($otherSchool);
        $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section'], [
            'first_name' => 'Cross',
            'last_name' => 'Schoolchild',
            'student_number' => 'OTH-999',
        ]);

        $response = $this->actingAs($fixture['admin'])->get(route('results.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'academic_term_id' => $fixture['term']->id,
            'format' => 'xlsx',
        ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type'),
        );

        $expectedFilename = 'transcript-roster-'.Str::slug($fixture['year']->name).'-'.Str::slug($fixture['term']->name).'.xlsx';
        $this->assertStringContainsString($expectedFilename, (string) $response->headers->get('content-disposition'));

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
        $this->assertStringContainsString('Student number', $sheet);
        $this->assertStringContainsString('Transcript readiness', $sheet);
        $this->assertStringContainsString('ROS-001', $sheet);
        $this->assertStringContainsString('Hanna', $sheet);
        $this->assertStringContainsString('Tesfaye', $sheet);
        $this->assertStringContainsString('ROS-002', $sheet);
        $this->assertStringContainsString('Bekele', $sheet);
        $this->assertStringContainsString('Kebede', $sheet);
        $this->assertStringContainsString('Ready', $sheet);
        $this->assertStringContainsString('No published results', $sheet);
        $this->assertStringContainsString('09A-01', $sheet);
        // Published exam totals (80/100), average 80 and attendance rate 50% for the ready student.
        $this->assertStringContainsString('<v>80</v>', $sheet);
        $this->assertStringContainsString('<v>100</v>', $sheet);
        $this->assertStringContainsString('<v>50</v>', $sheet);
        $this->assertStringNotContainsString('OTH-999', $sheet);
        $this->assertStringNotContainsString('Schoolchild', $sheet);
    }

    public function test_roster_excel_export_applies_section_grade_and_search_filters(): void
    {
        $fixture = $this->rosterFixture();

        $sectionResponse = $this->actingAs($fixture['admin'])->get(route('results.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'section_id' => $fixture['sectionB']->id,
            'format' => 'xlsx',
        ]));
        $sectionResponse->assertOk();
        $sectionSheet = $this->zipEntries($sectionResponse->getContent())['xl/worksheets/sheet1.xml'];
        $this->assertStringContainsString('ROS-002', $sectionSheet);
        $this->assertStringNotContainsString('ROS-001', $sectionSheet);

        $searchResponse = $this->actingAs($fixture['admin'])->get(route('results.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'q' => 'Hanna',
            'format' => 'xlsx',
        ]));
        $searchResponse->assertOk();
        $searchSheet = $this->zipEntries($searchResponse->getContent())['xl/worksheets/sheet1.xml'];
        $this->assertStringContainsString('ROS-001', $searchSheet);
        $this->assertStringNotContainsString('ROS-002', $searchSheet);

        $emptyResponse = $this->actingAs($fixture['admin'])->get(route('results.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'q' => 'NoSuchStudentName',
            'format' => 'xlsx',
        ]));
        $emptyResponse->assertOk();
        $emptyEntries = $this->zipEntries($emptyResponse->getContent());
        $emptySheet = $emptyEntries['xl/worksheets/sheet1.xml'];
        $this->assertStringContainsString('Student number', $emptySheet);
        $this->assertStringNotContainsString('ROS-001', $emptySheet);
        $this->assertStringNotContainsString('ROS-002', $emptySheet);
    }

    public function test_roster_pdf_export_is_generated_for_filtered_and_empty_rosters(): void
    {
        $fixture = $this->rosterFixture();

        $response = $this->actingAs($fixture['admin'])->get(route('results.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'academic_term_id' => $fixture['term']->id,
            'grade_level_id' => $fixture['grade']->id,
            'format' => 'pdf',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $expectedFilename = 'transcript-roster-'.Str::slug($fixture['year']->name).'-'.Str::slug($fixture['term']->name).'.pdf';
        $this->assertStringContainsString($expectedFilename, (string) $response->headers->get('content-disposition'));

        $empty = $this->actingAs($fixture['admin'])->get(route('results.roster.export', [
            'academic_year_id' => $fixture['year']->id,
            'q' => 'NoSuchStudentName',
            'format' => 'pdf',
        ]));
        $empty->assertOk();
        $this->assertStringStartsWith('%PDF-', $empty->getContent());
        $this->assertStringContainsString(
            'transcript-roster-'.Str::slug($fixture['year']->name).'-full-year.pdf',
            (string) $empty->headers->get('content-disposition'),
        );
    }

    public function test_roster_export_enforces_permissions_tenant_scope_and_formats(): void
    {
        $fixture = $this->rosterFixture();
        $studentUser = $this->userWithRole($fixture['school'], 'student');
        $parentUser = $this->userWithRole($fixture['school'], 'parent');
        $librarian = $this->userWithRole($fixture['school'], 'librarian');
        $teacher = $this->userWithRole($fixture['school'], 'teacher');

        foreach ([$studentUser, $parentUser, $librarian] as $forbidden) {
            $this->actingAs($forbidden)
                ->get(route('results.roster.export', ['format' => 'xlsx']))
                ->assertForbidden();
        }

        $this->actingAs($teacher)
            ->get(route('results.roster.export', ['format' => 'xlsx']))
            ->assertOk();

        $this->actingAs($fixture['admin'])
            ->get(route('results.roster.export', ['format' => 'csv']))
            ->assertNotFound();

        $otherSchool = School::factory()->create(['name' => 'Foreign Roster School']);
        $otherStructure = $this->academicSetup($otherSchool);

        $this->actingAs($fixture['admin'])
            ->get(route('results.roster.export', [
                'academic_year_id' => $otherStructure['year']->id,
                'format' => 'xlsx',
            ]))
            ->assertNotFound();

        $this->actingAs($fixture['admin'])
            ->get(route('results.roster.export', [
                'academic_year_id' => $fixture['year']->id,
                'academic_term_id' => $otherStructure['term']->id,
                'format' => 'xlsx',
            ]))
            ->assertNotFound();

        $this->actingAs($fixture['admin'])
            ->get(route('results.roster.export', ['format' => 'pdf']))
            ->assertOk();
    }
}
