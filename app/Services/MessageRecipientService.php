<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MessageRecipientService
{
    /**
     * Active school users that the given user is allowed to message.
     *
     * @return Collection<int, User>
     */
    public function allowedRecipients(User $user, int $schoolId): Collection
    {
        $base = $this->baseQuery($user, $schoolId);

        if ($user->hasPermission('messages.oversight')) {
            return $base->get();
        }

        $student = Student::query()->where('user_id', $user->id)->first();

        if ($student || $user->hasRole('student')) {
            $teacherUserIds = $student
                ? $this->teacherUserIdsForStudents(collect([$student->id]))
                : collect();

            return $base->whereIn('id', $teacherUserIds->all() ?: [0])->get();
        }

        $guardian = Guardian::query()->where('user_id', $user->id)->first();

        if ($guardian || $user->hasRole('parent')) {
            $studentIds = $guardian ? $guardian->students()->pluck('students.id') : collect();
            $teacherUserIds = $this->teacherUserIdsForStudents($studentIds);

            return $base->get()->filter(function (User $candidate) use ($teacherUserIds) {
                return $teacherUserIds->contains($candidate->id)
                    || $candidate->hasPermission('messages.oversight');
            })->values();
        }

        $teacher = Teacher::query()->where('user_id', $user->id)->first();

        if ($teacher || $this->isTeachingRole($user)) {
            $authorizedStudentIds = $teacher
                ? $this->studentIdsForTeacher($teacher)
                : collect();

            $studentUserIds = $authorizedStudentIds->isEmpty()
                ? collect()
                : Student::query()
                    ->whereIn('id', $authorizedStudentIds)
                    ->whereNotNull('user_id')
                    ->pluck('user_id');

            $guardianUserIds = $authorizedStudentIds->isEmpty()
                ? collect()
                : Guardian::query()
                    ->whereIn('id', $this->guardianIdsForStudents($authorizedStudentIds))
                    ->whereNotNull('user_id')
                    ->pluck('user_id');

            $staffUserIds = $this->baseQuery($user, $schoolId)
                ->whereDoesntHave('student')
                ->whereDoesntHave('guardian')
                ->pluck('id');

            $allowedIds = $staffUserIds
                ->merge($studentUserIds)
                ->merge($guardianUserIds)
                ->push($user->id)
                ->unique()
                ->values();

            return $base->whereIn('id', $allowedIds->all())->get();
        }

        return $base->get();
    }

    /**
     * @return Builder<User>
     */
    protected function baseQuery(User $user, int $schoolId): Builder
    {
        return User::query()
            ->where('school_id', $schoolId)
            ->where('status', 'active')
            ->whereKeyNot($user->id)
            ->with('roles')
            ->orderBy('name');
    }

    protected function isTeachingRole(User $user): bool
    {
        return $user->hasRole('teacher')
            || $user->hasRole('instructor')
            || $user->hasRole('external_instructor');
    }

    /**
     * @param  Collection<int, int>  $studentIds
     * @return Collection<int, int>
     */
    protected function teacherUserIdsForStudents(Collection $studentIds): Collection
    {
        if ($studentIds->isEmpty()) {
            return collect();
        }

        $sectionIds = StudentEnrollment::query()
            ->whereIn('student_id', $studentIds)
            ->where('status', 'active')
            ->whereNotNull('section_id')
            ->pluck('section_id')
            ->unique();

        $assignmentTeacherIds = $sectionIds->isEmpty()
            ? collect()
            : TeacherAssignment::query()
                ->whereIn('section_id', $sectionIds)
                ->pluck('teacher_id');

        $classTeacherIds = $sectionIds->isEmpty()
            ? collect()
            : Section::query()
                ->whereIn('id', $sectionIds)
                ->whereNotNull('class_teacher_id')
                ->pluck('class_teacher_id');

        $courseIds = CourseEnrollment::query()
            ->whereIn('student_id', $studentIds)
            ->pluck('course_id')
            ->unique();

        $courseInstructorIds = $courseIds->isEmpty()
            ? collect()
            : Course::query()
                ->whereIn('id', $courseIds)
                ->whereNotNull('instructor_id')
                ->pluck('instructor_id');

        $teacherIds = $assignmentTeacherIds
            ->merge($classTeacherIds)
            ->merge($courseInstructorIds)
            ->filter()
            ->unique()
            ->values();

        if ($teacherIds->isEmpty()) {
            return collect();
        }

        return Teacher::query()
            ->whereIn('id', $teacherIds)
            ->where('status', 'active')
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->unique()
            ->values();
    }

    /**
     * @return Collection<int, int>
     */
    protected function studentIdsForTeacher(Teacher $teacher): Collection
    {
        $sectionIds = TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->whereNotNull('section_id')
            ->pluck('section_id')
            ->merge(
                Section::query()
                    ->where('class_teacher_id', $teacher->id)
                    ->pluck('id')
            )
            ->unique()
            ->values();

        $fromSections = $sectionIds->isEmpty()
            ? collect()
            : StudentEnrollment::query()
                ->whereIn('section_id', $sectionIds)
                ->where('status', 'active')
                ->pluck('student_id');

        $courseIds = Course::query()
            ->where('instructor_id', $teacher->id)
            ->pluck('id');

        $fromCourses = $courseIds->isEmpty()
            ? collect()
            : CourseEnrollment::query()
                ->whereIn('course_id', $courseIds)
                ->pluck('student_id');

        return $fromSections->merge($fromCourses)->unique()->values();
    }

    /**
     * @param  Collection<int, int>  $studentIds
     * @return Collection<int, int>
     */
    protected function guardianIdsForStudents(Collection $studentIds): Collection
    {
        return Guardian::query()
            ->whereHas('students', fn ($query) => $query->whereIn('students.id', $studentIds))
            ->pluck('id');
    }
}
