<?php

namespace App\Http\Controllers;

use App\Jobs\SendSmsJob;
use App\Models\NotificationOutbox;
use App\Services\Sms\SmsManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SmsNotificationController extends Controller
{
    public function index(Request $request, SmsManager $manager): View
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $status = $request->string('status')->toString();
        $event = $request->string('event')->toString();

        $query = NotificationOutbox::query()->latest();

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($event !== '') {
            $query->where('event_type', $event);
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('recipient_phone', 'like', "%{$search}%")
                    ->orWhere('recipient_name', 'like', "%{$search}%")
                    ->orWhere('body', 'like', "%{$search}%");
            });
        }

        $stats = [
            'queued' => NotificationOutbox::query()->whereIn('status', ['queued', 'processing'])->count(),
            'pending_configuration' => NotificationOutbox::query()->where('status', 'pending_configuration')->count(),
            'accepted' => NotificationOutbox::query()->where('status', 'accepted')->count(),
            'sandbox_accepted' => NotificationOutbox::query()->where('status', 'sandbox_accepted')->count(),
            'delivered' => NotificationOutbox::query()->where('status', 'delivered')->count(),
            'failed' => NotificationOutbox::query()->where('status', 'failed')->count(),
            'cancelled' => NotificationOutbox::query()->where('status', 'cancelled')->count(),
        ];

        return view('sms.index', [
            'messages' => $query->paginate(20)->withQueryString(),
            'stats' => $stats,
            'statuses' => [
                NotificationOutbox::STATUS_QUEUED,
                NotificationOutbox::STATUS_PROCESSING,
                NotificationOutbox::STATUS_ACCEPTED,
                NotificationOutbox::STATUS_SANDBOX_ACCEPTED,
                NotificationOutbox::STATUS_DELIVERED,
                NotificationOutbox::STATUS_FAILED,
                NotificationOutbox::STATUS_CANCELLED,
                NotificationOutbox::STATUS_PENDING_CONFIGURATION,
            ],
            'providerConfigured' => $manager->providerFor($school->id) !== null,
            'providerReason' => $manager->providerFor($school->id) === null ? $manager->unconfiguredReason($school->id) : null,
            'filters' => compact('status', 'event'),
        ]);
    }

    public function show(NotificationOutbox $outbox): View
    {
        $this->ensureTenant($outbox);

        $outbox->load(['smsLogs' => fn ($q) => $q->latest(), 'school']);

        return view('sms.show', ['message' => $outbox]);
    }

    public function retry(NotificationOutbox $outbox): RedirectResponse
    {
        $this->ensureTenant($outbox);

        if (in_array($outbox->status, [NotificationOutbox::STATUS_DELIVERED, NotificationOutbox::STATUS_ACCEPTED, NotificationOutbox::STATUS_SANDBOX_ACCEPTED, NotificationOutbox::STATUS_CANCELLED], true)) {
            return back()->with('error', 'This message cannot be retried in its current status.');
        }

        $outbox->update([
            'status' => NotificationOutbox::STATUS_QUEUED,
            'attempts' => 0,
            'available_at' => now(),
            'last_error' => null,
        ]);

        SendSmsJob::dispatch($outbox->id);

        $this->audit('sms.retried', $outbox, "SMS {$outbox->id} re-queued");

        return back()->with('success', 'Message re-queued. If no SMS gateway is configured, it will return to “pending configuration” rather than be marked delivered.');
    }

    public function cancel(NotificationOutbox $outbox): RedirectResponse
    {
        $this->ensureTenant($outbox);

        if (in_array($outbox->status, [NotificationOutbox::STATUS_DELIVERED, NotificationOutbox::STATUS_ACCEPTED, NotificationOutbox::STATUS_SANDBOX_ACCEPTED], true)) {
            return back()->with('error', 'Messages already handed to the gateway or delivered cannot be cancelled.');
        }

        $outbox->update(['status' => NotificationOutbox::STATUS_CANCELLED, 'last_error' => 'Cancelled by '.auth()->user()->name]);

        $this->audit('sms.cancelled', $outbox, "SMS {$outbox->id} cancelled");

        return back()->with('success', 'Message cancelled.');
    }
}
