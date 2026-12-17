<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class AbsenceRecordedNotification extends Notification
{
    public function __construct(
        protected string $studentName,
        protected string $date,
        protected string $subject,
        protected string $schoolName,
        protected string $url,
        protected int $schoolId,
        protected string $dedupeKey,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Absence recorded',
            'body' => "{$this->studentName} was marked absent on {$this->date} for {$this->subject} at {$this->schoolName}.",
            'category' => 'attendance',
            'url' => $this->url,
            'school_id' => $this->schoolId,
            'dedupe_key' => $this->dedupeKey,
            'student_name' => $this->studentName,
            'date' => $this->date,
        ];
    }
}
