# IEMS — Integrated Education Management System

IEMS is a multi-school education management platform built with Laravel. It combines a
School Management System (SMS), a Learning Management System (LMS) and a monitoring &
evaluation (M&E) analytics layer on one authoritative dataset: every student has exactly
one identity, shared by enrolment, attendance, examinations, finance, LMS progress and
analytics.

> **Honest status:** the application runs locally with a server-rendered Blade UI **and a
> bearer-token REST/JSON API v1** (`/api/v1`, Laravel Sanctum) and TOTP two-factor
> authentication for privileged accounts. The automated test suite
> passes (**467 tests / 15148 assertions**, 83 classes locally on SQLite; pass 80 code
> commit `0b05409` / docs commit `76f2061` CI run `53227910767` on `76f2061` passed all
> four jobs including MariaDB 10.11; pass 81 code commit `64839d8` / docs commit `7be3a87` CI
> run `53233387260` on `7be3a87` passed all four jobs including MariaDB 10.11; pass 79 code commit
> `d56a98b` / docs commit `5cb20c7` CI run `53184144071` on `5cb20c7` passed all four jobs
> including MariaDB 10.11; pass 78 code commit `c2e6ce2` / docs commit `023165f` CI run
> `53175980168` on `023165f` passed all four jobs including MariaDB 10.11; pass 77 docs
> CI run `53090757970` on `5ddea91` passed all four jobs including MariaDB 10.11; pass 76 docs
> CI run `53021524453` on `75e42f4` passed all four jobs including MariaDB 10.11; passes
> 73-75 docs CI run `53019640557` on commit `b8cbd0a` passed all four jobs including
> MariaDB 10.11;
> pass 72 CI run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four
> jobs including MariaDB 10.11; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; pass 70 CI run
> `52836667699` on `e1666d3` (code commit `cadfbff`) passed all four jobs including
> MariaDB 10.11; pass 69 CI run `52752073745` on `5df1723` (code commit `4f96dac`) passed
> all four jobs including MariaDB 10.11; pass 68 CI run `52098582400` on `9e41cd1` passed
> all four jobs). Real SMS delivery and real online
> payment capture are **not live** because Ethio telecom/provider credentials do not exist
> in this environment; drivers, signed callback endpoints (`/sms/callback/{provider}`,
> `/payments/callback/{provider}`), sandbox mode and local simulation commands are
> implemented and tested locally, with honest statuses (`pending_configuration`,
> `sandbox_accepted`, `pending` verification) — nothing is faked. A payment is never marked
> verified without a finance officer's decision. The email channel defaults to the `log`
> mailer (`unconfigured`); configure SMTP for real delivery. See
> `MODULE_IMPLEMENTATION_STATUS.md` and `KNOWN_ISSUES.md`.

## Stack

| Layer | Choice |
| --- | --- |
| Framework | Laravel 13.46 (PHP 8.3) |
| Database | MariaDB 10.11 / MySQL 8 (SQLite in-memory for tests) |
| UI | Blade templates, Bootstrap 5.3.3 + Bootstrap Icons + Chart.js served locally from `public/vendor` (plus vendored MIT `h5p-standalone` 3.8.2 for H5P runtime) and app assets in `public/assets` (`app.css`, delegated `app.js` including pass 64 responsive-table labels/scroll regions, pass 55 browser SDK `iems-api-client.js`, pass 63 `attendance-offline.js`, package player scripts) plus pass 55 static PWA files (`public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`, `public/assets/pwa/`) and pass 65 server-rendered `<x-empty-state>` inline SVG illustrations plus the permission-filtered school onboarding checklist pass 66 bulk-action toolbars/selection helpers for marks, attendance and invoices, pass 67 CSP-safe early theme bootstrap `assets/theme.js` with accessible light/dark toggles and `data-bs-theme` styling, and pass 68 server-rendered PDF downloads panel (`partials/pdf-exports` on staff/parent results and analytics student dashboard), and pass 69 Results-index `Export Excel`/`Export PDF` transcript-preparation roster links preserving filters; no npm build required. Every response carries a per-request nonce CSP (with `report-uri`/`report-to`/`Reporting-Endpoints` and a throttled, sanitised, log-only report collector at `POST /security/csp-report`) and browser security headers; successful token-authorised package runtime assets use the `package_runtime` profile so sandboxed SCORM/H5P frames can run while normal pages keep strict `X-Frame-Options: DENY`/`frame-ancestors 'none'` |
| PDF | `barryvdh/laravel-dompdf` 3.1 |
| XLSX | Dependency-free `App\Services\XlsxWriterService` using PHP `ZipArchive` (single-sheet inline-string workbooks with bold/frozen header; pass 69 roster export; no Composer package) and `App\Services\XlsxReaderService` (pass 80 student import: first worksheet, shared/inline/formula strings, sparse cells, date formats, 10,000-row/256-column caps, `ZipArchive`/DOM/XML only) |
| Auth | Session authentication (web) + Laravel Sanctum bearer tokens (REST API v1; expiring tokens with `api` ability, default 30 days via `SANCTUM_TOKEN_EXPIRATION`), TOTP two-factor authentication (mandatory for privileged roles), custom RBAC, school-level tenancy |
| Queue | Database queue (required for SMS delivery, campaigns, email notifications and pass 68 queued report-card/transcript PDF exports) |
| Scheduler | `db:backup` daily 01:30 (encrypted + checksummed database dumps), `backup:files` daily 01:45, `queue:health` every 15 minutes (read-only warning log / monitor exit), `library:accrue-fines` daily 02:00, `audit:prune` daily 02:15, `payments:reconcile` hourly at :15, `sms:dispatch-scheduled` every minute, `sanctum:prune-expired --hours=24` daily 02:30, `pdf-exports:prune` daily 02:40 (pass 68 expired/stale PDF export cleanup with `--dry-run`), `reports:run-scheduled` daily 02:45 (scheduled snapshots with opt-in delivery) |

## Quick start (XAMPP on Windows)

```powershell
cd C:\xampp\htdocs\iems

# 1. Start MariaDB (if it is not already running)
C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini --standalone

# 2. Create the database once
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS iems CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 3. Install dependencies and configure
C:\xampp\php\php.exe C:\xampp\php\composer.phar install
copy .env.example .env
C:\xampp\php\php.exe artisan key:generate

# 4. Edit .env: DB_CONNECTION=mysql, DB_DATABASE=iems, DB_USERNAME=root, DB_PASSWORD=
#    APP_URL=http://localhost/iems/public

# 5. Migrate and seed the RBAC catalogue
C:\xampp\php\php.exe artisan migrate --force
C:\xampp\php\php.exe artisan db:seed --force

# 6. Serve the application (or use Apache with the vhost pointing at public/)
C:\xampp\php\php.exe artisan serve

# 7. In a second terminal, run the queue worker (SMS, email and queued PDF export jobs)
C:\xampp\php\php.exe artisan queue:work
#    Pass 68 report-card/transcript PDF exports stay queued until this worker runs.
#    Platform admins can monitor pending/failed jobs at Platform > Queue health
#    (`platform.queue.manage`; retries require this worker to be running).
```

Full instructions (including Apache, production hardening and troubleshooting) are in
`INSTALLATION_GUIDE.md`.

For local UI exploration and cross-school analytics, two optional idempotent sample schools can be seeded:

```powershell
C:\xampp\php\php.exe artisan db:seed --class=AbadirSecondarySchoolSeeder --no-interaction
C:\xampp\php\php.exe artisan db:seed --class=AbokerSecondarySchoolSeeder --no-interaction
```

They run in local/development environments only (not part of `DatabaseSeeder` and both refuse to run in production). **Abadir Secondary School** (`ABADIR`, accounts such as `abadir.teacher`, `abadir.student`, `abadir.parent`; password `Abadir@Demo2026`) and **Aboker Secondary School** (`ABOKER`, accounts such as `aboker.teacher`, `aboker.student`, `aboker.parent`; password `Aboker@Demo2026`) each seed current and historical `2025/2026` terms, published exams/marks, attendance, LMS activity, promotion records, finance, library and timetable data; privileged demo accounts still require two-factor enrolment.

## First sign-in

After `php artisan db:seed`, one platform account exists:

| Field | Value |
| --- | --- |
| Username | `admin` |
| Password | `Admin@12345` |

The account is flagged `must_change_password`, so the first sign-in forces a password
change. Use **Platform → Schools** to register a school; the provisioning workflow creates
the school, its first administrator (temporary password), a default grading scale, the
absence SMS and email templates, the student number format and an audit row.

## What works

- Multi-tenant school registration and provisioning, platform school switching.
- Academic structure for Grades 7-12: years, terms, grades (levels 7-12 enforced), sections, subjects, classrooms.
- Admission with permanent student numbers (configurable format in Settings with live
  preview, locked once numbers are issued), duplicate detection, guardian linking, phone
  verification, and student/parent portal accounts.
- Controlled duplicate student detection and record merging (`/students/duplicates`,
  `students.view` + new `students.merge` permission): identity-signal candidate pairs (name+DOB,
  national ID, registration number, shared guardian/phone), non-mutating merge preview, and
  transactional merge that fills blank profile fields, dedupes guardian links, moves or
  suspends portal accounts, moves 23 related record groups while preserving conflicting
  unique/same-year rows on the archived source, snapshots both records, logs/audits
  `student.merged`, soft-deletes the source with a merge pointer, redirects merged profiles to
  the surviving master profile, shows merge history and hides mutating forms on archived
  profiles; merged rows are excluded from roster/default/duplicate queries.
- Student CSV/Excel import wizard (`/students/import`, `students.import` permission; Excel
  support pass 80): download a CSV or XLSX template, upload a CSV/TXT/XLSX file for an
  academic year, map arbitrary columns to student fields with header alias suggestions,
  dry-run preview with per-row validation and section capacity checks, download an error
  report for invalid rows and confirm transactional import of valid rows (guardians linked
  as unverified primary); `.xlsx` files are parsed dependency-free by `XlsxReaderService`
  and normalized into the same CSV pipeline (dates/numbers handled, format recorded as
  `source_format`); temporary uploads are private to the school and uploading user, imports
  are audited and the legacy import endpoint accepts CSV/TXT/XLSX and delegates to the same
  service.
- Guardians CSV import wizard (`/students/guardians/import`, `guardians.manage` permission):
  download a template, upload a CSV, map columns to student number and guardian fields,
  dry-run preview with per-row validation, download an error report, and confirm linking
  guardians to active same-school students via the admission service (existing guardians are
  reused by phone, the first guardian stays primary, phone verification is not bypassed);
  temporary uploads are private to the school and uploading user and the batch is audited.
- Dedicated parent/guardian management (`/guardians`, pass 81; `guardians.view` for directory
  and profiles, `guardians.manage` for create/edit/verify/unverify/portal account/student
  link-unlink; existing `students.guardians.*` routes preserved): global shared guardians are
  scoped through active-school `student_guardians` links (including archived/merged history,
  shown review-only), contact data is normalized and validated with global phone uniqueness
  (duplicate creates are refused with direction to the directory; phone changes reset
  verification), verify/unverify toggles and portal-account provisioning are idempotent and
  audited, links carry primary/emergency flags, and portal accounts require a current active
  student link. Sidebar and students-index directory links are exposed under `guardians.view`.
- Custom report builder (`/reports/custom`, pass 49) with opt-in scheduled delivery (pass 50):
  saved school-scoped definitions for students, attendance, finance, results, library
  circulation, staff attendance and staff leave (pass 72) with validated
  type-specific filters, dry-run previews (first 25 rows plus total count, no writes), filtered
  streaming CSV exports and local CSV snapshots stored under
  `reports/{schoolId}/definition-{id}.csv` (manual snapshots remain local only). `reports.view`
  gates the list/preview, `reports.export` gates CSV export and snapshot download as well as
  delivery configuration, and the new `reports.custom` permission gates create/edit/delete and
  manual snapshots. Definitions are unique per school, changing type or filters clears stale
  snapshots and deletes remove them; `reports:run-scheduled {--school=} {--dry-run}` (scheduled
  daily 02:45) generates due daily/weekly/monthly snapshots and, when configured, delivers them
  by email CSV attachment and/or uploads the snapshot plus `.sha256` sidecar to
  `REPORT_OFFSITE_DISK` (`{REPORT_OFFSITE_PATH}/{school_id}/definition-{id}/{filename}`) with
  honest `sent`/`queued`/`uploaded`/`accepted`/`partial`/`failed` outcomes, audit entries
  (`report.definition_created`/`updated`/`deleted`, `report.snapshot_generated`/`failed`,
  `report.delivery_completed`/`partial`/`failed`) and failure exit codes; the default `log`
  mailer records `unconfigured` rather than claiming delivery. Pass 70 adds live XLSX, PDF and
  standalone HTML export formats (`?format=xlsx|pdf|html`, CSV default) using the same
  validated filters and `reports.export` guard: XLSX reuses `XlsxWriterService` (bold/frozen
  header), PDF/HTML share a print-friendly landscape report template, and unknown formats
  return 404. Pass 71 makes snapshot and scheduled-delivery formats configurable per
  definition (`report_definitions.snapshot_format`, default `csv`; XLSX/PDF/HTML selectable):
  snapshots are stored at `reports/{schoolId}/definition-{id}.{ext}`, downloads and scheduled
  email/off-site artifacts use format-specific extensions, MIME types and `.sha256` sidecars,
  changing the format clears the stale snapshot and delivery state, omitted/legacy payloads
  fall back to CSV, and CSV defaults remain unchanged. Pass 72 adds library circulation
  (loans by title/status/borrowed date, fine/renewal/accrued-day columns), staff attendance
  (staff/status/date filters with department/position/remarks) and staff leave (staff/type/
  status/overlapping date range with inclusive days and approver) sources, all school-scoped
  and compatible with existing preview/export/snapshot/delivery paths.
- File upload safety (F-38, pass 18; archive entry scanning pass 31): named profiles enforce
  allow-listed extensions, size limits, safe filenames, content signatures and UUID storage;
  the built-in scanner rejects EICAR/script payloads, decompresses and scans ZIP/Office Open
  XML entries (blocked entry extensions, unsafe paths, nested archives, encrypted entries,
  configured entry-count/expansion limits) and optionally runs a fail-closed external scanner;
  blocked uploads are audited as `security.upload_blocked`.
- Teacher/staff records, assignments, timetables with substitution requests/assignment
  (pending or assigned cover, conflict checks against regular periods and other
  substitutions), leave, staff attendance with register locking, correction requests and
  approve/reject review (locked dates block direct edits with 423 and approved leave skips
  them).
- Attendance registers, locking, corrections with approval, absence SMS outbox with
  idempotency and honest delivery states; per-school SMS provider configuration; school-scoped
  email templates, queued email delivery with retries and honest `email_logs`
  (`queued`/`sent`/`failed`/`unconfigured`) plus a Settings test-email form and recent log.
  Pass 60 expands `GET /attendance/reports` (and adds `GET /attendance/reports/export`) with
  daily, weekly, monthly, term, annual and custom-range periods, summary rates that keep
  present and late separate (`rate = (present + late) / total`, `absence_rate = absent /
  total`), absenteeism breakdowns by subject, section, grade and school, configurable
  per-school follow-up thresholds (attendance below 75%, absence above 20%, or 3 consecutive
  absence days by default; consecutive trigger disabled at 0), flagged-student follow-up
  lists with reasons and links to student monitoring, accessible daily and period trend
  charts with data tables, guarded CSV/PDF exports and cross-school attendance comparison on
  platform reports.
- Historical performance regression and prediction (module 45, pass 61): `RegressionService`
  builds a deterministic leakage-free historical student-period model from published
  examination marks with prior-only predictors (prior average, subject performance,
  attendance/absence, assignment completion/marks, LMS engagement, lesson completion, quiz
  performance and historical academic progress), temporal holdout when at least two target
  periods exist (deterministic student holdout fallback), OLS multiple linear regression with
  feature selection, train/test metrics (R²/MAE/RMSE/max/median absolute error/mean bias), a
  held-out logistic pass/support classifier (threshold 50, skipped honestly when training
  classes are insufficient), training-only descriptive statistics, correlations and simple
  linear regressions, three-period trend/forecast analysis, student/level forecasts with
  approximate intervals (±1.96 × test RMSE, not formal prediction intervals), stored model
  metadata/validation method/limitations, refusal on insufficient or single-period data and
  advisory-only disclaimers. Predictions distinguish observed from estimated values and never
  independently determine admission, promotion, retention, punishment or graduation. The
  analytics dashboard shows metadata, evaluation/diagnostic/variable/descriptive/simple-
  regression tables, trend/actual-vs-predicted/residual/simple-regression/confidence-interval
  charts with accessible data tables and forecast tables; platform predictions combine each
  school's latest independently trained model's stored school-level forecast with no
  cross-school training. Migration
  `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extends
  `predictive_models`/`predictions`; a follow-up CI fix migration
  `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php` widens
  `predictions.split` for forecast labels (32 migrations = 29 application + 3 framework after
  pass 61; 96 tables).
- School performance and comparative analysis (module 46, pass 61):
  `ComparativeAnalysisService` computes school-level indicators and comparisons across
  schools, grades, sections, subjects, courses, academic years and terms covering attendance,
  examination performance, student progression, LMS engagement and course completion with
  interactive filters, accessible visualizations/data tables and honest no-data states;
  progression/promotion outcomes are excluded when a specific term is selected. New routes:
  `GET /analytics/comparison` (`analytics.comparison`, `analytics.view`/`throttle:analytics`),
  `GET /platform/reports/comparison` (`platform.reports.comparison`,
  `platform.reports.view`/`throttle:reports`, matches shared academic year/term names across
  schools) and `GET /platform/reports/predictions` (`platform.reports.predictions`,
  `platform.reports.view`/`throttle:reports`). Cross-school query IDs return 404; school-scoped
  admins receive 403 on platform comparison/predictions; no new permissions, roles,
  schedules, dependencies, config or env keys.
- Educational M&E dashboard and configurable indicator definitions (module 47, pass 62):
  `IndicatorDefinition` provides an 18-metric built-in catalogue (student enrolment,
  registration trends, student attendance, absenteeism, academic achievement, examination
  results, pass rates, failure rates, student retention, promotion, graduation, dropout, LMS
  enrolment, LMS usage, learning progress, course completion, teacher workload and school
  performance) with school overrides and custom definitions; definitions carry name,
  definition, numerator/denominator, calculation method, data source, reporting period,
  responsible unit, performance threshold/direction and data-quality status, and map to fixed
  computed metrics (arbitrary formulas are not executed). `MonitoringEvaluationService`
  evaluates all 18 indicators honestly from observed records by school, academic year, term,
  grade, section and subject (including registration trend, threshold statuses, school-defined
  threshold disclaimer, academic-year-scoped retention/dropout where dropout is a
  transferred/withdrawn proxy, term exclusion of promotion/graduation, teacher workload and
  school performance as the unweighted mean of available observed percentage rates) with
  accessible Chart.js charts and data tables. New routes: `GET /analytics/monitoring`
  (`analytics.monitoring`, `analytics.view`/`throttle:analytics`),
  `GET /platform/reports/monitoring` (`platform.reports.monitoring`,
  `platform.reports.view`/`throttle:reports`), `GET /indicators/definitions`
  (`indicators.definitions.index`, `analytics.view`) and definitions CRUD/restore
  (`indicators.definitions.store/update/destroy/restore`, `indicators.manage`; tenant-scoped
  and audited). Migration `2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php`
  adds `indicator_definitions` and extends `educational_indicators` (33 migrations = 30
  application + 3 framework, 97 tables); no new permissions, roles, schedules, dependencies,
  config or env keys.
- Offline attendance capture with conflict-safe sync (F-24, pass 63): `attendance_sessions.revision`
  (incremented by web store, lock, approved correction review and applied sync) and
  `attendance_sync_submissions` (per-school idempotency key, SHA-256 payload hash, HTTP/result
  status, conflict code, response payload) support shared `AttendanceSyncService` at
  `POST /attendance/sync` (`attendance.sync`) and `POST /api/v1/attendance/sync`
  (`api.v1.attendance.sync`), both under `can:attendance.mark`. Same key+payload+user replays
  HTTP 200 `status=replayed` without mutation; key reuse with different payload/user or
  locked/stale/roster-changed registers return HTTP 409 (`idempotency_conflict`,
  `session_locked`, `session_changed`, `roster_changed`) with base/server revisions and the
  canonical server session; 422 validation failures are not persisted. Applied syncs upsert
  records transactionally, cancel pending absence alerts when absent is corrected, queue
  alerts after commit and audit `attendance.synced`; conflicts audit `attendance.sync_conflict`.
  The mark page adds an offline card/queue UI, live regions, conflict notice, hidden
  `base_revision`/`base_session_id` fields and external `public/assets/attendance-offline.js`
  (`localStorage` key `iems.attendance.queue.v1.<school>-<user>`) that queues offline/network/
  5xx/auth failures, auto-flushes on `online`/page load, retains conflict/failed entries for
  explicit discard and is disabled on locked registers. Migration
  `2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php` brings totals to 34
  migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 406 routes
  (348 web + 55 API v1 + 2 callbacks + 1 CSP report); no new permissions, roles, schedules,
  dependencies, config or env keys. Pass 66 adds one web route (`POST /finance/invoices/bulk`, `finance.invoices.bulk`, `can:finance.manage`) with no schema/permission/role/schedule/dependency/config/env change; OpenAPI/SDK cover 55 operations. Pass 67 adds the CSP-safe dark-mode theme bootstrap `public/assets/theme.js` (localStorage `iems.theme`, system `prefers-color-scheme` fallback, Chart.js refresh hooks), shared theme partials in all 7 HTML layouts and dark tokens overrides in `app.css` with no schema/route/permission/role/dependency/config/env change. The service worker still
  never caches API responses or authenticated HTML, so the mark page must already be open on
  the device; real browser offline/PWA/service-worker behavior requires manual verification.
- Mobile-first table patterns (F-47, pass 64): `public/assets/app.js` progressively enhances
  server-rendered data tables in `.table-responsive` with `data-label` header attributes
  (`iems-mobile-table`, empty/colspan handling, per-table row scoping) and makes horizontally
  overflowing `.table-responsive` wrappers keyboard-focusable labelled regions with a debounced
  resize sync. `public/assets/app.css` stacks labelled rows as cards below 768 px, visually
  hides `thead` while keeping it for assistive technology, handles `tfoot`/empty rows and
  controls, and keeps a touch-scrollable focused horizontal fallback for non-JS/opted-out
  tables. The grading-scale table and nested exam-detail table gained `.table-responsive`
  wrappers; the weekly timetable grid opts out with `data-no-mobile-table`. No schema, route,
  permission, role, schedule, dependency, config or env change; tests cover CSS/JS logic and
  rendered markup, while real-device visual/keyboard/screen-reader verification remains manual.
- Empty-state illustrations and onboarding checklist (F-48, pass 65): new anonymous
  `<x-empty-state>` Blade component (`icon`, `title`, `message`, `variant`, `compact` props)
  renders a shared inline SVG partial with 10 decorative variants (`students`, `calendar`,
  `finance`, `exams`, `courses`, `messages`, `platform`, `security`, `library`, `generic`) and
  maps common icon names to variants; the illustration wrapper is `aria-hidden="true"`, the SVG
  uses `role="presentation"`/`focusable="false"`/`aria-hidden="true"` and no inline styles. All
  122 legacy `<div class="empty-state">` blocks across 90 Blade views were migrated to
  `<x-empty-state>`; `public/assets/app.css` adds illustration/compact and onboarding checklist
  styles. `SchoolOnboardingService::checklist()` builds a school-scoped, permission-filtered
  7-step setup checklist (current academic year, grades/sections, subjects, active teacher,
  active student, active fee structure, timetable session) shown at the top of the school
  dashboard only when the user has accessible incomplete steps, with an accessible progress
  bar, completion markers and safe action links. No schema, route, permission, role, schedule,
  dependency, config or env change; tests cover service/dashboard behavior and static/rendered
  markup, while real browser/device visual/keyboard/assistive-technology verification remains
  manual.
- Bulk actions for marks, attendance and invoices (F-49, pass 66): `resources/views/exams/show.blade.php`
  adds a selection-aware `data-bulk-form`/`data-bulk-kind="marks"` toolbar (live count/status
  regions, score input with `step="any"`, Set score using `data-bulk-max`, Mark absent) and
  labelled per-student checkboxes only when `$canEditMarks` and the user has `exams.marks`
  (published/locked exams hide the controls); staging clears Absent for scored rows and clears
  marks for absent rows, then existing `exams.marks.store` persists (no misleading Clear
  action). `resources/views/attendance/mark.blade.php` adds `data-bulk-form`/`data-bulk-kind="attendance"`
  with status select (`$statusOptions`), Apply status, Clear remarks, live count/status
  regions and labelled checkboxes only on unlocked registers; `data-mark-all` is scoped to the
  closest form and dispatches `change` events so offline capture still tracks edits, and
  existing save/offline-sync persistence is unchanged. `resources/views/finance/invoices/index.blade.php`
  adds a `finance.manage` bulk due-date form (`data-confirm`, select-all and `invoice_ids[]`
  checkboxes, required today-or-later date, disabled-until-selected submit; paid/cancelled
  checkboxes disabled). New web route `POST /finance/invoices/bulk` (`finance.invoices.bulk`,
  `can:finance.manage`) validates 1-200 distinct tenant-scoped IDs and a today-or-later date,
  atomically rejects any selection containing a non-`unpaid`/`partial` invoice, updates only
  `due_date` transactionally, audits `finance.invoices_bulk_due_date_updated` and redirects
  back. `public/assets/app.js` adds `bulkSelection()` (excluding disabled inputs),
  `selectedBulkInputs()`, `selectedBulkRows()`, `announceBulkStatus()`, `updateBulkFormState()`,
  `handleBulkAction()` (marks range validation via `data-bulk-max`/`setCustomValidity`,
  attendance radio/remark `input`/`change` dispatch) and change/input/click/init wiring;
  `public/assets/app.css` adds `.iems-bulk-toolbar` styles (no inline styles; CSP unchanged).
  No schema, migration, permission, role, schedule, dependency, config or env change; web
  routes total 406. New `BulkActionsTest` 4/73; full suite 396/12550 across 69 classes;
  automated local Chrome (CDP) verification exercised marks staging + save persistence,
  attendance staging controls and invoice bulk due-date update + persistence (local demo
  database restored afterward); attendance save persistence was covered by automated tests
  because the local demo database had pending pass 63 attendance-sync migrations, and
  physical-device/touch and actual screen-reader verification remain manual.
- Dark mode polish (F-50, pass 67): `public/assets/theme.js` is loaded synchronously before
  CSS through `resources/views/partials/theme-init.blade.php` in all 7 HTML layouts
  (`layouts/app`, `auth/login`, `auth/two-factor`, `public/home`, `public/school`,
  `public/verify`, `errors/layout`) so the stored `iems.theme` choice or system
  `prefers-color-scheme` applies before paint without inline scripts/styles; a shared
  `partials/theme-toggle` button (`type="button"`, `data-theme-toggle`, decorative
  `data-theme-icon`, dynamic `aria-label`/`title` "Switch to dark/light theme") is wired in
  each layout. The script also syncs `meta[name="theme-color"]`, listens for system-theme
  and cross-tab `storage` changes, dispatches `iems:themechange` and exposes
  `window.IemsTheme` (`get`/`set`/`toggle`/`chartPalette`/`chartColor`/`configureCharts`/
  `refreshCharts`). `public/assets/app.css` uses light/dark custom properties with dark
  Bootstrap palette values, overrides legacy light utility classes and keeps white-panel
  exceptions, offline system-dark fallback and print light overrides; the parent results
  SVG performance chart uses theme classes instead of hard-coded fills. Chart.js defaults
  and existing instances refresh from CSS tokens with `CHART_COLOR_TOKENS` mapping for
  dataset literals across all 8 chart views. The three public/error layouts now reference the
  existing local `bootstrap-icons.min.css` so toggle icons render. `public/sw.js` bumps the
  static cache to `v2` and precaches `assets/theme.js`; `public/offline.html` adds
  `color-scheme: light dark` while remaining script-free/style-attribute-free.
  `DarkModeTest` 5/229, `AccessibilityTest` 18/2023 (dark WCAG AA palette checks) and
  `PwaBaselineTest` 5/99 cover layouts/markup/CSS/tokens/chart-literal coverage/cache v2;
  full suite 402/12922 across 70 classes; 155 Blade views; no schema, route, permission,
  role, schedule, dependency, config or env change. Automated local Chrome (CDP) verified
  light/dark tokens, toggle persistence/system fallback, offline dark CSS, public/auth/
  error/parent-portal pages, SVG/Chart.js refresh, keyboard activation and mobile overflow;
  physical-device and actual screen-reader verification remain manual.
- Queue PDF generation (F-42, pass 68): staff (`POST /results/students/{student}/pdf-exports`,
  `results.pdf-exports.store`, `can:results.view`) and linked parents (`POST
  /portal/parent/children/{student}/pdf-exports`, `portal.parent.pdf-exports.store`, report
  card only) queue report-card/transcript PDFs tracked in new `pdf_exports`
  (migration `2026_12_27_102855_create_pdf_exports_table.php`), rendered by
  `GeneratePdfExportJob` (`PdfExportService`, DomPDF, private `local` disk
  `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, 24-hour expiry, failure cleanup/audits,
  `$tries = 1`, `$timeout = 300`). Owner-only tenant-scoped downloads live at `GET
  /pdf-exports/{pdfExport}/download` (`pdf-exports.download`), the `partials/pdf-exports`
  panel shows status/error/download/expiry/refresh-worker notes on staff results, parent
  results and analytics student dashboard, and `pdf-exports:prune` runs daily at 02:40 with
  `--dry-run` (10 schedules). Legacy synchronous report-card/transcript routes remain, and
  finance receipts, library labels and attendance report PDFs stay synchronous. Counts:
  409 routes (351 web + 55 API v1 + 2 callbacks + 1 CSP report), 35 migrations (32
  application + 3 framework), 99 tables, 84 models, 38 factories, 156 Blade views, 81
  controllers, 89 permissions, 17 roles and 10 schedules; no new permissions/roles/
  dependencies/config/env keys and no API v1/OpenAPI/SDK change (still 55 operations).
  `PdfExportTest` 7/106; full suite 409/13033 across 71 classes; migration applied on local
  MariaDB; `pdf-exports:prune --dry-run` 0/0; `pint --dirty`, `view:cache`/`view:clear` and
  `git diff --check` clean; no JS/assets changed. Queued PDFs require a running queue worker
  (`php artisan queue:work`); tests use `QUEUE_CONNECTION=sync`/`Queue::fake()` and
  `Storage::fake`; no manual real-browser click-through or real database-queue worker
  end-to-end run was performed; pass 68 CI run `52098582400` on `9e41cd1` passed all four
  jobs including MariaDB 10.11.
- Demo schools and analytics-ready seed data (pass 69): new local-only, production-guarded,
  idempotent `AbokerSecondarySchoolSeeder` creates **Aboker Secondary School** (`ABOKER`,
  demo password `Aboker@Demo2026`) with distinct Sidama/Hawassa branding and
  `aboker.admin`/`aboker.*` accounts. Shared `Database\Seeders\Concerns\SeedsAnalyticsDemoData`
  enriches both Abadir and Aboker with completed `2025/2026` Terms 1-3, historical
  `active`/`left_on=null` enrollments, published historical and current `2026/2027` Term 1
  exams/marks with deterministic pass/fail balance, attendance registers (including
  `2026-12-21`-`2026-12-23`), a historical LMS course with lessons/assignments/quiz attempts
  and promotion records so regression training/temporal holdout, comparative analysis, M&E
  evaluation/overview and trend workflows have data for both schools. Both demo seeders
  refuse to run in production and remain manual (not wired into `DatabaseSeeder`); local
  MariaDB seeding succeeded for both.
- Transcript-preparation student roster exports (pass 69): Results index adds `Export Excel`
  and `Export PDF` actions preserving `academic_year_id`, `academic_term_id`,
  `grade_level_id`, `section_id` and `q`; both call new `GET /results/roster/export`
  (`results.roster.export`, `can:results.view` + `throttle:exports`, `format=xlsx|pdf`
  default `xlsx`). `ResultService::rosterRows()` returns filtered active students with
  published assessment/subject counts, obtained/maximum/average/grade, batch attendance rate
  and `Ready` / `No published results` readiness. New dependency-free
  `XlsxWriterService` builds single-sheet inline-string XLSX packages with PHP `ZipArchive`
  (bold/frozen header, no Composer package); new `results/pdf/roster.blade.php` renders a
  landscape PDF with school/filter header, summary cards, roster table, readiness badges and
  empty state. Unknown formats and foreign/invalid year or term IDs return 404. Attendance
  report PDF exports were re-verified for daily, weekly, monthly and custom ranges.
  `DemoSchoolSeedersTest` 2/90, `ResultRosterExportTest` 5/69, `AttendanceAnalysisTest`
  8/183; full suite 417/13231 across 73 classes; 410 routes (352 web + 55 API v1 + 2
  callbacks + 1 CSP report), 35 migrations/99 tables unchanged, 157 Blade views, 81
  controllers, 89 permissions/17 roles/10 schedules; no JS/assets/dependencies/config/env or
  API v1/OpenAPI/SDK change (still 55 operations). `pint --dirty` and
  `view:cache`/`view:clear` clean; no manual Excel/LibreOffice visual review was performed
  (package/XML structure is test-verified).
- In-app notification inbox (`/notifications`) for every signed-in user with a topbar bell
  and unread badge, unread filter, mark read/read-all and safe internal deep links; database
  notifications are created for absence records (linked student/guardian accounts, respecting
  the school absence-alert switch), published announcements (audience/school scoped, author
  excluded, no duplicates on edit) and verified/rejected payments (linked portal accounts).
  In-app only: no external delivery is implied or claimed.
- Student and parent portals: student LMS/results/attendance/invoices; parent/guardian
  linked-child monitoring (pass 58) covers child profile, results and validated-period
  report-card PDFs, filtered attendance/absence history, timetable, assignments, LMS
  learning engagement (with pass 59 fee/access state), library/e-library resource summaries
  and loans, payment obligations/history and owned invoices (pending-only manual/online
  submission with fee status/policy), announcements,
  teacher/school contacts, guardian SMS notification history and in-app notification
  status, with accessible server-rendered SVG performance graphs; every child route checks
  the guardian link and tenant, audits `portal.parent.child_accessed`, returns 403 for
  unrelated children and 404 for cross-school/unknown records or invalid report-card
  periods, and parents keep only `messages.use`/`certificates.view` so direct e-library
  downloads are hidden.
- Bulk SMS campaigns (`/sms/campaigns`): composer with audiences parents/teachers/staff/
  students, grade/section/guardian-scope/verified/status filters, recipient preview with
  dedupe/missing/invalid counters, live GSM-7/UCS-2 character/segment counter, draft save/
  delete, scheduling for a future UTC time with every-minute `sms:dispatch-scheduled`
  dispatch, early dispatch/cancel and per-recipient delivery-status history; sandbox records
  `sandbox_accepted` and `delivered` only arrives through a signed callback
  (`sms.campaigns` permission). Per-school campaign switch, max recipients per campaign
  (default 2000) and daily recipient limit (default 5000) are editable in Settings
  (`settings.manage`), enforced when queueing and shown in the composer/preview, with
  scheduled campaigns deferred on temporary blocks and failed with `failure_reason` on
  permanent ones.
- Examinations: marks entry, submission, approval, publication, locking, item analysis,
  report cards, transcripts, certificates with public verification, exam-paper uploads
  (PDF/DOC/DOCX, private storage, section-authorised download/delete and audit), Aiken
  multiple-choice question import (pasted text or UTF-8 `.txt`, structured per-question/line
  errors, all-or-nothing transactional writes, max 500 questions) and invigilation
  rosters (lead invigilator/invigilator/reliever roles, optional room/notes, single lead
  per exam, duplicate-teacher rejection and same-date cross-exam warnings).
- Promotion decisions with criteria snapshots and applied enrolment changes.
- LMS: categories, courses, modules, lessons, progress, materials/library, assignments and
  grading, quizzes, course discussions with moderation, course-completion certificates,
  messaging, and SCORM 1.2 (`.zip`) / H5P (`.h5p`) lesson packages with validated
  manifests, server-built H5P integration using locally vendored `h5p-standalone` 3.8.2,
  sandboxed iframe playback (`sandbox="allow-scripts"`), short-lived HMAC token-authorised
  runtime assets, honest runtime-only progress/attempt tracking and audit trails (no faked
  completion).
- Physical library (separate from LMS e-library materials): catalogue browse/search/filter,
  librarian title/copy management with configurable `loan_days`/`max_renews` (0-10, default
  2)/`fine_per_day`/`replacement_fee` (0-100000, default 0)/`accrue_fines_daily` (default
  false) and school-unique or auto-generated barcodes, printed Code 128B barcode and QR
  labels generated without external packages plus DomPDF A4 label sheets (all copies or one
  title), circulation with barcode/QR issue to active same-school students (one active loan
  per title per student), renewals of active non-overdue loans within the title limit,
  returns with overdue tracking and late fines issued as unpaid/partial `library_fine`
  invoices that require manual finance verification, daily overdue accrual via
  `library:accrue-fines [--school=] [--dry-run]` (scheduled daily 02:00) updating the same
  loan invoice while preserving verified payments, and a manual copy status lifecycle
  (`available|lost|damaged|withdrawn`; marking an on-loan copy lost closes the loan as
  `lost` and adds overdue days plus the title replacement fee to the invoice), plus
  read-only library and portal loan APIs (`/api/v1/library/*`,
  `/api/v1/portal/*/library-loans`) (`library.catalogue.manage`,
  `library.loans.manage`).
- Finance: fee types/structures, invoice generation, payments with finance verification,
  receipts, refunds/scholarships (records), explicit adjustment ledger records (pass 51),
  LMS access fee gating, library fine invoices, finance reports. Pass 59 separates school
  fees from LMS billing (admission/tuition/registration/examination/laboratory/library/
  transport/boarding/uniform/LMS/other categories, effective-dated fee structures and
  `fee_exemptions`), configures the LMS access fee lifecycle in Settings (default 500 ETB,
  billing period, effective/due dates, grace/validity, renewal, suspension/refund policy,
  discounts, optional-course billing, compulsory-material exemption), gates paid course
  access on verified payments plus active student/school, course eligibility and enrolment
  while always preserving compulsory school-provided materials, supports independent
  `optional_course` pricing for opted-in/public paid courses, and expands finance reports
  with exclusive revenue streams (school fees, LMS, optional course, registration, other),
  refunds, discounts/scholarships, daily/monthly/annual verified transactions, receipts,
  school summary and optional admin/instructor revenue-share display (disabled by default,
  combined ≤100%). Adjustment records
  (`/finance/adjustments`, `finance.view` read, `finance.adjust` record) post auditable
  `manual|refund|scholarship` credit/debit entries with unique `ADJ-` references; refund
  adjustments require an approved same-school refund (one per refund, capped at the refund
  amount), scholarship adjustments require an active same-school scholarship (fixed discount
  cap when set), both force credit and derive student/year/invoice fields, while manual
  entries require a same-school student, explicit direction and reason. Entries are explicit
  ledger records only: payments, receipts, refunds, scholarships and invoice balances/status
  are never changed automatically, and this is not a full accounting/general-ledger module.
  Portal invoice pages show the school's online gateway state
  (live/sandbox/unconfigured reason) and offer pending-only online payment initiation
  alongside manual reference submission.
- M&E: dashboards, per-school analytics, OLS regression training with persisted
  predictions, platform-wide reports and CSV exports. Pass 26 batches result/attendance
  aggregates for analytics risk, promotion review and bulk approval, reuses eager-loaded
  guardians, and streams all four school report CSV exports in 500-row chunks. Pass 49 adds
  saved custom report definitions with validated filters, dry-run previews, filtered
  streaming CSV exports and scheduled snapshots (`reports:run-scheduled` daily 02:45) plus the
  `reports.custom` permission; pass 50 adds opt-in scheduled snapshot delivery by email CSV
  attachment and/or off-site disk upload with `.sha256` sidecars, honest statuses and audits
  (`REPORT_OFFSITE_DISK`/`REPORT_OFFSITE_PATH`). Pass 51 adds explicit finance adjustment
  ledger records (`finance_adjustments`, `finance.adjust` permission, two web routes, no
  automatic payment/invoice mutation). Pass 60 adds student academic performance monitoring
  (`/analytics/students`, `/analytics/students/{student}` under `analytics.view`): a filterable
  student list with selected-year averages and attendance, and an individual dashboard joining
  approved published subject/exam results, term and annual averages, attendance/absenteeism
  and streaks, assignment completion, LMS activity and course progress, enrolment history,
  promotion decisions and multi-year/multi-term history with an accessible trend chart and
  table. Pass 61 adds the historical regression/prediction model metadata and comparative
  analysis surfaces described above (migration
  `2026_12_26_042711_add_performance_analytics_metadata_tables.php`, followed by CI fix
  `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php`), extending
  `predictive_models`/`predictions` without adding tables. Pass 62 adds configurable
  `indicator_definitions` and extends `educational_indicators` with calculation method,
  responsible unit, performance threshold and threshold direction. Pass 63 adds
  `attendance_sessions.revision` and the `attendance_sync_submissions` table; passes 64-67
  make no schema change; pass 68 adds `pdf_exports` (migrations now 35 = 32 application + 3
  framework; 99 tables, 84 models, 38 factories); pass 69 and pass 70 make no schema change
  (35 migrations, 99 tables, 84 models, 38 factories); pass 71 adds
  `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adding
  `report_definitions.snapshot_format` (`string(10)`, default `csv`; migrations now 36 = 33
  application + 3 framework, 99 tables, 84 models, 38 factories); pass 72 makes no schema
  change (36 migrations, 99 tables, 84 models, 38 factories). Pass 27 adds
  nine composite query-path indexes for aggregate, report, list and audit filters with schema
  coverage tests. Pass 28 revokes the target user's
  database sessions, remember token and Sanctum API tokens on admin password resets, admin
  2FA resets and account suspension; profile password changes regenerate the current session
  and revoke other sessions/tokens, disabling own 2FA revokes API tokens, and forced-password
  users can log out. Pass 29 adds self-service two-factor recovery-code regeneration; pass 30
  caps audit CSV exports with cursor paging (`AUDIT_EXPORT_MAX_ROWS`, `limit`, `after_id`,
  `X-IEMS-Export-*` headers); pass 31 scans decompressed ZIP/Office archive entries with
  entry-count/expansion limits, rejecting EICAR/script payloads, blocked entry extensions,
  unsafe paths, nested archives and encrypted entries; pass 32 adds CSP violation report
  collection (`report-uri`/`report-to`/`Reporting-Endpoints` plus the throttled, validated,
  log-only `POST /security/csp-report` endpoint writing `csp.violation` to the daily `csp`
  log channel); pass 33 extends optional off-site upload (`BACKUP_OFFSITE_DISK`) to
  `db:backup` (`BACKUP_OFFSITE_DATABASE_PATH`, default `backups/database`, `--no-offsite`
  skips, `system.backup_uploaded`/`system.backup_offsite_failed` audits) through the shared
  `BackupOffsiteUploader`; pass 34 adds a `CSP_REPORT_ONLY` report-only CSP rollout switch
  (`Content-Security-Policy-Report-Only`) and `TRUSTED_PROXIES` (`config/trustedproxy.php`)
  so configured reverse proxies forwarding HTTPS enable HSTS while untrusted spoofed
  headers are ignored; pass 35 makes API tokens expire (`SANCTUM_TOKEN_EXPIRATION`, default
  43200 minutes = 30 days; login returns `expires_at`), requires the `api` ability on
  authenticated `/api/v1` routes (403 otherwise), rejects expired tokens (401) and prunes
  tokens expired for more than a day daily at 02:30 (`sanctum:prune-expired`). Pass 36
  extends the physical library with renewals, copy status transitions and DomPDF label
  sheets (`GET /library/labels`). Pass 37 exposes read-only library catalogue and
  circulation API v1 endpoints plus student/parent portal library-loan listings. Pass 38
  adds title `replacement_fee`/`accrue_fines_daily`, loan `accrued_fine_days`, replacement
  fees on lost-copy invoices and scheduled daily `library:accrue-fines` overdue accrual
  (manual finance verification still required).
- Public site: school directory, school pages, announcements and certificate verification.
- Audit log for privileged actions, including filtered CSV export (`GET /audit/export`,
  permission `audit.export`, throttled 10/min, tenant-scoped with spreadsheet formula
  neutralisation and `audit.exported` audit; pass 30 adds `AUDIT_EXPORT_MAX_ROWS` default
  10000, optional `limit` and `after_id` cursor paging, `X-IEMS-Export-Limit`/`-Truncated`/
  `-Next-After-Id` headers and exported audit values) and scheduled retention pruning
  (`php artisan audit:prune` daily 02:15, `AUDIT_RETENTION_DAYS` default 365 days, minimum
  30 unless `--force`, records `system.audit_pruned`); scheduled database backups
  (`php artisan db:backup`, daily 01:30) that encrypt dumps by default into
  `.sql.enc`/`.sqlite.enc` (`IEMSENC2` authenticated AES-256-GCM streamed frames, key from
  `BACKUP_ENCRYPTION_KEY` or `APP_KEY`; legacy `IEMSENC1` archives remain readable;
  `--no-encrypt`/`BACKUP_DB_ENCRYPT=false` writes plain dumps) with `.sha256` sidecars,
  retention and audit, optional off-site upload of the dump and `.sha256` sidecar when
  `BACKUP_OFFSITE_DISK` is set (`BACKUP_OFFSITE_DATABASE_PATH`, `--no-offsite` skips), plus
  encrypted, checksummed files/`.env` archives (`php artisan
  backup:files`, daily 01:45) using the same `IEMSENC2` format with retention, optional
  off-site upload (`BACKUP_OFFSITE_DISK`, `BACKUP_OFFSITE_PATH`), `backup:verify` (decrypts and authenticates
  `.sql.enc`/`.sqlite.enc` and rejects tampering/truncation/trailing data),
  `backup:decrypt FILE --output=FILE [--force]` (audited recovery helper),
  `backup:restore-files` (overwrite guard, zip-slip rejection) and a platform-only Backups
  screen (`backups.manage`) for listing/downloading and encryption status.
- Platform queue health (pass 39, `platform.queue.manage`, sidebar Platform > Queue health):
  shows pending/reserved/delayed counts and oldest waiting/oldest reservation times from the database `jobs`
  table, failed count/latest failure and the 50 most recent failed jobs from `failed_jobs`
  with only sanitised/truncated first exception lines (no payloads/traces), honest
  warnings/`n/a` for other queue/failed drivers, plus confirm-guarded Retry (`POST
  /platform/queue/{uuid}/retry`: requeues stored payload on its configured connection/queue
  with attempts reset and expired `retryUntil` cleared; a worker is still required) and
  Forget (`POST /platform/queue/{uuid}/forget`: deletes the failed record only) audited as
  `system.queue_job_retried`/`system.queue_job_forgotten`. Pass 43 adds the read-only
  `queue:health` command (`--json`, `--pending-minutes=15`, `--failed-threshold=1`,
  `--fail-on-warning`), scheduled every 15 minutes with `withoutOverlapping()`: it logs
  warnings for stale pending jobs, reserved jobs older than `retry_after`, failed jobs at or
  above the threshold and unmonitorable drivers, never changes queue state, and returns a
  failure exit code only when `--fail-on-warning` is passed with warnings present.
- Analytics dashboard, API overview and reports index aggregate caching and invalidation
  (passes 40-44, F-41 partial, K-63): `AnalyticsSummaryService` caches the web `/analytics`
  summary, the `/api/v1/analytics/overview` payload and (pass 44) the reports index summary
  per school and academic year (`ANALYTICS_CACHE_TTL`, default `300` s; `0` disables) with
  `computed_at` freshness metadata (`cached` flag on the API) and a per-school cache
  generation in the key.
  `AnalyticsCacheInvalidator` listens to `saved`/`deleted` events on the 18
  analytics-relevant models (including courses) and bumps that generation, so normal
  Eloquent writes make the next dashboard/API/reports request recompute live while other
  schools keep their cached data. The dashboard and reports index show the computed time and
  cached/live/disabled/unavailable state, warn about TTL lag and offer **Refresh now**
  (`?refresh=1`) to recompute, and the API overview accepts `?refresh=1`; all fall back to
  live computation with a visible notice if the cache store fails. Raw SQL/query-builder
  bulk writes bypass model events; CSV exports remain streaming live/uncached, and
  cache-store/invalidation failure paths for web, API and reports are covered by automated
  tests in `AnalyticsCachingTest`.
- Per-user rate limiters on heavy endpoints (student export 10/min, analytics 20/min,
  reports 30/min) plus API limiters (`api` 60/min, login `api-auth` 5/min per `login|ip`).
- REST/JSON API v1 (`/api/v1`, 55 routes): Sanctum bearer tokens (expiring, `api`-scoped
  with scheduled pruning since pass 35) with login/logout/logout-all/token list/revoke,
  health check, school/academic/student/staff/attendance/
  exam/LMS/finance/SMS/analytics resources, student and parent portal endpoints including
  pending manual payment submission, pending-only online payment initiation and pass 37/38
  read-only physical-library catalogue/circulation endpoints (title `replacement_fee`/
  `accrue_fines_daily`, loan `accrued_fine_days`) plus student/linked-child library-loan
  listings, platform `X-School-Id` school context, per-endpoint permissions and
  tenant isolation. Pass 54 adds a public machine-readable OpenAPI 3.1.0 contract at
  `GET /api/v1/openapi.json` (`throttle:api`, no auth/tenant) generated from the registered
  `api.v1.*` routes with route/security/permission/tenant metadata and live payload schema
  tests. Pass 55 adds the zero-dependency browser client SDK `public/assets/iems-api-client.js`
  (`IemsApi` 1.0.0, 55 operations after pass 63 adds `attendanceSync`, as methods and via
  `operation()`, bearer/`X-School-Id` headers, `IemsApiError`, timeouts and login/logout token
  handling); pass 63 adds `POST /api/v1/attendance/sync` and the matching web sync route.
- PWA baseline (pass 55): static `public/manifest.webmanifest` with relative scope/start URL
  and 192/512/maskable/apple-touch PNG icons, accessible script-free `public/offline.html`, and
  `public/sw.js` registered from `public/assets/app.js` via the manifest-relative URL. The
  service worker precaches/cache-firsts only same-origin static assets under its scope and uses
  a network-first navigation fallback to the offline page; API responses and authenticated
  HTML are never cached (pass 63 stores only queued attendance registers in browser
  `localStorage` on the mark page). All 7 HTML layouts include the
  PWA metadata partial; existing CSP already permits `manifest-src 'self'` and
  `worker-src 'self'`. Service workers require HTTPS or localhost. Pass 63 adds an
  attendance-only offline capture queue on the mark page (`public/assets/attendance-offline.js`,
  `localStorage` per school+user, flushing via `/attendance/sync` with revision conflicts and
  retained conflict/failed entries); the page must already be open on the device because the
  service worker still never caches API or authenticated HTML. General offline authenticated
  data storage, push notifications and native apps remain future work, and real browser
  offline/PWA/service-worker behavior requires manual verification.
- Responsive table fallback and enhancement (pass 64, F-47): all non-PDF web tables are
  wrapped in `.table-responsive`; `public/assets/app.js`/`app.css` add the stacked-card labels
  and keyboard-focusable overflowing scroll regions described above. Progressive enhancement
  only: non-JS and `data-no-mobile-table` tables still scroll horizontally. Real-device visual,
  keyboard and screen-reader checks remain manual.
- Illustrated empty states and onboarding checklist (pass 65, F-48): all 122 legacy empty-state
  blocks across 90 Blade views use the reusable `<x-empty-state>` component, which renders a
  decorative inline SVG partial (10 variants, wrapper `aria-hidden="true"`, SVG
  `role="presentation"`/`focusable="false"`/`aria-hidden="true"`, no inline styles). The school
  dashboard shows a school-scoped, permission-filtered 7-step `SchoolOnboardingService` setup
  checklist (current academic year, grades/sections, subjects, active teacher, active student,
  active fee structure, timetable session) only when the signed-in user has accessible
  incomplete steps, with an accessible labelled progress bar, completion markers and safe
  action links. No schema, route, permission, role, schedule, dependency, config or env change;
  tests cover service/dashboard behavior and static/rendered markup only, while real
  browser/device visual, keyboard and assistive-technology verification remains manual.
- Bulk actions for marks, attendance and invoices (pass 66, F-49): exam marks and attendance
  stage bulk selection changes client-side inside their existing save forms (with live
  selection/status regions and labelled checkboxes; published/locked states hide the bulk
  controls), while the invoice register adds a server-side tenant-safe bulk due-date update
  restricted to `unpaid`/`partial` invoices with atomic validation against paid/cancelled
  selections and audit logging. `BulkActionsTest` 4/73 covers server behaviour, permissions,
  tenant isolation, rendered controls and static JS/CSS hooks; no schema, permission, role,
  schedule, dependency, config or env change; web route count is now 406.
- Dark mode polish (pass 67, F-50): `public/assets/theme.js` bootstraps `data-bs-theme`
  before CSS from stored `iems.theme` or system `prefers-color-scheme`, syncs accessible
  toggles/meta and refreshes Chart.js defaults/instances from CSS tokens; `app.css` adds
  dark palette/legacy utility overrides, white-panel exceptions, offline/print fallbacks and
  theme SVG chart classes; all 7 HTML layouts load the shared external theme partials (with
  bootstrap-icons path fixes in 3 layouts), `public/sw.js` cache v2 precaches `theme.js`,
  and `public/offline.html` remains script-free with `color-scheme: light dark`.
  `DarkModeTest` 5/229, `AccessibilityTest` 18/2023 and `PwaBaselineTest` 5/99 cover
  layouts/markup/CSS/tokens/chart colours/contrast, cache and syntax; full suite 402/12922
  across 70 classes; 155 Blade views; no schema/route/permission/role/dependency/config/env
  change. Automated local Chrome (CDP) verified light/dark behaviour and mobile overflow;
  physical-device and actual screen-reader verification remain manual.
- Queue PDF generation (pass 68, F-42): report cards and transcripts requested from staff
  results/analytics student dashboard or linked parent results are queued as tracked
  `pdf_exports` rows (type, JSON params, status `queued|processing|completed|failed`, safe
  filename, private path, capped error, 24-hour expiry, completion time) and rendered by
  `GeneratePdfExportJob` through `PdfExportService` with DomPDF to private `local` storage
  (`pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`); success/failure audits, partial-file cleanup
  and job `failed()` handling are covered. Owner-only same-school downloads require
  `completed`, a path, an unexpired `expires_at` and an existing file; parents can request
  only report cards. `pdf-exports:prune` runs daily at 02:40. `PdfExportTest` 7/106; full
  suite 409/13033 across 71 classes; 156 Blade views; 35 migrations/99 tables. Queued PDFs
  need a running queue worker; finance receipts, library labels and attendance report PDFs
  remain synchronous. `pint --dirty`, `view:cache`/`view:clear`, local MariaDB migration and
  `pdf-exports:prune --dry-run` (0/0) verified; no manual browser click-through or real
  database-queue worker run was performed; pass 68 CI run `52098582400` on `9e41cd1` passed
  all four jobs including MariaDB 10.11 (prior verified pass 67 run `52085426243` on
  `ffb8cb8`).
- Demo schools and roster exports (pass 69): Abadir and Aboker demo seeders share
  `SeedsAnalyticsDemoData` for historical/current exams, attendance, LMS and promotion data;
  Results adds filter-preserving Excel (dependency-free `ZipArchive` XLSX) and PDF
  transcript-preparation roster exports with readiness/attendance/marks columns, score
  summary cards and empty states. `DemoSchoolSeedersTest` 2/90 and
  `ResultRosterExportTest` 5/69; `AttendanceAnalysisTest` now 8/183 with daily/weekly/
  monthly/custom PDF export coverage; full suite 417/13231 across 73 classes; 157 Blade
  views; 410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report); no schema,
  dependency, permission, role, config/env or API v1/OpenAPI/SDK change. Local MariaDB
  seeding ran for both demo schools; manual Excel/LibreOffice visual auditing remains
  outstanding.
- Two-factor authentication (F-34): dependency-free RFC 6238 TOTP (SHA-1, 6 digits, 30 s)
  with QR/manual provisioning, 8 single-use recovery codes stored as bcrypt hashes in
  encrypted columns, replay protection, a throttled `/two-factor/challenge` web sign-in
  step and API `two_factor_code` enforcement (403 for unenrolled privileged accounts,
  throttled failures). Privileged/platform roles must enrol via `/profile/two-factor`;
  non-privileged users may opt in; admins with `users.manage` can reset another user's 2FA.
  Pass 28 revokes sessions/remember tokens and API tokens on admin password/2FA resets,
  suspension and profile password changes; disabling own 2FA revokes API tokens while keeping
  the browser session. Pass 29 adds self-service recovery-code regeneration on
  `/profile/two-factor` requiring the current password plus a valid TOTP or remaining
  recovery code (throttled at 5 failures/60 s per user+IP), invalidating previous codes and
  flashing the new set once with audit records.
- Sandbox/local integration readiness for SMS and payments: per-school integration modes
  `test|sandbox|live`, sandbox driver outcomes (`sandbox_accepted` / `sandbox_initiated`,
  no network calls), signed HMAC callback endpoints for SMS delivery receipts and payment
  callbacks (payment callbacks only match/quarantine evidence and never verify/reject),
  hourly flag-only `payments:reconcile`, and local commands (`sandbox:configure`,
  `sms:simulate-delivery`, `sms:simulate-bulk`, `payments:simulate-callback`) with fixtures.
- Accessibility and UX baseline: skip-to-content links and focusable `main` targets across
  app/auth/public/error layouts, labelled landmarks and active sidebar `aria-current="page"`,
  mobile sidebar opens as a modal `role="dialog"`/`aria-modal="true"` with focus moved into
  the sidebar, Tab/Shift+Tab focus trap and focus returned to the toggle on Escape/toggle/
  overlay close (in `public/assets/app.js`), `:focus-visible` and skip-link styles with
  reduced-motion support in `public/assets/app.css`, decorative icons hidden from assistive
  technology, scoped table headers, live-region flash/alert roles, labelled public
  verification input, all GET search/filter and non-GET form control labels (pass 25
  covered 439 non-GET controls; `AccessibilityTest` guards >80 GET and >400 non-GET, with
  pass 53 adding labelled exam paper/Aiken and package controls), chart `role="img"` names
  with data tables/disclosures; pass 45 darkens
  low-contrast custom CSS colors in `public/assets/app.css` (`--iems-accent`, `--iems-muted`,
  sidebar section label, amber badge, green/amber stat icons, form-control borders) to
  WCAG AA ratios with automated contrast regression tests in `AccessibilityTest`;
  pass 55 adds `aria-label="Close"` to all 21 modal `.btn-close` buttons and improves PDF
  templates (WCAG AA contrast, `@page` margins, page-break protection, repeating headers and
  scoped table headers) with automated static checks in `AccessibilityTest`; pass 67 adds
  CSP-safe accessible light/dark theme toggles (`data-theme-toggle` with dynamic
  `aria-label`/`title` and decorative icon), dark palette/legacy utility overrides, dark
  WCAG AA contrast regression checks, theme-aware Chart.js/SVG charts and offline/print
  fallbacks; remaining manual WCAG 2.1 AA contrast/colour-blind/screen-reader and PDF
  visual/accessibility audits, physical-device verification, and Bootstrap component states
  outside `app.css` remain documented as K-61/K-40.
- GitHub Actions CI workflow (`.github/workflows/ci.yml`: PHP 8.3 + SQLite tests, pass 46
  MariaDB 10.11 `database` job (`migrate:fresh --seed --force`, `migrate:status` and the full
  suite on MariaDB), Pint lint, static checks; passing on GitHub in `astawus/astu`, latest
  verified run `52098582400` on commit `9e41cd1` (pass 68 docs/CI verification; pass 68 code
  commit `96adee5`) passed all four jobs including MariaDB 10.11 (local suite 409/13033
  across 71 classes at pass 68; 35 migrations, 99 tables, 84 models, 38 factories, 156 Blade
  views, 409 routes; `pdf-exports:prune --dry-run` 0/0). Pass 69 verified in CI run
  `52752073745` on commit `5df1723` (pass 69 code commit `4f96dac`), all four jobs including
  MariaDB 10.11 (local suite 417/13231 across 73 classes; 35 migrations, 99 tables, 84
  models, 38 factories, 157 Blade views, 410 routes). Pass 70 verified in CI run
  `52836667699` on commit `e1666d3` (code commit `cadfbff`), all four jobs including
  MariaDB 10.11 (local suite 418/13298 across 73 classes; 35 migrations, 99 tables, 84
  models, 38 factories, 158 Blade views, 410 routes). Pass 71 is verified at 420/13396
  across 73 classes (36 migrations, 99 tables, 84 models, 38 factories, 158 Blade views, 410
  routes) in CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`), all four jobs
  including MariaDB 10.11. Prior verified pass 67 run `52085426243` on commit `ffb8cb8` (code commit
  `bacddfa`) passed all four jobs including MariaDB 10.11 (local suite 402/12922 across 70
  classes; 34 migrations, 98 tables; passes 64-67 changed no schema; pass 63 migration
  verified on fresh MariaDB 10.11 temporary database). Prior verified run
  `52077830154` on follow-up commit `58be45a` passed
  all four jobs including MariaDB 10.11 covering passes 63-66 after fixing a random
  academic-year collision in `OnboardingAndEmptyStatesTest` (local suite 396/12550 across 69
  classes); prior verified run `51948576654` on commit `6cb7415` covered pass
  62 (376/11740 across 65 classes); previous verified runs
  `51942463574` on commit `d8da04c` (pass 61 CI fix; local suite 371/11425 across 64
  classes) and `51895385805` on commit `e179dd5` (feature pass 60;
  `tests` 362/11032, `database` 362/11032 on MariaDB 10.11, `lint`, `static`) passed all
  four jobs; previous run
  `51838485917` passed all four jobs (`tests` 351/10741, `database` 351/10741 on MariaDB 10.11,
  `lint`, `static`) on commit `641ede4`, passes 56-59; previous pass 54
  run `51546954713` passed all four jobs (`tests` 320/9691, `database` 320/9691 on
  MariaDB 10.11, `lint`, `static`) on commit `dc6f0ca`; previous pass 53
  run `51539318724` passed all four jobs (`tests` 315/7901, `database` 315/7901 on
  MariaDB 10.11, `lint`, `static`) on commit `42e43ee`; previous pass 52
  run `51397849239` passed all four jobs (`tests` 299/7145, `database` 299/7145 on
  MariaDB 10.11, `lint`, `static`) on commit `cba2ed3`; previous pass 51
  run `51335504811` passed all four jobs (`tests` 299/7128, `database` 299/7128 on
  MariaDB 10.11, `lint`, `static`) on commit `b97744a`; previous pass 50 run
  `51234301313` passed all four jobs (`tests` 295/6953, `database` 295/6953 on MariaDB
  10.11, `lint`, `static`) on commit `87d17e4`; previous pass 49 run
  `51227228758` passed all four jobs (`tests` 292/6818, `database` 292/6818 on MariaDB
  10.11, `lint`, `static`) on commit `c33c0c1`; previous pass 48 run
  `51122509553` passed all four jobs (`tests` 288/6566, `database` 288/6566 on MariaDB
  10.11, `lint`, `static`) on commit `d5190b8`; previous pass 47 run
  `51117215885` passed all four jobs (`tests` 284/6437, `database` 284/6437 on MariaDB
  10.11, `lint`, `static`) on commit `167d3a3`; previous pass 46 run
  `51110008801` passed all four jobs (`tests` 280/6322, `database` 280/6322 on
  MariaDB 10.11, `lint`, `static`) on commit `050d9db`; previous pass 45 run
  `51105047369` passed all three jobs (`tests` 280/6322, `lint`, `static`) on commit
  `11f369d`; previous pass 44 run `51099384695` passed all three jobs
  (`tests` 278/6179, `lint`, `static`) on commit `62d32b9`; previous pass 43 run `51047911646` passed all three jobs
  (`tests` 275/6132, `lint`, `static`) on commit `f31c325`; previous pass 42 run
  `51006331792` passed all three jobs (`tests` 271/6091, `lint`, `static`) on commit
  `88ea23a`; previous pass 41 run
  `51000417134` passed all three jobs (`tests` 268/6039, `lint`, `static`) on commit
  `6c08d9e`; previous pass 40 run
  `50970079785` passed all three jobs (`tests` 267/6022, `lint`, `static`) on commit
  `2fb729f`; previous pass 39 run
  `50873345536` passed all three jobs (`tests` 263/5985, `lint`, `static`) on commit
  `419b686`; previous pass 38 run
  `50868129766` passed all three jobs (`tests` 258/5883, `lint`, `static`) on commit
  `3970c8d`; previous pass 37 run
  `50715632889` passed all three jobs (`tests` 256/5794, `lint`, `static`) on commit
  `46cdf46`; previous pass 36 run
  `50712169627` passed all three jobs (`tests` 254/5618, `lint`, `static`) on commit
  `f059ec4`; previous pass 35 run
  `50658525786` passed all three jobs (`tests` 251/5521, `lint`, `static`) on commit
  `3f2fbd6`; previous pass 34 run
  `50650219102` passed all three jobs (`tests` 248/5510, `lint`, `static`) on commit
  `f881fd9`; previous pass 33 run
  `50648276792` passed all three jobs (`tests` 246/5479, `lint`, `static`) on commit
  `45e8445`; previous pass 32 run
  `50603673797` passed all three jobs (`tests` 243/5448, `lint`, `static`) on commit
  `cad488c`; previous pass 31 run
  `50601597981` passed all three jobs (`tests` 239/5381, `lint`, `static`) on commit
  `8538545` (feature commit `0692b35`); previous pass 30 run `50599589835` with
  `tests` 237/5347, commit `e6ec4bb`; previous pass 29 run `50597947869` with `tests`
  235/5291, commit `b17801a`; previous pass 28 run `50528731122` with `tests` 230/5224,
  commit `2e67039`; previous pass 27 run
  `50525991296` with `tests` 221/5157, commit `465c687`; previous pass
  26 run `50514210327` with `tests` 220/5139, commit `eaae8c4`; previous pass
  25 run `50504858075` with `tests` 213/5089, commit `516507f`; previous pass
  24 run `50502133691` with `tests` 211/4246, commit `18ee075`; previous pass
  23 run `50446205929` with `tests` 208/4102, commit `b4a4993`; previous pass
  22 run `50444043883` with `tests` 201/3743, commit `5744c0e`; previous pass
  21 run `50441764310` with `tests` 199/3501, commit `8865489`; previous pass 20 run
  `50440431297` with `tests` 198/3492, commit `a653a02`; previous pass 19 run
  `50386256365` with `tests` 189/3356, commit `e628589`; post-pass 19 dashboard routing fix
  run `50389841652` passed with `tests` 194/3411, commit `816adb1`);
  **421 tests / 13520 assertions** across 73 classes covering tenancy, RBAC, two-factor
  authentication, recovery-code regeneration, credential/session revocation, admissions, the student CSV/Excel import wizard, the guardians CSV import wizard, the exam marks CSV import wizard, the custom report builder, exam paper uploads/downloads and Aiken question import (pass 53), SCORM 1.2 / H5P package installation, validation, sandboxed runtime token assets, progress and cleanup (pass 53), the public OpenAPI 3.1 contract generated from registered
  `api.v1.*` routes with live error/success schema checks (pass 54), browser SDK
  operation/auth/error/timeout behavior and PWA manifest/service-worker/offline shell coverage
  (pass 55), item analysis response recording, statistics, distractors, edge cases and
  section/tenant authorization (pass 56), course publication approval workflow and
  relationship-scoped messaging recipient restrictions with read-only audited oversight
  (pass 57), expanded parent monitoring portal breadth and guardian boundaries (pass 58),
  school-fee/LMS billing separation, configurable LMS fee lifecycle/policies, optional-course
  pricing, exemption CRUD, payment/access safeguards preserving compulsory materials and
  separate finance reporting (pass 59), individual student academic performance monitoring
  across results, attendance, assignments, LMS progress, enrolment and promotion history, and
  attendance/absenteeism period reports, configurable follow-up thresholds, trend charts and
  CSV/PDF exports with cross-school comparison (pass 60), leakage-free historical
  performance regression/prediction with model metadata, evaluation/diagnostic/variable
  tables, charts, confidence intervals, advisory disclaimers and platform latest-model
  forecasts (pass 61), school/multi-school comparative analysis across grades/sections/
  subjects/courses/periods with filters and access boundaries (pass 61), configurable
  indicator definitions and 18-metric educational M&E dashboards with threshold statuses,
  registration trends, filters and platform overview (pass 62), idempotent conflict-safe
  offline attendance sync with replay, 409 conflict payloads, retained conflict submissions,
  post-commit absence alerts/audits and permission/assignment boundaries (pass 63),
  mobile-first table label/stack/scroll-region enhancement, wrapped non-PDF tables and
  timetable opt-out (pass 64), empty-state illustrations with accessible hidden SVG and the
  permission-filtered school onboarding checklist (pass 65), bulk marks/attendance staging and
  tenant-safe invoice bulk due-date updates with permission/validation/audit coverage (pass 66),
  CSP-safe dark-mode bootstrap/toggle persistence, dark CSS palette/legacy utility overrides,
  dark WCAG AA contrast checks, Chart.js/SVG theme mapping and service-worker cache v2
  precaching (pass 67), queued report-card/transcript PDF exports with safe filenames,
  school-scoped filters, parent report-card-only queueing, completion/expiry/private storage,
  owner/tenant/completed/unexpired/file download guards, failure cleanup/audits/job `failed()`,
  prune dry-run/removal/audit/schedule and rendered panel/forms (pass 68), demo-school
  seeding/analytics/M&E/comparison/regression/idempotency/production guards, filter-preserving
  roster Excel/PDF exports (XLSX package/XML, PDF, readiness/marks/attendance, tenant and
  permission guards) and attendance PDF coverage for daily/weekly/monthly/custom periods
  (pass 69), custom report-builder XLSX/PDF/HTML exports with ZIP/XML/HTML structure,
  filters, empty states and permission/tenant/unknown-format guards (pass 70), configurable
  custom-report snapshot/scheduled-delivery formats (CSV/XLSX/PDF/HTML), format-change
  invalidation, format-specific download/attachment names and MIME types and off-site
  `.sha256` sidecars (pass 71), additional custom-report library circulation, staff attendance
  and staff leave sources with school-scoped filters, columns, rows, snapshots and tenant
  guards (pass 72), promotion certificates, timetable PDFs, audited exam mark corrections,
  registration forms/transfers/re-admissions, admission/enrollment certificates with QR
  verification/reissues, student ID card PDFs, the authoritative student master register and
  roster exports with registration numbers (passes 73-78), and controlled duplicate student
  detection/merging with archived read-only profiles (pass 79), dedicated guardian
  directory/management with tenant-scoped shared guardians, global phone uniqueness,
  verification toggles, portal account provisioning, link/unlink rules and archived
  review-only profiles (pass 81), file upload safety and
  archive entry scanning, browser security headers, CSP enforcement, report-only rollout, violation report collection and trusted-proxy HTTPS detection, API token expiry/ability enforcement/pruning, role-aware dashboard routing,
  authenticated encrypted backups and decrypt/verify drills, platform queue health counts,
  failed-job retry/forget controls and the scheduled `queue:health` command (including
  stale pending, stuck reserved, failed-job and unmonitorable-driver warnings),
  analytics dashboard/API overview/reports index cache
  freshness/refresh, event-driven invalidation and cache-failure fallback controls,
  academic/directory/student-record administration, attendance/SMS, bulk SMS campaigns,
  staff attendance/leave, timetables and substitutions, examinations with invigilation
  rosters/PDFs, LMS/finance/discussions/certificates, physical library catalogue, renewals,
  copy status lifecycle, PDF label sheets, read-only library/portal APIs and lending/fines,
  replacement-fee and daily-accrual workflows, refunds/scholarships, indicators, messaging, profile/roles,
  admin/settings/audit, student number format, email channel, throttling,
  analytics/reports, database and files backups, promotion, regression, public pages,
  REST API v1, SMS sandbox/callbacks, payment sandbox/callbacks/reconciliation,
  administration surfaces, audit log export/retention pruning and cursor paging, the in-app notification
  inbox (absences, announcements, payment verify/reject, unread/read/ownership rules),
  query-count stability for analytics risk, promotion review, guardian loading and streamed
  report exports, schema index coverage, MariaDB 10.11 CI migrations/seeders/full-suite
  portability (pass 46), exam marks CSV import dry-run/validation/upsert/audit and
  locked/published blocking (pass 47), guardians CSV import dry-run/validation/guardian
  linking/audit and tenant/status boundaries (pass 48), custom report builder permissions,
  tenant isolation, filter validation, all four preview/CSV report types, local snapshot
  lifecycle and scheduled `reports:run-scheduled` behaviour (pass 49), scheduled report
  delivery by email attachment and off-site upload with honest failure states and audits
  (pass 50), explicit finance adjustment ledger permissions, validation, tenant boundaries,
  approved-refund/scholarship caps and no payment/invoice mutation (pass 51), and
  accessibility document structure, labels,
  live regions, navigation state, filter labels, non-GET form labels, chart data
  alternatives, modal sidebar focus trapping, pass 55 modal close labels and PDF template
  contrast/print/semantic-table checks, and WCAG AA CSS contrast palette regression tests.

## What is not live yet

- **SMS:** live adapters for Afromessage and a generic HTTP gateway exist, and signed
  delivery-receipt callbacks (`POST /sms/callback/{provider}`) are implemented and tested
  locally, but no Ethio telecom/Afromessage credentials or official provider API document
  exist here. Without an enabled live/sandbox integration, messages remain
  `pending_configuration` and are logged honestly; sandbox mode records `sandbox_accepted`
  and never contacts a provider. Provider-specific payload/signature mapping may need
  adapter overrides once documents arrive. Bulk SMS campaigns (F-18) have a composer UI,
  audience filters, segment counter, draft/schedule/dispatch flow, per-school campaign
  switch/rate limits and delivery-status history wired to the provider `sendBulk` contract,
  but live delivery is still blocked by credentials.
- **Payments:** Ethiopian method labels, payment records, manual verification, gateway
  contract, generic live HTTP adapter, sandbox driver, pending-only portal web and API
  initiation, signed payment callbacks with quarantine/idempotency and flag-only
  reconciliation exist and are sandbox-tested locally. Live Telebirr/CBE Birr/eBirr
  credentials and official wire formats are still pending authorization. No payment is ever
  reported as verified without a finance officer's decision; callbacks never verify or
  reject.
- **Email / off-site storage:** the email channel, off-site backup upload and pass 50
  scheduled report snapshot delivery (email CSV attachment and/or `REPORT_OFFSITE_DISK`
  upload) exist and are tested with `Mail::fake()` / `Storage::fake()`, but no real SMTP or
  remote storage credentials are configured here (K-43 deferred for now); with the default
  `log` mailer email is recorded as `unconfigured` and snapshot delivery reports the honest
  outcome rather than claiming success.
- Native mobile apps, general offline authenticated data storage, push notifications and
  real-browser PWA/offline verification are not complete: pass 55 adds a zero-dependency
  browser client SDK (`public/assets/iems-api-client.js`) and an installable PWA static shell
  (manifest, icons, static-only service worker and offline fallback; no offline
  API/authenticated data caching), and pass 63 adds attendance-only offline capture with
  conflict-safe idempotent sync (`POST /attendance/sync`, `POST /api/v1/attendance/sync`,
  `attendance_sessions.revision`, `attendance_sync_submissions`, mark-page `localStorage`
  queue). The service worker still never caches API or authenticated HTML, so offline capture
  requires the mark page to already be open on the device and real browser offline/PWA/
  service-worker behavior must be verified manually. Pass 64 adds mobile-first stacked tables
  and keyboard-focusable horizontal scroll regions via `public/assets/app.js`/`app.css`; pass
  65 adds accessible decorative empty-state illustrations across views and a permission-filtered
  school onboarding checklist on the school dashboard, pass 66 adds bulk-action toolbars
  with live count/status regions and labelled checkboxes for marks, attendance and invoices,
  pass 67 adds a CSP-safe light/dark theme bootstrap/toggle with system and stored
  persistence, dark CSS/Chart.js/SVG styling and offline dark fallback, and pass 68 adds
  queued report-card/transcript PDF exports with a status/error/download/expiry panel on
  staff results, parent results and analytics student dashboard (queued PDFs require a
  running queue worker; finance receipts, library labels and attendance report PDFs remain
  synchronous), and pass 69 adds local-only Abadir and Aboker demo seeders with historical
  analytics data plus Results-index Excel/PDF roster exports. Real device visual,
  keyboard and screen-reader verification of the table patterns, empty-state illustrations,
  onboarding checklist, bulk-action controls, dark mode and the pass 68 PDF downloads panel
  also remains manual, and no manual real-browser click-through or real database-queue
  worker end-to-end PDF generation run was performed for pass 68; pass 69's dependency-free
  XLSX output was verified structurally (ZIP entries/XML/content) but not opened manually in
  Excel/LibreOffice, and demo seeders remain manual local-only fixtures. Pass 70 custom-report
  XLSX/PDF/HTML exports are structurally/markup tested only, and manual Excel/LibreOffice/
  Google Sheets workbook review plus PDF/HTML visual/accessibility review remains outstanding
  (K-67); pass 71 snapshot and scheduled-delivery XLSX/PDF/HTML artifacts are also structurally
  tested only, with manual Excel/LibreOffice/Google Sheets/PDF/HTML review and live
  SMTP/off-site/queue-worker delivery verification remaining outstanding (K-68); pass 72's
  additional report sources are covered by automated filter/row/tenant tests and reuse the
  same structural export checks. Passes 73-79 (promotion certificates, timetable PDFs, mark
  corrections, registration forms/transfers/re-admissions, certificates/reissues/ID cards,
  roster/registration numbers and duplicate detection/merge) are automated-test-verified only:
  manual PDF visual review for passes 73-78 and a manual multi-tab/browser duplicate-merge
  drill for pass 79 remain outstanding; pass 80 XLSX student import/template parsing is
  structural/reader-tested only and manual Excel/LibreOffice/Google Sheets review remains
  outstanding (K-70); pass 81 dedicated guardian directory/management UI is
  automated-test-verified only and a manual browser/screen-reader walkthrough remains
  outstanding (K-71). Only the local-only
  `AbadirSecondarySchoolSeeder` and `AbokerSecondarySchoolSeeder` supply sample school data
  for local exploration. The REST/JSON API v1 (`/api/v1`) and its public OpenAPI 3.1 contract
  (`/api/v1/openapi.json`) are implemented for future clients. The CI workflow (K-44 closed)
  runs on GitHub in `astawus/astu` and passes all jobs (latest completed verified feature
  pass is pass 81: code commit `64839d8` / docs commit `7be3a87`, CI run `53233387260` on
  `7be3a87`, all four jobs including MariaDB 10.11, local suite 467/15148 across 83 classes;
  pass 80 code commit `0b05409` / docs commit `76f2061`, CI run `53227910767` on `76f2061`,
  all four jobs including MariaDB 10.11, local suite 459/14723 across 82 classes; pass 79
  code commit `d56a98b`
  / docs commit `5cb20c7`, CI run `53184144071` on `5cb20c7`, all four jobs including
  MariaDB 10.11, local suite 456/14644 across 81 classes; pass 78 code commit `c2e6ce2`
  / docs commit `023165f`, CI run `53175980168` on `023165f`, all four jobs including
  MariaDB 10.11, local suite 452/14503 across 80 classes; pass 77 CI run `53090757970`
  on `5ddea91` passed all four jobs; pass 72 verified
  in CI run `52954576878` on commit `f6b9908` (code commit `88048bb`), all four jobs
  including MariaDB 10.11, local suite 421/13520 across 73 classes; pass 70 verified in CI
  run `52836667699` on commit `e1666d3` (code commit `cadfbff`), all four jobs including
  MariaDB 10.11, local suite 418/13298 across 73 classes; pass 69 verified in CI run
  `52752073745` on commit `5df1723` (code commit `4f96dac`), all four jobs including
  MariaDB 10.11, local suite 417/13231 across 73 classes; prior pass 68 run `52098582400`
  on commit `9e41cd1`, local suite 409/13033 across 71 classes; prior pass 67 run
  `52085426243` on commit `ffb8cb8`, local suite 402/12922 across 70 classes; prior pass 66 run
  `52077830154` on commit `58be45a`,
  local suite 396/12550 across 69 classes; prior pass 62 run `51948576654` on
  commit `6cb7415`, tests 376/11740 on SQLite
  and MariaDB 10.11, `lint`, `static`; feature pass 55
  run `51639304688`, commit `df8ffa4`, tests 331/9994 on SQLite and MariaDB; previous pass 54 run
  `51546954713`, commit `dc6f0ca`, tests 320/9691; previous pass 53 run
  `51539318724`, commit `42e43ee`, tests 315/7901; previous pass 52 run `51397849239`,
  commit `cba2ed3`, tests 299/7145; previous pass 51 run `51335504811`,
  commit `b97744a`, tests 299/7128; previous pass 50 run `51234301313`,
  commit `87d17e4`, tests 295/6953; previous pass 49 run `51227228758`,
  commit `c33c0c1`, tests 292/6818; previous pass 48 run `51122509553`,
  commit `d5190b8`, tests 288/6566; previous pass 47 run `51117215885`,
  commit `167d3a3`, tests 284/6437; previous pass 46 run `51110008801`,
  commit `050d9db`, tests 280/6322; previous pass 45 run `51105047369`,
  commit `11f369d`, tests 280/6322; previous
  pass 44 run `51099384695`, commit `62d32b9`, tests 278/6179; previous
  pass 43 run `51047911646`, commit `f31c325`, tests 275/6132; previous
  pass 42 run `51006331792`, commit `88ea23a`, tests 271/6091; previous
  pass 41 run `51000417134`, commit `6c08d9e`, tests 268/6039; previous
  pass 40 run `50970079785`, commit `2fb729f`, tests 267/6022; previous
  pass 39 run `50873345536`, commit `419b686`, tests 263/5985; previous
  pass 38 run `50868129766`, commit `3970c8d`, tests 258/5883; previous
  pass 37 run `50715632889`, commit `46cdf46`, tests 256/5794; previous
  pass 36 run `50712169627`, commit `f059ec4`, tests 254/5618; previous
  pass 35 run `50658525786`, commit `3f2fbd6`, tests 251/5521; previous
  pass 34 run `50650219102`, commit `f881fd9`, tests 248/5510; previous
  pass 33 run `50648276792`, commit `45e8445`, tests 246/5479; previous
  pass 32 run `50603673797`, commit `cad488c`, tests 243/5448; previous
  pass 31 run `50601597981`, commit `8538545`, tests 239/5381; previous
  pass 30 run `50599589835`, commit `e6ec4bb`, tests 237/5347; previous
  pass 29 run `50597947869`, commit `b17801a`, tests 235/5291; previous
  pass 28 run `50528731122`, commit `2e67039`, tests 230/5224; previous
  pass 27 run `50525991296`, commit `465c687`, tests 221/5157; previous
  pass 26 run `50514210327`, commit `eaae8c4`, tests 220/5139; previous
  pass 25 run `50504858075` passed with `tests` 213/5089, commit `516507f`; previous
  pass 24 run `50502133691` passed with `tests` 211/4246, commit `18ee075`; previous
  pass 23 run `50446205929` passed with `tests` 208/4102, commit `b4a4993`; previous
  pass 22 run `50444043883` passed with `tests` 201/3743, commit `5744c0e`; previous
  pass 21 run `50441764310` passed with `tests` 199/3501, commit `8865489`; previous
  pass 20 run `50440431297` passed with `tests` 198/3492, commit `a653a02`; previous
  pass 19 run `50386256365` passed with `tests` 189/3356, commit `e628589`; post-pass 19
  dashboard routing fix run `50389841652` passed with `tests` 194/3411, commit `816adb1`).

## Documentation

| File | Contents |
| --- | --- |
| `MASTER_SPECIFICATION.md` | Full product scope and requirements |
| `SYSTEM_ARCHITECTURE.md` | Layers, tenancy, RBAC, integration design |
| `DATABASE_SCHEMA.md` | All tables and key columns |
| `ENTITY_RELATIONSHIP_DIAGRAM.md` | Mermaid ERD |
| `SYSTEM_FLOWCHARTS.md` | Mermaid flows for core workflows |
| `USER_ROLES_AND_PERMISSIONS.md` | Role catalogue and permission matrix |
| `MODULE_IMPLEMENTATION_STATUS.md` | Honest per-module status |
| `DEVELOPMENT_ROADMAP.md` | Completed work and next phases |
| `API_DOCUMENTATION.md` | Web interface contract, REST/JSON API v1 (`/api/v1`), public OpenAPI 3.1 contract, pass 55 browser SDK/PWA notes and provider webhooks |
| `INSTALLATION_GUIDE.md` | Local and production installation |
| `CONFIGURATION_GUIDE.md` | School, grading, SMS, payment settings |
| `PAYMENT_INTEGRATION_GUIDE.md` | Payment adapter/verification design |
| `SMS_INTEGRATION_GUIDE.md` | SMS outbox, queue and provider design |
| `TESTING_REPORT.md` | Test inventory and results |
| `CHANGELOG.md` | Change history |
| `KNOWN_ISSUES.md` | Open defects and limitations |
| `FUTURE_ENHANCEMENTS.md` | Planned improvements |
| `BACKUP_AND_RECOVERY_GUIDE.md` | Backup/restore procedures |
| `PROJECT_CONTINUATION.md` | Session hand-off notes |

## Tests

```powershell
C:\xampp\php\php.exe artisan test --compact
```

The suite uses an in-memory SQLite database, so it does not touch the development data.
See `TESTING_REPORT.md` for the current inventory and results.

## License

The application build is proprietary to the deploying institution. The underlying Laravel
framework is MIT licensed.
