<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\School;
use App\Models\User;
use App\Services\TwoFactorService;
use App\Support\QrCode;
use App\Support\Totp;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Enrol a user with a fresh TOTP secret and recovery codes.
     *
     * @return array{0: string, 1: array<int, string>}
     */
    private function enableTwoFactor(User $user): array
    {
        $service = app(TwoFactorService::class);
        $secret = $service->prepare($user);
        $user->refresh();

        $codes = $service->confirm($user, Totp::currentCode($secret));

        $this->assertNotNull($codes);
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        return [$secret, $codes];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function signIn(User $user, array $overrides = [])
    {
        return $this->post(route('login.attempt'), array_merge([
            'login' => $user->username,
            'password' => 'Password@123',
        ], $overrides));
    }

    public function test_totp_helpers_follow_rfc_vectors_and_qr_renders_provisioning_uri(): void
    {
        $this->assertSame('MZXW6', Totp::encodeBase32('foo'));
        $this->assertSame('foo', Totp::decodeBase32('MZXW6'));

        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('94287082', Totp::currentCode($secret, 59, 8));
        $this->assertSame('287082', Totp::currentCode($secret, 59, 6));
        $this->assertSame(1, Totp::verify($secret, '287082', 1, 59));
        $this->assertSame(2, Totp::verify($secret, Totp::currentCode($secret, 89), 1, 59));
        $this->assertNull(Totp::verify($secret, '000000', 1, 59));
        $this->assertNull(Totp::verify($secret, 'not-a-code', 1, 59));

        $provisioningUri = Totp::provisioningUri('JBSWY3DPEHPK3PXP');
        $this->assertSame('otpauth://totp/IEMS?secret=JBSWY3DPEHPK3PXP', $provisioningUri);

        $svg = QrCode::svg($provisioningUri);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('role="img"', $svg);
        $this->assertCount(33, QrCode::matrix($provisioningUri));
    }

    public function test_two_factor_service_enrolls_verifies_recovery_codes_and_prevents_replay(): void
    {
        $user = User::factory()->create();
        $service = app(TwoFactorService::class);

        $secret = $service->prepare($user);
        $user->refresh();

        $this->assertFalse($user->hasTwoFactorEnabled());
        $this->assertSame($secret, $user->two_factor_secret);

        $rawSecret = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertNotSame($secret, $rawSecret);
        $this->assertStringNotContainsString($secret, (string) $rawSecret);

        $this->assertNull($service->confirm($user, '000000'));

        $codes = $service->confirm($user, Totp::currentCode($secret));
        $this->assertNotNull($codes);
        $this->assertCount(TwoFactorService::RECOVERY_CODE_COUNT, $codes);

        $user->refresh();
        $this->assertTrue($user->hasTwoFactorEnabled());

        $rawCodes = DB::table('users')->where('id', $user->id)->value('two_factor_recovery_codes');
        $this->assertStringNotContainsString($codes[0], (string) $rawCodes);
        $this->assertStringNotContainsString($service->normalizeRecoveryCode($codes[0]), (string) $rawCodes);

        $storedCodes = $user->two_factor_recovery_codes;
        $this->assertIsArray($storedCodes);
        $this->assertCount(TwoFactorService::RECOVERY_CODE_COUNT, $storedCodes);
        $this->assertTrue(Hash::check($service->normalizeRecoveryCode($codes[0]), $storedCodes[0]));

        $totpCode = Totp::currentCode($secret);
        $first = $service->verify($user, $totpCode);
        $this->assertTrue($first['valid']);
        $this->assertSame('totp', $first['method']);

        $replayed = $service->verify($user->fresh(), $totpCode);
        $this->assertFalse($replayed['valid']);

        $next = $service->verify($user->fresh(), Totp::currentCode($secret, time() + 30));
        $this->assertTrue($next['valid']);
        $this->assertSame('totp', $next['method']);

        $normalizedRecovery = strtolower(str_replace('-', '', $codes[0]));
        $recovery = $service->verify($user->fresh(), $normalizedRecovery);
        $this->assertTrue($recovery['valid']);
        $this->assertSame('recovery', $recovery['method']);
        $this->assertSame(TwoFactorService::RECOVERY_CODE_COUNT - 1, $recovery['remaining_recovery_codes']);
        $this->assertCount(TwoFactorService::RECOVERY_CODE_COUNT - 1, $user->fresh()->two_factor_recovery_codes);

        $usedAgain = $service->verify($user->fresh(), $codes[0]);
        $this->assertFalse($usedAgain['valid']);
        $this->assertFalse($service->verify($user->fresh(), 'invalid-code')['valid']);

        $service->disable($user);
        $user->refresh();
        $this->assertFalse($user->hasTwoFactorEnabled());
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_last_timestep);
    }

    public function test_profile_enrollment_recovery_codes_disable_and_audit_are_recorded(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'twofactor.teacher',
            'password' => 'Password@123',
        ]);

        $this->get(route('profile.two-factor.edit'))->assertRedirect(route('login'));

        $this->actingAs($teacher)
            ->get(route('profile.two-factor.edit'))
            ->assertOk()
            ->assertSee('Start 2FA setup');

        $this->actingAs($teacher)
            ->post(route('profile.two-factor.setup'), [
                'current_password' => 'wrong-password',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertNull($teacher->fresh()->two_factor_secret);

        $this->actingAs($teacher)
            ->post(route('profile.two-factor.setup'), [
                'current_password' => 'Password@123',
            ])
            ->assertRedirect(route('profile.two-factor.edit'))
            ->assertSessionHas('success');

        $teacher->refresh();
        $this->assertNotNull($teacher->two_factor_secret);
        $this->assertFalse($teacher->hasTwoFactorEnabled());
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_setup_started')
            ->where('model_id', $teacher->id)
            ->exists());

        $this->actingAs($teacher)
            ->get(route('profile.two-factor.edit'))
            ->assertOk()
            ->assertSee($teacher->two_factor_secret)
            ->assertSee('Confirm and enable 2FA');

        $this->actingAs($teacher)
            ->post(route('profile.two-factor.confirm'), [
                'code' => 'not-valid',
            ])
            ->assertSessionHasErrors('code');

        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_confirm_failed')
            ->where('model_id', $teacher->id)
            ->exists());

        $code = Totp::currentCode($teacher->two_factor_secret);

        $this->actingAs($teacher)
            ->post(route('profile.two-factor.confirm'), [
                'code' => $code,
            ])
            ->assertRedirect(route('profile.two-factor.edit'))
            ->assertSessionHas('success')
            ->assertSessionHas('recovery_codes', fn ($codes) => is_array($codes) && count($codes) === TwoFactorService::RECOVERY_CODE_COUNT);

        $teacher->refresh();
        $this->assertTrue($teacher->hasTwoFactorEnabled());
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_enabled')
            ->where('model_id', $teacher->id)
            ->exists());

        $this->actingAs($teacher)
            ->get(route('profile.two-factor.edit'))
            ->assertOk()
            ->assertSee('Two-factor authentication is active');

        $this->actingAs($teacher)
            ->delete(route('profile.two-factor.disable'), [
                'current_password' => 'wrong-password',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue($teacher->fresh()->hasTwoFactorEnabled());

        $this->actingAs($teacher)
            ->delete(route('profile.two-factor.disable'), [
                'current_password' => 'Password@123',
            ])
            ->assertRedirect(route('profile.two-factor.edit'))
            ->assertSessionHas('success');

        $this->assertFalse($teacher->fresh()->hasTwoFactorEnabled());
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_disabled')
            ->where('model_id', $teacher->id)
            ->exists());
    }

    public function test_privileged_account_can_enroll_but_cannot_disable_two_factor(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin', [
            'username' => 'twofactor.admin',
            'password' => 'Password@123',
        ]);

        $this->assertTrue($admin->isPrivileged());

        $this->actingAs($admin)
            ->get(route('profile.two-factor.edit'))
            ->assertOk()
            ->assertSee('Required for your role');

        $this->actingAs($admin)
            ->post(route('profile.two-factor.setup'), [
                'current_password' => 'Password@123',
            ])
            ->assertRedirect(route('profile.two-factor.edit'));

        $admin->refresh();
        $this->assertNotNull($admin->two_factor_secret);

        $this->actingAs($admin)
            ->post(route('profile.two-factor.confirm'), [
                'code' => Totp::currentCode($admin->two_factor_secret),
            ])
            ->assertRedirect(route('profile.two-factor.edit'));

        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());

        $this->actingAs($admin)
            ->delete(route('profile.two-factor.disable'), [
                'current_password' => 'Password@123',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());
        $this->assertFalse(AuditLog::query()->where('action', 'auth.two_factor_disabled')->exists());
    }

    public function test_enabled_account_signs_in_through_two_factor_challenge_with_audit(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'challenge.teacher',
            'password' => 'Password@123',
        ]);

        [$secret] = $this->enableTwoFactor($teacher);

        $this->signIn($teacher, ['remember' => '1'])
            ->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();
        $this->assertNull($teacher->fresh()->last_login_at);
        $this->assertFalse(AuditLog::query()->where('action', 'auth.login')->exists());
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_challenge_issued')
            ->where('model_id', $teacher->id)
            ->exists());

        $this->get(route('two-factor.challenge'))
            ->assertOk()
            ->assertSee('Two-factor verification');

        $this->post(route('two-factor.verify'), ['code' => 'not-a-code'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_failed')
            ->where('model_id', $teacher->id)
            ->exists());

        $this->post(route('two-factor.verify'), [
            'code' => Totp::currentCode($secret),
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($teacher);
        $this->assertNotNull($teacher->fresh()->last_login_at);
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.login')
            ->where('model_id', $teacher->id)
            ->exists());
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_passed')
            ->where('model_id', $teacher->id)
            ->exists());
    }

    public function test_recovery_code_can_replace_authenticator_and_is_single_use(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'recovery.teacher',
            'password' => 'Password@123',
        ]);

        [, $codes] = $this->enableTwoFactor($teacher);
        $recoveryCode = $codes[0];

        $this->signIn($teacher)->assertRedirect(route('two-factor.challenge'));

        $this->post(route('two-factor.verify'), [
            'code' => strtolower(str_replace('-', '', $recoveryCode)),
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($teacher);
        $this->assertCount(
            TwoFactorService::RECOVERY_CODE_COUNT - 1,
            $teacher->fresh()->two_factor_recovery_codes,
        );
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_passed')
            ->where('description', 'like', '%recovery%')
            ->exists());

        Auth::logout();

        $this->signIn($teacher)->assertRedirect(route('two-factor.challenge'));

        $this->post(route('two-factor.verify'), [
            'code' => $recoveryCode,
        ])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_two_factor_challenge_is_throttled_after_five_failed_codes(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'throttle.twofactor',
            'password' => 'Password@123',
        ]);

        [$secret] = $this->enableTwoFactor($teacher);

        $this->signIn($teacher)->assertRedirect(route('two-factor.challenge'));

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('two-factor.verify'), [
                'code' => 'not-a-code',
            ])->assertSessionHasErrors('code');
        }

        $this->post(route('two-factor.verify'), [
            'code' => Totp::currentCode($secret),
        ])->assertSessionHasErrors('code');

        $error = session('errors')->first('code');
        $this->assertStringContainsString('Too many authentication attempts', $error);
        $this->assertGuest();
    }

    public function test_pending_two_factor_challenge_expires_and_clears_for_suspended_accounts(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'expire.twofactor',
            'password' => 'Password@123',
        ]);

        [$secret] = $this->enableTwoFactor($teacher);

        $this->get(route('two-factor.challenge'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('login');

        $this->signIn($teacher)->assertRedirect(route('two-factor.challenge'));

        $teacher->update(['status' => 'suspended']);

        $this->get(route('two-factor.challenge'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('login');

        $this->assertFalse(session()->has(TwoFactorService::PENDING_USER_SESSION_KEY));

        $this->post(route('two-factor.verify'), [
            'code' => Totp::currentCode($secret),
        ])->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_privileged_account_without_two_factor_is_forced_to_enroll_after_login(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin', [
            'username' => 'enroll.admin',
            'password' => 'Password@123',
        ]);

        $this->signIn($admin)->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($admin);
        $this->assertTrue(session(TwoFactorService::ENROLLMENT_REQUIRED_SESSION_KEY));
        $this->assertNotNull($admin->fresh()->last_login_at);

        $this->get(route('profile.edit'))
            ->assertRedirect(route('profile.two-factor.edit'))
            ->assertSessionHas('warning');

        $this->get(route('profile.two-factor.edit'))
            ->assertOk()
            ->assertSee('Required for your role');

        $this->post(route('profile.two-factor.setup'), [
            'current_password' => 'Password@123',
        ])->assertRedirect(route('profile.two-factor.edit'));

        $admin->refresh();

        $this->post(route('profile.two-factor.confirm'), [
            'code' => Totp::currentCode($admin->two_factor_secret),
        ])->assertRedirect(route('profile.two-factor.edit'));

        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());
        $this->assertFalse(session()->has(TwoFactorService::ENROLLMENT_REQUIRED_SESSION_KEY));

        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_privileged_account_changes_temporary_password_before_two_factor_enrollment(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin', [
            'username' => 'temp.admin',
            'password' => 'Password@123',
            'must_change_password' => true,
        ]);

        $this->signIn($admin)->assertRedirect(route('profile.password.edit'));

        $this->assertAuthenticatedAs($admin);
        $this->assertTrue(session(TwoFactorService::ENROLLMENT_REQUIRED_SESSION_KEY));

        $this->get(route('profile.two-factor.edit'))
            ->assertRedirect(route('profile.password.edit'));

        $this->put(route('profile.password.update'), [
            'current_password' => 'Password@123',
            'password' => 'NewSecurePass1',
            'password_confirmation' => 'NewSecurePass1',
        ])->assertRedirect(route('dashboard'));

        $this->assertFalse((bool) $admin->fresh()->must_change_password);
        $this->assertTrue(session(TwoFactorService::ENROLLMENT_REQUIRED_SESSION_KEY));

        $this->get(route('profile.edit'))
            ->assertRedirect(route('profile.two-factor.edit'));
    }

    public function test_admin_can_reset_user_two_factor_with_tenant_isolation_and_audit(): void
    {
        $this->seedAccessControl();
        $schoolA = School::factory()->create();
        $schoolB = School::factory()->create();
        $admin = $this->userWithRole($schoolA, 'school_admin', [
            'username' => 'reset.admin',
            'password' => 'Password@123',
        ]);
        $teacherA = $this->userWithRole($schoolA, 'teacher', [
            'username' => 'reset.teacher.a',
            'password' => 'Password@123',
        ]);
        $teacherB = $this->userWithRole($schoolB, 'teacher', [
            'username' => 'reset.teacher.b',
            'password' => 'Password@123',
        ]);
        $teacherC = $this->userWithRole($schoolA, 'teacher', [
            'username' => 'reset.teacher.c',
            'password' => 'Password@123',
        ]);

        $this->enableTwoFactor($teacherA);
        $this->enableTwoFactor($teacherB);
        $this->enableTwoFactor($teacherC);
        $this->enableTwoFactor($admin);

        $this->post(route('users.reset-two-factor', $teacherA))
            ->assertRedirect(route('login'));

        $this->actingAs($admin)
            ->post(route('users.reset-two-factor', $teacherA))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertFalse($teacherA->fresh()->hasTwoFactorEnabled());
        $this->assertTrue(AuditLog::query()
            ->where('action', 'user.two_factor_reset')
            ->where('model_id', $teacherA->id)
            ->exists());

        $this->actingAs($admin)
            ->post(route('users.reset-two-factor', $teacherB))
            ->assertNotFound();

        $this->assertTrue($teacherB->fresh()->hasTwoFactorEnabled());

        $this->actingAs($teacherA)
            ->post(route('users.reset-two-factor', $teacherC))
            ->assertForbidden();

        $this->assertTrue($teacherC->fresh()->hasTwoFactorEnabled());

        $this->actingAs($admin)
            ->post(route('users.reset-two-factor', $admin))
            ->assertSessionHas('error');

        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());
    }

    public function test_api_login_enforces_two_factor_enrollment_and_verifies_codes(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin', [
            'username' => 'api.twofactor',
            'password' => 'Password@123',
        ]);

        $payload = [
            'login' => 'api.twofactor',
            'password' => 'Password@123',
            'device_name' => 'phpunit',
        ];

        $this->postJson('/api/v1/auth/login', $payload)
            ->assertStatus(403)
            ->assertJsonPath('message', 'Two-factor authentication must be enabled before using the API. Sign in through the web interface to set it up.');

        $this->assertSame(0, $admin->tokens()->count());

        $secret = Totp::generateSecret();
        app(TwoFactorService::class)->enable($admin, $secret);

        $this->postJson('/api/v1/auth/login', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('two_factor_code');

        $this->postJson('/api/v1/auth/login', array_merge($payload, [
            'two_factor_code' => 'not-a-code',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors('two_factor_code');

        $this->assertSame(0, $admin->tokens()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'auth.api_two_factor_failed')->exists());

        $twoFactorCode = Totp::currentCode($secret);

        $this->postJson('/api/v1/auth/login', array_merge($payload, [
            'two_factor_code' => $twoFactorCode,
        ]))->assertCreated()
            ->assertJsonPath('user.two_factor_enabled', true)
            ->assertJsonPath('user.two_factor_enrollment_required', false);

        $this->assertSame(1, $admin->tokens()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'auth.two_factor_passed')->exists());
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.api_login')
            ->where('description', 'like', '%two-factor%')
            ->exists());

        $this->postJson('/api/v1/auth/login', array_merge($payload, [
            'two_factor_code' => $twoFactorCode,
        ]))->assertStatus(422)
            ->assertJsonValidationErrors('two_factor_code');

        $this->assertSame(1, $admin->tokens()->count());
    }

    public function test_api_login_supports_recovery_codes_and_is_rate_limited(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'api.recovery',
            'password' => 'Password@123',
        ]);

        [, $codes] = $this->enableTwoFactor($teacher);
        $recoveryCode = $codes[0];

        $payload = [
            'login' => 'api.recovery',
            'password' => 'Password@123',
            'device_name' => 'first-device',
        ];

        $this->postJson('/api/v1/auth/login', array_merge($payload, [
            'two_factor_code' => strtolower(str_replace('-', ' ', $recoveryCode)),
        ]))->assertCreated()
            ->assertJsonPath('user.two_factor_enabled', true);

        $this->assertSame(1, $teacher->tokens()->count());
        $this->assertCount(
            TwoFactorService::RECOVERY_CODE_COUNT - 1,
            $teacher->fresh()->two_factor_recovery_codes,
        );
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_passed')
            ->where('description', 'like', '%recovery%')
            ->exists());

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/api/v1/auth/login', array_merge($payload, [
                'device_name' => 'retry-device',
                'two_factor_code' => $attempt === 0 ? $recoveryCode : 'not-a-code',
            ]))->assertStatus(422)
                ->assertJsonValidationErrors('two_factor_code');
        }

        $this->assertGreaterThanOrEqual(
            4,
            AuditLog::query()->where('action', 'auth.api_two_factor_failed')->count(),
        );

        $this->postJson('/api/v1/auth/login', array_merge($payload, [
            'device_name' => 'retry-device',
            'two_factor_code' => Totp::currentCode($teacher->fresh()->two_factor_secret),
        ]))->assertStatus(429);

        $this->assertSame(1, $teacher->tokens()->count());
    }

    public function test_non_privileged_api_login_remains_password_only_without_two_factor(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'api.teacher',
            'password' => 'Password@123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'api.teacher',
            'password' => 'Password@123',
        ])->assertCreated()
            ->assertJsonPath('user.two_factor_enabled', false)
            ->assertJsonPath('user.two_factor_enrollment_required', false);

        $this->assertSame(1, $teacher->tokens()->count());
    }

    public function test_two_factor_service_regenerates_recovery_codes_and_invalidates_old_codes(): void
    {
        $user = User::factory()->create();
        $service = app(TwoFactorService::class);
        [, $oldCodes] = $this->enableTwoFactor($user);

        $newCodes = $service->regenerateRecoveryCodes($user);
        $user->refresh();

        $this->assertCount(TwoFactorService::RECOVERY_CODE_COUNT, $newCodes);
        $this->assertSame([], array_values(array_intersect($oldCodes, $newCodes)));
        $this->assertFalse($service->verify($user, $oldCodes[0])['valid']);

        $result = $service->verify($user, $newCodes[0]);

        $this->assertTrue($result['valid']);
        $this->assertSame('recovery', $result['method']);
        $this->assertSame(TwoFactorService::RECOVERY_CODE_COUNT - 1, $result['remaining_recovery_codes']);
    }

    public function test_profile_recovery_code_regeneration_replaces_codes_and_requires_password_and_code(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'regenerate.teacher',
            'password' => 'Password@123',
        ]);

        [$secret, $oldCodes] = $this->enableTwoFactor($teacher);
        $teacher->refresh();
        $before = DB::table('users')->where('id', $teacher->id)->value('two_factor_recovery_codes');

        $this->actingAs($teacher)
            ->get(route('profile.two-factor.edit'))
            ->assertOk()
            ->assertSee('Regenerate codes');

        $this->actingAs($teacher)
            ->post(route('profile.two-factor.recovery-codes'), [
                'current_password' => 'wrong-password',
                'code' => Totp::currentCode($secret),
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertSame($before, DB::table('users')->where('id', $teacher->id)->value('two_factor_recovery_codes'));
        $this->assertFalse(AuditLog::query()
            ->whereIn('action', ['auth.two_factor_recovery_codes_regenerated', 'auth.two_factor_recovery_codes_regenerate_failed'])
            ->exists());

        $this->actingAs($teacher)
            ->post(route('profile.two-factor.recovery-codes'), [
                'current_password' => 'Password@123',
                'code' => 'not-a-code',
            ])
            ->assertSessionHasErrors('code');

        $this->assertSame($before, DB::table('users')->where('id', $teacher->id)->value('two_factor_recovery_codes'));
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_recovery_codes_regenerate_failed')
            ->where('model_id', $teacher->id)
            ->exists());

        $newCodes = null;

        $this->actingAs($teacher)
            ->post(route('profile.two-factor.recovery-codes'), [
                'current_password' => 'Password@123',
                'code' => Totp::currentCode($secret),
            ])
            ->assertRedirect(route('profile.two-factor.edit'))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Recovery codes regenerated'))
            ->assertSessionHas('recovery_codes', function ($codes) use ($oldCodes, &$newCodes) {
                $newCodes = $codes;

                return is_array($codes)
                    && count($codes) === TwoFactorService::RECOVERY_CODE_COUNT
                    && array_intersect($codes, $oldCodes) === [];
            });

        $teacher->refresh();
        $this->assertSame($secret, $teacher->two_factor_secret);
        $this->assertIsArray($newCodes);

        $service = app(TwoFactorService::class);
        $this->assertFalse($service->verify($teacher->fresh(), $oldCodes[0])['valid']);

        $result = $service->verify($teacher->fresh(), (string) $newCodes[0]);

        $this->assertTrue($result['valid']);
        $this->assertSame('recovery', $result['method']);
        $this->assertSame(TwoFactorService::RECOVERY_CODE_COUNT - 1, $result['remaining_recovery_codes']);
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_recovery_codes_regenerated')
            ->where('model_id', $teacher->id)
            ->exists());
    }

    public function test_profile_recovery_code_regeneration_rejected_when_two_factor_is_not_enabled(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'regenerate.disabled',
            'password' => 'Password@123',
        ]);

        $this->post(route('profile.two-factor.recovery-codes'), [
            'current_password' => 'Password@123',
            'code' => '123456',
        ])->assertRedirect(route('login'));

        $this->actingAs($teacher)
            ->post(route('profile.two-factor.recovery-codes'), [
                'current_password' => 'Password@123',
                'code' => '123456',
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Two-factor authentication is not enabled for this account.');

        $this->assertFalse(AuditLog::query()
            ->whereIn('action', ['auth.two_factor_recovery_codes_regenerated', 'auth.two_factor_recovery_codes_regenerate_failed'])
            ->exists());
    }

    public function test_profile_recovery_code_regeneration_is_throttled_after_five_failed_codes(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'regenerate.throttle',
            'password' => 'Password@123',
        ]);

        [$secret] = $this->enableTwoFactor($teacher);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->actingAs($teacher)
                ->post(route('profile.two-factor.recovery-codes'), [
                    'current_password' => 'Password@123',
                    'code' => 'not-a-code',
                ])
                ->assertSessionHasErrors('code');
        }

        $this->actingAs($teacher)
            ->post(route('profile.two-factor.recovery-codes'), [
                'current_password' => 'Password@123',
                'code' => Totp::currentCode($secret),
            ])
            ->assertSessionHasErrors('code');

        $this->assertStringContainsString('Too many authentication attempts', session('errors')->first('code'));
        $this->assertCount(TwoFactorService::RECOVERY_CODE_COUNT, $teacher->fresh()->two_factor_recovery_codes);
        $this->assertSame(5, AuditLog::query()
            ->where('action', 'auth.two_factor_recovery_codes_regenerate_failed')
            ->where('model_id', $teacher->id)
            ->count());
        $this->assertFalse(AuditLog::query()
            ->where('action', 'auth.two_factor_recovery_codes_regenerated')
            ->exists());
    }

    public function test_profile_recovery_code_regeneration_accepts_a_recovery_code_and_invalidates_it(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'regenerate.recovery',
            'password' => 'Password@123',
        ]);

        [$secret, $oldCodes] = $this->enableTwoFactor($teacher);
        $teacher->refresh();
        $newCodes = null;

        $this->actingAs($teacher)
            ->post(route('profile.two-factor.recovery-codes'), [
                'current_password' => 'Password@123',
                'code' => strtolower(str_replace('-', ' ', $oldCodes[0])),
            ])
            ->assertRedirect(route('profile.two-factor.edit'))
            ->assertSessionHas('recovery_codes', function ($codes) use ($oldCodes, &$newCodes) {
                $newCodes = $codes;

                return is_array($codes)
                    && count($codes) === TwoFactorService::RECOVERY_CODE_COUNT
                    && array_intersect($codes, $oldCodes) === [];
            });

        $teacher->refresh();
        $this->assertSame($secret, $teacher->two_factor_secret);
        $this->assertIsArray($newCodes);

        $service = app(TwoFactorService::class);
        $this->assertFalse($service->verify($teacher->fresh(), $oldCodes[0])['valid']);
        $this->assertFalse($service->verify($teacher->fresh(), $oldCodes[1])['valid']);
        $this->assertTrue($service->verify($teacher->fresh(), (string) $newCodes[0])['valid']);
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_recovery_codes_regenerated')
            ->where('model_id', $teacher->id)
            ->exists());
    }
}
