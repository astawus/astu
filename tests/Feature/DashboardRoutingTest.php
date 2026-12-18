<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\School;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_administrators_are_redirected_to_the_platform_dashboard(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Horizon Academy']);

        foreach (['super_admin', 'multi_school_admin'] as $role) {
            $admin = $this->userWithRole(null, $role);

            $this->actingAs($admin)
                ->get(route('dashboard'))
                ->assertRedirect(route('platform.dashboard'));

            $this->get(route('platform.dashboard'))
                ->assertOk()
                ->assertSee('Platform overview')
                ->assertSee($school->name);
        }
    }

    public function test_school_roles_are_redirected_to_the_school_dashboard(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Rift Valley Secondary']);

        foreach (['school_admin', 'principal', 'finance_officer', 'librarian', 'ict_admin'] as $role) {
            $user = $this->userWithRole($school, $role);

            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertRedirect(route('school.dashboard'));

            $this->get(route('school.dashboard'))
                ->assertOk()
                ->assertSee($school->name);
        }
    }

    public function test_teaching_roles_are_redirected_to_the_teacher_dashboard(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();

        foreach (['teacher', 'instructor', 'external_instructor'] as $role) {
            $user = $this->userWithRole($school, $role);

            Teacher::factory()->forSchool($school)->create([
                'user_id' => $user->id,
                'first_name' => 'Selam',
                'middle_name' => null,
                'last_name' => 'Bekele',
            ]);

            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertRedirect(route('teacher.dashboard'));

            $this->get(route('teacher.dashboard'))
                ->assertOk()
                ->assertSee('Welcome, Selam Bekele')
                ->assertSee('Teaching assignments');
        }
    }

    public function test_student_is_redirected_to_the_student_dashboard(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $user = $this->userWithRole($school, 'student');

        Student::factory()->forSchool($school)->create([
            'user_id' => $user->id,
            'first_name' => 'Meron',
            'last_name' => 'Kebede',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('student.dashboard'));

        $this->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Hello, Meron')
            ->assertSee('My dashboard');
    }

    public function test_parent_is_redirected_to_the_parent_dashboard(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $user = $this->userWithRole($school, 'parent');

        Guardian::factory()->create([
            'user_id' => $user->id,
            'full_name' => 'Abebe Tadesse',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('parent.dashboard'));

        $this->get(route('parent.dashboard'))
            ->assertOk()
            ->assertSee('Hello, Abebe Tadesse')
            ->assertSee('Parent dashboard');
    }
}
