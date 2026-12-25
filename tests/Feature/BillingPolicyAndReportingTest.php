<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\FeeExemption;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\LmsMaterial;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Scholarship;
use App\Models\School;
use App\Models\Student;
use App\Services\FinanceService;
use App\Services\LmsAccessService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BillingPolicyAndReportingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_invoice_generation_separates_fees_and_applies_discounts_scholarships_exemptions_and_effective_dates(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $exemptStudent = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $fullyExemptStudent = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);

        $school->update(['settings' => array_merge($school->settings ?? [], [
            'lms_discount_percent' => 10,
            'school_fee_discount_percent' => 10,
        ])]);

        $tuition = FeeType::query()->create(['school_id' => $school->id, 'name' => 'Tuition', 'code' => 'TUIT', 'category' => 'tuition', 'is_active' => true]);
        $registration = FeeType::query()->create(['school_id' => $school->id, 'name' => 'Registration', 'code' => 'REG', 'category' => 'registration', 'is_active' => true]);
        $lms = FeeType::query()->create(['school_id' => $school->id, 'name' => 'LMS Access', 'code' => 'LMS', 'category' => 'lms', 'is_active' => true]);

        FeeStructure::query()->create([
            'school_id' => $school->id, 'fee_type_id' => $tuition->id, 'academic_year_id' => $setup['year']->id,
            'grade_level_id' => $setup['grade']->id, 'name' => 'Grade tuition', 'amount' => 1000, 'currency' => 'ETB',
            'billing_period' => 'termly', 'is_active' => true,
        ]);
        FeeStructure::query()->create([
            'school_id' => $school->id, 'fee_type_id' => $registration->id, 'academic_year_id' => $setup['year']->id,
            'grade_level_id' => null, 'name' => 'Annual registration', 'amount' => 300, 'currency' => 'ETB',
            'billing_period' => 'annual', 'is_active' => true,
        ]);
        FeeStructure::query()->create([
            'school_id' => $school->id, 'fee_type_id' => $lms->id, 'academic_year_id' => $setup['year']->id,
            'grade_level_id' => null, 'name' => 'LMS access fee', 'amount' => 500, 'currency' => 'ETB',
            'billing_period' => 'monthly', 'is_active' => true,
        ]);
        FeeStructure::query()->create([
            'school_id' => $school->id, 'fee_type_id' => $tuition->id, 'academic_year_id' => $setup['year']->id,
            'grade_level_id' => null, 'name' => 'Future laboratory charge', 'amount' => 200, 'currency' => 'ETB',
            'billing_period' => 'once', 'effective_date' => now()->addDay()->toDateString(), 'is_active' => true,
        ]);

        Scholarship::query()->create([
            'school_id' => $school->id, 'student_id' => $student->id, 'fee_type_id' => $tuition->id,
            'name' => 'Merit scholarship', 'discount_percent' => 20, 'academic_year_id' => $setup['year']->id, 'is_active' => true,
        ]);

        FeeExemption::query()->create([
            'school_id' => $school->id, 'student_id' => $exemptStudent->id, 'academic_year_id' => $setup['year']->id,
            'fee_category' => 'school_fees', 'reason' => 'Staff ward', 'is_active' => true,
        ]);
        FeeExemption::query()->create([
            'school_id' => $school->id, 'student_id' => $fullyExemptStudent->id,
            'fee_category' => 'all', 'reason' => 'Institutional full waiver', 'is_active' => true,
        ]);

        $result = app(FinanceService::class)->generateInvoices($school, $setup['year']);

        $this->assertSame(4, $result['created']);
        $this->assertSame(5, $result['skipped']);

        $tuitionInvoice = Invoice::withoutGlobalScopes()
            ->where('school_id', $school->id)->where('student_id', $student->id)
            ->where('fee_category', 'tuition')->firstOrFail();
        $this->assertSame('school_fees', $tuitionInvoice->category);
        $this->assertSame('termly', $tuitionInvoice->billing_period);
        $this->assertSame(700.0, (float) $tuitionInvoice->amount);
        $this->assertSame(100.0, (float) $tuitionInvoice->discount_amount);
        $this->assertSame(200.0, (float) $tuitionInvoice->scholarship_amount);
        $this->assertSame(700.0, (float) $tuitionInvoice->balance);
        $this->assertSame('unpaid', $tuitionInvoice->status);

        $registrationInvoice = Invoice::withoutGlobalScopes()
            ->where('school_id', $school->id)->where('student_id', $student->id)
            ->where('fee_category', 'registration')->firstOrFail();
        $this->assertSame('school_fees', $registrationInvoice->category);
        $this->assertSame(270.0, (float) $registrationInvoice->amount);
        $this->assertSame(30.0, (float) $registrationInvoice->discount_amount);

        $lmsInvoice = Invoice::withoutGlobalScopes()
            ->where('school_id', $school->id)->where('student_id', $student->id)
            ->where('category', 'lms')->firstOrFail();
        $this->assertSame('lms_access', $lmsInvoice->fee_category);
        $this->assertSame('monthly', $lmsInvoice->billing_period);
        $this->assertSame(450.0, (float) $lmsInvoice->amount);
        $this->assertSame(50.0, (float) $lmsInvoice->discount_amount);

        $this->assertDatabaseMissing('invoices', ['description' => 'Future laboratory charge']);
        $this->assertSame(1, Invoice::withoutGlobalScopes()->where('student_id', $exemptStudent->id)->count());
        $this->assertSame(['lms'], Invoice::withoutGlobalScopes()->where('student_id', $exemptStudent->id)->pluck('category')->all());
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('student_id', $fullyExemptStudent->id)->count());

        // Exemptions never rewrite invoices that already exist.
        $this->assertSame(3, Invoice::withoutGlobalScopes()->where('student_id', $student->id)->count());

        $secondRun = app(FinanceService::class)->generateInvoices($school, $setup['year']);
        $this->assertSame(0, $secondRun['created']);
    }

    public function test_lms_policy_lifecycle_grace_renewal_and_suspension_rules(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $learner = $this->studentUser($school, $student);
        $officer = $this->userWithRole($school, 'finance_officer');

        $school->update(['settings' => array_merge($school->settings ?? [], [
            'lms_access_fee' => 600,
            'lms_access_enabled' => true,
            'lms_fee_required_for_paid_courses' => true,
            'lms_billing_period' => 'monthly',
            'lms_due_days' => 0,
            'lms_grace_period_days' => 5,
            'lms_validity_days' => 0,
            'lms_renewal_enabled' => true,
            'lms_suspension_rule' => 'suspend_after_grace',
            'lms_refund_policy' => 'administrative_review',
            'lms_discount_percent' => 0,
            'lms_compulsory_materials_exempt' => true,
        ])]);

        $course = Course::factory()->published()->paid(500)->create(['school_id' => $school->id]);
        $access = app(LmsAccessService::class);

        $this->actingAs($learner)
            ->post(route('lms.courses.enroll', $course))
            ->assertRedirect();

        $invoice = Invoice::withoutGlobalScopes()
            ->where('student_id', $student->id)->where('category', 'lms')->firstOrFail();
        $this->assertSame(600.0, (float) $invoice->amount);
        $this->assertSame('monthly', $invoice->billing_period);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(0, CourseEnrollment::withoutGlobalScopes()->where('course_id', $course->id)->count());
        $this->assertSame('pending_payment', $access->feeStatus($student)['state']);
        $this->assertFalse($access->hasPaidFee($student));

        // A pending payment never activates access.
        $this->actingAs($learner)->post(route('portal.student.invoices.pay', $invoice), [
            'amount' => 600,
            'method' => 'telebirr',
            'reference' => 'TB-59001',
        ])->assertRedirect(route('portal.student.invoices.show', $invoice));

        $payment = Payment::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('pending', $payment->status);
        $this->assertFalse($access->hasPaidFee($student->fresh()));
        $this->actingAs($learner)->post(route('lms.courses.enroll', $course))->assertRedirect();
        $this->assertSame(0, CourseEnrollment::withoutGlobalScopes()->where('course_id', $course->id)->count());

        $this->actingAs($officer)->post(route('finance.payments.verify', $payment))->assertRedirect();
        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertTrue($access->hasPaidFee($student->fresh()));

        $this->actingAs($learner)
            ->post(route('lms.courses.enroll', $course))
            ->assertRedirect(route('lms.courses.learn', $course));
        $this->actingAs($learner)->get(route('lms.courses.learn', $course))->assertOk();

        // Within the grace window paid access remains usable but renewal is flagged.
        $invoice->update([
            'period_start' => now()->subMonth()->toDateString(),
            'period_end' => now()->subDays(2)->toDateString(),
        ]);
        $grace = $access->feeStatus($student->fresh());
        $this->assertTrue($grace['eligible']);
        $this->assertSame('grace_period', $grace['state']);
        $this->assertTrue($grace['renewal_required']);
        $this->actingAs($learner)->get(route('lms.courses.learn', $course))->assertOk();
        $this->assertSame($invoice->id, $access->ensureFeeInvoice($student->fresh())->id);

        // Beyond grace the paid period expires, blocks access and creates a renewal invoice.
        $invoice->update(['period_end' => now()->subDays(10)->toDateString()]);
        $expired = $access->feeStatus($student->fresh());
        $this->assertFalse($expired['eligible']);
        $this->assertSame('expired', $expired['state']);
        $this->assertTrue($expired['renewal_required']);
        $this->actingAs($learner)->get(route('lms.courses.learn', $course))->assertForbidden();

        $renewal = $access->ensureFeeInvoice($student->fresh());
        $this->assertNotSame($invoice->id, $renewal->id);
        $this->assertSame('unpaid', $renewal->status);
        $this->assertSame(600.0, (float) $renewal->amount);

        // Overdue renewal: suspended after grace, no-suspension records overdue, immediate ignores grace.
        $renewal->update(['due_date' => now()->subDays(10)->toDateString()]);
        $this->assertSame('suspended', $access->feeStatus($student->fresh())['state']);
        $this->assertFalse($access->hasPaidFee($student->fresh()));

        $school->update(['settings' => array_merge($school->fresh()->settings ?? [], ['lms_suspension_rule' => 'none'])]);
        $overdue = $access->feeStatus($student->fresh());
        $this->assertTrue($overdue['eligible']);
        $this->assertSame('overdue', $overdue['state']);

        $school->update(['settings' => array_merge($school->fresh()->settings ?? [], [
            'lms_suspension_rule' => 'immediate',
            'lms_grace_period_days' => 30,
        ])]);
        $renewal->update(['due_date' => now()->subDay()->toDateString()]);
        $immediate = $access->feeStatus($student->fresh());
        $this->assertFalse($immediate['eligible']);
        $this->assertSame('suspended', $immediate['state']);
        $this->assertSame('immediate', $access->policy($school->fresh())['suspension_rule']);
        $this->assertSame('administrative_review', $access->policy($school->fresh())['refund_policy']);
    }

    public function test_effective_date_disabled_billing_and_institutional_exemptions_control_fee_requirement(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $exemptStudent = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $access = app(LmsAccessService::class);

        // Future effective date: fee not required yet and no invoice is issued.
        $school->update(['settings' => array_merge($school->settings ?? [], [
            'lms_access_enabled' => true,
            'lms_fee_required_for_paid_courses' => true,
            'lms_effective_date' => now()->addDays(3)->toDateString(),
        ])]);
        $course = Course::factory()->published()->paid(500)->create(['school_id' => $school->id]);
        $future = $access->feeStatus($student);
        $this->assertTrue($future['eligible']);
        $this->assertSame('not_required', $future['state']);
        $this->assertFalse($future['fee_required']);

        $learner = $this->studentUser($school, $student);
        $this->actingAs($learner)
            ->post(route('lms.courses.enroll', $course))
            ->assertRedirect(route('lms.courses.learn', $course));
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('student_id', $student->id)->where('category', 'lms')->count());

        // Disabling LMS fee billing also removes the fee requirement.
        $school->update(['settings' => array_merge($school->fresh()->settings ?? [], ['lms_access_enabled' => false])]);
        $this->assertSame('not_required', $access->feeStatus($student->fresh())['state']);
        $this->assertFalse($access->policy($school->fresh())['fee_required']);

        // Active institutional exemption grants access without an invoice.
        FeeExemption::query()->create([
            'school_id' => $school->id, 'student_id' => $exemptStudent->id,
            'fee_category' => 'lms_access', 'reason' => 'Scholar exemption', 'is_active' => true,
        ]);
        $school->update(['settings' => array_merge($school->fresh()->settings ?? [], [
            'lms_access_enabled' => true,
            'lms_effective_date' => null,
        ])]);
        $status = $access->feeStatus($exemptStudent->fresh());
        $this->assertTrue($status['eligible']);
        $this->assertSame('exempt', $status['state']);
        $this->assertTrue($status['exempt']);

        // Future-dated and inactive exemptions are ignored.
        FeeExemption::query()->where('student_id', $exemptStudent->id)->update([
            'valid_from' => now()->addDay()->toDateString(),
        ]);
        $this->assertSame('payment_required', $access->feeStatus($exemptStudent->fresh())['state']);
        FeeExemption::query()->where('student_id', $exemptStudent->id)->update([
            'valid_from' => null,
            'is_active' => false,
        ]);
        $this->assertSame('payment_required', $access->feeStatus($exemptStudent->fresh())['state']);
    }

    public function test_optional_course_pricing_gates_independently_while_compulsory_materials_stay_available(): void
    {
        $this->seedAccessControl();
        Storage::fake('local');

        $school = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $exemptStudent = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $learner = $this->studentUser($school, $student);
        $exemptLearner = $this->studentUser($school, $exemptStudent);
        $officer = $this->userWithRole($school, 'finance_officer');

        // An unpaid LMS access invoice must never block compulsory school-provided materials.
        Invoice::factory()->lms(500)->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        $compulsory = Course::factory()->published()->paid(500)->create([
            'school_id' => $school->id,
            'course_type' => 'compulsory',
        ]);

        $this->actingAs($learner)
            ->post(route('lms.courses.enroll', $compulsory))
            ->assertRedirect(route('lms.courses.learn', $compulsory));
        $this->actingAs($learner)->get(route('lms.courses.learn', $compulsory))->assertOk();
        $this->assertSame(1, CourseEnrollment::withoutGlobalScopes()->where('course_id', $compulsory->id)->where('student_id', $student->id)->count());
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('course_id', $compulsory->id)->count());

        Storage::disk('local')->put('library/compulsory-notes.pdf', '%PDF-1.4 sample');
        $compulsoryMaterial = LmsMaterial::query()->create([
            'school_id' => $school->id, 'course_id' => $compulsory->id, 'uploaded_by' => $officer->id,
            'title' => 'Compulsory notes', 'category' => 'book', 'file_path' => 'library/compulsory-notes.pdf',
            'original_name' => 'compulsory-notes.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 16,
            'download_count' => 0, 'status' => 'active',
        ]);
        $this->actingAs($learner)->get(route('lms.library.download', $compulsoryMaterial))->assertOk();

        // Optional course with independent pricing gets a separate invoice at the course price.
        $optional = Course::factory()->published()->paid(900)->create([
            'school_id' => $school->id,
            'optional_pricing_enabled' => true,
        ]);
        $this->assertSame('optional_course', app(LmsAccessService::class)->billingMode($optional));

        $enrol = $this->actingAs($learner)->post(route('lms.courses.enroll', $optional));
        $courseInvoice = Invoice::withoutGlobalScopes()
            ->where('student_id', $student->id)->where('category', 'optional_course')->firstOrFail();
        $enrol->assertRedirect(route('portal.student.invoices.show', $courseInvoice));
        $this->assertSame('optional_course', $courseInvoice->fee_category);
        $this->assertSame($optional->id, $courseInvoice->course_id);
        $this->assertSame(900.0, (float) $courseInvoice->amount);
        $this->assertSame('one_time', $courseInvoice->billing_period);
        $this->assertSame(0, CourseEnrollment::withoutGlobalScopes()->where('course_id', $optional->id)->count());
        $this->actingAs($learner)->get(route('lms.courses.learn', $optional))->assertForbidden();

        // Library material tied to the optional paid course is also gated.
        Storage::disk('local')->put('library/optional-notes.pdf', '%PDF-1.4 sample');
        $optionalMaterial = LmsMaterial::query()->create([
            'school_id' => $school->id, 'course_id' => $optional->id, 'uploaded_by' => $officer->id,
            'title' => 'Optional notes', 'category' => 'book', 'file_path' => 'library/optional-notes.pdf',
            'original_name' => 'optional-notes.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 16,
            'download_count' => 0, 'status' => 'active',
        ]);
        $this->actingAs($learner)->get(route('lms.library.download', $optionalMaterial))->assertForbidden();

        // Verified payment unlocks the optional course and its material.
        $this->actingAs($learner)->post(route('portal.student.invoices.pay', $courseInvoice), [
            'amount' => 900,
            'method' => 'cbe_birr',
            'reference' => 'CBE-59002',
        ])->assertRedirect();
        $payment = Payment::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->actingAs($officer)->post(route('finance.payments.verify', $payment))->assertRedirect();
        $this->assertSame('paid', $courseInvoice->fresh()->status);

        $this->actingAs($learner)
            ->post(route('lms.courses.enroll', $optional))
            ->assertRedirect(route('lms.courses.learn', $optional));
        $this->actingAs($learner)->get(route('lms.library.download', $optionalMaterial))->assertOk();

        // Public paid courses automatically use independent optional-course pricing.
        $public = Course::factory()->published()->paid(350)->create([
            'school_id' => $school->id,
            'course_type' => 'public',
            'optional_pricing_enabled' => false,
        ]);
        $this->assertTrue($public->usesOptionalCoursePricing());

        // An optional_course exemption allows enrolment without an invoice.
        FeeExemption::query()->create([
            'school_id' => $school->id, 'student_id' => $exemptStudent->id,
            'fee_category' => 'optional_course', 'reason' => 'Optional course waiver', 'is_active' => true,
        ]);
        $this->actingAs($exemptLearner)
            ->post(route('lms.courses.enroll', $optional))
            ->assertRedirect(route('lms.courses.learn', $optional));
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('student_id', $exemptStudent->id)->where('category', 'optional_course')->count());
    }

    public function test_access_respects_account_school_grade_publication_and_tenant_boundaries(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $setup = $this->academicSetup($school);
        $otherSetup = $this->academicSetup($otherSchool);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $learner = $this->studentUser($school, $student);
        $access = app(LmsAccessService::class);

        $course = Course::factory()->published()->paid(500)->create(['school_id' => $school->id]);

        // Inactive student account is blocked even with no fee due.
        $school->update(['settings' => array_merge($school->settings ?? [], ['lms_access_enabled' => false])]);
        $student->update(['status' => 'suspended']);
        $inactive = $access->feeStatus($student->fresh());
        $this->assertFalse($inactive['eligible']);
        $this->assertSame('account_inactive', $inactive['state']);
        $this->assertFalse($access->enrolmentDecision($student->fresh(), $course)['allowed']);
        $this->actingAs($learner)->post(route('lms.courses.enroll', $course))->assertSessionHas('error');
        $this->assertSame(0, CourseEnrollment::withoutGlobalScopes()->where('course_id', $course->id)->count());

        // Inactive school (unauthorised) is blocked.
        $student->update(['status' => 'active']);
        $school->update(['status' => 'inactive']);
        $unauthorised = $access->feeStatus($student->fresh(), $school->fresh());
        $this->assertFalse($unauthorised['eligible']);
        $this->assertSame('school_unauthorized', $unauthorised['state']);

        $school->update(['status' => 'active']);

        // Draft courses cannot be enrolled in.
        $draft = Course::factory()->paid(500)->create(['school_id' => $school->id, 'status' => 'draft']);
        $this->assertFalse($access->enrolmentDecision($student->fresh(), $draft)['allowed']);

        // Grade-restricted courses require a matching active enrolment grade.
        $otherGrade = GradeLevel::factory()->grade(11)->create(['school_id' => $school->id]);
        $gradeRestricted = Course::factory()->published()->paid(500)->create([
            'school_id' => $school->id,
            'grade_level_id' => $otherGrade->id,
        ]);
        $decision = $access->enrolmentDecision($student->fresh(), $gradeRestricted);
        $this->assertFalse($decision['allowed']);
        $this->assertFalse($decision['payment_required']);
        $this->assertStringContainsString('grade level', $decision['reason']);

        // Ineligible courses never generate invoices when the student opens or attempts enrolment.
        $this->actingAs($learner)->get(route('lms.courses.show', $gradeRestricted))->assertOk();
        $this->actingAs($learner)->post(route('lms.courses.enroll', $gradeRestricted))->assertSessionHas('error');
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('student_id', $student->id)->count());

        // Cross-school course is rejected as ineligible.
        $foreign = Course::factory()->published()->paid(500)->create(['school_id' => $otherSchool->id]);
        $foreignDecision = $access->enrolmentDecision($student->fresh(), $foreign);
        $this->assertFalse($foreignDecision['allowed']);
        $this->assertFalse($foreignDecision['payment_required']);
        $this->assertStringContainsString('another school', $foreignDecision['reason']);
        $this->actingAs($learner)->post(route('lms.courses.enroll', $foreign))->assertNotFound();

        $this->assertFalse($access->accessDecision($student->fresh(), $course)['allowed']);
        $this->assertTrue($otherSetup['year']->school_id === $otherSchool->id);
    }

    public function test_fee_exemption_management_is_tenant_scoped_audited_and_does_not_rewrite_invoices(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $setup = $this->academicSetup($school);
        $otherSetup = $this->academicSetup($otherSchool);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $foreignStudent = $this->enrolledStudent($otherSchool, $otherSetup['year'], $otherSetup['grade'], $otherSetup['section']);
        $officer = $this->userWithRole($school, 'finance_officer');
        $foreignOfficer = $this->userWithRole($otherSchool, 'finance_officer');
        $teacher = $this->userWithRole($school, 'teacher');

        $invoice = Invoice::factory()->lms(500)->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
        ]);

        $this->actingAs($teacher)->get(route('finance.exemptions.index'))->assertForbidden();
        $this->actingAs($teacher)->post(route('finance.exemptions.store'), [
            'student_id' => $student->id,
            'fee_category' => 'lms_access',
            'reason' => 'Teacher attempt',
        ])->assertForbidden();

        $this->actingAs($officer)->get(route('finance.exemptions.index'))
            ->assertOk()
            ->assertSee('Record an exemption')
            ->assertSee('Compulsory school-provided educational materials');

        $this->actingAs($officer)->post(route('finance.exemptions.store'), [
            'student_id' => $student->id,
            'academic_year_id' => $setup['year']->id,
            'fee_category' => 'lms_access',
            'reason' => 'Board-approved hardship waiver',
            'valid_to' => now()->addMonth()->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');

        $exemption = FeeExemption::withoutGlobalScopes()->where('school_id', $school->id)->firstOrFail();
        $this->assertSame($student->id, $exemption->student_id);
        $this->assertSame($setup['year']->id, $exemption->academic_year_id);
        $this->assertSame($officer->id, $exemption->approved_by);
        $this->assertTrue($exemption->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'finance.fee_exemption_created']);

        // Existing invoice records remain unchanged after recording an exemption.
        $invoice->refresh();
        $this->assertSame(500.0, (float) $invoice->amount);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(500.0, (float) $invoice->balance);

        // Cross-school references and invalid categories are rejected.
        $this->actingAs($officer)->post(route('finance.exemptions.store'), [
            'student_id' => $foreignStudent->id,
            'fee_category' => 'all',
            'reason' => 'Foreign student',
        ])->assertSessionHasErrors('student_id');
        $this->actingAs($officer)->post(route('finance.exemptions.store'), [
            'student_id' => $student->id,
            'academic_year_id' => $otherSetup['year']->id,
            'fee_category' => 'all',
            'reason' => 'Foreign year',
        ])->assertSessionHasErrors('academic_year_id');
        $this->actingAs($officer)->post(route('finance.exemptions.store'), [
            'student_id' => $student->id,
            'fee_category' => 'not_a_fee',
            'reason' => 'Invalid category',
        ])->assertSessionHasErrors('fee_category');

        // Another school cannot toggle or delete this exemption.
        $this->actingAs($foreignOfficer)->post(route('finance.exemptions.toggle', $exemption))->assertNotFound();
        $this->actingAs($foreignOfficer)->delete(route('finance.exemptions.destroy', $exemption))->assertNotFound();
        $this->assertTrue($exemption->fresh()->is_active);

        $this->actingAs($officer)->post(route('finance.exemptions.toggle', $exemption))->assertRedirect();
        $this->assertFalse($exemption->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'finance.fee_exemption_status_changed']);

        $this->actingAs($officer)->delete(route('finance.exemptions.destroy', $exemption))->assertRedirect();
        $this->assertNull(FeeExemption::withoutGlobalScopes()->find($exemption->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'finance.fee_exemption_deleted']);
    }

    public function test_finance_reports_break_down_revenue_refunds_transactions_and_optional_revenue_shares(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $officer = $this->userWithRole($school, 'finance_officer');
        $teacher = $this->userWithRole($school, 'teacher');

        $this->actingAs($teacher)->get(route('finance.reports'))->assertForbidden();

        $schoolFees = Invoice::factory()->create([
            'school_id' => $school->id, 'student_id' => $student->id, 'academic_year_id' => $setup['year']->id,
            'category' => 'school_fees', 'fee_category' => 'tuition', 'amount' => 700,
            'discount_amount' => 100, 'scholarship_amount' => 200, 'balance' => 700, 'status' => 'unpaid',
        ]);
        $lms = Invoice::factory()->lms(450)->create([
            'school_id' => $school->id, 'student_id' => $student->id, 'academic_year_id' => $setup['year']->id,
            'fee_category' => 'lms_access', 'discount_amount' => 50,
        ]);
        $optional = Invoice::factory()->create([
            'school_id' => $school->id, 'student_id' => $student->id, 'academic_year_id' => $setup['year']->id,
            'category' => 'optional_course', 'fee_category' => 'optional_course', 'amount' => 900,
            'balance' => 900, 'status' => 'unpaid',
        ]);
        $registration = Invoice::factory()->create([
            'school_id' => $school->id, 'student_id' => $student->id, 'academic_year_id' => $setup['year']->id,
            'category' => 'school_fees', 'fee_category' => 'registration', 'amount' => 300,
            'balance' => 300, 'status' => 'unpaid',
        ]);

        $paidAt = now()->subDay()->setTime(10, 0);
        $manual = Payment::factory()->verified()->create([
            'school_id' => $school->id, 'invoice_id' => $schoolFees->id, 'student_id' => $student->id,
            'amount' => 700, 'method' => 'manual', 'paid_at' => $paidAt, 'verified_at' => $paidAt,
            'receipt_number' => 'RCP-RPT-001',
        ]);
        $cbe = Payment::factory()->verified()->create([
            'school_id' => $school->id, 'invoice_id' => $lms->id, 'student_id' => $student->id,
            'amount' => 450, 'method' => 'cbe_birr', 'paid_at' => $paidAt, 'verified_at' => $paidAt,
            'receipt_number' => 'RCP-RPT-002',
        ]);
        Payment::factory()->create([
            'school_id' => $school->id, 'invoice_id' => $registration->id, 'student_id' => $student->id,
            'amount' => 100, 'method' => 'telebirr', 'status' => 'pending',
        ]);
        $schoolFees->recalculate();
        $lms->recalculate();

        Refund::query()->create(['school_id' => $school->id, 'payment_id' => $cbe->id, 'amount' => 100, 'reason' => 'Pending request', 'status' => 'pending']);
        Refund::query()->create(['school_id' => $school->id, 'payment_id' => $cbe->id, 'amount' => 50, 'reason' => 'Approved request', 'status' => 'approved', 'approved_at' => now()]);
        Refund::query()->create(['school_id' => $school->id, 'payment_id' => $cbe->id, 'amount' => 25, 'reason' => 'Rejected request', 'status' => 'rejected', 'approved_at' => now()]);

        FeeExemption::query()->create([
            'school_id' => $school->id, 'student_id' => $student->id, 'academic_year_id' => $setup['year']->id,
            'fee_category' => 'school_fees', 'reason' => 'Report exemption', 'is_active' => true,
        ]);

        $response = $this->actingAs($officer)->get(route('finance.reports', ['academic_year_id' => $setup['year']->id]));
        $response->assertOk();
        $response->assertSee('Revenue breakdown');
        $response->assertSee('Refunds summary');
        $response->assertSee('Daily transactions');
        $response->assertSee('RCP-RPT-001');
        $response->assertDontSee('Configured revenue shares');

        $response->assertViewHas('revenue', function (array $revenue): bool {
            return $revenue['school_fees'] === 700.0
                && $revenue['lms'] === 450.0
                && $revenue['optional_course'] === 900.0
                && $revenue['registration'] === 300.0
                && $revenue['other'] === 0.0
                && $revenue['total'] === 2350.0;
        });
        $response->assertViewHas('totals', function (array $totals): bool {
            return $totals['billed'] === 2350.0
                && $totals['collected'] === 1150.0
                && $totals['outstanding'] === 1200.0
                && $totals['discounts'] === 150.0
                && $totals['scholarships'] === 200.0;
        });
        $response->assertViewHas('refunds', function (array $refunds): bool {
            return $refunds['pending_count'] === 1 && $refunds['pending_amount'] === 100.0
                && $refunds['approved_count'] === 1 && $refunds['approved_amount'] === 50.0
                && $refunds['rejected_count'] === 1 && $refunds['rejected_amount'] === 25.0;
        });
        $response->assertViewHas('monthlyTransactions', fn ($rows): bool => $rows->count() === 1 && $rows->first()['total'] === 1150.0 && $rows->first()['count'] === 2);
        $response->assertViewHas('annualTransactions', fn ($rows): bool => $rows->count() === 1 && $rows->first()['total'] === 1150.0);
        $response->assertViewHas('dailyTransactions', fn ($rows): bool => $rows->contains(fn (array $row): bool => $row['date'] === $paidAt->toDateString() && $row['total'] === 1150.0));
        $response->assertViewHas('receiptHistory', fn ($rows): bool => $rows->count() === 2);
        $response->assertViewHas('exemptionsCount', 1);
        $response->assertViewHas('revenueShares', function (array $shares): bool {
            return $shares['enabled'] === false && $shares['admin_amount'] === null && $shares['instructor_amount'] === null;
        });

        $school->update(['settings' => array_merge($school->settings ?? [], [
            'revenue_share_enabled' => true,
            'admin_revenue_percent' => 20,
            'instructor_revenue_percent' => 30,
        ])]);

        $shared = $this->actingAs($officer)->get(route('finance.reports', ['academic_year_id' => $setup['year']->id]));
        $shared->assertOk();
        $shared->assertSee('Configured revenue shares');
        $shared->assertViewHas('revenueShares', function (array $shares): bool {
            return $shares['enabled'] === true
                && $shares['admin_percent'] === 20.0
                && $shares['instructor_percent'] === 30.0
                && $shares['admin_amount'] === 230.0
                && $shares['instructor_amount'] === 345.0
                && $shares['school_amount'] === 575.0;
        });

        $this->assertSame($student->id, $optional->student_id);
        $this->assertSame($school->id, $manual->school_id);
        $this->assertSame($school->id, $cbe->school_id);
    }

    public function test_settings_validate_lms_policy_and_combined_revenue_share_limits(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $finance = $this->userWithRole($school, 'finance_officer');

        $this->actingAs($admin)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('LMS billing period')
            ->assertSee('Optional course billing period');
        $this->actingAs($finance)->get(route('finance.settings.index'))
            ->assertOk()
            ->assertSee('Enable revenue share reporting')
            ->assertSee('Admin revenue share (%)');

        // Combined revenue shares above 100% are rejected.
        $this->actingAs($finance)->post(route('finance.settings.update'), [
            'payment_instructions' => 'Pay at the office.',
            'payment_contact' => '+251911000000',
            'revenue_share_enabled' => 1,
            'admin_revenue_percent' => 70,
            'instructor_revenue_percent' => 40,
        ])->assertSessionHasErrors('admin_revenue_percent');
        $this->assertFalse((bool) $school->fresh()->setting('revenue_share_enabled', false));

        $this->actingAs($finance)->post(route('finance.settings.update'), [
            'payment_instructions' => 'Pay at the office.',
            'payment_contact' => '+251911000000',
            'revenue_share_enabled' => 1,
            'admin_revenue_percent' => 20,
            'instructor_revenue_percent' => 30,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $school->refresh();
        $this->assertTrue((bool) $school->setting('revenue_share_enabled'));
        $this->assertSame(20.0, (float) $school->setting('admin_revenue_percent'));
        $this->assertSame(30.0, (float) $school->setting('instructor_revenue_percent'));

        $payload = [
            'name' => $school->name,
            'address' => $school->address,
            'currency' => 'ETB',
            'promotion_min_average' => 50,
            'promotion_min_attendance' => 75,
            'lms_access_fee' => 650,
            'lms_access_enabled' => 1,
            'lms_fee_required_for_paid_courses' => 1,
            'lms_billing_period' => 'monthly',
            'lms_effective_date' => now()->toDateString(),
            'lms_due_date' => now()->addDays(10)->toDateString(),
            'lms_due_days' => 7,
            'lms_grace_period_days' => 3,
            'lms_validity_days' => 45,
            'lms_renewal_enabled' => 1,
            'lms_suspension_rule' => 'immediate',
            'lms_refund_policy' => 'pro_rata',
            'lms_compulsory_materials_exempt' => 1,
            'lms_discount_percent' => 12.5,
            'school_fee_discount_percent' => 5,
            'optional_course_billing_period' => 'per_semester',
            'attendance_absence_alert' => 1,
            'sms_campaigns_enabled' => 1,
            'sms_campaign_max_recipients' => 100,
            'sms_campaign_daily_limit' => 500,
        ];

        $this->actingAs($admin)->post(route('settings.school.update'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $school->refresh();
        $this->assertSame(650.0, (float) $school->setting('lms_access_fee'));
        $this->assertSame('monthly', $school->setting('lms_billing_period'));
        $this->assertSame(now()->toDateString(), $school->setting('lms_effective_date'));
        $this->assertSame(7, (int) $school->setting('lms_due_days'));
        $this->assertSame(3, (int) $school->setting('lms_grace_period_days'));
        $this->assertSame(45, (int) $school->setting('lms_validity_days'));
        $this->assertSame('immediate', $school->setting('lms_suspension_rule'));
        $this->assertSame('pro_rata', $school->setting('lms_refund_policy'));
        $this->assertTrue((bool) $school->setting('lms_compulsory_materials_exempt'));
        $this->assertSame(12.5, (float) $school->setting('lms_discount_percent'));
        $this->assertSame(5.0, (float) $school->setting('school_fee_discount_percent'));
        $this->assertSame('per_semester', $school->setting('optional_course_billing_period'));

        $this->actingAs($admin)->post(route('settings.school.update'), array_merge($payload, [
            'lms_billing_period' => 'weekly',
            'lms_suspension_rule' => 'ban_forever',
            'lms_refund_policy' => 'cash_now',
        ]))->assertSessionHasErrors(['lms_billing_period', 'lms_suspension_rule', 'lms_refund_policy']);
    }
}
