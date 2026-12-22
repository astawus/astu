<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GuardianImportWizardTest extends TestCase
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
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $registrar = $this->userWithRole($school, 'registrar');
        $otherRegistrarSameSchool = $this->userWithRole($school, 'registrar');
        $otherSchoolRegistrar = $this->userWithRole($otherSchool, 'registrar');
        $teacher = $this->userWithRole($school, 'teacher');

        // Only roles with guardians.manage can use the wizard and template.
        $this->actingAs($teacher)->get(route('students.guardians.import.form'))->assertForbidden();
        $this->actingAs($teacher)->get(route('students.guardians.import.template'))->assertForbidden();
        $this->actingAs($teacher)->post(route('students.guardians.import.analyze'))->assertForbidden();

        // Teachers also do not see the entry link on the students list.
        $this->actingAs($teacher)->get(route('students.index'))
            ->assertOk()
            ->assertDontSee('Import guardians');

        $this->actingAs($registrar)
            ->get(route('students.guardians.import.form'))
            ->assertOk()
            ->assertSee('Upload guardians CSV file');

        $this->actingAs($registrar)->get(route('students.index'))
            ->assertOk()
            ->assertSee('Import guardians');

        $template = $this->actingAs($registrar)->get(route('students.guardians.import.template'));
        $template->assertOk();
        $this->assertStringContainsString('text/csv', strtolower((string) $template->headers->get('content-type')));
        $templateCsv = $template->streamedContent();
        $this->assertStringContainsString('student_number,full_name,phone,relationship', $templateCsv);
        $this->assertStringContainsString('Almaz Tesfaye', $templateCsv);

        $csv = "student_number,full_name,phone,relationship\n"
            ."{$student->student_number},Wizard Guardian,+251911000001,mother\n";

        // Empty files are rejected.
        $this->actingAs($registrar)->post(route('students.guardians.import.analyze'), [
            'file' => UploadedFile::fake()->createWithContent('empty.csv', ''),
        ])->assertSessionHasErrors('file');

        // Valid upload redirects to the mapping step with a temporary token.
        $response = $this->actingAs($registrar)->post(route('students.guardians.import.analyze'), [
            'file' => UploadedFile::fake()->createWithContent('guardians.csv', $csv),
        ]);
        $response->assertRedirect();
        $token = $this->tokenFromLocation((string) $response->headers->get('Location'));
        $this->assertNotSame('', $token);

        $this->actingAs($registrar)
            ->get(route('students.guardians.import.form', ['token' => $token]))
            ->assertOk()
            ->assertSee('Map CSV columns')
            ->assertSee('Wizard Guardian')
            ->assertSee('value="student_number" selected', false)
            ->assertSee('value="full_name" selected', false)
            ->assertSee('value="phone" selected', false);

        // Another user in the same school and a user in another school cannot use the token.
        $this->actingAs($otherRegistrarSameSchool)
            ->get(route('students.guardians.import.form', ['token' => $token]))
            ->assertNotFound();
        $this->actingAs($otherRegistrarSameSchool)
            ->get(route('students.guardians.import.errors', $token))
            ->assertNotFound();
        $this->actingAs($otherSchoolRegistrar)
            ->get(route('students.guardians.import.form', ['token' => $token]))
            ->assertNotFound();
        $this->actingAs($registrar)
            ->get(route('students.guardians.import.form', ['token' => 'not-a-valid-token']))
            ->assertNotFound();
    }

    public function test_mapping_preview_error_report_and_confirm_link_guardians(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');

        $first = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'First',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);
        $second = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Second',
            'middle_name' => null,
            'last_name' => 'Learner',
        ]);

        // Export-style headers plus a UTF-8 BOM: extra columns should be ignored.
        $csv = "\xEF\xBB\xBFStudent ID,Guardian Name,Guardian Phone,Relationship,Alternate Phone,Email,Primary Contact,Emergency Contact,Channel,Extra Column\n"
            ."{$first->student_number},Almaz Tesfaye,+251911000001,mother,+251922000001,almaz@example.com,yes,no,sms,ignored\n"
            ."{$second->student_number},Almaz Tesfaye,+251911000001,guardian,,,no,yes,email,ignored\n"
            ."NOPE-999,Unknown Parent,+251911000003,father,,,,,sms,ignored\n"
            ."{$first->student_number},Duplicate Parent,+251911000001,mother,,,,,sms,ignored\n"
            ."{$second->student_number},Bad Phone,123,uncle,,,,,sms,ignored\n"
            ."{$second->student_number},Bad Contact,+251911000004,aunt,,not-an-email,,,carrier pigeon,ignored\n";

        $analyze = $this->actingAs($registrar)->post(route('students.guardians.import.analyze'), [
            'file' => UploadedFile::fake()->createWithContent('guardians.csv', $csv),
        ]);
        $analyze->assertRedirect();
        $token = $this->tokenFromLocation((string) $analyze->headers->get('Location'));

        $mapping = [
            0 => 'student_number',
            1 => 'full_name',
            2 => 'phone',
            3 => 'relationship',
            4 => 'alt_phone',
            5 => 'email',
            6 => 'is_primary',
            7 => 'is_emergency',
            8 => 'preferred_channel',
            9 => '',
        ];

        // Duplicate mapping is rejected before any preview or import.
        $duplicate = $mapping;
        $duplicate[1] = 'student_number';
        $this->actingAs($registrar)->post(route('students.guardians.import.preview'), [
            'token' => $token,
            'mapping' => $duplicate,
        ])->assertRedirect(route('students.guardians.import.form', ['token' => $token]))
            ->assertSessionHasErrors('mapping');
        $this->assertSame(0, Guardian::query()->count());

        // Missing required fields are rejected.
        foreach ([0, 1, 2] as $requiredIndex) {
            $missing = $mapping;
            $missing[$requiredIndex] = '';
            $this->actingAs($registrar)->post(route('students.guardians.import.preview'), [
                'token' => $token,
                'mapping' => $missing,
            ])->assertSessionHasErrors('mapping');
        }

        // Valid mapping runs a dry-run only: no guardian or pivot rows are written.
        $this->actingAs($registrar)->post(route('students.guardians.import.preview'), [
            'token' => $token,
            'mapping' => $mapping,
        ])->assertRedirect(route('students.guardians.import.form', ['token' => $token]))
            ->assertSessionHas('success');
        $this->assertSame(0, Guardian::query()->count());
        $this->assertSame(0, DB::table('student_guardians')->count());

        $previewPage = $this->actingAs($registrar)->get(route('students.guardians.import.form', ['token' => $token]));
        $previewPage->assertOk()
            ->assertSee('Rows with errors')
            ->assertSee('First Learner')
            ->assertSee('Second Learner')
            ->assertSee('Almaz Tesfaye')
            ->assertSee('was not found among active students in this school')
            ->assertSee('appears more than once in this CSV')
            ->assertSee('phone is not a valid phone number.')
            ->assertSee('email must be a valid email address.')
            ->assertSee('preferred_channel must be sms, email or both.')
            ->assertSee('Download error report')
            ->assertSee('Import 2 valid guardian link(s)');

        $report = $this->actingAs($registrar)->get(route('students.guardians.import.errors', $token));
        $report->assertOk();
        $this->assertStringContainsString('text/csv', strtolower((string) $report->headers->get('content-type')));
        $errorCsv = $report->streamedContent();
        $this->assertStringContainsString('Row,Errors,"Student number"', $errorCsv);
        $this->assertStringContainsString('Row 4', $errorCsv);
        $this->assertStringContainsString('NOPE-999', $errorCsv);
        $this->assertStringContainsString('Row 5', $errorCsv);
        $this->assertStringContainsString('Duplicate Parent', $errorCsv);
        $this->assertStringContainsString('Row 6', $errorCsv);
        $this->assertStringContainsString('Row 7', $errorCsv);
        $this->assertStringNotContainsString('almaz@example.com', $errorCsv);

        // Confirm links only valid rows, reuses the guardian by phone, audits the batch and deletes temp state.
        $this->actingAs($registrar)->post(route('students.guardians.import.confirm'), ['token' => $token])
            ->assertRedirect(route('students.index'))
            ->assertSessionHas('warning');

        $warning = (string) session('warning');
        $this->assertStringContainsString('2 guardian link(s) imported.', $warning);
        $this->assertStringContainsString('4 row(s) failed.', $warning);

        $this->assertSame(1, Guardian::query()->count());

        $guardian = Guardian::query()->where('phone', '+251911000001')->firstOrFail();
        $this->assertSame('Almaz Tesfaye', $guardian->full_name);
        $this->assertSame('+251922000001', $guardian->alt_phone);
        $this->assertSame('almaz@example.com', $guardian->email);
        $this->assertSame('sms', $guardian->preferred_channel);
        $this->assertNull($guardian->phone_verified_at);

        $firstPivot = DB::table('student_guardians')
            ->where('student_id', $first->id)
            ->where('guardian_id', $guardian->id)
            ->first();
        $this->assertNotNull($firstPivot);
        $this->assertSame('mother', $firstPivot->relationship);
        $this->assertTrue((bool) $firstPivot->is_primary);
        $this->assertFalse((bool) $firstPivot->is_emergency);

        $secondPivot = DB::table('student_guardians')
            ->where('student_id', $second->id)
            ->where('guardian_id', $guardian->id)
            ->first();
        $this->assertNotNull($secondPivot);
        $this->assertSame('guardian', $secondPivot->relationship);
        $this->assertTrue((bool) $secondPivot->is_primary);
        $this->assertTrue((bool) $secondPivot->is_emergency);

        $this->assertSame(0, Student::withoutGlobalScopes()
            ->whereIn('id', [$first->id, $second->id])
            ->whereDoesntHave('guardians')
            ->count());

        $this->assertTrue(AuditLog::query()->where('action', 'guardian.imported')->exists());
        $audit = AuditLog::query()->where('action', 'guardian.imported')->latest('id')->firstOrFail();
        $this->assertSame(2, (int) ($audit->new_values['imported'] ?? 0));
        $this->assertSame(4, (int) ($audit->new_values['failed'] ?? 0));
        $this->assertSame($school->id, $audit->school_id);
        $this->assertSame(2, AuditLog::query()->where('action', 'guardian.linked')->count());

        // Temporary token state is removed after confirm.
        $this->actingAs($registrar)->get(route('students.guardians.import.errors', $token))->assertNotFound();
        $this->actingAs($registrar)->post(route('students.guardians.import.confirm'), ['token' => $token])->assertNotFound();
    }

    public function test_confirm_requires_preview_and_row_validation_rejects_bad_values(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $longAddress = str_repeat('x', 256);
        $longLanguage = str_repeat('y', 41);

        $csv = "student_number,full_name,phone,relationship,alt_phone,email,address,language,preferred_channel,is_primary,is_emergency\n"
            ."{$student->student_number},,+251911000001,mother,,,,,sms,yes,no\n"
            ."{$student->student_number},Bad Alt,+251911000002,aunt,not-a-phone,,,,sms,yes,no\n"
            ."{$student->student_number},Bad Address,+251911000003,aunt,,,{$longAddress},,sms,yes,no\n"
            ."{$student->student_number},Bad Language,+251911000004,aunt,,,,{$longLanguage},sms,yes,no\n"
            ."{$student->student_number},Bad Boolean,+251911000005,aunt,,,,,sms,maybe,perhaps\n";

        $analyze = $this->actingAs($registrar)->post(route('students.guardians.import.analyze'), [
            'file' => UploadedFile::fake()->createWithContent('invalid.csv', $csv),
        ]);
        $analyze->assertRedirect();
        $token = $this->tokenFromLocation((string) $analyze->headers->get('Location'));

        // Confirm before preview is rejected and writes nothing.
        $this->actingAs($registrar)->post(route('students.guardians.import.confirm'), ['token' => $token])
            ->assertRedirect(route('students.guardians.import.form', ['token' => $token]))
            ->assertSessionHas('error');
        $this->assertSame(0, Guardian::query()->count());

        $this->actingAs($registrar)->post(route('students.guardians.import.preview'), [
            'token' => $token,
            'mapping' => [
                0 => 'student_number',
                1 => 'full_name',
                2 => 'phone',
                3 => 'relationship',
                4 => 'alt_phone',
                5 => 'email',
                6 => 'address',
                7 => 'language',
                8 => 'preferred_channel',
                9 => 'is_primary',
                10 => 'is_emergency',
            ],
        ])->assertRedirect(route('students.guardians.import.form', ['token' => $token]));

        $page = $this->actingAs($registrar)->get(route('students.guardians.import.form', ['token' => $token]));
        $page->assertOk()
            ->assertSee('full_name is required.')
            ->assertSee('alt_phone is not a valid phone number.')
            ->assertSee('address may not be greater than 255 characters.')
            ->assertSee('language may not be greater than 40 characters.')
            ->assertSee('is_primary must be yes/no or 1/0.')
            ->assertSee('is_emergency must be yes/no or 1/0.')
            ->assertDontSee('Import 1 valid guardian link(s)')
            ->assertSee('No valid rows to import');

        $this->assertSame(0, Guardian::query()->count());
        $this->assertSame(0, DB::table('student_guardians')->count());
    }

    public function test_inactive_and_other_school_students_are_rejected_and_confirm_rechecks_status(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $otherStructure = $this->academicSetup($otherSchool);
        $registrar = $this->userWithRole($school, 'registrar');

        $archived = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'status' => 'archived',
        ]);
        $otherSchoolStudent = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section']);
        $toBeInactive = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $csv = "student_number,full_name,phone,relationship\n"
            ."{$archived->student_number},Archived Parent,+251911000011,mother\n"
            ."{$otherSchoolStudent->student_number},Other School Parent,+251911000012,father\n"
            ."{$toBeInactive->student_number},Becomes Inactive,+251911000013,aunt\n";

        $analyze = $this->actingAs($registrar)->post(route('students.guardians.import.analyze'), [
            'file' => UploadedFile::fake()->createWithContent('boundaries.csv', $csv),
        ]);
        $token = $this->tokenFromLocation((string) $analyze->headers->get('Location'));

        $this->actingAs($registrar)->post(route('students.guardians.import.preview'), [
            'token' => $token,
            'mapping' => [0 => 'student_number', 1 => 'full_name', 2 => 'phone', 3 => 'relationship'],
        ])->assertRedirect(route('students.guardians.import.form', ['token' => $token]));

        $this->actingAs($registrar)->get(route('students.guardians.import.form', ['token' => $token]))
            ->assertOk()
            ->assertSee('Import 1 valid guardian link(s)')
            ->assertSee('was not found among active students in this school');

        // The student becomes inactive after preview; confirm rechecks and imports nothing.
        $toBeInactive->update(['status' => 'inactive']);

        $this->actingAs($registrar)->post(route('students.guardians.import.confirm'), ['token' => $token])
            ->assertRedirect(route('students.index'))
            ->assertSessionHas('warning');

        $warning = (string) session('warning');
        $this->assertStringContainsString('0 guardian link(s) imported.', $warning);
        $this->assertStringContainsString('3 row(s) failed.', $warning);

        $this->assertSame(0, Guardian::query()->count());
        $this->assertSame(0, DB::table('student_guardians')->count());
    }

    private function tokenFromLocation(string $location): string
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return (string) ($query['token'] ?? '');
    }
}
