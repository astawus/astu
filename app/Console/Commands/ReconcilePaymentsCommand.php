<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\InteractsWithSandbox;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\School;
use App\Services\Payments\PaymentManager;
use App\Support\Audit;
use Illuminate\Console\Command;

class ReconcilePaymentsCommand extends Command
{
    use InteractsWithSandbox;

    protected $signature = 'payments:reconcile
        {--school= : School ID or code (defaults to all schools)}
        {--minutes=15 : Only inspect pending payments at least this many minutes old}
        {--dry-run : Report findings without writing audit flags}';

    protected $description = 'Query configured payment providers for stale pending payments and flag findings for manual review (never changes payment status)';

    public function handle(PaymentManager $manager): int
    {
        $minutes = (int) $this->option('minutes');

        if ($minutes < 0) {
            $this->error('The --minutes option must be zero or greater.');

            return self::FAILURE;
        }

        $schoolOption = $this->option('school');

        if ($schoolOption !== null && $schoolOption !== '') {
            $school = $this->resolveSchoolOption();

            if (! $school) {
                return self::FAILURE;
            }

            $schools = collect([$school]);
        } else {
            $schools = School::query()->orderBy('id')->get();
        }

        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subMinutes($minutes);
        $rows = [];
        $flagged = 0;

        foreach ($schools as $school) {
            $integrations = Integration::query()
                ->where('school_id', $school->id)
                ->where('type', 'payment')
                ->where('is_enabled', true)
                ->whereIn('mode', ['live', 'sandbox'])
                ->whereIn('provider', PaymentManager::ONLINE_PROVIDERS)
                ->get()
                ->keyBy('provider');

            if ($integrations->isEmpty()) {
                continue;
            }

            $payments = Payment::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->where('status', 'pending')
                ->whereNotNull('provider_transaction_id')
                ->whereIn('method', PaymentManager::ONLINE_PROVIDERS)
                ->where('created_at', '<=', $cutoff)
                ->orderBy('id')
                ->get();

            foreach ($payments as $payment) {
                $integration = $integrations->get($payment->method);

                if (! $integration) {
                    $rows[] = [$school->code, $payment->id, $payment->method, 'skipped_no_integration', 'No enabled integration for this method.'];

                    continue;
                }

                $adapter = $manager->adapterForIntegration($integration);

                if (! $adapter) {
                    $rows[] = [$school->code, $payment->id, $payment->method, 'skipped_no_adapter', 'No adapter available for this integration mode.'];

                    continue;
                }

                $result = $adapter->reconcile($payment);
                $status = (string) ($result['status'] ?? 'unknown');
                $evidence = $result['evidence'] ?? [];
                $requiresReview = in_array($status, ['confirmed', 'failed'], true);

                if ($requiresReview) {
                    $flagged++;

                    if (! $dryRun) {
                        Audit::log(
                            'finance.reconciliation_flagged',
                            $payment,
                            "Pending payment #{$payment->id} flagged for manual review: reconciliation returned {$status}",
                            [],
                            ['reconciliation' => $result],
                            $school->id,
                        );
                    }
                }

                $summary = is_array($evidence)
                    ? (string) ($evidence['reason'] ?? $evidence['error'] ?? json_encode($evidence, JSON_UNESCAPED_SLASHES))
                    : (string) $evidence;

                $rows[] = [$school->code, $payment->id, $payment->method, $status, mb_strimwidth($summary, 0, 100, '...')];
            }
        }

        if ($rows === []) {
            $this->info('No pending payments required reconciliation.');

            return self::SUCCESS;
        }

        $this->table(['School', 'Payment', 'Method', 'Reconciliation', 'Evidence'], $rows);

        $suffix = $dryRun ? ' (dry run; no audit flags written)' : '';
        $this->info("Flagged {$flagged} pending payment(s) for manual review{$suffix}. No payment status was changed.");

        return self::SUCCESS;
    }
}
