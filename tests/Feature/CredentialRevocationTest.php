<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\School;
use App\Models\User;
use App\Services\CredentialRevocationService;
use App\Services\TwoFactorService;
use App\Support\Totp;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CredentialRevocationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function seedSessions(User $user, string ...$ids): void
    {
        foreach ($ids as $id) {
            DB::table('sessions')->insert([
                'id' => $id,
                'user_id' => $user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'phpunit',
                'payload' => base64_encode(''),
                'last_activity' => now()->getTimestamp(),
            ]);
        }
    }

    public function test_admin_password_reset_revokes_target_sessions_and_api_tokens(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $target = $this->userWithRole($school, 'teacher', [
            'username' => 'revoke.target',
            'password' => 'Password@123',
        ]);
        $other = $this->userWithRole($school, 'teacher', [
            'username' => 'revoke.other',
            'password' => 'Password@123',
        ]);

        $target->forceFill(['remember_token' => 'target-remember-token'])->save();
        $other->forceFill(['remember_token' => 'other-remember-token'])->save();
        $target->createToken('laptop');
        $target->createToken('phone');
        $other->createToken('laptop');
        $this->seedSessions($target, 'target-session-a', 'target-session-b');
        $this->seedSessions($other, 'other-session');
        $this->seedSessions($admin, 'admin-session');

        $this->actingAs($admin)
            ->post(route('users.reset-password', $target))
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'sessions and API tokens were revoked'));

        $target->refresh();
        $this->assertTrue((bool) $target->must_change_password);
        $this->assertFalse(Hash::check('Password@123', $target->password));
        $this->assertNotSame('target-remember-token', $target->remember_token);
        $this->assertSame(0, $target->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session-a']);
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session-b']);
        $this->assertDatabaseHas('sessions', ['id' => 'other-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'admin-session']);

        $other->refresh();
        $this->assertSame('other-remember-token', $other->remember_token);
        $this->assertSame(1, $other->tokens()->count());
        $this->assertTrue(AuditLog::query()
            ->where('action', 'user.password_reset')
            ->where('model_id', $target->id)
            ->where('description', 'like', '%revoked 2 session(s) and 2 API token(s)%')
            ->exists());
    }

    public function test_admin_two_factor_reset_revokes_target_sessions_and_api_tokens(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $target = $this->userWithRole($school, 'teacher', [
            'username' => 'twofactor.revoke',
            'password' => 'Password@123',
        ]);

        app(TwoFactorService::class)->enable($target, Totp::generateSecret());
        $target->forceFill(['remember_token' => 'twofactor-remember-token'])->save();
        $target->createToken('laptop');
        $this->seedSessions($target, 'twofactor-session');

        $this->actingAs($admin)
            ->post(route('users.reset-two-factor', $target))
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Existing sessions and API tokens were revoked'));

        $target->refresh();
        $this->assertFalse($target->hasTwoFactorEnabled());
        $this->assertNotSame('twofactor-remember-token', $target->remember_token);
        $this->assertSame(0, $target->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'twofactor-session']);
        $this->assertTrue(AuditLog::query()
            ->where('action', 'user.two_factor_reset')
            ->where('model_id', $target->id)
            ->where('description', 'like', '%revoked 1 session(s) and 1 API token(s)%')
            ->exists());
    }

    public function test_suspending_user_through_status_toggle_revokes_sessions_and_api_tokens(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $target = $this->userWithRole($school, 'teacher', [
            'username' => 'suspend.toggle',
        ]);

        $target->forceFill(['remember_token' => 'toggle-remember-token'])->save();
        $target->createToken('laptop');
        $this->seedSessions($target, 'toggle-session');

        $this->actingAs($admin)
            ->post(route('users.status', $target))
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Existing sessions and API tokens were revoked'));

        $target->refresh();
        $this->assertSame('suspended', $target->status);
        $this->assertNotSame('toggle-remember-token', $target->remember_token);
        $this->assertSame(0, $target->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'toggle-session']);
        $this->assertTrue(AuditLog::query()
            ->where('action', 'user.status_changed')
            ->where('model_id', $target->id)
            ->where('description', 'like', '%revoked 1 session(s) and 1 API token(s)%')
            ->exists());
    }

    public function test_updating_user_status_to_suspended_revokes_sessions_and_api_tokens(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $target = $this->userWithRole($school, 'teacher', [
            'username' => 'suspend.update',
            'email' => 'suspend.update@example.test',
        ]);

        $target->forceFill(['remember_token' => 'update-remember-token'])->save();
        $target->createToken('laptop');
        $this->seedSessions($target, 'update-session');

        $this->actingAs($admin)
            ->put(route('users.update', $target), [
                'name' => $target->name,
                'email' => $target->email,
                'phone' => $target->phone,
                'role_slug' => 'teacher',
                'status' => 'suspended',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $target->refresh();
        $this->assertSame('suspended', $target->status);
        $this->assertNotSame('update-remember-token', $target->remember_token);
        $this->assertSame(0, $target->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'update-session']);
        $this->assertTrue(AuditLog::query()
            ->where('action', 'user.updated')
            ->where('model_id', $target->id)
            ->where('description', 'like', '%updated and suspended; revoked 1 session(s) and 1 API token(s)%')
            ->exists());
    }

    public function test_administrator_cannot_suspend_own_account_through_update(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        $this->actingAs($admin)
            ->put(route('users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'phone' => $admin->phone,
                'role_slug' => 'school_admin',
                'status' => 'suspended',
            ])
            ->assertStatus(422);

        $this->assertSame('active', $admin->fresh()->status);
    }

    public function test_profile_password_change_revokes_other_sessions_and_api_tokens_but_keeps_current_session(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $user = $this->userWithRole($school, 'teacher', [
            'username' => 'password.change',
            'password' => 'Password@123',
        ]);
        $other = $this->userWithRole($school, 'teacher', [
            'username' => 'password.other',
        ]);

        $user->forceFill(['remember_token' => 'password-remember-token'])->save();
        $user->createToken('laptop');
        $user->createToken('phone');
        $this->seedSessions($user, 'password-session-a', 'password-session-b');
        $this->seedSessions($other, 'password-other-session');

        $this->actingAs($user)
            ->put(route('profile.password.update'), [
                'current_password' => 'Password@123',
                'password' => 'NewSecurePass1',
                'password_confirmation' => 'NewSecurePass1',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Other browser sessions and API tokens were revoked'));

        $this->assertAuthenticatedAs($user);

        $user->refresh();
        $this->assertFalse((bool) $user->must_change_password);
        $this->assertTrue(Hash::check('NewSecurePass1', $user->password));
        $this->assertNotSame('password-remember-token', $user->remember_token);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'password-session-a']);
        $this->assertDatabaseMissing('sessions', ['id' => 'password-session-b']);
        $this->assertDatabaseHas('sessions', ['id' => 'password-other-session']);
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.password_changed')
            ->where('model_id', $user->id)
            ->where('description', 'like', '%revoked 2 other session(s) and 2 API token(s)%')
            ->exists());
    }

    public function test_disabling_own_two_factor_revokes_api_tokens_but_keeps_browser_sessions(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'twofactor.disable',
            'password' => 'Password@123',
        ]);

        app(TwoFactorService::class)->enable($teacher, Totp::generateSecret());
        $teacher->createToken('laptop');
        $this->seedSessions($teacher, 'browser-session');

        $this->actingAs($teacher)
            ->delete(route('profile.two-factor.disable'), [
                'current_password' => 'Password@123',
            ])
            ->assertRedirect(route('profile.two-factor.edit'))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Existing API tokens were revoked'));

        $teacher->refresh();
        $this->assertFalse($teacher->hasTwoFactorEnabled());
        $this->assertSame(0, $teacher->tokens()->count());
        $this->assertDatabaseHas('sessions', ['id' => 'browser-session']);
        $this->assertTrue(AuditLog::query()
            ->where('action', 'auth.two_factor_disabled')
            ->where('model_id', $teacher->id)
            ->where('description', 'like', '%revoked 1 API token(s)%')
            ->exists());
    }

    public function test_forced_password_change_user_can_log_out(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher', [
            'username' => 'forced.logout',
            'must_change_password' => true,
        ]);

        $this->actingAs($teacher)
            ->get(route('profile.edit'))
            ->assertRedirect(route('profile.password.edit'));

        $this->actingAs($teacher)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_credential_revocation_can_keep_current_database_session(): void
    {
        $user = User::factory()->create();

        $user->forceFill(['remember_token' => 'service-remember-token'])->save();
        $user->createToken('laptop');
        $this->seedSessions($user, 'current-session', 'other-session');

        $result = app(CredentialRevocationService::class)->revokeAll($user, 'current-session');

        $this->assertSame(['sessions' => 1, 'tokens' => 1], $result);
        $this->assertDatabaseHas('sessions', ['id' => 'current-session']);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotSame('service-remember-token', $user->fresh()->remember_token);
    }
}
