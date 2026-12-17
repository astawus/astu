<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\School;
use App\Models\SystemSetting;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AdministrationSurfacesTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_platform_settings_require_permission_persist_with_audit_and_render_maintenance_notice(): void
    {
        $this->seedAccessControl();

        $platformAdmin = $this->platformAdmin();
        $school = School::factory()->create(['name' => 'Alpha High', 'code' => 'ALP']);
        $schoolAdmin = $this->userWithRole($school, 'school_admin');

        // School administrators cannot reach platform settings.
        $this->actingAs($schoolAdmin)
            ->get(route('platform.settings.index'))
            ->assertForbidden();
        $this->actingAs($schoolAdmin)
            ->post(route('platform.settings.update'), ['platform_name' => 'Hijacked'])
            ->assertForbidden();

        $this->assertNotSame('Hijacked', SystemSetting::get('platform_name'));

        // Platform admin sees the form and default settings.
        $this->actingAs($platformAdmin)
            ->get(route('platform.settings.index'))
            ->assertOk()
            ->assertSee('Platform details')
            ->assertSee('Platform settings');

        $this->actingAs($platformAdmin)
            ->post(route('platform.settings.update'), [
                'platform_name' => 'IEMS National Platform',
                'support_email' => 'support@iems.test',
                'support_phone' => '+251911000000',
                'maintenance_notice' => 'Scheduled maintenance on Sunday 02:00-03:00 EAT.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('IEMS National Platform', SystemSetting::get('platform_name'));
        $this->assertSame('support@iems.test', SystemSetting::get('support_email'));
        $this->assertSame('+251911000000', SystemSetting::get('support_phone'));
        $this->assertSame('Scheduled maintenance on Sunday 02:00-03:00 EAT.', SystemSetting::get('maintenance_notice'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'platform.settings_updated',
        ]);

        // Every signed-in page uses the platform name in the title and shows the notice banner.
        $this->actingAs($schoolAdmin)
            ->get(route('school.dashboard'))
            ->assertOk()
            ->assertSee('IEMS National Platform')
            ->assertSee('Scheduled maintenance on Sunday 02:00-03:00 EAT.');

        // Invalid email and overlong notice are rejected without overwriting stored values.
        $this->actingAs($platformAdmin)
            ->post(route('platform.settings.update'), [
                'platform_name' => 'Changed Name',
                'support_email' => 'not-an-email',
                'maintenance_notice' => str_repeat('x', 501),
            ])
            ->assertSessionHasErrors(['support_email', 'maintenance_notice']);

        $this->assertSame('IEMS National Platform', SystemSetting::get('platform_name'));

        // Clearing the notice hides the banner while the platform name remains.
        $this->actingAs($platformAdmin)
            ->post(route('platform.settings.update'), [
                'platform_name' => 'IEMS National Platform',
                'support_email' => '',
                'support_phone' => '',
                'maintenance_notice' => '',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('', SystemSetting::get('maintenance_notice'));

        $this->actingAs($schoolAdmin)
            ->get(route('school.dashboard'))
            ->assertOk()
            ->assertSee('IEMS National Platform')
            ->assertDontSee('Scheduled maintenance on Sunday');
    }

    public function test_finance_payment_instructions_are_configured_by_finance_and_shown_on_portal_invoice(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'FIN']);
        $finance = $this->userWithRole($school, 'finance_officer');
        $teacher = $this->userWithRole($school, 'teacher');

        ['year' => $year, 'grade' => $grade] = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $year, $grade);
        $studentUser = $this->studentUser($school, $student);

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 1000,
            'amount_paid' => 0,
            'balance' => 1000,
            'status' => 'unpaid',
            'due_date' => now()->addWeek()->toDateString(),
        ]);

        // Roles without finance.configure are refused.
        $this->actingAs($teacher)
            ->get(route('finance.settings.index'))
            ->assertForbidden();
        $this->actingAs($teacher)
            ->post(route('finance.settings.update'), ['payment_instructions' => 'Nope'])
            ->assertForbidden();

        $this->actingAs($finance)
            ->get(route('finance.settings.index'))
            ->assertOk()
            ->assertSee('Payment instructions');

        $this->actingAs($finance)
            ->post(route('finance.settings.update'), [
                'payment_instructions' => "Pay at the finance office.\nUse the invoice number as reference.",
                'payment_contact' => '+251911223344',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $school->refresh();
        $this->assertSame("Pay at the finance office.\nUse the invoice number as reference.", $school->setting('payment_instructions'));
        $this->assertSame('+251911223344', $school->setting('payment_contact'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'finance.settings_updated',
        ]);

        // Student portal invoice renders the instructions and finance contact.
        $this->actingAs($studentUser)
            ->get(route('portal.student.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Payment instructions')
            ->assertSee('Pay at the finance office.')
            ->assertSee('+251911223344');

        // Another school's finance officer edits only their own school and still sees its own instructions.
        $otherSchool = School::factory()->create(['code' => 'OTH']);
        $otherFinance = $this->userWithRole($otherSchool, 'finance_officer');

        $this->actingAs($otherFinance)
            ->post(route('finance.settings.update'), ['payment_instructions' => 'Other school text'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame("Pay at the finance office.\nUse the invoice number as reference.", $school->fresh()->setting('payment_instructions'));
        $this->assertSame('Other school text', $otherSchool->fresh()->setting('payment_instructions'));

        $this->actingAs($studentUser)
            ->get(route('portal.student.invoices.show', $invoice))
            ->assertOk()
            ->assertDontSee('Other school text');

        // Validation enforces the instruction length limit.
        $this->actingAs($finance)
            ->post(route('finance.settings.update'), ['payment_instructions' => str_repeat('a', 2001)])
            ->assertSessionHasErrors('payment_instructions');
    }

    public function test_message_oversight_lists_school_threads_only_for_moderators_and_isolates_schools(): void
    {
        $this->seedAccessControl();

        $schoolA = School::factory()->create();
        $schoolB = School::factory()->create();

        $principalA = $this->userWithRole($schoolA, 'principal');
        $teacherA = $this->userWithRole($schoolA, 'teacher');
        $teacherA2 = $this->userWithRole($schoolA, 'teacher');
        $principalB = $this->userWithRole($schoolB, 'principal');
        $teacherB = $this->userWithRole($schoolB, 'teacher');

        $threadA = MessageThread::query()->create([
            'school_id' => $schoolA->id,
            'subject' => 'Alpha private conversation',
            'created_by' => $teacherA->id,
            'last_message_at' => now(),
        ]);
        $threadA->participants()->sync([$teacherA->id, $teacherA2->id]);
        Message::query()->create([
            'message_thread_id' => $threadA->id,
            'sender_id' => $teacherA->id,
            'body' => 'Alpha confidential body',
        ]);

        $threadB = MessageThread::query()->create([
            'school_id' => $schoolB->id,
            'subject' => 'Beta private conversation',
            'created_by' => $teacherB->id,
            'last_message_at' => now(),
        ]);
        $threadB->participants()->sync([$teacherB->id, $principalB->id]);
        Message::query()->create([
            'message_thread_id' => $threadB->id,
            'sender_id' => $teacherB->id,
            'body' => 'Beta confidential body',
        ]);

        // A teacher without messages.oversight cannot open the oversight list.
        $this->actingAs($teacherA)
            ->get(route('messages.oversight'))
            ->assertForbidden();

        // Principals with oversight see conversations they do not participate in, scoped to their school.
        $this->actingAs($principalA)
            ->get(route('messages.oversight'))
            ->assertOk()
            ->assertSee('Alpha private conversation')
            ->assertSee('Alpha confidential body')
            ->assertDontSee('Beta private conversation');

        $this->actingAs($principalB)
            ->get(route('messages.oversight'))
            ->assertOk()
            ->assertSee('Beta private conversation')
            ->assertDontSee('Alpha private conversation');

        // Search filters by message body and reports an honest empty state.
        $this->actingAs($principalA)
            ->get(route('messages.oversight', ['q' => 'confidential body']))
            ->assertOk()
            ->assertSee('Alpha private conversation');

        $this->actingAs($principalA)
            ->get(route('messages.oversight', ['q' => 'no-such-thread']))
            ->assertOk()
            ->assertDontSee('Alpha private conversation')
            ->assertSee('No conversations match this search.');

        // Oversight moderators can open a thread they do not participate in.
        $this->actingAs($principalA)
            ->get(route('messages.show', $threadA))
            ->assertOk()
            ->assertSee('Alpha confidential body');
    }
}
