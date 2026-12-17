<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Section;
use App\Models\Staff;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AcademicAndDirectoryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_academic_structure_crud_validations_and_guards(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $director = $this->userWithRole($school, 'academic_director');
        $principal = $this->userWithRole($school, 'principal');
        $teacher = $this->userWithRole($school, 'teacher');

        $this->actingAs($principal)->get(route('academic.index'))->assertOk();
        $this->actingAs($teacher)->get(route('academic.index'))->assertForbidden();
        $this->actingAs($principal)
            ->post(route('academic.years.store'), [
                'name' => '2030/2031',
                'start_date' => '2030-09-01',
                'end_date' => '2031-06-30',
            ])
            ->assertForbidden();

        // --- Academic years ---
        $this->actingAs($director)
            ->post(route('academic.years.store'), [
                'name' => '2025/2026',
                'start_date' => '2025-09-01',
                'end_date' => '2025-08-01',
            ])
            ->assertSessionHasErrors('end_date');

        $this->actingAs($director)
            ->post(route('academic.years.store'), [
                'name' => '2025/2026',
                'start_date' => '2025-09-01',
                'end_date' => '2026-06-30',
                'is_current' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $yearA = AcademicYear::query()->where('name', '2025/2026')->firstOrFail();
        $this->assertTrue($yearA->is_current);
        $this->assertTrue(AuditLog::query()->where('action', 'academic_year.created')->exists());

        $this->actingAs($director)
            ->post(route('academic.years.store'), [
                'name' => '2026/2027',
                'start_date' => '2026-09-01',
                'end_date' => '2027-06-30',
            ])
            ->assertRedirect();

        $yearB = AcademicYear::query()->where('name', '2026/2027')->firstOrFail();
        $this->assertFalse($yearB->is_current);
        $this->assertTrue($yearA->fresh()->is_current);

        $this->actingAs($director)
            ->post(route('academic.years.store'), [
                'name' => '2025/2026',
                'start_date' => '2025-09-01',
                'end_date' => '2026-06-30',
            ])
            ->assertSessionHasErrors('name');

        $this->actingAs($director)
            ->put(route('academic.years.update', $yearB), [
                'name' => '2026/2027 Revised',
                'start_date' => '2026-09-01',
                'end_date' => '2027-06-30',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('2026/2027 Revised', $yearB->fresh()->name);
        $this->assertTrue(AuditLog::query()->where('action', 'academic_year.updated')->exists());

        // Another school cannot update this school's year.
        $otherYear = AcademicYear::factory()->create(['school_id' => $otherSchool->id]);
        $this->actingAs($director)
            ->put(route('academic.years.update', $otherYear), [
                'name' => 'Hijacked',
                'start_date' => '2026-09-01',
                'end_date' => '2027-06-30',
            ])
            ->assertNotFound();

        // --- Terms ---
        $this->actingAs($director)
            ->post(route('academic.terms.store'), [
                'academic_year_id' => $yearA->id,
                'name' => 'Term 1',
                'sequence' => 1,
                'start_date' => '2025-12-15',
                'end_date' => '2025-09-01',
            ])
            ->assertSessionHasErrors('end_date');

        $this->actingAs($director)
            ->post(route('academic.terms.store'), [
                'academic_year_id' => $yearA->id,
                'name' => 'Term 1',
                'sequence' => 1,
                'start_date' => '2025-09-01',
                'end_date' => '2025-12-15',
                'is_current' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $term1 = AcademicTerm::query()->where('name', 'Term 1')->firstOrFail();
        $this->assertTrue($term1->is_current);

        $this->actingAs($director)
            ->post(route('academic.terms.store'), [
                'academic_year_id' => $yearA->id,
                'name' => 'Term 2',
                'sequence' => 2,
                'start_date' => '2026-01-05',
                'end_date' => '2026-06-30',
                'is_current' => 1,
            ])
            ->assertRedirect();
        $term2 = AcademicTerm::query()->where('name', 'Term 2')->firstOrFail();
        $this->assertTrue($term2->is_current);
        $this->assertFalse($term1->fresh()->is_current);

        $this->actingAs($director)
            ->put(route('academic.terms.update', $term2), [
                'name' => 'Term 2 Updated',
                'start_date' => '2026-01-05',
                'end_date' => '2026-06-30',
                'is_current' => 1,
            ])
            ->assertRedirect();
        $this->assertSame('Term 2 Updated', $term2->fresh()->name);

        // Current term cannot be deleted; non-current term can.
        $this->actingAs($director)
            ->delete(route('academic.terms.destroy', $term2))
            ->assertSessionHas('error');
        $this->assertNotNull(AcademicTerm::query()->find($term2->id));

        $this->actingAs($director)
            ->delete(route('academic.terms.destroy', $term1))
            ->assertSessionHas('success');
        $this->assertNull(AcademicTerm::query()->find($term1->id));

        // Activate year B; deleting the current year is blocked.
        $this->actingAs($director)
            ->post(route('academic.years.activate', $yearB))
            ->assertSessionHas('success');
        $this->assertTrue($yearB->fresh()->is_current);
        $this->assertFalse($yearA->fresh()->is_current);
        $this->assertTrue(AuditLog::query()->where('action', 'academic_year.activated')->exists());

        $this->actingAs($director)
            ->delete(route('academic.years.destroy', $yearB))
            ->assertSessionHas('error');
        $this->assertNotNull(AcademicYear::query()->find($yearB->id));

        // A year with terms cannot be deleted; clear terms, then archive, then delete.
        $this->actingAs($director)
            ->delete(route('academic.years.destroy', $yearA))
            ->assertSessionHas('error');
        $this->assertNotNull(AcademicYear::query()->find($yearA->id));

        $this->actingAs($director)
            ->put(route('academic.terms.update', $term2), [
                'name' => 'Term 2 Updated',
                'start_date' => '2026-01-05',
                'end_date' => '2026-06-30',
                'is_current' => 0,
            ])
            ->assertRedirect();
        $this->actingAs($director)->delete(route('academic.terms.destroy', $term2))->assertSessionHas('success');

        $this->actingAs($director)
            ->delete(route('academic.years.destroy', $yearA))
            ->assertSessionHas('success');
        $this->assertSame('archived', $yearA->fresh()->status);

        $this->actingAs($director)
            ->delete(route('academic.years.destroy', $yearA))
            ->assertSessionHas('success');
        $this->assertNull(AcademicYear::withoutGlobalScopes()->find($yearA->id));

        // Cross-school year in term creation is rejected.
        $this->actingAs($director)
            ->post(route('academic.terms.store'), [
                'academic_year_id' => $otherYear->id,
                'name' => 'Cross term',
                'sequence' => 1,
                'start_date' => '2026-09-01',
                'end_date' => '2026-12-15',
            ])
            ->assertSessionHasErrors('academic_year_id');

        // --- Grades ---
        $this->actingAs($director)
            ->post(route('academic.grades.quick'))
            ->assertSessionHas('success');
        $this->assertSame(6, GradeLevel::query()->where('school_id', $school->id)->count());
        $this->assertTrue(AuditLog::query()->where('action', 'grade.quick_setup')->exists());

        $this->actingAs($director)->post(route('academic.grades.quick'))->assertSessionHas('success');
        $this->assertSame(6, GradeLevel::query()->where('school_id', $school->id)->count());

        $this->actingAs($director)
            ->post(route('academic.grades.store'), ['name' => 'Grade 9 duplicate', 'level' => 9])
            ->assertSessionHasErrors('level');
        $this->actingAs($director)
            ->post(route('academic.grades.store'), ['name' => 'Grade 13', 'level' => 13])
            ->assertSessionHasErrors('level');
        $this->actingAs($director)
            ->post(route('academic.grades.store'), ['name' => 'Grade 6', 'level' => 6])
            ->assertSessionHasErrors('level');

        $grade7 = GradeLevel::query()->where('school_id', $school->id)->where('level', 7)->firstOrFail();
        $this->actingAs($director)
            ->put(route('academic.grades.update', $grade7), ['name' => 'Grade 7 Updated', 'level' => 7])
            ->assertSessionHas('success');
        $this->assertSame('Grade 7 Updated', $grade7->fresh()->name);

        $this->actingAs($director)
            ->put(route('academic.grades.update', $grade7), ['name' => 'Grade 6', 'level' => 6])
            ->assertSessionHasErrors('level');
        $this->assertSame(7, $grade7->fresh()->level);
        $this->assertSame('Grade 7 Updated', $grade7->fresh()->name);

        $otherGrade = GradeLevel::factory()->grade(7)->create(['school_id' => $otherSchool->id]);
        $this->actingAs($director)
            ->put(route('academic.grades.update', $otherGrade), ['name' => 'Hijacked', 'level' => 7])
            ->assertNotFound();

        // --- Classrooms, sections and subjects ---
        $this->actingAs($director)
            ->post(route('academic.classrooms.store'), ['name' => 'Lab 1', 'capacity' => 40, 'location' => 'Block A'])
            ->assertSessionHas('success');
        $classroom = Classroom::query()->where('name', 'Lab 1')->firstOrFail();
        $this->assertTrue(AuditLog::query()->where('action', 'classroom.created')->exists());

        $this->actingAs($director)
            ->post(route('academic.classrooms.store'), ['name' => 'Lab 1', 'capacity' => 20])
            ->assertSessionHasErrors('name');

        $this->actingAs($director)
            ->post(route('academic.sections.store'), [
                'grade_level_id' => $grade7->id,
                'name' => 'A',
                'capacity' => 35,
                'classroom_id' => $classroom->id,
            ])
            ->assertSessionHas('success');
        $section = Section::query()->where('grade_level_id', $grade7->id)->where('name', 'A')->firstOrFail();
        $this->assertTrue(AuditLog::query()->where('action', 'section.created')->exists());

        $this->actingAs($director)
            ->post(route('academic.sections.store'), [
                'grade_level_id' => $otherGrade->id,
                'name' => 'Cross',
            ])
            ->assertSessionHasErrors('grade_level_id');

        // Classroom in use cannot be deleted; section updates and deletes cleanly.
        $this->actingAs($director)
            ->delete(route('academic.classrooms.destroy', $classroom))
            ->assertSessionHas('error');
        $this->assertNotNull(Classroom::query()->find($classroom->id));

        $this->actingAs($director)
            ->put(route('academic.sections.update', $section), [
                'name' => 'B',
                'capacity' => 45,
                'classroom_id' => $classroom->id,
            ])
            ->assertSessionHas('success');
        $this->assertSame('B', $section->fresh()->name);
        $this->assertSame(45, (int) $section->fresh()->capacity);

        $this->actingAs($director)
            ->post(route('academic.subjects.store'), [
                'name' => 'Physics',
                'code' => 'phy',
                'grade_level_id' => $grade7->id,
                'credit' => 3,
                'max_marks' => 100,
                'pass_marks' => 150,
            ])
            ->assertSessionHasErrors('pass_marks');

        $this->actingAs($director)
            ->post(route('academic.subjects.store'), [
                'name' => 'Physics',
                'code' => 'phy',
                'grade_level_id' => $grade7->id,
                'category' => 'core',
                'credit' => 3,
                'max_marks' => 100,
                'pass_marks' => 40,
            ])
            ->assertSessionHas('success');
        $subject = Subject::query()->where('school_id', $school->id)->where('code', 'PHY')->firstOrFail();
        $this->assertSame('Physics', $subject->name);
        $this->assertTrue(AuditLog::query()->where('action', 'subject.created')->exists());

        $this->actingAs($director)
            ->post(route('academic.subjects.store'), [
                'name' => 'Physics duplicate',
                'code' => 'PHY',
                'grade_level_id' => $grade7->id,
                'max_marks' => 100,
                'pass_marks' => 40,
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($director)
            ->put(route('academic.subjects.update', $subject), [
                'name' => 'Advanced Physics',
                'code' => 'phy',
                'grade_level_id' => $grade7->id,
                'category' => 'core',
                'credit' => 3,
                'max_marks' => 100,
                'pass_marks' => 40,
                'status' => 'active',
            ])
            ->assertSessionHas('success');
        $this->assertSame('Advanced Physics', $subject->fresh()->name);
        $this->assertSame('PHY', $subject->fresh()->code);

        // Grade with sections/subjects cannot be deleted.
        $this->actingAs($director)
            ->delete(route('academic.grades.destroy', $grade7))
            ->assertSessionHas('error');
        $this->assertNotNull(GradeLevel::query()->find($grade7->id));

        $this->actingAs($director)->delete(route('academic.subjects.destroy', $subject))->assertSessionHas('success');
        $this->assertNull(Subject::query()->find($subject->id));

        $this->actingAs($director)->delete(route('academic.sections.destroy', $section))->assertSessionHas('success');
        $this->assertNull(Section::query()->find($section->id));

        $this->actingAs($director)->delete(route('academic.classrooms.destroy', $classroom))->assertSessionHas('success');
        $this->assertNull(Classroom::query()->find($classroom->id));

        $this->actingAs($director)->delete(route('academic.grades.destroy', $grade7))->assertSessionHas('success');
        $this->assertNull(GradeLevel::query()->find($grade7->id));
    }

    public function test_teacher_directory_crud_account_and_assignment_rules(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $admin = $this->userWithRole($school, 'school_admin');
        $principal = $this->userWithRole($school, 'principal');
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $this->actingAs($principal)->get(route('teachers.index'))->assertOk();
        $this->actingAs($principal)->get(route('teachers.create'))->assertForbidden();
        $this->actingAs($principal)
            ->post(route('teachers.store'), [
                'first_name' => 'Blocked',
                'last_name' => 'Teacher',
                'gender' => 'male',
                'status' => 'active',
            ])
            ->assertForbidden();

        // Validation.
        $this->actingAs($admin)
            ->post(route('teachers.store'), [
                'first_name' => '',
                'last_name' => '',
                'gender' => 'unknown',
                'status' => 'invalid',
            ])
            ->assertSessionHasErrors(['first_name', 'last_name', 'gender', 'status']);

        $this->actingAs($admin)
            ->post(route('teachers.store'), [
                'first_name' => 'Abebe',
                'middle_name' => 'Bekele',
                'last_name' => 'Kebede',
                'gender' => 'male',
                'phone' => '+251911000010',
                'email' => 'abebe.kebede@example.test',
                'qualification' => 'B.Ed',
                'specialization' => 'Mathematics',
                'status' => 'active',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $teacher = Teacher::query()->where('email', 'abebe.kebede@example.test')->firstOrFail();
        $this->assertStringStartsWith('TCH-'.strtoupper($school->code).'-', $teacher->employee_no);
        $this->assertTrue(AuditLog::query()->where('action', 'teacher.created')->exists());

        // Explicit duplicate employee number is rejected with 422.
        $this->actingAs($admin)
            ->post(route('teachers.store'), [
                'first_name' => 'Custom',
                'last_name' => 'Number',
                'gender' => 'female',
                'status' => 'active',
                'employee_no' => 'TCH-CUSTOM-01',
            ])
            ->assertRedirect();
        $this->actingAs($admin)
            ->post(route('teachers.store'), [
                'first_name' => 'Duplicate',
                'last_name' => 'Number',
                'gender' => 'male',
                'status' => 'active',
                'employee_no' => 'TCH-CUSTOM-01',
            ])
            ->assertStatus(422);

        // Listing, search and show work for view-only roles.
        $this->actingAs($principal)
            ->get(route('teachers.index', ['q' => 'Abebe']))
            ->assertOk()
            ->assertSee('Abebe')
            ->assertDontSee('TCH-CUSTOM-01');
        $this->actingAs($principal)->get(route('teachers.show', $teacher))->assertOk();

        // Update.
        $this->actingAs($admin)
            ->put(route('teachers.update', $teacher), [
                'first_name' => 'Abebe',
                'middle_name' => 'Bekele',
                'last_name' => 'Kebede Updated',
                'gender' => 'male',
                'phone' => '+251911000010',
                'email' => 'abebe.kebede@example.test',
                'status' => 'inactive',
                'employee_no' => $teacher->employee_no,
            ])
            ->assertSessionHas('success');
        $teacher->refresh();
        $this->assertSame('Kebede Updated', $teacher->last_name);
        $this->assertSame('inactive', $teacher->status);
        $this->assertTrue(AuditLog::query()->where('action', 'teacher.updated')->exists());

        $this->actingAs($admin)
            ->put(route('teachers.update', $teacher), [
                'first_name' => 'Abebe',
                'last_name' => 'Kebede Updated',
                'gender' => 'invalid',
                'status' => 'active',
                'employee_no' => $teacher->employee_no,
            ])
            ->assertSessionHasErrors('gender');

        $customTeacher = Teacher::query()->where('employee_no', 'TCH-CUSTOM-01')->firstOrFail();
        $this->actingAs($admin)
            ->put(route('teachers.update', $customTeacher), [
                'first_name' => 'Custom',
                'last_name' => 'Number',
                'gender' => 'female',
                'status' => 'active',
                'employee_no' => $teacher->employee_no,
            ])
            ->assertSessionHasErrors('employee_no');

        // --- Teaching assignments ---
        $this->actingAs($principal)
            ->post(route('teachers.assignments.store', $teacher), [
                'subject_id' => $structure['subject']->id,
                'section_id' => $structure['section']->id,
                'academic_year_id' => $structure['year']->id,
            ])
            ->assertForbidden();

        $payload = [
            'subject_id' => $structure['subject']->id,
            'section_id' => $structure['section']->id,
            'academic_year_id' => $structure['year']->id,
        ];

        $this->actingAs($admin)
            ->post(route('teachers.assignments.store', $teacher), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $assignment = TeacherAssignment::query()->where('teacher_id', $teacher->id)->firstOrFail();
        $this->assertSame($school->id, $assignment->school_id);
        $this->assertSame($structure['grade']->id, $assignment->grade_level_id);
        $this->assertTrue(AuditLog::query()->where('action', 'teacher.assignment_created')->exists());

        // Duplicate assignment is rejected.
        $this->actingAs($admin)
            ->post(route('teachers.assignments.store', $teacher), $payload)
            ->assertSessionHasErrors('section_id');
        $this->assertSame(1, TeacherAssignment::query()->where('teacher_id', $teacher->id)->count());

        // Subject from another grade level is rejected.
        $grade10 = GradeLevel::factory()->grade(10)->create(['school_id' => $school->id]);
        $subject10 = Subject::factory()->create([
            'school_id' => $school->id,
            'grade_level_id' => $grade10->id,
            'name' => 'History',
            'code' => 'HIST10',
        ]);
        $this->actingAs($admin)
            ->post(route('teachers.assignments.store', $teacher), [
                'subject_id' => $subject10->id,
                'section_id' => $structure['section']->id,
                'academic_year_id' => $structure['year']->id,
            ])
            ->assertSessionHasErrors('subject_id');

        // Cross-school assignment and removal are not possible.
        $this->actingAs($otherAdmin)
            ->post(route('teachers.assignments.store', $teacher), $payload)
            ->assertNotFound();
        $this->actingAs($otherAdmin)
            ->delete(route('teachers.assignments.destroy', $assignment))
            ->assertNotFound();

        $this->actingAs($admin)
            ->delete(route('teachers.assignments.destroy', $assignment))
            ->assertSessionHas('success');
        $this->assertNull(TeacherAssignment::query()->find($assignment->id));
        $this->assertTrue(AuditLog::query()->where('action', 'teacher.assignment_removed')->exists());

        // --- Teacher account provisioning ---
        $this->actingAs($admin)
            ->post(route('teachers.account', $teacher))
            ->assertRedirect()
            ->assertSessionHas('success');

        $teacher->refresh();
        $this->assertNotNull($teacher->user_id);
        $account = User::query()->findOrFail($teacher->user_id);
        $this->assertSame('teacher', $account->roles()->first()?->slug);
        $this->assertTrue((bool) $account->must_change_password);
        $this->assertTrue(AuditLog::query()->where('action', 'teacher.account_created')->exists());

        $this->actingAs($admin)
            ->post(route('teachers.account', $teacher))
            ->assertSessionHas('error');
        $this->assertSame(1, User::query()->whereKey($account->id)->count());
    }

    public function test_staff_directory_crud_validation_and_optional_account_provisioning(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $hr = $this->userWithRole($school, 'hr_officer');
        $principal = $this->userWithRole($school, 'principal');

        $this->actingAs($principal)->get(route('staff.index'))->assertOk();
        $this->actingAs($principal)
            ->post(route('staff.store'), [
                'first_name' => 'Blocked',
                'last_name' => 'Staff',
                'position' => 'Clerk',
                'employment_type' => 'full_time',
                'status' => 'active',
            ])
            ->assertForbidden();

        // Validation.
        $this->actingAs($hr)
            ->post(route('staff.store'), [
                'first_name' => '',
                'last_name' => '',
                'position' => '',
                'employment_type' => 'forever',
                'status' => 'unknown',
            ])
            ->assertSessionHasErrors(['first_name', 'last_name', 'position', 'employment_type', 'status']);

        // Create staff with a login account linked to the librarian role.
        $this->actingAs($hr)
            ->post(route('staff.store'), [
                'first_name' => 'Selam',
                'middle_name' => 'Tesfaye',
                'last_name' => 'Bekele',
                'gender' => 'female',
                'phone' => '+251911222333',
                'email' => 'selam.staff@example.test',
                'department' => 'Library',
                'position' => 'Librarian',
                'employment_type' => 'full_time',
                'employment_date' => '2026-09-01',
                'salary' => 8500,
                'status' => 'active',
                'create_account' => 1,
                'role_slug' => 'librarian',
            ])
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('success');

        $staff = Staff::query()->where('email', 'selam.staff@example.test')->firstOrFail();
        $this->assertSame('STF-0001', $staff->employee_no);
        $this->assertNotNull($staff->user_id);
        $account = User::query()->findOrFail($staff->user_id);
        $this->assertSame('stf-0001', $account->username);
        $this->assertTrue($account->roles()->where('school_id', $school->id)->where('roles.slug', 'librarian')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'staff.created')->exists());

        // Account requested without a role produces a warning and no account.
        $this->actingAs($hr)
            ->post(route('staff.store'), [
                'first_name' => 'Dawit',
                'last_name' => 'Alemu',
                'position' => 'Accountant',
                'employment_type' => 'contract',
                'status' => 'active',
                'employee_no' => 'STF-ACC-01',
                'create_account' => 1,
            ])
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('warning');
        $staff2 = Staff::query()->where('employee_no', 'STF-ACC-01')->firstOrFail();
        $this->assertNull($staff2->user_id);

        // Duplicate employee numbers are rejected with 422.
        $this->actingAs($hr)
            ->post(route('staff.store'), [
                'first_name' => 'Dup',
                'last_name' => 'Staff',
                'position' => 'Clerk',
                'employment_type' => 'full_time',
                'status' => 'active',
                'employee_no' => 'STF-ACC-01',
            ])
            ->assertStatus(422);

        // Update.
        $this->actingAs($hr)
            ->put(route('staff.update', $staff), [
                'first_name' => 'Selam',
                'middle_name' => 'Tesfaye',
                'last_name' => 'Bekele Updated',
                'gender' => 'female',
                'phone' => '+251911222333',
                'email' => 'selam.staff@example.test',
                'department' => 'Library',
                'position' => 'Senior Librarian',
                'employment_type' => 'part_time',
                'employment_date' => '2026-09-01',
                'salary' => 9200,
                'status' => 'inactive',
                'employee_no' => $staff->employee_no,
            ])
            ->assertSessionHas('success');
        $staff->refresh();
        $this->assertSame('Senior Librarian', $staff->position);
        $this->assertSame('inactive', $staff->status);
        $this->assertTrue(AuditLog::query()->where('action', 'staff.updated')->exists());

        $this->actingAs($hr)
            ->put(route('staff.update', $staff), [
                'first_name' => 'Selam',
                'last_name' => 'Bekele Updated',
                'position' => 'Senior Librarian',
                'employment_type' => 'part_time',
                'status' => 'inactive',
                'employee_no' => $staff2->employee_no,
            ])
            ->assertSessionHasErrors('employee_no');

        // Another school cannot update this staff record.
        $otherStaff = Staff::query()->create([
            'school_id' => $otherSchool->id,
            'employee_no' => 'STF-OTHER-01',
            'first_name' => 'Other',
            'last_name' => 'School',
            'position' => 'Clerk',
            'employment_type' => 'full_time',
            'status' => 'active',
        ]);
        $this->actingAs($hr)
            ->put(route('staff.update', $otherStaff), [
                'first_name' => 'Hijacked',
                'last_name' => 'School',
                'position' => 'Clerk',
                'employment_type' => 'full_time',
                'status' => 'active',
                'employee_no' => 'STF-OTHER-01',
            ])
            ->assertNotFound();
        $this->assertSame('Other', Staff::withoutGlobalScopes()->find($otherStaff->id)->first_name);
    }
}
