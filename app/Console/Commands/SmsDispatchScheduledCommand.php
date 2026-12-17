<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\InteractsWithSandbox;
use App\Models\School;
use App\Models\SmsCampaign;
use App\Services\Sms\SmsCampaignService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SmsDispatchScheduledCommand extends Command
{
    use InteractsWithSandbox;

    protected $signature = 'sms:dispatch-scheduled
        {--school= : School ID or code (defaults to all schools)}
        {--limit=50 : Maximum due scheduled campaigns to process in one run}';

    protected $description = 'Queue due scheduled SMS campaigns while enforcing per-school campaign switches and limits';

    public function handle(SmsCampaignService $service): int
    {
        $limit = (int) $this->option('limit');

        if ($limit < 1 || $limit > 500) {
            $this->error('The --limit option must be between 1 and 500.');

            return self::FAILURE;
        }

        $schoolOption = $this->option('school');
        $schoolId = null;

        if ($schoolOption !== null && $schoolOption !== '') {
            $school = $this->resolveSchoolOption();

            if (! $school) {
                return self::FAILURE;
            }

            $schoolId = $school->id;
        }

        $campaigns = SmsCampaign::withoutGlobalScopes()
            ->where('status', SmsCampaign::STATUS_SCHEDULED)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->when($schoolId !== null, fn ($query) => $query->where('school_id', $schoolId))
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($campaigns->isEmpty()) {
            $this->info('No scheduled SMS campaigns are due.');

            return self::SUCCESS;
        }

        $schoolCodes = School::withoutGlobalScopes()
            ->whereIn('id', $campaigns->pluck('school_id')->unique()->all())
            ->pluck('code', 'id');

        $rows = [];
        $queued = 0;
        $deferred = 0;
        $failed = 0;

        foreach ($campaigns as $campaign) {
            $outcome = $service->dispatchScheduledCampaign($campaign);

            match ($outcome['result']) {
                'queued' => $queued++,
                'deferred' => $deferred++,
                'failed' => $failed++,
                default => null,
            };

            $rows[] = [
                $schoolCodes[$campaign->school_id] ?? '#'.$campaign->school_id,
                $campaign->id,
                Str::limit($campaign->name, 40),
                $outcome['result'],
                Str::limit($outcome['message'], 120),
            ];
        }

        $this->table(['School', 'Campaign', 'Name', 'Result', 'Message'], $rows);

        $summary = "Scheduled SMS campaigns: {$queued} queued, {$deferred} deferred, {$failed} failed.";
        $summary .= $deferred > 0 ? ' Deferred campaigns remain scheduled and are retried on the next run.' : '';
        $this->info($summary);

        return self::SUCCESS;
    }
}
