# IEMS — Module Implementation Status

Last verified: 2027-01-02 (feature passes 73-81 - promotion certificates, timetable PDFs, audited exam mark corrections, student registration forms/transfers/re-admission, admission/enrollment certificates with QR/reissues and student ID PDFs, student master register/roster and registration numbers, controlled duplicate detection and record merging, student Excel/XLSX import support, dedicated parent/guardian management) - Test suite: `php artisan test --compact` **467 passed, 15148 assertions** across 83 classes on SQLite locally (pass 81 code commit `64839d8` / docs commit `7be3a87` CI run `53233387260` on `7be3a87` passed all four jobs including MariaDB 10.11; pass 80 code commit `0b05409` / docs commit `76f2061` CI run `53227910767` on `76f2061` passed all four jobs including MariaDB 10.11; pass 79 code commit `d56a98b` / docs commit `5cb20c7` CI run `53184144071` on `5cb20c7` passed all four jobs including MariaDB 10.11; pass 78 code commit `c2e6ce2` / docs commit `023165f` CI run `53175980168` on `023165f` passed all four jobs including MariaDB 10.11; pass 77 docs CI run `53090757970` on `5ddea91` passed; pass 76 docs CI run `53021524453` on `75e42f4` passed; passes 73-75 docs CI run `53019640557` on `b8cbd0a` passed; pass 72 CI run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four jobs including MariaDB 10.11; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11; pass 69 CI run 52752073745 on commit `5df1723` (code commit `4f96dac`) passed all four jobs including MariaDB 10.11; pass 68 CI run 52098582400 on commit `9e41cd1` passed all four jobs including MariaDB 10.11, after pass 68 code commit `96adee5`; prior verified run 52085426243 on commit `ffb8cb8` passed all four jobs for pass 67, prior run 52077830154 on commit `58be45a` passed all four jobs covering passes 63-66 after the CI fix for a random academic-year collision in `OnboardingAndEmptyStatesTest`, run 51948576654 on commit `6cb7415` covered pass 62 with all four jobs, run 51942463574 on commit `d8da04c` covered the pass 61 CI fix with all four jobs, and run 51895385805 on commit `e179dd5` covered pass 60 with 362/11032; run 51838485917 on commit `641ede4` covered passes 56-59); 436 routes (378 web + 55 REST API v1 + 2 provider callbacks + 1 CSP report); 42 migrations (39 application + 3 framework); 103 tables; 91 permissions; 17 roles; 89 models; 43 factories; 170 Blade views; 83 controllers

Status legend:

| Status | Meaning |
| --- | --- |
| **Verified** | Implemented and covered by passing automated tests, or manually verified end-to-end where tests cannot run (e.g. PDF rendering) |
| **Implemented** | Code, routes and views exist and were exercised during development; no dedicated automated test |
| **Partial** | Some routes/UI missing or behaviour intentionally limited |
| **Blocked** | Requires external credentials/services that are not available in this environment |
| **Not started** | No implementation |

## 1. Summary table

| # | Module | Status | Notes |
| --- | --- | --- | --- |
| 1 | Platform / school registration | **Verified** | Provisioning, defaults, duplicate code, authorization tested |
| 2 | Multi-tenancy | **Verified** | List scoping, cross-school 404, platform context, invoice isolation, route-binding isolation tested |
| 3 | Authentication / forced password change / profile / 2FA | **Verified** | Username login, suspended user, forced change, throttling, profile update (name/email/phone + audit) tested; pass 16 adds two-factor authentication: RFC 6238 TOTP, QR provisioning, 8 bcrypt-hashed single-use recovery codes, mandatory enrolment for privileged roles/platform roles (`EnsureTwoFactorEnrollment`), throttled 2FA login challenge, profile setup/confirm/disable, admin reset (`users.manage`, tenant/self/platform guards), API `two_factor_code` with 403/422/throttle and audits (`TwoFactorAuthenticationTest` 19/326); pass 28 adds credential/session revocation (`CredentialRevocationService`) on admin password/2FA resets, suspension and profile password changes, own-2FA-disable token revocation, forced-password logout exemption and counts/audits (`CredentialRevocationTest` 9/67); pass 29 adds password-plus-code throttled profile recovery-code regeneration (`POST /profile/two-factor/recovery-codes`), invalidating old codes and auditing success/failure |
| 4 | RBAC | **Verified** | School roles hold no `platform.*`; finance/teacher/user/staff-viewer boundaries tested; role deletion guard rails tested |
| 5 | Academic structure (7–12) | **Verified** | Years, terms, grades, sections, subjects, classrooms CRUD, validation, audit, delete guards and cross-school 404 tested; grade level validation hard-limited to 7–12 |
| 6 | Admissions / student numbers / duplicates | **Verified** | Admission, duplicate confirmation, guardian, portal accounts tested; pass 76 adds printable registration forms (`students.registration-form`), transfer workflow with history (`student_transfers.destination_school`), closed enrolment/suspended portal account and re-admission history (`student_readmissions`) with status/account restoration and audits (`StudentRegistrationAndTransferTest` 4/66) |
| 7 | Guardians / parent accounts | **Verified** | Phone verification → absence alerts, account provisioning tested; pass 81 adds dedicated parent/guardian management under `/guardians` (`guardians.index`/`guardians.show` under `guardians.view`; `guardians.create`/`store`/`edit`/`update`/`verify`/`unverify`/`account`/`students.store`/`students.destroy` under `guardians.manage`, preserving `students.guardians.*`): global shared guardians scoped through `student_guardians` links to active-school students (including archived/merged review history), contact normalization/combined validation, global phone uniqueness refusal on create, verification reset on phone change, idempotent verify/unverify, transactional idempotent parent-portal account provisioning blocked without a current active link, audited links/unlinks with primary/emergency flags, and review-only archived/merged links (`GuardianManagementTest` 8/341) |
| 8 | Teachers / staff / assignments | **Verified** | Teacher/staff directory CRUD, assignment clash/duplicate/tenant rules and optional account provisioning tested |
| 8b | Student archive / CSV or Excel import / CSV export | **Verified** | Archive soft-delete + portal suspension, legacy CSV/Excel import row/validation handling, CSV export scoping/filtering tested (`StudentRecordsAndAnnouncementsTest`); pass 13 adds the CSV import wizard: upload/template, header mapping, dry-run preview, error report, confirm and legacy import delegation; pass 78 adds nullable per-school unique `students.registration_number` across admission/forms/registration form/import template/export/search/API/OpenAPI with duplicate checks including soft-deleted records (`StudentImportWizardTest` 5/113; `StudentAdmissionTest` 7/72); pass 80 adds `.xlsx` upload/template support through dependency-free `XlsxReaderService` and `XlsxWriterService` in the wizard and legacy route (`XlsxStudentImportTest` 3/79) |
| 8d | Student master register and authoritative roster generation (module 9 / pass 78) | **Verified** | `StudentRosterService` provides the school-scoped authoritative roster over `student_enrollments` (default current/latest academic year; filters by year, grade, section, subject with grade constraint when set, class teacher via `sections.class_teacher_id` with honorifics, gender, enrollment/student status and search; historical and archived soft-deleted students via `withTrashed()`; row/pagination/filter-summary helpers). New `GET /students/roster` and `GET /students/roster/export` (CSV/XLSX/PDF) routes and printable/PDF templates add the master register with student ID, photo, full name, gender, grade, section, guardian phone, registration number and academic status. Attendance mark/store/sync, exam marks/responses/import, results and report-card student queries share the service; attendance `mark()` returns an empty roster without a current year while `store()` rejects non-roster submissions. `StudentRosterTest` 9/373 |
| 8c | Staff attendance / leave requests | **Verified** | Daily register upsert, inactive/future/cross-school rejection, leave validation/approval/rejection, approved leave auto-marks attendance across its date range while skipping locked dates (including overlap updates, colleague/school isolation, rejected-leave no-op), re-review 422, tenant scoping, view-only role; staff attendance register locking (`staff.attendance.lock`, 423 on direct save, 422 re-lock/empty), correction requests on locked dates (`staff.attendance.correct`, locked-only, no-op/duplicate rejection) and approve/reject review (`staff.attendance.approve`, 422 re-review, tenant 404, audit, transactional apply/unchanged on reject) tested |
| 9 | Timetable | **Verified** | Periods and sessions CRUD; section/teacher/classroom overlap rejection, valid slot, removal tested; substitution requests/assignment with regular/substitution conflicts, weekday/year/date rules, pending/assigned states, tenant isolation and audit tested (`TimetableSubstitutionsAndInvigilationTest`); pass 74 adds printable landscape timetable PDFs for staff and linked parents with shared grid data, teacher honorifics and a title legend (`TimetablePdfTest`) |
| 10 | Attendance registers / corrections / locking | **Verified** | Alert test covers submission + correction; school-level SMS suppression, register lock (423/422) and reports tested; pass 63 adds offline capture with conflict-safe idempotent sync (`POST /attendance/sync`, `POST /api/v1/attendance/sync`), session revisions and retained sync submissions (row 92); pass 78 uses the authoritative `StudentRosterService` for mark/sync rosters, returns an empty mark roster without a current year, rejects non-roster submissions and skips non-roster IDs (`StudentRosterTest`) |
| 11 | Absence SMS outbox + test SMS + sandbox/receipts | **Verified** | Idempotency, verified-guardian filter, queue assertions, pending_configuration, disabled toggle tested; Settings test SMS action (`sms.configure`) records `sms.test` outbox/`sms_logs`/audit, reports `accepted`/`sandbox_accepted`/`failed`/`pending_configuration` honestly; sandbox driver (`sandbox:{provider}`, no network), signed delivery-receipt webhook (`POST /sms/callback/{provider}`) with idempotent `delivered` updates, invalid-signature rejection, inbound `sms_logs`, and `sandbox:configure`/`sms:simulate-delivery`/`sms:simulate-bulk` tested (`SmsSandboxWebhookTest`) |
| 12 | SMS live delivery / provider credentials | **Blocked** | No Ethio telecom/Afromessage credentials or authorization; live HTTP adapters tested only with fakes; campaign dispatch uses the provider `sendBulk` contract and is sandbox-verified only (real per-recipient provider credentials still pending K-01) |
| 13 | Examinations lifecycle | **Verified** | draft→submitted→approved→published and immutability tested; invigilation roster roles, active same-school teachers/classrooms, duplicate/single-lead rules, same-date warnings and audit tested ; pass 53 adds private exam-paper upload/download/delete (PDF/DOC/DOCX, section-authorised, audit) and Aiken multiple-choice text/`.txt` import (structured errors, all-or-nothing, max 500, audit); pass 75 adds authorised corrections for published and locked results with mandatory reasons, immutable old/new correction history, result-approval entries and audit logs, raising permissions 89 -> 90 |
| 14 | Item analysis | **Verified** | Pass 56 adds `ItemAnalysisTest` 5/137 covering response entry/auto-scoring, descriptive stats, 27% upper/lower discrimination, point-biserial correlation, distractor counts/percentages, unanswered counts, `<4` marked note, absent/unmarked handling, written mark bounds, section authorization and tenant isolation; `ItemAnalysisService` ignores responses from unmarked students |
| 15 | Report cards / transcripts (PDF) | **Verified** | dompdf views wired; smoke tests assert PDF responses for report cards, transcripts and receipts; visual layout manual |
| 16 | Certificates + public verification | **Verified** | Issuance record + valid/invalid verify pages tested; pass 73 adds auto-populated promotion certificates from published results and applied promotion decisions, single/bulk issuance, PDF output and richer public verification details (`CertificatePromotionTest`); pass 77 adds admission/enrollment certificate types with enrolment snapshots, QR codes on show/PDF, replacement reissue workflow with new verification numbers and `certificate_reissues` provenance/history, public verification of reissued/replacement status and printable student ID card PDFs (`CertificateLifecycleTest` 3/102, `StudentIdCardPdfTest` 1/13) |
| 17 | Promotion / graduation | **Verified** | Apply promote, same-year refusal, graduate tested |
| 18 | LMS courses / lessons / progress | **Verified** | Course create, edit form on course screen, admin-only delete (blocked when enrolled, cleans lesson/assignment/submission files), modules, lessons, completion route; enrolment gating, validation, tenant and permission rules tested ; pass 53 adds SCORM 1.2 `.zip` and H5P `.h5p` lesson packages with manifest validation, sandboxed iframe playback, token-authorised runtime assets and honest runtime-only progress/attempt tracking; pass 57 adds explicit publication approval (`draft`/`archived` → `pending` → reviewer `approve` to `published` or `reject` back to draft with required note; `unpublish` archives while keeping enrolments), approval metadata/audit, status filter and reviewer-only `lms.courses.publish` (removed from instructor) tested |
| 19 | LMS assignments | **Verified** | Create/submit, outsider 403, student grading forbidden, teacher grading, graded replacement 422, validation tested |
| 20 | LMS quizzes | **Verified** | MCQ/true-false/short-answer creation validation, auto-grading, attempt limit, other-student 403 tested |
| 21 | LMS library / materials | **Verified** | Upload, download, count, cross-tenant 404 tested |
| 22 | LMS discussions / course certificates | **Verified** | Course-scoped threads/replies, moderator hide/restore, announcement flag, participant/draft/hidden rules, auto-issued course certificate (`CRS-` number + code) and verification tested |
| 23 | Internal messaging | **Verified** | Thread scoping, participant read/read_at, reply, cross-school 404, recipient list filtering tested; pass 11 adds school-scoped searchable message oversight list (`messages.oversight`, principal + school_admin) with moderator thread access and tenant isolation tested (`AdministrationSurfacesTest`); pass 57 restricts recipients via `MessageRecipientService` (students → assigned teachers/instructors; teachers/instructors → colleagues + authorized students/guardians; parents → children's teachers + oversight; oversight roles school-wide) and enforces disallowed/inactive recipient rejection, read-only audited oversight viewing and participant-only replies tested |
| 24 | Fee types / structures / invoice generation | **Verified** | Fee screens with create/edit/delete for fee types and structures, tenant-scoped validation, delete guards (type with structures, structure with invoices), audit; bulk invoice generation (grade-specific/school-wide structures, inactive year/structure/school isolation, existing skip, inactive/withdrawn student skip, re-run/no-structure warnings, audit) tested; pass 59 adds admission/tuition/registration/examination/laboratory/library/transport/boarding/uniform/lms/other categories, fee-structure effective dates, separated LMS/optional-course billing, exemptions, discounts/scholarships and exemption CRUD (rows 85-86) |
| 25 | Payments + verification + receipts | **Verified** | Pending→verified, balance recalculation, receipt number, duplicate provider transaction ID rejection per school/method (validation + unique index), rejected-payment reference release (clears only the transaction ID, audit + UI, freed ID reusable) tested |
| 26 | Portal payment submission | **Verified** | Student ownership, pending payment and duplicate transaction ID validation tested; portal invoice pages also show online gateway state/reason and web initiation routes create pending-only payments (`SBX-...` in sandbox, audit, ownership/paid/balance guards, no HTTP in sandbox) tested |
| 27 | Refunds / scholarships | **Verified** | Refund requests against verified payments with reserved balance, approve/reject by `finance.refund`; scholarship records (percent/fixed, optional fee type/year, toggle, delete); administrative records only, no automatic ledger/invoice mutation — tested. Pass 51 adds explicit adjustment ledger records (`finance_adjustments`, `finance.adjust`) that can reference approved refunds/active scholarships without mutating payments, receipts, refunds, scholarships or invoice balances/status |
| 28 | Online payment gateways / callbacks / reconciliation | **Partial** | Implemented and locally tested: `PaymentGateway` contract, `PaymentManager`, `HttpPaymentGateway` (generic configurable live adapter), `SandboxPaymentGateway` (`SBX-...`, no network), pending-only portal initiation on both web invoice pages and API portal endpoints, signed callback webhook (`POST /payments/callback/{provider}`) with `payment_webhooks` persistence + unique dedupe + quarantine + matching pending payments without verifying, `payments:reconcile` flag-only hourly job, `sandbox:configure`/`payments:simulate-callback` + fixtures (`PaymentSandboxWebhookTest`). Live merchant credentials and official provider-specific wire formats/signature schemes are still pending (K-03) |
| 29 | Analytics dashboards | **Verified** | Passes 40-44 move dashboard/API overview/reports index aggregates into `AnalyticsSummaryService` with per-school/per-year TTL caching (`ANALYTICS_CACHE_TTL` default 300 s; `0` disables), computed-at/cached freshness metadata, `?refresh=1` manual recompute, live-compute fallback on cache-store failure, cached dashboard arrays and event-driven invalidation for normal Eloquent writes via `AnalyticsCacheInvalidator` (per-school generation key; pass 42 adds `Course`, 18 models; raw SQL/query-builder bulk writes can still lag); `/api/v1/analytics/overview` is cached with `data.cached`/`generated_at` and optional `?refresh=1`; pass 44 caches the reports index summary with freshness/refresh while CSV exports remain streaming live/uncached; driver-aware month grouping runs on SQLite and MariaDB; pass 26 batches result/attendance aggregates for risk scoring and eager-loads sections; dashboard/API/reports aggregates tested (`AnalyticsAndReportsTest`, `AnalyticsCachingTest` 11/153 incl. forced cache-store failures; K-63 narrowed) |
| 29b | Educational indicators management | **Verified** | School-scoped CRUD with unique code per school, unit/data-quality validation, search/filter, audit and cross-school 404 tested |
| 30 | Regression (predictive) model | **Verified** | Dataset, training, persistence, insufficient-data refusal tested |
| 31 | Reports / CSV export | **Verified** | School reports index (pass 44 caches the index summary with freshness/refresh; CSV exports remain live) + CSV student/attendance/finance/results exports streamed in 500-row lazy chunks with eager-loaded relations (pass 26); permissions/404 and query-stability tested |
| 32 | Announcements | **Verified** | CRUD, audience/date/public visibility rules, audit, tenant boundaries and public site display tested; published announcements also fan out in-app notifications by audience/school (author excluded, draft→published only), tested (`NotificationInboxTest`) |
| 33 | Public site | **Verified** | Active-school filtering, inactive 404, verify pages (certificates and course certificates) tested |
| 34 | User management / roles UI | **Verified** | Create/update/reset/status/self-suspend, role create/permissions/guarded deletion (system, platform, assigned-user blocks), cross-school/platform restrictions, and pass 16 admin two-factor reset (`POST /users/{user}/reset-two-factor`, `users.manage`, self-reset refusal, platform-admin-only guard for platform-admin targets, tenant scoping, 2FA badge/Reset 2FA UI, `user.two_factor_reset` audit) tested; pass 28 revokes target database sessions/remember token/API tokens on password reset, 2FA reset and suspension (status toggle or update), refuses self-suspension via update with 422 and records revoked counts in audits (`CredentialRevocationTest` 9/67) |
| 35 | Settings / integrations | **Verified** | School settings including student number format (preview, validation, locked after issuance), bulk SMS campaign switch/max recipients/daily limit, SMS and email templates, test SMS action, test email queueing, recent SMS log, encrypted integration config, disabled vs live provider resolution tested; pass 11 adds platform settings (`/platform/settings`, `system_settings`: platform name in titles, support contacts, maintenance notice banner, audit), finance payment instructions (`/finance/settings`, shown on portal invoices, audit) and message oversight (`/messages/oversight`) tested (`AdministrationSurfacesTest`); heavy endpoints throttled |
| 36 | Audit log | **Verified** | Entries asserted for admission, promotion, settings, email, backups; viewer school-scoping/filtering tested; pass 17 adds filtered CSV export (`GET /audit/export`, `audit.export`, `throttle:exports` 10/min, tenant-scoped/platform-wide, formula neutralisation, `audit.exported` audit) and `audit:prune` retention command (config 365 days/min 30, `--dry-run`/`--days`/`--force`, chunked deletion, `system.audit_pruned` audit, daily 02:15); pass 30 caps exports (`AUDIT_EXPORT_MAX_ROWS` default 10000) with `limit`/`after_id` cursor paging and truncation headers; tested in `AuditLogExportAndRetentionTest` (8/117) |
| 37 | Error pages | Implemented | 403/404/419/429/500/503 views; 404/403/422/429 asserted in tests |
| 38 | Automated backups | **Verified** | Database `db:backup` (MySQL/MariaDB `mysqldump` manually verified locally, SQLite `VACUUM INTO` tested; encrypts dumps by default into `.sql.enc`/`.sqlite.enc` with authenticated `IEMSENC2` AES-256-GCM frames and `.sha256` sidecars, legacy `IEMSENC1` readable, `--no-encrypt` opt-out, pass 33 optional off-site upload of dump + sidecar with `--no-offsite`) + encrypted/checksummed `backup:files` archives (`IEMSENC2`), optional off-site upload, `backup:verify`/`backup:decrypt`/`backup:restore-files`, retention, schedules and platform-only `backups.manage` list/download screen tested; remaining legacy-format/key-loss/restore/unverified-bucket limits recorded as K-60/K-43 |
| 39 | REST/JSON API v1 | **Verified** | Laravel Sanctum bearer tokens (pass 35: `SANCTUM_TOKEN_EXPIRATION` default 43200 minutes, login tokens carry `api` ability + explicit `expires_at` returned in login JSON, `abilities:api` middleware enforces the ability, expired tokens 401, daily `sanctum:prune-expired --hours=24`), `/api/v1` (55 routes after pass 63 adds `POST /api/v1/attendance/sync`), login/logout/logout-all/token management, school context + tenant isolation (`X-School-Id` for platform admins), permission middleware on every resource route, rate limiters (`api` 60/min, `api-auth` 5/min, `api-two-factor` 5/min per user+IP for failed 2FA), 15 API Resources, pass 16 2FA login enforcement (`two_factor_code` required for 2FA-enabled accounts, 403 for unenrolled privileged accounts, 422 validation errors, `two_factor_enabled`/`two_factor_enrollment_required` fields), student/parent portals, finance record/verify/reject/release + pending-only online initiation, SMS outbox/logs, analytics overview, pass 37 read-only library catalogue/circulation endpoints and student/linked-child library-loan listings; tested in `ApiV1Test` (16 tests/161 assertions), `LibraryCatalogueAndLendingTest` (8/438) and `TwoFactorAuthenticationTest`; pass 54 adds public `GET /api/v1/openapi.json` (`api.v1.openapi`, `throttle:api`, no auth/tenant) serving the OpenAPI 3.1.0 contract built by `OpenApiSpecification` (row 80); pass 55 adds the zero-dependency browser SDK `public/assets/iems-api-client.js` (`IemsApi` 1.0.0) covering all 54 operations (now 55 after pass 63 adds `attendanceSync`) with no route or payload changes (row 81); pass 63 adds `POST /api/v1/attendance/sync` (row 92) |
| 40 | Email notifications | **Verified** | School-scoped email templates, `EmailNotifier`, queued `SendEmailJob` with 3 attempts, honest `EmailLog` statuses (`queued`/`sending`/`sent`/`failed`/`unconfigured`), settings test email and recent log tested; real SMTP delivery requires configured transport |
| 41 | Bulk SMS campaigns (F-18) | **Verified (sandbox/provider-contract)** | Campaign composer/history/detail (`sms.campaigns.*`), audiences parents/teachers/staff/students with grade/section/guardian-scope/verified/status filters, phone dedupe/counters, GSM-7/UCS-2 segment calculator, draft save/delete, scheduling (`scheduled` status, `scheduled_at`, early dispatch/cancel, every-minute `sms:dispatch-scheduled` with deferral/failure_reason), per-school campaign switch/max-recipients/daily limit (`SmsCampaignLimits`, Settings `settings.manage`, preview limits), `SmsCampaignService` + `SendSmsCampaignJob` chunked `sendBulk` dispatch into `notification_outbox` (`sms.campaign`), honest `dispatched`/`failed`/`pending_configuration` statuses, sandbox `sandbox_accepted` + signed-receipt `delivered`, RBAC (`sms.campaigns` + `sms.view`), tenant isolation tested (`SmsCampaignTest` 16/316). Live provider delivery still blocked (K-01) |
| 42 | In-app notifications / inbox (F-26) | **Verified** | Framework `notifications` database inbox (K-09 closed): `AbsenceRecordedNotification`, `AnnouncementPublishedNotification`, `PaymentVerifiedNotification`, `PaymentRejectedNotification` + `NotificationService` triggers on register absence save (respects school switch, linked active same-school student/guardian users, dedupe per session/student), published announcements (audience scoping, author excluded, no edit duplicates) and finance verify/reject (linked portal accounts, pending payments silent, dedupe per payment/status); `/notifications` inbox for any authenticated user with unread badge, filter, mark read/read-all, ownership 404s and safe internal deep links tested (`NotificationInboxTest` 4/81). Local in-app only; no external delivery claim and no new permission |
| 43 | Student CSV/Excel import wizard (F-28, pass 13; XLSX pass 80) | **Verified** | `StudentImportController` + `StudentImportService` behind `students.import`: `GET /students/import` upload + academic-year selector, `GET /students/import/template` CSV template (pass 80 `?format=xlsx` returns `students-import-template.xlsx` with the same headers/example via `XlsxWriterService`), `POST /students/import/analyze` private school/user token storage + CSV/TXT/XLSX normalization + BOM stripping + header alias auto-mapping, mapping validation (duplicate/missing required fields), `POST /students/import/preview` dry-run with row validation, capacity check and 25-row sample, `POST /students/import/confirm` preview-gated transactional import of valid rows with guardian linking (unverified primary), confirm-time capacity re-check, temp-state deletion and `student.imported` audit (with `source_format` and Excel/CSV message), `GET /students/import/{token}/errors` CSV error report; token ownership/school 404s and legacy `POST /students/import` CSV/XLSX delegation tested. Pass 78 adds `registration_number` template column/example/aliases, trimmed mapping, per-school uniqueness checks including trashed rows and in-file duplicate tracking (`StudentImportWizardTest` 5/113). Pass 80 adds dependency-free `XlsxReaderService` (`ZipArchive`/DOM; first worksheet via relationships/fallback, shared/inline/formula strings, sparse cells, row/column caps, DOCTYPE/XML rejection, built-in/custom date formats and 1900/1904 systems), `StudentImportService::normalizeUploadContents()` returning normalized CSV plus `source_format`, format-aware wizard copy and `.csv,.txt,.xlsx` acceptance, and `student_csv` profile extensions `csv`, `txt`, `xlsx` (4 MB unchanged) (`XlsxStudentImportTest` 3/79) |
| 44 | Physical library catalogue / lending (F-30, renewed pass 36; API pass 37; replacement fee/daily accrual pass 38) | **Verified** | `LibraryTitle`, `LibraryCopy`, `LibraryLoan` and `library_titles`/`library_copies`/`library_loans` tables; catalogue browse/search/filter (any `lms.view`), staff management (`library.catalogue.manage`: title/copy CRUD, configurable `loan_days`/`max_renews` (0-10, default 2)/`fine_per_day`/`replacement_fee` (0-100000, default 0)/`accrue_fines_daily` (default false), school-unique uppercase or auto-generated barcodes, deletion guards, tenant 404s, audits), dependency-free pure-PHP Code 128B barcode + QR (`IEMS:CP:{copyId}`) SVG labels and pass 36 DomPDF A4 label sheets (`GET /library/labels`, all copies or one `title_id`, empty/cross-school 404); circulation (`library.loans.manage`: barcode/QR issue to active same-school students, one active loan per title per student, transactional copy locking, overdue display, idempotent return, pass 36 renewals `POST /library/loans/{loan}/renew` while active/non-overdue within `max_renews` extending `due_date` by `loan_days`, late fine `days_late * fine_per_day` creating/updating an unpaid/partial `library_fine` invoice via `FinanceService::nextInvoiceNumber` awaiting manual finance verification); pass 36 manual copy status lifecycle (`POST /library/copies/{copy}/status` for `available|lost|damaged|withdrawn`; direct `on_loan` rejected; return required before damaged/withdrawn; marking an on-loan copy lost closes the loan as `lost` with `lost_at`/`lost_by` and invoices overdue days plus pass 38 `replacement_fee`; lost copies restorable to `available`); pass 37 read-only API v1 title/copy catalogue (`lms.view`) and loan circulation (`library.loans.manage`) plus student/linked-child portal loan listings with computed overdue/estimated-fine/renew fields and read-only linked fine invoice; pass 38 daily overdue accrual via `library:accrue-fines --school= --dry-run` (scheduled daily 02:00, updates same invoice/in `accrued_fine_days`, preserves verified payments) and new title/loan resource fields; finance invoice filter/create/show support for `library_fine`; tested in `LibraryCatalogueAndLendingTest` (10 tests / 525 assertions) |
| 45 | Two-factor authentication (F-34, pass 16, recovery-code regeneration pass 29) | **Verified** | Pure-PHP `Totp` (RFC 6238 SHA-1, 6 digits, 30 s, ±1 step) + `TwoFactorService` (encrypted secret/recovery codes, 8 one-time bcrypt-hashed recovery codes, replay protection, recovery-code regeneration); `users` 2FA migration; privileged roles/platform roles must enrol via web (`EnsureTwoFactorEnrollment`); `/two-factor/challenge` sign-in step; `/profile/two-factor` setup/confirm/disable/regenerate recovery codes; admin reset; API 403/422/enforcement; audits; tested in `TwoFactorAuthenticationTest` (19 tests / 326 assertions) and `ApiV1Test`; pass 28 revokes API tokens when non-privileged users disable own 2FA (keeping browser session) and revokes sessions/remember token/API tokens on admin 2FA reset (`CredentialRevocationTest` 9/67) |
| 46 | Audit log export and retention (F-36, pass 17; row cap/cursor pass 30) | **Verified** | `GET /audit/export` (`audit.export`, `throttle:exports` 10/min) streams filtered CSV with tenant scoping, formula-injection neutralisation, `audit.exported` audit, `AUDIT_EXPORT_MAX_ROWS` row cap (default 10000), optional `limit`/`after_id` cursor paging and `X-IEMS-Export-Limit`/`X-IEMS-Export-Truncated`/`X-IEMS-Export-Next-After-Id` headers; `audit:prune` deletes entries older than `AUDIT_RETENTION_DAYS` (default 365, min 30 unless `--force`), supports `--dry-run`/`--days`, audits `system.audit_pruned`, scheduled daily 02:15; Export CSV button and cap note on audit screen; tested in `AuditLogExportAndRetentionTest` (8 tests / 117 assertions) |
| 47 | File upload safety and scanning (F-38, pass 18; archive entry scanning pass 31) | **Verified** | `config/uploads.php` profiles (`student_photo`, `school_logo`, `library_material`, `lesson_material`, `assignment_attachment`, `assignment_submission`, `student_csv`), `UploadService` + `ValidUpload` rule enforce extension/size/filename/content signatures and UUID storage with canonical MIME; `UploadScanner` built-in EICAR/script-tag checks, decompressed ZIP/Office entry scanning (EICAR/script tags, blocked entry extensions, unsafe paths, nested archives, encrypted entries, `max_archive_entries`/`max_archive_uncompressed_kb` limits) plus fail-closed optional external scanner; applied to student photo/CSV import, CSV wizard analyze, school logo, LMS library/lesson/assignment/submission uploads; scanner blocks audited `security.upload_blocked`; tested in `FileUploadSafetyTest` (8 tests / 121 assertions) |
| 48 | Browser security headers and CSP (F-39, pass 19; `style-src 'self'` pass 22; report collection pass 32; report-only/trusted proxies pass 34) | **Verified** | Global `SecurityHeaders` middleware (plus exception-rendered responses) sends a per-request nonce CSP (`script-src 'self' 'nonce-...'` with no script `unsafe-inline`/`unsafe-eval`, `style-src 'self'` with no `unsafe-inline`, `default-src 'self'`, `object-src 'none'`, `frame-ancestors 'none'`, `base-uri 'self'`, `form-action 'self'`, `img-src 'self' data:`, self fonts/connect/media/worker/manifest), `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `X-Permitted-Cross-Domain-Policies`, and HTTPS-only HSTS; all inline Blade handlers replaced by `data-*` attributes handled by `public/assets/app.js`; inline scripts use `nonce="@cspNonce"`; pass 22 moved all inline styles in CSP-covered views to `public/assets/app.css` classes; pass 32 adds `report-uri`/`report-to`/`Reporting-Endpoints` and the throttled, sanitised, log-only `POST /security/csp-report` collector (`config/security.php`, daily `csp` log channel); pass 34 adds `CSP_REPORT_ONLY` (`security.csp.report_only`, emits `Content-Security-Policy-Report-Only` when enabled) and `TRUSTED_PROXIES` (`config/trustedproxy.php`) so trusted proxy forwarded HTTPS enables HSTS while untrusted spoofing is ignored; pass 53 adds a CSP/frame profile for the sandboxed package runtime; tested in `SecurityHeadersTest` (13 tests / 445 assertions) |
| 49 | Role-aware dashboard routing (2026-12-19 fix) | **Verified** | `User::dashboardRoute()` now returns the route names actually defined in `routes/web.php` (`platform.dashboard`, `school.dashboard`, `teacher.dashboard`, `student.dashboard`, `parent.dashboard`) instead of undefined `dashboard.*` names that broke `/dashboard` after login; redirect and target rendering tested for every role family in `DashboardRoutingTest` (5 tests / 55 assertions) |
| 50 | Accessibility and keyboard navigation (F-46, pass 23, follow-ups passes 24-25, labels pass 36, contrast pass 45) | **Partial (baseline hardened)** | Skip links + focusable `main#main-content` in all 7 HTML layouts, labelled sidebar/public nav landmarks, `aria-current="page"` on active sidebar links (46), labelled account/notification controls, mobile sidebar `aria-controls`/`aria-expanded` updated by `app.js`; pass 24 adds modal dialog semantics (`role="dialog"`/`aria-modal="true"`) with focus moved inside, Tab/Shift+Tab focus trap and focus restoration on Escape/toggle/overlay close; decorative icons `aria-hidden` across Blade views (868 static icons + dynamic), table `th` `scope="col"` (524 headers), accessible name on the icon-only library delete button, labelled public verify input, `role="status"`/`role="alert"` flash/validation with `aria-atomic`, skip-link/focus-visible/reduced-motion CSS in `app.css`; pass 24 adds explicit `aria-label` names to all 87 GET filter controls (40 views) and chart `role="img"`/names/`aria-describedby` data tables (`monthChartData`, `dailyBreakdown`); pass 25 adds `aria-label` names to 439 previously unlabelled non-GET form controls across 45 views (407 label-derived + 32 inline row/modal/dynamic context labels; every non-GET control labelled including one pre-existing `<label for>` radio); pass 36 adds accessible labels for the new library renew/status controls; pass 45 darkens low-contrast custom CSS colors (`--iems-accent` `#2563d9`, `--iems-muted` `#566375`, `.nav-section` `#8fa5ba`, `.stat-icon.green` `#117a46`, `.stat-icon.amber`/`.badge-soft.amber` `#8a5708`, `.form-control`/`.form-select` border `#7f8da0`) and adds two CSS contrast regression tests (custom text/badge/stat-icon palette ≥4.5:1; form borders ≥3:1 on white/page background); pass 55 adds `aria-label="Close"` to all 21 modal `.btn-close` buttons and PDF template static checks for language/title, WCAG AA contrast, `@page` margins, page-break protection, repeating headers and scoped table headers; tested in `AccessibilityTest` (17 tests / 1701 assertions); remaining manual WCAG/contrast/Bootstrap-component-state/screen-reader and PDF visual/accessibility limits in K-61/K-40 |
| 51 | Query efficiency and streamed report exports (F-44 partial, pass 26) | **Verified (batch/streaming baseline)** | `ResultService::averagesForStudents()`/`attendanceRatesForStudents()` grouped SQL aggregates preserve year/term filters and `TenantContext` exam/session scoping; `AnalyticsController` risk scoring and `PromotionController` review/bulk approval use batched aggregates, eager-loaded sections, preloaded promotion records and grade-level map; `Student::primaryGuardian()` reuses eager-loaded guardians; `ReportController` streams all four school CSV exports with `lazy(500)`/`lazyByIdDesc(500)` and eager-loaded relations; tested in `QueryEfficiencyTest` (4 tests / 25 assertions; pass 40 requests `refresh=1`), `ExamResultsTest` (4/41) and `PromotionTest` (4/28); pass 41 adds event-driven analytics cache invalidation for normal Eloquent writes; pass 42 caches the API overview and covers cache-store/invalidation failure paths; pass 44 caches the reports index summary while CSV exports remain live; remaining real-volume index tuning, worker supervision and queue scaling tracked as F-41/F-44/F-45 |
| 52 | Query-path composite indexes (F-44 partial, pass 27) | **Verified** | Migration `2026_12_19_184145_add_query_path_indexes.php` adds nine composite B-tree indexes for enrolment/exam/result, attendance, invoice, payment and audit filters; removes redundant MariaDB FK-leading single-column indexes where composites exist and recreates a supporting FK index before rollback; tested in `QueryIndexCoverageTest` (1 test / 18 assertions); pass 41 adds event-driven analytics cache invalidation for normal Eloquent writes; pass 42 caches the API overview and covers cache-store/invalidation failure paths; pass 44 caches the reports index summary; remaining real-volume EXPLAIN/workload tuning, worker supervision and queue scaling tracked as F-41/F-44/F-45 |
| 53 | Credential and session lifecycle revocation (pass 28) | **Verified** | `CredentialRevocationService` deletes stored database sessions (optionally keeping the current id), rotates `remember_token` and revokes Sanctum tokens inside a transaction; wired into admin password reset, admin 2FA reset, suspension (status toggle or update-to-suspended) and profile password change (regenerates current session, revokes other sessions/tokens), own-2FA-disable (tokens only, keeps browser session); `EnsurePasswordIsCurrent` allows logout while password change is pending; audits/flash report revoked counts; tested in `CredentialRevocationTest` (9 tests / 67 assertions); no routes, permissions, roles, schema or views changed |
| 54 | Two-factor recovery-code regeneration (pass 29) | **Verified** | `TwoFactorService::regenerateRecoveryCodes()` replaces 8 bcrypt-hashed recovery codes while preserving the TOTP secret; `POST /profile/two-factor/recovery-codes` requires `current_password` plus valid TOTP or remaining recovery code (replay/consumption semantics via `TwoFactorService::verify()`), throttles failed codes at 5 attempts/60 s per user+IP (`two-factor-regenerate:`), refuses accounts without enabled 2FA, flashes new codes once and audits success/failure; `/profile/two-factor` exposes the form including for privileged accounts; tested in `TwoFactorAuthenticationTest` (19 tests / 326 assertions); 1 new web route (329 total), no permissions/roles/schema changes |
| 55 | Audit CSV export row cap and cursor paging (pass 30, K-57 partial) | **Verified** | `config/audit.php` `export_max_rows` from `AUDIT_EXPORT_MAX_ROWS` (default 10000, floor 1); `GET /audit/export` validates `limit` (`1..cap`) and `after_id` (>=0), fixes the snapshot upper bound before writing `audit.exported`, streams matching rows ordered by id up to `limit`, returns `X-IEMS-Export-Limit`/`X-IEMS-Export-Truncated`/`X-IEMS-Export-Next-After-Id` (when truncated) and records `limit`/`after_id`/`truncated`/`next_after_id` in the audit row; audit screen displays the configured cap; tested in `AuditLogExportAndRetentionTest` (8 tests / 117 assertions); no routes/permissions/roles/schema changes |
| 56 | ZIP/Office archive entry scanning (pass 31, K-58 narrowed) | **Verified** | `UploadScanner` detects ZIP/Office Open XML magic, opens archives fail-closed, enforces `uploads.limits.max_archive_entries` (default 1000) and `max_archive_uncompressed_kb` (default 102400) against declared and streamed sizes, rejects encrypted entries, nested ZIPs, unsafe paths and blocked script/executable entry extensions/segments, and scans each decompressed entry in 64 KB chunks for EICAR/script tags; blocked scans audited `security.upload_blocked`; tested in `FileUploadSafetyTest` (8 tests / 121 assertions); no routes/permissions/roles/schema/views changes |
| 57 | CSP violation report collection (pass 32, K-59 narrowed) | **Verified** | `SecurityHeaders` emits `report-uri /security/csp-report`, `report-to csp-endpoint` and `Reporting-Endpoints` on every response; `POST /security/csp-report` (`security.csp-report`, outside web/API middleware, no session/CSRF/tenant context, `throttle:csp-reports` 60/min/IP) accepts legacy `application/csp-report` and `application/reports+json` batches, ignores non-CSP report types, rejects unsupported types (415), malformed payloads (400) and bodies over 65536 bytes or batches over 20 entries (413), sanitises/caps whitelisted fields and logs `csp.violation` to the daily `csp` channel with no DB/audit writes (204); settings in `config/security.php`; tested in `SecurityHeadersTest` (11 tests / 396 assertions); 1 new route, no permissions/roles/schema/views changes |
| 58 | Database backup off-site copies (pass 33, K-60 narrowed) | **Verified** | Shared `BackupOffsiteUploader` streams the archive and `.sha256` sidecar to `BACKUP_OFFSITE_DISK` for both backup commands; `db:backup` uploads encrypted/plain dumps under `BACKUP_OFFSITE_DATABASE_PATH` (default `backups/database`, `--no-offsite` skips) after local creation/pruning/audit, auditing `system.backup_uploaded` on success and `system.backup_offsite_failed` on failure while keeping the local backup and returning failure; `backup:files` keeps `BACKUP_OFFSITE_PATH`; tested in `DatabaseBackupTest` (12 tests / 133 assertions) and `FilesBackupTest` (3 tests / 69 assertions); no routes/permissions/roles/schema/views/dependency changes |
| 59 | CSP report-only rollout and trusted proxy HTTPS detection (pass 34, K-59 narrowed) | **Verified** | `security.csp.report_only` from `CSP_REPORT_ONLY` (default false) makes `SecurityHeaders` clear any CSP header and emit `Content-Security-Policy-Report-Only` with the same policy/nonce/reporting directives when enabled (including exception responses), while `Reporting-Endpoints` stays set; new `config/trustedproxy.php` reads `TRUSTED_PROXIES` (comma-separated proxy IPs; empty means none) for Laravel's global `TrustProxies` middleware so configured proxies forwarding `X-Forwarded-Proto: https` trigger HSTS and untrusted spoofed headers are ignored; tested in `SecurityHeadersTest` (13 tests / 427 assertions); no routes/permissions/roles/schema/views/dependency changes |
| 60 | API token expiry, ability enforcement and pruning (pass 35) | **Verified** | `config/sanctum.php` reads `SANCTUM_TOKEN_EXPIRATION` (minutes, default 43200 = 30 days; `0` disables) into `sanctum.expiration`; login issues tokens with ability `api` and explicit `expires_at` returned in the login JSON; `CheckAbilities` is aliased as `abilities` in `bootstrap/app.php` and applied as `abilities:api` to the authenticated API group so tokens missing `api` receive 403 (expired tokens 401) without bypassing role/tenant authorization; `sanctum:prune-expired --hours=24` is scheduled daily at 02:30 in `routes/console.php`; tested in `ApiV1Test` (16 tests / 161 assertions); no routes/permissions/roles/schema/views/dependency changes |
| 61 | Library renewals, copy status lifecycle and PDF label sheets (pass 36, K-55 narrowed) | **Verified** | Migration `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables` adds `library_titles.max_renews` (default 2) and `library_loans.renewal_count`/`last_renewed_at`/`lost_at`/`lost_by`; `LibraryService::renewLoan()` renews active non-overdue loans within the title limit, extending `due_date` from the current due date by `loan_days` and auditing `library.loan_renewed`; `LibraryService::updateCopyStatus()` handles staff-settable `available|lost|damaged|withdrawn` (rejects direct `on_loan`, requires returns before damaged/withdrawn, closes an on-loan copy marked lost as `status=lost` with `lost_at`/`lost_by` and an unpaid `library_fine` invoice for overdue days; lost copies restorable to `available`) and audits `library.copy_status_changed`/`library.loan_marked_lost`/`library.fine_invoiced`; new web routes `POST /library/loans/{loan}/renew`, `POST /library/copies/{copy}/status`, `GET /library/labels` (DomPDF A4 Code 128B + QR labels for all copies or one `title_id`; cross-school/empty 404); `library/pdf` excluded from CSP style scan; tested in `LibraryCatalogueAndLendingTest` (6 tests / 262 assertions at pass 36; now 10/525) and `AccessibilityTest` (12/1352); 3 new web routes, 1 new application migration, no permission/role/dependency changes |
| 62 | Read-only library API and portal loan listings (pass 37, K-55 narrowed) | **Verified** | New `Api\LibraryController` (`GET /api/v1/library/titles`, `/titles/{title}` with `lms.view`; `/loans`, `/loans/{loan}` with `library.loans.manage`; tenant `404`s, filters/pagination, counts) and `LibraryTitleResource`/`LibraryCopyResource`/`LibraryLoanResource` (computed overdue/days/estimated fine/renew, read-only linked fine invoice); `Api\PortalController` student/linked-child loan endpoints (`own` and `parent` ownership `403`, cross-school child `404`, validated `status`, `per_page` 20 max 100, active/overdue/fine `summary`); tested in `LibraryCatalogueAndLendingTest` (8 tests / 438 assertions at pass 37; now 10/525); 6 new API v1 routes, no migration/permission/role/view/dependency changes |
| 63 | Library replacement fees and daily overdue accrual (pass 38, K-55 narrowed) | **Verified** | Migration `2026_12_21_180700_add_replacement_fee_and_daily_accrual_to_library_tables` adds `library_titles.replacement_fee` (`decimal(10,2)` default 0, validated 0-100000), `library_titles.accrue_fines_daily` (boolean default false) and `library_loans.accrued_fine_days` (unsigned smallint default 0); `CatalogueController@storeTitle` validates/saves them; `LibraryService::syncFineInvoice()` reuses one `library_fine` invoice per loan, updating amount/description in place and recalculating from verified payments only (lost-copy closure adds `replacement_fee`; descriptions include `N day(s) late`, `replacement fee X ETB`, `copy marked lost`/`daily accrual`); new `AccrueLibraryFinesCommand` (`library:accrue-fines [--school=<id|code>] [--dry-run]`, unknown school failure, scheduled daily 02:00 with `withoutOverlapping()`) calls `LibraryService::accrueOverdueFines()` for active borrowed overdue loans of `accrue_fines_daily` titles, skips if `daysOverdue <= accrued_fine_days`, writes nothing in dry-run, locks loans, updates loan fine fields/`accrued_fine_days`, audits `library.fine_accrued`, and never verifies payments; `LibraryTitleResource` adds `replacement_fee`/`accrue_fines_daily`, `LibraryLoanResource` adds `accrued_fine_days`; catalogue/circulation views show controls/notes; tested in `LibraryCatalogueAndLendingTest` (10 tests / 525 assertions); 1 new application migration, no routes/permissions/roles/tables/dependencies changed |
| 64 | Platform queue health monitoring and failed-job controls (pass 39, F-41/F-44/F-45 partial) | **Verified** | New `App\Services\Queue\QueueHealthService` reads `queue.default` and `queue.failed.driver`: for `database` reports ready pending (unreserved, available), reserved (reserved_at set), delayed (unreserved, available in future) and oldest pending timestamp from existing `jobs`; for `database-uuids` reports failed count, latest failure and recent failed rows from existing `failed_jobs` with only sanitised/truncated job display name, queue, connection, failure time and first exception line (never raw payloads/traces); non-database/unsupported drivers show honest warnings and `n/a` counts. New `Platform\QueueController` + Platform > Queue health view (`platform.queue.manage`, `super_admin`/`multi_school_admin` only) with Retry/Forget confirm forms; `POST /platform/queue/{uuid}/retry` pushes the stored payload onto its configured connection/queue with `attempts` reset to 0 and stale expired `retryUntil` cleared (invalid JSON, unknown connection, `sync` connection and push failures leave the failed row intact; a worker is still required), `POST /platform/queue/{uuid}/forget` deletes only the failed record; unknown UUIDs 404; audits `system.queue_job_retried`/`system.queue_job_forgotten`; tested in `QueueMonitoringTest` (5 tests / 97 assertions); 3 new web routes, 1 new permission, no migration/table/dependency changes |
| 65 | Analytics dashboard aggregate caching (pass 40, F-41 partial) | **Verified** | New `App\Services\Analytics\AnalyticsSummaryService` caches M&E dashboard aggregates per school/academic year with versioned key `analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp\|0}` (or `.year.none`), stores/returns `computed_at` freshness metadata and computes on a miss; `config/analytics.php` reads `ANALYTICS_CACHE_TTL` (seconds, default 300; `0` disables caching and always computes live). `AnalyticsController@index` consumes the service; the web-only `/analytics` dashboard shows computed time and cached/live/disabled/unavailable state, warns about TTL lag, offers **Refresh now** (`?refresh=1`, preserving `academic_year_id`) only when caching is enabled and healthy, and falls back to live computation with a visible notice when cache `get`/`put`/`forget` throws. Tested in `AnalyticsCachingTest` (4 tests / 37 assertions: cache hit/refresh recompute, TTL 0 disabling, school/year key isolation, permission denial not populating cache); `QueryEfficiencyTest` (4/25) now requests `refresh=1`; `AccessibilityTest` 12/1357; `SecurityHeadersTest` 13/429; `ApiV1Test` 16/161. No routes, permissions, roles, migrations, tables or dependencies changed; only new config/env key is `ANALYTICS_CACHE_TTL`. K-63 records TTL lag/no event invalidation, uncached API/report surfaces and untested cache-failure fallback (pass 41 narrows this via row 66) |
| 66 | Event-driven analytics cache invalidation (pass 41, F-41 partial, K-63 narrowed) | **Verified** | New `App\Services\Analytics\AnalyticsCacheInvalidator` (registered in `AppServiceProvider::boot()`) listens to `saved`/`deleted` on the 17 analytics-relevant models (academic years, assignment submissions, attendance records/sessions, course enrolments, exams, exam marks, grade levels, invoices, lesson progress, payments, quiz attempts, sections, students, student enrolments, subjects and teachers) and calls `AnalyticsSummaryService::invalidateSchool()`, writing a new UUID generation to `analytics.summary.version.school.{schoolId}` (`VERSION_KEY`) with `Cache::forever` when caching is enabled. `AnalyticsSummaryService` cache keys now include the generation: `analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp\|0}.version.{generation}` (or `.year.none.version.{generation}`); normal Eloquent writes recompute on the next request while other schools keep their cached summary, old-generation entries expire by TTL, invalidation is skipped when `ANALYTICS_CACHE_TTL=0`, and cache-store `get`/`put`/`forget`/`forever` exceptions still fall back to live/TTL expiry. `AnalyticsCachingTest` expanded from 4/37 to 5 tests / 54 assertions (write-triggered recomputation and cross-school invalidation isolation); suite 268/6039 across 48 classes; 342 routes, 24 migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles unchanged; no dependency or config/env changes. Remaining limits: raw SQL/query-builder bulk writes bypass model events and can lag until TTL/Refresh; `/api/v1/analytics/overview` and reports remain live/uncached; cache-store/invalidation failure paths lack dedicated automated tests; real-volume tuning remains F-41/F-44 |
| 67 | Cached API analytics overview and analytics cache failure-path coverage (pass 42, F-41 partial, K-63 narrowed) | **Verified** | `AnalyticsSummaryService` adds `OVERVIEW_CACHE_VERSION = 'v1'` and `overview()` using the same `ANALYTICS_CACHE_TTL` and per-school generation with key `analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp\|0}.version.{generation}` (or `.year.none.version.{generation}`); shared `cached()`/`live()` helpers and extracted `computeOverview()`; TTL `0` returns live without cache reads/writes. `Api\AnalyticsController@overview` delegates to the service, accepts optional `?refresh=1`, keeps existing payload keys and adds `data.cached` (`data.generated_at` is the payload `computed_at`); cache-store exceptions fall back to live computation. `AnalyticsCacheInvalidator` adds `Course` to its `saved`/`deleted` listeners (now 18 models). `AnalyticsCachingTest` expanded from 5/54 to **8 tests / 106 assertions** with a shared failing-cache helper forcing cache-store `get`/`put`/`forget`/`forever` exceptions (web live fallback with notice, ignored invalidation write failure, API overview live fallback) plus API cache hit/`?refresh=1`/cross-write/`Course` invalidation. Suite **271/6091** across 48 classes; 342 routes, 24 migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles unchanged; no dependency or config/env changes. Remaining K-63 limits: raw SQL/query-builder bulk writes bypass Eloquent events and can lag until TTL/Refresh; report surfaces remain live/uncached; real-volume tuning remains F-41/F-44 |
| 68 | Scheduled read-only queue health checks and reservation age (pass 43, F-41/F-44/F-45 partial, K-62 narrowed) | **Verified** | `QueueHealthService::summary()` adds `oldest_reserved_at` (minimum `reserved_at` among reserved jobs), shown in Platform > Queue health. New `App\Console\Commands\QueueHealthCommand` (`queue:health [--json] [--pending-minutes=15] [--failed-threshold=1] [--fail-on-warning]`) reads the summary without running/retrying/changing jobs: warns `queue_not_monitorable`, `pending_jobs_stale` (oldest ready pending job older than `--pending-minutes`), `reserved_jobs_stuck` (reserved older than connection `retry_after`), `failed_jobs_not_monitorable` and `failed_jobs_present` (failed count at/above positive `--failed-threshold`), rejects negative thresholds, logs a `Log::warning` summary with warning codes only (no payloads), renders JSON/text, and exits failure only when `--fail-on-warning` is passed with warnings. Scheduled every 15 minutes with `withoutOverlapping()` in `routes/console.php`; no new env/config keys. `QueueMonitoringTest` expanded from 5/97 to **9 tests / 138 assertions**; suite **275/6132** across 48 classes; 342 routes, 24 migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles unchanged; no dependency changes. Remaining K-62 limits: scheduled logging only (no paging/restart/worker heartbeat), database queue only (no Horizon/Redis/SQS dashboard), real-volume tuning/scaling F-41/F-44/F-45 |
| 69 | Cached reports index summary with freshness and refresh (pass 44, F-41 partial, K-63 narrowed) | **Verified** | `AnalyticsSummaryService` adds `REPORT_CACHE_VERSION = 'v1'`, `reportSummary()` and `reportCacheKey()` with key `reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp\|0}.version.{generation}` (or `.year.none.version.{generation}`), sharing `ANALYTICS_CACHE_TTL` and the per-school generation (18 models via `AnalyticsCacheInvalidator`); returns `data`, `computed_at`, `cached`, `cache_ttl` and `cache_failed`, with TTL `0` live and cache-store exceptions falling back live. `ReportController@index` delegates index aggregates to `reportSummary()` and passes freshness state; `reports/index` shows computed time, cached/live/disabled/unavailable notices, TTL lag warning and **Refresh now** (`?refresh=1`, preserving `academic_year_id`) only when caching is enabled and healthy ("Reports cache unavailable" on failure). CSV exports remain streaming live/uncached. `config/analytics.php` and `.env.example` comments mention reports caching; no new env/config keys. `AnalyticsCachingTest` expanded from 8/106 to **11 tests / 153 assertions**; pass 44 suite **278/6179** across 48 classes; 342 routes, 24 migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles unchanged; no dependency changes. Remaining K-63 limits: raw SQL/query-builder bulk writes bypass Eloquent events and can lag until TTL/Refresh; CSV exports live/uncached by design; real-volume tuning F-41/F-44 |
| 70 | CSS contrast palette and WCAG AA regression tests (pass 45, K-61 narrowed) | **Verified** | `public/assets/app.css` darkens low-contrast custom colors (`--iems-accent` `#2563d9` with matching `--iems-accent-soft` rgba, `--iems-muted` `#566375`, `.nav-section` `#8fa5ba`, `.stat-icon.green` `#117a46`, `.stat-icon.amber`/`.badge-soft.amber` `#8a5708`, `.form-control`/`.form-select` border `#7f8da0`). `AccessibilityTest` expanded from 12/1357 to **14 tests / 1500 assertions** with two contrast tests parsing `app.css` variables/rules and computing WCAG relative-luminance ratios: body/muted/accent/navy text, primary button hover, form label, avatar, login brand, sidebar text on both gradient ends, six soft badges and five stat icons ≥4.5:1; form-control borders ≥3:1 on white and page background. Suite **280/6322** across 48 classes; 342 routes, 24 migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles unchanged; no dependency, config/env or Blade view changes. Remaining K-61 limits: automated checks cover custom `app.css` palette hooks only; manual WCAG 2.1 AA contrast/colour-blind/screen-reader audit, Bootstrap component states outside `app.css` and PDF accessibility remain |
| 71 | MariaDB CI database job and portable database backup test (pass 46) | **Verified** | `.github/workflows/ci.yml` adds a fourth `database` job (`Database (PHP 8.3 · MariaDB 10.11)`) with a `mariadb:10.11` service container (`healthcheck.sh --connect --innodb_initialized`, `DB_CONNECTION=mariadb`, `DB_HOST=127.0.0.1`, `DB_PORT='3306'`, database/user `iems`), `pdo_mysql`/`mysqli`, `migrate:fresh --seed --force`, `migrate:status` and the full `php artisan test --compact` suite on MariaDB; `DatabaseBackupTest::test_in_memory_sqlite_database_cannot_be_backed_up()` temporarily selects `sqlite` `:memory:` and restores the default (class remains 12/133); local MariaDB completed all 24 migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles after resuming a timed-out `migrate:fresh`; CI run `51110008801` on commit `050d9db` passed all four jobs (`tests` 280/6322 SQLite, `database` MariaDB migrations/seeders + 280/6322, `lint`, `static`); no route (342), migration, table (91), permission (87), role (17), dependency, config/env or Blade view changes |
| 72 | Exam marks CSV import wizard (pass 47) | **Verified** | New `App\Services\ExamMarkImportService` (BOM-stripping header parsing, mapping aliases for `student_number`, `roll_number`, `marks_obtained`, `absent`, `remarks`, duplicate/required mapping errors, dry-run row validation against active students enrolled in the exam's section/school, duplicate/mismatched/ambiguous roll checks, absence flag parsing, `0..max_marks` numeric marks, absent-with-marks refusal, remarks ≤255, local-disk state per school/user/exam with one-day pruning) and `App\Http\Controllers\ExamMarkImportController` with 6 web routes under `can:exams.marks` (`exams.marks.import.form`, `.template`, `.analyze` via the `student_csv` profile, `.preview` dry-run sample of 25 rows, `.confirm` upserting `exam_marks` on `exam_id` + `student_id` while preserving `entered_by`, setting `updated_by`, auditing `exam.marks_imported` and deleting state, `.errors` CSV report); locked/published exams block changes (403 on error report). New `resources/views/exams/marks-import.blade.php` three-stage wizard (no inline scripts/styles) and **Import CSV** link on `resources/views/exams/show.blade.php`; new `ExamMarkImportTest` **4 tests / 109 assertions**; suite **284/6437** across 49 classes; 348 routes (292 web + 53 API v1 + 2 callbacks + 1 CSP report); 24 migrations, 91 tables, 87 permissions, 17 roles, 8 schedules and dependencies unchanged; no new config/env keys; CI run `51117215885` on commit `167d3a3` passed all four jobs |
| 73 | Guardians CSV import wizard (pass 48) | **Verified** | New `App\Services\GuardianImportService` (BOM-stripping header parsing, mapping aliases for `student_number`, `full_name`, `phone`, `relationship`, `alt_phone`, `email`, `address`, `language`, `preferred_channel`, `is_primary`, `is_emergency`, duplicate/required mapping errors, dry-run row validation against active students in the current school, duplicate student+phone detection, phone/email/length/boolean/channel checks, local-disk state per school/user with one-day pruning) and `App\Http\Controllers\GuardianImportController` with 6 web routes under `can:guardians.manage` (`students.guardians.import.form`, `.template`, `.analyze` via the `student_csv` profile, `.preview` dry-run sample of 25 rows, `.confirm` linking via `StudentAdmissionService::linkGuardian()` in per-row transactions while reusing guardians by phone, keeping the first guardian primary and `phone_verified_at` null, auditing `guardian.imported` and deleting state, `.errors` CSV report). New `resources/views/students/guardians-import.blade.php` three-stage wizard (no inline scripts/styles) and **Import guardians** link on `resources/views/students/index.blade.php`; new `GuardianImportWizardTest` **4 tests / 123 assertions**; suite **288/6566** across 50 classes; 354 routes (298 web + 53 API v1 + 2 callbacks + 1 CSP report); 24 migrations, 91 tables, 87 permissions, 17 roles, 8 schedules and dependencies unchanged; no new config/env keys; CI run `51122509553` on commit `d5190b8` passed all four jobs |
| 74 | Custom report builder with saved definitions and local snapshots (pass 49) | **Verified** | New `report_definitions` table/model/factory (`2026_12_23_020656_create_report_definitions_table.php`, `App\Models\ReportDefinition`): school-scoped unique name, `type` (`students|attendance|finance|results`), JSON `filters`, `schedule` (`none|daily|weekly|monthly`), snapshot state (`last_run_at`, `last_status`, `last_row_count`, `last_error`), `created_by`/`updated_by`, 1/7/30-day `isDue()` intervals. New `App\Services\ReportBuilderService` validates school-scoped type-specific filters, normalizes allowed keys, describes filters, runs dry-run previews (first 25 rows plus total, no writes), streams filtered CSV in 500-row chunks and writes local-only snapshots under `reports/{schoolId}/definition-{id}.csv` (failures remove partial files, set `last_status=failed`/`last_error` and audit `report.snapshot_failed`; success audits `report.snapshot_generated`; never emailed/uploaded). New `App\Http\Controllers\ReportDefinitionController` adds 8 web routes: `reports.custom.index`/`preview` under `reports.view`, `export`/`snapshot.download` under `reports.export`, and `store`/`update`/`destroy`/`snapshot` under the new `reports.custom` permission; `ensureTenant()` returns 404 cross-school, type/filter changes clear stale snapshots, deletion clears snapshots, audits record `report.definition_created`/`updated`/`deleted`. New `RunScheduledReportsCommand` (`reports:run-scheduled {--school=} {--dry-run}`, daily 02:45, `withoutOverlapping()`) handles due school-scoped snapshots with failure exit code. Views `reports/custom/index.blade.php`/`preview.blade.php` plus **Custom reports** link on reports index; `AccessControlSeeder` adds `reports.custom` granted to `multi_school_admin`, `principal`, `academic_director`, `registrar`, `exam_officer`, `finance_officer` (plus `school_admin`/`super_admin` wildcards). New `CustomReportBuilderTest` **4 tests / 228 assertions**; suite **292/6818** across 51 classes; 362 routes (306 web + 53 API v1 + 2 callbacks + 1 CSP report); 25 migrations (22 application + 3 framework), 92 tables, 88 permissions, 17 roles, 9 schedules; local MariaDB migration/rollback/re-apply and seeder verified; dependencies and config/env keys unchanged; CI run `51227228758` on commit `c33c0c1` passed all four jobs |
| 75 | Scheduled custom report snapshot delivery by email and off-site upload (pass 50) | **Verified** | New migration `2026_12_23_025535_add_delivery_settings_to_report_definitions_table.php` adds nullable `delivery_email` (190), boolean `delivery_offsite` (default false) and nullable `last_delivery_at`/`last_delivery_status` (20)/`last_delivery_error` (500) to `report_definitions`; `ReportDefinition` adds `hasDelivery()`, `deliveryLabel()`, `deliveryStatusLabel()` with honest statuses (`sent|queued|uploaded|accepted|partial|failed`); new `config/reports.php` reads optional `REPORT_OFFSITE_DISK` (empty default disables upload) and `REPORT_OFFSITE_PATH` (default `reports`). New `App\Services\ReportDeliveryService` delivers only configured scheduled snapshot CSVs: email via `EmailNotifier::queueWithAttachment()`/`SendEmailJob`/`EmailManager`/`SchoolNotificationMail` (attachment preserved across retries; default `log` mailer records `EmailLog` `unconfigured` and is not accepted), off-site upload writes `{REPORT_OFFSITE_PATH}/{school_id}/definition-{id}/{filename}` plus `.sha256` sidecar to `REPORT_OFFSITE_DISK` and removes artifacts on failure; audits `report.delivery_completed`/`partial`/`failed` and stores `last_delivery_*`. `ReportDefinitionController` validates delivery settings, requires route access plus `reports.export` to configure delivery (403 when non-export updates attempt to set delivery; existing settings preserved), resets delivery state on setting changes without clearing valid snapshots, and clears snapshot plus delivery state on type/filter changes or failures. `RunScheduledReportsCommand` reports delivery state/counts, keeps manual snapshots local only and exits failure on any snapshot or delivery failure; views show delivery configuration/status honestly. New `ReportDeliveryTest` **3 tests / 133 assertions**; suite **295/6953** across 51 classes; 362 routes unchanged (306 web + 53 API v1 + 2 callbacks + 1 CSP report); 26 migrations (23 application + 3 framework), 92 tables, 88 permissions, 17 roles, 9 schedules; dependencies unchanged; new config/env keys `REPORT_OFFSITE_DISK`/`REPORT_OFFSITE_PATH`; local MariaDB migration/rollback/re-apply and seeder verified; CI run `51234301313` on commit `87d17e4` passed all four jobs |
| 76 | Explicit finance adjustment ledger records (pass 51) | **Verified** | New migration `2026_12_23_123141_create_finance_adjustments_table.php` and `App\Models\FinanceAdjustment` model/factory: school/student cascade FKs, nullable academic_year/fee_type/invoice/refund/scholarship FKs (null on delete; unique `refund_id`/`scholarship_id` enforce one entry per source), unique `reference_number` (`ADJ-` prefix), `source` (`manual|refund|scholarship`), `direction` (`credit|debit`), decimal amount/currency, reason, `recorded_by`/`recorded_at`, `(school_id, student_id)` and `(school_id, source)` indexes; `Refund::adjustment()`/`Scholarship::adjustment()` has-one relations. New `App\Services\FinanceAdjustmentService` records explicit ledger entries only and never mutates payments, receipts, refunds, scholarships or invoice balances/status: refund entries require a same-school approved refund with no existing adjustment, force `credit`, derive student/year/invoice and cap at the refund amount; scholarship entries require a same-school active scholarship with no existing adjustment, force `credit`, derive student/year/fee type, enforce a fixed `discount_amount` cap when set and accept an optional same-student invoice; manual entries require a same-school student, explicit direction, reason and positive amount (optional school-scoped year/fee type/same-student invoice). Amounts are positive up to 100,000,000 with a reason up to 1,000 chars; transactional duplicate/reference checks throw `ValidationException`. New `App\Http\Controllers\Finance\AdjustmentController` adds 2 web routes (`GET /finance/adjustments` `finance.adjustments.index` under `finance.view`, `POST /finance/adjustments` `finance.adjustments.store` under new `finance.adjust`) with source/direction/search filters, credit/debit/net stats, eligible approved-refund/active-scholarship target lists, CSP-safe labelled view `resources/views/finance/adjustments/index.blade.php` and sidebar Adjustments link; recording audits `finance.adjustment_recorded`. `AccessControlSeeder` adds `finance.adjust` granted to `finance_officer` (plus wildcard admins), raising permissions 88 -> 89 with roles unchanged at 17. New `FinanceAdjustmentTest` **4 tests / 157 assertions**; suite **299/7128** across 52 classes; 364 routes (308 web + 53 API v1 + 2 callbacks + 1 CSP report); 27 migrations (24 application + 3 framework), 93 tables, 89 permissions, 17 roles, 9 schedules; local MariaDB migration/rollback/re-apply and seeder verified; dependencies and config/env keys unchanged; CI run `51335504811` on commit `b97744a` passed all four jobs |
| 77 | Local Abadir demo seeder, seeded-data regression fixes and module smoke checks (maintenance pass 52) | **Verified** | New local-only, idempotent `database/seeders/AbadirSecondarySchoolSeeder.php` (production guard, not in `DatabaseSeeder`, run with `php artisan db:seed --class=AbadirSecondarySchoolSeeder --no-interaction`) seeds school `Abadir Secondary School` (`ABADIR`), 16 users (1 platform admin + 15 school demo users; `<username>@abadir.school.test`, local password `Abadir@Demo2026`), 30 students, 8 teachers, 30 guardians, 30 active enrollments, 8 subjects, 6 sections, 48 teacher assignments, 2 fee types, 7 fee structures, 60 invoices, 1 pending payment, 2 LMS categories, 3 courses (published free, published paid, draft), 5 course enrollments, 1 assignment, 2 submissions, 1 quiz, 2 questions, 1 attempt, 2 exams (published Grade 9 Mathematics midterm with 5 marks/3 questions/6 responses/3 approvals; draft Grade 10 Physics class test), 2 attendance sessions/10 records, 30 timetable sessions, 3 library titles/7 copies/2 loans and 3 announcements; two local MariaDB runs confirmed idempotence with unchanged counts. Fixed missing `ResultApproval::user()` `BelongsTo` relation (exam detail 500 with approval rows) with `ExamResultsTest` approval-history assertions (4/44), and made `AnalyticsSummaryService` database-cache payloads array/scalar-only with collection rehydration plus array-backed report finance rows (`reports/index.blade.php`) so Laravel 13 `cache.serializable_classes=false` works (`AnalyticsCachingTest` 11/167). Seeded MariaDB HTTP GET smoke checks verified student/parent/teacher/librarian module pages (200 with seeded markers), privileged accounts redirecting to `/profile/two-factor`, and teacher/librarian cross-role 403 denials; no seeded data was mutated by smoke checks. Suite **299/7145** across 52 classes; no route/migration/permission/dependency/config changes; CI run `51397849239` on commit `cba2ed3` passed all four jobs |

| 78 | Exam-paper uploads and Aiken multiple-choice question import (pass 53) | **Verified** | `ExamController` adds 3 tenant/section-authorised paper routes (`exams.paper.store` under `exams.create`, `exams.paper.download` under `exams.view`, `exams.paper.destroy` under `exams.create`) using the new private `exam_paper` profile (PDF/DOC/DOCX, 20 MB, `exams/papers`), safe replacement/cleanup, original-name/MIME streaming with `nosniff`, and `exam.paper_uploaded`/`exam.paper_deleted` audits; new `App\Services\AikenExamImporter` and `POST /exams/{exam}/questions/import` (`exams.questions.import`, `question_bank.manage` + section authorisation) parse pasted text or UTF-8 `.txt` (`exam_aiken` profile, 1 MB), require two or more options and one `ANSWER: X` line per block, continue numbering, cap at 500 questions, write `ExamQuestion`/`QuestionOption` rows in one transaction only when there are zero structured per-question/line errors, and audit `exam.questions_imported`; `exams.show` adds labelled paper upload/download/delete and Aiken import panels. New `ExamPaperAndAikenImportTest` **7 tests / 166 assertions**; suite **315/7901** across 54 classes |
| 79 | SCORM 1.2 and H5P lesson packages (pass 53) | **Verified** | New migration `2026_12_24_040600_add_exam_paper_and_lms_packages_tables.php` adds exam paper columns and `lms_packages`/`lms_package_attempts`; new `LmsPackage`, `LmsPackageAttempt`, factories and `Lesson::package()` relation; new `App\Services\LmsPackageService` and `App\Http\Controllers\Lms\PackageController` add install/delete/launch/progress plus public tokenised runtime asset route using new `config/uploads.php` profiles `scorm_package` (`.zip`) and `h5p_package` (`.h5p`, `h5p` extension) with `allow_active_content` package scanning. SCORM requires a valid root `imsmanifest.xml` (no DOCTYPE/ENTITY, no SCORM 2004) and existing launchable entry point; H5P requires root `h5p.json` + `content/content.json`, transitive library/asset validation and dependency-cycle rejection with topologically ordered metadata. Runtime wraps package playback in a sandboxed iframe (`sandbox="allow-scripts"`), serves content only via short-lived HMAC tokens bound to package/school/user (revalidating active user/course/manager-or-enrolment access), injects `window.IEMS_SCORM_STATE` + nonce'd `scorm-api.js` API shim for SCORM, and uses locally vendored MIT `h5p-standalone` 3.8.2 with server-built `H5PIntegration` for H5P; `SecurityHeaders` `package_runtime` profile relaxes frame/CSP only for successful runtime assets while normal responses stay strict. Progress is accepted only from real runtime payloads, validates source/statuses/score/session bounds, never fakes completion, updates `LmsPackageAttempt` and marks `LessonProgress` complete only when the attempt completes; install/delete/launch/progress audit `lms.package_installed`/`deleted`/`launched`/`progress`. New `LmsPackagesTest` **9 tests / 572 assertions**; suite **315/7901** across 54 classes |
| 80 | OpenAPI 3.1 contract for API v1 (pass 54) | **Verified** | New `App\Services\OpenApiSpecification` builds an OpenAPI 3.1.0 document (`IEMS REST API` 1.0.0, server `/api/v1`, 14 tags) from registered `api.v1.*` routes and declared operation metadata: sorted paths/operations, unique `operationId`s, path/query parameters, request bodies, `$ref` component schemas/responses, `bearerAuth` (`http`/`bearer`) security with empty `security` for public `openapi.json`/`health`/`auth/login`, `429` on every operation, `401`/`403` on secured routes, `404` where path parameters exist, `x-route-name`/`x-permission`/`x-tenant-scoped` metadata, and `LogicException` for any unannotated `api.v1.*` route; new `App\Http\Controllers\Api\OpenApiController@show` and public `GET /api/v1/openapi.json` (`api.v1.openapi`, `throttle:api`, no auth/tenant) serve the document with normal API security headers/CSP; new `OpenApiSpecificationTest` **5 tests / 1790 assertions**; suite **320/9691** across 55 classes; 374 routes (317 web + 54 API v1 + 2 callbacks + 1 CSP report); 28 migrations (25 application + 3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles, 9 schedules unchanged; no new dependencies/config/env/keys/views/UI or payload changes; CI run `51546954713` on commit `dc6f0ca` passed all four jobs |
| 81 | Browser API client SDK (pass 55) | **Verified** | Zero-dependency UMD/global `public/assets/iems-api-client.js` (`IemsApi` 1.0.0) exposes all 54 OpenAPI operationIds as named prototype methods plus `request()`/`operation()`/`setToken()`/`setSchoolId()`/`getToken()`, `IemsApi.operations`, `IemsApi.version` and `IemsApiError`; constructor/call options handle `baseUrl`, `token`, `schoolId`, `headers`, `timeout`, `fetch`, encoded path params, sorted query params with repeated arrays, JSON bodies, case-insensitive `Accept`/`Authorization: Bearer`/`X-School-Id` headers, JSON/text parsing, `AbortController` timeouts, HTTP/network/timeout/missing-param/unknown-operation errors and login/logout token handling; tested in `ClientSdkTest` (3 tests / 65 assertions, Node fake-fetch; skipped when Node is unavailable); no API route/payload/dependency changes |
| 82 | PWA static-shell baseline (pass 55) | **Verified** | `public/manifest.webmanifest` (`IEMS`, relative `start_url`/`scope`, `standalone`, theme/background colors, 192/512/maskable/apple-touch PNG icons under `public/assets/pwa/`), `public/sw.js` (versioned `iems-static-*` cache precaching static assets only; same-origin `assets/`/`vendor/` GET cache-first with basic/ok caching; network-first navigations with accessible script-free `public/offline.html` fallback; `/api/`, cross-origin, outside-scope and non-GET bypass; never caches API or authenticated HTML), `resources/views/partials/pwa.blade.php` in all 7 HTML layouts and manifest-relative registration in `public/assets/app.js`; existing CSP allows `manifest-src`/`worker-src`; requires HTTPS or localhost; no offline data store/attendance conflict sync/push/native wrapper; tested in `PwaBaselineTest` (5 tests / 93 assertions) |
| 83 | Item analysis verification and hardening (pass 56) | **Verified** | `ExamController` applies section authorization to exam show/marks/submit/approve/publish/lock, question create/delete, response/analysis views and response storage; written response marks are validated numerically within `0..question marks`; `ItemAnalysisService` aggregates only responses from students with `exam_marks` rows (absent marks count as 0), fixing response/unanswered/distractor skew from unmarked students; new `ItemAnalysisTest` **5 tests / 137 assertions**; full suite 336/10131 across 58 classes; no route/schema/permission/dependency changes |
| 84 | Parent monitoring portal breadth and guardian boundaries (pass 58) | **Verified** | New `ParentPortalService` and expanded `Portal\ParentPortalController` add 9 child-scoped web routes (`report-card`, `timetable`, `assignments`, `learning`, `resources`, `payments`, `announcements`, `teachers`, `notifications`) covering linked children, student profiles, results/report-card PDFs, attendance history/filtering, timetables, assignments, LMS learning engagement, library/e-library resource summaries and loans, payment obligations/history, school announcements, teacher communication links, and guardian SMS notification history/status. Every route verifies the authenticated guardian is linked to the requested child (403 for unrelated students, 404 for cross-school/unknown), checks the tenant, and audits `portal.parent.child_accessed`; invalid report-card year/term filters return 404. Parents keep only `messages.use`/`certificates.view` (no `lms.view`), so e-library downloads are not offered to parents; message compose prefills only recipients present in `MessageRecipientService::allowedRecipients()`. New `LmsMaterial::subject()`/`gradeLevel()` relations support material display. New `ParentPortalExperienceTest` **5 tests / 179 assertions**; full suite 343/10490 across 60 classes; 386 routes (329 web + 54 API v1 + 2 callbacks + 1 CSP report); 29 migrations, 95 tables, 80 models, 35 factories, 89 permissions, 17 roles, 9 schedules; no migration/dependency/config changes |
| 85 | School-fee/LMS billing separation, LMS fee lifecycle/policies and payment/access safeguards (module 40, pass 59) | **Verified** | New migration `2026_12_25_070000_add_billing_policy_and_reporting_support.php` adds `courses.optional_pricing_enabled`, `fee_structures.effective_date`, invoice `course_id`/`fee_category`/`billing_period`/`discount_amount`/`scholarship_amount` (+ `invoices_student_category_course_index`) and `fee_exemptions` (30 migrations = 27 app + 3 framework, 96 tables); new `FeeExemption` model/factory (`lms_access`, `optional_course`, `school_fees`, `all`). Fee types cover admission/tuition/registration/examination/laboratory/library/transport/boarding/uniform/lms/other; structures support effective dates. `FinanceService::generateInvoices()` skips future structures, separates LMS access fees (`category=lms`, `fee_category=lms_access`, `LMS-` numbering) from school fees, applies active exemptions/discounts/scholarships, marks zero-payable invoices paid and never rewrites existing invoices. School Settings configure the LMS access fee (default 500 ETB), enabled switch, billing period (`one_time`/`monthly`/`per_semester`/`annual`/`other`), effective/due dates, due days, grace/validity days, renewal, suspension rule (`suspend_after_grace`/`immediate`/`none`), refund policy (`administrative_review`/`no_refund`/`pro_rata`), LMS/school-fee discounts, optional-course billing and compulsory-material exemption; `LmsAccessService` evaluates lifecycle/access states with period-window cycle roll-forward. Access requires active student, active/authorised school, published same-school grade-eligible course, active enrolment where applicable, verified payment/validity where applicable and exemptions; pending/manual/online payments never unlock, only payment-gated denials create invoices, compulsory school-provided materials stay accessible without LMS payment, and opted-in/public paid courses create independent `optional_course` invoices; tenant-scoped audited exemption CRUD (`finance.exemptions.*`, `finance.manage`), portal/API same-school invoice guards, additive API student-courses fee/access fields. New `BillingPolicyAndReportingTest` **8 tests / 204 assertions**; full suite 351/10741 across 61 classes; 390 routes (333 web + 54 API v1 + 2 callbacks + 1 CSP report); 30 migrations, 96 tables, 81 models, 36 factories, 89 permissions, 17 roles, 9 schedules unchanged; no new permissions/roles/dependencies/config/env keys |
| 86 | Separate finance reporting (module 42, pass 59) | **Verified** | `Finance\FeeController@reports()` (`GET /finance/reports`, `finance.reports`) and `finance/reports.blade.php` add mutually exclusive revenue streams (school fees, LMS access, optional course, registration, other, total without double counting), billed/collected/outstanding, discounts/scholarships, active exemptions count, collection rate, category/grade summaries, refunds summary (pending/approved/rejected counts and amounts), verified payment method distribution, verified daily (latest 14)/monthly/annual transactions, latest receipt/payment history rows, payments receipts/history links, school summary and optional admin/instructor revenue shares configured in Finance settings (`revenue_share_enabled` default false, `admin_revenue_percent`, `instructor_revenue_percent`, combined ≤100% validated; displayed only when enabled, report-only with no payout ledger). Covered by `BillingPolicyAndReportingTest` (revenue/refund/transaction/receipt/revenue-share report assertions and settings validation); no new routes beyond the 4 exemption routes, no permission/role/schedule/dependency/config changes |
| 87 | Student academic performance monitoring (module 43, pass 60) | **Verified** | New `App\Services\StudentPerformanceMonitoringService`, `App\Http\Controllers\StudentMonitoringController` and 2 web routes (`analytics.students.index`, `analytics.students.show` under `can:analytics.view`/`throttle:analytics`) with `analytics/students/{index,show}.blade.php`: filterable/paginated student list with selected-year averages and attendance, and an individual dashboard combining approved/published subject results, examination scores, term/annual averages, attendance/absenteeism summaries and streaks, assignment completion, LMS activity/course progress, enrolment history, promotion decisions, multi-year/multi-term comparisons and an accessible trend chart with data table. Links added from analytics index, sidebar and student results; `PlatformReportController@index` adds cross-school attendance/absence rates and flagged students for a date range. New `StudentPerformanceMonitoringTest` **4 tests / 109 assertions**; no schema/permission/API changes |
| 88 | Attendance and absenteeism analysis (module 44, pass 60) | **Verified** | New `App\Services\AttendanceAnalysisService` (daily/weekly/monthly/term/annual/custom period resolution, threshold parsing/clamping with safe fallbacks, per-student/subject/section/grade/daily/trend aggregates keeping present and late separate, consecutive-absence streaks, follow-up evaluation, multi-school comparison) and expanded `AttendanceController@reports` + new `GET /attendance/reports/export` (`attendance.reports.export` under `attendance.reports`/`throttle:exports`, CSV stream or DomPDF download, unknown format 404) with period/filter controls, follow-up list, breakdown tables, accessible daily/trend charts and data tables; new `attendance/pdf/reports.blade.php`. School Settings add optional follow-up threshold fields preserving defaults when omitted; platform reports compare attendance across schools. New `AttendanceAnalysisTest` **8 tests / 183 assertions** (pass 69 extended PDF export coverage to daily, weekly, monthly and custom date ranges); no schema/permission/API changes |
| 89 | Historical performance regression and prediction (module 45, pass 61) | **Verified** | New migration `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extends `predictive_models` (`level`, `model_type`, `target_label`, training/testing period dates, `validation_method`, JSON `metrics`/`correlations`/`descriptive_statistics`/`simple_regressions`/`trend`/`metadata`, `outcome_threshold`, `limitations`, `prediction_date`) and `predictions` (`entity_type`, `entity_id`, `entity_label`, `grade_level_id`, `section_id`, `course_id`, `academic_year_id`, `academic_term_id`, `target_period`, `is_estimated`, `confidence_lower`, `confidence_upper`, `residual`, `classification_label`, `classification_probability`, `prediction_date`, composite indexes `predictions_model_split_idx`/`predictions_school_entity_idx`), backfills existing `entity_id` from `student_id`, and restores missing FK indexes before dropping composite indexes on rollback (31 migrations = 28 app + 3 framework, 96 tables; SQLite fresh/rollback/re-apply and fresh MariaDB 10.11 temp database verified). `RegressionService` builds a deterministic leakage-free historical student-period model from published marks only with prior-only predictors (prior average, subject performance, attendance/absence, assignment completion/marks, LMS engagement, lesson completion, quiz performance, historical academic progress), temporal holdout when at least two target periods exist else deterministic student holdout, OLS multiple linear regression with feature selection, train/test metrics, held-out logistic pass/support classifier (threshold 50, skipped when classes are insufficient), training-only descriptive statistics/correlations/simple regressions, three-period trend/forecast analysis, student/level forecasts with approximate intervals (±1.96 × test RMSE, not formal prediction intervals), model metadata/validation/limitations, insufficient/single-period refusal and advisory-only disclaimers; `multiSchoolForecasts()` reports each school's latest independently trained model's stored school-level forecast with no cross-school training. `AnalyticsController@index`/`train` and `analytics/index.blade.php` expose model metadata, evaluation/diagnostic/variable/descriptive/simple-regression tables, trend/actual-vs-predicted/residual/simple-regression/confidence-interval charts with accessible data tables and forecast tables. `RegressionServiceTest` **7 tests / 176 assertions**; no new permissions/roles/API routes |
| 90 | School performance and comparative analysis (module 46, pass 61) | **Verified** | New `App\Services\ComparativeAnalysisService` computes school-level indicators and comparisons across schools, grades, sections, subjects, courses, academic years and terms covering attendance, examination performance, student progression, LMS engagement and course completion with interactive filters, accessible visualizations/data tables and honest no-data states; progression/promotion outcomes are excluded when a specific term is selected. New `ComparativeAnalysisController` adds `GET /analytics/comparison` (`analytics.comparison`, `can:analytics.view`/`throttle:analytics`, defaults to current academic year) with `analytics/comparison.blade.php`; `PlatformReportController@comparison` adds `GET /platform/reports/comparison` (`platform.reports.comparison`, `can:platform.reports.view`/`throttle:reports`, matches shared academic year/term names, defaults to all periods) with `platform/reports/comparison.blade.php`; `PlatformReportController@predictions` adds `GET /platform/reports/predictions` (`platform.reports.predictions`, `can:platform.reports.view`/`throttle:reports`) with `platform/reports/predictions.blade.php` showing each school's latest stored school-level forecast and an estimated-not-observed disclaimer. School-scoped admins receive 403 on platform comparison/predictions; cross-school query IDs return 404. `ComparativeAnalysisTest` **4 tests / 189 assertions**; no new permissions/roles/API routes |
| 91 | Educational M&E dashboard and configurable indicator definitions (module 47, pass 62) | **Verified** | New migration `2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php` extends `educational_indicators` with `calculation_method` (nullable string 200), `responsible_unit` (nullable string 120), `performance_threshold` (nullable `decimal(10,2)`) and `threshold_direction` (string 10 default `at_least`) and creates `indicator_definitions` (school_id FK cascade, code, name, category, metric_key, definition, numerator_label, denominator_label, calculation_method, data_source, reporting_period, responsible_unit, performance_threshold, threshold_direction, unit, data_quality, is_active, display_order, created_by/updated_by nullable FK null on delete, unique `(school_id, code)`, index `(school_id, is_active)`; 33 migrations = 30 app + 3 framework, 97 tables). New `IndicatorDefinition` model/factory holds the built-in 18-metric catalogue (student enrolment, registration trends, student attendance, absenteeism, academic achievement, examination results, pass rates, failure rates, student retention, promotion, graduation, dropout, LMS enrolment, LMS usage, learning progress, course completion, teacher workload, school performance); `effectiveForSchool()` merges school overrides/custom definitions, arbitrary formulas are not executed (definitions map to fixed computed `metric_key`s), and restore-defaults deletes school rows. New `MonitoringEvaluationService` reuses `ComparativeAnalysisService::analyze()` and computes all 18 metrics by school/year/term/grade/section/subject with honest unavailable reasons, registration trend (recent 12 months when unbounded), threshold statuses (`meets`/`below`/`above`/`no_threshold`/`no_data`), school-defined threshold disclaimer, academic-year-scoped retention/dropout (dropout = transferred + withdrawn proxy), term exclusion of promotion/graduation, subject note for enrolment indicators, teacher workload = active students per active teacher with matching assignments and school performance = unweighted mean of available observed percentage rates; `ComparativeAnalysisService` adds backward-compatible `matched` key. New `MonitoringEvaluationController` adds `GET /analytics/monitoring` (`analytics.monitoring`, `can:analytics.view`/`throttle:analytics`) and `GET /platform/reports/monitoring` (`platform.reports.monitoring`, `can:platform.reports.view`/`throttle:reports`); new `IndicatorDefinitionController` adds `GET /indicators/definitions` (`indicators.definitions.index`, `can:analytics.view`) and CRUD/restore (`indicators.definitions.store/update/destroy/restore`, `can:indicators.manage`), tenant-scoped with audits `indicator_definition.created/updated/deleted/restored`. Shared `analytics/partials/monitoring-evaluation.blade.php` plus `analytics/monitoring.blade.php`, `indicators/definitions.blade.php`, `indicators/partials/definition-fields.blade.php` and `platform/reports/monitoring.blade.php` provide accessible Chart.js charts/data tables and definitions UI; sidebar/analytics/indicators/platform report links updated; `IndicatorController`/`EducationalIndicator` expose new indicator fields. New `MonitoringEvaluationTest` **5 tests / 260 assertions** and expanded `IndicatorsAndAccountManagementTest` **3 tests / 97 assertions**; `AccessibilityTest` 17/1878 and `SecurityHeadersTest` 13/487; no new permissions/roles/API routes |
| 92 | Offline attendance capture and conflict-safe sync (F-24, pass 63) | **Verified** | New migration `2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php` adds `attendance_sessions.revision` (unsignedInteger default 1 after `status`) and creates `attendance_sync_submissions` (school_id FK cascade, nullable user_id FK null on delete, idempotency_key 100, payload_hash 64, nullable attendance_session_id FK null on delete, http_status, result_status 20, nullable conflict_code 40, nullable JSON response_payload, timestamps, unique `(school_id, idempotency_key)`, index `(school_id, created_at)`; 34 migrations = 31 app + 3 framework, 98 tables). New `AttendanceSyncSubmission` model (`STATUS_APPLIED`, `STATUS_CONFLICT`) and `AttendanceSyncService` shared by `POST /attendance/sync` (`attendance.sync`, `can:attendance.mark`) and `POST /api/v1/attendance/sync` (`api.v1.attendance.sync`, `can:attendance.mark`): normalizes statuses, SHA-256 hashes canonical section/subject/date/label/base_revision/base_session_id + sorted statuses/remarks, serializes per key and per `(school, section, subject, date)` with cache locks, replays matching same-user/same-payload prior results as HTTP 200 `status=replayed`/`replayed=true`, and returns HTTP 409 conflict codes `session_locked`, `session_changed`, `roster_changed` or `idempotency_conflict` with `base_revision`/`server_revision`/`server_session` (conflict submissions retained; 422 validation failures not persisted so keys can be corrected/reused). Applied submissions create/update the session in a transaction with `revision` increment, upsert records, cancel pending absence alerts when absent is corrected, queue alerts after the transaction via `AttendanceAlertService::queueForSession()` and audit `attendance.synced`; conflicts audit `attendance.sync_conflict`. Unprivileged teachers require a matching teacher profile and section/subject assignment (403 otherwise); privileged section-wide marking is inferred from `attendance.approve`, `attendance.lock` or `school.settings.manage`; missing current academic year, ungraded section or foreign-school students return 422. New `AttendanceSyncRequest` validates key regex/length, non-negative base_revision, optional base_session_id, same-school section/subject, date not after today, label ≤40, remarks ≤255, required non-empty valid statuses, and 403 without tenant context. Web store/lock/approved correction review increment session revision; `AttendanceSessionPresenter::detail()` provides the canonical session payload including `revision` for API and sync responses. Mark page adds offline capture card (connection badge/status, queue list/empty state, conflict alert, live regions, hidden base_revision/base_session_id, data hooks) and external `public/assets/attendance-offline.js` (`localStorage` key `iems.attendance.queue.v1.<school>-<user>`; intercepts submit, queues offline or on network/5xx/auth failure, flushes on `online`/load, updates revision/session after sync, redirects to session page after immediate online save, retains conflict/failed entries with explicit discard action; locked registers hide offline UI and disable queue init). Service worker still never caches API/authenticated HTML, and real browser PWA/offline behavior requires manual verification. OpenAPI adds 55th operation + sync/conflict schemas; SDK adds `attendanceSync` (55 operations). New `AttendanceOfflineSyncTest` **8 tests / 107 assertions**; `OpenApiSpecificationTest` 5/1831, `ClientSdkTest` 3/66, `PwaBaselineTest` 5/94; no new permissions/roles/schedules/dependencies/config/env keys |
| 93 | Mobile-first table patterns (F-47, pass 64) | **Verified** | `public/assets/app.js` adds progressive responsive-table enhancement in `enhanceResponsiveTables()`/`applyResponsiveTableLabels()`: `.table-responsive` tables (except `data-no-mobile-table`) read first `thead tr` labels into `tbody`/`tfoot` cell `data-label` attributes, gain `iems-mobile-table`, skip empty/colspan cells, mark single-cell colspan rows `iems-mobile-empty`, and scope rows to their own table for independent nested tables. `syncScrollableRegions()` adds `tabindex="0"`/`role="region"`/derived `aria-label` only to horizontally overflowing wrappers and removes them when overflow ends, running on load and debounced resize with service-worker init. `public/assets/app.css` stacks labelled rows as cards at `@media (max-width: 767.98px)`, visually hides `thead` for assistive technology, handles `tfoot`/empty rows/controls, and keeps touch scrolling, thin scrollbar and focus-visible outline on `.table-responsive` as non-JS/opt-out fallback. `academic/index` wraps the grading-scale table, `results/student` wraps the nested per-exam detail table, and `timetable/index` opts out with `data-no-mobile-table`; all non-PDF web Blade tables are wrapped. New `ResponsiveTablesTest` **4 tests / 302 assertions**; full suite 388/12192 across 67 classes; no route/schema/permission/role/schedule/dependency/config/env changes; CSS/JS static and rendered-markup tests only, real-device visual/keyboard/screen-reader verification remains manual |
| 94 | Empty-state illustrations and onboarding checklist (F-48, pass 65) | **Verified** | New anonymous Blade component `resources/views/components/empty-state.blade.php` (`icon`, `title`, `message`, `variant`, `compact` props) with shared inline SVG partial `resources/views/partials/empty-illustration.blade.php` providing 10 decorative variants (`students`, `calendar`, `finance`, `exams`, `courses`, `messages`, `platform`, `security`, `library`, `generic`) and mapping common Bootstrap icon names to variants. Illustration wrapper `aria-hidden="true"`, SVG `role="presentation"`/`focusable="false"`/`aria-hidden="true"`, no inline styles; all 122 legacy `<div class="empty-state">` blocks across 90 Blade views migrated to `<x-empty-state>` with no raw legacy markup remaining. `public/assets/app.css` adds empty-state illustration/title/message/action/compact, compact table/list-group sizing and onboarding checklist card/step/progress styles (CSP unchanged). New `SchoolOnboardingService::checklist(School $school, User $user)` returns a school-scoped, permission-filtered 7-step setup checklist (`academic_year` current year, `academic_structure` grades/sections, `subjects`, active `teachers`, active `students`, active `fees` structure, `timetable` session) using `academic.manage`/`teachers.manage`/`students.create`/`finance.manage`/`timetable.manage`, with `visible` (`total > 0 && completed < total`), `completed`, `total`, rounded `percent`, 5%-stepped `width` and safe step data. `DashboardController::school()` passes `$onboardingChecklist` to `dashboard/school.blade.php`, which renders the checklist card at the top only when visible with an accessible progress bar (`role="progressbar"`, `aria-label="School setup progress"`, `aria-valuenow`/min/max), completion icons, visually hidden complete/action labels and `Open` action links only for incomplete steps; `principal` sees no checklist and `finance_officer` sees only the fee step. New `OnboardingAndEmptyStatesTest` **4 tests / 267 assertions**; full suite 392/12467 across 68 classes; 153 Blade views (was 151); no schema/route/permission/role/schedule/dependency/config/env changes; static/rendered-markup tests only, real browser/device visual, keyboard and assistive-technology verification remains manual |
| 96 | Dark mode polish (F-50, pass 67) | **Verified** | New `public/assets/theme.js` (external, CSP-safe) bootstraps `html[data-bs-theme]` synchronously before paint from stored `localStorage` key `iems.theme` or system `prefers-color-scheme`, handles system-change and cross-tab `storage` events, updates accessible `data-theme-toggle` buttons' `aria-label`/`title`/decorative sun-moon icon (`data-theme-icon`) and `meta[name="theme-color"]`, dispatches `iems:themechange` and exposes `window.IemsTheme` (`storageKey`, `get`, `set`, `toggle`, `chartPalette`, `chartColor`, `configureCharts`, `refreshCharts`). New `resources/views/partials/theme-init.blade.php` (external script before `app.css`) and `resources/views/partials/theme-toggle.blade.php` are wired into all 7 HTML layouts (`layouts/app`, `auth/login`, `auth/two-factor`, `public/home`, `public/school`, `public/verify`, `errors/layout`); the public/error layouts now load the existing local `bootstrap-icons.min.css` so toggle icons render. `public/assets/app.css` provides light/dark custom properties, dark Bootstrap palette variables, legacy utility/white-panel/button/alert/input overrides, `@media (prefers-color-scheme: dark)` fallback matching explicit dark tokens, offline dark fallback and print light overrides; the parent results SVG performance chart uses `iems-svg-chart-*` classes. Chart.js defaults and existing instances refresh from CSS chart tokens with `CHART_COLOR_TOKENS` mapping dataset literal colours across all 8 chart views. `public/sw.js` bumps cache to `v2` and precaches `assets/theme.js`; `public/offline.html` adds `color-scheme: light dark` while remaining script-free/style-attribute-free. New `DarkModeTest` **5 tests / 229 assertions**; `AccessibilityTest` **18 tests / 2023 assertions** (dark WCAG AA contrast checks); `PwaBaselineTest` **5 tests / 99 assertions** (cache v2/precache/theme syntax). Full suite 402/12922 across 70 classes; 155 Blade views (was 153); no schema/route/permission/role/schedule/dependency/config/env/API change; automated local Chrome (CDP) verified light/dark tokens, toggle persistence/system fallback, offline dark CSS, public/auth/error/parent-portal dark rendering, parent SVG chart, synthetic Chart.js refresh, keyboard activation and 375 px overflow with demo DB restored afterward; physical-device and actual screen-reader verification remain manual |
| 95 | Bulk actions for marks, attendance and invoices (F-49, pass 66) | **Verified** | Marks (`exams/show.blade.php`) and attendance (`attendance/mark.blade.php`) get `data-bulk-form`/`data-bulk-kind` toolbars with live count/status regions, labelled checkboxes and staging controls only on editable/unlocked registers (published/locked registers hide bulk controls): marks Set score (`step="any"`, `data-bulk-max` range validation, clears Absent) and Mark absent (stages absent with blank marks; no misleading Clear action, and existing `exams.marks.store` persists); attendance status select (`$statusOptions`), Apply status, Clear remarks (`data-mark-all` scoped to the closest form and dispatches `change` events so offline capture tracks edits; existing save/offline sync persists). Invoice register (`finance/invoices/index.blade.php`) adds a `finance.manage` bulk due-date form (`data-confirm`, select-all + `invoice_ids[]`, required today-or-later date, disabled-until-selected submit; paid/cancelled checkboxes disabled) posting to new web route `POST /finance/invoices/bulk` (`finance.invoices.bulk`, `can:finance.manage`) -> `Finance\InvoiceController@bulkUpdate`, which validates 1-200 distinct tenant-scoped IDs and today-or-later `due_date`, atomically rejects non-`unpaid`/`partial` selections, updates only `due_date` transactionally, audits `finance.invoices_bulk_due_date_updated` and redirects back; balances/statuses are never changed. `public/assets/app.js` adds `bulkSelection()` (excludes disabled checkboxes), `selectedBulkInputs()`, `selectedBulkRows()`, `announceBulkStatus()`, `updateBulkFormState()`, `handleBulkAction()` and change/input/click/init wiring; `public/assets/app.css` adds `.iems-bulk-toolbar` styles (no inline styles; CSP unchanged). New `BulkActionsTest` **4 tests / 73 assertions**; full suite 396/12550 across 69 classes; 406 routes (348 web + 55 API v1 + 2 callbacks + 1 CSP report); no schema/permission/role/schedule/dependency/config/env/API changes; automated local Chrome (CDP) verified marks staging + save persistence, attendance staging controls and invoice bulk due-date update + persistence (attendance save persistence test-covered because local demo DB had pending pass 63 migrations); physical-device/touch and screen-reader checks remain manual |
| 97 | Queue PDF generation (F-42, pass 68) | **Verified** | New migration `2026_12_27_102855_create_pdf_exports_table.php` creates `pdf_exports` (school_id FK cascade, nullable user_id/student_id FKs null on delete, type `report_card|transcript`, nullable JSON params, status `queued|processing|completed|failed` default `queued`, filename, nullable path/error/expires_at/completed_at, timestamps, indexes `(school_id, user_id, student_id)` and `(status, expires_at)`; 35 migrations = 32 application + 3 framework, 99 tables). New `PdfExport` model (`BelongsToSchool`/`HasFactory`, status/type constants, relations, `typeLabel()`, `statusBadgeClass()`, `isDownloadable()`), `PdfExportFactory`, `PdfExportService`, `GeneratePdfExportJob` (`$tries=1`, `$timeout=300`), `PdfExportController@download`, `PdfExportPruneCommand` and `partials/pdf-exports` panel. `queue()` stores a tracked row with safe filename (`report-card-{student_number}.pdf`/`transcript-{student_number}.pdf`), audits `pdf_export.queued` and dispatches the job; generation renders report cards/transcripts via shared `reportCardData()`/`transcriptData()` builders with DomPDF to private `local` disk `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, sets `completed_at` plus 24-hour `expires_at` and audits `pdf_export.completed`; failures delete partial files, store the error (500-char cap), mark `failed`, set a 24-hour expiry and audit `pdf_export.failed` (job `failed()` handles timeouts). `resolveReportParameters()` validates school-scoped year/term (404 invalid) and `recentFor()` lists the latest 10 exports per user/student. New staff route `POST /results/students/{student}/pdf-exports` (`results.pdf-exports.store`, `can:results.view`) and parent route `POST /portal/parent/children/{student}/pdf-exports` (`portal.parent.pdf-exports.store`, report card only, posted `type` ignored) plus owner/tenant/completed/unexpired download route `GET /pdf-exports/{pdfExport}/download` (`pdf-exports.download`); legacy synchronous `results.report-card`/`results.transcript`/`portal.parent.report-card` routes remain. PDF downloads panel renders recent exports/status/error/download/expiry/refresh-worker note on staff results, parent results and analytics student dashboard; finance receipts, library labels and attendance report PDFs remain synchronous. `pdf-exports:prune {--dry-run}` scheduled daily 02:40 (`withoutOverlapping`, 10 schedules) deletes expired and stale (>24h unfinished) records/files and audits `system.pdf_exports_pruned`. New `PdfExportTest` **7 tests / 106 assertions**; full suite 409/13033 across 71 classes; 409 routes (351 web + 55 API v1 + 2 callbacks + 1 CSP report), 156 Blade views, 81 controllers; no new permissions/roles/dependencies/config/env keys and no API v1/OpenAPI/SDK change (still 55 operations). Queued PDFs require a running queue worker (`php artisan queue:work`); tests use `sync`; no manual real-browser click-through or real database-queue worker run was performed for pass 68; CI verified in run 52098582400 on `9e41cd1`. |
| 98 | Second demo school and transcript-preparation roster exports (pass 69) | **Verified** | New local-only, production-guarded, idempotent `AbokerSecondarySchoolSeeder` creates **Aboker Secondary School** (`ABOKER`, `Aboker@Demo2026`, Sidama/Hawassa branding, `aboker.*` accounts) and both Aboker and `AbadirSecondarySchoolSeeder` share `SeedsAnalyticsDemoData` (matching `2025/2026` Terms 1-3 plus current `2026/2027` Terms 1-3, historical active enrollments, published historical/current exams with deterministic pass/fail balance, attendance registers including `2026-12-21`-`2026-12-23`, historical LMS course/lessons/assignments/quizzes and promotions; seeders remain manual, not in `DatabaseSeeder`, and refuse in production). New dependency-free `XlsxWriterService` (single-sheet inline-string XLSX via PHP `ZipArchive`, bold/frozen header) and `ResultService::rosterRows()`/`ResultController::exportRoster()` add `GET /results/roster/export` (`results.roster.export`, `can:results.view` + `throttle:exports`, `format=xlsx|pdf` default `xlsx`) applying Results-index filters over all active students, with filter-preserving `Export Excel`/`Export PDF` links, landscape `results/pdf/roster.blade.php` (school/filter header, summary cards, readiness badges, empty state), and 404 for foreign/invalid year/term IDs or unknown formats. `AttendanceAnalysisTest` extended to 8/183 for daily/weekly/monthly/custom attendance PDF exports; new `DemoSchoolSeedersTest` **2 tests / 90 assertions** and `ResultRosterExportTest` **5 tests / 69 assertions**; full suite **417 tests / 13231 assertions** across 73 classes; 410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 35 migrations/99 tables/84 models/38 factories/157 Blade views/81 controllers, 89 permissions/17 roles/10 schedules unchanged; no dependency/config/env/API v1/OpenAPI/SDK/schema change; local MariaDB seeding ran for both schools; pass 69 CI run 52752073745 on commit `5df1723` (code commit `4f96dac`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice visual review of XLSX workbooks remains outstanding |
| 100 | Configurable custom-report snapshot and scheduled-delivery formats (pass 71) | **Verified** | New migration `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds `report_definitions.snapshot_format` (`string(10)` default `csv` after `schedule`; 36 migrations = 33 application + 3 framework, 99 tables), applied, rolled back with `--step=1` and re-applied on local MariaDB. `ReportDefinition` adds `SNAPSHOT_FORMATS` (`csv` => CSV, `xlsx` => Excel (XLSX), `pdf` => PDF, `html` => Standalone HTML), fillable `snapshot_format`, `snapshotFormat()` (case/whitespace normalization with `csv` fallback for legacy/unknown values) and `snapshotFormatLabel()`; `ReportDefinitionFactory` defaults to `csv`. `ReportBuilderService` adds `formatMeta()` (content type/extension for `csv|xlsx|pdf|html`), uses it for download headers/filenames, and makes `generateSnapshot()`/`snapshotPath()`/`downloadSnapshot()` format-aware (CSV keeps existing `writeCsv()` flow/path; XLSX uses lazy row-counting `exportRows()` + `XlsxWriterService`; PDF uses DomPDF A4 landscape and HTML uses the shared `reports/custom/pdf/export.blade.php` template; non-CSV failures clean partial files; `report.snapshot_generated` audits include `format`). `ReportDefinitionController` validates nullable `snapshot_format` with `Rule::in(...)`, defaults omitted/blank to the existing definition format or `csv`, persists/audits `snapshot_format`, clears stale snapshot and delivery state when type, filters or format change (delivery-only changes reset delivery state), and uses format-labeled snapshot success messages. `ReportDeliveryService` emails format-specific attachments/body (`Format: {label}`, `The {label} snapshot is attached...`, extension/MIME from `formatMeta()`) and uploads snapshots plus `.sha256` sidecars in any format; `SchoolNotificationMail`/`EmailManager`/`EmailNotifier`/`SendEmailJob` accept optional `attachmentMime` defaulting to `text/csv` and propagate it across retries. Index builder adds the required `snapshot_format` select; index/preview show format labels/status/confirm prompts; `RunScheduledReportsCommand` description updated. `CustomReportBuilderTest` extended to **6 tests / 370 assertions** (new pass 71 test **1 test / 78 assertions**), `ReportDeliveryTest` extended to **4 tests / 152 assertions** (new pass 71 test **1 test / 19 assertions**); full suite **420 tests / 13396 assertions** across 73 classes; 410 routes/99 tables/84 models/38 factories/158 Blade views/81 controllers/89 permissions/17 roles/10 schedules unchanged; no route/permission/role/schedule/dependency/config/env/API v1/OpenAPI/SDK change (still 55 operations) and no JS/assets changed; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; snapshot/delivery XLSX/PDF/HTML artifacts are structurally tested only with manual Excel/LibreOffice/PDF/HTML and live SMTP/off-site/queue-worker verification outstanding (K-68) |
| 99 | Custom report-builder XLSX/PDF/HTML exports (pass 70) | **Verified** | `ReportBuilderService` adds `EXPORT_FORMATS = ['csv', 'xlsx', 'pdf', 'html']`, injects `XlsxWriterService` and makes `download(ReportDefinition, string $format = 'csv')` format-aware: empty/whitespace input defaults to CSV, unknown formats return 404, and the existing streamed CSV path is unchanged. XLSX uses the same formatted report columns/rows through `exportRows()` and `XlsxWriterService::build()` (single-sheet inline strings, bold/frozen header) with XLSX content type, slug/date attachment filename and no-store cache headers. PDF and standalone HTML share `resources/views/reports/custom/pdf/export.blade.php` with `documentData()` (definition, school, columns, rows, filter descriptions, row count, generated time); PDF renders via DomPDF A4 landscape, while HTML is returned as a self-contained `text/html; charset=UTF-8` attachment. The template provides school/report/filter/row-count metadata, semantic table headers (`scope="col"`/`scope="row"`), empty state, `@page` margins, page-break protection, repeating `thead` and a data-protection footer note. `ReportDefinitionController@export()` validates/normalizes `format` under the existing `reports.export` permission and `throttle:exports` with no new route. Preview/index views keep the CSV link and add accessible export button groups with XLSX/PDF/HTML options; snapshots and scheduled delivery remain CSV-only. `SecurityHeadersTest` excludes `reports/custom/pdf/` from the CSP inline-style view scan. `CustomReportBuilderTest` extended to **5 tests / 292 assertions** (new Pass 70 test **1 test / 64 assertions**); full suite **418 tests / 13298 assertions** across 73 classes; 410 routes unchanged, 35 migrations/99 tables/84 models/38 factories/158 Blade views/81 controllers, 89 permissions/17 roles/10 schedules unchanged; no schema/permission/role/dependency/config/env/API v1/OpenAPI/SDK change; manual Excel/LibreOffice/Google Sheets workbook review and manual PDF/HTML visual/accessibility review remain outstanding (K-67) |

| 101 | Additional custom-report data sources: library circulation, staff attendance and staff leave (pass 72) | **Verified** | `ReportDefinition::TYPES` adds `library`, `staff_attendance` and `staff_leave`; `ReportBuilderService` adds `LOAN_STATUSES`/`STAFF_ATTENDANCE_STATUSES`/`LEAVE_TYPES`/`LEAVE_STATUSES`/`DATE_RANGE_TYPES`, school-scoped filter keys/rules/options (library title/loan status, staff/attendance status, staff/leave type/leave status plus shared date range and overlap semantics), filter descriptions and school-scoped queries/columns/rows reusing existing preview/export/snapshot/delivery paths; builder view adds accessible selectors and shared date-range inputs. No schema change, routes/permissions/roles/schedules/API unchanged. `CustomReportBuilderTest` 7/488 covers filters/rows/columns/validation/tenant isolation |
| 102 | Auto-populated promotion certificates with PDF output (pass 73) | **Verified** | `CertificateService` adds promotion-certificate issuance/find-or-create from published results and an applied promotion decision to the next grade, uses published averages/ranks, stores a JSON `meta` snapshot without a migration, and raises validation errors when academic year, published results, or promotion decision is missing. `CertificateController` adds single/bulk promotion certificate routes (`POST /certificates/promotion/{student}`, `POST /certificates/promotion/bulk`) and `GET /certificates/{certificate}/pdf`, updates certificate list/show/PDF views and public verification details, and audits issuance. `CertificatePromotionTest` 3/56 covers automatic population, duplicate reuse, missing-eligibility refusal, batch issuance, PDF output and permission/tenant guards. |
| 103 | Printable timetable PDFs with titled teacher names (pass 74) | **Verified** | New migration `2026_12_31_123023_add_marital_status_to_teachers_table.php` adds nullable `teachers.marital_status` (`unmarried|married`); `Teacher::titledName()` renders `Mr.` for male teachers, `Mrs.` for married female teachers and `Miss` for unmarried/unspecified female teachers. Shared `TimetableService::grid()` feeds new landscape A4 printable PDF endpoints for school staff (`GET /timetable/pdf`, `timetable.pdf`) and linked parents (`GET /portal/parent/children/{student}/timetable/pdf`, `portal.parent.timetable.pdf`); the PDF template includes school header/contact, academic year, class/section, student-copy metadata, weekly day/time grid with subject/teacher/room cells, footer, and teacher-title legend. `TimetablePdfTest` 3/32 covers grid data, titles, PDF content, parent linked-child access and permission/tenant guards. |
| 104 | Audited corrections for published and locked exam results (pass 75) | **Verified** | New migration `2026_12_31_183131_create_exam_mark_corrections_table.php` creates `exam_mark_corrections` (`school_id`, `exam_id`, `student_id`, `exam_mark_id`, old/new marks/absence, reason, `corrected_by`, timestamps; 38 migrations = 35 application + 3 framework, 100 tables); new `ExamMarkCorrection` model/factory and `Exam::corrections()` relation. New `POST /exams/{exam}/marks/correct` (`exams.marks.correct`) under new `exams.correct` permission (granted to `school_admin`/wildcard admins, `principal`, `academic_director`, `exam_officer`; 90 permissions, 17 roles unchanged). `ExamController@correctMark()` allows published or locked results only, requires an existing mark, a reason (5-1000 chars), valid bounded marks or absence, and a changed value; transactionally records old/new correction history, updates the mark, appends a `corrected` result-approval entry and writes an `exam.mark_corrected` audit log with old/new values. Exam detail view adds a correction form for authorised staff and correction history table; locked-results copy points to audited corrections. `ExamMarkCorrectionTest` 4/53 covers audit history/results update, permission/role boundaries, validation/publication guards, locked absent/mark corrections and cross-school 404 denial. |
| 106 | Admission/enrollment certificates, QR verification, reissue history and student ID card PDFs (pass 77) | **Verified** | New migration `2026_12_31_190248_create_certificate_reissues_table.php` creates `certificate_reissues` (`school_id`, unique `certificate_id`, nullable `replacement_certificate_id`, `reason`, `reissued_by`, `reissued_at`, timestamps; 40 migrations = 37 application + 3 framework, 102 tables); new `CertificateReissue` model/factory, `CertificateFactory`, and `Certificate` reissue relations plus `verificationPayload()`/`verificationQrSvg()` pure-PHP QR SVG. `CertificateController` adds `admission` and `enrollment` types snapshotting enrolment/year/grade/section/admission data into `meta` and requiring an active enrolment; show/PDF views render logo, inline QR, statements and reissue notices/history. `POST /certificates/{certificate}/reissue` (`certificates.reissue`, `certificates.issue`) calls `CertificateService::reissue()` to create a replacement with a new verification number, copied metadata, `certificate_reissues` row and `certificate.reissued` audit; each certificate reissues once while replacements can chain. Public verification shows reissued/replacement provenance and status. `GET /students/{student}/id-card/pdf` (`students.id-card.pdf`, `students.view`) renders the designed ID card PDF with logo/optional photo. `CertificateLifecycleTest` 3/102 and `StudentIdCardPdfTest` 1/13 cover snapshots, validation, QR/PDF output, reissue history/audits/duplicate/chain rules, permission/tenant guards, public verification and ID card PDF guards. Permissions/roles/schedules unchanged. |
| 105 | Student registration form, transfer workflow and re-admission history (pass 76) | **Verified** | New migration `2026_12_31_184800_create_student_readmissions_and_extend_transfers.php` adds nullable `student_transfers.destination_school` and creates `student_readmissions` (`school_id`, `student_id`, `academic_year_id`, `grade_level_id`, `section_id`, `previous_status`, `readmitted_on`, `reason`, `created_by`, timestamps; 39 migrations = 36 application + 3 framework, 101 tables); new `StudentTransfer`/`StudentReadmission` models/factories, `Student::transfers()`/`readmissions()` relations, `students.registration-form` printable view and `POST /students/{student}/transfer` (`students.transfer`, `students.edit`). Transfer requires active student/enrolment, today-or-past date on/after enrolment, a target IEMS school or destination name, reason and validates tenant/selection boundaries; transactionally closes enrolment as transferred, marks student transferred, suspends portal account, records history and audits `student.transferred`. Recording a new enrolment for a transferred/archived student creates a `student_readmissions` row, restores active status and reactivates a suspended portal account with audit `student.readmitted`; show view renders transfer and re-admission history and the new enrolment form exposes `re_admission_reason`. Existing permissions/roles/schedules unchanged. `StudentRegistrationAndTransferTest` 4/66 covers registration form rendering/tenant/permission guards, transfer history and account suspension, validation/role/cross-school guards, and re-admission restoration/history/audit. |

| 108 | Controlled duplicate student detection and record merging (pass 79) | **Verified** | New migration `2027_01_01_175633_add_merge_tracking_to_students_and_create_student_merges_table.php` adds nullable indexed `students.merged_into_student_id` (self FK `nullOnDelete` outside SQLite) and creates `student_merges` (`school_id`, unique `source_student_id`, `target_student_id`, JSON `source_snapshot`/`target_snapshot_before`/`moved_fields`/`record_counts`/`conflicts`, reason, `merged_by`, `merged_at`, timestamps, school/merged_at and school/target indexes; 42 migrations = 39 application + 3 framework, 103 tables), applied locally on MariaDB. New `StudentMerge` model with casts/relations; `Student` adds fillable `merged_into_student_id`, `mergedInto()`, `merges()`, `isMerged()` and cycle-safe `resolvedMergeTarget()`. New `StudentMergeService` detects same-school active non-merged candidate pairs by normalized first+last name + DOB, national ID, registration number, shared guardian record and shared guardian phone; `sharedSignals()` lists matched signals; `preview()` returns move/conflict counts, guardian/portal plans and blank profile fields without mutating data; transactional `merge()` locks both records, fills blank target profile fields (array-merging `sociodemographic`/`support_needs`), dedupes guardian links preserving primary/emergency flags and filling blank relationships, moves or suspends portal accounts, moves 23 related record groups while preserving conflicting unique/same-year rows on the archived source, snapshots both records, stores `student_merges`, soft-deletes the source with its merge pointer and audits `student.merged`. New `StudentMergeController` routes `GET /students/duplicates` (`students.duplicates`), `GET /students/duplicates/preview` (`students.merge.preview`) and `POST /students/merge` (`students.merge`) before `/students/{student}`, guarded by `students.view` + new `students.merge` permission (91 permissions, 17 roles unchanged; granted to `registrar` and wildcard admins, seeder re-run locally). Views `students/duplicates.blade.php` and `students/merge-preview.blade.php`; students index links duplicate review; `students.show` uses `withTrashed()` and redirects merged sources to the surviving master profile, shows merge history and hides mutating forms on archived profiles. Merged records are excluded from roster/default/duplicate queries. New `StudentDuplicateMergeTest` 4/124 verifies signals/candidates/permissions/tenant/preview/archived UI, full controlled merge/conflict preservation/profile fill/guardian/portal/snapshots/audit/history/redirect/roster exclusion, duplicate portal suspension, and endpoint validation/confirmation/self/cross-school/archived guards. |
| 109 | Student Excel/XLSX import support (pass 80) | **Verified** | New `App\Services\XlsxReaderService` parses dependency-free `.xlsx` workbooks via PHP `ZipArchive`/DOM/XML without adding PhpSpreadsheet: resolves the first worksheet via workbook relationships (with `sheet1.xml` fallback), reads shared strings, inline strings, formula cached strings and sparse cell references, enforces 10,000-row/256-column caps, rejects `DOCTYPE` XML and invalid shared-string indexes, and converts built-in/custom date number formats using 1900/1904 date systems. `StudentImportService` injects the reader; `normalizeUploadContents()` converts `.xlsx` to CSV and returns `source_format`, stored in wizard temp state. `StudentImportController` and legacy `StudentController@import` accept CSV/TXT/XLSX, show Excel/CSV messages and audit `Imported N student(s) from Excel|CSV` with `source_format`; `GET /students/import/template?format=xlsx` returns the same headers/example as `students-import-template.xlsx` (Excel MIME) via `XlsxWriterService`, with CSV remaining the default. `config/uploads.php` `student_csv` allows `csv`, `txt`, `xlsx` (4 MB unchanged); the wizard accepts `.xlsx`, links both templates and uses format-neutral copy; the students index button reads `Import CSV/Excel`. New `XlsxStudentImportTest` 3/79 covers reader parsing, template download, full wizard flow (dates/numbers/mapping/preview/validation/confirm/guardian/enrollment/registration number/audit/state cleanup/404s), legacy route and malformed/missing-sheet/invalid-XML/empty/unsupported `.xls` rejection without records. No route/schema/model/factory/permission/role/API v1/OpenAPI/SDK dependency/env/JS changes; manual Excel/LibreOffice/Google Sheets review remains K-70. |
| 110 | Dedicated parent/guardian management (pass 81) | **Verified** | New `App\Services\GuardianManagementService` centralizes guardian contact normalization/validation (combined `phone`/`alt_phone`/`preferred_channel` errors, blank `alt_phone` to null), create/update with global phone uniqueness (creation refuses a duplicate phone and directs staff to the existing guardian directory; phone changes reset verification), primary/emergency student link/unlink handling, idempotent verify/unverify and transactional idempotent parent-portal account provisioning, auditing `guardian.created`, `guardian.updated`, `guardian.phone_verified`, `guardian.phone_unverified`, `guardian.account_created`, `guardian.linked` and `guardian.unlinked`. New `App\Http\Controllers\GuardianController` and 11 web routes under `guardians.*`: directory/profile under `guardians.view`; create/store/edit/update/verify/unverify/account/student-link/student-unlink under `guardians.manage`, preserving existing `students.guardians.*` routes/contracts. Visibility and actions are scoped through `student_guardians` links to students in the active school (including soft-deleted/merged students for review); `guardians` remains globally shared without `school_id`; archived/merged links are review-only (unlink disabled, portal account creation blocked unless a current active student link exists). New views `resources/views/guardians/{index,create,edit,show}.blade.php`, sidebar `Guardians` link under `guardians.view` and students-index directory link. New `GuardianManagementTest` 8/341; updated `AccessibilityTest` 18/2286, `ResponsiveTablesTest` 4/328, `SecurityHeadersTest` 13/513 and `OnboardingAndEmptyStatesTest` 4/284; full suite 467/15148 across 83 classes; 436 routes (378 web + 55 API v1 + 2 callbacks + 1 CSP report), 42 migrations (39 application + 3 framework), 103 tables, 89 models, 43 factories, 170 Blade views, 83 controllers, 91 permissions, 17 roles and 10 schedules unchanged; no schema/model/factory/permission/role/API v1/OpenAPI/SDK/dependency/env/JS changes; manual browser/screen-reader walkthrough remains K-71. |
| 107 | Student master register, authoritative roster generation and registration numbers (pass 78) | **Verified** | New migration `2027_01_01_094932_add_registration_number_to_students_table.php` adds nullable `students.registration_number` (`string(40)` after `student_number`) and unique `(school_id, registration_number)` (41 migrations = 38 application + 3 framework, 102 tables), applied locally on MariaDB. `Student` adds fillable `registration_number` and `displayRegistrationNumber()` fallback to `student_number`; admission/create/update/registration form/PDF form/import template/export/search/API resource/OpenAPI Student schema handle the field with trimmed normalization, per-school uniqueness including soft-deleted rows and duplicate import checks. New `StudentRosterService` defines the authoritative school-scoped roster over `student_enrollments`: default current/latest academic year; filters by school context, academic year, grade, section, subject (grade constraint when set), class teacher (`sections.class_teacher_id`, honorifics), gender, enrollment status, student status and search; historical enrolments included, archived soft-deleted students included for non-active statuses via `withTrashed()`, active status excludes trashed, row fields include student ID/photo/name/gender/grade/section/guardian phone/registration number/academic status, with pagination/filter-summary helpers and `activeStudentsQuery()`/`studentIds()`. New `StudentController@roster()`/`@rosterExport()` routes `GET /students/roster` (`students.roster`) and `GET /students/roster/export` (`students.roster.export`, `students.view` + `students.export` + `throttle:exports`, `format=csv|xlsx|pdf`) with `students/roster.blade.php` (filters, print button, filter summary, photos/fallbacks, pagination, export links) and landscape `students/pdf/roster.blade.php` (logo, filter summary, stats, required columns, scoped headers, repeating head); `students/index` links Master roster and student photo route resolves trashed students. Attendance `mark`/`store`/sync, exam `show`/`storeMarks`/`submit`/`responses`/`storeResponses` and `ExamMarkImportService::buildRoster()`, and `ResultController@filteredStudentsQuery()` share the roster service; attendance `mark()` returns empty without a current year while `store()` rejects submissions with no active roster student and skips non-roster IDs. `StudentRosterTest` 9/373; `StudentAdmissionTest` 7/72; `StudentImportWizardTest` 5/113; `AccessibilityTest` 18/2221; permissions/roles/schedules unchanged. |

## 2. Detail per module

### Platform and provisioning — Verified
`Platform\SchoolController`, `SchoolContextController`, `SchoolProvisioner`.
Tests: `SchoolRegistrationTest` (defaults, admin account + forced change, grading scale,
template, audit row, non-platform forbidden, unique code).

### Tenancy — Verified
`BelongsToSchool`, `TenantContext`, `ResolveTenant`, `Controller::ensureTenant`.
`ResolveTenant` is ordered before `SubstituteBindings` in `bootstrap/app.php` so implicit
route-model bindings are tenant-scoped (cross-school records resolve to 404).
Tests: `TenantIsolationTest` (student list scope, cross-school 404, platform school switch,
invoice isolation), plus cross-school 404 assertions across other feature tests.

### Auth and RBAC — Verified
`LoginController`, `ProfileController`, `AccessControlSeeder`, `Gate::before`.
Tests: `AccessControlTest` (teacher/finance boundaries, no platform permission in school
roles, suspended login, username login, forced change), `AdminAndDocumentsTest` (profile
password change clears `must_change_password`, login throttling), `StaffAttendanceAndLeaveTest`
(view-only role cannot mutate), `IndicatorsAndAccountManagementTest` (profile update with
unique email and ignored privileged fields, audit row; role deletion blocks system/platform/
assigned roles and detaches permissions for unused roles). Pass 16 adds two-factor
authentication (`Totp`, `TwoFactorService`, `TwoFactorChallengeController`,
`ProfileTwoFactorController`, `EnsureTwoFactorEnrollment`): tested in
`TwoFactorAuthenticationTest` (see section below). Pass 28 adds session/credential
revocation via `CredentialRevocationService` (see credential/session section below):
admin password/2FA resets and suspension revoke target sessions, remember token and API
tokens; profile password change regenerates the current session and revokes other
sessions/tokens; own non-privileged 2FA disable revokes API tokens; forced-password users
can log out (`CredentialRevocationTest`). Pass 29 adds password-plus-code throttled
recovery-code regeneration (`TwoFactorAuthenticationTest`).

### Two-factor authentication — Verified (pass 16, F-34)
`App\Support\Totp`, `App\Services\TwoFactorService`,
`App\Http\Controllers\Auth\TwoFactorChallengeController`,
`App\Http\Controllers\ProfileTwoFactorController`,
`App\Http\Middleware\EnsureTwoFactorEnrollment` (appended after `EnsurePasswordIsCurrent`),
views `auth/two-factor.blade.php` and `profile/two-factor.blade.php`, migration
`2026_12_17_194719_add_two_factor_columns_to_users_table`.

- `User::PRIVILEGED_ROLE_SLUGS` (`super_admin`, `multi_school_admin`, `school_admin`,
  `principal`, `vice_principal`, `academic_director`, `registrar`, `exam_officer`,
  `finance_officer`, `hr_officer`, `ict_admin`) and any platform-scoped role are
  privileged; `two_factor_secret` and `two_factor_recovery_codes` are encrypted and hidden.
- TOTP is RFC 6238 SHA-1, 6 digits, 30-second period with ±1 step tolerance; replay
  protection records `two_factor_last_timestep`. 8 recovery codes are stored as bcrypt
  hashes in the encrypted array and consumed on use; provisioning URI and QR SVG use the
  existing pure-PHP `QrCode` generator.
- `GET/POST /two-factor/challenge` (guest) verifies TOTP or recovery code after password
  check, re-checks active user and school status, throttles at 5 attempts/60 s per user+IP
  (`two-factor:`), preserves remember-me and forced-password-change redirect, and only then
  logs the user in (`auth.login`, `last_login_at`).
- Privileged users without confirmed 2FA are redirected by `EnsureTwoFactorEnrollment` to
  `GET /profile/two-factor` until enrolment, with profile 2FA/password and logout exempt.
  Profile routes require the current password for setup and disable; privileged accounts
  cannot disable 2FA; recovery codes are flashed once after confirmation. Admin reset
  (`POST /users/{user}/reset-two-factor`, `users.manage`) refuses self-reset and
  platform-admin targets for non-platform admins, is tenant-scoped and audits.
- API login requires `two_factor_code` for enabled accounts, returns 403 for unenrolled
  privileged accounts and throttles failed/invalid verification (422) at 5 attempts/60 s
  per user+IP (`api-two-factor:`); tokens are only issued after valid verification.
- Audit actions: `auth.two_factor_challenge_issued`, `auth.two_factor_failed`,
  `auth.two_factor_passed`, `auth.two_factor_setup_started`,
  `auth.two_factor_confirm_failed`, `auth.two_factor_enabled`,
  `auth.two_factor_disabled`, `auth.two_factor_recovery_codes_regenerated`,
  `auth.two_factor_recovery_codes_regenerate_failed`, `auth.api_two_factor_failed`,
  `user.two_factor_reset`.
- Pass 29 adds recovery-code regeneration: enabled accounts (privileged or not) can submit
  the current password plus a valid TOTP or remaining recovery code at
  `POST /profile/two-factor/recovery-codes`; failures are throttled at 5 attempts/60 s per
  user+IP (`two-factor-regenerate:`), previous codes stop working immediately, the TOTP
  secret is unchanged, the 8 new codes are flashed once, and success/failure is audited.
- Limitations: web-only enrolment; no WebAuthn/push factor; optional 2FA for non-privileged
  users. Pass 28 closes the old token-revocation gap: disabling own non-privileged 2FA
  revokes all API tokens while keeping browser sessions, and admin 2FA reset revokes
  sessions, remember token and API tokens; enabling 2FA leaves existing API tokens intact
  but they must supply TOTP on subsequent API calls. Tests:
  `TwoFactorAuthenticationTest` (19 tests / 326 assertions) and `CredentialRevocationTest`
  (9 tests / 67 assertions).

### Two-factor recovery-code regeneration - Verified (pass 29)

`TwoFactorService::regenerateRecoveryCodes(User $user)` + `ProfileTwoFactorController::regenerateRecoveryCodes`
+ `POST /profile/two-factor/recovery-codes` (`profile.two-factor.recovery-codes`) + form in
`resources/views/profile/two-factor.blade.php`.

- Requires an authenticated session, `current_password` and a valid `code` verified through
  `TwoFactorService::verify()` (TOTP with replay protection, or a remaining recovery code
  consumed on use); accounts without enabled 2FA are refused with a flash error.
- Failed code attempts (valid password) are throttled at 5 attempts/60 s per user+IP under
  `two-factor-regenerate:` and audited `auth.two_factor_recovery_codes_regenerate_failed`.
- Success generates 8 new codes, stores bcrypt hashes in the encrypted
  `two_factor_recovery_codes` column, overwrites the old set, keeps the TOTP secret, flashes
  the new codes once with a success message and audits
  `auth.two_factor_recovery_codes_regenerated`.
- The form is shown on `/profile/two-factor` for enabled accounts, including privileged
  accounts (disabling remains blocked for privileged roles). Regeneration does not revoke
  sessions or API tokens. Tests: `TwoFactorAuthenticationTest` (19 tests / 326 assertions,
  including service old-code invalidation, password/code validation, disabled-2FA and guest
  guards, five-failure throttling, TOTP and recovery-code regeneration, secret preservation
  and audits).

### Credential and session lifecycle - Verified (pass 28)

`App\Services\CredentialRevocationService` is injected into `UserManagementController`,
`ProfileController` and `ProfileTwoFactorController`.

- `revokeAll(User $user, ?string $exceptSessionId = null)` runs in a database transaction:
  deletes `sessions` rows for the user (optionally keeping one session id), deletes Sanctum
  tokens via `revokeTokens()` and rotates `remember_token`; returns
  `['sessions' => int, 'tokens' => int]`.
- `UserManagementController`: admin password reset, admin 2FA reset, suspension toggle and
  status change to `suspended` via user update revoke all target credentials and record the
  revoked counts in audit descriptions; self-suspension through update is refused with 422.
- `ProfileController::passwordUpdate` regenerates the current session id and revokes all
  other database sessions, rotates the remember token and revokes all API tokens.
- `ProfileTwoFactorController::disable` revokes API tokens for non-privileged accounts while
  keeping browser sessions.
- `EnsurePasswordIsCurrent` exempts `logout`, so forced-password-change sessions can sign
  out. Tests: `CredentialRevocationTest` (9 tests / 67 assertions).

### Audit log export and retention - Verified (pass 17, F-36; row cap/cursor pass 30)
`AuditLogController` (`index`, `export`), `AuditPruneCommand`, `config/audit.php`,
`resources/views/audit/index.blade.php`, route `audit.export` (`GET /audit/export`),
permission `audit.export`, schedule `audit:prune` daily 02:15.

- CSV export uses the same `action`, `user_id`, `from`, `to` and `q` filters as the audit
  screen, streams rows in UTF-8 (`When`, `Actor`, `Actor email`, `Action`, `Description`,
  `Target type`, `Target ID`, `School`, `IP address`, `Old values`, `New values`) and is
  bounded to rows existing before the export; text cells starting with `=`, `+`, `-`, `@`,
  tab or CR are prefixed with `'`.
- Tenant users export only their school; platform administrators export all schools. Every
  export writes `audit.exported` with the filter values plus pass 30 `limit`, `after_id`,
  `truncated` and `next_after_id`; the route is throttled by the `exports` limiter (10/min).
- Pass 30 adds `config('audit.export_max_rows')` from `AUDIT_EXPORT_MAX_ROWS` (default
  10000, floored at 1), optional `limit` (`1..cap`, validated) and `after_id` (>=0),
  ascending-id streaming capped at `limit`, `X-IEMS-Export-Limit` /
  `X-IEMS-Export-Truncated` / `X-IEMS-Export-Next-After-Id` response headers, and the
  configured row cap in the audit screen note. The snapshot upper bound (`max(id)`) is
  computed before the `audit.exported` row is written, so an export never includes itself
  even when paging. Tests cover three-page cursor traversal with no duplicates/omissions,
  header values, `limit` validation/override and configuration floor.
- `audit.export` is granted to `multi_school_admin`, `principal` and `ict_admin` (plus the
  `super_admin`/`school_admin` wildcards); catalogue **85 -> 86**, roles remain 17.
- `config/audit.php` sets `retention_days` from `AUDIT_RETENTION_DAYS` (default 365) and
  `minimum_retention_days` (30). `audit:prune` refuses a shorter window without `--force`,
  supports `--dry-run` and `--days=`, deletes in 1,000-row chunks and records
  `system.audit_pruned` with cutoff, days and deleted count. The audit screen shows an
  anchor-preserving Export CSV button, cap/paging hint and retention note.
- Remaining limitations (K-57): pruning depends on the Laravel scheduler and is recoverable
  only from database backups; formula neutralisation prefixes content instead of stripping
  it; exported CSVs contain sensitive PII. Tests:
  `AuditLogExportAndRetentionTest` (8 tests / 117 assertions).

### File upload safety - Verified (pass 18, F-38; archive entry scanning pass 31)
`config/uploads.php`, `App\Rules\ValidUpload`, `App\Services\UploadService`,
`App\Services\UploadScanner`, `StudentController`, `StudentImportController`,
`SettingsController`, `Lms\LibraryController`, `Lms\CourseController`,
`Lms\AssignmentController`.

- Named profiles set allowed extensions, maximum size and disk for all upload surfaces.
  `UploadService::check()` rejects unsafe filenames (path/control characters, leading dots,
  over-long names, blocked script/executable segments such as `notes.php.pdf`), disallowed
  extensions, empty/oversized files and content that does not match the extension: PDF
  header, image type via `getimagesize` plus 40M-pixel cap, OLE header for legacy Office,
  ZIP + expected internal entry for `docx`/`pptx`/`xlsx`, readable ZIP, MP4 `ftyp` box, and
  NUL-free UTF-8 for CSV/TXT. Client-supplied MIME is ignored.
- `UploadScanner` reads in 64 KB chunks for the EICAR test signature and `<?php`/`<?=`
  script tags; scanner failures are audited as `security.upload_blocked` with original name,
  extension and reason. Pass 31 inspects ZIP and Office Open XML containers after
  decompression: entry count and total uncompressed size are bounded by
  `uploads.limits.max_archive_entries` (default 1000) and
  `uploads.limits.max_archive_uncompressed_kb` (default 102400) against declared and streamed
  sizes; encrypted entries, nested ZIP archives, unsafe entry paths and blocked
  script/executable entry names are rejected; each decompressed entry is scanned in 64 KB
  chunks for EICAR and script tags. When `UPLOAD_SCANNER_COMMAND` is configured, the
  external command runs after built-in checks with `UPLOAD_SCANNER_TIMEOUT` (default 30 s);
  non-zero exit, timeout or execution failure rejects the upload (fail closed).
- `UploadService::store()` stores accepted files under a UUID filename with the verified
  extension on the profile disk and returns the sanitized original name, canonical MIME
  type and size; LMS materials persist the canonical MIME and original name. Replacement
  deletes the previous stored file only after the new one validates and stores.
- Applied to student admission/update photo, school logo, legacy CSV/Excel import, CSV/Excel
  wizard analyze (pass 80 adds `.xlsx` to the `student_csv` profile), LMS library materials,
  lesson files, assignment attachments and student
  submission replacement; existing permissions/routes enforce ownership and tenant scope
  (e.g. cross-school lesson upload returns 404). No new routes, permissions, roles or
  migrations. Limitations (K-58, narrowed by pass 31): no bundled antivirus engine,
  heuristic/signature detection only, legacy Office formats share the OLE signature, public
  logos remain publicly served by design and external scanning is optional/fail-closed.
  Tests: `FileUploadSafetyTest` (8 tests / 121 assertions; pass 18 added 6/87 and pass 31
  added compressed-entry scanning, path/extension/nested/encrypted checks and
  entry-count/expansion limits).

### Browser security headers and CSP — Verified (pass 19, F-39; `style-src 'self'` pass 22)
`App\Http\Middleware\SecurityHeaders`, `bootstrap/app.php` (global append and
`withExceptions()->respond`), `App\Providers\AppServiceProvider` (`@cspNonce` Blade
directive), `public/assets/app.css`, `public/assets/app.js` and layout script includes.

- `SecurityHeaders` generates a fresh 18-byte base64 nonce per request, shares it through
  the request attributes and `View::share`, and applies the CSP plus
  `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy:
  strict-origin-when-cross-origin`, `Permissions-Policy` (camera/microphone/geolocation/
  payment/usb disabled), `Cross-Origin-Opener-Policy: same-origin`,
  `X-Permitted-Cross-Domain-Policies: none`, and HSTS (`max-age=31536000; includeSubDomains`)
  only when the request is HTTPS. Exception-rendered 4xx/5xx responses get the same headers.
- CSP: `default-src 'self'`; `script-src 'self' 'nonce-{nonce}'` (no `unsafe-inline` or
  `unsafe-eval`); `style-src 'self'` (no `unsafe-inline`); `img-src 'self' data:`; `font-src
  'self'`; `connect-src 'self'`; `media-src 'self'`; `object-src 'none'`; `base-uri 'self'`;
  `form-action 'self'`; `frame-ancestors 'none'`; `worker-src 'self'`; `manifest-src
  'self'`.
- Inline Blade handlers (`onsubmit`/`onclick`/`onchange` confirmations, auto-submit selects,
  print buttons, mark-all attendance, sidebar toggle, refund payment form action and the
  public verify redirect) were replaced by `data-confirm`, `data-auto-submit`, `data-print`,
  `data-mark-all`, `data-sidebar-toggle`/`data-sidebar-close`,
  `data-refund-payment`/`data-refund-form`/`data-refund-base` and `data-verify-search`
  handled by `public/assets/app.js`, which is loaded by the app layout, guest/public layouts
  and error layout. Remaining inline scripts use `nonce="@cspNonce"`.
- Pass 22 moved all inline `style` attributes and `<style>` blocks in CSP-covered Blade
  templates into `public/assets/app.css` (`iems-*` utility classes, public hero/school-card/
  school-hero, library label SVG, certificate print rules; `@stack('styles')` removed from
  the app layout). Dynamic progress bars use quantized 5% width classes (`iems-w-pct-0` …
  `iems-w-pct-100`) with `role="progressbar"`/`aria-valuenow`. Email and dompdf-only PDF
  templates keep inline styles because they are not CSP-governed HTML.
- Pass 32 added CSP violation report collection: `report-uri`/`report-to` directives and a
  `Reporting-Endpoints` header point at `POST /security/csp-report`, an unauthenticated but
  throttled (60/min/IP) endpoint that accepts legacy and Reporting API payloads, rejects
  unsupported/malformed/oversized/excessive bodies, sanitises and caps the logged fields, and
  writes `csp.violation` to the daily `csp` channel without database or audit rows.
- Pass 34 added `security.csp.report_only` (`CSP_REPORT_ONLY`, default false): when enabled
  `SecurityHeaders` emits `Content-Security-Policy-Report-Only` with the full policy instead
  of `Content-Security-Policy` (including exception responses) while keeping reporting
  directives; `config/trustedproxy.php` reads `TRUSTED_PROXIES` for Laravel's global
  `TrustProxies` middleware so forwarded `X-Forwarded-Proto: https` from configured proxies
  enables HSTS and spoofed headers from untrusted peers are ignored.
- No new permissions, roles, migration or tables (1 new route). Limitations recorded as
  K-59: HSTS depends on `TRUSTED_PROXIES`/forwarded headers being correctly configured at
  the TLS terminator, confirmation/print/auto-submit controls require `app.js` (server-side
  authorization and normal form submission are unchanged), the report collector is
  unauthenticated but validated/throttled/log-only, and CSP does not replace output escaping.
  Tests:
  `SecurityHeadersTest` (13 tests / 445 assertions: policy/report headers, report-only mode
  on app and error responses, trusted/untrusted proxy HSTS detection, sanitised legacy
  logging, Reporting API filtering, malformed/oversized/excessive rejection, per-IP
  throttling, rendered app/public pages without inline styles, a static scan of
  CSP-covered Blade views and pass 53 sandboxed package-runtime CSP/frame checks). Dashboard routing fix (2026-12-19):
  `User::dashboardRoute()` corrected to the real `platform.dashboard`/`school.dashboard`/
  `teacher.dashboard`/`student.dashboard`/`parent.dashboard` route names after local XAMPP
  reported `Route [dashboard.platform] not defined`; tested in `DashboardRoutingTest`
  (5 tests / 55 assertions).

### Accessibility and keyboard navigation — Partial (baseline hardened, passes 23–25, F-46)
`resources/views/layouts/app.blade.php`, `partials/sidebar.blade.php`,
`partials/sidebar-nav.blade.php`, `partials/flash.blade.php`, auth/public/error layouts and
views, `public/assets/app.css` and `public/assets/app.js`.

- All HTML layouts include a skip link to `<main id="main-content" tabindex="-1">` and a
  locale-aware `<html lang>`; app/public navigations and the sidebar are labelled landmarks.
- Sidebar active links carry `aria-current="page"`; the mobile toggle exposes
  `aria-controls="app-sidebar"` and `aria-expanded`, which `app.js` updates on toggle/close.
  Pass 24: while open, the sidebar is exposed as a modal dialog (`role="dialog"`,
  `aria-modal="true"`), focus moves to its first focusable link, Tab/Shift+Tab are trapped
  inside, and Escape, the toggle or the overlay close it and restore focus to the toggle.
  The account menu button and notification link have descriptive accessible names.
- Decorative icons are marked `aria-hidden="true"` (868 static icons plus dynamic cases);
  table headers carry `scope="col"` (524 added); the icon-only library copy delete button
  has an accessible label; the public certificate verification input has a label.
- Pass 24: all 87 controls in GET search/filter forms across 40 Blade views carry explicit
  `aria-label` names; analytics `monthChart` and attendance `attendanceChart` canvases
  expose `role="img"`, descriptive labels and `aria-describedby` data tables
  (`monthChartData` in a "View chart data" `<details>`, `dailyBreakdown` with hidden
  caption); a static guard requires every Blade `<canvas>` to have `role="img"` and a name.
- Pass 25: 439 previously unlabelled non-GET form controls across 45 Blade views carry
  explicit `aria-label` names (407 derived from the nearest visible `<label>` context and 32
  inline row/modal/dynamic controls given contextual labels), covering create/edit forms,
  modals, approval/feedback forms and inline table row actions; every non-GET control now
  has a programmatic label via `aria-label`/`aria-labelledby`, an associated `<label for>` or
  a wrapping label (one pre-existing attendance status radio is labelled through `<label
  for>`).
- Flash success/warning messages use `role="status"`, errors/validation use `role="alert"`,
  all with `aria-atomic="true"`; login/two-factor/public headings follow h1→h2/h3 order.
- `app.css` provides the hidden-until-focused skip link, `:focus-visible` outlines and a
  `prefers-reduced-motion` rule.
- Pass 55: all 21 modal `.btn-close` buttons across 10 Blade views carry `aria-label="Close"`,
  and the report-card/transcript/receipt/label PDF templates add `lang="en"`, document
  titles, `@page` margins, page-break protection, repeating `thead` headers, scoped
  `th` headers and WCAG AA text/background contrast colors (`#475569`/`#2563d9`, no failing
  `#94a3b8`).
- Tests: `AccessibilityTest` (17 tests / 1701 assertions) adds a quote/parenthesis-aware
  Blade tag scanner static scan of every non-GET form control (excluding
  hidden/submit/button/reset/image), rendered non-GET form label checks on 11
  index/create screens (settings, academic, students create, staff, teachers create, users,
  exams create, announcements, indicators, finance fees, LMS courses create), pass 36
  labels for library renew/status controls, pass 45 WCAG AA CSS contrast regression
  tests for the custom palette/status/badge/icon colors and form-control borders, and pass 55
  modal close-label and PDF template contrast/print/semantic-table checks. Pass 45
  darkens low-contrast custom colors in `public/assets/app.css`. Limitations (K-61/K-40): full
  manual WCAG 2.1 AA contrast/colour-blind/screen-reader audit not done; Bootstrap component
  states outside `app.css` not covered; PDF visual/print/tagged/screen-reader accessibility
  not audited.

### Academic structure — Verified
`AcademicController` + views cover years, terms, grades, sections, subjects, classrooms.
Tests: `AcademicAndDirectoryTest` (year/term CRUD + current toggling, activate/archive/delete
guards, term date validation, duplicate/level validation, quick grade setup idempotence,
classroom/section/subject CRUD and uniqueness, delete guards while in use, audit rows,
cross-school 404). Grade level validation is hard-limited to Grades 7–12, matching the
academic screen inputs and quick setup.

### Timetable — Verified
`TimetableController` + views. Tests: `AcademicOperationsTest` (section/teacher/classroom
clash rejection, non-overlapping slot, slot removal). Pass 14 adds F-29 timetable
substitutions: `TimetableSubstitution`, `TimetableSubstitutionController` and
`timetable/substitutions.blade.php` - `timetable.substitutions.index` (`timetable.view`)
with date/section filters; `store`/`assign`/`destroy` under `timetable.substitutions`
(session must have a teacher, date inside academic year and matching session weekday,
duplicate session/date rejected, substitute must be active same school, not the absent
teacher, free of overlapping regular sessions and same-date substitutions, pending or
assigned creation, replacement with self-exclusion, cross-school 404, audits); tested in
`TimetableSubstitutionsAndInvigilationTest`.

### Admissions and guardians — Verified
`StudentController`, `StudentAdmissionService`, `StudentNumberGenerator`,
`AccountProvisioner`. Tests: `StudentAdmissionTest` (admission + enrolment + primary
guardian + audit, required guardian phone, duplicate confirmation, guardian phone
verification, parent account, student account username). Known fix applied: guardian
"make primary" no longer detaches and re-attaches the same pivot row.
Student number format: `StudentNumberGenerator::formatError()`/`preview()` validate
placeholders and padding; Settings exposes the format with a live preview and locks it once
any student number has been issued (tested in `SettingsAndRateLimitTest`).
Pass 81 adds `GuardianManagementService` and `GuardianController`: a dedicated guardian
directory/profile (`guardians.view`) and create/edit/verify/unverify/portal-account/link/
unlink actions (`guardians.manage`) while preserving `students.guardians.*`. Global guardian
records are visible/actionable only through `student_guardians` links to current-school
students (including soft-deleted/merged history); contact data is normalized/validated with
global phone uniqueness (duplicate create refused with direction to the directory), phone
changes reset verification, verify/unverify and portal-account provisioning are idempotent
and audited, links carry primary/emergency flags, archived/merged links are review-only and
portal accounts require a current active student link. Tested in
`GuardianManagementTest` (8 tests / 341 assertions).

### Staff and HR — Verified
`TeacherController` (directory CRUD, teaching assignments, account provisioning) and
`StaffController` (directory CRUD + attendance register + lock/correction workflow + leave
requests/review), `Teacher`, `Staff`, `TeacherAssignment`, `StaffAttendance`,
`StaffAttendanceLock`, `StaffAttendanceCorrection`, `LeaveRecord` models.
Tests: `AcademicAndDirectoryTest` (teacher/staff directory CRUD, validation and duplicate
employee numbers, generated employee numbers, assignment creation rules and cross-school
404, teacher account provisioning + duplicate refusal, staff optional account provisioning
with/without role, audit rows), `StaffAttendanceAndLeaveTest` (daily mark/update without
duplicate rows, inactive staff and future dates rejected, cross-school staff rejected, leave
request validation, approval and rejection with reviewer, approved leave auto-marking
attendance across the full date range including existing-row updates and overlap
de-duplication, colleague/other-school isolation, locked-date skip with audit/flash note,
rejected leave no-op, audit day count, re-review 422, cross-school leave 404, filtering,
`staff.view` only role read access; locking a marked date blocks direct saves with 423,
re-lock/empty-register 422, lock permission boundary, correction requests accepted only on
locked dates with no-op/duplicate rejection, approval updates the record, rejection leaves
it unchanged, reviewed corrections cannot be re-reviewed, cross-school review 404, audit
rows).

### Student records - Verified
`StudentController` archive/import/export; `StudentImportController` + `StudentImportService`
CSV/Excel wizard (pass 13, F-28; XLSX pass 80, `XlsxReaderService`). Tests: `StudentRecordsAndAnnouncementsTest`
(archive soft-delete + portal suspension + audit + list removal + cross-school 404; legacy
CSV import validation, valid/mixed rows with warning counts, enrolment/guardian creation and
audit; CSV export scoping and grade filter; registrar import/export permissions) and
`StudentImportWizardTest` (5 tests / 113 assertions: permission/template boundaries, upload
ownership and tenant checks, mapping validation, dry-run no writes, preview/error report,
confirm import/guardian/enrollment/audit, temp-state cleanup, preview gate, dry-run and
confirm-time section capacity checks, and pass 78 registration-number template/trimming/in-file
and database duplicate handling including soft-deleted students).
Pass 78 adds `StudentRosterService` as the authoritative roster source for the printable/exportable
student master register (`GET /students/roster`, `GET /students/roster/export` CSV/XLSX/PDF) and
shared attendance/examination/result rosters, plus nullable per-school unique `students.registration_number`
with fallback display and import/API/OpenAPI support; tested in `StudentRosterTest` (9 tests / 373
assertions) and expanded `StudentAdmissionTest` (7 tests / 72 assertions).
Pass 79 adds controlled duplicate student detection and record merging (`GET /students/duplicates`,
`GET /students/duplicates/preview`, `POST /students/merge` under new `students.merge` permission
granted to `registrar` plus wildcard admins): identity-signal candidate pairs, non-mutating merge
preview, transactional record/guardian/portal/profile transfer with conflict preservation on the
archived source, snapshots/audit/merge history, merged-source redirect, read-only archived
profiles and exclusion of merged rows from roster/default/duplicate queries; tested in
`StudentDuplicateMergeTest` (4 tests / 124 assertions).
Pass 80 adds Excel/XLSX support to the same student import wizard and legacy direct import
endpoint: dependency-free `XlsxReaderService` (shared/inline/formula strings, sparse cells,
date formats, worksheet relationship resolution, row/column/XML safety limits) normalizes
workbooks to CSV; `StudentImportService` records `source_format`; the template route accepts
`?format=xlsx` with the same headers/example via `XlsxWriterService`; `student_csv` profile
extensions are `csv`, `txt`, `xlsx`; audit logs distinguish Excel/CSV imports. Tested in
`XlsxStudentImportTest` (3 tests / 79 assertions) and updated `StudentImportWizardTest`
(5 tests / 113 assertions); manual Excel/LibreOffice/Google Sheets template/import review
remains K-70.

### Attendance and SMS - Verified (live provider delivery blocked)
`AttendanceController`, `AttendanceAlertService`, `SendSmsJob`, `SmsNotificationController`,
`SettingsController::sendTestSms` (`POST /settings/sms-test`, `sms.configure`),
`SmsManager` (live preferred, sandbox fallback), `SandboxSmsProvider`, `SmsWebhookService`
(`POST /sms/callback/{provider}`), `HandlesSmsCallbacks`, `SandboxConfigureCommand`,
`SmsSimulateDeliveryCommand`, `SmsSimulateBulkCommand`, `SmsDispatchScheduledCommand`,
`SmsCampaignController`, `SmsCampaignService`, `SmsCampaignLimits`, `SmsAudienceResolver`,
`SmsSegmentCalculator`, `SendSmsCampaignJob`, `SmsCampaign`.
Tests: `AttendanceAbsenceAlertTest` (one alert for verified guardian, unverified skipped,
idempotent re-submission, approved correction cancels, school-level suppression, job records
`pending_configuration`), `AcademicOperationsTest` (register lock returns 423 on
re-submission / 422 double lock, register and report views), `SmsTestMessageTest` (permission
and phone validation, honest `pending_configuration` without a live provider, school-scoped
provider resolution, generic HTTP `accepted` with request/response assertions, `failed` on
HTTP 503 with no retry for a test message, recent SMS log shown on Settings, audit rows),
`SmsSandboxWebhookTest` (settings `test|sandbox|live` validation, sandbox test SMS
`sandbox_accepted` with no HTTP call, sandbox without secret stays `pending_configuration`,
signed delivery callback idempotency and duplicate logging, late/failed receipts never
regress status, invalid/missing signature and unknown provider/missing message id rejected
and logged, live callback with matching secret, `sandbox:configure` + `sms:simulate-delivery`
including bad signature and fixture, `sms:simulate-bulk` with live-integration refusal),
`SmsCampaignTest` (campaign preview filters, dedupe/missing/invalid phone counts, teacher/
staff/student portal audiences, validation and mismatched-section rejection, permissions,
draft save/delete, sandbox dispatch + signed-receipt delivery with `Http::assertNothingSent`,
no-provider `pending_configuration`, processed-campaign protection, cross-school isolation,
GSM-7/UCS-2 segment calculator, future scheduling validation + audit + UI, scheduler due-only
dispatch, early dispatch/cancel, disabled switch blocking with draft save, per-campaign and
daily limits with per-school defaults, preview limits, scheduler deferral/permanent failure
honesty, Settings campaign controls).
Bulk SMS campaigns (F-18) now provide a composer UI, audience/filter builder, live SMS
segment counter, recipient preview, draft/save, scheduling for a future UTC time
(`scheduled` status, early dispatch/cancel), every-minute `sms:dispatch-scheduled` dispatch
with honest deferral/permanent-failure handling, per-school switch/max-recipients/daily
limit controls, dispatch and per-recipient delivery-status history wired to the provider
`sendBulk` contract; sandbox dispatch records `sandbox_accepted` and never claims
`delivered` without a signed callback. Real Ethio telecom/Afromessage live delivery and
provider-specific payload formats remain blocked (K-01). Scheduled dispatch requires the
Laravel scheduler to run every minute.

### Exam paper uploads and Aiken question import — Verified (pass 53)
`ExamController` adds private exam-paper storage (`exams/papers`, `exam_paper` profile) with
`POST /exams/{exam}/paper`, `GET /exams/{exam}/paper` and `DELETE /exams/{exam}/paper`
(`exams.create`/`exams.view` plus section and tenant authorisation), replacing/deleting old
files only after validation, streaming downloads with stored name/MIME and `nosniff`, and
auditing `exam.paper_uploaded`/`exam.paper_deleted`. `App\Services\AikenExamImporter`
parses Aiken blocks and returns valid questions plus structured per-question/line errors;
`POST /exams/{exam}/questions/import` (`question_bank.manage`, section authorisation) accepts
pasted `aiken_text` and/or a UTF-8 `.txt` `aiken_file` through the `exam_aiken` profile,
optional per-question marks (`0.5`-`100`, default 1), caps at 500 questions, continues
existing numbering and writes nothing transactionally when any error exists; success audits
`exam.questions_imported`. `exams/show.blade.php` renders labelled paper and import panels
with `data-confirm` removal and structured error display. Covered by
`ExamPaperAndAikenImportTest` (7 tests / 166 assertions).

### Item analysis verification and hardening — Verified (pass 56)
`ItemAnalysisService` computes exam count/mean/median/population SD/min/max, per-question
difficulty, 27% upper/lower-group discrimination, point-biserial correlation, distractor
counts/percentages, unanswered counts, review flags and a `<4` marked-students note.
`ExamController` (`responses`, `storeResponses`, `analysis`) auto-scores `mcq`/`true_false`
responses from selected options, stores written answers/marks, validates written marks
numerically within `0..question marks`, and applies section authorization and tenant
isolation; `show`, marks, lifecycle, question and analysis actions now enforce the same
section boundary. Response aggregation ignores responses from unmarked students; absent
marks count as zero. `resources/views/exams/responses.blade.php` and
`resources/views/exams/analysis.blade.php` render the recording form and report. Covered
by `ItemAnalysisTest` (5 tests / 137 assertions), including descriptive/discrimination math,
distractor percentages/unanswered, `<4` warning, absent/unmarked cases, mark bounds,
permissions, cross-section denial and cross-school 404 isolation.

### Examinations, results and PDFs — Verified
`ExamController` (create, marks, submit, approve, publish, lock, questions, responses,
analysis), `ResultService`, `ItemAnalysisService`, `ResultController`, `CertificateController`.
Tests: `ExamResultsTest` (4 tests / 44 assertions: full lifecycle, summary averages, item analysis count/mean/min/max,
immutability after publication, pass 26 batch average/attendance parity and tenant-scoped batch aggregates), `ItemAnalysisTest` (5 tests / 137 assertions, pass 56), `PublicSiteTest` (verify) and `AdminAndDocumentsTest`
(PDF response smoke tests for report card, transcript and receipt; unverified receipt 404;
certificate issuance + public verification). Visual PDF layout/pagination remains manual QA (pass 55 adds static template checks for language/title, WCAG AA contrast, `@page` margins, page-break protection, repeating headers and scoped table headers). Pass 14
adds exam invigilation rosters: `ExamInvigilation`, `ExamInvigilationController`,
`exams/invigilation.blade.php` and links from the exam detail page — `exams.invigilation.index`
(`exams.view`), `exams.invigilation.store`/`destroy` (`exams.invigilation`): active
same-school teachers, roles `lead_invigilator|invigilator|reliever`, optional same-school
classroom/notes, duplicate teacher and second-lead rejection, non-blocking same-date
cross-exam warnings, wrong-exam/cross-school 404s, audits; tested in
`TimetableSubstitutionsAndInvigilationTest`.

### Exam marks CSV import wizard — Verified (pass 47)
`ExamMarkImportService`, `ExamMarkImportController`, `resources/views/exams/marks-import.blade.php`
and the **Import CSV** link on `exams/show.blade.php`. Six routes under the existing
`exams.marks` permission: `GET /exams/{exam}/marks/import` (three-stage wizard state),
`GET /exams/{exam}/marks/import/template` (CSV template with header
`student_number,roll_number,marks_obtained,absent,remarks`), `POST /exams/{exam}/marks/import/analyze`
(file upload through the `student_csv` profile), `POST /exams/{exam}/marks/import/preview`
(mapping validation + dry-run first-25-row preview, no writes), `POST /exams/{exam}/marks/import/confirm`
(requires preview stage, imports only valid rows transactionally, upserts `exam_marks` on
`exam_id` + `student_id`, preserves `entered_by`, sets `updated_by`, audits
`exam.marks_imported`, deletes temp state) and `GET /exams/{exam}/marks/import/{token}/errors`
(CSV download of all failed rows). Temporary state is bound to school, user and exam on the
local disk under `imports/{schoolId}/exam-marks/{token}.{csv,json}` and pruned after one day;
cross-user, cross-school, cross-exam and invalid tokens return 404. Locked or published exams
redirect back to the exam page with an error (403 on the error report). Covered by
`ExamMarkImportTest` (4 tests / 109 assertions: permission/template/tenant/token ownership,
mapping validation, dry-run preview/no-write, error report, confirm upsert/audit/state
deletion, row validation rules, locked/published blocking).

### Guardians CSV import wizard — Verified (pass 48)
`GuardianImportService`, `GuardianImportController`,
`resources/views/students/guardians-import.blade.php` and the **Import guardians** button on
`students/index.blade.php`. Six routes under the existing `guardians.manage` permission:
`GET /students/guardians/import` (three-stage wizard state), `GET /students/guardians/import/template`
(CSV template with header `student_number,full_name,phone,relationship,alt_phone,email,address,language,preferred_channel,is_primary,is_emergency`),
`POST /students/guardians/import/analyze` (file upload through the `student_csv` profile),
`POST /students/guardians/import/preview` (mapping validation + dry-run first-25-row preview,
no writes), `POST /students/guardians/import/confirm` (requires preview stage, rechecks active
student status per row, links via `StudentAdmissionService::linkGuardian()` in per-row
transactions, reuses existing guardians by phone, keeps the first guardian primary, leaves
`phone_verified_at` null, audits `guardian.imported` with `school_id`, deletes temp state)
and `GET /students/guardians/import/{token}/errors` (CSV download of all failed rows).
Temporary state is bound to school and user on the local disk under
`imports/{schoolId}/guardians/{token}.{csv,json}` and pruned after one day; cross-user,
cross-school and invalid tokens return 404. Covered by `GuardianImportWizardTest` (4 tests /
123 assertions: permission/template/tenant/user/token boundaries, mapping validation,
dry-run preview/no-write, error report, confirm guardian reuse/first-primary/unverified phone/
audit/state deletion, confirm-before-preview rejection, row validation failures and
inactive/cross-school rejection with confirm-time status recheck).

### Dedicated parent/guardian management — Verified (pass 81)
`GuardianManagementService`, `GuardianController`, views
`resources/views/guardians/{index,create,edit,show}.blade.php`, sidebar `Guardians` link
under `guardians.view` and students-index directory link. Eleven routes under `guardians.*`:
`GET /guardians` (`guardians.index`) and `GET /guardians/{guardian}` (`guardians.show`)
under `guardians.view`; `GET /guardians/create` (`guardians.create`), `POST /guardians`
(`guardians.store`), `GET /guardians/{guardian}/edit` (`guardians.edit`), `PUT
/guardians/{guardian}` (`guardians.update`), `POST /guardians/{guardian}/verify`
(`guardians.verify`), `POST /guardians/{guardian}/unverify` (`guardians.unverify`), `POST
/guardians/{guardian}/account` (`guardians.account`), `POST /guardians/{guardian}/students`
(`guardians.students.store`) and `DELETE /guardians/{guardian}/students/{student}`
(`guardians.students.destroy`) under `guardians.manage`. Existing `students.guardians.*`
routes remain unchanged. Guardian records stay globally shared; visibility/actions are scoped
through `student_guardians` links to students in the active school, including soft-deleted/
merged records, with archived/merged links presented as review-only. Service actions
normalize/validate contact data, enforce global phone uniqueness (creation refuses duplicates
with guidance to search the directory), reset verification when the phone changes, maintain
primary/emergency link flags, make verify/unverify and portal account provisioning idempotent,
block portal accounts without a current active student link, and audit
`guardian.created|updated|phone_verified|phone_unverified|account_created|linked|unlinked`.
Covered by `GuardianManagementTest` (8 tests / 341 assertions) and updated
`AccessibilityTest` 18/2286, `ResponsiveTablesTest` 4/328, `SecurityHeadersTest` 13/513 and
`OnboardingAndEmptyStatesTest` 4/284; no schema/model/factory/permission/role/API change;
manual browser/screen-reader walkthrough remains K-71.

### Custom report builder and scheduled delivery — Verified (passes 49-50)
`ReportDefinition`, `ReportBuilderService`, `ReportDeliveryService` (pass 50),
`ReportDefinitionController`, `RunScheduledReportsCommand`,
`resources/views/reports/custom/{index,preview}.blade.php` and the **Custom reports** link on
`reports/index.blade.php`. Eight web routes:
`GET /reports/custom` (`reports.custom.index`, `reports.view`) with saved definitions,
create/edit builder form and filter descriptions; `POST /reports/custom`
(`reports.custom.store`), `PUT /reports/custom/{definition}` (`reports.custom.update`),
`DELETE /reports/custom/{definition}` (`reports.custom.destroy`) and
`POST /reports/custom/{definition}/snapshot` (`reports.custom.snapshot`) under
`reports.custom`; `GET /reports/custom/{definition}/preview` (`reports.custom.preview`,
`reports.view`); `GET /reports/custom/{definition}/export` (`reports.custom.export`) and
`GET /reports/custom/{definition}/snapshot` (`reports.custom.snapshot.download`) under
`reports.export`. All actions enforce tenant isolation via `ensureTenant()` (cross-school
404). Saved definitions accept `students`, `attendance`, `finance` and `results` with
school-scoped validated filters (`academic_year_id`, `grade_level_id`, `section_id`,
`student_status`, `attendance_status`, `date_from`/`date_to`, `category`, `invoice_status`,
`subject_id`, `exam_id`, `published`) and trimmed names unique per school. Previews are
dry-run (first 25 rows + total, no writes); CSV exports stream in 500-row chunks. Pass 70
adds live XLSX, PDF and standalone HTML exports on the same `reports.custom.export` route
(`?format=csv|xlsx|pdf|html`, CSV default; unknown formats 404): XLSX reuses
`XlsxWriterService` (single-sheet inline strings, bold/frozen header), PDF/HTML share
`resources/views/reports/custom/pdf/export.blade.php` (landscape A4, school/filter/row-count
metadata, semantic scoped table headers, page-break protection, empty state, data-protection
footer) with HTML returned as a self-contained attachment; preview/index views keep CSV and
add XLSX/PDF/HTML export dropdown options. Pass 71 makes snapshot and scheduled-delivery
formats configurable per definition via `report_definitions.snapshot_format` (default `csv`;
XLSX, PDF and standalone HTML selectable in the builder form, with validation/nullable legacy
fallback to the existing format or `csv`). Snapshots are local files under
`reports/{schoolId}/definition-{id}.{format}`: CSV keeps the existing `writeCsv()` path and
`reports/{schoolId}/definition-{id}.csv`; XLSX uses lazy row-counting `exportRows()` and
`XlsxWriterService`; PDF renders the shared `reports/custom/pdf/export.blade.php` via DomPDF
A4 landscape; HTML renders the same template; non-CSV write failures remove partial files,
`report.snapshot_generated` audits include `format`, and downloads use format-specific
extensions/content types. `reports:run-scheduled {--school=} {--dry-run}` (daily 02:45)
generates due `daily|weekly|monthly` snapshots in the selected format, supports ID/code
school filtering and dry-run listing, records failures honestly and exits failure when any
snapshot fails. Updating type, filters or snapshot format clears stale snapshots and
delivery state (recording `snapshot_cleared` in the audit), deleting clears them, and audits
record `report.definition_created`/`updated`/`deleted`, `report.snapshot_generated` and
`report.snapshot_failed`. Covered by `CustomReportBuilderTest` (6 tests / 370 assertions:
permission/tenant/validation boundaries, CRUD/filter validation/audits, dry-run preview and
filtered streamed CSV for all four types, manual snapshot/download/failure, scheduled
command dry-run/due/school filter/failure exit, snapshot preservation/clearing/delete
cleanup, pass 70 XLSX/PDF/HTML export formats/filters/empty states/permission/tenant/
unknown-format guards, and pass 71 snapshot formats/defaults/form/audits/storage/download/
MIME/format invalidation/omitted-format preservation).
`AccessControlSeeder` adds `reports.custom` granted to `multi_school_admin`,
`principal`, `academic_director`, `registrar`, `exam_officer` and `finance_officer` (plus
`school_admin`/`super_admin` wildcards), raising permissions to 88 with roles unchanged at
17. Pass 50 adds opt-in scheduled snapshot delivery per definition (`delivery_email` and/or
`delivery_offsite`, configured only with `reports.export` access; `reports.custom`-only
updates preserve settings), a new `ReportDeliveryService` and `config/reports.php`
(`REPORT_OFFSITE_DISK` default empty / `REPORT_OFFSITE_PATH` default `reports`). Pass 71
makes scheduled emails format-aware (attachment extension/MIME from `formatMeta()`, body
includes `Format: {label}` and `The {label} snapshot is attached...`, CSV text preserved)
and uploads the snapshot file plus `.sha256` sidecar in any format through the configured
disk; `SchoolNotificationMail`/`EmailManager`/`EmailNotifier`/`SendEmailJob` accept optional
`attachmentMime` defaulting to `text/csv` and propagate it across retries. Scheduled runs
record honest `sent|queued|uploaded|accepted|partial|failed` state and audit
`report.delivery_completed`/`partial`/`failed`; unconfigured mailers and failed disks are
reported honestly and fail the command, while manual snapshots remain local only. Covered
by `ReportDeliveryTest` (4 tests / 152 assertions after pass 71 adds
scheduled XLSX email attachment/body and off-site checksum coverage) in addition to
`CustomReportBuilderTest` (6/370 after pass 71 adds configurable snapshot formats and
format-change invalidation).

### Promotion — Verified
`PromotionController::index/decide/approveAll`.
Tests: `PromotionTest` (4 tests / 28 assertions: applied promote, same-year refusal, graduate, bulk approval decisions).

### LMS — Verified
`Lms\CourseController`, `AssignmentController`, `QuizController`, `LibraryController`,
`CategoryController`, `DiscussionController`, `CourseCertificateController`,
`PackageController`, `LmsAccessService`, `LmsPackageService`.
Tests: `LmsFinanceAccessTest` (free enrolment, paid course blocked until verified payment,
portal payment submission, cross-student invoice forbidden), `LmsModulesTest` (assignments,
quizzes, library and messaging), `LmsDiscussionsAndCertificatesTest` (course threads/replies,
participants vs outsiders, draft course restriction, hidden thread visibility/reply 403,
moderation toggle, announcement flag only for moderators, auto-issued course certificate on
lesson completion, ownership view access, public verification by number/code),
`FeeAndCourseCrudTest` (course edit form, update validation/tenant/role rules, admin-only
delete with enrollment guard, file cleanup, audit). Pass 53 adds SCORM 1.2/H5P packages
(`lms_packages`/`lms_package_attempts`): `POST /lms/lessons/{lesson}/package`,
`DELETE /lms/packages/{package}`, `GET /lms/packages/{package}/launch`,
`POST /lms/packages/{package}/progress` and tokenised
`GET /lms/packages/{package}/runtime/{token}/{path?}`; package scanning allows required
HTML/JS/SVG assets while blocking server scripts/traversal/nested or encrypted archives and
malware; SCORM manifest and H5P transitive library validation fail closed without leftover
files; playback uses a sandboxed iframe (`sandbox="allow-scripts"`), parent/iframe
`postMessage`, nonce'd `lms-package-player.js`/`scorm-api.js`/`h5p-player.js`/
`h5p-bridge.js` and locally vendored MIT `h5p-standalone` 3.8.2; runtime assets require
short-lived HMAC tokens revalidating active user/course/manager-or-enrolment access, and only
successful runtime responses use the `package_runtime` CSP/frame profile. Attempts/progress
are recorded only from real runtime payloads, validate source/statuses/score bounds, never
fake completion, and mark `LessonProgress` complete only on actual completion; install/delete/
launch/progress audit actions. Replacing or deleting packages and deleting lessons/courses
clean up archives and extracted files. Covered by `LmsPackagesTest` (9 tests / 572
assertions: upload/launch/runtime/lifecycle, invalid archive cleanup, H5P library order and
resumable state, malformed manifest/dependency/asset/cycle rejection, token expiry/binding/
access revalidation, progress/completion/LessonProgress, payload/role validation, permissions/
instructor/tenant boundaries and deletion cleanup).
Pass 57 adds explicit course publication approval: migration
`2026_12_25_042212_add_publication_approval_to_courses_table` adds nullable `submitted_by`/
`approved_by` user FKs plus `submitted_at`, `approved_at` and `publication_note` on `courses`.
Draft or archived courses can be submitted (`POST /lms/courses/{course}/submit`,
`lms.courses.submit`, course managers such as creator/instructor/admin) to `pending`, clearing
prior approval metadata/notes; only `lms.courses.publish` reviewers (principal, academic
director and school_admin via wildcard; removed from instructor) can approve to `published`
(`POST .../approve`, `lms.courses.approve`), return to draft with a required note
(`POST .../reject`, `lms.courses.reject`), or unpublish to `archived`
(`POST .../unpublish`, `lms.courses.unpublish`). Only published courses are visible to
students; audit actions `lms.course_submitted_for_publication`,
`lms.course_publication_approved`, `lms.course_publication_rejected` and
`lms.course_unpublished`; status filter/approval panels; tenant 404 and self-approval denial.
Messaging recipients are restricted through `MessageRecipientService`: active students see
teachers assigned to their sections/class and instructors of enrolled courses; teachers/
instructors see same-school staff plus their authorized students/guardians; parents see their
children's teachers and oversight staff; `messages.oversight` roles retain school-wide
recipient access. `MessageController` enforces the same allow-list on store (rejecting
disallowed or inactive same-school users while continuing to ignore cross-school IDs);
oversight viewing of non-participant threads is read-only, audited
(`message.thread_oversight_viewed`) and replies remain participant-only. Covered by
`CoursePublicationAndMessagingTest` (2 tests / 139 assertions).

### Parent monitoring portal breadth and guardian boundaries — Verified (pass 58)
`Portal\ParentPortalController` and new `App\Services\ParentPortalService` expand the
guardian portal with 9 child-scoped GET web routes: `portal.parent.report-card` (validated
`academic_year_id`/`term_id`, 404 for invalid periods, DomPDF report card),
`portal.parent.timetable`, `portal.parent.assignments`, `portal.parent.learning`,
`portal.parent.resources`, `portal.parent.payments`, `portal.parent.announcements`,
`portal.parent.teachers` and `portal.parent.notifications`, alongside the existing
child profile (`show`), results, attendance history (status filter), linked-child invoices
and pending-only manual/online payment submission. Views cover linked children, student
profiles, results and report-card downloads, attendance/absence history, guardian SMS
notification history where permitted, examinations, academic reports, server-rendered SVG
performance graphs with accessible names, timetables, assignment completion, LMS learning
engagement, learning resource/library access summaries, payment obligations/history, school
announcements, teacher communication links and school contact information. Every child
route validates the guardian link (`guardian.students` pivot), tenant ownership and audits
`portal.parent.child_accessed`; unrelated students return 403, cross-school/unknown students
return 404, and a parent account without a guardian profile is refused. Parent/student login
accounts remain separate (student credentials cannot open parent routes and vice versa).
Parents keep only `messages.use` and `certificates.view` (no `lms.view`), so e-library direct
downloads are hidden; `LmsMaterial` adds `subject()`/`gradeLevel()` relations for resource
display. `GET /messages/create?to={userId}` prefills only IDs present in
`MessageRecipientService::allowedRecipients()`. Covered by `ParentPortalExperienceTest`
(5 tests / 179 assertions: linked-child views, filters/report-card period validation, SVG
graph accessibility, SMS/teacher/office listing, safe message prefill, empty states,
link/tenant boundaries, parent/student credential separation, invoice ownership and
`portal.parent.child_accessed` audits).

### School-fee/LMS billing separation, LMS fee policy and payment/access safeguards (module 40) — Verified (pass 59)
Migration `2026_12_25_070000_add_billing_policy_and_reporting_support.php` adds
`courses.optional_pricing_enabled`, `fee_structures.effective_date`, invoice `course_id`
(FK null on delete), `fee_category`, `billing_period`, `discount_amount`,
`scholarship_amount` and `invoices_student_category_course_index`, plus `fee_exemptions`
(school/student cascade FKs, nullable academic-year FK, `fee_category`, reason,
validity window, active flag, nullable approver FK, lookup index); new `FeeExemption`
model (`lms_access|optional_course|school_fees|all`) and `FeeExemptionFactory`.
`FeeController::CATEGORIES` covers admission, tuition, registration, examination,
laboratory, library, transport, boarding, uniform, lms and other; fee structures accept
`effective_date` and future-dated structures are skipped by
`FinanceService::generateInvoices()`. Bulk generation separates LMS access fees
(`category=lms`, `fee_category=lms_access`, `LMS-` numbering) from school fees, applies
active exemptions (same-school, matching category or `all`, optional year/validity),
configured LMS/school discount percentages and active scholarships, marks zero-payable
invoices paid, stays idempotent and never rewrites existing invoices. School Settings
configure the LMS access fee (default 500 ETB), `lms_access_enabled`,
`lms_fee_required_for_paid_courses`, `lms_billing_period` (`one_time|monthly|per_semester|
annual|other`), `lms_effective_date`, `lms_due_date`, `lms_due_days`,
`lms_grace_period_days`, `lms_validity_days`, `lms_renewal_enabled`,
`lms_suspension_rule` (`suspend_after_grace|immediate|none`), `lms_refund_policy`
(`administrative_review|no_refund|pro_rata`), `lms_discount_percent`,
`school_fee_discount_percent`, `optional_course_billing_period` (default `one_time`) and
`lms_compulsory_materials_exempt`. `LmsAccessService` evaluates states (`not_required`,
`exempt`, `payment_required`, `pending_payment`, `active`, `grace_period`, `expired`,
`overdue`, `suspended`) and access decisions across active student status, active/authorised
school, published same-school course, grade eligibility, active enrolment, verified
payment/validity and exemptions; recurring monthly/semester periods anchored in the past roll
forward to the current cycle. Pending/manual/online payments never unlock access, verified
payments only, duplicate provider references and signed callbacks remain safeguarded, and
only payment-gated denials create invoices (`payment_required=false` for ineligible courses,
never invoiced). Compulsory school-provided courses/materials remain accessible regardless
of optional LMS fee status; opted-in/public paid courses (`optional_pricing_enabled` or
`course_type=public` with price) create independent `optional_course` invoices at course
price with `course_id`. Tenant-scoped audited exemption CRUD lives at
`GET/POST /finance/fee-exemptions`, toggle, delete (`finance.exemptions.*` under
`finance.manage`, sidebar link, `finance/exemptions/index.blade.php`), and never mutates
existing invoices. Portal/API invoice actions enforce same-school ownership; `GET
/api/v1/portal/student/courses` additively returns `lms_fee_status`, `lms_policy` and
per-enrolment `access`. Covered by `BillingPolicyAndReportingTest` (8 tests / 204 assertions).

### Separate finance reporting (module 42) — Verified (pass 59)
`Finance\FeeController@reports()` (`GET /finance/reports`, `finance.reports`) and
`finance/reports.blade.php` add mutually exclusive revenue streams: `registration` invoices
by `fee_category=registration` are excluded from `school_fees`; `category=lms` feeds LMS
access; `category=optional_course` feeds optional course; remaining invoices feed other; and
`total` sums the streams without double counting. Reports also show billed/collected/
outstanding, discounts and scholarships totals, active exemptions count, collection rate,
category/grade summaries, refunds summarized by pending/approved/rejected status
(amounts/counts), verified payment-method distribution, verified daily (latest 14)/monthly/
annual transaction totals, latest receipt/payment history rows, school summary, and optional
admin/instructor revenue shares configured in `Finance\SettingsController`
(`revenue_share_enabled` default false, `admin_revenue_percent`, `instructor_revenue_percent`,
combined ≤100% validated) that display only when enabled and are report-only amounts (no
payout ledger). Covered by `BillingPolicyAndReportingTest` (8 tests / 204 assertions).

### Student academic performance monitoring (module 43) — Verified (pass 60)
`StudentPerformanceMonitoringService::dashboard()` builds an integrated view for one
student across approved/published marks (via `ResultService::summary()`), flattened
examination rows, subject results, term and annual averages, attendance/absenteeism and
consecutive-absence streaks (via `AttendanceAnalysisService::studentAttendance()`),
assignment completion and LMS activity/course progress (via `ParentPortalService`),
enrolment history, promotion decisions and multi-year/multi-term historical comparisons with
trend data. `StudentMonitoringController` exposes `GET /analytics/students`
(`analytics.students.index`) with `q`/`academic_year_id`/`grade_level_id`/`section_id`/
`status` filters, pagination, batch selected-year averages and attendance rates, and
`GET /analytics/students/{student}` (`analytics.students.show`) with tenant and explicit
school checks (404 cross-school, 404 unknown other-school year). Both routes use existing
`can:analytics.view` and `throttle:analytics`; views
`resources/views/analytics/students/{index,show}.blade.php` are labelled/CSP-safe with an
accessible Chart.js trend canvas (`studentPerformanceChart`) plus `studentTrendData` table.
`PlatformReportController@index` now uses `AttendanceAnalysisService::compareSchools()` with
optional `from`/`to` filtering (default last 30 days, reversed dates swapped) to show
attendance/absence rates and flagged students alongside finance/SMS summaries. No schema or
permission changes. Covered by `StudentPerformanceMonitoringTest` (4 tests / 109 assertions).

### Attendance and absenteeism analysis (module 44) — Verified (pass 60)
`AttendanceAnalysisService` resolves `daily`, `weekly` (Mon-Sun), `monthly` (`YYYY-MM` or
month-to-date), `term` (selected/current term dates or anchor-month fallback when none is
configured), `annual` (selected/current academic-year dates) and `custom` ranges (reversed
ranges swapped; explicit valid period wins; explicit other-school term/year returns 404).
`thresholds()` safely parses and clamps school settings (`attendance_followup_min_rate`
default 75, `attendance_followup_absence_rate` default 20,
`attendance_followup_consecutive_absences` default 3; `0` disables the streak trigger);
`followupEvaluation()` compares strictly against thresholds. `analyze()` returns summary,
per-student (sorted lowest rate first, with rates/absence rates/streaks/reasons), subject,
section, grade, daily and trend aggregates (monthly buckets for term/annual) with
`present` and `late` tracked separately (`rate = (present + late) / total`;
`absence_rate = absent / total`). `AttendanceController@reports` (`GET /attendance/reports`,
`attendance.reports`) renders period/filter controls, summary cards, follow-up and
per-student tables, breakdown tables, accessible `attendanceChart`/`dailyBreakdown` and
`attendanceTrendChart`/`trendBreakdown`; `GET /attendance/reports/export`
(`attendance.reports.export`, `attendance.reports`, `throttle:exports`) streams CSV or
downloads DomPDF (`format=csv|pdf`, unknown `404`) using
`resources/views/attendance/pdf/reports.blade.php`. School Settings validates optional
follow-up threshold fields and preserves previous/default values when absent. No schema or
permission changes. Covered by `AttendanceAnalysisTest` (7 tests / 147 assertions).

### Historical performance regression and prediction (module 45) — Verified (pass 61)
`RegressionService::train()` builds a historical student-period dataset from published
examination marks only and refuses insufficient or single-period data. Predictors are
prior-only (prior average, subject performance, attendance/absence, assignment completion and
marks, LMS engagement, lesson completion, quiz performance and historical academic progress),
so attendance/records after the target period starts never leak into predictions. The split
is temporal when at least two target periods exist and otherwise a deterministic student
holdout. The model stores name/version/target/variables/training and testing periods/sample
size/validation method/metrics/limitations, including OLS multiple linear regression with
feature selection, train/test R²/MAE/RMSE/max/median absolute error/mean bias, a held-out
logistic pass/support classifier (threshold 50; skipped honestly when training classes are
insufficient), training-only descriptive statistics, correlations and simple linear
regressions, three-period trend/forecast analysis, level forecasts (school/grade/section/
subject/course), and next-period student forecasts with approximate intervals (±1.96 × test
RMSE, labelled approximate and not formal prediction intervals). Observed values are
distinguished from estimated values; predictions are advisory-only and never independently
determine admission, promotion, retention, punishment or graduation.
`RegressionService::multiSchoolForecasts()` combines each school's latest independently
trained model's stored school-level forecast for platform reporting without cross-school
training. `AnalyticsController@index`/`train` and `resources/views/analytics/index.blade.php`
render model metadata/limitations, evaluation/diagnostic/variable/descriptive/simple-
regression tables, trend/actual-vs-predicted/residual/simple-regression/confidence-interval
charts with accessible data tables, forecast tables, model history and advisory disclaimers.
Migration `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extends
existing `predictive_models`/`predictions` tables (no new tables; 96 tables) and backfills
existing prediction `entity_id` from `student_id`. Covered by `RegressionServiceTest`
(7 tests / 176 assertions).

### School performance and comparative analysis (module 46) — Verified (pass 61)
`ComparativeAnalysisService::analyze()` and `compareSchools()` compute observed school-level
indicators and comparisons across schools, grades, sections, subjects, courses, academic
years and terms: attendance rates/absence, examination performance, student progression,
LMS engagement, lesson/quiz/assignment activity and course completion, with filter
narrowing, accessible chart data tables and honest no-data states. Progression/promotion
decisions are academic-year outcomes and are excluded when a specific term is selected (the
views state this). `ComparativeAnalysisController@index` serves
`GET /analytics/comparison` (`analytics.comparison`, `can:analytics.view`,
`throttle:analytics`, defaults to the current academic year when available) with
`resources/views/analytics/comparison.blade.php`. `PlatformReportController@comparison`
serves `GET /platform/reports/comparison` (`platform.reports.comparison`,
`can:platform.reports.view`, `throttle:reports`, matches shared academic year/term names and
defaults to all periods) with `resources/views/platform/reports/comparison.blade.php`;
`PlatformReportController@predictions` serves `GET /platform/reports/predictions`
(`platform.reports.predictions`, same guard/throttle) with
`resources/views/platform/reports/predictions.blade.php` showing each school's latest stored
school-level forecast and an explicit estimated-not-observed disclaimer. Cross-school query
IDs return 404; school-scoped admins receive 403 on platform comparison/predictions. No
schema/permission/API changes beyond the module 45 migration. Covered by
`ComparativeAnalysisTest` (4 tests / 189 assertions).

### Educational M&E dashboard (module 47) — Verified (pass 62)
`IndicatorDefinition` (and `IndicatorDefinitionFactory`) provides the built-in 18-metric
catalogue — student enrolment, registration trends, student attendance, absenteeism, academic
achievement, examination results, pass rates, failure rates, student retention, promotion,
graduation, dropout, LMS enrolment, LMS usage, learning progress, course completion, teacher
workload and school performance — with school overrides/custom rows merged over defaults by
`effectiveForSchool($schoolId)`. Definitions store name, definition, numerator/denominator
labels, calculation method, data source, reporting period, responsible unit, performance
threshold/direction, unit and data-quality status, but map to fixed computed `metric_key`s
(arbitrary formulas are not executed); "restore default definitions" deletes school rows.
`MonitoringEvaluationService` evaluates all 18 metrics from observed records (reusing
`ComparativeAnalysisService::analyze()`) by school, academic year, term, grade, section and
subject with honest unavailable reasons, registration trend (up to the recent 12 months when
no period bounds are set), threshold statuses (`meets`/`below`/`above`/`no_threshold`/
`no_data`), a school-defined threshold disclaimer, academic-year-scoped retention/dropout
(dropout = transferred + withdrawn proxy), promotion/graduation excluded when a term is
selected (views state this), a subject note that subject does not narrow enrolment
indicators, teacher workload = active students per active teacher with matching assignments
and school performance = unweighted mean of available observed percentage rates.
`MonitoringEvaluationController` serves `GET /analytics/monitoring`
(`analytics.monitoring`, `can:analytics.view`, `throttle:analytics`) and
`GET /platform/reports/monitoring` (`platform.reports.monitoring`,
`can:platform.reports.view`, `throttle:reports`); `IndicatorDefinitionController` serves
`GET /indicators/definitions` (`indicators.definitions.index`, `can:analytics.view`) and
`POST/PUT/DELETE /indicators/definitions*` plus `POST /indicators/definitions/restore-defaults`
(`indicators.definitions.store/update/destroy/restore`, `can:indicators.manage`), tenant-scoped
with audits `indicator_definition.created/updated/deleted/restored`. Shared
`resources/views/analytics/partials/monitoring-evaluation.blade.php` renders accessible
Chart.js charts/data tables in `analytics/monitoring.blade.php` and
`platform/reports/monitoring.blade.php`; `resources/views/indicators/definitions.blade.php`
and `indicators/partials/definition-fields.blade.php` provide the management UI; sidebar,
analytics, indicators and platform report links updated. `IndicatorController` and
`EducationalIndicator` expose/accept the new indicator columns. Migration
`2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php` extends
`educational_indicators` and creates `indicator_definitions` (33 migrations = 30 application
+ 3 framework, 97 tables). No new permissions/roles/API routes. Covered by
`MonitoringEvaluationTest` (5 tests / 260 assertions) and expanded
`IndicatorsAndAccountManagementTest` (3 tests / 97 assertions); `AccessibilityTest` 17/1878
and `SecurityHeadersTest` 13/487.

### Offline attendance capture and sync (F-24) — Verified (pass 63)
`attendance_sessions.revision` (unsigned integer default 1) provides optimistic concurrency and
is incremented by web `store`, register lock, approved correction review and each applied sync.
`AttendanceSyncSubmission` (`attendance_sync_submissions`) retains each `(school_id,
idempotency_key)` submission with SHA-256 payload hash, HTTP/result status, conflict code and
response payload. `AttendanceSyncService` is shared by `POST /attendance/sync`
(`attendance.sync`, `can:attendance.mark`) and `POST /api/v1/attendance/sync`
(`api.v1.attendance.sync`, `can:attendance.mark`) and validates requests through
`AttendanceSyncRequest`. It serializes per idempotency key and per section/subject/date with
cache locks, replays matching prior responses as HTTP 200 `status=replayed` (`replayed=true`),
and returns HTTP 409 conflicts `session_locked`, `session_changed`, `roster_changed` and
`idempotency_conflict` with `base_revision`, `server_revision` and the canonical
`server_session` when one exists. Conflicts are retained; 422 validation failures are not
persisted so a corrected request can reuse its key. Applied syncs upsert the register and
records in one transaction, cancel pending absence alerts when absent is corrected, queue
absence alerts after the transaction via `AttendanceAlertService::queueForSession()` and audit
`attendance.synced`; conflicts audit `attendance.sync_conflict`. Unprivileged teachers must
have a matching teacher profile and section/subject assignment; `attendance.approve`,
`attendance.lock` or `school.settings.manage` grants section-wide sync marking. Missing current
academic year, ungraded section and foreign-school students return 422. `AttendanceSessionPresenter::detail()`
is the canonical session payload (including `revision` and resolved records) shared by API
reads and sync responses. The mark view adds an offline capture card with connection status,
queue list, live regions, conflict alert, hidden `base_revision`/`base_session_id` and
`data-attendance-*` hooks loading `public/assets/attendance-offline.js`; the external script
stores the queue per school+user in `localStorage` (`iems.attendance.queue.v1.<school>-<user>`),
queues offline/network/5xx/auth failures, flushes on `online`/page load, updates revision and
session fields, retains conflict/failed entries with an explicit discard action and redirects
after an immediate online save. Locked registers hide the offline UI and disable queue
initialization. The service worker still never caches API responses or authenticated HTML, so
offline capture requires the page to already be open on that device and real browser
offline/PWA behavior remains a manual verification item. OpenAPI contract and SDK cover the
55th operation; no new permissions/roles/schedules/dependencies/config/env keys. Covered by
`AttendanceOfflineSyncTest` (8 tests / 107 assertions); updated `OpenApiSpecificationTest`
(5/1831), `ClientSdkTest` (3/66) and `PwaBaselineTest` (5/94).

### Mobile-first table patterns (F-47) — Verified (pass 64)
`public/assets/app.js` adds progressive responsive-table enhancement called from
`initEnhancements()` on load and debounced resize alongside service-worker registration.
`enhanceResponsiveTables()`/`applyResponsiveTableLabels()`/`tableHeaderLabels()` read the first
`thead tr` labels for each `.table-responsive` table without `data-no-mobile-table` (skipping
tables with fewer than two labels), copy labels to `tbody`/`tfoot` cell `data-label`
attributes, add `iems-mobile-table`, skip empty/`colspan` cells, mark single-cell `colspan` rows
`iems-mobile-empty`, and scope row lookup to the cell's own table so nested tables are labelled
independently. `syncScrollableRegions()`/`scrollRegionLabel()` add `tabindex="0"`,
`role="region"` and a derived `aria-label` (caption, table `aria-label`, nearest card header or
`Scrollable content`) only to horizontally overflowing `.table-responsive` wrappers and remove
those attributes when overflow ends. `public/assets/app.css` stacks labelled rows as cards under
`@media (max-width: 767.98px)`, visually hides `thead` for assistive technology, handles
`tfoot`/empty rows and controls, and provides touch scrolling, thin scrollbar and a
`:focus-visible` outline on `.table-responsive` for non-JS/opted-out horizontal fallback. The
grading-scale table (`academic/index`), nested per-exam detail table (`results/student`) and
weekly timetable grid (`timetable/index`, opted out with `data-no-mobile-table`) were adjusted
so all non-PDF web Blade tables are wrapped. No schema/route/permission/role/schedule/
dependency/config/env changes. Covered by `ResponsiveTablesTest` (4 tests / 302 assertions);
static CSS/JS rules and rendered markup only — real-device visual, keyboard and screen-reader
verification remains manual.

### Empty-state illustrations and onboarding checklist (F-48) — Verified (pass 65)
New anonymous Blade component `resources/views/components/empty-state.blade.php` (`icon`,
`title`, `message`, `variant`, `compact` props) renders a shared inline SVG partial
`resources/views/partials/empty-illustration.blade.php` with 10 decorative variants
(`students`, `calendar`, `finance`, `exams`, `courses`, `messages`, `platform`, `security`,
`library`, `generic`) and maps common Bootstrap icon names to variants. The illustration
wrapper is `aria-hidden="true"` and the SVG uses `role="presentation"`, `focusable="false"`,
`aria-hidden="true"` with no inline styles. All 122 legacy `<div class="empty-state">` blocks
across 90 Blade views were migrated to `<x-empty-state>`; no raw legacy empty-state markup
remains. `public/assets/app.css` adds empty-state illustration/title/message/action/compact,
compact table/list-group sizing and onboarding checklist card/step/progress styles (no inline
styles; CSP unchanged). New `App\Services\SchoolOnboardingService::checklist(School $school,
User $user)` returns a school-scoped, permission-filtered 7-step setup checklist (current
academic year, grades and sections, subjects, active teacher, active student, active fee
structure, timetable session) using `academic.manage`, `teachers.manage`, `students.create`,
`finance.manage` and `timetable.manage`, with `visible` (`total > 0 && completed < total`),
`completed`, `total`, rounded `percent`, 5%-stepped progress `width` and safe step data.
`DashboardController::school()` passes `$onboardingChecklist` to
`dashboard/school.blade.php`, which renders the checklist card at the top only when visible
with an accessible progress bar (`role="progressbar"`, `aria-label="School setup progress"`,
`aria-valuenow`/min/max), completion icons, visually hidden complete/action labels and `Open`
action links only for incomplete steps; roles without accessible steps (for example
`principal`) or with all visible steps complete see no card. No schema/route/permission/role/
schedule/dependency/config/env changes. Covered by `OnboardingAndEmptyStatesTest` (4 tests /
267 assertions); static/rendered-markup tests only — real browser/device visual, keyboard and
assistive-technology verification remains manual.

### Bulk actions for marks, attendance and invoices (F-49) - Verified (pass 66)
Marks (`resources/views/exams/show.blade.php`) and attendance
(`resources/views/attendance/mark.blade.php`) stage bulk actions inside their existing save
forms with `data-bulk-form`/`data-bulk-kind`, live selection count/status regions, labelled
per-student checkboxes and selection-aware toolbars; controls render only on editable marks
(`$canEditMarks` + `exams.marks`) and unlocked attendance registers, and published/locked
states hide them. Marks offer Set score (helper score input with `step="any"`, range validation
via `data-bulk-max`/`setCustomValidity`; clears Absent) and Mark absent (stages absent with
blank marks; no misleading Clear action because blank marks are absent on save); existing
`exams.marks.store` persists. Attendance offers status select (`$statusOptions`), Apply status
and Clear remarks; `data-mark-all` is scoped to the closest form and dispatches `change` events
on matched status radios so offline capture still tracks edits; existing save/offline-sync
persistence is unchanged. Invoices (`finance/invoices/index.blade.php`) add a `finance.manage`
bulk due-date form (`data-bulk-form`/`data-bulk-kind="invoices"`, `data-confirm`) with select-all
and `invoice_ids[]` checkboxes, a required today-or-later due-date input and a
disabled-until-selected submit; paid/cancelled row checkboxes are disabled. New web route
`POST /finance/invoices/bulk` (`finance.invoices.bulk`, `can:finance.manage`, implemented by
`Finance\InvoiceController@bulkUpdate`) validates 1-200 distinct tenant-scoped IDs and a
today-or-later `due_date`, rejects any selection containing a non-`unpaid`/`partial` invoice
atomically with a validation error, updates only `due_date` inside a transaction, audits
`finance.invoices_bulk_due_date_updated` with IDs/numbers/new date and redirects back with a
success flash; balances/statuses are never recalculated or altered. `public/assets/app.js`
adds `bulkSelection()` (excludes disabled checkboxes), `selectedBulkInputs()`,
`selectedBulkRows()`, `announceBulkStatus()`, `updateBulkFormState()` (master
checked/indeterminate/disabled, count text and action/submit disabled state) and
`handleBulkAction()` plus change/input/click/init wiring; `public/assets/app.css` adds
`.iems-bulk-toolbar` styles with no inline styles (CSP unchanged). No schema/migration/model/
factory/permission/role/schedule/dependency/config/env change and no API v1/OpenAPI/SDK change
(still 55 operations); web route count is 406 (348 web + 55 API v1 + 2 callbacks + 1 CSP
report). Covered by `BulkActionsTest` (**4 tests / 73 assertions**) for invoice bulk updates
(selected open invoices only, paid untouched, cross-tenant/other-school rejection, atomic
non-open rejection, empty/past-date validation, audit row), `finance.manage` permission
enforcement with unchanged data for teachers/principals, rendered controls on editable marks/
unlocked attendance/finance-manage invoice registers, locked/published hiding, disabled
paid-invoice checkbox and static JS/CSS hooks. Full suite **396 tests / 12550 assertions**
across 69 classes; 34 migrations, 98 tables, 83 models, 37 factories, 153 Blade views, 80
controllers, 89 permissions, 17 roles and 9 schedules unchanged; `pint`, `node --check
public/assets/app.js`, `view:cache`/`view:clear` and `git diff --check` clean. Automated local
Chrome (CDP) verification exercised marks staging + save persistence, attendance staging
controls and invoice bulk due-date update + persistence with the local demo database restored
afterward; attendance save persistence is covered by automated tests because the local demo
database had pending pass 63 attendance-sync migrations; physical-device/touch and actual
screen-reader verification remain manual. Code commit `0238a40`; passes 63-66 are pushed to
`origin/main`; follow-up CI fix commit `58be45a` (`fix: make onboarding test academic year
unique`, explicit `2019/2020` inactive year in `OnboardingAndEmptyStatesTest`) and CI run
`52077830154` on `58be45a` passed all four jobs including MariaDB 10.11, covering pass 66.

### Dark mode polish (F-50) - Verified (pass 67)
`public/assets/theme.js` (external CSP-safe script) sets `html[data-bs-theme]` synchronously
before paint from `localStorage` key `iems.theme` or `prefers-color-scheme`, listens for
system-theme changes and cross-tab `storage` events, syncs accessible `data-theme-toggle`
buttons (`aria-label`/`title` "Switch to light/dark theme" and decorative `data-theme-icon`
sun/moon class), syncs `meta[name="theme-color"]` (`#0e1621` dark / `#0f2b46` light),
dispatches `iems:themechange` and exposes `window.IemsTheme`
(`storageKey`, `get`, `set`, `toggle`, `chartPalette`, `chartColor`, `configureCharts`,
`refreshCharts`). Shared partials `resources/views/partials/theme-init.blade.php` (external
script before `app.css` in all 7 HTML layouts: `layouts/app`, `auth/login`,
`auth/two-factor`, `public/home`, `public/school`, `public/verify`, `errors/layout`) and
`resources/views/partials/theme-toggle.blade.php` (`type="button"`, `data-theme-toggle`,
initial `aria-label`/`title`, decorative icon) avoid flash and inline scripts/styles; three
public/error layouts that referenced a missing `bootstrap-icons.css` now load the existing
local `bootstrap-icons.min.css`. `public/assets/app.css` is organised around light/dark
custom properties with dark Bootstrap palette values, legacy utility overrides (`.bg-white`,
`.bg-light`, `.text-bg-light`, `.table-light`, `.btn-light`/`.btn-dark`, outline buttons,
alerts, `.input-group-text`, hero/school-hero variants), white-panel exceptions
(`.qr-panel.bg-white`, `.library-label .bg-white`, `.school-hero .bg-white`), a system-dark
`@media (prefers-color-scheme: dark)` fallback matching the explicit dark tokens, offline
dark fallback and print light overrides. The parent results SVG performance chart uses
`iems-svg-chart-label`/`track`/`good`/`bad` theme classes instead of hard-coded fills.
Chart.js defaults and existing instances refresh on theme changes through CSS chart tokens,
with `CHART_COLOR_TOKENS` mapping every chart colour literal in all 8 Chart.js views.
`public/sw.js` bumps the static cache to `v2` and precaches `assets/theme.js`;
`public/offline.html` adds `color-scheme: light dark` while remaining script-free and
style-attribute-free. New `DarkModeTest` (**5 tests / 229 assertions**) covers layout
ordering/toggles/local assets, rendered pages/no un-nonced inline scripts, CSS dark
variables/overrides/SVG classes, explicit/system/print token parity and chart-literal token
coverage; `AccessibilityTest` (**18 tests / 2023 assertions**) adds dark WCAG AA contrast
checks; `PwaBaselineTest` (**5 tests / 99 assertions**) adds cache v2, `theme.js` precache
and syntax checks. Full suite **402 tests / 12922 assertions** across 70 classes; 155 Blade
views (was 153); no schema/migration/model/factory/route/permission/role/schedule/dependency/
config/env or API v1/OpenAPI/SDK change (406 routes, 34 migrations, 98 tables, 89
permissions, 17 roles, 55 operations unchanged); `pint`, `node --check public/assets/theme.js`,
`public/assets/app.js`, `public/sw.js`, `view:cache`/`view:clear` and `git diff --check`
clean. Automated local Chrome (CDP) verification exercised light/dark tokens, toggle label/
icon/meta updates, stored/system persistence, offline dark fallback, public/auth/error/
parent-portal dark rendering, parent SVG chart, synthetic Chart.js defaults/instance refresh
round-trip, keyboard activation, contrast and 375 px overflow against the local demo
database, restoring the pre-verification DB baseline. Pass 67 code commit `bacddfa` is
pushed to `origin/main` and CI run `52085426243` on commit `ffb8cb8` passed all four jobs
including MariaDB 10.11; physical-device and actual screen-reader verification remain manual.

### Queue PDF generation (F-42) - Verified (pass 68)
New migration `2026_12_27_102855_create_pdf_exports_table.php` adds `pdf_exports` (school_id
FK cascade, nullable user_id/student_id FKs null on delete, type `report_card|transcript`,
nullable JSON params, status `queued|processing|completed|failed` default `queued`,
filename, nullable path/error/expires_at/completed_at, timestamps, indexes
`(school_id, user_id, student_id)` and `(status, expires_at)`; 35 migrations = 32 application
+ 3 framework, 99 tables). New `App\Models\PdfExport` (`BelongsToSchool`, `HasFactory`,
status/type constants, casts, school/user/student relations, `typeLabel()`,
`statusBadgeClass()`, `isDownloadable()`) and `Database\Factories\PdfExportFactory`. New
`App\Services\PdfExportService` (`EXPIRY_HOURS = 24`, `STALE_HOURS = 24`) and
`App\Jobs\GeneratePdfExportJob` (`$tries = 1`, `$timeout = 300`): `queue()` creates a tracked
row with safe filename (`report-card-{student_number}.pdf`/`transcript-{student_number}.pdf`),
audits `pdf_export.queued` and dispatches the job; `generate()` renders report cards or
transcripts through shared `reportCardData()`/`transcriptData()` builders with DomPDF to the
private `local` disk at `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, marks `completed` with
`completed_at` and 24-hour `expires_at` and audits `pdf_export.completed`; failures delete
partial files, store the error (500-char cap), mark `failed`, set a 24-hour expiry and audit
`pdf_export.failed`; `markFailed()` and the job's `failed()` handler cover unexpected job
failures/timeouts. `resolveReportParameters()` validates school-scoped year/term filters
(404 invalid) and `recentFor()` returns the latest 10 exports for the current user/student/
school. New `PdfExportController@download` (`GET /pdf-exports/{pdfExport}/download`,
`pdf-exports.download`) serves only the requesting user's tenant-scoped completed unexpired
file. Staff `POST /results/students/{student}/pdf-exports` (`results.pdf-exports.store`,
`can:results.view`) validates `type` in `PdfExport::TYPES` plus optional year/term and
queues; parent `POST /portal/parent/children/{student}/pdf-exports`
(`portal.parent.pdf-exports.store`) authorizes the linked child and always queues
`report_card` (posted `type` ignored so parents cannot request transcripts). Both redirect
with status-specific success messages. Legacy synchronous `results.report-card`,
`results.transcript` and `portal.parent.report-card` routes remain. New
`resources/views/partials/pdf-exports.blade.php` PDF downloads panel shows recent exports
(type, requested time, status badge, error, download button, expiry, refresh/worker note) on
staff results, parent results and analytics student dashboard; existing report-card/
transcript actions become POST forms/buttons preserving their labels. Finance receipts,
library labels and attendance report PDFs remain synchronous (small/quick, unchanged).
`pdf-exports:prune {--dry-run}` (`App\Console\Commands\PdfExportPruneCommand`) scheduled
daily at 02:40 with `withoutOverlapping()` deletes expired records/files and stale
never-finished records (>24 h), audits `system.pdf_exports_pruned` when records are removed,
reports exact dry-run/real counts and makes 10 schedules. New `PdfExportTest` (**7 tests /
106 assertions**) covers queueing/generation/download, permission/type/year boundaries,
parent linked-child report-card-only rules, owner/tenant/completed/unexpired/file-exists
download guards, failure cleanup/audits and job `failed()`, prune dry-run/removal/audit/
schedule and rendered panel/forms. Full suite **409 tests / 13033 assertions** across 71
classes; 409 routes (351 web + 55 API v1 + 2 callbacks + 1 CSP report), 99 tables, 84
models, 38 factories, 156 Blade views, 81 controllers, 89 permissions, 17 roles and 10
schedules; no new permissions/roles/dependencies/config/env keys and no API v1/OpenAPI/SDK
change (still 55 operations). Migration applied on local MariaDB, `pdf-exports:prune
--dry-run` ran (0 expired records/files), `vendor/bin/pint --dirty --format agent` and
`view:cache`/`view:clear` clean; no JS/assets changed. Queued PDFs require a running queue
worker (`php artisan queue:work`) with the configured queue connection (tests use `sync`);
no manual real-browser click-through or real database-queue worker end-to-end generation was
performed for pass 68; CI run `52098582400` on commit `9e41cd1` passed all four jobs
including MariaDB 10.11 (prior verified CI run `52085426243` on `ffb8cb8` passed all four
jobs for pass 67).

### Demo schools and transcript roster exports (pass 69) - Verified
New local-only, production-guarded, idempotent `AbokerSecondarySchoolSeeder` creates
**Aboker Secondary School** (`ABOKER`, `Aboker@Demo2026`) with Sidama/Hawassa branding
(`OR-ABOKER-0042`, established 2004, `+251461100042`, `info@aboker.school.test`), `aboker.*`
accounts and seeded school data. Both Aboker and `AbadirSecondarySchoolSeeder` call shared
`Database\Seeders\Concerns\SeedsAnalyticsDemoData`, adding matching `2025/2026` Terms 1-3
and current `2026/2027` Terms 1-3, historical `active`/`left_on=null` enrollments,
published historical/current exams with deterministic pass/fail-balanced marks, attendance
registers including `2026-12-21`-`2026-12-23`, a historical LMS course with
lessons/assignments/quiz attempts and `2025/2026` promotion records. Seeders remain manual
(not in `DatabaseSeeder`) and refuse to run in production.
New dependency-free `XlsxWriterService` writes single-sheet inline-string XLSX packages via
PHP `ZipArchive` with a bold/frozen header row. `ResultService::rosterRows()` returns
filtered active-student rows with gender, grade/section/roll, year/term, published
assessment/subject counts, obtained/maximum/average/grade, batch attendance rates and
`Ready`/`No published results` readiness. `ResultController::exportRoster()` shares
`filteredStudentsQuery()` with `index()` and exposes `GET /results/roster/export`
(`results.roster.export`, `can:results.view` + `throttle:exports`, `format=xlsx|pdf`
default `xlsx`), returning 404 for unknown formats or foreign/invalid year/term IDs; the
Results index adds filter-preserving `Export Excel`/`Export PDF` links and
`resources/views/results/pdf/roster.blade.php` renders a landscape school/filter header,
summary cards, roster table with readiness badges and empty state. `AttendanceAnalysisTest`
was extended to cover daily/weekly/monthly/custom attendance report PDF exports. New
`DemoSchoolSeedersTest` **2 tests / 90 assertions** and `ResultRosterExportTest` **5 tests /
69 assertions**; `AttendanceAnalysisTest` **8 tests / 183 assertions**. Full suite **417
tests / 13231 assertions** across 73 classes; 410 routes (352 web + 55 API v1 + 2 callbacks +
1 CSP report), 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38
factories, 157 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules
unchanged; no schema/permission/role/dependency/config/env/API v1/OpenAPI/SDK change. Local
MariaDB seeding ran for both schools; `vendor/bin/pint --dirty --format agent`,
`view:cache`/`view:clear` and `git diff --check` clean; no JS/assets changed. Pass 69 CI run
`52752073745` on commit `5df1723` (code commit `4f96dac`) passed all four jobs including
MariaDB 10.11; manual Excel/LibreOffice visual review of XLSX workbooks and manual roster
PDF visual/accessibility review remain outstanding.

### Custom report-builder XLSX/PDF/HTML exports (pass 70) - Verified
`ReportBuilderService` adds `EXPORT_FORMATS = ['csv', 'xlsx', 'pdf', 'html']`, injects
`XlsxWriterService` and makes `download(ReportDefinition, string $format = 'csv')`
format-aware (empty/whitespace defaults to CSV, unknown formats return 404, CSV streaming
remains unchanged). XLSX uses the same formatted report columns/rows through an `exportRows()`
lazy generator and `XlsxWriterService::build()` (single-sheet inline strings, bold/frozen
header) with XLSX content type, slug/date attachment filename and no-store cache headers.
PDF and standalone HTML share `resources/views/reports/custom/pdf/export.blade.php` and
`documentData()` (definition, school, columns, rows, filter descriptions, row count, generated
time): PDF renders via DomPDF A4 landscape; HTML returns the same self-contained markup as a
`text/html; charset=UTF-8` attachment. The template renders school/report/filter/row-count
metadata, semantic scoped table headers, an empty state, `@page` margins, page-break
protection, repeating `thead` and a data-protection footer note.
`ReportDefinitionController@export()` validates/normalizes the `format` query parameter under
the existing `reports.export` permission and `throttle:exports` (no new route).
`resources/views/reports/custom/preview.blade.php` and `index.blade.php` keep their CSV export
link and add accessible export button groups with Excel (XLSX), PDF and HTML options plus
updated descriptions/footer text. Snapshots and scheduled delivery remain CSV-only.
`SecurityHeadersTest` excludes `reports/custom/pdf/` from the CSP inline-style view scan.
Extended `CustomReportBuilderTest` **5 tests / 292 assertions**
(new Pass 70 test **1 test / 64 assertions**) covers preview export
links/permissions, all-format permission/cross-school 404s, unknown format 404, XLSX ZIP/XML
entries/header/filter/school isolation, PDF content type/filename/`%PDF-`, HTML attachment
markup/filters/tenant isolation and empty PDF/HTML states. Full suite **418 tests /
13298 assertions** across 73 classes; 410 routes (352 web + 55 API v1 + 2
callbacks + 1 CSP report) unchanged, 35 migrations (32 application + 3 framework), 99 tables,
84 models, 38 factories, 158 Blade views, 81 controllers, 89 permissions, 17 roles and 10
schedules unchanged; no schema/permission/role/dependency/config/env/API v1/OpenAPI/SDK change
(still 55 operations), no JS/assets changed. `vendor/bin/pint --dirty --format agent`,
`view:cache`/`view:clear` and `git diff --check` clean; manual Excel/LibreOffice/Google Sheets
review of generated custom-report XLSX workbooks and manual PDF/HTML visual/accessibility
review remain outstanding (K-67). Pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11.

### Configurable custom-report snapshot and scheduled-delivery formats (pass 71) - Verified
New migration `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds
`report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`; 36
migrations = 33 application + 3 framework, 99 tables), applied, rolled back with `--step=1`
and re-applied on local MariaDB. `ReportDefinition` adds `SNAPSHOT_FORMATS` (`csv`, `xlsx`,
`pdf`, `html` with labels CSV, Excel (XLSX), PDF, Standalone HTML), fillable
`snapshot_format`, `snapshotFormat()` (lowercase/trim with `csv` fallback for legacy/unknown
values) and `snapshotFormatLabel()`; `ReportDefinitionFactory` defaults to `csv`.
`ReportBuilderService` adds `formatMeta()` returning content type/extension for
`csv|xlsx|pdf|html` (CSV default), reuses it for XLSX/HTML (and PDF/CSV snapshot) download
headers/filenames, and makes `generateSnapshot()`, `snapshotPath()` and `downloadSnapshot()`
format-aware: CSV preserves `writeCsv()` and `reports/{school_id}/definition-{id}.csv`;
XLSX builds a single-sheet workbook through a lazy row-counting `exportRows()` generator and
`XlsxWriterService::build()`; PDF renders the shared `reports/custom/pdf/export.blade.php`
via DomPDF A4 landscape; HTML renders the same template. Non-CSV write failures remove
partial files, `report.snapshot_generated` audits include `format`, and snapshot downloads
use the configured extension/MIME type. `ReportDefinitionController` passes `snapshotFormats`,
validates `snapshot_format` as nullable `Rule::in(...)`, falls back to the existing
definition format (or `csv`) when omitted/blank to preserve legacy/CSV behavior, persists
and audits `snapshot_format` on create/update, and treats type/filter/format changes as
snapshot invalidation clearing snapshot and delivery state (delivery-only changes reset
delivery state). Index builder form adds the required `snapshot_format` select; index and
preview show dynamic format labels/confirm prompts/status; `RunScheduledReportsCommand`
description updated. `ReportDeliveryService` uses `formatMeta()` extension/MIME for email
attachments, adds `Format: {label}` and `The {label} snapshot is attached...` to email bodies
(CSV text preserved), and uploads any snapshot format with its `.sha256` sidecar;
`SchoolNotificationMail`, `EmailManager::send()`, `EmailNotifier::queueWithAttachment()`/
`dispatchEmail()` and `SendEmailJob` (including retries) accept optional `attachmentMime`
defaulting to `text/csv`. Extended `CustomReportBuilderTest` **6 tests / 370 assertions**
(new pass 71 test **1 test / 78 assertions**) covers unknown-format rejection, CSV default/
legacy omission, XLSX store/audit/form/preview, XLSX snapshot content/path/download `PK`/
MIME/filename/audit, format-change invalidation clearing stale snapshot and delivery state
with download 404, PDF/HTML snapshot generation/download/audit, update audit
`snapshot_format`/`snapshot_cleared`, omitted-format preservation and name/schedule-only
snapshot preservation. Extended `ReportDeliveryTest` **4 tests / 152 assertions** (new pass
71 test **1 test / 19 assertions**) covers scheduled XLSX snapshot delivery with `.xlsx`
attachment name/spreadsheetml MIME/format-aware email body, identical off-site XLSX upload
plus `.sha256` sidecar and `report.delivery_completed` audit. Full suite **420 tests /
13396 assertions** across 73 classes; 410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP
report) unchanged, 36 migrations (33 application + 3 framework), 99 tables, 84 models, 38
factories, 158 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules
unchanged; no route/permission/role/schedule/dependency/config/env/API v1/OpenAPI/SDK change
(still 55 operations), no JS/assets changed. `vendor/bin/pint --dirty --format agent`,
`view:cache`/`view:clear` and `git diff --check` clean; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice/Google Sheets/PDF/HTML review and live
SMTP/off-site/queue-worker verification of formatted snapshot delivery remain outstanding
(K-68).

### Additional custom-report data sources: library circulation, staff attendance and staff leave (pass 72) - Verified
`ReportDefinition::TYPES` adds `library` (Library circulation), `staff_attendance` (Staff
attendance) and `staff_leave` (Staff leave) beside the existing students/attendance/finance/
results types without a schema change. `ReportBuilderService` adds `LOAN_STATUSES`,
`STAFF_ATTENDANCE_STATUSES`, `LEAVE_TYPES`, `LEAVE_STATUSES` and `DATE_RANGE_TYPES`;
`FILTER_KEYS` adds library (`library_title_id`, `loan_status`, `date_from`, `date_to`),
staff attendance (`staff_id`, `staff_attendance_status`, `date_from`, `date_to`) and staff
leave (`staff_id`, `leave_type`, `leave_status`, `date_from`, `date_to`). `filterRules()`
applies shared academic-year/grade/section and date-range rules only where allowed,
validates school-scoped `library_titles`/`staff` IDs and status/type values and enforces
`date_to >= date_from`; `normalizeFilters()` keeps the new ID filters as integers;
`filterOptions()` adds school-scoped `libraryTitles` and `staff`; `describeFilters()` adds
human-readable lines for the new filters. New queries/columns/rows cover school-scoped
library loans (student number/name, title, barcode, borrowed/due/returned dates, status,
fine, renewals, accrued fine days; title, loan status and inclusive borrowed date range
filters), staff attendance (date, employee number, name, department, position, status,
remarks; staff, status and inclusive date filters) and staff leave (employee number, name,
department, leave type, start/end dates, inclusive days, status, reason, approved by;
staff, leave type, status and overlapping date range where `end_date >= date_from` and
`start_date <= date_to`). `ReportDefinitionController` passes new option maps;
`resources/views/reports/custom/index.blade.php` moves date-range inputs into a shared
labelled row and adds accessible library/staff selectors with updated subtitle/help text.
All existing preview/CSV/XLSX/PDF/HTML export, local snapshot and scheduled-delivery paths
work with the new sources. Extended `CustomReportBuilderTest` **7 tests / 488 assertions**
(new pass 72 test **1 test / 118 assertions**) covers new type/filter options and
school-scoped option lists, invalid/cross-school filter rejection, library filtering/
columns/rows/HTML snapshot/invalidation/tenant isolation, staff attendance date/staff/
status filters and tenant scoping, staff leave type/status/overlap/days/approver display
and cross-school preview/export guards. Full suite **421 tests / 13520 assertions** across
73 classes; 410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 36 migrations
(33 application + 3 framework), 99 tables, 84 models, 38 factories, 158 Blade views, 81
controllers, 89 permissions, 17 roles and 10 schedules unchanged; no route/permission/role/
schedule/migration/dependency/config/env or API v1/OpenAPI/SDK change (still 55
operations), no JS/assets changed. `vendor/bin/pint --dirty --format agent`,
`view:cache`/`view:clear` and `git diff --check` clean; pass 72 CI run `52954576878` on
commit `f6b9908` (code commit `88048bb`) passed all four jobs including MariaDB 10.11; manual
Excel/LibreOffice/Google Sheets/PDF/HTML review and live
SMTP/off-site/queue-worker verification remain outstanding (K-67/K-68).

### Finance - Verified
`Finance\FeeController`, `InvoiceController`, `PaymentController`, `RefundController`,
`ScholarshipController`, `SettingsController`, `FinanceService`, `Invoice::recalculate`,
`App\Rules\UniquePaymentReference`. Invoice categories are `school_fees`, `lms`,
`library_fine` (pass 15), `optional_course` (pass 59) and `other`; library late fines create unpaid `library_fine`
invoices with `LIB-` numbers and remain pending until manual finance verification.
`Finance\SettingsController` (`/finance/settings`, `finance.configure`) stores per-school
`payment_instructions` and `payment_contact` in the school `settings` JSON, audits
`finance.settings_updated`, and the portal invoice view shows the instructions/contact card
when configured (`AdministrationSurfacesTest`).
Pass 51 adds explicit finance adjustment ledger records: `FinanceAdjustment`
(`finance_adjustments`), `FinanceAdjustmentService` and `Finance\AdjustmentController`
with read-only listing/filtering (`GET /finance/adjustments`, `finance.view`) and recording
(`POST /finance/adjustments`, `finance.adjust`). Manual credit/debit entries require a
same-school student, direction, positive amount and reason; approved-refund credit entries
(one per refund, capped at the refund amount, deriving student/year/invoice) and active
scholarship credit entries (one per scholarship, fixed-discount cap when set, deriving
student/year/fee type, optional same-student invoice) are explicit ledger records only and
never mutate payments, receipts, refunds, scholarships or invoice balances/status.
Recording audits `finance.adjustment_recorded`; the CSP-safe labelled view shows a clear
no-mutation notice. Covered by `FinanceAdjustmentTest` (4 tests / 157 assertions:
permission/role and tenant boundaries, manual validation/filters/search/audit with
invoices/payments unchanged, approved-refund and active-scholarship entries with caps,
duplicate/source/cross-tenant rejection and no invoice mutation, and direct service
validation). `AccessControlSeeder` adds `finance.adjust` granted to `finance_officer` plus
`school_admin`/`super_admin` wildcards (89 permissions, 17 roles).
Tests: `LmsFinanceAccessTest` and `AdminAndDocumentsTest` cover verification/receipt flows;
`FinanceWorkflowTest` covers refund requests restricted to verified payments, reserved
refundable balance, approve/reject permission and audit, scholarship records (percent/fixed,
validation, toggle, delete, tenant scope) and confirms neither workflow mutates invoices.
`FeeAndCourseCrudTest` covers fee type and fee structure create/update/delete, duplicate and
tenant validation, cross-school 404, delete guards (fee type with structures, structure
linked to invoices), audit rows and UI forms. `FinanceIntegrityTest` covers duplicate
provider transaction ID rejection for staff and portal payments (per school and method) with
the database unique constraint backstop, rejected payment reference release by verifiers
(clears only the transaction ID, audits `finance.payment_reference_released`, frees the ID
for reuse, permission/tenant and pending-payment guards, UI action), plus bulk invoice
generation from active structures
(grade-specific/school-wide matching, inactive structure/year/school isolation,
existing-invoice and inactive/withdrawn-student skips, re-run and no-structure warnings,
permission/tenant validation, audit). This test also exposed and drove the fix for a missing
`$year` capture in `FinanceService::generateInvoices()` that had caused a 500 error when
generating invoices.
Payment integration layer (sandbox-ready): `PaymentGateway`, `PaymentManager`,
`HttpPaymentGateway`, `SandboxPaymentGateway`, `PaymentService::initiateOnlinePayment`,
`PaymentWebhookService` (`POST /payments/callback/{provider}`), migration
`2026_12_16_170000_extend_payment_webhooks_for_callbacks`, commands `sandbox:configure`,
`payments:simulate-callback`, `payments:reconcile` (scheduled hourly at :15). Tests:
`PaymentSandboxWebhookTest` (sandbox initiation pending-only with no HTTP, unconfigured/test
mode refusal, portal web invoice pages showing gateway state/unconfigured reason and student
+ linked-guardian web initiation creating pending-only payments with ownership/paid/balance
guards and audit, signed confirmed callback keeps payment pending + audit then finance
verification is the only path to `verified`, duplicate idempotency, amount/currency/invoice/
reference mismatch quarantine, unknown/failed/pending/unsupported/invalid JSON quarantine
without auto-reject/credit, invalid/missing signature and unknown integration rejected before
processing, already-final payments untouched, missing provider reference attachment,
sandbox commands + fixtures, reconciliation sandbox honesty and live mocked flagging without
status change + dry-run). Live merchant credentials and official Telebirr/CBE Birr/eBirr wire
formats/signature schemes remain pending (K-03).

### Physical library - Verified (pass 15, F-30; renewed pass 36; API pass 37; replacement fee/daily accrual pass 38)
Separate from LMS e-library materials: `Library\CatalogueController`,
`Library\CirculationController`, `LibraryService`, `LibraryTitle`, `LibraryCopy`,
`LibraryLoan`, `Code128Barcode`, `QrCode`, `Api\LibraryController` and
`Api\PortalController` loan actions, views
`library/{index,catalogue,circulation,label}.blade.php` and
`library/pdf/labels.blade.php`, and routes `library.*` (13 web routes) plus 6 API v1 routes. Catalogue
browse/search/filter (`library.catalogue.index`, `lms.view`) includes availability counts
and the signed-in student's active loans; staff management (`library.catalogue.manage`)
provides title/copy CRUD with configurable `loan_days`, `max_renews` (0-10, default 2),
`fine_per_day`, `replacement_fee` (0-100000, default 0) and `accrue_fines_daily` (default
false), uppercase validated or auto-generated `LIB-{SCHOOLCODE}-00001` barcodes,
unique per school, deletion guards for copies with loans and titles with copies, cross-school
404s and audits; labels render real Code 128B and QR SVGs without external packages, and
pass 36 adds DomPDF A4 label sheets (`GET /library/labels`, all copies or optional `title_id`).
Circulation (`library.loans.manage`) issues by barcode or QR payload to active same-school
students with one active loan per title per student, transactionally locks copies, shows
overdue days/fine preview, rejects repeated returns, restores copies and creates or
updates one unpaid/partial `library_fine` invoice per loan for overdue returns; pass 36 adds
renewals (`POST /library/loans/{loan}/renew`) for active non-overdue loans within
`max_renews`, extending `due_date` from the current due date by `loan_days` and auditing
`library.loan_renewed`, plus manual status transitions (`POST /library/copies/{copy}/status`)
for `available|lost|damaged|withdrawn`: `on_loan` is circulation-managed and rejected
directly, an on-loan copy must be returned before damaged/withdrawn but may be marked lost
(closing the loan as `lost` with `lost_at`/`lost_by` and syncing an unpaid/partial
`library_fine` invoice for overdue days plus pass 38 `replacement_fee`; lost copies can be
restored to `available`). Pass 37 adds read-only API v1 endpoints:
`GET /api/v1/library/titles` and `/titles/{title}` (`lms.view`; `q`, `category`,
`available_only`, counts, copies; cross-school 404), `GET /api/v1/library/loans` and
`/loans/{loan}` (`library.loans.manage`; `status`, `student_id`, `overdue`, `q`; computed
`is_overdue`/`days_overdue`/`estimated_fine`/`can_renew`, read-only linked `fine_invoice`),
and `GET /api/v1/portal/student/library-loans` /
`GET /api/v1/portal/parent/children/{student}/library-loans` (ownership/child link,
validated `status`, active/overdue/estimated-fine summary). Pass 38 adds
`LibraryTitleResource` fields `replacement_fee`/`accrue_fines_daily`, `LibraryLoanResource`
`accrued_fine_days`, and `library:accrue-fines --school= --dry-run` (daily 02:00) to accrue
overdue daily fines for `accrue_fines_daily` titles into the same unpaid/partial invoice
while preserving verified payments and auditing `library.fine_accrued`; lost/returned loans
are not accrued and dry-run writes nothing. Fines stay unpaid/partial until a finance
officer verifies payment. Tests: `LibraryCatalogueAndLendingTest`
(10 tests / 525 assertions: RBAC/role grants, tenant isolation, CRUD/validation/generation,
labels/barcode/QR output and PDF label sheet, lending lifecycle, overdue fine invoice,
idempotent return, on-time reissue/return, renewal limit/overdue/tenant scope, copy status
transitions and lost-loan fine workflow, finance `library_fine` filter/create/show, audits,
pass 37 API permissions/tenant/filters/computed fields and portal ownership/summary, pass 38
replacement fee/daily accrual dry-run/filtering/idempotency/partial-payment preservation).

### Analytics and M&E — Verified
`AnalyticsController`, `AnalyticsSummaryService`, `IndicatorController`, `RegressionService`,
`PlatformReportController`, `ReportController`.
Pass 40 moves the dashboard aggregation queries into `AnalyticsSummaryService`, which caches
the summary per school/academic year (`ANALYTICS_CACHE_TTL`, default 300 s; `0` disables)
with `computed_at` metadata and returns cached data on a hit. Pass 41 adds
`AnalyticsCacheInvalidator` (registered in `AppServiceProvider::boot()`), which listens to
`saved`/`deleted` events on the 18 analytics-relevant models (pass 42 adds `Course`) and bumps the per-school
generation stored at `analytics.summary.version.school.{schoolId}` (UUID via
`Cache::forever` when caching is enabled); the cache key includes that generation
(`analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`,
or `.year.none.version.{generation}`), so normal Eloquent writes recompute on the next
request while other schools keep their cached summary and old-generation entries expire by
TTL. Invalidation is skipped when TTL is `0` and cache-store `get`/`put`/`forget`/`forever`
exceptions fall back to live computation/TTL expiry. `AnalyticsController@index` passes
freshness/cached/disabled/failure state to the view; the dashboard shows the computed time,
a TTL lag warning, a Refresh link (`?refresh=1`) and falls back to live computation with an
"Analytics cache unavailable" notice if the cache store throws. Pass 42 adds
`AnalyticsSummaryService::overview()` caching `GET /api/v1/analytics/overview` under the
same TTL/generation (`analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`,
or `.year.none.version.{generation}`), exposing `data.cached` and `data.generated_at`
(= `computed_at`), accepting `?refresh=1` and falling back live on cache-store failure;
`AnalyticsCacheInvalidator` adds `Course` (18 models). Pass 44 adds
`AnalyticsSummaryService::reportSummary()` and `reportCacheKey()` caching the reports index
summary under key
`reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
(or `.year.none.version.{generation}`) with the same `ANALYTICS_CACHE_TTL` and per-school
generation; `ReportController@index` consumes it and the reports view shows computed time,
cached/live/disabled/unavailable freshness, a TTL lag warning and **Refresh now**
(`?refresh=1`, preserving `academic_year_id`) only when caching is enabled and healthy, with
a "Reports cache unavailable" notice on cache-store failure; CSV exports remain streaming
live/uncached. Pass 42 `AnalyticsCachingTest` forces cache-store `get`/`put`/`forget`/`forever`
failures to cover web/API/reports fallback and ignored invalidation write failure (remaining
limit: raw SQL bulk-write lag and CSV exports live by design, K-63).
Tests: `RegressionServiceTest` (dataset count, trained metrics, persisted predictions,
insufficient-data refusal), `AnalyticsAndReportsTest` (dashboard aggregates on SQLite via
driver-aware month expression, reports index and CSV exports, permission checks, cross-school
404), `AnalyticsCachingTest` (11 tests / 153 assertions: cache hit and Refresh recomputation on web,
API and reports, API `cached`/`generated_at`, write-triggered invalidation recomputation,
`Course` invalidation, cross-school invalidation isolation, TTL `0` disabling (including
reports), per-school/per-year key isolation, permission denial not populating the cache
(including report cache), finance-write report refresh, and forced cache-store
`get`/`put`/`forget`/`forever` failures proving web/API/reports live fallback, reports no
Refresh link and ignored invalidation writes) and
`IndicatorsAndAccountManagementTest` (indicator CRUD, unique codes per school, filters,
audit, permission and tenant guards).

### Administration — Verified
`UserManagementController`, `SettingsController`, `Platform\SettingsController`,
`Finance\SettingsController`, `MessageController`, `NotificationController`,
`AuditLogController`, rate limiters in
`AppServiceProvider` (web `exports` 10/min, `analytics` 20/min, `reports` 30/min per user;
API `api` 60/min and `api-auth` 5/min per `login|ip`), settings integration modes
`test|sandbox|live` with optional `initiate_path`/`verify_path`. Pass 11 adds platform
settings using `SystemSetting`/`system_settings` (platform name, support contacts,
maintenance notice rendered in the layout with an audit row), finance payment instructions
shown on portal invoices, and the message oversight list; these screens and their
permission/tenant/search boundaries are covered by `AdministrationSurfacesTest` (3 tests /
62 assertions). Pass 12 adds the in-app notification inbox (`/notifications` + topbar bell
and unread badge; ownership-checked open/read/read-all).
Tests: `AdminAndDocumentsTest` (user creation/update/password reset/status/self-suspend 422,
cross-school 404, platform-role restriction; role create/edit/system-role protection; school
settings, SMS template, encrypted integration config and provider resolution; audit
school-scoping/filtering), `SettingsAndRateLimitTest` (student number format validation,
preview, persistence, generation, lock after issuance, and per-user 429 throttling on
analytics and student exports), `EmailChannelTest` (school-scoped email template, test
email queueing/log, transport diagnostics), `SmsTestMessageTest` (test SMS permission,
validation, honest provider statuses, recent SMS log).

### Platform queue health — Verified (pass 39; scheduled checks pass 43)
`App\Services\Queue\QueueHealthService`, `App\Console\Commands\QueueHealthCommand`,
`App\Http\Controllers\Platform\QueueController`,
`resources/views/platform/queue/index.blade.php` and sidebar link under Platform
(`platform.queue.manage`). Reports configured queue connection/driver/queue/retry
settings, database `jobs` pending/reserved/delayed counts and oldest waiting/reservation
timestamps, and (for `database-uuids`) failed count, latest failure time and 50 recent
failed jobs with sanitised/truncated first exception line only. Retry requeues the stored
payload with `attempts` reset and expired `retryUntil` cleared; forget deletes the failed
record only. Unknown UUIDs return 404; invalid JSON, unknown/sync connections and push
failures leave the failed record untouched. Non-database queues or unsupported failed-job
drivers report honest warnings and `n/a` counts. Pass 43 adds the read-only `queue:health`
command (`--json`, `--pending-minutes=15`, `--failed-threshold=1`, `--fail-on-warning`),
scheduled every 15 minutes with `withoutOverlapping()`: it logs warnings for stale pending
jobs, reserved jobs older than `retry_after`, failed jobs at/above threshold and
unmonitorable drivers without changing queue state, and returns a failure exit code only
with `--fail-on-warning`. Tests: `QueueMonitoringTest` (9 tests / 138 assertions). A queue
worker must run for requeued jobs to execute; retries do not guarantee delivery or
completion, and the scheduled check only logs/reports (no built-in paging or worker
supervision).

### Email notifications — Verified (transport-dependent)
`App\Mail\SchoolNotificationMail`, `App\Services\Email\EmailManager`,
`EmailNotifier`, `App\Jobs\SendEmailJob`, `EmailLog`, view `emails.notification`,
Settings email template card + delivery card with test email form and recent log.
`EmailNotifier::queue()` records `queued` then dispatches; `queueTemplate()` renders
subject and body placeholders from an active school-scoped `notification_templates` row
(`channel = email`). `SendEmailJob` marks `unconfigured` when the mail transport is
`log`/`array` or SMTP settings are incomplete, sends via the configured transport otherwise,
retries failures up to 3 attempts (5/10 minute delays), and only marks `sent` after the
mailer accepts the message. `SchoolProvisioner` seeds a default email absence template
alongside the SMS template. Tests: `EmailChannelTest` (management, tenant isolation,
unconfigured honesty, `Mail::fake()` sent assertions, placeholder rendering, retries to
`failed`, transport diagnostics). Real SMTP delivery is not exercised in tests.

### In-app notifications — Verified
`App\Notifications\AbsenceRecordedNotification`, `AnnouncementPublishedNotification`,
`PaymentVerifiedNotification`, `PaymentRejectedNotification`,
`App\Services\NotificationService`, `NotificationController`,
`resources/views/notifications/index.blade.php`, topbar bell/unread badge in
`layouts/app.blade.php`. Database notifications only (no SMTP/SMS/push delivery claim).
Triggers: `AttendanceAlertService::queueForSession` (after the school
`attendance_absence_alert` switch; student and linked guardian portal users active in the
same school; dedupe per session/student/recipient; returns `in_app` count), published
announcements on create or draft→published update (active school users matching audience,
author excluded), and `FinanceService::verifyPayment`/`rejectPayment` after commit (linked
active student/guardian users, dedupe per payment/status, portal invoice deep links).
Tests: `NotificationInboxTest` (4 tests / 81 assertions: absence fan-out/dedupe/school
isolation/disabled switch, announcement audience/draft/edit rules, verified/rejected
payment notices and pending silence, inbox auth/ownership/filter/read/read-all/safe open).

### REST/JSON API v1 - Verified (pass 7; token lifecycle pass 35; library APIs pass 37 and 38; OpenAPI contract pass 54; offline attendance sync pass 63)
`routes/api.php` (55 routes; pass 63 adds `POST /api/v1/attendance/sync`; prefix `/api/v1`, named `api.v1.*`), Sanctum 4.5
(`laravel/sanctum`, `HasApiTokens`, `personal_access_tokens`), `ResolveTenant` API-aware
(JSON errors, `X-School-Id` for platform admins, 401/403/404 handling), controllers under
`app/Http/Controllers/Api` (Auth, System, School, Academic, Student, Staff, Attendance, Exam,
Lms, Library, Finance, Sms, Analytics, Portal, Webhook), 15 API Resources. Endpoints cover
login/logout/logout-all/token list/revoke, health, school summary, academic reference data,
students/results, teachers/staff, attendance, exams, LMS courses, physical-library
catalogue/circulation (read-only, pass 37; pass 38 title `replacement_fee`/`accrue_fines_daily`
and loan `accrued_fine_days`), finance invoices/payments
(record pending, verify, reject, release reference), SMS outbox/logs, analytics overview
(cached per school/academic year by pass 42 under `ANALYTICS_CACHE_TTL` with `data.cached`,
`data.generated_at` and optional `?refresh=1`; pass 40 caches the web `/analytics` dashboard)
and student/parent portal
resources including pending manual payments, pending-only online initiation and pass 37
library-loan listings. Pass 35 hardens token lifecycle: `SANCTUM_TOKEN_EXPIRATION` (default 43200
minutes = 30 days; 0 disables) sets expiry; login issues `api`-ability tokens with an
explicit `expires_at` returned in the response and shown by the token list; the
authenticated group applies `abilities:api` (`CheckAbilities` aliased as `abilities` in
`bootstrap/app.php`), rejecting tokens without the ability (403) and expired tokens (401)
while role permissions and tenant isolation still apply; `sanctum:prune-expired --hours=24`
runs daily at 02:30. Tests: `ApiV1Test` (16 tests, 161 assertions: health, token lifecycle
and revocation, expiry and pruning, ability enforcement, invalid/suspended/forced-password
rejection, login rate limit 429, 2FA-enabled admin login with TOTP codes, permissions and
cross-school isolation, platform school context, endpoint responses, finance boundaries and
duplicate references, portal ownership and staff-role restrictions, unknown token/orphan
school context); 2FA API cases are also covered in `TwoFactorAuthenticationTest`.

### OpenAPI 3.1 contract for API v1 — Verified (pass 54)
`App\Services\OpenApiSpecification` builds an OpenAPI 3.1.0 document (`IEMS REST API`
1.0.0, server `/api/v1`, 14 tags) from the registered `api.v1.*` routes and declared
operation metadata: sorted paths/operations, unique `operationId`s, path/query parameters,
request bodies, `$ref` component schemas/responses, `bearerAuth` (`http`/`bearer`) security
(empty `security` for public `openapi.json`, `health`, `auth/login`), `x-route-name`,
`x-permission` and `x-tenant-scoped` metadata, `429` on every operation, `401`/`403` on
secured routes, `404` where path parameters exist, and a `LogicException` when an
`api.v1.*` route lacks metadata. `App\Http\Controllers\Api\OpenApiController@show` and
public `GET /api/v1/openapi.json` (`api.v1.openapi`, `throttle:api`, no auth/tenant
middleware) serve the document with normal API security headers/CSP. Tests:
`OpenApiSpecificationTest` (5 tests / 1790 assertions: endpoint/CSP headers and document
structure, full route/security/tenant/permission metadata coverage, `$ref` resolution and
unique operationIds/path parameters, live error schemas and live success payload schemas
for all 54 operations). No dependency, migration, permission, role, schedule, config/env,
view/UI or existing payload changes.

### Browser API client SDK — Verified (pass 55)
`public/assets/iems-api-client.js` is a zero-dependency UMD/global `IemsApi` 1.0.0 SDK
covering all 54 OpenAPI operations as named methods and via `operation(operationId,
options)`, with `request(method, path, options)`, `setToken`/`setSchoolId`/`getToken`,
`IemsApi.operations`, `IemsApi.version` and `IemsApi.IemsApiError`. It supports base URL
override/default (manifest-relative `api/v1/` or `/api/v1`), bearer and `X-School-Id`
headers, path parameter encoding, sorted query parameters with repeated arrays, JSON
bodies, `AbortController` timeouts, JSON/text parsing, structured errors and login/logout
token capture/clearing. Tested in `ClientSdkTest` (3 tests / 65 assertions; Node fake-fetch;
skipped when Node is unavailable). See `API_DOCUMENTATION.md` §8.7.

### PWA static-shell baseline — Verified (pass 55)
Static `public/manifest.webmanifest`, generated PNG icons under `public/assets/pwa/`,
accessible script-free `public/offline.html` and `public/sw.js` are included via
`resources/views/partials/pwa.blade.php` in all 7 HTML layouts and registered from
`public/assets/app.js` using the manifest-relative URL. The service worker precaches only
static shell assets, cache-firsts same-origin `assets/`/`vendor/` GETs, uses a network-first
navigation fallback to `offline.html`, bypasses API/cross-origin/outside-scope/non-GET
requests and never caches API responses or authenticated HTML. Existing CSP already allows
`manifest-src 'self'`/`worker-src 'self'`; service workers require HTTPS or localhost. Tested
in `PwaBaselineTest` (5 tests / 93 assertions). No offline data store, offline attendance
capture/conflict sync, push notifications or native wrapper exists.

### Public site — Verified
`PublicSiteController`; tests cover active-only listing, inactive 404, certificate
verification, public announcements visibility (in `StudentRecordsAndAnnouncementsTest`) and
course-certificate verification (in `LmsDiscussionsAndCertificatesTest`).

### Automated backups — Verified
`DatabaseBackupCommand` (`db:backup`, daily 01:30), `FilesBackupCommand` (`backup:files`,
daily 01:45), `BackupVerifyCommand` (`backup:verify`), `BackupDecryptCommand`
(`backup:decrypt FILE --output=FILE [--force]`), `RestoreFilesBackupCommand`
(`backup:restore-files --target= --force`), `BackupFileService`, `Platform\BackupController`
+ `platform/backups/index.blade.php`, `config/backup.php`, schedules in
`routes/console.php`. Pass 21 switches backup encryption to authenticated `IEMSENC2`
AES-256-GCM frames (magic + random 12-byte base nonce; up to 1 MiB frames of 4-byte length +
final flag + ciphertext + 16-byte tag; per-frame nonce and AAD covering magic/base
nonce/index/final flag/length; key from `BACKUP_ENCRYPTION_KEY`/`APP_KEY`), while legacy
`IEMSENC1` AES-256-CBC archives remain readable for decryption. `db:backup` encrypts
MySQL/MariaDB `.sql` and SQLite dumps by default into `.sql.enc`/`.sqlite.enc` with
`.sha256` sidecars; `--no-encrypt` or `BACKUP_DB_ENCRYPT=false` writes plain dumps; temporary
plaintext dumps are deleted on success/failure and a missing key fails before any artifact or
audit row. Any tampering with ciphertext/tag/header/nonce or wrong key, reordering,
truncation or trailing data fails authentication with no partial output. Database tests:
`DatabaseBackupTest` (12 tests / 133 assertions: encrypted SQLite default + sidecar + audit
payload including pass 33 off-site upload of dump and `.sha256` sidecar under
`BACKUP_OFFSITE_DATABASE_PATH` with matching content/hash and `system.backup_uploaded` audit,
`--no-offsite` skipping, missing-disk failure preserving the local backup and auditing
`system.backup_offsite_failed`; decrypt round-trip/integrity, overwrite guard, plain
`--no-encrypt`/config off, missing-key cleanup, mixed-format retention pruning,
tamper/wrong-key/truncation/trailing-data/malformed verify/decrypt failures, streaming large
files/legacy `IEMSENC1` readability, empty-file authenticated frame, in-memory refusal,
`--keep` validation); the local MariaDB
`mysqldump` encrypted path was exercised manually in pass 20 against MariaDB 10.11 under
`IEMSENC1` (254,696-byte `.sql.enc` verified by `backup:verify --checksum` and decrypted to a
readable 254,667-byte dump); `IEMSENC2` uses the same dump/verify/decrypt flow covered by
automated tests. Files tests: `FilesBackupTest` (3 tests / 69 assertions: encrypted
`.zip.enc` with `IEMSENC2` header, SHA-256 sidecar, 4-file archive including `.env`,
retention pruning, off-site upload via `Storage::fake`, verify, restore drill with overwrite
guard and zip-slip rejection, platform-only `backups.manage` screen list/download/audit
including `.sql.enc`, forbidden school roles and role-without-permission). Off-site upload
uses the shared `BackupOffsiteUploader` with any configured Laravel filesystem disk
(`BACKUP_OFFSITE_DISK`), covering both `db:backup` (`BACKUP_OFFSITE_DATABASE_PATH`, default
`backups/database`, `--no-offsite` to skip) and `backup:files` (`BACKUP_OFFSITE_PATH`, default
`backups/files`); a real remote bucket was not exercised (K-43). Legacy `IEMSENC1` archives
still lack an authenticated MAC, key loss makes backups unrecoverable and database restore
remains manual (K-60). Pass 46 made the in-memory SQLite refusal test explicitly select the
`sqlite` `:memory:` connection and restore the prior default, keeping `DatabaseBackupTest` at
12 tests / 133 assertions when the suite runs on MariaDB.

### CI workflow and MariaDB database verification — Verified (pass 46)
`.github/workflows/ci.yml` runs four PHP 8.3 jobs on push to main/master, pull request and
manual dispatch: `tests` (SQLite full suite), `database` (`mariadb:10.11` service with
`healthcheck.sh --connect --innodb_initialized`, `pdo_mysql`/`mysqli`, application key,
`php artisan migrate:fresh --seed --force`, `php artisan migrate:status`, and
`php artisan test --compact` against MariaDB via `DB_CONNECTION=mariadb`, `DB_HOST=127.0.0.1`,
`DB_PORT='3306'`, database/user `iems`), `lint` (Pint `--test`) and `static` (Composer
validate, `php -l`, route/view cache compile). GitHub Actions run `51110008801` on commit
`050d9db` passed all four jobs (`tests` 280/6322, `database` MariaDB migrations/seeders +
280/6322, `lint`, `static`). Local MariaDB verification completed all 24 migrations, 91
tables, 87 permissions and 17 roles in pass 46 (`migrate:fresh` timed out after 16
migrations on slow XAMPP DDL; dropping the partial `staff_attendance_locks` table then
running `migrate --force` + `db:seed --force` finished the remaining migrations and seed).
Pass 47 run `51117215885` on commit `167d3a3` also passed all four jobs (`tests`
284/6437 on SQLite, `database` MariaDB migrations/seeders + 284/6437, `lint`, `static`).
Pass 48 run `51122509553` on commit `d5190b8` also passed all four jobs (`tests`
288/6566 on SQLite, `database` MariaDB migrations/seeders + 288/6566, `lint`, `static`).
Pass 49 run `51227228758` on commit `c33c0c1` also passed all four jobs (`tests`
292/6818 on SQLite, `database` MariaDB migrations/seeders + 292/6818, `lint`, `static`);
local MariaDB applied `2026_12_23_020656_create_report_definitions_table`, rolled it back
(step 1) and re-applied it, then re-seeded 25 migrations, 92 tables, 88 permissions and 17
roles. Pass 50 run `51234301313` on commit `87d17e4` passed all four jobs (`tests`
295/6953 on SQLite, `database` MariaDB migrations/seeders + 295/6953, `lint`, `static`);
local MariaDB applied `2026_12_23_025535_add_delivery_settings_to_report_definitions_table`,
rolled it back (step 1) and re-applied it, re-ran `AccessControlSeeder` and confirmed 26
migrations, 92 tables, 88 permissions and 17 roles. Pass 51 run `51335504811` on commit
`b97744a` passed all four jobs (`tests` 299/7128 on SQLite, `database` MariaDB
migrations/seeders + 299/7128, `lint`, `static`); local MariaDB applied
`2026_12_23_123141_create_finance_adjustments_table`, rolled it back (step 1) and re-applied
it, re-ran `AccessControlSeeder` and confirmed 27 migrations, 93 tables, 89 permissions and
17 roles. Maintenance pass 52 run `51397849239` on commit `cba2ed3` passed all four jobs
(`tests` 299/7145 on SQLite, `database` MariaDB migrations/seeders + 299/7145, `lint`,
`static`); the local-only `AbadirSecondarySchoolSeeder` was run twice on local MariaDB with
unchanged counts and seeded-data HTTP smoke checks verified student/parent/teacher/librarian
pages, privileged 2FA redirects and cross-role 403 denials. Feature pass 53 run `51539318724`
on commit `42e43ee` passed all four jobs (`tests` 315/7901 on SQLite, `database` MariaDB
migrations/seeders + 315/7901, `lint`, `static`); local MariaDB applied, rolled back
(step 1) and re-applied `2026_12_24_040600_add_exam_paper_and_lms_packages_tables`, confirming
28 migrations, 95 tables, 89 permissions and 17 roles. Feature pass 54 run `51546954713`
on commit `dc6f0ca` passed all four jobs (`tests` 320/9691 on SQLite, `database` MariaDB
10.11 migrations/seeders + 320/9691, `lint`, `static`); no schema change (still 28
migrations, 95 tables, 89 permissions, 17 roles). Feature pass 55 run `51639304688` on commit
`df8ffa4` passed all four jobs (`tests` 331/9994 on SQLite, `database` MariaDB 10.11
migrations/seeders + 331/9994, `lint`, `static`); no schema, route, permission, role,
schedule, config/env or dependency changes (still 28 migrations, 95 tables, 89 permissions,
17 roles). Feature pass 56 was verified locally only so far (`tests` 336/10131 across 58
classes on SQLite; CI run 51838485917 passed all four jobs); no schema/route/permission/dependency
changes (still 28 migrations, 95 tables, 89 permissions, 17 roles). Feature pass 57 was
verified locally (`tests` 338/10272 across 59 classes; 29 SQLite-verified migrations, 95
tables), feature pass 58 was verified locally (`tests` 343/10490 across 60 classes; 386
routes, 29 migrations, 95 tables, 89 permissions, 17 roles), feature pass 59 was verified
locally (`tests` 351/10741 across 61 classes; 390 routes, 30 SQLite-verified migrations, 96
tables, 89 permissions, 17 roles; migration fresh/rollback/re-apply and fresh temp DB), and
feature pass 60 was verified locally and in CI (`tests` 362/11032 across 63 classes on SQLite
and MariaDB 10.11; 393 routes, 30 migrations, 96 tables, 89 permissions, 17 roles; no schema
change). CI run 51895385805 (commit `e179dd5`) passed all four jobs including MariaDB 10.11;
CI run 51838485917 (commit `641ede4`) passed all four jobs for passes 56-59. Feature pass 61
was verified locally (`tests` 371/11425 across 64 classes on SQLite; 396 routes, 31
migrations = 28 application + 3 framework, 96 tables, 89 permissions, 17 roles, 146 Blade
views, 78 controllers; migration verified on SQLite fresh/rollback/re-apply and a fresh
MariaDB 10.11 temporary database dropped afterward; `RegressionServiceTest` 7/176,
`ComparativeAnalysisTest` 4/189, stabilized `StudentPerformanceMonitoringTest` 4/109). Its
CI fix migration `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php`
widened `predictions.split` for forecast labels (32 migrations = 29 application + 3
framework, 96 tables), and CI run 51942463574 on commit `d8da04c` passed all four jobs.
Feature pass 62 was verified locally (`tests` 376/11740 across 65 classes on SQLite; 403
routes, 33 migrations = 30 application + 3 framework, 97 tables, 89 permissions, 17 roles,
82 models, 37 factories, 151 Blade views, 80 controllers; migration verified on SQLite
fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database dropped afterward;
`MonitoringEvaluationTest` 5/260, `IndicatorsAndAccountManagementTest` 3/97,
`AccessibilityTest` 17/1878, `SecurityHeadersTest` 13/487) and CI run 51948576654 on commit
`6cb7415` passed all four jobs. Feature pass 63 was verified locally only so far (`tests`
384/11890 across 66 classes on SQLite; 405 routes = 347 web + 55 API v1 + 2 callbacks + 1
CSP report, 34 migrations = 31 application + 3 framework, 98 tables, 89 permissions, 17
roles, 83 models, 37 factories, 151 Blade views, 80 controllers; migration verified on
SQLite fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database dropped
afterward; `AttendanceOfflineSyncTest` 8/107, `OpenApiSpecificationTest` 5/1831,
`ClientSdkTest` 3/66, `PwaBaselineTest` 5/94). Feature pass 64 was verified locally
(`tests` 388/12192 across 67 classes on SQLite; 405 routes, 34 migrations = 31 application +
3 framework, 98 tables, 89 permissions, 17 roles, 83 models, 37 factories, 151 Blade views, 80
controllers; `ResponsiveTablesTest` 4/302; `node --check public/assets/app.js` passed; no
schema/route/permission changes). Feature pass 65 was verified locally (`tests` 392/12467
across 68 classes on SQLite; 405 routes, 34 migrations = 31 application + 3 framework, 98
tables, 89 permissions, 17 roles, 83 models, 37 factories, 153 Blade views, 80 controllers;
`OnboardingAndEmptyStatesTest` 4/267; `vendor/bin/pint --dirty --format agent` clean,
`view:cache`/`view:clear` passed, strict UTF-8 scan and `git diff --check` clean; no schema/
route/permission/role/schedule/dependency/config/env changes). Feature pass 66 was verified
locally (`tests` 396/12550 across 69 classes on SQLite; 406 routes = 348 web + 55 API v1 + 2
callbacks + 1 CSP report, 34 migrations = 31 application + 3 framework, 98 tables, 89
permissions, 17 roles, 83 models, 37 factories, 153 Blade views, 80 controllers;
`BulkActionsTest` 4/73; `vendor/bin/pint --dirty --format agent`, `node --check
public/assets/app.js`, `view:cache`/`view:clear` and `git diff --check` clean; no schema/
permission/role/schedule/dependency/config/env changes; automated local Chrome verification of
marks staging + save, attendance staging controls and invoice bulk due-date update +
persistence with demo database restored afterward). CI run 52077830154 on follow-up commit
`58be45a` passed all four jobs including MariaDB 10.11 covering passes 63-66 (the follow-up
fixed a random factory academic-year collision in `OnboardingAndEmptyStatesTest`). Feature
pass 67 was verified locally (`tests` 402/12922 across 70 classes on SQLite; 406 routes =
348 web + 55 API v1 + 2 callbacks + 1 CSP report, 34 migrations = 31 application + 3
framework, 98 tables, 89 permissions, 17 roles, 83 models, 37 factories, 155 Blade views, 80
controllers; `DarkModeTest` 5/229, `AccessibilityTest` 18/2023, `PwaBaselineTest` 5/99;
`pint`, `node --check public/assets/theme.js`, `public/assets/app.js`, `public/sw.js`,
`view:cache`/`view:clear` and `git diff --check` clean; no schema/route/permission/role/
schedule/dependency/config/env changes; automated local Chrome verification of light/dark
tokens, toggle persistence/system fallback, offline dark CSS, public/auth/error/parent-portal
pages, SVG/Chart.js refresh, keyboard activation and 375 px overflow with demo DB restored
afterward; code commit `bacddfa` pushed to `origin/main` and CI run 52085426243 on commit
`ffb8cb8` passed all four jobs including MariaDB 10.11). Feature pass 68 was verified in CI
run 52098582400 on commit `9e41cd1` (all four jobs including MariaDB 10.11; local suite
409/13033 across 71 classes on SQLite; 409 routes = 351 web + 55 API v1 + 2 callbacks + 1
CSP report, 35 migrations = 32 application + 3 framework, 99 tables, 89 permissions, 17
roles, 84 models, 38 factories, 156 Blade views, 81 controllers; `PdfExportTest` 7/106;
migration applied on local MariaDB; `php artisan pdf-exports:prune --dry-run` reported 0
expired records/files; `pint`, `view:cache`/`view:clear` and `git diff --check` clean; no
JS/assets changed; no new permissions/roles/dependencies/config/env keys and no API
v1/OpenAPI/SDK change). Feature pass 69 was verified locally (tests 417/13231 across 73
classes on SQLite; 410 routes = 352 web + 55 API v1 + 2 callbacks + 1 CSP report, 35
migrations/99 tables/84 models/38 factories/157 Blade views/81 controllers; no schema/
permission/role/dependency/config/env/API change; `DemoSchoolSeedersTest` 2/90,
`ResultRosterExportTest` 5/69, `AttendanceAnalysisTest` 8/183; local MariaDB seeded for both
schools; `pint`, `view:cache`/`view:clear` and `git diff --check` clean), and CI run
`52752073745` on commit `5df1723` (code commit `4f96dac`) passed all four jobs including
MariaDB 10.11. Feature pass 70 was verified locally (tests 418/13298 across 73
classes on SQLite; 410 routes = 352 web + 55 API v1 + 2 callbacks + 1 CSP report, 35
migrations/99 tables/84 models/38 factories/158 Blade views/81 controllers; no schema/
permission/role/dependency/config/env/API change; `CustomReportBuilderTest` 5/
292; `pint`, `view:cache`/`view:clear` and `git diff --check`
clean), pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11.
Feature pass 71 was verified locally (tests 420/13396 across 73 classes on SQLite; 410 routes
= 352 web + 55 API v1 + 2 callbacks + 1 CSP report, 36 migrations (33 application + 3
framework)/99 tables/84 models/38 factories/158 Blade views/81 controllers; no route/
permission/role/schedule/dependency/config/env/API change; `CustomReportBuilderTest` 6/370
and `ReportDeliveryTest` 4/152; migration 36 applied/rolled back/re-applied on local
MariaDB; `pint`, `view:cache`/`view:clear` and `git diff --check` clean), and pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11.
Feature pass 72 was verified locally (tests 421/13520 across 73 classes on SQLite; 410 routes
= 352 web + 55 API v1 + 2 callbacks + 1 CSP report, 36 migrations (33 application + 3
framework)/99 tables/84 models/38 factories/158 Blade views/81 controllers; no route/
permission/role/schedule/migration/dependency/config/env/API change; `CustomReportBuilderTest`
7/488; `pint`, `view:cache`/`view:clear` and `git diff --check` clean), and pass 72 CI run
`52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four jobs including
MariaDB 10.11.
Real browser PWA/offline behavior, real-device mobile-table visual/keyboard/screen-reader
checks, empty-state illustration/onboarding checklist visual/keyboard/AT checks, bulk-action
physical-device/touch/screen-reader checks, physical-device/screen-reader dark-mode checks,
manual real-browser click-through and real database-queue worker end-to-end PDF generation
checks, manual Excel/LibreOffice/Google Sheets/PDF/HTML review of custom-report exports and
formatted snapshot/delivery artifacts and manual WCAG/PDF audits still require manual
verification.

## 3. Blocked items (external dependencies)

| Item | Why blocked | What is honest today |
| --- | --- | --- |
| Real SMS sending | No Ethio telecom/Afromessage credentials or authorization letter | Outbox rows become `pending_configuration` with the reason; `sms_logs` records a `none` provider attempt; sandbox mode gives `sandbox_accepted` with no network call and is clearly labelled as sandbox |
| Live SMS provider payload/signature formats | Awaiting official provider API documentation | Signed delivery receipt route and shared HMAC (`X-IEMS-Signature`) work and are tested locally with fixtures/commands; provider-specific adapters must override signature/parse rules when documents arrive |
| Live Telebirr/CBE Birr/eBirr | No merchant credentials, no callback URL registration, official wire specs pending | Payments remain `pending` until a finance officer verifies; sandbox driver/initiation/callback/reconciliation simulation works locally; live `HttpPaymentGateway` is a generic contract-ready adapter |
| Payment reconciliation against real provider | Needs live provider verify API credentials | `payments:reconcile` scheduled hourly at :15; sandbox reports `sandbox_no_ledger`; live findings are flagged in audit only and never change status |
| Real SMTP delivery / real remote off-site storage | No SMTP credentials or storage bucket in this environment | Transport honesty, retries and `Mail::fake()` sending are tested; off-site upload for both database dumps and files archives tested with `Storage::fake`; configure `MAIL_*`, `BACKUP_OFFSITE_DISK` and `BACKUP_OFFSITE_DATABASE_PATH`/`BACKUP_OFFSITE_PATH` to enable live delivery/copies |

## 4. Verification commands

```powershell
php artisan test --compact
php artisan route:list --except-vendor          # 436 routes: 378 web + 55 API v1 + 2 callbacks + 1 CSP report
php artisan route:list --path=api --except-vendor
php artisan schedule:list                        # db:backup (encrypted dumps), backup:files, library:accrue-fines 02:00, audit:prune 02:15, payments:reconcile, sms:dispatch-scheduled every minute, sanctum:prune-expired 02:30, pdf-exports:prune 02:40, reports:run-scheduled 02:45
php artisan pdf-exports:prune --dry-run
php artisan sandbox:configure --help
php artisan sms:simulate-delivery --help
php artisan sms:dispatch-scheduled --help
php artisan library:accrue-fines --help
php artisan payments:simulate-callback --help
php artisan payments:reconcile --help
php artisan view:cache
vendor/bin/pint --format agent
php -l app/Services/AttendanceAlertService.php  # spot check
```

## 5. What "Verified" does not mean

- It does not mean performance-tested at scale.
- It does not mean visually audited on every browser (Bootstrap layout is responsive but
  manual QA remains).
- It does not mean provider integrations were live-tested; live SMS/payment credentials are
  still pending (sandbox drivers and signed callback simulations are tested locally).
- It does not mean every unexercised route is tested — see `TESTING_REPORT.md` §5.
- Pass 59 refund-policy settings are configuration metadata and refunds remain administrative
  records against verified payments; revenue-share figures are report-only display amounts
  (no payout ledger). Pass 60 attendance reports and exports reflect recorded registers only;
  late arrivals remain separate from present counts while counting as attended for the rate;
  thresholds are configuration-driven defaults and follow-up flags are indicators, not
  disciplinary actions. Pass 61 regression predictions are advisory estimates from published
  historical records only (approximate intervals are ±1.96 × test RMSE, not formal prediction
  intervals) and never independently determine admission, promotion, retention, punishment or
  graduation; comparative analysis reports observed indicators and excludes progression when
  a term is selected. Pass 62 M&E indicators are computed from recorded data only:
  performance thresholds are configuration-driven indicator statuses (not automatic
  sanctions or decisions), indicator definitions map to fixed computed metrics rather than
  arbitrary formulas, retention/dropout use academic-year enrolment status (dropout is a
  transferred + withdrawn proxy), and school performance is an unweighted mean of available
  observed percentage rates. Pass 63 offline attendance sync is conflict-safe and idempotent
  server-side (409 conflict codes with current server session, replay/conflict submissions
  retained, 422 validation not persisted), but the browser queue uses `localStorage` only,
  requires the mark page to already be open (the service worker never caches API or
  authenticated HTML), is per-device/per-account, and real browser offline/PWA/service-worker
  behaviour remains a manual verification item. Pass 64 mobile-first tables stack labelled
  rows as cards below 768 px and provide focusable horizontal scroll regions as progressive
  enhancement; CSS/JS static and rendered-markup tests pass, but real-device visual, keyboard
  and screen-reader verification remains a manual item. Pass 65 empty-state illustrations are
  decorative and hidden from assistive technology; the onboarding checklist only shows setup
  steps the signed-in user can manage, computes completion directly from school-scoped records
  and hides itself when no permitted steps remain or all visible steps are complete. Its
  service/dashboard and static/rendered-markup tests pass, but real browser/device visual,
  keyboard and assistive-technology verification remains a manual item. Pass 66 bulk marks/
  attendance staging is client-side inside the existing save/offline-sync forms (not persisted
  until saved), while invoice bulk due-date updates are server-side, restricted to
  `unpaid`/`partial` invoices, reject paid/cancelled selections atomically and never change
  balances or statuses; automated local Chrome covered marks staging + save, attendance staging
  and invoice bulk due-date persistence, but attendance save persistence stayed test-covered
  because the local demo DB had pending pass 63 migrations, and physical-device/touch and
  screen-reader checks remain manual. Pass 67 dark mode uses Bootstrap `data-bs-theme` with
  a CSP-safe external early script, stored/system/print/offline tokens and theme-aware
  Chart.js/SVG colours; automated local Chrome checked light/dark rendering, persistence,
  chart refresh and contrast, while physical-device and actual screen-reader verification
  remain manual. Pass 68 queued PDF exports require a running queue worker and were not
  manually verified end-to-end with a real database queue/browser; pass 69 roster XLSX
  workbooks and pass 70 custom-report XLSX/PDF/HTML exports are structurally tested only
  (manual Excel/LibreOffice/Google Sheets and PDF/HTML visual/accessibility review remains
  K-66/K-67), and pass 71 formatted snapshot/scheduled-delivery artifacts are likewise
  structurally tested only with manual review and live SMTP/off-site/queue-worker delivery
  verification outstanding (K-68); pass 72's additional library/staff report sources reuse
  those same export/snapshot/delivery paths and limits; pass 79 duplicate detection, merge and
  archived-profile UI are automated-test-verified only and a manual multi-tab/browser merge drill
  remains outstanding; pass 80 XLSX student import/template parsing is structural/reader-tested
  only and a manual Excel/LibreOffice/Google Sheets review remains outstanding (K-70); pass 81
  dedicated guardian directory/management UI is automated-test-verified only and a manual
  browser/screen-reader walkthrough remains outstanding (K-71). Live
  SMS/payment/SMTP/off-site credentials, manual WCAG/PDF audits, real-volume tuning and
  restore drills remain outstanding non-code items.
