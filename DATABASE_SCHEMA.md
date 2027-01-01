# IEMS — Database Schema

Engine: MariaDB 10.11 / MySQL 8 (production), SQLite `:memory:` (tests).
Schema source of truth: `database/migrations/2026_12_14_00000*.php` plus additive
migrations `database/migrations/2026_12_16_*.php`, `database/migrations/2026_12_17_*.php`,
`database/migrations/2026_12_19_*.php`, `database/migrations/2026_12_21_*.php`,
`database/migrations/2026_12_23_*.php`, `database/migrations/2026_12_24_*.php`,
`database/migrations/2026_12_25_*.php`, `database/migrations/2026_12_26_*.php`,
`database/migrations/2026_12_27_*.php` and
`database/migrations/2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php`,
`database/migrations/2026_12_31_123023_add_marital_status_to_teachers_table.php` and
`database/migrations/2026_12_31_183131_create_exam_mark_corrections_table.php` and
`database/migrations/2026_12_31_184800_create_student_readmissions_and_extend_transfers.php`,
`database/migrations/2026_12_31_190248_create_certificate_reissues_table.php`,
`database/migrations/2027_01_01_094932_add_registration_number_to_students_table.php` and
`database/migrations/2027_01_01_175633_add_merge_tracking_to_students_and_create_student_merges_table.php`
(42 migrations on disk: 39 application + 3 framework; 103 tables, 89 models, 43 factories).
Pass 77 adds `certificate_reissues`; pass 78 adds nullable per-school unique
`students.registration_number`; pass 79 adds nullable indexed `students.merged_into_student_id`
and `student_merges`.
All application tables have `id`, `created_at`, `updated_at` unless stated. Tables marked
**SD** use soft deletes.

## 1. Conventions

- Tenant tables carry `school_id` (`foreignId … constrained()->cascadeOnDelete()`), indexed.
- `user_id` references are nullable where a user account is optional.
- Pass 28 credential/session revocation adds no schema change: it deletes stored framework
  `sessions` rows, deletes Sanctum `personal_access_tokens` rows and rotates the existing
  `users.remember_token` column. Pass 29 recovery-code regeneration also adds no schema
  change: it rewrites the existing encrypted `two_factor_recovery_codes` array on `users`
  while keeping `two_factor_secret` and `two_factor_confirmed_at` unchanged. Pass 30 audit
  CSV export row caps/cursor paging adds no schema change (configuration and controller
  behaviour only; the existing `audit_logs.new_values` JSON stores the new export fields).
  Pass 31 ZIP/Office archive entry scanning also adds no schema change (upload scanner and
  `config/uploads.php` limits only). Pass 32 CSP violation report collection adds no schema
  change: reports are written only to the daily `csp` log channel (`config/security.php` and
  `config/logging.php`). Pass 33 database backup off-site copies add no schema change
  (shared `BackupOffsiteUploader`, `config/backup.php` and `BACKUP_OFFSITE_DATABASE_PATH`
  only). Pass 34 CSP report-only rollout and trusted proxy settings add no schema change
  (`config/security.php` `csp.report_only` and `config/trustedproxy.php` only). Pass 35 API
  token expiry, ability enforcement and pruning add no schema change: it uses the existing
  Sanctum `personal_access_tokens` columns (`abilities`, `expires_at`, `last_used_at`) and
  only changes configuration, middleware, login response and the scheduled prune command.
  Pass 36 adds `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables` adding
  `library_titles.max_renews` (unsigned smallint default 2) and `library_loans.renewal_count`
  (default 0), `last_renewed_at`, `lost_at` and `lost_by` (nullable FK to `users`, null on
  delete); no new tables were added (still 91). Pass 37 adds read-only library/circulation
  and portal loan API resources over the existing library tables with no schema change.
  Pass 38 adds `2026_12_21_180700_add_replacement_fee_and_daily_accrual_to_library_tables`:
  `library_titles.replacement_fee` (`decimal(10,2)` default 0),
  `library_titles.accrue_fines_daily` (boolean default false) and
  `library_loans.accrued_fine_days` (unsigned smallint default 0); still 91 tables. Pass 39
  platform queue health monitoring and failed-job retry/forget controls add no schema
  change: they read the existing framework `jobs` and `failed_jobs` tables and manage failed
  rows in place (requeue stored payload via the queue, or delete the failed row). Passes
  40-42 analytics dashboard/API overview aggregate caching and event-driven invalidation
  (18 models including `Course`) add no schema change: summaries and per-school cache
  generation markers are derived, ephemeral values in the configured cache store (the
  existing framework `cache` table under `CACHE_STORE=database`), keyed per
  school/academic year/generation and never a source of record. Pass 43 adds the scheduled
  read-only `queue:health` command and `oldest_reserved_at` reporting with no schema change:
  it reads the existing framework `jobs`/`failed_jobs` tables without creating, modifying or
  deleting rows. Pass 44 reports index summary caching is likewise ephemeral in the
  configured cache store (`reports.summary.v1...` keys under the existing per-school
  generation) with no schema change; pass 45 (CSS contrast palette and tests) also makes
  no schema change; pass 46 (MariaDB 10.11 CI `database` job and portable backup test) makes
  no schema change either and verifies the same 24 migrations and 91 tables on MariaDB in CI
  (local MariaDB migration/seed completed in pass 46 with 24 migrations, 91 tables, 87
  permissions and 17 roles); pass 47 (exam marks CSV import wizard) reuses the existing
  `exam_marks` table and makes no schema change either, storing only temporary per-user CSV
  state on the local disk; pass 48 (guardians CSV import wizard) reuses the existing
  `guardians` and `student_guardians` tables via `StudentAdmissionService::linkGuardian()`
  and likewise makes no schema change; pass 49 (custom report builder) adds
  `2026_12_23_020656_create_report_definitions_table` creating the `report_definitions`
  table (school-scoped saved report definitions, schedules and snapshot state; 25
  migrations = 22 application + 3 framework, 92 tables). Local MariaDB applied, rolled
  back (step 1) and re-applied the migration and re-seeded 88 permissions / 17 roles; pass 50
  (scheduled report delivery) adds
  `2026_12_23_025535_add_delivery_settings_to_report_definitions_table` adding
  `report_definitions.delivery_email` (nullable string 190), `delivery_offsite` (boolean
  default false), `last_delivery_at` (nullable timestamp), `last_delivery_status` (nullable
  string 20) and `last_delivery_error` (nullable string 500); still 92 tables (26 migrations =
  23 application + 3 framework, 88 permissions, 17 roles). Local MariaDB applied, rolled back
  (step 1) and re-applied the pass 50 migration and re-ran the seeder cleanly. Pass 51
  (explicit finance adjustment ledger records) adds
  `2026_12_23_123141_create_finance_adjustments_table` creating the `finance_adjustments`
  table (explicit manual/refund/scholarship credit/debit ledger entries; 27 migrations = 24
  application + 3 framework, 93 tables, 89 permissions, 17 roles). Local MariaDB applied,
  rolled back (step 1) and re-applied the pass 51 migration and re-ran the seeder cleanly
  (89 permissions, 17 roles). Pass 52 (local Abadir demo seeder and seeded-data regression
  fixes) adds no schema change (still 27 migrations = 24 application + 3 framework, 93 tables,
  89 permissions, 17 roles). Pass 53 (exam papers, Aiken imports and SCORM/H5P packages) adds
  `2026_12_24_040600_add_exam_paper_and_lms_packages_tables`: six nullable paper metadata
  columns on `exams` (`paper_path`, `paper_original_name`, `paper_mime_type` length 150,
  `paper_size_bytes`, `paper_uploaded_by` FK to `users` null on delete, `paper_uploaded_at`)
  and new `lms_packages` / `lms_package_attempts` tables (28 migrations = 25 application + 3
  framework, 95 tables, 89 permissions, 17 roles). Local MariaDB applied, rolled back
  (step 1) and re-applied the pass 53 migration cleanly. Pass 54 (OpenAPI 3.1 contract) adds
  no migration or schema change (still 28 migrations = 25 application + 3 framework, 95
  tables, 89 permissions, 17 roles). Pass 55 (browser SDK, PWA static shell and
  accessibility/PDF fixes) adds no migration or schema change either (still 28 migrations =
  25 application + 3 framework, 95 tables, 89 permissions, 17 roles). Pass 56 (item analysis
  verification/hardening) also makes no schema change (still 28/95/89/17). Pass 57 (course
  publication approval and messaging recipient restrictions) adds
  `2026_12_25_042212_add_publication_approval_to_courses_table` adding nullable
  `courses.submitted_by` and `courses.approved_by` user FKs (`nullOnDelete`), plus
  `submitted_at`, `approved_at` and `publication_note` (text nullable) on `courses`
  (29 migrations = 26 application + 3 framework, 95 tables, unchanged 89 permissions / 17
  roles); verified on SQLite fresh/rollback/re-apply and by CI run 51838485917 (MariaDB
  10.11). Pass 58 (parent monitoring portal breadth and guardian boundaries) adds no migration
  or schema change (still 29 migrations = 26 application + 3 framework, 95 tables, 80 models,
  35 factories, 89 permissions / 17 roles); it reads existing guardian-student, enrolment,
  attendance, exam, LMS, library, finance, timetable and message tables and adds no new
  persistence. Pass 59 (school-fee/LMS billing separation, LMS fee policy and finance
  reporting) adds `2026_12_25_070000_add_billing_policy_and_reporting_support.php`:
  `courses.optional_pricing_enabled` (boolean default false), `fee_structures.effective_date`
  (nullable date), `invoices.course_id` (nullable FK to `courses`, null on delete),
  `invoices.fee_category` (nullable string 40), `invoices.billing_period` (nullable string
  30), `invoices.discount_amount`/`scholarship_amount` (`decimal(12,2)` default 0), index
  `invoices_student_category_course_index` on `(school_id, student_id, category, course_id)`,
  and the new `fee_exemptions` table (30 migrations = 27 application + 3 framework, 96
  tables, 81 models, 36 factories, unchanged 89 permissions / 17 roles); verified on SQLite
  fresh/rollback/re-apply and fresh temp database, and by CI run 51838485917 (MariaDB
  10.11). Pass 60 (student academic performance monitoring and attendance/absenteeism
  analysis) adds no migration or schema change (still 30 migrations = 27 application + 3
  framework, 96 tables, 81 models, 36 factories, 89 permissions / 17 roles): it derives
  performance dashboards and attendance reports from existing student, enrolment,
  attendance, exam, LMS, promotion and guardian tables, stores configurable attendance
  follow-up thresholds in the existing `schools.settings` JSON column, and adds no new
  persistence; CI run 51895385805 (MariaDB 10.11, commit `e179dd5`) re-ran fresh
  migrations/seeders and the full suite against this unchanged schema. Pass 61
  (historical performance regression/prediction and comparative analysis) adds
  `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extending existing
  prediction tables (no new tables; still 96): `predictive_models` gains `level`
  (string 30 default `student`), `model_type` (string 50 default `multiple_linear_regression`),
  `target_label` (string 120 nullable), `training_period_start`/`training_period_end` and
  `testing_period_start`/`testing_period_end` (nullable dates), `validation_method` (string
  80 nullable), JSON `metrics`/`correlations`/`descriptive_statistics`/`simple_regressions`/
  `trend`/`metadata`, `outcome_threshold` (decimal 6,2 nullable), `limitations` (text
  nullable) and `prediction_date` (nullable timestamp); `predictions` gains `entity_type`
  (string 30 default `student`), `entity_id` (nullable unsigned big integer), `entity_label`
  (string 150 nullable), nullable unsigned big integers `grade_level_id`/`section_id`/
  `course_id`/`academic_year_id`/`academic_term_id`, `target_period` (string 80 nullable),
  `is_estimated` (boolean default true), `confidence_lower`/`confidence_upper`/`residual`
  (decimal 8,2 nullable), `classification_label` (string 30 nullable),
  `classification_probability` (decimal 6,4 nullable), `prediction_date` (nullable
  timestamp), composite indexes `predictions_model_split_idx`
  `(predictive_model_id, split)` and `predictions_school_entity_idx`
  `(school_id, entity_type)`, and backfills existing `entity_id` from `student_id`. Rollback restores the missing single-column FK
  indexes before dropping the new composite indexes (MariaDB otherwise rejects rollback
  with error 1553). Verified on SQLite fresh/rollback/re-apply and a fresh MariaDB 10.11
  temporary database (dropped afterward; 31 migrations = 28 application + 3 framework, 96
  tables, 81 models, 36 factories, 89 permissions / 17 roles). A pass 61 CI fix adds
  `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php`, widening
  `predictions.split` so forecast labels fit MariaDB strict mode (32 migrations = 29
  application + 3 framework, 96 tables; CI run 51942463574 on commit `d8da04c` passed all
  four jobs). Pass 62 (educational M&E dashboard and configurable indicator definitions)
  adds `2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php`:
  `educational_indicators` gains `calculation_method` (nullable string 200),
  `responsible_unit` (nullable string 120), `performance_threshold` (nullable
  `decimal(10,2)`) and `threshold_direction` (string 10 default `at_least`), and the new
  `indicator_definitions` table stores school-scoped configurable definitions with
  school cascade FK, unique `(school_id, code)` and index `(school_id, is_active)` (33
  migrations = 30 application + 3 framework, 97 tables, 82 models, 37 factories, unchanged
  89 permissions / 17 roles); verified on SQLite fresh/rollback/re-apply and a fresh
  MariaDB 10.11 temporary database dropped afterward. Pass 62's CI run 51948576654 on commit
  `6cb7415` passed all four jobs. Pass 63 (offline attendance capture with conflict-safe sync)
  adds `2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php`:
  `attendance_sessions.revision` (unsigned integer default 1, after `status`) and the new
  `attendance_sync_submissions` table (school cascade FK, nullable user FK null on delete,
  idempotency key, SHA-256 payload hash, nullable session FK null on delete, HTTP/result
  status, nullable conflict code, nullable JSON response payload, unique
  `(school_id, idempotency_key)`, index `(school_id, created_at)`; 34 migrations = 31
  application + 3 framework, 98 tables, 83 models, 37 factories, unchanged 89 permissions /
  17 roles); verified on SQLite fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary
  database dropped afterward. Pass 64 (mobile-first table patterns, F-47) makes no schema,
  migration, table, model, factory or permission/role change: it updates existing
  `public/assets/app.js`/`app.css`, three Blade views (`academic/index`, `results/student`,
  `timetable/index`) and tests only (still 34 migrations = 31 application + 3 framework, 98
  tables, 83 models, 37 factories, 89 permissions / 17 roles). Pass 65 (empty-state
  illustrations and onboarding checklist, F-48) likewise makes no schema, migration, table,
  model, factory or permission/role change: it adds `SchoolOnboardingService`, the
  `components/empty-state`/`partials/empty-illustration` Blade views (153 Blade views),
  `public/assets/app.css` rules and tests only (still 34 migrations = 31 application + 3
  framework, 98 tables, 83 models, 37 factories, 89 permissions / 17 roles). Pass 66 (bulk
  actions for marks, attendance and invoices, F-49) likewise makes no schema, migration,
  table, model, factory or permission/role change: it adds web route `POST
  /finance/invoices/bulk` (`Finance\InvoiceController@bulkUpdate`, `finance.manage`), updates
  `exams/show`, `attendance/mark` and `finance/invoices/index` plus `public/assets/app.js`/
  `app.css`, and adds `BulkActionsTest` only (still 34 migrations = 31 application + 3
  framework, 98 tables, 83 models, 37 factories, 89 permissions / 17 roles). Pass 67 (dark
  mode polish, F-50) likewise makes no schema, migration, table, model, factory or
  permission/role change: it adds `public/assets/theme.js` and the
  `partials/theme-init`/`partials/theme-toggle` Blade views (155 Blade views), updates all 7
  HTML layouts, `public/assets/app.css`, `public/sw.js` (cache `v2`) and `public/offline.html`,
  and adds `DarkModeTest` only (still 34 migrations = 31 application + 3 framework, 98
  tables, 83 models, 37 factories, 89 permissions / 17 roles). Pass 67 code commit `bacddfa`
  is pushed to `origin/main` and CI run 52085426243 on commit `ffb8cb8` passed all four jobs
  including MariaDB 10.11. Prior CI run
  52077830154 on follow-up commit `58be45a` passed all four jobs including MariaDB 10.11
  covering passes 63-66 (the follow-up made `OnboardingAndEmptyStatesTest` use an explicit
  `2019/2020` inactive academic year to avoid a random factory collision; prior verified pass
  62 run 51948576654 on commit `6cb7415`). Pass 68 (queue PDF generation, F-42) adds
  `2026_12_27_102855_create_pdf_exports_table.php` creating `pdf_exports` (school cascade FK,
  nullable user/student nullOnDelete FKs, type `report_card|transcript`, nullable JSON params,
  status `queued|processing|completed|failed` default `queued`, filename, nullable
  path/error/expires_at/completed_at, timestamps, composite indexes `(school_id, user_id,
  student_id)` and `(status, expires_at)`), with new `PdfExport` model/factory and
  `PdfExportService`; 35 migrations = 32 application + 3 framework, 99 tables, 84 models, 38
  factories, unchanged 89 permissions / 17 roles. Migration 35 was applied on local MariaDB
  and `php artisan pdf-exports:prune --dry-run` reported 0 expired records/files; pass 68
  was verified in CI run `52098582400` on commit `9e41cd1` (all four jobs including MariaDB
  10.11; local suite 409 tests / 13033 assertions across 71 classes). Pass 69 makes no
  schema, migration, model, factory or permission/role change (still 35 migrations = 32
  application + 3 framework, 99 tables, 84 models, 38 factories); its local-only demo
  seeders add historical/current sample rows (academic years/terms, enrollments, exams/
  marks, attendance, LMS, promotions) without altering schema, and roster exports read
  existing data only (417 tests / 13231 assertions across 73 classes locally; pass 69 CI run
  `52752073745` on commit `5df1723` (code commit `4f96dac`) passed all four jobs including
  MariaDB 10.11). Pass 70 (custom report XLSX/PDF/HTML exports) makes no schema, migration,
  model, factory or permission/role change (still 35 migrations = 32 application + 3
  framework, 99 tables, 84 models, 38 factories); XLSX/PDF/HTML exports read existing
  `report_definitions` and live report data only, with no persisted export artifacts (418
  tests / 13298 assertions across 73 classes locally; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11). Pass 71
  (configurable custom-report snapshot/delivery formats) adds
  `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adding
  `report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`;
  36 migrations = 33 application + 3 framework, 99 tables, 84 models, 38 factories, 89
  permissions / 17 roles unchanged), applied, rolled back with `--step=1` and re-applied on
  local MariaDB (420 tests / 13396 assertions across 73 classes locally; pass 71 CI run
  `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including
  MariaDB 10.11). Pass 72 (additional custom-report library circulation, staff attendance
  and staff leave sources) makes no schema, migration, model, factory or permission/role
  change (still 36 migrations = 33 application + 3 framework, 99 tables, 84 models, 38
  factories, 89 permissions / 17 roles); new report types/filters read existing
  `library_loans`/`library_copies`/`library_titles`, `staff_attendance`/`staff` and
  `leave_records`/`staff` rows within the active school (421 tests / 13520 assertions
  across 73 classes locally; pass 72 CI run `52954576878` on commit `f6b9908` (code commit
  `88048bb`) passed all four jobs including MariaDB 10.11).
- Enumerations are stored as strings; allowed values are defined in model constants
  (e.g. `Payment::METHODS`, `AttendanceRecord::STATUSES`, `Exam::TYPES`).
- Money: `decimal(12,2)` (some analytics columns `decimal(8,2)`), currency `ETB`.
- JSON columns: `settings`, `sociodemographic`, `support_needs`, `config`, `payload`,
  `criteria_snapshot`, `features`, `coefficients`, `meta`, `pdf_exports.params`, quiz
  options/answers.
- Query-path composite indexes (pass 27, migration `2026_12_19_184145_add_query_path_indexes`):
  `student_enrollments (school_id, academic_year_id, status)`; `exams
  (school_id, academic_year_id, academic_term_id, published_at)` and `(school_id, status)`;
  `exam_marks (student_id, exam_id)`; `attendance_records (student_id,
  attendance_session_id)`; `invoices (school_id, academic_year_id, invoice_number)` and
  `(school_id, status)`; `payments (school_id, status, created_at)`; `audit_logs
  (action, id)`. On MariaDB the redundant single-column FK-leading indexes on
  `exam_marks.student_id` and `attendance_records.student_id` are dropped once the composite
  exists; `down()` re-creates a supporting FK index before dropping the composite.
- Framework tables: `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`,
  `job_batches`, `failed_jobs`, `notifications`, `personal_access_tokens` (Sanctum 4.5,
  migration `2026_12_16_165914`; columns `tokenable_type/id`, `name`, `token` unique
  SHA-256 hash, `abilities` JSON, `last_used_at`, `expires_at`).
- `notifications` is Laravel's framework table (UUID `id`, `type`, morphs `notifiable`,
  `data` JSON/text, nullable `read_at`, timestamps) and is used by the in-app inbox from
  pass 12: `App\Notifications\AbsenceRecordedNotification`,
  `AnnouncementPublishedNotification`, `PaymentVerifiedNotification` and
  `PaymentRejectedNotification` store `title`, `body`, `category`, `url`, `school_id` and
  optional dedupe identifiers in `data`; `read_at` drives the unread count/read actions.

## 2. Platform tables (`000001`)

### `users` (base migration `0001_01_01_000000` + `2026_12_17_194719`)
`name`, `username` (unique), `email` (unique nullable), `phone`, `password` (hashed),
`school_id` (nullable), `status`, `must_change_password`, `locale`, `last_login_at`,
`remember_token`; pass 16 adds `two_factor_secret` (text, encrypted),
`two_factor_recovery_codes` (text, encrypted JSON array of 8 bcrypt hashes),
`two_factor_confirmed_at` (timestamp nullable) and `two_factor_last_timestep`
(unsigned bigint nullable, TOTP replay guard). Secret and recovery-code columns are hidden
from model serialization.

### `schools` **SD**
`name`, `code` (unique, ≤40), `slug` (unique, ≤80), `registration_number`, `type`,
`description`, `logo_path`, `photo_path`, `banner_path`, `established_year`, `region`,
`zone`, `woreda`, `city`, `address`, `telephone`, `official_email`, `website`,
`principal_name`, `status` (indexed), `settings` (JSON).

Default `settings` written at provisioning: `currency=ETB`, `currency_position=before`,
`lms_access_fee=500`, `lms_billing_period=annual`,
`lms_fee_required_for_paid_courses=true`, `promotion_min_average=50`,
`promotion_min_attendance=75`, `attendance_absence_alert=true`,
`sms_campaigns_enabled=true`, `sms_campaign_max_recipients=2000`,
`sms_campaign_daily_limit=5000`, `student_number_format`, `student_number_seq=0`, `locale=en`.
`SmsCampaignLimits` also falls back to those campaign defaults when older school rows lack
the keys.

### `system_settings`
`key` (unique), `value` (text), `group`. Stores platform-level settings managed by the
pass 11 platform settings screen (`/platform/settings`): `platform_name`, `support_email`,
`support_phone` and `maintenance_notice`, read through `SystemSetting::get()/values()` and
written with `SystemSetting::put()`.

### `roles`
`name`, `slug` (unique), `scope` (`platform|school`), `description`, `is_system`.

### `permissions`
`name`, `slug` (unique), `group`.

### `permission_role`
`role_id`, `permission_id` (composite unique implicit via seed insert).

### `user_roles`
`user_id`, `role_id`, `school_id` (nullable), unique `(user_id, role_id, school_id)`.

### `audit_logs`
`school_id`, `user_id`, `action`, `model_type`, `model_id`, `description`,
`old_values` (JSON), `new_values` (JSON), `ip_address`; indexes `(model_type, model_id)` and
`(action, id)` (pass 27).
Entries are append-only from the application; `audit:prune` removes rows with
`created_at < cutoff` in 1,000-row chunks according to `config/audit.php`
(`retention_days`, default 365 via `AUDIT_RETENTION_DAYS`, minimum 30 unless `--force`) and
writes a `system.audit_pruned` row afterwards. Audit CSV export reads this table with the same
filters and tenant scope as the audit screen and writes an `audit.exported` row. No schema
change was needed for export or retention (pass 17). No schema change was needed for file
upload hardening (F-38, pass 18): upload metadata already lives on `students.photo_path`,
`schools.logo_path`, `lms_materials` and the LMS file columns. Browser security headers/CSP
(F-39, pass 19) also needed no schema change.

### `integrations`
`school_id`, `type` (`sms|payment`), `provider`, `is_enabled`, `mode`
(`test|sandbox|live`), `config` (encrypted JSON). Provider credential keys live in
`config` (`api_key`, `sender_id`, `endpoint`, `method`, `auth_header`, `auth_scheme`,
`message_id_path`, `merchant_id`, `short_code`, `webhook_secret`, `base_url`,
`initiate_path`, `verify_path`). Unique `(school_id, type, provider)` at application level;
`sandbox:configure` writes enabled sandbox rows with generated `webhook_secret` values.

### `notification_templates`
`school_id`, `slug`, `channel`, `name`, `subject`, `body`, `is_active`; unique
`(school_id, slug, channel)` enforced at application level.

### `email_logs`
`school_id`, `to_email`, `subject`, `status`, `error`. Written by `EmailNotifier` and
`SendEmailJob`; `status` is one of `queued`, `sending`, `sent`, `failed`, `unconfigured`
(`unconfigured` includes the readable transport reason in `error`). Queued through
`SendEmailJob` when a school-scoped `notification_templates` row with `channel = email` is
active.

### `announcements`
`school_id`, `title`, `body`, `audience`, `publish_at`, `expires_at`, `is_published`,
`created_by`.

## 3. Academic structure (`000002`)

### `academic_years`
`school_id`, `name`, `start_date`, `end_date`, `is_current`, `status`; unique
`(school_id, name)`.

### `academic_terms`
`school_id`, `academic_year_id`, `name`, `sequence`, `start_date`, `end_date`,
`is_current`; unique `(academic_year_id, sequence)`.

### `grade_levels`
`school_id`, `name`, `level`, `status`; unique `(school_id, level)`.

### `classrooms`
`school_id`, `name`, `capacity`, `location`; unique `(school_id, name)`.

### `teachers`
`school_id`, `user_id` (nullable, unique), `employee_no`, names, `gender`, `phone`, `email`,
`address`, `qualification`, `specialization`, `employment_date`, `status`, `photo_path`;
unique `(school_id, employee_no)`.

### `sections`
`school_id`, `grade_level_id`, `name`, `capacity`, `class_teacher_id`, `classroom_id`;
unique `(school_id, grade_level_id, name)`.

### `subjects`
`school_id`, `grade_level_id`, `name`, `code`, `category`, `description`, `credit`,
`max_marks`, `pass_marks`, `status`; unique `(school_id, code)`.

## 4. Students (`000003`)

### `students` **SD**
`school_id`, `user_id` (nullable, unique), `student_number` (unique), names, `gender`,
`date_of_birth`, `photo_path`, `nationality`, `national_id`, `language`, `region`, `zone`,
`woreda`, `city`, `address`, `sociodemographic` (JSON), `support_needs` (JSON),
`admission_date`, `status`, `created_by`; indexes `(school_id, last_name, first_name)` and
`(school_id, status)`.

### `guardians`
`user_id` (nullable, unique), `full_name`, `phone`, `alt_phone`, `email`, `address`,
`language`, `preferred_channel`, `phone_verified_at`.

### `student_guardians`
`student_id`, `guardian_id`, `relationship`, `is_primary`, `is_emergency`; unique
`(student_id, guardian_id)`.

### `student_enrollments`
`student_id`, `school_id`, `academic_year_id`, `grade_level_id`, `section_id`, `roll_number`,
`status` (`active|completed|transferred|withdrawn`), `enrolled_on`, `left_on`,
`admission_category`, `previous_school`, `previous_grade`, `transfer_note`; indexes
`(school_id, academic_year_id, grade_level_id, section_id)`, `(student_id, status)` and
`(school_id, academic_year_id, status)` (pass 27).

### `student_transfers`
`student_id`, `from_school_id`, `to_school_id`, `from_enrollment_id`, `transfer_date`,
`reason`, `created_by`.

### `promotion_records`
`school_id`, `student_id`, `academic_year_id`, `from_grade_level_id`,
`to_grade_level_id`, `decision` (`promote|repeat|graduate`), `average`, `attendance_rate`,
`criteria_snapshot` (JSON), `decided_by`, `decided_at`, `remarks`; unique
`(student_id, academic_year_id)`.

### `certificates`
`school_id`, `student_id`, `type`, `title`, `verification_number` (unique),
`academic_year_id`, `issued_by`, `issued_at`, `meta` (JSON).

## 5. Staff and assignments (`000004`)

### `staff`
`school_id`, `user_id` (nullable, unique), `employee_no`, names, `gender`, `date_of_birth`,
`phone`, `email`, `address`, `department`, `position`, `employment_type`, `employment_date`,
`salary`, `status`; unique `(school_id, employee_no)`.

### `staff_attendance`
`school_id`, `staff_id`, `date`, `status`, `remarks`; unique `(staff_id, date)`.

### `staff_attendance_locks` (migration `2026_12_16_184235`)
`school_id`, `date`, `locked_by` (nullable FK → users, null on delete), `locked_at`
(nullable timestamp); unique `(school_id, date)`. A lock blocks direct staff attendance
register saves for that date (HTTP 423) and is required before a correction request is
accepted. Created by `StaffController@lockAttendance` (requires `staff.attendance.lock` and
at least one marked staff row; audits `staff.attendance_locked`).

### `staff_attendance_corrections` (migration `2026_12_16_184235`)
`school_id`, `staff_attendance_id` (FK → `staff_attendance`, cascade delete), `old_status`,
`new_status` (status values `present|late|half_day|on_leave|absent`), `old_remarks`,
`new_remarks`, `reason` (text), `requested_by` (nullable FK → users, null on delete),
`reviewed_by` (nullable FK → users, null on delete), `review_remarks`, `status`
(`pending|approved|rejected`, default `pending`), `reviewed_at`; index
`(school_id, status)`. Written by `StaffController@requestAttendanceCorrection`
(`staff.attendance.correct`; only locked dates, no duplicate pending request, must change
status/remarks) and reviewed by `StaffController@reviewAttendanceCorrection`
(`staff.attendance.approve`; approval applies the new status/remarks to the
`staff_attendance` row in a transaction, rejection leaves it unchanged).

### `leave_records`
`school_id`, `staff_id`, `type`, `start_date`, `end_date`, `reason`, `status`, `approved_by`.

### `teacher_assignments`
`school_id`, `teacher_id`, `subject_id`, `grade_level_id`, `section_id`, `academic_year_id`;
unique `(teacher_id, subject_id, section_id, academic_year_id)`.

### `timetable_periods`
`school_id`, `name`, `day_of_week`, `start_time`, `end_time`, `is_break`.

### `timetable_sessions`
`school_id`, `academic_year_id`, `section_id`, `subject_id`, `teacher_id`, `classroom_id`,
`day_of_week`, `start_time`, `end_time`; indexes `(school_id, teacher_id, day_of_week)` and
`(school_id, section_id, day_of_week)`.

### `timetable_substitutions` (migration `2026_12_17_170423`)
`school_id`, `timetable_session_id`, `date`, `absent_teacher_id`,
`substitute_teacher_id` (nullable; null on delete), `status` (`pending|assigned`, default
`pending`), `reason` (nullable), `created_by` (nullable FK users, null on delete); unique
`(school_id, timetable_session_id, date)`; indexes `(school_id, date)` and
`(school_id, substitute_teacher_id, date)`. The absent teacher is the session's regular
teacher; substitute checks reject the absent teacher, inactive/cross-school teachers,
overlapping regular timetable sessions and other same-date substitutions.

## 6. Attendance and notifications (`000005`)

### `attendance_sessions`
`school_id`, `academic_year_id`, `academic_term_id`, `grade_level_id`, `section_id`,
`subject_id`, `teacher_id`, `date`, `session_label`, `status`, `submitted_by`,
`submitted_at`, `locked_by`, `locked_at`; index `(school_id, section_id, date)`.

### `attendance_records`
`attendance_session_id`, `school_id`, `student_id`, `status`
(`present|absent|late|excused`), `remarks`, `recorded_by`; unique
`(attendance_session_id, student_id)`; indexes `(school_id, student_id, status)` and
`(student_id, attendance_session_id)` (pass 27; the redundant single-column FK index on
`student_id` is dropped on MariaDB once the composite exists).

### `attendance_corrections`
`attendance_record_id`, `school_id`, `old_status`, `new_status`, `reason`, `requested_by`,
`reviewed_by`, `status` (`pending|approved|rejected`), `reviewed_at`.

### `notification_outbox`
`school_id`, `event_type`, `idempotency_key` (unique), `channel`, `recipient_name`,
`recipient_phone`, `body`, `template_slug`, morph `notifiable_type/notifiable_id`, `status`
(`queued|processing|submitted|accepted|sandbox_accepted|delivered|failed|cancelled|pending_configuration`),
`provider`, `provider_message_id`, `attempts`, `max_attempts`, `last_error`, `payload`
(JSON), `available_at`, `submitted_at`, `delivered_at`; indexes `(school_id, status)` and
`(status, available_at)`. `provider` can be `sandbox:{provider}` (≤40 chars).

### `sms_logs`
`notification_outbox_id`, `school_id`, `provider`, `direction` (`outbound|inbound`),
`phone`, `body`, `status`, `http_status`, `request_payload` (JSON), `response_body`,
`error`. Inbound callback rows use statuses `delivered`, `duplicate`, `ignored`,
`invalid_signature`, `unmatched`, `rejected`; `direction` defaults to `outbound`.

### `sms_campaigns` (migrations `2026_12_16_180000`, `2026_12_16_181638`)
`school_id`, `name` (≤150), `body`, `audience` (`parents|teachers|staff|students`, default
`parents`), `filters` (JSON), `status` (`draft|scheduled|queued|processing|dispatched|failed`,
default `draft`, indexed), `scheduled_at` (nullable timestamp, indexed; added by
`2026_12_16_181638`), `recipient_count` (unsigned int), `created_by` (nullable FK → users,
null on delete), `dispatched_at`, `failure_reason` (nullable text; added by
`2026_12_16_181638`); index `(school_id, status)`. Campaign recipient messages are stored in
`notification_outbox` with morph columns pointing at `SmsCampaign`
(`notifiable_type = App\Models\SmsCampaign`), `event_type = sms.campaign` and idempotency
key `campaign:{campaign_id}:{sha1(normalized_phone)}`; `payload` carries campaign id/name,
recipient type and filter context. `scheduled` campaigns have no outbox rows until queued
by the every-minute `sms:dispatch-scheduled` command (or early manual dispatch).

## 7. Examinations (`000006`)

### `grading_scales`
`school_id`, `name`, `is_default`.

### `grading_rules`
`grading_scale_id`, `min_score`, `max_score`, `grade`, `grade_point`, `remark`.
Provisioned default: A 90–100 (4.0), B 80–89.99 (3.0), C 70–79.99 (2.0), D 60–69.99 (1.0),
E 50–59.99 (0.5), F 0–49.99 (0).

### `exams`
`school_id`, `academic_year_id`, `academic_term_id`, `grade_level_id`, `section_id`,
`subject_id`, `title`, `type`, `exam_date`, `max_marks`, `pass_marks`, `weight`,
`duration_minutes`, `instructions`, `status` (`draft|submitted|approved|published|locked`),
`created_by`, `submitted_by`, `submitted_at`, `approved_by`, `approved_at`, `published_at`,
`locked_at`; indexes `(school_id, academic_year_id, section_id)`,
`(school_id, academic_year_id, academic_term_id, published_at)` and `(school_id, status)`
(pass 27). Pass 53 adds nullable paper metadata `paper_path`, `paper_original_name`,
`paper_mime_type` (150), `paper_size_bytes`, `paper_uploaded_by` (FK `users`, null on delete)
and `paper_uploaded_at`.

### `exam_marks`
`exam_id`, `school_id`, `student_id`, `marks_obtained` (nullable when absent), `is_absent`,
`remarks`, `entered_by`, `updated_by`; unique `(exam_id, student_id)`; index
`(student_id, exam_id)` (pass 27; the redundant single-column FK index on `student_id` is
dropped on MariaDB once the composite exists).

### `exam_questions`
`exam_id`, `school_id`, `question_no`, `question_type`, `question_text`, `marks`,
`correct_answer`, `topic`, `difficulty_level`; unique `(exam_id, question_no)`.

### `question_options`
`exam_question_id`, `label`, `option_text`, `is_correct`.

### `student_responses`
`exam_question_id`, `exam_id`, `student_id`, `selected_option_id`, `response_text`,
`is_correct`, `marks_awarded`; unique `(exam_question_id, student_id)`.

### `result_approvals`
`school_id`, `exam_id`, `user_id`, `action` (`submitted|approved|published|locked`),
`remarks`.

### `exam_invigilations` (migration `2026_12_17_170424`)
`school_id`, `exam_id`, `teacher_id`, `role` (`lead_invigilator|invigilator|reliever`,
default `invigilator`), `classroom_id` (nullable FK classrooms, null on delete), `notes`
(nullable), `created_by` (nullable FK users, null on delete); unique `(exam_id, teacher_id)`;
index `(school_id, teacher_id)`. Only one `lead_invigilator` per exam is allowed by the
application; same-date assignments on other exams are surfaced as non-blocking warnings.

## 8. LMS (`000007`)

### `lms_categories`
`school_id`, `parent_id`, `code`, `title`, `description`, `icon`, `position`, `status`.

### `courses`
`school_id`, `category_id`, `subject_id`, `grade_level_id`, `instructor_id`, `code`,
`title`, `description`, `objectives`, `prerequisites`, `thumbnail_path`, `price`, `currency`,
`is_free`, `optional_pricing_enabled` (boolean default false, pass 59), `course_type`,
`duration_hours`, `status`, `published_at`, `created_by`; pass 57 adds nullable
`submitted_by`, `approved_by` (users, null on delete), `submitted_at`, `approved_at`,
`publication_note`; unique `(school_id, code)`. Pass 59 `optional_pricing_enabled` (or
`course_type=public` with `price > 0`) makes a paid course use independent
`optional_course` invoices at the course price instead of the single LMS access fee; free
compulsory courses/materials remain accessible.

### `course_enrollments`
`school_id`, `course_id`, `student_id`, `status`, `enrolled_by`, `enrolled_at`,
`completed_at`; unique `(course_id, student_id)`.

### `course_modules`
`school_id`, `course_id`, `title`, `position`.

### `lessons`
`school_id`, `course_id`, `course_module_id`, `title`, `content`, `lesson_type`,
`video_url`, `file_path`, `position`, `duration_minutes`, `is_published`.

### `lesson_progress`
`school_id`, `lesson_id`, `student_id`, `is_completed`, `last_position_seconds`,
`completed_at`; unique `(lesson_id, student_id)`.

### `lms_materials`
`school_id`, `course_id`, `subject_id`, `grade_level_id`, `uploaded_by`, `title`,
`description`, `category`, `file_path`, `original_name`, `mime_type`, `size_bytes`,
`download_count`, `status`.

### `assignments`
`school_id`, `course_id`, `title`, `description`, `attachment_path`, `due_at`, `max_marks`,
`is_published`, `created_by`.

### `assignment_submissions`
`school_id`, `assignment_id`, `student_id`, `content`, `file_path`, `original_name`,
`submitted_at`, `status`, `marks_obtained`, `feedback`, `graded_by`, `graded_at`; unique
`(assignment_id, student_id)`.

### `quizzes`
`school_id`, `course_id`, `title`, `description`, `duration_minutes`, `pass_mark_percent`,
`attempts_allowed`, `is_published`, `available_from`, `available_until`, `created_by`.

### `quiz_questions`
`quiz_id`, `question_type`, `question_text`, `options` (JSON), `correct_answer` (JSON),
`marks`, `position`.

### `quiz_attempts`
`school_id`, `quiz_id`, `student_id`, `started_at`, `submitted_at`, `status`, `score`,
`max_score`.

### `quiz_answers`
`quiz_attempt_id`, `quiz_question_id`, `answer` (JSON), `is_correct`, `marks_awarded`,
`feedback`; unique `(quiz_attempt_id, quiz_question_id)`.

### `course_certificates`
`school_id`, `student_id`, `course_id`, `certificate_number` (unique),
`verification_code` (unique), `issued_at`.

### `lms_packages` (migration `2026_12_24_040600`)
`school_id`, `course_id`, `lesson_id` (unique, cascade deletes), `package_type`
(`scorm|h5p`), `original_name`, `file_path` (private archive), `extract_path` (private
extracted directory), `entry_point`, `manifest_version` (nullable), `metadata` (JSON: H5P
library order/styles/scripts/main version or SCORM metadata), `size_bytes`, `uploaded_by`
(nullable FK users, null on delete), `created_at`, `updated_at`; index `(school_id,
package_type)`. One package per lesson; replacing/deleting removes the old archive and
extracted files. Runtime asset URLs use short-lived HMAC tokens issued per package/school/
user and revalidate current access; package content is never public.

### `lms_package_attempts` (migration `2026_12_24_040600`)
`school_id`, `lms_package_id`, `student_id`, `completion_status` (default `not_attempted`;
`not_attempted|incomplete|completed`), `success_status` (nullable; `passed|failed|unknown`),
`score_raw`, `score_min`, `score_max` (nullable decimals), `lesson_location` (nullable),
`suspend_data` (nullable text), `session_time` (nullable), `attempt_count` (default 0),
`started_at`, `last_committed_at`, `completed_at` (nullable); unique `(lms_package_id,
student_id)`, index `(school_id, student_id)`. Progress is written only from actual runtime
payloads and updates the linked `LessonProgress` only when the attempt is completed.

### `discussions`
`school_id`, `course_id`, `user_id`, `parent_id`, `title`, `body`, `is_announcement`,
`status`.

### `message_threads`
`school_id`, `subject`, `created_by`, `last_message_at`.

### `message_participants`
`message_thread_id`, `user_id`; unique `(message_thread_id, user_id)`.

### `messages`
`message_thread_id`, `sender_id`, `body`, `read_at`.

### `library_titles` (migration `2026_12_17_183308`; `max_renews` added in `2026_12_21_015542`; `replacement_fee`/`accrue_fines_daily` added in `2026_12_21_180700`)
`school_id`, `title`, `author` (nullable), `publisher` (nullable), `isbn` (≤40, nullable),
`category` (≤80, nullable), `description` (nullable text), `loan_days` (unsigned smallint,
default 14), `max_renews` (unsigned smallint, default 2, validated 0-10), `fine_per_day`
(`decimal(10,2)`, default 5), `replacement_fee` (`decimal(10,2)`, default 0, validated
0-100000), `accrue_fines_daily` (boolean, default false); indexes `(school_id, title)` and
`(school_id, category)`. A title cannot be deleted while it has copies.

### `library_copies` (migration `2026_12_17_183308`)
`school_id`, `library_title_id` (FK → `library_titles`, cascade delete), `barcode` (≤60),
`status` (`available|on_loan|lost|damaged|withdrawn`, default `available`),
`shelf_location` (≤80, nullable). Unique `(school_id, barcode)`; indexes
`(school_id, library_title_id, status)` and `(school_id, status)`. Barcodes are stored
uppercase; labels encode the barcode as Code 128B and a QR payload `IEMS:CP:{copyId}`.
Staff may set `available|lost|damaged|withdrawn`; `on_loan` is circulation-managed.

### `library_loans` (migration `2026_12_17_183308`; renewal/lost columns added in `2026_12_21_015542`; `accrued_fine_days` added in `2026_12_21_180700`)
`school_id`, `library_copy_id` (FK → `library_copies`, restrict delete), `student_id`
(FK → `students`, cascade delete), `issued_by` (nullable FK → users, null on delete),
`returned_by` (nullable FK → users, null on delete), `lost_by` (nullable FK → users, null on
delete), `borrowed_at`, `due_date`, `returned_at` (nullable), `lost_at` (nullable),
`last_renewed_at` (nullable), `renewal_count` (unsigned smallint, default 0),
`accrued_fine_days` (unsigned smallint, default 0), `status`
(`borrowed|returned|lost`, default `borrowed`), `fine_amount` (`decimal(10,2)`, default 0),
`fine_invoice_id` (nullable FK → `invoices`, null on delete), `notes` (≤500, nullable);
indexes `(school_id, status, due_date)`, `(school_id, student_id, status)` and
`(school_id, library_copy_id, status)`.

## 9. Finance and analytics (`000008`)

### `fee_types`
`school_id`, `name`, `code`, `category`, `is_active`. `FeeController::CATEGORIES` accepts
`admission`, `tuition`, `registration`, `examination`, `laboratory`, `library`, `transport`,
`boarding`, `uniform`, `lms` and `other`.

### `fee_structures`
`school_id`, `fee_type_id`, `academic_year_id`, `grade_level_id`, `name`, `amount`,
`currency`, `billing_period`, `due_date`, `is_active`; pass 59 adds nullable
`effective_date` (structures dated in the future are skipped during invoice generation until
the date is reached).

### `invoices`
`school_id`, `student_id`, `academic_year_id`, `fee_structure_id`, pass 59 `course_id`
(nullable FK → `courses`, null on delete), `category` (`school_fees|lms|library_fine|
optional_course|other`), pass 59 `fee_category` (nullable string 40, e.g. `lms_access`,
`optional_course`, or a school-fee category), pass 59 `billing_period` (nullable string 30),
`invoice_number` (unique), `description`, `amount`, pass 59 `discount_amount` and
`scholarship_amount` (`decimal(12,2)` default 0), `amount_paid`, `balance`, `currency`,
`due_date`, `period_start`, `period_end`, `status` (`unpaid|partial|paid|cancelled`),
`issued_by`; indexes `(school_id, student_id, status)`, `(school_id, academic_year_id,
invoice_number)`, `(school_id, status)` (pass 27) and pass 59
`invoices_student_category_course_index` on `(school_id, student_id, category, course_id)`.

### `fee_exemptions` (pass 59, migration `2026_12_25_070000`)
`school_id` (FK → `schools`, cascade delete), `student_id` (FK → `students`, cascade delete),
`academic_year_id` (nullable FK, null on delete), `fee_category` (string 40, default
`lms_access`; `lms_access|optional_course|school_fees|all`), `reason`, `valid_from`/`valid_to`
(nullable dates), `is_active` (boolean default true), `approved_by` (nullable FK → `users`,
null on delete), timestamps; index `fee_exemptions_lookup_index` on `(school_id, student_id,
fee_category, is_active)`. Exemptions are tenant-scoped, managed through
`finance.exemptions.*` under existing `finance.manage`, audited on create/toggle/delete and
never rewrite existing invoices.

### `payments`
`school_id`, `invoice_id`, `student_id`, `amount`, `method`, `provider_transaction_id`,
`reference`, `payer_phone`, `paid_at`, `status` (`pending|verified|rejected`),
`verified_by`, `verified_at`, `rejection_reason`, `notes`, `receipt_number` (unique
nullable), `submitted_by`.

`method` values: `manual`, `cash`, `bank_transfer`, `cbe`, `cbe_birr`, `telebirr`,
`ebirr_kafi`, `ebirr_coopay`, `other`.

Unique index `payments_school_method_reference_unique` on
`(school_id, method, provider_transaction_id)` (migration `2026_12_16_161124`); nullable
transaction IDs are not constrained. Index `(school_id, status, created_at)` (pass 27).

### `payment_webhooks`
`school_id` (nullable FK → schools, null on delete; added by migration
`2026_12_16_170000_extend_payment_webhooks_for_callbacks`, stored after `id`), `provider`
(≤40, e.g. `telebirr` or `sandbox:telebirr`), `provider_transaction_id` (≤120, nullable),
`payload` (raw text), `signature_valid` (nullable bool), `processed` (bool default false),
`error` (nullable text). Unique index `payment_webhooks_provider_transaction_unique` on
`(provider, provider_transaction_id)`. Written by `PaymentWebhookService` for every
callback: invalid signatures are stored with `signature_valid=false`; duplicate callbacks
are not inserted; quarantined callbacks keep `processed=false` with an `error` reason;
matched confirmations keep the payment pending and set `processed=true`.

### `refunds`
`school_id`, `payment_id`, `amount`, `reason`, `status`, `requested_by`, `approved_by`,
`approved_at`.

### `scholarships`
`school_id`, `student_id`, `fee_type_id`, `name`, `discount_percent`, `discount_amount`,
`academic_year_id`, `is_active`, `approved_by`.

### `finance_adjustments` (migration `2026_12_23_123141`)
`school_id` (FK → `schools`, cascade delete), `student_id` (FK → `students`, cascade
delete), `academic_year_id`/`fee_type_id`/`invoice_id`/`refund_id`/`scholarship_id`
(nullable FKs, null on delete; unique `refund_id` and unique `scholarship_id` enforce one
adjustment per approved refund/active scholarship), `reference_number` (unique, `ADJ-`
prefix), `source` (`manual|refund|scholarship`, default `manual`), `direction`
(`credit|debit`, default `credit`), `amount` (`decimal(12,2)`), `currency` (default
`ETB`), `reason`, `recorded_by` (nullable FK → `users`, null on delete), `recorded_at`
(nullable timestamp), `created_at`/`updated_at`; indexes `(school_id, student_id)` and
`(school_id, source)`. Records are explicit ledger entries only: refund/scholarship sources
derive student/year/fee-type/invoice fields and force `credit` with caps, manual entries
require a same-school student, direction, positive amount ≤ 100,000,000 and reason; no
payment, receipt, refund, scholarship or invoice row is automatically mutated.

### `predictive_models`
`school_id`, `name`, `version`, `target`, `features` (JSON), `sample_size`, `train_size`,
`test_size`, `r_squared`, `mae`, `rmse`, `coefficients` (JSON), `intercept`, `notes`,
`trained_by`, `trained_at`; pass 61 (migration `2026_12_26_042711`) adds `level`
(`student|subject|course|section|grade|school|multi_school`, default `student`), `model_type`
(default `multiple_linear_regression`), `target_label` (nullable), `training_period_start`,
`training_period_end`, `testing_period_start`, `testing_period_end` (nullable dates),
`validation_method` (nullable string 80), `metrics`, `correlations`, `descriptive_statistics`,
`simple_regressions`, `trend` and `metadata` (JSON), `outcome_threshold` (`decimal(6,2)`
nullable), `limitations` (nullable text) and `prediction_date` (nullable timestamp).

### `predictions`
`predictive_model_id`, `school_id`, `student_id`, `subject_id`, `predicted_value`,
`actual_value`, `split` (`training|testing`), `features` (JSON); pass 61 adds `entity_type`
(string 30 default `student`; `student|subject|course|section|grade|school|multi_school`),
`entity_id` (nullable unsigned big integer, backfilled from `student_id`), `entity_label`
(string 150 nullable), nullable unsigned big integers `grade_level_id`, `section_id`,
`course_id`, `academic_year_id`, `academic_term_id`, `target_period` (string 80 nullable),
`is_estimated` (boolean default true), `confidence_lower`, `confidence_upper`, `residual`
(`decimal(8,2)` nullable), `classification_label` (string 30 nullable),
`classification_probability` (`decimal(6,4)` nullable), `prediction_date` (nullable
timestamp), composite indexes `predictions_model_split_idx`
`(predictive_model_id, split)` and `predictions_school_entity_idx`
`(school_id, entity_type)`.

### `educational_indicators`
`school_id`, `code`, `name`, `definition`, `numerator_label`, `denominator_label`, `value`,
`unit`, `period`, `data_source`, `data_quality`; pass 62 adds `calculation_method`
(nullable string 200), `responsible_unit` (nullable string 120), `performance_threshold`
(nullable `decimal(10,2)`) and `threshold_direction` (string 10 default `at_least`;
`at_least|at_most`).

### `indicator_definitions` (pass 62, migration `2026_12_26_114425`)
`school_id` (FK → `schools`, cascade delete), `code`, `name`, `category`, `metric_key`,
`definition`, `numerator_label`, `denominator_label`, `calculation_method`, `data_source`,
`reporting_period`, `responsible_unit`, `performance_threshold` (`decimal(10,2)` nullable),
`threshold_direction` (default `at_least`), `unit`, `data_quality`, `is_active` (boolean
default true), `display_order` (default 0), `created_by`/`updated_by` (nullable FK → `users`,
null on delete), `created_at`/`updated_at`; unique `(school_id, code)` and index
`(school_id, is_active)`. The built-in 18-metric catalogue lives in
`IndicatorDefinition::METRICS`; school rows are overrides/custom definitions merged by
`effectiveForSchool($schoolId)`, definitions map to fixed computed `metric_key`s (no
arbitrary formula execution), and restoring defaults deletes school rows.

### `attendance_sessions` (pass 63 adds `revision`)
Pass 63 adds `revision` (unsigned integer default 1, placed after `status`) for optimistic
concurrency. Web `attendance.store`, register lock, approved correction review and each
applied sync increment it; sync requests carry `base_revision`/`base_session_id` and receive
HTTP 409 `session_changed` when stale.

### `attendance_sync_submissions` (pass 63, migration `2026_12_26_124314`)
`school_id` (FK → `schools`, cascade delete), `user_id` (nullable FK → `users`, null on
delete), `idempotency_key` (string 100), `payload_hash` (string 64), `attendance_session_id`
(nullable FK → `attendance_sessions`, null on delete), `http_status` (unsigned smallint),
`result_status` (string 20; `applied|conflict`), `conflict_code` (nullable string 40;
`session_locked|session_changed|roster_changed|idempotency_conflict`), `response_payload`
(JSON nullable), `created_at`/`updated_at`; unique `(school_id, idempotency_key)` and index
`(school_id, created_at)`. Applied and conflict submissions are retained so same-key/same-
user/same-payload replays return the prior response without mutation; 422 validation failures
are not persisted so a corrected request can reuse its key. Per-key and per-register cache
locks serialize concurrent syncs; absence alerts are queued after commit and pending alerts
are cancelled when absent is corrected to present.

## 10. Reporting (`2026_12_23_020656`, extended `2026_12_23_025535`, `2026_12_31_040356`)

### `report_definitions`
`school_id` (FK → `schools`, cascade delete), `name` (unique per school via
`(school_id, name)`), `type` (`students|attendance|finance|results|library|staff_attendance|staff_leave`;
pass 72 adds the library circulation, staff attendance and staff leave sources), `filters`
(JSON; allowed keys depend on `type`: `academic_year_id`, `grade_level_id`, `section_id`,
`student_status` defaulting to active, `attendance_status`, `date_from`/`date_to`,
`category`, `invoice_status`, `subject_id`, `exam_id`, `published`, plus pass 72
`library_title_id`, `loan_status` for library, `staff_id`, `staff_attendance_status` for
staff attendance, and `staff_id`, `leave_type`, `leave_status` for staff leave), `schedule`
(`none|daily|weekly|monthly`, default `none`), `snapshot_format` (string 10, default `csv`,
after `schedule`, pass 71; `csv|xlsx|pdf|html`), `last_run_at` (nullable), `last_status`
(nullable `generated|failed`), `last_row_count` (unsigned int, nullable), `last_error`
(nullable text), `delivery_email` (nullable string 190, pass 50), `delivery_offsite`
(boolean default false, pass 50), `last_delivery_at` (nullable timestamp, pass 50),
`last_delivery_status` (nullable string 20, pass 50; `sent|queued|uploaded|accepted|partial|failed`),
`last_delivery_error` (nullable string 500, pass 50), `created_by`/`updated_by` (nullable
FK → `users`, null on delete); index `(school_id, schedule)`. Snapshots are written on
the local disk under `reports/{schoolId}/definition-{id}.{ext}` where `{ext}` matches
`snapshot_format` (`csv` default, `xlsx`, `pdf`, `html`; pass 71; not a database column;
manual snapshots stay local only); when a definition opts in, `reports:run-scheduled`
delivers the snapshot by email attachment and/or uploads it to `REPORT_OFFSITE_DISK` under
`{REPORT_OFFSITE_PATH}/{school_id}/definition-{id}/{filename}` with a `.sha256` sidecar and
records honest delivery state/audits. Legacy/unknown stored values fall back to `csv`.

### `pdf_exports` (pass 68, migration `2026_12_27_102855`)
`school_id` (FK → `schools`, cascade delete), `user_id` (nullable FK → `users`, null on
delete), `student_id` (nullable FK → `students`, null on delete), `type` (string 30;
`report_card|transcript`), `params` (JSON nullable; school-scoped `academic_year_id`/
`academic_term_id` filters), `status` (string 20 default `queued`;
`queued|processing|completed|failed`), `filename` (safe download name,
`report-card-{student_number}.pdf` / `transcript-{student_number}.pdf` or fallback
`student-{id}.pdf`), `path` (nullable private disk path
`pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`), `error` (nullable text, capped at 500 chars),
`expires_at` (nullable timestamp, 24 hours after completion or failure), `completed_at`
(nullable timestamp), `created_at`/`updated_at`; composite indexes `(school_id, user_id,
student_id)` and `(status, expires_at)`. Queued report-card/transcript PDFs are generated by
`GeneratePdfExportJob` on private `local` storage; downloads are owner-only, tenant-scoped,
completed/unexpired/existing files (`GET /pdf-exports/{pdfExport}/download`), and
`pdf-exports:prune` (daily 02:40, `--dry-run`) removes expired records/files and stale
unfinished records older than 24 hours. Failure cleanup sets `status=failed`, `path=null`
and audits `pdf_export.failed`; queue/completion audits are `pdf_export.queued`/
`pdf_export.completed`. No other table, permission, role or API v1 contract changed.

## 11. Integrity rules enforced by the application

| Rule | Enforcement |
| --- | --- |
| One active academic year per school | Set through academic UI; not a DB constraint |
| One active enrolment per student per year | Unique `(student_id, academic_year_id)` on promotions; admission logic checks |
| Idempotent absence alerts | `notification_outbox.idempotency_key` unique |
| Invoice balances only from verified payments | `Invoice::recalculate()` |
| Exam marks after publication immutable | Controller guards + `locked_at` |
| Student number permanence | `StudentNumberGenerator` locked sequence + unique column |
| Cross-school access | Global scope + `ensureTenant()` + route binding |
| Duplicate provider payment reference | Unique `(school_id, method, provider_transaction_id)` index + `UniquePaymentReference` validation |
| Duplicate payment webhook callback | Unique `(provider, provider_transaction_id)` index on `payment_webhooks` + pre-check in `PaymentWebhookService` |
| Payment verified only by finance | `FinanceService::verifyPayment()` requires `finance.verify`; callbacks/reconciliation never change payment status |
| SMS delivery only from signed receipt | `SmsWebhookService` requires valid HMAC and transitions only `accepted`/`sandbox_accepted → delivered` |
| Campaign recipient idempotency | `notification_outbox.idempotency_key` unique (`campaign:{id}:{sha1(phone)}`) + `SmsCampaignService` status guard on draft/processed campaigns |
| Campaign status honesty | `SmsCampaignService::process()` marks `dispatched` only when at least one message is `accepted`/`sandbox_accepted`; no provider or all failures end `failed` with `failure_reason`; `delivered` still requires a signed callback |
| Campaign scheduling and per-school limits | `SmsCampaignLimits` enforces `sms_campaigns_enabled`, `sms_campaign_max_recipients` and UTC daily `sms_campaign_daily_limit` (counting `sms.campaign` outbox rows) at queue time; `sms:dispatch-scheduled` defers temporary blockers (`disabled`/`daily_limit`) and fails permanent ones with audit |
| Staff attendance lock integrity | `staff_attendance_locks` unique `(school_id, date)`; `StaffController@storeAttendance` aborts 423 on a locked date; approved leave auto-marking skips locked dates; corrections are accepted only for locked dates and pending duplicates are rejected |
| Staff attendance corrections | Approval applies status/remarks to the record in a DB transaction; reviewed corrections cannot be re-reviewed (422); cross-school review is tenant-scoped (404); no-op requests are rejected (422) |
| Timetable substitution uniqueness and conflicts | Unique `(school_id, timetable_session_id, date)`; `TimetableSubstitutionController` requires a teacher on the session, a date inside the academic year matching the session weekday, and a same-school active substitute other than the absent teacher with no overlapping regular session or same-date substitution |
| Exam invigilation roster rules | Unique `(exam_id, teacher_id)`; application enforces active same-school teachers, same-school classrooms, one `lead_invigilator` per exam, and tenant/wrong-exam 404s on removal |
| Library barcode uniqueness and deletion guards | Unique `(school_id, barcode)`; application blocks deleting copies that have loan history and titles that have copies; cross-school mutations return 404 |
| Library circulation integrity | `LibraryService` locks the copy transactionally, requires an `available` copy and active same-school student, and rejects a second active loan of the same title for the same student |
| Library renewal rule | `LibraryService::renewLoan()` locks the loan transactionally, requires `status=borrowed`, not overdue, and `renewal_count < library_titles.max_renews`; extends `due_date` from the current due date by `loan_days`, increments `renewal_count` and sets `last_renewed_at`; returned/lost/overdue loans and exhausted limits are rejected |
| Library copy status lifecycle | Staff-set statuses are `available|lost|damaged|withdrawn`; `on_loan` is circulation-managed and rejected from the status action. An on-loan copy cannot be marked damaged/withdrawn until returned; marking it lost closes the active loan as `lost` with `lost_at`/`lost_by`; lost copies can be restored to `available` when no active loan exists |
| Library fine honesty | Late returns and lost-copy closure assess `fine_per_day * days_late` (lost closure adds the title's optional `replacement_fee`) and reuse one unpaid/partial `library_fine` invoice per loan with `LIB-` prefix, recalculated only from verified payments; no payment is auto-verified and resolving the loan does not settle the fine |
| Library daily fine accrual | `LibraryService::accrueOverdueFines()` (command `library:accrue-fines --school= --dry-run`, daily 02:00) selects active borrowed overdue loans for titles with `accrue_fines_daily=true`, processes only when `daysOverdue > accrued_fine_days`, updates the linked invoice/loan fine in a locked transaction (dry-run writes nothing), preserves verified payments via `Invoice::recalculate()`, audits `library.fine_accrued`, and returns loan skip/details without changing payment status |
| Two-factor authentication integrity | `two_factor_secret`/`two_factor_recovery_codes` are encrypted and hidden; `two_factor_last_timestep` rejects TOTP replay; recovery-code hashes are consumed on use; profile regeneration requires the current password plus a valid TOTP/remaining recovery code (5 attempts/60 s per user+IP), replaces all 8 hashes while preserving the TOTP secret, and audits success/failure; privileged accounts cannot disable 2FA; API/web 2FA failures are throttled 5 attempts/60 s per user+IP; admin reset is tenant-scoped, refuses self-reset and platform-admin targets for non-platform admins, and is audited |
| Audit export and retention integrity | Exports require `audit.export`, reuse audit filters and tenant scope, neutralise leading spreadsheet formula characters in text cells, and write `audit.exported`; `audit:prune` refuses windows below the 30-day minimum unless `--force` is passed, deletes in 1,000-row chunks, and records `system.audit_pruned` with cutoff, retention days and deleted count |
| Queue health and failed-job integrity | `QueueHealthService` reads `jobs`/`failed_jobs` only when the configured drivers are `database`/`database-uuids` (other drivers show honest `n/a` warnings); failed-job retry requires a known non-`sync` connection and valid JSON payload, resets `attempts` to 0, clears an already-expired `retryUntil`, pushes the stored payload before deleting the failed row (failures leave the row intact), and neither retry nor forget claims delivery; actions require `platform.queue.manage` and audit `system.queue_job_retried`/`system.queue_job_forgotten`. Pass 43 adds read-only `oldest_reserved_at` and the scheduled `queue:health` command (stale pending, reserved beyond `retry_after`, failed-job and unmonitorable-driver warnings; logs codes only, never mutates queue rows) |
| Finance adjustment ledger integrity (pass 51) | Unique `reference_number` (`ADJ-`), unique `refund_id` and `scholarship_id` prevent duplicate source entries; `FinanceAdjustmentService` runs in transactions with row locks, requires same-school approved refunds (credit only, capped at refund amount, derives student/year/invoice) or active same-school scholarships (credit only, fixed-discount cap when set, derives student/year/fee type, optional same-student invoice), and requires manual entries to use a same-school student with explicit `credit|debit` direction, positive amount ≤ 100,000,000 and reason. Entries are explicit ledger records only and never mutate payments, receipts, refunds, scholarships or invoice balances/status; recording audits `finance.adjustment_recorded` |
| Exam paper and Aiken import integrity (pass 53) | Exam paper uploads accept only PDF/legacy DOC/DOCX via `exam_paper` content validation, replace/delete stored files after validation, require tenant/section authorisation, stream downloads with `nosniff`, and audit upload/delete. Aiken imports cap at 500 questions, require at least two options and one `ANSWER: X` per block, continue question numbering, and write nothing in one transaction when any structured per-question/line error exists |
| SCORM/H5P package and progress integrity (pass 53) | One package per lesson; package scanner allows only HTML/JS/SVG active assets while blocking PHP/server scripts, traversal, nested/encrypted archives, expansion limits and malware; SCORM requires a valid root `imsmanifest.xml` (no DOCTYPE/ENTITY, no SCORM 2004) with an existing launchable entry; H5P requires root `h5p.json` + `content/content.json`, valid transitive libraries and no dependency cycles. Runtime assets require a valid short-lived HMAC token bound to package/school/user and revalidate active user plus current course-manager/enrolment access; playback is a sandboxed iframe (`sandbox="allow-scripts"`). Progress validates source/statuses/score bounds and student enrolment, never fakes completion, marks the lesson complete only when completed, and audits install/delete/launch/progress |
| Course publication approval integrity (pass 57) | `Lms\CourseController` permits submission only from `draft`/`archived` to `pending` (clearing prior approval metadata/note), approval/rejection only from `pending` (rejection requires a note of max 1000 chars and returns `draft`), and unpublish only from `published` to `archived` while keeping existing `course_enrollments`; approval/rejection/unpublish require `lms.courses.publish`, tenant/cross-school checks return 404, and actions audit `lms.course_submitted_for_publication`, `lms.course_publication_approved`, `lms.course_publication_rejected` and `lms.course_unpublished` |
| Parent portal child-scoping (pass 58) | `Portal\ParentPortalController` reads only children linked through the guardian `students` pivot and enforces tenant ownership on every child route (403 for unrelated students, 404 for cross-school/unknown students or invalid report-card periods); `portal.parent.child_accessed` audits capture guardian, child and section; parent and student portal accounts remain separate; `ParentPortalService` scopes assignments, learning, library/e-library resources, announcements, guardian SMS history, payments, timetable and teacher lookups to the selected child's school/records |
| Billing separation, LMS fee policy and exemptions (pass 59) | `FinanceService::generateInvoices()` skips future-dated fee structures, separates LMS access fees (`category=lms`, `fee_category=lms_access`, `LMS-` numbers) from school fees, applies active same-school `fee_exemptions` (category `lms_access`/`optional_course`/`school_fees`/`all`, optional academic year/validity window), configured discount percentages and active scholarships, marks zero-payable invoices paid and never rewrites existing invoices; `LmsAccessService` gates paid access only on verified payments (pending/sandbox/manual submissions never unlock), enforces billing-period/effective/due/grace/validity/renewal/suspension/refund policy plus active student/school, published same-school grade-eligible course and active enrolment, and always keeps compulsory school-provided materials accessible without LMS payment; only payment-gated denials create invoices (`payment_required=false` decisions never invoice); optional/public paid courses (`courses.optional_pricing_enabled` or `course_type=public` with positive price) create independent `optional_course` invoices; portal/API invoice actions enforce same-school ownership and finance exemption management is tenant-scoped and audited |
| Messaging recipient rules (pass 57) | `MessageRecipientService` returns only active, same-school, non-self users connected by role/relationship: students -> assigned section/class teachers and enrolled-course instructors; teachers/instructors -> same-school staff plus authorized students/guardians; parents -> children's teachers plus oversight staff; `messages.oversight` roles retain school-wide recipients; `MessageController` rejects disallowed/inactive same-school recipients, ignores cross-school IDs, audits non-participant oversight thread views (`message.thread_oversight_viewed`) and forbids non-participant replies |
| Performance regression prediction integrity (pass 61) | `RegressionService` trains only from published examination marks with prior-only predictors, refuses insufficient or single-period data, uses temporal holdout when at least two target periods exist (deterministic student holdout otherwise), stores model metadata/training and testing periods/sample size/validation method/metrics/limitations, labels all predictions as advisory estimates with approximate intervals (±1.96 × test RMSE, not formal prediction intervals), distinguishes observed from estimated values, skips the support classifier honestly when training classes are insufficient, and platform predictions combine each school's latest independently trained model's stored school-level forecast without cross-school training; predictions never independently determine admission, promotion, retention, punishment or graduation |
| Comparative analysis integrity (pass 61) | `ComparativeAnalysisService` reports observed school/grade/section/subject/course/period indicators, excludes progression/promotion outcomes when a specific term is selected (views state this), verifies school-scoped academic structure IDs via `findOrFail` so cross-school query IDs return 404, returns 403 to school-scoped admins on platform comparison/predictions, and renders honest no-data states when periods or records are absent |
| Educational M&E and indicator definition integrity (pass 62) | `IndicatorDefinition` definitions map to fixed computed `metric_key`s and never execute arbitrary formulas; school overrides/custom definitions merge over the built-in 18-metric catalogue for the same school, inactive definitions are excluded, and restoring defaults only deletes school rows; definition CRUD is tenant-scoped (cross-school IDs return 404), validates metric keys/categories/units/directions/thresholds and audits `indicator_definition.created/updated/deleted/restored`; `MonitoringEvaluationService` computes observed indicators by school/year/term/grade/section/subject with honest unavailable reasons, threshold statuses (`meets`/`below`/`above`/`no_threshold`/`no_data`) and a school-defined threshold disclaimer, scopes retention/dropout to academic-year enrolment status (dropout = transferred + withdrawn proxy), excludes promotion/graduation when a term is selected, notes subject does not narrow enrolment indicators, computes teacher workload as active students per active teacher with matching assignments and school performance as the unweighted mean of available observed percentage rates; platform overview returns 403 to school-scoped admins |
| Demo seed analytics data integrity (pass 69) | Local-only `AbadirSecondarySchoolSeeder`/`AbokerSecondarySchoolSeeder` (production-guarded, idempotent, not in `DatabaseSeeder`) use shared `SeedsAnalyticsDemoData` to upsert an inactive `2025/2026` year with Terms 1-3 matching `2026/2027` names, historical active enrollments (`left_on=null` so `activeEnrollment` keeps resolving to the current year), published historical and current Term 1 exams/marks with deterministic pass/fail balance, historical and current attendance sessions/records, a historical published LMS course with progress/submissions/quiz attempts and `2025/2026` promotion records. Both schools remain tenant-scoped; re-running seeders keeps entity counts stable |
| Transcript roster export integrity (pass 69) | `GET /results/roster/export` requires `results.view` + `throttle:exports`, accepts only `format=xlsx|pdf` (default `xlsx`, unknown 404), validates school-scoped year/term IDs (foreign/invalid 404), and applies the same active-student filters as the Results index (`academic_year_id`, `academic_term_id`, `grade_level_id`, `section_id`, `q`) to all matching students. `ResultService::rosterRows()` counts only published results for readiness/marks, uses batch attendance rates and never crosses schools. XLSX files are single-sheet inline-string `ZipArchive` packages with bold/frozen header rows; PDF files use the landscape `results/pdf/roster` template with summary cards/readiness badges/empty state. No schema change |
| Custom report export format integrity (pass 70) | `GET /reports/custom/{definition}/export` requires `reports.export` + `throttle:exports` and accepts `format=csv|xlsx|pdf|html` (default/empty `csv`, unknown 404); tenant/cross-school guards still return 404 for foreign definitions. CSV streaming and CSV-only snapshots/scheduled delivery are unchanged; XLSX reuses the same formatted report columns/rows and `XlsxWriterService` single-sheet inline-string package with bold/frozen header; PDF and standalone HTML share `resources/views/reports/custom/pdf/export.blade.php` with school/report/filter/row-count metadata, semantic scoped headers, empty state, `@page` margins, page-break protection and repeating `thead`; HTML is returned as a self-contained attachment. No schema change and no stored export files |
| Queued PDF export integrity (pass 68) | `pdf_exports` rows carry `school_id` cascade plus nullable `user_id`/`student_id` nullOnDelete FKs; staff queueing validates `type` in `report_card|transcript` and school-scoped year/term filters (404 invalid/mismatched), parent queueing authorizes the linked child and always forces `report_card` (posted type ignored). `PdfExportService` renders to private `local` disk under `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, marks `completed` with `completed_at`/24-hour `expires_at` and audits `pdf_export.queued`/`completed`/`failed`; failures delete partial files, set `status=failed`/`path=null`, cap `error` at 500 chars and set a 24-hour expiry, and `GeneratePdfExportJob::failed()` marks unexpected failures/timeouts failed. Download requires the owning same-school user plus `completed`, a path, unexpired `expires_at` and an existing file (otherwise 404). `pdf-exports:prune {--dry-run}` removes expired records/files and stale >24 h unfinished rows, audits `system.pdf_exports_pruned` when records are removed and returns record/file counts |
| Offline attendance sync integrity (pass 63) | `attendance_sync_submissions` is unique on `(school_id, idempotency_key)`; `AttendanceSyncService` normalizes and SHA-256 hashes the canonical register payload (section/subject/date/label/base_revision/base_session_id + sorted statuses/remarks), serializes per key and per `(school, section, subject, date)` with cache locks, replays matching same-user/same-payload rows as HTTP 200 `status=replayed` without mutation, and returns HTTP 409 `idempotency_conflict` for key reuse with different payload/user, `session_locked` for locked sessions, `session_changed` for stale/missing base revision/session and `roster_changed` when the section roster no longer matches, preserving the server register and retaining conflict rows; 422 validation failures (including missing current academic year, ungraded section and foreign-school students) are not persisted. Applied syncs run in one transaction, increment `attendance_sessions.revision`, upsert records, cancel pending absence alerts when absent is corrected, queue alerts via `AttendanceAlertService::queueForSession()` after commit and audit `attendance.synced`; conflicts audit `attendance.sync_conflict`. Unprivileged teachers require a matching teacher profile and section/subject assignment; section-wide sync marking is inferred from `attendance.approve`, `attendance.lock` or `school.settings.manage`; tenant context is required (403/401) |
| Custom report definition, snapshot and delivery integrity | Unique `(school_id, name)` on `report_definitions`; type/filter validation uses school-scoped rules and drops keys not allowed for the type; cross-school definitions return 404; snapshots are local files under `reports/{schoolId}/definition-{id}.{ext}` (CSV default in pass 49/50; pass 71 configures `snapshot_format` `csv|xlsx|pdf|html` with `csv` fallback for legacy/unknown values), type/filter/format changes clear stale snapshots and delivery state, deleting removes snapshots, failures delete partial files and record `last_status=failed`/`last_error` with `report.snapshot_failed` audit, and `report.snapshot_generated` audits include `format`. Pass 50 delivery is opt-in per definition and requires `reports.export` to configure; manual snapshots stay local only; scheduled delivery emails the snapshot through the existing email pipeline (unconfigured `log` mailer is not accepted) and/or uploads to `REPORT_OFFSITE_DISK` with a `.sha256` sidecar (artifacts removed on failure), recording honest `sent|queued|uploaded|accepted|partial|failed` status and `report.delivery_completed`/`partial`/`failed` audits; pass 71 makes email attachment extension/MIME/body and off-site uploads format-aware (`SchoolNotificationMail`/`EmailManager`/`EmailNotifier`/`SendEmailJob` optional `attachmentMime` default `text/csv` propagated across retries); changing delivery settings clears prior delivery state without clearing a valid snapshot. Pass 72 adds school-scoped report sources/filters for library loans (`library_title_id`, `loan_status`, borrowed date range), staff attendance (`staff_id`, `staff_attendance_status`, date range) and staff leave (`staff_id`, `leave_type`, `leave_status`, overlapping date range); cross-school IDs fail validation (422), disallowed keys are dropped, and preview/export/snapshot/delivery queries join only same-school student/copy/title/staff/approver rows. No schema change |
| Teacher marital status and honorifics (pass 74) | `teachers.marital_status` is nullable `unmarried|married` (migration `2026_12_31_123023_add_marital_status_to_teachers_table.php`); `Teacher::titledName()` returns `Mr.` for male teachers, `Mrs.` for married female teachers and `Miss` for unmarried or unspecified female teachers, used by timetable grid/PDF exports and teacher listings |
| Exam mark correction audit trail (pass 75) | New `exam_mark_corrections` table (`school_id`, `exam_id`, `student_id`, `exam_mark_id`, old/new marks and absence flags, reason, `corrected_by`, timestamps; migration `2026_12_31_183131_create_exam_mark_corrections_table.php`) stores immutable old/new records for published/locked exam mark corrections; `ExamMarkCorrection` model/factory and `Exam::corrections()` relation expose history. `ExamController@correctMark()` requires `exams.correct`, an existing tenant/section-authorised mark, a 5-1000 character reason, a changed value and valid bounded mark/absence, then transactionally updates `exam_marks`, creates the correction row, appends a `corrected` `result_approvals` entry and audits `exam.mark_corrected` with old/new values; normal `storeMarks` remains blocked for published/locked exams |
| Student transfer and re-admission history (pass 76) | `student_transfers` gains nullable `destination_school` for external destinations (`to_school_id` remains nullable for IEMS schools) and records `student_id`, `from_school_id`, destination, `from_enrollment_id`, `transfer_date`, `reason` and `created_by`; new `student_readmissions` table stores `school_id`, `student_id`, `academic_year_id`, `grade_level_id`, `section_id`, `previous_status`, `readmitted_on`, `reason`, `created_by` and timestamps (migration `2026_12_31_184800_create_student_readmissions_and_extend_transfers.php`; 39 migrations, 101 tables). Transfer closes the active `student_enrollments` row (`status=transferred`, `left_on`) and sets `students.status=transferred`; recording a new enrolment for a transferred/archived student inserts a readmission row and restores `students.status=active`; `StudentTransfer`/`StudentReadmission` expose school/enrollment/year/grade/section/creator relations and `Student::transfers()`/`readmissions()` |
| Certificate reissue history (pass 77) | New `certificate_reissues` table (`school_id`, unique `certificate_id`, nullable `replacement_certificate_id`, `reason`, `reissued_by`, `reissued_at`, timestamps; migration `2026_12_31_190248_create_certificate_reissues_table.php`; 40 migrations = 37 application + 3 framework, 102 tables) links each reissued original certificate to its replacement certificate; unique `certificate_id` prevents duplicate reissues of the same certificate while replacement certificates can be reissued again. `CertificateReissue` exposes school/certificate/replacement/issuer relations; `Certificate::reissues()`, `originReissue()` and `issuedBy()` expose provenance and history. `CertificateService::reissue()` creates the replacement certificate with a new verification number and copied metadata in one transaction, writes the history row and audits `certificate.reissued`; original verification numbers remain valid with a reissue notice |
| Student registration numbers and authoritative roster (pass 78) | Migration `2027_01_01_094932_add_registration_number_to_students_table.php` adds nullable `students.registration_number` (`string(40)` after `student_number`) with unique `(school_id, registration_number)`; values are trimmed, blank normalized to `null`, per-school uniqueness includes soft-deleted students, blank display falls back to `student_number`, and roster queries read `student_enrollments` through `StudentRosterService` (current/latest-year default, historical and archived rows for non-active statuses) |
| Controlled duplicate detection and merge integrity (pass 79) | Migration `2027_01_01_175633_add_merge_tracking_to_students_and_create_student_merges_table.php` adds nullable indexed `students.merged_into_student_id` (self FK `nullOnDelete` outside SQLite) and `student_merges` (`school_id`, unique `source_student_id`, `target_student_id`, JSON snapshots/moved fields/record counts/conflicts, reason, `merged_by`, `merged_at`, timestamps and school/merged_at plus school/target indexes; 42 migrations = 39 application + 3 framework, 103 tables). `StudentMergeService::merge()` runs transactionally with locks, validates same-school active distinct source/target, moves 23 related record groups while preserving conflicting unique/same-year rows on the archived source, dedupes guardian links, moves or suspends portal accounts, fills blank profile fields, snapshots both records, stores one merge per source (`source_student_id` unique), soft-deletes the source with its merge pointer and audits `student.merged`; merged rows are excluded from roster/default/duplicate queries and `students.show` redirects merged sources to the surviving target |
