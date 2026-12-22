<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExamMarkImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_import_wizard_permissions_template_tenant_and_ownership_boundaries(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $exam = $this->exam($school, $structure);

        $officer = $this->userWithRole($school, 'exam_officer');
        $otherOfficerSameSchool = $this->userWithRole($school, 'exam_officer');
        $otherSchoolOfficer = $this->userWithRole($otherSchool, 'exam_officer');
        $finance = $this->userWithRole($school, 'finance_officer');

        // Only roles with exams.marks can use the wizard and template.
        $this->actingAs($finance)->get(route('exams.marks.import.form', $exam))->assertForbidden();
        $this->actingAs($finance)->get(route('exams.marks.import.template', $exam))->assertForbidden();
        $this->actingAs($finance)->post(route('exams.marks.import.analyze', $exam))->assertForbidden();

        $this->actingAs($officer)
            ->get(route('exams.marks.import.form', $exam))
            ->assertOk()
            ->assertSee('Upload marks CSV file')
            ->assertSee('Midterm Algebra');

        $this->actingAs($officer)
            ->get(route('exams.show', $exam))
            ->assertOk()
            ->assertSee('Import CSV');

        $template = $this->actingAs($officer)->get(route('exams.marks.import.template', $exam));
        $template->assertOk();
        $this->assertStringContainsString('text/csv', strtolower((string) $template->headers->get('content-type')));
        $templateCsv = $template->streamedContent();
        $this->assertStringContainsString('student_number,roll_number,marks_obtained,absent,remarks', $templateCsv);
        $this->assertStringContainsString('SCH-2026-0001', $templateCsv);

        // Cross-school exam access is a 404, and empty files are rejected.
        $this->actingAs($otherSchoolOfficer)
            ->get(route('exams.marks.import.form', $exam))
            ->assertNotFound();
        $this->actingAs($officer)->post(route('exams.marks.import.analyze', $exam), [
            'file' => UploadedFile::fake()->createWithContent('empty.csv', ''),
        ])->assertSessionHasErrors('file');

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $csv = "student_number,marks_obtained\n{$student->student_number},75\n";

        $response = $this->actingAs($officer)->post(route('exams.marks.import.analyze', $exam), [
            'file' => UploadedFile::fake()->createWithContent('marks.csv', $csv),
        ]);
        $response->assertRedirect();
        $token = $this->tokenFromLocation((string) $response->headers->get('Location'));
        $this->assertNotSame('', $token);

        $this->actingAs($officer)
            ->get(route('exams.marks.import.form', ['exam' => $exam, 'token' => $token]))
            ->assertOk()
            ->assertSee('Map CSV columns');

        // Another user in the same school and a user in another school cannot use the token.
        $this->actingAs($otherOfficerSameSchool)
            ->get(route('exams.marks.import.form', ['exam' => $exam, 'token' => $token]))
            ->assertNotFound();
        $this->actingAs($otherOfficerSameSchool)
            ->get(route('exams.marks.import.errors', [$exam, $token]))
            ->assertNotFound();
        $this->actingAs($otherSchoolOfficer)
            ->get(route('exams.marks.import.form', ['exam' => $exam, 'token' => $token]))
            ->assertNotFound();
        $this->actingAs($officer)
            ->get(route('exams.marks.import.form', ['exam' => $exam, 'token' => 'not-a-valid-token']))
            ->assertNotFound();

        // A token uploaded for another exam cannot be previewed against this exam.
        $secondExam = $this->exam($school, $structure, ['title' => 'Second Algebra Test']);
        $this->actingAs($officer)
            ->post(route('exams.marks.import.preview', $secondExam), [
                'token' => $token,
                'mapping' => [0 => 'student_number', 1 => 'marks_obtained'],
            ])->assertNotFound();
    }

    public function test_mapping_preview_error_report_and_confirm_update_and_create_marks(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $officer = $this->userWithRole($school, 'exam_officer');
        $priorEnterer = $this->userWithRole($school, 'teacher');

        $existingStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Existing',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $absentStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Absent',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $tooHighStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'High',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $this->setRollNumber($existingStudent, $structure['section']->id, '01');
        $this->setRollNumber($absentStudent, $structure['section']->id, '02');
        $this->setRollNumber($tooHighStudent, $structure['section']->id, '03');

        $exam = $this->exam($school, $structure);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $existingStudent->id,
            'marks_obtained' => 55,
            'is_absent' => false,
            'remarks' => 'Prior remark',
            'entered_by' => $priorEnterer->id,
            'updated_by' => $priorEnterer->id,
        ]);

        $csv = "\xEF\xBB\xBFStudent Number,Roll No,Marks,Is Absent,Remarks,Extra Column\n"
            ."{$existingStudent->student_number},,88.5,no,Improved,ignored\n"
            .",02,,yes,Medical leave,ignored\n"
            ."NOPE-999,,40,no,,ignored\n"
            ."{$existingStudent->student_number},,10,no,,ignored\n"
            ."{$tooHighStudent->student_number},,120,no,,ignored\n";

        $analyze = $this->actingAs($officer)->post(route('exams.marks.import.analyze', $exam), [
            'file' => UploadedFile::fake()->createWithContent('marks.csv', $csv),
        ]);
        $analyze->assertRedirect();
        $token = $this->tokenFromLocation((string) $analyze->headers->get('Location'));

        $mapping = [
            0 => 'student_number',
            1 => 'roll_number',
            2 => 'marks_obtained',
            3 => 'absent',
            4 => 'remarks',
            5 => '',
        ];

        // Duplicate mapping is rejected before any preview or import.
        $duplicate = $mapping;
        $duplicate[1] = 'student_number';
        $this->actingAs($officer)->post(route('exams.marks.import.preview', $exam), [
            'token' => $token,
            'mapping' => $duplicate,
        ])->assertRedirect(route('exams.marks.import.form', ['exam' => $exam, 'token' => $token]))
            ->assertSessionHasErrors('mapping');

        // Mapping needs at least one identifier and one mark/absence field.
        $this->actingAs($officer)->post(route('exams.marks.import.preview', $exam), [
            'token' => $token,
            'mapping' => [0 => '', 1 => '', 2 => 'marks_obtained', 3 => 'absent', 4 => 'remarks', 5 => ''],
        ])->assertSessionHasErrors('mapping');
        $this->actingAs($officer)->post(route('exams.marks.import.preview', $exam), [
            'token' => $token,
            'mapping' => [0 => 'student_number', 1 => 'roll_number', 2 => '', 3 => '', 4 => 'remarks', 5 => ''],
        ])->assertSessionHasErrors('mapping');

        // Valid mapping runs a dry-run only: no mark rows change yet.
        $this->actingAs($officer)->post(route('exams.marks.import.preview', $exam), [
            'token' => $token,
            'mapping' => $mapping,
        ])->assertRedirect(route('exams.marks.import.form', ['exam' => $exam, 'token' => $token]))
            ->assertSessionHas('success');

        $existingMark = ExamMark::withoutGlobalScopes()
            ->where('exam_id', $exam->id)
            ->where('student_id', $existingStudent->id)
            ->firstOrFail();
        $this->assertSame(55.0, (float) $existingMark->marks_obtained);
        $this->assertSame('Prior remark', $existingMark->remarks);
        $this->assertSame(1, ExamMark::withoutGlobalScopes()->where('exam_id', $exam->id)->count());

        $previewPage = $this->actingAs($officer)
            ->get(route('exams.marks.import.form', ['exam' => $exam, 'token' => $token]));
        $previewPage->assertOk()
            ->assertSee('Rows with errors')
            ->assertSee('Existing Learner')
            ->assertSee('Absent Learner')
            ->assertSee('was not found among active students')
            ->assertSee('appears more than once in this CSV')
            ->assertSee('must be a number between 0 and 100')
            ->assertSee('Download error report')
            ->assertSee('Import 2 valid mark row(s)');

        $report = $this->actingAs($officer)->get(route('exams.marks.import.errors', [$exam, $token]));
        $report->assertOk();
        $this->assertStringContainsString('text/csv', strtolower((string) $report->headers->get('content-type')));
        $errorCsv = $report->streamedContent();
        $this->assertStringContainsString('Row,Errors,"Student number"', $errorCsv);
        $this->assertStringContainsString('Row 4', $errorCsv);
        $this->assertStringContainsString('NOPE-999', $errorCsv);
        $this->assertStringContainsString('Row 5', $errorCsv);
        $this->assertStringContainsString('Row 6', $errorCsv);
        $this->assertStringNotContainsString('88.5', $errorCsv);

        // Confirm imports only valid rows, updates existing marks (preserving entered_by), audits the batch and deletes temp state.
        $this->actingAs($officer)->post(route('exams.marks.import.confirm', $exam), ['token' => $token])
            ->assertRedirect(route('exams.show', $exam))
            ->assertSessionHas('warning');

        $warning = (string) session('warning');
        $this->assertStringContainsString('2 mark(s) imported.', $warning);
        $this->assertStringContainsString('3 row(s) failed.', $warning);

        $this->assertSame(2, ExamMark::withoutGlobalScopes()->where('exam_id', $exam->id)->count());

        $updated = ExamMark::withoutGlobalScopes()
            ->where('exam_id', $exam->id)
            ->where('student_id', $existingStudent->id)
            ->firstOrFail();
        $this->assertSame(88.5, (float) $updated->marks_obtained);
        $this->assertFalse((bool) $updated->is_absent);
        $this->assertSame('Improved', $updated->remarks);
        $this->assertSame($priorEnterer->id, $updated->entered_by);
        $this->assertSame($officer->id, $updated->updated_by);

        $absent = ExamMark::withoutGlobalScopes()
            ->where('exam_id', $exam->id)
            ->where('student_id', $absentStudent->id)
            ->firstOrFail();
        $this->assertNull($absent->marks_obtained);
        $this->assertTrue((bool) $absent->is_absent);
        $this->assertSame('Medical leave', $absent->remarks);
        $this->assertSame($officer->id, $absent->entered_by);
        $this->assertSame($officer->id, $absent->updated_by);

        $this->assertDatabaseMissing('exam_marks', [
            'exam_id' => $exam->id,
            'student_id' => $tooHighStudent->id,
        ]);
        $this->assertSame('draft', $exam->fresh()->status);
        $this->assertNull($exam->fresh()->published_at);

        $this->assertTrue(AuditLog::query()->where('action', 'exam.marks_imported')->exists());
        $audit = AuditLog::query()->where('action', 'exam.marks_imported')->latest('id')->firstOrFail();
        $this->assertSame($exam->id, $audit->model_id);
        $this->assertSame(2, (int) ($audit->new_values['imported'] ?? 0));
        $this->assertSame(3, (int) ($audit->new_values['failed'] ?? 0));

        // Temporary token state is removed after confirm.
        $this->actingAs($officer)->get(route('exams.marks.import.errors', [$exam, $token]))->assertNotFound();
        $this->actingAs($officer)->post(route('exams.marks.import.confirm', $exam), ['token' => $token])->assertNotFound();
    }

    public function test_confirm_requires_preview_and_row_validation_rejects_bad_values(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $officer = $this->userWithRole($school, 'exam_officer');

        $first = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $second = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->setRollNumber($first, $structure['section']->id, '01');
        $this->setRollNumber($second, $structure['section']->id, '02');

        $exam = $this->exam($school, $structure);

        $csv = "student_number,roll_number,marks_obtained,absent,remarks\n"
            ."{$first->student_number},02,50,no,\n"
            .",02,50,maybe,\n"
            .",01,50,yes,\n"
            .",01,,no,\n"
            .",01,,\n"
            .',01,50,no,'.str_repeat('x', 256)."\n";

        $analyze = $this->actingAs($officer)->post(route('exams.marks.import.analyze', $exam), [
            'file' => UploadedFile::fake()->createWithContent('invalid.csv', $csv),
        ]);
        $analyze->assertRedirect();
        $token = $this->tokenFromLocation((string) $analyze->headers->get('Location'));

        // Confirm before preview is rejected and writes nothing.
        $this->actingAs($officer)->post(route('exams.marks.import.confirm', $exam), ['token' => $token])
            ->assertRedirect(route('exams.marks.import.form', ['exam' => $exam, 'token' => $token]))
            ->assertSessionHas('error');
        $this->assertSame(0, ExamMark::withoutGlobalScopes()->where('exam_id', $exam->id)->count());

        $this->actingAs($officer)->post(route('exams.marks.import.preview', $exam), [
            'token' => $token,
            'mapping' => [0 => 'student_number', 1 => 'roll_number', 2 => 'marks_obtained', 3 => 'absent', 4 => 'remarks'],
        ])->assertRedirect(route('exams.marks.import.form', ['exam' => $exam, 'token' => $token]));

        $page = $this->actingAs($officer)->get(route('exams.marks.import.form', ['exam' => $exam, 'token' => $token]));
        $page->assertOk()
            ->assertSee('student_number and roll_number refer to different students.')
            ->assertSee('absent must be yes/no or 1/0.')
            ->assertSee('marks_obtained must be blank when absent is yes.')
            ->assertSee('marks_obtained is required unless the student is marked absent.')
            ->assertSee('remarks may not be greater than 255 characters.')
            ->assertDontSee('Import 1 valid mark row(s)')
            ->assertSee('No valid rows to import');

        $this->assertSame(0, ExamMark::withoutGlobalScopes()->where('exam_id', $exam->id)->count());
    }

    public function test_published_and_locked_exams_block_imports(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $officer = $this->userWithRole($school, 'exam_officer');
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $exam = $this->exam($school, $structure, [
            'status' => 'published',
            'published_at' => now(),
            'approved_at' => now(),
        ]);

        $csv = "student_number,marks_obtained\n{$student->student_number},70\n";
        $file = UploadedFile::fake()->createWithContent('marks.csv', $csv);

        $this->actingAs($officer)
            ->get(route('exams.marks.import.form', $exam))
            ->assertRedirect(route('exams.show', $exam))
            ->assertSessionHas('error');

        $this->actingAs($officer)
            ->post(route('exams.marks.import.analyze', $exam), ['file' => $file])
            ->assertRedirect(route('exams.show', $exam))
            ->assertSessionHas('error');

        $locked = $this->exam($school, $structure, [
            'title' => 'Locked Exam',
            'status' => 'published',
            'published_at' => now(),
            'approved_at' => now(),
            'locked_at' => now(),
        ]);

        $this->actingAs($officer)
            ->get(route('exams.show', $locked))
            ->assertOk()
            ->assertDontSee('Import CSV');

        $this->actingAs($officer)
            ->get(route('exams.marks.import.form', $locked))
            ->assertRedirect(route('exams.show', $locked))
            ->assertSessionHas('error');

        $this->assertSame(0, ExamMark::withoutGlobalScopes()->whereIn('exam_id', [$exam->id, $locked->id])->count());
    }

    /**
     * @param  array{year: AcademicYear, grade: GradeLevel, section: Section, subject: Subject, term: AcademicTerm}  $structure
     * @param  array<string, mixed>  $overrides
     */
    private function exam(School $school, array $structure, array $overrides = []): Exam
    {
        return Exam::factory()->create(array_merge([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'title' => 'Midterm Algebra',
            'type' => 'midterm',
            'status' => 'draft',
            'max_marks' => 100,
            'pass_marks' => 50,
            'weight' => 100,
        ], $overrides));
    }

    private function setRollNumber(Student $student, int $sectionId, string $rollNumber): void
    {
        StudentEnrollment::withoutGlobalScopes()
            ->where('student_id', $student->id)
            ->where('section_id', $sectionId)
            ->update(['roll_number' => $rollNumber]);
    }

    private function tokenFromLocation(string $location): string
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return (string) ($query['token'] ?? '');
    }
}
