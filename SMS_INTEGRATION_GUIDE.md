# IEMS — SMS Integration Guide

## 1. Honest status

**Implemented and tested locally**

- Absence SMS generation from attendance registers, one message per absent student per
  session, with an idempotency key.
- Guardian phone verification gate: only guardians with `phone_verified_at` receive alerts.
- Configurable per-school template with placeholders.
- Database-backed outbox (`notification_outbox`) and queue job (`SendSmsJob`).
- Two live adapters: **Afromessage** and a **generic HTTP** gateway (HTTP behaviour covered
  by tests with `Http::fake()`; no live provider credentials exist in this environment).
- Per-attempt logging (`sms_logs`) with HTTP status, request payload, response body, error.
- Retry policy with backoff up to `max_attempts` (3).
- Honest failure state: `pending_configuration` when no live or sandbox gateway exists.
- Manual retry and cancel actions in the SMS screen.
- Settings "Send test SMS" action (`POST /settings/sms-test`, `sms.configure`): validates a
  phone number and optional message, creates an `sms.test` outbox row (`max_attempts = 1`),
  dispatches `SendSmsJob` and shows the recent `sms_logs` rows for the school. Outcomes are
  reported honestly as `accepted`, `sandbox_accepted`, `pending_configuration` or `failed`;
  the test never writes `delivered`.
- **Sandbox mode** (`integrations.mode = sandbox`, requires a non-empty `webhook_secret`):
  resolves to `SandboxSmsProvider` (name `sandbox:{provider}`), which never contacts a
  network gateway and records messages as `sandbox_accepted` with a random `SBX-...`
  message id. Live mode always takes precedence over sandbox when both are enabled.
- **Signed delivery-receipt webhook** `POST /sms/callback/{provider}` (registered outside
  the `web`/`api` middleware groups): verifies `X-IEMS-Signature` (or `X-Signature`,
  optional `sha256=` prefix) as HMAC-SHA256 over the raw request body using the school's
  encrypted `webhook_secret`, resolves the integration by provider slug (`generic_http`,
  `afromessage`, or `sandbox:...`) plus optional `school_id`/`school_code` payload hints,
  and appends an inbound `sms_logs` row for every attempt. Only a valid signed
  `delivered` receipt for an `accepted`/`sandbox_accepted` message moves it to
  `delivered` + `delivered_at` and audits `sms.delivery_confirmed`. Repeated receipts are
  logged `duplicate` (`200`, no-op); `failed`/pending/unknown statuses are logged `ignored`
  (`200`) and never regress or change the message status. Invalid signatures return `400`
  and are logged `invalid_signature` without processing; unmatched messages return `404`
  (`unmatched`); unknown/ambiguous integrations return `404` (`rejected`).
- **Provider contract** includes `sendBulk(array $messages): array`; the sandbox driver
  implements it and the live adapters loop `send()` for each message.
- **Bulk SMS campaign UI and audience filters (F-18)**:
  - Campaign composer/history/detail at `/sms/campaigns` (`SmsCampaignController`, routes
    `sms.campaigns.*`, permission `sms.campaigns` for create/preview/store/dispatch/destroy
    and `sms.view` for list/detail).
  - Audiences: `parents`, `teachers`, `staff`, and `students` (student portal accounts with
    a phone); filters: `grade_level_id`, `section_id`, `guardian_scope` (`primary|all`),
    `verified_only`, `student_status` (`active|all`) and `staff_status` (`active|all`).
    `SmsAudienceResolver` is tenant-scoped, normalizes phones (e.g. `09…`, `+251…`),
    de-duplicates recipients and reports `duplicates_skipped`, `missing_phone` and
    `invalid_phone` counts. Recipient preview is limited to 100 rows with a `truncated` flag.
  - `SmsSegmentCalculator` and the composer's live counter implement GSM-7 (160 chars single,
    153 concatenated; extension characters count 2) and switch the whole message to UCS-2
    (70/67) when any non-GSM character is present.
  - Drafts save/delete; dispatch re-resolves stored filters for drafts and queues recipients
    through `SmsCampaignService` + `SendSmsCampaignJob`. Each recipient becomes a
    `NotificationOutbox` row (`event_type = sms.campaign`, morph to `SmsCampaign`,
    idempotency `campaign:{campaign_id}:{sha1(normalized_phone)}`) processed in chunks of 50
    via `SmsProvider::sendBulk()`. Sandbox records `sandbox_accepted`; `delivered` only
    arrives through the signed receipt webhook. Without a provider, messages become
    `pending_configuration` (provider `none`, `attempts` incremented, logged). The campaign
    ends `dispatched` only when at least one message is accepted/`sandbox_accepted`,
    otherwise `failed` with an honest `failure_reason` and flash message. Only draft,
    scheduled or failed campaigns can be queued; queued/processing/dispatched campaigns
    cannot be re-dispatched.
  - **Scheduling (pass 9)**: the composer can save a campaign as `scheduled` with a future
    `scheduled_at` (UTC, migration `2026_12_16_181638_add_scheduling_to_sms_campaigns_table`).
    No recipient outbox rows are created until due. `php artisan sms:dispatch-scheduled
    {--school=} {--limit=50}` runs every minute in `routes/console.php` with
    `withoutOverlapping()`, re-resolves stored filters, and queues due campaigns through the
    same service/job path. A scheduled campaign can also be dispatched early or cancelled
    before it is queued (audited `sms.campaign_scheduled` / `sms.campaign_queued` /
    `sms.campaign_deleted`). Scheduled campaigns never bypass the switch or limits below.
  - **Per-school opt-in and rate controls (pass 9)**: `SmsCampaignLimits` reads
    `schools.settings` keys `sms_campaigns_enabled` (default `true`),
    `sms_campaign_max_recipients` (default `2000`) and `sms_campaign_daily_limit` (default
    `5000` recipient messages per calendar day, UTC), editable by users with
    `settings.manage` in Settings → School profile. Sending, scheduling, draft dispatch and
    scheduled dispatch are blocked when campaigns are disabled or over the per-campaign
    limit; the daily limit counts `sms.campaign` outbox rows created for the school today.
    Blocked immediate/draft requests return a validation error; the scheduler defers
    scheduled campaigns on `disabled`/`daily_limit` (leaving them `scheduled` for the next
    run) and marks a campaign `failed` with an audited `failure_reason` on permanent
    blockers (e.g. per-campaign limit lowered below the audience or no matching recipients).
    The composer and preview JSON expose the current school limits and remaining daily
    quota.
- **Local simulation commands** (no network):
  - `php artisan sandbox:configure {--school=} {--type=both|sms|payment} {--payment-provider=} {--force}`
    creates/updates an enabled sandbox integration with a generated `webhook_secret`
    (audit `sandbox.configured`). It refuses to overwrite an enabled live integration
    without `--force`.
  - `php artisan sms:simulate-delivery {--school=} {--outbox=} {--message-id=} {--status=delivered|failed|accepted} {--fixture=} {--bad-signature}`
    signs a payload with the stored sandbox secret and sends it through the real
    `SmsWebhookService` (fixture: `database/fixtures/sms-delivery-callback.json`).
  - `php artisan sms:simulate-bulk {--school=} {--count=1..50} {--to=} {--message=}`
    exercises `SandboxSmsProvider::sendBulk`, writes `sms.sandbox_bulk` outbox rows with
    `sandbox_accepted` and outbound `sms_logs`, audits `sms.sandbox_bulk_simulated`, and
    refuses when an enabled live SMS integration exists for the school.

**Not implemented / partial**

- **Bulk campaigns (F-18)**: campaign composer/audience filters/dedupe/segment counter/
  draft/dispatch/delivery-status history (pass 8) plus scheduling and per-school
  opt-in/rate controls (pass 9) are implemented; live provider delivery remains blocked by
  credentials (K-01). Scheduler-based deferral relies on the Laravel scheduler running
  every minute (`php artisan schedule:work` or cron `schedule:run`).
- Two-way SMS / inbound replies (the callback endpoint only handles delivery receipts).
- Provider-specific rate limiting or sender-ID registration checks.
- Real Ethio telecom / Afromessage live delivery has **not** been verified in this
  environment because no credentials/authorization exist yet. Provider-specific payload
  formats for Ethio telecom Bulk SMS are placeholders until the official API document is
  supplied; see `KNOWN_ISSUES.md` K-01.

## 2. Data model

### `notification_outbox`

| Column | Meaning |
| --- | --- |
| `idempotency_key` (unique) | `absence:{school_id}:{student_id}:{date}:{session_id}:{subject_id\|general}` |
| `event_type` | `attendance.absence`, `sms.test`, `sms.sandbox_bulk`, `sms.campaign` |
| `channel` | `sms` |
| `recipient_name`, `recipient_phone` | Guardian / test recipient |
| `body` | Rendered template |
| `template_slug` | `attendance_absence` |
| `notifiable_type`, `notifiable_id` | `AttendanceRecord` that triggered the message, or `SmsCampaign` for campaign recipients |
| `status` | See below |
| `provider`, `provider_message_id` | Gateway name (`afromessage`, `generic_http`, `sandbox:{provider}`) and its message id |
| `attempts`, `max_attempts` | Retry accounting (default max 3) |
| `last_error` | Most recent failure reason or pending-configuration explanation |
| `payload` | JSON context (`session_id`, `student_id`, `guardian_id`, `date`, or campaign id/name/recipient type/filter context) |
| `available_at` | Earliest time the job may run (retry backoff) |
| `submitted_at`, `delivered_at` | Set on acceptance / on a valid signed delivery callback |

### Status lifecycle

```
queued ──▶ processing ──▶ accepted ─────────────▶ delivered   (signed delivery callback only)
   │             │              │
   │             │              └─▶ sandbox_accepted ─▶ delivered (sandbox callback simulation)
   │             └──▶ failed              (attempts exhausted)
   ├──▶ pending_configuration             (no live/sandbox gateway; honest "not sent")
   └──▶ cancelled                         (approved correction removed the absence)
```

State is advanced only by `SendSmsJob`, a valid signed delivery callback, and the explicit
retry/cancel actions. Nothing marks a message `delivered` without a valid signed provider
receipt. A failed receipt is logged as evidence and never auto-fails an accepted message.

### `sms_logs`

One row per outbound attempt and one row per inbound callback: `provider`, `direction`
(`outbound|inbound`), `phone`, `body`, `status`, `http_status`, `request_payload`,
`response_body`, `error`. Inbound statuses: `delivered`, `duplicate`, `ignored`,
`invalid_signature`, `unmatched`, `rejected`. This is the audit trail for support calls.

## 3. Configuration

Options live per school in **Settings → Integrations** (`type = sms`), encrypted at rest:

| Field | Afromessage | Generic HTTP |
| --- | --- | --- |
| `endpoint` | optional (defaults to `https://api.afromessage.com/api/send`) | **required** (live) |
| `api_key` | **required** | optional bearer key |
| `sender_id` | optional `from` value | sent as `sender` field |
| `method` | POST | `POST` or `GET` |
| `auth_header` | — | e.g. `Authorization` |
| `auth_scheme` | — | e.g. `Bearer` |
| `message_id_path` | — | dot path to the message id in the JSON response, e.g. `data.id` |
| `to_field`, `message_field`, `sender_field`, `extra` | — | payload field mapping (JSON stored in config) |
| `webhook_secret` | required for delivery callbacks | required for delivery callbacks |

Modes:

- `test` — stored but never resolves to a provider; queued messages become
  `pending_configuration` with an explanation.
- `sandbox` — local simulation only. Requires a supported provider and a non-empty
  `webhook_secret`; resolves to `SandboxSmsProvider`. No network request is made.
- `live` — resolves to the real adapter when adapter-specific credentials are present.

`SmsManager::providerFor()` prefers an enabled live provider and falls back to sandbox.
`SmsManager::unconfiguredReason()` explains honestly why no provider resolved. Sandbox mode
is never reported as live; `sandbox_accepted` is never displayed as `delivered`.

### Sandbox setup (local)

```powershell
php artisan sandbox:configure --school=<id|code> --type=sms
# sends a test SMS from Settings (creates a sandbox_accepted row) or simulate bulk:
php artisan sms:simulate-bulk --school=<id|code> --count=3
# simulate a signed delivery receipt for the latest sandbox_accepted message:
php artisan sms:simulate-delivery --school=<id|code> --status=delivered
# or with an explicit outbox row / fixture / bad signature:
php artisan sms:simulate-delivery --school=<id|code> --outbox=12 --fixture=sms-delivery-callback.json
php artisan sms:simulate-delivery --school=<id|code> --outbox=12 --bad-signature
```

The generated webhook secret is shown in the command output and stored encrypted in the
integration config. Treat it as a local-only secret.

## 4. Queue

`AttendanceAlertService` dispatches `SendSmsJob` when an outbox row is first created. The job:

- loads the row without the tenant scope (it runs outside a request),
- skips rows already `accepted`, `sandbox_accepted`, `delivered` or `cancelled`,
- respects `available_at` (retry backoff),
- increments `attempts`, sets `processing`,
- resolves a live or sandbox provider or records `pending_configuration`,
- on success stores `provider_message_id`, `submitted_at` and status `accepted` (live) or
  `sandbox_accepted` (sandbox),
- on failure retries with `now + attempts × 5 minutes` up to `max_attempts`, then `failed`.

Run a worker:

```powershell
php artisan queue:work --sleep=3 --tries=1 --timeout=60
```

`--tries=1` is intentional: the job owns its retry policy. Without a worker, rows remain
`queued` — this is visible in the SMS screen and is correct behaviour, not a bug.

Queue health is monitored read-only by `php artisan queue:health` (scheduled every 15 minutes
with `withoutOverlapping()`; `--json`, `--pending-minutes=15`, `--failed-threshold=1`,
`--fail-on-warning`): it warns/logs (warning codes only, no payloads) for stale pending jobs,
reserved jobs older than `retry_after`, failed jobs at/above threshold and unmonitorable
drivers without changing queue state, and exits failure only with `--fail-on-warning` when
warnings exist. Platform → Queue health also shows pending/reserved/delayed counts, oldest
waiting/reservation timestamps and failed-job retry/forget controls (`platform.queue.manage`);
a running worker is still required, the check never restarts a worker and retries do not
guarantee delivery (K-62). Pass 44 (cached reports index summary) makes no SMS, queue or
callback changes; cached report summaries are ephemeral/rebuildable and never record
delivery or delivery status. Pass 45 (CSS contrast palette/tests) makes no SMS, queue or
callback changes either. Pass 46 (MariaDB CI database job and portable backup test) makes no
SMS, queue or callback changes either; it only verifies the full suite on MariaDB 10.11.
Pass 47 (exam marks CSV import wizard) also makes no SMS, queue or callback changes; it is a
synchronous web-only marks import with no notifications or SMS dispatch. Pass 48 (guardians
CSV import wizard) also makes no SMS, queue or callback changes; it links guardians
synchronously without notifications or SMS dispatch and leaves guardian phone verification
unverified. Pass 49 (custom report builder) makes no SMS, queue or callback changes either;
CSV snapshots are written to local disk only, are never emailed or uploaded, and
`reports:run-scheduled` runs on the scheduler without queueing jobs. Pass 50 (scheduled report
delivery) makes no SMS provider or callback changes either; opt-in scheduled snapshots reuse
the existing `SendEmailJob`/`SchoolNotificationMail` email attachment queue plumbing for
email delivery and upload off-site files through a filesystem disk, audited as
`report.delivery_*` with honest `unconfigured`/failure states and no SMS dispatch. Pass 51
(explicit finance adjustment ledger records) makes no SMS, queue or callback changes;
adjustment entries are explicit finance ledger rows with no notifications or SMS dispatch.

Bulk campaigns dispatch `SendSmsCampaignJob` on the same queue. It marks recipient rows
`processing`, increments `attempts` before calling `sendBulk()` in chunks of 50, records each
result (`accepted`/`sandbox_accepted`/`pending_configuration`/`failed`) with `sms_logs`
evidence, and finalizes the campaign as `dispatched` only if at least one message was
accepted; otherwise it becomes `failed` with `failure_reason`. Campaign statuses are
`draft`, `scheduled`, `queued`, `processing`, `dispatched` and `failed` (`sms_campaigns`).
Drafts and scheduled campaigns can be dispatched later (or early); campaigns already
queued/processing/dispatched cannot be re-dispatched.

Scheduled campaigns are picked up by `php artisan sms:dispatch-scheduled`, registered in
`routes/console.php` as `everyMinute()->withoutOverlapping()`. Run the scheduler with
`php artisan schedule:work` in development or the standard cron entry
`* * * * * php artisan schedule:run` in production alongside the queue worker. The command
only selects due `scheduled` campaigns (`scheduled_at <= now()`), optionally filtered by
`--school=<id|code>`, and processes up to `--limit=50` per run. Temporary blockers
(campaigns disabled for the school, or the daily recipient limit reached) leave the
campaign `scheduled` to be retried on the next run; permanent blockers (no matching
recipients, per-campaign limit exceeded) mark it `failed` with an audited `failure_reason`.

## 5. Adding a school

1. Obtain gateway credentials and register the school's sender ID with the provider.
2. **Settings → Integrations**: provider, mode `live`, enabled, credentials and
   `webhook_secret`; save.
3. Test with a real staff/guardian phone you control:
   - create a guardian with a verified phone for a test student,
   - mark that student absent in a register,
   - run the queue worker,
   - confirm the message arrives and the outbox row shows `accepted` with a provider
     message id.
4. Configure the provider to call `POST {APP_URL}/sms/callback/{provider}` with the
   `X-IEMS-Signature` HMAC-SHA256 header (or adapt the provider's signature verification in
   the adapter once the official specification is available).
5. If the provider returns an error, inspect `last_error` and the `sms_logs` request/response.

Never switch to live mode with placeholder credentials: every message will fail and be
retried before ending `failed`, wasting the school's SMS credit. Until provider
authorization arrives, use `sandbox` mode locally.

## 6. Adding a new provider

1. Create `app/Services/Sms/Providers/YourProvider.php` implementing
   `App\Services\Sms\SmsProvider`:

   ```php
   public function name(): string;                        // stable slug
   public function send(string $to, string $message): SmsResult;
   public function sendBulk(array $messages): array;      // array of SmsResult
   public function verifyCallbackSignature(array $headers, string $rawBody, array $config): bool;
   public function parseCallback(array $headers, string $rawBody, array $config): array;
   ```

   The shared `HandlesSmsCallbacks` trait provides the generic HMAC verification and
   payload normalisation; override for provider-specific schemes when documentation is
   available. A provider-specific `parseCallback` must return at least
   `['provider_message_id' => ..., 'status' => 'delivered'|'failed'|'pending'|..., 'phone' => ...]`.

2. Return `SmsResult::accepted($messageId, $httpStatus, $responseBody)` only when the
   provider has acknowledged the submission. Return `SmsResult::failed(...)` for any other
   outcome, including exceptions (`try/catch` around the HTTP call). Sandbox mode uses
   `SmsResult::sandboxAccepted(...)`.
3. Register the provider in `SmsManager::providerFor()` / `providerForIntegration()` behind
   the live-mode/credential check, and add the slug to `SettingsController::SMS_PROVIDERS`.
4. Add the provider key to the Settings provider list and any `config` defaults.
5. Test with `Http::fake()`: assert the request shape, both result branches, and callback
   signature/parse behaviour.

Do not throw from `send()`; a thrown exception bypasses the adapter's honest error message.

## 7. Delivery receipts

Implemented as described in Section 1:

1. Route `POST /sms/callback/{provider}` is outside CSRF/session middleware
   (`bootstrap/app.php`).
2. The integration is resolved from the provider segment (`sandbox:` prefix supported)
   and optional `school_id`/`school_code` hints; enabled live and sandbox integrations are
   considered, and ambiguous matches are rejected.
3. Signature verification uses `integrations.config.webhook_secret`; failures are logged
   as `invalid_signature` and return `400`.
4. Matching is by `provider_message_id` within the school and provider; a match updates
   `accepted`/`sandbox_accepted → delivered` with `delivered_at` inside a transaction and
   appends an inbound `sms_logs` row.
5. Idempotency: repeated `delivered` receipts are logged `duplicate` with no change; late
   `failed`/pending/unknown receipts are logged `ignored` and never regress status.

Until a valid receipt is recorded, treat `accepted`/`sandbox_accepted` as "handed to the
gateway (or sandbox)", never as "received by the parent". Communication to school staff
must use that language.

## 8. Message template

Default (created at provisioning, editable in Settings):

```
Dear Parent/Guardian, your child {student_name} was marked ABSENT on {date} from
{subject_name}, {grade_name} {section_name}, at {school_name}. Please contact the school for
further information.
```

Placeholders: `{student_name}`, `{date}` (`d M Y`), `{subject_name}` (falls back to `class`),
`{grade_name}`, `{section_name}`, `{school_name}` (falls back to "the school").

Keep messages under ~160 characters where possible to avoid multi-part billing. Note that
longer messages are submitted as-is; the gateway splits or rejects them according to its own
rules.

## 9. School-level controls

| Control | Effect |
| --- | --- |
| `settings.attendance_absence_alert = false` | No outbox rows are created; no SMS is sent (correction approvals included) |
| Template `is_active = false` | Falls back to the built-in default body; sending continues |
| Guardian `phone_verified_at = null` | Guardian is skipped; absence still recorded |
| Student `status != active` | Skipped |
| Approved correction to present/excused | Queued/processing/pending rows are `cancelled` |

## 10. Troubleshooting

| Symptom | Check |
| --- | --- |
| `0 absence alert(s) queued` | No absent records, no verified guardians, or the school toggle is off |
| Status `pending_configuration` | Read `last_error`; configure/enable a live or sandbox integration (sandbox needs a webhook secret) |
| Status `sandbox_accepted` | Expected in sandbox mode; no real SMS was sent. Run `sms:simulate-delivery` to test the receipt path |
| Status `failed` | Inspect `sms_logs` for HTTP status and response body; fix credentials/endpoint; use Retry |
| Rows stuck `queued` | No queue worker running, or `available_at` is in the future (backoff) |
| Message not received but `accepted` | Gateway accepted but delivery failed downstream; wait for a delivery receipt or check the provider's report |
| Callback returns 400 | Signature header missing or HMAC mismatch; check `webhook_secret` and raw body signing |
| Callback returns 404 | Unknown/ambiguous integration or no outbox message matches `provider_message_id`; inspect inbound `sms_logs` |
| Duplicate messages | Should not happen (`idempotency_key` unique). Investigate manual re-creation |
| Wrong phone format | Afromessage adapter normalises `09…`, `251…`, `+251…`; generic adapter sends verbatim |

## 11. Cost and operational notes

- Each attempt can be billed by the gateway, including retries. Verify credentials before
  enabling live mode.
- Keep `max_attempts` low (default 3) for absence alerts; stale alerts lose value.
- The outbox is the source of truth for "what was attempted"; `sms_logs` is the evidence.
- Back up `notification_outbox` and `sms_logs` with the rest of the database
  (`BACKUP_AND_RECOVERY_GUIDE.md`).
- Use the campaign composer's GSM-7/UCS-2 segment counter before dispatch; each concatenated
  segment is typically billed separately, and non-GSM characters (e.g. Amharic) switch the
  whole message to UCS-2 with a much smaller per-segment limit.
- Per-school campaign controls in Settings → School profile (`sms_campaigns_enabled`,
  `sms_campaign_max_recipients`, `sms_campaign_daily_limit`) limit recipient volume per
  campaign and per UTC calendar day; they count recipient messages queued in
  `notification_outbox` (`event_type = sms.campaign`) for that school, not gateway billing
  segments. Raise them deliberately if a school needs larger sends.
