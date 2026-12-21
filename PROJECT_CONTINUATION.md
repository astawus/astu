# IEMS — Project Continuation Notes

Session hand-off for engineers picking this build up. Read this first, then
`MODULE_IMPLEMENTATION_STATUS.md` and `KNOWN_ISSUES.md`.

Last updated: 2026-12-21 (hardening pass 37 - read-only library API and portal loan listings)

## 1. Current state at a glance

| Item | State |
| --- | --- |
| Location | `C:\xampp\htdocs\iems` (git repository on `main`, GitHub SHA-256 object format; `origin` = `https://github.com/astawus/astu.git`; synced with `origin/main`) |
| Framework | Laravel 13.46, PHP 8.3.37 |
| Database | MariaDB 10.11.19 via XAMPP, database `iems` (seeded); tests use SQLite in-memory |
| Test suite | **256 passed, 5794 assertions** across 45 classes (`php artisan test --compact`, ~270 s) |
| Routes | 339 non-vendor routes: 283 web + 53 REST API v1 (`/api/v1`) + 2 provider callbacks (`/sms/callback/{provider}`, `/payments/callback/{provider}`) + 1 CSP report endpoint (`POST /security/csp-report`); scheduled commands `db:backup` 01:30 (encrypted dumps), `backup:files` 01:45, `audit:prune` 02:15, `payments:reconcile` hourly at :15, `sms:dispatch-scheduled` every minute, `sanctum:prune-expired --hours=24` 02:30 |
| Schema | 23 migrations (20 app + 3 framework), 91 tables; pass 37 made no migration changes; pass 36 added `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables` (`library_titles.max_renews`; `library_loans.renewal_count`, `last_renewed_at`, `lost_at`, `lost_by`; verified on SQLite fresh/rollback/re-apply because local MariaDB was not running); pass 35, pass 34, pass 33, pass 32 and pass 31 made no migration changes; pass 30 made no migration changes; pass 29 made no migration changes; pass 28 made no migration changes; pass 27 added `2026_12_19_184145_add_query_path_indexes` (nine composite query-path indexes and redundant FK-index cleanup, applied/rolled back/re-applied on local MariaDB); pass 16 added `2026_12_17_194719_add_two_factor_columns_to_users_table` (4 users columns, applied on local MariaDB); pass 15 added `2026_12_17_183308_create_library_catalogue_and_lending_tables` (`library_titles`, `library_copies`, `library_loans`, applied on local MariaDB); pass 14 added `2026_12_17_170423_create_timetable_substitutions_table` and `2026_12_17_170424_create_exam_invigilations_table` (applied on local MariaDB); pass 10 added `2026_12_16_184235_create_staff_attendance_lock_and_corrections_tables`; pass 9 added `2026_12_16_181638_add_scheduling_to_sms_campaigns_table`; pass 8 added `2026_12_16_180000_create_sms_campaigns_table`; pass 7 added Sanctum `2026_12_16_165914_create_personal_access_tokens_table` and `2026_12_16_170000_extend_payment_webhooks_for_callbacks` |
| Permissions / roles | 86 permissions, 17 roles (pass 37, pass 36, pass 35, pass 34, pass 33, pass 32, pass 31, pass 30, pass 29, pass 28, pass 27, pass 26, pass 25, pass 24, pass 23, pass 22, pass 21 and pass 20 made no permission or role changes; pass 19 made no permission or role changes; pass 18 made no permission or role changes; pass 17 added `audit.export`, granted to `multi_school_admin`, `principal` and `ict_admin`; `school_admin`/`super_admin` via wildcard; pass 16 unchanged; pass 15 added `library.catalogue.manage` and `library.loans.manage`, granted to `librarian`; `school_admin` via wildcard; pass 14 added `timetable.substitutions` and `exams.invigilation`; pass 11 added grants only: `finance_officer` gains `finance.configure`, `principal` gains `messages.oversight`) |
| Documentation | 18 required root docs + `README.md` + this file (all synced to 2026-12-21 hardening pass 37) |
| Dependencies | Laravel 13.46, `laravel/sanctum` 4.5.0 (approved in pass 7), `barryvdh/laravel-dompdf` 3.1.2; no npm/Vite |
| Formatter | `vendor/bin/pint --format agent` run on the changed code |
| Public URL | `http://localhost/iems/public` (`APP_URL` in `.env`) |
| Storage link | `public/storage` created (`php artisan storage:link`) |
| `.env.example` | Updated to IEMS defaults (MariaDB, local URL, database queue/cache/session), email honesty note, database + files backup/off-site variables, `AUDIT_RETENTION_DAYS` (pass 17), `AUDIT_EXPORT_MAX_ROWS` (pass 30), commented optional `UPLOAD_SCANNER_COMMAND`/`UPLOAD_SCANNER_TIMEOUT` (pass 18), `BACKUP_DB_ENCRYPT=true` and shared `BACKUP_ENCRYPTION_KEY` notes (pass 20), `IEMSENC2` authenticated-format notes (pass 21), and a pass 7 note that SMS/payment credentials live per school in encrypted integrations (not in `.env`) and Sanctum bearer tokens need no per-provider env (pass 35 adds `SANCTUM_TOKEN_EXPIRATION` below); pass 31 archive limits live in `config/uploads.php` (`limits`) with no new env variables; pass 32 CSP report settings live in `config/security.php` with no new env variables; pass 33 adds `BACKUP_OFFSITE_DATABASE_PATH` (default `backups/database`) for `db:backup` off-site uploads; pass 34 adds commented optional `CSP_REPORT_ONLY` and `TRUSTED_PROXIES` browser security/proxy settings; pass 35 adds `SANCTUM_TOKEN_EXPIRATION` (default 43200 minutes = 30 days; 0 disables API token expiry); pass 36 changes no env variables; pass 37 adds no env variables |
| Backups | `db:backup` (MariaDB `mysqldump` / SQLite `VACUUM INTO` to a temp dump, encrypted by default into `.sql.enc`/`.sqlite.enc` with authenticated `IEMSENC2` AES-256-GCM frames and `.sha256` sidecars, daily 01:30, retention, audit; `--no-encrypt`/`BACKUP_DB_ENCRYPT=false` opts out) and `backup:files` (`IEMSENC2` authenticated encrypted/checksummed archive of `storage/app/private`, `storage/app/public`, `.env`, daily 01:45, retention, optional off-site disk, audit; pass 33 adds optional off-site upload of database dumps and sidecars with `--no-offsite` and `system.backup_uploaded`/`system.backup_offsite_failed` audits), plus decrypt/authenticate-aware `backup:verify`, `backup:decrypt FILE --output=FILE [--force]`, `backup:restore-files` and platform-only Backups screen (`backups.manage`) showing database/files encryption state. Legacy `IEMSENC1` AES-256-CBC archives remain readable but are unauthenticated; key loss and manual restore remain limits (K-60), and a real remote off-site bucket remains unverified (K-43) |
| CI | `.github/workflows/ci.yml` (pass 8; replaced `tests.yml`): PHP 8.3 `tests` (SQLite suite), `lint` (Pint `--test`) and `static` (Composer validate, `php -l`, route/view cache) jobs; passing on GitHub (`astawus/astu`), latest verified run `50715632889` (pass 37, commit `46cdf46`, tests 256/5794); previous run `50712169627` (pass 36, commit `f059ec4`, tests 254/5618); previous run `50658525786` (pass 35, commit `3f2fbd6`, tests 251/5521); previous run `50650219102` (pass 34, commit `f881fd9`, tests 248/5510); previous run `50648276792` (pass 33, commit `45e8445`, tests 246/5479); previous run `50603673797` (pass 32, commit `cad488c`, tests 243/5448); previous run `50601597981` (pass 31, commit `8538545`, tests 239/5381; feature commit `0692b35`); previous run `50599589835` (pass 30, commit `e6ec4bb`, tests 237/5347); previous run `50597947869` (pass 29, commit `b17801a`, tests 235/5291); previous run `50528731122` (pass 28, commit `2e67039`, tests 230/5224); previous run `50525991296` (pass 27, commit `465c687`, tests 221/5157); previous run `50514210327` (pass 26, commit `eaae8c4`, tests 220/5139); previous run `50504858075` (pass 25, commit `516507f`, tests 213/5089); previous run `50502133691` (pass 24, commit `18ee075`, tests 211/4246); previous run `50446205929` (pass 23, commit `b4a4993`, tests 208/4102); previous run `50444043883` (pass 22, commit `5744c0e`, tests 201/3743); previous run `50441764310` (pass 21, commit `8865489`, tests 199/3501); previous run `50440431297` (pass 20, commit `a653a02`, tests 198/3492); previous run `50386256365` (pass 19, commit `e628589`, tests 189/3356) and post-pass 19 fix run `50389841652` (commit `816adb1`, tests 194/3411) passed; uses `actions/checkout@v7` (SHA-256 repo support), `actions/cache@v5` and tracked `tests/Unit/.gitkeep`; K-44 closed |
| Email | School-scoped template + `SendEmailJob` + `email_logs` with honest statuses; default `log` mailer records `unconfigured`, real SMTP credentials are not configured (K-43 deferred) |
| In-app notifications | Framework `notifications` database inbox via `NotificationService` + 4 notification classes (absences, published announcements, verified/rejected payments); `/notifications` for any authenticated user (unread badge, filter, read/read-all, ownership checks, safe internal links); local in-app only, no external delivery claim (pass 12, F-26/K-09 closed) |
| Student CSV import | `students.import`-guarded wizard (F-28, pass 13): upload/template, header alias auto-mapping, column mapping, no-write dry-run preview with row validation and section capacity, CSV error report, preview-gated transactional confirm with guardian linking and `student.imported` audit; private per-school/per-user token storage with 24-hour pruning; legacy `POST /students/import` delegates to the same service |
| Timetable substitutions & invigilation | `TimetableSubstitution` + `timetable_substitutions` and `TimetableSubstitutionController` (`timetable.substitutions.index` under `timetable.view`; `store`/`assign`/`destroy` under `timetable.substitutions`) with date/section filters, pending/assigned requests, weekday/academic-year checks, substitute conflict checks (absent teacher, inactive/cross-school, regular timetable overlap, same-date substitution conflict), tenant 404s and audits; `ExamInvigilation` + `exam_invigilations` and `ExamInvigilationController` (`exams.invigilation.index` under `exams.view`; `store`/`destroy` under `exams.invigilation`) with lead/invigilator/reliever roles, same-school active teachers/classrooms, single-lead and duplicate-teacher rejection, same-date cross-exam warnings, tenant/ wrong-exam 404s and audits (F-29, pass 14) |
| Physical library | `LibraryTitle`, `LibraryCopy`, `LibraryLoan` (`library_titles`, `library_copies`, `library_loans`); catalogue and staff management under `library.catalogue.manage` (`/library`, `/library/manage`, title/copy CRUD, configurable `loan_days`/`max_renews` (0-10, default 2)/`fine_per_day`, generated school-prefixed barcodes `LIB-{CODE}-00001`, deletion guards); labels (`GET /library/copies/{copy}/label`) with dependency-free pure-PHP Code 128B barcode and QR (`IEMS:CP:{copyId}`) SVG output plus pass 36 DomPDF A4 label sheets (`GET /library/labels`, all copies or one `title_id`, empty/cross-school 404); circulation under `library.loans.manage` (`/library/circulation`, barcode/QR issue to active same-school students, one active loan per title per student, locked copies, overdue display, idempotent returns, pass 36 renewals `POST /library/loans/{loan}/renew` while active/non-overdue and `renewal_count < max_renews` extending `due_date` by `loan_days`, late fine `days_late * fine_per_day` creating an unpaid `library_fine` invoice through `FinanceService::nextInvoiceNumber`); pass 36 manual copy status lifecycle (`POST /library/copies/{copy}/status` for `available|lost|damaged|withdrawn`; direct `on_loan` rejected; return required before damaged/withdrawn; marking an on-loan copy lost closes the loan as `lost` with `lost_at`/`lost_by` and invoices only overdue days, no replacement fee; lost copies restorable to `available`); pass 37 read-only API v1 title/copy catalogue (`GET /api/v1/library/titles`, `/titles/{title}` under `lms.view`; `q`, `category`, `available_only`, counts) and loan circulation (`GET /api/v1/library/loans`, `/loans/{loan}` under `library.loans.manage`; `status`, `student_id`, `overdue`, `q`; computed overdue/estimated-fine/renew fields and read-only linked fine invoice) plus student/linked-child portal loan listings (`GET /api/v1/portal/student/library-loans`, `/portal/parent/children/{student}/library-loans`); tenant 404s and audits (`library.title_created`, `library.title_deleted`, `library.copy_added`, `library.copy_deleted`, `library.loan_issued`, `library.loan_returned`, `library.loan_renewed`, `library.copy_status_changed`, `library.loan_marked_lost`, `library.fine_invoiced`) (F-30, pass 15, pass 36, pass 37) |
| Two-factor authentication | `Totp` (RFC 6238 SHA-1, 6 digits, 30 s, ±1 step, base32, provisioning URI) + `TwoFactorService` (encrypted secret/recovery codes, 8 bcrypt-hashed single-use recovery codes, replay protection via `two_factor_last_timestep`); `EnsureTwoFactorEnrollment` redirects privileged roles without 2FA to `GET /profile/two-factor`; web challenge `GET/POST /two-factor/challenge` before session login; profile setup/confirm/disable routes; admin reset `POST /users/{user}/reset-two-factor` (`users.manage`, tenant/self/platform-admin guards); API login requires `two_factor_code`, rejects unenrolled privileged users (403) and throttles failures (422); audits (F-34, pass 16). Pass 28: disabling own non-privileged 2FA revokes API tokens while keeping browser sessions, and admin 2FA reset revokes target sessions/remember token/API tokens. Pass 29: `POST /profile/two-factor/recovery-codes` regenerates 8 recovery codes after confirming current password plus valid TOTP/remaining recovery code (5 failures/60 s per user+IP), invalidates old codes, preserves the TOTP secret, flashes new codes once and audits (`TwoFactorAuthenticationTest` 19/326) |
| Credential/session lifecycle | Pass 28 `CredentialRevocationService::revokeAll(User $user, ?string $exceptSessionId = null)` transactionally deletes the target's stored database sessions (optionally keeping the current id), revokes all Sanctum tokens and rotates `remember_token`; `revokeTokens()` revokes only API tokens. Wired into admin password reset, admin 2FA reset, status suspension toggle and update-to-suspended (self-suspension refused with 422); profile password change regenerates the current session and revokes other sessions/tokens; own 2FA disable revokes tokens only. `EnsurePasswordIsCurrent` allows `logout` while a password change is pending; audits/flash report revoked counts (`CredentialRevocationTest` 9/67) |
| Audit export & retention | `GET /audit/export` (`audit.export`, `throttle:exports` 10/min) streams a filtered UTF-8 CSV (same action/user/date/search filters, tenant-scoped, platform admin all schools, formula-injection prefixes neutralised); pass 30 caps rows via `AUDIT_EXPORT_MAX_ROWS` (default 10000, floor 1), accepts `limit` (`1..cap`) and `after_id`, returns `X-IEMS-Export-Limit`/`X-IEMS-Export-Truncated`/`X-IEMS-Export-Next-After-Id` headers and records `limit`/`after_id`/`truncated`/`next_after_id` in `audit.exported`; `config/audit.php` (`AUDIT_RETENTION_DAYS`, default 365, minimum 30) + `php artisan audit:prune` (daily 02:15, `--dry-run`, `--days=`, `--force`, chunked deletion, audits `system.audit_pruned`); audit screen Export CSV button, cap/paging hint and retention note (F-36, pass 17, pass 30; `AuditLogExportAndRetentionTest` 8/117) |
| File upload safety | `config/uploads.php` profiles (`student_photo`, `school_logo`, `library_material`, `lesson_material`, `assignment_attachment`, `assignment_submission`, `student_csv`) with extensions, max KB, disk and canonical MIME; `ValidUpload` + `UploadService` validate safe filenames, size, extension and content signatures (PDF, image `getimagesize` + 40M-pixel cap, OLE, ZIP/Office entry, MP4 `ftyp`, NUL-free UTF-8 CSV/TXT) and store UUID filenames; `UploadScanner` built-in EICAR/script-tag chunk scan + pass 31 decompressed ZIP/Office entry scanning (EICAR/script tags, blocked entry extensions, unsafe paths, nested archives, encrypted entries, `max_archive_entries`/`max_archive_uncompressed_kb` limits) + optional fail-closed `UPLOAD_SCANNER_COMMAND`; blocked scans audit `security.upload_blocked`; wired into student photo/CSV, school logo and LMS library/lesson/assignment/submission uploads (F-38, pass 18, pass 31; `FileUploadSafetyTest` 8/121) |
| Browser security headers / CSP | Global `SecurityHeaders` middleware (plus exception responder) emits per-request nonce CSP (`script-src 'self' 'nonce-...'`, no script `unsafe-inline`/`unsafe-eval`; `style-src 'self'`, no `unsafe-inline`; `default-src 'self'`; `object-src 'none'`; `frame-ancestors 'none'`; `base-uri`/`form-action` `'self'`; `img-src 'self' data:`), `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `X-Permitted-Cross-Domain-Policies`, HTTPS-only HSTS; inline Blade handlers moved to `data-*` attributes handled by external `public/assets/app.js`; inline scripts use `nonce="@cspNonce"`; inline styles in CSP-covered views moved to `public/assets/app.css` classes in pass 22; pass 32 adds `report-uri`/`report-to`/`Reporting-Endpoints` and the throttled, sanitised, log-only `POST /security/csp-report` collector (daily `csp` channel); pass 34 adds `CSP_REPORT_ONLY` report-only header rollout and `TRUSTED_PROXIES` (`config/trustedproxy.php`) proxy-aware HTTPS/HSTS detection; limitations K-59 (F-39, pass 19, pass 32, pass 34; `SecurityHeadersTest` 13/427) |
| Accessibility / keyboard navigation | Pass 23 baseline + pass 24 follow-up + pass 25 non-GET labels (F-46): skip link + focusable `<main id="main-content" tabindex="-1">` in all HTML layouts; labelled sidebar/public navigation landmarks; `aria-current="page"` on 46 active sidebar links; labelled account menu/notification/toggle; mobile sidebar `aria-controls`/`aria-expanded` synced by `app.js`, pass 24 opens as modal dialog (`role="dialog"`/`aria-modal="true"`) with focus moved inside, Tab/Shift+Tab focus trap and focus restoration on Escape/toggle/overlay close; decorative icons `aria-hidden` (868 static + dynamic); `scope="col"` on 524 table headers; accessible name on icon-only library copy delete; label on public verify input; flash/validation `role="status"`/`role="alert"` + `aria-atomic`; heading-order fixes; skip-link, `:focus-visible` and `prefers-reduced-motion` CSS in `app.css`; pass 24 adds explicit `aria-label` names to all 87 GET filter controls (40 views), chart `role="img"`/names/`aria-describedby` data tables (`monthChartData`, `dailyBreakdown`) and a static canvas guard; pass 25 adds `aria-label` names to 439 previously unlabelled non-GET form controls across 45 views; pass 36 adds accessible labels for the new library renew/status/label controls; tested in `AccessibilityTest` 12/1352; remaining WCAG/contrast/manual-screen-reader/PDF limits in K-61 |
| Query efficiency | Pass 26 (F-44 partial): `ResultService` grouped `averagesForStudents()`/`attendanceRatesForStudents()` aggregates with year/term filters and explicit tenant-scoped exam/session filters; analytics risk scoring and promotion review/bulk approval use batched aggregates with eager-loaded sections/promotions/grade levels; `Student::primaryGuardian()` reuses eager-loaded guardians; all four school CSV exports stream in 500-row `lazy`/`lazyByIdDesc` chunks; `QueryEfficiencyTest` 4/25, `ExamResultsTest` 4/41, `PromotionTest` 4/28. Pass 27 adds nine composite query-path indexes (`2026_12_19_184145_add_query_path_indexes.php`) for enrolment/exam/result, attendance, invoice, payment and audit filters, MariaDB redundant FK-index cleanup and rollback support; `QueryIndexCoverageTest` 1/18; remaining real-volume `EXPLAIN`/workload tuning, caching and queue monitoring F-41/F-44/F-45 |
| REST API | `/api/v1` with Sanctum bearer tokens (login/logout/logout-all/token list/revoke), 15 API Resources (12 before pass 37), permission middleware, `api` 60/min + `api-auth` 5/min limiters, 2FA login enforcement (`two_factor_code`, `api-two-factor:` throttle), school context + `X-School-Id` for platform admins, portal endpoints, pending-only payment recording/initiation. Pass 35: `SANCTUM_TOKEN_EXPIRATION` (default 43200 minutes = 30 days; 0 disables) sets `sanctum.expiration`; login issues `api`-ability tokens with explicit `expires_at` returned in login JSON and shown by the token list; the authenticated group applies `abilities:api` (`CheckAbilities` aliased as `abilities` in `bootstrap/app.php`) so tokens missing `api` get 403 and expired tokens 401 while role/tenant checks still apply; `sanctum:prune-expired --hours=24` runs daily at 02:30 (`ApiV1Test` 16/161). Pass 37 adds read-only library catalogue/circulation endpoints (`LibraryTitleResource`, `LibraryCopyResource`, `LibraryLoanResource`) and student/linked-child portal loan listings. |
| Integrations | Per-school `integrations.mode` supports `test`, `sandbox`, `live`; SMS sandbox driver (`sandbox_accepted`) + signed delivery receipts (`SmsWebhookService`) + bulk SMS campaign composer/audience filters/draft/schedule/dispatch/status history (`sms.campaigns` permission, `SendSmsCampaignJob` chunked `sendBulk`) + per-school campaign switch/max-recipients/daily-limit controls (`SmsCampaignLimits`, Settings `settings.manage`) + every-minute `sms:dispatch-scheduled` with honest deferral/failure handling; payment gateway contract/manager/live HTTP/sandbox drivers + pending-only portal web and API initiation + signed callbacks with quarantine/idempotency (`PaymentWebhookService`) + `payments:reconcile` flag-only job; staff attendance register lock/correction workflow (`staff.attendance.lock/correct/approve`); local commands `sandbox:configure`, `sms:simulate-delivery`, `sms:simulate-bulk`, `payments:simulate-callback` and fixtures in `database/fixtures/`. Live provider credentials/official wire specs still blocked |
| Deferred | K-43 (live SMTP/off-site verification) deferred until credentials exist; live Ethio telecom/merchant credentials pending authorization (K-44 GitHub CI closed — passing on `astawus/astu`); K-61 remaining accessibility limits (manual WCAG audit/contrast and PDF accessibility) |

## 2. How to run

```powershell
# 1. Start MariaDB if it is not running (keep the terminal open)
C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini --standalone

# 2. Serve the app (or use Apache at http://localhost/iems/public)
C:\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=8000

# 3. Queue worker (required for SMS and email jobs)
C:\xampp\php\php.exe artisan queue:work --sleep=3 --tries=1 --timeout=60
```

Sign in as `admin` / `Admin@12345` (forced password change on first login).

Useful checks:

```powershell
php artisan test --compact
php artisan route:list --except-vendor
php artisan route:list --path=api --except-vendor
php artisan schedule:list
php artisan view:cache
php artisan optimize:clear
php artisan sandbox:configure --help
php artisan sms:simulate-delivery --help
php artisan sms:dispatch-scheduled --help
php artisan payments:simulate-callback --help
php artisan payments:reconcile --help
```

## 3. Environment gotchas

- **Slow DDL**: this XAMPP MariaDB takes seconds per DDL statement; a full migrate or
  `migrate:fresh` can take several minutes. Do not interrupt it and do not run
  `migrate:fresh` casually. Tests use SQLite in-memory (~55-75 s for the full suite).
- **MariaDB is not auto-started** in this environment. Start `mysqld.exe` manually.
- **PowerShell quoting**: avoid `php -r "..."` with nested quotes; write a temp PHP script
  under `C:\Users\OWNER\AppData\Local\Temp\opencode` instead.
- **Pint**: run `vendor/bin/pint --format agent` (whole project) or pass explicit file
  paths; the project is now a git repository (`origin` on GitHub), so `--dirty` also works
  when there are uncommitted changes.
- **Blade pitfall**: `@section('subtitle', '... {{ $x }} ...')` breaks compilation. Use
  concatenation (`'text '.$x`) or block `@section ... @endsection`.
- **UTF-8**: a few earlier files had corrupted byte sequences; they are clean now. Keep
  source files UTF-8 without BOM.
- **`.env` is not in git**: contains `APP_KEY`; do not rotate it without re-entering
  integrations (their config is encrypted with it).
- **`ResolveTenant` ordering**: it is prepended before `SubstituteBindings` in
  `bootstrap/app.php`; keep that ordering so implicit route bindings remain tenant-scoped.

## 4. Architecture cheat sheet

| Concern | Implementation |
| --- | --- |
| Tenant scoping | `App\Support\TenantContext` singleton resolved by `ResolveTenant` middleware (ordered before `SubstituteBindings`); applied by `BelongsToSchool` global scope and `Controller::ensureTenant()` |
| Platform context | `GET /platform/context/{school?}` stores `active_school_id` in session; platform admins unscoped when absent |
| Auth | Web session auth (`MustChangePassword` enforced by `EnsurePasswordIsCurrent` middleware, then `EnsureTwoFactorEnrollment` redirects privileged roles without confirmed TOTP to `/profile/two-factor`; web login throttled 5 attempts / 60 s keyed by login + IP; enabled 2FA adds the throttled `/two-factor/challenge` step before session login); REST API v1 uses Sanctum bearer tokens (`auth:sanctum`, `abilities:api` from pass 35, 30-day default expiry via `SANCTUM_TOKEN_EXPIRATION`) with `ResolveTenant` API-aware JSON errors and `X-School-Id` for platform admins, requires `two_factor_code` for 2FA-enabled accounts and refuses unenrolled privileged accounts (403); named limiters in `AppServiceProvider`: web `exports` 10/min, `analytics` 20/min, `reports` 30/min; API `api` 60/min, `api-auth` 5/min per login + IP; 2FA challenge/API verification throttled 5 attempts / 60 s per user + IP |
| RBAC | `roles` / `permissions` / `permission_role` / `user_roles`; `User::hasPermission()`; `Gate::before` in `AppServiceProvider`; school roles stripped of `platform.*` in `AccessControlSeeder` |
| Audit | `Controller::audit($action, $model, $description)` writes `audit_logs` |
| Attendance → SMS | `AttendanceController@store` → `AttendanceAlertService::queueForSession()` → `NotificationOutbox` (idempotent) + `SendSmsJob` → `SmsManager::providerFor()` (live preferred, sandbox fallback) → adapter; no provider = `pending_configuration`; sandbox = `sandbox_accepted` (no network) |
| SMS callbacks | `POST /sms/callback/{provider}` (outside web/api middleware) → `Api\WebhookController@sms` → `SmsWebhookService`: resolve integration (slug incl. `sandbox:` + school hints), verify HMAC `X-IEMS-Signature` over raw body with `webhook_secret`, parse + match outbox `provider_message_id` within school, `accepted`/`sandbox_accepted → delivered` + `delivered_at` + audit `sms.delivery_confirmed`; duplicates `duplicate` (200 no-op), failed/pending/unknown `ignored` (200 no status change); every attempt logged inbound to `sms_logs` |
| Bulk SMS campaigns | `SmsCampaignController` (`/sms/campaigns`, `sms.view` list/detail, `sms.campaigns` create/preview/store/dispatch/destroy); `SmsAudienceResolver` (tenant-scoped parents/teachers/staff/students, filters grade/section/guardian_scope/verified/student_status/staff_status, phone normalization/dedupe/counters); `SmsSegmentCalculator` (GSM-7/UCS-2); `SmsCampaignLimits` (per-school `sms_campaigns_enabled` default true, `sms_campaign_max_recipients` default 2000, `sms_campaign_daily_limit` default 5000 UTC-day `sms.campaign` outbox count; editable in Settings school form with `settings.manage`); `SmsCampaignService` + `SendSmsCampaignJob` (draft/scheduled/queued/processing/dispatched/failed; `scheduled_at`, `failure_reason`; early dispatch/cancel; outbox `sms.campaign` idempotent rows, chunks of 50 via `sendBulk`, sandbox `sandbox_accepted`, no provider `pending_configuration`, `dispatched` only if ≥1 accepted else `failed`) |
| Scheduled SMS campaigns | `SmsDispatchScheduledCommand` (`sms:dispatch-scheduled --school= --limit=50`), every minute with `withoutOverlapping()`; selects due `scheduled` campaigns, re-resolves filters, enforces limits; `disabled`/`daily_limit` leave the campaign `scheduled` for the next run, permanent blockers (no recipients, per-campaign limit) mark it `failed` with audited `failure_reason`; queued campaigns dispatch `SendSmsCampaignJob` |
| Payment sandbox/callbacks | `PaymentGateway` contract, `HandlesPaymentCallbacks`, `HttpPaymentGateway` (configurable `base_url`/`initiate_path`/`verify_path`, never verifies), `SandboxPaymentGateway` (`sandbox_initiated`, `SBX-...`, no network, `reconcile` → `sandbox_no_ledger`), `PaymentManager` (online providers `telebirr`, `cbe_birr`, `ebirr_kafi`, `ebirr_coopay`; live needs `base_url`+`api_key`+`merchant_id`+`webhook_secret`; sandbox needs `webhook_secret`), `PaymentService::initiateOnlinePayment` (used by both portal web routes via `PortalOnlinePaymentRequest` and API portal endpoints; creates only pending payment, audit `finance.payment_initiated`), `PaymentWebhookService` at `POST /payments/callback/{provider}` (persists `payment_webhooks` with `signature_valid`, invalid signature 400, unique `(provider, provider_transaction_id)` dedupe, normalizes status, matches pending payment by tx id/reference with amount/currency/invoice/reference checks and leaves it pending, quarantines mismatches/failed/pending/unsupported/invalid JSON with `processed=false`/`error`/HTTP 202; audit `finance.webhook_matched_pending_verification` / `finance.webhook_quarantined`; never verifies/rejects) |
| Reconciliation | `ReconcilePaymentsCommand` (`payments:reconcile --school= --minutes=15 --dry-run`), scheduled hourly at :15 with `withoutOverlapping()`; inspects stale pending online payments, calls adapter `reconcile()`, only audits `finance.reconciliation_flagged`; never changes payment status |
| Sandbox commands | `SandboxConfigureCommand` (`sandbox:configure --school= --type=both` or `sms` or `payment` with `--payment-provider= --force`, generates/rotates `webhook_secret`, audits `sandbox.configured`, refuses overwriting enabled live integration without `--force`); `SmsSimulateDeliveryCommand` (`sms:simulate-delivery`), `SmsSimulateBulkCommand` (`sms:simulate-bulk`, refuses when live SMS integration enabled), `PaymentsSimulateCallbackCommand` (`payments:simulate-callback`); fixtures in `database/fixtures/`; shared `InteractsWithSandbox` trait |
| Email | `EmailNotifier::queue/queueTemplate()` renders school-scoped `notification_templates` (`channel=email`) and dispatches `SendEmailJob` → `EmailManager::unconfiguredReason()`/`configured()`/`send()` via `SchoolNotificationMail`; `EmailLog` statuses `queued/sending/sent/failed/unconfigured`; Settings test email + recent log |
| Attendance suppression | School setting `attendance_absence_alert` (default on); approved correction to non-absent cancels queued rows |
| Staff HR | `StaffController` directory + staff attendance register upsert (`staff.manage`, aborts 423 on locked dates) + date locking (`POST /staff/attendance/lock`, `staff.attendance.lock`, audit `staff.attendance_locked`) + correction requests on locked dates (`staff.attendance.correct`, note `staff.attendance_correction_requested`) + approve/reject review (`staff.attendance.approve`, note `staff.attendance_correction_reviewed`, transactional apply, 422 re-review, tenant 404) + `staff.leave.*` (request/review); approving leave auto-marks `on_leave` attendance across unlocked dates in a transaction (skips locked dates and reports the skipped count); `staff.view` read, `staff.manage` register/leave mutate, `staff.attendance.*` lock/correction permissions (`StaffAttendanceLock`, `StaffAttendanceCorrection`) |
| Results | `ResultService` (published marks only), `ItemAnalysisService` |
| Finance | `FinanceService` (numbering, bulk `generateInvoices()`, payments, shared `verifyPayment`/`rejectPayment`/`releasePaymentReference` used by web `Finance\PaymentController` and `Api\FinanceController`), `Invoice::recalculate()` from verified payments only, verification requires `finance.verify`; invoice categories now `school_fees`, `lms`, `library_fine`, `other`; library late fines create unpaid `library_fine` invoices that remain pending manual finance verification |
| Physical library service | `LibraryService` issues/returns loans transactionally (locks copy, validates active same-school student and single active title loan, restores copy availability, computes late fine and creates unpaid `library_fine` invoice idempotently); `Code128Barcode` and `QrCode` generate barcode/QR SVG without external packages; `Library\CatalogueController` and `Library\CirculationController` enforce permissions/tenant scope and audit mutations |
| Payment reference integrity | `App\Rules\UniquePaymentReference` (staff `PaymentController@store` + `PortalPaymentRequest`) rejects reused `provider_transaction_id` per school + method; DB unique index `payments_school_method_reference_unique` on `(school_id, method, provider_transaction_id)`; verifiers can release a rejected payment's ID via `POST /finance/payments/{payment}/release-reference` (`finance.payments.release-reference`, audit `finance.payment_reference_released`) |
| LMS gate | `LmsAccessService::ensureFeeInvoice()` (default 500 ETB) + `requiresPayment()`; paid courses need a `paid` LMS invoice |
| Regression | `RegressionService`: ≥8 rows, OLS normal equations, singular-matrix guard, persists `predictive_models` + `predictions` |
| Analytics | `AnalyticsController` uses driver-aware `monthExpression()` for monthly grouping |
| Backups | `DatabaseBackupCommand` (`db:backup`), `FilesBackupCommand` (`backup:files`), `BackupVerifyCommand` (`backup:verify`), `RestoreFilesBackupCommand` (`backup:restore-files`), `BackupFileService` (`IEMSENC2` authenticated AES-256-GCM frames + legacy `IEMSENC1` decryption, SHA-256 sidecar, `withZip`), `Platform\BackupController` + `platform/backups/index.blade.php`; `config/backup.php`; schedules in `routes/console.php`; platform group + `can:backups.manage` |
| Student number format | `StudentNumberGenerator::formatError()/preview()`, stored in `schools.settings.student_number_format`, editable in Settings with live JS preview and locked once any number is issued (`student_number_seq > 0` or any student row incl. trashed) |
| Student CSV import wizard | `StudentImportController` (`students.import.form/template/analyze/preview/confirm/errors`, all behind `can:students.import`), `StudentImportService` (BOM-stripped CSV parsing, alias mapping, mapping duplicate/required validation, row validation incl. lengths/gender/date/grade/section/guardian/phone, capacity reservation, dry-run with 25-row sample, transactional import via `StudentAdmissionService`, temp state under `imports/{school}/{token}` private to the uploading user with 24h pruning and deletion after confirm, `student.imported` audit); legacy `StudentController@import` delegates to the service; view `students/import.blade.php`; index links to wizard |
| Refunds/scholarships | `Finance\RefundController`, `Finance\ScholarshipController`; refund decisions need `finance.refund`; pending/approved refunds reserve refundable balance; administrative records only, no ledger mutation |
| Discussions/certificates | `Lms\DiscussionController` (participants/managers, moderation), `Lms\CourseCertificateController` + `CourseCertificate` auto-issued on lesson completion; `/verify/{number}` checks `Certificate` then `CourseCertificate` |
| Indicators | `IndicatorController` (manual `school_id` scoping; `analytics.view` list, `indicators.manage` mutate) |
| Portals | `Portal\StudentPortalController`, `Portal\ParentPortalController`; ownership checks; shared `PortalPaymentRequest` (manual reference), `PortalOnlinePaymentRequest` (`amount` ≤ balance, `payer_phone?`), online initiation routes `portal.student.invoices.initiate` / `portal.parent.invoices.initiate` (pending-only via `PaymentService`), and view `portal/invoice.blade.php` showing gateway state/mode or unconfigured reason, finance payment instructions/contact card when configured, plus manual/online forms |
| Platform settings | `Platform\SettingsController` (`platform.settings.index/update`, platform group + `platform.settings.manage`); keys `platform_name`, `support_email`, `support_phone`, `maintenance_notice` in `system_settings` via `SystemSetting::put()/values()`; audit `platform.settings_updated`; layout uses stored `platform_name` in titles and renders a dismissible maintenance banner when `maintenance_notice` is set |
| Finance settings | `Finance\SettingsController` (`finance.settings.index/update`, `finance.configure`); per-school `payment_instructions` + `payment_contact` in school `settings` JSON; audit `finance.settings_updated`; rendered on student/parent portal invoice pages |
| Message oversight | `MessageController@oversight` (`GET /messages/oversight`, `messages.oversight`, registered before `{thread}` binding); school-scoped list of all threads with creator/participants/message count/latest message and search by subject/body/creator; moderators open non-participant threads via existing `show()` rule; sidebar Communication section for staff with `messages.use`/`messages.oversight` |
| Frontend | Blade + Bootstrap 5.3.3 + Bootstrap Icons + Chart.js from `public/vendor`; app CSS `public/assets/app.css`; **no Vite/npm build** |
| PDFs | `barryvdh/laravel-dompdf` v3.1.2 |

### Key files

- Routes: `routes/web.php` (web, 283 routes), `routes/api.php` (REST API v1, 53 routes), callback routes in `bootstrap/app.php`
- Migrations: `database/migrations/2026_12_14_000001..000008_*.php` plus `2026_12_16_161124_add_unique_payment_reference_to_payments.php`, `2026_12_16_165914_create_personal_access_tokens_table.php`, `2026_12_16_170000_extend_payment_webhooks_for_callbacks.php`, `2026_12_16_180000_create_sms_campaigns_table.php`, `2026_12_16_181638_add_scheduling_to_sms_campaigns_table.php`, `2026_12_16_184235_create_staff_attendance_lock_and_corrections_tables.php`, `2026_12_17_170423_create_timetable_substitutions_table.php`, `2026_12_17_170424_create_exam_invigilations_table.php`, `2026_12_17_183308_create_library_catalogue_and_lending_tables.php`, `2026_12_17_194719_add_two_factor_columns_to_users_table.php`, `2026_12_19_184145_add_query_path_indexes.php`, `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables.php` (20 application + 3 framework migrations on disk)
- Seeders: `database/seeders/AccessControlSeeder.php`, `DatabaseSeeder.php`
- Support: `app/Support/TenantContext.php`, `app/Support/Audit.php`, `app/Support/Totp.php`, `app/Support/Code128Barcode.php`, `app/Support/QrCode.php`,
  `app/Models/Concerns/BelongsToSchool.php`
- Middleware: `app/Http/Middleware/ResolveTenant.php` (web + API aware), `SecurityHeaders.php` (global nonce CSP + browser security headers), `EnsurePasswordIsCurrent.php`, `EnsureTwoFactorEnrollment.php`
- Browser security headers: `app/Http/Middleware/SecurityHeaders.php`, `app/Http/Controllers/CspReportController.php`, `app/Services/CspReportService.php`, `config/security.php`, `config/trustedproxy.php`, `config/logging.php` (`csp` channel), `bootstrap/app.php` global append + `withExceptions()->respond` + report route, `AppServiceProvider` `@cspNonce` directive and `csp-reports` limiter, `public/assets/app.js` (delegated confirm/auto-submit/print/mark-all/sidebar/refund/verify behavior), layout script includes
- API token lifecycle: `config/sanctum.php` (`expiration` from `SANCTUM_TOKEN_EXPIRATION`, default 43200 minutes), `bootstrap/app.php` (`abilities` alias for `Laravel\Sanctum\Http\Middleware\CheckAbilities`), `routes/api.php` (`abilities:api` on the authenticated group), `app/Http/Controllers/Api/AuthController.php` (token ability + explicit `expires_at` in login response), `routes/console.php` (`sanctum:prune-expired --hours=24` daily 02:30)
- Dashboard routing: `app/Models/User.php` (`primaryRoleSlug()`, `dashboardRoute()`), `app/Http/Controllers/DashboardController.php`, routes `platform.dashboard`/`school.dashboard`/`teacher.dashboard`/`student.dashboard`/`parent.dashboard`, `tests/Feature/DashboardRoutingTest.php`
- Two-factor authentication: `app/Http/Controllers/Auth/TwoFactorChallengeController.php`, `app/Http/Controllers/ProfileTwoFactorController.php`, `app/Services/TwoFactorService.php`, `app/Support/Totp.php`, views `resources/views/auth/two-factor.blade.php` and `resources/views/profile/two-factor.blade.php`, routes `two-factor.*`, `profile.two-factor.*`, `users.reset-two-factor`, `User::PRIVILEGED_ROLE_SLUGS`/`isPrivileged()`/`hasTwoFactorEnabled()`/`hasTwoFactorConfigured()`, API `POST /api/v1/auth/login` `two_factor_code` handling, `UserResource` fields `two_factor_enabled`/`two_factor_enrollment_required`
- Credential/session revocation: `app/Services/CredentialRevocationService.php`, `app/Http/Controllers/UserManagementController.php`, `app/Http/Controllers/ProfileController.php`, `app/Http/Controllers/ProfileTwoFactorController.php`, `app/Http/Middleware/EnsurePasswordIsCurrent.php`, `tests/Feature/CredentialRevocationTest.php`
- Audit export/retention: `app/Http/Controllers/AuditLogController.php` (`index`, `export`), `app/Console/Commands/AuditPruneCommand.php`, `config/audit.php`, `resources/views/audit/index.blade.php`, route `audit.export` (`GET /audit/export`), permission `audit.export`, schedule `audit:prune` daily 02:15 in `routes/console.php`
- Upload safety: `config/uploads.php` (profiles and pass 31 archive limits `max_archive_entries`/`max_archive_uncompressed_kb`), `app/Rules/ValidUpload.php`, `app/Services/UploadService.php`, `app/Services/UploadScanner.php`; wired into `StudentController` (photo/import), `StudentImportController` (analyze), `StudentAdmissionService` (photo path), `SettingsController` (logo), `Lms\{LibraryController,CourseController,AssignmentController}`
- Services: `app/Services/*.php`, SMS in `app/Services/Sms/` (`SmsManager`, `SmsWebhookService`, `SmsAudienceResolver`, `SmsCampaignService`, `SmsCampaignLimits`, `SmsSegmentCalculator`, `Providers/*`, `HandlesSmsCallbacks`), Payments in `app/Services/Payments/` (`PaymentManager`, `PaymentService`, `PaymentWebhookService`, `Adapters/*`, `HandlesPaymentCallbacks`), email in `app/Services/Email/`, backups in `app/Services/Backup/`
- API: `app/Http/Controllers/Api/*` (14 resource controllers + `WebhookController`), `app/Http/Resources/*` (15 resources)
- Notifications: `app/Http/Controllers/NotificationController.php`, `app/Services/NotificationService.php`, `app/Notifications/{AbsenceRecorded,AnnouncementPublished,PaymentVerified,PaymentRejected}Notification.php`, `resources/views/notifications/index.blade.php`, routes `notifications.*`
- Student CSV import: `app/Http/Controllers/StudentImportController.php`, `app/Services/StudentImportService.php`, `resources/views/students/import.blade.php`, routes `students.import.*`, legacy `StudentController@import` delegation
- Substitutions/invigilation: `app/Http/Controllers/TimetableSubstitutionController.php`, `app/Http/Controllers/ExamInvigilationController.php`, `resources/views/timetable/substitutions.blade.php`, `resources/views/exams/invigilation.blade.php`, routes `timetable.substitutions.*`, `exams.invigilation.*`
- Physical library: `app/Http/Controllers/Library/CatalogueController.php`, `app/Http/Controllers/Library/CirculationController.php`, `app/Http/Controllers/Api/LibraryController.php`, `app/Services/LibraryService.php`, `app/Models/LibraryTitle.php`, `app/Models/LibraryCopy.php`, `app/Models/LibraryLoan.php`, `app/Support/Code128Barcode.php`, `app/Support/QrCode.php`, resources `LibraryTitleResource`/`LibraryCopyResource`/`LibraryLoanResource`, portal loan actions in `Api\PortalController`, views `library/{index,catalogue,circulation,label}.blade.php`, `library/pdf/labels.blade.php`, routes `library.*` (pass 36 adds `library.loans.renew`, `library.copies.status`, `library.labels.pdf`; pass 37 adds 6 API v1 library/portal loan routes), invoice category `library_fine` in `Finance\InvoiceController`
- Tests: `tests/TestCase.php` helpers + `tests/Feature/*Test.php` (45 classes; pass 37 expanded `LibraryCatalogueAndLendingTest` from 6/262 to 8/438; pass 36 expanded `LibraryCatalogueAndLendingTest` from 3/169 to 6/262 and `AccessibilityTest` from 12/1346 to 12/1352; pass 35 expanded `ApiV1Test` from 13/150 to 16/161; pass 34 expanded `SecurityHeadersTest` from 11/396 to 13/427; pass 33 expanded `DatabaseBackupTest` from 9/102 to 12/133; pass 32 expanded `SecurityHeadersTest` from 7/329 to 11/396; pass 31 expanded `FileUploadSafetyTest` to 8/121; pass 30 expanded `AuditLogExportAndRetentionTest` from 6/61 to 8/117; pass 29 expanded `TwoFactorAuthenticationTest` to 19/326; pass 28 added `CredentialRevocationTest` 9/67; pass 27 added `QueryIndexCoverageTest` 1/18; pass 26 added `QueryEfficiencyTest` 4/25 and expanded `ExamResultsTest` to 4/41 and `PromotionTest` to 4/28; pass 25 expanded `AccessibilityTest` to 12/1346; pass 24 expanded `AccessibilityTest` to 10/503; pass 23 added `AccessibilityTest` 7/359; pass 22 expanded `SecurityHeadersTest` to 7/329; pass 21 expanded `DatabaseBackupTest` to 9/102 and kept `FilesBackupTest` 3/69; pass 20 added backup defaults at 8/93; 2026-12-19 fix added `DashboardRoutingTest` 5/55; pass 19 added `SecurityHeadersTest` 5/87; pass 18 added `FileUploadSafetyTest` 6/87; pass 17 added `AuditLogExportAndRetentionTest` 6/61; pass 16 added `TwoFactorAuthenticationTest` 14/261 and updated `ApiV1Test` to 13/150; pass 15 added `LibraryCatalogueAndLendingTest` 3/169; pass 14 added `TimetableSubstitutionsAndInvigilationTest` 2/137; pass 8 added `SmsCampaignTest`, extended in pass 9; pass 7 added `ApiV1Test`, `SmsSandboxWebhookTest`, `PaymentSandboxWebhookTest`; pass 10 extended `PaymentSandboxWebhookTest` 12/218 and `StaffAttendanceAndLeaveTest` 6/138; pass 11 added `AdministrationSurfacesTest` 3/62; pass 12 added `NotificationInboxTest` 4/81; pass 13 added `StudentImportWizardTest` 4/91)
- Administration surfaces: `app/Http/Controllers/Platform/SettingsController.php` + `resources/views/platform/settings/index.blade.php`, `app/Http/Controllers/Finance/SettingsController.php` + `resources/views/finance/settings.blade.php`, `app/Http/Controllers/MessageController.php` (`oversight`) + `resources/views/messages/oversight.blade.php`, `app/Models/SystemSetting.php` (`values()` helper)
- Campaigns: `app/Http/Controllers/SmsCampaignController.php`, `app/Models/SmsCampaign.php`, `app/Jobs/SendSmsCampaignJob.php`, views `resources/views/sms/campaigns/{index,create,show}.blade.php`, routes `sms.campaigns.*`
- Console: `app/Console/Commands/{DatabaseBackup,FilesBackup,BackupVerify,RestoreFilesBackup,SandboxConfigure,SmsSimulateDelivery,SmsSimulateBulk,SmsDispatchScheduled,PaymentsSimulateCallback,ReconcilePayments,AuditPrune}Command.php`, `app/Console/Commands/Concerns/InteractsWithSandbox.php`, `config/backup.php`, `config/audit.php`, `routes/console.php`
- Fixtures: `database/fixtures/{sms-delivery-callback,payment-callback-success,payment-callback-failed}.json`
- CI: `.github/workflows/ci.yml`; Mail: `app/Mail/SchoolNotificationMail.php`, `resources/views/emails/notification.blade.php`, `app/Jobs/SendEmailJob.php`
- Factories: 30 files in `database/factories/`

## 5. What was completed in this build

1. Full multi-tenant SMS + LMS + M&E application on one authoritative student identity.
2. All mandatory workflows: registration/provisioning, Grades 7–12 structure, admission +
   guardians + portal accounts, teacher assignments, attendance + absence SMS outbox,
   staff attendance/leave registers, timetable clash detection, exams + marks approval +
   item analysis + results PDFs + certificates, promotion, LMS (courses, lessons,
   assignments, quizzes, library, messaging), finance (fees, invoices, payments with
   verification, receipts, LMS fee gate), M&E analytics + regression, portals, public site.
3. Honest integration behaviour: SMS adapters + `pending_configuration`; payment records
   `pending` until manual verification; no fake delivery or fake payment success.
4. Multi-tenancy + RBAC boundaries enforced and tested; school roles never receive
   `platform.*`; implicit route binding tenant-scoped via middleware priority.
5. 90 feature tests / 1495 assertions passing; Pint formatted; views cache; routes cache.
6. 18 root documentation files + README + this continuation file.
7. Fixes found during verification: guardian pivot re-attach bug, missing `Exam::academicYear`
   relation, portal invoice 403 (dedicated ownership-scoped routes), attendance SMS toggle
   honoured, storage symlink created, invalid UTF-8 cleaned, nullable role `slug` and
   certificate `title` handling, `fullName()` double-space bug, staff attendance date upsert,
   nullable `employee_no` undefined-key bug in teacher/staff creation, missing `HasMany`
   import on `Staff`.
8. Automated database backups via `db:backup` with retention, daily schedule and tests
   (SQLite tested; MySQL path shells out to `mysqldump`).
9. Hardening pass 2 (2026-12-16): refunds/scholarships administrative workflows, LMS
   discussions + auto-issued course certificates, educational indicators management,
   profile editing, guarded role deletion, and dedicated tests for academic structure,
   directory/assignment CRUD, student archive/import/export and announcements.
10. Hardening pass 3 (2026-12-16): F-04 student number format settings UI with preview and
    issuance lock; F-11 email channel (school-scoped template, `EmailManager`,
    `EmailNotifier`, `SchoolNotificationMail`, `SendEmailJob`, `EmailLog`, Settings editor/
    test email/recent log, provisioned default template); F-12 backups extension
    (`BackupFileService`, `backup:files` encrypted/checksummed archives + off-site upload +
    prune + audit, `backup:verify`, `backup:restore-files` with overwrite guard and zip-slip
    rejection, daily 01:45 schedule, config `.env` keys, platform-only Backups screen with
    safe download/audit); F-14 named per-user rate limiters for exports/analytics/reports;
    F-13 `.github/workflows/tests.yml` CI workflow. Local MariaDB `mysqldump` `db:backup`
    path exercised manually (232,171-byte dump verified with `backup:verify`).
11. Hardening pass 4 (2026-12-16): F-17 SMS test action (`POST /settings/sms-test`,
    `sms.configure`); fee type and fee structure edit/delete routes, UI, guards and audits;
    LMS course edit form on the course screen and admin-only `DELETE /lms/courses/{course}`
    with enrollment guard and lesson/assignment/submission file cleanup; fixed missing
    `$student` view variable that made `lms.courses.show` return 500 for staff. New
    `SmsTestMessageTest` (3 tests / 44 assertions) and `FeeAndCourseCrudTest`
    (2 tests / 87 assertions); suite is 85 tests / 1351 assertions across 26 classes; 225
    web routes.
12. Hardening pass 5 (2026-12-16): F-21 duplicate payment-reference detection
    (`UniquePaymentReference` rule on staff and portal payment submissions + migration
    `2026_12_16_161124` adding unique index `payments_school_method_reference_unique` on
    `(school_id, method, provider_transaction_id)`, applied to local MariaDB); fixed
    `FinanceService::generateInvoices()` missing `$year` closure capture that caused a 500
    on bulk invoice generation; added `FinanceIntegrityTest` (3 tests / 81 assertions)
    covering duplicate-reference validation/constraint and the full invoice generation
    workflow. Suite is 88 tests / 1432 assertions across 27 classes; 225 web routes.
13. Hardening pass 6 (2026-12-16): K-38 approved leave auto-marks staff attendance across
    the full date range in a transaction (creating/updating rows with an auto-marked remark,
    audit day count, overlap handling, leave/attendance screen notes); K-47 rejected payment
    reference release via `POST /finance/payments/{payment}/release-reference`
    (`finance.payments.release-reference`, `finance.verify`, audit
    `finance.payment_reference_released`, Payments screen button, freed ID reusable); K-18
    grade levels hard-limited to 7-12 in validation and UI. Extended
    `AcademicAndDirectoryTest`, `StaffAttendanceAndLeaveTest` and `FinanceIntegrityTest`.
    Suite is 90 tests / 1495 assertions across 27 classes; 226 web routes; no new migration.
14. Hardening pass 7 (2026-12-16): approved dependency `laravel/sanctum` 4.5.0 installed.
    F-23 REST/JSON API v1 complete: 47 routes under `/api/v1`, 13 API controllers + 12 API
    Resources, bearer-token auth (login/logout/logout-all/token list/revoke), API-aware
    `ResolveTenant` (JSON errors, `X-School-Id` for platform admins), per-endpoint
    permissions, `api`/`api-auth` rate limiters, portal student/parent endpoints, finance
    verify/reject/release shared with web via `FinanceService`, pending-only online payment
    initiation. F-16/F-19/F-20/F-22 sandbox readiness: per-school `test|sandbox|live` modes;
    `SandboxSmsProvider` (`sandbox_accepted`), `sendBulk` provider contract, signed SMS
    delivery-receipt webhook (`POST /sms/callback/{provider}`, `SmsWebhookService`); payment
    gateway layer (`PaymentGateway`, `HandlesPaymentCallbacks`, `HttpPaymentGateway`,
    `SandboxPaymentGateway`, `PaymentManager`, `PaymentService`), signed payment callback
    webhook (`POST /payments/callback/{provider}`, `PaymentWebhookService`) with
    `payment_webhooks` persistence, unique `(provider, provider_transaction_id)` dedupe,
    quarantine and pending-only matching (never verifies/rejects); `payments:reconcile`
    scheduled hourly at :15 (flag-only); local commands `sandbox:configure`,
    `sms:simulate-delivery`, `sms:simulate-bulk`, `payments:simulate-callback` + 3 fixtures
    (`database/fixtures/`); `SettingsController`/SMS views updated for sandbox outcomes.
    New tests: `ApiV1Test` (13/149), `SmsSandboxWebhookTest` (9/88),
    `PaymentSandboxWebhookTest` (10/175); `AdminAndDocumentsTest` flash-copy assertion
    updated. Suite is **122 tests / 1907 assertions** across 30 classes; 275 routes (226 web
    + 47 API + 2 callbacks); 14 migrations (11 app + 3 framework); both new migrations
    applied on local MariaDB. K-43 (live SMTP/off-site verification) and K-44 (GitHub CI)
    deliberately skipped for now; `.env.example` noted that integration credentials live in
    encrypted per-school DB rows (not `.env`).
15. Hardening pass 8 (2026-12-16): F-18 bulk SMS campaign UI/audience filters complete:
    `sms_campaigns` migration/model/factory (applied on local MariaDB), `SmsAudienceResolver`
    (parents/teachers/staff/students; grade/section/guardian_scope/verified/student_status/
    staff_status filters; tenant scoping; phone normalization/dedupe/counters),
    `SmsSegmentCalculator` (GSM-7/UCS-2, mirrored in composer JS), `SmsCampaignService` +
    `SendSmsCampaignJob` (outbox rows `sms.campaign`, chunked `sendBulk` of 50, sandbox
    `sandbox_accepted`, no provider `pending_configuration`, campaign `dispatched` only when
    ≥1 accepted else `failed`), `SmsCampaignController` + views (composer/history/detail),
    permission `sms.campaigns` granted to principal/ICT admin (school_admin wildcard, ICT
    admin also `sms.view`; catalogue 78 permissions; seeder re-run locally). K-44:
    `.github/workflows/ci.yml` replaces `tests.yml` with `tests`/`lint`/`static` jobs; YAML
    parsed locally with Symfony YAML and all commands passed locally. New `SmsCampaignTest`
    (10 tests / 184 assertions); suite is **132 tests / 2091 assertions** across 31 classes;
    282 routes (233 web + 47 API + 2 callbacks); 15 migrations (12 app + 3 framework).
    K-43 live SMTP/off-site verification remains deferred; K-44 awaits GitHub remote.
16. Hardening pass 9 (2026-12-16): F-18 campaign scheduling + per-school opt-in/rate
    controls complete: migration `2026_12_16_181638_add_scheduling_to_sms_campaigns_table`
    (`scheduled_at` indexed, `failure_reason`, applied on local MariaDB); `SmsCampaign`
    gains `scheduled` status/`isScheduled()`/casts; composer supports `action=schedule`
    with future `scheduled_at` (UTC), scheduled campaigns can be dispatched early or
    cancelled; `SmsCampaignLimits` enforces per-school `sms_campaigns_enabled`,
    `sms_campaign_max_recipients` (default 2000) and `sms_campaign_daily_limit` (default
    5000 UTC-day `sms.campaign` outbox count) at create/schedule/draft-dispatch and exposes
    limits in preview JSON/composer; Settings school form saves the three keys
    (`settings.manage`, `SchoolProvisioner`/`SchoolFactory` defaults updated);
    `SmsDispatchScheduledCommand` (`sms:dispatch-scheduled --school= --limit=50`) scheduled
    every minute with `withoutOverlapping()` queues due campaigns, defers
    `disabled`/`daily_limit` blockers, fails permanent blockers with audited
    `failure_reason`, and `SmsCampaignService::process()` records honest failure reasons.
    `SmsCampaignTest` extended to 16 tests / 316 assertions; suite is **138 tests / 2223
    assertions** across 31 classes; 282 routes (233 web + 47 API + 2 callbacks); 16
    migrations (13 app + 3 framework). K-43/K-44 unchanged; only live provider delivery
    (K-01) remains in F-18.
17. Hardening pass 10 (2026-12-16): K-53 portal web online payment initiation + K-50 staff
    attendance lock/correction workflow complete:
    - K-53: student and parent portal invoice pages (`portal/invoice.blade.php`) resolve the
      school gateway via `PaymentManager` and show provider/mode (`live`/`sandbox`) or the
      honest unconfigured reason; new `PortalOnlinePaymentRequest` (`amount` ≤ balance,
      `payer_phone?`) and routes `portal.student.invoices.initiate` /
      `portal.parent.invoices.initiate` (ownership/child-link + paid guards) call
      `PaymentService::initiateOnlinePayment()` (pending-only, audit
      `finance.payment_initiated`), flash the gateway message and expose an optional redirect
      link; no network in sandbox.
    - K-50: migration `2026_12_16_184235_create_staff_attendance_lock_and_corrections_tables`
      (applied on local MariaDB) adds `staff_attendance_locks` (unique `school_id`+`date`)
      and `staff_attendance_corrections` (old/new status+remarks, reason, requester/reviewer,
      review remarks, status, `reviewed_at`); `StaffAttendanceLock`/`StaffAttendanceCorrection`
      models; permissions `staff.attendance.lock`, `staff.attendance.correct`,
      `staff.attendance.approve` (catalogue 81; principal lock/approve, hr lock/correct,
      school_admin wildcard); `StaffController` gains `lockAttendance()` (422 empty/duplicate,
      audit `staff.attendance_locked`), 423 on direct save of a locked date,
      `attendanceCorrections()`/`requestAttendanceCorrection()` (locked-only, no-op/duplicate
      guards, audit `staff.attendance_correction_requested`) and
      `reviewAttendanceCorrection()` (approve transactional apply / reject unchanged, 422
      re-review, tenant 404, audit `staff.attendance_correction_reviewed`); approved leave
      skips locked dates and reports the skipped count; new register/correction views and 4
      web routes.
    - `PaymentSandboxWebhookTest` extended to 12/218; `StaffAttendanceAndLeaveTest` extended
      to 6/138. Suite is **142 tests / 2319 assertions** across 31 classes; **288 routes**
      (239 web + 47 API + 2 callbacks); **17 migrations** (14 app + 3 framework); 86 local
      tables; 81 permissions. K-43/K-44 unchanged.
18. Hardening pass 11 (2026-12-17): administration surfaces (K-09/K-13 closed):
    - Platform settings (`Platform\SettingsController`, `/platform/settings`, platform group
      + `platform.settings.manage`) stores `platform_name`, `support_email`, `support_phone`
      and `maintenance_notice` in `system_settings` (`SystemSetting::put()` and new
      `SystemSetting::values()`), audits `platform.settings_updated`; layout uses the platform
      name in titles and shows a dismissible maintenance banner for all signed-in users.
    - Finance payment instructions (`Finance\SettingsController`, `/finance/settings`,
      `finance.configure`) store per-school `payment_instructions` and `payment_contact` in
      school `settings`, audit `finance.settings_updated`, and render the card on student and
      parent portal invoice pages; `finance_officer` granted `finance.configure`.
    - Message oversight (`GET /messages/oversight`, `messages.oversight` before `{thread}`)
      lists all school threads with creator/participants/count/latest message and search;
      `principal` granted `messages.oversight`; sidebar Communication section added for staff.
    - New `AdministrationSurfacesTest` (3 tests / 62 assertions). Suite is **145 tests /
      2381 assertions** across 32 classes; **293 routes** (244 web + 47 API + 2 callbacks);
      permissions remain **81**; no migration. K-43/K-44 unchanged.
19. Hardening pass 12 (2026-12-17): in-app notification inbox (F-26 implemented, K-09 closed):
    - Framework `notifications` table used through `NotificationService` and database
      notifications (`AbsenceRecordedNotification`, `AnnouncementPublishedNotification`,
      `PaymentVerifiedNotification`, `PaymentRejectedNotification`).
    - Triggers: `AttendanceAlertService::queueForSession` (linked active same-school
      student/guardian accounts, respects school switch, deduped per session/student,
      returns `in_app` count); `AnnouncementController::store/update` (active same-school
      audience users minus author, published only, draft→published transition only);
      `FinanceService::verifyPayment/rejectPayment` after commit (linked active same-school
      portal accounts, pending silent, deduped per payment/status).
    - `NotificationController` + `/notifications` inbox (list/unread filter, read, read-all,
      owner-only open redirecting only to safe site-relative URLs) available to any
      authenticated user; topbar bell/unread badge and account-menu link; honest local-only
      in-app note. No new permissions or migration.
    - New `NotificationInboxTest` (4 tests / 81 assertions). Suite is **149 tests / 2462
      assertions** across 33 classes; **297 routes** (248 web + 47 API + 2 callbacks);
      permissions remain **81**; no migration. K-43 remains deferred.
    - K-44 closed: repository pushed to `https://github.com/astawus/astu` (`main`,
      SHA-256 object format); `.github/workflows/ci.yml` updated to `actions/checkout@v7`
      and `actions/cache@v5`, `tests/Unit/.gitkeep` added, and GitHub Actions run
      `49970976489` passed all three jobs (`tests` 149/2462, `lint`, `static`).
20. Hardening pass 13 (2026-12-17): student CSV import wizard (F-28 implemented):
    - `StudentImportController` + `StudentImportService` behind the existing `students.import`
      permission: upload screen with academic-year selector, CSV template download, analyze
      (private per-school/per-user token storage, BOM stripping, header alias auto-mapping),
      mapping validation (duplicate/missing required fields), dry-run preview with row-level
      validation and section capacity checks (25-row sample stored, nothing written), CSV
      error report download for invalid rows, preview-gated confirm importing only valid rows
      transactionally (guardian linked unverified primary, confirm-time capacity re-check,
      temp state deleted, `student.imported` audit) and legacy `POST /students/import`
      delegation to the same service. Students index import button now opens the wizard; the
      old modal was removed. No new dependency, permission, migration or table.
    - New `StudentImportWizardTest` (4 tests / 91 assertions). Suite is **153 tests / 2553
      assertions** across 34 classes; **303 routes** (254 web + 47 API + 2 callbacks);
      permissions remain **81**; no migration. K-43 and live SMS/payment credentials remain
      deferred.
    - Pushed commit `c79c672` to `astawus/astu` (`main`); GitHub Actions CI run `49973652067`
      passed all three jobs (`tests` 153/2553, `lint`, `static`).
21. Hardening pass 14 (2026-12-17): timetable substitutions and exam invigilation (F-29 implemented):
    - `timetable_substitutions` (unique `(school_id, timetable_session_id, date)`) and
      `TimetableSubstitution` + `TimetableSubstitutionController`: date/section-filtered
      index (`timetable.substitutions.index`, `timetable.view`), request creation
      (`timetable.substitutions.store`) for sessions with a regular teacher on a date
      inside the session's academic year matching its weekday, duplicate rejection,
      pending or directly `assigned` substitute, `assign` replacement and `destroy` under
      the new `timetable.substitutions` permission. Substitute validation rejects the
      absent teacher, inactive/cross-school teachers, overlapping regular timetable
      sessions and conflicting same-date substitutions; cross-school records return 404;
      audits `timetable.substitution.created`, `timetable.substitution.assigned` and
      `timetable.substitution.deleted`.
    - `exam_invigilations` (unique `(exam_id, teacher_id)`) and `ExamInvigilation` +
      `ExamInvigilationController`: roster view (`exams.invigilation.index`, `exams.view`)
      with exam overview, roles (`lead_invigilator|invigilator|reliever`), optional
      same-school classroom/notes and non-blocking warnings for same-date other exams;
      assignment (`exams.invigilation.store`) and removal (`exams.invigilation.destroy`)
      under the new `exams.invigilation` permission, active same-school teacher checks,
      duplicate teacher and second-lead rejection, wrong-exam/cross-school 404s, audits
      `exam.invigilation_assigned` and `exam.invigilation_removed`.
    - Permissions catalogue 81 -> 83 (`timetable.substitutions` granted to
      `academic_director`; `exams.invigilation` granted to `academic_director` and
      `exam_officer`; `school_admin` via wildcard); roles remain 17. Views
      `timetable/substitutions.blade.php` and `exams/invigilation.blade.php` linked from
      timetable index, exam detail page and sidebar; 7 new web routes.
    - New `TimetableSubstitutionsAndInvigilationTest` (2 tests / 137 assertions). Suite is
      **155 tests / 2690 assertions** across 35 classes; **310 routes** (261 web + 47 API
      + 2 callbacks); **19 migrations** (16 app + 3 framework); 88 tables; 73 models; 27
      factories. K-43 and live SMS/payment credentials remain deferred.
22. Hardening pass 15 (2026-12-17): physical library catalogue, barcode/QR labels, lending and fines (F-30 implemented):
    - `library_titles` (title/author/publisher/isbn/category/description/`loan_days`/`fine_per_day`), `library_copies` (`barcode` unique per school, status `available|on_loan|lost|damaged|withdrawn`, shelf location) and `library_loans` (copy/student/issuer/returner, borrowed_at/due_date/returned_at, status, `fine_amount`, `fine_invoice_id`) with `LibraryTitle`, `LibraryCopy`, `LibraryLoan` models and factories.
    - `Library\CatalogueController`: browse/search/filter (`library.catalogue.index`, `lms.view`) and staff management (`library.catalogue.manage`, `/library/manage`) for title/copy CRUD. Barcodes are normalized uppercase, validated and unique per school, or auto-generated as `LIB-{SCHOOLCODE}-00001`; copies with active/historical loans and titles with copies cannot be deleted; label page renders Code 128B barcode SVG and QR SVG (`IEMS:CP:{copyId}`) through dependency-free `Code128Barcode`/`QrCode`.
    - `Library\CirculationController` + `LibraryService`: `library.circulation.index`/`library.circulation.issue`/`library.loans.return` behind `library.loans.manage`; issue resolves barcode or QR payload case-insensitively, requires an active same-school student, rejects unavailable copies and duplicate active title loans, locks the copy in a transaction and computes due date from title `loan_days`; return restores the copy, rejects repeated returns, computes `days_late * fine_per_day` on overdue loans and creates an unpaid `library_fine` invoice with `LIB-` prefix through `FinanceService::nextInvoiceNumber` (fine stays unpaid until manual finance verification); overdue loans shown in circulation and catalogue for the owning student; tenant 404s; audits on title/copy changes, issue, return and fine invoice.
    - `Finance\InvoiceController` now supports `library_fine` in filtering/creation/validation alongside `school_fees`, `lms` and `other`; invoice screens show a library-fine badge and a note that returning the book does not settle the fine. Sidebar Learning section adds Library catalogue (all `lms.view`) and Circulation (librarians).
    - Permissions catalogue 83 -> 85 (`library.catalogue.manage`, `library.loans.manage`, granted to `librarian`; `school_admin` via wildcard); roles remain 17; 10 new web routes. New `LibraryCatalogueAndLendingTest` (3 tests / 169 assertions). Suite is **158 tests / 2859 assertions** across 36 classes; **320 routes** (271 web + 47 API + 2 callbacks); **20 migrations** (17 app + 3 framework); 91 tables; 76 models; 30 factories. K-43 and live SMS/payment credentials remain deferred.
23. Hardening pass 16 (2026-12-17): two-factor authentication for privileged roles (F-34 implemented):
    - `users` gains encrypted `two_factor_secret`/`two_factor_recovery_codes` (hidden), `two_factor_confirmed_at` and `two_factor_last_timestep` via `2026_12_17_194719_add_two_factor_columns_to_users_table`.
    - `Totp` implements RFC 6238 SHA-1 TOTP (6 digits, 30 s, ±1 step) with base32 and provisioning URI; `TwoFactorService` prepares/confirms/enables/disables secrets, returns 8 one-time recovery codes hashed with bcrypt in an encrypted array, verifies TOTP or normalized recovery codes and enforces replay protection through `two_factor_last_timestep`.
    - Privileged accounts (`User::PRIVILEGED_ROLE_SLUGS` plus any platform-scoped role) must enrol: `EnsureTwoFactorEnrollment` redirects them to `GET /profile/two-factor` after login until confirmed, exempting profile 2FA/password and logout routes. Enabled 2FA replaces direct web login with the throttled `GET/POST /two-factor/challenge` step before any authenticated session, `auth.login` or `last_login_at`; active/school status is re-checked, remember-me and forced-password-change redirects preserved.
    - Profile routes: `GET /profile/two-factor` (QR via `QrCode` + manual secret/URI), `POST /profile/two-factor/setup` (current password), `POST /profile/two-factor/confirm` (flashes 8 recovery codes once), `DELETE /profile/two-factor` (current password; privileged accounts refused), and pass 29 `POST /profile/two-factor/recovery-codes` (current password plus valid TOTP or remaining recovery code; 5 failed attempts/60 s per user+IP; replaces all 8 codes and audits success/failure, TOTP secret unchanged).
    - Admin reset: `POST /users/{user}/reset-two-factor` (`users.manage`, tenant-scoped, self-reset refused, platform-admin-only guard for platform-admin targets, `user.two_factor_reset` audit); users index shows 2FA badge and Reset 2FA action.
    - API: privileged accounts without 2FA get 403 requiring web enrolment; 2FA-enabled accounts must send `two_factor_code` (TOTP or recovery code), failed verification is throttled at 5 attempts / 60 s per user+IP (`api-two-factor:`) with 422 validation errors; audits `auth.api_two_factor_failed` / `auth.two_factor_passed`; `UserResource` adds `two_factor_enabled` and `two_factor_enrollment_required`.
    - Permissions/roles unchanged (85/17); 7 new web routes (total 327: 278 web + 47 API + 2 callbacks); 21 migrations (18 app + 3 framework); 91 tables. New `TwoFactorAuthenticationTest` (14 tests / 261 assertions); updated `ApiV1Test` (13/150). Suite is **172 tests / 3121 assertions** across 37 classes; 76 models; 30 factories. Limitations: web-only enrolment, no WebAuthn/push, optional 2FA for non-privileged users (pass 28 later added token revocation on own-2FA disable and full session/token revocation on admin resets/suspension; pass 29 later added recovery-code regeneration).
24. Hardening pass 17 (2026-12-18): audit log export and retention (F-36 implemented):
    - `AuditLogController` extracts shared filtering (`action`, `user_id`, `from`, `to`, `q`) and adds `export` (`GET /audit/export`, name `audit.export`, permission `audit.export`, `throttle:exports` 10/min). CSV streams `When`, `Actor`, `Actor email`, `Action`, `Description`, `Target type`, `Target ID`, `School`, `IP address`, `Old values`, `New values`; tenant users export only their school, platform admins export all schools; snapshot is bounded before the export audit row; text cells beginning with `=`, `+`, `-`, `@`, tab or CR are prefixed with `'`; exports are audited `audit.exported` with filter values. Audit screen shows an Export CSV button preserving filters and a retention note.
    - `config/audit.php` defines `retention_days` (`AUDIT_RETENTION_DAYS`, default 365) and `minimum_retention_days` (30); `AuditPruneCommand` (`audit:prune` scheduled daily 02:15) supports `--dry-run`, `--days=` and `--force`, refuses windows under the minimum without `--force`, deletes in 1,000-row chunks and records `system.audit_pruned` with cutoff, retention days and deleted count.
    - Permissions catalogue 85 -> 86 (`audit.export`, granted to `multi_school_admin`, `principal`, `ict_admin`; `super_admin`/`school_admin` wildcards); roles remain 17; 1 new web route (total 328: 279 web + 47 API + 2 callbacks); 21 migrations and 91 tables unchanged. New `AuditLogExportAndRetentionTest` (6 tests / 61 assertions). Suite is **178 tests / 3182 assertions** across 38 classes. Limitations: prune depends on the Laravel scheduler, exports are uncapped but rate-limited, formula neutralisation prefixes rather than strips, pruned rows are unrecoverable except from backups.
25. Hardening pass 18 (2026-12-18): file upload scanning and type allow-lists (F-38 implemented):
    - `config/uploads.php` defines named profiles (`student_photo`, `school_logo`, `library_material`, `lesson_material`, `assignment_attachment`, `assignment_submission`, `student_csv`) with extensions, maximum KB, disk, canonical MIME per extension and blocked filename segments; limits include 180-character filenames, 40M image pixels and 2/4/20/50 MB profile caps.
    - `UploadService` + `ValidUpload` enforce safe filenames (path/control characters, leading dots, blocked script/executable segments such as `notes.php.pdf`), allowed extensions, non-empty/size limits and content signatures (PDF `%PDF-`, `getimagesize` type + pixel cap, legacy OLE header, OOXML ZIP + expected internal entry for `docx`/`pptx`/`xlsx`, readable generic ZIP, MP4 `ftyp`, NUL-free UTF-8 CSV/TXT); client MIME is ignored. Accepted files are stored under UUID filenames with verified extensions and canonical MIME; replacement deletes the old stored file only after the new one validates and stores.
    - `UploadScanner` reads files in 64 KB chunks for the EICAR test signature and embedded `<?php`/`<?=` tags; blocked scans are audited `security.upload_blocked`. Optional `UPLOAD_SCANNER_COMMAND` (with `{file}` placeholder) and `UPLOAD_SCANNER_TIMEOUT` (default 30 s) run an external scanner after built-in checks; non-zero exit, timeout or execution error fails closed.
    - Wired into student admission/update photos, school logo, legacy CSV import, CSV wizard analyze, LMS library materials, lesson files, assignment attachments and student submission replacement; `LibraryController::store` persists canonical MIME, original name and defaults null category to `book`; cross-tenant lesson upload returns 404.
    - No new routes, permissions, roles or migration (328 routes: 279 web + 47 API + 2 callbacks; 86 permissions; 17 roles; 21 migrations; 91 tables unchanged). New `FileUploadSafetyTest` (6 tests / 87 assertions); suite is **184 tests / 3269 assertions** across 39 classes. Limitations recorded as K-58.
26. Hardening pass 19 (2026-12-18): Content Security Policy and browser security headers (F-39 implemented):
    - `App\Http\Middleware\SecurityHeaders` is appended as global middleware in `bootstrap/app.php` and also applied through `withExceptions()->respond` so API, callback and exception-rendered responses receive the same headers. Each request gets a fresh base64 nonce from `random_bytes(18)`; it is stored on request attributes and shared with views, and a `@cspNonce` Blade directive (registered in `AppServiceProvider`) prints it for inline scripts.
    - CSP sent on every response: `default-src 'self'`; `script-src 'self' 'nonce-{nonce}'` (no script `unsafe-inline`/`unsafe-eval`); `style-src 'self' 'unsafe-inline'`; `img-src 'self' data:`; `font-src 'self'`; `connect-src 'self'`; `media-src 'self'`; `object-src 'none'`; `base-uri 'self'`; `form-action 'self'`; `frame-ancestors 'none'`; `worker-src 'self'`; `manifest-src 'self'`. Additional headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` disabling camera/microphone/geolocation/payment/usb, `Cross-Origin-Opener-Policy: same-origin`, `X-Permitted-Cross-Domain-Policies: none`, and HTTPS-only `Strict-Transport-Security: max-age=31536000; includeSubDomains`.
    - All inline Blade event handlers (`onsubmit`/`onclick`/`onchange` — confirmation prompts, auto-submit selects, print buttons, mark-all attendance buttons, sidebar toggle, refund-payment form action and public verify redirect) were replaced with `data-confirm`, `data-auto-submit`, `data-print`, `data-mark-all`, `data-sidebar-toggle`, `data-sidebar-close`, `data-refund-payment`/`data-refund-form`/`data-refund-base` and `data-verify-search` attributes handled by a new external `public/assets/app.js` loaded by the app layout, auth/public standalone layouts and error layout. Remaining inline scripts (student admission grade filter, settings number preview, SMS campaign composer, attendance reports chart, analytics charts) carry `nonce="@cspNonce"`; the standalone attendance `markAll` script was removed.
    - No new routes, permissions, roles or migration (328 routes: 279 web + 47 API + 2 callbacks; 86 permissions; 17 roles; 21 migrations; 91 tables unchanged). New `SecurityHeadersTest` (5 tests / 87 assertions); suite is **189 tests / 3356 assertions** across 40 classes. Limitations recorded as K-59 (style-src still allows inline styles, no report endpoint, HTTPS-dependent HSTS, JS-enhanced confirmation/print/auto-submit controls).
27. Dashboard routing bug fix (2026-12-19): local XAMPP reported `RouteNotFoundException: Route [dashboard.platform] not defined` after login on `/dashboard`.
    - Root cause: `User::dashboardRoute()` returned `dashboard.platform`, `dashboard.school`, `dashboard.teacher`, `dashboard.student` and `dashboard.parent`, while `routes/web.php` defines `platform.dashboard`, `school.dashboard`, `teacher.dashboard`, `student.dashboard` and `parent.dashboard`. The helper now returns the real route names; no routes, permissions, roles or schema changed.
    - New `DashboardRoutingTest` (5 tests / 55 assertions) follows `/dashboard` for platform admins (`super_admin`, `multi_school_admin`), sample school roles, teaching role slugs (`teacher`, `instructor`, `external_instructor` with a linked Teacher profile), students and parents, and verifies each target dashboard renders 200. Suite is **194 tests / 3411 assertions** across 41 classes. Verified locally against XAMPP `.env` (user `admin` is `super_admin` and resolves `platform.dashboard` to `http://localhost/iems/public/platform/dashboard`; public home 200 with CSP header). Pushed to `astawus/astu` (`main`, commit `816adb1`); GitHub Actions CI run `50389841652` passed all three jobs (`tests` 194/3411, `lint`, `static`).
28. Hardening pass 20 (2026-12-19): encrypted database backups at rest (F-40 implemented):
    - `config/backup.php` adds `encrypt` (`BACKUP_DB_ENCRYPT`, default `true`) and `.env.example` documents the shared `BACKUP_ENCRYPTION_KEY` (falling back to `APP_KEY`) used by both database dumps and files archives.
    - `DatabaseBackupCommand` now injects `BackupFileService`: MySQL/MariaDB writes `mysqldump --result-file=temp` and SQLite writes `VACUUM INTO temp`, then encrypts the temp dump into `iems-YYYYMMDD_HHMMSS.sql.enc` / `.sqlite.enc` (`IEMSENC1`, AES-256-CBC, random 16-byte IV, streamed 1 MiB chunks, key = SHA-256 of `BACKUP_ENCRYPTION_KEY`/`APP_KEY`). `--no-encrypt`/`BACKUP_DB_ENCRYPT=false` writes plain `.sql`/`.sqlite`. Temporary plaintext dumps are deleted in a `finally` block, partial destinations/sidecars are cleaned up on failure, and a missing key fails before any file or audit row. Every backup gets a `.sha256` sidecar; retention prunes `.sql`, `.sqlite`, `.sql.enc`, `.sqlite.enc` and sidecars together; `system.backup_created` now records `file`, `size`, `sha256` and `encrypted`.
    - New `BackupDecryptCommand` (`backup:decrypt {file} {--output=} {--force}`) requires an explicit output path, rejects non-`IEMSENC1` files, output equal to input, directories/empty files and existing outputs without `--force`, verifies the sidecar when present, decrypts via a temp file and audits `system.backup_decrypted` (`file`, `output`, `size`).
    - `BackupVerifyCommand` recognizes `.sql.enc`/`.sqlite.enc`: checks the sidecar (required with `--checksum`), decrypts to a temp file, rejects empty plaintext and requires the `SQLite format 3` header for decrypted SQLite; plain dump and ZIP checks remain.
    - `BackupFileService::encryptFile()`/`decryptToFile()` now stream in 1 MiB chunks for both dump and files archives while remaining compatible with existing one-shot `IEMSENC1` archives; the missing-key error covers database and files encryption.
    - Platform → Backups shows database encryption state plus the `backup:decrypt` recovery hint; encrypted database dumps appear with the encrypted badge, checksum sidecar preview and audited safe download.
    - No new routes, permissions, roles or migration (328 routes: 279 web + 47 API + 2 callbacks; 86 permissions; 17 roles; 21 migrations; 91 tables unchanged). `DatabaseBackupTest` 8 tests / 93 assertions, `FilesBackupTest` 3 tests / 69 assertions; suite **198 tests / 3492 assertions** across 41 classes. Limitations recorded as K-60 (unauthenticated AES-256-CBC/sidecar trust, key loss, manual restore, DB off-site still K-43). Local MariaDB verification produced a 254,696-byte encrypted dump that passed `backup:verify --checksum` and decrypted to a readable 254,667-byte SQL file. Pushed to `astawus/astu` (`main`, commit `a653a02`); GitHub Actions CI run `50440431297` passed all three jobs (`tests` 198/3492, `lint`, `static`).
29. Hardening pass 21 (2026-12-19): authenticated backup encryption (`IEMSENC2`):
    - `BackupFileService` now encrypts new database dumps and files archives as AES-256-GCM in independently authenticated 1 MiB frames: `IEMSENC2` magic + random 12-byte base nonce, then frames of 4-byte big-endian plaintext length + 1-byte final flag + ciphertext + 16-byte GCM tag. Per-frame nonce = first 8 base-nonce bytes + (last 4 bytes XOR frame index); AAD covers magic, base nonce, index, final flag and length. Empty files write a single zero-length final authenticated frame. Key derivation remains SHA-256 of `BACKUP_ENCRYPTION_KEY` (fallback `APP_KEY`).
    - Decryption (`decryptToFile`/`decryptToTemp`/`withZip`, `backup:verify`, `backup:decrypt`) accepts both `IEMSENC2` and legacy `IEMSENC1` one-shot/chunked AES-256-CBC archives; new writes always use `IEMSENC2`. Ciphertext/tag/header nonce tampering, wrong keys, frame reordering, truncation and trailing data fail authentication and leave no partial output. `BackupDecryptCommand` accepts either header magic in its input check; UI/service flows unchanged otherwise.
    - `DatabaseBackupTest` expanded to 9 tests / 102 assertions (IEMSENC2 header, 2 MiB+ streamed round-trip, legacy one-shot IEMSENC1 readability, tampered ciphertext/header-nonce/wrong-key rejection, truncation and trailing-data rejection with cleanup, empty-file authenticated round-trip). `FilesBackupTest` 3 tests / 69 assertions (`.zip.enc` IEMSENC2 header). Suite **199 tests / 3501 assertions** across 41 classes; no new routes, permissions, roles, migration or tables (328 routes, 86 permissions, 17 roles, 21 migrations, 91 tables unchanged).
    - `config/backup.php` and `.env.example` document `IEMSENC2` and legacy readability; `BACKUP_AND_RECOVERY_GUIDE.md`, `KNOWN_ISSUES.md` (K-60 narrowed to legacy read-only archive integrity, key loss, manual restore, DB off-site K-43), `MASTER_SPECIFICATION.md`, `TESTING_REPORT.md` and other root docs synced. Pushed to `astawus/astu` (`main`, commit `8865489`); GitHub Actions CI run `50441764310` passed all three jobs (`tests` 199/3501, `lint`, `static`).
30. Hardening pass 22 (2026-12-19): CSP `style-src 'self'` hardening (K-59 narrowed):
    - `SecurityHeaders::policy()` now emits `style-src 'self'` without `'unsafe-inline'`; scripts still require the per-request nonce (`script-src 'self' 'nonce-...'`).
    - All inline `style` attributes and `<style>` blocks in CSP-covered Blade views (53 view files touched in the pass commit, email/PDF templates excluded) were replaced by semantic classes in `public/assets/app.css` (`iems-*` utilities, public hero/school-card/school-hero, library label SVG, certificate print rules); `@push('styles')` blocks and `@stack('styles')` were removed from `resources/views/layouts/app.blade.php`.
    - Four dynamic progress bars (analytics subject averages, platform collection rate, school outstanding fees by grade, LMS course progress) use quantized 5% width classes (`iems-w-pct-0` … `iems-w-pct-100`) with `role="progressbar"`/`aria-valuenow`/`aria-valuemin`/`aria-valuemax`; percentage is rounded to nearest 5 and clamped 0–100.
    - Email and dompdf-only PDF templates (`emails/notification.blade.php`, `finance/payments/receipt-pdf.blade.php`, `results/pdf/report-card.blade.php`, `results/pdf/transcript.blade.php`) intentionally retain inline styles because they are not served as CSP-governed HTML.
    - `SecurityHeadersTest` expanded to 7 tests / 329 assertions (asserts `style-src 'self'` without `unsafe-inline`, rendered app/public pages without inline styles, and a static scan of all CSP-covered Blade templates excluding email/PDF templates). Suite **201 tests / 3743 assertions** across 41 classes; no new routes, permissions, roles, migration or tables (328 routes: 279 web + 47 API + 2 callbacks; 86 permissions; 17 roles; 21 migrations; 91 tables unchanged).
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `5744c0e`); GitHub Actions CI run `50444043883` passed all three jobs (`tests` 201/3743, `lint`, `static`).

31. Hardening pass 23 (2026-12-19): accessibility and keyboard navigation (F-46 baseline; K-61 recorded):
    - Added skip links and focusable `<main id="main-content" tabindex="-1">` targets to all HTML layouts (app, login, two-factor, public home/school/verify, errors); locale-aware `<html lang>`; public nav and sidebar landmarks labelled; 46 active sidebar links emit `aria-current="page"`; account menu/notification controls have descriptive accessible names; mobile sidebar toggle has `aria-controls="app-sidebar"`/`aria-expanded` updated by `app.js`, overlay is `aria-hidden="true"`, and Escape closes the open sidebar and returns focus to the toggle.
    - Decorative Bootstrap icons marked `aria-hidden="true"` throughout Blade views (868 static icons plus dynamic usages); 524 table `<th>` headers given `scope="col"`; icon-only library copy delete button got an accessible label; public certificate verification input labelled; flash success/warning use `role="status"` and errors/validation use `role="alert"` with `aria-atomic="true"`; heading order fixed on login/two-factor/public pages.
    - `public/assets/app.css`: focus-visible skip-link shown on focus, `:focus-visible` outlines for links/buttons/form controls/sidebar links, and `prefers-reduced-motion` animation/transition reduction; all CSP-safe.
    - New `AccessibilityTest` (7 tests / 359 assertions): rendered public/auth/app/error document shells, labels, landmarks, flash live regions, active nav `aria-current`, sidebar toggle ARIA, static icon/table-scope/icon-only-label scans, layout skip links, CSS/JS hooks. Suite **208 tests / 4102 assertions** across 42 classes; no routes, permissions, roles, migration or tables changed (328 routes: 279 web + 47 API + 2 callbacks; 86 permissions; 17 roles; 21 migrations; 91 tables unchanged). Remaining gaps recorded as K-61.
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `b4a4993`); GitHub Actions CI run `50446205929` passed all three jobs (`tests` 208/4102, `lint`, `static`).

32. Hardening pass 24 (2026-12-19): accessibility follow-up (F-46, K-61 narrowed):
    - Added explicit `aria-label` programmatic names to all 87 controls in GET search/filter forms across 40 Blade views (academic year, section, grade, status, search, dates, etc.).
    - Mobile sidebar in `public/assets/app.js` sets `role="dialog"`/`aria-modal="true"` while open, moves focus to the first focusable sidebar link, traps Tab/Shift+Tab inside the sidebar and removes dialog attributes on close; Escape, the toggle and the overlay close it and restore focus to the toggle.
    - Analytics `monthChart` and attendance `attendanceChart` canvases expose `role="img"`, descriptive `aria-label` and `aria-describedby` to data tables (`monthChartData` inside a "View chart data" `<details>`; `dailyBreakdown` with hidden caption); static guard requires every Blade `<canvas>` to carry `role="img"` and an `aria-label`.
    - `AccessibilityTest` expanded from 7/359 to 10 tests / 503 assertions (GET filter static scan, rendered labels on seven index pages, chart names/data tables, canvas static guard, sidebar dialog/focus-trap JS hooks). Suite **211 tests / 4246 assertions** across 42 classes; no routes, permissions, roles, migration or tables changed (328 routes: 279 web + 47 API + 2 callbacks; 86 permissions; 17 roles; 21 migrations; 91 tables unchanged).
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Remaining K-61 limits: manual WCAG contrast/screen-reader audit, inline row edit/action controls outside GET forms, PDF accessibility. Pushed to `astawus/astu` (`main`, commit `18ee075`); GitHub Actions CI run `50502133691` passed all three jobs (`tests` 211/4246, `lint`, `static`).

33. Hardening pass 25 (2026-12-19): accessibility labels for non-GET forms (F-46, K-61 narrowed):
    - Added explicit `aria-label` programmatic names to 439 previously unlabelled non-GET form controls across 45 Blade views (407 derived from the nearest visible `<label>` context and 32 inline row/modal/dynamic controls given contextual labels), covering create/edit forms, modals, approval/feedback and inline table row actions. Every non-GET form control now has a programmatic label via `aria-label`/`aria-labelledby`, an associated `<label for>` or a wrapping label (one pre-existing attendance status radio is labelled through `<label for>`).
    - `AccessibilityTest` expanded from 10/503 to 12 tests / 1346 assertions: a quote/parenthesis-aware Blade tag scanner (`readBladeTag`) statically scans every non-GET form control across Blade views (excluding hidden/submit/button/reset/image) requiring a programmatic label, plus rendered non-GET form label checks on 11 index/create screens (settings, academic, students create, staff, teachers create, users, exams create, announcements, indicators, finance fees, LMS courses create). Suite **213 tests / 5089 assertions** across 42 classes; no routes, permissions, roles, migration or tables changed (328 routes: 279 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 21 migrations; 91 tables unchanged).
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Remaining K-61 limits: manual WCAG contrast/screen-reader audit and PDF accessibility. Pushed to `astawus/astu` (`main`, commit `516507f`); GitHub Actions CI run `50504858075` passed all three jobs (`tests` 213/5089, `lint`, `static`).

34. Hardening pass 26 (2026-12-19): query efficiency and streamed report exports (F-44 partial):
    - `ResultService` adds `averagesForStudents()` and `attendanceRatesForStudents()` grouped aggregate queries preserving year/term filters and explicit `TenantContext` exam/session school scoping; `averageFor()`/`attendanceRate()` delegate to them.
    - `AnalyticsController@index` eager-loads sections and computes risk from batched aggregates; `PromotionController@index` uses batched aggregates; `approveAll()` batch-loads averages/attendance, existing promotion records and the grade-level map; `Student::primaryGuardian()` reuses eager-loaded guardians instead of querying per row.
    - `ReportController` streams all four CSV exports: students `lazy(500)` ordered by id with eager-loaded `student.guardians`; attendance/results `lazyByIdDesc(500)`; finance `lazy(500)` ordered by invoice number.
    - New `QueryEfficiencyTest` (4 tests / 25 assertions) asserts steady-state query counts stay constant as enrolments/students grow; `ExamResultsTest` expanded from 2/25 to 4/41 (batch parity/tenant scoping) and `PromotionTest` from 3/19 to 4/28 (bulk approval decisions). Suite **220 tests / 5139 assertions** across 43 classes; no routes, permissions, roles, migrations or tables changed (328 routes: 279 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 21 migrations; 91 tables unchanged).
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `eaae8c4`); GitHub Actions CI run `50514210327` passed all three jobs (`tests` 220/5139, `lint`, `static`).

35. Hardening pass 27 (2026-12-19): query-path composite indexes (F-44 partial):
    - Added migration `2026_12_19_184145_add_query_path_indexes.php` with nine composite B-tree indexes: `student_enrollments (school_id, academic_year_id, status)`; `exams (school_id, academic_year_id, academic_term_id, published_at)` and `(school_id, status)`; `exam_marks (student_id, exam_id)`; `attendance_records (student_id, attendance_session_id)`; `invoices (school_id, academic_year_id, invoice_number)` and `(school_id, status)`; `payments (school_id, status, created_at)`; and `audit_logs (action, id)`.
    - On MariaDB drops the redundant single-column FK-leading indexes `exam_marks_student_id_foreign` and `attendance_records_student_id_foreign` after composite creation, and `down()` recreates a supporting FK-leading index before dropping either composite so rollback keeps FK constraints valid. Local MariaDB migrate, rollback and re-apply succeeded with no redundant single-column FK index left behind.
    - Added `QueryIndexCoverageTest` (1 test / 18 assertions) asserting each index name and exact column order. Suite **221 tests / 5157 assertions** across 44 classes; no routes, permissions, roles, views or tables changed (328 routes: 279 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables).
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `465c687`); GitHub Actions CI run `50525991296` passed all three jobs (`tests` 221/5157, `lint`, `static`).

36. Hardening pass 28 (2026-12-19): credential and session lifecycle revocation:
    - Added `App\Services\CredentialRevocationService` with `revokeAll(User $user, ?string $exceptSessionId = null)` transactionally deleting stored database sessions (optionally preserving the current id), revoking all Sanctum tokens and rotating `remember_token`, and `revokeTokens(User $user)` returning the revoked token count.
    - Wired revocation into admin password reset and 2FA reset (`users.manage`), status toggle suspension and user-update transition to `suspended`; audits record revoked session/token counts and self-suspension through user update is refused with 422. Profile password changes regenerate the current session and revoke other database sessions/tokens/remember token; disabling own non-privileged 2FA revokes API tokens while keeping browser sessions.
    - `EnsurePasswordIsCurrent` now exempts `logout` alongside `profile.password.*`, so forced-password-change sessions can sign out. Flash messages state what was revoked.
    - New `CredentialRevocationTest` (9 tests / 67 assertions). Suite **230 tests / 5224 assertions** across 45 classes; no routes, permissions, roles, migrations, tables or views changed (328 routes: 279 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables). K-56 updated for token/session revocation on 2FA disable/reset while retaining web-only enrolment/no WebAuthn/push/no recovery-code regeneration limits.
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `2e67039`); GitHub Actions CI run `50528731122` passed all three jobs (`tests` 230/5224, `lint`, `static`).

37. Hardening pass 29 (2026-12-20): two-factor recovery-code regeneration (K-56 narrowed):
    - Added `TwoFactorService::regenerateRecoveryCodes(User $user)` returning a fresh set of 8 plaintext recovery codes after replacing the bcrypt hashes in the encrypted `two_factor_recovery_codes` column; the TOTP secret is unchanged and old codes stop verifying immediately.
    - Added authenticated route `POST /profile/two-factor/recovery-codes` (`profile.two-factor.recovery-codes`) requiring `current_password` plus a valid TOTP or remaining recovery code through `TwoFactorService::verify()`, refusing accounts without enabled 2FA, throttling failed codes at 5 attempts/60 s per user+IP (`two-factor-regenerate:`), flashing the new codes once and auditing `auth.two_factor_recovery_codes_regenerated` / `auth.two_factor_recovery_codes_regenerate_failed`.
    - Added the regeneration form to `resources/views/profile/two-factor.blade.php` for enabled accounts, including privileged accounts (disabling remains blocked for privileged roles). Regeneration does not revoke sessions or API tokens.
    - Expanded `TwoFactorAuthenticationTest` from 14/261 to 19 tests / 326 assertions. Suite **235 tests / 5291 assertions** across 45 classes; 1 new web route (329 routes: 280 web + 47 API v1 + 2 callbacks); no permissions, roles, migrations, tables or dependencies changed (86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables). K-56 narrowed to web-only enrolment, no WebAuthn/push factor and optional 2FA for non-privileged users.
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `b17801a`); GitHub Actions CI run `50597947869` passed all three jobs (`tests` 235/5291, `lint`, `static`).

38. Hardening pass 30 (2026-12-20): audit CSV export row cap and cursor paging (K-57 partial):
    - Added `config('audit.export_max_rows')` from `AUDIT_EXPORT_MAX_ROWS` (default 10000, floored at 1) and documented it in `.env.example`. `GET /audit/export` validates optional `limit` (`1..cap`) and `after_id` (>=0) alongside the existing filters, fixes the snapshot upper bound (`max(id)`) before writing `audit.exported`, streams at most `limit` rows ordered by id, and sends `X-IEMS-Export-Limit`, `X-IEMS-Export-Truncated` and (only when more rows remain) `X-IEMS-Export-Next-After-Id`. The `audit.exported` values now record `limit`, `after_id`, `truncated` and `next_after_id`; the audit screen note displays the configured cap and paging hint.
    - Expanded `AuditLogExportAndRetentionTest` from 6/61 to 8 tests / 117 assertions (row cap, truncation headers, three-page cursor traversal without duplicates/omissions, audit values, `limit` override/validation, configuration floor, screen cap note). Suite **237 tests / 5347 assertions** across 45 classes; no routes, permissions, roles, migrations, tables or dependencies changed (329 routes: 280 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables). K-57 narrowed to prefix-based formula neutralisation, scheduler-dependent destructive pruning and backup-dependent recovery.
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `e6ec4bb`); GitHub Actions CI run `50599589835` passed all three jobs (`tests` 237/5347, `lint`, `static`).

39. Hardening pass 31 (2026-12-20): ZIP/Office archive entry scanning (K-58 narrowed):
    - `UploadScanner` now detects ZIP/Office Open XML containers by magic bytes, opens them with `ZipArchive` and fails closed when an archive cannot be inspected. New limits `uploads.limits.max_archive_entries` (default 1000) and `uploads.limits.max_archive_uncompressed_kb` (default 102400) are enforced against both declared entry sizes and actual streamed decompressed bytes.
    - Encrypted entries, nested ZIP archives, unsafe entry paths (absolute/drive paths, dot/empty segments, backslashes, control characters) and blocked script/executable entry extensions/segments are rejected. Decompressed entries are streamed in 64 KB chunks and scanned for EICAR and `<?php`/`<?=` script tags; rejections audit `security.upload_blocked` with the specific reason, and optional external scanning still runs afterwards fail-closed.
    - Expanded `FileUploadSafetyTest` from 6/87 to 8 tests / 121 assertions, including deflated compressed-entry script/EICAR detection (proving post-decompression scanning), blocked entry extensions, traversal, nested archives, clean ZIP/DOCX acceptance, infected DOCX rejection, entry-count/expansion limits and audit reasons. Suite **239 tests / 5381 assertions** across 45 classes; no routes, permissions, roles, migrations, tables, views or dependencies changed (329 routes: 280 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables). K-58 narrowed to no bundled antivirus engine, heuristic/signature detection, legacy OLE-sharing formats, public logos and optional external scanning.
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, feature commit `0692b35`, compressed-entry test commit `8538545`); GitHub Actions CI run `50601597981` passed all three jobs (`tests` 239/5381, `lint`, `static`).

40. Hardening pass 32 (2026-12-20): CSP violation report collection (K-59 narrowed):
    - `SecurityHeaders` now appends `report-uri /security/csp-report` and `report-to csp-endpoint` to the CSP and sends `Reporting-Endpoints: csp-endpoint="/security/csp-report"` on every response, including exception responses. New `config/security.php` holds the path, group, per-IP limit (60/min), body cap (65536 bytes), batch cap (20 entries) and log channel (`csp`).
    - Added unauthenticated `POST /security/csp-report` (`security.csp-report`) registered outside web/API middleware (no session, CSRF or tenant context) and throttled by the named `csp-reports` limiter. `CspReportService` accepts legacy `application/csp-report` objects and `application/reports+json` batches, ignores non-CSP report types, rejects unsupported types (415), malformed payloads (400) and oversized/excessive bodies (413), control-character-strips and length-caps whitelisted fields, logs `csp.violation` to the daily `csp` channel (`storage/logs/csp-YYYY-MM-DD.log`, warning level, 14 files) and writes no database rows or audits (204).
    - Expanded `SecurityHeadersTest` from 7/329 to 11 tests / 396 assertions (report directives/header, sanitised legacy logging, Reporting API batch filtering, malformed/oversized/excessive rejection, per-IP throttling). Suite **243 tests / 5448 assertions** across 45 classes; 1 new route (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report); no permissions, roles, migrations, tables, views or dependencies changed (86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables). K-59 narrowed to no report-only rollout, HTTPS-dependent HSTS, CSP not replacing output escaping and an unauthenticated but throttled/validated/log-only collector.
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `cad488c`); GitHub Actions CI run `50603673797` passed all three jobs (`tests` 243/5448, `lint`, `static`).

41. Hardening pass 33 (2026-12-20): database backup off-site copies (K-60 narrowed):
    - Added `App\Services\Backup\BackupOffsiteUploader` (`configuredDisk()`, `upload(string $localArchive, string $directory): string`) shared by `db:backup` and `backup:files`; it streams the local archive and its `.sha256` sidecar to the configured `BACKUP_OFFSITE_DISK`, checks `put()` results, and removes any partial remote archive/sidecar pair on failure while preserving the original exception.
    - `db:backup` accepts `--no-offsite` and, after local creation/prune/audit, uploads encrypted/plain dumps and sidecars under new `backup.offsite.database_path` (`BACKUP_OFFSITE_DATABASE_PATH`, default `backups/database`). Success audits `system.backup_uploaded` (`file`, `disk`, `remote`); failure audits `system.backup_offsite_failed` (`file`, `error`), exits non-zero and keeps the local backup. `backup:files` now uses the same uploader while keeping `system.files_backup_uploaded`, `BACKUP_OFFSITE_PATH` and prior behavior.
    - Expanded `DatabaseBackupTest` from 9/102 to 12 tests / 133 assertions (encrypted dump + sidecar uploaded with matching content/hash and audit; `--no-offsite`; missing-disk failure preserving local backup + failure audit). `FilesBackupTest` regression 3/69. Suite **246 tests / 5479 assertions** across 45 classes; no routes, permissions, roles, migrations, tables, views or dependencies changed (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report; 86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables). K-60 narrowed: off-site upload now covers both backup commands; remaining limits are legacy `IEMSENC1` authentication, unrecoverable key loss, manual database restore and an unverified real remote bucket (K-43).
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `45e8445`); GitHub Actions CI run `50648276792` passed all three jobs (`tests` 246/5479, `lint`, `static`).

42. Hardening pass 34 (2026-12-20): CSP report-only mode and trusted proxy HTTPS detection (K-59 narrowed):
    - `config/security.php` adds `csp.report_only` from `CSP_REPORT_ONLY` (default false). `SecurityHeaders::apply()` clears any existing CSP header and emits `Content-Security-Policy-Report-Only` with the same policy, nonce and `report-uri`/`report-to` directives when report-only is enabled, otherwise `Content-Security-Policy`; `Reporting-Endpoints` is still sent and exception responses follow the same switch. Added `SecurityHeaders::reportOnly()`.
    - New `config/trustedproxy.php` reads `TRUSTED_PROXIES` (comma-separated proxy IPs; empty means none) into Laravel's global `TrustProxies` middleware. A configured proxy forwarding `X-Forwarded-Proto: https` makes the request HTTPS so HSTS is emitted; spoofed forwarded headers from untrusted peers are ignored. `.env.example` documents both optional variables as comments.
    - Expanded `SecurityHeadersTest` from 11/396 to 13 tests / 427 assertions (report-only mode on app and error responses with full policy/no enforcing header; trusted proxy HTTPS HSTS vs untrusted spoofed and unconfigured proxy). Suite **248 tests / 5510 assertions** across 45 classes; no routes, permissions, roles, migrations, tables, views or dependencies changed (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report; 86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables). K-59 narrowed: remaining limits are correct reverse-proxy configuration, JS progressive enhancement, output escaping and the unauthenticated but throttled/validated/log-only report collector.
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `f881fd9`); GitHub Actions CI run `50650219102` passed all three jobs (`tests` 248/5510, `lint`, `static`).

43. Hardening pass 35 (2026-12-20): API token expiry, ability enforcement and pruning:
    - `config/sanctum.php` reads `SANCTUM_TOKEN_EXPIRATION` (minutes, default 43200 = 30 days; 0 disables) into `sanctum.expiration`. `Api\AuthController::login` computes the explicit expiry, issues tokens with ability `api` and returns `expires_at` in the login JSON; the token list already reports `expires_at`.
    - Registered `abilities` as an alias for Sanctum's `CheckAbilities` middleware in `bootstrap/app.php` and applied `abilities:api` to the authenticated `/api/v1` group (after `auth:sanctum`), so tokens without the `api` ability receive 403 and expired tokens receive 401 while role permissions and tenant isolation still apply. Tests using `Sanctum::actingAs()` now pass `['api']`.
    - Scheduled `sanctum:prune-expired --hours=24` daily at 02:30 in `routes/console.php` to remove tokens expired for more than a day while retaining active tokens.
    - Expanded `ApiV1Test` from 13/150 to 16 tests / 161 assertions (ability rejection, expired-token rejection and pruning, login-issued expiry). Suite **251 tests / 5521 assertions** across 45 classes; no routes, permissions, roles, migrations, tables, views or dependencies changed (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report; 86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables).
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `3f2fbd6`); GitHub Actions CI run `50658525786` passed all three jobs (`tests` 251/5521, `lint`, `static`).

44. Hardening pass 36 (2026-12-21): physical-library renewals, copy status lifecycle and PDF label sheets (K-55 narrowed):
    - Migration `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables.php` adds `library_titles.max_renews` (unsigned smallint default 2, validated 0-10) and `library_loans.renewal_count` (unsigned smallint default 0), `last_renewed_at`, `lost_at` and `lost_by` (nullable FK to users, null on delete), with full rollback; verified on SQLite (`migrate:fresh`, `migrate:rollback --step=1`, `migrate`) because local MariaDB was not running during this pass.
    - `LibraryService::renewLoan()` transactionally renews active, non-overdue loans while `renewal_count < max_renews`, extending `due_date` from the current due date by `loan_days`, incrementing `renewal_count` and setting `last_renewed_at`; returned, lost or overdue loans and exhausted limits are rejected. `Library\CirculationController@renewLoan` (`POST /library/loans/{loan}/renew`, `library.loans.renew`, `library.loans.manage`) enforces tenant scope and audits `library.loan_renewed`.
    - `LibraryService::updateCopyStatus()` transitions copies across staff-settable `available|lost|damaged|withdrawn` statuses (direct `on_loan` rejected); an on-loan copy must be returned before `damaged`/`withdrawn` but may be marked `lost`, which closes the active loan as `lost` (`lost_at`/`lost_by`), creates an unpaid `library_fine` invoice only for overdue days (no replacement fee), and allows lost copies to be restored to `available`. `Library\CatalogueController@updateCopyStatus` (`POST /library/copies/{copy}/status`, `library.copies.status`, `library.catalogue.manage`) audits `library.copy_status_changed` plus `library.loan_marked_lost`/`library.fine_invoiced` when applicable.
    - `GET /library/labels` (`library.labels.pdf`, `library.catalogue.manage`) returns a DomPDF A4 sheet of Code 128B + QR (`IEMS:CP:{copyId}`) labels for all school copies or one `title_id` (empty or cross-school 404); `SecurityHeadersTest` excludes `library/pdf` from the CSP style scan like other PDF/email views. Catalogue/circulation/label views expose renew and status controls, label-sheet links and recent lost loans; sidebar `library.labels.*` keeps the catalogue section active; new controls carry accessible labels.
    - Expanded `LibraryCatalogueAndLendingTest` from 3/169 to 6 tests / 262 assertions (renewal limit/overdue/tenant scope, copy status transitions and lost-loan fine workflow, PDF label sheet/tenant 403/404); `AccessibilityTest` 12/1352; `SecurityHeadersTest` 13/427. Suite **254 tests / 5618 assertions** across 45 classes; 3 new web routes (333 routes: 283 web + 47 API v1 + 2 callbacks + 1 CSP report); 1 new application migration (23 migrations: 20 application + 3 framework; 91 tables); 86 permissions; 17 roles; no dependency changes.
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean and `view:cache` compiled. Pushed to `astawus/astu` (`main`, commit `f059ec4`); GitHub Actions CI run `50712169627` passed all three jobs (`tests` 254/5618, `lint`, `static`).

45. Hardening pass 37 (2026-12-21): read-only library API and portal loan listings (K-55 narrowed):
    - New `Api\LibraryController` serves `GET /api/v1/library/titles` and `/titles/{title}` (`lms.view`; filters `q`, `category`, `available_only`; pagination default 15/max 100; `copies_count`/`available_copies_count`; cross-school 404) and `GET /api/v1/library/loans` and `/loans/{loan}` (`library.loans.manage`; filters `status`, `student_id`, `overdue`, `q`; pagination default 15/max 100; cross-school 404).
    - New `LibraryTitleResource`, `LibraryCopyResource` and `LibraryLoanResource` expose catalogue/copy details and, for loans, computed `is_overdue`, `days_overdue`, `estimated_fine`, `can_renew`, `renewal_count`, `max_renews`, staff actors and a read-only linked `fine_invoice` summary without mutating invoice/payment status.
    - `Api\PortalController` adds `GET /api/v1/portal/student/library-loans` and `GET /api/v1/portal/parent/children/{student}/library-loans` (student link 403, linked-child 403, cross-school child 404; optional validated `status` filter; `per_page` default 20/max 100; newest first; `summary` active/overdue/estimated-fine total); 6 new API v1 routes (339 total: 283 web + 53 API v1 + 2 callbacks + 1 CSP report); no migration, table, permission, role, view or dependency changes (23 migrations: 20 application + 3 framework; 91 tables; 86 permissions; 17 roles).
    - Expanded `LibraryCatalogueAndLendingTest` from 6/262 to 8 tests / 438 assertions; `AccessibilityTest` 12/1352; `SecurityHeadersTest` 13/427; `ApiV1Test` 16/161. Suite **256 tests / 5794 assertions** across 45 classes. K-55 narrowed to no replacement-price fee for lost copies and no daily overdue fine accrual.
    - Root docs synced; `vendor/bin/pint --dirty --format agent` clean, `node --check public/assets/app.js` clean; no view/source-code change to recompile except docs sync. Pushed to `astawus/astu` (`main`, commit `46cdf46`); GitHub Actions CI run `50715632889` passed all three jobs (`tests` 256/5794, `lint`, `static`).

## 6. What is deliberately NOT done

See `KNOWN_ISSUES.md` for the full list with IDs. Summary:

- Live Ethio telecom/Afromessage SMS credentials/delivery and official provider payload
  formats (K-01); live SMS works only through adapters + fakes, local sandbox mode records
  `sandbox_accepted`, signed delivery receipts are implemented and simulated locally.
- Live Telebirr/CBE Birr/eBirr credentials and provider-specific wire formats/signature
  schemes (K-03/K-52); local gateway contract, sandbox driver, pending-only portal web and
  API initiation, signed callbacks/quarantine and flag-only reconciliation are implemented
  and tested.
- Live bulk SMS delivery remains blocked with K-01; campaign scheduling, per-school
  opt-in/rate controls and the campaign composer/audience filters/segment counter/draft/
  dispatch/status history are implemented (passes 8-9) and dispatch through the provider
  `sendBulk` contract. Scheduled campaigns depend on the Laravel scheduler running every
  minute (`schedule:work` or cron `schedule:run`).
- Automatic ledger/invoice adjustments for approved refunds or scholarships (administrative
  records by specification; refundable balance is reserved only).
- K-43 deliberately skipped for now: real SMTP delivery and real remote off-site backup
  storage are not exercised here (no credentials); email defaults to the honest
  `unconfigured` log state and off-site upload uses `Storage::fake` in tests/requires
  `BACKUP_OFFSITE_DISK`.
- Native mobile/PWA client (F-24) — API v1 now exists for it — multi-language UI, seeded
  demo data, OpenAPI spec. CSV import for marks and guardians remains future (the student CSV
  wizard was implemented in pass 13).
- Database dumps are encrypted at rest by default (`db:backup` writes `.sql.enc`/`.sqlite.enc` with `.sha256` sidecars; `--no-encrypt`/`BACKUP_DB_ENCRYPT=false` opts out) using authenticated `IEMSENC2` AES-256-GCM frames; `backup:verify`/`backup:decrypt` authenticate before output and reject tampering/truncation/trailing data. Legacy `IEMSENC1` AES-256-CBC archives remain readable but have no authenticated MAC (sidecar-only integrity). Losing the key makes backups unrecoverable, and loading a dump into MariaDB/SQLite is still manual (K-60). Off-site upload covers both `db:backup` database dumps and `backup:files` archives when `BACKUP_OFFSITE_DISK` is configured (K-43).

## 7. Recommended next steps (in order)

1. Refresh the route surface when changing routes and update `API_DOCUMENTATION.md` /
   `USER_ROLES_AND_PERMISSIONS.md`.
2. When Ethio telecom SMS credentials/authorization arrive: configure live integration in
   Settings, align provider-specific receipt payload/signature mapping in adapters if needed
   (override `HandlesSmsCallbacks`), register `POST /sms/callback/{provider}` with the
   provider, and test with real phones (`SMS_INTEGRATION_GUIDE.md` §5-7).
3. When Telebirr/CBE Birr/eBirr credentials and official API docs arrive: configure live
   `base_url`/`initiate_path`/`verify_path` in Settings, subclass/extend
   `HttpPaymentGateway` for provider wire formats/signatures, register
   `POST /payments/callback/{provider}`, verify `payments:reconcile` response parsing, and
   validate the portal web initiation flow against the real gateway redirect (the web UI
   exists since pass 10). Never add automatic payment verification without an explicit,
   audited setting; callbacks stay pending-only.
4. Live bulk SMS delivery (F-18 remaining) waits on K-01 credentials; scheduling and
   per-school opt-in/rate controls are implemented (pass 9).
5. Deferred verification when ready: K-43 live SMTP/off-site backups. K-44 is closed
   (GitHub CI passes on `astawus/astu`); optionally add a MariaDB service job and
   database-service checks to `.github/workflows/ci.yml`.
6. Optional expansion: mobile/PWA client (F-24) against `/api/v1`, OpenAPI spec, localization,
   accessibility follow-up (pass 23 delivered the keyboard/label/landmark baseline; pass 24
   added GET filter labels, chart data alternatives and mobile sidebar focus trapping; pass 25
   labelled all 439 non-GET form controls including inline row actions; remaining WCAG
   audit/contrast and PDF accessibility are K-61), remaining performance work (pass 26
   delivered batched result/attendance aggregates, analytics/promotion N+1 removal, guardian
   relation reuse and streamed report exports; pass 27 added nine composite query-path
   indexes with schema coverage tests; real-volume `EXPLAIN`/workload tuning, caching and
   queue monitoring F-41/F-44/F-45 remain; pass 28 hardened credential/session revocation
   without route or schema changes; pass 29 added profile recovery-code regeneration with one
   new web route and no schema changes; pass 30 added audit CSV export row caps and cursor
   paging with no route or schema changes; pass 31 added ZIP/Office archive entry scanning
   with no route or schema changes; pass 32 added a CSP report endpoint with no schema
   changes; pass 33 added database backup off-site uploads with no route or schema changes; pass 34 added `config/trustedproxy.php` and optional `CSP_REPORT_ONLY`/`TRUSTED_PROXIES` env settings with no route or schema changes; pass 35 added API token expiry/ability enforcement and scheduled pruning with no route or schema changes; pass 36 added one application migration and three library web routes with no dependency changes), and CSV imports for marks/guardians.
7. After seeding on MariaDB, note that `AccessControlSeeder` is idempotent; re-run it after
   permission catalogue changes (pass 8 added `sms.campaigns`; pass 10 added
   `staff.attendance.lock`, `staff.attendance.correct` and `staff.attendance.approve`,
   catalogue then 81; pass 11 changed grants only - `finance_officer` gained
   `finance.configure` and `principal` gained `messages.oversight`; passes 12 and 13 made no
   permission changes; pass 14 added `timetable.substitutions` and `exams.invigilation` and
   granted them to `academic_director` plus `exams.invigilation` to `exam_officer`, so
   re-run the seeder on existing databases - catalogue then 83 permissions; pass 15 added
   `library.catalogue.manage` and `library.loans.manage`, granted both to `librarian`, so
   re-run the seeder on existing databases - catalogue now 85 permissions; pass 16 made no
   permission or role changes; pass 17 added `audit.export`, granted to `multi_school_admin`,
   `principal` and `ict_admin`, so re-run the seeder on existing databases - catalogue now
   86 permissions; pass 36, pass 35, pass 34, pass 33, pass 32, pass 31, pass 30, pass 29, pass 28, pass 27, pass 26, pass 25, pass 24, pass 23 and pass 22 made no permission or role changes).
8. Keep `BACKUP_ENCRYPTION_KEY` (or `APP_KEY` if unset) backed up separately — encrypted backups cannot be restored without it (new backups are authenticated `IEMSENC2`; rewrite legacy `IEMSENC1` archives during drills). Rotating `APP_KEY` also invalidates
   encrypted `integrations.config` secrets and the encrypted two-factor secrets/recovery
   codes on `users` (affected users must have an administrator reset their 2FA and re-enrol);
   Sanctum tokens are unaffected (hashed).

## 8. Verification log (last session)

| Command | Result |
| --- | --- |
| `php artisan test --compact` | 256 passed, 5794 assertions (45 classes, ~270 s); `LibraryCatalogueAndLendingTest` 8/438 (pass 37; was 6/262 in pass 36 and 3/169 in pass 15), `ApiV1Test` 16/161 (pass 35; was 13/150), `SecurityHeadersTest` 13/427 (pass 34; was 11/396), `AccessibilityTest` 12/1352 (pass 36; was 12/1346), `FileUploadSafetyTest` 8/121 (was 6/87), `TimetableSubstitutionsAndInvigilationTest` 2/137, `StudentImportWizardTest` 4/91, `NotificationInboxTest` 4/81, `AdministrationSurfacesTest` 3/62, `PaymentSandboxWebhookTest` 12/218, `StaffAttendanceAndLeaveTest` 6/138 |
| `php artisan route:list --except-vendor --json` | 339 non-vendor routes (283 web + 53 API v1 + 2 callbacks + 1 CSP report); pass 37 added 6 API v1 routes (`api.v1.library.titles.index/show`, `api.v1.library.loans.index/show`, `api.v1.portal.student.library-loans`, `api.v1.portal.parent.library-loans`); pass 36 added 3 web routes (`library.loans.renew`, `library.copies.status`, `library.labels.pdf`); pass 35 and pass 34 made no route changes; pass 32 added `POST security/csp-report`; pass 31, pass 30, pass 28, pass 27, pass 26, pass 25, pass 24, pass 23, pass 22, pass 21 and pass 20 made no route changes except pass 29 added 1 web route (pass 17 added 1 web route `audit.export`) |
| `php artisan migrate --force` (local MariaDB) | 23 migrations total (20 application + 3 framework), 91 tables; pass 37 made no migration changes; pass 36 added `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables` (verified on SQLite `migrate:fresh`, `migrate:rollback --step=1`, `migrate`; local MariaDB was not running during pass 36/37); pass 35, pass 34, pass 33, pass 32, pass 31, pass 30, pass 29 and pass 28 made no migration changes; pass 27 added `2026_12_19_184145_add_query_path_indexes` (nine composite indexes; applied/rolled back/re-applied cleanly on local MariaDB); pass 26, pass 25, pass 24, pass 23, pass 22, pass 21, pass 20, pass 19 and pass 18 made no migration changes (pass 16 added 4 `users` 2FA columns via `2026_12_17_194719_add_two_factor_columns_to_users_table`) |
| `php artisan migrate:fresh` / `migrate:rollback --step=1` / `migrate` (SQLite, pass 36) | `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables` applied fresh, rolled back cleanly and re-applied; 23 migrations, 91 tables unchanged in count |
| `php artisan db:seed --class=AccessControlSeeder` (local) | 86 permissions, 17 roles (idempotent; pass 37, pass 36, pass 35, pass 34, pass 33, pass 32, pass 31, pass 30, pass 29, pass 28, pass 27, pass 26, pass 25, pass 24, pass 23, pass 22, pass 21, pass 20, pass 19 and pass 18 made no permission or role changes; pass 17 added `audit.export` granted to `multi_school_admin`, `principal` and `ict_admin`; `school_admin`/`super_admin` via wildcard) |
| `php artisan schedule:list` | `db:backup` daily 01:30 (encrypted dumps), `backup:files` daily 01:45, `payments:reconcile` hourly at :15, `audit:prune` daily 02:15, `sms:dispatch-scheduled` every minute, `sanctum:prune-expired --hours=24` daily 02:30 (pass 35) |
| `php artisan view:cache` then `view:clear` | Compiled successfully after pass 36 (new/changed library catalogue, circulation, label and PDF label views; pass 37 made no view changes; pass 30 added audit cap note; pass 29 recovery-regeneration form; pass 25 added non-GET labels, pass 19 added nonced scripts, pass 22 moved inline styles to app.css) |
| `vendor/bin/pint --format agent <changed files>` | Passed (pass 37, pass 36, pass 35, pass 34, pass 33, pass 32, pass 31, pass 30, pass 29, pass 28, pass 27, pass 26, pass 25, pass 24, pass 23, pass 22, pass 21 and pass 20: `--dirty` clean) |
| `php artisan test --compact tests/Feature/DatabaseBackupTest.php` | 12 passed, 133 assertions (pass 33; was 9/102 in pass 21 and 8/93 in pass 20) |
| `php artisan test --compact tests/Feature/FilesBackupTest.php` | 3 passed, 69 assertions (pass 21, updated `IEMSENC2` header assertion; was 3/69 in pass 20) |
| Local MariaDB backup drill (2026-12-19, pass 20) | `db:backup` with `DB_DUMP_BINARY=C:\xampp\mysql\bin\mysqldump.exe` produced `iems-*.sql.enc` (254,696 bytes) + `.sha256`; `backup:verify --checksum` decrypted OK; `backup:decrypt --output` wrote a readable 254,667-byte MariaDB dump |
| `php artisan list --raw` | `backup:decrypt`, `backup:files`, `backup:restore-files`, `backup:verify` and `db:backup` all registered |
| `php artisan test --compact tests/Feature/DashboardRoutingTest.php` | 5 passed, 55 assertions (2026-12-19 dashboard fix) |
| `php artisan test --compact tests/Feature/SecurityHeadersTest.php` | 13 passed, 427 assertions (pass 34; pass 36 still excludes PDF/email views; was 11/396 in pass 32, 7/329 in pass 22 and 5/87 in pass 19) |
| `php artisan test --compact tests/Feature/AccessibilityTest.php` | 12 passed, 1352 assertions (pass 36; was 12/1346 in pass 25 and 10/503 in pass 24) |
| `php artisan test --compact tests/Feature/LibraryCatalogueAndLendingTest.php` | 8 passed, 438 assertions (pass 37; was 6/262 in pass 36 and 3/169 in pass 15) |
| `php artisan test --compact tests/Feature/QueryEfficiencyTest.php` | 4 passed, 25 assertions (pass 26; steady-state query counts for analytics risk, promotion review, guardian loading and streamed export) |
| `php artisan test --compact tests/Feature/QueryIndexCoverageTest.php` | 1 passed, 18 assertions (pass 27; asserts nine composite query-path index names and exact column order) |
| `php artisan test --compact tests/Feature/TwoFactorAuthenticationTest.php` | 19 passed, 326 assertions (pass 29; was 14/261 in pass 16) |
| `php artisan test --compact tests/Feature/CredentialRevocationTest.php` | 9 passed, 67 assertions (pass 28; admin reset/2FA reset/suspension revocation, self-suspend 422, profile password and own 2FA disable behavior, forced-password logout, service keep-current-session) |
| `php artisan migrate:rollback --step=1 --force` then `php artisan migrate --force` (local MariaDB) | Pass 27 migration rolled back and re-applied cleanly; supporting FK index recreated on rollback and redundant single-column FK indexes removed after re-apply |
| `node --check public/assets/app.js` | Passed (pass 36, pass 35, pass 34, pass 33, pass 32, pass 31, pass 30, pass 29, pass 28, pass 27 and pass 26 rechecked; pass 24 sidebar dialog/focus-trap script changes; unchanged in pass 25) |
| `php artisan test --compact tests/Feature/FileUploadSafetyTest.php` | 8 passed, 121 assertions (pass 31; was 6/87 in pass 18) |
| `php artisan test --compact tests/Feature/AuditLogExportAndRetentionTest.php` | 8 passed, 117 assertions (pass 30; was 6/61 in pass 17) |
| `php artisan test --compact tests/Feature/TwoFactorAuthenticationTest.php` | 14 passed, 261 assertions (pass 16) |
| `php artisan test --compact tests/Feature/ApiV1Test.php` | 16 passed, 161 assertions (pass 35; was 13/150 in pass 16) |
| `php artisan test --compact tests/Feature/StudentImportWizardTest.php tests/Feature/StudentRecordsAndAnnouncementsTest.php` | 6 passed, 182 assertions (legacy import/export remains green) |
| GitHub Actions CI run `49970976489` (`astawus/astu`, `main`) | Pass 12 CI (historical): all three jobs passed (`tests` 149/2462, `lint`, `static`) |
| GitHub Actions CI run `49973652067` (`astawus/astu`, `main`, commit `c79c672`) | Pass 13 CI (historical): all three jobs passed (`tests` 153 passed / 2553 assertions, `lint`, `static`) |
| GitHub Actions CI run `50114487091` (`astawus/astu`, `main`, commit `975a775`) | Pass 14 CI (historical): all three jobs passed (`tests` 155 passed / 2690 assertions, `lint`, `static`) |
| GitHub Actions CI run `50137574478` (`astawus/astu`, `main`, commit `9ec5406`) | Pass 15 CI: all three jobs passed (`tests` 158 passed / 2859 assertions, `lint`, `static`) |
| GitHub Actions CI run `50222004195` (`astawus/astu`, `main`, commit `c75dfbf`) | Pass 16 CI: all three jobs passed (`tests` 172 passed / 3121 assertions, `lint`, `static`) |
| GitHub Actions CI run `50224255588` (`astawus/astu`, `main`, commit `4db29cb`) | Pass 17 CI: all three jobs passed (`tests` 178 passed / 3182 assertions, `lint`, `static`) |
| GitHub Actions CI run `50372023461` (`astawus/astu`, `main`, commit `53a80d4`) | Pass 18 CI: all three jobs passed (`tests` 184 passed / 3269 assertions, `lint`, `static`) |
| GitHub Actions CI run `50372463780` (`astawus/astu`, `main`, commit `16569f5`) | Pass 18 docs-only CI: all three jobs passed |
| GitHub Actions CI run `50386256365` (`astawus/astu`, `main`, commit `e628589`) | Pass 19 CI: all three jobs passed (`tests` 189 passed / 3356 assertions, `lint`, `static`) |
| Local XAMPP verification (2026-12-19) | `GET http://localhost/iems/public/` returned 200 with nonce CSP; tinker resolved user `admin` (`super_admin`) to `platform.dashboard` -> `http://localhost/iems/public/platform/dashboard`; route list contains all six dashboard routes |
| GitHub Actions CI run `50389841652` (`astawus/astu`, `main`, commit `816adb1`) | Post-pass 19 dashboard routing fix CI: all three jobs passed (`tests` 194 passed / 3411 assertions, `lint`, `static`) |
| GitHub Actions CI run `50440431297` (`astawus/astu`, `main`, commit `a653a02`) | Pass 20 CI: all three jobs passed (`tests` 198 passed / 3492 assertions, `lint`, `static`) |
| GitHub Actions CI run `50441764310` (`astawus/astu`, `main`, commit `8865489`) | Pass 21 CI: all three jobs passed (`tests` 199 passed / 3501 assertions, `lint`, `static`) |
| GitHub Actions CI run `50444043883` (`astawus/astu`, `main`, commit `5744c0e`) | Pass 22 CI: all three jobs passed (`tests` 201 passed / 3743 assertions, `lint`, `static`) |
| GitHub Actions CI run `50446205929` (`astawus/astu`, `main`, commit `b4a4993`) | Pass 23 CI: all three jobs passed (`tests` 208 passed / 4102 assertions, `lint`, `static`) |
| GitHub Actions CI run `50502133691` (`astawus/astu`, `main`, commit `18ee075`) | Pass 24 CI: all three jobs passed (`tests` 211 passed / 4246 assertions, `lint`, `static`) |
| GitHub Actions CI run `50504858075` (`astawus/astu`, `main`, commit `516507f`) | Pass 25 CI: all three jobs passed (`tests` 213 passed / 5089 assertions, `lint`, `static`) |
| GitHub Actions CI run `50514210327` (`astawus/astu`, `main`, commit `eaae8c4`) | Pass 26 CI: all three jobs passed (`tests` 220 passed / 5139 assertions, `lint`, `static`) |
| GitHub Actions CI run `50525991296` (`astawus/astu`, `main`, commit `465c687`) | Pass 27 CI: all three jobs passed (`tests` 221 passed / 5157 assertions, `lint`, `static`) |
| GitHub Actions CI run `50528731122` (`astawus/astu`, `main`, commit `2e67039`) | Pass 28 CI: all three jobs passed (`tests` 230 passed / 5224 assertions, `lint`, `static`) |
| GitHub Actions CI run `50597947869` (`astawus/astu`, `main`, commit `b17801a`) | Pass 29 CI: all three jobs passed (`tests` 235 passed / 5291 assertions, `lint`, `static`) |
| GitHub Actions CI run `50599589835` (`astawus/astu`, `main`, commit `e6ec4bb`) | Pass 30 CI: all three jobs passed (`tests` 237 passed / 5347 assertions, `lint`, `static`) |
| GitHub Actions CI run `50601597981` (`astawus/astu`, `main`, commit `8538545`; feature commit `0692b35`) | Pass 31 CI: all three jobs passed (`tests` 239 passed / 5381 assertions, `lint`, `static`) |
| GitHub Actions CI run `50603673797` (`astawus/astu`, `main`, commit `cad488c`) | Pass 32 CI: all three jobs passed (`tests` 243 passed / 5448 assertions, `lint`, `static`) |
| GitHub Actions CI run `50648276792` (`astawus/astu`, `main`, commit `45e8445`) | Pass 33 CI: all three jobs passed (`tests` 246 passed / 5479 assertions, `lint`, `static`) |
| GitHub Actions CI run `50650219102` (`astawus/astu`, `main`, commit `f881fd9`) | Pass 34 CI: all three jobs passed (`tests` 248 passed / 5510 assertions, `lint`, `static`) |
| GitHub Actions CI run `50658525786` (`astawus/astu`, `main`, commit `3f2fbd6`) | Pass 35 CI: all three jobs passed (`tests` 251 passed / 5521 assertions, `lint`, `static`) |
| GitHub Actions CI run `50712169627` (`astawus/astu`, `main`, commit `f059ec4`) | Pass 36 CI: all three jobs passed (`tests` 254 passed / 5618 assertions, `lint`, `static`) |
| GitHub Actions CI run `50715632889` (`astawus/astu`, `main`, commit `46cdf46`) | Pass 37 CI: all three jobs passed (`tests` 256 passed / 5794 assertions, `lint`, `static`) |
| Strict UTF-8 scan of edited markdown docs | All clean (0 invalid sequences / U+FFFD; pass 37 docs re-scan clean) |
| `php artisan storage:link` | Link created (earlier session) |

## 9. Demo seed note

There is **no demo-data seeder** beyond the RBAC/admin seed. To explore the UI, register a
school as `admin` and create academic years/grades/sections/subjects; tests show how to
build fixtures quickly via factories/helpers.
