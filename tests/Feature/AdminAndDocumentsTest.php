<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Services\Sms\Providers\AfromessageProvider;
use App\Services\Sms\SmsManager;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAndDocumentsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_school_administrator_manages_users_with_role_and_password_safety(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $external = $this->userWithRole($otherSchool, 'teacher');

        $this->actingAs($admin)
            ->post(route('users.store'), [
                'name' => 'New Librarian',
                'role_slug' => 'librarian',
                'email' => 'new.librarian@example.test',
                'phone' => '+251911000001',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $created = User::query()->where('email', 'new.librarian@example.test')->firstOrFail();
        $this->assertSame($school->id, $created->school_id);
        $this->assertTrue((bool) $created->must_change_password);
        $this->assertSame('active', $created->status);
        $this->assertTrue($created->roles()->wherePivot('school_id', $school->id)->where('roles.slug', 'librarian')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'user.created')->exists());

        // School administrators cannot grant platform-scoped roles.
        $this->actingAs($admin)
            ->post(route('users.store'), [
                'name' => 'Sneaky Admin',
                'role_slug' => 'super_admin',
                'email' => 'sneaky@example.test',
            ])
            ->assertForbidden();

        // Cross-school updates are invisible.
        $this->actingAs($admin)
            ->put(route('users.update', $external), [
                'name' => 'Hijacked',
                'email' => $external->email,
                'role_slug' => 'teacher',
                'status' => 'active',
            ])
            ->assertNotFound();

        // Role reassignment within the school.
        $this->actingAs($admin)
            ->put(route('users.update', $created), [
                'name' => 'Senior Librarian',
                'email' => 'new.librarian@example.test',
                'phone' => '+251911000001',
                'role_slug' => 'principal',
                'status' => 'active',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('Senior Librarian', $created->fresh()->name);
        $this->assertTrue($created->fresh()->roles()->wherePivot('school_id', $school->id)->where('roles.slug', 'principal')->exists());
        $this->assertFalse($created->fresh()->roles()->where('roles.slug', 'librarian')->exists());

        // Password reset forces a change on next sign-in and hashes the temporary password.
        $this->actingAs($admin)
            ->post(route('users.reset-password', $created))
            ->assertRedirect()
            ->assertSessionHas('success');

        $created->refresh();
        $this->assertTrue((bool) $created->must_change_password);
        $this->assertTrue(Hash::check('Password@123', $created->password) === false);

        // Suspending and reactivating another user.
        $this->actingAs($admin)
            ->post(route('users.status', $created))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('suspended', $created->fresh()->status);

        $this->actingAs($admin)
            ->post(route('users.status', $created))
            ->assertRedirect();
        $this->assertSame('active', $created->fresh()->status);

        // An administrator cannot suspend their own account.
        $this->actingAs($admin)
            ->post(route('users.status', $admin))
            ->assertStatus(422);
    }

    public function test_custom_roles_can_be_created_and_edited_but_system_roles_are_protected(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        $this->actingAs($admin)
            ->post(route('roles.store'), [
                'name' => 'Attendance Monitor',
                'description' => 'Reads attendance only',
                'permissions' => ['attendance.view', 'attendance.reports'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $role = Role::query()->where('slug', 'attendance_monitor')->firstOrFail();
        $this->assertFalse((bool) $role->is_system);
        $this->assertSame('school', $role->scope);
        $this->assertSame(
            ['attendance.reports', 'attendance.view'],
            $role->permissions()->orderBy('slug')->pluck('slug')->all()
        );

        $this->actingAs($admin)
            ->post(route('roles.permissions', $role), [
                'permissions' => ['attendance.view'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(['attendance.view'], $role->fresh()->permissions()->pluck('slug')->all());

        $systemRole = Role::query()->where('slug', 'teacher')->firstOrFail();
        $before = $systemRole->permissions()->pluck('slug')->sort()->values()->all();

        $this->actingAs($admin)
            ->post(route('roles.permissions', $systemRole), [
                'permissions' => ['students.view'],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame($before, $systemRole->fresh()->permissions()->pluck('slug')->sort()->values()->all());
        $this->assertTrue(AuditLog::query()->where('action', 'role.created')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'role.permissions_updated')->exists());
    }

    public function test_school_settings_sms_template_and_integration_configuration(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $teacher = $this->userWithRole($school, 'teacher');

        $this->actingAs($teacher)->get(route('settings.index'))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('No SMS gateway is configured');

        $this->actingAs($admin)
            ->post(route('settings.school.update'), [
                'name' => 'Updated Secondary School',
                'address' => 'Bole Road',
                'city' => 'Addis Ababa',
                'promotion_min_average' => 55,
                'promotion_min_attendance' => 80,
                'lms_access_fee' => 450,
                'lms_fee_required_for_paid_courses' => 1,
                'currency' => 'ETB',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $school->refresh();
        $this->assertSame('Updated Secondary School', $school->name);
        $this->assertSame(55.0, (float) $school->setting('promotion_min_average'));
        $this->assertSame(450.0, (float) $school->setting('lms_access_fee'));
        $this->assertFalse((bool) $school->setting('attendance_absence_alert', true));
        $this->assertTrue(AuditLog::query()->where('action', 'settings.school_updated')->exists());

        $this->actingAs($admin)
            ->post(route('settings.sms.update'), [
                'slug' => 'attendance_absence',
                'name' => 'Absence notice',
                'body' => 'Dear {guardian_name}, {student_name} was absent on {date}.',
                'is_active' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('notification_templates', [
            'school_id' => $school->id,
            'slug' => 'attendance_absence',
            'channel' => 'sms',
        ]);

        // Unknown provider values are rejected.
        $this->actingAs($admin)
            ->post(route('settings.integration.update'), [
                'type' => 'sms',
                'provider' => 'not-a-provider',
                'mode' => 'live',
            ])
            ->assertStatus(422);

        // Test mode is stored encrypted but never resolves to a live provider.
        $this->actingAs($admin)
            ->post(route('settings.integration.update'), [
                'type' => 'sms',
                'provider' => 'afromessage',
                'mode' => 'test',
                'is_enabled' => 1,
                'api_key' => 'secret-test-key',
                'sender_id' => 'IEMS',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $integration = Integration::query()->where('school_id', $school->id)->where('type', 'sms')->firstOrFail();
        $this->assertSame('secret-test-key', $integration->config['api_key']);
        $this->assertSame('test', $integration->mode);

        $manager = app(SmsManager::class);
        $this->assertNull($manager->providerFor($school->id));
        $this->assertStringContainsString('test mode', $manager->unconfiguredReason($school->id));

        // Raw database value is encrypted, not plaintext.
        $raw = DB::table('integrations')->where('id', $integration->id)->value('config');
        $this->assertStringNotContainsString('secret-test-key', (string) $raw);

        // Live mode with credentials resolves to the concrete provider.
        $this->actingAs($admin)
            ->post(route('settings.integration.update'), [
                'type' => 'sms',
                'provider' => 'afromessage',
                'mode' => 'live',
                'is_enabled' => 1,
                'sender_id' => 'IEMS',
            ])
            ->assertRedirect();

        $integration->refresh();
        $this->assertSame('live', $integration->mode);
        $this->assertSame('secret-test-key', $integration->config['api_key']);
        $this->assertInstanceOf(AfromessageProvider::class, $manager->providerFor($school->id));
        $this->assertTrue(AuditLog::query()->where('action', 'settings.integration_updated')->exists());

        // Disabling it removes the provider.
        $this->actingAs($admin)
            ->post(route('settings.integration.update'), [
                'type' => 'sms',
                'provider' => 'afromessage',
                'mode' => 'live',
            ])
            ->assertRedirect();

        $this->assertNull($manager->providerFor($school->id));
        $this->assertStringContainsString('disabled', $manager->unconfiguredReason($school->id));
    }

    public function test_audit_trail_is_school_scoped_and_filterable(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $this->actingAs($admin)->post(route('announcements.store'), [
            'title' => 'School A notice',
            'body' => 'First school announcement',
            'audience' => 'all',
        ])->assertRedirect();

        $this->actingAs($otherAdmin)->post(route('announcements.store'), [
            'title' => 'School B notice',
            'body' => 'Second school announcement',
            'audience' => 'all',
        ])->assertRedirect();

        $this->actingAs($admin)
            ->get(route('audit.index'))
            ->assertOk()
            ->assertSee('announcement.created')
            ->assertDontSee('School B notice');

        $this->actingAs($admin)
            ->get(route('audit.index', ['action' => 'announcement']))
            ->assertOk()
            ->assertSee('School A notice');

        $this->actingAs($admin)
            ->get(route('audit.index', ['action' => 'student.archived']))
            ->assertOk()
            ->assertDontSee('School A notice');

        // Teachers have no audit permission.
        $teacher = $this->userWithRole($school, 'teacher');
        $this->actingAs($teacher)->get(route('audit.index'))->assertForbidden();
    }

    public function test_role_report_card_transcript_and_receipt_pdfs_render(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'PDF Test School']);
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Hanna',
            'last_name' => 'Tesfaye',
            'student_number' => 'PDF-001',
        ]);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 100,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 87,
        ]);

        $reportCard = $this->actingAs($admin)
            ->get(route('results.report-card', $student));
        $reportCard->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $reportCard->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $reportCard->getContent());

        $transcript = $this->actingAs($admin)
            ->get(route('results.transcript', $student));
        $transcript->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $transcript->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $transcript->getContent());

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'academic_year_id' => $structure['year']->id,
            'category' => 'school_fees',
            'amount' => 1000,
            'amount_paid' => 1000,
            'balance' => 0,
            'status' => 'paid',
        ]);

        $payment = Payment::factory()->verified()->create([
            'invoice_id' => $invoice->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 1000,
            'receipt_number' => 'RCP-PDF-20261215-ABCDE',
        ]);

        $receipt = $this->actingAs($admin)
            ->get(route('finance.payments.receipt', $payment));
        $receipt->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $receipt->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $receipt->getContent());

        // Unverified payments have no receipt.
        $pending = Payment::factory()->create([
            'invoice_id' => $invoice->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 100,
        ]);

        $this->actingAs($admin)
            ->get(route('finance.payments.receipt', $pending))
            ->assertNotFound();

        // Certificate verification page is public and shows the issued record.
        $this->actingAs($admin)->post(route('certificates.store'), [
            'student_id' => $student->id,
            'type' => 'completion',
            'academic_year_id' => $structure['year']->id,
        ])->assertRedirect();

        $certificate = Certificate::query()->firstOrFail();

        $this->actingAs($admin)
            ->get(route('certificates.show', $certificate))
            ->assertOk()
            ->assertSee($certificate->verification_number);

        auth()->logout();

        $this->get(route('public.verify', $certificate->verification_number))
            ->assertOk()
            ->assertSee('Hanna');
    }

    public function test_profile_password_change_clears_must_change_flag_and_login_is_throttled(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $user = $this->userWithRole($school, 'teacher', [
            'username' => 'profile.teacher',
            'password' => 'Password@123',
            'must_change_password' => true,
        ]);

        $this->actingAs($user)
            ->get(route('profile.password.edit'))
            ->assertOk();

        $this->actingAs($user)
            ->put(route('profile.password.update'), [
                'current_password' => 'Password@123',
                'password' => 'NewSecurePass1',
                'password_confirmation' => 'NewSecurePass1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertFalse((bool) $user->must_change_password);
        $this->assertTrue(Hash::check('NewSecurePass1', $user->password));

        auth()->logout();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login.attempt'), [
                'login' => 'profile.teacher',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('login');
        }

        $this->post(route('login.attempt'), [
            'login' => 'profile.teacher',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('login');

        // Even the correct password is blocked while the throttle window is active.
        $this->post(route('login.attempt'), [
            'login' => 'profile.teacher',
            'password' => 'NewSecurePass1',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }
}
