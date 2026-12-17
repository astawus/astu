<?php

namespace App\Http\Resources;

use App\Models\NotificationOutbox;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin NotificationOutbox
 */
class NotificationOutboxResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'event_type' => $this->event_type,
            'channel' => $this->channel,
            'recipient_name' => $this->recipient_name,
            'recipient_phone' => $this->recipient_phone,
            'body' => $this->body,
            'status' => $this->status,
            'provider' => $this->provider,
            'provider_message_id' => $this->provider_message_id,
            'attempts' => $this->attempts,
            'max_attempts' => $this->max_attempts,
            'last_error' => $this->last_error,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'logs' => SmsLogResource::collection($this->whenLoaded('smsLogs')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
