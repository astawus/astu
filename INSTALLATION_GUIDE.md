# IEMS — Installation Guide

This guide installs IEMS on Windows with XAMPP (the environment this build was developed
and verified in) and documents a Linux/production installation as well.

## 1. Requirements

| Component | Minimum | Verified in this build |
| --- | --- | --- |
| PHP | 8.3 | 8.3.37 |
| Database | MySQL 8 / MariaDB 10.4+ | MariaDB 10.11.19 (XAMPP) |
| Composer | 2.x | 2.9 |
| Web server | Apache 2.4 (XAMPP) or `php artisan serve` | Apache via XAMPP |
| Node.js / npm | **Not required at runtime** (optional Node for pass 55 SDK/PWA JS tests, which skip when Node is absent) | — |

Required PHP extensions (all standard in XAMPP except as noted):

`openssl`, `pdo`, `pdo_mysql`, `mbstring`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`,
`curl`, `bcmath`, `gd`, `intl`, `zip`, `sodium`.

Verify with:

```powershell
C:\xampp\php\php.exe -m
```

If `intl`, `gd`, `zip` or `sodium` are missing, uncomment them in `C:\xampp\php\php.ini`
(remove the leading `;`) and restart Apache/PHP.

## 2. Windows / XAMPP installation

### 2.1 Start MariaDB

XAMPP's MariaDB is not started automatically in this environment. Either start it from the
XAMPP Control Panel or run:

```powershell
C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini --standalone
```

Leave that terminal open while working. (First run of the schema on a cold local MariaDB can
take several minutes; migrations execute slowly on this machine.)

### 2.2 Create the database

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS iems CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

The default XAMPP `root` account has no password. If you set one, use it in `.env` below.

### 2.3 Get the code and dependencies

```powershell
cd C:\xampp\htdocs
# place the project at C:\xampp\htdocs\iems
cd iems
C:\xampp\php\php.exe C:\xampp\php\composer.phar install
```

### 2.4 Configure the environment

```powershell
Copy-Item .env.example .env
C:\xampp\php\php.exe artisan key:generate
```

Edit `.env` and set at least:

```dotenv
APP_NAME="Integrated Education Management System"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost/iems/public

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=iems
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
```

`QUEUE_CONNECTION=database` is required for absence SMS delivery; with `sync` the SMS job runs
inline (acceptable for development, not for production).

`.env.example` now ships with the IEMS defaults shown above (MariaDB database `iems`,
`APP_URL=http://localhost/iems/public`, database sessions/cache/queue) plus optional operations
keys such as `AUDIT_RETENTION_DAYS` (default `365`; minimum `30` unless `--force`) and a
commented optional `ANALYTICS_CACHE_TTL` (analytics dashboard/API overview cache seconds, default `300`;
`0` disables caching; normal Eloquent writes invalidate the school's cached summary).
Copy it to `.env`, run `php artisan key:generate`, and adjust
credentials for your environment.

### 2.5 Migrate, seed and link storage

```powershell
C:\xampp\php\php.exe artisan migrate --force
C:\xampp\php\php.exe artisan db:seed --force
C:\xampp\php\php.exe artisan storage:link
```

- `migrate` creates 36 migrations in total (33 application plus the 3 framework ones) -
  99 tables in total including framework/Sanctum tables.
- `db:seed` runs `DatabaseSeeder` → `AccessControlSeeder`: 89 permissions, 17 roles and one
  platform super administrator (re-run `db:seed --class=AccessControlSeeder` on an existing
  database after upgrading so new permission grants such as pass 17 `audit.export`, pass 39
  `platform.queue.manage`, pass 49 `reports.custom` and pass 51 `finance.adjust` are applied;
  pass 19 and pass 18 made no permission or role
  changes; pass 20, pass 21, pass 22, pass 23,
  pass 24, pass 25, pass 26, pass 27, pass 28, pass 29, pass 30, pass 31, pass 32, pass 33, pass 34, pass 35, pass 36, pass 37 and pass 38 made no
  permission or role changes; pass 39 adds `platform.queue.manage` granted to `super_admin`
  via wildcard and `multi_school_admin` via `platform.*` only, no school roles; passes 40
  and 41 make no permission or role changes; pass 49 adds `reports.custom`; pass 50 makes
  no permission/role changes; pass 51 adds `finance.adjust` granted to `finance_officer`
  plus `school_admin`/`super_admin` wildcards).
- Optional local sample data (pass 69): run the manual, production-guarded, idempotent
  `php artisan db:seed --class=AbadirSecondarySchoolSeeder --no-interaction` and
  `php artisan db:seed --class=AbokerSecondarySchoolSeeder --no-interaction` (neither is part
  of `DatabaseSeeder`). Abadir creates **Abadir Secondary School** (`ABADIR`) with 15 school
  demo users plus a platform admin, 30 students, 8 teachers, guardians, courses, exams,
  finance, attendance, timetable, library and announcements, using local demo credentials
  `<username>@abadir.school.test` / `Abadir@Demo2026`. Aboker creates **Aboker Secondary
  School** (`ABOKER`) with its own Sidama/Hawassa branding, `aboker.*` accounts and
  `<username>@aboker.school.test` / `Aboker@Demo2026`. Both share
  `SeedsAnalyticsDemoData` (matching historical/current terms, enrollments, published exams,
  attendance, LMS, promotions) so analytics/comparison/regression/M&E screens have ready
  data; privileged demo accounts still require TOTP 2FA enrolment.
- `storage:link` is **required**: school logos and ID-card images are served from
  `public/storage`. Without the link those images return 404.
- Security headers (CSP with per-request nonce, `style-src 'self'`, `report-uri`/`report-to`
  and `Reporting-Endpoints`; `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`,
  `Permissions-Policy`, COOP, and HSTS on HTTPS requests) are emitted by the application
  (`SecurityHeaders` middleware); do not duplicate conflicting CSP headers in the web server.
  CSP violation reports are accepted at `POST /security/csp-report` and logged to the daily
  `csp` channel (`storage/logs/csp-YYYY-MM-DD.log`, 14 files); tuning lives in
  `config/security.php` (report path/group, 60 reports/min/IP, 65536-byte body cap, 20
  entries per batch) - ensure `storage/logs` is writable. Pass 34 adds optional
  `CSP_REPORT_ONLY=true` (serves the full policy as `Content-Security-Policy-Report-Only`
  during rollout) and `TRUSTED_PROXIES` (comma-separated reverse-proxy IPs read by
  `config/trustedproxy.php` so forwarded HTTPS from those proxies enables HSTS while
  untrusted forwarded headers are ignored); leave `TRUSTED_PROXIES` empty when traffic
  reaches the app directly. Pass 35 adds `SANCTUM_TOKEN_EXPIRATION` (minutes, default 43200 =
  30 days; `0` disables), so login-issued tokens carry the `api` ability and an explicit
  `expires_at` (returned in the login JSON); authenticated `/api/v1` requests require the
  `api` ability (403 otherwise) and reject expired tokens (401), while `sanctum:prune-expired
  --hours=24` runs daily at 02:30 to delete tokens expired for more than a day. Pass 36
  adds the library renewal/lost-column migration and PDF label-sheet views with no new
  environment variables. Pass 37 adds read-only library/portal API v1 endpoints with no
  new environment variables or configuration keys. Pass 38 adds the library replacement
  fee/daily accrual migration and scheduled `library:accrue-fines` (daily 02:00) with no
  new environment variables; title `replacement_fee`/`accrue_fines_daily` settings are
  stored per title and remain subject to manual finance payment verification. Pass 39 adds
  platform-only Queue health monitoring and failed-job retry/forget controls using the
  existing `jobs`/`failed_jobs` tables and `platform.queue.manage` permission with no new
  environment variables or configuration keys. Pass 43 adds the scheduled read-only
  `queue:health` check (`--json`, `--pending-minutes=15`, `--failed-threshold=1`,
  `--fail-on-warning`) every 15 minutes, logging warnings without changing queue state and
  using the existing queue configuration. Pass 44 caches the reports index summary under
  the existing `ANALYTICS_CACHE_TTL` and per-school generation with freshness/refresh
  controls (CSV exports remain live) and adds no environment variables or configuration
  keys. Keep
  `public/assets/app.css` deployed (all UI styles live
  there; CSP-covered Blade views contain no inline styles). Credential/session revocation
  (pass 28) uses the configured `SESSION_DRIVER=database`; admin password/2FA resets,
  suspension and profile password changes delete stored sessions, revoke Sanctum tokens and
  rotate `remember_token`, so a database session driver is required for browser-session
  revocation to take effect. Pass 29 recovery-code regeneration reuses the existing
  encrypted `two_factor_recovery_codes` column with no new env variable; failed codes are
  throttled at 5 attempts/60 s per user+IP. Pass 30 audit export caps/paging uses the optional
  `AUDIT_EXPORT_MAX_ROWS` variable (default 10000, floor 1) and adds `limit`/`after_id`
  query parameters; no other env variable is required. Pass 31 archive entry scanning uses
  `config/uploads.php` limits `max_archive_entries` (default 1000) and
  `max_archive_uncompressed_kb` (default 102400) with no new env variable. Behind a TLS-terminating proxy set
  trusted proxies / HTTPS scheme forwarding so Laravel sees the request as HTTPS and sends
  HSTS. Keep `public/assets/app.js` deployed — confirmation prompts, print buttons and
  auto-submit selects depend on it (forms and authorization remain server-side). Pass 67
  dark mode requires `public/assets/theme.js` deployed and the `partials/theme-init`/
  `partials/theme-toggle` Blade partials in all 7 HTML layouts; without `theme.js` the server
  default `data-bs-theme="light"` still renders safely but stored/system theme persistence,
  toggle labels/icons and Chart.js refresh require the script (loaded externally, CSP-safe,
  no inline styles/handlers). Pass 67 also extends `AccessibilityTest` with dark WCAG AA
  palette contrast checks; manual WCAG/PDF/device/screen-reader verification remains open.
- Accessibility: all HTML layouts include a skip-to-content link and focusable
  `<main id="main-content">`; `public/assets/app.css` holds skip-link, `:focus-visible` and
  `prefers-reduced-motion` rules; `public/assets/app.js` keeps the mobile sidebar toggle's
  `aria-expanded` in sync, opens the sidebar as a modal dialog (`role="dialog"`/`aria-modal`)
  with a Tab/Shift+Tab focus trap and closes on Escape/toggle/overlay with focus returned to
  the toggle; all GET filter/search controls and non-GET form controls are labelled (pass 25
  covered 87 GET and 439 non-GET controls; `AccessibilityTest` guards >80 and >400, with
  pass 53 adding labelled exam paper/Aiken and package controls) and chart canvases have
  names/data tables; pass 45 darkens low-contrast custom CSS colors in
  `public/assets/app.css` to WCAG AA ratios with contrast regression tests. Remaining manual
  WCAG audit, Bootstrap component states outside `app.css` and PDF accessibility limits are
  recorded as K-61. Pass 46 makes no application/config changes (CI MariaDB job and test
  portability only); local MariaDB migration/seed completed 24 migrations, 91 tables, 87
  permissions and 17 roles. Pass 47 adds the exam marks CSV import wizard (new controller,
  service and Blade view plus an Import CSV link on the exam page) with no migration or
  config/env changes. Pass 48 adds the guardians CSV import wizard (new controller, service
  and Blade view plus an Import guardians link on the students page) with no migration or
  config/env changes. Pass 49 adds the custom report builder (new `report_definitions`
  migration/table, model/factory, service, controller, two views and a scheduled
  `reports:run-scheduled` command) with no config/env changes; re-run `AccessControlSeeder`
  to add the `reports.custom` permission (catalogue now 88 permissions, 17 roles; local
  MariaDB re-verified 25 migrations, 92 tables, 88 permissions, 17 roles). Pass 50 adds
  scheduled report snapshot delivery (new `config/reports.php` options `REPORT_OFFSITE_DISK`
  and `REPORT_OFFSITE_PATH`, one `report_definitions` delivery-settings migration, no new
  permission/role or dependency); local MariaDB re-verified 26 migrations, 92 tables, 88
  permissions, 17 roles. Pass 51 adds explicit finance adjustment ledger records (new
  `finance_adjustments` migration/table, model/factory, service, controller, view and the
  `finance.adjust` permission granted to `finance_officer` plus wildcard admins; no
  config/env or dependency changes); re-run `AccessControlSeeder` to apply the new
  permission. Local MariaDB re-verified 27 migrations, 93 tables, 89 permissions, 17 roles
  after applying, rolling back and re-applying
  `2026_12_23_123141_create_finance_adjustments_table`. Pass 53 adds private exam-paper
  PDF/DOC/DOCX uploads/downloads/deletes, Aiken multiple-choice question import and SCORM
  1.2/H5P lesson packages (exam-paper columns `exams.paper_*`, `lms_packages` and
  `lms_package_attempts`) via
  `2026_12_24_040600_add_exam_paper_and_lms_packages_tables.php`, plus `exam_paper`,
  `exam_aiken`, `scorm_package` and `h5p_package` upload profiles (including `h5p`
  extension and `allow_active_content` scanning) and a self-hosted MIT
  `h5p-standalone` 3.8.2 asset under `public/vendor/h5p-standalone`; no new
  permission/role, config/env key or Composer/npm dependency change. Local MariaDB
  re-verified 28 migrations, 95 tables, 89 permissions, 17 roles after applying,
  rolling back and re-applying that migration. Pass 54 adds the public
  `GET /api/v1/openapi.json` OpenAPI 3.1.0 contract endpoint (`api.v1.openapi`,
  `throttle:api`, no auth/tenant) with no migration, schema, permission, config/env, asset
  or dependency change (still 28 migrations, 95 tables, 89 permissions, 17 roles). Pass 55
adds the zero-dependency browser SDK `public/assets/iems-api-client.js` and static PWA
baseline assets (`public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`,
`public/assets/pwa/*.png`, `resources/views/partials/pwa.blade.php` included in all 7 HTML
layouts and registration in `public/assets/app.js`) with no migration, schema,
permission/role, config/env key or dependency change (still 28 migrations, 95 tables, 89
permissions, 17 roles). Pass 62 adds `indicator_definitions` and extends
`educational_indicators` via
`2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php` (33
migrations = 30 application + 3 framework, 97 tables). Pass 63 adds
`2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php`: adds
`attendance_sessions.revision` and creates `attendance_sync_submissions` (34 migrations =
31 application + 3 framework, 98 tables, 89 permissions, 17 roles); no new
permission/role/dependency/config/env key, but re-run `php artisan migrate --force` and
deploy `public/assets/attendance-offline.js`. Pass 64 (mobile-first table patterns, F-47)
makes no migration, schema, permission/role, dependency or config/env change (still 34
migrations = 31 application + 3 framework, 98 tables, 89 permissions, 17 roles); it updates
existing `public/assets/app.js`, `public/assets/app.css`, three Blade views
(`academic/index`, `results/student`, `timetable/index`) and tests, so existing databases
need no migration and no seeder re-run — deploy the updated assets and views. Pass 65
(empty-state illustrations and onboarding checklist, F-48) makes no migration, schema,
permission/role, dependency or config/env change (still 34 migrations = 31 application + 3
framework, 98 tables, 89 permissions, 17 roles); it adds
`app/Services/SchoolOnboardingService.php`, `resources/views/components/empty-state.blade.php`
and `resources/views/partials/empty-illustration.blade.php` (153 Blade views), updates
`DashboardController`, `dashboard/school`, 90 Blade views and `public/assets/app.css`, so
existing databases need no migration and no seeder re-run — deploy the updated assets,
views and code. Pass 66 (bulk actions for marks, attendance and invoices, F-49) makes no
migration, schema, permission/role, dependency or config/env change (still 34 migrations = 31
application + 3 framework, 98 tables, 89 permissions, 17 roles); it adds web route `POST
/finance/invoices/bulk` (`Finance\InvoiceController@bulkUpdate`, `finance.manage`) and updates
`exams/show`, `attendance/mark`, `finance/invoices/index` and existing `public/assets/app.js`/
`app.css`, so existing databases need no migration and no seeder re-run - deploy the updated
assets, views and code. Passes 63-66 are pushed to `origin/main` and covered by passing CI
run `52077830154` on follow-up commit `58be45a` (all four jobs including MariaDB 10.11).
Pass 67 (dark mode polish, F-50) makes no migration, schema, route, permission/role,
dependency or config/env change (still 34 migrations = 31 application + 3 framework, 98
tables, 89 permissions, 17 roles, 406 routes); it adds `public/assets/theme.js`,
`resources/views/partials/theme-init.blade.php` and
`resources/views/partials/theme-toggle.blade.php` (155 Blade views), updates all 7 HTML
layouts, the parent results SVG chart, `public/assets/app.css`, `public/sw.js` (cache `v2`)
and `public/offline.html`, so existing databases need no migration and no seeder re-run -
deploy the updated assets, views and code (and clear the old service-worker cache/update
clients so `v2` precaches `assets/theme.js`). Pass 67 code commit `bacddfa` is pushed to
`origin/main`; CI run `52085426243` on commit `ffb8cb8` passed all four jobs including
MariaDB 10.11.
Pass 68 (queue PDF generation, F-42) adds migration
`2026_12_27_102855_create_pdf_exports_table.php` creating `pdf_exports` (35 migrations =
32 application + 3 framework, 99 tables, 89 permissions, 17 roles) and 3 web routes
(`POST /results/students/{student}/pdf-exports`, `POST /portal/parent/children/{student}/
pdf-exports`, `GET /pdf-exports/{pdfExport}/download`), plus the `pdf-exports:prune` daily
02:40 schedule (10 schedules); no new permission/role, dependency or config/env key.
Queued PDF exports require a running queue worker (`php artisan queue:work`); without one
they stay `queued`. Re-run `php artisan migrate --force`, deploy the updated code/views
(`partials/pdf-exports`, results views) and restart the queue worker. Pass 68 CI run
`52098582400` on commit `9e41cd1` passed all four jobs including MariaDB 10.11 (`409` tests /
`13033` assertions across 71 classes on SQLite; migration applied on local MariaDB;
`pdf-exports:prune --dry-run` reported 0/0; `pint` and `view:cache` clean).
Pass 69 (second demo school and transcript-preparation roster exports) makes no migration,
schema, route-permission, dependency or config/env change (still 35 migrations = 32
application + 3 framework, 99 tables, 89 permissions, 17 roles); it adds 1 web route
`GET /results/roster/export` (`results.roster.export`, `can:results.view` + `throttle:exports`,
`format=xlsx|pdf` default `xlsx`), `XlsxWriterService` (uses PHP's existing `ZipArchive`
extension for dependency-free XLSX output), `ResultService::rosterRows()`,
`ResultController::exportRoster()`, `resources/views/results/pdf/roster.blade.php`, updated
`resources/views/results/index.blade.php`, shared `SeedsAnalyticsDemoData`, and the new local
`AbokerSecondarySchoolSeeder` (plus Abadir enrichment). Existing databases need no migration;
optionally run the two demo seeders manually. Pass 69 is locally verified at **417 tests /
13231 assertions** across 73 classes on SQLite (`DemoSchoolSeedersTest` 2/90,
`ResultRosterExportTest` 5/69, expanded `AttendanceAnalysisTest` 8/183; local MariaDB seeded
for both schools); CI run `52752073745` on commit `5df1723` (code commit `4f96dac`) passed
all four jobs including MariaDB 10.11.
Pass 70 (custom report-builder XLSX/PDF/HTML exports) makes no migration, schema, route,
permission, dependency or config/env change (still 35 migrations = 32 application + 3
framework, 99 tables, 89 permissions, 17 roles, 410 routes); the existing
`GET /reports/custom/{definition}/export` route (`reports.export` + `throttle:exports`) now
accepts `format=csv|xlsx|pdf|html` (default/empty `csv`, unknown 404). XLSX reuses the same
`XlsxWriterService` (ensure PHP `zip` is enabled); PDF/HTML share the print-friendly
`resources/views/reports/custom/pdf/export.blade.php` template (HTML returned as a
self-contained attachment), and `resources/views/reports/custom/{index,preview}.blade.php`
add accessible Excel/PDF/HTML export options while keeping CSV. Snapshots and scheduled
delivery remain CSV-only; no queue worker or new JS/CSS asset is needed. Deploy the updated
code/views; existing databases need no migration. Pass 70 is locally verified at **418 tests
/ 13298 assertions** across 73 classes on SQLite
(`CustomReportBuilderTest` 5/292); pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11.
Pass 71 (configurable custom-report snapshot and scheduled-delivery formats) adds migration
`2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adding
`report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`; 36
migrations = 33 application + 3 framework, 99 tables, 89 permissions, 17 roles, 410 routes
unchanged). Re-run `php artisan migrate --force`; existing definitions keep/fall back to CSV
and legacy payloads remain compatible. `ReportBuilderService` adds `formatMeta()` and
format-aware snapshot generation/storage/download (`reports/{school_id}/definition-{id}.{ext}`;
XLSX via the same `XlsxWriterService` + PHP `zip` extension, PDF/HTML via the shared
print-friendly template), `ReportDefinitionController` validates nullable `snapshot_format`
(omitted/blank keeps the existing format or defaults to `csv`), clears stale snapshots and
delivery state when type/filters/format change, and index/preview show the format selector/
labels. Scheduled email delivery/off-site uploads are format-aware (attachment extension/MIME/
body, `.sha256` sidecar for any format); `SchoolNotificationMail`/`EmailManager`/
`EmailNotifier`/`SendEmailJob` accept optional `attachmentMime` defaulting to `text/csv`.
No new route, permission, role, schedule, queue requirement, JS/CSS asset, dependency or
config/env key. Deploy the updated code/views and run the migration. Pass 71 is locally
verified at **420 tests / 13396 assertions** across 73 classes on SQLite
(`CustomReportBuilderTest` 6/370, `ReportDeliveryTest` 4/152; migration applied, rolled back
with `--step=1` and re-applied on local MariaDB); pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11.
Pass 72 (additional custom-report data sources: library circulation, staff attendance and
staff leave) makes no migration, schema, route, permission, dependency or config/env change
(still 36 migrations = 33 application + 3 framework, 99 tables, 89 permissions, 17 roles,
410 routes). Deploy the updated code/views only; existing databases need no migration. The
custom report builder (`/reports/custom`) now offers `Library circulation`, `Staff
attendance` and `Staff leave` types with school-scoped library title/loan status, staff,
staff attendance status, leave type/status and shared date-range filters; preview and all
export/snapshot/delivery formats reuse the existing paths. Pass 72 is locally verified at
**421 tests / 13520 assertions** across 73 classes on SQLite (`CustomReportBuilderTest`
7/488); pass 72 CI run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all
four jobs including MariaDB 10.11. Manual spreadsheet/PDF/HTML review and live
SMTP/off-site/queue-worker delivery checks remain outstanding (K-67/K-68).

### 2.6 Serve the application

Option A — Apache (matches `APP_URL=http://localhost/iems/public`):

Open `http://localhost/iems/public`. The project ships with `public/.htaccess`; ensure
`mod_rewrite` is enabled and `AllowOverride All` is set for `C:\xampp\htdocs` in
`httpd.conf`. A dedicated virtual host pointing `DocumentRoot` at `C:\xampp\htdocs\iems\public`
is cleaner for production.

Option B — built-in server:

```powershell
C:\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=8000
```

Then set `APP_URL=http://127.0.0.1:8000` and open that address.

Pass 55 PWA/browser SDK files (`public/assets/iems-api-client.js`,
`public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`,
`public/assets/pwa/*.png`) are static files served directly from `public/`; no build step or
extra server extension is needed. Ensure `.webmanifest` is served as
`application/manifest+json` and `.js` as `application/javascript`/`text/javascript` if your
server lacks those MIME types. Service-worker registration only works over HTTPS or
`http://localhost`/`http://127.0.0.1` (not plain HTTP on a LAN host). The service worker
precaches/caches static assets only and never caches `/api/` responses or authenticated HTML.
Pass 63's offline attendance queue loads external `public/assets/attendance-offline.js` on
`/attendance/mark` and keeps pending captures in browser `localStorage`
(`iems.attendance.queue.v1.<school>-<user>`); because the service worker never caches
authenticated HTML, the mark page must already be open on the device before going offline.
Real browser offline/PWA/service-worker behavior must be verified manually (see §6). Pass 64
adds no new front-end file or build step: the responsive-table enhancement is part of
existing `public/assets/app.js`/`app.css` (served directly from `public/`), with wrapped
non-PDF Blade tables and the weekly timetable grid opted out via `data-no-mobile-table`.
Narrow-viewport stacking and focusable scroll-region behaviour must be verified manually on
a real device/browser and with assistive technology (see §6). Pass 65 adds no new front-end
file or build step either: empty-state illustrations (inline SVG in Blade) and the
school onboarding checklist are server-rendered and styled by existing
`public/assets/app.css`; real browser/device visual, keyboard and assistive-technology
verification of the illustrations and checklist remains manual (see §6).

Pass 66 adds no new front-end file or build step either: bulk-action toolbars/checkboxes are
server-rendered in existing Blade views and enhanced by existing `public/assets/app.js`/
`app.css`, while the invoice bulk due-date form posts to the new web route; physical-device/
touch and actual screen-reader verification of bulk controls remains manual (see section 6).
Pass 67 adds static `public/assets/theme.js` (served directly from `public/`, no build step)
loaded synchronously before `app.css` via `resources/views/partials/theme-init.blade.php` in
all 7 HTML layouts, plus `resources/views/partials/theme-toggle.blade.php`; `theme.js` sets
`html[data-bs-theme]` from `localStorage` key `iems.theme` or system `prefers-color-scheme`,
syncs toggle labels/icons and `meta[name="theme-color"]`, and refreshes Chart.js defaults/
instances from CSS tokens. `public/sw.js` bumps the static cache to `v2` and precaches
`assets/theme.js`; `public/offline.html` remains script-free with `color-scheme: light dark`.
No npm build is needed; deploy the new/updated assets and Blade views, then verify dark mode
manually per section 6. Pass 68 adds no new front-end file or build step either: the PDF
downloads panel (`resources/views/partials/pdf-exports.blade.php`) is server-rendered in
existing Blade views (`results/student`, `portal/parent/results`, `analytics/students/show`)
and queued report-card/transcript PDFs are generated by a queue worker into private `local`
storage under `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`; no JS/CSS changes. Keep the queue
worker running and verify queue generation/downloads manually per section 6. Pass 69 adds no
new front-end file or build step: the Results-index `Export Excel`/`Export PDF` links and
`resources/views/results/pdf/roster.blade.php` are server-rendered, and Excel roster files
are generated by `XlsxWriterService` using PHP `ZipArchive` (ensure the PHP `zip` extension
is enabled; it is standard in the project's PHP 8.3 setup). Roster exports are synchronous,
while the pass 68 queued report-card/transcript PDFs still need the worker. Pass 70 adds no
new front-end file or build step: the custom report preview/index XLSX/PDF/HTML export
options and `resources/views/reports/custom/pdf/export.blade.php` are server-rendered, with
XLSX generated by the same `XlsxWriterService` (`zip` extension required) and PDF rendered by
DomPDF; these custom report exports are synchronous and need no queue worker or new asset.
Pass 71 adds no new front-end file or build step either: the snapshot-format selector and
format labels are server-rendered Blade in the existing custom report views, and formatted
snapshots reuse `XlsxWriterService`/DomPDF/the shared HTML template synchronously. Scheduled
snapshot delivery uses the existing queue worker and configured mailer/off-site disk.

### 2.7 Run the queue worker

In a second terminal:

```powershell
C:\xampp\php\php.exe artisan queue:work --tries=1
```

Absence SMS jobs are queued. **Without a worker, messages stay `queued` and never attempt
delivery.** After configuring a live gateway the worker is what actually submits them.
Queued PDF exports (pass 68, F-42: report cards and transcripts requested from staff/parent
results) also require this worker: without it `pdf_exports` rows stay `queued` and no file
is generated, so they cannot be downloaded until a worker processes `GeneratePdfExportJob`
(tests use `QUEUE_CONNECTION=sync` or `Queue::fake()` so jobs run inline/in assertions).
Finance receipts, library label sheets and attendance report PDFs remain synchronous and do
not need the worker.
Platform administrators (`platform.queue.manage`) can inspect database queue counts and
failed jobs, and retry or forget failed records, at **Platform → Queue health**. Retrying
requeues the stored payload (attempts reset to 0, expired `retryUntil` cleared) but still
requires a running queue worker and does not guarantee delivery or completion. The scheduled
read-only `php artisan queue:health --fail-on-warning` check runs every 15 minutes and logs
warnings for stale pending jobs, reserved jobs older than `retry_after`, failed jobs and
unmonitorable drivers; use `--json` for external monitoring (it never retries or restarts a
worker).

## 3. First sign-in

| Field | Value |
| --- | --- |
| Username | `admin` |
| Password | `Admin@12345` |

The account is flagged `must_change_password`, so the first sign-in redirects to the profile
page; set a new password before doing anything else. Then:

1. **Platform → Schools → Register** a school (code, profile, first administrator).
2. The temporary password for the new school administrator is shown **once** — record it.
3. Sign in as that administrator (or use **Enter school** from the platform school list) and
   configure the school: academic year, grade levels 7–12, sections, subjects.
4. Admit students, assign teachers, and start marking attendance.

## 4. Linux / production installation

```bash
sudo apt install php8.3-cli php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml \
     php8.3-curl php8.3-gd php8.3-intl php8.3-zip php8.3-bcmath php8.3-sodium \
     mariadb-server nginx composer
```

```bash
cd /var/www
git clone <repository> iems
cd iems
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Production `.env` essentials:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://iems.example.org
DB_CONNECTION=mysql
DB_DATABASE=iems
DB_USERNAME=iems
DB_PASSWORD=<strong-password>
SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
LOG_LEVEL=warning
```

```bash
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Nginx server block (document root **must** be `public/`):

```nginx
server {
    listen 80;
    server_name iems.example.org;
    root /var/www/iems/public;

    index index.php;
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* { deny all; }
}
```

### 4.1 Queue worker (supervisor)

```ini
[program:iems-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/iems/artisan queue:work --sleep=3 --tries=1 --timeout=60
autostart=true
autorestart=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/iems/storage/logs/worker.log
stopwaitsecs=30
```

```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start iems-worker:*
```

### 4.2 Scheduled tasks and backups

`routes/console.php` schedules `php artisan db:backup` daily at 01:30 (database dump,
encrypted by default into `.sql.enc`/`.sqlite.enc` with authenticated `IEMSENC2`
AES-256-GCM frames and `.sha256` sidecars; legacy `IEMSENC1` archives remain readable;
`--no-encrypt` or `BACKUP_DB_ENCRYPT=false` opts out; when `BACKUP_OFFSITE_DISK` is set the
dump and sidecar are also uploaded under `BACKUP_OFFSITE_DATABASE_PATH` unless
`--no-offsite` is passed),
`php artisan payments:reconcile` hourly at minute 15 (flag-only reconciliation of stale
pending online payments; never changes payment status), `php artisan backup:files` daily at
01:45 (encrypted/checksummed archive of `storage/app/private`, `storage/app/public` and
`.env`, using `IEMSENC2`, with retention and optional off-site upload under
`BACKUP_OFFSITE_PATH`), `php artisan library:accrue-fines` daily at 02:00 (accrues overdue
fines for titles with `accrue_fines_daily` enabled into unpaid/partial `library_fine`
invoices, preserving verified payments; never verifies payments; accepts `--school=<id|code>`
and `--dry-run`), `php artisan audit:prune` daily at
02:15 (removes audit entries older than `AUDIT_RETENTION_DAYS` in chunks and records
`system.audit_pruned`), `php artisan pdf-exports:prune` daily at 02:40 (pass 68; removes
expired `pdf_exports` rows and stored files plus stale never-finished records older than 24
hours, audits `system.pdf_exports_pruned` when records are removed, supports `--dry-run`)
and `php artisan sms:dispatch-scheduled` every minute (queues due
scheduled SMS campaigns subject to per-school limits; temporary blockers are deferred to the
next run). It also schedules `php artisan queue:health` every 15 minutes
(`withoutOverlapping()`) to log warnings for stale pending jobs, stuck reserved jobs, failed
jobs and unmonitorable drivers; pass `--fail-on-warning` (for example from an external
monitor) if a non-zero exit code is wanted, and `--json` for machine-readable output. Set
`BACKUP_ENCRYPTION_KEY` to a dedicated key and keep a copy outside the backup location; see
`BACKUP_AND_RECOVERY_GUIDE.md`. Encrypted dumps can be verified/decrypted with
`backup:verify` and `backup:decrypt FILE --output=FILE`; every `IEMSENC2` frame is
authenticated, so tampering, truncation, trailing data and wrong keys fail, while database
import remains manual.
For the schedule to run automatically, either run the
scheduler loop (`php artisan schedule:work` in development) or add the cron entry:

```cron
* * * * * cd /var/www/iems && php artisan schedule:run >> /dev/null 2>&1
```

On Windows use Task Scheduler to run `php artisan schedule:run` every minute, or run the
commands directly from a scheduled task. Verify with `php artisan schedule:list`. If
`mysqldump` is not on PATH, set `DB_DUMP_BINARY` in `.env` (e.g.
`C:\xampp\mysql\bin\mysqldump.exe`). Confirm the `storage/app/backups` (and
`storage/app/backups/files`) directory exists or is creatable by the web/CLI user. Platform
administrators with `backups.manage` can list/download stored backups at Platform → Backups.

For queued email as well as SMS and queued PDF exports (pass 68 report cards/transcripts),
keep the queue worker running (`php artisan queue:work`) and
configure `MAIL_MAILER=smtp` (with host/username/password/from address) for real delivery;
with the default `log` mailer, queued email is honestly recorded as `unconfigured`.

## 5. Upgrading an existing installation

```powershell
C:\xampp\php\php.exe composer install
C:\xampp\php\php.exe artisan migrate --force
C:\xampp\php\php.exe artisan db:seed --class=AccessControlSeeder --force
C:\xampp\php\php.exe artisan view:clear
C:\xampp\php\php.exe artisan config:clear
```

The access-control seeder is idempotent (`updateOrCreate`), so re-running it after adding
permissions or roles is safe. Restart the queue worker after a deployment so new code is
loaded.

## 6. Verification checklist

```powershell
C:\xampp\php\php.exe artisan test --compact        # expect 421 passed / 13520 assertions (73 classes)
C:\xampp\php\php.exe artisan route:list --except-vendor   # expect 410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report)
C:\xampp\php\php.exe artisan schedule:list         # db:backup 01:30 (encrypted), backup:files 01:45, queue:health every 15 minutes, library:accrue-fines 02:00, audit:prune 02:15, payments:reconcile hourly :15, sms:dispatch-scheduled every minute, sanctum:prune-expired --hours=24 02:30, pdf-exports:prune 02:40, reports:run-scheduled 02:45
C:\xampp\php\php.exe artisan pdf-exports:prune --dry-run
C:\xampp\php\php.exe artisan queue:health --json
C:\xampp\php\php.exe artisan view:cache
C:\xampp\php\php.exe artisan about
```

Manual API contract check: `GET /api/v1/openapi.json` should return HTTP 200 with
`openapi: 3.1.0` and `info.title: IEMS REST API` without a bearer token.

Manual pass 55 checks: load `public/assets/iems-api-client.js` and confirm
`IemsApi.version === '1.0.0'` and `Object.keys(IemsApi.operations).length === 55`; over
HTTPS or localhost confirm the manifest and PNG icons load, `app.js` registers `sw.js`,
static assets work offline and an offline navigation shows `offline.html`; confirm `/api/`
responses and authenticated HTML are never cached. If Node is installed, run `node --check`
on each of `public/assets/iems-api-client.js`, `public/assets/attendance-offline.js`,
`public/assets/theme.js`, `public/sw.js` and `public/assets/app.js`. The SDK/PWA tests use
Node when present and skip otherwise. Manual pass 63 offline attendance check: open `/attendance/mark` for an assigned
section while online, go offline, save the register and confirm the offline queue card keeps
the entry across a reload; reconnect and confirm automatic flush to `/attendance/sync`, queue
removal, updated hidden revision/session fields and an `attendance.synced` audit; on a second
client or after a web save/lock/correction sync a stale capture and confirm HTTP 409 conflict
notice with a retained conflict entry and explicit discard action instead of overwrite; a
locked register hides the offline UI. Feature tests cover server contracts and rendered hooks
only, so real-browser offline/PWA/service-worker behavior remains a manual verification item.
Manual pass 64 mobile-table check: on a narrow viewport (<768 px) open representative
list/detail pages (students, exams, results, attendance, finance, timetable) and confirm
labelled rows stack as readable cards with visible field names, `tfoot`/empty rows and
controls remain usable, and the weekly timetable grid keeps horizontal scrolling via its
`data-no-mobile-table` opt-out; confirm wide tables on desktop/tablet and non-JS/opted-out
tables scroll horizontally inside `.table-responsive`, overflowing wrappers receive a
keyboard focus ring/accessible region label, and screen-reader table semantics (visually
hidden `thead`) and focus order remain usable. `ResponsiveTablesTest` covers CSS/JS rules and
rendered markup only, so real-device visual/keyboard/assistive-technology verification
remains a manual item. Manual pass 65 empty-state/onboarding check: sign in as `school_admin`
on an empty school and confirm the School setup checklist card shows 7 steps, 0 of 7, a
labelled progress bar and safe action links; confirm `finance_officer` sees only the fee
step and `principal` sees no checklist; complete a current academic year, grades/sections,
subjects, active teacher, active student, active fee structure and timetable session and
confirm the card disappears when all steps are complete. Open representative empty lists
(students filter, invoices, teachers, messages, timetable, etc.) and confirm decorative SVG
illustrations render with `aria-hidden` semantics, no inline styles and no layout breakage.
`OnboardingAndEmptyStatesTest` covers service/dashboard behaviour and static/rendered markup
only, so real browser/device visual, keyboard and assistive-technology verification remains
a manual item. Manual pass 67 dark-mode check: load the login, public, app-shell and error layouts and confirm the early external `assets/theme.js` applies the stored `iems.theme` choice without a flash of the wrong theme; toggle light/dark from the topbar toggle (click, Enter and Space), confirm `aria-label`/`title` changes between "Switch to dark theme"/"Switch to light theme", the sun/moon icon swaps and `meta[name="theme-color"]` follows (`#0f2b46` light / `#0e1621` dark). Reload and open a second tab to confirm persistence, then clear the stored choice and change the OS `prefers-color-scheme` to confirm live system fallback. Check representative tables, forms, badges, buttons, alerts, modals, the parent results SVG chart and Chart.js pages for readable contrast/no white panels leaking through (intentional QR/label/school-hero white panels stay white), toggle with charts rendered to confirm axes/datasets refresh, and confirm offline.html remains script-free and respects system dark mode. `DarkModeTest`, `AccessibilityTest`, `PwaBaselineTest` and automated local Chrome (CDP) cover tokens, markup, persistence, system fallback, chart mapping, contrast and 375 px overflow; physical-device and actual screen-reader verification remain manual.
Manual pass 66 bulk-action check: open an editable exam marks page and an
unlocked attendance register, select students and confirm live selection count/status,
Set score/Mark absent and Apply status/Clear remarks staging, locked/published hiding and
save persistence (including offline queue tracking where applicable); open `/finance/invoices`
as a `finance.manage` user, confirm paid/cancelled checkboxes are disabled, select open
invoices, set a today-or-later due date with confirmation and confirm persisted due dates,
unchanged balances/statuses and the `finance.invoices_bulk_due_date_updated` audit row;
confirm non-finance roles see no bulk form and receive 403 on `POST /finance/invoices/bulk`.
Automated tests and local Chrome cover core staging/persistence; physical-device/touch and
actual screen-reader verification remain manual. Manual pass 68 queue-PDF check: with a
running queue worker (`php artisan queue:work`, database queue) open a student's results page
as staff and request a report card and a transcript; confirm both appear in the PDF downloads
panel as `Queued` with the refresh/worker note, then complete to `Completed` with a Download
button, the expected filename (`report-card-{student_number}.pdf` / `transcript-{student_number}.pdf`)
and 24-hour expiry; open the PDFs to confirm readable layouts. Repeat as a linked parent on
the child results page and confirm only a report card can be requested (posted type ignored);
confirm an unlinked child/cross-school ID returns 403/404 and another user or school cannot
download the file (404), and that queued/failed/expired exports are not downloadable. Confirm
`php artisan pdf-exports:prune --dry-run` then a real run remove expired records/files, and
that finance receipts, library labels and attendance report PDFs still work synchronously.
`PdfExportTest` (7/106) covers the contracts with `Storage::fake` and `sync`/direct job
invocation; a real database-queue worker end-to-end run and manual real-browser click-through
were not performed for pass 68 and remain manual. Manual pass 69 transcript-roster check: on
`/results` as a `results.view` user choose an academic year/term/grade/section/search filter
and click `Export Excel` (or `Export PDF`); confirm the link preserves the selected filters,
that the `.xlsx` opens in Excel/LibreOffice/Google Sheets with the expected school/filter
header, column headers (bold/frozen), all filtered active students, readiness/attendance
values and an empty roster handling, and that the PDF renders the landscape roster summary
cards/table/readiness badges. Confirm unknown `format` and foreign/invalid year/term IDs
return 404 and users without `results.view` are denied. Optionally run both demo seeders and
verify the two schools' comparison/regression/M&E screens have matching `2025/2026` and
`2026/2027` data. Structural XLSX ZIP/XML/content and PDF tests exist, but manual
Excel/LibreOffice visual verification of generated workbooks remains outstanding. Manual
pass 70 custom-report export check: open a saved custom report preview or `/reports/custom`
as a `reports.export` user, export CSV (unchanged), Excel/XLSX, PDF and HTML; confirm each
uses the saved report filters/columns and school, the XLSX opens in
Excel/LibreOffice/Google Sheets with the expected formatted header and rows, the PDF renders
a readable landscape report with school/filter/row-count metadata and footer, the HTML file
is a self-contained attachment with scoped table headers and empty-state handling (in pass 70
snapshots/scheduled delivery were CSV-only; pass 71 makes their formats configurable - see
the pass 71 check below). Confirm unknown `format`, foreign
definitions and users without `reports.export` are refused (404/403). Structural XLSX
ZIP/XML/header/filter/school-isolation, PDF content-type/`%PDF-` and HTML markup/tenant
tests exist (`CustomReportBuilderTest` 5/292), but manual
Excel/LibreOffice/Google Sheets and PDF/HTML visual/accessibility review remains
outstanding (K-67). Manual pass 71 custom-report snapshot/delivery format check: in the
custom report builder choose CSV/XLSX/PDF/HTML for the snapshot format, save, generate/download
a snapshot and confirm the stored file/download extension and MIME type match the selected
format, format changes clear any stale snapshot/delivery state, and scheduled delivery emails/
uploads the selected format (XLSX attachment/off-site file plus `.sha256` sidecar). CSV remains
the default for omitted/legacy payloads. Structural tests exist (`CustomReportBuilderTest`
6/370, `ReportDeliveryTest` 4/152), but manual Excel/LibreOffice/Google Sheets/PDF/HTML
review and live SMTP/off-site/queue-worker verification remain outstanding (K-68). Manual
pass 72 additional custom-report source check: in the builder confirm Library circulation,
Staff attendance and Staff leave appear with accessible title/loan-status, staff/attendance-
status and leave-type/leave-status selectors plus the shared date-range row; save each type
with school-scoped filters, preview and export/snapshot, and confirm only that school's
library/staff/leave rows appear (cross-school filter IDs are rejected with validation
errors). Automated tests cover filters/rows/columns/tenant isolation and reuse the existing
export structure checks (`CustomReportBuilderTest` 7/488), while manual spreadsheet/PDF/HTML
review and live delivery verification remain K-67/K-68. Manual
WCAG/PDF audits (K-61/K-40) and live provider credentials remain outstanding.

CI: `.github/workflows/ci.yml` runs four PHP 8.3 jobs on push to main/master, pull request
and manual dispatch: `tests` (`composer install`, `.env`/key, `php artisan test --compact` on
SQLite), pass 46 `database` (`mariadb:10.11` service with
`healthcheck.sh --connect --innodb_initialized`, `pdo_mysql`/`mysqli`, `migrate:fresh --seed
--force`, `migrate:status` and `php artisan test --compact` against MariaDB via
`DB_CONNECTION=mariadb`, database/user `iems`), `lint` (`vendor/bin/pint --test --format
agent`), and `static` (`composer validate --strict --no-check-publish`, `php -l`,
`route:cache`/`view:cache` compile checks). It
runs on GitHub for `https://github.com/astawus/astu` (`main`); latest verified feature pass is
pass 72: CI run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four
jobs including MariaDB 10.11 (local suite **421 passed / 13520 assertions** across 73 classes
on SQLite; no schema change; still 36 migrations = 33 application + 3 framework, 99 tables,
84 models, 38 factories, 158 Blade views, 81 controllers; 89 permissions, 17 roles, 10
schedules and 410 routes unchanged). Pass 71 was verified in CI run `52901932091` on commit
`f1f98b0` (code commit `3e7c943`), all four jobs including MariaDB 10.11 (local suite **420
passed / 13396 assertions** across 73 classes on SQLite with migration 36
`report_definitions.snapshot_format`; 36 migrations, 99 tables, 158 Blade views). Pass 70 was verified in CI run `52836667699` on commit `e1666d3` (code
commit `cadfbff`), all four jobs including MariaDB 10.11 (local suite **418 passed / 13298
assertions** across 73 classes on SQLite; 35 migrations, 99 tables, 158 Blade views). Pass 69
was verified in CI run `52752073745` on commit `5df1723` (pass 69 docs/CI verification; pass
69 code commit `4f96dac`), all four jobs including MariaDB 10.11 (local suite **417 passed /
13231 assertions** across 73 classes on SQLite with no schema change: 35 migrations, 99
tables). Prior pass 68 run `52098582400` on commit `9e41cd1` (code commit `96adee5`) passed all four
jobs with 409/13033 across 71 classes and migration 35 `pdf_exports` = 35 migrations / 99
tables, `pdf-exports:prune --dry-run` 0/0; prior pass 67 run `52085426243` on `ffb8cb8`
passed all four jobs with 402/12922 across 70 classes). Prior
verified run `52077830154`
on follow-up commit `58be45a` passed all four jobs covering passes 63-66 after fixing a
random academic-year collision in `OnboardingAndEmptyStatesTest` (local suite 396/12550
across 69 classes; fresh MariaDB 10.11 temporary database verified locally for pass 63);
prior verified run `51948576654` (commit `6cb7415`, feature pass 62 docs) passed
all four jobs for pass 62 (`tests` 376/11740 on SQLite, `database` MariaDB 10.11
migrations/seeders + 376/11740, `lint`, `static`);
previous feature pass 55 run `51639304688` (commit `df8ffa4`) passed all four
jobs (`tests` 331/9994 on SQLite, `database` MariaDB 10.11 migrations/seeders + 331/9994, `lint`,
`static`); previous feature pass 54 run `51546954713` (commit `dc6f0ca`) passed all four
jobs (`tests` 320/9691 on SQLite, `database` MariaDB 10.11 migrations/seeders + 320/9691,
`lint`, `static`); previous feature pass 53 run `51539318724` (commit `42e43ee`) passed all four
jobs (`tests` 315/7901 on SQLite, `database` MariaDB 10.11 migrations/seeders + 315/7901,
`lint`, `static`); previous maintenance pass 52 run `51397849239` (commit `cba2ed3`) passed all four
jobs (`tests` 299/7145 on SQLite, `database` MariaDB 10.11 migrations/seeders + 299/7145,
`lint`, `static`); previous pass 51 run `51335504811` (commit `b97744a`) passed all four jobs
(`tests` 299/7128 on SQLite, `database` MariaDB 10.11 migrations/seeders + 299/7128, `lint`,
`static`); previous pass 50 run `51234301313` (commit `87d17e4`) passed all four jobs
(`tests` 295/6953 on SQLite, `database` MariaDB 10.11 migrations/seeders + 295/6953, `lint`,
`static`); previous pass 49 run `51227228758` (commit `c33c0c1`) passed all four jobs
(`tests` 292/6818 on SQLite, `database` MariaDB 10.11 migrations/seeders + 292/6818, `lint`,
`static`); pass 48 run `51122509553` (commit `d5190b8`) passed all four jobs
(`tests` 288/6566 on SQLite, `database` MariaDB 10.11 migrations/seeders + 288/6566, `lint`,
`static`); pass 47 run `51117215885` (commit `167d3a3`) passed all four jobs
(`tests` 284/6437 on SQLite, `database` MariaDB 10.11 migrations/seeders + 284/6437, `lint`,
`static`); pass 46 run `51110008801` (commit `050d9db`) passed all four jobs
(`tests` 280/6322 on SQLite, `database` MariaDB 10.11 migrations/seeders + 280/6322, `lint`,
`static`); pass 45 run `51105047369` (commit `11f369d`) passed all three jobs
(`tests` 280/6322, `lint`, `static`); pass 44 run `51099384695` (commit `62d32b9`) passed all three jobs
(`tests` 278/6179, `lint`, `static`); pass 43 run `51047911646` (commit `f31c325`) passed all three jobs
(`tests` 275/6132, `lint`, `static`); pass 42 run `51006331792` (commit `88ea23a`) passed all three jobs
(`tests` 271/6091, `lint`, `static`); pass 41 run `51000417134` (commit `6c08d9e`) passed all three jobs
(`tests` 268/6039, `lint`, `static`); pass 40 run `50970079785` (commit `2fb729f`) passed all three jobs
(`tests` 267/6022, `lint`, `static`); pass 39 run `50873345536` (commit `419b686`) passed all three jobs
(`tests` 263/5985, `lint`, `static`); pass 38 run `50868129766` (commit `3970c8d`) passed all three jobs
(`tests` 258/5883, `lint`, `static`); pass 37 run `50715632889` (commit `46cdf46`) passed all three jobs
(`tests` 256/5794, `lint`, `static`); pass 36 run `50712169627` (commit `f059ec4`)
passed all three jobs (`tests` 254/5618, `lint`, `static`); pass 35 run `50658525786` (commit `3f2fbd6`)
passed all three jobs (`tests` 251/5521, `lint`, `static`); pass 34 run `50650219102` (commit `f881fd9`) passed
all three jobs (`tests` 248/5510, `lint`, `static`); pass 33 run `50648276792` (commit `45e8445`) passed
all three jobs (`tests` 246/5479, `lint`, `static`); pass 32 run `50603673797` (commit `cad488c`) passed
all three jobs (`tests` 243/5448, `lint`, `static`); pass 31 run `50601597981` (commit `8538545`, feature
commit `0692b35`) passed all three jobs (`tests` 239/5381, `lint`, `static`); pass 30 run
`50599589835` (commit `e6ec4bb`) passed
all three jobs (`tests` 237/5347, `lint`, `static`); pass 29 run `50597947869` (commit `b17801a`) passed all three
jobs (`tests` 235/5291, `lint`, `static`); pass 28 run `50528731122` (commit `2e67039`) passed all three
jobs (`tests` 230/5224, `lint`, `static`); pass 27 run `50525991296` (commit `465c687`) passed all three jobs (`tests`
221/5157, `lint`, `static`); pass 26 run `50514210327` (commit `eaae8c4`) passed all three jobs (`tests`
220/5139, `lint`, `static`); pass 25 run `50504858075` (commit `516507f`) passed all three jobs (`tests`
213/5089, `lint`, `static`); pass 24 run `50502133691` (commit `18ee075`) passed all three jobs (`tests`
211/4246, `lint`, `static`); pass 23 run `50446205929` (commit `b4a4993`) passed all three
jobs (`tests` 208/4102, `lint`, `static`); pass 22 run `50444043883` (commit `5744c0e`) passed all three
jobs (`tests` 201/3743, `lint`, `static`); pass 21 run `50441764310` (commit
`8865489`) passed all three jobs (`tests` 199/3501, `lint`, `static`); pass 20 run
`50440431297` (commit `a653a02`) passed all three jobs (`tests` 198/3492, `lint`, `static`);
pass 19 run `50386256365` (commit `e628589`) passed all three jobs (`tests` 189/3356, `lint`,
`static`); post-pass 19 dashboard routing fix run `50389841652` (commit `816adb1`) passed all
three jobs (`tests` 194/3411, `lint`, `static`); pass 18 run `50372023461` (commit `53a80d4`)
passed all three jobs (`tests` 184/3269, `lint`, `static`; docs-only run `50372463780` passed
too); previous pass 17 run `50224255588` passed all three jobs (`tests` 178/3182, `lint`,
`static`). Note: the
repository uses GitHub's SHA-256 object format, so the workflow uses `actions/checkout@v7`
and `tests/Unit/.gitkeep` is tracked (K-44 closed).

Then in the browser:

1. `GET /` renders the public school directory.
2. `GET /login` accepts `admin` / `Admin@12345` and forces a password change.
3. `/dashboard` loads without a 500 and the sidebar matches the account's permissions.
4. Registering a school shows a temporary administrator password exactly once.

## 7. Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| `SQLSTATE[HY000] [2002] Connection refused` | MariaDB not running | Start `mysqld.exe` (section 2.1) |
| `Unable to locate file in Vite manifest` | Stale cached view from another project | IEMS does not use Vite; run `php artisan view:clear` |
| `Base table or view not found` | Migrations not run | `php artisan migrate --force` |
| Logos/ID cards broken | Storage link missing | `php artisan storage:link` |
| SMS rows stuck at `queued` | No queue worker | `php artisan queue:work` |
| SMS rows at `pending_configuration` | No live or sandbox gateway configured (or sandbox without `webhook_secret`) | Configure a gateway in Settings → Integrations (`mode=live` with credentials, or `mode=sandbox` locally; see `SMS_INTEGRATION_GUIDE.md`) |
| SMS rows at `sandbox_accepted` | Sandbox integration enabled | Expected — no real SMS was sent; use `php artisan sms:simulate-delivery` to test the signed receipt path (`SMS_INTEGRATION_GUIDE.md`) |
| API requests return 401 | Missing/invalid/revoked Sanctum token, suspended user, or forced password change | Sign in via `POST /api/v1/auth/login` (5/min per login + IP), change password via web if forced; see `API_DOCUMENTATION.md` §8 |
| Payment callback quarantined (202) | Callback didn't match a pending payment or had `failed`/`pending`/unsupported status | Inspect `payment_webhooks.processed/error` and `audit_logs` (`finance.webhook_quarantined`); finance verifies/rejects manually — never auto-verified (`PAYMENT_INTEGRATION_GUIDE.md` §9) |
| Email logs at `unconfigured` | Mailer is `log`/`array` or SMTP/from settings are incomplete | Configure `MAIL_MAILER=smtp` and full `MAIL_*` credentials; use Settings → Send test email |
| `backup:files` / `backup:verify` / `backup:decrypt` fails to decrypt | Missing/changed `BACKUP_ENCRYPTION_KEY`/`APP_KEY`, or `IEMSENC2` ciphertext/header/tag was tampered with, truncated or has trailing data | Restore the key that was active when the archive was created; ensure the sidecar matches. Encrypted database dumps and files archives are not recoverable without the key, and tampered `IEMSENC2` archives fail authentication with no output written |
| Platform → Backups returns 403 | Account lacks `backups.manage` or platform access (school roles / `multi_school_admin`) | Sign in as `super_admin` for platform backups |
| `419 Page Expired` | CSRF token/session expired | Reload the form; check `SESSION_DRIVER` |
| 403 on every workspace page | Account has no school linked | Link the user to a school or use a school account |
| `Class "IntlDateFormatter" not found` | `intl` disabled | Enable `extension=intl` in `php.ini` |
| Very slow migrations | Local MariaDB DDL on XAMPP | Be patient (minutes, not seconds); do not interrupt |

Logs: `storage/logs/laravel.log`. Queue failures: `failed_jobs` table
(`php artisan queue:failed`).
