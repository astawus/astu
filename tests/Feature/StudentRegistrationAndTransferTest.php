<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentReadmission;
use App\Models\StudentTransfer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StudentRegistrationAndTransferTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_registration_form_renders_profile_guardians_and_academic_details_with_tenant_and_permission_guards(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Addis Secondary School']);
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Mekdes',
            'middle_name' => 'Alemu',
            'last_name' => 'Tadesse',
            'student_number' => 'REG-0001',
            'gender' => 'female',
            'date_of_birth' => '2011-03-14',
            'nationality' => 'Ethiopian',
            'language' => 'am',
            'region' => 'Addis Ababa',
            'city' => 'Addis Ababa',
            'address' => 'Bole Sub-city',
            'sociodemographic' => ['living_with' => 'mother', 'household_size' => 5],
            'support_needs' => ['notes' => 'Seat near the front'],
        ]);
        $enrollment = StudentEnrollment::query()->where('student_id', $student->id)->firstOrFail();
        $enrollment->update(['roll_number' => '12', 'previous_school' => 'Sunrise Primary', 'previous_grade' => 'Grade 8', 'admission_category' => 'transfer']);

        $guardian = Guardian::factory()->create([
            'full_name' => 'Alemu Tadesse',
            'phone' => '+251911000111',
            'email' => 'alemu@example.test',
            'address' => 'Bole, Addis Ababa',
            'preferred_channel' => 'sms',
            'phone_verified_at' => now(),
        ]);
        $student->guardians()->attach($guardian->id, ['relationship' => 'father', 'is_primary' => true, 'is_emergency' => true]);

        $registrar = $this->userWithRole($school, 'registrar');
        $teacher = $this->userWithRole($school, 'teacher');
        $hrOfficer = $this->userWithRole($school, 'hr_officer');

        $this->actingAs($registrar)
            ->get(route('students.registration-form', $student))
            ->assertOk()
            ->assertSee('Student registration form')
            ->assertSee('Addis Secondary School')
            ->assertSee('Mekdes Alemu Tadesse')
            ->assertSee('REG-0001')
            ->assertSee('Bole Sub-city')
            ->assertSee('Seat near the front')
            ->assertSee('Alemu Tadesse')
            ->assertSee('+251911000111')
            ->assertSee('Sunrise Primary')
            ->assertSee('Grade 8')
            ->assertSee('Transfer')
            ->assertSee('Print');

        $this->actingAs($teacher)
            ->get(route('students.registration-form', $student))
            ->assertOk();

        $this->actingAs($hrOfficer)
            ->get(route('students.registration-form', $student))
            ->assertForbidden();

        $otherStudent = Student::factory()->forSchool($otherSchool)->create();
        $this->actingAs($registrar)
            ->get(route('students.registration-form', $otherStudent))
            ->assertNotFound();
    }

    public function test_transfer_closes_active_enrollment_suspends_account_and_records_history(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Origin Secondary']);
        $otherSchool = School::factory()->create(['name' => 'Destination Secondary']);
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Dawit',
            'last_name' => 'Hailu',
        ]);
        $enrollment = StudentEnrollment::query()->where('student_id', $student->id)->firstOrFail();
        $portalUser = $this->studentUser($school, $student);
        $registrar = $this->userWithRole($school, 'registrar');

        $this->actingAs($registrar)
            ->post(route('students.transfer', $student), [
                'transfer_date' => now()->toDateString(),
                'to_school_id' => $otherSchool->id,
                'reason' => 'Family relocated to another city',
            ])
            ->assertRedirect(route('students.show', $student))
            ->assertSessionHas('success');

        $student->refresh();
        $this->assertSame('transferred', $student->status);

        $enrollment->refresh();
        $this->assertSame('transferred', $enrollment->status);
        $this->assertSame(now()->toDateString(), $enrollment->left_on->toDateString());
        $this->assertSame('suspended', $portalUser->fresh()->status);

        $this->assertDatabaseHas('student_transfers', [
            'student_id' => $student->id,
            'from_school_id' => $school->id,
            'to_school_id' => $otherSchool->id,
            'destination_school' => null,
            'from_enrollment_id' => $enrollment->id,
            'reason' => 'Family relocated to another city',
            'created_by' => $registrar->id,
        ]);

        $this->assertTrue(AuditLog::query()
            ->where('action', 'student.transferred')
            ->where('model_id', $student->id)
            ->where('school_id', $school->id)
            ->exists());

        $this->actingAs($registrar)
            ->get(route('students.show', $student))
            ->assertOk()
            ->assertSee('Transfer history')
            ->assertSee('Destination Secondary')
            ->assertSee('Family relocated to another city');
    }

    public function test_transfer_validates_destination_reason_date_active_status_and_permissions(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $enrollment = StudentEnrollment::query()->where('student_id', $student->id)->firstOrFail();
        $registrar = $this->userWithRole($school, 'registrar');
        $teacher = $this->userWithRole($school, 'teacher');

        $this->actingAs($teacher)
            ->post(route('students.transfer', $student), [
                'transfer_date' => now()->toDateString(),
                'destination_school' => 'External Academy',
                'reason' => 'Parent request',
            ])
            ->assertForbidden();

        $this->actingAs($registrar)
            ->post(route('students.transfer', $student), [
                'transfer_date' => now()->toDateString(),
                'destination_school' => 'External Academy',
            ])
            ->assertSessionHasErrors('reason');

        $this->actingAs($registrar)
            ->post(route('students.transfer', $student), [
                'transfer_date' => now()->toDateString(),
                'to_school_id' => $school->id,
                'reason' => 'Invalid target',
            ])
            ->assertSessionHasErrors('to_school_id');

        $this->actingAs($registrar)
            ->post(route('students.transfer', $student), [
                'transfer_date' => now()->toDateString(),
                'reason' => 'Missing destination',
            ])
            ->assertSessionHasErrors('destination_school');

        $this->actingAs($registrar)
            ->post(route('students.transfer', $student), [
                'transfer_date' => now()->addDay()->toDateString(),
                'destination_school' => 'External Academy',
                'reason' => 'Future date',
            ])
            ->assertSessionHasErrors('transfer_date');

        $this->actingAs($registrar)
            ->post(route('students.transfer', $student), [
                'transfer_date' => $enrollment->enrolled_on->copy()->subDay()->toDateString(),
                'destination_school' => 'External Academy',
                'reason' => 'Before enrolment',
            ])
            ->assertSessionHasErrors('transfer_date');

        $this->assertSame(0, StudentTransfer::query()->count());
        $this->assertSame('active', $student->fresh()->status);

        // External destination (no IEMS target school) records the school name.
        $this->actingAs($registrar)
            ->post(route('students.transfer', $student), [
                'transfer_date' => now()->toDateString(),
                'destination_school' => 'External Academy',
                'reason' => 'Parent request',
            ])
            ->assertRedirect(route('students.show', $student));

        $this->assertDatabaseHas('student_transfers', [
            'student_id' => $student->id,
            'to_school_id' => null,
            'destination_school' => 'External Academy',
        ]);

        // A student who is already transferred cannot be transferred again.
        $this->actingAs($registrar)
            ->post(route('students.transfer', $student), [
                'transfer_date' => now()->toDateString(),
                'destination_school' => 'Another Academy',
                'reason' => 'Duplicate transfer',
            ])
            ->assertSessionHasErrors('transfer_date');

        $this->assertSame(1, StudentTransfer::query()->where('student_id', $student->id)->count());

        $otherStructure = $this->academicSetup($otherSchool);
        $otherStudent = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section']);
        $this->actingAs($registrar)
            ->post(route('students.transfer', $otherStudent), [
                'transfer_date' => now()->toDateString(),
                'destination_school' => 'External Academy',
                'reason' => 'Cross-tenant attempt',
            ])
            ->assertNotFound();

        $this->assertSame('active', $otherStudent->fresh()->status);
    }

    public function test_readmission_restores_active_status_account_and_records_history(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Selam',
            'last_name' => 'Getachew',
        ]);
        $portalUser = $this->studentUser($school, $student);
        $registrar = $this->userWithRole($school, 'registrar');

        $this->actingAs($registrar)
            ->post(route('students.transfer', $student), [
                'transfer_date' => now()->subDays(10)->toDateString(),
                'destination_school' => 'External Academy',
                'reason' => 'Temporary relocation',
            ])
            ->assertRedirect(route('students.show', $student));

        $this->assertSame('transferred', $student->fresh()->status);
        $this->assertSame('suspended', $portalUser->fresh()->status);

        $this->actingAs($registrar)
            ->post(route('students.enrollment.store', $student), [
                'academic_year_id' => $structure['year']->id,
                'grade_level_id' => $structure['grade']->id,
                'section_id' => $structure['section']->id,
                'enrolled_on' => now()->toDateString(),
                'admission_category' => 'regular',
                're_admission_reason' => 'Returned to complete the academic year',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Re-admission recorded and student status restored to active.');

        $student->refresh();
        $this->assertSame('active', $student->status);
        $this->assertSame('active', $portalUser->fresh()->status);
        $this->assertNotNull($student->activeEnrollment);

        $this->assertDatabaseHas('student_readmissions', [
            'school_id' => $school->id,
            'student_id' => $student->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'previous_status' => 'transferred',
            'reason' => 'Returned to complete the academic year',
            'created_by' => $registrar->id,
        ]);

        $this->assertSame(1, StudentReadmission::query()->where('student_id', $student->id)->count());
        $this->assertTrue(AuditLog::query()
            ->where('action', 'student.readmitted')
            ->where('model_id', $student->id)
            ->exists());

        $this->actingAs($registrar)
            ->get(route('students.show', $student))
            ->assertOk()
            ->assertSee('Re-admission history')
            ->assertSee('Returned to complete the academic year')
            ->assertSee('Transferred');
    }
}
