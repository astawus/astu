<?php

namespace Tests\Feature;

use App\Models\AssignmentSubmission;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Lesson;
use App\Models\LmsMaterial;
use App\Models\School;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\UploadScanner;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileUploadSafetyTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function jpegBytes(): string
    {
        $image = UploadedFile::fake()->image('seed.jpg', 20, 20);

        return (string) file_get_contents($image->getRealPath());
    }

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
            'student_number_format' => '{CODE}-{YEAR}-{SEQ:4}',
        ], $overrides);
    }

    public function test_student_photo_and_school_logo_require_real_images_and_store_random_names(): void
    {
        $this->seedAccessControl();
        Storage::fake('local');
        Storage::fake('public');

        $school = School::factory()->create(['code' => 'UP-01']);
        $registrar = $this->userWithRole($school, 'registrar');
        $structure = $this->academicSetup($school);

        $this->actingAs($registrar)
            ->post(route('students.store'), [
                'first_name' => 'Photo',
                'last_name' => 'Learner',
                'gender' => 'female',
                'date_of_birth' => '2011-05-04',
                'academic_year_id' => $structure['year']->id,
                'grade_level_id' => $structure['grade']->id,
                'section_id' => $structure['section']->id,
                'guardian_name' => 'Guardian Photo',
                'guardian_phone' => '+251911223344',
                'guardian_relationship' => 'father',
                'photo' => UploadedFile::fake()->image('portrait.jpg', 120, 120),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $student = Student::query()->where('first_name', 'Photo')->firstOrFail();
        $this->assertSame('local', config('uploads.profiles.student_photo.disk'));
        $this->assertStringStartsWith('students/photos/', $student->photo_path);
        $this->assertStringEndsWith('.jpg', $student->photo_path);
        $this->assertDoesNotMatchRegularExpression('/portrait/', $student->photo_path);
        Storage::disk('local')->assertExists($student->photo_path);

        // A PHP payload hidden behind an image extension is rejected before storage.
        $this->actingAs($registrar)
            ->put(route('students.update', $student), [
                'first_name' => 'Photo',
                'last_name' => 'Learner',
                'gender' => 'female',
                'status' => 'active',
                'photo' => UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo "bad";'),
            ])
            ->assertSessionHasErrors('photo');
        $this->assertSame($student->photo_path, $student->fresh()->photo_path);

        // A valid JPEG with appended executable code is caught by the malware scanner and audited.
        $this->actingAs($registrar)
            ->put(route('students.update', $student), [
                'first_name' => 'Photo',
                'last_name' => 'Learner',
                'gender' => 'female',
                'status' => 'active',
                'photo' => UploadedFile::fake()->createWithContent(
                    'polyglot.jpg',
                    $this->jpegBytes().'<?php echo "bad";'
                ),
            ])
            ->assertSessionHasErrors('photo');
        $this->assertTrue(AuditLog::query()->where('action', 'security.upload_blocked')->exists());
        $this->assertSame($student->photo_path, $student->fresh()->photo_path);

        $admin = $this->userWithRole($school, 'school_admin');
        $this->actingAs($admin)
            ->post(route('settings.school.update'), $this->schoolPayload($school, [
                'logo' => UploadedFile::fake()->image('crest.png', 80, 80),
            ]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $logoPath = $school->fresh()->logo_path;
        $this->assertStringStartsWith('schools/logos/', $logoPath);
        $this->assertStringEndsWith('.png', $logoPath);
        Storage::disk('public')->assertExists($logoPath);

        // A double extension or mismatched image content is rejected and the old logo stays.
        $this->actingAs($admin)
            ->post(route('settings.school.update'), $this->schoolPayload($school, [
                'logo' => UploadedFile::fake()->createWithContent('crest.png', "%PDF-1.4\nnot an image"),
            ]))
            ->assertSessionHasErrors('logo');
        $this->assertSame($logoPath, $school->fresh()->logo_path);
    }

    public function test_library_and_assignment_uploads_enforce_profiles_content_and_scanner(): void
    {
        $this->seedAccessControl();
        Storage::fake('local');

        $school = School::factory()->create();
        $librarian = $this->userWithRole($school, 'librarian');
        $teacher = $this->userWithRole($school, 'teacher');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);
        $course = Course::factory()->published()->create(['school_id' => $school->id]);
        CourseEnrollment::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);

        // Valid PDF is accepted with canonical MIME and a randomized filename.
        $this->actingAs($librarian)
            ->post(route('lms.library.store'), [
                'title' => 'Geometry notes',
                'file' => UploadedFile::fake()->createWithContent('geometry.pdf', "%PDF-1.4\n% geometry\n"),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $material = LmsMaterial::query()->firstOrFail();
        $this->assertSame('application/pdf', $material->mime_type);
        $this->assertSame('geometry.pdf', $material->original_name);
        $this->assertStringEndsWith('.pdf', $material->file_path);
        Storage::disk('local')->assertExists($material->file_path);

        // Extension/content mismatches, blocked double extensions and EICAR test files all fail.
        $this->actingAs($librarian)
            ->post(route('lms.library.store'), [
                'title' => 'Fake PDF',
                'file' => UploadedFile::fake()->createWithContent('fake.pdf', $this->jpegBytes()),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($librarian)
            ->post(route('lms.library.store'), [
                'title' => 'Double extension',
                'file' => UploadedFile::fake()->createWithContent('notes.php.pdf', "%PDF-1.4\n% valid\n"),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($librarian)
            ->post(route('lms.library.store'), [
                'title' => 'Executable',
                'file' => UploadedFile::fake()->createWithContent('notes.php', '<?php echo 1;'),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($librarian)
            ->post(route('lms.library.store'), [
                'title' => 'Infected',
                'file' => UploadedFile::fake()->createWithContent(
                    'infected.pdf',
                    "%PDF-1.4\nX5O!P%@AP[4\\PZX54(P^)7CC)7}\$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!\$H+H*"
                ),
            ])
            ->assertSessionHasErrors('file');

        $this->assertSame(1, LmsMaterial::query()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'security.upload_blocked')->exists());

        // Assignment attachment and submission profiles accept PDFs and reject scripts.
        $this->actingAs($teacher)
            ->post(route('lms.assignments.store', $course), [
                'title' => 'Problem set',
                'max_marks' => 20,
                'attachment' => UploadedFile::fake()->createWithContent('problems.pdf', "%PDF-1.4\n% problems\n"),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $assignment = $course->assignments()->firstOrFail();
        $this->assertStringEndsWith('.pdf', $assignment->attachment_path);
        Storage::disk('local')->assertExists($assignment->attachment_path);

        $this->actingAs($studentUser)
            ->post(route('lms.assignments.submit', $assignment), [
                'content' => 'Answers in the attached PDF',
                'file' => UploadedFile::fake()->createWithContent('answers.pdf', "%PDF-1.4\n% answers\n"),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $submission = AssignmentSubmission::query()->firstOrFail();
        $this->assertSame('answers.pdf', $submission->original_name);
        $this->assertStringEndsWith('.pdf', $submission->file_path);
        Storage::disk('local')->assertExists($submission->file_path);

        $this->actingAs($studentUser)
            ->post(route('lms.assignments.submit', $assignment), [
                'file' => UploadedFile::fake()->createWithContent('answers.html.pdf', "%PDF-1.4\n% sneaky\n"),
            ])
            ->assertSessionHasErrors('file');
        $this->assertSame($submission->file_path, $submission->fresh()->file_path);
    }

    public function test_csv_import_uses_the_same_text_profile_and_blocks_scripts_binaries_and_bad_names(): void
    {
        $this->seedAccessControl();
        Storage::fake('local');

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');

        $this->actingAs($registrar)
            ->post(route('students.import.analyze'), [
                'academic_year_id' => $structure['year']->id,
                'file' => UploadedFile::fake()->createWithContent(
                    'students.csv',
                    "first_name,last_name\nScript,Learner\n<?php echo 1;"
                ),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($registrar)
            ->post(route('students.import.analyze'), [
                'academic_year_id' => $structure['year']->id,
                'file' => UploadedFile::fake()->createWithContent('students.csv', "first_name,last_name\nBinary\x00Learner\n"),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($registrar)
            ->post(route('students.import.analyze'), [
                'academic_year_id' => $structure['year']->id,
                'file' => UploadedFile::fake()->createWithContent('students.php.csv', "first_name,last_name\nName,Learner\n"),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($registrar)
            ->post(route('students.import.analyze'), [
                'academic_year_id' => $structure['year']->id,
                'file' => UploadedFile::fake()->createWithContent('students.csv', ''),
            ])
            ->assertSessionHasErrors('file');

        $this->assertTrue(AuditLog::query()->where('action', 'security.upload_blocked')->exists());
    }

    public function test_optional_external_scanner_fails_closed_and_custom_scanner_blocks_upload(): void
    {
        $this->seedAccessControl();
        Storage::fake('local');

        $school = School::factory()->create();
        $librarian = $this->userWithRole($school, 'librarian');

        config(['uploads.scanner.command' => 'iems-scanner-command-that-does-not-exist -- {file}']);

        $this->actingAs($librarian)
            ->post(route('lms.library.store'), [
                'title' => 'Scanner unavailable',
                'file' => UploadedFile::fake()->createWithContent('report.pdf', "%PDF-1.4\n% clean pdf\n"),
            ])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, LmsMaterial::query()->count());

        config(['uploads.scanner.command' => null]);

        $this->app->instance(UploadScanner::class, new class extends UploadScanner
        {
            public function scan(string $path): ?string
            {
                return 'The file failed malware scanning (custom scanner verdict).';
            }
        });

        $this->actingAs($librarian)
            ->post(route('lms.library.store'), [
                'title' => 'Custom scanner blocked',
                'file' => UploadedFile::fake()->createWithContent('report.pdf', "%PDF-1.4\n% clean pdf\n"),
            ])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, LmsMaterial::query()->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'security.upload_blocked')->count());
    }

    public function test_zip_and_office_container_validation_accepts_valid_archives_and_rejects_spoofed_docx(): void
    {
        $this->seedAccessControl();
        Storage::fake('local');

        $school = School::factory()->create();
        $librarian = $this->userWithRole($school, 'librarian');

        $zipPath = tempnam(sys_get_temp_dir(), 'iems-zip-');
        $this->assertNotFalse($zipPath);
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::OVERWRITE);
        $zip->addFromString('readme.txt', 'hello');
        $zip->close();
        $zipBytes = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        $this->actingAs($librarian)
            ->post(route('lms.library.store'), [
                'title' => 'Valid archive',
                'file' => UploadedFile::fake()->createWithContent('pack.zip', $zipBytes),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // A valid ZIP renamed to .docx lacks word/document.xml and is rejected.
        $this->actingAs($librarian)
            ->post(route('lms.library.store'), [
                'title' => 'Spoofed Word file',
                'file' => UploadedFile::fake()->createWithContent('fake.docx', $zipBytes),
            ])
            ->assertSessionHasErrors('file');

        $this->assertSame(1, LmsMaterial::query()->count());
        $this->assertSame('application/zip', LmsMaterial::query()->firstOrFail()->mime_type);
    }

    public function test_lesson_uploads_apply_the_profile_and_respect_size_and_tenant_boundaries(): void
    {
        $this->seedAccessControl();
        Storage::fake('local');

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher');
        $otherTeacher = $this->userWithRole($otherSchool, 'teacher');
        $instructor = Teacher::factory()->create(['school_id' => $school->id, 'user_id' => $teacher->id]);
        $course = Course::factory()->published()->create([
            'school_id' => $school->id,
            'instructor_id' => $instructor->id,
        ]);

        $this->actingAs($teacher)
            ->post(route('lms.lessons.store', $course), [
                'title' => 'Fractions worksheet',
                'lesson_type' => 'document',
                'file' => UploadedFile::fake()->createWithContent('fractions.pdf', "%PDF-1.4\n% fractions\n"),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $lesson = Lesson::query()->firstOrFail();
        $this->assertStringStartsWith('lms/lessons/', $lesson->file_path);
        $this->assertStringEndsWith('.pdf', $lesson->file_path);
        $this->assertDoesNotMatchRegularExpression('/fractions/', $lesson->file_path);
        Storage::disk('local')->assertExists($lesson->file_path);

        // A script payload disguised as a PDF is rejected and audited.
        $this->actingAs($teacher)
            ->post(route('lms.lessons.store', $course), [
                'title' => 'Suspicious lesson',
                'lesson_type' => 'document',
                'file' => UploadedFile::fake()->createWithContent('notes.pdf', "%PDF-1.4\n<?php echo 1;"),
            ])
            ->assertSessionHasErrors('file');
        $this->assertSame(1, Lesson::query()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'security.upload_blocked')->exists());

        // Teachers from another school cannot add lessons to this course.
        $this->actingAs($otherTeacher)
            ->post(route('lms.lessons.store', $course), [
                'title' => 'Cross-tenant lesson',
                'lesson_type' => 'document',
                'file' => UploadedFile::fake()->createWithContent('foreign.pdf', "%PDF-1.4\n% foreign\n"),
            ])
            ->assertNotFound();
        $this->assertSame(1, Lesson::withoutGlobalScopes()->count());

        // Oversized CSV uploads fail the profile size limit before parsing.
        $registrar = $this->userWithRole($school, 'registrar');
        $structure = $this->academicSetup($school);

        $this->actingAs($registrar)
            ->post(route('students.import.analyze'), [
                'academic_year_id' => $structure['year']->id,
                'file' => UploadedFile::fake()->create('oversized.csv', 4097, 'text/csv'),
            ])
            ->assertSessionHasErrors('file');
    }
}
