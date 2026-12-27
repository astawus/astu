<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\Invoice;
use App\Models\School;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BulkActionsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function xpath(string $html): DOMXPath
    {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    public function test_invoice_bulk_due_date_update_changes_only_selected_open_invoices_in_the_current_school(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $otherStructure = $this->academicSetup($otherSchool);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $otherStudent = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section']);

        $officer = $this->userWithRole($school, 'finance_officer');
        $otherOfficer = $this->userWithRole($otherSchool, 'finance_officer');

        $originalDueDate = now()->addDays(7)->toDateString();
        $unpaid = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 1000,
            'balance' => 1000,
            'due_date' => $originalDueDate,
            'status' => 'unpaid',
        ]);
        $partial = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 1000,
            'amount_paid' => 250,
            'balance' => 750,
            'due_date' => $originalDueDate,
            'status' => 'partial',
        ]);
        $paid = Invoice::factory()->paid()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'due_date' => $originalDueDate,
        ]);
        $otherInvoice = Invoice::factory()->create([
            'school_id' => $otherSchool->id,
            'student_id' => $otherStudent->id,
            'due_date' => $originalDueDate,
            'status' => 'unpaid',
        ]);

        $newDueDate = now()->addDays(21)->toDateString();

        $this->actingAs($officer)
            ->post(route('finance.invoices.bulk'), [
                'invoice_ids' => [$unpaid->id, $partial->id],
                'due_date' => $newDueDate,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($newDueDate, $unpaid->fresh()->due_date->toDateString());
        $this->assertSame($newDueDate, $partial->fresh()->due_date->toDateString());
        $this->assertSame($originalDueDate, $paid->fresh()->due_date->toDateString());
        $this->assertSame($originalDueDate, $otherInvoice->fresh()->due_date->toDateString());
        $this->assertTrue(AuditLog::query()->where('action', 'finance.invoices_bulk_due_date_updated')->exists());

        // Cross-tenant invoice IDs are rejected by validation and leave data unchanged.
        $otherDueDate = now()->addDays(30)->toDateString();
        $this->actingAs($officer)
            ->post(route('finance.invoices.bulk'), [
                'invoice_ids' => [$otherInvoice->id],
                'due_date' => $otherDueDate,
            ])
            ->assertSessionHasErrors('invoice_ids.0');
        $this->assertSame($originalDueDate, $otherInvoice->fresh()->due_date->toDateString());

        $this->actingAs($otherOfficer)
            ->post(route('finance.invoices.bulk'), [
                'invoice_ids' => [$unpaid->id],
                'due_date' => $otherDueDate,
            ])
            ->assertSessionHasErrors('invoice_ids.0');
        $this->assertSame($newDueDate, $unpaid->fresh()->due_date->toDateString());

        // A selection containing a paid invoice fails atomically.
        $this->actingAs($officer)
            ->post(route('finance.invoices.bulk'), [
                'invoice_ids' => [$unpaid->id, $paid->id],
                'due_date' => $otherDueDate,
            ])
            ->assertSessionHasErrors('invoice_ids');
        $this->assertSame($newDueDate, $unpaid->fresh()->due_date->toDateString());
        $this->assertSame($originalDueDate, $paid->fresh()->due_date->toDateString());

        // Empty selection and past due date are rejected.
        $this->actingAs($officer)
            ->post(route('finance.invoices.bulk'), [
                'invoice_ids' => [],
                'due_date' => $otherDueDate,
            ])
            ->assertSessionHasErrors('invoice_ids');

        $this->actingAs($officer)
            ->post(route('finance.invoices.bulk'), [
                'invoice_ids' => [$unpaid->id],
                'due_date' => now()->subDay()->toDateString(),
            ])
            ->assertSessionHasErrors('due_date');
        $this->assertSame($newDueDate, $unpaid->fresh()->due_date->toDateString());
    }

    public function test_invoice_bulk_update_requires_finance_manage_permission(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $teacher = $this->userWithRole($school, 'teacher');
        $principal = $this->userWithRole($school, 'principal');

        foreach ([$teacher, $principal] as $user) {
            $this->actingAs($user)
                ->post(route('finance.invoices.bulk'), [
                    'invoice_ids' => [$invoice->id],
                    'due_date' => now()->addDays(14)->toDateString(),
                ])
                ->assertForbidden();
        }

        $this->assertSame(now()->addDays(5)->toDateString(), $invoice->fresh()->due_date->toDateString());
    }

    public function test_bulk_controls_render_for_editable_marks_and_unlocked_attendance_only(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $finance = $this->userWithRole($school, 'finance_officer');
        $structure = $this->academicSetup($school);
        $firstStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $secondStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $exam = Exam::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 100,
            'status' => 'draft',
        ]);

        $examResponse = $this->actingAs($admin)->get(route('exams.show', $exam))->assertOk();
        $examHtml = (string) $examResponse->getContent();
        $examXpath = $this->xpath($examHtml);

        $this->assertStringContainsString('data-bulk-form', $examHtml);
        $this->assertStringContainsString('data-bulk-kind="marks"', $examHtml);
        $this->assertStringContainsString('data-bulk-action="set-marks"', $examHtml);
        $this->assertStringContainsString('data-bulk-action="mark-absent"', $examHtml);
        $this->assertSame(1, $examXpath->query('//form[@data-bulk-kind="marks"]//input[@data-bulk-select-all][@aria-label="Select all students"]')->length);
        $this->assertSame(2, $examXpath->query('//form[@data-bulk-kind="marks"]//input[@data-bulk-select]')->length);
        $this->assertSame(1, $examXpath->query('//input[@data-bulk-select][@aria-label="Select '.$firstStudent->fullName().'"]')->length);
        $this->assertSame(1, $examXpath->query('//input[@data-bulk-select][@aria-label="Select '.$secondStudent->fullName().'"]')->length);

        $publishedExam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
        ]);

        $publishedResponse = $this->actingAs($admin)->get(route('exams.show', $publishedExam))->assertOk();
        $this->assertStringNotContainsString('data-bulk-action="mark-absent"', (string) $publishedResponse->getContent());
        $this->assertSame(0, $this->xpath((string) $publishedResponse->getContent())->query('//input[@data-bulk-select]')->length);

        $today = today()->toDateString();
        $attendanceResponse = $this->actingAs($admin)->get(route('attendance.mark', [
            'section_id' => $structure['section']->id,
            'date' => $today,
        ]))->assertOk();
        $attendanceHtml = (string) $attendanceResponse->getContent();
        $attendanceXpath = $this->xpath($attendanceHtml);

        $this->assertStringContainsString('data-bulk-form', $attendanceHtml);
        $this->assertStringContainsString('data-bulk-kind="attendance"', $attendanceHtml);
        $this->assertStringContainsString('data-bulk-action="set-attendance-status"', $attendanceHtml);
        $this->assertStringContainsString('data-bulk-action="clear-attendance-remarks"', $attendanceHtml);
        $this->assertSame(1, $attendanceXpath->query('//form[@data-bulk-kind="attendance"]//input[@data-bulk-select-all][@aria-label="Select all students"]')->length);
        $this->assertSame(2, $attendanceXpath->query('//form[@data-bulk-kind="attendance"]//input[@data-bulk-select]')->length);
        $this->assertSame(1, $attendanceXpath->query('//select[@data-bulk-status-select][@aria-label="Status for selected students"]')->length);

        $lockedSession = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => null,
            'date' => $today,
            'locked_by' => $admin->id,
            'locked_at' => now(),
        ]);

        $lockedResponse = $this->actingAs($admin)->get(route('attendance.mark', [
            'section_id' => $structure['section']->id,
            'date' => $today,
        ]))->assertOk();
        $lockedHtml = (string) $lockedResponse->getContent();

        $this->assertStringContainsString('This register was locked', $lockedHtml);
        $this->assertStringNotContainsString('data-bulk-action="set-attendance-status"', $lockedHtml);
        $this->assertStringNotContainsString('data-bulk-select-all', $lockedHtml);
        $this->assertNotNull($lockedSession->fresh()->locked_at);

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $firstStudent->id,
            'status' => 'unpaid',
        ]);
        $paidInvoice = Invoice::factory()->paid()->create([
            'school_id' => $school->id,
            'student_id' => $secondStudent->id,
        ]);

        $invoiceResponse = $this->actingAs($finance)->get(route('finance.invoices.index'))->assertOk();
        $invoiceHtml = (string) $invoiceResponse->getContent();
        $invoiceXpath = $this->xpath($invoiceHtml);

        $this->assertStringContainsString('data-bulk-form', $invoiceHtml);
        $this->assertStringContainsString('data-bulk-kind="invoices"', $invoiceHtml);
        $this->assertSame(1, $invoiceXpath->query('//form[@data-bulk-kind="invoices"][@action="'.route('finance.invoices.bulk').'"]')->length);
        $this->assertSame(1, $invoiceXpath->query('//form[@data-bulk-kind="invoices"]//input[@data-bulk-select-all][@aria-label="Select all invoices"]')->length);
        $this->assertSame(1, $invoiceXpath->query('//input[@name="invoice_ids[]"][@value="'.$invoice->id.'"][@aria-label="Select invoice '.$invoice->invoice_number.'"]')->length);
        $this->assertSame(0, $invoiceXpath->query('//input[@name="invoice_ids[]"][@value="'.$invoice->id.'"][@disabled]')->length);
        $this->assertSame(1, $invoiceXpath->query('//input[@name="invoice_ids[]"][@value="'.$paidInvoice->id.'"][@disabled]')->length);
        $this->assertSame(1, $invoiceXpath->query('//input[@id="bulkInvoiceDueDate"][@name="due_date"][@required]')->length);
        $this->assertSame(1, $invoiceXpath->query('//button[@type="submit"][@data-bulk-submit][@disabled]')->length);
    }

    public function test_bulk_action_script_and_styles_expose_expected_progressive_enhancement_hooks(): void
    {
        $js = File::get(public_path('assets/app.js'));
        $css = File::get(public_path('assets/app.css'));

        $this->assertStringContainsString('function bulkSelection(form)', $js);
        $this->assertStringContainsString('function updateBulkFormState(form)', $js);
        $this->assertStringContainsString('function handleBulkAction(button)', $js);
        $this->assertStringContainsString("control.matches('[data-bulk-select-all]')", $js);
        $this->assertStringContainsString("control.matches('[data-bulk-select]')", $js);
        $this->assertStringContainsString("kind === 'marks'", $js);
        $this->assertStringContainsString("kind === 'attendance'", $js);
        $this->assertStringContainsString('data-bulk-marks-field', $js);
        $this->assertStringContainsString('data-bulk-absent-field', $js);
        $this->assertStringContainsString('data-bulk-status-select', $js);
        $this->assertStringContainsString('data-bulk-submit', $js);
        $this->assertStringContainsString("document.querySelectorAll('[data-bulk-form]').forEach(updateBulkFormState)", $js);
        $this->assertStringContainsString('.iems-bulk-toolbar {', $css);
    }
}
