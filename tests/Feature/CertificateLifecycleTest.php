<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\CertificateReissue;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CertificateLifecycleTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admission_and_enrollment_certificates_snapshot_enrolment_and_require_an_enrolment(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Bright Future Academy', 'code' => 'BFA']);
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Liya',
            'middle_name' => null,
            'last_name' => 'Bekele',
            'admission_date' => '2026-09-05',
        ]);
        $enrollment = StudentEnrollment::query()->where('student_id', $student->id)->firstOrFail();
        $enrollment->update([
            'admission_category' => 'transfer',
            'previous_school' => 'Sunrise Primary School',
            'roll_number' => '17',
        ]);

        $this->actingAs($registrar)
            ->post(route('certificates.store'), [
                'student_id' => $student->id,
                'type' => 'enrollment',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $enrollmentCertificate = Certificate::query()->where('type', 'enrollment')->firstOrFail();
        $this->assertSame('Certificate of Enrollment', $enrollmentCertificate->title);
        $this->assertSame($structure['year']->id, $enrollmentCertificate->academic_year_id);
        $this->assertSame('Grade 9', $enrollmentCertificate->meta['grade_name']);
        $this->assertSame($structure['section']->name, $enrollmentCertificate->meta['section_name']);
        $this->assertSame($structure['year']->name, $enrollmentCertificate->meta['academic_year_name']);
        $this->assertSame($enrollment->enrolled_on->toDateString(), $enrollmentCertificate->meta['enrolled_on']);
        $this->assertSame('2026-09-05', $enrollmentCertificate->meta['admission_date']);
        $this->assertSame('transfer', $enrollmentCertificate->meta['admission_category']);
        $this->assertSame('Sunrise Primary School', $enrollmentCertificate->meta['previous_school']);

        $show = $this->actingAs($registrar)
            ->get(route('certificates.show', $enrollmentCertificate))
            ->assertOk()
            ->assertSee('Certificate of Enrollment')
            ->assertSee('is enrolled in')
            ->assertSee('Grade 9')
            ->assertSee($structure['section']->name)
            ->assertSee('Sunrise Primary School')
            ->assertSee('Liya Bekele')
            ->assertSee($enrollmentCertificate->verification_number)
            ->assertSee('aria-label="QR code', false);

        $this->assertStringContainsString(route('public.verify', $enrollmentCertificate->verification_number), $show->getContent());

        $pdf = $this->actingAs($registrar)->get(route('certificates.pdf', $enrollmentCertificate));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $this->actingAs($registrar)
            ->post(route('certificates.store'), [
                'student_id' => $student->id,
                'type' => 'admission',
                'remarks' => 'Admitted after transfer assessment.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $admissionCertificate = Certificate::query()->where('type', 'admission')->firstOrFail();
        $this->assertSame('Admission Confirmation', $admissionCertificate->title);
        $this->assertSame('2026-09-05', $admissionCertificate->meta['admission_date']);
        $this->assertSame('Admitted after transfer assessment.', $admissionCertificate->meta['remarks']);

        $this->actingAs($registrar)
            ->get(route('certificates.show', $admissionCertificate))
            ->assertOk()
            ->assertSee('Admission Confirmation')
            ->assertSee('has been admitted to')
            ->assertSee('Grade 9')
            ->assertSee('Admission date')
            ->assertSee('05 Sep 2026');

        $unassigned = Student::factory()->forSchool($school)->create([
            'first_name' => 'No',
            'last_name' => 'Enrollment',
        ]);

        $this->actingAs($registrar)
            ->post(route('certificates.store'), [
                'student_id' => $unassigned->id,
                'type' => 'enrollment',
                'academic_year_id' => $structure['year']->id,
            ])
            ->assertSessionHasErrors('academic_year_id');

        $this->actingAs($registrar)
            ->post(route('certificates.store'), [
                'student_id' => $unassigned->id,
                'type' => 'admission',
                'academic_year_id' => $structure['year']->id,
            ])
            ->assertSessionHasErrors('academic_year_id');

        $this->assertDatabaseMissing('certificates', ['student_id' => $unassigned->id]);
    }

    public function test_reissue_creates_linked_replacement_history_and_keeps_original_verification(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Bright Future Academy', 'code' => 'BFA']);
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Liya',
            'last_name' => 'Bekele',
        ]);

        $this->actingAs($registrar)
            ->post(route('certificates.store'), [
                'student_id' => $student->id,
                'type' => 'completion',
                'remarks' => 'Completed Grade 9 requirements.',
            ])
            ->assertRedirect();

        $original = Certificate::query()->firstOrFail();

        $this->actingAs($registrar)
            ->post(route('certificates.reissue', $original), [
                'reason' => 'Original certificate damaged in transit.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $replacement = Certificate::query()->whereKeyNot($original->id)->firstOrFail();

        $this->assertNotSame($original->verification_number, $replacement->verification_number);
        $this->assertSame($original->student_id, $replacement->student_id);
        $this->assertSame($original->school_id, $replacement->school_id);
        $this->assertSame($original->type, $replacement->type);
        $this->assertSame($original->title, $replacement->title);
        $this->assertSame($original->academic_year_id, $replacement->academic_year_id);
        $this->assertSame($registrar->id, $replacement->issued_by);
        $this->assertSame($original->id, $replacement->meta['reissued_from_id']);
        $this->assertSame($original->verification_number, $replacement->meta['reissued_from_number']);
        $this->assertSame('Original certificate damaged in transit.', $replacement->meta['reissue_reason']);
        $this->assertSame('Completed Grade 9 requirements.', $replacement->meta['remarks']);
        $this->assertSame('Grade 9', $replacement->meta['grade_name']);

        $this->assertDatabaseHas('certificate_reissues', [
            'school_id' => $school->id,
            'certificate_id' => $original->id,
            'replacement_certificate_id' => $replacement->id,
            'reason' => 'Original certificate damaged in transit.',
            'reissued_by' => $registrar->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'certificate.reissued',
            'model_id' => $replacement->id,
            'school_id' => $school->id,
        ]);

        $this->actingAs($registrar)
            ->get(route('certificates.show', $original))
            ->assertOk()
            ->assertSee('This certificate has been reissued')
            ->assertSee($replacement->verification_number)
            ->assertSee('Reissue record')
            ->assertSee('Original certificate damaged in transit.')
            ->assertDontSee('Issue a replacement certificate with a new verification number?', false);

        $this->actingAs($registrar)
            ->get(route('certificates.show', $replacement))
            ->assertOk()
            ->assertSee('Replacement certificate reissued from')
            ->assertSee($original->verification_number)
            ->assertSee('Original certificate damaged in transit.')
            ->assertSee('Issue a replacement certificate with a new verification number?', false);

        $this->actingAs($registrar)
            ->post(route('certificates.reissue', $original), [
                'reason' => 'Attempting a duplicate reissue.',
            ])
            ->assertSessionHasErrors('reason');

        $this->assertSame(1, CertificateReissue::query()->where('certificate_id', $original->id)->count());
        $this->assertSame(2, Certificate::query()->count());

        $this->actingAs($registrar)
            ->post(route('certificates.reissue', $replacement), [
                'reason' => 'Replacement copy also lost by courier.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $third = Certificate::query()->whereKeyNot([$original->id, $replacement->id])->firstOrFail();
        $this->assertSame($replacement->verification_number, $third->meta['reissued_from_number']);
        $this->assertSame(2, CertificateReissue::query()->count());
        $this->assertSame($third->id, CertificateReissue::query()
            ->where('certificate_id', $replacement->id)
            ->value('replacement_certificate_id'));

        $originalPdf = $this->actingAs($registrar)->get(route('certificates.pdf', $original));
        $originalPdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $originalPdf->getContent());

        auth()->logout();

        $this->get(route('public.verify', $original->verification_number))
            ->assertOk()
            ->assertSee('Certificate verified')
            ->assertSee('This certificate was reissued')
            ->assertSee($replacement->verification_number)
            ->assertSee('Reissued');

        $this->get(route('public.verify', $third->verification_number))
            ->assertOk()
            ->assertSee('Certificate verified')
            ->assertSee('This is a replacement certificate')
            ->assertSee($replacement->verification_number)
            ->assertSee('Replacement certificate');
    }

    public function test_reissue_validates_reason_permissions_and_tenant_boundaries(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'BFA']);
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');
        $principal = $this->userWithRole($school, 'principal');
        $teacher = $this->userWithRole($school, 'teacher');
        $otherRegistrar = $this->userWithRole($otherSchool, 'registrar');
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $this->actingAs($registrar)
            ->post(route('certificates.store'), [
                'student_id' => $student->id,
                'type' => 'participation',
            ])
            ->assertRedirect();

        $certificate = Certificate::query()->firstOrFail();

        foreach ([$principal, $teacher] as $user) {
            $this->actingAs($user)
                ->post(route('certificates.reissue', $certificate), [
                    'reason' => 'Unauthorised reissue attempt.',
                ])
                ->assertForbidden();
        }

        $this->actingAs($registrar)
            ->post(route('certificates.reissue', $certificate), [])
            ->assertSessionHasErrors('reason');

        $this->actingAs($registrar)
            ->post(route('certificates.reissue', $certificate), [
                'reason' => 'tiny',
            ])
            ->assertSessionHasErrors('reason');

        $this->actingAs($registrar)
            ->post(route('certificates.reissue', $certificate), [
                'reason' => str_repeat('a', 501),
            ])
            ->assertSessionHasErrors('reason');

        $this->actingAs($otherRegistrar)
            ->post(route('certificates.reissue', $certificate), [
                'reason' => 'Cross-school reissue attempt.',
            ])
            ->assertNotFound();

        $this->assertSame(0, CertificateReissue::withoutGlobalScopes()->count());
        $this->assertSame(1, Certificate::withoutGlobalScopes()->count());
    }
}
