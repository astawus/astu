<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class AnnouncementPublishedNotification extends Notification
{
    public function __construct(
        protected string $title,
        protected string $body,
        protected string $audience,
        protected int $schoolId,
        protected int $announcementId,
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
            'title' => "New announcement: {$this->title}",
            'body' => $this->body,
            'category' => 'announcement',
            'url' => null,
            'school_id' => $this->schoolId,
            'announcement_id' => $this->announcementId,
            'audience' => $this->audience,
        ];
    }
}
