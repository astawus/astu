<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Lesson;
use App\Models\School;
use App\Models\Teacher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FeeAndCourseCrudTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_fee_types_and_structures_are_created_updated_and_deleted_with_guards(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $setup = $this->academicSetup($school);
        $otherSetup = $this->academicSetup($otherSchool);

        $officer = $this->userWithRole($school, 'finance_officer');
        $otherOfficer = $this->userWithRole($otherSchool, 'finance_officer');
        $teacher = $this->userWithRole($school, 'teacher');

        $this->actingAs($teacher)->get(route('finance.fees.index'))->assertForbidden();
        $this->actingAs($teacher)
            ->post(route('finance.fee-types.store'), [
                'name' => 'Blocked',
                'code' => 'BLK',
                'category' => 'tuition',
            ])
            ->assertForbidden();

        $this->actingAs($officer)
            ->get(route('finance.fees.index'))
            ->assertOk()
            ->assertSee('Add fee type')
            ->assertSee('Add structure');

        $this->actingAs($officer)
            ->post(route('finance.fee-types.store'), [
                'name' => 'Tuition',
                'code' => 'TUIT',
                'category' => 'tuition',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $type = FeeType::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('code', 'TUIT')
            ->firstOrFail();
        $this->assertTrue($type->is_active);
        $this->assertTrue(AuditLog::query()->where('action', 'finance.fee_type_created')->exists());

        // Duplicate codes are rejected within one school but allowed in another.
        $this->actingAs($officer)
            ->post(route('finance.fee-types.store'), [
                'name' => 'Duplicate tuition',
                'code' => 'TUIT',
                'category' => 'tuition',
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($otherOfficer)
            ->post(route('finance.fee-types.store'), [
                'name' => 'Other tuition',
                'code' => 'TUIT',
                'category' => 'tuition',
            ])
            ->assertSessionHas('success');

        $otherType = FeeType::withoutGlobalScopes()
            ->where('school_id', $otherSchool->id)
            ->where('code', 'TUIT')
            ->firstOrFail();

        $structurePayload = [
            'fee_type_id' => $type->id,
            'academic_year_id' => $setup['year']->id,
            'grade_level_id' => $setup['grade']->id,
            'name' => 'Grade 9 tuition',
            'amount' => 1500,
            'billing_period' => 'termly',
            'due_date' => now()->addMonth()->toDateString(),
        ];

        // Tenant-owned references and amounts are validated.
        $this->actingAs($officer)
            ->post(route('finance.fee-structures.store'), array_merge($structurePayload, ['fee_type_id' => $otherType->id]))
            ->assertSessionHasErrors('fee_type_id');
        $this->actingAs($officer)
            ->post(route('finance.fee-structures.store'), array_merge($structurePayload, ['academic_year_id' => $otherSetup['year']->id]))
            ->assertSessionHasErrors('academic_year_id');
        $this->actingAs($officer)
            ->post(route('finance.fee-structures.store'), array_merge($structurePayload, ['amount' => -5]))
            ->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('fee_structures', 0);

        $this->actingAs($officer)
            ->post(route('finance.fee-structures.store'), $structurePayload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $structure = FeeStructure::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->firstOrFail();
        $this->assertSame('1500.00', (string) $structure->amount);
        $this->assertSame('ETB', $structure->currency);
        $this->assertSame('termly', $structure->billing_period);
        $this->assertTrue($structure->is_active);
        $this->assertTrue(AuditLog::query()->where('action', 'finance.fee_structure_created')->exists());

        $this->actingAs($officer)
            ->post(route('finance.fee-types.store'), [
                'name' => 'Examinations',
                'code' => 'EXAM',
                'category' => 'examination',
            ])
            ->assertSessionHas('success');

        // Updating to another fee type's code is rejected.
        $this->actingAs($officer)
            ->put(route('finance.fee-types.update', $type), [
                'name' => 'Tuition & fees',
                'code' => 'EXAM',
                'category' => 'registration',
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($officer)
            ->put(route('finance.fee-types.update', $type), [
                'name' => 'Tuition & fees',
                'code' => 'TUIT',
                'category' => 'registration',
                'is_active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $freshType = FeeType::withoutGlobalScopes()->findOrFail($type->id);
        $this->assertSame('Tuition & fees', $freshType->name);
        $this->assertSame('registration', $freshType->category);
        $this->assertTrue($freshType->is_active);
        $this->assertTrue(AuditLog::query()->where('action', 'finance.fee_type_updated')->exists());

        // Another school cannot update or delete these records.
        $this->actingAs($otherOfficer)
            ->put(route('finance.fee-types.update', $type), [
                'name' => 'Hijack',
                'code' => 'TUIT',
                'category' => 'tuition',
            ])
            ->assertNotFound();
        $this->actingAs($otherOfficer)
            ->delete(route('finance.fee-types.destroy', $type))
            ->assertNotFound();
        $this->actingAs($otherOfficer)
            ->put(route('finance.fee-structures.update', $structure), [
                'fee_type_id' => $otherType->id,
                'academic_year_id' => $otherSetup['year']->id,
                'name' => 'Hijack',
                'amount' => 1,
                'billing_period' => 'once',
            ])
            ->assertNotFound();
        $this->actingAs($otherOfficer)
            ->delete(route('finance.fee-structures.destroy', $structure))
            ->assertNotFound();

        // Structure update (omitting is_active deactivates the structure).
        $this->actingAs($officer)
            ->put(route('finance.fee-structures.update', $structure), [
                'fee_type_id' => $type->id,
                'academic_year_id' => $setup['year']->id,
                'grade_level_id' => $setup['grade']->id,
                'name' => 'Grade 9 tuition (revised)',
                'amount' => 1800,
                'billing_period' => 'annual',
                'due_date' => null,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $freshStructure = FeeStructure::withoutGlobalScopes()->findOrFail($structure->id);
        $this->assertSame('Grade 9 tuition (revised)', $freshStructure->name);
        $this->assertSame('1800.00', (string) $freshStructure->amount);
        $this->assertSame('annual', $freshStructure->billing_period);
        $this->assertFalse($freshStructure->is_active);
        $this->assertTrue(AuditLog::query()->where('action', 'finance.fee_structure_updated')->exists());

        // Fee types that still have structures cannot be deleted.
        $this->actingAs($officer)
            ->delete(route('finance.fee-types.destroy', $type))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('fee_types', ['id' => $type->id]);

        // Fee structures referenced by invoices cannot be deleted.
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'fee_structure_id' => $structure->id,
            'category' => 'school_fees',
            'amount' => 1800,
            'balance' => 1800,
        ]);

        $this->actingAs($officer)
            ->delete(route('finance.fee-structures.destroy', $structure))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('fee_structures', ['id' => $structure->id]);

        Invoice::withoutGlobalScopes()->whereKey($invoice->id)->delete();

        $this->actingAs($officer)
            ->delete(route('finance.fee-structures.destroy', $structure))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->actingAs($officer)
            ->delete(route('finance.fee-types.destroy', $type))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('fee_structures', ['id' => $structure->id]);
        $this->assertDatabaseMissing('fee_types', ['id' => $type->id]);
        $this->assertDatabaseHas('fee_types', ['school_id' => $otherSchool->id, 'id' => $otherType->id]);
        $this->assertTrue(AuditLog::query()->where('action', 'finance.fee_structure_deleted')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'finance.fee_type_deleted')->exists());
    }

    public function test_course_details_can_be_edited_and_courses_deleted_only_by_admins_without_enrollments(): void
    {
        $this->seedAccessControl();
        Storage::fake('local');

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $setup = $this->academicSetup($school);

        $teacherUser = $this->userWithRole($school, 'teacher');
        $teacher = Teacher::factory()->forSchool($school)->create(['user_id' => $teacherUser->id]);
        $admin = $this->userWithRole($school, 'school_admin');
        $outsiderTeacher = $this->userWithRole($otherSchool, 'teacher');

        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $studentUser = $this->studentUser($school, $student);

        $this->actingAs($teacherUser)
            ->post(route('lms.courses.store'), [
                'title' => 'Algebra Basics',
                'code' => 'ALG-9',
                'course_type' => 'supplementary',
                'is_free' => 1,
                'price' => 0,
            ])
            ->assertRedirect();

        $course = Course::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('code', 'ALG-9')
            ->firstOrFail();
        $this->assertSame($teacher->id, $course->instructor_id);

        // Managers see the edit form on the course screen.
        $this->actingAs($teacherUser)
            ->get(route('lms.courses.show', $course))
            ->assertOk()
            ->assertSee('Edit course details')
            ->assertSee(route('lms.courses.update', $course), false);

        $this->actingAs($teacherUser)
            ->put(route('lms.courses.update', $course), [
                'title' => 'Algebra Basics',
                'code' => 'ALG-9',
                'course_type' => 'not-a-type',
            ])
            ->assertSessionHasErrors('course_type');

        $this->actingAs($teacherUser)
            ->put(route('lms.courses.update', $course), [
                'title' => 'Algebra Foundations',
                'code' => 'ALG-9',
                'course_type' => 'compulsory',
                'is_free' => 0,
                'price' => 750,
                'duration_hours' => 12,
                'description' => 'Updated description',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $course->refresh();
        $this->assertSame('Algebra Foundations', $course->title);
        $this->assertSame('compulsory', $course->course_type);
        $this->assertFalse($course->is_free);
        $this->assertSame('750.00', (string) $course->price);
        $this->assertSame('Updated description', $course->description);
        $this->assertTrue(AuditLog::query()->where('action', 'lms.course_updated')->exists());

        // Other schools and students cannot edit the course.
        $this->actingAs($outsiderTeacher)
            ->put(route('lms.courses.update', $course), [
                'title' => 'Hijacked',
                'code' => 'ALG-9',
                'course_type' => 'compulsory',
            ])
            ->assertNotFound();
        $this->actingAs($studentUser)
            ->put(route('lms.courses.update', $course), [
                'title' => 'Student edit',
                'code' => 'ALG-9',
                'course_type' => 'compulsory',
            ])
            ->assertForbidden();

        Storage::disk('local')->put('lms/lessons/guide.pdf', 'lesson content');
        $lesson = Lesson::withoutGlobalScopes()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Intro lesson',
            'lesson_type' => 'document',
            'file_path' => 'lms/lessons/guide.pdf',
            'position' => 1,
            'is_published' => true,
        ]);

        // Instructors cannot delete courses; school administrators with lms.manage can.
        $this->actingAs($teacherUser)
            ->delete(route('lms.courses.destroy', $course))
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete(route('lms.courses.destroy', $course))
            ->assertRedirect(route('lms.courses.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
        $this->assertDatabaseMissing('lessons', ['id' => $lesson->id]);
        Storage::disk('local')->assertMissing('lms/lessons/guide.pdf');
        $this->assertTrue(AuditLog::query()->where('action', 'lms.course_deleted')->exists());

        // Courses with enrolled students cannot be deleted.
        $enrolledCourse = Course::factory()->create([
            'school_id' => $school->id,
            'code' => 'GEO-9',
            'title' => 'Geography',
            'created_by' => $admin->id,
        ]);
        CourseEnrollment::factory()->create([
            'course_id' => $enrolledCourse->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->delete(route('lms.courses.destroy', $enrolledCourse))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('courses', ['id' => $enrolledCourse->id]);
    }
}
