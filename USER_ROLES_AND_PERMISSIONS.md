# IEMS — User Roles and Permissions

Authorization uses a custom RBAC layer (no third-party package). Roles carry a scope
(`platform` or `school`) and hold permissions through `permission_role`. Users receive roles
through `user_roles`, which also stores an optional `school_id` so a grant can be limited to
one school.

## 1. Enforcement

- `User::hasPermission(string $slug)` unions the permissions of all the user's roles and
  treats a `*` grant as holding everything **except** permissions of the other scope.
- `AccessControlSeeder` removes every `platform.*` permission from school-scoped roles, so a
  school administrator cannot obtain platform access even though its pattern is `*`.
- `AppServiceProvider` registers `Gate::before`, which authorises a request when the user
  holds the permission. Controllers/routes use `can:<slug>` middleware; views use `@can`.
- Route-level permission checks are the primary control. Controller code adds tenant and
  ownership checks (see `SYSTEM_ARCHITECTURE.md`).
- The in-app notification inbox (`/notifications`, list/open/mark read/read-all) requires
  only authentication (any active signed-in user); every query is restricted to the
  authenticated user's own `notifications` rows and cross-user access returns 404. No new
  permission was added for it.
- Two-factor authentication (F-34, pass 16) is orthogonal to permissions: it is enforced for
  the privileged role slugs `super_admin`, `multi_school_admin`, `school_admin`, `principal`,
  `vice_principal`, `academic_director`, `registrar`, `exam_officer`, `finance_officer`,
  `hr_officer`, `ict_admin` and for any platform-scoped role; other roles may opt in.
  Privileged accounts cannot disable 2FA in the profile. Resetting another user's 2FA uses
  the existing `users.manage` permission (tenant-scoped, self-reset refused, platform-admin
  targets restricted to platform admins) and is audited. No new permission or role was added
  in pass 16 (catalogue 85, roles 17). Pass 28 credential/session revocation is orthogonal
  to permissions: admin resets/suspension and profile password changes revoke sessions and
  tokens under the same existing permissions, and disabling own non-privileged 2FA revokes
  API tokens; no permission or role changes. Pass 17 adds `audit.export` for filtered audit CSV
  export, granted to `multi_school_admin`, `principal` and `ict_admin` (plus the
  `super_admin`/`school_admin` wildcards), bringing the catalogue to 86 permissions; roles
  remain 17. Pass 18 (F-38) changes no permissions or roles; it applies central upload
  validation and scanning to existing upload routes. Pass 19 (F-39) changes no permissions
  or roles; security headers and CSP apply globally to every response. Pass 20 (F-40)
  changes no permissions or roles; database backup encryption/decryption uses CLI commands
  (`db:backup`, `backup:verify`, `backup:decrypt`) and the existing platform-only Backups
  screen (`backups.manage`), so no seeder re-run is required. Pass 21 (authenticated
  `IEMSENC2` backup encryption with legacy `IEMSENC1` readable) changes no permissions,
  roles or routes, so no seeder re-run is required. Pass 22 (CSP `style-src 'self'` with
  styles moved to `public/assets/app.css`) changes no permissions, roles or routes, so no
  seeder re-run is required. Pass 23 (accessibility/keyboard-navigation hardening: skip
  links, landmarks, focus styles, ARIA state, labels and table scopes) changes no
  permissions, roles or routes, so no seeder re-run is required. Pass 24 (accessibility
  follow-up: filter control labels, chart data alternatives and mobile sidebar focus
  trap/dialog semantics) changes no permissions, roles or routes, so no seeder re-run is
  required. Pass 25 (accessibility labels for 439 non-GET form controls) changes no
  permissions, roles or routes, so no seeder re-run is required. Pass 26 (batched
  result/attendance aggregates and streamed report exports) changes no permissions, roles or
  routes, so no seeder re-run is required. Pass 27 (composite query-path indexes) changes no
  permissions, roles or routes, so no seeder re-run is required. Pass 28 (credential/session
  lifecycle revocation) changes no permissions, roles or routes, so no seeder re-run is
  required. Pass 29 (profile recovery-code regeneration) changes no permissions or roles
  and adds one authenticated profile route (`profile.two-factor.recovery-codes`), so no
  seeder re-run is required. Pass 30 (audit CSV export row caps and cursor paging) changes
  no permissions or roles and adds no routes, so no seeder re-run is required. Pass 31
  (ZIP/Office archive entry scanning) changes no permissions, roles or routes, so no seeder
  re-run is required. Pass 32 (CSP violation report collection) changes no permissions or
  roles and adds one unauthenticated, throttled, log-only public route
  (`POST /security/csp-report`), so no seeder re-run is required. Pass 33 (database backup
  off-site copies) changes no permissions, roles, grants or routes, so no seeder re-run is
  required. Pass 34 (CSP report-only mode and trusted proxy HTTPS detection) changes no
  permissions, roles, grants or routes, so no seeder re-run is required. Pass 35 (API token
  expiry, `api`-ability enforcement and pruning) changes no permissions, roles, grants or
  routes, so no seeder re-run is required; the `api` ability is a token scope checked in
  addition to (never instead of) role permissions and tenant scope. Pass 36 (library
  renewals, copy status lifecycle and PDF label sheets) changes no permissions, roles or
  grants and reuses `library.loans.manage` (`library.loans.renew`) and
  `library.catalogue.manage` (`library.copies.status`, `library.labels.pdf`) for 3 web
  routes, so no seeder re-run is required. Pass 37 (read-only library API and portal loan
  listings) changes no permissions, roles or grants and reuses `lms.view` for the catalogue
  API plus `library.loans.manage` for circulation APIs for 6 API v1 routes, so no seeder
  re-run is required. Pass 38 (library replacement fees and daily overdue accrual) changes
  no permissions, roles or grants and reuses the existing library catalogue/circulation
  routes and the scheduled `library:accrue-fines` command, so no seeder re-run is required.
  Pass 39 (platform queue health monitoring and failed-job controls) adds the single
  permission `platform.queue.manage` granted to `super_admin` (wildcard) and
  `multi_school_admin` (`platform.*`) only, so re-run `AccessControlSeeder` on existing
  databases; school roles remain excluded. Passes 40-42 (analytics dashboard and API
  overview aggregate caching with event-driven invalidation) change no permissions, roles
  or grants and add no routes; they reuse `analytics.view` for the web `/analytics`
  dashboard including the **Refresh now** link (`?refresh=1`) and for
  `GET /api/v1/analytics/overview` (including its optional `?refresh=1`), while
  `analytics.predict` remains train-only. No seeder re-run is required. Pass 43 (scheduled
  read-only `queue:health` checks and `oldest_reserved_at` reporting) changes no
  permissions, roles or grants and adds no routes; the command is a scheduler task and the
  Platform > Queue health screen keeps `platform.queue.manage`, so no seeder re-run is
  required. Pass 44 (cached reports index summary with freshness/refresh) changes no
  permissions, roles or grants and adds no routes; the reports index and its **Refresh now**
  link (`?refresh=1`) keep the existing `analytics.view`/`reports.view` guards and CSV
  exports keep `reports.export`, so no seeder re-run is required. Pass 45 (CSS contrast
  palette and WCAG AA contrast tests) changes no permissions, roles or routes, so no
  seeder re-run is required. Pass 46 (MariaDB CI database job and portable backup test)
  changes no permissions, roles or routes; the local MariaDB seeder and CI MariaDB seeder
  both confirm the same 87 permissions and 17 roles, so no seeder re-run is required. Pass 47
  (exam marks CSV import wizard) adds 6 web routes under the existing `exams.marks` guard and
  changes no permissions, roles or grants, so no seeder re-run is required. Pass 48 (guardians
  CSV import wizard) adds 6 web routes under the existing `guardians.manage` guard and changes
  no permissions, roles or grants, so no seeder re-run is required. Pass 49 (custom report
  builder) adds the `reports.custom` permission (catalogue 87 → 88; roles unchanged at 17)
  granted to `multi_school_admin`, `principal`, `academic_director`, `registrar`,
  `exam_officer` and `finance_officer` (plus `super_admin`/`school_admin` via wildcard), so
  re-run `AccessControlSeeder` on existing databases; the 8 new report routes are gated by
  `reports.view` (index/preview), `reports.export` (CSV export and snapshot download) and
  `reports.custom` (create/edit/delete and manual snapshots). Pass 50 (scheduled report
  snapshot delivery) adds no permissions, roles or grants and no seeder re-run is required;
  configuring delivery requires both the existing route access and `reports.export` (so
  `reports.custom`-only updates preserve delivery settings and attempting to set delivery
  returns 403), and the 8 report routes are unchanged. Pass 51 (explicit finance adjustment
  ledger records) adds the `finance.adjust` permission (catalogue 88 → 89; roles unchanged
  at 17) granted to `finance_officer` (plus `super_admin`/`school_admin` via wildcard), so
  re-run `AccessControlSeeder` on existing databases; `GET /finance/adjustments`
  (`finance.adjustments.index`) is gated by the existing `finance.view` permission and
  `POST /finance/adjustments` (`finance.adjustments.store`) by `finance.adjust`. Recording
  entries never mutates payments, receipts, refunds, scholarships or invoice balances/status.
  Pass 59 (school-fee/LMS billing separation, LMS fee policy and finance reporting) changes
  no permissions, roles or grants: the 4 new fee-exemption web routes
  (`finance.exemptions.index/store/toggle/destroy`) reuse the existing `finance.manage`
  permission, and `GET /finance/reports` keeps `finance.reports`; so no seeder re-run is
  required (catalogue remains 89 permissions / 17 roles). Pass 60 (student performance
  monitoring and attendance/absenteeism analysis) changes no permissions, roles or grants:
  the 2 student monitoring routes (`analytics.students.index/show`) reuse `analytics.view`,
  the attendance report export route (`attendance.reports.export`) reuses `attendance.reports`
  (the report page keeps `attendance.reports`), and platform cross-school attendance
  comparison remains under `platform.schools.view` on `/platform/reports`; so no seeder
  re-run is required (catalogue remains 89 permissions / 17 roles). Pass 61 (historical
  performance regression/prediction and comparative analysis) changes no permissions, roles
  or grants: `GET /analytics/comparison` reuses `analytics.view` (`throttle:analytics`),
  `GET /platform/reports/comparison` and `GET /platform/reports/predictions` require
  `platform.reports.view` (`throttle:reports`), and existing `/analytics` and
  `POST /analytics/predict` keep `analytics.view` / `analytics.predict`; school-scoped admins
  receive 403 on platform comparison/predictions and no seeder re-run is required
  (catalogue remains 89 permissions / 17 roles). Pass 62 (educational M&E dashboard and
  configurable indicator definitions) changes no permissions, roles or grants: the M&E
  dashboard (`GET /analytics/monitoring`, `analytics.monitoring`) and definitions index
  (`GET /indicators/definitions`, `indicators.definitions.index`) reuse `analytics.view`
  (`throttle:analytics` on the dashboard); definitions create/update/delete/restore
  (`indicators.definitions.store/update/destroy/restore`) reuse `indicators.manage`; and the
  platform M&E overview (`GET /platform/reports/monitoring`,
  `platform.reports.monitoring`) requires `platform.reports.view` (`throttle:reports`). No
  seeder re-run is required (catalogue remains 89 permissions / 17 roles). Pass 63 (offline
  attendance capture with conflict-safe sync) changes no permissions, roles or grants:
  `POST /attendance/sync` (`attendance.sync`) and `POST /api/v1/attendance/sync`
  (`api.v1.attendance.sync`) both use the existing `attendance.mark` permission. Unprivileged
  teachers must still have a matching teacher profile and section/subject assignment (403
  otherwise); section-wide sync marking is inferred for holders of `attendance.approve`,
  `attendance.lock` or `school.settings.manage`; missing tenant context is 403 and
  unauthenticated requests return 401. No seeder re-run is required (catalogue remains 89
  permissions / 17 roles). Pass 64 (mobile-first table patterns, F-47) changes no
  permissions, roles, grants or routes: it updates existing front-end
  `public/assets/app.js`/`app.css`, three Blade views (`academic/index`, `results/student`,
  `timetable/index`) and tests only, so no seeder re-run is required (catalogue remains 89
  permissions / 17 roles). Pass 65 (empty-state illustrations and onboarding checklist, F-48)
  changes no permissions, roles, grants or routes: the anonymous `<x-empty-state>`
  component is presentation-only, and `SchoolOnboardingService::checklist()` filters its
  seven setup steps with existing permissions (`academic.manage` for academic year,
  grades/sections and subjects; `teachers.manage`; `students.create`; `finance.manage`;
  `timetable.manage`) and hides the dashboard card when no permitted step applies or all
  visible steps are complete. No seeder re-run is required (catalogue remains 89 permissions
  / 17 roles). Pass 66 (bulk actions for marks, attendance and invoices, F-49) likewise adds
  no permission, role, grant or route-catalogue change: the new web route `POST
  /finance/invoices/bulk` (`finance.invoices.bulk`) reuses existing `finance.manage`, marks
  bulk controls reuse `exams.marks`/editable-mark gating, and attendance bulk controls reuse
  `attendance.mark`/unlocked-register gating; no seeder re-run is required (catalogue remains
  89 permissions / 17 roles).

## 2. Role catalogue

| Slug | Name | Scope | Effective permissions |
| --- | --- | --- | --- |
| `super_admin` | Platform Super Administrator | Platform | All permissions (`*`) |
| `multi_school_admin` | Multi-School Administrator | Platform | `platform.*`, `analytics.view`, `reports.view`, `reports.export`, `reports.custom`, `users.view`, `audit.view`, `audit.export`, `announcements.manage` |
| `school_admin` | School Administrator | School | All school-scoped permissions (`*`, platform permissions stripped) |
| `principal` | Principal | School | Dashboard, academic view, students/guardians/teachers/staff view, staff attendance lock/approve, attendance view/reports, SMS view + campaigns, exams view/approve/publish/correct, results, promotion view/approve, certificates view, reports/export/custom, analytics + indicators manage, LMS view/publish, announcements, users view, messages + oversight, audit view/export, timetable view |
| `vice_principal` | Vice Principal | School | Dashboard, academic/students/teachers view, attendance view/reports, SMS view, exams view, results, promotion view, certificates view, reports, analytics, LMS view, announcements, timetable view |
| `academic_director` | Academic Director | School | Academic + timetable manage/substitutions, students/teachers view, exam create/approve/publish/correct/invigilation/item analysis, question bank, results, promotion view, reports/export/custom, analytics + indicators manage, LMS view/publish, certificates view, announcements |
| `registrar` | Registrar | School | Students create/edit/import/export/duplicate review and merge, guardians manage, attendance view, results, promotion view, certificates issue/verify, reports/export/custom, LMS enrol, announcements, timetable view |
| `teacher` | Teacher | School | Attendance mark/correct, exams create/marks/item analysis, question bank, results, LMS view/create/grade/library, messages, reports, announcements, timetable view |
| `instructor` | Subject Instructor | School | Exams view/marks, results, LMS view/create/grade/library, messages |
| `exam_officer` | Examination Officer | School | Exam create/marks/approve/publish/lock/correct/invigilation/item analysis, question bank, results, promotion view, certificates view, reports/export/custom, analytics, timetable view |
| `finance_officer` | Finance Officer | School | Finance view/manage/verify/refund/adjust/configure/reports, reports export/custom, LMS enrol |
| `hr_officer` | Human Resource Officer | School | Staff view/manage and staff attendance lock/correct, teachers view, attendance view/reports, reports, announcements |
| `librarian` | Librarian | School | LMS view/library manage, physical library catalogue manage + loans manage, students view, reports, messages |
| `ict_admin` | ICT Administrator | School | School settings, users view/manage, settings view/manage, integrations, SMS configure + view + campaigns, audit view/export, backups permission (platform backups screen also requires platform access, so in practice `super_admin`), LMS manage, reports |
| `student` | Student | School | LMS view, quizzes attempt, messages, certificates view |
| `parent` | Parent / Guardian | School | Messages, certificates view |
| `external_instructor` | External Instructor | School | LMS view/create/grade, messages, discussions moderate |

`backups.manage` guards the platform Backups list/download screen
(`GET /platform/backups*`), which also sits inside the platform permission group requiring
`platform.schools.view`; in practice only `super_admin` can open it (`school_admin` wildcard
and `ict_admin` receive 403, and `multi_school_admin` lacks `backups.manage`).
`messages.oversight`, `finance.configure` and `platform.settings.manage` each guard a
dedicated screen since pass 11: `/messages/oversight` (school-scoped conversation list and
read-only moderator thread access since pass 57, with non-participant views audited as
`message.thread_oversight_viewed`), `/finance/settings` (per-school payment instructions shown on
portal invoices) and `/platform/settings` (platform name, support contacts and maintenance
notice stored in `system_settings` and rendered in the layout). `principal` holds
`messages.oversight`; `finance_officer` holds `finance.configure`. Role management
is available on the Users & roles screen
(create role, edit permissions, delete unused non-system roles); the deletion is blocked for
system roles, platform roles for non-platform admins, and roles assigned to users. User-role
removal is not implemented. Student archive/import/export are implemented behind
`students.delete`, `students.export` and `students.import`. The pass 13 CSV/Excel import wizard
(`GET /students/import`, template with optional `?format=xlsx`, `analyze`, `preview`, `confirm`
and `{token}/errors`) is guarded by the existing `students.import` permission; pass 80 adds
Excel/XLSX upload and XLSX template support through the same permission with no new permission,
role or route; temporary upload state is private to the uploading user and active school. Pass
81 adds dedicated parent/guardian management under `/guardians` reusing existing
`guardians.view` (directory/profile) and `guardians.manage` (create/edit/verify/unverify/
portal account/student link-unlink) permissions, preserving existing `students.guardians.*`
routes; visibility and actions are tenant-scoped through active-school student links, global
guardian phones stay unique, and there is no new permission, role or seeder change (91
permissions / 17 roles unchanged). Users can edit their own name/email/phone on the profile
page (`profile.update`).

## 3. Permission catalogue (91 entries)

### Platform
`platform.dashboard.view`, `platform.schools.view`, `platform.schools.manage`,
`platform.reports.view`, `platform.settings.manage`, `platform.queue.manage`

`platform.settings.manage` guards `/platform/settings` (platform name, support email/phone
and maintenance notice in `system_settings`); the route also sits in the platform group
requiring `platform.schools.view`, so in practice `super_admin` and `multi_school_admin`
hold it. `platform.queue.manage` guards Platform > Queue health (`GET /platform/queue`,
`POST /platform/queue/{uuid}/retry`, `POST /platform/queue/{uuid}/forget`), granted to
`super_admin` via wildcard and `multi_school_admin` via `platform.*` only; school roles never
hold it. The pass 43 scheduled read-only `queue:health` command is a console/scheduler task
with no HTTP route or additional permission. Pass 61 platform comparison and multi-school
predictions (`GET /platform/reports/comparison`, `GET /platform/reports/predictions`) require
`platform.reports.view` and sit inside the platform route group that also requires
`platform.schools.view`; school-scoped admins receive 403. Pass 62 platform M&E overview
(`GET /platform/reports/monitoring`, `platform.reports.monitoring`) likewise requires
`platform.reports.view`, sits inside the platform group requiring `platform.schools.view`,
and returns 403 to school-scoped admins; school definitions and the M&E dashboard remain
under `analytics.view` with mutations under `indicators.manage`.

### School and academics
`school.dashboard.view`, `school.settings.manage`, `academic.view`, `academic.manage`,
`timetable.view`, `timetable.manage`, `timetable.substitutions`

`timetable.substitutions` (pass 14) guards recording, assigning and removing timetable
substitutions on `/timetable/substitutions`; listing the substitution screen uses
`timetable.view`. `academic_director` holds it and `school_admin` receives it via wildcard.

### Students
`students.view`, `students.create`, `students.edit`, `students.delete`, `students.import`,
`students.export`, `students.merge`, `guardians.view`, `guardians.manage`

`students.merge` (pass 79) guards controlled duplicate review, non-mutating merge preview and
transactional merge (`GET /students/duplicates`, `GET /students/duplicates/preview`,
`POST /students/merge`), which also require `students.view`; it is held by `registrar` and
wildcard admins. Existing databases must re-run `AccessControlSeeder` to create the
permission and grant it (catalogue 90 -> 91, roles unchanged at 17). Pass 80 adds student
Excel/XLSX import support to the existing wizard and legacy import routes under the existing
`students.import` permission, with no permission, role, route or seeder change (catalogue
remains 91 permissions / 17 roles; no seeder re-run required for pass 80). Pass 81 adds 11 web
routes under `guardians.*` guarded by the existing `guardians.view` (directory `GET
/guardians`, profile `GET /guardians/{guardian}`) and `guardians.manage` (create, store, edit,
update, verify, unverify, portal account, student link and unlink) permissions; existing
`students.guardians.*` routes/contracts remain unchanged, and there is no permission, role,
grant or seeder change (catalogue remains 91 permissions / 17 roles; no seeder re-run required
for pass 81).

### Staff
`teachers.view`, `teachers.manage`, `staff.view`, `staff.manage`,
`staff.attendance.lock`, `staff.attendance.correct`, `staff.attendance.approve`

`staff.view` grants read access to the staff directory, staff attendance register, staff
correction list and leave list; `staff.manage` is required to add/edit staff, save daily
attendance on unlocked dates and record/review leave requests (`staff.leave.*`). Approving a
leave request automatically marks staff attendance as `on_leave` for every unlocked date in
the range; locked dates are skipped and reported in the flash message and audit description.
`staff.attendance.lock` locks a marked staff attendance date (blocks later direct register
saves with 423); `staff.attendance.correct` submits a correction request against a record on
a locked date; `staff.attendance.approve` approves/rejects pending correction requests
(approval applies the change in a transaction). `principal` holds lock + approve, `hr_officer`
holds lock + correct, and `school_admin` receives all three via its school-scoped wildcard.

### Attendance and SMS
`attendance.view`, `attendance.mark`, `attendance.correct`, `attendance.approve`,
`attendance.lock`, `attendance.reports`, `sms.view`, `sms.retry`, `sms.configure`,
`sms.campaigns`

Pass 63 adds no attendance permission: `attendance.mark` covers both the register form
(`attendance.mark`/`attendance.store`) and conflict-safe offline sync (`attendance.sync` web
and `api.v1.attendance.sync` API, both requiring a matching teacher assignment unless the user
holds `attendance.approve`, `attendance.lock` or `school.settings.manage`). `sms.view` gates the SMS outbox and campaign list/detail screens; `sms.campaigns` gates
creating/previewing/saving/scheduling/dispatching/deleting SMS campaigns. `principal` and
`ict_admin` hold `sms.campaigns` (plus `sms.view` for `ict_admin`); `school_admin` receives
it via its school-scoped wildcard. Per-school bulk campaign switch and rate limits
(`sms_campaigns_enabled`, `sms_campaign_max_recipients`, `sms_campaign_daily_limit`) are
edited on the Settings school form and require `settings.manage` (held by `school_admin`
via wildcard and `ict_admin`); no new permission was added in pass 9.

### Students
`students.view` guards the student directory, profile, ID card/registration form/ID card PDF and export links; `students.edit` guards profile edits, portal account creation, new/transfer/re-admission enrolment recordings (`POST /students/{student}/enrollment` and `POST /students/{student}/transfer`), including transfer/re-admission history shown on the student profile; `students.merge` (with `students.view`) guards duplicate review, merge preview and merge execution (`GET /students/duplicates`, `GET /students/duplicates/preview`, `POST /students/merge`) and is granted to `registrar` plus wildcard admins. Certificates: `certificates.view` guards certificate list/show/PDF/ID card viewing while `certificates.issue` guards manual admission/enrollment/promotion/other certificate issuance and replacement reissues (`POST /certificates/{certificate}/reissue`, route name `certificates.reissue`), including reason validation, one reissue per certificate and tenant/cross-school guards; public verification remains unauthenticated. Passes 76-78 added no permissions; pass 79 adds `students.merge` as described above.

### Examinations
`exams.view`, `exams.create`, `exams.marks`, `exams.approve`, `exams.publish`, `exams.lock`,
`exams.correct`, `exams.item_analysis`, `exams.invigilation`, `question_bank.manage`, `results.view`,
`promotion.view`, `promotion.approve`, `certificates.view`, `certificates.issue`,
`certificates.verify`

`exams.invigilation` (pass 14) guards assigning and removing exam invigilators on
`/exams/{exam}/invigilation`; viewing the roster uses `exams.view`. `academic_director` and
`exam_officer` hold it and `school_admin` receives it via wildcard. `exams.correct` (pass 75)
guards `POST /exams/{exam}/marks/correct` for published/locked result corrections with mandatory
reasons and immutable old/new audit history; `principal`, `academic_director`, `exam_officer`
and wildcard admins hold it, while teachers do not. Existing databases must re-run
`AccessControlSeeder` to create the permission and apply the role grants (catalogue 89 -> 90,
roles unchanged at 17).

### Learning
`lms.view`, `lms.manage`, `lms.courses.create`, `lms.courses.publish`, `lms.enroll`,
`lms.grade`, `lms.library.manage`, `lms.quizzes.attempt`, `discussions.moderate`,
`library.catalogue.manage`, `library.loans.manage`

Pass 57 keeps `lms.courses.create` for course creation/editing/submission to `pending`,
but publication approval is explicitly restricted to `lms.courses.publish` reviewers:
`principal` gained it and `instructor` lost it (academic director and wildcard
`school_admin`/`super_admin` already held it; catalogue remains 89 permissions / 17 roles).
Draft/archived -> `pending` (`lms.courses.submit`, course managers/creators/instructors),
`pending` -> `published` (`lms.courses.approve`) or back to `draft` with a required note
(`lms.courses.reject`), and `published` -> `archived` (`lms.courses.unpublish`), all
reviewer actions requiring `lms.courses.publish`; only published courses are visible to
students and unpublishing keeps enrollment records. Existing databases must re-run
`AccessControlSeeder` to pick up the grant change.

`lms.library.manage` manages e-library materials only. Pass 15 adds
`library.catalogue.manage` (physical library titles/copies, generated barcodes, labels and
deletions) and `library.loans.manage` (circulation issue/return and overdue handling); pass
36 adds copy status transitions and DomPDF label sheets under `library.catalogue.manage`,
and loan renewals under `library.loans.manage`; both are granted to `librarian` and
`school_admin` via wildcard. Physical catalogue browsing (`GET /library`) uses `lms.view`;
fine invoices remain under `finance.*` and manual verification under `finance.verify`.

### Finance
`finance.view`, `finance.manage`, `finance.verify`, `finance.refund`, `finance.adjust`,
`finance.configure`, `finance.reports`

`finance.configure` guards `/finance/settings` (per-school `payment_instructions` and
`payment_contact` stored in the school `settings` JSON, saved with `finance.settings_updated`
audit and shown on student/parent portal invoice pages). Held by `finance_officer` and
`school_admin` (wildcard). Payment gateway credentials remain under `integrations.manage`
on the Settings screen. Pass 51 adds `finance.adjust` (Record finance adjustment entries),
granted to `finance_officer` and `school_admin` (plus `super_admin` wildcard), guarding
`POST /finance/adjustments` for manual credit/debit entries and approved-refund/active-
scholarship credit entries (`recorded_by` audit `finance.adjustment_recorded`); the ledger
list at `GET /finance/adjustments` uses existing `finance.view`, so users who only hold
`finance.view` (or other finance read access) see a read-only ledger and no recording form.
No other named role receives `finance.adjust`.

### Analytics and reporting
`analytics.view`, `analytics.predict`, `indicators.manage`, `reports.view`, `reports.export`,
`reports.custom`

`analytics.view` gates the analytics dashboard, indicator listing and report pages, and
since pass 40 also the web `/analytics` **Refresh now** link (`?refresh=1`) that recomputes
and re-caches the dashboard summary (`ANALYTICS_CACHE_TTL` default 300 s; `0` disables);
since pass 41 normal Eloquent writes automatically invalidate the school's cached summary
via `AnalyticsCacheInvalidator`, pass 42 caches the `GET /api/v1/analytics/overview`
payload under the same `ANALYTICS_CACHE_TTL` (optional `?refresh=1`; no route or extra
permission), and pass 44 caches the reports index summary under the same TTL/generation
with **Refresh now** (`?refresh=1`) on the reports page (existing `analytics.view` or
`reports.view` access; no additional permission). `indicators.manage` is required to
create/update/delete educational indicators. Cached dashboard/API overview/reports index
aggregates use the same existing grants; no new permission was added and `analytics.predict`
remains required only for regression training. Pass 49 adds `reports.custom` (Build and
schedule custom reports), granted to `multi_school_admin`, `principal`, `academic_director`,
`registrar`, `exam_officer` and `finance_officer` (plus `super_admin`/`school_admin` via
wildcard). The custom report builder reuses `reports.view` for the saved list and dry-run
preview, reuses `reports.export` for filtered streaming CSV downloads and local snapshot
downloads, and uses `reports.custom` for create/edit/delete and manual snapshot generation.
Pass 50 adds opt-in scheduled report snapshot delivery (email CSV attachment and/or off-site
disk upload) with no new permission or role: delivery configuration requires both route
access and `reports.export`, so `reports.custom`-only updates cannot set delivery settings,
and scheduled delivery by `reports:run-scheduled` uses the existing grants and saved
definition configuration.

### Administration
`users.view`, `users.manage`, `roles.manage`, `settings.view`, `settings.manage`,
`announcements.manage`, `messages.use`, `messages.oversight`, `audit.view`, `audit.export`,
`backups.manage`, `integrations.manage`

`audit.view` guards the audit screen (`GET /audit`). Pass 17 adds `audit.export`
(`GET /audit/export`, throttled 10/min): it exports the filtered audit trail as CSV with
tenant scoping, spreadsheet-formula neutralisation and an `audit.exported` audit entry.
It is granted to `multi_school_admin`, `principal` and `ict_admin` (plus `super_admin` and
`school_admin` via wildcard); `teacher` and other non-audit roles do not receive it.

`messages.oversight` guards `GET /messages/oversight` (school-scoped searchable list of all
conversations) and allows opening threads the moderator does not participate in. Held by
`principal` and `school_admin` (wildcard). Pass 57 makes non-participant oversight viewing
read-only and audited (`message.thread_oversight_viewed`), keeps replies participant-only,
and restricts compose/store recipients through `MessageRecipientService` to active,
same-school, non-self users connected by role/relationship: students may message assigned
section/class teachers and enrolled-course instructors; teachers/instructors may message
same-school staff colleagues plus their authorized students/guardians; parents may message
their children's teachers plus oversight-permission staff; `messages.oversight` roles keep
school-wide recipient access. Disallowed or inactive same-school recipients fail validation;
cross-school recipient IDs are ignored. Pass 58 makes `GET /messages/create?to={id}` prefill
only IDs present in the allowed-recipient list.

## 4. Route-level matrix (selected)

| Capability | Route(s) | Permission |
| --- | --- | --- |
| Register/manage schools | `platform.schools.*` | `platform.schools.manage` / `platform.schools.view` |
| Enter a school context | `platform.context.*` | platform dashboard permission |
| View school dashboard | `school.dashboard` | `school.dashboard.view` (or platform) |
| Admit students | `students.create`, `students.store` | `students.create` |
| Verify guardian | `students.guardians.verify` | `guardians.manage` |
| View guardian directory/profiles | `guardians.index`, `guardians.show` (`/guardians`, `/guardians/{guardian}`) | `guardians.view` (pass 81; tenant-scoped through active-school student links including archived/merged review-only records) |
| Manage guardians | `guardians.create/store/edit/update/verify/unverify/account/students.store/students.destroy` | `guardians.manage` (pass 81; global phone uniqueness, idempotent verification/portal provisioning, audited link/unlink; preserves `students.guardians.*`; no seeder change, 91 permissions / 17 roles) |
| Create student portal account | `students.account` | `students.edit` |
| Mark attendance | `attendance.mark`, `attendance.store` | `attendance.mark` |
| Sync offline attendance (web) | `attendance.sync` (`POST /attendance/sync`, JSON, CSRF) | `attendance.mark` (pass 63; same contract as API sync, teacher assignment or `attendance.approve`/`attendance.lock`/`school.settings.manage`) |
| Sync offline attendance (API) | `api.v1.attendance.sync` (`POST /api/v1/attendance/sync`, bearer token + school context) | `attendance.mark` + `api` ability (pass 63; idempotent replay 200, 409 conflict codes, 422 validation not persisted) |
| Lock register | `attendance.sessions.lock` | `attendance.lock` |
| Approve correction | `attendance.corrections.review` | `attendance.approve` |
| View attendance reports and attendance/absenteeism analysis | `attendance.reports` | `attendance.reports` (pass 60 adds period modes, breakdowns, follow-up thresholds, accessible charts) |
| Export attendance reports (CSV/PDF) | `attendance.reports.export` | `attendance.reports` (pass 60; `format=csv|pdf`, `throttle:exports`) |
| View student performance monitoring list/dashboard | `analytics.students.index`, `analytics.students.show` | `analytics.view` (pass 60; tenant/cross-school guards) |
| View cross-school attendance comparison | `platform.reports` | `platform.schools.view` (pass 60 adds date-range attendance/absence rates and flagged students) |
| Train/view performance regression predictions | `analytics.index`, `analytics.train` | `analytics.view` / `analytics.predict` (pass 61 adds model metadata, charts, diagnostics, forecasts and advisory disclaimers) |
| View school comparative analysis | `analytics.comparison` | `analytics.view` (pass 61; defaults to current academic year, cross-school query IDs 404, `throttle:analytics`) |
| Compare schools / view multi-school predictions | `platform.reports.comparison`, `platform.reports.predictions` | `platform.reports.view` (pass 61; school-scoped admins 403, `throttle:reports`) |
| View educational M&E dashboard | `analytics.monitoring` | `analytics.view` (pass 62; school/year/term/grade/section/subject filters, honest unavailable reasons, `throttle:analytics`) |
| Manage configurable indicator definitions | `indicators.definitions.index`, `indicators.definitions.store/update/destroy/restore` | `analytics.view` (index) / `indicators.manage` (mutations) (pass 62; tenant-scoped, cross-school IDs 404, restore-defaults deletes school rows, audits `indicator_definition.*`) |
| View platform M&E overview | `platform.reports.monitoring` | `platform.reports.view` (pass 62; platform group also requires `platform.schools.view`, school-scoped admins 403, `throttle:reports`) |
| Save staff attendance / record and review leave | `staff.attendance.store`, `staff.leave.store/review` | `staff.manage` |
| Lock staff attendance date | `staff.attendance.lock` | `staff.attendance.lock` |
| Request staff attendance correction | `staff.attendance.corrections.store` | `staff.attendance.correct` |
| Review staff attendance correction | `staff.attendance.corrections.review` | `staff.attendance.approve` |
| View staff correction list | `staff.attendance.corrections` | `staff.view` |
| SMS logs | `sms.index`, `sms.show` | `sms.view` |
| SMS campaigns list/detail | `sms.campaigns.index`, `sms.campaigns.show` | `sms.view` |
| Compose/preview/save/schedule/dispatch/delete SMS campaigns | `sms.campaigns.create/preview/store/dispatch/destroy` | `sms.campaigns` |
| View timetable substitutions | `timetable.substitutions.index` | `timetable.view` |
| Record/assign/remove timetable substitutions | `timetable.substitutions.store/assign/destroy` | `timetable.substitutions` |
| Create exam | `exams.create`, `exams.store` | `exams.create` |
| Enter marks | `exams.marks.store` | `exams.marks` |
| Approve/publish/lock | `exams.approve/publish/lock` | matching `exams.*` |
| View exam invigilation roster | `exams.invigilation.index` | `exams.view` |
| Assign/remove invigilators | `exams.invigilation.store/destroy` | `exams.invigilation` |
| Item analysis | `exams.analysis` | `exams.item_analysis` |
| Promotion decisions | `promotion.decide` | `promotion.approve` |
| Certificates | `certificates.*` | `certificates.view/issue` |
| LMS create/edit courses and submit for publication | `lms.courses.create/update`, `lms.courses.submit` | `lms.courses.create` + course-manager check (creator, instructor or `lms.manage`) |
| Approve/reject/unpublish LMS course | `lms.courses.approve/reject/unpublish` | `lms.courses.publish` (pass 57; rejection requires a note; unpublish archives while keeping enrolments) |
| Delete LMS course | `lms.courses.destroy` | lms.manage (refused when students are enrolled; removes course files) |
| Enrol student (staff) | `lms.courses.enroll-student` | `lms.enroll` |
| Browse/search physical library catalogue | `library.catalogue.index` | `lms.view` |
| Manage physical library titles/copies, labels and copy status | `library.catalogue.manage`, `library.titles.store/destroy`, `library.copies.store/destroy/label/status`, `library.labels.pdf` | `library.catalogue.manage` |
| Physical library circulation and renewals | `library.circulation.index/issue`, `library.loans.return`, `library.loans.renew` | `library.loans.manage` |
| Create/generate invoices | `finance.invoices.*`, `POST /finance/invoices/bulk` (`finance.invoices.bulk`, pass 66 bulk due-date update for 1-200 distinct same-school `unpaid`/`partial` invoices; atomic rejection of paid/cancelled rows, audit `finance.invoices_bulk_due_date_updated`, balances/statuses untouched) | `finance.manage` |
| Manage fee types / fee structures | `finance.fee-types.*`, `finance.fee-structures.*` (`index/store/update/destroy`) | finance.manage (delete blocked by structures/invoices; pass 59 adds extended categories and effective dates) |
| Manage fee exemptions | `finance.exemptions.index/store/toggle/destroy` (`GET/POST /finance/fee-exemptions`, toggle, delete) | finance.manage (pass 59; tenant-scoped, audited, never rewrites existing invoices) |
| View finance reports | `finance.reports` (`GET /finance/reports`) | finance.reports (pass 59 exclusive revenue streams, refunds, discounts/scholarships, transactions, receipts, opt-in revenue shares; revenue-share configuration via `finance.configure` on `/finance/settings`) |
| Verify/reject payments | `finance.payments.verify/reject` | `finance.verify` |
| Release rejected payment transaction reference | `finance.payments.release-reference` | `finance.verify` |
| Request refunds / record scholarships | `finance.refunds.store`, `finance.scholarships.store/toggle/destroy` | `finance.manage` |
| Approve/reject refunds | `finance.refunds.approve/reject` | `finance.refund` |
| View explicit finance adjustment ledger | `finance.adjustments.index` | `finance.view` |
| Record manual/refund/scholarship finance adjustment entry (no automatic payment/invoice mutation) | `finance.adjustments.store` | `finance.adjust` |
| Course discussions | `lms.discussions.index/store/reply` | `lms.view` + participant/manager rule |
| Moderate discussions | `lms.discussions.moderate` | `discussions.moderate` |
| View course certificate | `lms.course-certificates.show` | `lms.view` + owner/manager/instructor rule |
| Train regression | `analytics.train` | `analytics.predict` |
| Manage indicators | `indicators.index/store/update/destroy` | `analytics.view` (list) / `indicators.manage` (mutations) |
| Export reports | `reports.export` | `reports.export` |
| View custom reports / dry-run preview | `reports.custom.index`, `reports.custom.preview` | `reports.view` |
| Create/edit/delete custom reports, generate manual snapshot | `reports.custom.store/update/destroy/snapshot` | `reports.custom` |
| Download custom report CSV / local snapshot | `reports.custom.export`, `reports.custom.snapshot.download` | `reports.export` |
| Configure scheduled report delivery (email/off-site) | `reports.custom.store/update` delivery fields | route access + `reports.export` (pass 50) |
| Edit own profile | `profile.update` | any authenticated user |
| Manage users | `users.*` | `users.view` / `users.manage` |
| Create/edit/delete roles | `roles.store`, `roles.permissions`, `roles.destroy` | `roles.manage` |
| Settings/integrations | `settings.*` | `settings.manage`, `sms.configure`, `integrations.manage` |
| Bulk SMS campaign switch/limits | `settings.school.update` (`sms_campaigns_enabled`, `sms_campaign_max_recipients`, `sms_campaign_daily_limit`) | `settings.manage` |
| Send test SMS | `settings.sms.test` (`POST /settings/sms-test`) | sms.configure (active school's resolved live or sandbox provider; records `sms_logs` + audit; honest `accepted`/`sandbox_accepted`/`pending_configuration`/`failed`) |
| Bulk SMS campaigns | `sms.campaigns.*` (frontend only; no `/api/v1` campaign endpoint) | `sms.view` list/detail; `sms.campaigns` mutations (draft/schedule/send/early dispatch/cancel); per-school switch and limits enforced via `settings.manage`; sandbox dispatch records `sandbox_accepted`, `delivered` only via signed callback; `sms:dispatch-scheduled` queues due campaigns every minute |
| Email template / test email | `settings.email.update`, `settings.email.test` | `settings.manage` |
| Backups list/download | `platform.backups.index/download` | platform access + `backups.manage` |
| Platform settings | `platform.settings.index/update` | platform access (`platform.schools.view`) + `platform.settings.manage` |
| Queue health / failed-job retry or forget | `platform.queue.index`, `platform.queue.retry/forget` | platform access + `platform.queue.manage` (`super_admin` via wildcard and `multi_school_admin` via `platform.*` only; school roles 403); retry/forget use POST with CSRF and `data-confirm`; read-only `queue:health` scheduled check needs no route or permission |
| Finance payment instructions | `finance.settings.index/update` | `finance.configure` |
| Message oversight list / read-only thread view | `messages.oversight`, `messages.show` | `messages.oversight` list/read non-participant threads (read-only, audited `message.thread_oversight_viewed`; replies require participation) |
| Parent monitoring portal (linked-child views) | `portal.parent.index/show/results/report-card/attendance/timetable/assignments/learning/resources/payments/announcements/teachers/notifications/invoices.*` | Authenticated guardian account linked to the child (403 unrelated, 404 cross-school/unknown or invalid report-card periods; audited `portal.parent.child_accessed`); no staff permission required; parents keep `messages.use`/`certificates.view` so e-library downloads are hidden |
| Compose/reply internal messages | `messages.create/store/reply` | `messages.use` + `MessageRecipientService` relationship allow-list (pass 57); active same-school recipients only |
| Audit log | `audit.index` | `audit.view` |
| Audit log CSV export | `audit.export` | `audit.export` (same filters and tenant scoping as the audit screen; platform administrators export all schools; audited `audit.exported`) |

Heavy endpoints carry per-user rate limiters in addition to permissions: student export 10/min
and audit CSV export 10/min (`exports`), analytics/index+train+comparison+monitoring 20/min
(`analytics`), and reports/attendance reports/finance reports/platform reports (including
platform comparison/predictions/monitoring) 30/min (`reports`). Exceeding them returns 429.

Portal routes do not use staff permissions: student routes require an authenticated user
linked to a `students` record (and `lms.view` for the student group); parent routes require a
`guardians` record and a verified link to the child. Both add explicit ownership checks.
Portal invoice pages and their payment/online-initiation routes (`portal.student.invoices.*`,
`portal.parent.invoices.*`) are limited to the owning student or linked child/invoice;
`PortalOnlinePaymentRequest` validates `amount` ≤ balance and `payer_phone?`, and initiation
creates only a pending payment through `PaymentService::initiateOnlinePayment()`. Pass 59
additionally enforces invoice school matching on portal/API invoice actions, while paid LMS
access remains gated on verified payments, active student/school, published grade-eligible
course and active enrolment; compulsory school-provided materials remain accessible to
authorised students without LMS payment.

Pass 58 expands parent portal routes (authenticated guardian + `guardians` record linked to
the child through `student_guardians`) to child profiles, validated-period report-card PDFs,
attendance history, timetables, assignments, LMS learning engagement, resource/library
summaries and loans, payment obligations/history, announcements, teacher/school contacts and
guardian SMS notification history. Every child route returns 403 for unrelated students, 404
for cross-school/unknown students or invalid report-card periods, and audits
`portal.parent.child_accessed`. Parent accounts remain separate from student accounts and
retain only `messages.use`/`certificates.view` (no `lms.view`), so direct e-library downloads
are hidden. Staff-side message compose (`GET /messages/create?to={id}`) prefills only
recipient IDs present in `MessageRecipientService::allowedRecipients()`.

Pass 60 adds student monitoring (`analytics.students.index/show`, existing `analytics.view`)
and attendance report/export surfaces (`attendance.reports` / `attendance.reports.export`
route access, while the report page keeps `attendance.reports`); `/platform/reports`
cross-school attendance comparison remains under `platform.schools.view`. Student monitoring
list/show enforce tenant and explicit school checks with 404 for unknown/cross-school
students or academic years; attendance report exports accept `format=csv|pdf` and return 404
for unknown formats. No permission or role was added for pass 60. Pass 61 similarly adds no
permission or role: school comparative analysis uses `analytics.view` on
`/analytics/comparison`; platform comparison and multi-school predictions use
`platform.reports.view` on `/platform/reports/comparison` and `/platform/reports/predictions`
with 403 for school-scoped admins (platform route group), while cross-school academic
structure IDs return 404 from the school comparison service. Pass 62 also adds no permission
or role: the educational M&E dashboard uses `analytics.view` on `/analytics/monitoring`,
definitions index uses `analytics.view` on `/indicators/definitions`, definitions
create/update/delete/restore use `indicators.manage` with tenant-scoped cross-school 404s and
audits `indicator_definition.created/updated/deleted/restored`, and the platform M&E overview
uses `platform.reports.view` on `/platform/reports/monitoring` with 403 for school-scoped
admins. Pass 63 likewise adds no permission or role: web `POST /attendance/sync`
(`attendance.sync`) and API `POST /api/v1/attendance/sync` (`api.v1.attendance.sync`) both
use `attendance.mark`, enforce teacher section/subject assignment unless the user holds
`attendance.approve`/`attendance.lock`/`school.settings.manage` (or a wildcard/privileged
school role), require tenant context (403 unauthorised/tenant-less, 401 unauthenticated), and
return 409 conflicts (`session_locked`, `session_changed`, `roster_changed`,
`idempotency_conflict`) or 422 validation errors without changing permissions. Pass 64
likewise adds no permission, role, grant or route: mobile-first table stacking/labels and
scroll regions are front-end progressive enhancement only (existing `app.js`/`app.css` and
three Blade views), with no access-control or schema change and no seeder re-run required.
Pass 65 (empty-state illustrations and onboarding checklist, F-48) likewise adds no
permission, role, grant or route: `<x-empty-state>` is presentation-only and
`SchoolOnboardingService::checklist()` filters its seven setup steps using the existing
`academic.manage`, `teachers.manage`, `students.create`, `finance.manage` and
`timetable.manage` permissions (hiding the card when no permitted step remains), with no
schema change and no seeder re-run required. Pass 66 (bulk actions for marks, attendance and
invoices, F-49) likewise adds no permission, role, grant or route-catalogue change: `POST
/finance/invoices/bulk` (`finance.invoices.bulk`) reuses `finance.manage`, exam mark bulk
controls are exposed only on editable marks for users with `exams.marks`, and attendance bulk
controls only on unlocked registers under `attendance.mark`; no schema change and no seeder
re-run required.

### REST/JSON API v1 (`/api/v1`)

The API reuses the same permission slugs and school-level RBAC — a Sanctum bearer token
never grants more than the user's roles. Token routes (`login`, `logout`, `logout-all`,
`tokens`) require only authentication; `/health` is public. Resource routes use the same
`can:<permission>` middleware as the table above:

| API area | Permission |
| --- | --- |
| `GET /api/v1/openapi.json` | Public, no authentication, tenant context or permission (`throttle:api`); serves the OpenAPI 3.1 contract |
| `GET /api/v1/school` | Any authenticated tenant user with a resolved school (no `school.view` permission exists) |
| `/api/v1/academic/*` | `academic.view` |
| `/api/v1/students`, `/students/{student}` | `students.view`; `/students/{student}/results` also `results.view` |
| `/api/v1/teachers`, `/api/v1/staff` | `teachers.view`, `staff.view` |
| `/api/v1/attendance/*` | `attendance.view` for session/student reads; `POST /api/v1/attendance/sync` uses `attendance.mark` (pass 63; assignment/privileged capability checks, idempotent replay/409 conflicts/422 validation) |
| `/api/v1/exams`, `/exams/{exam}` | `exams.view` (teachers limited to taught sections unless holding approve/lock/publish) |
| `/api/v1/lms/courses`, `/courses/{course}` | `lms.view` (draft visibility requires `lms.manage`/`lms.courses.publish`/ownership/instructor) |
| `/api/v1/finance/invoices*`, `/finance/payments` | `finance.view` |
| `POST /api/v1/finance/invoices/{invoice}/payments` | `finance.manage` (records pending payment only) |
| `POST /api/v1/finance/payments/{payment}/verify`, `/reject`, `/release-reference` | `finance.verify` |
| `/api/v1/sms/outbox*`, `/sms/logs` | `sms.view` |
| `GET /api/v1/analytics/overview` | `analytics.view` |
| `/api/v1/library/titles`, `/titles/{title}` | `lms.view` (read-only; school-scoped, optional `q`/`category`/`available_only`) |
| `/api/v1/library/loans`, `/loans/{loan}` | `library.loans.manage` (read-only; school-scoped, computed overdue/fine/renew fields) |
| `/api/v1/portal/student/*`, `/api/v1/portal/parent/*` | Authentication + ownership checks only (no staff permission required; school context mandatory; includes pass 37 student/linked-child library-loan listings) |

API rate limits: `api` 60 requests/minute per user/IP on all API routes; login additionally
uses `api-auth` 5 attempts/minute per `login|ip`, and 2FA verification failures are throttled
at 5 attempts/60 s per user+IP (`api-two-factor:`; the web challenge uses `two-factor:`;
profile recovery-code regeneration uses `two-factor-regenerate:`).
Platform administrators have no implicit
school context on the API and must send `X-School-Id`; school-linked users resolve their
own school. Callback routes (`/sms/callback/{provider}`, `/payments/callback/{provider}`)
are unauthenticated by design and rely on the signed integration secret (`webhook_secret`).
The CSP report route (`POST /security/csp-report`) is likewise unauthenticated by design
(browser-reported violations) and relies on throttling, payload validation and log-only
handling rather than a permission.
Pass 54 adds no permission or role changes; its public OpenAPI contract endpoint requires no
permission. Pass 55 adds no permission or role changes either; the browser SDK and PWA
static shell are static assets, the service worker never caches API or authenticated HTML,
and the SDK sends bearer/`X-School-Id` headers under the same API auth rules. Pass 63 adds
`POST /api/v1/attendance/sync` (`api.v1.attendance.sync`, `attendance.mark`) with no
permission/role change; the browser SDK now covers 55 operations. Pass 64 adds no permission,
role or API/web route change either: it updates existing front-end assets and views only
(mobile-first table enhancement); the SDK remains at 55 operations and no seeder re-run is
required. Pass 65 also adds no permission, role, grant or route change: empty-state
illustrations are presentation-only and the onboarding checklist is filtered by existing
school permissions with no API effect; the SDK remains at 55 operations and no seeder re-run
is required. See `API_DOCUMENTATION.md` §8-9.

Pass 66 adds no permission, role or API change and one web route `POST /finance/invoices/bulk`
under existing `finance.manage`; the browser SDK remains at 55 operations and no seeder re-run
is required. Pass 80 adds no permission, role, grant, API or route change either: student
Excel/XLSX import/template support extends existing `students.import`-guarded web routes and
the `student_csv` upload profile only; the browser SDK remains at 55 operations and no seeder
re-run is required. Pass 81 adds no permission, role, grant or API change either: the 11
dedicated guardian web routes reuse existing `guardians.view`/`guardians.manage` permissions,
the browser SDK remains at 55 operations and no seeder re-run is required (91 permissions / 17
roles unchanged).

## 5. Adding or changing access

1. Add the permission slug to `AccessControlSeeder::PERMISSIONS`.
2. Add it to the `ROLES` pattern list for the roles that should have it (or rely on `*`).
3. Run `php artisan db:seed --class=AccessControlSeeder` (idempotent `updateOrCreate`).
4. Protect routes with `->middleware('can:<slug>')` and guard UI with `@can('<slug>')`.
5. Cover the change with a feature test (see `AccessControlTest`).
