# Changelog

All notable changes to IEMS. Format loosely follows Keep a Changelog; versions are
project-internal. Dates are ISO (`YYYY-MM-DD`).

## [Unreleased] - feature pass 81 (2027-01-02)

### Added

- **Dedicated parent/guardian management (pass 81)**:
  - New `App\Services\GuardianManagementService` centralizes guardian contact normalization/validation (collecting `phone` and `alt_phone` errors together, blank `alt_phone` to null, preferred-channel validation), create/update with global phone uniqueness (creation refuses a duplicate phone and directs staff to the existing guardian directory, updates reset phone verification when the phone changes), student link/unlink with primary/emergency pivot handling, idempotent verify/unverify, and transactional idempotent parent-portal account provisioning. Audit events: `guardian.created`, `guardian.updated`, `guardian.phone_verified`, `guardian.phone_unverified`, `guardian.account_created`, `guardian.linked`, `guardian.unlinked`.
  - New `App\Http\Controllers\GuardianController` and 11 web routes under `guardians.*`: index/show (`guardians.index`, `guardians.show`) guarded by `guardians.view`; create/store/edit/update/verify/unverify/account/student-link/student-unlink (`guardians.create`, `guardians.store`, `guardians.edit`, `guardians.update`, `guardians.verify`, `guardians.unverify`, `guardians.account`, `guardians.students.store`, `guardians.students.destroy`) guarded by `guardians.manage`. Existing `students.guardians.*` routes/contracts are preserved unchanged.
  - Tenant visibility is scoped through `student_guardians` links to students in the active school (including soft-deleted/merged students for history); `guardians` remains globally shared with no `school_id`. Guardian directory search/filters/stats show local links only. New views `resources/views/guardians/{index,create,edit,show}.blade.php`; sidebar `Guardians` link under `guardians.view` and students index link to the guardian directory. Archived/merged student links are review-only (unlink disabled, portal account creation blocked unless a current active student link exists in the school).
  - New `GuardianManagementTest` **8 tests / 341 assertions** covers directory permissions/navigation, tenant scoping and shared guardians, search/filters/stats/archived links, create/update normalization/validation/audits, verify/unverify idempotence, portal account creation collision/idempotence/archived-only block, link/unlink rules/audits and archived/merged review-only profiles. `AccessibilityTest` (18/2286), `ResponsiveTablesTest` (4/328), `SecurityHeadersTest` (13/513) and `OnboardingAndEmptyStatesTest` (4/284) were updated for the new views/routes.

### Tests

- Full suite **467 tests / 15148 assertions** across 83 classes; 436 non-vendor routes (378 web + 55 API v1 + 2 callbacks + 1 CSP report), 42 migrations (39 application + 3 framework), 103 tables, 89 models, 43 factories, 170 Blade views, 83 controllers, 91 permissions, 17 roles and 10 schedules. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; no schema/model/factory/permission/role/API v1/OpenAPI/SDK/dependency/env/JS change. Pass 80 code commit `0b05409` / docs commit `76f2061` CI run `53227910767` on `76f2061` passed all four jobs including MariaDB 10.11; pass 81 code commit `64839d8` / docs commit `7be3a87` CI run `53233387260` on `7be3a87` passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 80 (2027-01-01)

### Added

- **Student Excel/XLSX import support (pass 80)**:
  - New `App\Services\XlsxReaderService` parses dependency-free XLSX workbooks using PHP `ZipArchive`, `DOMDocument` and `DOMXPath` (no PhpSpreadsheet/Composer dependency). It resolves the first worksheet through workbook relationships with a `sheet1.xml` fallback, reads shared strings, inline strings, formula cached string values and sparse cell references, caps worksheets at 10,000 rows/256 columns, rejects XML containing `DOCTYPE` and invalid shared-string indexes, and converts built-in/custom date number formats using the 1900 or 1904 date system.
  - `App\Services\StudentImportService` injects `XlsxReaderService`; `normalizeUploadContents()` converts `.xlsx` uploads to CSV rows and returns `source_format`, while CSV/TXT uploads keep BOM stripping. The existing wizard mapping, dry-run preview, row validation, error report, confirm import, guardian linking, enrollment creation and audit pipeline is reused unchanged; temporary upload state records `source_format`.
  - `App\Http\Controllers\StudentImportController` and the legacy `POST /students/import` handler in `StudentController` accept CSV/TXT/XLSX uploads, show Excel/CSV-specific upload messages and audit `Imported N student(s) from Excel|CSV` with `source_format`. `GET /students/import/template?format=xlsx` returns `students-import-template.xlsx` with the same headers/example and XLSX MIME via the existing `XlsxWriterService`; the default template remains CSV. `config/uploads.php` `student_csv` allows `csv`, `txt`, `xlsx` (4 MB unchanged); the wizard view accepts `.xlsx`, links both templates and uses format-neutral copy, and the students index button reads `Import CSV/Excel`.
  - New `XlsxStudentImportTest` **3 tests / 79 assertions** covers reader parsing (shared/inline/sparse/formula/date/custom sheet relationships), XLSX template download, the full wizard import flow (Excel date/number cells, mapping, preview, validation, confirm, guardian/enrollment/registration number, audit, state cleanup, 404s), the legacy route and malformed/missing-sheet/invalid-XML/empty/unsupported `.xls` rejection without writing records. `StudentImportWizardTest` updated copy assertions remains **5 tests / 113 assertions**.

### Tests

- Full suite **459 tests / 14723 assertions** across 82 classes; 425 non-vendor routes (367 web + 55 API v1 + 2 callbacks + 1 CSP report), 42 migrations (39 application + 3 framework), 103 tables, 89 models, 43 factories, 166 Blade views, 82 controllers, 91 permissions, 17 roles and 10 schedules unchanged. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; no route/schema/model/factory/permission/role/API v1/OpenAPI/SDK/dependency/env/JS change. Pass 79 code commit `d56a98b` / docs commit `5cb20c7` CI run `53184144071` on `5cb20c7` passed all four jobs including MariaDB 10.11; pass 80 code commit `0b05409` / docs commit `76f2061` CI run `53227910767` on `76f2061` passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 79 (2027-01-01)

### Added

- **Controlled duplicate student detection and record merging (pass 79)**:
  - New migration `2027_01_01_175633_add_merge_tracking_to_students_and_create_student_merges_table.php` adds nullable indexed `students.merged_into_student_id` (self FK `nullOnDelete` outside SQLite) and creates `student_merges` (`school_id`, unique `source_student_id`, `target_student_id`, JSON `source_snapshot`/`target_snapshot_before`/`moved_fields`/`record_counts`/`conflicts`, `reason` 500, `merged_by`, `merged_at`, timestamps, school/merged_at and school/target indexes; 42 migrations = 39 application + 3 framework, 103 tables), applied locally on MariaDB. New `StudentMerge` model with casts/relations; `Student` adds fillable `merged_into_student_id`, `mergedInto()`, `merges()`, `isMerged()` and cycle-safe `resolvedMergeTarget()`.
  - New `App\Services\StudentMergeService` detects same-school candidate duplicate pairs from active non-merged students using normalized first+last name + date of birth, national ID, registration number, shared guardian record and shared guardian phone signals; `sharedSignals()` lists matched signals, `preview()` returns move/conflict counts, guardian/portal plans and blank profile fields without mutating data, and transactional `merge()` locks both students, validates same-school active distinct records, fills blank target profile fields (including array-merged `sociodemographic`/`support_needs`), dedupes guardian links (preserving primary/emergency flags and filling blank relationships), moves a source portal account to the target or suspends the duplicate account when both have accounts, moves 23 related record groups (enrolments, attendance, exam marks/responses/corrections, promotion, certificates, LMS enrolments/progress/submissions/attempts/certificates, invoices, payments, exemptions, scholarships, adjustments, library loans, transfers, re-admissions, PDF exports, predictions) while preserving conflicting unique/same-year rows on the archived source, snapshots both records, stores `student_merges`, soft-deletes the source with its merge pointer and audits `student.merged`.
  - New `StudentMergeController` routes `GET /students/duplicates` (`students.duplicates`), `GET /students/duplicates/preview` (`students.merge.preview`) and `POST /students/merge` (`students.merge`) before `/students/{student}`, guarded by `students.view` + new `students.merge` permission (91 permissions, 17 roles unchanged; granted to `registrar` plus wildcard admins, seeder re-run on local MariaDB). New views `students/duplicates.blade.php` and `students/merge-preview.blade.php`; students index adds duplicate-review link; `students.show` uses `withTrashed()` and redirects merged sources to the surviving master profile, target profiles show merge history, and archived profiles are review-only with mutating forms hidden. Merged records are excluded from roster/default/duplicate queries (`StudentRosterService`, `StudentAdmissionService`).
  - New `StudentDuplicateMergeTest` **4 tests / 124 assertions** covers identity signals/in-file-style candidate detection, permissions/tenant/focus filtering/preview/archived read-only UI; full controlled merge record transfer, conflict preservation, profile fill, guardian/portal handling, snapshots/audit/target history/merged redirect/roster exclusion; duplicate portal suspension; and endpoint validation/confirmation/self/cross-school/archived guards.

### Tests

- Full suite **456 tests / 14644 assertions** across 81 classes; 425 non-vendor routes (367 web + 55 API v1 + 2 callbacks + 1 CSP report), 42 migrations (39 application + 3 framework), 103 tables, 89 models, 43 factories, 166 Blade views, 82 controllers, 91 permissions, 17 roles and 10 schedules. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; local MariaDB migration applied and `AccessControlSeeder` re-seeded; no API v1/OpenAPI/SDK/dependency/config/env/JS change. Pass 78 CI run `53175980168` on `023165f` passed all four jobs including MariaDB 10.11; pass 79 code commit `d56a98b` / docs commit `5cb20c7` CI run `53184144071` on `5cb20c7` passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 78 (2027-01-01)

### Added

- **Student master register, authoritative roster generation and registration numbers (pass 78)**:
  - New migration `2027_01_01_094932_add_registration_number_to_students_table.php` adds nullable `registration_number` (`string(40)` after `student_number`) and a unique `(school_id, registration_number)` index to `students` (41 migrations = 38 application + 3 framework, 102 tables), applied locally on MariaDB. `Student` adds fillable `registration_number` and `displayRegistrationNumber()` falling back to `student_number`; admission, create/update validation (trimmed, blank normalized to `null`, per-school uniqueness including soft-deleted records), imports (header/example/aliases/dry-run and confirm duplicate checks including trashed rows), registration form/show/edit views, CSV export, student search and API resource/OpenAPI schema expose the registration number.
  - New `App\Services\StudentRosterService` is the authoritative school-scoped roster over `student_enrollments`: defaults to the current/latest academic year, filters by academic year, grade, section, subject (subject grade constraint when set), class teacher (section class teacher, with teacher honorifics), gender, enrollment status, student status/search and page, includes historical enrolments and archived soft-deleted students for non-active statuses (`withTrashed()`), preserves tenant scoping, returns student ID/photo/name/gender/grade/section/guardian phone/registration number/academic status, and provides `activeStudentsQuery()`/`studentIds()` for shared consumers.
  - New `StudentController@roster()` and `@rosterExport()` routes `GET /students/roster` (`students.roster`) and `GET /students/roster/export` (`students.roster.export`, `students.view` + `students.export` + `throttle:exports`, `format=csv|xlsx|pdf`) with printable roster page `students/roster.blade.php` (filters, print button, filter summary, photos/fallbacks, pagination, export links) and landscape A4 PDF template `students/pdf/roster.blade.php` (logo, filter summary, stats, all required columns, scoped headers, repeating table head); students index adds Master roster link and photo route resolves trashed historical students.
  - Roster integration: attendance `mark`/`store` and `AttendanceSyncService`, exam `show`/`storeMarks`/`submit`/`responses`/`storeResponses` and `ExamMarkImportService::buildRoster()`, and results/assessment/report-card filtered student queries (`ResultController@filteredStudentsQuery()`) now use the shared roster service. Attendance `mark()` returns an empty roster when no current academic year exists; `store()` requires a current year, rejects submissions with no active roster students, and skips non-roster student IDs.

### Tests

- New `StudentRosterTest` **9 tests / 373 assertions** covers default/current-year roster columns and export links, all filters including subject grade-less/class-teacher honorifics, historical soft-deleted students, service row fallbacks, search/tenant isolation, invalid/foreign filter 404s, role permissions, trashed photo access, CSV/XLSX/PDF/empty/filtered/historical exports, PDF template rendering, authoritative roster use by attendance/exams/results and attendance rejection/no-current-year behaviour. `StudentAdmissionTest` expanded to **7 tests / 72 assertions** (registration number admission/update/audit/uniqueness including trashed records, cross-school reuse, normalization, export/API/search/OpenAPI); `StudentImportWizardTest` expanded to **5 tests / 113 assertions** (template column, trimming, in-file/DB/trashed duplicate rejection and persisted values); `AccessibilityTest` expanded to **18 tests / 2221 assertions** (roster PDF template added).
- Full suite **452 tests / 14503 assertions** across 80 classes; 422 non-vendor routes (364 web + 55 API v1 + 2 callbacks + 1 CSP report), 41 migrations (38 application + 3 framework), 102 tables, 88 models, 43 factories, 164 Blade views, 81 controllers, 90 permissions, 17 roles and 10 schedules unchanged. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; local MariaDB migration applied; pass 77 docs CI run `53090757970` on `5ddea91` passed all four jobs including MariaDB 10.11; pass 78 code commit `c2e6ce2` / docs commit `023165f` CI run `53175980168` passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 77 (2026-12-31)

### Added

- **Admission/enrollment certificates, QR verification, reissue history and printable student ID cards (pass 77)**:
  - New migration `2026_12_31_190248_create_certificate_reissues_table.php` creates `certificate_reissues` (`school_id`, unique `certificate_id`, `replacement_certificate_id`, `reason`, `reissued_by`, `reissued_at`, timestamps; 40 migrations = 37 application + 3 framework, 102 tables); new `CertificateReissue` model/factory and `CertificateFactory`; `Certificate` adds `reissues()`, `originReissue()`, `issuedBy()`, `verificationPayload()` and `verificationQrSvg()` (pure-PHP `QrCode` SVG, falling back to the verification number if the absolute URL exceeds 62 bytes).
  - `CertificateController` adds `admission` (Admission Confirmation) and `enrollment` (Certificate of Enrollment) certificate types, snapshotting enrolment/academic year/grade/section/admission data into `meta`, requiring an active enrolment and defaulting the academic year from that enrolment when omitted. Certificate show/PDF templates render school logo, inline QR code, admission/enrollment/grade statements, enrolment snapshot fields and reissue notices; show page lists reissue history and offers a replacement form for authorised staff.
  - `CertificateService::reissue()` creates a replacement certificate with a new verification number in a transaction, copies metadata with reissue provenance, records the `certificate_reissues` link and audits `certificate.reissued`; each certificate can be reissued once while replacements can be reissued again, original certificates remain verifiable with a reissue notice and replacements show their origin. New route `POST /certificates/{certificate}/reissue` (`certificates.reissue`, `certificates.issue`). Public verification now shows reissued/replacement status and links.
  - New `StudentController@idCardPdf()` and route `GET /students/{student}/id-card/pdf` (`students.id-card.pdf`, `students.view`) render the designed student ID card PDF template (`students/pdf/id-card.blade.php`) with school header/logo, optional student photograph, student/academic details and validity footer; student ID card page adds a Download PDF action. No new permissions/roles/schedules.

### Tests

- New `CertificateLifecycleTest` **3 tests / 102 assertions** covers admission/enrollment snapshots, missing-enrolment validation, QR/logo show/PDF output, replacement issuance/new verification number/copied metadata/history/audit, duplicate/chain reissue rules, permission/reason/tenant validation and public verification of reissued/replacement certificates. New `StudentIdCardPdfTest` **1 test / 13 assertions** covers ID card rendering/PDF headers, permission guards and cross-school isolation; `SecurityHeadersTest`/`AccessibilityTest` include the new PDF template; `PromotionTest` stabilises next-year naming and `AcademicYearFactory` anchors the default academic year to the most recently started September session so date-dependent billing/LMS/transfer tests stay deterministic across calendar-year boundaries.
- Full suite **441 tests / 14002 assertions** across 79 classes; 420 non-vendor routes (362 web + 55 API v1 + 2 callbacks + 1 CSP report), 40 migrations (37 application + 3 framework), 102 tables, 88 models, 43 factories, 162 Blade views, 81 controllers, 90 permissions, 17 roles and 10 schedules unchanged. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; local MariaDB migration applied; pass 76 docs CI run `53021524453` on `75e42f4` passed all four jobs; pass 77 docs CI run `53090757970` on `5ddea91` passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 76 (2026-12-31)

### Added

- **Student registration form, transfer workflow and re-admission history (pass 76)**:
  - New migration `2026_12_31_184800_create_student_readmissions_and_extend_transfers.php` adds nullable `student_transfers.destination_school` and creates `student_readmissions` (`school_id`, `student_id`, `academic_year_id`, `grade_level_id`, `section_id`, `previous_status`, `readmitted_on`, `reason`, `created_by`, timestamps; 39 migrations = 36 application + 3 framework, 101 tables); new `StudentTransfer`/`StudentReadmission` models and factories, and `Student::transfers()`/`readmissions()` relations.
  - `StudentController@registrationForm()` adds printable `GET /students/{student}/registration-form` (`students.registration-form`, `students.view`) with school header, photo, personal identification, sociodemographic, guardian table, academic details, enrolment history and signature/stamp blocks; student show links to it.
  - `StudentController@transfer()` adds `POST /students/{student}/transfer` (`students.transfer`, `students.edit`) requiring active student/enrolment, valid past/today transfer date on/after enrolment, target IEMS school or destination school name, and reason; transactionally closes the active enrolment as transferred, sets student status transferred, suspends the portal account, records `student_transfers` history and audits `student.transferred`. Student show displays transfer/re-admission history and a transfer form for active students.
  - Existing enrolment recording now treats transferred/archived students as re-admissions: creates a `student_readmissions` row (optional `re_admission_reason`), restores active status and reactivates a suspended portal account, audits `student.readmitted`, and surfaces history in the student profile. No new permissions/roles/schedules.

### Tests

- New `StudentRegistrationAndTransferTest` **4 tests / 66 assertions** covers registration form rendering, tenant/permission guards, transfer history/account suspension, validation/role/cross-school guards, external destinations and re-admission restoration/history/audit.
- Full suite **437 tests / 13873 assertions** across 77 classes; 418 non-vendor routes (360 web + 55 API v1 + 2 callbacks + 1 CSP report), 39 migrations (36 application + 3 framework), 101 tables, 87 models, 41 factories, 161 Blade views, 81 controllers, 90 permissions, 17 roles and 10 schedules unchanged. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; local MariaDB migration applied; passes 73-75 docs CI run `53019640557` on `b8cbd0a` passed; pass 76 code commit `4ec8a04` pending CI/docs push.

## [Unreleased] - feature passes 73-75 (2026-12-31)

### Changed

- **Result ranking and report PDF completion (interim commit `b3b0e53`)**: `ResultService` adds competition ranking (`rankAverages()` ties 1,1,3, `ranksForStudents()`, `studentRank()`); results index/student views, roster exports and report-card/transcript PDFs show rank and `/100` averages, transcripts add overall totals/average/grade/rank, and report PDF downloads are fixed. `PdfExportTest`/`ResultRosterExportTest` add 2 tests / 129 assertions (423 tests / 13649 assertions after this commit).

### Added

- **Auto-populated promotion certificates with PDF output (pass 73)**:
  - `App\Services\CertificateService` adds promotion-certificate issuance/find-or-create from published results and an applied promotion decision to the next grade, uses published averages/ranks, stores a JSON `meta` snapshot without a migration, and raises validation errors when academic year, published results, or promotion decision is missing.
  - `CertificateController` adds `POST /certificates/promotion/{student}`, `POST /certificates/promotion/bulk` and `GET /certificates/{certificate}/pdf`, updates certificate index/show/PDF views and public verification details, and audits issuance.
  - `CertificatePromotionTest` 3/56 covers automatic population, duplicate reuse, missing-eligibility refusal, batch issuance, PDF output and permission/tenant guards.
- **Printable timetable PDFs with titled teacher names (pass 74)**:
  - New migration `2026_12_31_123023_add_marital_status_to_teachers_table.php` adds nullable `teachers.marital_status` (`unmarried|married`); `Teacher::titledName()` renders `Mr.` for male teachers, `Mrs.` for married female teachers and `Miss` for unmarried/unspecified female teachers (37 migrations = 34 application + 3 framework, 99 tables).
  - Shared `TimetableService::grid()` feeds landscape A4 printable PDF endpoints `GET /timetable/pdf` (`timetable.pdf`) for school staff and `GET /portal/parent/children/{student}/timetable/pdf` (`portal.parent.timetable.pdf`) for linked parents; template includes school header/contact, academic year, class/section, student-copy metadata, weekly day/time grid, footer and teacher-title legend.
  - `TimetablePdfTest` 3/32 covers grid data, titles, PDF content, parent linked-child access and permission/tenant guards.
- **Audited corrections for published and locked exam results (pass 75)**:
  - New migration `2026_12_31_183131_create_exam_mark_corrections_table.php` creates `exam_mark_corrections` (`school_id`, `exam_id`, `student_id`, `exam_mark_id`, old/new marks/absence, reason, `corrected_by`, timestamps; 38 migrations = 35 application + 3 framework, 100 tables); new `ExamMarkCorrection` model/factory and `Exam::corrections()` relation.
  - New route `POST /exams/{exam}/marks/correct` (`exams.marks.correct`) under new `exams.correct` permission granted to `principal`, `academic_director`, `exam_officer` and wildcard admins (90 permissions, 17 roles unchanged, not granted to teachers). `ExamController@correctMark()` allows published or locked results only, requires an existing mark, a 5-1000 character reason, valid bounded marks or absence, and a changed value; transactionally records old/new correction history, updates the mark, appends a `corrected` result-approval entry and writes an `exam.mark_corrected` audit log with old/new values.
  - Exam detail view adds a correction form for authorised staff and correction history table; locked-results copy points to audited corrections. `ExamMarkCorrectionTest` 4/53 covers audit history/results update, permission/role boundaries, validation/publication guards, locked absent/mark corrections and cross-school 404 denial.

### Tests

- Passes 73-75 add `CertificatePromotionTest` 3/56, `TimetablePdfTest` 3/32 and `ExamMarkCorrectionTest` 4/53.
- Full suite **433 tests / 13795 assertions** across 76 classes; 416 non-vendor routes (358 web + 55 API v1 + 2 callbacks + 1 CSP report), 38 migrations (35 application + 3 framework), 100 tables, 85 models, 39 factories, 160 Blade views, 81 controllers; 90 permissions, 17 roles and 10 schedules. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; pass 73 CI run `52963182963` on commit `6ff2202` and pass 74 CI run `53011050779` on commit `3eec405` passed all four jobs including MariaDB 10.11; pass 75 code commit `8769556` local pending CI/docs push.

## [Unreleased] - feature pass 72 (2026-12-31)

### Added

- **Additional custom-report data sources: library circulation, staff attendance and staff leave (pass 72)**:
  - `App\Models\ReportDefinition::TYPES` adds `library` (Library circulation), `staff_attendance` (Staff attendance) and `staff_leave` (Staff leave) beside the existing `students`, `attendance`, `finance` and `results` types; no schema migration is needed (`report_definitions.type` and `filters` already store the type and filter JSON).
  - `App\Services\ReportBuilderService` adds status/type constants (`LOAN_STATUSES`, `STAFF_ATTENDANCE_STATUSES`, `LEAVE_TYPES`, `LEAVE_STATUSES`, `DATE_RANGE_TYPES`), allowed filter keys for the new sources (`library`: `library_title_id`, `loan_status`, `date_from`, `date_to`; `staff_attendance`: `staff_id`, `staff_attendance_status`, `date_from`, `date_to`; `staff_leave`: `staff_id`, `leave_type`, `leave_status`, `date_from`, `date_to`), and generalises `filterRules()` so shared academic-year/grade/section and date-range validation is applied only to types that allow those keys. New school-scoped validation rules cover `library_titles`, `staff`, loan status, staff attendance status, leave type/status and `date_to >= date_from`; `normalizeFilters()` keeps new ID filters as integers; `filterOptions()` adds school-scoped `libraryTitles` and `staff` lists.
  - New report queries/columns/rows: library circulation loans join school-scoped student and copy/title (student number/name, title, barcode, borrowed/due/returned dates, status, fine, renewals, accrued fine days; filters by title, loan status and inclusive borrowed date range); staff attendance records join staff (date, employee number, name, department, position, status, remarks; filters by staff, attendance status and inclusive date range); staff leave records join staff and approver (employee number/name, department, leave type, start/end dates, inclusive days, status, reason, approved by; filters by staff, leave type, status and overlapping date range where `end_date >= date_from` and `start_date <= date_to`). `describeFilters()` adds human labels for the new filters, and all existing preview/CSV/XLSX/PDF/HTML/snapshot/scheduled-delivery paths work with the new sources.
  - `ReportDefinitionController` passes the new status/type option maps to the builder view; `resources/views/reports/custom/index.blade.php` moves the date-range inputs into a shared labelled row (applies to attendance, library, staff attendance and staff leave), adds library title/loan status and staff member/staff attendance status/leave type/leave status selectors with accessible labels, and updates the page subtitle/help text. No new routes, permissions, roles, schedules, migrations, dependencies, config/env keys, view files or API v1/OpenAPI/SDK operations; no JS/assets changed.

### Tests

- Extended `tests/Feature/CustomReportBuilderTest.php` to **7 tests / 488 assertions** (new Pass 72 test **1 test / 118 assertions**) covering new report type/filter options and school-scoped option lists, invalid status/type/cross-school filter rejection, library circulation filtering/columns/rows/HTML snapshot/invalidation/tenant isolation, staff attendance date range/staff/status filters and tenant scoping, staff leave type/status/overlap filters/days/approver display, and cross-school preview/export guards.
- Full suite **421 tests / 13520 assertions** across 73 classes; 410 non-vendor routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 36 migrations (33 application + 3 framework), 99 tables, 84 models, 38 factories, 158 Blade views, 81 controllers; 89 permissions, 17 roles and 10 schedules unchanged; no dependency/config/env/API v1/OpenAPI/SDK change and no JS/assets changed. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; pass 72 CI run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 71 (2026-12-31)

### Added

- **Configurable custom-report snapshot and scheduled-delivery formats (pass 71)**:
  - New migration `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds `report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`), applied, rolled back with `--step=1` and re-applied on local MariaDB (36 migrations = 33 application + 3 framework, 99 tables unchanged). `ReportDefinition` adds `SNAPSHOT_FORMATS` (`csv` => CSV, `xlsx` => Excel (XLSX), `pdf` => PDF, `html` => Standalone HTML), fillable `snapshot_format`, `snapshotFormat()` (lowercase/trim with `csv` fallback for legacy/unknown values) and `snapshotFormatLabel()`; `ReportDefinitionFactory` defaults `snapshot_format` to `csv`.
  - `App\Services\ReportBuilderService` adds `formatMeta(string $format)` returning content type and extension metadata for `csv|xlsx|pdf|html` (CSV default), reuses it for XLSX/HTML (and PDF/CSV snapshot) download headers/filenames, and makes `generateSnapshot()`, `snapshotPath()` and `downloadSnapshot()` format-aware. CSV snapshots preserve the existing `reports/{school_id}/definition-{id}.csv` path and `writeCsv()` streaming/failure handling; XLSX snapshots build a single-sheet workbook through a lazy `exportRows()` row-counting generator and `XlsxWriterService::build()`; PDF snapshots render the shared `reports/custom/pdf/export.blade.php` template via DomPDF A4 landscape; standalone HTML snapshots render the same template. Non-CSV snapshot write failures clean partial files; `report.snapshot_generated` audits include `format`. Snapshot downloads use the configured format's extension and MIME type, preserving the CSV default filename/content type.
  - `App\Http\Controllers\ReportDefinitionController` passes `snapshotFormats` to the builder, validates `snapshot_format` as nullable `Rule::in(SNAPSHOT_FORMATS)` and falls back to the definition's existing format (or `csv`) when the field is omitted/blank, preserving legacy payloads and CSV defaults. Store/update persist `snapshot_format` and include it in `report.definition_created`/`report.definition_updated` audits; changing type, filters **or snapshot format** clears the stale snapshot and delivery state (same audit flag and message), while delivery-only changes still reset delivery state. Snapshot success messages use the configured format label (CSV message unchanged).
  - `App\Services\ReportDeliveryService` makes scheduled email delivery format-aware: attachment name extension and MIME type come from `ReportBuilderService::formatMeta()`, the email body adds `Format: {label}` and `The {label} snapshot is attached...` (CSV text preserved for CSV), and off-site upload plus `.sha256` sidecar works for the generated snapshot file in any format. `SchoolNotificationMail` (optional `attachmentMime`, default `text/csv`), `EmailManager::send()`, `EmailNotifier::queueWithAttachment()`/`dispatchEmail()` and `SendEmailJob` (including retry propagation) accept the optional MIME type with backward-compatible defaults. `RunScheduledReportsCommand` description updated.
  - `resources/views/reports/custom/index.blade.php` adds the required `snapshot_format` select to the builder form (3-column type/schedule/format row), shows the snapshot format in definition status, confirmation prompts, footnotes and off-site copy; `preview.blade.php` shows a Snapshot format summary row and dynamic format labels in the snapshot card/confirm prompt. No new view files, routes, permissions, roles, schedules, dependencies, config/env keys or API v1/OpenAPI/SDK changes (still 55 operations), no JS/assets changed.

### Tests

- Extended `tests/Feature/CustomReportBuilderTest.php` to **6 tests / 370 assertions** (new Pass 71 test **1 test / 78 assertions**) covering unknown snapshot format rejection, CSV default when omitted, XLSX definition storage/selected form option/audit, XLSX snapshot path/content/`PK` download/MIME/filename and format audit, preview format label, format-change invalidation clearing the stale snapshot and delivery state with download 404, PDF and standalone HTML snapshot generation/download/audit, update audit `snapshot_format`/`snapshot_cleared`, omitted format preserving the current format, and name/schedule-only update preserving the snapshot.
- Extended `tests/Feature/ReportDeliveryTest.php` to **4 tests / 152 assertions** (new Pass 71 test **1 test / 19 assertions**) covering scheduled XLSX snapshot generation, email attachment name `.xlsx` and spreadsheetml MIME, format-aware email body, identical off-site XLSX upload plus `.sha256` sidecar and `report.delivery_completed` audit.
- Full suite **420 tests / 13396 assertions** across 73 classes; 410 non-vendor routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 99 tables, 84 models, 38 factories, 158 Blade views, 81 controllers; 89 permissions, 17 roles and 10 schedules unchanged; 36 migrations (33 application + 3 framework); no dependency/config/env/API v1/OpenAPI/SDK change and no JS/assets changed. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; migration apply/rollback/re-apply verified on local MariaDB; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 70 (2026-12-30)

### Added

- **Custom report-builder XLSX/PDF/HTML exports (pass 70)**:
  - `App\Services\ReportBuilderService` adds `EXPORT_FORMATS = ['csv', 'xlsx', 'pdf', 'html']`, injects `XlsxWriterService`, and makes `download()` format-aware (default/empty `format` stays CSV, unknown formats 404). CSV streaming is unchanged; XLSX exports reuse the same formatted report columns/rows through a lazy `exportRows()` generator and `XlsxWriterService::build()` (single-sheet inline strings, bold/frozen header) with attachment filename, XLSX MIME type and no-store cache headers. PDF and standalone HTML share the new print-friendly template `resources/views/reports/custom/pdf/export.blade.php` (`documentData()` supplies definition, school, columns, rows, filter descriptions, row count and generated time): PDF is rendered by DomPDF on A4 landscape, while HTML is returned as a self-contained `text/html; charset=UTF-8` attachment. The template includes semantic school/header metadata, filter and row-count metadata, scoped table headers, row headers, empty state, `@page` margins, page-break protection, repeating table headers and a data-protection footer note.
  - `App\Http\Controllers\ReportDefinitionController@export()` accepts the `format` query parameter, normalizes empty/whitespace input to `csv`, rejects unknown formats with 404 and passes the format to the service; the existing `reports.custom.export` route, `reports.export` permission and `throttle:exports` remain unchanged (no new route).
  - `resources/views/reports/custom/preview.blade.php` and `index.blade.php` keep their CSV export link and add accessible export button groups with Excel (XLSX), PDF and HTML dropdown options (with visually hidden labels) plus updated export descriptions/footer text. Snapshots and scheduled delivery remain CSV-only; no schema, model, factory, permission, role, schedule, config/env, dependency or API v1/OpenAPI/SDK change.
  - `tests/Feature/SecurityHeadersTest.php` excludes the new `reports/custom/pdf/` directory from the CSP inline-style view scan, consistent with other DomPDF templates.

### Tests

- Extended `tests/Feature/CustomReportBuilderTest.php` to **5 tests / 292 assertions** (new Pass 70 test **1 test / 64 assertions**) covering preview export format links and permission visibility, `reports.export`/cross-school 404 guards for every format, unknown format 404, XLSX ZIP/XML structure/header/filter/school isolation, PDF content type/filename/`%PDF-`, standalone HTML attachment markup/filters/tenant isolation, and empty PDF/HTML report states.
- Full suite **418 tests / 13298 assertions** across 73 classes; 410 non-vendor routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report) unchanged; 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38 factories, 158 Blade views, 81 controllers; 89 permissions, 17 roles and 10 schedules unchanged; no dependency/config/env/API v1/OpenAPI/SDK change (still 55 operations) and no JS/assets changed. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 69 (2026-12-27)

### Added

- **Second demo school and analytics-ready seed data (pass 69)**:
  - New local-only, production-guarded, idempotent `database/seeders/AbokerSecondarySchoolSeeder.php` creates **Aboker Secondary School** (`ABOKER`, `aboker.admin`/`aboker.*` accounts, demo password `Aboker@Demo2026`) with distinct Sidama/Hawassa branding (`OR-ABOKER-0042`, established 2004, `+251461100042`, `info@aboker.school.test`), classrooms, teachers, students, guardians, finance, LMS, exams, attendance, timetable, library and announcements, then enriches analytics data.
  - New shared `database/seeders/Concerns/SeedsAnalyticsDemoData.php` trait is used by both `AbadirSecondarySchoolSeeder` and `AbokerSecondarySchoolSeeder`. It adds a completed `2025/2026` academic year with Terms 1-3, historical `active`/`left_on=null` enrollments, published historical and current `2026/2027` Term 1 exams with deterministic pass/fail-balanced marks, historical and current attendance registers (including `2026-12-21`-`2026-12-23`), a historical published LMS course with lessons/assignments/quiz attempts, and historical promotion records. Both schools share matching academic year/term names for cross-school comparison and regression workflows; demo seeders remain manual and are not wired into `DatabaseSeeder`.
  - `AbadirSecondarySchoolSeeder` now calls the shared analytics enrichment after its existing seeding. Local MariaDB verification re-seeded Abadir and created Aboker successfully; both seeders refuse to run in production and re-running them keeps entity counts stable.
- **Transcript-preparation student roster exports (pass 69)**:
  - New dependency-free `App\Services\XlsxWriterService` builds single-sheet XLSX workbooks with PHP `ZipArchive`, inline strings, a bold header row and frozen header row (no new Composer package); unsupported environments raise an explicit runtime error.
  - `ResultService::rosterRows()` builds filtered active-student rows with gender, grade, section, roll number, academic year/term, published assessment and subject counts, obtained/maximum marks, average, grade, batch attendance rate and transcript readiness (`Ready` or `No published results`). `ResultController` extracts shared `filteredStudentsQuery()` and adds `exportRoster()` for `format=xlsx|pdf` (default `xlsx`), returning 404 for unknown formats or foreign/invalid academic year/term IDs.
  - New `GET /results/roster/export` (`results.roster.export`, `can:results.view` + `throttle:exports`) exports all students matching the Results index filters (`academic_year_id`, `academic_term_id`, `grade_level_id`, `section_id`, `q`). `resources/views/results/index.blade.php` adds `Export Excel` and `Export PDF` actions preserving those filters. New `resources/views/results/pdf/roster.blade.php` renders a landscape DomPDF roster with school/filter header, summary cards, roster table and readiness badges (including an empty state).
  - Attendance report PDF exports (`GET /attendance/reports/export?format=pdf`) were re-verified across daily, weekly, monthly and custom date ranges with the existing template and filename contract.

### Tests

- New `tests/Feature/DemoSchoolSeedersTest.php` (**2 tests / 90 assertions**) covers production refusal for both seeders; creation of both schools with distinct identity/account data, six shared-name terms, published exams/marks, attendance sessions/records, LMS enrollments and promotion records; regression dataset/training with temporal holdout and school trend for both schools; cross-school comparative analysis for `2025/2026`; M&E evaluation and platform overview for both schools; and idempotent re-seeding count stability.
- New `tests/Feature/ResultRosterExportTest.php` (**5 tests / 69 assertions**) covers filter-preserving Export Excel/Export PDF links, XLSX ZIP package entries/XML/content/readiness/attendance/marks and cross-school isolation, section/search/empty filtering, PDF output for filtered and empty rosters, and permissions, teacher access, unknown format and foreign year/term 404 guards.
- Extended `tests/Feature/AttendanceAnalysisTest.php` (**8 tests / 183 assertions**) with a daily/weekly/monthly/custom attendance report PDF export test asserting resolved periods, date ranges, totals, `%PDF-` content and filenames.
- Full suite **417 tests / 13231 assertions** across 73 classes; 410 non-vendor routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report); 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38 factories, 157 Blade views, 81 controllers; 89 permissions, 17 roles and 10 schedules unchanged; no dependency/config/env/API v1/OpenAPI/SDK change (still 55 operations) and no JS/assets changed. `vendor/bin/pint --dirty --format agent` and `view:cache`/`view:clear` clean; local MariaDB demo seeding ran for both schools. Pass 68 CI run `52098582400` on commit `9e41cd1` passed all four jobs including MariaDB 10.11; pass 69 CI run `52752073745` on commit `5df1723` (code commit `4f96dac`) passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 68 (2026-12-27)

### Added

- **Queued PDF generation (F-42, pass 68)**:
  - New migration `2026_12_27_102855_create_pdf_exports_table.php` creates `pdf_exports` (`id`, `school_id` FK cascade, nullable `user_id`/`student_id` FKs null on delete, `type` `report_card|transcript`, nullable JSON `params`, `status` `queued|processing|completed|failed` default `queued`, `filename`, nullable `path`, nullable text `error`, nullable `expires_at`/`completed_at`, timestamps, indexes `(school_id, user_id, student_id)` and `(status, expires_at)`). New `App\Models\PdfExport` (`BelongsToSchool`, `HasFactory`, `STATUS_*`/`TYPE_*` constants, casts, school/user/student relations, `typeLabel()`, `statusBadgeClass()`, `isDownloadable()`) and `Database\Factories\PdfExportFactory` (35 migrations = 32 application + 3 framework, 99 tables, 84 models, 38 factories).
  - New `App\Services\PdfExportService` and `App\Jobs\GeneratePdfExportJob` (`$tries = 1`, `$timeout = 300`) track queued exports: `queue()` creates a row with a safe filename (`report-card-{student_number}.pdf` / `transcript-{student_number}.pdf`), audits `pdf_export.queued` and dispatches the job; generation renders report cards/transcripts through shared `reportCardData()`/`transcriptData()` builders with DomPDF to the private `local` disk under `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, marks the row `completed` with `completed_at` and a 24-hour `expires_at` and audits `pdf_export.completed`; failures delete partial files, store the error (truncated to 500 chars), mark the row `failed`, set a 24-hour expiry and audit `pdf_export.failed`; the job's `failed()` handler marks timed-out jobs failed. `resolveReportParameters()` validates school-scoped year/term filters (404 invalid) and `recentFor()` lists the latest 10 exports for the current user and student.
  - New `PdfExportController@download` (`GET /pdf-exports/{pdfExport}/download`, `pdf-exports.download`) serves owner-only, tenant-scoped, completed, unexpired private files with the stored filename. New staff route `POST /results/students/{student}/pdf-exports` (`results.pdf-exports.store`, `can:results.view`) and parent route `POST /portal/parent/children/{student}/pdf-exports` (`portal.parent.pdf-exports.store`; report card only, ignoring posted `type` so parents cannot request transcripts) validate types/filters and redirect back to results with status flashes. Legacy synchronous `results.report-card`, `results.transcript` and `portal.parent.report-card` routes remain. Queued generation requires a running queue worker (`php artisan queue:work`) using the configured queue connection (`QUEUE_CONNECTION=database` by default; tests use `sync`, which runs generation inline).
  - `resources/views/partials/pdf-exports.blade.php` adds the PDF downloads panel (type, requested time, status badge, error, download button, expiry note, refresh/worker note) included on staff results (`results/student`), parent results (`portal/parent/results`) and the analytics student dashboard (`analytics/students/show`); existing report-card/transcript actions become POST forms/buttons while keeping their labels. Finance receipts, library label sheets and attendance report PDFs remain synchronous (small/quick, unchanged).
  - New `App\Console\Commands\PdfExportPruneCommand` (`pdf-exports:prune {--dry-run}`) scheduled daily at 02:40 (`withoutOverlapping`) removes expired records/files and stale never-finished records older than 24 hours, audits `system.pdf_exports_pruned` when records are removed and supports dry-run; that makes 10 schedules. No new permissions/roles/config/env keys/dependencies and no API v1/OpenAPI/SDK change (still 55 operations). Route count is now 409 (351 web + 55 API v1 + 2 callbacks + 1 CSP report), with 156 Blade views and 81 controllers; 89 permissions, 17 roles and 10 schedules.

### Tests

- New `tests/Feature/PdfExportTest.php` (**7 tests / 106 assertions**) covers staff report-card/transcript queueing, filenames/params/status/audit/job dispatch/completion/storage/download; permission, type and invalid school-year boundaries; parent linked-child report-card-only queueing (`type=transcript` ignored), unlinked child 403 and invalid/mismatched year/term 404; owner-only tenant/completed/unexpired/existing-file download guards; failed generation recording error/audit/expiry and removing partial files plus job `failed()` handling; `pdf-exports:prune` expired/stale record/file removal, dry-run no-op, future records kept, audit and schedule presence; and rendered PDF downloads panel/forms/states on staff and parent results.
- Full suite **409 tests / 13033 assertions** across 71 classes; 409 non-vendor routes (351 web + 55 API v1 + 2 callbacks + 1 CSP report); 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38 factories, 156 Blade views, 81 controllers; 89 permissions, 17 roles and 10 schedules. `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `php artisan pdf-exports:prune --dry-run` (0 expired records/files) clean; migration applied on local MariaDB; no JS/assets changed. CI run `52098582400` on commit `9e41cd1` passed all four jobs including MariaDB 10.11 for pass 68 (prior verified run `52085426243` on `ffb8cb8` passed all four jobs for pass 67). No manual real-browser click-through or real database-queue worker end-to-end generation was performed for pass 68; queued PDFs remain `queued` until a queue worker runs.

## [Unreleased] - feature pass 67 (2026-12-27)

### Added

- **Dark mode polish (F-50, pass 67)**:
  - `public/assets/theme.js` provides the CSP-safe theme runtime: synchronous early `data-bs-theme` bootstrap on `<html>`, `localStorage` key `iems.theme`, `prefers-color-scheme` fallback with system-change and cross-tab `storage` listeners, accessible toggle label/tooltip/icon sync (`data-theme-toggle`/`data-theme-icon`), `meta[name="theme-color"]` sync, `iems:themechange` events and the `window.IemsTheme` API (`storageKey`, `get`, `set`, `toggle`, `chartPalette`, `chartColor`, `configureCharts`, `refreshCharts`).
  - New shared partials `resources/views/partials/theme-init.blade.php` (external script loaded before app CSS in all 7 HTML layouts so the stored/system theme applies before paint) and `resources/views/partials/theme-toggle.blade.php` (button with `type="button"`, `data-theme-toggle`, `aria-label`/`title`, decorative `data-theme-icon`). Wired into `layouts/app`, `auth/login`, `auth/two-factor`, `public/home`, `public/school`, `public/verify` and `errors/layout`; the three public/error layouts that referenced a non-existent `bootstrap-icons.css` now load the existing local `bootstrap-icons.min.css` so toggle icons render.
  - `public/assets/app.css` is organised around light/dark custom properties with dark Bootstrap palette variables, legacy utility overrides (`.bg-white`, `.bg-light`, `.text-bg-light`, `.table-light`, `.btn-light`/`.btn-dark`, outline buttons, alerts, `.input-group-text`, hero/school-hero variants), white-panel exceptions (`.qr-panel.bg-white`, `.library-label .bg-white`, `.school-hero .bg-white`), `@media (prefers-color-scheme: dark)` fallback tokens matching the explicit dark block, offline-page dark fallback, and print light overrides. Parent results SVG performance bars use theme classes (`iems-svg-chart-label`/`track`/`good`/`bad`) instead of hard-coded fill colours.
  - Chart.js defaults and existing instances refresh on theme changes, using CSS-variable chart tokens and `CHART_COLOR_TOKENS` mapping for dataset colour literals across all 8 chart views. `public/sw.js` bumps the static cache to `v2` and precaches `assets/theme.js`; `public/offline.html` adds `color-scheme: light dark` while remaining script-free and style-attribute-free.
  - No schema, migration, model, factory, route, permission, role, schedule, dependency, config or env change; web assets/views/tests only. Blade view count is 155 (two new partials), with 406 routes (348 web + 55 API v1 + 2 callbacks + 1 CSP report), 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged. OpenAPI/SDK remain at 55 operations.

### Tests

- New `tests/Feature/DarkModeTest.php` (**5 tests / 229 assertions**) covers all 7 layout early external theme bootstrap ordering/toggle markup/local assets, rendered pages with exactly one labelled toggle and no un-nonced inline scripts, dark CSS variables/legacy utility overrides/SVG chart classes, parity between explicit dark/system/print tokens, and coverage of every chart colour literal in all 8 Chart.js views by theme tokens.
- Extended `tests/Feature/AccessibilityTest.php` (**18 tests / 2023 assertions**) with WCAG AA contrast checks for the dark theme palette. `tests/Feature/PwaBaselineTest.php` (**5 tests / 99 assertions**) asserts cache v2, `assets/theme.js` precache and `node --check` syntax for `assets/theme.js`.
- Full suite **402 tests / 12922 assertions** across 70 classes; 406 non-vendor routes (348 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 155 Blade views, 80 controllers; 89 permissions, 17 roles and 9 schedules unchanged; `vendor/bin/pint --dirty --format agent`, `node --check public/assets/theme.js`, `public/assets/app.js`, `public/sw.js`, `view:cache`/`view:clear` and `git diff --check` clean. Automated local Chrome (CDP) verification exercised light/dark tokens, toggle label/icon/meta updates, stored and system-theme persistence, offline dark fallback, public/auth/error/parent-portal pages, the parent results SVG chart, synthetic Chart.js defaults/instance refresh round-trip, keyboard activation, contrast and 375 px overflow checks against the local demo database, then restored the pre-verification DB baseline. Physical-device and actual screen-reader verification remain manual. Pass 67 code commit `bacddfa` and docs update `ffb8cb8` are pushed to `origin/main`; CI run `52085426243` on commit `ffb8cb8` passed all four jobs including MariaDB 10.11 (prior verified run `52077830154` on commit `58be45a` passed all four jobs for pass 66).

## [Unreleased] - feature pass 66 (2026-12-27)

### Added

- **Bulk actions for marks, attendance and invoices (F-49, pass 66)**:
  - Exam marks (`resources/views/exams/show.blade.php`): the existing save-marks form gains `data-bulk-form`/`data-bulk-kind="marks"`, a selection-aware toolbar (live count/status regions, score input with `step="any"`, Set score with `data-bulk-max`, Mark absent) and labelled per-student checkboxes. Controls render only when `$canEditMarks` and the user has `exams.marks`; published or otherwise locked exams keep them hidden. Set score stages marks for checked rows and clears Absent; Mark absent stages absent with blank marks (blank marks are already treated as absent on save). Existing `exams.marks.store` persists the staged values; there is no misleading "Clear" action.
  - Attendance (`resources/views/attendance/mark.blade.php`): the existing attendance form gains `data-bulk-form`/`data-bulk-kind="attendance"`, a selection-aware toolbar (status select from `$statusOptions`, Apply status, Clear remarks, live count/status regions) and labelled per-student checkboxes when the session is not locked; locked registers hide all bulk controls. Existing save/offline-sync persistence is unchanged. `data-mark-all` is now scoped to the closest form and dispatches `change` events on matched status radios so offline capture still tracks edits.
  - Invoice register (`resources/views/finance/invoices/index.blade.php`, `Finance\InvoiceController@bulkUpdate`): users with `finance.manage` see a bulk due-date form (`data-bulk-form`/`data-bulk-kind="invoices"`, `data-confirm`) with select-all/row checkboxes (`invoice_ids[]`), a required today-or-later due-date input and a disabled-until-selected submit button; paid/cancelled checkboxes are disabled. New web route `POST /finance/invoices/bulk` (`finance.invoices.bulk`, `can:finance.manage`) validates 1-200 distinct tenant-scoped IDs and a today-or-later `due_date`, rejects any selection containing a non-`unpaid`/`partial` invoice atomically with a validation error, updates only `due_date` inside a transaction, audits `finance.invoices_bulk_due_date_updated` with IDs/numbers/new date, and redirects back with a success flash. Balances/statuses are never recalculated or altered.
  - `public/assets/app.js` adds `bulkSelection()` (excludes disabled checkboxes), `selectedBulkInputs()`/`selectedBulkRows()`, `announceBulkStatus()`, `updateBulkFormState()` (master checked/indeterminate/disabled, count text, action/submit disable state), `handleBulkAction()` for marks/attendance staging (marks range validation via `data-bulk-max`/`setCustomValidity`, radio/remark/field `input`/`change` events), change/input/click wiring and `initEnhancements()` state initialization; `public/assets/app.css` adds `.iems-bulk-toolbar` styles (no inline styles; CSP unchanged).
  - No schema, migration, model, factory, permission, role, schedule, dependency, config or env change; web route count is now 406 (348 web + 55 API v1 + 2 provider callbacks + 1 CSP report), with 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 153 Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged. OpenAPI/SDK remain at 55 operations.

### Fixed

- **CI follow-up (`58be45a`)**: `OnboardingAndEmptyStatesTest` now gives its inactive academic year an explicit `2019/2020` name and dates, preventing the random `AcademicYearFactory` default from colliding with the current year created by `academicSetup()` on MariaDB. CI run `52077830154` on `58be45a` passed all four jobs (SQLite tests, MariaDB 10.11 database/migrations/seeders/tests, Pint lint, static checks).

### Tests

- New `tests/Feature/BulkActionsTest.php` (**4 tests / 73 assertions**) covers invoice bulk due-date updates scoped to selected open invoices in the current school (paid/cancelled atomic rejection, cross-tenant/other-school rejection, empty selection/past date validation, audit row), `finance.manage` permission enforcement with unchanged data for teachers/principals, rendered bulk controls for editable exam marks/unlocked attendance and finance-manage invoice registers (including disabled paid-invoice checkboxes, form action/method hooks, hidden bulk controls on published/locked registers), and static JS/CSS progressive-enhancement hooks.
- Full suite **396 tests / 12550 assertions** across 69 classes; 406 non-vendor routes (348 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 153 Blade views, 80 controllers; 89 permissions, 17 roles and 9 schedules unchanged; `vendor/bin/pint --dirty --format agent`, `node --check public/assets/app.js`, `view:cache`/`view:clear` and `git diff --check` clean. Automated local Chrome (CDP) verification exercised marks bulk staging + save persistence, attendance bulk staging controls, and invoice bulk due-date update + persistence against the local seeded demo database, then restored the pre-verification baseline; attendance save persistence was covered by automated tests because the local demo database had pending pass 63 attendance-sync migrations. Physical-device/touch and actual screen-reader verification remain manual. Passes 63-66 are pushed to `origin/main`; CI run `52077830154` on follow-up commit `58be45a` passed all four jobs including MariaDB 10.11, covering pass 66, after fixing a random factory academic-year collision in `OnboardingAndEmptyStatesTest` by assigning the inactive year an explicit `2019/2020` name and dates (SQLite local suite 396/12550 across 69 classes; previous verified pass 62 run `51948576654` on commit `6cb7415`).

## [Unreleased] - feature pass 65 (2026-12-26)

### Added

- **Empty-state illustrations and onboarding checklist (F-48, pass 65)**:
  - New anonymous Blade component `resources/views/components/empty-state.blade.php` (`icon`, `title`, `message`, `variant`, `compact` props) with a shared inline SVG partial `resources/views/partials/empty-illustration.blade.php` providing 10 decorative variants (`students`, `calendar`, `finance`, `exams`, `courses`, `messages`, `platform`, `security`, `library`, `generic`); the illustration wrapper is `aria-hidden="true"` and the SVG uses `role="presentation"`, `focusable="false"`, `aria-hidden="true"` with no inline styles. All 122 legacy `<div class="empty-state">` blocks across 90 Blade views were migrated to `<x-empty-state>`; no raw legacy empty-state markup remains.
  - `public/assets/app.css` adds empty-state illustration/title/message/action/compact and compact table/list-group sizing rules plus onboarding checklist card/step/progress styles (no inline styles; CSP unchanged).
  - New `App\Services\SchoolOnboardingService::checklist(School $school, User $user)` returns a school-scoped, permission-filtered 7-step setup checklist (`academic_year` current year, `academic_structure` grades and sections, `subjects`, active `teachers`, active `students`, active `fees` structure, `timetable` session) with `completed`, `total`, `percent`, 5%-rounded `width`, `visible` (false when no steps apply or all visible steps are complete) and safe linked step data. `DashboardController::school()` passes `$onboardingChecklist` to `dashboard/school.blade.php`, which renders the checklist card at the top only when visible, with an accessible progress bar (`role="progressbar"`, `aria-label="School setup progress"`, `aria-valuenow`/min/max), completion icons, visually hidden complete/action labels and no inline styles.
  - No schema, migration, model, factory, route, permission, role, schedule, dependency, config or env change; 405 routes, 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 153 Blade views (was 151), 80 controllers, 89 permissions, 17 roles and 9 schedules.

### Tests

- New `tests/Feature/OnboardingAndEmptyStatesTest.php` (**4 tests / 267 assertions**) covers checklist completion/inactive-record exclusion/cross-school isolation/progress and hiding when complete, permission-aware school dashboard rendering/hiding (school admin 7 steps, finance officer fee step only, principal none), representative illustrated empty states with accessible hidden SVG and no inline styles, static all-view `<x-empty-state>` usage with no legacy empty-state markup, and accessible rendering of all 10 SVG variants.
- Full suite **392 tests / 12467 assertions** across 68 classes; 405 non-vendor routes (347 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 153 Blade views, 80 controllers; 89 permissions, 17 roles and 9 schedules unchanged; `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, strict UTF-8 scan and `git diff --check` clean; no dependency, config or env changes. Rendered-markup/static checks only; real browser/device visual, keyboard and assistive-technology verification remains a manual item. CI has not yet been run for pass 65; latest CI run `51948576654` on commit `6cb7415` passed all four jobs for pass 62.

## [Unreleased] - feature pass 64 (2026-12-26)

### Added

- **Mobile-first table patterns (F-47, pass 64)**:
  - `public/assets/app.js` adds progressive responsive-table enhancement in `enhanceResponsiveTables()`/`applyResponsiveTableLabels()`: for each `.table-responsive` data table (except tables opted out with `data-no-mobile-table`), header labels are read from the first `thead tr`, the table gains `iems-mobile-table`, and `tbody`/`tfoot` cells receive `data-label` attributes (empty headers and `colspan` cells are skipped; single-cell `colspan` rows are marked `iems-mobile-empty`; rows are scoped to their own table so nested detail tables are labelled independently). `syncScrollableRegions()` makes horizontally overflowing `.table-responsive` wrappers keyboard-focusable (`tabindex="0"`, `role="region"`, `aria-label` derived from the table caption, table `aria-label`, nearest card header or `Scrollable content`) and removes those attributes when overflow ends; it runs on load and debounced `resize` alongside service-worker registration in `initEnhancements()`.
  - `public/assets/app.css` adds mobile breakpoint rules (`@media (max-width: 767.98px)`) that turn labelled `.iems-mobile-table` rows into cards with visible `attr(data-label)` field names, visually hide `thead` while keeping the header markup for assistive technology, handle `tfoot`/empty rows, wrap `.btn-group` controls and constrain form controls; `.table-responsive` gets touch scrolling, a thin scrollbar and a visible `:focus-visible` outline for the horizontal-scroll fallback (no JavaScript required for scrolling; labels/regions are progressive enhancement).
  - `resources/views/academic/index.blade.php` wraps the previously unwrapped grading-scale table, `resources/views/results/student.blade.php` wraps the nested per-exam detail table in `.table-responsive`, and `resources/views/timetable/index.blade.php` opts the weekly timetable grid out with `data-no-mobile-table` so it keeps horizontal scrolling rather than stacking day columns. All non-PDF web Blade tables are now inside `.table-responsive` wrappers; no new document, route, permission, role, schedule, migration, model, factory, controller, dependency, config or env key changed.

### Tests

- New `tests/Feature/ResponsiveTablesTest.php` (**4 tests / 302 assertions**) covers mobile table CSS stacks/scroll-focus rules, app-script label and scroll-region logic, all non-PDF Blade tables wrapped with timetable opt-out, and rendered index pages wrapping data tables with scoped headers.
- Full suite **388 tests / 12192 assertions** across 67 classes; 405 non-vendor routes (347 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 151 Blade views, 80 controllers; 89 permissions, 17 roles and 9 schedules unchanged; `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, strict UTF-8 scan and `git diff --check` clean; no dependency, config or env changes. CSS/JS static and rendered-markup checks only; real device/browser visual and assistive-technology verification remains a manual item. CI has not yet been run for pass 64; latest CI run `51948576654` on commit `6cb7415` passed all four jobs for pass 62.

## [Unreleased] - feature pass 63 (2026-12-26)

### Added

- **Offline attendance capture with conflict-safe sync (F-24, pass 63)**:
  - New migration `2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php` adds `attendance_sessions.revision` (`unsignedInteger`, default 1, after `status`) for optimistic concurrency and creates `attendance_sync_submissions` (school-scoped `idempotency_key` up to 100, `payload_hash` 64, nullable `user_id`/`attendance_session_id` FKs null on delete, `http_status`, `result_status` `applied|conflict`, nullable `conflict_code`, JSON `response_payload`, unique `(school_id, idempotency_key)`, index `(school_id, created_at)`) (34 migrations = 31 application + 3 framework, 98 tables; fresh/rollback/re-apply verified on SQLite and a fresh MariaDB 10.11 temporary database dropped afterward).
  - New `App\Models\AttendanceSyncSubmission` (`STATUS_APPLIED`/`STATUS_CONFLICT`) and `App\Services\AttendanceSyncService` apply one idempotent offline register submission per `(school_id, idempotency_key)` shared by both sync routes. It normalizes statuses, hashes the canonical payload (section/subject/date/session label/base revision/base session id plus sorted statuses and remarks) with SHA-256, serializes per idempotency key and `(school, section, subject, date)` with cache locks, replays a matching prior success as HTTP 200 `status=replayed` (`replayed=true`) without touching records, and rejects reused keys with different payloads or different users as HTTP 409 `idempotency_conflict`. It checks locked registers (`409 session_locked`), stale revisions or removed sessions (`409 session_changed`), and inactive/unenrolled roster students (`409 roster_changed`), returning `base_revision`, `server_revision` and the canonical `server_session` when one exists; conflict submissions are retained, while 422 validation failures are not persisted so a corrected request can reuse its key. Applied submissions create or update the session in one transaction, increment `revision`, upsert statuses/remarks, cancel pending absence alerts when absent changes to another status, queue absence alerts after the transaction via `AttendanceAlertService::queueForSession()`, and audit `attendance.synced`/`attendance.sync_conflict`. Unprivileged teachers must have a matching teacher profile and section/subject assignment (403 otherwise); privileged section-wide marking is inferred from `attendance.approve`, `attendance.lock` or `school.settings.manage`; foreign-school students and missing current academic year/ungraded sections return 422.
  - New `App\Http\Controllers\AttendanceController@sync` (`POST /attendance/sync`, `attendance.sync`, `can:attendance.mark`) and `Api\AttendanceController@sync` (`POST /api/v1/attendance/sync`, `api.v1.attendance.sync`, `can:attendance.mark`) share `AttendanceSyncService` and `App\Http\Requests\AttendanceSyncRequest` (idempotency key regex `^[A-Za-z0-9._:-]+$` max 100, non-negative `base_revision`, optional `base_session_id`, same-school section/subject, date not after today, label max 40, remarks max 255, non-empty valid `statuses`; 403 without tenant context). `App\Support\AttendanceSessionPresenter::detail()` now builds the canonical session payload (including `revision` and resolved records) shared by API session reads and sync/applied/conflict responses.
  - Web attendance writes (`store`, `lock`, approved correction review) now increment `attendance_sessions.revision` so web edits invalidate stale offline copies. The mark page adds an offline capture card with connection badge/status, queued entry list, live regions, conflict alert, hidden `base_revision`/`base_session_id` fields and `data-attendance-*`/`data-queue-scope` hooks, loading new external `public/assets/attendance-offline.js` via `@push('scripts')`; locked registers hide offline UI and disable queue initialization. The zero-dependency browser script stores queued registers per school+user in `localStorage` (`iems.attendance.queue.v1.<school>-<user>`), intercepts the mark form submit, queues when offline or on network/5xx/auth failure, flushes on `online`/page load, sends CSRF-protected JSON to the sync route, updates revision/session fields after sync, redirects to the session page after an immediate online save, and retains conflict/failed entries with an explicit discard action instead of silently dropping them. The service worker still never caches API responses or authenticated HTML, so offline capture requires the mark page to already be open on that device.
  - OpenAPI 3.1 contract adds the `POST /attendance/sync` operation and `AttendanceSyncRequest`/`AttendanceSyncResponse`/`AttendanceSyncConflictResponse` schemas (409 conflict enum) and the session detail schema now includes `revision`; browser SDK `public/assets/iems-api-client.js` adds `attendanceSync` (all 55 operations). No new permission, role, schedule, dependency, config or env change.

### Tests

- New `tests/Feature/AttendanceOfflineSyncTest.php` (**8 tests / 107 assertions**) covers create+idempotent replay+idempotency conflict, stale-revision conflict and resync resolution, locked-register conflict, roster-change and foreign-school rejection, absence alert queueing and cancellation when corrected to present, permission/teacher-assignment/unauthenticated boundaries, payload validation and current academic year requirement, and mark-page offline cues plus the web sync route.
- Updated `OpenApiSpecificationTest` (5 tests / 1831 assertions), `ClientSdkTest` (3 tests / 66 assertions) and `PwaBaselineTest` (5 tests / 94 assertions, now syntax-checking `attendance-offline.js`).
- Full suite **384 tests / 11890 assertions** across 66 classes; 405 non-vendor routes (347 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 151 Blade views, 80 controllers; 89 permissions, 17 roles and 9 schedules unchanged; `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, strict UTF-8 scan and `git diff --check` clean; no dependency, config or env changes. Migration verified on SQLite fresh/rollback/re-apply and fresh MariaDB 10.11 temporary database (dropped afterward). CI has not yet been run for pass 63; latest CI run `51948576654` on commit `6cb7415` passed all four jobs for pass 62.

## [Unreleased] - feature pass 62 (2026-12-26)

### Added

- **Educational M&E dashboard (module 47, pass 62)**:
  - New migration `2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php` extends `educational_indicators` with `calculation_method` (nullable string 200), `responsible_unit` (nullable string 120), `performance_threshold` (nullable `decimal(10,2)`) and `threshold_direction` (string 10 default `at_least`), and creates `indicator_definitions` (school-scoped configurable definitions: `school_id` FK cascade, `code`, `name`, `category`, `metric_key`, `definition`, `numerator_label`, `denominator_label`, `calculation_method`, `data_source`, `reporting_period`, `responsible_unit`, `performance_threshold`, `threshold_direction`, `unit`, `data_quality`, `is_active`, `display_order`, `created_by`/`updated_by`, unique `(school_id, code)` and `(school_id, is_active)` index) (33 migrations = 30 application + 3 framework, 97 tables; fresh/rollback/re-apply verified on SQLite and a fresh MariaDB 10.11 temporary database dropped afterward).
  - New `App\Models\IndicatorDefinition` holds the built-in 18-metric catalogue (student enrolment, registration trends, student attendance, absenteeism, academic achievement, examination results, pass rates, failure rates, student retention, promotion, graduation, dropout, LMS enrolment, LMS usage, learning progress, course completion, teacher workload and school performance) with school overrides/custom definitions merged via `effectiveForSchool()`; arbitrary formulas are not executed — definitions select a fixed computed metric — and restoring defaults deletes school rows. New `IndicatorDefinitionFactory`.
  - New `App\Services\MonitoringEvaluationService` evaluates all 18 indicators honestly from observed records (reusing `ComparativeAnalysisService::analyze()`) by school, academic year, term, grade, section and subject, including registration trend (up to the recent 12 months when no period bounds are set), threshold statuses (`meets`/`below`/`above`/`no_threshold`/`no_data`), school-defined threshold disclaimer, academic-year-scoped retention/dropout (dropout = transferred + withdrawn proxy), term exclusion of promotion/graduation, subject note for enrolment indicators, teacher workload = active students per active teacher with matching assignments, and school performance = unweighted mean of available observed percentage rates. `ComparativeAnalysisService::analyze()`/`emptyAnalysis()` add a backward-compatible `matched` key.
  - New `App\Http\Controllers\MonitoringEvaluationController` adds `GET /analytics/monitoring` (`analytics.monitoring`, `can:analytics.view`, `throttle:analytics`) and `GET /platform/reports/monitoring` (`platform.reports.monitoring`, `can:platform.reports.view`, `throttle:reports`). New `App\Http\Controllers\IndicatorDefinitionController` adds `GET /indicators/definitions` (`indicators.definitions.index`, `can:analytics.view`) and `POST`/`PUT`/`DELETE /indicators/definitions*` plus `POST /indicators/definitions/restore-defaults` (`indicators.definitions.store/update/destroy/restore`, `can:indicators.manage`), tenant-scoped with audits `indicator_definition.created/updated/deleted/restored`.
  - Shared `resources/views/analytics/partials/monitoring-evaluation.blade.php` provides accessible Chart.js visualisations and data tables used by `analytics/monitoring.blade.php` and `platform/reports/monitoring.blade.php`; `resources/views/indicators/definitions.blade.php` and `indicators/partials/definition-fields.blade.php` provide the definitions management UI; sidebar, analytics, indicators and platform report links updated. `IndicatorController` and `EducationalIndicator` expose/accept the new indicator fields (`calculation_method`, `responsible_unit`, `performance_threshold`, `threshold_direction`).

### Tests

- New `tests/Feature/MonitoringEvaluationTest.php` (**5 tests / 260 assertions**) covers all 18 metrics with honest unavailable reasons and filter narrowing, registration trend, subject note, empty/unmatched period behaviour, definition overrides/custom/inactive definitions, definitions CRUD/permissions/tenant 404/restore/audits, dashboard/platform views/charts/labels/no inline style, single-school platform evaluation and school-admin platform denial.
- Expanded `tests/Feature/IndicatorsAndAccountManagementTest.php` to **3 tests / 97 assertions** covering the new indicator fields.
- Full suite **376 tests / 11740 assertions** across 65 classes; 403 non-vendor routes (346 web + 54 API v1 + 2 callbacks + 1 CSP report); 33 migrations (30 application + 3 framework), 97 tables, 82 models, 37 factories, 151 Blade views, 80 controllers; 89 permissions, 17 roles and 9 schedules unchanged; `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, strict UTF-8 scan and `git diff --check` clean; no dependency, config or env changes. Migration verified on SQLite fresh/rollback/re-apply and fresh MariaDB 10.11 temporary database (dropped afterward). CI has not yet been run for pass 62; latest CI run `51942463574` on commit `d8da04c` passed all four jobs for pass 61.

## [Unreleased] - feature pass 61 (2026-12-26)

### Added

- **Historical performance regression and prediction (module 45, pass 61)**:
  - New migration `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extends `predictive_models` (`level`, `model_type`, `target_label`, training/testing period dates, `validation_method`, JSON `metrics`/`correlations`/`descriptive_statistics`/`simple_regressions`/`trend`/`metadata`, `outcome_threshold`, `limitations`, `prediction_date`) and `predictions` (`entity_type`, `entity_id`, `entity_label`, `grade_level_id`, `section_id`, `course_id`, `academic_year_id`, `academic_term_id`, `target_period`, `is_estimated`, `confidence_lower`, `confidence_upper`, `residual`, `classification_label`, `classification_probability`, `prediction_date`, composite indexes `predictions_model_split_idx`/`predictions_school_entity_idx`), backfills existing `predictions.entity_id` from `student_id`, and restores missing single-column FK indexes before dropping the new composite indexes on rollback (31 migrations = 28 application + 3 framework, 96 tables unchanged; fresh/rollback/re-apply verified on SQLite and a fresh MariaDB 10.11 temporary database).
  - `RegressionService` builds a deterministic, leakage-free historical student-period model from published examination marks only: prior-only predictors (prior average, subject performance, attendance/absence, assignment completion and marks, LMS engagement, lesson completion, quiz performance and historical academic progress), temporal holdout when at least two target periods exist with a deterministic student holdout fallback, OLS multiple linear regression with feature selection, train/test metrics (R², MAE, RMSE, max/median absolute error, mean bias), a held-out logistic pass/support classifier (threshold 50; skipped honestly when training classes are insufficient), training-only descriptive statistics, correlations and simple linear regressions, three-period trend/forecast analysis where sufficient, school/grade/section/subject/course level forecasts, and next-period student forecasts with approximate intervals (±1.96 × test RMSE, labelled approximate and not formal prediction intervals). Model metadata stores name/version/target/variables/training and testing periods/sample size/validation method/metrics/limitations; training refuses insufficient or single-period data; observed values are distinguished from estimated values; predictions remain advisory-only and never independently determine admission, promotion, retention, punishment or graduation. `RegressionService::multiSchoolForecasts()` collects each school's latest independently trained model's stored school-level forecast for platform reporting without cross-school model training.
  - `AnalyticsController@index`/`train` and `resources/views/analytics/index.blade.php` expose model metadata/limitations, evaluation, diagnostic, variable, descriptive and simple-regression tables, trend/actual-vs-predicted/residual/simple-regression/confidence-interval charts with accessible data tables, next-period and level forecast tables, model history and advisory/estimated-not-observed disclaimers under the existing `/analytics` and `POST /analytics/predict` routes.
- **School performance and comparative analysis (module 46, pass 61)**:
  - New `App\Services\ComparativeAnalysisService` computes school-level indicators and comparisons across schools, grades, sections, subjects, courses, academic years and terms, covering attendance, examination performance, student progression, LMS engagement and course completion, with interactive filters, accessible visualizations/data tables and honest no-data states. Progression/promotion outcomes are excluded when a specific term is selected and the views explain this.
  - New `App\Http\Controllers\ComparativeAnalysisController` adds `GET /analytics/comparison` (`analytics.comparison`, `can:analytics.view`, `throttle:analytics`, defaults to the current academic year when available) and `resources/views/analytics/comparison.blade.php`; `PlatformReportController@comparison` adds `GET /platform/reports/comparison` (`platform.reports.comparison`, `can:platform.reports.view`, `throttle:reports`, matches shared academic year/term names and defaults to all periods) with `resources/views/platform/reports/comparison.blade.php`; `PlatformReportController@predictions` adds `GET /platform/reports/predictions` (`platform.reports.predictions`, `can:platform.reports.view`, `throttle:reports`) with `resources/views/platform/reports/predictions.blade.php` showing each school's latest stored school-level forecast and an explicit estimated-not-observed disclaimer. School-scoped admins receive 403 on platform comparison/predictions; cross-school query IDs return 404.
  - Added sidebar/analytics/platform report links with active-state handling and no new permissions, roles, schedules, dependencies, config or env keys.

### Tests

- New `tests/Feature/ComparativeAnalysisTest.php` (**4 tests / 182 assertions**) covers school comparison service and dashboard indicators/accessible charts, grade/section/subject/period filter narrowing, tenant isolation/no-data/permission boundaries and platform multi-school period-name matching/aggregation/access denial.
- Expanded `tests/Feature/RegressionServiceTest.php` to **7 tests / 176 assertions** covering the leakage-free historical model, insufficient/single-period refusal, future-attendance leakage guard, support-classifier skip when classes are insufficient, dashboard metadata/charts/advisory sections, and platform latest-model forecast aggregation/access boundaries.
- Stabilized `tests/Feature/StudentPerformanceMonitoringTest.php` (still **4 tests / 109 assertions**) by explicitly setting `middle_name => null` to remove an occasional Faker-generated full-name mismatch.
- Full suite **371 tests / 11425 assertions** across 64 classes (at pass 61); 396 non-vendor routes (339 web + 54 API v1 + 2 callbacks + 1 CSP report); 31 migrations (28 application + 3 framework), 96 tables, 81 models, 36 factories, 146 Blade views, 78 controllers; 89 permissions, 17 roles and 9 schedules unchanged; `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, strict UTF-8 scan and `git diff --check` clean; no dependency, config or env changes. Migration verified on SQLite fresh/rollback/re-apply and fresh MariaDB 10.11 temporary database (dropped afterward). A follow-up CI fix migration `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php` widens `predictions.split` for forecast labels (32 migrations = 29 application + 3 framework, 96 tables); CI run `51942463574` on commit `d8da04c` passed all four jobs.

## [Unreleased] - feature pass 60 (2026-12-26)

### Added

- **Student academic performance monitoring (module 43, pass 60)**:
  - New `App\Services\StudentPerformanceMonitoringService` aggregates one student's approved, published subject results, examination scores, term and annual averages (reusing `ResultService`), attendance/absenteeism summaries and consecutive-absence streaks, assignment completion and LMS activity/course progress (reusing `ParentPortalService`), enrolment history and promotion decisions, historical comparisons across academic years and terms, and trend chart data.
  - New `App\Http\Controllers\StudentMonitoringController` adds `GET /analytics/students` (`analytics.students.index`) with search/grade/section/status/year filters, pagination and selected-year average/attendance columns, and `GET /analytics/students/{student}` (`analytics.students.show`) with tenant/cross-school guards, academic-year selection (`404` on unknown/other-school years), profile, results, term averages, examination scores, attendance summary, assignment/LMS panels, enrolment/promotion history and an accessible Chart.js trend chart with a data table under existing `analytics.view` and `throttle:analytics`; linked from the analytics index, sidebar and student results page. New `resources/views/analytics/students/{index,show}.blade.php`.
  - Multi-school comparison (`AttendanceAnalysisService::compareSchools`) and date filtering extend `GET /platform/reports` with attendance/absence rates and flagged-student counts per school (default last 30 days, swapped reversed dates, school-scoped admins remain forbidden).
- **Attendance and absenteeism analysis (module 44, pass 60)**:
  - New `App\Services\AttendanceAnalysisService` resolves daily, weekly (Mon-Sun), monthly (selected `YYYY-MM` or month-to-date), term (selected/current term dates), annual (selected/current year dates) and custom periods (reversed ranges swapped; explicit valid period wins; fallback rules when no term/year is configured), reads configurable school follow-up thresholds with safe fallback/clamping (`attendance_followup_min_rate` 75, `attendance_followup_absence_rate` 20, `attendance_followup_consecutive_absences` 3; `0` disables the consecutive-day trigger), and produces summary, per-student, per-subject, per-section, per-grade, daily and bucketed trend aggregates with present/late kept separate (`rate = (present + late) / total`; `absence_rate = absent / total`).
  - `AttendanceController@reports` (`GET /attendance/reports`, `attendance.reports`) rewritten around the service: period/anchor date/month/from/to/year/term/grade/section/subject/student filters, summary cards, flagged follow-up table with reasons and monitoring links, per-student and breakdown tables, accessible daily chart/table plus period trend chart/table, with existing school scoping and existing response assertions preserved. New guarded `GET /attendance/reports/export` (`attendance.reports.export`, `attendance.reports`, `throttle:exports`) streams CSV or downloads a DomPDF report (`format=csv|pdf`, unknown formats `404`); new `resources/views/attendance/pdf/reports.blade.php` PDF template.
  - School Settings gains optional validated attendance follow-up threshold fields (`0-100` rates, `0-365` consecutive days) preserving prior/default values when omitted, with labelled inputs and a read-only threshold summary. No new schema, migration, permission, role, schedule, dependency, config or env changes.

### Tests

- New `tests/Feature/StudentPerformanceMonitoringTest.php` (**4 tests / 109 assertions**) covers the integrated dashboard (published-only marks, subject/term/annual summaries, exam rows, attendance/streak/follow-up, assignments, LMS progress, history/trend, enrolment/promotion), list filters/search/status/grade/section, year switching, authorization and cross-school guards, and empty states.
- New `tests/Feature/AttendanceAnalysisTest.php` (**7 tests / 147 assertions**) covers report summary/breakdowns/follow-ups/accessible chart markup, all period-resolution modes, configurable thresholds with validation/preservation/fallback/boundaries, CSV/PDF exports and forbidden roles, tenant isolation with cross-school period 404s, and platform multi-school comparison.
- Full suite **362 tests / 11032 assertions** across 63 classes; 393 non-vendor routes (336 web + 54 API v1 + 2 callbacks + 1 CSP report); 30 migrations (27 application + 3 framework), 96 tables, 81 models, 36 factories, 89 permissions, 17 roles and 9 schedules unchanged; 143 Blade views; `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, `git diff --check` clean; no dependency, config or env changes. CI run 51895385805 (commit `e179dd5`) passed all four jobs including MariaDB 10.11 (`tests` 362/11032 SQLite, `database` 362/11032 MariaDB, `lint`, `static`).

## [Unreleased] - feature pass 59 (2026-12-25)

### Added

- **School-fee/LMS billing separation, configurable LMS fee policy and separate finance reporting (modules 40 and 42, pass 59)**:
  - New migration `2026_12_25_070000_add_billing_policy_and_reporting_support.php` adds `courses.optional_pricing_enabled`, `fee_structures.effective_date`, `invoices.course_id`/`fee_category`/`billing_period`/`discount_amount`/`scholarship_amount` (with a student/category/course index) and the `fee_exemptions` table; new `App\Models\FeeExemption` (`lms_access`, `optional_course`, `school_fees`, `all` categories with validity window, approver and active flag) and `FeeExemptionFactory`.
  - Fee types now support admission, tuition, registration, examination, laboratory, library, transport, boarding, uniform, LMS and other categories, and structures support `effective_date`. `FinanceService::generateInvoices` skips future-dated structures, keeps school fees separate from LMS access fees (`category=lms`, `fee_category=lms_access`, `LMS-` numbering), applies active exemptions (non-retroactive), school/LMS discount settings and active scholarships, marks zero-payable invoices paid, and remains idempotent.
  - Configurable LMS access fee policy (default 500 ETB) is editable in school Settings: enabled switch, fee amount, billing period (`one_time`, `monthly`, `per_semester`, `annual`, `other`), effective date, due date/due days, grace period, access validity days, renewal switch, suspension rule (`suspend_after_grace`, `immediate`, `none`), refund policy (`administrative_review`, `no_refund`, `pro_rata`), LMS discount percent, school-fee discount percent, optional-course billing period (default `one_time`) and compulsory-materials exemption. `LmsAccessService` evaluates lifecycle states (`not_required`, `pending_payment`, `active`, `grace_period`, `expired`, `overdue`, `suspended`, `exempt`) and handles period windows, renewals, due dates and validity.
  - Optional/public supplementary paid courses can opt into independent `optional_course` pricing (`courses.optional_pricing_enabled` or `course_type=public` with a positive price), creating separate `course_id`-linked invoices at the course price; default supplementary paid courses still use the single LMS access fee. Compulsory school-provided courses and their library materials stay accessible regardless of optional LMS fee status.
  - Access decisions now consider student active status, active/authorised school, same-school published course, grade eligibility and active enrolment in addition to payment status, validity, grace/suspension rules and institutional exemptions. Ineligible courses no longer generate invoices; only verified payments unlock paid access, pending/manual/online submissions remain pending, duplicate provider references and signed callback/idempotency safeguards are preserved, and portal/API invoice actions additionally enforce invoice ownership and school matching.
  - New finance exemption management (`GET/POST /finance/fee-exemptions`, toggle and delete under existing `finance.manage`, sidebar link, audited `finance.fee_exemption_created`/`status_changed`/`deleted`); exemptions are tenant-scoped and never rewrite existing invoices.
  - Module 42 finance reports (`finance.reports`): mutually exclusive revenue breakdown (school fees, LMS access, optional course, registration, other, total), billed/collected/outstanding, discounts/scholarships, active exemptions, collection rate, payment-method and category/grade summaries, refunds summary (pending/approved/rejected), verified daily/monthly/annual transactions, recent receipts and payment history, school summary, and optional admin/instructor revenue-share reporting disabled by default (Finance settings, combined share ≤100% validated, shown only when enabled).
  - School settings, finance settings, fee structures, finance reports, LMS course create/show (optional pricing) and portal course/invoice views expose the new policy and fee states; `GET /api/v1/portal/student/courses` additively returns `lms_fee_status`, `lms_policy` and per-enrollment `access` metadata with no API route additions.

### Tests

- New `tests/Feature/BillingPolicyAndReportingTest.php` (**8 tests / 204 assertions**) covers fee separation, discounts/scholarships/exemptions/effective dates, LMS lifecycle/grace/renewal/suspension/refund policy settings, disabled/future-dated fee and institutional exemptions, independent optional-course pricing and compulsory-material access, account/school/grade/publication/tenant boundaries without invoice creation for ineligible courses, tenant-scoped audited exemption management, revenue/refund/transaction/receipt/revenue-share reports, and settings/policy/revenue-share validation.
- Full suite **351 tests / 10741 assertions** across 61 classes; 390 non-vendor routes (333 web + 54 API v1 + 2 callbacks + 1 CSP report); 30 migrations (27 application + 3 framework), 96 tables, 81 models, 36 factories, 89 permissions, 17 roles and 9 schedules unchanged; `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared; no dependency, config or env changes. Migration verified on SQLite fresh/rollback/re-apply and fresh temp database (30 migrations / 96 tables); CI run 51838485917 passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 58 (2026-12-25)

### Added

- **Parent monitoring portal breadth and guardian boundaries (pass 58)**:
  - New `App\Services\ParentPortalService` aggregates child-scoped assignments (submitted/graded/pending/overdue), LMS learning engagement (course enrolments, lesson completion, quiz attempts), library/e-library resource access and loans, published school announcements, guardian SMS notification history/count, payment obligations/history, timetable sessions and teacher/contact listings.
  - `Portal\ParentPortalController` adds 9 child-scoped GET web routes: `GET /portal/parent/children/{student}/results/report-card` (`portal.parent.report-card`, validated `academic_year_id`/`term_id`, 404 for invalid periods, DomPDF report card), `/timetable` (`portal.parent.timetable`), `/assignments` (`portal.parent.assignments`), `/learning` (`portal.parent.learning`), `/resources` (`portal.parent.resources`), `/payments` (`portal.parent.payments`), `/announcements` (`portal.parent.announcements`), `/teachers` (`portal.parent.teachers`) and `/notifications` (`portal.parent.notifications`). Every child route verifies the guardian-student link, enforces tenant ownership, audits `portal.parent.child_accessed`, and returns 403 for unrelated students or 404 for cross-school/unknown records.
  - Parent portal views add shared navigation and pages for announcements, assignments, attendance history filters, learning, notifications, payments, resources, results, teachers, timetable and child profiles, including server-rendered SVG performance graphs with `role="img"`/`aria-label` and no inline styles/scripts. Parents keep only `messages.use` and `certificates.view` (no `lms.view`), so e-library downloads stay hidden; `LmsMaterial` gains `subject()`/`gradeLevel()` relations.
  - `MessageController@create` safely prefills `GET /messages/create?to=<id>` only when the requested ID is present in `MessageRecipientService::allowedRecipients()`.

### Tests

- New `tests/Feature/ParentPortalExperienceTest.php` (**5 tests / 179 assertions**) covers linked-child academic, attendance, LMS, resource, financial and communication views, attendance/report-card filters, accessible performance graphs, guardian SMS/teacher/oversight listings, authorized message recipient prefill, honest empty states, unrelated-child 403 and cross-school/unknown 404 isolation, parent/student credential separation, invoice ownership and `portal.parent.child_accessed` audit rows.
- Full suite **343 tests / 10490 assertions** across 60 classes; 386 non-vendor routes (329 web + 54 API v1 + 2 callbacks + 1 CSP report); 29 migrations (26 application + 3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles and 9 schedules unchanged; `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared; no migration, dependency, config or env changes. Code commit `eff3a47`; CI run 51838485917 passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 57 (2026-12-25)

### Added

- **Explicit course publication approval and internal messaging recipient restrictions (pass 57)**:
  - New migration `2026_12_25_042212_add_publication_approval_to_courses_table.php` adds nullable `submitted_by`/`approved_by` user foreign keys (null on delete), `submitted_at`, `approved_at` and `publication_note` to `courses`; `Course` adds `submitter()`/`approver()` relations and datetime casts; `CourseFactory` adds `pending()`/`archived()` states.
  - `Lms\CourseController` replaces the direct publish toggle with four workflow endpoints: `POST /lms/courses/{course}/submit` (`lms.courses.submit`, course managers/creators/instructors; draft/archived -> pending, clearing prior approval metadata), `POST .../approve` (`lms.courses.approve`, requires `lms.courses.publish`; pending -> published with approver/time), `POST .../reject` (`lms.courses.reject`, requires `lms.courses.publish`; pending -> draft with required review note up to 1000 chars) and `POST .../unpublish` (`lms.courses.unpublish`, requires `lms.courses.publish`; published -> archived with existing enrollment records kept). Invalid status transitions return an error flash; all actions record audit entries (`lms.course_submitted_for_publication`, `lms.course_publication_approved`, `lms.course_publication_rejected`, `lms.course_unpublished`) and enforce tenant isolation.
  - `AccessControlSeeder` grants `lms.courses.publish` to `principal` and removes it from `instructor` (academic director and wildcard admins retain it); permission catalogue remains 89 permissions / 17 roles, so existing databases should re-run the seeder.
  - Course index adds a status filter and status-aware badge; course show displays submitter/approver metadata, review notes and reviewer-only approve/reject/unpublish controls; create screen copy explains the approval workflow.
  - New `App\Services\MessageRecipientService` scopes active, same-school, non-self message recipients: students can message assigned section/class teachers and enrolled-course instructors; teachers/instructors can message colleagues plus their authorized students and guardians; parents/guardians can message their children's teachers plus oversight staff; `messages.oversight` roles retain school-wide recipient access. `MessageController@create/store` use the allow-list, reject disallowed or inactive same-school recipients while still ignoring cross-school IDs, and messaging create/show views reflect the restrictions.
  - Oversight viewing of a non-participant message thread is now explicitly read-only and audited as `message.thread_oversight_viewed`; only participants can post replies (`authorizeParticipant`), and oversight viewers see a read-only notice instead of the reply form.

### Tests

- New `tests/Feature/CoursePublicationAndMessagingTest.php` (**2 tests / 139 assertions**) covers the full approval/rejection/resubmission/unpublish lifecycle, status guards, creator/instructor submission, reviewer-only permission boundaries, instructor self-approval denial, tenant 404 isolation, audit logs and approval UI, plus role-scoped recipient visibility and store rejection for students/teachers/parents/inactive/cross-school users, school-wide principal oversight, audited read-only oversight viewing, participant-only replies and non-participant denials.
- Full suite **338 tests / 10272 assertions** across 59 classes; 377 non-vendor routes (320 web + 54 API v1 + 2 callbacks + 1 CSP report); 29 migrations (26 application + 3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles and 9 schedules. Migration verified on SQLite with `migrate --force` / `migrate:rollback --step=1` / `migrate --force`; `vendor/bin/pint --dirty --format agent` clean; `view:cache` compiled and cleared. No dependency, config or env changes. Code commit `516ccb3`; CI run 51838485917 passed all four jobs including MariaDB 10.11.

## [Unreleased] - feature pass 56 (2026-12-25)

### Changed

- **Item analysis verification and hardening (pass 56)**:
  - `ExamController` now applies existing section authorization (`authorizeSection`) to `show`, `storeMarks`, `submit`, `approve`, `publish`, `lock`, `storeQuestion`, `destroyQuestion`, `responses`, `storeResponses` and `analysis`, closing missing section boundaries while preserving tenant 404 behavior.
  - Written/essay response marks are validated server-side against each question's maximum (`0` to question marks) before any `StudentResponse` write; invalid or non-numeric marks return structured validation errors and leave rows unchanged.
  - `ItemAnalysisService` now restricts response aggregation to students with an `exam_marks` row, so responses recorded for unmarked students no longer inflate response counts, reduce unanswered counts or skew distractor percentages; absent marks continue to count as zero totals.
  - Exam paper, question, response and analysis authorization behavior is aligned for assigned-section teachers, with cross-section and cross-school denials verified.

### Tests

- New `tests/Feature/ItemAnalysisTest.php` (**5 tests / 137 assertions**) covers response entry and objective auto-scoring, written response storage, descriptive/discrimination/point-biserial calculations, distractor counts/percentages and unanswered counts, the `<4` marked-students warning, absent students and unmarked-student response exclusion, written mark bounds, enrollment validation, teacher section authorization and cross-school 404 isolation.
- Full suite **336 tests / 10131 assertions** across 58 classes; 374 routes; 28 migrations (25 application + 3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles and 9 schedules unchanged; no schema, dependency, config/env or view changes. `vendor/bin/pint --dirty --format agent` clean.

## [Unreleased] - feature pass 55 (2026-12-24)

### Added

- **Zero-dependency browser API client SDK and installable PWA baseline (pass 55)**:
  - New `public/assets/iems-api-client.js` UMD/global `IemsApi` SDK (version `1.0.0`) exposes all 54 OpenAPI operationIds as named prototype methods and through `api.operation(operationId, options)`, with `IemsApi.operations`, `IemsApi.version`, `IemsApi.IemsApiError` and `IemsApi.IemsApi`; constructor options are `baseUrl` (manifest-relative `api/v1/` when a manifest link exists, otherwise `/api/v1`), `token`, `schoolId`, `headers`, `timeout` and `fetch`. `request()`/operations support path parameters (`encodeURIComponent`), sorted query parameters with repeated array values, JSON request bodies, merged per-call headers/token/school overrides, default `Accept: application/json`, `Authorization: Bearer ...` and `X-School-Id`, JSON/text response parsing, `AbortController` timeouts and `IemsApiError` (`name`, `message`, `status`, `body`, `response`) for HTTP, network, timeout, missing path-parameter and unknown-operation failures. `authLogin` stores `data.token`; `authLogout`/`authLogoutAll` clear it.
  - PWA baseline: static `public/manifest.webmanifest` (`IEMS`, relative `start_url`/`scope`, `standalone`, theme/background colors, 192/512 `any` PNG icons, 512 `maskable` icon and `public/assets/pwa/apple-touch-icon.png`), `public/sw.js` precaching only static assets and never API responses or authenticated HTML (same-origin GET assets/vendor cache-first; navigations network-first with `public/offline.html` fallback; non-GET/cross-origin/outside-scope/API requests bypassed; versioned cache cleanup and `skipWaiting`/`clients.claim`), new accessible script-free `public/offline.html`, `resources/views/partials/pwa.blade.php` included by all 7 HTML layouts, and manifest-relative service-worker registration in `public/assets/app.js`. Existing CSP already permits `manifest-src 'self'` and `worker-src 'self'`; service workers require HTTPS or localhost. No offline data writes, offline attendance queue/conflict sync, push notifications or native app wrapper.
- **Accessibility and PDF static-audit fixes (pass 55)**:
  - Added `aria-label="Close"` to all 21 modal `.btn-close` buttons across 10 Blade views.
  - Improved all four PDF templates (`results/pdf/report-card.blade.php`, `results/pdf/transcript.blade.php`, `finance/payments/receipt-pdf.blade.php`, `library/pdf/labels.blade.php`): `lang="en"`, document titles, `@page` print margins, page-break protection, repeating `thead` table headers, `scope="col"`/`scope="row"` headers and WCAG AA text/background contrast colors (`#475569`/`#2563d9`, removing failing `#94a3b8`); no inline styles added.
  - No dependencies, migrations, tables, models, factories, permissions, roles, schedules, routes, config keys or env keys changed; non-vendor routes remain 374 (317 web + 54 API v1 + 2 callbacks + 1 CSP report).

### Tests

- New `tests/Feature/ClientSdkTest.php` (**3 tests / 65 assertions**) verifies the SDK operation table/methods against every OpenAPI operationId, auth/tenant headers, sorted query/path encoding/JSON body, login token storage and logout clearing, error bodies/statuses, unknown operations, missing path parameters and timeouts via Node (skipped when Node is unavailable).
- New `tests/Feature/PwaBaselineTest.php` (**5 tests / 93 assertions**) verifies manifest/icon dimensions and MIME types, service-worker static-only precache and navigation fallback (never caching API/authenticated responses), PWA partial inclusion in all 7 layouts plus rendered metadata/CSP directives, accessible script-free offline page, and `node --check` syntax for SW/app/SDK scripts.
- `tests/Feature/AccessibilityTest.php` is now **17 tests / 1701 assertions** with pass 55 coverage for labelled modal close buttons and PDF template semantics/print rules/WCAG AA contrast ratios.
- Full suite **331 tests / 9994 assertions** across 57 classes; 374 routes; 28 migrations (25 application + 3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles and 9 schedules unchanged.
- CI / repository: pass 55 code commit `df8ffa4` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51639304688` passed all four jobs (`tests` 331/9994 on SQLite, `database` MariaDB 10.11 migrations/seeders + 331/9994, `lint`, `static`). Manual WCAG/PDF audits (K-61/K-40), live SMS/payment/SMTP/off-site credentials (K-01/K-03/K-43/K-52) and real-volume tuning/restore drills remain outstanding.

## [Unreleased] - feature pass 54 (2026-12-24)

### Added

- **OpenAPI 3.1 contract for API v1 (pass 54)**:
  - New `App\Services\OpenApiSpecification` builds an OpenAPI 3.1.0 document (`info.title` `IEMS REST API`, `info.version` `1.0.0`, server `/api/v1`, 14 tags) from registered `api.v1.*` routes and declared operation metadata: sorted paths/operations, unique `operationId`s, path/query parameters, request bodies and `$ref` component schemas/responses, `bearerAuth` (`http`/`bearer`) security (empty `security` for public `openapi.json`, `health` and `auth/login`), `x-route-name`/`x-permission`/`x-tenant-scoped` metadata, `429` on every operation, `401`/`403` on secured routes and `404` where path parameters exist; a route without metadata fails fast with `LogicException`.
  - New `App\Http\Controllers\Api\OpenApiController@show` and public route `GET /api/v1/openapi.json` (`api.v1.openapi`, `throttle:api`, no auth or tenant middleware) serve the document with normal API security headers/CSP.
  - No new dependencies, migrations, tables, models, factories, permissions, roles, schedules, config keys, env keys, views or UI; existing 53 API v1 operations, web routes and payloads are unchanged.

### Tests

- New `tests/Feature/OpenApiSpecificationTest.php` (**5 tests / 1790 assertions**) covers the public endpoint and OpenAPI 3.1 structure, exact coverage of every `api.v1.*` route with matching security/permission/tenant metadata, `$ref` resolution plus unique operationIds/path parameters, and live error/success payload schemas for all 54 operations.
- Full suite **320 tests / 9691 assertions** across 55 classes; 374 non-vendor routes (317 web + 54 API v1 + 2 callbacks + 1 CSP report); 28 migrations (25 application + 3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles and 9 schedules unchanged.
- CI / repository: pass 54 code commit `dc6f0ca` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51546954713` passed all four jobs (`tests` 320/9691 on SQLite, `database` MariaDB 10.11 migrations/seeders + 320/9691, `lint`, `static`).

## [Unreleased] - feature pass 53 (2026-12-24)

### Added

- **Exam paper uploads, Aiken question imports and SCORM 1.2 / H5P learning packages (pass 53)**:
  - New migration `2026_12_24_040600_add_exam_paper_and_lms_packages_tables.php` adds nullable exam-paper metadata columns to `exams` (`paper_path`, `paper_original_name`, `paper_mime_type` 150, `paper_size_bytes`, `paper_uploaded_by` nullable FK to `users` null on delete, `paper_uploaded_at`) and creates `lms_packages` (school/course/lesson cascade FKs with unique `lesson_id`, `package_type` `scorm|h5p`, original name, archive/extract paths, entry point, nullable manifest version, JSON metadata, size, uploader, school+type index) and `lms_package_attempts` (school/package/student cascade FKs, `completion_status` default `not_attempted`, nullable `success_status`, score raw/min/max, lesson location, suspend data, session time, attempt count, started/last-committed/completed timestamps, unique package+student and school+student index). New `LmsPackage` and `LmsPackageAttempt` models/factories plus `Lesson::package()` relation; `Exam`, `Lesson` and `Course` support paper metadata and package cleanup.
  - Exam papers: 3 web routes `POST /exams/{exam}/paper` (`exams.paper.store`, `exams.create`), `GET /exams/{exam}/paper` (`exams.paper.download`, `exams.view`) and `DELETE /exams/{exam}/paper` (`exams.paper.destroy`, `exams.create`) use the existing tenant and section-authorization checks. Uploads use the new `exam_paper` upload profile (`pdf`, `doc`, `docx`, max 20 MB, private local disk under `exams/papers`), validate actual content through `UploadService`/`UploadScanner`, replace old files safely, stream downloads with the stored original name/MIME plus `X-Content-Type-Options: nosniff`, delete stored files on removal, return 404 when absent and audit `exam.paper_uploaded`/`exam.paper_deleted` (old/new paths and metadata).
  - Aiken multiple-choice import: new `App\Services\AikenExamImporter` and `POST /exams/{exam}/questions/import` (`exams.questions.import`, `question_bank.manage`, section authorization) accepting pasted text or a UTF-8 `.txt` upload via the new `exam_aiken` profile (1 MB) and optional per-question marks (`0.5..100`, default 1). Parses Aiken blocks (question text, at least two `A)`/`A.` options, one case-insensitive `ANSWER: X` line, blank-line separation), caps imports at 500 questions, continues existing question numbering, creates `ExamQuestion`/`QuestionOption` rows in one transaction and writes nothing when any structured per-question/line error exists (`question`, `line`, `message`); audits `exam.questions_imported`.
  - SCORM 1.2 and H5P learning packages: 5 authenticated web routes `POST /lms/lessons/{lesson}/package` (`lms.packages.store`, `lms.courses.create`), `DELETE /lms/packages/{package}` (`lms.packages.destroy`, `lms.courses.create`), `GET /lms/packages/{package}/launch` (`lms.packages.launch`, `lms.view` plus enrolled-student or course-manager access), `POST /lms/packages/{package}/progress` (`lms.packages.progress`, `lms.view`, enrolled students only) and the public tokenized asset route `GET /lms/packages/{package}/runtime/{token}/{path?}` (`lms.packages.runtime`). New `App\Services\LmsPackageService` and `App\Http\Controllers\Lms\PackageController` install one package per lesson using new `config/uploads.php` profiles `scorm_package` (`.zip`) and `h5p_package` (`.h5p`, new `h5p` extension) with `allow_active_content` package scanning (HTML/JS/SVG package assets allowed; PHP/server scripts, traversal paths, nested archives, encrypted entries, expansion/entry limits and malware/EICAR signatures blocked); replacements and lesson/course deletion clean up stored archives and extracted files.
  - SCORM 1.2 packages require a root `imsmanifest.xml` with a valid XML manifest (no DOCTYPE/ENTITY), reject SCORM 2004 manifests, resolve an existing launchable resource/entry point inside the archive and extract safely. H5P packages require root `h5p.json` and `content/content.json`, validate transitive `preloadedDependencies`, each library's `library.json`/assets and dependency cycles, topologically order libraries and store `metadata.libraries`/`styles`/`scripts` plus the main library version for server-built `H5PIntegration`.
  - Runtime isolation: launch views render the package in a sandboxed iframe (`sandbox="allow-scripts"`, no `allow-same-origin`) with parent/iframe `postMessage` communication and nonce'd external scripts (`lms-package-player.js`, `scorm-api.js`, `h5p-player.js`, `h5p-bridge.js`, `h5p-runtime.css`). Package runtime assets are authorised by short-lived HMAC tokens bound to package/school/user via `LmsPackageService::issueAccessToken()`/`verifyAccessToken()` and revalidate active user, package course and current manager/enrollment access on every asset request; successful runtime responses use the new `SecurityHeaders` `package_runtime` profile (`frame-ancestors 'self' origin`, `X-Frame-Options: SAMEORIGIN`, relaxed package script/style CSP), while failed runtime requests and all normal pages/API/errors keep strict headers (`X-Frame-Options: DENY`, `frame-ancestors 'none'`). SCORM entry HTML receives `window.IEMS_SCORM_STATE` and a nonce'd `scorm-api.js` `window.API` shim; H5P loads the locally vendored MIT `h5p-standalone` 3.8.2 under `public/vendor/h5p-standalone` (self-hosted, no CDN and no npm/Vite changes) with `window.H5P.externalEmbed`/`preventInit`, `H5PIntegration`, `frame.bundle.js`, library scripts and `H5P.init()`.
  - Honest progress: launch creates/updates a `lms_package_attempts` row per student/package (`attempt_count`/`started_at`), and the progress endpoint validates `source` matches the package type, statuses (`not_attempted|incomplete|completed`, `passed|failed|unknown`), score/location/suspend/session bounds, student enrolment and tenant scope. Progress is recorded only from actual runtime payloads (never faked); passed/failed marks completion, completion timestamps are set and the linked `LessonProgress` row is marked completed only when the attempt is actually completed; progress/launch actions audit `lms.package_launched`/`lms.package_progress` and install/delete audit `lms.package_installed`/`lms.package_deleted`.
  - UI: exam detail adds a labelled private exam-paper panel (upload/replace/download/remove with `data-confirm`) and Aiken import form with structured validation-error display; course lesson package panel supports SCORM/H5P upload/replace/preview/remove; new sandboxed launch view (`resources/views/lms/packages/launch.blade.php`) shows honest preview mode for managers and progress/status for enrolled students; new `resources/views/lms/packages/h5p-runtime.blade.php` standalone H5P shell uses nonce'd scripts and skip/main target. All new controls follow the existing CSP/label/accessibility conventions; no inline Blade handlers or styles.
  - `config/uploads.php` adds `exam_paper`, `exam_aiken`, `scorm_package`, `h5p_package`, the `h5p` extension and package `allow_active_content` scanning support; `UploadScanner::scanPackage()` and `UploadService` support package profiles without changing existing upload profiles. No permission, role, schedule or `.env` changes.

### Tests

- New `tests/Feature/ExamPaperAndAikenImportTest.php` (**7 tests / 166 assertions**) covers exam-paper upload/download/replace/delete lifecycle and audit rows, accepted PDF/DOC/DOCX and rejection of other types, permission/section/tenant boundaries, Aiken parsing/numbering/`.txt` upload, structured errors with zero writes, 500-question cap, UTF-8 validation and import authorization.
- New `tests/Feature/LmsPackagesTest.php` (**9 tests / 572 assertions**) covers SCORM upload/launch/runtime asset delivery/lifecycle, invalid archive cleanup for SCORM/H5P, H5P transitive library ordering and resumable state, malformed H5P manifest/dependency/asset/cycle rejection, token expiry/binding/access revalidation, enrolled-student SCORM progress/completion/LessonProgress, progress payload/role validation, permissions/instructor access/tenant isolation and lesson/course deletion cleanup.
- Full suite **315 tests / 7901 assertions** across 54 classes; 373 non-vendor routes (317 web + 53 API v1 + 2 callbacks + 1 CSP report); 28 migrations (25 application + 3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles, 9 schedules; local MariaDB migration applied, rolled back and re-applied. `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, JS `node --check` clean.
- CI / repository: pass 53 code commit `42e43ee` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51539318724` passed all four jobs (`tests` 315/7901 on SQLite, `database` MariaDB 10.11 migrations/seeders + 315/7901, `lint`, `static`).

## [Unreleased] - maintenance pass 52 (2026-12-23)

### Added

- **Local Abadir Secondary School demo seeder (pass 52)**:
  - New local-only, idempotent `database/seeders/AbadirSecondarySchoolSeeder.php` (guarded against `production`, not registered in `DatabaseSeeder`; run manually with `php artisan db:seed --class=AbadirSecondarySchoolSeeder --no-interaction`). Seeds one school `Abadir Secondary School` (`ABADIR`) through `SchoolProvisioner::register` with an explicit local admin password and local demo accounts `abadir.admin`, `abadir.registrar`, `abadir.finance`, `abadir.librarian`, `abadir.teacher`-`abadir.teacher8`, `abadir.student`/`abadir.student2`, `abadir.parent` (`<username>@abadir.school.test`, password `Abadir@Demo2026`; local demo credentials only, never production secrets). Privileged roles remain subject to mandatory TOTP 2FA enrolment.
  - Seed volumes: 16 users (1 platform admin + 15 school users), 30 students, 8 teachers, 30 guardians, 30 active enrollments, 8 subjects, 6 sections, 48 teacher assignments, 2 fee types, 7 fee structures, 60 invoices, 1 pending payment, 2 LMS categories, 3 courses (`MATH-G9-FREE` published free, `PHY-G10-PAID` paid/published, `ENG-G9-DRAFT` draft), 5 course enrollments, 1 assignment, 2 submissions, 1 quiz, 2 questions, 1 attempt, 2 exams (published Grade 9 Mathematics midterm with 5 marks, 3 questions, 6 responses and 3 approvals; draft Grade 10 Physics class test), 2 attendance sessions / 10 records, 30 timetable sessions, 3 library titles / 7 copies / 2 loans and 3 announcements. Re-running on local MariaDB confirms idempotence with unchanged counts.

### Fixed

- **Seeded-data regressions (pass 52)**:
  - Added the missing `ResultApproval::user()` `BelongsTo` relation; exam detail (`GET /exams/{exam}`) previously returned 500 when approval rows existed (`Call to undefined relationship [user]`). `ExamResultsTest` now asserts approval history/approver rendering (4 tests / 44 assertions).
  - Made analytics/report cache payloads cache-safe (`AnalyticsSummaryService::cacheableData()`/`hydrateCachedData()` store arrays/scalars and rehydrate collections, report finance rows mapped to arrays with `reports/index.blade.php` array access) so database-cache hits work with Laravel 13 `cache.serializable_classes=false`; previously reports/analytics failed with incomplete `Collection` objects. `AnalyticsCachingTest` now covers database-store non-serializable payloads (11 tests / 167 assertions).

### Tests

- Full suite **299 tests / 7145 assertions** across 52 classes; 364 non-vendor routes (308 web + 53 API v1 + 2 callbacks + 1 CSP report); 27 migrations (24 application + 3 framework), 93 tables, 89 permissions, 17 roles, 9 schedules; no route, migration, permission, dependency or config/env changes.
- Seeded MariaDB HTTP smoke checks verified student/parent/teacher/librarian routes (200 with seeded markers), privileged accounts redirected to `/profile/two-factor`, and cross-role denials returned 403 (teacher finance/analytics; librarian finance/announcements).
- CI / repository: pass 52 code commit `cba2ed3` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51397849239` passed all four jobs (`tests` 299/7145 on SQLite, `database` migrations/seeders + 299/7145 on MariaDB 10.11, `lint`, `static`).

## [Unreleased] - hardening pass 51 (2026-12-23)

### Added

- **Explicit finance adjustment ledger records (pass 51)**:
  - New migration `2026_12_23_123141_create_finance_adjustments_table.php` creates `finance_adjustments`: `school_id`/`student_id` (cascade FKs), nullable `academic_year_id`/`fee_type_id`/`invoice_id`/`refund_id`/`scholarship_id` (null on delete; unique `refund_id` and `scholarship_id`), unique `reference_number` (`ADJ-{SCHOOLCODE}-{YYYYMM}-{RANDOM5}`), `source` (`manual|refund|scholarship`), `direction` (`credit|debit`), `amount` (decimal 12,2), `currency` (default `ETB`), `reason`, nullable `recorded_by`/`recorded_at`, timestamps, and `(school_id, student_id)`/`(school_id, source)` indexes. New `App\Models\FinanceAdjustment` model (school scope, sources/directions constants and labels, relations to student/year/fee type/invoice/refund/scholarship/recorder), `FinanceAdjustmentFactory`, and `Refund::adjustment()`/`Scholarship::adjustment()` has-one relations.
  - New `App\Services\FinanceAdjustmentService` records explicit ledger entries only — payments, receipts, refunds, scholarships and invoice balances/status are never mutated. Refund adjustments require a same-school approved refund with no existing adjustment and cap the amount at the approved refund (credit only, deriving student/year/invoice); scholarship adjustments require a same-school active scholarship with no existing adjustment, enforce the fixed `discount_amount` cap when set, accept an optional same-student invoice, derive student/year/fee type and force credit; manual adjustments require a same-school student, explicit credit/debit direction and optional school-scoped year/fee type/same-student invoice. Amounts must be positive up to 100,000,000 with a reason up to 1,000 chars; references, duplicate checks and source locks run in a transaction with `ValidationException` errors.
  - New `App\Http\Controllers\Finance\AdjustmentController` adds 2 web routes: `GET /finance/adjustments` (`finance.adjustments.index`, gated by `finance.view`) with source/direction/search filters, credits/debits/net stats, eligible approved-refund/active-scholarship target lists and the ledger table; `POST /finance/adjustments` (`finance.adjustments.store`, gated by `finance.adjust`) validates inputs and audits `finance.adjustment_recorded`. Cross-school/unlinked records are rejected by validation/service rules; view `resources/views/finance/adjustments/index.blade.php` is CSP-safe and fully labelled with the explicit no-mutation notice and a sidebar Adjustments link.
  - `AccessControlSeeder` adds `finance.adjust` (Record finance adjustment entries) granted to `finance_officer` (plus `school_admin`/`super_admin` via wildcard), raising permissions 88 -> 89 with roles unchanged at 17; no new config/env keys or dependencies.
  - New `tests/Feature/FinanceAdjustmentTest.php` (**4 tests / 157 assertions**) covers permission/validation/tenant boundaries, manual ledger entries leaving invoices/payments untouched, approved-refund credit entries with no payment/receipt/invoice mutation and one-per-refund/refund-cap/cross-tenant rules, active-scholarship fixed-discount caps/invoice ownership with no invoice mutation, plus direct service validation.
  - Full suite **299 tests / 7128 assertions** across 52 classes; 364 non-vendor routes (308 web + 53 API v1 + 2 callbacks + 1 CSP report); 27 migrations (24 application + 3 framework), 93 tables, 89 permissions, 17 roles, 9 schedules; dependencies and config/env keys unchanged.
  - CI / repository: pass 51 code commit `b97744a` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51335504811` passed all four jobs (`tests` 299/7128 on SQLite, `database` migrations/seeders + 299/7128 on MariaDB 10.11, `lint`, `static`).

## [Unreleased] - hardening pass 50 (2026-12-23)

### Added

- **Opt-in scheduled report snapshot delivery (pass 50)**:
  - New migration `2026_12_23_025535_add_delivery_settings_to_report_definitions_table.php` adds nullable `delivery_email` (190), boolean `delivery_offsite` (default false), and nullable `last_delivery_at`/`last_delivery_status` (20)/`last_delivery_error` (500) to `report_definitions`; `ReportDefinition` adds honest delivery labels (`Local only`, `Email: …`, `Off-site upload`), status labels (`sent`/`queued`/`uploaded`/`accepted`/`partial`/`failed`), `hasDelivery()`, `deliveryLabel()` and `deliveryStatusLabel()`.
  - New `App\Services\ReportDeliveryService` delivers a generated local snapshot only when the definition opts in: email attaches the CSV via the existing `EmailNotifier::queueWithAttachment()`/`SendEmailJob`/`EmailManager`/`SchoolNotificationMail` pipeline (attachment preserved across retries; unconfigured `log` mailer records `EmailLog` status `unconfigured` and is not accepted); off-site upload writes `{REPORT_OFFSITE_PATH default reports}/{school_id}/definition-{id}/{filename}` plus a `.sha256` checksum sidecar to the configured `REPORT_OFFSITE_DISK` disk and removes uploaded artifacts on failure. Honest outcomes are `sent` (email sent), `queued` (email queued), `uploaded` (off-site only), `accepted` (both channels accepted), `partial` (one channel failed) and `failed`; each attempt stores `last_delivery_*` and audits `report.delivery_completed`/`report.delivery_partial`/`report.delivery_failed`.
  - `ReportDefinitionController` validates delivery email/offsite settings, trims email addresses, requires both route access and `reports.export` to configure delivery (`reports.custom`-only updates preserve existing delivery settings and are refused with 403 when attempting to set delivery), resets prior delivery state when delivery settings change without clearing a valid snapshot, and clears snapshot plus delivery state on type/filter changes or snapshot failures.
  - `RunScheduledReportsCommand` (`reports:run-scheduled {--school=} {--dry-run}`) now shows delivery configuration in dry-run/table output, delivers scheduled snapshots when configured, leaves manual snapshots local only, reports accepted/failed delivery counts and exits failure on any snapshot or delivery failure. `config/reports.php` and `.env.example` add optional `REPORT_OFFSITE_DISK` (empty default) and `REPORT_OFFSITE_PATH` (default `reports`); custom report views show delivery configuration and last delivery status honestly.
  - New `tests/Feature/ReportDeliveryTest.php` (**3 tests / 133 assertions**) covers delivery permission/validation/preservation boundaries, scheduled email/off-site delivery with audits and statuses, and honest failure cases (unconfigured mailer, missing/failed disk, partial delivery, attachment/checksum cleanup and command failure exit).
  - Full suite **295 tests / 6953 assertions** across 51 classes; 362 non-vendor routes (306 web + 53 API v1 + 2 callbacks + 1 CSP report); 26 migrations (23 application + 3 framework), 92 tables, 88 permissions, 17 roles, 9 schedules; dependencies unchanged; new config key `config/reports.php` and env keys `REPORT_OFFSITE_DISK`/`REPORT_OFFSITE_PATH`.
  - CI / repository: pass 50 code commit `87d17e4` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51234301313` passed all four jobs (`tests` 295/6953 on SQLite, `database` migrations/seeders + 295/6953 on MariaDB 10.11, `lint`, `static`).

## [Unreleased] - hardening pass 49 (2026-12-23)

### Added

- **Custom report builder with saved definitions and local snapshots (pass 49)**:
  - New `report_definitions` table (`2026_12_23_020656_create_report_definitions_table.php`) and `App\Models\ReportDefinition` model/factory: school-scoped `name` (unique per school), `type` (`students|attendance|finance|results`), JSON `filters`, `schedule` (`none|daily|weekly|monthly`), `last_run_at`, `last_status` (`generated|failed`), `last_row_count`, `last_error`, `created_by`/`updated_by`, plus `isDue()` using 1/7/30-day schedule intervals.
  - New `App\Services\ReportBuilderService` validates school-scoped filter values per type (`students`: academic year, grade, section, student status defaulting to active; `attendance`: plus attendance status and date range; `finance`: academic year, category, invoice status; `results`: academic year, grade, section, subject, exam, publication state), normalizes stored filters to keys allowed for the type, describes filters for UI, runs dry-run previews (first 25 rows plus total count, no writes), streams filtered CSV exports in 500-row lazy chunks, and writes/clears local CSV snapshots under `reports/{schoolId}/definition-{id}.csv` (never emailed or uploaded). Snapshot generation/failure audits `report.snapshot_generated`/`report.snapshot_failed` and failed attempts record `last_status=failed`, `last_row_count=0`, `last_error` and remove partial files.
  - New `App\Http\Controllers\ReportDefinitionController` adds 8 web routes: `reports.custom.index` (`GET /reports/custom`, gated by `reports.view`) with create/edit forms and saved list; `reports.custom.store` (`POST`), `reports.custom.update` (`PUT`), `reports.custom.destroy` (`DELETE`), `reports.custom.snapshot` (`POST`, manual local snapshot) gated by `reports.custom`; `reports.custom.preview` (`GET`, dry-run preview); `reports.custom.export` (`GET`, filtered streaming CSV) and `reports.custom.snapshot.download` (`GET`, local snapshot download) gated by `reports.export`. Tenant isolation uses `ensureTenant()` (other-school definitions 404). Names are trimmed and unique per school; updating type/filters clears any previous snapshot and records whether one was cleared in `report.definition_updated`; deleting clears the snapshot and audits `report.definition_deleted`.
  - New `App\Console\Commands\RunScheduledReportsCommand` (`reports:run-scheduled {--school=} {--dry-run}`) processes due scheduled definitions per school (optional school ID or code), supports dry-run listing without snapshots/audits, records failures and returns a failure exit code when any snapshot fails; scheduled daily at 02:45 with `withoutOverlapping()` in `routes/console.php`. Snapshots remain local-only and are never delivered.
  - New `resources/views/reports/custom/index.blade.php` and `preview.blade.php` (CSP-safe, no inline scripts/styles, labelled form controls, `data-confirm` on snapshot/delete actions) and a **Custom reports** link on `resources/views/reports/index.blade.php`; `AccessControlSeeder` adds `reports.custom` (Build and schedule custom reports) granted to `multi_school_admin`, `principal`, `academic_director`, `registrar`, `exam_officer` and `finance_officer` (plus `school_admin`/`super_admin` via wildcard).
  - New `tests/Feature/CustomReportBuilderTest.php` (**4 tests / 228 assertions**) covers permissions/tenant isolation/validation, CRUD/preview/filtered CSV for all four types, snapshot lifecycle with scheduled command dry-run/due/failure/school filter/download, and snapshot invalidation/deletion/audits.
  - Full suite **292 tests / 6818 assertions** across 51 classes; 362 non-vendor routes (306 web + 53 API v1 + 2 callbacks + 1 CSP report); 25 migrations (22 application + 3 framework), 92 tables, 88 permissions, 17 roles, 9 schedules; dependencies and config/env keys unchanged.
  - CI / repository: pass 49 code commit `c33c0c1` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51227228758` passed all four jobs (`tests` 292/6818 on SQLite, `database` migrations/seeders + 292/6818 on MariaDB 10.11, `lint`, `static`).

## [Unreleased] - hardening pass 48 (2026-12-22)

### Added

- **Guardians CSV import wizard (pass 48)**:
  - `App\Services\GuardianImportService` parses CSV headers (strips UTF-8 BOM) and suggests/validates a column mapping for required `student_number` (aliases such as `student_no`/`student_id`/`admission_number`/`student_code`), `full_name` (`guardian_name`/`name`) and `phone` (`mobile`/`guardian_phone`), plus optional `relationship` (default `guardian`), `alt_phone`, `email`, `address`, `language`, `preferred_channel` (`sms`/`email`/`both`, default `sms`), `is_primary` and `is_emergency` (yes/no or 1/0, default false); duplicate mapped fields and missing required fields are rejected.
  - Row validation resolves only active students in the current school, rejects duplicate student+phone rows within the CSV, invalid/over-long phone or alt phone, invalid email, over-long relationship/address/language, and invalid preferred channel or boolean values; temporary state lives on the local disk under `imports/{schoolId}/guardians/{token}.{csv,json}` scoped to school and user with one-day pruning.
  - `App\Http\Controllers\GuardianImportController` adds 6 web routes under the existing `guardians.manage` permission: wizard form (`GET /students/guardians/import`), CSV template (`GET /students/guardians/import/template`), upload analyze (`POST /students/guardians/import/analyze`, existing `student_csv` profile), dry-run preview (`POST /students/guardians/import/preview`, no writes, first 25 rows shown), confirm (`POST /students/guardians/import/confirm`, revalidates preview stage and active student status, links via `StudentAdmissionService::linkGuardian()` in a per-row transaction reusing existing guardians by phone, keeps the first guardian primary, leaves `phone_verified_at` null, audits `guardian.imported` with `school_id` and deletes temp state) and CSV error report (`GET /students/guardians/import/{token}/errors`).
  - New `resources/views/students/guardians-import.blade.php` three-stage wizard (upload, mapping, preview with dry-run counts/errors table, error report download, `data-confirm` import button) with no inline scripts or styles; `resources/views/students/index.blade.php` adds an **Import guardians** button gated by `guardians.manage`.
  - New `tests/Feature/GuardianImportWizardTest.php` (**4 tests / 123 assertions**) covers permission/template/tenant/user/token boundaries, empty upload rejection, duplicate/missing mapping rejection, dry-run no-write preview, error report CSV, confirm guardian reuse/first-primary/unverified phone/audit/state deletion, confirm-before-preview rejection, row validation failures and inactive/cross-school rejection with confirm-time status recheck.
  - Full suite **288 tests / 6566 assertions** across 50 classes; 354 non-vendor routes (298 web + 53 API v1 + 2 callbacks + 1 CSP report); 24 migrations, 91 tables, 87 permissions, 17 roles, 8 schedules, dependencies and config/env keys unchanged.
  - CI / repository: pass 48 code commit `d5190b8` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51122509553` passed all four jobs (`tests` 288/6566 on SQLite, `database` migrations/seeders + 288/6566 on MariaDB 10.11, `lint`, `static`).

## [Unreleased] - hardening pass 47 (2026-12-22)

### Added

- **Exam marks CSV import wizard (pass 47)**:
  - `App\Services\ExamMarkImportService` parses CSV headers (strips UTF-8 BOM), suggests and validates a column mapping for `student_number` (aliases `student_no`/`admission_number`/`admission_no`/`student_code`), `roll_number` (`roll`/`roll_no`), `marks_obtained` (`marks`/`mark`/`score`), `absent` (`is_absent`/`absence`/`absent_flag`) and `remarks` (`remark`/`comment`/`note`), requiring at least one identifier (`student_number` or `roll_number`) and at least one mark field (`marks_obtained` or `absent`); `student_id` is intentionally not accepted.
  - Row validation resolves only active students actively enrolled in the exam's section and school, rejects ambiguous/mismatched roll numbers, duplicate student rows, missing identifiers, invalid yes/no or 1/0 absence flags, absence with marks, present rows without numeric marks in `0..max_marks`, and remarks over 255 characters; temporary state lives on the local disk under `imports/{schoolId}/exam-marks/{token}.{csv,json}` scoped to school, user and exam with one-day pruning.
  - `App\Http\Controllers\ExamMarkImportController` adds 6 web routes under the existing `exams.marks` permission: wizard form (`GET /exams/{exam}/marks/import`), CSV template (`GET /exams/{exam}/marks/import/template`), upload analyze (`POST /exams/{exam}/marks/import/analyze`, existing `student_csv` profile), dry-run preview (`POST /exams/{exam}/marks/import/preview`, no mark writes, first 25 rows shown), confirm (`POST /exams/{exam}/marks/import/confirm`, upserts `exam_marks` on `exam_id` + `student_id`, preserves `entered_by`, sets `updated_by`, writes `remarks`/`is_absent`/null absent marks, audits `exam.marks_imported` and deletes temp state) and CSV error report (`GET /exams/{exam}/marks/import/{token}/errors`); locked or published exams block changes.
  - New `resources/views/exams/marks-import.blade.php` three-stage wizard (upload, mapping, preview with dry-run counts/sample table, error report download, `data-confirm` import button) with no inline scripts or styles; `resources/views/exams/show.blade.php` adds an **Import CSV** link for users with `exams.marks` when marks are editable.
  - New `tests/Feature/ExamMarkImportTest.php` (**4 tests / 109 assertions**) covers permission/tenant/token/exam ownership boundaries, template download, empty upload rejection, mapping validation, dry-run no-write preview, error report CSV, confirm upsert/audit/state deletion, absent/remarks/max-marks/duplicate/mismatch validation and locked/published blocking.
  - Full suite **284 tests / 6437 assertions** across 49 classes; 348 non-vendor routes (292 web + 53 API v1 + 2 callbacks + 1 CSP report); 24 migrations, 91 tables, 87 permissions, 17 roles, 8 schedules, dependencies and config/env keys unchanged.
  - CI / repository: pass 47 code commit `167d3a3` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51117215885` passed all four jobs (`tests` 284/6437 on SQLite, `database` migrations/seeders + 284/6437 on MariaDB 10.11, `lint`, `static`).

## [Unreleased] - hardening pass 46 (2026-12-22)

### Added

- **MariaDB CI database job and portable database backup test (pass 46)**:
  - `.github/workflows/ci.yml` adds a fourth `database` job (`Database (PHP 8.3 · MariaDB 10.11)`) with a `mariadb:10.11` service container (`healthcheck.sh --connect --innodb_initialized`, `DB_CONNECTION=mariadb`, `DB_HOST=127.0.0.1`, `DB_PORT='3306'`, database/user `iems`); it installs PHP dependencies with `pdo_mysql`/`mysqli`, generates the application key, runs `php artisan migrate:fresh --seed --force` and `php artisan migrate:status`, then runs the full `php artisan test --compact` suite against MariaDB.
  - `DatabaseBackupTest::test_in_memory_sqlite_database_cannot_be_backed_up()` now temporarily sets `database.default` to `sqlite` with `:memory:` for the assertion and restores the previous default, so the suite is portable when the test environment targets MariaDB; `DatabaseBackupTest` remains 12 tests / 133 assertions.
  - Local MariaDB verification: on the slow XAMPP MariaDB, `migrate:fresh` timed out after 16 migrations; dropping the partially created `staff_attendance_locks` table, then running `php artisan migrate --force` and `php artisan db:seed --force` completed all 24 migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles.
  - Full suite **280 tests / 6322 assertions** across 48 classes unchanged; 342 routes, 24 migrations, 91 tables, 87 permissions, 17 roles, dependencies, config/env keys and Blade views unchanged.
  - CI / repository: pass 46 code commit `050d9db` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51110008801` passed all four jobs (`tests` 280/6322 on SQLite, `database` migrations/seeders + 280/6322 on MariaDB 10.11, `lint`, `static`).

## [Unreleased] - hardening pass 45 (2026-12-22)

### Changed

- **Contrast-hardened custom palette and WCAG AA regression tests (K-61 narrowed)**:
  - `public/assets/app.css` darkens low-contrast custom colors so normal text, badges, stat icons and control borders meet WCAG AA thresholds: `--iems-accent` `#2f6fed` → `#2563d9` (with matching `--iems-accent-soft` rgba), `--iems-muted` `#64748b` → `#566375`, `.nav-section` `#7f95ab` → `#8fa5ba`, `.stat-icon.green` `#178a52` → `#117a46`, `.stat-icon.amber` `#b57312` → `#8a5708`, `.badge-soft.amber` `#a86a0c` → `#8a5708`, and `.form-control`/`.form-select` border `#d8e0ea` → `#7f8da0`.
  - `AccessibilityTest` expanded from 12/1357 to **14 tests / 1500 assertions** with two contrast regression tests that parse `app.css` variables and rules, compute relative-luminance ratios and assert normal text/status colors ≥4.5:1 (body, muted, accent, primary button hover, sidebar text on both gradient ends, form label, avatar, login brand, six soft badges, five stat icons) and form-control borders ≥3:1 on white and page background.
  - Full suite **280 tests / 6322 assertions** across 48 classes; no routes (342), migrations (24), tables (91), permissions (87), roles (17), dependencies, config/env keys or Blade views changed.
  - K-61 remaining limits: automated checks cover the custom palette hooks only; full manual WCAG 2.1 AA contrast/colour-blind/screen-reader audit and PDF accessibility still remain, as do Bootstrap component states outside `app.css`.
  - CI / repository: pass 45 code commit `11f369d` pushed to `astawus/astu` (`main`); GitHub Actions CI run `51105047369` passed all three jobs (`tests` 280/6322, `lint`, `static`).

## [Unreleased] - hardening pass 44 (2026-12-22)

### Added

- **Cached reports index summary with freshness and refresh controls (F-41 partial, K-63 narrowed)**:
  - `AnalyticsSummaryService` adds `REPORT_CACHE_VERSION = 'v1'`, `reportSummary()` and
    `reportCacheKey()` using key
    `reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
    (or `.year.none.version.{generation}`), sharing `ANALYTICS_CACHE_TTL` (default 300 s; `0`
    disables caching) and the per-school generation bumped by `AnalyticsCacheInvalidator` on
    normal Eloquent writes (18 models). Report summaries return `data`, `computed_at`,
    `cached`, `cache_ttl` and `cache_failed`; cache-store `get`/`put`/`forget` exceptions fall
    back to live computation.
  - `ReportController@index` delegates the index aggregates to `reportSummary()` and passes
    freshness state to `reports/index`; the reports index now shows the computed time,
    cached/live/disabled/unavailable freshness notices, a TTL lag warning and **Refresh now**
    (`?refresh=1`, preserving `academic_year_id`) only when caching is healthy and enabled.
    CSV exports remain streaming live/uncached.
  - `config/analytics.php` and `.env.example` comments now mention reports summary caching;
    no new config or environment keys and no dependency changes.
  - `AnalyticsCachingTest` expanded from 8/106 to **11 tests / 153 assertions** (report index
    cache hit/invalidation and finance-write refresh, report cache-store failure live fallback
    with notice and no Refresh link, report permission denial not populating the report cache,
    plus TTL `0` assertions for reports).
  - Full suite **278 tests / 6179 assertions** across 48 classes; 342 routes unchanged; 24
    migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles
    unchanged.
  - K-63 remaining limits: raw SQL/query-builder bulk writes bypass Eloquent events and can
    lag until TTL/Refresh; CSV exports remain live/uncached by design; real-volume tuning
    remains F-41/F-44.
  - CI / repository: pass 44 code commit `62d32b9` pushed to `astawus/astu` (`main`);
    GitHub Actions CI run `51099384695` passed all three jobs (`tests` 278/6179, `lint`,
    `static`).

## [Unreleased] - hardening pass 43 (2026-12-22)

### Added

- **Scheduled read-only queue health checks and reservation age (F-41/F-44/F-45 partial, K-62 narrowed)**:
  - New `App\Console\Commands\QueueHealthCommand` (`queue:health
    [--json] [--pending-minutes=15] [--failed-threshold=1] [--fail-on-warning]`)
    reads `QueueHealthService::summary()` and reports without running, retrying or
    changing any job. It warns when the oldest ready pending job has waited longer
    than `--pending-minutes`, when a reserved job is older than `retry_after`,
    when failed jobs reach `--failed-threshold`, or when the configured queue or
    failed-job driver cannot be monitored; negative thresholds are rejected. It logs
    warning summaries (`Log::warning`, warning codes only, no payloads), renders JSON
    or text output, and returns a failure exit code only when `--fail-on-warning` is
    passed with warnings present.
  - `QueueHealthService::summary()` now also returns `oldest_reserved_at` (minimum
    `reserved_at` among reserved jobs) in the payload, JSON report and text output.
  - `routes/console.php` schedules `queue:health` every 15 minutes with
    `withoutOverlapping()`; no new env/config keys.
  - Platform > Queue health shows the oldest reservation and the scheduled health
    command details (payload/trace redaction unchanged).
  - `QueueMonitoringTest` expanded from 5/97 to **9 tests / 138 assertions** (healthy
    database queue JSON + schedule assertion, stale pending/stuck reserved warnings
    with `--fail-on-warning` text output, failed-job and unmonitorable-driver
    warnings, invalid threshold rejection, queue page assertions for the oldest
    reservation and `queue:health` hint).
  - Full suite **275 tests / 6132 assertions** across 48 classes; 342 routes
    unchanged; 24 migrations (21 application + 3 framework), 91 tables, 87
    permissions and 17 roles unchanged; no dependency changes.
  - K-62 remaining limits: scheduler-dependent logging does not page or restart a
    worker, there is no Horizon/heartbeat or non-database queue dashboard, and
    real-volume tuning/scaling remain F-41/F-44/F-45.
  - CI / repository: pass 43 code commit `f31c325` pushed to `astawus/astu` (`main`);
    GitHub Actions CI run `51047911646` passed all three jobs (`tests` 275/6132,
    `lint`, `static`).

## [Unreleased] - hardening pass 42 (2026-12-22)

### Added

- **Cached API analytics overview and analytics cache failure-path coverage (F-41 partial, K-63 narrowed)**:
  - `AnalyticsSummaryService` now also caches `GET /api/v1/analytics/overview`
    per school and academic year with `OVERVIEW_CACHE_VERSION = 'v1'` key
    `analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
    (or `.year.none.version.{generation}`), sharing `ANALYTICS_CACHE_TTL` and the
    per-school generation with the web dashboard. `AnalyticsController@overview`
    delegates to the service, accepts optional `?refresh=1`, keeps existing payload
    keys and adds `data.cached` (`data.generated_at` is the payload `computed_at`).
    `ANALYTICS_CACHE_TTL=0` computes live without cache reads/writes; cache-store
    exceptions fall back to live computation.
  - `AnalyticsCacheInvalidator` adds `Course` to its `saved`/`deleted` listeners
    (now 18 models) because the overview counts published courses.
  - `AnalyticsCachingTest` expanded from 5/54 to **8 tests / 106 assertions**
    (adds API overview cache hit, `?refresh=1`, cross-write invalidation, `Course`
    invalidation and cache-store failure fallback; the shared failing-cache test
    helper covers web cache-store failure fallback, invalidation write failure
    ignored, and API fallback).
  - Full suite **271 tests / 6091 assertions** across 48 classes; 342 routes, 24
    migrations (21 application + 3 framework), 91 tables, 87 permissions, 17 roles
    and dependencies unchanged; no new config/env keys.
  - F-41/K-63 remaining limits: raw SQL/query-builder bulk writes bypass Eloquent
    events and can lag until TTL expiry or Refresh; report surfaces remain
    live/uncached; real-volume tuning and worker supervision remain open.
  - CI / repository: pass 42 code commit `88ea23a` pushed to `astawus/astu` (`main`);
    GitHub Actions CI run `51006331792` passed all three jobs (`tests` 271/6091,
    `lint`, `static`).

## [Unreleased] - hardening pass 41 (2026-12-22)

### Added

- **Event-driven analytics dashboard cache invalidation (F-41 partial, K-63 narrowed)**:
  - New `App\Services\Analytics\AnalyticsCacheInvalidator` registers `saved`/`deleted`
    Eloquent listeners on the 17 models whose writes affect dashboard aggregates
    (academic years, assignment submissions, attendance records/sessions, course
    enrolments, exams, exam marks, grade levels, invoices, lesson progress, payments,
    quiz attempts, sections, students, student enrolments, subjects and teachers) and
    calls `AnalyticsSummaryService::invalidateSchool()` with the record's `school_id`.
  - `AnalyticsSummaryService` now stores a per-school cache generation in
    `analytics.summary.version.school.{schoolId}` (a UUID written with `Cache::forever`
    when caching is enabled) and includes it in the cache key:
    `analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
    (or `.year.none.version.{generation}`). Normal Eloquent writes therefore make the
    next dashboard request recompute live instead of waiting for the TTL, while other
    schools keep their cached summaries. Old-generation entries become unreachable and
    expire by TTL; invalidation is skipped when `ANALYTICS_CACHE_TTL=0`, and cache-store
    `get`/`put`/`forget`/`forever` exceptions still fall back to live computation/TTL
    expiry.
  - `AnalyticsCachingTest` expanded from 4/37 to **5 tests / 54 assertions** (adds
    write-triggered recomputation and cross-school invalidation isolation); full suite
    **268 tests / 6039 assertions** across 48 classes; 342 routes, 24 migrations (21
    application + 3 framework), 91 tables, 87 permissions, 17 roles and dependencies
    unchanged; no new config/env keys (reuses `ANALYTICS_CACHE_TTL`).
  - F-41/K-63 remaining limits: raw SQL or query-builder bulk writes bypass model events
    and can lag until TTL expiry or Refresh; `/api/v1/analytics/overview` and reports
    remain live/uncached; cache-store/invalidation failure fallbacks have no dedicated
    automated tests; real-volume tuning/worker supervision remain open.
  - CI / repository: pass 41 code commit `6c08d9e` pushed to `astawus/astu` (`main`);
    GitHub Actions CI run `51000417134` passed all three jobs (`tests` 268/6039, `lint`,
    `static`).

## [Unreleased] - hardening pass 40 (2026-12-22)

### Added

- **Analytics dashboard aggregate caching with explicit freshness and refresh (F-41 partial)**:
  - New `App\Services\Analytics\AnalyticsSummaryService` caches Monitoring & Evaluation
    dashboard aggregates per school and academic year with key
    `analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}`
    (or `.year.none` when no academic year is selected)
    (`CACHE_VERSION = 'v1'`). It computes enrolment by grade/gender, monthly attendance rate,
    published subject averages, finance by category, LMS counts, at-risk students and
    indicators on a miss, stores data with a `computed_at` timestamp, and returns cached
    data with its original computed time on a hit.
  - New `config/analytics.php` reads `ANALYTICS_CACHE_TTL` (seconds, default `300`;
    `0` disables caching and always computes live). `.env.example` adds a commented
    optional `ANALYTICS_CACHE_TTL=300` entry.
  - `AnalyticsController@index` now consumes `AnalyticsSummaryService` and passes
    computed-at/cached/cache-disabled/cache-failure metadata to the view. The web-only
    `/analytics` dashboard shows the computed time, whether the result was cached, and a
    **Refresh now** link (`?refresh=1`, preserving `academic_year_id`) that forgets the key
    and recomputes. Cache-store `get`/`put`/`forget` exceptions fall back to live
    computation with a visible "Analytics cache unavailable" notice instead of failing the
    request. The dashboard tables render array rows and add no inline scripts or styles.
  - New `AnalyticsCachingTest` (4 tests / 37 assertions) covers cache hit plus Refresh
    recomputation, `ANALYTICS_CACHE_TTL=0` disabling caching, per-school/per-year key
    isolation, and permission denial not populating the cache. `QueryEfficiencyTest` now
    requests `refresh=1` so its steady-state query-count assertions run against a live
    compute.
  - Full suite **267 tests / 6022 assertions** across 47 classes; **342 routes** (286 web +
    53 API v1 + 2 callbacks + 1 CSP report), 24 migrations (21 application + 3 framework),
    91 tables, **87 permissions**, 17 roles and dependencies unchanged. `AccessibilityTest`
    12/1357; `SecurityHeadersTest` 13/429; `ApiV1Test` 16/161.
  - F-41 remains partial: only the web dashboard aggregates are cached; `/api/v1/analytics/overview`
    and report surfaces stay live/uncached. The TTL cache is not event-invalidated, so
    cached dashboard data can lag behind writes for up to `ANALYTICS_CACHE_TTL` seconds unless
    Refresh is used; cache-store failure fallback is implemented but has no dedicated test.
    Recorded as K-63.
  - CI / repository: pass 40 code commit `2fb729f` pushed to `astawus/astu` (`main`);
    GitHub Actions CI run `50970079785` passed all three jobs (`tests` 267/6022, `lint`,
    `static`).

## [Unreleased] - hardening pass 39 (2026-12-21)

### Added

- **Platform queue health monitoring and failed-job controls (F-41/F-44/F-45 partial)**:
  - New `App\Services\Queue\QueueHealthService` reads the configured queue connection
    (`config('queue.default')`) and failed-job driver (`config('queue.failed.driver')`).
    For the `database` queue it reports ready pending, reserved/in-progress and delayed
    counts plus the oldest waiting job timestamp from the existing `jobs` table; for
    `database-uuids` it reports the failed count, latest failure time and the 50 most
    recent failed jobs from the existing `failed_jobs` table. Failed-job rows expose only
    the job class/display name, queue, connection, failure time and the first line of the
    exception (sanitised to UTF-8 and truncated to 180 characters); raw payloads and full
    stack traces are never rendered. Non-database queue connections and unsupported
    failed-job drivers are reported honestly with `n/a` counts.
  - New `Platform\QueueController` and `resources/views/platform/queue/index.blade.php`
    at Platform > Queue health with `database-queues`/failed-driver warnings, oldest
    waiting and latest failure times, an empty state and confirm-guarded Retry/Forget
    forms. Three new web routes: `GET /platform/queue` (`platform.queue.index`),
    `POST /platform/queue/{uuid}/retry` (`platform.queue.retry`) and
    `POST /platform/queue/{uuid}/forget` (`platform.queue.forget`), all under the new
    `platform.queue.manage` permission.
  - Retry pushes the stored payload back onto its own configured connection and queue with
    `attempts` reset to 0 (an already-expired `retryUntil` deadline is cleared so the job
    is governed by `maxTries` instead of failing again immediately), then deletes the
    failed row. Invalid JSON, unknown connections, `sync` connections and push failures
    leave the failed record untouched. Forget deletes only the failed-job record. Unknown
    UUIDs return 404; successful actions audit `system.queue_job_retried` and
    `system.queue_job_forgotten` with `uuid`/`connection`/`queue`/`job` only. The screen
    states that a queue worker must be running for requeued jobs to execute and that
    retries do not guarantee delivery or completion.
  - New `platform.queue.manage` permission in `AccessControlSeeder` (Platform group),
    granted to `super_admin` (wildcard) and `multi_school_admin` (`platform.*`); school
    roles remain excluded. Sidebar Platform navigation adds Queue health.
  - New `QueueMonitoringTest` (5 tests / 97 assertions) covering permission guards for
    school roles, database queue counts and failed-job listing sanitisation, honest
    non-database/unsupported-driver reporting, retry payload/attempts/expired-`retryUntil`
    behaviour, rejection paths, 404s, forget deletion and audit contents.
  - Full suite **263 tests / 5985 assertions** across 46 classes; **342 routes** (286 web +
    53 API v1 + 2 callbacks + 1 CSP report); 24 migrations (21 application + 3 framework)
    and 91 tables unchanged, **87 permissions**, 17 roles; no migrations, tables or
    dependency changes. `jobs`/`failed_jobs` tables already existed.
  - F-41/F-44/F-45 narrow to worker supervision, Redis/SQS/Horizon queue scaling and
    real-volume workload tuning; queue health and failed-job controls now exist for the
    database queue.
  - CI / repository: pass 39 code commit `419b686` pushed to `astawus/astu` (`main`);
    GitHub Actions CI run `50873345536` passed all three jobs (`tests` 263/5985, `lint`,
    `static`).

## [Unreleased] - hardening pass 38 (2026-12-21)

### Added

- **Library replacement fees and daily overdue accrual (K-55 narrowed)**:
  - Migration `2026_12_21_180700_add_replacement_fee_and_daily_accrual_to_library_tables.php`
    adds `library_titles.replacement_fee` (`decimal(10,2)` default 0),
    `library_titles.accrue_fines_daily` (boolean default false) and
    `library_loans.accrued_fine_days` (unsigned smallint default 0), with rollback.
  - `LibraryTitle` exposes/casts the new fields; `CatalogueController@storeTitle` validates
    `replacement_fee` (0-100000) and `accrue_fines_daily`; catalogue and circulation views
    show the settings and accrual state. `LibraryTitleResource` adds `replacement_fee`/
    `accrue_fines_daily`; `LibraryLoanResource` adds `accrued_fine_days`.
  - `LibraryService::syncFineInvoice()` reuses one `library_fine` invoice per loan, updating
    amount/description in place and recalculating from verified payments only. Lost-copy
    closure adds the title's `replacement_fee`; descriptions include overdue days,
    replacement fee and trigger (`copy marked lost` or `daily accrual`). Existing verified
    payments are preserved and invoices remain unpaid/partial until manual finance
    verification.
  - `AccrueLibraryFinesCommand` (`library:accrue-fines [--school=<id|code>] [--dry-run]`,
    scheduled daily at 02:00 with `withoutOverlapping()`) calls
    `LibraryService::accrueOverdueFines()` for active borrowed overdue loans of titles with
    `accrue_fines_daily=true`, skips loans whose `accrued_fine_days` already covers the
    current overdue days, writes nothing in dry-run, locks loans transactionally, updates
    loan fine fields/`accrued_fine_days` and audits `library.fine_accrued`; an unknown
    `--school` fails honestly.
  - Expanded `LibraryCatalogueAndLendingTest` from 8/438 to **10 tests / 525 assertions**
    (title settings, dry-run/school errors, tenant/title-flag filtering, daily invoice
    creation/idempotency, verified-payment preservation and partial recalculation, audit,
    lost-copy replacement fee reusing the same invoice/description). Full suite
    **258 tests / 5883 assertions** across 45 classes; **339 routes** unchanged (283 web +
    53 API v1 + 2 callbacks + 1 CSP report); **24 migrations** (21 application + 3
    framework), 91 tables, 86 permissions, 17 roles; no routes, permissions, roles, tables
    or dependencies changed. `ApiV1Test` 16/161; `AccessibilityTest` 12/1352;
    `SecurityHeadersTest` 13/427.
  - K-55 narrows to a mutable one-invoice-per-loan model, manual-only finance verification
    (no payment collection/providers/callbacks) and scheduler-dependent accrual.
  - CI / repository: pass 38 code commit `3970c8d` pushed to `astawus/astu` (`main`);
    GitHub Actions CI run `50868129766` passed all three jobs (`tests` 258/5883, `lint`,
    `static`).

### Changed

- `LibraryService` constructor now receives `FinanceService`; lost-copy flashes show a
  late-fine + replacement-fee breakdown and both controllers audit created vs updated fine
  invoices. `LibraryTitleFactory` defaults `replacement_fee` to 0 and `accrue_fines_daily`
  to false, preserving existing fine expectations.

## [Unreleased] - hardening pass 37 (2026-12-21)

### Added

- **Read-only library API and portal loan listing (K-55 narrowed)**:
  - New `Api\LibraryController` with `GET /api/v1/library/titles` and
    `GET /api/v1/library/titles/{title}` (`lms.view`; filters `q`, `category`,
    `available_only`; pagination default 15, max 100; copy counts), and
    `GET /api/v1/library/loans` and `GET /api/v1/library/loans/{loan}`
    (`library.loans.manage`; filters `status`, `student_id`, `overdue`, `q`; pagination
    default 15, max 100). Cross-school route-bound records return `404`.
  - New `LibraryTitleResource`, `LibraryCopyResource` and `LibraryLoanResource`; loan
    payloads expose computed `is_overdue`, `days_overdue`, `estimated_fine` and
    `can_renew` plus `renewal_count`/`max_renews`, copy/title and student summaries, staff
    actors and a read-only linked `fine_invoice` (category `library_fine`, status preserved).
  - New portal endpoints `GET /api/v1/portal/student/library-loans` and
    `GET /api/v1/portal/parent/children/{student}/library-loans` returning the owned
    student's loans (newest first, `per_page` default 20 max 100, optional
    `status=borrowed|returned|lost`) with a `summary` of active/overdue counts and
    estimated fine total. Ownership failures return `403`; cross-school child records
    return `404`.
  - Expanded `LibraryCatalogueAndLendingTest` from 6/262 to **8 tests / 438 assertions**
    (role/permission and tenant isolation, filters/pagination/filtered counts, computed
    overdue/fine/renew values, portal ownership and linked-child checks, platform-admin
    school context, no invoice mutation). Full suite **256 tests / 5794 assertions**
    across 45 classes; **339 routes** (283 web + 53 API v1 + 2 callbacks + 1 CSP report);
    23 migrations (20 application + 3 framework), 91 tables, 86 permissions, 17 roles;
    no migrations, tables, views or dependencies changed. `AccessibilityTest` 12/1352;
    `SecurityHeadersTest` 13/427; `ApiV1Test` 16/161.
  - K-55 narrows to no replacement-price charge for lost copies and no daily overdue fine
    accrual while overdue.

- CI / repository: pass 37 code commit `46cdf46` pushed to `astawus/astu` (`main`);
  GitHub Actions CI run `50715632889` passed all three jobs (`tests` 256/5794, `lint`,
  `static`).

## [Unreleased] - hardening pass 36 (2026-12-21)

### Added

- **Physical library renewals, copy status lifecycle and PDF label sheets (K-55 narrowed)**:
  - Migration `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables.php` adds
    `library_titles.max_renews` (unsigned smallint default 2), `library_loans.renewal_count`
    (unsigned smallint default 0), `library_loans.last_renewed_at`, `library_loans.lost_at`
    and `library_loans.lost_by` (nullable FK to `users`, null on delete), with full rollback.
  - `LibraryTitle` exposes/casts `max_renews` (0-10 validated in the title form);
    `LibraryLoan` adds `STATUS_LOST`, renewal/lost casts and the `lostReporter()` relation,
    `statusLabel()` and `canRenew()`. `LibraryCopy::MANUAL_STATUSES` lists staff-settable
    statuses (`available`, `lost`, `damaged`, `withdrawn`); `on_loan` stays circulation-managed.
  - `LibraryService::renewLoan()` transactionally renews active, non-overdue loans while
    `renewal_count < max_renews`, extending `due_date` from the current due date by the title
    `loan_days`, incrementing `renewal_count` and setting `last_renewed_at`; overdue, returned
    and lost loans and exhausted limits are rejected with `loan` validation errors.
  - `LibraryService::updateCopyStatus()` transitions manual copy statuses, rejects direct
    `on_loan`, requires a return before `damaged`/`withdrawn` on an on-loan copy, and lets an
    on-loan copy be marked `lost`: the active loan closes as `lost` with `lost_at`/`lost_by`
    and an unpaid `library_fine` invoice is created only for overdue days (no invented
    replacement fee). A lost copy can be restored to `available` when no active loan exists.
  - New web routes: `POST /library/loans/{loan}/renew` (`library.loans.renew`,
    `library.loans.manage`), `POST /library/copies/{copy}/status` (`library.copies.status`,
    `library.catalogue.manage`) and `GET /library/labels` (`library.labels.pdf`,
    `library.catalogue.manage`, all copies or a `title_id` filter) returning a DomPDF A4
    Code 128B barcode + QR label sheet. `library/pdf` is excluded from the CSP style scan
    like other PDF/email templates. Catalogue/circulation/label views show renew and status
    controls, label-sheet links and recent lost loans; the sidebar catalogue active state
    covers `library.labels.*`.
  - `LibraryCatalogueAndLendingTest` expanded from 3/169 to **6 tests / 262 assertions**
    (renewal limits/overdue/tenant scope, copy status transitions and lost-loan fine
    workflow, PDF label sheet/tenant 403/404); `AccessibilityTest` is 12/1352 (new labelled
    controls); `SecurityHeadersTest` remains 13/427. Full suite **254 tests / 5618
    assertions** across 45 classes; **333 routes** (283 web + 47 API v1 + 2 callbacks + 1 CSP
    report); **23 migrations** (20 application + 3 framework); 91 tables; 86 permissions; 17
    roles; no new dependencies. Migration verified on SQLite (`migrate:fresh`,
    `migrate:rollback --step=1`, `migrate`); local MariaDB was not running during this pass.

- CI / repository: pass 36 code commit `f059ec4` pushed to `astawus/astu` (`main`); GitHub
  Actions CI run `50712169627` passed all three jobs (`tests` 254/5618, `lint`, `static`).

## [Unreleased] - hardening pass 35 (2026-12-20)

### Changed

- **API token expiry, `api`-ability enforcement and scheduled pruning**:
  - `config/sanctum.php` reads `SANCTUM_TOKEN_EXPIRATION` (minutes, default `43200` = 30
    days; `0` disables) into `sanctum.expiration`. `Api\AuthController::login` computes the
    explicit expiry, issues login tokens with the `api` ability and returns `expires_at` in
    the login JSON; the token list already reports `expires_at`. Tokens issued before the
    change with no `expires_at` remain subject to Sanctum's configured expiration window.
  - `bootstrap/app.php` registers Sanctum's `CheckAbilities` middleware as the `abilities`
    alias, and `routes/api.php` applies `abilities:api` to the authenticated `/api/v1`
    group (after `auth:sanctum`). Tokens without the `api` ability receive `403`; expired or
    revoked tokens receive `401`. Ability checks never replace role permissions or tenant
    isolation; tests using `Sanctum::actingAs()` now pass `['api']`.
  - `routes/console.php` schedules `sanctum:prune-expired --hours=24` daily at 02:30 to
    remove tokens expired for more than a day while retaining active tokens. `.env.example`
    documents `SANCTUM_TOKEN_EXPIRATION=43200`.
  - Expanded `ApiV1Test` from 13 tests / 150 assertions to **16 tests / 161 assertions**
    (ability rejection, expired-token rejection and pruning, login-issued expiry). Full
    suite **251 tests / 5521 assertions** across 45 classes; no routes, permissions, roles,
    migrations, tables, views or dependencies changed (330 routes: 280 web + 47 API v1 + 2
    callbacks + 1 CSP report; 86 permissions; 17 roles; 22 migrations: 19 application + 3
    framework; 91 tables).

- CI / repository: pass 35 code commit `3f2fbd6` pushed to `astawus/astu` (`main`); GitHub
  Actions CI run `50658525786` passed all three jobs (`tests` 251/5521, `lint`, `static`).

## [Unreleased] - hardening pass 34 (2026-12-20)

### Changed

- **CSP report-only rollout and trusted proxy HTTPS detection (K-59 narrowed)**:
  - `config/security.php` adds `csp.report_only` from `CSP_REPORT_ONLY` (default false).
    `SecurityHeaders::apply()` clears any previous CSP header and emits
    `Content-Security-Policy-Report-Only` with the same policy, nonce and
    `report-uri`/`report-to` directives when report-only is enabled, otherwise
    `Content-Security-Policy`; `Reporting-Endpoints` is still sent and exception-rendered
    responses follow the same setting. Added `SecurityHeaders::reportOnly()`.
  - New `config/trustedproxy.php` reads `TRUSTED_PROXIES` (comma-separated proxy IPs;
    empty means none) into Laravel's global `TrustProxies` middleware. A configured proxy
    forwarding `X-Forwarded-Proto: https` makes the request HTTPS so HSTS is emitted;
    spoofed forwarded headers from untrusted peers are ignored. `.env.example` documents
    both optional variables as comments.
  - Expanded `SecurityHeadersTest` from 11 tests / 396 assertions to
    **13 tests / 427 assertions** (report-only header with full policy/no enforcing header
    on normal and 404 error responses; trusted-proxy HTTPS HSTS vs untrusted spoofed and
    unconfigured proxy). Full suite **248 tests / 5510 assertions** across 45 classes; no
    routes, permissions, roles, migrations, tables, views or dependencies changed (330
    routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report; 86 permissions; 17 roles; 22
    migrations: 19 application + 3 framework; 91 tables). K-59 narrowed to reverse-proxy
    configuration, JS progressive enhancement, output escaping and the unauthenticated
    throttled log-only collector.

- CI / repository: pass 34 code commit `f881fd9` pushed to `astawus/astu` (`main`); GitHub
  Actions CI run `50650219102` passed all three jobs (`tests` 248/5510, `lint`, `static`).

## [Unreleased] - hardening pass 33 (2026-12-20)

### Changed

- **Database backup off-site copies (K-60 narrowed)**:
  - Added `App\Services\Backup\BackupOffsiteUploader`, shared by `db:backup` and
    `backup:files`: it streams the local archive and then its `.sha256` sidecar to the
    configured `BACKUP_OFFSITE_DISK`, checks `put()` results and removes any partial remote
    archive/sidecar pair on failure while preserving the original exception.
  - `db:backup` now accepts `--no-offsite` and, after local creation/pruning/audit, uploads
    the encrypted or plain dump and sidecar under new `backup.offsite.database_path`
    (`BACKUP_OFFSITE_DATABASE_PATH`, default `backups/database`). Success audits
    `system.backup_uploaded` (`file`, `disk`, `remote`); failure audits
    `system.backup_offsite_failed` (`file`, `error`), exits non-zero and keeps the local
    backup. `backup:files` uses the shared uploader while keeping
    `BACKUP_OFFSITE_PATH`/`system.files_backup_uploaded` behavior.
  - Expanded `DatabaseBackupTest` from 9 tests / 102 assertions to
    **12 tests / 133 assertions** (encrypted dump + sidecar uploaded with matching
    content/hash and audit; `--no-offsite` skips; missing-disk failure preserves the local
    backup and audits failure). Full suite **246 tests / 5479 assertions** across 45
    classes; no routes, permissions, roles, migrations, tables, views or dependencies
    changed (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report; 86 permissions;
    17 roles; 22 migrations: 19 application + 3 framework; 91 tables). K-60 narrowed:
    off-site upload covers both backup commands; remaining limits are legacy `IEMSENC1`
    authentication, key loss, manual database restore and an unverified real remote bucket
    (K-43).

- CI / repository: pass 33 code commit `45e8445` pushed to `astawus/astu` (`main`); GitHub
  Actions CI run `50648276792` passed all three jobs (`tests` 246/5479, `lint`, `static`).

## [Unreleased] - hardening pass 32 (2026-12-20)

### Changed

- **CSP violation report collection (K-59 narrowed)**:
  - `App\Http\Middleware\SecurityHeaders` now appends `report-uri /security/csp-report` and
    `report-to csp-endpoint` to the Content Security Policy and sends
    `Reporting-Endpoints: csp-endpoint="/security/csp-report"` on every response, including
    exception responses. New `config/security.php` holds the path, group, per-IP report limit
    (60/min), body cap (65536 bytes), batch cap (20 entries) and log channel (`csp`).
  - Added `POST /security/csp-report` (named `security.csp-report`) in `bootstrap/app.php`
    outside the web and API groups, so it has no session, CSRF or tenant context, throttled
    by the named `csp-reports` limiter. `CspReportService` accepts legacy
    `application/csp-report` objects and `application/reports+json` batches, ignores non-CSP
    report types, rejects unsupported content types (415), malformed payloads (400) and
    bodies over the cap or batches over 20 entries (413), control-character-strips and
    length-caps whitelisted fields, logs `csp.violation` to the dedicated daily `csp` channel
    (`storage/logs/csp-YYYY-MM-DD.log`, warning level, 14 files) and writes no database rows
    or audits (204).
  - Expanded `SecurityHeadersTest` from 7 tests / 329 assertions to
    **11 tests / 396 assertions** (report directives/header, sanitised legacy logging,
    Reporting API batch filtering, malformed/oversized/excessive rejection and per-IP
    throttling). Full suite **243 tests / 5448 assertions** across 45 classes; 1 new route
    (330 routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report); no permissions, roles,
    migrations, tables, views or dependencies changed (86 permissions; 17 roles; 22
    migrations: 19 application + 3 framework; 91 tables). K-59 narrowed: there is no
    report-only rollout, HSTS still depends on app-visible HTTPS, CSP does not replace output
    escaping and the unauthenticated collector is throttled/validated/log-only.

- CI / repository: pass 32 code commit `cad488c` pushed to `astawus/astu` (`main`); GitHub
  Actions CI run `50603673797` passed all three jobs (`tests` 243/5448, `lint`, `static`).

## [Unreleased] - hardening pass 31 (2026-12-20)

### Changed

- **ZIP/Office archive entry scanning (K-58 narrowed)**:
  - `App\Services\UploadScanner` now detects ZIP containers (including `docx`/`pptx`/`xlsx`
    Office Open XML uploads) by magic bytes, opens them with `ZipArchive` and fails closed
    if an archive cannot be inspected. Entry counts and total uncompressed size are bounded
    by new `config/uploads.php` limits `max_archive_entries` (default 1000) and
    `max_archive_uncompressed_kb` (default 102400, 100 MiB), checked against both declared
    entry sizes and actual streamed decompressed bytes.
  - Encrypted entries, nested ZIP archives, unsafe entry paths (absolute/drive paths,
    `.`/`..`/empty segments, backslashes, control characters) and blocked
    script/executable entry extensions/segments are rejected. Every decompressed entry is
    streamed in 64 KB chunks and scanned for the EICAR test signature and `<?php`/`<?=`
    script tags; scanner blocks are audited as `security.upload_blocked` with the specific
    reason. The optional external scanner (`UPLOAD_SCANNER_COMMAND`) still runs afterwards
    and fails closed.
  - Expanded `FileUploadSafetyTest` from 6 tests / 87 assertions to
    **8 tests / 121 assertions** (compressed archive script/EICAR detection after
    decompression, blocked entry extensions, traversal paths, nested archives, clean
    ZIP/Word acceptance, infected Word rejection, entry-count/expansion limits and audit
    reasons). Full suite **239 tests / 5381 assertions** across 45 classes; no routes,
    permissions, roles, migrations, tables, views or dependencies changed (329 routes: 280
    web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 22 migrations: 19 application
    + 3 framework; 91 tables). K-58 narrowed: archive entries are decompressed/scanned with
    limits and nested/encrypted entries rejected; remaining limits are no bundled antivirus
    engine, heuristic/signature detection, legacy Office OLE-sharing formats, public logos
    and optional external scanning.

- CI / repository: pass 31 code commits `0692b35` (feature) and `8538545` (compressed-entry
  tests) pushed to `astawus/astu` (`main`); GitHub Actions CI run `50601597981` passed all
  three jobs (`tests` 239/5381, `lint`, `static`).

## [Unreleased] - hardening pass 30 (2026-12-20)

### Changed

- **Audit CSV export row cap and cursor paging (K-57 partial)**:
  - `config/audit.php` adds `export_max_rows` from `AUDIT_EXPORT_MAX_ROWS` (default
    10000, floored at 1) and `.env.example` documents it. `GET /audit/export` accepts
    optional `limit` (`1..cap`, validated) and `after_id` (integer >= 0) alongside the
    existing filters, bounds the snapshot to the highest matching id computed before
    writing `audit.exported`, streams at most `limit` rows ordered by id, and returns
    `X-IEMS-Export-Limit`, `X-IEMS-Export-Truncated` and (only when truncated)
    `X-IEMS-Export-Next-After-Id`. The `audit.exported` audit values now record `limit`,
    `after_id`, `truncated` and `next_after_id`.
  - The audit screen note displays the configured per-file row cap and explains narrowing
    filters or following `X-IEMS-Export-Next-After-Id` with `after_id`.
  - Expanded `AuditLogExportAndRetentionTest` from 6 tests / 61 assertions to
    **8 tests / 117 assertions** (row cap, truncation headers, three-page cursor export
    without duplicates/omissions, audit values, `limit` override/validation, configuration
    floor and screen cap note). Full suite **237 tests / 5347 assertions** across 45
    classes; no routes, permissions, roles, migrations, tables or dependencies
    changed (329 routes: 280 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 22
    migrations: 19 application + 3 framework; 91 tables). K-57 narrowed: exports are now
    row-capped with cursor paging; remaining limits are prefix-based formula neutralisation,
    destructive/scheduler-dependent pruning and backup-dependent recovery.

- CI / repository: pass 30 commit `e6ec4bb` pushed to `astawus/astu` (`main`);
  GitHub Actions CI run `50599589835` passed all three jobs (`tests` 237/5347, `lint`,
  `static`).

## [Unreleased] - hardening pass 29 (2026-12-20)

### Changed

- **Two-factor recovery-code regeneration (K-56 narrowed)**:
  - Added `TwoFactorService::regenerateRecoveryCodes(User $user)` to replace the account's
    8 bcrypt-hashed recovery codes in the encrypted `users.two_factor_recovery_codes` column
    and return the one-time plaintext set; previous recovery codes stop working immediately
    and the TOTP secret is unchanged.
  - Added authenticated profile route `POST /profile/two-factor/recovery-codes`
    (`profile.two-factor.recovery-codes`) requiring the current password plus a valid TOTP
    or remaining recovery code, throttled at 5 failed attempts/60 s per user+IP
    (`two-factor-regenerate:`), refusing accounts without enabled 2FA, flashing the new
    codes once, and auditing `auth.two_factor_recovery_codes_regenerated` /
    `auth.two_factor_recovery_codes_regenerate_failed`.
  - `/profile/two-factor` now shows the regeneration form for enabled accounts (including
    privileged accounts; disabling remains blocked for privileged roles).
  - Expanded `TwoFactorAuthenticationTest` from 14 tests / 261 assertions to
    **19 tests / 326 assertions** (service regeneration, password/code validation, disabled
    2FA guard, guest rejection, five-failure throttling, TOTP regeneration and recovery-code
    regeneration). Full suite **235 tests / 5291 assertions** across 45 classes; 1 new web
    route (329 routes: 280 web + 47 API v1 + 2 callbacks); no permissions, roles, migrations,
    tables or dependencies changed (86 permissions; 17 roles; 22 migrations: 19 application +
    3 framework; 91 tables). K-56 narrowed to web-only enrolment, no WebAuthn/push factor
    and optional 2FA for non-privileged users.

- CI / repository: pass 29 commit `b17801a` pushed to `astawus/astu` (`main`);
  GitHub Actions CI run `50597947869` passed all three jobs (`tests` 235/5291, `lint`,
  `static`).

## [Unreleased] - hardening pass 28 (2026-12-19)

### Changed

- **Credential and session lifecycle revocation**:
  - Added `App\Services\CredentialRevocationService` with `revokeAll(User $user,
    ?string $exceptSessionId = null)` (transactionally deletes stored database sessions for
    the user, optionally preserving the current session, revokes all Sanctum tokens and
    rotates `remember_token`) and `revokeTokens(User $user)`.
  - Admin password resets (`POST /users/{user}/reset-password`), admin 2FA resets
    (`POST /users/{user}/reset-two-factor`), status suspension via the toggle and status
    changes to `suspended` through `PUT /users/{user}` now revoke the target user's database
    sessions, remember token and Sanctum API tokens; self-suspension through user update is
    refused with 422. Audit descriptions record revoked session/token counts.
  - Profile password changes regenerate the current session and revoke every other database
    session, rotate the remember token and revoke all API tokens; disabling own two-factor
    authentication (non-privileged accounts) revokes all API tokens while keeping the browser
    session. Flash messages and audits state what was revoked.
  - `EnsurePasswordIsCurrent` allows `POST /logout` while `must_change_password` is set so
    users with a forced temporary password are no longer trapped on the password page.
  - Added `CredentialRevocationTest` (9 tests / 67 assertions). Full suite **230 tests / 5224
    assertions** across 45 classes; no routes, permissions, roles, migrations, tables or views
    changed (328 routes: 279 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 22
    migrations: 19 application + 3 framework; 91 tables). K-56 updated: disabling 2FA and
    admin resets now revoke API tokens/sessions as applicable; remaining limits are web-only
    enrolment, no WebAuthn/push factor and no recovery-code regeneration screen.

- CI / repository: pass 28 commit `2e67039` pushed to `astawus/astu` (`main`); GitHub Actions
  CI run `50528731122` passed all three jobs (`tests` 230/5224, `lint`, `static`).

## [Unreleased] - hardening pass 27 (2026-12-19)

### Changed

- **Query-path composite indexes (F-44 partial)**:
  - Added migration `2026_12_19_184145_add_query_path_indexes.php` with nine composite
    B-tree indexes: `student_enrollments (school_id, academic_year_id, status)`; `exams
    (school_id, academic_year_id, academic_term_id, published_at)` and `(school_id, status)`;
    `exam_marks (student_id, exam_id)`; `attendance_records (student_id,
    attendance_session_id)`; `invoices (school_id, academic_year_id, invoice_number)` and
    `(school_id, status)`; `payments (school_id, status, created_at)`; and `audit_logs
    (action, id)`.
  - On MariaDB the migration drops the redundant single-column FK-leading indexes
    `exam_marks_student_id_foreign` and `attendance_records_student_id_foreign` when their
    composite replacements exist; `down()` re-creates a supporting FK-leading index before
    dropping either composite so rollback keeps FK constraints valid. Local MariaDB migrate,
    rollback and re-apply succeeded with no redundant single-column index left behind.
  - Added `QueryIndexCoverageTest` (1 test / 18 assertions) asserting each index name and
    exact column order. Full suite **221 tests / 5157 assertions** across 44 classes; no
    routes, permissions, roles, views or tables changed (328 routes: 279 web + 47 API v1 + 2
    callbacks; 86 permissions; 17 roles; 22 migrations: 19 application + 3 framework; 91
    tables).

- CI / repository: pass 27 commit `465c687` pushed to `astawus/astu` (`main`); GitHub Actions
  CI run `50525991296` passed all three jobs (`tests` 221/5157, `lint`, `static`).

## [Unreleased] - hardening pass 26 (2026-12-19)

### Changed

- **Query efficiency and report export streaming**:
  - `ResultService` adds `averagesForStudents()` and `attendanceRatesForStudents()` grouped
    SQL aggregate queries (preserving year/term filters and `TenantContext` exam/session
    scoping); `averageFor()` and `attendanceRate()` delegate to them instead of loading
    per-student marks, attendance rows and grading scales.
  - Analytics risk scoring and promotion review/bulk approval use the batch aggregates,
    eager-load `section` where rendered, and bulk approval preloads existing promotion
    records and grade levels.
  - `Student::primaryGuardian()` reuses an eager-loaded `guardians` relation; student
    register, invoice detail and student export no longer issue per-row guardian queries.
  - School report CSV exports stream rows in 500-row chunks (`lazy` / `lazyByIdDesc` with
    eager-loaded relations), including the previously eager student export (now ordered by
    id).
  - Tests: new `QueryEfficiencyTest` (4 tests / 25 assertions) verifies steady-state query
    counts stay constant as enrolments/students grow for analytics risk, promotion review,
    student register guardians and streamed student export; `ExamResultsTest` expanded from
    2/25 to 4/41 (batch parity and tenant-context scoping); `PromotionTest` expanded from
    3/19 to 4/28 (bulk approval decisions). Full suite **220 tests / 5139 assertions**
    across 43 classes; no routes, permissions, roles, migrations or tables changed
    (328 routes: 279 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 21 migrations;
    91 tables).

- CI / repository: pass 26 commit `eaae8c4` pushed to `astawus/astu` (`main`); GitHub Actions
  CI run `50514210327` passed all three jobs (`tests` 220/5139, `lint`, `static`).

## [Unreleased] - hardening pass 25 (2026-12-19)

### Changed

- **Accessibility labels for non-GET forms (F-46, K-61 narrowed)**:
  - Added explicit `aria-label` programmatic names to 439 previously unlabelled non-GET
    form controls across 45 Blade views (407 derived from the nearest visible `<label>`
    context and 32 inline row/modal/dynamic controls given contextual labels), covering
    create/edit forms, modals, approval/feedback forms and inline table row controls. Every
    non-GET form control now has a programmatic label via `aria-label`/`aria-labelledby`, an
    associated `<label for>`, or a wrapping label (one pre-existing attendance status radio
    is labelled through `<label for>`).
  - `AccessibilityTest` expanded from 10/503 to 12 tests / 1346 assertions: a
    quote/parenthesis-aware Blade tag scanner (`readBladeTag`) statically scans every
    non-GET form control across Blade views (excluding hidden/submit/button/reset/image)
    and requires a programmatic label, plus rendered non-GET form label checks on 11
    index/create screens (settings, academic, students create, staff, teachers create,
    users, exams create, announcements, indicators, finance fees, LMS courses create).
    Full suite **213 tests / 5089 assertions** across 42 classes; no routes, permissions,
    roles, migrations or tables changed (328 routes: 279 web + 47 API v1 + 2 callbacks;
    86 permissions; 17 roles; 21 migrations; 91 tables).
  - Remaining limits recorded as K-61: no full WCAG 2.1 AA contrast/manual screen-reader
    audit, and PDF accessibility is not audited.

- CI / repository: pass 25 commit `516507f` pushed to `astawus/astu` (`main`); GitHub Actions
  CI run `50504858075` passed all three jobs (`tests` 213/5089, `lint`, `static`).

## [Unreleased] - hardening pass 24 (2026-12-19)

### Changed

- **Accessibility follow-up (F-46, K-61 narrowed)**:
  - Added explicit `aria-label` programmatic names to all 87 controls in GET search/filter
    forms across 40 Blade views (academic year, section, grade, status, search, dates, etc.);
    all filter controls now have accessible names while visible labels/placeholders remain.
  - Mobile sidebar is now treated as a modal dialog while open: `public/assets/app.js`
    sets `role="dialog"` and `aria-modal="true"`, moves focus to the first focusable sidebar
    link, traps Tab/Shift+Tab inside the sidebar, and removes the dialog attributes on close.
    Escape, the toggle and the overlay close the sidebar and restore focus to the toggle.
  - Charts now expose accessible names and data alternatives: the analytics `monthChart`
    canvas has `role="img"`, a descriptive `aria-label` and `aria-describedby` pointing to a
    data table inside a "View chart data" `<details>` disclosure; the attendance
    `attendanceChart` canvas has `role="img"`, a date-range `aria-label` and refers to the
    existing daily breakdown table (`id="dailyBreakdown"`, hidden caption). New static guards
    require every Blade `<canvas>` to carry `role="img"` and an `aria-label`.
  - `AccessibilityTest` expanded from 7/359 to 10 tests / 503 assertions: static scan of every
    GET filter form control for programmatic labels, rendered label checks on seven index
    pages (users, students, staff, teachers, finance invoices, analytics, SMS campaigns),
    chart name/data-table assertions for analytics and attendance reports, canvas static
    guard, and sidebar dialog/focus-trap JS hooks. Full suite **211 tests / 4246 assertions**
    across 42 classes; no routes, permissions, roles, migrations or tables changed (328 routes:
    279 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 21 migrations; 91 tables).
  - Remaining limits recorded as K-61: no full WCAG 2.1 AA contrast/manual screen-reader
    audit, inline row edit/action controls outside GET filter forms still rely on table
    context, and PDF accessibility is not audited.

- CI / repository: pass 24 commit `18ee075` pushed to `astawus/astu` (`main`); GitHub Actions
  CI run `50502133691` passed all three jobs (`tests` 211/4246, `lint`, `static`).

## [Unreleased] - hardening pass 23 (2026-12-19)

### Changed

- **Accessibility and UX hardening (F-46)**:
  - Added skip-to-content links and focusable `<main id="main-content" tabindex="-1">`
    targets to the authenticated app layout, login/two-factor pages, public
    home/school/verify pages and the error layout. `public/assets/app.css` adds
    visible-on-focus skip-link styling, `:focus-visible` outlines for links/buttons/form
    controls/sidebar links and a `prefers-reduced-motion` reduction rule.
  - Added landmarks and labels: sidebar `<aside id="app-sidebar" aria-label="Sidebar">`,
    `<nav aria-label="Main navigation">`, public `<nav aria-label="Primary navigation">`,
    `aria-current="page"` on active sidebar links (46 links), `aria-label="Account menu for
    ..."`/`aria-haspopup` on the account menu button, unread count in the notification link's
    accessible label, and `aria-controls="app-sidebar"`/`aria-expanded` on the mobile sidebar
    toggle (updated by `public/assets/app.js`, where Escape also closes the overlay and
    returns focus to the toggle); the overlay is `aria-hidden="true"`.
  - Decorative Bootstrap icons are marked `aria-hidden="true"` across Blade views (868
    static icons; dynamic usages covered too), table headers carry `scope="col"` (524 added
    across 107 tables), and the icon-only library copy delete button now has an accessible
    name. The public certificate verification input gained a `<label>`; login/two-factor
    alerts and flash success/warning messages use `role="status"`/`role="alert"` with
    `aria-atomic="true"`; login/two-factor/public headings form a proper h1→h2/h3 hierarchy.
  - New `AccessibilityTest` (7 tests / 359 assertions): rendered document shells (`lang`,
    skip link, focusable main, landmarks, hidden decorative icons, image alt text, form
    labels), active nav `aria-current`, sidebar toggle ARIA/`aria-controls`, flash live
    regions, error page shell, static scan for icon `aria-hidden`/table `th` scope/icon-only
    accessible names, skip-link layouts, and CSS/JS hooks. Full suite **208 tests / 4102
    assertions** across 42 classes; no routes, permissions, roles, migrations or tables
    changed (328 routes: 279 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 21
    migrations; 91 tables).
  - Remaining limits recorded as K-61: no full WCAG 2.1 AA audit/contrast remediation, many
    inline table filter/edit controls lack explicit programmatic labels (relying on table
    headers/context), charts/canvas and PDFs are not audited for screen readers, and the
    mobile sidebar does not trap focus.

- CI / repository: pass 23 commit `b4a4993` pushed to `astawus/astu` (`main`); GitHub Actions
  CI run `50446205929` passed all three jobs (`tests` 208/4102, `lint`, `static`).

## [Unreleased] - hardening pass 22 (2026-12-19)

### Changed

- **CSP `style-src 'self'` (K-59 narrowed)**: removed inline `style` attributes and `<style>`
  blocks from all CSP-covered Blade views and moved their rules into `public/assets/app.css`
  (`iems-*` utilities, public hero/school-card/school-hero, library label SVG and certificate
  print rules). The app layout no longer exposes an inline `@stack('styles')` hook.
  - `App\Http\Middleware\SecurityHeaders::policy()` now emits `style-src 'self'` without
    `'unsafe-inline'`; scripts still require the per-request nonce (no script inline/eval).
  - Four dynamic progress bars (analytics subject averages, platform collection rate, school
    outstanding fees by grade, LMS course progress) use quantized 5% width classes
    (`iems-w-pct-0` … `iems-w-pct-100`) with `role="progressbar"`/`aria-valuenow` instead of
    inline style widths.
  - Email templates and dompdf receipt/report-card/transcript templates keep inline styles
    because they render to email clients/PDF, not CSP-governed HTML pages; the static
    regression test excludes them explicitly.
  - `SecurityHeadersTest` expanded to 7 tests / 329 assertions: asserts `style-src 'self'`
    without `unsafe-inline`, no `style=`/`<style>` in rendered app and public pages, and a
    static scan of every CSP-covered Blade template. Full suite **201 tests / 3743
    assertions** across 41 classes. No routes, permissions, roles, migrations or tables
    changed (328 routes: 279 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 21
    migrations; 91 tables).
  - K-59 narrowed to the remaining CSP reporting/proxy gaps (no report-only/collection
    endpoint, HTTPS-dependent HSTS, JS-enhanced controls).

- CI / repository: pass 22 commit `5744c0e` pushed to `astawus/astu` (`main`); GitHub Actions
  CI run `50444043883` passed all three jobs (`tests` 201/3743, `lint`, `static`).

## [Unreleased] - hardening pass 21 (2026-12-19)

### Added

- **Authenticated backup encryption (`IEMSENC2`)**: `App\Services\Backup\BackupFileService`
  now encrypts database dumps (`.sql.enc`/`.sqlite.enc`) and files archives (`.zip.enc`) as
  AES-256-GCM in independently authenticated 1 MiB frames instead of unauthenticated
  AES-256-CBC.
  - File format: `IEMSENC2` magic (8 bytes) + random 12-byte base nonce, followed by frames
    of a 4-byte big-endian plaintext length (at most 1,048,576 bytes), a 1-byte final flag
    (`0`/`1`), ciphertext of that length and a 16-byte GCM tag. Each frame nonce is the first
    8 base-nonce bytes followed by the last 4 bytes XOR the frame index; additional
    authenticated data covers the magic, base nonce, frame index, final flag and length.
    Empty files are encrypted as a single zero-length authenticated final frame. The key is
    still derived via SHA-256 from `BACKUP_ENCRYPTION_KEY` (falling back to `APP_KEY`).
  - New backups are always written as `IEMSENC2`. Decryption (`decryptToFile`,
    `decryptToTemp`, `withZip`, `backup:verify`, `backup:decrypt`) accepts both `IEMSENC2`
    and legacy `IEMSENC1` one-shot/chunked AES-256-CBC archives, so existing backups remain
    readable.
  - Any tampering with ciphertext, tag, header base nonce, frame index/final flag/length or
    key, as well as truncation, reordering, appended trailing data or malformed frames, fails
    authentication and leaves no partial output file. `backup:decrypt` recognises either
    header magic in its input check.
  - `DatabaseBackupTest` expanded to 9 tests / 102 assertions with `IEMSENC2` header assertion,
    2 MiB+ streamed round-trip, legacy one-shot `IEMSENC1` readability, tampered ciphertext/
    header-nonce/wrong-key rejection, truncation and trailing-data rejection with output
    cleanup, and empty-file authenticated round-trip. `FilesBackupTest` remains 3 tests / 69
    assertions with the `.zip.enc` `IEMSENC2` header. Full suite **199 tests / 3501
    assertions** across 41 classes. No routes, permissions, roles, migrations or tables
    changed (328 routes: 279 web + 47 API v1 + 2 callbacks; 86 permissions; 17 roles; 21
    migrations; 91 tables).
  - `config/backup.php` and `.env.example` document the authenticated format; legacy
    `IEMSENC1` compatibility is read-only. K-60 is narrowed to legacy archive integrity, key
    loss, manual database restore and database off-site coverage (K-43).

- CI / repository: pass 21 commit `8865489` pushed to `astawus/astu` (`main`); GitHub Actions
  CI run `50441764310` passed all three jobs (`tests` 199/3501, `lint`, `static`).

## [Unreleased] - hardening pass 20 (2026-12-19)

### Added

- **Encrypted database backups at rest (F-40)**: `php artisan db:backup` now encrypts
  MySQL/MariaDB `.sql` and SQLite `.sqlite` dumps by default into
  `iems-YYYYMMDD_HHMMSS.sql.enc` / `.sqlite.enc` using the shared `BackupFileService`
  (`IEMSENC1` magic, AES-256-CBC with a random 16-byte IV, key derived via SHA-256 from
  `BACKUP_ENCRYPTION_KEY`, falling back to `APP_KEY`) and writes a `.sha256` sidecar.
  - `--no-encrypt` or `BACKUP_DB_ENCRYPT=false` (`config/backup.php` `encrypt`) writes a plain
    `.sql`/`.sqlite` dump. Encryption is streamed in 1 MiB chunks so large dumps do not need
    to be buffered in memory and remain compatible with the existing `IEMSENC1` format.
  - Dumps are written to a temporary `.iems-db-*.tmp.sql|sqlite` file inside the backup
    directory and encrypted to the final destination; the plaintext temp file is removed in a
    `finally` block on success or failure. Partial destination files and sidecars are deleted
    on failure, and a missing encryption key fails before any audit row is written.
  - Retention pruning now matches `iems-*` files ending in `.sql`, `.sqlite`, `.sql.enc` or
    `.sqlite.enc` and removes their `.sha256` sidecars too. `system.backup_created` audit
    payload now records `file`, `size`, `sha256` and `encrypted`.
- **Backup decryption and verification**:
  - New `php artisan backup:decrypt FILE --output=FILE [--force]` (`BackupDecryptCommand`)
    requires an explicit output path, verifies the `IEMSENC1` header and `.sha256` sidecar
    when present, refuses an output equal to the encrypted input, refuses to overwrite an
    existing file without `--force`, removes temp files on failure and audits
    `system.backup_decrypted` with file, output and size.
  - `php artisan backup:verify FILE [--checksum]` now recognizes `.sql.enc` and `.sqlite.enc`:
    it validates the sidecar (required with `--checksum`), decrypts to a temp file, rejects
    empty plaintext and requires the `SQLite format 3` header for decrypted SQLite backups;
    plain `.sql`/`.sqlite` non-empty checks and `.zip`/`.zip.enc` readability checks remain.
  - `BackupFileService::encryptFile()`/`decryptToFile()` now stream in 1 MiB chunks for both
    database dumps and files archives while preserving existing one-shot `IEMSENC1` archives;
    key error message now covers database and files encryption.
- **Backups UI**: Platform → Backups now shows database encryption state alongside files
  encryption, key status and the `backup:decrypt` recovery hint; encrypted database dumps
  (`.sql.enc`/`.sqlite.enc`) are listed with the existing encrypted badge and checksum
  sidecar preview and downloadable with audit.
- Tests: `DatabaseBackupTest` expanded to 8 tests / 93 assertions (encrypted SQLite dump with
  `IEMSENC1` header and non-plaintext check, SHA-256 sidecar, audit payload, decrypt round-trip
  with `PRAGMA integrity_check`, overwrite guard/`--force`, plain `--no-encrypt` and config
  disabled, missing-key cleanup with no artifacts/audit, mixed-format retention pruning,
  tamper/wrong-key/malformed verify/decrypt failures, streamed 2 MiB+ encryption and legacy
  one-shot readability, in-memory refusal, `--keep` validation). `FilesBackupTest` assertions
  updated for the new UI copy and `.sql.enc` download (3 tests / 69 assertions). Full suite:
  **198 tests / 3492 assertions** across 41 classes; **328 routes** (279 web + 47 API v1 + 2
  callbacks), 86 permissions, 17 roles, 21 migrations (18 application + 3 framework), 91
  tables unchanged.
- Limitations recorded as K-60: `IEMSENC1` is AES-256-CBC without an authenticated MAC
  (integrity relies on the `.sha256` sidecar; an attacker able to rewrite both files can alter
  ciphertext undetected), key loss makes encrypted backups unrecoverable, database restore
  remains manual, and off-site upload still applies to `backup:files` only (K-43).
- Manual verification against local MariaDB 10.11: `db:backup` with `DB_DUMP_BINARY` pointed
  at `C:\xampp\mysql\bin\mysqldump.exe` produced a 254,696-byte `.sql.enc` with sidecar;
  `backup:verify --checksum` decrypted it and `backup:decrypt` produced a readable
  254,667-byte SQL dump.
- CI / repository: pass 20 commit `a653a02` pushed to `astawus/astu` (`main`); GitHub Actions
  CI run `50440431297` passed all three jobs (`tests` 198/3492, `lint`, `static`).

## [Unreleased] - dashboard routing fix (2026-12-19)

### Fixed

- **Post-login dashboard redirects**: `User::dashboardRoute()` returned route names that
  are not defined (`dashboard.platform`, `dashboard.school`, `dashboard.teacher`,
  `dashboard.student`, `dashboard.parent`), while `routes/web.php` defines
  `platform.dashboard`, `school.dashboard`, `teacher.dashboard`, `student.dashboard` and
  `parent.dashboard`. Opening `/dashboard` after login therefore failed with
  `RouteNotFoundException: Route [dashboard.platform] not defined` for platform
  administrators, and would fail equivalently for the other roles. The helper now returns
  the actual route names.
- **Regression coverage**: new `DashboardRoutingTest` (5 tests / 55 assertions) requests
  `/dashboard` for platform administrators (`super_admin`, `multi_school_admin`), sample
  school roles, all teaching role slugs, students and parents, asserts the expected
  redirect target and follows through to verify each dashboard view renders. Full suite:
  **194 tests / 3411 assertions** across 41 classes; 328 routes, 86 permissions, 17 roles,
  21 migrations and 91 tables unchanged.

### CI / repository

- Post-pass 19 bug-fix commit `816adb1` pushed to `astawus/astu` (`main`); GitHub
  Actions CI run `50389841652` passed all three jobs (`tests` 194/3411, `lint`, `static`).

## [Unreleased] - hardening pass 19 (2026-12-18)

### Added

- **Content Security Policy and browser security headers (F-39)**: new global
  `App\Http\Middleware\SecurityHeaders` (appended in `bootstrap/app.php`, also applied to
  exception-rendered responses via `withExceptions()->respond`) sets a per-request nonce
  Content Security Policy and hardening headers on every response (web, `/api/v1`,
  provider callbacks and error pages):
  - CSP: `default-src 'self'`; `script-src 'self' 'nonce-{random}'` (no `unsafe-inline` or
    `unsafe-eval` for scripts); `style-src 'self' 'unsafe-inline'`; `img-src 'self' data:`;
    `font-src 'self'`; `connect-src 'self'`; `media-src 'self'`; `object-src 'none'`;
    `base-uri 'self'`; `form-action 'self'`; `frame-ancestors 'none'`; `worker-src 'self'`;
    `manifest-src 'self'`.
  - Headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`,
    `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`
    (camera/microphone/geolocation/payment/usb disabled), `Cross-Origin-Opener-Policy:
    same-origin`, `X-Permitted-Cross-Domain-Policies: none`; `Strict-Transport-Security:
    max-age=31536000; includeSubDomains` only when the request is HTTPS.
- **Delegated front-end behavior**: all 68 inline event handlers across 38 Blade view files
  (`onsubmit`/`onclick`/`onchange` confirmations, auto-submit selects, print buttons,
  mark-all attendance buttons, sidebar toggle, refund-payment form action and public
  certificate-verify redirect) were replaced with `data-*` attributes served by a new
  external `public/assets/app.js` loaded from the app layout, auth/public layouts and error
  layout. The remaining five inline `<script>` blocks (settings number preview, campaign
  composer, student admission grade filter, attendance reports chart, analytics charts) carry
  `nonce="@cspNonce"` backed by a Blade directive in `AppServiceProvider`; the standalone
  `markAll` script was removed.
- Tests: new `SecurityHeadersTest` (5 tests / 87 assertions) covering baseline headers and
  CSP directives on public pages, matching nonce on rendered inline scripts, absence of
  inline event handlers, `assets/app.js` inclusion, per-request nonce uniqueness, headers on
  API 401 and 404 error responses, and HSTS only for HTTPS requests. Full suite:
  **189 tests / 3356 assertions** across 40 classes; **328 routes** (279 web + 47 API v1 + 2
  callbacks), 86 permissions, 17 roles, 21 migrations (18 application + 3 framework), 91
  tables unchanged.
- Limitations (K-59): `style-src` still allows inline styles because Blade views use inline
  `style` attributes widely; CSP is not a substitute for input escaping; there is no CSP
  report-only/report-uri collection; HSTS relies on the app seeing HTTPS (correct proxy/TLS
  configuration required); confirmation prompts, print buttons and auto-submit controls
  depend on `assets/app.js` (server-side authorization and normal form submission remain
  authoritative). No new dependencies, routes, permissions, roles or migrations.

### CI / repository

- Pushed to `astawus/astu` (`main`, commit `e628589`). GitHub Actions CI run `50386256365`
  passed all three jobs: `tests` (189 passed / 3356 assertions on SQLite), `lint` (Pint)
  and `static` (Composer validation, `php -l`, route/view cache compile).

## [Unreleased] - hardening pass 18 (2026-12-18)

### Added

- **File upload scanning and type allow-lists (F-38)**: `config/uploads.php` defines named
  upload profiles (`student_photo`, `school_logo`, `library_material`, `lesson_material`,
  `assignment_attachment`, `assignment_submission`, `student_csv`) with allowed extensions,
  maximum sizes, disks, canonical MIME types per extension and blocked filename segments.
  - `App\Services\UploadService` and `App\Rules\ValidUpload` enforce safe filenames
    (path/control characters, leading dots, names over 180 characters, blocked
    script/executable segments such as `notes.php.pdf`), allowed extensions, non-empty and
    maximum sizes, and actual content matching the extension: PDF `%PDF-` header, image
    `getimagesize` type + 40M-pixel cap, legacy Office OLE header, OOXML ZIP container with
    expected internal entry (`word/document.xml`, `ppt/presentation.xml`,
    `xl/workbook.xml`), readable generic ZIP, MP4 `ftyp` box, and NUL-free UTF-8 CSV/TXT.
    Client-supplied MIME is ignored.
  - `App\Services\UploadScanner` scans every upload in 64 KB chunks for the EICAR test
    signature and embedded `<?php`/`<?=` script tags; scanner blocks are rejected before
    storage and audited as `security.upload_blocked`. Optional `UPLOAD_SCANNER_COMMAND`
    (with `{file}` placeholder) and `UPLOAD_SCANNER_TIMEOUT` (default 30 s) run an external
    scanner after built-in checks; non-zero exit, timeout or execution error rejects the
    upload (fail closed).
  - Accepted files are stored under UUID filenames with the verified extension on the
    profile disk; LMS material metadata persists the sanitized original name and canonical
    MIME type, and replacing a file deletes the old stored file only after the replacement
    validates and stores. Wired into student admission/update photos, school logo, legacy
    CSV import, CSV wizard analyze, LMS library materials, lesson files, assignment
    attachments and student submission replacement.
- Tests: new `FileUploadSafetyTest` (6 tests / 87 assertions) covering real image/PDF/CSV/ZIP
  validation, randomized storage, PHP payload/polyglot/script-tag/EICAR rejection with
  audit, double/executable extensions, mismatched content, spoofed DOCX, fail-closed external
  scanner, unchanged rows on failure, oversized CSV rejection and cross-tenant 404. Updated
  `LmsModulesTest` successful library upload fixture to valid PDF content. Full suite:
  **184 tests / 3269 assertions** across 39 classes; **328 routes** (279 web + 47 API v1 + 2
  callbacks), 86 permissions, 17 roles, 21 migrations (18 application + 3 framework), 91
  tables, 76 models and 30 factories unchanged.
- Limitations: no bundled antivirus engine (signature/heuristic checks plus optional
  external scanner), ZIP/Office entries are not decompressed/scanned, legacy Office formats
  share the OLE signature, client MIME is ignored, and public school logos remain publicly
  served by design (K-58).

### CI / repository

- Pushed to `astawus/astu` (`main`, commit `53a80d4`). GitHub Actions CI run `50372023461`
  passed all three jobs: `tests` (184 passed / 3269 assertions on SQLite), `lint` (Pint)
  and `static` (Composer validation, `php -l`, route/view cache compile).

## [Unreleased] - hardening pass 17 (2026-12-18)

### Added

- **Audit log export and retention (F-36)**: `AuditLogController::export`
  (`GET /audit/export`, route `audit.export`, permission `audit.export`, throttled
  `exports` 10/min) streams a UTF-8 CSV of the filtered audit trail (`When`, `Actor`,
  `Actor email`, `Action`, `Description`, `Target type`, `Target ID`, `School`,
  `IP address`, `Old values`, `New values`) with the same `action`, `user_id`, `from`,
  `to` and `q` filters as the audit screen:
  - Tenant users only export their own school; platform administrators export every
    school. Snapshots are bounded to rows existing before
    the export and text cells starting with `=`, `+`, `-`, `@`, tab or carriage return
    are prefixed with `'` to neutralise spreadsheet formula injection.
  - Every export is audited as `audit.exported` with the filter values; the audit screen
    adds an `Export CSV` button (preserving current filters) and a retention note.
  - New permission `audit.export` granted to `multi_school_admin`, `principal` and
    `ict_admin` (plus wildcards `super_admin`/`school_admin`); catalogue **85 -> 86**,
    roles remain 17.
- **Audit retention pruning**: `config/audit.php` (`AUDIT_RETENTION_DAYS`, default 365,
  minimum 30) and `php artisan audit:prune` scheduled daily at 02:15
  (`routes/console.php`):
  - Deletes audit entries older than the retention window in 1,000-row chunks, supports
    `--dry-run`, `--days=` and refuses a window below the configured minimum without
    `--force`, and records the prune itself as `system.audit_pruned` with the cutoff,
    retention days and deleted count.
- Tests: new `AuditLogExportAndRetentionTest` (6 tests / 61 assertions) covering export
  permission boundaries, tenant scoping, filters, export audit snapshot isolation,
  spreadsheet formula neutralisation, role grants, dry-run/retention guards, chunked
  deletion with `system.audit_pruned` audit and scheduling. Full suite: **178 tests /
  3182 assertions** across 38 classes; **328 routes** (279 web + 47 API v1 + 2 callbacks);
  21 migrations (18 application + 3 framework) unchanged; 91 tables; 85 -> 86 permissions;
  17 roles; 76 models; 30 factories.
- Limitations: `audit:prune` only runs when the Laravel scheduler runs; exports stream
  all matching rows with no row cap (rate-limited 10/min); formula neutralisation prefixes
  risky cells rather than stripping content; pruning is destructive by design and relies
  on database backups for forensic recovery of pruned rows.

### CI / repository

- Pushed to `astawus/astu` (`main`, commit `4db29cb`). GitHub Actions CI run `50224255588`
  passed all three jobs: `tests` (178 passed / 3182 assertions on SQLite), `lint` (Pint)
  and `static` (Composer validation, `php -l`, route/view cache compile).

## [Unreleased] - hardening pass 16 (2026-12-17)

### Added

- **Two-factor authentication for privileged roles (F-34)**: dependency-free RFC 6238
  TOTP (`App\Support\Totp`, SHA-1, 6 digits, 30-second period, ±1 timestep window, base32
  secret encoding and `otpauth://totp/IEMS?secret=...` provisioning URI) and
  `TwoFactorService` (setup preparation, confirmation returning 8 one-time recovery codes
  stored as bcrypt hashes in an encrypted array, enable/disable, TOTP or recovery-code
  verification, replay protection via `two_factor_last_timestep`, recovery-code
  normalization and consumption):
  - Migration `2026_12_17_194719_add_two_factor_columns_to_users_table` adds encrypted
    `two_factor_secret` and `two_factor_recovery_codes`, `two_factor_confirmed_at` and
    `two_factor_last_timestep` to `users`. Both secret columns are hidden from
    serialization.
  - `User::PRIVILEGED_ROLE_SLUGS` (`super_admin`, `multi_school_admin`, `school_admin`,
    `principal`, `vice_principal`, `academic_director`, `registrar`, `exam_officer`,
    `finance_officer`, `hr_officer`, `ict_admin`) plus any platform-scoped role require
    2FA; `isPrivileged()`, `hasTwoFactorEnabled()` and `hasTwoFactorConfigured()` helpers.
  - Web sign-in: when 2FA is enabled, the password check ends with an
    `auth.two_factor_challenge_issued` audit and a guest challenge screen
    (`GET/POST /two-factor/challenge`) rather than an authenticated session; the challenge
    re-checks active status and school status, throttles at 5 attempts per 60 seconds per
    user+IP (`two-factor:`), audits failures/passes, preserves remember-me and
    forced-password-change redirects, and only then records `auth.login`/`last_login_at`.
  - Privileged users without 2FA are signed in but `EnsureTwoFactorEnrollment` redirects
    them to `GET /profile/two-factor` until they enrol (exempting profile password/2FA
    and logout routes); `profile.two-factor` routes cover setup (current password
    required, QR SVG via the existing `QrCode` generator and manual key/URI), confirm and
    disable (non-privileged only; privileged accounts cannot disable 2FA).
  - `UserManagementController::resetTwoFactor` (`POST /users/{user}/reset-two-factor`,
    `users.manage`) resets a target's 2FA with tenant scoping, self-reset refusal,
    platform-admin-only guard for platform admin targets and `user.two_factor_reset`
    audit; users index shows a 2FA badge and Reset 2FA action.
  - API login (`POST /api/v1/auth/login`): privileged accounts without 2FA receive 403
    requiring web enrolment; enabled 2FA requires `two_factor_code` (TOTP or recovery
    code), throttles failed/invalid verification at 5 attempts per 60 seconds per user+IP
    (`api-two-factor:`) with 422 validation errors, audits `auth.api_two_factor_failed`
    and `auth.two_factor_passed`, and notes the method in `auth.api_login`.
    `UserResource` adds `two_factor_enabled` and `two_factor_enrollment_required`.
  - Audit actions: `auth.two_factor_challenge_issued`, `auth.two_factor_failed`,
    `auth.two_factor_passed` (includes method), `auth.two_factor_setup_started`,
    `auth.two_factor_confirm_failed`, `auth.two_factor_enabled`,
    `auth.two_factor_disabled`, `auth.api_two_factor_failed` and
    `user.two_factor_reset`.
- **Permissions unchanged (85 permissions, 17 roles)**: 2FA uses existing authenticated
  profile routes and `users.manage` for administrator resets; no new permissions or roles.
  7 new web routes (`/two-factor/challenge` GET/POST, `/profile/two-factor` GET,
  `/profile/two-factor/setup` POST, `/profile/two-factor/confirm` POST,
  `/profile/two-factor` DELETE, `/users/{user}/reset-two-factor` POST).

### Tests

- New `TwoFactorAuthenticationTest` (14 tests / 261 assertions): TOTP/secret/provisioning
  URI helpers, mandatory privileged enrolment redirect/exemptions, setup requiring current
  password and QR/secret display, confirmation and one-time recovery-code display,
  challenge throttling and replay rejection, recovery-code consumption, forced-password
  change redirect, cross-school/admin reset guards and audits, API privileged 403,
  `two_factor_code` 422s, API recovery-code login and API 2FA rate limiting; updated
  `ApiV1Test` (13 tests / 150 assertions) for 2FA-enabled API login.
- Full suite: **172 tests / 3121 assertions** across 37 classes; **327 routes** (278 web +
  47 API v1 + 2 callbacks); 21 migrations (18 application + 3 framework); 91 tables;
  85 permissions; 17 roles; 76 models; 30 factories; `view:cache` and Pint passed.
- Accepted limitations: web-only enrolment; no WebAuthn/push factor; existing API tokens
  are not revoked by enabling 2FA; no separate recovery-code regeneration screen;
  non-privileged 2FA is optional.

### CI / repository

- GitHub Actions CI run `50222004195` (commit `c75dfbf`, `astawus/astu` `main`) passed all
  three jobs: `tests` (172 passed / 3121 assertions on SQLite), `lint` (Pint) and `static`
  (Composer validation, `php -l`, route/view cache compile).

## [Unreleased] - hardening pass 15 (2026-12-17)

### Added

- **Physical library catalogue and labels (F-30)**: `LibraryTitle`, `LibraryCopy` and
  `LibraryLoan` models with `library_titles`, `library_copies` and `library_loans` tables;
  factories for all three and dependency-free label generators `Code128Barcode` (Code 128B)
  and `QrCode` (QR byte mode, versions 1-4, ECC M, pure-PHP SVG):
  - `GET /library` (`library.catalogue.index`, `lms.view`) browses/search/filters titles with
    copy availability counts and shows the signed-in student's own active loans and due dates.
  - `GET /library/manage` (`library.catalogue.manage`) is the librarian catalogue workspace
    with title creation and copy management; `POST /library/titles` and
    `DELETE /library/titles/{title}` create/delete titles only when no copies exist;
    `POST /library/titles/{title}/copies` adds copies with normalized uppercase barcodes
    (validated, unique per school, or auto-generated `LIB-{SCHOOLCODE}-00001`), shelf
    location and `available` status; `DELETE /library/copies/{copy}` blocks copies with loan
    history; `GET /library/copies/{copy}/label` prints barcode/QR labels (`IEMS:CP:{copyId}`).
  - Title/copy mutations are tenant-scoped (cross-school 404s) and audited as
    `library.title_created`, `library.title_deleted`, `library.copy_added` and
    `library.copy_deleted`; views under `resources/views/library/` and sidebar links added.
- **Library circulation and fines (F-30)**: `Library\CirculationController` and
  `LibraryService` behind `library.loans.manage`:
  - `GET /library/circulation` lists active loans with borrower, copy, issue/due dates,
    overdue days and computed fine preview plus returnable loan history.
  - `POST /library/circulation/issue` accepts a student and barcode or QR payload
    (`IEMS:CP:{id}`), requires an active same-school student and available copy, rejects a
    second active loan of the same title for the same student, locks the copy in a
    transaction, sets due date from `loan_days` and audits `library.loan_issued`.
  - `POST /library/loans/{loan}/return` (tenant-scoped) restores the copy, records
    returner/time/status, rejects repeated returns, computes `fine_per_day * days_late` for
    overdue loans and creates an unpaid `library_fine` invoice with `LIB-` prefix through
    `FinanceService::nextInvoiceNumber` (audits `library.loan_returned` and
    `library.fine_invoiced`); no payment is ever auto-verified.
  - `Finance\InvoiceController` accepts/filters `library_fine` alongside `school_fees`,
    `lms` and `other`; invoice index/show screens show a Library fine badge and a note that
    returning the book does not settle the fine.
- **Permissions (catalogue 83 -> 85, roles remain 17)**: `library.catalogue.manage` and
  `library.loans.manage` (Library; both granted to `librarian`, `school_admin` via `*`).
  Catalogue reading remains under `lms.view`.

### Tests

- New `LibraryCatalogueAndLendingTest` (3 tests / 169 assertions): librarian/teacher/student
  permission boundaries and role grants, guest redirect, tenant-scoped catalogue and
  cross-school 404s, title/copy creation validation, barcode normalization/duplicate and
  malformed rejection, auto-generated barcode, copy deletion guard, label rendering,
  lending lifecycle (invalid copy, cross-school/inactive student, lowercase barcode issue,
  unavailable copy and duplicate title loan rejection, student loan view, overdue display,
  cross-tenant return 404, late fine invoice fields/idempotent return, on-time reissue and
  return with no fine, finance `library_fine` filter/create/show), audits, and
  dependency-free barcode/QR SVG output with QR finder/timing/alignment checks.
- Full suite: **158 tests / 2859 assertions** across 36 classes; **320 routes** (271 web +
  47 API v1 + 2 callbacks); 20 migrations (17 application + 3 framework); 91 tables;
  85 permissions; 17 roles; 76 models; 30 factories; `view:cache` and Pint passed.

### CI / repository

- Pushed commit `9ec5406` to `https://github.com/astawus/astu` (`main`); GitHub Actions CI
  run `50137574478` passed all three jobs: `tests` (158 tests / 2859 assertions on SQLite),
  `lint` (Pint) and `static` (Composer validate, `php -l`, route/view compile).

## [Unreleased] - hardening pass 14 (2026-12-17)

### Added

- **Timetable substitutions (F-29)**: `TimetableSubstitution` model,
  `timetable_substitutions` table (unique `(school_id, timetable_session_id, date)` and
  indexes on `(school_id, date)` / `(school_id, substitute_teacher_id, date)`) and
  `TimetableSubstitutionController`:
  - `GET /timetable/substitutions` (`timetable.substitutions.index`, `timetable.view`) shows
    weekday timetable sessions for a selected date (default today) and optional section,
    with substitutions recorded for that date.
  - `POST /timetable/substitutions` (`timetable.substitutions.store`,
    `timetable.substitutions`) records a cover request for a session that has a regular
    teacher, on a date inside the session's academic year matching its weekday, and rejects
    duplicate session/date records. It optionally assigns a same-school active substitute
    (`assigned`) or leaves the request `pending` (nullable substitute). Substitute rules
    reject the absent teacher, inactive/cross-school teachers, regular timetable overlaps
    (same academic year, weekday and overlapping times) and conflicts with another
    substitution on the same date.
  - `POST /timetable/substitutions/{substitution}/assign` replaces the substitute (same
    conflict checks, excluding the record itself) and sets status `assigned`;
    `DELETE /timetable/substitutions/{substitution}` removes the record. Both enforce
    tenant scope (cross-school 404).
  - Audits `timetable.substitution.created`, `timetable.substitution.assigned` and
    `timetable.substitution.deleted`; view `timetable/substitutions.blade.php` linked from
    the timetable index and sidebar.
- **Exam invigilation rosters (F-29)**: `ExamInvigilation` model, `exam_invigilations` table
  (unique `(exam_id, teacher_id)`, index `(school_id, teacher_id)`) and
  `ExamInvigilationController`:
  - `GET /exams/{exam}/invigilation` (`exams.invigilation.index`, `exams.view`) shows the
    exam overview, roster (role `lead_invigilator|invigilator|reliever`, optional same-school
    classroom and notes) and non-blocking warnings when a teacher is also assigned to
    another exam on the same date.
  - `POST /exams/{exam}/invigilation` (`exams.invigilation.store`, `exams.invigilation`)
    assigns an active same-school teacher, rejects duplicate teachers per exam and a second
    `lead_invigilator`, and validates same-school classrooms.
  - `DELETE /exams/{exam}/invigilation/{invigilation}` (`exams.invigilation.destroy`)
    removes a roster entry with tenant checks (wrong exam or cross-school returns 404).
  - Audits `exam.invigilation_assigned` and `exam.invigilation_removed`; view
    `exams/invigilation.blade.php` linked from the exam detail page.
- **Permissions (catalogue 81 -> 83, roles remain 17)**: `timetable.substitutions`
  (Academics; granted to `academic_director`) and `exams.invigilation` (Examinations;
  granted to `academic_director` and `exam_officer`); `school_admin` receives both via `*`.
  Reading uses the existing `timetable.view`/`exams.view` permissions.

### Tests

- New `TimetableSubstitutionsAndInvigilationTest` (2 tests / 137 assertions): substitution
  permission boundaries, academic-year/weekday/date and session-without-teacher validation,
  inactive/cross-school/absent/busy substitute rejection, pending and directly assigned
  creation, duplicate guard, assign/replace conflict checks including overlapping
  substitutions, index filtering and invalid-date fallback, tenant 404s, delete permission
  and audits; invigilation permission boundaries, active same-school teacher/classroom
  validation, duplicate teacher and single-lead rules, role validation, wrong-exam/tenant
  404s, same-date cross-exam warning, roster/read-only rendering, remove permissions and
  audits.
- Full suite: **155 tests / 2690 assertions** across 35 classes; **310 routes** (261 web +
  47 API v1 + 2 callbacks); 19 migrations (16 application + 3 framework); 88 tables;
  83 permissions; 17 roles; 73 models; 27 factories; `view:cache` and Pint passed.

### CI / repository

- Pushed commit `975a775` to `https://github.com/astawus/astu` (`main`); GitHub Actions CI
  run `50114487091` passed all three jobs: `tests` (155 tests / 2690 assertions on SQLite),
  `lint` (Pint) and `static` (Composer validate, `php -l`, route/view compile).

## [Unreleased] - hardening pass 13 (2026-12-17)

### Added

- **Student CSV import wizard (F-28)**: `StudentImportController` and
  `StudentImportService` add a three-step wizard guarded by the existing `students.import`
  permission (no new permission, migration or table):
  - `GET /students/import` (`students.import.form`) is the upload screen with an academic-year
    selector; `GET /students/import/template` (`students.import.template`) downloads a CSV
    template.
  - `POST /students/import/analyze` (`students.import.analyze`) validates the CSV (non-empty
    header row, 4 MB limit, academic year in the active school), stores the upload privately
    under `imports/{school}/{token}` for the uploading user only, strips a UTF-8 BOM and
    auto-suggests a column mapping from recognized header names/aliases.
  - The mapping step maps arbitrary columns to canonical student fields: required
    `first_name`, `last_name`, `gender`, `grade`; optional `middle_name`, `date_of_birth`,
    `section`, `admission_category`, `roll_number`, `guardian_name`, `guardian_phone`,
    `guardian_relationship`; unknown columns can be ignored. Duplicate mappings and missing
    required fields are rejected.
  - `POST /students/import/preview` (`students.import.preview`) runs a dry-run without writing
    any records and saves a preview summary plus up to 25 sample rows: row-level validation of
    required/length-limited names, gender (`male`/`female`/`other`), past date of birth,
    same-school grade and section lookup, guardian name+phone pairing/phone format, and
    section capacity across the batch.
  - `POST /students/import/confirm` (`students.import.confirm`) requires a stored preview,
    re-validates and re-checks section capacity at import time, imports only valid rows
    transactionally via `StudentAdmissionService::admit`/`linkGuardian` (guardian linked as
    primary, unverified), deletes temporary state, audits `student.imported` and flashes
    imported/failed counts with the first error.
  - `GET /students/import/{token}/errors` (`students.import.errors`) downloads a CSV error
    report (row, validation messages, mapped original values) for invalid rows.
  - Temporary uploads are scoped by school and uploading user (other users in the same school
    and users in other schools receive 404), expired states older than 24 hours are pruned on
    the next upload, and state is removed after confirm.
- **Legacy import endpoint kept**: `POST /students/import` (`students.import`) now delegates
  to `StudentImportService` with header alias auto-mapping, the same validation/capacity
  rules, guardian linking and `student.imported` audit. The old import modal on the students
  index was replaced by a link to the wizard.

### Tests

- New `StudentImportWizardTest` (4 tests / 91 assertions): wizard/template permission
  boundaries, cross-school academic-year and empty-file rejection, BOM/export-style header
  handling, token ownership 404s (same-school other user and other school), mapping validation
  (duplicate and missing required fields), dry-run no-write guarantee, preview/error-report
  CSV contents, confirm importing only valid rows with enrollment/guardian creation and audit,
  temp-state deletion, required preview, dry-run capacity rejection, and confirm-time capacity
  re-check when a fresh enrollment fills the section after preview.
- Full suite: **153 tests / 2553 assertions** across 34 classes; **303 routes** (254 web +
  47 API v1 + 2 callbacks); 17 migrations (14 application + 3 framework); 81 permissions and
  17 roles (unchanged); `view:cache` and Pint passed. Existing
  `StudentRecordsAndAnnouncementsTest` CSV import/export coverage remains green.

### CI / repository

- Pushed commit `c79c672` to `https://github.com/astawus/astu` (`main`); GitHub Actions CI
  run `49973652067` passed all three jobs: `tests` (153 tests / 2553 assertions on SQLite),
  `lint` (Pint) and `static` (Composer validate, `php -l`, route/view compile).

## [Unreleased] — hardening pass 12 (2026-12-17)

### Added

- **In-app notification inbox (F-26, K-09 resolved)**: the framework `notifications` table
  (database channel) is now used through `App\Notifications\AbsenceRecordedNotification`,
  `AnnouncementPublishedNotification`, `PaymentVerifiedNotification` and
  `PaymentRejectedNotification`, fanned out by `App\Services\NotificationService`.
  `NotificationController` adds authenticated routes `GET /notifications`
  (`notifications.index`, `?filter=unread`, paginated 20), `POST /notifications/{id}/read`
  (`notifications.read`), `POST /notifications/read-all` (`notifications.read-all`) and
  `GET /notifications/{id}/open` (`notifications.open`, marks read and redirects only to
  safe site-relative URLs). All queries are restricted to the authenticated user's own
  notifications (other users get 404); no permission was added. The application topbar
  shows a bell with an unread badge and an account-menu link; the inbox view
  (`resources/views/notifications/index.blade.php`) lists notifications with category
  icons, unread highlighting, read/read-all actions, unread filter and an honest note that
  in-app notifications are not an external delivery claim.
- **Notification triggers**:
  - Absences: `AttendanceAlertService::queueForSession` creates one database notification
    per active linked student/guardian account in the same school when the register is
    saved (respecting the school `attendance_absence_alert` switch and independent of
    guardian SMS phone verification), deduped per session/student/recipient by a
    `dedupe_key`; returns/forwards an `in_app` count in the flash message while keeping
    existing SMS queued/skipped counts and wording.
  - Announcements: `AnnouncementController::store` notifies on creation when published;
    `update` notifies only on draft→published transition (no duplicates on later edits).
    Recipients are active users of the same school matching the audience (`all`/`public`,
    `staff`, `teachers`, `students`, `parents`), excluding the author.
  - Payments: `FinanceService::verifyPayment` and `rejectPayment` notify linked active
    student/guardian accounts in the same school after the transaction succeeds (covering
    web, API and portal flows), deduped per payment/status; pending payments produce no
    notification, and verification/rejection remains a human finance decision.

### Tests

- New `NotificationInboxTest` (4 tests / 81 assertions): absence notification creation for
  linked student/guardian accounts, dedupe on re-submission, school isolation, inactive/
  foreign accounts skipped, disabled school switch suppressing in-app notices; announcement
  audience targeting (`students`, `staff`, `public`), draft suppression and publish
  transition, edit-idempotence, same-school/active checks; payment verified/rejected
  notifications on web finance actions with portal deep links and pending-payment silence;
  inbox authentication, ownership 404s, unread filter/counts, mark read/read-all and safe
  `open` redirects.
- Full suite: **149 tests / 2462 assertions** across 33 classes; **297 routes** (248 web +
  47 API v1 + 2 callbacks); 17 migrations (14 application + 3 framework); 81 permissions
  (unchanged); `view:cache` and Pint passed.

### CI / repository

- Repository initialized and pushed to `https://github.com/astawus/astu` (`main`, GitHub
  SHA-256 object format), closing K-44. `.github/workflows/ci.yml` updated to
  `actions/checkout@v7` (SHA-256 support) and `actions/cache@v5` (Node 24); added
  `tests/Unit/.gitkeep` so the empty unit-test directory exists in fresh clones. GitHub
  Actions run `49970976489` passed all three jobs: `tests` (149 tests / 2462 assertions on
  SQLite), `lint` (Pint) and `static` (Composer validate, `php -l`, route/view compile).

## [Unreleased] — hardening pass 11 (2026-12-17)

### Added

- **Platform settings screen (K-09/K-13 resolved)**: `Platform\SettingsController`
  (`GET /platform/settings`, `POST /platform/settings`, names `platform.settings.index` /
  `platform.settings.update`, guarded by `platform.schools.view` + `platform.settings.manage`)
  manages `platform_name`, `support_email`, `support_phone` and `maintenance_notice` in the
  previously unused `system_settings` key/value table via `SystemSetting::put()` and the new
  `SystemSetting::values()` batch reader. Every change is audited as
  `platform.settings_updated` (old → new values). The application layout now uses the stored
  platform name in every page title and renders a dismissible warning banner for all signed-in
  users whenever `maintenance_notice` is non-empty (clearing the field hides it; access
  control and data are never hidden). Sidebar Platform group gains a **Platform settings**
  link for holders of `platform.settings.manage`.
- **Finance payment instructions (K-13 resolved)**: `Finance\SettingsController`
  (`GET /finance/settings`, `POST /finance/settings`, names `finance.settings.index` /
  `finance.settings.update`, guarded by `finance.configure`) stores per-school
  `payment_instructions` (≤2000 chars) and `payment_contact` (≤150 chars) in the school
  `settings` JSON and audits `finance.settings_updated`. Portal invoice pages
  (`resources/views/portal/invoice.blade.php`, student and parent) render the instructions
  and contact card above the payment forms when configured. `finance_officer` now receives
  `finance.configure` in `AccessControlSeeder`; sidebar Finance group gains a
  **Payment instructions** link.
- **Message oversight list (K-13 resolved)**: `GET /messages/oversight`
  (`messages.oversight`, guarded by `messages.oversight`) added to `MessageController`
  before the `{thread}` binding. `MessageController@oversight` lists every school-scoped
  conversation with creator, participants, message count and latest message, supports
  searching by subject, message body or creator name, and links to the existing thread view
  (which already allows `messages.oversight` holders to read non-participant threads).
  `principal` now receives `messages.oversight`; staff/teacher users with `messages.use`
  also get a sidebar **Communication** section with **Messages** and (for moderators)
  **Message oversight** links.

### Tests

- New `AdministrationSurfacesTest` (3 tests / 62 assertions): platform settings permission
  boundaries, persistence, audit, validation, title/maintenance banner rendering and clearing;
  finance instructions permission boundaries, per-school tenant isolation, validation, audit
  and rendering on the student portal invoice; message oversight permission boundary, school
  isolation, search filtering/none state and moderator thread access.
- Full suite: **145 tests / 2381 assertions** across 32 classes; **293 routes** (244 web +
  47 API v1 + 2 callbacks); 17 migrations (14 application + 3 framework); 81 permissions
  (grants only changed); `view:cache` and Pint passed. Local `AccessControlSeeder` re-run.

## [Unreleased] — hardening pass 10 (2026-12-16)

### Added

- **Portal web online payment initiation (K-53 resolved)**:
  - Student and parent portal invoice pages (`resources/views/portal/invoice.blade.php`)
    now resolve the school's online gateway via `PaymentManager` and show the gateway
    provider/mode (`live` or `sandbox`) or the honest unconfigured reason. When available,
    an **Initiate online payment** form accepts `amount` (≤ outstanding balance) and an
    optional `payer_phone`, with clear live/sandbox copy; when unavailable, the manual
    reference form remains.
  - New authenticated web routes `POST /portal/student/invoices/{invoice}/payments/initiate`
    (`portal.student.invoices.initiate`) and
    `POST /portal/parent/children/{student}/invoices/{invoice}/payments/initiate`
    (`portal.parent.invoices.initiate`) in `StudentPortalController@initiatePayment` /
    `ParentPortalController@initiatePayment`. Both enforce portal ownership/child link
    (403 otherwise), reject paid invoices, validate through `PortalOnlinePaymentRequest`,
    call `PaymentService::initiateOnlinePayment()` (creates a **pending** payment only —
    no auto-verification, no fake success), audit `finance.payment_initiated`, flash the
    gateway message and expose a provider redirect link when returned (new tab). Sandbox
    applies no network calls; missing/`test` integrations return the validation error.
- **Staff attendance lock and correction workflow (K-50 resolved)**:
  - Migration `2026_12_16_184235_create_staff_attendance_lock_and_corrections_tables`
    (applied on local MariaDB) adds `staff_attendance_locks` (`school_id`, `date`, locker,
    `locked_at`, unique `school_id`+`date`) and `staff_attendance_corrections`
    (`staff_attendance_id`, old/new status and remarks, `reason`, requester, reviewer,
    `review_remarks`, status, `reviewed_at`, school index); models
    `StaffAttendanceLock` and `StaffAttendanceCorrection`.
  - New permissions (catalogue now **81**) and role grants: `staff.attendance.lock`
    (`principal`, `hr_officer`), `staff.attendance.correct` (`hr_officer`),
    `staff.attendance.approve` (`principal`); `school_admin` receives all via wildcard.
  - Register page (`staff/attendance.blade.php`) shows lock state/locker and, once locked,
    read-only rows with correction status and a **Correct** request modal; `POST
    /staff/attendance/lock` locks a date that has marked records (422 when already locked
    or empty; `staff.attendance_locked` audit) and direct `POST /staff/attendance` saves on
    a locked date abort with 423.
  - Correction requests (`POST /staff/attendance/records/{record}/corrections`,
    `staff.attendance.correct`) are accepted only for locked dates, require a status or
    remark change, block duplicate pending requests, and audit
    `staff.attendance_correction_requested`. Review screen (`/staff/attendance/corrections`,
    `staff.view`) lists pending/approved/rejected/all requests; approval/rejection
    (`staff.attendance.approve`, 422 on re-review, tenant-scoped 404) audits
    `staff.attendance_correction_reviewed` and approval updates status/remarks in a
    transaction while rejection leaves the record untouched.
  - Approving leave now skips locked attendance dates, reports the skipped count in the
    flash message and audit description, and leaves locked rows unchanged.

### Tests

- `PaymentSandboxWebhookTest` extended to 12 tests / 218 assertions: portal web invoice
  pages show unconfigured reason vs sandbox gateway state, student and linked-guardian web
  initiation create pending payments (`SBX-...`, audit, invoice unchanged, no HTTP),
  balance validation, cross-student/cross-child 403, and `test`-mode gateway 422 with no
  payment recorded.
- `StaffAttendanceAndLeaveTest` extended to 6 tests / 138 assertions: lock validation
  (empty register 422, re-lock 422, direct save 423, audit), permission boundaries,
  correction request rules (locked-only, no-op/duplicate rejection, cross-school 404),
  approval/rejection workflow and audit, and approved leave skipping locked dates.
- Full suite: **142 tests / 2319 assertions** across 31 classes; **288 routes** (239 web +
  47 API v1 + 2 callbacks); **17 migrations** (14 application + 3 framework); **86 tables**
  on local MariaDB; Pint/whole-project test and `view:cache` passed.

### Deferred / not done

- K-01 live SMS delivery, K-03/K-52 live payment credentials/wire specs and K-43 live
  SMTP/off-site verification remain pending external credentials; K-44 GitHub CI run
  awaits a git remote.

## [Unreleased] — hardening pass 9 (2026-12-16)

### Added

- **Bulk SMS campaign scheduling and per-school opt-in/rate controls (F-18, K-51 resolved)**:
  - Migration `2026_12_16_181638_add_scheduling_to_sms_campaigns_table` adds nullable indexed
    `scheduled_at` and nullable `failure_reason` to `sms_campaigns` (applied on local
    MariaDB); `SmsCampaign` gains status `scheduled`, `isScheduled()`, casts and
    fillable fields; `SmsCampaignFactory::scheduled()` state.
  - Campaign composer accepts `action=schedule` with a required future `scheduled_at`
    (interpreted in `APP_TIMEZONE`, default UTC); scheduled campaigns store status
    `scheduled` with no recipient outbox rows, can be dispatched early, or cancelled via
    delete (all audited: `sms.campaign_scheduled`, `sms.campaign_queued`,
    `sms.campaign_deleted`); campaign index/detail views show scheduled state, planned time
    and actions; failed campaigns show `failure_reason`.
  - `SmsCampaignLimits` reads per-school settings with defaults: `sms_campaigns_enabled`
    (`true`), `sms_campaign_max_recipients` (`2000`) and `sms_campaign_daily_limit`
    (`5000` campaign recipient messages per UTC calendar day, counted from
    `sms.campaign` outbox rows). Limits are enforced for send, schedule and draft/scheduled
    dispatch with validation errors, exposed in `GET /sms/campaigns/preview` (`limits`) and
    the composer (buttons disabled with reason), and editable on the Settings school form
    behind `settings.manage`; `SchoolProvisioner`/`SchoolFactory` seed the defaults.
  - New `SmsDispatchScheduledCommand` (`sms:dispatch-scheduled {--school=} {--limit=50}`)
    registered in `routes/console.php` as `everyMinute()->withoutOverlapping()`. It selects
    due `scheduled` campaigns across schools (or one school), re-resolves stored filters and
    enforces limits: temporary blockers (`disabled`, `daily_limit`) leave the campaign
    `scheduled` for retry on the next run; permanent blockers (school/recipients missing,
    per-campaign limit exceeded) mark it `failed` with audited `failure_reason`. Queued
    campaigns use the existing `SendSmsCampaignJob` path; `SmsCampaignService::process()`
    now records honest `failure_reason` when all recipients fail or no provider is
    configured.
  - No new permissions (catalogue remains 78) and no new routes (282 non-vendor routes
    unchanged).

### Tests

- `SmsCampaignTest` extended to 16 tests / 316 assertions: scheduling validation/audit/UI,
  scheduler due-only dispatch, early dispatch/cancel, disabled switch blocking send/schedule/
  draft dispatch while drafts still save, per-campaign and daily limits with per-school
  defaults, preview limits, scheduler deferral on daily/disabled blockers and permanent
  failure visibility, Settings school campaign controls save/validation. Suite is now
  **138 tests / 2223 assertions** across 31 classes; 282 routes (233 web + 47 API v1 + 2
  callbacks); 16 migrations (13 application + 3 framework); 84 tables on local MariaDB.

### Deferred / not done

- K-01 live SMS/provider delivery still awaits credentials/official wire specs; K-43 live
  SMTP/off-site verification and K-44 GitHub CI run remain deferred; scheduled campaign
  dispatch requires the Laravel scheduler to run every minute.

## [Unreleased] — hardening pass 8 (2026-12-16)

### Added

- **Bulk SMS campaign UI and audience filters (F-18)**:
  - `sms_campaigns` table/model/factory (`SmsCampaign`) with school scoping, JSON `filters`,
    statuses `draft|queued|processing|dispatched|failed`, `recipient_count`, `created_by`,
    `dispatched_at`; migration `2026_12_16_180000_create_sms_campaigns_table` applied locally
    on MariaDB.
  - Campaign composer (`SmsCampaignController`, routes `sms.campaigns.*` under
    `/sms/campaigns`): create/preview/save draft/show/dispatch/delete draft, campaign history
    and recipient delivery-status screen with status filter; sidebar and SMS outbox links.
  - Audience resolver `SmsAudienceResolver`: audiences `parents`, `teachers`, `staff`,
    `students`; filters `grade_level_id`, `section_id`, `guardian_scope` (`primary|all`),
    `verified_only`, `student_status` (`active|all`), `staff_status` (`active|all`);
    tenant-scoped queries, phone normalization and dedupe with `duplicates_skipped`,
    `missing_phone` and `invalid_phone` counts.
  - Campaign service `SmsCampaignService`: preview/create/dispatch/process; each recipient
    becomes a `NotificationOutbox` row (`event_type = sms.campaign`, morph to `SmsCampaign`,
    idempotency `campaign:{id}:{sha1(phone)}`); `SendSmsCampaignJob` processes chunks of 50
    through `SmsProvider::sendBulk()`; sandbox returns `sandbox_accepted` and delivery only
    moves to `delivered` via a signed callback; no provider records honest
    `pending_configuration`; a campaign becomes `dispatched` only when at least one message
    is accepted/`sandbox_accepted`, otherwise `failed`, with honest flash copy.
  - `SmsSegmentCalculator` GSM-7/UCS-2 character and segment counting (extension characters
    count 2; any non-GSM character switches the whole message to UCS-2), mirrored in the
    composer's live counter.
  - New permission `sms.campaigns` (catalogue now 78 permissions) granted to `school_admin`
    via wildcard, `principal` and `ict_admin` (plus `sms.view` for `ict_admin`); `sms.view`
    controls campaign list/detail, `sms.campaigns` controls create/preview/store/dispatch/
    destroy. The idempotent seeder was re-run locally.
- **CI workflow (K-44)**: replaced `.github/workflows/tests.yml` with
  `.github/workflows/ci.yml` containing three jobs on PHP 8.3: `tests` (Composer install,
  `.env`/key generation, `php artisan test --compact`), `lint` (`vendor/bin/pint --test
  --format agent`) and `static` (`composer validate --strict --no-check-publish`, `php -l`
  over PHP paths, `route:cache` + `view:cache` compile checks). YAML parsed locally with
  Symfony YAML; each command ran locally and passed. The workflow has not run on GitHub yet
  because this directory is not a git repository with a remote.

### Tests

- New `SmsCampaignTest` (10 tests / 184 assertions): preview filters, dedupe/missing/invalid
  phone counts, tenant exclusion, teacher/staff/student portal audiences, validation and
  mismatched-section rejection, RBAC, draft save/delete, sandbox dispatch + signed receipt
  delivery, no-provider `pending_configuration`, processed-campaign protection, cross-school
  isolation and segment calculator. Suite is now **132 tests / 2091 assertions** across 31
  classes; 282 routes (233 web + 47 API v1 + 2 callbacks); 15 migrations (12 application + 3
  framework). `vendor/bin/pint --test --format agent` passes after formatting one
  pre-existing test import.

### Deferred / not done

- K-43 (live SMTP/off-site verification) remains deferred; `.env`/`.env.example` stays ready.
- Live Ethio telecom/Afromessage SMS and Telebirr/CBE Birr/eBirr credentials/wire specs remain
  pending authorization; bulk campaigns dispatch through the existing provider contract and
  are sandbox-verified only. Campaign scheduling and per-school opt-in/rate controls were
  implemented in pass 9.

## [Unreleased] — hardening pass 7 (2026-12-16)

### Added

- **REST/JSON API v1 (F-23, approved dependency `laravel/sanctum` 4.5.0)**:
  - `routes/api.php` with 47 routes under `/api/v1` (named `api.v1.*`), 13 API controllers in
    `app/Http/Controllers/Api` and 12 Resources in `app/Http/Resources` (plus
    `WebhookController`).
  - Bearer-token authentication: `POST /api/v1/auth/login` (username/email + password,
    optional `device_name`, returns one Sanctum token), `GET /auth/me`,
    `POST /auth/logout`, `POST /auth/logout-all`, `GET /auth/tokens`,
    `DELETE /auth/tokens/{token}`. `User` uses `HasApiTokens`; migration
    `2026_12_16_165914_create_personal_access_tokens_table`.
  - `ResolveTenant` is API-aware: JSON 401 for suspended users, 403 for forced password
    change, school-linked users resolved normally, platform admins use `X-School-Id`
    (unknown/inactive 404; absent = no school context; school endpoints 403).
  - Rate limiters in `AppServiceProvider`: `api` (60/min per user/IP) and `api-auth`
    (5/min per `login|ip`).
  - Endpoints: health, school summary, academic years/grade levels/subjects, students
    (list/show/published results), teachers/staff, attendance session/student history, exams
    (teacher section restrictions), LMS courses/detail (draft visibility rules), finance
    invoices/payments + record pending payment + verify/reject/release-reference, SMS
    outbox/logs, analytics overview, student portal (profile/results/attendance/courses/
    invoices/manual payment submit/online initiation) and parent portal for linked children
    (children/results/attendance/invoices/manual payment submit/online initiation).
- **Payment integration sandbox readiness (F-19/F-20/F-22)**:
  - `App\Services\Payments`: `PaymentGateway` interface, `HandlesPaymentCallbacks` trait
    (HMAC-SHA256 `X-IEMS-Signature` + generic callback normalization), `HttpPaymentGateway`
    (live generic adapter with configurable `base_url`, `initiate_path` default
    `payments/initiate`, `verify_path` default `payments/verify`, bearer key, merchant/short
    code; never verifies), `SandboxPaymentGateway` (`sandbox_initiated`, `SBX-...`
    reference, no network; `reconcile` → `sandbox_no_ledger`), `PaymentManager` (online
    providers `telebirr`, `cbe_birr`, `ebirr_kafi`, `ebirr_coopay`; live requires
    `base_url`+`api_key`+`merchant_id`+`webhook_secret`; sandbox requires `webhook_secret`;
    live preferred; `unconfiguredReason()`), `PaymentService::initiateOnlinePayment()`
    creating only a **pending** payment (audit `finance.payment_initiated`), and
    `PaymentWebhookService`.
  - Payment callback webhook `POST /payments/callback/{provider}` (registered in
    `bootstrap/app.php` outside web/api middleware): persists raw payload in
    `payment_webhooks` with `signature_valid`, rejects invalid signatures (400), resolves
    integration by provider slug (`sandbox:` prefix supported) + payload `school_id`/
    `school_code`/`merchant_id` hints (unknown 404, ambiguous 422), normalizes statuses
    (`confirmed`/`failed`/`pending`/`unknown`), dedupes idempotently, matches a pending
    payment in the same school/provider by `provider_transaction_id` or `reference` with
    amount (±0.01)/currency/invoice/reference checks and leaves it **pending** (audit
    `finance.webhook_matched_pending_verification`), quarantines mismatches/failed/pending/
    unsupported/invalid JSON (`processed=false`, `error`, HTTP 202, audit
    `finance.webhook_quarantined`); never verifies or rejects a payment.
  - Migration `2026_12_16_170000_extend_payment_webhooks_for_callbacks`: nullable `school_id`
    FK and `provider_transaction_id` on `payment_webhooks` plus unique index
    `payment_webhooks_provider_transaction_unique` on `(provider, provider_transaction_id)`;
    `PaymentWebhook` model updated.
  - `payments:reconcile {--school=} {--minutes=15} {--dry-run}` command inspecting stale
    pending online payments, calling the adapter `reconcile()`, only writing audit
    `finance.reconciliation_flagged` (never changes payment status); scheduled hourly at :15
    with `withoutOverlapping()` in `routes/console.php`.
  - `FinanceService::verifyPayment()`, `rejectPayment()`, `releasePaymentReference()`
    extracted and shared by web `Finance\PaymentController` and `Api\FinanceController`.
  - Settings validation accepts `mode = test|sandbox|live` and stores optional
    `initiate_path`/`verify_path`; SMS/payment integration settings copy explains sandbox.
- **SMS sandbox + delivery receipts (F-16, F-18 partial)**:
  - `SmsManager` resolves enabled live provider first, then enabled sandbox integration
    with `webhook_secret` to `SandboxSmsProvider` (name `sandbox:{provider}`,
    `SmsResult::sandboxAccepted()`, outbox status `sandbox_accepted`).
  - `SmsProvider` interface extended with `sendBulk(array $messages): array`,
    `verifyCallbackSignature()`, `parseCallback()`; `HandlesSmsCallbacks` trait for shared
    HMAC verification/payload normalization; live adapters loop `send()` for bulk.
  - SMS delivery callback webhook `POST /sms/callback/{provider}` (`SmsWebhookService`):
    resolves integration (incl. `sandbox:` + `school_id`/`school_code` hints), verifies
    signature (invalid 400 + `invalid_signature` log), parses payload (422 invalid/missing
    message id), matches outbox by `provider_message_id` within school/provider (404
    unmatched), transitions `accepted`/`sandbox_accepted` → `delivered` + `delivered_at`
    with audit `sms.delivery_confirmed`, logs duplicates as `duplicate` (200 no-op) and
    failed/pending/unknown as `ignored` (200 no status regression); every attempt appended
    to `sms_logs` (`direction = inbound`).
  - Settings test SMS reports `sandbox_accepted` with a warning that nothing was sent;
    SMS views show sandbox stats/status badges/copy.
- **Local sandbox commands and fixtures**:
  - `sandbox:configure {--school=} {--type=both|sms|payment} {--payment-provider=} {--force}`
    creates/updates an enabled sandbox integration with generated `webhook_secret` (audit
    `sandbox.configured`; refuses to overwrite enabled live integration without `--force`).
  - `sms:simulate-delivery`, `sms:simulate-bulk`, `payments:simulate-callback` (sign
    payloads with the stored secret and invoke the real webhook services; support fixtures
    and `--bad-signature`), shared `InteractsWithSandbox` trait.
  - Fixtures: `database/fixtures/sms-delivery-callback.json`,
    `payment-callback-success.json`, `payment-callback-failed.json`.
  - `.env.example` note that SMS/payment credentials live per school in encrypted
    integrations (not in `.env`), with sandbox mode available locally.

### Fixed

- `AdminAndDocumentsTest` expected Settings flash copy updated from `test/log mode` to
  `test mode` following the `test|sandbox|live` mode validation change.

### Tests

- New `ApiV1Test` (13 tests / 149 assertions), `SmsSandboxWebhookTest` (9 tests / 88
  assertions) and `PaymentSandboxWebhookTest` (10 tests / 175 assertions). Suite is now
  **122 tests / 1907 assertions** across 30 classes; 275 routes (226 web + 47 API v1 + 2
  callback routes); 14 migrations (11 application + 3 framework); schedule shows
  `db:backup`, `backup:files` and `payments:reconcile`.

### Deferred / not done

- K-43 (live SMTP/off-site verification) and K-44 (GitHub CI run) deliberately skipped for
  now; `.env`/`.env.example` configuration remains ready.
- Live Ethio telecom/Afromessage SMS and Telebirr/CBE Birr/eBirr credentials and official
  provider wire specs are still pending authorization; live adapters remain untested against
  real providers. Bulk SMS campaigns (F-18) remain partial (provider contract + sandbox
  simulation only; no campaign UI/audience filters).

## [Unreleased] — hardening pass 6 (2026-12-16)

### Added

- Approved leave auto-marks staff attendance (K-38): approving a leave request in
  `StaffController@reviewLeave` marks every date in the range as `on_leave` for that staff
  member in the same database transaction. Missing register rows are created and existing
  rows for those dates are updated with the remark `Approved {type} leave (auto-marked)`.
  Overlapping approvals update the same date instead of creating duplicates; rejected
  requests leave attendance untouched and other staff/schools are unaffected. The leave and
  attendance screens explain the behaviour, the success flash reports the number of days,
  and the `staff.leave_reviewed` audit description includes the auto-marked day count.
- Rejected payment reference release (K-47): new
  `POST /finance/payments/{payment}/release-reference`
  (`finance.payments.release-reference`, `finance.verify`) clears only
  `provider_transaction_id` on a `rejected` payment that has one, keeping the rejected
  status, rejection reason, reference and verifier. It audits
  `finance.payment_reference_released` with old/new values, shows a "Release reference"
  button on the Payments screen for verifiers, and allows the freed transaction ID to be
  submitted on a new payment.
- Grade levels are now hard-limited to Grades 7-12 (K-18): `storeGrade` and `updateGrade`
  validate `level` between 7 and 12, and the academic screen labels and number inputs use
  the 7-12 range.

### Tests

- Extended `AcademicAndDirectoryTest` (Grade 6 rejected on create and update with the
  existing grade unchanged), `StaffAttendanceAndLeaveTest` (approved leave auto-creates and
  updates attendance across the range, leaves colleagues and other schools untouched,
  overlapping leave updates in place, rejected leave creates nothing, register shows the
  remark, audit includes the count) and `FinanceIntegrityTest` (release-reference
  permission/tenant checks, rejected-only guard, UI action, audit, reuse of the freed
  transaction ID, pending-reference refusal). Suite is now **90 tests / 1495 assertions**
  across 27 classes; 226 web routes; 12 migrations (no new migration in pass 6).

## [Unreleased] — hardening pass 5 (2026-12-16)

### Added

- Duplicate payment-reference detection (F-21): a new migration
  (`2026_12_16_161124_add_unique_payment_reference_to_payments`) adds a unique index
  `payments_school_method_reference_unique` on
  `payments (school_id, method, provider_transaction_id)` (nullable references remain
  allowed). Staff and portal payment submissions validate the transaction ID with
  `App\Rules\UniquePaymentReference`, returning a 422 validation error when the same
  transaction ID was already recorded for that school and payment method; the same ID is
  still allowed under a different method or in another school. Applied to the local MariaDB
  database (12 migrations total).

### Fixed

- Bulk invoice generation from fee structures: the `FinanceService::generateInvoices()`
  transaction closure did not capture `$year`, so generating invoices threw an
  "Undefined variable $year" 500 error whenever a matching student/structure pair was
  billed. The closure now captures `$year`.

### Tests

- New `FinanceIntegrityTest` (3 tests / 81 assertions): staff/portal duplicate-reference
  validation, different-method/other-school/nullable-reference cases, database unique
  constraint backstop, and full bulk invoice generation coverage (grade-specific and
  school-wide structures, inactive structures/year/school isolation, existing-invoice skip,
  inactive and withdrawn students, re-run warning, no-structure warning, permission and
  tenant validation, audit row). Suite is now **88 tests / 1432 assertions** across 27
  classes; 225 web routes; 12 migrations.

## [Unreleased] — hardening pass 4 (2026-12-16)

### Added

- SMS "send test message" action (F-17): Settings -> SMS delivery now has a form
  (`POST /settings/sms-test`, named `settings.sms.test`, restricted to `sms.configure`) and
  shows the last five `sms_logs` rows. The action validates `to_phone` and optional
  `message` (max 320), creates a `notification_outbox` row with `event_type = sms.test`
  (`max_attempts = 1`, unique `test-sms:{school_id}:{uuid}` idempotency key) and dispatches
  `SendSmsJob`. The response and flash message reflect the honest outcome: `accepted`
  (provider acknowledged, not `delivered`), `pending_configuration` (no live provider was
  configured or the integration belonged to another school), `failed` (gateway error, no
  retry) or `queued` (worker not yet run). `settings.sms_test_queued` is audited.
- Fee type/structure administration: inline edit/delete forms on Finance -> Fees and new
  routes `PUT/DELETE /finance/fee-types/{feeType}` and
  `PUT/DELETE /finance/fee-structures/{feeStructure}` (`finance.manage`). Updates validate
  unique fee type codes per school and tenant-owned fee types, academic years and grades;
  deletion is blocked when a fee type still has structures or a structure is referenced by
  invoices. `finance.fee_type_updated`, `finance.fee_type_deleted`,
  `finance.fee_structure_updated` and `finance.fee_structure_deleted` are audited.
- LMS course editing and deletion: the course screen now renders an "Edit course details"
  form (for course managers) and a Delete course button for `lms.manage` holders. New route
  `DELETE /lms/courses/{course}` (`lms.courses.destroy`, `lms.manage`) refuses courses with
  enrolled students, removes lesson files, assignment attachments and submission files, and
  audits `lms.course_deleted`.

### Fixed

- `Lms\CourseController@show` now passes `$student` to `lms.courses.show`; the view
  referenced an undefined variable when a staff member opened a course, which previously
  caused a 500 error.

### Tests

- New `SmsTestMessageTest` (3 tests / 44 assertions) and `FeeAndCourseCrudTest`
  (2 tests / 87 assertions). Suite is now **85 tests / 1351 assertions** across 26 classes;
  225 web routes.

## [Unreleased] — hardening pass 3 (2026-12-16)

### Added

- Student number format settings (F-04): `schools.settings.student_number_format` is editable
  on the Settings screen with validation (`{CODE}`, `{YEAR}`, `{SEQ}` / `{SEQ:N}` with padding
  1–10), a live JavaScript preview, and a lock once any student number has been issued
  (`student_number_seq > 0` or any student, including archived, exists). Re-saving the
  unchanged format stays allowed; attempting to change it after issuance returns a validation
  error. New helpers: `StudentNumberGenerator::formatError()` / `preview()`.
- Email notification channel (F-11): school-scoped `email` notification template
  (`attendance_absence`), `EmailManager` transport diagnostics, `EmailNotifier`,
  `SchoolNotificationMail`, queued `SendEmailJob` (3 attempts, 5/10-minute delays), `EmailLog`
  with `queued`/`sending`/`sent`/`failed`/`unconfigured` statuses, and Settings cards for the
  email template editor, test email (`POST /settings/email-test`) and last 5 email logs.
  `SchoolProvisioner` seeds the default email template alongside SMS. Nothing is marked
  `sent` unless the mail transport is configured and accepts the message.
- File/environment backups (F-12): `backup:files` archives `storage/app/private`,
  `storage/app/public` and `.env` into `iems-files-YYYYMMDD_HHMMSS.zip` or AES-256-CBC
  encrypted `.zip.enc` (`IEMSENC1` + IV + ciphertext; key from `BACKUP_ENCRYPTION_KEY` or
  `APP_KEY`), writes a `.sha256` sidecar, prunes beyond `BACKUP_FILES_KEEP` / `--keep`, and
  optionally uploads to any configured filesystem disk (`BACKUP_OFFSITE_DISK`) with audit
  rows. New `backup:verify FILE [--checksum]` and `backup:restore-files ARCHIVE --target=DIR
  [--force]` commands (checksum validation, overwrite guard, zip-slip rejection),
  `BackupFileService`, daily 01:45 schedule in `routes/console.php`, and a platform-only
  Backups screen (`GET /platform/backups`, `GET /platform/backups/{filename}`) guarded by
  `can:backups.manage` + platform access with checksum display, safe download and
  `system.backup_downloaded` audit. New config: `backup.files.*`, `backup.offsite.*`.
- Rate limits for heavy endpoints (F-14): named limiters `exports` (10/min), `analytics`
  (20/min) and `reports` (30/min) keyed per user/IP in `AppServiceProvider`, applied to
  student export, attendance reports, analytics index/train, finance reports, school reports
  index/export and platform reports.
- CI pipeline (F-13): `.github/workflows/tests.yml` runs `composer install`, prepares `.env`,
  compiles Blade views and runs `php artisan test --compact` on PHP 8.3 with SQLite on push,
  pull request and manual dispatch.
- Feature tests: `SettingsAndRateLimitTest` (2 tests / 59 assertions),
  `EmailChannelTest` (2 / 40), `FilesBackupTest` (3 / 63). Suite is now **80 tests / 1220
  assertions** across 24 classes; 219 web routes; schedules `db:backup` 01:30 and
  `backup:files` 01:45.

### Changed

- `.env.example` documents the email transport honesty note and the backup/off-site
  variables (`BACKUP_FILES_PATH`, `BACKUP_FILES_KEEP`, `BACKUP_FILES_ENCRYPT`,
  `BACKUP_ENCRYPTION_KEY`, `BACKUP_OFFSITE_DISK`, `BACKUP_OFFSITE_PATH`).
- Platform sidebar shows a Backups link for users with `backups.manage`; platform backup
  list/download routes also sit inside the platform permission group, so school roles and
  `multi_school_admin` receive 403.

## [Unreleased] — hardening pass 2 (2026-12-16)

### Added

- Refund workflow: `GET /finance/refunds`, `POST /finance/payments/{payment}/refunds` and
  approve/reject routes (`finance.refund` required for decisions). Requests are only allowed
  against `verified` payments, pending/approved refunds reserve the refundable balance, and
  payments/invoices are never mutated (administrative records per specification). Audited;
  screen linked from the finance sidebar.
- Scholarship records: `GET/POST /finance/scholarships`, toggle and delete routes with
  percent/fixed discount validation (percent ≤ 100), optional fee type/year, active toggle
  and audit. No automatic invoice adjustment.
- LMS course discussions: course-scoped threads and flat replies, announcement flag for
  moderators, hide/restore moderation (`discussions.moderate`), participant/manager access
  rules and hidden-thread reply refusal.
- Course-completion certificates: auto-issued (`CRS-` number + 10-char verification code) on
  lesson completion; ownership-checked view route and public `/verify/{number}` support.
- Educational indicators management: school-scoped CRUD with unique code per school, unit and
  data-quality validation, search/filter and audit; new `indicators.manage` permission
  (catalogue now 77 permissions) granted to `principal` and `academic_director`.
- Profile editing: `PUT /profile` (`profile.update`) for name/email/phone with unique-email
  validation, privileged-field protection and `profile.updated` audit row.
- Guarded role deletion: `DELETE /roles/{role}` blocks system roles, platform roles for
  non-platform admins and roles assigned to users; detaches permissions before deleting;
  audited (`role.deleted`).
- Feature tests: `AcademicAndDirectoryTest`, `StudentRecordsAndAnnouncementsTest`,
  `FinanceWorkflowTest`, `LmsDiscussionsAndCertificatesTest`,
  `IndicatorsAndAccountManagementTest`. Suite is now **73 tests / 1058 assertions** across
  21 classes; 215 web routes.

### Fixed

- `TeacherController::store` and `StaffController::store` threw "Undefined array key
  employee_no" when the optional field was omitted; they now fall back to the generated
  employee number.
- `Staff` model was missing the `HasMany` import used by its attendance/leave relations.
- Public certificate verification now recognises course certificates as well as issued
  certificates.

## [Unreleased] — hardening pass (2026-12-15)

### Added

- Staff attendance register (`GET/POST /staff/attendance`) with daily upsert, active-staff
  validation, future-date rejection, remarks and stats; staff leave requests
  (`GET/POST /staff/leave`) with type/date validation, pending→approved/rejected review,
  reviewer tracking and status filtering. Models `StaffAttendance`/`LeaveRecord` gained
  relations.
- Automated database backups: `php artisan db:backup` (`DatabaseBackupCommand`,
  `config/backup.php`) writes a timestamped backup to `storage/app/backups` (`BACKUP_PATH`),
  uses `mysqldump` for MySQL/MariaDB (`DB_DUMP_BINARY`) or `VACUUM INTO` for SQLite, prunes old
  backups beyond `BACKUP_KEEP` / `--keep`, validates `--keep >= 1`, deletes partial files on
  failure, records a `system.backup_created` audit row and is scheduled daily at 01:30 in
  `routes/console.php`.
- Feature tests: `AnalyticsAndReportsTest`, `AcademicOperationsTest`, `LmsModulesTest`,
  `AdminAndDocumentsTest`, `StaffAttendanceAndLeaveTest`, `DatabaseBackupTest`. Suite is now
  **59 tests / 521 assertions**.
- PDF smoke coverage for report cards, transcripts and receipts (including unverified-receipt
  404) and certificate issuance/verification flow.

### Changed

- `AnalyticsController` monthly attendance grouping is driver-aware
  (`strftime` on SQLite, `DATE_FORMAT` on MySQL/MariaDB, `to_char` on PostgreSQL,
  `FORMAT` on SQL Server), making the analytics dashboard testable on SQLite.
- `ResolveTenant` is prepended before `SubstituteBindings` in middleware priority
  (`bootstrap/app.php`), so implicit route-model binding is tenant-scoped; cross-school
  bindings now return 404 before controller logic runs.
- `.env.example` updated to IEMS defaults (MariaDB `iems` database, local URL,
  database sessions/cache/queue, log mailer) plus backup variables (`BACKUP_PATH`,
  `BACKUP_KEEP`, `DB_DUMP_BINARY`).
- Documentation refreshed across status, testing, known-issues, roadmap, architecture and
  API guides; resolved known issues moved to a history section.

### Fixed

- `UserManagementController::storeRole` failed with "Undefined array key slug" when the
  nullable slug field was omitted; it now derives the slug.
- `CertificateController::store` failed with "Undefined array key title" when title was
  omitted; it now falls back to the certificate type label.
- `Staff::fullName()`, `Student::fullName()` and `Teacher::fullName()` produced double spaces
  when `middle_name` was null (breaking exact-name assertions/display); they now join
  non-empty name parts with single spaces.
- Staff attendance updates used `updateOrCreate` with a date-cast mismatch that could violate
  the `(staff_id, date)` unique index on SQLite; it now finds the existing row by date and
  updates it inside the transaction.

## [1.0.0] — 2026-12-15

First complete build: multi-school SMS + LMS + monitoring & evaluation on one student
identity. 36 automated tests / 211 assertions passed at initial build (hardened in the
Unreleased section above).

### Added — foundation

- Laravel 13 application on PHP 8.3 with MariaDB (SQLite for tests).
- Local Bootstrap 5.3.3, Bootstrap Icons and Chart.js assets (no npm/Vite build).
- `barryvdh/laravel-dompdf` for report cards, transcripts, certificates and receipts.
- Application layout, role-aware sidebar, flash partials, Bootstrap pagination, error pages
  (403/404/419/429/500/503), `/up` health endpoint.
- Laravel Pint configuration applied to the whole codebase.

### Added — platform and tenancy

- School registration and atomic provisioning (`SchoolProvisioner`): school, first
  administrator, school-scoped role, default grading scale, absence SMS template, audit row.
- Platform school context switching (`active_school_id`) and exit to platform-wide mode.
- `TenantContext`, `BelongsToSchool` global scope, `ResolveTenant` middleware and
  controller-level `ensureTenant()` checks.
- Cross-school reports and platform dashboard.

### Added — authentication and RBAC

- Username-or-email login, suspension handling, forced first-login password change.
- Custom RBAC: 76 permissions, 17 roles, `permission_role`, `user_roles` (school-scoped),
  `Gate::before` integration.
- School-scoped roles stripped of all `platform.*` permissions at seed time.

### Added — academic operations

- Academic years and terms with current-year handling; Grade 7–12 structure, sections,
  classrooms, subjects; quick setup.
- Configurable grading scale editor.
- Teachers, staff, staff attendance, leave records, teacher assignments, timetable periods
  and sessions.
- Admissions with `StudentNumberGenerator` (locked sequence, configurable format), duplicate
  detection requiring explicit confirmation, guardian records and phone verification,
  student/parent portal account provisioning.
- Attendance registers per section/subject/date; present/absent/late/excused; register
  locking; correction requests with approval workflow.

### Added — absence SMS

- Idempotent outbox (`notification_outbox`) with key
  `absence:{school}:{student}:{date}:{session}:{subject|general}`.
- Per-school template with placeholders; verified-guardian-only policy.
- `SendSmsJob` with `tries=1`, internal backoff and `max_attempts`.
- Afromessage and generic HTTP adapters; `SmsManager` live-mode/credential resolution.
- Honest `pending_configuration` state with reason when no gateway is live.
- Per-attempt `sms_logs` evidence, manual retry/cancel.
- School-level toggle (`attendance_absence_alert`) that suppresses alerts entirely.
- Approved non-absence corrections cancel queued alerts.

### Added — examinations and progression

- Exam types, weights, marks entry with explicit absences, question bank, student responses.
- Lifecycle with `result_approvals`: draft → submitted → approved → published → locked;
  immutability after publication.
- Item analysis: descriptive statistics plus discrimination/point-biserial when response data
  allows.
- Report cards and transcripts (PDF); certificates with public verification pages.
- Promotion decisions with criteria snapshots, proposal logic, apply/graduate guards.

### Added — LMS

- Categories, courses (free/paid, price, type), modules, lessons (text/video/file), lesson
  progress.
- Materials library with private downloads.
- Assignments with submissions and grading.
- Quizzes with questions, attempts and objective auto-marking.
- Internal messaging threads, participants and replies.
- `LmsAccessService`: LMS fee invoice (default 500 ETB), paid-course gate based on verified
  payments, idempotent enrolment.

### Added — finance

- Fee types and fee structures per year/grade; invoice generation for active enrolments.
- Payments with Ethiopian method labels, always created `pending`.
- Finance verification/rejection with receipt numbering and `Invoice::recalculate()` from
  verified payments only.
- Receipt PDF; finance reports (billed/collected/outstanding/collection rate/method mix).
- Student and parent portal invoice pages with self-service payment submission
  (ownership-checked, balance-validated).

### Added — monitoring & evaluation

- Live school dashboard (enrolment, attendance, finance, LMS, exam publication, audit).
- Analytics: enrolment by grade/gender, monthly attendance, subject performance, finance by
  category, LMS engagement.
- OLS regression: dataset guards (≥8 rows), singular-matrix refusal, train/test split,
  R²/MAE/RMSE, persisted model and predictions.
- Educational indicators table; school reports with CSV export; platform cross-school reports.

### Added — portals and public site

- Student portal: courses, results, attendance, invoices/payment submission.
- Parent portal: children list, results, attendance, invoices/payment submission.
- Public home and school pages (active schools only), announcements, certificate verification.

### Added — operations

- Audit logging for admissions, attendance, corrections, exam lifecycle, finance verification,
  promotions, settings, integrations and provisioning.
- 23 model factories and comprehensive feature tests.
- 18 root documentation files plus this changelog and `PROJECT_CONTINUATION.md`.

### Fixed

- `StudentAdmissionService::linkGuardian` no longer detaches and re-attaches the same guardian
  (which violated the `student_guardians` unique constraint); it now clears `is_primary` and
  updates the existing pivot.
- `Exam` model was missing the `academicYear()` relation required by `ResultService` eager
  loading; added.
- Student/parent invoice access returned 403 because portals lack staff `finance.*`
  permissions; dedicated ownership-scoped portal invoice and payment routes were added.
- Absence alerts ignored the school-level `attendance_absence_alert` setting; the service now
  honours it and a test covers suppression.
- School logos and ID-card images returned 404 without a storage symlink; documented and
  linked (`php artisan storage:link`).
- Invalid UTF-8 bytes in a few seeded strings/models were normalised to valid UTF-8.

### Security

- Tenant scoping on every tenant table; cross-school implicit binding yields 404.
- Portal ownership checks for student/parent resources.
- CSRF on all state-changing routes; hashed passwords; forced rotation; session invalidation
  on suspension.
- Integration credentials stored with `encrypted:array`; audit trail on sensitive actions.

### Known omissions in 1.0.0

- No live SMS delivery or delivery webhooks (no credentials; `delivered` never written).
- No live payment initiation, callbacks or auto-reconciliation.
- No refund/scholarship workflows beyond schema.
- No automated backups (database backup command added in the Unreleased hardening pass), REST
  API, email notifications or mobile apps.
- Analytics SQL was MySQL-specific and not exercised by the SQLite test suite (portable as
  of the Unreleased hardening pass).

Remaining planned work is tracked in `DEVELOPMENT_ROADMAP.md` (provider callbacks, backups,
CI, remaining coverage, accessibility/performance pass).
