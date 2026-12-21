<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\LibraryTitle;
use App\Models\Payment;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Support\Code128Barcode;
use App\Support\QrCode;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LibraryCatalogueAndLendingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_library_catalogue_permissions_tenant_isolation_and_management(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'AAA111']);
        $otherSchool = School::factory()->create(['code' => 'BBB222']);
        $librarian = $this->userWithRole($school, 'librarian');
        $otherLibrarian = $this->userWithRole($otherSchool, 'librarian');
        $teacher = $this->userWithRole($school, 'teacher');
        $student = Student::factory()->forSchool($school)->create(['status' => 'active']);
        $studentUser = $this->studentUser($school, $student);

        $this->assertTrue(Role::query()->where('slug', 'librarian')->firstOrFail()->permissions->contains('slug', 'library.catalogue.manage'));
        $this->assertTrue(Role::query()->where('slug', 'librarian')->firstOrFail()->permissions->contains('slug', 'library.loans.manage'));
        $this->assertFalse(Role::query()->where('slug', 'teacher')->firstOrFail()->permissions->contains('slug', 'library.catalogue.manage'));
        $this->assertFalse(Role::query()->where('slug', 'teacher')->firstOrFail()->permissions->contains('slug', 'library.loans.manage'));

        $this->get(route('library.catalogue.index'))->assertRedirect(route('login'));

        $this->actingAs($studentUser)->get(route('library.catalogue.index'))->assertOk();
        $this->actingAs($studentUser)->get(route('library.catalogue.manage'))->assertForbidden();
        $this->actingAs($studentUser)->get(route('library.circulation.index'))->assertForbidden();
        $this->actingAs($studentUser)->post(route('library.titles.store'), ['title' => 'Blocked title'])->assertForbidden();
        $this->actingAs($studentUser)->post(route('library.circulation.issue'), [])->assertForbidden();

        $this->actingAs($teacher)->get(route('library.catalogue.index'))->assertOk();
        $this->actingAs($teacher)->get(route('library.catalogue.manage'))->assertForbidden();

        $this->actingAs($librarian)->get(route('library.catalogue.manage'))->assertOk();

        $this->actingAs($librarian)
            ->post(route('library.titles.store'), [
                'title' => 'Physics Grade 9',
                'author' => 'A. Author',
                'publisher' => 'Ethiopian Press',
                'isbn' => '9781234567890',
                'category' => 'Textbook',
                'description' => 'Mechanics and waves.',
                'loan_days' => 10,
                'max_renews' => 3,
                'fine_per_day' => 2.5,
            ])
            ->assertRedirect(route('library.catalogue.index'))
            ->assertSessionHas('success');

        $title = LibraryTitle::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('title', 'Physics Grade 9')
            ->firstOrFail();

        $this->assertSame(10, $title->loan_days);
        $this->assertSame(3, $title->max_renews);
        $this->assertEquals(2.5, (float) $title->fine_per_day);
        $this->assertTrue(AuditLog::query()->where('action', 'library.title_created')->where('model_id', $title->id)->exists());

        $this->actingAs($librarian)
            ->post(route('library.copies.store', $title), [
                'barcode' => 'lib-a-0001',
                'shelf_location' => 'A-1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $copy = LibraryCopy::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('barcode', 'LIB-A-0001')
            ->firstOrFail();

        $this->assertSame(LibraryCopy::STATUS_AVAILABLE, $copy->status);
        $this->assertSame('A-1', $copy->shelf_location);
        $this->assertTrue(AuditLog::query()->where('action', 'library.copy_added')->where('model_id', $copy->id)->exists());

        // Duplicate and malformed barcodes are rejected within the school.
        $this->actingAs($librarian)
            ->post(route('library.copies.store', $title), ['barcode' => 'lib-a-0001'])
            ->assertSessionHasErrors('barcode');

        $this->actingAs($librarian)
            ->post(route('library.copies.store', $title), ['barcode' => 'bad barcode!'])
            ->assertSessionHasErrors('barcode');

        $this->assertSame(1, LibraryCopy::withoutGlobalScopes()->where('school_id', $school->id)->count());

        // Blank barcodes are generated per school.
        $this->actingAs($librarian)
            ->post(route('library.copies.store', $title), [
                'barcode' => '',
                'shelf_location' => 'A-2',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $generated = LibraryCopy::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('barcode', '!=', 'LIB-A-0001')
            ->firstOrFail();

        $this->assertStringStartsWith('LIB-AAA111-', $generated->barcode);
        $this->assertSame(2, LibraryCopy::withoutGlobalScopes()->where('school_id', $school->id)->count());

        $this->actingAs($librarian)
            ->get(route('library.catalogue.index'))
            ->assertOk()
            ->assertSee('Physics Grade 9')
            ->assertSee('2 / 2 available');

        $this->actingAs($librarian)
            ->get(route('library.catalogue.manage'))
            ->assertOk()
            ->assertSee('Physics Grade 9')
            ->assertSee('LIB-A-0001')
            ->assertSee($generated->barcode);

        $this->actingAs($librarian)
            ->get(route('library.copies.label', $copy))
            ->assertOk()
            ->assertSee('Physics Grade 9')
            ->assertSee('LIB-A-0001')
            ->assertSee('aria-label="Barcode LIB-A-0001"', false)
            ->assertSee('aria-label="QR code IEMS:CP:'.$copy->id.'"', false);

        // Cross-school records are not listed and direct access returns 404.
        $this->actingAs($otherLibrarian)
            ->get(route('library.catalogue.index'))
            ->assertOk()
            ->assertDontSee('Physics Grade 9');

        $this->actingAs($otherLibrarian)->delete(route('library.titles.destroy', $title))->assertNotFound();
        $this->actingAs($otherLibrarian)->post(route('library.copies.store', $title), ['barcode' => 'HACK-1'])->assertNotFound();
        $this->actingAs($otherLibrarian)->get(route('library.copies.label', $copy))->assertNotFound();
        $this->actingAs($otherLibrarian)->delete(route('library.copies.destroy', $copy))->assertNotFound();
        $this->assertNull(LibraryCopy::withoutGlobalScopes()->where('barcode', 'HACK-1')->first());

        // Copies without loans can be deleted; titles with copies cannot.
        $this->actingAs($librarian)
            ->delete(route('library.copies.destroy', $generated))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull(LibraryCopy::withoutGlobalScopes()->find($generated->id));
        $this->assertTrue(AuditLog::query()->where('action', 'library.copy_deleted')->where('model_id', $generated->id)->exists());

        $this->actingAs($librarian)
            ->delete(route('library.titles.destroy', $title))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNotNull(LibraryTitle::withoutGlobalScopes()->find($title->id));

        $this->actingAs($librarian)
            ->delete(route('library.copies.destroy', $copy))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($librarian)
            ->delete(route('library.titles.destroy', $title))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull(LibraryTitle::withoutGlobalScopes()->find($title->id));
        $this->assertTrue(AuditLog::query()->where('action', 'library.title_deleted')->where('model_id', $title->id)->exists());
    }

    public function test_library_lending_lifecycle_and_fine_invoice_integration(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'LIBTST']);
        $structure = $this->academicSetup($school);
        $otherSchool = School::factory()->create(['code' => 'OTH123']);
        $librarian = $this->userWithRole($school, 'librarian');
        $otherLibrarian = $this->userWithRole($otherSchool, 'librarian');
        $finance = $this->userWithRole($school, 'finance_officer');

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $student2 = Student::factory()->forSchool($school)->create(['status' => 'active']);
        $inactiveStudent = Student::factory()->forSchool($school)->create(['status' => 'inactive']);
        $otherStudent = Student::factory()->forSchool($otherSchool)->create(['status' => 'active']);
        $studentUser = $this->studentUser($school, $student);

        $title = LibraryTitle::factory()->forSchool($school)->create([
            'title' => 'Physics Grade 9',
            'loan_days' => 14,
            'fine_per_day' => 2.5,
        ]);
        $copy1 = LibraryCopy::factory()->forTitle($title)->create(['barcode' => 'LIB-TEST-0001']);
        $copy2 = LibraryCopy::factory()->forTitle($title)->create(['barcode' => 'LIB-TEST-0002']);

        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student->id,
                'copy_code' => 'NO-SUCH-CODE',
            ])
            ->assertSessionHasErrors('copy_code');

        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $otherStudent->id,
                'copy_code' => $copy1->barcode,
            ])
            ->assertSessionHasErrors('student_id');

        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $inactiveStudent->id,
                'copy_code' => $copy1->barcode,
            ])
            ->assertSessionHasErrors('student_id');

        $this->assertSame(0, LibraryLoan::withoutGlobalScopes()->where('school_id', $school->id)->count());

        // Issue the copy using a lower-case barcode; barcodes are matched case-insensitively.
        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student->id,
                'copy_code' => strtolower($copy1->barcode),
                'notes' => 'First loan',
            ])
            ->assertRedirect(route('library.circulation.index'))
            ->assertSessionHas('success');

        $loan = LibraryLoan::withoutGlobalScopes()->where('school_id', $school->id)->firstOrFail();
        $this->assertSame($student->id, (int) $loan->student_id);
        $this->assertSame($librarian->id, (int) $loan->issued_by);
        $this->assertSame(LibraryLoan::STATUS_BORROWED, $loan->status);
        $this->assertSame(today()->addDays(14)->toDateString(), $loan->due_date->toDateString());
        $this->assertSame('First loan', $loan->notes);
        $this->assertSame(LibraryCopy::STATUS_ON_LOAN, LibraryCopy::withoutGlobalScopes()->findOrFail($copy1->id)->status);
        $this->assertTrue(AuditLog::query()->where('action', 'library.loan_issued')->where('model_id', $loan->id)->exists());

        // Student portal users can see their active loans in the catalogue.
        $this->actingAs($studentUser)
            ->get(route('library.catalogue.index'))
            ->assertOk()
            ->assertSee('My borrowed books')
            ->assertSee('Physics Grade 9')
            ->assertSee('LIB-TEST-0001');

        // An unavailable copy and a duplicate active title loan are both blocked.
        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student2->id,
                'copy_code' => $copy1->barcode,
            ])
            ->assertSessionHasErrors('copy_code');

        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student->id,
                'copy_code' => $copy2->barcode,
            ])
            ->assertSessionHasErrors('copy_code');

        $this->assertSame(1, LibraryLoan::withoutGlobalScopes()->where('school_id', $school->id)->count());
        $this->assertSame(LibraryCopy::STATUS_AVAILABLE, LibraryCopy::withoutGlobalScopes()->findOrFail($copy2->id)->status);

        // Make the loan three days overdue and confirm the circulation view flags it.
        $loan->update([
            'borrowed_at' => now()->subDays(17),
            'due_date' => today()->subDays(3)->toDateString(),
        ]);

        $this->actingAs($librarian)
            ->get(route('library.circulation.index'))
            ->assertOk()
            ->assertSee('Physics Grade 9')
            ->assertSee('LIB-TEST-0001')
            ->assertSee($student->fullName())
            ->assertSee('Overdue 3 day(s)')
            ->assertSee('7.50');

        $this->actingAs($otherLibrarian)
            ->post(route('library.loans.return', $loan))
            ->assertNotFound();

        $this->actingAs($librarian)
            ->from(route('library.circulation.index'))
            ->post(route('library.loans.return', $loan))
            ->assertRedirect(route('library.circulation.index'))
            ->assertSessionHas('success');

        $loan = LibraryLoan::withoutGlobalScopes()->findOrFail($loan->id);
        $this->assertSame(LibraryLoan::STATUS_RETURNED, $loan->status);
        $this->assertNotNull($loan->returned_at);
        $this->assertSame($librarian->id, (int) $loan->returned_by);
        $this->assertEquals(7.5, (float) $loan->fine_amount);
        $this->assertNotNull($loan->fine_invoice_id);
        $this->assertSame(LibraryCopy::STATUS_AVAILABLE, LibraryCopy::withoutGlobalScopes()->findOrFail($copy1->id)->status);

        $invoice = Invoice::withoutGlobalScopes()->findOrFail($loan->fine_invoice_id);
        $this->assertSame($school->id, (int) $invoice->school_id);
        $this->assertSame($student->id, (int) $invoice->student_id);
        $this->assertSame('library_fine', $invoice->category);
        $this->assertStringStartsWith('LIB-LIBTST-', $invoice->invoice_number);
        $this->assertEquals(7.5, (float) $invoice->amount);
        $this->assertEquals(0.0, (float) $invoice->amount_paid);
        $this->assertEquals(7.5, (float) $invoice->balance);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertStringContainsString('Physics Grade 9', $invoice->description);
        $this->assertStringContainsString('3 day(s) late', $invoice->description);
        $this->assertSame(0, $invoice->payments()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'library.loan_returned')->where('model_id', $loan->id)->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'library.fine_invoiced')->where('model_id', $invoice->id)->exists());

        // Returning the same loan again is rejected and never duplicates the invoice.
        $this->actingAs($librarian)
            ->post(route('library.loans.return', $loan))
            ->assertSessionHas('error');

        $this->assertSame(1, Invoice::withoutGlobalScopes()->where('school_id', $school->id)->where('category', 'library_fine')->count());

        // Reissue and return on time: no fine and no extra invoice.
        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student->id,
                'copy_code' => $copy1->barcode,
            ])
            ->assertRedirect(route('library.circulation.index'))
            ->assertSessionHas('success');

        $secondLoan = LibraryLoan::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('status', LibraryLoan::STATUS_BORROWED)
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($librarian)
            ->post(route('library.loans.return', $secondLoan))
            ->assertSessionHas('success');

        $secondLoan = LibraryLoan::withoutGlobalScopes()->findOrFail($secondLoan->id);
        $this->assertSame(LibraryLoan::STATUS_RETURNED, $secondLoan->status);
        $this->assertEquals(0.0, (float) $secondLoan->fine_amount);
        $this->assertNull($secondLoan->fine_invoice_id);
        $this->assertSame(1, Invoice::withoutGlobalScopes()->where('school_id', $school->id)->where('category', 'library_fine')->count());

        // Finance sees the fine invoice and can also create library fine invoices manually.
        $this->actingAs($finance)
            ->get(route('finance.invoices.index', ['category' => 'library_fine']))
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee($invoice->description)
            ->assertSee('Library fine');

        $this->actingAs($finance)
            ->get(route('finance.invoices.create'))
            ->assertOk()
            ->assertSee('value="library_fine"', false);

        $this->actingAs($finance)
            ->get(route('finance.invoices.show', $invoice))
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee('This is a library fine invoice');

        $this->actingAs($finance)
            ->post(route('finance.invoices.store'), [
                'student_id' => $student->id,
                'category' => 'library_fine',
                'description' => 'Replacement library card fine',
                'amount' => 12.5,
                'due_date' => today()->addDays(7)->toDateString(),
            ])
            ->assertRedirect();

        $manualInvoice = Invoice::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('description', 'Replacement library card fine')
            ->firstOrFail();

        $this->assertSame('library_fine', $manualInvoice->category);
        $this->assertEquals(12.5, (float) $manualInvoice->amount);
    }

    public function test_loan_renewals_respect_limits_overdue_guards_and_tenant_scope(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'RENEW1']);
        $otherSchool = School::factory()->create(['code' => 'RENEW2']);
        $librarian = $this->userWithRole($school, 'librarian');
        $otherLibrarian = $this->userWithRole($otherSchool, 'librarian');
        $student = Student::factory()->forSchool($school)->create(['status' => 'active']);
        $title = LibraryTitle::factory()->forSchool($school)->create([
            'title' => 'Renewable Algebra',
            'loan_days' => 7,
            'max_renews' => 2,
        ]);
        $copy = LibraryCopy::factory()->forTitle($title)->create(['barcode' => 'LIB-RENEW-0001']);

        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student->id,
                'copy_code' => $copy->barcode,
            ])
            ->assertRedirect(route('library.circulation.index'))
            ->assertSessionHas('success');

        $loan = LibraryLoan::withoutGlobalScopes()->where('school_id', $school->id)->firstOrFail();
        $this->assertSame(0, $loan->renewal_count);
        $this->assertSame(today()->addDays(7)->toDateString(), $loan->due_date->toDateString());

        $this->actingAs($librarian)
            ->get(route('library.circulation.index'))
            ->assertOk()
            ->assertSee('Renewals')
            ->assertSee('0 / 2')
            ->assertSee('Renew');

        $this->actingAs($otherLibrarian)
            ->post(route('library.loans.renew', $loan))
            ->assertNotFound();

        $this->actingAs($librarian)
            ->post(route('library.loans.renew', $loan))
            ->assertRedirect()
            ->assertSessionHas('success');

        $loan = LibraryLoan::withoutGlobalScopes()->findOrFail($loan->id);
        $this->assertSame(1, $loan->renewal_count);
        $this->assertSame(today()->addDays(14)->toDateString(), $loan->due_date->toDateString());
        $this->assertNotNull($loan->last_renewed_at);
        $this->assertTrue(AuditLog::query()->where('action', 'library.loan_renewed')->where('model_id', $loan->id)->exists());

        $this->actingAs($librarian)
            ->post(route('library.loans.renew', $loan))
            ->assertSessionHas('success');

        $loan = LibraryLoan::withoutGlobalScopes()->findOrFail($loan->id);
        $this->assertSame(2, $loan->renewal_count);
        $this->assertSame(today()->addDays(21)->toDateString(), $loan->due_date->toDateString());

        // The configured renewal limit blocks a third renewal.
        $this->actingAs($librarian)
            ->post(route('library.loans.renew', $loan))
            ->assertSessionHasErrors('loan');

        $loan = LibraryLoan::withoutGlobalScopes()->findOrFail($loan->id);
        $this->assertSame(2, $loan->renewal_count);
        $this->assertSame(today()->addDays(21)->toDateString(), $loan->due_date->toDateString());
        $this->assertSame(2, AuditLog::query()->where('action', 'library.loan_renewed')->where('model_id', $loan->id)->count());

        // Returned loans cannot be renewed.
        $this->actingAs($librarian)
            ->post(route('library.loans.return', $loan))
            ->assertSessionHas('success');

        $this->actingAs($librarian)
            ->post(route('library.loans.renew', $loan))
            ->assertSessionHasErrors('loan');

        // Overdue loans must be returned before renewal.
        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student->id,
                'copy_code' => $copy->barcode,
            ])
            ->assertSessionHas('success');

        $activeLoan = LibraryLoan::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('status', LibraryLoan::STATUS_BORROWED)
            ->firstOrFail();
        $activeLoan->update([
            'borrowed_at' => now()->subDays(8),
            'due_date' => today()->subDay()->toDateString(),
        ]);

        $this->actingAs($librarian)
            ->post(route('library.loans.renew', $activeLoan))
            ->assertSessionHasErrors('loan');

        $activeLoan = LibraryLoan::withoutGlobalScopes()->findOrFail($activeLoan->id);
        $this->assertSame(0, $activeLoan->renewal_count);
        $this->assertSame(today()->subDay()->toDateString(), $activeLoan->due_date->toDateString());
    }

    public function test_copy_status_transitions_and_lost_loan_workflow(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'LOSTLIB']);
        $structure = $this->academicSetup($school);
        $otherSchool = School::factory()->create(['code' => 'LOSTOTH']);
        $librarian = $this->userWithRole($school, 'librarian');
        $otherLibrarian = $this->userWithRole($otherSchool, 'librarian');
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $title = LibraryTitle::factory()->forSchool($school)->create([
            'title' => 'Lost Copy Physics',
            'loan_days' => 14,
            'fine_per_day' => 3,
        ]);
        $copy = LibraryCopy::factory()->forTitle($title)->create(['barcode' => 'LIB-LOST-0001']);
        $title2 = LibraryTitle::factory()->forSchool($school)->create(['title' => 'On Loan Damage Test']);
        $copy2 = LibraryCopy::factory()->forTitle($title2)->create(['barcode' => 'LIB-LOST-0002']);

        $this->actingAs($librarian)
            ->post(route('library.copies.status', $copy), ['status' => LibraryCopy::STATUS_ON_LOAN])
            ->assertSessionHasErrors('status');
        $this->assertSame(LibraryCopy::STATUS_AVAILABLE, LibraryCopy::withoutGlobalScopes()->findOrFail($copy->id)->status);

        $this->actingAs($librarian)
            ->post(route('library.copies.status', $copy), ['status' => LibraryCopy::STATUS_DAMAGED])
            ->assertSessionHas('success');
        $this->assertSame(LibraryCopy::STATUS_DAMAGED, LibraryCopy::withoutGlobalScopes()->findOrFail($copy->id)->status);
        $this->assertTrue(AuditLog::query()->where('action', 'library.copy_status_changed')->where('model_id', $copy->id)->exists());

        $this->actingAs($otherLibrarian)
            ->post(route('library.copies.status', $copy), ['status' => LibraryCopy::STATUS_AVAILABLE])
            ->assertNotFound();

        $this->actingAs($librarian)
            ->post(route('library.copies.status', $copy), ['status' => LibraryCopy::STATUS_DAMAGED])
            ->assertSessionHasErrors('status');

        $this->actingAs($librarian)
            ->post(route('library.copies.status', $copy), ['status' => LibraryCopy::STATUS_AVAILABLE])
            ->assertSessionHas('success');

        // Issue a copy, try to mark it damaged while on loan, then report it lost two days overdue.
        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student->id,
                'copy_code' => $copy->barcode,
            ])
            ->assertSessionHas('success');

        $loan = LibraryLoan::withoutGlobalScopes()->where('library_copy_id', $copy->id)->firstOrFail();

        $this->actingAs($librarian)
            ->post(route('library.copies.status', $copy), ['status' => LibraryCopy::STATUS_DAMAGED])
            ->assertSessionHasErrors('status');
        $this->assertSame(LibraryCopy::STATUS_ON_LOAN, LibraryCopy::withoutGlobalScopes()->findOrFail($copy->id)->status);

        $loan->update(['due_date' => today()->subDays(2)->toDateString()]);

        $this->actingAs($librarian)
            ->from(route('library.catalogue.manage'))
            ->post(route('library.copies.status', $copy), ['status' => LibraryCopy::STATUS_LOST, 'note' => 'Not returned by student'])
            ->assertRedirect(route('library.catalogue.manage'))
            ->assertSessionHas('success');

        $copy = LibraryCopy::withoutGlobalScopes()->findOrFail($copy->id);
        $loan = LibraryLoan::withoutGlobalScopes()->findOrFail($loan->id);
        $this->assertSame(LibraryCopy::STATUS_LOST, $copy->status);
        $this->assertSame(LibraryLoan::STATUS_LOST, $loan->status);
        $this->assertNotNull($loan->lost_at);
        $this->assertSame($librarian->id, (int) $loan->lost_by);
        $this->assertEquals(6.0, (float) $loan->fine_amount);
        $this->assertNotNull($loan->fine_invoice_id);

        $invoice = Invoice::withoutGlobalScopes()->findOrFail($loan->fine_invoice_id);
        $this->assertSame('library_fine', $invoice->category);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertEquals(6.0, (float) $invoice->amount);
        $this->assertEquals(0.0, (float) $invoice->amount_paid);
        $this->assertStringContainsString('2 day(s) late', $invoice->description);
        $this->assertStringContainsString('copy marked lost', $invoice->description);
        $this->assertSame(0, $invoice->payments()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'library.loan_marked_lost')->where('model_id', $loan->id)->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'library.fine_invoiced')->where('model_id', $invoice->id)->exists());

        $this->actingAs($librarian)
            ->get(route('library.circulation.index'))
            ->assertOk()
            ->assertSee('Lost')
            ->assertSee('Lost Copy Physics');

        // A lost copy can be restored to the shelf, then lost on time without another fine.
        $this->actingAs($librarian)
            ->post(route('library.copies.status', $copy), ['status' => LibraryCopy::STATUS_AVAILABLE])
            ->assertSessionHas('success');
        $this->assertSame(LibraryCopy::STATUS_AVAILABLE, LibraryCopy::withoutGlobalScopes()->findOrFail($copy->id)->status);

        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student->id,
                'copy_code' => $copy->barcode,
            ])
            ->assertSessionHas('success');
        $secondLoan = LibraryLoan::withoutGlobalScopes()
            ->where('library_copy_id', $copy->id)
            ->where('status', LibraryLoan::STATUS_BORROWED)
            ->firstOrFail();

        $this->actingAs($librarian)
            ->post(route('library.copies.status', $copy), ['status' => LibraryCopy::STATUS_LOST])
            ->assertSessionHas('success');

        $secondLoan = LibraryLoan::withoutGlobalScopes()->findOrFail($secondLoan->id);
        $this->assertSame(LibraryLoan::STATUS_LOST, $secondLoan->status);
        $this->assertEquals(0.0, (float) $secondLoan->fine_amount);
        $this->assertNull($secondLoan->fine_invoice_id);
        $this->assertSame(1, Invoice::withoutGlobalScopes()->where('school_id', $school->id)->where('category', 'library_fine')->count());

        // Active-loan copies reject non-lost status changes from the manage screen too.
        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student->id,
                'copy_code' => $copy2->barcode,
            ])
            ->assertSessionHas('success');

        $this->actingAs($librarian)
            ->post(route('library.copies.status', $copy2), ['status' => LibraryCopy::STATUS_DAMAGED])
            ->assertSessionHasErrors('status');
        $this->assertSame(LibraryCopy::STATUS_ON_LOAN, LibraryCopy::withoutGlobalScopes()->findOrFail($copy2->id)->status);
    }

    public function test_label_sheet_pdf_export_and_tenant_scope(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'LABPDF']);
        $otherSchool = School::factory()->create(['code' => 'LABOTH']);
        $librarian = $this->userWithRole($school, 'librarian');
        $otherLibrarian = $this->userWithRole($otherSchool, 'librarian');
        $student = Student::factory()->forSchool($school)->create(['status' => 'active']);
        $studentUser = $this->studentUser($school, $student);
        $title = LibraryTitle::factory()->forSchool($school)->create(['title' => 'Label Sheet Chemistry']);
        LibraryCopy::factory()->forTitle($title)->create(['barcode' => 'LIB-PDF-0001']);
        LibraryCopy::factory()->forTitle($title)->create(['barcode' => 'LIB-PDF-0002']);

        $this->actingAs($studentUser)
            ->get(route('library.labels.pdf'))
            ->assertForbidden();

        $all = $this->actingAs($librarian)->get(route('library.labels.pdf'));
        $all->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $all->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $all->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', $all->getContent());

        $filtered = $this->actingAs($librarian)->get(route('library.labels.pdf', ['title_id' => $title->id]));
        $filtered->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $filtered->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $filtered->getContent());

        $this->actingAs($librarian)
            ->get(route('library.catalogue.manage'))
            ->assertOk()
            ->assertSee('All labels (PDF)')
            ->assertSee('Title labels (PDF)');

        // Cross-school title filters and empty label sheets are unreachable.
        $this->actingAs($otherLibrarian)
            ->get(route('library.labels.pdf', ['title_id' => $title->id]))
            ->assertNotFound();
        $this->actingAs($otherLibrarian)
            ->get(route('library.labels.pdf'))
            ->assertNotFound();
    }

    public function test_barcode_and_qr_labels_render_without_external_dependencies(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $librarian = $this->userWithRole($school, 'librarian');
        $title = LibraryTitle::factory()->forSchool($school)->create(['title' => 'Organic Chemistry']);
        $copy = LibraryCopy::factory()->forTitle($title)->create(['barcode' => 'LIB-QR-0001']);

        $bits = Code128Barcode::encode('LIB-QR-0001');
        $this->assertSame(11 * (strlen('LIB-QR-0001') + 2) + 13, strlen($bits));
        $this->assertStringStartsWith('11010010000', $bits);
        $this->assertStringEndsWith('1100011101011', $bits);

        $barcodeSvg = Code128Barcode::svg('LIB-QR-0001');
        $this->assertStringContainsString('<svg', $barcodeSvg);
        $this->assertStringContainsString('aria-label="Barcode LIB-QR-0001"', $barcodeSvg);
        $this->assertStringContainsString('<rect', $barcodeSvg);

        $payload = 'IEMS:CP:'.$copy->id;
        $matrix = QrCode::matrix($payload);
        $this->assertCount(21, $matrix);
        $this->assertCount(21, $matrix[0]);
        $this->assertTrue($matrix[0][0]);
        $this->assertTrue($matrix[0][6]);
        $this->assertTrue($matrix[6][0]);
        $this->assertTrue($matrix[3][3]);
        $this->assertFalse($matrix[1][1]);
        $this->assertTrue($matrix[6][8]);
        $this->assertFalse($matrix[6][9]);
        $this->assertTrue($matrix[6][10]);
        $this->assertTrue($matrix[14][0]);
        $this->assertTrue($matrix[20][6]);
        $this->assertTrue($matrix[17][3]);

        $qrSvg = QrCode::svg($payload);
        $this->assertStringContainsString('<svg', $qrSvg);
        $this->assertStringContainsString('aria-label="QR code '.$payload.'"', $qrSvg);

        $this->actingAs($librarian)
            ->get(route('library.copies.label', $copy))
            ->assertOk()
            ->assertSee($title->title)
            ->assertSee('aria-label="Barcode LIB-QR-0001"', false)
            ->assertSee('aria-label="QR code '.$payload.'"', false);
    }

    public function test_library_api_catalogue_and_loans_enforce_permissions_filters_and_tenant_scope(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $librarian = $this->userWithRole($school, 'librarian');
        $otherLibrarian = $this->userWithRole($otherSchool, 'librarian');
        $teacher = $this->userWithRole($school, 'teacher');
        $student = Student::factory()->forSchool($school)->create([
            'status' => 'active',
            'first_name' => 'Hana',
            'last_name' => 'Alemu',
        ]);
        $studentUser = $this->studentUser($school, $student);

        $physics = LibraryTitle::factory()->forSchool($school)->create([
            'title' => 'Physics Grade 9',
            'author' => 'A. Author',
            'publisher' => 'Ethiopian Press',
            'isbn' => '9781234567890',
            'category' => 'Textbook',
            'loan_days' => 10,
            'max_renews' => 2,
            'fine_per_day' => 2.5,
        ]);
        $availableCopy = LibraryCopy::factory()->forTitle($physics)->create([
            'barcode' => 'LIB-API-0001',
            'status' => LibraryCopy::STATUS_AVAILABLE,
            'shelf_location' => 'A-1',
        ]);
        $lostCopy = LibraryCopy::factory()->forTitle($physics)->create([
            'barcode' => 'LIB-API-0002',
            'status' => LibraryCopy::STATUS_LOST,
        ]);
        $chemistry = LibraryTitle::factory()->forSchool($school)->create([
            'title' => 'Chemistry Reference',
            'category' => 'Reference',
        ]);
        $onLoanCopy = LibraryCopy::factory()->forTitle($chemistry)->create([
            'barcode' => 'LIB-API-0003',
            'status' => LibraryCopy::STATUS_ON_LOAN,
        ]);

        $otherTitle = LibraryTitle::factory()->forSchool($otherSchool)->create([
            'title' => 'Other School Book',
        ]);
        $otherCopy = LibraryCopy::factory()->forTitle($otherTitle)->create([
            'barcode' => 'LIB-OTHER-0001',
            'status' => LibraryCopy::STATUS_ON_LOAN,
        ]);

        $activeLoan = LibraryLoan::factory()->create([
            'school_id' => $school->id,
            'library_copy_id' => $onLoanCopy->id,
            'student_id' => $student->id,
            'issued_by' => $librarian->id,
            'borrowed_at' => now()->subDays(17),
            'due_date' => today()->subDays(3)->toDateString(),
            'status' => LibraryLoan::STATUS_BORROWED,
        ]);
        $returnedCopy = LibraryCopy::factory()->forTitle($chemistry)->create([
            'barcode' => 'LIB-API-0004',
            'status' => LibraryCopy::STATUS_WITHDRAWN,
        ]);
        $returnedLoan = LibraryLoan::factory()->create([
            'school_id' => $school->id,
            'library_copy_id' => $returnedCopy->id,
            'student_id' => $student->id,
            'issued_by' => $librarian->id,
            'returned_by' => $librarian->id,
            'borrowed_at' => now()->subDays(20),
            'due_date' => today()->subDays(6)->toDateString(),
            'returned_at' => now()->subDays(5),
            'status' => LibraryLoan::STATUS_RETURNED,
        ]);
        $otherStudent = Student::factory()->forSchool($otherSchool)->create(['status' => 'active']);
        $otherLoan = LibraryLoan::factory()->create([
            'school_id' => $otherSchool->id,
            'library_copy_id' => $otherCopy->id,
            'student_id' => $otherStudent->id,
            'issued_by' => $otherLibrarian->id,
            'borrowed_at' => now()->subDays(2),
            'due_date' => today()->addDays(12)->toDateString(),
            'status' => LibraryLoan::STATUS_BORROWED,
        ]);

        $this->getJson('/api/v1/library/titles')->assertUnauthorized();

        // Students with lms.view can browse the catalogue and copy availability only.
        Sanctum::actingAs($studentUser, ['api']);

        $catalogue = $this->getJson('/api/v1/library/titles')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonFragment(['id' => $physics->id, 'title' => 'Physics Grade 9'])
            ->assertJsonFragment(['id' => $chemistry->id, 'title' => 'Chemistry Reference'])
            ->assertJsonMissing(['title' => 'Other School Book']);

        $physicsData = collect($catalogue->json('data'))->firstWhere('id', $physics->id);
        $this->assertSame(2, $physicsData['copies_count']);
        $this->assertSame(1, $physicsData['available_copies_count']);

        $this->getJson('/api/v1/library/titles?q=Physics')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Physics Grade 9');

        $this->getJson('/api/v1/library/titles?category=Reference')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Chemistry Reference');

        $this->getJson('/api/v1/library/titles?available_only=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Physics Grade 9');

        $this->getJson('/api/v1/library/titles/'.$physics->id)
            ->assertOk()
            ->assertJsonPath('data.title', 'Physics Grade 9')
            ->assertJsonPath('data.copies_count', 2)
            ->assertJsonPath('data.available_copies_count', 1)
            ->assertJsonPath('data.loan_days', 10)
            ->assertJsonPath('data.max_renews', 2)
            ->assertJsonPath('data.fine_per_day', 2.5)
            ->assertJsonFragment(['barcode' => 'LIB-API-0001', 'status' => 'available', 'shelf_location' => 'A-1'])
            ->assertJsonFragment(['barcode' => 'LIB-API-0002', 'status' => 'lost', 'status_label' => 'Lost']);

        $this->getJson('/api/v1/library/titles/'.$otherTitle->id)->assertNotFound();
        $this->getJson('/api/v1/library/loans')->assertForbidden();
        $this->getJson('/api/v1/library/loans/'.$activeLoan->id)->assertForbidden();

        // Teachers can browse titles but cannot manage or read circulation.
        Sanctum::actingAs($teacher, ['api']);

        $this->getJson('/api/v1/library/titles')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/library/titles/'.$physics->id)->assertOk();
        $this->getJson('/api/v1/library/loans')->assertForbidden();
        $this->getJson('/api/v1/library/loans/'.$activeLoan->id)->assertForbidden();
        $this->postJson('/api/v1/library/titles', ['title' => 'Blocked'])->assertStatus(405);

        // Librarians can list and inspect circulation with scoped filters.
        Sanctum::actingAs($librarian, ['api']);

        $loansResponse = $this->getJson('/api/v1/library/loans')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonFragment(['id' => $activeLoan->id, 'status' => 'borrowed'])
            ->assertJsonFragment(['id' => $returnedLoan->id, 'status' => 'returned']);

        $this->assertNotContains($otherLoan->id, collect($loansResponse->json('data'))->pluck('id')->all());

        $this->getJson('/api/v1/library/loans?status=borrowed')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $activeLoan->id);

        $this->getJson('/api/v1/library/loans?overdue=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $activeLoan->id);

        $this->getJson('/api/v1/library/loans?student_id='.$student->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/library/loans?student_id='.$otherStudent->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $chemistryLoans = $this->getJson('/api/v1/library/loans?q=Chemistry')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->assertNotContains($otherLoan->id, collect($chemistryLoans->json('data'))->pluck('id')->all());

        $this->getJson('/api/v1/library/loans?q=LIB-API-0003')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $activeLoan->id);

        $this->getJson('/api/v1/library/loans?q=Hana')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/library/loans?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/library/loans/'.$activeLoan->id)
            ->assertOk()
            ->assertJsonPath('data.id', $activeLoan->id)
            ->assertJsonPath('data.copy.barcode', 'LIB-API-0003')
            ->assertJsonPath('data.copy.title.title', 'Chemistry Reference')
            ->assertJsonPath('data.student.id', $student->id)
            ->assertJsonPath('data.student.full_name', $student->fullName())
            ->assertJsonPath('data.issuer.id', $librarian->id)
            ->assertJsonPath('data.is_overdue', true)
            ->assertJsonPath('data.days_overdue', 3)
            ->assertJsonPath('data.estimated_fine', 15)
            ->assertJsonPath('data.can_renew', false);

        $this->getJson('/api/v1/library/loans/'.$returnedLoan->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'returned')
            ->assertJsonPath('data.returner.id', $librarian->id)
            ->assertJsonPath('data.is_overdue', false)
            ->assertJsonPath('data.days_overdue', 0)
            ->assertJsonPath('data.estimated_fine', 0);

        $this->getJson('/api/v1/library/loans/'.$otherLoan->id)->assertNotFound();
        $this->getJson('/api/v1/library/titles/'.$otherTitle->id)->assertNotFound();

        Sanctum::actingAs($otherLibrarian, ['api']);
        $this->getJson('/api/v1/library/titles')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/library/loans')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/library/loans/'.$activeLoan->id)->assertNotFound();
        $this->getJson('/api/v1/library/titles/'.$physics->id)->assertNotFound();

        // Platform administrators must supply a school context for tenant routes.
        Sanctum::actingAs($this->platformAdmin(), ['api']);
        $this->getJson('/api/v1/library/titles')->assertForbidden();
        $this->withHeaders(['X-School-Id' => (string) $school->id])
            ->getJson('/api/v1/library/titles')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonMissing(['title' => 'Other School Book']);
    }

    public function test_library_portal_loan_endpoints_enforce_ownership_and_report_overdue_summary(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $librarian = $this->userWithRole($school, 'librarian');
        $student = Student::factory()->forSchool($school)->create(['status' => 'active']);
        $otherStudent = Student::factory()->forSchool($school)->create(['status' => 'active']);
        $otherSchoolStudent = Student::factory()->forSchool($otherSchool)->create(['status' => 'active']);
        $studentUser = $this->studentUser($school, $student);
        $parentUser = $this->userWithRole($school, 'parent');
        $guardian = Guardian::factory()->verified()->create(['user_id' => $parentUser->id]);
        $guardian->students()->attach($student->id, [
            'relationship' => 'parent',
            'is_primary' => true,
            'is_emergency' => false,
        ]);

        $title = LibraryTitle::factory()->forSchool($school)->create([
            'title' => 'Portal Loan Physics',
            'loan_days' => 14,
            'max_renews' => 2,
            'fine_per_day' => 4,
        ]);
        $overdueCopy = LibraryCopy::factory()->forTitle($title)->create([
            'barcode' => 'LIB-POR-0001',
            'status' => LibraryCopy::STATUS_ON_LOAN,
        ]);
        $onTimeCopy = LibraryCopy::factory()->forTitle($title)->create([
            'barcode' => 'LIB-POR-0002',
            'status' => LibraryCopy::STATUS_ON_LOAN,
        ]);
        $returnedCopy = LibraryCopy::factory()->forTitle($title)->create([
            'barcode' => 'LIB-POR-0003',
            'status' => LibraryCopy::STATUS_AVAILABLE,
        ]);
        $otherCopy = LibraryCopy::factory()->forTitle($title)->create([
            'barcode' => 'LIB-POR-0004',
            'status' => LibraryCopy::STATUS_ON_LOAN,
        ]);
        $otherSchoolTitle = LibraryTitle::factory()->forSchool($otherSchool)->create(['title' => 'Other School Loan']);
        $otherSchoolCopy = LibraryCopy::factory()->forTitle($otherSchoolTitle)->create([
            'barcode' => 'LIB-POR-0005',
            'status' => LibraryCopy::STATUS_ON_LOAN,
        ]);

        $overdueLoan = LibraryLoan::factory()->create([
            'school_id' => $school->id,
            'library_copy_id' => $overdueCopy->id,
            'student_id' => $student->id,
            'issued_by' => $librarian->id,
            'borrowed_at' => now()->subDays(17),
            'due_date' => today()->subDays(3)->toDateString(),
            'status' => LibraryLoan::STATUS_BORROWED,
            'renewal_count' => 0,
        ]);
        $onTimeLoan = LibraryLoan::factory()->create([
            'school_id' => $school->id,
            'library_copy_id' => $onTimeCopy->id,
            'student_id' => $student->id,
            'issued_by' => $librarian->id,
            'borrowed_at' => now()->subDays(7),
            'due_date' => today()->addDays(7)->toDateString(),
            'status' => LibraryLoan::STATUS_BORROWED,
            'renewal_count' => 1,
            'last_renewed_at' => now()->subDay(),
        ]);
        $fineInvoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'category' => 'library_fine',
            'invoice_number' => 'LIB-PORTAL-0001',
            'description' => 'Library fine: Portal Loan Physics (3 day(s) late)',
            'amount' => 12,
            'amount_paid' => 0,
            'balance' => 12,
            'status' => 'unpaid',
        ]);
        $returnedLoan = LibraryLoan::factory()->create([
            'school_id' => $school->id,
            'library_copy_id' => $returnedCopy->id,
            'student_id' => $student->id,
            'issued_by' => $librarian->id,
            'returned_by' => $librarian->id,
            'borrowed_at' => now()->subDays(20),
            'due_date' => today()->subDays(6)->toDateString(),
            'returned_at' => now()->subDays(3),
            'status' => LibraryLoan::STATUS_RETURNED,
            'fine_amount' => 12,
            'fine_invoice_id' => $fineInvoice->id,
        ]);
        $otherLoan = LibraryLoan::factory()->create([
            'school_id' => $school->id,
            'library_copy_id' => $otherCopy->id,
            'student_id' => $otherStudent->id,
            'issued_by' => $librarian->id,
            'borrowed_at' => now()->subDays(1),
            'due_date' => today()->addDays(13)->toDateString(),
            'status' => LibraryLoan::STATUS_BORROWED,
        ]);
        $otherSchoolLoan = LibraryLoan::factory()->create([
            'school_id' => $otherSchool->id,
            'library_copy_id' => $otherSchoolCopy->id,
            'student_id' => $otherSchoolStudent->id,
            'borrowed_at' => now()->subDay(),
            'due_date' => today()->addDays(13)->toDateString(),
            'status' => LibraryLoan::STATUS_BORROWED,
        ]);

        Sanctum::actingAs($studentUser, ['api']);

        $response = $this->getJson('/api/v1/portal/student/library-loans')
            ->assertOk()
            ->assertJsonPath('student.id', $student->id)
            ->assertJsonPath('summary.active', 2)
            ->assertJsonPath('summary.overdue', 1)
            ->assertJsonPath('summary.estimated_fine_total', 12)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonFragment(['id' => $overdueLoan->id])
            ->assertJsonFragment(['id' => $onTimeLoan->id])
            ->assertJsonFragment(['id' => $returnedLoan->id])
            ->assertJsonMissing(['barcode' => 'LIB-POR-0004'])
            ->assertJsonMissing(['barcode' => 'LIB-POR-0005']);

        $studentLoanIds = collect($response->json('data'))->pluck('id')->all();
        $this->assertNotContains($otherLoan->id, $studentLoanIds);
        $this->assertNotContains($otherSchoolLoan->id, $studentLoanIds);

        $overdueData = collect($response->json('data'))->firstWhere('id', $overdueLoan->id);
        $this->assertTrue($overdueData['is_overdue']);
        $this->assertSame(3, $overdueData['days_overdue']);
        $this->assertEquals(12.0, $overdueData['estimated_fine']);
        $this->assertFalse($overdueData['can_renew']);
        $this->assertSame(2, $overdueData['max_renews']);
        $this->assertSame('LIB-POR-0001', $overdueData['copy']['barcode']);
        $this->assertSame('Portal Loan Physics', $overdueData['copy']['title']['title']);

        $onTimeData = collect($response->json('data'))->firstWhere('id', $onTimeLoan->id);
        $this->assertFalse($onTimeData['is_overdue']);
        $this->assertSame(0, $onTimeData['days_overdue']);
        $this->assertEquals(0.0, $onTimeData['estimated_fine']);
        $this->assertTrue($onTimeData['can_renew']);
        $this->assertSame(1, $onTimeData['renewal_count']);
        $this->assertNotNull($onTimeData['last_renewed_at']);

        $returnedData = collect($response->json('data'))->firstWhere('id', $returnedLoan->id);
        $this->assertSame('returned', $returnedData['status']);
        $this->assertEquals(12.0, $returnedData['fine_amount']);
        $this->assertSame($fineInvoice->id, $returnedData['fine_invoice_id']);
        $this->assertFalse($returnedData['is_overdue']);
        $this->assertFalse($returnedData['can_renew']);

        $this->getJson('/api/v1/portal/student/library-loans?status=borrowed')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/portal/student/library-loans?status=returned')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $returnedLoan->id);

        $this->getJson('/api/v1/portal/student/library-loans?status=lost')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/portal/student/library-loans?status=bogus')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->getJson('/api/v1/portal/student/library-loans?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/portal/parent/children/'.$student->id.'/library-loans')
            ->assertForbidden();
        $this->getJson('/api/v1/library/titles')->assertOk();

        Sanctum::actingAs($parentUser, ['api']);

        $parentResponse = $this->getJson('/api/v1/portal/parent/children/'.$student->id.'/library-loans')
            ->assertOk()
            ->assertJsonPath('student.id', $student->id)
            ->assertJsonPath('summary.active', 2)
            ->assertJsonPath('summary.overdue', 1)
            ->assertJsonPath('summary.estimated_fine_total', 12)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonFragment(['id' => $overdueLoan->id]);

        $this->assertNotContains($otherLoan->id, collect($parentResponse->json('data'))->pluck('id')->all());

        $parentOverdue = collect($parentResponse->json('data'))->firstWhere('id', $overdueLoan->id);
        $this->assertSame(3, $parentOverdue['days_overdue']);

        $this->getJson('/api/v1/portal/parent/children/'.$otherStudent->id.'/library-loans')
            ->assertForbidden();
        $this->getJson('/api/v1/portal/parent/children/'.$otherSchoolStudent->id.'/library-loans')
            ->assertNotFound();
        $this->getJson('/api/v1/portal/student/library-loans')->assertForbidden();
        $this->getJson('/api/v1/library/titles')->assertForbidden();

        // Staff loan detail exposes the linked fine invoice without altering payment status.
        Sanctum::actingAs($librarian, ['api']);

        $this->getJson('/api/v1/library/loans/'.$returnedLoan->id)
            ->assertOk()
            ->assertJsonPath('data.fine_amount', 12)
            ->assertJsonPath('data.fine_invoice.id', $fineInvoice->id)
            ->assertJsonPath('data.fine_invoice.invoice_number', 'LIB-PORTAL-0001')
            ->assertJsonPath('data.fine_invoice.category', 'library_fine')
            ->assertJsonPath('data.fine_invoice.status', 'unpaid')
            ->assertJsonPath('data.fine_invoice.balance', 12)
            ->assertJsonPath('data.is_overdue', false)
            ->assertJsonPath('data.can_renew', false);

        $this->getJson('/api/v1/library/loans/'.$onTimeLoan->id)
            ->assertOk()
            ->assertJsonPath('data.can_renew', true)
            ->assertJsonPath('data.max_renews', 2)
            ->assertJsonPath('data.fine_invoice', null);

        $this->assertSame('unpaid', $fineInvoice->fresh()->status);
        $this->assertSame(0, $fineInvoice->payments()->count());
    }

    public function test_library_title_management_saves_replacement_fee_and_daily_accrual(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'LIBFEES']);
        $librarian = $this->userWithRole($school, 'librarian');

        $this->actingAs($librarian)
            ->post(route('library.titles.store'), [
                'title' => 'Fee Config Chemistry',
                'replacement_fee' => 42.5,
                'accrue_fines_daily' => '1',
            ])
            ->assertRedirect(route('library.catalogue.index'))
            ->assertSessionHas('success');

        $title = LibraryTitle::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('title', 'Fee Config Chemistry')
            ->firstOrFail();

        $this->assertEquals(42.5, (float) $title->replacement_fee);
        $this->assertTrue($title->accrue_fines_daily);

        $this->actingAs($librarian)
            ->get(route('library.catalogue.manage'))
            ->assertOk()
            ->assertSee('Replacement fee (ETB)')
            ->assertSee('Accrue fines daily')
            ->assertSee('42.50')
            ->assertSee('Daily accrual: Enabled');

        $this->actingAs($librarian)
            ->post(route('library.titles.store'), [
                'title' => 'Invalid Fee Title',
                'replacement_fee' => -1,
                'accrue_fines_daily' => 'maybe',
            ])
            ->assertSessionHasErrors(['replacement_fee', 'accrue_fines_daily']);

        $this->assertNull(
            LibraryTitle::withoutGlobalScopes()->where('title', 'Invalid Fee Title')->first()
        );

        Sanctum::actingAs($librarian, ['api']);

        $this->getJson('/api/v1/library/titles/'.$title->id)
            ->assertOk()
            ->assertJsonPath('data.replacement_fee', 42.5)
            ->assertJsonPath('data.accrue_fines_daily', true);
    }

    public function test_daily_overdue_accrual_is_idempotent_preserves_payments_and_lost_loan_adds_replacement_fee(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'LIBACCR']);
        $structure = $this->academicSetup($school);
        $otherSchool = School::factory()->create(['code' => 'LIBACOTH']);
        $librarian = $this->userWithRole($school, 'librarian');
        $finance = $this->userWithRole($school, 'finance_officer');
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $title = LibraryTitle::factory()->forSchool($school)->create([
            'title' => 'Daily Accrual Biology',
            'loan_days' => 14,
            'fine_per_day' => 2,
            'replacement_fee' => 20,
            'accrue_fines_daily' => true,
        ]);
        $copy = LibraryCopy::factory()->forTitle($title)->create(['barcode' => 'LIB-ACCR-0001']);
        $disabledTitle = LibraryTitle::factory()->forSchool($school)->create([
            'title' => 'Manual Fine Art',
            'loan_days' => 14,
            'fine_per_day' => 3,
            'replacement_fee' => 0,
            'accrue_fines_daily' => false,
        ]);
        $disabledCopy = LibraryCopy::factory()->forTitle($disabledTitle)->create(['barcode' => 'LIB-ACCR-0002']);

        $otherStudent = Student::factory()->forSchool($otherSchool)->create(['status' => 'active']);
        $otherTitle = LibraryTitle::factory()->forSchool($otherSchool)->create([
            'title' => 'Other School Daily',
            'fine_per_day' => 5,
            'accrue_fines_daily' => true,
        ]);
        $otherCopy = LibraryCopy::factory()->forTitle($otherTitle)->create([
            'barcode' => 'LIB-ACOTH-0001',
            'status' => LibraryCopy::STATUS_ON_LOAN,
        ]);
        $otherLoan = LibraryLoan::factory()->create([
            'school_id' => $otherSchool->id,
            'library_copy_id' => $otherCopy->id,
            'student_id' => $otherStudent->id,
            'borrowed_at' => now()->subDays(16),
            'due_date' => today()->subDays(2)->toDateString(),
            'status' => LibraryLoan::STATUS_BORROWED,
        ]);

        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student->id,
                'copy_code' => $copy->barcode,
            ])
            ->assertSessionHas('success');

        $this->actingAs($librarian)
            ->post(route('library.circulation.issue'), [
                'student_id' => $student->id,
                'copy_code' => $disabledCopy->barcode,
            ])
            ->assertSessionHas('success');

        $loan = LibraryLoan::withoutGlobalScopes()->where('library_copy_id', $copy->id)->firstOrFail();
        $disabledLoan = LibraryLoan::withoutGlobalScopes()->where('library_copy_id', $disabledCopy->id)->firstOrFail();

        foreach ([$loan, $disabledLoan] as $overdueLoan) {
            $overdueLoan->update([
                'borrowed_at' => now()->subDays(16),
                'due_date' => today()->subDays(2)->toDateString(),
            ]);
        }

        $this->assertSame(1, Artisan::call('library:accrue-fines', ['--school' => 'NO-SUCH']));
        $this->assertStringContainsString('School not found', Artisan::output());

        $this->assertSame(0, Artisan::call('library:accrue-fines', [
            '--school' => $school->code,
            '--dry-run' => true,
        ]));
        $dryRunOutput = Artisan::output();
        $this->assertStringContainsString('LIB-ACCR-0001', $dryRunOutput);
        $this->assertStringContainsString('would_create', $dryRunOutput);
        $this->assertStringNotContainsString('LIB-ACCR-0002', $dryRunOutput);
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('school_id', $school->id)->where('category', 'library_fine')->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'library.fine_accrued')->count());
        $this->assertSame(0, (int) $loan->fresh()->accrued_fine_days);

        $this->assertSame(0, Artisan::call('library:accrue-fines', ['--school' => $school->code]));
        $runOutput = Artisan::output();
        $this->assertStringContainsString('1 overdue loan(s)', $runOutput);
        $this->assertStringContainsString('1 new invoice(s)', $runOutput);

        $loan->refresh();
        $this->assertSame(2, $loan->accrued_fine_days);
        $this->assertEquals(4.0, (float) $loan->fine_amount);
        $this->assertNotNull($loan->fine_invoice_id);

        $invoice = Invoice::withoutGlobalScopes()->findOrFail($loan->fine_invoice_id);
        $this->assertSame('library_fine', $invoice->category);
        $this->assertSame($school->id, (int) $invoice->school_id);
        $this->assertSame($student->id, (int) $invoice->student_id);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertEquals(4.0, (float) $invoice->amount);
        $this->assertEquals(0.0, (float) $invoice->amount_paid);
        $this->assertEquals(4.0, (float) $invoice->balance);
        $this->assertStringContainsString('2 day(s) late', $invoice->description);
        $this->assertStringContainsString('daily accrual', $invoice->description);
        $this->assertSame(1, Invoice::withoutGlobalScopes()->where('school_id', $school->id)->where('category', 'library_fine')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'library.fine_accrued')->where('model_id', $loan->id)->count());

        $disabledLoan->refresh();
        $this->assertSame(0, $disabledLoan->accrued_fine_days);
        $this->assertNull($disabledLoan->fine_invoice_id);
        $this->assertEquals(0.0, (float) $disabledLoan->fine_amount);
        $this->assertNull($otherLoan->fresh()->fine_invoice_id);

        // Re-running on the same day is idempotent and does not duplicate invoices or audits.
        $this->assertSame(0, Artisan::call('library:accrue-fines', ['--school' => $school->code]));
        $this->assertStringContainsString('No overdue library loans require fine accrual.', Artisan::output());
        $this->assertSame(1, Invoice::withoutGlobalScopes()->where('school_id', $school->id)->where('category', 'library_fine')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'library.fine_accrued')->where('model_id', $loan->id)->count());
        $this->assertEquals(4.0, (float) $invoice->fresh()->amount);

        // A finance officer verifies a partial payment before the next daily accrual.
        $payment = Payment::factory()->create([
            'invoice_id' => $invoice->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 1.5,
            'method' => 'manual',
            'status' => 'pending',
        ]);

        $this->actingAs($finance)
            ->post(route('finance.payments.verify', $payment))
            ->assertRedirect();

        $payment->refresh();
        $invoice->refresh();
        $this->assertSame('verified', $payment->status);
        $this->assertEquals(1.5, (float) $invoice->amount_paid);
        $this->assertEquals(2.5, (float) $invoice->balance);
        $this->assertSame('partial', $invoice->status);

        $this->travel(1)->days();

        $this->assertSame(0, Artisan::call('library:accrue-fines', ['--school' => $school->code]));
        $updateOutput = Artisan::output();
        $this->assertStringContainsString('1 updated invoice(s)', $updateOutput);

        $invoice->refresh();
        $loan->refresh();
        $this->assertSame('partial', $invoice->status);
        $this->assertEquals(6.0, (float) $invoice->amount);
        $this->assertEquals(1.5, (float) $invoice->amount_paid);
        $this->assertEquals(4.5, (float) $invoice->balance);
        $this->assertStringContainsString('3 day(s) late', $invoice->description);
        $this->assertSame(3, $loan->accrued_fine_days);
        $this->assertEquals(6.0, (float) $loan->fine_amount);
        $this->assertSame(1, Invoice::withoutGlobalScopes()->where('school_id', $school->id)->where('category', 'library_fine')->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'library.fine_accrued')->where('model_id', $loan->id)->count());

        // Reporting the copy lost reuses the same invoice and adds the replacement fee.
        $this->travel(1)->days();

        $this->actingAs($librarian)
            ->from(route('library.catalogue.manage'))
            ->post(route('library.copies.status', $copy), [
                'status' => LibraryCopy::STATUS_LOST,
                'note' => 'Confirmed lost by student',
            ])
            ->assertRedirect(route('library.catalogue.manage'))
            ->assertSessionHas('success');

        $loan->refresh();
        $copy->refresh();
        $invoice->refresh();

        $this->assertSame(LibraryLoan::STATUS_LOST, $loan->status);
        $this->assertSame(LibraryCopy::STATUS_LOST, $copy->status);
        $this->assertEquals(28.0, (float) $loan->fine_amount);
        $this->assertSame(4, $loan->accrued_fine_days);
        $this->assertSame('partial', $invoice->status);
        $this->assertEquals(28.0, (float) $invoice->amount);
        $this->assertEquals(1.5, (float) $invoice->amount_paid);
        $this->assertEquals(26.5, (float) $invoice->balance);
        $this->assertStringContainsString('4 day(s) late', $invoice->description);
        $this->assertStringContainsString('replacement fee 20.00 ETB', $invoice->description);
        $this->assertStringContainsString('copy marked lost', $invoice->description);
        $this->assertSame(1, Invoice::withoutGlobalScopes()->where('school_id', $school->id)->where('category', 'library_fine')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'library.fine_invoiced')->where('model_id', $invoice->id)->count());
        $this->assertTrue(AuditLog::query()->where('action', 'library.loan_marked_lost')->where('model_id', $loan->id)->exists());
    }
}
