<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class FinanceIntegrityTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_duplicate_provider_transaction_id_is_rejected_for_staff_and_portal_payments_but_allowed_in_another_school(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $setup = $this->academicSetup($school);
        $otherSetup = $this->academicSetup($otherSchool);

        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $otherStudent = $this->enrolledStudent($otherSchool, $otherSetup['year'], $otherSetup['grade'], $otherSetup['section']);

        $officer = $this->userWithRole($school, 'finance_officer');
        $otherOfficer = $this->userWithRole($otherSchool, 'finance_officer');
        $teacher = $this->userWithRole($school, 'teacher');
        $studentUser = $this->studentUser($school, $student);

        $makeInvoice = fn (School $owner, Student $learner, string $number) => Invoice::factory()->create([
            'school_id' => $owner->id,
            'student_id' => $learner->id,
            'invoice_number' => $number,
            'category' => 'school',
            'amount' => 1000,
            'amount_paid' => 0,
            'balance' => 1000,
            'status' => 'unpaid',
        ]);

        $invoiceOne = $makeInvoice($school, $student, 'INV-REF-0001');
        $invoiceTwo = $makeInvoice($school, $student, 'INV-REF-0002');
        $invoiceThree = $makeInvoice($school, $student, 'INV-REF-0003');
        $invoiceFour = $makeInvoice($school, $student, 'INV-REF-0004');
        $otherInvoice = $makeInvoice($otherSchool, $otherStudent, 'INV-REF-0009');

        $duplicateMessage = 'This transaction ID has already been submitted for this school and payment method. Each provider transaction can only be recorded once.';

        // Teachers cannot submit finance payments.
        $this->actingAs($teacher)
            ->post(route('finance.payments.store', $invoiceOne), [
                'amount' => 100,
                'method' => 'telebirr',
                'provider_transaction_id' => 'TX-DUP-1',
            ])
            ->assertForbidden();
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());

        // First staff submission with a transaction ID succeeds as pending.
        $this->actingAs($officer)
            ->post(route('finance.payments.store', $invoiceOne), [
                'amount' => 100,
                'method' => 'telebirr',
                'provider_transaction_id' => 'TX-DUP-1',
                'reference' => 'REF-100',
                'payer_phone' => '+251911000001',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $first = Payment::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('pending', $first->status);
        $this->assertSame($school->id, $first->school_id);
        $this->assertSame('TX-DUP-1', $first->provider_transaction_id);
        $this->assertSame($officer->id, $first->submitted_by);

        // Reusing the same transaction ID for the same school and method on another invoice is rejected.
        $this->actingAs($officer)
            ->post(route('finance.payments.store', $invoiceTwo), [
                'amount' => 100,
                'method' => 'telebirr',
                'provider_transaction_id' => 'TX-DUP-1',
            ])
            ->assertSessionHasErrors(['provider_transaction_id' => $duplicateMessage]);
        $this->assertSame(1, Payment::withoutGlobalScopes()->count());

        // The same reference is a different provider channel when the method differs.
        $this->actingAs($officer)
            ->post(route('finance.payments.store', $invoiceTwo), [
                'amount' => 100,
                'method' => 'cbe_birr',
                'provider_transaction_id' => 'TX-DUP-1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(2, Payment::withoutGlobalScopes()->count());

        // Portal submissions apply the same duplicate check.
        $this->actingAs($studentUser)
            ->post(route('portal.student.invoices.pay', $invoiceTwo), [
                'amount' => 100,
                'method' => 'telebirr',
                'provider_transaction_id' => 'TX-DUP-1',
            ])
            ->assertSessionHasErrors(['provider_transaction_id' => $duplicateMessage]);
        $this->assertSame(2, Payment::withoutGlobalScopes()->count());

        $this->actingAs($studentUser)
            ->post(route('portal.student.invoices.pay', $invoiceTwo), [
                'amount' => 100,
                'method' => 'telebirr',
                'provider_transaction_id' => 'TX-PORTAL-1',
            ])
            ->assertRedirect(route('portal.student.invoices.show', $invoiceTwo))
            ->assertSessionHas('success');

        $portalPayment = Payment::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('TX-PORTAL-1', $portalPayment->provider_transaction_id);
        $this->assertSame('pending', $portalPayment->status);
        $this->assertSame($studentUser->id, $portalPayment->submitted_by);

        // Payments without a transaction ID are not blocked by the duplicate rule.
        foreach ([$invoiceThree, $invoiceFour] as $invoice) {
            $this->actingAs($officer)
                ->post(route('finance.payments.store', $invoice), [
                    'amount' => 50,
                    'method' => 'manual',
                ])
                ->assertRedirect()
                ->assertSessionHas('success');
        }
        $this->assertSame(5, Payment::withoutGlobalScopes()->count());
        $this->assertSame(2, Payment::withoutGlobalScopes()->whereNull('provider_transaction_id')->count());

        // Another school can use the same provider transaction ID.
        $this->actingAs($otherOfficer)
            ->post(route('finance.payments.store', $otherInvoice), [
                'amount' => 100,
                'method' => 'telebirr',
                'provider_transaction_id' => 'TX-DUP-1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $otherPayment = Payment::withoutGlobalScopes()
            ->where('school_id', $otherSchool->id)
            ->firstOrFail();
        $this->assertSame('TX-DUP-1', $otherPayment->provider_transaction_id);
        $this->assertSame(6, Payment::withoutGlobalScopes()->count());
    }

    public function test_database_enforces_unique_provider_transaction_id_per_school_and_payment_method(): void
    {
        $school = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 1000,
            'amount_paid' => 0,
            'balance' => 1000,
        ]);

        Payment::factory()->create([
            'school_id' => $school->id,
            'invoice_id' => $invoice->id,
            'student_id' => $student->id,
            'method' => 'telebirr',
            'provider_transaction_id' => 'TX-DB-UNIQUE-1',
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        Payment::factory()->create([
            'school_id' => $school->id,
            'invoice_id' => $invoice->id,
            'student_id' => $student->id,
            'method' => 'telebirr',
            'provider_transaction_id' => 'TX-DB-UNIQUE-1',
        ]);
    }

    public function test_invoice_generation_bills_active_enrolled_students_from_active_structures_and_skips_existing(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $emptySchool = School::factory()->create();

        $setup = $this->academicSetup($school);
        $otherSetup = $this->academicSetup($otherSchool);
        $emptySetup = $this->academicSetup($emptySchool);

        $officer = $this->userWithRole($school, 'finance_officer');
        $otherOfficer = $this->userWithRole($otherSchool, 'finance_officer');
        $emptyOfficer = $this->userWithRole($emptySchool, 'finance_officer');
        $teacher = $this->userWithRole($school, 'teacher');

        $year = $setup['year'];
        $gradeNine = $setup['grade'];
        $gradeTen = GradeLevel::factory()->grade(10)->create(['school_id' => $school->id]);

        $studentA = $this->enrolledStudent($school, $year, $gradeNine, $setup['section']);
        $studentB = $this->enrolledStudent($school, $year, $gradeNine, $setup['section']);
        $studentC = $this->enrolledStudent($school, $year, $gradeNine, $setup['section']);
        $studentD = $this->enrolledStudent($school, $year, $gradeTen);
        $inactiveStudent = $this->enrolledStudent($school, $year, $gradeNine, $setup['section'], ['status' => 'inactive']);

        $withdrawnStudent = Student::factory()->forSchool($school)->create();
        StudentEnrollment::factory()->create([
            'student_id' => $withdrawnStudent->id,
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'grade_level_id' => $gradeNine->id,
            'section_id' => $setup['section']->id,
            'status' => 'withdrawn',
            'enrolled_on' => $year->start_date->toDateString(),
        ]);

        $feeType = FeeType::query()->create([
            'school_id' => $school->id,
            'name' => 'Tuition',
            'code' => 'TUIT',
            'category' => 'tuition',
            'is_active' => true,
        ]);

        $otherFeeType = FeeType::query()->create([
            'school_id' => $otherSchool->id,
            'name' => 'Other tuition',
            'code' => 'TUIT',
            'category' => 'tuition',
            'is_active' => true,
        ]);

        $otherYear = AcademicYear::factory()->create([
            'school_id' => $school->id,
            'name' => '2028/2029',
            'start_date' => '2028-09-01',
            'end_date' => '2029-06-30',
            'is_current' => false,
            'status' => 'active',
        ]);

        $gradeNineFee = FeeStructure::query()->create([
            'school_id' => $school->id,
            'fee_type_id' => $feeType->id,
            'academic_year_id' => $year->id,
            'grade_level_id' => $gradeNine->id,
            'name' => 'Grade 9 tuition',
            'amount' => 1500,
            'currency' => 'ETB',
            'billing_period' => 'annual',
            'due_date' => '2026-11-30',
            'is_active' => true,
        ]);
        $schoolWideFee = FeeStructure::query()->create([
            'school_id' => $school->id,
            'fee_type_id' => $feeType->id,
            'academic_year_id' => $year->id,
            'grade_level_id' => null,
            'name' => 'Registration and services',
            'amount' => 500,
            'currency' => 'ETB',
            'billing_period' => 'annual',
            'due_date' => null,
            'is_active' => true,
        ]);
        $inactiveFee = FeeStructure::query()->create([
            'school_id' => $school->id,
            'fee_type_id' => $feeType->id,
            'academic_year_id' => $year->id,
            'grade_level_id' => $gradeNine->id,
            'name' => 'Inactive transport fee',
            'amount' => 900,
            'currency' => 'ETB',
            'billing_period' => 'termly',
            'is_active' => false,
        ]);
        $gradeTenFee = FeeStructure::query()->create([
            'school_id' => $school->id,
            'fee_type_id' => $feeType->id,
            'academic_year_id' => $year->id,
            'grade_level_id' => $gradeTen->id,
            'name' => 'Grade 10 tuition',
            'amount' => 1800,
            'currency' => 'ETB',
            'billing_period' => 'annual',
            'is_active' => true,
        ]);
        $otherYearFee = FeeStructure::query()->create([
            'school_id' => $school->id,
            'fee_type_id' => $feeType->id,
            'academic_year_id' => $otherYear->id,
            'grade_level_id' => null,
            'name' => 'Next year fee',
            'amount' => 300,
            'currency' => 'ETB',
            'billing_period' => 'annual',
            'is_active' => true,
        ]);
        $otherSchoolFee = FeeStructure::query()->create([
            'school_id' => $otherSchool->id,
            'fee_type_id' => $otherFeeType->id,
            'academic_year_id' => $otherSetup['year']->id,
            'grade_level_id' => null,
            'name' => 'Other school fee',
            'amount' => 700,
            'currency' => 'ETB',
            'billing_period' => 'annual',
            'is_active' => true,
        ]);

        // Student C was already billed for the grade 9 tuition structure.
        $existingInvoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $studentC->id,
            'academic_year_id' => $year->id,
            'fee_structure_id' => $gradeNineFee->id,
            'category' => 'school_fees',
            'invoice_number' => 'INV-EXISTING-0001',
            'description' => $gradeNineFee->name,
            'amount' => 1500,
            'amount_paid' => 0,
            'balance' => 1500,
            'status' => 'unpaid',
        ]);

        $this->actingAs($teacher)
            ->post(route('finance.invoices.generate'), ['academic_year_id' => $year->id])
            ->assertForbidden();

        $this->actingAs($officer)
            ->post(route('finance.invoices.generate'), ['academic_year_id' => $otherSetup['year']->id])
            ->assertSessionHasErrors('academic_year_id');

        $this->actingAs($officer)
            ->post(route('finance.invoices.generate'), ['academic_year_id' => $year->id])
            ->assertRedirect()
            ->assertSessionHas('success', '7 invoice(s) generated. 2 skipped because they already existed or the student was inactive.');

        $allInvoices = Invoice::withoutGlobalScopes()->where('school_id', $school->id)->get();
        $this->assertCount(8, $allInvoices);

        $invoicesA = $allInvoices->where('student_id', $studentA->id)->keyBy('fee_structure_id');
        $this->assertCount(2, $invoicesA);
        $tuitionInvoice = $invoicesA[$gradeNineFee->id];
        $this->assertSame('1500.00', (string) $tuitionInvoice->amount);
        $this->assertSame('1500.00', (string) $tuitionInvoice->balance);
        $this->assertSame('0.00', (string) $tuitionInvoice->amount_paid);
        $this->assertSame('Grade 9 tuition', $tuitionInvoice->description);
        $this->assertSame('school_fees', $tuitionInvoice->category);
        $this->assertSame('ETB', $tuitionInvoice->currency);
        $this->assertSame('unpaid', $tuitionInvoice->status);
        $this->assertSame($year->id, $tuitionInvoice->academic_year_id);
        $this->assertSame($officer->id, $tuitionInvoice->issued_by);
        $this->assertSame('2026-11-30', $tuitionInvoice->due_date->toDateString());
        $this->assertSame($year->start_date->toDateString(), $tuitionInvoice->period_start->toDateString());
        $this->assertSame($year->end_date->toDateString(), $tuitionInvoice->period_end->toDateString());
        $this->assertStringStartsWith('INV-', $tuitionInvoice->invoice_number);

        $servicesInvoice = $invoicesA[$schoolWideFee->id];
        $this->assertSame('500.00', (string) $servicesInvoice->amount);
        $this->assertSame('500.00', (string) $servicesInvoice->balance);
        $this->assertSame('Registration and services', $servicesInvoice->description);
        $this->assertSame($year->start_date->toDateString(), $servicesInvoice->due_date->toDateString());

        $this->assertCount(2, $allInvoices->where('student_id', $studentB->id));
        $invoicesC = $allInvoices->where('student_id', $studentC->id);
        $this->assertCount(2, $invoicesC);
        $this->assertTrue($invoicesC->contains('id', $existingInvoice->id));
        $this->assertSame('500.00', (string) $invoicesC->firstWhere('fee_structure_id', $schoolWideFee->id)->amount);

        $invoicesD = $allInvoices->where('student_id', $studentD->id)->keyBy('fee_structure_id');
        $this->assertCount(2, $invoicesD);
        $this->assertTrue($invoicesD->has($gradeTenFee->id));
        $this->assertTrue($invoicesD->has($schoolWideFee->id));
        $this->assertSame('1800.00', (string) $invoicesD[$gradeTenFee->id]->amount);
        $this->assertFalse($invoicesD->has($gradeNineFee->id));

        $this->assertCount(0, $allInvoices->where('student_id', $inactiveStudent->id));
        $this->assertCount(0, $allInvoices->where('student_id', $withdrawnStudent->id));
        $this->assertFalse($allInvoices->contains('fee_structure_id', $inactiveFee->id));
        $this->assertFalse($allInvoices->contains('fee_structure_id', $otherYearFee->id));
        $this->assertFalse($allInvoices->contains('fee_structure_id', $otherSchoolFee->id));
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('school_id', $otherSchool->id)->count());

        $audit = AuditLog::query()->where('action', 'finance.invoices_generated')->latest('id')->firstOrFail();
        $this->assertSame('Invoice generation: 7 created, 2 skipped', $audit->description);

        // Re-running skips every existing student/structure pair and creates nothing.
        $this->actingAs($officer)
            ->post(route('finance.invoices.generate'), ['academic_year_id' => $year->id])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->assertSame(8, Invoice::withoutGlobalScopes()->where('school_id', $school->id)->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'finance.invoices_generated')->count());

        // A year with no active structures returns a clear warning and creates nothing.
        $this->actingAs($emptyOfficer)
            ->post(route('finance.invoices.generate'), ['academic_year_id' => $emptySetup['year']->id])
            ->assertRedirect()
            ->assertSessionHas('warning', 'No active fee structures exist for the selected academic year.');
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('school_id', $emptySchool->id)->count());
    }

    public function test_rejected_payment_reference_can_be_released_by_verifier_and_reused(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);

        $officer = $this->userWithRole($school, 'finance_officer');
        $otherOfficer = $this->userWithRole($otherSchool, 'finance_officer');
        $teacher = $this->userWithRole($school, 'teacher');

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'invoice_number' => 'INV-REL-0001',
            'category' => 'school',
            'amount' => 1000,
            'amount_paid' => 0,
            'balance' => 1000,
            'status' => 'unpaid',
        ]);

        // Submit, reject, and confirm the reference cannot be reused yet.
        $this->actingAs($officer)
            ->post(route('finance.payments.store', $invoice), [
                'amount' => 250,
                'method' => 'telebirr',
                'provider_transaction_id' => 'TX-REL-1',
                'reference' => 'BANK-REF-1',
                'payer_phone' => '+251911000010',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $payment = Payment::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($officer)
            ->post(route('finance.payments.reject', $payment), [
                'rejection_reason' => 'Reference does not match the bank statement.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame('rejected', $payment->status);
        $this->assertSame('TX-REL-1', $payment->provider_transaction_id);

        $this->actingAs($officer)
            ->post(route('finance.payments.store', $invoice), [
                'amount' => 250,
                'method' => 'telebirr',
                'provider_transaction_id' => 'TX-REL-1',
            ])
            ->assertSessionHasErrors('provider_transaction_id');
        $this->assertSame(1, Payment::withoutGlobalScopes()->count());

        // Teachers and finance officers from another school cannot release the reference.
        $this->actingAs($teacher)
            ->post(route('finance.payments.release-reference', $payment))
            ->assertForbidden();
        $this->actingAs($otherOfficer)
            ->post(route('finance.payments.release-reference', $payment))
            ->assertNotFound();
        $this->assertSame('TX-REL-1', $payment->fresh()->provider_transaction_id);

        $this->actingAs($officer)
            ->get(route('finance.payments.index', ['status' => 'rejected']))
            ->assertOk()
            ->assertSee('Release reference');

        // Release frees the reference without changing the rejected payment's other data.
        $this->actingAs($officer)
            ->post(route('finance.payments.release-reference', $payment))
            ->assertRedirect()
            ->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame('rejected', $payment->status);
        $this->assertNull($payment->provider_transaction_id);
        $this->assertSame('BANK-REF-1', $payment->reference);
        $this->assertSame('Reference does not match the bank statement.', $payment->rejection_reason);
        $this->assertSame($officer->id, $payment->verified_by);

        $audit = AuditLog::query()
            ->where('action', 'finance.payment_reference_released')
            ->latest('id')
            ->firstOrFail();
        $this->assertStringContainsString('TX-REL-1', (string) $audit->description);

        // Releasing again on the same rejected row is refused because no reference remains.
        $this->actingAs($officer)
            ->post(route('finance.payments.release-reference', $payment))
            ->assertRedirect()
            ->assertSessionHas('error');

        // The freed transaction ID can now be submitted on a new payment.
        $this->actingAs($officer)
            ->post(route('finance.payments.store', $invoice), [
                'amount' => 250,
                'method' => 'telebirr',
                'provider_transaction_id' => 'TX-REL-1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $replacement = Payment::withoutGlobalScopes()->where('status', 'pending')->firstOrFail();
        $this->assertSame('TX-REL-1', $replacement->provider_transaction_id);
        $this->assertNotSame($payment->id, $replacement->id);
        $this->assertSame(2, Payment::withoutGlobalScopes()->count());

        // A pending payment's reference cannot be released.
        $this->actingAs($officer)
            ->post(route('finance.payments.release-reference', $replacement))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame('TX-REL-1', $replacement->fresh()->provider_transaction_id);
    }
}
