# IEMS — Payment Integration Guide

## 1. Honest status of payment integration

**What exists and works today (tested locally)**

- Named Ethiopian payment methods on a recorded payment: `manual`, `cash`, `bank_transfer`,
  `cbe`, `cbe_birr`, `telebirr`, `ebirr_kafi`, `ebirr_coopay`, `other`.
- Payment recording by staff (`finance.manage`) and by students/guardians from the portal
  (web and REST API v1).
- Every payment is created with status **`pending`**.
- Duplicate provider transaction IDs are rejected per school and payment method
  (`UniquePaymentReference` validation + unique index
  `payments_school_method_reference_unique`); nullable references are unrestricted.
- Manual verification / rejection by a user holding **`finance.verify`**.
- Rejected payments can have their provider transaction ID released by a verifier
  (`POST /finance/payments/{payment}/release-reference`), freeing it for reuse without
  changing the rejected status or reason (audited).
- Receipt numbering on verification and PDF receipt download.
- Invoice recalculation using **verified payments only**.
- Encrypted per-school integration rows for payment providers
  (`integrations` where `type = payment`) storing `merchant_id`, `short_code`, `api_key`,
  `webhook_secret`, `base_url`, `initiate_path`, `verify_path`.
- **Driver layer** (`app/Services/Payments`):
  - `PaymentGateway` interface (`name`, `mode`, `initiate`, `verifySignature`,
    `parseCallback`, `reconcile`).
  - `HttpPaymentGateway` (live): configurable `base_url` + `initiate_path` (default
    `payments/initiate`) + `verify_path` for reconciliation (default `payments/verify`),
    bearer `api_key`, `merchant_id`, `short_code`. It never verifies a payment. It expects
    the school's configured provider endpoint; **provider-specific Telebirr/CBE Birr/eBirr
    wire formats still need the official API documents** — treat it as a generic adapter
    contract ready for a credential/driver swap.
  - `SandboxPaymentGateway`: returns `status = sandbox_initiated`, `redirect_url = null`,
    `provider_reference = SBX-...`; makes no network request; `reconcile()` reports
    `sandbox_no_ledger`.
  - `PaymentManager`: supports online providers `telebirr`, `cbe_birr`, `ebirr_kafi`,
    `ebirr_coopay`. Live requires complete `base_url`, `api_key`, `merchant_id`,
    `webhook_secret`; sandbox requires `webhook_secret`. Live gateways take precedence over
    sandbox. Mode `test` never resolves to a gateway.
  - `PaymentService::initiateOnlinePayment()` creates only a **pending** `Payment`
    (method = provider slug, `provider_transaction_id` from the gateway, `PAY-...`
    reference, payer phone, `submitted_by`, audit `finance.payment_initiated`) and returns
    `payment`, `gateway`, `mode`, `status`, `redirect_url`, `provider_reference`, `message`.
    Used by `POST /api/v1/portal/student/invoices/{invoice}/payments/initiate` and
    `POST /api/v1/portal/parent/children/{student}/invoices/{invoice}/payments/initiate`.
- **Payment callback webhook** `POST /payments/callback/{provider}` (outside web/API
  middleware):
  - Resolves an enabled live/sandbox integration by provider slug (`telebirr`,
    `cbe_birr`, `ebirr_kafi`, `ebirr_coopay`, or `sandbox:{provider}`) plus optional
    payload hints `school_id`, `school_code`, `merchant_id`; unknown → `404`, ambiguous →
    `422`.
  - Persists a `payment_webhooks` row with `school_id`, `provider`,
    `provider_transaction_id`, raw `payload`, `signature_valid`, `processed`, `error`.
    Invalid/missing `X-IEMS-Signature` (HMAC-SHA256 over raw body with `webhook_secret`,
    optional `sha256=` prefix) is stored with `signature_valid = false` and returns `400`
    without processing.
  - Unique `(provider, provider_transaction_id)` index
    `payment_webhooks_provider_transaction_unique` plus a pre-check makes duplicate
    callbacks idempotent (`200`, `data.duplicate = true`, no second row, no state change).
  - Normalizes statuses to `confirmed` / `failed` / `pending` / `unknown` (+ `invalid`
    for malformed JSON). Only a `confirmed` callback that matches a pending payment in the
    same school and provider by `provider_transaction_id` (or by `reference` when the
    stored transaction id is null) and passes amount (±0.01), currency, invoice number,
    reference and stored-transaction checks is recorded as processed. The payment stays
    **pending**; a missing `provider_transaction_id` may be attached; audit
    `finance.webhook_matched_pending_verification`. If the payment is already
    `verified`/`rejected`, no state change is applied (audit
    `finance.webhook_ignored_final_status`).
  - Every other valid callback (mismatch, unknown transaction, `failed`, `pending`,
    unsupported status) is **quarantined**: row stored with `processed = false` and an
    `error` reason, HTTP `202`, payment untouched, audit `finance.webhook_quarantined`.
    A `failed` callback never auto-rejects a payment.
- **Reconciliation command** `php artisan payments:reconcile {--school=} {--minutes=15}
  {--dry-run}`: inspects pending online payments older than N minutes (default 15) whose
  integration is enabled, calls the provider adapter's `reconcile()` (live HTTP
  `base_url` + `verify_path`; sandbox reports `sandbox_no_ledger`), and for provider
  findings `confirmed`/`failed` writes audit `finance.reconciliation_flagged` (unless
  `--dry-run`). **It never changes payment status.** Scheduled hourly at minute 15 with
  `withoutOverlapping()` in `routes/console.php`.
- **Sandbox commands/fixtures** (no network):
  - `php artisan sandbox:configure {--school=} {--type=payment|sms|both} {--payment-provider=telebirr} {--force}`
  - `php artisan payments:simulate-callback {--school=} {--payment=} {--provider=} {--transaction=} {--amount=} {--status=confirmed|failed|pending} {--reference=} {--invoice-number=} {--fixture=} {--bad-signature}`
  - Fixtures: `database/fixtures/payment-callback-success.json`,
    `database/fixtures/payment-callback-failed.json`.

**What does not exist / is not verified yet**

- No live money movement has been verified. Real Telebirr / CBE Birr / KaFi eBirr / Coopay
  eBirr credentials and official wire specifications are still pending provider
  authorization (see `KNOWN_ISSUES.md` K-03). `HttpPaymentGateway` is a generic
  contract-ready adapter; each provider may need a provider-specific adapter subclass
  (signature scheme, field names, initiate/verify response mapping) once official
  documentation is supplied. Endpoints are configured per school in
  `integrations.config` (`base_url`, `initiate_path`, `verify_path`), never hard-coded in
  views.
- No automatic verification (deliberately).
- No automatic ledger/invoice adjustment for refunds or scholarships. Administrative
  workflows exist (`finance.refunds.*`, `finance.scholarships.*`): refund requests target
  verified payments, reserve the refundable balance and require `finance.refund` to
  approve/reject; scholarships record percent/fixed discounts. Neither mutates payments or
  invoices automatically.

Therefore: **a payment is never marked verified without a human finance officer's decision.**
Callbacks and reconciliation can only attach evidence, flag discrepancies, or quarantine
records. That is a deliberate design choice, not a missing shortcut. Never "fix" it by
flipping a payment to `verified` automatically — that would create false financial records.

## 2. Data model involved

| Table | Purpose |
| --- | --- |
| `invoices` | Amount due, category (`school_fees`, `lms`, `library_fine`, `other`), status, balance |
| `payments` | Submitted payment: amount, method, reference, provider transaction id (unique per school + method when not null), status |
| `payment_webhooks` | Raw provider callbacks: `school_id`, `provider`, `provider_transaction_id`, `payload`, `signature_valid`, `processed`, `error`; unique `(provider, provider_transaction_id)` |
| `refunds` | Administrative refund requests/decisions (reserved balance; no ledger mutation) |
| `scholarships` | Administrative scholarship records (no automatic invoice adjustment) |
| `integrations` | Per-school provider credentials, `mode` (`test`, `sandbox`, `live`) and `is_enabled` |

`payments.status` values: `pending`, `verified`, `rejected`.

`invoices.status` is derived by `Invoice::recalculate()`:

```php
$verified = (float) $this->payments()->where('status', 'verified')->sum('amount');
$this->amount_paid = $verified;
$this->balance = max(0, round((float) $this->amount - $verified, 2));
$this->status = match (true) {
    $this->balance <= 0 => 'paid',
    $verified > 0 => 'partial',
    default => 'unpaid',
};
```

Pending, rejected and quarantined callbacks have **zero** effect on balances.

## 3. Current end-to-end flow (manual verification)

```
Student/guardian (portal/web/API)              Finance officer
─────────────────────────────────              ───────────────
Open invoice
Submit amount + method
+ reference / transaction id
(or initiate online/sandbox payment)
        │
        ▼
Payment created: pending  ───────────────────▶ Payments list (pending filter)
        ▲                                       Review reference / bank statement
        │ signed callback (optional)                 │
        │ matched + quarantined evidence      ┌──────┴───────────────┐
        └── still pending, never verified    ▼                      ▼
                                      Verify (finance.verify)  Reject (finance.verify)
                                      receipt number assigned  rejection_reason stored
                                      verified_at = now        status = rejected
                                      Invoice::recalculate()   invoice unchanged
                                             │
                                             ▼
                                      Receipt PDF available
```

Guard rails in code:

- Payment submission rejects amounts above `invoice.balance` or payments on a paid
  invoice, and rejects reuse of a provider transaction ID already recorded for that school
  and method (portal and API submissions use the same rule via `UniquePaymentReference`).
- Rejected payments retain their transaction ID until a verifier uses "Release reference"
  (`POST /finance/payments/{payment}/release-reference`, `finance.verify`), which clears
  `provider_transaction_id` on that rejected payment, audits
  `finance.payment_reference_released`, and lets the same ID be submitted again. The
  rejected payment keeps its status, rejection reason, reference and verifier.
- `FinanceService::verifyPayment()`/`rejectPayment()` refuse any payment whose status is
  not `pending`; the web `Finance\PaymentController` and API `Api\FinanceController` both
  delegate to them.
- Receipt download returns 404 unless the payment is verified.
- Portal routes check ownership: a student can only open their own invoice; a parent only a
  linked child's invoice (`PortalPaymentRequest` also re-checks the balance).

## 4. Configuration for manual/sandbox operation

1. Sign in as a school administrator (or ICT admin).
2. **Settings → Integrations** → type `payment`, provider `bank_transfer` (or another label),
   mode `test`, enabled.
   This records the school's chosen method for reporting; it does **not** enable online
   payment.
3. Finance officer records payments manually:
   **Finance → Invoices → (invoice) → Record payment**.
4. Verify from **Finance → Payments**.
5. To exercise the online/payment callback flow without real credentials:

```powershell
php artisan sandbox:configure --school=<id|code> --type=payment --payment-provider=telebirr
# In the student/parent portal (web or API), initiate an online payment for an invoice.
# The payment is created pending with an SBX-... provider reference.
php artisan payments:simulate-callback --school=<id|code> --status=confirmed
php artisan payments:simulate-callback --school=<id|code> --status=failed --fixture=payment-callback-failed.json
php artisan payments:reconcile --school=<id|code> --minutes=15
```

In test/sandbox mode nothing is sent to a real provider and no money moves; the UI copy
states this explicitly. Sandbox callbacks must still be signed; `--bad-signature`
demonstrates the `400` rejection path.

## 5. Provider contract and callback rules

### 5.1 Gateway contract

```php
namespace App\Services\Payments;

interface PaymentGateway
{
    public function name(): string;
    public function mode(): string;

    /** Ask the provider to start a payment. Never mark anything verified. */
    public function initiate(Invoice $invoice, array $intent): array;

    /** Verify a callback signature against the school's stored secret. */
    public function verifySignature(array $headers, string $rawBody, array $config): bool;

    /** Normalize the provider callback payload. */
    public function parseCallback(array $headers, string $rawBody, array $config): array;

    /** Query provider state for a pending payment. Never change status here. */
    public function reconcile(Payment $payment): array;
}
```

`SandboxPaymentGateway` and `HttpPaymentGateway` implement this today; both use the shared
`HandlesPaymentCallbacks` trait for HMAC verification and generic payload normalization.
Resolve gateways through `PaymentManager` (`gatewayFor()` for initiation,
`adapterForIntegration()` for callbacks/reconciliation). Only `type = payment`,
`is_enabled = true`, live with complete credentials or sandbox with `webhook_secret` yield a
usable gateway; otherwise surface the honest `unconfiguredReason()` message.

### 5.2 Callback route rules (implemented)

`POST /payments/callback/{provider}` is registered outside the `web` session/CSRF group in
`bootstrap/app.php` (name `payments.callback`). Rules, in order:

1. Resolve the integration by provider segment + school/merchant hints.
2. Persist the raw body into `payment_webhooks` with `signature_valid` computed before any
   business logic runs.
3. Invalid signature → return `400` and stop; never process.
4. Normalize the callback (`confirmed`, `failed`, `pending`, `unknown`, `invalid`) and
   reject malformed JSON into quarantine (`202`).
5. Duplicate callbacks are detected by the unique `(provider, provider_transaction_id)`
   index and return `200` idempotently.
6. Only `confirmed` callbacks can match a pending payment in the same school and provider
   by provider transaction id (or reference when the stored id is null), with amount,
   currency, invoice and reference consistency checked. Mismatches, unknown transactions,
   failed and pending callbacks are quarantined (`processed = false`, error reason, `202`,
   audit `finance.webhook_quarantined`) and never credit or verify anything.
7. A matched callback leaves the payment `pending` and may attach a missing provider
   transaction id; finance reviews and verifies/rejects manually. No auto-verification
   setting exists.

### 5.3 Reconciliation (implemented)

`php artisan payments:reconcile` (scheduled hourly at :15) queries the provider for pending
online transactions older than `--minutes` (default 15). It only flags findings for manual
review via audit `finance.reconciliation_flagged` (or prints them with `--dry-run`); it
never changes payment status. Sandbox integrations report `sandbox_no_ledger`. When live
adapters are extended for real providers, `reconcile()` must query the provider's verify
endpoint configured through `verify_path`.

### 5.4 Provider notes

| Provider | Config keys accepted | Notes |
| --- | --- | --- |
| Telebirr | `merchant_id`, `short_code`, `api_key`, `base_url`, `webhook_secret`, `initiate_path`, `verify_path` | H5/app payment APIs; requires merchant onboarding and a public HTTPS callback; official signature/payload mapping still pending authorization |
| CBE Birr | `merchant_id`, `api_key`, `base_url`, `webhook_secret`, `initiate_path`, `verify_path` | Requires CBE merchant agreement; provider adapter subclass may be required |
| KaFi eBirr | `merchant_id`, `api_key`, `base_url`, `webhook_secret`, `initiate_path`, `verify_path` | Aggregator-mediated |
| Coopay eBirr | `merchant_id`, `api_key`, `base_url`, `webhook_secret`, `initiate_path`, `verify_path` | Aggregator-mediated |
| Bank transfer | none | Permanently manual: reference + statement verification |

Do not hard-code provider endpoints in views. Endpoints belong in `integration.config` so each
school can point at its own merchant environment.

## 6. LMS access fee interaction

`LmsAccessService` creates an `lms` invoice (default 500 ETB, configurable per school) for
paid courses. A student can enrol in a paid course only when that invoice is `paid`, which
means at least one **verified** payment covers it. A pending portal submission, a sandbox
initiation, a signed callback or a reconciliation flag does not unlock the course. See
`SYSTEM_FLOWCHARTS.md` §7.

## 7. Security checklist for live integration

- [x] Credentials encrypted at rest (`integrations.config` cast) and never logged.
- [x] Callback signature verified against the stored secret before parsing business fields.
- [x] Raw callbacks persisted before processing (audit trail in `payment_webhooks`).
- [x] Recorded payments reject duplicate provider transaction IDs by unique index
  `(school_id, method, provider_transaction_id)` and validation; callbacks dedupe by
  unique index `(provider, provider_transaction_id)` before processing.
- [x] Rejected payments can have a mistaken provider transaction ID released by a verifier
  with an audit trail, without changing the rejected status.
- [x] Amount, currency, invoice, reference and school matched; mismatches quarantined.
- [x] No automatic `verified` transition without an explicit, audited school setting (none
  exists yet; callbacks never verify).
- [x] Every verification/rejection writes an `audit_logs` row; callback match/quarantine
  and reconciliation flags are audited with explicit `school_id`.
- [x] Receipt numbers remain unique (`payments.receipt_number` unique index).
- [x] Refunds never mutate a verified payment in place (administrative records only).
- [x] Integration secrets rotate through the settings UI / `sandbox:configure --force`,
  not SQL.
- [ ] Real provider-specific signature schemes and payload mapping (awaiting official
  Telebirr/CBE Birr/eBirr documentation and credentials before live use).

## 8. Testing without real credentials

- `PaymentSandboxWebhookTest` covers: sandbox initiation creates only a pending payment and
  makes no HTTP request; unconfigured initiation fails with `422`; signed confirmed callback
  stays pending + audited then finance verification is the only path to `verified`;
  duplicate callbacks are idempotent; mismatched amount/currency/invoice/reference,
  unknown, failed, pending, unsupported and malformed callbacks are quarantined without
  payment changes; invalid/missing signature and unknown integration are rejected before
  processing; callbacks for already-verified payments never change status; missing
  provider reference attachment by payment reference; `sandbox:configure` +
  `payments:simulate-callback` + fixtures; reconciliation reports `sandbox_no_ledger`
  honestly and live findings flag without changing status.
- `ApiV1Test` covers finance API submit/verify/reject/release, uniqueness, permissions and
  tenant isolation; `FinanceIntegrityTest` covers the web flows and DB uniqueness.
- Unit/feature-test new provider adapters with `Http::fake()` and assert failures never
  produce `verified`.

## 9. Failure modes and correct behaviour

| Situation | Correct behaviour |
| --- | --- |
| No payment integration configured | Online payment is unavailable (`422` with reason); manual methods still work |
| Integration in test mode | Never resolves to a gateway; manual methods still work |
| Provider returns error on initiation | `422` validation error; no payment created; no verified record |
| Callback with bad signature | `400`, raw row stored `signature_valid = false`, no processing |
| Callback for unknown transaction | Quarantined (`202`, `processed = false`, error); finance alerted via audit; no credit |
| Duplicate callback | Idempotent `200` no-op; unique index prevents second row |
| Amount/currency/invoice/reference mismatch | Quarantined (`202`); no payment change |
| Provider reports failed/pending | Quarantined; payment stays pending for finance review; never auto-rejected |
| Finance rejects a payment | Status `rejected` + reason; invoice unchanged; reference release + resubmission allowed |
| Verified payment then refund requested | Record a refund row; do not delete the payment |
| Sandbox payment initiated | Pending payment with `SBX-...` reference; no network call; no money moved |
