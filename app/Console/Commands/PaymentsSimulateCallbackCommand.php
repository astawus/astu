<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\InteractsWithSandbox;
use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentWebhookService;
use Illuminate\Console\Command;

class PaymentsSimulateCallbackCommand extends Command
{
    use InteractsWithSandbox;

    protected $signature = 'payments:simulate-callback
        {--school= : School ID or code}
        {--payment= : Payment ID (defaults to the latest pending payment for the sandbox provider)}
        {--provider= : Sandbox payment provider slug (defaults to the configured sandbox integration)}
        {--transaction= : Provider transaction id (defaults to the payment provider transaction id)}
        {--amount= : Callback amount (defaults to the payment amount)}
        {--status=confirmed : Callback status: confirmed, failed or pending}
        {--reference= : Callback reference (defaults to the payment reference)}
        {--invoice-number= : Callback invoice number (defaults to the payment invoice number)}
        {--bad-signature : Send a deliberately invalid signature}
        {--fixture= : JSON fixture file supporting transaction_id, amount, currency, invoice_number, reference, payer_phone, status, school_id, school_code and payment_id tokens}';

    protected $description = 'Simulate a signed payment provider callback through the real webhook service using a sandbox integration (never verifies a payment)';

    public function handle(PaymentWebhookService $service): int
    {
        /** @var School|null $school */
        $school = $this->resolveSchoolOption();

        if (! $school) {
            return self::FAILURE;
        }

        $providerOption = $this->option('provider');

        $integrationQuery = Integration::query()
            ->where('school_id', $school->id)
            ->where('type', 'payment')
            ->where('mode', 'sandbox')
            ->where('is_enabled', true)
            ->whereIn('provider', PaymentManager::ONLINE_PROVIDERS);

        if ($providerOption !== null && $providerOption !== '') {
            $integrationQuery->where('provider', (string) $providerOption);
        }

        $integration = $integrationQuery->orderBy('id')->first();

        if (! $integration) {
            $this->error('No enabled payment sandbox integration found. Run php artisan sandbox:configure first.');

            return self::FAILURE;
        }

        $secret = (string) (($integration->config ?? [])['webhook_secret'] ?? '');

        if ($secret === '') {
            $this->error('The payment sandbox integration has no webhook secret. Run php artisan sandbox:configure --force.');

            return self::FAILURE;
        }

        $paymentOption = $this->option('payment');

        if ($paymentOption !== null && $paymentOption !== '') {
            $payment = Payment::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->find((int) $paymentOption);

            if (! $payment) {
                $this->error("Payment not found in this school: {$paymentOption}");

                return self::FAILURE;
            }
        } else {
            $payment = Payment::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->where('status', 'pending')
                ->where('method', $integration->provider)
                ->orderByDesc('id')
                ->first();

            if (! $payment) {
                $this->error("No pending payment found for provider {$integration->provider} in this school.");

                return self::FAILURE;
            }
        }

        $invoice = Invoice::withoutGlobalScopes()->find($payment->invoice_id);

        $status = (string) $this->option('status');

        if (! in_array($status, ['confirmed', 'failed', 'pending'], true)) {
            $this->error('The --status option must be confirmed, failed or pending.');

            return self::FAILURE;
        }

        $transactionId = (string) ($this->option('transaction') ?: $payment->provider_transaction_id);
        $reference = (string) ($this->option('reference') ?: $payment->reference);
        $amount = $this->option('amount') !== null && $this->option('amount') !== ''
            ? (float) $this->option('amount')
            : (float) $payment->amount;
        $invoiceNumber = (string) ($this->option('invoice-number') ?: $invoice?->invoice_number);
        $currency = (string) ($invoice?->currency ?: 'ETB');

        $fixture = $this->option('fixture');

        if ($fixture) {
            $loaded = $this->loadFixtureJson((string) $fixture, [
                'transaction_id' => $transactionId,
                'provider_transaction_id' => $transactionId,
                'amount' => $amount,
                'currency' => $currency,
                'invoice_number' => $invoiceNumber,
                'reference' => $reference,
                'payer_phone' => $payment->payer_phone,
                'status' => $status,
                'school_id' => $school->id,
                'school_code' => $school->code,
                'payment_id' => $payment->id,
            ]);

            if (! $loaded) {
                return self::FAILURE;
            }

            $raw = $loaded['raw'];
        } else {
            $raw = json_encode([
                'provider_transaction_id' => $transactionId,
                'status' => $status,
                'amount' => $amount,
                'currency' => $currency,
                'invoice_number' => $invoiceNumber,
                'reference' => $reference,
                'payer_phone' => $payment->payer_phone,
                'school_id' => $school->id,
                'school_code' => $school->code,
            ], JSON_UNESCAPED_SLASHES) ?: '{}';
        }

        $headers = $this->callbackHeaders($raw, $secret, (bool) $this->option('bad-signature'));
        $result = $service->handle('sandbox:'.$integration->provider, $headers, $raw);

        $this->line("HTTP {$result['http_status']}");
        $this->line(json_encode($result['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');

        return $result['http_status'] >= 400 ? self::FAILURE : self::SUCCESS;
    }
}
