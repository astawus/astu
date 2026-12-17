<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Scholarship;
use App\Models\School;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class FinanceWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_refund_workflow_records_administrative_decisions_without_mutating_the_ledger(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $officer = $this->userWithRole($school, 'finance_officer');
        $teacher = $this->userWithRole($school, 'teacher');

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'category' => 'school',
            'amount' => 1200,
            'amount_paid' => 0,
            'balance' => 1200,
            'status' => 'unpaid',
        ]);

        $verified = Payment::factory()->verified()->create([
            'school_id' => $school->id,
            'invoice_id' => $invoice->id,
            'student_id' => $student->id,
            'amount' => 1000,
            'receipt_number' => 'RCP-TEST-0001',
            'verified_by' => $officer->id,
        ]);

        $invoice->recalculate();
        $this->assertSame('partial', $invoice->fresh()->status);
        $this->assertSame('1000.00', (string) $invoice->fresh()->amount_paid);

        $pendingPayment = Payment::factory()->create([
            'school_id' => $school->id,
            'invoice_id' => $invoice->id,
            'student_id' => $student->id,
            'amount' => 100,
        ]);

        // Teachers cannot access finance refund screens.
        $this->actingAs($teacher)->get(route('finance.refunds.index'))->assertForbidden();

        // Verified payments only.
        $this->actingAs($officer)
            ->post(route('finance.refunds.store', $pendingPayment), [
                'amount' => 50,
                'reason' => 'Not verified yet',
            ])
            ->assertSessionHas('error');
        $this->assertSame(0, Refund::query()->count());

        // Refund cannot exceed the verified payment amount.
        $this->actingAs($officer)
            ->post(route('finance.refunds.store', $verified), [
                'amount' => 1000.01,
                'reason' => 'Too much',
            ])
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, Refund::query()->count());

        // First refund request is recorded as pending.
        $this->actingAs($officer)
            ->post(route('finance.refunds.store', $verified), [
                'amount' => 400,
                'reason' => 'Withdrawn before term',
            ])
            ->assertRedirect(route('finance.refunds.index'))
            ->assertSessionHas('success');

        $refund = Refund::query()->firstOrFail();
        $this->assertSame('pending', $refund->status);
        $this->assertSame($school->id, $refund->school_id);
        $this->assertSame($officer->id, $refund->requested_by);
        $this->assertTrue(AuditLog::query()->where('action', 'finance.refund_requested')->exists());

        // Pending refunds reserve the refundable balance.
        $this->assertSame(600.0, $verified->refundableAmount());

        $this->actingAs($officer)
            ->post(route('finance.refunds.store', $verified), [
                'amount' => 700,
                'reason' => 'Over remaining',
            ])
            ->assertSessionHasErrors('amount');
        $this->assertSame(1, Refund::query()->count());

        // Another school cannot request a refund against this payment.
        $outsider = $this->userWithRole($otherSchool, 'finance_officer');
        $this->actingAs($outsider)
            ->post(route('finance.refunds.store', $verified), [
                'amount' => 10,
                'reason' => 'Cross-tenant attempt',
            ])
            ->assertNotFound();
        $this->actingAs($outsider)->post(route('finance.refunds.approve', $refund))->assertNotFound();

        // Approval records the decision without touching the verified payment or invoice.
        $this->actingAs($officer)
            ->post(route('finance.refunds.approve', $refund))
            ->assertRedirect()
            ->assertSessionHas('success');

        $refund->refresh();
        $this->assertSame('approved', $refund->status);
        $this->assertSame($officer->id, $refund->approved_by);
        $this->assertNotNull($refund->approved_at);
        $this->assertTrue(AuditLog::query()->where('action', 'finance.refund_approved')->exists());

        $verified->refresh();
        $invoice->refresh();
        $this->assertSame('verified', $verified->status);
        $this->assertSame('RCP-TEST-0001', $verified->receipt_number);
        $this->assertSame('1000.00', (string) $verified->amount);
        $this->assertSame('1000.00', (string) $invoice->amount_paid);
        $this->assertSame('200.00', (string) $invoice->balance);
        $this->assertSame('partial', $invoice->status);

        // Approved refunds cannot be decided again.
        $this->actingAs($officer)
            ->post(route('finance.refunds.reject', $refund))
            ->assertSessionHas('error');
        $this->assertSame('approved', $refund->fresh()->status);

        // Remaining balance is only 600 ETB after the approved 400 ETB refund.
        $this->actingAs($officer)
            ->post(route('finance.refunds.store', $verified), [
                'amount' => 600,
                'reason' => 'Second refund',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $second = Refund::query()->latest('id')->firstOrFail();
        $this->assertSame(0.0, $verified->refundableAmount());

        // Rejecting returns the reserved amount to the refundable balance.
        $this->actingAs($officer)
            ->post(route('finance.refunds.reject', $second))
            ->assertSessionHas('success');

        $second->refresh();
        $this->assertSame('rejected', $second->status);
        $this->assertNotNull($second->approved_at);
        $this->assertSame(600.0, $verified->refundableAmount());
        $this->assertTrue(AuditLog::query()->where('action', 'finance.refund_rejected')->exists());

        // Index shows the school's refund records only and supports status filter.
        $this->actingAs($officer)
            ->get(route('finance.refunds.index'))
            ->assertOk()
            ->assertSee('Withdrawn before term')
            ->assertSee('RCP-TEST-0001');

        $this->actingAs($officer)
            ->get(route('finance.refunds.index', ['status' => 'rejected']))
            ->assertOk()
            ->assertSee('Second refund');
    }

    public function test_refund_permission_is_required_for_decisions(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $officer = $this->userWithRole($school, 'finance_officer');
        $admin = $this->userWithRole($school, 'school_admin');
        $principal = $this->userWithRole($school, 'principal');

        $invoice = Invoice::factory()->create(['school_id' => $school->id, 'student_id' => $student->id]);
        $payment = Payment::factory()->verified()->create([
            'school_id' => $school->id,
            'invoice_id' => $invoice->id,
            'student_id' => $student->id,
            'amount' => 500,
        ]);

        $refund = Refund::query()->create([
            'school_id' => $school->id,
            'payment_id' => $payment->id,
            'amount' => 100,
            'reason' => 'Duplicate payment',
            'status' => 'pending',
            'requested_by' => $admin->id,
        ]);

        // A user without finance.refund cannot approve or reject (principal has no finance permissions).
        $this->actingAs($principal)->post(route('finance.refunds.approve', $refund))->assertForbidden();
        $this->actingAs($principal)->post(route('finance.refunds.reject', $refund))->assertForbidden();
        $this->assertSame('pending', $refund->fresh()->status);

        // Principal has no finance.view access at all.
        $this->actingAs($principal)->get(route('finance.refunds.index'))->assertForbidden();

        $this->actingAs($officer)->post(route('finance.refunds.approve', $refund))->assertRedirect();
        $this->assertSame('approved', $refund->fresh()->status);

        $this->actingAs($principal)
            ->get(route('finance.scholarships.index'))
            ->assertForbidden();
    }

    public function test_scholarship_records_are_administrative_only_and_manageable(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $otherStructure = $this->academicSetup($otherSchool);
        $otherStudent = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section']);

        $officer = $this->userWithRole($school, 'finance_officer');
        $otherOfficer = $this->userWithRole($otherSchool, 'finance_officer');

        $feeType = FeeType::query()->create([
            'school_id' => $school->id,
            'name' => 'Tuition',
            'code' => 'TUI',
            'category' => 'school',
            'is_active' => true,
        ]);

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 2000,
            'amount_paid' => 0,
            'balance' => 2000,
            'status' => 'unpaid',
        ]);

        // Percentage discounts cannot exceed 100%.
        $this->actingAs($officer)
            ->post(route('finance.scholarships.store'), [
                'student_id' => $student->id,
                'name' => 'Invalid scholarship',
                'discount_type' => 'percent',
                'discount_value' => 120,
            ])
            ->assertSessionHasErrors('discount_value');
        $this->assertSame(0, Scholarship::query()->count());

        // Students from another school are rejected by validation.
        $this->actingAs($officer)
            ->post(route('finance.scholarships.store'), [
                'student_id' => $otherStudent->id,
                'name' => 'Cross-school scholarship',
                'discount_type' => 'percent',
                'discount_value' => 25,
            ])
            ->assertSessionHasErrors('student_id');

        // Record a percentage scholarship.
        $this->actingAs($officer)
            ->post(route('finance.scholarships.store'), [
                'student_id' => $student->id,
                'fee_type_id' => $feeType->id,
                'academic_year_id' => $structure['year']->id,
                'name' => 'Merit scholarship 2026',
                'discount_type' => 'percent',
                'discount_value' => 25,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $percent = Scholarship::query()->firstOrFail();
        $this->assertSame('25.00', (string) $percent->discount_percent);
        $this->assertNull($percent->discount_amount);
        $this->assertTrue($percent->is_active);
        $this->assertSame($officer->id, $percent->approved_by);
        $this->assertSame('25%', $percent->discountLabel());
        $this->assertTrue(AuditLog::query()->where('action', 'finance.scholarship_recorded')->exists());

        // Record a fixed amount scholarship.
        $this->actingAs($officer)
            ->post(route('finance.scholarships.store'), [
                'student_id' => $student->id,
                'name' => 'Need-based grant',
                'discount_type' => 'amount',
                'discount_value' => 500,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $fixed = Scholarship::query()->where('name', 'Need-based grant')->firstOrFail();
        $this->assertNull($fixed->discount_percent);
        $this->assertSame('500.00', (string) $fixed->discount_amount);
        $this->assertSame('500.00 ETB', $fixed->discountLabel());

        // Recording scholarships does not alter existing invoices.
        $invoice->refresh();
        $this->assertSame('2000.00', (string) $invoice->amount);
        $this->assertSame('2000.00', (string) $invoice->balance);
        $this->assertSame('unpaid', $invoice->status);

        // Toggle active state.
        $this->actingAs($officer)
            ->post(route('finance.scholarships.toggle', $percent))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertFalse($percent->fresh()->is_active);
        $this->assertTrue(AuditLog::query()->where('action', 'finance.scholarship_status_changed')->exists());

        // Another school cannot view or change this scholarship.
        $this->actingAs($otherOfficer)->get(route('finance.scholarships.index'))->assertOk()->assertDontSee('Merit scholarship 2026');
        $this->actingAs($otherOfficer)->post(route('finance.scholarships.toggle', $fixed))->assertNotFound();
        $this->actingAs($otherOfficer)->delete(route('finance.scholarships.destroy', $fixed))->assertNotFound();

        // Index filters and search.
        $this->actingAs($officer)
            ->get(route('finance.scholarships.index', ['q' => 'Merit', 'status' => 'inactive']))
            ->assertOk()
            ->assertSee('Merit scholarship 2026')
            ->assertDontSee('Need-based grant');

        // Delete a scholarship record.
        $this->actingAs($officer)
            ->delete(route('finance.scholarships.destroy', $fixed))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertNull(Scholarship::query()->find($fixed->id));
        $this->assertTrue(AuditLog::query()->where('action', 'finance.scholarship_deleted')->exists());

        // Teacher has no finance access.
        $teacher = $this->userWithRole($school, 'teacher');
        $this->actingAs($teacher)->get(route('finance.scholarships.index'))->assertForbidden();
        $this->actingAs($teacher)
            ->post(route('finance.scholarships.store'), [
                'student_id' => $student->id,
                'name' => 'Teacher attempt',
                'discount_type' => 'amount',
                'discount_value' => 10,
            ])
            ->assertForbidden();
    }
}
