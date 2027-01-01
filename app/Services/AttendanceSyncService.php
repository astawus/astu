<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceSyncSubmission;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Support\AttendanceSessionPresenter;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceSyncService
{
    public const CONFLICT_SESSION_LOCKED = 'session_locked';

    public const CONFLICT_SESSION_CHANGED = 'session_changed';

    public const CONFLICT_ROSTER_CHANGED = 'roster_changed';

    public const CONFLICT_IDEMPOTENCY = 'idempotency_conflict';

    public function __construct(protected AttendanceAlertService $alerts) {}

    /**
     * Apply one idempotent offline attendance submission with optimistic concurrency checks.
     *
     * @param  array<string, mixed>  $data
     * @return array{status: int, payload: array<string, mixed>}
     */
    public function sync(int $schoolId, User $user, array $data): array
    {
        $data['date'] = Carbon::parse((string) $data['date'])->toDateString();
        $data['statuses'] = $this->normalizeStatuses($data['statuses']);

        $payloadHash = $this->payloadHash($data);
        $keyLock = Cache::lock('attendance-sync-key:'.$schoolId.':'.sha1((string) $data['idempotency_key']), 15);
        $sessionKey = 'attendance-sync-session:'.$schoolId.':'.$data['section_id'].':'.($data['subject_id'] ?? 'general').':'.$data['date'];

        return $keyLock->block(10, function () use ($schoolId, $user, $data, $payloadHash, $sessionKey): array {
            $sessionLock = Cache::lock($sessionKey, 15);

            return $sessionLock->block(10, function () use ($schoolId, $user, $data, $payloadHash): array {
                $existingSubmission = AttendanceSyncSubmission::withoutGlobalScopes()
                    ->where('school_id', $schoolId)
                    ->where('idempotency_key', $data['idempotency_key'])
                    ->first();

                if ($existingSubmission) {
                    return $this->replay($existingSubmission, $user, $data, $payloadHash);
                }

                $teacher = Teacher::query()
                    ->where('school_id', $schoolId)
                    ->where('user_id', $user->id)
                    ->first();
                $canMarkAny = $this->canMarkAnySection($user);

                if (! $canMarkAny) {
                    abort_unless($teacher, 403, 'Only assigned teachers can record attendance for a section.');

                    $assigned = TeacherAssignment::query()
                        ->where('school_id', $schoolId)
                        ->where('teacher_id', $teacher->id)
                        ->where('section_id', $data['section_id'])
                        ->when($data['subject_id'] ?? null, fn ($query, $subjectId) => $query->where('subject_id', $subjectId))
                        ->exists();

                    abort_unless($assigned, 403, 'You are not assigned to this section/subject.');
                }

                $section = Section::query()
                    ->where('school_id', $schoolId)
                    ->findOrFail($data['section_id']);
                $year = AcademicYear::query()
                    ->where('school_id', $schoolId)
                    ->where('is_current', true)
                    ->first();

                if (! $year) {
                    throw ValidationException::withMessages([
                        'academic_year' => 'Set a current academic year before recording attendance.',
                    ]);
                }

                if ($section->grade_level_id === null) {
                    throw ValidationException::withMessages([
                        'section_id' => 'The selected section has no grade.',
                    ]);
                }

                $studentIds = array_keys($data['statuses']);
                $validStudentCount = Student::query()
                    ->where('school_id', $schoolId)
                    ->whereIn('id', $studentIds)
                    ->count();

                if ($validStudentCount !== count($studentIds)) {
                    throw ValidationException::withMessages([
                        'statuses' => 'One or more students do not belong to the selected school.',
                    ]);
                }

                $outcome = DB::transaction(function () use ($schoolId, $user, $data, $payloadHash, $section, $year, $teacher, $canMarkAny, $studentIds): array {
                    $existing = AttendanceSession::withoutGlobalScopes()
                        ->where('school_id', $schoolId)
                        ->where('section_id', $section->id)
                        ->whereDate('date', $data['date'])
                        ->when($data['subject_id'] ?? null, fn ($query, $subjectId) => $query->where('subject_id', $subjectId), fn ($query) => $query->whereNull('subject_id'))
                        ->when($teacher && ! $canMarkAny, fn ($query) => $query->where('teacher_id', $teacher->id))
                        ->lockForUpdate()
                        ->first();

                    if ($existing) {
                        if ($existing->isLocked()) {
                            return $this->storeConflict(
                                $schoolId,
                                $user,
                                $data,
                                $payloadHash,
                                self::CONFLICT_SESSION_LOCKED,
                                'This attendance register is locked. Request an approved correction instead of overwriting it.',
                                $existing,
                            );
                        }

                        $baseSessionId = $data['base_session_id'] ?? null;
                        $matchesSession = $baseSessionId === null || (int) $baseSessionId === (int) $existing->id;

                        if (! $matchesSession || (int) $existing->revision !== (int) $data['base_revision']) {
                            return $this->storeConflict(
                                $schoolId,
                                $user,
                                $data,
                                $payloadHash,
                                self::CONFLICT_SESSION_CHANGED,
                                'The attendance register changed on the server. Reload the register and review your offline changes before syncing again.',
                                $existing,
                            );
                        }
                    } elseif ((int) $data['base_revision'] > 0 || ! empty($data['base_session_id'])) {
                        return $this->storeConflict(
                            $schoolId,
                            $user,
                            $data,
                            $payloadHash,
                            self::CONFLICT_SESSION_CHANGED,
                            'The attendance register no longer exists on the server. Reload the register before syncing again.',
                            null,
                        );
                    }

                    $enrolledIds = app(StudentRosterService::class)->studentIds([
                        'academic_year_id' => $year->id,
                        'grade_level_id' => $section->grade_level_id,
                        'section_id' => $section->id,
                        'enrollment_status' => 'active',
                        'student_status' => 'active',
                    ], $schoolId)->all();
                    $missingIds = array_values(array_diff(
                        array_map('intval', $studentIds),
                        array_intersect($enrolledIds, array_map('intval', $studentIds))
                    ));

                    if ($missingIds !== []) {
                        return $this->storeConflict(
                            $schoolId,
                            $user,
                            $data,
                            $payloadHash,
                            self::CONFLICT_ROSTER_CHANGED,
                            count($missingIds).' student(s) are no longer actively enrolled in this section. Reload the roster and review your offline changes.',
                            $existing,
                        );
                    }

                    $previousRevision = $existing ? (int) $existing->revision : null;

                    if ($existing) {
                        $session = $existing;
                        $session->forceFill([
                            'revision' => $previousRevision + 1,
                            'session_label' => $data['session_label'] ?? $session->session_label,
                            'status' => 'submitted',
                            'submitted_by' => $user->id,
                            'submitted_at' => now(),
                        ])->save();
                    } else {
                        $session = AttendanceSession::withoutGlobalScopes()->create([
                            'school_id' => $schoolId,
                            'academic_year_id' => $year->id,
                            'academic_term_id' => AcademicTerm::query()
                                ->where('school_id', $schoolId)
                                ->where('is_current', true)
                                ->value('id'),
                            'grade_level_id' => $section->grade_level_id,
                            'section_id' => $section->id,
                            'subject_id' => $data['subject_id'] ?? null,
                            'teacher_id' => $teacher?->id,
                            'date' => $data['date'],
                            'session_label' => $data['session_label'] ?? null,
                            'status' => 'submitted',
                            'revision' => 1,
                            'submitted_by' => $user->id,
                            'submitted_at' => now(),
                        ]);
                    }

                    foreach ($data['statuses'] as $studentId => $status) {
                        $record = AttendanceRecord::withoutGlobalScopes()
                            ->where('attendance_session_id', $session->id)
                            ->where('student_id', (int) $studentId)
                            ->lockForUpdate()
                            ->first();
                        $oldStatus = $record?->status;
                        $attributes = [
                            'school_id' => $schoolId,
                            'status' => $status,
                            'remarks' => $data['remarks'][$studentId] ?? null,
                            'recorded_by' => $user->id,
                        ];

                        if ($record) {
                            $record->update($attributes);
                        } else {
                            $record = AttendanceRecord::withoutGlobalScopes()->create(array_merge([
                                'attendance_session_id' => $session->id,
                                'student_id' => (int) $studentId,
                            ], $attributes));
                        }

                        if ($oldStatus === 'absent' && $status !== 'absent') {
                            $this->alerts->cancelForRecord($record);
                        }
                    }

                    $session->refresh();
                    $payload = [
                        'message' => 'Attendance synchronized from offline capture.',
                        'data' => [
                            'status' => 'applied',
                            'replayed' => false,
                            'created' => $existing === null,
                            'idempotency_key' => $data['idempotency_key'],
                            'alerts' => ['queued' => 0, 'skipped' => 0, 'in_app' => 0],
                            'session' => AttendanceSessionPresenter::detail($session),
                        ],
                    ];

                    $submission = AttendanceSyncSubmission::withoutGlobalScopes()->create([
                        'school_id' => $schoolId,
                        'user_id' => $user->id,
                        'idempotency_key' => $data['idempotency_key'],
                        'payload_hash' => $payloadHash,
                        'attendance_session_id' => $session->id,
                        'http_status' => 200,
                        'result_status' => AttendanceSyncSubmission::STATUS_APPLIED,
                        'conflict_code' => null,
                        'response_payload' => $payload,
                    ]);

                    return [
                        'type' => 'applied',
                        'session' => $session,
                        'section' => $section,
                        'submission' => $submission,
                        'payload' => $payload,
                        'previous_revision' => $previousRevision,
                    ];
                });

                if ($outcome['type'] === 'conflict') {
                    return [
                        'status' => 409,
                        'payload' => $outcome['payload'],
                    ];
                }

                $alerts = $this->alerts->queueForSession($outcome['session']);
                $payload = $outcome['payload'];
                $payload['data']['alerts'] = $alerts;
                $outcome['submission']->update(['response_payload' => $payload]);

                $created = $outcome['payload']['data']['created'];
                Audit::log(
                    'attendance.synced',
                    $outcome['session'],
                    'Offline attendance synchronized for '.$section->name.' on '.$data['date'],
                    ['revision' => $outcome['previous_revision']],
                    [
                        'idempotency_key' => $data['idempotency_key'],
                        'created' => $created,
                        'revision' => (int) $outcome['session']->revision,
                        'alerts' => $alerts,
                    ],
                    $schoolId,
                );

                return [
                    'status' => 200,
                    'payload' => $payload,
                ];
            });
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    protected function normalizeStatuses(array $statuses): array
    {
        $normalized = [];

        foreach ($statuses as $studentId => $status) {
            if (! ctype_digit((string) $studentId) || (int) $studentId < 1) {
                throw ValidationException::withMessages([
                    'statuses' => 'Student identifiers must be positive integers.',
                ]);
            }

            $normalized[(int) $studentId] = (string) $status;
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function payloadHash(array $data): string
    {
        $statuses = [];

        foreach ($data['statuses'] as $studentId => $status) {
            $statuses[(string) $studentId] = [
                'status' => $status,
                'remarks' => $data['remarks'][$studentId] ?? null,
            ];
        }

        ksort($statuses, SORT_STRING);

        return hash('sha256', json_encode([
            'section_id' => (int) $data['section_id'],
            'subject_id' => isset($data['subject_id']) ? (int) $data['subject_id'] : null,
            'date' => $data['date'],
            'session_label' => $data['session_label'] ?? null,
            'base_revision' => (int) $data['base_revision'],
            'base_session_id' => isset($data['base_session_id']) ? (int) $data['base_session_id'] : null,
            'statuses' => $statuses,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: int, payload: array<string, mixed>}
     */
    protected function replay(AttendanceSyncSubmission $submission, User $user, array $data, string $payloadHash): array
    {
        if ((int) $submission->user_id !== (int) $user->id || $submission->payload_hash !== $payloadHash) {
            return [
                'status' => 409,
                'payload' => $this->conflictPayload(
                    null,
                    self::CONFLICT_IDEMPOTENCY,
                    'This idempotency key was already used for a different attendance sync request.',
                    $data,
                ),
            ];
        }

        $payload = $submission->response_payload;

        if (! is_array($payload)) {
            return [
                'status' => 409,
                'payload' => $this->conflictPayload(
                    null,
                    self::CONFLICT_IDEMPOTENCY,
                    'The previous attendance sync result is unavailable. Use a new idempotency key after reloading the register.',
                    $data,
                ),
            ];
        }

        if ((int) $submission->http_status === 200) {
            $payload['message'] = 'Attendance already synchronized (idempotent replay).';
            $payload['data']['status'] = 'replayed';
            $payload['data']['replayed'] = true;
        }

        return [
            'status' => (int) $submission->http_status,
            'payload' => $payload,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, payload: array<string, mixed>}
     */
    protected function storeConflict(
        int $schoolId,
        User $user,
        array $data,
        string $payloadHash,
        string $code,
        string $message,
        ?AttendanceSession $existing,
    ): array {
        $payload = $this->conflictPayload($existing, $code, $message, $data);

        AttendanceSyncSubmission::withoutGlobalScopes()->create([
            'school_id' => $schoolId,
            'user_id' => $user->id,
            'idempotency_key' => $data['idempotency_key'],
            'payload_hash' => $payloadHash,
            'attendance_session_id' => $existing?->id,
            'http_status' => 409,
            'result_status' => AttendanceSyncSubmission::STATUS_CONFLICT,
            'conflict_code' => $code,
            'response_payload' => $payload,
        ]);

        Audit::log(
            'attendance.sync_conflict',
            $existing,
            "Offline attendance sync conflict: {$code}",
            [],
            [
                'idempotency_key' => $data['idempotency_key'],
                'code' => $code,
                'base_revision' => (int) $data['base_revision'],
                'server_revision' => $existing ? (int) $existing->revision : null,
            ],
            $schoolId,
        );

        return [
            'type' => 'conflict',
            'payload' => $payload,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function conflictPayload(?AttendanceSession $existing, string $code, string $message, array $data): array
    {
        return [
            'message' => $message,
            'code' => $code,
            'base_revision' => (int) $data['base_revision'],
            'server_revision' => $existing ? (int) $existing->revision : null,
            'server_session' => $existing ? AttendanceSessionPresenter::detail($existing) : null,
        ];
    }

    protected function canMarkAnySection(User $user): bool
    {
        return $user->hasPermission('attendance.approve')
            || $user->hasPermission('attendance.lock')
            || $user->hasPermission('school.settings.manage');
    }
}
