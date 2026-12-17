<?php

namespace App\Services;

use App\Jobs\SendSmsJob;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\NotificationOutbox;
use App\Models\NotificationTemplate;
use App\Models\Student;
use Illuminate\Support\Facades\Log;

class AttendanceAlertService
{
    public const DEFAULT_TEMPLATE = 'Dear Parent/Guardian, your child {student_name} was marked ABSENT on {date} from {subject_name}, {grade_name} {section_name}, at {school_name}. Please contact the school for further information.';

    public function __construct(protected NotificationService $notifications) {}

    /**
     * Create one idempotent outbox row per absent student and queue delivery.
     *
     * Only verified guardian phone numbers receive automatic SMS alerts. A
     * missing or unverified number is skipped and reported back to the caller.
     * Linked student/guardian portal accounts also receive an honest in-app
     * notification (database only, no external delivery claim).
     *
     * @return array{queued: int, skipped: int, in_app: int}
     */
    public function queueForSession(AttendanceSession $session): array
    {
        $session->loadMissing(['school', 'gradeLevel', 'section', 'subject']);

        if (! $session->school?->setting('attendance_absence_alert', true)) {
            Log::info('attendance.alerts_disabled', ['session_id' => $session->id]);

            return ['queued' => 0, 'skipped' => 0, 'in_app' => 0];
        }

        $template = NotificationTemplate::query()
            ->where('school_id', $session->school_id)
            ->where('slug', 'attendance_absence')
            ->where('channel', 'sms')
            ->where('is_active', true)
            ->value('body') ?: self::DEFAULT_TEMPLATE;

        $queued = 0;
        $skipped = 0;

        $records = AttendanceRecord::withoutGlobalScopes()
            ->where('attendance_session_id', $session->id)
            ->where('status', 'absent')
            ->with(['student.user', 'student.guardians.user'])
            ->get();

        $inApp = $this->notifications->notifySessionAbsences($session, $records);

        foreach ($records as $record) {
            $student = $record->student;

            if (! $student || $student->status !== 'active') {
                $skipped++;

                continue;
            }

            $guardian = $student->guardians
                ->first(fn ($g) => $g->phone_verified_at !== null && $g->phone)
                ?? null;

            if (! $guardian) {
                $skipped++;

                continue;
            }

            $key = $this->idempotencyKey($session, $student);

            $message = NotificationOutbox::withoutGlobalScopes()->firstOrCreate(
                ['idempotency_key' => $key],
                [
                    'school_id' => $session->school_id,
                    'event_type' => 'attendance.absence',
                    'channel' => 'sms',
                    'recipient_name' => $guardian->full_name,
                    'recipient_phone' => $guardian->phone,
                    'body' => $this->render($template, $session, $student),
                    'template_slug' => 'attendance_absence',
                    'notifiable_type' => AttendanceRecord::class,
                    'notifiable_id' => $record->id,
                    'status' => NotificationOutbox::STATUS_QUEUED,
                    'attempts' => 0,
                    'max_attempts' => 3,
                    'payload' => [
                        'session_id' => $session->id,
                        'student_id' => $student->id,
                        'guardian_id' => $guardian->id,
                        'date' => $session->date->toDateString(),
                    ],
                    'available_at' => now(),
                ],
            );

            if ($message->wasRecentlyCreated) {
                $queued++;
                SendSmsJob::dispatch($message->id);
            }
        }

        Log::info('attendance.alerts_queued', [
            'session_id' => $session->id,
            'queued' => $queued,
            'skipped' => $skipped,
            'in_app' => $inApp,
        ]);

        return ['queued' => $queued, 'skipped' => $skipped, 'in_app' => $inApp];
    }

    public function idempotencyKey(AttendanceSession $session, Student $student): string
    {
        return sprintf(
            'absence:%d:%d:%s:%d:%s',
            $session->school_id,
            $student->id,
            $session->date->toDateString(),
            $session->id,
            $session->subject_id ?? 'general',
        );
    }

    /**
     * Cancel a queued absence alert after an approved correction to present/excused.
     */
    public function cancelForRecord(AttendanceRecord $record): int
    {
        if (! $record->attendance_session_id) {
            return 0;
        }

        return NotificationOutbox::withoutGlobalScopes()
            ->where('school_id', $record->school_id)
            ->where('event_type', 'attendance.absence')
            ->where('notifiable_type', AttendanceRecord::class)
            ->where('notifiable_id', $record->id)
            ->whereIn('status', [
                NotificationOutbox::STATUS_QUEUED,
                NotificationOutbox::STATUS_PROCESSING,
                NotificationOutbox::STATUS_PENDING_CONFIGURATION,
            ])
            ->update([
                'status' => NotificationOutbox::STATUS_CANCELLED,
                'last_error' => 'Attendance was corrected to a non-absence status.',
            ]);
    }

    public function render(string $template, AttendanceSession $session, Student $student): string
    {
        return str_replace([
            '{student_name}',
            '{date}',
            '{subject_name}',
            '{grade_name}',
            '{section_name}',
            '{school_name}',
        ], [
            $student->fullName(),
            $session->date->format('d M Y'),
            $session->subject?->name ?? 'class',
            $session->gradeLevel?->name ?? '',
            $session->section?->name ?? '',
            $session->school?->name ?? 'the school',
        ], $template);
    }
}
