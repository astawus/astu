# IEMS — Future Enhancements

Items here are **not implemented**. They are grouped by horizon, with the problem each solves.
Anything already built is in `MODULE_IMPLEMENTATION_STATUS.md`.

## 1. Next up (hardening the current release)

> Pass 7 completed: F-23 (REST/JSON API v1 with Sanctum tokens, 47 routes, API
> Resources, rate limiters and `ApiV1Test`), F-16 (signed SMS delivery receipts + sandbox
> driver + simulation commands/fixtures — live provider formats await credentials), F-19
> (payment gateway contract + generic live HTTP adapter + sandbox driver + pending-only
> initiation + signed callbacks/quarantine — live provider credentials/wire specs await
> authorization), F-20 (`payments:reconcile` scheduled hourly, flag-only, sandbox reports
> `sandbox_no_ledger`), F-22 (per-school `test|sandbox|live` modes with honest
> `sandbox_accepted`/`sandbox_initiated` labelling, no network calls).
>
> Pass 8 completed F-18 campaign UI and audience filters (composer, audiences
> parents/teachers/staff/students, grade/section/scope/verified/status filters, dedupe
> counters, GSM-7/UCS-2 segment counter, recipient preview, draft save/delete, queued
> `sendBulk` dispatch, sandbox `sandbox_accepted` + signed-receipt `delivered` history,
> `SmsCampaignTest` 10/184) and replaced the CI workflow with `.github/workflows/ci.yml`
> (tests + Pint lint + static checks), locally validated.
>
> Pass 9 completed F-18 campaign scheduling and per-school opt-in/rate controls
> (`scheduled` status + `scheduled_at`/`failure_reason`, `sms:dispatch-scheduled` every
> minute with deferral for disabled/daily-limit blockers, `SmsCampaignLimits` switch/max
> recipients/daily limit enforced in service/preview/composer and editable in Settings;
> `SmsCampaignTest` 16/316). F-18 remaining scope is live provider delivery only (K-01).
> K-43 (live SMTP/off-site verification) remains deferred until credentials exist; K-44
> (GitHub CI run) waits for a git remote to push to.
>
> Pass 10 closed K-53 (student/parent portal invoice pages now show gateway state/mode or
> the honest unconfigured reason and offer pending-only online payment initiation through
> `PortalOnlinePaymentRequest` and `portal.*.invoices.initiate`, audited and tested in
> `PaymentSandboxWebhookTest` 12/218) and K-50 (staff attendance register locking,
> locked-date correction requests and approve/reject review with 3 new permissions
> `staff.attendance.lock/correct/approve`, catalogue 81; approved leave skips locked dates
> and reports the skipped count; tested in `StaffAttendanceAndLeaveTest` 6/138).
>
> Pass 11 closed K-09 and K-13 with the administration surfaces: platform settings
> (`/platform/settings`, stored in `system_settings`, platform name in titles, maintenance
> notice banner, audited), finance payment instructions (`/finance/settings`, per-school,
> shown on portal invoices, audited; `finance_officer` granted `finance.configure`) and
> message oversight (`/messages/oversight`, school-scoped searchable thread list and
> moderator access; `principal` granted `messages.oversight`), covered by
> `AdministrationSurfacesTest` 3/62. The remaining deferred items are live provider
> delivery (K-01), live gateway wiring (K-03/K-52), live SMTP/off-site verification (K-43)
> and the GitHub CI run (K-44).
>
> Pass 12 implemented F-26 (in-app notification inbox): the framework `notifications` table
> is now used (K-09 closed) by `NotificationService` and four database notifications for
> attendance absences, published announcements and verified/rejected payments, with a
> topbar bell/unread badge, inbox list/unread filter, mark read/read-all, ownership-checked
> safe internal deep links, and `NotificationInboxTest` (4/81; suite 149 tests / 2462
> assertions / 33 classes). This is in-app only: no external delivery is claimed. K-44
> closed mid-pass: the repository was pushed to `https://github.com/astawus/astu` (`main`,
> SHA-256 object format), the workflow was updated to `actions/checkout@v7` and
> `actions/cache@v5`, `tests/Unit/.gitkeep` was added, and GitHub Actions run `49970976489`
> passed all three jobs (`tests` 149/2462, `lint`, `static`). The remaining deferred items
> are live provider delivery (K-01), live gateway wiring (K-03/K-52) and live SMTP/off-site
> verification (K-43).
>
> Pass 13 implemented F-28 (student CSV import wizard): a `students.import`-guarded wizard
> with CSV upload/template, header alias auto-mapping, column-mapping validation, dry-run
> preview with per-row validation and section capacity checks, confirm-time re-validation,
> CSV error report download, per-school/per-user temporary token storage and audit; the legacy
> `POST /students/import` endpoint delegates to the same service. Covered by
> `StudentImportWizardTest` (4 tests / 91 assertions; suite 153 tests / 2553 assertions /
> 34 classes; 303 routes: 254 web + 47 API v1 + 2 callbacks; no new permission or migration).
> Pushed to `astawus/astu` (`main`, commit `c79c672`); GitHub Actions CI run `49973652067`
> passed all three jobs (`tests` 153/2553, `lint`, `static`). Pass 47 reused the same
> three-stage wizard pattern for exam marks CSV import under the existing `exams.marks`
> permission and pass 48 reused it for guardians CSV import under the existing
> `guardians.manage` permission (see pass 47 and pass 48 history entries).
>
> Pass 14 implemented F-29 (timetable substitutions and exam invigilation rosters):
> `timetable_substitutions` + `TimetableSubstitutionController` (weekday/date-filtered
> index, request creation for sessions with a regular teacher on their weekday inside the
> academic year, pending or directly assigned substitutes, assign/replace, delete) and
> `exam_invigilations` + `ExamInvigilationController` (roster with roles lead
> invigilator/invigilator/reliever, optional classroom and notes, single lead per exam,
> duplicate teacher rejection, non-blocking same-date cross-exam warnings, remove).
> Substitute conflict checks reject the absent teacher, inactive/cross-school teachers,
> overlapping regular timetable sessions and conflicting same-date substitutions; all
> mutations are tenant-scoped (404) and audited. Two new permissions
> (`timetable.substitutions` for `academic_director`; `exams.invigilation` for
> `academic_director` and `exam_officer`; `school_admin` wildcard) bring the catalogue to
> 83; roles remain 17. Covered by `TimetableSubstitutionsAndInvigilationTest` (2 tests / 137
> assertions; suite 155 tests / 2690 assertions / 35 classes; 310 routes: 261 web + 47 API
> v1 + 2 callbacks; 19 migrations; 88 tables; 73 models; 27 factories). Live SMS/payment
> and SMTP/off-site verification remain deferred on credentials (K-01/K-03/K-43/K-52).
> Pushed to `astawus/astu` (`main`, commit `975a775`); GitHub Actions CI run `50114487091`
> passed all three jobs (`tests` 155/2690, `lint`, `static`).
>
> Pass 15 implemented F-30 (physical library catalogue, barcode/QR labels, lending and fines):
> `library_titles`, `library_copies` (school-unique barcodes, statuses, shelf locations) and
> `library_loans` plus `LibraryTitle`/`LibraryCopy`/`LibraryLoan` models and factories;
> catalogue browse/search (`library.catalogue.index`, `lms.view`) and staff management
> (`library.catalogue.manage`) with title/copy CRUD, uppercase validated or auto-generated
> `LIB-{SCHOOLCODE}-00001` barcodes, deletion guards and dependency-free pure-PHP Code 128B
> and QR (`IEMS:CP:{copyId}`) SVG labels at `GET /library/copies/{copy}/label`; circulation
> (`library.loans.manage`) with barcode/QR issue to active same-school students, one active
> loan per title per student, locked copies, overdue display, idempotent returns, late fine
> `fine_per_day * days_late` creating an unpaid `library_fine` invoice (`LIB-` prefix) via
> `FinanceService::nextInvoiceNumber` that still requires manual finance verification;
> finance invoice filter/create/show support for `library_fine`. New permissions
> `library.catalogue.manage` and `library.loans.manage` granted to `librarian`
> (`school_admin` wildcard), catalogue **83 -> 85**, roles remain 17; 10 new web routes.
> Covered by `LibraryCatalogueAndLendingTest` (3 tests / 169 assertions; suite 158 tests /
> 2859 assertions / 36 classes; 320 routes: 271 web + 47 API v1 + 2 callbacks; 20 migrations;
> 91 tables; 76 models; 30 factories). Live SMS/payment and SMTP/off-site verification remain
> deferred on credentials (K-01/K-03/K-43/K-52). Pushed to `astawus/astu` (`main`, commit
> `9ec5406`); GitHub Actions CI run `50137574478` passed all three jobs (`tests` 158/2859,
> `lint`, `static`).
>
> Pass 16 implemented F-34 (two-factor authentication for privileged roles): dependency-free
> RFC 6238 TOTP (`Totp`: SHA-1, 6 digits, 30 s, ±1 step, base32, provisioning URI) and
> `TwoFactorService` (encrypted secret and 8 bcrypt-hashed single-use recovery codes,
> replay protection), migration `2026_12_17_194719_add_two_factor_columns_to_users_table`
> (4 users columns), mandatory web enrolment for privileged/platform roles via
> `EnsureTwoFactorEnrollment`, throttled `/two-factor/challenge` web sign-in and
> `/profile/two-factor` setup/confirm/disable routes, admin reset
> (`POST /users/{user}/reset-two-factor`, `users.manage`, tenant/self/platform-admin
> guards, `user.two_factor_reset` audit), API `two_factor_code` enforcement (403 for
> unenrolled privileged accounts, 422 + `api-two-factor:` throttle on failures,
> `two_factor_enabled`/`two_factor_enrollment_required` fields) and audit actions. No new
> permissions/roles (85/17); 7 new web routes (327 routes: 278 web + 47 API v1 + 2
> callbacks); 21 migrations; 91 tables. Covered by `TwoFactorAuthenticationTest` (14 tests /
> 261 assertions) and updated `ApiV1Test` (13/150); suite 172 tests / 3121 assertions / 37
> classes. Limitations: web-only enrolment, no WebAuthn/push, existing API tokens
> unaffected, no recovery-code regeneration screen, optional for non-privileged users
> (K-56). Pushed to `astawus/astu` (`main`, commit `c75dfbf`); GitHub Actions CI run
> `50222004195` passed all three jobs (`tests` 172/3121, `lint`, `static`). Pass 28 later
> added API-token revocation when non-privileged users disable own 2FA and full
> session/token/remember-token revocation on admin 2FA resets, admin password resets,
> suspension and profile password changes. Pass 29 later added self-service recovery-code
> regeneration on `/profile/two-factor`.
>
> Pass 17 implemented F-36 (audit log export and retention): `GET /audit/export` (`audit.export`,
> `throttle:exports` 10/min) streams filtered UTF-8 CSV (`action`, `user_id`, `from`, `to`, `q`
> filters; tenant-scoped or platform-wide; snapshot bounded before the
> export audit row; spreadsheet formula prefixes neutralised) and records `audit.exported`;
> the audit screen adds an Export CSV button preserving filters and a retention note.
> `config/audit.php` (`AUDIT_RETENTION_DAYS`, default 365, minimum 30) and
> `audit:prune` (scheduled daily 02:15, `--dry-run`/`--days=`/`--force`, 1,000-row chunks,
> `system.audit_pruned` audit) provide configurable retention. Permission `audit.export`
> (granted to `multi_school_admin`, `principal`, `ict_admin`; `super_admin`/`school_admin` via
> wildcard) brings the catalogue 85 -> 86, roles remain 17; 1 new web route (328 routes: 279
> web + 47 API v1 + 2 callbacks); 21 migrations; 91 tables. Covered by
> `AuditLogExportAndRetentionTest` (6 tests / 61 assertions; suite 178 tests / 3182 assertions /
> 38 classes). Limitations: exports uncapped but rate-limited, formula neutralisation prefixes
> rather than strips, pruned rows recoverable only from backups, prune relies on the scheduler
> (K-57). Pushed to `astawus/astu` (`main`, commit `4db29cb`); GitHub Actions CI run
> `50224255588` passed all three jobs (`tests` 178/3182, `lint`, `static`).
>
> Pass 18 implemented F-38 (file upload scanning and type allow-lists): `config/uploads.php`
> defines named profiles (`student_photo`, `school_logo`, `library_material`,
> `lesson_material`, `assignment_attachment`, `assignment_submission`, `student_csv`) with
> allowed extensions, maximum sizes, disks and canonical MIME types; `App\Rules\ValidUpload`
> and `App\Services\UploadService` enforce safe filenames (path/control characters, leading
> dots, over-long names, blocked script/executable segments), size limits, allowed extensions
> and content signatures (PDF header, image `getimagesize` + 40M-pixel cap, OLE header,
> ZIP/Office expected internal entry, readable ZIP, MP4 `ftyp`, NUL-free UTF-8 CSV/TXT), and
> store accepted files under UUID names with verified extensions and canonical MIME.
> `App\Services\UploadScanner` performs chunked built-in EICAR and `<?php`/`<?=` script-tag
> checks and optionally runs a fail-closed external scanner via `UPLOAD_SCANNER_COMMAND` /
> `UPLOAD_SCANNER_TIMEOUT`; blocked scans audit `security.upload_blocked`. Applied to student
> admission/update photos, school logo, legacy CSV import, CSV wizard analyze, LMS library
> materials, lesson files, assignment attachments and student submission replacements, with
> old files deleted only after the replacement validates and stores. No new routes,
> permissions, roles, migration or tables (328 routes, 86 permissions, 17 roles, 21
> migrations, 91 tables unchanged). New `FileUploadSafetyTest` (6 tests / 87 assertions);
> suite 184 tests / 3269 assertions across 39 classes. Limitations recorded as K-58 (no
> bundled antivirus engine, archive entries not decompressed/scanned, legacy Office formats
> share the OLE signature, public logos remain public by design). Pushed to `astawus/astu`
> (`main`, commit `53a80d4`); GitHub Actions CI run `50372023461` passed all three jobs
> (`tests` 184/3269, `lint`, `static`).
>
> Pass 19 implemented F-39 (Content Security Policy and browser security headers):
> `App\Http\Middleware\SecurityHeaders` is appended as global middleware and registered on
> exception-rendered responses, generating a fresh per-request nonce and sending
> `Content-Security-Policy` (`default-src 'self'`; `script-src 'self' 'nonce-...'` with no
> script `unsafe-inline`/`unsafe-eval`; `style-src 'self' 'unsafe-inline'`; `img-src 'self'
> data:`; self-only fonts/connect/media/worker/manifest; `object-src 'none'`; `base-uri
> 'self'`; `form-action 'self'`; `frame-ancestors 'none'`) plus `X-Content-Type-Options:
> nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`,
> `Permissions-Policy`, `Cross-Origin-Opener-Policy: same-origin`,
> `X-Permitted-Cross-Domain-Policies: none`, and HTTPS-only HSTS (`max-age=31536000;
> includeSubDomains`). All 68 inline Blade handlers across 38 views moved to `data-confirm`,
> `data-auto-submit`, `data-print`, `data-mark-all`, sidebar toggle, refund-payment form and
> verify-search attributes handled by new external `public/assets/app.js` loaded by every
> HTML layout; remaining inline scripts carry `nonce="@cspNonce"` via a Blade directive in
> `AppServiceProvider`. No new routes, permissions, roles, migration or tables (328 routes,
> 86 permissions, 17 roles, 21 migrations, 91 tables unchanged). New `SecurityHeadersTest`
> (5 tests / 87 assertions); suite 189 tests / 3356 assertions across 40 classes.
> Limitations recorded as K-59 (style-src still allows inline styles, no CSP report
> endpoint, HSTS relies on Laravel seeing HTTPS, confirm/print/auto-submit UI depends on
> `app.js`). Pushed to `astawus/astu` (`main`, commit `e628589`); GitHub Actions CI run
> `50386256365` passed all three jobs (`tests` 189/3356, `lint`, `static`).
>
> Post-pass 19 fix (2026-12-19): dashboard role redirects corrected (`User::dashboardRoute()`
> now returns the defined `platform.dashboard`/`school.dashboard`/`teacher.dashboard`/
> `student.dashboard`/`parent.dashboard` routes instead of undefined `dashboard.*` names).
> New `DashboardRoutingTest` (5 tests / 55 assertions); suite 194 tests / 3411 assertions
> across 41 classes. Pushed to `astawus/astu` (`main`, commit `816adb1`); GitHub Actions CI
> run `50389841652` passed all three jobs (`tests` 194/3411, `lint`, `static`).
>
> Pass 20 implemented F-40 (encrypted database backups at rest): `db:backup` now encrypts
> MySQL/MariaDB `.sql` and SQLite dumps by default into `.sql.enc`/`.sqlite.enc` through
> `BackupFileService` (`IEMSENC1` magic, AES-256-CBC, random 16-byte IV, streamed 1 MiB
> chunks, key = SHA-256 of `BACKUP_ENCRYPTION_KEY`/`APP_KEY`) with `.sha256` sidecars;
> `--no-encrypt`/`BACKUP_DB_ENCRYPT=false` writes plain dumps. Temporary plaintext dumps are
> deleted in a `finally` block, partial outputs are cleaned up, and a missing key fails before
> any artifact/audit row. New `backup:decrypt FILE --output=FILE [--force]` performs an
> audited recovery decryption with an overwrite guard; `backup:verify` decrypt-verifies
> `.sql.enc`/`.sqlite.enc` (including the SQLite header) and the Backups screen shows
> database encryption state. No new routes, permissions, roles, migration or tables (328
> routes, 86 permissions, 17 roles, 21 migrations, 91 tables unchanged); `DatabaseBackupTest`
> 8/93, `FilesBackupTest` 3/69, suite 198 tests / 3492 assertions across 41 classes.
> Limitations recorded as K-60 (unauthenticated AES-256-CBC/sidecar trust, key loss, manual
> restore, database off-site still K-43). Local MariaDB verification produced a
> 254,696-byte encrypted dump that verified and decrypted to a readable 254,667-byte SQL file.
> Pushed to `astawus/astu` (`main`, commit `a653a02`); GitHub Actions CI run `50440431297`
> passed all three jobs (`tests` 198/3492, `lint`, `static`).
>
> Pass 21 replaced the unauthenticated backup cipher with `IEMSENC2` authenticated
> AES-256-GCM frames (random 12-byte base nonce, up to 1 MiB frames with per-frame nonce and
> AAD over magic/base nonce/index/final flag/length, 16-byte tags, empty-file final frame).
> New database/files backups always use `IEMSENC2`; legacy `IEMSENC1` AES-256-CBC archives
> remain readable for verify/decrypt. Tampering, reordering, truncation, trailing data and
> wrong keys fail with no partial output. No new routes, permissions, roles, migration or
> tables (328 routes, 86 permissions, 17 roles, 21 migrations, 91 tables unchanged);
> `DatabaseBackupTest` 9/102, `FilesBackupTest` 3/69, suite 199 tests / 3501 assertions across
> 41 classes. K-60 narrowed to legacy read-only archive integrity, key loss, manual restore
> and database off-site still K-43. Pushed to `astawus/astu` (`main`, commit `8865489`);
> GitHub Actions CI run `50441764310` passed all three jobs (`tests` 199/3501, `lint`,
> `static`).
>
> Pass 22 narrowed K-59 by moving all inline styles in CSP-covered Blade views into
> `public/assets/app.css` (`iems-*` utilities, public hero/school-card/school-hero, library
> label SVG and certificate print rules; app layout `@stack('styles')` removed) and emitting
> `style-src 'self'` without `'unsafe-inline'`. Four dynamic progress bars use quantized 5%
> width classes (`iems-w-pct-0` … `iems-w-pct-100`) with `role="progressbar"`/`aria-valuenow`;
> email and dompdf-only PDF templates keep inline styles because they are not CSP-governed
> HTML. `SecurityHeadersTest` expanded to 7 tests / 329 assertions (style-src without
> unsafe-inline, rendered app/public pages without inline styles, static scan of CSP-covered
> Blade views); suite 201 tests / 3743 assertions across 41 classes; no routes, permissions,
> roles, migrations or tables changed (328 routes, 86 permissions, 17 roles, 21 migrations, 91
> tables). Pushed to `astawus/astu` (`main`, commit `5744c0e`); GitHub Actions CI run
> `50444043883` passed all three jobs (`tests` 201/3743, `lint`, `static`).
>
> Pass 23 hardened accessibility and keyboard navigation (F-46 baseline): skip links and
> focusable `main#main-content` in all 7 HTML layouts, labelled sidebar/public navigation
> landmarks, `aria-current="page"` on 46 active sidebar links, descriptive account/
> notification/toggle labels, mobile sidebar `aria-controls`/`aria-expanded` state in
> `app.js` with Escape-close/focus return, decorative icons `aria-hidden` (868 static plus
> dynamic), `scope="col"` on 524 table headers, accessible name on the icon-only library copy
> delete control, labelled public certificate verification input, live-region flash/alert
> roles, heading-order fixes, and skip-link/`:focus-visible`/`prefers-reduced-motion` CSS.
> New `AccessibilityTest` 7 tests / 359 assertions; suite 208 tests / 4102 assertions across
> 42 classes; no routes, permissions, roles, migrations or tables changed (328 routes, 86
> permissions, 17 roles, 21 migrations, 91 tables). Remaining WCAG/contrast/inline-form-label/
> chart/PDF/focus-trap limits recorded as K-61. Pushed to `astawus/astu` (`main`, commit
> `b4a4993`); GitHub Actions CI run `50446205929` passed all three jobs (`tests` 208/4102,
> `lint`, `static`).
>
> Pass 24 followed up accessibility (F-46, K-61 narrowed): explicit `aria-label` names on
> all 87 controls in GET search/filter forms across 40 Blade views; mobile sidebar modal
> dialog semantics (`role="dialog"`/`aria-modal="true"`) with focus moved inside, Tab/Shift+Tab
> focus trap and focus restoration on Escape/toggle/overlay close; analytics `monthChart`
> and attendance `attendanceChart` canvases expose `role="img"`, descriptive labels and
> `aria-describedby` data tables (`monthChartData` in a `<details>`, `dailyBreakdown`);
> `AccessibilityTest` expanded to 10 tests / 503 assertions; suite 211 tests / 4246
> assertions across 42 classes; no routes, permissions, roles, migrations or tables changed
> (328 routes, 86 permissions, 17 roles, 21 migrations, 91 tables). Remaining K-61 limits:
> no full WCAG contrast/manual screen-reader audit, inline row edit/action controls outside
> GET forms rely on table context, PDFs not audited. Pushed to `astawus/astu` (`main`,
> commit `18ee075`); GitHub Actions CI run `50502133691` passed all three jobs (`tests`
> 211/4246, `lint`, `static`).
>
> Pass 25 added accessibility labels to non-GET forms (F-46, K-61 narrowed): explicit
> `aria-label` names on 439 previously unlabelled non-GET form controls across 45 Blade
> views (407 derived from nearest visible `<label>` context and 32 inline row/modal/dynamic
> controls given contextual labels), covering create/edit forms, modals, approval/feedback
> forms and inline table row actions; every non-GET control now has a programmatic label via
> `aria-label`/`aria-labelledby`, associated `<label for>` or wrapping label (one
> pre-existing attendance status radio labelled through `<label for>`); `AccessibilityTest`
> expanded to 12 tests / 1346 assertions with a quote/parenthesis-aware Blade tag scanner
> static scan of every non-GET form control and rendered non-GET labels on 11 index/create
> screens; suite 213 tests / 5089 assertions across 42 classes; no routes, permissions,
> roles, migrations or tables changed (328 routes, 86 permissions, 17 roles, 21 migrations,
> 91 tables). Remaining K-61 limits: no full WCAG contrast/manual screen-reader audit, PDFs
> not audited. Pushed to `astawus/astu` (`main`, commit `516507f`); GitHub Actions CI run
> `50504858075` passed all three jobs (`tests` 213/5089, `lint`, `static`).
>
> Pass 26 hardened query efficiency and streamed report exports (F-44 partial):
> `ResultService` grouped `averagesForStudents()`/`attendanceRatesForStudents()` aggregates
> with tenant-scoped exam/session filters; analytics risk, promotion review and bulk approval
> use batched aggregates with eager loading; `Student::primaryGuardian()` reuses loaded
> guardians; all four school CSV report exports stream in 500-row lazy chunks. New
> `QueryEfficiencyTest` 4/25, `ExamResultsTest` 4/41 and `PromotionTest` 4/28; suite **220
> tests / 5139 assertions** across 43 classes; no routes, permissions, roles, migrations or
> tables changed (328 routes, 86 permissions, 17 roles, 21 migrations, 91 tables). Pushed to
> `astawus/astu` (`main`, commit `eaae8c4`); GitHub Actions CI run `50514210327` passed all
> three jobs (`tests` 220/5139, `lint`, `static`).
>
> Pass 27 added composite query-path indexes (F-44 partial): migration
> `2026_12_19_184145_add_query_path_indexes.php` adds nine composite B-tree indexes on
> `student_enrollments`, `exams`, `exam_marks`, `attendance_records`, `invoices`, `payments`
> and `audit_logs`; on MariaDB it drops redundant single-column FK-leading indexes on
> `exam_marks.student_id` and `attendance_records.student_id` once composites exist, and
> rollback recreates a supporting FK-leading index before dropping a composite. New
> `QueryIndexCoverageTest` 1/18 asserts index names/column order; suite **221 tests / 5157
> assertions** across 44 classes; no routes, permissions, roles, views or tables changed
> (328 routes, 86 permissions, 17 roles, 22 migrations: 19 application + 3 framework, 91
> tables). Pushed to `astawus/astu` (`main`, commit `465c687`); GitHub Actions CI run
> `50525991296` passed all three jobs (`tests` 221/5157, `lint`, `static`).
>
> Pass 28 hardened credential/session lifecycle revocation: `CredentialRevocationService`
> transactionally deletes stored database sessions (optionally keeping the current id),
> revokes Sanctum API tokens and rotates `remember_token`; admin password/2FA resets,
> suspension toggle and update-to-suspended revoke the target's credentials (self-suspension
> via update refused with 422); profile password changes regenerate the current session and
> revoke other sessions/tokens; own non-privileged 2FA disable revokes API tokens while
> keeping browser sessions; forced-password users can log out. New
> `CredentialRevocationTest` 9/67; suite **230 tests / 5224 assertions** across 45 classes;
> no routes, permissions, roles, migrations, tables or views changed (328 routes, 86
> permissions, 17 roles, 22 migrations: 19 application + 3 framework, 91 tables). Pushed to
> `astawus/astu` (`main`, commit `2e67039`); GitHub Actions CI run `50528731122` passed all
> three jobs (`tests` 230/5224, `lint`, `static`).
>
> Pass 29 added self-service two-factor recovery-code regeneration (K-56 narrowed):
> `TwoFactorService::regenerateRecoveryCodes()` replaces the 8 bcrypt-hashed recovery codes
> while preserving the TOTP secret; `POST /profile/two-factor/recovery-codes` requires
> `current_password` plus a valid TOTP or remaining recovery code (throttled at 5 failed
> attempts/60 s per user+IP under `two-factor-regenerate:`), refuses accounts without enabled
> 2FA, invalidates old codes immediately, flashes the new codes once and audits success/failure
> (`auth.two_factor_recovery_codes_regenerated`/`auth.two_factor_recovery_codes_regenerate_failed`);
> `/profile/two-factor` exposes the form for enabled accounts including privileged accounts.
> `TwoFactorAuthenticationTest` expanded from 14/261 to 19/326; suite **235 tests / 5291
> assertions** across 45 classes; 1 new web route (329 routes: 280 web + 47 API v1 + 2
> callbacks); no permissions, roles, migrations, tables or dependencies changed (86
> permissions, 17 roles, 22 migrations: 19 application + 3 framework, 91 tables). K-56
> narrowed to WebAuthn/push factors and optional 2FA for non-privileged users. Pushed to
> `astawus/astu` (`main`, commit `b17801a`); GitHub Actions CI run `50597947869`
> passed all three jobs (`tests` 235/5291, `lint`, `static`).
>
> Pass 30 added audit CSV export row caps and cursor paging (K-57 partial):
> `config('audit.export_max_rows')` from `AUDIT_EXPORT_MAX_ROWS` (default 10000, floor 1);
> `GET /audit/export` validates optional `limit` (`1..cap`) and `after_id` (>=0), fixes the
> snapshot upper bound before writing `audit.exported`, streams rows ordered by id up to
> `limit`, returns `X-IEMS-Export-Limit`/`X-IEMS-Export-Truncated`/`X-IEMS-Export-Next-After-Id`
> headers (next header only when truncated) and records `limit`/`after_id`/`truncated`/
> `next_after_id` in the audit row; the audit screen displays the configured cap.
> `AuditLogExportAndRetentionTest` expanded from 6/61 to 8 tests / 117 assertions; suite
> **237 tests / 5347 assertions** across 45 classes; no routes, permissions, roles,
> migrations, tables or dependencies changed (329 routes: 280 web + 47 API v1 + 2 callbacks;
> 86 permissions, 17 roles, 22 migrations: 19 application + 3 framework, 91 tables). K-57
> narrowed to prefix-based formula neutralisation, scheduler-dependent destructive pruning
> and backup-dependent recovery. Pushed to `astawus/astu` (`main`, commit
> `e6ec4bb`); GitHub Actions CI run `50599589835` passed all three jobs
> (`tests` 237/5347, `lint`, `static`).
>
> Pass 31 added ZIP/Office archive entry scanning (K-58 narrowed): `UploadScanner` detects
> ZIP/Office Open XML magic, opens archives fail-closed, enforces
> `uploads.limits.max_archive_entries` (default 1000) and `max_archive_uncompressed_kb`
> (default 102400) against declared and streamed sizes, rejects encrypted entries, nested
> archives, unsafe entry paths and blocked script/executable entry extensions/segments, and
> streams decompressed entries in 64 KB chunks for EICAR/script-tag detection; blocked scans
> audit `security.upload_blocked` with the specific reason. `FileUploadSafetyTest` expanded
> from 6/87 to 8 tests / 121 assertions (including deflated compressed entries); suite
> **239 tests / 5381 assertions** across 45 classes; no routes, permissions, roles,
> migrations, tables, views or dependencies changed (329 routes: 280 web + 47 API v1 + 2
> callbacks; 86 permissions, 17 roles, 22 migrations: 19 application + 3 framework, 91
> tables). K-58 narrowed to no bundled antivirus engine, heuristic/signature detection,
> legacy OLE-sharing formats, public logos and optional external scanning. Pushed to
> `astawus/astu` (`main`, feature commit `0692b35`, compressed-entry test commit `8538545`);
> GitHub Actions CI run `50601597981` passed all three jobs (`tests` 239/5381, `lint`,
> `static`).
>
> Pass 32 added CSP violation report collection (K-59 narrowed): `SecurityHeaders` emits
> `report-uri`/`report-to` and `Reporting-Endpoints`, and the unauthenticated
> `POST /security/csp-report` endpoint (outside web/API middleware, throttled at
> 60 reports/min/IP) accepts legacy `application/csp-report` and `application/reports+json`
> payloads, ignores non-CSP report types, rejects unsupported/malformed/oversized/excessive
> bodies (415/400/413), sanitises and caps whitelisted fields, logs `csp.violation` to the
> daily `csp` channel with no DB/audit writes and returns 204 (settings in
> `config/security.php`). `SecurityHeadersTest` expanded from 7/329 to 11 tests / 396
> assertions; suite **243 tests / 5448 assertions** across 45 classes; 1 new route (330
> routes: 280 web + 47 API v1 + 2 callbacks + 1 CSP report); no permissions, roles,
> migrations, tables, views or dependencies changed (86 permissions, 17 roles, 22
> migrations: 19 application + 3 framework, 91 tables). K-59 narrowed to no report-only
> rollout, HTTPS-dependent HSTS and CSP not replacing output escaping. Pushed to
> `astawus/astu` (`main`, commit `cad488c`); GitHub Actions CI run `50603673797` passed all
> three jobs (`tests` 243/5448, `lint`, `static`).
>
> Pass 33 extended optional off-site upload (`BACKUP_OFFSITE_DISK`) to `db:backup` (K-60
> narrowed) through a shared `BackupOffsiteUploader`: `db:backup` accepts `--no-offsite` and
> uploads encrypted/plain dumps and `.sha256` sidecars under `BACKUP_OFFSITE_DATABASE_PATH`
> (default `backups/database`), auditing `system.backup_uploaded` on success and
> `system.backup_offsite_failed` on failure while keeping the local backup; `backup:files`
> keeps `BACKUP_OFFSITE_PATH` and `system.files_backup_uploaded`. `DatabaseBackupTest`
> expanded from 9/102 to 12 tests / 133 assertions; `FilesBackupTest` 3/69; suite **246
> tests / 5479 assertions** across 45 classes; no routes, permissions, roles, migrations,
> tables, views or dependencies changed (330 routes: 280 web + 47 API v1 + 2 callbacks + 1
> CSP report; 86 permissions, 17 roles, 22 migrations: 19 application + 3 framework, 91
> tables). Pushed to `astawus/astu` (`main`, commit `45e8445`); GitHub Actions CI run
> `50648276792` passed all three jobs (`tests` 246/5479, `lint`, `static`).
>
> Pass 34 added CSP report-only rollout and trusted-proxy HTTPS detection (K-59 narrowed):
> `security.csp.report_only` from `CSP_REPORT_ONLY` (default false) makes `SecurityHeaders`
> emit `Content-Security-Policy-Report-Only` with the full policy (including exception
> responses) while keeping reporting directives, and `config/trustedproxy.php` reads
> `TRUSTED_PROXIES` for Laravel's global `TrustProxies` middleware so configured proxies
> forwarding `X-Forwarded-Proto: https` enable HSTS while untrusted spoofed headers are
> ignored. `SecurityHeadersTest` expanded from 11/396 to 13 tests / 427 assertions; suite
> **248 tests / 5510 assertions** across 45 classes; no routes, permissions, roles,
> migrations, tables, views or dependencies changed (330 routes: 280 web + 47 API v1 + 2
> callbacks + 1 CSP report; 86 permissions, 17 roles, 22 migrations: 19 application + 3
> framework, 91 tables). Pushed to `astawus/astu` (`main`, commit `f881fd9`); GitHub Actions
> CI run `50650219102` passed all three jobs (`tests` 248/5510, `lint`, `static`).
>
> Pass 35 added API token expiry, `api`-ability enforcement and pruning: `config/sanctum.php`
> reads `SANCTUM_TOKEN_EXPIRATION` (minutes, default 43200 = 30 days; 0 disables) into
> `sanctum.expiration`; login issues `api`-ability tokens with explicit `expires_at` returned
> in the login JSON; Sanctum `CheckAbilities` is aliased as `abilities` and applied as
> `abilities:api` to the authenticated `/api/v1` group (403 missing ability, 401 expired)
> without replacing role permissions or tenant isolation; `sanctum:prune-expired --hours=24`
> runs daily at 02:30. `ApiV1Test` expanded from 13/150 to 16 tests / 161 assertions; suite
> **251 tests / 5521 assertions** across 45 classes; no routes, permissions, roles,
> migrations, tables, views or dependencies changed (330 routes: 280 web + 47 API v1 + 2
> callbacks + 1 CSP report; 86 permissions, 17 roles, 22 migrations: 19 application + 3
> framework, 91 tables). Pushed to `astawus/astu` (`main`, commit `3f2fbd6`); GitHub Actions
> CI run `50658525786` passed all three jobs (`tests` 251/5521, `lint`, `static`).
>
> Pass 36 extended F-30 with physical-library renewals, copy status lifecycle and PDF label
> sheets (K-55 narrowed): migration
> `2026_12_21_015542_add_renewal_and_lost_fields_to_library_tables.php` adds
> `library_titles.max_renews` (default 2, validated 0-10) and `library_loans.renewal_count`,
> `last_renewed_at`, `lost_at` and `lost_by`; `LibraryService::renewLoan()` renews active
> non-overdue loans within the limit, extending `due_date` by `loan_days`;
> `LibraryService::updateCopyStatus()` manages `available|lost|damaged|withdrawn` statuses,
> rejects direct `on_loan`, requires returns before damaged/withdrawn and lets an on-loan
> copy be marked lost (closing the loan as `lost` and invoicing only overdue days as an
> unpaid `library_fine`, no replacement fee; lost copies can be restored to `available`);
> new web routes `POST /library/loans/{loan}/renew`, `POST /library/copies/{copy}/status`
> and `GET /library/labels` (DomPDF A4 Code 128B + QR sheet for all copies or one
> `title_id`). `LibraryCatalogueAndLendingTest` expanded from 3/169 to 6 tests / 262
> assertions; suite **254 tests / 5618 assertions** across 45 classes; 3 new web routes
> (333 routes: 283 web + 47 API v1 + 2 callbacks + 1 CSP report); 1 new application
> migration (23 migrations: 20 application + 3 framework, 91 tables); 86 permissions; 17
> roles; no dependency changes. Migration verified on SQLite; local MariaDB was not running
> during this pass. Pushed to `astawus/astu` (`main`, commit `f059ec4`); GitHub Actions CI
> run `50712169627` passed all three jobs (`tests` 254/5618, `lint`, `static`).
>
> Pass 37 exposed the physical library read-only through API v1 and portal loan listings
> (K-55 narrowed again): `Api\LibraryController` serves `GET /api/v1/library/titles` and
> `/titles/{title}` (`lms.view`; `q`, `category`, `available_only`, counts, pagination
> 15/100), and `GET /api/v1/library/loans` and `/loans/{loan}` (`library.loans.manage`;
> `status`, `student_id`, `overdue`, `q`, computed overdue/estimated-fine/renew fields and
> read-only linked fine invoice) through `LibraryTitleResource`/`LibraryCopyResource`/
> `LibraryLoanResource`; `Api\PortalController` adds
> `GET /api/v1/portal/student/library-loans` and
> `GET /api/v1/portal/parent/children/{student}/library-loans` with ownership/linked-child
> checks (`403`; cross-school `404`), validated `status` filter, pagination 20/100 and an
> active/overdue/estimated-fine summary. `LibraryCatalogueAndLendingTest` expanded from
> 6/262 to 8 tests / 438 assertions; suite **256 tests / 5794 assertions** across 45
> classes; 6 new API v1 routes (339 routes: 283 web + 53 API v1 + 2 callbacks + 1 CSP
> report); no migration, permission, role, view or dependency changes (23 migrations,
> 91 tables, 86 permissions, 17 roles). Pushed to `astawus/astu` (`main`, commit
> `46cdf46`); GitHub Actions CI run `50715632889` passed all three jobs (`tests` 256/5794,
> `lint`, `static`).
>
> Pass 38 added physical-library replacement fees and daily overdue accrual (K-55 narrowed):
> migration `2026_12_21_180700_add_replacement_fee_and_daily_accrual_to_library_tables.php`
> adds `library_titles.replacement_fee` (default 0, validated 0-100000),
> `library_titles.accrue_fines_daily` (default false) and
> `library_loans.accrued_fine_days` (default 0); title/loan API resources expose
> `replacement_fee`/`accrue_fines_daily`/`accrued_fine_days`; `LibraryService::syncFineInvoice()`
> reuses one unpaid/partial `library_fine` invoice per loan, recalculating from verified
> payments only and adding the replacement fee when an on-loan copy is marked lost; new
> `AccrueLibraryFinesCommand` (`library:accrue-fines [--school=] [--dry-run]`, daily 02:00)
> accrues overdue daily fines for `accrue_fines_daily` titles into the same invoice, writes
> nothing in dry-run, skips already-accrued days and audits `library.fine_accrued`.
> `LibraryCatalogueAndLendingTest` expanded from 8/438 to 10 tests / 525 assertions; suite
> **258 tests / 5883 assertions** across 45 classes; 1 new application migration (24
> migrations: 21 application + 3 framework, 91 tables); 339 routes, 86 permissions and 17
> roles unchanged; no dependency changes. Pushed to `astawus/astu` (`main`, commit
> `3970c8d`); GitHub Actions CI run `50868129766` passed all three jobs (`tests` 258/5883,
> `lint`, `static`). Remaining limits: mutable one-invoice-per-loan model,
> scheduler-dependent accrual, lowering `fine_per_day` can lower an unpaid/partial invoice
> balance, and manual-only finance payment verification.
>
> Pass 39 added platform queue health monitoring and failed-job controls (F-41/F-44/F-45
> partial, K-62): `QueueHealthService` reads configured `queue.default`/`queue.failed.driver`
> and reports database `jobs` pending/reserved/delayed counts and oldest waiting timestamp,
> plus (for `database-uuids`) failed count/latest failure and the 50 most recent failed jobs
> with only sanitised/truncated first exception lines (no payloads/traces); non-database
> queues or unsupported failed-job drivers show honest warnings and `n/a`. New Platform >
> Queue health screen (`platform.queue.manage`, `super_admin`/`multi_school_admin` only)
> with `GET /platform/queue`, `POST /platform/queue/{uuid}/retry` (requeue stored payload on
> its configured connection/queue, attempts reset to 0, stale expired `retryUntil` cleared;
> invalid JSON, unknown/`sync` connections and push failures leave the failed row intact; a
> worker is still required) and `POST /platform/queue/{uuid}/forget` (delete failed record
> only); unknown UUID 404; audits `system.queue_job_retried`/`system.queue_job_forgotten`.
> New `QueueMonitoringTest` 5/97; suite **263 tests / 5985 assertions** across 46 classes;
> 3 new web routes (342 routes: 286 web + 53 API v1 + 2 callbacks + 1 CSP report); 87
> permissions; 17 roles; 24 migrations (21 application + 3 framework), 91 tables unchanged;
> no dependency changes. Pushed to `astawus/astu` (`main`, commit `419b686`); GitHub Actions
> CI run `50873345536` passed all three jobs (`tests` 263/5985, `lint`, `static`).
>
> Pass 40 added analytics dashboard aggregate caching and explicit freshness/refresh controls
> (F-41 partial, K-63): new `AnalyticsSummaryService` caches M&E dashboard aggregates per
> school and academic year (`analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at
> timestamp|0}`, or `.year.none`) with `computed_at` metadata; new `config/analytics.php`
> reads `ANALYTICS_CACHE_TTL` (default 300 s; `0` disables caching) and `.env.example` adds
> a commented optional entry. `AnalyticsController@index` consumes the service; the
> web-only `/analytics` dashboard displays the computed time and cached/live state, a lag
> warning and a **Refresh now** link (`?refresh=1`, preserving `academic_year_id`), and
> falls back to live computation with a visible notice if cache `get`/`put`/`forget` throws.
> New `AnalyticsCachingTest` 4/37; `QueryEfficiencyTest` 4/25 now uses `refresh=1` for live
> query-count assertions; suite **267 tests / 6022 assertions** across 47 classes; 342 routes,
> 24 migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles
> unchanged; no dependency changes. Pushed to `astawus/astu` (`main`, commit `2fb729f`);
> GitHub Actions CI run `50970079785` passed all three jobs (`tests` 267/6022, `lint`,
> `static`). Remaining F-41 limits: TTL lag without event invalidation, uncached API
> overview/report surfaces, no dedicated test for cache-store failure fallback (K-63).
>
> Pass 41 narrowed K-63 with event-driven analytics cache invalidation (F-41 partial): new
> `App\Services\Analytics\AnalyticsCacheInvalidator` (registered in `AppServiceProvider::boot()`)
> listens to `saved`/`deleted` on the 17 analytics-relevant models and bumps the per-school
> cache generation stored at `analytics.summary.version.school.{schoolId}` (UUID via
> `Cache::forever` when caching is enabled); cache keys now include the generation
> (`analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`,
> or `.year.none.version.{generation}`), so normal Eloquent writes recompute on the next
> request while other schools keep their cached summary; old-generation entries expire by TTL
> and invalidation is skipped when `ANALYTICS_CACHE_TTL=0`. `AnalyticsCachingTest` expanded
> from 4/37 to 5/54 (write-triggered recomputation and cross-school isolation); suite **268
> tests / 6039 assertions** across 48 classes; 342 routes, 24 migrations (21 application + 3
> framework), 91 tables, 87 permissions and 17 roles unchanged; no dependency or env changes.
> Pushed to `astawus/astu` (`main`, commit `6c08d9e`); GitHub Actions CI run `51000417134`
> passed all three jobs (`tests` 268/6039, `lint`, `static`). Remaining F-41 limits: raw
> SQL/query-builder bulk writes bypass model events and can lag until TTL/Refresh, uncached
> API overview/report surfaces, no dedicated tests for cache-store/invalidation failure
> fallbacks (K-63), and real-volume tuning.
>
> Pass 42 narrowed K-63 by caching `GET /api/v1/analytics/overview` and covering analytics
> cache-store/invalidation failure paths (F-41 partial): `AnalyticsSummaryService::overview()`
> shares `ANALYTICS_CACHE_TTL` and the per-school generation with key
> `analytics.overview.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
> (or `.year.none.version.{generation}`); `Api\AnalyticsController@overview` accepts optional
> `?refresh=1`, keeps existing payload keys and adds `data.cached` (`generated_at` is the
> payload `computed_at`); `AnalyticsCacheInvalidator` adds `Course` (18 models).
> `AnalyticsCachingTest` expanded from 5/54 to 8/106 with a shared failing-cache helper
> forcing cache-store `get`/`put`/`forget`/`forever` exceptions (web live fallback with
> notice, ignored invalidation write failure, API overview live fallback) plus API cache
> hit/refresh, cross-write and `Course` invalidation; suite **271 tests / 6091 assertions**
> across 48 classes; 342 routes, 24 migrations (21 application + 3 framework), 91 tables, 87
> permissions and 17 roles unchanged; no dependency or config/env changes. Pushed to
> `astawus/astu` (`main`, commit `88ea23a`); GitHub Actions CI run `51006331792` passed all
> three jobs (`tests` 271/6091, `lint`, `static`). Remaining F-41 limits: raw
> SQL/query-builder bulk writes bypass Eloquent events and can lag until TTL/Refresh, report
> surfaces remain uncached, and real-volume tuning remains open (K-63).
>
> Pass 43 narrowed K-62 by adding scheduled read-only queue health checks and reservation
> age (F-41/F-44/F-45 partial): `QueueHealthService::summary()` adds `oldest_reserved_at`
> (shown on Platform > Queue health); new `QueueHealthCommand` (`queue:health [--json]
> [--pending-minutes=15] [--failed-threshold=1] [--fail-on-warning]`) reads the summary
> without running, retrying or mutating jobs, warns `queue_not_monitorable`,
> `pending_jobs_stale`, `reserved_jobs_stuck` (older than connection `retry_after`),
> `failed_jobs_not_monitorable` and `failed_jobs_present`, rejects negative thresholds,
> logs `Log::warning` warning codes only (no payloads), renders JSON/text and exits failure
> only with `--fail-on-warning` and warnings present. Scheduled every 15 minutes with
> `withoutOverlapping()`; `QueueMonitoringTest` expanded from 5/97 to **9 tests / 138
> assertions**; suite **275 tests / 6132 assertions** across 48 classes; 342 routes, 24
> migrations (21 application + 3 framework), 91 tables, 87 permissions and 17 roles
> unchanged; no dependency or config/env changes. Pushed to `astawus/astu` (`main`, commit
> `f31c325`); GitHub Actions CI run `51047911646` passed all three jobs (`tests` 275/6132,
> `lint`, `static`). Remaining K-62 limits: scheduler-dependent logging only (no built-in
> paging/alerting, worker supervision/heartbeat or restart), database queue only (no
> Horizon/Redis/SQS dashboard), and real-volume tuning/scaling remain F-41/F-44/F-45.
>
> Pass 44 narrowed K-63 by caching the reports index summary with explicit freshness and
> refresh controls (F-41 partial): `AnalyticsSummaryService::reportSummary()` and
> `reportCacheKey()` cache the reports index aggregates per school/academic year with key
> `reports.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`
> (or `.year.none.version.{generation}`), sharing `ANALYTICS_CACHE_TTL` and the per-school
> generation (18 models); `ReportController@index` consumes it and `reports/index` shows
> computed time, cached/live/disabled/unavailable freshness, TTL lag warning and **Refresh
> now** (`?refresh=1`, preserving `academic_year_id`) only when caching is enabled and
> healthy, with live fallback and "Reports cache unavailable" on cache-store failure. CSV
> exports remain streaming live/uncached. `AnalyticsCachingTest` expanded from 8/106 to
> **11 tests / 153 assertions**; suite **278 tests / 6179 assertions** across 48 classes;
> 342 routes, 24 migrations (21 application + 3 framework), 91 tables, 87 permissions and
> 17 roles unchanged; no dependency or config/env changes. Pushed to `astawus/astu`
> (`main`, commit `62d32b9`); GitHub Actions CI run `51099384695` passed all three jobs
> (`tests` 278/6179, `lint`, `static`). Remaining F-41 limits: raw SQL/query-builder bulk
> writes bypass Eloquent events and can lag until TTL/Refresh, CSV exports stay live by
> design, and real-volume tuning remains open (K-63).
>
> Pass 45 narrowed K-61 by darkening low-contrast custom CSS colors and adding WCAG AA
> contrast regression tests: `public/assets/app.css` updates `--iems-accent` `#2f6fed` →
> `#2563d9` (matching `--iems-accent-soft` rgba), `--iems-muted` `#64748b` → `#566375`,
> `.nav-section` `#7f95ab` → `#8fa5ba`, `.stat-icon.green` `#178a52` → `#117a46`,
> `.stat-icon.amber` `#b57312` → `#8a5708`, `.badge-soft.amber` `#a86a0c` → `#8a5708`, and
> `.form-control`/`.form-select` border `#d8e0ea` → `#7f8da0`. `AccessibilityTest` expanded
> from 12/1357 to **14 tests / 1500 assertions** with two CSS contrast tests parsing
> `app.css` variables/rules and computing relative-luminance ratios: text/body/muted/accent/
> primary button hover/navy titles/form label/avatar/login brand ≥4.5:1, sidebar text on both
> gradient ends ≥4.5:1, six soft badges and five stat icons ≥4.5:1, and form-control borders
> ≥3:1 on white and page background. Suite **280 tests / 6322 assertions** across 48
> classes; 342 routes, 24 migrations (21 application + 3 framework), 91 tables, 87
> permissions and 17 roles unchanged; no dependency, config/env or Blade view changes.
> Pushed to `astawus/astu` (`main`, commit `11f369d`); GitHub Actions CI run `51105047369`
> passed all three jobs (`tests` 280/6322, `lint`, `static`). Remaining K-61 limits:
> automated checks cover the custom palette hooks only; full manual WCAG 2.1 AA contrast/
> colour-blind/screen-reader audit, PDF accessibility and Bootstrap component states outside
> `app.css` remain open.
>
> Pass 46 added a MariaDB 10.11 service `database` CI job running `migrate:fresh --seed
> --force`, `migrate:status` and the full suite on MariaDB, and made
> `DatabaseBackupTest::test_in_memory_sqlite_database_cannot_be_backed_up()` temporarily
> select `sqlite` `:memory:` and restore the prior default (class remains 12/133); local
> MariaDB completed all 24 migrations, 91 tables, 87 permissions and 17 roles after resuming
> a timed-out `migrate:fresh`. Suite **280 tests / 6322 assertions** across 48 classes; no
> routes, migrations, tables, permissions, roles, dependencies, config/env keys or Blade
> view changes. Pushed to `astawus/astu` (`main`, commit `050d9db`); GitHub Actions CI run
> `51110008801` passed all four jobs (`tests` 280/6322 on SQLite, `database` MariaDB
> migrations/seeders + 280/6322, `lint`, `static`). Remaining scale items stay F-41/F-44/F-45.
>
> Pass 47 added the exam marks CSV import wizard (Phase 7 product expansion): new
> `ExamMarkImportService` and `ExamMarkImportController` with 6 web routes under the existing
> `exams.marks` permission (wizard form, CSV template, analyze via the `student_csv` profile,
> dry-run preview with first 25 rows and error report, confirm upserting `exam_marks` on
> `exam_id` + `student_id`, preserving `entered_by`, writing `updated_by`, auditing
> `exam.marks_imported` and deleting temporary local-disk state), new
> `resources/views/exams/marks-import.blade.php` three-stage wizard and an **Import CSV** link
> on `resources/views/exams/show.blade.php`; mapping aliases cover `student_number`,
> `roll_number`, `marks_obtained`, `absent` and `remarks`, validation resolves active students
> enrolled in the exam's section and rejects ambiguous/mismatched roll numbers, duplicate
> students, invalid absence flags, absent-with-marks, out-of-range marks and long remarks, and
> locked/published exams block changes. New `ExamMarkImportTest` **4 tests / 109 assertions**;
> full suite **284 tests / 6437 assertions** across 49 classes; 348 routes (292 web + 53 API
> v1 + 2 callbacks + 1 CSP report); 24 migrations, 91 tables, 87 permissions, 17 roles and 8
> schedules unchanged; no dependency or config/env changes. Pushed to `astawus/astu` (`main`,
> commit `167d3a3`); GitHub Actions CI run `51117215885` passed all four jobs (`tests`
> 284/6437 on SQLite, `database` MariaDB migrations/seeders + 284/6437, `lint`, `static`).
> Remaining marks/guardian import work at pass 47 was the guardian wizard (delivered in
> pass 48); scale items stay F-41/F-44/F-45.
>
> Pass 48 added the guardians CSV import wizard (Phase 7 product expansion): new
> `GuardianImportService` and `GuardianImportController` with 6 web routes under the existing
> `guardians.manage` permission (wizard form, CSV template, analyze via the `student_csv`
> profile, dry-run preview with first 25 rows and error report, confirm linking via
> `StudentAdmissionService::linkGuardian()` in per-row transactions while reusing guardians by
> phone, keeping the first guardian primary and `phone_verified_at` null, auditing
> `guardian.imported` and deleting temporary local-disk state), new
> `resources/views/students/guardians-import.blade.php` three-stage wizard and an **Import
> guardians** button on `resources/views/students/index.blade.php`; mapping aliases cover
> `student_number`, `full_name`, `phone`, `relationship`, `alt_phone`, `email`, `address`,
> `language`, `preferred_channel`, `is_primary` and `is_emergency`, validation resolves only
> active same-school students and rejects duplicate student+phone rows, invalid phones/email,
> over-long values and invalid booleans/channel. New `GuardianImportWizardTest` **4 tests /
> 123 assertions**; full suite **288 tests / 6566 assertions** across 50 classes; 354 routes
> (298 web + 53 API v1 + 2 callbacks + 1 CSP report); 24 migrations, 91 tables, 87
> permissions, 17 roles and 8 schedules unchanged; no dependency or config/env changes.
> Pushed to `astawus/astu` (`main`, commit `d5190b8`); GitHub Actions CI run `51122509553`
> passed all four jobs (`tests` 288/6566 on SQLite, `database` MariaDB migrations/seeders +
> 288/6566, `lint`, `static`). Remaining product expansion at pass 48: F-24/F-25/F-27,
> mobile/PWA client, multi-language UI, general-ledger adjustments and report builder;
> scale items stay F-41/F-44/F-45.
>
> Pass 49 added the custom report builder with saved definitions and local snapshots (Phase 7
> product expansion): new `report_definitions` table/model/factory (`2026_12_23_020656`) with
> school-scoped unique names, `type` (`students|attendance|finance|results`), validated JSON
> `filters`, `schedule` (`none|daily|weekly|monthly`), snapshot state and 1/7/30-day due
> checks; new `ReportBuilderService` with school-scoped type-specific filters, allowed-key
> normalization, filter descriptions, dry-run previews (first 25 rows plus total, no writes),
> filtered streaming CSV exports in 500-row chunks and local-only snapshots under
> `reports/{schoolId}/definition-{id}.csv` (failures delete partial files, set
> `last_status=failed`/`last_error` and audit `report.snapshot_failed`; never emailed or
> uploaded); new `ReportDefinitionController` with 8 web routes under `reports.view`
> (index/preview), `reports.export` (CSV export and snapshot download) and the new
> `reports.custom` permission (create/edit/delete and manual snapshot), cross-school 404s,
> unique-per-school names, snapshot clearing on type/filter change and deletion cleanup with
> audits `report.definition_created`/`updated`/`deleted`; new `reports:run-scheduled
> {--school=} {--dry-run}` command (daily 02:45) processing due snapshots with honest
> failures and failure exit code; new `reports/custom/{index,preview}.blade.php` views plus a
> **Custom reports** link on the reports index; `AccessControlSeeder` adds `reports.custom`
> granted to `multi_school_admin`, `principal`, `academic_director`, `registrar`,
> `exam_officer` and `finance_officer` (plus `super_admin`/`school_admin` wildcards). New
> `CustomReportBuilderTest` **4 tests / 228 assertions**; full suite **292 tests / 6818
> assertions** across 51 classes; 362 routes (306 web + 53 API v1 + 2 callbacks + 1 CSP
> report); 25 migrations (22 application + 3 framework), 92 tables, 88 permissions, 17 roles
> and 9 schedules; local MariaDB migration/rollback/re-apply and seeder verified; no
> dependency or config/env changes. Pushed to `astawus/astu` (`main`, commit `c33c0c1`);
> GitHub Actions CI run `51227228758` passed all four jobs (`tests` 292/6818 on SQLite,
> `database` MariaDB migrations/seeders + 292/6818, `lint`, `static`).
>
> Pass 50 added opt-in scheduled custom report snapshot delivery (Phase 7 product expansion):
> new `2026_12_23_025535_add_delivery_settings_to_report_definitions_table` adds
> `delivery_email`, `delivery_offsite`, `last_delivery_at`, `last_delivery_status` and
> `last_delivery_error` to `report_definitions`; new `ReportDeliveryService` emails CSV
> snapshots through the existing `EmailNotifier::queueWithAttachment()`/`SendEmailJob`/
> `EmailManager`/`SchoolNotificationMail` pipeline (retries preserve the attachment;
> unconfigured `log` mailer records `EmailLog` `unconfigured` and is not accepted) and/or
> uploads `{REPORT_OFFSITE_PATH}/{school_id}/definition-{id}/{filename}` plus a `.sha256`
> sidecar to `REPORT_OFFSITE_DISK` (uploaded artifacts removed on failure), recording honest
> `sent|queued|uploaded|accepted|partial|failed` state and auditing
> `report.delivery_completed`/`partial`/`failed`; manual snapshots remain local only.
> Delivery configuration requires route access plus `reports.export` (existing settings
> preserved for `reports.custom`-only updates, 403 when attempting to set delivery); new
> `config/reports.php` reads optional `REPORT_OFFSITE_DISK`/`REPORT_OFFSITE_PATH`; views show
> delivery configuration/status honestly; `reports:run-scheduled` reports delivery counts and
> exits failure on any snapshot or delivery failure. New `ReportDeliveryTest` **3 tests /
> 133 assertions**; full suite **295 tests / 6953 assertions** across 51 classes; 362 routes
> (306 web + 53 API v1 + 2 callbacks + 1 CSP report); 26 migrations (23 application + 3
> framework), 92 tables, 88 permissions, 17 roles and 9 schedules; local MariaDB
> migration/rollback/re-apply and seeder verified; no dependency changes. Pushed to
> `astawus/astu` (`main`, commit `87d17e4`); GitHub Actions CI run `51234301313` passed all
> four jobs (`tests` 295/6953 on SQLite, `database` MariaDB migrations/seeders + 295/6953,
> `lint`, `static`).
>
> Pass 51 added explicit finance adjustment ledger records (Phase 7 finance follow-up):
> new `finance_adjustments` table/migration `2026_12_23_123141_create_finance_adjustments_table.php`
> and `FinanceAdjustment` model/factory (school/student cascade FKs, nullable academic_year/
> fee_type/invoice/refund/scholarship FKs with unique refund/scholarship sources, unique
> `ADJ-` reference, source `manual|refund|scholarship`, direction `credit|debit`, decimal
> amount/currency, reason, `recorded_by`/`recorded_at` and school+student/school+source
> indexes); `FinanceAdjustmentService` recording explicit manual entries (same-school student,
> direction, positive amount and reason), approved-refund credit-only entries (one per
> refund, capped at refund amount, deriving student/year/invoice) and active-scholarship
> credit-only entries (one per scholarship, fixed-discount cap when set, deriving
> student/year/fee type, optional same-student invoice) without mutating payments, receipts,
> refunds, scholarships or invoice balances/status; `Finance\AdjustmentController` adding 2
> web routes (`GET /finance/adjustments` under `finance.view`, `POST /finance/adjustments`
> under new `finance.adjust` with audit `finance.adjustment_recorded`) and a CSP-safe
> labelled view with a no-mutation notice; `finance.adjust` granted to `finance_officer`
> plus `school_admin`/`super_admin` wildcards. New `FinanceAdjustmentTest` **4 tests / 157
> assertions**; full suite **299 tests / 7128 assertions** across 52 classes; 364 routes (308
> web + 53 API v1 + 2 callbacks + 1 CSP report); 27 migrations (24 application + 3
> framework), 93 tables, 89 permissions, 17 roles and 9 schedules; local MariaDB
> migration/rollback/re-apply and seeder verified; no dependency or config/env changes.
> Pushed to `astawus/astu` (`main`, commit `b97744a`); GitHub Actions CI run `51335504811`
> passed all four jobs (`tests` 299/7128 on SQLite, `database` MariaDB migrations/seeders +
> 299/7128, `lint`, `static`). Remaining product expansion: F-24/F-25, mobile/PWA client,
> multi-language UI, more report data sources/formatting (F-27 scheduled email/off-site
> delivery is implemented; real SMTP/remote storage verification remains K-43) and a full
> double-entry general-ledger/accounting module with automatic postings (pass 51 added only
> explicit adjustment ledger records; automatic payment/invoice mutation is still
> intentionally not done); scale items stay F-41/F-44/F-45.
>
> Maintenance pass 52 added the local-only, idempotent `AbadirSecondarySchoolSeeder`
> (`ABADIR`; 16 users, 30 students, 8 teachers, 30 guardians, 3 courses, 2 exams, finance,
> attendance, timetable, library and announcements; production guard, manual invocation via
> `db:seed --class=AbadirSecondarySchoolSeeder`; demo credentials local only) and fixed two
> seeded-data regressions: `ResultApproval::user()` missing relation (exam detail 500) and
> database-cache payloads under Laravel 13 `cache.serializable_classes=false` (array/scalar-only
> analytics/report cache payloads with collection rehydration; `ExamResultsTest` 4/44,
> `AnalyticsCachingTest` 11/167). Seeded MariaDB GET smoke checks verified student/parent/
> teacher/librarian pages, privileged 2FA redirects and cross-role 403 denials. Full suite
> **299 tests / 7145 assertions** across 52 classes; routes/migrations/permissions/dependencies
> unchanged. Commit `cba2ed3`; CI run `51397849239` passed all four jobs (`tests` 299/7145 on
> SQLite, `database` MariaDB migrations/seeders + 299/7145, `lint`, `static`). LMS materials
> remain `pdf/doc/docx/ppt/pptx/mp4/jpg/jpeg/png` uploads (max 50 MB) or external `video_url`
> links with no SCORM/H5P package support; exams use metadata + marks/question bank with marks
> CSV import and no exam-paper upload format.
>
> Feature pass 53 (2026-12-24) delivered exam-paper uploads, Aiken multiple-choice question
> import and SCORM 1.2/H5P lesson packages: new migration
> `2026_12_24_040600_add_exam_paper_and_lms_packages_tables.php` adds nullable paper metadata
> on `exams` and creates `lms_packages`/`lms_package_attempts` with `LmsPackage`/
> `LmsPackageAttempt` models/factories and `Lesson::package()`; section/tenant-authorised
> private PDF/DOC/DOCX exam-paper upload/download/delete (`exam_paper` profile, `exams/papers`,
> max 20 MB), safe old-file cleanup, `nosniff` streaming and audits; `AikenExamImporter` and
> `POST /exams/{exam}/questions/import` (`question_bank.manage`, `exam_aiken` profile max 1 MB)
> parse pasted/`.txt` blocks requiring two or more options and one `ANSWER: X`, continue
> numbering, cap at 500 questions, return structured per-question/line errors and write
> transactionally only when error-free; `LmsPackageService`/`Lms\PackageController` add
> SCORM 1.2 `.zip` and H5P `.h5p` package install/delete/launch/progress plus a public
> tokenised runtime asset route with new `scorm_package`/`h5p_package` active-content profiles;
> SCORM requires valid root `imsmanifest.xml` (no DOCTYPE/ENTITY, no SCORM 2004) with an
> existing entry point, H5P requires root `h5p.json` + `content/content.json` with transitive
> library/asset/cycle validation and topological sort; playback is a sandboxed iframe
> (`sandbox="allow-scripts"`, no same-origin) with `postMessage`, server-built `H5PIntegration`
> using locally vendored MIT `h5p-standalone` 3.8.2 (self-hosted, no CDN/npm/Vite change) and a
> SCORM `window.API` state shim; runtime assets require short-lived HMAC tokens bound to
> package/school/user with access revalidation, and only successful runtime responses use the
> `package_runtime` CSP/frame profile while normal responses remain strict. Progress is
> recorded only from actual runtime payloads in attempts (validated source/statuses/score
> bounds), never fakes completion, marks `LessonProgress` complete only when actually
> completed and audits install/delete/launch/progress. New `ExamPaperAndAikenImportTest`
> (**7 tests / 166 assertions**) and `LmsPackagesTest` (**9 tests / 572 assertions**); full
> suite **315 tests / 7901 assertions** across 54 classes; 373 routes (317 web + 53 API v1 + 2
> callbacks + 1 CSP report); 28 migrations (25 application + 3 framework), 95 tables, 80
> models, 35 factories, 89 permissions, 17 roles, 9 schedules; local MariaDB
> migration/rollback/re-apply verified; no permission/role/schedule/config/env changes. Commit
> `42e43ee`; CI run `51539318724` passed all four jobs (`tests` 315/7901 on SQLite, `database`
> MariaDB migrations/seeders + 315/7901, `lint`, `static`). SCORM 2004, external LRS/xAPI
> reporting and package authoring remain unsupported.
>
> Feature pass 54 (2026-12-24) delivered the public OpenAPI 3.1.0 contract for API v1:
> `App\Services\OpenApiSpecification` builds `GET /api/v1/openapi.json` (`api.v1.openapi`,
> `throttle:api`, no auth/tenant) from registered `api.v1.*` routes and declared operation
> metadata with sorted paths/operations, unique `operationId`s, path/query parameters, request
> bodies, `$ref` component schemas/responses, `bearerAuth` security (empty `security` for
> `openapi.json`/`health`/`auth/login`), `x-route-name`/`x-permission`/`x-tenant-scoped`
> metadata, `429` on every operation, `401`/`403` on secured routes, `404` on path-parameter
> routes and `LogicException` for unannotated routes; `OpenApiController@show` serves the
> document with normal API security headers/CSP. New `OpenApiSpecificationTest` 5 tests / 1790
> assertions; suite **320 tests / 9691 assertions** across 55 classes; 374 routes (317 web + 54
> API v1 + 2 callbacks + 1 CSP report); 28 migrations (25 application + 3 framework), 95
> tables, 80 models, 35 factories, 89 permissions, 17 roles, 9 schedules unchanged; no new
> dependencies/config/env keys/views/UI or payload changes. Commit `dc6f0ca`; CI run
> `51546954713` passed all four jobs (`tests` 320/9691 on SQLite, `database` MariaDB
> migrations/seeders + 320/9691, `lint`, `static`). At pass 54, client SDKs and mobile/PWA
> client remained.
>
> Feature pass 55 (2026-12-24) delivered a zero-dependency browser API client SDK and an
> installable PWA static-shell baseline: `public/assets/iems-api-client.js` (UMD/global
> `IemsApi` 1.0.0) exposes all 54 OpenAPI operationIds as methods and via `operation()` with
> path/query/body handling, `Accept`/`Authorization`/`X-School-Id` headers, `IemsApiError`,
> `AbortController` timeouts and login/logout token handling; static
> `public/manifest.webmanifest`/PNG icons, accessible script-free `public/offline.html`,
> `public/sw.js` (static assets/vendor cache only — API responses and authenticated HTML are
> never cached; network-first navigation fallback), PWA metadata partial in all 7 layouts and
> manifest-relative registration in `app.js`; `aria-label="Close"` on all 21 modal close
> controls; PDF templates gain WCAG AA contrast, `@page` margins, page-break protection,
> repeating headers and scoped table headers. New `ClientSdkTest` 3/65,
> `PwaBaselineTest` 5/93, `AccessibilityTest` 17/1701; suite **331 tests / 9994 assertions**
> across 57 classes; 374 routes, 28 migrations, 95 tables, 80 models, 35 factories, 89
> permissions, 17 roles and 9 schedules unchanged; no new dependencies/config/env keys. Commit
> `df8ffa4`; CI run `51639304688` passed all four jobs (`tests` 331/9994 on SQLite, `database`
> MariaDB migrations/seeders + 331/9994, `lint`, `static`). Remaining: native mobile wrapper,
> offline authenticated data/offline attendance capture with conflict resolution and push
> notifications; manual WCAG/PDF audits and live provider credentials remain open.
>
> Feature pass 62 (2026-12-26) implemented module 47: educational M&E dashboard and
> configurable indicator definitions. `IndicatorDefinition` holds the built-in 18-metric
> catalogue (student enrolment, registration trends, student attendance, absenteeism,
> academic achievement, examination results, pass rates, failure rates, student retention,
> promotion, graduation, dropout, LMS enrolment, LMS usage, learning progress, course
> completion, teacher workload and school performance) with school overrides/custom
> definitions merged by `effectiveForSchool()`; definitions store name, definition,
> numerator/denominator, calculation method, data source, reporting period, responsible
> unit, performance threshold/direction and data-quality status, map to fixed computed
> metrics (arbitrary formulas are not executed) and can be restored to defaults (deleting
> school rows). `MonitoringEvaluationService` evaluates all 18 indicators honestly from
> observed records (reusing `ComparativeAnalysisService::analyze()`) by school/year/term/
> grade/section/subject with registration trend (up to recent 12 months when unbounded),
> threshold statuses (`meets`/`below`/`above`/`no_threshold`/`no_data`), school-defined
> threshold disclaimer, academic-year-scoped retention/dropout (dropout = transferred +
> withdrawn proxy), term exclusion of promotion/graduation, subject note for enrolment
> indicators, teacher workload = active students per active teacher with matching
> assignments and school performance = unweighted mean of available observed percentage
> rates. `MonitoringEvaluationController` serves `GET /analytics/monitoring`
> (`analytics.monitoring`, `analytics.view`/`throttle:analytics`) and
> `GET /platform/reports/monitoring` (`platform.reports.monitoring`,
> `platform.reports.view`/`throttle:reports`); `IndicatorDefinitionController` serves
> `GET /indicators/definitions` (`analytics.view`) and definitions CRUD/restore
> (`indicators.manage`), tenant-scoped with `indicator_definition.created/updated/deleted/
> restored` audits. Shared `analytics/partials/monitoring-evaluation.blade.php` plus
> `analytics/monitoring.blade.php`, `indicators/definitions.blade.php`,
> `indicators/partials/definition-fields.blade.php` and `platform/reports/monitoring.blade.php`
> provide accessible Chart.js charts/data tables and management UI; `IndicatorController`/
> `EducationalIndicator` expose the new indicator fields; `ComparativeAnalysisService` adds
> a backward-compatible `matched` key. Migration
> `2026_12_26_114425_extend_indicators_for_monitoring_evaluation_dashboard.php` extends
> `educational_indicators` (`calculation_method`, `responsible_unit`,
> `performance_threshold`, `threshold_direction`) and creates `indicator_definitions`
> (33 migrations = 30 application + 3 framework, 97 tables; verified SQLite
> fresh/rollback/re-apply and fresh MariaDB 10.11 temporary database dropped afterward).
> New `MonitoringEvaluationTest` **5 tests / 260 assertions** and expanded
> `IndicatorsAndAccountManagementTest` **3 tests / 97 assertions**; updated
> `AccessibilityTest` to 17/1878 and `SecurityHeadersTest` to 13/487; `ComparativeAnalysisTest`
> now 4/189 after the backward-compatible `matched` key. Suite **376 tests / 11740
> assertions** across 65 classes; 403 routes (346 web + 54 API v1 + 2 callbacks + 1 CSP
> report); 33 migrations (30 app + 3 framework), 97 tables, 82 models, 37 factories, 151
> Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no
> permission/role/dependency/config/env or API v1 changes. CI run `51948576654` on commit
> `6cb7415` passed all four jobs including MariaDB 10.11 for pass 62 (latest prior CI run
> `51942463574` on commit `d8da04c` passed all four jobs for pass 61).
> Remaining: manual WCAG/PDF audits and live provider credentials remain open; indicator
> definitions select fixed computed metrics (no arbitrary formula execution) and thresholds
> are school-defined reporting aids, not automatic decisions.
>
> Feature pass 66 (2026-12-27) delivered F-49 bulk actions for marks, attendance and
> invoices: `resources/views/exams/show.blade.php` adds a `data-bulk-form`/`data-bulk-kind="marks"`
> toolbar (selection count/status live regions, score input with `step="any"`, Set score using
> `data-bulk-max`, Mark absent) and labelled per-student checkboxes only when `$canEditMarks`
> and the user has `exams.marks` (published exams hide them); score staging clears Absent and
> Mark absent stages absent with blank marks; existing `exams.marks.store` persists.
> `resources/views/attendance/mark.blade.php` adds `data-bulk-form`/`data-bulk-kind="attendance"`
> with status select, Apply status, Clear remarks and labelled checkboxes only on unlocked
> registers; `data-mark-all` is scoped to the closest form and dispatches `change` events so
> offline capture still tracks edits, and existing save/offline-sync persistence is unchanged.
> `resources/views/finance/invoices/index.blade.php` adds a finance-manage bulk due-date form
> (`data-confirm`, select-all + `invoice_ids[]` checkboxes, today-or-later due date, submit
> disabled until selection; paid/cancelled rows disabled). New web route `POST
> /finance/invoices/bulk` (`finance.invoices.bulk`, `can:finance.manage`) validates 1-200
> distinct tenant-scoped IDs and a today-or-later date, rejects any selection containing
> paid/cancelled invoices atomically, updates only `due_date` transactionally, audits
> `finance.invoices_bulk_due_date_updated` and redirects back; balances/statuses are untouched.
> `public/assets/app.js` adds `bulkSelection()` (excludes disabled), `selectedBulkInputs()`,
> `selectedBulkRows()`, `announceBulkStatus()`, `updateBulkFormState()`,
> `handleBulkAction()` with marks numeric range validation/`setCustomValidity` and attendance
> radio/remark `input`/`change` dispatch, plus change/input/click/init wiring;
> `public/assets/app.css` adds `.iems-bulk-toolbar` styles. New `BulkActionsTest` **4 tests /
> 73 assertions**; full suite **396 tests / 12550 assertions** across 69 classes; **406 routes**
> (348 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3
> framework), 98 tables, 83 models, 37 factories, 153 Blade views, 80 controllers, 89
> permissions, 17 roles and 9 schedules unchanged; no schema/permission/role/schedule/
> dependency/config/env changes and no API v1/OpenAPI/SDK change (still 55 operations).
> `vendor/bin/pint --dirty --format agent`, `node --check public/assets/app.js`,
> `view:cache`/`view:clear` and `git diff --check` clean. Automated local Chrome (CDP)
> verification covered marks staging + save persistence, attendance staging controls and
> invoice bulk due-date update + persistence, with the local demo database restored afterward;
> attendance save persistence was covered by automated tests only because the local demo
> database had pending pass 63 attendance-sync migrations, and physical-device/touch/actual
> screen-reader verification remains manual. Code commit `0238a40`; passes 63-66 are pushed to
> `origin/main`; follow-up CI fix commit `58be45a` (`fix: make onboarding test academic year
> unique`) and CI run `52077830154` on `58be45a` passed all four jobs including MariaDB 10.11,
> covering pass 66 (prior verified pass 62 run `51948576654` on commit `6cb7415`).
>
> Feature pass 67 (2026-12-27) delivered F-50 dark mode polish: external CSP-safe
> `public/assets/theme.js` is loaded synchronously before CSS through
> `resources/views/partials/theme-init.blade.php` in all 7 HTML layouts (`layouts/app`,
> `auth/login`, `auth/two-factor`, `public/home`, `public/school`, `public/verify`,
> `errors/layout`) so stored `localStorage` key `iems.theme` or system
> `prefers-color-scheme` sets `html[data-bs-theme]` before paint without inline
> scripts/styles. It follows live system-theme and cross-tab `storage` changes, updates
> accessible `data-theme-toggle` buttons (`aria-label`/`title` "Switch to dark/light theme"
> and decorative `data-theme-icon` sun/moon icon) and `meta[name="theme-color"]`
> (`#0e1621` dark / `#0f2b46` light), dispatches `iems:themechange` and exposes
> `window.IemsTheme` (`storageKey`, `get`, `set`, `toggle`, `chartPalette`, `chartColor`,
> `configureCharts`, `refreshCharts`). Shared `resources/views/partials/theme-toggle.blade.php`
> is wired into all 7 layouts; the three public/error layouts that referenced a missing
> `bootstrap-icons.css` now load the existing local `bootstrap-icons.min.css`.
> `public/assets/app.css` is organised around light/dark custom properties with dark
> Bootstrap palette variables, overrides legacy utility classes (`.bg-white`, `.bg-light`,
> `.text-bg-light`, `.table-light`, `.btn-light`/`.btn-dark`, outline buttons, alerts,
> `.input-group-text`, hero/school-hero variants), keeps intentional white-panel exceptions
> (`.qr-panel.bg-white`, `.library-label .bg-white`, `.school-hero .bg-white`), mirrors
> explicit dark tokens in an offline/system `@media (prefers-color-scheme: dark)` fallback
> and restores light print tokens; the parent results SVG performance chart uses
> `iems-svg-chart-label`/`track`/`good`/`bad` theme classes instead of hard-coded fills.
> Chart.js defaults and existing instances refresh from CSS chart tokens on theme changes,
> with `CHART_COLOR_TOKENS` mapping dataset colour literals across all 8 chart views.
> `public/sw.js` bumps the static cache to `v2` and precaches `assets/theme.js`;
> `public/offline.html` adds `color-scheme: light dark` while remaining script-free and
> style-attribute-free. New `DarkModeTest` **5 tests / 229 assertions** covers layout
> ordering/toggles/local assets, rendered pages/no un-nonced inline scripts, CSS dark
> variables/overrides/SVG classes, explicit/system/print token parity and chart-literal token
> coverage; `AccessibilityTest` **18 tests / 2023 assertions** adds dark WCAG AA contrast
> checks; `PwaBaselineTest` **5 tests / 99 assertions** adds cache v2, `theme.js` precache
> and syntax checks. Full suite **402 tests / 12922 assertions** across 70 classes; **406
> routes** (348 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application
> + 3 framework), 98 tables, 83 models, 37 factories, 155 Blade views (was 153), 80
> controllers, 89 permissions, 17 roles and 9 schedules unchanged; no schema/route/
> permission/role/schedule/dependency/config/env or API v1/OpenAPI/SDK change (still 55
> operations). `vendor/bin/pint --dirty --format agent`, `node --check public/assets/theme.js`,
> `public/assets/app.js`, `public/sw.js`, `view:cache`/`view:clear` and `git diff --check`
> clean. Automated local Chrome (CDP) verification covered light/dark tokens, toggle
> label/icon/meta updates, stored/system persistence, offline dark CSS, public/auth/error/
> parent-portal dark rendering, parent SVG chart, synthetic Chart.js defaults/instance
> refresh round-trip, keyboard activation, contrast and 375 px overflow, restoring the demo
> database baseline afterward; physical-device and actual screen-reader verification remain
> manual. Pass 67 code commit `bacddfa` is pushed to `origin/main` and CI run `52085426243`
> on commit `ffb8cb8` passed all four jobs including MariaDB 10.11 (prior verified CI run
> `52077830154` on commit `58be45a` passed all four jobs for pass 66).
>
> Feature pass 68 (2026-12-27) delivered F-42 queued PDF generation: new migration
> `2026_12_27_102855_create_pdf_exports_table.php` creates `pdf_exports` (school_id FK cascade,
> nullable user_id/student_id FKs null on delete, type `report_card|transcript`, nullable JSON
> params, status `queued|processing|completed|failed` default `queued`, filename, nullable
> path/error/expires_at/completed_at, timestamps, indexes `(school_id, user_id, student_id)`
> and `(status, expires_at)`; 35 migrations = 32 application + 3 framework, 99 tables). New
> `App\Models\PdfExport` (`BelongsToSchool`, `HasFactory`, status/type constants, casts,
> relations, `typeLabel()`, `statusBadgeClass()`, `isDownloadable()`) and
> `Database\Factories\PdfExportFactory` (84 models, 38 factories). New
> `App\Services\PdfExportService` (`EXPIRY_HOURS = 24`, `STALE_HOURS = 24`) and
> `App\Jobs\GeneratePdfExportJob` (`$tries = 1`, `$timeout = 300`, `failed()` handler):
> `queue()` creates a tracked row with safe filename
> (`report-card-{student_number}.pdf`/`transcript-{student_number}.pdf`), audits
> `pdf_export.queued` and dispatches the job; `generate()` renders report cards/transcripts
> through shared `reportCardData()`/`transcriptData()` builders with DomPDF to the private
> `local` disk under `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, marks `completed` with
> `completed_at` and 24-hour `expires_at` and audits `pdf_export.completed`; failures delete
> partial files, store the error (500-char cap), mark `failed`, set a 24-hour expiry and
> audit `pdf_export.failed`, with job `failed()` handling unexpected failures/timeouts.
> `resolveReportParameters()` validates school-scoped year/term filters (404) and
> `recentFor()` lists the latest 10 exports per user/student. New `PdfExportController@download`
> (`GET /pdf-exports/{pdfExport}/download`, `pdf-exports.download`) serves owner-only,
> tenant-scoped completed unexpired existing files; new staff
> `POST /results/students/{student}/pdf-exports` (`results.pdf-exports.store`,
> `can:results.view`) and parent `POST /portal/parent/children/{student}/pdf-exports`
> (`portal.parent.pdf-exports.store`, linked child only, always report card with posted
> `type` ignored) queue exports while legacy synchronous `results.report-card`,
> `results.transcript` and `portal.parent.report-card` routes remain. New
> `resources/views/partials/pdf-exports.blade.php` panel (type, requested time, status badge,
> error, download button, expiry note, queued/processing refresh/worker note) renders on
> staff results, parent results and analytics student dashboard; finance receipts, library
> labels and attendance report PDFs remain synchronous. New `PdfExportPruneCommand`
> (`pdf-exports:prune {--dry-run}`, daily 02:40 `withoutOverlapping`, 10 schedules) deletes
> expired rows/files and stale >24 h unfinished records, audits
> `system.pdf_exports_pruned` and reports dry-run/real counts. New `PdfExportTest` **7 tests
> / 106 assertions**; full suite **409 tests / 13033 assertions** across 71 classes; **409
> routes** (351 web + 55 API v1 + 2 callbacks + 1 CSP report), 156 Blade views, 81
> controllers, 89 permissions, 17 roles unchanged; no new permissions/roles/dependencies/
> config/env keys and no API v1/OpenAPI/SDK change (still 55 operations). Migration applied
> on local MariaDB, `pdf-exports:prune --dry-run` reported 0 expired records/files, `pint`,
> `view:cache`/`view:clear` clean, no JS/assets changed. Queued PDFs require a running queue
> worker (`php artisan queue:work`); tests use `sync`/`Queue::fake()`; CI run `52098582400`
> on commit `9e41cd1` passed all four jobs including MariaDB 10.11 for pass 68 (prior run
> `52085426243` on `ffb8cb8` passed all four jobs for pass 67), and no manual real-browser
> click-through or real database-queue worker end-to-end run was performed.
>
> Feature pass 70 (2026-12-30) added custom report-builder XLSX/PDF/HTML export formats:
> `ReportBuilderService` adds `EXPORT_FORMATS = ['csv', 'xlsx', 'pdf', 'html']`, injects
> `XlsxWriterService` and makes `download(ReportDefinition, string $format = 'csv')`
> format-aware (empty/whitespace defaults to CSV, unknown formats 404, streamed CSV path
> unchanged). XLSX reuses the same formatted columns/rows via a lazy `exportRows()` generator
> and `XlsxWriterService::build()` (single-sheet inline strings, bold/frozen header) with
> XLSX MIME type, slug/date attachment filename and no-store headers. PDF and standalone HTML
> share `resources/views/reports/custom/pdf/export.blade.php` and `documentData()` (definition,
> school, columns, rows, filter descriptions, row count, generated time): PDF renders via
> DomPDF A4 landscape, HTML returns a self-contained `text/html; charset=UTF-8` attachment
> with school/report/filter/row-count metadata, semantic `scope="col"`/`scope="row"` table
> headers, empty state, `@page` margins, page-break protection, repeating `thead` and a
> data-protection footer. `ReportDefinitionController@export()` validates/normalizes `format`
> under the existing `reports.custom.export` route, `reports.export` permission and
> `throttle:exports` (no new route); preview/index views keep the CSV link and add accessible
> export button groups with Excel (XLSX), PDF and HTML options; snapshots and scheduled
> delivery remain CSV-only. `SecurityHeadersTest` excludes `reports/custom/pdf/` from the CSP
> inline-style view scan. `CustomReportBuilderTest` extended to **5 tests /
> 292 assertions** (new pass 70 test **1 test /
> 64 assertions**). Full suite **418 tests / 13298
> assertions** across 73 classes; **410 non-vendor routes** (352 web + 55 API v1 + 2 callbacks
> + 1 CSP report), 35 migrations (32 application + 3 framework), 99 tables, 84 models, 38
> factories, 158 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules
> unchanged; no new permissions/roles/dependencies/config/env keys, no schema change and no
> API v1/OpenAPI/SDK change (still 55 operations), no JS/assets changed. `vendor/bin/pint
> --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check` clean;
> pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11. Manual Excel/LibreOffice/Google Sheets review of generated custom-report
> XLSX workbooks and manual PDF/HTML visual/accessibility review remain outstanding (K-67).
>
> Feature pass 71 (2026-12-31) made custom-report snapshot and scheduled-delivery formats
> configurable per definition: new migration
> `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds
> `report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`; 36
> migrations = 33 application + 3 framework, 99 tables), applied, rolled back with
> `--step=1` and re-applied on local MariaDB. `ReportDefinition` adds `SNAPSHOT_FORMATS`
> (`csv` => CSV, `xlsx` => Excel (XLSX), `pdf` => PDF, `html` => Standalone HTML), fillable
> `snapshot_format`, `snapshotFormat()` (case/whitespace normalization with `csv` fallback
> for legacy/unknown values) and `snapshotFormatLabel()`; `ReportDefinitionFactory` defaults
> to `csv`. `ReportBuilderService` adds `formatMeta()` returning content type/extension for
> `csv|xlsx|pdf|html` (CSV default), reuses it for XLSX/HTML (and PDF/CSV snapshot) download
> headers/filenames, and makes `generateSnapshot()`, `snapshotPath()` and
> `downloadSnapshot()` format-aware: CSV preserves `writeCsv()` and
> `reports/{school_id}/definition-{id}.csv`; XLSX builds a single-sheet workbook through a
> lazy row-counting `exportRows()` generator and `XlsxWriterService::build()`; PDF renders
> `reports/custom/pdf/export.blade.php` via DomPDF A4 landscape; HTML renders the same
> template; non-CSV write failures remove partial files; `report.snapshot_generated` audits
> include `format`; snapshot downloads use the configured extension/MIME type.
> `ReportDefinitionController` passes `snapshotFormats`, validates nullable `snapshot_format`
> with `Rule::in(...)`, falls back to the existing definition format (or `csv`) when
> omitted/blank, persists/audits `snapshot_format`, clears stale snapshot and delivery state
> on type/filter/format changes (delivery-only changes reset delivery state), and reports
> snapshot success with the configured label (CSV message unchanged). Index builder adds the
> required `snapshot_format` select; index/preview show dynamic format labels/status/confirm
> prompts; `RunScheduledReportsCommand` description updated. `ReportDeliveryService` uses
> `formatMeta()` extension/MIME for email attachments, adds `Format: {label}` and
> `The {label} snapshot is attached...` to bodies (CSV text preserved), and uploads any
> snapshot format plus `.sha256` sidecar; `SchoolNotificationMail`/`EmailManager`/
> `EmailNotifier`/`SendEmailJob` accept optional `attachmentMime` defaulting to `text/csv`
> and propagate it across retries. `CustomReportBuilderTest` extended to **6 tests / 370
> assertions** (new pass 71 test **1 test / 78 assertions**) and `ReportDeliveryTest` to **4
> tests / 152 assertions** (new pass 71 test **1 test / 19 assertions**); full suite **420
> tests / 13396 assertions** across 73 classes; **410 non-vendor routes** (352 web + 55 API
> v1 + 2 callbacks + 1 CSP report), 36 migrations (33 application + 3 framework), 99 tables,
> 84 models, 38 factories, 158 Blade views, 81 controllers, 89 permissions, 17 roles and 10
> schedules unchanged; no route/permission/role/schedule/dependency/config/env or API v1/
> OpenAPI/SDK change (still 55 operations), no JS/assets changed. `vendor/bin/pint --dirty
> --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice/Google Sheets/PDF/HTML
> review and live SMTP/off-site/queue-worker verification of formatted snapshot delivery
> remain outstanding (K-68).
>
> Feature pass 72 (2026-12-31) added additional custom-report data sources for library
> circulation, staff attendance and staff leave. `ReportDefinition::TYPES` adds `library`
> (Library circulation), `staff_attendance` (Staff attendance) and `staff_leave` (Staff
> leave); `ReportBuilderService` adds loan/staff-attendance/leave-type/leave-status and
> date-range constants, type-specific school-scoped filter keys/rules (including
> school-scoped `library_titles`/`staff` validation, `date_to >= date_from`, overlapping
> leave date range), integer normalization, school-scoped `libraryTitles`/`staff` filter
> options, human-readable filter descriptions, and queries/columns/rows for library loans
> (student number/name, title, barcode, borrowed/due/returned dates, status, fine,
> renewals, accrued fine days), staff attendance (date, employee number, name, department,
> position, status, remarks) and staff leave (employee number, name, department, leave
> type, start/end dates, inclusive days, status, reason, approved by). The custom report
> builder view moves date-range inputs into a shared labelled row and adds accessible
> library title/loan status and staff/attendance-status/leave-type/leave-status selectors
> with updated help text; preview/CSV/XLSX/PDF/HTML export, local snapshots and scheduled
> delivery reuse existing paths. `CustomReportBuilderTest` extended to **7 tests / 488
> assertions** (new pass 72 test **1 test / 118 assertions**); full suite **421 tests /
> 13520 assertions** across 73 classes; 410 routes (352 web + 55 API v1 + 2 callbacks + 1
> CSP report), 36 migrations (33 application + 3 framework), 99 tables, 84 models, 38
> factories, 158 Blade views, 81 controllers, 89 permissions, 17 roles and 10 schedules
> unchanged; no dependency/config/env/API v1/OpenAPI/SDK or JS/assets change.
> `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check`
> clean; pass 72 CI run `52954576878` on commit `f6b9908` (code commit `88048bb`) passed all four jobs including MariaDB 10.11; manual
> Excel/LibreOffice/Google Sheets/PDF/HTML review and live SMTP/off-site/queue-worker
> verification remain outstanding (K-67/K-68).
>
> Feature pass 81 (2027-01-02) added dedicated parent/guardian management under `/guardians`:
> new `App\Services\GuardianManagementService` centralizes contact normalization/validation
> (combined `phone`/`alt_phone` errors, blank `alt_phone` to null, preferred-channel check),
> create/update with global phone uniqueness (creation refuses a duplicate phone and points
> staff to the guardian directory; phone changes reset verification), primary/emergency
> student link/unlink handling, idempotent verify/unverify and transactional idempotent
> parent-portal account provisioning, with audits `guardian.created|updated|linked|unlinked|
> phone_verified|phone_unverified|account_created`. New `App\Http\Controllers\GuardianController`
> and 11 web routes under `guardians.*`: index/show under `guardians.view`; create/store/edit/
> update/verify/unverify/account/student-link/student-unlink under `guardians.manage`,
> preserving existing `students.guardians.*` routes. Tenant visibility is scoped through
> `student_guardians` links to current-school students (including soft-deleted/merged history
> for review); `guardians` remains globally shared with no `school_id`; archived/merged links
> are review-only (unlink disabled, portal account creation blocked without a current active
> link). New views `guardians/{index,create,edit,show}`, sidebar `Guardians` link and
> students-index directory link. New `GuardianManagementTest` **8 tests / 341 assertions**;
> updated `AccessibilityTest` 18/2286, `ResponsiveTablesTest` 4/328, `SecurityHeadersTest`
> 13/513 and `OnboardingAndEmptyStatesTest` 4/284; full suite **467 tests / 15148 assertions**
> across 83 classes; **436 routes** (378 web + 55 API v1 + 2 callbacks + 1 CSP report), 42
> migrations (39 application + 3 framework), 103 tables, 89 models, 43 factories, 170 Blade
> views, 83 controllers, 91 permissions, 17 roles and 10 schedules; no schema/model/factory/
> permission/role/API v1/OpenAPI/SDK/dependency/env/JS change. `vendor/bin/pint --dirty
> --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; pass 80 code commit
> `0b05409` / docs commit `76f2061` CI run `53227910767` on `76f2061` passed all four jobs
> including MariaDB 10.11; pass 81 code commit `64839d8` / docs commit `7be3a87` CI run
> `53233387260` on `7be3a87` passed all four jobs including MariaDB 10.11; guardian UI is
> automated-test verified only
> (manual browser/screen-reader walkthrough remains K-71).
>
> Feature pass 80 (2027-01-01) added student Excel/XLSX import support to the existing
> `students.import`-guarded wizard and legacy `POST /students/import` route: new
> dependency-free `App\Services\XlsxReaderService` parses `.xlsx` packages with PHP
> `ZipArchive`/DOM/XML (first worksheet via workbook relationships with fallback,
> shared/inline/formula cached strings, sparse cell references, 10,000-row/256-column caps,
> `DOCTYPE`/invalid-index rejection, built-in/custom date formats and 1900/1904 date
> systems) with no new Composer dependency. `StudentImportService::normalizeUploadContents()`
> converts XLSX uploads to CSV rows and returns `source_format` stored in wizard temporary
> state, reusing mapping/preview/validation/error-report/confirm/guardian/enrollment/
> registration-number handling. `StudentImportController` and `StudentController@import`
> accept CSV/TXT/XLSX with Excel/CSV messages and `Imported N student(s) from Excel|CSV`
> audit including `source_format`; `GET /students/import/template?format=xlsx` returns
> `students-import-template.xlsx` with the same headers/example via `XlsxWriterService`
> (CSV remains default); `config/uploads.php` `student_csv` extensions are `csv`, `txt`,
> `xlsx` (4 MB unchanged); wizard/index views accept `.xlsx`, link both templates and use
> format-neutral copy. New `XlsxStudentImportTest` **3 tests / 79 assertions**;
> `StudentImportWizardTest` **5 tests / 113 assertions**; full suite **459 tests / 14723
> assertions** across 82 classes; **425 routes** (367 web + 55 API v1 + 2 callbacks + 1 CSP
> report), 42 migrations (39 application + 3 framework), 103 tables, 89 models, 43 factories,
> 166 Blade views, 82 controllers, 91 permissions, 17 roles and 10 schedules unchanged; no
> route/schema/model/factory/permission/role/API v1/OpenAPI/SDK/dependency/env/JS change.
> `vendor/bin/pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check`
> clean; pass 79 CI run `53184144071` on `5cb20c7` (code `d56a98b`) passed all four jobs
> including MariaDB 10.11; pass 80 code commit `0b05409` / docs commit `76f2061` CI run
> `53227910767` on `76f2061` passed all four jobs including MariaDB 10.11; manual
> Excel/LibreOffice/Google Sheets review
> of XLSX import/template remains outstanding (K-70).
>
> Feature pass 69 (2026-12-27) added a second demo school and transcript-preparation roster
> exports: local-only, production-guarded, idempotent `AbokerSecondarySchoolSeeder`
> (`ABOKER`, `Aboker@Demo2026`, Sidama/Hawassa branding, `aboker.*` accounts) and
> `AbadirSecondarySchoolSeeder` share `SeedsAnalyticsDemoData`, adding matching `2025/2026`
> Terms 1-3 and current `2026/2027` Terms 1-3, historical active enrollments, published
> historical/current exams with deterministic pass/fail-balanced marks, attendance registers
> including `2026-12-21`-`2026-12-23`, a historical LMS course with lessons/assignments/quiz
> attempts and promotion records so analytics/comparison/regression/M&E screens have ready
> data (seeders remain manual and outside `DatabaseSeeder`). New dependency-free
> `XlsxWriterService` (single-sheet inline-string XLSX via PHP `ZipArchive`, bold/frozen
> header) and `ResultService::rosterRows()`/`ResultController::exportRoster()` add
> `GET /results/roster/export` (`results.roster.export`, `can:results.view` +
> `throttle:exports`, `format=xlsx|pdf` default `xlsx`) using the Results-index filters over
> all active students, with filter-preserving `Export Excel`/`Export PDF` links and a
> landscape `results/pdf/roster.blade.php` (header, summary cards, readiness badges, empty
> state); foreign/invalid year/term IDs and unknown formats return 404. `AttendanceAnalysisTest`
> was extended to 8/183 with daily/weekly/monthly/custom attendance PDF exports; new
> `DemoSchoolSeedersTest` 2/90 and `ResultRosterExportTest` 5/69. Full suite **417 tests /
> 13231 assertions** across 73 classes; **410 non-vendor routes** (352 web + 55 API v1 + 2
> callbacks + 1 CSP report), 35 migrations (32 application + 3 framework), 99 tables, 84
> models, 38 factories, 157 Blade views, 81 controllers, 89 permissions, 17 roles and 10
> schedules unchanged; no new permissions/roles/dependencies/config/env keys, no schema
> change and no API v1/OpenAPI/SDK change (still 55 operations). `vendor/bin/pint --dirty
> --format agent`, `view:cache`/`view:clear` and `git diff --check` clean; local MariaDB
> seeding ran for both schools. Pass 69 CI run `52752073745` on commit `5df1723` (code
> commit `4f96dac`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice
> visual review of XLSX workbooks remains outstanding.
>
> Feature pass 65 (2026-12-26) delivered F-48 empty-state illustrations and onboarding
> checklist: new anonymous `<x-empty-state>` Blade component `resources/views/components/empty-state.blade.php`
> renders the shared inline SVG partial `resources/views/partials/empty-illustration.blade.php`
> with 10 decorative variants (`students`, `calendar`, `finance`, `exams`, `courses`,
> `messages`, `platform`, `security`, `library`, `generic`), mapping common icon names to
> variants; wrapper `aria-hidden="true"`, SVG `role="presentation"`/`focusable="false"`/
> `aria-hidden="true"`, no inline styles. All 122 legacy `<div class="empty-state">` blocks
> across 90 Blade views were migrated to `<x-empty-state>`; `public/assets/app.css` adds
> illustration/title/message/action/compact, compact table/list-group and onboarding
> checklist styles. New `SchoolOnboardingService::checklist()` returns a school-scoped,
> permission-filtered 7-step setup checklist (current academic year, grades+sections,
> subjects, active teacher, active student, active fee structure, timetable session) with
> completion/percent/5%-rounded width and visible-until-complete flag; the school dashboard
> renders an accessible checklist card (progress bar with label/aria-valuenow, completion
> icons, visually hidden complete/action labels, safe action links) only when accessible
> incomplete steps exist. New `OnboardingAndEmptyStatesTest` **4 tests / 267 assertions**;
> full suite **392 tests / 12467 assertions** across 68 classes; 405 routes (347 web + 55 API
> v1 + 2 callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables,
> 83 models, 37 factories, 153 Blade views (was 151), 80 controllers, 89 permissions, 17
> roles and 9 schedules unchanged; no schema/route/permission/role/schedule/dependency/
> config/env changes. `vendor/bin/pint --dirty --format agent` clean, `view:cache`
> compiled/cleared, strict UTF-8 scan and `git diff --check` clean. Code commit `65ce53e` was
> pushed to `origin/main` and passes 63-66 were verified by CI run `52077830154` on follow-up
> commit `58be45a` (all four jobs including MariaDB 10.11). Rendered-markup/static tests
> only: real browser/device visual, keyboard and assistive-technology verification remains
> manual.
>
> Feature pass 64 (2026-12-26) delivered F-47 mobile-first table patterns: `public/assets/app.js`
> adds `enhanceResponsiveTables()`/`applyResponsiveTableLabels()`/`tableHeaderLabels()` and
> `syncScrollableRegions()`/`scrollRegionLabel()` to `initEnhancements()` on load and debounced
> resize alongside service-worker registration. `.table-responsive` tables (except
> `data-no-mobile-table`) with at least two first-row `thead` labels gain `iems-mobile-table`,
> copy labels to `tbody`/`tfoot` cell `data-label` attributes, skip empty/colspan cells, mark
> single-cell colspan rows `iems-mobile-empty`, and scope row lookup to the cell's own table so
> nested tables are labelled independently; overflowing wrappers receive `tabindex="0"`,
> `role="region"` and a derived `aria-label` (caption, table `aria-label`, nearest card header
> or `Scrollable content`) removed when overflow ends. `public/assets/app.css` stacks labelled
> rows as cards under `@media (max-width: 767.98px)`, visually hides `thead` for assistive
> technology, handles `tfoot`/empty rows/controls and keeps touch scrolling, thin scrollbar and
> `:focus-visible` outline on `.table-responsive` for non-JS/opted-out fallback. The grading
> scale (`academic/index`), nested per-exam detail (`results/student`) and weekly timetable
> grid (`timetable/index`, opted out via `data-no-mobile-table`) were adjusted so all non-PDF
> web Blade tables are wrapped. New `ResponsiveTablesTest` **4 tests / 302 assertions**; full
> suite **388 tests / 12192 assertions** across 67 classes; 405 routes (347 web + 55 API v1 + 2
> callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83
> models, 37 factories, 151 Blade views, 80 controllers, 89 permissions, 17 roles and 9
> schedules unchanged; no schema/route/permission/role/dependency/config/env changes.
> `node --check public/assets/app.js`, `vendor/bin/pint --dirty --format agent`, `view:cache`
> compiled/cleared, strict UTF-8 scan and `git diff --check` clean. Code commit `eb6ca47` was
> pushed to `origin/main` and passes 63-66 were verified by CI run `52077830154` on follow-up
> commit `58be45a` (all four jobs including MariaDB 10.11). CSS/JS static rules and rendered
> markup tests only: real-device visual, keyboard and screen-reader verification of stacked
> tables and scroll regions remains manual.
>
> Feature pass 63 (2026-12-26) delivered F-24 offline attendance capture with conflict-safe
> sync: new migration `2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php`
> adds `attendance_sessions.revision` (optimistic concurrency, incremented by web store,
> lock, approved correction review and applied sync) and creates
> `attendance_sync_submissions` (school-scoped idempotency key, SHA-256 payload hash, HTTP/
> result status, conflict code, response payload; 34 migrations = 31 application + 3
> framework, 98 tables). `AttendanceSyncService` + `AttendanceSyncRequest` back both
> `POST /attendance/sync` (`attendance.sync`) and `POST /api/v1/attendance/sync`
> (`api.v1.attendance.sync`) under `can:attendance.mark` with payload-hash idempotency and
> per-key/per-register cache locks: same key+payload+user replays HTTP 200 `status=replayed`
> without mutation; same key with different payload/user returns 409 `idempotency_conflict`;
> locked/stale/roster-changed registers return 409 `session_locked`, `session_changed`,
> `roster_changed` with `base_revision`/`server_revision`/`server_session`; 422 validation
> failures (missing current academic year, ungraded section, foreign-school students) are
> not persisted. Applied syncs upsert records transactionally, cancel pending absence alerts
> when absent is corrected, queue alerts after commit, and audit `attendance.synced` (conflicts
> audit `attendance.sync_conflict`). `AttendanceSessionPresenter::detail()` supplies the
> canonical session payload including `revision`. The mark page adds an offline card/queue
> UI/live regions/conflict alert/hidden revision fields and `public/assets/attendance-offline.js`
> uses `localStorage` (`iems.attendance.queue.v1.<school>-<user>`) to queue offline/network/
> 5xx/auth failures, auto-flush on reconnect/load, retain conflict/failed entries with an
> explicit discard action, and disable offline UI on locked registers. New
> `AttendanceOfflineSyncTest` **8 tests / 107 assertions**; updated `OpenApiSpecificationTest`
> 5/1831, `ClientSdkTest` 3/66 and `PwaBaselineTest` 5/94. Suite **384 tests / 11890
> assertions** across 66 classes; 405 routes (347 web + 55 API v1 + 2 callbacks + 1 CSP
> report); 34 migrations (31 app + 3 framework), 98 tables, 83 models, 37 factories, 151
> Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no new
> permissions/roles/dependencies/config/env keys. OpenAPI/SDK now cover 55 operations.
> `vendor/bin/pint --dirty --format agent` clean, `view:cache` compiled and cleared, strict
> UTF-8 scan and `git diff --check` clean; migration verified on SQLite fresh/rollback/
> re-apply and fresh MariaDB 10.11 temporary database dropped afterward. CI has not yet been
> run for pass 63 (latest CI-verified run 51948576654 on commit `6cb7415` passed all four
> jobs for pass 62). Remaining F-24 work: native mobile wrapper, push notifications, general
> offline authenticated data storage and manual real-browser PWA/offline/service-worker
> verification (the service worker still never caches API or authenticated HTML, so offline
> capture requires the mark page to already be open on the device).
>
> Feature pass 61 (2026-12-26) implemented modules 45 and 46: historical performance
> regression/prediction (`RegressionService` leakage-free published-marks historical
> student-period model with prior-only predictors, temporal/student holdout, OLS multiple
> regression, held-out logistic support classifier, training-only diagnostics/trends,
> student/level forecasts with approximate intervals, stored metadata/limitations,
> insufficient-data refusal and advisory-only disclaimers; `AnalyticsController@index/train`
> and `analytics/index.blade.php` expose metadata, evaluation/diagnostic/variable tables,
> trend/actual-vs-predicted/residual/simple-regression/confidence-interval charts with
> accessible data tables, forecasts and history; migration
> `2026_12_26_042711_add_performance_analytics_metadata_tables.php` extends
> `predictive_models`/`predictions`) and comparative analysis (`ComparativeAnalysisService`
> observed indicators across schools/grades/sections/subjects/courses/years/terms for
> attendance, examination performance, progression excluded when a term is selected, LMS
> engagement and course completion; `GET /analytics/comparison` under `analytics.view`;
> `GET /platform/reports/comparison` matching shared period names and
> `GET /platform/reports/predictions` showing each school's latest stored forecast under
> `platform.reports.view` with 403 for school-scoped admins and 404 for cross-school query
> IDs). New `ComparativeAnalysisTest` **4 tests / 182 assertions** and
> `RegressionServiceTest` **7 tests / 176 assertions**; suite **371 tests / 11425
> assertions** across 64 classes at pass 61; 396 routes (339 web + 54 API v1 + 2 callbacks
> + 1 CSP report); 31 migrations (28 app + 3 framework), 96 tables, 81 models, 36
> factories, 146 Blade views, 78 controllers, 89 permissions, 17 roles and 9 schedules
> unchanged; no permission/role/dependency/config/env or API v1 changes; migration verified
> on SQLite fresh/rollback/re-apply and fresh MariaDB 10.11 temporary database. A follow-up
> CI fix migration `2026_12_26_054046_widen_predictions_split_for_forecast_levels.php`
> widens `predictions.split` for forecast labels (32 migrations = 29 application + 3
> framework, 96 tables); CI run `51942463574` on commit `d8da04c` passed all four jobs.
> Remaining: manual WCAG/PDF audits and live provider credentials remain open; predictions
> remain advisory estimates and never independently determine admission, promotion,
> retention, punishment or graduation.
>
> Feature pass 60 (2026-12-26) implemented modules 43 and 44: student academic performance
> monitoring (`StudentPerformanceMonitoringService`, `StudentMonitoringController`,
> `/analytics/students` and `/analytics/students/{student}` under `analytics.view` with
> filterable student list, selected-year averages/attendance and an individual dashboard
> combining published-only subject results, examination scores, term/annual averages,
> attendance/absenteeism/streaks, assignments, LMS progress, enrolment history, promotion
> decisions, multi-year history and an accessible Chart.js trend chart with data table) and
> attendance/absenteeism analysis (`AttendanceAnalysisService`, expanded
> `AttendanceController@reports`, guarded `GET /attendance/reports/export` CSV/DomPDF, period
> modes daily/weekly/monthly/term/annual/custom, safe configurable follow-up thresholds
> defaulting to 75% attendance / 20% absence / 3 consecutive absences with `0` disabling the
> streak trigger, present/late kept separate with `rate = (present + late)/total`,
> subject/section/grade/school breakdowns, follow-up reasons, accessible daily/trend charts
> with data tables, optional Settings threshold fields preserving defaults, and cross-school
> attendance comparison on platform reports). New `AttendanceAnalysisTest` **7 tests / 147
> assertions** and `StudentPerformanceMonitoringTest` **4 tests / 109 assertions**; suite
> **362 tests / 11032 assertions** across 63 classes; 393 routes (336 web + 54 API v1 + 2
> callbacks + 1 CSP report); 30 migrations (27 app + 3 framework), 96 tables, 81 models, 36
> factories, 89 permissions, 17 roles and 9 schedules unchanged; 143 Blade views; no schema,
> permission, dependency, config or env changes; CI run 51895385805 (commit `e179dd5`) passed
> all four jobs including MariaDB 10.11 (`tests` 362/11032 SQLite, `database` 362/11032
> MariaDB, `lint`, `static`). Manual WCAG/PDF audits and live provider credentials remain open.
>
> Feature pass 59 (2026-12-25) implemented modules 40 and 42: separate school-fee and LMS
> billing with admission/registration/tuition/etc. fee categories, `fee_structures.effective_date`,
> `fee_exemptions`, invoice `course_id`/`fee_category`/`billing_period`/discount/scholarship
> columns; configurable LMS access fee policy (amount default 500 ETB, billing period,
> effective/due dates, grace/validity, renewal, suspension/refund policy, discounts,
> compulsory-material exemption) evaluated by `LmsAccessService` for active students/schools,
> course eligibility, enrolment and verified payment status; independent `optional_course`
> pricing for opted-in/public paid courses with compulsory materials always available; tenant-scoped
> audited exemption management; and separate finance reporting (exclusive revenue streams,
> refunds, discounts/scholarships, daily/monthly/annual verified transactions, receipts, school
> summary and optional admin/instructor revenue-share display disabled by default). New
> `BillingPolicyAndReportingTest` **8 tests / 204 assertions**. Suite **351 tests / 10741
> assertions** across 61 classes; 390 routes (333 web + 54 API v1 + 2 callbacks + 1 CSP report);
> 30 migrations (27 app + 3 framework), 96 tables, 81 models, 36 factories, 89 permissions, 17
> roles and 9 schedules; migration verified SQLite fresh/rollback/re-apply and fresh temp DB;
> no new permissions/roles/dependencies/config/env keys. CI run 51838485917 passed all four jobs including MariaDB 10.11. Manual
> WCAG/PDF audits and live provider credentials remain open.
>
> Feature pass 58 (2026-12-25) expanded the parent monitoring portal and guardian boundaries:
> `ParentPortalService` and `Portal\ParentPortalController` add 9 child-scoped web routes
> (`portal.parent.report-card`, `.timetable`, `.assignments`, `.learning`, `.resources`,
> `.payments`, `.announcements`, `.teachers`, `.notifications`) with linked-child/tenant
> checks, `portal.parent.child_accessed` audits, filtered attendance history and report-card
> period validation. Views cover child profiles, results/PDF report cards, performance
> graphs (accessible server-rendered SVG), attendance/absence history, SMS notification
> history, timetables, assignments, LMS engagement, learning resources/loans, payments,
> announcements, teacher communication and school contacts; parents keep only
> `messages.use`/`certificates.view` so e-library downloads are hidden, and message compose
> prefills only authorized recipients from `MessageRecipientService`. New
> `ParentPortalExperienceTest` **5 tests / 179 assertions**. Suite **343 tests / 10490
> assertions** across 60 classes; 386 routes (329 web + 54 API v1 + 2 callbacks + 1 CSP
> report); 29 migrations (26 app + 3 framework), 95 tables, 80 models, 35 factories, 89
> permissions, 17 roles and 9 schedules; no schema/permission/dependency/config changes.
> Commit `eff3a47`; CI run 51838485917 passed all four jobs including MariaDB 10.11. Manual WCAG/PDF audits and live provider
> credentials remain open.
>
> Feature pass 57 (2026-12-25) added explicit course publication approval and internal
> messaging recipient restrictions: new `courses` approval columns/migration (submitted/approved
> user FKs + timestamps + review note), `lms.courses.submit/approve/reject/unpublish` routes
> (draft/archived -> pending -> published, or rejected back to draft with a required note;
> unpublish archives while keeping enrollments), `lms.courses.publish` moved from `instructor`
> to `principal` (academic director/wildcard admins unchanged), approval metadata/status filter
> UI and audit actions. `MessageRecipientService` restricts active same-school recipients by
> role/relationship (students -> assigned teachers/enrolled instructors; teachers/instructors ->
> colleagues + authorized students/guardians; parents -> children's teachers + oversight;
> oversight roles school-wide), `MessageController` validates against the allow-list, and
> oversight viewing of non-participant threads is read-only, audited
> (`message.thread_oversight_viewed`), with participant-only replies. New
> `CoursePublicationAndMessagingTest` **2 tests / 139 assertions**. Suite **338 tests / 10272
> assertions** across 59 classes; 377 routes (320 web + 54 API v1 + 2 callbacks + 1 CSP report);
> 29 migrations (26 app + 3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17
> roles and 9 schedules; migration verified SQLite fresh/rollback/re-apply; no dependency/config/
> env changes. Commit `516ccb3`; CI run 51838485917 passed all four jobs including MariaDB 10.11. Manual WCAG/PDF audits and live
> provider credentials remain open.
>
> Feature pass 56 (2026-12-25) verified and hardened item analysis: `ExamController`
> applies section authorization to exam show/marks/submit/approve/publish/lock, question
> create/delete, response entry and analysis; written response marks are validated within
> `0..question marks`; `ItemAnalysisService` excludes responses from unmarked students
> while absent marks count as zero; `ItemAnalysisTest` adds 5 tests / 137 assertions for
> response auto-scoring, descriptive/discrimination/point-biserial statistics, distractor
> percentages/unanswered counts, `<4` marked warning, absent/unmarked edge cases, mark
> bounds, permissions, section authorization and tenant isolation. Suite **336 tests /
> 10131 assertions** across 58 classes; no route/schema/permission/dependency/config/view
> changes; CI run 51838485917 passed all four jobs. Manual WCAG/PDF audits and live provider credentials
> remain open.
>
> Completed and removed from this list: F-40 (encrypted database backups at rest in pass 20;
> F-39 (Content Security Policy and browser security
> headers in pass 19), F-38 (file upload scanning and type allow-lists in
> pass 18), F-36 (audit log export and retention in pass 17), F-34 (two-factor authentication for privileged roles
> in pass 16), F-30 (physical library catalogue, barcode/QR labels, lending and unpaid
> fine invoices in pass 15, extended with renewals, copy status lifecycle and PDF label
> sheets in pass 36, read-only library/portal loan APIs in pass 37 and replacement
> fees/daily overdue accrual in pass 38), F-29 (timetable substitutions and exam invigilation
> rosters in pass 14), F-01 (driver-aware analytics SQL), F-02 (tests for
> academic structure CRUD, teacher/staff directory CRUD, assignments, student
> archive/import/export, announcements, plus timetable, locking, quizzes, library, messaging,
> users, settings, audit, reports, PDF smoke tests), F-03 (PDF smoke tests), F-04 (student
> number format settings UI with preview and lock after issuance), F-05 (staff attendance and
> leave screens), F-06 (refund/scholarship administrative workflows), F-07 (discussions and
> course-completion certificates), F-08 (educational indicators management), F-09 (profile
> editing), F-10 (guarded role deletion), F-11 (email notification channel with templates,
> queue, retries and Settings test email/log), F-12 (file/`.env` backups with encryption,
> checksums, off-site upload option, verify/restore commands and platform Backups screen),
> F-13 (GitHub Actions CI workflow for PHP 8.3 + SQLite; consolidated into
> `.github/workflows/ci.yml` with tests/lint/static jobs in pass 8 and a MariaDB 10.11
> `database` job in pass 46), F-14 (per-user throttles for
> exports, analytics and reports), F-15 (`.env.example` updated), F-17 (SMS "send test
> message" action on Settings using the outbox/`SendSmsJob`/`sms_logs` pipeline with honest
> `accepted`/`failed`/`pending_configuration` outcomes; no delivery claim), F-21 (duplicate
> payment-reference detection via `UniquePaymentReference` validation and unique index
> `(school_id, method, provider_transaction_id)`, plus the `FinanceService::generateInvoices()`
> `$year` capture fix with full invoice-generation tests), plus fee type/structure
> edit/delete screens and LMS course edit/delete with enrollment guard and file cleanup
> (passes 4-5: `FeeAndCourseCrudTest`, `SmsTestMessageTest`, `FinanceIntegrityTest`).
> Pass 6 closed K-18 (grade levels validated 7-12), K-38 (approved leave auto-marks staff
> attendance across its range) and K-47 (rejected payment reference release for reuse,
> audited). Pass 12 implemented F-26 (in-app notification inbox using framework
> `notifications`, closing K-09).
> Remaining coverage gaps are listed in `TESTING_REPORT.md` §5 and `KNOWN_ISSUES.md`. The next-up list is therefore
> empty (F-40 was the last core hardening item and is complete as of pass 20; pass 21
> authenticated the backup format, pass 22 dropped inline styles with `style-src 'self'`, and
> pass 23 delivered the accessibility baseline while recording remaining WCAG 2.1 AA work as
> K-61; pass 24 added GET filter labels, chart data alternatives and sidebar focus trapping;
> pass 45 darkened the custom CSS palette/status/border colors to WCAG AA with contrast
> regression tests (K-61 narrowed);
> pass 25 labelled all 439 non-GET form controls; pass 28 hardened credential/session
> revocation; pass 29 added recovery-code regeneration, pass 30 added audit export row
> caps/cursor paging, pass 31 added ZIP/Office archive entry scanning, pass 32 added CSP
> violation report collection, pass 33 extended off-site upload to database dumps, pass 34
> added CSP report-only rollout (`CSP_REPORT_ONLY`) and trusted-proxy HTTPS detection
> (`TRUSTED_PROXIES`), pass 35 added API token expiry (`SANCTUM_TOKEN_EXPIRATION`),
> `api`-ability enforcement and daily expired-token pruning, pass 36 extended the
> physical library with renewals, copy status lifecycle and PDF label sheets, pass 37
> added read-only library catalogue/circulation APIs and portal loan listings, pass 38
> added library replacement fees and daily overdue accrual via `library:accrue-fines`,
> pass 39 added platform queue health monitoring and failed-job retry/forget controls for
> the database queue, pass 40 added per-school/per-year analytics dashboard aggregate
> caching with freshness/refresh controls (`ANALYTICS_CACHE_TTL`), pass 41 added
> event-driven invalidation for normal Eloquent writes, pass 42 cached the API overview
> and added failure-path tests, pass 43 added scheduled read-only `queue:health` warnings
> for stale pending/reserved and failed jobs, pass 44 cached the reports index summary
> with freshness/refresh while CSV exports remain live, pass 46 added the MariaDB 10.11
> `database` CI job (migrations/seeders/full-suite portability), pass 47 added the exam
> marks CSV import wizard (dry-run preview, error report, confirmed upsert, locked/published
> blocking), pass 48 added the guardians CSV import wizard (dry-run preview, error
> report, guardian linking via the admission service), pass 49 added the custom report
> builder (saved definitions, dry-run previews, filtered CSV exports and local scheduled
> snapshots), pass 50 added opt-in scheduled report snapshot delivery by email CSV
> attachment and/or off-site disk upload (honest statuses/audits, `REPORT_OFFSITE_DISK`/
> `REPORT_OFFSITE_PATH`), pass 51 added explicit finance adjustment ledger records
> (`finance_adjustments`, `finance.adjust`, manual/refund/scholarship credit-debit entries
> with caps and audits, no automatic payment/invoice mutation), pass 52 added the local
> Abadir demo seeder and seeded-data regression fixes, and pass 53 added exam-paper
> uploads/Aiken imports and SCORM 1.2/H5P lesson packages (sandboxed playback, tokenised
> runtime assets and honest runtime-only progress);
> remaining items are integration completion (credentials
> pending), product expansion
> (F-24, F-25, F-31-F-33, F-35, F-37, F-41-F-50 plus F-27 additional data sources/report
> templates after pass 50 email/off-site delivery; F-27 local report builder delivered in
> pass 49, F-41 dashboard caching delivered in
> pass 40, event-driven invalidation for normal Eloquent writes in pass 41, API overview
> caching plus failure-path tests in pass 42 and reports index caching in pass 44, with
> raw-write lag handling and tuning remaining) and later
> hardening.

## 2. Integration completion

| # | Enhancement | Why | Notes |
| --- | --- | --- | --- |
| F-16 | SMS delivery receipts in production | Callback route, sandbox driver and local simulation are implemented; live provider receipt payload/signature mapping awaits official provider documentation | Signed callback route `POST /sms/callback/{provider}` exists with HMAC `X-IEMS-Signature`, idempotent `delivered` updates and inbound `sms_logs`; override `HandlesSmsCallbacks` in provider-specific adapters when docs arrive |
| F-18 | Bulk/campaign SMS (live delivery remaining) | Campaign composer/history/detail, audience filters, dedupe counters, SMS segment counter, draft save/delete, queued `sendBulk` dispatch, sandbox `sandbox_accepted` + signed-receipt `delivered` history (pass 8), campaign scheduling (`scheduled` status, `sms:dispatch-scheduled` every minute, early dispatch/cancel, honest `failure_reason`) and per-school opt-in/rate controls (switch, max recipients, daily recipient limit editable in Settings, enforced at queue time and preview) are implemented and tested (`SmsCampaignTest` 16/316) | Remaining: live provider delivery when credentials/wire specs arrive (`KNOWN_ISSUES.md` K-01) |
| F-19 | Live Telebirr / CBE Birr / eBirr credentials & provider-specific adapters | Gateway contract, generic `HttpPaymentGateway`, sandbox driver, pending-only initiation and signed callback/quarantine service are implemented locally; live payouts remain unverified | Obtain official API docs + merchant credentials; subclass/extend `HttpPaymentGateway` for provider payloads/signatures; register the callback URL |
| F-20 | Reconciliation against real providers | `payments:reconcile` scheduled hourly (flag-only, no status change) and tested with sandbox + mocked live adapter | Align live `reconcile()` parsing with official provider verify responses and configure `verify_path` |
| F-22 | Payment gateway sandbox mode | Implemented (`mode=sandbox`, `SandboxPaymentGateway`, `sandbox_initiated`, `SBX-...`, no network); future provider sandbox environments can use the same mode with provider-specific adapters | Never silently treat sandbox as live |

## 3. Product expansion

> Explicit finance adjustment ledger records for manual corrections and approved
> refunds/scholarships were delivered in pass 51 (`finance_adjustments`, `finance.adjust`,
> `/finance/adjustments`, capped/audited entries that never mutate payments or invoices).
> A full double-entry general-ledger/accounting module with automatic postings remains a
> future enhancement (K-42).

| # | Enhancement | Why | Notes |
| --- | --- | --- | --- |
| F-23 | REST/JSON API (implemented in pass 7) | Mobile apps and third-party integrations | `/api/v1` with Sanctum bearer tokens, 55 routes (pass 63 adds `POST /api/v1/attendance/sync`), API Resources, per-endpoint permissions and rate limits; pass 35 adds expiring `api`-scoped tokens (`SANCTUM_TOKEN_EXPIRATION`, default 30 days), `abilities:api` enforcement and daily expired-token pruning; pass 37 adds read-only physical-library catalogue/circulation APIs and student/linked-child portal loan listings; pass 38 adds title `replacement_fee`/`accrue_fines_daily` and loan `accrued_fine_days` fields; pass 54 adds the public OpenAPI 3.1.0 contract at `GET /api/v1/openapi.json` generated from registered `api.v1.*` routes with route/security/permission/tenant metadata, component schemas/responses and live payload schema tests; pass 55 adds the zero-dependency browser SDK at `public/assets/iems-api-client.js` (`IemsApi` 1.0.0, 55 operations after pass 63 adds `attendanceSync` as methods/`operation()`, bearer/`X-School-Id` headers, `IemsApiError`, timeout and login/logout token handling); pass 63 adds idempotent conflict-safe attendance sync; future work is a native mobile client and general offline authenticated sync (F-24) |
| F-24 | Mobile/PWA client | Parents and teachers mostly use phones | Pass 55 delivers a PWA static-shell baseline (manifest/icons, all-layout metadata, static-only service worker and accessible offline fallback; API/authenticated HTML are never cached) plus a zero-dependency browser SDK (F-23). Pass 63 delivers attendance-only offline capture with conflict-safe idempotent sync: mark-page `localStorage` queue (`iems.attendance.queue.v1.<school>-<user>`) via `public/assets/attendance-offline.js`, revision-checked `POST /attendance/sync` and `POST /api/v1/attendance/sync` shared `AttendanceSyncService`, 409 conflicts (`session_locked`/`session_changed`/`roster_changed`/`idempotency_conflict`) with server session for resolution, replay of matching keys, retained conflict/failed entries with explicit discard, and revision/alert/audit handling. Remaining: native mobile wrapper, general offline authenticated data storage (the service worker still never caches API or authenticated HTML, so the mark page must already be open on the device), push notifications, and manual real-browser PWA/offline verification |
| F-25 | Multi-language UI | Amharic and Afaan Oromoo are needed in many schools | Laravel JSON/php translations; PDF fonts (Unicode); RTL not required |
| F-27 | Report builder and scheduled reports | Fixed reports may not match every school's needs | Local custom report builder with saved definitions, validated filters, dry-run previews, filtered CSV exports and scheduled local CSV snapshots (`reports:run-scheduled` daily 02:45) implemented in pass 49; pass 50 adds opt-in scheduled email CSV attachment and/or off-site disk upload delivery (with `.sha256` sidecars, honest `sent|queued|uploaded|accepted|partial|failed` statuses and audits; `REPORT_OFFSITE_DISK`/`REPORT_OFFSITE_PATH`; manual snapshots stay local only; live SMTP/remote bucket verification remains K-43). Pass 70 adds live XLSX/PDF/HTML custom-report export formats and pass 71 makes per-definition snapshot/scheduled-delivery formats configurable (`report_definitions.snapshot_format`, CSV default, XLSX/PDF/HTML selectable with format-specific storage/downloads/attachments/off-site `.sha256` sidecars; manual Excel/LibreOffice/PDF/HTML and live SMTP/off-site verification remain K-68). Pass 72 adds library circulation, staff attendance and staff leave sources with school-scoped title/staff/status/type/date filters and school-scoped columns/rows. Remaining: WhatsApp delivery, further data sources, user-defined joins/groupings and user-editable report/snapshot templates |
| F-31 | Transport, hostel and payroll modules | Common school needs, explicitly out of current scope | Start only after core is hardened |
| F-32 | Biometric/QR attendance capture | Register marking is manual | Device adapter feeds the same `attendance_sessions/records` pipeline |
| F-33 | Enhanced predictive analytics | Current OLS is a screening tool | Cross-validation, feature selection, per-subject models, explainability, clear disclaimers |

## 4. Security, privacy and compliance

| # | Enhancement | Why |
| --- | --- | --- |
| F-35 | SSO / OIDC for schools | Centralised identity management |
| F-37 | Data retention and student archive policy | Archived students keep history; define purge/anonymisation rules |

> F-40 (encryption-at-rest guidance for database dumps and code archives) was implemented in
> pass 20 and hardened in pass 21: `db:backup`/`backup:files` encrypt by default with
> authenticated `IEMSENC2` AES-256-GCM frames (`.sql.enc`/`.sqlite.enc`/`.zip.enc` +
> `.sha256` sidecars, `--no-encrypt` opt-out), legacy `IEMSENC1` stays readable and
> `backup:decrypt` supports recovery drills. Remaining gaps are recorded as K-60 (legacy
> `IEMSENC1` lacks an authenticated MAC, key loss, manual restore) and K-43 (no live off-site
> verification).

## 5. Performance and scale

| # | Enhancement | Why |
| --- | --- | --- |
| F-41 | Cache analytics aggregates (pass 40 delivered web dashboard summary caching per school/academic year via `AnalyticsSummaryService`, `ANALYTICS_CACHE_TTL` default 300 s/`0` disables, computed-at freshness, `?refresh=1` manual recompute, live fallback on cache-store failure; pass 41 added event-driven invalidation via `AnalyticsCacheInvalidator` on 17 models with per-school generation key; pass 42 cached `/api/v1/analytics/overview` with `data.cached`/`generated_at` and `?refresh=1`, added `Course` to the invalidator (18 models) and forced cache-store/invalidation failure paths in tests; pass 43 added scheduled `queue:health` warnings for stale pending/reserved and failed jobs; pass 44 cached the reports index summary with freshness/refresh while CSV exports remain live; K-63 narrowed) | Large schools make dashboard queries heavy | Remaining: raw SQL/query-builder bulk-write lag handling, real-volume tuning (CSV exports live by design) |
| F-42 | Queue PDF generation - **implemented in pass 68** | Large transcripts can be slow/memory-heavy. Pass 68 adds tracked `pdf_exports` rows (`report_card`/`transcript`, `queued|processing|completed|failed`, nullable JSON params, 24-hour expiry) and `PdfExportService`/`GeneratePdfExportJob` (`$tries = 1`, `$timeout = 300`) rendering report cards and transcripts with DomPDF into private `local` storage under `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf` with `pdf_export.queued/completed/failed` audits, partial-file cleanup and error capture; owner-only tenant-scoped `GET /pdf-exports/{pdfExport}/download`, staff `POST /results/students/{student}/pdf-exports` and parent `POST /portal/parent/children/{student}/pdf-exports` (linked child, report card only) queue exports while legacy synchronous PDF routes remain; PDF downloads panel on staff/parent results and analytics student dashboard; `pdf-exports:prune` daily 02:40 (with `--dry-run`, audit `system.pdf_exports_pruned`); `PdfExportTest` 7/106; full suite 409/13033 across 71 classes; 35 migrations/99 tables; no new permissions/roles/dependencies/config/env keys or API changes (still 55 operations). Queued PDFs require a running `php artisan queue:work` worker (tests use `sync`); finance receipts, library labels and attendance report PDFs remain synchronous; manual real-browser/queue-worker verification remains open |
| F-43 | Read replicas or report tables | Separate reporting load from transactional writes |
| F-44 | Index review and query optimisation (pass 26 delivered grouped result/attendance aggregates, batched analytics/promotion queries and streamed report CSV exports; pass 27 added nine composite query-path indexes with schema coverage tests; pass 39 adds platform queue health monitoring and failed-job retry/forget controls for the database queue; pass 40 adds analytics dashboard aggregate caching, pass 41 adds event-driven invalidation for normal Eloquent writes, pass 42 adds cached API overview and failure-path tests, pass 43 adds scheduled read-only `queue:health` warnings, pass 44 adds cached reports index summary while CSV exports remain live, and pass 46 adds a MariaDB 10.11 CI `database` job running migrations, seeders and the full suite) | Remaining work is real-volume `EXPLAIN`/plan validation, workload tuning, worker supervision and horizontal queue scaling |
| F-45 | Horizontally scalable queue workers (pass 39 adds database queue health monitoring and failed-job controls, pass 43 adds scheduled read-only `queue:health` stale/failed warnings with `--fail-on-warning`; a worker is still required, retries do not guarantee completion, and there is no built-in paging/worker supervision) | Database queue is fine for one school; Redis/SQS/Horizon and worker supervision later |

## 6. UX and accessibility

| # | Enhancement | Why |
| --- | --- | --- |
| F-46 | Accessibility baseline complete (passes 23-25) and custom CSS palette contrast hardened with regression tests (pass 45); full WCAG 2.1 AA manual audit and PDF/Bootstrap-state checks remain | Keyboard skip links/landmarks/focus/ARIA/labels/live regions; AA custom color palette delivered across layouts and Blade views; pass 24 added GET filter control labels, chart data-table alternatives and modal sidebar focus trapping; pass 25 labelled all 439 non-GET form controls including inline row/modal actions; pass 55 labels all 21 modal close buttons and adds PDF template contrast/print/semantic-table static checks; remaining manual WCAG 2.1 AA, screen-reader, PDF visual/accessibility and Bootstrap component-state gaps are tracked as K-61/K-40 |
| F-47 | Mobile-first table patterns — **implemented in pass 64** | Wide data tables are hard on small screens. Pass 64 progressively enhances `.table-responsive` tables in `public/assets/app.js` (first-row `thead` labels copied to `tbody`/`tfoot` cells, `iems-mobile-table`, `tfoot`/empty-colspan handling, nested-table scoping, overflow-derived focusable `role="region"` scroll wrappers with derived `aria-label` on load/debounced resize, `data-no-mobile-table` opt-out); `public/assets/app.css` stacks labelled rows as cards below 768 px, visually hides `thead` for assistive technology and keeps touch scrolling, thin scrollbar and `:focus-visible` outline for non-JS/opt-out fallback; `academic/index`, `results/student` and `timetable/index` adjusted so all non-PDF web tables are wrapped. `ResponsiveTablesTest` 4/302 static/rendered-markup checks; no schema/route/permission/dependency/config/env changes; real-device visual/keyboard/screen-reader verification remains manual |
| F-48 | Empty-state illustrations and onboarding checklist — **implemented in pass 65** | New school administrators need guidance. Pass 65 adds the anonymous `<x-empty-state>` Blade component with an inline SVG partial (10 decorative `aria-hidden` variants, no inline styles) and migrates all 122 legacy empty-state blocks across 90 Blade views to it; `public/assets/app.css` adds illustration/compact and onboarding checklist styles. `SchoolOnboardingService::checklist()` returns a school-scoped, permission-filtered 7-step setup checklist (current academic year, grades+sections, subjects, active teacher, active student, active fee structure, timetable session) rendered on the school dashboard only when accessible incomplete steps exist, with an accessible progress bar, completion markers and safe action links. `OnboardingAndEmptyStatesTest` 4/267 static/rendered-markup checks; 392/12467 full suite across 68 classes; no schema/route/permission/role/dependency/config/env changes; real browser/device visual/keyboard/assistive-technology verification remains manual |
| F-49 | Bulk actions (marks, attendance, invoices) — **implemented in pass 66** | Reduces repetitive work for large sections. Pass 66 adds client-side staged bulk actions inside the existing save forms: exam marks (select roster, set score or mark absent, existing save persists; hidden on published/locked exams) and attendance (select roster, apply status or clear remarks, existing save/offline sync persists; hidden on locked registers, `data-mark-all` scoped per form with change events), plus a server-side tenant-safe invoice register bulk due-date update (`POST /finance/invoices/bulk` under `finance.manage`, 1-200 distinct tenant IDs, today-or-later date, atomic rejection of paid/cancelled rows, transactional due-date-only update, audit `finance.invoices_bulk_due_date_updated`, disabled ineligible row checkboxes, confirmation prompt). `public/assets/app.js`/`app.css` add shared selection/count/indeterminate/toolbar helpers and `.iems-bulk-toolbar` styles. `BulkActionsTest` 4/73; full suite 396/12550 across 69 classes; 406 routes (348 web + 55 API v1 + 2 callbacks + 1 CSP report); no schema/permission/role/dependency/config/env changes; automated local Chrome verified marks staging + save, attendance staging controls and invoice bulk due-date update + persistence; attendance save persistence covered by tests (local demo DB had pending pass 63 migrations), physical-device/touch and screen-reader checks remain manual |
| F-50 | Dark mode polish — **implemented in pass 67** | Bootstrap utilities support it; needs testing across views. Pass 67 adds external CSP-safe `public/assets/theme.js` loaded before CSS via `partials/theme-init` in all 7 HTML layouts (stored `iems.theme` localStorage or system `prefers-color-scheme` applied to `html[data-bs-theme]` before paint, live system/cross-tab sync, accessible `data-theme-toggle` labels/tooltips/sun-moon icons, `meta[name="theme-color"]` sync, `iems:themechange` event and `window.IemsTheme` chart palette/refresh API), shared `partials/theme-toggle`, dark CSS custom properties/Bootstrap palette/legacy utility overrides/white-panel exceptions/system-dark offline fallback/print light overrides in `app.css`, theme-class SVG performance chart, Chart.js defaults/instance refresh with `CHART_COLOR_TOKENS` mapping all 8 chart views, service-worker cache `v2` precaching `assets/theme.js` and script-free `offline.html` with `color-scheme: light dark`; `DarkModeTest` 5/229, `AccessibilityTest` 18/2023 (dark WCAG AA contrast), `PwaBaselineTest` 5/99; full suite 402/12922 across 70 classes; 155 Blade views; no schema/route/permission/role/dependency/config/env changes; automated local Chrome verified light/dark rendering, persistence/system fallback, charts, contrast, keyboard and 375 px overflow, while physical-device and actual screen-reader verification remain manual |

## 7. Suggested sequencing

1. **F-16, F-19, F-20 provider-specific wiring** — when Ethio telecom/SMS and
   Telebirr/CBE Birr/eBirr credentials and official API documents arrive, align live
   adapter payload formats/signature schemes and verify live delivery/callbacks (sandbox
   drivers, signed callback endpoints and `payments:reconcile` already exist and are
   tested locally).
2. **F-24 mobile/PWA client (against the existing `/api/v1`)** — the REST/JSON API (F-23),
   its public OpenAPI 3.1 contract at `/api/v1/openapi.json` (pass 54), pass 55
   zero-dependency browser SDK and installable PWA static shell (manifest, static-only
   service worker, offline fallback; API/authenticated HTML never cached), campaign
   composer/audience filters and campaign scheduling/rate controls (F-18) are implemented; a
   browser/PWA client can now consume `/api/v1`. Pass 63 adds attendance-only offline capture
   with conflict-safe idempotent sync (`POST /attendance/sync`, `POST /api/v1/attendance/sync`,
   session revisions and retained sync submissions). Remaining: native mobile wrapper,
   general offline authenticated data storage, push notifications and manual real-browser
   PWA/offline verification. Live campaign delivery still waits on K-01 credentials.
3. Everything else as school demand dictates. Queued report-card/transcript PDF exports
   (F-42) were implemented in pass 68 with tracked `pdf_exports` rows, owner-only downloads
   and daily pruning; finance receipts, library labels and attendance report PDFs remain
   synchronous (small/quick), and real queue-worker/browser verification remains manual.
   Pass 69 adds transcript-preparation student roster exports (Excel/PDF) and shared
   analytics-ready demo seeders for two schools; manual Excel/LibreOffice review of roster
   workbooks remains outstanding. Pass 70 adds live XLSX/PDF/HTML formats to custom report
   exports on the existing route (reusing `XlsxWriterService` and a shared print-friendly
   PDF/HTML template); pass 71 makes per-definition snapshot and scheduled-delivery formats
   configurable (CSV default, XLSX/PDF/HTML selectable, format-aware storage/download/email
   attachments/off-site checksums), and manual Excel/LibreOffice/Google Sheets/PDF/HTML
   review plus live SMTP/off-site/queue-worker verification remain outstanding (K-67/K-68).
   Pass 72 adds library circulation, staff attendance and staff leave sources to the same
   builder/export/snapshot/delivery paths with automated school-scoped filter/row/tenant
   coverage; the manual review limits above still apply. Pass 80 adds student Excel/XLSX
   import support and an XLSX import template using dependency-free reader/writer services
   with reader/structural tests only; manual Excel/LibreOffice/Google Sheets review remains
   outstanding (K-70). Pass 81 adds dedicated guardian directory/profile/management
   views and actions with automated permission/tenant/workflow tests; manual browser and
   screen-reader walkthrough of those screens remains outstanding (K-71).

Every enhancement should ship with: permissions if new actions, audit rows for privileged
mutations, tenant scoping tests, honest failure states, and documentation updates in the same
change.
