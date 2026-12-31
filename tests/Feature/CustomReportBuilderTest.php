<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\LeaveRecord;
use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\LibraryTitle;
use App\Models\ReportDefinition;
use App\Models\School;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StudentEnrollment;
use App\Services\ReportBuilderService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class CustomReportBuilderTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /**
     * Build students, attendance, exams, finance and guardian records for custom report tests.
     *
     * @return array<string, mixed>
     */
    protected function buildReportData(School $school, string $prefix): array
    {
        $structure = $this->academicSetup($school);

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'student_number' => $prefix.'-001',
            'first_name' => 'Ada',
            'middle_name' => null,
            'last_name' => 'Lovelace',
            'gender' => 'female',
        ]);

        $completed = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'student_number' => $prefix.'-002',
            'first_name' => 'Grace',
            'middle_name' => null,
            'last_name' => 'Hopper',
            'gender' => 'female',
        ]);

        StudentEnrollment::query()
            ->where('student_id', $completed->id)
            ->update(['status' => 'completed']);

        $guardian = Guardian::query()->create([
            'full_name' => 'Guardian '.$prefix,
            'phone' => '+251911'.str_pad((string) $school->id, 7, '0', STR_PAD_LEFT),
            'phone_verified_at' => now(),
        ]);

        $student->guardians()->attach($guardian->id, [
            'relationship' => 'mother',
            'is_primary' => true,
            'is_emergency' => false,
        ]);

        $dayOne = $structure['year']->start_date->copy()->addMonth();
        $dayFive = $dayOne->copy()->addDays(4);

        $sessionOne = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => $dayOne->toDateString(),
        ]);

        AttendanceRecord::factory()->create([
            'attendance_session_id' => $sessionOne->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'present',
            'remarks' => 'On time',
        ]);

        AttendanceRecord::factory()->absent()->create([
            'attendance_session_id' => $sessionOne->id,
            'school_id' => $school->id,
            'student_id' => $completed->id,
            'remarks' => 'Sick',
        ]);

        $sessionTwo = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => $dayFive->toDateString(),
        ]);

        AttendanceRecord::factory()->create([
            'attendance_session_id' => $sessionTwo->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'late',
            'remarks' => 'Traffic',
        ]);

        $publishedExam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'title' => 'Published Midterm '.$prefix,
            'type' => 'midterm',
            'max_marks' => 100,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $publishedExam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 80,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $publishedExam->id,
            'school_id' => $school->id,
            'student_id' => $completed->id,
            'marks_obtained' => 35,
        ]);

        $draftExam = Exam::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'title' => 'Draft Quiz '.$prefix,
            'type' => 'quiz',
            'max_marks' => 20,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $draftExam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 15,
        ]);

        Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'academic_year_id' => $structure['year']->id,
            'category' => 'school_fees',
            'invoice_number' => 'INV-'.$prefix.'-001',
            'description' => 'Term fee',
            'amount' => 1000,
            'amount_paid' => 400,
            'balance' => 600,
            'status' => 'partial',
            'due_date' => $dayOne->copy()->addDays(10)->toDateString(),
        ]);

        Invoice::factory()->lms(500)->create([
            'school_id' => $school->id,
            'student_id' => $completed->id,
            'academic_year_id' => $structure['year']->id,
            'invoice_number' => 'INV-'.$prefix.'-002',
            'description' => 'LMS access',
            'amount' => 500,
            'amount_paid' => 0,
            'balance' => 500,
            'status' => 'unpaid',
            'due_date' => $dayOne->copy()->addDays(10)->toDateString(),
        ]);

        return array_merge($structure, [
            'student' => $student,
            'completed' => $completed,
            'dayOne' => $dayOne,
            'dayFive' => $dayFive,
            'publishedExam' => $publishedExam,
            'draftExam' => $draftExam,
            'prefix' => $prefix,
        ]);
    }

    /**
     * Parse CSV content into rows for assertions.
     *
     * @return list<list<string|null>>
     */
    protected function csvRows(string $content): array
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($content)) ?: [];

        return array_map(fn (string $line): array => str_getcsv($line), $lines);
    }

    /**
     * Read every entry from an XLSX ZIP archive.
     *
     * @return array<string, string>
     */
    protected function zipEntries(string $contents): array
    {
        $path = tempnam(sys_get_temp_dir(), 'custom_report_xlsx_');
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
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Custom report',
            'type' => 'students',
            'schedule' => 'none',
            'filters' => ['student_status' => 'active'],
        ], $overrides);
    }

    public function test_custom_report_permissions_tenant_isolation_and_validation(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'RPT-A']);
        $otherSchool = School::factory()->create(['code' => 'RPT-B']);
        $data = $this->buildReportData($school, 'AAA');
        $otherData = $this->buildReportData($otherSchool, 'BBB');

        $registrar = $this->userWithRole($school, 'registrar');
        $teacher = $this->userWithRole($school, 'teacher');
        $instructor = $this->userWithRole($school, 'instructor');
        $otherRegistrar = $this->userWithRole($otherSchool, 'registrar');

        $this->actingAs($instructor)->get(route('reports.custom.index'))->assertForbidden();

        $this->actingAs($teacher)
            ->get(route('reports.custom.index'))
            ->assertOk()
            ->assertSee('Saved report definitions')
            ->assertSee('reports.custom')
            ->assertDontSee('Create custom report');

        $this->actingAs($teacher)
            ->post(route('reports.custom.store'), $this->payload(['name' => 'Teacher blocked']))
            ->assertForbidden();

        $this->actingAs($registrar)
            ->get(route('reports.custom.index'))
            ->assertOk()
            ->assertSee('Create custom report')
            ->assertSee('Custom reports');

        // Cross-tenant report entry link exists on the standard reports page.
        $this->actingAs($registrar)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Custom reports');

        // Invalid type, empty name and invalid schedule are rejected.
        $this->actingAs($registrar)->post(route('reports.custom.store'), [
            'name' => '',
            'type' => 'unknown',
            'schedule' => 'hourly',
        ])->assertSessionHasErrors(['name', 'type', 'schedule']);

        // Attendance date range validation and school-scoped grade validation.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Bad dates',
            'type' => 'attendance',
            'filters' => ['date_from' => '2026-02-01', 'date_to' => '2026-01-01'],
        ]))->assertSessionHasErrors(['filters.date_to']);

        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Cross school filter',
            'filters' => ['student_status' => 'active', 'grade_level_id' => $otherData['grade']->id],
        ]))->assertSessionHasErrors(['filters.grade_level_id']);

        // Creating stores only filters allowed for the selected type and records an audit entry.
        $create = $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Active roster',
            'filters' => [
                'student_status' => 'active',
                'academic_year_id' => $data['year']->id,
                'grade_level_id' => $data['grade']->id,
                'section_id' => $data['section']->id,
                'category' => 'lms',
            ],
        ]));
        $create->assertRedirect(route('reports.custom.index'))->assertSessionHas('success');

        $definition = ReportDefinition::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame($school->id, (int) $definition->school_id);
        $this->assertSame($registrar->id, (int) $definition->created_by);
        $this->assertSame($registrar->id, (int) $definition->updated_by);
        $this->assertSame([
            'academic_year_id' => $data['year']->id,
            'grade_level_id' => $data['grade']->id,
            'section_id' => $data['section']->id,
            'student_status' => 'active',
        ], $definition->filters);

        $audit = AuditLog::query()->where('action', 'report.definition_created')->firstOrFail();
        $this->assertSame($school->id, (int) $audit->school_id);
        $this->assertSame('students', $audit->new_values['type'] ?? null);

        // Names are unique within a school but the same name is allowed in another school.
        $this->actingAs($registrar)
            ->post(route('reports.custom.store'), $this->payload(['name' => 'Active roster']))
            ->assertSessionHasErrors(['name']);

        // Duplicate detection happens after trimming surrounding whitespace.
        $this->actingAs($registrar)
            ->post(route('reports.custom.store'), $this->payload(['name' => '  Active roster  ']))
            ->assertSessionHasErrors(['name']);

        $this->actingAs($otherRegistrar)
            ->post(route('reports.custom.store'), $this->payload(['name' => 'Active roster']))
            ->assertRedirect(route('reports.custom.index'))
            ->assertSessionHasNoErrors();

        $otherDefinition = ReportDefinition::withoutGlobalScopes()
            ->where('school_id', $otherSchool->id)
            ->firstOrFail();

        // Tenant isolation: other-school users cannot preview, export, snapshot, update or delete.
        $this->actingAs($otherRegistrar)->get(route('reports.custom.preview', $definition))->assertNotFound();
        $this->actingAs($otherRegistrar)->get(route('reports.custom.export', $definition))->assertNotFound();
        $this->actingAs($otherRegistrar)->post(route('reports.custom.snapshot', $definition))->assertNotFound();
        $this->actingAs($otherRegistrar)->get(route('reports.custom.snapshot.download', $definition))->assertNotFound();
        $this->actingAs($otherRegistrar)->put(route('reports.custom.update', $definition), $this->payload(['name' => 'Hacked']))->assertNotFound();
        $this->actingAs($otherRegistrar)->delete(route('reports.custom.destroy', $definition))->assertNotFound();

        $otherIndex = $this->actingAs($otherRegistrar)->get(route('reports.custom.index'))->assertOk();
        $otherIndex->assertViewHas('definitions', fn ($definitions) => $definitions->count() === 1
            && (int) $definitions->first()->school_id === $otherSchool->id
            && (int) $definitions->first()->id === (int) $otherDefinition->id);

        // The report query only sees records from its own school.
        $preview = $this->actingAs($registrar)->get(route('reports.custom.preview', $definition))->assertOk();
        $preview->assertViewHas('preview', fn ($result) => $result['total'] === 1
            && count($result['rows']) === 1
            && $result['rows'][0][0] === 'AAA-001');
        $preview->assertDontSee('BBB-001');

        $csv = $this->actingAs($registrar)->get(route('reports.custom.export', $definition))->assertOk();
        $csvContent = $csv->streamedContent();
        $this->assertStringContainsString('AAA-001', $csvContent);
        $this->assertStringNotContainsString('AAA-002', $csvContent);
        $this->assertStringNotContainsString('BBB-001', $csvContent);

        // A view-only reports user can preview but cannot export or manage definitions.
        $this->actingAs($teacher)->get(route('reports.custom.preview', $definition))
            ->assertOk()
            ->assertSee('Dry-run preview')
            ->assertDontSee('Export CSV');
        $this->actingAs($teacher)->get(route('reports.custom.export', $definition))->assertForbidden();
        $this->actingAs($teacher)->put(route('reports.custom.update', $definition), $this->payload())->assertForbidden();
        $this->actingAs($teacher)->delete(route('reports.custom.destroy', $definition))->assertForbidden();
        $this->actingAs($teacher)->post(route('reports.custom.snapshot', $definition))->assertForbidden();
    }

    public function test_custom_report_crud_preview_and_filtered_csv_for_all_types(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'TYPES-A']);
        $data = $this->buildReportData($school, 'TYP');
        $registrar = $this->userWithRole($school, 'registrar');

        // Students report: active only, narrowed by year, grade and section.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Active grade learners',
            'type' => 'students',
            'schedule' => 'weekly',
            'filters' => [
                'academic_year_id' => $data['year']->id,
                'grade_level_id' => $data['grade']->id,
                'section_id' => $data['section']->id,
                'student_status' => 'active',
                'category' => 'ignored',
            ],
        ]))->assertRedirect(route('reports.custom.index'));

        $students = ReportDefinition::withoutGlobalScopes()->where('name', 'Active grade learners')->firstOrFail();

        $preview = $this->actingAs($registrar)->get(route('reports.custom.preview', $students))->assertOk();
        $preview->assertSee('Active grade learners')
            ->assertSee('Enrolment status: Active')
            ->assertSee('Guardian TYP')
            ->assertSee('TYP-001')
            ->assertDontSee('TYP-002');
        $preview->assertViewHas('preview', fn ($result) => $result['total'] === 1
            && count($result['rows']) === 1
            && $result['rows'][0][1] === 'Ada Lovelace'
            && $result['rows'][0][5] === 'Guardian TYP'
            && $result['rows'][0][7] === 'yes'
            && $result['rows'][0][8] === 'active');

        $studentsCsv = $this->actingAs($registrar)->get(route('reports.custom.export', $students));
        $studentsCsv->assertOk();
        $this->assertStringContainsString('text/csv', strtolower((string) $studentsCsv->headers->get('content-type')));
        $studentsRows = $this->csvRows($studentsCsv->streamedContent());
        $this->assertSame(['Student number', 'Full name', 'Gender', 'Grade', 'Section', 'Guardian', 'Guardian phone', 'Verified', 'Status'], $studentsRows[0]);
        $this->assertCount(2, $studentsRows);
        $this->assertSame('TYP-001', $studentsRows[1][0]);
        $this->assertSame('Ada Lovelace', $studentsRows[1][1]);
        $this->assertSame('Guardian TYP', $studentsRows[1][5]);
        $this->assertSame('yes', $studentsRows[1][7]);
        $this->assertSame('active', $studentsRows[1][8]);

        // Edit form loads the saved definition values.
        $editPage = $this->actingAs($registrar)->get(route('reports.custom.index', ['edit' => $students->id]))->assertOk();
        $editPage->assertSee('Edit custom report')
            ->assertSee('Update report')
            ->assertViewHas('editing', fn ($editing) => $editing !== null && (int) $editing->id === (int) $students->id);

        // Update to include completed enrolments and change the schedule.
        $this->actingAs($registrar)->put(route('reports.custom.update', $students), $this->payload([
            'name' => 'All grade learners',
            'type' => 'students',
            'schedule' => 'monthly',
            'filters' => [
                'academic_year_id' => $data['year']->id,
                'grade_level_id' => $data['grade']->id,
                'section_id' => $data['section']->id,
                'student_status' => 'all',
            ],
        ]))->assertRedirect(route('reports.custom.index'))->assertSessionHas('success');

        $students->refresh();
        $this->assertSame('All grade learners', $students->name);
        $this->assertSame('monthly', $students->schedule);
        $this->assertSame('all', $students->filters['student_status'] ?? null);

        $allPreview = $this->actingAs($registrar)->get(route('reports.custom.preview', $students))->assertOk();
        $allPreview->assertViewHas('preview', fn ($result) => $result['total'] === 2);
        $allPreview->assertSee('TYP-001')->assertSee('TYP-002');

        $allCsv = $this->actingAs($registrar)->get(route('reports.custom.export', $students))->assertOk();
        $allRows = $this->csvRows($allCsv->streamedContent());
        $this->assertCount(3, $allRows);
        $this->assertSame(['TYP-001', 'TYP-002'], array_column(array_slice($allRows, 1), 0));
        $this->assertSame(['active', 'completed'], array_column(array_slice($allRows, 1), 8));

        // Attendance report: status and date range filters.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Absent day one',
            'type' => 'attendance',
            'filters' => [
                'attendance_status' => 'absent',
                'date_from' => $data['dayOne']->toDateString(),
                'date_to' => $data['dayOne']->toDateString(),
            ],
        ]))->assertRedirect(route('reports.custom.index'));

        $attendance = ReportDefinition::withoutGlobalScopes()->where('name', 'Absent day one')->firstOrFail();
        $attendancePreview = $this->actingAs($registrar)->get(route('reports.custom.preview', $attendance))->assertOk();
        $attendancePreview->assertSee('TYP-002')
            ->assertSee('Attendance status: Absent')
            ->assertDontSee('On time');
        $attendancePreview->assertViewHas('preview', fn ($result) => $result['total'] === 1
            && $result['rows'][0][5] === 'absent'
            && $result['rows'][0][6] === 'Sick');

        $attendanceCsv = $this->actingAs($registrar)->get(route('reports.custom.export', $attendance))->assertOk();
        $attendanceRows = $this->csvRows($attendanceCsv->streamedContent());
        $this->assertCount(2, $attendanceRows);
        $this->assertSame(['Date', 'Grade', 'Section', 'Student number', 'Student', 'Status', 'Remarks'], $attendanceRows[0]);
        $this->assertSame($data['dayOne']->toDateString(), $attendanceRows[1][0]);
        $this->assertSame('TYP-002', $attendanceRows[1][3]);
        $this->assertSame('Grace Hopper', $attendanceRows[1][4]);
        $this->assertSame('absent', $attendanceRows[1][5]);
        $this->assertSame('Sick', $attendanceRows[1][6]);

        // Narrow the same report to the later session date only.
        $this->actingAs($registrar)->put(route('reports.custom.update', $attendance), $this->payload([
            'name' => 'Absent day one',
            'type' => 'attendance',
            'filters' => [
                'date_from' => $data['dayFive']->toDateString(),
                'date_to' => $data['dayFive']->toDateString(),
            ],
        ]))->assertRedirect(route('reports.custom.index'));

        $laterPreview = $this->actingAs($registrar)->get(route('reports.custom.preview', $attendance))->assertOk();
        $laterPreview->assertViewHas('preview', fn ($result) => $result['total'] === 1
            && $result['rows'][0][4] === 'Ada Lovelace'
            && $result['rows'][0][5] === 'late');

        // Finance report: category and invoice status filters.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Partial school fees',
            'type' => 'finance',
            'filters' => [
                'academic_year_id' => $data['year']->id,
                'category' => 'school_fees',
                'invoice_status' => 'partial',
            ],
        ]))->assertRedirect(route('reports.custom.index'));

        $finance = ReportDefinition::withoutGlobalScopes()->where('name', 'Partial school fees')->firstOrFail();
        $financePreview = $this->actingAs($registrar)->get(route('reports.custom.preview', $finance))->assertOk();
        $financePreview->assertSee('Category: School fees')
            ->assertSee('Invoice status: Partial')
            ->assertSee('INV-TYP-001')
            ->assertDontSee('INV-TYP-002');
        $financePreview->assertViewHas('preview', fn ($result) => $result['total'] === 1
            && $result['rows'][0][0] === 'INV-TYP-001'
            && (float) $result['rows'][0][7] === 600.0);

        $financeCsv = $this->actingAs($registrar)->get(route('reports.custom.export', $finance))->assertOk();
        $financeRows = $this->csvRows($financeCsv->streamedContent());
        $this->assertCount(2, $financeRows);
        $this->assertSame(['Invoice', 'Student number', 'Student', 'Category', 'Description', 'Amount', 'Paid', 'Balance', 'Status', 'Due date'], $financeRows[0]);
        $this->assertSame('INV-TYP-001', $financeRows[1][0]);
        $this->assertSame('TYP-001', $financeRows[1][1]);
        $this->assertSame('school_fees', $financeRows[1][3]);
        $this->assertSame('partial', $financeRows[1][8]);

        // Results report: subject and publication filters.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Published results',
            'type' => 'results',
            'filters' => [
                'academic_year_id' => $data['year']->id,
                'subject_id' => $data['subject']->id,
                'published' => 'published',
            ],
        ]))->assertRedirect(route('reports.custom.index'));

        $results = ReportDefinition::withoutGlobalScopes()->where('name', 'Published results')->firstOrFail();
        $resultsPreview = $this->actingAs($registrar)->get(route('reports.custom.preview', $results))->assertOk();
        $resultsPreview->assertSee('Published Midterm TYP')
            ->assertSee('Publication: Published')
            ->assertDontSee('Draft Quiz TYP');
        $resultsPreview->assertViewHas('preview', fn ($result) => $result['total'] === 2
            && collect($result['rows'])->pluck(4)->unique()->all() === ['Published Midterm TYP']);

        $resultsCsv = $this->actingAs($registrar)->get(route('reports.custom.export', $results))->assertOk();
        $resultsRows = $this->csvRows($resultsCsv->streamedContent());
        $this->assertCount(3, $resultsRows);
        $this->assertSame(['Student number', 'Student', 'Grade', 'Subject', 'Exam', 'Type', 'Marks', 'Maximum', 'Percent', 'Absent', 'Published'], $resultsRows[0]);
        $this->assertSame(['TYP-002', 'TYP-001'], array_column(array_slice($resultsRows, 1), 0));
        $this->assertSame(['Published Midterm TYP'], array_values(array_unique(array_column(array_slice($resultsRows, 1), 4))));
        $this->assertSame('Mathematics', $resultsRows[1][3]);

        // Unpublished results can be isolated too.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Unpublished results',
            'type' => 'results',
            'filters' => ['published' => 'unpublished'],
        ]))->assertRedirect(route('reports.custom.index'));

        $unpublished = ReportDefinition::withoutGlobalScopes()->where('name', 'Unpublished results')->firstOrFail();
        $this->actingAs($registrar)->get(route('reports.custom.preview', $unpublished))
            ->assertOk()
            ->assertSee('Draft Quiz TYP')
            ->assertDontSee('Published Midterm TYP');
    }

    public function test_custom_report_snapshots_and_scheduled_command(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'SNAP-A']);
        $otherSchool = School::factory()->create(['code' => 'SNAP-B']);
        $data = $this->buildReportData($school, 'SNP');
        $registrar = $this->userWithRole($school, 'registrar');

        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Daily active learners',
            'type' => 'students',
            'schedule' => 'daily',
            'filters' => ['student_status' => 'active', 'grade_level_id' => $data['grade']->id],
        ]))->assertRedirect(route('reports.custom.index'));

        $definition = ReportDefinition::withoutGlobalScopes()->where('name', 'Daily active learners')->firstOrFail();
        $otherDefinition = ReportDefinition::factory()->forSchool($otherSchool)->create([
            'name' => 'Other school daily',
            'type' => 'students',
            'schedule' => 'daily',
            'filters' => ['student_status' => 'active'],
        ]);

        $path = "reports/{$school->id}/definition-{$definition->id}.csv";
        $otherPath = "reports/{$otherSchool->id}/definition-{$otherDefinition->id}.csv";

        // Dry run lists due reports without writing files, audits or status fields.
        $this->artisan('reports:run-scheduled', ['--dry-run' => true])->assertSuccessful();

        $definition->refresh();
        $this->assertNull($definition->last_run_at);
        $this->assertNull($definition->last_status);
        $this->assertFalse(Storage::disk('local')->exists($path));
        $this->assertSame(0, AuditLog::query()->where('action', 'report.snapshot_generated')->count());

        // A school-scoped run only processes that school's due definition.
        $this->artisan('reports:run-scheduled', ['--school' => $school->code])->assertSuccessful();

        $definition->refresh();
        $otherDefinition->refresh();
        $this->assertSame('generated', $definition->last_status);
        $this->assertSame(1, (int) $definition->last_row_count);
        $this->assertNotNull($definition->last_run_at);
        $this->assertTrue(Storage::disk('local')->exists($path));
        $this->assertNull($otherDefinition->last_run_at);
        $this->assertFalse(Storage::disk('local')->exists($otherPath));

        $snapshotRows = $this->csvRows((string) Storage::disk('local')->get($path));
        $this->assertSame(['Student number', 'Full name', 'Gender', 'Grade', 'Section', 'Guardian', 'Guardian phone', 'Verified', 'Status'], $snapshotRows[0]);
        $this->assertCount(2, $snapshotRows);
        $this->assertSame('SNP-001', $snapshotRows[1][0]);
        $this->assertStringNotContainsString('SNP-002', (string) Storage::disk('local')->get($path));

        $audit = AuditLog::query()->where('action', 'report.snapshot_generated')->firstOrFail();
        $this->assertSame($school->id, (int) $audit->school_id);
        $this->assertSame(1, (int) ($audit->new_values['rows'] ?? 0));
        $this->assertSame('daily', $audit->new_values['schedule'] ?? null);

        // The local snapshot download serves the generated CSV file.
        $download = $this->actingAs($registrar)->get(route('reports.custom.snapshot.download', $definition))->assertOk();
        $this->assertStringContainsString('attachment', strtolower((string) $download->headers->get('content-disposition')));
        $downloaded = (string) file_get_contents($download->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('SNP-001', $downloaded);

        // Not due again immediately.
        $firstRunAt = $definition->last_run_at?->toDateTimeString();
        $this->artisan('reports:run-scheduled', ['--school' => $school->code])->assertSuccessful();
        $definition->refresh();
        $this->assertSame($firstRunAt, $definition->last_run_at?->toDateTimeString());
        $this->assertSame(1, AuditLog::query()->where('action', 'report.snapshot_generated')->count());

        // Backdated last run makes it due again.
        $definition->forceFill(['last_run_at' => now()->subDays(2)])->save();
        $this->artisan('reports:run-scheduled', ['--school' => $school->code])->assertSuccessful();
        $this->assertSame(2, AuditLog::query()->where('action', 'report.snapshot_generated')->count());

        // A broken definition records a failed snapshot honestly and returns a failure exit code.
        $broken = ReportDefinition::factory()->forSchool($school)->create([
            'name' => 'Broken report',
            'type' => 'bogus',
            'schedule' => 'daily',
            'filters' => [],
        ]);

        $this->artisan('reports:run-scheduled', ['--school' => $school->code])->assertExitCode(1);

        $broken->refresh();
        $this->assertSame('failed', $broken->last_status);
        $this->assertSame(0, (int) $broken->last_row_count);
        $this->assertNotNull($broken->last_run_at);
        $this->assertNotEmpty($broken->last_error);
        $this->assertFalse(Storage::disk('local')->exists("reports/{$school->id}/definition-{$broken->id}.csv"));
        $this->assertTrue(AuditLog::query()->where('action', 'report.snapshot_failed')->where('model_id', $broken->id)->exists());

        // Unknown school option fails without touching definitions.
        $this->artisan('reports:run-scheduled', ['--school' => 'NO-SUCH'])->assertExitCode(1);
    }

    public function test_custom_report_snapshots_are_invalidated_and_deleted_with_the_definition(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'SNAP-DEL']);
        $data = $this->buildReportData($school, 'DEL');
        $registrar = $this->userWithRole($school, 'registrar');

        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Snapshot lifecycle',
            'type' => 'students',
            'schedule' => 'none',
            'filters' => ['student_status' => 'active', 'grade_level_id' => $data['grade']->id],
        ]))->assertRedirect(route('reports.custom.index'));

        $definition = ReportDefinition::withoutGlobalScopes()->where('name', 'Snapshot lifecycle')->firstOrFail();
        $path = "reports/{$school->id}/definition-{$definition->id}.csv";

        // Manual snapshot generation through the HTTP endpoint.
        $this->actingAs($registrar)
            ->post(route('reports.custom.snapshot', $definition))
            ->assertRedirect(route('reports.custom.preview', $definition))
            ->assertSessionHas('success');

        $definition->refresh();
        $this->assertSame('generated', $definition->last_status);
        $this->assertSame(1, (int) $definition->last_row_count);
        $this->assertTrue(Storage::disk('local')->exists($path));

        $this->actingAs($registrar)->get(route('reports.custom.preview', $definition))
            ->assertOk()
            ->assertSee('Snapshot available')
            ->assertSee('Download local snapshot');

        // A schedule/name-only change preserves an existing valid snapshot.
        $this->actingAs($registrar)->put(route('reports.custom.update', $definition), $this->payload([
            'name' => 'Snapshot lifecycle',
            'type' => 'students',
            'schedule' => 'weekly',
            'filters' => ['student_status' => 'active', 'grade_level_id' => $data['grade']->id],
        ]))->assertRedirect(route('reports.custom.index'))->assertSessionHas('success', 'Custom report updated.');

        $definition->refresh();
        $this->assertSame('weekly', $definition->schedule);
        $this->assertSame('generated', $definition->last_status);
        $this->assertTrue(Storage::disk('local')->exists($path));

        // Changing filters clears the stale local snapshot file and status.
        $this->actingAs($registrar)->put(route('reports.custom.update', $definition), $this->payload([
            'name' => 'Snapshot lifecycle',
            'type' => 'students',
            'schedule' => 'weekly',
            'filters' => ['student_status' => 'all', 'grade_level_id' => $data['grade']->id],
        ]))->assertRedirect(route('reports.custom.index'))
            ->assertSessionHas('success', 'Custom report updated. The previous local snapshot was cleared because the definition changed.');

        $definition->refresh();
        $this->assertNull($definition->last_run_at);
        $this->assertNull($definition->last_status);
        $this->assertNull($definition->last_row_count);
        $this->assertNull($definition->last_error);
        $this->assertFalse(Storage::disk('local')->exists($path));

        $updateAudit = AuditLog::query()->where('action', 'report.definition_updated')->latest('id')->firstOrFail();
        $this->assertTrue((bool) ($updateAudit->new_values['snapshot_cleared'] ?? false));

        $this->actingAs($registrar)->get(route('reports.custom.preview', $definition))
            ->assertOk()
            ->assertSee('No local snapshot has been generated for this report yet.')
            ->assertDontSee('Download local snapshot');

        // Regenerate then delete the definition; both the record and snapshot file are removed.
        $this->actingAs($registrar)->post(route('reports.custom.snapshot', $definition))->assertRedirect(route('reports.custom.preview', $definition));
        $this->assertTrue(Storage::disk('local')->exists($path));

        $this->actingAs($registrar)->delete(route('reports.custom.destroy', $definition))
            ->assertRedirect(route('reports.custom.index'))
            ->assertSessionHas('success');

        $this->assertNull(ReportDefinition::withoutGlobalScopes()->find($definition->id));
        $this->assertFalse(Storage::disk('local')->exists($path));

        $deleteAudit = AuditLog::query()->where('action', 'report.definition_deleted')->latest('id')->firstOrFail();
        $this->assertSame($school->id, (int) $deleteAudit->school_id);
        $this->assertSame('Snapshot lifecycle', $deleteAudit->old_values['name'] ?? null);

        $this->actingAs($registrar)->get(route('reports.custom.preview', $definition))->assertNotFound();

        // Manual snapshot generation failure is recorded honestly.
        $broken = ReportDefinition::factory()->forSchool($school)->create([
            'name' => 'Broken manual report',
            'type' => 'bogus',
            'schedule' => 'none',
            'filters' => [],
        ]);

        $this->actingAs($registrar)
            ->post(route('reports.custom.snapshot', $broken))
            ->assertRedirect(route('reports.custom.preview', $broken))
            ->assertSessionHas('error');

        $broken->refresh();
        $this->assertSame('failed', $broken->last_status);
        $this->assertNotEmpty($broken->last_error);
        $this->assertTrue(AuditLog::query()->where('action', 'report.snapshot_failed')->where('model_id', $broken->id)->exists());
    }

    public function test_custom_report_exports_support_xlsx_pdf_and_html_formats_with_filter_and_tenant_guards(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'EXP-A', 'name' => 'Export Academy']);
        $otherSchool = School::factory()->create(['code' => 'EXP-B', 'name' => 'Other Export Academy']);
        $data = $this->buildReportData($school, 'EXP');
        $this->buildReportData($otherSchool, 'OTH');
        $registrar = $this->userWithRole($school, 'registrar');
        $teacher = $this->userWithRole($school, 'teacher');
        $otherRegistrar = $this->userWithRole($otherSchool, 'registrar');

        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Active grade learners',
            'type' => 'students',
            'filters' => [
                'academic_year_id' => $data['year']->id,
                'grade_level_id' => $data['grade']->id,
                'section_id' => $data['section']->id,
                'student_status' => 'active',
            ],
        ]))->assertRedirect(route('reports.custom.index'));

        $definition = ReportDefinition::withoutGlobalScopes()->where('name', 'Active grade learners')->firstOrFail();

        // Export format links are shown on the preview page only to users with reports.export.
        $this->actingAs($registrar)
            ->get(route('reports.custom.preview', $definition))
            ->assertOk()
            ->assertSee('Export CSV')
            ->assertSee('Export Excel (XLSX)')
            ->assertSee('format=xlsx', false)
            ->assertSee('format=pdf', false)
            ->assertSee('format=html', false);

        $this->actingAs($teacher)
            ->get(route('reports.custom.preview', $definition))
            ->assertOk()
            ->assertDontSee('Export CSV')
            ->assertDontSee('Export Excel (XLSX)');

        foreach (ReportBuilderService::EXPORT_FORMATS as $format) {
            $this->actingAs($teacher)
                ->get(route('reports.custom.export', ['definition' => $definition, 'format' => $format]))
                ->assertForbidden();

            $this->actingAs($otherRegistrar)
                ->get(route('reports.custom.export', ['definition' => $definition, 'format' => $format]))
                ->assertNotFound();
        }

        $this->actingAs($registrar)
            ->get(route('reports.custom.export', ['definition' => $definition, 'format' => 'docx']))
            ->assertNotFound();

        // XLSX export is a readable single-sheet workbook with the same filters and school scope as CSV.
        $xlsx = $this->actingAs($registrar)
            ->get(route('reports.custom.export', ['definition' => $definition, 'format' => 'xlsx']))
            ->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            strtolower((string) $xlsx->headers->get('content-type'))
        );
        $this->assertStringContainsString('attachment', strtolower((string) $xlsx->headers->get('content-disposition')));
        $this->assertStringContainsString('active-grade-learners-', (string) $xlsx->headers->get('content-disposition'));
        $this->assertStringContainsString('.xlsx', (string) $xlsx->headers->get('content-disposition'));

        $entries = $this->zipEntries($xlsx->getContent());
        $this->assertArrayHasKey('[Content_Types].xml', $entries);
        $this->assertArrayHasKey('xl/workbook.xml', $entries);
        $this->assertArrayHasKey('xl/worksheets/sheet1.xml', $entries);
        $sheet = $entries['xl/worksheets/sheet1.xml'];
        $this->assertStringContainsString('ySplit="1"', $sheet);
        $this->assertStringContainsString('Student number', $sheet);
        $this->assertStringContainsString('Full name', $sheet);
        $this->assertStringContainsString('EXP-001', $sheet);
        $this->assertStringContainsString('Ada Lovelace', $sheet);
        $this->assertStringNotContainsString('EXP-002', $sheet);
        $this->assertStringNotContainsString('OTH-001', $sheet);

        // PDF export is generated for the filtered definition.
        $pdf = $this->actingAs($registrar)
            ->get(route('reports.custom.export', ['definition' => $definition, 'format' => 'pdf']))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', strtolower((string) $pdf->headers->get('content-type')));
        $this->assertStringContainsString('attachment', strtolower((string) $pdf->headers->get('content-disposition')));
        $this->assertStringContainsString('.pdf', (string) $pdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        // Standalone HTML export uses the same document template and contains the report data.
        $html = $this->actingAs($registrar)
            ->get(route('reports.custom.export', ['definition' => $definition, 'format' => 'html']))
            ->assertOk();
        $this->assertStringContainsString('text/html', strtolower((string) $html->headers->get('content-type')));
        $this->assertStringContainsString('attachment', strtolower((string) $html->headers->get('content-disposition')));
        $this->assertStringContainsString('.html', (string) $html->headers->get('content-disposition'));
        $htmlContent = $html->getContent();
        $this->assertStringContainsString('<!doctype html>', strtolower($htmlContent));
        $this->assertStringContainsString('<html lang="en">', $htmlContent);
        $this->assertStringContainsString('Export Academy', $htmlContent);
        $this->assertStringContainsString('Active grade learners', $htmlContent);
        $this->assertStringContainsString('Enrolment status: Active', $htmlContent);
        $this->assertStringContainsString('Student number', $htmlContent);
        $this->assertStringContainsString('EXP-001', $htmlContent);
        $this->assertStringContainsString('Ada Lovelace', $htmlContent);
        $this->assertStringContainsString('scope="col"', $htmlContent);
        $this->assertStringContainsString('scope="row"', $htmlContent);
        $this->assertStringContainsString('@page {', $htmlContent);
        $this->assertStringContainsString('page-break-inside: avoid', $htmlContent);
        $this->assertStringNotContainsString('EXP-002', $htmlContent);
        $this->assertStringNotContainsString('OTH-001', $htmlContent);

        // Empty definitions still produce valid PDF and HTML documents with an empty state.
        $empty = ReportDefinition::factory()->forSchool($school)->create([
            'name' => 'Empty report',
            'type' => 'students',
            'filters' => ['student_status' => 'withdrawn'],
        ]);

        $emptyPdf = $this->actingAs($registrar)
            ->get(route('reports.custom.export', ['definition' => $empty, 'format' => 'pdf']))
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', $emptyPdf->getContent());

        $emptyHtml = $this->actingAs($registrar)
            ->get(route('reports.custom.export', ['definition' => $empty, 'format' => 'html']))
            ->assertOk();
        $this->assertStringContainsString('No records match this report definition.', $emptyHtml->getContent());
    }

    public function test_custom_report_snapshots_support_xlsx_pdf_and_html_formats_with_format_invalidation(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'SNAP-FMT', 'name' => 'Snapshot Format Academy']);
        $data = $this->buildReportData($school, 'FMT');
        $registrar = $this->userWithRole($school, 'registrar');

        // Unknown snapshot formats are rejected and the default remains CSV when omitted.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Invalid snapshot format',
            'snapshot_format' => 'docx',
        ]))->assertSessionHasErrors(['snapshot_format']);

        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Default snapshot format',
            'schedule' => 'none',
            'filters' => ['student_status' => 'active', 'grade_level_id' => $data['grade']->id],
        ]))->assertRedirect(route('reports.custom.index'))->assertSessionHasNoErrors();

        $default = ReportDefinition::withoutGlobalScopes()->where('name', 'Default snapshot format')->firstOrFail();
        $this->assertSame('csv', $default->snapshotFormat());
        $this->assertSame('CSV', $default->snapshotFormatLabel());

        // A format can be chosen when saving and is shown in the builder form, audit and preview.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Formatted snapshot',
            'schedule' => 'none',
            'snapshot_format' => 'xlsx',
            'filters' => ['student_status' => 'active', 'grade_level_id' => $data['grade']->id],
        ]))->assertRedirect(route('reports.custom.index'))->assertSessionHasNoErrors();

        $definition = ReportDefinition::withoutGlobalScopes()->where('name', 'Formatted snapshot')->firstOrFail();
        $this->assertSame('xlsx', $definition->snapshotFormat());
        $this->assertSame('Excel (XLSX)', $definition->snapshotFormatLabel());
        $createdAudit = AuditLog::query()->where('action', 'report.definition_created')->where('model_id', $definition->id)->firstOrFail();
        $this->assertSame('xlsx', $createdAudit->new_values['snapshot_format'] ?? null);

        $this->actingAs($registrar)
            ->get(route('reports.custom.index', ['edit' => $definition->id]))
            ->assertOk()
            ->assertSee('Snapshot format')
            ->assertSee('name="snapshot_format"', false)
            ->assertSee('<option value="xlsx" selected', false);

        $xlsxPath = "reports/{$school->id}/definition-{$definition->id}.xlsx";

        $this->actingAs($registrar)
            ->post(route('reports.custom.snapshot', $definition))
            ->assertRedirect(route('reports.custom.preview', $definition))
            ->assertSessionHas('success', 'Local Excel (XLSX) snapshot generated with 1 row(s).');

        $definition->refresh();
        $this->assertSame('generated', $definition->last_status);
        $this->assertSame(1, (int) $definition->last_row_count);
        $this->assertTrue(Storage::disk('local')->exists($xlsxPath));

        $entries = $this->zipEntries((string) Storage::disk('local')->get($xlsxPath));
        $this->assertArrayHasKey('xl/workbook.xml', $entries);
        $this->assertArrayHasKey('xl/worksheets/sheet1.xml', $entries);
        $sheet = $entries['xl/worksheets/sheet1.xml'];
        $this->assertStringContainsString('Student number', $sheet);
        $this->assertStringContainsString('FMT-001', $sheet);
        $this->assertStringNotContainsString('FMT-002', $sheet);

        $download = $this->actingAs($registrar)->get(route('reports.custom.snapshot.download', $definition))->assertOk();
        $this->assertStringContainsString('spreadsheetml', strtolower((string) $download->headers->get('content-type')));
        $this->assertStringContainsString('.xlsx', (string) $download->headers->get('content-disposition'));
        $this->assertStringStartsWith('PK', (string) file_get_contents($download->baseResponse->getFile()->getPathname()));

        $audit = AuditLog::query()->where('action', 'report.snapshot_generated')->where('model_id', $definition->id)->latest('id')->firstOrFail();
        $this->assertSame('xlsx', $audit->new_values['format'] ?? null);
        $this->assertSame(1, (int) ($audit->new_values['rows'] ?? 0));

        $this->actingAs($registrar)
            ->get(route('reports.custom.preview', $definition))
            ->assertOk()
            ->assertSee('Snapshot format')
            ->assertSee('Excel (XLSX)')
            ->assertSee('Local Excel (XLSX) snapshot');

        // Changing the snapshot format clears the stale file and delivery state before regenerating.
        $definition->forceFill([
            'last_delivery_at' => now(),
            'last_delivery_status' => 'accepted',
            'last_delivery_error' => null,
        ])->save();

        $this->actingAs($registrar)->put(route('reports.custom.update', $definition), $this->payload([
            'name' => 'Formatted snapshot',
            'schedule' => 'none',
            'snapshot_format' => 'pdf',
            'filters' => ['student_status' => 'active', 'grade_level_id' => $data['grade']->id],
        ]))->assertRedirect(route('reports.custom.index'))
            ->assertSessionHas('success', 'Custom report updated. The previous local snapshot was cleared because the definition changed.');

        $definition->refresh();
        $this->assertSame('pdf', $definition->snapshotFormat());
        $this->assertNull($definition->last_status);
        $this->assertNull($definition->last_delivery_status);
        $this->assertFalse(Storage::disk('local')->exists($xlsxPath));
        $this->actingAs($registrar)->get(route('reports.custom.snapshot.download', $definition))->assertNotFound();

        $pdfPath = "reports/{$school->id}/definition-{$definition->id}.pdf";
        $this->actingAs($registrar)
            ->post(route('reports.custom.snapshot', $definition))
            ->assertRedirect(route('reports.custom.preview', $definition))
            ->assertSessionHas('success', 'Local PDF snapshot generated with 1 row(s).');

        $this->assertTrue(Storage::disk('local')->exists($pdfPath));
        $this->assertStringStartsWith('%PDF-', (string) Storage::disk('local')->get($pdfPath));
        $pdfDownload = $this->actingAs($registrar)->get(route('reports.custom.snapshot.download', $definition))->assertOk();
        $this->assertStringContainsString('application/pdf', strtolower((string) $pdfDownload->headers->get('content-type')));
        $this->assertStringContainsString('.pdf', (string) $pdfDownload->headers->get('content-disposition'));

        // Standalone HTML snapshots use the shared print-friendly document template.
        $this->actingAs($registrar)->put(route('reports.custom.update', $definition), $this->payload([
            'name' => 'Formatted snapshot',
            'schedule' => 'none',
            'snapshot_format' => 'html',
            'filters' => ['student_status' => 'active', 'grade_level_id' => $data['grade']->id],
        ]))->assertRedirect(route('reports.custom.index'))
            ->assertSessionHas('success', 'Custom report updated. The previous local snapshot was cleared because the definition changed.');

        $definition->refresh();
        $this->assertFalse(Storage::disk('local')->exists($pdfPath));

        $htmlPath = "reports/{$school->id}/definition-{$definition->id}.html";
        $this->actingAs($registrar)
            ->post(route('reports.custom.snapshot', $definition))
            ->assertRedirect(route('reports.custom.preview', $definition))
            ->assertSessionHas('success', 'Local Standalone HTML snapshot generated with 1 row(s).');

        $htmlContents = (string) Storage::disk('local')->get($htmlPath);
        $this->assertStringContainsString('<!doctype html>', strtolower($htmlContents));
        $this->assertStringContainsString('FMT-001', $htmlContents);
        $this->assertStringNotContainsString('FMT-002', $htmlContents);

        $htmlDownload = $this->actingAs($registrar)->get(route('reports.custom.snapshot.download', $definition))->assertOk();
        $this->assertStringContainsString('text/html', strtolower((string) $htmlDownload->headers->get('content-type')));
        $this->assertStringContainsString('.html', (string) $htmlDownload->headers->get('content-disposition'));

        $htmlAudit = AuditLog::query()->where('action', 'report.snapshot_generated')->where('model_id', $definition->id)->latest('id')->firstOrFail();
        $this->assertSame('html', $htmlAudit->new_values['format'] ?? null);

        // The format choice is included in update audits and an omitted field keeps the current format.
        $updateAudit = AuditLog::query()->where('action', 'report.definition_updated')->where('model_id', $definition->id)->latest('id')->firstOrFail();
        $this->assertSame('html', $updateAudit->new_values['snapshot_format'] ?? null);
        $this->assertTrue((bool) ($updateAudit->new_values['snapshot_cleared'] ?? false));

        $this->actingAs($registrar)->put(route('reports.custom.update', $definition), $this->payload([
            'name' => 'Formatted snapshot',
            'schedule' => 'weekly',
            'filters' => ['student_status' => 'active', 'grade_level_id' => $data['grade']->id],
        ]))->assertRedirect(route('reports.custom.index'))->assertSessionHas('success', 'Custom report updated.');

        $definition->refresh();
        $this->assertSame('html', $definition->snapshotFormat());
        $this->assertSame('weekly', $definition->schedule);
        $this->assertTrue(Storage::disk('local')->exists($htmlPath));
    }

    public function test_custom_report_supports_library_staff_attendance_and_staff_leave_sources(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'SRC-A']);
        $otherSchool = School::factory()->create(['code' => 'SRC-B']);
        $data = $this->buildReportData($school, 'SRC');
        $otherData = $this->buildReportData($otherSchool, 'OTH');
        $registrar = $this->userWithRole($school, 'registrar');
        $otherRegistrar = $this->userWithRole($otherSchool, 'registrar');
        $dayOne = $data['dayOne'];
        $dayFive = $data['dayFive'];

        $staffDawit = Staff::query()->create([
            'school_id' => $school->id,
            'employee_no' => 'SRC-S001',
            'first_name' => 'Dawit',
            'middle_name' => null,
            'last_name' => 'Bekele',
            'department' => 'Finance',
            'position' => 'Accountant',
            'employment_type' => 'full_time',
            'status' => 'active',
        ]);
        $staffMarta = Staff::query()->create([
            'school_id' => $school->id,
            'employee_no' => 'SRC-S002',
            'first_name' => 'Marta',
            'middle_name' => null,
            'last_name' => 'Alemu',
            'department' => 'Library',
            'position' => 'Librarian',
            'employment_type' => 'full_time',
            'status' => 'active',
        ]);
        $otherStaff = Staff::query()->create([
            'school_id' => $otherSchool->id,
            'employee_no' => 'OTH-S001',
            'first_name' => 'Other',
            'middle_name' => null,
            'last_name' => 'Employee',
            'department' => 'Other',
            'position' => 'Staff',
            'employment_type' => 'full_time',
            'status' => 'active',
        ]);

        $algebraTitle = LibraryTitle::factory()->forSchool($school)->create(['title' => 'Algebra Textbook']);
        $physicsTitle = LibraryTitle::factory()->forSchool($school)->create(['title' => 'Physics Notes']);
        $otherTitle = LibraryTitle::factory()->forSchool($otherSchool)->create(['title' => 'Other School Book']);
        $algebraCopy = LibraryCopy::factory()->forTitle($algebraTitle)->create(['barcode' => 'SRC-LIB-001']);
        $physicsCopy = LibraryCopy::factory()->forTitle($physicsTitle)->create(['barcode' => 'SRC-LIB-002']);
        $otherCopy = LibraryCopy::factory()->forTitle($otherTitle)->create(['barcode' => 'OTH-LIB-001']);

        LibraryLoan::factory()->create([
            'school_id' => $school->id,
            'library_copy_id' => $algebraCopy->id,
            'student_id' => $data['student']->id,
            'borrowed_at' => $dayOne->copy()->setTime(9, 0),
            'due_date' => $dayOne->copy()->addDays(14)->toDateString(),
            'returned_at' => $dayOne->copy()->addDays(10)->setTime(12, 0),
            'status' => LibraryLoan::STATUS_RETURNED,
            'fine_amount' => 0,
            'renewal_count' => 1,
            'accrued_fine_days' => 0,
        ]);
        LibraryLoan::factory()->create([
            'school_id' => $school->id,
            'library_copy_id' => $physicsCopy->id,
            'student_id' => $data['completed']->id,
            'borrowed_at' => $dayFive->copy()->setTime(10, 0),
            'due_date' => $dayFive->copy()->addDays(14)->toDateString(),
            'status' => LibraryLoan::STATUS_BORROWED,
            'fine_amount' => 15,
            'renewal_count' => 0,
            'accrued_fine_days' => 3,
        ]);
        LibraryLoan::factory()->create([
            'school_id' => $otherSchool->id,
            'library_copy_id' => $otherCopy->id,
            'student_id' => $otherData['student']->id,
            'borrowed_at' => $dayOne->copy()->setTime(9, 0),
            'due_date' => $dayOne->copy()->addDays(14)->toDateString(),
            'status' => LibraryLoan::STATUS_RETURNED,
            'fine_amount' => 0,
        ]);

        StaffAttendance::query()->create([
            'school_id' => $school->id,
            'staff_id' => $staffDawit->id,
            'date' => $dayOne->toDateString(),
            'status' => 'present',
            'remarks' => 'Arrived early',
        ]);
        StaffAttendance::query()->create([
            'school_id' => $school->id,
            'staff_id' => $staffMarta->id,
            'date' => $dayOne->toDateString(),
            'status' => 'on_leave',
            'remarks' => 'Approved leave',
        ]);
        StaffAttendance::query()->create([
            'school_id' => $school->id,
            'staff_id' => $staffDawit->id,
            'date' => $dayFive->toDateString(),
            'status' => 'late',
            'remarks' => 'Traffic',
        ]);
        StaffAttendance::query()->create([
            'school_id' => $otherSchool->id,
            'staff_id' => $otherStaff->id,
            'date' => $dayOne->toDateString(),
            'status' => 'absent',
            'remarks' => 'Remote',
        ]);

        LeaveRecord::query()->create([
            'school_id' => $school->id,
            'staff_id' => $staffDawit->id,
            'type' => 'annual',
            'start_date' => $dayOne->toDateString(),
            'end_date' => $dayOne->copy()->addDays(2)->toDateString(),
            'reason' => 'Family visit',
            'status' => 'approved',
            'approved_by' => $registrar->id,
        ]);
        LeaveRecord::query()->create([
            'school_id' => $school->id,
            'staff_id' => $staffMarta->id,
            'type' => 'sick',
            'start_date' => $dayFive->copy()->subDay()->toDateString(),
            'end_date' => $dayFive->copy()->addDay()->toDateString(),
            'reason' => 'Flu',
            'status' => 'pending',
            'approved_by' => null,
        ]);
        LeaveRecord::query()->create([
            'school_id' => $otherSchool->id,
            'staff_id' => $otherStaff->id,
            'type' => 'sick',
            'start_date' => $dayOne->toDateString(),
            'end_date' => $dayOne->toDateString(),
            'reason' => 'Other school leave',
            'status' => 'approved',
            'approved_by' => $otherRegistrar->id,
        ]);

        // The builder exposes the new sources and school-scoped filter options.
        $index = $this->actingAs($registrar)->get(route('reports.custom.index'))->assertOk();
        $index->assertSee('Library circulation')
            ->assertSee('Staff attendance')
            ->assertSee('Staff leave')
            ->assertSee('Loan status')
            ->assertSee('Staff attendance status')
            ->assertSee('Leave type')
            ->assertSee('Algebra Textbook')
            ->assertSee('Dawit Bekele')
            ->assertDontSee('Other School Book')
            ->assertDontSee('Other Employee');
        $index->assertViewHas('types', fn ($types) => array_keys($types) === [
            'students', 'attendance', 'finance', 'results', 'library', 'staff_attendance', 'staff_leave',
        ]);

        // Invalid values and cross-school filters are rejected.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Bad library filter',
            'type' => 'library',
            'filters' => ['loan_status' => 'overdue', 'library_title_id' => $otherTitle->id],
        ]))->assertSessionHasErrors(['filters.loan_status', 'filters.library_title_id']);

        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Bad staff filters',
            'type' => 'staff_attendance',
            'filters' => ['staff_id' => $otherStaff->id, 'staff_attendance_status' => 'remote'],
        ]))->assertSessionHasErrors(['filters.staff_id', 'filters.staff_attendance_status']);

        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Bad leave filters',
            'type' => 'staff_leave',
            'filters' => [
                'leave_type' => 'holiday',
                'leave_status' => 'draft',
                'date_from' => '2026-02-01',
                'date_to' => '2026-01-01',
            ],
        ]))->assertSessionHasErrors(['filters.leave_type', 'filters.leave_status', 'filters.date_to']);

        // Library circulation source: filters, columns, rows, snapshot and HTML document output.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Returned algebra loans',
            'type' => 'library',
            'snapshot_format' => 'html',
            'filters' => [
                'library_title_id' => $algebraTitle->id,
                'loan_status' => 'returned',
                'date_from' => $dayOne->toDateString(),
                'date_to' => $dayOne->toDateString(),
                'academic_year_id' => $data['year']->id,
                'student_status' => 'active',
            ],
        ]))->assertRedirect(route('reports.custom.index'))->assertSessionHasNoErrors();

        $library = ReportDefinition::withoutGlobalScopes()->where('name', 'Returned algebra loans')->firstOrFail();
        $this->assertSame([
            'library_title_id' => $algebraTitle->id,
            'loan_status' => 'returned',
            'date_from' => $dayOne->toDateString(),
            'date_to' => $dayOne->toDateString(),
        ], $library->filters);

        $libraryPreview = $this->actingAs($registrar)->get(route('reports.custom.preview', $library))->assertOk();
        $libraryPreview->assertSee('Library circulation')
            ->assertSee('Library title: Algebra Textbook')
            ->assertSee('Loan status: Returned')
            ->assertSee('SRC-001')
            ->assertDontSee('SRC-002')
            ->assertDontSee('OTH-001')
            ->assertDontSee('Physics Notes');
        $libraryPreview->assertViewHas('preview', fn ($result) => $result['total'] === 1
            && $result['columns'] === ['Student number', 'Student', 'Title', 'Barcode', 'Borrowed', 'Due', 'Returned', 'Status', 'Fine', 'Renewals', 'Accrued fine days']
            && $result['rows'][0][0] === 'SRC-001'
            && $result['rows'][0][2] === 'Algebra Textbook'
            && $result['rows'][0][3] === 'SRC-LIB-001'
            && $result['rows'][0][4] === $dayOne->toDateString()
            && $result['rows'][0][5] === $dayOne->copy()->addDays(14)->toDateString()
            && $result['rows'][0][6] === $dayOne->copy()->addDays(10)->toDateString()
            && $result['rows'][0][7] === 'returned'
            && (float) $result['rows'][0][8] === 0.0
            && $result['rows'][0][9] === 1
            && $result['rows'][0][10] === 0);

        $libraryCsv = $this->actingAs($registrar)->get(route('reports.custom.export', $library))->assertOk();
        $libraryRows = $this->csvRows($libraryCsv->streamedContent());
        $this->assertSame(['Student number', 'Student', 'Title', 'Barcode', 'Borrowed', 'Due', 'Returned', 'Status', 'Fine', 'Renewals', 'Accrued fine days'], $libraryRows[0]);
        $this->assertCount(2, $libraryRows);
        $this->assertSame('SRC-001', $libraryRows[1][0]);
        $this->assertSame('Ada Lovelace', $libraryRows[1][1]);
        $this->assertSame('Algebra Textbook', $libraryRows[1][2]);
        $this->assertSame('SRC-LIB-001', $libraryRows[1][3]);
        $this->assertSame('returned', $libraryRows[1][7]);

        $this->actingAs($registrar)
            ->post(route('reports.custom.snapshot', $library))
            ->assertRedirect(route('reports.custom.preview', $library))
            ->assertSessionHas('success', 'Local Standalone HTML snapshot generated with 1 row(s).');

        $libraryHtmlPath = "reports/{$school->id}/definition-{$library->id}.html";
        $libraryHtml = (string) Storage::disk('local')->get($libraryHtmlPath);
        $this->assertStringContainsString('Algebra Textbook', $libraryHtml);
        $this->assertStringContainsString('SRC-001', $libraryHtml);
        $this->assertStringNotContainsString('OTH-001', $libraryHtml);

        $this->actingAs($registrar)->put(route('reports.custom.update', $library), $this->payload([
            'name' => 'Returned algebra loans',
            'type' => 'library',
            'snapshot_format' => 'html',
            'filters' => [
                'library_title_id' => $physicsTitle->id,
                'loan_status' => 'borrowed',
                'date_from' => $dayFive->toDateString(),
                'date_to' => $dayFive->toDateString(),
            ],
        ]))->assertRedirect(route('reports.custom.index'))
            ->assertSessionHas('success', 'Custom report updated. The previous local snapshot was cleared because the definition changed.');

        $library->refresh();
        $this->assertFalse(Storage::disk('local')->exists($libraryHtmlPath));
        $this->assertStringContainsString('Physics Notes', (string) $this->actingAs($registrar)->get(route('reports.custom.preview', $library))->assertOk()->getContent());
        $this->actingAs($registrar)->get(route('reports.custom.preview', $library))
            ->assertOk()
            ->assertSee('Library title: Physics Notes')
            ->assertSee('Loan status: Borrowed')
            ->assertSee('SRC-002')
            ->assertDontSee('SRC-001');
        $this->actingAs($registrar)->get(route('reports.custom.export', ['definition' => $library, 'format' => 'html']))
            ->assertOk()
            ->assertSee('Physics Notes')
            ->assertSee('SRC-002')
            ->assertDontSee('OTH-001');

        // Staff attendance source: staff and status filters, range scoping and tenant isolation.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Staff attendance range',
            'type' => 'staff_attendance',
            'filters' => [
                'date_from' => $dayOne->toDateString(),
                'date_to' => $dayFive->toDateString(),
                'academic_year_id' => $data['year']->id,
            ],
        ]))->assertRedirect(route('reports.custom.index'))->assertSessionHasNoErrors();

        $staffAttendance = ReportDefinition::withoutGlobalScopes()->where('name', 'Staff attendance range')->firstOrFail();
        $this->assertSame([
            'date_from' => $dayOne->toDateString(),
            'date_to' => $dayFive->toDateString(),
        ], $staffAttendance->filters);

        $staffPreview = $this->actingAs($registrar)->get(route('reports.custom.preview', $staffAttendance))->assertOk();
        $staffPreview->assertSee('Staff attendance')
            ->assertSee('SRC-S001')
            ->assertSee('SRC-S002')
            ->assertDontSee('OTH-S001')
            ->assertDontSee('Remote');
        $staffPreview->assertViewHas('preview', fn ($result) => $result['total'] === 3
            && $result['columns'] === ['Date', 'Employee number', 'Staff', 'Department', 'Position', 'Status', 'Remarks']);

        $staffCsv = $this->actingAs($registrar)->get(route('reports.custom.export', $staffAttendance))->assertOk();
        $staffRows = $this->csvRows($staffCsv->streamedContent());
        $this->assertSame(['Date', 'Employee number', 'Staff', 'Department', 'Position', 'Status', 'Remarks'], $staffRows[0]);
        $this->assertCount(4, $staffRows);
        $presentRow = collect(array_slice($staffRows, 1))->first(fn ($row) => $row[5] === 'present');
        $this->assertSame([
            $dayOne->toDateString(),
            'SRC-S001',
            'Dawit Bekele',
            'Finance',
            'Accountant',
            'present',
            'Arrived early',
        ], $presentRow);

        $this->actingAs($registrar)->put(route('reports.custom.update', $staffAttendance), $this->payload([
            'name' => 'Staff attendance range',
            'type' => 'staff_attendance',
            'filters' => [
                'staff_id' => $staffDawit->id,
                'staff_attendance_status' => 'present',
                'date_from' => $dayOne->toDateString(),
                'date_to' => $dayOne->toDateString(),
            ],
        ]))->assertRedirect(route('reports.custom.index'));

        $this->actingAs($registrar)->get(route('reports.custom.preview', $staffAttendance))
            ->assertOk()
            ->assertSee('Staff member: Dawit Bekele')
            ->assertSee('Staff attendance status: Present')
            ->assertSee('Arrived early')
            ->assertDontSee('Approved leave')
            ->assertViewHas('preview', fn ($result) => $result['total'] === 1);

        // Staff leave source: overlapping date ranges, types, statuses and approver display.
        $this->actingAs($registrar)->post(route('reports.custom.store'), $this->payload([
            'name' => 'Pending sick leave',
            'type' => 'staff_leave',
            'filters' => [
                'staff_id' => $staffMarta->id,
                'leave_type' => 'sick',
                'leave_status' => 'pending',
                'date_from' => $dayFive->toDateString(),
                'date_to' => $dayFive->toDateString(),
                'category' => 'school_fees',
            ],
        ]))->assertRedirect(route('reports.custom.index'))->assertSessionHasNoErrors();

        $staffLeave = ReportDefinition::withoutGlobalScopes()->where('name', 'Pending sick leave')->firstOrFail();
        $this->assertSame([
            'staff_id' => $staffMarta->id,
            'leave_type' => 'sick',
            'leave_status' => 'pending',
            'date_from' => $dayFive->toDateString(),
            'date_to' => $dayFive->toDateString(),
        ], $staffLeave->filters);

        $leavePreview = $this->actingAs($registrar)->get(route('reports.custom.preview', $staffLeave))->assertOk();
        $leavePreview->assertSee('Staff leave')
            ->assertSee('Staff member: Marta Alemu')
            ->assertSee('Leave type: Sick leave')
            ->assertSee('Leave status: Pending')
            ->assertSee('SRC-S002')
            ->assertSee('Flu')
            ->assertDontSee('Family visit')
            ->assertDontSee('OTH-S001');
        $leavePreview->assertViewHas('preview', fn ($result) => $result['total'] === 1
            && $result['columns'] === ['Employee number', 'Staff', 'Department', 'Leave type', 'Start date', 'End date', 'Days', 'Status', 'Reason', 'Approved by']
            && $result['rows'][0][0] === 'SRC-S002'
            && $result['rows'][0][3] === 'sick'
            && $result['rows'][0][4] === $dayFive->copy()->subDay()->toDateString()
            && $result['rows'][0][5] === $dayFive->copy()->addDay()->toDateString()
            && $result['rows'][0][6] === 3
            && $result['rows'][0][7] === 'pending'
            && $result['rows'][0][9] === '');

        $leaveCsv = $this->actingAs($registrar)->get(route('reports.custom.export', $staffLeave))->assertOk();
        $leaveRows = $this->csvRows($leaveCsv->streamedContent());
        $this->assertSame(['Employee number', 'Staff', 'Department', 'Leave type', 'Start date', 'End date', 'Days', 'Status', 'Reason', 'Approved by'], $leaveRows[0]);
        $this->assertCount(2, $leaveRows);
        $this->assertSame([
            'SRC-S002',
            'Marta Alemu',
            'Library',
            'sick',
            $dayFive->copy()->subDay()->toDateString(),
            $dayFive->copy()->addDay()->toDateString(),
            '3',
            'pending',
            'Flu',
            '',
        ], $leaveRows[1]);

        $this->actingAs($registrar)->put(route('reports.custom.update', $staffLeave), $this->payload([
            'name' => 'Pending sick leave',
            'type' => 'staff_leave',
            'filters' => [
                'leave_type' => 'annual',
                'leave_status' => 'approved',
                'date_from' => $dayOne->toDateString(),
                'date_to' => $dayOne->toDateString(),
            ],
        ]))->assertRedirect(route('reports.custom.index'));

        $annualPreview = $this->actingAs($registrar)->get(route('reports.custom.preview', $staffLeave))->assertOk();
        $annualPreview->assertSee('Leave type: Annual leave')
            ->assertSee('Leave status: Approved')
            ->assertSee('Family visit')
            ->assertSee($registrar->name)
            ->assertDontSee('Flu');
        $annualPreview->assertViewHas('preview', fn ($result) => $result['total'] === 1
            && $result['rows'][0][0] === 'SRC-S001'
            && $result['rows'][0][3] === 'annual'
            && $result['rows'][0][6] === 3
            && $result['rows'][0][7] === 'approved'
            && $result['rows'][0][9] === $registrar->name);

        // Other-school users cannot preview or export definitions using the new sources.
        $this->actingAs($otherRegistrar)->get(route('reports.custom.preview', $library))->assertNotFound();
        $this->actingAs($otherRegistrar)->get(route('reports.custom.export', $library))->assertNotFound();
        $this->actingAs($otherRegistrar)->get(route('reports.custom.preview', $staffAttendance))->assertNotFound();
        $this->actingAs($otherRegistrar)->get(route('reports.custom.export', $staffLeave))->assertNotFound();
    }
}
