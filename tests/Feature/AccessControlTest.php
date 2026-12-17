<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_cannot_open_finance_pages(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher');

        $this->actingAs($teacher)->get(route('finance.invoices.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('finance.fees.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('users.index'))->assertForbidden();
    }

    public function test_finance_officer_can_open_finance_pages_but_not_platform_administration(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $finance = $this->userWithRole($school, 'finance_officer');

        $this->actingAs($finance)->get(route('finance.invoices.index'))->assertOk();
        $this->actingAs($finance)->get(route('platform.schools.index'))->assertForbidden();
    }

    public function test_school_roles_never_receive_platform_permissions(): void
    {
        $this->seedAccessControl();

        $schoolAdmin = Role::query()->where('slug', 'school_admin')->firstOrFail();

        $platformPermissions = $schoolAdmin->permissions
            ->pluck('slug')
            ->filter(fn (string $slug) => str_starts_with($slug, 'platform.'));

        $this->assertCount(0, $platformPermissions);
        $this->assertTrue($schoolAdmin->permissions->contains('slug', 'students.create'));
        $this->assertTrue($schoolAdmin->permissions->contains('slug', 'finance.verify'));
    }

    public function test_suspended_user_cannot_sign_in(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $user = $this->userWithRole($school, 'teacher', [
            'username' => 'suspended.teacher',
            'status' => 'suspended',
            'password' => 'Password@123',
        ]);

        $this->post(route('login.attempt'), [
            'login' => $user->username,
            'password' => 'Password@123',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_platform_administrator_can_sign_in_with_username(): void
    {
        $this->seedAccessControl();
        $this->platformAdmin([
            'username' => 'platform.lead',
            'password' => 'Password@123',
        ]);

        $this->post(route('login.attempt'), [
            'login' => 'platform.lead',
            'password' => 'Password@123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_first_login_forces_a_password_change_before_other_pages(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $user = $this->userWithRole($school, 'school_admin', [
            'must_change_password' => true,
        ]);

        $this->actingAs($user)
            ->get(route('students.index'))
            ->assertRedirect(route('profile.password.edit'));
    }
}
