<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Notifications\AbsenceRecordedNotification;
use App\Notifications\AnnouncementPublishedNotification;
use App\Notifications\PaymentRejectedNotification;
use App\Notifications\PaymentVerifiedNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection as BaseCollection;

/**
 * Creates in-app (database) notifications for linked student, guardian and school
 * user accounts. No external delivery is attempted or claimed here.
 */
class NotificationService
{
    /**
     * Create one absence notification per linked student/guardian account for
     * each absent record in the session. Re-submitting the same register is
     * deduplicated by the session/student key stored with the notification.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     */
    public function notifySessionAbsences(AttendanceSession $session, Collection $records): int
    {
        $session->loadMissing(['school', 'gradeLevel', 'section', 'subject']);

        $created = 0;
        $subject = $session->subject?->name ?? 'class';
        $date = $session->date->format('d M Y');
        $schoolName = $session->school?->name ?? 'the school';

        foreach ($records as $record) {
            $student = $record->student;

            if (! $student || $student->status !== 'active') {
                continue;
            }

            $student->loadMissing(['user', 'guardians.user']);
            $dedupeKey = sprintf('absence:%d:%d', $session->id, $student->id);
            $studentName = $student->fullName();

            $created += $this->notifyStudentAndGuardians(
                $student,
                function (User $user, string $audience) use ($student, $studentName, $date, $subject, $schoolName, $session, $dedupeKey): Notification {
                    $url = $audience === 'student'
                        ? route('portal.student.attendance', [], false)
                        : route('portal.parent.attendance', $student, false);

                    return new AbsenceRecordedNotification(
                        $studentName,
                        $date,
                        $subject,
                        $schoolName,
                        $url,
                        (int) $session->school_id,
                        $dedupeKey,
                    );
                },
                $dedupeKey,
            );
        }

        return $created;
    }

    /**
     * Notify the student portal account and any linked guardian portal accounts.
     * Inactive users and users belonging to another school are skipped.
     *
     * @param  callable(User, string): Notification  $factory
     */
    public function notifyStudentAndGuardians(Student $student, callable $factory, ?string $dedupeKey = null): int
    {
        $student->loadMissing(['user', 'guardians.user']);

        $recipients = new BaseCollection;

        $studentUser = $student->user;

        if ($studentUser && $this->isEligibleRecipient($studentUser, (int) $student->school_id)) {
            $recipients->push([$studentUser, 'student']);
        }

        foreach ($student->guardians as $guardian) {
            $guardianUser = $guardian->user;

            if ($guardianUser && $this->isEligibleRecipient($guardianUser, (int) $student->school_id)) {
                $recipients->push([$guardianUser, 'guardian']);
            }
        }

        $notified = 0;
        $seen = [];

        foreach ($recipients as [$user, $audience]) {
            if (isset($seen[$user->id])) {
                continue;
            }

            $seen[$user->id] = true;
            $notification = $factory($user, $audience);

            if ($dedupeKey !== null && $this->alreadyNotified($user, $notification::class, $dedupeKey)) {
                continue;
            }

            $user->notify($notification);
            $notified++;
        }

        return $notified;
    }

    /**
     * Notify linked student/guardian accounts when a payment is verified or rejected.
     */
    public function notifyPaymentStatus(Payment $payment, string $status, ?string $reason = null): int
    {
        if (! in_array($status, ['verified', 'rejected'], true)) {
            return 0;
        }

        $payment->loadMissing(['invoice', 'student']);
        $student = Student::withoutGlobalScopes()->with(['user', 'guardians.user'])->find($payment->student_id);

        if (! $student) {
            return 0;
        }

        $invoice = $payment->invoice;
        $invoiceNumber = $invoice?->invoice_number ?? 'invoice #'.$payment->invoice_id;
        $amount = number_format((float) $payment->amount, 2);
        $dedupeKey = sprintf('payment:%d:%s', $payment->id, $status);

        return $this->notifyStudentAndGuardians(
            $student,
            function (User $user, string $audience) use ($student, $payment, $invoice, $invoiceNumber, $amount, $status, $reason, $dedupeKey): Notification {
                $url = $invoice ? ($audience === 'student'
                    ? route('portal.student.invoices.show', $invoice, false)
                    : route('portal.parent.invoices.show', [$student, $invoice], false)) : null;

                if ($status === 'verified') {
                    return new PaymentVerifiedNotification(
                        $amount,
                        $invoiceNumber,
                        (string) ($payment->receipt_number ?? 'pending'),
                        $url,
                        (int) $payment->school_id,
                        (int) $payment->id,
                        (int) $payment->invoice_id,
                        $dedupeKey,
                    );
                }

                return new PaymentRejectedNotification(
                    $amount,
                    $invoiceNumber,
                    (string) ($reason ?? $payment->rejection_reason ?? 'Rejected by the finance office'),
                    $url,
                    (int) $payment->school_id,
                    (int) $payment->id,
                    (int) $payment->invoice_id,
                    $dedupeKey,
                );
            },
            $dedupeKey,
        );
    }

    /**
     * Create in-app notifications for active school users matching the announcement
     * audience, excluding the author. Drafts and other schools are never notified.
     */
    public function notifyAnnouncement(Announcement $announcement): int
    {
        if (! $announcement->is_published) {
            return 0;
        }

        $query = User::query()
            ->where('school_id', $announcement->school_id)
            ->where('status', 'active')
            ->when($announcement->created_by, fn ($q, $authorId) => $q->where('id', '!=', $authorId));

        match ($announcement->audience) {
            'students' => $query->whereHas('roles', fn ($q) => $q->where('roles.slug', 'student')),
            'parents' => $query->whereHas('roles', fn ($q) => $q->where('roles.slug', 'parent')),
            'teachers' => $query->whereHas('roles', fn ($q) => $q->whereIn('roles.slug', ['teacher', 'instructor', 'external_instructor'])),
            'staff' => $query->whereHas('roles', fn ($q) => $q
                ->where('roles.scope', 'school')
                ->whereNotIn('roles.slug', ['student', 'parent'])),
            default => $query,
        };

        $notified = 0;

        $query->orderBy('id')->chunkById(200, function ($users) use ($announcement, &$notified) {
            foreach ($users as $user) {
                $user->notify(new AnnouncementPublishedNotification(
                    $announcement->title,
                    $announcement->body,
                    $announcement->audience,
                    (int) $announcement->school_id,
                    (int) $announcement->id,
                ));

                $notified++;
            }
        });

        return $notified;
    }

    protected function isEligibleRecipient(User $user, int $schoolId): bool
    {
        return $user->isActive() && (int) $user->school_id === $schoolId;
    }

    protected function alreadyNotified(User $user, string $type, string $dedupeKey): bool
    {
        return $user->notifications()
            ->where('type', $type)
            ->get()
            ->contains(fn ($notification) => data_get($notification->data, 'dedupe_key') === $dedupeKey);
    }
}
