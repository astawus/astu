# IEMS — Development Roadmap

This roadmap separates what is already built from what remains. It is not a marketing
document; every "done" item maps to code in the repository and, where stated, to a passing
test.

## Phase 0 — Environment and foundation (completed)

- Laravel 13 project on PHP 8.3 with required PHP extensions (`gd`, `intl`, `zip`, `sodium`).
- Local MariaDB `iems` database, `.env` configured for URL `http://localhost/iems/public`,
  database queue and database sessions.
- Local Bootstrap 5.3.3, Bootstrap Icons and Chart.js assets (no npm build).
- `barryvdh/laravel-dompdf` installed for PDFs.
- Error layouts, application layout, sidebar, flash partials, pagination styling.
- Laravel Pint installed; full project formatted.

## Phase 1 — Tenancy, identity and access control (completed, tested)

- School registration/provisioning with first administrator, grading scale, SMS template and
  audit entry.
- Platform school context switching.
- `TenantContext`, `BelongsToSchool`, `ResolveTenant`, `ensureTenant` boundary.
- Custom RBAC (91 permissions, 17 roles) with scope-stripping so school roles never hold
  platform permissions.
- Username/email login, forced password change, suspension handling, and TOTP two-factor
  authentication (mandatory web enrolment for privileged/platform roles, throttled web/API
  2FA challenge, recovery codes, admin reset - pass 16, F-34; self-service recovery-code
  regeneration with current password plus TOTP/recovery code - pass 29).
- Tests: `SchoolRegistrationTest`, `TenantIsolationTest`, `AccessControlTest`,
  `TwoFactorAuthenticationTest`.

## Phase 2 — Academic operations (completed, tested core)

- Academic years/terms, Grades 7–12 structure, sections, subjects, classrooms.
- Teachers, staff, staff attendance and leave screens, teacher assignments, timetables with
  clash detection, timetable substitution requests/assignment and exam invigilation rosters
  (pass 14, F-29).
- Admissions with permanent numbers, duplicate detection, guardian linking and phone
  verification, student/parent portal accounts.
- Student CSV/Excel import wizard (pass 13; Excel/XLSX support pass 80: upload CSV/TXT/XLSX,
  CSV/XLSX template download, column mapping, dry-run preview, error report and confirm with
  guardian/enrollment creation, using dependency-free `XlsxReaderService`).
- Guardians CSV import wizard (pass 48: upload, column mapping, dry-run preview, error report
  and confirm linking guardians to active students through the admission service).
- Dedicated parent/guardian management (pass 81): `/guardians` directory/profile under
  `guardians.view` and create/update/verify/unverify/portal-account/link/unlink under
  `guardians.manage`, scoped through local student links with global phone uniqueness,
  idempotent verification/account provisioning, audited actions and review-only
  archived/merged links (`GuardianManagementTest` 8/341).
- Attendance registers, locking, corrections with approval.
- Absence SMS outbox with idempotency and honest provider states.
- Tests: `StudentAdmissionTest`, `AttendanceAbsenceAlertTest`, `AcademicOperationsTest`,
  `StaffAttendanceAndLeaveTest`, `AcademicAndDirectoryTest`,
  `StudentRecordsAndAnnouncementsTest`, `GuardianImportWizardTest`.

## Phase 3 — Assessment and progression (completed, tested)

- Exam lifecycle with approvals and publication gating.
- Marks entry including explicit absences; immutability after publication/lock; exam marks
  CSV import wizard (pass 47: upload, column mapping, dry-run preview, error report and
  confirm against the exam section's active roster, blocked on locked/published exams).
- Item analysis (descriptive statistics; discrimination when data allows).
- Report cards, transcripts, certificates with public verification.
- Promotion decisions with criteria snapshots, applied enrolments and graduation.
- Tests: `ExamResultsTest`, `ExamMarkImportTest`, `PromotionTest`, `PublicSiteTest`,
  PDF/user/settings/audit coverage in `AdminAndDocumentsTest`.

## Phase 4 — LMS and finance (completed core, tested gates)

- Course catalogue, modules, lessons, progress; paid/free course types.
- Assignments with submissions and grading; quizzes with attempts and scoring; library;
  messaging; course discussions with moderation; auto-issued course-completion certificates.
- Physical library catalogue (titles/copies, search/filter, barcode/QR labels and PDF label
  sheets) and lending circulation (barcode/QR issue, configurable renewals, returns, manual
  copy status lifecycle, overdue tracking, late fines as unpaid `library_fine` invoices,
  replacement fees and daily overdue accrual) implemented in pass 15 (F-30), extended in
  passes 36 and 38, and exposed read-only through API v1 and portal loan listings in pass
  37, separate from LMS e-library materials.
- Fee types/structures, invoice generation, manual payments, finance verification, receipts,
  finance reports; administrative refund requests/decisions and scholarship records (no
  automatic ledger mutation; refundable balance reserved).
- LMS access fee invoice (default 500 ETB) and verified-payment gate.
- Student/parent portal payment submission (pending) with ownership checks, plus web portal
  invoice gateway state and pending-only online initiation (pass 10).
- Tests: `LmsFinanceAccessTest`, `LmsModulesTest`, `LmsDiscussionsAndCertificatesTest`,
  `FinanceWorkflowTest`, `LibraryCatalogueAndLendingTest`.

## Phase 5 — Monitoring, evaluation and reporting (completed core)

- School and platform dashboards from aggregates (the web `/analytics` dashboard summary is
  cached per school/academic year since pass 40, the API overview since pass 42 and the
  reports index summary since pass 44, all with freshness/refresh controls; CSV exports
  remain live).
- Analytics: enrolment, attendance trend, subject performance, finance, LMS engagement.
- OLS regression with dataset guards, persisted models/predictions and clear caveats.
- Educational indicators management with data-quality flags; pass 62 adds the educational
  M&E dashboard and configurable indicator definitions (module 47).
- School reports with CSV export; platform cross-school reports.
- Tests: `RegressionServiceTest`, `AnalyticsAndReportsTest`,
  `IndicatorsAndAccountManagementTest`, `DatabaseBackupTest`.

## Phase 6 — Hardening and operations (in progress)

Completed: driver-aware analytics SQL with analytics feature tests, PDF smoke tests,
LMS/messaging/discussions/certificates coverage, user/settings/audit tests,
timetable/locking tests, staff attendance/leave screens with tests, academic/directory/
student-record/announcement coverage, refunds/scholarships administrative workflows,
educational indicators management, profile editing, guarded role deletion, `.env.example`
aligned with IEMS, `db:backup` (daily 01:30, retention, audit, SQLite tests and local
MariaDB `mysqldump` verified manually; encrypts dumps by default into `.sql.enc`/`.sqlite.enc`
with authenticated `IEMSENC2` AES-256-GCM frames and `.sha256` sidecars, legacy `IEMSENC1`
readable, `--no-encrypt` opt-out, pass 33 optional off-site upload of dumps + sidecars with
`--no-offsite`), `backup:files`
(daily 01:45, `IEMSENC2` encrypted archives, checksums, optional off-site upload, prune, audit),
`backup:verify`/`backup:decrypt`/`backup:restore-files` (overwrite guard, zip-slip rejection),
platform-only Backups list/download screen with encryption state
(`backups.manage` + platform access), student number format settings UI with preview and
issuance lock, email notification channel (templates, `SendEmailJob` retries, honest
`email_logs`, Settings test email/log), per-user throttles for exports/analytics/reports,
and GitHub Actions CI workflow (pass 8: `.github/workflows/ci.yml`, replacing
`.github/workflows/tests.yml`; PHP 8.3 tests + Pint lint + static checks; locally validated;
not yet run on GitHub because this directory has no git remote), SMS test action on Settings (F-17),
fee type/structure edit/delete screens, LMS course edit form plus admin-only delete
with enrollment guard and file cleanup (`SmsTestMessageTest`, `FeeAndCourseCrudTest`),
duplicate provider transaction ID detection (validation + unique index) and a fix for a
missing `$year` capture that broke bulk invoice generation (`FinanceIntegrityTest`).
Hardening pass 6 closed K-18 (grade levels validated as 7-12), K-38 (approved leave
auto-marks staff attendance across the leave range) and K-47 (verifiers can release a
rejected payment's provider transaction ID for reuse, audited); covered by extended
`AcademicAndDirectoryTest`, `StaffAttendanceAndLeaveTest` and `FinanceIntegrityTest`.

Hardening pass 7 completed F-23 (REST/JSON API v1 with `laravel/sanctum` 4.5: 47 routes,
12 API Resources, bearer token lifecycle, permission middleware, `api`/`api-auth` rate
limiters, portal endpoints, `ApiV1Test` 13 tests/149 assertions) and sandbox readiness for
F-16/F-19/F-20/F-22: SMS sandbox driver + signed delivery-receipt callbacks + local
simulation commands; payment gateway contract (`PaymentManager`, `HttpPaymentGateway`,
`SandboxPaymentGateway`), pending-only portal API initiation, signed payment callback
webhook with `payment_webhooks` persistence/quarantine/idempotency, hourly flag-only
`payments:reconcile`, `sandbox:configure`/`sms:simulate-delivery`/`sms:simulate-bulk`/
`payments:simulate-callback` and fixtures. New `SmsSandboxWebhookTest` (9/88) and
`PaymentSandboxWebhookTest` (10/175); suite is **122 tests / 1907 assertions** across 30
classes; 275 routes (226 web + 47 API + 2 callbacks); 14 migrations (11 app + 3 framework).
K-43 (live SMTP/off-site verification) and K-44 (GitHub CI) were deliberately skipped for
now. F-18 bulk SMS remains partial (provider contract + sandbox simulation only).

Hardening pass 8 completed F-18 bulk SMS campaign UI and audience filters: `SmsCampaign` +
`sms_campaigns` migration/table/factory, `SmsAudienceResolver` (parents/teachers/staff/
students; grade/section/guardian-scope/verified/status filters; tenant scoping; phone
normalization/dedupe/counters), `SmsSegmentCalculator` (GSM-7/UCS-2) with live composer
counter, `SmsCampaignService` + `SendSmsCampaignJob` (outbox `sms.campaign` rows, chunks of
50 via `sendBulk`, sandbox `sandbox_accepted`, no provider `pending_configuration`,
`dispatched` only when ≥1 message accepted else `failed`), `SmsCampaignController` + views
(composer/history/detail), `sms.campaigns` permission (granted to principal/ICT admin;
catalogue now 78 permissions). K-44: `.github/workflows/ci.yml` replaces `tests.yml` with
`tests`, `lint` and `static` jobs; YAML parsed and commands validated locally. New
`SmsCampaignTest` (10/184); suite is **132 tests / 2091 assertions** across 31 classes; 282
routes (233 web + 47 API + 2 callbacks); 15 migrations (12 app + 3 framework). K-43 remains
deferred; K-44 awaits a GitHub remote. Pass 8 counts were later superseded by pass 9 below.

Hardening pass 9 completed F-18 campaign scheduling and per-school opt-in/rate controls:
migration `2026_12_16_181638_add_scheduling_to_sms_campaigns_table` (`scheduled_at`,
`failure_reason`), `scheduled` campaign status with early dispatch and cancellation,
`SmsDispatchScheduledCommand` (`sms:dispatch-scheduled`, every minute with
`withoutOverlapping()`; defers disabled/daily-limit blockers, fails permanent blockers with
an audited `failure_reason`), `SmsCampaignLimits` per-school `sms_campaigns_enabled`,
`sms_campaign_max_recipients` (default 2000) and `sms_campaign_daily_limit` (default 5000)
enforced at create/schedule/draft-dispatch and exposed in preview JSON/composer, Settings
school controls (`settings.manage`). New `SmsCampaignTest` coverage is 16/316; suite was
**138 tests / 2223 assertions** across 31 classes; 282 routes (233 web + 47 API + 2
callbacks); 16 migrations (13 app + 3 framework).

Hardening pass 10 closed K-53 and K-50:
- Portal web online payment initiation: `portal.student.invoices.initiate` and
  `portal.parent.invoices.initiate` (`PortalOnlinePaymentRequest`, ownership/paid/balance
  guards, pending-only via `PaymentService::initiateOnlinePayment()`, audit
  `finance.payment_initiated`); `portal/invoice.blade.php` shows gateway state/mode or the
  honest unconfigured reason and a live/sandbox-labelled initiation form plus external
  redirect link; tested in `PaymentSandboxWebhookTest` (12 tests / 218 assertions).
- Staff attendance lock/correction workflow: migration
  `2026_12_16_184235_create_staff_attendance_lock_and_corrections_tables` adds
  `staff_attendance_locks` and `staff_attendance_corrections`; `StaffAttendanceLock` and
  `StaffAttendanceCorrection` models; permissions `staff.attendance.lock`,
  `staff.attendance.correct` and `staff.attendance.approve` (catalogue now 81; principal
  lock/approve, hr lock/correct, school_admin wildcard); `POST /staff/attendance/lock`
  (requires marked rows, 422 duplicate/empty, audit), 423 on direct save of locked dates,
  correction requests restricted to locked dates with no-op/duplicate guards, review
  approve/reject with transactional apply and audit, cross-school 404; staff correction list
  and register UI; approved leave skips locked dates and reports the skipped count; tested in
  `StaffAttendanceAndLeaveTest` (6 tests / 138 assertions).
Suite is **142 tests / 2319 assertions** across 31 classes; **288 routes** (239 web + 47 API
+ 2 callbacks); **17 migrations** (14 app + 3 framework); 86 local tables. K-43 remains
deferred; K-44 awaits a GitHub remote; only live provider delivery (K-01) remains in F-18.

Hardening pass 11 closed K-09 and K-13 (administration surfaces):
- Platform settings: `Platform\SettingsController` at `/platform/settings`
  (`platform.settings.index/update`, platform group + `platform.settings.manage`) stores
  `platform_name`, `support_email`, `support_phone` and `maintenance_notice` in
  `system_settings` via `SystemSetting::put()` and the new `SystemSetting::values()`, audits
  `platform.settings_updated`; the layout uses the stored platform name in page titles and
  renders a dismissible maintenance notice banner for signed-in users when set. The
  framework `notifications` table remains unused.
- Finance payment instructions: `Finance\SettingsController` at `/finance/settings`
  (`finance.settings.index/update`, `finance.configure`) stores per-school
  `payment_instructions` and `payment_contact` in the school `settings` JSON, audits
  `finance.settings_updated`, and portal invoice pages show the instructions/contact card
  above the payment forms; `finance_officer` granted `finance.configure`.
- Message oversight: `GET /messages/oversight` (`messages.oversight`, registered before
  `{thread}`) lists all school-scoped conversations with creator, participants, message
  count and latest message, with subject/body/creator search; moderators can open
  non-participant threads; `principal` granted `messages.oversight`; sidebar Communication
  section added for staff with `messages.use`/`messages.oversight`.
- New `AdministrationSurfacesTest` (3 tests / 62 assertions). Suite is **145 tests / 2381
  assertions** across 32 classes; **293 routes** (244 web + 47 API + 2 callbacks);
  permissions remain **81**; no migration. K-43 remains deferred; K-44 awaits a GitHub
  remote.

Hardening pass 12 implemented F-26 and closed K-09 (in-app notification inbox):
- Framework `notifications` database table now used via `NotificationService` and
  `App\Notifications\{AbsenceRecorded,AnnouncementPublished,PaymentVerified,PaymentRejected}Notification`:
  absence register saves notify active linked same-school student/guardian users (respecting
  the school absence-alert switch, deduped per session/student/recipient); published
  announcements notify active same-school users by audience (author excluded, only create or
  draft→published, no edit duplicates); payment verify/reject notifies linked active portal
  accounts after commit (pending payments silent, deduped per payment/status).
- Inbox routes (`/notifications`, `/notifications/read-all`, `/notifications/{id}/read`,
  `/notifications/{id}/open`) for any authenticated user with ownership checks and safe
  internal links; topbar bell/unread badge, view with unread filter and read actions.
- New `NotificationInboxTest` (4 tests / 81 assertions). Suite is **149 tests / 2462
  assertions** across 33 classes; **297 routes** (248 web + 47 API + 2 callbacks);
  permissions remain **81**; no migration. K-43 remains deferred. K-44 closed: repository
  pushed to `https://github.com/astawus/astu` (`main`, SHA-256 object format);
  `.github/workflows/ci.yml` updated to `actions/checkout@v7` and `actions/cache@v5`,
  `tests/Unit/.gitkeep` tracked, and GitHub Actions run `49970976489` passed all three jobs
  (`tests` 149/2462, `lint`, `static`). F-26 is now in-app only (no external delivery
  claim); live SMS/payment/SMTP integration remains blocked on credentials.

Hardening pass 13 implemented F-28 (student CSV import wizard):
- `StudentImportController` + `StudentImportService` add a `students.import`-guarded wizard:
  `GET /students/import` upload with academic-year selector and template download
  (`students.import.template`), `POST /students/import/analyze` (private per-school/per-user
  token storage, BOM stripping, header alias auto-mapping), column-mapping validation,
  `POST /students/import/preview` dry-run with 25-row sample and section capacity checks,
  `POST /students/import/confirm` (requires preview, re-checks capacity, imports only valid
  rows transactionally, links guardians unverified, audits `student.imported`, deletes temp
  state) and `GET /students/import/{token}/errors` CSV error report.
- Legacy `POST /students/import` now delegates to the same service with auto-mapping and the
  same validation; students index links to the wizard instead of the old modal.
- New `StudentImportWizardTest` (4 tests / 91 assertions). Suite is **153 tests / 2553
  assertions** across 34 classes; **303 routes** (254 web + 47 API + 2 callbacks); permissions
  remain **81**; no migration. K-43 remains deferred; live SMS/payment/SMTP integration remains
  blocked on credentials. Pushed to `astawus/astu` (`main`, commit `c79c672`); GitHub Actions
  CI run `49973652067` passed all three jobs (`tests` 153/2553, `lint`, `static`).

Hardening pass 14 implemented F-29 (timetable substitutions and exam invigilation rosters):
- `TimetableSubstitution` + `timetable_substitutions` (unique school/session/date) and
  `TimetableSubstitutionController` with `timetable.substitutions.index` (`timetable.view`),
  plus `store`, `assign` and `destroy` under the new `timetable.substitutions` permission.
  Requests require a session with a regular teacher, a date inside the session's academic
  year on its weekday, and reject duplicates. Substitutes must be active same-school
  teachers other than the absent teacher and must be free of overlapping regular timetable
  sessions and same-date substitutions; `store` can create pending or assigned records,
  `assign` replaces the substitute, cross-school access returns 404, and audits are
  `timetable.substitution.created/assigned/deleted`.
- `ExamInvigilation` + `exam_invigilations` (unique exam/teacher) and
  `ExamInvigilationController` with `exams.invigilation.index` (`exams.view`),
  `exams.invigilation.store` and `exams.invigilation.destroy` (new `exams.invigilation`
  permission). Assigns active same-school teachers with role
  `lead_invigilator|invigilator|reliever`, optional same-school classroom and notes; rejects
  duplicate teachers per exam and a second lead invigilator; warns (non-blocking) when a
  teacher has another same-date exam; removes with wrong-exam/cross-school 404 and audits
  `exam.invigilation_assigned/removed`.
- New permissions `timetable.substitutions` (granted `academic_director`) and
  `exams.invigilation` (granted `academic_director`, `exam_officer`; `school_admin` via
  wildcard); catalogue **81 -> 83**, roles remain 17. Views added at
  `timetable/substitutions.blade.php` and `exams/invigilation.blade.php` with links from the
  timetable index, exam detail page and sidebar; 7 new web routes.
- New `TimetableSubstitutionsAndInvigilationTest` (2 tests / 137 assertions). Suite is
  **155 tests / 2690 assertions** across 35 classes; **310 routes** (261 web + 47 API + 2
  callbacks); 19 migrations (16 app + 3 framework); 88 tables; 73 models; 27 factories.
  K-43 remains deferred; live SMS/payment/SMTP integration remains blocked on credentials.
  Pushed to `astawus/astu` (`main`, commit `975a775`); GitHub Actions CI run `50114487091`
  passed all three jobs (`tests` 155/2690, `lint`, `static`).

Hardening pass 15 implemented F-30 (physical library catalogue, barcode/QR labels, lending and fines):
- `LibraryTitle`, `LibraryCopy` and `LibraryLoan` models with `library_titles`,
  `library_copies` (`barcode` unique per school, statuses `available|on_loan|lost|damaged|
  withdrawn`, shelf location) and `library_loans` (borrower, issuer/returner, dates, status,
  fine amount, fine invoice link) tables and factories.
- `Library\CatalogueController`: `GET /library` (`library.catalogue.index`, `lms.view`)
  browse/search/filter with availability counts and the student's own loans;
  `GET /library/manage` (`library.catalogue.manage`) staff workspace with title/copy CRUD,
  uppercase validated/unique or auto-generated `LIB-{SCHOOLCODE}-00001` barcodes, deletion
  guards for copies with loan history and titles with copies, cross-school 404s and audits;
  `GET /library/copies/{copy}/label` prints labels using dependency-free pure-PHP Code 128B
  barcode and QR SVG (`IEMS:CP:{copyId}`).
- `Library\CirculationController` + `LibraryService` behind `library.loans.manage`:
  `GET /library/circulation` shows active loans with overdue days/fine preview;
  `POST /library/circulation/issue` resolves barcode or QR payload, requires an active
  same-school student and available copy, enforces one active loan per title per student,
  locks the copy transactionally and audits `library.loan_issued`;
  `POST /library/loans/{loan}/return` restores the copy, rejects repeated returns, computes
  `fine_per_day * days_late` and creates an unpaid `library_fine` invoice (`LIB-` prefix via
  `FinanceService::nextInvoiceNumber`) that remains pending manual finance verification;
  audits `library.loan_returned` and `library.fine_invoiced`.
- `Finance\InvoiceController` accepts/filters `library_fine` alongside `school_fees`, `lms`
  and `other`; invoice screens show the Library fine badge and note. Sidebar Learning section
  adds Library catalogue and Circulation links.
- New permissions `library.catalogue.manage` and `library.loans.manage` (granted to
  `librarian`; `school_admin` via wildcard), catalogue **83 -> 85**, roles remain 17; 10 new
  web routes. New `LibraryCatalogueAndLendingTest` (3 tests / 169 assertions). Suite is
  **158 tests / 2859 assertions** across 36 classes; **320 routes** (271 web + 47 API + 2
  callbacks); 20 migrations (17 app + 3 framework); 91 tables; 76 models; 30 factories.
  K-43 remains deferred; live SMS/payment/SMTP integration remains blocked on credentials.
  Pushed to `astawus/astu` (`main`, commit `9ec5406`); GitHub Actions CI run `50137574478`
  passed all three jobs (`tests` 158/2859, `lint`, `static`).

Hardening pass 16 implemented F-34 (two-factor authentication for privileged roles):
- `App\Support\Totp` (dependency-free RFC 6238 SHA-1, 6 digits, 30 s, ±1 step, base32 and
  provisioning URI) and `TwoFactorService` (encrypted secret/recovery codes, 8
  bcrypt-hashed single-use recovery codes, replay protection via
  `two_factor_last_timestep`); migration `2026_12_17_194719_add_two_factor_columns_to_users_table`
  adds encrypted `two_factor_secret`/`two_factor_recovery_codes` (hidden),
  `two_factor_confirmed_at` and `two_factor_last_timestep` to `users`.
- `User::PRIVILEGED_ROLE_SLUGS` and platform-scoped roles require 2FA;
  `EnsureTwoFactorEnrollment` redirects privileged sessions without confirmed 2FA to
  `GET /profile/two-factor` (exempting profile password/2FA and logout).
- Web login with enabled 2FA uses the throttled `GET/POST /two-factor/challenge` step
  before session login/`auth.login`/`last_login_at`; profile routes
  `GET /profile/two-factor`, `POST /profile/two-factor/setup|confirm`,
  `DELETE /profile/two-factor` require the current password and privileged accounts cannot
  disable 2FA; recovery codes are flashed once after confirmation.
- Admin reset `POST /users/{user}/reset-two-factor` (`users.manage`) enforces tenant scope,
  refuses self-reset, allows only platform admins to reset platform admins and audits
  `user.two_factor_reset`; users index shows a 2FA badge and Reset 2FA action.
- API login (`POST /api/v1/auth/login`) refuses privileged accounts without 2FA (403),
  requires `two_factor_code` for enabled accounts, throttles failed verification at 5
  attempts/60 s per user+IP (`api-two-factor:`) with 422 validation errors, and
  `UserResource` adds `two_factor_enabled`/`two_factor_enrollment_required`.
- Permissions/roles unchanged (85/17); 7 new web routes. New `TwoFactorAuthenticationTest`
  (14 tests / 261 assertions); updated `ApiV1Test` (13/150). Suite is **172 tests / 3121
  assertions** across 37 classes; **327 routes** (278 web + 47 API + 2 callbacks); 21
  migrations (18 app + 3 framework); 91 tables; 76 models; 30 factories. K-43 remains
  deferred; live SMS/payment/SMTP integration remains blocked on credentials. Limitations
  recorded as K-56 (web-only enrolment, no WebAuthn/push, no recovery-code regeneration
  screen; pass 28 later added API-token revocation on own 2FA disable and full
  session/token/remember revocation on admin resets and suspension). Pushed to `astawus/astu` (`main`, commit
  `c75dfbf`); GitHub Actions CI run `50222004195` passed all three jobs (`tests` 172/3121,
  `lint`, `static`).

Hardening pass 17 implemented F-36 (audit log export and retention):
- `AuditLogController::export` (`GET /audit/export`, route `audit.export`, permission
  `audit.export`, `throttle:exports` 10/min) streams a filtered UTF-8 CSV of audit rows using
  the same `action`, `user_id`, `from`, `to` and `q` filters as `/audit`; tenant users see only
  their school, platform administrators export all schools, and
  the snapshot is bounded before the `audit.exported` audit row. Text cells beginning with
  `=`, `+`, `-`, `@`, tab or CR are prefixed with `'` to neutralise spreadsheet formula
  injection. The audit screen adds an Export CSV button preserving filters and a retention
  note.
- `config/audit.php` defines `retention_days` (`AUDIT_RETENTION_DAYS`, default 365, minimum
  30) and `AuditPruneCommand` (`audit:prune`, scheduled daily at 02:15 in
  `routes/console.php`) supports `--dry-run`, `--days=` and `--force`, refuses windows below
  the minimum without `--force`, deletes in 1,000-row chunks and records
  `system.audit_pruned` with cutoff, retention days and deleted count.
- New permission `audit.export` granted to `multi_school_admin`, `principal` and `ict_admin`
  (plus `super_admin`/`school_admin` wildcards), catalogue **85 -> 86**, roles remain 17; 1 new
  web route (total 328: 279 web + 47 API v1 + 2 callbacks); 21 migrations and 91 tables
  unchanged. New `AuditLogExportAndRetentionTest` (6 tests / 61 assertions); suite is
  **178 tests / 3182 assertions** across 38 classes. Limitations recorded as K-57 (exports
  uncapped but rate-limited, formula prefixing rather than stripping, pruning depends on the
  scheduler and is recoverable only from backups). Live SMS/payment/SMTP integration remains
  blocked on credentials. Pushed to `astawus/astu` (`main`, commit `4db29cb`); GitHub Actions
  CI run `50224255588` passed all three jobs (`tests` 178/3182, `lint`, `static`).

Hardening pass 18 implemented F-38 (file upload scanning and type allow-lists):
- `config/uploads.php` defines named profiles (`student_photo`, `school_logo`,
  `library_material`, `lesson_material`, `assignment_attachment`, `assignment_submission`,
  `student_csv`) with allowed extensions, maximum sizes, disks and canonical MIME types;
  `UploadService` + `ValidUpload` enforce safe filenames (path/control characters, leading
  dots, over-long names, blocked script/executable segments), size limits, allowed extensions
  and content signatures (PDF header, image `getimagesize` + 40M-pixel cap, OLE header,
  ZIP/Office expected internal entry, readable ZIP, MP4 `ftyp`, NUL-free UTF-8 CSV/TXT), and
  store accepted files under UUID names with verified extensions and canonical MIME.
- `UploadScanner` performs chunked built-in EICAR and `<?php`/`<?=` script-tag checks and
  optionally runs a fail-closed external scanner via `UPLOAD_SCANNER_COMMAND` /
  `UPLOAD_SCANNER_TIMEOUT`; blocked scans audit `security.upload_blocked`. Wired into student
  admission/update photos, school logo, legacy CSV import, CSV wizard analyze, LMS library
  materials, lesson files, assignment attachments and student submission replacements; old
  files are deleted only after the replacement validates and stores.
- No new routes, permissions, roles or migration (328 routes: 279 web + 47 API v1 + 2
  callbacks; 86 permissions; 17 roles; 21 migrations; 91 tables unchanged). New
  `FileUploadSafetyTest` (6 tests / 87 assertions); suite is **184 tests / 3269 assertions**
  across 39 classes. Limitations recorded as K-58 (no bundled antivirus engine, archive
  entries not decompressed/scanned, legacy Office formats share the OLE signature, public
  logos remain public by design). Live SMS/payment/SMTP integration remains blocked on
  credentials. Pushed to `astawus/astu` (`main`, commit `53a80d4`); GitHub Actions CI run
  `50372023461` passed all three jobs (`tests` 184/3269, `lint`, `static`).

Hardening pass 19 implemented F-39 (Content Security Policy and browser security headers):
- `App\Http\Middleware\SecurityHeaders` is appended as global middleware and registered on
  exception responses; it generates a fresh per-request base64 nonce (shared with views and
  `@cspNonce` in `AppServiceProvider`) and sends a nonce CSP (`default-src 'self'`,
  `script-src 'self' 'nonce-...'` without `unsafe-inline`/`unsafe-eval`, `style-src 'self'
  'unsafe-inline'`, `img-src 'self' data:`, self-only fonts/connect/media/worker/manifest,
  `object-src 'none'`, `base-uri 'self'`, `form-action 'self'`, `frame-ancestors 'none'`)
  plus `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy:
  strict-origin-when-cross-origin`, `Permissions-Policy`, `Cross-Origin-Opener-Policy:
  same-origin`, `X-Permitted-Cross-Domain-Policies: none` and HTTPS-only HSTS
  (`max-age=31536000; includeSubDomains`).
- All inline Blade event handlers (confirmation prompts, auto-submit selects, print buttons,
  mark-all attendance, sidebar toggle, refund-payment form action, public verify redirect)
  were moved from inline `on*` attributes to `data-*` attributes handled by new external
  `public/assets/app.js`, loaded by the app/auth/public/error layouts. Remaining inline
  scripts carry `nonce="@cspNonce"` and the standalone `markAll` script was removed.
- No new routes, permissions, roles or migration (328 routes: 279 web + 47 API v1 + 2
  callbacks; 86 permissions; 17 roles; 21 migrations; 91 tables unchanged). New
  `SecurityHeadersTest` (5 tests / 87 assertions); suite is **189 tests / 3356 assertions**
  across 40 classes. Limitations recorded as K-59 (style-src allows inline styles, no CSP
  report endpoint, HTTPS-dependent HSTS, JS-enhanced confirmation/print/auto-submit
  controls). Live SMS/payment/SMTP integration remains blocked on credentials. Pushed to
  `astawus/astu` (`main`, commit `e628589`); GitHub Actions CI run `50386256365` passed all
  three jobs (`tests` 189/3356, `lint`, `static`).

Post-pass 19 dashboard routing fix (2026-12-19): local XAMPP raised
`RouteNotFoundException: Route [dashboard.platform] not defined` after login. `User::dashboardRoute()`
was returning undefined `dashboard.*` route names; it now returns `platform.dashboard`,
`school.dashboard`, `teacher.dashboard`, `student.dashboard`, `parent.dashboard`. New
`DashboardRoutingTest` (5 tests / 55 assertions) verifies redirects and target rendering
for every role family; suite is **194 tests / 3411 assertions** across 41 classes. No new
routes, permissions, roles or migration. Pushed to `astawus/astu` (`main`, commit `816adb1`);
GitHub Actions CI run `50389841652` passed all three jobs (`tests` 194/3411, `lint`,
`static`).

Hardening pass 20 (2026-12-19) implemented F-40 (encrypted database backups at rest):
`db:backup` now encrypts MySQL/MariaDB `.sql` and SQLite dumps by default into
`.sql.enc`/`.sqlite.enc` via `BackupFileService` (`IEMSENC1` AES-256-CBC, random 16-byte IV,
streamed 1 MiB chunks, key from `BACKUP_ENCRYPTION_KEY`/`APP_KEY`) with `.sha256` sidecars;
`--no-encrypt`/`BACKUP_DB_ENCRYPT=false` writes plain dumps. Temporary plaintext dumps are
deleted on success/failure, partial outputs are cleaned up and a missing key fails before any
artifact/audit row. New `backup:decrypt FILE --output=FILE [--force]` performs audited
recovery decryption with an overwrite guard; `backup:verify` decrypt-verifies
`.sql.enc`/`.sqlite.enc` (SQLite header check); the Backups screen shows database encryption
state and lists encrypted dumps. No new routes, permissions, roles, migration or tables (328
routes, 86 permissions, 17 roles, 21 migrations, 91 tables unchanged). `DatabaseBackupTest`
8/93, `FilesBackupTest` 3/69; suite **198 tests / 3492 assertions** across 41 classes.
Limitations recorded as K-60 (unauthenticated AES-256-CBC/sidecar trust, key loss, manual
restore, database off-site still K-43). Local MariaDB encryption/decrypt drill passed.
Pushed to `astawus/astu` (`main`, commit `a653a02`); GitHub Actions CI run `50440431297`
passed all three jobs (`tests` 198/3492, `lint`, `static`).

Hardening pass 21 (2026-12-19) replaced unauthenticated AES-256-CBC backup encryption with
`IEMSENC2` authenticated AES-256-GCM frames: `BackupFileService` writes `IEMSENC2` magic +
random 12-byte base nonce followed by up to 1 MiB frames (4-byte length, final flag,
ciphertext, 16-byte GCM tag; per-frame nonce and AAD covering magic/base nonce/index/final
flag/length), streamed encryption/decryption, empty-file final frame. New database and files
backups always use `IEMSENC2`; legacy `IEMSENC1` one-shot/chunked archives remain readable
for `backup:verify`/`backup:decrypt`/`withZip`. Tampering, reordering, truncation, trailing
data and wrong keys fail authentication with no partial output. No routes, permissions, roles,
migrations or tables changed (328 routes, 86 permissions, 17 roles, 21 migrations, 91 tables).
`DatabaseBackupTest` 9/102, `FilesBackupTest` 3/69; suite **199 tests / 3501 assertions**
across 41 classes. K-60 narrowed to legacy read-only archive integrity, key loss, manual
restore and database off-site coverage (K-43). `config/backup.php` and `.env.example` updated.
Pushed to `astawus/astu` (`main`, commit `8865489`); GitHub Actions CI run `50441764310`
passed all three jobs (`tests` 199/3501, `lint`, `static`).

Hardening pass 22 (2026-12-19) narrowed K-59 by removing inline styles from CSP-covered
views and setting `style-src 'self'`: inline `style` attributes and `<style>` blocks across
Blade views were replaced by `iems-*` utility classes and page rules in
`public/assets/app.css` (public hero/school/label/certificate print rules; app layout
`@stack('styles')` removed), and four dynamic progress bars now use quantized 5% width
classes (`iems-w-pct-0` … `iems-w-pct-100`) with `role="progressbar"`/`aria-valuenow`.
Email and dompdf-only PDF templates keep inline styles because they are not CSP-governed
HTML. `SecurityHeadersTest` expanded to 7 tests / 329 assertions (assert `style-src 'self'`
without `unsafe-inline`, rendered app/public pages free of inline styles, static scan of
CSP-covered Blade views); suite **201 tests / 3743 assertions** across 41 classes; no routes,
permissions, roles, migrations or tables changed (328 routes, 86 permissions, 17 roles, 21
migrations, 91 tables). Pushed to `astawus/astu` (`main`, commit `5744c0e`); GitHub Actions
CI run `50444043883` passed all three jobs (`tests` 201/3743, `lint`, `static`).

Hardening pass 23 (2026-12-19) hardened accessibility and keyboard navigation (F-46
baseline): skip links + focusable `<main id="main-content" tabindex="-1">` in all 7 HTML
layouts, labelled sidebar/public nav landmarks, `aria-current="page"` on 46 sidebar links,
descriptive account/notification/toggle labels, mobile sidebar `aria-controls`/
`aria-expanded` synced by `app.js` with Escape-close and focus return, decorative icons
`aria-hidden` across Blade views (868 static plus dynamic), `scope="col"` on 524 table
headers, accessible name on the icon-only library delete button, labelled public verify
input, live-region flash/alert roles, heading hierarchy fixes, and skip-link/focus-visible/
reduced-motion CSS in `public/assets/app.css`. New `AccessibilityTest` 7 tests / 359
assertions; suite **208 tests / 4102 assertions** across 42 classes; no routes, permissions,
roles, migrations or tables changed (328 routes, 86 permissions, 17 roles, 21 migrations, 91
tables). Remaining WCAG/contrast/inline-table-label/chart/PDF/focus-trap limits recorded as
K-61. Pushed to `astawus/astu` (`main`, commit `b4a4993`); GitHub Actions CI run
`50446205929` passed all three jobs (`tests` 208/4102, `lint`, `static`).

Hardening pass 24 (2026-12-19) followed up accessibility (F-46, K-61 narrowed): explicit
`aria-label` names on all 87 controls in GET search/filter forms across 40 Blade views;
mobile sidebar opens as a dialog (`role="dialog"`/`aria-modal="true"`) with focus moved to
the first sidebar link, Tab/Shift+Tab focus trap and focus restoration on Escape/toggle/
overlay close; analytics `monthChart` and attendance `attendanceChart` canvases expose
`role="img"`, descriptive labels and `aria-describedby` data tables (`monthChartData` in a
"View chart data" `<details>`, `dailyBreakdown`); `AccessibilityTest` expanded to 10 tests /
503 assertions; suite **211 tests / 4246 assertions** across 42 classes; no routes,
permissions, roles, migrations or tables changed (328 routes, 86 permissions, 17 roles, 21
migrations, 91 tables). Remaining K-61 limits: no full WCAG contrast/manual screen-reader
audit, inline row edit/action controls outside GET forms rely on table context, PDFs not
audited. Pushed to `astawus/astu` (`main`, commit `18ee075`); GitHub Actions CI run
`50502133691` passed all three jobs (`tests` 211/4246, `lint`, `static`).

Hardening pass 25 (2026-12-19) added accessibility labels to non-GET forms (F-46, K-61
narrowed): explicit `aria-label` names on 439 previously unlabelled non-GET form controls
across 45 Blade views (407 derived from nearest visible `<label>` context and 32 inline
row/modal/dynamic controls given contextual labels), covering create/edit forms, modals,
approval/feedback forms and inline table row actions; every non-GET control now has a
programmatic label via `aria-label`/`aria-labelledby`, associated `<label for>` or wrapping
label (one pre-existing attendance status radio labelled through `<label for>`);
`AccessibilityTest` expanded to 12 tests / 1346 assertions with a quote/parenthesis-aware
Blade tag scanner static scan of every non-GET form control (excluding
hidden/submit/button/reset/image) and rendered non-GET form label checks on 11 index/create
screens (settings, academic, students create, staff, teachers create, users, exams create,
announcements, indicators, finance fees, LMS courses create); suite **213 tests / 5089
assertions** across 42 classes; no routes, permissions, roles, migrations or tables changed
(328 routes, 86 permissions, 17 roles, 21 migrations, 91 tables). Remaining K-61 limits: no
full WCAG contrast/manual screen-reader audit, PDFs not audited. Pushed to `astawus/astu`
(`main`, commit `516507f`); GitHub Actions CI run `50504858075` passed all three jobs (`tests`
213/5089, `lint`, `static`).

Hardening pass 26 (2026-12-19) hardened query efficiency and report exports (F-44 partial):
`ResultService` adds `averagesForStudents()` and `attendanceRatesForStudents()` grouped SQL
aggregates (year/term filters and `TenantContext` exam/session scoping); analytics risk
scoring and promotion review/bulk approval use the batched aggregates, eager-load sections
and preload existing promotion records/grade-level map; `Student::primaryGuardian()` reuses
eager-loaded guardians; all four school CSV report exports stream in 500-row
`lazy`/`lazyByIdDesc` chunks with eager-loaded relations. New `QueryEfficiencyTest` (4 tests
/ 25 assertions) asserts steady-state query counts stay constant as enrolments/students
grow; `ExamResultsTest` expanded to 4/41 (batch parity/tenant scoping) and `PromotionTest` to
4/28 (bulk approval). Suite **220 tests / 5139 assertions** across 43 classes; no routes,
permissions, roles, migrations or tables changed (328 routes, 86 permissions, 17 roles, 21
migrations, 91 tables). Pushed to `astawus/astu` (`main`, commit `eaae8c4`); GitHub Actions
CI run `50514210327` passed all three jobs (`tests` 220/5139, `lint`, `static`).

Hardening pass 27 (2026-12-19) added composite query-path indexes (F-44 partial):
migration `2026_12_19_184145_add_query_path_indexes.php` adds nine composite B-tree indexes
on `student_enrollments`, `exams`, `exam_marks`, `attendance_records`, `invoices`, `payments`
and `audit_logs` (enrolment/exam/result, attendance, invoice, payment and audit filters). On
MariaDB it removes redundant single-column FK-leading indexes on `exam_marks.student_id` and
`attendance_records.student_id` once composites exist, and rollback recreates a supporting
FK-leading index before dropping a composite (local migrate/rollback/re-apply verified). New
`QueryIndexCoverageTest` (1 test / 18 assertions) asserts index names and column order. Suite
**221 tests / 5157 assertions** across 44 classes; no routes, permissions, roles, views or
tables changed (328 routes, 86 permissions, 17 roles, 22 migrations: 19 application + 3
framework, 91 tables). Pushed to `astawus/astu` (`main`, commit `465c687`); GitHub Actions CI
run `50525991296` passed all three jobs (`tests` 221/5157, `lint`, `static`).

Hardening pass 28 (2026-12-19) added credential/session lifecycle revocation:
`CredentialRevocationService::revokeAll()` transactionally deletes stored database sessions
(optionally keeping the current id), revokes Sanctum API tokens and rotates `remember_token`.
Admin password resets, admin 2FA resets, suspension via the status toggle and a status
transition to `suspended` through user update revoke the target's sessions/tokens
(self-suspension via update is refused with 422), and audits record revoked counts.
Profile password changes regenerate the current session and revoke other sessions/tokens;
disabling own non-privileged 2FA revokes API tokens while keeping browser sessions;
`EnsurePasswordIsCurrent` permits logout while a password change is pending. New
`CredentialRevocationTest` (9 tests / 67 assertions). Suite **230 tests / 5224 assertions**
across 45 classes; no routes, permissions, roles, migrations, tables or views changed
(328 routes, 86 permissions, 17 roles, 22 migrations: 19 application + 3 framework, 91
tables). K-56 updated. Pushed to `astawus/astu` (`main`, commit `2e67039`); GitHub Actions
CI run `50528731122` passed all three jobs (`tests` 230/5224, `lint`, `static`).

Hardening pass 29 (2026-12-20) added self-service two-factor recovery-code regeneration
(K-56 narrowed): `TwoFactorService::regenerateRecoveryCodes()` replaces the 8 bcrypt-hashed
recovery codes while preserving the TOTP secret and returns the new plaintext set once.
`POST /profile/two-factor/recovery-codes` (`profile.two-factor.recovery-codes`, authenticated
profile) requires `current_password` plus a valid TOTP or remaining recovery code through
`TwoFactorService::verify()`, refuses accounts without enabled 2FA, throttles failed codes
at 5 attempts/60 s per user+IP (`two-factor-regenerate:`), flashes the new codes once and
audits `auth.two_factor_recovery_codes_regenerated` /
`auth.two_factor_recovery_codes_regenerate_failed`; old codes stop working immediately.
`/profile/two-factor` shows the form for enabled accounts including privileged accounts
(disabling remains blocked for privileged roles). `TwoFactorAuthenticationTest` expanded
from 14/261 to 19 tests / 326 assertions. Suite **235 tests / 5291 assertions** across 45
classes; 1 new web route (329 routes: 280 web + 47 API v1 + 2 callbacks); no permissions,
roles, migrations, tables or dependencies changed (86 permissions, 17 roles, 22 migrations:
19 application + 3 framework, 91 tables). K-56 narrowed to WebAuthn/push factors and
optional 2FA for non-privileged users. Pushed to `astawus/astu` (`main`, commit
`b17801a`); GitHub Actions CI run `50597947869` passed all three jobs (`tests`
235/5291, `lint`, `static`).

Hardening pass 30 (2026-12-20) added audit CSV export row caps and cursor paging (K-57
partial): `config('audit.export_max_rows')` from `AUDIT_EXPORT_MAX_ROWS` (default 10000,
floor 1); `GET /audit/export` validates optional `limit` (`1..cap`) and `after_id` (>=0),
fixes the snapshot upper bound before writing `audit.exported`, streams rows ordered by id
up to `limit`, returns `X-IEMS-Export-Limit`/`X-IEMS-Export-Truncated`/`X-IEMS-Export-Next-After-Id`
headers and records `limit`/`after_id`/`truncated`/`next_after_id` in the audit row; the
audit screen note displays the configured cap. `AuditLogExportAndRetentionTest` expanded
from 6/61 to 8 tests / 117 assertions. Suite **237 tests / 5347 assertions** across 45
classes; no routes, permissions, roles, migrations, tables or dependencies changed (329
routes: 280 web + 47 API v1 + 2 callbacks; 86 permissions, 17 roles, 22 migrations: 19
application + 3 framework, 91 tables). K-57 narrowed to prefix-based formula neutralisation,
scheduler-dependent destructive pruning and backup-dependent recovery. Pushed to
`astawus/astu` (`main`, commit `e6ec4bb`); GitHub Actions CI run `50599589835`
passed all three jobs (`tests` 237/5347, `lint`, `static`).

Hardening pass 31 (2026-12-20) added ZIP/Office archive entry scanning (K-58 narrowed):
`UploadScanner` detects ZIP/Office Open XML magic bytes, opens archives fail-closed, enforces
`uploads.limits.max_archive_entries` (default 1000) and `max_archive_uncompressed_kb`
(default 102400) against declared and streamed sizes, rejects encrypted entries, nested
archives, unsafe entry paths and blocked script/executable entry extensions/segments, and
streams each decompressed entry in 64 KB chunks for EICAR/script-tag detection; blocked
scans audit `security.upload_blocked` with the specific reason and optional external
scanning still runs afterwards. `FileUploadSafetyTest` expanded from 6/87 to 8 tests / 121
assertions (including deflated compressed entries). Suite **239 tests / 5381 assertions**
across 45 classes; no routes, permissions, roles, migrations, tables, views or dependencies
changed (329 routes: 280 web + 47 API v1 + 2 callbacks; 86 permissions, 17 roles, 22
migrations: 19 application + 3 framework, 91 tables). K-58 narrowed to no bundled antivirus
engine, heuristic/signature detection, legacy OLE-sharing formats, public logos and optional
external scanning. Pushed to `astawus/astu` (`main`, feature commit `0692b35`,
compressed-entry test commit `8538545`); GitHub Actions CI run `50601597981` passed all
three jobs (`tests` 239/5381, `lint`, `static`).

Hardening pass 32 (2026-12-20) added CSP violation report collection (K-59 narrowed):
`SecurityHeaders` emits `report-uri`/`report-to` and `Reporting-Endpoints`, and the
unauthenticated `POST /security/csp-report` endpoint (outside web/API middleware, no
session/CSRF/tenant context, throttled at 60 reports/min/IP) accepts legacy
`application/csp-report` objects and `application/reports+json` batches, ignores non-CSP
report types, rejects unsupported/malformed/oversized/excessive bodies, sanitises and caps
whitelisted fields, logs `csp.violation` to the daily `csp` channel with no DB/audit writes
and returns 204 (settings in `config/security.php`). `SecurityHeadersTest` expanded from
7/329 to 11 tests / 396 assertions. Suite **243 tests / 5448 assertions** across 45 classes;
1 new route (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report); no permissions,
roles, migrations, tables, views or dependencies changed (86 permissions, 17 roles, 22
migrations: 19 application + 3 framework, 91 tables). K-59 narrowed to no report-only
rollout, HTTPS-dependent HSTS and CSP not replacing output escaping. Pushed to `astawus/astu`
(`main`, commit `cad488c`); GitHub Actions CI run `50603673797` passed all three jobs
(`tests` 243/5448, `lint`, `static`).

Hardening pass 33 (2026-12-20) extended optional off-site upload (`BACKUP_OFFSITE_DISK`) to
`db:backup` through a shared `BackupOffsiteUploader` (`App\Services\Backup\BackupOffsiteUploader`):
`db:backup` accepts `--no-offsite` and uploads the encrypted/plain dump and `.sha256` sidecar
under `BACKUP_OFFSITE_DATABASE_PATH` (default `backups/database`) after local
creation/pruning/audit, auditing `system.backup_uploaded` on success and
`system.backup_offsite_failed` on failure while keeping the local backup; `backup:files`
uses the same uploader under `BACKUP_OFFSITE_PATH`. `DatabaseBackupTest` expanded from 9/102
to 12 tests / 133 assertions; `FilesBackupTest` 3/69. Suite **246 tests / 5479 assertions**
across 45 classes; no routes, permissions, roles, migrations, tables, views or dependencies
changed (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report; 86 permissions, 17
roles, 22 migrations: 19 application + 3 framework, 91 tables). K-60 narrowed to legacy
`IEMSENC1` authentication, key loss, manual restore and an unverified real remote bucket
(K-43). Pushed to `astawus/astu` (`main`, commit `45e8445`); GitHub Actions CI run
`50648276792` passed all three jobs (`tests` 246/5479, `lint`, `static`).

Hardening pass 34 (2026-12-20) added CSP report-only rollout and trusted-proxy HTTPS
detection (K-59 narrowed): `config/security.php` reads `CSP_REPORT_ONLY` (default false)
into `csp.report_only`, `SecurityHeaders` clears any prior CSP header and emits
`Content-Security-Policy-Report-Only` with the full policy/nonce/reporting directives when
enabled (otherwise `Content-Security-Policy`), including exception responses, while still
sending `Reporting-Endpoints`; new `config/trustedproxy.php` reads `TRUSTED_PROXIES`
(comma-separated proxy IPs; empty means none) for Laravel's global `TrustProxies`
middleware, so a configured proxy forwarding `X-Forwarded-Proto: https` enables HSTS while
spoofed headers from untrusted peers are ignored. `SecurityHeadersTest` expanded from
11/396 to 13 tests / 427 assertions; suite **248 tests / 5510 assertions** across 45
classes; no routes, permissions, roles, migrations, tables, views or dependencies changed
(330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report; 86 permissions, 17 roles, 22
migrations: 19 application + 3 framework, 91 tables). K-59 narrowed to correct proxy
configuration, JS progressive enhancement, output escaping and the unauthenticated
throttled log-only report collector. Pushed to `astawus/astu` (`main`, commit `f881fd9`);
GitHub Actions CI run `50650219102` passed all three jobs (`tests` 248/5510, `lint`,
`static`).

Hardening pass 35 (2026-12-20) hardened API token lifecycle: `config/sanctum.php` reads
`SANCTUM_TOKEN_EXPIRATION` (minutes, default 43200 = 30 days; 0 disables) into
`sanctum.expiration`; `Api\AuthController::login` issues tokens with the `api` ability and
explicit `expires_at` (including in the login JSON); Sanctum's `CheckAbilities` middleware
is aliased as `abilities` in `bootstrap/app.php` and applied as `abilities:api` on the
authenticated `/api/v1` group, so tokens missing `api` receive 403 and expired/revoked
tokens receive 401, while role permissions and tenant isolation remain in force; and
`sanctum:prune-expired --hours=24` runs daily at 02:30 to delete tokens expired for more
than a day. `ApiV1Test` expanded from 13/150 to 16 tests / 161 assertions; suite **251
tests / 5521 assertions** across 45 classes; no routes, permissions, roles, migrations,
tables, views or dependencies changed (330 routes: 280 web + 47 API v1 + 2 callbacks + 1
CSP report; 86 permissions, 17 roles, 22 migrations: 19 application + 3 framework, 91
tables). Pushed to `astawus/astu` (`main`, commit `3f2fbd6`); GitHub Actions CI run
`50658525786` passed all three jobs (`tests` 251/5521, `lint`, `static`).

Hardening pass 36 (2026-12-21) extended the physical library and narrowed K-55:
migration `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables.php` adds
`library_titles.max_renews` (default 2, validated 0-10) and `library_loans.renewal_count`,
`last_renewed_at`, `lost_at` and `lost_by` (nullable FK to users, null on delete).
`LibraryService::renewLoan()` renews active non-overdue loans while
`renewal_count < max_renews`, extending `due_date` from the current due date by `loan_days`
and auditing `library.loan_renewed`; `LibraryService::updateCopyStatus()` handles staff
statuses `available|lost|damaged|withdrawn` (direct `on_loan` rejected; returned required
before damaged/withdrawn) and lets an on-loan copy be marked `lost`, closing the loan as
`lost` with `lost_at`/`lost_by` and invoicing only overdue days as an unpaid `library_fine`
(no replacement fee), with lost copies restorable to `available`. New web routes
`POST /library/loans/{loan}/renew` (`library.loans.renew`, `library.loans.manage`),
`POST /library/copies/{copy}/status` (`library.copies.status`,
`library.catalogue.manage`) and `GET /library/labels` (`library.labels.pdf`,
`library.catalogue.manage`) returning a DomPDF A4 Code 128B + QR label sheet for all copies
or one `title_id` (empty/cross-school 404); `library/pdf` is excluded from the CSP style
scan and views expose renew/status controls, label-sheet links and recent lost loans.
`LibraryCatalogueAndLendingTest` expanded from 3/169 to 6 tests / 262 assertions;
`AccessibilityTest` 12/1352; `SecurityHeadersTest` 13/427. Suite **254 tests / 5618
assertions** across 45 classes; 3 new web routes (333 routes: 283 web + 47 API v1 + 2
callbacks + 1 CSP report); 1 new application migration (23 migrations: 20 application + 3
framework, 91 tables); 86 permissions; 17 roles; no dependency changes. Migration verified
on SQLite (`migrate:fresh`, `migrate:rollback --step=1`, `migrate`); local MariaDB was not
running during this pass. Pushed to `astawus/astu` (`main`, commit `f059ec4`); GitHub
Actions CI run `50712169627` passed all three jobs (`tests` 254/5618, `lint`, `static`).

Hardening pass 37 (2026-12-21) added read-only library API and portal loan listings and
narrowed K-55: `Api\LibraryController` exposes `GET /api/v1/library/titles` and
`/titles/{title}` (`lms.view`; `q`, `category`, `available_only`, pagination 15 default/max
100, copies/available counts) and `GET /api/v1/library/loans` and `/loans/{loan}`
(`library.loans.manage`; `status`, `student_id`, `overdue`, `q`, pagination 15 default/max
100) through new `LibraryTitleResource`, `LibraryCopyResource` and `LibraryLoanResource`;
loan payloads expose computed overdue days/estimated fine/renew eligibility and a read-only
linked fine invoice. `PortalController` adds `GET /api/v1/portal/student/library-loans` and
`GET /api/v1/portal/parent/children/{student}/library-loans` with ownership/linked-child
checks (`403`; cross-school `404`), validated `status` filter, pagination (20 default/max
100) and active/overdue/estimated-fine summary. `LibraryCatalogueAndLendingTest` expanded
from 6/262 to 8 tests / 438 assertions; `AccessibilityTest` 12/1352; `SecurityHeadersTest`
13/427; `ApiV1Test` 16/161. Suite **256 tests / 5794 assertions** across 45 classes; 6 new
API v1 routes (339 routes: 283 web + 53 API v1 + 2 callbacks + 1 CSP report); no migration,
table, permission, role, view or dependency changes (23 migrations: 20 application + 3
framework, 91 tables; 86 permissions; 17 roles). Pushed to `astawus/astu` (`main`, commit
`46cdf46`); GitHub Actions CI run `50715632889` passed all three jobs (`tests` 256/5794,
`lint`, `static`).

Hardening pass 38 (2026-12-21) added library replacement fees and daily overdue accrual and
narrowed K-55: migration `2026_12_21_180700_add_replacement_fee_and_daily_accrual_to_library_tables.php`
adds `library_titles.replacement_fee` (`decimal(10,2)` default 0, validated 0-100000),
`library_titles.accrue_fines_daily` (boolean default false) and
`library_loans.accrued_fine_days` (unsigned smallint default 0). `CatalogueController`
validates/saves the new title settings and views expose them; `LibraryTitleResource` adds
`replacement_fee`/`accrue_fines_daily` and `LibraryLoanResource` adds `accrued_fine_days`.
`LibraryService::syncFineInvoice()` reuses one unpaid/partial `library_fine` invoice per
loan (updating amount/description in place and recalculating from verified payments only),
adds the title's `replacement_fee` when an on-loan copy is marked lost, and records the
trigger (`copy marked lost` or `daily accrual`). New `AccrueLibraryFinesCommand`
(`library:accrue-fines [--school=<id|code>] [--dry-run]`, scheduled daily at 02:00 with
`withoutOverlapping()`) calls `LibraryService::accrueOverdueFines()` for active borrowed
overdue loans of titles with `accrue_fines_daily=true`, skips loans already accrued to the
current overdue days, writes nothing in dry-run, locks loans, updates the loan/invoice
fields and `accrued_fine_days`, audits `library.fine_accrued`, and never verifies payments.
`LibraryCatalogueAndLendingTest` expanded from 8/438 to 10 tests / 525 assertions;
`AccessibilityTest` 12/1352; `SecurityHeadersTest` 13/427; `ApiV1Test` 16/161. Suite
**258 tests / 5883 assertions** across 45 classes; **339 routes** unchanged (283 web + 53
API v1 + 2 callbacks + 1 CSP report); 1 new application migration (24 migrations: 21
application + 3 framework, 91 tables); 86 permissions; 17 roles; no dependency changes.
Migration verified on SQLite (`migrate:fresh`, `migrate:rollback --step=1`, `migrate`);
local MariaDB was not running during this pass. Pushed to `astawus/astu` (`main`, commit
`3970c8d`); GitHub Actions CI run `50868129766` passed all three jobs (`tests` 258/5883,
`lint`, `static`). Remaining K-55 limits: one mutable invoice per loan, scheduler-dependent
accrual, lowering `fine_per_day` can lower an unpaid/partial balance, no automated payment
collection/providers.

Hardening pass 39 (2026-12-21) added platform queue health monitoring and failed-job
controls (F-41/F-44/F-45 partial; K-62): new `QueueHealthService` reads `queue.default` and
`queue.failed.driver` and reports database `jobs` pending/reserved/delayed counts and oldest
waiting timestamp, plus (for `database-uuids`) failed count, latest failure time and the 50
most recent failed jobs from `failed_jobs` with only sanitised/truncated first exception
lines (raw payloads/traces never rendered); non-database queue connections and unsupported
failed-job drivers show honest warnings and `n/a` counts. New `Platform\QueueController` +
Platform > Queue health view (`platform.queue.manage`, granted to `super_admin` and
`multi_school_admin` only, sidebar link): `GET /platform/queue`,
`POST /platform/queue/{uuid}/retry` (requeues the stored payload on its own configured
connection/queue with `attempts` reset to 0 and stale expired `retryUntil` cleared; invalid
JSON, unknown/`sync` connections and push failures leave the failed row intact; a worker is
still required) and `POST /platform/queue/{uuid}/forget` (deletes only the failed record);
unknown UUIDs 404; audits `system.queue_job_retried`/`system.queue_job_forgotten`. New
`QueueMonitoringTest` 5/97; suite **263 tests / 5985 assertions** across 46 classes; 3 new
web routes (342 routes: 286 web + 53 API v1 + 2 callbacks + 1 CSP report); 87 permissions;
17 roles; no migration/table/dependency changes (24 migrations: 21 application + 3
framework, 91 tables). Pushed to `astawus/astu` (`main`, commit `419b686`); GitHub Actions
CI run `50873345536` passed all three jobs (`tests` 263/5985, `lint`, `static`).

Hardening pass 40 (2026-12-22) narrowed F-41 with analytics dashboard aggregate caching and
explicit freshness/refresh controls (K-63): new `AnalyticsSummaryService` caches M&E dashboard
aggregates per school and academic year with versioned key
`analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}` (or
`.year.none`), returns `computed_at` freshness metadata, and recomputes on cache miss; new
`config/analytics.php` reads `ANALYTICS_CACHE_TTL` (seconds, default 300; `0` disables
caching) and `.env.example` adds a commented optional entry. `AnalyticsController@index`
consumes the service; the web-only `/analytics` dashboard shows computed time, cached/live
state, a lag warning and a **Refresh now** link (`?refresh=1`, preserving
`academic_year_id`), and catches cache `get`/`put`/`forget` exceptions to fall back to live
computation with a visible notice. New `AnalyticsCachingTest` 4/37 (cache hit/refresh
recompute, TTL 0 disabling, school/year key isolation, permission denial not populating
cache); `QueryEfficiencyTest` 4/25 now requests `refresh=1` for live query-count assertions;
`AccessibilityTest` 12/1357; `SecurityHeadersTest` 13/429; `ApiV1Test` 16/161. Suite
**267 tests / 6022 assertions** across 47 classes; **342 routes** unchanged (286 web + 53
API v1 + 2 callbacks + 1 CSP report); 24 migrations (21 application + 3 framework), 91
tables, 87 permissions and 17 roles unchanged; no dependency changes. Pushed to
`astawus/astu` (`main`, commit `2fb729f`); GitHub Actions CI run `50970079785` passed all
three jobs (`tests` 267/6022, `lint`, `static`). Remaining F-41/F-44 limits: the cache is
not event-invalidated (up to `ANALYTICS_CACHE_TTL` lag unless Refresh is used),
`/api/v1/analytics/overview` and reports remain uncached, cache-store failure fallback has
no dedicated test, and real-volume tuning/queue supervision remain open (K-63).

Hardening pass 41 (2026-12-22) narrowed K-63 with event-driven analytics cache
invalidation: new `App\Services\Analytics\AnalyticsCacheInvalidator` (registered in
`AppServiceProvider::boot()`) listens to `saved`/`deleted` on the 17 analytics-relevant
models and bumps the per-school cache generation stored in
`analytics.summary.version.school.{schoolId}` (UUID via `Cache::forever` when caching is
enabled); cache keys now include the generation
(`analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`,
or `.year.none.version.{generation}`) so normal Eloquent writes recompute on the next request
while other schools keep their cached summary and old-generation entries expire by TTL;
invalidation is skipped when `ANALYTICS_CACHE_TTL=0` and cache-store failures still fall
back to live/TTL expiry. `AnalyticsCachingTest` expanded from 4/37 to 5/54
(write-triggered recomputation and cross-school isolation); suite **268 tests / 6039
assertions** across 48 classes; **342 routes** unchanged; 24 migrations (21 application + 3
framework), 91 tables, 87 permissions and 17 roles unchanged; no dependency or config/env
changes. Pushed to `astawus/astu` (`main`, commit `6c08d9e`); GitHub Actions CI run
`51000417134` passed all three jobs (`tests` 268/6039, `lint`, `static`). Remaining
F-41/F-44 limits: raw SQL/query-builder bulk writes bypass model events and can lag until
TTL/Refresh, `/api/v1/analytics/overview` and reports remain uncached, cache-store and
invalidation failure paths lack dedicated tests, and real-volume tuning/worker supervision
remain open (K-63).

Hardening pass 42 (2026-12-22) narrowed K-63 by caching `GET /api/v1/analytics/overview`
and testing analytics cache failure paths: `AnalyticsSummaryService` adds
`OVERVIEW_CACHE_VERSION = 'v1'` and `overview()` sharing `ANALYTICS_CACHE_TTL` and the
per-school generation (`analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`,
or `.year.none.version.{generation}`); `Api\AnalyticsController@overview` delegates to the
service, accepts optional `?refresh=1`, keeps existing payload keys and adds
`data.cached` (`data.generated_at` = payload `computed_at`); `AnalyticsCacheInvalidator`
adds `Course` (18 models). `AnalyticsCachingTest` expanded from 5/54 to 8 tests / 106
assertions with a shared failing-cache helper forcing cache-store
`get`/`put`/`forget`/`forever` exceptions (web live fallback with notice, ignored
invalidation write failure, API overview live fallback) plus API cache hit/refresh,
cross-write invalidation and `Course` invalidation; suite **271 tests / 6091 assertions**
across 48 classes; **342 routes** unchanged; 24 migrations (21 application + 3 framework),
91 tables, 87 permissions and 17 roles unchanged; no dependency or config/env changes.
Pushed to `astawus/astu` (`main`, commit `88ea23a`); GitHub Actions CI run `51006331792`
passed all three jobs (`tests` 271/6091, `lint`, `static`). Remaining F-41/F-44 limits:
raw SQL/query-builder bulk writes bypass Eloquent events and can lag until TTL/Refresh,
report surfaces remain uncached, and real-volume tuning/worker supervision remain open
(K-63).

Hardening pass 43 (2026-12-22) narrowed K-62 by adding scheduled read-only queue health
checks and reservation age: `QueueHealthService::summary()` now returns
`oldest_reserved_at` (minimum `reserved_at` among reserved jobs), shown in Platform >
Queue health, and new `QueueHealthCommand` (`queue:health [--json]
[--pending-minutes=15] [--failed-threshold=1] [--fail-on-warning]`) reads the summary
without running, retrying or changing any job. It warns `queue_not_monitorable`,
`pending_jobs_stale` (oldest ready pending job older than `--pending-minutes`),
`reserved_jobs_stuck` (reserved older than the connection `retry_after`),
`failed_jobs_not_monitorable` and `failed_jobs_present` (failed count at/above a positive
`--failed-threshold`), rejects negative thresholds, logs a `Log::warning` summary with
warning codes only (no payloads), renders JSON/text and exits failure only when
`--fail-on-warning` is passed with warnings present. The command is scheduled every 15
minutes with `withoutOverlapping()` in `routes/console.php`; no new env/config keys.
`QueueMonitoringTest` expanded from 5/97 to **9 tests / 138 assertions**; suite **275 tests
/ 6132 assertions** across 48 classes; **342 routes** unchanged; 24 migrations (21
application + 3 framework), 91 tables, 87 permissions and 17 roles unchanged; no dependency
changes. Pushed to `astawus/astu` (`main`, commit `f31c325`); GitHub Actions CI run
`51047911646` passed all three jobs (`tests` 275/6132, `lint`, `static`). Remaining K-62
limits: scheduler-dependent logging only (no external paging/alerting, worker
heartbeat/supervision or restart), database queue only (no Horizon/Redis/SQS dashboard),
and real-volume tuning/scaling remain F-41/F-44/F-45.

Hardening pass 44 (2026-12-22) narrowed K-63 by caching the reports index summary with
freshness and refresh controls (F-41 partial): `AnalyticsSummaryService::reportSummary()`
and `reportCacheKey()` cache index aggregates per school/academic year with key
`reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
(or `.year.none.version.{generation}`), sharing `ANALYTICS_CACHE_TTL` (default 300 s; `0`
disables) and the per-school generation bumped by `AnalyticsCacheInvalidator` on normal
Eloquent writes (18 models). `ReportController@index` consumes the summary and
`reports/index` shows computed time, cached/live/disabled/unavailable freshness, a TTL lag
warning and **Refresh now** (`?refresh=1`, preserving `academic_year_id`) only when caching
is enabled and healthy, with live fallback and "Reports cache unavailable" on cache-store
failure. CSV exports remain streaming live/uncached. `config/analytics.php` and
`.env.example` comments mention reports summary caching; no new config/env keys.
`AnalyticsCachingTest` expanded from 8/106 to **11 tests / 153 assertions**; suite **278
tests / 6179 assertions** across 48 classes; **342 routes** unchanged; 24 migrations (21
application + 3 framework), 91 tables, 87 permissions and 17 roles unchanged; no dependency
changes. Pushed to `astawus/astu` (`main`, commit `62d32b9`); GitHub Actions CI run
`51099384695` passed all three jobs (`tests` 278/6179, `lint`, `static`). Remaining K-63
limits: raw SQL/query-builder bulk writes bypass Eloquent events and can lag until
TTL/Refresh; CSV exports remain live by design; real-volume tuning remains F-41/F-44.

Hardening pass 45 (2026-12-22) narrowed K-61 by darkening low-contrast custom CSS colors and
adding automated WCAG AA contrast regression tests: `public/assets/app.css` changes
`--iems-accent` `#2f6fed` → `#2563d9` (with matching `--iems-accent-soft` rgba), `--iems-muted`
`#64748b` → `#566375`, `.nav-section` `#7f95ab` → `#8fa5ba`, `.stat-icon.green` `#178a52` →
`#117a46`, `.stat-icon.amber` `#b57312` → `#8a5708`, `.badge-soft.amber` `#a86a0c` →
`#8a5708`, and `.form-control`/`.form-select` border `#d8e0ea` → `#7f8da0`.
`AccessibilityTest` expanded from 12/1357 to **14 tests / 1500 assertions** with two tests
that parse `app.css` custom properties/rules, compute WCAG relative-luminance ratios and
assert body/muted/accent/navy text, primary button hover, form label, avatar, login brand,
sidebar text on both gradient ends, six soft badges and five stat icons meet ≥4.5:1, and
form-control borders meet ≥3:1 on white and page background. Suite **280 tests / 6322
assertions** across 48 classes; **342 routes** unchanged; 24 migrations (21 application + 3
framework), 91 tables, 87 permissions and 17 roles unchanged; no dependency, config/env or
Blade view changes. Pushed to `astawus/astu` (`main`, commit `11f369d`); GitHub Actions CI
run `51105047369` passed all three jobs (`tests` 280/6322, `lint`, `static`). Remaining K-61
limits: automated checks cover the custom palette hooks only; full manual WCAG 2.1 AA
contrast/colour-blind/screen-reader audit, PDF accessibility and Bootstrap component states
outside `app.css` remain.

Hardening pass 46 (2026-12-22) added a MariaDB CI `database` job and made the in-memory SQLite
backup test portable: `.github/workflows/ci.yml` now runs four PHP 8.3 jobs, adding
`Database (PHP 8.3 · MariaDB 10.11)` with a `mariadb:10.11` service container
(`healthcheck.sh --connect --innodb_initialized`), `pdo_mysql`/`mysqli`, `migrate:fresh --seed
--force`, `migrate:status` and the full `php artisan test --compact` suite against MariaDB
(`DB_CONNECTION=mariadb`, database/user `iems`). `DatabaseBackupTest::
test_in_memory_sqlite_database_cannot_be_backed_up()` now temporarily points
`database.default` at `sqlite` `:memory:` and restores it, so the suite is portable when the
environment targets MariaDB; the class remains 12 tests / 133 assertions. Local MariaDB
`migrate:fresh` timed out after 16 migrations on slow XAMPP DDL, then dropping the partial
`staff_attendance_locks` table and running `migrate --force` + `db:seed --force` completed all
24 migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles. Suite
**280 tests / 6322 assertions** across 48 classes unchanged; 342 routes, migrations, tables,
permissions, roles, dependencies, config/env keys and Blade views unchanged. Pushed to
`astawus/astu` (`main`, commit `050d9db`); GitHub Actions CI run `51110008801` passed all four
jobs (`tests` 280/6322 on SQLite, `database` migrations/seeders + 280/6322 on MariaDB 10.11,
`lint`, `static`).

Hardening pass 47 (2026-12-22) delivered the exam marks CSV import wizard (Phase 7 product
expansion): new `App\Services\ExamMarkImportService` (header/mapping aliases for
`student_number`, `roll_number`, `marks_obtained`, `absent`, `remarks`, dry-run validation
against active students enrolled in the exam's section, duplicate/mismatch/ambiguity/absent/
max-marks/remarks checks, local-disk state per school/user/exam with one-day pruning),
new `App\Http\Controllers\ExamMarkImportController` with 6 web routes under the existing
`exams.marks` permission (wizard form, CSV template, upload analyze via the `student_csv`
profile, dry-run preview, confirm upserting `exam_marks` on `exam_id` + `student_id` and
auditing `exam.marks_imported`, CSV error report), new
`resources/views/exams/marks-import.blade.php` three-stage wizard, and an **Import CSV** link
on `resources/views/exams/show.blade.php`; locked or published exams block changes. New
`ExamMarkImportTest` (**4 tests / 109 assertions**); full suite **284 tests / 6437
assertions** across 49 classes; 348 non-vendor routes (292 web + 53 API v1 + 2 callbacks + 1
CSP report); no migrations (24), tables (91), permissions (87), roles (17), schedules,
dependencies or config/env changes. Pushed to `astawus/astu` (`main`, commit `167d3a3`);
GitHub Actions CI run `51117215885` passed all four jobs (`tests` 284/6437 on SQLite,
`database` migrations/seeders + 284/6437 on MariaDB 10.11, `lint`, `static`).

Hardening pass 48 (2026-12-22) delivered the guardians CSV import wizard (Phase 7 product
expansion): new `App\Services\GuardianImportService` (header/mapping aliases for
`student_number`, `full_name`, `phone`, `relationship`, `alt_phone`, `email`, `address`,
`language`, `preferred_channel`, `is_primary`, `is_emergency`, dry-run validation against
active students in the school, duplicate student+phone detection, phone/email/length/boolean/
channel checks, local-disk state per school/user with one-day pruning), new
`App\Http\Controllers\GuardianImportController` with 6 web routes under the existing
`guardians.manage` permission (wizard form, CSV template, upload analyze via the
`student_csv` profile, dry-run preview, confirm linking via
`StudentAdmissionService::linkGuardian()` and auditing `guardian.imported`, CSV error
report), new `resources/views/students/guardians-import.blade.php` three-stage wizard, and an
**Import guardians** link on `resources/views/students/index.blade.php`; imported guardians
keep the first-guardian primary rule and stay unverified (`phone_verified_at` null). New
`GuardianImportWizardTest` (**4 tests / 123 assertions**); full suite **288 tests / 6566
assertions** across 50 classes; 354 non-vendor routes (298 web + 53 API v1 + 2 callbacks + 1
CSP report); no migrations (24), tables (91), permissions (87), roles (17), schedules,
dependencies or config/env changes. Pushed to `astawus/astu` (`main`, commit `d5190b8`);
GitHub Actions CI run `51122509553` passed all four jobs (`tests` 288/6566 on SQLite,
`database` migrations/seeders + 288/6566 on MariaDB 10.11, `lint`, `static`).

Hardening pass 49 (2026-12-23) delivered the custom report builder with saved definitions
and local snapshots (Phase 7 product expansion): new `report_definitions` migration/table,
`App\Models\ReportDefinition` model/factory and `App\Services\ReportBuilderService`
(school-scoped validated type-specific filters for `students`, `attendance`, `finance` and
`results`; allowed-key normalization; dry-run previews with first 25 rows plus total and no
writes; filtered streaming CSV exports in 500-row chunks; local-only snapshots under
`reports/{schoolId}/definition-{id}.csv` with honest failure state and audits, never emailed
or uploaded), new `App\Http\Controllers\ReportDefinitionController` adding 8 web routes
under `reports.view`/`reports.export`/the new `reports.custom` permission with cross-school
404s, unique-per-school names, snapshot invalidation on type/filter change, deletion cleanup
and audits, new `RunScheduledReportsCommand` (`reports:run-scheduled {--school=}
{--dry-run}`, scheduled daily 02:45) for due `daily|weekly|monthly` snapshots, new
`resources/views/reports/custom/{index,preview}.blade.php` plus a **Custom reports** link on
the reports index, and `reports.custom` in `AccessControlSeeder` granted to
`multi_school_admin`, `principal`, `academic_director`, `registrar`, `exam_officer` and
`finance_officer` (plus `super_admin`/`school_admin` wildcards). New
`CustomReportBuilderTest` (**4 tests / 228 assertions**); full suite **292 tests / 6818
assertions** across 51 classes; 362 non-vendor routes (306 web + 53 API v1 + 2 callbacks + 1
CSP report); 25 migrations (22 application + 3 framework), 92 tables, 88 permissions, 17
roles, 9 schedules; local MariaDB migration/rollback/re-apply and seeder verified;
dependencies and config/env keys unchanged. Pushed to `astawus/astu` (`main`, commit
`c33c0c1`); GitHub Actions CI run `51227228758` passed all four jobs (`tests` 292/6818 on
SQLite, `database` migrations/seeders + 292/6818 on MariaDB 10.11, `lint`, `static`).

Hardening pass 50 (2026-12-23) delivered opt-in scheduled custom report snapshot delivery by
email attachment and/or off-site disk upload: new
`2026_12_23_025535_add_delivery_settings_to_report_definitions_table.php` migration adding
per-definition delivery opt-in/state columns (`delivery_email`, `delivery_offsite`,
`last_delivery_at`, `last_delivery_status`, `last_delivery_error`); new
`App\Services\ReportDeliveryService` emailing CSV snapshots through the existing
`EmailNotifier::queueWithAttachment()`/`SendEmailJob`/`EmailManager`/`SchoolNotificationMail`
pipeline (attachment preserved across retries; unconfigured `log` mailer stays honest) and/or
uploading `{REPORT_OFFSITE_PATH}/{school_id}/definition-{id}/{filename}` plus `.sha256`
sidecar to `REPORT_OFFSITE_DISK` with failure cleanup, honest
`sent|queued|uploaded|accepted|partial|failed` state and
`report.delivery_completed`/`partial`/`failed` audits; new `config/reports.php` with optional
`REPORT_OFFSITE_DISK`/`REPORT_OFFSITE_PATH`; delivery configuration requires route access
plus `reports.export` (existing settings preserved for `reports.custom`-only updates);
`reports:run-scheduled` reports delivery state and exits failure on delivery failure while
manual snapshots remain local only. New `ReportDeliveryTest` (**3 tests / 133 assertions**);
full suite **295 tests / 6953 assertions** across 51 classes; 362 non-vendor routes unchanged
(306 web + 53 API v1 + 2 callbacks + 1 CSP report); 26 migrations (23 application + 3
framework), 92 tables, 88 permissions, 17 roles, 9 schedules; local MariaDB
migration/rollback/re-apply and seeder verified; dependencies unchanged. Pushed to
`astawus/astu` (`main`, commit `87d17e4`); GitHub Actions CI run `51234301313` passed all
four jobs (`tests` 295/6953 on SQLite, `database` migrations/seeders + 295/6953 on MariaDB
10.11, `lint`, `static`).

Hardening pass 51 (2026-12-23) delivered explicit finance adjustment ledger records without
automatic payment/invoice mutation: new `finance_adjustments` table/migration
`2026_12_23_123141_create_finance_adjustments_table.php` and `FinanceAdjustment`
model/factory (school/student cascade FKs, nullable academic_year/fee_type/invoice/refund/
scholarship FKs with unique refund/scholarship sources, unique `ADJ-` reference, source
`manual|refund|scholarship`, direction `credit|debit`, amount/currency/reason,
`recorded_by`/`recorded_at` and school+student/school+source indexes);
`FinanceAdjustmentService` recording explicit manual entries (same-school student,
direction, positive amount and reason) plus approved-refund credit-only entries (one per
refund, capped at refund amount, deriving student/year/invoice) and active-scholarship
credit-only entries (one per scholarship, fixed-discount cap when set, deriving
student/year/fee type, optional same-student invoice) in transactions without mutating
payments, receipts, refunds, scholarships or invoice balances/status;
`Finance\AdjustmentController` adding 2 web routes (`GET /finance/adjustments` under
`finance.view` with filters/stats/eligible sources, `POST /finance/adjustments` under new
`finance.adjust`, audit `finance.adjustment_recorded`) and a CSP-safe labelled view with a
clear no-mutation notice; `finance.adjust` in `AccessControlSeeder` granted to
`finance_officer` plus `school_admin`/`super_admin` wildcards. New
`FinanceAdjustmentTest` (**4 tests / 157 assertions**); full suite **299 tests / 7128
assertions** across 52 classes; 364 non-vendor routes (308 web + 53 API v1 + 2 callbacks + 1
CSP report); 27 migrations (24 application + 3 framework), 93 tables, 89 permissions, 17
roles, 9 schedules; local MariaDB migration/rollback/re-apply and seeder verified;
dependencies and config/env keys unchanged. Pushed to `astawus/astu` (`main`, commit
`b97744a`); GitHub Actions CI run `51335504811` passed all four jobs (`tests` 299/7128 on
SQLite, `database` migrations/seeders + 299/7128 on MariaDB 10.11, `lint`, `static`).

Maintenance pass 52 (2026-12-23) added local-only sample data for module exploration via
`database/seeders/AbadirSecondarySchoolSeeder.php` (production guard, not in `DatabaseSeeder`,
manual `db:seed --class=AbadirSecondarySchoolSeeder`): **Abadir Secondary School** (`ABADIR`)
with 16 users (platform admin plus school admin/registrar/finance/librarian/8 teachers/
2 students/parent at `@abadir.school.test`, local password `Abadir@Demo2026`; privileged roles
still require TOTP 2FA), 30 students, 8 teachers, 30 guardians, 8 subjects, 6 sections, 48
teacher assignments, 2 fee types, 7 fee structures, 60 invoices, 1 pending payment, 3 courses,
5 course enrollments, 1 assignment, 2 submissions, 1 quiz, 2 questions, 1 attempt, 2 exams,
2 attendance sessions/10 records, 30 timetable sessions, 3 library titles/7 copies/2 loans and
3 announcements; two local MariaDB runs confirmed idempotence with unchanged counts. Fixed
`ResultApproval::user()` (exam detail 500 with approval rows; `ExamResultsTest` 4/44) and made
analytics/reports database-cache payloads array/scalar-only with collection rehydration so
Laravel 13 `cache.serializable_classes=false` works (`AnalyticsCachingTest` 11/167). Seeded
MariaDB GET smoke checks verified student/parent/teacher/librarian pages (200), privileged 2FA
redirects and cross-role 403 denials. Full suite **299 tests / 7145 assertions** across 52
classes; 364 routes, 27 migrations, 93 tables, 89 permissions, 17 roles and 9 schedules
unchanged; code commit `cba2ed3` pushed to `astawus/astu` (`main`); GitHub Actions CI run
`51397849239` passed all four jobs (`tests` 299/7145 on SQLite, `database` migrations/seeders
+ 299/7145 on MariaDB 10.11, `lint`, `static`). Course delivery remains file/video lessons
(`lesson_material`: pdf/doc/docx/ppt/pptx/mp4/jpg/jpeg/png, max 50 MB, private disk, or external
`video_url`) with no SCORM/H5P support and exams captured metadata then marks via entry/CSV
import and the question bank with no exam-paper document upload format (both gaps were
addressed by feature pass 53 below).

Feature pass 53 (2026-12-24) delivered exam-paper uploads, Aiken multiple-choice question
import and SCORM 1.2/H5P lesson packages: new migration
`2026_12_24_040600_add_exam_paper_and_lms_packages_tables.php` adds nullable paper metadata
on `exams` and creates `lms_packages`/`lms_package_attempts` with `LmsPackage`/
`LmsPackageAttempt` models/factories and `Lesson::package()`; `ExamController` adds
section/tenant-authorised private PDF/DOC/DOCX paper upload/download/delete through the new
`exam_paper` profile (`exams/papers`, max 20 MB), safe old-file cleanup, `nosniff` streaming
and `exam.paper_uploaded`/`exam.paper_deleted` audits; `AikenExamImporter` and
`POST /exams/{exam}/questions/import` (`question_bank.manage`) parse pasted/`.txt`
(`exam_aiken`, max 1 MB) multiple-choice blocks requiring two or more options and one
`ANSWER: X`, continue numbering, cap at 500 questions, return structured per-question/line
errors and write transactionally only when error-free (audit `exam.questions_imported`).
`LmsPackageService`/`Lms\PackageController` add SCORM 1.2 `.zip` and H5P `.h5p` package
install/delete/launch/progress plus a public tokenised runtime asset route using new
`scorm_package`/`h5p_package` (`allow_active_content`) profiles; SCORM requires valid root
`imsmanifest.xml` (no DOCTYPE/ENTITY, no SCORM 2004) with an existing entry point, H5P
requires root `h5p.json` + `content/content.json` and validates transitive libraries/assets
and dependency cycles; playback is a sandboxed iframe (`sandbox="allow-scripts"`, no
same-origin) with `postMessage`, server-built `H5PIntegration` using locally vendored MIT
`h5p-standalone` 3.8.2 (self-hosted, no CDN/npm/Vite change) and a SCORM `window.API` state
shim; runtime assets require short-lived HMAC tokens bound to package/school/user with
access revalidation, and only successful runtime responses use the `package_runtime` CSP/
frame profile while normal responses remain strict. Progress is recorded only from actual
runtime payloads in attempts (validated source/statuses/score bounds), never fakes
completion, marks `LessonProgress` complete only when actually completed and audits
install/delete/launch/progress. New `ExamPaperAndAikenImportTest` (**7 tests / 166
assertions**) and `LmsPackagesTest` (**9 tests / 572 assertions**); full suite **315 tests /
7901 assertions** across 54 classes; 373 non-vendor routes (317 web + 53 API v1 + 2 callbacks
+ 1 CSP report); 28 migrations (25 application + 3 framework), 95 tables, 80 models, 35
factories, 89 permissions, 17 roles, 9 schedules; local MariaDB migration/rollback/re-apply
verified; no permission, role, schedule, env or config key changes; `vendor/bin/pint --dirty
--format agent` clean, `view:cache` compiled and cleared, JS `node --check` clean. Pushed to
`astawus/astu` (`main`, commit `42e43ee`); GitHub Actions CI run `51539318724` passed all
four jobs (`tests` 315/7901 on SQLite, `database` migrations/seeders + 315/7901 on MariaDB
10.11, `lint`, `static`).

Feature pass 54 (2026-12-24) delivered the public OpenAPI 3.1.0 contract for API v1:
`App\Services\OpenApiSpecification` builds `GET /api/v1/openapi.json` (`api.v1.openapi`,
`throttle:api`, no auth/tenant) from the registered `api.v1.*` routes and declared operation
metadata (`IEMS REST API` 1.0.0, server `/api/v1`, 14 tags): sorted paths/operations, unique
`operationId`s, path/query parameters, request bodies, `$ref` component schemas/responses,
`bearerAuth` (`http`/`bearer`) security with empty `security` for public
`openapi.json`/`health`/`auth/login`, `x-route-name`/`x-permission`/`x-tenant-scoped`
metadata, `429` on every operation, `401`/`403` on secured routes, `404` on path-parameter
routes, and a `LogicException` if an `api.v1.*` route has no metadata.
`App\Http\Controllers\Api\OpenApiController@show` serves the document with normal API
security headers/CSP. New `OpenApiSpecificationTest` (**5 tests / 1790 assertions**) covers
the endpoint/CSP headers and OpenAPI 3.1 structure, exact route/security/tenant/permission
metadata coverage, `$ref` resolution and unique operationIds/path parameters, live error
response schemas and live success payload schemas for all 54 operations. Full suite **320
tests / 9691 assertions** across 55 classes; 374 non-vendor routes (317 web + 54 API v1 + 2
callbacks + 1 CSP report); 28 migrations (25 application + 3 framework), 95 tables, 80
models, 35 factories, 89 permissions, 17 roles, 9 schedules unchanged; no new dependencies,
config/env keys, views/UI or existing payload changes; `vendor/bin/pint --dirty --format
agent` clean, `view:cache` compiled and cleared. Pushed to `astawus/astu` (`main`, commit
`dc6f0ca`); GitHub Actions CI run `51546954713` passed all four jobs (`tests` 320/9691 on
SQLite, `database` migrations/seeders + 320/9691 on MariaDB 10.11, `lint`, `static`).

Feature pass 55 (2026-12-24) delivered the zero-dependency browser API client SDK, PWA
static-shell baseline and accessibility/PDF audit fixes: `public/assets/iems-api-client.js`
(UMD/global `IemsApi` 1.0.0, all 54 OpenAPI operationIds as methods and via `operation()`,
path/query/JSON-body handling, bearer/`X-School-Id` headers, `IemsApiError`, timeouts and
login/logout token handling); static `public/manifest.webmanifest` + 192/512/maskable/
apple-touch PNG icons, accessible script-free `public/offline.html`, static-only
`public/sw.js` (never caches API or authenticated HTML; network-first navigation fallback),
PWA metadata partial in all 7 HTML layouts and manifest-relative registration in
`public/assets/app.js`; `aria-label="Close"` on all 21 modal `.btn-close` buttons; PDF
templates gain language/title, WCAG AA contrast, `@page` margins, page-break protection,
repeating table headers and scoped headers. New `ClientSdkTest` **3 tests / 65 assertions**
(Node fake-fetch; skipped when Node is unavailable) and `PwaBaselineTest` **5 tests / 93
assertions**; `AccessibilityTest` **17 tests / 1701 assertions**. Full suite **331 tests /
9994 assertions** across 57 classes; 374 non-vendor routes (317 web + 54 API v1 + 2
callbacks + 1 CSP report); 28 migrations (25 application + 3 framework), 95 tables, 80
models, 35 factories, 89 permissions, 17 roles, 9 schedules unchanged; no dependencies,
config/env keys, routes or payload changes. `vendor/bin/pint --dirty --format agent` clean,
`view:cache` compiled and cleared, `node --check` clean for SDK/SW/app scripts. Pushed to
`astawus/astu` (`main`, commit `df8ffa4`); GitHub Actions CI run `51639304688` passed all
four jobs (`tests` 331/9994 on SQLite, `database` migrations/seeders + 331/9994 on MariaDB
10.11, `lint`, `static`). Manual WCAG/PDF audits (K-61/K-40) and live provider credentials
remain outstanding.

Feature pass 68 (2026-12-27) implemented F-42 queued PDF generation: new migration `2026_12_27_102855_create_pdf_exports_table.php` creates `pdf_exports` (school_id FK cascade, nullable user_id/student_id FKs null on delete, type `report_card|transcript`, nullable JSON params, status `queued|processing|completed|failed` default `queued`, filename, nullable path/error/expires_at/completed_at, timestamps, indexes `(school_id, user_id, student_id)` and `(status, expires_at)`; 35 migrations = 32 application + 3 framework, 99 tables). New `App\Models\PdfExport` (`BelongsToSchool`, `HasFactory`, status/type constants, casts, relations, `typeLabel()`, `statusBadgeClass()`, `isDownloadable()`) and `PdfExportFactory`; new `App\Services\PdfExportService` (`EXPIRY_HOURS = 24`, `STALE_HOURS = 24`) and `App\Jobs\GeneratePdfExportJob` (`$tries = 1`, `$timeout = 300`, `failed()` handler). `queue()` creates a tracked row with safe filename (`report-card-{student_number}.pdf`/`transcript-{student_number}.pdf`), audits `pdf_export.queued` and dispatches the job; `generate()` renders report cards/transcripts through shared `reportCardData()`/`transcriptData()` builders with DomPDF to the private `local` disk under `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, sets `completed_at` and 24-hour `expires_at` and audits `pdf_export.completed`; failures delete partial files, store the error (500-char cap), mark `failed`, set a 24-hour expiry and audit `pdf_export.failed` (job `failed()` covers unexpected failures/timeouts). `resolveReportParameters()` validates school-scoped year/term filters (404 invalid) and `recentFor()` lists latest 10 exports per user/student. New `PdfExportController@download` (`GET /pdf-exports/{pdfExport}/download`, `pdf-exports.download`) serves owner-only tenant-scoped completed unexpired existing files; new staff `POST /results/students/{student}/pdf-exports` (`results.pdf-exports.store`, `can:results.view`) and parent `POST /portal/parent/children/{student}/pdf-exports` (`portal.parent.pdf-exports.store`, linked child only, always report card with posted `type` ignored) queue exports while legacy synchronous `results.report-card`/`results.transcript`/`portal.parent.report-card` routes remain. New `resources/views/partials/pdf-exports.blade.php` PDF downloads panel renders recent exports (type, requested time, status badge, error, Download link, expiry note, queued/processing refresh/worker note) on staff results, parent results and analytics student dashboard; existing actions became POST forms/buttons preserving labels; finance receipts, library labels and attendance report PDFs remain synchronous. New `App\Console\Commands\PdfExportPruneCommand` (`pdf-exports:prune {--dry-run}`) scheduled daily 02:40 (`withoutOverlapping`, 10 schedules) deletes expired rows/files and stale >24 h unfinished records, audits `system.pdf_exports_pruned` when records are removed and reports dry-run/real counts. New `PdfExportTest` **7 tests / 106 assertions**; full suite **409 tests / 13033 assertions** across 71 classes; **409 non-vendor routes** (351 web + 55 API v1 + 2 callbacks + 1 CSP report), 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38 factories, 156 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules; no new permissions/roles/dependencies/config/env keys and no API v1/OpenAPI/SDK change (still 55 operations). `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; migration applied on local MariaDB; `pdf-exports:prune --dry-run` reported 0 expired records/files; no JS/assets changed. CI run `52098582400` on commit `9e41cd1` passed all four jobs including MariaDB 10.11 for pass 68 (prior verified CI run `52085426243` on commit `ffb8cb8` passed all four jobs for pass 67). Queued PDFs require a running queue worker (`php artisan queue:work`); tests use `QUEUE_CONNECTION=sync`/`Queue::fake()`; no manual real-browser click-through or real database-queue worker end-to-end generation was performed.

Feature pass 69 (2026-12-27) added a second demo school and transcript-preparation roster exports: new local-only, production-guarded, idempotent `AbokerSecondarySchoolSeeder` creates **Aboker Secondary School** (`ABOKER`, `Aboker@Demo2026`) with distinct Sidama/Hawassa branding (`OR-ABOKER-0042`, `+251461100042`, `info@aboker.school.test`), `aboker.*` accounts and seeded school data; both Aboker and `AbadirSecondarySchoolSeeder` use shared `Database\Seeders\Concerns\SeedsAnalyticsDemoData` adding matching `2025/2026` Terms 1-3 plus current `2026/2027` Terms 1-3, historical `active`/`left_on=null` enrollments, published historical/current exams with deterministic pass/fail-balanced marks, attendance registers including `2026-12-21`-`2026-12-23`, a historical LMS course with lessons/assignments/quiz attempts and promotion records (seeders remain manual, not in `DatabaseSeeder`, and refuse in production). New `XlsxWriterService` writes dependency-free single-sheet inline-string XLSX packages via PHP `ZipArchive` with bold/frozen header rows; `ResultService::rosterRows()` and `ResultController::exportRoster()` add `GET /results/roster/export` (`results.roster.export`, `can:results.view` + `throttle:exports`, `format=xlsx|pdf` default `xlsx`) applying Results-index filters over all active students with foreign/invalid year/term IDs and unknown formats returning 404; Results index adds filter-preserving `Export Excel`/`Export PDF` links and `results/pdf/roster.blade.php` renders a landscape roster with school/filter header, summary cards, readiness badges and empty state. `AttendanceAnalysisTest` was extended to cover daily/weekly/monthly/custom attendance PDF exports. New `DemoSchoolSeedersTest` **2/90**, `ResultRosterExportTest` **5/69** and `AttendanceAnalysisTest` **8/183**; full suite **417 tests / 13231 assertions** across 73 classes; **410 non-vendor routes** (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38 factories, 157 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules unchanged; no new permissions/roles/dependencies/config/env keys, no schema change and no API v1/OpenAPI/SDK change (still 55 operations). `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; local MariaDB seeding ran for both schools; CI run `52752073745` on commit `5df1723` (code commit `4f96dac`) passed all four jobs including MariaDB 10.11 for pass 69; manual Excel/LibreOffice visual review of roster workbooks and physical/assistive audits remain manual.

Feature pass 70 (2026-12-30) added custom report-builder XLSX/PDF/HTML export formats: `ReportBuilderService` adds `EXPORT_FORMATS = ['csv', 'xlsx', 'pdf', 'html']`, injects `XlsxWriterService` and makes `download(ReportDefinition, string $format = 'csv')` format-aware (empty/whitespace defaults to CSV, unknown formats 404, streamed CSV path unchanged). XLSX reuses the same formatted columns/rows via a lazy `exportRows()` generator and `XlsxWriterService::build()` (single-sheet inline strings, bold/frozen header) with XLSX MIME type, slug/date attachment filename and no-store headers. PDF and standalone HTML share `resources/views/reports/custom/pdf/export.blade.php` and `documentData()` (definition, school, columns, rows, filter descriptions, row count, generated time): PDF renders via DomPDF A4 landscape, HTML is returned as a self-contained `text/html; charset=UTF-8` attachment, with school/report/filter/row-count metadata, semantic `scope="col"`/`scope="row"` table headers, empty state, `@page` margins, page-break protection, repeating `thead` and a data-protection footer. `ReportDefinitionController@export()` validates/normalizes `format` under the existing `reports.custom.export` route, `reports.export` permission and `throttle:exports` (no new route); preview/index views keep the CSV link and add accessible export button groups with Excel (XLSX), PDF and HTML options; snapshots and scheduled delivery remain CSV-only. `SecurityHeadersTest` excludes `reports/custom/pdf/` from the CSP inline-style view scan. `CustomReportBuilderTest` extended to **5 tests / 292 assertions** (new pass 70 test **1 test / 64 assertions**); full suite **418 tests / 13298 assertions** across 73 classes; **410 non-vendor routes** (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38 factories, 158 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules unchanged; no new permissions/roles/dependencies/config/env keys, no schema change and no API v1/OpenAPI/SDK change (still 55 operations), no JS/assets changed. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice/Google Sheets review of generated custom-report XLSX workbooks and manual PDF/HTML visual/accessibility review remain outstanding (K-67).

Feature pass 71 (2026-12-31) made custom-report snapshot and scheduled-delivery formats configurable per definition: new migration `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds `report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`; 36 migrations = 33 application + 3 framework, 99 tables), applied, rolled back with `--step=1` and re-applied on local MariaDB. `ReportDefinition` adds `SNAPSHOT_FORMATS` (`csv` => CSV, `xlsx` => Excel (XLSX), `pdf` => PDF, `html` => Standalone HTML), fillable `snapshot_format`, `snapshotFormat()` (case/whitespace normalization with `csv` fallback for legacy/unknown values) and `snapshotFormatLabel()`; `ReportDefinitionFactory` defaults to `csv`. `ReportBuilderService` adds `formatMeta()` returning content type/extension for `csv|xlsx|pdf|html` (CSV default), reuses it for XLSX/HTML (and PDF/CSV snapshot) download headers/filenames, and makes `generateSnapshot()`, `snapshotPath()` and `downloadSnapshot()` format-aware: CSV preserves `writeCsv()` and `reports/{school_id}/definition-{id}.csv`; XLSX builds a single-sheet workbook through a lazy row-counting `exportRows()` generator and `XlsxWriterService::build()`; PDF renders `reports/custom/pdf/export.blade.php` via DomPDF A4 landscape; HTML renders the same template; non-CSV write failures remove partial files; `report.snapshot_generated` audits include `format`; snapshot downloads use the configured extension/MIME type. `ReportDefinitionController` passes `snapshotFormats`, validates nullable `snapshot_format` with `Rule::in(...)`, falls back to the existing definition format (or `csv`) when omitted/blank, persists/audits `snapshot_format`, clears stale snapshot and delivery state on type/filter/format changes (delivery-only changes reset delivery state), and reports snapshot success with the configured label (CSV message unchanged). Index builder adds the required `snapshot_format` select; index/preview show dynamic format labels/status/confirm prompts; `RunScheduledReportsCommand` description updated. `ReportDeliveryService` uses `formatMeta()` extension/MIME for email attachments, adds `Format: {label}` and `The {label} snapshot is attached...` to bodies (CSV text preserved), and uploads any snapshot format plus `.sha256` sidecar; `SchoolNotificationMail`/`EmailManager`/`EmailNotifier`/`SendEmailJob` accept optional `attachmentMime` defaulting to `text/csv` and propagate it across retries. `CustomReportBuilderTest` extended to **6 tests / 370 assertions** (new pass 71 test **1 test / 78 assertions**) and `ReportDeliveryTest` to **4 tests / 152 assertions** (new pass 71 test **1 test / 19 assertions**); full suite **420 tests / 13396 assertions** across 73 classes; **410 non-vendor routes** (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 36 migrations (33 application + 3 framework), 99 tables, 84 models, 38 factories, 158 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules unchanged; no route/permission/role/schedule/dependency/config/env or API v1/OpenAPI/SDK change (still 55 operations), no JS/assets changed. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice/Google Sheets/PDF/HTML review and live SMTP/off-site/queue-worker verification of formatted snapshot delivery remain outstanding (K-68).

Feature pass 67 (2026-12-27) implemented F-50 dark mode polish: new external CSP-safe `public/assets/theme.js` is loaded synchronously before CSS through `resources/views/partials/theme-init.blade.php` in all 7 HTML layouts (`layouts/app`, `auth/login`, `auth/two-factor`, `public/home`, `public/school`, `public/verify`, `errors/layout`) so stored `localStorage` key `iems.theme` or system `prefers-color-scheme` sets `html[data-bs-theme]` before paint without inline scripts/styles; it follows live system-theme and cross-tab `storage` changes, updates accessible `data-theme-toggle` buttons (`aria-label`/`title` "Switch to dark/light theme", decorative `data-theme-icon` sun/moon icon) and `meta[name="theme-color"]` (`#0e1621` dark / `#0f2b46` light), dispatches `iems:themechange` and exposes `window.IemsTheme` (`storageKey`, `get`, `set`, `toggle`, `chartPalette`, `chartColor`, `configureCharts`, `refreshCharts`). Shared `resources/views/partials/theme-toggle.blade.php` is wired into all 7 layouts; the three public/error layouts that referenced a missing `bootstrap-icons.css` now load the existing local `bootstrap-icons.min.css`. `public/assets/app.css` is organised around light/dark custom properties with dark Bootstrap palette variables, overrides legacy utility classes (`.bg-white`, `.bg-light`, `.text-bg-light`, `.table-light`, `.btn-light`/`.btn-dark`, outline buttons, alerts, `.input-group-text`, hero/school-hero variants), keeps intentional white-panel exceptions (`.qr-panel.bg-white`, `.library-label .bg-white`, `.school-hero .bg-white`), mirrors explicit dark tokens in an offline/system `@media (prefers-color-scheme: dark)` fallback and restores light print tokens; the parent results SVG performance chart uses `iems-svg-chart-label`/`track`/`good`/`bad` theme classes instead of hard-coded fills. Chart.js defaults and existing instances refresh from CSS chart tokens on theme changes with `CHART_COLOR_TOKENS` mapping dataset colour literals across all 8 chart views. `public/sw.js` bumps cache to `v2` and precaches `assets/theme.js`; `public/offline.html` adds `color-scheme: light dark` while remaining script-free/style-attribute-free. New `DarkModeTest` **5 tests / 229 assertions**; `AccessibilityTest` **18 tests / 2023 assertions** (dark WCAG AA palette contrast checks); `PwaBaselineTest` **5 tests / 99 assertions** (cache v2, `theme.js` precache/syntax). Full suite **402 tests / 12922 assertions** across 70 classes; **406 non-vendor routes** (348 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 155 Blade views (was 153), 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no schema/route/permission/role/schedule/dependency/config/env changes and no API v1/OpenAPI/SDK change (still 55 operations). `vendor/bin/pint --dirty --format agent`, `node --check public/assets/theme.js`, `public/assets/app.js`, `public/sw.js`, `view:cache`/`view:clear` and `git diff --check` clean. Automated local Chrome (CDP) verification exercised light/dark tokens, toggle label/icon/meta updates, stored/system persistence, offline dark CSS, public/auth/error/parent-portal dark pages, parent SVG chart, synthetic Chart.js defaults/instance refresh round-trip, keyboard activation, contrast and 375 px overflow against the local demo database, restoring the pre-verification baseline; physical-device and actual screen-reader verification remain manual. Pass 67 code commit `bacddfa` is pushed to `origin/main` and CI run `52085426243` on `ffb8cb8` passed all four jobs including MariaDB 10.11 (prior CI-verified run `52077830154` on `58be45a` passed all four jobs for pass 66).

Feature pass 66 (2026-12-27) implemented F-49 bulk actions for marks, attendance and invoices: `resources/views/exams/show.blade.php` wraps the existing marks save form with `data-bulk-form`/`data-bulk-kind="marks"`, live count/status regions, a score input (`step="any"`, `data-bulk-marks-input`), Set score (`data-bulk-max`), Mark absent and labelled per-student checkboxes only when `$canEditMarks` and the user has `exams.marks` (published exams hide the controls); staging clears Absent for scored rows and clears marks for absent rows, and existing `exams.marks.store` persists the values with no separate Clear action. `resources/views/attendance/mark.blade.php` adds `data-bulk-form`/`data-bulk-kind="attendance"`, status select, Apply status, Clear remarks, live count/status regions and labelled checkboxes only on unlocked registers; `data-mark-all` is scoped to the closest form and dispatches `change` events, and existing save/offline-sync persistence is unchanged. `resources/views/finance/invoices/index.blade.php` adds a finance-manage bulk due-date form (`data-confirm`, select-all and `invoice_ids[]` checkboxes, today-or-later required date, submit disabled until selection, paid/cancelled rows disabled); new web route `POST /finance/invoices/bulk` (`finance.invoices.bulk`, `can:finance.manage`) validates 1-200 distinct tenant-scoped invoice IDs and a today-or-later date, atomically rejects selections containing paid/cancelled invoices, updates only `due_date` inside a transaction, audits `finance.invoices_bulk_due_date_updated` and redirects back with success. `public/assets/app.js` adds `bulkSelection()` (excludes disabled inputs), `selectedBulkInputs()`, `selectedBulkRows()`, `announceBulkStatus()`, `updateBulkFormState()`, `handleBulkAction()` (marks range validation via `data-bulk-max`/`setCustomValidity`, attendance matching-radio/remark `input`/`change` events), change/input/click handlers and `initEnhancements()` initialization; `public/assets/app.css` adds `.iems-bulk-toolbar` styles. New `BulkActionsTest` **4 tests / 73 assertions**; full suite **396 tests / 12550 assertions** across 69 classes; **406 non-vendor routes** (348 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 153 Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no schema/permission/role/schedule/dependency/config/env changes and no API v1/OpenAPI/SDK change (still 55 operations). `vendor/bin/pint --dirty --format agent`, `node --check public/assets/app.js`, `view:cache` compiled/cleared and `git diff --check` clean. Automated local Chrome (CDP) verification exercised marks bulk staging + save persistence, attendance bulk staging controls, and invoice bulk due-date update + persistence against the local seeded demo database, then restored the pre-verification baseline; attendance save persistence was covered by automated tests because the local demo database had pending pass 63 attendance-sync migrations; physical-device/touch and actual screen-reader verification remain manual. Code commit `0238a40`; passes 63-66 are pushed to `origin/main`; follow-up CI fix commit `58be45a` (`fix: make onboarding test academic year unique`, explicit `2019/2020` inactive academic year in `OnboardingAndEmptyStatesTest`) and CI run `52077830154` on `58be45a` passed all four jobs including MariaDB 10.11, covering pass 66 (prior verified pass 62 run `51948576654` on commit `6cb7415`).

Feature pass 65 (2026-12-26) implemented F-48 empty-state illustrations and onboarding checklist: new anonymous Blade component `resources/views/components/empty-state.blade.php` (`icon`, `title`, `message`, `variant`, `compact` props) renders a shared inline SVG partial `resources/views/partials/empty-illustration.blade.php` with 10 decorative variants (`students`, `calendar`, `finance`, `exams`, `courses`, `messages`, `platform`, `security`, `library`, `generic`) mapping common Bootstrap icon names to variants; the illustration wrapper is `aria-hidden="true"` and the SVG uses `role="presentation"`, `focusable="false"`, `aria-hidden="true"` with no inline styles. All 122 legacy `<div class="empty-state">` blocks across 90 Blade views were migrated to `<x-empty-state>`; no raw legacy empty-state markup remains. `public/assets/app.css` adds empty-state illustration/title/message/action/compact and compact table/list-group sizing rules plus onboarding checklist card/step/progress styles (no inline styles; CSP unchanged). New `App\Services\SchoolOnboardingService::checklist(School $school, User $user)` returns a school-scoped, permission-filtered 7-step setup checklist (`academic_year` current year, `academic_structure` grades and sections, `subjects`, active `teachers`, active `students`, active `fees` structure, `timetable` session) filtered to steps the user may manage (`academic.manage`, `teachers.manage`, `students.create`, `finance.manage`, `timetable.manage`) with `completed`, `total`, `percent`, 5%-rounded `width`, `visible` (false when no steps apply or all visible steps are complete) and linked step data. `DashboardController::school()` passes `$onboardingChecklist` to `dashboard/school.blade.php`, which renders an accessible checklist card at the top when visible with progress bar (`role="progressbar"`, `aria-label="School setup progress"`, `aria-valuenow`/min/max), completion icons, visually hidden complete/action labels and action links only for incomplete steps. New `OnboardingAndEmptyStatesTest` **4 tests / 267 assertions**; full suite **392 tests / 12467 assertions** across 68 classes; 405 non-vendor routes (347 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 153 Blade views (was 151), 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no schema/route/permission/role/schedule/dependency/config/env changes. `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, strict UTF-8 scan and `git diff --check` clean. Code commit `65ce53e` was pushed to `origin/main` and passes 63-66 were verified by CI run `52077830154` on follow-up commit `58be45a` (all four jobs including MariaDB 10.11). Rendered-markup/static tests only: real browser/device visual, keyboard and assistive-technology verification of empty-state illustrations and onboarding checklist remains manual.

Feature pass 64 (2026-12-26) implemented F-47 mobile-first table patterns: `public/assets/app.js` adds progressive responsive-table enhancement called from `initEnhancements()` on load and debounced resize alongside service-worker registration — `enhanceResponsiveTables()`/`applyResponsiveTableLabels()`/`tableHeaderLabels()` add `iems-mobile-table` and copy first `thead tr` labels to `tbody`/`tfoot` cell `data-label` attributes for `.table-responsive` tables without `data-no-mobile-table` and with at least two labels, skip empty/colspan cells, mark single-cell colspan rows `iems-mobile-empty`, and scope row lookup to the cell's own table so nested tables are labelled independently; `syncScrollableRegions()`/`scrollRegionLabel()` add `tabindex="0"`, `role="region"` and a derived `aria-label` (caption, table `aria-label`, nearest card header or `Scrollable content`) only to horizontally overflowing wrappers and remove them when overflow ends. `public/assets/app.css` adds `@media (max-width: 767.98px)` rules stacking labelled rows as cards with visible `attr(data-label)` field names, visually hiding `thead` for assistive technology, handling `tfoot`/empty rows/controls, plus touch scrolling, thin scrollbar and `:focus-visible` outline on `.table-responsive` for non-JS/opted-out fallback. `resources/views/academic/index.blade.php` wraps the grading-scale table, `resources/views/results/student.blade.php` wraps the nested per-exam detail table, and `resources/views/timetable/index.blade.php` opts the weekly grid out with `data-no-mobile-table`; all non-PDF web Blade tables are wrapped. New `ResponsiveTablesTest` **4 tests / 302 assertions**; full suite **388 tests / 12192 assertions** across 67 classes; 405 non-vendor routes (347 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 151 Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no schema/route/permission/role/schedule/dependency/config/env changes. `node --check public/assets/app.js` passed, `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, strict UTF-8 scan and `git diff --check` clean. Code commit `eb6ca47` was pushed to `origin/main` and passes 63-66 were verified by CI run `52077830154` on follow-up commit `58be45a` (all four jobs including MariaDB 10.11). CSS/JS static rules and rendered-markup tests only: real-device visual, keyboard and screen-reader verification of stacked tables and scroll regions remains manual.

Feature pass 63 (2026-12-26) implemented F-24 offline attendance capture with conflict-safe sync: migration `2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php` adds `attendance_sessions.revision` (unsignedInteger default 1 after `status`; incremented on web `store`, register lock, approved correction review and applied sync) and creates `attendance_sync_submissions` (school cascade FK, nullable user FK null on delete, `idempotency_key` 100, `payload_hash` 64, nullable session FK null on delete, `http_status`, `result_status` 20, nullable `conflict_code` 40, JSON nullable `response_payload`, unique `(school_id, idempotency_key)`, index `(school_id, created_at)`; 34 migrations = 31 application + 3 framework, 98 tables). New `AttendanceSyncSubmission` model (`STATUS_APPLIED`, `STATUS_CONFLICT`), `AttendanceSyncService`, `AttendanceSyncRequest` and `AttendanceSessionPresenter::detail()`; web `POST /attendance/sync` (`attendance.sync`) and API `POST /api/v1/attendance/sync` (`api.v1.attendance.sync`) both use `can:attendance.mark` and the shared service. The service normalizes statuses and hashes canonical section/subject/date/label/base_revision/base_session_id + sorted statuses/remarks (SHA-256), serializes per key and per `(school, section, subject, date)` with cache locks, replays same key+payload+user as HTTP 200 `status=replayed`/`replayed=true` without mutating records, returns HTTP 409 conflicts `session_locked`, `session_changed`, `roster_changed` or `idempotency_conflict` with `base_revision`, `server_revision` and nullable `server_session` (conflict submissions retained), and does not persist 422 validation failures (including missing current academic year, ungraded section or foreign-school students) so keys can be corrected/reused. Applied syncs create/update sessions in a transaction with revision increment, upsert records, cancel pending absence alerts when absent is corrected, queue alerts after commit via `AttendanceAlertService::queueForSession()` and audit `attendance.synced`; conflicts audit `attendance.sync_conflict`. Unprivileged teachers require a matching teacher profile and section/subject assignment; section-wide marking is inferred from `attendance.approve`, `attendance.lock` or `school.settings.manage`; missing tenant is 403 and unauthenticated 401. The mark view adds an offline capture card (connection badge/status, queue list/empty state, conflict alert, live regions, hidden `base_revision`/`base_session_id`, `data-attendance-*` hooks) and external `public/assets/attendance-offline.js` (`localStorage` scope `iems.attendance.queue.v1.<school>-<user>`; intercepts submit, queues offline or on network/5xx/auth failure, flushes on `online`/load, updates revision/session after sync, redirects to the session page after an immediate online save, retains conflict/failed entries with explicit discard action; locked registers hide offline UI and disable queue init). Service worker still never caches API or authenticated HTML. OpenAPI adds the 55th operation and sync/conflict schemas; SDK adds `attendanceSync` (55 operations). New `AttendanceOfflineSyncTest` **8 tests / 107 assertions**; updated `OpenApiSpecificationTest` 5/1831, `ClientSdkTest` 3/66 and `PwaBaselineTest` 5/94. Suite **384 tests / 11890 assertions** across 66 classes; 405 non-vendor routes (347 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 151 Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no new permissions/roles/dependencies/config/env keys. `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, strict UTF-8 scan and `git diff --check` clean; migration verified on SQLite fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database dropped afterward. Code commit `27d5988` was pushed to `origin/main` and passes 63-66 were verified by CI run `52077830154` on follow-up commit `58be45a` (all four jobs including MariaDB 10.11). Real browser PWA/offline/service-worker behavior, manual WCAG/PDF audits and live provider credentials remain open; the queue uses `localStorage` only and requires the mark page to already be open on the device.

Feature pass 62 (2026-12-26) implemented module 47 (educational M&E dashboard and configurable indicator definitions): new `IndicatorDefinition` model holds the built-in 18-metric catalogue (student enrolment, registration trends, student attendance, absenteeism, academic achievement, examination results, pass rates, failure rates, student retention, promotion, graduation, dropout, LMS enrolment, LMS usage, learning progress, course completion, teacher workload and school performance) with school overrides/custom definitions merged by `effectiveForSchool()`; definitions store name, definition, numerator/denominator, calculation method, data source, reporting period, responsible unit, performance threshold/direction and data-quality status, map to fixed computed metrics (arbitrary formulas are not executed) and can be restored to defaults by deleting school rows. `MonitoringEvaluationService` evaluates all 18 indicators honestly from observed records (reusing `ComparativeAnalysisService::analyze()`) by school, academic year, term, grade, section and subject, with registration trend (up to recent 12 months when no period bounds are set), threshold statuses (`meets`/`below`/`above`/`no_threshold`/`no_data`), school-defined threshold disclaimer, academic-year-scoped retention/dropout (dropout = transferred + withdrawn proxy), term exclusion of promotion/graduation, subject note for enrolment indicators, teacher workload = active students per active teacher with matching assignments and school performance = unweighted mean of available observed percentage rates; `ComparativeAnalysisService::analyze()`/`emptyAnalysis()` add a backward-compatible `matched` key. `MonitoringEvaluationController` adds `GET /analytics/monitoring` (`analytics.monitoring`, `analytics.view`/`throttle:analytics`) and `GET /platform/reports/monitoring` (`platform.reports.monitoring`, `platform.reports.view`/`throttle:reports`); `IndicatorDefinitionController` adds `GET /indicators/definitions` (`indicators.definitions.index`, `analytics.view`) and `POST`/`PUT`/`DELETE /indicators/definitions*` plus `POST /indicators/definitions/restore-defaults` (`indicators.definitions.store/update/destroy/restore`, `indicators.manage`), tenant-scoped with `indicator_definition.created/updated/deleted/restored` audits. Shared `analytics/partials/monitoring-evaluation.blade.php` plus `analytics/monitoring.blade.php`, `indicators/definitions.blade.php`, `indicators/partials/definition-fields.blade.php` and `platform/reports/monitoring.blade.php` provide accessible Chart.js charts/data tables and management UI; `IndicatorController`/`EducationalIndicator` expose the new indicator fields; sidebar/analytics/indicators/platform report links updated. Migration `2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php` extends `educational_indicators` (`calculation_method`, `responsible_unit`, `performance_threshold`, `threshold_direction`) and creates `indicator_definitions` (33 migrations = 30 application + 3 framework, 97 tables; verified SQLite fresh/rollback/re-apply and fresh MariaDB 10.11 temporary database dropped afterward). New `MonitoringEvaluationTest` **5 tests / 260 assertions** and expanded `IndicatorsAndAccountManagementTest` **3 tests / 97 assertions**; updated `AccessibilityTest` to 17/1878 and `SecurityHeadersTest` to 13/487; `ComparativeAnalysisTest` now 4/189. Suite **376 tests / 11740 assertions** across 65 classes; 403 non-vendor routes (346 web + 54 API v1 + 2 callbacks + 1 CSP report); 33 migrations (30 application + 3 framework), 97 tables, 82 models, 37 factories, 151 Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no permission/role/dependency/config/env or API v1 changes. `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, strict UTF-8 scan and `git diff --check` clean. CI run `51948576654` on commit `6cb7415` passed all four jobs including MariaDB 10.11 for pass 62 (prior CI run `51942463574` on commit `d8da04c` passed all four jobs for pass 61). Manual WCAG/PDF audits and live provider credentials remain open; indicator definitions select fixed computed metrics (no arbitrary formula execution) and thresholds are school-defined reporting aids, not automatic decisions.

Feature pass 61 (2026-12-26) implemented modules 45 (historical performance regression/prediction) and 46 (school performance and comparative analysis): `RegressionService` builds a deterministic leakage-free historical student-period model from published examination marks only with prior-only predictors (prior average, subject performance, attendance/absence, assignment completion/marks, LMS engagement, lesson completion, quiz performance and historical academic progress), temporal holdout when at least two target periods exist (deterministic student holdout fallback), OLS multiple linear regression with feature selection, train/test metrics, a held-out logistic pass/support classifier (threshold 50, skipped honestly when training classes are insufficient), training-only descriptive statistics/correlations/simple regressions, three-period trend/forecast analysis, level and next-period student forecasts with approximate intervals (±1.96 × test RMSE, not formal prediction intervals), stored model metadata/training and testing periods/sample size/validation/limitations, insufficient/single-period refusal and advisory-only disclaimers; `multiSchoolForecasts()` reports each school's latest independently trained model's stored school-level forecast without cross-school training. `AnalyticsController@index`/`train` and `analytics/index.blade.php` expose metadata, evaluation/diagnostic/variable/descriptive/simple-regression tables, trend/actual-vs-predicted/residual/simple-regression/confidence-interval charts with accessible data tables, forecast tables, model history and disclaimers. Migration `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extends `predictive_models`/`predictions` with metadata/entity/target/interval/classification columns and composite indexes, backfills `entity_id`, and restores FK indexes before dropping composite indexes on rollback (31 migrations = 28 application + 3 framework, 96 tables; verified SQLite fresh/rollback/re-apply and fresh MariaDB 10.11 temporary database). `ComparativeAnalysisService` computes observed indicators/comparisons across schools, grades, sections, subjects, courses, years and terms for attendance, examination performance, progression (excluded when a term is selected), LMS engagement and course completion with interactive filters, accessible visualizations/data tables and honest no-data states; `ComparativeAnalysisController` adds `GET /analytics/comparison` (`analytics.comparison`, `analytics.view`/`throttle:analytics`, defaults to current academic year), `PlatformReportController@comparison` adds `GET /platform/reports/comparison` (`platform.reports.comparison`, `platform.reports.view`/`throttle:reports`, matches shared period names, defaults to all periods), and `PlatformReportController@predictions` adds `GET /platform/reports/predictions` (`platform.reports.predictions`, same guard/throttle) showing each school's latest stored forecast with an estimated-not-observed disclaimer; cross-school query IDs return 404 and school-scoped admins receive 403 on platform surfaces. New `ComparativeAnalysisTest` **4 tests / 182 assertions** (now 4/189 after pass 62's backward-compatible `matched` key) and `RegressionServiceTest` **7 tests / 176 assertions**; `StudentPerformanceMonitoringTest` stabilized at 4/109 via explicit `middle_name => null`. Suite **371 tests / 11425 assertions** across 64 classes at pass 61; 396 non-vendor routes (339 web + 54 API v1 + 2 callbacks + 1 CSP report); 31 migrations (28 application + 3 framework), 96 tables, 81 models, 36 factories, 146 Blade views, 78 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no permission/role/dependency/config/env or API v1 changes. `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, strict UTF-8 scan and `git diff --check` clean. A follow-up CI fix migration `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php` widens `predictions.split` for forecast labels (32 migrations = 29 application + 3 framework, 96 tables); CI run `51942463574` on commit `d8da04c` passed all four jobs. Previous CI-verified runs: 51895385805 (commit `e179dd5`, pass 60) and 51838485917 (commit `641ede4`, passes 56-59). Manual WCAG/PDF audits and live provider credentials remain open.

Feature pass 60 (2026-12-26) implemented modules 43 (student academic performance monitoring) and 44 (attendance and absenteeism analysis): new `StudentPerformanceMonitoringService` and `StudentMonitoringController` add `/analytics/students` and `/analytics/students/{student}` (`analytics.view`/`throttle:analytics`, `analytics/students/{index,show}.blade.php`) with search/grade/section/status/year filters, selected-year averages and attendance, and an individual dashboard combining published-only subject results, examination scores, term/annual averages, attendance/absenteeism/streak summaries, assignment completion, LMS activity/course progress, enrolment history, promotion decisions, multi-year history and an accessible Chart.js trend chart with data table; linked from analytics index, sidebar and student results. New `AttendanceAnalysisService` resolves daily/weekly/monthly/term/annual/custom periods, reads safe configurable follow-up thresholds (defaults 75% attendance / 20% absence / 3 consecutive absence days; `0` disables the streak trigger), keeps present and late separate (`rate = (present + late) / total`, `absence_rate = absent / total`), and produces summary, per-student, subject, section, grade, daily and bucketed trend data with follow-up reasons; `AttendanceController@reports` adds period/filter controls, follow-up and breakdown tables, accessible daily/trend charts with data tables and a guarded `GET /attendance/reports/export` CSV/DomPDF route (`attendance.reports`/`throttle:exports`, unknown format 404); School Settings validate optional threshold fields preserving defaults; platform reports compare attendance/absence rates and flagged students across schools for a date range. New `AttendanceAnalysisTest` **7 tests / 147 assertions** and `StudentPerformanceMonitoringTest` **4 tests / 109 assertions**; `SecurityHeadersTest` 13/471 excludes DomPDF-only `attendance/pdf`; `AccessibilityTest` 17/1800. Suite **362 tests / 11032 assertions** across 63 classes; 393 non-vendor routes (336 web + 54 API v1 + 2 callbacks + 1 CSP report); 30 migrations (27 application + 3 framework), 96 tables, 81 models, 36 factories, 89 permissions, 17 roles and 9 schedules unchanged; 143 Blade views; no schema/permission/dependency/config/env changes. `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared; CI run 51895385805 (commit `e179dd5`) passed all four jobs including MariaDB 10.11 (`tests` 362/11032 SQLite, `database` 362/11032 MariaDB, `lint`, `static`). Manual WCAG/PDF audits and live provider credentials remain open.

Feature pass 59 (2026-12-25) implemented modules 40 (school-fee/LMS billing separation, configurable LMS fee lifecycle/policies, optional-course pricing, payment/access safeguards preserving compulsory materials) and 42 (separate finance reporting): migration `2026_12_25_070000_add_billing_policy_and_reporting_support.php` adds `courses.optional_pricing_enabled`, `fee_structures.effective_date`, `invoices.course_id`/`fee_category`/`billing_period`/`discount_amount`/`scholarship_amount` and `fee_exemptions` (30 migrations, 96 tables). Fee structures cover admission/tuition/registration/examination/laboratory/library/transport/boarding/uniform/LMS/other, effective dates and exemptions; invoice generation separates LMS (`category=lms`) from school fees, applies configured discounts and scholarships and leaves existing invoices untouched. School Settings configure the LMS access fee (default 500 ETB), billing periods, effective/due dates, grace/validity, renewal, suspension/refund rules, optional-course billing and compulsory-material exemption; `LmsAccessService` evaluates lifecycle/access states for active students/schools/published grade-eligible courses and active enrolments. Optional/public paid courses can use independent `optional_course` invoices; compulsory school-provided materials stay accessible without LMS payment. Finance exemption CRUD (`finance.exemptions.*` under `finance.manage`) is tenant-scoped and audited; finance reports add exclusive revenue breakdowns, refunds, discounts/scholarships, daily/monthly/annual transactions, receipts, school summary and opt-in admin/instructor revenue shares (Finance settings, combined ≤100%). New `BillingPolicyAndReportingTest` **8 tests / 204 assertions**; suite **351 tests / 10741 assertions** across 61 classes; 390 non-vendor routes (333 web + 54 API v1 + 2 callbacks + 1 CSP report); 30 migrations (27 application + 3 framework), 96 tables, 81 models, 36 factories, 89 permissions, 17 roles and 9 schedules unchanged; no new permissions/roles/dependencies/config/env keys. Migration verified on SQLite fresh/rollback/re-apply and fresh temp database; `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared. CI run 51838485917 passed all four jobs including MariaDB 10.11; manual WCAG/PDF audits and live provider credentials remain open.

Feature pass 58 (2026-12-25) expanded the parent monitoring portal: new
`ParentPortalService` and 9 child-scoped web routes add report-card PDFs, timetable,
assignments, LMS learning engagement, e-library/physical library resources and loans,
payment obligations/history, announcements, teacher/office contacts and guardian SMS
notification history; child profile/results/attendance views were enriched with summaries and
filters. Every child route verifies the guardian pivot link and tenant, audits
`portal.parent.child_accessed`, returns 403 for unrelated students and 404 for
cross-school/unknown students or invalid report-card periods. Parents keep only
`messages.use`/`certificates.view` (no direct e-library downloads), and message compose
prefills only authorized recipients via `MessageRecipientService`. New
`ParentPortalExperienceTest` **5 tests / 179 assertions**; suite **343 tests / 10490
assertions** across 60 classes; 386 non-vendor routes (329 web + 54 API v1 + 2 callbacks + 1
CSP report); 29 migrations (26 application + 3 framework), 95 tables, 80 models, 35
factories, 89 permissions, 17 roles and 9 schedules unchanged; no schema, permission,
dependency or config/env changes. Code commit `eff3a47`; CI run 51838485917 passed all four jobs including MariaDB 10.11.
Manual WCAG/PDF audits and live provider credentials remain open.

Feature pass 57 (2026-12-25) added explicit course publication approval and messaging recipient
restrictions: draft/archived courses can be submitted to `pending` by course managers, only
`lms.courses.publish` reviewers (principal, academic director, wildcard admins; removed from
instructor) can approve to `published` or reject with a required note back to draft, and
published courses can be unpublished to `archived` while keeping enrollment records; approval
metadata/notes, status filter, tenant guards and audit actions are covered. Internal messaging
now limits recipients to authorized active same-school relationships through
`MessageRecipientService` (student -> assigned teachers/enrolled-course instructors; teacher/
instructor -> colleagues + authorized students/guardians; parent -> children's teachers +
oversight staff; oversight roles school-wide), rejects disallowed/inactive recipients, makes
non-participant oversight viewing read-only and audited, and keeps replies participant-only.
New `CoursePublicationAndMessagingTest` **2 tests / 139 assertions**; full suite **338 tests /
10272 assertions** across 59 classes; 377 non-vendor routes (320 web + 54 API v1 + 2 callbacks
+ 1 CSP report); 29 migrations (26 application + 3 framework), 95 tables, 80 models, 35
factories, 89 permissions, 17 roles and 9 schedules; migration verified on SQLite
fresh/rollback/re-apply; `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled
and cleared; no dependency/config/env changes. Code commit `516ccb3`; CI run 51838485917
passed all four jobs. Manual WCAG/PDF audits and live provider credentials remain open.

Feature pass 56 (2026-12-25) verified and hardened item analysis: `ExamController` applies
section authorization to exam show/marks/submit/approve/publish/lock, question create/delete,
response entry and analysis; written response marks are validated numerically within `0` to
question maximum before writing; `ItemAnalysisService` restricts response aggregation to
marked students so unmarked responses cannot skew response/unanswered/distractor counts,
while absent marks count as zero. New `ItemAnalysisTest` **5 tests / 137 assertions** covers
objective auto-scoring, written marks/bounds, descriptive/discrimination/point-biserial
statistics, distractor percentages/unanswered counts, the `<4` marked warning,
absent/unmarked edge cases, enrollment validation, teacher section authorization and
cross-school 404 isolation. Full suite **336 tests / 10131 assertions** across 58 classes;
374 non-vendor routes (317 web + 54 API v1 + 2 callbacks + 1 CSP report); 28 migrations (25
application + 3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles, 9
schedules unchanged; no schema/dependency/config/env/view changes. `vendor/bin/pint --dirty
--format agent` clean; pass 56 CI run 51838485917 (commit `641ede4`) passed all four jobs.

Priority order for remaining work:

1. **Provider-specific live adapter wiring (F-16, F-19, F-20, F-22)** — when Ethio
   telecom/Afromessage SMS and Telebirr/CBE Birr/eBirr credentials and official API
   documents arrive: verify live delivery/callbacks, align provider payload/signature
   formats (subclass/extend `HandlesSmsCallbacks`/`HttpPaymentGateway` where needed),
   configure `base_url`/`initiate_path`/`verify_path` and register public callback URLs.
2. **Deferred verification** — K-43 real SMTP/off-site storage checks when credentials
   exist. K-44 is closed (CI passes on GitHub); pass 46 added the MariaDB 10.11 service
   `database` job to `.github/workflows/ci.yml` (migrations, seeders and full suite on
   MariaDB) and re-verified local MariaDB migrations/seeders (pass 53 re-verified 28
   migrations, 95 tables, 89 permissions and 17 roles); pass 54 and pass 55 made no schema change
   (still 28 migrations, 95 tables, 89 permissions, 17 roles); pass 57 added migration 29
   (courses approval columns, 95 tables); pass 59 added migration 30 (`fee_exemptions` and
   billing/reporting columns, 96 tables) verified on SQLite fresh/rollback/re-apply and fresh
   temp database; pass 60 made no schema change (still 30 migrations, 96 tables, 89
   permissions, 17 roles); pass 61 added migration 31
   (`2026_12_26_042711_add_performance_analytics_metadata_tables.php`, extending
   `predictive_models`/`predictions`; 96 tables, 89 permissions, 17 roles) verified on SQLite
   fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database dropped afterward,
   and CI fix migration 32
   (`2026_12_26_054046_widen_predictions_split_for_forecast_levels.php`, widening
   `predictions.split` for forecast labels; 96 tables); pass 62 added migration 33
   (`2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php`, extending
   `educational_indicators` and creating `indicator_definitions`; 97 tables, 89 permissions,
   17 roles) verified on SQLite fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary
   database dropped afterward; pass 63 added migration 34
   (`2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php`, adding
   `attendance_sessions.revision` and creating `attendance_sync_submissions`; 98 tables, 89
   permissions, 17 roles) verified on SQLite fresh/rollback/re-apply and a fresh MariaDB
   10.11 temporary database dropped afterward; passes 64, 65, 66 and 67 made no schema
   change (still 34 migrations, 98 tables, 89 permissions, 17 roles); CI run 52077830154 on
   follow-up commit `58be45a` passed all four jobs including MariaDB 10.11 covering passes
   63-66 after fixing a random academic-year collision in `OnboardingAndEmptyStatesTest`;
   pass 67 was verified in CI run 52085426243 on commit `ffb8cb8` (all four jobs, 402
   tests / 12922 assertions across 70 classes, including MariaDB 10.11); pass 68 adds
   migration 35 (`2026_12_27_102855_create_pdf_exports_table.php`, creating `pdf_exports`;
   35 migrations = 32 application + 3 framework, 99 tables, 89 permissions, 17 roles)
   applied on local MariaDB, with `pdf-exports:prune --dry-run` reporting 0/0 and the full
   suite at 409/13033 across 71 classes on SQLite, verified by CI run 52098582400 on commit
   `9e41cd1` (all four jobs including MariaDB 10.11); pass 69 makes no schema change (35
   migrations, 99 tables, 89 permissions, 17 roles) and adds `DemoSchoolSeedersTest` 2/90,
   `ResultRosterExportTest` 5/69 and expanded `AttendanceAnalysisTest` 8/183 for a full
   suite of 417/13231 across 73 classes on SQLite, verified by CI run 52752073745 on commit
   `5df1723` (all four jobs including MariaDB 10.11); pass 70 makes no schema change (35
   migrations, 99 tables, 89 permissions, 17 roles), extends `CustomReportBuilderTest` to
   5/292 for a full suite of 418/13298 across
   73 classes on SQLite, and pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11; pass 71 adds
   migration 36 (`2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php`:
   `report_definitions.snapshot_format` string(10) default `csv`; 36 migrations = 33
   application + 3 framework, 99 tables, 89 permissions, 17 roles) applied, rolled back with
   `--step=1` and re-applied on local MariaDB, extends `CustomReportBuilderTest` to 6/370
   and `ReportDeliveryTest` to 4/152 for a full suite of 420/13396 across 73 classes on
   SQLite; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; earlier CI run 51948576654 (commit `6cb7415`) passed all four jobs for pass 62; earlier
   CI runs 51942463574 (commit `d8da04c`) passed for pass 61, 51895385805 (commit `e179dd5`)
   passed all four jobs including MariaDB 10.11, and 51838485917 (commit `641ede4`) passed all
   four jobs for passes 56-59.
3. **Accessibility follow-up and UX pass** — pass 23 delivered the keyboard/label/landmark
   baseline, pass 24 added GET filter labels, chart data alternatives and mobile sidebar
   focus trapping, pass 25 labelled all 439 non-GET form controls including inline row
   actions, pass 45 darkened the custom CSS palette/status/border colors to WCAG AA with
   contrast regression tests, and pass 55 labels all 21 modal close buttons and adds PDF
   template contrast/print/semantic-table static checks (K-61/K-40); pass 64 delivers
   mobile-first stacked tables with header-label copying and focusable horizontal scroll
   regions in `app.js`/`app.css` (all non-PDF web tables wrapped; weekly timetable grid opted
   out with `data-no-mobile-table`), pass 65 delivers illustrated, accessible hidden
   empty states across all views plus a permission-filtered school onboarding checklist with
   a labelled progress bar, pass 66 delivers bulk-action toolbars with live selection/
   status regions, labelled checkboxes and keyboard-operable staging controls for marks,
   attendance and invoices (selection submits/rejects server-side with validation), and
   pass 67 delivers CSP-safe early dark-mode bootstrap with accessible light/dark toggles,
   dark CSS/legacy utility/offline/print tokens, dark WCAG AA contrast regression checks and
   theme-aware Chart.js/SVG charts, and pass 68 adds a PDF downloads panel with honest
   queued/failed/expired states and a worker note (no new JS/CSS; existing report-card/
   transcript PDF templates), pass 69 adds filter-preserving roster export actions on
   the Results index plus a landscape roster PDF, and pass 70 adds accessible XLSX/PDF/HTML
   export button groups on the custom report preview/index plus a shared print-friendly
   PDF/HTML report template, and pass 71 adds the snapshot-format selector/status/preview
   labels and format-aware snapshot/delivery copy, leaving real-device visual/keyboard/
   screen-reader verification manual, real-browser/queue-worker PDF download verification
   manual and manual Excel/LibreOffice/Google Sheets/PDF/HTML review plus live SMTP/off-site/
   queue-worker verification of formatted snapshot delivery outstanding (K-66/K-67/K-68);
   complete the manual WCAG 2.1 AA contrast and screen-reader audit, PDF
   visual/print/tagged accessibility, mobile table/empty states, Bootstrap component
   states outside `app.css` and broader focus-management checks.
4. **Performance** - pass 26 delivered grouped result/attendance aggregates, batched
   analytics/promotion evaluation (removing per-student N+1 queries), guardian relation reuse
   and 500-row lazy/streamed report CSV exports with query-budget tests; pass 27 added nine
   composite query-path indexes with schema coverage tests; pass 39 added database queue
   health monitoring and failed-job retry/forget controls; pass 40 added per-school/per-year
   analytics dashboard aggregate caching (`ANALYTICS_CACHE_TTL`, freshness metadata,
   `refresh=1`) with live fallback on cache-store failure; pass 41 added event-driven
   invalidation for normal Eloquent writes; pass 42 caches the API analytics overview
   (`?refresh=1`) and tests cache-store/invalidation failure paths (raw SQL/query-builder
   bulk writes can still lag); pass 43 adds scheduled read-only `queue:health` warnings for
   stale pending/reserved and failed jobs (`oldest_reserved_at`, `--fail-on-warning`);
   pass 44 caches the reports index summary with freshness/refresh while CSV exports remain
   streaming live; pass 45 darkens the custom CSS palette/status/border colors to WCAG AA
   ratios with contrast regression tests; pass 46 adds the MariaDB 10.11 CI `database` job
   for migrations/seeders/full-suite portability. Pass 68 queues report-card/transcript PDF
   generation (`GeneratePdfExportJob`, 1 try, 300 s) into private `local` storage with
   24-hour expiry and daily `pdf-exports:prune` cleanup while receipts/labels/attendance
   PDFs remain synchronous. Pass 69 adds shared analytics-ready demo seeders for two schools
   and dependency-free Excel/PDF transcript roster exports (single-sheet XLSX via
   `ZipArchive`; manual Excel/LibreOffice review remains). Pass 70 adds live XLSX/PDF/HTML
   formats to custom report exports on the existing route (reusing `XlsxWriterService` and a
   shared print-friendly PDF/HTML template); pass 71 makes per-definition snapshot and
   scheduled-delivery formats configurable (CSV default, XLSX/PDF/HTML selectable, reusing
   `XlsxWriterService` and the shared PDF/HTML template for snapshots/deliveries; manual
   Excel/LibreOffice/Google Sheets/PDF/HTML review and live SMTP/off-site/queue-worker
   verification remain K-67/K-68). Remaining work is real-volume
   `EXPLAIN`/workload tuning, worker supervision and horizontal queue scaling (F-41/F-44/F-45).
   Pass 28 added credential/session revocation with no route or schema changes; pass 29
   added recovery-code regeneration with one new web route and no schema changes; pass 30
   added audit CSV export row caps and cursor paging with no route or schema changes; pass 31
   added ZIP/Office archive entry scanning with no route or schema changes; pass 32 added a
   CSP report endpoint with no schema changes; pass 33 added database backup off-site
   uploads with no route or schema changes; pass 34 added CSP report-only rollout and
   trusted-proxy HTTPS detection with no route or schema changes; pass 35 added API token
   expiry (`SANCTUM_TOKEN_EXPIRATION`), `api`-ability enforcement and scheduled pruning
   with no route or schema changes; pass 36 added one application migration and three web
   routes for library renewals, copy status transitions and PDF label sheets; pass 37 added
   six read-only library API v1 routes with no schema or permission changes; pass 38 added
   one application migration for library replacement fee/daily accrual settings and the
   daily `library:accrue-fines` command with no route or permission changes; pass 39 added
   three platform queue web routes and one new permission for database queue health and
   failed-job controls with no schema changes; pass 40 added analytics dashboard aggregate
   caching with no route or schema changes and only the new `ANALYTICS_CACHE_TTL` config key;
   pass 41 added event-driven invalidation with no route, permission, schema or config-key
   changes; pass 42 cached the API analytics overview and added failure-path tests with no
   route, permission, schema or config-key changes; pass 43 added the scheduled read-only
   `queue:health` command and `oldest_reserved_at` reporting with no route, permission,
   schema or config-key changes; pass 44 cached the reports index summary with no route,
   permission, schema or config-key changes (reuses `ANALYTICS_CACHE_TTL`); pass 46 adds a
   MariaDB 10.11 CI `database` job and a connection-independent in-memory SQLite backup test
   with no route, permission, schema or config-key changes; pass 47 adds 6 web routes for the
   exam marks CSV import wizard under the existing `exams.marks` permission with no new
   permission, schema or config-key changes; pass 48 adds 6 web routes for the guardians CSV
   import wizard under the existing `guardians.manage` permission with no new permission,
   schema or config-key changes; pass 49 adds 8 web routes, one migration/table
   (`report_definitions`), one permission (`reports.custom`) and one scheduled command
   (`reports:run-scheduled` daily 02:45) for the custom report builder with no new config/env
   keys or dependencies; pass 50 adds opt-in scheduled snapshot delivery by email attachment
   and/or off-site disk upload via `report_definitions` delivery columns and new
   `config/reports.php` keys `REPORT_OFFSITE_DISK`/`REPORT_OFFSITE_PATH` with no route,
   permission, role or dependency changes; pass 51 adds one migration/table
   (`finance_adjustments`), two web routes under `/finance/adjustments`, one permission
   (`finance.adjust` granted to `finance_officer` plus wildcard admins) and explicit
   manual/refund/scholarship ledger entries with caps and audit but no automatic
   payment/invoice mutation, with no config/env or dependency changes; pass 53 adds 9 web
   routes (exam papers, Aiken import, SCORM/H5P package install/delete/launch/progress and
   tokenised runtime), one migration/three schema units (`exams` paper columns,
   `lms_packages`, `lms_package_attempts`), `ExamPaperAndAikenImportTest` 7/166 and
   `LmsPackagesTest` 9/572 with no permission/role/schedule/config/dependency changes (the
   locally vendored MIT `h5p-standalone` 3.8.2 is a self-hosted front-end asset only);
   pass 54 adds 1 public API route (`GET /api/v1/openapi.json`, `api.v1.openapi`,
   `throttle:api`), `OpenApiSpecification`/`OpenApiController` and
   `OpenApiSpecificationTest` 5/1790 with no schema/permission/role/schedule/config/env/
   dependency changes; pass 55 adds static browser SDK `public/assets/iems-api-client.js`
   and PWA shell files (`manifest.webmanifest`, `sw.js`, `offline.html`, `public/assets/pwa/`,
   `partials/pwa.blade.php`) with `ClientSdkTest` 3/65 and `PwaBaselineTest` 5/93, no new
   routes/schema/permission/role/schedule/config/env/dependency changes.

## Phase 7 — Product expansion (in progress)

- REST/JSON API v1 with Sanctum bearer tokens, versioning, API Resources and portal
  endpoints — **implemented and tested in pass 7** (`ApiV1Test`); pass 35 added expiring
  `api`-scoped tokens (`SANCTUM_TOKEN_EXPIRATION`, default 30 days), `abilities:api`
  enforcement and daily expired-token pruning; pass 37 adds read-only library catalogue,
  circulation and portal loan API endpoints; pass 54 adds a public OpenAPI 3.1.0
  contract at `GET /api/v1/openapi.json`; pass 55 adds a zero-dependency browser SDK and
  PWA static shell; pass 63 adds `POST /api/v1/attendance/sync` (`api.v1.attendance.sync`);
  remaining work is a native mobile app, general offline authenticated data storage and
  push notifications against `/api/v1`.
- OpenAPI 3.1 contract for API v1 — **implemented and tested in pass 54**
  (`GET /api/v1/openapi.json`, public `throttle:api`, generated from registered
  `api.v1.*` routes by `OpenApiSpecification` with route/security/permission/tenant
  metadata and live error/success schema tests).
- Browser API client SDK and PWA static-shell baseline — **implemented and tested in pass
  55** (`public/assets/iems-api-client.js` `IemsApi` 1.0.0 with all 54 operations as
  methods/`operation()`, path/query/body handling, bearer/`X-School-Id` headers,
  `IemsApiError`, timeouts and login/logout token handling; manifest/PNG icons, PWA metadata
  in all 7 layouts, static-only service worker with offline fallback that never caches API or
  authenticated HTML). Pass 63 delivers attendance-only offline capture with conflict-safe
  sync (`POST /attendance/sync`, `POST /api/v1/attendance/sync`, session revisions, retained
  sync submissions, mark-page `localStorage` queue with conflict/failed retention and explicit
  discard; SDK now 55 operations). Remaining: native mobile wrapper, general offline
  authenticated data store, push notifications and manual real-browser PWA/offline
  verification.
- Explicit finance adjustment ledger records for manual corrections and approved
  refunds/scholarships — **implemented and tested in pass 51** (`finance_adjustments`,
  `finance.adjust`, `/finance/adjustments`); entries are explicit ledger records with
  source caps and audits, while automatic payment/invoice mutation and a full double-entry
  general-ledger/accounting module remain future finance enhancements (K-42).
- Exam paper documents and Aiken multiple-choice question import — **implemented and tested
  in pass 53** (private PDF/DOC/DOCX uploads/downloads/deletes with audit; structured
  all-or-nothing Aiken text/`.txt` import up to 500 questions); future expansion could add
  richer exam-authoring formats if required beyond Aiken.
- SCORM 1.2 and H5P lesson package support — **implemented and tested in pass 53**
  (`lms_packages`/`lms_package_attempts`, validated `.zip`/`.h5p` install, sandboxed iframe
  runtime with short-lived token assets, local `h5p-standalone` 3.8.2, honest runtime-only
  progress/audit). SCORM 2004, external LRS/xAPI reporting and package authoring remain out
  of scope.
- Multi-language UI (Amharic/Afaan Oromoo) using Laravel localization.
- Data import wizards for students (pass 13), exam marks (pass 47) and guardians (pass 48)
  are implemented (upload, column mapping, dry-run preview, error report and confirm).
- Custom report builder (pass 49) is implemented for saved school-scoped definitions across
  students, attendance, finance and results with dry-run previews, filtered CSV exports and
  local scheduled snapshots (`reports:run-scheduled` daily 02:45); pass 50 adds opt-in
  scheduled delivery by email CSV attachment and/or off-site disk upload with `.sha256`
  sidecars, honest statuses and audits (real SMTP/remote storage verification remains K-43
  until credentials are supplied); pass 70 adds live XLSX/PDF/HTML formats on the existing
  export route (CSV remains default); pass 71 makes per-definition snapshot and scheduled-
  delivery formats configurable (CSV default, XLSX/PDF/HTML selectable via
  `report_definitions.snapshot_format`, format-aware storage/downloads/attachments/off-site
  checksums and format-change invalidation) with structural/markup tests but manual
  Excel/LibreOffice/Google Sheets/PDF/HTML review and live SMTP/off-site/queue-worker
  verification outstanding (K-67/K-68). Pass 72 adds library circulation, staff attendance
  and staff leave report sources with school-scoped title/staff/status/type/date filters,
  columns/rows and tenant guards; same export/snapshot/delivery paths and manual review
  limits apply (K-67/K-68).
- Offline attendance capture with an offline queue and conflict-safe sync was implemented in pass 63 (`attendance_sessions.revision`, `attendance_sync_submissions`, shared `AttendanceSyncService`, web/API sync endpoints, mark-page `localStorage` queue in `public/assets/attendance-offline.js`); it is attendance-only, per-device/per-account, requires the mark page to already be open (the service worker never caches API or authenticated HTML), and real browser offline/PWA/service-worker behavior requires manual verification. General offline authenticated data storage, push notifications and a native wrapper remain future work.
- Mobile-first table patterns (F-47) were implemented in pass 64: `public/assets/app.js` progressively labels `.table-responsive` tables, marks empty/nested tables appropriately, and adds focusable labelled scroll regions only to horizontally overflowing wrappers; `public/assets/app.css` stacks labelled rows as cards below 768 px and preserves focused touch horizontal scrolling; all non-PDF web tables are wrapped and the weekly timetable grid opts out with `data-no-mobile-table`. `ResponsiveTablesTest` (4/302) covers static rules and rendered markup; real-device visual, keyboard and screen-reader verification remains manual.
- Empty-state illustrations and onboarding checklist (F-48) were implemented in pass 65: the anonymous `<x-empty-state>` component renders decorative `aria-hidden` inline SVG variants (10 variants, no inline styles) and all 122 legacy empty-state blocks across 90 Blade views use it; `SchoolOnboardingService` builds a school-scoped, permission-filtered 7-step setup checklist shown on the school dashboard only when the user has accessible incomplete steps, with an accessible progress bar, completion markers and safe action links. `OnboardingAndEmptyStatesTest` (4/267) covers service/dashboard behaviour and static/rendered markup; real browser/device visual, keyboard and assistive-technology verification remains manual.
- Bulk actions for marks, attendance and invoices (F-49) were implemented in pass 66: marks and attendance stage bulk changes client-side in their existing save forms (with live selection/status regions and labelled checkboxes; locked/published states hide controls), while the invoice register adds a tenant-safe `POST /finance/invoices/bulk` due-date update restricted to unpaid/partial invoices with atomic validation and auditing. `BulkActionsTest` (4/73) covers server behaviour, rendered controls and static JS/CSS hooks; automated local Chrome verified marks staging + save, attendance staging and invoice bulk due-date update + persistence, while attendance save persistence is covered by tests (local demo DB had pending pass 63 migrations) and physical-device/touch/actual screen-reader verification remains manual.
- Dark mode polish (F-50) was implemented in pass 67: external CSP-safe `public/assets/theme.js` is loaded synchronously before CSS through `partials/theme-init` in all 7 HTML layouts, applies stored `iems.theme` or system `prefers-color-scheme` to `html[data-bs-theme]` before paint, follows system/cross-tab changes, syncs accessible `data-theme-toggle` labels/tooltips/sun-moon icons and `meta[name="theme-color"]`, and refreshes Chart.js defaults/instances from CSS tokens (`CHART_COLOR_TOKENS` maps every chart colour literal in all 8 Chart.js views); `app.css` adds light/dark custom properties, dark Bootstrap palette and legacy utility overrides, white-panel exceptions, system-dark offline fallback and print light overrides; the parent results SVG chart uses theme classes; `public/sw.js` cache `v2` precaches `assets/theme.js`; `public/offline.html` remains script-free with `color-scheme: light dark`. `DarkModeTest` (5/229), `AccessibilityTest` (18/2023, dark WCAG AA palette checks) and `PwaBaselineTest` (5/99, cache v2/precache/theme syntax) cover layouts, markup, tokens, contrast, chart mapping and cache behaviour; automated local Chrome verified light/dark rendering, persistence/system fallback, charts, keyboard activation and 375 px overflow, while physical-device and actual screen-reader verification remain manual.
- Queued PDF generation (F-42) was implemented in pass 68: tracked `pdf_exports` rows (`report_card`/`transcript`, `queued|processing|completed|failed`, nullable JSON params, 24-hour expiry) with `PdfExportService`/`GeneratePdfExportJob` (`$tries = 1`, `$timeout = 300`, `failed()` handler) rendering via shared report-card/transcript data builders with DomPDF into private `local` storage (`pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`), auditing `pdf_export.queued/completed/failed`, deleting partial files and storing errors on failure; owner-only tenant-scoped `GET /pdf-exports/{pdfExport}/download`, staff `POST /results/students/{student}/pdf-exports`, parent `POST /portal/parent/children/{student}/pdf-exports` (linked child, report card only, posted type ignored) and legacy synchronous PDF routes; PDF downloads panel on staff/parent results and analytics student dashboard; `pdf-exports:prune` daily 02:40 (`--dry-run`, audit `system.pdf_exports_pruned`). `PdfExportTest` (7/106) covers queue/download/sharing/failure/prune/rendering; full suite 409/13033 across 71 classes; 35 migrations/99 tables/84 models/38 factories/156 views/81 controllers, 10 schedules, no new permissions/roles/dependencies/config/env keys and no API change (still 55 operations). Queued PDFs require a running `php artisan queue:work` worker (tests use `sync`/`Queue::fake()`); finance receipts, library labels and attendance report PDFs remain synchronous; no manual real-browser click-through or real database-queue worker run was performed; CI run `52098582400` on `9e41cd1` verified pass 68.
- Second demo school and roster exports (pass 69): local-only, production-guarded, idempotent `AbadirSecondarySchoolSeeder` and `AbokerSecondarySchoolSeeder` share `SeedsAnalyticsDemoData` for matching historical/current terms, enrollments, exams, attendance, LMS and promotions (manual fixtures, not production data migration); `XlsxWriterService` (`ZipArchive`, single-sheet inline strings) and `ResultService::rosterRows()`/`ResultController::exportRoster()` add filter-preserving `GET /results/roster/export` (`format=xlsx|pdf`) plus Results-index export actions and landscape roster PDF; `DemoSchoolSeedersTest` (2/90), `ResultRosterExportTest` (5/69) and expanded `AttendanceAnalysisTest` (8/183, daily/weekly/monthly/custom PDF exports) cover it. Full suite 417/13231 across 73 classes, 410 routes, 157 views, no schema/permission/role/dependency/config/env/API v1 change; pass 69 CI run `52752073745` on `5df1723` passed all four jobs including MariaDB 10.11 and manual Excel/LibreOffice review of XLSX workbooks remains outstanding.
- Custom report export formats (pass 70): `GET /reports/custom/{definition}/export` now accepts `format=csv|xlsx|pdf|html` (default/empty `csv`, unknown formats 404) under existing `reports.export`/`throttle:exports`; XLSX reuses `XlsxWriterService`, PDF/HTML share `resources/views/reports/custom/pdf/export.blade.php` (landscape A4, filter/row-count metadata, scoped headers, empty state, page-break protection, data-protection footer) and HTML is a self-contained attachment; preview/index views keep CSV and add XLSX/PDF/HTML options; snapshots/scheduled delivery remained CSV-only in pass 70. `CustomReportBuilderTest` (5/292) covers it; full suite 418/13298 across 73 classes, 410 routes, 158 views, no schema/permission/role/dependency/config/env/API v1 change; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice/Google Sheets and PDF/HTML review remains outstanding (K-67).
- Configurable custom-report snapshot and scheduled-delivery formats (pass 71): new migration `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds `report_definitions.snapshot_format` (`string(10)` default `csv` after `schedule`; 36 migrations = 33 application + 3 framework, 99 tables); `ReportDefinition` adds `SNAPSHOT_FORMATS`/`snapshotFormat()`/`snapshotFormatLabel()` (CSV fallback for legacy/unknown values), `ReportBuilderService` adds `formatMeta()` and format-aware snapshot path/generation/download/audit (CSV keeps `writeCsv()`/`definition-{id}.csv`; XLSX via `XlsxWriterService`; PDF/HTML via the shared template), `ReportDefinitionController` validates nullable `snapshot_format`, defaults omitted/blank to the existing format or `csv`, audits it and clears stale snapshot/delivery state on type/filter/format changes, views show the selector/status/preview labels, and `ReportDeliveryService` plus `SchoolNotificationMail`/`EmailManager`/`EmailNotifier`/`SendEmailJob` send format-specific attachment extensions/MIME/body and upload any snapshot format plus `.sha256` sidecar with optional `attachmentMime` defaulting to `text/csv` across retries. `CustomReportBuilderTest` (6/370) and `ReportDeliveryTest` (4/152) cover it; full suite 420/13396 across 73 classes, 410 routes, 158 views, no route/permission/role/schedule/dependency/config/env/API v1 change (still 55 operations); migration applied/rolled back/re-applied on local MariaDB; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice/Google Sheets/PDF/HTML review and live SMTP/off-site/queue-worker verification remain outstanding (K-68).
- Student Excel/XLSX import support (pass 80): dependency-free `App\Services\XlsxReaderService`
  parses `.xlsx` workbooks via PHP `ZipArchive`/DOM/XML (first worksheet via relationships
  or fallback, shared/inline/formula strings, sparse cells, row/column caps, `DOCTYPE` and
  invalid-index rejection, built-in/custom date formats with 1900/1904 systems) with no new
  dependency. `StudentImportService::normalizeUploadContents()` converts XLSX to CSV rows and
  records `source_format`; the existing wizard and legacy `POST /students/import` accept
  CSV/TXT/XLSX with Excel/CSV copy and `Imported N student(s) from Excel|CSV` audit;
  `GET /students/import/template?format=xlsx` returns `students-import-template.xlsx` with the
  same headers/example via `XlsxWriterService`; `config/uploads.php` `student_csv` allows
  `csv`, `txt`, `xlsx` (4 MB unchanged); wizard/index views accept/import CSV or Excel. New
  `XlsxStudentImportTest` 3/79; `StudentImportWizardTest` 5/113; full suite 459/14723 across
  82 classes; no route/schema/model/factory/permission/role/API/OpenAPI/SDK/dependency/env/JS
  change; manual Excel/LibreOffice/Google Sheets review remains K-70.
- Dedicated parent/guardian management (pass 81): new `App\Services\GuardianManagementService`
  (contact normalization/combined validation, global phone uniqueness on create/update,
  verification reset on phone change, primary/emergency link handling, idempotent
  verify/unverify and transactional idempotent parent-portal account provisioning, audited
  `guardian.created|updated|linked|unlinked|phone_verified|phone_unverified|account_created`)
  and `App\Http\Controllers\GuardianController` with 11 web routes under `guardians.*`:
  directory/profile under `guardians.view`, create/update/verify/unverify/account/link/unlink
  under `guardians.manage`, preserving existing `students.guardians.*` contracts. Visibility
  and actions are scoped via `student_guardians` links to current-school students (including
  soft-deleted/merged history); `guardians` remains globally shared without `school_id`;
  archived/merged links are review-only and portal account creation requires a current active
  student link. New views `guardians/{index,create,edit,show}`, sidebar `Guardians` link and
  students-index directory link. New `GuardianManagementTest` 8/341; `AccessibilityTest`
  18/2286; `ResponsiveTablesTest` 4/328; `SecurityHeadersTest` 13/513;
  `OnboardingAndEmptyStatesTest` 4/284; full suite 467/15148 across 83 classes; 436 routes
  (378 web + 55 API v1 + 2 callbacks + 1 CSP report), 170 Blade views, 83 controllers, 42
  migrations, 103 tables, 89 models, 43 factories, 91 permissions, 17 roles and 10 schedules;
  no schema/model/factory/permission/role/API/OpenAPI/SDK/dependency/env/JS change; pass 81
  code commit `64839d8` / docs commit `7be3a87` CI run `53233387260` on `7be3a87` passed all
  four jobs including MariaDB 10.11; guardian UI is automated-test verified only (manual
  browser/screen-reader walkthrough remains K-71).
- Additional custom-report data sources (pass 72): `ReportDefinition::TYPES` adds `library` (Library circulation), `staff_attendance` (Staff attendance) and `staff_leave` (Staff leave); `ReportBuilderService` adds `LOAN_STATUSES`, `STAFF_ATTENDANCE_STATUSES`, `LEAVE_TYPES`, `LEAVE_STATUSES`, `DATE_RANGE_TYPES`, school-scoped filter keys/rules/options and queries/columns/rows for library loans (title, barcode, borrowed/due/returned dates, status, fine, renewals, accrued fine days), staff attendance (date, employee number, name, department, position, status, remarks) and staff leave (employee number, name, department, leave type, start/end dates, inclusive days, status, reason, approved by) with date-range/overlap filtering and filter descriptions; the builder view adds accessible library/staff selectors and shared date-range inputs. `CustomReportBuilderTest` (7/488) covers new sources/filters/validation/tenant isolation; full suite 421/13520 across 73 classes, 410 routes, 36 migrations/99 tables/84 models/38 factories/158 views/81 controllers, no permission/role/schedule/dependency/config/env/API v1/OpenAPI/SDK/JS change; `pint`, `view:cache`/`view:clear`, `git diff --check` clean; pass 72 CI run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four jobs including MariaDB 10.11, and manual spreadsheet/PDF/HTML review plus live delivery verification remain outstanding (K-67/K-68).

## Milestones and exit criteria

| Milestone | Exit criteria | State |
| --- | --- | --- |
| M1 Foundation | App boots, schema migrated, RBAC seeded | Done |
| M2 Tenancy proven | Isolation tests pass | Done |
| M3 Academic workflows | Admission → attendance → SMS outbox tested | Done |
| M4 Assessment integrity | Published-result gating tested | Done |
| M5 Finance integrity | Verified-payment gating tested | Done |
| M6 M&E | Regression training tested | Done |
| M7 Operations | Analytics portable, backups, provider callbacks, PDF tests | In progress (analytics, PDF tests, encrypted DB dumps + files backups, verify/decrypt/restore, backups UI, email channel, throttles, REST API v1, bulk SMS campaign UI/audience filters/scheduling/per-school opt-in and rate controls, portal web online payment initiation, staff attendance lock/correction workflow, two-factor authentication for privileged roles (pass 16, TOTP/recovery codes/web enrolment/API enforcement), credential/session revocation on resets/suspension/password changes and own-2FA-disable token revocation (pass 28), profile recovery-code regeneration (pass 29), audit CSV export row caps and cursor paging (pass 30), ZIP/Office archive entry scanning with entry-count/expansion limits and decompressed EICAR/script/path checks (pass 31), CSP violation report collection with `report-uri`/`report-to`/`Reporting-Endpoints` and a throttled, sanitised, log-only `POST /security/csp-report` endpoint (pass 32), database backup off-site copies for both `db:backup` and `backup:files` through shared `BackupOffsiteUploader` with `BACKUP_OFFSITE_DATABASE_PATH`/`--no-offsite` (pass 33), CSP report-only rollout (`CSP_REPORT_ONLY`) and trusted-proxy HTTPS detection (`TRUSTED_PROXIES`, `config/trustedproxy.php`) (pass 34), API token expiry (`SANCTUM_TOKEN_EXPIRATION`), `api`-ability enforcement (`abilities:api`) and daily `sanctum:prune-expired --hours=24` pruning (pass 35), physical-library renewals, copy status lifecycle and PDF label sheets (pass 36), read-only physical-library/portal APIs (pass 37), library replacement fees and daily overdue accrual via `library:accrue-fines` (pass 38), platform queue health monitoring and failed-job retry/forget controls (`platform.queue.manage`, K-62 remaining limits; pass 39) with scheduled read-only `queue:health` checks every 15 minutes (pass 43), analytics dashboard aggregate caching with freshness/refresh and `ANALYTICS_CACHE_TTL` (pass 40) with event-driven invalidation for normal Eloquent writes (pass 41) and cached API overview/failure-path tests (pass 42) with cached reports index summary/freshness (pass 44, K-63 remaining limits), WCAG AA custom CSS contrast palette and regression tests (pass 45, K-61 remaining limits), MariaDB 10.11 CI `database` job verifying migrations, seeders and full suite (pass 46), exam marks CSV import wizard with dry-run preview and locked/published blocking (pass 47), guardians CSV import wizard with dry-run preview and guardian linking (pass 48), custom report builder with saved definitions, dry-run previews, filtered CSV exports and local scheduled snapshots (pass 49), opt-in scheduled report snapshot delivery by email attachment and off-site disk upload with honest statuses/audits (pass 50), explicit finance adjustment ledger records for manual/refund/scholarship credit-debit entries with caps, tenant validation, audit and no automatic payment/invoice mutation (pass 51), exam paper PDF/DOC/DOCX uploads and Aiken multiple-choice question imports with structured validation and audit (pass 53), SCORM 1.2/H5P lesson package playback via sandboxed iframe with validated manifests/libraries, token-authorised runtime assets, local `h5p-standalone` 3.8.2 and honest runtime-only progress/attempt tracking (pass 53), public OpenAPI 3.1.0 contract at `/api/v1/openapi.json` generated from registered `api.v1.*` routes with security/permission/tenant metadata and live payload schema coverage (pass 54), CI workflow `.github/workflows/ci.yml` passing on GitHub (`astawus/astu` (`main`), signed SMS/payment callback endpoints with sandbox drivers and local simulation commands/fixtures, flag-only reconciliation scheduled hourly, authenticated `IEMSENC2` backup encryption with legacy `IEMSENC1` readable, and `style-src 'self'` CSP with no inline styles in CSP-covered views and passes 23-25 accessibility hardening (skip links, landmarks, focus styles, labels, live regions, sidebar ARIA/dialog/focus trap, GET filter and 439 non-GET form labels; K-61 remaining) - all done; K-43 live SMTP/off-site verification waits on credentials; K-44 closed; K-60 legacy-format/key-loss/manual-restore limits documented (off-site copies now cover both backup commands); K-59 narrowed to proxy configuration/progressive enhancement/escaping/log-only collector gaps; K-55 narrowed to mutable one-invoice-per-loan fines with manual-only payment verification and scheduler-dependent accrual; K-61 accessibility follow-up documented; live provider credential validation pending) |
| M8 Integration live | SMS delivered and payment captured with real credentials | Blocked externally |

## Risks

| Risk | Impact | Mitigation |
| --- | --- | --- |
| Provider credentials unavailable | SMS/payments remain manual | Honest states, adapters, clear runbooks |
| Non-portable SQL added later | New raw queries could break SQLite tests or MariaDB | Keep driver-aware expressions / query builder; pass 46 MariaDB 10.11 CI `database` job runs migrations, seeders and the full suite on MariaDB; verify locally against MariaDB as well |
| Large schools (thousands of students) | Slow list/aggregate pages | Pagination, composite indexes, pass 40 analytics dashboard caching, pass 41 event-driven invalidation for normal Eloquent writes, pass 42 cached API overview with forced failure-path tests, pass 43 scheduled queue health warnings, pass 44 cached reports index summary with freshness/refresh, pass 45 WCAG AA contrast palette/regression tests, pass 46 MariaDB CI verification, pass 47 exam marks CSV import, pass 48 guardians CSV import, pass 49 custom report builder, pass 50 scheduled report delivery, pass 51 finance adjustment ledger records, pass 53 exam papers/Aiken imports and SCORM 1.2/H5P package support and pass 54 public OpenAPI 3.1 contract and pass 55 browser SDK/PWA static shell exist; measure real volume and add workload tuning after measurement |
| Multi-tenant data leak | Severe | Scoped traits + tests; keep new tenant tables covered |
| dompdf memory on large transcripts | PDF failure | Pass 68 queued report-card/transcript PDF generation with tracked `pdf_exports` rows, `GeneratePdfExportJob` (1 try, 300 s timeout), private storage, error capture/partial-file cleanup, 24-hour expiry and daily `pdf-exports:prune`; small receipts/labels/attendance PDFs remain synchronous; queued PDFs require a running queue worker (`php artisan queue:work`) |
