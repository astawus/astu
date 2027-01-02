<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentImportWizardTest extends TestCase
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
        $otherYear = AcademicYear::factory()->create(['school_id' => $otherSchool->id]);

        $registrar = $this->userWithRole($school, 'registrar');
        $otherRegistrarSameSchool = $this->userWithRole($school, 'registrar');
        $otherSchoolRegistrar = $this->userWithRole($otherSchool, 'registrar');
        $teacher = $this->userWithRole($school, 'teacher');

        // Only roles with students.import can use the wizard and template.
        $this->actingAs($teacher)->get(route('students.import.form'))->assertForbidden();
        $this->actingAs($teacher)->get(route('students.import.template'))->assertForbidden();
        $this->actingAs($teacher)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
        ])->assertForbidden();

        $this->actingAs($registrar)
            ->get(route('students.import.form'))
            ->assertOk()
            ->assertSee('Upload CSV or Excel file');

        $template = $this->actingAs($registrar)->get(route('students.import.template'));
        $template->assertOk();
        $this->assertStringContainsString('text/csv', strtolower((string) $template->headers->get('content-type')));
        $templateCsv = $template->streamedContent();
        $this->assertStringContainsString('first_name,middle_name,last_name,gender,date_of_birth,grade,section', $templateCsv);
        $this->assertStringContainsString('Abebe,Kebede,Tesfaye,male', $templateCsv);
        $this->assertStringContainsString('guardian_relationship,registration_number', $templateCsv);
        $this->assertStringContainsString('mother,REG-0001', $templateCsv);

        $csv = "first_name,last_name,gender,grade,section\n"
            ."Wizard,Learner,female,{$structure['grade']->name},{$structure['section']->name}\n";

        // Cross-school academic year and empty files are rejected.
        $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $otherYear->id,
            'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ])->assertSessionHasErrors('academic_year_id');

        $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('empty.csv', ''),
        ])->assertSessionHasErrors('file');

        // Valid upload redirects to the mapping step with a temporary token.
        $response = $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ]);
        $response->assertRedirect();
        $token = $this->tokenFromLocation((string) $response->headers->get('Location'));
        $this->assertNotSame('', $token);

        $this->actingAs($registrar)
            ->get(route('students.import.form', ['token' => $token]))
            ->assertOk()
            ->assertSee('Map columns')
            ->assertSee('Wizard')
            ->assertSee('value="first_name" selected', false);

        // Another user in the same school and a user in another school cannot use the token.
        $this->actingAs($otherRegistrarSameSchool)
            ->get(route('students.import.form', ['token' => $token]))
            ->assertNotFound();
        $this->actingAs($otherRegistrarSameSchool)
            ->get(route('students.import.errors', $token))
            ->assertNotFound();
        $this->actingAs($otherSchoolRegistrar)
            ->get(route('students.import.form', ['token' => $token]))
            ->assertNotFound();
        $this->actingAs($registrar)
            ->get(route('students.import.form', ['token' => 'not-a-valid-token']))
            ->assertNotFound();
    }

    public function test_mapping_validation_dry_run_preview_error_report_and_confirm_import(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');

        // Export-style headers plus a UTF-8 BOM: extra columns should be ignored.
        $csv = "\xEF\xBB\xBFStudent ID,First Name,Middle Name,Last Name,Gender,Date of birth,Grade,Section,Guardian,Guardian phone,Status\n"
            ."EXP-0001,Valid,One,Learner,female,2011-04-12,{$structure['grade']->name},{$structure['section']->name},Guardian One,+251911111111,active\n"
            ."EXP-0002,Second,Two,Learner,male,2011-05-15,{$structure['grade']->name},{$structure['section']->name},,,\n"
            ."EXP-0003,Bad,Three,Learner,unknown,2011-13-40,Grade 99,Missing,OnlyName,,active\n";

        $analyze = $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ]);
        $analyze->assertRedirect();
        $token = $this->tokenFromLocation((string) $analyze->headers->get('Location'));

        $mapping = [
            0 => '',
            1 => 'first_name',
            2 => 'middle_name',
            3 => 'last_name',
            4 => 'gender',
            5 => 'date_of_birth',
            6 => 'grade',
            7 => 'section',
            8 => 'guardian_name',
            9 => 'guardian_phone',
            10 => '',
        ];

        // Duplicate mapping is rejected before any preview or import.
        $duplicate = $mapping;
        $duplicate[2] = 'first_name';
        $this->actingAs($registrar)->post(route('students.import.preview'), [
            'token' => $token,
            'mapping' => $duplicate,
        ])->assertRedirect(route('students.import.form', ['token' => $token]))
            ->assertSessionHasErrors('mapping');
        $this->assertSame(0, Student::withoutGlobalScopes()->count());

        // Missing required field is rejected.
        $missing = $mapping;
        $missing[1] = '';
        $this->actingAs($registrar)->post(route('students.import.preview'), [
            'token' => $token,
            'mapping' => $missing,
        ])->assertSessionHasErrors('mapping');

        // Valid mapping runs a dry-run only: no student rows are written.
        $this->actingAs($registrar)->post(route('students.import.preview'), [
            'token' => $token,
            'mapping' => $mapping,
        ])->assertRedirect(route('students.import.form', ['token' => $token]))
            ->assertSessionHas('success');
        $this->assertSame(0, Student::withoutGlobalScopes()->count());

        $previewPage = $this->actingAs($registrar)->get(route('students.import.form', ['token' => $token]));
        $previewPage->assertOk()
            ->assertSee('Rows with errors')
            ->assertSee('Valid Learner')
            ->assertSee('Bad Learner')
            ->assertSee('gender must be male, female or other.')
            ->assertSee('date_of_birth must be a valid date before today.')
            ->assertSee('Download error report')
            ->assertSee('Import 2 valid student(s)');

        $report = $this->actingAs($registrar)->get(route('students.import.errors', $token));
        $report->assertOk();
        $this->assertStringContainsString('text/csv', strtolower((string) $report->headers->get('content-type')));
        $errorCsv = $report->streamedContent();
        $this->assertStringContainsString('Row,Errors,"First name"', $errorCsv);
        $this->assertStringContainsString('Row 4', $errorCsv);
        $this->assertStringContainsString('Bad', $errorCsv);
        $this->assertStringContainsString('gender must be male, female or other.', $errorCsv);
        $this->assertStringNotContainsString('Valid', $errorCsv);

        // Confirm imports only valid rows, links the guardian, audits the batch and deletes temp state.
        $this->actingAs($registrar)->post(route('students.import.confirm'), ['token' => $token])
            ->assertRedirect(route('students.index'))
            ->assertSessionHas('warning');

        $warning = (string) session('warning');
        $this->assertStringContainsString('2 student(s) imported.', $warning);
        $this->assertStringContainsString('1 row(s) failed.', $warning);

        $this->assertSame(2, Student::withoutGlobalScopes()->count());
        $this->assertSame(0, Student::withoutGlobalScopes()->where('first_name', 'Bad')->count());

        $valid = Student::withoutGlobalScopes()->where('first_name', 'Valid')->firstOrFail();
        $this->assertSame($school->id, $valid->school_id);
        $this->assertSame('female', $valid->gender);
        $this->assertSame('2011-04-12', $valid->date_of_birth?->format('Y-m-d'));
        $this->assertSame('One', $valid->middle_name);

        $enrollment = StudentEnrollment::withoutGlobalScopes()
            ->where('student_id', $valid->id)
            ->where('status', 'active')
            ->firstOrFail();
        $this->assertSame($structure['year']->id, $enrollment->academic_year_id);
        $this->assertSame($structure['grade']->id, $enrollment->grade_level_id);
        $this->assertSame($structure['section']->id, $enrollment->section_id);

        $guardian = $valid->guardians()->where('phone', '+251911111111')->firstOrFail();
        $this->assertSame('Guardian One', $guardian->full_name);
        $this->assertTrue((bool) $guardian->pivot->is_primary);

        $this->assertTrue(AuditLog::query()->where('action', 'student.imported')->exists());
        $this->assertSame(2, AuditLog::query()->where('action', 'student.admitted')->count());

        // Temporary token state is removed after confirm (and error report is not reusable).
        $this->actingAs($registrar)->get(route('students.import.errors', $token))->assertNotFound();
        $this->actingAs($registrar)->post(route('students.import.confirm'), ['token' => $token])->assertNotFound();
    }

    public function test_confirm_requires_preview_and_dry_run_reports_section_capacity_errors(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');

        // Fill the single-seat section so preview can flag capacity without importing.
        $structure['section']->update(['capacity' => 1]);
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Existing',
            'last_name' => 'Student',
        ]);

        $csv = "first_name,last_name,gender,grade,section\n"
            ."Over,Capacity,male,{$structure['grade']->name},{$structure['section']->name}\n"
            ."Over,Again,female,{$structure['grade']->name},{$structure['section']->name}\n";

        $analyze = $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('capacity.csv', $csv),
        ]);
        $analyze->assertRedirect();
        $token = $this->tokenFromLocation((string) $analyze->headers->get('Location'));

        // Confirm before preview is rejected and writes nothing.
        $this->actingAs($registrar)->post(route('students.import.confirm'), ['token' => $token])
            ->assertRedirect(route('students.import.form', ['token' => $token]))
            ->assertSessionHas('error');
        $this->assertSame(0, Student::withoutGlobalScopes()->where('first_name', 'Over')->count());

        $this->actingAs($registrar)->post(route('students.import.preview'), [
            'token' => $token,
            'mapping' => [0 => 'first_name', 1 => 'last_name', 2 => 'gender', 3 => 'grade', 4 => 'section'],
        ])->assertRedirect(route('students.import.form', ['token' => $token]));

        $this->actingAs($registrar)->get(route('students.import.form', ['token' => $token]))
            ->assertOk()
            ->assertSee('The selected section has reached its configured capacity.')
            ->assertDontSee('Import 2 valid student(s)')
            ->assertSee('No valid rows to import');

        $this->assertSame(0, Student::withoutGlobalScopes()->where('first_name', 'Over')->count());
    }

    public function test_confirm_rechecks_section_capacity_when_section_fills_after_preview(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $structure['section']->update(['capacity' => 1]);
        $registrar = $this->userWithRole($school, 'registrar');

        $csv = "first_name,last_name,gender,grade,section\n"
            ."Late,Learner,male,{$structure['grade']->name},{$structure['section']->name}\n";

        $analyze = $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('late.csv', $csv),
        ]);
        $token = $this->tokenFromLocation((string) $analyze->headers->get('Location'));

        $this->actingAs($registrar)->post(route('students.import.preview'), [
            'token' => $token,
            'mapping' => [0 => 'first_name', 1 => 'last_name', 2 => 'gender', 3 => 'grade', 4 => 'section'],
        ])->assertRedirect(route('students.import.form', ['token' => $token]));

        // Another admission fills the only seat after the preview was generated.
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Seat',
            'last_name' => 'Taken',
        ]);

        $this->actingAs($registrar)->post(route('students.import.confirm'), ['token' => $token])
            ->assertRedirect(route('students.index'))
            ->assertSessionHas('warning');

        $warning = (string) session('warning');
        $this->assertStringContainsString('0 student(s) imported.', $warning);
        $this->assertStringContainsString('1 row(s) failed.', $warning);
        $this->assertStringContainsString('configured capacity', $warning);
        $this->assertSame(0, Student::withoutGlobalScopes()->where('first_name', 'Late')->count());
    }

    public function test_import_wizard_persists_registration_numbers_and_rejects_duplicates_including_trashed_records(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');

        $existing = Student::factory()->forSchool($school)->create([
            'first_name' => 'Existing',
            'last_name' => 'Record',
            'registration_number' => 'REG-EXIST',
        ]);
        $trashed = Student::factory()->forSchool($school)->create([
            'first_name' => 'Trashed',
            'last_name' => 'Record',
            'registration_number' => 'REG-GONE',
        ]);
        $trashed->delete();

        $csv = "first_name,last_name,gender,grade,section,registration_number\n"
            ."Imported,One,female,{$structure['grade']->name},{$structure['section']->name}, REG-NEW-1 \n"
            ."Duplicate,File,male,{$structure['grade']->name},{$structure['section']->name},REG-NEW-1\n"
            ."Existing,Conflict,male,{$structure['grade']->name},{$structure['section']->name},REG-EXIST\n"
            ."Trashed,Conflict,male,{$structure['grade']->name},{$structure['section']->name},REG-GONE\n"
            ."Imported,Two,male,{$structure['grade']->name},{$structure['section']->name},REG-NEW-2\n";

        $analyze = $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('registrations.csv', $csv),
        ]);
        $analyze->assertRedirect();
        $token = $this->tokenFromLocation((string) $analyze->headers->get('Location'));

        $this->actingAs($registrar)->post(route('students.import.preview'), [
            'token' => $token,
            'mapping' => [
                0 => 'first_name',
                1 => 'last_name',
                2 => 'gender',
                3 => 'grade',
                4 => 'section',
                5 => 'registration_number',
            ],
        ])->assertRedirect(route('students.import.form', ['token' => $token]))
            ->assertSessionHas('success');

        $this->assertSame(0, Student::withoutGlobalScopes()->where('registration_number', 'REG-NEW-1')->count());

        $this->actingAs($registrar)->get(route('students.import.form', ['token' => $token]))
            ->assertOk()
            ->assertSee('registration_number appears more than once in this file.')
            ->assertSee('registration_number has already been taken for this school.')
            ->assertSee('Import 2 valid student(s)');

        $this->actingAs($registrar)->post(route('students.import.confirm'), ['token' => $token])
            ->assertRedirect(route('students.index'))
            ->assertSessionHas('warning');

        $warning = (string) session('warning');
        $this->assertStringContainsString('2 student(s) imported.', $warning);
        $this->assertStringContainsString('3 row(s) failed.', $warning);

        $first = Student::withoutGlobalScopes()->where('first_name', 'Imported')->where('last_name', 'One')->firstOrFail();
        $this->assertSame('REG-NEW-1', $first->registration_number);
        $this->assertSame('REG-NEW-1', $first->displayRegistrationNumber());

        $second = Student::withoutGlobalScopes()->where('first_name', 'Imported')->where('last_name', 'Two')->firstOrFail();
        $this->assertSame('REG-NEW-2', $second->registration_number);

        $this->assertSame(0, Student::withoutGlobalScopes()->whereIn('last_name', ['File', 'Conflict'])->count());
        $this->assertSame('REG-EXIST', $existing->fresh()->registration_number);
        $this->assertSame('REG-GONE', Student::withoutGlobalScopes()->withTrashed()->findOrFail($trashed->id)->registration_number);
    }

    private function tokenFromLocation(string $location): string
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return (string) ($query['token'] ?? '');
    }
}
