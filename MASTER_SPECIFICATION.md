# IEMS — Master Specification

Version: 1.0
Status: Implemented core (see `MODULE_IMPLEMENTATION_STATUS.md` for per-module truth)
Last updated: 2027-01-02 (feature pass 81 - dedicated parent/guardian management)

## 1. Vision

Provide Ethiopian secondary schools (Grades 7–12) with a single, auditable platform that
replaces disconnected spreadsheets and paper registers. The platform must:

1. Keep **one authoritative student identity** across school management, LMS and analytics.
2. Enforce **school-level data isolation** for every tenant-facing operation.
3. Give school leadership **honest, live monitoring and evaluation** data instead of
   static or invented dashboards.
4. Automate high-value communication (absence alerts to guardians) without ever claiming
   a message was delivered when it was not.
5. Support the country's payment reality: bank transfer / Telebirr / CBE Birr / eBirr
   references recorded by staff and verified manually, with adapters ready for live
   provider integration.

## 2. Personas

| Persona | Needs |
| --- | --- |
| Platform super administrator | Register schools, switch context, monitor all schools, platform reports |
| School administrator | Configure the school, manage users/roles, oversee every module |
| Principal / vice principal | Dashboards, approvals, promotion decisions, reports |
| Academic director / registrar | Structure, admissions, guardians, enrolment, timetables |
| Teacher / instructor | Assigned sections, attendance, marks, LMS content and grading |
| Examination officer | Exam lifecycle, approval, publication, item analysis |
| Finance officer | Fee structures, invoices, payment verification, receipts, finance reports |
| HR officer / librarian / ICT admin | Staff, library materials and physical library catalogue/circulation, settings/integrations/audit |
| Student | Portal: courses, results, attendance, invoices, payment submission |
| Parent / guardian | Portal: children's results, attendance, invoices, payment submission |
| Public visitor | School directory, school page, certificate verification |

## 3. Functional scope

### 3.1 Platform and tenancy

- Register a school with code, profile, contacts and first administrator.
- Provisioning atomically creates: school, administrator, role assignment, default grading
  scale, absence SMS template and audit entry.
- Unique school code and slug; administrators receive a temporary password and must change
  it at first login.
- Platform administrators operate either platform-wide or inside an explicitly selected
  school context (`active_school_id`).
- Every tenant table carries `school_id`; reads and writes are automatically scoped.

### 3.2 Academic structure (Grades 7–12)

- Academic years (one current per school) and terms (ordered, one current).
- Grade levels with numeric level, sections per grade, classrooms, subjects per grade
  (code, credit, max/pass marks).
- Timetable periods and per-section timetable sessions. Timetable substitution requests
  (F-29, pass 14): pending or assigned cover for a dated weekday session with a regular
  teacher, with duplicate-session/date rejection and substitute conflict checks against
  regular periods and other same-date substitutions, audited and tenant-scoped.
- Teachers and staff records linked optionally to system users.

### 3.3 Admission and guardians

- Admission captures demographics, socio-demographic JSON, support needs and previous
  schooling.
- Permanent student numbers generated from a configurable format
  (`{CODE}-{YEAR}-{SEQ:N}`) with a locked, incrementing sequence.
- Duplicate detection (name + date of birth) requires explicit confirmation.
- Guardian records with relationship, primary/emergency flags, phone verification state.
- Dedicated parent/guardian management (pass 81): school-scoped guardian directory and
  profile (`guardians.view`) plus create/edit, phone verify/unverify, parent-portal account
  provisioning and student link/unlink actions (`guardians.manage`) preserving existing
  student guardian routes. Guardians remain globally shared by phone (creation refuses a
  duplicate global phone and directs staff to the existing directory); visibility and
  actions are scoped through `student_guardians` links to current-school students, including
  soft-deleted/merged students for review. Contact data is normalized/validated, phone
  changes reset verification, verification/account provisioning are idempotent and audited,
  archived/merged links are review-only, and portal accounts require a current active
  student link.
- Student CSV/Excel import wizard (F-28; pass 13, Excel support pass 80): upload a CSV, TXT
  or Excel (`.xlsx`) file for an academic year, map columns to student fields (with header
  alias suggestions), dry-run preview with per-row validation and section capacity checks,
  download an error report and confirm importing only valid rows; the legacy direct import
  endpoint remains available and delegates to the same service. Downloadable CSV and XLSX
  templates use the same headers/example. `.xlsx` files are read dependency-free through
  `XlsxReaderService` (first worksheet, shared/inline/formula strings, sparse cells, date
  formats) and normalized into the same CSV import pipeline; temporary uploads are private to
  the school and uploading user, and imports are audited with their `source_format`.
- Guardians CSV import wizard (pass 48): upload a CSV, map columns to `student_number`,
  `full_name` and `phone` plus optional guardian fields, preview validated rows without
  writing, download row errors as CSV and confirm linking guardians to active same-school
  students through `StudentAdmissionService::linkGuardian()` (existing guardians are reused
  by phone, the first guardian is primary, and imported guardians remain unverified). The
  batch is audited (`guardian.imported`) and temporary uploads are private to the school
  and uploading user.
- Student portal accounts use the student number as username; parent accounts are created
  from a linked guardian. Both are flagged `must_change_password`.
- A guardian receives automatic absence SMS only when `phone_verified_at` is set.

### 3.4 Attendance

- Registers per section/subject/date with present, absent, late, excused statuses.
- Teachers may only mark assigned section/subject; privileged roles may mark any.
- Registers can be locked; later changes require an approval workflow.
- Correction requests record old/new status, reason and reviewer; approval updates the
  record and either cancels a pending absence alert (non-absent) or queues one (absent).
- Attendance reports per period, per section, per student (expanded in pass 60, section 3.48):
  daily, weekly, monthly, term, annual and custom periods; present/late kept separate while
  both count as attended (`rate = (present + late) / total`, `absence_rate = absent / total`);
  subject/section/grade/school absenteeism breakdowns; configurable per-school follow-up
  thresholds (defaults 75% attendance / 20% absence / 3 consecutive absence days, `0`
  disabling the streak trigger); follow-up student lists with reasons; accessible daily and
  period trend charts with data tables; guarded CSV and PDF downloads; multi-school
  comparison on platform reports.
- Offline capture and conflict-safe sync (pass 63, section 3.51): the mark page queues a
  register in browser `localStorage` per school+user while offline/on network/5xx/auth
  failure and flushes it to `POST /attendance/sync` (web, `attendance.sync`) or
  `POST /api/v1/attendance/sync` (API, `api.v1.attendance.sync`), both sharing
  `AttendanceSyncService` under `attendance.mark`. Payload-hash idempotency replays matching
  submissions, returns HTTP 409 conflicts (`session_locked`, `session_changed`,
  `roster_changed`, `idempotency_conflict`) with `base_revision`/`server_revision`/
  `server_session` used to resolve stale edits, and retains conflict/failed queue entries for
  explicit discard rather than overwriting newer data. Session `revision` is incremented by
  web saves, locks, approved corrections and applied syncs; applied syncs upsert records
  transactionally, cancel pending absence alerts when absent is corrected and queue alerts
  after commit. The service worker still never caches API responses or authenticated HTML, so
  the mark page must already be open on the device; real browser offline/PWA/service-worker
  behavior requires manual verification.
- Mobile-first table patterns (pass 64, section 3.52): `.table-responsive` tables are
  progressively enhanced by `public/assets/app.js` with first-row header labels copied to
  `tbody`/`tfoot` cells, `iems-mobile-table` stacking under 768 px, `tfoot`/empty-row handling
  and overflow-derived keyboard-focusable scroll regions; non-JS/opted-out tables retain
  focused touch horizontal scrolling. All non-PDF web tables are wrapped, with the weekly
  timetable grid opted out via `data-no-mobile-table`. No schema, route, permission, role,
  dependency or config change; real-device visual/keyboard/screen-reader verification remains
  manual.
- Empty-state illustrations and onboarding checklist (pass 65, section 3.53): all 122 legacy
  empty-state blocks across 90 Blade views use the `<x-empty-state>` component with
  decorative `aria-hidden` inline SVG variants (no inline styles); the school dashboard
  shows a school-scoped, permission-filtered 7-step `SchoolOnboardingService` setup checklist
  card with an accessible progress bar, completion labels and safe action links, hidden when
  no permitted steps remain or all visible steps are complete. No schema, route, permission,
  role, dependency or config change; real browser/device visual/keyboard/AT verification
  remains manual.
- Bulk actions for marks, attendance and invoices (pass 66, section 3.54): marks and attendance
  stage selection-scoped changes inside their existing save forms (Set score/Mark absent with
  range validation; Apply status/Clear remarks with scoped `data-mark-all` change events),
  with live count/status regions and labelled checkboxes hidden on published/locked registers,
  while existing save/offline-sync persistence is unchanged. The invoice register adds a
  `finance.manage` bulk due-date form posting 1-200 distinct tenant-scoped `invoice_ids[]` and a
  today-or-later date to new web route `POST /finance/invoices/bulk` (`finance.invoices.bulk`),
  atomically rejecting paid/cancelled selections, updating only `due_date` transactionally and
  auditing `finance.invoices_bulk_due_date_updated`. No schema, permission, role, schedule,
  dependency, config or API change; automated local Chrome verified marks staging + save,
  attendance staging controls and invoice bulk due-date update + persistence, while attendance
  save persistence is covered by tests (local demo DB had pending pass 63 migrations) and
  physical-device/touch and actual screen-reader verification remain manual.
- Dark mode polish (pass 67, section 3.55): CSP-safe external `public/assets/theme.js` is
  loaded before CSS through `partials/theme-init` in all 7 HTML layouts and applies stored
  `iems.theme` or system `prefers-color-scheme` to `html[data-bs-theme]`; shared accessible
  `partials/theme-toggle` buttons update their label/tooltip/sun-moon icon, sync
  `meta[name="theme-color"]`, and expose `window.IemsTheme` chart refresh helpers.
  `public/assets/app.css` adds light/dark custom properties, dark Bootstrap palette and
  legacy utility overrides, white-panel exceptions, system-dark/offline fallback and print
  light overrides; parent SVG and all 8 Chart.js views follow theme tokens. The service
  worker cache moves to `v2` precaching `assets/theme.js`; `offline.html` remains script-free
  with `color-scheme: light dark`. Automated local Chrome verified light/dark behaviour,
  persistence, system fallback, charts, contrast and mobile overflow; physical-device and
  actual screen-reader verification remain manual.
- Queued PDF generation (pass 68, section 3.56): staff and linked-parent results views can
  request tracked `pdf_exports` rows for report cards and transcripts (parents report card
  only), generated by a queued `GeneratePdfExportJob` into private `local` storage with
  24-hour expiry, owner-only tenant-scoped downloads, honest queued/failed states and a
  daily `pdf-exports:prune` cleanup; legacy synchronous PDF routes remain, as do small
  synchronous finance receipts, library labels and attendance report PDFs.
- Second demo school and transcript-preparation roster exports (pass 69, section 3.57):
  local-only, production-guarded, idempotent Abadir and Aboker demo seeders share
  analytics-ready historical/current data; `GET /results/roster/export` provides
  filter-preserving synchronous Excel/PDF rosters for all filtered active students, using a
  dependency-free XLSX writer via PHP `ZipArchive` and a landscape roster PDF view.
- Custom report-builder XLSX/PDF/HTML exports (pass 70, section 3.58): the existing custom
  report export route accepts `format=csv|xlsx|pdf|html` (CSV default), reusing the validated
  filters, `reports.export` permission and `XlsxWriterService`; PDF and standalone HTML share
  a print-friendly landscape report template.
- Configurable custom-report snapshot and scheduled-delivery formats (pass 71, section 3.59):
  `report_definitions.snapshot_format` (`string(10)`, default `csv`; XLSX/PDF/HTML selectable)
  drives format-aware snapshot paths/downloads/audits and scheduled email/off-site delivery
  (extension, MIME, body, `.sha256` sidecar), clears stale snapshot/delivery state on format
  change, preserves CSV defaults/legacy fallback, and leaves routes, permissions, roles,
  schedules, dependencies, config/env and API v1/OpenAPI/SDK operations unchanged.
- Additional custom-report data sources (pass 72, section 3.60): the builder supports
  library circulation loans (title/loan status/borrowed date filters), staff attendance
  (staff/status/date filters) and staff leave (staff/leave type/status/overlapping date
  filters) with school-scoped validation/options, formatted columns/rows and tenant guards,
  reusing existing preview/export/snapshot/delivery paths.

### 3.5 Absence SMS

- One outbox row per absent student per session, with an idempotency key
  `absence:{school_id}:{student_id}:{date}:{session_id}:{subject_id|general}`.
- Template is per-school and configurable; placeholders include student, date, subject,
  grade, section and school.
- Delivery runs through a queued job. Statuses: `queued`, `processing`, `accepted`,
  `delivered`, `failed`, `cancelled`, `pending_configuration`.
- If no live provider is configured, the row becomes `pending_configuration` with the
  reason recorded — never `delivered`.
- Every attempt writes an `sms_logs` row (provider, HTTP status, request/response, error).

### 3.6 Examinations and results

- Exam types: continuous assessment, class test, quiz, assignment, midterm, final,
  practical, oral, other; max marks, pass marks, weight, date, duration, instructions.
- Marks entry per active student; absent students recorded explicitly.
- Exam marks CSV import wizard (pass 47): upload a CSV, map columns to `student_number`
  (or aliases), `roll_number`, `marks_obtained`, `absent` and `remarks`, preview validated
  rows without writing, download row errors as CSV and confirm importing only valid rows
  against the exam section's active roster. Existing marks are updated in place
  (`exam_id` + `student_id`) while preserving `entered_by`; locked or published exams block
  imports.
- Lifecycle: draft → submitted → approved → published → locked, with a `result_approvals`
  trail and audit entries. Marks cannot change after publication/lock.
- Item analysis: descriptive statistics (count, mean, median, SD, min, max) plus
  discrimination and point-biserial statistics when at least four students are marked and
  responses exist.
- Report cards and transcripts (PDF), certificates with unique verification numbers and a
  public verification page.
- Exam invigilation rosters (F-29, pass 14): active same-school teachers assigned as lead
  invigilator, invigilator or reliever with optional same-school classroom and notes; one
  lead per exam; duplicate teacher per exam rejected; warnings (non-blocking) when a teacher
  is also assigned to another exam on the same date; audited and tenant-scoped.
- Exam paper documents (pass 53): private upload/replace/download/delete of PDF, legacy
  DOC or DOCX papers (max 20 MB, `exam_paper` allow-list profile) under `exams/papers`,
  section/tenant authorisation, audit rows and streaming downloads with original name/MIME
  plus `nosniff`; removal/replacement deletes the old stored file after validation.
- Aiken multiple-choice question import (pass 53): paste text or upload UTF-8 `.txt`
  (`exam_aiken` profile, max 1 MB) with optional per-question marks; each block needs a
  question, at least two options and one `ANSWER: X` line; imports up to 500 questions in
  one transaction, continues existing numbering, reports structured per-question/line
  errors and writes nothing if any error exists; audited and section-authorised.

### 3.7 Promotion and graduation

- Per-student decision (`promote`, `repeat`, `graduate`) with generated proposal based on
  minimum average and minimum attendance thresholds.
- Decisions store criteria snapshots and can be recorded without applying, or applied to
  create the next-year enrolment (or graduation).
- Guardrails: published results required, target year must differ, target section must
  match the target grade, no promotion beyond the highest grade.

### 3.8 LMS

- Categories (nested), courses (code, price, free/paid, type, instructor, publish state).
- Modules, lessons (text/video/file), lesson progress per student.
- Materials library with downloads.
- Assignments with submissions, grading and feedback.
- Quizzes with questions, attempts, auto-marking for objective types.
- Discussions and internal messaging threads.
- Paid courses are gated by a paid `lms` category invoice. The school-wide LMS access fee
  defaults to 500 ETB and is configurable. Only **verified** payments count. Pass 59
  separates school fees from LMS billing and adds configurable fee lifecycle/policy fields
  (section 3.47): billing period, effective/due dates, grace/validity, renewal, suspension
  and refund policy, discounts, exemptions, optional-course pricing, compulsory-material
  preservation and access decisions based on active student/school, published grade-eligible
  course and enrolment. Optional/public paid courses can carry independent `optional_course`
  pricing; compulsory school-provided materials are never blocked by optional LMS fees.
- SCORM 1.2 (`.zip`) and H5P (`.h5p`) lesson packages (pass 53): one package per lesson,
  validated manifests/manifests and transitive H5P libraries, safe extraction through
  `allow_active_content` scanning, private storage and cleanup on replace/delete. Playback
  uses a sandboxed iframe (`sandbox="allow-scripts"`, no same-origin) with parent/iframe
  `postMessage`, server-built H5P integration from locally vendored MIT `h5p-standalone`
  3.8.2 (self-hosted, no CDN), and SCORM `window.API` state shim; runtime assets are served
  only via short-lived HMAC tokens bound to package/school/user and revalidate active user
  plus current manager/enrolment access. Progress is recorded only from actual runtime
  payloads in `lms_package_attempts`, marks `LessonProgress` complete only on real
  completion, never fakes completion and is audited. SCORM 2004 and external LRS/xAPI are
  not supported.
- Course publication approval (pass 57): draft/archived courses can be submitted by course
  managers/creators/instructors to `pending`; only `lms.courses.publish` reviewers
  (principal, academic director, wildcard admins; removed from instructor) can approve to
  `published`, reject back to `draft` with a required review note, or unpublish to
  `archived` while keeping enrolment records; approval metadata/notes, status filter, tenant
  guards and audits are recorded, and students only see published courses.
- Internal messaging recipient restrictions (pass 57): `MessageRecipientService` limits
  active same-school non-self recipients to authorized relationships (students -> assigned
  section/class teachers and enrolled-course instructors; teachers/instructors -> colleagues
  plus authorized students/guardians; parents -> children's teachers plus oversight staff;
  oversight roles school-wide); disallowed or inactive recipients are rejected, cross-school
  IDs ignored, non-participant oversight viewing is read-only and audited
  (`message.thread_oversight_viewed`), and replies remain participant-only.

### 3.8b Physical library (F-30, pass 15; pass 36 renewal/status/label-sheet extensions; pass 37 read-only APIs; pass 38 replacement fee and daily accrual)

- Catalogue of titles and physical copies (author, publisher, ISBN, category, shelf location,
  loan period, maximum renewals, daily fine, optional replacement fee), separate from LMS
  e-library materials.
- Barcodes are unique per school and case-normalized, or generated as
  `LIB-{SCHOOLCODE}-00001`; printable Code 128B barcode and QR (`IEMS:CP:{copyId}`) labels
  are generated without external packages, individually and as PDF label sheets for all
  copies or one title.
- Circulation issues an available copy to an active same-school student by barcode or QR
  payload, allows one active loan per title per student, tracks borrowed/due/returned/lost
  dates and overdue days, and is tenant-scoped and audited.
- Active loans that are not overdue may be renewed up to the title's configured maximum
  renewals (default 2, configurable 0-10), extending the due date from the current due date
  by the title loan period; returned, lost or overdue loans cannot be renewed.
- Staff may transition copies between `available`, `lost`, `damaged` and `withdrawn`; an
  on-loan copy can only be marked lost through this action, which closes the active loan as
  `lost` and invoices overdue late fines plus the title's optional `replacement_fee`
  (default 0) into one unpaid `library_fine` invoice. Lost copies can be restored to
  `available`.
- Late returns and lost-copy closures create or update one unpaid `library_fine` invoice
  per loan (`fine_per_day * days_late` plus replacement fee where applicable, `LIB-` number)
  through finance; the fine is never auto-verified and is settled only by normal finance
  payment verification. Titles with `accrue_fines_daily` enabled accrue overdue fines daily
  at 02:00 via `library:accrue-fines [--school=] [--dry-run]`; the linked invoice is updated
  in place and recalculated from verified payments only, with `library_loans.accrued_fine_days`
  tracking the last accrued day count. Copies with loan history cannot be deleted; titles
  with copies cannot be deleted.
- Pass 37 exposes read-only `/api/v1` endpoints: school-scoped catalogue titles/copies
  (`lms.view`), circulation loans with computed overdue/estimated-fine/renew fields and
  read-only linked fine invoices (`library.loans.manage`), and student/linked-child portal
  loan listings with an active/overdue/fine summary and ownership checks. Pass 38 adds
  `replacement_fee`/`accrue_fines_daily` to title resources and `accrued_fine_days` to loan
  resources. No payment collection is automated; see K-55.

### 3.9 Finance

- Fee types and fee structures per year/grade with due dates.
- Invoice generation for actively enrolled students; invoice categories: school fees, LMS,
  library fines, other.
- Payments are recorded with method, reference, provider transaction ID, payer phone and
  status `pending`. Only users with `finance.verify` may verify or reject.
- Verification assigns a receipt number and recalculates the invoice from verified
  payments only.
- Refunds and scholarships are recorded; refund approval and scholarship application are
  administrative records, not automatic ledger movements.
- Pass 51 adds explicit finance adjustment ledger records (section 3.40): auditable manual
  credit/debit entries and approved-refund/active-scholarship credit entries (`finance_adjust`,
  `/finance/adjustments`) with source caps, tenant validation and audit; entries never mutate
  payments, receipts, refunds, scholarships or invoice balances/status automatically.
- Finance reports: billed, collected, outstanding, collection rate, method breakdown.
  Pass 59 (section 3.47) separates finance reporting into mutually exclusive revenue streams
  (school fees, LMS access, optional course, registration, other), and adds discounts,
  scholarships, refund status/amounts, active exemptions, verified daily/monthly/annual
  transactions, recent receipts, school summary and optional admin/instructor revenue-share
  display (disabled by default, combined ≤100%, report-only).

### 3.10 Monitoring & evaluation

- School dashboard: enrolment, attendance rate, finance position, LMS activity, exam
  publication state, recent audit activity.
- Analytics: enrolment by grade/gender, attendance by month, published subject
  performance, finance by category, LMS engagement. Dashboard, API overview and reports
  index aggregates are cached per school and academic year (`ANALYTICS_CACHE_TTL`, default
  300 s; `0` disables) with a displayed computed time, a manual Refresh (`?refresh=1`) on
  all three surfaces, event-driven invalidation on normal Eloquent writes and a visible
  live-compute fallback when the cache store fails (passes 40-44; F-41 partial, K-63).
  CSV report exports remain streaming live/uncached. Pass 49 adds a custom report builder
  (section 3.38) with saved school-scoped definitions for students, attendance, finance and
  results, validated type-specific filters, dry-run previews, filtered streaming CSV
  exports and local scheduled CSV snapshots; pass 50 adds opt-in scheduled delivery of those
  snapshots by email CSV attachment and/or off-site disk upload with honest statuses and
  audits (section 3.39).
- Historical performance regression and prediction (pass 61, module 45, section 3.49):
  `RegressionService` builds a deterministic leakage-free historical student-period model
  from published examination marks with prior-only predictors (prior average, subject
  performance, attendance/absence, assignment completion/marks, LMS engagement, lesson
  completion, quiz performance and historical academic progress), temporal holdout when at
  least two target periods exist (deterministic student holdout fallback), OLS multiple
  linear regression with feature selection, train/test metrics, a held-out logistic
  pass/support classifier (threshold 50, skipped honestly when training classes are
  insufficient), training-only descriptive statistics/correlations/simple regressions,
  three-period trend/forecast analysis, student/level forecasts with approximate intervals
  (±1.96 × test RMSE, not formal prediction intervals), stored model metadata/validation
  method/limitations, refusal on insufficient or single-period data and advisory-only
  disclaimers (never independently determining admission, promotion, retention, punishment
  or graduation). Clearly labelled as a screening signal, not causation.
- School performance and comparative analysis (pass 61, module 46, section 3.49):
  `ComparativeAnalysisService` computes observed school-level indicators and comparisons
  across schools, grades, sections, subjects, courses, academic years and terms covering
  attendance, examination performance, student progression (excluded when a specific term is
  selected), LMS engagement and course completion, with interactive filters, accessible
  visualizations/data tables and honest no-data states; `GET /analytics/comparison` and
  `GET /platform/reports/comparison` render school and multi-school views, and
  `GET /platform/reports/predictions` shows each school's latest independently trained
  model's stored school-level forecast with an estimated-not-observed disclaimer.
- Educational indicators table for externally supplied indicators with explicit data
  quality flags; pass 62 adds calculation method, responsible unit, performance threshold
  and threshold direction fields.
- Educational M&E dashboard and configurable indicator definitions (pass 62, module 47,
  section 3.50): `IndicatorDefinition` holds the built-in 18-metric catalogue with school
  overrides/custom definitions, and `MonitoringEvaluationService` evaluates all 18
  indicators honestly by school/academic year/term/grade/section/subject with registration
  trend, threshold statuses and school-defined threshold disclaimers; `GET
  /analytics/monitoring`, `GET /platform/reports/monitoring` and `GET /indicators/definitions`
  plus definitions CRUD/restore expose the dashboard and management UI.
- Platform reports aggregate schools for super/multi-school administrators; CSV export for
  school reports. Pass 60 adds a date-range attendance/absence-rate and flagged-student
  comparison per school (default last 30 days, reversed dates swapped).
- Student academic performance monitoring (pass 60, section 3.48): filterable/paginated
  student list (`/analytics/students`) with selected-year averages and attendance, and an
  individual dashboard (`/analytics/students/{student}`) combining approved/published subject
  results, examination scores, term and annual averages, attendance/absenteeism and streaks,
  assignment completion, LMS activity/course progress, enrolment history, promotion
  decisions, multi-year/multi-term historical comparisons and an accessible trend chart with
  a data table.

### 3.11 Portals and public site

- Student portal: enrolled courses and LMS fee status, results by year/term, attendance,
  invoices with payment submission (pending verification).
- Parent portal (pass 58): children list and child profile with parent-visible contact and
  enrollment details, results by validated year/term and downloadable report-card PDFs,
  attendance/absence history with status filter, server-rendered accessible performance
  graphs, timetable, assignment completion, LMS learning engagement, learning
  resource/e-library access summaries and physical library loans, payment obligations and
  history (invoices with pending-only manual/online payment submission), school
  announcements, teacher communication links and school contacts, guardian SMS notification
  history and in-app notification status; every child route checks the guardian-student link
  and tenant, audits `portal.parent.child_accessed`, returns 403 for unrelated children and
  404 for cross-school/unknown children or invalid report-card periods, and parent/student
  credentials remain separate.
- In-app notification inbox for all signed-in users (bell with unread badge, list/unread
  filter, mark read/read-all, safe internal deep links). Notifications are created for
  absences (linked student and guardian accounts), published announcements (audience and
  school scoped, excluding the author) and verified/rejected payments. In-app notifications
  use the framework `notifications` table only and never claim external delivery.
- Public home: active schools with student/teacher counts and public announcements.
- Public school page: profile, counts, announcements, public courses.
- Public certificate verification by verification number; explicitly states that it
  confirms the record, not the physical document.

### 3.12 Two-factor authentication (F-34, pass 16)

- Dependency-free RFC 6238 TOTP (SHA-1, 6 digits, 30-second period, ±1 timestep window)
  with QR/manual provisioning URI, plus 8 single-use recovery codes stored as bcrypt
  hashes in encrypted columns; secrets and recovery codes are never serialized.
- Privileged roles (`super_admin`, `multi_school_admin`, `school_admin`, `principal`,
  `vice_principal`, `academic_director`, `registrar`, `exam_officer`, `finance_officer`,
  `hr_officer`, `ict_admin`, plus any platform-scoped role) must enrol via the web profile
  before continuing; other roles may opt in. Privileged accounts cannot disable 2FA in the
  profile; an administrator with `users.manage` can reset another user's 2FA within tenant
  and platform-admin bounds, audited as `user.two_factor_reset`.
- Sign-in with 2FA enabled requires the password and then a throttled TOTP or recovery-code
  challenge (5 attempts/minute per user+IP) before any authenticated session, `auth.login`
  audit or `last_login_at` update; TOTP replay is rejected.
- API login requires `two_factor_code` when 2FA is enabled, refuses privileged accounts
  without 2FA (403), throttles failed verification (422, 5 attempts/minute per user+IP) and
  adds `two_factor_enabled`/`two_factor_enrollment_required` to user resources.
- Pass 28 credential/session lifecycle: admin password resets, admin 2FA resets and
  account suspension (status toggle or user update) revoke the target user's stored database
  sessions, rotate `remember_token` and revoke all Sanctum API tokens; profile password
  changes regenerate the current session, revoke all other database sessions, rotate the
  remember token and revoke all API tokens; disabling own non-privileged 2FA revokes API
  tokens while keeping the browser session; `EnsurePasswordIsCurrent` permits logout while a
  password change is pending.
- Pass 29 recovery-code regeneration: an enabled account can replace its 8 recovery codes
  via `POST /profile/two-factor/recovery-codes` after confirming the current password plus
  a valid TOTP or remaining recovery code; failures are throttled at 5 attempts/60 s per
  user+IP (`two-factor-regenerate:`). Previous codes stop working immediately, the TOTP
  secret is unchanged, the new codes are flashed once, and success/failure is audited
  (`auth.two_factor_recovery_codes_regenerated`/`auth.two_factor_recovery_codes_regenerate_failed`).
- No new permissions or roles. Limitations: web-only enrolment, no WebAuthn/push factor
  (K-56); enabling 2FA leaves existing API tokens intact (subsequent API calls enforce
  TOTP), while disabling it or an admin reset revokes them as above.

### 3.13 Audit log export and retention (F-36, pass 17; row cap/cursor pass 30)

- The audit screen (`/audit`, `audit.view`) allows explicit-role holders with
  `audit.export` (`multi_school_admin`, `principal`, `ict_admin`, plus wildcards) to export
  the filtered trail as a UTF-8 CSV at `GET /audit/export` (throttled `exports` 10/min).
  Columns: `When`, `Actor`, `Actor email`, `Action`, `Description`, `Target type`,
  `Target ID`, `School`, `IP address`, `Old values`, `New values`.
- Export honours the screen filters (`action`, `user_id`, `from`, `to`, `q`) and tenant
  isolation: school users export only their school; platform administrators export all
  schools. The snapshot excludes its own export audit
  row; exports are audited as `audit.exported`. Text cells starting with `=`, `+`, `-`, `@`,
  tab or carriage return are prefixed with `'` to neutralise spreadsheet formula injection.
- Pass 30 caps each export at `config('audit.export_max_rows')` from
  `AUDIT_EXPORT_MAX_ROWS` (default 10000, floored at 1) and supports cursor paging:
  optional `limit` (`1..cap`) and `after_id` (matching row id lower bound) are validated;
  rows are streamed in ascending id order up to `limit`. Responses carry
  `X-IEMS-Export-Limit`, `X-IEMS-Export-Truncated` (`true`/`false`) and, only when more
  rows remain, `X-IEMS-Export-Next-After-Id`; the snapshot upper bound is computed before
  the export itself is audited, and `audit.exported` records `limit`, `after_id`,
  `truncated` and `next_after_id` alongside the filters.
- `config/audit.php` sets `retention_days` from `AUDIT_RETENTION_DAYS` (default 365) and a
  fixed minimum of 30 days. `php artisan audit:prune` runs daily at 02:15, deletes entries
  older than the cutoff in 1,000-row chunks, supports `--dry-run`, `--days=` and `--force`
  (required to go below the minimum), and records `system.audit_pruned` with the cutoff,
  retention days and deleted count. Pruning is destructive and relies on database backups
  for forensic recovery.
- Limitations recorded as K-57: formula neutralisation prefixes rather than strips, pruning
  only runs while the Laravel scheduler runs and is recoverable only from backups, and
  exported CSVs contain sensitive PII.

### 3.14 File upload safety and scanning (F-38, pass 18; archive entry scanning pass 31)

- `config/uploads.php` defines named profiles (`student_photo`, `school_logo`,
  `library_material`, `lesson_material`, `assignment_attachment`,
  `assignment_submission`, `student_csv`) with allowed extensions, maximum size, disk and
  canonical MIME type per extension. `App\Rules\ValidUpload` delegates to
  `App\Services\UploadService`, which is used by both validation and storage.
- Every existing upload surface adopts the profiles: student admission/update photo and
  legacy CSV/Excel import (`StudentController`), CSV/Excel wizard analyze
  (`StudentImportController`, pass 47 `ExamMarkImportController` and pass 48
  `GuardianImportController`), school logo
  (`SettingsController`), LMS library
  material and lesson file (`LibraryController`, `CourseController`), assignment attachment
  and student submission (`AssignmentController`).
- Filenames reject path separators, control characters, leading dots, excessive length and
  blocked script/executable segments (such as `notes.php.pdf`). Content must match the
  extension: PDF header, image type via `getimagesize` (with a 40-million-pixel cap), OLE
  header for legacy Office, ZIP plus expected internal entry for `docx`/`pptx`/`xlsx`,
  readable ZIP for `zip`, `ftyp` box for MP4, and NUL-free UTF-8 text for CSV/TXT.
- `App\Services\UploadScanner` reads in chunks and rejects the EICAR test signature and
  embedded `<?php`/`<?=` script tags; blocked scans are audited as
  `security.upload_blocked`. Pass 31 also inspects ZIP and Office Open XML archive entries
  after decompression (see 3.24). Optional `UPLOAD_SCANNER_COMMAND` (with `{file}` placeholder)
  and `UPLOAD_SCANNER_TIMEOUT` run an external engine after built-in checks and fail closed
  on non-zero exit, timeout or execution error.
- Accepted files are stored under UUID filenames with their verified extension via
  `UploadService::store`; LMS material metadata stores the sanitized original name and
  canonical MIME type, and file replacement deletes the previous stored file only after the
  replacement validates and stores.
- No new routes, permissions or migration in pass 18 (catalogue remains 86 permissions / 17
  roles, 328 routes, 21 migrations, 91 tables). Tests: `FileUploadSafetyTest` (6 tests / 87
  assertions in pass 18; expanded to 8 tests / 121 assertions in pass 31). Limitations
  recorded as K-58 (narrowed in pass 31): no bundled antivirus engine, legacy Office
  extensions share the OLE signature and public logos remain publicly served by design;
  archive entries are now decompressed and scanned with configured entry-count and expansion
  limits; configure an external scanner for stronger detection.

### 3.15 Browser security headers and CSP (F-39, pass 19; `style-src 'self'` pass 22; report-only/proxy pass 34)

- `App\Http\Middleware\SecurityHeaders` is registered as a global middleware in
  `bootstrap/app.php` and is also applied to exception-rendered responses, so every
  response (web, API v1, provider callbacks and error pages) carries browser hardening
  headers and a per-request CSP nonce.
- The Content Security Policy is `default-src 'self'`; `script-src 'self' 'nonce-...'`
  (unique nonce per request, no script `unsafe-inline`/`unsafe-eval`); `style-src 'self'`
  (no `'unsafe-inline'`); `img-src 'self' data:`; `font-src 'self'`; `connect-src 'self'`;
  `media-src 'self'`; `object-src 'none'`; `base-uri 'self'`; `form-action 'self'`;
  `frame-ancestors 'none'`; `worker-src 'self'`; `manifest-src 'self'`.
- Additional headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`,
  `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` disabling
  camera/microphone/geolocation/payment/usb, `Cross-Origin-Opener-Policy: same-origin`,
  `X-Permitted-Cross-Domain-Policies: none`, and HSTS (`max-age=31536000;
  includeSubDomains`) only on HTTPS requests.
- All inline Blade event handlers were moved to `data-confirm`, `data-auto-submit`,
  `data-print`, `data-mark-all`, `data-sidebar-toggle`, `data-sidebar-close`,
  `data-refund-payment`/`data-refund-form`/`data-refund-base` and `data-verify-search`
  attributes handled by external `public/assets/app.js`, loaded by every HTML layout. The
  remaining inline scripts carry `nonce="@cspNonce"` (Blade directive in
  `AppServiceProvider`).
- Inline styles were removed from all CSP-covered Blade views in pass 22: utility classes
  and page rules live in `public/assets/app.css`; dynamic progress bars use quantized 5%
  width classes (`iems-w-pct-0` … `iems-w-pct-100`) with `role="progressbar"`/
  `aria-valuenow`; the layout no longer exposes `@stack('styles')`. Email and dompdf-only
  PDF templates keep inline styles because they are not served as CSP-governed HTML.
- Pass 32 adds CSP violation report collection: `report-uri /security/csp-report` and
  `report-to csp-endpoint` are emitted in the policy together with a `Reporting-Endpoints`
  header, and `POST /security/csp-report` (unauthenticated, throttled at 60 reports/min/IP)
  accepts legacy `application/csp-report` bodies and Reporting API batches, sanitises and
  caps the whitelisted fields, logs `csp.violation` to the dedicated daily `csp` channel and
  returns 204 without database or audit writes (settings in `config/security.php`).
- Pass 34 adds a `CSP_REPORT_ONLY` rollout switch (`security.csp.report_only`, default
  false): when enabled, responses carry the full policy in
  `Content-Security-Policy-Report-Only` instead of `Content-Security-Policy` (including
  exception responses) while keeping `Reporting-Endpoints` and the report endpoint. New
  `config/trustedproxy.php` reads `TRUSTED_PROXIES` (comma-separated proxy IPs; empty means
  none) into Laravel's global `TrustProxies` middleware, so forwarded HTTPS headers from
  configured proxies enable HSTS while spoofed headers from untrusted peers are ignored.
- No new permissions, roles, migration or table. `SecurityHeadersTest` (13 tests / 427
  assertions) verifies the policy, rendered pages and all CSP-covered Blade templates plus
  the report directives/header, report-only mode on app and error responses, sanitised
  legacy logging, Reporting API batch filtering, malformed/oversized/excessive rejection,
  per-IP throttling and trusted/untrusted proxy HSTS detection. Limitations recorded as
  K-59: HSTS depends on `TRUSTED_PROXIES`/forwarded headers being correctly configured at
  the TLS terminator, JS-dependent confirm/print/auto-submit controls are progressive
  enhancement over normal form submission, CSP does not replace output escaping, and the
  log-only report collector is unauthenticated (mitigated by validation/throttling).

### 3.16 Role-aware dashboard routing (2026-12-19 fix)

- `GET /dashboard` redirects authenticated users to the dashboard route for their primary
  role: platform administrators (`super_admin`, `multi_school_admin`) to
  `platform.dashboard`, teaching roles (`teacher`, `instructor`, `external_instructor`) to
  `teacher.dashboard`, students to `student.dashboard`, parents to `parent.dashboard` and
  other school roles to `school.dashboard`.
- `User::dashboardRoute()` returns these actual route names defined in `routes/web.php`
  (previously it returned undefined `dashboard.*` names, causing
  `RouteNotFoundException` after login on local XAMPP).
- Regression coverage: `DashboardRoutingTest` (5 tests / 55 assertions) follows the
  redirect for every role family and asserts the target dashboard renders.

### 3.17 Encrypted database backups at rest (F-40, pass 20; authenticated `IEMSENC2` in pass 21; off-site copies pass 33)

- `php artisan db:backup` encrypts MySQL/MariaDB `.sql` and SQLite `.sqlite` dumps by
  default into `iems-YYYYMMDD_HHMMSS.sql.enc` / `.sqlite.enc` using
  `App\Services\Backup\BackupFileService`: `IEMSENC2` magic + random 12-byte base nonce,
  then up to 1 MiB AES-256-GCM authenticated frames (4-byte length, final flag, ciphertext,
  16-byte tag; per-frame nonce and AAD), key derived via SHA-256 from
  `BACKUP_ENCRYPTION_KEY`, falling back to `APP_KEY`. Legacy `IEMSENC1` AES-256-CBC archives
  remain readable for decryption; new backup writes always use `IEMSENC2`.
- `--no-encrypt` or `BACKUP_DB_ENCRYPT=false` writes a plain `.sql`/`.sqlite` dump. Dumps are
  written to a temporary plaintext `.iems-db-*.tmp.sql|sqlite` file and encrypted to the final
  destination; the temp file is deleted in a `finally` block on success/failure, partial
  destination files are cleaned up, and a missing key fails before any backup or audit row.
- Every database backup (encrypted or plain) gets a `.sha256` sidecar. Retention keeps the
  newest `BACKUP_KEEP`/`--keep` database backups across `.sql`, `.sqlite`, `.sql.enc` and
  `.sqlite.enc`, deleting sidecars with pruned files. `system.backup_created` records
  `file`, `size`, `sha256` and `encrypted`.
- Pass 33 extends optional off-site copies (`BACKUP_OFFSITE_DISK`) to `db:backup`: after the
  local backup succeeds, `App\Services\Backup\BackupOffsiteUploader` streams the archive and
  its `.sha256` sidecar to the configured disk under `BACKUP_OFFSITE_DATABASE_PATH` (default
  `backups/database`); `--no-offsite` skips it. Success audits `system.backup_uploaded`
  (`file`, `disk`, `remote`); failures audit `system.backup_offsite_failed`, exit non-zero,
  leave the local backup intact and clean up any partial remote archive/sidecar pair. The
  same uploader handles `backup:files` under `BACKUP_OFFSITE_PATH` (default `backups/files`).
- `php artisan backup:verify FILE [--checksum]` verifies the sidecar, decrypts and
  authenticates `.sql.enc`/`.sqlite.enc` (rejecting tampering, truncation, reordering and
  trailing data), rejects empty plaintext and requires a `SQLite format 3` header for
  decrypted SQLite. `php artisan backup:decrypt FILE --output=FILE [--force]` requires an
  explicit output, refuses to overwrite without `--force`, accepts `IEMSENC1`/`IEMSENC2`
  headers with sidecar check, cleans temporary/partial output on failure and audits
  `system.backup_decrypted`.
- Platform → Backups shows database and files encryption state/key status and lists encrypted
  database dumps with the encrypted badge, checksum sidecar preview, safe download and audit.
- No new routes, permissions, roles, migration or tables. Tests: `DatabaseBackupTest`
  (12 tests / 133 assertions, including encrypted off-site upload, `--no-offsite` and upload
  failure auditing) and `FilesBackupTest` (3 tests / 69 assertions); full suite 246 tests /
  5479 assertions across 45 classes (pass 33). K-60 records the remaining limits: legacy
  read-only `IEMSENC1` archives lack an authenticated MAC, key loss makes backups
  unrecoverable, database restore remains manual, and a real remote off-site bucket is still
  unverified (K-43).

### 3.18 Accessibility and keyboard navigation (F-46, passes 23–25)

- Every HTML layout (`layouts/app`, `auth/login`, `auth/two-factor`, `public/home`,
  `public/school`, `public/verify`, `errors/layout`) begins with a
  `<a class="skip-link" href="#main-content">Skip to main content</a>` link and a focusable
  `<main id="main-content" tabindex="-1">` target; layout `lang` reflects the application
  locale.
- App navigation exposes `<aside id="app-sidebar" aria-label="Sidebar">` and
  `<nav aria-label="Main navigation">`; active sidebar links carry `aria-current="page"`
  (46 links). The public navbar is labelled `Primary navigation`. The account menu button
  announces `Account menu for {name}`, the notification link includes the unread count in
  its accessible name, and the mobile sidebar toggle uses `aria-controls="app-sidebar"` and
  `aria-expanded`. `public/assets/app.js` keeps `aria-expanded` in sync; while open the
  mobile sidebar becomes a modal dialog (`role="dialog"`, `aria-modal="true"`), focus moves
  to the first focusable sidebar link, Tab/Shift+Tab stay inside the sidebar, and Escape,
  the toggle or the overlay close it and restore focus to the toggle. The overlay is hidden
  from assistive technology.
- Decorative Bootstrap icons render `aria-hidden="true"` across Blade views (868 static
  icons plus dynamic icon usages); icon-only controls have accessible names, table headers
  use `scope="col"` (524 headers), and content images keep meaningful `alt` text. All 87
  controls in GET search/filter forms across 40 Blade views carry explicit `aria-label`
  programmatic names (pass 24). Pass 25 added explicit `aria-label` names to 439 previously
  unlabelled non-GET form controls across 45 Blade views (407 derived from the nearest
  visible `<label>` context and 32 inline row/modal/dynamic controls given contextual
  labels); every non-GET control now has a programmatic label via
  `aria-label`/`aria-labelledby`, an associated `<label for>` or a wrapping label (one
  pre-existing attendance status radio is labelled through `<label for>`). The public
  certificate verification input has a `<label>`.
  Login/two-factor validation and flash success/warning/error regions expose
  `role="alert"`/`role="status"` with `aria-atomic="true"`. Heading order is h1 for page
  titles and h2/h3 for cards/sections on the public, login and two-factor pages.
- Analytics `monthChart` and attendance `attendanceChart` canvases expose `role="img"`,
  descriptive `aria-label` text and `aria-describedby` data tables: `monthChartData` inside
  a "View chart data" `<details>` disclosure and `dailyBreakdown` with a visually hidden
  caption (pass 24). Every Blade `<canvas>` must carry `role="img"` and an accessible name
  (static guard in `AccessibilityTest`).
- `public/assets/app.css` provides always-hidden until focused skip-link styling,
  `:focus-visible` outlines for links/buttons/form controls/sidebar links and a
  `prefers-reduced-motion` transition/animation reduction rule. All styling stays CSP-safe
  in `app.css`.
- No routes, permissions, roles, migrations or tables changed. `AccessibilityTest`
  (12 tests / 1346 assertions) verifies rendered document shells, form labels, landmarks,
  flash live regions, active nav state, sidebar ARIA/dialog/focus-trap JS hooks, static
  icon/table/icon-only-name/canvas scans, GET filter form labels across views and rendered
  index pages, non-GET form control labels via a quote/parenthesis-aware Blade tag scanner
  and rendered non-GET forms on 11 index/create screens, chart names/data tables, layout skip
  links and CSS/JS hooks. Pass 45 later darkens the custom CSS palette to WCAG AA with
  contrast regression tests (§3.34), narrowing K-61. Limitations recorded as K-61: automated
  contrast checks cover custom `app.css` hooks only; full manual WCAG 2.1 AA
  contrast/colour-blind/screen-reader audit, Bootstrap component states outside `app.css`
  and PDF screen-reader accessibility remain.

### 3.19 Query efficiency and streamed report exports (F-44 partial, pass 26)

- `ResultService::averagesForStudents()` and `attendanceRatesForStudents()` compute grouped
  SQL aggregates for sets of students while preserving academic year/term filters and
  `TenantContext` school scoping on exams and attendance sessions; `averageFor()` and
  `attendanceRate()` delegate to them.
- Analytics risk scoring, promotion review and bulk promotion approval use the batched
  aggregates; `AnalyticsController` eager-loads sections, `PromotionController::approveAll()`
  preloads existing promotion records and the grade-level map, and `Student::primaryGuardian()`
  reuses an eager-loaded `guardians` relation instead of querying per row.
- School report CSV exports (students, attendance, finance, results) stream rows in 500-row
  chunks (`lazy` / `lazyByIdDesc` with eager-loaded relations) rather than loading full tables.
- `QueryEfficiencyTest` (4 tests / 25 assertions) asserts steady-state query counts stay
  constant as enrolments/students grow; batch parity and tenant-scope checks live in
  `ExamResultsTest` (4 tests / 41 assertions) and bulk approval in `PromotionTest`
  (4 tests / 28 assertions). No routes, permissions, roles, migrations or tables changed.

### 3.20 Query-path composite indexes (F-44 partial, pass 27)

- Migration `2026_12_19_184145_add_query_path_indexes` adds nine composite B-tree indexes
  for the aggregate, report, list and audit filters: `student_enrollments`
  `(school_id, academic_year_id, status)`; `exams`
  `(school_id, academic_year_id, academic_term_id, published_at)` and `(school_id, status)`;
  `exam_marks` `(student_id, exam_id)`; `attendance_records`
  `(student_id, attendance_session_id)`; `invoices`
  `(school_id, academic_year_id, invoice_number)` and `(school_id, status)`; `payments`
  `(school_id, status, created_at)`; and `audit_logs` `(action, id)`.
- On MariaDB the migration removes the redundant single-column FK-leading indexes
  `exam_marks_student_id_foreign` and `attendance_records_student_id_foreign` once the
  composite replacements exist. `down()` recreates a supporting FK-leading index before
  dropping either composite so rollback is safe; local MariaDB `migrate`, rollback and
  re-apply were verified with no redundant single-column index left behind.
- New `QueryIndexCoverageTest` (1 test / 18 assertions) asserts each index name and exact
  column order. No routes, permissions, roles, views or tables changed: **221 tests / 5157
  assertions across 44 classes**, 328 routes (279 web + 47 API v1 + 2 callbacks), 86
  permissions, 17 roles, 22 migrations (19 application + 3 framework) and 91 tables.

### 3.21 Credential and session lifecycle (pass 28)

- New `App\Services\CredentialRevocationService`: `revokeAll(User $user,
  ?string $exceptSessionId = null)` transactionally deletes the user's stored database
  session rows (optionally keeping the current session id), revokes all Sanctum API tokens
  and rotates `remember_token`; `revokeTokens(User $user)` revokes only API tokens and
  returns the count.
- `UserManagementController`: admin password reset (`POST /users/{user}/reset-password`),
  admin 2FA reset (`POST /users/{user}/reset-two-factor`), suspension through the status
  toggle (`POST /users/{user}/status`) and a status transition to `suspended` through
  `PUT /users/{user}` invoke `revokeAll()`; reactivation does not revoke. Self-suspension
  through user update is refused with 422 (matching the status toggle). Audit descriptions
  include revoked session/token counts.
- `ProfileController::passwordUpdate` regenerates the current session and revokes every
  other database session, the remember token and all API tokens; own non-privileged 2FA
  disable (`ProfileTwoFactorController::disable`) revokes API tokens while keeping browser
  sessions. Flash messages and audit rows state what was revoked.
- `EnsurePasswordIsCurrent` exempts the `logout` route alongside `profile.password.*` so a
  forced-password-change session can always sign out.
- `CredentialRevocationTest` (9 tests / 67 assertions) covers each path, counts and audit
  rows, self-suspension refusal via update, non-target isolation, browser-session
  preservation on own 2FA disable, forced-password logout and keeping a named current
  session. No routes, permissions, roles, views, migrations or tables changed: **230 tests /
  5224 assertions across 45 classes**, 328 routes (279 web + 47 API v1 + 2 callbacks), 86
  permissions, 17 roles, 22 migrations (19 application + 3 framework) and 91 tables.

### 3.22 Two-factor recovery-code regeneration (pass 29)

- `TwoFactorService::regenerateRecoveryCodes(User $user)` generates a fresh set of 8
  recovery codes, stores bcrypt hashes in the encrypted `users.two_factor_recovery_codes`
  column and returns the plaintext codes once; previous codes are invalidated immediately
  and the TOTP secret is unchanged.
- `POST /profile/two-factor/recovery-codes` (`profile.two-factor.recovery-codes`) requires
  an authenticated session and validates `current_password` plus `code` (a valid TOTP or a
  remaining recovery code through `TwoFactorService::verify()`, which preserves replay
  protection/consumption). Accounts without enabled 2FA are refused with a flash error;
  failed codes are throttled at 5 attempts/60 s per user+IP (`two-factor-regenerate:`) and
  audited as `auth.two_factor_recovery_codes_regenerate_failed`; success clears the
  throttle, flashes the new codes once, and audits
  `auth.two_factor_recovery_codes_regenerated`.
- `/profile/two-factor` exposes the regeneration form to enabled accounts, including
  privileged accounts (disabling remains blocked for privileged roles). Regeneration does
  not revoke browser sessions or API tokens and does not rotate the TOTP secret.
- `TwoFactorAuthenticationTest` expanded from 14/261 to **19 tests / 326 assertions**
  covering service old-code invalidation, password/code validation, disabled-2FA and guest
  guards, five-failure throttling, TOTP regeneration and recovery-code regeneration with
  secret preservation and audits. Full suite **235 tests / 5291 assertions** across 45
  classes; 1 new web route (329 routes: 280 web + 47 API v1 + 2 callbacks); no permissions,
  roles, migrations, tables or dependencies changed (86 permissions; 17 roles; 22
  migrations: 19 application + 3 framework; 91 tables). K-56 narrowed to web-only
  enrolment, no WebAuthn/push factor and optional 2FA for non-privileged users.

### 3.23 Audit CSV export row cap and cursor paging (pass 30)

- `config/audit.php` adds `export_max_rows` from `AUDIT_EXPORT_MAX_ROWS` (default 10000,
  floored at 1) and `.env.example` documents the variable. `GET /audit/export` validates
  optional `limit` (`1..cap`) and `after_id` (integer >= 0) alongside the existing filters,
  bounds the export snapshot to the highest matching id computed before the
  `audit.exported` row is written, and streams at most `limit` matching rows in ascending
  id order.
- Responses include `X-IEMS-Export-Limit`, `X-IEMS-Export-Truncated` (`true`/`false`) and,
  only when truncated, `X-IEMS-Export-Next-After-Id` for the next `after_id` request. The
  export audit values record `limit`, `after_id`, `truncated` and `next_after_id`; the audit
  screen note displays the configured cap and paging hint. Invalid `limit` values fail
  validation without exporting.
- `AuditLogExportAndRetentionTest` expanded from 6/61 to **8 tests / 117 assertions**
  covering the row cap, truncation headers, a three-page cursor export with no duplicates
  or omissions, audit values, limit override/validation, the configuration floor and the
  screen note. Full suite **237 tests / 5347 assertions** across 45 classes; no routes,
  permissions, roles, migrations, tables or dependencies changed (329 routes: 280 web + 47
  API v1 + 2 callbacks; 86 permissions; 17 roles; 22 migrations: 19 application + 3
  framework; 91 tables). K-57 narrowed: exports are row-capped with cursor paging; remaining
  limits are prefix-based formula neutralisation, destructive/scheduler-dependent pruning
  and backup-dependent recovery.

### 3.24 ZIP/Office archive entry scanning (pass 31, K-58 narrowed)

- `App\Services\UploadScanner` detects ZIP containers (including `docx`/`pptx`/`xlsx`
  Office Open XML uploads) by their ZIP magic bytes, opens them with `ZipArchive`, and
  rejects archives that cannot be inspected. Entry counts and total uncompressed size are
  bounded by `config('uploads.limits.max_archive_entries')` (default 1000) and
  `config('uploads.limits.max_archive_uncompressed_kb')` (default 102400, 100 MiB) against
  both declared entry sizes and actual streamed decompressed bytes so spoofed headers cannot
  bypass expansion limits.
- Encrypted entries, nested ZIP archives (entry header ZIP magic), unsafe entry paths
  (absolute or drive paths, `.`/`..`/empty segments, backslashes, control characters) and
  blocked script/executable extensions/segments inside entry names are rejected. Every
  decompressed entry is streamed in 64 KB chunks and scanned for the EICAR signature and
  `<?php`/`<?=` tags; rejections are audited through `security.upload_blocked` with the
  specific reason. Optional external scanner execution still runs after built-in checks and
  fails closed.
- `FileUploadSafetyTest` expanded from 6/87 to **8 tests / 121 assertions**, adding tests for
  compressed archive script/EICAR detection after decompression, blocked entry extensions,
  traversal paths, nested archives, clean ZIP/Word acceptance, infected Word rejection,
  entry-count and expansion limits and audit reasons. Full suite **239 tests / 5381
  assertions** across 45 classes; no routes, permissions, roles, migrations, tables, views or
  dependencies changed (329 routes: 280 web + 47 API v1 + 2 callbacks; 86 permissions; 17
  roles; 22 migrations: 19 application + 3 framework; 91 tables). K-58 remains for the
  absence of a bundled antivirus engine, heuristic/signature detection, legacy Office
  OLE-sharing formats, public logos and optional external scanning.

### 3.25 CSP violation report collection (pass 32, K-59 narrowed)

- `App\Http\Middleware\SecurityHeaders` now appends `report-uri /security/csp-report` and
  `report-to csp-endpoint` to the policy and sends `Reporting-Endpoints:
  csp-endpoint="/security/csp-report"` on every response, including exception responses.
  The path, group and limits live in `config/security.php`.
- `POST /security/csp-report` (named `security.csp-report`) is registered outside the web and
  API groups, so it has no session, CSRF or tenant context, and is limited by the named
  `csp-reports` limiter at 60 reports/min/IP. `CspReportService` accepts only legacy
  `application/csp-report` objects and `application/reports+json` batches, ignores non-CSP
  report types, rejects unsupported content types (415), malformed payloads (400) and bodies
  over 65536 bytes or batches over 20 entries (413), then control-character-strips and
  length-caps the whitelisted fields.
- Accepted violations are logged as `csp.violation` on the dedicated daily `csp` channel
  (`storage/logs/csp-YYYY-MM-DD.log`, warning level, 14 files); the endpoint writes no
  database rows or audits and returns 204.
- `SecurityHeadersTest` expanded from 7/329 to **11 tests / 396 assertions**, adding the
  report directives/header, sanitised legacy logging, Reporting API batch filtering,
  malformed/oversized/excessive rejection and per-IP throttling. Full suite **243 tests /
  5448 assertions** across 45 classes; 1 new route (330 routes: 280 web + 47 API v1 + 2
  callbacks + 1 CSP report); no permissions, roles, migrations, tables, views or dependencies
  changed (86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables).
  K-59 narrows to no report-only rollout, HTTPS-dependent HSTS and CSP not replacing output
  escaping; the collector is unauthenticated but throttled, validated and log-only.

### 3.26 Database backup off-site copies (pass 33, K-60 narrowed)

- `App\Services\Backup\BackupOffsiteUploader` centralises optional off-site uploads for both
  backup commands on `BACKUP_OFFSITE_DISK`: it streams the local archive and then the
  `.sha256` sidecar to the configured disk, returning the remote archive path; if sidecar
  upload fails it removes the partial remote pair and rethrows.
- `db:backup` now accepts `--no-offsite` and, after local creation/pruning/audit, uploads the
  encrypted or plain dump and sidecar under `BACKUP_OFFSITE_DATABASE_PATH` (default
  `backups/database`). Success audits `system.backup_uploaded` with `file`, `disk` and
  `remote`; failure audits `system.backup_offsite_failed` (with `file` and `error`), exits
  non-zero and keeps the local backup. `backup:files` keeps using `BACKUP_OFFSITE_PATH`
  (default `backups/files`) with `system.files_backup_uploaded`.
- `DatabaseBackupTest` expanded from 9/102 to **12 tests / 133 assertions**, adding off-site
  archive/sidecar equality and audit assertions, `--no-offsite` skipping and a missing-disk
  failure that preserves the local backup. Full suite **246 tests / 5479 assertions**
  across 45 classes; no routes, permissions, roles, migrations, tables, views or dependencies
  changed (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report; 86 permissions; 17
  roles; 22 migrations: 19 application + 3 framework; 91 tables). K-60 narrows off-site
  coverage to both backup commands; remaining limits are manual database restore, legacy
  `IEMSENC1` authentication, key loss and verifying a real remote bucket (K-43).

### 3.27 CSP report-only rollout and trusted proxy HTTPS detection (pass 34, K-59 narrowed)

- `config/security.php` adds `csp.report_only` from `CSP_REPORT_ONLY` (default false).
  `SecurityHeaders::apply()` clears any previous CSP header and emits either
  `Content-Security-Policy` (enforce) or `Content-Security-Policy-Report-Only` (rollout)
  with the same policy, nonce and `report-uri`/`report-to`; `Reporting-Endpoints` is still
  sent. Exception-handler error responses follow the same setting.
- `config/trustedproxy.php` reads `TRUSTED_PROXIES` (comma-separated proxy IPs; empty means
  none) into Laravel's global `TrustProxies` middleware. A configured proxy forwarding
  `X-Forwarded-Proto: https` makes `$request->isSecure()` true so HSTS is emitted; spoofed
  forwarded headers from untrusted peers are ignored.
- `SecurityHeadersTest` expanded from 11/396 to **13 tests / 427 assertions**, adding
  report-only mode assertions for app and error responses and trusted/untrusted proxy HSTS
  detection. Full suite **248 tests / 5510 assertions** across 45 classes; no routes,
  permissions, roles, migrations, tables, views or dependencies changed (330 routes: 280
  web + 47 API v1 + 2 callbacks + 1 CSP report; 86 permissions; 17 roles; 22 migrations:
  19 application + 3 framework; 91 tables). K-59 narrows to correct proxy configuration,
  JS progressive enhancement, output escaping and the unauthenticated throttled log-only
  report collector.

### 3.28 API token expiry, ability enforcement and pruning (pass 35)

- `config/sanctum.php` reads `SANCTUM_TOKEN_EXPIRATION` (minutes, default 43200 = 30
  days; `0` disables expiry) into `sanctum.expiration`. Login tokens carry an explicit
  `expires_at` and the `api` ability; `POST /api/v1/auth/login` returns `expires_at` and
  the token list endpoint reports it.
- The authenticated `/api/v1` group runs Sanctum's `CheckAbilities` middleware (alias
  `abilities` in `bootstrap/app.php`) with `abilities:api`, so tokens must carry the `api`
  ability in addition to satisfying the user's role permissions; a token lacking the
  ability receives 403 and an expired token receives 401. Ability checks never replace
  role/permission and tenant authorization.
- `sanctum:prune-expired --hours=24` is scheduled daily at 02:30 in `routes/console.php`
  to remove tokens expired for more than a day while retaining active tokens; pruning
  uses the framework command and writes no audit rows.
- `ApiV1Test` expanded from 13/150 to **16 tests / 161 assertions** (ability rejection,
  expired-token rejection and pruning, login-issued expiry). Full suite **251 tests / 5521
  assertions** across 45 classes; no routes, permissions, roles, migrations, tables, views
  or dependencies changed (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report; 86
  permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91 tables).

### 3.29 Physical library renewals, copy status lifecycle and PDF label sheets (pass 36)

- Migration `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables.php` adds
  `library_titles.max_renews` (unsigned smallint default 2; validated 0-10) and
  `library_loans.renewal_count` (default 0), `last_renewed_at`, `lost_at`, `lost_by`
  (nullable FK to users, null on delete), with rollback.
- `LibraryService::renewLoan()` renews active, non-overdue loans within the title's
  `max_renews` limit, extending `due_date` from the current due date by `loan_days` and
  incrementing `renewal_count`/`last_renewed_at` transactionally; returned, lost or overdue
  loans and exhausted limits are rejected. `Library\CirculationController@renewLoan`
  (`POST /library/loans/{loan}/renew`, `library.loans.renew`, `library.loans.manage`) is
  tenant-scoped and audits `library.loan_renewed`.
- `LibraryService::updateCopyStatus()` transitions copies across staff-settable
  `available|lost|damaged|withdrawn` statuses (direct `on_loan` rejected); on-loan copies
  must be returned before damaged/withdrawn, but may be marked lost, which closes the
  active loan as `lost` (`lost_at`/`lost_by`), invoices only overdue days as an unpaid
  `library_fine` (no replacement fee), and allows the copy to be restored to `available`.
  `Library\CatalogueController@updateCopyStatus`
  (`POST /library/copies/{copy}/status`, `library.copies.status`, `library.catalogue.manage`)
  audits `library.copy_status_changed` plus `library.loan_marked_lost`/`library.fine_invoiced`
  when applicable.
- `GET /library/labels` (`library.labels.pdf`, `library.catalogue.manage`) exports a DomPDF
  A4 sheet of Code 128B + QR (`IEMS:CP:{copyId}`) labels for all school copies or one
  `title_id` (cross-school or empty 404); `SecurityHeadersTest` excludes PDF/email views.
  Views expose renew/status controls, label-sheet links and recent lost loans; sidebar
  `library.labels.*` keeps the catalogue section active.
- `LibraryCatalogueAndLendingTest` expanded from 3/169 to **6 tests / 262 assertions**;
  `AccessibilityTest` 12/1352; `SecurityHeadersTest` 13/427. Full suite **254 tests / 5618
  assertions** across 45 classes; **333 routes** (283 web + 47 API v1 + 2 callbacks + 1 CSP
  report); **23 migrations** (20 application + 3 framework); 91 tables; 86 permissions; 17
  roles; no new dependencies. K-55 narrowed to no library API, no replacement-price fee and
  no daily overdue accrual.

### 3.30 Read-only library API and portal loan listings (pass 37)

- `Api\LibraryController` adds `GET /api/v1/library/titles` and
  `/api/v1/library/titles/{title}` (`lms.view`; filters `q`, `category`,
  `available_only`; pagination default 15/max 100; `copies_count`/`available_copies_count`;
  title detail copies sorted by barcode; cross-school `404`) and
  `GET /api/v1/library/loans` and `/api/v1/library/loans/{loan}`
  (`library.loans.manage`; filters `status`, `student_id`, `overdue`, `q`; pagination
  default 15/max 100; cross-school `404`).
- `LibraryTitleResource`, `LibraryCopyResource` and `LibraryLoanResource` expose
  catalogue/copy details and, for loans, computed `is_overdue`, `days_overdue`,
  `estimated_fine`, `can_renew`, `renewal_count`, `max_renews`, staff actors and a
  read-only linked `fine_invoice` summary (never mutating invoice/payment status).
- `Api\PortalController` adds `GET /api/v1/portal/student/library-loans` and
  `GET /api/v1/portal/parent/children/{student}/library-loans` (student link `403`,
  linked-child `403`, cross-school child `404`; optional validated `status` filter;
  `per_page` default 20/max 100; `summary` active/overdue/estimated fine total; newest
  first).
- `LibraryCatalogueAndLendingTest` expanded from 6/262 to **8 tests / 438 assertions**;
  `AccessibilityTest` 12/1352; `SecurityHeadersTest` 13/427; `ApiV1Test` 16/161. Full
  suite **256 tests / 5794 assertions** across 45 classes; **339 routes** (283 web + 53
  API v1 + 2 callbacks + 1 CSP report); **23 migrations** (20 application + 3 framework);
  91 tables; 86 permissions; 17 roles; no new dependencies. K-55 narrowed to no
  replacement-price fee and no daily overdue accrual.

### 3.31 Library replacement fees and daily overdue accrual (pass 38)

- Migration `2026_12_21_180700_add_replacement_fee_and_daily_accrual_to_library_tables.php`
  adds `library_titles.replacement_fee` (`decimal(10,2)` default 0; validated 0-100000),
  `library_titles.accrue_fines_daily` (boolean default false) and
  `library_loans.accrued_fine_days` (unsigned smallint default 0), with rollback; 24
  migrations total (21 application + 3 framework), 91 tables.
- Staff title management accepts optional `replacement_fee` and `accrue_fines_daily`;
  views and API resources expose the new settings, and loan resources expose
  `accrued_fine_days`.
- `LibraryService::syncFineInvoice()` reuses one `library_fine` invoice per loan, updating
  its amount/description in place and recalculating from verified payments only. Marking an
  on-loan copy lost adds the title's replacement fee to overdue late fines; descriptions
  include overdue days, replacement fee and the trigger (`copy marked lost` or
  `daily accrual`). Existing verified payments are preserved and the invoice remains
  unpaid/partial until a finance officer verifies payment.
- `LibraryService::accrueOverdueFines()` (command `library:accrue-fines [--school=<id|code>] [--dry-run]`,
  scheduled daily at 02:00 with `withoutOverlapping()`) accrues active borrowed loans past
  due for titles with `accrue_fines_daily` enabled, skips loans whose `accrued_fine_days`
  covers the current overdue days, writes nothing in dry-run mode, locks loans per
  transaction, updates `fine_amount`/`fine_invoice_id`/`accrued_fine_days` and audits
  `library.fine_accrued`. Lost/returned loans are not accrued.
- `LibraryCatalogueAndLendingTest` expanded from 8/438 to **10 tests / 525 assertions**;
  full suite **258 tests / 5883 assertions** across 45 classes; **339 routes** unchanged
  (283 web + 53 API v1 + 2 callbacks + 1 CSP report); 86 permissions; 17 roles; no new
  dependencies. No automated payment collection or provider callbacks are added; manual
  finance verification remains required (K-55).

### 3.32 Platform queue health monitoring and failed-job controls (pass 39; scheduled checks pass 43)

- New `QueueHealthService` reads the configured queue connection (`queue.default`) and
  failed-job driver (`queue.failed.driver`). For the `database` queue it reports ready
  pending (`reserved_at` null, `available_at` due), reserved (in-progress) and delayed
  counts plus the oldest pending timestamp from the existing framework `jobs` table. For
  `database-uuids` it reports failed count, latest failure time and the 50 most recent
  failed jobs from the existing `failed_jobs` table with only job display/class name,
  queue, connection, failure time and a sanitised, 180-character truncated first exception
  line; raw payloads and full stack traces are never rendered. Non-database queue
  connections and unsupported failed-job drivers display honest warnings and `n/a` counts.
- New platform-only screen at Platform > Queue health (`platform.queue.manage`, granted to
  `super_admin` via wildcard and `multi_school_admin` via `platform.*`; school roles remain
  excluded; sidebar link added): `GET /platform/queue` (`platform.queue.index`),
  `POST /platform/queue/{uuid}/retry` (`platform.queue.retry`) and
  `POST /platform/queue/{uuid}/forget` (`platform.queue.forget`), with confirm-guarded
  forms, empty state, accessible labels and scoped table headers.
- Retry pushes the stored payload back onto its own configured connection and queue with
  `attempts` reset to 0 and an already-expired `retryUntil` cleared, then deletes the failed
  row only after the push succeeds. Invalid JSON, unknown connections, `sync` connections
  and push failures leave the failed record untouched; a queue worker must still be running
  for requeued jobs to execute and retries do not guarantee delivery or completion.
  Forget deletes only the failed-job record. Unknown UUIDs return 404; successful actions
  audit `system.queue_job_retried`/`system.queue_job_forgotten` with `uuid`, `connection`,
  `queue` and `job` only.
- New `QueueMonitoringTest` (5 tests / 97 assertions); full suite **263 tests / 5985
  assertions** across 46 classes; **342 routes** (286 web + 53 API v1 + 2 callbacks + 1 CSP
  report); 24 migrations (21 application + 3 framework) and 91 tables unchanged; **87
  permissions**, 17 roles; no dependency changes. Remaining limits recorded as K-62
  (worker supervision/alerting, non-database queue dashboards, real-volume tuning/scaling;
  F-41/F-44/F-45 partial).
- Pass 43 adds `oldest_reserved_at` (minimum `reserved_at` among reserved jobs) to
  `QueueHealthService::summary()` and shows the oldest reservation in Platform > Queue
  health. New `QueueHealthCommand` (`queue:health [--json] [--pending-minutes=15]
  [--failed-threshold=1] [--fail-on-warning]`) reads the same summary without running,
  retrying or mutating any job: it warns (`queue_not_monitorable`, `pending_jobs_stale`
  when the oldest ready pending job exceeded `--pending-minutes`, `reserved_jobs_stuck`
  when a reserved job is older than the connection `retry_after`,
  `failed_jobs_not_monitorable`, and `failed_jobs_present` at or above
  `--failed-threshold` when positive), rejects negative thresholds, logs a
  `Log::warning` summary containing warning codes only (no payloads), prints JSON or text,
  and exits non-zero only when `--fail-on-warning` is passed and warnings exist. The command
  is scheduled every 15 minutes with `withoutOverlapping()` in `routes/console.php`; it
  only logs/reports and provides no built-in paging or worker supervision.
- `QueueMonitoringTest` expanded from 5/97 to **9 tests / 138 assertions** (healthy database
  queue JSON + schedule assertion, stale pending/stuck reserved warnings with
  `--fail-on-warning` exit, failed-job/unmonitorable-driver warnings, negative threshold
  rejection, queue-page oldest reservation/`queue:health` assertions); full suite **275
  tests / 6132 assertions** across 48 classes; **342 routes** unchanged; 24 migrations (21
  application + 3 framework), 91 tables, **87 permissions** and 17 roles unchanged; no
  dependency or config/env changes. Pass 43 code pushed to `astawus/astu` (`main`, commit
  `f31c325`); GitHub Actions CI run `51047911646` passed all three jobs (`tests` 275/6132,
  `lint`, `static`). K-62 remaining limits: scheduler-dependent logging does not page or
  restart a worker, there is no Horizon/heartbeat or non-database queue dashboard, and
  real-volume tuning/scaling remain F-41/F-44/F-45.

### 3.33 Analytics dashboard, API overview and reports index aggregate caching and invalidation (F-41 partial, passes 40-44)

- New `App\Services\Analytics\AnalyticsSummaryService` moves the Monitoring & Evaluation
  dashboard aggregates out of `AnalyticsController` and caches them per school and academic
  year using `CACHE_VERSION = 'v1'` and key
  `analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
  (or `.year.none.version.{generation}` when no academic year is selected). The cached
  payload contains the enrolment-by-grade/gender rows, monthly attendance rates, published
  subject averages, finance totals by category, LMS activity counts, at-risk student rows
  and indicator values, plus a `computed_at` timestamp. A hit returns the cached data with
  its original computed time; a miss computes and stores it with the configured TTL.
- New `config/analytics.php` exposes `analytics.cache_ttl` from `ANALYTICS_CACHE_TTL`
  (seconds, default `300`, negative values normalised to `0`; `0` disables cache reads and
  writes and always computes live). `.env.example` adds a commented optional
  `ANALYTICS_CACHE_TTL=300` entry with a note about Refresh and disabling.
- Pass 41 adds `App\Services\Analytics\AnalyticsCacheInvalidator` (registered in
  `AppServiceProvider::boot()`), which listens to `saved`/`deleted` events on the
  analytics-relevant models (academic years, assignment submissions, attendance
  records/sessions, course enrolments, courses, exams, exam marks, grade levels, invoices,
  lesson progress, payments, quiz attempts, sections, students, student enrolments,
  subjects and teachers; pass 42 adds `Course`, now 18 models) and calls
  `AnalyticsSummaryService::invalidateSchool()`, writing a fresh UUID generation to
  `analytics.summary.version.school.{schoolId}` (`VERSION_KEY`) with `Cache::forever` when
  caching is enabled. Normal Eloquent writes therefore make the next dashboard/API request
  recompute live while other schools keep their cached summaries; old-generation entries
  become unreachable and expire by TTL; invalidation is skipped when
  `ANALYTICS_CACHE_TTL=0`, and cache-store `get`/`put`/`forget`/`forever` exceptions fall
  back to live computation/TTL expiry.
- Pass 42 adds `OVERVIEW_CACHE_VERSION = 'v1'` and `overview()` to
  `AnalyticsSummaryService`, caching the `GET /api/v1/analytics/overview` payload per school
  and academic year with key
  `analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
  (or `.year.none.version.{generation}`) under the same `ANALYTICS_CACHE_TTL` and per-school
  generation, with shared `cached()`/`live()` helpers and extracted `computeOverview()`.
  `Api\AnalyticsController@overview` delegates to the service, accepts optional
  `?refresh=1`, keeps existing payload keys and adds `data.cached` (`data.generated_at` is
  the payload `computed_at`). TTL `0` computes live without cache reads/writes and
  cache-store exceptions fall back to live computation.
- `AnalyticsController@index` consumes the service and passes `computedAt`,
  `computedAtDisplay`, `cached`, `cacheTtl` and `cacheFailed` to the view. The web-only
  `/analytics` dashboard shows the computed time and a freshness line: cached results warn
  that aggregates can lag behind new records for up to the TTL; live results state that the
  result was computed live and cached; TTL `0` states that caching is disabled; a cache-store
  failure states that the cache is unavailable and the result was computed live without
  caching. **Refresh now** (`GET /analytics?refresh=1`, preserving `academic_year_id`) is
  shown only when caching is enabled and the cache store has not failed; it forgets the
  current key and recomputes. Finance and at-risk rows are rendered from cached arrays.
- Pass 44 adds `REPORT_CACHE_VERSION = 'v1'`, `reportSummary()` and `reportCacheKey()` to
  `AnalyticsSummaryService`, caching the reports index summary per school and academic year
  with key
  `reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
  (or `.year.none.version.{generation}`) under the same `ANALYTICS_CACHE_TTL` and per-school
  generation. `ReportController@index` delegates the index aggregates to `reportSummary()`
  and passes `computedAt`, `computedAtDisplay`, `cached`, `cacheTtl` and `cacheFailed` to
  `reports/index`; the view shows computed time, cached/live/disabled/unavailable freshness,
  a TTL lag warning and **Refresh now** (`?refresh=1`, preserving `academic_year_id`) only
  when caching is enabled and healthy, and falls back live with a "Reports cache unavailable"
  notice. CSV exports remain streaming live/uncached. `config/analytics.php` and
  `.env.example` comments mention reports summary caching; no new config/env keys.
- Cache key isolation is per school, academic year, year version and per-school generation.
  Raw SQL or query-builder bulk writes bypass Eloquent events and can still lag by up to
  `ANALYTICS_CACHE_TTL` seconds unless Refresh is used. Cache-store `get`/`put`/`forget`
  exceptions fall back to live computation without failing the request; report CSV exports
  remain live/uncached by design, and raw-write lag plus real-volume tuning remain
  F-41/F-44 (K-63).
- `AnalyticsCachingTest` expanded from 8/106 to **11 tests / 153 assertions** in pass 44
  (reports index cache hit/invalidation and finance-write refresh, report cache-store
  failure live fallback with notice/no Refresh link, report permission denial not populating
  the report cache, TTL `0` report assertions); earlier cases cover API overview cache hit,
  `?refresh=1`, `cached`/`generated_at`, cross-write invalidation, `Course` invalidation,
  forced cache-store `get`/`put`/`forget`/`forever` failure fallbacks via a shared
  failing-cache helper, web cache hit/Refresh recomputation, write-triggered recomputation,
  cross-school isolation, TTL `0` disabling, per-school/per-year key isolation and
  permission denial not populating the cache; `QueryEfficiencyTest` (4/25) requests
  `refresh=1` so its steady-state query counts run on a live compute. Full suite **278
  tests / 6179 assertions** across 48 classes; **342 routes** unchanged; 24 migrations (21
  application + 3 framework), 91 tables, **87 permissions** and 17 roles unchanged; no
  dependencies added; no new config/env keys in passes 41-44 (reuses
  `ANALYTICS_CACHE_TTL`). Pass 44 code pushed to `astawus/astu` (`main`, commit `62d32b9`);
  GitHub Actions CI run `51099384695` passed all three jobs (`tests` 278/6179, `lint`,
  `static`); pass 43 run `51047911646` on commit `f31c325` passed (`tests` 275/6132,
  `lint`, `static`); pass 42 run `51006331792` on commit `88ea23a` passed (`tests`
  271/6091, `lint`, `static`); pass 41 run `51000417134` on commit `6c08d9e` passed
  (`tests` 268/6039, `lint`, `static`).

### 3.34 Custom CSS contrast palette and WCAG AA regression tests (K-61 narrowed, pass 45)

- `public/assets/app.css` darkens low-contrast custom colors so normal text, status colors,
  badges, stat icons and control borders meet WCAG AA thresholds: `--iems-accent` `#2f6fed`
  → `#2563d9` (matching `--iems-accent-soft` rgba), `--iems-muted` `#64748b` → `#566375`,
  `.nav-section` `#7f95ab` → `#8fa5ba`, `.stat-icon.green` `#178a52` → `#117a46`,
  `.stat-icon.amber` `#b57312` → `#8a5708`, `.badge-soft.amber` `#a86a0c` → `#8a5708`, and
  `.form-control`/`.form-select` border `#d8e0ea` → `#7f8da0`.
- `AccessibilityTest` expanded from 12/1357 to **14 tests / 1500 assertions** with two
  contrast regression tests that parse `app.css` variables/rules and compute WCAG
  relative-luminance ratios: body/muted/accent/navy text, primary button hover, form label,
  avatar, login brand, sidebar text on both gradient ends, six soft badges and five stat
  icons meet ≥4.5:1; form-control borders meet ≥3:1 on white and page background.
- No routes (342), permissions (87), roles (17), migrations (24: 21 application + 3
  framework), tables (91), dependencies, config/env keys or Blade views changed. Full suite
  **280 tests / 6322 assertions** across 48 classes. Pass 45 code pushed to `astawus/astu`
  (`main`, commit `11f369d`); GitHub Actions CI run `51105047369` passed all three jobs
  (`tests` 280/6322, `lint`, `static`). Remaining K-61 limits: automated checks cover the
  custom palette hooks only; full manual WCAG 2.1 AA contrast/colour-blind/screen-reader
  audit, Bootstrap component states outside `app.css` and PDF accessibility remain.

### 3.35 MariaDB CI database job and portable database backup test (pass 46)

- `.github/workflows/ci.yml` adds a fourth `database` job (`Database (PHP 8.3 · MariaDB
  10.11)`) with a `mariadb:10.11` service container and
  `healthcheck.sh --connect --innodb_initialized`; it installs `pdo_mysql`/`mysqli`,
  generates the application key, runs `php artisan migrate:fresh --seed --force` and
  `php artisan migrate:status`, then runs the full `php artisan test --compact` suite
  against MariaDB (`DB_CONNECTION=mariadb`, `DB_HOST=127.0.0.1`, `DB_PORT='3306'`,
  database/user `iems`).
- `DatabaseBackupTest::test_in_memory_sqlite_database_cannot_be_backed_up()` now
  temporarily sets `database.default` to `sqlite` with `:memory:` and restores the previous
  default, so the suite is portable when the test environment targets MariaDB; class
  remains 12 tests / 133 assertions.
- Local MariaDB `migrate:fresh` timed out after 16 migrations on slow XAMPP DDL; dropping the
  partial `staff_attendance_locks` table and running `migrate --force` + `db:seed --force`
  completed all 24 migrations (21 application + 3 framework), 91 tables, 87 permissions and
  17 roles, and the CI `database` job ran `migrate:fresh --seed --force` + `migrate:status`
  successfully on MariaDB 10.11.
- No routes (342), permissions (87), roles (17), migrations/tables (24/91), dependencies,
  config/env keys or Blade views changed. Full suite **280 tests / 6322 assertions** across
  48 classes. Pass 46 code pushed to `astawus/astu` (`main`, commit `050d9db`); GitHub
  Actions CI run `51110008801` passed all four jobs (`tests` 280/6322 on SQLite, `database`
  MariaDB 10.11 migrations/seeders + 280/6322, `lint`, `static`).

### 3.36 Exam marks CSV import wizard (pass 47)

- `App\Services\ExamMarkImportService` parses/normalizes CSV headers (UTF-8 BOM stripped),
  suggests mappings for `student_number` (aliases `student_no`/`admission_number`/
  `admission_no`/`student_code`), `roll_number` (`roll`/`roll_no`), `marks_obtained`
  (`marks`/`mark`/`score`), `absent` (`is_absent`/`absence`/`absent_flag`) and `remarks`
  (`remark`/`comment`/`note`); mapping validation rejects duplicate fields and requires at
  least one of `student_number`/`roll_number` and at least one of `marks_obtained`/`absent`
  (`student_id` is intentionally not accepted).
- Row validation resolves only active students actively enrolled in the exam's section and
  school, rejects ambiguous roll matches, mismatched student/roll pairs, duplicate students
  in one file, invalid absence flags (accepts `yes`/`no`, `1`/`0`, `true`/`false`,
  `absent`/`present`), absent rows with marks, present rows without numeric marks or marks
  outside `0..max_marks`, and remarks over 255 characters. Temporary state is stored per
  school, user and exam on the local disk under `imports/{schoolId}/exam-marks/{token}`
  (`.csv` + `.json`) and expired state older than one day is pruned.
- `App\Http\Controllers\ExamMarkImportController` adds 6 web routes under `can:exams.marks`:
  wizard form (`GET /exams/{exam}/marks/import`), CSV template
  (`GET /exams/{exam}/marks/import/template`), upload analyze
  (`POST /exams/{exam}/marks/import/analyze`, `student_csv` upload profile), dry-run preview
  (`POST /exams/{exam}/marks/import/preview`, no writes, first 25 rows shown), confirm
  (`POST /exams/{exam}/marks/import/confirm`, requires preview stage, upserts `exam_marks` on
  `exam_id` + `student_id`, preserves `entered_by`, sets `updated_by`, stores null marks for
  absent rows and null for blank remarks, audits `exam.marks_imported` with imported/failed
  counts and deletes temp state) and CSV error report
  (`GET /exams/{exam}/marks/import/{token}/errors`). Locked or published exams refuse changes
  (redirect with error; error report returns 403).
- New `resources/views/exams/marks-import.blade.php` provides the three-stage upload/mapping/
  preview wizard (summary cards, validation table, error report link, `data-confirm` import
  button) with no inline scripts or styles; `resources/views/exams/show.blade.php` adds an
  **Import CSV** link when `exams.marks` can edit marks.
- New `ExamMarkImportTest` **4 tests / 109 assertions** covers permission/tenant/token/exam
  ownership boundaries, template download, empty upload rejection, mapping validation,
  dry-run no-write preview, error report CSV, confirm upsert/audit/state deletion, absent/
  remarks/max-marks/duplicate/mismatch validation and locked/published blocking.
- No permissions (87), roles (17), migrations/tables (24/91), schedules, dependencies or
  config/env keys changed; 6 new web routes raise the total to **348 routes** (292 web + 53
  API v1 + 2 callbacks + 1 CSP report) and Blade views changed (new wizard view + exam show
  link). Full suite **284 tests / 6437 assertions** across 49 classes. Pass 47 code pushed to
  `astawus/astu` (`main`, commit `167d3a3`); GitHub Actions CI run `51117215885` passed all
  four jobs (`tests` 284/6437 on SQLite, `database` MariaDB 10.11 migrations/seeders +
  284/6437, `lint`, `static`).

### 3.37 Guardians CSV import wizard (pass 48)

- `App\Services\GuardianImportService` parses/normalizes CSV headers (UTF-8 BOM stripped)
  and suggests mappings for required `student_number` (aliases such as `student_no`/
  `student_id`/`admission_number`/`student_code`), `full_name` (`guardian_name`/`name`) and
  `phone` (`mobile`/`guardian_phone`), plus optional `relationship` (default `guardian`),
  `alt_phone`, `email`, `address`, `language`, `preferred_channel` (`sms`/`email`/`both`,
  default `sms`), `is_primary` and `is_emergency` (`yes`/`no` or `1`/`0`, default false).
  Mapping validation rejects duplicate mapped fields and missing required fields.
- Row validation resolves only active students in the current school, rejects duplicate
  student+phone rows within the CSV, invalid/over-long phone or alt phone, invalid email,
  over-long relationship/address/language, and invalid preferred channel or boolean values.
  Temporary state is stored per school and user on the local disk under
  `imports/{schoolId}/guardians/{token}` (`.csv` + `.json`) and expired state older than one
  day is pruned.
- `App\Http\Controllers\GuardianImportController` adds 6 web routes under
  `can:guardians.manage`: wizard form (`GET /students/guardians/import`), CSV template
  (`GET /students/guardians/import/template`), upload analyze
  (`POST /students/guardians/import/analyze`, `student_csv` upload profile), dry-run preview
  (`POST /students/guardians/import/preview`, no writes, first 25 rows shown), confirm
  (`POST /students/guardians/import/confirm`, requires preview stage and rechecks active
  status per row, links via `StudentAdmissionService::linkGuardian()` in a per-row
  transaction reusing existing guardians by phone, keeps the first guardian primary, leaves
  `phone_verified_at` null, audits `guardian.imported` with `school_id` and deletes temp
  state) and CSV error report (`GET /students/guardians/import/{token}/errors`).
- New `resources/views/students/guardians-import.blade.php` provides the three-stage
  upload/mapping/preview wizard (summary cards, validation table, error report link,
  `data-confirm` import button) with no inline scripts or styles;
  `resources/views/students/index.blade.php` adds an **Import guardians** button gated by
  `guardians.manage`.
- New `GuardianImportWizardTest` **4 tests / 123 assertions** covers permission/template/
  tenant/user/token boundaries, empty upload rejection, mapping validation, dry-run no-write
  preview, error report CSV, confirm guardian reuse/first-primary/unverified phone/audit/
  state deletion, confirm-before-preview rejection, row validation failures and
  inactive/cross-school rejection with confirm-time status recheck.
- No permissions (87), roles (17), migrations/tables (24/91), schedules, dependencies or
  config/env keys changed; 6 new web routes raise the total to **354 routes** (298 web + 53
  API v1 + 2 callbacks + 1 CSP report) and Blade views changed (new wizard view + students
  index link). Full suite **288 tests / 6566 assertions** across 50 classes. Pass 48 code
  pushed to `astawus/astu` (`main`, commit `d5190b8`); GitHub Actions CI run `51122509553`
  passed all four jobs (`tests` 288/6566 on SQLite, `database` MariaDB 10.11 migrations/
  seeders + 288/6566, `lint`, `static`).

### 3.38 Custom report builder with saved definitions and local snapshots (pass 49)

- New `report_definitions` table/migration (`2026_12_23_020656_create_report_definitions_table.php`)
  and `App\Models\ReportDefinition` model/factory: school-scoped `name` (trimmed, unique per
  school), `type` in `students|attendance|finance|results|library|staff_attendance|staff_leave`
  (pass 72 adds the last three sources), JSON `filters`, `schedule` in
  `none|daily|weekly|monthly`, snapshot state (`last_run_at`, `last_status` in
  `generated|failed`, `last_row_count`, `last_error`), `created_by`/`updated_by` user
  references, index `(school_id, schedule)` and `isDue()` using 1/7/30-day schedule
  intervals.
- New `App\Services\ReportBuilderService` validates filter values against school-scoped
  records and type rules: `students` (academic year, grade level, section, student status
  defaulting to active), `attendance` (those plus attendance status and `date_from`/`date_to`
  range), `finance` (academic year, category, invoice status) and `results` (academic year,
  grade, section, subject, exam, publication state); filters are normalized to the keys
  allowed for the type, options and filter descriptions are built for the UI, dry-run
  previews return the first 25 formatted rows plus total count with no writes, filtered CSV
  exports stream in 500-row chunks, and snapshots are written only to local disk under
  `reports/{schoolId}/definition-{id}.csv` (never emailed or uploaded). Snapshot success
  audits `report.snapshot_generated`; failures delete partial files, record
  `last_status=failed`/`last_row_count=0`/`last_error` and audit `report.snapshot_failed`.
- New `App\Http\Controllers\ReportDefinitionController` adds 8 web routes:
  `reports.custom.index` (`GET /reports/custom`, `reports.view`) with create/edit builder
  form, saved definitions and filter descriptions; `reports.custom.preview`
  (`GET /reports/custom/{definition}/preview`, `reports.view`, dry-run preview);
  `reports.custom.store` (`POST /reports/custom`), `reports.custom.update`
  (`PUT /reports/custom/{definition}`), `reports.custom.destroy`
  (`DELETE /reports/custom/{definition}`) and `reports.custom.snapshot`
  (`POST /reports/custom/{definition}/snapshot`, manual local snapshot) under the new
  `reports.custom` permission; `reports.custom.export` (`GET /reports/custom/{definition}/export`,
  filtered streaming CSV) and `reports.custom.snapshot.download`
  (`GET /reports/custom/{definition}/snapshot`, local snapshot download) under
  `reports.export`. All actions enforce tenant isolation via `ensureTenant()` (cross-school
  definitions return 404). Creating/updating validates trimmed names unique per school and
  filters; updating type or normalized filters clears any stale snapshot (recording
  `snapshot_cleared` in `report.definition_updated`), deletion clears the snapshot and
  audits `report.definition_deleted`. Manual snapshot failures redirect back with an error
  flash and record the failure honestly.
- New `App\Console\Commands\RunScheduledReportsCommand` (`reports:run-scheduled {--school=}
  {--dry-run}`): supports all schools or a school ID/code (unknown returns failure), selects
  only due scheduled definitions, dry-run lists `would_generate` without snapshots or
  audits, non-dry-run generates snapshots, records failures and exits failure when any
  snapshot fails. Scheduled daily at 02:45 with `withoutOverlapping()` in
  `routes/console.php`.
- New `resources/views/reports/custom/{index,preview}.blade.php` (CSP-safe, no inline
  scripts/styles, labelled form controls, `data-confirm` on snapshot/delete actions) and a
  **Custom reports** link on `resources/views/reports/index.blade.php`.
  `AccessControlSeeder` adds `reports.custom` (Build and schedule custom reports) granted to
  `multi_school_admin`, `principal`, `academic_director`, `registrar`, `exam_officer` and
  `finance_officer` (plus `school_admin`/`super_admin` via wildcard), raising permissions to
  88 with roles unchanged at 17.
- New `CustomReportBuilderTest` **4 tests / 228 assertions** covers permission/tenant/
  validation boundaries, CRUD/filtered previews/CSV exports for all four types, local
  snapshot generation/download/failure, `reports:run-scheduled` dry-run/due/school filter/
  failure exit, snapshot preservation/clearing on update, deletion cleanup and audits.
  Suite **292 tests / 6818 assertions** across 51 classes; **362 routes** (306 web + 53 API
  v1 + 2 callbacks + 1 CSP report); 25 migrations (22 application + 3 framework), 92 tables,
  88 permissions, 17 roles, 9 schedules; local MariaDB migration/rollback/re-apply and
  seeder verified. Pass 49 code pushed to `astawus/astu` (`main`, commit `c33c0c1`);
  GitHub Actions CI run `51227228758` passed all four jobs (`tests` 292/6818 on SQLite,
  `database` MariaDB 10.11 migrations/seeders + 292/6818, `lint`, `static`).

### 3.39 Scheduled custom report snapshot delivery (pass 50)

- New migration `2026_12_23_025535_add_delivery_settings_to_report_definitions_table.php`
  adds nullable `delivery_email` (string 190), boolean `delivery_offsite` (default false)
  and nullable `last_delivery_at`/`last_delivery_status` (20)/`last_delivery_error` (500) to
  `report_definitions`; `ReportDefinition` adds honest `hasDelivery()`, `deliveryLabel()`
  and `deliveryStatusLabel()` helpers with statuses `sent|queued|uploaded|accepted|partial|failed`.
  New `config/reports.php` reads optional `REPORT_OFFSITE_DISK` (empty default disables
  off-site upload) and `REPORT_OFFSITE_PATH` (default `reports`); `.env.example` documents
  both; no dependencies added.
- New `App\Services\ReportDeliveryService` delivers only scheduled snapshot files for
  definitions that opt in: email attaches the CSV (`text/csv`) through the existing
  `EmailNotifier::queueWithAttachment()`/`SendEmailJob`/`EmailManager`/`SchoolNotificationMail`
  pipeline (attachment preserved across queue retries; default `log` mailer records
  `EmailLog` status `unconfigured` and is not accepted); off-site upload writes
  `{REPORT_OFFSITE_PATH}/{school_id}/definition-{id}/{filename}` plus a `.sha256` checksum
  sidecar to `REPORT_OFFSITE_DISK` and removes uploaded artifacts on failure. Outcomes are
  honestly classified (`sent`, `queued`, `uploaded`, `accepted`, `partial`, `failed`),
  stored in `last_delivery_*` and audited `report.delivery_completed`/
  `report.delivery_partial`/`report.delivery_failed`; manual snapshots remain local only.
- `ReportDefinitionController` validates delivery email/offsite settings and requires both
  route access and `reports.export` to configure delivery: `reports.custom`-only updates
  preserve existing delivery settings and return 403 when attempting to set delivery;
  changing delivery settings clears prior delivery state without clearing a valid snapshot;
  type/filter changes clear snapshot and delivery state; snapshot failures clear delivery
  state; cross-school 404 and unique-per-school name rules remain.
- `RunScheduledReportsCommand` (`reports:run-scheduled {--school=} {--dry-run}`) reports
  delivery configuration in dry-run/table output, delivers configured scheduled snapshots,
  leaves manual snapshots local only, prints accepted/failed delivery counts and exits
  failure on any snapshot or delivery failure; views `reports/custom/{index,preview}.blade.php`
  display delivery configuration, last delivery status/error and honest wording (CSP-safe,
  labelled controls).
- New `ReportDeliveryTest` **3 tests / 133 assertions** covers delivery permission/
  validation/preservation/tenant boundaries, scheduled email attachment + off-site upload
  with `.sha256` sidecar and audits, manual snapshots staying local, and honest
  unconfigured-mailer/missing-disk/partial-failure outcomes with cleanup and command
  failure exit. Suite **295 tests / 6953 assertions** across 51 classes; **362 routes**
  unchanged (306 web + 53 API v1 + 2 callbacks + 1 CSP report); 26 migrations (23 application
  + 3 framework), 92 tables, 88 permissions, 17 roles, 9 schedules; local MariaDB
  migration/rollback/re-apply and seeder verified. Pass 50 code pushed to `astawus/astu`
  (`main`, commit `87d17e4`); GitHub Actions CI run `51234301313` passed all four jobs
  (`tests` 295/6953 on SQLite, `database` MariaDB 10.11 migrations/seeders + 295/6953,
  `lint`, `static`).

### 3.40 Explicit finance adjustment ledger records (pass 51)

- New migration `2026_12_23_123141_create_finance_adjustments_table.php` and
  `App\Models\FinanceAdjustment` model/factory create `finance_adjustments`: `school_id` and
  `student_id` cascade FKs; nullable `academic_year_id`/`fee_type_id`/`invoice_id`/`refund_id`/
  `scholarship_id` FKs (null on delete; unique `refund_id` and `scholarship_id` allow one
  adjustment per source); unique `reference_number` (`ADJ-{SCHOOLCODE}-{YYYYMM}-{5 random
  uppercase}`); `source` (`manual|refund|scholarship`), `direction` (`credit|debit`), decimal
  `amount`, `currency` (default `ETB`), `reason`, nullable `recorded_by`/`recorded_at`,
  timestamps and `(school_id, student_id)`/`(school_id, source)` indexes;
  `Refund::adjustment()` and `Scholarship::adjustment()` expose has-one relations.
- New `App\Services\FinanceAdjustmentService` records explicit ledger entries only and never
  mutates payments, receipts, refunds, scholarships or invoice balances/status. Refund
  adjustments require an approved same-school refund with no existing adjustment, force
  `credit`, derive student/year/invoice and cap amount at the approved refund; scholarship
  adjustments require an active same-school scholarship with no existing adjustment, force
  `credit`, derive student/year/fee type, enforce the fixed `discount_amount` cap when set
  and accept an optional same-student invoice; manual adjustments require a same-school
  student, explicit direction, positive amount (≤ 100,000,000), reason (≤ 1,000 chars) and
  optional school-scoped year/fee type/same-student invoice. Transactions/locks reject
  duplicates and invalid sources with `ValidationException`.
- New `App\Http\Controllers\Finance\AdjustmentController` adds 2 web routes:
  `GET /finance/adjustments` (`finance.adjustments.index`, gated by `finance.view`) with
  source/direction/search filters, credit/debit/net stats, eligible approved-refund/active-
  scholarship target lists and the ledger table; `POST /finance/adjustments`
  (`finance.adjustments.store`, gated by `finance.adjust`) records entries and audits
  `finance.adjustment_recorded`. View `resources/views/finance/adjustments/index.blade.php`
  is CSP-safe, labelled, shows an explicit no-mutation notice (read-only for finance viewers)
  and adds a sidebar Adjustments link.
- `AccessControlSeeder` adds `finance.adjust` (Record finance adjustment entries) granted to
  `finance_officer` plus `school_admin`/`super_admin` wildcards, raising permissions to 89
  with roles unchanged at 17. New `FinanceAdjustmentTest` **4 tests / 157 assertions** covers
  permission/role/tenant/validation boundaries, manual entries leaving invoices/payments
  untouched, approved-refund and active-scholarship entries with caps/duplicate/cross-tenant
  rejection and no invoice mutation, and direct service validation.
- Suite **299 tests / 7128 assertions** across 52 classes; **364 routes** (308 web + 53 API
  v1 + 2 callbacks + 1 CSP report); 27 migrations (24 application + 3 framework), 93 tables,
  89 permissions, 17 roles, 9 schedules; local MariaDB migration/rollback/re-apply and seeder
  verified. Pass 51 code pushed to `astawus/astu` (`main`, commit `b97744a`); GitHub Actions
  CI run `51335504811` passed all four jobs (`tests` 299/7128 on SQLite, `database` MariaDB
  10.11 migrations/seeders + 299/7128, `lint`, `static`). Limits: entries are explicit ledger
  records only; no automatic payment/invoice mutation and no full double-entry
  general-ledger/accounting module (K-42).
- Maintenance pass 52 added local-only sample data (`database/seeders/AbadirSecondarySchoolSeeder.php`,
  production guard, not in `DatabaseSeeder`, manual `db:seed --class=AbadirSecondarySchoolSeeder`)
  for **Abadir Secondary School** (`ABADIR`): 16 users (platform admin plus school admin,
  registrar, finance officer, librarian, 8 teachers, 2 students, parent; local demo credentials
  `@abadir.school.test` / `Abadir@Demo2026`, privileged roles still require 2FA), 30 students,
  8 teachers, 30 guardians, 8 subjects, 6 sections, 3 courses, 2 exams, finance invoices,
  attendance, timetable, library loans and announcements. Fixed the missing
  `ResultApproval::user()` relation (exam detail 500 with approvals; `ExamResultsTest` 4/44)
  and cache-safe array/scalar-only analytics/reports payloads for Laravel 13
  `cache.serializable_classes=false` (`AnalyticsCachingTest` 11/167). Seeded MariaDB GET
  module checks verified student/parent/teacher/librarian pages, privileged 2FA redirects and
  cross-role 403 denials. Suite **299 tests / 7145 assertions** across 52 classes; 364 routes,
  27 migrations, 93 tables, 89 permissions, 17 roles and 9 schedules unchanged; pass 52 code
  commit `cba2ed3` pushed to `astawus/astu` (`main`); CI run `51397849239` passed all four
  jobs (`tests` 299/7145 on SQLite, `database` MariaDB migrations/seeders + 299/7145, `lint`,
  `static`). At pass 52 no SCORM or H5P package support existed and there was no exam-paper
  document upload format; pass 53 adds SCORM 1.2/H5P packages (section 3.41) and exam-paper
  PDF/DOC/DOCX uploads plus Aiken question imports, while SCORM 2004 and external LRS/xAPI
  remain unsupported. LMS `lesson_material` uploads still allow `pdf`, `doc`, `docx`, `ppt`,
  `pptx`, `mp4`, `jpg`, `jpeg`, `png` (max 50 MB, private disk) and video lessons may reference
  an external `video_url`.

### 3.41 Exam paper uploads, Aiken imports and SCORM 1.2 / H5P learning packages (pass 53)

- New migration `2026_12_24_040600_add_exam_paper_and_lms_packages_tables.php` adds nullable
  `paper_path`, `paper_original_name`, `paper_mime_type` (150), `paper_size_bytes`,
  `paper_uploaded_by` (FK `users`, null on delete) and `paper_uploaded_at` to `exams`; creates
  `lms_packages` (school/course/lesson cascade FKs, unique `lesson_id`, `package_type`
  `scorm|h5p`, original name, archive/extract paths, entry point, nullable manifest version,
  JSON metadata, size, uploader, `(school_id, package_type)` index) and
  `lms_package_attempts` (school/package/student cascade FKs, `completion_status` default
  `not_attempted`, nullable `success_status`, score raw/min/max, lesson location, suspend
  data, session time, attempt count, started/last-committed/completed timestamps, unique
  `(lms_package_id, student_id)` and `(school_id, student_id)` index). New `LmsPackage`/
  `LmsPackageAttempt` models/factories and `Lesson::package()` relation; models clean up
  stored package files on replace/delete/lesson/course deletion. No permission, role,
  schedule, `.env` or config key changes.
- Exam paper routes: `POST /exams/{exam}/paper` (`exams.paper.store`, `exams.create`),
  `GET /exams/{exam}/paper` (`exams.paper.download`, `exams.view`) and
  `DELETE /exams/{exam}/paper` (`exams.paper.destroy`, `exams.create`) with tenant/section
  authorisation. Uploads use `config/uploads.php` profile `exam_paper` (`pdf`, `doc`, `docx`,
  max 20 MB, private local disk `exams/papers`), validate actual content through
  `UploadService`/`UploadScanner`, replace old files only after validation, stream downloads
  with stored original name/MIME and `X-Content-Type-Options: nosniff`, delete stored files
  on removal, return 404 when absent and audit `exam.paper_uploaded`/`exam.paper_deleted`.
- Aiken import: new `App\Services\AikenExamImporter` and `POST /exams/{exam}/questions/import`
  (`exams.questions.import`, `question_bank.manage` + section authorisation) accepts pasted
  `aiken_text` and/or UTF-8 `.txt` `aiken_file` via `exam_aiken` profile (1 MB) with optional
  per-question marks (`0.5`-`100`, default 1). Parses blocks with a question, at least two
  `A)`/`A.` options and one case-insensitive `ANSWER: X` line, caps imports at 500 questions,
  continues existing numbering, writes `ExamQuestion`/`QuestionOption` rows transactionally
  only when there are zero structured per-question/line errors (`question`, `line`,
  `message`) and audits `exam.questions_imported`. `exams.show` adds labelled paper upload/
  download/delete (with `data-confirm`) and Aiken import panels with structured error display.
- SCORM 1.2/H5P packages: new `App\Services\LmsPackageService` and
  `App\Http\Controllers\Lms\PackageController` add `POST /lms/lessons/{lesson}/package`
  (`lms.packages.store`), `DELETE /lms/packages/{package}` (`lms.packages.destroy`),
  `GET /lms/packages/{package}/launch` (`lms.packages.launch` plus manager/enrolled access),
  `POST /lms/packages/{package}/progress` (`lms.packages.progress`, enrolled students only)
  and public tokenised `GET /lms/packages/{package}/runtime/{token}/{path?}`. Install accepts
  `scorm_package` (`.zip`) or `h5p_package` (`.h5p`, new `h5p` extension to `application/zip`)
  profiles with `allow_active_content` package scanning in `UploadScanner::scanPackage()`/
  `UploadService`: required HTML/JS/SVG assets are allowed while PHP/server scripts,
  traversal paths, nested/encrypted archives, expansion/entry limits and malware/EICAR are
  blocked. One package per lesson; replacement/deletion/lesson/course deletion cleans up
  archives and extracted files.
- Validation/runtime: SCORM requires a valid root `imsmanifest.xml` (no DOCTYPE/ENTITY, no
  SCORM 2004) and an existing launchable entry point; H5P requires root `h5p.json` +
  `content/content.json`, validates transitive `preloadedDependencies`, every
  `library.json`/asset and dependency cycles, topologically sorts libraries and stores
  `metadata.libraries`/`styles`/`scripts`/`mainLibraryVersion` for server-built
  `H5PIntegration`. Launch renders in a sandboxed iframe (`sandbox="allow-scripts"`, no
  `allow-same-origin`) with `postMessage`; SCORM entry HTML gets `window.IEMS_SCORM_STATE`
  plus nonce'd `scorm-api.js` `window.API` shim, and H5P uses locally vendored MIT
  `h5p-standalone` 3.8.2 under `public/vendor/h5p-standalone` (self-hosted, no CDN/npm/Vite
  change) with `h5p-player.js`/`h5p-bridge.js`/`h5p-runtime.css`/`lms-package-player.js`.
  Runtime assets require short-lived HMAC tokens bound to package/school/user and revalidate
  active user, package course and current manager/enrolment access on every asset request.
  Successful runtime responses use `SecurityHeaders` profile `package_runtime`
  (`frame-ancestors 'self' origin`, `X-Frame-Options: SAMEORIGIN`, relaxed script/style CSP);
  failed runtime requests and normal pages/API/errors keep strict `frame-ancestors 'none'`/
  `X-Frame-Options: DENY`.
- Progress honesty: launch creates/updates `lms_package_attempts` (`attempt_count`/`started_at`);
  progress validates `source` matches package type, statuses (`not_attempted|incomplete|completed`,
  `passed|failed|unknown`), score/location/suspend/session bounds, student enrolment and
  tenant scope. Only actual runtime payloads are recorded (never faked); passed/failed marks
  completion, `completed_at` is set and `LessonProgress` is marked complete only when the
  attempt is completed; install/delete/launch/progress audit `lms.package_installed`/
  `lms.package_deleted`/`lms.package_launched`/`lms.package_progress`.
- New `ExamPaperAndAikenImportTest` **7 tests / 166 assertions** and `LmsPackagesTest`
  **9 tests / 572 assertions**; `SecurityHeadersTest` 13/445 and `AccessibilityTest` 14/1558
  updated for new CSP-safe/labelled views. Full suite **315 tests / 7901 assertions** across
  54 classes; **373 routes** (317 web + 53 API v1 + 2 callbacks + 1 CSP report); 28
  migrations (25 application + 3 framework), 95 tables, 80 models, 35 factories, 89
  permissions, 17 roles, 9 schedules; local MariaDB migration applied, rolled back and
  re-applied. Code commit `42e43ee` pushed to `astawus/astu` (`main`); GitHub Actions CI run
  `51539318724` passed all four jobs (`tests` 315/7901 on SQLite, `database` MariaDB 10.11
  migrations/seeders + 315/7901, `lint`, `static`).

### 3.42 OpenAPI 3.1 contract for API v1 (pass 54)

- New `App\Services\OpenApiSpecification` builds an OpenAPI **3.1.0** document (`info.title`
  `IEMS REST API`, `info.version` `1.0.0`, server `/api/v1`, 14 tags) from the registered
  `api.v1.*` routes and declared operation metadata: sorted paths/operations, unique
  `operationId`s, path/query parameters, request bodies and `$ref` component schemas/responses,
  `bearerAuth` (`http`/`bearer`) on secured operations with empty `security` on public
  `openapi.json`/`health`/`auth/login`, `429` on every operation, `401`/`403` on secured
  routes, `404` where path parameters exist, and `x-route-name`/`x-permission`/
  `x-tenant-scoped` metadata; a route without metadata fails fast with `LogicException`.
- New `App\Http\Controllers\Api\OpenApiController@show` and public
  `GET /api/v1/openapi.json` (`api.v1.openapi`, `throttle:api`, no auth or tenant middleware)
  serve the document with the normal API security headers/CSP.
- New `OpenApiSpecificationTest` **5 tests / 1790 assertions** cover the public endpoint/CSP
  headers and OpenAPI 3.1 structure, exact route/security/tenant/permission metadata coverage,
  `$ref` resolution and unique operationIds/path parameters, live error schemas and live
  success payload schemas for all 54 operations. Full suite **320 tests / 9691 assertions**
  across 55 classes; **374 routes** (317 web + 54 API v1 + 2 callbacks + 1 CSP report); 28
  migrations (25 application + 3 framework), 95 tables, 80 models, 35 factories, 89
  permissions, 17 roles and 9 schedules unchanged; no new dependencies/config/env keys/views/UI
  or payload changes. Code commit `dc6f0ca` pushed to `astawus/astu` (`main`); GitHub Actions
  CI run `51546954713` passed all four jobs (`tests` 320/9691 on SQLite, `database` MariaDB
  10.11 migrations/seeders + 320/9691, `lint`, `static`).

### 3.43 Browser API client SDK, PWA static-shell baseline and accessibility/PDF fixes (pass 55)

- New `public/assets/iems-api-client.js` is a zero-dependency UMD/global `IemsApi` SDK
  (version `1.0.0`) exposing all 54 OpenAPI operationIds as named prototype methods and via
  `operation(operationId, options)`, plus `request(method, path, options)`, `setToken`,
  `setSchoolId`, `getToken`, `IemsApi.operations`, `IemsApi.version` and
  `IemsApi.IemsApiError`. Constructor options are `baseUrl` (manifest-relative `api/v1/` or
  `/api/v1` fallback), `token`, `schoolId`, `headers`, `timeout` and `fetch`; requests handle
  encoded path parameters, sorted query parameters with repeated array values, JSON bodies,
  case-insensitive default headers (`Accept: application/json`, `Authorization: Bearer ...`,
  `X-School-Id`, plus `Content-Type: application/json` only with a body), JSON/text response
  parsing, `AbortController` timeouts and `IemsApiError` (`name`, `message`, `status`, `body`,
  `response`) for HTTP, network, timeout, missing path-parameter and unknown-operation
  failures. `authLogin` stores `data.token`; `authLogout`/`authLogoutAll` clear it.
- New PWA static-shell baseline: `public/manifest.webmanifest` (`IEMS` name/short name,
  relative `start_url`/`scope`, `standalone`, theme/background colors, 192/512 PNG icons,
  512 maskable icon and apple-touch icon under `public/assets/pwa/`), `public/sw.js`
  (versioned `iems-static-*` cache precaching static shell assets only; same-origin GET
  `assets/`/`vendor/` cache-first with cache-only `response.ok && response.type === 'basic'`;
  navigations network-first with `public/offline.html` fallback and never caching HTML;
  `api/`, cross-origin, outside-scope and non-GET requests bypass the cache),
  accessible script-free `public/offline.html`, `resources/views/partials/pwa.blade.php`
  included by all 7 HTML layouts and manifest-relative service-worker registration in
  `public/assets/app.js`. Existing CSP already allows `manifest-src 'self'` and
  `worker-src 'self'`; service workers require HTTPS or localhost. At pass 55 there was no
  offline authenticated data store, offline attendance capture/conflict sync, push
  notification flow or native app wrapper; pass 63 adds attendance-only offline capture with
  conflict-safe sync (section 3.51), pass 64 adds mobile-first stacked tables and
  keyboard-focusable horizontal scroll regions (section 3.52), and pass 65 adds illustrated
  accessible empty states and the permission-filtered school onboarding checklist (section
  3.53), pass 66 adds bulk-action toolbars and selection helpers for marks, attendance and
  invoices (section 3.54), pass 67 adds CSP-safe early theme bootstrap `assets/theme.js`,
  accessible light/dark toggles, dark CSS/SVG/Chart.js theme tokens and cache v2 precaching
  (section 3.55), and pass 68 adds tracked queued report-card/transcript PDF generation,
  owner-only downloads, a PDF downloads panel and daily export pruning (section 3.56), while
  general offline authenticated data storage, push notifications, a native wrapper, manual
  real-browser offline/PWA verification and real-device table/empty-state/checklist/bulk-
  action/dark-mode visual/keyboard/screen-reader checks remain.
- Pass 55 accessibility/PDF static-audit fixes: `aria-label="Close"` on all 21 modal
  `.btn-close` buttons across 10 Blade views; all four PDF templates
  (`results/pdf/report-card.blade.php`, `results/pdf/transcript.blade.php`,
  `finance/payments/receipt-pdf.blade.php`, `library/pdf/labels.blade.php`) gain `lang="en"`,
  document titles, `@page` print margins, page-break protection, repeating `thead` headers,
  `scope="col"`/`scope="row"` headers where tabular and WCAG AA text/background contrast
  colors (`#475569`/`#2563d9`, removing failing `#94a3b8`).
- New `ClientSdkTest` **3 tests / 65 assertions** (operation table matches all OpenAPI
  operationIds, Node fake-fetch auth/header/query/path/body/login/logout/error/timeout
  behavior; skipped when Node is unavailable) and `PwaBaselineTest` **5 tests / 93
  assertions** (manifest/icon/MIME checks, service-worker static-only/fallback/never-cache-
  API-or-authenticated-HTML checks, PWA partial in all 7 layouts with metadata/CSP, accessible
  offline page, `node --check` syntax checks). `AccessibilityTest` is now **17 tests / 1701
  assertions**. Full suite **331 tests / 9994 assertions** across 57 classes; **374 routes**
  (317 web + 54 API v1 + 2 callbacks + 1 CSP report); 28 migrations (25 application + 3
  framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles and 9 schedules
  unchanged; no dependency, config/env key, route or payload changes. Code commit `df8ffa4`
  pushed to `astawus/astu` (`main`); GitHub Actions CI run `51639304688` passed all four jobs
  (`tests` 331/9994 on SQLite, `database` MariaDB 10.11 migrations/seeders + 331/9994,
  `lint`, `static`). Manual WCAG 2.1 AA/PDF visual+accessibility audits (K-61/K-40) and live
  external credentials (K-01/K-03/K-43/K-52) remain outstanding.

### 3.44 Item analysis verification and hardening (pass 56)

- `ExamController` applies section authorization to exam show/marks/submit/approve/publish/
  lock, question create/delete, response entry and analysis; written response marks are
  validated within each question's maximum before writing.
- `ItemAnalysisService` excludes responses from unmarked students (absent students still
  count as zero) so response/unanswered/distractor statistics stay aligned with the marked
  cohort; new `ItemAnalysisTest` **5 tests / 137 assertions** covers response entry/objective
  auto-scoring/written marks, descriptive statistics, difficulty, 27% upper/lower
  discrimination, point-biserial correlation, distractor percentages, unanswered counts,
  `<4` marked-student warning, absent/unmarked edge cases, mark bounds, enrollment validation,
  section authorization, tenant 404 isolation and rendered views.
- Full suite **336 tests / 10131 assertions** across 58 classes; 374 routes, 28 migrations,
  95 tables, 80 models, 35 factories, 89 permissions, 17 roles and 9 schedules unchanged; no
  view/config/env/dependency changes. Code commit `3e64e7c`; CI run 51838485917 (commit `641ede4`) passed all four jobs.

### 3.45 Course publication approval and messaging recipient restrictions (pass 57)

- New migration `2026_12_25_042212_add_publication_approval_to_courses_table` adds nullable
  `courses.submitted_by`/`approved_by` user FKs (`nullOnDelete`), `submitted_at`,
  `approved_at` and `publication_note`; `Course` adds `submitter()`/`approver()` relations
  and casts; `CourseFactory` adds `pending()`/`archived()` states.
- `Lms\CourseController` replaces `togglePublish` with `submitForPublication` (course
  managers/creators/instructors; draft/archived -> pending, clearing prior approval
  metadata), `approvePublication` (`lms.courses.publish`; pending -> published with
  approver/time), `rejectPublication` (`lms.courses.publish`; pending -> draft with required
  note max 1000) and `unpublish` (`lms.courses.publish`; published -> archived keeping
  existing enrollments); status guards, tenant 404s and audit actions
  `lms.course_submitted_for_publication`, `lms.course_publication_approved`,
  `lms.course_publication_rejected` and `lms.course_unpublished`; course index gains a
  status filter and show view displays approval metadata/notes with reviewer-only controls.
- `AccessControlSeeder` grants `lms.courses.publish` to `principal` and removes it from
  `instructor` (academic director and wildcard admins retain it; catalogue remains 89
  permissions / 17 roles; re-run seeder on existing databases).
- New `App\Services\MessageRecipientService` computes active, same-school, non-self allowed
  recipients: students -> assigned section/class teachers and enrolled-course instructors;
  teachers/instructors -> same-school staff colleagues plus authorized students/guardians;
  parents -> their children's teachers plus oversight-permission staff; `messages.oversight`
  roles retain school-wide recipient access. `MessageController@create/store` enforce the
  allow-list (disallowed or inactive same-school recipients fail validation; cross-school IDs
  are still ignored); non-participant oversight viewing is read-only and audited
  (`message.thread_oversight_viewed`), and replies are participant-only.
- New `CoursePublicationAndMessagingTest` **2 tests / 139 assertions** covers the approval/
  rejection/resubmission/unpublish lifecycle, status and permission guards, creator/
  instructor submission, instructor self-approval denial, tenant 404s, audit/UI behavior,
  role-based recipient visibility/blocking for students/teachers/parents/principals,
  inactive/cross-school exclusion, audited read-only oversight viewing and participant-only
  replies. Full suite **338 tests / 10272 assertions** across 59 classes; **377 routes**
  (320 web + 54 API v1 + 2 callbacks + 1 CSP report); 29 migrations (26 application + 3
  framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles and 9 schedules;
  migration verified on SQLite fresh/rollback/re-apply; `pint` clean, `view:cache` compiled
  and cleared; no dependency/config/env changes. Code commit `516ccb3`; CI run 51838485917
  passed all four jobs. Manual WCAG/PDF audits and live external credentials remain outstanding.

### 3.46 Parent monitoring portal breadth and guardian boundaries (pass 58)

- New `App\Services\ParentPortalService` provides child-scoped aggregates for assignments
  (completion/overdue), LMS learning engagement (enrolments, lesson progress, quiz
  attempts), e-library/physical library resources and loans, published school announcements,
  guardian SMS history/count for the child, payments and invoice obligations, timetable
  sessions and teachers/contact recipients. `LmsMaterial` gains `subject()`/`gradeLevel()`
  relations.
- `Portal\ParentPortalController` adds 9 child-scoped web routes
  (`portal.parent.report-card`, `.timetable`, `.assignments`, `.learning`, `.resources`,
  `.payments`, `.announcements`, `.teachers`, `.notifications`) plus enriched child profile,
  results and attendance pages. Every child route verifies the guardian pivot link (403 for
  unrelated students), enforces tenant ownership (404 cross-school/unknown), audits
  `portal.parent.child_accessed`, validates attendance status filters, and validates
  report-card `academic_year_id`/`term_id` against the child's school (404 for invalid
  periods). Parent accounts without a guardian profile are refused; parent and student
  credentials remain separate.
- New/updated views under `resources/views/portal/parent/` cover linked children, profiles,
  results/report cards, performance graphs (server-rendered SVG with `role="img"` and
  accessible names, no inline styles/scripts), attendance/absence history, timetables,
  assignments, learning engagement, resources/loans, payments, announcements, teachers/school
  contacts, notifications, empty states and shared navigation. Parents retain only
  `messages.use` and `certificates.view` (no `lms.view`), so direct e-library downloads are
  hidden; `GET /messages/create?to={id}` safely prefills only recipients present in
  `MessageRecipientService::allowedRecipients()`.
- New `ParentPortalExperienceTest` **5 tests / 179 assertions** covers linked-child views,
  filters/report-card period validation, SVG graph accessibility, SMS/teacher/oversight
  listings, safe message prefill, empty states, link/tenant boundaries, credential
  separation, invoice ownership and audit logs. Full suite **343 tests / 10490 assertions**
  across 60 classes; **386 routes** (329 web + 54 API v1 + 2 callbacks + 1 CSP report); 29
  migrations (26 application + 3 framework), 95 tables, 80 models, 35 factories, 89
  permissions, 17 roles and 9 schedules; no migration, permission, dependency or config/env
  changes. `pint` clean, `view:cache` compiled and cleared. Code commit `eff3a47`; CI run
  51838485917 passed all four jobs. Manual WCAG/PDF audits and live provider credentials remain
  outstanding.

### 3.47 School-fee/LMS billing separation, LMS fee policy and separate finance reporting (modules 40 and 42, pass 59)

- New migration `2026_12_25_070000_add_billing_policy_and_reporting_support.php` adds
  `courses.optional_pricing_enabled` (boolean default false), `fee_structures.effective_date`
  (nullable date), `invoices.course_id` (nullable FK null on delete), `fee_category`,
  `billing_period`, `discount_amount`/`scholarship_amount` (`decimal(12,2)` default 0), index
  `invoices_student_category_course_index`, and `fee_exemptions` (school/student cascade FKs,
  nullable academic-year FK, `fee_category` default `lms_access`, reason, validity window,
  active flag, nullable approver FK, lookup index). New `FeeExemption` model
  (`lms_access|optional_course|school_fees|all`) and factory.
- Fee structures cover admission, tuition, registration, examination, laboratory, library,
  transport, boarding, uniform, LMS and other categories and support `effective_date`; future
  structures are skipped until reached. `FinanceService::generateInvoices()` keeps school
  fees separate from LMS access fees (`category=lms`, `fee_category=lms_access`, `LMS-`
  numbering), applies active exemptions (non-retroactive, matching category or `all`,
  optional year/validity window), configured discount percentages and active scholarships,
  marks zero-payable invoices paid, stays idempotent and never rewrites existing invoices.
- School Settings configure the LMS access fee (default 500 ETB) with enabled switch, fee
  amount, billing period (`one_time|monthly|per_semester|annual|other`), effective date, due
  date/due days, grace period, validity days, renewal switch, suspension rule
  (`suspend_after_grace|immediate|none`), refund policy metadata (`administrative_review|
  no_refund|pro_rata`), LMS/school-fee discount percentages, optional-course billing period
  (default `one_time`) and compulsory-material exemption. `LmsAccessService` evaluates
  lifecycle states (`not_required`, `exempt`, `payment_required`, `pending_payment`,
  `active`, `grace_period`, `expired`, `overdue`, `suspended`) with cycle roll-forward for
  past-anchored monthly/semester periods.
- Access decisions consider active student status, active/authorised school, published
  same-school course, grade eligibility, active enrolment, verified payment status where
  applicable, validity period and institutional exemptions. Pending, manual and online
  submissions never unlock access; duplicate provider-reference/callback/idempotency
  safeguards remain. Only payment-gated denials create invoices (ineligible courses return
  `payment_required=false` and are never invoiced). Compulsory school-provided materials
  remain accessible regardless of optional LMS fee status.
- Optional/public supplementary paid courses can enable independent pricing via
  `courses.optional_pricing_enabled` (or `course_type=public` with a positive price),
  creating `optional_course` invoices linked to `course_id`; default supplementary paid
  courses continue to use the single LMS access fee.
- Tenant-scoped audited finance exemption CRUD (`GET/POST /finance/fee-exemptions`, toggle,
  delete under existing `finance.manage`) with sidebar link and `finance/fee-exemptions`
  view; exemptions never mutate existing invoices. Portal/API invoice actions enforce
  same-school ownership.
- Module 42 finance reports (`GET /finance/reports`, `finance.reports`): mutually exclusive
  revenue streams (school fees, LMS, optional course, registration, other, total),
  billed/collected/outstanding, discounts/scholarships, active exemptions, collection rate,
  payment-method/category/grade summaries, refunds (pending/approved/rejected counts and
  amounts), verified daily/monthly/annual transactions, recent receipts/payment history,
  school summary, and admin/instructor revenue shares configured in Finance settings
  (disabled by default, combined ≤100% validated, shown only when enabled; report-only, no
  payout ledger).
- New `BillingPolicyAndReportingTest` **8 tests / 204 assertions** covers fee separation,
  discounts/scholarships/exemptions/effective dates, LMS lifecycle/grace/renewal/suspension/
  refund policy settings, optional-course pricing and compulsory materials, account/school/
  grade/publication/tenant boundaries without invoicing ineligible courses, exemption CRUD
  management, reports/revenue shares and validation. Full suite **351 tests / 10741
  assertions** across 61 classes; **390 routes** (333 web + 54 API v1 + 2 callbacks + 1 CSP
  report); 30 migrations (27 application + 3 framework), 96 tables, 81 models, 36 factories,
  89 permissions, 17 roles and 9 schedules unchanged; no new permissions/roles/dependencies/
  config/env keys. Migration verified on SQLite fresh/rollback/re-apply and fresh temp
  database; `pint` clean, `view:cache` compiled and cleared. CI run 51838485917 passed all four jobs including MariaDB 10.11.
  Manual WCAG/PDF audits and live provider credentials remain outstanding.

### 3.48 Student academic performance monitoring and attendance/absenteeism analysis (modules 43 and 44, pass 60)

- Module 43 adds `StudentPerformanceMonitoringService::dashboard()` and
  `StudentMonitoringController` with two tenant-scoped web routes under existing
  `analytics.view`/`throttle:analytics`: `GET /analytics/students`
  (`analytics.students.index`, search/grade/section/status/year filters, pagination, batch
  selected-year averages/attendance) and `GET /analytics/students/{student}`
  (`analytics.students.show`, explicit school and tenant checks, academic-year selection with
  404 for unknown/other-school years). The dashboard integrates approved/published subject
  results and examination scores (via `ResultService`), term and annual averages, attendance
  and absenteeism summaries with consecutive-absence streaks (via
  `AttendanceAnalysisService::studentAttendance()`), assignment completion and LMS activity/
  course progress (via `ParentPortalService`), enrolment history, promotion decisions,
  multi-year/multi-term historical comparisons and trend data. Views
  `resources/views/analytics/students/{index,show}.blade.php` are CSP-safe with an accessible
  Chart.js trend canvas (`studentPerformanceChart`) and `studentTrendData` table; links are
  added from the analytics index, sidebar and student results page. Unpublished marks remain
  excluded.
- Module 44 adds `AttendanceAnalysisService` (`resolvePeriod()`, `thresholds()`,
  `followupEvaluation()`, `analyze()`, `studentAttendance()`, `compareSchools()`,
  `longestConsecutiveAbsences()`). Period precedence: explicit valid `period` wins;
  otherwise `from`/`to` implies `custom`; `date` implies `daily`; empty defaults to
  `monthly`. Monthly accepts `YYYY-MM` or month-to-date; term/annual use selected/current
  term/year dates (or anchor-month fallback when none is configured); reversed ranges are
  swapped; explicit other-school term/year returns 404. School thresholds in
  `School->settings` are `attendance_followup_min_rate` (default 75),
  `attendance_followup_absence_rate` (default 20) and
  `attendance_followup_consecutive_absences` (default 3; `0` disables the streak trigger),
  safely parsed/clamped with empty/non-numeric values falling back to defaults. Summaries
  keep `present` and `late` separate (`rate = (present + late) / total`,
  `absence_rate = absent / total`), sort per-student rows lowest rate first and produce
  subject/section/grade/daily/trend (monthly buckets for term/annual) breakdowns plus
  follow-up reasons.
- `AttendanceController@reports` (`GET /attendance/reports`, `attendance.reports`) renders
  period/anchor/month/from/to/year/term/grade/section/subject/student filters, summary and
  rate cards, a follow-up table with reasons and monitoring links, per-student and breakdown
  tables, accessible `attendanceChart`/`dailyBreakdown` and `attendanceTrendChart`/
  `trendBreakdown`. `GET /attendance/reports/export`
  (`attendance.reports.export`, `attendance.reports`, `throttle:exports`) streams CSV or
  downloads DomPDF (`format=csv|pdf`, unknown format 404) using
  `resources/views/attendance/pdf/reports.blade.php`.
- School Settings add optional validated threshold fields (`0-100` rates, `0-365`
  consecutive days), preserving previous/default values when omitted, with labelled inputs
  and a read-only summary. `PlatformReportController@index` uses `compareSchools()` with
  optional `from`/`to` filtering (default last 30 days, reversed dates swapped) to add
  attendance/absence rates and flagged-student columns alongside finance/SMS summaries.
- New `StudentPerformanceMonitoringTest` **4 tests / 109 assertions** and
  `AttendanceAnalysisTest` **7 tests / 147 assertions**; updated `SecurityHeadersTest`
  (13/471, excludes DomPDF-only `attendance/pdf` from the CSP inline-style scan) and
  `AccessibilityTest` (17/1800). Full suite **362 tests / 11032 assertions** across 63
  classes; **393 routes** (336 web + 54 API v1 + 2 callbacks + 1 CSP report); 30 migrations
  (27 application + 3 framework), 96 tables, 81 models, 36 factories, 89 permissions, 17
  roles and 9 schedules unchanged; 143 Blade views; no schema/permission/dependency/config/env
  changes. `pint` clean, `view:cache` compiled and cleared; CI run 51895385805 (commit
  `e179dd5`) passed all four jobs including MariaDB 10.11 (`tests` 362/11032 SQLite,
  `database` 362/11032 MariaDB, `lint`, `static`).
  Manual WCAG/PDF audits and live provider credentials remain outstanding.

### 3.49 Historical performance regression/prediction and comparative analysis (modules 45 and 46, pass 61)

- Module 45 replaces the small fixed-feature regression with `RegressionService`: it builds
  a deterministic, leakage-free historical student-period dataset from published examination
  marks only, refuses insufficient or single-period data, and uses prior-only predictors
  (prior average, subject performance, attendance/absence, assignment completion and marks,
  LMS engagement, lesson completion, quiz performance and historical academic progress) so
  attendance/records after the target period starts cannot leak into its predictions. The
  split is temporal when at least two target periods exist and otherwise a deterministic
  student holdout. It fits OLS multiple linear regression with feature selection, records
  train/test R²/MAE/RMSE/max/median absolute error/mean bias, runs a held-out logistic
  pass/support classifier at threshold 50 (skipped honestly when training classes are
  insufficient), computes training-only descriptive statistics/correlations/simple
  regressions and a three-period trend/forecast, produces school/grade/section/subject/
  course level forecasts and next-period student forecasts with approximate intervals
  (±1.96 × test RMSE, labelled approximate and not formal prediction intervals), and stores
  model name/version/target/variables/training and testing periods/sample size/validation
  method/metrics/limitations. Observed values are distinguished from estimates; all
  predictions are advisory-only and never independently determine admission, promotion,
  retention, punishment or graduation. `AnalyticsController@index`/`train` and
  `resources/views/analytics/index.blade.php` expose metadata/limitations, evaluation/
  diagnostic/variable/descriptive/simple-regression tables, trend/actual-vs-predicted/
  residual/simple-regression/confidence-interval charts with accessible data tables,
  forecast tables, model history and disclaimers under `/analytics` and
  `POST /analytics/predict`. `RegressionService::multiSchoolForecasts()` combines each
  school's latest independently trained model's stored school-level forecast for platform
  reporting without cross-school training.
- Module 46 adds `ComparativeAnalysisService` (`analyze()`, `compareSchools()`) computing
  observed school-level indicators and comparisons across schools, grades, sections,
  subjects, courses, academic years and terms for attendance, examination performance,
  student progression, LMS engagement (lessons/quizzes/assignments/engagement) and course
  completion, with filter narrowing, accessible visualizations/data tables and honest
  no-data states; progression/promotion outcomes are excluded when a specific term is
  selected and the views state this. `ComparativeAnalysisController` serves
  `GET /analytics/comparison` (`analytics.comparison`, `can:analytics.view`,
  `throttle:analytics`, defaults to the current academic year when available) with
  `resources/views/analytics/comparison.blade.php`; `PlatformReportController@comparison`
  serves `GET /platform/reports/comparison` (`platform.reports.comparison`,
  `can:platform.reports.view`, `throttle:reports`, matches shared academic year/term names
  and defaults to all periods) with `resources/views/platform/reports/comparison.blade.php`;
  `PlatformReportController@predictions` serves `GET /platform/reports/predictions`
  (`platform.reports.predictions`, same guard/throttle) with
  `resources/views/platform/reports/predictions.blade.php` showing each school's latest
  stored school-level forecast and an explicit estimated-not-observed disclaimer.
  Cross-school query IDs return 404; school-scoped admins receive 403 on platform
  comparison/predictions; no cross-school model training.
- Migration `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extends
  `predictive_models` (`level`, `model_type`, `target_label`, training/testing period dates,
  `validation_method`, JSON `metrics`/`correlations`/`descriptive_statistics`/
  `simple_regressions`/`trend`/`metadata`, `outcome_threshold`, `limitations`,
  `prediction_date`) and `predictions` (`entity_type`, `entity_id`, `entity_label`,
  `grade_level_id`, `section_id`, `course_id`, `academic_year_id`, `academic_term_id`,
  `target_period`, `is_estimated`, `confidence_lower`, `confidence_upper`, `residual`,
  `classification_label`, `classification_probability`, `prediction_date`, composite
  indexes `predictions_model_split_idx`/`predictions_school_entity_idx`), backfills existing
  `predictions.entity_id` from `student_id`, and restores missing FK indexes before dropping
  composite indexes on rollback. Verified on SQLite fresh/rollback/re-apply and a fresh
  MariaDB 10.11 temporary database dropped afterward (31 migrations = 28 application + 3
  framework, 96 tables unchanged).
- `RegressionServiceTest` **7 tests / 176 assertions** and `ComparativeAnalysisTest`
  **4 tests / 182 assertions** (now 4/189 after pass 62's backward-compatible `matched` key);
  `StudentPerformanceMonitoringTest` stabilized at 4/109 by setting `middle_name => null`.
  Full suite **371 tests / 11425 assertions** across 64 classes at pass 61; **396 routes**
  (339 web + 54 API v1 + 2 callbacks + 1 CSP report); 31 migrations (28 application + 3
  framework), 96 tables, 81 models, 36 factories, 146 Blade views, 78 controllers, 89
  permissions, 17 roles and 9 schedules unchanged; no permission/role/dependency/config/env
  changes and no API v1 changes. `pint` clean, `view:cache` compiled and cleared, strict
  UTF-8 scan and `git diff --check` clean. A follow-up CI fix migration
  `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php` widens
  `predictions.split` for forecast labels (32 migrations = 29 application + 3 framework, 96
  tables); CI run `51942463574` on commit `d8da04c` passed all four jobs. Previous
  CI-verified runs: 51895385805 (commit `e179dd5`, pass 60) and 51838485917 (commit
  `641ede4`, passes 56-59). Manual WCAG/PDF audits and live provider credentials remain
  outstanding.

### 3.50 Educational M&E dashboard and configurable indicator definitions (module 47, pass 62)

- `IndicatorDefinition` holds the built-in 18-metric catalogue (student enrolment, registration
  trends, student attendance, absenteeism, academic achievement, examination results, pass
  rates, failure rates, student retention, promotion, graduation, dropout, LMS enrolment, LMS
  usage, learning progress, course completion, teacher workload and school performance) and
  merges school overrides/custom definitions via `effectiveForSchool()`. Definitions store
  name, definition, numerator/denominator labels, calculation method, data source, reporting
  period, responsible unit, performance threshold/direction and data-quality status, select a
  fixed computed metric (arbitrary formulas are not executed) and can be restored to defaults
  by deleting school rows.
- `MonitoringEvaluationService` evaluates all 18 indicators honestly from observed records
  (reusing `ComparativeAnalysisService::analyze()`) by school, academic year, term, grade,
  section and subject, including registration trend (up to the recent 12 months when no
  period bounds are set), threshold statuses (`meets`/`below`/`above`/`no_threshold`/`no_data`),
  a school-defined threshold disclaimer, academic-year-scoped retention/dropout (dropout =
  transferred + withdrawn proxy), term exclusion of promotion/graduation, a subject note for
  enrolment indicators, teacher workload = active students per active teacher with matching
  assignments and school performance = unweighted mean of available observed percentage rates.
  `ComparativeAnalysisService::analyze()`/`emptyAnalysis()` add a backward-compatible `matched`
  key.
- `MonitoringEvaluationController` serves `GET /analytics/monitoring` (`analytics.monitoring`,
  `can:analytics.view`, `throttle:analytics`) and `GET /platform/reports/monitoring`
  (`platform.reports.monitoring`, `can:platform.reports.view`, `throttle:reports`);
  `IndicatorDefinitionController` serves `GET /indicators/definitions`
  (`indicators.definitions.index`, `can:analytics.view`) and definitions CRUD/restore
  (`indicators.definitions.store/update/destroy/restore`, `can:indicators.manage`),
  tenant-scoped with `indicator_definition.created/updated/deleted/restored` audits.
  Shared `analytics/partials/monitoring-evaluation.blade.php` plus
  `analytics/monitoring.blade.php`, `indicators/definitions.blade.php`,
  `indicators/partials/definition-fields.blade.php` and `platform/reports/monitoring.blade.php`
  provide accessible Chart.js charts/data tables and management UI; `IndicatorController`/
  `EducationalIndicator` expose the new indicator fields; sidebar/analytics/indicators/platform
  report links updated.
- Migration `2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php`
  extends `educational_indicators` (`calculation_method`, `responsible_unit`,
  `performance_threshold`, `threshold_direction`) and creates `indicator_definitions`
  (school-scoped configurable definitions with unique `(school_id, code)` and
  `(school_id, is_active)` index). Verified on SQLite fresh/rollback/re-apply and a fresh
  MariaDB 10.11 temporary database dropped afterward (33 migrations = 30 application + 3
  framework, 97 tables).
- `MonitoringEvaluationTest` **5 tests / 260 assertions** and expanded
  `IndicatorsAndAccountManagementTest` **3 tests / 97 assertions**; updated
  `AccessibilityTest` to 17/1878 and `SecurityHeadersTest` to 13/487; `ComparativeAnalysisTest`
  now 4/189. Full suite **376 tests / 11740 assertions** across 65 classes; **403 routes**
  (346 web + 54 API v1 + 2 callbacks + 1 CSP report); 33 migrations (30 application + 3
  framework), 97 tables, 82 models, 37 factories, 151 Blade views, 80 controllers, 89
  permissions, 17 roles and 9 schedules unchanged; no permission/role/dependency/config/env
  changes and no API v1 changes. `pint` clean, `view:cache` compiled and cleared, strict
  UTF-8 scan and `git diff --check` clean. CI run `51948576654` on commit `6cb7415` passed
  all four jobs including MariaDB 10.11 for pass 62 (prior CI run `51942463574` on commit
  `d8da04c` passed all four jobs for pass 61). Manual WCAG/PDF audits and live provider
  credentials remain outstanding.

### 3.51 Offline attendance capture and conflict-safe sync (F-24, pass 63)

- Migration `2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php` adds
  `attendance_sessions.revision` (unsignedInteger default 1 after `status`) for optimistic
  concurrency and creates `attendance_sync_submissions` (`school_id` cascade FK, nullable
  `user_id` null-on-delete FK, `idempotency_key` 100, `payload_hash` 64, nullable
  `attendance_session_id` null-on-delete FK, `http_status`, `result_status` 20,
  nullable `conflict_code` 40, nullable JSON `response_payload`, timestamps, unique
  `(school_id, idempotency_key)` and index `(school_id, created_at)`); totals become 34
  migrations = 31 application + 3 framework, 98 tables, 83 models.
- New `AttendanceSyncSubmission` model (`STATUS_APPLIED`/`STATUS_CONFLICT`),
  `AttendanceSyncService`, `AttendanceSyncRequest`, `AttendanceSessionPresenter::detail()`
  and shared web `POST /attendance/sync` (`attendance.sync`, `can:attendance.mark`) plus API
  `POST /api/v1/attendance/sync` (`api.v1.attendance.sync`, `can:attendance.mark`). Requests
  validate `idempotency_key` (max 100, `^[A-Za-z0-9._:-]+$`), non-negative `base_revision`,
  optional `base_session_id`, same-school section/subject, date not after today,
  `session_label` ≤40, `remarks` ≤255, non-empty allowed statuses (`present|absent|late|
  excused`) and tenant context (403 otherwise; unauthenticated 401).
- The service normalizes statuses, computes a SHA-256 hash over canonical
  section/subject/date/session_label/base_revision/base_session_id and sorted
  statuses+remarks, and serializes with cache locks per `(school, idempotency_key)` and per
  `(school, section, subject, date)`. Same key+payload+user replays the prior result as HTTP
  200 `status=replayed`/`replayed=true` without mutating records or duplicating
  submissions/audits; key reuse with different payload/user returns HTTP 409
  `idempotency_conflict`; locked registers return `session_locked`; stale/missing
  base revision/session returns `session_changed`; roster mismatches return `roster_changed`.
  Conflict payloads include `base_revision`, `server_revision` and nullable `server_session`
  and conflict submissions are retained; 422 validation failures (including missing current
  academic year, ungraded section or foreign-school students) are not persisted so a corrected
  request can reuse its key.
- Applied syncs create/update the session and records in one transaction and increment
  `revision`, cancel pending absence alerts when absent is corrected, queue absence alerts
  after commit via `AttendanceAlertService::queueForSession()` and audit
  `attendance.synced`; conflicts audit `attendance.sync_conflict`. Unprivileged teachers need
  a matching teacher profile and section/subject assignment (403 otherwise); section-wide
  marking is inferred from `attendance.approve`, `attendance.lock` or
  `school.settings.manage`. Web `store`, register lock and approved correction review
  increment session revision. `AttendanceSessionPresenter::detail()` is the canonical session
  payload (including `revision` and resolved records) shared by API reads and sync responses.
- The mark view adds an offline capture card (connection badge/status, queue list/empty
  state, conflict alert, live regions, hidden `base_revision`/`base_session_id` fields,
  `data-attendance-*` hooks) and loads external `public/assets/attendance-offline.js`:
  `localStorage` queue keyed `iems.attendance.queue.v1.<school>-<user>`, intercepts register
  submit, queues offline or on network/5xx/auth failure, flushes on `online`/page load,
  updates revision/session fields after sync, redirects to the session page after an
  immediate online save, retains conflict/failed entries with an explicit "Discard offline
  entry" action, and hides/disables offline UI on locked registers. The service worker still
  never caches API responses or authenticated HTML, so offline capture requires the mark page
  to already be open on the device; real browser PWA/offline/service-worker behavior remains
  a manual verification item.
- OpenAPI adds the 55th operation plus sync/conflict schemas; `public/assets/iems-api-client.js`
  adds `attendanceSync` (55 operations). New `AttendanceOfflineSyncTest` **8 tests / 107
  assertions**; updated `OpenApiSpecificationTest` 5/1831, `ClientSdkTest` 3/66 and
  `PwaBaselineTest` 5/94 (syntax-checks `attendance-offline.js`). Full suite **384 tests /
  11890 assertions** across 66 classes; **405 routes** (347 web + 55 API v1 + 2 callbacks + 1
  CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37
  factories, 151 Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules
  unchanged; no new permissions/roles/dependencies/config/env keys. Migration verified on
  SQLite fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database dropped
  afterward; `pint` clean, `view:cache` compiled/cleared, strict UTF-8 scan and
  `git diff --check` clean. Code commit `27d5988` was pushed to `origin/main` and passes 63-66
  were verified by CI run `52077830154` on follow-up commit `58be45a` (all four jobs
  including MariaDB 10.11). Manual WCAG/PDF audits and live provider credentials remain
  outstanding.

### 3.52 Mobile-first table patterns (F-47, pass 64)

- `public/assets/app.js` adds `enhanceResponsiveTables()`, `applyResponsiveTableLabels()`,
  `tableHeaderLabels()`, `scrollRegionLabel()` and `syncScrollableRegions()` invoked from
  `initEnhancements()` on load and debounced resize alongside service-worker registration. Each
  `.table-responsive` table without `data-no-mobile-table` and with at least two header labels
  gets `iems-mobile-table`; first `thead tr` labels are copied to `tbody`/`tfoot` cell
  `data-label` attributes, empty headers and `colspan` cells are skipped, single-cell `colspan`
  rows are marked `iems-mobile-empty`, and row lookup is scoped to the cell's own table so
  nested tables are labelled independently.
- `syncScrollableRegions()` marks only horizontally overflowing `.table-responsive` wrappers
  with `tabindex="0"`, `role="region"` and an `aria-label` derived from the table caption,
  table `aria-label`, nearest card header or `Scrollable content`, removing those attributes
  when overflow ends. `public/assets/app.css` stacks labelled rows as cards at
  `@media (max-width: 767.98px)`, visually hides `thead` while keeping it for assistive
  technology, handles `tfoot`/empty rows and controls, and adds touch scrolling, thin scrollbar
  and `:focus-visible` outline for non-JS/opted-out horizontal fallback.
- `resources/views/academic/index.blade.php` wraps the grading-scale table,
  `resources/views/results/student.blade.php` wraps the nested per-exam detail table and
  `resources/views/timetable/index.blade.php` opts the weekly grid out with
  `data-no-mobile-table`; every non-PDF web Blade table is wrapped.
- New `ResponsiveTablesTest` **4 tests / 302 assertions** checks mobile CSS stack/scroll/focus
  rules, app-script label/empty/nested/scroll-region logic, wrapped non-PDF Blade tables with
  timetable opt-out, and rendered index-page wrappers/scoped headers. Full suite **388 tests /
  12192 assertions** across 67 classes; **405 routes** (347 web + 55 API v1 + 2 callbacks + 1
  CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37
  factories, 151 Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules
  unchanged; no new permissions/roles/dependencies/config/env keys. `node --check
  public/assets/app.js`, `pint`, `view:cache`/`view:clear`, strict UTF-8 scan and
  `git diff --check` clean. Code commit `eb6ca47` was pushed to `origin/main` and passes 63-66
  were verified by CI run `52077830154` on follow-up commit `58be45a` (all four jobs
  including MariaDB 10.11). CSS/JS static and rendered-markup tests only: real-device visual,
  keyboard and screen-reader verification remains manual.

### 3.53 Empty-state illustrations and onboarding checklist (F-48, pass 65)

- New anonymous Blade component `resources/views/components/empty-state.blade.php` (`icon`,
  `title`, `message`, `variant`, `compact` props) with inline SVG partial
  `resources/views/partials/empty-illustration.blade.php` exposing 10 decorative variants
  (`students`, `calendar`, `finance`, `exams`, `courses`, `messages`, `platform`, `security`,
  `library`, `generic`) and mapping common Bootstrap icon names to variants. The wrapper is
  `aria-hidden="true"`; the SVG uses `role="presentation"`, `focusable="false"`,
  `aria-hidden="true"` and no inline styles. All 122 legacy `<div class="empty-state">`
  blocks across 90 Blade views were migrated to `<x-empty-state>`; no raw legacy empty-state
  markup remains.
- `public/assets/app.css` adds empty-state illustration/accent/bg/line, title/message/action,
  compact and compact table/list-group sizing rules plus onboarding checklist card/step/
  progress styles (no inline styles; CSP unchanged).
- New `App\Services\SchoolOnboardingService::checklist(School $school, User $user)` returns a
  school-scoped, permission-filtered 7-step setup checklist: current academic year
  (`academic.manage`), grades and sections (`academic.manage`), subjects (`academic.manage`),
  active teacher (`teachers.manage`), active student (`students.create`), active fee
  structure (`finance.manage`) and timetable session (`timetable.manage`). It returns
  `visible` (`total > 0 && completed < total`), `completed`, `total`, rounded `percent`,
  5%-stepped progress `width` and step `key`/`label`/`description`/`complete`/`url`.
  `DashboardController::school()` passes `$onboardingChecklist` to
  `dashboard/school.blade.php`, which renders the card at the top only when visible with a
  progress bar (`role="progressbar"`, `aria-label="School setup progress"`,
  `aria-valuenow`/min/max), completion icons, visually hidden complete labels and `Open`
  action links (with visually hidden step names) only for incomplete steps; roles without
  accessible steps (for example `principal`) or with all visible steps complete see no card.
- New `OnboardingAndEmptyStatesTest` **4 tests / 267 assertions** covers service checklist
  completion, inactive-record exclusion, cross-school isolation, progress and hiding when
  complete; permission-aware school dashboard rendering/hiding (`school_admin` 7 steps,
  `finance_officer` fee step only, `principal` none); representative illustrated empty
  states with accessible hidden SVG and no inline styles; static all-view `<x-empty-state>`
  usage with no legacy markup; and accessible rendering of all 10 SVG variants. Full suite
  **392 tests / 12467 assertions** across 68 classes; **405 routes** (347 web + 55 API v1 + 2
  callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83
  models, 37 factories, 153 Blade views (was 151), 80 controllers, 89 permissions, 17 roles
  and 9 schedules unchanged; no schema/route/permission/role/schedule/dependency/config/env
  changes. `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared,
  strict UTF-8 scan and `git diff --check` clean. Code commit `65ce53e` was pushed to
  `origin/main` and passes 63-66 were verified by CI run `52077830154` on follow-up commit
  `58be45a` (all four jobs including MariaDB 10.11). Static/rendered-markup tests only: real
  browser/device visual, keyboard and assistive-technology verification remains manual.

### 3.54 Bulk actions for marks, attendance and invoices (F-49, pass 66)

- Marks (`resources/views/exams/show.blade.php`): the existing save-marks form gains
  `data-bulk-form`/`data-bulk-kind="marks"`, live selection count/status regions, a helper
  score input (`step="any"`, `data-bulk-marks-input`), Set score (`data-bulk-max` range
  validation via `setCustomValidity`), Mark absent and labelled per-student checkboxes only
  when `$canEditMarks` and the user has `exams.marks`; published or otherwise locked exams hide
  the bulk controls. Set score stages values for selected rows and clears Absent; Mark absent
  stages absent with blank marks (blank marks are already absent on save; there is no
  misleading Clear action). Existing `exams.marks.store` persists the staged values.
- Attendance (`resources/views/attendance/mark.blade.php`): the existing attendance form gains
  `data-bulk-form`/`data-bulk-kind="attendance"`, a status select from `$statusOptions`, Apply
  status, Clear remarks, live count/status regions and labelled per-student checkboxes only on
  unlocked registers; locked registers hide all bulk controls. Existing save/offline-sync
  persistence is unchanged; `data-mark-all` is scoped to the closest form and dispatches
  `change` events on matched status radios so offline capture still tracks edits.
- Invoice register (`resources/views/finance/invoices/index.blade.php`,
  `Finance\InvoiceController@bulkUpdate`): users with `finance.manage` see a bulk due-date form
  (`data-bulk-form`/`data-bulk-kind="invoices"`, `data-confirm`, select-all and `invoice_ids[]`
  checkboxes, a required today-or-later due-date input and a disabled-until-selected submit;
  paid/cancelled checkboxes are disabled). New web route `POST /finance/invoices/bulk`
  (`finance.invoices.bulk`, `can:finance.manage`) validates 1-200 distinct tenant-scoped IDs and
  a today-or-later `due_date`, rejects any selection containing a non-`unpaid`/`partial`
  invoice atomically with a validation error, updates only `due_date` inside a transaction,
  audits `finance.invoices_bulk_due_date_updated` with IDs/numbers/new date and redirects back
  with a success flash; invoice balances and statuses are never recalculated or altered.
- `public/assets/app.js` adds `bulkSelection()` (excludes disabled checkboxes),
  `selectedBulkInputs()`, `selectedBulkRows()`, `announceBulkStatus()`, `updateBulkFormState()`
  (master checked/indeterminate/disabled, count text, action/submit disabled state) and
  `handleBulkAction()` for marks/attendance staging (numeric range validation, radio/remark/
  field `input`/`change` events), plus change/input/click wiring and `initEnhancements()` state
  initialization. `public/assets/app.css` adds `.iems-bulk-toolbar` styles (no inline styles;
  CSP unchanged).
- New `BulkActionsTest` **4 tests / 73 assertions** covers invoice bulk due-date update
  (selected open invoices only, paid untouched, cross-tenant/other-school rejection, atomic
  non-open rejection, empty/past-date validation, audit row), `finance.manage` permission
  enforcement with unchanged data for teachers/principals, rendered controls on editable
  marks/unlocked attendance/finance-manage invoice registers, locked/published hiding,
  disabled paid-invoice checkboxes and static JS/CSS hooks. Full suite **396 tests / 12550
  assertions** across 69 classes; **406 routes** (348 web + 55 API v1 + 2 callbacks + 1 CSP
  report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories,
  153 Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no
  schema/permission/role/schedule/dependency/config/env change and no API v1/OpenAPI/SDK
  change (still 55 operations). `vendor/bin/pint --dirty --format agent`,
  `node --check public/assets/app.js`, `view:cache`/`view:clear` and `git diff --check`
  clean. Automated local Chrome (CDP) verification exercised marks staging + save persistence,
  attendance staging controls and invoice bulk due-date update + persistence against the local
  seeded demo database, then restored the pre-verification baseline; attendance save
  persistence was covered by automated tests because the local demo database had pending pass
  63 attendance-sync migrations; physical-device/touch and actual screen-reader verification
  remain manual. Code commit `0238a40`; passes 63-66 are pushed to `origin/main`; follow-up CI
  fix commit `58be45a` (explicit `2019/2020` inactive year in `OnboardingAndEmptyStatesTest`)
  and CI run `52077830154` on `58be45a` passed all four jobs including MariaDB 10.11, covering
  pass 66 (prior verified pass 62 run `51948576654` on commit `6cb7415`).

### 3.55 Dark mode polish (F-50, pass 67)

- `public/assets/theme.js` is an external CSP-safe runtime loaded synchronously before CSS
  via `resources/views/partials/theme-init.blade.php` in all 7 HTML layouts (`layouts/app`,
  `auth/login`, `auth/two-factor`, `public/home`, `public/school`, `public/verify`,
  `errors/layout`) so there is no flash of the wrong theme. It resolves stored
  `localStorage` key `iems.theme` (`light`/`dark`) or system `prefers-color-scheme`, sets
  `html[data-bs-theme]`, follows live system-theme and cross-tab `storage` changes, updates
  `meta[name="theme-color"]` (`#0e1621` dark / `#0f2b46` light), dispatches
  `iems:themechange` and exposes `window.IemsTheme` (`storageKey`, `get`, `set`, `toggle`,
  `chartPalette`, `chartColor`, `configureCharts`, `refreshCharts`).
- `resources/views/partials/theme-toggle.blade.php` renders a `type="button"`
  `data-theme-toggle` control with initial `aria-label`/`title` "Switch to dark theme", a
  decorative `i[data-theme-icon][aria-hidden="true"]` icon and external click delegation (no
  inline handlers/styles); `theme.js` updates its label/tooltip and sun/moon icon on each
  theme resolution.
- `public/assets/app.css` refactors app styling around light/dark custom properties with
  dark Bootstrap palette variables, overrides legacy utility classes (`.bg-white`,
  `.bg-light`, `.text-bg-light`, `.table-light`, `.btn-light`/`.btn-dark`, outline buttons,
  alerts, `.input-group-text`, hero/school-hero variants), keeps intentional white-panel
  exceptions (`.qr-panel.bg-white`, `.library-label .bg-white`, `.school-hero .bg-white`),
  mirrors explicit dark tokens in an offline/system `@media (prefers-color-scheme: dark)`
  fallback and restores light print tokens. The parent results SVG performance chart uses
  `iems-svg-chart-label`/`track`/`good`/`bad` theme classes instead of hard-coded fills. The
  three public/error layouts now load the existing local `bootstrap-icons.min.css` so toggle
  icons render.
- Chart.js defaults and existing instances refresh from CSS chart tokens on theme changes;
  `CHART_COLOR_TOKENS` maps dataset colour literals across all 8 Chart.js views.
  `public/sw.js` bumps the static cache to `v2` and precaches `assets/theme.js`;
  `public/offline.html` adds `color-scheme: light dark` while remaining script-free and
  style-attribute-free.
- New `DarkModeTest` **5 tests / 229 assertions**, `AccessibilityTest` **18 tests / 2023
  assertions** (dark WCAG AA palette contrast), `PwaBaselineTest` **5 tests / 99 assertions**
  (cache v2/precache/theme syntax). Full suite **402 tests / 12922 assertions** across 70
  classes; **406 routes** (348 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations
  (31 application + 3 framework), 98 tables, 83 models, 37 factories, 155 Blade views, 80
  controllers, 89 permissions, 17 roles and 9 schedules unchanged; no schema/route/
  permission/role/schedule/dependency/config/env or API v1/OpenAPI/SDK change (still 55
  operations). `vendor/bin/pint --dirty --format agent`, `node --check public/assets/theme.js`,
  `public/assets/app.js`, `public/sw.js`, `view:cache`/`view:clear` and `git diff --check`
  clean. Automated local Chrome (CDP) verification covered light/dark tokens, toggle
  persistence/system fallback, offline dark CSS, public/auth/error/parent-portal dark pages,
  parent SVG chart, synthetic Chart.js defaults/instance refresh round-trip, keyboard
  activation, contrast and 375 px overflow with the demo DB baseline restored afterward.
  Pass 67 code commit `bacddfa` is pushed to `origin/main` and CI run `52085426243` on
  commit `ffb8cb8` passed all four jobs including MariaDB 10.11; physical-device and actual
  screen-reader verification remain manual.

### 3.56 Queue PDF generation (F-42, pass 68)

- New migration `2026_12_27_102855_create_pdf_exports_table.php` creates `pdf_exports`
  (school_id FK cascade; nullable user_id/student_id FKs null on delete; type
  `report_card|transcript`; nullable JSON params; status `queued|processing|completed|failed`
  default `queued`; filename; nullable path and error; nullable expires_at/completed_at;
  timestamps; indexes `(school_id, user_id, student_id)` and `(status, expires_at)`;
  35 migrations = 32 application + 3 framework, 99 tables). New `PdfExport` model with
  `BelongsToSchool`/`HasFactory`, status/type constants and helpers (`typeLabel()`,
  `statusBadgeClass()`, `isDownloadable()`) plus `PdfExportFactory` (84 models, 38 factories).
- `PdfExportService` and `GeneratePdfExportJob` (`ShouldQueue`, `$tries = 1`,
  `$timeout = 300`, `failed()` handler) track queued generation. `queue()` creates a row with
  a safe filename (`report-card-{student_number}.pdf` / `transcript-{student_number}.pdf`),
  audits `pdf_export.queued` and dispatches the job; `generate()` renders report cards or
  transcripts through shared `reportCardData()`/`transcriptData()` builders with DomPDF to
  the private `local` disk under `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, sets
  `completed_at` and a 24-hour `expires_at` and audits `pdf_export.completed`. Failures
  delete partial files, store the error (500-char cap), mark the row `failed`, set a 24-hour
  expiry and audit `pdf_export.failed`; `markFailed()` and the job `failed()` handler cover
  unexpected job failures/timeouts. `resolveReportParameters()` validates school-scoped
  year/term filters (404 invalid/mismatched) and `recentFor()` lists the latest 10 exports
  for the current user and student.
- Routes: staff `POST /results/students/{student}/pdf-exports`
  (`results.pdf-exports.store`, `can:results.view`) accepts `type` in `PdfExport::TYPES` plus
  optional year/term and redirects to the student results page with status-specific
  messages; parent `POST /portal/parent/children/{student}/pdf-exports`
  (`portal.parent.pdf-exports.store`) authorizes the linked child and always queues
  `report_card` (posted `type` ignored so parents cannot request transcripts). Owner-only
  tenant-scoped `GET /pdf-exports/{pdfExport}/download` (`pdf-exports.download`) serves only
  completed, unexpired, existing files with the stored filename; other users or schools get
  404, and queued/failed/expired rows are not downloadable. Legacy synchronous
  `results.report-card`, `results.transcript` and `portal.parent.report-card` routes remain.
- `resources/views/partials/pdf-exports.blade.php` renders a PDF downloads panel (heading,
  24-hour expiry note, type label, requested time, status badge, error, Download button, and
  a queued/processing refresh/worker note) on staff results, parent results and the
  analytics student dashboard; existing report-card/transcript actions became POST
  forms/buttons with their labels preserved. Finance receipts, library label sheets and
  attendance report PDFs remain synchronous (small/quick, unchanged).
- `pdf-exports:prune {--dry-run}` (scheduled daily 02:40, `withoutOverlapping`) deletes
  expired rows/files and stale never-finished records older than 24 hours, supports dry-run
  counts and audits `system.pdf_exports_pruned` when records are removed (10 schedules).
  Queued PDFs require a running queue worker (`php artisan queue:work`) with the configured
  queue connection (`QUEUE_CONNECTION=database` in this environment); tests use
  `QUEUE_CONNECTION=sync`, which runs generation inline, or `Queue::fake()`.
- New `PdfExportTest` **7 tests / 106 assertions** covers queueing/completion/download,
  permissions/type/year validation, parent linked-child report-card-only queueing,
  owner/tenant/completed/unexpired/file guards, failure cleanup/audit/job `failed()`, prune
  dry-run/removal/audit/schedule, and rendered panel/forms. Full suite **409 tests / 13033
  assertions** across 71 classes; **409 routes** (351 web + 55 API v1 + 2 callbacks + 1 CSP
  report), 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38 factories,
  156 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules; no new
  permissions/roles/dependencies/config/env keys and no API v1/OpenAPI/SDK change (still 55
  operations). Migration applied on local MariaDB; `pdf-exports:prune --dry-run` reported 0
  expired records/files; `pint`, `view:cache`/`view:clear` clean; no JS/assets changed. CI
  run `52098582400` on commit `9e41cd1` passed all four jobs including MariaDB 10.11 for
  pass 68 (prior verified CI run `52085426243` on commit `ffb8cb8` passed all four jobs for
  pass 67). No manual real-browser click-through or real database-queue worker end-to-end
  generation was performed for pass 68.

### 3.57 Second demo school and transcript roster exports (pass 69)

- New local-only, production-guarded, idempotent `AbokerSecondarySchoolSeeder` creates
  **Aboker Secondary School** (`ABOKER`, password `Aboker@Demo2026`) with Sidama/Hawassa
  branding (`OR-ABOKER-0042`, `+251461100042`, `info@aboker.school.test`), `aboker.*`
  accounts and seeded school data. `AbadirSecondarySchoolSeeder` and Aboker share new
  `Database\Seeders\Concerns\SeedsAnalyticsDemoData`, adding matching `2025/2026` Terms 1-3
  and current `2026/2027` Terms 1-3, historical `active`/`left_on=null` enrollments,
  published historical/current exams with deterministic pass/fail-balanced marks, attendance
  registers including `2026-12-21`-`2026-12-23`, a historical LMS course with
  lessons/assignments/quiz attempts and promotion records. Demo seeders are manual (not in
  `DatabaseSeeder`) and refuse to run in production.
- New dependency-free `XlsxWriterService` uses PHP `ZipArchive` to write single-sheet
  inline-string XLSX packages with a bold/frozen header row (no formulas/advanced styling).
  `ResultService::rosterRows()` returns filtered active-student rows with gender,
  grade/section/roll, year/term, published assessment/subject counts, obtained/maximum/
  average/grade, batch attendance rates and `Ready`/`No published results` readiness.
  `ResultController::exportRoster()` shares `filteredStudentsQuery()` with the Results index
  and exposes `GET /results/roster/export` (`results.roster.export`, `can:results.view` +
  `throttle:exports`, `format=xlsx|pdf` default `xlsx`); unknown formats and foreign/invalid
  year or term IDs return 404. Results index adds filter-preserving `Export Excel`/`Export
  PDF` links. `resources/views/results/pdf/roster.blade.php` renders a landscape school/
  filter header, summary cards, roster table with readiness badges and empty state.
- `AttendanceAnalysisTest` expanded to cover daily, weekly, monthly and custom attendance
  report PDF exports. New `DemoSchoolSeedersTest` **2 tests / 90 assertions**,
  `ResultRosterExportTest` **5 tests / 69 assertions** and `AttendanceAnalysisTest` **8 tests
  / 183 assertions**. Full suite **417 tests / 13231 assertions** across 73 classes; **410
  routes** (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 35 migrations (32 application
  + 3 framework), 99 tables, 84 models, 38 factories, 157 Blade views, 81 controllers, 89
  permissions, 17 roles and 10 schedules unchanged; no new permissions/roles/dependencies/
  config/env keys, no schema change and no API v1/OpenAPI/SDK change (still 55 operations).
  `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff
  --check` clean; local MariaDB seeding ran for both schools. Pass 69 CI run `52752073745` on
  commit `5df1723` (code commit `4f96dac`) passed all four jobs including MariaDB 10.11;
  manual Excel/LibreOffice visual review of generated workbooks and manual roster PDF
  accessibility/visual review remain outstanding.

### 3.58 Custom report-builder XLSX/PDF/HTML exports (pass 70)

- `App\Services\ReportBuilderService` adds `EXPORT_FORMATS = ['csv', 'xlsx', 'pdf', 'html']`,
  injects `XlsxWriterService` and makes `download(ReportDefinition, string $format = 'csv')`
  format-aware. Empty/whitespace `format` defaults to CSV; unknown formats return 404; the
  streamed CSV path is unchanged. XLSX exports reuse the same formatted report columns/rows
  through a lazy `exportRows()` generator and `XlsxWriterService::build()` (single-sheet
  inline strings, bold/frozen header) with XLSX MIME type, slug/date attachment filename and
  no-store cache headers. PDF and standalone HTML share
  `resources/views/reports/custom/pdf/export.blade.php` and `documentData()` (definition,
  school, columns, rows, filter descriptions, row count, generated time): PDF renders via
  DomPDF on A4 landscape, while HTML is returned as a self-contained `text/html;
  charset=UTF-8` attachment. The template provides school/report/filter/row-count metadata,
  semantic `scope="col"`/`scope="row"` table headers, an empty state, `@page` margins,
  page-break protection, repeating `thead` and a data-protection footer.
- `App\Http\Controllers\ReportDefinitionController@export()` validates/normalizes the
  `format` query parameter under the existing `reports.custom.export` route,
  `reports.export` permission and `throttle:exports` (no new route).
  `resources/views/reports/custom/preview.blade.php` and `index.blade.php` keep their CSV
  export link and add accessible export button groups with Excel (XLSX), PDF and HTML
  dropdown options plus updated descriptions/footer text. Snapshots and scheduled delivery
  remain CSV-only. `tests/Feature/SecurityHeadersTest.php` excludes the new
  `reports/custom/pdf/` directory from the CSP inline-style view scan.
- `tests/Feature/CustomReportBuilderTest.php` extended to **5 tests /
  292 assertions** (new pass 70 test **1 test /
  64 assertions**) covering preview export format links/permissions,
  all-format permission and cross-school 404s, unknown format 404, XLSX ZIP/XML structure/
  header/filter/school isolation, PDF content type/filename/`%PDF-`, standalone HTML
  attachment markup/filters/tenant isolation and empty PDF/HTML report states. Full suite
  **418 tests / 13298 assertions** across 73 classes; **410 routes** (352 web
  + 55 API v1 + 2 callbacks + 1 CSP report), 35 migrations (32 application + 3 framework), 99
  tables, 84 models, 38 factories, 158 Blade views, 81 controllers, 89 permissions, 17 roles
  and 10 schedules unchanged; no new permissions/roles/dependencies/config/env keys, no
  schema change and no API v1/OpenAPI/SDK change (still 55 operations), no JS/assets changed.
  `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check`
  clean; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice/Google Sheets review of generated
  custom-report XLSX workbooks and manual PDF/HTML visual/accessibility review remain
  outstanding (K-67).

### 3.59 Configurable custom-report snapshot and scheduled-delivery formats (pass 71)

- New migration `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds
  `report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`; 36
  migrations = 33 application + 3 framework, 99 tables), applied, rolled back with
  `--step=1` and re-applied on local MariaDB. `ReportDefinition` adds `SNAPSHOT_FORMATS`
  (`csv` => CSV, `xlsx` => Excel (XLSX), `pdf` => PDF, `html` => Standalone HTML), fillable
  `snapshot_format`, `snapshotFormat()` (lowercase/trim with `csv` fallback for legacy/
  unknown values) and `snapshotFormatLabel()`; `ReportDefinitionFactory` defaults to `csv`.
- `App\Services\ReportBuilderService` adds `formatMeta(string $format)` returning content
  type and extension metadata for `csv|xlsx|pdf|html` (CSV default), reuses it for XLSX/HTML
  (and PDF/CSV snapshot) download headers/filenames, and makes `generateSnapshot()`,
  `snapshotPath()` and `downloadSnapshot()` format-aware. CSV keeps the existing `writeCsv()`
  streaming/path flow (`reports/{school_id}/definition-{id}.csv`); XLSX builds a single-sheet
  workbook through a lazy row-counting `exportRows()` generator and `XlsxWriterService::build()`;
  PDF renders the shared `reports/custom/pdf/export.blade.php` template via DomPDF A4
  landscape; HTML renders the same template. Non-CSV write failures remove partial files;
  `report.snapshot_generated` audits include `format`; snapshot downloads use the configured
  extension/MIME type. Downloads/exports remain synchronous.
- `App\Http\Controllers\ReportDefinitionController` passes `snapshotFormats`, validates
  nullable `snapshot_format` with `Rule::in(SNAPSHOT_FORMATS)`, falls back to the existing
  definition format (or `csv`) when omitted/blank, persists and audits `snapshot_format` on
  create/update, clears stale snapshot and delivery state when type, filters or snapshot
  format change (delivery-only changes still reset delivery state), and reports snapshot
  success with the configured label (CSV message unchanged). Index builder adds the required
  `snapshot_format` select; index/preview show format labels/status/confirm prompts;
  `RunScheduledReportsCommand` description updated.
- `App\Services\ReportDeliveryService` makes scheduled delivery format-aware: attachment
  name extension/MIME come from `formatMeta()`, email body includes `Format: {label}` and
  `The {label} snapshot is attached...` (CSV text preserved), and off-site upload plus
  `.sha256` sidecar work for any snapshot format. `SchoolNotificationMail` (optional
  `attachmentMime`, default `text/csv`), `EmailManager::send()`,
  `EmailNotifier::queueWithAttachment()`/`dispatchEmail()` and `SendEmailJob` (including
  retry propagation) accept the optional MIME type with backward-compatible defaults.
- `tests/Feature/CustomReportBuilderTest.php` extended to **6 tests / 370 assertions**
  (new pass 71 test **1 test / 78 assertions**) covering unknown format rejection, CSV
  default/legacy omission, XLSX store/audit/form/preview, XLSX snapshot content/path/download
  `PK`/MIME/filename/audit, format-change invalidation clearing snapshot and delivery state
  with download 404, PDF/HTML snapshot generation/download/audit, update audit
  `snapshot_format`/`snapshot_cleared`, omitted-format preservation and name/schedule-only
  snapshot preservation. `tests/Feature/ReportDeliveryTest.php` extended to **4 tests / 152
  assertions** (new pass 71 test **1 test / 19 assertions**) covering scheduled XLSX email
  attachment name/MIME/body, identical off-site XLSX upload plus `.sha256` sidecar and
  delivery audit. Full suite **420 tests / 13396 assertions** across 73 classes; **410
  routes** (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 36 migrations (33 application
  + 3 framework), 99 tables, 84 models, 38 factories, 158 Blade views, 81 controllers, 89
  permissions, 17 roles and 10 schedules unchanged; no route/permission/role/schedule/
  dependency/config/env or API v1/OpenAPI/SDK change (still 55 operations), no JS/assets
  changed. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and
  `git diff --check` clean; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; manual
  Excel/LibreOffice/Google Sheets/PDF/HTML review and live SMTP/off-site/queue-worker
  verification of formatted snapshot delivery remain outstanding (K-68).

### 3.60 Additional custom-report data sources: library circulation, staff attendance and staff leave (pass 72)

- `App\Models\ReportDefinition::TYPES` adds `library` (Library circulation),
  `staff_attendance` (Staff attendance) and `staff_leave` (Staff leave) beside the existing
  `students`, `attendance`, `finance` and `results` types; no schema migration is required.
- `App\Services\ReportBuilderService` adds `LOAN_STATUSES` (`borrowed|returned|lost`),
  `STAFF_ATTENDANCE_STATUSES` (`present|late|half_day|on_leave|absent`), `LEAVE_TYPES`
  (`annual|sick|maternity|paternity|unpaid|study|other`), `LEAVE_STATUSES`
  (`pending|approved|rejected|cancelled`) and `DATE_RANGE_TYPES`. `FILTER_KEYS` adds
  `library` (`library_title_id`, `loan_status`, `date_from`, `date_to`),
  `staff_attendance` (`staff_id`, `staff_attendance_status`, `date_from`, `date_to`) and
  `staff_leave` (`staff_id`, `leave_type`, `leave_status`, `date_from`, `date_to`).
  `filterRules()` applies academic-year/grade/section and date-range validation only to
  types that allow those keys, validates school-scoped `library_titles`/`staff` IDs and
  status/type values, and enforces `date_to >= date_from`; `normalizeFilters()` keeps the
  new IDs as integers; `filterOptions()` adds school-scoped `libraryTitles` and `staff`;
  `describeFilters()` adds human-readable lines for the new filters.
- New school-scoped queries/columns/rows:
  - Library circulation: loans with same-school student/copy/title (student number/name,
    title, barcode, borrowed/due/returned dates, status, fine, renewals, accrued fine days)
    filtered by title, loan status and inclusive borrowed `date_from`/`date_to`.
  - Staff attendance: records with same-school staff (date, employee number, name,
    department, position, status, remarks) filtered by staff, attendance status and
    inclusive date range.
  - Staff leave: records with same-school staff/approver (employee number, name, department,
    leave type, start/end dates, inclusive days, status, reason, approved by) filtered by
    staff, leave type, leave status and overlapping date range (`end_date >= date_from` and
    `start_date <= date_to`).
- `ReportDefinitionController` passes the new option maps to the builder view;
  `resources/views/reports/custom/index.blade.php` moves date-range inputs into a shared
  labelled row and adds accessible library title/loan status and staff/attendance status/
  leave type/leave status selectors with updated subtitle/help text. All existing
  preview/CSV/XLSX/PDF/HTML export/local-snapshot/scheduled-delivery paths work with the
  new sources.
- `tests/Feature/CustomReportBuilderTest.php` extended to **7 tests / 488 assertions** (new
  pass 72 test **1 test / 118 assertions**) covering new type/filter options and
  school-scoped option lists, invalid status/type/cross-school filter rejection, library
  filtering/columns/rows/HTML snapshot/invalidation/tenant isolation, staff attendance
  filters/rows and staff leave type/status/overlap/days/approver display plus cross-school
  preview/export guards. Full suite **421 tests / 13520 assertions** across 73 classes;
  **410 routes** (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 36 migrations (33
  application + 3 framework), 99 tables, 84 models, 38 factories, 158 Blade views, 81
  controllers, 89 permissions, 17 roles and 10 schedules unchanged; no route/permission/
  role/schedule/migration/dependency/config/env or API v1/OpenAPI/SDK change (still 55
  operations), no JS/assets changed. `vendor/bin/pint --dirty --format agent`,
  `view:cache`/`view:clear` and `git diff --check` clean; pass 72 CI run `52954576878` on
  commit `f6b9908` (code commit `88048bb`) passed all four jobs including MariaDB 10.11;
  manual Excel/LibreOffice/Google Sheets/PDF/HTML review and live
  SMTP/off-site/queue-worker verification remain outstanding (K-67/K-68).

## 4. Non-functional requirements

| Area | Requirement |
| --- | --- |
| Security | Hashed passwords, forced first-login change, CSRF, database session/remember-token/API-token revocation on password resets and changes, own 2FA disable, admin 2FA reset and suspension, optional TOTP 2FA (mandatory for privileged roles) with throttled challenge/API verification and password-plus-code throttled recovery-code regeneration, expiring `api`-scoped Sanctum API tokens with scheduled pruning, granular permissions, no universal school-admin bypass of tenant scope, per-request nonce CSP (optional `CSP_REPORT_ONLY` rollout) and baseline browser security headers on every response, plus `TRUSTED_PROXIES`-aware HTTPS/HSTS detection; pass 53 serves package runtime assets only via short-lived HMAC tokens with per-request access revalidation and sandboxed iframes (`sandbox="allow-scripts"`), using the `package_runtime` frame/CSP profile only for successful runtime assets; pass 55 PWA static manifest/service-worker assets use the existing `manifest-src 'self'`/`worker-src 'self'` CSP and the service worker never caches `/api/` responses or authenticated HTML |
| Isolation | `school_id` on tenant tables, global scope keyed to `TenantContext`, route-model binding 404s across schools, user-owned portal checks |
| Auditability | `audit_logs` for admissions, attendance submissions/corrections, exam lifecycle, payments, promotions, settings, provisioning; filtered CSV export (`audit.exported`) with `AUDIT_EXPORT_MAX_ROWS` row cap, `limit`/`after_id` cursor paging and truncation headers, and scheduled retention pruning (`system.audit_pruned`) |
| Integrity | Unique student numbers, unique enrolment per student/year, idempotent SMS outbox, invoice recalculation from verified payments only; pass 51 explicit finance adjustment entries are explicit ledger records only (unique `ADJ-` reference, unique refund/scholarship source, tenant/cap validation, audit) and never mutate payments, receipts, refunds, scholarships or invoice balances/status; database backups encrypted at rest by default with authenticated AES-256-GCM (`IEMSENC2`) and SHA-256 sidecars; pass 59 keeps school-fee/LMS/optional-course invoices separated, applies exemptions/discounts/scholarships only at invoice generation, gates paid LMS access on verified payments plus active student/school/course/enrolment, preserves compulsory school-provided materials, never invoices ineligible courses, and keeps refunds administrative against verified payments only; pass 60 attendance aggregates read recorded registers only, keep present and late separate while counting late as attended in the rate, and derive follow-up flags from configured thresholds without mutating attendance records; pass 61 regression models use published historical records with prior-only features, refuse insufficient/single-period data, store model metadata/training/testing periods/sample size/validation metrics/limitations, distinguish observed from estimated values, keep predictions advisory-only (never independently determining admission, promotion, retention, punishment or graduation), and comparative analysis reports observed indicators while excluding progression when a term is selected; pass 62 indicator definitions select fixed computed metrics (no arbitrary formula execution), thresholds are school-defined reporting aids rather than automatic decisions, and retention/dropout are academic-year-scoped with dropout as a transferred+withdrawn proxy; pass 63 attendance sync keeps `(school_id, idempotency_key)` unique, replays identical payloads without mutation, rejects stale/locked/roster-changed/idempotency-conflicting captures with HTTP 409 instead of overwriting newer registers, serializes per key and per register with cache locks, applies accepted registers transactionally with a revision increment, retains conflict submissions, does not persist 422 validation failures, and queues absence alerts only after commit |
| Honesty | Pass 67 dark mode applies only a client-side theme class/style token set from stored/system preference (no data or delivery claims), keeps `offline.html` script-free and theme-aware, and records physical-device/actual screen-reader verification as manual while automated local Chrome checks are documented; Pass 66 bulk marks/attendance staging changes values only in the open form until the existing save/offline-sync submission persists them, and the invoice bulk action updates due dates only for selected `unpaid`/`partial` invoices with atomic rejection of paid/cancelled selections and never changes balances/statuses (no fake completion claims; automated local Chrome verification and its limits are documented); Pass 65 empty-state illustrations are decorative and hidden from assistive technology (no data or delivery claims implied) and the onboarding checklist only lists setup steps the signed-in user can manage, hides itself when nothing remains, and reports completion directly from school-scoped records (no fake progress or automatic setup claims), with real browser/device visual/keyboard/assistive-technology verification recorded as a manual item; pass 64 table stacking/labels and focusable scroll regions are progressive enhancement only (non-JS/opted-out tables scroll horizontally) and real-device visual/keyboard/screen-reader verification is recorded as a manual item; no fake delivery/payment success; blocked integrations surface `pending_configuration`/`pending` with reasons; custom report snapshots stay local unless a definition opts in, pass 50 scheduled delivery records honest `sent`/`queued`/`uploaded`/`accepted`/`partial`/`failed` state (unconfigured mailers and failed disks are reported, never claimed as success) and failures are audited; pass 53 records SCORM/H5P progress only from actual runtime payloads and never fakes completion; pass 59 marks zero-payable discounted/exempt invoices paid only when computed payable is zero, keeps pending/unverified payments from unlocking paid LMS access, and labels refund-policy values and revenue-share figures as configuration/report metadata without payout claims; pass 60 labels attendance follow-up flags as indicators from recorded registers and configured thresholds rather than disciplinary actions, and renders honest empty states when terms/marks/registers are absent; pass 61 labels regression predictions as advisory estimates with approximate intervals (±1.96 × test RMSE, not formal prediction intervals), reports held-out metrics and skips the support classifier honestly when training classes are insufficient, shows each school's latest stored forecast without claiming cross-school training, and renders honest no-data states in comparative analysis; pass 62 M&E indicators render honest unavailable/no-data reasons, label school-defined thresholds as reporting aids, exclude promotion/graduation when a term is selected, note that subject filters do not narrow enrolment indicators, and never execute arbitrary formulas; pass 63 offline attendance capture reports connection/queue/conflict status honestly, replays identical submissions without claiming new mutations, retains conflict/failed entries for explicit discard instead of silent overwrite, and keeps the service worker from caching API or authenticated HTML (so offline capture requires the mark page to already be open and real browser PWA/offline behavior is a manual verification item); pass 68 queued PDF exports are tracked honestly as `queued`/`processing`/`completed`/`failed` with 24-hour expiry and an explicit worker requirement (queued rows stay `queued` until `php artisan queue:work` runs; tests use `sync`), failed exports show the error and are never downloadable, and no manual real-browser click-through or real database-queue worker run is claimed for pass 68; pass 69 demo seeders are local-only, production-guarded manual fixtures (not production data migration tools), the XLSX writer is structurally tested only (no manual Excel/LibreOffice visual verification claimed), and roster readiness reflects only published results/recorded attendance; pass 70 custom report XLSX/PDF/HTML exports reuse the same validated filters and permission guard, and the generated XLSX/PDF/HTML outputs are structurally/markup tested only (no manual Excel/LibreOffice/PDF/HTML review claimed); pass 71 makes snapshot/scheduled-delivery formats configurable per definition (CSV default, legacy/unknown fallback to CSV) with format-aware storage/download/email/off-site outputs, and records formatted snapshot/delivery artifacts as structurally tested only with manual spreadsheet/PDF/HTML review and live SMTP/off-site/queue-worker verification outstanding (K-68) |
| Performance | Indexed foreign keys plus composite query-path indexes for aggregate/report/audit filters; paginated lists; grouped SQL aggregate helpers for result averages and attendance rates; batched analytics/promotion scoring and guardian reuse; streamed 500-row lazy CSV exports; pass 39 adds platform queue health counts and failed-job retry/forget controls for the database queue; pass 40 adds per-school/per-year analytics dashboard aggregate caching with computed-at freshness, `?refresh=1` recompute and `ANALYTICS_CACHE_TTL` (default 300 s; `0` disables); pass 41 adds event-driven invalidation for normal Eloquent writes (17 models, per-school generation key); pass 42 caches the API analytics overview (`data.cached`/`generated_at`, `?refresh=1`), adds `Course` to the invalidator (18 models) and forces cache-store/invalidation failure paths in tests; pass 43 adds the scheduled read-only `queue:health` check (stale pending/reserved and failed-job warnings, `oldest_reserved_at`); pass 44 caches the reports index summary with freshness/refresh while CSV exports remain streaming live, while raw SQL/query-builder bulk writes can still lag; pass 61 regression training batches historical records per student/period with indexed prediction metadata queries (`predictions_model_split_idx`/`predictions_school_entity_idx`) and platform predictions read each school's latest stored forecast instead of retraining; pass 62 M&E evaluation reuses the batched comparative analysis service and computes all 18 indicators from observed aggregates; pass 63 attendance sync uses unique `(school_id, idempotency_key)` idempotency, per-key/register cache locks and transactional register upserts with canonical payload hashing; pass 68 queues report-card/transcript PDF generation (`GeneratePdfExportJob`, 1 try, 300 s timeout) into private `local` storage with 24-hour expiry and daily pruning while finance receipts, library labels and attendance report PDFs remain synchronous; pass 69 batches attendance rates for roster rows and writes compact single-sheet XLSX/PDF rosters synchronously; pass 70 reuses the same lazy report row generator for live XLSX/PDF/HTML custom report exports synchronously without adding a queue requirement; pass 71 reuses the same lazy generator/XLSX writer/shared PDF-HTML template for format-aware custom-report snapshots while preserving CSV defaults and streaming for CSV snapshots; remaining real-volume `EXPLAIN`/workload tuning, worker supervision and horizontal queue scaling F-41/F-44/F-45 |
| Operability | `.env`-driven configuration, database queue, error pages for 403/404/419/429/500/503, `/up` health endpoint, scheduled encrypted database backups with verify/decrypt helpers and optional off-site copies for both database dumps and files archives, scheduled pruning of expired API tokens, and platform-only Queue health monitoring with failed-job retry/forget (pass 39) and the scheduled read-only `queue:health` warning check every 15 minutes with `--fail-on-warning`/`--json` for external monitors (pass 43; worker supervision/alerting remains K-62); pass 68 adds daily 02:40 `pdf-exports:prune` (`--dry-run`) for expired/stale PDF export rows/files, and queued PDF exports require a running `php artisan queue:work` worker; pass 69 uses PHP's `ZipArchive` extension for dependency-free XLSX roster exports and adds no new schedule or queue requirement for rosters (no manual Excel/LibreOffice visual verification recorded); pass 70 reuses that `ZipArchive` XLSX writer and DomPDF for synchronous custom report XLSX/PDF/HTML exports on the existing route with no new schedule, queue requirement or config/env key; pass 71 makes per-definition snapshot/scheduled-delivery formats configurable (CSV default, XLSX/PDF/HTML selectable via migration 36 `report_definitions.snapshot_format`) with no new route, permission, schedule, dependency or config/env key, and scheduled formatted delivery still uses the existing queue worker/mailer/off-site disk (manual verification outstanding K-68) |
| Portability | MySQL/MariaDB in production; SQLite in-memory for local tests plus a pass 46 MariaDB 10.11 CI `database` job running migrations, seeders and the full suite; analytics uses driver-aware month expressions (`KNOWN_ISSUES.md` K-14 resolved) |
| Accessibility | Bootstrap-based responsive layout, labelled landmarks/forms, skip-to-content links with focusable main target, visible focus styles, active nav `aria-current`, live-region flash messages, reduced-motion support, modal mobile sidebar with focus trap, labelled GET filter controls, labelled non-GET form controls, named chart canvases with data-table alternatives; pass 45 darkens low-contrast custom CSS colors (`--iems-accent`, `--iems-muted`, sidebar section label, amber badge, green/amber stat icons, form-control borders) to WCAG AA with automated contrast regression tests in `AccessibilityTest`; pass 55 adds `aria-label="Close"` to all 21 modal `.btn-close` buttons and PDF template static checks for language/title, WCAG AA contrast, `@page` margins, page-break protection, repeating headers and scoped table headers in `AccessibilityTest`; pass 61 regression/comparison views use labelled chart canvases with accessible data tables and detail/summary tables with scoped headers; pass 62 M&E/definitions views use labelled Chart.js canvases with accessible data tables and labelled form controls; pass 63 mark-page offline capture card exposes labelled live regions (connection status, queue list, conflict alert) with hidden revision/session fields and an explicit discard action; pass 64 mobile tables copy header labels to cells, stack rows as cards under 768 px, visually hide `thead` while keeping assistive-technology semantics, handle `tfoot`/empty rows/controls, and expose overflowing `.table-responsive` wrappers as focusable labelled scroll regions with `:focus-visible` outlines; pass 65 `<x-empty-state>` illustrations are hidden from assistive technology (`aria-hidden`/`focusable="false"`) and the onboarding checklist provides a labelled progress bar, completion icons with visually hidden complete labels and named action links; pass 66 bulk toolbars expose labelled selection checkboxes, live count/status regions and keyboard-operable action/submit controls, with paid/cancelled invoice checkboxes disabled and locked/published bulk controls hidden; pass 67 provides CSP-safe early light/dark theme persistence with accessible `data-theme-toggle` buttons (dynamic aria-label/title, decorative icon), dark palette/legacy override/system/offline/print tokens, dark WCAG AA contrast regression checks and theme-aware Chart.js/SVG charts; pass 69 roster PDF adds a landscape school/filter header, summary cards, readiness badges and empty state while XLSX roster headers are bold/frozen; pass 70 custom report PDF/HTML template adds school/report/filter/row-count metadata, semantic scoped headers, an empty state, `@page` margins, page-break protection, repeating `thead` and a data-protection footer, with XLSX headers bold/frozen; pass 71 reuses that template for PDF/HTML snapshots and adds the labelled snapshot-format selector/status/preview labels in the custom report views; real-device visual/keyboard/screen-reader verification of those table patterns, the empty-state/checklist UI, bulk-action controls and dark mode remains manual, and manual Excel/LibreOffice/Google Sheets/PDF/HTML review of roster/custom-report exports and formatted snapshot/delivery artifacts plus live SMTP/off-site/queue-worker verification are outstanding (K-66/K-67/K-68); full manual WCAG 2.1 AA contrast/colour-blind/screen-reader audit, Bootstrap component states outside `app.css` and manual PDF visual/accessibility audits remain K-61/K-40 |

## 5. Constraints

- Single database, shared schema, `school_id` discriminator (no per-tenant databases).
- Ethiopian context: ETB currency, Grade 7–12 structure, Ethiopian phone format, named
  payment methods.
- No npm/Vite build: front-end assets are committed under `public/vendor` and
  `public/assets`.
- Real SMS/payment credentials are deployment inputs, not code.

## 6. Out of scope / deferred (current release)

- Native mobile applications, third-party server-side client SDKs, general offline
authenticated data storage and push notifications — pass 55 adds a zero-dependency browser
  SDK (`public/assets/iems-api-client.js`) and an installable PWA static shell
  (manifest/icons, metadata in all layouts, static-only service worker and offline fallback
  with no API/authenticated-HTML caching) on top of the REST/JSON API v1 and its public
  OpenAPI 3.1 contract at `/api/v1/openapi.json`; pass 63 adds attendance-only offline
  capture with conflict-safe sync (`POST /attendance/sync`, `POST /api/v1/attendance/sync`,
  session revisions and retained sync submissions), which still requires the mark page to
  already be open on the device (no API/authenticated-HTML caching) and manual real-browser
  PWA/offline/service-worker verification.
- Live payment initiation/callback handling and automatic reconciliation against real
  providers — the gateway contract, sandbox driver, signed callback/quarantine endpoint and
  hourly flag-only `payments:reconcile` are implemented locally; live credentials and
  provider-specific wire formats remain externally blocked (K-03/K-52).
- Two-way SMS (delivery-receipt webhooks are implemented with a signed callback route and
  local sandbox simulation; live provider payload mapping awaits authorization — K-01).
- Automated backup scheduling and restore **UI** — scheduling, encrypted database dumps and
  encrypted file archives, `backup:verify`, `backup:decrypt` and `backup:restore-files` CLI
  exist; there is no web restore UI and loading a database dump remains a manual SQL import.
- Payroll, transport and hostel management.
- Full double-entry accounting/general-ledger module and automatic payment/invoice mutation
  from refunds or scholarships — explicit finance adjustment ledger records exist (pass 51,
  K-42) but postings are not automatic and are not a complete accounting system.
- Biometric attendance hardware integration.
- SCORM 2004 packages, external LRS/xAPI reporting and SCORM/H5P authoring (pass 53
  supports local SCORM 1.2 and H5P package playback with IEMS attempt progress only).

## 7. Acceptance criteria (met where stated)

1. A platform admin can register a school and sign in as its first administrator.
2. School A cannot read or mutate School B records through any tenant route.
3. A registrar can admit a student, link a verified guardian and create portal accounts.
4. Marking a student absent queues exactly one alert per session/date/subject and skips
   unverified guardians; re-submission does not duplicate.
5. Marks can only become student-visible after approval and publication.
6. A paid LMS course is blocked until a verified `lms` invoice exists; a pending payment
   does not unlock it.
7. Promotion can be recorded and applied, producing the next-year enrolment.
8. Regression training refuses insufficient data and otherwise persists a labelled model.
9. The public site lists active schools only and verifies certificates.
10. The automated suite passes; see `TESTING_REPORT.md`.
11. A librarian can catalogue physical copies, print individual and PDF label-sheet
    barcode/QR labels, issue/renew/return loans, mark copies lost (closing active loans) and
    transition copy statuses, with overdue fines invoiced as unpaid `library_fine` records;
    cross-school records return 404 and no fine is marked paid without finance verification.
12. Privileged accounts must configure TOTP two-factor authentication before using
    protected web/API routes; TOTP/recovery verification is throttled and replay-protected,
    and administrators can reset another user's 2FA with tenant/platform guards and audit.
13. Audit logs can be filtered and exported as CSV only by users with `audit.export` within
    their tenant scope, with formula-injection prefixes neutralised, row-capped/cursor-paged
    exports (`limit`, `after_id`, `X-IEMS-Export-Truncated`, `X-IEMS-Export-Next-After-Id`)
    and the export audited; scheduled pruning enforces the configured retention window,
    refuses windows below the minimum unless `--force` is given, and records its own
    `system.audit_pruned` entry.
14. Every upload surface (student photo, school logo, LMS library material, lesson file,
    assignment attachment/submission, student CSV, pass 53 exam papers/Aiken `.txt` and
    SCORM 1.2/H5P packages) enforces a named allow-list profile on
    extension, size, filename and actual content signature; scanner-blocked uploads (built-in
    EICAR/script-tag checks, decompressed ZIP/Office entry checks with entry-count/expansion
    limits, unsafe-path/extension/nested/encrypted entry rejection, or optional external
    scanner, failing closed) are rejected before storage and audited as
    `security.upload_blocked`, and accepted files are stored under randomized names with
    canonical MIME types.
15. Every application response sends a nonce-based Content Security Policy (no inline script
    without the request nonce, no `unsafe-inline`/`unsafe-eval` in `script-src`, `style-src
    'self'` with no inline styles in CSP-covered pages) plus `X-Content-Type-Options`,
    `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`,
    `X-Permitted-Cross-Domain-Policies`, and HSTS only on HTTPS; rendered pages load styles
    from `public/assets/app.css` and delegated behavior from `public/assets/app.js`, and
    contain no inline event-handler attributes or inline style attributes/blocks. CSP
    violation reports are accepted at `POST /security/csp-report` (throttled, sanitised and
    log-only). CSP is enforced by default; `CSP_REPORT_ONLY=true` switches responses to
    `Content-Security-Policy-Report-Only`, and `TRUSTED_PROXIES` configures reverse proxies
    whose forwarded HTTPS scheme enables HSTS. Pass 53 adds a single documented exception:
    successful token-authorised SCORM/H5P runtime asset responses use the `package_runtime`
    profile (`frame-ancestors 'self' origin`, `X-Frame-Options: SAMEORIGIN`, relaxed
    script/style CSP for sandboxed iframe playback), while failed runtime requests and all
    normal pages/API/errors keep strict `frame-ancestors 'none'`/`X-Frame-Options: DENY`.
16. `GET /dashboard` redirects each authenticated user to the valid dashboard route for
    their primary role (`platform.dashboard`, `school.dashboard`, `teacher.dashboard`,
    `student.dashboard` or `parent.dashboard`) and each target renders for its role.
17. `php artisan db:backup` encrypts database dumps by default (`IEMSENC2` authenticated
    AES-256-GCM frames, `.sql.enc`/`.sqlite.enc`; legacy `IEMSENC1` readable) with `.sha256`
    sidecars and an audited `encrypted` flag, cleans up temporary plaintext dumps on
    success/failure, fails safely when no key is configured, and supports
    `--no-encrypt`/`BACKUP_DB_ENCRYPT=false`; `backup:verify` decrypt-verifies and
    authenticates encrypted dumps and `backup:decrypt FILE --output=FILE [--force]` performs
    an audited recovery decryption without overwriting by default; tampering, truncation,
    trailing data and wrong keys fail with no partial output; retention prunes
    encrypted/plain dumps and sidecars together; when `BACKUP_OFFSITE_DISK` is configured the
    dump and sidecar are uploaded off-site (`BACKUP_OFFSITE_DATABASE_PATH`, `--no-offsite`
    skips) with success/failure audits, and `backup:files` uploads likewise under
    `BACKUP_OFFSITE_PATH`.
18. Every HTML layout provides a skip link to a focusable `main` landmark with a locale
    `lang` attribute; app/public navigation landmarks are labelled and active sidebar links
    carry `aria-current="page"`; the mobile sidebar toggle exposes `aria-controls`/
    `aria-expanded` and Escape closes it with focus returned; decorative icons are hidden
    from assistive technology, table headers have `scope="col"`, icon-only controls have
    accessible names, the public verification input is labelled, and flash/validation
    messages expose `role="status"`/`role="alert"`; rendered document structure and CSS/JS
    hooks are covered by `AccessibilityTest`.
19. API tokens issued at `POST /api/v1/auth/login` carry the `api` ability and an explicit
    `expires_at` derived from `SANCTUM_TOKEN_EXPIRATION` (default 30 days); authenticated
    `/api/v1` routes require the `api` ability (403 otherwise), expired tokens are rejected
    (401), and `sanctum:prune-expired --hours=24` runs daily to remove tokens expired for
    more than a day.
20. Exam papers can be privately uploaded, downloaded and removed by authorised school users
    (PDF/DOC/DOCX only, section/tenant checks, old files cleaned up and actions audited); an
    Aiken multiple-choice text/`.txt` import validates blocks, requires `ANSWER: X`, caps at
    500 questions, continues numbering and writes nothing when any per-question/line error is
    present.
21. SCORM 1.2 `.zip` and H5P `.h5p` packages validate manifests/libraries before installation
    with one package per lesson and clean up files on replace/delete; runtime playback occurs
    only in a sandboxed iframe via short-lived token-authorised assets, progress/completion
    is recorded only from real runtime payloads, marks lesson progress only when actually
    completed and is audited.
22. `GET /api/v1/openapi.json` is publicly served (rate-limited, no auth/tenant) as an
    OpenAPI 3.1.0 document generated from registered `api.v1.*` routes with matching
    security/permission/tenant metadata, resolvable `$ref`s, unique operationIds/path
    parameters and live error/success payload schemas for every operation.
23. `public/assets/iems-api-client.js` exposes all 55 OpenAPI operations as `IemsApi` methods
    and via `operation()`, sends encoded path parameters, sorted query parameters, JSON
    bodies and `Accept`/`Authorization: Bearer`/`X-School-Id` headers, stores login tokens and
    clears them on logout, and reports HTTP/network/timeout/missing-parameter/unknown-operation
    failures as `IemsApiError` (`status`/`body`/`response`).
24. All HTML layouts declare the PWA manifest/theme/apple-touch metadata; the service worker
    precaches/caches only same-origin static assets, falls back to the accessible script-free
    offline page for failed navigations, and never caches `/api/` responses or authenticated
    HTML; service-worker registration works on HTTPS or localhost.
25. Every modal `.btn-close` control has an accessible name (`aria-label="Close"`), and the
    report-card/transcript/receipt/label PDF templates include language/title, print margins,
    page-break protection, WCAG AA text/background contrast, repeating table headers and
    scoped column/row headers; manual WCAG/PDF visual and screen-reader audits remain open
    (K-61/K-40).
26. Historical performance regression (module 45) trains only from published examination
    marks with prior-only predictors (no leakage from after the target period starts), uses
    temporal holdout when at least two target periods exist (deterministic student holdout
    otherwise), refuses insufficient or single-period data, stores model metadata/training
    and testing periods/sample size/validation method/metrics/limitations, exposes
    evaluation/diagnostic/variable/descriptive/simple-regression tables plus trend/
    actual-vs-predicted/residual/simple-regression/confidence-interval charts with accessible
    data tables, labels forecasts as advisory estimates with approximate intervals and never
    independently determines admission, promotion, retention, punishment or graduation.
27. School performance and comparative analysis (module 46) reports observed indicators
    across schools, grades, sections, subjects, courses, academic years and terms for
    attendance, examination performance, progression (excluded when a term is selected), LMS
    engagement and course completion with interactive filters, accessible visualizations/data
    tables and honest no-data states; `GET /analytics/comparison` requires `analytics.view`,
    platform comparison/predictions require `platform.reports.view`, school-scoped admins
    receive 403 on platform surfaces, cross-school query IDs return 404, and platform
    predictions show each school's latest stored school-level forecast with an
    estimated-not-observed disclaimer and no cross-school training.
28. Educational M&E dashboard (module 47) evaluates all 18 built-in indicators from observed
    records by school/academic year/term/grade/section/subject with configurable school
    definitions (overrides/custom/inactive and restore-defaults), honest unavailable/no-data
    reasons, registration trend, threshold statuses and school-defined threshold disclaimers;
    `GET /analytics/monitoring` and `GET /indicators/definitions` require `analytics.view`,
    definitions mutations/restore require `indicators.manage`, `GET /platform/reports/monitoring`
    requires `platform.reports.view` (school-scoped admins 403), definitions are tenant-scoped
    (cross-school 404) and audited, and arbitrary formulas are never executed.
29. Offline attendance sync accepts only validated idempotency-keyed register payloads from
    authorised teachers (`attendance.mark` plus matching teacher/section/subject assignment
    unless holding `attendance.approve`, `attendance.lock` or `school.settings.manage`) or
    privileged roles; same key+payload+user replays HTTP 200 `status=replayed` without
    mutation, key reuse with different payload/user and locked/stale/roster-changed registers
    return HTTP 409 (`idempotency_conflict`, `session_locked`, `session_changed`,
    `roster_changed`) with `base_revision`/`server_revision`/`server_session` and retained
    conflict rows rather than overwriting newer registers, 422 validation failures are not
    persisted, accepted syncs increment `attendance_sessions.revision` transactionally, cancel
    pending absence alerts when absent is corrected and queue alerts after commit, and the
    mark-page `localStorage` queue retains conflict/failed entries for explicit discard while
    the service worker never caches API or authenticated HTML (real browser verification
    remains manual).
30. Queued PDF generation (F-42, pass 68) creates tracked `pdf_exports` rows with honest
    `queued`/`processing`/`completed`/`failed` statuses and 24-hour expiry, renders report
    cards/transcripts through `GeneratePdfExportJob` (1 try, 300 s) into private `local`
    storage, audits queue/complete/fail/prune events, serves downloads only to the owning
    user within the same school for completed unexpired existing files, restricts parents to
    linked children and report cards only, keeps legacy synchronous PDF routes, and prunes
    expired/stale exports daily at 02:40 with `--dry-run`; queued files require a running
    queue worker (`php artisan queue:work`), tests use `sync`/`Queue::fake()`, and real
    browser/queue-worker verification remains manual.
31. Demo schools and transcript roster exports (pass 69) add local-only, production-guarded,
    idempotent Abadir/Aboker seeders sharing analytics-ready historical/current data, plus
    `GET /results/roster/export` for filter-preserving synchronous Excel/PDF rosters of all
    filtered active students using a dependency-free `ZipArchive` XLSX writer and a landscape
    roster PDF view; 410 routes, 157 Blade views, no schema/permission/role/dependency/config/
    env or API v1 change, with manual Excel/LibreOffice workbook review outstanding and pass
    69 CI verified in run `52752073745` on commit `5df1723` (code commit `4f96dac`, all four
    jobs including MariaDB 10.11).
32. Custom report-builder XLSX/PDF/HTML exports (pass 70) extend the existing custom report
    export route with `format=csv|xlsx|pdf|html` (CSV default; unknown formats 404), reusing
    validated filters, `reports.export` and `XlsxWriterService` for XLSX and a shared
    print-friendly landscape template for PDF/standalone HTML attachments, with accessible
    export options on preview/index; snapshots and scheduled delivery remained CSVs-only in
    pass 70, 410 routes and 158 Blade views, no schema/permission/role/dependency/config/env
    or API v1 change, manual Excel/LibreOffice/PDF/HTML review outstanding (K-67), and pass
    70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs
    including MariaDB 10.11.
33. Configurable custom-report snapshot and scheduled-delivery formats (pass 71) add
    migration `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php`
    (`report_definitions.snapshot_format` string(10) default `csv`; 36 migrations = 33
    application + 3 framework, 99 tables) and make snapshot generation/storage/download/
    audits and scheduled email/off-site delivery format-aware (`csv|xlsx|pdf|html`; CSV
    defaults/legacy fallback preserved), clearing stale snapshot/delivery state on format
    change; 410 routes and 158 Blade views unchanged, no permission/role/schedule/dependency/
    config/env or API v1 change (still 55 operations), manual spreadsheet/PDF/HTML review
    and live SMTP/off-site/queue-worker verification outstanding (K-68), and pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11.
34. Additional custom-report data sources (pass 72) add library circulation, staff
    attendance and staff leave report types with school-scoped title/staff/status/type/date
    filters, formatted columns/rows, filter descriptions and tenant guards; existing
    preview/export/snapshot/delivery paths are reused with no schema, route, permission,
    role, schedule, dependency, config/env or API v1/OpenAPI/SDK change (still 55
    operations); `CustomReportBuilderTest` 7/488, full suite 421/13520 across 73 classes,
    locally verified and verified in CI run `52954576878` on commit `f6b9908` (code commit
    `88048bb`) passing all four jobs including MariaDB 10.11, with the K-67/K-68 manual
    review limits still applying.
35. Auto-populated promotion certificates (pass 73) add `CertificateService` issuance from
    published results and an applied next-grade promotion decision, single and bulk
    promotion-certificate routes, PDF output, duplicate reuse, richer public verification
    details and issuance audits without a schema change; `CertificatePromotionTest` 3/56,
    CI run `52963182963` on commit `6ff2202` passed all four jobs including MariaDB 10.11.
36. Printable timetable PDFs (pass 74) add nullable `teachers.marital_status` (migration
    `2026_12_31_123023_add_marital_status_to_teachers_table.php`; 37 migrations, 99 tables)
    and `Teacher::titledName()` (`Mr.`/`Mrs.`/`Miss` rules), shared `TimetableService::grid()`
    and landscape A4 PDF endpoints for staff and linked parents with school header, grid,
    student-copy metadata and title legend; `TimetablePdfTest` 3/32, CI run `53011050779`
    on commit `3eec405` passed all four jobs including MariaDB 10.11.
37. Audited post-publication exam mark corrections (pass 75) add
    `exam_mark_corrections` (migration `2026_12_31_183131_create_exam_mark_corrections_table.php`;
    38 migrations, 100 tables), `ExamMarkCorrection` model/factory, `Exam::corrections()`,
    new `exams.correct` permission (90 permissions, 17 roles; principal, academic director,
    exam officer and wildcard admins only) and `POST /exams/{exam}/marks/correct`
    (`exams.marks.correct`); `ExamController@correctMark()` allows published/locked results
    only and transactionally records immutable old/new correction history, updates the mark,
    appends a `corrected` result-approval entry and writes an `exam.mark_corrected` audit;
    exam view shows the correction form/history for authorised staff; `ExamMarkCorrectionTest`
    4/53, full suite 433/13795 across 76 classes, 416 routes (358 web + 55 API v1 + 2
    callbacks + 1 CSP report), 85 models, 39 factories, 160 Blade views, 81 controllers.
38. Student registration forms, transfers and re-admission history (pass 76) add
    migration `2026_12_31_184800_create_student_readmissions_and_extend_transfers.php`
    (`student_transfers.destination_school` plus `student_readmissions`; 39 migrations =
    36 application + 3 framework, 101 tables), `StudentTransfer`/`StudentReadmission`
    models/factories and student relations, printable `GET /students/{student}/registration-form`
    (`students.registration-form`, `students.view`), and `POST /students/{student}/transfer`
    (`students.transfer`, `students.edit`) closing the active enrolment, suspending the
    portal account, recording transfer history and auditing `student.transferred`; recording
    an enrolment for a transferred/archived student logs a `student_readmissions` row,
    restores active status and reactivates the portal account with `student.readmitted`
    audit. Student profile adds registration-form link, transfer form, transfer history and
    re-admission history; `StudentRegistrationAndTransferTest` 4/66, full suite 437/13873
    across 77 classes, 418 routes (360 web + 55 API v1 + 2 callbacks + 1 CSP report), 87
    models, 41 factories, 161 Blade views, 81 controllers, permissions/roles/schedules
    unchanged (90/17/10).
39. Admission/enrollment certificates, QR verification, reissue history and student ID PDFs
    (pass 77) add migration `2026_12_31_190248_create_certificate_reissues_table.php`
    (`certificate_reissues`; 40 migrations = 37 application + 3 framework, 102 tables),
    `CertificateReissue` model/factory, `CertificateFactory` and `Certificate` reissue/QR
    helpers; `CertificateController` adds admission/enrollment certificate types with
    enrolment snapshots and required-enrolment validation, plus `POST
    /certificates/{certificate}/reissue` (`certificates.reissue`, `certificates.issue`)
    through `CertificateService::reissue()` (new verification number, copied metadata,
    single-level reissue per certificate, chained replacement reissues, audit
    `certificate.reissued`). Certificate show/PDF views render logo, inline QR code,
    admission/enrollment statements and reissue provenance/history; public verification
    displays reissue/replacement status. `GET /students/{student}/id-card/pdf`
    (`students.id-card.pdf`, `students.view`) renders the printable ID card PDF.
    `CertificateLifecycleTest` 3/102 and `StudentIdCardPdfTest` 1/13; full suite
    441/14002 across 79 classes, 420 routes (362 web + 55 API v1 + 2 callbacks + 1
    CSP report), 88 models, 43 factories, 162 Blade views, 81 controllers, permissions/roles/
    schedules unchanged (90/17/10).
40. Student master register, authoritative roster generation and registration numbers
    (pass 78) add migration `2027_01_01_094932_add_registration_number_to_students_table.php`
    (`students.registration_number` nullable string 40 with per-school unique index;
    41 migrations = 38 application + 3 framework, 102 tables), `Student::displayRegistrationNumber()`
    fallback to `student_number`, registration-number handling across admission, forms,
    PDF registration form, CSV import/template (including soft-deleted duplicate checks),
    CSV export, search, API resource and OpenAPI Student schema. New
    `StudentRosterService` provides the authoritative school-scoped roster over
    `student_enrollments` with current/latest year default, year/grade/section/subject/
    class-teacher/gender/enrollment-status/student-status/search filters, historical and
    archived soft-deleted rows, and row/pagination/filter-summary helpers shared by
    attendance, exam marks/responses/import, results and report cards. New routes
    `GET /students/roster` (`students.roster`) and `GET /students/roster/export`
    (`students.roster.export`, CSV/XLSX/PDF) with printable roster page and landscape PDF
    template. `StudentRosterTest` 9/373, `StudentAdmissionTest` 7/72,
    `StudentImportWizardTest` 5/113 and `AccessibilityTest` 18/2221; full suite
    452/14503 across 80 classes, 422 routes (364 web + 55 API v1 + 2 callbacks + 1 CSP
    report), 88 models, 43 factories, 164 Blade views, 81 controllers, permissions/roles/
    schedules unchanged (90/17/10).
41. Controlled duplicate student detection and record merging (pass 79) add migration
    `2027_01_01_175633_add_merge_tracking_to_students_and_create_student_merges_table.php`
    (nullable indexed `students.merged_into_student_id` self FK `nullOnDelete` outside SQLite;
    `student_merges` with unique `source_student_id`, school-scoped `target_student_id`,
    JSON snapshots/moved fields/record counts/conflicts, reason, merger and timestamp;
    42 migrations = 39 application + 3 framework, 103 tables), `StudentMerge` model,
    `Student` merge helpers and `StudentMergeService` identity-signal candidate detection,
    non-mutating preview and transactional merge. Merges lock both records, fill blank
    target profile fields, dedupe guardian links, move or suspend portal accounts, move 23
    related record groups while preserving conflicting unique/same-year rows on the archived
    source, snapshot both records, soft-delete the source with its merge pointer and audit
    `student.merged`. Routes `GET /students/duplicates`, `GET /students/duplicates/preview`
    and `POST /students/merge` use `students.view` plus new `students.merge` permission
    (91 permissions, 17 roles unchanged; granted to `registrar` and wildcard admins) with
    duplicate review/preview views, merged-source redirect to the surviving master profile,
    merge history, read-only archived profiles and exclusion of merged records from roster,
    default and duplicate queries. `StudentDuplicateMergeTest` 4/124; full suite
    456/14644 across 81 classes, 425 routes (367 web + 55 API v1 + 2 callbacks + 1 CSP
    report), 42 migrations, 103 tables, 89 models, 43 factories, 166 Blade views, 82
    controllers, 91 permissions, 17 roles and 10 schedules.
42. Student Excel/XLSX import support (pass 80) adds dependency-free `XlsxReaderService`
    (`ZipArchive`/DOM/XML; first worksheet via relationships/fallback, shared/inline/formula
    strings, sparse cells, row/column caps, DOCTYPE/XML rejection, built-in/custom dates and
    1900/1904 date systems) with no new Composer dependency. `StudentImportService`
    normalizes `.xlsx` uploads to CSV rows and records `source_format`; `StudentImportController`
    and legacy `POST /students/import` accept CSV/TXT/XLSX, show Excel/CSV copy and audit
    `Imported N student(s) from Excel|CSV` with `source_format`; the template route accepts
    `?format=xlsx` (same headers/example, `students-import-template.xlsx` via `XlsxWriterService`)
    alongside the CSV default; `config/uploads.php` `student_csv` allows `csv`, `txt`, `xlsx`
    (4 MB unchanged) and the wizard/index views accept/import CSV or Excel with both template
    links. `XlsxStudentImportTest` 3/79 and `StudentImportWizardTest` 5/113; full suite
    459/14723 across 82 classes, 425 routes (367 web + 55 API v1 + 2 callbacks + 1 CSP
    report), 42 migrations, 103 tables, 89 models, 43 factories, 166 Blade views, 82
    controllers, 91 permissions, 17 roles and 10 schedules unchanged.
43. Dedicated parent/guardian management (pass 81) adds `GuardianManagementService`
    (contact normalization with combined phone/alternate-phone/preferred-channel validation,
    global phone uniqueness on create/update, verification reset on phone change,
    primary/emergency link/unlink handling, idempotent verify/unverify and transactional
    idempotent portal account provisioning, audited `guardian.created`, `guardian.updated`,
    `guardian.phone_verified`, `guardian.phone_unverified`, `guardian.account_created`,
    `guardian.linked` and `guardian.unlinked`) and `GuardianController` with 11 web routes
    under `guardians.*`: directory/profile guarded by `guardians.view`, create/update/
    verify/unverify/account/student-link/student-unlink guarded by `guardians.manage`,
    preserving existing `students.guardians.*` routes. Visibility and actions are scoped
    through `student_guardians` links to active-school students including soft-deleted/merged
    history; `guardians` remains globally shared without `school_id`; archived/merged links
    are review-only and portal account creation is blocked without a current active student
    link. Views `guardians/{index,create,edit,show}`, sidebar `Guardians` link and
    students-index directory link. `GuardianManagementTest` 8/341; updated `AccessibilityTest`
    18/2286, `ResponsiveTablesTest` 4/328, `SecurityHeadersTest` 13/513 and
    `OnboardingAndEmptyStatesTest` 4/284; full suite 467/15148 across 83 classes, 436 routes
    (378 web + 55 API v1 + 2 callbacks + 1 CSP report), 42 migrations, 103 tables, 89 models,
    43 factories, 170 Blade views, 83 controllers, 91 permissions, 17 roles and 10 schedules
    unchanged.
