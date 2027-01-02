# IEMS — Testing Report

Last run: 2027-01-02 (feature pass 81 - dedicated parent/guardian management)
Command: `php artisan test --compact`
Result: **467 passed, 15148 assertions, 0 failures** (83 classes, in-memory SQLite locally; pass 81 code commit `64839d8` / docs commit `7be3a87` CI run `53233387260` on `7be3a87` passed all four jobs including MariaDB 10.11; pass 80 code commit `0b05409` / docs commit `76f2061` CI run `53227910767` on `76f2061` passed all four jobs including MariaDB 10.11; pass 79 code commit `d56a98b` / docs commit `5cb20c7` CI run `53184144071` on `5cb20c7` passed all four jobs; pass 78 code commit `c2e6ce2` / docs commit `023165f` CI run `53175980168` on `023165f` passed all four jobs; pass 77 docs CI run `53090757970` on `5ddea91` passed all four jobs; pass 76 docs CI run `53021524453` on `75e42f4` passed all four jobs; passes 73-75 docs CI run `53019640557` on `b8cbd0a` passed all four jobs; historical CI entries follow: pass 72 CI run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four jobs including MariaDB 10.11; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11; pass 69 CI run 52752073745 on commit `5df1723` (code commit `4f96dac`) passed all four jobs including MariaDB 10.11; pass 68 CI run 52098582400 on commit `9e41cd1` passed all four jobs including MariaDB 10.11 after pass 68 code commit `96adee5`; prior verified CI run 52085426243 on commit `ffb8cb8` passed all four jobs including MariaDB 10.11 for pass 67 after pass 67 code commit `bacddfa` and docs update `ffb8cb8` were pushed to `origin/main`; prior CI run 52077830154 on commit `58be45a` passed all four jobs covering passes 63-66 after the CI fix for a random academic-year collision in `OnboardingAndEmptyStatesTest`; run 51948576654 (commit `6cb7415`) passed all four jobs for pass 62; run 51942463574 (commit `d8da04c`) passed all four jobs for the pass 61 CI fix; run 51895385805 (commit `e179dd5`) covered pass 60 and passed all four jobs including MariaDB 10.11; CI run 51838485917 (commit `641ede4`) passed all four jobs for passes 56-59)

## 1. Test environment

| Item | Value |
| --- | --- |
| Runner | PHPUnit 12.5 (Laravel test harness) |
| Database | SQLite `:memory:` (per `phpunit.xml`) — production uses MariaDB |
| Queue | `sync` (tests that care call `Queue::fake()`) |
| Session | `array` |
| Mail | `array` |
| Cache | `array` |
| `APP_URL` | `http://localhost` |
| Base class | `Tests\TestCase` with shared setup helpers |
| Isolation | `Illuminate\Foundation\Testing\LazilyRefreshDatabase` |

`phpunit.xml` overrides the development `.env`, so running the suite never touches the real
`iems` database.

## 2. Shared test helpers (`tests/TestCase.php`)

| Helper | Purpose |
| --- | --- |
| `seedAccessControl()` | Runs `AccessControlSeeder` (91 permissions, 17 roles, super admin) |
| `userWithRole($school, 'role')` | Creates an active user with a school-scoped role |
| `platformAdmin()` | Creates a user with `super_admin` |
| `academicSetup($school)` | Current year, grade 9 (or supplied level), section, subject; returns models |
| `enrolledStudent($school, $year, $grade, $section, $overrides = [])` | Student + active enrolment |
| `studentUser($student)` | Portal user linked to a student (username = student number) |

## 3. Inventory and results

| Test class | Tests | Assertions | Focus |
| --- | ---: | ---: | --- |
| `SchoolRegistrationTest` | 3 | 18 | Platform-only registration, provisioning defaults, forced password change, unique code, audit |
| `TenantIsolationTest` | 4 | 10 | List scoping, cross-school 404, platform context switch, invoice isolation |
| `AccessControlTest` | 6 | 16 | Teacher/finance boundaries, no `platform.*` for school roles, suspended login, username login, forced change |
| `StudentAdmissionTest` | 7 | 72 | Admission + enrolment + guardian, required phone, duplicate confirmation, verification, portal accounts; pass 78 registration number admission/update/audit, per-school uniqueness including soft-deleted records, cross-school reuse, blank normalization, show/registration-form display, CSV export fallback, API search/resource and null handling |
| `AttendanceAbsenceAlertTest` | 4 | 28 | Verified-only alert, idempotency, correction cancellation, school toggle, honest `pending_configuration` |
| `AttendanceOfflineSyncTest` | 8 | 107 | Pass 63 F-24 offline attendance sync: idempotent create and replay without mutation or duplicate audits/submissions, idempotency conflict on changed payload, stale-revision `session_changed` conflict preserving the server register and resolution after resync, locked-register `session_locked` 409, roster-change/foreign-school rejection, absence alert queued after sync and cancelled when corrected to present, permission/teacher-assignment/401 boundaries, payload validation and current-academic-year requirement (422 not persisted), and mark-page offline cues/live regions plus the web sync route |
| `ResponsiveTablesTest` | 4 | 328 | Pass 64 F-47 mobile-first tables: mobile breakpoint stack/scroll/focus CSS rules, `app.js` label copying/empty-row/nested-table scoping and overflow-derived focusable scroll-region sync, all non-PDF Blade tables wrapped in `.table-responsive` with timetable opt-out, and rendered index-page wrappers/scoped headers |
| `DarkModeTest` | 5 | 229 | Pass 67 F-50 dark mode: all 7 HTML layouts load external `assets/theme.js` before `app.css` with accessible labelled toggles and existing local assets; rendered pages include exactly one toggle and no un-nonced inline scripts; CSS dark custom properties, legacy light-utility/white-panel exceptions and theme SVG chart classes; explicit dark/system/print token parity; every Chart.js colour literal in all 8 chart views maps to `CHART_COLOR_TOKENS` |
| `DemoSchoolSeedersTest` | 2 | 90 | Pass 69 demo schools: both Abadir and Aboker seeders refuse to run in production, create their distinct school branding/users/students/academic data, share matching `2025/2026` and `2026/2027` terms with historical active enrollments, published exams and attendance, historical LMS activity and promotions, and feed regression training/trends, comparative analysis and platform M&E overviews; re-running both seeders is idempotent without duplicate core rows |
| `ResultRosterExportTest` | 6 | 82 | Pass 69 transcript-preparation roster exports: Results-index `Export Excel`/`Export PDF` links preserve year/term/grade/section/search filters; XLSX ZIP entries/XML parse, school/filter header, bold/frozen header row, filtered active-student content, readiness/attendance values, school isolation and empty roster; landscape PDF filtered/empty states; `results.view` permission boundaries and 404s for unknown format or foreign/invalid year/term IDs |
| `PdfExportTest` | 8 | 114 | Pass 68 F-42 queue PDF generation: staff report-card/transcript queueing (row/filenames/params/status, `pdf_export.queued` audit, job dispatch, completion/generation to private local disk, download, expiry); permission/type/invalid-year boundaries; parent linked-child report-card-only queueing (`type=transcript` ignored), unlinked-child 403 and invalid/mismatched year/term 404; owner-only tenant/completed/unexpired/existing-file download guards; failed generation recording error/audit/expiry and removing partial files plus job `failed()` handling; `pdf-exports:prune` expired/stale record/file removal, dry-run no-op, future-record retention, audit and schedule presence; rendered PDF downloads panel/forms/states on staff and parent results |
| `AccessibilityTest` | 18 | 2286 | Rendered public/auth/app/error document shells (`lang`, skip link to focusable `#main-content`, `main` target, hidden decorative icons, image alt text, labelled form controls), primary/main navigation landmarks, sidebar toggle `aria-controls`/`aria-expanded`/label, active sidebar links `aria-current="page"`, account menu label, flash success/warning `role="status"` and errors `role="alert"` (`aria-atomic`), error page shell, static scan of all Blade views for icon `aria-hidden`/table `th` scope/icon-only control names/canvas `role="img"`+name, skip-link layouts, CSS/JS hooks (`skip-link`, `:focus-visible`, `prefers-reduced-motion`, sidebar dialog/`aria-modal`/Tab focus trap/Escape focus return), static scan of all 87 GET filter controls for programmatic labels across 40 views, static scan of every non-GET form control across Blade views using a quote/parenthesis-aware Blade tag scanner (`aria-label`/`aria-labelledby`, associated `<label for>` or wrapping label; hidden/submit/button/reset/image excluded), rendered GET filter labels on seven index pages (users/students/staff/teachers/finance invoices/analytics/SMS campaigns), rendered non-GET form labels on 11 index/create pages (settings/academic/students create/staff/teachers create/users/exams create/announcements/indicators/finance fees/LMS courses create), analytics/attendance chart accessible names, `aria-describedby` data tables and `<details>` data disclosure; pass 36 adds labelled library renew/status controls to the static scan; pass 45 adds two CSS contrast tests parsing `public/assets/app.css` variables/rules and computing relative-luminance ratios: text palette/body/muted/accent/button hover/navy titles/form labels/avatar/login brand ≥4.5:1, sidebar text on both gradient ends ≥4.5:1, six soft badges and five stat icons ≥4.5:1, and form control borders ≥3:1 on white and page background; pass 55 adds labelled modal close button coverage and PDF template semantic/print/WCAG AA contrast checks; pass 67 adds dark-theme palette WCAG AA contrast checks across text, muted/heading/accent, sidebar, badges, stat icons, form controls, links, chart tokens and button states alongside explicit/system/print tokens; pass 78 adds the student master roster PDF template to the PDF semantic/print/contrast checks |
| `PwaBaselineTest` | 5 | 99 | Pass 55 manifest metadata/relative scope and existing 192/512/maskable PNG icon dimensions/MIME; service-worker static-only precache (`CACHE_NAME = CACHE_PREFIX + 'v2'` in pass 67), API/navigation caching exclusion and offline fallback; PWA partial included in all 7 HTML layouts with rendered manifest/theme/apple-touch/icon metadata and CSP `manifest-src`/`worker-src`; accessible script-free offline page with `color-scheme: light dark`; `node --check` on SW/app/SDK scripts plus pass 63 `attendance-offline.js` and pass 67 `theme.js`, and `assets/theme.js` precache assertion |
| `BulkActionsTest` | 4 | 73 | Pass 66 F-49 bulk actions: invoice bulk due-date update restricted to selected open (`unpaid`/`partial`) invoices in the current school (paid untouched, cross-tenant/other-school rejection, atomic rejection of non-open selections, empty/past-date validation, audit `finance.invoices_bulk_due_date_updated`), `finance.manage` permission enforcement with unchanged data for teachers/principals, rendered bulk controls on editable exam marks/unlocked attendance/finance-manage invoice registers, locked/published hiding, disabled paid-invoice checkbox and static JS/CSS progressive-enhancement hooks |
| `OnboardingAndEmptyStatesTest` | 4 | 284 | Pass 65 F-48 empty-state illustrations and onboarding checklist: `SchoolOnboardingService` checklist completion/inactive-record exclusion/cross-school isolation/progress/hiding when complete, permission-aware school dashboard rendering and hiding (school_admin 7 steps, finance officer fee step only, principal none), representative illustrated empty states with accessible hidden SVG and no inline styles, static all-view `<x-empty-state>` usage (>100 usages) with no legacy empty-state markup, and accessible rendering of all 10 SVG variants |
| `AcademicOperationsTest` | 2 | 25 | Attendance register lock (423/422), attendance reports; timetable overlap rejection for section/teacher/classroom, valid slot, removal |
| `StaffAttendanceAndLeaveTest` | 6 | 138 | Daily staff register mark/update, inactive/future/cross-school rejection; leave request validation, approval/rejection with automatic staff-attendance marking across the leave range (updating existing rows, colleague/school isolation, overlap idempotence, rejected-leave no-op, audit count), re-review 422, tenant scoping, view-only role; register locking (empty/duplicate 422, locked direct save 423, lock audit, permission boundaries), correction requests on locked dates (locked-only, no-op/duplicate 422, tenant-scoped review 404), approval updating the record in a transaction, rejection leaving it unchanged, audit rows; approved leave skipping locked dates with audit/flash note |
| `ItemAnalysisTest` | 5 | 137 | Pass 56 response entry/objective auto-scoring/written marks, descriptive stats (count/mean/median/population SD/min/max), difficulty, 27% upper/lower discrimination, point-biserial correlation, distractor counts/percentages, unanswered counts, `<4` marked-student warning, absent-student zero totals, unmarked-student response exclusion, written mark bounds, enrollment validation, teacher section authorization, cross-school 404 isolation and rendered response/analysis views |
| `CoursePublicationAndMessagingTest` | 2 | 139 | Pass 57 course approval workflow (draft -> pending -> published/approved or rejected back to draft with required note, resubmission clearing note, unpublish to archived, status guards, creator/instructor submission, reviewer-only `lms.courses.publish`, instructor self-approval denial, tenant 404, audit rows and approval UI) and messaging recipient restrictions (student assigned-teacher/enrolled-instructor list, teacher authorized students/guardians + colleagues, parent children's teachers + oversight, school-wide principal oversight, inactive/cross-school exclusion, disallowed recipient validation, audited read-only oversight thread view, participant-only reply, non-participant 403 and cross-school 404) |
| `GuardianManagementTest` | 8 | 341 | Pass 81 dedicated parent/guardian management: directory/profile permissions and navigation, tenant-scoped shared guardians visible through active-school `student_guardians` links including archived/merged students, search/filters/stats/archived links, contact normalization and combined validation with global phone uniqueness refusal on create and verification reset on phone change, idempotent audited verify/unverify toggles, transactional idempotent parent-portal account provisioning with collision handling and archived-only block, audited link/unlink primary/emergency rules, and review-only archived/merged profiles |
| `ParentPortalExperienceTest` | 5 | 181 | Pass 58 linked-child parent portal breadth: child profile, results/report-card PDF period filters, attendance history/status filtering, timetable, assignments, LMS learning engagement, library/e-library resource summaries/loans, payment obligations/history, school announcements, teacher/office contacts, guardian SMS notification history and secure message prefill; accessible server-rendered SVG performance graphs; empty states; unrelated-child 403, cross-school/unknown 404, parent/student credential separation, invoice ownership and `portal.parent.child_accessed` audit rows |
| `BillingPolicyAndReportingTest` | 8 | 204 | Pass 59 modules 40 and 42: fee-type categories/effective-dated structures, LMS/school-fee invoice separation, discounts/scholarships/active exemptions and zero-payable handling, idempotent generation preserving existing invoices, LMS policy/lifecycle/grace/renewal/suspension/refund settings and period cycle roll-forward, disabled/future-dated fee and institutional exemptions, independent optional/public-course pricing (`course_id` invoices), compulsory school-provided material access, active student/school/published/grade/tenant/enrolment boundaries without invoice creation for ineligible courses, tenant-scoped audited exemption CRUD, exclusive revenue streams/refunds/discounts/scholarships/transactions/receipts/school summary/revenue-share reports, and settings/policy/revenue-share ≤100% validation |
| `AttendanceAnalysisTest` | 8 | 183 | Pass 60 module 44: attendance report summary/breakdowns/follow-ups/accessible chart markup; daily/weekly/monthly/term/annual/custom period resolution with swapped reversed ranges and cross-school term/year 404s; configurable follow-up thresholds with validation, preservation when omitted, safe fallback/boundary clamping and disabled consecutive rule at zero; CSV/PDF exports (pass 69 extends PDF coverage to daily, weekly, monthly and custom date ranges), unknown format 404 and role denials; tenant isolation; platform cross-school attendance comparison with date filter and school-admin denial |
| `StudentPerformanceMonitoringTest` | 4 | 109 | Pass 60 module 43: integrated single-student dashboard combining published-only subject results/examination scores/term and annual averages, attendance/absenteeism/streaks/follow-up alerts, assignment completion, LMS activity/course progress, enrolment history, promotion decisions, multi-year historical comparisons and accessible trend chart/table; list filters/search/status/grade/section and year switching; authorization, tenant/cross-school guards and invalid year 404; empty states; pass 61 stabilization sets `middle_name => null` to avoid an occasional Faker-generated full-name mismatch |
| `RegressionServiceTest` | 7 | 176 | Pass 61 module 45: deterministic leakage-free historical student-period model from published marks only with prior-only predictors (prior average, subject performance, attendance/absence, assignment completion/marks, LMS engagement, lesson completion, quiz performance, historical academic progress), temporal/student holdout split, OLS multiple regression with feature selection and train/test metrics, held-out logistic support classifier (skipped when training classes are insufficient), training-only descriptives/correlations/simple regressions, three-period trend/forecast, student/level forecasts with approximate intervals, model metadata/limitations/advisory disclaimers, insufficient-data and single-period refusal, future-attendance leakage refusal, analytics dashboard metadata/charts/tables, and platform latest-model forecast aggregation/access boundaries |
| `ComparativeAnalysisTest` | 4 | 189 | Pass 61 module 46: school comparison service and dashboard observed indicators/accessible chart markup, grade/section/subject/period filter narrowing (including term-selected progression exclusion), tenant isolation, insufficient-data/no-data state and permission boundaries (cross-school query IDs 404), and platform multi-school comparison matching shared period names, aggregating school totals and denying school-scoped admins (403) |
| `MonitoringEvaluationTest` | 5 | 260 | Pass 62 module 47: M&E evaluation of all 18 indicators with honest unavailable reasons and school/year/term/grade/section/subject filters (configured/with-data/threshold status counts, term-selected promotion/graduation unavailable, registration trend, subject note, school performance mean, teacher workload, retention/dropout proxy), empty/unmatched-period no-data handling, school overrides/custom/inactive definitions merged over defaults, definitions CRUD/permissions/tenant 404/restore-defaults/audits, and M&E/platform dashboard rendering with accessible Chart.js charts/data tables, no inline styles, single-school platform evaluation and school-admin platform denial |
| `ExamResultsTest` | 4 | 44 | Lifecycle draft→published, summary/averages, item analysis, immutability, hiding unapproved marks; batch result-average parity and tenant-scoped batch aggregates; exam detail approval history renders approver names (pass 52 `ResultApproval::user()` relation fix) |
| `StudentRegistrationAndTransferTest` | 4 | 66 | Pass 76 printable student registration form rendering and tenant/permission guards, transfer history/account suspension/audit, validation/permission/cross-school guards, external destination, and re-admission restoration/history/audit |
| `CertificateLifecycleTest` | 3 | 102 | Pass 77 admission/enrollment certificate issuance snapshots and required-enrolment validation, QR/logo show/PDF rendering, replacement reissue with new verification number/copied metadata/history/audit, duplicate and chained reissue rules, permission/reason/tenant validation, and public verification of reissued/replacement certificates |
| `StudentIdCardPdfTest` | 1 | 13 | Pass 77 printable student ID card and PDF rendering, filename/content-type, `students.view` permission boundaries and cross-school 404 isolation |
| `StudentDuplicateMergeTest` | 4 | 124 | Pass 79 controlled duplicate student detection and merging: identity-signal candidate pairs (name+DOB, national ID, registration number, shared guardian/phone), permissions/tenant/focus filtering, non-mutating merge preview, archived read-only profile UI, transactional merge record transfer with conflict preservation on the archived source, blank-field profile fill, guardian pivot dedupe/flags, portal move/suspension, snapshots/merge log/audit, target merge history, merged-source redirect, roster/default/duplicate exclusion, duplicate portal suspension, and endpoint validation/confirmation/self/cross-school/archived guards |
| `StudentRosterTest` | 9 | 373 | Pass 78 authoritative student master roster: current/latest-year default, required columns/export links/print, year/grade/section/subject (grade constraint and grade-less subject)/class-teacher honorifics/combined filters, gender and enrollment/student statuses, historical and soft-deleted students, service row fallbacks, search across names/numbers/guardian/tenant isolation, invalid/foreign filter 404s, role permissions, trashed photo route, CSV/XLSX/PDF/empty/filtered/historical exports with signatures, PDF template rendering, shared roster use by exams/attendance/results, rejection of non-roster attendance students and empty mark roster without a current year |
| `ExamMarkCorrectionTest` | 4 | 53 | Pass 75 audited corrections for published/locked results: old/new correction history, mark update, result-approval and audit-log entries, results recalculation, rendered correction history, permission/role boundaries, reason/range/changed-value/publication validation, absent-to-mark and mark-to-absent corrections, and cross-school 404 denial |
| `CertificatePromotionTest` | 3 | 56 | Pass 73 auto-populated promotion certificates: eligibility from published results and applied next-grade promotion, average/rank snapshot meta, duplicate reuse, single/bulk issuance, PDF output, public verification details and permission/tenant guards |
| `TimetablePdfTest` | 3 | 32 | Pass 74 printable timetable PDFs: shared grid data, school header, class/section/student copy, teacher honorifics (`Mr.`/`Mrs.`/`Miss`), title legend, staff/parent PDF endpoints, linked-child checks and permission/tenant guards |
| `ExamMarkImportTest` | 4 | 109 | Pass 47 marks CSV import wizard: permission boundaries, template download, tenant/exam/user/token 404 isolation, empty upload rejection, mapping duplicate/missing-required validation, dry-run preview makes no writes, first-25-row preview and CSV error report, confirm requires preview stage, upserts `exam_marks` on `exam_id` + `student_id` preserving `entered_by`/setting `updated_by`/blank remarks null, absent rows null marks, audits `exam.marks_imported`, deletes temp state, rejects duplicate/mismatched/ambiguous roll rows, invalid absence flags, absent-with-marks, non-numeric/out-of-range marks and long remarks, locked/published exam blocking (403 on error report) |
| `GuardianImportWizardTest` | 4 | 123 | Pass 48 guardians CSV import wizard: permission/template/tenant/user/token 404 boundaries, `Import guardians` link visibility, BOM/export-style header auto-mapping, empty upload rejection, duplicate/missing-required mapping validation, dry-run preview makes no writes, first-25-row preview and CSV error report, confirm links only valid rows (reuses guardians by phone, first guardian primary, `phone_verified_at` null), audits `guardian.imported`/`guardian.linked`, deletes temp state, confirm-before-preview rejection, row validation failures (missing name, bad alt phone, long address/language, invalid booleans), inactive/cross-school student rejection and confirm-time status recheck |
| `ReportDeliveryTest` | 4 | 152 | Pass 50 scheduled report delivery (plus pass 71 XLSX scheduled-delivery attachment/MIME/body and off-site `.sha256` coverage): delivery email/offsite configuration requires `reports.export` in addition to route access and is validated/trimmed, `reports.custom`-only updates preserve existing delivery settings and attempts to set delivery are refused (403), cross-school 404 isolation and unique names preserved; scheduled runs email the generated CSV attachment (`Mail::fake()` + sync queue → `sent`) and upload the snapshot plus `.sha256` checksum sidecar to `Storage::fake('offsite')` under `{path}/{school_id}/definition-{id}/{filename}` with `report.delivery_completed` audit and stored `last_delivery_*`; pass 71 adds a scheduled XLSX snapshot delivery test asserting `.xlsx` attachment name, spreadsheetml MIME, format-aware email body, identical off-site XLSX upload plus `.sha256` sidecar and delivery audit; manual snapshots stay local only; honest failure coverage for unconfigured `log` mailer (`unconfigured` `EmailLog`), missing/failed off-site disk with artifact cleanup, partial delivery (`partial` audit), delivery reset when settings change without clearing a valid snapshot, snapshot/type-filter changes clearing delivery state and command failure exit code |
| `CustomReportBuilderTest` | 7 | 488 | Pass 49 custom report builder (plus pass 70 live XLSX/PDF/HTML export formats, filters, empty states and permission/tenant/unknown-format guards, preview export format links, pass 71 configurable snapshot formats/invalidation, and pass 72 library circulation/staff attendance/staff leave sources): `reports.view` preview/index vs `reports.export` CSV/snapshot download vs `reports.custom` manage gates, cross-school 404 isolation for preview/export/snapshot/update/delete, unique name per school and trimmed duplicate rejection, invalid type/schedule and attendance date range validation, cross-school filter value rejection, stored filters restricted to type-allowed keys and audited creation; CRUD/edit form, active-default and `all` student status filters, attendance status/date range filters, finance category/status filters, results publication/subject filters, dry-run previews (25-row limit, totals, no writes) and streamed filtered CSV content for all four report types; local snapshot generation/download/failure audits, `reports:run-scheduled` dry-run no writes, school-scoped due runs, 1/7/30-day due windows, broken-definition failure exit/status/audit and unknown-school failure, snapshot preservation on name/schedule-only update, snapshot clearing on type/filter change, deletion cleanup and manual snapshot failures; pass 71 snapshot-format validation/default/CSV-fallback, XLSX store/audit/form/preview, XLSX/PDF/HTML snapshot content/path/download MIME/filename/audit, format-change invalidation clearing snapshot and delivery state with download 404, update audit `snapshot_format`/`snapshot_cleared`, omitted-format preservation and name/schedule-only snapshot preservation; pass 72 new `library`/`staff_attendance`/`staff_leave` type/filter options and school-scoped `libraryTitles`/`staff` option lists, invalid/cross-school filter rejection (422), library title/loan-status/borrowed-date filtering with student/title/barcode/date/status/fine/renewals/accrued-fine-days columns, preview/CSV/HTML snapshot rows, snapshot invalidation and tenant isolation, staff attendance staff/status/date filters with employee/department/position/status/remarks columns and tenant scoping, staff leave staff/type/status/overlapping-date filters with inclusive days/approver display, and cross-school preview/export guards |
| `LmsFinanceAccessTest` | 3 | 31 | Free enrolment, paid gate until verified payment, portal submission, cross-student invoice denial |
| `LmsModulesTest` | 5 | 67 | Assignment submit/grade/replace rules, quiz creation/types/auto-grading/attempt limit, library upload/download/tenant scoping, messaging threads/read/reply/isolation |
| `AdminAndDocumentsTest` | 6 | 111 | User CRUD/status/self-suspend, role permissions/system-role protection, settings/SMS templates/encrypted integrations/provider resolution, audit filters, PDF smoke tests (report card, transcript, receipt, unverified receipt 404), certificate issue/verify, password change, login throttling |
| `AnalyticsAndReportsTest` | 3 | 29 | Analytics dashboard aggregates on SQLite, reports index + CSV exports (students/attendance/finance/results), permissions/404 |
| `AnalyticsCachingTest` | 11 | 167 | Pass 40-44 analytics dashboard, API overview and reports index cache hit, write-triggered recomputation via model events, `?refresh=1` recomputation (web, API and reports), `ANALYTICS_CACHE_TTL=0` disabling caching (including reports), per-school/per-year cache key isolation, school-scoped invalidation (writes in another school leave its cache intact), `Course` write invalidation, permission denial not populating the cache (including report cache), API `cached`/`generated_at` freshness, shared failing-cache helper forcing cache-store `get`/`put`/`forget`/`forever` exceptions: web live fallback with notice, invalidation write failure ignored with writes succeeding, API overview live fallback, and reports live fallback with "Reports cache unavailable" notice and no Refresh link; pass 52 database-cache regression coverage with `DatabaseStore` and object serialization disabled (analytics and reports cache hits rehydrate collections safely) |
| `PromotionTest` | 4 | 28 | Applied promotion, same-year refusal, graduation, bulk approval decisions |
| `PublicSiteTest` | 3 | 15 | Active-only directory, inactive school 404, certificate verification states |
| `DatabaseBackupTest` | 12 | 133 | Pass 46 makes the in-memory SQLite guard independent of the default connection; encrypted SQLite `db:backup` by default (`IEMSENC2` header, non-plaintext, `.sha256` sidecar, audit `sha256`/`encrypted`), decrypt round-trip with `PRAGMA integrity_check`, `backup:decrypt` overwrite guard/`--force`/same-path refusal, plain `--no-encrypt` and `BACKUP_DB_ENCRYPT=false`, missing-key failure with no artifacts/audit, mixed-format retention pruning with sidecars, tamper/wrong-key/truncation/trailing-data/malformed `backup:verify`/`backup:decrypt` failures with output cleanup, streamed 2 MiB+ encryption, legacy one-shot `IEMSENC1` readability, empty-file authenticated frame, in-memory refusal, `--keep` validation; pass 33 adds `Storage::fake('offsite')` upload of the encrypted dump and `.sha256` sidecar under `BACKUP_OFFSITE_DATABASE_PATH` with matching hash/content and `system.backup_uploaded` audit, `--no-offsite` skipping with no remote files or upload audit, and missing-disk upload failure preserving the local backup and auditing `system.backup_offsite_failed` |
| `AcademicAndDirectoryTest` | 3 | 179 | Academic years/terms/grades/sections/subjects/classrooms CRUD, validation (including grade level bounds 7-12 on create and update), delete/current guards, audit, cross-school 404; teacher/staff directory CRUD, employee numbers, optional account provisioning; teacher assignment rules |
| `StudentRecordsAndAnnouncementsTest` | 3 | 100 | Student archive soft-delete + portal suspension + audit; CSV import validation/mixed rows/warning counts/guardian creation; CSV export scoping/filter; announcement CRUD, audience/public/date visibility and tenant boundaries |
| `FinanceAdjustmentTest` | 4 | 157 | Pass 51 explicit finance adjustment ledger records: `finance.adjust` permission and role grant boundaries (`finance.view` read-only viewers can inspect but not record), manual adjustment validation (missing direction/student/amount/reason, mismatched or cross-school student/year/fee type/invoice), generated `ADJ-` references, `credit|debit`/`manual|refund|scholarship` labels, audit `finance.adjustment_recorded`, ledger filters/search and tenant isolation, factory consistency; approved-refund credit-only entries that derive student/year/invoice, reject pending/missing/cross-school/over-cap/duplicate refunds and leave verified payments, receipts, refundable balances and invoice balances/status unchanged; active-scholarship entries with fixed-discount caps, optional same-student invoice ownership, no duplicate scholarship adjustments, no invoice mutation and independent percentage-scholarship amounts; direct service validation of zero amounts and unknown sources |
| `FinanceWorkflowTest` | 3 | 93 | Refund requests against verified payments, reserved refundable balance, approve/reject permission and audit, no payment/invoice mutation; scholarship records, validation, toggle, delete, tenant scope |
| `LmsDiscussionsAndCertificatesTest` | 2 | 81 | Course discussions (participants vs outsiders, draft restriction, hidden visibility/reply 403, moderation toggle, announcements), auto-issued course certificate, ownership access and public verification |
| `IndicatorsAndAccountManagementTest` | 3 | 97 | Educational indicator CRUD including the new pass 62 fields (`calculation_method`, `responsible_unit`, `performance_threshold`, `threshold_direction`), unique code per school, filters, audit, cross-school guards; profile update with privileged-field protection; guarded role deletion |
| `SettingsAndRateLimitTest` | 2 | 59 | Student number format validation/preview/persistence/generation/lock after issuance (allows re-saving same format), per-user 429 throttling on analytics and student exports, independent buckets per user |
| `EmailChannelTest` | 2 | 40 | School-scoped email template CRUD, permissions and tenant isolation, provisioned defaults, honest `unconfigured` log with `log` mailer, test-email queueing, configured SMTP + `Mail::fake()` sent assertions, subject/body placeholder rendering, inactive template skip, transport diagnostics, failed transport retried 3 times ending `failed` |
| `FilesBackupTest` | 3 | 69 | Encrypted `backup:files` archive (`IEMSENC2` header), SHA-256 sidecar, 4-file archive including `.env`, retention pruning, `Storage::fake` off-site upload + audit rows, `backup:verify` checksum/readability/tamper failure, restore drill with overwrite guard and `--force`, zip-slip rejection, required `--target`, platform-only `backups.manage` screen with list/checksum/download/traversal/missing-404/audit including `.sql.enc`, database/files encryption state and forbidden school roles |
| `SmsTestMessageTest` | 3 | 44 | Settings test SMS permission/validation, honest `pending_configuration` without provider, school-scoped live generic HTTP `accepted` with HTTP request/log assertions, `failed` on HTTP 503 without retry, recent SMS log, audit; never writes `delivered` |
| `FeeAndCourseCrudTest` | 2 | 87 | Fee type/structure create/update/delete with validation, duplicate codes, cross-school 404, delete guards and audit; course edit form and update rules, admin-only delete with enrollment guard and file cleanup, tenant/role denials, audit |
| `FinanceIntegrityTest` | 4 | 113 | Staff/portal duplicate provider transaction ID rejection scoped by school and method (allowed for different method/school, nullable references unaffected), database unique constraint backstop; rejected payment reference release by a verifier (permission/tenant checks, rejected-only guard, Payments UI action, audit with old/new values, reuse of the freed ID, pending-reference refusal); bulk invoice generation from active fee structures (grade-specific/school-wide matching, inactive structures/year/school isolation, existing skip, inactive/withdrawn students, re-run/no-structure warnings, permission/tenant validation, audit) |
| `ApiV1Test` | 16 | 161 | REST API v1: health check; login/token issue/list/revoke/logout-all + revoked/unknown token 401; invalid/suspended/forced-password login rejection; login rate limit 429; 2FA-enabled school admin login with TOTP codes (including next-step code); permission middleware and cross-school isolation; platform `X-School-Id` context (unknown 404, absent 403) and orphan school context; academic/student/staff/attendance/exam/LMS/SMS/analytics JSON endpoints; finance pending payment recording, verify/reject/release-reference boundaries, duplicate provider reference 422, over-balance 422; student/parent portal ownership and staff-role restrictions; pass 35: `api` ability enforced (403 without it), expired-token rejection and `sanctum:prune-expired` pruning, login-issued token `expires_at` |
| `SmsSandboxWebhookTest` | 9 | 88 | Settings mode validation (`test`, `sandbox`, `live` accepted; unknown mode rejected); sandbox test SMS `sandbox_accepted` with no HTTP exit; sandbox without `webhook_secret` stays `pending_configuration`; signed delivery callback `accepted`/`sandbox_accepted`→`delivered` with `delivered_at` + audit and duplicate idempotency; late/failed callback logged `ignored` without status regression; invalid signature/missing message id/unknown provider logged + rejected; live integration callback with matching secret; `sandbox:configure` + `sms:simulate-delivery` (incl. `--bad-signature` and fixture); `sms:simulate-bulk` sandbox contract + refusal when live SMS integration enabled |
| `PaymentSandboxWebhookTest` | 12 | 218 | Portal web invoice pages show unconfigured reason vs sandbox gateway state, student and linked-guardian web initiation create pending payments (`SBX-` reference, audit, invoice unchanged, no HTTP), balance validation, cross-student/cross-child 403, test-mode gateway 422 with no payment; sandbox online initiation creates only a pending payment (no HTTP, `SBX-` reference, audit); unconfigured/test-mode initiation `422`; signed confirmed callback keeps payment pending + audits matched, duplicate idempotency, then finance API verify is the only path to `verified`; amount/currency/invoice/reference mismatch quarantine (`202`, `processed=false`, no payment change); unknown/failed/pending/unsupported/invalid-JSON callbacks quarantined without auto-reject; invalid/missing signature stored `signature_valid=false` and rejected before processing; unknown integration 404; callbacks for already-final payments ignored; missing provider reference attachment via payment reference; `sandbox:configure`/`payments:simulate-callback` + success/failed fixtures; `payments:reconcile` sandbox honesty (`sandbox_no_ledger`) and live mocked findings flag audit only without changing status, dry-run |
| `SmsCampaignTest` | 16 | 316 | Campaign audience preview filters (grade/section/guardian scope/verified/status) with dedupe and missing/invalid phone counts, tenant exclusion, teacher/staff/student portal audiences, validation and mismatched-section rejection, RBAC (`sms.view`/`sms.campaigns`), draft save/delete, sandbox dispatch via `sendBulk` contract with no HTTP and signed-receipt `delivered` transition, no-provider `pending_configuration`, processed-campaign dispatch protection, cross-school 404 isolation, GSM-7/UCS-2 segment calculator; scheduling validation (future `scheduled_at` required), `sms.campaign_scheduled` audit, scheduler leaves future campaigns untouched and queues due campaigns through the sandbox job, early dispatch and cancellation of scheduled campaigns, school campaign switch blocks send/schedule/draft-dispatch while drafts still save, per-campaign recipient limit and UTC daily quota enforcement with per-school defaults, preview JSON limits, scheduler deferral on daily limit/disabled switch and permanent failure with audited `failure_reason` and visible UI message, Settings school form save/validation of campaign switch/limits |
| `AdministrationSurfacesTest` | 3 | 62 | Platform settings permission boundary, persistence to `system_settings`, audit, validation, platform name in titles and maintenance notice banner rendering/clearing; finance payment instructions permission boundary, per-school isolation, validation, audit and student portal invoice rendering; message oversight permission boundary, school isolation, search filtering/empty state and moderator access to non-participant threads |
| `NotificationInboxTest` | 4 | 81 | Absence register save creates idempotent in-app notifications for linked student/guardian accounts (same school, active only, portal attendance deep links, foreign guardian excluded, school switch suppression); announcement notifications respect audiences (`students`/`staff`/`public`), active/school scope, author exclusion, draft suppression, draft→published transition and no duplicates on edit; payment verify/reject notify linked portal accounts with invoice links and rejection reason while pending payments stay silent; inbox auth redirect, own-notification listing, unread filter/counts, mark read/read-all, cross-user 404 and safe internal `open` redirect (unsafe URLs fall back to inbox) |
| `StudentImportWizardTest` | 5 | 113 | Import wizard/template permission boundaries; cross-school academic year and empty-file rejection; BOM/export-style headers and auto-suggested mapping; token ownership and tenant 404s; mapping duplicate/missing-required validation; dry-run makes no writes; preview/error-report CSV contents; confirm imports only valid rows with enrollment/guardian/audit and deletes temp state; confirm requires preview; dry-run capacity rejection; confirm-time capacity re-check when the section fills after preview; pass 78 registration_number template column/example, trimming, dry-run no persistence, in-file duplicate rejection, per-school existing and soft-deleted duplicate rejection, valid import persistence and unchanged existing/trashed values |
| `XlsxStudentImportTest` | 3 | 79 | Pass 80 Excel/XLSX student import: dependency-free `XlsxReaderService` parsing shared/inline/formula strings, sparse cell references, custom worksheet relationships, built-in/custom date number formats and 1900/1904 date systems; XLSX template headers/example/MIME download; full wizard flow with Excel date/number cells, column mapping, preview, validation errors, confirm import, guardian/enrollment/registration-number creation, Excel audit/source_format, temp-state cleanup and ownership/tenant 404s; legacy `POST /students/import` XLSX delegation; malformed/missing-sheet/invalid-XML/empty/unsupported `.xls` rejection without writing records |
| `TimetableSubstitutionsAndInvigilationTest` | 2 | 137 | Substitutions: permission boundaries, academic-year/weekday/date and session-without-teacher validation, inactive/cross-school/absent/busy substitute rejection, pending and direct-assigned creation, duplicate guard, assign/replace conflict checks including overlapping substitutions, index filtering and invalid-date fallback, tenant 404s, delete permission and audits; invigilation: permission boundaries, active same-school teacher/classroom validation, duplicate teacher and single-lead rules, role validation, wrong-exam/tenant 404s, same-date cross-exam warning, roster/read-only rendering, remove permissions and audits |
| `LibraryCatalogueAndLendingTest` | 10 | 525 | Catalogue permissions/role grants, guest redirect, tenant-scoped catalogue/cross-school 404s, title validation/audit, copy barcode normalization/duplicate/malformed rejection, auto-generated `LIB-{CODE}-00001` barcode, deletion guards and audits, label page with Code 128B barcode and QR (`IEMS:CP:{id}`) SVG; circulation invalid copy/cross-school/inactive student rejection, lowercase barcode issue, locked copy/duplicate active title rejection, student loan view, overdue display/fine preview, cross-tenant return 404, return with 3-day late fine (`7.50`) creating unpaid `library_fine` invoice (`LIB-` prefix, fields, audit), idempotent duplicate return, on-time reissue/return with no invoice, finance `library_fine` filter/create/show support; dependency-free barcode/QR SVG output and matrix finder/timing/alignment checks; pass 36 renewals (active non-overdue loan extends `due_date` by `loan_days`, `renewal_count`/`last_renewed_at`/audit, max-renewal/overdue/returned rejection, tenant 404), copy status transitions (`available|lost|damaged|withdrawn`, direct `on_loan` rejected, on-loan damaged/withdrawn requires return, marking on-loan lost closes loan as `lost` with `lost_at`/`lost_by` and unpaid fine only for overdue days, lost copy restored to available) and DomPDF label sheet (`GET /library/labels` all copies/one `title_id`, tenant 403, empty/cross-school 404); pass 37 read-only API catalogue/circulation (permission and token-ability enforcement, tenant/cross-school 404s, platform-admin school context, search/category/available filters, counts, status/student/overdue/q filters, pagination, computed overdue/days/fine/renew fields, linked fine invoice read-only) and portal student/linked-child loan endpoints (ownership 403, cross-school child 404, `status` validation, summary active/overdue/estimated-fine, pagination, no invoice mutation); pass 38 title `replacement_fee`/`accrue_fines_daily` settings, dry-run/unknown-school command errors, school/title-flag filtering, daily invoice creation/idempotency, verified-payment preservation and partial recalc, `library.fine_accrued` audit, lost-copy replacement fee reusing the same invoice/description |
| `TwoFactorAuthenticationTest` | 19 | 326 | Pure-PHP TOTP/secret/provisioning URI; privileged-role mandatory enrolment redirects and profile/password/logout exemptions; setup requiring current password with QR/secret display; confirm and one-time recovery-code flashing; TOTP replay rejection and recovery-code consumption/normalization; sign-in challenge issue/verify, 5-attempt throttle, inactive/suspended guards and forced-password-change redirect; disabling (blocked for privileged), admin reset tenant/self/platform-admin guards and audits; API privileged 403, missing/invalid `two_factor_code` 422s, recovery-code login and API 2FA rate limiting; pass 29 service regeneration, profile recovery-code regeneration requiring current password plus TOTP or remaining recovery code, disabled-2FA and guest guards, five-failure throttle, old-code invalidation, secret preservation and audits |
| `AuditLogExportAndRetentionTest` | 8 | 117 | `audit.export` permission boundaries and grants (`multi_school_admin`, `principal`, `ict_admin`, wildcards; teacher denied), CSV export headers/content, school-scoped rows vs platform-wide export (even with a selected school context), action/q filters, export audited as `audit.exported` and excluded from its own snapshot, spreadsheet formula neutralisation (`=`, `+`), `AUDIT_EXPORT_MAX_ROWS`/`limit` row cap with `X-IEMS-Export-Limit`/`X-IEMS-Export-Truncated`/`X-IEMS-Export-Next-After-Id` headers, three-page `after_id` cursor export with no duplicates or omissions and audit values (`limit`, `after_id`, `truncated`, `next_after_id`), `limit` override/validation (0 and above-cap refused), configured floor of 1, audit screen cap note, `audit:prune --dry-run`, minimum-window refusal without `--force`, chunked deletion of old entries with `system.audit_pruned` audit (cutoff/days/deleted), `--force` shorter window, configured retention window and `15 2 * * *` schedule |
| `FileUploadSafetyTest` | 8 | 121 | Student photo and school logo real-image validation, randomized UUID storage, PHP payload/polyglot rejection, `security.upload_blocked` audit and old-image preservation; LMS library/assignment/submission PDF acceptance, mismatched type, double/executable extension, EICAR rejection/audit and unchanged rows on failure; CSV validation rejecting script content, binary NUL, double extension and empty files; fail-closed external scanner behavior (unavailable/mocked verdicts); ZIP container validation and spoofed DOCX rejection; lesson profile validation, script payload audit, cross-tenant lesson 404 and oversized CSV rejection; pass 31 compressed ZIP/Office entry scanning after decompression (script tags/EICAR in deflated entries, blocked entry extensions, traversal paths, nested archive rejection, clean ZIP/DOCX acceptance, infected DOCX rejection, `max_archive_entries` and `max_archive_uncompressed_kb` expansion limits and audit reasons) |
| `DashboardRoutingTest` | 5 | 55 | `/dashboard` redirects `super_admin`/`multi_school_admin` to `platform.dashboard`, sample school roles to `school.dashboard`, `teacher`/`instructor`/`external_instructor` to `teacher.dashboard`, students to `student.dashboard` and parents to `parent.dashboard`; each target dashboard renders 200 with expected view content (platform, school, teacher, student, parent) |
| `ExamPaperAndAikenImportTest` | 7 | 166 | Pass 53 exam paper upload/download/replace/delete lifecycle with old-file cleanup and `exam.paper_uploaded`/`exam.paper_deleted` audits, PDF/legacy DOC/DOCX-only validation, permission/section/tenant boundaries; Aiken parsing/numbering and `.txt` upload, structured per-question/line errors writing nothing, 500-question cap, UTF-8 validation and import authorization |
| `LmsPackagesTest` | 9 | 572 | Pass 53 SCORM 1.2 upload/launch/runtime asset delivery/lifecycle, invalid archive cleanup, H5P transitive library ordering and resumable state, malformed H5P manifest/dependency/asset/cycle rejection, token expiry/binding/access revalidation, enrolled-student SCORM progress/completion/LessonProgress, progress payload/role validation, permissions/instructor access/tenant isolation and lesson/course deletion cleanup |
| `OpenApiSpecificationTest` | 5 | 1831 | Pass 54 public `GET /api/v1/openapi.json` endpoint/CSP headers and OpenAPI 3.1.0 structure (`IEMS REST API` 1.0.0, `/api/v1` server, tags, bearerAuth, component schemas/responses, public vs bearer security); exact coverage of every `api.v1.*` route with matching tenant/permission/security metadata; `$ref` resolution, unique operationIds and path parameters; live error response schemas and live success payload schemas for all 55 operations (pass 63 adds the attendance sync operation, request/response/conflict schemas and 409 conflict schema assertions; session detail includes `revision`) |
| `ClientSdkTest` | 3 | 66 | Pass 55 SDK operation table matches all 55 OpenAPI operationIds with named prototype methods and no `eval`/`innerHTML`/`document.write`; Node fake-fetch assertions for `Accept`/`Authorization`/`X-School-Id`, sorted query serialization, `encodeURIComponent` path parameters, JSON body/`Content-Type`, login token capture and logout clearing; `IemsApiError` status/body/message for HTTP errors, unknown operations, missing path parameters and `AbortController` timeouts; pass 63 adds `attendanceSync` to the operation table |
| `SecurityHeadersTest` | 13 | 513 | Login page baseline headers and nonce CSP directives (`default-src`, `object-src 'none'`, `base-uri`/`form-action`/`frame-ancestors`, `img-src` data, no script `unsafe-inline`/`unsafe-eval`, `style-src 'self'` without `unsafe-inline`, external `assets/app.js`/`app.css`), no HSTS on HTTP, authenticated settings page inline script matches nonce and no un-nonced script/inline handlers/inline styles remain, users page `data-confirm` attributes without inline handlers, unique nonce per request, security headers on API 401 and exception-rendered 404 responses, HTTPS-only HSTS, rendered public home/login/school pages contain no inline `style`/`<style>`, a static scan asserts every CSP-covered Blade view is free of inline style attributes and `<style>` blocks (email/PDF templates excluded, including pass 36 `library/pdf`); pass 32 adds `report-uri`/`report-to`/`Reporting-Endpoints` emission, sanitised legacy `application/csp-report` logging, Reporting API batch filtering, malformed/unsupported/oversized/excessive rejection and per-IP throttling; pass 34 adds `Content-Security-Policy-Report-Only` in report-only mode on app and error responses and trusted-proxy versus untrusted-spoofed `X-Forwarded-Proto` HSTS detection |
| `QueryEfficiencyTest` | 4 | 25 | Steady-state query counts stay constant as enrolments/students grow for analytics risk, promotion review, student register guardians and streamed student CSV export (no per-row queries) |
| `QueryIndexCoverageTest` | 1 | 18 | Schema introspection asserts all nine pass 27 composite query-path index names and exact column order on enrolments, exams, marks, attendance, invoices, payments and audit logs |
| `CredentialRevocationTest` | 9 | 67 | Admin password reset, admin 2FA reset, status toggle suspension and user-update suspension revoke target database sessions, remember token and Sanctum tokens with audit counts; self-suspension through user update refused (422); profile password change regenerates the current session and revokes other sessions/tokens; disabling own non-privileged 2FA revokes API tokens while keeping browser sessions; forced-password-change users can log out; service preserves a named current database session |
| `QueueMonitoringTest` | 9 | 138 | Permission guards for school roles, database queue pending/reserved/delayed counts and oldest waiting/oldest reservation timestamps, failed-job listing with sanitised/truncated first exception line (no payload rendering), honest non-database queue and unsupported failed-driver warnings/`n/a`, retry requeue with attempts reset and expired `retryUntil` cleared, invalid JSON/unknown/sync/push-failure rejection leaving failed rows intact, unknown UUID 404s, forget deletion and `system.queue_job_retried`/`system.queue_job_forgotten` audits; pass 43 adds `queue:health` JSON/text output, `15 * * * *` schedule assertion, stale pending/stuck reserved warnings and `--fail-on-warning` failure exit, failed-job/unmonitorable-driver warnings, negative threshold rejection and queue-page oldest-reservation/`queue:health` assertions |
| **Total** | **467** | **15148** | 83 classes |

Every class passed on the recorded run. No test is skipped or marked incomplete.

## 4. What the suite proves

- **Dashboard routing**: authenticated users hitting `/dashboard` are redirected to the
  valid role dashboard route and each role dashboard renders (platform, school, teacher,
  student, parent); regression coverage added after the local XAMPP
  `Route [dashboard.platform] not defined` failure.
- **Browser hardening**: every response carries a fresh nonce CSP (no script
  `unsafe-inline`/`unsafe-eval`, `style-src 'self'` with no style `unsafe-inline`) and
  baseline headers; rendered pages have no inline event handlers, no inline `style`
  attributes or `<style>` blocks (styles live in `public/assets/app.css`; email/PDF templates
  excluded), inline scripts match the request nonce, error/API responses are covered, and
  HSTS is only sent on HTTPS or via a configured trusted proxy forwarding HTTPS. Pass 32 adds
  CSP violation reporting: every response advertises
  `report-uri`/`report-to`/`Reporting-Endpoints`, and `POST /security/csp-report` accepts
  sanitised legacy and Reporting API payloads, logs them to the dedicated `csp` channel and
  returns 204 while rejecting malformed, unsupported, oversized or excessive payloads and
  throttling per IP. Pass 34 adds the `CSP_REPORT_ONLY` switch (emitting the full policy as
  `Content-Security-Policy-Report-Only` on app and error responses) and `TRUSTED_PROXIES`
  (`config/trustedproxy.php`) so trusted `X-Forwarded-Proto: https` enables HSTS while
  spoofed headers from untrusted peers are ignored.
- **API token lifecycle (pass 35)**: `SANCTUM_TOKEN_EXPIRATION` (minutes, default 43200)
  sets token expiry; login issues `api`-ability tokens with an explicit `expires_at`
  returned in the login response; the authenticated `/api/v1` group enforces the `api`
  ability with Sanctum's `CheckAbilities` middleware (403 without it, 401 when expired);
  role and tenant authorization still apply; `sanctum:prune-expired --hours=24` is
  scheduled daily at 02:30.
- **Browser SDK and PWA shell (pass 55)**: `public/assets/iems-api-client.js` exposes all 54
  OpenAPI operations as methods and via `operation()`, sends auth/school headers and sorted
  path/query/body inputs, captures login tokens, clears them on logout, and surfaces HTTP,
  network, timeout and invalid-operation failures as `IemsApiError`; the manifest declares
  installable icons, all layouts load PWA metadata, `sw.js` caches static assets only, never
  caches API/authenticated HTML, and falls back to the accessible script-free offline page.
- **PDF template and modal close static checks (pass 55)**: every modal `.btn-close` control
  has an accessible name, and report-card/transcript/receipt/label PDF templates declare
  language/title, print margins, page-break protection, repeating/scoped headers where
  tabular and WCAG AA text contrast.
- **Item analysis (pass 56)**: response recording auto-scores objective questions and stores
  written answers/marks within each question's maximum; item analysis computes exam
  descriptive statistics, per-item difficulty, upper/lower-group discrimination,
  point-biserial correlation, distractor counts/percentages, unanswered counts, review flags
  and the `<4` marked-students note; absent students count as zero and responses from
  unmarked students are excluded; exam question/response/analysis actions enforce section
  authorization and tenant isolation.
- **Course publication approval and messaging recipients (pass 57)**: courses are created as
  drafts for their instructor; creators/instructors/admin managers submit drafts or archived
  courses for approval, only `lms.courses.publish` reviewers (principal, academic director,
  wildcard admins; not instructors) can approve to published or reject with a required note
  back to draft, and unpublish archives while keeping enrollment records; approval metadata,
  notes, status filter and audit actions are recorded, and only published courses are visible to
  students. Internal messaging recipients are limited to active, same-school authorized
  relationships (students -> assigned teachers/enrolled-course instructors; teachers/
  instructors -> colleagues plus authorized students/guardians; parents -> children's teachers
  plus oversight staff; oversight roles school-wide), inactive/cross-school exclusion,
  disallowed/inactive recipients fail validation, non-participant oversight viewing is
  read-only and audited, and only participants can reply.
- **Parent monitoring portal breadth and guardian boundaries (pass 58)**: linked guardians
  can browse each child's profile, results and validated-period report-card PDFs, filtered
  attendance/absence history, timetable, assignment completion, LMS learning engagement
  (lesson progress/quiz attempts), library/e-library resource access summaries and loans,
  payment obligations/history and owned invoices, published school announcements, teacher
  communication links and guardian SMS notification history; server-rendered SVG performance
  graphs carry `role="img"` and accessible names; all child routes verify the guardian pivot
  link and tenant, audit `portal.parent.child_accessed`, return 403 for unrelated students
  and 404 for cross-school/unknown students or invalid report-card periods; parent/student
  accounts remain separate and parents keep only `messages.use`/`certificates.view` so direct
  e-library downloads are not rendered; `GET /messages/create?to=` prefills only recipients
  in `MessageRecipientService::allowedRecipients()`.
- **School-fee/LMS billing separation, LMS fee policy and separate finance reporting
  (pass 59, modules 40 and 42)**: fee structures cover admission/tuition/registration/
  examination/laboratory/library/transport/boarding/uniform/lms/other with effective dates;
  invoice generation skips future structures, separates LMS access fees from school fees,
  applies active exemptions/discounts/scholarships, marks zero-payable invoices paid and
  preserves existing invoices. School Settings configure the LMS access fee (default 500
  ETB), billing period, effective/due dates, grace/validity, renewal, suspension/refund
  policy, discounts, optional-course billing and compulsory-material exemption;
  `LmsAccessService` grants paid access only from verified payments and active
  student/school, published same-school grade-eligible course and active enrolment, keeps
  compulsory school-provided materials accessible without LMS payment, and invoices only
  payment-gated denials. Opted-in/public paid courses create independent `optional_course`
  invoices. Exemption CRUD is tenant-scoped and audited; finance reports show mutually
  exclusive revenue streams (school fees, LMS, optional course, registration, other, total),
  refunds, discounts/scholarships, active exemptions, payment methods, verified daily/
  monthly/annual transactions, receipts, school summary and opt-in admin/instructor
  revenue-share display (combined ≤100%).
- **Student academic performance monitoring and attendance/absenteeism analysis
  (pass 60, modules 43 and 44)**: one student's performance dashboard joins approved and
  published subject results, examination scores, term and annual averages, attendance and
  absenteeism summaries with consecutive-absence streaks, assignment completion, LMS activity
  and course progress, enrolment history, promotion decisions and historical comparisons
  across academic years and terms, with an accessible trend chart and data table; student
  list search/filters and year selection are tenant-scoped and unknown/cross-school years
  return 404. Attendance analysis resolves daily, weekly, monthly, term, annual and custom
  periods (reversed ranges swapped), applies per-school configurable follow-up thresholds
  (`75%` attendance / `20%` absence / `3` consecutive days by default, `0` disabling the
  streak trigger), keeps present and late separate while counting late as attended for the
  attendance rate, produces subject/section/grade/school breakdowns and follow-up reasons,
  streams CSV or DomPDF PDF exports with format/role guards, and powers cross-school platform
  comparisons; render counts and layouts are covered by accessibility, CSP and static view
  scans.
- **Performance regression and comparative analysis (pass 61, modules 45 and 46)**:
  `RegressionService` trains only from published historical marks with prior-only predictors
  (prior average, subject performance, attendance/absence, assignment completion/marks, LMS
  engagement, lesson completion, quiz performance and historical academic progress), so
  attendance or records after a target period starts cannot leak into its prediction;
  temporal holdout is used when at least two target periods exist and a deterministic student
  holdout otherwise. Training refuses insufficient or single-period data, stores
  model metadata/training and testing periods/sample size/validation method/metrics/
  limitations, reports OLS train/test metrics, runs a held-out logistic pass/support
  classifier at threshold 50 (skipped honestly when training classes are insufficient),
  computes training-only descriptive statistics/correlations/simple regressions and a
  three-period trend/forecast, produces student and level forecasts with approximate
  intervals (±1.96 × test RMSE, explicitly not formal prediction intervals), and labels all
  predictions advisory-only with observed values distinguished from estimates; platform
  predictions combine each school's latest independently trained model's stored school-level
  forecast without cross-school training. `ComparativeAnalysisService` computes observed
  school indicators and cross-school/grade/section/subject/course/period comparisons for
  attendance, examination performance, progression (excluded when a term is selected), LMS
  engagement and course completion with interactive filters and accessible data tables;
  school comparison routes enforce tenant/cross-school 404s and platform comparison/
  predictions deny school-scoped admins with 403.
- **Educational M&E dashboard and indicator definitions (pass 62, module 47)**:
  `IndicatorDefinition` ships the built-in 18-metric catalogue and merges school
  overrides/custom rows via `effectiveForSchool()`; definitions select fixed computed metrics
  (arbitrary formulas are never executed), inactive definitions are excluded, and restoring
  defaults deletes only school rows. `MonitoringEvaluationService` computes observed
  indicators (student enrolment, registration trends, student attendance, absenteeism,
  academic achievement, examination results, pass rates, failure rates, student retention,
  promotion, graduation, dropout, LMS enrolment, LMS usage, learning progress, course
  completion, teacher workload and school performance) by school/year/term/grade/section/
  subject with honest unavailable reasons, registration trend, threshold statuses
  (`meets`/`below`/`above`/`no_threshold`/`no_data`) and a school-defined threshold
  disclaimer; retention/dropout are scoped to academic-year enrolment status (dropout =
  transferred + withdrawn proxy), promotion/graduation are unavailable when a term is
  selected and a note explains that subject does not narrow enrolment indicators. School
  and platform dashboards render accessible Chart.js charts with data tables and no inline
  styles; definition CRUD is tenant-scoped (cross-school 404) with `indicators.manage`
  protection and audits, and the platform M&E dashboard denies school-scoped admins (403).
- **Offline attendance capture and conflict-safe sync (pass 63, F-24)**: shared
  `AttendanceSyncService` (web `POST /attendance/sync` and API `POST /api/v1/attendance/sync`,
  `can:attendance.mark`) creates/updates a register idempotently per `(school_id,
  idempotency_key)` with SHA-256 payload hashing and serialized cache locks. Replaying the same
  key/user/payload returns HTTP 200 `status=replayed` without mutating records, writing extra
  submissions/audits; reusing a key with a different payload or user returns HTTP 409
  `idempotency_conflict`. Locked registers (`session_locked`), stale/missing sessions
  (`session_changed`) and changed rosters (`roster_changed`) return HTTP 409 with
  `base_revision`/`server_revision`/`server_session`, preserving the server register and
  retaining the conflict submission; 422 validation failures (including missing current
  academic year, ungraded section and foreign-school students) are not persisted. Applied
  syncs increment `attendance_sessions.revision`, upsert records, cancel pending absence
  alerts when absent is corrected, queue alerts after the transaction, and audit
  `attendance.synced`; conflicts audit `attendance.sync_conflict`. Unprivileged teachers need
  a matching teacher profile and section/subject assignment (403 otherwise; parent/unassigned
  denied, unauthenticated 401); `attendance.approve`, `attendance.lock` or
  `school.settings.manage` allow section-wide marking. Web `store`, lock and approved
  correction review increment session revision; `AttendanceSessionPresenter::detail()` is the
  canonical session payload including revision. The mark page exposes offline queue cues,
  live regions, conflict alert and hidden revision/session fields and loads
  `public/assets/attendance-offline.js` (`localStorage` scope
  `iems.attendance.queue.v1.<school>-<user>`); feature tests assert server contracts, rendered
  hooks and JS syntax only — real browser offline/queue/service-worker behavior remains a
  manual verification item (the service worker still never caches API or authenticated HTML).
- **Mobile-first table patterns (pass 64, F-47)**: `public/assets/app.js` progressively
  enhances `.table-responsive` data tables (except `data-no-mobile-table`) by copying first-row
  `thead` labels to `tbody`/`tfoot` cells, marking single-cell colspan rows and adding
  `iems-mobile-table`; nested tables are labelled independently and rows are scoped to their
  own table. `syncScrollableRegions()` makes only horizontally overflowing wrappers focusable
  labelled regions and removes those attributes when overflow ends, running on load and
  debounced resize with the service worker hook. `public/assets/app.css` stacks labelled rows
  as cards below 768 px, visually hides `thead` for assistive technology, handles `tfoot`/empty
  rows and controls, and provides a touch-scrollable focused horizontal fallback for non-JS and
  opted-out tables. `academic/index`, `results/student` and `timetable/index` Blade views were
  adjusted so all non-PDF tables are wrapped and the weekly timetable grid opts out. Feature
  tests check CSS/JS rules and rendered markup only — real-device visual, keyboard and
  screen-reader behavior remains manual.
- **Empty-state illustrations and onboarding checklist (pass 65, F-48)**: the anonymous
  `<x-empty-state>` component renders a decorative inline SVG partial with 10 variants
  (`students`, `calendar`, `finance`, `exams`, `courses`, `messages`, `platform`, `security`,
  `library`, `generic`), icon-name mapping, `aria-hidden="true"` wrapper and
  `role="presentation"`/`focusable="false"`/`aria-hidden="true"` SVG with no inline styles; all
  122 legacy `<div class="empty-state">` blocks across 90 Blade views use the component and no
  raw legacy markup remains. `SchoolOnboardingService::checklist()` returns a school-scoped,
  permission-filtered 7-step setup checklist (current academic year, grades and sections,
  subjects, active teacher, active student, active fee structure, timetable session) with
  progress/hiding flags; `DashboardController::school()` passes it to the school dashboard,
  which renders the checklist card only when accessible incomplete steps exist, with an
  accessible progress bar, completion markers, visually hidden complete/action labels and
  safe action links. `OnboardingAndEmptyStatesTest` checks service/dashboard behavior and
  static/rendered markup only — real browser/device visual, keyboard and assistive-technology
  verification remains manual.
- **Bulk actions for marks, attendance and invoices (pass 66, F-49)**: marks
  (`exams/show.blade.php`) and attendance (`attendance/mark.blade.php`) stage bulk changes
  inside their existing save forms with `data-bulk-form`/`data-bulk-kind`, live selection
  count/status regions, selection-aware toolbars and labelled per-student checkboxes only when
  editable/unlocked (published/locked registers hide them). Marks offer Set score (helper
  input `step="any"`, range validation via `data-bulk-max`/`setCustomValidity`; clears
  Absent) and Mark absent (stages absent with blank marks; no misleading Clear action because
  blank marks are absent on save), persisted by existing `exams.marks.store`. Attendance offers
  Apply status (`$statusOptions`) and Clear remarks; `data-mark-all` is scoped to the closest
  form and dispatches `change` events on matched status radios so offline capture tracks edits,
  while existing save/offline sync persists. The invoice register
  (`finance/invoices/index.blade.php`) adds a `finance.manage` bulk due-date form
  (`data-confirm`, select-all + `invoice_ids[]`, required today-or-later date,
  disabled-until-selected submit; paid/cancelled rows disabled) posting to new web route
  `POST /finance/invoices/bulk` (`finance.invoices.bulk`, `can:finance.manage`), which
  validates 1-200 distinct tenant-scoped IDs and a today-or-later date, atomically rejects
  selections containing non-`unpaid`/`partial` invoices, updates only `due_date`
  transactionally, audits `finance.invoices_bulk_due_date_updated` and redirects back;
  balances/statuses never change. `public/assets/app.js` adds `bulkSelection()` (excludes
  disabled), `selectedBulkInputs()`, `selectedBulkRows()`, `announceBulkStatus()`,
  `updateBulkFormState()`, `handleBulkAction()` and change/input/click/init wiring;
  `public/assets/app.css` adds `.iems-bulk-toolbar` styles. `BulkActionsTest` **4 tests / 73
  assertions** covers server behaviour, permissions, tenant isolation, rendered controls and
  static JS/CSS hooks; automated local Chrome (CDP) verification exercised marks staging +
  save persistence, attendance staging controls and invoice bulk due-date update +
  persistence, restoring the demo database afterward; attendance save persistence is
  test-covered because the local demo DB had pending pass 63 attendance-sync migrations.
  Physical-device/touch and actual screen-reader verification remain manual.
- **Dark mode polish (pass 67, F-50)**: `public/assets/theme.js` (external, CSP-safe, loaded
  before `app.css` via `partials/theme-init` in all 7 HTML layouts) bootstraps
  `html[data-bs-theme]` from stored `iems.theme` or `prefers-color-scheme` before paint,
  listens to system/cross-tab changes, syncs accessible `data-theme-toggle` button labels/
  tooltips/decorative sun-moon icons and `meta[name="theme-color"]`, dispatches
  `iems:themechange` and exposes `window.IemsTheme` with chart palette/refresh APIs.
  `public/assets/app.css` defines light/dark custom properties, dark Bootstrap palette and
  legacy utility overrides (with white-panel exceptions), system-dark offline fallback and
  print light overrides; the parent results SVG performance chart uses theme classes and
  Chart.js defaults/instances refresh from CSS tokens with `CHART_COLOR_TOKENS` covering
  dataset colour literals in all 8 chart views. `public/sw.js` uses static cache `v2` and
  precaches `assets/theme.js`; `public/offline.html` adds `color-scheme: light dark` while
  remaining script/style-attribute-free. `DarkModeTest` **5 tests / 229 assertions**,
  `AccessibilityTest` **18 tests / 2023 assertions** (dark palette WCAG AA contrast), and
  `PwaBaselineTest` **5 tests / 99 assertions** (cache v2, theme precache/syntax). Automated
  local Chrome (CDP) verified light/dark CSS tokens, toggle label/icon/meta changes, stored
  and system-theme persistence, offline dark fallback, public/auth/error/parent-portal dark
  rendering, SVG/Chart.js refresh, keyboard activation and 375 px overflow, restoring the
  demo DB baseline afterward. Physical-device and actual screen-reader verification remain
  manual.
- **Queue PDF generation (F-42, pass 68)**: `PdfExportService` creates tracked `pdf_exports`
  rows (`report_card`/`transcript`, `queued|processing|completed|failed`) with safe
  filenames, audits `pdf_export.queued` and dispatches `GeneratePdfExportJob` (`$tries=1`,
  `$timeout=300`); report cards/transcripts render through shared data builders with DomPDF
  to private `local` disk (`pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`), complete with
  `completed_at` and 24-hour `expires_at`, and audit `pdf_export.completed`; failures remove
  partial files, store the error, mark `failed`, set a 24-hour expiry and audit
  `pdf_export.failed` (job `failed()` covers timeouts). `PdfExportController@download`
  (`GET /pdf-exports/{pdfExport}/download`) serves only the owner's tenant-scoped completed
  unexpired file; staff `POST /results/students/{student}/pdf-exports` (`can:results.view`)
  and parent `POST /portal/parent/children/{student}/pdf-exports` (report card only; posted
  type ignored) queue exports and redirect with honest status messages while legacy
  synchronous PDF routes remain. `pdf-exports:prune` (daily 02:40) deletes expired records/
  files and stale unfinished rows with `--dry-run` and audits removals. The PDF downloads
  panel (`partials/pdf-exports`) renders recent exports on staff results, parent results and
  analytics student dashboard; finance receipts, library labels and attendance report PDFs
  remain synchronous. `PdfExportTest` **7 tests / 106 assertions**; full suite **409 tests /
  13033 assertions** across 71 classes; 409 routes (351 web + 55 API v1 + 2 callbacks + 1 CSP
  report), 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38 factories,
  156 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules. Queued PDFs
  require a running queue worker (`php artisan queue:work`); tests use `sync`; no manual
  real-browser click-through or real database-queue worker run was performed for pass 68.
- **Second demo school and transcript roster exports (pass 69)**: local-only,
  production-guarded, idempotent `AbadirSecondarySchoolSeeder` and
  `AbokerSecondarySchoolSeeder` share `SeedsAnalyticsDemoData` for matching `2025/2026`
  Terms 1-3 and current `2026/2027` Terms 1-3, historical active enrollments, published
  historical/current exams with deterministic pass/fail-balanced marks, attendance registers
  including `2026-12-21`-`2026-12-23`, historical LMS course/lessons/assignments/quizzes and
  promotion records; seeders are not in `DatabaseSeeder` and refuse production. New
  dependency-free `XlsxWriterService` (PHP `ZipArchive`, single-sheet inline strings,
  bold/frozen header) and `ResultService::rosterRows()`/`ResultController::exportRoster()` add
  `GET /results/roster/export` (`results.roster.export`, `can:results.view` +
  `throttle:exports`, `format=xlsx|pdf` default `xlsx`) sharing Results-index filters over all
  matching active students with readiness and batched attendance values, filter-preserving
  `Export Excel`/`Export PDF` links, landscape `results/pdf/roster.blade.php`, and 404 for
  foreign/invalid year/term IDs or unknown formats. Expanded `AttendanceAnalysisTest` covers
  daily/weekly/monthly/custom attendance PDF exports. `DemoSchoolSeedersTest` **2 tests / 90
  assertions**, `ResultRosterExportTest` **5 tests / 69 assertions**, `AttendanceAnalysisTest`
  **8 tests / 183 assertions**; full suite **417 tests / 13231 assertions** across 73 classes;
  410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 35 migrations (32 application
  + 3 framework), 99 tables, 84 models, 38 factories, 157 Blade views, 81 controllers, 89
  permissions, 17 roles and 10 schedules; no schema/permission/role/dependency/config/env or
  API v1/OpenAPI/SDK change (still 55 operations). Local MariaDB seeding ran for both schools;
  no JS/assets changed. Pass 69 CI run `52752073745` on commit `5df1723` (code commit
  `4f96dac`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice visual
  review of generated XLSX workbooks and manual roster PDF visual/accessibility review
  remain outstanding (K-66/K-40).
- **Custom report-builder XLSX/PDF/HTML exports (pass 70)**: `ReportBuilderService` adds
  `EXPORT_FORMATS = ['csv', 'xlsx', 'pdf', 'html']`, injects `XlsxWriterService` and makes
  `download(ReportDefinition, string $format = 'csv')` format-aware; empty/whitespace `format`
  defaults to CSV, unknown formats return 404, and the streamed CSV path is unchanged. XLSX
  reuses the same formatted report columns/rows via a lazy `exportRows()` generator and
  `XlsxWriterService::build()` (single-sheet inline strings, bold/frozen header) with XLSX
  content type, slug/date attachment filename and no-store headers. PDF and standalone HTML
  share `resources/views/reports/custom/pdf/export.blade.php` and `documentData()` (definition,
  school, columns, rows, filter descriptions, row count, generated time): PDF renders via
  DomPDF A4 landscape; HTML returns a self-contained `text/html; charset=UTF-8` attachment.
  The template renders school/report/filter/row-count metadata, semantic scoped table headers
  (`scope="col"`/`scope="row"`), empty state, `@page` margins, page-break protection, repeating
  `thead` and a data-protection footer. `ReportDefinitionController@export()` validates/
  normalizes `format` under the existing `reports.custom.export` route, `reports.export`
  permission and `throttle:exports` (no new route). Preview/index views keep the CSV link and
  add accessible export button groups with Excel (XLSX), PDF and HTML options; snapshots and
  scheduled delivery remain CSV-only. `SecurityHeadersTest` excludes `reports/custom/pdf/`
  from the CSP inline-style view scan. `CustomReportBuilderTest` extended to **5 tests /
  292 assertions** (new pass 70 test **1 test /
  64 assertions**); full suite **418 tests / 13298
  assertions** across 73 classes; 410 routes unchanged, 35 migrations (32 application + 3
  framework), 99 tables, 84 models, 38 factories, 158 Blade views, 81 controllers, 89
  permissions, 17 roles and 10 schedules; no schema/permission/role/dependency/config/env or
  API v1/OpenAPI/SDK change (still 55 operations), no JS/assets changed. `pint --dirty`,
  `view:cache`/`view:clear` and `git diff --check` clean; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11. Manual
  Excel/LibreOffice/Google Sheets review of generated custom-report XLSX workbooks and manual
  PDF/HTML visual/accessibility review remain outstanding (K-67).
- **Configurable custom-report snapshot and scheduled-delivery formats (pass 71)**: new
  migration `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds
  `report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`; 36
  migrations = 33 application + 3 framework, 99 tables), applied, rolled back with
  `--step=1` and re-applied on local MariaDB. `ReportDefinition` adds `SNAPSHOT_FORMATS`
  (`csv` => CSV, `xlsx` => Excel (XLSX), `pdf` => PDF, `html` => Standalone HTML), fillable
  `snapshot_format`, `snapshotFormat()` (case/whitespace normalization with `csv` fallback
  for legacy/unknown values) and `snapshotFormatLabel()`; `ReportDefinitionFactory` defaults
  to `csv`. `ReportBuilderService` adds `formatMeta()` returning content type/extension for
  `csv|xlsx|pdf|html` (CSV default), reuses it for XLSX/HTML (and PDF/CSV snapshot) download
  headers/filenames, and makes `generateSnapshot()`, `snapshotPath()` and
  `downloadSnapshot()` format-aware: CSV preserves `writeCsv()` and
  `reports/{school_id}/definition-{id}.csv`; XLSX builds a single-sheet workbook through a
  lazy row-counting `exportRows()` generator and `XlsxWriterService::build()`; PDF renders
  the shared `reports/custom/pdf/export.blade.php` template via DomPDF A4 landscape; HTML
  renders the same template; non-CSV write failures remove partial files;
  `report.snapshot_generated` audits include `format`; snapshot downloads use the configured
  extension/MIME type. `ReportDefinitionController` passes `snapshotFormats`, validates
  nullable `snapshot_format` with `Rule::in(...)`, falls back to the existing definition
  format (or `csv`) when omitted/blank, persists/audits `snapshot_format`, clears stale
  snapshot and delivery state on type/filter/format changes (delivery-only changes reset
  delivery state), and reports snapshot success with the configured label (CSV message
  unchanged). Index builder adds the required `snapshot_format` select; index/preview show
  dynamic format labels/status/confirm prompts; `RunScheduledReportsCommand` description
  updated. `ReportDeliveryService` uses `formatMeta()` extension/MIME for email attachments,
  adds `Format: {label}` and `The {label} snapshot is attached...` to bodies (CSV text
  preserved), and uploads any snapshot format plus `.sha256` sidecar;
  `SchoolNotificationMail`/`EmailManager`/`EmailNotifier`/`SendEmailJob` accept optional
  `attachmentMime` defaulting to `text/csv` and propagate it across retries. Extended
  `CustomReportBuilderTest` to **6 tests / 370 assertions** (new pass 71 test **1 test / 78
  assertions**) and `ReportDeliveryTest` to **4 tests / 152 assertions** (new pass 71 test
  **1 test / 19 assertions**); full suite **420 tests / 13396 assertions** across 73
  classes; 410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report) unchanged, 36
  migrations (33 application + 3 framework), 99 tables, 84 models, 38 factories, 158 Blade
  views, 81 controllers, 89 permissions, 17 roles and 10 schedules unchanged; no route/
  permission/role/schedule/dependency/config/env/API v1/OpenAPI/SDK change (still 55
  operations), no JS/assets changed. `pint --dirty --format agent`, `view:cache`/`view:clear`
  and `git diff --check` clean; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; manual
  Excel/LibreOffice/Google Sheets/PDF/HTML review and live SMTP/off-site/queue-worker
  verification of formatted snapshot delivery remain outstanding (K-68).
- **Additional custom-report data sources (pass 72)**: `ReportDefinition::TYPES` adds
  `library` (Library circulation), `staff_attendance` (Staff attendance) and
  `staff_leave` (Staff leave); `ReportBuilderService` adds `LOAN_STATUSES`,
  `STAFF_ATTENDANCE_STATUSES`, `LEAVE_TYPES`, `LEAVE_STATUSES` and `DATE_RANGE_TYPES` plus
  type-specific school-scoped `FILTER_KEYS`/validation/options/descriptions and new
  school-scoped queries/columns/rows for library loans (title, barcode, borrowed/due/
  returned dates, status, fine, renewals, accrued fine days; title, loan status and
  inclusive borrowed date range), staff attendance (date, employee number, name,
  department, position, status, remarks; staff, status and inclusive date range) and staff
  leave (employee number, name, department, leave type, start/end dates, inclusive days,
  status, reason, approved by; staff, leave type, status and overlapping date range where
  `end_date >= date_from` and `start_date <= date_to`). `ReportDefinitionController`
  passes new option maps; `resources/views/reports/custom/index.blade.php` moves date-range
  inputs into a shared labelled row and adds accessible library/staff selectors/help text;
  existing preview/CSV/XLSX/PDF/HTML export/local snapshot/scheduled delivery paths reuse
  the new rows. Extended `CustomReportBuilderTest` to **7 tests / 488 assertions** (new
  pass 72 test **1 test / 118 assertions**); full suite **421 tests / 13520 assertions**
  across 73 classes; 410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 36
  migrations (33 application + 3 framework), 99 tables, 84 models, 38 factories, 158 Blade
  views, 81 controllers, 89 permissions, 17 roles and 10 schedules unchanged; no route/
  permission/role/schedule/migration/dependency/config/env or API v1/OpenAPI/SDK change
  (still 55 operations), no JS/assets changed. `pint --dirty --format agent`,
  `view:cache`/`view:clear` and `git diff --check` clean; pass 72 CI run `52954576878` on
  commit `f6b9908` (code commit `88048bb`) passed all four jobs including MariaDB 10.11;
  manual Excel/LibreOffice/Google Sheets/PDF/HTML review and live
  SMTP/off-site/queue-worker verification remain outstanding (K-67/K-68).
- **Credential/session lifecycle (pass 28)**: admin password resets, admin 2FA resets,
  account suspension (toggle or update) revoke the target user's stored database sessions,
  rotate `remember_token` and revoke all Sanctum API tokens; profile password changes
  regenerate the current session and revoke all other database sessions/tokens; disabling own
  non-privileged 2FA revokes API tokens while keeping browser sessions; a user with
  `must_change_password` can log out; audit descriptions/flash messages state what was
  revoked, and the service can preserve a named current database session.
- **Query-path indexes**: the migration adds nine composite indexes for aggregate, report,
  list and audit filters; MariaDB drops redundant FK-leading single-column indexes after
  composite creation and rollback recreates a supporting FK-leading index before dropping a
  composite (verified on local MariaDB); `QueryIndexCoverageTest` asserts each index name and
  exact column order.
- **Tenancy**: school B cannot list, open or mutate school A records; platform administrators
  can enter a school context intentionally. Implicit route-model binding is tenant-scoped
  because `ResolveTenant` runs before `SubstituteBindings`.
- **Authorization**: school roles never hold `platform.*`; finance verification is limited to
  `finance.verify`; teachers cannot mark arbitrary sections; view-only staff roles cannot
  mutate registers.
- **Identity**: one student row drives enrolment, attendance, marks, LMS and invoices.
- **Records and administration**: academic structure, teacher/staff directory, assignments,
  student archive/import/export (including the pass 13 CSV/Excel import wizard and pass 80
  dependency-free XLSX reader/template), announcements,
  profile editing, guarded role deletion,
  educational indicators, refunds/scholarships (administrative only) and course discussions/
  certificates are covered with tenant-boundary and validation assertions.
- **Honesty**: absence SMS never reports delivery without a provider; pending payments never
  change invoice balances; disabled/unconfigured integrations resolve to honest states;
  in-app notifications are local database rows only and never claim external delivery.
- **Notifications**: absence, published-announcement and payment verify/reject events create
  deduplicated, school/recipient-scoped database notifications; the inbox enforces per-user
  ownership, unread filters and read actions with safe internal deep links.
- **Dedicated parent/guardian management**: `guardians.view` gates the directory and
  tenant-scoped profiles; `guardians.manage` gates create/edit/verify/unverify/portal-account
  and student link/unlink actions while preserving `students.guardians.*`. Guardian records
  stay globally shared (no `school_id`) and are reachable only through active-school
  `student_guardians` links, with archived/merged student links shown as review-only and
  excluded from unlink/portal-account eligibility. Creation refuses duplicate global phones
  with direction to the directory, phone changes reset verification, contact validation
  reports phone/alt-phone errors together, verify/unverify and account provisioning are
  idempotent and audited, and the guardian UI is covered by accessibility, responsive-table,
  CSP and empty-state static/rendered checks; a manual browser/screen-reader walkthrough
  remains outstanding (K-71).
- **Student CSV/Excel import wizard**: arbitrary header aliases map to student fields,
  `students.import` and school/token ownership are enforced, dry-run preview writes nothing,
  invalid rows are reported in CSV with row-level messages, confirm imports only valid rows
  transactionally (with enrollment/guardian creation and audit), and section capacity is
  enforced both in preview and again at confirm time. Pass 80 adds `.xlsx` uploads and
  `.xlsx` template download through dependency-free `XlsxReaderService`/`XlsxWriterService`,
  shared-string/inline/formula/sparse/date parsing, format-aware copy/audit (`source_format`)
  and rejection of malformed/missing-sheet/invalid-XML/empty/`.xls` files without writes.
  Manual review of generated/imported Excel workbooks in Excel/LibreOffice/Google Sheets
  remains outstanding (K-70).
- **Timetable substitutions and invigilation**: substitution requests require a session
  with a regular teacher, a date within its academic year on the session weekday and reject
  duplicates; substitutes must be active same-school teachers who are not the absent teacher
  and are free of overlapping regular periods and same-date substitutions; pending/assigned
  states, replacement, tenant 404s, permissions and audits are asserted. Invigilation rosters
  enforce active same-school teachers/classrooms, allowed roles, duplicate-teacher rejection,
  a single lead invigilator, wrong-exam/tenant 404s, same-date cross-exam warnings, read-only
  view rendering, permissions and audits.
- **Physical library catalogue, labels and lending**: catalogue reads use `lms.view` and
  mutations require `library.catalogue.manage`/`library.loans.manage` (granted to
  `librarian`); title/copy management normalizes and validates school-unique barcodes
  (auto-generating `LIB-{CODE}-00001`), supports configurable `loan_days`/`max_renews`/
  `fine_per_day`, blocks deleting copies with loan history or titles with copies, scopes
  every mutation to the active school (cross-school 404) and records audits; labels render
  real Code 128B barcode and QR (`IEMS:CP:{id}`) SVG without external packages, and pass 36
  exports DomPDF A4 label sheets (`GET /library/labels`, all copies or one `title_id`).
  Circulation issues by barcode or QR payload only to active same-school students when the
  copy is available and the student has no active loan for the title, restores copy
  availability on return, rejects repeated returns, computes `fine_per_day * days_late` and
  creates an unpaid `library_fine` invoice (`LIB-` number via `FinanceService`) that is never
  auto-verified; finance screens filter/create/show `library_fine` invoices, and a late
  fine remains until a finance officer verifies a payment. Pass 36 adds renewals of active
  non-overdue loans while `renewal_count < max_renews` (extending `due_date` from the
  current due date by `loan_days`) and manual copy status transitions
  `available|lost|damaged|withdrawn` (direct `on_loan` rejected; return required before
  damaged/withdrawn; marking an on-loan copy lost closes the loan as `lost` and bills only
  overdue days as an unpaid fine, with no replacement fee; lost copies can be restored to
  `available`). Pass 37 adds read-only `/api/v1` library catalogue/circulation endpoints
  and student/linked-child portal loan listings with computed overdue/estimated-fine
  fields, ownership/tenant checks and no mutations. Pass 38 adds per-title
  `replacement_fee`/`accrue_fines_daily` (defaults 0/false), daily `library:accrue-fines`
  accrual (`--school`, `--dry-run`) updating one unpaid/partial `library_fine` invoice per
  loan while preserving verified payments, `accrued_fine_days` tracking, and a replacement
  fee added only when an on-loan copy is marked lost; finance verification remains manual.
- **Two-factor authentication**: privileged roles (and any platform-scoped role) must enrol
  in TOTP 2FA through the web profile before using protected routes; TOTP verification is
  RFC 6238 SHA-1/6-digit/30-second with ±1 step and replay protection, recovery codes are
  stored bcrypt-hashed in an encrypted array and consumed on use, setup/confirm/disable
  require the current password, privileged accounts cannot disable 2FA, and administrators
  with `users.manage` can reset another user's 2FA within tenant/platform-admin bounds with
  audits. Enabled 2FA turns web login into a throttled challenge before any authenticated
  session or `auth.login` audit; API login requires `two_factor_code` for enabled accounts,
  refuses privileged accounts without 2FA (403), throttles failed 2FA attempts (422) and
  never issues a token on failure. Pass 29 adds self-service recovery-code regeneration:
  enabled accounts confirm their current password plus a valid TOTP or remaining recovery
  code (5 attempts/60 s per user+IP throttle), receive 8 new one-time codes, and every old
  code stops working while the TOTP secret stays unchanged; the action is audited on success
  and failure.
- **Audit export and retention**: CSV export requires `audit.export` (granted to
  audit-viewing admin roles), applies the audit screen filters and tenant scoping (platform
  administrators export all schools), neutralises spreadsheet
  formula prefixes and records `audit.exported`; `audit:prune` defaults to configured
  retention (365 days, minimum 30 without `--force`), deletes only entries older than the
  cutoff and records `system.audit_pruned` afterwards. Pass 30 caps each export at
  `AUDIT_EXPORT_MAX_ROWS` (default 10000, floored at 1), supports optional `limit` and an
  `after_id` cursor, returns `X-IEMS-Export-Limit`/`X-IEMS-Export-Truncated` and (when
  truncated) `X-IEMS-Export-Next-After-Id`, keeps the snapshot upper bound fixed before its
  own audit row, and records `limit`/`after_id`/`truncated`/`next_after_id` in
  `audit.exported`; following the cursor retrieves every matching row exactly once.
- **File upload safety**: named profiles reject unsafe filenames, wrong extensions/content
  signatures, EICAR/script payloads and fail-closed external scanner failures, audit blocks
  as `security.upload_blocked` and store accepted files under UUID names. Pass 31 adds
  decompressed ZIP/Office entry scanning: compressed entries are inspected for EICAR and
  server script tags, blocked entry extensions and unsafe paths are rejected, nested
  archives and encrypted entries are refused, entry count and uncompressed expansion limits
  apply to declared and streamed sizes, and clean ZIP/DOCX uploads remain accepted.
- **Lifecycle integrity**: marks hidden until approved/published and immutable afterwards;
  locked attendance registers reject re-submission; timetable clashes are rejected; promotion
  refuses invalid target years; regression refuses thin or singular data.
- **LMS**: assignments, quizzes, library, messaging, discussions and course certificates
  enforce ownership, participation, attempt/submission rules and tenant boundaries.
- **Operations**: users, roles, settings, encrypted integration config, audit filtering, PDF
  content types, certificate verification, password change and login throttling are covered.
  Heavy endpoints (analytics, student export, reports) return 429 after their per-user rate
  limits and other users keep independent buckets.
- **Reporting**: analytics aggregates are driver-portable (SQLite test run) and CSV exports
  return expected rows with permission checks.
- **Admissions/settings**: the student number format is validated (placeholders/padding),
  previewed, persisted, used for the next number and locked once numbers have been issued;
  re-saving the unchanged format remains allowed.
- **Email channel**: school-scoped templates and permissions, honest `unconfigured` status
  when the transport is not ready, `Mail::fake()` sending with placeholder rendering in
  subject and body, inactive-template skip and exhausted-retry `failed` status are covered.
  Real SMTP delivery is not exercised.
- **Operations / backups**: `db:backup` produces an encrypted `.sql.enc`/`.sqlite.enc`
  dump by default (`IEMSENC2` authenticated AES-256-GCM streamed frames, random 12-byte base
  nonce, per-frame nonce/AAD) with a `.sha256` sidecar and audited `encrypted` flag; plain
  `--no-encrypt`/`BACKUP_DB_ENCRYPT=false` output is covered; it refuses in-memory databases,
  cleans temporary plaintext and partial files, fails before writing anything when the key is
  missing, prunes mixed encrypted/plain files with sidecars, validates `--keep`, and the
  MariaDB `mysqldump` encrypted path was exercised manually against the local server in pass
  20 under the prior `IEMSENC1` format (verify + decrypt; `IEMSENC2` uses the same flow).
  Pass 33 adds optional off-site upload of the database dump and `.sha256` sidecar through
  the shared `BackupOffsiteUploader` under `BACKUP_OFFSITE_DATABASE_PATH` (`--no-offsite`
  skips); success audits `system.backup_uploaded`, failure audits
  `system.backup_offsite_failed`, exits non-zero and keeps the local backup. Legacy one-shot
  `IEMSENC1` archives remain readable. `backup:verify` decrypts and
  authenticates encrypted dumps (SQLite header check) and rejects tampered ciphertext, header
  nonce, wrong keys, truncation and trailing data; `backup:decrypt` requires an explicit
  output, guards overwrites, rejects malformed/tampered input with no partial output and
  audits the result. Empty files use a single authenticated empty final frame.
  `backup:files` writes `IEMSENC2` authenticated encrypted or plain archives with checksums,
  prunes old archives, uploads to a faked off-site disk, verifies checksums, rejects tampering
  and unsafe zip paths, restores with an overwrite guard, and the platform-only backups
  screen lists encrypted database/files entries, shows encryption state and downloads with
  audit while school roles receive 403.
- **SMS test action**: `POST /settings/sms-test` requires `sms.configure`, validates the
  phone, queues an `sms.test` outbox row through `SendSmsJob`, ignores other schools'
  integrations, records honest `accepted`/`failed`/`pending_configuration` statuses in
  `sms_logs`, shows recent SMS attempts on Settings and never marks a message `delivered`.
- **Fee and course administration**: fee types and fee structures can be created, edited and
  deleted (with guards for structures/invoices and tenant-scoped validation); course details
  are editable from the course screen and courses can be deleted only by `lms.manage` holders
  when no student is enrolled, removing lesson/assignment/submission files with an audit row.
- **Finance integrity**: duplicate provider transaction IDs are rejected per school and
  payment method for both staff and portal submissions, with a database unique index as
  backstop; nullable references, different methods and other schools remain valid. Bulk
  invoice generation bills active enrolled students only, matches grade-specific and
  school-wide structures, skips inactive structures/years/students and existing invoices,
  and records an audit row.
- **Staff leave auto-marking**: approving a leave request creates or updates `on_leave`
  attendance for every unlocked date in the range, updates pre-existing rows, leaves
  colleagues, other schools and locked dates untouched, keeps overlapping approvals
  duplicate-free and ignores rejected requests; skipped locked dates are reported in the
  flash message and audit description.
- **Staff attendance locking and corrections**: a staff attendance date with marked rows can
  be locked (`staff.attendance.lock`; empty or already-locked dates return 422; audit
  `staff.attendance_locked`); subsequent direct register saves abort with 423. Correction
  requests (`staff.attendance.correct`) are accepted only for records on locked dates, must
  change status or remarks and block duplicate pending requests; review (`staff.attendance.approve`)
  can approve (transactionally updating the record) or reject (leaving it unchanged), cannot
  re-review (422), is tenant-scoped (cross-school 404), and writes audit rows.
- **Administration surfaces**: platform settings (`/platform/settings`) are restricted to
  platform permission holders, persist to `system_settings` with an audit row, validate
  inputs, replace the title application name and render/clear the maintenance banner for
  signed-in users; finance payment instructions (`/finance/settings`) are restricted to
  `finance.configure`, isolated per school, audited and shown on portal invoice pages; the
  message oversight list (`/messages/oversight`) is restricted to `messages.oversight`, lists
  only the active school's conversations, supports search/empty state, and moderators can
  open threads they do not participate in.
- **Portal web online payment initiation**: student and parent portal invoice pages resolve
  the school's gateway via `PaymentManager` and show either the provider/mode
  (`live`/`sandbox`) with an initiation form or the honest unconfigured reason with the
  manual reference form. Web initiation validates `amount` ≤ balance, enforces
  student/guardian ownership and paid-invoice guards, calls
  `PaymentService::initiateOnlinePayment()`, records only a pending payment (audit
  `finance.payment_initiated`, invoice unchanged) and makes no network calls in sandbox;
  `test`-mode/unconfigured gateways return a validation error without recording a payment.
- **Rejected payment references**: a verifier (`finance.verify`) can release the provider
  transaction ID of a rejected payment with an audit trail; the payment stays rejected and
  the freed ID can be submitted on a new payment.
- **Grade range**: grade create and update reject levels outside 7-12 without changing
  existing records.
- **Public surface**: only active schools are exposed; certificate verification is explicit
  about what it confirms.
- **REST API v1**: Sanctum bearer tokens issue/list/revoke correctly (revoked/invalid tokens
  return 401 after `Auth::forgetGuards()`), suspended users and forced-password-change users
  are blocked at login and on existing tokens, login is throttled at 5/min per `login|ip`,
  `api` limiting applies, permission middleware and tenant scoping match the web app,
  platform admins need `X-School-Id` (unknown school 404, absent context 403), portal
  endpoints enforce student/parent ownership, and finance endpoints can record only pending
  payments with verification/rejection/release-reference reserved to `finance.verify`.
- **SMS sandbox and delivery callbacks**: `mode=sandbox` requires a `webhook_secret`; sandbox
  test messages are `sandbox_accepted` (never `delivered`) with no HTTP call; a signed
  `delivered` callback moves `accepted`/`sandbox_accepted` to `delivered` + `delivered_at`
  with audit `sms.delivery_confirmed` and logs duplicate retries idempotently; invalid
  signatures return 400 and are logged `invalid_signature`; missing message ids/unknown
  providers are logged and rejected; `failed`/pending/late receipts never regress status;
  local simulation commands (`sandbox:configure`, `sms:simulate-delivery`,
  `sms:simulate-bulk`) and fixtures exercise the real service path, and bulk simulation
  refuses when a live SMS integration is enabled.
- **Bulk SMS campaigns**: the composer resolves filtered, tenant-scoped audiences
  (parents/teachers/staff/students) with phone normalization/dedupe and honest counters for
  duplicates, missing phones and invalid phones; grade/section/guardian-scope/verified/status
  filters are validated against the active school; drafts save/delete; dispatch creates
  idempotent `sms.campaign` outbox rows processed in chunks through `SmsProvider::sendBulk()`
  (sandbox `sandbox_accepted` with no HTTP, `delivered` only after a valid signed receipt);
  without a provider rows stay `pending_configuration` and the campaign is `failed`, while
  processed campaigns cannot be re-dispatched; `sms.campaigns` controls mutations and
  `sms.view` controls viewing; campaigns/outbox rows are school-scoped; the segment calculator
  handles GSM-7/UCS-2 boundaries and extension characters. Campaigns can be scheduled for a
  future UTC time (`scheduled` status, `sms.campaign_scheduled` audit, no outbox rows until
  due), dispatched early or cancelled; `sms:dispatch-scheduled` queues only due campaigns,
  defers those blocked by a disabled school switch or the daily recipient quota (leaving them
  `scheduled`), and marks permanent blockers (no recipients or per-campaign limit exceeded)
  `failed` with an audited `failure_reason`; the school switch/max-recipients/daily-limit
  defaults are enforced at create/schedule/draft-dispatch with clear validation errors,
  exposed in preview JSON/composer, provisioned per school and editable in Settings with
  `settings.manage`.
- **Payment sandbox, callbacks and reconciliation**: portal online initiation (web and API)
  creates only a pending payment (`SBX-...` reference in sandbox, no network call); confirmed callbacks
  (signed, persisted in `payment_webhooks` with unique `(provider, provider_transaction_id)`
  idempotency) match a pending payment by transaction ID or reference after checking amount,
  currency, invoice and reference consistency, keep it pending, audit
  `finance.webhook_matched_pending_verification`, and never verify; mismatches/failed/
  pending/unsupported/malformed payloads are quarantined (`202`, `processed=false`, audit
  `finance.webhook_quarantined`) without changing payments; invalid signatures are stored
  `signature_valid=false` and rejected (`400`); `payments:simulate-callback` + fixtures
  exercise the route; `payments:reconcile` reports `sandbox_no_ledger` honestly and only
  writes `finance.reconciliation_flagged` audit findings (status unchanged; `--dry-run`
  prints only).
- **Platform queue health**: pass 39 `QueueMonitoringTest` verifies permission boundaries
  (`platform.queue.manage` restricted to platform admins), database queue counts
  (pending/reserved/delayed and oldest pending timestamp) from the framework `jobs` table,
  failed-job count/latest time and 50 recent rows from `failed_jobs` with only sanitised,
  truncated first exception lines and no payload rendering, honest non-database queue and
  unsupported failed-job driver warnings/`n/a` counts, retry requeue on the job's own
  configured connection/queue with `attempts` reset to 0 and expired `retryUntil` cleared,
  safe rejection paths (invalid JSON, unknown connection, `sync` connection and push
  failures leave the failed row intact), unknown UUID 404s, forget deletion only, and
  `system.queue_job_retried`/`system.queue_job_forgotten` audit contents. Pass 43 adds the
  oldest reservation timestamp plus the scheduled read-only `queue:health` command tests:
  healthy database queue JSON report and `*/15 * * * *` schedule assertion, stale ready
  pending jobs and reserved jobs older than `retry_after` warnings (including
  `--fail-on-warning` text exit failure without changing queue state), failed-job and
  unmonitorable-driver warnings, negative threshold rejection, and queue-page rendering of
  the oldest reservation and `queue:health` guidance.
- **Analytics dashboard and API overview caching and invalidation**: pass 40-42
  `AnalyticsCachingTest` verifies a first request computes live and caches the summary, an
  enrolment write bumps the school's cache generation so the next request recomputes live
  (instead of waiting for the TTL), a subsequent request without writes serves cached data
  including the original computed time, `?refresh=1` forgets the current key and recomputes
  on both the web dashboard and `GET /api/v1/analytics/overview`, the API overview returns
  `cached` and `generated_at` (= `computed_at`) while cache hits reuse the original
  computed time, `ANALYTICS_CACHE_TTL=0` disables cache reads/writes and always computes
  live, cache keys differ per school and academic year, writes in one school do not
  invalidate another school's cached summary, `Course` writes invalidate the overview
  generation, and a permission-denied request does not populate the cache. The shared
  failing-cache helper forces cache-store `get`/`put`/`forget`/`forever` exceptions and
  verifies the web dashboard falls back to live computation with the "Analytics cache
  unavailable" notice, invalidation write failures are ignored while the model write
  succeeds, and the API overview falls back to live computation with `cached` false. Pass 44
  adds the reports index summary: the first request computes live and caches under
  `reports.summary.v1...`, a second request serves cached aggregates with the original
  computed time, a student/invoice write bumps the generation so the next request recomputes
  live, `?refresh=1` forgets the key and recomputes, and report cache-store failures fall back
  to live computation with the "Reports cache unavailable" notice and no Refresh link;
  permission-denied report requests do not populate the report cache, and `TTL=0` keeps
  reports live. Pass 45's contrast tests parse `public/assets/app.css` (root custom properties
  and targeted rules), calculate WCAG relative luminance/contrast ratios and assert the
  custom text/status palette and form-control border thresholds; the CSS was adjusted where
  the old palette fell below AA (`--iems-muted` on page background, accent text on page
  background, amber badge, green/amber stat icons and form-control borders). Pass 46 made
  `DatabaseBackupTest::test_in_memory_sqlite_database_cannot_be_backed_up()` temporarily
  point `database.default` at `sqlite` `:memory:` (restoring it afterwards) so the test class
  remains 12 tests / 133 assertions when the suite runs against MariaDB; the pass 46 CI
  `database` job runs the complete suite on MariaDB 10.11. Pass 47 adds the exam marks CSV
  import wizard tests: permission/template/tenant/token ownership boundaries, mapping
  validation, no-write dry-run preview, CSV error report, preview-gated transactional
  upsert preserving `entered_by`, absent-row null marks and blank-remarks null conversion,
  `exam.marks_imported` audit, temporary state deletion, row validation failures
  (duplicate/mismatched/ambiguous roll numbers, invalid absence flags, absent-with-marks,
  non-numeric/out-of-range marks, remarks over 255 characters) and locked/published exam
  blocking. Pass 48 adds the guardians CSV import wizard tests: permission/template/tenant/
  user/token boundaries, mapping validation, no-write dry-run preview, CSV error report,
  preview-gated confirm reusing/creating guardians and leaving phones unverified, first
  guardian primary, `guardian.imported`/`guardian.linked` audits, temporary state deletion,
  row validation failures, inactive/cross-school student rejection and confirm-time status
  recheck. Pass 49 adds custom report builder tests: permission/tenant/validation boundaries,
  CRUD with type-restricted filters and school-scoped option validation, dry-run previews and
  filtered streaming CSV for students/attendance/finance/results, local snapshot lifecycle
  (manual generation/download, `reports:run-scheduled` dry-run/due/school filter/failure exit,
  snapshot clearing on definition change, deletion cleanup and audit entries). Pass 50 adds
  scheduled report delivery tests: delivery permission/validation/preservation boundaries,
  `reports.export` gating of delivery configuration, email CSV attachment and off-site
  upload with `.sha256` checksum sidecar plus audits, manual snapshots remaining local only,
  honest unconfigured-email/missing-disk/partial-failure outcomes with artifact cleanup,
  delivery-state reset rules and command failure exit codes. Pass 51 adds explicit finance
  adjustment ledger tests: permission/tenant/validation boundaries, manual entries leaving
  invoices and payments untouched, approved-refund credit entries with no payment/receipt/
  invoice mutation (one per refund, refund cap, cross-tenant rejection), active-scholarship
  fixed-discount caps and invoice ownership with no invoice mutation, and direct service
  validation of zero amounts and unknown sources.

## 5. What is not covered by automated tests

| Area | Reason | Manual verification |
| --- | --- | --- |
| PDF visual layout | Binary output; tests assert 200 + `application/pdf`, key content and pass 55 static template checks (contrast, margins, page-break rules, scoped headers), not pixel layout, print pagination or Amharic glyphs (see `KNOWN_ISSUES.md` K-24/K-40) | Open each PDF in a browser and check formatting/page breaks |
| PWA install/offline and screen-reader behavior | Tests verify manifest/SW source, offline page structure and layout metadata; they do not install the PWA in a real browser, toggle network offline or run a screen reader | Serve over HTTPS or localhost, install/open the PWA, go offline and confirm static shell/offline fallback, confirm API/authenticated pages are not cached, and run manual keyboard/screen-reader checks (K-61) |
| Real SMTP mail delivery | Tests use `Mail::fake()` or the `log` mailer; no SMTP credentials exist here | Configure `MAIL_*` and use Settings → Email delivery → Send test email; check the log status becomes `sent` |
| Real remote off-site storage bucket | Off-site upload (both `db:backup` database dumps, `backup:files` archives and pass 50 scheduled report snapshots) is tested with `Storage::fake('offsite')`; no S3/bucket credentials exist here | Configure a filesystem disk and `BACKUP_OFFSITE_DISK`/`REPORT_OFFSITE_DISK`, run `php artisan db:backup` and `php artisan backup:files` (or pass `--no-offsite` to skip) or `reports:run-scheduled`, verify the remote objects and checksums |
| Live SMS/payment providers | No Ethio telecom/merchant credentials or official API specs in this environment | Sandbox drivers, signed callback simulation and reconciliation are tested locally; for live verification see `SMS_INTEGRATION_GUIDE.md` §5-7 and `PAYMENT_INTEGRATION_GUIDE.md` §4, §7-8 |
| Physical barcode/QR scanning hardware | Tests assert SVG encoding/rendering (Code 128B structure and QR finder/timing/alignment matrix); no printer or barcode scanner hardware is available in this environment | Open a copy label page, print it, scan the barcode with a USB/phone scanner or the QR payload `IEMS:CP:{id}` with a QR reader, then paste/enter it in circulation issue |
| Live queue worker execution and queue scaling | Tests assert the `jobs`/`failed_jobs` database state, retry payload, audits and 404s with the `sync` queue and synthetic queue rows; no long-running worker daemon, scheduler loop, external paging/alerting, Redis/SQS/Horizon queue or sustained workload is exercised in tests | Run `php artisan queue:work` against the configured database queue, dispatch a job, watch Platform → Queue health counts change, run `php artisan queue:health --fail-on-warning`, fail/retry a job and confirm execution; scale/tuning remains F-41/F-44/F-45 |

These gaps are reflected in `MODULE_IMPLEMENTATION_STATUS.md`; modules without tests are
marked **Implemented**, not **Verified**.

## 6. Running subsets

```powershell
# Single class
php artisan test --compact tests/Feature/TenantIsolationTest.php

# Single test method
php artisan test --compact --filter=test_absence_alert_is_queued_only_for_verified_guardians_and_is_idempotent

# Stop at first failure
php artisan test --stop-on-failure

# Direct PHPUnit
vendor\bin\phpunit --filter=PromotionTest
```

## 7. Notes and known constraints

- **SQLite vs MariaDB**: the suite runs on SQLite for speed locally, and pass 46 added a
  CI `database` job that runs `migrate:fresh --seed --force`, `migrate:status` and the full
  suite against MariaDB 10.11 (`DB_CONNECTION=mariadb`); local MariaDB migrations/seeders
  (24 migrations, 91 tables, 87 permissions, 17 roles) were verified in pass 46 and
  re-verified after pass 49 (25 migrations, 92 tables, 88 permissions, 17 roles, including
  rollback/re-apply of the `report_definitions` migration), after pass 50 (26 migrations,
  92 tables, 88 permissions, 17 roles, including rollback/re-apply of the delivery-settings
  migration) and after pass 51 (27 migrations, 93 tables, 89 permissions, 17 roles, including
  rollback/re-apply of the `finance_adjustments` migration), and after pass 53 (28 migrations,
  95 tables, 89 permissions, 17 roles, including rollback/re-apply of the
  `add_exam_paper_and_lms_packages_tables` migration), pass 54, pass 55 and pass 56 (no schema change:
  still 28 migrations, 95 tables, 89 permissions, 17 roles), and pass 57 adds migration
  `2026_12_25_042212_add_publication_approval_to_courses_table` (29 migrations, 95 tables,
  unchanged 89 permissions / 17 roles with `lms.courses.publish` moved from `instructor` to
  `principal`) verified on SQLite fresh/rollback/re-apply; pass 58 (parent portal breadth and
  guardian boundaries) made no schema change (still 29 migrations, 95 tables, 89 permissions,
  17 roles); pass 59 adds migration
  `2026_12_25_070000_add_billing_policy_and_reporting_support.php` (30 migrations = 27
  application + 3 framework, 96 tables, 81 models, 36 factories, unchanged 89 permissions /
  17 roles) verified on SQLite fresh/rollback/re-apply and a fresh temp database; pass 60
  (student performance monitoring and attendance analysis) made no schema change (still 30
  migrations, 96 tables, 89 permissions, 17 roles); pass 61 adds migration
  `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extending
  `predictive_models` and `predictions` with model metadata/evaluation/forecast fields and
  `predictions` entity/target/interval/classification fields, composite indexes
  `predictions_model_split_idx`/`predictions_school_entity_idx` and a backfill of existing
  `entity_id` from `student_id` (31 migrations = 28 application + 3 framework, 96 tables, 81
  models, 36 factories, 146 Blade views, 78 controllers, unchanged 89 permissions / 17 roles),
  verified on SQLite fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database
  dropped afterward (rollback restores the missing FK indexes before dropping the composite
  indexes). Pass 61 CI fix migration
  `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php` widens
  `predictions.split` for forecast labels (32 migrations = 29 application + 3 framework, 96
  tables). Pass 62 adds migration
  `2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php`: extends
  `educational_indicators` with `calculation_method`, `responsible_unit`,
  `performance_threshold` and `threshold_direction`, and creates `indicator_definitions`
  (school-scoped definitions with unique `(school_id, code)` and `(school_id, is_active)`
  index; 33 migrations = 30 application + 3 framework, 97 tables, 82 models, 37 factories,
  151 Blade views, 80 controllers, unchanged 89 permissions / 17 roles), verified on SQLite
  fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database dropped afterward.
  Pass 63 adds migration
  `2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php`: adds
  `attendance_sessions.revision` (unsignedInteger default 1 after `status`) and creates
  `attendance_sync_submissions` (school_id FK cascade, nullable user_id FK null on delete,
  idempotency_key 100, payload_hash 64, nullable attendance_session_id FK null on delete,
  http_status, result_status 20, nullable conflict_code 40, nullable JSON response_payload,
  unique `(school_id, idempotency_key)`, index `(school_id, created_at)`; 34 migrations = 31
  application + 3 framework, 98 tables, 83 models, 37 factories, 151 Blade views, 80
  controllers, unchanged 89 permissions / 17 roles), verified on SQLite
  fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database dropped afterward.
  MariaDB CI verification for passes 56-59 was provided by CI run 51838485917 (commit
  `641ede4`), for pass 60 by CI run 51895385805 (commit `e179dd5`), for the pass 61 CI fix
  by run 51942463574 (commit `d8da04c`), and for pass 62 by run 51948576654 (commit
  `6cb7415`); all passed all four jobs, with pass 60 recording `tests` 362/11032 SQLite and
  `database` 362/11032 MariaDB 10.11. Pass 64, pass 65, pass 66 and pass 67 make no schema
  change (still 34 migrations, 98 tables). CI run `52077830154` on commit `58be45a` passed
  all four jobs including MariaDB 10.11, covering passes 63-66 (local SQLite 396/12550
  across 69 classes); the follow-up commit made the inactive academic year in
  `OnboardingAndEmptyStatesTest` explicit (`2019/2020`) so the random factory default cannot
  collide with `academicSetup()`. Pass 67 is locally verified at 402/12922 across 70 classes;
  code commit `bacddfa` is pushed to `origin/main` and CI run `52085426243` on commit
  `ffb8cb8` passed all four jobs including MariaDB 10.11. Pass 68 adds migration
  `2026_12_27_102855_create_pdf_exports_table.php` (`pdf_exports`; 35 migrations = 32
  application + 3 framework, 99 tables, 84 models, 38 factories, 81 controllers, 156 Blade
  views; migration applied on local MariaDB; `pdf-exports:prune --dry-run` reported 0/0) and
  is locally verified at 409/13033 across 71 classes on SQLite; CI run `52098582400` on commit
  `9e41cd1` passed all four jobs including MariaDB 10.11 for pass 68 (code commit `96adee5`).
  Pass 69 adds no migration or schema change (still 35 migrations = 32 application + 3
  framework, 99 tables, 84 models, 38 factories, 81 controllers, 157 Blade views, 410 routes;
  89 permissions / 17 roles / 10 schedules unchanged), is locally verified at **417/13231
  across 73 classes** on SQLite, and ran both demo seeders successfully on local MariaDB;
  pass 69 CI run `52752073745` on commit `5df1723` (code commit `4f96dac`) passed all four
  jobs including MariaDB 10.11. Pass 70 adds no migration or schema change (still 35
  migrations = 32 application + 3 framework, 99 tables, 84 models, 38 factories, 81
  controllers, 158 Blade views, 410 routes; 89 permissions / 17 roles / 10 schedules
  unchanged), is locally verified at **418/13298 across 73 classes** on
  SQLite, and pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11.
  Pass 71 adds migration `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php`
  (`report_definitions.snapshot_format` string(10) default `csv`; 36 migrations = 33
  application + 3 framework, 99 tables, 84 models, 38 factories, 81 controllers, 158 Blade
  views, 410 routes; 89 permissions / 17 roles / 10 schedules unchanged), locally verified
  at **420/13396 across 73 classes** on SQLite with the migration applied, rolled back with
  `--step=1` and re-applied on local MariaDB; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11.
  Pass 72 adds no migration or schema change (still 36 migrations = 33 application + 3
  framework, 99 tables, 84 models, 38 factories, 81 controllers, 158 Blade views, 410 routes;
  89 permissions / 17 roles / 10 schedules unchanged), is locally verified at **421/13520
  across 73 classes** on SQLite, and pass 72 CI run `52954576878` on commit `f6b9908` (code
  commit `88048bb`) passed all four jobs including MariaDB 10.11.
  `AnalyticsController` uses a driver-aware month expression (`DATE_FORMAT` on
  MySQL/MariaDB, `strftime` on SQLite, `to_char` on PostgreSQL, `FORMAT` on SQL Server), so
  analytics is exercised by tests on both; raw SQL added elsewhere must either be portable
  or be verified against MariaDB.
- **Time**: tests use `today()`/`now()`; attendance dates must not be in the future, and the
  factories respect that.
- **Randomness**: fakers generate unique emails/phones where uniqueness matters. Regression
  fixtures are deterministic to avoid a singular feature matrix. Tests that generate section
  names pick from unused options to avoid random collisions.
- **Queue**: tests asserting dispatch use `Queue::fake()` and `assertPushed`; the honest
  delivery test uses `dispatchSync` to execute the job against the database.
- **CI**: `.github/workflows/ci.yml` (pass 8; replaces `.github/workflows/tests.yml`)
  runs four PHP 8.3 jobs on push to main/master, pull request and manual dispatch:
  `tests` (`composer install`, `.env`/key generation, `php artisan test --compact` with
  SQLite), pass 46 `database` (`mariadb:10.11` service with
  `healthcheck.sh --connect --innodb_initialized`, `pdo_mysql`/`mysqli`,
  `migrate:fresh --seed --force`, `migrate:status` and `php artisan test --compact` against
  MariaDB via `DB_CONNECTION=mariadb`), `lint` (`vendor/bin/pint --test --format agent`),
  and `static` (`composer validate --strict --no-check-publish`, `php -l` over PHP paths,
  `route:cache` + `view:cache`). The workflow runs on GitHub in `astawus/astu` (`main`); GitHub Actions run
  `49970976489` passed all three jobs (`tests` 149 tests / 2462 assertions, `lint`, `static`)
  on 2026-12-17 (pass 12, K-44 closed); pass 13 run `49973652067` on commit `c79c672` passed
  all three jobs (`tests` 153 passed / 2553 assertions, `lint`, `static`) on 2026-12-17;
  pass 14 run `50114487091` on commit `975a775` passed all three jobs (`tests` 155 passed /
  2690 assertions, `lint`, `static`) on 2026-12-17; pass 15 run `50137574478` on commit
  `9ec5406` passed all three jobs (`tests` 158 passed / 2859 assertions, `lint`, `static`)
  on 2026-12-17; pass 16 run `50222004195` on commit `c75dfbf` passed all three jobs
  (`tests` 172 passed / 3121 assertions, `lint`, `static`) on 2026-12-18; pass 17 run
  `50224255588` on commit `4db29cb` passed all three jobs (`tests` 178 passed / 3182
  assertions, `lint`, `static`) on 2026-12-18. Pass 18 run `50372023461` on commit `53a80d4`
  passed all three jobs (`tests` 184 passed / 3269 assertions, `lint`, `static`) on
  2026-12-18. Pass 19 run `50386256365` on commit `e628589` passed all three jobs
  (`tests` 189 passed / 3356 assertions, `lint`, `static`) on 2026-12-18. Post-pass 19
  dashboard routing fix run `50389841652` on commit `816adb1` passed all three jobs
  (`tests` 194 passed / 3411 assertions, `lint`, `static`) on 2026-12-18. Pass 20 run
  `50440431297` on commit `a653a02` passed all three jobs (`tests` 198 passed / 3492
  assertions, `lint`, `static`) on 2026-12-19. Pass 21 run `50441764310` on commit `8865489`
  passed all three jobs (`tests` 199 passed / 3501 assertions, `lint`, `static`) on
  2026-12-19. Pass 22 run `50444043883` on commit `5744c0e` passed all three jobs (`tests`
  201 passed / 3743 assertions, `lint`, `static`) on 2026-12-19. Pass 23 run `50446205929`
  on commit `b4a4993` passed all three jobs (`tests` 208 passed / 4102 assertions, `lint`,
  `static`) on 2026-12-19. Pass 24 run `50502133691` on commit `18ee075` passed all three jobs
  (`tests` 211 passed / 4246 assertions, `lint`, `static`) on 2026-12-19. Pass 25 run
  `50504858075` on commit `516507f` passed all three jobs (`tests` 213 passed / 5089
  assertions, `lint`, `static`) on 2026-12-19. Pass 27 run `50525991296` on commit `465c687`
  passed all three jobs (`tests` 221 passed / 5157 assertions, `lint`, `static`) on
  2026-12-19. Pass 28 run `50528731122` on commit `2e67039` passed all three jobs (`tests`
  230 passed / 5224 assertions, `lint`, `static`) on 2026-12-19. Pass 29 run `50597947869`
  on commit `b17801a` passed all three jobs (`tests` 235 passed / 5291 assertions,
  `lint`, `static`) on 2026-12-20. Pass 30 run `50599589835`
  on commit `e6ec4bb` passed all three jobs (`tests` 237 passed / 5347 assertions,
  `lint`, `static`) on 2026-12-20. Pass 31 feature commit `0692b35` and compressed-entry
  test commit `8538545` run `50601597981` passed all three jobs (`tests` 239 passed / 5381
  assertions, `lint`, `static`) on 2026-12-20. Pass 32 commit `cad488c` run `50603673797`
  passed all three jobs (`tests` 243 passed / 5448 assertions, `lint`, `static`) on
  2026-12-20. Pass 33 commit `45e8445` run `50648276792` passed all three jobs (`tests` 246
  passed / 5479 assertions, `lint`, `static`) on 2026-12-20. Pass 34 commit `f881fd9` run
  `50650219102` passed all three jobs (`tests` 248 passed / 5510 assertions, `lint`,
  `static`) on 2026-12-20. Pass 35 commit `3f2fbd6` run `50658525786` passed all three jobs
  (`tests` 251 passed / 5521 assertions, `lint`, `static`) on 2026-12-20. Pass 36 commit
  `f059ec4` run `50712169627` passed all three jobs (`tests` 254 passed / 5618 assertions,
  `lint`, `static`) on 2026-12-21. Pass 37 commit `46cdf46` run `50715632889` passed all
  three jobs (`tests` 256 passed / 5794 assertions, `lint`, `static`) on 2026-12-21. Pass 38
  commit `3970c8d` run `50868129766` passed all three jobs (`tests` 258 passed / 5883
  assertions, `lint`, `static`) on 2026-12-21. Pass 39 commit `419b686` run `50873345536`
  passed all three jobs (`tests` 263 passed / 5985 assertions, `lint`, `static`) on
  2026-12-21. Pass 40 commit `2fb729f` run `50970079785` passed all three jobs
  (`tests` 267 passed / 6022 assertions, `lint`, `static`) on 2026-12-22. Pass 41 commit
  `6c08d9e` run `51000417134` passed all three jobs (`tests` 268 passed / 6039 assertions,
  `lint`, `static`) on 2026-12-22. Pass 42 commit `88ea23a` run `51006331792` passed all
  three jobs (`tests` 271 passed / 6091 assertions, `lint`, `static`) on 2026-12-22. Pass 43
  commit `f31c325` run `51047911646` passed all three jobs (`tests` 275 passed / 6132
  assertions, `lint`, `static`) on 2026-12-22. Pass 44 commit `62d32b9` run `51099384695`
  passed all three jobs (`tests` 278 passed / 6179 assertions, `lint`, `static`) on
  2026-12-22. Pass 45 commit `11f369d` run `51105047369` passed all three jobs (`tests` 280
  passed / 6322 assertions, `lint`, `static`) on 2026-12-22. Pass 46 commit `050d9db` run
  `51110008801` passed all four jobs (`tests` 280 passed / 6322 assertions on SQLite,
  `database` MariaDB 10.11 migrations/seeders + 280 passed / 6322 assertions, `lint`,
  `static`) on 2026-12-22; pass 47 commit `167d3a3` run `51117215885` passed all four jobs
  (`tests` 284 passed / 6437 assertions on SQLite, `database` MariaDB 10.11
  migrations/seeders + 284 passed / 6437 assertions, `lint`, `static`) on 2026-12-22; pass 48
  commit `d5190b8` run `51122509553` passed all four jobs (`tests` 288 passed / 6566
  assertions on SQLite, `database` MariaDB 10.11 migrations/seeders + 288 passed / 6566
  assertions, `lint`, `static`) on 2026-12-22; pass 49 commit `c33c0c1` run `51227228758`
  passed all four jobs (`tests` 292 passed / 6818 assertions on SQLite, `database` MariaDB
  10.11 migrations/seeders + 292 passed / 6818 assertions, `lint`, `static`) on 2026-12-23;
  pass 50 commit `87d17e4` run `51234301313` passed all four jobs (`tests` 295 passed / 6953
  assertions on SQLite, `database` MariaDB 10.11 migrations/seeders + 295 passed / 6953
  assertions, `lint`, `static`) on 2026-12-23; pass 51 commit `b97744a` run `51335504811`
  passed all four jobs (`tests` 299 passed / 7128 assertions on SQLite, `database` MariaDB
  10.11 migrations/seeders + 299 passed / 7128 assertions, `lint`, `static`) on 2026-12-23;
  maintenance pass 52 commit `cba2ed3` run `51397849239` passed all four jobs (`tests` 299
  passed / 7145 assertions on SQLite, `database` MariaDB 10.11 migrations/seeders + 299
  passed / 7145 assertions, `lint`, `static`) on 2026-12-23; feature pass 53 commit `42e43ee`
  run `51539318724` passed all four jobs (`tests` 315 passed / 7901 assertions on SQLite,
  `database` MariaDB 10.11 migrations/seeders + 315 passed / 7901 assertions, `lint`,
  `static`) on 2026-12-24; feature pass 54 commit `dc6f0ca` run `51546954713` passed all
  four jobs (`tests` 320 passed / 9691 assertions on SQLite, `database` MariaDB 10.11
  migrations/seeders + 320 passed / 9691 assertions, `lint`, `static`) on 2026-12-24;
  feature pass 55 commit `df8ffa4` run `51639304688` passed all four jobs (`tests` 331
  passed / 9994 assertions on SQLite, `database` MariaDB 10.11 migrations/seeders + 331
  passed / 9994 assertions, `lint`, `static`) on 2026-12-24; feature pass 56 (commit `3e64e7c`)
  is covered by a local run of **336 passed / 10131 assertions** across 58 classes on SQLite,
  and feature pass 57 (commit `516ccb3`) by a local run of **338 passed / 10272 assertions**
  across 59 classes on SQLite, feature pass 58 (commit `eff3a47`) by a local run of
  **343 passed / 10490 assertions** across 60 classes on SQLite, feature pass 59 by a
  local run of **351 passed / 10741 assertions** across 61 classes on SQLite, and feature
  pass 60 commit `e179dd5` by CI run `51895385805` passed all four jobs (`tests` 362 passed /
  11032 assertions on SQLite, `database` MariaDB 10.11 migrations/seeders + 362 passed /
  11032 assertions, `lint`, `static`) on 2026-12-26; feature pass 61 was verified locally
  (**371 passed / 11425 assertions** across 64 classes on SQLite), and its CI fix commit
  `d8da04c` run `51942463574` passed all four jobs; feature pass 62 was verified locally
  (**376 passed / 11740 assertions** across 65 classes on SQLite) and CI run `51948576654`
  (commit `6cb7415`) passed all four jobs; feature passes 63-66 were verified locally
  (**396 passed / 12550 assertions** across 69 classes on SQLite) and CI run `52077830154` on
  follow-up commit `58be45a` passed all four jobs including MariaDB 10.11; feature pass 67
  was verified locally at **402 passed / 12922 assertions** across 70 classes on SQLite
  and CI run `52085426243` on commit `ffb8cb8` (code commit `bacddfa`) passed all four jobs
  including MariaDB 10.11; feature pass 68 was verified locally at **409 passed / 13033
  assertions** across 71 classes on SQLite and CI run `52098582400` on commit `9e41cd1`
  passed all four jobs including MariaDB 10.11; feature pass 69 was verified locally at
  **417 passed / 13231 assertions** across 73 classes on SQLite and CI run `52752073745` on
  commit `5df1723` (code commit `4f96dac`) passed all four jobs including MariaDB 10.11;
  feature pass 70 was verified locally at **418 passed / 13298 assertions**
  across 73 classes on SQLite and pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11;
  feature pass 71 was verified locally at **420 passed / 13396 assertions** across 73 classes
  on SQLite; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11;
  feature pass 72 was verified locally at **421 passed / 13520 assertions** across 73 classes
  on SQLite and pass 72 CI run `52954576878` on commit `f6b9908` (code commit `88048bb`)
  passed all four jobs including MariaDB 10.11; feature pass 78 was verified locally at
  **452 passed / 14503 assertions** across 80 classes on SQLite and pass 78 code commit
  `c2e6ce2` / docs commit `023165f` CI run `53175980168` on `023165f` passed all four jobs
  including MariaDB 10.11 (pass 77 docs CI run `53090757970` on `5ddea91` passed all four
  jobs including MariaDB 10.11); feature pass 79 was verified locally at **456 passed /
  14644 assertions** across 81 classes on SQLite and pass 79 code commit `d56a98b` / docs
  commit `5cb20c7` CI run `53184144071` on `5cb20c7` passed all four jobs including MariaDB
  10.11; feature pass 80 was verified locally at **459 passed / 14723 assertions** across
  82 classes on SQLite (pass 80 code commit `0b05409` / docs commit `76f2061` CI run
  `53227910767` on `76f2061` passed all four jobs including MariaDB 10.11); feature pass 81
  was verified locally at **467 passed / 15148 assertions** across 83 classes on SQLite
  (pass 81 code commit `64839d8` / docs commit `7be3a87` CI run `53233387260` on `7be3a87`
  passed all four jobs including MariaDB 10.11; manual browser/screen-reader walkthrough
  remains K-71);
  earlier
  runs retained their three-job
  results before the `database` job was added.
  `actions/checkout@v7` and `actions/cache@v5` are required for
  the repository's SHA-256 object format / Node 24, and `tests/Unit/.gitkeep` keeps the empty
  unit-test directory present in fresh clones.
- **Formatting**: run `vendor/bin/pint --format agent <changed files>` after PHP changes
  (the project is now a git repository, but explicit file paths are the convention).
- **Sanctum test guard caching**: Sanctum's `RequestGuard` caches the resolved user between
  requests in one test method; tests asserting 401 after token revocation/invalid tokens call
  `Auth::forgetGuards()` before the next request.
- **Inbound SMS log rows**: `sms_logs.phone` and `sms_logs.body` are NOT NULL, so inbound
  callback logs fill missing values with an empty string; tests assert the logged status and
  `direction = inbound` rather than provider-supplied phone/body.
- **Test adjustment in pass 7**: `AdminAndDocumentsTest` now expects the Settings flash
  message `test mode` instead of `test/log mode` after the integration mode validation copy
  changed to `test|sandbox|live`.

## 8. Adding tests

1. `php artisan make:test --phpunit SomeFeatureTest` (feature tests are the default and
   preferred).
2. Use `LazilyRefreshDatabase`, `seedAccessControl()`, and the helpers above.
3. Prefer factories and their states over hand-built arrays.
4. Assert the honest failure states (403/404/422/423, `pending_configuration`, `pending`
   payments, flash messages), not just the happy path.
5. Run the class, then the full suite, then `vendor/bin/pint --format agent <changed files>`.

## 9. Manual verification checklist (post-install)

- [ ] Public home lists only active schools.
- [ ] Platform admin registers a school; temporary password shown once.
- [ ] School admin first login forces a password change.
- [ ] Admit a student; student number is generated once and is permanent.
- [ ] Students -> Import CSV: upload a file, map columns, preview validation (no records
      written), download an error report if rows fail, confirm to import valid rows and see
      `student.imported` in the audit log.
- [ ] Add and verify a guardian phone; absence SMS row is created for an absence.
- [ ] SMS row shows `pending_configuration` (no live gateway) with a readable reason.
- [ ] Settings -> SMS delivery "Send test SMS" records `pending_configuration` without a
      live gateway (or `accepted` with a configured live provider) and appears in Recent SMS
      log; no row is ever `delivered`.
- [ ] Finance -> Fees: create, edit and delete fee types and structures; guards block
      deleting a type with structures or a structure linked to invoices.
- [ ] Reject a payment with a provider transaction ID, then click "Release reference" as a
      finance verifier: the rejected payment stays rejected with its ID cleared and the same
      transaction ID can be submitted on a new payment.
- [ ] Create an exam, enter marks, submit/approve/publish; portal shows results only after
      publication.
- [ ] Exam paper/Aiken import (pass 53): upload a PDF/DOC/DOCX exam paper, download it,
      replace it and remove it (confirm old files are cleaned up and audit rows appear);
      paste or upload a UTF-8 `.txt` Aiken quiz, confirm numbering continues and marks are
      saved, then retry with a malformed `ANSWER:` line and confirm structured line/question
      errors with no questions written.
- [ ] SCORM/H5P package (pass 53): upload a SCORM 1.2 `.zip` and an H5P `.h5p` to lessons,
      launch each as an enrolled student and confirm sandboxed playback plus real runtime
      progress/completion; confirm a manager can preview without recording progress, a
      malformed package is rejected without leftovers, and cross-school/cross-course access
      is denied.
- [ ] OpenAPI contract (pass 54): fetch `GET /api/v1/openapi.json` without a token and
      confirm `openapi` is `3.1.0`, `info.title` is `IEMS REST API`, `/api/v1` is listed as
      the server, and `/openapi.json`, `/health` and `/auth/login` have empty `security`
      while `/school` requires `bearerAuth`; confirm normal API security headers are present.
- [ ] Browser SDK (pass 55): serve/load `public/assets/iems-api-client.js`, confirm
      `IemsApi.version === '1.0.0'` and `Object.keys(IemsApi.operations).length === 54`;
      call `authLogin()` and confirm `getToken()` stores the returned token, call an operation
      with query/path/body values and confirm sorted query, `Authorization`/`X-School-Id`
      headers and JSON body, trigger a non-2xx response and confirm `IemsApiError` exposes
      `status`/`body`, and confirm `authLogout()` clears the token.
- [ ] PWA baseline (pass 55): over HTTPS or localhost, confirm `manifest.webmanifest` loads
      with valid icons, all layouts expose manifest/theme/apple-touch metadata, `sw.js`
      registers from `app.js`, static assets load offline, and an offline navigation shows
      `offline.html`; confirm API responses and authenticated pages are never cached and the
      offline page has no scripts/inline styles.
- [ ] Item analysis (pass 56): confirm a teacher assigned to a section can record
      objective/written responses and view analysis, an unassigned-section teacher sees
      forbidden, and the analysis report shows distractor percentages and the `<4`
      marked-students note when fewer than four marks exist.
- [ ] Course publication approval and messaging recipients (pass 57): create a course as a
      teacher/instructor, submit it for publication and confirm it enters `pending` and is not
      student-visible; confirm the instructor/teacher cannot approve it; as principal or
      academic director add a rejection note and confirm it returns to `draft` and displays the
      note; resubmit and approve to `published`, confirm a student can see it, then unpublish to
      `archived` and confirm existing enrollments remain while student access is blocked. As a
      student open `/messages/create` and confirm only assigned teachers/enrolled instructors
      are listed and an unassigned teacher is rejected; confirm a teacher sees colleagues plus
      authorized students/guardians, and a parent sees their children's teachers plus oversight;
      confirm a principal can open a non-participant thread read-only (no reply form,
      `message.thread_oversight_viewed` audit) and posting a reply is forbidden.
- [ ] Parent portal breadth and guardian boundaries (pass 58): sign in as a linked guardian
      and open each child's profile, results, report card (valid and invalid year/term
      periods), attendance history filters, timetable, assignments, learning, resources,
      payments, announcements, teachers and notifications; confirm unrelated students return
      403, cross-school/unknown students and invalid periods return 404, empty-linked-parent
      pages render honest empty states, parent/student accounts cannot open each other's
      portals, e-library downloads are not offered to parents, `portal.parent.child_accessed`
      audits are recorded, and `/messages/create?to=<disallowed-id>` does not pre-select an
      unauthorized recipient.
- [ ] Billing policy and reporting (pass 59): configure the LMS access fee/period/grace/
      validity/renewal/suspension/refund settings in Settings, generate invoices and confirm
      school fees and LMS access fees are separate with configured discounts/scholarships;
      create an active `lms_access` exemption for a student and confirm it grants access
      without an invoice; opt a public paid course into independent optional pricing and
      confirm a separate `optional_course` invoice; enroll in a free/compulsory course and
      confirm materials remain accessible without LMS payment; submit a payment and confirm
      the course stays locked until finance verifies it; open `/finance/reports` and confirm
      exclusive revenue streams, refunds, transaction totals, receipts and revenue-share
      section (hidden until enabled, combined ≤100%).
- [ ] Student performance monitoring and attendance analysis (pass 60): open `/analytics/students`, filter/search and open a student dashboard to confirm results, term/annual averages, examination scores, attendance/streaks, assignments, LMS progress, enrolment/promotion history, historical comparisons and the trend chart data table; switch academic years and confirm cross-school/unknown students/years return 404; open `/attendance/reports` for each period mode (daily/weekly/monthly/term/annual/custom), configure follow-up thresholds in Settings, confirm flagged students appear with reasons under present/late-separate rates and subject/section/grade breakdowns, download CSV and PDF exports, and open `/platform/reports` for cross-school attendance comparison. Manual WCAG/PDF audits of the new views/PDF remain part of K-61/K-40.
- [ ] Performance regression and comparative analysis (pass 61): open `/analytics`, train a model and confirm model metadata/version/periods/sample size/validation method, evaluation/diagnostic/variable/descriptive/simple-regression tables, trend/actual-vs-predicted/residual/simple-regression/confidence-interval charts with accessible data tables, forecast tables, history and the advisory/estimated-not-observed disclaimers render; confirm insufficient/single-period data refuses training honestly. Open `/analytics/comparison` and filter grade/section/subject/period across attendance, examination, progression (hidden when a term is selected) and LMS indicators; open `/platform/reports/comparison` to confirm shared period names compare schools and school-scoped admins receive 403; open `/platform/reports/predictions` to confirm each school's latest stored school-level forecast appears with the estimated-not-observed disclaimer and no cross-school training claim. Verify cross-school academic structure IDs return 404. Manual WCAG/PDF audits of the new views remain part of K-61/K-40.
- [ ] Educational M&E dashboard and indicator definitions (pass 62): open `/analytics/monitoring` and confirm all 18 indicators render with school/year/term/grade/section/subject filters, honest unavailable reasons (including term-selected promotion/graduation and the subject-does-not-narrow-enrolment note), registration trend, threshold statuses, school-defined threshold disclaimer, accessible charts with data tables and no inline styles. Open `/indicators/definitions` and confirm built-in/override/custom/inactive listings, create/update a definition, disable/reactivate it, verify cross-school IDs return 404, confirm restore-defaults removes only school rows and audit rows `indicator_definition.*` are written, and that a role without `indicators.manage` cannot mutate definitions. Open `/platform/reports/monitoring` as a platform admin to confirm single-school evaluation, and confirm a school-scoped admin receives 403. Manual WCAG/PDF audits of the new views remain part of K-61/K-40.
- [ ] Offline attendance capture and conflict-safe sync (pass 63): open `/attendance/mark` for an assigned section on HTTPS/localhost with the page already open, go offline (browser devtools or network toggle) and save the register; confirm the entry appears in the offline queue card with saved-at/device notice and survives a page reload, then restore the connection and confirm automatic flush to the server, queue removal, updated revision/session fields and an `attendance.synced` audit. On a second client (or after a web save/lock/correction), sync a stale offline capture and confirm HTTP 409 with the conflict notice and a retained "Conflict" entry plus explicit "Discard offline entry" action rather than silent overwrite; confirm a locked register hides the offline UI and the service worker still caches no API/authenticated HTML. Feature tests cover server contracts and rendered hooks only; real browser offline/PWA/service-worker behavior remains a manual verification item.
- [ ] Mobile-first table patterns (pass 64, F-47): on a narrow viewport (<768 px) open representative list/detail pages (students, exams, results, attendance, finance, timetable) and confirm labelled rows stack as readable cards with visible field names, `tfoot`/empty rows and controls remain usable, and the weekly timetable grid keeps horizontal scrolling via its `data-no-mobile-table` opt-out. Confirm wide tables on desktop/tablet and non-JS/opted-out tables scroll horizontally inside `.table-responsive`, overflowing wrappers receive a keyboard focus ring/accessible region label, and that screen-reader table semantics (visually hidden `thead`) and focus order remain usable. Feature tests cover CSS/JS rules and rendered markup only; real-device visual, keyboard and assistive-technology verification remains a manual item.
- [ ] Empty-state illustrations and onboarding checklist (pass 65, F-48): sign in as `school_admin` on a school with incomplete setup and confirm the School setup checklist card appears at the top with 7 steps, 0 of 7 (or the true completion count), a labelled accessible progress bar and safe `Open` action links; complete a current academic year, grades/sections, subjects, active teacher, active student, active fee structure and timetable session and confirm each step completes and the card disappears when all are complete. Confirm a role with only some permissions (for example `finance_officer` for the fee step) sees only its accessible steps and a role with none (`principal`) sees no checklist. Open representative empty lists/states (students filter, invoices, teachers, messages, timetable, etc.) and confirm the decorative inline SVG illustrations render consistently with `aria-hidden`/`focusable="false"` semantics, no inline styles, no layout breakage and that screen-reader users do not hear decorative SVGs. Feature tests cover service/dashboard behavior and static/rendered markup only; real browser/device visual, keyboard and assistive-technology verification remains a manual item.
- [ ] Bulk actions for marks, attendance and invoices (pass 66, F-49): open an editable exam marks page, select several roster checkboxes, confirm the live selection count/status, Set score (including out-of-range validation against the exam maximum) and Mark absent, save and reload to confirm persisted values; confirm published/locked exams hide the bulk controls. Open an unlocked attendance register, select students, Apply status and Clear remarks, confirm `data-mark-all` affects only its own form and offline capture still queues edits, and save (or sync) to confirm persistence; confirm a locked register hides the bulk controls. Open `/finance/invoices` as a finance-manage user, confirm paid/cancelled row checkboxes are disabled, select open invoices and set a today-or-later due date with confirmation; confirm persisted due dates, unchanged balances/statuses and a `finance.invoices_bulk_due_date_updated` audit row. Confirm a non-finance role has no bulk form and receives 403 on `POST /finance/invoices/bulk`. Feature tests and automated local Chrome cover the server contract and core staging/persistence; physical-device/touch and actual screen-reader verification remain manual.
- [ ] Dark mode polish (pass 67, F-50): toggle light/dark from the login, public, app shell and error layouts; confirm the early external `assets/theme.js` applies the stored `iems.theme` choice without a flash, the toggle updates `aria-label`/`title` and sun/moon icon, `meta[name="theme-color"]` follows the theme, and reloading or opening a second tab keeps the choice. With no stored choice, change the OS `prefers-color-scheme` and confirm the theme follows live; confirm offline.html remains script-free and respects system dark mode. Check representative app shells, tables, forms, badges/buttons, modals, parent results SVG chart and Chart.js pages for readable contrast and no white panels leaking through (intentional QR/label/school-hero white panels stay white); toggle while charts are rendered and confirm axes/datasets refresh. Feature tests and automated local Chrome (CDP) cover tokens, markup, persistence, system fallback, chart mapping, contrast and 375 px overflow; physical-device and actual screen-reader verification remain manual.
- [ ] Queued PDF generation (pass 68, F-42): with a running queue worker (`php artisan queue:work`, database queue) open a student's results page as staff and request a report card and a transcript, confirm both appear as queued in the PDF downloads panel with a refresh note, then complete and offer a Download button with the expected filenames and 24-hour expiry; open the file and confirm readable report-card/transcript layout. Repeat as a linked parent on the child results page, confirm report card only (no transcript request possible) and that unlinked children/cross-school IDs return 403/404. Confirm another user or school cannot download the file, expired/failed/queued exports are not downloadable, failed jobs show an error and partial files are removed, and `php artisan pdf-exports:prune --dry-run` plus a real run remove expired records/files. Feature tests cover the contracts with `Storage::fake` and `sync`/direct job invocation; a real browser click-through and a real database-queue worker end-to-end run remain manual.
- [ ] Second demo school and transcript-preparation roster exports (pass 69): optionally run both local-only demo seeders (`php artisan db:seed --class=AbadirSecondarySchoolSeeder`, `php artisan db:seed --class=AbokerSecondarySchoolSeeder`) and confirm the two schools' comparison, regression and M&E screens show matching `2025/2026` and `2026/2027` terms/data. On `/results` as a `results.view` user select academic year/term/grade/section/search filters and click `Export Excel` and `Export PDF`; confirm links preserve filters, the `.xlsx` opens in Excel/LibreOffice/Google Sheets with the school/filter header, bold/frozen headers, all filtered active students and readiness/attendance values (including an empty roster), and the PDF renders the landscape roster header, summary cards, table/readiness badges and empty state. Confirm unknown `format` and foreign/invalid year/term IDs return 404 and users without `results.view` are denied. Structural XLSX/PDF/content tests exist, but manual Excel/LibreOffice workbook verification and manual roster PDF visual/accessibility review remain outstanding (K-66/K-40).
- [ ] Accessibility/PDF pass 55: confirm every modal close button announces "Close", and
      inspect report-card/transcript/receipt/label PDFs for readable contrast, page margins,
      page-break behavior, repeating table headers and scoped headers; full manual WCAG 2.1
      AA and PDF visual/screen-reader audits remain open (K-61/K-40).
- [ ] Report card, transcript, certificate and receipt PDFs render (check layout manually).
- [ ] Paid LMS course is blocked; submit a payment from the portal; verify as finance;
      course unlocks.
- [ ] LMS course screen: edit details as course manager; delete as school admin when no
      students are enrolled (delete button disabled / error when enrolled).
- [ ] Physical library (`/library` as librarian): add a title, add copies (leave one barcode
      blank to see the generated `LIB-...` code), open a copy label and print/scan its barcode
      and QR; open the PDF label sheet (`GET /library/labels`) with and without a title
      filter; issue the copy to an active student via barcode or `IEMS:CP:{id}` payload,
      confirm a second active loan of the same title is rejected, renew the active loan up
      to the title's `max_renews` and confirm further renewal is rejected, make the loan
      overdue and return it to create an unpaid `library_fine` invoice; confirm finance sees
      the invoice and the fine remains unpaid until a finance officer verifies a payment;
      exercise copy status transitions (`damaged`/`withdrawn` require return; marking an
      on-loan copy `lost` closes the loan as lost with an overdue-only invoice plus any
      configured `replacement_fee`; restore a lost copy to `available`); enable
      `accrue_fines_daily` and run `php artisan library:accrue-fines --dry-run` before the
      real command to see unpaid fine invoices accrue without verifying payments.
- [ ] Promotion proposal matches the configured thresholds; applying it creates the next-year
      enrolment.
- [ ] Analytics loads under MariaDB; regression trains with a seeded dataset.
- [ ] Staff attendance and leave screens work for an HR officer; approving leave marks
      staff attendance as On leave for every unlocked date in the range (updating existing
      rows) and reports locked dates skipped; lock a marked staff register date, confirm
      direct saving is blocked (423), submit a correction request as HR, approve/reject it as
      principal (or school admin), and confirm approval updates the row while rejection leaves
      it unchanged.
- [ ] Portal invoice page (student and linked parent) shows the gateway state/reason; with a
      sandbox payment integration configured, initiate an online payment, confirm the payment
      is recorded as pending with no HTTP call and the invoice unchanged, then run the
      payment callback simulation and verify manually as finance.
- [ ] Platform settings (`/platform/settings` as platform admin): save a platform name and a
      maintenance notice, confirm every signed-in page title/banner reflects them, then clear
      the notice and confirm the banner disappears; confirm a school admin gets 403.
- [ ] Finance settings (`/finance/settings` as finance officer/admin): save payment
      instructions and contact, open a student and parent portal invoice and confirm the
      instructions card renders above the payment forms; confirm a teacher gets 403.
- [ ] Message oversight (`/messages/oversight` as principal or school admin): confirm all
      school conversations are listed and searchable, a conversation from another school is
      not listed, and the thread opens for a non-participant moderator.
- [ ] Settings → student number format validates, previews and locks after issuance; email
      template edits and the test email log show `unconfigured` (with `log` mailer) or `sent`
      (configured SMTP).
- [ ] Run `php artisan backup:files`, check the encrypted archive + `.sha256`, open Platform →
      Backups as `super_admin` (download works; school roles get 403), run
      `php artisan backup:verify <archive> --checksum` and a restore drill into a scratch dir;
      with `BACKUP_OFFSITE_DISK` configured also run `php artisan db:backup` and confirm the
      dump and sidecar appear under `BACKUP_OFFSITE_DATABASE_PATH` (or pass `--no-offsite` to
      skip).
- [ ] REST API v1: `POST /api/v1/auth/login`, call `/api/v1/auth/me` and `/api/v1/students`
      with the bearer token, revoke the token via `/api/v1/auth/logout` and confirm 401.
- [ ] Sandbox loop: `php artisan sandbox:configure --school=<id|code> --type=both`, send a
      test SMS or `sms:simulate-bulk`, then `sms:simulate-delivery` and confirm `delivered`
      + inbound log; initiate an online payment from the portal, `payments:simulate-callback`
      and confirm the payment stays `pending` until a finance officer verifies it; run
      `payments:reconcile --dry-run` and confirm no status changes.
- [ ] Bulk SMS campaigns (sandbox): as an ICT admin/principal open SMS campaigns, compose a
      campaign to parents with grade/section/verified filters, preview recipients and the
      GSM-7/UCS-2 segment counter, save a draft, dispatch it (queue worker running or sync),
      and confirm the campaign shows `dispatched` with `sandbox_accepted` messages (never
      `delivered` until a signed callback/simulation is applied). With no provider
      configured, confirm the campaign ends `failed` with `pending_configuration` messages.
- [ ] Bulk SMS scheduling/limits: in Settings → School profile set a max recipient limit,
      daily limit and campaign switch; confirm the composer disables send/schedule and shows
      the limit notice when blocked. Schedule a campaign for a future UTC time, confirm it
      stays `scheduled` with no outbox rows, then run `php artisan sms:dispatch-scheduled`
      (or `schedule:work`) once due and confirm it queues and dispatches. Lower the daily
      limit so a due campaign is deferred (remains `scheduled` with a clear command output),
      then lower the per-campaign limit below its audience and confirm it becomes `failed`
      with a visible `failure_reason`.
- [ ] Scheduler: `php artisan schedule:list` shows `queue:health` every 15 minutes,
      `audit:prune` daily at 02:15, `payments:reconcile` hourly at :15 and
      `sms:dispatch-scheduled` every minute alongside the daily backup tasks; run
      `php artisan queue:health --json --fail-on-warning` and `php artisan schedule:run`
      manually if needed.
- [ ] Audit export/retention: as a user with `audit.export` export filtered audit CSV from
      `/audit` and confirm headers, tenant scoping and an `audit.exported` audit row; run
      `php artisan audit:prune --dry-run` and confirm the count without deletion; confirm a
      `--days` window below 30 is refused without `--force`.
- [ ] Accessibility: tab through login/public pages and confirm a visible "Skip to main content"
      link appears on first Tab and moves focus to the main content; confirm icons are not
      announced as stray text and the public certificate verification input announces its
      label; on a narrow viewport open the mobile sidebar, confirm it exposes dialog/`aria-modal`
      semantics, focus moves into the sidebar, Tab/Shift+Tab stay inside, and Escape closes it
      and returns focus to the toggle; confirm GET filter controls and non-GET form controls
      (create/edit forms, modals and inline row actions) have accessible names and
      analytics/attendance chart data tables are reachable; enable reduced motion in the OS
      and confirm transitions/animations are minimised.
- [ ] Audit log lists the actions performed above.
