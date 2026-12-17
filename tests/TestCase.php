<?php

namespace Tests;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\Role;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Seed the permission catalogue, system roles and the platform super administrator.
     */
    protected function seedAccessControl(): void
    {
        $this->seed(AccessControlSeeder::class);
    }

    /**
     * Create a user and attach a system role scoped to the given school (or the platform).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function userWithRole(?School $school, string $roleSlug, array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'school_id' => $school?->id,
        ], $attributes));

        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
        $user->roles()->attach($role->id, ['school_id' => $school?->id]);

        return $user->fresh();
    }

    protected function platformAdmin(array $attributes = []): User
    {
        return $this->userWithRole(null, 'super_admin', $attributes);
    }

    /**
     * Create a current academic year, a grade, one section, one subject and one term.
     *
     * @return array{year: AcademicYear, grade: GradeLevel, section: Section, subject: Subject, term: AcademicTerm}
     */
    protected function academicSetup(School $school, int $gradeLevel = 9): array
    {
        $year = AcademicYear::factory()->create([
            'school_id' => $school->id,
            'is_current' => true,
            'status' => 'active',
        ]);

        $grade = GradeLevel::factory()->grade($gradeLevel)->create(['school_id' => $school->id]);
        $section = Section::factory()->forGrade($grade)->create();
        $subject = Subject::factory()->forGrade($grade)->create(['name' => 'Mathematics']);
        $term = AcademicTerm::factory()->forYear($year)->create(['is_current' => true, 'sequence' => 1]);

        return compact('year', 'grade', 'section', 'subject', 'term');
    }

    /**
     * Create an active student with an active enrollment in the given section.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function enrolledStudent(
        School $school,
        AcademicYear $year,
        GradeLevel $grade,
        ?Section $section = null,
        array $attributes = [],
    ): Student {
        $student = Student::factory()->forSchool($school)->create($attributes);

        StudentEnrollment::factory()->create([
            'student_id' => $student->id,
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section?->id,
            'status' => 'active',
            'enrolled_on' => $year->start_date->toDateString(),
        ]);

        return $student->fresh();
    }

    /**
     * Create a student portal account linked to the student record.
     */
    protected function studentUser(School $school, Student $student): User
    {
        $user = $this->userWithRole($school, 'student');

        $student->update(['user_id' => $user->id]);

        return $user;
    }
}
