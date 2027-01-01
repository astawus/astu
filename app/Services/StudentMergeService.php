<?php

namespace App\Services;

use App\Models\Student;
use App\Models\StudentMerge;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class StudentMergeService
{
    /**
     * Tables that store student_id records and how conflicts are detected.
     *
     * When a unique or same-year record already exists on the target, the
     * target record is kept and the source record remains attached to the
     * archived duplicate so no history is deleted.
     *
     * @var array<string, array{label: string, unique: string|null}>
     */
    public const RELATED_TABLES = [
        'student_enrollments' => ['label' => 'Enrolments', 'unique' => 'academic_year_id'],
        'attendance_records' => ['label' => 'Attendance records', 'unique' => 'attendance_session_id'],
        'exam_marks' => ['label' => 'Exam marks', 'unique' => 'exam_id'],
        'student_responses' => ['label' => 'Online exam responses', 'unique' => 'exam_question_id'],
        'exam_mark_corrections' => ['label' => 'Exam mark corrections', 'unique' => null],
        'promotion_records' => ['label' => 'Promotion records', 'unique' => 'academic_year_id'],
        'certificates' => ['label' => 'Certificates', 'unique' => null],
        'course_enrollments' => ['label' => 'Course enrolments', 'unique' => 'course_id'],
        'lesson_progress' => ['label' => 'Lesson progress records', 'unique' => 'lesson_id'],
        'assignment_submissions' => ['label' => 'Assignment submissions', 'unique' => 'assignment_id'],
        'quiz_attempts' => ['label' => 'Quiz attempts', 'unique' => null],
        'lms_package_attempts' => ['label' => 'LMS package attempts', 'unique' => 'lms_package_id'],
        'course_certificates' => ['label' => 'Course certificates', 'unique' => 'course_id'],
        'invoices' => ['label' => 'Invoices', 'unique' => null],
        'payments' => ['label' => 'Payments', 'unique' => null],
        'fee_exemptions' => ['label' => 'Fee exemptions', 'unique' => null],
        'scholarships' => ['label' => 'Scholarships', 'unique' => null],
        'finance_adjustments' => ['label' => 'Finance adjustments', 'unique' => null],
        'library_loans' => ['label' => 'Library loans', 'unique' => null],
        'student_transfers' => ['label' => 'Transfer history', 'unique' => null],
        'student_readmissions' => ['label' => 'Re-admission history', 'unique' => null],
        'pdf_exports' => ['label' => 'PDF export records', 'unique' => null],
        'predictions' => ['label' => 'Analytics predictions', 'unique' => null],
    ];

    /**
     * @var array<string, string>
     */
    public const PROFILE_FIELDS = [
        'middle_name' => 'Middle name',
        'date_of_birth' => 'Date of birth',
        'photo_path' => 'Photograph',
        'nationality' => 'Nationality',
        'national_id' => 'National ID',
        'language' => 'Language',
        'region' => 'Region',
        'zone' => 'Zone',
        'woreda' => 'Woreda',
        'city' => 'City',
        'address' => 'Address',
        'admission_date' => 'Admission date',
        'sociodemographic' => 'Sociodemographic details',
        'support_needs' => 'Support needs',
    ];

    /**
     * Find candidate duplicate pairs in a school using identity signals.
     *
     * @return list<array{students: array{0: Student, 1: Student}, reasons: list<string>, pair_key: string}>
     */
    public function candidatePairs(int $schoolId, ?int $focusStudentId = null, int $limit = 100): array
    {
        $students = Student::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->whereNull('deleted_at')
            ->whereNull('merged_into_student_id')
            ->with(['guardians', 'activeEnrollment.gradeLevel', 'activeEnrollment.section'])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get();

        $byId = $students->keyBy('id');
        $buckets = [];

        $add = function (string $signal, string $key, int $studentId, string $reason) use (&$buckets): void {
            if ($key === '') {
                return;
            }
            $bucketKey = $signal.'|'.$key;
            if (! isset($buckets[$bucketKey])) {
                $buckets[$bucketKey] = ['reason' => $reason, 'ids' => []];
            }
            $buckets[$bucketKey]['ids'][$studentId] = true;
        };

        foreach ($students as $student) {
            $lastFirst = $this->normalizedFirstLastName($student);
            $dob = $student->date_of_birth?->toDateString();
            if ($lastFirst !== '' && $dob) {
                $add('name_dob', $lastFirst.'|'.$dob, $student->id, 'Same name and date of birth');
            }

            $nationalId = mb_strtolower(trim((string) $student->national_id));
            if ($nationalId !== '') {
                $add('national_id', $nationalId, $student->id, 'Same national ID');
            }

            $registration = mb_strtolower(trim((string) $student->registration_number));
            if ($registration !== '') {
                $add('registration_number', $registration, $student->id, 'Same registration number');
            }

            foreach ($student->guardians as $guardian) {
                $add('guardian_id', (string) $guardian->id, $student->id, 'Linked to the same guardian record');
                foreach ([$guardian->phone, $guardian->alt_phone] as $phone) {
                    $normalized = $this->normalizedPhone($phone);
                    if ($normalized !== '') {
                        $add('guardian_phone', $normalized, $student->id, 'Shared guardian phone number');
                    }
                }
            }
        }

        $pairs = [];

        foreach ($buckets as $bucket) {
            $ids = array_keys($bucket['ids']);
            sort($ids);
            $count = count($ids);
            if ($count < 2) {
                continue;
            }

            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $firstId = (int) $ids[$i];
                    $secondId = (int) $ids[$j];
                    $pairKey = $firstId.'-'.$secondId;
                    if (! isset($pairs[$pairKey])) {
                        $pairs[$pairKey] = [
                            'pair_key' => $pairKey,
                            'first_id' => $firstId,
                            'second_id' => $secondId,
                            'reasons' => [],
                        ];
                    }
                    $pairs[$pairKey]['reasons'][$bucket['reason']] = true;
                }
            }
        }

        $result = [];

        foreach ($pairs as $pair) {
            if ($focusStudentId !== null && $pair['first_id'] !== $focusStudentId && $pair['second_id'] !== $focusStudentId) {
                continue;
            }
            $first = $byId->get($pair['first_id']);
            $second = $byId->get($pair['second_id']);
            if (! $first || ! $second) {
                continue;
            }
            $result[] = [
                'pair_key' => $pair['pair_key'],
                'students' => [$first, $second],
                'reasons' => array_keys($pair['reasons']),
            ];
        }

        usort($result, function (array $a, array $b): int {
            $reasonCompare = count($b['reasons']) <=> count($a['reasons']);
            if ($reasonCompare !== 0) {
                return $reasonCompare;
            }

            return strcmp($a['students'][0]->fullName(), $b['students'][0]->fullName());
        });

        return array_slice($result, 0, $limit);
    }

    /**
     * Human-readable identity signals shared by two students.
     *
     * @return list<string>
     */
    public function sharedSignals(Student $source, Student $target): array
    {
        $source->loadMissing('guardians');
        $target->loadMissing('guardians');

        $signals = [];
        $sourceFull = $this->normalizedFullName($source);
        $targetFull = $this->normalizedFullName($target);
        $sourceFirstLast = $this->normalizedFirstLastName($source);
        $targetFirstLast = $this->normalizedFirstLastName($target);
        $sourceDob = $source->date_of_birth?->toDateString();
        $targetDob = $target->date_of_birth?->toDateString();
        $sameDob = $sourceDob !== null && $sourceDob === $targetDob;

        if ($sourceFull !== '' && $sourceFull === $targetFull && $sameDob) {
            $signals[] = 'Same full name and date of birth';
        } elseif ($sourceFirstLast !== '' && $sourceFirstLast === $targetFirstLast && $sameDob) {
            $signals[] = 'Same first and last name and date of birth';
        } elseif ($sourceFull !== '' && $sourceFull === $targetFull) {
            $signals[] = 'Same full name (date of birth differs or is missing)';
        }

        $sourceNationalId = mb_strtolower(trim((string) $source->national_id));
        if ($sourceNationalId !== '' && $sourceNationalId === mb_strtolower(trim((string) $target->national_id))) {
            $signals[] = 'Same national ID';
        }

        $sourceRegistration = mb_strtolower(trim((string) $source->registration_number));
        if ($sourceRegistration !== '' && $sourceRegistration === mb_strtolower(trim((string) $target->registration_number))) {
            $signals[] = 'Same registration number';
        }

        $sourceGuardianIds = $source->guardians->pluck('id')->all();
        $targetGuardianIds = $target->guardians->pluck('id')->all();
        if (array_intersect($sourceGuardianIds, $targetGuardianIds) !== []) {
            $signals[] = 'Linked to the same guardian record';
        }

        $sourcePhones = $source->guardians
            ->flatMap(fn ($guardian) => [$this->normalizedPhone($guardian->phone), $this->normalizedPhone($guardian->alt_phone)])
            ->filter()
            ->unique()
            ->all();
        $targetPhones = $target->guardians
            ->flatMap(fn ($guardian) => [$this->normalizedPhone($guardian->phone), $this->normalizedPhone($guardian->alt_phone)])
            ->filter()
            ->unique()
            ->all();
        if (array_intersect($sourcePhones, $targetPhones) !== []) {
            $signals[] = 'Shared guardian phone number';
        }

        return array_values(array_unique($signals));
    }

    /**
     * Build a non-mutating preview of a controlled merge.
     *
     * @return array<string, mixed>
     */
    public function preview(Student $source, Student $target, int $schoolId): array
    {
        $source->loadMissing('guardians');
        $target->loadMissing('guardians');
        $this->assertMergeable($source, $target, $schoolId);

        $profileFill = $this->profileFill($source, $target);
        $rows = [];
        $totalMove = 0;
        $totalConflicts = 0;

        foreach (self::RELATED_TABLES as $table => $config) {
            $total = DB::table($table)->where('student_id', $source->id)->count();
            if ($total === 0) {
                continue;
            }

            $conflicts = $config['unique'] !== null
                ? $this->countConflicts($table, $config['unique'], $source->id, $target->id)
                : 0;
            $moved = $total - $conflicts;
            $totalMove += $moved;
            $totalConflicts += $conflicts;

            $rows[] = [
                'table' => $table,
                'label' => $config['label'],
                'total' => $total,
                'move' => $moved,
                'conflicts' => $conflicts,
                'unique_key' => $config['unique'],
            ];
        }

        $sourceGuardianIds = $source->guardians->pluck('id')->all();
        $targetGuardianIds = $target->guardians->pluck('id')->all();
        $overlap = count(array_intersect($sourceGuardianIds, $targetGuardianIds));
        $guardianTotal = count($sourceGuardianIds);
        $guardians = [
            'total' => $guardianTotal,
            'attach' => $guardianTotal - $overlap,
            'merge_links' => $overlap,
        ];

        $portal = $this->portalPlan($source, $target);

        return [
            'signals' => $this->sharedSignals($source, $target),
            'rows' => $rows,
            'totals' => [
                'move' => $totalMove,
                'conflicts' => $totalConflicts,
            ],
            'guardians' => $guardians,
            'portal' => $portal,
            'profile_fill' => $this->profileFillRows($profileFill),
        ];
    }

    /**
     * Merge a duplicate (source) student into the surviving (target) student.
     */
    public function merge(Student $source, Student $target, int $schoolId, ?string $reason = null): StudentMerge
    {
        return DB::transaction(function () use ($source, $target, $schoolId, $reason): StudentMerge {
            $lockedSource = Student::withoutGlobalScopes()
                ->whereKey($source->id)
                ->lockForUpdate()
                ->first();
            $lockedTarget = Student::withoutGlobalScopes()
                ->whereKey($target->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedSource || ! $lockedTarget) {
                throw new \RuntimeException('One of the selected student records no longer exists.');
            }

            $lockedSource->load('guardians');
            $lockedTarget->load('guardians');
            $this->assertMergeable($lockedSource, $lockedTarget, $schoolId);

            $sourceSnapshot = $this->snapshot($lockedSource);
            $targetBefore = $this->snapshot($lockedTarget);
            $profileFill = $this->profileFill($lockedSource, $lockedTarget);
            $recordCounts = [];
            $conflicts = [];

            $guardianCounts = $this->mergeGuardians($lockedSource, $lockedTarget);
            $recordCounts['student_guardians'] = [
                'label' => 'Guardian links',
                'moved' => $guardianCounts['attached'],
                'preserved_conflicts' => 0,
                'merged' => $guardianCounts['merged'],
            ];

            $portal = $this->applyPortalPlan($lockedSource, $lockedTarget);
            if ($portal['action'] === 'source_suspended') {
                $conflicts['portal_account'] = [
                    'label' => 'Duplicate portal account',
                    'count' => 1,
                    'action' => 'The source student portal account was suspended; the target account was kept.',
                ];
            }

            foreach (self::RELATED_TABLES as $table => $config) {
                $moved = 0;
                $preserved = 0;

                if ($config['unique'] === null) {
                    $moved = DB::table($table)
                        ->where('student_id', $lockedSource->id)
                        ->update(['student_id' => $lockedTarget->id]);
                } else {
                    $column = $config['unique'];
                    $rows = DB::table($table)
                        ->where('student_id', $lockedSource->id)
                        ->get(['id', $column]);

                    foreach ($rows as $row) {
                        $exists = DB::table($table)
                            ->where('student_id', $lockedTarget->id)
                            ->where($column, $row->{$column})
                            ->exists();

                        if ($exists) {
                            $preserved++;
                            $conflicts[$table] = [
                                'label' => $config['label'],
                                'count' => ($conflicts[$table]['count'] ?? 0) + 1,
                                'action' => 'Existing target record was kept; duplicate source record remains on the archived record.',
                            ];

                            continue;
                        }

                        DB::table($table)
                            ->where('id', $row->id)
                            ->update(['student_id' => $lockedTarget->id]);
                        $moved++;
                    }
                }

                if ($moved > 0 || $preserved > 0) {
                    $recordCounts[$table] = [
                        'label' => $config['label'],
                        'moved' => $moved,
                        'preserved_conflicts' => $preserved,
                    ];
                }
            }

            $targetAttributes = $profileFill;
            if ($portal['action'] === 'moved' && ! empty($portal['user_id'])) {
                $lockedSource->user_id = null;
                $lockedSource->save();
                $targetAttributes['user_id'] = $portal['user_id'];
            }

            if ($targetAttributes !== []) {
                $lockedTarget->fill($targetAttributes);
                $lockedTarget->save();
            }

            $lockedSource->merged_into_student_id = $lockedTarget->id;
            $lockedSource->save();
            $lockedSource->delete();

            $merge = StudentMerge::query()->create([
                'school_id' => $schoolId,
                'source_student_id' => $lockedSource->id,
                'target_student_id' => $lockedTarget->id,
                'source_snapshot' => $sourceSnapshot,
                'target_snapshot_before' => $targetBefore,
                'moved_fields' => $profileFill === [] ? null : $profileFill,
                'record_counts' => $recordCounts,
                'conflicts' => $conflicts === [] ? null : $conflicts,
                'reason' => filled($reason) ? trim((string) $reason) : null,
                'merged_by' => auth()->id(),
                'merged_at' => now(),
            ]);

            $movedRecords = array_sum(array_map(fn (array $row): int => (int) $row['moved'], $recordCounts));
            $preservedRecords = array_sum(array_map(fn (array $row): int => (int) $row['preserved_conflicts'], $recordCounts));

            Audit::log(
                'student.merged',
                $lockedTarget,
                "Duplicate student {$lockedSource->student_number} merged into {$lockedTarget->student_number}",
                [
                    'source_student_id' => $lockedSource->id,
                    'source_student_number' => $lockedSource->student_number,
                    'source_snapshot' => $sourceSnapshot,
                ],
                [
                    'merge_id' => $merge->id,
                    'target_student_id' => $lockedTarget->id,
                    'moved_records' => $movedRecords,
                    'preserved_conflicts' => $preservedRecords,
                    'profile_fields_filled' => array_keys($profileFill),
                    'portal' => $portal,
                    'reason' => $merge->reason,
                ],
                $schoolId
            );

            return $merge->fresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(Student $student): array
    {
        $student->loadMissing('guardians');

        return [
            'attributes' => $student->attributesToArray(),
            'guardians' => $student->guardians->map(fn ($guardian): array => [
                'id' => $guardian->id,
                'full_name' => $guardian->full_name,
                'phone' => $guardian->phone,
                'alt_phone' => $guardian->alt_phone,
                'relationship' => $guardian->pivot?->relationship,
                'is_primary' => (bool) ($guardian->pivot?->is_primary ?? false),
                'is_emergency' => (bool) ($guardian->pivot?->is_emergency ?? false),
            ])->values()->all(),
            'trashed' => $student->trashed(),
        ];
    }

    public function assertMergeable(Student $source, Student $target, int $schoolId): void
    {
        if ((int) $source->id === (int) $target->id) {
            throw new \RuntimeException('A student record cannot be merged into itself.');
        }

        if ((int) $source->school_id !== $schoolId || (int) $target->school_id !== $schoolId) {
            throw new \RuntimeException('Both student records must belong to the current school.');
        }

        if ($source->trashed() || $target->trashed()) {
            throw new \RuntimeException('Archived or previously merged student records cannot be merged.');
        }

        if ($source->merged_into_student_id !== null || $target->merged_into_student_id !== null) {
            throw new \RuntimeException('One of the selected student records has already been merged.');
        }
    }

    /**
     * Target profile fields that are blank and can be filled from the source.
     *
     * @return array<string, mixed>
     */
    protected function profileFill(Student $source, Student $target): array
    {
        $fill = [];

        foreach (array_keys(self::PROFILE_FIELDS) as $field) {
            if (in_array($field, ['sociodemographic', 'support_needs'], true)) {
                continue;
            }

            $sourceValue = $source->getAttribute($field);
            $targetValue = $target->getAttribute($field);

            if (blank($targetValue) && filled($sourceValue)) {
                $fill[$field] = $sourceValue;
            }
        }

        foreach (['sociodemographic', 'support_needs'] as $field) {
            $sourceArray = is_array($source->{$field}) ? $source->{$field} : [];
            $targetArray = is_array($target->{$field}) ? $target->{$field} : [];
            $merged = $targetArray;

            foreach ($sourceArray as $key => $value) {
                if (! array_key_exists($key, $merged) || blank($merged[$key])) {
                    $merged[$key] = $value;
                }
            }

            if ($merged !== [] && $merged != $targetArray) {
                $fill[$field] = $merged;
            }
        }

        return $fill;
    }

    /**
     * @param  array<string, mixed>  $profileFill
     * @return list<array{field: string, label: string, value: string}>
     */
    protected function profileFillRows(array $profileFill): array
    {
        $rows = [];

        foreach ($profileFill as $field => $value) {
            if ($field === 'photo_path') {
                $display = 'Photograph on file';
            } elseif ($value instanceof CarbonInterface) {
                $display = $value->format('d M Y');
            } elseif (is_array($value)) {
                $display = (string) json_encode($value, JSON_UNESCAPED_UNICODE);
            } else {
                $display = (string) $value;
            }

            $rows[] = [
                'field' => $field,
                'label' => self::PROFILE_FIELDS[$field] ?? $field,
                'value' => $display,
            ];
        }

        return $rows;
    }

    /**
     * @return array{action: string, source_username: string|null, target_username: string|null, user_id: int|null, message: string}
     */
    protected function portalPlan(Student $source, Student $target): array
    {
        $sourceUser = $source->user_id ? User::query()->withoutGlobalScopes()->find($source->user_id) : null;
        $targetUser = $target->user_id ? User::query()->withoutGlobalScopes()->find($target->user_id) : null;

        if ($source->user_id === null || $sourceUser === null) {
            return [
                'action' => 'none',
                'source_username' => null,
                'target_username' => $targetUser?->username,
                'user_id' => null,
                'message' => 'No source portal account to transfer.',
            ];
        }

        if ($target->user_id === null) {
            return [
                'action' => 'move',
                'source_username' => $sourceUser->username,
                'target_username' => null,
                'user_id' => $sourceUser->id,
                'message' => "The source student portal account ({$sourceUser->username}) will be moved to the surviving record.",
            ];
        }

        return [
            'action' => 'source_suspended',
            'source_username' => $sourceUser->username,
            'target_username' => $targetUser?->username,
            'user_id' => $sourceUser->id,
            'message' => "Both records have portal accounts. The surviving record keeps {$targetUser?->username}; the duplicate account ({$sourceUser->username}) will be suspended.",
        ];
    }

    /**
     * @return array{action: string, user_id?: int|null, source_user_id?: int|null, target_user_id?: int|null}
     */
    protected function applyPortalPlan(Student $source, Student $target): array
    {
        $plan = $this->portalPlan($source, $target);

        if ($plan['action'] === 'move') {
            return [
                'action' => 'moved',
                'user_id' => $plan['user_id'],
                'source_user_id' => $source->user_id,
                'target_user_id' => null,
            ];
        }

        if ($plan['action'] === 'source_suspended' && $source->user_id !== null) {
            $sourceUser = User::query()->withoutGlobalScopes()->find($source->user_id);
            if ($sourceUser) {
                $sourceUser->update(['status' => 'suspended']);
            }

            return [
                'action' => 'source_suspended',
                'source_user_id' => $source->user_id,
                'target_user_id' => $target->user_id,
            ];
        }

        return ['action' => 'none'];
    }

    /**
     * @return array{attached: int, merged: int}
     */
    protected function mergeGuardians(Student $source, Student $target): array
    {
        $sourceLinks = DB::table('student_guardians')->where('student_id', $source->id)->get();
        $targetLinks = DB::table('student_guardians')
            ->where('student_id', $target->id)
            ->get()
            ->keyBy('guardian_id');
        $targetHasPrimary = $targetLinks->contains(fn ($link): bool => (bool) $link->is_primary);
        $attached = 0;
        $merged = 0;

        foreach ($sourceLinks as $link) {
            if ($targetLinks->has($link->guardian_id)) {
                $existing = $targetLinks->get($link->guardian_id);
                $isPrimary = (bool) $existing->is_primary
                    || (! $targetHasPrimary && (bool) $link->is_primary);

                if ($isPrimary) {
                    $targetHasPrimary = true;
                }

                $update = [
                    'is_primary' => $isPrimary,
                    'is_emergency' => (bool) $existing->is_emergency || (bool) $link->is_emergency,
                    'updated_at' => now(),
                ];

                if (blank($existing->relationship) && filled($link->relationship)) {
                    $update['relationship'] = $link->relationship;
                }

                DB::table('student_guardians')->where('id', $existing->id)->update($update);
                $merged++;

                continue;
            }

            $isPrimary = (bool) $link->is_primary && ! $targetHasPrimary;
            if ($isPrimary) {
                $targetHasPrimary = true;
            }

            DB::table('student_guardians')->insert([
                'student_id' => $target->id,
                'guardian_id' => $link->guardian_id,
                'relationship' => $link->relationship,
                'is_primary' => $isPrimary,
                'is_emergency' => (bool) $link->is_emergency,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $attached++;
        }

        DB::table('student_guardians')->where('student_id', $source->id)->delete();

        return ['attached' => $attached, 'merged' => $merged];
    }

    protected function countConflicts(string $table, string $column, int $sourceId, int $targetId): int
    {
        return DB::table($table.' as src')
            ->where('src.student_id', $sourceId)
            ->whereExists(function ($query) use ($table, $column, $targetId): void {
                $query->selectRaw('1')
                    ->from($table.' as tgt')
                    ->where('tgt.student_id', $targetId)
                    ->whereColumn('tgt.'.$column, 'src.'.$column);
            })
            ->count();
    }

    protected function normalizedFullName(Student $student): string
    {
        return $this->normalizeText(implode(' ', array_filter(
            [$student->first_name, $student->middle_name, $student->last_name],
            fn ($part): bool => filled($part)
        )));
    }

    protected function normalizedFirstLastName(Student $student): string
    {
        return $this->normalizeText(implode(' ', array_filter(
            [$student->first_name, $student->last_name],
            fn ($part): bool => filled($part)
        )));
    }

    protected function normalizeText(string $value): string
    {
        $value = mb_strtolower(trim($value));

        return preg_replace('/\s+/', ' ', $value) ?? $value;
    }

    protected function normalizedPhone(?string $phone): string
    {
        return preg_replace('/[^\d+]/', '', (string) $phone) ?? '';
    }
}
