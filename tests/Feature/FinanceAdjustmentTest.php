<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\FeeType;
use App\Models\FinanceAdjustment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Refund;
use App\Models\Role;
use App\Models\Scholarship;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\FinanceAdjustmentService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinanceAdjustmentTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_adjustment_permissions_manual_validation_and_tenant_isolation(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $setup = $this->academicSetup($school);
        $otherSetup = $this->academicSetup($otherSchool);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $classmate = Student::factory()->forSchool($school)->create();
        $otherStudent = $this->enrolledStudent($otherSchool, $otherSetup['year'], $otherSetup['grade'], $otherSetup['section']);

        $officer = $this->userWithRole($school, 'finance_officer');
        $teacher = $this->userWithRole($school, 'teacher');
        $principal = $this->userWithRole($school, 'principal');
        $otherOfficer = $this->userWithRole($otherSchool, 'finance_officer');

        $feeType = FeeType::query()->create([
            'school_id' => $school->id,
            'name' => 'Tuition',
            'code' => 'TUI',
            'category' => 'school',
            'is_active' => true,
        ]);
        $inactiveFeeType = FeeType::query()->create([
            'school_id' => $school->id,
            'name' => 'Old lab fee',
            'code' => 'LAB',
            'category' => 'school',
            'is_active' => false,
        ]);
        $otherFeeType = FeeType::query()->create([
            'school_id' => $otherSchool->id,
            'name' => 'Other tuition',
            'code' => 'OTH',
            'category' => 'school',
            'is_active' => true,
        ]);

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'academic_year_id' => $setup['year']->id,
            'amount' => 1000,
            'amount_paid' => 0,
            'balance' => 1000,
            'status' => 'unpaid',
        ]);
        $classmateInvoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $classmate->id,
            'amount' => 500,
            'balance' => 500,
        ]);
        $otherInvoice = Invoice::factory()->create([
            'school_id' => $otherSchool->id,
            'student_id' => $otherStudent->id,
        ]);

        $this->assertTrue(Permission::query()->where('slug', 'finance.adjust')->exists());
        $this->assertTrue($officer->fresh()->hasPermission('finance.adjust'));
        $this->assertFalse($teacher->fresh()->hasPermission('finance.adjust'));

        // Finance view is required for the ledger screen.
        $this->actingAs($teacher)->get(route('finance.adjustments.index'))->assertForbidden();
        $this->actingAs($principal)->get(route('finance.adjustments.index'))->assertForbidden();
        $this->actingAs($teacher)->post(route('finance.adjustments.store'), [
            'source' => 'manual',
            'direction' => 'credit',
            'student_id' => $student->id,
            'amount' => 10,
            'reason' => 'Teacher attempt',
        ])->assertForbidden();

        // Viewers with finance.view but without finance.adjust can inspect the ledger only.
        $viewerRole = Role::query()->create([
            'name' => 'Finance Ledger Viewer',
            'slug' => 'finance_ledger_viewer',
            'scope' => 'school',
            'description' => 'Read-only finance ledger viewer.',
            'is_system' => false,
        ]);
        $viewerRole->permissions()->sync(
            Permission::query()->whereIn('slug', ['finance.view'])->pluck('id')
        );
        $viewer = User::factory()->create(['school_id' => $school->id]);
        $viewer->roles()->attach($viewerRole->id, ['school_id' => $school->id]);
        $viewer = $viewer->fresh();

        $this->actingAs($viewer)
            ->get(route('finance.adjustments.index'))
            ->assertOk()
            ->assertSee('Finance adjustments')
            ->assertSee('cannot record them')
            ->assertDontSee('Record an adjustment entry');

        $this->actingAs($viewer)->post(route('finance.adjustments.store'), [
            'source' => 'manual',
            'direction' => 'credit',
            'student_id' => $student->id,
            'amount' => 10,
            'reason' => 'Viewer attempt',
        ])->assertForbidden();

        $this->actingAs($officer)
            ->get(route('finance.adjustments.index'))
            ->assertOk()
            ->assertSee('Record an adjustment entry')
            ->assertSee('Adjustment records');

        // Manual validation rejects missing, mismatched and cross-school records.
        $manual = [
            'source' => 'manual',
            'direction' => 'debit',
            'student_id' => $student->id,
            'academic_year_id' => $setup['year']->id,
            'fee_type_id' => $feeType->id,
            'invoice_id' => $invoice->id,
            'amount' => 125.50,
            'reason' => 'Manual late-fee correction',
        ];

        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), array_merge($manual, ['direction' => 'credit']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('finance.adjustments.index'))
            ->assertSessionHas('success');

        $this->assertSame(1, FinanceAdjustment::withoutGlobalScopes()->count());
        $first = FinanceAdjustment::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($school->id, $first->school_id);
        $this->assertSame($student->id, $first->student_id);
        $this->assertSame($invoice->id, $first->invoice_id);
        $this->assertSame($setup['year']->id, $first->academic_year_id);
        $this->assertSame($feeType->id, $first->fee_type_id);
        $this->assertSame('manual', $first->source);
        $this->assertSame('credit', $first->direction);
        $this->assertSame('125.50', (string) $first->amount);
        $this->assertSame('ETB', $first->currency);
        $this->assertSame($officer->id, $first->recorded_by);
        $this->assertNotNull($first->recorded_at);
        $this->assertStringStartsWith('ADJ-'.strtoupper($school->code).'-', $first->reference_number);
        $this->assertSame('Credit (reduces amount owed)', $first->directionLabel());
        $this->assertSame('Manual adjustment', $first->sourceLabel());
        $this->assertTrue(AuditLog::query()->where('action', 'finance.adjustment_recorded')->exists());

        // Recording an adjustment leaves invoices and payments untouched.
        $invoice->refresh();
        $this->assertSame('1000.00', (string) $invoice->amount);
        $this->assertSame('0.00', (string) $invoice->amount_paid);
        $this->assertSame('1000.00', (string) $invoice->balance);
        $this->assertSame('unpaid', $invoice->status);

        // Invalid manual combinations.
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), array_merge($manual, ['student_id' => '']))
            ->assertSessionHasErrors('student_id');
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), array_merge($manual, ['direction' => 'sideways']))
            ->assertSessionHasErrors('direction');
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), array_merge($manual, ['invoice_id' => $classmateInvoice->id]))
            ->assertSessionHasErrors('invoice_id');
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), array_merge($manual, [
                'student_id' => $otherStudent->id,
                'academic_year_id' => $otherSetup['year']->id,
                'fee_type_id' => $otherFeeType->id,
                'invoice_id' => $otherInvoice->id,
            ]))
            ->assertSessionHasErrors(['student_id', 'academic_year_id', 'fee_type_id', 'invoice_id']);
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), array_merge($manual, ['amount' => 0]))
            ->assertSessionHasErrors('amount');
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), array_merge($manual, ['reason' => '']))
            ->assertSessionHasErrors('reason');
        $this->assertSame(1, FinanceAdjustment::withoutGlobalScopes()->count());

        // The ledger list supports filters and search and stays tenant-scoped.
        $this->actingAs($officer)
            ->get(route('finance.adjustments.index', ['source' => 'manual', 'direction' => 'credit', 'q' => $first->reference_number]))
            ->assertOk()
            ->assertSee($first->reference_number)
            ->assertSee('Manual late-fee correction')
            ->assertSee($student->fullName());

        $this->actingAs($officer)
            ->get(route('finance.adjustments.index', ['direction' => 'debit']))
            ->assertOk()
            ->assertDontSee($first->reference_number);

        $this->actingAs($otherOfficer)
            ->get(route('finance.adjustments.index'))
            ->assertOk()
            ->assertDontSee($first->reference_number);

        $this->actingAs($otherOfficer)
            ->post(route('finance.adjustments.store'), $manual)
            ->assertSessionHasErrors(['student_id', 'academic_year_id', 'fee_type_id', 'invoice_id']);
        $this->assertSame(1, FinanceAdjustment::withoutGlobalScopes()->count());

        // Factory creates a consistent school/student pair for later reporting tests.
        $factoryAdjustment = FinanceAdjustment::factory()->create();
        $factoryStudent = Student::withoutGlobalScopes()->findOrFail($factoryAdjustment->student_id);
        $this->assertSame($factoryStudent->school_id, $factoryAdjustment->school_id);
    }

    public function test_refund_adjustments_require_approved_refunds_and_do_not_mutate_payments_or_invoices(): void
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

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'academic_year_id' => $setup['year']->id,
            'amount' => 1200,
            'amount_paid' => 0,
            'balance' => 1200,
            'status' => 'unpaid',
        ]);
        $payment = Payment::factory()->verified()->create([
            'school_id' => $school->id,
            'invoice_id' => $invoice->id,
            'student_id' => $student->id,
            'amount' => 1000,
            'receipt_number' => 'RCP-ADJ-0001',
            'verified_by' => $officer->id,
        ]);
        $invoice->recalculate();
        $this->assertSame('partial', $invoice->fresh()->status);
        $this->assertSame('200.00', (string) $invoice->fresh()->balance);

        $pendingRefund = Refund::query()->create([
            'school_id' => $school->id,
            'payment_id' => $payment->id,
            'amount' => 200,
            'reason' => 'Pending refund request',
            'status' => 'pending',
            'requested_by' => $officer->id,
        ]);
        $approvedRefund = Refund::query()->create([
            'school_id' => $school->id,
            'payment_id' => $payment->id,
            'amount' => 400,
            'reason' => 'Approved refund request',
            'status' => 'approved',
            'requested_by' => $officer->id,
            'approved_by' => $officer->id,
            'approved_at' => now(),
        ]);
        $otherInvoice = Invoice::factory()->create([
            'school_id' => $otherSchool->id,
            'student_id' => $otherStudent->id,
            'amount' => 500,
            'balance' => 500,
        ]);
        $otherPayment = Payment::factory()->verified()->create([
            'school_id' => $otherSchool->id,
            'invoice_id' => $otherInvoice->id,
            'student_id' => $otherStudent->id,
            'amount' => 500,
        ]);
        $otherRefund = Refund::query()->create([
            'school_id' => $otherSchool->id,
            'payment_id' => $otherPayment->id,
            'amount' => 100,
            'reason' => 'Other school refund',
            'status' => 'approved',
            'requested_by' => $otherOfficer->id,
            'approved_by' => $otherOfficer->id,
            'approved_at' => now(),
        ]);

        // Pending and missing refunds cannot be posted.
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'refund',
                'refund_id' => $pendingRefund->id,
                'amount' => 200,
                'reason' => 'Pending refund ledger entry',
            ])
            ->assertSessionHasErrors('refund_id');
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'refund',
                'amount' => 200,
                'reason' => 'Missing refund',
            ])
            ->assertSessionHasErrors('refund_id');
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'refund',
                'refund_id' => $approvedRefund->id,
                'amount' => 400.01,
                'reason' => 'Over refund amount',
            ])
            ->assertSessionHasErrors('amount');
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'refund',
                'refund_id' => $otherRefund->id,
                'amount' => 100,
                'reason' => 'Cross-tenant refund',
            ])
            ->assertSessionHasErrors('refund_id');
        $this->assertSame(0, FinanceAdjustment::withoutGlobalScopes()->count());

        // Approved refunds post an explicit credit entry; direction is forced to credit.
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'refund',
                'direction' => 'debit',
                'refund_id' => $approvedRefund->id,
                'amount' => 400,
                'reason' => 'Refund ledger entry',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('finance.adjustments.index'))
            ->assertSessionHas('success');

        $adjustment = FinanceAdjustment::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('refund', $adjustment->source);
        $this->assertSame('credit', $adjustment->direction);
        $this->assertSame('400.00', (string) $adjustment->amount);
        $this->assertSame($school->id, $adjustment->school_id);
        $this->assertSame($student->id, $adjustment->student_id);
        $this->assertSame($invoice->id, $adjustment->invoice_id);
        $this->assertSame($setup['year']->id, $adjustment->academic_year_id);
        $this->assertSame($approvedRefund->id, $adjustment->refund_id);
        $this->assertNull($adjustment->scholarship_id);
        $this->assertSame($officer->id, $adjustment->recorded_by);
        $this->assertTrue(AuditLog::query()->where('action', 'finance.adjustment_recorded')->exists());

        // No payment, receipt, refund reservation or invoice balance was changed.
        $payment->refresh();
        $invoice->refresh();
        $this->assertSame('verified', $payment->status);
        $this->assertSame('RCP-ADJ-0001', $payment->receipt_number);
        $this->assertSame('1000.00', (string) $payment->amount);
        $this->assertSame('1000.00', (string) $invoice->amount_paid);
        $this->assertSame('200.00', (string) $invoice->balance);
        $this->assertSame('partial', $invoice->status);
        $this->assertSame(400.0, $payment->refundableAmount());

        // One adjustment per refund.
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'refund',
                'refund_id' => $approvedRefund->id,
                'amount' => 50,
                'reason' => 'Duplicate refund entry',
            ])
            ->assertSessionHasErrors('refund_id');
        $this->assertSame(1, FinanceAdjustment::withoutGlobalScopes()->count());

        // The refund disappears from the eligible create list once posted.
        $this->actingAs($officer)
            ->get(route('finance.adjustments.index'))
            ->assertOk()
            ->assertSee($adjustment->reference_number)
            ->assertSee('Refund #'.$approvedRefund->id)
            ->assertViewHas('refunds', fn ($refunds) => $refunds->isEmpty());

        $this->actingAs($otherOfficer)
            ->get(route('finance.adjustments.index'))
            ->assertOk()
            ->assertDontSee($adjustment->reference_number);
    }

    public function test_scholarship_adjustments_require_active_scholarships_and_respect_fixed_discount_caps(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $classmate = Student::factory()->forSchool($school)->create();
        $otherSetup = $this->academicSetup($otherSchool);
        $otherStudent = $this->enrolledStudent($otherSchool, $otherSetup['year'], $otherSetup['grade'], $otherSetup['section']);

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
            'academic_year_id' => $setup['year']->id,
            'amount' => 2000,
            'amount_paid' => 0,
            'balance' => 2000,
            'status' => 'unpaid',
        ]);
        $classmateInvoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $classmate->id,
            'amount' => 800,
            'balance' => 800,
        ]);

        $fixed = Scholarship::query()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'fee_type_id' => $feeType->id,
            'name' => 'Need-based grant',
            'discount_amount' => 500,
            'academic_year_id' => $setup['year']->id,
            'is_active' => true,
            'approved_by' => $officer->id,
        ]);
        $percent = Scholarship::query()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'fee_type_id' => $feeType->id,
            'name' => 'Merit scholarship',
            'discount_percent' => 25,
            'academic_year_id' => $setup['year']->id,
            'is_active' => true,
            'approved_by' => $officer->id,
        ]);
        $inactive = Scholarship::query()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'name' => 'Inactive award',
            'discount_amount' => 300,
            'is_active' => false,
            'approved_by' => $officer->id,
        ]);
        $otherScholarship = Scholarship::query()->create([
            'school_id' => $otherSchool->id,
            'student_id' => $otherStudent->id,
            'name' => 'Other school award',
            'discount_amount' => 200,
            'is_active' => true,
            'approved_by' => $otherOfficer->id,
        ]);

        // Inactive, missing, cross-tenant, mismatched-invoice and over-cap entries are rejected.
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'scholarship',
                'scholarship_id' => $inactive->id,
                'amount' => 100,
                'reason' => 'Inactive scholarship entry',
            ])
            ->assertSessionHasErrors('scholarship_id');
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'scholarship',
                'scholarship_id' => $otherScholarship->id,
                'amount' => 100,
                'reason' => 'Cross-tenant scholarship entry',
            ])
            ->assertSessionHasErrors('scholarship_id');
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'scholarship',
                'scholarship_id' => $fixed->id,
                'invoice_id' => $classmateInvoice->id,
                'amount' => 100,
                'reason' => 'Mismatched invoice entry',
            ])
            ->assertSessionHasErrors('invoice_id');
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'scholarship',
                'scholarship_id' => $fixed->id,
                'amount' => 500.01,
                'reason' => 'Over fixed discount entry',
            ])
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, FinanceAdjustment::withoutGlobalScopes()->count());

        // Fixed-amount scholarship posts a credit entry linked to the chosen invoice.
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'scholarship',
                'direction' => 'debit',
                'scholarship_id' => $fixed->id,
                'invoice_id' => $invoice->id,
                'amount' => 500,
                'reason' => 'Need-based grant ledger entry',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('finance.adjustments.index'))
            ->assertSessionHas('success');

        $fixedAdjustment = FinanceAdjustment::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('scholarship', $fixedAdjustment->source);
        $this->assertSame('credit', $fixedAdjustment->direction);
        $this->assertSame('500.00', (string) $fixedAdjustment->amount);
        $this->assertSame($student->id, $fixedAdjustment->student_id);
        $this->assertSame($feeType->id, $fixedAdjustment->fee_type_id);
        $this->assertSame($setup['year']->id, $fixedAdjustment->academic_year_id);
        $this->assertSame($invoice->id, $fixedAdjustment->invoice_id);
        $this->assertSame($fixed->id, $fixedAdjustment->scholarship_id);
        $this->assertNull($fixedAdjustment->refund_id);
        $this->assertTrue(AuditLog::query()->where('action', 'finance.adjustment_recorded')->exists());

        // Invoice and scholarship remain unchanged and the adjustment cannot be duplicated.
        $invoice->refresh();
        $this->assertSame('2000.00', (string) $invoice->balance);
        $this->assertSame('2000.00', (string) $invoice->amount);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertTrue($fixed->fresh()->is_active);

        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'scholarship',
                'scholarship_id' => $fixed->id,
                'amount' => 100,
                'reason' => 'Duplicate scholarship entry',
            ])
            ->assertSessionHasErrors('scholarship_id');

        // Percentage scholarships accept an explicit positive amount without a fixed cap.
        $this->actingAs($officer)
            ->post(route('finance.adjustments.store'), [
                'source' => 'scholarship',
                'scholarship_id' => $percent->id,
                'amount' => 500,
                'reason' => 'Merit scholarship ledger entry',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('finance.adjustments.index'));

        $percentAdjustment = FinanceAdjustment::withoutGlobalScopes()
            ->where('scholarship_id', $percent->id)
            ->firstOrFail();
        $this->assertSame('credit', $percentAdjustment->direction);
        $this->assertSame('500.00', (string) $percentAdjustment->amount);
        $this->assertSame($feeType->id, $percentAdjustment->fee_type_id);
        $this->assertNull($percentAdjustment->invoice_id);
        $this->assertSame(2, FinanceAdjustment::withoutGlobalScopes()->count());

        $this->actingAs($officer)
            ->get(route('finance.adjustments.index', ['source' => 'scholarship']))
            ->assertOk()
            ->assertSee('Need-based grant ledger entry')
            ->assertSee('Merit scholarship ledger entry')
            ->assertSee('1,000.00');

        $this->actingAs($otherOfficer)
            ->get(route('finance.adjustments.index'))
            ->assertOk()
            ->assertDontSee('Need-based grant ledger entry');
    }

    public function test_adjustment_service_validates_sources_and_amounts_directly(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $officer = $this->userWithRole($school, 'finance_officer');

        $service = app(FinanceAdjustmentService::class);

        try {
            $service->record($school->id, [
                'source' => 'manual',
                'direction' => 'credit',
                'student_id' => $student->id,
                'amount' => 0,
                'reason' => 'Zero amount',
            ], $officer);
            $this->fail('Zero-amount adjustment should fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        try {
            $service->record($school->id, [
                'source' => 'bogus',
                'direction' => 'credit',
                'student_id' => $student->id,
                'amount' => 10,
                'reason' => 'Unknown source',
            ], $officer);
            $this->fail('Unknown adjustment source should fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('source', $exception->errors());
        }

        $this->assertSame(0, FinanceAdjustment::withoutGlobalScopes()->count());
    }
}
