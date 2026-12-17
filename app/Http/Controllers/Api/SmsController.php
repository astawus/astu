<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationOutboxResource;
use App\Http\Resources\SmsLogResource;
use App\Models\NotificationOutbox;
use App\Models\SmsLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SmsController extends Controller
{
    public function outbox(Request $request): AnonymousResourceCollection
    {
        $this->schoolId();

        $query = NotificationOutbox::query();

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($event = $request->string('event')->toString()) {
            $query->where('event_type', $event);
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($inner) use ($search) {
                $inner->where('recipient_phone', 'like', "%{$search}%")
                    ->orWhere('recipient_name', 'like', "%{$search}%")
                    ->orWhere('body', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 25), 1), 100);

        return NotificationOutboxResource::collection(
            $query->latest()->paginate($perPage)->withQueryString()
        );
    }

    public function outboxShow(NotificationOutbox $outbox): NotificationOutboxResource
    {
        $this->ensureTenant($outbox);

        $outbox->load(['smsLogs' => fn ($query) => $query->latest()]);

        return new NotificationOutboxResource($outbox);
    }

    public function logs(Request $request): AnonymousResourceCollection
    {
        $this->schoolId();

        $query = SmsLog::query()->where('school_id', $this->schoolId());

        if ($provider = $request->string('provider')->toString()) {
            $query->where('provider', $provider);
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($direction = $request->string('direction')->toString()) {
            $query->where('direction', $direction);
        }

        $perPage = min(max($request->integer('per_page', 25), 1), 100);

        return SmsLogResource::collection(
            $query->latest()->paginate($perPage)->withQueryString()
        );
    }
}
