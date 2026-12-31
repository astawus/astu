# IEMS — System Architecture

## 1. Overview

IEMS is a server-rendered Laravel monolith. A single application instance serves the
platform administration, every school workspace, the LMS, finance, analytics and the public
site. Tenancy is enforced inside the application and the database schema by a `school_id`
discriminator; there is no per-tenant database or subdomain routing in this release.

```
Browser (Blade + Bootstrap + Chart.js, PWA)  API client (Bearer token/SDK)    Provider callbacks (HMAC)
        │  HTTP (session auth, CSRF)                 │  /api/v1 JSON                   │  /sms/callback, /payments/callback
        ▼                                            ▼                                 ▼
Laravel 13 ── routes/web.php (352) ── routes/api.php (55) ── callbacks (2) + CSP report (1) = 410 routes
        │
        ├── Global middleware: SecurityHeaders (per-request nonce CSP + browser hardening headers on every response, incl. API/callbacks/errors)
        ├── Web middleware: ResolveTenant → EnsurePasswordIsCurrent → EnsureTwoFactorEnrollment → auth/can gates → named throttles
        ├── API middleware: auth:sanctum → abilities:api → ResolveTenant (JSON abort, X-School-Id for platform) → throttle:api → can gates
        ├── Controllers: web + 16 API controllers + 15 API Resources
        ├── Services: domain logic incl. AnalyticsSummaryService (passes 40-42 cached dashboard + API overview aggregates) + AnalyticsCacheInvalidator (18-model event invalidation, per-school generation), Sms (manager/webhook/sandbox/campaigns), Payments (manager/service/webhook/adapters), Email, Backup, NotificationService, ExamMarkImportService (pass 47 CSV marks wizard), GuardianImportService (pass 48 CSV guardians wizard), ReportBuilderService (pass 49 custom reports + local snapshots; pass 70 XLSX/PDF/HTML export formats via `XlsxWriterService` and a shared PDF/HTML template; pass 71 `formatMeta()` and format-aware CSV/XLSX/PDF/HTML snapshot generation/storage/download/audits), ReportDeliveryService (pass 50 scheduled snapshot email/off-site delivery; pass 71 format-aware attachment extension/MIME/body and off-site `.sha256` for any snapshot format), FinanceAdjustmentService (pass 51 explicit adjustment ledger records), AikenExamImporter (pass 53 Aiken multiple-choice import), LmsPackageService (pass 53 SCORM 1.2/H5P package install/runtime tokens/attempts), OpenApiSpecification (pass 54 OpenAPI 3.1 contract built from registered api.v1.* routes), MessageRecipientService (pass 57 relationship-scoped active messaging recipients), ParentPortalService (pass 58 child-scoped parent monitoring aggregates), LmsAccessService (pass 59 configurable LMS fee lifecycle/access policy, invoices, optional-course pricing and compulsory-material safeguards), AttendanceAnalysisService and StudentPerformanceMonitoringService (pass 60 period/threshold/follow-up attendance analysis, cross-school comparison and integrated student performance dashboards), RegressionService (pass 61 leakage-free historical student-period modelling, OLS multiple regression, held-out support classifier, descriptive/correlation/simple-regression diagnostics, trends, student/level forecasts and `multiSchoolForecasts()` latest-model platform aggregation) and ComparativeAnalysisService (pass 61 observed school indicators and cross-school/grade/section/subject/course/period comparisons for attendance, examination, progression, LMS engagement and course completion) + MonitoringEvaluationService (pass 62 observed 18-metric educational M&E evaluation by school/year/term/grade/section/subject, registration trend, threshold statuses and platform overviews) + AttendanceSyncService (pass 63 idempotent conflict-safe offline attendance sync shared by web and API v1) + SchoolOnboardingService (pass 65 permission-filtered 7-step school setup checklist) + PdfExportService (pass 68 queued report-card/transcript PDF exports with 24-hour expiry, owner-only downloads and daily pruning) + XlsxWriterService (pass 69 dependency-free single-sheet XLSX writer via PHP `ZipArchive`) and ResultService roster rows (pass 69 filtered active-student transcript-preparation roster data)
        ├── Eloquent models (84) + BelongsToSchool global scope
        ├── Queue: SendSmsJob → SmsManager → live or sandbox adapter; SendSmsCampaignJob → SmsCampaignService → sendBulk; SendEmailJob → EmailManager; GeneratePdfExportJob -> PdfExportService (queued report-card/transcript PDF generation, 24-hour expiry, owner-only download, daily prune); QueueHealthService reads jobs/failed_jobs with platform Retry/Forget controls and scheduled read-only `queue:health` warnings
        ├── Scheduler: db:backup (01:30, encrypted dumps) + backup:files (01:45) + library:accrue-fines (02:00 daily overdue fines) + audit:prune (02:15) + payments:reconcile (hourly :15) + sms:dispatch-scheduled (every minute) + queue:health (every 15 minutes) + sanctum:prune-expired --hours=24 (02:30) + pdf-exports:prune (02:40, pass 68) + reports:run-scheduled (02:45 local snapshots + pass 50 opt-in email/off-site delivery + pass 71 per-definition CSV/XLSX/PDF/HTML snapshot and delivery formats)
        └── MariaDB 10.11 (99 tables, incl. Sanctum/framework tables)
```

The REST API v1 is stateless bearer-token JSON; the primary UI remains server-rendered
Blade forms. There is no SPA or native mobile app; pass 55 adds a zero-dependency browser
SDK and an installable PWA static shell with an offline fallback, pass 63 adds
attendance-only offline capture on the mark page with conflict-safe idempotent sync
(`POST /attendance/sync`, `POST /api/v1/attendance/sync`), pass 64 adds progressive
mobile-first stacked tables and overflow-derived focusable scroll regions in
`public/assets/app.js`/`app.css`, pass 65 adds the reusable server-rendered `<x-empty-state>`
illustration component and permission-filtered school onboarding checklist, and pass 66 adds
client-side staged bulk-action toolbars for marks/attendance plus a server-side
`Finance\InvoiceController@bulkUpdate` due-date endpoint for the invoice register, and pass
67 adds CSP-safe early dark-mode theming via external `public/assets/theme.js` loaded before
CSS in all 7 HTML layouts, accessible light/dark toggles, dark CSS/offline/print tokens and
theme-aware Chart.js/SVG charts, and pass 68 adds queued report-card/transcript PDF generation
(`pdf_exports` tracking, `PdfExportService`, `GeneratePdfExportJob`, owner-only downloads, a
PDF downloads panel on staff/parent results and the analytics student dashboard, and daily
`pdf-exports:prune` at 02:40) while finance receipts, library labels and attendance report
PDFs remain synchronous, and pass 69 adds a second local-only demo school
(`AbokerSecondarySchoolSeeder`, shared `SeedsAnalyticsDemoData` with Abadir) plus
transcript-preparation student roster exports in Excel (dependency-free `XlsxWriterService`)
and PDF from the Results index filters (`GET /results/roster/export`), and pass 70 adds
live XLSX/PDF/HTML output formats to the existing custom report export route
(`GET /reports/custom/{definition}/export?format=csv|xlsx|pdf|html`, CSV default) reusing
`XlsxWriterService` and a shared print-friendly PDF/HTML report template, and pass 71 makes
per-definition snapshot and scheduled-delivery formats configurable (`report_definitions.
snapshot_format`, CSV default with XLSX/PDF/HTML selectable) across snapshot storage/download/
audits and email/off-site delivery, and pass 72 adds library circulation, staff attendance
and staff leave sources to the custom report builder with school-scoped filters, columns,
rows and tenant guards; the service worker
still never caches API responses or authenticated HTML (cache `v2` precaches
`assets/theme.js`).

## 2. Directory map

| Path | Purpose |
| --- | --- |
| `routes/web.php` | Web HTTP surface (public, auth, platform, school modules, portals) |
| `routes/api.php` | REST/JSON API v1 (`/api/v1`, 55 routes after pass 63 adds `POST /api/v1/attendance/sync`, Sanctum token auth with `abilities:api`, expiring tokens from `SANCTUM_TOKEN_EXPIRATION`, permissions, throttles, plus public pass 54 `GET /api/v1/openapi.json` `throttle:api` OpenAPI 3.1 contract) |
| `bootstrap/app.php` | Global `SecurityHeaders` middleware + exception response headers, middleware priority, API routing and the three routes outside web/api middleware (`/sms/callback/{provider}`, `/payments/callback/{provider}`, `POST /security/csp-report`) |
| `routes/console.php` | Console routes; schedules `db:backup` daily at 01:30 (encrypted dumps), `backup:files` daily at 01:45, `library:accrue-fines` daily at 02:00, `audit:prune` daily at 02:15, `payments:reconcile` hourly at :15, `sms:dispatch-scheduled` every minute, `queue:health` every 15 minutes (pass 43), `sanctum:prune-expired --hours=24` daily at 02:30, `pdf-exports:prune` daily at 02:40 (pass 68) and `reports:run-scheduled` daily at 02:45 (pass 49 local CSV snapshots; pass 50 opt-in email/off-site delivery; pass 71 per-definition CSV/XLSX/PDF/HTML snapshot and delivery formats) (all `withoutOverlapping()`) |
| `app/Console/Commands` | Backup/restore commands (`db:backup`, `backup:files`, `backup:verify`, `backup:decrypt`, `backup:restore-files`), audit retention (`audit:prune`), daily library fine accrual (`library:accrue-fines`), scheduled SMS dispatcher (`sms:dispatch-scheduled`), read-only queue health check (`queue:health`, pass 43), scheduled custom report snapshots/delivery (`reports:run-scheduled`, passes 49-50; pass 71 format-aware CSV/XLSX/PDF/HTML snapshots and deliveries), expired/stale PDF export pruning (`pdf-exports:prune {--dry-run}`, pass 68, daily 02:40, audits `system.pdf_exports_pruned`) and sandbox/local simulation commands (`sandbox:configure`, `sms:simulate-delivery`, `sms:simulate-bulk`, `payments:simulate-callback`, `payments:reconcile`) |
| `app/Http/Controllers` | Request handling and validation; thin controllers delegating to services; `Api/` contains REST v1 controllers incl. `WebhookController`, pass 54 `OpenApiController` serving the public OpenAPI 3.1 contract and pass 63 `Api\AttendanceController@sync()` sharing `AttendanceSyncService` with web `AttendanceController@sync()`; `NotificationController` serves the in-app inbox; `AuditLogController` serves the audit screen and capped/cursor-paged CSV export; pass 68 `PdfExportController@download` serves owner-only tenant-scoped completed unexpired PDF export files and `ResultController@storePdfExport`/`ParentPortalController@queueReportCard` queue report-card/transcript exports (parents report card only); pass 69 `ResultController@exportRoster` shares `filteredStudentsQuery()` with `index()` for `GET /results/roster/export` (`format=xlsx|pdf`); pass 70 `ReportDefinitionController@export` validates/normalizes `format=csv|xlsx|pdf|html` (default/empty `csv`, unknown 404) on the existing `reports.custom.export` route (`reports.export` + `throttle:exports`); pass 71 adds nullable `snapshot_format` validation/default fallback/audits/format-change invalidation and passes `snapshotFormats` to the builder views (CSV default preserved) |
| `app/Notifications` | Database notifications for absences, published announcements and verified/rejected payments |
| `app/Services/NotificationService.php` | In-app notification fan-out (linked students/guardians, announcement audiences, payment status) with school/active-user checks and dedupe |
| `app/Services/Queue/QueueHealthService.php` | Platform queue health: database `jobs` pending/reserved/delayed counts and oldest waiting/reservation timestamps (pass 43 adds `oldest_reserved_at`), `database-uuids` failed count/latest failure and 50 recent failed jobs with sanitised/truncated first exception line only; failed-job retry (requeue stored payload on its configured connection/queue, attempts reset, stale expired `retryUntil` cleared) and forget; honest warnings/`n/a` for other drivers; read by `QueueHealthCommand` (`queue:health`) without mutating queue state |
| `app/Services/Analytics/AnalyticsSummaryService.php` | Passes 40-42 cached M&E dashboard and `/api/v1/analytics/overview` aggregates per school/academic year (`CACHE_VERSION = 'v1'`, `OVERVIEW_CACHE_VERSION = 'v1'`, year- and generation-versioned keys), computed-at/cached/cache-failed metadata (`cached`/`generated_at` in API), `?refresh=1` recompute on both surfaces, TTL `0` disabling cache reads/writes, and cache-store exception fallback to live computation |
| `app/Services/Analytics/AnalyticsCacheInvalidator.php` | Pass 41 Eloquent `saved`/`deleted` listener for analytics-relevant models (pass 42 adds `Course`, 18 models); bumps the per-school cache generation (`analytics.summary.version.school.{schoolId}`) via `AnalyticsSummaryService::invalidateSchool()` so normal writes recompute on the next request; skipped when TTL is `0`, cache-store failures ignored |
| `app/Http/Controllers/Platform` | School registration, platform context, reports (pass 60 adds date-filtered cross-school attendance/absence rates and flagged-student counts via `AttendanceAnalysisService::compareSchools()`; pass 61 adds `comparison()` for `GET /platform/reports/comparison` matching shared period names via `ComparativeAnalysisService::compareSchools()`, and `predictions()` for `GET /platform/reports/predictions` using `RegressionService::multiSchoolForecasts()`), backups list/download, queue health with failed-job retry/forget (`QueueController`) and platform settings (`system_settings`) |
| `app/Http/Controllers/ComparativeAnalysisController.php` | Pass 61 module 46 school comparative analysis (`GET /analytics/comparison`, `analytics.comparison` under `analytics.view`/`throttle:analytics`, defaults to current academic year) via `ComparativeAnalysisService::analyze()` with tenant/cross-school guards |
| `app/Http/Controllers/MonitoringEvaluationController.php` | Pass 62 module 47 educational M&E dashboard (`GET /analytics/monitoring`, `analytics.monitoring` under `analytics.view`/`throttle:analytics`, defaults to current academic year) via `MonitoringEvaluationService::evaluate()` and platform overview (`GET /platform/reports/monitoring`, `platform.reports.monitoring` under `platform.reports.view`/`throttle:reports`) via `platformOverview()` |
| `app/Http/Controllers/IndicatorDefinitionController.php` | Pass 62 module 47 configurable indicator definitions (`GET /indicators/definitions`, `indicators.definitions.index` under `analytics.view`; `POST`/`PUT`/`DELETE /indicators/definitions*` and `POST /indicators/definitions/restore-defaults` under `indicators.manage`), tenant-scoped validation with audits `indicator_definition.created/updated/deleted/restored` |
| `app/Http/Controllers/StudentMonitoringController.php` | Pass 60 module 43 student monitoring list (`/analytics/students`) and individual dashboard (`/analytics/students/{student}`) under `analytics.view`/`throttle:analytics` with tenant/cross-school guards and academic-year selection |
| `app/Http/Controllers/AttendanceController.php` | Pass 60 expands `reports()` with period/filter context via `AttendanceAnalysisService::analyze()`, follow-up and breakdown data plus accessible charts/tables, and adds guarded `exportReports()` CSV/DomPDF download (`attendance.reports.export` under `attendance.reports`/`throttle:exports`). Pass 63 adds JSON `sync()` route (`POST /attendance/sync`, `attendance.sync`, `can:attendance.mark`) delegating to `AttendanceSyncService` and embeds session revision/offline hooks on the mark page; web `store`, lock and approved correction review increment session revision |
| `app/Http/Controllers/Finance` | Fees (pass 59 extended fee categories, `effective_date`, tenant-scoped audited `FeeExemption` CRUD `finance.exemptions.*` and module 42 exclusive-stream `reports()`), invoices, payments, receipts, refunds, scholarships, explicit adjustment ledger entries (`AdjustmentController`, pass 51) and per-school payment instructions + revenue-share settings (`SettingsController`) |
| `app/Http/Controllers/Lms` | Courses (pass 57 approval workflow; pass 59 optional-course pricing flag and `LmsAccessService` access/payment gating across course, assignment, quiz, certificate, discussion, library and package actions), categories, assignments, quizzes, library, discussions, certificates, and pass 53 `PackageController` (SCORM 1.2/H5P package install/delete/launch/progress) |
| `app/Http/Controllers/Library` | Physical library catalogue management/labels (`CatalogueController`: title/copy CRUD incl. replacement-fee/daily-accrual settings, copy status transitions, barcode/QR label page and DomPDF label sheets) and circulation/renewals/returns/fines (`CirculationController`) |
| `app/Http/Controllers/Portal` | Student and parent portals (pass 58 expands `ParentPortalController` with 9 child-scoped GET views for report card PDF, timetable, assignments, learning, resources, payments, announcements, teachers and notifications, every child route guarded by guardian-link/tenant checks and `portal.parent.child_accessed` audit; pass 68 adds `POST /portal/parent/children/{student}/pdf-exports` queueing report-card-only PDF exports) |
| `app/Http/Requests` | Form requests (portal payment submission `PortalPaymentRequest` and online initiation `PortalOnlinePaymentRequest`, pass 63 `AttendanceSyncRequest` validating idempotency key, base revision/session, same-school section/subject, date, label, remarks and statuses with tenant 403) |
| `app/Http/Middleware` | `SecurityHeaders` (global CSP nonce/reporting + hardening headers; pass 53 `package_runtime` profile for successful token-authorised SCORM/H5P runtime assets only), `ResolveTenant`, `EnsurePasswordIsCurrent`, `EnsureTwoFactorEnrollment` |
| `app/Services` | Domain services (admission, student CSV import, pass 47 exam marks CSV import, pass 48 guardians CSV import, pass 49 `ReportBuilderService` custom report filters/preview/CSV/local snapshots (pass 70 adds `EXPORT_FORMATS`, `XlsxWriterService` injection, format-aware `download()`, an `exportRows()` generator and `documentData()` for XLSX/PDF/HTML; pass 71 adds `formatMeta()` and format-aware snapshot generation/path/download/audits for `csv|xlsx|pdf|html`), pass 50 `ReportDeliveryService` scheduled snapshot email/off-site delivery (pass 71 uses format-specific attachment extension/MIME/body and uploads any snapshot format with `.sha256` sidecar), pass 51 `FinanceAdjustmentService` explicit adjustment ledger entries with refund/scholarship caps and no payment/invoice mutation, pass 53 `AikenExamImporter` and `LmsPackageService` (SCORM 1.2/H5P validation, sandbox runtime tokens, attempts/progress and cleanup), pass 54 `OpenApiSpecification` (OpenAPI 3.1 contract generated from registered `api.v1.*` routes), pass 58 `ParentPortalService` (child-scoped parent monitoring aggregates), pass 59 `LmsAccessService` (`feeStatus`, `enrolmentDecision`, `accessDecision`, `ensureInvoiceForCourse`/`ensureFeeInvoice`/`ensureOptionalCourseInvoice`, `feeBreakdown`, exemptions, period windows/grace/renewal/suspension/refund policy), pass 60 `AttendanceAnalysisService` (`resolvePeriod`, `thresholds`, `followupEvaluation`, `analyze`, `studentAttendance`, `compareSchools`, `longestConsecutiveAbsences`) and `StudentPerformanceMonitoringService` (`dashboard`, `examRows`, `history`, `trend`, `progression`, `emptySummary`), pass 61 `RegressionService` (deterministic leakage-free historical student-period OLS multiple regression with prior-only features, temporal/student holdout, feature selection, held-out logistic support classifier, training-only descriptives/correlations/simple regressions, three-period trends, student/level forecasts and `multiSchoolForecasts()`) and `ComparativeAnalysisService` (`analyze`, `compareSchools`, period filters and observed indicator/comparison aggregates), pass 62 `MonitoringEvaluationService` (`evaluate`, `platformOverview`; 18-metric observed indicator evaluation, registration trend, threshold statuses, honest unavailable reasons) and `IndicatorDefinition` built-in 18-metric catalogue with school overrides/custom definitions, pass 63 `AttendanceSyncService` (shared idempotent conflict-safe sync via payload-hash replay, per-key/per-register cache locks, 409 conflict codes, transactional record upsert with revision increment, post-commit absence alerts and audits, teacher assignment/privileged capability checks), pass 68 `PdfExportService` (`queue`, `generate`, `markFailed`, `prune`, `recentFor`, shared `reportCardData`/`transcriptData`/`resolveReportParameters`; tracked report-card/transcript PDF jobs with 24-hour expiry, owner-only downloads and pruning), pass 69 `XlsxWriterService` (`download`/single-sheet inline-string XLSX with bold/frozen header) and `ResultService::rosterRows()` (filtered active-student rows with published-result readiness and batched attendance rates), upload validation/storage/scanning, finance, physical library, results, alerts, provisioning, student numbering) |
| `app/Services/Sms` | SMS manager, provider contract, result object, live/sandbox adapters, signed callback service, campaign audience resolver/service, per-school campaign limits (`SmsCampaignLimits`) and GSM-7/UCS-2 segment calculator |
| `app/Services/Payments` | Payment gateway contract, manager, initiation service, signed callback/quarantine service, live/sandbox adapters |
| `app/Http/Resources` | 15 API Resources for JSON output |
| `app/Services/Email` | `EmailManager` transport diagnostics and `EmailNotifier` queueing/template rendering (pass 71 optional `attachmentMime`, defaulting to `text/csv`, propagated through `SendEmailJob` retries and `SchoolNotificationMail`) |
| `app/Services/Backup` | `BackupFileService` authenticated `IEMSENC2` AES-256-GCM streamed frames (1 MiB) + legacy `IEMSENC1` decryption, checksum sidecars, encrypted/plain database dumps and ZIP access |
| `app/Models` | Eloquent models; `Concerns/BelongsToSchool` applies tenant scoping |
| `app/Support` | `TenantContext`, `Audit`, dependency-free `Totp` (RFC 6238), `Code128Barcode`, `QrCode` SVG generators and pass 63 `AttendanceSessionPresenter::detail()` canonical session payload (including `revision` and resolved records) shared by API reads and sync responses |
| `app/Jobs` | `SendSmsJob`, `SendSmsCampaignJob`, `SendEmailJob`, pass 68 `GeneratePdfExportJob` (`$tries = 1`, `$timeout = 300`, `failed()` handler marking unexpected failures/timeouts failed) |
| `database/migrations` | 36 migrations total: 33 application (platform, academic, students, staff, attendance, exams, LMS, finance/analytics, unique payment reference, Sanctum personal access tokens, payment_webhooks callback extension, SMS campaigns, SMS campaign scheduling, staff attendance locks/corrections, timetable substitutions, exam invigilations, physical library catalogue/lending, users 2FA columns, query-path composite indexes, library renewal/lost fields, library replacement fee/daily accrual fields, report_definitions custom reports, pass 50 report delivery settings, pass 51 finance_adjustments ledger entries, pass 53 exam paper columns and lms_packages/lms_package_attempts, pass 57 courses publication approval columns, pass 59 billing policy/reporting columns and fee_exemptions; pass 60 adds no migration; pass 61 `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extends `predictive_models`/`predictions` with model metadata/evaluation/forecast/entity fields, composite indexes and an `entity_id` backfill; pass 61 CI fix `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php` widens `predictions.split` for forecast labels; pass 62 `2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php` extends `educational_indicators` with `calculation_method`/`responsible_unit`/`performance_threshold`/`threshold_direction` and creates `indicator_definitions` with school cascade FK, unique `(school_id, code)` and `(school_id, is_active)` index; pass 63 `2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php` adds `attendance_sessions.revision` (unsigned integer default 1) and creates `attendance_sync_submissions` with school cascade/user nullOnDelete/session nullOnDelete FKs, unique `(school_id, idempotency_key)` and `(school_id, created_at)` index; pass 68 `2026_12_27_102855_create_pdf_exports_table.php` creates `pdf_exports` with school cascade/user/student nullOnDelete FKs, nullable JSON params, status/filename/path/error/expiry fields and `(school_id, user_id, student_id)` plus `(status, expires_at)` indexes; pass 71 `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds `report_definitions.snapshot_format` string(10) default `csv` after `schedule`) + 3 framework |
| `database/fixtures` | Local callback fixtures: `sms-delivery-callback.json`, `payment-callback-success.json`, `payment-callback-failed.json` |
| `database/seeders` | `AccessControlSeeder` (89 permissions, 17 roles, super admin) plus optional local-only, production-guarded manual `AbadirSecondarySchoolSeeder` (`Abadir Secondary School`, `ABADIR`) and pass 69 `AbokerSecondarySchoolSeeder` (`Aboker Secondary School`, `ABOKER`); both use `Concerns/SeedsAnalyticsDemoData` for matching historical/current academic data and are not in `DatabaseSeeder` |
| `database/factories` | 38 factories used by tests (pass 68 adds `PdfExportFactory` with `completed($path)`/`failed()` states) |
| `resources/views` | Blade views grouped by module (incl. `platform/backups`, `emails/notification`, `sms/campaigns`, `students/import`, `students/guardians-import`, `exams/marks-import`, `reports/custom`, `notifications/index`, pass 53 `lms/packages` / exam paper panels, pass 58 expanded `portal/parent` child monitoring views, pass 59 `finance/exemptions/index` plus LMS policy/optional-pricing/report sections, pass 60 `analytics/students/{index,show}` plus `attendance/pdf/reports` with expanded attendance/platform report views, pass 61 expanded `analytics/index` plus `analytics/comparison`, `platform/reports/comparison` and `platform/reports/predictions`, pass 62 adds `analytics/monitoring`, shared `analytics/partials/monitoring-evaluation`, `indicators/definitions`, `indicators/partials/definition-fields` and `platform/reports/monitoring` plus updated analytics/indicators/platform report navigation, pass 64 wraps the grading-scale table in `academic/index`, nested per-exam detail in `results/student` and opts the weekly grid in `timetable/index` out with `data-no-mobile-table` so all non-PDF web tables are wrapped, and pass 65 adds `components/empty-state` and `partials/empty-illustration` with all 122 legacy empty-state blocks across 90 views migrated plus the school onboarding checklist card in `dashboard/school`, pass 66 adds bulk-action toolbars/checkboxes to `exams/show`, `attendance/mark` and `finance/invoices/index`, and pass 67 adds `partials/theme-init`/`partials/theme-toggle` to all 7 HTML layouts, theme-aware SVG chart classes in `portal/parent/results`, and fixes three public/error layout icon stylesheets to existing local `bootstrap-icons.min.css`, pass 68 adds `partials/pdf-exports` (PDF downloads panel included in `results/student`, `portal/parent/results` and `analytics/students/show`) and updates those views' PDF request forms, and pass 69 adds `results/pdf/roster.blade.php` plus `Export Excel`/`Export PDF` actions on `results/index`, and pass 70 adds `reports/custom/pdf/export.blade.php` (shared print-friendly PDF/HTML report template with metadata, scoped headers, empty state, `@page` margins, page-break protection and data-protection footer) plus accessible XLSX/PDF/HTML export options on `reports/custom/index` and `reports/custom/preview`, and pass 71 adds the `snapshot_format` selector/status and dynamic format labels to `reports/custom/index` and `reports/custom/preview` (no new view files); 158 Blade views) |
| `public/vendor`, `public/assets` | Locally served Bootstrap, Icons, Chart.js, app CSS and delegated behavior JS (`public/assets/app.js`); pass 53 vendors MIT `h5p-standalone` 3.8.2 under `public/vendor/h5p-standalone` (self-hosted, no CDN) with `h5p-player.js`, `h5p-bridge.js`, `h5p-runtime.css`, `scorm-api.js` and `lms-package-player.js` under `public/assets`; pass 55 adds the browser SDK `public/assets/iems-api-client.js` and PWA static files (`public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`, `public/assets/pwa/*.png`) served without a build step; pass 63 adds `public/assets/attendance-offline.js` (mark-page localStorage queue plus conflict/failed retention and auto-flush) and updates the SDK to 55 operations; pass 64 enhances `public/assets/app.js` (`enhanceResponsiveTables`, `applyResponsiveTableLabels`, `tableHeaderLabels`, `scrollRegionLabel`, `syncScrollableRegions` on load/debounced resize) and `public/assets/app.css` (card-stacked rows below 768 px, visually hidden `thead`, touch-scroll/focus-visible fallback); pass 65 adds inline SVG empty-state/onboarding styles to `public/assets/app.css` and server-rendered `<x-empty-state>`/SVG Blade components with no build step; pass 66 enhances `public/assets/app.js` (`bulkSelection`, `selectedBulkInputs`, `selectedBulkRows`, `announceBulkStatus`, `updateBulkFormState`, `handleBulkAction`, scoped `data-mark-all` with change events, bulk change/input/click/init wiring) and `public/assets/app.css` (`.iems-bulk-toolbar` styles, no inline styles); pass 67 adds external CSP-safe `public/assets/theme.js` (early `data-bs-theme` bootstrap from `localStorage` key `iems.theme`/system `prefers-color-scheme`, live system/cross-tab sync, accessible toggle/meta sync, `iems:themechange` event, `window.IemsTheme` chart palette/refresh API), refactors `app.css` to light/dark custom properties with dark Bootstrap palette/legacy utility/white-panel exceptions/system-dark offline/print tokens and theme SVG chart classes, updates Chart.js views to `CHART_COLOR_TOKENS`, bumps `public/sw.js` cache to `v2` precaching `assets/theme.js`, and adds `color-scheme: light dark` to script-free `public/offline.html` |
| `tests/Feature` | 73 test classes (421 tests / 13520 assertions; pass 72 extends `CustomReportBuilderTest` to 7/488 (new 1/118 covering library circulation/staff attendance/staff leave sources, filters, columns/rows, snapshots, validation and tenant isolation); pass 71 extended `CustomReportBuilderTest` to 6/370 (new 1/78 covering snapshot format validation/default/CSV fallback, XLSX/PDF/HTML snapshot storage/download MIME/path/audit, format-change invalidation clearing snapshot and delivery state, update audit and omitted-format preservation) and `ReportDeliveryTest` to 4/152 (new 1/19 covering scheduled XLSX delivery attachment name/MIME/body, off-site XLSX upload plus `.sha256` sidecar and audit); pass 70 extends `CustomReportBuilderTest` to 5/292 (new 1/64 covering preview export links/permissions, all-format permission and cross-school 404s, unknown format 404, XLSX ZIP/XML/header/filter/school isolation, PDF content type/filename/`%PDF-`, standalone HTML attachment markup/filters/tenant isolation and empty PDF/HTML states) and updates `SecurityHeadersTest` (still 13 tests) to exclude `reports/custom/pdf/` from the CSP inline-style view scan; pass 69 adds `DemoSchoolSeedersTest` 2/90 (production guard, both schools' analytics/regression/comparison/M&E data and idempotency), `ResultRosterExportTest` 5/69 (filter links, XLSX ZIP/XML/content/school isolation/filtering/empty, PDF filtered/empty, permissions/404s) and extends `AttendanceAnalysisTest` to 8/183 for daily/weekly/monthly/custom PDF exports; pass 68 adds `PdfExportTest` 7/106 covering queueing/completion/download, permission/type/year guards, parent linked-child report-card-only queueing, delivery/download guards, failure cleanup/audits/job `failed()`, prune dry-run/removal/audit/schedule and rendered panel/forms; pass 67 adds `DarkModeTest` 5/229 and updates `AccessibilityTest` 18/2023 and `PwaBaselineTest` 5/99; pass 66 adds `BulkActionsTest` 4/73; pass 65 adds `OnboardingAndEmptyStatesTest` 4/267; pass 64 adds `ResponsiveTablesTest` 4/302; pass 63 adds `AttendanceOfflineSyncTest` 8/107 and updates `OpenApiSpecificationTest` 5/1831, `ClientSdkTest` 3/66 and `PwaBaselineTest` 5/94; pass 62 `MonitoringEvaluationTest` 5/260 and `IndicatorsAndAccountManagementTest` 3/97; `ComparativeAnalysisTest` 4/189 and `SecurityHeadersTest` 13/487) |
| `.github/workflows/ci.yml` | CI workflow (pass 8; replaces `tests.yml`): PHP 8.3
  + SQLite test job, pass 46 MariaDB 10.11 `database` job (migrations, seeders, full suite),
  Pint lint job and static checks job; passing on GitHub
  (`astawus/astu`; latest completed verified feature pass is pass 71, CI run `52901932091` on commit
  `f1f98b0` (code commit `3e7c943`), all four jobs passed including MariaDB 10.11, local
  suite 420/13396 across 73 classes; pass 72 CI run `52954576878` on commit `f6b9908` (code
  commit `88048bb`) passed all four jobs including MariaDB 10.11 with local suite 421/13520
  across 73 classes; earlier pass 70 CI run `52836667699` on commit
  `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11 with local
  suite 418/13298 across 73 classes; earlier pass 68 run `52098582400` on commit `9e41cd1`
  (code commit `96adee5`) passed all four jobs including MariaDB 10.11 with local SQLite
  suite 409/13033 across 71 classes, 35 migrations/99 tables and 409 routes; migration
  `pdf_exports` applied on local MariaDB and `pdf-exports:prune --dry-run` 0/0; feature pass
  69 is locally verified at 417/13231 across 73 classes with no
  schema change (410 routes = 352 web + 55 API v1 + 2 callbacks + 1 CSP report; 157 Blade
  views; both demo seeders run on local MariaDB), and CI run `52752073745` on commit `5df1723`
  (code commit `4f96dac`) passed all four jobs including MariaDB 10.11; feature pass 70 is
  locally verified at 418/13298 across 73 classes with no schema change
  (410 routes unchanged, 158 Blade views), pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11; feature pass 71 adds
  migration 36
  (`2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php`:
  `report_definitions.snapshot_format`, 36 migrations = 33 application + 3 framework, 99
  tables, 158 Blade views, 410 routes unchanged), applied/rolled back/re-applied on local
  MariaDB; prior
  verified run `52085426243`, pass 67, commit `ffb8cb8` (code commit `bacddfa`), all four jobs
  passed including MariaDB 10.11; prior verified run
  `52077830154`, pass 66 CI follow-up,
  commit `58be45a`, all four jobs passed including MariaDB 10.11 after fixing a random
  academic-year collision in `OnboardingAndEmptyStatesTest`, local SQLite suite 396/12550
  across 69 classes at pass 66; 34 migrations, 98
  tables; passes 64-67 changed no schema; fresh MariaDB 10.11 temporary database verified
  locally for pass 63); prior verified run `51948576654`, pass 62, commit `6cb7415`,
  all four jobs passed; previous verified runs
  `51942463574` on commit `d8da04c` (pass 61 CI fix) and `51895385805` on commit `e179dd5`
  (feature pass 60, tests 362/11032 on SQLite and 362/11032 on MariaDB 10.11) passed all four
  jobs including MariaDB 10.11; previous
  verified run `51838485917` covered passes 56-59, commit `641ede4`, and `51639304688`
  covered feature pass 55, tests 331/9994 on SQLite and 331/9994 on MariaDB 10.11, commit
  `df8ffa4`; previous feature pass 54 run
  `51546954713`, tests 320/9691, commit `dc6f0ca`; previous feature pass 53 run
  `51539318724`, tests 315/7901, commit `42e43ee`; previous maintenance pass 52 run
  `51397849239`, tests 299/7145, commit `cba2ed3`; previous pass 51 run `51335504811`, tests
  299/7128, commit `b97744a`; previous pass 50 run `51234301313`, tests 295/6953, commit
  `87d17e4`; previous pass 49 run `51227228758`, tests
  292/6818, commit `c33c0c1`; previous pass 48 run `51122509553`, tests
  288/6566, commit `d5190b8`; previous pass 47 run `51117215885`, tests
  284/6437, commit `167d3a3`; previous pass 46 run `51110008801`, tests
  280/6322, commit `050d9db`; previous pass 45 run `51105047369`, tests
  280/6322, commit `11f369d`; previous pass 44 run `51099384695`, tests 278/6179, commit `62d32b9`;
  previous pass 43 run `51047911646`, tests 275/6132, commit `f31c325`;
  previous pass 42 run `51006331792`, tests 271/6091, commit `88ea23a`; previous
  pass 41 run `51000417134`, tests 268/6039, commit `6c08d9e`; previous
  pass 40 run `50970079785`, tests 267/6022, commit `2fb729f`;
  previous pass 39 run `50873345536`, tests 263/5985, commit `419b686`;
  previous pass 38 run `50868129766`, tests 258/5883, commit
  `3970c8d`; previous pass 37 run `50715632889`, tests 256/5794, commit
  `46cdf46`; previous pass 36 run `50712169627`, tests 254/5618, commit
  `f059ec4`; previous pass 35 run `50658525786`, tests 251/5521, commit
  `3f2fbd6`; previous pass 34 run `50650219102`, tests 248/5510, commit
  `f881fd9`; previous pass 33 run `50648276792`, tests 246/5479, commit
  `45e8445`; previous pass 32 run `50603673797`, tests 243/5448, commit `cad488c`;
  previous pass 31 run `50601597981`, tests 239/5381, commit `8538545`;
  previous pass 30 run `50599589835`, tests 237/5347, commit
  `e6ec4bb`; previous pass 29 run `50597947869`, tests 235/5291, commit
  `b17801a`; previous pass 28 run `50528731122`, tests 230/5224, commit
  `2e67039`; previous pass 27 run `50525991296`, tests 221/5157, commit `465c687`; previous
  pass 26 run `50514210327`, tests 220/5139, commit `eaae8c4`; previous pass 25 run
  `50504858075`, tests 213/5089, commit `516507f`; previous pass 24 run `50502133691`, tests
  211/4246, commit `18ee075`; previous pass 23 run `50446205929`, tests 208/4102, commit
  `b4a4993`; previous pass 22 run `50444043883`, tests 201/3743, commit `5744c0e`; previous
  pass 21 run `50441764310`, tests 199/3501, commit `8865489`; previous
  pass 20 run `50440431297`, tests 198/3492, commit `a653a02`; previous pass 19 run
  `50386256365`, tests 189/3356, commit `e628589`; prior pass 18 run `50372023461`, tests
  184/3269, commit `53a80d4`) with `actions/checkout@v7`
  for the SHA-256 repository format and tracked `tests/Unit/.gitkeep` (K-44 closed) |

## 3. Request lifecycle

1. `public/index.php` boots Laravel.
2. Global middleware runs first: framework `TrustProxies` applies `config/trustedproxy.php`
   (`TRUSTED_PROXIES`) and `SecurityHeaders` generates a per-request CSP nonce
   (shared with views / `@cspNonce`), then appends the CSP (or
   `Content-Security-Policy-Report-Only` when `CSP_REPORT_ONLY=true`), `X-Content-Type-Options`,
   `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`,
   `Cross-Origin-Opener-Policy`, `X-Permitted-Cross-Domain-Policies` and (HTTPS or trusted
   proxy HTTPS) HSTS headers to every response, including API, callbacks and exception-rendered errors.
   Global web middleware then runs, including the appended `ResolveTenant` and
   `EnsurePasswordIsCurrent`. `bootstrap/app.php` prepends `ResolveTenant` before
   `SubstituteBindings` in the middleware priority list, so tenant context is resolved
   before implicit route-model binding (cross-school bindings resolve to 404).
   Successful token-authorised SCORM/H5P runtime asset responses (pass 53) are the only
   responses using the relaxed `package_runtime` CSP/frame profile (`frame-ancestors 'self'
   origin`, `X-Frame-Options: SAMEORIGIN`); failed runtime requests and normal pages, API and
   error responses keep strict `frame-ancestors 'none'` / `X-Frame-Options: DENY`.
3. `ResolveTenant` inspects the authenticated user:
   - Suspended users are logged out and redirected to login with an explanation.
   - Platform admins receive the school selected in session (`active_school_id`) or a
     platform-wide (unscoped) context.
   - School users receive their `school_id` (fallback: first role pivot school); users with
     no school and no student/parent role receive 403.
   - The resolved tenant is stored in the `TenantContext` singleton and shared with views
     (`tenantSchool`, `isPlatformAdmin`).
4. `EnsurePasswordIsCurrent` redirects users whose `must_change_password` flag is set to the
   profile page (except profile/logout routes). `EnsureTwoFactorEnrollment` then redirects
   privileged users without confirmed 2FA to `GET /profile/two-factor` (except profile
   password/2FA and logout routes).
5. `auth` and `can:` middleware enforce authentication and permissions. The `Gate::before`
   hook grants access when the user holds the requested permission through any role.
6. The controller validates input, calls a service, writes an audit entry and redirects with
   a flash message.

**API request lifecycle:** `bootstrap/app.php` registers `routes/api.php` under `/api`.
Authenticated routes run `auth:sanctum`, then `abilities:api` (Sanctum `CheckAbilities`,
aliased as `abilities` in `bootstrap/app.php`), so tokens must carry the `api` ability and
must not be expired (`expires_at`, default 30 days from `SANCTUM_TOKEN_EXPIRATION`).
`ResolveTenant` detects `api/*` and works statelessly: it loads the Sanctum bearer token
user, returns JSON errors (`401` suspended, `403` forced password change), resolves a
school-linked user's school, or for platform admins uses `X-School-Id` (unknown ⇒ `404`;
absent ⇒ no school context, school endpoints return `403`). No session or view data is
shared. `throttle:api` (60/min per user/IP) and route `can:` middleware then apply; JSON
validation/authorization errors are produced by Laravel/API controllers.

**Callback lifecycle:** The two callback routes are registered directly on `WebhookController`
(`Api\WebhookController@sms` / `@payment`) outside web/api groups, so there is no session,
CSRF or token authentication. The controller passes raw headers/body to
`SmsWebhookService` / `PaymentWebhookService`, which resolve the school integration,
verify the HMAC signature with the stored encrypted secret, persist evidence/logs, and
return a JSON status. They never require an authenticated user; audit rows carry the
explicit `school_id`.

**Package runtime lifecycle (pass 53):** `GET /lms/packages/{package}/runtime/{token}/{path?}`
(`lms.packages.runtime`) is public only in the sense that it has no session auth; it requires
an HMAC token issued by `LmsPackageService::issueAccessToken()` bound to package/school/user,
verifies the active user, package course and current manager-or-enrolled access on every
asset request, and serves files from the package extraction area only. Parent launch pages
are authenticated and render package playback inside a sandboxed iframe
(`sandbox="allow-scripts"`, no `allow-same-origin`) with `postMessage`; progress
(`POST /lms/packages/{package}/progress`) remains authenticated and CSRF protected.

## 4. Multi-tenancy

### 4.1 Data model

Every tenant-owned table carries `school_id` with a foreign key. Users also carry
`school_id` (nullable for platform users). `user_roles` stores `school_id` so a role grant
can be scoped to a school (used for platform users acting inside a school).

### 4.2 Enforcement

`App\Models\Concerns\BelongsToSchool` registers:

- a global scope `school` that adds `where school_id = ?` whenever
  `TenantContext::shouldScope()` is true;
- a `creating` hook that fills `school_id` from the active tenant when omitted;
- `scopeForSchool()` and a `school()` relation.

`TenantContext` holds `id`, `shouldScope` and `isPlatformAdmin`. Platform admins in
platform-wide mode do not scope (they need cross-school reporting), while platform admins
who select a school do scope.

Controllers additionally call `ensureTenant($model)` on route-bound records. Implicit route
binding on a tenant model therefore produces 404 for cross-school identifiers, and explicit
ownership checks protect portals (student may only open their own invoice; parent only
linked children).

### 4.3 Known boundary

Platform administrators intentionally bypass the scope in platform-wide mode. School-scoped
roles are stripped of every `platform.*` permission by `AccessControlSeeder`, so no school
account can reach platform routes or platform-wide data.

## 5. Authentication and RBAC

- Username **or** email login (`LoginController`), password hashing with bcrypt.
- Two-factor authentication (pass 16, F-34): `Totp` implements dependency-free RFC 6238
  TOTP (SHA-1, 6 digits, 30 s, ±1 step, base32 and provisioning URI);
  `TwoFactorService` stores the encrypted secret and 8 bcrypt-hashed single-use recovery
  codes in encrypted `users` columns and rejects replayed TOTP timesteps. Sign-in with 2FA
  enabled is completed through the throttled `GET/POST /two-factor/challenge` guest
  screen (5 attempts/60 s per user+IP) before an authenticated session, `auth.login` or
  `last_login_at`. Privileged roles (`User::PRIVILEGED_ROLE_SLUGS`) and platform-scoped
  roles must enrol through `/profile/two-factor`; `EnsureTwoFactorEnrollment` enforces
  this after login. Profile setup/confirm/disable require the current password and
  privileged accounts cannot disable 2FA; admins with `users.manage` can reset another
  user's 2FA within tenant/platform-admin guards. API login requires `two_factor_code` for
  enabled accounts, refuses unenrolled privileged accounts (403) and throttles failures
  (422, `api-two-factor:` 5/60 s per user+IP). Pass 29 adds profile recovery-code
  regeneration: `POST /profile/two-factor/recovery-codes` requires the current password
  plus a valid TOTP or remaining recovery code through `TwoFactorService::verify()`,
  throttles failed codes at 5 attempts/60 s per user+IP (`two-factor-regenerate:`),
  replaces all 8 codes (old codes fail immediately, TOTP secret unchanged), flashes the new
  codes once and audits success/failure; the form is available on `/profile/two-factor`
  for enabled accounts including privileged accounts.
- Credential/session lifecycle (pass 28): `CredentialRevocationService::revokeAll()` deletes
  stored database sessions (optionally keeping the current id), revokes Sanctum tokens and
  rotates `remember_token` in one transaction; admin password reset, admin 2FA reset and
  suspension (toggle or update) revoke all target credentials, profile password changes
  regenerate the current session and revoke other sessions/tokens, and disabling own
  non-privileged 2FA revokes API tokens while keeping browser sessions.
- `must_change_password` forces a password change before other pages, but `logout` remains
  reachable.
- Suspended users (`status != active`) are rejected at login and logged out mid-session.
- Tables: `roles` (slug, scope `platform|school`), `permissions` (slug, group),
  `permission_role`, `user_roles` (user, role, nullable school).
- `User::hasPermission($slug)` unions permissions across the user's roles. Role `*` is
  honoured for `super_admin`/`school_admin` but still filtered by scope: school roles never
  receive `platform.*`.
- `Gate::before` in `AppServiceProvider` returns true when the user has the permission; the
  `can:` middleware and `@can` directives therefore share one catalogue.
- See `USER_ROLES_AND_PERMISSIONS.md` for the full matrix.

## 6. Domain services

| Service | Responsibility |
| --- | --- |
| `SchoolProvisioner` | Atomic school registration, admin account, grading scale, SMS + email templates, student number format, audit |
| `AccountProvisioner` | Creates user accounts for students/guardians with temp passwords and roles |
| `StudentNumberGenerator` | Locked, collision-checked permanent student numbers from a format |
| `StudentAdmissionService` | Admission transaction, enrolment, duplicate detection, guardian link, promotion enrolment |
| `AttendanceAlertService` | Idempotent absence outbox creation, rendering, cancellation; also calls `NotificationService` for in-app absence notices |
| `NotificationService` | In-app database notifications: linked student/guardian absence and payment-status notices, audience-targeted announcement notices, active-user/school checks and dedupe |
| `ResultService` | Published marks, subject summaries, averages, grading scale, attendance rate, pass 26 grouped batch aggregates (`averagesForStudents`, `attendanceRatesForStudents`) with tenant scoping, and pass 69 `rosterRows()` transcript-preparation rows (published-result readiness counts and batched attendance rates) |
| `XlsxWriterService` | Pass 69 dependency-free XLSX writer using PHP `ZipArchive`: single-sheet inline-string workbook with bold/frozen header row and downloadable HTTP response; reused in pass 70 for custom report XLSX exports and pass 71 for XLSX snapshots |
| `ReportBuilderService` | Pass 49 saved school-scoped custom report definitions, type-specific validated filters, dry-run preview, streamed CSV exports and local snapshots; pass 70 adds `EXPORT_FORMATS` (`csv|xlsx|pdf|html`), format-aware `download()`, `exportRows()` lazy row generator and `documentData()` for PDF/HTML (CSV default, unknown formats 404); pass 71 adds `formatMeta()` and format-aware `generateSnapshot()`/`snapshotPath()`/`downloadSnapshot()` (`reports/{school_id}/definition-{id}.{ext}`, CSV default preserved, XLSX/PDF/HTML supported, non-CSV failure cleanup, `report.snapshot_generated` audit `format`); pass 72 adds `library`, `staff_attendance` and `staff_leave` sources with school-scoped title/loan-status, staff/attendance-status, staff/leave-type/leave-status and date-range/overlap filters, new status/type constants/options/descriptions and school-scoped columns/rows |
| `ItemAnalysisService` | Classical test theory statistics from marks and responses |
| `LmsAccessService` | LMS fee invoice creation, paid-course gate, idempotent enrolment |
| `AikenExamImporter` | Pass 53 Aiken multiple-choice parser/importer: structured per-question/line errors, max 500 questions, transactional write-only-when-clean imports |
| `LmsPackageService` | Pass 53 SCORM 1.2/H5P validation, extraction/cleanup, short-lived HMAC runtime access tokens, sandbox launch payloads and runtime-only attempt/progress recording |
| `OpenApiSpecification` | Pass 54 OpenAPI 3.1.0 contract builder from registered `api.v1.*` routes and declared operation metadata (sorted paths, `$ref` schemas/responses, bearer security, `x-route-name`/`x-permission`/`x-tenant-scoped`, error responses); fails fast on unannotated routes |
| `FinanceService` | Invoice numbering/generation, payment recording, receipt numbering; late library fines create unpaid `library_fine` invoices through the same numbering |
| `LibraryService` | Transactional physical library issue/return/renewal, copy status transitions, barcode generation, single active title loan guard and overdue/lost fine invoicing |
| `TwoFactorService` | TOTP setup/confirm/disable, recovery-code generation/regeneration/hashing/consumption, replay-checked verification and session pending/enrollment keys |
| `CredentialRevocationService` | Transactional session/token/remember-token revocation (`revokeAll`, `revokeTokens`) used by admin resets, suspension and profile credential changes |
| `RegressionService` | Dataset construction, OLS fit, metrics, persisted predictions |
| `SmsManager` + adapters | Provider resolution from `integrations`, live/test decisions |
| `EmailManager` / `EmailNotifier` | Mail transport readiness diagnostics, honest `email_logs`, template rendering and dispatch |
| `BackupFileService` | Database dump and files archive authenticated encryption (`IEMSENC2` magic + random 12-byte base nonce + streamed AES-256-GCM frames with per-frame nonce/AAD), decryption including legacy `IEMSENC1` AES-256-CBC, SHA-256 sidecars, ZIP access |
| `Audit` (support) | Central audit-log writer with school/user/request context |
| `PdfExportService` | Pass 68 queued PDF exports: school-scoped report-card/transcript filters, tracked `pdf_exports` rows, safe filenames, `GeneratePdfExportJob` dispatch, DomPDF rendering to private `local` disk, 24-hour expiry, failure cleanup and audit trail, recent export listing and dry-run/real pruning |
| `UploadService` / `UploadScanner` | Named upload profiles (`config/uploads.php`), safe filename/extension/size/content-signature validation, UUID storage with canonical MIME, built-in chunked EICAR/script-tag scanning, pass 31 decompressed ZIP/Office entry scanning with entry-count/expansion limits and optional fail-closed external scanner; pass 53 adds `exam_paper` (`pdf/doc/docx`, 20 MB), `exam_aiken` (`txt`, 1 MB), `scorm_package` (`.zip`, 50 MB) and `h5p_package` (`.h5p`, 50 MB) profiles plus `scanPackage()` allowing required HTML/JS/SVG package assets under `allow_active_content` while still blocking PHP/server scripts, traversal, nested/encrypted archives, limits and malware |

Services are resolved from the container; there are no facades wrapping domain logic.

## 7. SMS architecture

```
AttendanceController@store
  └── AttendanceAlertService::queueForSession
        ├── NotificationTemplate (per school, slug attendance_absence)
        ├── per absent student with verified guardian:
        │     NotificationOutbox::firstOrCreate(idempotency_key)
        │     SendSmsJob::dispatch(outboxId)  [queued, DB queue]
        └── returns {queued, skipped}

queue:work → SendSmsJob::handle(SmsManager)
        ├── manager.providerFor(schoolId)         (live preferred, sandbox fallback)
        │     ├── null → status=pending_configuration + sms_log (provider none)
        │     ├── live adapter (Afromessage / GenericHttp) → send() → accepted
        │     └── SandboxSmsProvider (sandbox:{provider}) → sandbox_accepted (SBX-...)
        ├── accepted / sandbox_accepted (+provider message id, submitted_at)
        └── failure → retry with backoff until max_attempts, then failed

POST /sms/callback/{provider} → SmsWebhookService
        ├── resolve integration (provider slug incl. sandbox: + school hints)
        ├── verify HMAC signature (X-IEMS-Signature, webhook_secret) → invalid: log + 400
        ├── parse + match outbox by provider_message_id within school
        ├── delivered on accepted/sandbox_accepted → delivered + delivered_at + audit
        └── duplicates/ignored/failed → log inbound only, no status regression

SmsCampaignController (preview/create/store/dispatch/schedule/cancel)
  └── SmsCampaignService::preview() → SmsAudienceResolver (parents/teachers/staff/students,
        tenant-scoped filters, phone normalization/dedupe, missing/invalid counters)
  └── SmsCampaignLimits (sms_campaigns_enabled, max recipients, UTC daily limit, preview limits)
  └── SmsCampaignService::create()/dispatch() → SmsCampaign + SendSmsCampaignJob (queued)
  └── schedule → SmsCampaign status=scheduled + scheduled_at (no outbox rows yet)
scheduler every minute → sms:dispatch-scheduled → SmsCampaignService::dispatchScheduledCampaign()
        ├── disabled/daily_limit → defer (stays scheduled, retried next run)
        ├── permanent blocker (no recipients, max recipients) → failed + audited failure_reason
        └── eligible → SmsCampaign queued + SendSmsCampaignJob
queue:work → SendSmsCampaignJob → SmsCampaignService::process()
        ├── per-recipient NotificationOutbox rows (event_type=sms.campaign, idempotent)
        ├── chunks of 50 through SmsProvider::sendBulk() → accepted/sandbox_accepted
        ├── no provider → pending_configuration + sms_log (provider none)
        └── campaign status dispatched only if ≥1 accepted/sandbox_accepted, else failed + failure_reason
```

Design rules:

- Integrations with `type=sms`, `is_enabled=true`, `mode=live` and required credentials
  resolve live; enabled `mode=sandbox` with a `webhook_secret` resolves to the sandbox
  driver. `test` mode and sandbox without a secret never send.
- The service never marks a message delivered on submit; delivery confirmation requires a
  valid signed provider callback. A failed receipt is logged but not auto-applied.
- All attempts and inbound callbacks are logged to `sms_logs`.
- Campaigns use the same provider contract and honesty rules: `SendSmsCampaignJob` processes
  chunks of 50 through `sendBulk()`, sandbox yields `sandbox_accepted`, no provider yields
  `pending_configuration`, and `delivered` requires a valid signed callback; the composer UI
  (`/sms/campaigns`) resolves audiences/filters, previews recipients and shows GSM-7/UCS-2
  segment counts. `sms:simulate-bulk` remains a separate local simulation command and refuses
  when a live SMS integration is enabled. Campaigns can be scheduled for a future UTC time
  (`scheduled` status, `scheduled_at`, early dispatch or cancel) and are queued by the
  every-minute `sms:dispatch-scheduled` command (with `withoutOverlapping()`) when due;
  per-school `SmsCampaignLimits` (switch, max recipients, UTC daily quota counted from
  `sms.campaign` outbox rows) are enforced on send/schedule/draft dispatch and by the
  scheduler, which defers temporary blockers (`disabled`/`daily_limit`) and fails permanent
  blockers with `failure_reason`.

## 7.1 Email architecture

```
Settings test email / EmailNotifier::queueTemplate
  └── per school active NotificationTemplate (channel=email, slug attendance_absence)
        ├── render placeholders in subject + body
        ├── EmailLog (status=queued) + SendEmailJob::dispatch(logId)
        └── returns log id

queue:work → SendEmailJob::handle(EmailManager)
        ├── EmailManager::unconfiguredReason() → log status=unconfigured (reason in error)
        ├── Mail::to(...)->send(SchoolNotificationMail) fails → retry up to 3 attempts (5/10 min)
        └── success → log status=sent; exhausted retries → status=failed
```

- `EmailManager::unconfiguredReason()` treats `log`/`array` mailers, empty SMTP host,
  SMTP username without password, or empty `mail.from.address` as unconfigured.
- Notifications never record `sent` unless the configured transport accepts the message.
- Real SMTP delivery requires `MAIL_*` configuration; no credentials are stored per school.

## 7.2 Backups and rate limiting

- `db:backup` (daily 01:30) dumps MariaDB via `mysqldump` or SQLite via `VACUUM INTO` to a
  temporary plaintext file, encrypts it by default into `.sql.enc`/`.sqlite.enc` as
  `IEMSENC2` authenticated AES-256-GCM frames (random 12-byte base nonce, up to 1 MiB frames
  with 4-byte length + final flag + ciphertext + 16-byte tag, per-frame nonce and AAD, key
  from `BACKUP_ENCRYPTION_KEY`/`APP_KEY`), writes a `.sha256` sidecar, prunes mixed
  encrypted/plain backups and their sidecars, removes the temp file in a `finally` block and
  audits `system.backup_created` (`file`, `size`, `sha256`, `encrypted`).
  `--no-encrypt`/`BACKUP_DB_ENCRYPT=false` writes plain `.sql`/`.sqlite`; a missing key fails
  before any artifact/audit row. When `BACKUP_OFFSITE_DISK` is configured, pass 33's shared
  `BackupOffsiteUploader` streams the dump and `.sha256` sidecar to that disk under
  `BACKUP_OFFSITE_DATABASE_PATH` (default `backups/database`; `--no-offsite` skips); success
  audits `system.backup_uploaded` (`file`, `disk`, `remote`), failure audits
  `system.backup_offsite_failed` and exits non-zero while keeping the local backup.
- `backup:files` (daily 01:45) zips configured paths (default `storage/app/private`,
  `storage/app/public`, `.env`), encrypts with the same `IEMSENC2` authenticated AES-256-GCM
  format using `BACKUP_ENCRYPTION_KEY`/`APP_KEY`, writes `.sha256` sidecars, prunes, and
  optionally uploads archive and sidecar through the shared `BackupOffsiteUploader` to
  `BACKUP_OFFSITE_DISK` under `BACKUP_OFFSITE_PATH` (default `backups/files`; `--no-offsite`
  skips). `backup:verify` decrypts, authenticates and
  checks encrypted database dumps/archives, `backup:decrypt FILE --output=FILE [--force]`
  performs an audited recovery decryption (accepting `IEMSENC1`/`IEMSENC2` headers), and
  `backup:restore-files` (required `--target`, overwrite guard, zip-slip rejection) supports
  drills. Tampering, truncation, reordering, trailing data and wrong keys fail with no
  partial output. Legacy `IEMSENC1` AES-256-CBC archives remain readable but lack an
  authenticated MAC (sidecar-only integrity); key loss makes backups unrecoverable and
  database import remains manual (K-60); a real remote bucket is unverified (K-43).
- Platform Backups (`platform/backups*`) requires platform access and `backups.manage`;
  downloads are path-contained and audited, and the screen shows database/files encryption
  state.
- Named rate limiters in `AppServiceProvider`: web `exports` 10/min, `analytics` 20/min,
  `reports` 30/min, plus API `api` 60/min and `api-auth` 5/min (per `login|ip`), keyed per
  user/IP; web login remains 5/60 s. Two-factor challenge/API verification failures are
  throttled at 5 attempts/60 s per user+IP (`two-factor:` and `api-two-factor:`).
- `audit:prune` (daily 02:15, `withoutOverlapping()`) removes audit rows older than
  `config('audit.retention_days')` (`AUDIT_RETENTION_DAYS`, default 365; minimum 30 unless
  `--force`) in 1,000-row chunks and writes a `system.audit_pruned` audit row; the audit
  screen also supports filtered CSV export under `audit.export`/`throttle:exports` with
  formula neutralisation and an `audit.exported` audit row. Pass 30 caps each export at
  `AUDIT_EXPORT_MAX_ROWS` (default 10000, floor 1), accepts validated `limit` (`1..cap`)
  and `after_id` cursor parameters, fixes the snapshot upper bound before writing the audit
  row, returns `X-IEMS-Export-Limit`/`X-IEMS-Export-Truncated`/`X-IEMS-Export-Next-After-Id`
  headers, and records `limit`/`after_id`/`truncated`/`next_after_id` in `audit.exported`.
- `payments:reconcile` (hourly at :15, `withoutOverlapping()`) inspects stale pending
  online payments and only writes `finance.reconciliation_flagged` audit findings; it never
  changes payment status.

## 7.3 In-app notifications

```
AttendanceAlertService::queueForSession (after school attendance_absence_alert check)
  └── NotificationService::notifySessionAbsences → linked active student/guardian users (same school)
AnnouncementController::store / update (published or draft→published only)
  └── NotificationService::notifyAnnouncement → active school users by audience, author excluded
FinanceService::verifyPayment / rejectPayment (after transaction succeeds)
  └── NotificationService::notifyPaymentStatus → linked active student/guardian users
        └── database channel → framework `notifications` rows (title, body, category, url, school_id, dedupe ids)
Topbar bell + unread badge → /notifications (list/unread, mark read, read-all, open safe internal URL)
```

- In-app notifications are local database rows only; they are not SMS/email delivery and
  never create `notification_outbox` rows or claim external delivery.
- Absence/payment notices are deduplicated per event/recipient (`dedupe_key` stored in
  `data`); recipients must be active and belong to the student's school.
- Inbox routes require only `auth`; every query is scoped to the authenticated user's own
  notifications and safe URLs must be site-relative (`/...`, not `//...`).

## 7.4 Queued PDF export architecture (pass 68, F-42)

```
Staff POST /results/students/{student}/pdf-exports (can:results.view; type report_card|transcript; optional year/term)
Parent POST /portal/parent/children/{student}/pdf-exports (authorizeChild report-card; posted type ignored)
  -> PdfExportService::queue()
        -> validate school-scoped year/term (404 invalid/mismatched)
        -> create pdf_exports row (status=queued, safe filename, params JSON)
        -> audit pdf_export.queued + GeneratePdfExportJob::dispatch(exportId) ($tries=1, $timeout=300)

queue:work -> GeneratePdfExportJob::handle -> PdfExportService::generate()
        -> status=processing; shared reportCardData()/transcriptData(); DomPDF A4 output()
        -> success: private local disk pdf-exports/{school_id}/{Ymd}/{uuid}.pdf; completed;
           completed_at; expires_at=+24h; audit pdf_export.completed
        -> failure: delete partial file; status=failed; path=null; error capped 500 chars;
           expires_at=+24h; audit pdf_export.failed; job failed() marks timeouts/
           unexpected failures failed

Owner GET /pdf-exports/{pdfExport}/download (pdf-exports.download)
        -> tenant-scoped owner-only: completed + path + unexpired + existing file -> download as application/pdf
        -> otherwise 404
Daily 02:40 pdf-exports:prune {--dry-run}
        -> delete rows expired or stale >24h unfinished and stored files; audit system.pdf_exports_pruned
```

- Only report cards and transcripts are queued; legacy synchronous `results.report-card`,
  `results.transcript`, `portal.parent.report-card` routes remain, and finance receipts,
  library label sheets and attendance report PDFs stay synchronous (small/quick).
- `resources/views/partials/pdf-exports.blade.php` lists the user's latest 10 exports per
  student (hidden when empty) with type, requested time, status badge, error text, Download
  link when downloadable, 24-hour expiry note and a queued/processing refresh/worker note.
- Queued exports require a running queue worker (`php artisan queue:work`); without one rows
  stay `queued`. Tests use `QUEUE_CONNECTION=sync`/`Queue::fake()` and `Storage::fake`; no
  manual real database-queue worker end-to-end run or real-browser click-through was
  performed for pass 68.
- `pdf_exports` adds `school_id` cascade plus nullable `user_id`/`student_id` nullOnDelete
  FKs, JSON params, `queued|processing|completed|failed` status, safe filename, optional
  path/error/expiry/completion timestamps and two composite indexes; no new permissions,
  roles, config/env keys, dependencies or API v1/OpenAPI/SDK endpoints (still 55 operations).

## 7.5 Demo school seeders and transcript roster exports (pass 69)

```
Manual local seed: php artisan db:seed --class=AbadirSecondarySchoolSeeder
                   php artisan db:seed --class=AbokerSecondarySchoolSeeder
  -> refuse if app()->isProduction()
  -> updateOrCreate school, platform admin, school users, students/guardians/staff,
     courses/exams/finance/attendance/timetable/library/announcements
  -> SeedsAnalyticsDemoData: matching 2025/2026 Terms 1-3 + 2026/2027 Terms 1-3,
     historical active enrollments, published exams/marks, attendance registers,
     historical LMS course/lessons/assignments/quizzes and promotions (idempotent)

GET /results (filters: year/term/grade/section/search)
  -> Export Excel / Export PDF links preserve filters
GET /results/roster/export?format=xlsx|pdf&...filters (results.roster.export,
    can:results.view + throttle:exports, default format=xlsx)
  -> ResultController@exportRoster -> filteredStudentsQuery() (same scope as index,
     school-scoped year/term validation: foreign/invalid IDs 404)
  -> ResultService::rosterRows(): active students + published-result readiness +
     batched attendance rates; unknown format 404
  -> xlsx: XlsxWriterService (ZipArchive single-sheet inline strings, bold/frozen header)
  -> pdf: DomPDF landscape results/pdf/roster.blade.php (school/filter header, summary
     cards, readiness badges, empty state)
```

- Demo seeders are manual local fixtures only: they are not in `DatabaseSeeder`, refuse in
  production and are idempotent; they add matching historical/current terms and data so
  cross-school comparison, regression and M&E screens have ready data in both schools.
- Roster exports are synchronous (no queue worker needed), reuse all Results-index filters
  over every matching active student, and introduce no schema, permission, role, config/env,
  dependency or API v1/OpenAPI/SDK change. `XlsxWriterService` relies on PHP's `ZipArchive`
  extension; structural XLSX ZIP/XML/content tests exist, but manual Excel/LibreOffice visual
  verification of workbooks remains outstanding (K-66).

## 7.6 Custom report export formats (pass 70)

```
GET/POST /reports/custom (reports.view index/preview; reports.custom manage)
  -> preview/index export actions: CSV (unchanged) + Excel (XLSX) / PDF / HTML options
GET /reports/custom/{definition}/export?format=csv|xlsx|pdf|html
    (reports.custom.export, reports.export + throttle:exports, default/empty csv, unknown 404)
  -> ReportDefinitionController@export: tenant-scoped definition lookup (foreign 404),
     validates/normalizes format
  -> ReportBuilderService::download(definition, format)
       -> csv:  existing streamed CSV response (unchanged)
       -> xlsx: exportRows() lazy generator -> XlsxWriterService::build()
                (single-sheet inline strings, bold/frozen header, XLSX MIME, slug/date filename)
       -> pdf:  documentData() -> DomPDF A4 landscape reports/custom/pdf/export.blade.php
       -> html: documentData() -> standalone self-contained text/html; charset=UTF-8 attachment
                (same template: school/report/filter/row-count metadata, semantic scoped
                headers, empty state, @page margins, page-break protection, repeating thead,
                data-protection footer)
  -> snapshots stayed CSV-only in pass 70 (pass 71 makes their per-definition format configurable)
```

- No new route, schema, permission, role, dependency, config/env key or API v1/OpenAPI/SDK
  change: the existing export route is format-aware and `CustomReportBuilderTest` covers all
  formats, permissions, tenant isolation, unknown formats and empty states; XLSX/PDF/HTML
  outputs are structurally/markup tested only, so manual Excel/LibreOffice/Google Sheets and
  PDF/HTML visual/accessibility review remains outstanding (K-67).

## 7.7 Custom report snapshot and scheduled-delivery formats (pass 71)

```
/reports/custom builder form (reports.custom manage)
  -> snapshot_format select: csv (default) | xlsx | pdf | html
  -> ReportDefinitionController validates nullable Rule::in(SNAPSHOT_FORMATS)
       -> omitted/blank: keep existing definition format (or csv on create)
       -> type/filter/format change: clear stale snapshot + delivery state (snapshot_cleared audit)
  -> report_definitions.snapshot_format (string 10, default csv; migration 36)
POST /reports/custom/{definition}/snapshot (reports.custom.snapshot, reports.export)
  -> ReportBuilderService::generateSnapshot(definition)
       -> csv:  existing writeCsv() -> reports/{school_id}/definition-{id}.csv (unchanged)
       -> xlsx: exportRows() lazy row count -> XlsxWriterService::build()
       -> pdf:  documentData() -> DomPDF A4 landscape reports/custom/pdf/export.blade.php
       -> html: documentData() -> standalone template output
       -> report.snapshot_generated audit includes format; failures clean partial files
GET /reports/custom/{definition}/snapshot (reports.custom.snapshot.download)
  -> formatMeta(definition->snapshotFormat()): extension + MIME + filename
reports:run-scheduled (daily 02:45, withoutOverlapping)
  -> due definitions generate snapshots in their configured format
  -> ReportDeliveryService:
       email attachment name/MIME from formatMeta(), body includes Format: {label}
       and "The {label} snapshot is attached..." (CSV text preserved)
         -> SchoolNotificationMail/EmailManager/EmailNotifier/SendEmailJob optional
            attachmentMime (default text/csv, preserved across retries)
       off-site upload of snapshot file + .sha256 sidecar for any format
```

- No new route, permission, role, schedule, dependency, config/env key, JS/CSS asset or API
  v1/OpenAPI/SDK change (still 55 operations); migration 36 adds only
  `report_definitions.snapshot_format` (36 migrations = 33 application + 3 framework, 99
  tables). `CustomReportBuilderTest` 6/370, `ReportDeliveryTest` 4/152, full suite 420/13396
  across 73 classes; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; manual Excel/
  LibreOffice/Google Sheets/PDF/HTML review and live SMTP/off-site/queue-worker verification
  remain outstanding (K-68).

## 7.8 Additional custom report data sources (pass 72)

```
/reports/custom builder form (reports.custom manage)
  -> type select adds: library (Library circulation), staff_attendance, staff_leave
  -> shared date range row (attendance, library, staff attendance, staff leave)
  -> library title / loan status selectors
  -> staff member, staff attendance status, leave type, leave status selectors
  -> POST/PUT /reports/custom: type-specific filterRules() only apply allowed keys
       library: library_title_id (school library_titles), loan_status, date_from/date_to
       staff_attendance: staff_id (school staff), staff_attendance_status, date_from/date_to
       staff_leave: staff_id, leave_type, leave_status, date_from/date_to (overlap)
       date_to >= date_from when date_from is filled; disallowed keys dropped
  -> normalizeFilters() keeps library_title_id/staff_id as integers
  -> filterOptions() loads school-scoped libraryTitles and staff
report rows (preview/CSV/XLSX/PDF/HTML/snapshot/scheduled delivery reuse existing paths)
  -> library: school-scoped loans + same-school student and copy/title
       columns: Student number, Student, Title, Barcode, Borrowed, Due, Returned, Status,
                Fine, Renewals, Accrued fine days
       filters: copy.library_title_id, loan status, borrowed_at date range
  -> staff_attendance: school-scoped records + same-school staff
       columns: Date, Employee number, Staff, Department, Position, Status, Remarks
       filters: staff_id, status, date range
  -> staff_leave: school-scoped records + same-school staff/approver
       columns: Employee number, Staff, Department, Leave type, Start date, End date, Days,
                Status, Reason, Approved by
       filters: staff_id, type, status, end_date >= date_from and start_date <= date_to
```

- No migration, route, permission, role, schedule, dependency, config/env key, JS/CSS asset
  or API v1/OpenAPI/SDK change (still 410 routes / 55 operations, 36 migrations = 33
  application + 3 framework, 99 tables, 84 models, 38 factories, 158 Blade views, 81
  controllers, 89 permissions, 17 roles, 10 schedules). `CustomReportBuilderTest` 7/488
  (new 1/118), full suite 421/13520 across 73 classes; `pint`, `view:cache`/`view:clear` and
  `git diff --check` clean; pass 72 CI run `52954576878` on commit `f6b9908` (code commit
  `88048bb`) passed all four jobs including MariaDB 10.11; manual
  spreadsheet/PDF/HTML review and live SMTP/off-site/queue-worker verification remain
  outstanding (K-67/K-68).

## 8. Finance architecture

- Invoices are created manually, generated from fee structures, or automatically for the LMS
  access fee (`LmsAccessService::ensureFeeInvoice`, default 500 ETB). Physical library late
  returns and lost-copy overdue days create unpaid `library_fine` invoices (`LIB-` prefix)
  via `FinanceService::nextInvoiceNumber`; they remain subject to the same manual finance
  verification and are never auto-paid. Lost-copy closure charges only overdue days (no
  replacement fee).
- Payments are always created `pending`. Web and API finance controllers delegate
  verification/rejection to `FinanceService` (`finance.verify`), which assigns a receipt
  number and calls `Invoice::recalculate()`.
- `Invoice::recalculate()` sums only verified payments, derives `amount_paid`, `balance` and
  status (`unpaid|partial|paid|cancelled`). Pending/rejected payments never affect balances.
- Students and guardians submit payment references through portal routes
  (`PortalPaymentRequest` + ownership checks) or the REST API portal endpoints; verification
  remains a staff action. Portal invoice pages show the school gateway state/mode (or the
  unconfigured reason) and expose an initiation form (`PortalOnlinePaymentRequest`) posting
  to `portal.student.invoices.initiate` / `portal.parent.invoices.initiate`.
- Online initiation (`PaymentService::initiateOnlinePayment` via `PaymentManager`) creates
  only a pending payment using a live `HttpPaymentGateway` (configured `base_url` +
  `initiate_path`, bearer `api_key`, `merchant_id`, `short_code`) or `SandboxPaymentGateway`
  (`sandbox_initiated`, `SBX-...`, no network). Both portal web routes and API portal
  endpoints support it; the web flow redirects back with the gateway message and an optional
  provider redirect link, and sandbox is fully local.
- Callbacks (`PaymentWebhookService`) persist raw rows in `payment_webhooks`, verify HMAC
  signatures, dedupe on `(provider, provider_transaction_id)`, and either match a pending
  payment (audit `finance.webhook_matched_pending_verification`, status stays pending) or
  quarantine (`processed=false`, HTTP 202, audit `finance.webhook_quarantined`). They never
  verify or reject a payment.
- `payments:reconcile` queries provider state for stale pending transactions and flags
  findings for finance review only.
- Provider-specific live wire formats (Telebirr/CBE Birr/eBirr) remain pending official
  authorization documents; endpoints are stored in `integrations.config`, not hard-coded.

## 9. M&E analytics

- `AnalyticsSummaryService` computes enrolment by grade/gender, monthly attendance rate,
  published subject averages, finance by category, LMS activity, at-risk students and
  indicators; nothing is hard-coded. Passes 40-44 cache the web dashboard summary, the
  `/api/v1/analytics/overview` payload and the reports index summary per school and academic
  year
  (`analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`,
  `analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
  and `reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`,
  or `.year.none.version.{generation}`) with `computed_at` freshness metadata (`cached` and
  `generated_at` in the API) and `ANALYTICS_CACHE_TTL` seconds (default 300; `0` disables
  caching).
- Pass 41 adds `AnalyticsCacheInvalidator` (registered in `AppServiceProvider::boot()`),
  listening to `saved`/`deleted` on the analytics-relevant models (pass 42 adds `Course`, 18
  models) and bumping the per-school generation in
  `analytics.summary.version.school.{schoolId}` (UUID via `Cache::forever`); normal Eloquent
  writes therefore make the next request recompute live while other schools keep their
  cache, old-generation entries expire by TTL and invalidation is skipped when
  `ANALYTICS_CACHE_TTL=0`. Raw SQL/query-builder bulk writes bypass model events and can lag
  until TTL/Refresh.
- `AnalyticsController@index` consumes the summary service and renders the computed time,
  cached/live/disabled/unavailable state, a TTL lag warning and **Refresh now**
  (`?refresh=1`, preserving `academic_year_id`, shown only when TTL > 0 and the cache store is
  healthy); cache `get`/`put`/`forget` exceptions fall back to live computation with a
  visible notice and invalidation failures are ignored. `Api\AnalyticsController@overview`
  delegates to `AnalyticsSummaryService::overview()`, accepts optional `?refresh=1`, keeps
  existing payload keys and adds `data.cached` (`data.generated_at` = payload `computed_at`);
  cache failures fall back live. Pass 42 `AnalyticsCachingTest` forces cache-store
  `get`/`put`/`forget`/`forever` failures for web/API fallback and ignored invalidation
  writes. Pass 44 adds `AnalyticsSummaryService::reportSummary()`/`reportCacheKey()` and
  `ReportController@index` consumes the cached summary; the reports index shows computed
  time, cached/live/disabled/unavailable freshness, a TTL lag warning and **Refresh now**
  (`?refresh=1`, preserving `academic_year_id`), falls back live with a "Reports cache
  unavailable" notice and keeps CSV exports streaming live/uncached (K-63 narrowed; F-41
  partial). The controller keeps regression training (`AnalyticsController@train`).
- `RegressionService` builds a dataset only from students with published marks and
  attendance records, fits OLS via normal equations and Gaussian elimination, refuses
  singular matrices and fewer than 8 rows, then stores `predictive_models` and
  `predictions`.
- Platform reports aggregate across schools for platform roles.
- Pass 62 adds `IndicatorDefinition` (built-in 18-metric catalogue with school overrides/custom
  definitions merged via `effectiveForSchool()`, fixed computed `metric_key` mapping, no
  arbitrary formula execution) and `MonitoringEvaluationService` (observed evaluation by
  school/year/term/grade/section/subject with honest unavailable reasons, registration trend,
  threshold statuses, academic-year-scoped retention/dropout proxy and unweighted mean school
  performance); `MonitoringEvaluationController` serves the school M&E dashboard
  (`/analytics/monitoring`) and platform M&E overview (`/platform/reports/monitoring`), and
  `IndicatorDefinitionController` serves tenant-scoped definitions CRUD/restore with audits.
  Definitions and dashboard are additive; existing analytics caching/comparison behaviour is
  unchanged (`ComparativeAnalysisService` gains a backward-compatible `matched` key).

## 10. Front end

- Blade layouts (`layouts/app`, auth/public standalone layouts, error layout) with a
  role-aware sidebar.
- Bootstrap 5.3.3, Bootstrap Icons and Chart.js 4.4.4 are served from `public/vendor`;
  application styles live in `public/assets/app.css` and delegated UI behavior (confirmation
  prompts, auto-submit selects, print buttons, mark-all, sidebar toggle, refund form action,
  public verify redirect) lives in `public/assets/app.js` loaded by every HTML layout. Blade
  views emit matching `data-*` attributes instead of inline event handlers; inline script
  blocks carry the request nonce (`nonce="@cspNonce"`). Pass 53 adds locally vendored
  `public/vendor/h5p-standalone` 3.8.2 plus `h5p-player.js`, `h5p-bridge.js`,
  `h5p-runtime.css`, `scorm-api.js` and `lms-package-player.js` for sandboxed package playback.
  Pass 55 adds the zero-dependency browser SDK `public/assets/iems-api-client.js` (`IemsApi`
  1.0.0, 55 OpenAPI operations after pass 63) and the PWA static shell: `partials/pwa.blade.php`
  manifest/theme/apple-touch metadata in all 7 HTML layouts, manifest-relative service-worker
  registration in `app.js`, `public/manifest.webmanifest`, 192/512/maskable/apple-touch PNG
  icons under `public/assets/pwa/`, accessible script-free `public/offline.html` and
  `public/sw.js` (static `assets/`/`vendor/` cache only, network-first navigation fallback to
  the offline page, never caches `/api/` responses or authenticated HTML; requires
  HTTPS/localhost). Pass 63 adds `public/assets/attendance-offline.js` loaded on the mark
  page: it queues one register per school+user in `localStorage`
  (`iems.attendance.queue.v1.<school>-<user>`), intercepts submits, queues when offline or on
  network/5xx/auth failure, flushes on `online`/page load to `/attendance/sync`, updates
  hidden `base_revision`/`base_session_id` after sync, redirects to the session page after an
  immediate online save, retains conflict/failed entries with explicit discard, and is
  disabled on locked registers. Pass 64 enhances tables in existing `public/assets/app.js`
  and `app.css`: `.table-responsive` tables without `data-no-mobile-table` and with at least
  two first-row `thead` labels get `iems-mobile-table` and cell `data-label` attributes
  (`tfoot`/empty-colspan handling, single-cell `colspan` rows marked `iems-mobile-empty`, row
  lookup scoped to each table for nested tables); `syncScrollableRegions()` adds
  `tabindex="0"`/`role="region"`/derived `aria-label` only to horizontally overflowing
  wrappers and removes them when overflow ends. CSS stacks rows as cards below 768 px,
  visually hides `thead` for assistive technology, handles `tfoot`/empty rows/controls and
  keeps touch scrolling, thin scrollbar and `:focus-visible` outline for non-JS/opted-out
  tables; `academic/index` and `results/student` tables were wrapped and `timetable/index`
  opts out with `data-no-mobile-table`. Pass 65 adds the reusable server-rendered
  `<x-empty-state>` illustration component (`resources/views/components/empty-state.blade.php`
  plus `resources/views/partials/empty-illustration.blade.php`, 10 decorative variants, wrapper
  `aria-hidden="true"`, SVG `role="presentation"`/`focusable="false"`/`aria-hidden="true"`, no
  inline styles) used by all 122 former legacy empty-state blocks across 90 Blade views, and
  the permission-filtered 7-step school onboarding checklist card via
  `SchoolOnboardingService`/`DashboardController::school()` on `dashboard/school` (accessible
  progress bar, completion markers and safe action links, hidden when no accessible incomplete
  steps remain). There is still no general offline authenticated data store, push notification
  flow or native wrapper, and real browser offline/PWA/service-worker behavior, real-device
  mobile-table visual/keyboard/screen-reader verification plus empty-state/onboarding
  checklist visual/keyboard/assistive-technology verification require manual checks.
- No Vite/npm pipeline is required at runtime; `public/build` is absent by design.
- Flash partial renders success/warning/error messages with `role="status"`/`role="alert"` and
  `aria-atomic="true"`; pagination uses Bootstrap 5.
- Accessibility baseline (passes 23–25): every HTML layout starts with a skip-to-content
  link and focusable `<main id="main-content" tabindex="-1">`; app sidebar/public nav
  landmarks are labelled; active sidebar links carry `aria-current="page"`;
  account/notification/toggle controls have accessible names; the mobile sidebar toggle keeps
  `aria-expanded` synced via `app.js` and the open sidebar is a modal dialog
  (`role="dialog"`/`aria-modal="true"`) with focus moved inside, Tab/Shift+Tab trapped and
  focus restored to the toggle on Escape/toggle/overlay close; decorative icons are
  `aria-hidden="true"`; all table headers use `scope="col"`; icon-only controls have
  accessible names; public verification input, all GET filter/search and non-GET form
  controls are labelled (pass 25 covered 87 GET and 439 non-GET; `AccessibilityTest` guards
  >80 and >400, with pass 53 adding labelled exam paper/Aiken and package controls and pass 55 labelling
  all 21 modal `.btn-close` buttons plus PDF template contrast/print/semantic-table checks);
  analytics/attendance canvases expose `role="img"`,
  names and `aria-describedby` data tables; focus-visible/skip-link/reduced-motion styles live
  in `app.css`. Pass 45 darkens low-contrast custom CSS colors (`--iems-accent` `#2563d9`,
  `--iems-muted` `#566375`, `.nav-section` `#8fa5ba`, `.stat-icon.green` `#117a46`,
  `.stat-icon.amber`/`.badge-soft.amber` `#8a5708`, `.form-control`/`.form-select` border
  `#7f8da0`) to WCAG AA thresholds with automated contrast regression tests. Pass 64 mobile
  tables copy header labels to cells, stack rows as cards under 768 px, visually hide
  `thead` while keeping assistive-technology semantics, handle `tfoot`/empty rows/controls,
  and expose overflowing `.table-responsive` wrappers as focusable labelled scroll regions
  with `:focus-visible` outlines; real-device visual/keyboard/screen-reader verification of
  those table patterns remains manual. Pass 65 empty-state illustrations are decorative and
  hidden from assistive technology (`aria-hidden="true"` wrapper/SVG, `focusable="false"`, no
  inline styles); the onboarding checklist uses an accessible labelled progress bar
  (`role="progressbar"`, `aria-label="School setup progress"`, `aria-valuenow`/min/max),
  hidden decorative icons, visually hidden complete labels and action links with visually
  hidden step names. Pass 66 bulk-action toolbars expose labelled selection checkboxes
  (including disabled paid/cancelled invoice rows), live selection/status regions and
  keyboard-operable action/submit controls, hiding bulk controls on published/locked registers.
  Real-device visual/keyboard/assistive-technology verification of those empty-state,
  checklist and bulk-action surfaces remains manual. Remaining
  manual WCAG/contrast/colour-blind/screen-reader audit, Bootstrap component states outside
  `app.css` and PDF visual/accessibility limits are recorded as K-61/K-40.
- PDFs are rendered with dompdf from Blade templates (report cards, transcripts,
  certificates, receipts, library labels). Pass 55 updates report card, transcript, receipt
  and library label templates with `lang="en"`, titles, `@page` print margins, page-break
  protection, repeating `thead` headers, scoped column/row headers and WCAG AA contrast
  colors (`#475569`/`#2563d9`); rendered visual/print/tagged-PDF accessibility remains manual
  (K-40). Pass 68 adds queued report-card/transcript PDF exports through
  `PdfExportService`/`GeneratePdfExportJob` into private `local` storage with a server-rendered
  PDF downloads panel (`partials/pdf-exports`) on staff results, parent results and analytics
  student dashboard; finance receipts, library labels and attendance report PDFs remain
  synchronous. Pass 69 adds synchronous transcript-preparation roster exports from the
  Results index filters (`GET /results/roster/export`, `format=xlsx|pdf` default `xlsx`) with
  a dependency-free `ZipArchive` XLSX workbook and a landscape roster PDF template; manual
  Excel/LibreOffice visual review of generated workbooks remains outstanding (K-66). Pass 70
  adds synchronous live XLSX/PDF/HTML formats on the existing custom report export route
  (`format=csv|xlsx|pdf|html`, CSV default, unknown 404), reusing `XlsxWriterService` and the
  print-friendly `reports/custom/pdf/export.blade.php` template shared by DomPDF and
  standalone HTML attachments; snapshots and scheduled delivery remained CSV-only in pass 70
  (manual Excel/LibreOffice/PDF/HTML review remains K-67). Pass 71 makes per-definition
  snapshot and scheduled-delivery formats configurable (`report_definitions.snapshot_format`,
  CSV default, XLSX/PDF/HTML selectable) with format-aware snapshot storage/download/audits
  and email/off-site attachments (`Format: {label}` body, format-specific extension/MIME,
  `.sha256` sidecar) plus format-change invalidation, and manual spreadsheet/PDF/HTML review
  and live SMTP/off-site/queue-worker verification remain outstanding (K-68).

## 11. Error handling and operations

- Custom error views for 403, 404, 419, 429, 500, 503.
- JSON rendering is selected automatically for `api/*` or JSON-aware requests. API errors
  return JSON `{message, errors?}`; `/api/v1/health` reports database connectivity.
- `GET /api/v1/openapi.json` (pass 54, `api.v1.openapi`, `throttle:api`, no auth/tenant) is
  built by `OpenApiSpecification` from registered `api.v1.*` routes and served by
  `Api\OpenApiController@show` with normal security/CSP headers; adding an `api.v1.*`
  route requires operation metadata or the builder throws `LogicException` (tested by
  `OpenApiSpecificationTest`).
- Pass 55 browser SDK/PWA assets are additive static files: `iems-api-client.js` mirrors
  `/api/v1` operations client-side and the service worker bypasses `/api/`, non-GET and
  cross-origin requests; the existing `manifest-src 'self'`/`worker-src 'self'` CSP already
  permits the manifest and worker.
- `/up` framework health endpoint is enabled; the full health check is `/api/v1/health`.
- `QUEUE_CONNECTION=database` is required for queued SMS, email and pass 68 report-card/
  transcript PDF export jobs; without a running worker queued PDF exports stay `queued`.
  `SESSION_DRIVER=database` is configured locally. Tests use sync queue and array session
  (and `Queue::fake()` where job dispatch is asserted).
- Logging uses the stack/single channel by default.
- CI: `.github/workflows/ci.yml` runs four PHP 8.3 jobs - tests on SQLite, pass 46
  `database` on MariaDB 10.11 (`mariadb:10.11` service with `healthcheck.sh --connect
  --innodb_initialized`, `pdo_mysql`/`mysqli`, `migrate:fresh --seed --force`,
  `migrate:status` and the full `php artisan test --compact` suite), Pint lint (`--test`),
  and static checks (Composer validation, `php -l`, route/view cache compile) - on GitHub for
  the `astawus/astu` repository; latest verified run `51639304688` passed all four jobs
  (feature pass 55, tests 331/9994 on SQLite and 331/9994 on MariaDB, commit `df8ffa4`;
  previous feature pass 54 run `51546954713`, tests 320/9691, commit `dc6f0ca`; previous
  feature pass 53 run `51539318724`, tests 315/7901, commit `42e43ee`; previous
  maintenance pass 52 run `51397849239`, tests 299/7145, commit `cba2ed3`; previous
  pass 51 run `51335504811`, tests 299/7128, commit `b97744a`; previous pass
  50 run `51234301313`, tests 295/6953, commit `87d17e4`; previous pass
  49 run `51227228758`, tests 292/6818, commit `c33c0c1`; previous pass 48 run
  `51122509553`, tests 288/6566, commit `d5190b8`; previous pass 47 run
  `51117215885`, tests 284/6437, commit `167d3a3`; previous pass 46 run
  `51110008801`, tests 280/6322, commit `050d9db`; previous pass 45 run
  `51105047369`, tests 280/6322, commit `11f369d`; previous pass 44 run
  `51099384695`, tests 278/6179, commit `62d32b9`; previous pass 43 run
  `51047911646`, tests 275/6132, commit `f31c325`; previous pass 42 run
  `51006331792`, tests 271/6091, commit `88ea23a`; previous pass 41 run `51000417134`,
  tests 268/6039, commit `6c08d9e`; previous pass 40 run
  `50970079785`, tests 267/6022, commit `2fb729f`; previous pass 39 run `50873345536`,
  tests 263/5985, commit `419b686`; previous pass 38 run `50868129766`,
  tests 258/5883, commit `3970c8d`; previous pass 37 run `50715632889`,
  tests 256/5794, commit `46cdf46`; previous pass 36 run `50712169627`,
  tests 254/5618, commit `f059ec4`; previous pass 35 run `50658525786`,
  tests 251/5521, commit `3f2fbd6`; previous pass 34 run `50650219102`,
  tests 248/5510, commit `f881fd9`; previous pass 33 run `50648276792`,
  tests 246/5479, commit `45e8445`; previous pass 32 run `50603673797`,
  tests 243/5448, commit `cad488c`; previous pass 31 run `50601597981`,
  tests 239/5381, commit `8538545`; feature commit `0692b35`; previous pass 30 run
  `50599589835`, tests 237/5347, commit `e6ec4bb`; previous pass 29 run
  `50597947869`, tests 235/5291, commit `b17801a`; previous pass 28 run
  `50528731122`, tests 230/5224, commit `2e67039`; previous pass 27 run `50525991296`,
  tests 221/5157, commit `465c687`; previous pass 26 run `50514210327`, tests 220/5139;
  previous pass 19 run `50386256365` passed all three jobs with tests 189/3356, commit
  `e628589`; previous pass 18 run `50372023461` and docs run `50372463780` passed with tests
  184/3269; pass 17 run `50224255588` passed with tests 178/3182; K-44 closed). Post-pass 19 dashboard routing fix: `User::dashboardRoute()`
  now matches routes `platform.dashboard`/`school.dashboard`/`teacher.dashboard`/
  `student.dashboard`/`parent.dashboard` (regression test `DashboardRoutingTest` 5/55;
  suite 194/3411 across 41 classes). Fix commit `816adb1`; CI run `50389841652` passed
  all three jobs (`tests` 194/3411, `lint`, `static`). Pass 20 made database dumps encrypted
  by default with `backup:decrypt` recovery (`DatabaseBackupTest` 8/93, `FilesBackupTest`
  3/69; suite 198/3492 across 41 classes; no route/permission/schema changes; K-60). Commit
  `a653a02`; GitHub Actions CI run `50440431297` passed all three jobs (`tests` 198/3492,
  `lint`, `static`). Pass 21 switched new backups to authenticated `IEMSENC2` AES-256-GCM
  frames while keeping legacy `IEMSENC1` readable (`DatabaseBackupTest` 9/102,
  `FilesBackupTest` 3/69; suite 199/3501 across 41 classes; no route/permission/schema
  changes; K-60 narrowed to legacy integrity, key loss, manual restore and DB off-site). Commit
  `8865489`; GitHub Actions CI run `50441764310` passed all three jobs (`tests` 199/3501,
  `lint`, `static`). Pass 22 moved inline styles in CSP-covered Blade views to
  `public/assets/app.css` and switched CSP to `style-src 'self'` (no `'unsafe-inline'`);
  progress bars use quantized 5% classes; `SecurityHeadersTest` 7/329; suite 201/3743 across
  41 classes; no route/permission/schema changes; K-59 narrowed. Commit `5744c0e`; GitHub
  Actions CI run `50444043883` passed all three jobs (`tests` 201/3743, `lint`, `static`).
  Pass 23 hardened accessibility/keyboard navigation (`AccessibilityTest` 7/359; skip
  links/focusable main, labelled landmarks, active nav `aria-current`, sidebar ARIA/Escape
  handling, hidden decorative icons, scoped table headers, accessible icon-only control,
  labelled verify input, live-region flash/alert roles, focus/skip-link/reduced-motion CSS;
  suite 208/4102 across 42 classes; no route/permission/schema changes; K-61 recorded).
  Commit `b4a4993`; GitHub Actions CI run `50446205929` passed all three jobs (`tests`
  208/4102, `lint`, `static`). Pass 24 followed up accessibility (explicit labels on all 87
  GET filter controls across 40 views, chart `role="img"` names/data tables, mobile sidebar
  dialog semantics/Tab focus trap/focus restoration; `AccessibilityTest` 10/503; suite
  211/4246 across 42 classes; no route/permission/schema changes; K-61 narrowed). Commit
  `18ee075`; GitHub Actions CI run `50502133691` passed all three jobs (`tests` 211/4246,
  `lint`, `static`). Pass 25 labelled 439 non-GET form controls across 45 views (static Blade
  tag scanner and rendered non-GET form checks; `AccessibilityTest` 12/1346; suite 213/5089
  across 42 classes; no route/permission/schema changes; K-61 narrowed). Commit `516507f`;
  GitHub Actions CI run `50504858075` passed all three jobs (`tests` 213/5089, `lint`,
  `static`). Pass 26 hardened query efficiency and report exports (grouped result/attendance
  aggregates with tenant scoping; batched analytics risk and promotion review/bulk approval
  with eager loading; guardian relation reuse; streamed 500-row lazy CSV exports;
  `QueryEfficiencyTest` 4/25, `ExamResultsTest` 4/41, `PromotionTest` 4/28; suite 220/5139
  across 43 classes; no route/permission/schema changes; F-44 partial). Commit `eaae8c4`;
  GitHub Actions CI run `50514210327` passed all three jobs (`tests` 220/5139, `lint`,
  `static`). Pass 27 added nine composite query-path indexes on enrolments, exams, marks,
  attendance, invoices, payments and audit logs, dropped redundant FK-leading single-column
  indexes on MariaDB and made rollback re-create a supporting FK index; `QueryIndexCoverageTest`
  1/18 asserts index names/column order; suite 221/5157 across 44 classes; 22 migrations
  (19 application + 3 framework) and 91 tables unchanged; no route/permission/role changes;
  F-44 partial. Commit `465c687`; GitHub Actions CI run `50525991296` passed all three jobs
  (`tests` 221/5157, `lint`, `static`). Pass 28 added credential/session lifecycle revocation
  (`CredentialRevocationService`; admin password/2FA resets, suspension and profile password
  changes revoke stored sessions/tokens/remember token; own 2FA disable revokes API tokens;
  self-suspension via update refused; forced-password logout allowed); `CredentialRevocationTest`
  9/67; suite 230/5224 across 45 classes; no route/permission/role/schema/view changes;
  K-56 updated. Commit `2e67039`; GitHub Actions CI run `50528731122` passed all three jobs
  (`tests` 230/5224, `lint`, `static`). Pass 29 added two-factor recovery-code regeneration
  (`TwoFactorService::regenerateRecoveryCodes()`; `POST /profile/two-factor/recovery-codes`
  requiring current password plus valid TOTP/remaining recovery code, 5 failed attempts/60 s
  per user+IP throttle, old-code invalidation, new-codes flash, TOTP secret preserved and
  audit actions; profile form available to privileged enabled accounts); `TwoFactorAuthenticationTest`
  expanded to 19/326; suite 235/5291 across 45 classes; 1 new web route (329 routes: 280 web
  + 47 API v1 + 2 callbacks); no permission/role/schema/dependency changes; K-56 narrowed to
  WebAuthn/push factors and optional 2FA for non-privileged users. Commit `b17801a`;
  GitHub Actions CI run `50597947869` passed all three jobs (`tests` 235/5291, `lint`,
  `static`). Pass 30 added audit CSV export row caps and cursor paging (`config/audit.php`
  `export_max_rows` from `AUDIT_EXPORT_MAX_ROWS` default 10000/floor 1; validated `limit`
  and `after_id`; `X-IEMS-Export-Limit`/`X-IEMS-Export-Truncated`/`X-IEMS-Export-Next-After-Id`
  headers; audit values `limit`/`after_id`/`truncated`/`next_after_id`; audit screen cap
  note); `AuditLogExportAndRetentionTest` expanded from 6/61 to 8/117; suite 237/5347 across
  45 classes; no route/permission/role/schema/dependency changes; K-57 narrowed to
  prefix-based formula neutralisation, scheduler-dependent destructive pruning and
  backup-dependent recovery. Commit `e6ec4bb`; GitHub Actions CI run
  `50599589835` passed all three jobs (`tests` 237/5347, `lint`, `static`). Pass 31 added
  ZIP/Office archive entry scanning (`UploadScanner` detects ZIP magic, opens containers
  fail-closed, enforces `uploads.limits.max_archive_entries` default 1000 and
  `max_archive_uncompressed_kb` default 102400 against declared and streamed sizes, rejects
  encrypted/nested entries, unsafe paths and blocked script/executable entry names, and
  scans decompressed entries in 64 KB chunks for EICAR/script tags); `FileUploadSafetyTest`
  expanded from 6/87 to 8/121 with deflated compressed-entry tests; suite 239/5381 across 45
  classes; no route/permission/role/schema/view/dependency changes; K-58 narrowed to no
  bundled antivirus engine, heuristic detection, legacy OLE-sharing formats, public logos
  and optional external scanning. Feature commit `0692b35`, compressed-entry test commit
  `8538545`; GitHub Actions CI run `50601597981` passed all three jobs (`tests` 239/5381,
  `lint`, `static`). Pass 32 added CSP violation report collection (`SecurityHeaders` emits
  `report-uri`/`report-to` and `Reporting-Endpoints`; unauthenticated but throttled
  `POST /security/csp-report` outside web/API middleware, 60 reports/min/IP, accepts legacy
  and Reporting API payloads, rejects unsupported/malformed/oversized/excessive bodies,
  sanitises fields and logs `csp.violation` to the daily `csp` channel with no DB/audit
  writes; settings in `config/security.php`); `SecurityHeadersTest` expanded from 7/329 to
  11/396; suite 243/5448 across 45 classes; 1 new route (330 routes: 280 web + 47 API v1 + 2
  callbacks + 1 CSP report); no permission/role/migration/table/view/dependency changes;
  K-59 narrowed to no report-only rollout, HTTPS-dependent HSTS and CSP not replacing output
  escaping. Commit `cad488c`; GitHub Actions CI run `50603673797` passed all three jobs
  (`tests` 243/5448, `lint`, `static`). Pass 33 extends off-site upload to `db:backup`
  through a shared `BackupOffsiteUploader` (`BACKUP_OFFSITE_DATABASE_PATH` default
  `backups/database`, `--no-offsite` skips, `system.backup_uploaded`/`system.backup_offsite_failed`
  audits, local backup retained on failure); `DatabaseBackupTest` expanded from 9/102 to
  12/133, `FilesBackupTest` 3/69; suite 246/5479 across 45 classes; no
  route/permission/role/migration/table/view/dependency changes. Commit `45e8445`; GitHub
  Actions CI run `50648276792` passed all three jobs (`tests` 246/5479, `lint`, `static`).
  Pass 34 added `security.csp.report_only` (`CSP_REPORT_ONLY`, emitting
  `Content-Security-Policy-Report-Only` on app and error responses while keeping
  `Reporting-Endpoints`) and `config/trustedproxy.php` (`TRUSTED_PROXIES`) so Laravel's
  global `TrustProxies` trusts forwarded HTTPS only from configured proxies (emitting HSTS)
  and ignores untrusted spoofing; `SecurityHeadersTest` expanded from 11/396 to
  13/427; suite 248/5510 across 45 classes; no route/permission/role/migration/table/view/
  dependency changes. Commit `f881fd9`; GitHub Actions CI run `50650219102` passed all
  three jobs (`tests` 248/5510, `lint`, `static`). Pass 35 made API tokens expire by default
  (`SANCTUM_TOKEN_EXPIRATION`, 43200 minutes = 30 days; login issues `api`-ability tokens
  with explicit `expires_at` returned in the login JSON), registered Sanctum
  `CheckAbilities` as the `abilities` middleware alias and applied `abilities:api` to the
  authenticated API group (wrong ability 403, expired token 401), and scheduled
  `sanctum:prune-expired --hours=24` daily at 02:30; `ApiV1Test` expanded from 13/150 to
  16/161; suite 251/5521 across 45 classes; no route/permission/role/migration/table/view/
  dependency changes. Commit `3f2fbd6`; GitHub Actions CI run `50658525786` passed all
  three jobs (`tests` 251/5521, `lint`, `static`). Pass 36 added physical-library renewals,
  copy status lifecycle and PDF label sheets (K-55 narrowed): migration
  `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables` adds
  `library_titles.max_renews` (default 2) and `library_loans.renewal_count`,
  `last_renewed_at`, `lost_at`, `lost_by` (verified on SQLite fresh/rollback/re-apply;
  local MariaDB was not running); `LibraryService::renewLoan()` renews active non-overdue
  loans within the limit, extending `due_date` by `loan_days`; `updateCopyStatus()` handles
  `available|lost|damaged|withdrawn` transitions, requires returns before damaged/withdrawn
  and closes an on-loan copy marked lost as `status=lost` with an overdue-only unpaid
  `library_fine` (no replacement fee; lost copies restorable to `available`); new web routes
  `POST /library/loans/{loan}/renew`, `POST /library/copies/{copy}/status` and
  `GET /library/labels` (DomPDF A4 Code 128B + QR labels for all copies or one `title_id`).
  `LibraryCatalogueAndLendingTest` expanded from 3/169 to 6/262; `AccessibilityTest`
  12/1352; suite 254/5618 across 45 classes; 3 new web routes (333 routes: 283 web + 47 API
  v1 + 2 callbacks + 1 CSP report); 23 migrations (20 application + 3 framework), 91 tables;
  86 permissions; 17 roles; no dependency changes. Commit `f059ec4`; GitHub Actions CI run
  `50712169627` passed all three jobs (`tests` 254/5618, `lint`, `static`). Pass 37 added
  read-only library API v1 endpoints (`GET /api/v1/library/titles`, `/titles/{title}` under
  `lms.view` with `q`/`category`/`available_only`/pagination/counts; `/loans`, `/loans/{loan}`
  under `library.loans.manage` with `status`/`student_id`/`overdue`/`q`, computed overdue/
  estimated-fine/renew fields and a read-only linked fine invoice) using
  `LibraryTitleResource`/`LibraryCopyResource`/`LibraryLoanResource`, plus portal
  `GET /api/v1/portal/student/library-loans` and
  `GET /api/v1/portal/parent/children/{student}/library-loans` (ownership/linked-child
  checks, validated `status`, active/overdue/estimated-fine summary, pagination 20/100).
  `LibraryCatalogueAndLendingTest` expanded from 6/262 to 8/438; suite 256/5794 across 45
  classes; 6 new API v1 routes (339 routes: 283 web + 53 API v1 + 2 callbacks + 1 CSP
  report); 23 migrations (20 application + 3 framework), 91 tables, 86 permissions, 17 roles;
  no migration/table/permission/role/view/dependency changes. Commit `46cdf46`; GitHub
  Actions CI run `50715632889` passed all three jobs (`tests` 256/5794, `lint`, `static`).
  Pass 38 added library replacement fees and daily overdue accrual (K-55 narrowed):
  migration `2026_12_21_180700_add_replacement_fee_and_daily_accrual_to_library_tables`
  adds `library_titles.replacement_fee` (default 0), `library_titles.accrue_fines_daily`
  (default false) and `library_loans.accrued_fine_days` (default 0), verified on SQLite
  fresh/rollback/re-apply (local MariaDB was not running); `LibraryService::syncFineInvoice()`
  reuses one unpaid/partial `library_fine` invoice per loan, recalculating from verified
  payments only and adding `replacement_fee` when an on-loan copy is marked lost; new
  `AccrueLibraryFinesCommand` (`library:accrue-fines --school= --dry-run`, scheduled daily
  02:00) updates the same invoice and audits `library.fine_accrued`; title/loan API resources
  expose the new fields; `LibraryCatalogueAndLendingTest` expanded from 8/438 to 10/525;
  suite 258/5883 across 45 classes; 339 routes unchanged; 24 migrations (21 application + 3
  framework), 91 tables, 86 permissions, 17 roles; no routes/permissions/roles/tables/view
  changes beyond the new settings; no dependency changes. Commit `3970c8d`; GitHub Actions
  CI run `50868129766` passed all three jobs (`tests` 258/5883, `lint`, `static`).
  Pass 39 added platform queue health monitoring and failed-job retry/forget controls
  (F-41/F-44/F-45 partial; K-62): new `Services\Queue\QueueHealthService` reads
  `queue.default`/`queue.failed.driver` and reports database `jobs` pending/reserved/delayed
  counts plus oldest waiting timestamp, and for `database-uuids` failed count/latest failure
  plus the 50 most recent failed jobs with only sanitised/180-character first exception lines
  (no payloads/traces); other queue/failed drivers show honest warnings/`n/a`. New
  `Platform\QueueController` and Platform > Queue health view (`platform.queue.manage`,
  granted to `super_admin`/`multi_school_admin` only; sidebar link) expose `GET
  /platform/queue`, `POST /platform/queue/{uuid}/retry` (requeue stored payload on its
  configured connection/queue with attempts reset and expired `retryUntil` cleared; invalid
  JSON/unknown/`sync`/push failures leave the failed row intact; a worker is still required)
  and `POST /platform/queue/{uuid}/forget` (delete failed record only); unknown UUID 404;
  audits `system.queue_job_retried`/`system.queue_job_forgotten`. New `QueueMonitoringTest`
  5/97; suite 263/5985 across 46 classes; 3 new web routes (342 routes: 286 web + 53 API v1
  + 2 callbacks + 1 CSP report); 24 migrations (21 application + 3 framework), 91 tables
  unchanged; 87 permissions; 17 roles; no dependency changes. Commit `419b686`; GitHub
  Actions CI run `50873345536` passed all three jobs (`tests` 263/5985, `lint`, `static`).
  Pass 40 added analytics dashboard aggregate caching with explicit freshness and refresh
  (F-41 partial; K-63): new `Services\Analytics\AnalyticsSummaryService` moves dashboard
  aggregation out of `AnalyticsController` and caches per school/academic year
  (`CACHE_VERSION = 'v1'`,
  `analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}` or
  `.year.none`) with `computed_at` metadata; new `config/analytics.php` reads
  `ANALYTICS_CACHE_TTL` (seconds, default 300; `0` disables caching) and `.env.example` adds
  a commented optional entry. `AnalyticsController@index` passes computed-at/cached/TTL/
  cache-failed state; the web-only `/analytics` view shows computed time, cached/live/
  disabled/unavailable freshness, a TTL lag warning, array-based finance/risk rows and
  **Refresh now** (`?refresh=1`, preserving `academic_year_id`) only when caching is enabled
  and healthy; cache `get`/`put`/`forget` exceptions fall back to live computation with a
  visible notice. New `AnalyticsCachingTest` 4/37; `QueryEfficiencyTest` 4/25 now requests
  `refresh=1` for live query-count assertions; suite 267/6022 across 47 classes; 342 routes,
  24 migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles
  unchanged; no dependency changes; only new config/env key is `ANALYTICS_CACHE_TTL`.
  `/api/v1/analytics/overview` and reports stay uncached; TTL lag/no event invalidation,
  uncached API/report surfaces and untested cache-failure fallback remain K-63. Commit
  `2fb729f`; GitHub Actions CI run `50970079785` passed all three jobs (`tests` 267/6022,
  `lint`, `static`). Pass 41 added event-driven analytics dashboard cache invalidation
  (F-41 partial; K-63 narrowed): new `Services\Analytics\AnalyticsCacheInvalidator`
  (registered in `AppServiceProvider::boot()`) listens to `saved`/`deleted` on the 17
  analytics-relevant models and bumps the per-school cache generation in
  `analytics.summary.version.school.{schoolId}` (UUID via `Cache::forever` when caching is
  enabled); cache keys include the generation
  (`analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`,
  or `.year.none.version.{generation}`), so normal Eloquent writes recompute on the next
  request while other schools keep their cache; old-generation entries expire by TTL and
  invalidation is skipped when `ANALYTICS_CACHE_TTL=0`; cache-store `get`/`put`/`forget`/
  `forever` exceptions still fall back to live/TTL expiry. `AnalyticsCachingTest` expanded
  from 4/37 to 5/54 (write-triggered recomputation and cross-school isolation); suite
  268/6039 across 48 classes; 342 routes, 24 migrations (21 application + 3 framework), 91
  tables, 87 permissions and 17 roles unchanged; no dependency or config/env changes. Raw
  SQL/query-builder bulk writes bypass model events and can lag until TTL/Refresh;
  `/api/v1/analytics/overview` and reports stay uncached; cache-store/invalidation failure
  paths lack dedicated tests (K-63). Commit `6c08d9e`; GitHub Actions CI run `51000417134`
  passed all three jobs (`tests` 268/6039, `lint`, `static`). Pass 42 cached the API
  analytics overview and covered cache failure paths (F-41 partial; K-63 narrowed):
  `AnalyticsSummaryService` adds `OVERVIEW_CACHE_VERSION = 'v1'`/`overview()` using
  `analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
  (or `.year.none.version.{generation}`) under the same TTL/generation; `Api\AnalyticsController@overview`
  accepts optional `?refresh=1`, keeps payload keys and adds `data.cached` (`generated_at`
  is payload `computed_at`); `AnalyticsCacheInvalidator` adds `Course` (18 models).
  `AnalyticsCachingTest` now 8/106 with a shared failing-cache helper forcing cache-store
  `get`/`put`/`forget`/`forever` exceptions (web live fallback with notice, ignored
  invalidation write failure, API overview live fallback) plus API cache hit/refresh,
  cross-write and `Course` invalidation; suite 271/6091 across 48 classes; 342 routes, 24
  migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles
  unchanged; no dependency or config/env changes. Raw SQL/query-builder bulk writes can lag
  until TTL/Refresh and report surfaces stay uncached (K-63). Commit `88ea23a`; GitHub
  Actions CI run `51006331792` passed all three jobs (`tests` 271/6091, `lint`, `static`).
  Pass 43 added scheduled read-only queue health checks and reservation age (F-41/F-44/F-45
  partial; K-62 narrowed): `QueueHealthService::summary()` adds `oldest_reserved_at` (shown
  in Platform > Queue health); new `QueueHealthCommand` (`queue:health [--json]
  [--pending-minutes=15] [--failed-threshold=1] [--fail-on-warning]`) reads the summary
  without mutating queue state, warns `queue_not_monitorable`, `pending_jobs_stale`,
  `reserved_jobs_stuck` (older than connection `retry_after`), `failed_jobs_not_monitorable`
  and `failed_jobs_present`, rejects negative thresholds, logs `Log::warning` with warning
  codes only (no payloads), renders JSON/text and exits failure only with `--fail-on-warning`
  and warnings; scheduled every 15 minutes with `withoutOverlapping()`. `QueueMonitoringTest`
  expanded from 5/97 to 9/138; suite 275/6132 across 48 classes; 342 routes, 24 migrations
  (21 application + 3 framework), 91 tables, 87 permissions and 17 roles unchanged; no
  dependency or config/env changes. Scheduler-dependent logging only (no paging/worker
  supervision/heartbeat or non-database queue dashboard; K-62). Commit `f31c325`; GitHub
  Actions CI run `51047911646` passed all three jobs (`tests` 275/6132, `lint`, `static`).
  Pass 44 cached the reports index summary with freshness and refresh (F-41 partial; K-63
  narrowed): `AnalyticsSummaryService` adds `REPORT_CACHE_VERSION = 'v1'`,
  `reportSummary()` and `reportCacheKey()` using
  `reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
  (or `.year.none.version.{generation}`) under the same TTL/generation.
  `ReportController@index` passes freshness state and `reports/index` shows computed time,
  cached/live/disabled/unavailable notices, a TTL lag warning and **Refresh now**
  (`?refresh=1`, preserving `academic_year_id`) only when caching is enabled and healthy,
  falling back live with "Reports cache unavailable" on cache-store failure; CSV exports
  remain streaming live/uncached. `AnalyticsCachingTest` now 11/153 (report cache
  hit/invalidation and finance-write refresh, failure fallback without Refresh link,
  permission denial not populating cache, TTL `0` report assertions); suite 278/6179 across
  48 classes; 342 routes, 24 migrations (21 application + 3 framework), 91 tables, 87
  permissions and 17 roles unchanged; no dependency or config/env changes (reuses
  `ANALYTICS_CACHE_TTL`; comments mention reports caching). Commit `62d32b9`; GitHub Actions
  CI run `51099384695` passed all three jobs (`tests` 278/6179, `lint`, `static`).

  Pass 45 darkened low-contrast custom CSS colors and added WCAG AA contrast regression
  tests (K-61 narrowed): `public/assets/app.css` updates `--iems-accent`
  `#2f6fed` → `#2563d9` (matching `--iems-accent-soft` rgba), `--iems-muted` `#64748b` →
  `#566375`, `.nav-section` `#7f95ab` → `#8fa5ba`, `.stat-icon.green` `#178a52` →
  `#117a46`, `.stat-icon.amber` `#b57312` → `#8a5708`, `.badge-soft.amber` `#a86a0c` →
  `#8a5708`, and `.form-control`/`.form-select` border `#d8e0ea` → `#7f8da0`.
  `AccessibilityTest` expanded from 12/1357 to **14 tests / 1500 assertions** with two
  tests parsing `app.css` variables/rules and computing relative-luminance ratios for text,
  sidebar, badges, stat icons (≥4.5:1) and form-control borders (≥3:1 on white/page
  background); suite **280/6322** across 48 classes; 342 routes, 24 migrations (21
  application + 3 framework), 91 tables, 87 permissions and 17 roles unchanged; no
  dependency, config/env or Blade view changes. Commit `11f369d`; GitHub Actions CI run
  `51105047369` passed all three jobs (`tests` 280/6322, `lint`, `static`).

  Pass 46 added a MariaDB 10.11 service `database` CI job (migrations, seeders and the full
  suite on MariaDB) and made
  `DatabaseBackupTest::test_in_memory_sqlite_database_cannot_be_backed_up()` temporarily
  select `sqlite` `:memory:` and restore the default (class remains 12 tests / 133
  assertions); local MariaDB completed all 24 migrations, 91 tables, 87 permissions and 17
  roles after resuming a timed-out `migrate:fresh`; suite **280/6322** unchanged; 342 routes,
  24 migrations, 91 tables, 87 permissions and 17 roles unchanged; no dependency, config/env
  or Blade view changes. Commit `050d9db`; GitHub Actions CI run `51110008801` passed all
  four jobs (`tests` 280/6322 on SQLite, `database` MariaDB migrations/seeders + 280/6322,
  `lint`, `static`).

  Pass 47 added the exam marks CSV import wizard: `ExamMarkImportService` parses BOM-stripped
  CSV headers, auto-maps/suggests `student_number`, `roll_number`, `marks_obtained`, `absent`
  and `remarks`, validates mappings (one identifier + one mark/absence field, no duplicates),
  dry-runs row validation against active students actively enrolled in the exam's section and
  school (rejecting ambiguous/mismatched roll numbers, duplicate students, invalid absence
  flags, absent-with-marks, non-numeric/out-of-range marks and long remarks), and imports
  valid rows in a transaction upserting `exam_marks` on `exam_id` + `student_id` while
  preserving `entered_by`, setting `updated_by`, auditing `exam.marks_imported` and deleting
  local-disk state (`imports/{schoolId}/exam-marks/{token}.{csv,json}`, one-day pruning).
  `ExamMarkImportController` adds 6 web routes under `can:exams.marks` (form, template,
  analyze via the `student_csv` profile, dry-run preview, confirm and CSV error report);
  locked/published exams block changes. New `exams/marks-import.blade.php` view and **Import
  CSV** link on `exams/show.blade.php`; `ExamMarkImportTest` 4 tests / 109 assertions; suite
  **284/6437** across 49 classes; 348 routes (292 web + 53 API v1 + 2 callbacks + 1 CSP
  report), 24 migrations, 91 tables, 87 permissions and 17 roles unchanged; no dependency or
  config/env changes. Commit `167d3a3`; GitHub Actions CI run `51117215885` passed all four
  jobs (`tests` 284/6437 on SQLite, `database` MariaDB migrations/seeders + 284/6437, `lint`,
  `static`).

  Pass 48 added the guardians CSV import wizard: `GuardianImportService` parses BOM-stripped
  CSV headers, auto-maps/suggests `student_number`, `full_name`, `phone`, `relationship`,
  `alt_phone`, `email`, `address`, `language`, `preferred_channel`, `is_primary` and
  `is_emergency`, validates mappings (required student number/name/phone, no duplicates),
  dry-runs row validation against active students in the current school (rejecting duplicate
  student+phone rows, invalid/over-long phones, invalid email, over-long relationship/address/
  language and invalid booleans/channel), and imports valid rows in per-row transactions
  through `StudentAdmissionService::linkGuardian()` (reusing guardians by phone, first
  guardian primary, phone left unverified), auditing `guardian.imported` with `school_id` and
  deleting local-disk state (`imports/{schoolId}/guardians/{token}.{csv,json}`, one-day
  pruning). `GuardianImportController` adds 6 web routes under `can:guardians.manage` (form,
  template, analyze via the `student_csv` profile, dry-run preview, confirm and CSV error
  report). New `students/guardians-import.blade.php` view and **Import guardians** button on
  `students/index.blade.php`; `GuardianImportWizardTest` 4 tests / 123 assertions; suite
  **288/6566** across 50 classes; 354 routes (298 web + 53 API v1 + 2 callbacks + 1 CSP
  report), 24 migrations, 91 tables, 87 permissions and 17 roles unchanged; no dependency or
  config/env changes. Commit `d5190b8`; GitHub Actions CI run `51122509553` passed all four
  jobs (`tests` 288/6566 on SQLite, `database` MariaDB migrations/seeders + 288/6566, `lint`,
  `static`).

  Pass 49 added the custom report builder with saved definitions and local snapshots:
  `ReportDefinition` (`report_definitions` migration `2026_12_23_020656`) stores school-scoped
  unique names, `type` (`students|attendance|finance|results|library|staff_attendance|staff_leave`;
  pass 72 adds the last three report sources), JSON filters, schedule
  (`none|daily|weekly|monthly`), snapshot state (`last_run_at`, `last_status`, `last_row_count`,
  `last_error`), creator/updater references and a `(school_id, schedule)` index, with `isDue()`
  using 1/7/30-day intervals. `ReportBuilderService` validates school-scoped type-specific
  filters, normalizes allowed keys, describes filters, runs dry-run previews (first 25 rows
  plus total, no writes), streams filtered CSV in 500-row chunks and writes local-only
  snapshots under `reports/{schoolId}/definition-{id}.csv` (failures delete partial files,
  set `last_status=failed`/`last_error` and audit `report.snapshot_failed`; never emailed or
  uploaded). `ReportDefinitionController` adds 8 web routes under `reports.view`
  (index/preview), `reports.export` (export/snapshot download) and the new `reports.custom`
  permission (store/update/destroy/manual snapshot), with `ensureTenant()` cross-school 404s,
  trimmed unique-per-school names, snapshot clearing on type/filter change and deletion
  cleanup, and audits `report.definition_created`/`updated`/`deleted`. `RunScheduledReportsCommand`
  (`reports:run-scheduled {--school=} {--dry-run}`, daily 02:45, `withoutOverlapping()`) runs
  due snapshots with honest failures and a failure exit code. New
  `reports/custom/{index,preview}.blade.php` views and **Custom reports** link on
  `reports/index.blade.php`; `AccessControlSeeder` adds `reports.custom` granted to
  `multi_school_admin`, `principal`, `academic_director`, `registrar`, `exam_officer` and
  `finance_officer` (plus `super_admin`/`school_admin` wildcards). `CustomReportBuilderTest`
  4 tests / 228 assertions; suite **292/6818** across 51 classes; 362 routes (306 web + 53 API
  v1 + 2 callbacks + 1 CSP report), 25 migrations (22 application + 3 framework), 92 tables,
  88 permissions, 17 roles and 9 schedules; local MariaDB migration/rollback/re-apply and
  seeder verified; no dependency or config/env changes. Commit `c33c0c1`; GitHub Actions CI
  run `51227228758` passed all four jobs (`tests` 292/6818 on SQLite, `database` MariaDB
  migrations/seeders + 292/6818, `lint`, `static`).

  Pass 50 adds opt-in scheduled report snapshot delivery: `ReportDefinition` gains
  `delivery_email`, `delivery_offsite`, `last_delivery_at`, `last_delivery_status` and
  `last_delivery_error` (migration `2026_12_23_025535`), and `ReportDeliveryService` emails
  the generated CSV through the existing `EmailNotifier::queueWithAttachment()`/
  `SendEmailJob`/`EmailManager`/`SchoolNotificationMail` attachment plumbing (retries keep
  the attachment; default `log` mailer records `EmailLog` `unconfigured` and is not accepted)
  and/or uploads it with a `.sha256` sidecar to `REPORT_OFFSITE_DISK` under
  `{REPORT_OFFSITE_PATH}/{school_id}/definition-{id}/{filename}` (`config/reports.php`,
  default path `reports`; artifacts removed on failure). Honest outcomes
  `sent|queued|uploaded|accepted|partial|failed` are stored on the definition and audited
  `report.delivery_completed`/`partial`/`failed`; manual snapshots remain local only.
  `ReportDefinitionController` requires route access plus `reports.export` to configure
  delivery (`reports.custom`-only updates preserve settings; attempts to set delivery return
  403), clears delivery state when settings change without clearing valid snapshots, and
  clears snapshot plus delivery state on type/filter changes or failures.
  `RunScheduledReportsCommand` reports delivery state/counts and exits failure on any
  snapshot or delivery failure. New `ReportDeliveryTest` 3 tests / 133 assertions; suite
  **295/6953** across 51 classes; 362 routes unchanged (306 web + 53 API v1 + 2 callbacks +
  1 CSP report), 26 migrations (23 application + 3 framework), 92 tables, 88 permissions, 17
  roles and 9 schedules; local MariaDB migration/rollback/re-apply and seeder verified;
  dependencies unchanged; new config/env keys `REPORT_OFFSITE_DISK`/`REPORT_OFFSITE_PATH`.
  Commit `87d17e4`; GitHub Actions CI run `51234301313` passed all four jobs (`tests`
  295/6953 on SQLite, `database` MariaDB migrations/seeders + 295/6953, `lint`, `static`).

  Pass 51 adds explicit finance adjustment ledger records without automatic payment/invoice
  mutation: new `finance_adjustments` migration `2026_12_23_123141` and `FinanceAdjustment`
  model/factory (school/student cascade FKs, nullable academic_year/fee_type/invoice/refund/
  scholarship FKs with unique refund/scholarship sources, unique `ADJ-` reference, source
  `manual|refund|scholarship`, direction `credit|debit`, decimal amount/currency, reason,
  `recorded_by`/`recorded_at`, school+student and school+source indexes),
  `Refund::adjustment()`/`Scholarship::adjustment()` has-one relations. `FinanceAdjustmentService`
  records explicit manual entries (same-school student, direction, positive amount and
  reason), approved-refund credit-only entries (one per refund, capped at refund amount,
  deriving student/year/invoice) and active-scholarship credit-only entries (one per
  scholarship, fixed-discount cap when set, deriving student/year/fee type, optional
  same-student invoice) in transactions with `ValidationException` errors and no mutation
  of payments, receipts, refunds, scholarships or invoice balances/status.
  `Finance\AdjustmentController` adds 2 web routes: `GET /finance/adjustments`
  (`finance.adjustments.index`, `finance.view`) with filters/stats/eligible target lists and
  `POST /finance/adjustments` (`finance.adjustments.store`, new `finance.adjust`) auditing
  `finance.adjustment_recorded`; the CSP-safe labelled view
  `resources/views/finance/adjustments/index.blade.php` shows a no-mutation notice and the
  sidebar gains an Adjustments link. `AccessControlSeeder` adds `finance.adjust` granted to
  `finance_officer` plus `school_admin`/`super_admin` wildcards (89 permissions, 17 roles).
  New `FinanceAdjustmentTest` 4 tests / 157 assertions; suite **299/7128** across 52 classes;
  364 routes (308 web + 53 API v1 + 2 callbacks + 1 CSP report), 27 migrations (24
  application + 3 framework), 93 tables, 89 permissions, 17 roles and 9 schedules; local
  MariaDB migration/rollback/re-apply and seeder verified; dependencies and config/env keys
  unchanged. Commit `b97744a`; GitHub Actions CI run `51335504811` passed all four jobs
  (`tests` 299/7128 on SQLite, `database` MariaDB migrations/seeders + 299/7128, `lint`,
  `static`).
  Maintenance pass 52 added local-only `AbadirSecondarySchoolSeeder` (school `Abadir Secondary
  School`/`ABADIR`, 16 users, 30 students, 8 teachers, 30 guardians, 8 subjects, 6 sections,
  48 teacher assignments, finance invoices, 3 courses, 2 exams, attendance, timetable, library
  and announcements; production guard, manual `db:seed --class=AbadirSecondarySchoolSeeder`,
  local demo password `Abadir@Demo2026`, privileged accounts still require TOTP 2FA), fixed
  `ResultApproval::user()` (exam detail 500 with approval rows; `ExamResultsTest` 4/44) and
  made `AnalyticsSummaryService` database-cache payloads array/scalar-only with collection
  rehydration plus array-backed report finance rows (`reports/index.blade.php`) for Laravel 13
  `cache.serializable_classes=false` (`AnalyticsCachingTest` 11/167). Seeded MariaDB GET smoke
  checks verified student/parent/teacher/librarian pages (200), privileged 2FA redirects and
  cross-role 403 denials. Suite **299 tests / 7145 assertions** across 52 classes; 364 routes,
  27 migrations, 93 tables, 89 permissions, 17 roles and 9 schedules unchanged. Commit
  `cba2ed3`; GitHub Actions CI run `51397849239` passed all four jobs (`tests` 299/7145 on
  SQLite, `database` MariaDB migrations/seeders + 299/7145, `lint`, `static`). LMS lesson
  materials remain `pdf/doc/docx/ppt/pptx/mp4/jpg/jpeg/png` uploads (max 50 MB, private disk)
  or external `video_url` links (no SCORM/H5P); exams capture metadata then marks/question-bank
  entries (marks CSV import available) with no exam-paper document upload format.

  Pass 53 adds exam paper documents, Aiken imports and SCORM 1.2/H5P learning packages: new
  migration `2026_12_24_040600_add_exam_paper_and_lms_packages_tables.php` adds nullable
  `paper_path`, `paper_original_name`, `paper_mime_type`, `paper_size_bytes`,
  `paper_uploaded_by` and `paper_uploaded_at` to `exams`, and creates `lms_packages` (one per
  lesson, `package_type` `scorm|h5p`, paths/entry point/manifest version/metadata/size/uploader)
  and `lms_package_attempts` (school/package/student, completion/success status, score bounds,
  location/suspend/session time, attempt count and timestamps) with `LmsPackage`,
  `LmsPackageAttempt` and `Lesson::package()`. `ExamController` adds private PDF/DOC/DOCX
  section/tenant-authorised upload/download/delete (`exam_paper` profile, `exams/papers`, max
  20 MB, `nosniff` streaming, safe old-file cleanup, `exam.paper_uploaded`/`exam.paper_deleted`
  audits); `AikenExamImporter` + `POST /exams/{exam}/questions/import` (`question_bank.manage`,
  `exam_aiken` profile, 1 MB) parse pasted/`.txt` multiple-choice blocks requiring two or more
  options and one `ANSWER: X`, continue numbering, cap at 500 questions, return structured
  errors and write transactionally only when error-free (audit `exam.questions_imported`).
  `LmsPackageService`/`Lms\PackageController` add package install/delete/launch/progress and
  public tokenised runtime assets with new `scorm_package`/`h5p_package` active-content
  profiles; SCORM requires valid root `imsmanifest.xml` (no DOCTYPE/ENTITY or SCORM 2004) and
  existing entry point, H5P requires root `h5p.json` + `content/content.json` with transitive
  library/asset/cycle validation and topological sorting; playback uses sandboxed iframes
  (`sandbox="allow-scripts"`, no same-origin) with `postMessage`, server-built `H5PIntegration`
  using locally vendored MIT `h5p-standalone` 3.8.2 (self-hosted, no CDN/npm/Vite change) and
  a SCORM `window.API` state shim. Runtime assets require short-lived HMAC tokens bound to
  package/school/user with per-request access revalidation; successful runtime responses use
  `SecurityHeaders` `package_runtime` (relaxed frame/CSP) while all others stay strict. Progress
  is recorded only from actual runtime payloads (validated source/statuses/score bounds), never
  fakes completion, marks `LessonProgress` complete only on real completion and audits
  install/delete/launch/progress. New `ExamPaperAndAikenImportTest` 7/166 and `LmsPackagesTest`
  9/572; suite **315 tests / 7901 assertions** across 54 classes; 373 routes (317 web + 53 API
  v1 + 2 callbacks + 1 CSP report), 28 migrations (25 application + 3 framework), 95 tables, 80
  models, 35 factories, 89 permissions, 17 roles and 9 schedules; local MariaDB
  migration/rollback/re-apply verified; no permission/role/schedule/config/env changes. Commit
  `42e43ee`; GitHub Actions CI run `51539318724` passed all four jobs (`tests` 315/7901 on
  SQLite, `database` MariaDB 10.11 migrations/seeders + 315/7901, `lint`, `static`). SCORM
  2004, external LRS/xAPI reporting and package authoring remain unsupported.

  Pass 54 adds the public OpenAPI 3.1.0 contract for API v1: new
  `App\Services\OpenApiSpecification` builds a document (`IEMS REST API` 1.0.0, server
  `/api/v1`, 14 tags) from registered `api.v1.*` routes and declared operation metadata with
  sorted paths/operations, unique `operationId`s, path/query parameters, request bodies, `$ref`
  component schemas/responses, `bearerAuth` (`http`/`bearer`) security with empty `security` for
  public `openapi.json`/`health`/`auth/login`, `x-route-name`/`x-permission`/`x-tenant-scoped`
  metadata, `429` on every operation, `401`/`403` on secured routes, `404` on path-parameter
  routes and a `LogicException` for unannotated `api.v1.*` routes. New
  `App\Http\Controllers\Api\OpenApiController@show` and public `GET /api/v1/openapi.json`
  (`api.v1.openapi`, `throttle:api`, no auth/tenant middleware) serve the document with normal
  API security headers/CSP. New `OpenApiSpecificationTest` 5/1790; suite **320 tests / 9691
  assertions** across 55 classes; 374 routes (317 web + 54 API v1 + 2 callbacks + 1 CSP
  report); 28 migrations (25 application + 3 framework), 95 tables, 80 models, 35 factories, 89
  permissions, 17 roles and 9 schedules unchanged; no new dependencies/config/env keys/views/UI
  or existing payload changes. Commit `dc6f0ca`; GitHub Actions CI run `51546954713` passed
  all four jobs (`tests` 320/9691 on SQLite, `database` MariaDB 10.11 migrations/seeders +
  320/9691, `lint`, `static`).

  Pass 55 adds the zero-dependency browser API client SDK and PWA static-shell baseline:
  `public/assets/iems-api-client.js` (`IemsApi` 1.0.0, all 54 operations as named methods and
  via `operation()`, path/query/JSON-body handling, bearer/`X-School-Id` headers,
  `IemsApiError`, timeouts and login/logout token handling), static
  `public/manifest.webmanifest` + PNG icons, accessible script-free `public/offline.html`,
  static-only `public/sw.js` (never caches API or authenticated HTML; network-first
  navigation fallback), PWA metadata partial in all 7 HTML layouts and manifest-relative
  registration in `app.js`; accessibility/PDF fixes label all 21 modal close buttons and
  improve the four PDF templates (contrast/print/semantic tables). New `ClientSdkTest` 3/65
  and `PwaBaselineTest` 5/93; `AccessibilityTest` 17/1701. Suite **331 tests / 9994
  assertions** across 57 classes; 374 routes (317 web + 54 API v1 + 2 callbacks + 1 CSP
  report); 28 migrations (25 application + 3 framework), 95 tables, 80 models, 35 factories,
  89 permissions, 17 roles and 9 schedules unchanged; no route/payload/dependency/config/env
  changes. Commit `df8ffa4`; GitHub Actions CI run `51639304688` passed all four jobs
  (`tests` 331/9994 on SQLite, `database` MariaDB 10.11 migrations/seeders + 331/9994,
  `lint`, `static`). Native mobile apps, offline authenticated data/attendance conflict
  sync, push notifications and manual WCAG/PDF audits (K-61/K-40) remain outstanding.

  Pass 56 verifies and hardens item analysis: `ExamController` applies section
  authorization to exam show/marks/submit/approve/publish/lock, question create/delete,
  response entry and analysis; written response marks are validated within each question's
  maximum; `ItemAnalysisService` excludes responses from unmarked students (absent students
  still count as zero) so response/unanswered/distractor statistics match the marked cohort.
  New `ItemAnalysisTest` 5/137; suite **336 tests / 10131 assertions** across 58 classes; no
  route, migration, permission, dependency, config or view changes. Commit `3e64e7c`; CI run
  51838485917 passed all four jobs.

  Pass 57 adds explicit course publication approval and internal messaging recipient
  restrictions: migration `2026_12_25_042212_add_publication_approval_to_courses_table` adds
  nullable `courses.submitted_by`/`approved_by` user FKs plus `submitted_at`, `approved_at`
  and `publication_note`; `Lms\CourseController` replaces `togglePublish` with
  `submitForPublication` (`lms.courses.submit`; draft/archived -> pending, clearing prior
  approval metadata), `approvePublication` (`lms.courses.approve`; pending -> published),
  `rejectPublication` (`lms.courses.reject`; pending -> draft with required note max 1000)
  and `unpublish` (`lms.courses.unpublish`; published -> archived keeping enrolments), all
  reviewer actions requiring `lms.courses.publish`, with status guards, tenant 404s and
  audits (`lms.course_submitted_for_publication`, `lms.course_publication_approved`,
  `lms.course_publication_rejected`, `lms.course_unpublished`). `AccessControlSeeder` moves
  `lms.courses.publish` from `instructor` to `principal` (academic director and wildcard
  admins retain it; catalogue remains 89 permissions / 17 roles; re-run seeder on existing
  databases). `App\Services\MessageRecipientService` computes active same-school non-self
  recipients by role/relationship (students -> assigned section/class teachers and
  enrolled-course instructors; teachers/instructors -> colleagues plus authorized students/
  guardians; parents -> children's teachers plus oversight staff; `messages.oversight` roles
  school-wide); `MessageController` enforces the allow-list on create/store (disallowed or
  inactive same-school recipients fail validation, cross-school IDs ignored), makes
  non-participant oversight viewing read-only and audited
  (`message.thread_oversight_viewed`), and keeps replies participant-only. New
  `CoursePublicationAndMessagingTest` 2/139; suite **338 tests / 10272 assertions** across 59
  classes; 377 routes (320 web + 54 API v1 + 2 callbacks + 1 CSP report); 29 migrations
  (26 application + 3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17
  roles and 9 schedules; migration verified on SQLite fresh/rollback/re-apply; `pint` clean,
  `view:cache` compiled/cleared; no dependency/config/env changes. Commit `516ccb3`; MariaDB
  CI run 51838485917 (commit `641ede4`) passed all four jobs. Manual WCAG/PDF audits and live provider credentials remain
  outstanding.

  Pass 58 expands the parent monitoring portal and guardian boundaries: new
  `ParentPortalService` aggregates child-scoped assignments, LMS learning engagement,
  resources/loans, announcements, guardian SMS history, payments, timetable and teachers;
  `Portal\ParentPortalController` adds 9 child-scoped GET routes (`portal.parent.report-card`,
  `.timetable`, `.assignments`, `.learning`, `.resources`, `.payments`, `.announcements`,
  `.teachers`, `.notifications`) plus enriched child profile/results/attendance views, with
  guardian-link/tenant checks (403 unrelated, 404 cross-school/unknown or invalid report-card
  periods), `portal.parent.child_accessed` audits, accessible SVG performance graphs, and
  parents retaining only `messages.use`/`certificates.view` (no direct e-library downloads).
  `GET /messages/create?to=` prefills only recipients in
  `MessageRecipientService::allowedRecipients()`. New `ParentPortalExperienceTest` 5/179;
  suite **343 tests / 10490 assertions** across 60 classes; 386 routes (329 web + 54 API v1 +
  2 callbacks + 1 CSP report); 29 migrations (26 application + 3 framework), 95 tables, 80
  models, 35 factories, 89 permissions, 17 roles and 9 schedules unchanged; `pint` clean,
  `view:cache` compiled/cleared; no schema, permission, dependency or config/env changes.
  Code commit `eff3a47`; CI run 51838485917 passed all four jobs including MariaDB 10.11. Manual WCAG/PDF audits and live
  provider credentials remain outstanding.

  Pass 59 implements modules 40 and 42: migration
  `2026_12_25_070000_add_billing_policy_and_reporting_support.php` adds
  `courses.optional_pricing_enabled`, `fee_structures.effective_date`, invoice
  `course_id`/`fee_category`/`billing_period`/`discount_amount`/`scholarship_amount` (+ index)
  and `fee_exemptions` (30 migrations = 27 application + 3 framework, 96 tables, 81 models,
  36 factories). `FeeController` accepts admission/registration/tuition/examination/
  laboratory/library/transport/boarding/uniform/lms/other categories, manages tenant-scoped
  audited exemptions (`finance.exemptions.*` under `finance.manage`), and `FinanceService`
  separates LMS billing (`category=lms`, `fee_category=lms_access`, `LMS-` numbering) from
  school fees, skips future-dated structures, applies active exemptions/discounts/
  scholarships and never rewrites existing invoices. School Settings configure the LMS access
  fee (default 500 ETB) with billing period/effective/due/grace/validity/renewal/suspension/
  refund policy, discounts, optional-course billing and compulsory-material exemption;
  `LmsAccessService` evaluates `not_required`/`exempt`/`payment_required`/`pending_payment`/
  `active`/`grace_period`/`expired`/`overdue`/`suspended` states using verified payments,
  active student/school, published same-school grade-eligible course and active enrolment,
  keeps compulsory school-provided materials accessible without LMS payment, and creates
  invoices only for payment-gated denials. Opted-in/public paid courses create independent
  `optional_course` invoices. Finance reports show exclusive revenue streams (school fees,
  LMS, optional course, registration, other, total), discounts/scholarships, refunds,
  active exemptions, payment-method/category/grade summaries, verified daily/monthly/annual
  transactions, recent receipts, school summary and opt-in admin/instructor revenue shares
  (Finance settings, disabled by default, combined ≤100%, report-only). Portal/API invoice
  actions enforce same-school ownership. New `BillingPolicyAndReportingTest` 8/204; full
  suite **351 tests / 10741 assertions** across 61 classes; 390 routes (333 web + 54 API v1 +
  2 callbacks + 1 CSP report); 30 migrations (27 application + 3 framework), 96 tables, 81
  models, 36 factories, 89 permissions, 17 roles and 9 schedules unchanged; migration
  verified on SQLite fresh/rollback/re-apply and fresh temp database; `pint` clean,
  `view:cache` compiled/cleared; no new permissions, roles, dependencies, config or env keys.
  CI run 51838485917 passed all four jobs including MariaDB 10.11. Manual WCAG/PDF audits and live provider credentials remain
  outstanding.

  Pass 60 implements modules 43 and 44: `StudentPerformanceMonitoringService` and
  `StudentMonitoringController` add `GET /analytics/students` (`analytics.students.index`)
  and `GET /analytics/students/{student}` (`analytics.students.show`) under
  `analytics.view`/`throttle:analytics` with `analytics/students/{index,show}.blade.php`,
  joining published-only results/exams/averages (`ResultService`), attendance/streaks
  (`AttendanceAnalysisService`), assignments/LMS progress (`ParentPortalService`), enrolment
  history, promotion decisions, historical comparisons and an accessible Chart.js trend
  chart/table; links are added from analytics index, sidebar and student results.
  `AttendanceAnalysisService` resolves daily/weekly/monthly/term/annual/custom periods, parses
  and clamps school follow-up thresholds (defaults 75% attendance / 20% absence / 3
  consecutive absences; `0` disables the streak trigger), keeps present/late separate
  (`rate = (present + late)/total`, `absence_rate = absent/total`), and computes summary,
  per-student, subject, section, grade, daily and bucketed trend aggregates, streaks,
  follow-up reasons and cross-school comparisons. `AttendanceController@reports` adds
  period/filter controls, follow-up and breakdown tables, accessible daily/trend charts and
  data tables; `GET /attendance/reports/export` streams CSV or downloads DomPDF
  (`attendance/pdf/reports.blade.php`) under `attendance.reports`/`throttle:exports`
  (`format=csv|pdf`, unknown 404). School Settings validate optional threshold fields while
  preserving prior/default values; platform reports compare attendance/absence rates and
  flagged students across schools for a date range. New `StudentPerformanceMonitoringTest`
  4/109 and `AttendanceAnalysisTest` 7/147; `SecurityHeadersTest` 13/471 excludes
  DomPDF-only `attendance/pdf`; `AccessibilityTest` 17/1800. Full suite **362 tests / 11032
  assertions** across 63 classes; 393 routes (336 web + 54 API v1 + 2 callbacks + 1 CSP
  report); 30 migrations (27 application + 3 framework), 96 tables, 81 models, 36 factories,
  89 permissions, 17 roles and 9 schedules unchanged; 143 Blade views; no schema, permission,
  dependency, config or env changes; `pint` clean, `view:cache` compiled/cleared. CI run
  51895385805 (commit `e179dd5`) passed all four jobs including MariaDB 10.11 (`tests`
  362/11032 SQLite, `database` 362/11032 MariaDB, `lint`, `static`). Manual WCAG/PDF audits
  and live provider credentials remain outstanding.

  Pass 61 implements modules 45 and 46: `RegressionService` builds a deterministic
  leakage-free historical student-period model from published examination marks with
  prior-only predictors (prior average, subject performance, attendance/absence, assignment
  completion/marks, LMS engagement, lesson completion, quiz performance and historical
  academic progress), temporal holdout when at least two target periods exist (deterministic
  student holdout fallback), OLS multiple linear regression with feature selection,
  train/test metrics, a held-out logistic pass/support classifier (threshold 50, skipped
  honestly when training classes are insufficient), training-only descriptive statistics/
  correlations/simple regressions, three-period trend/forecast analysis, level and next-period
  student forecasts with approximate intervals (±1.96 × test RMSE, not formal prediction
  intervals), stored model metadata/validation/limitations, refusal on insufficient or
  single-period data and advisory-only disclaimers; `multiSchoolForecasts()` combines each
  school's latest independently trained model's stored school-level forecast without
  cross-school training. Migration `2026_12_26_042711_add_performance_analytics_metadata_tables.php`
  extends `predictive_models`/`predictions` (31 migrations = 28 application + 3 framework, 96
  tables) and restores FK indexes before dropping new composite indexes on rollback (verified
  on SQLite fresh/rollback/re-apply and fresh MariaDB 10.11 temporary database).
  `ComparativeAnalysisService` computes observed indicators/comparisons across schools,
  grades, sections, subjects, courses, years and terms for attendance, examination
  performance, progression (excluded when a term is selected), LMS engagement and course
  completion with interactive filters, accessible visualizations/data tables and honest
  no-data states; `ComparativeAnalysisController` adds `GET /analytics/comparison`
  (`analytics.comparison`), and `PlatformReportController@comparison`/`@predictions` add
  `GET /platform/reports/comparison` and `GET /platform/reports/predictions`
  (`platform.reports.comparison`/`platform.reports.predictions`, `platform.reports.view`/
  `throttle:reports`) with `platform/reports/predictions.blade.php` showing each school's
  latest stored forecast and an estimated-not-observed disclaimer; school-scoped admins get
  403 on platform surfaces and cross-school query IDs return 404. New
  `ComparativeAnalysisTest` 4/189 and `RegressionServiceTest` 7/176; full suite **371 tests /
  11425 assertions** across 64 classes; 396 routes (339 web + 54 API v1 + 2 callbacks + 1 CSP
  report); 31 migrations, 96 tables, 81 models, 36 factories, 146 Blade views, 78 controllers,
  89 permissions, 17 roles and 9 schedules unchanged; no permission/role/dependency/config/env
  or API v1 changes; `pint` clean, `view:cache` compiled/cleared, strict UTF-8 scan and
  `git diff --check` clean. The pass 61 CI fix migration
  `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php` widens
  `predictions.split` for forecast labels (32 migrations = 29 application + 3 framework, 96
  tables), and CI run `51942463574` on commit `d8da04c` passed all four jobs. Manual
  WCAG/PDF audits and live provider credentials remain outstanding.

  Pass 62 implements module 47 (educational M&E dashboard and configurable indicator
  definitions): migration
  `2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php` extends
  `educational_indicators` with `calculation_method`, `responsible_unit`,
  `performance_threshold` and `threshold_direction` and creates school-scoped
  `indicator_definitions` (33 migrations = 30 application + 3 framework, 97 tables; verified
  on SQLite fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database dropped
  afterward). `IndicatorDefinition`/`IndicatorDefinitionFactory` hold the built-in 18-metric
  catalogue (student enrolment, registration trends, student attendance, absenteeism, academic
  achievement, examination results, pass rates, failure rates, student retention, promotion,
  graduation, dropout, LMS enrolment, LMS usage, learning progress, course completion, teacher
  workload and school performance); `effectiveForSchool()` merges school overrides/custom
  definitions, definitions map to fixed computed metrics (arbitrary formulas are not
  executed), and restoring defaults deletes school rows. `MonitoringEvaluationService`
  reuses `ComparativeAnalysisService::analyze()` and evaluates all 18 indicators from
  observed records by school, academic year, term, grade, section and subject with honest
  unavailable reasons, registration trend (recent 12 months when unbounded), threshold
  statuses (`meets`/`below`/`above`/`no_threshold`/`no_data`), a school-defined threshold
  disclaimer, academic-year-scoped retention/dropout (dropout = transferred + withdrawn
  proxy), term exclusion of promotion/graduation, a subject note for enrolment indicators,
  teacher workload (active students per active teacher with matching assignments) and school
  performance (unweighted mean of available observed percentage rates). `ComparativeAnalysisService::analyze()`/`emptyAnalysis()`
  add a backward-compatible `matched` key. `MonitoringEvaluationController` adds
  `GET /analytics/monitoring` and `GET /platform/reports/monitoring`; `IndicatorDefinitionController`
  adds `GET /indicators/definitions` and CRUD/restore routes under `indicators.manage`, tenant-scoped
  with audits `indicator_definition.created/updated/deleted/restored`. Shared
  `analytics/partials/monitoring-evaluation.blade.php` renders accessible Chart.js charts and
  data tables in `analytics/monitoring` and `platform/reports/monitoring`; definitions UI
  lives in `indicators/definitions` and `indicators/partials/definition-fields`; sidebar,
  analytics, indicators and platform report links updated; `IndicatorController` and
  `EducationalIndicator` expose/accept the new indicator columns. New
  `MonitoringEvaluationTest` 5/260 and expanded `IndicatorsAndAccountManagementTest` 3/97;
  full suite **376 tests / 11740 assertions** across 65 classes; 403 routes (346 web + 54 API
  v1 + 2 callbacks + 1 CSP report); 33 migrations, 97 tables, 82 models, 37 factories, 151
  Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no
  permission/role/dependency/config/env or API v1 changes; `pint` clean, `view:cache`
  compiled/cleared, strict UTF-8 scan and `git diff --check` clean. CI run `51948576654` on
  commit `6cb7415` passed all four jobs for pass 62.

  Pass 63 implements F-24 offline attendance capture with conflict-safe sync: migration
  `2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php` adds
  `attendance_sessions.revision` (default 1, incremented by web `store`, register lock,
  approved correction review and applied sync) and creates `attendance_sync_submissions`
  (`(school_id, idempotency_key)` unique, SHA-256 `payload_hash`, nullable session FK,
  `http_status`/`result_status`/`conflict_code`, JSON `response_payload`; 34 migrations = 31
  application + 3 framework, 98 tables). `AttendanceSyncService` + `AttendanceSyncRequest`
  serve web `POST /attendance/sync` (`attendance.sync`) and API `POST /api/v1/attendance/sync`
  (`api.v1.attendance.sync`) under `can:attendance.mark`. Payloads are normalized and hashed
  (section/subject/date/label/base_revision/base_session_id + sorted statuses/remarks) and
  serialized with cache locks per key and per register. Same key+payload+user replays HTTP
  200 `status=replayed`/`replayed=true` without mutation; key reuse with different payload/user
  returns 409 `idempotency_conflict`; locked registers return 409 `session_locked`; stale or
  missing base session/revision returns 409 `session_changed`; roster changes return 409
  `roster_changed`; conflict payloads include `base_revision`, `server_revision` and nullable
  `server_session` and are retained, while 422 validation failures (including missing current
  academic year, ungraded section or foreign-school students) are not persisted. Applied syncs
  upsert records transactionally, cancel pending absence alerts when absent is corrected,
  queue alerts after commit via `AttendanceAlertService::queueForSession()` and audit
  `attendance.synced`; conflicts audit `attendance.sync_conflict`. Unprivileged teachers need
  a matching teacher profile and section/subject assignment; `attendance.approve`,
  `attendance.lock` or `school.settings.manage` imply section-wide marking; missing tenant is
  403 and unauthenticated is 401. `AttendanceSessionPresenter::detail()` is the canonical
  session payload including `revision`, shared by API reads and sync responses. The mark view
  adds offline capture card/queue list/live regions/conflict alert/hidden revision fields and
  loads external `public/assets/attendance-offline.js`; locked registers hide offline UI.
  OpenAPI adds the 55th operation and sync/conflict schemas; SDK adds `attendanceSync` (55
  operations). New `AttendanceOfflineSyncTest` 8/107; updated `OpenApiSpecificationTest`
  5/1831, `ClientSdkTest` 3/66 and `PwaBaselineTest` 5/94 (syntax-checks the new script); full
  suite **384 tests / 11890 assertions** across 66 classes; 405 routes (347 web + 55 API v1 + 2
  callbacks + 1 CSP report); 34 migrations, 98 tables, 83 models, 37 factories, 151 Blade
  views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; migration
  verified on SQLite fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database
  dropped afterward; `pint` clean, `view:cache` compiled/cleared, strict UTF-8 scan and
  `git diff --check` clean. Code commit `27d5988` was pushed to `origin/main`; passes 63-66
  were verified by CI run `52077830154` on follow-up commit `58be45a` (all four jobs
  including MariaDB 10.11). Real browser PWA/offline/
  service-worker behavior remains a manual verification item; manual WCAG/PDF audits and live
  provider credentials remain outstanding.

  Pass 64 implements F-47 mobile-first table patterns in existing `public/assets/app.js` and
  `public/assets/app.css`. `enhanceResponsiveTables()`, `applyResponsiveTableLabels()`,
  `tableHeaderLabels()`, `scrollRegionLabel()` and `syncScrollableRegions()` run from
  `initEnhancements()` on load and debounced resize alongside service-worker registration.
  Each `.table-responsive` table without `data-no-mobile-table` and with at least two
  non-empty first-row `thead` labels gains `iems-mobile-table`; labels are copied to
  `tbody`/`tfoot` cell `data-label` attributes, empty/colspan cells are skipped, single-cell
  colspan rows are marked `iems-mobile-empty`, and row lookup is scoped to the cell's own
  table so nested tables are labelled independently. Only horizontally overflowing wrappers
  get `tabindex="0"`, `role="region"` and a derived `aria-label` (caption, table
  `aria-label`, nearest card header or `Scrollable content`), removed when overflow ends.
  CSS stacks labelled rows as cards at `@media (max-width: 767.98px)`, visually hides `thead`
  for assistive technology, handles `tfoot`/empty rows/controls and adds touch scrolling,
  thin scrollbar and `:focus-visible` outline for non-JS/opted-out fallback.
  `academic/index` wraps the grading-scale table, `results/student` wraps the nested per-exam
  detail table and `timetable/index` opts the weekly grid out with `data-no-mobile-table`;
  all non-PDF web Blade tables are wrapped. New `ResponsiveTablesTest` 4/302 checks mobile
  CSS stack/scroll/focus rules, app-script label/empty/nested/scroll-region logic, wrapped
  non-PDF Blade tables with timetable opt-out, and rendered index-page wrappers/scoped
  headers. Full suite **388 tests / 12192 assertions** across 67 classes; 405 routes (347 web
  + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations, 98 tables, 83 models, 37
  factories, 151 Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules
  unchanged; no schema/route/permission/role/schedule/dependency/config/env changes.
  `node --check public/assets/app.js`, `pint`, `view:cache` compiled/cleared, strict UTF-8
  scan and `git diff --check` clean. Code commit `eb6ca47` was pushed to `origin/main`;
  passes 63-66 were verified by CI run `52077830154` on follow-up commit `58be45a` (all four
  jobs including MariaDB 10.11). CSS/JS static and rendered-markup tests only: real-device
  visual, keyboard and screen-reader verification remains manual.

  Pass 65 implements F-48 empty-state illustrations and onboarding checklist. New anonymous
  `resources/views/components/empty-state.blade.php` (`icon`, `title`, `message`, `variant`,
  `compact` props) renders shared inline SVG partial
  `resources/views/partials/empty-illustration.blade.php` with 10 decorative variants
  (`students`, `calendar`, `finance`, `exams`, `courses`, `messages`, `platform`, `security`,
  `library`, `generic`) and maps common Bootstrap icon names to variants; wrapping the
  illustration with `aria-hidden="true"` and SVG with `role="presentation"`,
  `focusable="false"`, `aria-hidden="true"` and no inline styles. All 122 legacy
  `<div class="empty-state">` blocks across 90 Blade views were migrated to `<x-empty-state>`;
  no raw legacy empty-state markup remains. `public/assets/app.css` adds empty-state
  illustration/title/message/action/compact, compact table/list-group and onboarding checklist
  card/step/progress styles. New `App\Services\SchoolOnboardingService::checklist(School
  $school, User $user)` returns a school-scoped, permission-filtered 7-step setup checklist
  (current academic year, grades/sections, subjects, active teacher, active student, active fee
  structure, timetable session) filtered by existing `academic.manage`/`teachers.manage`/
  `students.create`/`finance.manage`/`timetable.manage` permissions with `visible` (`total > 0
  && completed < total`), `completed`, `total`, rounded `percent`, 5%-stepped `width` and safe
  step data. `DashboardController::school()` passes `$onboardingChecklist` to
  `dashboard/school.blade.php`, which renders the card at the top only when visible with a
  labelled progress bar (`role="progressbar"`, `aria-label="School setup progress"`,
  `aria-valuenow`/min/max), completion icons, visually hidden complete/action labels and
  `Open` links only for incomplete steps; `principal` sees no checklist and `finance_officer`
  sees only the fee step. New `OnboardingAndEmptyStatesTest` 4/267 covers service/dashboard
  behavior, inactive-record exclusion, cross-school isolation, permission-aware rendering/
  hiding, representative illustrated empty states and static all-view usage/10 SVG variants.
  Full suite **392 tests / 12467 assertions** across 68 classes; 405 routes (347 web + 55 API
  v1 + 2 callbacks + 1 CSP report); 34 migrations, 98 tables, 83 models, 37 factories, 153
  Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no
  schema/route/permission/role/schedule/dependency/config/env changes. `pint`, `view:cache`
  compiled/cleared, strict UTF-8 scan and `git diff --check` clean. Code commit `65ce53e` was
  pushed to `origin/main`; passes 63-66 were verified by CI run `52077830154` on follow-up
  commit `58be45a` (all four jobs including MariaDB 10.11).
  Static/rendered-markup tests only: real browser/device visual, keyboard and
  assistive-technology verification of empty-state illustrations and onboarding checklist
  remains manual.

  Pass 66 implements F-49 bulk actions for marks, attendance and invoices. Exam marks
  (`resources/views/exams/show.blade.php`) and attendance
  (`resources/views/attendance/mark.blade.php`) wrap their existing save forms with
  `data-bulk-form`/`data-bulk-kind`, live selection count/status regions, selection-aware
  toolbars and labelled per-student checkboxes only on editable marks/unlocked registers;
  published or locked registers hide the bulk controls. Marks stage Set score (helper input
  with `step="any"`, `data-bulk-max` range validation; clears Absent) or Mark absent (stages
  absent with blank marks; no misleading Clear action because blank marks are absent on save)
  and existing `exams.marks.store` persists. Attendance stages Apply status (`$statusOptions`)
  or Clear remarks; `data-mark-all` is scoped to the closest form and dispatches `change`
  events on matched status radios so offline capture still tracks edits, and existing
  save/offline-sync persistence is unchanged. The invoice register
  (`resources/views/finance/invoices/index.blade.php`) adds a `finance.manage` bulk due-date
  form (`data-confirm`, select-all and `invoice_ids[]`, required today-or-later date,
  disabled-until-selected submit; paid/cancelled checkboxes disabled) posting to new web route
  `POST /finance/invoices/bulk` (`finance.invoices.bulk`, `can:finance.manage`) handled by
  `Finance\InvoiceController@bulkUpdate`, which validates 1-200 distinct tenant-scoped IDs and
  a today-or-later `due_date`, atomically rejects selections containing non-`unpaid`/`partial`
  invoices, updates only `due_date` transactionally, audits
  `finance.invoices_bulk_due_date_updated` and redirects back; balances/statuses never change.
  `public/assets/app.js` adds `bulkSelection()` (excludes disabled checkboxes),
  `selectedBulkInputs()`, `selectedBulkRows()`, `announceBulkStatus()`, `updateBulkFormState()`,
  `handleBulkAction()` and wiring; `public/assets/app.css` adds `.iems-bulk-toolbar` styles
  (no inline styles; CSP unchanged). New `BulkActionsTest` 4/73; full suite **396 tests / 12550
  assertions** across 69 classes; 406 routes (348 web + 55 API v1 + 2 callbacks + 1 CSP
  report); 34 migrations, 98 tables, 83 models, 37 factories, 153 Blade views, 80 controllers,
  89 permissions, 17 roles and 9 schedules unchanged; no schema/permission/role/schedule/
  dependency/config/env change and no API v1/OpenAPI/SDK change (still 55 operations). `pint`,
  `node --check public/assets/app.js`, `view:cache`/`view:clear` and `git diff --check` clean.
  Automated local Chrome (CDP) verification exercised marks staging + save persistence,
  attendance staging controls and invoice bulk due-date update + persistence against the local
  seeded demo database, restoring the baseline afterward; attendance save persistence was
  covered by automated tests because the local demo database had pending pass 63
  attendance-sync migrations; physical-device/touch and actual screen-reader verification
  remain manual. Code commit `0238a40`; passes 63-66 are pushed to `origin/main`; follow-up CI
  fix commit `58be45a` (explicit `2019/2020` inactive academic year in
  `OnboardingAndEmptyStatesTest`) and CI run `52077830154` on `58be45a` passed all four jobs
  including MariaDB 10.11, covering pass 66.

  Pass 67 implements F-50 dark mode polish. External CSP-safe `public/assets/theme.js` loads
  synchronously before CSS through `partials/theme-init` in all 7 HTML layouts, resolving
  stored `localStorage` key `iems.theme` or system `prefers-color-scheme` into
  `html[data-bs-theme]` before paint, following live system and cross-tab changes, updating
  accessible `data-theme-toggle` labels/tooltips/sun-moon icons from `partials/theme-toggle`
  and `meta[name="theme-color"]`, dispatching `iems:themechange` and exposing
  `window.IemsTheme` chart palette/refresh helpers. `public/assets/app.css` provides light/dark
  custom properties, dark Bootstrap palette values, legacy utility overrides, intentional
  white-panel exceptions, system-dark offline fallback and print light overrides; the parent
  results SVG performance chart uses theme classes and Chart.js views refresh defaults and
  existing instances through `CHART_COLOR_TOKENS`. `public/sw.js` bumps its static cache to
  `v2` and precaches `assets/theme.js`; `public/offline.html` adds
  `color-scheme: light dark` while remaining script-free. New `DarkModeTest` 5/229;
  `AccessibilityTest` 18/2023 (dark WCAG AA contrast); `PwaBaselineTest` 5/99. Full suite
  **402 tests / 12922 assertions** across 70 classes; 406 routes; 34 migrations, 98 tables,
  83 models, 37 factories, 155 Blade views (was 153), 80 controllers, 89 permissions, 17 roles
  and 9 schedules unchanged; no schema/route/permission/role/dependency/config/env or API
  change (still 55 operations). `pint`, `node --check public/assets/theme.js`,
  `public/assets/app.js`, `public/sw.js`, `view:cache`/`view:clear` and `git diff --check`
  clean. Automated local Chrome (CDP) verification covered light/dark tokens, toggles,
  stored/system persistence, offline dark CSS, public/auth/error/parent-portal dark pages,
  parent SVG chart, synthetic Chart.js refresh, keyboard activation, contrast and 375 px
  overflow with the demo database baseline restored afterward. Code commit `bacddfa` is
  pushed to `origin/main` and CI run `52085426243` on commit `ffb8cb8` passed all four jobs
  including MariaDB 10.11; physical-device and actual screen-reader verification remain
  manual.

  Pass 68 implements F-42 queue PDF generation for report cards and transcripts. New
  migration `2026_12_27_102855_create_pdf_exports_table.php` creates `pdf_exports` (school
  cascade FK, nullable user/student nullOnDelete FKs, `report_card|transcript` type, nullable
  JSON params, `queued|processing|completed|failed` status default `queued`, safe filename,
  nullable path/error/expires_at/completed_at, timestamps, `(school_id, user_id, student_id)`
  and `(status, expires_at)` indexes); 35 migrations (32 application + 3 framework), 99
  tables, 84 models, 38 factories. `PdfExportService::queue()` validates school-scoped
  year/term filters (404 invalid/mismatched), creates the tracked row with safe filename
  `report-card-{student_number}.pdf`/`transcript-{student_number}.pdf` (fallback
  `student-{id}`), audits `pdf_export.queued` and dispatches `GeneratePdfExportJob`
  (`$tries = 1`, `$timeout = 300`, `failed()` marks unexpected failures/timeouts failed).
  `generate()` renders via shared `reportCardData()`/`transcriptData()` builders with DomPDF
  to private `local` disk `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, marks completed with a
  24-hour expiry and audits `pdf_export.completed`; failures delete partial files, store the
  error (500-char cap), mark failed and audit `pdf_export.failed`. New staff route
  `POST /results/students/{student}/pdf-exports` (`results.pdf-exports.store`,
  `can:results.view`) and parent route `POST /portal/parent/children/{student}/pdf-exports`
  (`portal.parent.pdf-exports.store`, linked child, always `report_card`, posted type
  ignored) queue exports; legacy synchronous routes remain. `PdfExportController@download`
  (`GET /pdf-exports/{pdfExport}/download`, `pdf-exports.download`) serves only the owning
  user's same-school completed, unexpired, existing files (otherwise 404).
  `partials/pdf-exports` renders the PDF downloads panel on staff results, parent results and
  analytics student dashboard; finance receipts, library labels and attendance report PDFs
  remain synchronous. `pdf-exports:prune {--dry-run}` runs daily at 02:40 with
  `withoutOverlapping()` (10 schedules), deletes expired records/files and stale >24 h
  unfinished records, and audits `system.pdf_exports_pruned` when records are removed
  (local `--dry-run` reported 0/0). New `PdfExportTest` 7/106; full suite **409 tests /
  13033 assertions** across 71 classes; 409 routes (351 web + 55 API v1 + 2 callbacks + 1 CSP
  report), 35 migrations, 99 tables, 84 models, 38 factories, 156 Blade views (was 155), 81
  controllers, 89 permissions, 17 roles and 10 schedules; no new permissions/roles/
  dependencies/config/env keys and no API v1/OpenAPI/SDK change (still 55 operations).
  `pint --dirty`, `view:cache`/`view:clear`, migration on local MariaDB and `git diff --check`
  clean; no JS/assets changed. Queued PDFs require a running queue worker
  (`php artisan queue:work`); tests use `QUEUE_CONNECTION=sync`/`Queue::fake()` and
  `Storage::fake`. CI run `52098582400` on commit `9e41cd1` passed all four jobs including
  MariaDB 10.11 for pass 68 (prior verified CI run `52085426243` on `ffb8cb8` passed all
  four jobs for pass 67); no manual real-browser click-through or real database-queue worker
  end-to-end verification was performed.

  Pass 69 adds a second demo school and transcript-preparation roster exports. New local-only,
  production-guarded, idempotent `AbokerSecondarySchoolSeeder` creates **Aboker Secondary
  School** (`ABOKER`, `Aboker@Demo2026`, Sidama/Hawassa branding, `aboker.*` accounts) and
  both Aboker and `AbadirSecondarySchoolSeeder` use shared
  `Database\Seeders\Concerns\SeedsAnalyticsDemoData` (matching `2025/2026` Terms 1-3 and
  current `2026/2027` Terms 1-3, historical active enrollments, published historical/current
  exams with deterministic pass/fail-balanced marks, attendance registers including
  `2026-12-21`-`2026-12-23`, historical LMS course/lessons/assignments/quizzes and promotion
  records; manual invocation only, not in `DatabaseSeeder`). New dependency-free
  `XlsxWriterService` (PHP `ZipArchive`, single-sheet inline strings, bold/frozen header) and
  `ResultService::rosterRows()`/`ResultController::exportRoster()` add `GET
  /results/roster/export` (`results.roster.export`, `can:results.view` + `throttle:exports`,
  `format=xlsx|pdf` default `xlsx`) sharing `filteredStudentsQuery()` with the Results index,
  with filter-preserving `Export Excel`/`Export PDF` links, landscape
  `results/pdf/roster.blade.php`, and 404 for foreign/invalid year/term IDs or unknown
  formats. `AttendanceAnalysisTest` expands to 8/183 for daily/weekly/monthly/custom
  attendance PDF exports; new `DemoSchoolSeedersTest` 2/90 and `ResultRosterExportTest` 5/69;
  full suite **417 tests / 13231 assertions** across 73 classes; 410 routes (352 web + 55 API
  v1 + 2 callbacks + 1 CSP report), 35 migrations, 99 tables, 84 models, 38 factories, 157
  Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules; no schema/
  permission/role/dependency/config/env or API v1/OpenAPI/SDK change (still 55 operations).
  `pint --dirty`, `view:cache`/`view:clear` and `git diff --check` clean; local MariaDB
  seeding ran for both schools; no JS/assets changed. Pass 69 CI run `52752073745` on commit
  `5df1723` (code commit `4f96dac`) passed all four jobs including MariaDB 10.11; manual
  Excel/LibreOffice visual review of XLSX workbooks and manual roster PDF
  accessibility/visual review remain outstanding.

  Pass 70 adds live custom report-builder XLSX/PDF/HTML export formats on the existing
  `GET /reports/custom/{definition}/export` route (`format=csv|xlsx|pdf|html`, default/empty
  `csv`, unknown formats 404; still `reports.custom.export`, `reports.export` +
  `throttle:exports`). `ReportBuilderService` adds `EXPORT_FORMATS`, injects
  `XlsxWriterService`, makes `download()` format-aware and adds a lazy `exportRows()`
  generator plus `documentData()` (definition, school, columns, rows, filter descriptions,
  row count, generated time). XLSX reuses `XlsxWriterService::build()` (single-sheet inline
  strings, bold/frozen header) with XLSX MIME type, slug/date filename and no-store headers;
  PDF (DomPDF A4 landscape) and standalone HTML (`text/html; charset=UTF-8` attachment) share
  `resources/views/reports/custom/pdf/export.blade.php` with school/report/filter/row-count
  metadata, semantic `scope="col"`/`scope="row"` headers, empty state, `@page` margins,
  page-break protection, repeating `thead` and a data-protection footer. Preview/index views
  keep CSV and add accessible Excel (XLSX)/PDF/HTML export options; snapshots and scheduled
  delivery remain CSV-only. `SecurityHeadersTest` excludes `reports/custom/pdf/` from the CSP
  inline-style view scan. `CustomReportBuilderTest` extended to **5 tests /
  292 assertions** (new pass 70 test **1 test /
  64 assertions**); full suite **418 tests / 13298
  assertions** across 73 classes; 410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP
  report) unchanged, 35 migrations, 99 tables, 84 models, 38 factories, 158 Blade views (was
  157), 81 controllers, 89 permissions, 17 roles and 10 schedules unchanged; no new
  permissions/roles/dependencies/config/env keys, no schema change and no API v1/OpenAPI/SDK
  change (still 55 operations), no JS/assets changed. `pint --dirty`, `view:cache`/
  `view:clear` and `git diff --check` clean; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11; manual
  Excel/LibreOffice/Google Sheets review of generated custom-report XLSX workbooks and manual
  PDF/HTML visual/accessibility review remain outstanding (K-67).

  Pass 71 makes custom-report snapshot and scheduled-delivery formats configurable per
  definition. New migration
  `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds
  `report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`; 36
  migrations = 33 application + 3 framework, 99 tables), applied, rolled back with
  `--step=1` and re-applied on local MariaDB. `ReportDefinition` adds `SNAPSHOT_FORMATS`
  (`csv`, `xlsx`, `pdf`, `html` with labels CSV, Excel (XLSX), PDF, Standalone HTML),
  fillable `snapshot_format`, `snapshotFormat()` (case/whitespace normalization with `csv`
  fallback for legacy/unknown values) and `snapshotFormatLabel()`; `ReportDefinitionFactory`
  defaults to `csv`. `ReportBuilderService` adds `formatMeta()` (content type/extension for
  `csv|xlsx|pdf|html`, CSV default), uses it for XLSX/HTML (and PDF/CSV snapshot) download
  headers/filenames, and makes `generateSnapshot()`/`snapshotPath()`/`downloadSnapshot()`
  format-aware: CSV keeps `writeCsv()` and `reports/{school_id}/definition-{id}.csv`; XLSX
  builds a single-sheet workbook through lazy row-counting `exportRows()` and
  `XlsxWriterService::build()`; PDF renders `reports/custom/pdf/export.blade.php` via DomPDF
  A4 landscape; HTML renders the same template; non-CSV failures remove partial files;
  `report.snapshot_generated` audits include `format`; snapshot downloads use the configured
  extension/MIME. `ReportDefinitionController` passes `snapshotFormats`, validates nullable
  `snapshot_format` with `Rule::in(...)`, falls back to the existing definition format (or
  `csv`) when omitted/blank, persists/audits `snapshot_format`, clears stale snapshot and
  delivery state on type/filter/format changes (delivery-only changes reset delivery state),
  and reports snapshot success with the configured label (CSV message unchanged); builder
  index adds the required `snapshot_format` select and index/preview show dynamic format
  labels/status/confirm prompts; `RunScheduledReportsCommand` description updated.
  `ReportDeliveryService` uses `formatMeta()` extension/MIME for email attachments, adds
  `Format: {label}` and `The {label} snapshot is attached...` to bodies (CSV text
  preserved), and uploads any snapshot format plus `.sha256` sidecar; `SchoolNotificationMail`/
  `EmailManager`/`EmailNotifier`/`SendEmailJob` accept optional `attachmentMime` defaulting
  to `text/csv` and propagate it across retries. `CustomReportBuilderTest` extended to **6
  tests / 370 assertions** (new pass 71 test **1 test / 78 assertions**) and
  `ReportDeliveryTest` to **4 tests / 152 assertions** (new pass 71 test **1 test / 19
  assertions**); full suite **420 tests / 13396 assertions** across 73 classes; 410 routes
  (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 36 migrations, 99 tables, 84 models,
  38 factories, 158 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules
  unchanged; no route/permission/role/schedule/dependency/config/env or API v1/OpenAPI/SDK
  change (still 55 operations), no JS/assets changed. `pint --dirty --format agent`,
  `view:cache`/`view:clear` and `git diff --check` clean; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice/Google Sheets/PDF/HTML review and live
  SMTP/off-site/queue-worker verification remain outstanding (K-68).

  Pass 72 adds additional custom-report data sources: `ReportDefinition::TYPES` gains
  `library` (Library circulation), `staff_attendance` (Staff attendance) and `staff_leave`
  (Staff leave) with no migration. `ReportBuilderService` adds `LOAN_STATUSES`,
  `STAFF_ATTENDANCE_STATUSES`, `LEAVE_TYPES`, `LEAVE_STATUSES`, `DATE_RANGE_TYPES`,
  type-specific school-scoped `FILTER_KEYS`/validation/options/descriptions and new
  school-scoped queries/columns/rows for library loans (student/title/barcode/dates/status/
  fine/renewals/accrued fine days; title, loan status and inclusive borrowed date range),
  staff attendance (date/employee/name/department/position/status/remarks; staff, status and
  inclusive date range) and staff leave (employee/name/department/leave type/start/end/
  inclusive days/status/reason/approver; staff, leave type, status and overlapping date
  range). `ReportDefinitionController` passes option maps; `reports/custom/index.blade.php`
  moves date-range inputs to a shared labelled row and adds accessible library/staff
  selectors/help text; existing preview/export/snapshot/delivery paths reuse the new rows.
  `CustomReportBuilderTest` extended to **7 tests / 488 assertions** (new pass 72 test **1
  test / 118 assertions**); full suite **421 tests / 13520 assertions** across 73 classes;
  410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 36 migrations, 99 tables, 84
  models, 38 factories, 158 Blade views, 81 controllers, 89 permissions, 17 roles and 10
  schedules unchanged; no route/permission/role/schedule/migration/dependency/config/env or
  API v1/OpenAPI/SDK change (still 55 operations), no JS/assets changed. `pint --dirty
  --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; pass 72 CI run
  `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four jobs including
  MariaDB 10.11; manual Excel/LibreOffice/Google Sheets/PDF/HTML
  review and live SMTP/off-site/queue-worker verification remain outstanding (K-67/K-68).

## 12. Extension points

| Need | Where to extend |
| --- | --- |
| New SMS provider | Implement `SmsProvider` (incl. `sendBulk`/callback methods), register resolution in `SmsManager` + `SettingsController::SMS_PROVIDERS` |
| Bulk SMS campaigns | `SmsCampaignController`, `SmsCampaignService`, `SmsCampaignLimits`, `SmsAudienceResolver`, `SmsSegmentCalculator`, `SendSmsCampaignJob`, `SmsDispatchScheduledCommand`, `SmsCampaign`, views in `resources/views/sms/campaigns/`, Settings school campaign controls |
| Live payments | Extend `PaymentGateway` / subclass `HttpPaymentGateway` for provider-specific payload/signature rules; register in `PaymentManager`; configure `base_url`/paths in Settings |
| New role/permission | `AccessControlSeeder` catalogue + role pattern list |
| New report | Controller + Blade view + optional CSV branch in `ReportController`; finance reporting lives in `Finance\FeeController@reports()` (`finance/reports.blade.php`) |
| Billing policy / fee categories | `LmsAccessService` (`BILLING_PERIODS`, policy settings in school `settings` JSON), `FinanceService::generateInvoices()`, `Finance\FeeController` (`CATEGORIES`, exemptions CRUD), `Finance\SettingsController` (`revenue_share_*`), `FeeExemption` model/factory |
| REST API | Implemented: `routes/api.php` v1, Sanctum bearer tokens (`abilities:api`, expiry from `config/sanctum.php` `SANCTUM_TOKEN_EXPIRATION`, daily `sanctum:prune-expired` in `routes/console.php`), API Resources, controllers in `app/Http/Controllers/Api`, public OpenAPI 3.1 contract (`GET /api/v1/openapi.json`); extend routes/resources there and add operation metadata/schemas/parameters/responses in `App\Services\OpenApiSpecification` for new `api.v1.*` routes (`OpenApiSpecificationTest` enforces exact route coverage); update `public/assets/iems-api-client.js` operations/version for new operations (`ClientSdkTest` checks all 55 OpenAPI operationIds) and the `public/sw.js` precache list when static shell assets change |
| Backups | `db:backup` (encrypted dumps + sidecars, off-site via `BackupOffsiteUploader` with `BACKUP_OFFSITE_DISK`/`BACKUP_OFFSITE_DATABASE_PATH` and `--no-offsite`), `backup:files` (encryption, checksum, off-site via `BackupOffsiteUploader` with `BACKUP_OFFSITE_PATH`), `backup:verify`, `backup:decrypt`, `backup:restore-files`, `config/backup.php`, platform Backups screen, `backups.manage` |
| Email channel | `EmailManager`, `EmailNotifier`, `SendEmailJob`, `SchoolNotificationMail`, `email_logs`, school-scoped `notification_templates` (`channel = email`) |
| In-app notifications | Add a notification class in `app/Notifications` (database channel) and a fan-out method/trigger in `NotificationService`; inbox UI/controller lives at `/notifications` |
| Physical library | `Library\CatalogueController`/`CirculationController`, `LibraryService` (issue/return/renew/status/fine), `LibraryTitle`/`LibraryCopy`/`LibraryLoan`, `Code128Barcode`/`QrCode`, `Api\LibraryController`, `Api\PortalController` loan actions, `LibraryTitleResource`/`LibraryCopyResource`/`LibraryLoanResource`, views in `resources/views/library/` (incl. `pdf/labels.blade.php`, excluded from the CSP style scan), routes `library.*` (`library.labels.pdf`, `library.copies.status`, `library.loans.renew`) and read-only `/api/v1/library/*` + portal loan endpoints |
| Two-factor authentication | `Totp` (RFC 6238), `TwoFactorService`, `Auth\TwoFactorChallengeController`, `ProfileTwoFactorController`, `EnsureTwoFactorEnrollment`, views `auth/two-factor.blade.php` and `profile/two-factor.blade.php`, routes `two-factor.*`/`profile.two-factor.*`, `users.reset-two-factor`, `User::PRIVILEGED_ROLE_SLUGS` |
| Credential/session revocation | `CredentialRevocationService` (`revokeAll`, `revokeTokens`), `UserManagementController` reset/suspension paths, `ProfileController::passwordUpdate`, `ProfileTwoFactorController::disable`, `EnsurePasswordIsCurrent` logout exemption, `CredentialRevocationTest` |
| File uploads | Add/modify named profiles in `config/uploads.php` (extensions, max KB, disk, canonical MIME, blocked segments; archive limits `max_archive_entries`/`max_archive_uncompressed_kb` in `limits`); `UploadService`, `UploadScanner`, `ValidUpload` rule; optional external scanner via `UPLOAD_SCANNER_COMMAND`/`UPLOAD_SCANNER_TIMEOUT` |
| Browser security headers / CSP | `SecurityHeaders` middleware (global + exception responder; `report-uri`/`report-to` directives, `Reporting-Endpoints` header and `CSP_REPORT_ONLY` report-only switch), `config/security.php` (report path/group/limits/channel and `report_only`), `config/trustedproxy.php` (`TRUSTED_PROXIES` for framework `TrustProxies` / proxy-aware HTTPS and HSTS), `CspReportController` + `CspReportService` (`POST /security/csp-report`, throttled by the `csp-reports` limiter, sanitised log-only `csp` daily channel), `@cspNonce` directive in `AppServiceProvider`, inline scripts must use `nonce="@cspNonce"`; UI handlers belong in `public/assets/app.js` via `data-*` attributes rather than inline `on*` attributes; all styles belong in `public/assets/app.css` (CSP emits `style-src 'self'`; no inline `style` attributes or `<style>` blocks; email/PDF templates excluded); update `SecurityHeadersTest` with policy changes (keep remaining K-59 notes in mind) |
| Queued PDF exports | Pass 68 `PdfExportService`, `GeneratePdfExportJob`, `PdfExport`/`PdfExportFactory`, `PdfExportController@download`, `PdfExportPruneCommand` (`pdf-exports:prune` daily 02:40), `partials/pdf-exports`, `PdfExportTest`; report cards/transcripts use the shared `reportCardData()`/`transcriptData()` builders and private `local` disk under `pdf-exports/{school_id}/{Ymd}/` |
| Transcript roster exports | Pass 69 `ResultService::rosterRows()`, `ResultController@exportRoster` (`GET /results/roster/export`, `format=xlsx|pdf`), `XlsxWriterService`, `resources/views/results/pdf/roster.blade.php`, Results-index export links, `ResultRosterExportTest`; extend `rosterRows()` columns/readiness and the XLSX writer for additional roster fields (full styling/formulas would require a spreadsheet dependency) |
| Demo schools | Pass 69 `AbadirSecondarySchoolSeeder`, `AbokerSecondarySchoolSeeder`, shared `Concerns/SeedsAnalyticsDemoData`; local-only, production-guarded, idempotent manual seeders (not in `DatabaseSeeder`), with `DemoSchoolSeedersTest` |
| Custom report export/snapshot formats | Pass 70 `ReportBuilderService::download()`/`exportRows()`/`documentData()` (`format=csv|xlsx|pdf|html`), `ReportDefinitionController@export`, shared `resources/views/reports/custom/pdf/export.blade.php`, preview/index export options, `CustomReportBuilderTest`; pass 71 `ReportDefinition::SNAPSHOT_FORMATS`/`snapshotFormat()`/`snapshotFormatLabel()`, `ReportBuilderService::formatMeta()`/format-aware `generateSnapshot()`/`snapshotPath()`/`downloadSnapshot()`, `ReportDefinitionController` snapshot-format validation/defaults/audits/invalidation, `ReportDeliveryService` format-aware attachment/body/off-site checksums, optional `attachmentMime` email pipeline, builder/preview format labels and `CustomReportBuilderTest`/`ReportDeliveryTest`; add formats in `EXPORT_FORMATS`/`SNAPSHOT_FORMATS` + `ReportBuilderService` + template and update the email MIME mapping |
| Accessibility | Add skip-link/main target and labelled landmarks to new layouts; use `aria-current="page"` on active nav, `aria-hidden="true"` on decorative icons, `scope="col"` on table headers, accessible names on icon-only controls/labels on inputs, explicit labels on GET filter and non-GET form controls, `role="status"`/`role="alert"` on live messages and `role="img"`/names/data tables for canvases; keep styles in `public/assets/app.css` (maintain the pass 45 WCAG AA custom contrast palette/form-border ratios) and state changes (sidebar dialog/focus trap) in `public/assets/app.js`; update `AccessibilityTest` including the CSS contrast tests (remaining K-61 limits documented) |

## 13. Security posture summary

- Tenant isolation at query scope and controller boundary; portals add ownership checks.
- Permission checks on every mutating route; finance verification is privileged.
- Passwords hashed; forced rotation; database sessions, remember token and Sanctum API
  tokens revoked on admin password/2FA resets, suspension and profile password changes, and
  API tokens revoked when a non-privileged user disables own 2FA; API tokens are `api`-scoped
  and expire by default after 30 days (`SANCTUM_TOKEN_EXPIRATION`) with daily pruning of
  expired tokens; optional TOTP 2FA with
  encrypted secrets/recovery codes, replay protection, password-plus-code throttled
  recovery-code regeneration and throttled challenge/API verification (mandatory enrolment
  for privileged roles, admin reset audited).
- App keys and integration configs live in `.env`/encrypted casts.
- Audit trail for sensitive operations.
- Uploads enforce named extension/size/filename/content-signature profiles, are stored under
  UUID filenames with canonical MIME types, pass built-in EICAR/script-tag scanning,
  pass 31 decompressed ZIP/Office entry scanning (blocked entry names/paths, no
  nested/encrypted entries, bounded expansion, EICAR/script detection) plus optional
  fail-closed external scanning; scanner blocks are audited (K-58 narrowed).
- Every response carries a per-request nonce CSP (nonce-based `script-src`, no script
  `unsafe-inline`/`unsafe-eval`, `style-src 'self'` with no style `unsafe-inline`) and
  baseline browser hardening headers; Blade views have no inline event-handler attributes
  and styles live in `public/assets/app.css` while behavior uses `public/assets/app.js`.
  Pass 32 adds `report-uri`/`report-to`/`Reporting-Endpoints` and a throttled, validated,
  sanitised, log-only `POST /security/csp-report` collector on the daily `csp` channel.
  Pass 34 adds `CSP_REPORT_ONLY` (emits `Content-Security-Policy-Report-Only` when enabled)
  and `TRUSTED_PROXIES` so proxy-forwarded HTTPS enables HSTS while untrusted spoofing is
  ignored (K-59 narrowed to correct proxy configuration, JS-enhanced confirmation/print
  controls, output escaping and the unauthenticated log-only collector).
- Remaining risks and hardening steps are listed in `KNOWN_ISSUES.md`.
