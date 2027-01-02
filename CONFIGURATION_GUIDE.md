# IEMS — Configuration Guide

Configuration is split into three layers:

1. **Environment** (`.env`) — server, database, queue, session, mail.
2. **Platform** — super administrator account, schools, cross-school context, platform name,
   support contacts and maintenance notice (`Platform → Settings`, stored in
   `system_settings`, requires `platform.settings.manage`).
3. **School settings** — profile, grading, promotion thresholds, attendance follow-up
   thresholds, LMS fee, student number format, finance payment instructions/contact, SMS and
   email templates and integrations,
   all editable inside the application by users with the right permission.

## 1. Environment variables

| Variable | Required | IEMS value | Notes |
| --- | --- | --- | --- |
| `APP_NAME` | yes | `Integrated Education Management System` | Default application name; the layout page title uses the stored `platform_name` from platform settings when set |
| `APP_ENV` | yes | `local` / `production` | Production must be `production` |
| `APP_DEBUG` | yes | `true` locally, `false` in production | Never enable in production |
| `APP_URL` | yes | `http://localhost/iems/public` locally | Used by `asset()`, PDF links and redirects |
| `APP_KEY` | yes | generated | `php artisan key:generate` |
| `DB_CONNECTION` | yes | `mysql` | SQLite works only for the test suite |
| `DB_HOST`/`DB_PORT`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD` | yes | XAMPP defaults | See `INSTALLATION_GUIDE.md` |
| `SESSION_DRIVER` | yes | `database` | Sessions survive restarts and are shared across workers |
| `QUEUE_CONNECTION` | yes | `database` | Required for SMS; `sync` runs jobs inline |
| `CACHE_STORE` | recommended | `database` | File cache is also fine |
| `LOG_CHANNEL` / `LOG_LEVEL` | optional | `stack` / `debug` (`warning` in production) | `storage/logs/laravel.log` |
| `MAIL_*` | recommended | defaults (`log`) | Email channel is implemented and queued. With `MAIL_MAILER=log` (or `array`, missing SMTP host, SMTP username without password, or empty `MAIL_FROM_ADDRESS`) queued email is recorded as `unconfigured` with a reason, never `sent`. Configure SMTP for real delivery |
| `FILESYSTEM_DISK` | no | `local` | Private LMS files are stored on `local`; logos use `public` |
| `BACKUP_PATH` | no | `storage/app/backups` | Directory for `db:backup` output; keep outside `public/` |
| `BACKUP_KEEP` | no | `7` | Number of newest database backups retained; older `iems-*` files are pruned |
| `BACKUP_DB_ENCRYPT` | no | `true` | Encrypt database dumps by default as `.sql.enc`/`.sqlite.enc` (`IEMSENC2` authenticated AES-256-GCM frames; legacy `IEMSENC1` readable); set `false` for plain `.sql`/`.sqlite` |
| `DB_DUMP_BINARY` | no | `mysqldump` | Full path to `mysqldump` if not on PATH (e.g. `C:\xampp\mysql\bin\mysqldump.exe`) |
| `BACKUP_FILES_PATH` | no | `storage/app/backups/files` | Directory for `backup:files` archives; keep outside `public/` |
| `BACKUP_FILES_KEEP` | no | `7` | Number of newest files archives retained (`iems-files-*` and sidecars) |
| `BACKUP_FILES_ENCRYPT` | no | `true` | Encrypt files archives as `.zip.enc` (`IEMSENC2` authenticated AES-256-GCM frames); set `false` for plain zip only |
| `BACKUP_ENCRYPTION_KEY` | recommended | falls back to `APP_KEY` | Shared database/files-backup encryption key; keep it separately from backups. Changing it makes older `.sql.enc`, `.sqlite.enc` and `.zip.enc` archives unreadable |
| `BACKUP_OFFSITE_DISK` | no | empty (off) | Name of a filesystem disk in `config/filesystems.php` (e.g. `s3`) for off-site copies of database dumps and files archives |
| `BACKUP_OFFSITE_PATH` | no | `backups/files` | Remote path prefix for off-site files archives and `.sha256` sidecars |
| `BACKUP_OFFSITE_DATABASE_PATH` | no | `backups/database` | Remote path prefix for `db:backup` dumps and `.sha256` sidecars when `BACKUP_OFFSITE_DISK` is set (`--no-offsite` skips) |
| `REPORT_OFFSITE_DISK` | no | empty (off) | Pass 50: name of a filesystem disk in `config/filesystems.php` for off-site copies of scheduled custom report snapshots (with `.sha256` sidecars); empty disables off-site report upload and scheduled delivery fails honestly when a definition opts in without a configured disk (`config/reports.php`) |
| `REPORT_OFFSITE_PATH` | no | `reports` | Pass 50: remote path prefix for scheduled custom report snapshot uploads (`{path}/{school_id}/definition-{id}/{filename}` plus `.sha256`; `config/reports.php`) |
| `AUDIT_RETENTION_DAYS` | no | `365` | Audit entries older than this many days are removed by the scheduled `audit:prune` command; values below the 30-day minimum are refused unless `--force` is passed |
| `AUDIT_EXPORT_MAX_ROWS` | no | `10000` | Maximum matching rows per audit CSV export (`GET /audit/export`); requests may lower it with `limit` and page with `after_id` (response headers `X-IEMS-Export-Limit`, `X-IEMS-Export-Truncated`, `X-IEMS-Export-Next-After-Id`); values below 1 are treated as 1 |
| `UPLOAD_SCANNER_COMMAND` | no | empty (built-in checks only) | Optional external malware scanner command (e.g. `clamdscan --no-summary {file}`); `{file}` is replaced with the shell-escaped uploaded temp path; built-in content/signature/script/archive-entry checks always run first, and any non-zero exit, timeout or execution error rejects the upload (fail closed) |
| `UPLOAD_SCANNER_TIMEOUT` | no | `30` | Seconds allowed for the external scanner process before the upload is rejected |
| `CSP_REPORT_ONLY` | no | `false` | When `true`, responses carry the full policy as `Content-Security-Policy-Report-Only` instead of the enforcing `Content-Security-Policy` (including error responses); keep `false` in production once rollout is complete |
| `TRUSTED_PROXIES` | no | empty (none) | Comma-separated reverse-proxy IP addresses (`config/trustedproxy.php`) whose `X-Forwarded-*` headers Laravel trusts; configured proxies forwarding `X-Forwarded-Proto: https` enable HSTS, untrusted forwarded headers are ignored |
| `SANCTUM_TOKEN_EXPIRATION` | no | `43200` (30 days) | API bearer-token lifetime in minutes (`config/sanctum.php` `expiration`); login responses return `expires_at`; `0` disables expiry; `sanctum:prune-expired --hours=24` runs daily at 02:30 to delete tokens expired for more than a day |
| `ANALYTICS_CACHE_TTL` | no | `300` | Seconds to cache the web `/analytics` dashboard, API `/api/v1/analytics/overview` and (pass 44) reports index summary aggregates per school and academic year (`config/analytics.php`; `0` or negative disables caching and always computes live). `.env.example` ships a commented optional entry; cached pages show their computed time and a **Refresh now** link (`?refresh=1`) to recompute, and the API overview accepts `?refresh=1` and reports `data.cached`. Normal Eloquent writes bump the school's cache generation (`AnalyticsCacheInvalidator`) so the next request recomputes live; raw SQL/query-builder bulk writes can lag until TTL/Refresh. CSV report exports remain streaming live/uncached; remaining limits K-63 |

Nothing else needs to be added to `.env`. Provider credentials are **not** stored there;
they are entered per school under Settings → Integrations and encrypted at rest
(`integrations.config` uses the `encrypted:array` cast).

After changing `.env` in production, run `php artisan config:cache`. Locally, use
`php artisan config:clear` to avoid stale caches.

## 2. Platform configuration

### 2.1 Super administrator

Created by `AccessControlSeeder`:

| Username | Password | Notes |
| --- | --- | --- |
| `admin` | `Admin@12345` | `must_change_password` is set; change it immediately |

The account holds the `super_admin` role (all permissions). Additional platform roles exist:
`multi_school_admin` (platform reports, analytics, users view, audit, announcements).

Change the bootstrap password before exposing the application. The seeder is idempotent and
will not reset an existing password.

### 2.2 School registration defaults

`SchoolProvisioner` writes these `schools.settings` values when a school is registered:

| Key | Default | Meaning |
| --- | --- | --- |
| `currency` | `ETB` | Display currency (only ETB accepted by the UI) |
| `currency_position` | `before` | Formatting hint |
| `lms_access_fee` | `500` | LMS access invoice amount in ETB |
| `lms_billing_period` | `annual` | Invoice period label |
| `lms_fee_required_for_paid_courses` | `true` | Paid courses require a paid LMS invoice |
| `promotion_min_average` | `50` | Promotion average threshold |
| `promotion_min_attendance` | `75` | Promotion attendance threshold (%) |
| `attendance_absence_alert` | `true` | Automatic absence SMS enabled |
| `locale` | `en` | UI locale (only `en` shipped) |
| `student_number_format` | `{CODE}-{YEAR}-{SEQ:4}` | Permanent student number pattern |

Provisioning also creates the default grading scale, the absence SMS and email templates and
an audit row, all inside one transaction.

`student_number_format` is editable on the Settings screen (F-04) with a live preview.
Supported tokens: `{CODE}`, `{YEAR}`, `{SEQ}` or `{SEQ:N}` (zero-padded sequence of width
N, 1–10; bare `{SEQ}` means 4 digits). Allowed characters are `A-Z0-9_-/.:{}`, maximum 60
characters after upper-casing; unknown placeholders and missing sequence tokens are rejected.
The sequence is stored in `settings.student_number_seq` and increments under a row lock, so
numbers never repeat. **Once any student number has been issued** (`student_number_seq > 0`
or any student row, including archived ones, exists) the format is locked: the screen shows
a lock notice, and submitting a different format returns a validation error while re-saving
the current format remains allowed.

### 2.3 School context

Platform administrators see a **Enter school** action on each school. That writes
`session('active_school_id')`; every tenant query is then scoped to that school. **Exit school**
clears it and returns to platform-wide reporting. School accounts never use this switch; they
are always scoped to their own `school_id`.

### 2.4 Platform settings (Platform → Settings, pass 11)

The platform settings screen (`/platform/settings`) requires `platform.settings.manage` inside
the platform route group (in practice `super_admin` / `multi_school_admin`) and writes to the
`system_settings` key/value table:

| Key | Validation | Effect |
| --- | --- | --- |
| `platform_name` | required, ≤80 | Replaces `APP_NAME` in every page `<title>` |
| `support_email` | optional, valid email, ≤150 | Recorded platform support contact |
| `support_phone` | optional, ≤30 | Recorded platform support contact |
| `maintenance_notice` | optional, ≤500 | When non-empty, rendered as a dismissible warning banner on every signed-in page; clearing it hides the banner. It never changes access control |

Every save audits `platform.settings_updated` with the old and new values.

## 3. School settings (Settings screen)

Requires `settings.view` to open and `settings.manage` to save the profile block.

### 3.1 School profile

| Field | Validation |
| --- | --- |
| `name` | required, ≤150 |
| `description` | optional, ≤2000 |
| `telephone` | optional, ≤30 |
| `official_email` | optional, valid email |
| `website` | optional, valid URL |
| `address` | required, ≤255 |
| `city`, `region`, `principal_name` | optional |
| `logo` | JPEG/PNG/WebP, ≤2 MB; stored on the `public` disk and served via `public/storage` |

### 3.2 Operational settings

| Field | Default | Effect |
| --- | --- | --- |
| `promotion_min_average` | 50 | Below this average the promotion proposal becomes **repeat** |
| `promotion_min_attendance` | 75 | Below this attendance rate the proposal becomes **repeat** |
| `lms_access_fee` | 500 | Amount of the auto-generated `lms` invoice |
| `lms_fee_required_for_paid_courses` | on | When off, paid courses can be enrolled without an LMS invoice |
| `attendance_absence_alert` | on | When off, submitting an absence creates no outbox row and sends nothing |
| `attendance_followup_min_rate` | 75 | Pass 60: minimum attendance rate (%) before a student is flagged for follow-up (0–100; optional field preserving prior/default value when omitted) |
| `attendance_followup_absence_rate` | 20 | Pass 60: absence rate (%) above which a student is flagged for follow-up (0–100; optional field preserving prior/default value when omitted) |
| `attendance_followup_consecutive_absences` | 3 | Pass 60: consecutive absence days that trigger follow-up (0–365; `0` disables the streak trigger; optional field preserving prior/default value when omitted) |
| `currency` | ETB | Only ETB allowed by the form |

These thresholds are snapshotted into `promotion_records.criteria_snapshot` at decision time,
so changing them later does not rewrite history.

### 3.3 SMS template

Requires `sms.configure`. One template slug is supported: `attendance_absence` (channel
`sms`). Editable fields: `name`, `body` (≤1000), `is_active`.

Supported placeholders (rendered by `AttendanceAlertService::render`):

| Placeholder | Value |
| --- | --- |
| `{student_name}` | Student full name |
| `{date}` | Session date (`d M Y`) |
| `{subject_name}` | Subject name, or `class` when the session has no subject |
| `{grade_name}` | Grade level name |
| `{section_name}` | Section name |
| `{school_name}` | School name |

Deactivating the template falls back to the built-in default body — it does **not** disable
sending. Use `attendance_absence_alert` to disable sending.

Bulk SMS campaigns (`/sms/campaigns`, permission `sms.campaigns` for compose/dispatch and
`sms.view` for list/detail) use a free-text message (`body`, ≤1000 chars) with a live
GSM-7/UCS-2 segment counter, not the absence template. Users pick an audience (`parents`,
`teachers`, `staff`, `students`) and optional grade/section/guardian-scope/verified/status
filters; the preview shows dedupe/missing/invalid phone counts. Drafts can be saved and
dispatched later. Campaigns can also be scheduled for a future UTC `scheduled_at`; the
`sms:dispatch-scheduled` command queues due campaigns when the scheduler runs (every minute,
`withoutOverlapping()`), and a scheduled campaign can be dispatched early or cancelled.
Dispatch uses the school's resolved SMS integration through the provider `sendBulk`
contract; without a provider, messages become `pending_configuration` and the campaign ends
`failed` with `failure_reason` rather than claiming success.

Per-school campaign controls live in the School profile settings (`settings.manage`):
`sms_campaigns_enabled` (default `true`; when unchecked/disabled, drafts still save but
sending, scheduling and dispatching are blocked and due scheduled campaigns are deferred),
`sms_campaign_max_recipients` (default `2000` per campaign) and `sms_campaign_daily_limit`
(default `5000` campaign recipient messages per UTC calendar day, counted from
`sms.campaign` outbox rows). Limits are enforced when sending, scheduling, dispatching a
draft and by the scheduler (`disabled`/`daily_limit` defer scheduled campaigns; permanent
blocks such as exceeding the per-campaign limit or no matching recipients mark them
`failed` with an audit trail). The composer and `GET /sms/campaigns/preview` expose the
school's limits and remaining daily quota.

The SMS delivery card also has a **Send test SMS to** form (`POST /settings/sms-test`,
requires `sms.configure`, `to_phone` + optional `message` up to 320 chars) and lists the
last five `sms_logs` rows for the school. Each test creates an `sms.test` outbox row with
`max_attempts = 1` and dispatches `SendSmsJob`. The flash message reports the honest
outcome: `accepted` (gateway acknowledged; not `delivered`), `sandbox_accepted` (local
sandbox only; nothing sent — use `php artisan sms:simulate-delivery` to simulate a receipt),
`pending_configuration` (no live or sandbox provider for this school), `failed` (gateway
error, no retry) or `queued` (worker has not run yet). `settings.sms_test_queued` is
audited.

### 3.4 Email template and delivery

Requires `settings.manage`. One school-scoped template (`notification_templates` with
`channel = email`, slug `attendance_absence`) has `name`, `subject`, `body` and `is_active`.
Subject and body both support the `{student_name}`-style placeholders listed above; inactive
templates are skipped by `EmailNotifier::queueTemplate()` and no email is queued. The
Settings delivery card shows the active mail transport diagnostics (`EmailManager::unconfiguredReason()`),
a **Send test email** form (`POST /settings/email-test`) and the last five `email_logs`
rows. Queued email is sent by `SendEmailJob` (3 attempts with 5/10-minute delays) and is
only marked `sent` after the configured mailer accepts it; with the default `log` mailer it
is logged as `unconfigured`, never faked. Configure `MAIL_MAILER=smtp` (or another real
transport with complete credentials) for live delivery.

### 3.5 Integrations

Requires `integrations.manage`. One row per `(school, type, provider)` in `integrations`,
with `is_enabled`, `mode` (`test|sandbox|live`) and an encrypted `config` JSON.

SMS providers: `afromessage`, `generic_http`.
Payment providers: `cbe_birr`, `telebirr`, `ebirr_kafi`, `ebirr_coopay`, `bank_transfer`
(online gateways resolve for the four online providers; `bank_transfer` remains a manual
label; see `PAYMENT_INTEGRATION_GUIDE.md`).

Accepted config fields: `api_key`, `sender_id`, `endpoint`, `method` (`POST|GET`),
`auth_header`, `auth_scheme`, `message_id_path`, `merchant_id`, `short_code`,
`webhook_secret`, `base_url`, `initiate_path`, `verify_path`. Blank fields leave the stored
value unchanged, so secrets do not need to be re-typed to toggle the mode.

Modes:

- `test` — stored but never used to send or initiate anything; messages become
  `pending_configuration` and online payment initiation (portal web or API) returns a `422`
  explanation. Portal invoice pages show the unconfigured reason and keep the manual
  payment-reference form available.
- `sandbox` — local simulation only. Requires a supported provider and a non-empty
  `webhook_secret`. SMS resolves to `sandbox:{provider}` and records `sandbox_accepted`
  (`SBX-...` message ids); payments resolve to `SandboxPaymentGateway` (`SBX-...`
  references) and never contact a provider. Callbacks at
  `/sms/callback/sandbox:{provider}` and `/payments/callback/sandbox:{provider}` are signed
  with the stored secret.
- `live` — uses the real adapter when the required credentials are present. Live takes
  precedence over sandbox. Real Ethio telecom credentials are still pending authorization.

**Honesty rule:** no mode pretends to deliver or move money. Sandbox outcomes are labelled
`sandbox_accepted`/`sandbox_initiated`; live failures are recorded honestly; delivery is
only marked `delivered` after a valid signed callback; payments are only marked `verified`
by a finance officer.

Local sandbox helpers (no network):

```powershell
php artisan sandbox:configure --school=<id|code> --type=both --payment-provider=telebirr
php artisan sms:simulate-bulk --school=<id|code> --count=3
php artisan sms:simulate-delivery --school=<id|code> --status=delivered
php artisan payments:simulate-callback --school=<id|code> --status=confirmed
php artisan payments:reconcile --school=<id|code> --minutes=15 --dry-run
```

Fixtures live in `database/fixtures/` (`sms-delivery-callback.json`,
`payment-callback-success.json`, `payment-callback-failed.json`). `--force` on
`sandbox:configure` rotates the generated secret and resets an enabled live integration;
without `--force` the command refuses to overwrite an enabled live integration.

## 4. Academic configuration (Grades 7–12)

Requires `academic.manage` (view: `academic.view`).

| Entity | Key settings |
| --- | --- |
| Academic year | Name, start/end dates, `is_current`; one active year at a time |
| Academic term | Name, sequence, dates, `is_current` |
| Grade level | Name, numeric level 7–12 (hard-limited by validation; quick setup creates all six) |
| Section | Name, capacity, class teacher, classroom |
| Subject | Name, code, category, credit, max marks, pass marks |
| Classroom | Name, capacity, location |

The **quick setup** action creates the standard Grade 7–12 ladder in one click for a new
school. Grade level validation rejects values outside 7–12 on both create and update.
Approving a staff leave request automatically marks that staff member's attendance as
`On leave` for every date in the requested range (see the staff attendance screen). Grading rules (A–F, points, remarks) are editable in the same screen; the scale is
default per school and reused by report cards, transcripts and result summaries.

Default grading scale:

| Grade | Range | Point | Remark |
| --- | --- | --- | --- |
| A | 90–100 | 4.0 | Excellent |
| B | 80–89.99 | 3.0 | Very Good |
| C | 70–79.99 | 2.0 | Good |
| D | 60–69.99 | 1.0 | Satisfactory |
| E | 50–59.99 | 0.5 | Needs Improvement |
| F | 0–49.99 | 0 | Fail |

## 5. Finance configuration

| Setting | Where | Default |
| --- | --- | --- |
| Fee types | Finance → Fees | Must be created per school; category options include `tuition`, `registration`, `examination`, `transport`, `boarding`, `uniform`, `library`, `lms`, `other` |
| Fee structures | Finance → Fees | Amount, billing period, due date per year/grade |
| Invoice categories | Finance → Invoices | `school_fees`, `lms`, `library_fine` (unpaid fines for overdue library returns, lost copies with optional replacement fee, or daily accrual on enabled titles), `other` |
| LMS access fee | Settings → Operational | 500 ETB |
| Payment methods | Fixed in `Payment::METHODS` | `manual`, `cash`, `bank_transfer`, `cbe`, `cbe_birr`, `telebirr`, `ebirr_kafi`, `ebirr_coopay`, `other` |
| Payment instructions / finance contact | Finance → Payment instructions (`/finance/settings`, permission `finance.configure`) | Per-school `payment_instructions` (≤2000) and `payment_contact` (≤150) stored in `schools.settings`; shown on student and parent portal invoice pages above the payment forms; audited as `finance.settings_updated` |

Invoice numbering: `INV-{SCHOOL_CODE}-{YYYYMM}-{RANDOM5}`; receipts:
`RCP-{SCHOOL_CODE}-{YYYYMMDD}-{RANDOM5}` (both generated by `FinanceService` with a
collision check, so numbers are unguessable rather than sequential). Balances are recalculated
only from **verified** payments (`Invoice::recalculate()`). A verifier (`finance.verify`) can
release a rejected payment's provider transaction ID via "Release reference" on Finance →
Payments, freeing it for reuse while the rejected record stays intact (audited).

## 6. Notification configuration

| Channel | State |
| --- | --- |
| SMS | Implemented (queued absence/test SMS + bulk campaigns with scheduling and per-school switch/rate controls, provider-dependent, honest statuses; live credentials still pending) |
| Email | Implemented (queued `SendEmailJob`, school-scoped templates, honest `queued`/`sent`/`failed`/`unconfigured` logs; transport configuration required for real delivery) |
| In-app announcements | Implemented (`announcements` table + public pages) |
| In-app notifications | Implemented (framework `notifications` database inbox, bell/unread badge, mark read/read-all; created for absences, published announcements and verified/rejected payments; local inbox only, never an external delivery claim) |
| Internal messaging | Implemented (threads/participants/messages) |

## 7. Queue and worker configuration

SMS delivery runs in `SendSmsJob`:

- `tries = 1`, `timeout = 60`. Retries are re-dispatched by the job itself with a linear
  backoff (`attempts × 5` minutes) up to `notification_outbox.max_attempts` (3).
- The worker must run with `--tries=1` so Laravel does not double-retry on top of the job's
  own policy; `failed()` marks the row `failed` if the job dies unexpectedly.
- Recommended: one worker process, `--sleep=3`, restarted after every deployment.

```powershell
php artisan queue:work --sleep=3 --tries=1 --timeout=60
```

Bulk campaign dispatch runs in `SendSmsCampaignJob` on the same queue: recipient outbox
rows (`event_type = sms.campaign`) are processed in chunks of 50 via `SmsProvider::sendBulk()`
with the same honest statuses; the campaign ends `dispatched` only when at least one message
was accepted/`sandbox_accepted`, otherwise `failed` with `failure_reason`. Without a running
worker, queued messages stay `queued` and the campaign stays `queued`. Scheduled campaigns
become `queued` only when the scheduler runs `sms:dispatch-scheduled` (every minute) or a user
dispatches them early.

Monitoring: `php artisan queue:failed`, `php artisan queue:retry all`, or the SMS screen
(`/sms` and `/sms/campaigns`), which lists statuses and per-attempt logs. Pass 39 adds
Platform → Queue health (`platform.queue.manage`, granted to `super_admin` and
`multi_school_admin` only): it reads the configured `queue.default` and
`queue.failed.driver` with no new environment/config keys and shows database queue
pending/reserved/delayed counts, oldest waiting time, failed count/latest failure and the
50 most recent failed jobs (sanitised first exception line only; no payloads/traces), with
confirm-guarded Retry and Forget controls. Non-database queue connections and unsupported
failed-job drivers show honest warnings and `n/a`. Requeued jobs still need a running worker
and retries do not guarantee delivery; remaining limits are K-62. Pass 43 adds the read-only
`queue:health` command, scheduled every 15 minutes with `withoutOverlapping()`: it reads the
same summary without running, retrying or changing jobs, warns and logs (`Log::warning` with
warning codes only, no payloads) for stale ready pending jobs (`--pending-minutes=15`),
reserved jobs older than connection `retry_after`, failed jobs at/above
`--failed-threshold=1` and unmonitorable queue/failed drivers, prints JSON with `--json`,
and returns a failure exit code only when `--fail-on-warning` is passed with warnings
present. Platform > Queue health also shows the oldest reserved job timestamp.

Scheduled tasks in `routes/console.php`: `db:backup` daily at 01:30 (encrypted dumps), `backup:files` daily
at 01:45, `queue:health` every 15 minutes (read-only warnings / monitor exit), `library:accrue-fines` daily at 02:00 (daily overdue fines for titles with
`accrue_fines_daily` enabled), `audit:prune` daily at 02:15, `payments:reconcile` hourly at minute 15,
`sms:dispatch-scheduled` every minute and `sanctum:prune-expired --hours=24` daily at
02:30 (all `withoutOverlapping()`). The audit prune task removes
entries older than the configured retention window and records `system.audit_pruned`; the
reconciliation task only flags pending-payment findings for manual finance review and never
changes payment status; the SMS task queues due scheduled campaigns, deferring those blocked
by a disabled school switch or daily limit and failing permanent blockers honestly; the
library accrual task updates unpaid/partial `library_fine` invoices for overdue daily-accrual
titles and audits `library.fine_accrued` without verifying payments. Run the
scheduler (`php artisan schedule:work` locally or cron `schedule:run` every minute) for these
to fire automatically.

Manually running the scheduled-campaign dispatcher:

```powershell
php artisan sms:dispatch-scheduled [--school=<id|code>] [--limit=50]
```

Manually running the read-only queue health check (no queue state changes):

```powershell
php artisan queue:health [--json] [--pending-minutes=15] [--failed-threshold=1] [--fail-on-warning]
```

Manually running daily library fine accrual (safe preview with `--dry-run`; payments are
never verified automatically):

```powershell
php artisan library:accrue-fines [--school=<id|code>] [--dry-run]
```

The accrual rule is configured per title (`replacement_fee` default 0, validated 0-100000;
`accrue_fines_daily` default false) in the staff catalogue form; late/overdue fines reuse
one unpaid/partial `library_fine` invoice per loan and remain pending manual finance
verification. The command updates `library_loans.accrued_fine_days` and audits
`library.fine_accrued`; existing verified payments are preserved via invoice recalculation.

### 7.1 Database backups

`php artisan db:backup` is scheduled daily at 01:30 in `routes/console.php`. The scheduler
must be running (`php artisan schedule:work` locally or a cron/Task Scheduler entry running
`php artisan schedule:run` every minute) for the schedule to fire; otherwise run the command
manually or via your own task scheduler. Configuration lives in `config/backup.php`:

- `BACKUP_PATH` — destination directory (default `storage/app/backups`; must stay outside
  `public/`).
- `BACKUP_KEEP` — retention count (default 7; override with `--keep=N`, must be ≥ 1).
- `BACKUP_DB_ENCRYPT` — encrypt dumps by default (default `true`). MySQL/MariaDB dumps become
  `iems-YYYYMMDD_HHMMSS.sql.enc`, SQLite dumps `.sqlite.enc`; each gets a `.sha256` sidecar.
  `--no-encrypt` or `BACKUP_DB_ENCRYPT=false` writes plain `.sql`/`.sqlite`. Encryption uses
  the shared `BACKUP_ENCRYPTION_KEY` (falling back to `APP_KEY`) and writes `IEMSENC2`
  authenticated AES-256-GCM frames (random 12-byte base nonce, up to 1 MiB frames with
  per-frame nonce/AAD); legacy `IEMSENC1` AES-256-CBC archives remain readable.
- `DB_DUMP_BINARY` - `mysqldump` path/name for MySQL/MariaDB (SQLite uses `VACUUM INTO`).
- `BACKUP_OFFSITE_DISK` / `BACKUP_OFFSITE_DATABASE_PATH` - when a disk is configured,
  `db:backup` uploads the dump and its `.sha256` sidecar under
  `BACKUP_OFFSITE_DATABASE_PATH` (default `backups/database`) via the shared
  `BackupOffsiteUploader`; `--no-offsite` skips.

Options: `--connection=` selects the database connection, `--path=` overrides the directory,
`--keep=` overrides retention, `--no-encrypt` writes a plain dump, `--no-offsite` skips
off-site upload. Temporary plaintext dumps and partial outputs are removed on
success/failure; a missing encryption key fails before any file or audit row. Successful
runs write `system.backup_created` with `file`, `size`, `sha256` and `encrypted`; off-site
success writes `system.backup_uploaded` (`file`, `disk`, `remote`), while failure writes
`system.backup_offsite_failed` (`file`, `error`), exits non-zero and keeps the local backup.
Encrypted dumps can be verified/decrypted with `backup:verify`/`backup:decrypt` (section
7.2); loading a dump into the database remains a manual step.

### 7.2 Files backups, verification and restore

`php artisan backup:files` is scheduled daily at 01:45 in `routes/console.php` and archives
`storage/app/private`, `storage/app/public` and `.env` (override with `--include=PATH`
repeated, or `config/backup.php`). By default each archive is encrypted (authenticated
`IEMSENC2` AES-256-GCM frames, up to 1 MiB chunks, key derived from `BACKUP_ENCRYPTION_KEY`
or `APP_KEY`; legacy `IEMSENC1` readable) and named
`iems-files-YYYYMMDD_HHMMSS.zip.enc`; `--no-encrypt` or `BACKUP_FILES_ENCRYPT=false` writes a
plain `.zip`. Every archive gets a `.sha256` sidecar; old archives beyond
`BACKUP_FILES_KEEP` / `--keep=N` are pruned. When `BACKUP_OFFSITE_DISK` is set and
`--no-offsite` is not passed, the archive and sidecar are uploaded through the shared
`BackupOffsiteUploader` to that disk under `BACKUP_OFFSITE_PATH` (audit
`system.files_backup_uploaded`; failures audit `system.backup_offsite_failed`, clean up any
partial remote pair and exit non-zero). Successful local creation audits
`system.files_backup_created`.

- Verify: `php artisan backup:verify FILE [--checksum]` checks the sidecar (required with
  `--checksum`), non-empty size, decrypts and authenticates `.sql.enc`/`.sqlite.enc`
  database dumps (rejecting tampering, truncation, trailing data, empty plaintext and
  non-`SQLite format 3` decrypted SQLite) and decrypts/opens encrypted files archives as
  ZIP.
- Decrypt/recovery: `php artisan backup:decrypt FILE --output=FILE [--force]` accepts the
  `IEMSENC1` or `IEMSENC2` header, verifies the sidecar (when present) and authenticates every
  `IEMSENC2` frame, requires an explicit output path, refuses an output equal to the input or
  an existing file without `--force`, and audits `system.backup_decrypted`. Failed/tampered
  decryption leaves no partial output. Delete decrypted scratch files after the restore drill.
- Restore drill/recovery: `php artisan backup:restore-files ARCHIVE --target=DIR [--force]`
  verifies checksum, rejects unsafe paths (absolute paths, `..`, drive letters) before
  writing, requires `--target` (never restores over the application root automatically),
  refuses existing target files unless `--force` is given, and audits
  `system.files_backup_restored`.
- UI: Platform → Backups (`GET /platform/backups`, `GET /platform/backups/{filename}`)
  requires platform access plus `backups.manage` (in practice `super_admin`; school roles and
  `multi_school_admin` get 403). It lists database dumps (including `.sql.enc`/`.sqlite.enc`)
  and files archives with sizes, timestamps, encryption flag and sidecar checksum preview,
  shows database/files encryption state and the `backup:decrypt` hint, and streams downloads
  with an audit row (`system.backup_downloaded`). It does not trigger backups.

See `BACKUP_AND_RECOVERY_GUIDE.md` for full recovery procedures.

### 7.3 Audit log export and retention

Audit entries are append-only from the application and viewable/filterable on `/audit`
(`audit.view`). Users holding `audit.export` can export the filtered trail as CSV from the
audit screen (`GET /audit/export`, route `audit.export`, throttled by the `exports` limiter
at 10/min per user/IP). Tenant users export only their own school; platform administrators
export all schools. The same `action`, `user_id`, `from`, `to`
and `q` filters apply, and each export is audited as `audit.exported` (without including its
own audit row). Exported text cells beginning with `=`, `+`, `-`, `@`, tab or carriage return
are prefixed with `'` to neutralise spreadsheet formula injection.

Each export returns at most `config('audit.export_max_rows')` matching rows (default 10000,
floored at 1). Callers can pass `limit` (`1..cap`) to reduce a page and `after_id` (an
integer row id) to fetch the next page; responses carry `X-IEMS-Export-Limit`,
`X-IEMS-Export-Truncated` (`true`/`false`) and, only when truncated,
`X-IEMS-Export-Next-After-Id`. The `audit.exported` audit row records the filters plus
`limit`, `after_id`, `truncated` and `next_after_id`. The snapshot upper bound is captured
before the export row is written, so paging never returns the export's own audit entry.

Retention lives in `config/audit.php`:

- `retention_days` — from `AUDIT_RETENTION_DAYS` (default `365`).
- `minimum_retention_days` — fixed at `30`; `audit:prune` refuses a shorter window unless
  `--force` is supplied.
- `export_max_rows` — from `AUDIT_EXPORT_MAX_ROWS` (default `10000`, floored at `1`).

`php artisan audit:prune` is scheduled daily at 02:15 in `routes/console.php`. It deletes
entries older than the window in 1,000-row chunks and then records `system.audit_pruned` with
the cutoff, retention days and deleted count. Run it manually with `--dry-run` to count what
would be deleted, `--days=N` to override the configured window, or `--force` to allow a
shorter-than-minimum window. Pruning is destructive: keep database backups if pruned entries
may be needed for forensic recovery. Exported CSVs contain PII and should be stored/transferred
as sensitively as the audit database itself.

### 7.4 Upload safety profiles and scanning (F-38, pass 18; archive entry scanning pass 31)

`config/uploads.php` defines the central allow-list used by validation (`App\Rules\ValidUpload`)
and storage (`App\Services\UploadService`). Every extension maps to a content kind and canonical
MIME type; profiles set allowed extensions, maximum size and disk:

| Profile | Used by | Allowed extensions | Max size | Disk |
| --- | --- | --- | --- | --- |
| `student_photo` | Student admission/update photo | `jpg`, `jpeg`, `png`, `webp` | 2 MB | `local` (private) |
| `school_logo` | Settings school logo | `jpg`, `jpeg`, `png`, `webp` | 2 MB | `public` |
| `library_material` | LMS library material upload | `pdf`, `doc`, `docx`, `ppt`, `pptx`, `xls`, `xlsx`, `zip`, `jpg`, `jpeg`, `png`, `mp4` | 50 MB | `local` (private) |
| `lesson_material` | LMS lesson file | `pdf`, `doc`, `docx`, `ppt`, `pptx`, `mp4`, `jpg`, `jpeg`, `png` | 50 MB | `local` (private) |
| `assignment_attachment` | LMS assignment attachment | `pdf`, `doc`, `docx`, `ppt`, `pptx`, `zip`, `jpg`, `jpeg`, `png` | 20 MB | `local` (private) |
| `assignment_submission` | Student assignment submission | `pdf`, `doc`, `docx`, `ppt`, `pptx`, `zip`, `jpg`, `jpeg`, `png` | 20 MB | `local` (private) |
| `student_csv` | Legacy CSV/Excel import and CSV/Excel import wizard analyze (pass 80 adds XLSX) | `csv`, `txt`, `xlsx` | 4 MB | validated in place |
| `exam_paper` | Exam paper upload/replace (pass 53) | `pdf`, `doc`, `docx` | 20 MB | `local` (private, `exams/papers`) |
| `exam_aiken` | Aiken question import `.txt` upload (pass 53) | `txt` | 1 MB | `local` (private, temporary import state) |
| `scorm_package` | SCORM 1.2 lesson package upload (pass 53) | `zip` | 50 MB | `local` (private, extracted safely) |
| `h5p_package` | H5P lesson package upload (pass 53) | `h5p` | 50 MB | `local` (private, extracted safely) |

Validation and storage enforce the same policy:

- The client-supplied extension must be in the profile. Names with path separators, control
  characters, leading dots, blocked executable/script segments (for example `notes.php.pdf`)
  or more than 180 characters are rejected.
- File content must match the extension: PDFs need a `%PDF-` header, images are checked with
  `getimagesize` against their exact type plus a 40-million-pixel cap, legacy Office files
  need an OLE header, `docx`/`pptx`/`xlsx` must be real ZIP containers containing their
  expected Office entry, generic ZIPs must be readable archives and MP4s need an `ftyp` box.
  CSV/TXT uploads must be non-empty, NUL-free UTF-8.
- The built-in scanner reads every file in chunks and rejects the EICAR test signature and
  embedded server script tags (`<?php`, `<?=`), regardless of extension. Scanner-blocked
  uploads are rejected before storage and audited as `security.upload_blocked` with the
  original name, extension and reason.
- Pass 31 adds ZIP/Office Open XML archive entry scanning after the raw scan. Archives are
  opened with `ZipArchive` and fail closed if unreadable; entry counts and total uncompressed
  size are bounded by `config('uploads.limits.max_archive_entries')` (default `1000`) and
  `config('uploads.limits.max_archive_uncompressed_kb')` (default `102400`, 100 MiB), checked
  against both declared entry sizes and actual streamed decompressed bytes. Encrypted entries,
  nested ZIP archives, unsafe entry paths (absolute/drive paths, empty/`.`/`..` segments,
  backslashes, control characters) and blocked script/executable entry extensions/segments
  are rejected. Each decompressed entry is streamed in 64 KB chunks and scanned for EICAR and
  `<?php`/`<?=` tags. These limits are configuration only (no `.env` variable required).
- When `UPLOAD_SCANNER_COMMAND` is set, the file is also passed to the external scanner after
  built-in checks (including archive-entry inspection); a non-zero exit, timeout or
  missing/non-runnable command rejects the upload (fail closed) and audits
  `security.upload_blocked`.
- Stored files use randomized UUID names with the verified extension (`UploadService::store`);
  controller metadata stores the sanitized original name and canonical MIME type. Replacing a
  file deletes the old stored file only after the replacement validates and stores.
- Pass 53 adds the `h5p` extension (`application/zip` content kind) and package profiles
  `scorm_package`/`h5p_package` with `allow_active_content => true`. Package scanning allows
  HTML/JS/SVG assets needed by SCORM 1.2/H5P but still rejects PHP/server scripts, unsafe
  traversal paths, nested archives, encrypted entries, expansion/entry limits and
  malware/EICAR signatures; SCORM requires a valid root `imsmanifest.xml` with an existing
  launchable entry point, and H5P requires root `h5p.json` and `content/content.json` with
  valid transitive `preloadedDependencies` and library assets. Package installs are capped
  at 50 MB and stored privately; runtime assets are served only through short-lived HMAC
  token URLs authorising the active user, package course and current manager/enrolment
  access. This adds no `.env` variables (limits live in `config/uploads.php`).
- Limitations (K-58, narrowed by pass 31): no antivirus engine is bundled and detection is
  signature/heuristic-based; legacy Office types share the OLE signature; encrypted entries
  and nested archives are rejected rather than recursively inspected; public logos remain
  public by design. Configure an external scanner such as ClamAV for stronger detection.

### 7.5 Browser security headers, CSP and accessibility (F-39, pass 19; style-src hardened in pass 22; report collection pass 32; report-only/trusted-proxy pass 34; accessibility baseline pass 23, follow-up pass 24, non-GET labels pass 25)

These headers are emitted automatically by `App\Http\Middleware\SecurityHeaders` on every
response (web, `/api/v1`, provider callbacks and error pages). Enforcement is the default;
optional `.env` settings are commented in `.env.example`:

- `Content-Security-Policy` (or `Content-Security-Policy-Report-Only` when
  `CSP_REPORT_ONLY=true`, `security.csp.report_only`): `default-src 'self'`;
  `script-src 'self' 'nonce-{per-request}'`
  (no `unsafe-inline`/`unsafe-eval` for scripts); `style-src 'self'` (no inline styles in
  CSP-covered pages; styles live in `public/assets/app.css`);
  `img-src 'self' data:`; `font-src 'self'`; `connect-src 'self'`; `media-src 'self'`;
  `object-src 'none'`; `base-uri 'self'`; `form-action 'self'`; `frame-ancestors 'none'`;
  `worker-src 'self'`; `manifest-src 'self'`; `report-uri /security/csp-report`;
  `report-to csp-endpoint`.
- `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`,
  `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera,
  microphone, geolocation, payment and usb disabled), `Cross-Origin-Opener-Policy:
  same-origin`, `X-Permitted-Cross-Domain-Policies: none`,
  `Reporting-Endpoints: csp-endpoint="/security/csp-report"`.
- `Strict-Transport-Security: max-age=31536000; includeSubDomains` is added only when Laravel
  treats the request as HTTPS (direct TLS or a trusted proxy forwarding HTTPS). Set
  `TRUSTED_PROXIES` to a comma-separated list of reverse-proxy IPs (`config/trustedproxy.php`
  supplies Laravel's global `TrustProxies`); untrusted forwarded headers are ignored. Leave
  it empty when traffic reaches the app directly.
- Blade inline scripts must carry `nonce="@cspNonce"` (directive registered in
  `AppServiceProvider`); event handlers belong in `public/assets/app.js` via `data-confirm`,
  `data-auto-submit`, `data-print`, `data-mark-all`, `data-sidebar-toggle`,
  `data-sidebar-close`, `data-refund-payment`/`data-refund-form`/`data-refund-base` or
  `data-verify-search` attributes. Do not add inline `on*` handlers.
- Style rules for CSP-covered Blade views belong in `public/assets/app.css` (use the existing
  `iems-*` utility classes or add one); do not add `style="..."` attributes or `<style>`
  blocks. Email and dompdf-only PDF templates are not CSP-governed HTML and are excluded.
- CSP violation reports are posted to `POST /security/csp-report` (outside web/API
  middleware: no session, CSRF or tenant context; throttled at 60 reports/min/IP). Settings
  live in `config/security.php`: `report_path` (`/security/csp-report`), `report_group`
  (`csp-endpoint`), `report_only` (`CSP_REPORT_ONLY`, default false), `reports_per_minute`
  (60), `max_body_bytes` (65536), `max_reports_per_payload` (20) and `log_channel` (`csp`).
  The endpoint accepts legacy
  `application/csp-report` objects and `application/reports+json` batches, ignores non-CSP
  report types, rejects unsupported/malformed/oversized/excessive payloads, sanitises and
  caps whitelisted fields, and writes `csp.violation` to the daily `csp` channel
  (`storage/logs/csp-YYYY-MM-DD.log`, warning level, 14 files) without database or audit
  writes.
- Limitations (K-59): when `CSP_REPORT_ONLY=true` the policy is report-only until switched
  back to enforced; HSTS depends on Laravel seeing HTTPS directly or through correctly
  configured `TRUSTED_PROXIES`; confirm/print/auto-submit controls rely on `assets/app.js`
  (normal form submission and server authorization are unchanged); CSP does not replace
  output escaping; the report collector is unauthenticated but validated, throttled and
  log-only.
- Accessibility (pass 23 baseline and pass 24–25 follow-ups, F-46; no `.env` options): all
  HTML layouts include a skip-to-content link and focusable `<main id="main-content" tabindex="-1">`;
  app/public navigation landmarks are labelled; active sidebar links carry
  `aria-current="page"`; `/assets/app.css` provides skip-link, `:focus-visible` and
  `prefers-reduced-motion` rules and `/assets/app.js` keeps the mobile sidebar toggle's
  `aria-expanded` in sync, opens it as a modal dialog (`role="dialog"`/`aria-modal="true"`),
  moves focus inside, traps Tab/Shift+Tab and closes on Escape/toggle/overlay with focus
  returned to the toggle. All GET filter/search controls across views have explicit
  `aria-label` names (pass 25 covered 87; `AccessibilityTest` guards >80); all non-GET form
  controls are labelled (pass 25 added 439 labels across 45 views; `AccessibilityTest` guards
  >400, with pass 53 adding labelled exam paper/Aiken and package controls); chart canvases
  expose `role="img"`, descriptive names and
  `aria-describedby` data tables. Pass 45 darkens low-contrast custom colors in `app.css`
  (accent `#2563d9`, muted `#566375`, sidebar section label `#8fa5ba`, amber badge/stat
  icon `#8a5708`, green stat icon `#117a46`, form-control border `#7f8da0`) so text,
  status colors and control borders meet WCAG AA thresholds, with automated contrast
  regression tests. Keep both assets deployed. Remaining manual WCAG audit, colour-blind
  review, Bootstrap component states outside `app.css` and PDF limits are recorded as K-61.
  Pass 46 makes no `.env` or asset changes (CI MariaDB job and test portability only).
  Pass 47 (exam marks CSV import wizard) makes no `.env` or asset changes either; temporary
  CSV import state uses the existing local disk and `student_csv` upload profile. Pass 48
  (guardians CSV import wizard) makes no `.env` or asset changes either; temporary CSV import
  state uses the same existing local disk and `student_csv` upload profile. Pass 49 (custom
  report builder) makes no `.env` or asset changes either; CSV snapshots use the existing
  local disk `reports/{schoolId}/` area. Pass 52 adds no `.env` or asset changes. Pass 53
  adds package runtime assets `public/assets/h5p-bridge.js`, `h5p-player.js`,
  `h5p-runtime.css`, `lms-package-player.js` and `scorm-api.js` plus the locally vendored
  MIT `h5p-standalone` 3.8.2 under `public/vendor/h5p-standalone` (self-hosted, no CDN, no
  npm/Vite change) and no `.env` keys. Successful token-authorised package runtime responses
  use the `package_runtime` CSP/frame profile (`frame-ancestors 'self' origin`,
  `X-Frame-Options: SAMEORIGIN`, relaxed script/style sources) so the sandboxed iframe can
  load package assets; all normal pages, API responses, runtime failures and errors retain
  strict `frame-ancestors 'none'`/`X-Frame-Options: DENY` headers. Pass 54 adds no `.env`
  keys or asset changes: the public `GET /api/v1/openapi.json` contract endpoint
  (`api.v1.openapi`, no auth/tenant) reuses the existing `api` 60/min limiter and normal
  security/CSP headers; no upload profile, config key or dependency changes. Pass 55 adds
  no `.env` keys, settings or config keys: `public/assets/iems-api-client.js` is a static
  browser SDK and the PWA baseline (`public/manifest.webmanifest`, `public/sw.js`,
  `public/offline.html`, `public/assets/pwa/*.png`, `partials/pwa.blade.php`) is served as
  static files with no build step; existing CSP already permits `manifest-src 'self'` and
  `worker-src 'self'`, and the service worker caches static assets only (never API responses
  or authenticated HTML; HTTPS or localhost required for service-worker registration).
- Query efficiency (passes 26-27; no `.env` options): `ResultService` grouped aggregates for
  result averages and attendance rates (tenant-scoped), batched analytics risk and promotion
  review/bulk approval with eager loading and guardian reuse, and 500-row lazy streaming for
  all four school CSV report exports. Pass 27 adds nine composite query-path indexes via
  migration `2026_12_19_184145_add_query_path_indexes.php` (no new configuration keys);
  real-volume `EXPLAIN`/workload tuning remains F-44. Pass 28 adds no configuration keys:
  session/token revocation uses the configured database session driver and existing Sanctum
  tables; `APP_KEY` rotation still invalidates encrypted 2FA secrets and integrations. Pass
  29 adds no configuration keys: recovery-code regeneration uses the existing
  `two_factor_recovery_codes` column and the `two-factor-regenerate:` in-memory limiter.
- Analytics dashboard, API overview and reports index caching and invalidation (passes
  40-44, F-41 partial; `ANALYTICS_CACHE_TTL`, default 300 s; `0` disables):
  `AnalyticsSummaryService` caches the web `/analytics` dashboard aggregates, the
  `GET /api/v1/analytics/overview` payload and (pass 44) the reports index summary per
  school and academic year (`analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
  or `.year.none.version.{generation}`; overview uses `analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
  or `.year.none.version.{generation}`; reports use `reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
  or `.year.none.version.{generation}`) with `computed_at` freshness metadata (`cached` in
  the API) and a per-school generation stored in `analytics.summary.version.school.{schoolId}`.
  `AnalyticsCacheInvalidator` listens to `saved`/`deleted` events on the 18
  analytics-relevant models (including courses) and bumps that generation, so normal
  Eloquent writes make the next request recompute live while other schools keep their
  cache; old-generation entries expire by TTL and invalidation is skipped when TTL is `0`.
  The dashboard and reports index show the computed time and cached/live/disabled state,
  warn about TTL lag and offer **Refresh now** (`?refresh=1`, preserving `academic_year_id`)
  only when caching is enabled and the cache store has not failed; cache
  `get`/`put`/`forget` exceptions fall back to live computation with an "Analytics cache
  unavailable" notice on the dashboard, "Reports cache unavailable" on the reports index
  and a live API overview, and invalidation write failures are ignored. The cache is
  configured through the existing `CACHE_STORE` (database by default); raw SQL/query-builder
  bulk writes bypass model events and can lag until TTL or Refresh, while CSV report exports
  remain streaming live/uncached; cache-store and invalidation failure paths are covered by
  `AnalyticsCachingTest`; remaining limits are K-63. Pass 61 adds historical regression
  training/prediction and comparative analysis with no new configuration or env keys:
  `/analytics` continues to use the existing dashboard cache, regression models and
  predictions persist in the extended `predictive_models`/`predictions` tables, and
  `/analytics/comparison`, `/platform/reports/comparison` and
  `/platform/reports/predictions` compute live from stored records (no new cache keys).
- CI / database verification (pass 46; no `.env` options): `.github/workflows/ci.yml` adds a
  fourth `database` job with a `mariadb:10.11` service container
  (`healthcheck.sh --connect --innodb_initialized`). The workflow sets `DB_CONNECTION=mariadb`,
  `DB_HOST=127.0.0.1`, `DB_PORT='3306'`, `DB_DATABASE=iems`, `DB_USERNAME=iems` and
  `DB_PASSWORD=iems_secret` only for that job (no application config/env keys added); it runs
  `php artisan migrate:fresh --seed --force`, `php artisan migrate:status` and the full
  `php artisan test --compact` suite against MariaDB. `DatabaseBackupTest` temporarily
  overrides `database.default` to `sqlite` `:memory:` for its in-memory refusal assertion
  (class remains 12/133). Local MariaDB completed all 24 migrations, 91 tables, 87
  permissions and 17 roles; suite **280 tests / 6322 assertions**; CI run `51110008801`
  passed all four jobs (`tests`, `database`, `lint`, `static`).
- Exam marks CSV import (pass 47; no `.env` options): the web wizard uses the existing
  `student_csv` upload profile (4 MB, CSV only) and 6 web routes under `can:exams.marks`,
  parses headers/mapping in `ExamMarkImportService`, stores temporary per-user/school/exam
  state on the local disk under `imports/{schoolId}/exam-marks/{token}.{csv,json}` (pruned
  after one day), dry-runs validation with no writes, downloads row errors as CSV, then
  upserts `exam_marks` rows (`exam_id` + `student_id`) on confirm only for draft/unlocked
  exams; no new config/env keys, table, permission or role.
- Guardians CSV import (pass 48; no `.env` options): the web wizard uses the existing
  `student_csv` upload profile (4 MB, CSV only) and 6 web routes under `can:guardians.manage`,
  parses headers/mapping in `GuardianImportService`, stores temporary per-user/school state
  on the local disk under `imports/{schoolId}/guardians/{token}.{csv,json}` (pruned after one
  day), dry-runs validation with no writes, downloads row errors as CSV, then links existing
  or new guardians to active students via `StudentAdmissionService::linkGuardian()` on
  confirm; no new config/env keys, table, permission or role.
- Student Excel/XLSX import (pass 80; no `.env` options): the CSV import wizard and legacy
  `POST /students/import` route also accept `.xlsx` files through the existing `student_csv`
  upload profile (`csv`, `txt`, `xlsx`; 4 MB unchanged). `XlsxReaderService` parses workbook
  packages with PHP `ZipArchive`/DOM/XML and no new Composer dependency; `StudentImportService`
  normalizes rows to the existing CSV pipeline and records `source_format`. `GET
  /students/import/template?format=xlsx` returns an XLSX template with the same headers and
  example; temporary import state remains on the existing local disk. No new config/env
  keys, table, permission or role.
- Dedicated parent/guardian management (pass 81; no `.env` options): 11 web routes under
  `/guardians` (`guardians.*`) using existing `guardians.view` (directory/profile) and
  `guardians.manage` (create/update/verify/unverify/account/link/unlink). Guardian records
  remain globally shared without `school_id`; visibility and actions are scoped through
  `student_guardians` links to students in the active school, including archived/merged
  history. No new config/env keys, table, migration, dependency, permission or role; no
  seeder re-run required.
- Custom report builder (pass 49; no `.env` options): 8 web routes for saved school-scoped
  report definitions (`students|attendance|finance|results`) with validated filters,
  dry-run previews (first 25 rows) and filtered streaming CSV exports. Snapshots are written
  only to the local disk under `reports/{schoolId}/definition-{id}.csv` and are never emailed
  or uploaded; the scheduled `reports:run-scheduled {--school=} {--dry-run}` command runs
  daily at 02:45 with `withoutOverlapping()` and processes due `daily|weekly|monthly`
  definitions (1/7/30-day intervals). No new config/env keys or dependencies; the new
  `reports.custom` permission is seeded by `AccessControlSeeder`.
- Scheduled report snapshot delivery (pass 50): new `config/reports.php` reads optional
  `REPORT_OFFSITE_DISK` (empty default disables off-site upload) and `REPORT_OFFSITE_PATH`
  (default `reports`); `.env.example` documents both. Definitions opt in per school via
  `delivery_email` and/or `delivery_offsite`, configurable only by users with both route
  access and `reports.export`. Scheduled runs attach the CSV through the existing email
  pipeline (default `log` mailer records `EmailLog` `unconfigured` and is not accepted as
  delivered) and/or upload `{REPORT_OFFSITE_PATH}/{school_id}/definition-{id}/{filename}`
  plus a `.sha256` sidecar to the configured disk; honest outcomes `sent`, `queued`,
  `uploaded`, `accepted`, `partial`, `failed` are stored on the definition and audited.
  Manual snapshots remain local only; no new dependency, permission or role.
- Explicit finance adjustment ledger records (pass 51; no `.env` options): 2 web routes
  under `/finance/adjustments` (`finance.view` list/filters/stats; new `finance.adjust`
  permission for recording manual credit/debit entries and approved-refund/active-scholarship
  credit entries with source caps and audits, never mutating payments, receipts, refunds,
  scholarships or invoice balances/status). New `finance_adjustments` migration/table; no new
  config/env keys or dependencies; `finance.adjust` is seeded by `AccessControlSeeder` and
  granted to `finance_officer` plus `school_admin`/`super_admin` wildcards.

## 8. PDF configuration

PDFs (report cards, transcripts, certificates, receipts) use `barryvdh/laravel-dompdf` with
Blade views. Defaults come from `config/dompdf.php` (published by the package). Practical
notes:

- Fonts: dompdf's built-in fonts cover Latin text; Amharic glyphs need a custom font in
  `storage/fonts` and a `@font-face` in the PDF template.
- Images: only local or `public/storage` paths render; remote URLs may be blocked.
- Large transcripts: row counts are bounded by the school's subject list per year.

## 9. Security-relevant configuration

| Control | Where configured |
| --- | --- |
| Forced first-login password change | `users.must_change_password` (provisioning, reset, self-service change) |
| Account suspension | Users screen (`users.status`) and `ResolveTenant` |
| Password policy | `ProfileController` validation (`Password::defaults()`) |
| Session invalidation | `SESSION_DRIVER=database`; pass 28 revokes stored database sessions, remember tokens and Sanctum tokens on admin password/2FA resets and suspension, and on profile password changes (other sessions/tokens); suspension also logs the user out on next request |
| CSRF | Framework `web` middleware (no exemptions) |
| CSP / browser security headers | `App\Http\Middleware\SecurityHeaders` (global middleware + exception responder); per-request nonce shared with `@cspNonce`; `style-src 'self'` with styles in `public/assets/app.css`; `public/assets/app.js` handles delegated UI behavior; pass 32 report collection via `report-uri`/`report-to`/`Reporting-Endpoints` and `POST /security/csp-report` (`CspReportController`/`CspReportService`, `config/security.php`, daily `csp` log channel); pass 34 optional `CSP_REPORT_ONLY` report-only header rollout and `TRUSTED_PROXIES` (`config/trustedproxy.php`) proxy-aware HTTPS/HSTS detection (HSTS on HTTPS only); pass 53 adds a `package_runtime` profile only for successful token-authorised SCORM/H5P runtime assets (`frame-ancestors 'self' origin`, `X-Frame-Options: SAMEORIGIN`, relaxed script/style CSP for sandboxed iframe playback) while normal pages/API/errors stay strict; limitations K-59 |
| Accessibility assets | No `.env` option; skip-link/focus-visible/reduced-motion and pass 45 AA contrast palette styles in `public/assets/app.css` and sidebar dialog/focus-trap/dialog behaviour in `public/assets/app.js` must be deployed; limitations K-61 |
| HTTPS | Terminate at the web server; set `APP_URL` to `https://…`; for a TLS-terminating reverse proxy list its IPs in `TRUSTED_PROXIES` (comma-separated, `config/trustedproxy.php`) so forwarded HTTPS enables HSTS; untrusted forwarded headers are ignored |
| Encryption of provider secrets | `integrations.config` cast `encrypted:array` (uses `APP_KEY`) |
| Backup encryption | `BACKUP_ENCRYPTION_KEY` (falls back to `APP_KEY`); `db:backup`/`backup:files` encrypt by default with authenticated `IEMSENC2` AES-256-GCM frames (`BACKUP_DB_ENCRYPT`, `BACKUP_FILES_ENCRYPT`); tampering, truncation, trailing data and wrong keys fail authentication; `.sha256` sidecars add an independent integrity check; legacy `IEMSENC1` archives lack an authenticated MAC and key loss makes backups unrecoverable (K-60) |
| Two-factor authentication | TOTP secrets and hashed recovery codes are stored encrypted on `users` (`two_factor_secret`, `two_factor_recovery_codes`); mandatory enrolment is derived from role slugs/platform scope in `User::PRIVILEGED_ROLE_SLUGS`, not from settings; web users manage 2FA at `/profile/two-factor` and can regenerate recovery codes there after confirming the current password plus a valid TOTP or remaining recovery code (old codes invalidated, TOTP secret unchanged); admins with `users.manage` can reset via the Users screen; disabling own non-privileged 2FA revokes API tokens; no env var required |
| Rate limits | Named limiters in `AppServiceProvider`: web `exports` 10/min, `analytics` 20/min, `reports` 30/min keyed by user id (or IP); web login 5 attempts/60 s keyed by login + IP; 2FA challenge/API verification failures 5 attempts/60 s per user+IP (`two-factor:`/`api-two-factor:`); profile recovery-code regeneration failures 5 attempts/60 s per user+IP (`two-factor-regenerate:`); API `api` 60/min per user/IP and `api-auth` login 5/min keyed by login + IP; audit CSV exports also cap rows via `AUDIT_EXPORT_MAX_ROWS` with `limit`/`after_id` cursor paging; CSP violation reports use `csp-reports` 60/min/IP |
| Queue health | Pass 39 platform-only screen at `/platform/queue` (`platform.queue.manage`, sidebar Platform > Queue health) reads `config('queue.default')` and `config('queue.failed.driver')` (no new env/config keys): database queue pending/reserved/delayed counts and oldest waiting timestamp (pass 43 adds oldest reservation timestamp `oldest_reserved_at`) from framework `jobs`, `database-uuids` failed count/latest time and 50 recent rows from `failed_jobs` with sanitised/truncated first exception line only; Retry (`POST /platform/queue/{uuid}/retry`) requeues the stored payload on its configured connection/queue with attempts reset and expired `retryUntil` cleared (invalid/unknown/`sync`/push failure leaves the row intact; worker required), Forget (`POST /platform/queue/{uuid}/forget`) deletes only the failed record; non-database/unsupported drivers show `n/a`. Pass 43 schedules read-only `queue:health` every 15 minutes (`--json`, `--pending-minutes`, `--failed-threshold`, `--fail-on-warning`; logs warning codes only, no queue mutation or payloads); limits K-62 |
| Analytics caching | Passes 40-44 web `/analytics` dashboard, API `/api/v1/analytics/overview` and reports index aggregate cache in `config/analytics.php` (`ANALYTICS_CACHE_TTL`, default `300` s; `0` or negative disables) stored via the existing `CACHE_STORE` (no new table); `AnalyticsSummaryService` keys entries per school/academic year/generation (dashboard: `analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`, or `.year.none.version.{generation}`; API overview: `analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`, or `.year.none.version.{generation}`; reports index: `reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`, or `.year.none.version.{generation}`), stores `computed_at` (exposed as API `data.generated_at` with `data.cached`), accepts `?refresh=1` on all three surfaces, and falls back to live computation on cache `get`/`put`/`forget` exceptions with visible notices on the dashboard/reports index; `AnalyticsCacheInvalidator` (pass 41; pass 42 adds `Course` = 18 models) bumps the per-school generation (`analytics.summary.version.school.{schoolId}`) on `saved`/`deleted` events for analytics-relevant models so normal Eloquent writes recompute on the next request, while raw SQL/query-builder bulk writes bypass events and can lag until TTL/Refresh; CSV report exports remain streaming live/uncached; cache-store and invalidation failure paths (web, API and reports) are covered by `AnalyticsCachingTest`; limits K-63 |
| API tokens | Laravel Sanctum personal access tokens (`personal_access_tokens` table); bearer-token auth on `/api/v1`; pass 35 sets expiry from `SANCTUM_TOKEN_EXPIRATION` (minutes, default 43200 = 30 days; `0` disables), login issues `api`-ability tokens with explicit `expires_at` (returned in login JSON), authenticated `/api/v1` routes run `abilities:api` (`CheckAbilities` aliased as `abilities`; 403 missing ability, 401 expired), and `sanctum:prune-expired --hours=24` runs daily at 02:30; tokens revocable per device or all at once; admin resets/suspension and profile password changes revoke all of the target's tokens, while disabling own non-privileged 2FA revokes API tokens only and keeps browser sessions; no stateful/cookie API auth is configured. Pass 36 adds library renewal/status/label-sheet routes backed by existing library settings (`loan_days`, `max_renews`, `fine_per_day`) with no new configuration keys; pass 37 adds read-only library API v1 routes and portal loan listings with no new environment variables or settings; pass 38 adds library title settings `replacement_fee` (default 0) and `accrue_fines_daily` (default false) with the daily 02:00 `library:accrue-fines` schedule and no new environment variables; pass 39 adds queue health monitoring and failed-job retry/forget with no new environment variables or settings; passes 40-42 add `ANALYTICS_CACHE_TTL` and analytics caching; pass 43 adds the scheduled read-only `queue:health` command with no new environment variables or settings; pass 44 adds reports index summary caching under the same `ANALYTICS_CACHE_TTL` with no new environment variables or settings; pass 55 adds no configuration keys or env variables (browser SDK and PWA static assets use the existing CSP `manifest-src`/`worker-src` directives and `/api/` auth rules); pass 59 adds no env variables or config keys (LMS/finance settings live in `schools.settings` via existing Settings forms); pass 60 adds no env variables or config keys (attendance follow-up thresholds live in `schools.settings` and are edited on the Settings screen; absent fields preserve prior/default values); pass 61 adds no env variables or config keys (regression model metadata, forecasts and comparative analysis reuse the existing analytics/school data and extended `predictive_models`/`predictions` columns) |
| Webhook signing | `integrations.config.webhook_secret` (encrypted) used for HMAC-SHA256 `X-IEMS-Signature` verification on `/sms/callback/{provider}` and `/payments/callback/{provider}`; callback routes bypass web CSRF/session by design. The CSP report route `/security/csp-report` likewise bypasses web/API middleware and relies on throttling, content-type/body validation and log-only handling rather than authentication |

Rotating `APP_KEY` without re-encrypting integration configs makes stored credentials
unreadable; it also renders stored 2FA secrets/recovery codes unreadable (affected users
must have an administrator reset their 2FA and re-enrol). Back up `.env` and re-enter
credentials after a key rotation.

## 10. Changing configuration safely

1. Prefer the UI over direct SQL; every settings change writes an audit row.
2. When editing `schools.settings` directly, preserve the whole JSON object — the UI writes
   the full array back.
3. Re-run `php artisan db:seed --class=AccessControlSeeder` after modifying the permission or
   role catalogue.
4. Clear caches after environment changes: `php artisan config:clear && php artisan view:clear`.
5. Never commit `.env` or real provider credentials.
