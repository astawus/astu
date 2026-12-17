<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class LmsFinanceAccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_free_course_enrolment_needs_no_payment(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $learner = $this->studentUser($school, $student);

        $course = Course::factory()->published()->create([
            'school_id' => $school->id,
            'is_free' => true,
            'price' => 0,
        ]);

        $this->actingAs($learner)
            ->post(route('lms.courses.enroll', $course))
            ->assertRedirect(route('lms.courses.learn', $course));

        $this->assertDatabaseHas('course_enrollments', [
            'course_id' => $course->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);

        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('student_id', $student->id)->count());
    }

    public function test_paid_course_unlocks_only_after_the_lms_invoice_is_verified_paid(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $learner = $this->studentUser($school, $student);
        $officer = $this->userWithRole($school, 'finance_officer');

        $course = Course::factory()->published()->paid(500)->create(['school_id' => $school->id]);

        $this->actingAs($learner)
            ->post(route('lms.courses.enroll', $course))
            ->assertRedirect();

        $invoice = Invoice::withoutGlobalScopes()
            ->where('student_id', $student->id)
            ->where('category', 'lms')
            ->firstOrFail();

        $this->assertSame(500.0, (float) $invoice->amount);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(0, CourseEnrollment::withoutGlobalScopes()->where('course_id', $course->id)->count());

        $this->actingAs($learner)
            ->get(route('portal.student.invoices.show', $invoice))
            ->assertOk()
            ->assertSee($invoice->invoice_number);

        $this->actingAs($learner)
            ->post(route('portal.student.invoices.pay', $invoice), [
                'amount' => 500,
                'method' => 'telebirr',
                'reference' => 'TB-884219',
                'provider_transaction_id' => 'TX-773100',
                'payer_phone' => '+251911000003',
            ])
            ->assertRedirect(route('portal.student.invoices.show', $invoice));

        $payment = Payment::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('pending', $payment->status);
        $this->assertSame('telebirr', $payment->method);
        $this->assertSame($student->id, $payment->student_id);

        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(500.0, (float) $invoice->balance);
        $this->assertSame(0.0, (float) $invoice->amount_paid);

        $this->actingAs($officer)
            ->post(route('finance.payments.verify', $payment))
            ->assertRedirect();

        $payment->refresh();
        $invoice->refresh();

        $this->assertSame('verified', $payment->status);
        $this->assertNotNull($payment->receipt_number);
        $this->assertNotNull($payment->verified_at);
        $this->assertSame('paid', $invoice->status);
        $this->assertSame(0.0, (float) $invoice->balance);
        $this->assertSame(500.0, (float) $invoice->amount_paid);

        $this->actingAs($learner)
            ->post(route('lms.courses.enroll', $course))
            ->assertRedirect(route('lms.courses.learn', $course));

        $this->assertDatabaseHas('course_enrollments', [
            'course_id' => $course->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);
    }

    public function test_a_student_cannot_open_another_students_invoice(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $owner = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $intruder = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $intruderUser = $this->studentUser($school, $intruder);

        $invoice = Invoice::factory()->lms()->create([
            'school_id' => $school->id,
            'student_id' => $owner->id,
        ]);

        $this->actingAs($intruderUser)
            ->get(route('portal.student.invoices.show', $invoice))
            ->assertForbidden();

        $this->actingAs($intruderUser)
            ->post(route('portal.student.invoices.pay', $invoice), [
                'amount' => 100,
                'method' => 'manual',
            ])
            ->assertForbidden();

        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
    }
}
