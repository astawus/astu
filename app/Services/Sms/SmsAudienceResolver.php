<?php

namespace App\Services\Sms;

use App\Models\Staff;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Resolves an SMS audience and its filters into a deduplicated recipient list.
 *
 * Every query is explicitly scoped by school_id so the resolver can also be used
 * from queued jobs where no tenant context is active.
 */
class SmsAudienceResolver
{
    /**
     * @var array<string, string>
     */
    public const AUDIENCES = [
        'parents' => 'Parents / guardians',
        'teachers' => 'Teachers',
        'staff' => 'Staff',
        'students' => 'Students (portal accounts)',
    ];

    /**
     * @var array<string, mixed>
     */
    public const DEFAULT_FILTERS = [
        'grade_level_id' => null,
        'section_id' => null,
        'guardian_scope' => 'primary',
        'verified_only' => false,
        'student_status' => 'active',
        'staff_status' => 'active',
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     recipients: array<int, array{name: string, phone: string, type: string, context: string, id: int|null}>,
     *     total: int,
     *     duplicates_skipped: int,
     *     missing_phone: int,
     *     invalid_phone: int,
     *     filters: array<string, mixed>
     * }
     */
    public function resolve(int $schoolId, string $audience, array $filters = []): array
    {
        if (! array_key_exists($audience, self::AUDIENCES)) {
            throw new InvalidArgumentException("Unsupported SMS audience [{$audience}].");
        }

        $filters = $this->normaliseFilters($filters);
        $recipients = [];
        $seen = [];
        $duplicates = 0;
        $missingPhone = 0;
        $invalidPhone = 0;

        $add = function (?string $name, ?string $phone, string $type, string $context, ?int $id) use (
            &$recipients,
            &$seen,
            &$duplicates,
            &$missingPhone,
            &$invalidPhone,
        ): void {
            $phone = trim((string) $phone);

            if ($phone === '') {
                $missingPhone++;

                return;
            }

            if (! preg_match('/^\+?[0-9][0-9\s\-()]{5,28}$/', $phone)) {
                $invalidPhone++;

                return;
            }

            $key = preg_replace('/[^0-9+]/', '', $phone);

            if ($key === '') {
                $invalidPhone++;

                return;
            }

            if (isset($seen[$key])) {
                $duplicates++;

                return;
            }

            $seen[$key] = true;

            $recipients[] = [
                'name' => trim((string) $name) ?: 'Recipient',
                'phone' => $phone,
                'type' => $type,
                'context' => $context,
                'id' => $id,
            ];
        };

        match ($audience) {
            'parents' => $this->collectParents($schoolId, $filters, $add),
            'teachers' => $this->collectTeachers($schoolId, $filters, $add),
            'staff' => $this->collectStaff($schoolId, $filters, $add),
            'students' => $this->collectStudents($schoolId, $filters, $add),
        };

        return [
            'recipients' => $recipients,
            'total' => count($recipients),
            'duplicates_skipped' => $duplicates,
            'missing_phone' => $missingPhone,
            'invalid_phone' => $invalidPhone,
            'filters' => $filters,
        ];
    }

    /**
     * Normalise audience filter input into a consistent stored shape.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function normaliseFilters(array $filters): array
    {
        $filters = array_merge(self::DEFAULT_FILTERS, $filters);

        $filters['grade_level_id'] = filled($filters['grade_level_id'] ?? null)
            ? (int) $filters['grade_level_id']
            : null;
        $filters['section_id'] = filled($filters['section_id'] ?? null)
            ? (int) $filters['section_id']
            : null;
        $filters['guardian_scope'] = in_array($filters['guardian_scope'] ?? null, ['all', 'primary'], true)
            ? $filters['guardian_scope']
            : 'primary';
        $filters['verified_only'] = filter_var($filters['verified_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $filters['student_status'] = in_array($filters['student_status'] ?? null, ['active', 'all'], true)
            ? $filters['student_status']
            : 'active';
        $filters['staff_status'] = in_array($filters['staff_status'] ?? null, ['active', 'all'], true)
            ? $filters['staff_status']
            : 'active';

        return $filters;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function collectParents(int $schoolId, array $filters, callable $add): void
    {
        $query = Student::query()
            ->withoutGlobalScope('school')
            ->where('school_id', $schoolId)
            ->with([
                'guardians' => function ($relation) use ($filters) {
                    if ($filters['guardian_scope'] === 'primary') {
                        $relation->wherePivot('is_primary', true);
                    }

                    if ($filters['verified_only']) {
                        $relation->whereNotNull('guardians.phone_verified_at');
                    }

                    $relation->orderByDesc('student_guardians.is_primary');
                },
                'activeEnrollment.gradeLevel',
                'activeEnrollment.section',
            ]);

        $this->applyStudentFilters($query, $filters);

        foreach ($query->orderBy('last_name')->orderBy('first_name')->get() as $student) {
            foreach ($student->guardians as $guardian) {
                $phone = filled($guardian->phone) ? $guardian->phone : $guardian->alt_phone;
                $add(
                    $guardian->full_name,
                    $phone,
                    'parent',
                    'Parent of '.$student->fullName().$this->classSuffix($student),
                    $guardian->id,
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function collectStudents(int $schoolId, array $filters, callable $add): void
    {
        $query = Student::query()
            ->withoutGlobalScope('school')
            ->where('school_id', $schoolId)
            ->whereNotNull('user_id')
            ->with(['user', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        $this->applyStudentFilters($query, $filters);

        foreach ($query->orderBy('last_name')->orderBy('first_name')->get() as $student) {
            $add(
                $student->fullName(),
                $student->user?->phone,
                'student',
                trim($student->student_number.$this->classSuffix($student)),
                $student->id,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function collectTeachers(int $schoolId, array $filters, callable $add): void
    {
        $query = Teacher::query()
            ->withoutGlobalScopes()
            ->where('school_id', $schoolId);

        if ($filters['staff_status'] !== 'all') {
            $query->where('status', 'active');
        }

        foreach ($query->orderBy('last_name')->orderBy('first_name')->get() as $teacher) {
            $add(
                $teacher->fullName(),
                $teacher->phone,
                'teacher',
                trim(implode(' · ', array_filter([$teacher->specialization, $teacher->employee_no]))),
                $teacher->id,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function collectStaff(int $schoolId, array $filters, callable $add): void
    {
        $query = Staff::query()
            ->withoutGlobalScopes()
            ->where('school_id', $schoolId);

        if ($filters['staff_status'] !== 'all') {
            $query->where('status', 'active');
        }

        foreach ($query->orderBy('last_name')->orderBy('first_name')->get() as $staff) {
            $add(
                $staff->fullName(),
                $staff->phone,
                'staff',
                trim(implode(' · ', array_filter([$staff->position, $staff->department, $staff->employee_no]))),
                $staff->id,
            );
        }
    }

    /**
     * @param  Builder<Student>  $query
     * @param  array<string, mixed>  $filters
     */
    protected function applyStudentFilters(Builder $query, array $filters): void
    {
        if ($filters['student_status'] !== 'all') {
            $query->where('status', 'active');
        }

        $gradeId = $filters['grade_level_id'];
        $sectionId = $filters['section_id'];

        if (! $gradeId && ! $sectionId) {
            return;
        }

        $query->whereHas('enrollments', function (Builder $enrollment) use ($gradeId, $sectionId) {
            $enrollment->where('status', 'active');

            if ($gradeId) {
                $enrollment->where('grade_level_id', $gradeId);
            }

            if ($sectionId) {
                $enrollment->where('section_id', $sectionId);
            }
        });
    }

    protected function classSuffix(Student $student): string
    {
        $enrollment = $student->activeEnrollment;
        $class = trim(implode(' ', array_filter([
            $enrollment?->gradeLevel?->name,
            $enrollment?->section?->name,
        ])));

        return $class !== '' ? ' ('.$class.')' : '';
    }
}
