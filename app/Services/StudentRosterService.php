<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Authoritative student roster shared by the master register, attendance,
 * examinations, assessments and report-card rosters.
 */
class StudentRosterService
{
    /**
     * @var list<string>
     */
    public const ENROLLMENT_STATUSES = ['active', 'transferred', 'completed', 'withdrawn'];

    /**
     * @var list<string>
     */
    public const STUDENT_STATUSES = ['active', 'transferred', 'graduated', 'archived'];

    /**
     * @var list<string>
     */
    public const GENDERS = ['male', 'female', 'other'];

    /**
     * Resolve and validate roster filters for a school. Invalid or foreign
     * academic year, grade, section, subject and class-teacher identifiers
     * return 404 so cross-school enumeration is impossible.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function resolveFilters(array $input, int $schoolId): array
    {
        $academicYearId = $this->nullableInt($input['academic_year_id'] ?? null);
        $gradeLevelId = $this->nullableInt($input['grade_level_id'] ?? null);
        $sectionId = $this->nullableInt($input['section_id'] ?? null);
        $subjectId = $this->nullableInt($input['subject_id'] ?? null);
        $classTeacherId = $this->nullableInt($input['class_teacher_id'] ?? null);

        $year = null;
        if ($academicYearId !== null) {
            $year = AcademicYear::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->find($academicYearId);
            abort_unless($year !== null, 404);
        } else {
            $year = AcademicYear::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->orderByDesc('is_current')
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->first();
        }

        $grade = null;
        if ($gradeLevelId !== null) {
            $grade = GradeLevel::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->find($gradeLevelId);
            abort_unless($grade !== null, 404);
        }

        $section = null;
        if ($sectionId !== null) {
            $section = Section::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->with('gradeLevel')
                ->find($sectionId);
            abort_unless($section !== null, 404);
        }

        $subject = null;
        if ($subjectId !== null) {
            $subject = Subject::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->with('gradeLevel')
                ->find($subjectId);
            abort_unless($subject !== null, 404);
        }

        $classTeacher = null;
        if ($classTeacherId !== null) {
            $classTeacher = Teacher::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->find($classTeacherId);
            abort_unless($classTeacher !== null, 404);
        }

        $gender = strtolower(trim((string) ($input['gender'] ?? '')));
        if ($gender !== '' && ! in_array($gender, self::GENDERS, true)) {
            abort(404);
        }

        $enrollmentStatus = strtolower(trim((string) ($input['enrollment_status'] ?? '')));
        if ($enrollmentStatus !== '' && ! in_array($enrollmentStatus, self::ENROLLMENT_STATUSES, true)) {
            abort(404);
        }

        $studentStatus = strtolower(trim((string) ($input['student_status'] ?? '')));
        if ($studentStatus !== '' && ! in_array($studentStatus, self::STUDENT_STATUSES, true)) {
            abort(404);
        }

        return [
            'school_id' => $schoolId,
            'academic_year_id' => $year?->id,
            'academic_year' => $year,
            'grade_level_id' => $grade?->id,
            'grade_level' => $grade,
            'section_id' => $section?->id,
            'section' => $section,
            'subject_id' => $subject?->id,
            'subject' => $subject,
            'class_teacher_id' => $classTeacher?->id,
            'class_teacher' => $classTeacher,
            'gender' => $gender !== '' ? $gender : null,
            'enrollment_status' => $enrollmentStatus !== '' ? $enrollmentStatus : null,
            'student_status' => $studentStatus !== '' ? $studentStatus : null,
            'q' => trim((string) ($input['q'] ?? '')) ?: null,
        ];
    }

    /**
     * Student subquery constrained by the roster filters.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Student>
     */
    public function studentSubquery(array $filters, int $schoolId): Builder
    {
        $query = Student::withoutGlobalScopes()
            ->withTrashed()
            ->where('students.school_id', $schoolId)
            ->whereNull('students.merged_into_student_id');

        if (! empty($filters['gender'])) {
            $query->where('students.gender', $filters['gender']);
        }

        if (! empty($filters['student_status'])) {
            $query->where('students.status', $filters['student_status']);

            if ($filters['student_status'] === 'active') {
                $query->whereNull('students.deleted_at');
            }
        }

        if (! empty($filters['q'])) {
            $search = (string) $filters['q'];
            $query->where(function (Builder $builder) use ($search) {
                $builder->where('students.student_number', 'like', "%{$search}%")
                    ->orWhere('students.registration_number', 'like', "%{$search}%")
                    ->orWhere('students.first_name', 'like', "%{$search}%")
                    ->orWhere('students.middle_name', 'like', "%{$search}%")
                    ->orWhere('students.last_name', 'like', "%{$search}%")
                    ->orWhereHas('guardians', function (Builder $guardianQuery) use ($search) {
                        $guardianQuery->where('phone', 'like', "%{$search}%")
                            ->orWhere('full_name', 'like', "%{$search}%");
                    });
            });
        }

        return $query;
    }

    /**
     * Enrollment query for the authoritative roster.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<StudentEnrollment>
     */
    public function enrollmentQuery(array $filters, int $schoolId): Builder
    {
        $query = StudentEnrollment::withoutGlobalScopes()
            ->where('student_enrollments.school_id', $schoolId)
            ->when(
                ! empty($filters['academic_year_id']),
                fn (Builder $builder) => $builder->where('student_enrollments.academic_year_id', $filters['academic_year_id'])
            )
            ->when(
                ! empty($filters['grade_level_id']),
                fn (Builder $builder) => $builder->where('student_enrollments.grade_level_id', $filters['grade_level_id'])
            )
            ->when(
                ! empty($filters['section_id']),
                fn (Builder $builder) => $builder->where('student_enrollments.section_id', $filters['section_id'])
            )
            ->when(
                ! empty($filters['enrollment_status']),
                fn (Builder $builder) => $builder->where('student_enrollments.status', $filters['enrollment_status'])
            );

        if (! empty($filters['subject_id'])) {
            $subject = $filters['subject'] ?? Subject::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->find($filters['subject_id']);

            if ($subject && $subject->grade_level_id !== null) {
                $query->where('student_enrollments.grade_level_id', $subject->grade_level_id);
            }
        }

        if (! empty($filters['class_teacher_id'])) {
            $sectionIds = Section::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->where('class_teacher_id', $filters['class_teacher_id'])
                ->pluck('id');

            if ($sectionIds->isEmpty()) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('student_enrollments.section_id', $sectionIds);
            }
        }

        $query->whereIn(
            'student_enrollments.student_id',
            $this->studentSubquery($filters, $schoolId)->select('students.id')
        );

        return $query;
    }

    /**
     * Ordered enrollment query eager-loaded for roster rendering.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<StudentEnrollment>
     */
    protected function orderedEnrollmentQuery(array $filters, int $schoolId): Builder
    {
        $query = $this->enrollmentQuery($filters, $schoolId)
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->select('student_enrollments.*')
            ->orderBy('students.last_name')
            ->orderBy('students.first_name')
            ->orderBy('students.id')
            ->orderBy('student_enrollments.id');

        return $query->with([
            'student' => function ($studentQuery) use ($schoolId) {
                $studentQuery->withoutGlobalScopes()
                    ->withTrashed()
                    ->where('students.school_id', $schoolId)
                    ->with('guardians');
            },
            'gradeLevel' => fn ($gradeQuery) => $gradeQuery->withoutGlobalScopes()->where('grade_levels.school_id', $schoolId),
            'section' => fn ($sectionQuery) => $sectionQuery->withoutGlobalScopes()->where('sections.school_id', $schoolId),
            'academicYear' => fn ($yearQuery) => $yearQuery->withoutGlobalScopes()->where('academic_years.school_id', $schoolId),
        ]);
    }

    /**
     * All roster rows for exports and module consumers.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, StudentEnrollment>
     */
    public function enrollments(array $filters, int $schoolId): Collection
    {
        return $this->orderedEnrollmentQuery($filters, $schoolId)->get();
    }

    /**
     * Paginated roster rows for the master register screen.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginatedRows(array $filters, int $schoolId, int $perPage = 25): LengthAwarePaginator
    {
        return $this->orderedEnrollmentQuery($filters, $schoolId)
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (StudentEnrollment $enrollment) => $this->toRow($enrollment));
    }

    /**
     * Roster rows for exports.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(array $filters, int $schoolId): Collection
    {
        return $this->enrollments($filters, $schoolId)
            ->map(fn (StudentEnrollment $enrollment) => $this->toRow($enrollment))
            ->values();
    }

    /**
     * Active student identifiers for the selected roster.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, int>
     */
    public function studentIds(array $filters, int $schoolId): Collection
    {
        return $this->enrollmentQuery($filters, $schoolId)
            ->pluck('student_enrollments.student_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * Active students matching the selected roster filters, usable by results
     * and assessment screens that need Student models rather than enrollments.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Student>
     */
    public function activeStudentsQuery(array $filters, int $schoolId): Builder
    {
        $filters['enrollment_status'] = $filters['enrollment_status'] ?? 'active';
        $filters['student_status'] = $filters['student_status'] ?? 'active';

        return Student::withoutGlobalScopes()
            ->where('students.school_id', $schoolId)
            ->where('students.status', 'active')
            ->whereIn(
                'students.id',
                $this->enrollmentQuery($filters, $schoolId)->select('student_enrollments.student_id')
            )
            ->with(['activeEnrollment.gradeLevel', 'activeEnrollment.section']);
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(StudentEnrollment $enrollment): array
    {
        $student = $enrollment->student;
        $guardian = $student?->primaryGuardian();
        $grade = $enrollment->gradeLevel;
        $section = $enrollment->section;
        $year = $enrollment->academicYear;

        return [
            'enrollment_id' => (int) $enrollment->id,
            'student_id' => (int) ($student?->id ?? $enrollment->student_id),
            'student_number' => (string) ($student?->student_number ?? ''),
            'registration_number' => $student?->displayRegistrationNumber() ?? '',
            'registration_number_raw' => $student?->registration_number,
            'full_name' => $student?->fullName() ?? '',
            'first_name' => $student?->first_name,
            'last_name' => $student?->last_name,
            'gender' => $student?->gender,
            'gender_label' => $student?->gender ? ucfirst((string) $student->gender) : null,
            'grade' => $grade?->name,
            'section' => $section?->name,
            'roll_number' => $enrollment->roll_number,
            'guardian_name' => $guardian?->full_name,
            'guardian_telephone' => $guardian?->phone,
            'academic_status' => (string) ($student?->status ?? ''),
            'academic_status_label' => $student?->status ? ucfirst((string) $student->status) : null,
            'enrollment_status' => (string) $enrollment->status,
            'enrollment_status_label' => ucfirst((string) $enrollment->status),
            'academic_year' => $year?->name,
            'enrolled_on' => $enrollment->enrolled_on?->toDateString(),
            'left_on' => $enrollment->left_on?->toDateString(),
            'photo_path' => $student?->photo_path,
            'photo_url' => $student?->photo_path ? route('students.photo', $student) : null,
            'has_photo' => filled($student?->photo_path),
            'is_trashed' => $student?->trashed() ?? false,
        ];
    }

    /**
     * Human-readable filter summary for print and export headers.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    public function filterSummary(array $filters): array
    {
        $year = $filters['academic_year'] ?? null;
        $grade = $filters['grade_level'] ?? null;
        $section = $filters['section'] ?? null;
        $classTeacher = $filters['class_teacher'] ?? null;

        return array_filter([
            'Academic year' => $year?->name ?? 'All academic years',
            'Grade' => $grade?->name ?? null,
            'Section' => $section instanceof Section
                ? trim(($section->gradeLevel?->name ?? '').' '.$section->name)
                : null,
            'Subject' => $filters['subject']?->name ?? null,
            'Class teacher' => $classTeacher instanceof Teacher ? $classTeacher->titledName() : null,
            'Gender' => ! empty($filters['gender']) ? ucfirst((string) $filters['gender']) : null,
            'Enrollment status' => ! empty($filters['enrollment_status']) ? ucfirst((string) $filters['enrollment_status']) : null,
            'Student status' => ! empty($filters['student_status']) ? ucfirst((string) $filters['student_status']) : null,
            'Search' => $filters['q'] ?? null,
        ], fn ($value) => filled($value));
    }

    protected function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            abort(404);
        }

        return (int) $value;
    }
}
