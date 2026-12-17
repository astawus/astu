<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StudentAdmissionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admission_creates_student_enrollment_and_primary_guardian(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'ADD-01']);
        $admin = $this->userWithRole($school, 'registrar');
        $structure = $this->academicSetup($school);

        $this->actingAs($admin)
            ->post(route('students.store'), [
                'first_name' => 'Selam',
                'last_name' => 'Bekele',
                'gender' => 'female',
                'date_of_birth' => '2011-05-04',
                'academic_year_id' => $structure['year']->id,
                'grade_level_id' => $structure['grade']->id,
                'section_id' => $structure['section']->id,
                'admission_date' => now()->toDateString(),
                'guardian_name' => 'Bekele Tadesse',
                'guardian_phone' => '+251911223344',
                'guardian_relationship' => 'father',
                'guardian_verified' => '1',
            ])
            ->assertRedirect();

        $student = Student::query()->where('first_name', 'Selam')->firstOrFail();

        $this->assertSame($school->id, $student->school_id);
        $this->assertStringStartsWith('ADD-01-', $student->student_number);
        $this->assertSame('active', $student->status);

        $enrollment = StudentEnrollment::query()->where('student_id', $student->id)->firstOrFail();
        $this->assertSame($structure['section']->id, $enrollment->section_id);
        $this->assertSame('active', $enrollment->status);

        $guardian = Guardian::query()->where('phone', '+251911223344')->firstOrFail();
        $this->assertNotNull($guardian->phone_verified_at);
        $this->assertTrue($student->guardians()->where('guardian_id', $guardian->id)->wherePivot('is_primary', true)->exists());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'student.admitted',
            'school_id' => $school->id,
        ]);
    }

    public function test_admission_requires_a_guardian_phone_number(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'registrar');
        $structure = $this->academicSetup($school);

        $this->actingAs($admin)
            ->post(route('students.store'), [
                'first_name' => 'No',
                'last_name' => 'Guardian',
                'gender' => 'male',
                'academic_year_id' => $structure['year']->id,
                'grade_level_id' => $structure['grade']->id,
            ])
            ->assertSessionHasErrors(['guardian_name', 'guardian_phone', 'guardian_relationship']);

        $this->assertDatabaseMissing('students', ['last_name' => 'Guardian']);
    }

    public function test_duplicate_admission_is_flagged_until_confirmed(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'registrar');
        $structure = $this->academicSetup($school);

        $existing = Student::factory()->forSchool($school)->create([
            'first_name' => 'Hana',
            'last_name' => 'Girma',
            'date_of_birth' => '2010-02-01',
        ]);

        $payload = [
            'first_name' => 'Hana',
            'last_name' => 'Girma',
            'gender' => 'female',
            'date_of_birth' => '2010-02-01',
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'guardian_name' => 'Girma Alemu',
            'guardian_phone' => '+251911556677',
            'guardian_relationship' => 'father',
        ];

        $this->actingAs($admin)
            ->post(route('students.store'), $payload)
            ->assertSessionHas('duplicate_students');

        $this->assertSame(1, Student::query()->where('first_name', 'Hana')->count());

        $this->actingAs($admin)
            ->post(route('students.store'), [...$payload, 'confirm_duplicate' => '1'])
            ->assertRedirect();

        $this->assertSame(2, Student::query()->where('first_name', 'Hana')->count());
        $this->assertNotSame($existing->student_number, Student::query()->latest('id')->first()->student_number);
    }

    public function test_guardian_phone_can_be_verified_to_enable_absence_alerts(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'registrar');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $guardian = Guardian::factory()->create();
        $student->guardians()->attach($guardian->id, ['relationship' => 'mother', 'is_primary' => true]);

        $this->assertNull($guardian->phone_verified_at);

        $this->actingAs($admin)
            ->post(route('students.guardians.verify', [$student, $guardian]))
            ->assertRedirect();

        $this->assertNotNull($guardian->fresh()->phone_verified_at);
    }

    public function test_parent_portal_account_is_created_from_a_linked_guardian(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'registrar');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $guardian = Guardian::factory()->verified()->create(['email' => null]);
        $student->guardians()->attach($guardian->id, ['relationship' => 'father', 'is_primary' => true]);

        $this->actingAs($admin)
            ->post(route('students.guardians.account', [$student, $guardian]))
            ->assertRedirect();

        $guardian->refresh();
        $this->assertNotNull($guardian->user_id);

        $user = User::query()->findOrFail($guardian->user_id);
        $this->assertSame($school->id, $user->school_id);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->hasRole('parent'));
    }

    public function test_student_portal_account_uses_the_student_number_as_username(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'registrar');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $this->actingAs($admin)
            ->post(route('students.account', $student))
            ->assertRedirect();

        $student->refresh();
        $this->assertNotNull($student->user_id);

        $user = User::query()->findOrFail($student->user_id);
        $this->assertSame(strtolower($student->student_number), $user->username);
        $this->assertTrue($user->hasRole('student'));
    }
}
