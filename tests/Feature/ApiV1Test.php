<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\Exam;
use App\Models\Guardian;
use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\TwoFactorService;
use App\Support\Totp;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiV1Test extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_health_endpoint_is_public_and_reports_database_status(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('api_version', 'v1')
            ->assertJsonPath('database', 'connected');

        $this->getJson('/api/v1/school')->assertUnauthorized();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_api_login_issues_token_and_me_logout_and_token_management_work(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'API Academy']);
        $admin = $this->userWithRole($school, 'school_admin', [
            'username' => 'apiadmin',
            'email' => 'apiadmin@example.test',
            'password' => 'Password@123',
        ]);

        $secret = Totp::generateSecret();
        app(TwoFactorService::class)->enable($admin, $secret);

        $login = $this->postJson('/api/v1/auth/login', [
            'login' => 'apiadmin@example.test',
            'password' => 'Password@123',
            'device_name' => 'phpunit',
            'two_factor_code' => Totp::currentCode($secret),
        ])->assertCreated()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.username', 'apiadmin')
            ->assertJsonPath('user.primary_role', 'school_admin')
            ->assertJsonPath('user.two_factor_enabled', true);

        $token = $login->json('token');
        $this->assertIsString($token);

        $headers = ['Authorization' => 'Bearer '.$token];

        $this->withHeaders($headers)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.username', 'apiadmin');

        $this->withHeaders($headers)->getJson('/api/v1/school')
            ->assertOk()
            ->assertJsonPath('data.id', $school->id);

        $tokens = $this->withHeaders($headers)->getJson('/api/v1/auth/tokens')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'phpunit')
            ->assertJsonPath('data.0.current', true);

        $tokenId = $tokens->json('data.0.id');

        $this->withHeaders($headers)->deleteJson('/api/v1/auth/tokens/'.$tokenId)
            ->assertOk();

        Auth::forgetGuards();

        $this->withHeaders($headers)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $second = $this->postJson('/api/v1/auth/login', [
            'login' => 'apiadmin',
            'password' => 'Password@123',
            'two_factor_code' => Totp::currentCode($secret, time() + 30),
        ])->assertCreated();

        $secondHeaders = ['Authorization' => 'Bearer '.$second->json('token')];

        $this->withHeaders($secondHeaders)->postJson('/api/v1/auth/logout-all')
            ->assertOk()
            ->assertJsonPath('revoked', 1);

        Auth::forgetGuards();

        $this->withHeaders($secondHeaders)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertSame(0, $admin->tokens()->count());
    }

    public function test_invalid_credentials_suspended_accounts_and_forced_password_change_are_rejected(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $user = $this->userWithRole($school, 'school_admin', [
            'username' => 'blockeduser',
            'email' => 'blocked@example.test',
            'password' => 'Password@123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'blockeduser',
            'password' => 'wrong-password',
        ])->assertStatus(422);

        $user->update(['must_change_password' => true]);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'blockeduser',
            'password' => 'Password@123',
        ])->assertStatus(403);

        $user->update(['must_change_password' => false]);
        $token = $user->createToken('test')->plainTextToken;

        $user->update(['status' => 'suspended']);

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/school')
            ->assertStatus(401);
    }

    public function test_api_login_is_rate_limited_after_five_attempts(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $this->userWithRole($school, 'school_admin', ['username' => 'ratelimituser']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'login' => 'ratelimituser',
                'password' => 'wrong',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', [
            'login' => 'ratelimituser',
            'password' => 'wrong',
        ])->assertStatus(429);
    }

    public function test_api_enforces_permissions_and_school_tenant_isolation(): void
    {
        $this->seedAccessControl();

        $schoolA = School::factory()->create();
        $schoolB = School::factory()->create();

        $setupA = $this->academicSetup($schoolA);
        $studentA = $this->enrolledStudent($schoolA, $setupA['year'], $setupA['grade'], $setupA['section']);
        $studentB = Student::factory()->forSchool($schoolB)->create();

        $adminA = $this->userWithRole($schoolA, 'school_admin');
        $teacherA = $this->userWithRole($schoolA, 'teacher');

        Sanctum::actingAs($teacherA, ['api']);

        $this->getJson('/api/v1/students')->assertOk();
        $this->getJson('/api/v1/finance/invoices')->assertForbidden();
        $this->getJson('/api/v1/academic/years')->assertForbidden();

        Sanctum::actingAs($adminA, ['api']);

        $this->getJson('/api/v1/students')
            ->assertOk()
            ->assertJsonFragment(['student_number' => $studentA->student_number])
            ->assertJsonMissing(['student_number' => $studentB->student_number]);

        $this->getJson('/api/v1/students/'.$studentB->id)->assertNotFound();
        $this->getJson('/api/v1/students/'.$studentA->id)
            ->assertOk()
            ->assertJsonPath('data.id', $studentA->id);

        $this->getJson('/api/v1/students/'.$studentA->id.'/results')
            ->assertOk()
            ->assertJsonPath('data.student.id', $studentA->id);
    }

    public function test_platform_admin_api_uses_x_school_id_header_for_tenant_context(): void
    {
        $this->seedAccessControl();

        $schoolA = School::factory()->create();
        $schoolB = School::factory()->create();
        $studentA = Student::factory()->forSchool($schoolA)->create();
        $studentB = Student::factory()->forSchool($schoolB)->create();

        $platform = $this->platformAdmin();
        Sanctum::actingAs($platform, ['api']);

        $this->getJson('/api/v1/school')->assertForbidden();

        $this->withHeaders(['X-School-Id' => '999999'])
            ->getJson('/api/v1/school')
            ->assertNotFound();

        $this->withHeaders(['X-School-Id' => (string) $schoolB->id])
            ->getJson('/api/v1/school')
            ->assertOk()
            ->assertJsonPath('data.id', $schoolB->id);

        $this->withHeaders(['X-School-Id' => (string) $schoolB->id])
            ->getJson('/api/v1/students')
            ->assertOk()
            ->assertJsonFragment(['student_number' => $studentB->student_number])
            ->assertJsonMissing(['student_number' => $studentA->student_number]);
    }

    public function test_api_academic_attendance_exam_lms_sms_and_analytics_endpoints(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $admin = $this->userWithRole($school, 'school_admin');

        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $setup['year']->id,
            'grade_level_id' => $setup['grade']->id,
            'section_id' => $setup['section']->id,
            'subject_id' => $setup['subject']->id,
        ]);

        AttendanceRecord::factory()->create([
            'attendance_session_id' => $session->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $setup['year']->id,
            'academic_term_id' => $setup['term']->id,
            'grade_level_id' => $setup['grade']->id,
            'section_id' => $setup['section']->id,
            'subject_id' => $setup['subject']->id,
        ]);

        $course = Course::factory()->published()->create(['school_id' => $school->id]);
        Integration::query()->create([
            'school_id' => $school->id,
            'type' => 'sms',
            'provider' => 'generic_http',
            'is_enabled' => false,
            'mode' => 'test',
            'config' => [],
        ]);

        Sanctum::actingAs($admin, ['api']);

        $this->getJson('/api/v1/academic/years')
            ->assertOk()
            ->assertJsonPath('data.0.id', $setup['year']->id);

        $this->getJson('/api/v1/academic/grade-levels')
            ->assertOk()
            ->assertJsonFragment(['name' => $setup['grade']->name]);

        $this->getJson('/api/v1/academic/subjects')
            ->assertOk()
            ->assertJsonFragment(['name' => $setup['subject']->name]);

        $this->getJson('/api/v1/teachers')->assertOk();
        $this->getJson('/api/v1/staff')->assertOk();

        $this->getJson('/api/v1/attendance/sessions/'.$session->id)
            ->assertOk()
            ->assertJsonPath('data.id', $session->id);

        $this->getJson('/api/v1/attendance/students/'.$student->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.percentage', 100);

        $this->getJson('/api/v1/exams')
            ->assertOk()
            ->assertJsonFragment(['id' => $exam->id]);

        $this->getJson('/api/v1/exams/'.$exam->id)
            ->assertOk()
            ->assertJsonPath('data.id', $exam->id);

        $this->getJson('/api/v1/lms/courses')
            ->assertOk()
            ->assertJsonFragment(['id' => $course->id]);

        $this->getJson('/api/v1/lms/courses/'.$course->id)
            ->assertOk()
            ->assertJsonPath('data.id', $course->id);

        $this->getJson('/api/v1/sms/outbox')->assertOk();
        $this->getJson('/api/v1/sms/logs')->assertOk();

        $this->getJson('/api/v1/analytics/overview')
            ->assertOk()
            ->assertJsonPath('data.students.total', 1)
            ->assertJsonPath('data.school_id', $school->id);
    }

    public function test_api_finance_submit_verify_reject_release_and_balance_rules(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 1000,
            'amount_paid' => 0,
            'balance' => 1000,
            'status' => 'unpaid',
        ]);

        $officer = $this->userWithRole($school, 'finance_officer');
        $teacher = $this->userWithRole($school, 'teacher');

        Sanctum::actingAs($teacher, ['api']);
        $this->postJson('/api/v1/finance/invoices/'.$invoice->id.'/payments', [
            'amount' => 500,
            'method' => 'cash',
        ])->assertForbidden();

        Sanctum::actingAs($officer, ['api']);

        $this->postJson('/api/v1/finance/invoices/'.$invoice->id.'/payments', [
            'amount' => 1500,
            'method' => 'cash',
        ])->assertStatus(422);

        $submitted = $this->postJson('/api/v1/finance/invoices/'.$invoice->id.'/payments', [
            'amount' => 500,
            'method' => 'telebirr',
            'provider_transaction_id' => 'API-TX-100',
            'reference' => 'API-REF-100',
            'payer_phone' => '+251911000100',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.method', 'telebirr');

        $paymentId = $submitted->json('data.id');
        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->assertSame('0.00', $invoice->fresh()->amount_paid);

        $this->postJson('/api/v1/finance/invoices/'.$invoice->id.'/payments', [
            'amount' => 100,
            'method' => 'telebirr',
            'provider_transaction_id' => 'API-TX-100',
        ])->assertStatus(422);

        $this->postJson('/api/v1/finance/payments/'.$paymentId.'/verify')
            ->assertOk()
            ->assertJsonPath('data.status', 'verified');

        $invoice->refresh();
        $this->assertSame('500.00', $invoice->amount_paid);
        $this->assertSame('500.00', $invoice->balance);
        $this->assertSame('partial', $invoice->status);

        $this->postJson('/api/v1/finance/payments/'.$paymentId.'/verify')
            ->assertStatus(422);

        $second = $this->postJson('/api/v1/finance/invoices/'.$invoice->id.'/payments', [
            'amount' => 500,
            'method' => 'telebirr',
            'provider_transaction_id' => 'API-TX-101',
        ])->assertCreated();
        $secondId = $second->json('data.id');

        $this->postJson('/api/v1/finance/payments/'.$secondId.'/reject', [])
            ->assertStatus(422);

        $this->postJson('/api/v1/finance/payments/'.$secondId.'/reject', [
            'rejection_reason' => 'Receipt photo unreadable',
        ])->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->postJson('/api/v1/finance/payments/'.$secondId.'/release-reference')
            ->assertOk()
            ->assertJsonPath('data.provider_transaction_id', null);

        $this->postJson('/api/v1/finance/invoices/'.$invoice->id.'/payments', [
            'amount' => 500,
            'method' => 'telebirr',
            'provider_transaction_id' => 'API-TX-101',
        ])->assertCreated();

        $this->getJson('/api/v1/finance/payments')
            ->assertOk()
            ->assertJsonFragment(['provider_transaction_id' => 'API-TX-101']);

        $this->getJson('/api/v1/finance/payments')
            ->assertOk()
            ->assertJsonStructure(['data', 'links', 'meta']);
    }

    public function test_api_portal_enforces_student_and_parent_ownership(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $otherStudent = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);

        $studentUser = $this->studentUser($school, $student);
        $parentUser = $this->userWithRole($school, 'parent');
        $guardian = Guardian::factory()->verified()->create(['user_id' => $parentUser->id]);
        $guardian->students()->attach($student->id, ['relationship' => 'parent', 'is_primary' => true, 'is_emergency' => false]);

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 500,
            'amount_paid' => 0,
            'balance' => 500,
            'status' => 'unpaid',
        ]);
        $otherInvoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $otherStudent->id,
            'amount' => 500,
            'amount_paid' => 0,
            'balance' => 500,
            'status' => 'unpaid',
        ]);

        Sanctum::actingAs($studentUser, ['api']);

        $this->getJson('/api/v1/portal/student/profile')
            ->assertOk()
            ->assertJsonPath('data.student.id', $student->id);

        $this->getJson('/api/v1/portal/student/results')->assertOk();
        $this->getJson('/api/v1/portal/student/attendance')->assertOk();
        $this->getJson('/api/v1/portal/student/courses')->assertOk();

        $this->getJson('/api/v1/portal/student/invoices')
            ->assertOk()
            ->assertJsonFragment(['invoice_number' => $invoice->invoice_number]);

        $this->getJson('/api/v1/portal/student/invoices/'.$invoice->id)
            ->assertOk()
            ->assertJsonPath('data.id', $invoice->id);

        $this->getJson('/api/v1/portal/student/invoices/'.$otherInvoice->id)->assertForbidden();
        $this->getJson('/api/v1/finance/invoices')->assertForbidden();

        $this->postJson('/api/v1/portal/student/invoices/'.$invoice->id.'/payments', [
            'amount' => 500,
            'method' => 'bank_transfer',
            'reference' => 'PORTAL-REF-1',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->postJson('/api/v1/portal/student/invoices/'.$otherInvoice->id.'/payments', [
            'amount' => 500,
            'method' => 'bank_transfer',
        ])->assertForbidden();

        Sanctum::actingAs($parentUser, ['api']);

        $this->getJson('/api/v1/portal/parent/children')
            ->assertOk()
            ->assertJsonFragment(['student_number' => $student->student_number])
            ->assertJsonMissing(['student_number' => $otherStudent->student_number]);

        $this->getJson('/api/v1/portal/parent/children/'.$student->id.'/results')->assertOk();
        $this->getJson('/api/v1/portal/parent/children/'.$student->id.'/attendance')->assertOk();
        $this->getJson('/api/v1/portal/parent/children/'.$student->id.'/invoices')
            ->assertOk()
            ->assertJsonFragment(['invoice_number' => $invoice->invoice_number]);

        $this->getJson('/api/v1/portal/parent/children/'.$otherStudent->id.'/results')->assertForbidden();
        $this->getJson('/api/v1/portal/parent/children/'.$otherStudent->id.'/invoices')->assertForbidden();

        $this->postJson('/api/v1/portal/parent/children/'.$otherStudent->id.'/invoices/'.$otherInvoice->id.'/payments', [
            'amount' => 500,
            'method' => 'bank_transfer',
        ])->assertForbidden();

        $this->postJson('/api/v1/portal/parent/children/'.$student->id.'/invoices/'.$invoice->id.'/payments', [
            'amount' => 250,
            'method' => 'cash',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->assertSame(2, Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->count());
        $this->assertSame(0, Payment::withoutGlobalScopes()->where('invoice_id', $otherInvoice->id)->count());
    }

    public function test_api_denies_platform_only_routes_and_unknown_resources(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $parent = $this->userWithRole($school, 'parent');
        $student = Student::factory()->forSchool($school)->create();

        Sanctum::actingAs($parent, ['api']);

        $this->getJson('/api/v1/students/'.$student->id)->assertForbidden();
        $this->getJson('/api/v1/portal/student/profile')->assertForbidden();
        $this->getJson('/api/v1/portal/parent/children/999999/results')->assertNotFound();
    }

    public function test_student_role_cannot_read_finance_or_staff_endpoints(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $learner = $this->studentUser($school, $student);

        Sanctum::actingAs($learner, ['api']);

        $this->getJson('/api/v1/students')->assertForbidden();
        $this->getJson('/api/v1/teachers')->assertForbidden();
        $this->getJson('/api/v1/staff')->assertForbidden();
        $this->getJson('/api/v1/finance/invoices')->assertForbidden();
        $this->getJson('/api/v1/sms/outbox')->assertForbidden();
        $this->getJson('/api/v1/analytics/overview')->assertForbidden();
        $this->getJson('/api/v1/portal/student/profile')->assertOk();
    }

    public function test_api_token_ability_does_not_exceed_user_role_and_unknown_token_fails(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        $token = $admin->createToken('limited', ['api'])->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        Auth::forgetGuards();

        $this->withHeaders(['Authorization' => 'Bearer invalid-token'])
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_api_tokens_require_api_ability_and_reject_other_abilities(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        $wrongAbility = $admin->createToken('read-only', ['read'])->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$wrongAbility])
            ->getJson('/api/v1/auth/me')
            ->assertForbidden();

        Auth::forgetGuards();

        $apiToken = $admin->createToken('api-client', ['api'])->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$apiToken])
            ->getJson('/api/v1/auth/me')
            ->assertOk();
    }

    public function test_expired_api_tokens_are_rejected_and_pruned(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        $expired = $admin->createToken('expired', ['api'], now()->subHours(48));
        $active = $admin->createToken('active', ['api'], now()->addDay());

        $this->withHeaders(['Authorization' => 'Bearer '.$expired->plainTextToken])
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        Auth::forgetGuards();

        $this->artisan('sanctum:prune-expired', ['--hours' => 24])->assertSuccessful();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $expired->accessToken->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $active->accessToken->id]);
    }

    public function test_api_login_issues_an_expiring_token_and_reports_expiry(): void
    {
        config(['sanctum.expiration' => 60]);

        $this->seedAccessControl();

        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'expiringteacher',
            'email' => 'expiring@example.test',
            'password' => 'Password@123',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'login' => 'expiringteacher',
            'password' => 'Password@123',
            'device_name' => 'expiry-test',
        ])->assertCreated();

        $this->assertNotNull($response->json('expires_at'));

        $token = $teacher->tokens()->latest('id')->firstOrFail();
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->between(now()->addMinutes(59), now()->addMinutes(61)));

        $this->withHeaders(['Authorization' => 'Bearer '.$response->json('token')])
            ->getJson('/api/v1/auth/me')
            ->assertOk();
    }

    public function test_api_school_endpoint_requires_a_linked_school_for_non_portal_users(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        $token = $admin->fresh()->createToken('t')->plainTextToken;
        $admin->update(['school_id' => null]);

        // Role pivot still links the user to the school, so the tenant resolves.
        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/school')
            ->assertOk()
            ->assertJsonPath('data.id', $school->id);

        Auth::forgetGuards();

        $orphan = User::factory()->create(['school_id' => null]);
        $orphanToken = $orphan->createToken('t')->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$orphanToken])
            ->getJson('/api/v1/school')
            ->assertForbidden();
    }
}
