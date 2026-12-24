<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\GradeLevel;
use App\Models\QuestionOption;
use App\Models\School;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Services\AikenExamImporter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExamPaperAndAikenImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function exam(School $school, array $structure, array $overrides = []): Exam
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

    /**
     * @return array{year: AcademicYear, grade: GradeLevel, section: Section, subject: Subject, term: AcademicTerm}
     */
    protected function teacherForSection(School $school, array $structure): array
    {
        $user = $this->userWithRole($school, 'teacher');
        $teacher = Teacher::factory()->forSchool($school)->create(['user_id' => $user->id]);

        return ['user' => $user, 'teacher' => $teacher];
    }

    protected function assignTeacherToSection(array $teacherData, School $school, array $structure): void
    {
        TeacherAssignment::query()->create([
            'school_id' => $school->id,
            'teacher_id' => $teacherData['teacher']->id,
            'subject_id' => $structure['subject']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'academic_year_id' => $structure['year']->id,
        ]);
    }

    /**
     * Build a ZIP archive in memory.
     *
     * @param  array<string, string>  $entries
     */
    protected function zipBytes(array $entries): string
    {
        $data = '';
        $central = '';

        foreach ($entries as $name => $contents) {
            $offset = strlen($data);
            $size = strlen($contents);
            $crc = crc32($contents);
            $nameLength = strlen($name);

            $data .= pack(
                'VvvvvvVVVvv',
                0x04034B50,
                20,
                0,
                0,
                0,
                0,
                $crc,
                $size,
                $size,
                $nameLength,
                0
            ).$name.$contents;

            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50,
                20,
                20,
                0,
                0,
                0,
                0,
                $crc,
                $size,
                $size,
                $nameLength,
                0,
                0,
                0,
                0,
                0,
                $offset
            ).$name;
        }

        $count = count($entries);

        return $data.$central.pack(
            'VvvvvVVv',
            0x06054B50,
            0,
            0,
            $count,
            $count,
            strlen($central),
            strlen($data),
            0
        );
    }

    public function test_exam_paper_upload_download_replace_and_delete_lifecycle(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $exam = $this->exam($school, $structure);
        $officer = $this->userWithRole($school, 'exam_officer');

        $first = UploadedFile::fake()->createWithContent('algebra.pdf', "%PDF-1.4\n% first version\n");

        $this->actingAs($officer)
            ->post(route('exams.paper.store', $exam), ['paper' => $first])
            ->assertRedirect()
            ->assertSessionHas('success', 'Exam paper uploaded.');

        $exam->refresh();

        $this->assertNotNull($exam->paper_path);
        $this->assertStringStartsWith('exams/papers/', $exam->paper_path);
        $this->assertSame('algebra.pdf', $exam->paper_original_name);
        $this->assertSame('application/pdf', $exam->paper_mime_type);
        $this->assertGreaterThan(0, $exam->paper_size_bytes);
        $this->assertSame($officer->id, $exam->paper_uploaded_by);
        $this->assertNotNull($exam->paper_uploaded_at);
        Storage::disk('local')->assertExists($exam->paper_path);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'exam.paper_uploaded',
            'model_type' => Exam::class,
            'model_id' => $exam->id,
        ]);

        $download = $this->actingAs($officer)->get(route('exams.paper.download', $exam));
        $download->assertOk();
        $download->assertHeader('X-Content-Type-Options', 'nosniff');
        $download->assertHeader('Content-Type', 'application/pdf');
        $download->assertDownload('algebra.pdf');

        $oldPath = $exam->paper_path;
        $second = UploadedFile::fake()->createWithContent('algebra-v2.pdf', "%PDF-1.4\n% second version\n");

        $this->actingAs($officer)
            ->post(route('exams.paper.store', $exam), ['paper' => $second])
            ->assertRedirect()
            ->assertSessionHas('success');

        $exam->refresh();
        $newPath = $exam->paper_path;

        $this->assertNotSame($oldPath, $newPath);
        $this->assertSame('algebra-v2.pdf', $exam->paper_original_name);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);
        $this->assertSame(2, AuditLog::query()->where('action', 'exam.paper_uploaded')->count());

        $this->actingAs($officer)
            ->delete(route('exams.paper.destroy', $exam))
            ->assertRedirect()
            ->assertSessionHas('success', 'Exam paper removed.');

        $exam->refresh();
        $this->assertNull($exam->paper_path);
        $this->assertNull($exam->paper_original_name);
        $this->assertNull($exam->paper_mime_type);
        $this->assertNull($exam->paper_size_bytes);
        $this->assertNull($exam->paper_uploaded_by);
        $this->assertNull($exam->paper_uploaded_at);
        Storage::disk('local')->assertMissing($newPath);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'exam.paper_deleted',
            'model_type' => Exam::class,
            'model_id' => $exam->id,
        ]);
    }

    public function test_exam_paper_accepts_pdf_legacy_doc_and_docx_only(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $officer = $this->userWithRole($school, 'exam_officer');

        $legacyDoc = UploadedFile::fake()->createWithContent(
            'paper.doc',
            "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 200),
        );

        $exam = $this->exam($school, $structure, ['title' => 'Legacy format']);
        $this->actingAs($officer)
            ->post(route('exams.paper.store', $exam), ['paper' => $legacyDoc])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('application/msword', $exam->fresh()->paper_mime_type);

        $docx = UploadedFile::fake()->createWithContent(
            'paper.docx',
            $this->zipBytes([
                '[Content_Types].xml' => '<?xml version="1.0"?><Types/>',
                'word/document.xml' => '<w:document/>',
            ]),
        );

        $docxExam = $this->exam($school, $structure, ['title' => 'DOCX format']);
        $this->actingAs($officer)
            ->post(route('exams.paper.store', $docxExam), ['paper' => $docx])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            $docxExam->fresh()->paper_mime_type,
        );

        $invalid = UploadedFile::fake()->createWithContent('fake.pdf', 'not a pdf document');
        $this->actingAs($officer)
            ->post(route('exams.paper.store', $exam), ['paper' => $invalid])
            ->assertSessionHasErrors('paper');

        $php = UploadedFile::fake()->createWithContent('paper.php', '<?php echo 1;');
        $this->actingAs($officer)
            ->post(route('exams.paper.store', $exam), ['paper' => $php])
            ->assertSessionHasErrors('paper');

        $doubleExtension = UploadedFile::fake()->createWithContent('paper.php.pdf', "%PDF-1.4\n% valid\n");
        $this->actingAs($officer)
            ->post(route('exams.paper.store', $exam), ['paper' => $doubleExtension])
            ->assertSessionHasErrors('paper');

        $this->assertSame('paper.doc', $exam->fresh()->paper_original_name);
    }

    public function test_exam_paper_enforces_permissions_section_authorization_and_tenant_isolation(): void
    {
        Storage::fake('local');

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $exam = $this->exam($school, $structure);
        $officer = $this->userWithRole($school, 'exam_officer');
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);
        $pdf = fn (string $name = 'paper.pdf') => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n% valid\n");

        $this->actingAs($studentUser)
            ->post(route('exams.paper.store', $exam), ['paper' => $pdf()])
            ->assertForbidden();
        $this->actingAs($studentUser)
            ->get(route('exams.paper.download', $exam))
            ->assertForbidden();

        $teacherData = $this->teacherForSection($school, $structure);

        $this->actingAs($teacherData['user'])
            ->post(route('exams.paper.store', $exam), ['paper' => $pdf()])
            ->assertForbidden();

        $this->assignTeacherToSection($teacherData, $school, $structure);

        $this->actingAs($teacherData['user'])
            ->post(route('exams.paper.store', $exam), ['paper' => $pdf('assigned.pdf')])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('assigned.pdf', $exam->fresh()->paper_original_name);

        $otherSchool = School::factory()->create();
        $otherStructure = $this->academicSetup($otherSchool);
        $otherExam = $this->exam($otherSchool, $otherStructure);
        $this->actingAs($officer)
            ->post(route('exams.paper.store', $otherExam), ['paper' => $pdf()])
            ->assertNotFound();
        $this->actingAs($officer)
            ->get(route('exams.paper.download', $otherExam))
            ->assertNotFound();
    }

    public function test_aiken_import_parses_questions_continues_numbering_and_accepts_txt_upload(): void
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $exam = $this->exam($school, $structure);
        $officer = $this->userWithRole($school, 'exam_officer');

        $text = "\xEF\xBB\xBFWhat is 2 + 2?\r\nA) 3\r\nB) 4\r\nC) 5\r\nANSWER: B\r\n\r\n"
            ."Second question\r\nChoose one:\r\nA. First\r\nB. Second\r\nANSWER: a\r\n";

        $parsed = app(AikenExamImporter::class)->parse($text);
        $this->assertSame([], $parsed['errors']);
        $this->assertCount(2, $parsed['questions']);
        $this->assertSame('B', $parsed['questions'][0]['answer']);
        $this->assertSame(['A' => '3', 'B' => '4', 'C' => '5'], $parsed['questions'][0]['options']);
        $this->assertSame("Second question\nChoose one:", $parsed['questions'][1]['question_text']);
        $this->assertSame('A', $parsed['questions'][1]['answer']);

        ExamQuestion::withoutGlobalScopes()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'question_no' => 5,
            'question_type' => 'short_answer',
            'question_text' => 'Existing question',
            'marks' => 1,
        ]);

        $this->actingAs($officer)
            ->post(route('exams.questions.import', $exam), [
                'text' => $text,
                'marks' => 2.5,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Imported 2 multiple-choice question(s) from Aiken text.');

        $questions = ExamQuestion::withoutGlobalScopes()->where('exam_id', $exam->id)->orderBy('question_no')->get();
        $this->assertSame([5, 6, 7], $questions->pluck('question_no')->all());

        $firstImported = $questions->firstWhere('question_no', 6);
        $this->assertSame('mcq', $firstImported->question_type);
        $this->assertSame(2.5, (float) $firstImported->marks);
        $this->assertSame('What is 2 + 2?', $firstImported->question_text);
        $this->assertCount(3, $firstImported->options);
        $this->assertSame('B', $firstImported->options->firstWhere('is_correct', true)->label);

        $secondImported = $questions->firstWhere('question_no', 7);
        $this->assertCount(2, $secondImported->options);
        $this->assertSame('A', $secondImported->options->firstWhere('is_correct', true)->label);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'exam.questions_imported',
            'model_type' => Exam::class,
            'model_id' => $exam->id,
        ]);

        $file = UploadedFile::fake()->createWithContent(
            'questions.txt',
            "Third question\nA) Yes\nB) No\nANSWER: A\n",
        );

        $this->actingAs($officer)
            ->post(route('exams.questions.import', $exam), [
                'file' => $file,
                'marks' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Imported 1 multiple-choice question(s) from Aiken text.');

        $this->assertDatabaseHas('exam_questions', [
            'exam_id' => $exam->id,
            'question_no' => 8,
            'question_text' => 'Third question',
        ]);
    }

    public function test_aiken_import_reports_structured_errors_and_writes_nothing_on_failure(): void
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $exam = $this->exam($school, $structure);
        $officer = $this->userWithRole($school, 'exam_officer');

        $text = implode("\n\n", [
            "Valid question\nA) Yes\nB) No\nANSWER: A",
            "Missing answer\nA) One\nB) Two",
            "Bad answer format\nA) One\nB) Two\nANSWER: AB",
            "Answer outside options\nA) One\nB) Two\nANSWER: D",
            "Duplicate option\nA) One\nA) Two\nB) Three\nANSWER: A",
            "Single option\nA) Only\nANSWER: A",
            "Empty option\nA)\nB) Two\nANSWER: B",
            "Junk after option\nA) One\nB) Two\nUnexpected trailing line\nANSWER: A",
            "A) Option only without stem\nB) Another\nANSWER: A",
        ]);

        $parsed = app(AikenExamImporter::class)->parse($text);
        $this->assertCount(1, $parsed['questions']);
        $this->assertSame('Valid question', $parsed['questions'][0]['question_text']);
        $this->assertNotEmpty($parsed['errors']);
        $this->assertCount(8, $parsed['errors']);

        foreach ($parsed['errors'] as $error) {
            $this->assertArrayHasKey('question', $error);
            $this->assertArrayHasKey('line', $error);
            $this->assertArrayHasKey('message', $error);
            $this->assertIsInt($error['line']);
            $this->assertGreaterThan(0, $error['line']);
            $this->assertIsString($error['message']);
        }

        $messages = array_column($parsed['errors'], 'message', 'question');
        $this->assertStringContainsString('Missing ANSWER', $messages[2]);
        $this->assertStringContainsString('single option letter', $messages[3]);
        $this->assertStringContainsString('does not match', $messages[4]);
        $this->assertStringContainsString('appears more than once', $messages[5]);
        $this->assertStringContainsString('At least two answer options', $messages[6]);
        $this->assertStringContainsString('Option A is empty', $messages[7]);
        $this->assertStringContainsString('Unrecognized line after answer options', $messages[8]);
        $this->assertStringContainsString('Question text is missing', $messages[9]);

        $this->actingAs($officer)
            ->post(route('exams.questions.import', $exam), ['text' => $text])
            ->assertRedirect()
            ->assertSessionHasErrors('aiken')
            ->assertSessionHas('aiken_errors', function ($errors) {
                $this->assertIsArray($errors);
                $this->assertSame([2, 3, 4, 5, 6, 7, 8, 9], array_values(array_unique(array_filter(array_column($errors, 'question')))));

                return true;
            });

        $this->assertSame(0, ExamQuestion::withoutGlobalScopes()->where('exam_id', $exam->id)->count());
        $this->assertSame(0, QuestionOption::query()->count());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'exam.questions_imported']);
    }

    public function test_aiken_import_enforces_maximum_questions_and_utf8_validation(): void
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $exam = $this->exam($school, $structure);
        $officer = $this->userWithRole($school, 'exam_officer');
        $importer = app(AikenExamImporter::class);

        $blocks = [];

        for ($i = 1; $i <= 501; $i++) {
            $blocks[] = "Question {$i}\nA) One\nB) Two\nANSWER: A";
        }

        $overLimit = $importer->parse(implode("\n\n", $blocks));
        $this->assertSame([], $overLimit['questions']);
        $this->assertStringContainsString('at most 500 questions', $overLimit['errors'][0]['message']);
        $this->assertNull($overLimit['errors'][0]['question']);
        $this->assertNull($overLimit['errors'][0]['line']);

        $this->actingAs($officer)
            ->post(route('exams.questions.import', $exam), ['text' => implode("\n\n", array_slice($blocks, 0, 501))])
            ->assertRedirect()
            ->assertSessionHasErrors('aiken');

        $invalidUtf8 = UploadedFile::fake()->createWithContent('bad.txt', "\xFF\xFE\x00invalid");
        $this->actingAs($officer)
            ->post(route('exams.questions.import', $exam), ['file' => $invalidUtf8])
            ->assertSessionHasErrors('file');

        $wrongExtension = UploadedFile::fake()->createWithContent('questions.csv', "Question\nA) One\nB) Two\nANSWER: A");
        $this->actingAs($officer)
            ->post(route('exams.questions.import', $exam), ['file' => $wrongExtension])
            ->assertSessionHasErrors('file');

        $this->actingAs($officer)
            ->post(route('exams.questions.import', $exam), [])
            ->assertSessionHasErrors('text');

        $this->assertSame(0, ExamQuestion::withoutGlobalScopes()->where('exam_id', $exam->id)->count());
    }

    public function test_aiken_import_enforces_permissions_section_authorization_and_tenant_isolation(): void
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $exam = $this->exam($school, $structure);
        $officer = $this->userWithRole($school, 'exam_officer');
        $text = "Question\nA) One\nB) Two\nANSWER: A";

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);

        $this->actingAs($studentUser)
            ->post(route('exams.questions.import', $exam), ['text' => $text])
            ->assertForbidden();

        $teacherData = $this->teacherForSection($school, $structure);

        $this->actingAs($teacherData['user'])
            ->post(route('exams.questions.import', $exam), ['text' => $text])
            ->assertForbidden();
        $this->assertSame(0, ExamQuestion::withoutGlobalScopes()->where('exam_id', $exam->id)->count());

        $this->assignTeacherToSection($teacherData, $school, $structure);

        $this->actingAs($teacherData['user'])
            ->post(route('exams.questions.import', $exam), ['text' => $text])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(1, ExamQuestion::withoutGlobalScopes()->where('exam_id', $exam->id)->count());

        $otherSchool = School::factory()->create();
        $otherStructure = $this->academicSetup($otherSchool);
        $otherExam = $this->exam($otherSchool, $otherStructure);

        $this->actingAs($officer)
            ->post(route('exams.questions.import', $otherExam), ['text' => $text])
            ->assertNotFound();

        $this->assertSame(0, ExamQuestion::withoutGlobalScopes()->where('exam_id', $otherExam->id)->count());
    }
}
