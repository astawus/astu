<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;

interface PaymentGateway
{
    /**
     * Provider slug, matching the integration provider key.
     */
    public function name(): string;

    /**
     * Either "live" or "sandbox". Sandbox results are never treated as live payments.
     */
    public function mode(): string;

    /**
     * Ask the provider to start a payment. Return a redirect URL or a structured failure.
     * Never mark anything verified here.
     *
     * @param  array{amount: float, currency: string, reference: string, phone?: string|null, channel?: string}  $intent
     * @return array{status: string, redirect_url?: string|null, provider_reference?: string|null, error?: string}
     */
    public function initiate(Invoice $invoice, array $intent): array;

    /**
     * Verify a callback signature against the school's stored secret.
     *
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $config
     */
    public function verifySignature(array $headers, string $rawBody, array $config): bool;

    /**
     * Parse a provider callback into a normalized payload.
     *
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function parseCallback(array $headers, string $rawBody, array $config): array;

    /**
     * Query the provider for the status of a pending payment. Must never verify a payment.
     *
     * @return array{status: string, evidence?: array<string, mixed>}
     */
    public function reconcile(Payment $payment): array;
}
