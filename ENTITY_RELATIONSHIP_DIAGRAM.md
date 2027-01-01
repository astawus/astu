# IEMS — Entity Relationship Diagram

The diagram below shows the principal entities and relationships. Framework tables
(`sessions`, `jobs`, `cache*`, `notifications`) are omitted. Every entity with a
`school_id` belongs to exactly one `schools` row; those edges are drawn only where clarity
requires it.

```mermaid
erDiagram
    SCHOOLS ||--o{ USERS : "employs/links"
    SCHOOLS ||--o{ ACADEMIC_YEARS : owns
    SCHOOLS ||--o{ GRADE_LEVELS : owns
    SCHOOLS ||--o{ SUBJECTS : owns
    SCHOOLS ||--o{ STUDENTS : enrolls
    SCHOOLS ||--o{ TEACHERS : employs
    SCHOOLS ||--o{ STAFF : employs
    SCHOOLS ||--o{ COURSES : offers
    SCHOOLS ||--o{ INVOICES : bills
    SCHOOLS ||--o{ INTEGRATIONS : configures
    SCHOOLS ||--o{ NOTIFICATION_TEMPLATES : configures
    SCHOOLS ||--o{ ANNOUNCEMENTS : publishes
    SCHOOLS ||--o{ AUDIT_LOGS : records
    SCHOOLS ||--o{ PREDICTIVE_MODELS : trains
    SCHOOLS ||--o{ EDUCATIONAL_INDICATORS : reports
    SCHOOLS ||--o{ SMS_CAMPAIGNS : sends
    SCHOOLS ||--o{ STAFF_ATTENDANCE_LOCKS : locks
    SCHOOLS ||--o{ TIMETABLE_SUBSTITUTIONS : records
    SCHOOLS ||--o{ EXAM_INVIGILATIONS : records
    SCHOOLS ||--o{ LIBRARY_TITLES : catalogues
    SCHOOLS ||--o{ LIBRARY_COPIES : holds
    SCHOOLS ||--o{ LIBRARY_LOANS : lends
    SCHOOLS ||--o{ REPORT_DEFINITIONS : defines
    USERS ||--o{ REPORT_DEFINITIONS : "creates/updates"
    SCHOOLS ||--o{ FINANCE_ADJUSTMENTS : records
    STUDENTS ||--o{ FINANCE_ADJUSTMENTS : adjusted_for
    USERS ||--o{ FINANCE_ADJUSTMENTS : records
    INVOICES ||--o{ FINANCE_ADJUSTMENTS : "optional invoice"
    REFUNDS ||--o| FINANCE_ADJUSTMENTS : "optional source (max one)"
    SCHOLARSHIPS ||--o| FINANCE_ADJUSTMENTS : "optional source (max one)"
    LIBRARY_TITLES ||--o{ LIBRARY_COPIES : has
    LIBRARY_COPIES ||--o{ LIBRARY_LOANS : lent_as
    STUDENTS ||--o{ LIBRARY_LOANS : borrows
    USERS ||--o{ LIBRARY_LOANS : "issues/returns/records lost"
    INVOICES ||--o{ LIBRARY_LOANS : "fine invoice"
    TIMETABLE_SESSIONS ||--o{ TIMETABLE_SUBSTITUTIONS : covered_by
    TEACHERS ||--o{ TIMETABLE_SUBSTITUTIONS : "absent/substitute"
    EXAMS ||--o{ EXAM_INVIGILATIONS : staffed_by
    TEACHERS ||--o{ EXAM_INVIGILATIONS : invigilates
    CLASSROOMS ||--o{ EXAM_INVIGILATIONS : hosts
    USERS ||--o{ TIMETABLE_SUBSTITUTIONS : creates
    USERS ||--o{ EXAM_INVIGILATIONS : creates
    STAFF ||--o{ STAFF_ATTENDANCE : marked
    STAFF ||--o{ LEAVE_RECORDS : requests
    STAFF_ATTENDANCE ||--o{ STAFF_ATTENDANCE_CORRECTIONS : corrects
    USERS ||--o{ SMS_CAMPAIGNS : creates
    USERS ||--o{ STAFF_ATTENDANCE_LOCKS : locks
    USERS ||--o{ STAFF_ATTENDANCE_CORRECTIONS : "requests/reviews"
    SMS_CAMPAIGNS ||--o{ NOTIFICATION_OUTBOX : "recipient messages (morph)"

    USERS }o--o{ ROLES : "user_roles (+school_id)"
    ROLES }o--o{ PERMISSIONS : "permission_role"

    ACADEMIC_YEARS ||--o{ ACADEMIC_TERMS : contains
    ACADEMIC_YEARS ||--o{ STUDENT_ENROLLMENTS : scopes
    ACADEMIC_YEARS ||--o{ EXAMS : scopes
    ACADEMIC_YEARS ||--o{ FEE_STRUCTURES : scopes

    GRADE_LEVELS ||--o{ SECTIONS : has
    GRADE_LEVELS ||--o{ SUBJECTS : offers
    GRADE_LEVELS ||--o{ STUDENT_ENROLLMENTS : classifies
    GRADE_LEVELS ||--o{ EXAMS : targets

    SECTIONS ||--o{ STUDENT_ENROLLMENTS : places
    SECTIONS ||--o{ TEACHER_ASSIGNMENTS : assigned
    SECTIONS ||--o{ TIMETABLE_SESSIONS : schedules
    SECTIONS ||--o{ EXAMS : sits
    SECTIONS ||--o{ ATTENDANCE_SESSIONS : records

    SUBJECTS ||--o{ TEACHER_ASSIGNMENTS : taught
    SUBJECTS ||--o{ EXAMS : examined
    SUBJECTS ||--o{ COURSES : "LMS mapping"

    TEACHERS ||--o{ TEACHER_ASSIGNMENTS : receives
    TEACHERS ||--o{ ATTENDANCE_SESSIONS : marks
    TEACHERS ||--o{ COURSES : instructs

    STUDENTS ||--o{ STUDENT_ENROLLMENTS : has
    STUDENTS }o--o{ GUARDIANS : "student_guardians"
    STUDENTS ||--o{ ATTENDANCE_RECORDS : attends
    STUDENTS ||--o{ EXAM_MARKS : scores
    STUDENTS ||--o{ CERTIFICATES : receives
    STUDENTS ||--o{ PROMOTION_RECORDS : decided
    STUDENTS ||--o{ COURSE_ENROLLMENTS : learns
    STUDENTS ||--o{ LESSON_PROGRESS : progresses
    STUDENTS ||--o{ ASSIGNMENT_SUBMISSIONS : submits
    STUDENTS ||--o{ QUIZ_ATTEMPTS : attempts
    STUDENTS ||--o{ INVOICES : billed
    STUDENTS ||--o{ PAYMENTS : pays
    STUDENTS ||--o{ PREDICTIONS : predicted

    GUARDIANS ||--o{ USERS : "portal account"

    ATTENDANCE_SESSIONS ||--o{ ATTENDANCE_RECORDS : contains
    ATTENDANCE_RECORDS ||--o{ ATTENDANCE_CORRECTIONS : corrects

    EXAMS ||--o{ EXAM_MARKS : grades
    EXAMS ||--o{ EXAM_QUESTIONS : asks
    EXAMS ||--o{ RESULT_APPROVALS : lifecycle
    EXAM_QUESTIONS ||--o{ QUESTION_OPTIONS : offers
    EXAM_QUESTIONS ||--o{ STUDENT_RESPONSES : answered

    COURSES ||--o{ COURSE_MODULES : structures
    COURSES ||--o{ LESSONS : contains
    COURSES ||--o{ COURSE_ENROLLMENTS : enrols
    COURSES ||--o{ ASSIGNMENTS : sets
    COURSES ||--o{ QUIZZES : sets
    COURSES ||--o{ LMS_PACKAGES : hosts
    COURSES ||--o{ LMS_MATERIALS : stores
    COURSES ||--o{ DISCUSSIONS : hosts
    COURSE_MODULES ||--o{ LESSONS : groups

    LESSONS ||--o{ LESSON_PROGRESS : tracked
    LESSONS ||--o| LMS_PACKAGES : embeds
    LMS_PACKAGES ||--o{ LMS_PACKAGE_ATTEMPTS : tracked_as
    STUDENTS ||--o{ LMS_PACKAGE_ATTEMPTS : attempts
    USERS ||--o{ LMS_PACKAGES : uploads
    ASSIGNMENTS ||--o{ ASSIGNMENT_SUBMISSIONS : receives
    QUIZZES ||--o{ QUIZ_QUESTIONS : contains
    QUIZZES ||--o{ QUIZ_ATTEMPTS : attempted
    QUIZ_ATTEMPTS ||--o{ QUIZ_ANSWERS : records
    QUIZ_QUESTIONS ||--o{ QUIZ_ANSWERS : graded

    MESSAGE_THREADS ||--o{ MESSAGE_PARTICIPANTS : includes
    MESSAGE_THREADS ||--o{ MESSAGES : contains
    USERS ||--o{ MESSAGES : sends

    FEE_STRUCTURES ||--o{ INVOICES : generates
    INVOICES ||--o{ PAYMENTS : receives
    PAYMENTS ||--o{ REFUNDS : refunded
    PAYMENTS ||--o{ PAYMENT_WEBHOOKS : "provider callback"

    PREDICTIVE_MODELS ||--o{ PREDICTIONS : produces
```

## Cardinality notes

| Relationship | Cardinality | Notes |
| --- | --- | --- |
| School ↔ academic years | 1:N | One year flagged `is_current` per school |
| Year ↔ terms | 1:N | One current term per year (ordered by `sequence`) |
| Grade ↔ sections | 1:N | Unique section name per grade |
| Student ↔ enrolments | 1:N | One active enrolment per year; history retained |
| Student ↔ guardians | N:M | Pivot carries relationship, primary and emergency flags |
| Student ↔ user | 1:1 (optional) | The single identity used by SMS, LMS and portals |
| Guardian ↔ user | 1:1 (optional) | Parent portal account |
| Session ↔ records | 1:N | Unique per student per session |
| Exam ↔ marks | 1:N | Unique per student; absent represented explicitly |
| Course ↔ enrolments | 1:N | Unique per student; duplicates return the existing row |
| Invoice ↔ payments | 1:N | Only verified payments affect `amount_paid`/`balance` |
| Finance adjustments ↔ refunds/scholarships/students | 1:N / 0..1 per source | Pass 51 `finance_adjustments` rows record explicit manual/refund/scholarship credit/debit ledger entries for one school/student; `refund_id`/`scholarship_id` are unique and nullable, and optional academic year/fee type/invoice references are null on delete; entries never mutate payment, refund, scholarship or invoice rows |
| Model ↔ predictions | 1:N | Train/test split retained for diagnostics |
| SMS campaign ↔ outbox messages | 1:N | Morph `notifiable` (`SmsCampaign`); each recipient has an idempotent `sms.campaign` row (`campaign:{id}:{sha1(phone)}`); `scheduled_at`/`failure_reason` added in pass 9, scheduled campaigns have no outbox rows until queued |
| School ↔ staff attendance locks | 1:N per date | One lock per `(school_id, date)` (unique); blocks direct register saves for that date |
| Staff attendance ↔ corrections | 1:N | Requests captured on locked dates, reviewed approve/reject; approval updates the attendance row in a transaction |
| Student/parent ↔ portal payments | 1:N via invoices | Portal web/API initiation creates only a `pending` payment; finance verification (`finance.verify`) remains the only path to `verified` |
| Timetable session + substitutions | 1:N | Each substitution belongs to one session/date (unique per school/session/date) with its regular teacher as absent teacher and an optional substitute status `pending|assigned` |
| Exam + invigilations | 1:N | Unique teacher per exam; role `lead_invigilator|invigilator|reliever` with at most one lead per exam and optional same-school classroom |
| Teacher + substitutions/invigilations | 1:N | A teacher can be the absent regular teacher, a substitute (conflict-checked), or an invigilator; same-date other-exam invigilation is warned, not blocked |
| Library title ↔ copies ↔ loans | 1:N / 1:N | A title has copies (`(school_id, barcode)` unique); a copy can have many loans but only one active `borrowed` loan; copies with loan history cannot be deleted; `library_titles.max_renews` (0-10, default 2) bounds active-loan renewals (`renewal_count`, `last_renewed_at`); pass 38 adds `library_titles.replacement_fee` (default 0) and `accrue_fines_daily` (default false) |
| Student + library loans | 1:N | Only active same-school students can borrow; one active loan per title per student; overdue returns create or update one unpaid/partial `library_fine` invoice linked by `fine_invoice_id`; pass 36 adds loan status `lost` with `lost_at`/`lost_by` (marking an on-loan copy lost closes the loan and adds late fine + optional replacement fee); pass 37 exposes these existing rows read-only via `/api/v1` library and portal loan endpoints; pass 38 adds `accrued_fine_days` and daily accrual updating the same invoice in place while preserving verified payments |
| User ↔ two-factor authentication | 1:0..1 | Pass 16 adds no new table: `users` carries encrypted `two_factor_secret`, encrypted JSON `two_factor_recovery_codes` (8 bcrypt hashes), `two_factor_confirmed_at` and `two_factor_last_timestep`; privileged roles require a confirmed secret |
| School ↔ report definitions | 1:N | Pass 49: one row per saved custom report definition with `name` unique per school, `type` in `students|attendance|finance|results`, JSON `filters`, `schedule` in `none|daily|weekly|monthly`, snapshot state (`last_run_at`, `last_status`, `last_row_count`, `last_error`) and creator/updater user references; CSV snapshots are local files, not database rows |

Platform settings (`platform_name`, `support_email`, `support_phone`, `maintenance_notice`)
live in the standalone key/value `system_settings` table (no foreign keys) and are managed
from `/platform/settings`; finance payment instructions live in the existing `schools.settings`
JSON rather than a separate table.

In-app notifications use Laravel's framework `notifications` table (omitted from the diagram):
one row per `User` (`notifiable` morph) with `type`, `data` (`title`, `body`, `category`,
`url`, `school_id`, dedupe keys) and nullable `read_at`. Notifications are generated in-app
only; they do not create outbox rows or claim external delivery.

Two-factor authentication state is stored on `users` (no separate table): encrypted
`two_factor_secret`, encrypted `two_factor_recovery_codes` JSON (8 bcrypt hashes), nullable
`two_factor_confirmed_at` and nullable `two_factor_last_timestep` for TOTP replay
protection. Both secret columns are hidden from serialization; recovery codes are consumed
on use.

Queue health (pass 39) adds no schema or relationship change: it reads Laravel's framework
`jobs` table (`pending`/reserved/delayed counts and oldest waiting/reservation times for the
database queue; pass 43 adds `oldest_reserved_at`) and `failed_jobs` table
(`database-uuids` failed count, latest failure time and 50 most recent rows with only
sanitised/truncated first exception lines; no payloads/traces). Failed-job retry requeues
the stored payload on its configured connection/queue (attempts reset to 0, expired
`retryUntil` cleared) and deletes the failed row only on success; forget deletes only the
failed record. Both are platform-only (`platform.queue.manage`) and audited as
`system.queue_job_retried`/`system.queue_job_forgotten`. Pass 43's scheduled read-only
`queue:health` command reads the same tables without creating, changing or deleting any row.

Analytics dashboard, API overview and reports index caching and invalidation (passes 40-44)
add no entity, relationship or schema change: the `AnalyticsSummaryService`
summary/overview/reports-summary payloads and the per-school generation marker
(`analytics.summary.version.school.{schoolId}`, bumped by `AnalyticsCacheInvalidator` on
`saved`/`deleted` events for 18 models including `Course`) are derived, ephemeral cache
entries (in the configured cache store, e.g. framework `cache` table). Summaries are keyed
per school, academic year and generation
(`analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`,
or `.year.none.version.{generation}`; API overview uses the same pattern with
`analytics.overview.v1` and pass 44 reports index uses it with `reports.summary.v1`) with a
`computed_at` timestamp; no table or column is added and source records remain the only
source of truth. Pass 45 (CSS contrast palette/tests) adds no entity, relationship or
schema change either; pass 46 (MariaDB CI database job and portable backup test) also adds
no entity, relationship or schema change and keeps 24 migrations / 91 tables. Pass 47 (exam
marks CSV import wizard) upserts existing `ExamMark` rows (`exam_id` + `student_id`) and adds
no entity, relationship or schema change either (still 24 migrations / 91 tables). Pass 48
(guardians CSV import wizard) links existing or newly created `Guardian` rows to active
students through `student_guardians` via `StudentAdmissionService::linkGuardian()` and adds
no entity, relationship or schema change either (still 24 migrations / 91 tables). Pass 49
(custom report builder) adds the `ReportDefinition` entity/table `report_definitions`:
each row belongs to one school (`school_id` cascade delete) and references `created_by`/
`updated_by` users (nullable, null on delete), with unique `(school_id, name)` and index
`(school_id, schedule)`. Stored filters reference existing school-scoped records
(academic years, grades, sections, subjects, exams) by ID through validation, not foreign
keys; generated CSV snapshots live on local disk under `reports/{schoolId}/definition-{id}.csv`
and are not a database table. Pass 50 (scheduled report delivery) adds only per-definition
delivery opt-in/state columns (`delivery_email`, `delivery_offsite`, `last_delivery_at`,
`last_delivery_status`, `last_delivery_error`) on `report_definitions`; off-site copies of
scheduled snapshots (with `.sha256` sidecars) live outside the database on the configured
`REPORT_OFFSITE_DISK` under `{REPORT_OFFSITE_PATH}/{school_id}/definition-{id}/{filename}`,
so no entity, relationship or new table is added. Pass 51 (explicit finance adjustment
ledger records) adds the `FinanceAdjustment` entity/table `finance_adjustments`: each row
belongs to one school and student (cascade deletes), optionally references one academic
year, fee type, invoice, refund or scholarship (null on delete; unique `refund_id` and
`scholarship_id` allow at most one adjustment per source), and stores the recording user
(nullable, null on delete); `Refund`/`Scholarship` expose has-one `adjustment()` relations.
`reference_number` is unique and entries carry `source` (`manual|refund|scholarship`),
`direction` (`credit|debit`), amount/currency, reason and `recorded_at`; no payment,
receipt, refund, scholarship or invoice row is mutated. Pass 52 (local Abadir demo seeder)
adds no entity, relationship or schema change (still 27 migrations / 93 tables). Pass 53
(exam papers, Aiken imports and SCORM/H5P packages) adds nullable exam-paper metadata on
`exams` (`paper_path`, `paper_original_name`, `paper_mime_type`, `paper_size_bytes`,
`paper_uploaded_by` FK users null on delete, `paper_uploaded_at`) and two entities:
`LmsPackage` (`lms_packages`: school/course/lesson cascade FKs with unique `lesson_id`,
`package_type` `scorm|h5p`, original name, archive/extract paths, entry point, nullable
manifest version, JSON metadata, size, uploader, school+type index) and `LmsPackageAttempt`
(`lms_package_attempts`: school/package/student cascade FKs, `completion_status`,
`success_status`, score raw/min/max, lesson location, suspend data, session time, attempt
count, started/last-committed/completed timestamps, unique package+student and school+student
index). Pass 54 (OpenAPI 3.1 contract) and pass 55 (browser SDK, PWA static shell and
accessibility/PDF fixes) add no entity, relationship or schema change (still 28 migrations /
95 tables). 28 migrations (25 application + 3 framework) / 95 tables. Passes 68-75 extend
the schema to 39 migrations (36 application + 3 framework) / 101 tables: `pdf_exports`
(pass 68), `report_definitions.snapshot_format` (pass 71), `teachers.marital_status`
(pass 74), `exam_mark_corrections` (pass 75; `ExamMarkCorrection` belongs to school,
exam, student, exam mark and correcting user, and `Exam::corrections()` exposes the
immutable old/new mark/absence history), and pass 76's `student_transfers.destination_school`
plus `student_readmissions` (`StudentReadmission` belongs to school, student, academic
year, grade level, optional section and creator; `Student::transfers()`/`readmissions()`
expose history). Pass 73 adds no schema change. Pass 77 extends the schema to 40
migrations (37 application + 3 framework) / 102 tables with `certificate_reissues`
(`CertificateReissue` belongs to school, original certificate and optional replacement
certificate plus reissuing user; unique `certificate_id` enforces one reissue per
certificate; `Certificate::reissues()`/`originReissue()` expose replacement history). Pass 78
adds nullable per-school unique `students.registration_number` (41 migrations / 102 tables;
authoritative roster reads `student_enrollments` via `StudentRosterService`). Pass 79 extends
the schema to 42 migrations (39 application + 3 framework) / 103 tables with
`students.merged_into_student_id` (nullable indexed self FK `nullOnDelete` outside SQLite) and
`student_merges` (`StudentMerge` belongs to school, source student and target student plus the
merging user; unique `source_student_id` enforces one merge log per archived source and JSON
snapshots/moved fields/record counts/conflicts preserve the merge audit; `Student` exposes
`mergedInto()`/`merges()` and merged sources are soft-deleted for roster/default/duplicate
exclusion while `students.show` redirects to the surviving target).

## Identity rule

There is exactly one `students` row per learner per school. Enrolment, attendance, marks,
LMS activity, invoices, predictions and portal access all reference that same `students.id`.
No LMS-specific duplicate learner record exists.
