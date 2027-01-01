<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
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

    public function test_admission_update_api_and_export_handle_registration_number_and_uniqueness(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'REG-01']);
        $otherSchool = School::factory()->create(['code' => 'REG-02']);
        $registrar = $this->userWithRole($school, 'registrar');
        $otherRegistrar = $this->userWithRole($otherSchool, 'registrar');
        $structure = $this->academicSetup($school);
        $otherStructure = $this->academicSetup($otherSchool);

        $admission = [
            'first_name' => 'Selam',
            'last_name' => 'Bekele',
            'gender' => 'female',
            'registration_number' => '  REG-A-001  ',
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'guardian_name' => 'Bekele Tadesse',
            'guardian_phone' => '+251911223344',
            'guardian_relationship' => 'father',
        ];

        $this->actingAs($registrar)->post(route('students.store'), $admission)->assertRedirect();

        $student = Student::query()->where('first_name', 'Selam')->firstOrFail();
        $this->assertSame('REG-A-001', $student->registration_number);
        $this->assertSame('REG-A-001', $student->displayRegistrationNumber());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'student.admitted',
            'school_id' => $school->id,
            'model_id' => $student->id,
        ]);

        // Duplicate registration numbers are rejected within a school, including soft-deleted records.
        $this->actingAs($registrar)->post(route('students.store'), [
            ...$admission,
            'first_name' => 'Duplicate',
            'date_of_birth' => '2010-01-01',
        ])->assertSessionHasErrors('registration_number');

        $this->assertSame(1, Student::query()->where('registration_number', 'REG-A-001')->count());

        $archived = Student::factory()->forSchool($school)->create(['registration_number' => 'REG-ARCHIVED']);
        $archived->delete();

        $this->actingAs($registrar)->post(route('students.store'), [
            ...$admission,
            'first_name' => 'ArchivedConflict',
            'date_of_birth' => '2010-02-02',
            'registration_number' => 'REG-ARCHIVED',
        ])->assertSessionHasErrors('registration_number');

        // Another school may reuse the registration number, and blank input is stored as null.
        $this->actingAs($otherRegistrar)->post(route('students.store'), [
            ...$admission,
            'academic_year_id' => $otherStructure['year']->id,
            'grade_level_id' => $otherStructure['grade']->id,
            'section_id' => $otherStructure['section']->id,
        ])->assertRedirect();

        $otherStudent = Student::withoutGlobalScopes()->where('school_id', $otherSchool->id)->firstOrFail();
        $this->assertSame('REG-A-001', $otherStudent->registration_number);

        $this->actingAs($registrar)->post(route('students.store'), [
            ...$admission,
            'first_name' => 'Blank',
            'date_of_birth' => '2010-03-03',
            'registration_number' => '   ',
        ])->assertRedirect();

        $blank = Student::query()->where('first_name', 'Blank')->firstOrFail();
        $this->assertNull($blank->registration_number);
        $this->assertSame($blank->student_number, $blank->displayRegistrationNumber());

        // Editing enforces uniqueness, lets a student keep their own value and clears blank input.
        $update = [
            'first_name' => 'Selam',
            'middle_name' => null,
            'last_name' => 'Bekele',
            'gender' => 'female',
            'status' => 'active',
            'registration_number' => 'REG-A-001',
        ];
        $this->actingAs($registrar)->put(route('students.update', $student), $update)->assertRedirect(route('students.show', $student));
        $this->assertSame('REG-A-001', $student->fresh()->registration_number);

        $this->actingAs($registrar)->put(route('students.update', $blank), [
            ...$update,
            'first_name' => 'Blank',
            'registration_number' => 'REG-A-001',
        ])->assertSessionHasErrors('registration_number');

        $this->actingAs($registrar)->put(route('students.update', $blank), [
            ...$update,
            'first_name' => 'Blank',
            'registration_number' => '   ',
        ])->assertRedirect(route('students.show', $blank));
        $this->assertNull($blank->fresh()->registration_number);

        $this->actingAs($registrar)
            ->get(route('students.show', $student))
            ->assertOk()
            ->assertSee('Registration number')
            ->assertSee('REG-A-001');

        $this->actingAs($registrar)
            ->get(route('students.registration-form', $student))
            ->assertOk()
            ->assertSee('Registration no.:')
            ->assertSee('REG-A-001');

        $export = $this->actingAs($registrar)->get(route('students.export'));
        $export->assertOk();
        $csv = $export->streamedContent();
        $this->assertStringContainsString('"Student ID","Registration number","First name"', $csv);
        $this->assertStringContainsString($student->student_number.',REG-A-001,Selam', $csv);
        $this->assertStringContainsString($blank->student_number.','.$blank->student_number.',Blank', $csv);

        // API search matches registration numbers and the resource exposes them.
        Sanctum::actingAs($registrar, ['api']);

        $this->getJson('/api/v1/students?q=REG-A-001')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $student->id)
            ->assertJsonPath('data.0.student_number', $student->student_number)
            ->assertJsonPath('data.0.registration_number', 'REG-A-001');

        $this->getJson('/api/v1/students/'.$student->id)
            ->assertOk()
            ->assertJsonPath('data.registration_number', 'REG-A-001');

        $this->getJson('/api/v1/students/'.$blank->id)
            ->assertOk()
            ->assertJsonPath('data.registration_number', null);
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
