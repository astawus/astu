# IEMS — Known Issues and Limitations

This file lists everything currently broken, incomplete, untested or intentionally deferred.
If a feature is not listed as working in `MODULE_IMPLEMENTATION_STATUS.md`, assume it is listed
here.

Severity scale:

- **High** — blocks a core workflow or risks data/financial integrity.
- **Medium** — visible gap or operational risk with a workaround.
- **Low** — cosmetic, documentation or minor edge case.

There are currently **no known High-severity defects** in the implemented manual workflows.
The High items below are blocked external integrations, not regressions.

## 1. Blocked integrations (external dependency)

| ID | Severity | Issue | Current honest behaviour | Workaround / next step |
| --- | --- | --- | --- | --- |
| K-01 | High (feature) | No live Ethio telecom/Afromessage SMS credentials or official provider API document in this environment | Live adapters exist and are tested with `Http::fake()`; with no live/sandbox integration enabled outbox rows become `pending_configuration` with a readable reason and `sms_logs` records a `none` attempt; nothing is claimed delivered. Sandbox mode records honest `sandbox_accepted` (no network); signed delivery receipts (`X-IEMS-Signature`) and local simulation commands work. Bulk campaigns use the same provider `sendBulk` contract and are sandbox-tested only | Obtain credentials/authorization, configure Settings → Integrations with `mode=live`, run the queue worker, register the callback URL (`SMS_INTEGRATION_GUIDE.md`). Provider-specific payload/signature mapping may need adapter overrides once the official API document is supplied |
| K-03 | High (feature) | No live Telebirr/CBE Birr/eBirr credentials, official wire specifications or public callback URL registration in this environment | Payment gateway layer is implemented and sandbox-tested: `PaymentManager`, `HttpPaymentGateway` (configurable `base_url`/`initiate_path`/`verify_path`), `SandboxPaymentGateway`, pending-only portal initiation, signed callback webhook with quarantine/idempotency, `payments:reconcile` flag-only job, local simulation commands + fixtures. Payments remain `pending` until a finance officer verifies manually; callbacks never verify or reject | Obtain merchant credentials + official API docs, configure live integration in Settings, register `POST /payments/callback/{provider}`, add provider-specific adapter subclasses if the wire format/signature differs (`PAYMENT_INTEGRATION_GUIDE.md` §4-7) |
| K-43 | Medium (feature) — deferred/skipped for now | No real SMTP credentials or remote off-site storage bucket in this environment | Email transport reports `unconfigured` with a reason and logs it honestly; `SendEmailJob` retries up to 3 times then marks `failed`; real sends are tested with `Mail::fake()`. Off-site backup upload (pass 33 covers both `db:backup` dumps + sidecars and `backup:files` archives + sidecars) is tested with `Storage::fake('offsite')` and skips silently when `BACKUP_OFFSITE_DISK` is empty; pass 50 scheduled report snapshot email/off-site delivery is likewise tested with `Mail::fake()`/`Storage::fake('offsite')`, records honest `unconfigured`/failed/partial outcomes without claiming delivery, and requires `REPORT_OFFSITE_DISK` for off-site upload | Deliberately skipped for now; `.env`/`.env.example` configuration remains ready. Configure `MAIL_*` (SMTP) and `BACKUP_OFFSITE_DISK` with `BACKUP_OFFSITE_DATABASE_PATH`/`BACKUP_OFFSITE_PATH` (and optionally `REPORT_OFFSITE_DISK`/`REPORT_OFFSITE_PATH` for pass 50 report snapshots); use Settings → Send test email and `php artisan db:backup`/`backup:files` or `reports:run-scheduled` to verify live delivery/copy |

## 2. Partial or unused features

| ID | Severity | Issue | Current behaviour | Next step |
| --- | --- | --- | --- | --- |
| K-10 | Low | `notification_outbox.status` constant `submitted` is never set | Statuses used: `queued`, `processing`, `accepted`, `sandbox_accepted`, `delivered`, `pending_configuration`, `failed`, `cancelled` | Remove constant or align with a provider flow |
| K-52 | Medium (feature) | Live payment provider wire formats/signature schemes are generic | `HttpPaymentGateway` speaks a configurable generic contract (initiate/verify paths, bearer key, HMAC `X-IEMS-Signature` callbacks); official Telebirr/CBE Birr/eBirr payload and signature schemes are not yet known, so provider-specific adapters may be required before live use | Obtain official API documents with credentials; subclass/extend `HttpPaymentGateway` per provider; see `PAYMENT_INTEGRATION_GUIDE.md` §5.4 |
| K-54 | Low | `payments:reconcile` live adapter `reconcile()` expects a generic verify response shape | Tested with mocked live adapter (`Http::fake`); sandbox reports `sandbox_no_ledger`; real provider verify response mapping may need provider-specific parsing with official docs | Align with provider docs when authorization arrives (K-03/K-52) |
| K-55 | Low | Physical library fines use a mutable one-invoice-per-loan model with no automated payment collection | Catalogue/circulation/labels and read-only APIs work: PDF label sheets (all copies or one title), loan renewals up to the title's configurable `max_renews` (default 2, 0-10; active non-overdue loans only), manual copy status transitions `available|lost|damaged|withdrawn` (returns required before damaged/withdrawn; an on-loan copy may be marked lost, closing the loan as `lost` and invoicing overdue days as an unpaid `library_fine`; lost copies can be restored to available), audits; pass 37 adds read-only `/api/v1` title/copy catalogue endpoints (`lms.view`), circulation endpoints (`library.loans.manage`) and student/linked-child portal loan listings with overdue/estimated-fine summaries. Pass 38 adds optional title `replacement_fee` (0-100000, default 0) charged when an on-loan copy is marked lost, optional `accrue_fines_daily` (default false) with `library:accrue-fines --school= --dry-run` scheduled daily at 02:00, and `library_loans.accrued_fine_days`; each loan reuses one unpaid/partial `library_fine` invoice updated in place and recalculated from verified payments only (manual finance verification still required; no payment collection/callbacks). Remaining limits: accrual advances only when the command or return/loss runs, updating that invoice mutates its previous amount record, and lowering `fine_per_day` can lower an unpaid/partial invoice balance | Treat fines as manual finance-verified receivables; keep the scheduler running and review `library:accrue-fines --dry-run`; provider payment collection remains deferred (K-01/K-03/K-52) |
| K-56 | Low | Two-factor authentication is web-enrollment only with no WebAuthn/push factor | TOTP (RFC 6238) and 8 single-use recovery codes work for web and API login; privileged roles must enrol via the web profile; no passkey/push factor; enabling 2FA leaves existing API tokens intact but subsequent API calls must supply TOTP; disabling own non-privileged 2FA revokes API tokens while keeping browser sessions, and admin 2FA reset revokes sessions, remember token and API tokens; pass 29 adds self-service recovery-code regeneration on `/profile/two-factor` requiring the current password plus valid TOTP or remaining recovery code (5 failed attempts/60 s per user+IP), invalidating old codes, preserving the TOTP secret, flashing the new 8 codes once and auditing success/failure; non-privileged 2FA is optional | Add WebAuthn/push factors; extend token-revocation policy only if required |
| K-57 | Low | Audit export formula neutralisation is prefix-based and retention pruning is destructive | Pass 30 caps each export at `AUDIT_EXPORT_MAX_ROWS` (default 10000, floored at 1), accepts validated optional `limit` (`1..cap`) and `after_id` cursor pagination, adds `X-IEMS-Export-Limit`/`X-IEMS-Export-Truncated`/`X-IEMS-Export-Next-After-Id` headers, bounds the snapshot before writing `audit.exported` and records `limit`/`after_id`/`truncated`/`next_after_id` in the audit row; formula-prefixed text cells are still only prefixed with `'` rather than stripped, `audit:prune` only runs when the Laravel scheduler runs and permanently deletes entries older than the retention window (recoverable only from database backups), and exported CSVs contain sensitive PII; formula neutralisation is a mitigation, not a guarantee for every client | Keep database backups before shortening retention; treat exported CSVs as sensitive PII |
| K-58 | Low | Upload scanning is signature/heuristic-based with no bundled antivirus engine | Built-in checks validate extension/content signatures, blocked filename segments, PDF/image/Office/ZIP/MP4 structure, NUL-free UTF-8 CSV, EICAR pattern and embedded `<?php`/`<?=` tags, and audit scanner blocks. Pass 31 decompresses and scans ZIP/Office Open XML entries in 64 KB chunks (EICAR/script tags), rejects encrypted entries, nested archives, unsafe entry paths and blocked script/executable entry extensions/segments, and enforces `uploads.limits.max_archive_entries` (default 1000) and `max_archive_uncompressed_kb` (default 102400) against declared and streamed sizes. Legacy `doc`/`ppt`/`xls` share the OLE header, client MIME is ignored in favour of extension + content, and public school logos remain publicly served by design. External scanning runs only when `UPLOAD_SCANNER_COMMAND` is configured and fails closed | Configure an external scanner such as ClamAV/recommended engine via `UPLOAD_SCANNER_COMMAND` (with `{file}`) and `UPLOAD_SCANNER_TIMEOUT` in production; adjust `config/uploads.php` archive limits if legitimate archives exceed defaults |
| K-59 | Low | Content Security Policy capture remaining deployment limits (report-only rollout via `CSP_REPORT_ONLY`; HSTS relies on `TRUSTED_PROXIES`/forwarded HTTPS; log-only collector is unauthenticated) | `script-src` uses a per-request nonce with no `unsafe-inline`/`unsafe-eval`, inline Blade handlers were replaced by `data-*` attributes handled by `public/assets/app.js`, and pass 22 moved all inline style attributes and `<style>` blocks in CSP-covered Blade views into `public/assets/app.css` with `style-src 'self'` (no `'unsafe-inline'`); dynamic progress bars use 5% width classes. Email/dompdf-only templates keep inline styles because they are not served as CSP-governed HTML. Pass 32 adds report collection: `SecurityHeaders` emits `report-uri /security/csp-report`, `report-to csp-endpoint` and `Reporting-Endpoints`, and the unauthenticated `POST /security/csp-report` endpoint (registered outside web/API middleware, no session/CSRF/tenant context, throttled at 60 reports/min/IP) accepts legacy `application/csp-report` and `application/reports+json` payloads, ignores non-CSP report types, rejects unsupported/malformed/oversized/excessive bodies (415/400/413), sanitises and caps whitelisted fields, logs `csp.violation` to the daily `csp` channel (`storage/logs/csp-YYYY-MM-DD.log`, warning level, 14 files) without DB/audit writes and returns 204 (settings in `config/security.php`). Pass 34 adds `security.csp.report_only` from `CSP_REPORT_ONLY` (default false): when enabled `SecurityHeaders` clears any prior CSP header and emits `Content-Security-Policy-Report-Only` with the full policy/nonce/reporting directives (including exception responses) while still sending `Reporting-Endpoints`; `config/trustedproxy.php` reads `TRUSTED_PROXIES` (comma-separated proxy IPs; empty means none) for Laravel's global `TrustProxies` middleware so configured proxies forwarding `X-Forwarded-Proto: https` enable HSTS and spoofed forwarded headers from untrusted peers are ignored. Remaining gaps: if `CSP_REPORT_ONLY=true` is enabled on purpose the policy is report-only until switched back to enforced; HSTS requires `TRUSTED_PROXIES`/forwarded headers to be correctly configured at the TLS terminator; confirm prompts/print/auto-submit UI behavior needs `app.js` (forms remain server-authorised without it); the log-only collector is unauthenticated (mitigated by validation/throttling); and CSP does not replace output escaping (`{{ }}`) | Configure `TRUSTED_PROXIES` for your reverse proxy (or terminate TLS so Laravel sees HTTPS), use `CSP_REPORT_ONLY=true` only during rollout and monitor the `csp` log channel, and keep CSP/header tests updated when adding inline scripts (use `nonce="@cspNonce"`) or styles (use classes in `public/assets/app.css`) |

## 3. Analytics and reporting limitations

| ID | Severity | Issue | Detail | Next step |
| --- | --- | --- | --- | --- |
| K-16 | Low | Regression model is a screening signal, not a causal or high-stakes predictor | Minimum 8 students with attendance + published marks; refuses singular feature matrices; the UI labels results as screening | Keep messaging; do not use for automatic pass/fail decisions |

## 4. Behavioural and integrity edge cases

| ID | Severity | Issue | Detail | Next step |
| --- | --- | --- | --- | --- |
| K-20 | Low | Deleting/archiving a student soft-deletes the student and suspends the linked user | Historical records remain; the student no longer appears in active lists | Confirm reports treat archived students as intended |
| K-24 | Low | Amharic or other non-Latin text in PDFs requires a custom font | dompdf default fonts are Latin-only | Publish and reference a Unicode font in PDF templates |
| K-27 | Low | Quiz auto-marking supports `mcq`, `true_false`, `short_answer` only | Other question types are not offered in the UI | Extend if needed |
| K-42 | Low | Refund approval and scholarship records do not post automatic ledger/invoice adjustments, and there is no full accounting/general-ledger module | By specification refunds/scholarships remain administrative records (refundable balance is reserved; payments/invoices are never mutated automatically). Pass 51 adds explicit `finance_adjustments` ledger records via `/finance/adjustments` (`finance.adjust`): manual credit/debit entries and approved-refund/active-scholarship credit entries (capped, one per source, audited as `finance.adjustment_recorded`), but these are explicit ledger records only and still do not mutate payments, receipts, refunds, scholarships or invoice balances/status | Treat adjustment entries as an auditable ledger record; if automatic postings or double-entry accounting are needed, add them as a separate finance enhancement with explicit approval and reconciliation rules |

## 5. Operations and environment

| ID | Severity | Issue | Detail | Next step |
| --- | --- | --- | --- | --- |
| K-32 | Low | Single-language UI (`en`) | No Amharic / Afaan Oromoo translations | Add Laravel localization |
| K-34 | Low | Windows/XAMPP local environment: MariaDB must be started manually and DDL is very slow | Migrations can take minutes on this machine | Be patient; do not interrupt migrations |
| K-35 | Low | `public/storage` symlink is required for logos/ID cards | Missing link causes 404 images; link created in this environment | Include `php artisan storage:link` in deployment |
| K-40 | Low | PDF visual layout is only smoke-tested/static-checked | Automated tests assert status/content type, and pass 55 adds static template checks for language/title, WCAG AA text contrast, `@page` margins, page-break protection, repeating `thead` headers and `scope` attributes, but tests still do not assert rendered typography, print pagination, tagged/screen-reader PDF accessibility or Amharic glyph coverage (K-24) | Manually review/print PDFs after template changes and keep the manual PDF audit open |
| K-60 | Medium | Database restore remains manual, key loss makes backups unrecoverable, and legacy `IEMSENC1` archives are unauthenticated | Pass 21 switched new database/files backups to `IEMSENC2` authenticated AES-256-GCM frames: AES-256-GCM tags and authenticated frame headers (magic, base nonce, index, final flag, length) reject ciphertext modification, reordering, truncation and trailing data, with no output written on failure; key via SHA-256 from `BACKUP_ENCRYPTION_KEY`/`APP_KEY`. Legacy `IEMSENC1` AES-256-CBC archives remain readable for decryption but still have no authenticated MAC and rely on the `.sha256` sidecar. Losing the key makes every `.sql.enc`, `.sqlite.enc` and `.zip.enc` backup unrecoverable. `backup:verify`/`backup:decrypt` authenticate and decrypt dumps, but loading SQL into MariaDB/SQLite remains manual. Pass 33 extends optional off-site upload (`BACKUP_OFFSITE_DISK`) to both `db:backup` dumps + sidecars (`BACKUP_OFFSITE_DATABASE_PATH`, default `backups/database`, `--no-offsite` skips, `system.backup_uploaded`/`system.backup_offsite_failed` audits, local backup kept on failure) and `backup:files` archives, through the shared `BackupOffsiteUploader`; a real remote bucket is still unverified (K-43) | Rewrite/re-encrypt legacy `IEMSENC1` archives as `IEMSENC2` during drills, keep an offline copy of `BACKUP_ENCRYPTION_KEY`/`APP_KEY` and sidecar hashes, run monthly decrypt/import drills, and verify real remote off-site copies for both database dumps and files with K-43 |
| K-61 | Medium | Accessibility baseline is implemented but not a full WCAG 2.1 AA audit | Pass 23 added skip links and focusable `main#main-content` in all HTML layouts, labelled sidebar/public nav landmarks, `aria-current="page"` on active sidebar links (46), descriptive account/notification/toggle labels, mobile sidebar `aria-controls`/`aria-expanded` with Escape-close/focus return in `app.js`, `aria-hidden="true"` on decorative icons (868 static + dynamic), `scope="col"` on all 524 table headers, accessible name on the icon-only library copy delete button, a label for the public certificate verification input, live-region flash/alert roles, heading-order fixes on public/auth pages, and skip-link/focus-visible/reduced-motion CSS. Pass 24 added explicit `aria-label` names to all 87 controls in GET search/filter forms across 40 Blade views, accessible chart names with data alternatives (`monthChart` `role="img"`/`aria-label`/`aria-describedby` to a `<details>` data table; `attendanceChart` `role="img"`/date-range label/`aria-describedby` to the daily breakdown table), a static canvas name guard, and mobile sidebar dialog semantics (`role="dialog"`/`aria-modal="true"`) with focus moved into the sidebar, Tab/Shift+Tab focus trap and focus restoration on Escape/toggle/overlay close. Pass 25 added explicit `aria-label` names to 439 previously unlabelled non-GET form controls across 45 Blade views (407 derived from nearest visible `<label>` context, 32 inline row/modal/dynamic controls given contextual labels; every non-GET control now has a programmatic label via `aria-label`/`aria-labelledby`, associated `<label for>` or wrapping label, with one pre-existing attendance status radio labelled through `<label for>`). Pass 45 darkens low-contrast custom CSS colors in `public/assets/app.css` to WCAG AA thresholds (`--iems-accent` `#2563d9`, `--iems-muted` `#566375`, `.nav-section` `#8fa5ba`, `.stat-icon.green` `#117a46`, `.stat-icon.amber`/`.badge-soft.amber` `#8a5708`, `.form-control`/`.form-select` border `#7f8da0`) and adds two `AccessibilityTest` contrast regression tests parsing `app.css` variables/rules and computing relative-luminance ratios (text/body/muted/accent/button hover/navy titles/form label/avatar/login brand and sidebar text on both gradient ends, six badges and five stat icons ≥4.5:1; form borders ≥3:1 on white/page background; `AccessibilityTest` 14/1500; pass 51 adds labelled finance adjustment view assertions at 14/1546; pass 55 adds `aria-label="Close"` to all 21 modal `.btn-close` buttons plus PDF template static checks, taking `AccessibilityTest` to 17/1701) | Remaining gaps: automated contrast checks cover the custom `app.css` palette hooks only; no full manual WCAG 2.1 AA contrast/colour-blind/screen-reader audit, Bootstrap component states outside `app.css` are not covered, and PDFs are not screen-reader audited. Run a manual keyboard + screen-reader + contrast audit per screen; treat keyboard and screen-reader checks as release criteria for new screens |
| K-62 | Low | Platform queue health monitoring is limited to the database queue and is not a full worker supervision or scaling solution | Pass 39 adds Platform → Queue health (`platform.queue.manage`): for the `database` queue it reports pending/reserved/delayed counts and oldest waiting timestamp from `jobs`; for the `database-uuids` failed driver it reports failed count/latest failure and the 50 most recent failed jobs from `failed_jobs` with only sanitised/truncated first exception lines and no payloads/traces; non-database queue connections and unsupported failed-job drivers display honest warnings and `n/a` counts. Retry requeues the stored payload on its own configured connection/queue with `attempts` reset to 0 and expired `retryUntil` cleared (invalid JSON, unknown/`sync` connections and push failures leave the failed row intact); forget deletes the failed record only. Pass 43 adds `oldest_reserved_at` and the read-only scheduled `queue:health` command (`--json`, `--pending-minutes=15`, `--failed-threshold=1`, `--fail-on-warning`) every 15 minutes with `withoutOverlapping()`, warning (`Log::warning` codes only, no payloads) for stale ready pending jobs, reserved jobs older than connection `retry_after`, failed jobs at/above threshold and unmonitorable drivers without changing queue state; it exits failure only with `--fail-on-warning`. A running queue worker is still required for retried jobs to execute and retries do not guarantee delivery/completion; there is no Horizon, Redis/SQS dashboard, worker heartbeat/supervision, built-in failure paging/alerting or real-volume queue tuning | Run `php artisan queue:work` under a process supervisor (or Horizon if adopted later); monitor queue counts on Platform → Queue health and external-monitor `php artisan queue:health --json --fail-on-warning`; use database/queue-provider tooling for non-database connections; real-volume `EXPLAIN`/workload tuning and scaling remain F-41/F-44/F-45 |
| K-64 | Medium | Queued PDF exports (pass 68, F-42) require a running queue worker and were not manually verified end-to-end with a real database queue or browser | Report cards and transcripts requested from staff/parent results or the analytics student dashboard are tracked in `pdf_exports` and rendered by `GeneratePdfExportJob` (`$tries = 1`, `$timeout = 300`) on the configured queue. With `QUEUE_CONNECTION=database` and no worker, rows stay `queued` and no file exists (the panel shows a refresh/worker note); only `completed`, unexpired `local`-disk files can be downloaded by the owning same-school user. `PdfExportService` renders via DomPDF to `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, audits `pdf_export.queued`/`completed`/`failed`, deletes partial files on failure and caps errors at 500 chars; `pdf-exports:prune` (daily 02:40, requiring the scheduler) removes expired records/files and stale >24 h unfinished rows with `--dry-run`. Automated `PdfExportTest` 7/106 uses `QUEUE_CONNECTION=sync`/`Queue::fake()` and `Storage::fake`; no real database-queue worker end-to-end generation or manual real-browser click-through was performed for pass 68. Finance receipts, library label sheets and attendance report PDFs remain synchronous (small/quick; see K-65) and legacy synchronous report-card/transcript routes remain | Run `php artisan queue:work` under a process supervisor (see K-62), keep the scheduler running, and perform the manual pass 68 check in `INSTALLATION_GUIDE.md` (request report card/transcript as staff and linked parent, wait for completion, download and inspect the PDFs, verify owner/tenant/expired/queued guards and prune dry-run/real run) |
| K-65 | Low | Finance receipts, library label sheets and attendance report PDFs remain synchronous PDF responses | Pass 68 queues only report cards and transcripts; receipt PDFs, library barcode/QR label sheets and attendance report exports still render and stream in the request (attendance report export also supports CSV and is throttled by `throttle:exports`). They are small/quick and unchanged by pass 68, so a slow PDF engine or large label batch can still lengthen those requests | Keep them synchronous unless measured request times justify queueing; if queued later, reuse the `pdf_exports` ownership/expiry/download pattern |
| K-66 | Low | Transcript-preparation roster XLSX exports (pass 69) and student master roster exports (pass 78 CSV/XLSX/PDF) are only structurally tested, not manually opened in spreadsheet/PDF viewers | `XlsxWriterService` writes a deliberately small single-sheet inline-string XLSX package via PHP `ZipArchive` (bold/frozen header, no formulas or advanced styling); `ResultRosterExportTest` and `StudentRosterTest` validate ZIP entries, XML parsing, headers/content, tenant isolation and filters, plus PDF/CSV response signatures and rendered template markup; the generated `.xlsx` workbooks were not opened manually in Microsoft Excel, LibreOffice Calc or Google Sheets, and the roster PDF visual/WCAG layout was not manually audited | Manually open exported roster workbooks in Excel/LibreOffice/Google Sheets and review/print the roster PDFs before relying on them for production transcript preparation or the master register; replace the writer with a full library only if formatting/formula needs grow (requires dependency approval) |
| K-67 | Low | Custom report-builder XLSX/PDF/HTML exports (pass 70) are structurally tested only and were not manually opened/reviewed | `CustomReportBuilderTest` validates XLSX ZIP entries/XML/header/filter/school isolation (reusing the small dependency-free `XlsxWriterService`: single worksheet, inline strings, bold/frozen header, no formulas/advanced styling), PDF content type/filename/`%PDF-` and empty state, and standalone HTML attachment markup/scoped headers/filters/tenant isolation/empty state; generated `.xlsx` workbooks were not opened in Microsoft Excel/LibreOffice Calc/Google Sheets, and PDF/HTML visual layout, print pagination and screen-reader accessibility were not manually reviewed. Snapshots and scheduled delivery remained CSV-only in pass 70 (pass 71 later made their formats configurable) | Manually open exported custom-report workbooks in Excel/LibreOffice/Google Sheets and review/print the PDF and HTML exports before relying on them; replace `XlsxWriterService` with a full library only if formatting/formula needs grow (requires dependency approval) |
| K-68 | Low | Formatted custom-report snapshots and scheduled-delivery artifacts (pass 71 XLSX/PDF/HTML) are structurally tested only, and real email/off-site/queue delivery was not verified live | `CustomReportBuilderTest` and `ReportDeliveryTest` validate `snapshot_format` storage/defaults/validation, format-specific snapshot paths/extensions/MIME types/downloads/audits, format-change invalidation, XLSX ZIP/XML content, PDF `%PDF-` content and standalone HTML markup, email attachment name/MIME/body and off-site upload plus `.sha256` sidecar under `Storage::fake('offsite')`/`Mail::fake()`; generated snapshot/delivery XLSX/PDF/HTML files were not manually opened/reviewed in Microsoft Excel/LibreOffice Calc/Google Sheets or for PDF/HTML visual/print/screen-reader accessibility, and no live SMTP/remote-storage upload or real database-queue worker run was performed | Manually generate and review XLSX/PDF/HTML snapshots in spreadsheet/PDF/HTML viewers, exercise scheduled delivery with a configured live mailer/off-site disk and running queue worker before relying on formatted delivery in production; keep CSV as default or fall back to CSV if a viewer/delivery target is incompatible |
| K-69 | Low | Controlled duplicate merge and archived-profile UI (pass 79) are automated-test-verified only and there is no unmerge/undo workflow | `StudentDuplicateMergeTest` covers candidate signals, preview, transactional transfer of 23 related record groups with conflicting unique/same-year rows preserved on the archived source, guardian/portal/profile handling, snapshots, audit, merge history, read-only archived profiles, merged-source redirect, roster/default/duplicate exclusion and endpoint guards; no manual multi-tab/browser merge drill was performed and recovery relies on stored `student_merges` snapshots/audit rather than an automated restore command | Perform a manual browser drill; add an explicit snapshot-based restore tool if operational needs require undo |
| K-70 | Low | Student Excel/XLSX import and the XLSX import template (pass 80) are reader/structural-test verified only, not manually reviewed in Excel, LibreOffice, Google Sheets or similar spreadsheet software | `XlsxStudentImportTest` builds and parses real ZIP/XML workbooks through `XlsxWriterService`/`XlsxReaderService` (shared/inline/formula strings, sparse cells, custom worksheet relationships, built-in/custom date formats and 1900/1904 dates), exercises the full wizard/legacy import paths and rejects malformed/missing-sheet/invalid-XML/empty/unsupported `.xls` input without writing records; manual opening/editing/saving of generated templates and real spreadsheets, formula/format edge cases in other producers and very large workbook performance were not verified in desktop/online spreadsheet applications | Download and round-trip the XLSX template in Excel/LibreOffice/Google Sheets and import a real school workbook in a manual QA pass |
| K-71 | Low | Dedicated parent/guardian directory and management UI (pass 81) are automated-test-verified only and were not manually walked through in a browser or with a screen reader | `GuardianManagementTest` covers directory permission/navigation, tenant-scoped local links and shared guardians, search/filters/stats/archived links, contact normalization/validation/global phone uniqueness/verification reset and audits, idempotent verify/unverify, transactional idempotent portal account provisioning/collision/archived-only block, link/unlink rules/audits and review-only archived/merged profiles; `AccessibilityTest`, `ResponsiveTablesTest`, `SecurityHeadersTest` and `OnboardingAndEmptyStatesTest` add static/rendered checks for the new guardian views and routes; no manual browser click-through, responsive-device check or real screen-reader walkthrough of the guardian screens was performed | Walk through the guardian directory, profile, create/edit, verify/unverify, portal-account and link/unlink screens in a real browser at desktop/mobile widths and with a screen reader during manual QA |
| K-63 | Low | Analytics cache freshness depends on Eloquent model events and TTL fallback for raw SQL writes | Pass 40 caches the web `/analytics` dashboard summary per school/academic year via `AnalyticsSummaryService` for `ANALYTICS_CACHE_TTL` seconds (default 300; `0` disables caching). Pass 41 adds event-driven invalidation: `AnalyticsCacheInvalidator` listens to `saved`/`deleted` on the analytics-relevant models (pass 42 adds `Course`, now 18 models: academic years, assignment submissions, attendance records/sessions, course enrolments, courses, exams/marks, grade levels, invoices, lesson progress, payments, quiz attempts, sections, students/enrolments, subjects and teachers); a write bumps the per-school generation in `analytics.summary.version.school.{schoolId}` (UUID) so the next request recomputes live, while other schools keep their cache. Dashboard cache keys include the generation: `analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp\|0}.version.{generation}` (or `.year.none.version.{generation}`); pass 42 caches `GET /api/v1/analytics/overview` with the same TTL/generation and an `analytics.overview.v1` key (`.year.none.version.{generation}` when no year), exposes `data.cached` and `data.generated_at` (= `computed_at`), and accepts `?refresh=1`. Old-generation entries are unreachable and expire by TTL. Cached pages show their computed time, a lag warning and a **Refresh now** link (`?refresh=1`) that forgets the current key and recomputes; cache-store `get`/`put`/`forget`/invalidation exceptions fall back to live computation/TTL expiry, and pass 42 `AnalyticsCachingTest` (8 tests / 106 assertions) forces cache-store `get`/`put`/`forget`/`forever` failures to cover web/API live fallback and ignored invalidation write failure. Pass 44 adds `AnalyticsSummaryService::reportSummary()` caching the reports index summary per school/academic year under key `reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp\|0}.version.{generation}` (or `.year.none.version.{generation}`) with the same `ANALYTICS_CACHE_TTL` and per-school generation; `ReportController@index` passes freshness state and the reports view shows computed time, cached/live/disabled/unavailable notices, a TTL lag warning and **Refresh now** (`?refresh=1`, preserving `academic_year_id`) only when caching is enabled and healthy, falling back live with "Reports cache unavailable" on cache-store failure. `AnalyticsCachingTest` is now 11 tests / 153 assertions (report cache hit/invalidation and finance-write refresh, report failure fallback without Refresh link, report permission denial not populating cache, TTL `0` report assertions). Raw SQL or query-builder bulk writes bypass Eloquent events, so they can lag until TTL expiry or Refresh; CSV exports remain live/uncached by design; real-volume tuning remains F-41/F-44 | Prefer Eloquent writes or use Refresh/`ANALYTICS_CACHE_TTL=0` for immediate freshness after bulk SQL; event invalidation is in place for normal writes, API overview and reports index summary are cached, failure paths are tested, while raw-write lag and real-volume tuning remain F-41/F-44 |

## 6. Resolved issues (kept for history)

| ID | Was | Resolution |
| --- | --- | --- |
| K-08 | Staff attendance and leave were schema-only | Implemented `staff.attendance.*` and `staff.leave.*` routes/views with tests (`StaffAttendanceAndLeaveTest`) |
| K-14 | Analytics monthly query was MySQL-specific (`DATE_FORMAT`) | `AnalyticsController` now chooses a driver-aware month expression (SQLite/MySQL/PostgreSQL/SQL Server) |
| K-15 | Analytics and CSV report exports untested | Added `AnalyticsAndReportsTest` (dashboard aggregates, reports index, CSV exports) |
| K-21 | Register locking untested | Covered in `AcademicOperationsTest` (423 on re-submission, 422 double lock) |
| K-22 | Timetable clash detection untested | Covered in `AcademicOperationsTest` (section/teacher/classroom overlaps) |
| K-23 | PDFs untested | Smoke tests in `AdminAndDocumentsTest` assert `application/pdf` responses for report card, transcript and receipt, plus unverified receipt 404; certificate PDF not separately asserted (verification tested) |
| K-25 | LMS assignments/quizzes/library/messaging untested | Covered in `LmsModulesTest` |
| K-26 | User management, settings, audit untested | Covered in `AdminAndDocumentsTest` |
| K-29 | No automated database backups or scheduler entry | Added `db:backup` command (MySQL/MariaDB dump, SQLite `VACUUM INTO`), daily 01:30 schedule in `routes/console.php`, retention pruning, audit row and `DatabaseBackupTest`; file/off-site/UI gaps were later closed under K-41, and pass 20 (F-40) made database dumps encrypted at rest by default (`.sql.enc`/`.sqlite.enc` + `.sha256`) |
| K-06 | Refunds and scholarships were schema-only | Added refund request/approve/reject flow (`finance.refund` for decisions, reserved refundable balance) and administrative scholarship records (percent/fixed, toggle, delete) with audit and tests in `FinanceWorkflowTest`; no ledger mutation by design (see K-42) |
| K-07 | LMS discussions and course certificates were schema-only | Added course discussion threads/replies/moderation and auto-issued course certificates with ownership views, public verification and tests in `LmsDiscussionsAndCertificatesTest` |
| K-11 | Profile editing was password-only | Added `PUT /profile` (`profile.update`) for name/email/phone with validation, privileged-field protection and audit row; tests in `IndicatorsAndAccountManagementTest` |
| K-12 | Role deletion was not implemented | Added guarded `DELETE /roles/{role}` blocking system roles, platform roles for non-platform admins and roles assigned to users; tests in `IndicatorsAndAccountManagementTest` |
| K-17 | Educational indicators had no management UI | Added school-scoped indicator CRUD (`indicators.*`, `indicators.manage`) with validation, filters, audit and tests in `IndicatorsAndAccountManagementTest` |
| K-28 | Refund requests did not affect balances | Resolved with the administrative refund workflow: pending and approved refunds reserve refundable balance; payments/invoices remain unmutated per specification |
| K-36 | `.env.example` contained Laravel defaults | Updated to IEMS defaults (MariaDB `iems`, local URL, database session/cache/queue) and backup variables |
| K-39 | Academic/directory/student-record/announcement workflows lacked dedicated tests | Added `AcademicAndDirectoryTest` and `StudentRecordsAndAnnouncementsTest`; also fixed a nullable `employee_no` undefined-key bug in teacher/staff creation |
| K-19 | Student number format was not editable in the UI | Added Settings format field with validation, live preview and lock after first issuance (`SettingsAndRateLimitTest`) |
| K-30 | No CI pipeline | Added `.github/workflows/tests.yml` (PHP 8.3 + SQLite: composer install, key generate, view cache, full suite); pass 8 replaced it with `.github/workflows/ci.yml` adding Pint lint and static checks alongside the test job |
| K-33 | Email channel was not implemented | Added school-scoped email templates, `EmailManager`/`EmailNotifier`, queued `SendEmailJob` with retries, honest `email_logs` statuses, Settings test-email form and recent log (`EmailChannelTest`) |
| K-37 | Only login was rate limited | Added named per-user limiters `exports` (10/min), `analytics` (20/min), `reports` (30/min) applied to heavy endpoints (`SettingsAndRateLimitTest`) |
| K-41 | Automated backups covered the database only | Added `backup:files` (encrypted/checksummed archives of uploads + `.env`, retention, optional off-site upload), `backup:verify`, `backup:restore-files` (overwrite guard, zip-slip checks), platform-only Backups screen with safe download/audit; local MariaDB `mysqldump` path verified manually (`FilesBackupTest`). Pass 20 added default encryption for database dumps plus `backup:decrypt` and decrypt-aware `backup:verify` (K-60 records the remaining format/restore limits) |
| K-45 | Administrators had no way to test SMS without marking a student absent | Added Settings "Send test SMS" (`settings.sms.test`, `sms.configure`) using the same outbox/`SendSmsJob` pipeline and `sms_logs`, with honest `accepted`/`failed`/`pending_configuration` outcomes and no delivery claim (`SmsTestMessageTest`) |
| K-46 | Fee types/structures lacked edit/delete UI and routes; public course screen crashed for staff (`$student` undefined) and courses had no delete action | Added fee type/structure update/delete with guards and audits; fixed `$student` view data; added course edit form and admin-only delete with enrollment guard and file cleanup (`FeeAndCourseCrudTest`) |
| K-48 | Duplicate provider transaction IDs could be submitted to multiple invoices | Added `UniquePaymentReference` validation for staff and portal payments and unique index `payments_school_method_reference_unique` on `(school_id, method, provider_transaction_id)` (migration `2026_12_16_161124`); tested in `FinanceIntegrityTest` | 
| K-49 | Bulk invoice generation from fee structures failed with 500 ("Undefined variable $year") | `FinanceService::generateInvoices()` now captures `$year` in its transaction closure; full generation workflow covered in `FinanceIntegrityTest` (database migration applied locally on MariaDB) |
| K-18 | Grade levels were not hard-limited to 7-12 | `AcademicController` store/update now validate `level` between 7 and 12; academic UI labels/min/max updated; tested in `AcademicAndDirectoryTest` |
| K-38 | Approved leave did not auto-mark staff attendance days | `StaffController@reviewLeave` auto-marks every unlocked date in an approved leave range as `on_leave` in a transaction (creating/updating rows, leaving colleagues, other schools, rejected requests and locked dates untouched) with an audit day count and screen notes; tested in `StaffAttendanceAndLeaveTest`. Locked dates are reported as skipped (pass 10/K-50) |
| K-47 | Rejected payments kept their provider transaction ID and it could not be reused | Added `POST /finance/payments/{payment}/release-reference` (`finance.payments.release-reference`, `finance.verify`) clearing only the transaction ID on rejected payments, with `finance.payment_reference_released` audit, a Payments screen button, and tests in `FinanceIntegrityTest` |
| K-02 | SMS delivery receipts (webhooks) were not implemented; status stopped at `accepted` | Pass 7: signed callback route `POST /sms/callback/{provider}` (`SmsWebhookService`), provider `sendBulk` contract, sandbox driver (`sandbox_accepted`), inbound `sms_logs`, and local simulation commands/fixtures (`SmsSandboxWebhookTest`). Live provider receipt formats still await authorization (K-01) |
| K-04 | `payment_webhooks` table was unused | Pass 7: written by `PaymentWebhookService` for every callback; migration `2026_12_16_170000` added nullable `school_id`, `provider_transaction_id` and unique `(provider, provider_transaction_id)` index; invalid signatures stored `signature_valid=false`, quarantined callbacks keep `processed=false` + `error`, matched confirmations keep payments pending and set `processed=true` (`PaymentSandboxWebhookTest`) |
| K-05 | Payment integration rows were ignored by payment code | Pass 7: `PaymentManager` resolves enabled `type=payment` integrations to `HttpPaymentGateway` (live with complete credentials) or `SandboxPaymentGateway` (sandbox with `webhook_secret`), live preferred, honest `unconfiguredReason()` |
| K-51 | Bulk SMS campaign scheduling and per-school opt-in/rate controls were not implemented | Pass 9: migration `2026_12_16_181638_add_scheduling_to_sms_campaigns_table` adds `scheduled_at` + `failure_reason`; campaigns can be scheduled (`status=scheduled`, `sms.campaign_scheduled` audit), dispatched early or cancelled; `sms:dispatch-scheduled` runs every minute (`withoutOverlapping()`) and queues due campaigns, deferring disabled/daily-limit blockers and failing permanent ones honestly; `SmsCampaignLimits` enforces per-school `sms_campaigns_enabled`, `sms_campaign_max_recipients` (default 2000) and `sms_campaign_daily_limit` (default 5000) editable in Settings (`settings.manage`) and exposed in preview JSON; covered in `SmsCampaignTest` (16 tests / 316 assertions). Live provider delivery still awaits credentials (K-01) |
| K-31 | No REST/JSON API | Pass 7 (approved dependency `laravel/sanctum` 4.5): `/api/v1` with 47 routes, Sanctum bearer tokens, 12 API Resources, permission middleware, `api`/`api-auth` rate limiters, student/parent portal endpoints, and `ApiV1Test` (13 tests / 149 assertions). `API_DOCUMENTATION.md` §8-9 documents API and webhooks |
| K-53 | Online payment initiation was API-only with no web portal button | Pass 10: student/parent portal invoice pages now detect the school's online gateway (`PaymentManager`, showing live/sandbox mode or the honest unconfigured reason) and provide an **Initiate online payment** form (`PortalOnlinePaymentRequest`: `amount` ≤ balance, optional `payer_phone`) posting to `portal.student.invoices.initiate` / `portal.parent.invoices.initiate`. Both routes enforce portal ownership/child link and paid-invoice guard, call `PaymentService::initiateOnlinePayment()` (pending payment only, no auto-verification), audit `finance.payment_initiated`, flash the provider message and offer an external redirect link when the adapter returns one. Tested on both student and parent web portals in `PaymentSandboxWebhookTest` (including unconfigured/test-mode 422, ownership 403, balance validation and no HTTP calls in sandbox) |
| K-50 | Staff attendance register had no lock or correction-request workflow | Pass 10: migration `2026_12_16_184235_create_staff_attendance_lock_and_corrections_tables` adds `staff_attendance_locks` (unique `school_id` + `date`, locker/time) and `staff_attendance_corrections` (old/new status + remarks, reason, requester, reviewer, review remarks, status, reviewed_at); `StaffAttendanceLock`/`StaffAttendanceCorrection` models and permissions `staff.attendance.lock`, `staff.attendance.correct`, `staff.attendance.approve` (catalogue now 81). Locking a marked date (`POST /staff/attendance/lock`, requires lock permission) blocks direct register saves with 423; correction requests are allowed only on locked dates, block duplicates/no-op changes, are reviewed approve/reject (422 on re-review, tenant-scoped 404), and approval updates the record inside a transaction. Approved leave auto-marking skips locked dates and reports the skipped count; staff correction list/forms added and covered in `StaffAttendanceAndLeaveTest` (6 tests / 138 assertions) |
| K-13 | Unused permission screens | Pass 11: `platform.settings.manage` now guards `/platform/settings` (platform name/support contacts/maintenance notice stored in `system_settings`, audited); `finance.configure` now guards `/finance/settings` (per-school payment instructions and finance contact shown on portal invoice pages, audited; granted to `finance_officer`); `messages.oversight` now guards `/messages/oversight` (school-scoped searchable conversation list, moderator thread access; granted to `principal`). Covered in `AdministrationSurfacesTest` (3 tests / 62 assertions) |
| K-09 | `system_settings` and framework `notifications` were unused | Pass 11: `SystemSetting::values()` added and the platform settings screen reads/writes `system_settings` (`platform_name`, `support_email`, `support_phone`, `maintenance_notice`); the layout uses the platform name in titles and renders the maintenance notice banner. Pass 12: the framework `notifications` table is now used by the in-app notification inbox (`App\Notifications\*` database notifications fanned out by `NotificationService` for absences, published announcements and verified/rejected payments; `/notifications` list/unread/read/read-all/open with ownership checks and topbar unread badge); covered by `NotificationInboxTest` (4 tests / 81 assertions) |
| K-44 | CI workflow had only been validated locally | Repository pushed to `https://github.com/astawus/astu` (`main`, SHA-256 object format). `.github/workflows/ci.yml` updated to `actions/checkout@v7` (SHA-256 support) and `actions/cache@v5` (Node 24), and `tests/Unit/.gitkeep` keeps the empty unit-test directory tracked. GitHub Actions run `49970976489` passed all three jobs: `tests` (149 tests / 2462 assertions), `lint` and `static`; pass 46 added a fourth `database` job on MariaDB 10.11 and run `51110008801` (commit `050d9db`) passed all four jobs (`tests` 280/6322, `database` migrations/seeders + 280/6322, `lint`, `static`) |

## 7. Documentation notes

- `API_DOCUMENTATION.md` documents the web routes (sections 4-7), the REST API v1
  (section 8) and webhooks (section 9); the authoritative list is
  `php artisan route:list --except-vendor` (436 routes: 378 web + 55 API v1 + 2 callback
  routes + 1 CSP report endpoint) and should be refreshed when routes change.
- `DATABASE_SCHEMA.md` reflects the 42 migrations (39 application + 3 framework), 103 tables,
  89 models and 43 factories, and summarises framework tables including Sanctum
  `personal_access_tokens`.
- `TESTING_REPORT.md` is the source of truth for the passing suite; numbers in other docs
  should match it (467 tests / 15148 assertions / 83 test classes at last local
  verification on SQLite; pass 80 code commit `0b05409` / docs commit `76f2061` CI run `53227910767` on `76f2061` passed all four jobs including MariaDB 10.11; pass 79 code commit `d56a98b` / docs commit `5cb20c7` CI run `53184144071` on `5cb20c7` passed all four jobs including MariaDB 10.11; pass 78 code commit `c2e6ce2` / docs commit `023165f` CI run `53175980168` on `023165f` passed all four jobs including MariaDB 10.11; pass 77 docs CI run `53090757970` on `5ddea91` passed all four jobs; pass 81 code commit `64839d8` / docs commit `7be3a87` CI run `53233387260` on `7be3a87` passed all four jobs including MariaDB 10.11; historical: pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; pass 72 CI run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four jobs including MariaDB 10.11; pass 68 CI run `52098582400` on `9e41cd1` passed all four jobs
  including MariaDB 10.11; pass 69 CI run `52752073745` on commit `5df1723` (code commit
  `4f96dac`) passed all four jobs including MariaDB 10.11; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11).
- Pass 7 added `laravel/sanctum` 4.5.0 as an approved dependency; composer.lock/composer.json
  reflect it. Pass 8 added the `sms.campaigns` permission, the `sms_campaigns`
  migration/table and `.github/workflows/ci.yml`. Pass 9 added campaign scheduling
  (`scheduled` status, `scheduled_at`, `failure_reason`), the `sms:dispatch-scheduled`
  every-minute schedule and per-school campaign switch/limits (`SmsCampaignLimits`, Settings
  school form). Pass 10 closed K-53 (web portal online payment initiation UI) and K-50
  (staff attendance lock/correction workflow), adding 6 web routes (2 portal initiate + 4
  staff lock/correction), 3 permissions (catalogue now 81 permissions), the
  `2026_12_16_184235_create_staff_attendance_lock_and_corrections_tables` migration/tables
  and new tests in `PaymentSandboxWebhookTest` and `StaffAttendanceAndLeaveTest`. Pass 11
  closed K-09/K-13: platform settings screen using `system_settings` + maintenance notice
  banner + platform name in titles, finance payment-instruction settings shown on portal
  invoices, and the message oversight list; 5 new web routes (293 routes: 244 web + 47 API
  v1 + 2 callbacks), permission grants only (`finance_officer` gains `finance.configure`,
  `principal` gains `messages.oversight`, catalogue remains 81), new
  `AdministrationSurfacesTest` (3 tests / 62 assertions; suite 145 tests / 2381 assertions
  across 32 classes). Pass 12 implemented the in-app notification inbox (F-26) closing K-09:
  framework `notifications` table used via `NotificationService` and four database
  notifications, triggers for absences (linked student/guardian accounts, same school,
  active only, respects `attendance_absence_alert`, deduped per session/student/user),
  published announcements (audience/school scoped, author excluded, only created or
  draft→published, not on edits) and verified/rejected payments (linked portal accounts,
  deduped per payment/status); 4 new web routes (`/notifications`, `read-all`, `{id}/open`,
  `{id}/read`; total 297 routes: 248 web + 47 API v1 + 2 callbacks), no new permissions or
  migration, topbar bell with unread badge, and `NotificationInboxTest` (4 tests / 81
  assertions; suite 149 tests / 2462 assertions across 33 classes). K-43 (live SMTP/off-site
  verification) remains deferred; `.env.example` remains ready for configuration later.
  K-44 closed: the repository is pushed to `https://github.com/astawus/astu` (`main`),
  `.github/workflows/ci.yml` runs with `actions/checkout@v7` (SHA-256 repo support) and
  `actions/cache@v5`, `tests/Unit/.gitkeep` is tracked, and GitHub Actions run
  `49970976489` passed all three jobs (`tests` 149/2462, `lint`, `static`).
- Pass 13 implemented F-28 (student CSV import wizard): `StudentImportController` +
  `StudentImportService` add `students.import`-guarded routes `GET /students/import`,
  `GET /students/import/template`, `POST /students/import/analyze`, `preview`, `confirm` and
  `GET /students/import/{token}/errors` (6 new web routes; total 303 routes: 254 web + 47 API
  v1 + 2 callbacks). CSV uploads are stored privately per school/user with 24-hour pruning;
  mapping is auto-suggested from header aliases, validated, previewed with a no-write dry-run
  (row validation + section capacity) and confirmed transactionally with guardian linking,
  temp-state cleanup and `student.imported` audit; the legacy `POST /students/import` uses the
  same service. Covered by `StudentImportWizardTest` (4 tests / 91 assertions; suite 153 tests
  / 2553 assertions across 34 classes). No new permissions (81), roles (17) or migration (17).
  Pushed to `astawus/astu` (`main`, commit `c79c672`); GitHub Actions CI run `49973652067`
  passed all three jobs (`tests` 153/2553, `lint`, `static`).
- Pass 14 implemented F-29 (timetable substitutions and exam invigilation rosters):
  `TimetableSubstitution` + `timetable_substitutions` and `ExamInvigilation` +
  `exam_invigilations` migrations/tables, `TimetableSubstitutionController` and
  `ExamInvigilationController`, views `timetable/substitutions.blade.php` and
  `exams/invigilation.blade.php`, links from the timetable index/exam detail/sidebar, and 7
  new web routes (total 310 routes: 261 web + 47 API v1 + 2 callbacks). Substitutions enforce
  session-teacher, weekday, academic-year and duplicate rules and check substitutes against
  regular periods and same-date substitutions; invigilation enforces active same-school
  teachers/classrooms, duplicate-teacher and single-lead rules and warns on same-date
  cross-exam assignments; mutations are tenant-scoped and audited. Two new permissions
  `timetable.substitutions` and `exams.invigilation` bring the catalogue to 83 (roles remain
  17; `academic_director` gets both, `exam_officer` gets `exams.invigilation`, `school_admin`
  via wildcard). Covered by `TimetableSubstitutionsAndInvigilationTest` (2 tests / 137
  assertions; suite 155 tests / 2690 assertions across 35 classes). Pushed to
  `astawus/astu` (`main`, commit `975a775`); GitHub Actions CI run `50114487091` passed all
  three jobs (`tests` 155/2690, `lint`, `static`).
- Pass 15 implemented F-30 (physical library catalogue, barcode/QR labels, lending and
  fines): `LibraryTitle`/`LibraryCopy`/`LibraryLoan` models, `library_titles`/
  `library_copies`/`library_loans` migration/tables, `LibraryService`, dependency-free
  `Code128Barcode` and `QrCode`, `Library\CatalogueController` and
  `Library\CirculationController`, views under `resources/views/library/`, and 10 new web
  routes (total 320 routes: 271 web + 47 API v1 + 2 callbacks). Catalogue browse/search
  (`library.catalogue.index`, `lms.view`), staff title/copy management
  (`library.catalogue.manage`, school-unique uppercase or auto-generated
  `LIB-{SCHOOLCODE}-00001` barcodes, deletion guards, tenant 404s, audits) and labels
  (Code 128B + QR `IEMS:CP:{copyId}`); circulation (`library.loans.manage`) issues by
  barcode/QR to active same-school students with one active loan per title per student,
  returns idempotently, restores copy availability and creates unpaid `library_fine`
  invoices (`LIB-` prefix via `FinanceService::nextInvoiceNumber`) for late returns; finance
  invoice filter/create/show supports `library_fine`. New permissions
  `library.catalogue.manage` and `library.loans.manage` granted to `librarian` (catalogue
  83 -> 85; `school_admin` wildcard; roles remain 17). Covered by
  `LibraryCatalogueAndLendingTest` (3 tests / 169 assertions; suite 158 tests / 2859
  assertions across 36 classes). Pushed to `astawus/astu` (`main`, commit `9ec5406`);
  GitHub Actions CI run `50137574478` passed all three jobs (`tests` 158/2859, `lint`,
  `static`). K-43 and live SMS/payment credentials remain deferred.
- Pass 16 implemented F-34 (two-factor authentication for privileged roles): migration
  `2026_12_17_194719_add_two_factor_columns_to_users_table` adds encrypted
  `two_factor_secret`/`two_factor_recovery_codes` (hidden), `two_factor_confirmed_at` and
  `two_factor_last_timestep` to `users`; pure-PHP `Totp` (RFC 6238 SHA-1, 6 digits, 30 s,
  ±1 step, base32, provisioning URI) and `TwoFactorService` (prepare/confirm/enable/disable,
  8 bcrypt-hashed single-use recovery codes, TOTP/recovery verification, replay protection)
  back web and API login. `User::PRIVILEGED_ROLE_SLUGS` and platform-scoped roles must
  enrol; `EnsureTwoFactorEnrollment` redirects enrolled-less privileged sessions to
  `GET /profile/two-factor` (exempting profile password/2FA and logout); `GET/POST
  /two-factor/challenge` provides the throttled sign-in challenge; profile setup/confirm/
  disable routes require the current password and privileged accounts cannot disable 2FA;
  `POST /users/{user}/reset-two-factor` (`users.manage`, tenant/self/platform-admin guards,
  `user.two_factor_reset` audit) lets admins reset another user's 2FA. API login requires
  `two_factor_code` for enabled accounts (422 + `api-two-factor:` throttle on failures),
  refuses unenrolled privileged accounts with 403, and `UserResource` adds
  `two_factor_enabled`/`two_factor_enrollment_required`. No new permissions/roles
  (85/17); 7 new web routes (total 327 routes: 278 web + 47 API v1 + 2 callbacks); 21
  migrations (18 application + 3 framework); 91 tables. New `TwoFactorAuthenticationTest`
  (14 tests / 261 assertions); updated `ApiV1Test` (13/150); suite 172 tests / 3121
  assertions across 37 classes. Limitations recorded as K-56 (web-only enrolment, no
  WebAuthn/push, no recovery-code regeneration screen, 2FA optional for non-privileged
  users; at pass 16 time existing API tokens were unaffected until revoked, while pass 28
  added token revocation on own-2FA disable and session/token revocation on admin resets
  and suspension, and pass 29 added self-service recovery-code regeneration). Pushed to `astawus/astu` (`main`, commit
  `c75dfbf`); GitHub Actions CI run `50222004195` passed all three jobs (`tests` 172/3121,
  `lint`, `static`).
- Pass 17 implemented F-36 (audit log export and retention): `GET /audit/export`
  (`audit.export`, `throttle:exports` 10/min) streams a UTF-8 CSV of filtered audit rows
  (`action`, `user_id`, `from`, `to`, `q`), scoped to the user's school or all schools for
  platform admins, bounded to rows before the export, with spreadsheet
  formula prefixes neutralised and `audit.exported` audited; the audit screen adds an Export
  CSV button and retention note. `config/audit.php` (`AUDIT_RETENTION_DAYS`, default 365,
  minimum 30) and `audit:prune` (scheduled daily 02:15, `--dry-run`, `--days=`, `--force`,
  1,000-row chunks, `system.audit_pruned` audit). New permission `audit.export` granted to
  `multi_school_admin`, `principal` and `ict_admin` (plus wildcards), catalogue 85 -> 86,
  roles remain 17; 1 new web route (total 328: 279 web + 47 API v1 + 2 callbacks); 21
  migrations and 91 tables unchanged. New `AuditLogExportAndRetentionTest` (6 tests / 61
  assertions); suite 178 tests / 3182 assertions across 38 classes. Limitations recorded as
  K-57. Pushed to `astawus/astu` (`main`, commit `4db29cb`); GitHub Actions CI run
  `50224255588` passed all three jobs (`tests` 178/3182, `lint`, `static`). Pass 30 later
  added row-capped/cursor-paged exports (`AUDIT_EXPORT_MAX_ROWS`, `limit`, `after_id`,
  `X-IEMS-Export-*` headers), narrowing K-57.
- Pass 18 implemented F-38 (file upload scanning and type allow-lists): `config/uploads.php`
  defines per-surface profiles (`student_photo`, `school_logo`, `library_material`,
  `lesson_material`, `assignment_attachment`, `assignment_submission`, `student_csv`) with
  extensions, maximum KB, disk and canonical MIME per type; `UploadService` + `ValidUpload`
  enforce safe filenames (blocked script/executable segments, path/control characters),
  allowed extensions, non-empty/size limits, content signatures (PDF header, image
  `getimagesize` + 40M-pixel cap, OLE, ZIP/Office expected entry, MP4 `ftyp`, UTF-8 NUL-free
  CSV/TXT) and store accepted files under UUID names with verified extensions and canonical
  MIME; `UploadScanner` performs chunked built-in EICAR and script-tag checks and runs an
  optional `UPLOAD_SCANNER_COMMAND` (with `UPLOAD_SCANNER_TIMEOUT`, fail closed) with
  scanner blocks audited `security.upload_blocked`. Applied to student admission/update
  photos, school logo, legacy and wizard CSV uploads, LMS library materials, lesson files,
  assignment attachments and student submissions; replacement deletes the old file only
  after the new one validates and stores. No new routes, permissions, roles, migration or
  tables (328 routes, 86 permissions, 17 roles, 21 migrations, 91 tables unchanged); new
  `FileUploadSafetyTest` (6 tests / 87 assertions); suite 184 tests / 3269 assertions across
  39 classes. Limitations recorded as K-58. Pushed to `astawus/astu` (`main`, commit
  `53a80d4`); GitHub Actions CI run `50372023461` passed all three jobs (`tests` 184/3269,
  `lint`, `static`).
- Pass 19 implemented F-39 (Content Security Policy and browser security headers):
  `App\Http\Middleware\SecurityHeaders` (global middleware, plus exception responder hook)
  emits a per-request nonce CSP (`script-src 'self' 'nonce-...'`, no script
  `unsafe-inline`/`unsafe-eval`), `style-src 'self' 'unsafe-inline'`, `default-src 'self'`,
  `object-src 'none'`, `frame-ancestors 'none'`, `base-uri 'self'`, `form-action 'self'`,
  `img-src 'self' data:`, `font-src`/`connect-src`/`media-src`/`worker-src`/`manifest-src
  'self'`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`,
  `Permissions-Policy`, `Cross-Origin-Opener-Policy: same-origin`,
  `X-Permitted-Cross-Domain-Policies: none`, and HTTPS-only HSTS; 68 inline Blade handlers
  across 38 views replaced with `data-*` attributes handled by external
  `public/assets/app.js` loaded in every HTML layout, and remaining inline scripts carry
  `nonce="@cspNonce"` (Blade directive in `AppServiceProvider`). No new routes, permissions,
  roles, migration or tables (328 routes, 86 permissions, 17 roles, 21 migrations, 91 tables
  unchanged); new `SecurityHeadersTest` (5 tests / 87 assertions); suite 189 tests / 3356
  assertions across 40 classes. Limitations recorded as K-59. Pushed to `astawus/astu`
  (`main`, commit `e628589`); GitHub Actions CI run `50386256365` passed all three jobs
  (`tests` 189/3356, `lint`, `static`).
- Post-pass 19 dashboard routing bug fix (2026-12-19): local XAMPP reproduced
  `RouteNotFoundException: Route [dashboard.platform] not defined` on `/dashboard`;
  `User::dashboardRoute()` now returns defined route names (`platform.dashboard`,
  `school.dashboard`, `teacher.dashboard`, `student.dashboard`, `parent.dashboard`).
  New `DashboardRoutingTest` (5 tests / 55 assertions); suite 194 tests / 3411 assertions
  across 41 classes. No new routes, permissions, roles or migration. Pushed to
  `astawus/astu` (`main`, commit `816adb1`); GitHub Actions CI run `50389841652` passed
  all three jobs (`tests` 194/3411, `lint`, `static`).
- Pass 20 implemented F-40 (encrypted database backups at rest):
  `db:backup` now encrypts MySQL/MariaDB `.sql` and SQLite dumps by default into
  `.sql.enc`/`.sqlite.enc` via `BackupFileService` (`IEMSENC1` AES-256-CBC, random 16-byte
  IV, streamed 1 MiB chunks, key from `BACKUP_ENCRYPTION_KEY`/`APP_KEY`) with `.sha256`
  sidecars; `--no-encrypt`/`BACKUP_DB_ENCRYPT=false` opts out; temporary plaintext dumps are
  removed in `finally` and missing keys fail before any artifact/audit row. New
  `backup:decrypt FILE --output=FILE [--force]` verifies/decrypts with an overwrite guard and
  `system.backup_decrypted` audit; `backup:verify` decrypt-verifies `.sql.enc`/`.sqlite.enc`
  (SQLite header check) and the Backups screen shows database encryption state. No new
  routes, permissions, roles or tables (328 routes, 86 permissions, 17 roles, 21 migrations,
  91 tables unchanged); `DatabaseBackupTest` expanded to 8 tests / 93 assertions,
  `FilesBackupTest` 3 tests / 69 assertions; suite 198 tests / 3492 assertions across 41
  classes. Limitations recorded as K-60. Local MariaDB `mysqldump` encryption path verified
  manually (254,696-byte `.sql.enc`, verify/decrypt OK). Pushed to `astawus/astu` (`main`,
  commit `a653a02`); GitHub Actions CI run `50440431297` passed all three jobs
  (`tests` 198/3492, `lint`, `static`).
- Pass 21 replaced the unauthenticated backup cipher with `IEMSENC2` authenticated
  AES-256-GCM frames (`BackupFileService`: magic + random 12-byte base nonce, up to 1 MiB
  frames with 4-byte length + final flag + ciphertext + 16-byte tag, per-frame nonce derived
  from base nonce + frame index, AAD over magic/base nonce/index/final flag/length, streamed
  encryption/decryption, empty-file final frame). New database and files backups are always
  `IEMSENC2`; legacy `IEMSENC1` AES-256-CBC archives remain readable for verify/decrypt.
  Tampering, truncation, trailing data and wrong keys fail with no partial output. No routes,
  permissions, roles, migrations or tables changed (328 routes, 86 permissions, 17 roles, 21
  migrations, 91 tables); `DatabaseBackupTest` 9 tests / 102 assertions, `FilesBackupTest` 3
  tests / 69 assertions; suite **199 tests / 3501 assertions** across 41 classes. K-60
  narrowed to legacy read-only compatibility, key loss, manual restore and K-43 off-site
  limits. Tests updated for `IEMSENC2` header and tamper/truncation/trailing-data/wrong-key/
  empty-file/legacy-readability coverage; `config/backup.php` and `.env.example` document the
  authenticated format. Pushed to `astawus/astu` (`main`, commit `8865489`); GitHub Actions
  CI run `50441764310` passed all three jobs (`tests` 199/3501, `lint`, `static`).

- Pass 22 hardened the Content Security Policy (K-59 narrowed): all inline `style` attributes
  and `<style>` blocks in CSP-covered Blade views were moved to `public/assets/app.css`
  (`iems-*` utilities, public hero/school/label and certificate print classes; the app layout
  removed `@stack('styles')`), and `SecurityHeaders::policy()` now emits `style-src 'self'`
  without `'unsafe-inline'`. Four dynamic progress bars use quantized 5% width classes
  (`iems-w-pct-0` … `iems-w-pct-100`) with `role="progressbar"`/`aria-valuenow`. Email and
  dompdf-only templates retain inline styles because they are not CSP-governed HTML.
  `SecurityHeadersTest` expanded to 7 tests / 329 assertions (style-src without unsafe-inline,
  rendered app/public pages without inline styles, static scan of CSP-covered Blade views);
  suite **201 tests / 3743 assertions** across 41 classes; no routes, permissions, roles,
  migrations or tables changed (328 routes, 86 permissions, 17 roles, 21 migrations, 91
  tables). Pushed to `astawus/astu` (`main`, commit `5744c0e`); GitHub Actions CI run
  `50444043883` passed all three jobs (`tests` 201/3743, `lint`, `static`).
- Pass 23 hardened accessibility and keyboard navigation (F-46, K-61 recorded): added skip
  links and focusable `<main id="main-content" tabindex="-1">` to all 7 HTML layouts;
  labelled sidebar/public nav landmarks; `aria-current="page"` on 46 active sidebar links;
  descriptive account/notification/toggle labels; mobile sidebar `aria-controls`/
  `aria-expanded` state in `app.js` with Escape-close and focus return; `aria-hidden="true"`
  on decorative icons across Blade views (868 static plus dynamic); `scope="col"` on 524
  table headers; accessible name on the icon-only library copy delete control; a label for
  the public certificate verification input; `role="status"`/`role="alert"` with
  `aria-atomic="true"` for flash/validation messages; proper heading hierarchy on public and
  auth pages; skip-link, `:focus-visible` and `prefers-reduced-motion` CSS in `app.css`. New
  `AccessibilityTest` (7 tests / 359 assertions, including static scans); suite **208 tests /
  4102 assertions** across 42 classes; no routes, permissions, roles, migrations or tables
  changed (328 routes, 86 permissions, 17 roles, 21 migrations, 91 tables). Limitations
  recorded as K-61 (no full WCAG contrast/screen-reader audit, inline table controls mostly
  lack explicit labels, charts/PDFs not audited, no mobile sidebar focus trap). Pushed to
  `astawus/astu` (`main`, commit `b4a4993`); GitHub Actions CI run `50446205929` passed all
  three jobs (`tests` 208/4102, `lint`, `static`).
- Pass 24 followed up accessibility (F-46, K-61 narrowed): explicit `aria-label` names on
  all 87 controls in GET search/filter forms across 40 Blade views (all GET filter controls
  now have programmatic labels); mobile sidebar open state sets `role="dialog"` and
  `aria-modal="true"` in `app.js`, moves focus to the first focusable sidebar link, traps
  Tab/Shift+Tab inside the sidebar and removes dialog attributes on close with focus returned
  to the toggle; analytics `monthChart` and attendance `attendanceChart` canvases expose
  `role="img"`, descriptive `aria-label` and `aria-describedby` to data tables
  (`monthChartData` inside a "View chart data" `<details>`; `dailyBreakdown` with hidden
  caption); static guard requires every Blade `<canvas>` to have `role="img"` and a name.
  `AccessibilityTest` expanded to 10 tests / 503 assertions; suite **211 tests / 4246
  assertions** across 42 classes; no routes, permissions, roles, migrations or tables changed
  (328 routes, 86 permissions, 17 roles, 21 migrations, 91 tables). Narrowed K-61 limits:
  no full WCAG contrast/manual screen-reader audit, inline row edit/action controls outside
  GET forms still rely on table context, PDFs not audited. Pushed to `astawus/astu` (`main`,
  commit `18ee075`); GitHub Actions CI run `50502133691` passed all three jobs (`tests`
  211/4246, `lint`, `static`).
- Pass 25 added accessibility labels to non-GET forms (F-46, K-61 narrowed): explicit
  `aria-label` names on 439 previously unlabelled non-GET form controls across 45 Blade
  views (407 derived from nearest visible `<label>` context and 32 inline row/modal/dynamic
  controls given contextual labels), covering create/edit forms, modals, approval/feedback
  and inline table row actions. Every non-GET control now has a programmatic label via
  `aria-label`/`aria-labelledby`, an associated `<label for>` or a wrapping label (one
  pre-existing attendance status radio is labelled through `<label for>`). `AccessibilityTest`
  expanded to 12 tests / 1346 assertions with a quote/parenthesis-aware Blade tag scanner
  static scan of every non-GET form control (excluding hidden/submit/button/reset/image) and
  rendered non-GET form label checks on 11 index/create screens (settings, academic, students
  create, staff, teachers create, users, exams create, announcements, indicators, finance
  fees, LMS courses create); suite **213 tests / 5089 assertions** across 42 classes; no
  routes, permissions, roles, migrations or tables changed (328 routes, 86 permissions, 17
  roles, 21 migrations, 91 tables). Narrowed K-61 limits: no full WCAG contrast/manual
  screen-reader audit, PDFs not audited. Pushed to `astawus/astu` (`main`, commit `516507f`);
  GitHub Actions CI run `50504858075` passed all three jobs (`tests` 213/5089, `lint`,
  `static`).
- Pass 26 hardened query efficiency and streamed report exports (F-44 partial):
  `ResultService` grouped `averagesForStudents()`/`attendanceRatesForStudents()` SQL
  aggregates with academic year/term filters and tenant-scoped exam/session filters;
  analytics risk scoring and promotion review/bulk approval batch aggregates and preload
  sections, existing promotion records and grade levels; `Student::primaryGuardian()` reuses
  eager-loaded guardians; all four school CSV report exports stream in 500-row
  `lazy`/`lazyByIdDesc` chunks with eager-loaded relations. New `QueryEfficiencyTest`
  (4 tests / 25 assertions), `ExamResultsTest` expanded to 4/41 and `PromotionTest` to 4/28;
  suite **220 tests / 5139 assertions** across 43 classes; no routes, permissions, roles,
  migrations or tables changed (328 routes, 86 permissions, 17 roles, 21 migrations, 91
  tables). Pushed to `astawus/astu` (`main`, commit `eaae8c4`); GitHub Actions CI run
  `50514210327` passed all three jobs (`tests` 220/5139, `lint`, `static`).
- Pass 27 added composite query-path indexes (F-44 partial): migration
  `2026_12_19_184145_add_query_path_indexes` adds nine composite B-tree indexes for
  enrolment/exam/result, attendance, invoice, payment and audit filters (see
  `DATABASE_SCHEMA.md`). On MariaDB it drops the redundant single-column FK-leading indexes on
  `exam_marks.student_id` and `attendance_records.student_id` when composites exist, and
  `down()` recreates a supporting FK-leading index before dropping either composite; local
  MariaDB migrate, rollback and re-apply succeeded. New `QueryIndexCoverageTest` (1 test / 18
  assertions) verifies each index name and column order. Suite **221 tests / 5157 assertions**
  across 44 classes; no routes, permissions, roles, views or tables changed (328 routes: 279
  web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 22 migrations: 19 application + 3
  framework; 91 tables). Pushed to `astawus/astu` (`main`, commit `465c687`); GitHub Actions
  CI run `50525991296` passed all three jobs (`tests` 221/5157, `lint`, `static`).
- Pass 28 hardened credential and session lifecycle revocation: `CredentialRevocationService`
  transactionally deletes stored database sessions (optionally keeping the current id),
  revokes Sanctum tokens and rotates `remember_token`; admin password resets, admin 2FA
  resets, suspension toggle and update-to-suspended revoke the target's sessions/tokens and
  record counts in audits (self-suspension via update returns 422); profile password changes
  regenerate the current session and revoke other sessions/tokens; disabling own
  non-privileged 2FA revokes API tokens while keeping browser sessions; forced-password users
  can log out. New `CredentialRevocationTest` (9 tests / 67 assertions). Suite **230 tests /
  5224 assertions** across 45 classes; no routes, permissions, roles, migrations, tables or
  views changed (328 routes: 279 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 22
  migrations: 19 application + 3 framework; 91 tables). K-56 updated. Pushed to
  `astawus/astu` (`main`, commit `2e67039`); GitHub Actions CI run `50528731122` passed all
  three jobs (`tests` 230/5224, `lint`, `static`).
- Pass 29 narrowed K-56 with self-service recovery-code regeneration: `TwoFactorService::regenerateRecoveryCodes()`
  replaces 8 bcrypt-hashed codes while preserving the TOTP secret; `POST /profile/two-factor/recovery-codes`
  requires `current_password` plus a valid TOTP or remaining recovery code through
  `TwoFactorService::verify()`, throttles failed codes at 5 attempts/60 s per user+IP
  (`two-factor-regenerate:`), refuses accounts without enabled 2FA, flashes the new codes
  once and audits `auth.two_factor_recovery_codes_regenerated` /
  `auth.two_factor_recovery_codes_regenerate_failed`. `/profile/two-factor` shows the form
  for enabled accounts including privileged accounts. `TwoFactorAuthenticationTest`
  expanded from 14/261 to 19 tests / 326 assertions. Suite **235 tests / 5291 assertions**
  across 45 classes; 1 new web route (329 routes: 280 web + 47 API v1 + 2 callbacks); no
  permissions, roles, migrations, tables or dependencies changed (86 permissions; 17 roles;
  22 migrations: 19 application + 3 framework; 91 tables). K-56 narrowed to WebAuthn/push
  factors and optional 2FA for non-privileged users. Pushed to `astawus/astu` (`main`, commit
  `b17801a`); GitHub Actions CI run `50597947869` passed all three jobs (`tests`
  235/5291, `lint`, `static`).
- Pass 30 narrowed K-57 with audit CSV export row caps and cursor paging:
  `config('audit.export_max_rows')` from `AUDIT_EXPORT_MAX_ROWS` (default 10000, floor 1);
  `GET /audit/export` validates optional `limit` (`1..cap`) and `after_id` (>=0), fixes the
  snapshot upper bound before writing `audit.exported`, streams rows ordered by id up to
  `limit`, returns `X-IEMS-Export-Limit`/`X-IEMS-Export-Truncated`/`X-IEMS-Export-Next-After-Id`
  headers and records `limit`/`after_id`/`truncated`/`next_after_id` in the audit row; the
  audit screen displays the configured cap. `AuditLogExportAndRetentionTest` expanded from
  6/61 to 8 tests / 117 assertions. Suite **237 tests / 5347 assertions** across 45 classes;
  no routes, permissions, roles, migrations, tables or dependencies changed (329 routes:
  280 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 22 migrations: 19 application
  + 3 framework; 91 tables). Pushed to `astawus/astu` (`main`, commit `e6ec4bb`);
  GitHub Actions CI run `50599589835` passed all three jobs (`tests` 237/5347, `lint`,
  `static`).
- Pass 31 narrowed K-58 with ZIP/Office archive entry scanning: `UploadScanner` detects ZIP
  magic bytes (including `docx`/`pptx`/`xlsx`), opens archives fail-closed, enforces
  `uploads.limits.max_archive_entries` (default 1000) and `max_archive_uncompressed_kb`
  (default 102400) against declared and streamed sizes, rejects encrypted entries, nested
  archives, unsafe entry paths and blocked script/executable entry extensions/segments, and
  streams each decompressed entry in 64 KB chunks for EICAR/script-tag detection; blocks are
  audited `security.upload_blocked` with the specific reason. `FileUploadSafetyTest`
  expanded from 6/87 to 8 tests / 121 assertions (including deflated compressed entries).
  Suite **239 tests / 5381 assertions** across 45 classes; no routes, permissions, roles,
  migrations, tables, views or dependencies changed (329 routes: 280 web + 47 API v1 + 2
  callbacks; 86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91
  tables). Pushed to `astawus/astu` (`main`, feature commit `0692b35`, compressed-entry test
  commit `8538545`); GitHub Actions CI run `50601597981` passed all three jobs (`tests`
  239/5381, `lint`, `static`).
- Pass 32 narrowed K-59 with CSP violation report collection: `SecurityHeaders` emits
  `report-uri`/`report-to` and `Reporting-Endpoints`, and `POST /security/csp-report`
  (`security.csp-report`, outside web/API middleware, `csp-reports` limiter 60/min/IP)
  accepts legacy `application/csp-report` objects and `application/reports+json` batches,
  ignores non-CSP report types, rejects unsupported/malformed/oversized/excessive bodies,
  sanitises/control-character-strips/caps whitelisted fields and logs `csp.violation` to the
  daily `csp` channel with no database or audit writes (204). `SecurityHeadersTest` expanded
  from 7/329 to 11 tests / 396 assertions. Suite **243 tests / 5448 assertions** across 45
  classes; 1 new route (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report); no
  permissions, roles, migrations, tables, views or dependencies changed (86 permissions; 17
  roles; 22 migrations: 19 application + 3 framework; 91 tables). Pushed to `astawus/astu`
  (`main`, commit `cad488c`); GitHub Actions CI run `50603673797` passed all three jobs
  (`tests` 243/5448, `lint`, `static`).
- Pass 33 narrowed K-60 with database backup off-site copies: shared
  `BackupOffsiteUploader` streams the archive and `.sha256` sidecar to
  `BACKUP_OFFSITE_DISK`; `db:backup` uploads encrypted/plain dumps under
  `BACKUP_OFFSITE_DATABASE_PATH` (default `backups/database`; `--no-offsite` skips) after
  local creation/pruning/audit, auditing `system.backup_uploaded` on success and
  `system.backup_offsite_failed` on failure while keeping the local backup; `backup:files`
  keeps `BACKUP_OFFSITE_PATH`/`system.files_backup_uploaded`. `DatabaseBackupTest` expanded
  from 9/102 to 12 tests / 133 assertions; `FilesBackupTest` 3/69. Suite **246 tests / 5479
  assertions** across 45 classes; no routes, permissions, roles, migrations, tables, views
  or dependencies changed (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report; 86
  permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables). Pushed to
  `astawus/astu` (`main`, commit `45e8445`); GitHub Actions CI run `50648276792` passed all
  three jobs (`tests` 246/5479, `lint`, `static`).
- Pass 34 narrowed K-59 with CSP report-only rollout and trusted-proxy HTTPS detection:
  `config/security.php` adds `csp.report_only` from `CSP_REPORT_ONLY` (default false) and
  `SecurityHeaders` emits `Content-Security-Policy-Report-Only` with the same policy when
  enabled (otherwise `Content-Security-Policy`), including exception responses, while
  keeping `Reporting-Endpoints`; `config/trustedproxy.php` reads `TRUSTED_PROXIES` for
  Laravel's global `TrustProxies` middleware so configured proxies forwarding
  `X-Forwarded-Proto: https` enable HSTS and untrusted spoofed headers are ignored.
  `SecurityHeadersTest` expanded from 11/396 to 13 tests / 427 assertions. Suite **248
  tests / 5510 assertions** across 45 classes; no routes, permissions, roles, migrations,
  tables, views or dependencies changed (330 routes: 280 web + 47 API v1 + 2 callbacks + 1
  CSP report; 86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91
  tables). Pushed to `astawus/astu` (`main`, commit `f881fd9`); GitHub Actions CI run
  `50650219102` passed all three jobs (`tests` 248/5510, `lint`, `static`).
- Pass 35 hardened API token lifecycle: `config/sanctum.php` reads
  `SANCTUM_TOKEN_EXPIRATION` (minutes, default 43200 = 30 days; 0 disables) into
  `sanctum.expiration`; `Api\AuthController::login` issues tokens with the `api` ability
  and explicit `expires_at` (returned in login JSON); Sanctum `CheckAbilities` is aliased
  as `abilities` in `bootstrap/app.php` and applied as `abilities:api` on the authenticated
  `/api/v1` group so tokens missing `api` receive 403 while expired/revoked tokens receive
  401; role permissions and tenant isolation are unchanged. `sanctum:prune-expired
  --hours=24` is scheduled daily at 02:30 in `routes/console.php`. `ApiV1Test` expanded
  from 13/150 to 16 tests / 161 assertions. Suite **251 tests / 5521 assertions** across 45
  classes; no routes, permissions, roles, migrations, tables, views or dependencies changed
  (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report; 86 permissions; 17 roles;
  22 migrations: 19 application + 3 framework; 91 tables). Pushed to `astawus/astu`
  (`main`, commit `3f2fbd6`); GitHub Actions CI run `50658525786` passed all three jobs
  (`tests` 251/5521, `lint`, `static`).
- Pass 36 narrowed K-55 with physical-library renewals, copy status lifecycle and PDF label
  sheets: migration `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables.php`
  adds `library_titles.max_renews` (default 2) and `library_loans.renewal_count`,
  `last_renewed_at`, `lost_at` and `lost_by`; `LibraryService::renewLoan()` renews active
  non-overdue loans within the title limit and extends the due date by `loan_days`;
  `LibraryService::updateCopyStatus()` handles `available|lost|damaged|withdrawn`
  transitions and marking an on-loan copy lost (closing the loan as `lost` and invoicing
  only overdue days as an unpaid `library_fine`); new web routes
  `POST /library/loans/{loan}/renew`, `POST /library/copies/{copy}/status` and
  `GET /library/labels` (DomPDF A4 Code 128B + QR label sheets for all copies or one
  title). `LibraryCatalogueAndLendingTest` expanded from 3/169 to 6 tests / 262 assertions;
  `AccessibilityTest` is 12/1352; `SecurityHeadersTest` stays 13/427. Suite **254 tests /
  5618 assertions** across 45 classes; 3 new web routes (333 routes: 283 web + 47 API v1 +
  2 callbacks + 1 CSP report); 1 new application migration (23 migrations: 20 application +
  3 framework; 91 tables); 86 permissions; 17 roles; no dependency changes. Pushed to
  `astawus/astu` (`main`, commit `f059ec4`); GitHub Actions CI run `50712169627` passed all
  three jobs (`tests` 254/5618, `lint`, `static`).
- Pass 37 narrowed K-55 with read-only library API and portal loan listings:
  `GET /api/v1/library/titles` and `/titles/{title}` (`lms.view`; `q`, `category`,
  `available_only`, pagination, copy counts), `GET /api/v1/library/loans` and
  `/loans/{loan}` (`library.loans.manage`; `status`, `student_id`, `overdue`, `q`,
  computed overdue/estimated-fine/renew fields, read-only linked fine invoice) and portal
  endpoints `GET /api/v1/portal/student/library-loans` and
  `GET /api/v1/portal/parent/children/{student}/library-loans` (ownership/linked-child
  enforcement, `status` filter, active/overdue/fine summary). New `LibraryTitleResource`,
  `LibraryCopyResource` and `LibraryLoanResource`; `LibraryCatalogueAndLendingTest`
  expanded from 6/262 to 8 tests / 438 assertions; `AccessibilityTest` 12/1352;
  `SecurityHeadersTest` 13/427; `ApiV1Test` 16/161. Suite **256 tests / 5794 assertions**
  across 45 classes; 6 new API v1 routes (339 routes: 283 web + 53 API v1 + 2 callbacks + 1
  CSP report); no migration, table, permission, role, view or dependency changes (23
  migrations: 20 application + 3 framework; 91 tables; 86 permissions; 17 roles). Pushed to
  `astawus/astu` (`main`, commit `46cdf46`); GitHub Actions CI run `50715632889` passed all
  three jobs (`tests` 256/5794, `lint`, `static`).
- Pass 38 narrowed K-55 with library replacement fees and daily overdue accrual:
  migration `2026_12_21_180700_add_replacement_fee_and_daily_accrual_to_library_tables.php`
  adds `library_titles.replacement_fee` (default 0), `library_titles.accrue_fines_daily`
  (default false) and `library_loans.accrued_fine_days` (default 0);
  `LibraryService::syncFineInvoice()` reuses one unpaid/partial `library_fine` invoice per
  loan (recalculated from verified payments only) and adds `replacement_fee` when an on-loan
  copy is marked lost; `AccrueLibraryFinesCommand` (`library:accrue-fines [--school=]
  [--dry-run]`, scheduled daily 02:00) accrues overdue daily fines for `accrue_fines_daily`
  titles into the same invoice and audits `library.fine_accrued`; resources expose
  `replacement_fee`/`accrue_fines_daily`/`accrued_fine_days`. `LibraryCatalogueAndLendingTest`
  expanded from 8/438 to 10 tests / 525 assertions; suite **258 tests / 5883 assertions**
  across 45 classes; 1 new application migration (24 migrations: 21 application + 3
  framework; 91 tables); 339 routes, 86 permissions, 17 roles unchanged; no dependency
  changes. Pushed to `astawus/astu` (`main`, commit `3970c8d`); GitHub Actions CI run
  `50868129766` passed all three jobs (`tests` 258/5883, `lint`, `static`). Remaining K-55
  limits: mutable one-invoice-per-loan model, scheduler-dependent accrual, lowering
  `fine_per_day` can lower an unpaid/partial balance, and manual-only payment verification.
- Pass 39 narrowed F-41/F-44/F-45 with platform queue health monitoring and failed-job
  controls (K-62): new `QueueHealthService` + `Platform\QueueController` + Platform > Queue
  health view (`platform.queue.manage`, `super_admin`/`multi_school_admin` only, sidebar
  link) reports database `jobs` pending/reserved/delayed counts and oldest waiting time,
  and (for `database-uuids`) failed count, latest failure and 50 recent failed jobs from
  `failed_jobs` with only sanitised/truncated first exception lines (no payloads/traces);
  honest warnings/`n/a` for other queue/failed drivers. New web routes `GET /platform/queue`,
  `POST /platform/queue/{uuid}/retry` (requeue stored payload on its configured
  connection/queue with attempts reset to 0 and stale expired `retryUntil` cleared; invalid
  JSON, unknown/`sync` connections and push failures leave the row untouched; a worker is
  still required) and `POST /platform/queue/{uuid}/forget` (delete failed record only);
  unknown UUID 404; audits `system.queue_job_retried`/`system.queue_job_forgotten`. New
  `QueueMonitoringTest` 5/97; suite **263 tests / 5985 assertions** across 46 classes; 3 new
  web routes (342 routes: 286 web + 53 API v1 + 2 callbacks + 1 CSP report); 87 permissions,
  17 roles; no migration/table/dependency changes (24 migrations: 21 application + 3
  framework; 91 tables). Pushed to `astawus/astu` (`main`, commit `419b686`); GitHub Actions
  CI run `50873345536` passed all three jobs (`tests` 263/5985, `lint`, `static`). Remaining
  K-62/F-41/F-44/F-45 limits: worker supervision/alerting, non-database queue dashboards,
  real-volume tuning/scaling, payload/trace visibility intentionally hidden.
- Pass 40 narrowed F-41 with analytics dashboard aggregate caching (K-63): new
  `AnalyticsSummaryService` caches M&E dashboard aggregates per school and academic year
  (versioned key `analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at
  timestamp|0}`, or `.year.none`) with `computed_at` freshness metadata; new
  `config/analytics.php` reads `ANALYTICS_CACHE_TTL` (default 300 s; `0` disables caching),
  and `.env.example` adds a commented optional entry. `AnalyticsController@index` consumes
  the service; the web-only `/analytics` dashboard shows computed time, cached/live state,
  a lag warning and a **Refresh now** link (`?refresh=1`, preserving `academic_year_id`), and
  falls back to live computation with a visible notice if cache `get`/`put`/`forget` throws.
  New `AnalyticsCachingTest` 4/37; `QueryEfficiencyTest` now uses `refresh=1` for steady-state
  query counts. `AccessibilityTest` 12/1357; `SecurityHeadersTest` 13/429; `ApiV1Test`
  16/161. Suite **267 tests / 6022 assertions** across 47 classes; no route, permission,
  role, migration, table, config-key (beyond `ANALYTICS_CACHE_TTL`) or dependency changes
  (342 routes: 286 web + 53 API v1 + 2 callbacks + 1 CSP report; 24 migrations: 21
  application + 3 framework; 91 tables; 87 permissions; 17 roles). Pushed to `astawus/astu`
  (`main`, commit `2fb729f`); GitHub Actions CI run `50970079785` passed all three jobs
  (`tests` 267/6022, `lint`, `static`). At pass 40, remaining F-41/F-44 limits were no
  event invalidation (TTL lag recorded as K-63; addressed by pass 41), uncached
  `/api/v1/analytics/overview` and reports, missing cache-store failure test, and
  real-volume tuning/queue supervision.
- Pass 41 narrowed K-63 with event-driven analytics cache invalidation: new
  `AnalyticsCacheInvalidator` registers `saved`/`deleted` listeners on the 17 models whose
  writes affect dashboard aggregates and bumps a per-school generation key
  (`analytics.summary.version.school.{schoolId}`) via
  `AnalyticsSummaryService::invalidateSchool()`/`version()`. The cached key now includes
  that generation (`analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at
  timestamp|0}.version.{generation}` or `.year.none.version.{generation}`), so normal
  Eloquent writes make the next request recompute live immediately instead of waiting for
  the TTL; invalidation is school-scoped and skipped when `ANALYTICS_CACHE_TTL=0`.
  Old-generation entries become unreachable and expire by TTL, and cache/invalidation
  exceptions still fall back to live computation or TTL expiry. `AnalyticsCachingTest`
  now 5/54 (adds write-triggered recomputation and cross-school isolation assertions);
  suite **268 tests / 6039 assertions** across 48 classes; no routes (342), permissions
  (87), roles (17), migrations (24), tables (91), dependencies or new config/env keys
  (only existing `ANALYTICS_CACHE_TTL`) changed. Pushed to `astawus/astu` (`main`, commit
  `6c08d9e`); GitHub Actions CI run `51000417134` passed all three jobs (`tests`
  268/6039, `lint`, `static`). Remaining K-63/F-41 limits: raw SQL/query-builder bulk
  writes bypass model events and can lag until TTL/Refresh, `/api/v1/analytics/overview`
  and reports stay uncached, failure-path tests are still absent, and real-volume tuning
  remains open.
- Pass 42 narrowed K-63 by caching `GET /api/v1/analytics/overview` and testing analytics
  cache-store/invalidation failure paths: `AnalyticsSummaryService::overview()` uses the
  same `ANALYTICS_CACHE_TTL` and per-school generation with key
  `analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
  (or `.year.none.version.{generation}`); `Api\AnalyticsController@overview` accepts
  optional `?refresh=1`, keeps existing payload keys and adds `data.cached` (`generated_at`
  is the payload `computed_at`); `AnalyticsCacheInvalidator` adds `Course` (18 models).
  `AnalyticsCachingTest` now 8/106 with a shared failing-cache helper forcing cache-store
  `get`/`put`/`forget`/`forever` exceptions (web live fallback with notice, ignored
  invalidation write failure, API overview live fallback); suite **271 tests / 6091
  assertions** across 48 classes; no routes (342), permissions (87), roles (17),
  migrations (24), tables (91), dependencies or config/env key changes. Pushed to
  `astawus/astu` (`main`, commit `88ea23a`); GitHub Actions CI run `51006331792` passed
  all three jobs (`tests` 271/6091, `lint`, `static`). Remaining K-63/F-41 limits: raw
  SQL/query-builder bulk writes bypass Eloquent events and can lag until TTL/Refresh,
  report surfaces remain live/uncached, and real-volume tuning remains open.
- Pass 43 narrowed K-62 by adding the scheduled read-only `queue:health` command and
  `oldest_reserved_at` reporting: `queue:health` (`--json`, `--pending-minutes=15`,
  `--failed-threshold=1`, `--fail-on-warning`) runs every 15 minutes (`withoutOverlapping()`)
  and warns/logs (codes only, no payloads) for stale ready pending jobs, reserved jobs older
  than connection `retry_after`, failed jobs at/above threshold and unmonitorable drivers
  without changing queue state; it exits failure only when `--fail-on-warning` is passed
  with warnings. Platform > Queue health shows the oldest reservation. `QueueMonitoringTest`
  now 9/138; suite **275 tests / 6132 assertions** across 48 classes; no routes (342),
  permissions (87), roles (17), migrations (24), tables (91), dependencies or config/env
  key changes. Pushed to `astawus/astu` (`main`, commit `f31c325`); GitHub Actions CI run
  `51047911646` passed all three jobs (`tests` 275/6132, `lint`, `static`). Remaining
  K-62 limits: scheduler-dependent logging only (no external paging/alerting, worker
  heartbeat/supervision or restart), database queue only (no Horizon/Redis/SQS dashboard),
  and real-volume tuning/scaling remain F-41/F-44/F-45.
- Pass 44 narrowed K-63 by caching the reports index summary with freshness and refresh
  controls (F-41 partial): `AnalyticsSummaryService::reportSummary()`/`reportCacheKey()`
  use `REPORT_CACHE_VERSION = 'v1'` and key
  `reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
  (or `.year.none.version.{generation}`), sharing `ANALYTICS_CACHE_TTL` and the per-school
  generation (18 models via `AnalyticsCacheInvalidator`). `ReportController@index` consumes
  the summary and `reports/index` shows computed time, freshness notices, TTL lag warning
  and **Refresh now** (`?refresh=1`, preserving `academic_year_id`) only when caching is
  enabled and healthy, with live fallback and "Reports cache unavailable" on cache-store
  failure; CSV exports remain streaming live/uncached. `AnalyticsCachingTest` now 11/153
  (adds report cache hit/invalidation and finance-write refresh, failure fallback without
  Refresh link, permission denial not populating cache, TTL `0` report assertions); suite
  **278 tests / 6179 assertions** across 48 classes; no routes (342), permissions (87),
  roles (17), migrations (24), tables (91), dependencies or config/env key changes. Pushed
  to `astawus/astu` (`main`, commit `62d32b9`); GitHub Actions CI run `51099384695` passed
  all three jobs (`tests` 278/6179, `lint`, `static`). Remaining K-63 limits: raw
  SQL/query-builder bulk writes bypass Eloquent events and can lag until TTL/Refresh; CSV
  exports remain live/uncached by design; real-volume tuning remains F-41/F-44.
- Pass 45 narrowed K-61 by darkening low-contrast custom CSS colors and adding WCAG AA
  contrast regression tests: `public/assets/app.css` changes `--iems-accent` `#2f6fed` →
  `#2563d9` with matching `--iems-accent-soft` rgba, `--iems-muted` `#64748b` → `#566375`,
  `.nav-section` `#7f95ab` → `#8fa5ba`, `.stat-icon.green` `#178a52` → `#117a46`,
  `.stat-icon.amber` `#b57312` → `#8a5708`, `.badge-soft.amber` `#a86a0c` → `#8a5708`, and
  `.form-control`/`.form-select` border `#d8e0ea` → `#7f8da0`. `AccessibilityTest` now
  14/1500 (two new contrast tests parsing `app.css` variables/rules, computing WCAG
  relative-luminance ratios for text/body/muted/accent/button hover/navy/form label/avatar/
  login brand/sidebar text on both gradient ends/six badges/five stat icons ≥4.5:1 and
  form-control borders ≥3:1 on white/page background); suite **280 tests / 6322 assertions**
  across 48 classes; no routes (342), permissions (87), roles (17), migrations (24), tables
  (91), dependencies, config/env keys or Blade views changed. Pushed to `astawus/astu`
  (`main`, commit `11f369d`); GitHub Actions CI run `51105047369` passed all three jobs
  (`tests` 280/6322, `lint`, `static`). Remaining K-61 limits: automated contrast checks
  cover the custom `app.css` palette hooks only; full manual WCAG 2.1 AA contrast/
  colour-blind/screen-reader audit, Bootstrap component states outside `app.css` and PDF
  accessibility remain.
- Pass 46 added a MariaDB 10.11 service `database` job to `.github/workflows/ci.yml` that
  runs `migrate:fresh --seed --force`, `migrate:status` and the full `php artisan test
  --compact` suite against MariaDB, and made
  `DatabaseBackupTest::test_in_memory_sqlite_database_cannot_be_backed_up()` temporarily
  select `sqlite` `:memory:` so that class remains portable (12/133). Local MariaDB
  migrations were completed and seeded in pass 46 (all 24 migrations, 91 tables, 87
  permissions, 17 roles after resuming a timed-out `migrate:fresh`). Suite **280 tests /
  6322 assertions** across 48 classes; no routes (342), permissions (87), roles (17),
  migrations (24), tables (91), dependencies, config/env keys or Blade views changed. Pushed
  to `astawus/astu` (`main`, commit `050d9db`); GitHub Actions CI run `51110008801` passed
  all four jobs (`tests` 280/6322 on SQLite, `database` MariaDB 10.11 migrations/seeders +
  280/6322, `lint`, `static`). Real-volume MariaDB workload tuning, worker supervision and
  horizontal queue scaling remain F-41/F-44/F-45.
- Pass 47 added the exam marks CSV import wizard: 6 web routes under the existing
  `exams.marks` permission (wizard form, template, analyze via the `student_csv` upload
  profile, dry-run preview, confirm and CSV error report), new
  `ExamMarkImportService`/`ExamMarkImportController`/`exams/marks-import.blade.php` view and a
  `resources/views/exams/show.blade.php` **Import CSV** link. Rows resolve only active
  students actively enrolled in that exam's section/school by `student_number` or
  `roll_number`; duplicate students, ambiguous/mismatched roll numbers, invalid absence flags,
  absent-with-marks, non-numeric/out-of-range marks (`0..max_marks`) and remarks over 255
  characters fail validation. Preview never writes; confirm imports only valid rows, upserts
  `exam_marks` on `exam_id` + `student_id`, preserves `entered_by`, sets `updated_by`, audits
  `exam.marks_imported` and deletes temporary local-disk state (`imports/{schoolId}/exam-marks/`,
  pruned after one day); locked/published exams block changes. Limits: CSV only (no
  XLSX/ODS), same-section active roster only, no SMS/notification dispatch on import, no
  cross-term/section bulk transfer and no undo beyond re-import/editing marks. New
  `ExamMarkImportTest` 4 tests / 109 assertions; suite **284 tests / 6437 assertions** across
  49 classes; 348 routes (292 web + 53 API v1 + 2 callbacks + 1 CSP report); no migrations
  (24), tables (91), permissions (87), roles (17), schedules, dependencies or config/env
  changes. Pushed to `astawus/astu` (`main`, commit `167d3a3`); GitHub Actions CI run
  `51117215885` passed all four jobs (`tests` 284/6437 on SQLite, `database` MariaDB
  migrations/seeders + 284/6437, `lint`, `static`). Remaining product expansion at pass 47:
  guardian CSV wizard (delivered in pass 48); scale items stay F-41/F-44/F-45.
- Pass 48 added the guardians CSV import wizard: 6 web routes under the existing
  `guardians.manage` permission (wizard form, template, analyze via the `student_csv` upload
  profile, dry-run preview, confirm and CSV error report), new
  `GuardianImportService`/`GuardianImportController`/`students/guardians-import.blade.php`
  view and an **Import guardians** button on `students/index.blade.php`. Rows map
  `student_number`, `full_name` and `phone` plus optional relationship/alt phone/email/address/
  language/preferred channel/primary/emergency flags; only active same-school students resolve,
  duplicate student+phone rows fail, preview never writes and confirm links guardians via
  `StudentAdmissionService::linkGuardian()` in per-row transactions (reusing existing
  guardians by phone, keeping the first guardian primary, leaving `phone_verified_at` null),
  audits `guardian.imported` with `school_id` and deletes temporary local-disk state
  (`imports/{schoolId}/guardians/`, pruned after one day). Limits: CSV only (no XLSX/ODS),
  active students only, no guardian portal-account creation, no SMS/notification dispatch on
  import and no undo beyond re-import/editing links. New `GuardianImportWizardTest` 4 tests /
  123 assertions; suite **288 tests / 6566 assertions** across 50 classes; 354 routes (298 web
  + 53 API v1 + 2 callbacks + 1 CSP report); no migrations (24), tables (91), permissions
  (87), roles (17), schedules, dependencies or config/env changes. Pushed to `astawus/astu`
  (`main`, commit `d5190b8`); GitHub Actions CI run `51122509553` passed all four jobs
  (`tests` 288/6566 on SQLite, `database` MariaDB migrations/seeders + 288/6566, `lint`,
  `static`). Remaining scale items stay F-41/F-44/F-45 and other Phase 7 items
  (native client/OpenAPI, general-ledger adjustments, multi-language UI, report builder).
- Pass 49 added the custom report builder: new `report_definitions` table/model/factory
  (`2026_12_23_020656`, school-scoped unique names, `students|attendance|finance|results`
  types, JSON filters, `none|daily|weekly|monthly` schedules, snapshot state and
  1/7/30-day due checks), `ReportBuilderService` (school-scoped type-specific filter
  validation, allowed-key normalization, dry-run previews of the first 25 rows plus total
  with no writes, filtered streaming CSV exports in 500-row chunks, local-only CSV snapshots
  under `reports/{schoolId}/definition-{id}.csv` with honest failure state and
  `report.snapshot_failed` audit, never emailed/uploaded), `ReportDefinitionController` with
  8 web routes under `reports.view`/`reports.export`/the new `reports.custom` permission
  (cross-school 404s, unique-per-school names, snapshot clearing on type/filter change,
  deletion cleanup and `report.definition_created`/`updated`/`deleted` audits),
  `reports:run-scheduled {--school=} {--dry-run}` (daily 02:45, due snapshot runs with
  failure exit code), new `reports/custom/{index,preview}.blade.php` views plus a **Custom
  reports** link on the reports index, and `reports.custom` in `AccessControlSeeder` granted
  to `multi_school_admin`, `principal`, `academic_director`, `registrar`, `exam_officer` and
  `finance_officer` (plus `super_admin`/`school_admin` wildcards). Limits: four fixed report
  types with a fixed column set and no user-defined joins/groupings, preview capped at 25
  rows (export streams full filtered results), CSV only (no XLSX/PDF/HTML report output and
  no API v1 or webhook endpoint), snapshots are local-only and never delivered by email or
  off-site upload, schedule runs depend on the Laravel scheduler, and filters validate only
  school-scoped existing reference IDs (no arbitrary expressions). New
  `CustomReportBuilderTest` 4 tests / 228 assertions; suite **292 tests / 6818 assertions**
  across 51 classes; 362 routes (306 web + 53 API v1 + 2 callbacks + 1 CSP report); 25
  migrations (22 application + 3 framework), 92 tables, 88 permissions, 17 roles and 9
  schedules; local MariaDB migration/rollback/re-apply and seeder verified; no dependency or
  config/env changes. Pushed to `astawus/astu` (`main`, commit `c33c0c1`); GitHub Actions CI
  run `51227228758` passed all four jobs (`tests` 292/6818 on SQLite, `database` MariaDB
  migrations/seeders + 292/6818, `lint`, `static`). Remaining scale items stay
  F-41/F-44/F-45 and Phase 7 items include scheduled report delivery by email/off-site
  upload, native client/OpenAPI, general-ledger adjustments and multi-language UI.
- Pass 50 added opt-in scheduled custom report snapshot delivery by email CSV attachment
  and/or off-site disk upload: new migration `2026_12_23_025535` adding `delivery_email`,
  `delivery_offsite`, `last_delivery_at`, `last_delivery_status` and `last_delivery_error`
  to `report_definitions`, new `ReportDeliveryService` using the existing
  `EmailNotifier::queueWithAttachment()`/`SendEmailJob`/`EmailManager`/`SchoolNotificationMail`
  attachment pipeline and a `REPORT_OFFSITE_DISK` upload with `.sha256` sidecar and failure
  cleanup, honest `sent|queued|uploaded|accepted|partial|failed` statuses/audits, per
  definition delivery configuration requiring route access plus `reports.export`
  (`reports.custom`-only updates preserve existing settings), and `reports:run-scheduled`
  delivery reporting/failure exit while manual snapshots remain local only. Limits: live
  SMTP/remote storage verification still waits on K-43 credentials; delivery remains opt-in
  per definition with email/off-site channels only, schedule runs depend on the Laravel
  scheduler, and the pass 49 report limits (four fixed report types/columns, CSV only, first
  25 preview rows, no API v1 representation) remain. New `ReportDeliveryTest` 3 tests / 133
  assertions; suite **295 tests / 6953 assertions** across 51 classes; 362 routes (306 web +
  53 API v1 + 2 callbacks + 1 CSP report); 26 migrations (23 application + 3 framework), 92
  tables, 88 permissions, 17 roles and 9 schedules; local MariaDB migration/rollback/re-apply
  and seeder verified; dependencies unchanged; new config/env keys `REPORT_OFFSITE_DISK`/
  `REPORT_OFFSITE_PATH` in `config/reports.php`. Pushed to `astawus/astu` (`main`, commit
  `87d17e4`); GitHub Actions CI run `51234301313` passed all four jobs (`tests` 295/6953 on
  SQLite, `database` MariaDB migrations/seeders + 295/6953, `lint`, `static`). Remaining
  scale items stay F-41/F-44/F-45; Phase 7 items left include native client/OpenAPI,
  general-ledger adjustments and multi-language UI.
- Pass 51 added explicit finance adjustment ledger records: new `finance_adjustments`
  table/migration `2026_12_23_123141` (`source` manual/refund/scholarship, `direction`
  credit/debit, decimal amount, unique `ADJ-` reference, nullable year/fee-type/invoice/
  refund/scholarship FKs with unique refund/scholarship sources, `recorded_by`/`recorded_at`,
  school+student and school+source indexes), `FinanceAdjustmentService` with approved-refund
  credit-only entries (one per refund, refund cap) and active-scholarship credit-only entries
  (fixed-discount cap, optional same-student invoice, one per scholarship) plus manual
  entries requiring a same-school student/direction/reason/amount, and
  `Finance\AdjustmentController` adding 2 web routes under `/finance/adjustments`
  (`finance.view` read, new `finance.adjust` record permission granted to `finance_officer`
  plus wildcard admins). Entries are explicit ledger records only and never mutate payments,
  receipts, refunds, scholarships or invoice balances/status; recording audits
  `finance.adjustment_recorded`. New `FinanceAdjustmentTest` 4 tests / 157 assertions; suite
  **299 tests / 7128 assertions** across 52 classes; 364 routes (308 web + 53 API v1 + 2
  callbacks + 1 CSP report); 27 migrations (24 application + 3 framework), 93 tables, 89
  permissions, 17 roles and 9 schedules; local MariaDB migration/rollback/re-apply and
  seeder verified; dependencies and config/env keys unchanged. Limit: no automatic
  payment/invoice mutation and no full double-entry general-ledger module (K-42). Pushed to
  `astawus/astu` (`main`, commit `b97744a`); GitHub Actions CI run `51335504811` passed all
  four jobs (`tests` 299/7128 on SQLite, `database` MariaDB migrations/seeders + 299/7128,
  `lint`, `static`). Remaining Phase 7 items include native client/OpenAPI, full
  general-ledger accounting and multi-language UI.
- Maintenance pass 52 added a local-only, idempotent `AbadirSecondarySchoolSeeder` (production
  guard, not in `DatabaseSeeder`; manual `db:seed --class=AbadirSecondarySchoolSeeder`) for
  local UI/module checks: school `Abadir Secondary School` (`ABADIR`) with 16 users (incl.
  demo teacher/student/parent/librarian/finance/registrar/admin accounts at
  `@abadir.school.test`, local password `Abadir@Demo2026`; privileged accounts still require
  TOTP 2FA), 30 students, 8 teachers, 30 guardians, 8 subjects, 6 sections, 3 courses, 2 exams,
  finance invoices, attendance, timetable, library and announcements. Fixed the missing
  `ResultApproval::user()` relation that caused exam detail 500 with approval rows
  (`ExamResultsTest` 4/44) and made analytics/reports database-cache payloads array/scalar-only
  with collection rehydration so Laravel 13 `cache.serializable_classes=false` works
  (`AnalyticsCachingTest` 11/167). Seeded MariaDB GET smoke checks confirmed student/parent/
  teacher/librarian pages (200), privileged 2FA redirects and cross-role 403 denials. Suite
  **299 tests / 7145 assertions** across 52 classes; routes/migrations/permissions/dependencies
  unchanged. Code commit `cba2ed3` pushed to `astawus/astu` (`main`); GitHub Actions CI run
  `51397849239` passed all four jobs (`tests` 299/7145 on SQLite, `database` MariaDB
  migrations/seeders + 299/7145, `lint`, `static`).

- Feature pass 53 (2026-12-24) delivered exam-paper uploads, Aiken multiple-choice question
  import and SCORM 1.2/H5P lesson packages: new migration
  `2026_12_24_040600_add_exam_paper_and_lms_packages_tables.php` adds nullable paper metadata
  on `exams` and creates `lms_packages`/`lms_package_attempts` with `LmsPackage`/
  `LmsPackageAttempt` models/factories and `Lesson::package()`; private PDF/DOC/DOCX exam-paper
  upload/download/delete (`exam_paper` profile, `exams/papers`, max 20 MB) with section/tenant
  authorisation, old-file cleanup, `nosniff` streaming and audits; `AikenExamImporter` +
  `POST /exams/{exam}/questions/import` (`question_bank.manage`, `exam_aiken` profile max 1 MB)
  requires two or more options and one `ANSWER: X` per block, continues numbering, caps at 500
  questions, returns structured per-question/line errors and writes transactionally only when
  error-free (audit `exam.questions_imported`); `LmsPackageService`/`Lms\PackageController`
  add SCORM 1.2 `.zip` and H5P `.h5p` package install/delete/launch/progress plus public
  tokenised runtime asset route with `scorm_package`/`h5p_package` active-content profiles;
  SCORM requires valid root `imsmanifest.xml` (no DOCTYPE/ENTITY, no SCORM 2004) and existing
  entry point, H5P requires root `h5p.json` + `content/content.json` with transitive
  libraries/assets/cycle validation; playback is a sandboxed iframe (`sandbox="allow-scripts"`,
  no same-origin) with `postMessage`, server-built `H5PIntegration` using locally vendored MIT
  `h5p-standalone` 3.8.2 (self-hosted, no CDN/npm/Vite change) and a SCORM `window.API` shim;
  runtime assets require short-lived HMAC tokens bound to package/school/user and revalidate
  access, only successful runtime responses use the `package_runtime` CSP/frame profile, and
  progress is recorded only from actual runtime payloads (never fake completion) with
  `LessonProgress` marked complete only on real completion and install/delete/launch/progress
  audits. New `ExamPaperAndAikenImportTest` 7 tests / 166 assertions and `LmsPackagesTest` 9
  tests / 572 assertions; `SecurityHeadersTest` 13/445 and `AccessibilityTest` 14/1558; suite
  **315 tests / 7901 assertions** across 54 classes; 373 routes (317 web + 53 API v1 + 2
  callbacks + 1 CSP report); 28 migrations (25 application + 3 framework), 95 tables, 80
  models, 35 factories, 89 permissions, 17 roles and 9 schedules; local MariaDB
  migration/rollback/re-apply verified; no permission/role/schedule/config/env changes. Code
  commit `42e43ee` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51539318724`
  passed all four jobs (`tests` 315/7901 on SQLite, `database` MariaDB 10.11
  migrations/seeders + 315/7901, `lint`, `static`). Limits: SCORM 2004, external LRS/xAPI
  reporting and package authoring remain unsupported; H5P content is served only from local
  packages/vendored runtime, not H5P Hub/CDN; manual WCAG/PDF audits (K-61/K-40), live
  SMS/payment/SMTP/off-site credentials (K-01/K-03/K-43/K-52) and optional ClamAV/CSP
  hardening (K-58/K-59) remain outstanding.

- Feature pass 54 (2026-12-24) delivered the public OpenAPI 3.1.0 contract for API v1:
  `App\Services\OpenApiSpecification` builds `GET /api/v1/openapi.json` (`api.v1.openapi`,
  `throttle:api`, no auth/tenant) from registered `api.v1.*` routes and declared operation
  metadata with sorted paths/operations, unique `operationId`s, path/query parameters, request
  bodies, `$ref` component schemas/responses, `bearerAuth` security (empty `security` for
  public `openapi.json`/`health`/`auth/login`), `x-route-name`/`x-permission`/`x-tenant-scoped`
  metadata, `429` on every operation, `401`/`403` on secured routes, `404` on path-parameter
  routes and a `LogicException` for unannotated `api.v1.*` routes; `OpenApiController@show`
  serves it with normal API security headers/CSP. New `OpenApiSpecificationTest` 5 tests /
  1790 assertions; suite **320 tests / 9691 assertions** across 55 classes; 374 routes (317 web
  + 54 API v1 + 2 callbacks + 1 CSP report); 28 migrations (25 application + 3 framework), 95
  tables, 80 models, 35 factories, 89 permissions, 17 roles and 9 schedules unchanged; no new
  dependencies/config/env keys/views/UI or payload changes. Code commit `dc6f0ca` pushed to
  `astawus/astu` (`main`); GitHub Actions CI run `51546954713` passed all four jobs (`tests`
  320/9691 on SQLite, `database` MariaDB 10.11 migrations/seeders + 320/9691, `lint`, `static`).
  Limits: client SDKs/mobile/PWA (F-23/F-24 remaining), manual WCAG/PDF audits (K-61/K-40),
  live SMS/payment/SMTP/off-site credentials (K-01/K-03/K-43/K-52) and optional ClamAV/CSP
  hardening (K-58/K-59) remain outstanding.

- Feature pass 55 (2026-12-24) delivered the browser API client SDK, PWA static-shell baseline
  and accessibility/PDF audit fixes: `public/assets/iems-api-client.js` (zero-dependency
  UMD/global `IemsApi` 1.0.0) exposes all 54 OpenAPI operationIds as methods and through
  `operation()`, with `params`/sorted `query`/JSON `body`, case-insensitive default headers
  (`Accept`, `Authorization: Bearer`, `X-School-Id`), JSON/text parsing, `AbortController`
  timeouts, `IemsApiError` (`status`/`body`/`response`) and `authLogin`/logout token handling;
  `public/manifest.webmanifest`, generated PNG icons, accessible script-free
  `public/offline.html`, `public/sw.js` (static assets/vendor only; navigations network-first
  with offline fallback; API responses and authenticated HTML are never cached),
  `resources/views/partials/pwa.blade.php` in all 7 HTML layouts and manifest-relative
  service-worker registration in `public/assets/app.js`; `aria-label="Close"` on all 21 modal
  `.btn-close` controls; PDF templates updated for WCAG AA contrast, `@page` margins,
  page-break protection, repeating headers and scoped table headers. New `ClientSdkTest` 3/65
  and `PwaBaselineTest` 5/93; `AccessibilityTest` 17/1701; suite **331 tests / 9994
  assertions** across 57 classes; 374 routes, 28 migrations, 95 tables, 80 models, 35
  factories, 89 permissions, 17 roles and 9 schedules unchanged; no new dependencies, config
  or env keys. Code commit `df8ffa4` pushed to `astawus/astu` (`main`); GitHub Actions CI run
  `51639304688` passed all four jobs (`tests` 331/9994 on SQLite, `database` MariaDB 10.11
  migrations/seeders + 331/9994, `lint`, `static`). Limits: the PWA is an installable static
  shell with an offline fallback only — no offline authenticated data, offline attendance
  capture/conflict sync, push notifications or native wrapper; service workers require
  HTTPS/localhost; manual WCAG 2.1 AA/PDF visual+accessibility audits (K-61/K-40), live
  SMS/payment/SMTP/off-site credentials (K-01/K-03/K-43/K-52), real-volume tuning and restore
  drills remain outstanding.

- Feature pass 62 (2026-12-26) implemented module 47: educational M&E dashboard and
  configurable indicator definitions. `IndicatorDefinition` holds the built-in 18-metric
  catalogue (student enrolment, registration trends, student attendance, absenteeism,
  academic achievement, examination results, pass rates, failure rates, student retention,
  promotion, graduation, dropout, LMS enrolment, LMS usage, learning progress, course
  completion, teacher workload and school performance) with school overrides/custom
  definitions merged by `effectiveForSchool()`; definitions store name, definition,
  numerator/denominator, calculation method, data source, reporting period, responsible
  unit, performance threshold/direction and data-quality status, map to fixed computed
  metrics (arbitrary formulas are not executed) and can be restored to defaults by deleting
  school rows. `MonitoringEvaluationService` evaluates all 18 indicators honestly from
  observed records (reusing `ComparativeAnalysisService::analyze()`) by school/academic
  year/term/grade/section/subject with registration trend (up to recent 12 months when
  unbounded), threshold statuses (`meets`/`below`/`above`/`no_threshold`/`no_data`),
  school-defined threshold disclaimer, academic-year-scoped retention/dropout (dropout =
  transferred + withdrawn proxy), term exclusion of promotion/graduation, subject note for
  enrolment indicators, teacher workload = active students per active teacher with matching
  assignments and school performance = unweighted mean of available observed percentage
  rates; `ComparativeAnalysisService::analyze()`/`emptyAnalysis()` add a backward-compatible
  `matched` key. `MonitoringEvaluationController` adds `GET /analytics/monitoring`
  (`analytics.monitoring`, `analytics.view`/`throttle:analytics`) and
  `GET /platform/reports/monitoring` (`platform.reports.monitoring`,
  `platform.reports.view`/`throttle:reports`); `IndicatorDefinitionController` adds
  `GET /indicators/definitions` (`indicators.definitions.index`, `analytics.view`) and
  `POST`/`PUT`/`DELETE /indicators/definitions*` plus
  `POST /indicators/definitions/restore-defaults`
  (`indicators.definitions.store/update/destroy/restore`, `indicators.manage`),
  tenant-scoped with `indicator_definition.created/updated/deleted/restored` audits. Shared
  `analytics/partials/monitoring-evaluation.blade.php` plus `analytics/monitoring.blade.php`,
  `indicators/definitions.blade.php`, `indicators/partials/definition-fields.blade.php` and
  `platform/reports/monitoring.blade.php` provide accessible Chart.js charts/data tables and
  management UI; `IndicatorController`/`EducationalIndicator` expose the new indicator
  fields. Migration
  `2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php` extends
  `educational_indicators` (`calculation_method`, `responsible_unit`,
  `performance_threshold`, `threshold_direction`) and creates `indicator_definitions`
  (33 migrations = 30 application + 3 framework, 97 tables; verified SQLite
  fresh/rollback/re-apply and fresh MariaDB 10.11 temporary database dropped afterward).
  Covered by `MonitoringEvaluationTest` 5 tests / 260 assertions and expanded
  `IndicatorsAndAccountManagementTest` 3 tests / 97 assertions; updated `AccessibilityTest`
  to 17/1878 and `SecurityHeadersTest` to 13/487; `ComparativeAnalysisTest` now 4/189.
  Suite **376 tests / 11740 assertions** across 65 classes; 403 routes (346 web + 54 API v1
  + 2 callbacks + 1 CSP report); 33 migrations (30 app + 3 framework), 97 tables, 82 models,
  37 factories, 151 Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules
  unchanged; no permission/role/dependency/config/env or API v1 changes. CI has not yet been
  run for pass 62; latest CI run `51942463574` on commit `d8da04c` passed all four jobs for
  pass 61. Limits: indicator definitions select fixed computed metrics (no arbitrary formula
  execution) and thresholds are school-defined reporting aids, not automatic decisions;
  dropout is a transferred+withdrawn proxy; manual WCAG/PDF audits (K-61/K-40), live
  SMS/payment/SMTP/off-site credentials (K-01/K-03/K-43/K-52), real-volume tuning and
  restore drills remain outstanding.

- Feature pass 61 (2026-12-26) implemented modules 45 and 46: historical performance
  regression/prediction (`RegressionService` deterministic leakage-free historical
  student-period model from published marks with prior-only features, temporal/student
  holdout, OLS multiple regression with feature selection, train/test metrics, held-out
  logistic pass/support classifier skipped honestly when training classes are insufficient,
  training-only descriptive statistics/correlations/simple regressions, three-period
  trends, student/level forecasts with approximate intervals (±1.96 × test RMSE, not formal
  prediction intervals), stored model metadata/training and testing periods/sample size/
  validation/limitations, insufficient/single-period refusal and advisory-only disclaimers;
  `multiSchoolForecasts()` combines each school's latest independently trained model's stored
  school-level forecast with no cross-school training; migration
  `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extends
  `predictive_models`/`predictions` and restores FK indexes on rollback) and comparative
  analysis (`ComparativeAnalysisService`, `ComparativeAnalysisController`,
  `GET /analytics/comparison` under `analytics.view`; `GET /platform/reports/comparison` and
  `GET /platform/reports/predictions` under `platform.reports.view`, with
  `platform/reports/predictions.blade.php` showing an estimated-not-observed disclaimer;
  observed indicators across schools/grades/sections/subjects/courses/years/terms for
  attendance, examination performance, progression — excluded when a term is selected — LMS
  engagement and course completion; cross-school query IDs 404; school-scoped admins 403 on
  platform surfaces). Covered by `RegressionServiceTest` 7 tests / 176 assertions and
  `ComparativeAnalysisTest` 4 tests / 182 assertions (now 4/189 after pass 62's
  backward-compatible `matched` key); `StudentPerformanceMonitoringTest` stabilized at 4/109
  (`middle_name => null`). Suite **371 tests / 11425 assertions** across 64 classes at pass
  61; 396 routes (339 web + 54 API v1 + 2 callbacks + 1 CSP report); 31 migrations (28 app +
  3 framework), 96 tables, 81 models, 36 factories, 146 Blade views, 78 controllers, 89
  permissions, 17 roles and 9 schedules unchanged; no permission/role/dependency/config/env
  or API v1 changes. Migration verified on SQLite fresh/rollback/re-apply and fresh MariaDB
  10.11 temporary database (dropped afterward); a follow-up CI fix migration
  `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php` widens
  `predictions.split` for forecast labels (32 migrations = 29 app + 3 framework, 96 tables),
  and CI run `51942463574` on commit `d8da04c` passed all four jobs. Limits:
  predictions are advisory estimates only (approx. intervals not formal prediction intervals)
  and never independently determine admission, promotion, retention, punishment or
  graduation; manual WCAG/PDF audits (K-61/K-40), live SMS/payment/SMTP/off-site credentials
  (K-01/K-03/K-43/K-52), real-volume tuning and restore drills remain outstanding.

- Feature pass 60 (2026-12-26) implemented modules 43 and 44: student academic performance
  monitoring (`StudentPerformanceMonitoringService`, `StudentMonitoringController`,
  `/analytics/students` and `/analytics/students/{student}` under `analytics.view`, filterable
  student list with selected-year averages/attendance and individual dashboard combining
  published-only subject results, examination scores, term/annual averages,
  attendance/absenteeism/streaks, assignments, LMS progress, enrolment history, promotion
  decisions, multi-year history and an accessible trend chart with data table) and
  attendance/absenteeism analysis (`AttendanceAnalysisService`, expanded
  `AttendanceController@reports`, guarded `GET /attendance/reports/export` CSV/DomPDF, period
  modes daily/weekly/monthly/term/annual/custom, configurable follow-up thresholds defaulting
  to 75% attendance / 20% absence / 3 consecutive absences with `0` disabling the streak
  trigger, present/late kept separate with `rate = (present + late)/total`, subject/section/
  grade/school breakdowns, follow-up reasons, accessible daily/trend charts with data tables,
  optional Settings threshold fields preserving defaults, and cross-school attendance
  comparison on platform reports). Covered by `AttendanceAnalysisTest` 7 tests / 147
  assertions and `StudentPerformanceMonitoringTest` 4 tests / 109 assertions; suite **362
  tests / 11032 assertions** across 63 classes; 393 routes (336 web + 54 API v1 + 2 callbacks
  + 1 CSP report); 30 migrations (27 app + 3 framework), 96 tables, 81 models, 36 factories,
  89 permissions, 17 roles and 9 schedules unchanged; 143 Blade views; no schema/permission/
  dependency/config/env changes. Limits unchanged: manual WCAG/PDF audits (K-61/K-40), live
  SMS/payment/SMTP/off-site credentials (K-01/K-03/K-43/K-52), real-volume tuning and restore
  drills remain outstanding; attendance follow-up flags are indicators from recorded registers
  and configured thresholds, not disciplinary actions. CI run 51895385805 (commit `e179dd5`)
  passed all four jobs including MariaDB 10.11 (`tests` 362/11032 SQLite, `database`
  362/11032 MariaDB, `lint`, `static`).

- Feature pass 59 (2026-12-25) implemented modules 40 and 42: migration
  `2026_12_25_070000_add_billing_policy_and_reporting_support.php` adds `fee_exemptions` and
  billing/reporting columns (30 migrations, 96 tables; verified on SQLite fresh/rollback/re-apply
  and fresh temp database; CI run 51838485917 passed all four jobs including MariaDB 10.11). Fee structures use
  admission/tuition/registration/examination/laboratory/library/transport/boarding/uniform/
  LMS/other categories with effective dates; invoice generation separates LMS (`category=lms`)
  from school fees, applies active exemptions/discounts/scholarships and skips future-dated
  structures while preserving existing invoices. School Settings configure LMS access fee
  amount/period/effective/due dates/grace/validity/renewal/suspension/refund policy and
  optional-course billing; `LmsAccessService` gates paid access only on verified payments and
  checks active student/school, course publication/grade/tenant eligibility, enrolment and
  exemptions, while compulsory school-provided materials stay accessible without LMS payment.
  Opted-in/public paid courses get independent `optional_course` invoices. Tenant-scoped
  audited exemption CRUD and expanded finance reports (exclusive revenue streams, refunds,
  discounts/scholarships, daily/monthly/annual verified transactions, receipts, school summary,
  opt-in revenue shares ≤100% combined) are covered by `BillingPolicyAndReportingTest` 8 tests
  / 204 assertions. Suite **351 tests / 10741 assertions** across 61 classes; 390 routes (333
  web + 54 API v1 + 2 callbacks + 1 CSP report); 30 migrations (27 app + 3 framework), 96
  tables, 81 models, 36 factories, 89 permissions, 17 roles and 9 schedules unchanged; no new
  permissions/roles/dependencies/config/env keys. Limits unchanged: manual WCAG/PDF audits
  (K-61/K-40), live SMS/payment/SMTP/off-site credentials (K-01/K-03/K-43/K-52), real-volume
  tuning and restore drills remain outstanding; refund policy values are configuration metadata
  and refunds remain administrative records against verified payments, and revenue-share
  figures are report-only display amounts (no ledger payouts).

- Feature pass 58 (2026-12-25) expanded the parent monitoring portal and guardian
  boundaries: new `ParentPortalService` and 9 child-scoped parent portal web routes
  (`portal.parent.report-card`, `.timetable`, `.assignments`, `.learning`, `.resources`,
  `.payments`, `.announcements`, `.teachers`, `.notifications`) add linked-child profiles,
  results/report-card PDFs, filtered attendance history, timetables, assignments, LMS learning
  engagement, learning resources/loans, payments, announcements, teacher/school contacts and
  guardian SMS notification history; server-rendered SVG performance graphs are accessible
  without inline styles/scripts. Every child route verifies the guardian link and tenant,
  audits `portal.parent.child_accessed`, returns 403 for unrelated students and 404 for
  cross-school/unknown students or invalid report-card periods; parents keep only
  `messages.use`/`certificates.view` (no direct e-library downloads) and
  `/messages/create?to=` prefills only authorized recipients. New `ParentPortalExperienceTest`
  5 tests / 179 assertions; suite **343 tests / 10490 assertions** across 60 classes; 386
  routes (329 web + 54 API v1 + 2 callbacks + 1 CSP report); 29 migrations, 95 tables, 80
  models, 35 factories, 89 permissions, 17 roles and 9 schedules unchanged. No migration,
  permission, dependency or config/env changes; CI run 51838485917 passed all four jobs including MariaDB 10.11. Limits
  unchanged: manual WCAG/PDF audits (K-61/K-40), live SMS/payment/SMTP/off-site credentials
  (K-01/K-03/K-43/K-52), real-volume tuning and restore drills remain outstanding; parent
  views are read-only summaries plus existing pending-only invoice payment submission, and
  school fee vs LMS billing/revenue-sharing separation (module 40) remains to be implemented.

- Feature pass 57 (2026-12-25) added explicit course publication approval and internal
  messaging recipient restrictions: new migration
  `2026_12_25_042212_add_publication_approval_to_courses_table` adds nullable
  `courses.submitted_by`/`approved_by` user FKs plus `submitted_at`, `approved_at` and
  `publication_note` (29 migrations, 95 tables); `Lms\CourseController` replaces the direct
  publish toggle with `submit`/`approve`/`reject`/`unpublish` routes/status guards/audits,
  `lms.courses.publish` is moved from `instructor` to `principal` (academic director and
  wildcard admins retain it; catalogue remains 89 permissions / 17 roles, so re-run
  `AccessControlSeeder` on existing databases), and only published courses remain visible to
  students. `MessageRecipientService` restricts active same-school messaging recipients by
  role/relationship, `MessageController` rejects disallowed/inactive recipients, and
  non-participant oversight viewing is read-only and audited
  (`message.thread_oversight_viewed`) with participant-only replies. New
  `CoursePublicationAndMessagingTest` 2 tests / 139 assertions; suite **338 tests / 10272
  assertions** across 59 classes; 377 routes (320 web + 54 API v1 + 2 callbacks + 1 CSP
  report). Migration verified on SQLite fresh/rollback/re-apply and by CI run 51838485917
  (MariaDB 10.11). Limits unchanged: manual WCAG/PDF audits (K-61/K-40), live SMS/payment/SMTP/off-site
  credentials (K-01/K-03/K-43/K-52), real-volume tuning and restore drills remain
  outstanding; publication approval is a single status workflow without versioned drafts or
  reviewer comments beyond one rejection note.

- Feature pass 56 (2026-12-25) verified and hardened item analysis: `ExamController` now
  applies section authorization to exam show/marks/submit/approve/publish/lock, question
  create/delete, response entry and analysis; written response marks are validated within
  each question's maximum before writing; `ItemAnalysisService` excludes responses from
  unmarked students (absent students still count as zero) so response/unanswered/distractor
  statistics stay aligned with the marked cohort. New `ItemAnalysisTest` 5 tests / 137
  assertions covers response auto-scoring, item statistics, distractor percentages and
  unanswered counts, `<4` marked-student warning, absent/unmarked edge cases, mark bounds,
  permissions, section authorization and tenant isolation; suite **336 tests / 10131
  assertions** across 58 classes; no route, migration, permission, dependency, config or view
  changes; CI run 51838485917 passed all four jobs. Limits unchanged: manual WCAG/PDF audits
  (K-61/K-40), live SMS/payment/SMTP/off-site credentials (K-01/K-03/K-43/K-52),
  real-volume tuning and restore drills remain outstanding; item analysis remains classical
  test theory on recorded responses (no adaptive testing or predictive analytics).

- Feature pass 63 (2026-12-26) delivered F-24 offline attendance capture with conflict-safe
  sync: migration `2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php`
  adds `attendance_sessions.revision` (optimistic concurrency, incremented by web store,
  register lock, approved correction review and applied sync) and creates
  `attendance_sync_submissions` (school-scoped idempotency key, SHA-256 payload hash,
  nullable session FK, HTTP/result status, conflict code, JSON response payload; 34
  migrations = 31 application + 3 framework, 98 tables). `AttendanceSyncService` +
  `AttendanceSyncRequest` back web `POST /attendance/sync` (`attendance.sync`) and API
  `POST /api/v1/attendance/sync` (`api.v1.attendance.sync`) under `can:attendance.mark` with
  per-key/per-register cache locks and payload-hash idempotency: same key+payload+user replays
  HTTP 200 `status=replayed`/`replayed=true` without mutation; key reuse with different
  payload/user returns 409 `idempotency_conflict`; locked, stale or roster-changed registers
  return 409 `session_locked`/`session_changed`/`roster_changed` with `base_revision`,
  `server_revision` and nullable `server_session`; conflict submissions are retained while
  422 validation failures (missing current academic year, ungraded section, foreign-school
  students) are not persisted. Applied syncs upsert the register transactionally, cancel
  pending absence alerts when absent is corrected, queue alerts after commit via
  `AttendanceAlertService::queueForSession()` and audit `attendance.synced`; conflicts audit
  `attendance.sync_conflict`. Unprivileged teachers require a matching teacher profile and
  section/subject assignment; section-wide marking is inferred from `attendance.approve`,
  `attendance.lock` or `school.settings.manage`; tenant-less/unauthorised requests return 403
  and unauthenticated requests 401. `AttendanceSessionPresenter::detail()` supplies the
  canonical session payload including `revision`. The mark page adds an offline card/queue
  list/live regions/conflict notice/hidden `base_revision`/`base_session_id` fields and
  external `public/assets/attendance-offline.js` (`localStorage` scope
  `iems.attendance.queue.v1.<school>-<user>`), which queues offline or network/5xx/auth
  failures, auto-flushes on `online`/page load, updates revision/session after sync, redirects
  to the session page after an immediate online save, retains conflict/failed entries with an
  explicit discard action, and is disabled/hidden on locked registers. OpenAPI adds the 55th
  operation and sync/conflict schemas; SDK adds `attendanceSync` (55 operations). New
  `AttendanceOfflineSyncTest` **8 tests / 107 assertions**; updated `OpenApiSpecificationTest`
  5/1831, `ClientSdkTest` 3/66 and `PwaBaselineTest` 5/94 (syntax-checks the new script). Suite
  **384 tests / 11890 assertions** across 66 classes; 405 routes (347 web + 55 API v1 + 2
  callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83
  models, 37 factories, 151 Blade views, 80 controllers, 89 permissions, 17 roles and 9
  schedules unchanged; no new permissions/roles/dependencies/config/env keys. Migration
  verified on SQLite fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database
  dropped afterward; `vendor/bin/pint --dirty --format agent` clean, `view:cache`
  compiled/cleared, strict UTF-8 scan and `git diff --check` clean. Code commit `27d5988`
  was pushed to `origin/main` and passes 63-66 were verified by CI run `52077830154` on
  follow-up commit `58be45a` (all four jobs including MariaDB 10.11). Limits: the offline
  queue uses `localStorage` only, is per-device/per-account, and requires the mark page to
  already be open on the device because the service worker still never caches API responses
  or authenticated HTML; real browser PWA/offline/service-worker behavior requires manual
  verification; general offline authenticated data storage, push notifications and a native
  wrapper remain outstanding; manual WCAG/PDF audits (K-61/K-40), live provider credentials
  (K-01/K-03/K-43/K-52), real-volume tuning and restore drills remain outstanding.

- Feature pass 64 (2026-12-26) delivered F-47 mobile-first table patterns: `public/assets/app.js`
  adds `enhanceResponsiveTables()`/`applyResponsiveTableLabels()`/`tableHeaderLabels()` and
  `syncScrollableRegions()`/`scrollRegionLabel()` called from `initEnhancements()` on load
  and debounced resize alongside service-worker registration. `.table-responsive` tables
  without `data-no-mobile-table` and with at least two non-empty first-row `thead` labels
  gain `iems-mobile-table`, copy labels to `tbody`/`tfoot` cell `data-label` attributes, skip
  empty/colspan cells, mark single-cell colspan rows `iems-mobile-empty`, and scope row
  lookup to the cell's own table so nested tables are labelled independently; only
  horizontally overflowing wrappers get `tabindex="0"`/`role="region"` with a derived
  `aria-label` (caption, table `aria-label`, nearest card header or `Scrollable content`),
  removed when overflow ends. `public/assets/app.css` stacks labelled rows as cards at
  `@media (max-width: 767.98px)`, visually hides `thead` for assistive technology, handles
  `tfoot`/empty rows/controls and keeps touch scrolling, thin scrollbar and `:focus-visible`
  outline on `.table-responsive` for non-JS/opted-out fallback. `academic/index` wraps the
  grading-scale table, `results/student` wraps the nested per-exam detail table and
  `timetable/index` opts the weekly grid out with `data-no-mobile-table`; all non-PDF web
  Blade tables are wrapped. New `ResponsiveTablesTest` **4 tests / 302 assertions**; full
  suite **388 tests / 12192 assertions** across 67 classes; 405 routes (347 web + 55 API v1 +
  2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83
  models, 37 factories, 151 Blade views, 80 controllers, 89 permissions, 17 roles and 9
  schedules unchanged; no schema/route/permission/role/schedule/dependency/config/env
  changes. `node --check public/assets/app.js`, `vendor/bin/pint --dirty --format agent`,
  `view:cache` compiled/cleared, strict UTF-8 scan and `git diff --check` clean. Code commit
  `eb6ca47` was pushed to `origin/main` and passes 63-66 were verified by CI run `52077830154`
  on follow-up commit `58be45a` (all four jobs including MariaDB 10.11). Limits: CSS/JS static
  rules and rendered-markup tests only — real-device visual, keyboard and screen-reader
  verification of stacked tables and scroll regions remains manual; manual WCAG/PDF audits
  (K-61/K-40), live provider credentials (K-01/K-03/K-43/K-52), real-volume tuning and
  restore drills remain outstanding.

- Feature pass 65 (2026-12-26) delivered F-48 empty-state illustrations and onboarding
  checklist: new anonymous `<x-empty-state>` Blade component with shared inline SVG partial
  `resources/views/partials/empty-illustration.blade.php` (10 decorative variants:
  `students`, `calendar`, `finance`, `exams`, `courses`, `messages`, `platform`, `security`,
  `library`, `generic`; wrapper `aria-hidden="true"`, SVG `role="presentation"`/
  `focusable="false"`/`aria-hidden="true"`, no inline styles), icon-to-variant mapping and
  all 122 legacy `<div class="empty-state">` blocks across 90 Blade views migrated to the
  component; `public/assets/app.css` adds empty-state illustration/compact and onboarding
  checklist styles. New `SchoolOnboardingService::checklist()` returns a school-scoped,
  permission-filtered 7-step setup checklist (current academic year, grades+sections,
  subjects, active teacher, active student, active fee structure, timetable session) with
  completion/percent/5%-rounded width/visible flags; `DashboardController::school()` passes
  it to `dashboard/school.blade.php`, which renders an accessible checklist card (progress
  bar label/`aria-valuenow`, completion markers, visually hidden complete/action labels,
  safe action links) only when visible (hidden when no accessible steps remain or all
  visible steps complete). New `OnboardingAndEmptyStatesTest` **4 tests / 267 assertions**;
  full suite **392 tests / 12467 assertions** across 68 classes; 405 routes (347 web + 55 API
  v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables,
  83 models, 37 factories, 153 Blade views, 80 controllers, 89 permissions, 17 roles and 9
  schedules unchanged; no schema/route/permission/role/schedule/dependency/config/env
  changes. `vendor/bin/pint --dirty --format agent`, `view:cache` compiled/cleared, strict
  UTF-8 scan and `git diff --check` clean. Code commit `65ce53e` was pushed to `origin/main`
  and passes 63-66 were verified by CI run `52077830154` on follow-up commit `58be45a` (all
  four jobs including MariaDB 10.11). Limits: static/rendered-markup tests only — real
  browser/device visual, keyboard and assistive-technology verification of empty-state
  illustrations and onboarding checklist remains manual; manual WCAG/PDF audits
  (K-61/K-40), live provider credentials (K-01/K-03/K-43/K-52), real-volume tuning and
  restore drills remain outstanding.

- Feature pass 66 (2026-12-27) delivered F-49 bulk actions for marks, attendance and invoices:
  marks (`resources/views/exams/show.blade.php`) and attendance
  (`resources/views/attendance/mark.blade.php`) add `data-bulk-form`/`data-bulk-kind` toolbars
  with live selection count/status regions, selection-aware Set score (`step="any"`,
  `data-bulk-max` range validation via `setCustomValidity`) or Mark absent staging (no
  misleading Clear action because blank marks are absent on save) and Apply status/Clear
  remarks staging, plus labelled per-student checkboxes only on editable marks/unlocked
  registers (published/locked states hide the bulk controls); existing save/offline-sync
  persistence is unchanged, and `data-mark-all` is scoped to the closest form and dispatches
  `change` events so offline capture tracks edits. The invoice register
  (`resources/views/finance/invoices/index.blade.php`) adds a `finance.manage` bulk due-date
  form (`data-confirm`, select-all and `invoice_ids[]` checkboxes, required today-or-later
  due-date input, disabled-until-selected submit; paid/cancelled row checkboxes disabled)
  posting to new web route `POST /finance/invoices/bulk` (`finance.invoices.bulk`,
  `can:finance.manage`, `Finance\InvoiceController@bulkUpdate`), which validates 1-200 distinct
  tenant-scoped IDs and a today-or-later `due_date`, atomically rejects selections containing
  any non-`unpaid`/`partial` invoice, updates only `due_date` in a transaction, audits
  `finance.invoices_bulk_due_date_updated` and redirects back with success; balances/statuses
  are never recalculated or altered. `public/assets/app.js` adds `bulkSelection()` (excludes
  disabled checkboxes), `selectedBulkInputs()`, `selectedBulkRows()`, `announceBulkStatus()`,
  `updateBulkFormState()`, `handleBulkAction()` and change/input/click/init wiring;
  `public/assets/app.css` adds `.iems-bulk-toolbar` styles (no inline styles; CSP unchanged).
  New `BulkActionsTest` **4 tests / 73 assertions**; full suite **396 tests / 12550 assertions**
  across 69 classes; 406 routes (348 web + 55 API v1 + 2 callbacks + 1 CSP report); 34
  migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 153 Blade
  views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no schema/
  permission/role/schedule/dependency/config/env change and no API v1/OpenAPI/SDK change
  (still 55 operations). `vendor/bin/pint --dirty --format agent`, `node --check
  public/assets/app.js`, `view:cache` compiled/cleared, strict UTF-8 scan and `git diff --check`
  clean. Automated local Chrome (CDP) verification exercised marks staging + save persistence,
  attendance staging controls and invoice bulk due-date update + persistence, then restored
  the local demo database baseline; attendance save persistence is covered by automated tests
  because the local demo DB had pending pass 63 attendance-sync migrations. Code commit
  `0238a40`; passes 63-66 are pushed to `origin/main`; follow-up CI fix commit `58be45a`
  (explicit `2019/2020` inactive year in `OnboardingAndEmptyStatesTest`) and CI run
  `52077830154` on `58be45a` passed all four jobs including MariaDB 10.11, covering pass 66
  (prior verified pass 62 run `51948576654` on commit `6cb7415`).
  Limits: attendance save persistence was not browser-verified locally due pending migrations,
  and physical-device/touch and actual screen-reader verification of bulk controls remains
  manual; manual WCAG/PDF audits (K-61/K-40), live provider credentials
  (K-01/K-03/K-43/K-52), real-volume tuning and restore drills remain outstanding.

- Feature pass 67 (2026-12-27) delivered F-50 dark mode polish: external CSP-safe
  `public/assets/theme.js` bootstraps `html[data-bs-theme]` synchronously before paint from
  `localStorage` key `iems.theme` or system `prefers-color-scheme`, follows system/cross-tab
  changes, syncs accessible `data-theme-toggle` labels/tooltips/decorative icons and
  `meta[name="theme-color"]`, dispatches `iems:themechange` and exposes `window.IemsTheme`
  (`get`/`set`/`toggle`/`chartPalette`/`chartColor`/`configureCharts`/`refreshCharts`).
  Shared `partials/theme-init` and `partials/theme-toggle` are wired into all 7 HTML layouts
  (`layouts/app`, `auth/login`, `auth/two-factor`, `public/home`, `public/school`,
  `public/verify`, `errors/layout`); the public/error layouts now use the existing local
  `bootstrap-icons.min.css`. `public/assets/app.css` provides light/dark custom properties,
  dark Bootstrap palette and legacy utility overrides, white-panel exceptions, system-dark
  offline fallback and print light overrides; the parent results SVG performance chart uses
  theme classes and Chart.js defaults/instances refresh from CSS tokens with
  `CHART_COLOR_TOKENS` covering all 8 chart views. `public/sw.js` bumps the static cache to
  `v2` and precaches `assets/theme.js`; `public/offline.html` adds `color-scheme: light dark`
  while remaining script-free/style-attribute-free. New `DarkModeTest` **5 tests / 229
  assertions**; `AccessibilityTest` **18 tests / 2023 assertions** (dark WCAG AA palette
  checks); `PwaBaselineTest` **5 tests / 99 assertions** (cache v2/precache/theme syntax).
  Full suite **402 tests / 12922 assertions** across 70 classes; 406 routes (348 web + 55 API
  v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables,
  83 models, 37 factories, 155 Blade views, 80 controllers, 89 permissions, 17 roles and 9
  schedules unchanged; no schema/route/permission/role/schedule/dependency/config/env or API
  v1/OpenAPI/SDK change (still 55 operations). `vendor/bin/pint --dirty --format agent`,
  `node --check public/assets/theme.js`, `public/assets/app.js`, `public/sw.js`,
  `view:cache`/`view:clear` and `git diff --check` clean. Automated local Chrome (CDP)
  verification covered light/dark tokens, toggle persistence/system fallback, offline dark
  CSS, public/auth/error/parent-portal dark pages, parent SVG chart, synthetic Chart.js
  defaults/instance refresh round-trip, keyboard activation, contrast and 375 px overflow,
  restoring the demo database baseline afterward. Pass 67 code commit `bacddfa` is pushed to
  `origin/main` and CI run `52085426243` on commit `ffb8cb8` passed all four jobs including
  MariaDB 10.11.
  Limits: physical-device and actual screen-reader verification of dark mode remains manual;
  manual WCAG/PDF audits (K-61/K-40), live provider credentials (K-01/K-03/K-43/K-52),
  real-volume tuning and restore drills remain outstanding.

- Feature pass 68 (2026-12-27) delivered F-42 queue PDF generation (K-64/K-65 recorded): new
  migration `2026_12_27_102855_create_pdf_exports_table.php` creating `pdf_exports` (school
  cascade FK, nullable user/student nullOnDelete FKs, `report_card|transcript` type, nullable
  JSON params, `queued|processing|completed|failed` status default `queued`, filename,
  nullable path/error/expires_at/completed_at, timestamps, `(school_id, user_id, student_id)`
  and `(status, expires_at)` indexes), `PdfExport` model (`STATUS_*`/`TYPE_*` constants,
  relations, `typeLabel()`, `statusBadgeClass()`, `isDownloadable()`) and `PdfExportFactory`
  (`completed($path)`/`failed()` states). `PdfExportService` (`EXPIRY_HOURS = 24`,
  `STALE_HOURS = 24`) queues tracked report-card/transcript exports with safe filenames
  (`report-card-{student_number}.pdf`/`transcript-{student_number}.pdf`, fallback
  `student-{id}`), validates school-scoped year/term filters (404 invalid/mismatched), audits
  `pdf_export.queued`, dispatches `GeneratePdfExportJob` (`$tries = 1`, `$timeout = 300`,
  `failed()` marks unexpected failures/timeouts failed), renders via shared
  `reportCardData()`/`transcriptData()` with DomPDF to private `local` disk
  `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, sets `completed_at`/24-hour `expires_at` and
  audits `pdf_export.completed`; failures delete partial files, store the error (500-char cap),
  mark `failed` and audit `pdf_export.failed`. New staff route
  `POST /results/students/{student}/pdf-exports` (`results.pdf-exports.store`,
  `can:results.view`) and parent route `POST /portal/parent/children/{student}/pdf-exports`
  (`portal.parent.pdf-exports.store`, linked child, always `report_card`, posted type
  ignored) queue exports; legacy synchronous routes remain. New `PdfExportController@download`
  (`GET /pdf-exports/{pdfExport}/download`, `pdf-exports.download`) serves only the owning
  same-school user's completed, unexpired, existing files (otherwise 404). New
  `partials/pdf-exports` panel shows type, requested time, status badge, error, Download link
  when downloadable, 24-hour expiry note and a queued/processing refresh/worker note on staff
  results, parent results and analytics student dashboard. New `PdfExportPruneCommand`
  (`pdf-exports:prune {--dry-run}`) runs daily at 02:40 with `withoutOverlapping()` (10
  schedules), deletes expired records/files and stale >24 h unfinished records, audits
  `system.pdf_exports_pruned` when records are removed and reported 0/0 on local `--dry-run`.
  New `PdfExportTest` **7 tests / 106 assertions**; full local suite **409 tests / 13033
  assertions** across 71 classes on SQLite; 409 routes (351 web + 55 API v1 + 2 callbacks + 1
  CSP report); 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38
  factories, 156 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules; no
  new permissions/roles/dependencies/config/env keys and no API v1/OpenAPI/SDK change (still
  55 operations). Migration 35 applied on local MariaDB; `vendor/bin/pint --dirty --format
  agent`, `view:cache`/`view:clear` and `git diff --check` clean; no JS/assets changed.
  Queued PDFs require a running queue worker (`php artisan queue:work`); tests use
  `QUEUE_CONNECTION=sync`/`Queue::fake()` and `Storage::fake`; no manual real-browser
  click-through or real database-queue worker end-to-end generation was performed. CI run
  `52098582400` on commit `9e41cd1` passed all four jobs including MariaDB 10.11 for pass 68
  (prior verified CI run `52085426243` on `ffb8cb8` passed all four jobs for pass 67).
  Limits: queued report-card/transcript PDFs need a worker (K-64); finance receipts, library
  labels and attendance report PDFs remain synchronous (K-65); manual WCAG/PDF audits
  (K-61/K-40), live provider credentials (K-01/K-03/K-43/K-52), real-volume tuning and
  restore drills remain outstanding.

- Feature pass 69 (2026-12-27) added a second demo school and transcript-preparation roster
  exports (K-66 recorded): new local-only, production-guarded, idempotent
  `AbokerSecondarySchoolSeeder` creates **Aboker Secondary School** (`ABOKER`,
  `Aboker@Demo2026`, distinct Sidama/Hawassa branding, `aboker.*` accounts) and both Aboker
  and `AbadirSecondarySchoolSeeder` share `SeedsAnalyticsDemoData` (matching `2025/2026`
  Terms 1-3 plus current `2026/2027` Terms 1-3, historical active enrollments, published
  historical/current exams with deterministic pass/fail-balanced marks, attendance registers
  including `2026-12-21`-`2026-12-23`, a historical LMS course with lessons/assignments/quiz
  attempts and promotion records; seeders remain manual, not in `DatabaseSeeder`). New
  dependency-free `XlsxWriterService` (single-sheet inline-string XLSX via PHP `ZipArchive`,
  bold/frozen header) and `ResultService::rosterRows()`/`ResultController::exportRoster()`
  add `GET /results/roster/export` (`results.roster.export`, `can:results.view` +
  `throttle:exports`, `format=xlsx|pdf` default `xlsx`) using the Results-index filters over
  all active students with foreign/invalid year/term IDs and unknown formats returning 404;
  Results index adds filter-preserving `Export Excel`/`Export PDF` links and
  `results/pdf/roster.blade.php` renders a landscape roster with school/filter header,
  summary cards, readiness badges and empty state. `AttendanceAnalysisTest` extended to
  8/183 with daily/weekly/monthly/custom attendance PDF exports; new
  `DemoSchoolSeedersTest` **2 tests / 90 assertions** and `ResultRosterExportTest` **5 tests
  / 69 assertions**; full local suite **417 tests / 13231 assertions** across 73 classes on
  SQLite; 410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 35 migrations (32
  application + 3 framework), 99 tables, 84 models, 38 factories, 157 Blade views, 81
  controllers, 89 permissions, 17 roles and 10 schedules unchanged; no new
  permissions/roles/dependencies/config/env keys, no schema change and no API v1/OpenAPI/SDK
  change (still 55 operations). `vendor/bin/pint --dirty --format agent`,
  `view:cache`/`view:clear` and `git diff --check` clean; local MariaDB seeding ran for both
  schools; no JS/assets changed. Pass 69 CI run `52752073745` on commit `5df1723` (code
  commit `4f96dac`) passed all four jobs including MariaDB 10.11.
  Limits: manual Excel/LibreOffice visual review of XLSX workbooks remains outstanding
  (K-66); demo seeders are local/development-only manual fixtures, not production data
  migration tools; manual WCAG/PDF audits (K-61/K-40), live provider credentials
  (K-01/K-03/K-43/K-52), real-volume tuning and restore drills remain outstanding.

- Feature pass 70 (2026-12-30) added custom report-builder XLSX/PDF/HTML export formats
  (K-67 recorded): `ReportBuilderService` adds `EXPORT_FORMATS = ['csv', 'xlsx', 'pdf',
  'html']`, injects `XlsxWriterService` and makes `download(ReportDefinition, string
  $format = 'csv')` format-aware (empty/whitespace defaults to CSV, unknown formats 404,
  streamed CSV path unchanged). XLSX reuses the same formatted columns/rows via a lazy
  `exportRows()` generator and `XlsxWriterService::build()` (single-sheet inline strings,
  bold/frozen header) with XLSX MIME type, slug/date attachment filename and no-store
  headers. PDF and standalone HTML share `resources/views/reports/custom/pdf/export.blade.php`
  and `documentData()` (definition, school, columns, rows, filter descriptions, row count,
  generated time): PDF renders via DomPDF A4 landscape, HTML is returned as a self-contained
  `text/html; charset=UTF-8` attachment, with school/report/filter/row-count metadata,
  semantic `scope="col"`/`scope="row"` headers, empty state, `@page` margins, page-break
  protection, repeating `thead` and a data-protection footer.
  `ReportDefinitionController@export()` validates/normalizes `format` under the existing
  `reports.custom.export` route, `reports.export` permission and `throttle:exports` (no new
  route). Preview/index views keep the CSV link and add accessible export button groups with
  Excel (XLSX), PDF and HTML options; snapshots and scheduled delivery remain CSV-only.
  `SecurityHeadersTest` excludes `reports/custom/pdf/` from the CSP inline-style view scan.
  `CustomReportBuilderTest` extended to **5 tests / 292
  assertions** (new pass 70 test **1 test / 64 assertions**); full
  local suite **418 tests / 13298 assertions** across 73 classes on SQLite;
  410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 35 migrations (32 application
  + 3 framework), 99 tables, 84 models, 38 factories, 158 Blade views, 81 controllers, 89
  permissions, 17 roles and 10 schedules unchanged; no schema/permission/role/dependency/
  config/env or API v1/OpenAPI/SDK change (still 55 operations) and no JS/assets changed.
  `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check`
  clean; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11. Limits: manual Excel/LibreOffice/Google Sheets review of generated
  custom-report XLSX workbooks and manual PDF/HTML visual/accessibility review remain
  outstanding (K-67); snapshots/scheduled delivery remain CSV-only; manual WCAG/PDF audits
  (K-61/K-40), live provider credentials (K-01/K-03/K-43/K-52), real-volume tuning and
  restore drills remain outstanding.

- Feature pass 71 (2026-12-31) made custom-report snapshot and scheduled-delivery formats
  configurable per definition (K-68 recorded): new migration
  `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds
  `report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`; 36
  migrations = 33 application + 3 framework, 99 tables), applied, rolled back with
  `--step=1` and re-applied on local MariaDB. `ReportDefinition` adds `SNAPSHOT_FORMATS`
  (`csv`, `xlsx`, `pdf`, `html` with labels CSV, Excel (XLSX), PDF, Standalone HTML),
  fillable `snapshot_format`, `snapshotFormat()` (case/whitespace normalization with `csv`
  fallback for legacy/unknown values) and `snapshotFormatLabel()`; factory defaults to
  `csv`. `ReportBuilderService` adds `formatMeta()` (content type/extension for
  `csv|xlsx|pdf|html`, CSV default), uses it for download headers/filenames, and makes
  `generateSnapshot()`/`snapshotPath()`/`downloadSnapshot()` format-aware (CSV keeps
  `writeCsv()` and `reports/{school_id}/definition-{id}.csv`; XLSX uses lazy row-counting
  `exportRows()` + `XlsxWriterService::build()`; PDF renders
  `reports/custom/pdf/export.blade.php` via DomPDF A4 landscape; HTML renders the same
  template; non-CSV failures remove partial files; `report.snapshot_generated` audits
  include `format`). `ReportDefinitionController` validates nullable `snapshot_format` with
  `Rule::in(...)`, falls back to the existing definition format (or `csv`) when omitted/
  blank, persists/audits `snapshot_format`, clears stale snapshot and delivery state when
  type, filters or format change, and uses format-labeled snapshot messages. Index builder/
  preview views show the format selector/status/labels; `RunScheduledReportsCommand`
  description updated. `ReportDeliveryService` emails format-specific attachments/MIME/body
  (`Format: {label}`, `The {label} snapshot is attached...`, CSV text preserved) and uploads
  any snapshot format plus `.sha256` sidecar; `SchoolNotificationMail`/`EmailManager`/
  `EmailNotifier`/`SendEmailJob` accept optional `attachmentMime` defaulting to `text/csv`
  and propagate it across retries. `CustomReportBuilderTest` extended to **6 tests / 370
  assertions** (new pass 71 test **1 test / 78 assertions**), `ReportDeliveryTest` to **4
  tests / 152 assertions** (new pass 71 test **1 test / 19 assertions**); full local suite
  **420 tests / 13396 assertions** across 73 classes on SQLite; 410 routes (352 web + 55
  API v1 + 2 callbacks + 1 CSP report), 36 migrations (33 application + 3 framework), 99
  tables, 84 models, 38 factories, 158 Blade views, 81 controllers, 89 permissions, 17
  roles and 10 schedules unchanged; no route/permission/role/schedule/dependency/config/env
  or API v1/OpenAPI/SDK change (still 55 operations) and no JS/assets changed.
  `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check`
  clean; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11. Limits: formatted snapshot/
  delivery artifacts are structurally tested only and manual Excel/LibreOffice/Google
  Sheets/PDF/HTML review plus live SMTP/off-site/queue-worker verification remain
  outstanding (K-68); manual WCAG/PDF audits (K-61/K-40), live provider credentials
  (K-01/K-03/K-43/K-52), real-volume tuning and restore drills remain outstanding.

- Feature pass 72 (2026-12-31) added additional custom-report data sources for library
  circulation, staff attendance and staff leave: `ReportDefinition::TYPES` adds `library`,
  `staff_attendance` and `staff_leave`; `ReportBuilderService` adds status/type/date-range
  constants and type-specific school-scoped filter keys/rules (library title/loan status and
  borrowed date range; staff/staff-attendance status and date range; staff/leave type/leave
  status and overlapping leave date range), integer normalization, school-scoped
  `libraryTitles`/`staff` filter options, filter descriptions and queries/columns/rows for
  loans (student number/name, title, barcode, borrowed/due/returned dates, status, fine,
  renewals, accrued fine days), staff attendance (date, employee number, name, department,
  position, status, remarks) and staff leave (employee number, name, department, leave type,
  start/end dates, inclusive days, status, reason, approved by). The builder view adds
  accessible selectors and a shared date-range row; all existing preview/export/snapshot/
  delivery paths work with the new sources. `CustomReportBuilderTest` extended to **7 tests
  / 488 assertions** (new pass 72 test **1 test / 118 assertions**); full local suite **421
  tests / 13520 assertions** across 73 classes on SQLite; 410 routes (352 web + 55 API v1 +
  2 callbacks + 1 CSP report), 36 migrations (33 application + 3 framework), 99 tables, 84
  models, 38 factories, 158 Blade views, 81 controllers, 89 permissions, 17 roles and 10
  schedules unchanged; no route/permission/role/schedule/migration/dependency/config/env or
  API v1/OpenAPI/SDK change (still 55 operations) and no JS/assets changed.
  `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check`
  clean; pass 72 CI run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all
  four jobs including MariaDB 10.11. Limits: the new sources
  reuse the existing export/snapshot/delivery paths and share K-67/K-68 manual
  spreadsheet/PDF/HTML review and live delivery verification limits; manual WCAG/PDF audits
  (K-61/K-40), live provider credentials (K-01/K-03/K-43/K-52), real-volume tuning and
  restore drills remain outstanding.

- Feature pass 79 (2027-01-01) delivered controlled duplicate student detection and record
  merging (K-69 recorded): migration `2027_01_01_175633_add_merge_tracking_to_students_and_create_student_merges_table.php` adds
  nullable indexed `students.merged_into_student_id` (self FK `nullOnDelete` outside SQLite)
  and creates `student_merges` (school, unique source, target, JSON snapshots/moved
  fields/record counts/conflicts, reason, merger, timestamp; 42 migrations = 39 application
  + 3 framework, 103 tables). New `StudentMerge` model, `Student` merge helpers, and
  `StudentMergeService` (identity-signal candidate detection, no-write preview, transactional
  merge moving 23 related record groups with conflict preservation, profile blank-fill,
  guardian dedupe/flags, portal move or suspension, snapshots/merge log/audit
  `student.merged`, soft-deleted source with merge pointer). New routes
  `GET /students/duplicates`, `GET /students/duplicates/preview`, `POST /students/merge`
  under `students.view` + new `students.merge` permission (91 permissions, 17 roles
  unchanged; granted to `registrar` plus wildcard admins); views `students/duplicates` and
  `students/merge-preview`; students index duplicate-review link; merged-source redirect,
  target merge history, read-only archived profile UI, and merged-row exclusion from
  roster/default/duplicate queries. New `StudentDuplicateMergeTest` **4 tests / 124
  assertions**; full local suite **456 tests / 14644 assertions** across 81 classes; 425
  routes (367 web + 55 API v1 + 2 callbacks + 1 CSP report), 166 Blade views, 82 controllers,
  89 models, 43 factories, 10 schedules; no API v1/OpenAPI/SDK/dependency/config/env/JS
  change. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and
  `git diff --check` clean; local MariaDB migration applied and `AccessControlSeeder`
  re-seeded; pass 78 CI run `53175980168` on `023165f` passed all four jobs; pass 79 code
  commit `d56a98b` / docs commit `5cb20c7` CI run `53184144071` on `5cb20c7` passed all
  four jobs including MariaDB 10.11. Limits: duplicate detection/merge and archived-profile
  UI are automated-test-verified only (K-69); manual PDF visual review for passes 73-78 and
  a manual multi-tab/browser merge drill for pass 79 remain outstanding; manual WCAG/PDF
  audits (K-61/K-40), live provider credentials (K-01/K-03/K-43/K-52), real-volume tuning
  and restore drills remain outstanding.

- Feature pass 80 (2027-01-01) delivered student Excel/XLSX import support (K-70 recorded):
  new dependency-free `App\Services\XlsxReaderService` parses `.xlsx` packages with PHP
  `ZipArchive`/DOM/XML (first worksheet via workbook relationships with `sheet1.xml`
  fallback, shared/inline/formula cached strings, sparse cell references, 10,000-row/256-
  column caps, `DOCTYPE`/invalid-index rejection, built-in/custom date formats and
  1900/1904 date systems) with no new Composer dependency. `StudentImportService` injects
  the reader; `normalizeUploadContents()` returns normalized CSV plus `source_format`,
  stored in wizard temporary state, and reuses the existing mapping/preview/validation/
  error-report/confirm/guardian/enrollment/registration-number pipeline.
  `StudentImportController` and legacy `StudentController@import` accept CSV/TXT/XLSX,
  show Excel/CSV-specific messages and audit `Imported N student(s) from Excel|CSV` with
  `source_format`; `GET /students/import/template?format=xlsx` returns
  `students-import-template.xlsx` (Excel MIME) with the same `TEMPLATE_HEADERS`/
  `TEMPLATE_EXAMPLE` via `XlsxWriterService`, while CSV remains the default. `config/uploads.php`
  `student_csv` extensions are `csv`, `txt`, `xlsx` (4 MB unchanged); the import wizard
  accepts `.xlsx`, links both templates and uses format-neutral copy, and the students index
  button reads `Import CSV/Excel`. New `XlsxStudentImportTest` **3 tests / 79 assertions**;
  `StudentImportWizardTest` **5 tests / 113 assertions** (updated copy assertions); full
  local suite **459 tests / 14723 assertions** across 82 classes; 425 routes (367 web + 55
  API v1 + 2 callbacks + 1 CSP report), 42 migrations (39 application + 3 framework), 103
  tables, 89 models, 43 factories, 166 Blade views, 82 controllers, 91 permissions, 17
  roles and 10 schedules unchanged; no route/schema/model/factory/permission/role/API
  v1/OpenAPI/SDK/dependency/env/JS change. `vendor/bin/pint --dirty --format agent`,
  `view:cache`/`view:clear` and `git diff --check` clean; pass 80 code commit `0b05409` /
  docs commit `76f2061` CI run `53227910767` on `76f2061` passed all four jobs including
  MariaDB 10.11. Limits:
  XLSX parsing/template are reader/structural-test verified only (K-70); manual
  Excel/LibreOffice/Google Sheets review remains outstanding; manual WCAG/PDF audits
  (K-61/K-40), live provider credentials (K-01/K-03/K-43/K-52), real-volume tuning and
  restore drills remain outstanding.

- Feature pass 81 (2027-01-02) delivered dedicated parent/guardian management (K-71 recorded):
  new `App\Services\GuardianManagementService` centralizes guardian contact normalization
  and combined phone/alternate-phone/preferred-channel validation (blank alternate phone
  becomes null), create/update with global phone uniqueness (creation refuses duplicate
  phones and directs staff to search the guardian directory; phone changes reset
  verification), primary/emergency student link/unlink handling, idempotent verify/unverify
  and transactional idempotent parent portal account provisioning, auditing
  `guardian.created`, `guardian.updated`, `guardian.phone_verified`,
  `guardian.phone_unverified`, `guardian.account_created`, `guardian.linked` and
  `guardian.unlinked`. New `App\Http\Controllers\GuardianController` and 11 web routes under
  `guardians.*`: directory/profile under `guardians.view`; create/update/verify/unverify/
  account/link/unlink under `guardians.manage`, preserving existing `students.guardians.*`
  routes/contracts. Visibility is scoped through `student_guardians` links to students in
  the active school (including soft-deleted/merged history) while `guardians` remains
  globally shared without `school_id`; archived/merged links are review-only and portal
  account creation is blocked unless a current active student link exists. New views
  `guardians/{index,create,edit,show}`, sidebar `Guardians` link under `guardians.view` and
  students-index directory link. New `GuardianManagementTest` **8 tests / 341 assertions**;
  updated `AccessibilityTest` 18/2286, `ResponsiveTablesTest` 4/328, `SecurityHeadersTest`
  13/513 and `OnboardingAndEmptyStatesTest` 4/284; full local suite **467 tests / 15148
  assertions** across 83 classes; 436 routes (378 web + 55 API v1 + 2 callbacks + 1 CSP
  report), 42 migrations (39 application + 3 framework), 103 tables, 89 models, 43
  factories, 170 Blade views, 83 controllers, 91 permissions, 17 roles and 10 schedules; no
  schema/model/factory/permission/role/API v1/OpenAPI/SDK/dependency/env/JS change.
  `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check`
  clean; pass 81 code commit `64839d8` / docs commit `7be3a87` CI run `53233387260` on
  `7be3a87` passed all four jobs including MariaDB 10.11. Limits: guardian UI is
  automated-test verified only (K-71);
  manual browser/screen-reader walkthrough remains outstanding; manual WCAG/PDF audits
  (K-61/K-40), live provider credentials (K-01/K-03/K-43/K-52), real-volume tuning and
  restore drills remain outstanding.

## 8. How to report a new issue

Add a row to the relevant table with an ID (`K-42`, …), severity, reproduction steps,
current behaviour, expected behaviour and a proposed next step. Keep this file honest: if a
workaround is manual, say so.
