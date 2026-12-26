<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\EducationalIndicator;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class IndicatorsAndAccountManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_user_can_update_own_profile_details_with_audit_and_safe_fields(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $user = $this->userWithRole($school, 'teacher', [
            'name' => 'Original Name',
            'email' => 'original.teacher@example.test',
            'phone' => '+251911111111',
        ]);
        $other = $this->userWithRole($school, 'teacher', [
            'email' => 'taken.teacher@example.test',
        ]);
        $originalPassword = $user->password;

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Edit profile details')
            ->assertSee('Original Name');

        // Email must be valid and unique.
        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Updated Name',
                'email' => 'not-an-email',
                'phone' => '+251922222222',
            ])
            ->assertSessionHasErrors('email');

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Updated Name',
                'email' => $other->email,
                'phone' => '+251922222222',
            ])
            ->assertSessionHasErrors('email');

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => '',
                'email' => $user->email,
                'phone' => '+251922222222',
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame('Original Name', $user->fresh()->name);

        // A valid update keeps the user's own email allowed and ignores privileged fields.
        $usernameBefore = $user->username;
        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Updated Name',
                'email' => 'original.teacher@example.test',
                'phone' => '+251922222222',
                'username' => 'hijacked',
                'status' => 'suspended',
                'school_id' => 999999,
                'must_change_password' => false,
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('success');

        $fresh = $user->fresh();
        $this->assertSame('Updated Name', $fresh->name);
        $this->assertSame('original.teacher@example.test', $fresh->email);
        $this->assertSame('+251922222222', $fresh->phone);
        $this->assertSame($usernameBefore, $fresh->username);
        $this->assertSame('active', $fresh->status);
        $this->assertSame($school->id, $fresh->school_id);
        $this->assertSame($originalPassword, $fresh->password);

        $this->assertTrue(AuditLog::query()
            ->where('action', 'profile.updated')
            ->where('user_id', $user->id)
            ->exists());

        // Changing to another unused email works and the phone can be cleared.
        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Updated Name',
                'email' => 'updated.teacher@example.test',
                'phone' => '',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('success');

        $this->assertSame('updated.teacher@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->phone);
    }

    public function test_custom_roles_can_be_deleted_only_when_unassigned_and_non_system(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $teacher = $this->userWithRole($school, 'teacher');

        // Create a custom school role.
        $this->actingAs($admin)
            ->post(route('roles.store'), [
                'name' => 'Attendance Monitor',
                'description' => 'Reviews attendance registers',
                'permissions' => ['attendance.view', 'students.view'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $role = Role::query()->where('slug', 'attendance_monitor')->firstOrFail();
        $this->assertFalse($role->is_system);
        $this->assertSame('school', $role->scope);
        $this->assertSame(2, $role->permissions()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'role.created')->exists());

        // Teachers cannot delete roles.
        $this->actingAs($teacher)
            ->delete(route('roles.destroy', $role))
            ->assertForbidden();
        $this->assertNotNull(Role::query()->find($role->id));

        // System roles are protected.
        $systemRole = Role::query()->where('slug', 'librarian')->firstOrFail();
        $this->actingAs($admin)
            ->delete(route('roles.destroy', $systemRole))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertNotNull(Role::query()->find($systemRole->id));

        // Roles assigned to users cannot be deleted.
        $teacher->roles()->attach($role->id, ['school_id' => $school->id]);
        $this->actingAs($admin)
            ->delete(route('roles.destroy', $role))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertNotNull(Role::query()->find($role->id));

        // Once unassigned, the role and its permission links are removed.
        $teacher->roles()->detach($role->id);
        $this->actingAs($admin)
            ->delete(route('roles.destroy', $role))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertNull(Role::query()->find($role->id));
        $this->assertSame(0, \DB::table('permission_role')->where('role_id', $role->id)->count());
        $this->assertTrue(AuditLog::query()->where('action', 'role.deleted')->exists());

        // School administrators cannot delete platform-scoped custom roles.
        $platformRole = Role::query()->create([
            'name' => 'Platform Auditor',
            'slug' => 'platform_auditor',
            'scope' => 'platform',
            'description' => 'Read-only platform audit role',
            'is_system' => false,
        ]);
        $this->actingAs($admin)
            ->delete(route('roles.destroy', $platformRole))
            ->assertForbidden();
        $this->assertNotNull(Role::query()->find($platformRole->id));

        // Platform administrators may delete unassigned platform roles.
        $platformAdmin = $this->platformAdmin();
        $this->actingAs($platformAdmin)
            ->delete(route('roles.destroy', $platformRole))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertNull(Role::query()->find($platformRole->id));
    }

    public function test_educational_indicators_are_school_scoped_and_manageable(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();

        $principal = $this->userWithRole($school, 'principal');
        $viewer = $this->userWithRole($school, 'vice_principal');
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');
        $teacher = $this->userWithRole($school, 'teacher');

        // Viewers without indicators.manage can list but not create.
        $this->actingAs($viewer)->get(route('analytics.index'))->assertOk()->assertSee(route('indicators.index'), false);
        $this->actingAs($viewer)->get(route('indicators.index'))->assertOk();
        $this->actingAs($viewer)
            ->post(route('indicators.store'), [
                'code' => 'dropout_rate',
                'name' => 'Dropout rate',
                'unit' => 'percent',
                'data_quality' => 'verified',
            ])
            ->assertForbidden();
        $this->assertSame(0, EducationalIndicator::query()->count());

        // Teachers have no analytics access at all.
        $this->actingAs($teacher)->get(route('indicators.index'))->assertForbidden();

        // Validation: invalid unit, quality and missing code.
        $this->actingAs($principal)
            ->post(route('indicators.store'), [
                'code' => '',
                'name' => 'Bad indicator',
                'unit' => 'bogus',
                'data_quality' => 'unknown',
            ])
            ->assertSessionHasErrors(['code', 'unit', 'data_quality']);

        // Principal creates an indicator.
        $this->actingAs($principal)
            ->post(route('indicators.store'), [
                'code' => 'dropout_rate',
                'name' => 'Dropout rate',
                'definition' => 'Students who left during the year divided by enrolled students.',
                'numerator_label' => 'Dropouts',
                'denominator_label' => 'Enrolment',
                'calculation_method' => 'Dropouts / enrolment x 100',
                'value' => 3.25,
                'unit' => 'percent',
                'period' => '2026 Term 1',
                'data_source' => 'School register audit',
                'responsible_unit' => 'Registrar',
                'performance_threshold' => 5,
                'threshold_direction' => 'at_most',
                'data_quality' => 'estimated',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $indicator = EducationalIndicator::query()->where('code', 'dropout_rate')->firstOrFail();
        $this->assertSame($school->id, $indicator->school_id);
        $this->assertSame('3.25', (string) $indicator->value);
        $this->assertSame('estimated', $indicator->data_quality);
        $this->assertSame('Dropouts / enrolment x 100', $indicator->calculation_method);
        $this->assertSame('Registrar', $indicator->responsible_unit);
        $this->assertSame('5.00', (string) $indicator->performance_threshold);
        $this->assertSame('at_most', $indicator->threshold_direction);
        $this->assertTrue(AuditLog::query()->where('action', 'indicator.created')->exists());

        // The same code is allowed in another school, but duplicate codes within a school are rejected.
        $this->actingAs($principal)
            ->post(route('indicators.store'), [
                'code' => 'dropout_rate',
                'name' => 'Duplicate code',
                'unit' => 'percent',
                'data_quality' => 'verified',
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($otherAdmin)
            ->post(route('indicators.store'), [
                'code' => 'other_campus_dropout',
                'name' => 'Other campus dropout rate',
                'value' => 7,
                'unit' => 'percent',
                'data_quality' => 'verified',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $otherIndicator = EducationalIndicator::query()
            ->where('school_id', $otherSchool->id)
            ->where('code', 'other_campus_dropout')
            ->firstOrFail();

        // Index only shows records from the active school and supports search and quality filters.
        $this->actingAs($principal)
            ->get(route('indicators.index'))
            ->assertOk()
            ->assertSee('Dropout rate')
            ->assertDontSee('other_campus_dropout');

        $this->actingAs($principal)
            ->get(route('indicators.index', ['q' => '2026 Term 1', 'data_quality' => 'estimated']))
            ->assertOk()
            ->assertSee('Dropout rate');

        $this->actingAs($principal)
            ->get(route('indicators.index', ['data_quality' => 'verified']))
            ->assertOk()
            ->assertDontSee('Dropout rate');

        // Update: own school allowed, other school not found.
        $this->actingAs($principal)
            ->put(route('indicators.update', $indicator), [
                'code' => 'dropout_rate',
                'name' => 'Annual dropout rate',
                'value' => 2.5,
                'unit' => 'percent',
                'period' => '2026 Term 1',
                'responsible_unit' => 'Academic office',
                'performance_threshold' => 4,
                'data_quality' => 'verified',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $indicator->refresh();
        $this->assertSame('Annual dropout rate', $indicator->name);
        $this->assertSame('2.50', (string) $indicator->value);
        $this->assertSame('verified', $indicator->data_quality);
        $this->assertSame('Academic office', $indicator->responsible_unit);
        $this->assertSame('4.00', (string) $indicator->performance_threshold);
        $this->assertSame('at_most', $indicator->threshold_direction);
        $this->assertTrue(AuditLog::query()->where('action', 'indicator.updated')->exists());

        $this->actingAs($principal)
            ->put(route('indicators.update', $otherIndicator), [
                'code' => 'other_campus_dropout',
                'name' => 'Hijacked',
                'unit' => 'percent',
                'data_quality' => 'verified',
            ])
            ->assertNotFound();
        $this->assertSame('Other campus dropout rate', $otherIndicator->fresh()->name);

        $this->actingAs($principal)
            ->delete(route('indicators.destroy', $otherIndicator))
            ->assertNotFound();

        // Delete own record.
        $this->actingAs($principal)
            ->delete(route('indicators.destroy', $indicator))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertNull(EducationalIndicator::query()->find($indicator->id));
        $this->assertTrue(AuditLog::query()->where('action', 'indicator.deleted')->exists());
    }
}
