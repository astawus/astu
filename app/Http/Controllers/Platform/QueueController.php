<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Queue\QueueHealthService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class QueueController extends Controller
{
    public function index(QueueHealthService $queue): View
    {
        return view('platform.queue.index', [
            'summary' => $queue->summary(),
            'failedJobs' => $queue->recentFailedJobs(),
            'limit' => QueueHealthService::RECENT_LIMIT,
        ]);
    }

    public function retry(string $uuid, QueueHealthService $queue): RedirectResponse
    {
        $result = $queue->retryFailedJob($uuid);

        if ($result['status'] === 'missing') {
            abort(404);
        }

        if ($result['status'] !== 'retried' || $result['job'] === null) {
            return back()->with('error', $result['message']);
        }

        $job = $result['job'];

        Audit::log(
            'system.queue_job_retried',
            null,
            "Failed queue job {$job['uuid']} requeued",
            new: [
                'uuid' => $job['uuid'],
                'connection' => $job['connection'],
                'queue' => $job['queue'],
                'job' => $job['name'],
            ],
        );

        return back()->with('success', $result['message']);
    }

    public function forget(string $uuid, QueueHealthService $queue): RedirectResponse
    {
        $result = $queue->forgetFailedJob($uuid);

        if ($result['status'] === 'missing') {
            abort(404);
        }

        if ($result['status'] !== 'forgotten' || $result['job'] === null) {
            return back()->with('error', $result['message']);
        }

        $job = $result['job'];

        Audit::log(
            'system.queue_job_forgotten',
            null,
            "Failed queue job {$job['uuid']} removed from the failed log",
            new: [
                'uuid' => $job['uuid'],
                'connection' => $job['connection'],
                'queue' => $job['queue'],
                'job' => $job['name'],
            ],
        );

        return back()->with('success', $result['message']);
    }
}
