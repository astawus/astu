# IEMS — API Documentation

## 1. Scope and honest status

IEMS exposes two HTTP interfaces:

1. **Web interface** - server-rendered Blade forms and redirects/PDFs defined in
   `routes/web.php` (378 routes; JSON responses are also returned by the web attendance
   sync route `POST /attendance/sync`). Sections 4-7 of this document are its contract.
2. **REST/JSON API v1** - token-authenticated JSON endpoints under `/api/v1` defined in
   `routes/api.php` (55 routes), documented in Section 8. It uses Laravel Sanctum
   personal access tokens (`laravel/sanctum`), API Resources, per-endpoint permission
   middleware and named rate limiters. Pass 54 adds a public machine-readable OpenAPI
   3.1.0 contract at `GET /api/v1/openapi.json` (`api.v1.openapi`, `throttle:api`), built
   from the registered `api.v1.*` routes by `App\Services\OpenApiSpecification`; this
   document and `php artisan route:list` remain the human-readable contract. Pass 55 adds
   the zero-dependency browser client SDK `public/assets/iems-api-client.js` (`IemsApi`
   1.0.0, currently 55 operations after pass 63) and an installable PWA static shell; these
   are static front-end assets with no build step (see §8.7). Pass 63 adds offline
   attendance capture and conflict-safe idempotent sync at `POST /attendance/sync` and
   `POST /api/v1/attendance/sync` (see §7.4, §8.3 and §8.7). Pass 64 changes no web or API
   v1 routes, schema or permissions; it adds progressive mobile-first table enhancement in
   `public/assets/app.js`/`app.css` (see §8.7). Pass 65 changes no web or API v1 routes,
   schema or permissions; it adds the reusable `<x-empty-state>` Blade component with inline
   SVG illustrations and a permission-filtered school onboarding checklist on the school
   dashboard via `SchoolOnboardingService` (see §8.7).

Pass 66 adds one web route, `POST /finance/invoices/bulk` (`finance.invoices.bulk`,
`can:finance.manage`), for tenant-safe bulk invoice due-date updates and adds client-side
staged bulk actions to exam marks, attendance and the invoice register; it changes no API v1
route, schema, permission or role. Pass 67 adds no web or API v1 route, payload, permission,
role or schema change (still 406 routes, 55 operations, 34 migrations / 98 tables, 89
permissions / 17 roles); it adds the CSP-safe dark-mode theme script `public/assets/theme.js`,
shared theme partials across the 7 HTML layouts (155 Blade views), dark CSS tokens and
theme-aware Chart.js/SVG charts, and bumps the service-worker cache to `v2`.

Pass 68 adds 3 web routes (`POST /results/students/{student}/pdf-exports`
`results.pdf-exports.store` under `can:results.view`; `POST
/portal/parent/children/{student}/pdf-exports` `portal.parent.pdf-exports.store` linked-child
report-card only; `GET /pdf-exports/{pdfExport}/download` `pdf-exports.download` owner-only
tenant-scoped download) and migration `2026_12_27_102855_create_pdf_exports_table.php`
creating `pdf_exports` (409 routes = 351 web + 55 API v1 + 2 callbacks + 1 CSP report; 35
migrations = 32 application + 3 framework, 99 tables, 89 permissions / 17 roles, 55
OpenAPI/SDK operations unchanged; 156 Blade views); it makes no API v1 route, payload,
OpenAPI/SDK operation, permission, role or dependency/config/env change. Queued PDF exports
(report cards and transcripts) require a running queue worker (`php artisan queue:work`);
finance receipts, library labels and attendance report PDFs remain synchronous. Pass 68 CI
run `52098582400` on commit `9e41cd1` passed all four jobs including MariaDB 10.11
(`PdfExportTest` 7/106; full suite 409 tests / 13033 assertions across 71 classes; migration
applied on local MariaDB; `pdf-exports:prune --dry-run` 0/0; prior verified CI run
`52085426243` on `ffb8cb8` passed all four jobs for pass 67).

Pass 69 adds 1 web route `GET /results/roster/export` (`results.roster.export`,
`can:results.view` + `throttle:exports`; all filtered active students with `format=xlsx|pdf`,
default `xlsx`) for transcript-preparation roster exports, plus local-only demo seeders
`AbadirSecondarySchoolSeeder`/`AbokerSecondarySchoolSeeder` sharing
`SeedsAnalyticsDemoData` (410 routes = 352 web + 55 API v1 + 2 callbacks + 1 CSP report; 35
migrations / 99 tables / 84 models / 38 factories unchanged, 157 Blade views, 81 controllers,
89 permissions / 17 roles, 10 schedules, 55 OpenAPI/SDK operations unchanged; no dependency
or config/env change). Roster exports use the existing permission catalogue and store no new
schema; `DemoSchoolSeedersTest` 2/90, `ResultRosterExportTest` 5/69 and expanded
`AttendanceAnalysisTest` (8/183 covering daily/weekly/monthly/custom attendance PDF exports)
were locally verified with the full suite at 417 tests / 13231 assertions across 73 classes;
pass 69 CI run `52752073745` on commit `5df1723` (code commit `4f96dac`) passed all four
jobs including MariaDB 10.11.

Pass 70 adds live XLSX/PDF/HTML export formats to the existing custom report export route
`GET /reports/custom/{definition}/export` (`reports.custom.export`, `reports.export` +
`throttle:exports`) via `?format=csv|xlsx|pdf|html` (default/empty `csv`, unknown formats
404); it adds no route, API v1 route, payload, OpenAPI/SDK operation, permission, role, schema
or config/env change (410 routes = 352 web + 55 API v1 + 2 callbacks + 1 CSP report; 35
migrations / 99 tables / 84 models / 38 factories unchanged, 158 Blade views, 81 controllers,
89 permissions / 17 roles, 10 schedules, 55 OpenAPI/SDK operations unchanged; no dependency
change). XLSX reuses `XlsxWriterService` (single-sheet inline strings, bold/frozen header)
with the same formatted report columns/rows; PDF and standalone HTML share the print-friendly
`resources/views/reports/custom/pdf/export.blade.php` template (school/report/filter/row-count
metadata, semantic scoped headers, empty state, `@page` margins, page-break protection,
repeating `thead`, data-protection footer); HTML is returned as a self-contained
`text/html; charset=UTF-8` attachment. Snapshots and scheduled delivery remain CSV-only;
preview/index views keep CSV and add XLSX/PDF/HTML export options.
`CustomReportBuilderTest` extended to 5 tests / 292 assertions
(new test 1/64); full local suite 418 tests / 13298
assertions across 73 classes; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11.

Pass 71 makes custom-report snapshot and scheduled-delivery formats configurable per
definition (new migration `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php`
adds `report_definitions.snapshot_format` string(10) default `csv`; 36 migrations = 33
application + 3 framework, 99 tables/84 models/38 factories/158 views/81 controllers/89
permissions/17 roles/10 schedules unchanged; 410 routes unchanged). Builder validation
accepts nullable `snapshot_format` in `csv|xlsx|pdf|html` (omitted/blank keeps the existing
format or defaults to `csv`); snapshot generation/storage/download (`reports/{school_id}/
definition-{id}.{ext}`), `report.snapshot_generated` audits (`format`), format-change
invalidation, and scheduled email/off-site attachments (format-specific extension/MIME/body
and `.sha256` sidecar; optional `attachmentMime` defaulting to `text/csv` through
`SchoolNotificationMail`/`EmailManager`/`EmailNotifier`/`SendEmailJob`) are format-aware, with
CSV defaults preserved; no new route, API v1/OpenAPI/SDK operation (still 55), permission,
role, schedule, dependency, config/env or JS/asset change. `CustomReportBuilderTest` 6/370
(new 1/78) and `ReportDeliveryTest` 4/152 (new 1/19); full local suite 420 tests / 13396
assertions across 73 classes; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11.

Pass 72 adds three custom-report data sources beside the existing `students`, `attendance`,
`finance` and `results` types: `library` (library circulation loans), `staff_attendance`
and `staff_leave`. It adds no route, API v1/OpenAPI/SDK operation (still 55), permission,
role, schedule, migration, dependency, config/env or JS/asset change (410 routes unchanged;
36 migrations = 33 application + 3 framework, 99 tables, 84 models, 38 factories, 158 Blade
views, 81 controllers, 89 permissions, 17 roles, 10 schedules unchanged). `ReportDefinition::TYPES`
exposes the new labels; school-scoped filter rules validate `library_title_id`/`loan_status`
and `date_from`/`date_to` for library loans, `staff_id`/`staff_attendance_status` and dates
for staff attendance, and `staff_id`/`leave_type`/`leave_status` and dates for staff leave
(leave date ranges match overlapping records); cross-school IDs fail validation (422) and
foreign definitions still return 404. The builder form adds accessible selectors for the
new filters and moves date-range inputs to a shared row. Preview/CSV/XLSX/PDF/HTML export,
local snapshots and scheduled delivery all reuse the existing paths for the new columns/rows.
`CustomReportBuilderTest` is now **7 tests / 488 assertions** (new pass 72 test **1 test / 118
assertions**); full local suite **421 tests / 13520 assertions** across 73 classes; pass 72 CI
run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four jobs including
MariaDB 10.11.

Passes 73-79 add 15 web routes and no API v1 route changes (still 55 API v1 routes and 55
OpenAPI/SDK operations): pass 73 adds promotion certificate issuance and PDF routes
(`POST /certificates/promotion/{student}`, `POST /certificates/promotion/bulk`,
`GET /certificates/{certificate}/pdf`); pass 74 adds printable timetable PDFs
(`GET /timetable/pdf`, `GET /portal/parent/children/{student}/timetable/pdf`); pass 75 adds
audited published/locked mark corrections (`POST /exams/{exam}/marks/correct` under
`exams.correct`); pass 76 adds printable student registration forms and transfers
(`GET /students/{student}/registration-form`, `POST /students/{student}/transfer`); pass 77
adds certificate reissues and student ID card PDF (`POST /certificates/{certificate}/reissue`,
`GET /students/{student}/id-card/pdf`); pass 78 adds the student master roster and exports
(`GET /students/roster`, `GET /students/roster/export` with `format=csv|xlsx|pdf`) and
adds nullable per-school unique `registration_number` to the Student API resource, search
and OpenAPI Student schema; pass 79 adds controlled duplicate student review and merging
(`GET /students/duplicates`, `GET /students/duplicates/preview`, `POST /students/merge` under
`students.view` + new `students.merge` permission granted to `registrar` plus wildcard
admins; 42 migrations = 39 application + 3 framework, 103 tables, 91 permissions / 17 roles,
166 Blade views); pass 80 adds student Excel/XLSX import support (`XlsxReaderService`,
`StudentImportService::normalizeUploadContents()` with `source_format`, `.xlsx` acceptance
in the existing wizard and legacy web import routes, `GET /students/import/template?format=xlsx`
returning `students-import-template.xlsx`, `student_csv` extensions `csv`/`txt`/`xlsx`) with
no API v1 route, payload, permission, role or schema changes; pass 81 adds dedicated
parent/guardian management (11 web routes under `guardians.*`: directory/profile under
`guardians.view`, create/update/verify/unverify/account/link/unlink under `guardians.manage`,
reusing existing permissions and preserving `students.guardians.*`) with no API v1 route,
payload, OpenAPI/SDK, permission, role or schema changes. Pass 81 full local suite:
467 tests / 15148 assertions across 83 classes; pass 80 code commit `0b05409` / docs commit
`76f2061` CI run `53227910767` on `76f2061` passed all four jobs including MariaDB 10.11;
pass 79 code commit `d56a98b` / docs commit `5cb20c7` CI run `53184144071` on `5cb20c7`
passed all four jobs including MariaDB 10.11; pass 78 code commit `c2e6ce2` / docs commit
`023165f` CI run `53175980168` on `023165f` passed all four jobs including MariaDB 10.11;
pass 77 docs CI run `53090757970` on `5ddea91` passed all four jobs; pass 81 code commit `64839d8` / docs commit `7be3a87` CI run `53233387260` on `7be3a87` passed all four jobs including MariaDB 10.11.

Three routes are registered outside the web and API groups (Section 9): two
server-to-server provider callbacks (`POST /sms/callback/{provider}` and
`POST /payments/callback/{provider}`) and the CSP violation report collector
(`POST /security/csp-report`).

You can always obtain the authoritative current list with:

```powershell
php artisan route:list --except-vendor
php artisan route:list --path=api --except-vendor
```

Web JSON is only produced automatically for error responses when the request expects JSON
(`Accept: application/json`). All `/api/v1` responses are JSON.

Authoritative non-vendor route totals: **436 routes** (378 web + 55 API v1 + 2 provider
callbacks + 1 CSP report endpoint); pass 81 adds 11 web routes under `guardians.*` for the
dedicated guardian directory/profile/create/edit/verify/unverify/account/link/unlink flow
(no API v1 route, OpenAPI/SDK or permission change; 170 Blade views, 83 controllers);
pass 80 changes no routes (student Excel/XLSX import extends existing
web wizard/template/legacy routes and `student_csv` upload profile only).
Pass 79 adds 3 web routes `GET /students/duplicates`
(`students.duplicates`), `GET /students/duplicates/preview` (`students.merge.preview`) and
`POST /students/merge` (`students.merge`, guarded by `students.view` + new `students.merge`)
and migration 42
`2027_01_01_175633_add_merge_tracking_to_students_and_create_student_merges_table.php`
(`students.merged_into_student_id` plus `student_merges`; 42 migrations = 39 application + 3
framework, 103 tables, 91 permissions / 17 roles, 166 Blade views); pass 78 adds 2 web routes
`GET /students/roster` (`students.roster`) and `GET /students/roster/export`
(`students.roster.export`, `students.view` + `students.export` + `throttle:exports`,
`format=csv|xlsx|pdf`) and migration 41
`2027_01_01_094932_add_registration_number_to_students_table.php` (`students.registration_number`
nullable string 40 with per-school unique index); passes 73-77 added 10 web routes as listed
above. Pass 69 adds 1 web route `GET /results/roster/export`
(`results.roster.export`, `can:results.view` + `throttle:exports`) for filter-preserving
Excel/PDF transcript-preparation roster exports (35 migrations = 32 application + 3
framework, 99 tables, 89 permissions / 17 roles, 157 Blade views, 55 OpenAPI/SDK operations
unchanged; no new dependencies, config/env keys or schema). Pass 68 added 3 web routes (`POST
/results/students/{student}/pdf-exports` `results.pdf-exports.store`; `POST
/portal/parent/children/{student}/pdf-exports` `portal.parent.pdf-exports.store`; `GET
/pdf-exports/{pdfExport}/download` `pdf-exports.download`) and migration
`2026_12_27_102855_create_pdf_exports_table.php` creating `pdf_exports` (35 migrations = 32
application + 3 framework, 99 tables, 89 permissions / 17 roles; 156 Blade views; 55
OpenAPI/SDK operations unchanged; no new dependencies or config/env keys). Queued
report-card/transcript PDF exports require a running queue worker; finance receipts, library
labels and attendance report PDFs remain synchronous. Pass 63 added 1 web route `POST /attendance/sync`
(`attendance.sync`, `can:attendance.mark`) and 1 API v1 route `POST /api/v1/attendance/sync`
(`api.v1.attendance.sync`, `can:attendance.mark`) backed by shared `AttendanceSyncService` and
`AttendanceSyncRequest`, plus migration
`2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php` adding
`attendance_sessions.revision` and `attendance_sync_submissions` (34 migrations = 31
application + 3 framework, 98 tables); no permission or role changes (still 89/17). Pass 64
changes no routes, schema, permissions or roles (still 405 routes, 34 migrations / 98
tables, 89 permissions / 17 roles) and only updates existing `public/assets/app.js`/`app.css`,
three Blade views (`academic/index`, `results/student`, `timetable/index`) and tests. Pass 65
changes no routes, schema, permissions or roles (still 405 routes, 34 migrations / 98
tables, 89 permissions / 17 roles) and adds `SchoolOnboardingService`, the
`components/empty-state` and `partials/empty-illustration` Blade views (153 Blade views then; 155 after pass 67),
CSS and tests. Pass 66 adds 1 web route `POST /finance/invoices/bulk` (`finance.invoices.bulk`,
`can:finance.manage`) and updates existing views/assets for bulk marks/attendance/invoice
actions without changing API v1 routes, schema, permissions or roles (still 406 routes, 34
migrations / 98 tables, 89 permissions / 17 roles, 55 OpenAPI/SDK operations). Pass 62
added 7 web routes (`GET /analytics/monitoring`
`analytics.monitoring` under `analytics.view`/`throttle:analytics`; `GET
/platform/reports/monitoring` `platform.reports.monitoring` under
`platform.reports.view`/`throttle:reports`; `GET /indicators/definitions`
`indicators.definitions.index` under `analytics.view`; `POST /indicators/definitions`
`indicators.definitions.store`, `PUT /indicators/definitions/{definition}`
`indicators.definitions.update`, `DELETE /indicators/definitions/{definition}`
`indicators.definitions.destroy` and `POST /indicators/definitions/restore-defaults`
`indicators.definitions.restore` under `indicators.manage`) with no API v1 route additions.
Pass 61 added 3 web routes (`GET /analytics/comparison`
`analytics.comparison` under `analytics.view`/`throttle:analytics`; `GET
/platform/reports/comparison` `platform.reports.comparison` and `GET
/platform/reports/predictions` `platform.reports.predictions` under
`platform.reports.view`/`throttle:reports`) and expanded `/analytics` (`analytics.index`)
and `POST /analytics/predict` (`analytics.train`) with historical regression metadata,
charts, diagnostics, forecasts, model history and disclaimers; no API v1 route additions.
Pass 60 added 3 web routes
(`analytics.students.index`, `analytics.students.show` under `analytics.view`/`throttle:analytics`
and `attendance.reports.export` under `attendance.reports`/`throttle:exports` CSV/DomPDF)
with no API v1 route additions; pass 59 added 4 fee-exemption web routes
(`finance.exemptions.index/store/toggle/destroy`, under `finance.manage`) with no API v1
route additions; `GET /api/v1/portal/student/courses` additively includes LMS fee policy
and access metadata, and portal/API invoice actions enforce same-school ownership. Pass 58
added 9 child-scoped parent portal web routes
(`portal.parent.report-card`, `.timetable`, `.assignments`, `.learning`, `.resources`,
`.payments`, `.announcements`, `.teachers`, `.notifications`) with linked-child/tenant
checks and `portal.parent.child_accessed` audits, plus safe `to` recipient prefill on
`GET /messages/create`; it changes no API v1 route or payload. Pass 57 replaced the single
course publish toggle with 4
approval-workflow web routes (`lms.courses.submit/approve/reject/unpublish`, net +3 web
routes) and added the course approval migration plus messaging recipient restrictions; it
changes no API v1 route or payload. Pass 54 added 1 public API route (`GET /api/v1/openapi.json`,
`api.v1.openapi`, `throttle:api`) serving the OpenAPI 3.1.0 contract, raising API v1 from 53
to 54 routes with no other route changes. Pass 51 added 2 web routes (`GET /finance/adjustments`
`finance.adjustments.index` under `finance.view` and `POST /finance/adjustments`
`finance.adjustments.store` under the new `finance.adjust` permission) with no API route
changes. Pass 50 added no routes. Pass 49 added 8 web routes for the custom report builder
(`reports.custom.index`, `.store`, `.update`, `.destroy`, `.preview`, `.export`, `.snapshot`
and `.snapshot.download`) under `reports.view`, `reports.export` and the new `reports.custom`
permission, with no API route changes. Pass 48 added 6 web routes under the existing
`guardians.manage` permission for the guardians CSV import wizard
(`students.guardians.import.form`, `.template`, `.analyze`, `.preview`, `.confirm` and
`.errors`) with no API route or permission changes. Pass 47 added 6 web routes under the
existing `exams.marks` permission for the exam marks CSV import wizard
(`exams.marks.import.form`, `.template`, `.analyze`, `.preview`, `.confirm` and `.errors`)
with no API route or permission changes. Pass 18 (F-38) added no API routes or permissions; upload safety applies to the
web upload forms. Pass 19 (F-39) added no routes or permissions; every response (including
API JSON) now also carries a per-request nonce `Content-Security-Policy`, `X-Content-Type-Options:
nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`,
`Permissions-Policy`, `Cross-Origin-Opener-Policy: same-origin`,
`X-Permitted-Cross-Domain-Policies: none` and (HTTPS or trusted configured proxy HTTPS) HSTS. The CSP is aimed at the
Blade web UI; it does not alter the JSON contract. Pass 34 adds optional CSP report-only mode
(`CSP_REPORT_ONLY` sends `Content-Security-Policy-Report-Only` instead of the enforcing
header) and `TRUSTED_PROXIES` (`config/trustedproxy.php`) for proxy-aware HTTPS/HSTS
detection; no route or JSON contract changes. Pass 35 adds API token expiry
(`SANCTUM_TOKEN_EXPIRATION`, default 43200 minutes = 30 days; `0` disables), `api`-ability
enforcement on authenticated `/api/v1` requests (`abilities:api` after `auth:sanctum`), an
`expires_at` field in the login response, and daily `sanctum:prune-expired --hours=24`
pruning at 02:30; no routes or permissions changed. Pass 20 (F-40) added no routes,
permissions or API changes; database backup encryption/decryption is CLI-only
(`db:backup`, `backup:verify`, `backup:decrypt`) and the platform Backups screen is
web-only. Pass 21 switched new backup encryption to authenticated `IEMSENC2`
AES-256-GCM frames (legacy `IEMSENC1` remains readable) and also added no routes,
permissions or API changes. Pass 22 hardened the web CSP by replacing inline styles with
`public/assets/app.css` classes and setting `style-src 'self'` (no `'unsafe-inline'`); it
also added no routes, permissions or API changes and the JSON contract is unchanged. Pass 23
hardened web accessibility and keyboard navigation (skip links/focusable main, labelled
landmarks, `aria-current="page"` on active sidebar links, mobile sidebar `aria-expanded` and
Escape handling, decorative icon `aria-hidden`, `scope="col"` table headers, accessible
icon-only control names, labelled public verification input, live-region flash/alert roles,
focus-visible/skip-link/reduced-motion styles); it added no routes, permissions or API
changes and the JSON contract is unchanged. Pass 24 followed up accessibility (explicit
labels on GET filter controls, chart `role="img"` names/data tables, mobile sidebar dialog
semantics/focus trap); it added no routes, permissions or API changes and the JSON contract
is unchanged. Pass 25 added labels to 439 previously unlabelled non-GET form controls across
45 Blade views; it added no routes, permissions or API changes and the JSON contract is
unchanged. Pass 26 batched result/attendance aggregates and streamed report CSV exports; it
added no routes, permissions or API changes and the JSON contract is unchanged. Pass 27
added composite query-path indexes (schema-only migration plus coverage test); it added no
routes, permissions or API changes and the JSON contract is unchanged. Pass 28 revokes stored
database sessions, remember tokens and Sanctum API tokens on admin password/2FA resets and
suspension, and revokes other sessions/tokens on profile password changes; disabling own
non-privileged 2FA revokes API tokens while keeping browser sessions. It added no routes,
permissions or API contract changes (the existing token list/revoke endpoints remain the way
clients manage tokens). Pass 29 adds the authenticated web-only profile route
`POST /profile/two-factor/recovery-codes` (password plus TOTP or remaining recovery code,
5 failed attempts/60 s per user+IP under `two-factor-regenerate:`) to replace the 8
recovery codes; it adds no API routes, permissions or JSON changes. Pass 30 adds optional
`limit`/`after_id` cursor paging and a configurable row cap (`AUDIT_EXPORT_MAX_ROWS`) to the
existing web-only `GET /audit/export` CSV route, with `X-IEMS-Export-Limit`,
`X-IEMS-Export-Truncated` and `X-IEMS-Export-Next-After-Id` response headers; it adds no
routes, permissions or API v1/JSON contract changes. Pass 31 adds ZIP/Office archive entry
scanning to the existing upload validation/web upload surfaces (decompressed EICAR/script
checks, blocked entry extensions, unsafe paths, nested/encrypted entry rejection and
`uploads.limits` entry-count/expansion limits); it adds no API routes, permissions or
API v1/JSON contract changes. Pass 32 adds CSP violation report collection: every response
now advertises `report-uri`/`report-to` and `Reporting-Endpoints`, and the unauthenticated,
throttled (60 reports/min/IP), log-only `POST /security/csp-report` endpoint accepts legacy
`application/csp-report` and `application/reports+json` payloads, returning 204 after
validating/sanitising and logging `csp.violation` to the daily `csp` channel (415/400/413 on
unsupported/malformed/oversized or excessive payloads); it adds no API v1 `/api/v1` routes,
permissions or JSON contract changes. Pass 33 adds optional off-site upload of `db:backup`
dumps and sidecars with `--no-offsite` and success/failure audit rows; it adds no web or API
v1 routes, permissions or JSON contract changes. Pass 34 adds optional CSP report-only mode
(`CSP_REPORT_ONLY`) and `TRUSTED_PROXIES` proxy-aware HTTPS/HSTS detection; it adds no web
or API v1 routes, permissions or JSON contract changes. Pass 35 adds API token expiry
(`SANCTUM_TOKEN_EXPIRATION`, default 30 days), `api`-ability enforcement on authenticated
`/api/v1` calls and scheduled expired-token pruning, plus an `expires_at` field in the login
response; it adds no API v1 routes or permissions and role/tenant authorization is
unchanged. Pass 36 narrows K-55 with physical-library renewals
(`POST /library/loans/{loan}/renew`), manual copy status transitions
(`POST /library/copies/{copy}/status`) and DomPDF label sheets (`GET /library/labels`); it
adds no API v1 routes or permissions and the JSON contract is unchanged. Pass 37 narrows
K-55 by adding read-only library API endpoints and portal loan listing:
`GET /api/v1/library/titles` and `/titles/{title}` (`lms.view`),
`GET /api/v1/library/loans` and `/loans/{loan}` (`library.loans.manage`),
`GET /api/v1/portal/student/library-loans` and
`GET /api/v1/portal/parent/children/{student}/library-loans`; it adds no permissions,
roles, migrations or tables and no mutations (replacement fee and daily overdue accrual
remain open as K-55). Pass 38 narrows K-55 with optional per-title replacement fees and
daily overdue accrual: title resources add `replacement_fee` and `accrue_fines_daily`,
loan resources add `accrued_fine_days`, a lost on-loan copy adds the replacement fee to its
`library_fine` invoice, and scheduled `library:accrue-fines` updates the linked invoice in
place; it adds no routes, permissions, roles or tables (one application migration adds the
three library columns) and never verifies payments. Pass 39 adds web-only platform queue
monitoring (`GET /platform/queue`, `POST /platform/queue/{uuid}/retry`, `POST
/platform/queue/{uuid}/forget`, permission `platform.queue.manage`) and no API v1 route,
payload, permission or schema changes. Passes 40-41 add web-only analytics dashboard
aggregate caching and event-driven invalidation with computed-at freshness and a manual
**Refresh now** link (`GET /analytics?refresh=1`, permission `analytics.view`,
`ANALYTICS_CACHE_TTL` default 300 s/`0` disables, live-compute fallback on cache-store
failure; `AnalyticsCacheInvalidator` bumps a per-school cache generation on Eloquent
writes); pass 42 caches `GET /api/v1/analytics/overview` under the same
`ANALYTICS_CACHE_TTL` and per-school generation (key `analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`,
or `.year.none.version.{generation}`), accepts optional `?refresh=1`, keeps existing
payload keys and adds `data.cached` (with `data.generated_at` equal to the payload
`computed_at`), and extends `AnalyticsCacheInvalidator` to 18 models (including
`Course`). No API v1 routes, permissions, migration or table changes (K-63 narrowed).
Pass 43 adds the read-only scheduled `queue:health` command and `oldest_reserved_at`
reporting with no API v1 route, payload, permission or schema changes. Pass 44 caches the
web reports index summary (key `reports.summary.v1...`, same `ANALYTICS_CACHE_TTL` and
generation, `?refresh=1` on the reports page, live fallback on cache-store failure) with no
API v1 route, payload, permission or schema changes; CSV report exports remain streaming
live/uncached (K-63). Pass 45 hardens the custom CSS contrast palette (`public/assets/app.css`)
and adds WCAG AA contrast regression tests with no API v1 route, payload, permission or
schema changes. Pass 46 adds a MariaDB 10.11 CI `database` job (migrations, seeders and full
suite) and a portable in-memory backup test with no API v1 route, payload, permission or
schema changes. Pass 47 adds the web-only exam marks CSV import wizard (6 web routes under
the existing `exams.marks` permission) with no API v1 route, payload, permission or schema
changes. Pass 48 adds the web-only guardians CSV import wizard (6 web routes under the
existing `guardians.manage` permission) with no API v1 route, payload, permission or schema
changes. Pass 49 adds the web-only custom report builder (8 web routes under `reports.view`,
`reports.export` and the new `reports.custom` permission, local CSV snapshots and the
scheduled `reports:run-scheduled` command) with no API v1 route, payload or schema changes;
the new `reports.custom` permission does not alter API tokens' existing ability checks. Pass 50
adds opt-in scheduled report snapshot delivery by email CSV attachment and/or off-site disk
upload (`REPORT_OFFSITE_DISK`/`REPORT_OFFSITE_PATH`) to the existing `reports:run-scheduled`
command with honest statuses and audits, plus one `report_definitions` migration; it adds no
API v1 route, payload or permission changes. Pass 51 adds web-only explicit finance adjustment
ledger records (2 web routes under `finance.view`/new `finance.adjust`, one
`finance_adjustments` migration, explicit entries with source caps and audits that never
mutate payments, receipts, refunds, scholarships or invoice balances/status); it adds no API
v1 route or payload changes, and the new `finance.adjust` permission does not alter API
tokens' existing ability checks. Pass 52 adds the local Abadir demo seeder and seeded-data
regressions with no API v1 route, payload, permission or schema changes. Pass 53 adds
web-only exam-paper upload/download/delete (3 routes), Aiken question import (1 route) and
SCORM 1.2/H5P lesson packages (5 authenticated routes plus the token-authorised
`GET /lms/packages/{package}/runtime/{token}/{path?}` runtime asset route), alongside one
migration extending `exams` and creating `lms_packages`/`lms_package_attempts`; it adds no
API v1 route or payload changes and no permission changes (reusing `exams.create`,
`exams.view`, `question_bank.manage`, `lms.courses.create` and `lms.view`). Pass 54 adds
the public `GET /api/v1/openapi.json` OpenAPI 3.1.0 contract endpoint (built from registered
`api.v1.*` routes by `OpenApiSpecification`), raising API v1 routes to 54 and total
non-vendor routes to 374; it adds no migration, table, permission, role, dependency,
config/env key, view or payload change, and the existing API v1 operations are unchanged.
Pass 55 adds no routes, payloads, permissions, schema or config keys:
`public/assets/iems-api-client.js` is a static browser SDK mirroring the 54 operations, and
`public/manifest.webmanifest`, `public/sw.js`, `public/offline.html` and
`public/assets/pwa/*` are static PWA assets (the service worker registers on HTTPS/localhost
and never caches API responses or authenticated HTML). Pass 56 (item analysis verification)
and pass 57 (course publication approval and messaging recipient restrictions) add no API v1
route or payload changes; pass 58 (parent monitoring portal breadth and guardian boundaries)
also adds no API v1 route or payload change, only 9 child-scoped parent portal web routes
(329 web at pass 58), and the `GET /messages/create?to=` prefill respects
`MessageRecipientService`. Pass 57 adds migration
`2026_12_25_042212_add_publication_approval_to_courses_table` (courses approval columns)
and moves the `lms.courses.publish` grant from `instructor` to `principal` (catalogue remains
89 permissions / 17 roles); pass 58 changes no schema or permission. Pass 59 adds migration
`2026_12_25_070000_add_billing_policy_and_reporting_support.php` (`fee_exemptions` plus
optional-course pricing, fee-structure effective date and invoice category/course/discount/
scholarship columns; 30 migrations, 96 tables), adds 4 fee-exemption web routes
(`finance.exemptions.index/store/toggle/destroy` under existing `finance.manage`; 333 web,
390 non-vendor routes total), and changes no API v1 route, permission or role; `GET
/api/v1/portal/student/courses` gains additive `lms_fee_status`, `lms_policy` and per-course
`access` fields. Pass 60 adds 3 web routes (`analytics.students.index`, `analytics.students.show`
under `analytics.view`/`throttle:analytics`; `attendance.reports.export` under
`attendance.reports`/`throttle:exports`, `format=csv|pdf`, unknown format 404; 336 web, 393
non-vendor routes total), changes no schema (still 30 migrations, 96 tables), no permission or
role (still 89/17) and no API v1 route or payload. Pass 61 adds 3 web routes
(`analytics.comparison`, `platform.reports.comparison`, `platform.reports.predictions`;
339 web, 396 non-vendor routes total), expands `/analytics` and `POST /analytics/predict`
with historical regression metadata/charts/diagnostics/forecasts and adds comparison views,
adds migration `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extending
`predictive_models`/`predictions` (31 migrations = 28 application + 3 framework, 96 tables),
and changes no permission, role (still 89/17) or API v1 route/payload; a follow-up CI fix
migration `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php` widens
`predictions.split` for forecast labels (32 migrations = 29 application + 3 framework, 96
tables; CI run `51942463574` on commit `d8da04c` passed all four jobs). Pass 62 adds 7 web
routes (`analytics.monitoring`, `platform.reports.monitoring`, `indicators.definitions.index`,
`indicators.definitions.store/update/destroy/restore`; 346 web, 403 non-vendor routes total),
adds the educational M&E dashboard and configurable indicator definitions, adds migration
`2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php` extending
`educational_indicators` and creating `indicator_definitions` (33 migrations = 30
application + 3 framework, 97 tables), and changes no permission, role (still 89/17) or API
v1 route/payload. Pass 63 adds 1 web route and 1 API v1 route (`POST /attendance/sync` and
`POST /api/v1/attendance/sync`, both under `can:attendance.mark`; 347 web, 55 API v1, 405
non-vendor routes total), adds migration
`2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php` (`attendance_sessions.revision`
and `attendance_sync_submissions`; 34 migrations = 31 application + 3 framework, 98 tables),
adds the sync operation and conflict/response schemas to the OpenAPI contract and SDK (55
operations), and changes no permission or role (still 89/17). Pass 64 changes no web or API
v1 route/payload, permission, role or schema (405 routes, 89/17, 34 migrations / 98 tables)
and adds only progressive mobile-table enhancement in `public/assets/app.js`/`app.css`. Pass
65 likewise changes no web or API v1 route/payload, permission, role or schema (405 routes,
89/17, 34 migrations / 98 tables) and adds only the server-rendered empty-state
illustrations and school onboarding checklist described in §8.7.

Pass 66 adds 1 web route `POST /finance/invoices/bulk` (`finance.invoices.bulk`,
`can:finance.manage`) for bulk invoice due-date updates (406 routes, 89/17, 34 migrations / 98
tables) and changes no API v1 route or payload (still 55 operations).

Pass 68 adds 3 web routes for queued report-card/transcript PDF exports (409 routes = 351 web
+ 55 API v1 + 2 callbacks + 1 CSP report) and migration
`2026_12_27_102855_create_pdf_exports_table.php` creating `pdf_exports` (35 migrations = 32
application + 3 framework, 99 tables, 156 Blade views), while changing no API v1 route,
payload or OpenAPI/SDK operation (still 55 operations), permission/role (still 89/17),
dependency or config/env key.

Pass 69 adds 1 web route `GET /results/roster/export` (`results.roster.export`,
`can:results.view` + `throttle:exports`) for Excel/PDF transcript-preparation roster exports
(410 routes = 352 web + 55 API v1 + 2 callbacks + 1 CSP report; 35 migrations / 99 tables
unchanged; 157 Blade views) and local-only demo seeders, while changing no API v1 route,
payload or OpenAPI/SDK operation (still 55 operations), permission/role (still 89/17),
schema, dependency or config/env key.

## 2. Authentication model

**Web session**

- Session cookie based (`web` middleware), CSRF token required for all state-changing
  requests (`_token` field or `X-CSRF-TOKEN` header).
- Sign-in: `POST /login` with `login` (username or email) and `password`.
- Two-factor authentication (F-34): when 2FA is enabled, a valid password does not create an
  authenticated session; the user is redirected to `GET /two-factor/challenge` and must
  submit `code` (6-digit TOTP or a recovery code) to `POST /two-factor/challenge` (5
  attempts/60 s per user+IP). `remember` and forced-password-change redirects are
  preserved. Privileged roles (`super_admin`, `multi_school_admin`, `school_admin`,
  `principal`, `vice_principal`, `academic_director`, `registrar`, `exam_officer`,
  `finance_officer`, `hr_officer`, `ict_admin`, and any platform-scoped role) without 2FA
  are redirected to `/profile/two-factor` after sign-in until they enrol, except profile
  password/2FA and logout routes.
- Credential/session lifecycle (pass 28): a successful profile password change regenerates
  the current session and revokes every other database session, the remember token and all
  API tokens; disabling own non-privileged 2FA revokes API tokens but keeps browser sessions.
  Admin password resets, admin 2FA resets and suspension revoke the target user's database
  sessions, remember token and API tokens. `POST /logout` remains available while a forced
  password change is pending. Pass 29 adds self-service recovery-code regeneration at
  `POST /profile/two-factor/recovery-codes`: enabled accounts confirm `current_password`
  plus a valid TOTP or remaining recovery code, the 8 old codes stop working immediately,
  the TOTP secret is unchanged, the new codes are flashed once, and a failed code is
  throttled at 5 attempts/60 s per user+IP (`two-factor-regenerate:`).
- Sign-out: `POST /logout`.
- Unauthenticated browser requests redirect to `/login`; JSON requests receive 401/419 as
  appropriate.
- Users with `must_change_password` are redirected to `/profile` until they change it.
- Suspended users are logged out by `ResolveTenant` and redirected with an error.

**API bearer token**

- Sign-in: `POST /api/v1/auth/login` with `login` (username or email), `password`, optional
  `device_name` and `two_factor_code` (required when the account has 2FA enabled). Returns
  a Sanctum personal access token (`token_type: Bearer`, `token`, `expires_at`, `user`)
  once; `expires_at` is an ISO-8601 timestamp derived from `SANCTUM_TOKEN_EXPIRATION`
  (minutes, default `43200` = 30 days; `0` disables expiry and returns `null`). Login is
  limited to 5 attempts per minute per `login|ip` (`api-auth`). Privileged accounts without
  2FA receive `403` asking them to enrol through the web interface. 2FA-enabled accounts
  without a code or with an invalid code receive `422` on `two_factor_code`; failed
  verification is throttled at 5 attempts per 60 seconds per user+IP (`api-two-factor:`).
  No token is issued on failure.
- Send `Authorization: Bearer <token>` on every other endpoint. Requests without a valid
  token, with an expired token, or with a revoked token receive `401`.
- Tokens are stored hashed in `personal_access_tokens`. `POST /api/v1/auth/logout` revokes
  the current token, `POST /api/v1/auth/logout-all` revokes every token for the user,
  `GET /api/v1/auth/tokens` lists the user's tokens with `abilities`, `last_used_at`,
  `expires_at` and `current` (never the plaintext), and
  `DELETE /api/v1/auth/tokens/{token}` revokes one token owned by the user.
- Login-issued tokens carry the `api` ability. Every authenticated `/api/v1` route enforces
  `abilities:api` (Sanctum `CheckAbilities`), so a token without the `api` ability receives
  `403`; the ability check is in addition to (never instead of) the user's
  roles/permissions and school context. A token cannot exceed its user's permissions.
  Tokens expired for more than a day are removed daily at 02:30 by
  `sanctum:prune-expired --hours=24`; active tokens are retained.
- Suspended users are rejected at login (422 validation error) and on every request with
  `401`; a suspended school blocks non-platform users at login.
- Users with `must_change_password` receive `403` at login (and on existing tokens until
  the password is changed through the web interface).
- **School context:** school-linked users are resolved to their school (or role-linked
  school). Platform administrators have no implicit school context; they must send
  `X-School-Id: <school id>` to act inside a school. An unknown or inactive `X-School-Id`
  returns `404`. School-scoped endpoints called without a school context return `403`.
  Students/parents with no school on the user record resolve through their linked student
  or guardian records; tenant-scoped queries enforce `school_id`, so cross-school route
  bindings return `404`.

## 3. Conventions

| Item | Convention |
| --- | --- |
| Base URL (local XAMPP) | `http://localhost/iems/public` |
| Web content type (forms) | `application/x-www-form-urlencoded` or `multipart/form-data` |
| Web success | 302 redirect to a named route with `success`/`warning` flash |
| Web validation failure | 302 back with `errors` bag and old input |
| API base path | `/api/v1` |
| API content type | `application/json` (send `Accept: application/json`) |
| API success | JSON body (`data`, or `data` + `links`/`meta` for paginated collections); create returns `201` |
| API validation failure | `422` with `message` and `errors` object |
| API rate limits | `api`: 60 requests/minute per user/IP; login also `api-auth`: 5/minute keyed by login + IP; 2FA verification failures throttled 5/60 s per user+IP (`api-two-factor:` API, `two-factor:` web challenge, `two-factor-regenerate:` profile recovery-code regeneration); `429` when exceeded |
| Authorization failure | 403 (HTML error page or JSON) |
| Missing or cross-tenant record | 404 |
| Locked register | 423 |
| Unprocessable state (e.g. same-year promotion) | Redirect back with `error` flash; 422 in a few `abort_if` paths; API returns 409 for already-paid invoices / locked states |
| Pagination | Web `?page=N`; API `?page=N&per_page=N` (1–100, default 25 where paginated) |

## 4. Public endpoints (no authentication)

| Method | URI | Name | Response |
| --- | --- | --- | --- |
| GET | `/` | `public.home` | Active schools, counts, public announcements |
| GET | `/schools/{slug}` | `public.school` | School profile, counts, announcements, public courses; 404 if inactive |
| GET | `/verify/{number}` | `public.verify` | Certificate lookup page; always 200 with valid/not-found state. Matches `Certificate.verification_number` first, then `CourseCertificate.certificate_number` or `CourseCertificate.verification_code` |

## 5. Authentication and profile

| Method | URI | Name | Input |
| --- | --- | --- | --- |
| GET | `/login` | `login` | — |
| POST | `/login` | `login.attempt` | `login` (username or email), `password`, `remember`; redirects to `/two-factor/challenge` when 2FA is enabled |
| GET | `/two-factor/challenge` | `two-factor.challenge` | Guest; pending 2FA challenge form (expired/suspended/school-inactive pending sessions return to login with an error) |
| POST | `/two-factor/challenge` | `two-factor.verify` | Guest; `code` (6-digit TOTP or recovery code); throttled 5 attempts/60 s per user+IP; completes login, audits, preserves `remember` and forced-password-change redirect |
| POST | `/logout` | `logout` | — |
| GET | `/notifications` | `notifications.index` | Authenticated user's own in-app notifications; optional `filter=unread`; paginated (20) with unread/total counts |
| POST | `/notifications/read-all` | `notifications.read-all` | Marks all of the authenticated user's unread notifications as read |
| GET | `/notifications/{notification}/open` | `notifications.open` | Owner-only; marks read and redirects to a safe internal `url` (must start with `/` and not `//`), otherwise falls back to the inbox |
| POST | `/notifications/{notification}/read` | `notifications.read` | Owner-only; marks one notification read |
| GET | `/profile` | `profile.edit` | — |
| PUT | `/profile` | `profile.update` | `name`, `email` (unique ignoring self), `phone?`; privileged fields (role/status/school) are ignored; writes audit `profile.updated` |
| GET | `/profile/password` | `profile.password.edit` | Forced-change page when `must_change_password` |
| PUT | `/profile/password` | `profile.password.update` | `current_password`, `password` (min 10, letters + numbers, confirmed) |
| GET | `/profile/two-factor` | `profile.two-factor.edit` | Two-factor setup/status screen; when pending, shows QR SVG, manual secret, provisioning URI and confirmation form |
| POST | `/profile/two-factor/setup` | `profile.two-factor.setup` | `current_password`; generates a new pending secret (requires password confirmation), audits `auth.two_factor_setup_started` |
| POST | `/profile/two-factor/confirm` | `profile.two-factor.confirm` | `code` (6-digit TOTP); confirms pending secret, enables 2FA, flashes 8 one-time recovery codes, audits `auth.two_factor_enabled` (failures audited `auth.two_factor_confirm_failed`) |
| DELETE | `/profile/two-factor` | `profile.two-factor.disable` | `current_password`; disables 2FA for non-privileged accounts only (privileged accounts are refused), audits `auth.two_factor_disabled` |
| POST | `/profile/two-factor/recovery-codes` | `profile.two-factor.recovery-codes` | Enabled accounts only; `current_password` plus `code` (valid TOTP or remaining recovery code; recovery codes are consumed, TOTP replay-protected); replaces all 8 recovery codes, invalidates old codes, keeps the TOTP secret, flashes new codes once; failed codes throttled at 5 attempts/60 s per user+IP (`two-factor-regenerate:`); audits `auth.two_factor_recovery_codes_regenerated` / `auth.two_factor_recovery_codes_regenerate_failed` |
| GET | `/student/dashboard` | `student.dashboard` | Student landing page |
| GET | `/parent/dashboard` | `parent.dashboard` | Parent landing page |
| GET | `/dashboard` | `dashboard` | Redirects by role/context |

Name/email/phone can be edited via `PUT /profile` (`profile.update`); the password is changed
separately via `profile.password.update` (clears `must_change_password` and writes an audit
row). Two-factor setup and disable both require `current_password`; recovery codes are
bcrypt-hashed in an encrypted column and shown once after confirmation; pass 29 adds
`POST /profile/two-factor/recovery-codes` to regenerate them after password plus TOTP or
remaining recovery-code confirmation (available to privileged enabled accounts too).
Privileged accounts cannot disable 2FA in the profile.

## 6. Platform administration

All routes are prefixed `/platform` and require platform permissions.

| Method | URI | Name | Permission | Notes |
| --- | --- | --- | --- | --- |
| GET | `/platform/dashboard` | `platform.dashboard` | platform dashboard | Cross-school summary |
| GET | `/platform/schools` | `platform.schools.index` | `platform.schools.view` | List/filter schools |
| GET/POST | `/platform/schools/create`, `/platform/schools` | `platform.schools.create/store` | `platform.schools.manage` | Registration; returns temporary password once |
| GET/PUT | `/platform/schools/{school}`, `/platform/schools/{school}/edit` | `platform.schools.show/update/edit` | `platform.schools.view` / `manage` | Profile |
| PATCH | `/platform/schools/{school}/status` | `platform.schools.status` | `platform.schools.manage` | Activate/suspend school |
| GET | `/platform/context/{school?}` | `platform.context` | platform admin | Enter a school context (`active_school_id`); omit `{school}` to exit to platform-wide mode |
| GET | `/platform/reports` | `platform.reports.index` | `platform.reports.view` | Cross-school aggregates (throttled `reports`: 30/min) |
| GET | `/platform/reports/comparison` | `platform.reports.comparison` | `platform.reports.view` | Pass 61: multi-school observed comparison across attendance, examination, progression (excluded when a term is selected), LMS engagement and course completion; matches shared academic year/term names, defaults to all periods, supports school/period filters and returns 403 for school-scoped admins (throttled `reports`: 30/min) |
| GET | `/platform/reports/predictions` | `platform.reports.predictions` | `platform.reports.view` | Pass 61: each school's latest independently trained model's stored school-level forecast with an estimated-not-observed disclaimer and honest empty states; no cross-school model training; 403 for school-scoped admins (throttled `reports`: 30/min) |
| GET | `/platform/reports/monitoring` | `platform.reports.monitoring` | `platform.reports.view` | Pass 62: cross-school educational M&E dashboard evaluating the 18 built-in indicators per school for the selected academic year/term (school-defined thresholds shown as reporting aids, honest no-data states); 403 for school-scoped admins (throttled `reports`: 30/min) |
| GET | `/platform/backups` | `platform.backups.index` | `backups.manage` (also requires platform access) | Lists database dumps and files archives with size, timestamp, encryption flag and SHA-256 sidecar preview; switches and commands hint |
| GET | `/platform/backups/{filename}` | `platform.backups.download` | `backups.manage` (also requires platform access) | Streams a stored `iems-*` backup (`.sql`, `.sqlite`, `.zip`, `.zip.enc`) after path containment check; writes `system.backup_downloaded` audit; missing/unsafe names return 404 |
| GET | `/platform/queue` | `platform.queue.index` | `platform.queue.manage` | Platform-only queue health for the configured queue connection/failed driver: database pending/reserved/delayed counts and oldest waiting/oldest reservation times from `jobs`, failed count/latest failure and 50 recent failed jobs from `failed_jobs` with sanitised/truncated first exception lines only (no payloads/traces); non-database/unsupported drivers show honest warnings and `n/a`; shows `queue:health` cadence/options (pass 43; scheduled every 15 minutes, read-only `Log::warning` codes-only output, JSON/text, failure exit only with `--fail-on-warning`) |
| POST | `/platform/queue/{uuid}/retry` | `platform.queue.retry` | `platform.queue.manage` | Requeues the stored failed-job payload on its configured connection/queue with `attempts` reset to 0 and expired `retryUntil` cleared; invalid JSON, unknown/`sync` connections and push failures leave the failed row intact; deletes the failed row only on success; audits `system.queue_job_retried`; missing UUID 404; a queue worker is still required |
| POST | `/platform/queue/{uuid}/forget` | `platform.queue.forget` | `platform.queue.manage` | Deletes only the failed-job record, audits `system.queue_job_forgotten`; missing UUID 404 |
| GET/POST | `/platform/settings` | `platform.settings.index/update` | `platform.settings.manage` (also requires platform access) | Platform name, support email/phone and maintenance notice stored in `system_settings`; audits `platform.settings_updated`. The layout uses `platform_name` in page titles and shows `maintenance_notice` as a banner to every signed-in user when non-empty |

Registration payload (key fields): `name`, `code` (unique, ≤40), `type`, `region`, `city`,
`address`, `telephone`, `official_email`, `principal_name`,
`admin_name`, `admin_email`, `admin_username?`, `admin_phone?`, `admin_password?`.
Omitting `admin_password` returns a generated temporary password and forces a change at first
login.

## 7. School workspace

All routes below require `auth` plus the listed permission. Tenant scope is applied
automatically.

### 7.1 Dashboard, academics, timetable

| Method | URI | Name | Permission |
| --- | --- | --- | --- |
| GET | `/school/dashboard` | `school.dashboard` | school.dashboard.view |
| GET | `/teacher/dashboard` | `teacher.dashboard` | school.dashboard.view |
| GET/POST | `/academic` | `academic.index/store` | academic.view / academic.manage |
| GET/POST | `/timetable` | `timetable.*` | timetable.view / timetable.manage |
| GET | `/timetable/pdf` | `timetable.pdf` | timetable.view (pass 74 printable timetable PDF with titled teachers) |
| GET | `/timetable/substitutions` | `timetable.substitutions.index` | timetable.view (date/section filters) |
| POST | `/timetable/substitutions` | `timetable.substitutions.store` | timetable.substitutions |
| POST | `/timetable/substitutions/{substitution}/assign` | `timetable.substitutions.assign` | timetable.substitutions |
| DELETE | `/timetable/substitutions/{substitution}` | `timetable.substitutions.destroy` | timetable.substitutions |

Timetable substitution payload: `timetable_session_id`, `date` (`Y-m-d` inside the session's
academic year and matching its weekday; the session must have a regular teacher), optional
`substitute_teacher_id` (same-school active teacher other than the absent teacher and free of
overlapping regular/substitution periods) and optional `reason` (max 255). `assign` takes
`substitute_teacher_id`; `store`/`assign` reject conflicts with message on the relevant field.
`timetable.substitutions.index` returns 200 with the current weekday sessions and recorded
substitutions; cross-school records return 404 on assign/destroy.

Grade payload: `name` (required, max 60) and `level` (required integer between 7 and 12;
unique per school). Levels below 7 or above 12 are rejected with a `level` validation error
on both create and update.

### 7.2 Students and guardians

| Method | URI | Name | Permission |
| --- | --- | --- | --- |
| GET | `/guardians` | `guardians.index` | guardians.view (pass 81 dedicated guardian directory; search/filters/stats scoped to local student links) |
| GET | `/guardians/{guardian}` | `guardians.show` | guardians.view (pass 81 guardian profile with local student links and review-only archived/merged history) |
| GET | `/guardians/create`, `/guardians/{guardian}/edit` | `guardians.create`, `guardians.edit` | guardians.manage (pass 81 create/edit forms) |
| POST/PUT | `/guardians`, `/guardians/{guardian}` | `guardians.store`, `guardians.update` | guardians.manage (pass 81 contact normalization/validation; create refuses duplicate global phone; phone change resets verification) |
| POST | `/guardians/{guardian}/verify`, `/guardians/{guardian}/unverify` | `guardians.verify`, `guardians.unverify` | guardians.manage (pass 81 idempotent phone verification toggles) |
| POST | `/guardians/{guardian}/account` | `guardians.account` | guardians.manage (pass 81 idempotent parent portal account provisioning; requires a current active student link in the school) |
| POST | `/guardians/{guardian}/students` | `guardians.students.store` | guardians.manage (pass 81 link guardian to active same-school student with primary/emergency flags) |
| DELETE | `/guardians/{guardian}/students/{student}` | `guardians.students.destroy` | guardians.manage (pass 81 unlink; archived/merged links are review-only) |
| GET | `/students` | `students.index` | students.view |
| GET | `/students/roster` | `students.roster` | students.view (pass 78 printable/filterable authoritative master roster) |
| GET | `/students/roster/export` | `students.roster.export` | students.view + students.export + `throttle:exports`; `format=csv|xlsx|pdf`, same roster filters (pass 78) |
| GET | `/students/duplicates` | `students.duplicates` | students.view + students.merge (pass 79 duplicate candidate review) |
| GET | `/students/duplicates/preview` | `students.merge.preview` | students.view + students.merge (`source_student_id`, `target_student_id`; non-mutating preview) |
| POST | `/students/merge` | `students.merge` | students.view + students.merge (`source_student_id`, `target_student_id`, nullable `reason` max 500, accepted `confirm_merge`; controlled merge) |
| GET/POST | `/students/create/form`, `/students` | `students.create/store` | students.create |
| GET | `/students/export` | `students.export` | students.export |
| GET | `/students/import` | `students.import.form` | students.import (upload screen; `?token=` resumes mapping/preview) |
| GET | `/students/import/template` | `students.import.template` | students.import (CSV template download) |
| POST | `/students/import/analyze` | `students.import.analyze` | students.import (`file`, `academic_year_id`; stores a private per-user token and redirects to mapping) |
| POST | `/students/import/preview` | `students.import.preview` | students.import (`token`, `mapping[]`; dry-run only, saves preview summary/sample) |
| POST | `/students/import/confirm` | `students.import.confirm` | students.import (`token`; requires stored preview, imports valid rows, audits `student.imported`) |
| GET | `/students/import/{token}/errors` | `students.import.errors` | students.import (CSV error report for invalid preview rows) |
| POST | `/students/import` | `students.import` | students.import (legacy direct import; auto-maps headers through the same service) |
| GET/PUT | `/students/{student}`, `/students/{student}/edit` | `students.show/update/edit` | students.view / students.edit |
| DELETE | `/students/{student}` | `students.archive` | students.delete (archives the student; no hard delete) |
| GET | `/students/{student}/photo`, `/students/{student}/id-card` | `students.photo/id-card` | students.view (photo route resolves archived/trashed historical students; pass 78) |
| GET | `/students/{student}/registration-form` | `students.registration-form` | students.view (pass 76 printable registration form) |
| POST | `/students/{student}/transfer` | `students.transfer` | students.edit (pass 76 transfer workflow) |
| GET | `/students/{student}/id-card/pdf` | `students.id-card.pdf` | students.view (pass 77 printable ID card PDF) |
| POST | `/students/{student}/enrollment` | `students.enrollment.store` | students.edit |
| POST | `/students/{student}/account` | `students.account` | students.edit |
| POST | `/students/{student}/guardians` | `students.guardians.store` | guardians.manage |
| DELETE | `/students/{student}/guardians/{guardian}` | `students.guardians.destroy` | guardians.manage |
| POST | `/students/{student}/guardians/{guardian}/verify` | `students.guardians.verify` | guardians.manage |
| POST | `/students/{student}/guardians/{guardian}/account` | `students.guardians.account` | guardians.manage |

Admission payload (required unless noted): `first_name`, `last_name`, `gender`,
`academic_year_id`, `grade_level_id`; optional `middle_name`, `date_of_birth`, address fields,
`section_id`, `roll_number`, `admission_category`, `previous_school`, `previous_grade`,
`sociodemographic`, `support_needs`, `registration_number` (nullable, trimmed and unique per
school including soft-deleted students; falls back to `student_number` for display),
`guardian_name`, `guardian_phone`, `guardian_relationship`, `guardian_verified`,
`confirm_duplicate`.
`guardian_name`, `guardian_phone` and `guardian_relationship` are required by the current
form validation.

### 7.3 Teachers and staff

| Method | URI | Name | Permission |
| --- | --- | --- | --- |
| GET/POST/PUT | `/teachers`, `/teachers/create`, `/teachers/{teacher}` | `teachers.index/store/update/create/show` | teachers.view / teachers.manage |
| POST | `/teachers/{teacher}/account` | `teachers.account` | teachers.manage |
| POST | `/teachers/{teacher}/assignments` | `teachers.assignments.store` | teachers.manage |
| DELETE | `/teachers/assignments/{assignment}` | `teachers.assignments.destroy` | teachers.manage |
| GET/POST/PUT | `/staff`, `/{staff}` | `staff.index/store/update` | staff.view / staff.manage |
| GET | `/staff/attendance` | `staff.attendance.index` | staff.view |
| POST | `/staff/attendance` | `staff.attendance.store` | staff.manage (423 when the date is locked) |
| POST | `/staff/attendance/lock` | `staff.attendance.lock` | staff.attendance.lock |
| GET | `/staff/attendance/corrections` | `staff.attendance.corrections` | staff.view |
| POST | `/staff/attendance/records/{record}/corrections` | `staff.attendance.corrections.store` | staff.attendance.correct |
| POST | `/staff/attendance/corrections/{correction}/review` | `staff.attendance.corrections.review` | staff.attendance.approve |
| GET | `/staff/leave` | `staff.leave.index` | staff.view |
| POST | `/staff/leave` | `staff.leave.store` | staff.manage |
| POST | `/staff/leave/{leaveRecord}/review` | `staff.leave.review` | staff.manage |

Staff attendance payload: `date` (required, not future), `statuses[staff_id]` (required array,
values `present|late|half_day|on_leave|absent`), `remarks[staff_id]?`. Only active staff of
the active school can be marked; saving the same date updates existing rows while the date is
unlocked, and aborting with 423 once the date is locked. `POST /staff/attendance/lock` takes
`date` (required, not future, must already have marked records; 422 when empty or already
locked), records `staff_attendance_locks` and audits `staff.attendance_locked`.

Staff attendance correction payload: `new_status` (`present|late|half_day|on_leave|absent`),
`new_remarks?`, `reason` (required). Requests are accepted only for records on locked dates,
must change the status or remarks, and reject a second pending request for the same record
(422); each request is audited (`staff.attendance_correction_requested`). Review payload:
`decision` (`approved|rejected`), `review_remarks?`. Only pending requests can be reviewed
(422 otherwise) and cross-school records return 404; review is audited
(`staff.attendance_correction_reviewed`), approval updates the `staff_attendance` row's status
and remarks in a transaction, and rejection leaves the record unchanged. The corrections
screen lists `pending|approved|rejected|all` via `?status=`.

Leave payload: `staff_id` (required, active staff in the active school), `type`
(`annual|sick|maternity|paternity|unpaid|study|other`), `start_date`, `end_date`
(on/after start), `reason?`. New requests start `pending`; review payload is `decision`
(`approved|rejected`) and only pending requests can be reviewed (422 otherwise). Approving a
request marks staff attendance as `on_leave` for every unlocked date in the range in the same
transaction (creating missing rows and updating existing rows for those dates with the
remark `Approved {type} leave (auto-marked)`); locked dates are skipped and reported in the
flash message/audit, and rejected requests do not touch attendance.

### 7.4 Attendance and SMS

| Method | URI | Name | Permission |
| --- | --- | --- | --- |
| GET | `/attendance/mark` | `attendance.mark` | attendance.mark |
| POST | `/attendance` | `attendance.store` | attendance.mark |
| POST | `/attendance/sync` | `attendance.sync` | attendance.mark (JSON; pass 63 offline sync) |
| GET | `/attendance/sessions` | `attendance.sessions` | attendance.view |
| GET | `/attendance/sessions/{session}` | `attendance.sessions.show` | attendance.view |
| POST | `/attendance/sessions/{session}/lock` | `attendance.sessions.lock` | attendance.lock |
| GET | `/attendance/corrections` | `attendance.corrections` | attendance.view |
| POST | `/attendance/records/{record}/corrections` | `attendance.corrections.store` | attendance.correct |
| POST | `/attendance/corrections/{correction}/review` | `attendance.corrections.review` | attendance.approve |
| GET | `/attendance/reports` | `attendance.reports` | attendance.reports |
| GET | `/sms` | `sms.index` | sms.view |
| GET | `/sms/{outbox}` | `sms.show` | sms.view |
| POST | `/sms/{outbox}/retry` | `sms.retry` | sms.retry |
| POST | `/sms/{outbox}/cancel` | `sms.cancel` | sms.retry |
| GET | `/sms/campaigns` | `sms.campaigns.index` | sms.view |
| GET/POST | `/sms/campaigns/create`, `/sms/campaigns` | `sms.campaigns.create/store` | sms.campaigns |
| GET | `/sms/campaigns/preview` | `sms.campaigns.preview` | sms.campaigns |
| GET | `/sms/campaigns/{campaign}` | `sms.campaigns.show` | sms.view |
| POST | `/sms/campaigns/{campaign}/dispatch` | `sms.campaigns.dispatch` | sms.campaigns |
| DELETE | `/sms/campaigns/{campaign}` | `sms.campaigns.destroy` | sms.campaigns |

Attendance payload: `section_id` (required), `subject_id?`, `date` (required, not future),
`session_label?`, `remarks[student_id]?`, `statuses[student_id]` (required array, values
`present|absent|late|excused`).

Offline attendance sync (`POST /attendance/sync`, `attendance.sync`, `can:attendance.mark`;
same payload/response contract as the API v1 route in §8.3): the mark page embeds hidden
`base_revision`/`base_session_id` from the current session and loads external
`public/assets/attendance-offline.js`. The script queues one register per school+user in
`localStorage` (`iems.attendance.queue.v1.<school>-<user>`), sends CSRF-protected JSON to
`/attendance/sync`, flushes on reconnect/page load, updates the hidden revision/session
fields after sync, redirects to the session page after an immediate online save, and retains
conflict/failed entries with an explicit "Discard offline entry" action. Online web saves
(`attendance.store`), locks and approved corrections increment `attendance_sessions.revision`
so stale offline captures conflict rather than overwrite newer data. Web registration
requires `attendance.mark`; unprivileged teachers must have a matching teacher profile and
section/subject assignment, and section-wide marking for privileged staff is inferred from
`attendance.approve`, `attendance.lock` or `school.settings.manage`.

SMS campaign payload: `name` (required, ≤150), `body` (required, ≤1000), `audience`
(`parents|teachers|staff|students`), optional filters `grade_level_id`, `section_id`
(must belong to selected grade), `guardian_scope` (`all|primary`), `verified_only`,
`student_status` (`active|all`), `staff_status` (`active|all`), and `action`
(`send|draft|schedule`, default `send`). `action=schedule` requires a future `scheduled_at`
(`Y-m-d\TH:i` or valid date string, interpreted in `APP_TIMEZONE`, default UTC); the campaign
is stored with status `scheduled` and no outbox rows until due. `GET /sms/campaigns/preview`
returns JSON with `total`, up to 100 `recipients`, `truncated`, `duplicates_skipped`,
`missing_phone`, `invalid_phone`, normalized `filters`, optional SMS `analysis` (GSM-7/UCS-2
characters, encoding, segments) and `limits` (`enabled`, `max_recipients`, `daily_limit`,
`queued_today`, `remaining_today`) for the active school. Sending, scheduling, draft dispatch
(`POST /sms/campaigns/{campaign}/dispatch`) and scheduled dispatch enforce the school's
campaign switch and limits (validation error when blocked); deleting a `scheduled` campaign
cancels it, and `scheduled` campaigns can be dispatched early. Dispatch queues recipient
`notification_outbox` rows (`sms.campaign`) and processes them through the school's provider
`sendBulk` contract; sandbox returns `sandbox_accepted` and `delivered` only arrives via the
signed callback. `php artisan sms:dispatch-scheduled` (scheduled every minute) queues due
`scheduled` campaigns, deferring `disabled`/`daily_limit` blockers and failing permanent
blockers with `failure_reason`. Campaigns have no `/api/v1` endpoints in this release.

### 7.5 Examinations, results, promotion, certificates

| Method | URI | Name | Permission |
| --- | --- | --- | --- |
| GET | `/exams` | `exams.index` | exams.view |
| GET/POST | `/exams/create`, `/exams` | `exams.create/store` | exams.create |
| GET | `/exams/{exam}` | `exams.show` | exams.view |
| POST | `/exams/{exam}/marks` | `exams.marks.store` | exams.marks |
| POST | `/exams/{exam}/marks/correct` | `exams.marks.correct` | exams.correct (pass 75 audited correction of published/locked marks with old/new history, reason and approval entry) |
| POST | `/exams/{exam}/submit` | `exams.submit` | exams.marks |
| POST | `/exams/{exam}/approve` | `exams.approve` | exams.approve |
| POST | `/exams/{exam}/publish` | `exams.publish` | exams.publish |
| POST | `/exams/{exam}/lock` | `exams.lock` | exams.lock |
| GET | `/exams/{exam}/invigilation` | `exams.invigilation.index` | exams.view |
| POST | `/exams/{exam}/invigilation` | `exams.invigilation.store` | exams.invigilation |
| DELETE | `/exams/{exam}/invigilation/{invigilation}` | `exams.invigilation.destroy` | exams.invigilation |
| POST/DELETE | `/exams/{exam}/questions…` | `exams.questions.*` | question_bank.manage |
| GET/POST | `/exams/{exam}/responses` | `exams.responses.*` | exams.marks |
| GET | `/exams/{exam}/analysis` | `exams.analysis` | exams.item_analysis |
| POST | `/exams/{exam}/paper` | `exams.paper.store` | exams.create + section authorisation |
| GET | `/exams/{exam}/paper` | `exams.paper.download` | exams.view + section authorisation |
| DELETE | `/exams/{exam}/paper` | `exams.paper.destroy` | exams.create + section authorisation |
| POST | `/exams/{exam}/questions/import` | `exams.questions.import` | question_bank.manage + section authorisation |
| GET | `/results` | `results.index` | results.view |
| GET | `/results/roster/export` | `results.roster.export` | results.view; `throttle:exports`; `format=xlsx|pdf` (default `xlsx`), same filters as results index; foreign/invalid year or term and unknown format 404 (pass 69) |
| GET | `/results/students/{student}` | `results.student` | results.view |
| GET | `/results/students/{student}/report-card` | `results.report-card` | results.view |
| GET | `/results/students/{student}/transcript` | `results.transcript` | results.view |
| GET | `/promotion` | `promotion.index` | promotion.view |
| POST | `/promotion/{student}/decide` | `promotion.decide` | promotion.approve |
| POST | `/promotion/approve-all` | `promotion.approve-all` | promotion.approve |
| GET | `/certificates` | `certificates.index` | certificates.view |
| POST | `/certificates` | `certificates.store` | certificates.issue |
| GET | `/certificates/{certificate}` | `certificates.show` | certificates.view |
| POST | `/certificates/promotion/{student}` | `certificates.promotion.store` | certificates.issue (pass 73 auto-populated promotion certificate) |
| POST | `/certificates/promotion/bulk` | `certificates.promotion.bulk` | certificates.issue (pass 73 bulk promotion certificates) |
| GET | `/certificates/{certificate}/pdf` | `certificates.pdf` | certificates.view (pass 73 certificate PDF) |
| POST | `/certificates/{certificate}/reissue` | `certificates.reissue` | certificates.issue (pass 77 replacement reissue with new verification number and history) |

Exam payload: `academic_year_id`, `section_id`, `subject_id`, `title`, `type`
(one of the `Exam::TYPES`), `max_marks`, `pass_marks`, `weight`; optional `academic_term_id`,
`exam_date`, `duration_minutes`, `instructions`.

Invigilation payload: `teacher_id` (active same-school teacher), `role`
(`lead_invigilator|invigilator|reliever`; one lead per exam), optional `classroom_id`
(same-school classroom) and `notes` (max 255). A duplicate teacher on the same exam and a
second lead are rejected with validation errors; cross-school exams/records return 404.
Marks payload: `marks[student_id][marks]`, `marks[student_id][absent]`.

Exam paper payload: multipart `paper` (PDF, legacy DOC or DOCX, max 20 MB, private local disk
under `exams/papers`); downloads stream the stored original name/MIME with
`X-Content-Type-Options: nosniff`, and deleting/uploading removes the previous stored file
after validation. Aiken import payload: `aiken_text` pasted text and/or `aiken_file` UTF-8
`.txt` upload (max 1 MB), optional `marks` per question (`0.5`-`100`, default `1`); multiple
choice blocks require at least two options and one `ANSWER: X` line, are capped at 500
questions per import, continue existing question numbering, and write nothing when any
structured per-question/line validation error is returned. Both actions audit their changes
(`exam.paper_uploaded`, `exam.paper_deleted`, `exam.questions_imported`) and enforce tenant
and section authorisation.

Promotion payload: `academic_year_id`, `decision` (`promote|repeat|graduate`),
`target_academic_year_id` (required when applying a non-graduation decision), `section_id?`,
`apply?`, `remarks?`.

### 7.6 LMS

| Method | URI | Name | Permission |
| --- | --- | --- | --- |
| GET | `/lms/courses` | `lms.courses.index` | lms.view |
| GET/POST | `/lms/courses/create`, `/lms/courses` | `lms.courses.create/store` | lms.courses.create |
| GET/PUT | `/lms/courses/{course}` | `lms.courses.show/update` | lms.view / lms.courses.create (update only for course manager: creator, assigned instructor, or `lms.manage`) |
| DELETE | `/lms/courses/{course}` | `lms.courses.destroy` | lms.manage (refuses courses with enrolments; deletes lesson/assignment/submission files) |
| POST | `/lms/courses/{course}/submit` | `lms.courses.submit` | lms.courses.create + course manager (draft/archived -> pending; pass 57) |
| POST | `/lms/courses/{course}/approve` | `lms.courses.approve` | lms.courses.publish (pending -> published; pass 57) |
| POST | `/lms/courses/{course}/reject` | `lms.courses.reject` | lms.courses.publish (pending -> draft with required review note; pass 57) |
| POST | `/lms/courses/{course}/unpublish` | `lms.courses.unpublish` | lms.courses.publish (published -> archived, keeping enrolments; pass 57) |
| POST | `/lms/courses/{course}/enroll` | `lms.courses.enroll` | lms.view (students) |
| POST | `/lms/courses/{course}/enroll-student` | `lms.courses.enroll-student` | lms.enroll |
| GET | `/lms/courses/{course}/learn` | `lms.courses.learn` | lms.view + enrolment/management |
| POST/DELETE | `/lms/courses/{course}/lessons…` | `lms.lessons.*` | lms.courses.create |
| POST | `/lms/lessons/{lesson}/complete` | `lms.lessons.complete` | lms.view |
| POST | `/lms/lessons/{lesson}/package` | `lms.packages.store` | lms.courses.create (course manager) |
| DELETE | `/lms/packages/{package}` | `lms.packages.destroy` | lms.courses.create (course manager) |
| GET | `/lms/packages/{package}/launch` | `lms.packages.launch` | lms.view + course manager or enrolled student |
| POST | `/lms/packages/{package}/progress` | `lms.packages.progress` | lms.view (enrolled student) |
| GET | `/lms/packages/{package}/runtime/{token}/{path?}` | `lms.packages.runtime` | public short-lived HMAC token bound to package/school/user; revalidates active user, package course and current manager/enrolment access on every asset request |
| POST | `/lms/courses/{course}/modules` | `lms.modules.store` | lms.courses.create |
| POST | `/lms/courses/{course}/assignments` | `lms.assignments.store` | lms.courses.create |
| GET | `/lms/assignments/{assignment}` | `lms.assignments.show` | lms.view |
| POST | `/lms/assignments/{assignment}/submit` | `lms.assignments.submit` | lms.view |
| POST | `/lms/submissions/{submission}/grade` | `lms.submissions.grade` | lms.grade |
| POST | `/lms/courses/{course}/quizzes` | `lms.quizzes.store` | lms.courses.create |
| GET | `/lms/quizzes/{quiz}` | `lms.quizzes.show` | lms.view |
| POST | `/lms/quizzes/{quiz}/questions` | `lms.quizzes.questions` | lms.courses.create |
| POST | `/lms/quizzes/{quiz}/attempt` | `lms.quizzes.attempt` | lms.quizzes.attempt |
| POST | `/lms/attempts/{attempt}/submit` | `lms.attempts.submit` | lms.quizzes.attempt |
| GET/POST | `/lms/library` | `lms.library.index/store` | lms.view / lms.library.manage |
| GET | `/lms/library/{material}/download` | `lms.library.download` | lms.view |
| GET/POST/DELETE | `/lms/categories…` | `lms.categories.*` | lms.manage |
| GET/POST | `/lms/courses/{course}/discussions` | `lms.discussions.index/store` | lms.view + course participant or manager |
| POST | `/lms/discussions/{discussion}/replies` | `lms.discussions.reply` | lms.view + course participant or manager (hidden threads reject replies with 403) |
| POST | `/lms/discussions/{discussion}/moderate` | `lms.discussions.moderate` | discussions.moderate (hide/restore, announcements) |
| GET | `/lms/course-certificates/{courseCertificate}` | `lms.course-certificates.show` | lms.view + owner student, `lms.manage`, `certificates.issue`, or course instructor |

Discussions payload: `title` + `body` for new threads (`is_announcement?` boolean is honoured
only for moderators), `body` for replies, and no payload for moderation (the endpoint toggles
`hidden`/`visible`). Course
certificates are issued automatically (`CRS-` number + 10-char verification code) when a
student completes all lessons of a course; the show route renders the ownership-checked view
and the public `/verify/{number}` page confirms it. Learning package payloads: install
(`package_type` `scorm|h5p` and `package_file` `.zip`/`.h5p`, max 50 MB) validates and
installs one package per lesson after safe extraction; progress accepts `source`
(`scorm|h5p` matching the package), `completion_status` (`not_attempted|incomplete|completed`),
`success_status` (`passed|failed|unknown`), optional bounded score (`raw`, `min`, `max`),
lesson location, suspend data and session time, is recorded only from actual runtime payloads
and marks the lesson complete only when the attempt is actually completed. Launch runs the
package in a sandboxed iframe (`sandbox="allow-scripts"`, no `allow-same-origin`) with
parent/iframe `postMessage` communication; SCORM 1.2 manifest validation and H5P transitive
library validation reject malformed packages without leaving files behind. Install, delete,
launch and progress audit `lms.package_installed`, `lms.package_deleted`,
`lms.package_launched` and `lms.package_progress`.

### 7.6b Physical library (F-30, pass 15; expanded pass 36; read-only API pass 37; replacement fee/daily accrual pass 38)

| Method | URI | Name | Permission |
| --- | --- | --- | --- |
| GET | `/library` | `library.catalogue.index` | lms.view (browse/search/filter titles and availability; students also see their own active loans) |
| GET | `/library/manage` | `library.catalogue.manage` | library.catalogue.manage (staff catalogue workspace) |
| POST | `/library/titles` | `library.titles.store` | library.catalogue.manage |
| DELETE | `/library/titles/{title}` | `library.titles.destroy` | library.catalogue.manage (blocked while copies exist; cross-school 404) |
| POST | `/library/titles/{title}/copies` | `library.copies.store` | library.catalogue.manage (auto-generates `LIB-{SCHOOLCODE}-00001` when barcode blank) |
| DELETE | `/library/copies/{copy}` | `library.copies.destroy` | library.catalogue.manage (blocked when loan history exists; cross-school 404) |
| GET | `/library/copies/{copy}/label` | `library.copies.label` | library.catalogue.manage (prints Code 128B barcode and QR `IEMS:CP:{copyId}` SVGs) |
| POST | `/library/copies/{copy}/status` | `library.copies.status` | library.catalogue.manage (`status` in `available|lost|damaged|withdrawn`; `on_loan` is circulation-managed; cross-school 404) |
| GET | `/library/labels` | `library.labels.pdf` | library.catalogue.manage (DomPDF A4 Code 128B + QR label sheet for all copies or optional `title_id`; empty/cross-school 404) |
| GET | `/library/circulation` | `library.circulation.index` | library.loans.manage (active loans, overdue days/fine preview, loan history) |
| POST | `/library/circulation/issue` | `library.circulation.issue` | library.loans.manage (`student_id`, `copy_code` barcode or `IEMS:CP:{id}` payload, `notes?`) |
| POST | `/library/loans/{loan}/return` | `library.loans.return` | library.loans.manage (returns copy, computes late fine and creates unpaid `library_fine` invoice; duplicate return rejected) |
| POST | `/library/loans/{loan}/renew` | `library.loans.renew` | library.loans.manage (active non-overdue loan within `max_renews`; extends `due_date` by `loan_days`; cross-school 404) |

Title payload: `title` (required), `author?`, `publisher?`, `isbn?`, `category?`,
`description?`, `loan_days` (integer, default 14), `max_renews` (integer 0-10, default 2),
`fine_per_day` (numeric >= 0, default 0), `replacement_fee` (numeric 0-100000, default 0),
`accrue_fines_daily` (boolean, default false). Copy payload: `barcode?` (uppercase-normalized,
letters/numbers/hyphens, unique per school), `shelf_location?`. Copy status payload:
`status` (`available|lost|damaged|withdrawn`); direct `on_loan` is rejected, an on-loan copy
must be returned before `damaged`/`withdrawn`, and marking an on-loan copy `lost` closes the
active loan as `lost` (`lost_at`/`lost_by`) with one unpaid/partial `library_fine` invoice
covering overdue days plus the title's `replacement_fee` (default 0); a lost copy may be
restored to `available` when no active loan exists. Issue accepts barcode or QR payload
case-insensitively, requires an active same-school student and an `available` copy, and
rejects a second active loan of the same title for the same student. Returns restore the
copy to `available`; overdue returns compute `fine_per_day * days_late` and create or update
one unpaid/partial `library_fine` invoice (`LIB-` number) that must be verified by a finance
officer like any other payment. Each loan reuses its linked invoice (`fine_invoice_id`),
updating amount/description in place and recalculating from verified payments only.
Daily accrual runs via `php artisan library:accrue-fines [--school=<id|code>] [--dry-run]`
(scheduled daily at 02:00): active borrowed overdue loans for titles with
`accrue_fines_daily=true` are updated when `daysOverdue > accrued_fine_days` (stored with
`fine_amount`/`fine_invoice_id` and audited `library.fine_accrued`); `--dry-run` writes
nothing and payments are never auto-verified. Renewal extends `due_date` from the current
due date by the title `loan_days`, increments `renewal_count` and rejects returned, lost or
overdue loans and exhausted limits. Catalogue reads/status counts stay school-scoped; all
mutation records are audited (`library.loan_renewed`, `library.copy_status_changed`,
`library.loan_marked_lost`, `library.fine_invoiced`, `library.fine_accrued`).

### 7.7 Finance

| Method | URI | Name | Permission |
| --- | --- | --- | --- |
| GET | `/finance/invoices` | `finance.invoices.index` | finance.view |
| GET/POST | `/finance/invoices/create`, `/finance/invoices` | `finance.invoices.create/store` | finance.manage |
| GET | `/finance/invoices/{invoice}` | `finance.invoices.show` | finance.view |
| POST | `/finance/invoices/generate` | `finance.invoices.generate` | finance.manage |
| POST | `/finance/invoices/bulk` | `finance.invoices.bulk` (pass 66; validates 1-200 distinct tenant-scoped `invoice_ids` and today-or-later `due_date`, atomically rejects paid/cancelled selections, updates only `due_date`, audits `finance.invoices_bulk_due_date_updated`) | finance.manage |
| GET | `/finance/payments` | `finance.payments.index` | finance.view |
| POST | `/finance/invoices/{invoice}/payments` | `finance.payments.store` | finance.manage |
| POST | `/finance/payments/{payment}/verify` | `finance.payments.verify` | finance.verify |
| POST | `/finance/payments/{payment}/reject` | `finance.payments.reject` | finance.verify |
| POST | `/finance/payments/{payment}/release-reference` | `finance.payments.release-reference` | finance.verify |
| GET | `/finance/payments/{payment}/receipt` | `finance.payments.receipt` | finance.view |
| GET | `/finance/reports` | `finance.reports` | finance.reports |
| GET/POST | `/finance/fees`, `/finance/fee-types`, `/finance/fee-structures` | `finance.fees.index`, `finance.fee-types.store`, `finance.fee-structures.store` | finance.manage |
| PUT/DELETE | `/finance/fee-types/{feeType}` | `finance.fee-types.update/destroy` | finance.manage (delete blocked while structures exist) |
| PUT/DELETE | `/finance/fee-structures/{feeStructure}` | `finance.fee-structures.update/destroy` | finance.manage (delete blocked while invoices reference it) |
| GET | `/finance/refunds` | `finance.refunds.index` | finance.view |
| POST | `/finance/payments/{payment}/refunds` | `finance.refunds.store` | finance.manage |
| POST | `/finance/refunds/{refund}/approve`, `/finance/refunds/{refund}/reject` | `finance.refunds.approve/reject` | finance.refund |
| GET/POST | `/finance/settings` | `finance.settings.index/update` | finance.configure (`payment_instructions` ≤2000, `payment_contact` ≤150 stored in the school `settings` JSON; audits `finance.settings_updated`; instructions/contact shown on student and parent portal invoice pages) |
| GET | `/finance/scholarships` | `finance.scholarships.index` | finance.view |
| POST | `/finance/scholarships` | `finance.scholarships.store` | finance.manage |
| POST | `/finance/scholarships/{scholarship}/toggle` | `finance.scholarships.toggle` | finance.manage |
| DELETE | `/finance/scholarships/{scholarship}` | `finance.scholarships.destroy` | finance.manage |
| GET/POST | `/finance/fee-exemptions` | `finance.exemptions.index/store` | finance.manage (pass 59; tenant-scoped exemption list and creation: same-school active student, category `lms_access\|optional_course\|school_fees\|all`, reason, optional academic year/validity window; audits `finance.fee_exemption_created`) |
| POST | `/finance/fee-exemptions/{feeExemption}/toggle` | `finance.exemptions.toggle` | finance.manage (tenant-scoped active/inactive toggle; audits `finance.fee_exemption_status_changed`) |
| DELETE | `/finance/fee-exemptions/{feeExemption}` | `finance.exemptions.destroy` | finance.manage (tenant-scoped delete; audits `finance.fee_exemption_deleted`; never rewrites existing invoices) |

Invoice categories: `school_fees`, `lms`, `library_fine`, `optional_course` (pass 59
independent optional/public course pricing), `other` (manual creation, filtering and display;
invoices also carry `fee_category`, `billing_period`, `course_id`, `discount_amount` and
`scholarship_amount`). Library late-return fines are created as unpaid `library_fine`
invoices with `LIB-` numbers and remain pending manual finance verification; returning the
book does not settle the fine. Pass 59 separates LMS access fees (`category=lms`,
`fee_category=lms_access`, `LMS-` numbering, default 500 ETB configured in school Settings
with billing period/effective/due/grace/validity/renewal/suspension/refund policy) from
school fees; fee structures accept admission/registration/tuition/examination/laboratory/
library/transport/boarding/uniform/lms/other categories and an `effective_date`. Optional
courses with `optional_pricing_enabled` (or `course_type=public` with a positive price)
create separate `optional_course` invoices; compulsory school-provided materials remain
accessible regardless of optional LMS fee status.

Payment payload: `amount` (≤ invoice balance), `method` (one of `Payment::METHODS`),
`provider_transaction_id?`, `reference?`, `payer_phone?`, `paid_at?` (not future), `notes?`.
`provider_transaction_id` must be unique per school and payment method; reusing a previously
recorded ID returns a 422 validation error (the same ID is valid under another method or in
another school; nullable IDs are unrestricted).
Verification payload: none. Rejection payload: `rejection_reason` (required). Rejected
reference-release payload: none; only a rejected payment with a provider transaction ID can
be released. The action clears only that ID, keeps the rejected status/reason/reference and
verifier, audits `finance.payment_reference_released`, and lets the same transaction ID be
submitted on a new payment. The "Release reference" action is shown on the Payments list
only to verifiers (`finance.verify`) for rejected rows that still have a transaction ID.

Bulk invoice generation payload: `academic_year_id` (must belong to the active school).
Creates one invoice per active student and each active structure matching their grade (or a
school-wide structure with no grade), skipping future-dated structures and existing
student/structure pairs, inactive students and active `FeeExemption` matches; separates LMS
access fees from school fees, applies configured school/LMS discount percentages and active
scholarships, marks zero-payable invoices paid and flashes a warning when nothing is created.
Pass 59 fee structure payloads accept the extended `FeeController::CATEGORIES` and optional
`effective_date`. School Settings (`/settings/school`) additionally accept the LMS fee policy
(`lms_access_fee` default 500, `lms_access_enabled`, `lms_fee_required_for_paid_courses`,
`lms_billing_period` `one_time|monthly|per_semester|annual|other`, `lms_effective_date`,
`lms_due_date`, `lms_due_days`, `lms_grace_period_days`, `lms_validity_days`,
`lms_renewal_enabled`, `lms_suspension_rule` `suspend_after_grace|immediate|none`,
`lms_refund_policy` `administrative_review|no_refund|pro_rata`, `lms_discount_percent`,
`school_fee_discount_percent`, `optional_course_billing_period` default `one_time`,
`lms_compulsory_materials_exempt`); `GET/POST /finance/settings` additionally accepts
report-only revenue-share settings (`revenue_share_enabled` default false,
`admin_revenue_percent`, `instructor_revenue_percent`, combined ≤100%). Pass 59 finance
reports (`GET /reports` finance section / `finance.reports`) show mutually exclusive revenue
streams (school fees, LMS, optional course, registration, other), billed/collected/
outstanding, discounts, scholarships, refunds, active exemptions, payment-method/category/
grade summaries, verified daily/monthly/annual transactions, receipts and opt-in revenue
shares.

Refund payload: `amount` + `reason` (required). Refunds may only be requested against
`verified` payments and cannot exceed the payment's remaining refundable balance (pending and
approved refunds reserve it). Approval/rejection requires `finance.refund`; neither mutates
the payment nor the invoice.

Scholarship payload: `student_id` (active student in the active school), `name`,
`discount_type` (`percent|amount`), `discount_value` (percent cannot exceed 100), optional
`fee_type_id` and `academic_year_id`. Scholarships are administrative records only and never
adjust invoices automatically; they can be toggled active/inactive or deleted.

### 7.8 Analytics, reports, announcements, users, settings, audit, messages

| Method | URI | Name | Permission |
| --- | --- | --- | --- |
| GET | `/analytics` | `analytics.index` | analytics.view (pass 61 adds model metadata/limitations, evaluation/diagnostic/variable/descriptive/simple-regression tables, trend/actual-vs-predicted/residual/simple-regression/confidence-interval charts with accessible data tables, student/level forecast tables, model history and advisory disclaimers) |
| POST | `/analytics/predict` | `analytics.train` | analytics.predict (pass 61 trains the deterministic leakage-free historical student-period model from published marks with prior-only features, temporal/student holdout, OLS multiple regression, held-out logistic support classifier when training classes allow, training-only diagnostics/trends and stored metadata/limitations; refuses insufficient or single-period data; advisory-only) |
| GET | `/analytics/comparison` | `analytics.comparison` | analytics.view (pass 61: school observed indicators/comparisons across grades, sections, subjects, courses, years and terms for attendance, examination performance, progression — excluded when a term is selected — LMS engagement and course completion, with interactive filters, accessible visualizations/data tables and honest no-data states; defaults to current academic year when available; cross-school query IDs return 404; throttled `analytics`: 20/min) |
| GET | `/analytics/monitoring` | `analytics.monitoring` | analytics.view (pass 62: educational M&E dashboard evaluating the 18 built-in indicators by school/academic year/term/grade/section/subject with configurable school definitions, registration trend, threshold statuses and honest no-data states; accessible Chart.js charts/data tables; throttled `analytics`: 20/min) |
| GET | `/reports` | `reports.index` | reports.view |
| GET | `/reports/export/{type}` | `reports.export` | reports.export |
| GET/POST/PUT/DELETE | `/reports/custom…` | `reports.custom.index/store/update/destroy` | reports.view (index/preview) / reports.custom (manage; pass 49 saved school-scoped definitions with type-specific filters and schedule; pass 72 adds library circulation, staff attendance and staff leave sources with school-scoped title/staff/status/type/date filters) |
| GET | `/reports/custom/{definition}/preview` | `reports.custom.preview` | reports.view (dry-run first 25 rows + total, no writes; pass 70 adds XLSX/PDF/HTML export options alongside CSV) |
| GET | `/reports/custom/{definition}/export` | `reports.custom.export` | reports.export + `throttle:exports`; pass 70 accepts `format=csv|xlsx|pdf|html` (default/empty `csv`, unknown formats 404): streamed CSV (unchanged), XLSX via `XlsxWriterService`, PDF via DomPDF A4 landscape or standalone HTML attachment from the shared print-friendly template; snapshots and scheduled delivery remain CSV-only in pass 70 (pass 71 makes their per-definition format configurable) |
| POST/GET | `/reports/custom/{definition}/snapshot`, `/reports/custom/{definition}/snapshot/download` | `reports.custom.snapshot`, `reports.custom.snapshot.download` | reports.export (manual local snapshot generation and download; pass 50 adds opt-in delivery settings; pass 71 generates/downloads the definition's configured `snapshot_format` CSV/XLSX/PDF/HTML with matching extension/MIME and stores it under `reports/{school_id}/definition-{id}.{ext}`, CSV default) |
| GET/POST/PUT/DELETE | `/announcements…` | `announcements.*` | announcements.manage |
| GET/POST/PUT | `/users…` | `users.*` | users.view / users.manage |
| POST | `/users/{user}/reset-password`, `/users/{user}/status` | `users.reset-password`, `users.status` | users.manage (password reset and suspension revoke target sessions, remember token and API tokens; self-suspension refused with 422; audits include revoked counts) |
| POST | `/users/{user}/reset-two-factor` | `users.reset-two-factor` | users.manage (tenant-scoped; refuses self-reset; only platform admins may reset platform-admin targets; clears 2FA so the user must re-enrol; revokes target sessions/remember token/API tokens; audits `user.two_factor_reset` with revoked counts) |
| POST | `/roles`, `/roles/{role}/permissions` | `roles.store`, `roles.permissions` | roles.manage |
| DELETE | `/roles/{role}` | `roles.destroy` | roles.manage (blocks system roles, platform roles for non-platform admins, and roles assigned to users) |
| GET/POST/PUT/DELETE | `/indicators…` | `indicators.index/store/update/destroy` | analytics.view (list) / indicators.manage (mutations; codes unique per school; pass 62 adds `calculation_method`, `responsible_unit`, `performance_threshold` and `threshold_direction` fields) |
| GET | `/indicators/definitions` | `indicators.definitions.index` | analytics.view (pass 62: built-in/custom/override/inactive indicator definitions with restore-defaults action) |
| POST/PUT/DELETE | `/indicators/definitions…`, `/indicators/definitions/restore-defaults` | `indicators.definitions.store/update/destroy/restore` | indicators.manage (pass 62: tenant-scoped definitions CRUD and restore defaults; audits `indicator_definition.created/updated/deleted/restored`) |
| GET | `/settings` | `settings.index` | settings.view |
| POST | `/settings/school` | `settings.school.update` | settings.manage |
| POST | `/settings/sms-template` | `settings.sms.update` | sms.configure |
| POST | `/settings/sms-test` | `settings.sms.test` | sms.configure (queues an `sms.test` outbox row via `SendSmsJob`; honest `accepted`/`sandbox_accepted`/`pending_configuration`/`failed` outcome, never `delivered`) |
| POST | `/settings/email-template` | `settings.email.update` | settings.manage (updates school-scoped `email` template slug `attendance_absence`: `name`, `subject`, `body`, `is_active`) |
| POST | `/settings/email-test` | `settings.email.test` | settings.manage (queues a test email via `EmailNotifier`/`SendEmailJob`, logs as `queued` → `unconfigured`/`sent`/`failed`) |
| POST | `/settings/integration` | `settings.integration.update` | integrations.manage |
| GET | `/audit` | `audit.index` | audit.view |
| GET | `/audit/export` | `audit.export` | audit.export, throttled `exports` 10/min; streams a filtered UTF-8 CSV (columns `When`, `Actor`, `Actor email`, `Action`, `Description`, `Target type`, `Target ID`, `School`, `IP address`, `Old values`, `New values`) using the same `action`, `user_id`, `from`, `to` and `q` filters as `/audit`, plus optional `limit` (`1..AUDIT_EXPORT_MAX_ROWS`, default cap 10000) and `after_id` cursor; tenant-scoped (platform administrators export all schools), formula-prefixed cells neutralised, snapshot bounded before writing `audit.exported`, which records filters plus `limit`, `after_id`, `truncated` and `next_after_id`; responses include `X-IEMS-Export-Limit`, `X-IEMS-Export-Truncated` and (when truncated) `X-IEMS-Export-Next-After-Id`; invalid `limit`/`after_id` fail validation |
| GET/POST | `/messages`, `/messages/create` | `messages.index/store` | messages.use; pass 57 restricts recipients via `MessageRecipientService` to active same-school authorized relationships (students -> assigned section/class teachers and enrolled-course instructors; teachers/instructors -> colleagues plus authorized students/guardians; parents -> children's teachers plus oversight staff; oversight roles school-wide), rejecting disallowed/inactive same-school recipients while ignoring cross-school IDs; pass 58 `GET /messages/create?to=<id>` prefills only IDs present in the allowed-recipient list |
| GET | `/messages/oversight` | `messages.oversight` | messages.oversight (school-scoped list of every conversation with creator, participants, message count and latest message; `q` searches subject, message body or creator name; registered before `{thread}`) |
| GET/POST | `/messages/{thread}`, `/messages/{thread}/reply` | `messages.show/reply` | messages.use (or messages.oversight to read a thread the moderator does not participate in; pass 57 non-participant oversight views are read-only and audited `message.thread_oversight_viewed`, and replies still require participation) |

Settings payload (school): `name`, `address` (required), `description?`, `telephone?`,
`official_email?`, `website?`, `city?`, `region?`, `principal_name?`, `logo?` (image ≤2 MB),
`promotion_min_average`, `promotion_min_attendance`, `lms_access_fee`,
`lms_fee_required_for_paid_courses?`, `attendance_absence_alert?`, `currency` (`ETB`),
`student_number_format` (allowed tokens `{CODE}`, `{YEAR}`, `{SEQ}` / `{SEQ:N}` with padding
1–10, characters `A-Z0-9_-/.:{}`, ≤60 chars; locked once any student number has been issued —
re-saving the same value is allowed, changing it returns 422).

Rate limits: several heavy GET/POST endpoints carry named per-user limiters — `exports`
(10/min, e.g. `/students/export`, `/audit/export`), `analytics` (20/min, `/analytics`,
`/analytics/predict`, pass 61 `/analytics/comparison`, pass 62 `/analytics/monitoring`),
`reports` (30/min, `/reports`, `/reports/export/{type}`, attendance/finance reports, platform
reports incl. pass 61 `/platform/reports/comparison` and `/platform/reports/predictions` and
pass 62 `/platform/reports/monitoring`). Exceeding a limiter returns 429.

Integration payload: `type` (`sms|payment`), `provider`, `mode` (`test|sandbox|live`),
`is_enabled?`, plus provider fields (`api_key`, `sender_id`, `endpoint`, `method`,
`auth_header`, `auth_scheme`, `message_id_path`, `merchant_id`, `short_code`,
`webhook_secret`, `base_url`, `initiate_path`, `verify_path`). `sandbox` mode never
contacts a real gateway; sandbox adapters require `webhook_secret` to sign callbacks.
Leaving a secret field blank preserves the existing stored value.

### 7.9 Portals

| Method | URI | Name | Access |
| --- | --- | --- | --- |
| GET | `/portal/student/courses` | `portal.student.courses` | Student account (`lms.view`) |
| GET | `/portal/student/results` | `portal.student.results` | Student account |
| GET | `/portal/student/attendance` | `portal.student.attendance` | Student account |
| GET | `/portal/student/invoices/{invoice}` | `portal.student.invoices.show` | Student account + ownership (shows gateway state/reason) |
| POST | `/portal/student/invoices/{invoice}/payments` | `portal.student.invoices.pay` | Student account + ownership |
| POST | `/portal/student/invoices/{invoice}/payments/initiate` | `portal.student.invoices.initiate` | Student account + ownership |
| GET | `/portal/parent` | `portal.parent.index` | Guardian account |
| GET | `/portal/parent/children/{student}` | `portal.parent.show` | Linked child only (403 unrelated, 404 cross-school/unknown; audited `portal.parent.child_accessed`) |
| GET | `/portal/parent/children/{student}/results` | `portal.parent.results` | Linked child only |
| GET | `/portal/parent/children/{student}/results/report-card` | `portal.parent.report-card` | Linked child only; validated `academic_year_id`/`term_id` (404 invalid; pass 58 PDF) |
| GET | `/portal/parent/children/{student}/attendance` | `portal.parent.attendance` | Linked child only (`status` filter; pass 58 history) |
| GET | `/portal/parent/children/{student}/timetable` | `portal.parent.timetable` | Linked child only (pass 58) |
| GET | `/portal/parent/children/{student}/timetable/pdf` | `portal.parent.timetable.pdf` | Linked child only (pass 74 printable timetable PDF) |
| GET | `/portal/parent/children/{student}/assignments` | `portal.parent.assignments` | Linked child only (pass 58) |
| GET | `/portal/parent/children/{student}/learning` | `portal.parent.learning` | Linked child only (pass 58) |
| GET | `/portal/parent/children/{student}/resources` | `portal.parent.resources` | Linked child only; e-library direct downloads hidden without `lms.view` (pass 58) |
| GET | `/portal/parent/children/{student}/payments` | `portal.parent.payments` | Linked child only (pass 58 obligations/history) |
| GET | `/portal/parent/children/{student}/announcements` | `portal.parent.announcements` | Linked child only (pass 58) |
| GET | `/portal/parent/children/{student}/teachers` | `portal.parent.teachers` | Linked child only (pass 58) |
| GET | `/portal/parent/children/{student}/notifications` | `portal.parent.notifications` | Linked child only (pass 58 guardian SMS history/status) |
| GET | `/portal/parent/children/{student}/invoices/{invoice}` | `portal.parent.invoices.show` | Linked child + matching invoice |
| POST | `/portal/parent/children/{student}/invoices/{invoice}/payments` | `portal.parent.invoices.pay` | Linked child + matching invoice |
| POST | `/portal/parent/children/{student}/invoices/{invoice}/payments/initiate` | `portal.parent.invoices.initiate` | Linked child + matching invoice |

Portal payment payload is identical to the staff payment payload; the amount is additionally
validated against the invoice balance by `PortalPaymentRequest`, and the same per-school,
per-method provider transaction ID uniqueness rule applies.

Portal online initiation payload: `amount` (required, ≤ outstanding balance),
`payer_phone?` (≤30 chars; defaults to the authenticated user's phone). It requires the
invoice to be unpaid (paid invoices redirect back with an error), ownership/child-link checks
(403 otherwise), and an enabled live/sandbox online payment integration for the student's
school (otherwise `payment` validation error via the portal web flow / 422 JSON on the API).
The web invoice page (`portal/invoice.blade.php`) shows the resolved provider/mode (`live` or
`sandbox`) or the unconfigured reason and keeps the manual reference form available. Web
initiation redirects back to the invoice with the provider message and an optional external
redirect link; both web and API call `PaymentService::initiateOnlinePayment()`, record only a
`pending` payment (never verified), audit `finance.payment_initiated`, and never call the
network in sandbox mode (`SBX-...` reference).

## 8. REST/JSON API v1

All routes are prefixed `/api/v1` and named `api.v1.*`. Unless noted, routes require
`Authorization: Bearer <token>`, a resolved school context, and the listed permission
(`can:<permission>` middleware). Tenant scoping applies through `ResolveTenant` and
`BelongsToSchool`: records in another school are not returned and route-bound IDs from
another school return `404`. Validation failures return `422` JSON with `message` and
`errors`; authorization failures return `403`; unauthenticated requests return `401`.

The machine-readable OpenAPI 3.1.0 contract is served publicly at `GET /api/v1/openapi.json`
(`api.v1.openapi`, `throttle:api`, no authentication or tenant context). It is generated
from the registered `api.v1.*` routes and declared operation metadata, so paths,
parameters, request/response schemas, security requirements, `x-route-name`,
`x-permission` and `x-tenant-scoped` match the live routes (see section 8.6).

### 8.1 Public and authentication

| Method | URI | Name | Access / notes |
| --- | --- | --- | --- |
| GET | `/api/v1/openapi.json` | `api.v1.openapi` | Public, `throttle:api`. OpenAPI 3.1.0 contract for every API v1 route; no auth or tenant context (section 8.6) |
| GET | `/api/v1/health` | `api.v1.health` | Public. `{status: ok, api_version: v1, database: connected}`; reports `503`/degraded if the DB check fails |
| POST | `/api/v1/auth/login` | `api.v1.auth.login` | Public, `throttle:api-auth` + `throttle:api`. Payload: `login`, `password`, `device_name?`, `two_factor_code?` (required when 2FA is enabled: 6-digit TOTP or recovery code). Returns `token_type`, `token`, `expires_at`, `user` (`201`); the token carries the `api` ability and expires per `SANCTUM_TOKEN_EXPIRATION` (default 30 days; `0` disables). Privileged accounts without 2FA → `403` (enrol via web first); missing/invalid `two_factor_code` → `422`; failures throttled at 5 attempts/60 s per user+IP (`api-two-factor:`). `user` includes `two_factor_enabled` and `two_factor_enrollment_required` |
| GET | `/api/v1/auth/me` | `api.v1.auth.me` | Current user with roles/permissions and school |
| POST | `/api/v1/auth/logout` | `api.v1.auth.logout` | Revokes current token |
| POST | `/api/v1/auth/logout-all` | `api.v1.auth.logout-all` | Revokes all of the user's tokens; returns `revoked` count |
| GET | `/api/v1/auth/tokens` | `api.v1.auth.tokens.index` | Lists caller's tokens with `abilities`, `last_used_at`, `expires_at` and `current` flag; never returns plaintext |
| DELETE | `/api/v1/auth/tokens/{token}` | `api.v1.auth.tokens.destroy` | Revokes one token owned by the caller (`404` otherwise) |

User objects (`UserResource`) return `id`, `name`, `username`, `email`, `phone`, `status`,
`locale`, `school_id`, `must_change_password`, `two_factor_enabled`,
`two_factor_enrollment_required`, `last_login_at`, `primary_role` and roles (when loaded);
2FA secrets and recovery codes are never serialized.

### 8.2 School, academics, students and staff

| Method | URI | Permission | Notes |
| --- | --- | --- | --- |
| GET | `/api/v1/school` | any authenticated tenant user | Active school summary (requires school context) |
| GET | `/api/v1/academic/years` | `academic.view` | Academic years, current flag, terms |
| GET | `/api/v1/academic/grade-levels` | `academic.view` | Grade levels with sections |
| GET | `/api/v1/academic/subjects` | `academic.view` | Subjects with grade level |
| GET | `/api/v1/students` | `students.view` | Paginated (`per_page` 1–100, default 25); filters include `q` (also matches `registration_number`), `status`, `grade_level_id`, `section_id` |
| GET | `/api/v1/students/{student}` | `students.view` | Student profile with enrollment, guardians, user link and nullable `registration_number` (pass 78) |
| GET | `/api/v1/students/{student}/results` | `results.view` | Published results summary; optional `academic_year_id` (404 if not in school) and `academic_term_id` |
| GET | `/api/v1/teachers` | `teachers.view` | Teachers list |
| GET | `/api/v1/staff` | `staff.view` | Staff list |

### 8.3 Attendance, exams and LMS

| Method | URI | Permission | Notes |
| --- | --- | --- | --- |
| GET | `/api/v1/attendance/sessions/{session}` | `attendance.view` | Session with register records, `revision` and resolved records via `AttendanceSessionPresenter::detail()` |
| GET | `/api/v1/attendance/students/{student}` | `attendance.view` | Paginated attendance records + totals/percentage |
| POST | `/api/v1/attendance/sync` | `attendance.mark` | Pass 63 idempotent offline capture sync. Payload: `idempotency_key` (required, max 100, `^[A-Za-z0-9._:-]+$`), `base_revision` (required integer ≥0, 0 for a new register), `base_session_id?`, `section_id` (same school), `subject_id?` (same school), `date` (required, not after today), `session_label?` (≤40), `remarks[student_id]?` (≤255), `statuses[student_id]` (required non-empty, `present|absent|late|excused`). Returns HTTP 200 `{message, data: {status: applied|replayed, replayed, created, idempotency_key, alerts: {queued, skipped, in_app}, session}}`; replaying the same key+payload+user returns the prior result with `status: replayed` without mutating records. Conflicts return HTTP 409 `{message, code, base_revision, server_revision, server_session}` with `code` one of `session_locked`, `session_changed`, `roster_changed`, `idempotency_conflict`; conflict submissions are retained. Validation failures return 422 (including missing current academic year, ungraded section or foreign-school students/unknown section) and are not persisted, so a corrected request may reuse its key. Unprivileged teachers require a matching teacher profile and section/subject assignment (403 otherwise); missing tenant context returns 403 and unauthenticated requests 401 |
| GET | `/api/v1/exams` | `exams.view` | Paginated exams; teachers limited to sections they teach unless they hold `exams.approve`, `exams.lock` or `exams.publish` |
| GET | `/api/v1/exams/{exam}` | `exams.view` | Exam with marks/analysis; same teacher restriction |
| GET | `/api/v1/lms/courses` | `lms.view` | Paginated (`per_page` default 15, max 100); filters `category_id`, `type`, `status`, `q`; users without `lms.manage`/`lms.courses.publish` see published courses (teachers also see courses they instruct) |
| GET | `/api/v1/lms/courses/{course}` | `lms.view` | Course detail with modules/lessons; draft/unpublished courses return `404` unless the caller has `lms.manage`, `lms.courses.publish`, created the course, or instructs it; unpublished lessons are hidden otherwise |
| GET | `/api/v1/library/titles` | `lms.view` | Paginated physical-library catalogue (`per_page` default 15, max 100); filters `q`, `category`, `available_only=1`; includes `copies_count` and `available_copies_count`, `replacement_fee` (float) and `accrue_fines_daily` (bool); school-scoped |
| GET | `/api/v1/library/titles/{title}` | `lms.view` | Title detail with copy list (barcode, status, shelf location), copy counts and title settings (`replacement_fee`, `accrue_fines_daily`); cross-school `404` |
| GET | `/api/v1/library/loans` | `library.loans.manage` | Paginated circulation list (`per_page` default 15, max 100); filters `status`, `student_id`, `overdue=1`, `q` (copy barcode, title title/author, or student name/number) |
| GET | `/api/v1/library/loans/{loan}` | `library.loans.manage` | Loan detail with copy/title, student, issuer/returner/lost reporter, linked `fine_invoice` (read-only, unpaid/partial status preserved), `accrued_fine_days` and computed `is_overdue`, `days_overdue`, `estimated_fine`, `can_renew`, `max_renews`, `renewal_count`; cross-school `404` |

### 8.4 Finance, SMS and analytics

| Method | URI | Permission | Notes |
| --- | --- | --- | --- |
| GET | `/api/v1/finance/invoices` | `finance.view` | Paginated; filters `student_id`, `status`, `category`, `q`, `per_page` |
| GET | `/api/v1/finance/invoices/{invoice}` | `finance.view` | Invoice with payments |
| GET | `/api/v1/finance/payments` | `finance.view` | Paginated; filters `status`, `method`, `student_id`, `q`, `per_page` |
| POST | `/api/v1/finance/invoices/{invoice}/payments` | `finance.manage` | Records a **pending** payment. Payload: `amount` (≤ balance), `method` (`manual,cash,bank_transfer,cbe,cbe_birr,telebirr,ebirr_kafi,ebirr_coopay,other`), `provider_transaction_id?` (unique per school+method), `reference?`, `payer_phone?`, `paid_at?`, `notes?`. Returns `201`; invoice stays unchanged until verification. Paid invoice → `409` |
| POST | `/api/v1/finance/payments/{payment}/verify` | `finance.verify` | Verifies a pending payment, assigns receipt number, recalculates invoice in a DB transaction; invalid state → `422` |
| POST | `/api/v1/finance/payments/{payment}/reject` | `finance.verify` | Requires `rejection_reason`; only pending payments; never changes invoice totals |
| POST | `/api/v1/finance/payments/{payment}/release-reference` | `finance.verify` | Clears `provider_transaction_id` on a rejected payment so it can be reused; other statuses → `422` |
| GET | `/api/v1/sms/outbox` | `sms.view` | Paginated outbox; filters `status`, `event`, `q`, `per_page` (default 25, max 100) |
| GET | `/api/v1/sms/outbox/{outbox}` | `sms.view` | Outbox message with `sms_logs` |
| GET | `/api/v1/sms/logs` | `sms.view` | Paginated SMS logs (outbound attempts + inbound callbacks); filters `provider`, `status`, `direction`, `per_page` |
| GET | `/api/v1/analytics/overview` | `analytics.view` | School indicators/overview for the current school; cached per school/academic year under `ANALYTICS_CACHE_TTL` (default 300 s; `0` disables) with `data.cached` and `data.generated_at` (= cache `computed_at`), optional `?refresh=1` to recompute and re-cache; live fallback if the cache store fails |

### 8.5 Student and parent portals

Portal routes require `auth:sanctum` + tenant resolution only; ownership is enforced in
`PortalController`. A student account must be linked to its `Student` record
(`students.user_id`); a guardian account must have a `Guardian` profile
(`guardians.user_id`) and the child must be linked through `guardian_student`. Ownership
failures return `403`; route-bound records outside the school return `404`.

| Method | URI | Who / notes |
| --- | --- | --- |
| GET | `/api/v1/portal/student/profile` | Linked student profile + school |
| GET | `/api/v1/portal/student/results` | Published results; optional `academic_year_id` |
| GET | `/api/v1/portal/student/attendance` | Paginated attendance records + totals |
| GET | `/api/v1/portal/student/courses` | LMS enrollments + fee status (`has_paid_lms_fee`, `lms_fee`, outstanding invoice); pass 59 adds `lms_fee_status`, `lms_policy` and per-enrollment `access` metadata (compulsory materials remain accessible without LMS payment) |
| GET | `/api/v1/portal/student/library-loans` | Own library loans (newest first, `per_page` default 20 max 100, optional `status=borrowed|returned|lost`) with `summary` (`active`, `overdue`, `estimated_fine_total`), computed loan fields including `accrued_fine_days` and read-only linked `fine_invoice` |
| GET | `/api/v1/portal/student/invoices` | Own invoices with payments |
| GET | `/api/v1/portal/student/invoices/{invoice}` | Own invoice; `403` if another student's or another school's invoice (pass 59) |
| POST | `/api/v1/portal/student/invoices/{invoice}/payments` | Submit a pending manual payment (same payload as staff payment endpoint, ownership and same-school checks enforced) |
| POST | `/api/v1/portal/student/invoices/{invoice}/payments/initiate` | Initiate an online (live or sandbox) payment. Payload: `amount` (≤ balance), `payer_phone?`. Creates only a pending `Payment`; provider callback cannot verify it |
| GET | `/api/v1/portal/parent/children` | Linked children for the guardian account, with guardian summary including `phone_verified` flag |
| GET | `/api/v1/portal/parent/children/{student}/results` | Linked child only |
| GET | `/api/v1/portal/parent/children/{student}/attendance` | Linked child only |
| GET | `/api/v1/portal/parent/children/{student}/library-loans` | Linked child's library loans; same payload/filters as the student endpoint |
| GET | `/api/v1/portal/parent/children/{student}/invoices` | Linked child only |
| POST | `/api/v1/portal/parent/children/{student}/invoices/{invoice}/payments` | Submit pending payment for linked child's invoice |
| POST | `/api/v1/portal/parent/children/{student}/invoices/{invoice}/payments/initiate` | Initiate online payment; creates only a pending `Payment` |

Online initiation responds `201` with `message`, `gateway: {name, mode, status}`,
`redirect_url`, `provider_reference` and `data` (the pending payment). In sandbox mode
`status` is `sandbox_initiated`, `redirect_url` is `null`, `provider_reference` starts
with `SBX-`, and no network request is made. If no usable gateway is configured the
response is `422` with a `payment` validation error explaining why (manual payment
recording remains available).

### 8.6 OpenAPI 3.1 contract

`GET /api/v1/openapi.json` (`api.v1.openapi`) is public, uses `throttle:api` (60/min) and
requires no bearer token or tenant context; it still receives the normal security headers
and CSP (`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`,
`Referrer-Policy: strict-origin-when-cross-origin`). `App\Services\OpenApiSpecification`
builds an OpenAPI **3.1.0** document (`info.title` `IEMS REST API`, `info.version` `1.0.0`,
server `/api/v1`) from the registered `api.v1.*` routes: sorted paths/operations, unique
`operationId`s, path parameters, declared query parameters, request bodies and `$ref`
component schemas/responses, `bearerAuth` (`http`/`bearer`) security on secured routes
(empty `security` for public `openapi.json`, `health` and `auth/login`), `x-route-name`,
`x-permission` and `x-tenant-scoped` metadata, `429` on every operation, plus `401`/`403`
on secured routes and `404` where path parameters exist. `OpenApiSpecificationTest`
verifies the endpoint/CSP headers and document structure, full route/security/permission
metadata coverage, `$ref` resolution and unique operation IDs/path parameters, live error
schemas and live success payload schemas for all 55 operations (5 tests / 1831 assertions).
Pass 54 introduced the contract; pass 63 adds `POST /api/v1/attendance/sync` plus
`AttendanceSyncRequest`, `AttendanceSyncResponse`, `AttendanceSyncAlerts` and
`AttendanceSyncConflictResponse` schemas (409 conflict code enum) and includes `revision`
in the shared session detail schema (`OpenApiSpecificationTest` now 5/1831).

### 8.7 Browser client SDK and PWA shell (pass 55)

`public/assets/iems-api-client.js` is a zero-dependency UMD script (global `IemsApi` in
browsers, `module.exports` in CommonJS) version `1.0.0` covering all 55 API v1 operations
from `/api/v1/openapi.json` (pass 63 adds `attendanceSync` for `POST /attendance/sync`). No
dependency or build step is required; load it with a normal external/nonce'd script tag or
in Node/modern runtimes.

```js
const api = new IemsApi({
  baseUrl: '/api/v1',        // default: manifest-relative api/v1/ or /api/v1
  token: null,               // stored bearer token (or use authLogin)
  schoolId: null,            // sent as X-School-Id when set (platform admins)
  timeout: 15000,            // ms; 0 disables AbortController timeout
});
```

- Options: `baseUrl` (trailing slashes trimmed; when omitted, uses `api/v1/` resolved
  against the page's `link[rel="manifest"]` or `/api/v1`), `token`, `schoolId`, `headers`
  (default request headers), `timeout` (positive milliseconds; 0 or omitted disables the
  `AbortController` timeout) and `fetch` (custom fetch implementation).
- Instance methods: `request(method, path, options)`, `operation(operationId, options)`,
  `setToken(token)`, `setSchoolId(schoolId)`, `getToken()`, plus one method per OpenAPI
  `operationId` (e.g. `authLogin()`, `authMe()`, `studentsIndex()`, `studentsShow()`,
  `financePaymentsVerify()`, `portalStudentInvoicesIndex()`, `attendanceSync()`). Static members:
  `IemsApi.version` (`1.0.0`), `IemsApi.operations` (frozen `operationId => {method, path}`
  map), `IemsApi.IemsApiError` and `IemsApi.IemsApi`.
- Per-call options: `params` (path placeholders substituted with `encodeURIComponent`;
  missing/empty values reject), `query` (keys sorted; `undefined`/`null` skipped; arrays
  append repeated keys via `URLSearchParams`), `body` (JSON-encoded;
  `Content-Type: application/json` is added only when a body is present), `headers`, `token`
  and `schoolId` overrides, and `credentials` (default `same-origin`).
- Default headers: `Accept: application/json`; `Authorization: Bearer <token>` when a token
  is set; `X-School-Id` when `schoolId` is set. Header names are checked case-insensitively
  so explicit headers are not overwritten. The SDK only sends the bearer token it is
  configured with; it does not read or store tokens in cookies/localStorage.
- Responses: body text is parsed as JSON when possible (falling back to text; an empty body
  returns `null`); non-2xx responses reject with `IemsApiError` (`name`, `message`, `status`,
  `body`, `response`). Network failures, timeouts, missing path parameters and unknown
  operations also reject with `IemsApiError` (`status` `0`). `authLogin` stores
  `data.token` automatically (when present) in the instance; `authLogout`/`authLogoutAll`
  clear it.
- Example:

```js
await api.authLogin({ body: { login: 'admin@example.com', password: 'secret' } });
const students = await api.studentsIndex({ query: { q: 'Jane', status: 'active', page: 2 } });
```

PWA/offline baseline: `public/manifest.webmanifest` (`IEMS`, relative `start_url`/`scope`,
`standalone`, PNG icons), `public/sw.js`, `public/offline.html` and `public/assets/pwa/*`
are static files included by `resources/views/partials/pwa.blade.php` in all 7 HTML layouts
and registered from `public/assets/app.js`. The service worker caches only same-origin GET
static assets (`assets/`, `vendor/`) under its scope and uses a network-first navigation
fallback to `offline.html`; API requests (`/api/`) and authenticated HTML are never cached.
Service workers require HTTPS or localhost. Pass 63 adds an attendance-only offline capture
queue (`public/assets/attendance-offline.js`) on the mark page, backed by `localStorage`
(`iems.attendance.queue.v1.<school>-<user>`) and the conflict-safe sync endpoint; it queues
when offline or on network/5xx/auth failure, auto-flushes on `online`/page load, retains
conflict/failed entries for explicit discard, and requires the mark page to already be open
on that device because the service worker still never caches API responses or authenticated
HTML. There is still no general offline authenticated data store, offline course/exam
content cache, push notification flow or native wrapper, and real browser PWA/offline/
service-worker behavior requires manual verification. `ClientSdkTest` (3/66) and
`PwaBaselineTest` (5/94, now syntax-checking `attendance-offline.js`) cover the SDK and
static PWA baseline.

Pass 64 adds no API or route changes. Existing `public/assets/app.js` now progressively
enhances `.table-responsive` tables on load/debounced resize: first-row `thead` labels are
copied to `tbody`/`tfoot` cell `data-label` attributes, tables without
`data-no-mobile-table` and with at least two labels gain `iems-mobile-table`, empty/colspan
cells are skipped, single-cell colspan rows are marked `iems-mobile-empty`, nested tables are
labelled independently per table, and horizontally overflowing wrappers get
`tabindex="0"`/`role="region"` plus a derived `aria-label` (removed when overflow ends).
`public/assets/app.css` stacks labelled rows as cards below 768 px, visually hides `thead`
for assistive technology, handles `tfoot`/empty rows/controls and keeps touch scrolling, thin
scrollbar and `:focus-visible` outline for non-JS/opted-out fallback. All non-PDF web Blade
tables are wrapped (`academic/index`, `results/student` updated; `timetable/index` opts out
with `data-no-mobile-table`). `ResponsiveTablesTest` **4 tests / 302 assertions**; full local
suite **388 tests / 12192 assertions** across 67 classes; no OpenAPI/SDK operation changes
(still 55 operations), no schema/route/permission/dependency/config/env changes. Code commit
`eb6ca47` was pushed to `origin/main`; passes 63-66 were verified by CI run `52077830154` on
follow-up commit `58be45a` (all four jobs including MariaDB 10.11). Static CSS/JS and
rendered-markup tests only: real-device visual, keyboard and screen-reader verification
remains manual.

Pass 65 adds no API or route changes. It adds the anonymous `<x-empty-state>` Blade component
with an inline SVG partial (10 decorative variants, `aria-hidden`/`focusable="false"`, no
inline styles) and migrates all 122 legacy `<div class="empty-state">` blocks across 90 Blade
views to it; `public/assets/app.css` gains illustration/compact and onboarding checklist
styles. `SchoolOnboardingService::checklist()` builds a school-scoped, permission-filtered
7-step setup checklist (current year, grades+sections, subjects, active teacher, active
student, active fee structure, timetable session) returned to the school dashboard, where
the checklist card renders only when visible (hidden when no permitted steps apply or all
visible steps are complete) with an accessible progress bar, completion markers and safe
action links. `OnboardingAndEmptyStatesTest` **4 tests / 267 assertions**; full local suite
**392 tests / 12467 assertions** across 68 classes; 153 Blade views; no OpenAPI/SDK operation
changes (still 55 operations), no schema/route/permission/role/dependency/config/env changes.
Code commit `65ce53e` was pushed to `origin/main`; passes 63-66 were verified by CI run
`52077830154` on follow-up commit `58be45a` (all four jobs including MariaDB 10.11).
Rendered-markup/static tests only: real browser/device visual, keyboard and
assistive-technology verification remains manual.

Pass 66 adds no API v1 changes and one web route: `POST /finance/invoices/bulk`
(`finance.invoices.bulk`, `can:finance.manage`) handled by `Finance\InvoiceController@bulkUpdate`
for the invoice register bulk due-date form. Validation requires 1-200 distinct tenant-scoped
`invoice_ids` and a today-or-later `due_date`; any selection containing a non-`unpaid`/`partial`
invoice is rejected atomically with a validation error, only `due_date` is updated inside a
transaction, and the action audits `finance.invoices_bulk_due_date_updated` before redirecting
back. Exam marks and attendance bulk controls stage changes client-side inside their existing
save forms (with live selection/status regions, labelled checkboxes, marks range validation and
attendance `data-mark-all` scoped per form with change events; published/locked registers hide
the bulk controls); existing save/offline-sync persistence is unchanged. `public/assets/app.js`
adds `bulkSelection()`, `selectedBulkInputs()`, `selectedBulkRows()`, `announceBulkStatus()`,
`updateBulkFormState()`, `handleBulkAction()` and wiring; `public/assets/app.css` adds
`.iems-bulk-toolbar` styles (no inline styles). `BulkActionsTest` **4 tests / 73 assertions**;
full local suite **396 tests / 12550 assertions** across 69 classes; 406 routes (348 web + 55
API v1 + 2 callbacks + 1 CSP report); 34 migrations / 98 tables; no OpenAPI/SDK operation
changes (still 55 operations), no schema/permission/role/dependency/config/env changes.

Pass 67 adds no API v1 route, payload, OpenAPI/SDK operation, permission, role or schema
change (still 55 operations, 406 routes, 34 migrations / 98 tables, 89 permissions / 17
roles). It adds external CSP-safe `public/assets/theme.js` loaded synchronously before CSS
via `partials/theme-init` in all 7 HTML layouts (155 Blade views with `partials/theme-toggle`),
stored/system `data-bs-theme` persistence, accessible toggles/meta sync, Chart.js refresh
helpers (`window.IemsTheme`/`CHART_COLOR_TOKENS`) and dark CSS/offline/print tokens; the
service-worker cache bumps to `v2` and precaches `assets/theme.js`, while `public/offline.html`
remains script-free with `color-scheme: light dark`. `DarkModeTest` **5 tests / 229
assertions**, `AccessibilityTest` **18 tests / 2023 assertions** (dark WCAG AA palette
contrast), `PwaBaselineTest` **5 tests / 99 assertions**; full local suite **402 tests /
12922 assertions** across 70 classes; automated local Chrome verified light/dark rendering,
persistence/system fallback, charts, keyboard activation, contrast and 375 px overflow with
physical-device and actual screen-reader verification remaining manual. Pass 67 code
commit `bacddfa` is pushed to `origin/main` and CI run `52085426243` on commit `ffb8cb8`
passed all four jobs including MariaDB 10.11 (prior verified CI run `52077830154` on
`58be45a` for pass 66).
`vendor/bin/pint --dirty --format agent`, `node --check public/assets/app.js`, `view:cache`
compiled/cleared and `git diff --check` clean. Automated local Chrome (CDP) verification
exercised marks staging + save persistence, attendance staging controls and invoice bulk
due-date update + persistence with the demo database restored afterward; attendance save
persistence is test-covered because the local demo DB had pending pass 63 attendance-sync
migrations; physical-device/touch and actual screen-reader verification remain manual. Code
commit `0238a40`; passes 63-66 are pushed to `origin/main`; follow-up CI fix commit `58be45a`
(explicit `2019/2020` inactive year in `OnboardingAndEmptyStatesTest`) and CI run `52077830154`
on `58be45a` passed all four jobs including MariaDB 10.11, covering pass 66 (prior verified
pass 62 run `51948576654` on commit `6cb7415`).

Pass 68 adds no API v1 route, payload, OpenAPI/SDK operation, permission, role or config/env
change (still 55 operations, 89 permissions / 17 roles, 89/17 unchanged; no dependency
changes). It adds 3 web routes for queued report-card/transcript PDF exports (`POST
/results/students/{student}/pdf-exports` `results.pdf-exports.store` under `can:results.view`;
`POST /portal/parent/children/{student}/pdf-exports` `portal.parent.pdf-exports.store`
linked-child report-card only; `GET /pdf-exports/{pdfExport}/download` `pdf-exports.download`
owner-only tenant-scoped download), migration
`2026_12_27_102855_create_pdf_exports_table.php` creating `pdf_exports`, `PdfExport` model
and factory, `PdfExportService`/`GeneratePdfExportJob`, `PdfExportPruneCommand`
(`pdf-exports:prune {--dry-run}` daily 02:40, 10 schedules), and the server-rendered
`partials/pdf-exports` PDF downloads panel included in `results/student`, `portal/parent/results`
and `analytics/students/show`. Counts: 409 routes (351 web + 55 API v1 + 2 callbacks + 1 CSP
report), 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38 factories,
156 Blade views (was 155), 81 controllers and 10 schedules; legacy synchronous receipt/label/
attendance PDFs remain. New `PdfExportTest` **7 tests / 106 assertions**; full local suite
**409 tests / 13033 assertions** across 71 classes on SQLite; migration applied on local
MariaDB and `pdf-exports:prune --dry-run` reported 0/0. Queued PDFs require a running queue
worker (`php artisan queue:work`); tests use `QUEUE_CONNECTION=sync`/`Queue::fake()` and
`Storage::fake`; no manual real-browser click-through or real database-queue worker
end-to-end run was performed. `vendor/bin/pint --dirty --format agent`, `view:cache`/
`view:clear` and `git diff --check` clean; no JS/assets changed. Pass 68 CI run
`52098582400` on commit `9e41cd1` passed all four jobs including MariaDB 10.11 (prior
verified CI run `52085426243` on commit `ffb8cb8` passed all four jobs for pass 67).

Pass 69 adds no API v1 route, payload, OpenAPI/SDK operation, permission, role, schema or
config/env change (still 55 operations, 89 permissions / 17 roles, 35 migrations / 99 tables,
no dependency changes). It adds 1 web route `GET /results/roster/export`
(`results.roster.export`, `can:results.view` + `throttle:exports`, `format=xlsx|pdf` default
`xlsx`, unknown format and foreign/invalid year/term 404), `XlsxWriterService` (dependency-
free `ZipArchive` XLSX writer), `ResultService::rosterRows()`, `ResultController::exportRoster()`
with shared `filteredStudentsQuery()`, Results-index `Export Excel`/`Export PDF` actions
preserving year/term/grade/section/search filters, and `results/pdf/roster.blade.php`
(landscape school/filter header, summary cards, roster table with readiness badges, empty
state). New `DemoSchoolSeedersTest` **2 tests / 90 assertions** (production guards,
Abadir/Aboker identity, shared historical/current academic data, regression/M&E/comparison,
idempotency), `ResultRosterExportTest` **5 tests / 69 assertions** (filter-preserving links,
XLSX ZIP/XML/content/tenant isolation, filters/empty roster, PDF filtered/empty, permission/
format/foreign-ID guards) and extended `AttendanceAnalysisTest` **8 tests / 183 assertions**
(daily/weekly/monthly/custom attendance PDF exports). Counts: 410 routes (352 web + 55 API v1
+ 2 callbacks + 1 CSP report), 35 migrations (32 application + 3 framework), 99 tables, 84
models, 38 factories, 157 Blade views (was 156), 81 controllers, 89 permissions, 17 roles and
10 schedules; full local suite **417 tests / 13231 assertions** across 73 classes on SQLite;
local MariaDB demo seeding succeeded for both schools. `vendor/bin/pint --dirty --format
agent`, `view:cache`/`view:clear` and `git diff --check` clean; no JS/assets changed; pass 69
CI run `52752073745` on commit `5df1723` (code commit `4f96dac`) passed all four jobs
including MariaDB 10.11 and manual Excel/LibreOffice visual review of roster workbooks
remains outstanding.

Pass 70 adds no API v1 route, payload, OpenAPI/SDK operation, permission, role, schema or
config/env change (still 55 operations, 89 permissions / 17 roles, 35 migrations / 99 tables,
no dependency changes). It adds `format=csv|xlsx|pdf|html` (default `csv`, unknown formats
404) to the existing web custom report export route `GET /reports/custom/{definition}/export`
(`reports.custom.export`, `reports.export` + `throttle:exports`), with `ReportBuilderService`
adding `EXPORT_FORMATS`, `XlsxWriterService` injection, format-aware `download()`, an
`exportRows()` generator and `documentData()` for PDF/HTML. XLSX reuses
`XlsxWriterService::build()` (single-sheet inline strings, bold/frozen header) with XLSX MIME
type, slug/date attachment filename and no-store headers; PDF (DomPDF A4 landscape) and
standalone HTML (`text/html; charset=UTF-8` attachment) share
`resources/views/reports/custom/pdf/export.blade.php` with school/report/filter/row-count
metadata, semantic `scope="col"`/`scope="row"` headers, empty state, `@page` margins,
page-break protection, repeating `thead` and a data-protection footer. Preview/index views
keep their CSV link and add accessible Excel (XLSX)/PDF/HTML export options; snapshots and
scheduled delivery remain CSV-only. `SecurityHeadersTest` excludes `reports/custom/pdf/` from
the CSP inline-style view scan. `CustomReportBuilderTest` extended to **5 tests /
292 assertions** (new pass 70 test **1 test /
64 assertions**). Counts: 410 routes (352 web + 55 API v1 + 2
callbacks + 1 CSP report) unchanged, 35 migrations (32 application + 3 framework), 99 tables,
84 models, 38 factories, 158 Blade views (was 157), 81 controllers, 89 permissions, 17 roles
and 10 schedules; full local suite **418 tests / 13298 assertions** across 73
classes on SQLite; `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and
`git diff --check` clean; no JS/assets changed; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11; manual
Excel/LibreOffice/Google Sheets review of generated custom-report XLSX workbooks and manual
PDF/HTML visual/accessibility review remain outstanding (K-67).

Pass 71 adds no API v1 route, payload, OpenAPI/SDK operation, permission, role, schedule,
dependency or config/env change (still 55 operations, 89 permissions / 17 roles, 410 routes =
352 web + 55 API v1 + 2 callbacks + 1 CSP report, 99 tables, 84 models, 38 factories, 158
Blade views, 81 controllers, 10 schedules). It adds migration
`2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adding
`report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`; 36
migrations = 33 application + 3 framework, 99 tables), applied, rolled back with
`--step=1` and re-applied on local MariaDB. `ReportDefinition` adds `SNAPSHOT_FORMATS`
(`csv`, `xlsx`, `pdf`, `html` with labels CSV, Excel (XLSX), PDF, Standalone HTML), fillable
`snapshot_format`, `snapshotFormat()` (case/whitespace normalization with `csv` fallback for
legacy/unknown values) and `snapshotFormatLabel()`; factory defaults to `csv`.
`ReportBuilderService` adds `formatMeta()` (content type/extension for `csv|xlsx|pdf|html`,
CSV default), uses it for XLSX/HTML (and PDF/CSV snapshot) download headers/filenames, and
makes `generateSnapshot()`/`snapshotPath()`/`downloadSnapshot()` format-aware: CSV keeps
`writeCsv()` and `reports/{school_id}/definition-{id}.csv`; XLSX uses lazy row-counting
`exportRows()` + `XlsxWriterService::build()`; PDF renders
`reports/custom/pdf/export.blade.php` via DomPDF A4 landscape; HTML renders the same
template; non-CSV write failures remove partial files; `report.snapshot_generated` audits
include `format`; snapshot downloads use the configured extension/MIME type.
`ReportDefinitionController` passes `snapshotFormats`, validates nullable `snapshot_format`
with `Rule::in(...)`, falls back to the existing definition format (or `csv`) when omitted/
blank, persists/audits `snapshot_format`, clears stale snapshot and delivery state when
type, filters or format change (delivery-only changes reset delivery state), and uses
format-labeled snapshot messages; index/preview views show the format selector/status/labels;
`RunScheduledReportsCommand` description updated. `ReportDeliveryService` emails format-specific
attachments (extension/MIME from `formatMeta()`, body with `Format: {label}` and
`The {label} snapshot is attached...`, CSV text preserved) and uploads any snapshot format
plus `.sha256` sidecar; `SchoolNotificationMail`/`EmailManager`/`EmailNotifier`/`SendEmailJob`
accept optional `attachmentMime` defaulting to `text/csv` and propagate it across retries.
`CustomReportBuilderTest` extended to **6 tests / 370 assertions** (new pass 71 test **1 test
/ 78 assertions**) and `ReportDeliveryTest` to **4 tests / 152 assertions** (new pass 71 test
**1 test / 19 assertions**); full local suite **420 tests / 13396 assertions** across 73
classes on SQLite; `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and
`git diff --check` clean; no JS/assets changed; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice/Google Sheets/PDF/HTML review and live
SMTP/off-site/queue-worker verification of formatted snapshot delivery remain outstanding
(K-68).

Pass 72 adds no API v1 route, payload, OpenAPI/SDK operation, permission, role, schedule,
migration, dependency or config/env change (still 55 operations, 89 permissions / 17 roles,
410 routes = 352 web + 55 API v1 + 2 callbacks + 1 CSP report, 36 migrations = 33
application + 3 framework, 99 tables, 84 models, 38 factories, 158 Blade views, 81
controllers, 10 schedules). `ReportDefinition::TYPES` adds `library` (Library circulation),
`staff_attendance` (Staff attendance) and `staff_leave` (Staff leave).
`ReportBuilderService` adds `LOAN_STATUSES`, `STAFF_ATTENDANCE_STATUSES`, `LEAVE_TYPES`,
`LEAVE_STATUSES` and `DATE_RANGE_TYPES`; `FILTER_KEYS` adds library
(`library_title_id`, `loan_status`, `date_from`, `date_to`), staff attendance (`staff_id`,
`staff_attendance_status`, `date_from`, `date_to`) and staff leave (`staff_id`,
`leave_type`, `leave_status`, `date_from`, `date_to`); `filterRules()` applies shared
academic-year/grade/section and date-range validation only where allowed, validates
school-scoped `library_titles`/`staff` IDs plus status/type values, and keeps `date_to >=
date_from`; `normalizeFilters()` keeps the new IDs as integers; `filterOptions()` adds
school-scoped `libraryTitles` and `staff`; `describeFilters()` adds human labels. New
queries/columns/rows cover school-scoped library loans (student number/name, title,
barcode, borrowed/due/returned dates, status, fine, renewals, accrued fine days; title,
loan status and inclusive borrowed date range filters), staff attendance (date, employee
number, name, department, position, status, remarks; staff, status and inclusive date
range filters) and staff leave (employee number, name, department, leave type, start/end
dates, inclusive days, status, reason, approved by; staff, leave type, status and overlap
date filters where `end_date >= date_from` and `start_date <= date_to`).
`ReportDefinitionController` passes the new option maps; `resources/views/reports/custom/index.blade.php`
moves date-range inputs into a shared labelled row and adds accessible library/staff
selectors plus updated help text. `CustomReportBuilderTest` extended to **7 tests / 488
assertions** (new pass 72 test **1 test / 118 assertions**); full local suite **421 tests /
13520 assertions** across 73 classes on SQLite; `vendor/bin/pint --dirty --format agent`,
`view:cache`/`view:clear` and `git diff --check` clean; no JS/assets changed; pass 72 CI
run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four jobs including
MariaDB 10.11; manual Excel/LibreOffice/Google Sheets/PDF/HTML
review and live SMTP/off-site/queue-worker verification remain outstanding (K-67/K-68).

## 9. Webhooks and callbacks

Both routes are registered outside `web` and `api` middleware (no session, CSRF or token
auth). Authenticity relies solely on the signed payload. Every callback must verify the
signature using the school's encrypted integration config before any state change.

### 9.1 SMS delivery receipts — `POST /sms/callback/{provider}`

- `{provider}` is the integration slug (`generic_http`, `afromessage`), or the sandbox
  form `sandbox:generic_http` / `sandbox:{provider}`. Integration resolution also accepts
  `school_id` or `school_code` hints in the JSON body; if multiple enabled integrations
  match without a distinguishing hint, the callback is rejected (`404`).
- Signature header: `X-IEMS-Signature` (also accepts `X-Signature`), value
  `sha256=<hex>` or `<hex>`, HMAC-SHA256 over the raw request body using the integration's
  `webhook_secret`.
- Payload (generic/sandbox): `message_id`, `status` (`delivered|failed|...`), optional
  `phone`, `school_id`, `school_code`. Live adapters map their own provider payloads.
- Outcomes:
  - Unknown integration → `404`, logged inbound as `rejected`.
  - Missing/invalid signature → `400`, logged as `invalid_signature`; no outbox change.
  - Invalid JSON or missing message id → `422`, logged as `rejected`.
  - No matching outbox row in the school/provider → `404`, logged as `unmatched`.
  - `delivered` for an `accepted` or `sandbox_accepted` message → sets `delivered` +
    `delivered_at`, logs inbound `delivered`, audits `sms.delivery_confirmed`; repeated
    receipts are logged as `duplicate` (`200`, no change).
  - `failed`/pending/unknown statuses → logged as `ignored` (`200`), message status is
    never regressed or changed automatically. A `failed` receipt does not overwrite
    `accepted`/`delivered`.
- SMS webhooks never update `sms_logs.phone/body` of outbound rows; inbound rows are
  appended to `sms_logs` (`direction = inbound`).
- Local simulation: `php artisan sandbox:configure --school=... --type=sms`, send a test
  SMS or run `php artisan sms:simulate-delivery --school=... [--outbox=ID] [--status=delivered|failed] [--fixture=sms-delivery-callback.json] [--bad-signature]`.

### 9.2 Payment callbacks — `POST /payments/callback/{provider}`

- `{provider}` is an online provider slug (`telebirr`, `cbe_birr`, `ebirr_kafi`,
  `ebirr_coopay`) or `sandbox:{provider}`. Only enabled `live`/`sandbox` integrations are
  used; payload hints `school_id`, `school_code` and `merchant_id` disambiguate. Unknown
  integration → `404`; ambiguous → `422`.
- Same `X-IEMS-Signature` HMAC-SHA256 verification over the raw body. Missing/invalid
  signature → `400` after persisting a `payment_webhooks` row with `signature_valid =
  false` and `processed = false`; the payload is not processed.
- Valid callbacks are normalized (`confirmed`, `failed`, `pending`, `unknown`) and
  persisted first. Duplicate detection uses the unique
  `(provider, provider_transaction_id)` index on `payment_webhooks`; duplicates return
  `200` with `data.duplicate = true` and make no further change.
- **A callback never verifies or rejects a payment.** Only a finance officer decision
  through the UI/API can verify or reject.
- For a `confirmed` callback the service looks up a pending payment in the same school
  with `method = integration.provider` by `provider_transaction_id` (or by `reference` if
  no provider reference is present yet), then checks amount (±0.01), currency, invoice
  number, reference consistency and existing stored transaction reference. On a match the
  payment stays `pending`; a missing `provider_transaction_id` may be attached; audit
  `finance.webhook_matched_pending_verification`; response `200` with
  `data.payment_status = pending`, `data.verified = false`. If the payment is already
  `verified`/`rejected`, no status change is applied (`finance.webhook_ignored_final_status`).
- Mismatched/unknown `confirmed` callbacks, `failed` callbacks and `pending` callbacks are
  **quarantined** (`processed = false`, `error` reason, response `202`, no payment change).
  Audit `finance.webhook_quarantined` is recorded. A `failed` callback never auto-rejects a
  payment; a provider "failed" notice is only evidence for a finance officer to review.
- Local simulation: `php artisan sandbox:configure --school=... --type=payment --payment-provider=telebirr`,
  then `php artisan payments:simulate-callback --school=... [--payment=ID] [--status=confirmed|failed|pending] [--fixture=payment-callback-success.json] [--bad-signature]`.
- Reconciliation: `php artisan payments:reconcile [--school=...] [--minutes=15] [--dry-run]`
  queries configured providers for stale pending payments using the live verification
  endpoint (`base_url` + `verify_path`, default `payments/verify`) or reports
  `sandbox_no_ledger` in sandbox mode. Findings only write audit
  `finance.reconciliation_flagged`; payment status is **never** changed. Scheduled hourly
  at minute 15 with `withoutOverlapping()`.

### 9.3 CSP violation reports — `POST /security/csp-report`

- Registered outside `web` and `api` middleware (no session, CSRF token, bearer token or
  tenant context) and named `security.csp-report`. Throttled by the named `csp-reports`
  limiter at 60 reports/min/IP.
- Advertised on every response through CSP `report-uri /security/csp-report` /
  `report-to csp-endpoint` and `Reporting-Endpoints: csp-endpoint="/security/csp-report"`.
  `Content-Security-Policy-Report-Only` when `security.csp.report_only` /
  `CSP_REPORT_ONLY` is enabled, otherwise `Content-Security-Policy`; settings live in
  `config/security.php` (path, group, limits, channel, `report_only`).
- Accepts `Content-Type: application/csp-report` (legacy single object) and
  `Content-Type: application/reports+json` (Reporting API array/batch; non-CSP report types
  are ignored). Unsupported content types return `415`; malformed JSON/shape returns `400`;
  bodies over 65536 bytes or batches over 20 CSP entries return `413`.
- Whitelisted fields are control-character-stripped and length-capped, and accepted
  violations are logged as `csp.violation` to the dedicated daily `csp` channel
  (`storage/logs/csp-YYYY-MM-DD.log`, warning level, 14 files). No database rows or audits
  are written; accepted reports return `204`.

See `PAYMENT_INTEGRATION_GUIDE.md` and `SMS_INTEGRATION_GUIDE.md` for driver details,
fixtures (`database/fixtures/*.json`) and the credentials checklist.

## 10. Example requests (PowerShell)

```powershell
# Web session sign-in
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$login = Invoke-WebRequest -Uri "http://localhost/iems/public/login" -WebSession $session
$token = ([regex]::Match($login.Content, 'name="_token" value="([^"]+)"')).Groups[1].Value
Invoke-WebRequest -Uri "http://localhost/iems/public/login" -Method POST -WebSession $session `
  -Body @{ _token = $token; login = "admin"; password = "Admin@12345" } -MaximumRedirection 0

# REST API v1 sign-in and call
$apiLogin = Invoke-RestMethod -Uri "http://localhost/iems/public/api/v1/auth/login" -Method POST `
  -ContentType "application/json" -Body (@{ login = "admin"; password = "Admin@12345"; device_name = "powershell" } | ConvertTo-Json)
$headers = @{ Authorization = "Bearer $($apiLogin.token)"; Accept = "application/json" }
Invoke-RestMethod -Uri "http://localhost/iems/public/api/v1/auth/me" -Headers $headers
Invoke-RestMethod -Uri "http://localhost/iems/public/api/v1/students?per_page=10" -Headers $headers

# Fetch the public OpenAPI 3.1 contract
$openapi = Invoke-RestMethod -Uri "http://localhost/iems/public/api/v1/openapi.json"
$openapi.openapi   # 3.1.0

# List routes in the current build
php artisan route:list --except-vendor
```

## 11. Error reference

| Code | Typical cause | Body |
| --- | --- | --- |
| 400 | Webhook callback with missing/invalid signature (logged, no processing) | JSON |
| 401 | JSON/web request without a valid session/token; suspended API user; revoked or expired token | HTML/JSON |
| 403 | Missing permission, missing `api` token ability, cross-school record via explicit check, portal ownership failure, platform admin API without school context, forced password change, API login for privileged account without 2FA | HTML/JSON |
| 404 | Unknown route, cross-tenant implicit binding, inactive school page, unknown callback integration, unmatched SMS callback | HTML/JSON |
| 409 | API action on already-paid invoice/conflicting state; attendance sync conflicts (`session_locked`, `session_changed`, `roster_changed`, `idempotency_conflict`, with `base_revision`/`server_revision`/`server_session`) | JSON |
| 419 | Missing/expired CSRF token | HTML error page |
| 422 | Validation failure (including attendance sync payload errors, missing current academic year, ungraded section or foreign-school students); invalid state transitions (verify/reject/release); API login failure or missing/invalid `two_factor_code`; unsupported webhook payload/ambiguous integration | HTML/JSON |
| 423 | Locked attendance register | HTML |
| 429 | Rate limited: login (5 attempts/60 s per login+IP), API `api` limiter (60/min), 2FA failures (5/60 s per user+IP), or named web per-user limiters `exports` (10/min), `analytics` (20/min), `reports` (30/min) | HTML/JSON |
| 500 | Unhandled exception (check `storage/logs/laravel.log`) | HTML error page |
| 503 | Maintenance mode; API health check when database unavailable | HTML/JSON |

```powershell
# Sign in and keep the session
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$login = Invoke-WebRequest -Uri "http://localhost/iems/public/login" -WebSession $session
$token = ([regex]::Match($login.Content, 'name="_token" value="([^"]+)"')).Groups[1].Value
Invoke-WebRequest -Uri "http://localhost/iems/public/login" -Method POST -WebSession $session `
  -Body @{ _token = $token; login = "admin"; password = "Admin@12345" } -MaximumRedirection 0

# List routes in the current build
php artisan route:list --except-vendor
```

## 10. Error reference

| Code | Typical cause | Body |
| --- | --- | --- |
| 401 | JSON request without session, or API token expired/revoked | JSON error |
| 403 | Missing permission, missing `api` token ability, cross-school record via explicit check, portal ownership failure | HTML/JSON |
| 404 | Unknown route, cross-tenant implicit binding, inactive school page | HTML/JSON |
| 419 | Missing/expired CSRF token | HTML error page |
| 422 | Invalid state in a few `abort_if` paths (already-locked register, same status correction) | HTML/JSON |
| 423 | Locked attendance register | HTML |
| 429 | Rate limited: login (5 attempts/60 s per login+IP) or named per-user limiters `exports` (10/min), `analytics` (20/min), `reports` (30/min) | HTML/JSON |
| 500 | Unhandled exception (check `storage/logs/laravel.log`) | HTML error page |
| 503 | Maintenance mode | HTML error page |
