<?php

namespace App\Http\Resources;

use App\Models\SmsLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SmsLog
 */
class SmsLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'notification_outbox_id' => $this->notification_outbox_id,
            'provider' => $this->provider,
            'direction' => $this->direction,
            'phone' => $this->phone,
            'status' => $this->status,
            'http_status' => $this->http_status,
            'error' => $this->error,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
