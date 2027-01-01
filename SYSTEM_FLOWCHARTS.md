# IEMS — System Flowcharts

All flows below describe the implemented behaviour. Failure branches are shown where the
application intentionally refuses or defers an action.

## 1. Sign-in and tenant resolution

```mermaid
flowchart TD
    A[Login form: username or email + password] --> B{Credentials valid?}
    B -- no --> C[Return error, keep form]
    B -- yes --> D{User active and school active?}
    D -- no --> E[Reject: suspended user/school]
    D -- yes --> H{Two-factor enabled?}
    H -- yes --> H1[Logout, store pending user in session, audit challenge issued]
    H1 --> H2[GET/POST /two-factor/challenge: TOTP or recovery code]
    H2 -- invalid/throttled --> H3[Reject with error, audit failure]
    H3 --> H2
    H2 -- valid --> H4[Login with remember flag, clear pending, audit auth.login + two_factor_passed]
    H4 --> F
    H -- no --> F{must_change_password?}
    F -- yes --> G[Force profile password change]
    F -- no --> P2{Privileged role without confirmed 2FA?}
    P2 -- yes --> P3[EnsureTwoFactorEnrollment redirects to /profile/two-factor]
    P2 -- no --> H8{Platform admin?}
    H8 -- yes --> I{active_school_id in session?}
    I -- yes --> J[TenantScope = selected school]
    I -- no --> K[Platform-wide context]
    H8 -- no --> L[TenantScope = user.school_id or first role school]
    L --> M{School resolved?}
    M -- no --> N{Student or parent role?}
    N -- yes --> O[Portal context without school]
    N -- no --> P[403: account not linked to a school]
    J --> Q[Dashboard by role]
    K --> Q
    O --> Q
    G --> P2
```

## 2. School registration and provisioning

```mermaid
flowchart TD
    A[Platform admin opens Schools > Register] --> B[Submit school profile + admin details]
    B --> C{Valid unique code/slug?}
    C -- no --> D[Validation error]
    C -- yes --> E[Begin DB transaction]
    E --> F[Create school with default settings]
    F --> G[Create first school_admin user + temporary password]
    G --> H[Attach school-scoped role]
    H --> I[Seed default grading scale + rules]
    I --> J[Create absence SMS template]
    J --> K[Write school.registered audit row]
    K --> L[Commit]
    L --> M[Show temporary password once to platform admin]
    M --> N[Administrator signs in and must change password]
```

## 3. Admission, guardians and portal accounts

```mermaid
flowchart TD
    A[Registrar submits admission form] --> B[Validate demographics + guardian phone]
    B --> C{Name + DOB matches existing student?}
    C -- yes, not confirmed --> D[Show duplicates, ask for confirm_duplicate]
    C -- no/confirmed --> E[Generate permanent student number]
    E --> F[Create student]
    F --> G[Create active enrolment for year/grade/section]
    G --> H[Create or reuse guardian by phone]
    H --> I{Guardian phone verified?}
    I -- yes --> J[Set phone_verified_at]
    I -- no --> K[Leave unverified - no automatic SMS]
    J --> L[Attach guardian with relationship/primary flags]
    K --> L
    L --> M[Audit student.admitted]
    M --> N{Create portal account?}
    N -- student --> O[Username = student number, must_change_password]
    N -- guardian --> P[Username from email/phone, must_change_password]
```

## 4. Attendance and absence SMS

```mermaid
flowchart TD
    A[Teacher opens Mark Attendance] --> B[Select section/subject/date]
    B --> C{Teacher assigned?}
    C -- no --> D[403 unless assigned or privileged capability (attendance.approve/lock/school.settings.manage)]
    C -- yes --> E[Submit student statuses]
    E --> F{Existing session identical?}
    F -- locked --> G[423: register locked]
    F -- yes --> H[Update existing records]
    F -- no --> I[Create session + records]
    H --> J[AttendanceAlertService.queueForSession]
    I --> J
    J --> K[Load school SMS template or default]
    K --> L[For each absent student]
    L --> M{Active student + verified guardian phone?}
    M -- no --> N[skipped++]
    M -- yes --> O[firstOrCreate outbox row by idempotency key]
    O --> P{Newly created?}
    P -- no --> Q[No duplicate, no dispatch]
    P -- yes --> R[queued++, dispatch SendSmsJob]
    R --> S[Audit attendance.submitted + flash counts]
    N --> S
    Q --> S
```

### 4.1 SMS job execution

```mermaid
flowchart TD
    A[SendSmsJob handles outbox id] --> B{Already delivered/accepted/cancelled?}
    B -- yes --> C[Return]
    B -- no --> D[status=processing, attempts++]
    D --> E{SmsManager resolves live provider?}
    E -- no --> F[status=pending_configuration + reason + sms_log 'none']
    E -- yes --> G[provider.send(phone, body)]
    G --> H{Result accepted?}
    H -- yes --> I[status=accepted + provider message id + submitted_at]
    H -- no --> J{attempts < max_attempts?}
    J -- yes --> K[status=queued, backoff, re-dispatch]
    J -- no --> L[status=failed + last_error + sms_log]
```

### 4.2 Bulk SMS campaign dispatch

```mermaid
flowchart TD
    A[Compose campaign: audience + filters + message] --> B[Preview recipients + SMS segments]
    B --> C{Save draft, schedule or send now?}
    C -- draft --> D[SmsCampaign status=draft]
    D --> E[Later dispatch]
    C -- schedule --> S[SmsCampaign status=scheduled + scheduled_at; audit sms.campaign_scheduled]
    S --> T{Dispatched early, cancelled or due?}
    T -- cancel --> U[Delete scheduled campaign; audit sms.campaign_deleted]
    T -- early dispatch --> F
    T -- due --> V[sms:dispatch-scheduled every minute]
    V --> W{School switch/limits block?}
    W -- disabled or daily limit --> X[Defer: stays scheduled, retried next run]
    W -- permanent limit/no recipients --> Y[Failed + audited failure_reason]
    W -- allowed --> F
    C -- send --> F[Check school limits, resolve tenant-scoped audience, dedupe phones]
    E --> F
    F --> G[Create SmsCampaign queued + per-recipient outbox rows sms.campaign]
    G --> H[Dispatch SendSmsCampaignJob]
    H --> I[Rows processing, attempts++, sendBulk chunks of 50]
    I --> J{Provider resolved?}
    J -- no --> K[Rows pending_configuration, provider none, sms_log none]
    J -- yes sandbox --> L[Rows sandbox_accepted + SBX message id]
    J -- yes live --> M[Rows accepted/failed from provider results]
    K --> N{At least one accepted or sandbox_accepted?}
    L --> N
    M --> N
    N -- yes --> O[Campaign dispatched; delivered only via signed callback]
    N -- no --> P[Campaign failed + failure_reason + warning flash]
```

## 5. Examination lifecycle

```mermaid
flowchart TD
    A[Exam created draft] --> B[Enter marks for roster]
    B --> C{All active students marked or absent?}
    C -- no --> D[Refuse submission: list missing]
    C -- yes --> E[Submit -> status submitted + result_approvals]
    E --> F{Examiner approves?}
    F -- reject/return --> B
    F -- approve --> G[status approved]
    G --> H[Publish -> published_at set]
    H --> I[Students/parents can view results]
    I --> J[Lock -> marks immutable]
    J --> K[Item analysis available]
```

## 6. Promotion decision

```mermaid
flowchart TD
    A[Open Promotion for a year] --> B[Compute average + attendance rate per student]
    B --> C{Published results exist?}
    C -- no --> D[Proposed: pending]
    C -- yes --> E{Average >= min and attendance >= min?}
    E -- no --> F[Proposed: repeat]
    E -- yes --> G{Final grade?}
    G -- yes --> H[Proposed: graduate]
    G -- no --> I[Proposed: promote]
    D --> J[Administrator records decision]
    F --> J
    H --> J
    I --> J
    J --> K{Apply now?}
    K -- no --> L[Store decision + criteria snapshot only]
    K -- yes --> M{Target year differs and exists?}
    M -- no --> N[Refuse with error]
    M -- yes --> O{Graduate?}
    O -- yes --> P[Student graduated, enrolment completed]
    O -- no --> Q[Old enrolment completed + new enrolment in next grade/year]
```

## 7. Paid LMS access gate

```mermaid
flowchart TD
    A[Student clicks Enrol] --> B{Course free?}
    B -- yes --> C[Create enrolment]
    B -- no --> D{School fee required for paid courses?}
    D -- no --> C
    D -- yes --> E{Paid LMS invoice exists with status paid?}
    E -- yes --> C
    E -- no --> F[Create or reuse LMS invoice: 500 ETB default]
    F --> G[Redirect to portal invoice page]
    G --> G2{Online gateway configured?}
    G2 -- "yes (live/sandbox)" --> G3[Initiate online payment: pending only, no auto-verify]
    G2 -- no --> H[Show unconfigured reason + manual reference form]
    H --> H2[Student/guardian submits payment reference]
    G3 --> I[Payment status pending]
    H2 --> I
    I --> J{Finance officer verifies?}
    J -- reject --> K[Payment rejected, invoice unchanged]
    J -- verify --> L[Receipt + Invoice::recalculate from verified only]
    L --> M{Invoice fully paid?}
    M -- yes --> N[Student can enrol in paid courses]
    M -- no --> O[Balance remains; access locked]
```

## 8. Finance invoice and payment lifecycle

```mermaid
flowchart TD
    A[Fee structure defined] --> B[Generate invoices for active enrolments]
    B --> C[Invoice unpaid]
    C --> D[Payment recorded manually or via portal]
    D --> E[Payment pending]
    E --> F{Finance decision}
    F -- reject --> G[Payment rejected + reason]
    G -.-> G2[Verifier may release provider transaction ID, keeping rejection]
    F -- verify --> H[Receipt number assigned + verified_at]
    H --> I[Invoice recalculated]
    I --> J{balance = 0?}
    J -- yes --> K[Invoice paid]
    J -- no --> L[Invoice partial]
```

## 9. Regression training (M&E)

```mermaid
flowchart TD
    A[Analytics > Train model] --> B[Build dataset from live records]
    B --> C{Students with attendance + published marks >= 8?}
    C -- no --> D[Refuse with exact shortfall]
    C -- yes --> E[Shuffle and split 75/25]
    E --> F[Fit OLS via normal equations]
    F --> G{Matrix singular?}
    G -- yes --> H[Refuse: reduce redundant features / vary data]
    G -- no --> I[Compute R2, MAE, RMSE]
    I --> J[Persist model + predictions train/test]
    J --> K[Display labelled screening signal]
```

## 10. Certificate issuance and public verification

```mermaid
flowchart TD
    A[Staff opens Certificates] --> B[Issue for student/year/type]
    B --> C[Generate unique verification number]
    C --> D[Store certificate]
    D --> E[Public visitor opens /verify/NUMBER]
    E --> F{Number found?}
    F -- yes --> G[Show student, school, type, issued date + disclaimer]
    F -- no --> H[Show not found message]
```

## 11. Staff attendance lock, leave and correction workflow

```mermaid
flowchart TD
    A[HR/staff manager marks daily attendance] --> B{Register date locked?}
    B -- yes --> C[423: direct save blocked]
    B -- no --> D[Create/update staff_attendance rows]
    D --> E{Lock register? staff.attendance.lock}
    E -- empty or already locked --> F[422 refused]
    E -- marked date --> G[Create staff_attendance_lock + audit]
    G --> H[Register read-only]
    H --> I{Correction needed?}
    I -- yes --> J{staff.attendance.correct}
    J -- yes --> K[Request correction on locked date: must change status/remarks, no duplicate pending]
    K --> L{Approver decision staff.attendance.approve}
    L -- approve --> M[Apply new status/remarks in transaction + audit]
    L -- reject --> N[Keep record unchanged + audit]
    I -- "leave approved" --> O[Auto-mark on_leave for range]
    O --> P{Date locked?}
    P -- yes --> Q[Skip locked date + report skipped count]
    P -- no --> D
```

## 12. Physical library catalogue, labels and lending (F-30, pass 15; expanded passes 36-38)

```mermaid
flowchart TD
    A[Librarian adds title + copies] --> A1[Configure loan_days, max_renews, fine_per_day, replacement_fee, accrue_fines_daily]
    A1 --> B{Barcode supplied?}
    B -- yes --> C[Uppercase normalize, validate + unique per school]
    B -- no --> D[Generate LIB-SCHOOLCODE-00001]
    C --> E[Copy available + audit library.copy_added]
    D --> E
    E --> F[Print Code 128B barcode + QR IEMS:CP:id label]
    E --> F2[GET /library/labels: DomPDF A4 Code 128B + QR sheet for all copies or title_id]
    F --> G{Scan/paste barcode or QR at circulation}
    G --> H[Resolve copy + verify active same-school student]
    H --> I{Copy available and no active loan for same title?}
    I -- no --> J[Reject with honest error]
    I -- yes --> K[Lock copy transactionally, create borrowed loan + audit]
    K --> L[Student views own active loans/due dates]
    K --> R{POST /library/loans/{loan}/renew}
    R -- "active, not overdue, renewal_count < max_renews" --> R2[Extend due_date by loan_days; increment renewal_count; set last_renewed_at; audit library.loan_renewed]
    R -- "returned/lost/overdue or limit reached" --> R3[Reject with validation error]
    K --> S{POST /library/copies/{copy}/status}
    S -- on_loan --> S1[Reject direct on_loan]
    S -- "damaged or withdrawn on on-loan copy" --> S2[Require return first]
    S -- "lost on on-loan copy" --> S3[Close loan status=lost, lost_at/lost_by; sync one library_fine invoice for overdue days + replacement_fee; audits library.loan_marked_lost/library.fine_invoiced]
    S -- "available/lost/damaged/withdrawn" --> S4[Update copy status + audit library.copy_status_changed]
    S3 --> S5[Lost copy may be restored to available when no active loan exists]
    K --> M{Returned by due date?}
    M -- no --> N[Show overdue days + fine preview]
    N --> N2[library:accrue-fines daily 02:00 for accrue_fines_daily titles]
    N2 --> N3[Update same unpaid/partial invoice if daysOverdue > accrued_fine_days; audit library.fine_accrued; never verify payment]
    N3 --> O[Return: restore available, sync fine_per_day * days_late (no replacement), update accrued_fine_days, audit]
    M -- yes --> P[Return: restore available, no invoice + audit]
    O --> Q[Fine remains unpaid/partial until finance officer verifies a payment]
```

Pass 36 implements the manual copy status lifecycle (`available|lost|damaged|withdrawn`;
`on_loan` is circulation-managed; marking an on-loan copy lost closes the loan as `lost`
and invoices overdue days, with no replacement fee; lost copies can be restored to
`available` when no active loan exists), loan renewals up to the title's `max_renews`
(default 2, validated 0-10; active non-overdue loans only, extending `due_date` from the
current due date by `loan_days`) and DomPDF label sheets (`GET /library/labels`). Pass 37
exposes the same data read-only through `GET /api/v1/library/titles`, `/titles/{title}`,
`/loans`, `/loans/{loan}` and the student/linked-child portal loan endpoints. Pass 38 adds
per-title `replacement_fee` (charged when an on-loan copy is marked lost) and
`accrue_fines_daily` with `library:accrue-fines` (scheduled 02:00); overdue fines reuse one
unpaid/partial `library_fine` invoice per loan and remain pending manual finance
verification.

## 13. Two-factor authentication and API login (F-34)

```mermaid
flowchart TD
    A[Profile /profile/two-factor] --> B[POST setup with current password]
    B --> C[Generate secret; show QR SVG + manual key/URI]
    C --> D[POST confirm with 6-digit TOTP]
    D -- invalid --> E[422 + audit auth.two_factor_confirm_failed]
    E --> D
    D -- valid --> F[Enable 2FA + flash 8 recovery codes once + audit]
    F --> G{User privileged?}
    G -- yes --> H[Disable blocked; admin reset only]
    G -- no --> I[DELETE /profile/two-factor with current password]
    I --> I1[Disable 2FA + revoke all API tokens, keep browser sessions + audit]
    F --> R1[POST /profile/two-factor/recovery-codes: current_password + TOTP or remaining recovery code]
    R1 -- wrong password --> R2[422 current_password; no change]
    R1 -- valid password, already at 5 failures in 60s --> R5[422 Too many authentication attempts; no audit or limiter hit]
    R1 -- valid password, invalid/replayed/consumed code --> R3[422 code + audit auth.two_factor_recovery_codes_regenerate_failed + hit 5/60s per user+IP limiter]
    R1 -- valid --> R4[Replace 8 recovery codes; old codes fail; TOTP secret unchanged; flash new codes once; audit regenerated; clear throttle]

    J[Admin with users.manage] --> K[POST /users/user/reset-two-factor]
    K -- self or cross-school or non-platform admin targeting platform admin --> L[Refuse: error/403/404]
    K -- valid target --> M[Disable 2FA + revoke target sessions, remember token and API tokens + audit user.two_factor_reset with counts]

    N[POST /api/v1/auth/login: login + password + two_factor_code?] --> O{Privileged without 2FA?}
    O -- yes --> P[403: enrol via web first]
    O -- no --> Q{2FA enabled?}
    Q -- no --> R[Issue Sanctum token with api ability and explicit expires_at; audit auth.api_login]
    Q -- yes --> S{Code valid and not throttled?}
    S -- no --> T[422 two_factor_code + audit api_two_factor_failed + throttle]
    S -- yes --> U[Consume recovery code or advance timestep + audit two_factor_passed + issue token with api ability and explicit expires_at]
```

## 14. Audit CSV export and retention pruning (F-36, pass 17; capped/cursor pass 30)

```mermaid
flowchart TD
    A[GET /audit/export with filters plus optional limit and after_id] --> B{User has audit.export and within exports 10/min?}
    B -- no --> C[403 or 429]
    B -- yes --> D[Scope query: tenant school, or all schools for platform administrators]
    D --> D1{limit within 1..audit.export_max_rows and after_id valid integer >= 0?}
    D1 -- no --> D2[Validation error; nothing exported]
    D1 -- yes --> E[Capture max id snapshot bound and apply after_id lower bound]
    E --> F[Order by id; determine row limit and whether more rows remain]
    F --> G[Audit audit.exported with filters, limit, after_id, truncated and next_after_id]
    G --> H[Set X-IEMS-Export-Limit, -Truncated and optional -Next-After-Id headers]
    H --> I[Stream UTF-8 CSV header and at most limit rows in id order]
    I --> J{Text cell starts with = + - @ tab or CR?}
    J -- yes --> K[Prefix cell with apostrophe]
    J -- no --> L[Write cell via fputcsv]
    K --> L
    L --> M[Close response stream]

    N[Scheduled audit:prune daily 02:15] --> O{Window below 1 day or below minimum 30 without --force?}
    O -- yes --> P[Fail without deleting]
    O -- no --> Q[Compute cutoff startOfDay and count older rows]
    Q --> R{--dry-run?}
    R -- yes --> S[Report count and exit]
    R -- no --> T[Delete older rows in 1,000-row chunks]
    T --> U[Audit system.audit_pruned with cutoff, retention_days and deleted count]
```

## 15. File upload validation and scanning (F-38, pass 18; archive entry scanning pass 31)

```mermaid
flowchart TD
    A[Upload form: student photo, school logo, library material, lesson file, assignment attachment/submission or CSV] --> B[Resolve named profile from config/uploads.php]
    B --> C{Extension allowed, size within max and filename safe?}
    C -- no --> D[422 validation error; nothing stored]
    C -- yes --> E{Content signature matches extension?}
    E -- no --> D
    E -- yes --> F[Built-in scan in chunks: EICAR signature or server script tags]
    F -- found --> G[Reject + audit security.upload_blocked]
    F -- clean --> F2{ZIP magic header?}
    F2 -- no --> H{UPLOAD_SCANNER_COMMAND configured?}
    F2 -- yes --> F3[Open archive fail-closed; check entry count and size limits; reject encrypted, nested, unsafe-path or blocked-extension entries; stream and scan decompressed entries for EICAR/script tags]
    F3 -- rejected --> G
    F3 -- clean --> H
    H -- no --> J[Store under UUID filename with verified extension on profile disk]
    H -- yes --> I[Run external scanner with timeout]
    I -- non-zero exit, timeout or error --> G
    I -- exit 0 --> J
    J --> K[Save canonical MIME and original name; delete replaced old file after store]
```

Limitation K-58 (narrowed in pass 31): no bundled antivirus engine and detection is
signature/heuristic-based; legacy Office formats share the OLE container signature and public
logos remain publicly served by design. Archive entries are decompressed and scanned with
entry-count/expansion limits, with encrypted entries and nested archives rejected. Configure
an external scanner for stronger detection.

## 16. Browser security headers and CSP (F-39, pass 19; `style-src 'self'` pass 22; report collection pass 32; report-only/proxy pass 34)

```mermaid
flowchart TD
    A[Incoming HTTP request: web, API v1, callback, CSP report or error] --> A1[TrustProxies applies TRUSTED_PROXIES from config/trustedproxy.php]
    A1 --> B[SecurityHeaders middleware generates per-request nonce]
    B --> C[Share nonce with views and @cspNonce directive]
    C --> D[Run downstream middleware, router and controller / exception handler]
    D --> E[Attach CSP policy or Content-Security-Policy-Report-Only when CSP_REPORT_ONLY is true, with nonce, report-uri /security/csp-report and report-to csp-endpoint; object-src none; frame-ancestors none; base-uri/form-action self]
    E --> F[Attach X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, COOP, X-Permitted-Cross-Domain-Policies and Reporting-Endpoints csp-endpoint]
    F --> G{Request HTTPS from direct TLS or configured trusted proxy?}
    G -- yes --> H[Add Strict-Transport-Security max-age 31536000 includeSubDomains]
    G -- no --> I[No HSTS header]
    H --> J[Blade renders data-confirm/data-auto-submit/data-print/data-mark-all/data-sidebar/data-refund/data-verify attributes and classes from public/assets/app.css; no inline style attributes/blocks]
    I --> J
    J --> K[External public/assets/app.js handles confirmations, auto-submit, print, mark-all, sidebar, refund form and verify redirect]
    L[Inline script blocks] --> M[Carry nonce matching request CSP header]
```

Limitations K-59: HSTS relies on `TRUSTED_PROXIES`/HTTPS forwarding being correctly
configured at the TLS terminator (untrusted forwarded headers are ignored); confirm/print/
auto-submit controls are JS-enhanced (`app.js`) while server-side authorization and forms
remain authoritative; CSP does not replace output escaping; the report collector is
unauthenticated but validated, throttled and log-only. Email and dompdf-only PDF templates
keep inline styles because they are not served as CSP-governed HTML.

## 17. Accessibility and keyboard navigation (F-46, passes 23–25)

```mermaid
flowchart TD
    A[Page renders HTML layout with locale lang, skip link and focusable main#main-content] --> B[Tab first: skip link becomes visible above the page]
    B --> C[Activate: focus moves to main; tab continues through content]
    C --> D[Navigation: sidebar/public nav labelled; active sidebar link has aria-current page; account/notification controls named]
    D --> E{Mobile viewport sidebar toggle?}
    E -- yes --> F[Toggle flips sidebar-open and aria-expanded via app.js; overlay is aria-hidden; open sidebar gets role=dialog/aria-modal and focus moves to first link]
    F --> G{Interaction while open?}
    G -- Tab/Shift+Tab --> H[Focus trapped inside sidebar: wrap last-to-first or first-to-last]
    G -- overlay click or toggle --> I[Close sidebar, reset aria-expanded=false and remove dialog attributes]
    G -- Escape --> J[Close sidebar, reset aria-expanded=false, remove dialog attributes and focus the toggle]
    E -- no --> K[Content controls: icons aria-hidden; tables have scoped th; icon-only buttons named; inputs labelled; GET filter controls and non-GET form controls have aria-labels]
    K --> L[Charts: canvas role=img with name and aria-describedby data table/details]
    L --> M[Flash success/warning role=status; errors/validation role=alert; aria-atomic=true]
    M --> N[CSS: skip link visible on focus, focus-visible outlines, prefers-reduced-motion reduction, pass 45 AA contrast palette for text/sidebar/badges/stat icons and form-control borders]
```

Limitations K-61: no full manual WCAG 2.1 AA contrast/colour-blind/screen-reader audit yet;
Bootstrap component states outside `app.css` are not covered by the contrast tests; PDFs
are not screen-reader audited. Automated coverage lives in `AccessibilityTest` (14 tests /
1500 assertions), including static and rendered programmatic-label checks for all GET filter
and non-GET form controls (quote/parenthesis-aware Blade tag scanner), pass 36 library
renew/status controls and pass 45 CSS relative-luminance contrast regression tests for
custom text/status/badge/icon colors (≥4.5:1) and form-control borders (≥3:1).

## 18. Query efficiency and streamed report exports (F-44 partial, pass 26)

```mermaid
flowchart TD
    A[Analytics risk or promotion review / bulk approval] --> B[Collect active enrolment student IDs]
    B --> C[ResultService averagesForStudents: one grouped SQL aggregate over published exam marks]
    B --> D[ResultService attendanceRatesForStudents: one grouped SQL aggregate over session attendance]
    C --> E[Map per-student averages to risk or eligibility rows]
    D --> E
    E --> F[Apply min-average and min-attendance rules; bulk approval preloads existing records and grade levels]
    G[Student register / student detail / student export] --> H[Eager-load guardians once; Student primaryGuardian reuses the loaded relation]
    I[Report CSV export: students, attendance, finance or results] --> J[lazy 500 or lazyByIdDesc 500 chunks with eager-loaded relations]
    J --> K[Stream rows to php://output without loading the full table]
```

Query-budget tests (`QueryEfficiencyTest`, 4 tests / 25 assertions) keep steady-state query
counts constant as students/enrolments grow for analytics risk, promotion review, student
register guardians and streamed student export; since pass 40 it requests `refresh=1` so the
analytics query count is measured on a live compute. Batch aggregates preserve year/term
filters and `TenantContext` exam/session scoping. Remaining scale work (real-volume `EXPLAIN`
and workload tuning, worker supervision and horizontal queue scaling) stays tracked under
F-41/F-43/F-44/F-45; pass 39 adds platform database queue health monitoring and failed-job
retry/forget controls, pass 40 adds per-school/per-year analytics dashboard aggregate caching
with freshness/refresh controls (`ANALYTICS_CACHE_TTL`, §31), pass 41 adds event-driven cache
invalidation for normal Eloquent writes, pass 42 caches the API analytics overview and
covers cache-store/invalidation failure paths in tests, pass 43 adds the scheduled read-only
`queue:health` check for stale pending/reserved and failed jobs, and pass 44 caches the
reports index summary with freshness/refresh while CSV exports remain live.

## 19. Query-path composite indexes (F-44 partial, pass 27)

```mermaid
flowchart TD
    A[Aggregate, report, list and audit filters] --> B[2026_12_19_184145_add_query_path_indexes: nine composite B-tree indexes]
    B --> C[student_enrollments, exams, exam_marks, attendance_records, invoices, payments, audit_logs]
    C --> D[QueryIndexCoverageTest asserts each index name and column order]
    D --> E[MariaDB: drop redundant single-column FK-leading indexes once composites exist]
    E --> F[Rollback: recreate supporting FK-leading index before dropping a composite, then re-apply cleanly]
```

The migration preserves all filters and tenant scoping from pass 26 while adding covering
composite indexes for enrolment status/year, result scope and exam status, per-student
marks/attendance lookups, invoice reporting/status, pending-payment age and audit action
history. Local MariaDB migrate, rollback and re-apply were verified; remaining scale work
(real-volume `EXPLAIN`/workload tuning, worker supervision and horizontal queue scaling)
stays F-41/F-44/F-45; pass 39 provides platform queue health monitoring and failed-job
retry/forget controls, pass 40 provides analytics dashboard aggregate caching with
`?refresh=1` recomputation and TTL 0 disabling, pass 41 adds event-driven invalidation for
normal Eloquent writes, pass 42 caches the API analytics overview and covers
cache-store/invalidation failure paths in tests, pass 43 adds the scheduled read-only
`queue:health` warning check and pass 44 caches the reports index summary with
freshness/refresh while CSV exports remain live (§30, §31).

## 20. Credential and session revocation (pass 28)

```mermaid
flowchart TD
    A[CredentialRevocationService::revokeAll(user, exceptSessionId?)] --> B[Database transaction]
    B --> C[Delete user's sessions rows, optionally keeping current session id]
    C --> D[Revoke all user Sanctum personal_access_tokens + count]
    D --> E[Rotate user remember_token with Str::random 60 + forceFill]
    E --> F[Return sessions and tokens revoked counts]

    G[Admin password reset / admin 2FA reset / suspend toggle / update to suspended] --> A
    G --> G1[Audit description includes revoked counts; self-suspend via update is 422]
    H[Profile password change] --> H1[Regenerate current session id]
    H1 --> A
    I[Disable own non-privileged 2FA] --> J[revokeTokens only: API tokens revoked, browser sessions kept]
    K[EnsurePasswordIsCurrent] --> K1[Allows logout while must_change_password is pending]
```

## 21. Two-factor recovery-code regeneration (pass 29)

```mermaid
flowchart TD
    A[POST /profile/two-factor/recovery-codes: current_password + code] --> B{Authenticated and 2FA enabled?}
    B -- no --> C[Redirect login or flash error: 2FA not enabled]
    B -- yes --> D{current_password correct?}
    D -- no --> E[422 current_password error; no audit]
    D -- yes --> F{Throttle two-factor-regenerate: user+IP below 5 failures?}
    F -- no --> G[422 Too many authentication attempts for 60s window; no audit]
    F -- yes --> H{code valid via TwoFactorService::verify?}
    H -- no --> I[Audit auth.two_factor_recovery_codes_regenerate_failed; hit limiter]
    H -- yes --> J[TwoFactorService::regenerateRecoveryCodes: new 8 codes, bcrypt hashes replace old, TOTP secret unchanged]
    J --> K[Clear throttle; flash success + recovery_codes once; audit auth.two_factor_recovery_codes_regenerated]
```

## 22. Audit CSV export cursor paging (pass 30)

```mermaid
flowchart TD
    A[GET /audit/export with filters, optional limit and after_id] --> B[maxRows = max 1, config audit.export_max_rows]
    B --> C[Validate limit nullable integer 1..maxRows and after_id nullable integer >= 0]
    C --> D[Scope query by tenant/platform and action/user/from/to/q filters]
    D --> E[maxId = query.max id before writing audit.exported; query id <= maxId]
    E --> F{after_id supplied?}
    F -- yes --> G[query id > after_id]
    F -- no --> H[No lower bound]
    G --> I[lastReturnedId = query orderBy id skip limit-1 value id]
    H --> I
    I --> J{lastReturnedId exists and a matching row has id > lastReturnedId?}
    J -- yes --> K[truncated=true; nextAfterId=lastReturnedId; send X-IEMS-Export-Next-After-Id]
    J -- no --> L[truncated=false; no next header]
    K --> M[Audit audit.exported with limit, after_id, truncated, next_after_id then stream limit rows]
    L --> M
```

## 23. ZIP/Office archive entry scanning (pass 31)

```mermaid
flowchart TD
    A[Raw chunked scan clean] --> B{First 4 bytes ZIP magic?}
    B -- no --> H[Continue to optional external scanner]
    B -- yes --> C[Open with ZipArchive; unreadable -> reject]
    C --> D{numFiles <= max_archive_entries default 1000?}
    D -- no --> R[Reject + audit security.upload_blocked]
    D -- yes --> E[For each entry: validate path segments, reject blocked extension, skip directories]
    E --> F{Encrypted entry, declared size over cap or total over max_archive_uncompressed_kb?}
    F -- yes --> R
    F -- no --> G[Stream decompressed entry in 64 KB chunks; track actual bytes against cap; reject nested ZIP magic; scan EICAR and script tags across chunks]
    G -- threat/limit --> R
    G -- clean --> I{More entries?}
    I -- yes --> E
    I -- no --> H
```

## 24. CSP violation report collection (pass 32)

```mermaid
flowchart TD
    A[Browser blocks resource under CSP] --> B[POST /security/csp-report: no session/CSRF/tenant context; csp-reports limiter 60/min/IP]
    B --> C{Content type application/csp-report or application/reports+json?}
    C -- no --> X[415 response]
    C -- yes --> D{Body <= 65536 bytes and payload valid?}
    D -- no --> Y[413 or 400 response]
    D -- yes --> E[Extract CSP reports; ignore non-CSP report types; cap 20 entries]
    E --> F{Exceeds caps?}
    F -- yes --> Z[413 response]
    F -- no --> G[Control-character-strip and length-cap whitelisted fields]
    G --> H[Log csp.violation to daily csp channel; no DB/audit writes]
    H --> I[204 response]
```

## 25. Backup off-site upload (pass 33)

```mermaid
flowchart TD
    A[db:backup or backup:files] --> B[Create local archive + .sha256 sidecar, prune and audit local creation]
    B --> C{BACKUP_OFFSITE_DISK configured and --no-offsite not passed?}
    C -- no --> Z[Skip off-site upload]
    C -- yes --> D[BackupOffsiteUploader: stream archive then sidecar to configured disk under configured path]
    D -- both puts succeed --> E[Audit system.backup_uploaded or system.files_backup_uploaded]
    D -- failure --> F[Attempt cleanup of partial remote archive/sidecar pair; keep local backup]
    F --> G[Audit system.backup_offsite_failed and return failure]
```

## 26. API token lifecycle (pass 35)

```mermaid
flowchart TD
    A[POST /api/v1/auth/login with credentials and optional two_factor_code] --> B[Validate credentials, active account/school, forced password change, 2FA policy and throttles]
    B --> C[sanctum.expiration from SANCTUM_TOKEN_EXPIRATION: 43200 minutes default, 0 disables]
    C --> D[Issue token with api ability and explicit expires_at]
    D --> E[Return token_type, token, expires_at and user resource; audit auth.api_login]
    F[Authenticated /api/v1 request with Bearer token] --> G[auth:sanctum resolves tokenable user]
    G --> H{Token expired or unknown?}
    H -- yes --> I[401 Unauthorized]
    H -- no --> J[abilities:api CheckAbilities middleware]
    J --> K{Token carries api ability?}
    K -- no --> L[403 Forbidden]
    K -- yes --> M[ResolveTenant + throttle:api + route can: permission and tenant checks]
    M --> N[Controller returns JSON resource]
    O[Daily 02:30 scheduler] --> P[sanctum:prune-expired --hours=24 deletes tokens expired more than a day]
```

Ability enforcement never replaces role permissions or tenant isolation; tokens created before
this change without an explicit `expires_at` remain subject to the configured
`sanctum.expiration` window and are pruned once older than that window plus the retention
hours. Set `SANCTUM_TOKEN_EXPIRATION=0` only if non-expiring tokens are explicitly required.

## 27. Library renewal, copy status and label sheet flow (pass 36)

```mermaid
flowchart TD
    A[POST /library/loans/{loan}/renew] --> B{Can user manage loans and loan in tenant?}
    B -- no --> C[403 or cross-school 404]
    B -- yes --> D{Loan status borrowed, not overdue, renewal_count < max_renews?}
    D -- no --> E[422 loan validation error; no change]
    D -- yes --> F[Lock loan and copy transactionally]
    F --> G[due_date = current due_date + loan_days; renewal_count++; last_renewed_at=now]
    G --> H[Audit library.loan_renewed]
    I[POST /library/copies/{copy}/status] --> J{Status in available, lost, damaged, withdrawn?}
    J -- no --> K[422 validation error including direct on_loan]
    J -- yes --> L{Copy currently on_loan?}
    L -- no --> M[Update status; audit library.copy_status_changed]
    L -- yes --> N{Requested status?}
    N -- lost --> O[Close active loan as lost with lost_at/lost_by; invoice only overdue days as unpaid library_fine if any; audits]
    N -- "damaged or withdrawn" --> P[422: return copy first]
    O --> Q[Copy lost; restore to available allowed when no active loan]
    R[GET /library/labels optional title_id] --> S{Any matching school copies?}
    S -- no --> T[404]
    S -- yes --> U[Render DomPDF A4 Code 128B + QR IEMS:CP:id labels]
```

Lost-copy settlement never invents a replacement fee and the generated fine remains unpaid
until a finance officer verifies payment; empty or cross-school title filters return 404.

## 28. Read-only library API and portal loan flow (pass 37)

```mermaid
flowchart TD
    A[GET /api/v1/library/titles or /titles/{title}] --> B{lms.view + tenant context?}
    B -- no --> B1[401/403; cross-school title 404]
    B -- yes --> B2[Apply q/category/available_only; paginate 15 default/max 100; return copy counts]
    C[GET /api/v1/library/loans or /loans/{loan}] --> D{library.loans.manage + tenant?}
    D -- no --> D1[401/403; cross-school loan 404]
    D -- yes --> D2[Apply status/student_id/overdue/q; paginate 15/100]
    D2 --> D3[Return computed is_overdue/days_overdue/estimated_fine/can_renew and read-only fine_invoice]
    E[GET /api/v1/portal/student/library-loans] --> F{User linked to a student?}
    F -- no --> F1[403]
    F -- yes --> G[Scope to own student; optional status filter; paginate 20/100]
    H[GET /api/v1/portal/parent/children/{student}/library-loans] --> I{Guardian linked to child?}
    I -- no --> I1[403; cross-school child 404]
    I -- yes --> G
    G --> J[Return loans newest first + summary active/overdue/estimated_fine_total]
    D3 --> K[No writes: invoice/payment/loan status never mutated]
    J --> K
```

Pass 37 endpoints are strictly read-only: they reuse existing permissions, tenant scoping
and computed fine/renew values, never change loan/invoice/payment state, and add no
migration, permission, role or dependency.

## 29. Library replacement fee and daily overdue accrual flow (pass 38)

```mermaid
flowchart TD
    A[Staff saves library title] --> A1[Validate replacement_fee 0-100000 and accrue_fines_daily boolean; audit library.title_created]
    B[On-loan copy marked lost] --> B1[Close loan lost; sync one library_fine invoice: late fine + replacement_fee; reuse/update invoice in place if linked; recalculate from verified payments only]
    B1 --> B2[Preserve verified payments; honest unpaid/partial/paid status; audit library.fine_invoiced created or updated]
    C[library:accrue-fines --school? --dry-run?] --> D{School option valid?}
    D -- no --> D1[Fail: School not found]
    D -- yes --> E[Select active borrowed overdue loans for titles with accrue_fines_daily=true within school scope]
    E --> F{daysOverdue > accrued_fine_days and late fine > 0?}
    F -- no --> G[Skip loan]
    F -- yes --> H{dry-run?}
    H -- yes --> I[Report would_create/would_update; write nothing]
    H -- no --> J[Lock loan in transaction; recheck status, title and days]
    J --> K[Create or update same library_fine invoice; update fine_amount/fine_invoice_id/accrued_fine_days; audit library.fine_accrued]
    K --> L[Payments remain pending manual finance verification]
```

The scheduled command runs daily at 02:00 (`withoutOverlapping()`), skips loans already
accrued at or beyond the current overdue days, updates only one unpaid/partial `library_fine`
invoice per loan, and never verifies payments or changes provider integrations. `--dry-run`
is side-effect free and `--school=<id|code>` restricts processing to one school and fails
honestly for an unknown school.

## 30. Platform queue health, failed-job retry/forget and scheduled health check flow (passes 39, 43)

```mermaid
flowchart TD
    A[GET /platform/queue] --> B{platform.queue.manage?}
    B -- no --> B1[403]
    B -- yes --> C{queue.default driver?}
    C -- database --> C1[Count jobs pending/reserved/delayed + oldest waiting/oldest reservation; show n/a warnings for non-database-uuids failed driver]
    C -- non-database --> C2[Honest warning; counts n/a; failed-jobs panel per failed driver]
    C1 --> D[Failed jobs via failed_jobs when queue.failed.driver=database-uuids: count/latest + 50 recent with sanitised/truncated first exception line only; no payloads/traces]
    C2 --> D
    D --> E{Action}
    E -- Retry POST /platform/queue/{uuid}/retry --> F{Row exists and driver database-uuids and connection valid/non-sync and payload JSON valid?}
    F -- no --> F1[404 or redirect error; failed row untouched]
    F -- yes --> G[Reset attempts to 0; drop expired retryUntil; pushRaw on own connection/queue]
    G --> H{Push succeeded?}
    H -- no --> H1[Redirect error; failed row kept]
    H -- yes --> H2[Delete failed row; audit system.queue_job_retried; success notice; worker still required, retry does not guarantee delivery]
    E -- Forget POST /platform/queue/{uuid}/forget --> I{Row exists?}
    I -- no --> I1[404]
    I -- yes --> I2[Delete failed row only; audit system.queue_job_forgotten; success notice]
    E -- View only --> J[No payload/trace rendered; no queue execution without worker]

    S[Schedule every 15 minutes: queue:health] --> S1[Negative --pending-minutes/--failed-threshold?]
    S1 -- yes --> S2[Error; exit failure; queue state untouched]
    S1 -- no --> S3[Read QueueHealthService::summary without mutating jobs]
    S3 --> S4{Driver monitorable?}
    S4 -- no --> S5[Warn queue_not_monitorable and/or failed_jobs_not_monitorable]
    S4 -- yes --> S6[Warn pending_jobs_stale if oldest ready pending exceeds --pending-minutes; warn reserved_jobs_stuck if oldest reservation older than retry_after; warn failed_jobs_present at/above --failed-threshold]
    S5 --> S7[Log::warning with warning codes only; render JSON or text; quiet if no warnings]
    S6 --> S7
    S7 --> S8[Exit failure only when --fail-on-warning and warnings exist; else success]
```

Queue health is read-only for `jobs` and never claims delivery; retry/forget require
`platform.queue.manage` (platform roles only) and write `system.queue_job_retried` /
`system.queue_job_forgotten` audits when the action succeeds. Pass 43 adds `oldest_reserved_at`
to the summary/page and the scheduled read-only `queue:health` command (warnings log/JSON/text;
`--fail-on-warning` for external monitors; no queue mutation, retry or worker restart).
Live worker supervision, alerting, non-database queue dashboards and real-volume scaling
remain K-62 / F-41/F-44/F-45.

## 31. Analytics dashboard, API overview and reports index cache, invalidation and refresh flow (passes 40-44, F-41 partial)

```mermaid
flowchart TD
    A[GET /analytics academic_year_id, refresh] --> B{analytics.view?}
    B -- no --> B1[403; no cache read/write]
    B -- yes --> C{ANALYTICS_CACHE_TTL = 0?}
    C -- yes --> C1[Compute live aggregates; show computed time and caching disabled notice; no Refresh link]
    C -- no --> G1[Read per-school generation for schoolId; default '0']
    G1 --> D{refresh=1?}
    D -- yes --> D1[Cache::forget current generated key]
    D -- no --> E
    D1 --> E{Cache store fails?}
    E -- yes --> E1[Skip cache get/put; compute live; show Analytics cache unavailable notice]
    E -- no --> F{Cache::get current generated key hit with data and computed_at?}
    F -- yes --> F1[Return cached aggregates, original computed_at, cached=true]
    F -- no --> G[Compute live aggregates: enrolment, attendance, exams, finance, LMS, risk, indicators]
    G --> H[Cache::put data + computed_at with TTL]
    H --> I{Cache::put throws?}
    I -- no --> I1[Return live aggregates, computed_at, cached=false]
    I -- yes --> I2[Return live aggregates and cache unavailable notice]
    C1 --> J[Render dashboard freshness state]
    F1 --> J
    I1 --> J
    I2 --> J
    E1 --> J
    J --> K[Show Refresh now only when TTL > 0 and cache did not fail]

    W[Eloquent saved/deleted on one of 18 analytics models incl. Course] --> W1{ANALYTICS_CACHE_TTL = 0?}
    W1 -- yes --> W2[Skip invalidation]
    W1 -- no --> W3[Write new UUID generation to analytics.summary.version.school.schoolId]
    W3 --> W4[Next dashboard/API overview request uses new key and recomputes live; other schools keep cache]
    W3 --> W5[Cache-store failure ignored; TTL fallback still applies]
```

### API overview (`GET /api/v1/analytics/overview`)

```mermaid
flowchart TD
    A[GET /api/v1/analytics/overview refresh] --> B{analytics.view?}
    B -- no --> B1[403; no cache read/write]
    B -- yes --> C{ANALYTICS_CACHE_TTL = 0?}
    C -- yes --> C1[Compute live overview; cached=false]
    C -- no --> D{refresh=1?}
    D -- yes --> D1[Cache::forget current analytics.overview generated key]
    D -- no --> E
    D1 --> E{Cache store fails?}
    E -- yes --> E1[Skip cache get/put; compute live; cached=false]
    E -- no --> F{Cache::get current analytics.overview key hit with data and computed_at?}
    F -- yes --> F1[Return cached payload, original computed_at as generated_at, cached=true]
    F -- no --> G[Compute live overview; Cache::put data + computed_at with TTL]
    G --> H{Cache::put throws?}
    H -- yes --> H1[Return live payload, cached=false]
    H -- no --> I[Return live payload, generated_at=computed_at, cached=false]
```

### Reports index summary (`GET /reports`, pass 44)

```mermaid
flowchart TD
    A[GET /reports academic_year_id, refresh] --> B{analytics.view or reports.view?}
    B -- no --> B1[403; no cache read/write]
    B -- yes --> C{ANALYTICS_CACHE_TTL = 0?}
    C -- yes --> C1[Compute live report summary; show computed time and caching disabled notice; no Refresh link]
    C -- no --> D{refresh=1?}
    D -- yes --> D1[Cache::forget current reports.summary generated key]
    D -- no --> E
    D1 --> E{Cache store fails?}
    E -- yes --> E1[Skip cache get/put; compute live; show Reports cache unavailable notice; no Refresh link]
    E -- no --> F{Cache::get current reports.summary key hit with data and computed_at?}
    F -- yes --> F1[Return cached summary, original computed_at, cached=true]
    F -- no --> G[Compute live report summary; Cache::put data + computed_at with TTL]
    G --> H{Cache::put throws?}
    H -- no --> H1[Return live summary, computed_at, cached=false]
    H -- yes --> H2[Return live summary and Reports cache unavailable notice; no Refresh link]
    C1 --> J[Render reports index freshness state]
    F1 --> J
    H1 --> J
    H2 --> J
    E1 --> J
    J --> K[Show Refresh now only when TTL > 0 and cache did not fail]
    L[CSV exports] --> L1[Stream live/uncached by design]
```

`AnalyticsSummaryService::cacheKey()` keeps the web dashboard key per school, academic year,
year version and generation (`analytics.summary.v1.school.{schoolId}.year.{yearId}-{year.updated_at timestamp|0}.version.{generation}`, or `.year.none.version.{generation}`); `overviewCacheKey()` uses the same pattern with `analytics.overview.v1` and pass 44 `reportCacheKey()` uses it with `reports.summary.v1`, so keys are isolated per surface/school/academic year and old-generation entries become unreachable and expire by TTL. Pass 41's `AnalyticsCacheInvalidator` listens to `saved`/`deleted` on the analytics-relevant models (pass 42 adds `Course`, 18 models) and bumps the per-school generation (`analytics.summary.version.school.{schoolId}`, UUID via `Cache::forever` when caching is enabled), so normal Eloquent writes make the next dashboard/API overview/reports index request recompute live while other schools keep their cached data. Invalidation is skipped when `ANALYTICS_CACHE_TTL=0`; cache-store `get`/`put`/`forget`/`forever` exceptions fall back to live computation/TTL expiry. Pass 42 `AnalyticsCachingTest` forces these cache-store failures with a shared helper, covering web live fallback with the "Analytics cache unavailable" notice, ignored invalidation write failures, and API overview live fallback (`cached=false`). Pass 44 caches the reports index summary (`ReportController@index` -> `reportSummary()`) and shows computed time, cached/live/disabled/unavailable freshness, TTL lag warning and **Refresh now** only when caching is enabled and healthy, falling back live with "Reports cache unavailable" on cache-store failure; `AnalyticsCachingTest` is now 11/153 (report cache hit/invalidation and finance-write refresh, failure fallback without Refresh link, permission denial not populating cache, TTL `0` report assertions). CSV exports remain streaming live/uncached. Raw SQL or query-builder bulk writes bypass Eloquent events and can lag until TTL expiry or **Refresh now**/`?refresh=1`; raw-write lag and real-volume tuning remain K-63/F-41/F-44.

## 32. CI workflow with MariaDB database job (pass 46)

```mermaid
flowchart TD
    A[Push to main/master, pull request or manual dispatch] --> B[GitHub Actions .github/workflows/ci.yml]
    B --> C[tests: PHP 8.3, composer install, .env/key, php artisan test --compact on SQLite]
    B --> D[database: PHP 8.3 + mariadb:10.11 service with healthcheck.sh --connect --innodb_initialized]
    D --> D1[Composer install with pdo_mysql/mysqli; generate key]
    D1 --> D2[php artisan migrate:fresh --seed --force; php artisan migrate:status]
    D2 --> D3[php artisan test --compact with DB_CONNECTION=mariadb, database/user iems]
    B --> E[lint: vendor/bin/pint --test --format agent]
    B --> F[static: composer validate, php -l, route/view cache compile]
    C --> G{All checks pass?}
    D3 --> G
    E --> G
    F --> G
    G -- yes --> H[CI success; local SQLite + MariaDB 10.11 portability verified]
    G -- no --> I[CI failure blocks the change]
```

`DatabaseBackupTest::test_in_memory_sqlite_database_cannot_be_backed_up()` temporarily sets
`database.default` to `sqlite` with `:memory:` and restores it, so the backup test class
remains 12 tests / 133 assertions under either driver. Pass 46 run `51110008801` on commit
`050d9db` passed all four jobs (`tests` 280/6322 on SQLite, `database` MariaDB 10.11
migrations/seeders + 280/6322, `lint`, `static`); local MariaDB completed all 24 migrations,
91 tables, 87 permissions and 17 roles after resuming a timed-out `migrate:fresh`. Suite
**280 tests / 6322 assertions** across 48 classes; no routes (342), migrations, tables,
permissions, roles, dependencies, config/env keys or Blade views changed. Real-volume
MariaDB `EXPLAIN`/workload tuning, worker supervision and queue scaling remain
F-41/F-44/F-45.

## 33. Exam marks CSV import wizard (pass 47)

```mermaid
flowchart TD
    A[exams.marks user opens Exam detail] --> B[Import CSV link -> GET /exams/{exam}/marks/import]
    B --> C[Download template GET .../marks/import/template]
    C --> D[Upload CSV POST .../marks/import/analyze via student_csv profile]
    D --> E{Upload valid?}
    E -- no --> B
    E -- yes --> F[Mapping screen: student_number, roll_number, marks_obtained, absent, remarks]
    F --> G[POST .../marks/import/preview with column mapping]
    G --> H[ExamMarkImportService dry-run: parse rows, resolve active students in exam section/school, validate]
    H --> I[Preview first 25 rows, valid/invalid counts, error report link]
    I --> J{Any valid rows?}
    J -- no --> K[GET .../marks/import/{token}/errors CSV of failed rows]
    J -- yes --> L{Exam locked or published?}
    L -- yes --> M[Block: redirect back with error; errors report 403]
    L -- no --> N[Confirm with data-confirm -> POST .../marks/import/confirm]
    N --> O[Re-validate preview stage and exam state]
    O --> P[Upsert exam_marks on exam_id + student_id; preserve entered_by; set updated_by; absent -> null mark]
    P --> Q[Audit exam.marks_imported imported/failed/exam_id/original_name; delete temp state]
    Q --> R[Redirect to exam page with summary]
```

`ExamMarkImportService` stores temporary state on the local disk under
`imports/{schoolId}/exam-marks/{token}.{csv,json}` bound to school, user and token (cross-user,
cross-school, cross-exam and unknown tokens return 404), prunes state older than one day, and
writes nothing during dry-run preview. Confirm imports only valid rows and never accepts
`student_id` directly. New `ExamMarkImportController` adds 6 web routes under the existing
`exams.marks` permission; `ExamMarkImportTest` is 4 tests / 109 assertions. Pass 47 run
`51117215885` on commit `167d3a3` passed all four jobs (`tests` 284/6437 on SQLite,
`database` MariaDB 10.11 migrations/seeders + 284/6437, `lint`, `static`). Suite **284 tests /
6437 assertions** across 49 classes; 348 routes (292 web + 53 API v1 + 2 callbacks + 1 CSP
report); 24 migrations, 91 tables, 87 permissions and 17 roles unchanged; no dependency or
config/env key changes. Remaining product expansion at pass 47: guardian CSV import wizard
(delivered in pass 48); scale items stay F-41/F-44/F-45.

## 34. Guardians CSV import wizard (pass 48)

```mermaid
flowchart TD
    A[guardians.manage user opens Students] --> B[Import guardians button -> GET /students/guardians/import]
    B --> C[Download template GET .../guardians/import/template]
    C --> D[Upload CSV POST .../guardians/import/analyze via student_csv profile]
    D --> E{Upload valid?}
    E -- no --> B
    E -- yes --> F[Mapping screen: student_number, full_name, phone, relationship, alt_phone, email, address, language, preferred_channel, is_primary, is_emergency]
    F --> G[POST .../guardians/import/preview with column mapping]
    G --> H[GuardianImportService dry-run: parse rows, resolve active students in current school, validate]
    H --> I[Preview first 25 rows, valid/invalid counts, error report link]
    I --> J{Any valid rows?}
    J -- no --> K[GET .../guardians/import/{token}/errors CSV of failed rows]
    J -- yes --> L[Confirm with data-confirm -> POST .../guardians/import/confirm]
    L --> M[Re-validate preview stage and active student status per row]
    M --> N[StudentAdmissionService::linkGuardian in per-row transaction; reuse guardian by phone; first guardian primary; phone stays unverified]
    N --> O[Audit guardian.imported imported/failed/school_id/original_name plus guardian.linked; delete temp state]
    O --> P[Redirect to students index with summary]
```

`GuardianImportService` stores temporary state on the local disk under
`imports/{schoolId}/guardians/{token}.{csv,json}` bound to school, user and token (cross-user,
cross-school and unknown tokens return 404), prunes state older than one day, and writes
nothing during dry-run preview. Confirm resolves only active students in the current school,
links guardians through `StudentAdmissionService::linkGuardian()` (reusing existing guardians
by phone, keeping the first guardian primary and `phone_verified_at` null), audits
`guardian.imported` plus `guardian.linked` and deletes temporary state. New
`GuardianImportController` adds 6 web routes under the existing `guardians.manage` permission;
`GuardianImportWizardTest` is 4 tests / 123 assertions. Pass 48 run `51122509553` on commit
`d5190b8` passed all four jobs (`tests` 288/6566 on SQLite, `database` MariaDB 10.11
migrations/seeders + 288/6566, `lint`, `static`). Suite **288 tests / 6566 assertions** across
50 classes; 354 routes (298 web + 53 API v1 + 2 callbacks + 1 CSP report); 24 migrations, 91
tables, 87 permissions and 17 roles unchanged; no dependency or config/env key changes.
Remaining product expansion at pass 48: mobile/PWA client, multi-language UI, report builder
(delivered in pass 49) and general-ledger adjustments; scale items stay F-41/F-44/F-45.

## 35. Custom report builder and local snapshots (pass 49)

```mermaid
flowchart TD
    A[reports.view user opens Reports -> Custom reports] --> B[GET /reports/custom: saved school-scoped definitions + builder form]
    B --> C{reports.custom permission?}
    C -- no --> D[Read-only list; preview/export only]
    C -- yes --> E[Create/edit definition: name, type, schedule, filters]
    E --> F[POST /reports/custom or PUT /reports/custom/{definition}]
    F --> G[Validate trimmed name unique per school + school-scoped type filters]
    G --> H{Type or normalized filters changed?}
    H -- yes --> I[Clear stale local snapshot; audit report.definition_updated snapshot_cleared]
    H -- no --> J[Preserve snapshot]
    I --> K[Audit report.definition_created/updated]
    J --> K
    K --> L[GET /reports/custom/{definition}/preview: dry-run first 25 rows + total, no writes]
    L --> M{reports.export permission?}
    M -- yes --> N[GET .../export: stream filtered CSV in 500-row chunks]
    M -- yes --> O[POST .../snapshot manual: write local reports/{schoolId}/definition-{id}.csv]
    O --> P{Snapshot write succeeded?}
    P -- yes --> Q[Update last_run_at/last_status=generated/last_row_count; audit report.snapshot_generated]
    P -- no --> R[Delete partial file; last_status=failed/last_error; audit report.snapshot_failed; error flash]
    Q --> S[GET .../snapshot download local CSV under reports.export]
    T[Scheduler daily 02:45 reports:run-scheduled] --> U{Definition schedule due (1/7/30 days)?}
    U -- yes --> V{--dry-run?}
    V -- yes --> W[Print would_generate; no snapshots or audits]
    V -- no --> O
    E --> X[DELETE /reports/custom/{definition}: clear snapshot, audit report.definition_deleted]
```

`ReportDefinition` stores school-scoped saved definitions (`reports.view` for list/preview,
`reports.export` for CSV export and snapshot download, `reports.custom` for create/edit/delete
and manual snapshots) with `type` in `students|attendance|finance|results|library|staff_attendance|staff_leave`
(pass 72 adds the last three sources), validated JSON filters, `schedule` in
`none|daily|weekly|monthly`, and snapshot state
(`last_run_at`, `last_status`, `last_row_count`, `last_error`). `ReportBuilderService`
validates school-scoped reference IDs and type-specific filters, normalizes allowed keys,
builds filter descriptions/options, returns dry-run previews (first 25 rows plus total, no
writes), streams filtered CSV in 500-row chunks and writes local-only snapshots under
`reports/{schoolId}/definition-{id}.csv` (cross-school definitions return 404; snapshots are
never emailed or uploaded). `RunScheduledReportsCommand` (`reports:run-scheduled {--school=}
{--dry-run}`, scheduled daily at 02:45 with `withoutOverlapping()`) processes due snapshots,
records failures honestly and exits failure when any snapshot fails; dry-run writes no
snapshots or audits. New `ReportDefinitionController` adds 8 web routes under the new
`reports.custom` permission (plus existing `reports.view`/`reports.export`), new
`reports/custom/{index,preview}.blade.php` views and a **Custom reports** link on the reports
index; `AccessControlSeeder` adds `reports.custom` granted to `multi_school_admin`,
`principal`, `academic_director`, `registrar`, `exam_officer` and `finance_officer` (plus
`super_admin`/`school_admin` wildcards). `CustomReportBuilderTest` is 4 tests / 228
assertions. Pass 49 run `51227228758` on commit `c33c0c1` passed all four jobs (`tests`
292/6818 on SQLite, `database` MariaDB 10.11 migrations/seeders + 292/6818, `lint`,
`static`). Suite **292 tests / 6818 assertions** across 51 classes; 362 routes (306 web + 53
API v1 + 2 callbacks + 1 CSP report); 25 migrations (22 application + 3 framework), 92 tables,
88 permissions, 17 roles and 9 schedules; local MariaDB migration/rollback/re-apply and
seeder verified; no dependency or config/env key changes. Remaining product expansion:
scheduled report delivery by email/off-site upload, mobile/PWA client, multi-language UI and
general-ledger adjustments; scale items stay F-41/F-44/F-45.

## 36. Scheduled report snapshot delivery (pass 50)

```mermaid
flowchart TD
    A[reports.custom user edits definition in custom report builder] --> B{reports.export permission?}
    B -- no --> C[Existing delivery settings preserved; attempting to set delivery returns 403]
    B -- yes --> D[Validate trimmed delivery_email and boolean delivery_offsite]
    D --> E[Save delivery settings; clear prior last_delivery_* state without clearing valid snapshot]
    F[Scheduler daily 02:45 reports:run-scheduled] --> G{Definition schedule due and snapshot generated?}
    G -- no --> H[No delivery attempt; snapshot failure clears delivery state and fails command]
    G -- yes --> I[Generate local reports/{schoolId}/definition-{id}.csv snapshot]
    I --> J{Delivery configured (delivery_email and/or delivery_offsite)?}
    J -- no --> K[Manual/local-only snapshot; no email or upload]
    J -- yes --> L[ReportDeliveryService delivers snapshot CSV]
    L --> M{delivery_email set?}
    M -- yes --> N[EmailNotifier::queueWithAttachment -> SendEmailJob -> SchoolNotificationMail with text/csv attachment]
    N --> O{Mail transport configured?}
    O -- no --> P[EmailLog unconfigured; channel not accepted]
    O -- yes --> Q[Email accepted: sent or queued]
    M -- no --> R[No email channel]
    L --> S{delivery_offsite set and REPORT_OFFSITE_DISK configured?}
    S -- yes --> T[Upload CSV + .sha256 sidecar to disk under REPORT_OFFSITE_PATH/school/definition/file]
    T --> U{Upload succeeded?}
    U -- no --> V[Remove uploaded artifacts; channel failed]
    S -- no --> W[Off-site channel failed honestly when opted in without configured disk]
    U -- yes --> X[Off-site accepted: uploaded]
    Q --> Y{Classify combined honest outcome}
    P --> Y
    R --> Y
    V --> Y
    W --> Y
    X --> Y
    Y --> Z[Store last_delivery_at/status/error; audit report.delivery_completed, partial or failed]
    Z --> AA{Any snapshot or delivery failure?}
    AA -- yes --> AB[Command exits failure]
    AA -- no --> AC[Command reports accepted/failed counts and exits success]
```

`ReportDefinition` stores per-definition delivery opt-in/state (`delivery_email`,
`delivery_offsite`, `last_delivery_at`, `last_delivery_status`, `last_delivery_error`) on
`report_definitions` (pass 50 migration `2026_12_23_025535`), with honest statuses
`sent` (email sent), `queued` (email queued), `uploaded` (off-site only), `accepted` (both
channels accepted), `partial` (one channel failed) and `failed`. `ReportDeliveryService`
delivers only scheduled snapshots: email attaches the CSV (`text/csv`) through the existing
`EmailNotifier::queueWithAttachment()`/`SendEmailJob`/`EmailManager`/`SchoolNotificationMail`
pipeline (attachment preserved across retries; unconfigured `log` mailer records `EmailLog`
`unconfigured` and is not accepted); off-site upload uses `REPORT_OFFSITE_DISK` (empty
default disables) and `REPORT_OFFSITE_PATH` (default `reports` from `config/reports.php`),
writing `{REPORT_OFFSITE_PATH}/{school_id}/definition-{id}/{filename}` plus a `.sha256`
checksum sidecar and removing uploaded artifacts on failure. Each attempt stores
`last_delivery_*` and audits `report.delivery_completed`/`report.delivery_partial`/
`report.delivery_failed`; manual snapshots stay local only. Delivery configuration requires
both route access and `reports.export`; `reports.custom`-only updates preserve existing
delivery settings and setting delivery returns 403; changing delivery settings clears prior
delivery state without clearing a valid snapshot; type/filter changes and snapshot failures
clear delivery state. `RunScheduledReportsCommand` (`reports:run-scheduled {--school=}
{--dry-run}`, daily 02:45) shows delivery config/state, reports accepted/failed delivery
counts and exits failure on any snapshot or delivery failure. `ReportDeliveryTest` is 3 tests
/ 133 assertions. Pass 50 run `51234301313` on commit `87d17e4` passed all four jobs (`tests`
295/6953 on SQLite, `database` MariaDB 10.11 migrations/seeders + 295/6953, `lint`,
`static`). Suite **295 tests / 6953 assertions** across 51 classes; 362 routes unchanged (306
web + 53 API v1 + 2 callbacks + 1 CSP report); 26 migrations (23 application + 3 framework),
92 tables, 88 permissions, 17 roles and 9 schedules; local MariaDB migration/rollback/re-apply
and seeder verified; dependencies unchanged; new config/env keys `REPORT_OFFSITE_DISK`/
`REPORT_OFFSITE_PATH`. Remaining product expansion: mobile/PWA client, multi-language UI,
general-ledger adjustments and further report sources/templates; real SMTP/remote storage
verification remains K-43; scale items stay F-41/F-44/F-45.

## 37. Explicit finance adjustment ledger records (pass 51)

```mermaid
flowchart TD
    A[Finance viewer opens /finance/adjustments] --> B{finance.view?}
    B -- no --> C[403 forbidden]
    B -- yes --> D[Show ledger filters/stats/eligible approved refunds and active scholarships]
    D --> E{finance.adjust for recording?}
    E -- no --> F[Read-only ledger view and no-mutation notice]
    E -- yes --> G[Choose source: manual, refund or scholarship]
    G --> H{Source?}
    H -- manual --> I[Validate same-school student, credit/debit, positive amount <= 100000000, reason]
    H -- refund --> J{Approved same-school refund without existing adjustment?}
    J -- no --> K[Validation error; no entry written]
    J -- yes --> L[Force credit; derive student/year/invoice; cap amount at refund amount]
    H -- scholarship --> M{Active same-school scholarship without existing adjustment?}
    M -- no --> K
    M -- yes --> N[Force credit; derive student/year/fee type; enforce fixed discount cap; optional same-student invoice]
    I --> O[Transaction: lock source, generate unique ADJ- reference, insert finance_adjustments row]
    L --> O
    N --> O
    O --> P[Audit finance.adjustment_recorded]
    P --> Q[Flash success; payments, receipts, refunds, scholarships and invoice balances/status remain unchanged]
    Q --> R[Ledger lists/filters entry with credit/debit/net stats]
```

Pass 51 adds explicit adjustment ledger records via `finance_adjustments` (migration
`2026_12_23_123141`) and `FinanceAdjustmentService`: manual entries require a same-school
student, explicit `credit|debit` direction, positive amount ≤ 100,000,000 and reason;
approved-refund entries derive student/year/invoice, force `credit`, allow one per refund
and cap at the refund amount; active-scholarship entries derive student/year/fee type,
force `credit`, allow one per scholarship, enforce the fixed `discount_amount` cap when set
and accept an optional same-student invoice. Recording requires the new `finance.adjust`
permission (granted to `finance_officer` plus wildcard admins; `finance.view` reads),
runs in a transaction with unique `ADJ-` references and audits
`finance.adjustment_recorded`. Entries are explicit ledger records only: payment, receipt,
refund, scholarship and invoice balances/status are never mutated, and the view clearly
states this. `FinanceAdjustmentTest` is 4 tests / 157 assertions. Pass 51 run `51335504811`
on commit `b97744a` passed all four jobs (`tests` 299/7128 on SQLite, `database` MariaDB
10.11 migrations/seeders + 299/7128, `lint`, `static`). Suite **299 tests / 7128 assertions**
across 52 classes; 364 routes (308 web + 53 API v1 + 2 callbacks + 1 CSP report); 27
migrations (24 application + 3 framework), 93 tables, 89 permissions, 17 roles and 9
schedules; local MariaDB migration/rollback/re-apply and seeder verified; dependencies and
config/env keys unchanged. Remaining limits: no automatic payment/invoice mutation and no
full double-entry general-ledger/accounting module (K-42); live SMS/payment credentials
(K-01/K-03/K-52) and live SMTP/off-site verification (K-43) remain deferred; mobile/PWA
client/OpenAPI and multi-language UI remain future product expansion (F-24/F-25).

Maintenance pass 52 adds the optional local-only, idempotent `AbadirSecondarySchoolSeeder`
(production guard, manual `db:seed --class=AbadirSecondarySchoolSeeder`) for **Abadir
Secondary School** (`ABADIR`): 16 users (platform admin plus school admin/registrar/finance/
librarian/8 teachers/2 students/parent), 30 students, 8 teachers, 30 guardians, 8 subjects,
6 sections, finance invoices, 3 courses, 2 exams, attendance, timetable, library loans and
announcements; demo accounts use `@abadir.school.test` / `Abadir@Demo2026`, privileged roles
still require TOTP 2FA. It also fixes the missing `ResultApproval::user()` relation (exam
detail 500 with approval rows; `ExamResultsTest` 4/44) and makes analytics/reports
database-cache payloads array/scalar-only with collection rehydration for Laravel 13
`cache.serializable_classes=false` (`AnalyticsCachingTest` 11/167). Seeded MariaDB GET smoke
checks verified student/parent/teacher/librarian pages (200), privileged 2FA redirects and
cross-role 403 denials. Pass 52 run `51397849239` on commit `cba2ed3` passed all four jobs
(`tests` 299/7145 on SQLite, `database` MariaDB 10.11 migrations/seeders + 299/7145, `lint`,
`static`). Suite **299 tests / 7145 assertions** across 52 classes; routes, migrations,
permissions, schedules, dependencies and config/env keys unchanged.

## 38. Exam paper upload, Aiken import and SCORM 1.2 / H5P package flows (pass 53)

```mermaid
flowchart TD
    A[Exam detail: authorised school user] --> B{Action?}
    B -- upload paper --> C[POST /exams/{exam}/paper: exams.create + section/tenant authorisation]
    C --> D[exam_paper profile: PDF/DOC/DOCX only, max 20 MB, private exams/papers disk]
    D --> E{UploadService/UploadScanner clean?}
    E -- no --> F[422 validation error; previous paper/file unchanged]
    E -- yes --> G[Store new file, replace exam paper metadata, delete old stored file safely]
    G --> H[Audit exam.paper_uploaded; paper panel shows download/delete]
    H --> I[GET /exams/{exam}/paper streams stored file with original name/MIME + nosniff]
    I --> J[DELETE /exams/{exam}/paper: exams.create; delete stored file, clear columns, audit exam.paper_deleted]
    B -- Aiken import --> K[POST /exams/{exam}/questions/import: question_bank.manage + section/tenant authorisation]
    K --> L[Read pasted aiken_text and/or UTF-8 .txt aiken_file via exam_aiken profile max 1 MB]
    L --> M[AikenExamImporter parses blocks: question + >=2 options + one ANSWER: X; cap 500]
    M --> N{Any structured per-question/line errors?}
    N -- yes --> O[Show structured errors; transaction writes nothing]
    N -- no --> P[Transaction creates ExamQuestion/QuestionOption rows continuing numbering; audit exam.questions_imported]
```

```mermaid
flowchart TD
    A[Instructor package upload: POST /lms/lessons/{lesson}/package] --> B{Authorised course manager and package profile?}
    B -- no --> C[403/422; nothing stored]
    B -- yes --> D[scorm_package .zip or h5p_package .h5p max 50 MB, allow_active_content scan]
    D --> E{Archive safe? HTML/JS/SVG allowed; PHP/server scripts, traversal, nested/encrypted archives, limits, malware blocked}
    E -- no --> C
    E -- yes --> F{Type validation}
    F -- SCORM --> G[Require root imsmanifest.xml: no DOCTYPE/ENTITY, no SCORM 2004, existing entry point]
    F -- H5P --> H[Require root h5p.json + content/content.json; validate transitive libraries, library.json/assets, reject cycles; topo-sort metadata]
    G --> I[Extract private storage; one package per lesson; replace/delete cleans old archive/extracted files; audit lms.package_installed]
    H --> I
    I --> J[GET /lms/packages/{package}/launch: manager or enrolled student; create/update attempt; audit lms.package_launched]
    J --> K[Launch view renders sandboxed iframe sandbox=allow-scripts WITHOUT allow-same-origin]
    K --> L[Runtime asset route /lms/packages/{package}/runtime/{token}/{path?}: verify short-lived HMAC token bound to package/school/user and revalidate active user/course/access on every asset request]
    L --> M{Successful runtime asset response?}
    M -- yes --> N[Serve file with SecurityHeaders package_runtime profile: frame-ancestors self origin, X-Frame-Options SAMEORIGIN, relaxed script/style CSP]
    M -- no --> O[Strict failure headers: X-Frame-Options DENY, frame-ancestors none]
    N --> P{SCORM or H5P?}
    P -- SCORM --> Q[Injected nonce scorm-api.js exposes window.API and IEMS_SCORM_STATE; postMessage state to parent]
    P -- H5P --> R[Server-built H5PIntegration + locally vendored h5p-standalone 3.8.2; h5p-bridge listens xAPI and H5P.init; postMessage state to parent]
    Q --> S[Parent posts state to POST /lms/packages/{package}/progress, authenticated + CSRF]
    R --> S
    S --> T[Validate source matches type, statuses, score/location/suspend/session bounds, enrolment/tenant; record only actual runtime payload in lms_package_attempts; audit lms.package_progress]
    T --> U{Attempt completed/passed/failed?}
    U -- yes --> V[Set completed_at and mark LessonProgress completed]
    U -- no --> W[Keep incomplete/not_attempted; never fake completion]
```

Pass 53 adds private exam-paper PDF/DOC/DOCX uploads/downloads/deletes (new `exam_paper`
profile, `exams/papers`, max 20 MB, section/tenant authorisation, old-file cleanup, `nosniff`
streaming, `exam.paper_uploaded`/`exam.paper_deleted` audits) and transactional Aiken
multiple-choice import (`AikenExamImporter`, `exam_aiken` profile max 1 MB, pasted or `.txt`,
>=2 options and one `ANSWER: X` per block, 500-question cap, continued numbering, structured
per-question/line errors with zero writes, `exam.questions_imported` audit). SCORM 1.2/H5P
packages use `lms_packages`/`lms_package_attempts`, validated manifests/transitive libraries,
sandboxed iframes (`sandbox="allow-scripts"`, no same-origin), short-lived HMAC runtime asset
tokens with access revalidation, the `package_runtime` CSP/frame profile only on successful
runtime responses, locally vendored MIT `h5p-standalone` 3.8.2 (self-hosted, no CDN/npm/Vite
change) and honest runtime-payload-only progress/completion with audits. New
`ExamPaperAndAikenImportTest` 7 tests / 166 assertions and `LmsPackagesTest` 9 tests / 572
assertions; `SecurityHeadersTest` 13/445 and `AccessibilityTest` 14/1558; full suite **315
tests / 7901 assertions** across 54 classes; 373 routes (317 web + 53 API v1 + 2 callbacks + 1
CSP report); 28 migrations (25 application + 3 framework), 95 tables, 80 models, 35 factories,
89 permissions, 17 roles and 9 schedules; local MariaDB migration/rollback/re-apply verified;
no permission/role/schedule/config/env changes. Pass 53 run `51539318724` on commit `42e43ee`
passed all four jobs (`tests` 315/7901 on SQLite, `database` MariaDB 10.11
migrations/seeders + 315/7901, `lint`, `static`). Limits: SCORM 2004, external LRS/xAPI
reporting and package authoring remain unsupported; H5P content is not fetched from H5P Hub or
any CDN.

## 39. OpenAPI 3.1 contract request and generation flow (pass 54)

```mermaid
flowchart TD
    A[Client: GET /api/v1/openapi.json] --> B[Route api.v1.openapi, throttle:api 60/min, no auth:sanctum or ResolveTenant]
    B --> C[Global SecurityHeaders: nonce CSP + X-Content-Type-Options nosniff + X-Frame-Options DENY + Referrer-Policy]
    C --> D[Api\OpenApiController@show calls OpenApiSpecification::build]
    D --> E[Enumerate registered routes named api.v1.*]
    E --> F{Metadata declared for every api.v1.* route?}
    F -- no --> G[Throw LogicException: metadata missing for route]
    F -- yes --> H[Build sorted paths/operations: unique operationId, path/query parameters, request body]
    H --> I[Resolve success + 429/401/403/404 responses via components.responses and $ref schemas]
    I --> J[Set public security [] vs bearerAuth; add x-route-name / x-permission / x-tenant-scoped]
    J --> K[Return OpenAPI 3.1.0 JSON: IEMS REST API 1.0.0, server /api/v1, 14 tags, components.schemas/responses]
    K --> L[OpenApiSpecificationTest: endpoint/CSP headers, exact route metadata coverage, $ref resolution, unique ids/params, live error/success payload schemas for 54 operations]
```

Pass 54 adds the public OpenAPI 3.1.0 contract at `GET /api/v1/openapi.json`
(`api.v1.openapi`, `throttle:api`, no auth/tenant), generated by
`App\Services\OpenApiSpecification` from registered `api.v1.*` routes and declared operation
metadata and served by `App\Http\Controllers\Api\OpenApiController@show` with normal API
security/CSP headers. `OpenApiSpecificationTest` (5 tests / 1790 assertions) verifies the
document structure, route/security/permission/tenant metadata coverage, `$ref` resolution and
unique operationIds/path parameters, plus live error response schemas and live success payload
schemas for all 54 operations. Full suite **320 tests / 9691 assertions** across 55 classes;
374 routes (317 web + 54 API v1 + 2 callbacks + 1 CSP report); 28 migrations (25 application +
3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles and 9 schedules
unchanged; no new dependencies/config/env keys/views/UI or payload changes. Pass 54 run
`51546954713` on commit `dc6f0ca` passed all four jobs (`tests` 320/9691 on SQLite, `database`
MariaDB 10.11 migrations/seeders + 320/9691, `lint`, `static`). At pass 54 client SDKs and
mobile/PWA clients remained future work; pass 55 adds the browser SDK and PWA static shell
(§40), while native mobile apps and offline authenticated data/conflict sync/push remain
future work (F-24).

## 40. Browser SDK request and PWA static-shell/offline flows (pass 55)

```mermaid
flowchart TD
    A[Caller creates new IemsApi options baseUrl/token/schoolId/headers/timeout/fetch] --> B[Call operationId method or operation(id, options) / request(method, path, options)]
    B --> C{Operation declared in IemsApi.operations?}
    C -- no --> E1[Reject IemsApiError status 0: unknown operation]
    C -- yes --> D{All path parameters supplied?}
    D -- no --> E2[Reject IemsApiError status 0: missing path parameter]
    D -- yes --> F[Encode path params with encodeURIComponent; sort query keys; repeat arrays; JSON-encode body; merge headers/token/schoolId]
    F --> G[Add default Accept application/json, Authorization Bearer when token set, X-School-Id when schoolId set, Content-Type only with body]
    G --> H[fetch with AbortController timeout and same-origin credentials default]
    H --> I{Response 2xx?}
    I -- no --> E3[Parse JSON/text error body -> IemsApiError status/body/response]
    I -- yes --> J[Parse JSON or text; authLogin stores data.token; authLogout/authLogoutAll clear token]
    J --> K[Return parsed data]
    E1 --> L[ClientSdkTest: Node fake-fetch covers 54 operations, headers, query/path/body, login/logout, errors and timeouts]
    E2 --> L
    E3 --> L
    K --> L
```

```mermaid
flowchart TD
    A[All 7 HTML layouts include partials/pwa.blade.php manifest/theme/apple-touch metadata] --> B[app.js registers sw.js relative to manifest]
    B --> C[Browser loads manifest.webmanifest and PNG icons 192/512/maskable/apple-touch]
    C --> D[Service worker install: precache offline.html, manifest, app CSS/JS, PWA icons, bootstrap CSS into iems-static-v1]
    D --> E[Activate: delete old iems-static-* caches and claim clients]
    E --> F{Incoming request}
    F -- /api/, non-GET, cross-origin or outside scope --> G[Bypass cache: network only]
    F -- same-origin navigation --> H[Network-first; successful HTML is NOT cached]
    H -- offline/network failure --> I[Return accessible script-free offline.html]
    F -- same-origin static assets/ or vendor/ GET --> J[Cache-first; cache only response.ok and response.type basic]
    G --> K[PwaBaselineTest: manifest/icons/MIME, static-only SW, no API/authenticated-HTML caching, partial in all 7 layouts, offline page, node --check]
    I --> K
    J --> K
```

Pass 55 adds the zero-dependency UMD/global browser SDK `public/assets/iems-api-client.js`
(`IemsApi` 1.0.0) with all 54 OpenAPI operationIds as prototype methods and via `operation()`,
path/query/JSON-body handling, bearer/`X-School-Id` headers, `IemsApiError`, timeouts and
login/logout token handling, plus the PWA static shell (`public/manifest.webmanifest` + PNG
icons, `public/sw.js`, accessible script-free `public/offline.html`,
`resources/views/partials/pwa.blade.php` in all 7 layouts and manifest-relative registration
in `public/assets/app.js`). The service worker caches static assets only and never caches
API responses or authenticated HTML; it requires HTTPS or localhost. New `ClientSdkTest`
(3/65, skipped when Node is absent and `node --check` syntax checks) and `PwaBaselineTest`
(5/93); `AccessibilityTest` 17/1701 adds modal close labels and PDF template
contrast/print/semantic-table checks. Full suite **331 tests / 9994 assertions** across 57
classes; 374 routes (317 web + 54 API v1 + 2 callbacks + 1 CSP report); 28 migrations (25
application + 3 framework), 95 tables, 80 models, 35 factories, 89 permissions, 17 roles and
9 schedules unchanged; no dependencies, config/env keys, routes or payloads changed. Commit
`df8ffa4`; GitHub Actions CI run `51639304688` passed all four jobs (`tests` 331/9994 on
SQLite, `database` MariaDB 10.11 migrations/seeders + 331/9994, `lint`, `static`). Limits:
no offline authenticated data store, offline attendance capture/conflict sync, push
notifications or native wrapper; manual WCAG/PDF audits (K-61/K-40) and live provider
credentials remain outstanding. Pass 63 adds attendance-only offline capture and
conflict-safe sync in §41.

## 41. Offline attendance capture and conflict-safe sync flow (F-24, pass 63)

```mermaid
flowchart TD
    A[Teacher opens /attendance/mark on an assigned section] --> B[View loads AttendanceSessionPresenter::detail: revision + base_session_id; external attendance-offline.js]
    B --> C{Register locked?}
    C -- yes --> D[Hide offline card, disable queue init; normal form shows locked state]
    C -- no --> E[Teacher edits statuses and submits]
    E --> F{Browser online?}
    F -- yes --> G[POST /attendance/sync with CSRF JSON payload + idempotency_key + base_revision/base_session_id]
    F -- no/network/5xx/auth failure --> H[Queue register in localStorage iems.attendance.queue.v1.school-user]
    H --> I[Offline card shows queued entry + live status; entry survives reload]
    I --> J[Reconnect or page load triggers auto-flush]
    G --> K[AttendanceSyncRequest validates payload, tenant, same-school section/subject, date, statuses; teacher assignment or privileged capability required]
    J --> K
    K -- validation error 422 --> L[Return 422 validation errors; nothing persisted; browser keeps entry failed/discardable]
    K -- ok --> M[AttendanceSyncService: normalize + SHA-256 payload hash; cache locks per key and per register]
    M --> N{Existing attendance_sync_submissions row for school+key?}
    N -- same user + payload --> O[Replay HTTP 200 status=replayed/replayed=true from stored response; no mutation or extra audits]
    N -- different user/payload --> P[HTTP 409 idempotency_conflict + base_revision/server_revision/server_session; conflict retained]
    N -- none --> Q{Session locked?}
    Q -- yes --> R[HTTP 409 session_locked; conflict submission retained + attendance.sync_conflict audit]
    Q -- no --> S{base_revision/session matches current or new register?}
    S -- stale/missing --> T[HTTP 409 session_changed; retain conflict, audit attendance.sync_conflict]
    S -- mismatch roster --> U[HTTP 409 roster_changed; retain conflict, audit attendance.sync_conflict]
    S -- ok --> V[Transaction: create/update session with revision++, upsert records; cancel pending absence alerts when absent corrected]
    V --> W[After commit: AttendanceAlertService::queueForSession; audit attendance.synced; store submission applied]
    W --> X[HTTP 200 data.status=applied/replayed=false, alerts + canonical session]
    O --> Y[Browser updates hidden base_revision/base_session_id, removes queued entry, redirects or stays]
    X --> Y
    P --> Z[Keep conflict entry in queue with explicit Discard offline entry action; show conflict notice]
    R --> Z
    T --> Z
    U --> Z
    L --> Z
    D --> AA[Web attendance.store / lock / approved correction also increment session revision so later stale offline captures conflict]
```

Pass 63 adds `attendance_sessions.revision` and `attendance_sync_submissions` (migration
`2026_12_26_124314_add_attendance_sync_support_to_attendance_tables.php`; 34 migrations = 31
application + 3 framework, 98 tables). Web `POST /attendance/sync` (`attendance.sync`) and
API `POST /api/v1/attendance/sync` (`api.v1.attendance.sync`) share `AttendanceSyncService`
and `AttendanceSyncRequest` under `can:attendance.mark`; idempotent replay returns HTTP 200
`status=replayed`, conflicts return HTTP 409 with `session_locked`, `session_changed`,
`roster_changed` or `idempotency_conflict` plus `base_revision`/`server_revision`/
`server_session` and retained conflict rows, and 422 validation failures (including missing
current academic year, ungraded section and foreign-school students) are not persisted.
Applied syncs upsert records transactionally, increment revision, cancel pending absence
alerts when absent is corrected, queue alerts after commit and audit `attendance.synced`;
conflicts audit `attendance.sync_conflict`. Unprivileged teachers must match a teacher
profile and section/subject assignment; section-wide marking is inferred from
`attendance.approve`, `attendance.lock` or `school.settings.manage`; missing tenant is 403
and unauthenticated 401. The mark page adds offline card/queue UI, live regions, conflict
notice and hidden revision fields, loading external `public/assets/attendance-offline.js`
(`localStorage` key `iems.attendance.queue.v1.<school>-<user>`, auto-flush on `online`/load,
retained conflict/failed entries with explicit discard, locked registers disabled).
OpenAPI/SDK cover 55 operations (`attendanceSync`). New `AttendanceOfflineSyncTest` **8 tests
/ 107 assertions**; updated `OpenApiSpecificationTest` 5/1831, `ClientSdkTest` 3/66 and
`PwaBaselineTest` 5/94. Full suite **384 tests / 11890 assertions** across 66 classes; 405
routes (347 web + 55 API v1 + 2 callbacks + 1 CSP report); 34 migrations, 98 tables, 83
models, 37 factories, 151 Blade views, 80 controllers, 89 permissions, 17 roles and 9
schedules unchanged; no new permissions/roles/dependencies/config/env keys. Migration
verified on SQLite fresh/rollback/re-apply and a fresh MariaDB 10.11 temporary database
dropped afterward; `pint` clean, `view:cache` compiled/cleared, strict UTF-8 scan and
`git diff --check` clean. Code commit `27d5988` was pushed to `origin/main`; passes 63-66
were verified by CI run `52077830154` on follow-up commit `58be45a` (all four jobs including
MariaDB 10.11). Limits: the queue uses `localStorage` only, is per-device/per-account, and
requires the mark page to already be open on the device because the service worker still
never caches API responses or authenticated HTML; real browser offline/PWA/service-worker
behavior requires manual verification; general offline authenticated data storage, push
notifications and a native wrapper remain outstanding. Pass 64 adds mobile-first table
patterns and overflow-derived scroll regions in §42; pass 65 adds empty-state illustrations
and the permission-filtered onboarding checklist in §43.

## 42. Mobile-first table enhancement flow (F-47, pass 64)

```mermaid
flowchart TD
    A[Page load or debounced resize calls initEnhancements: registerServiceWorker + enhanceResponsiveTables + syncScrollableRegions] --> B[For each .table-responsive wrapper]
    B --> C{Table exists and lacks data-no-mobile-table?}
    C -- no --> S[Keep plain horizontal-scroll fallback in wrapper]
    C -- yes --> D[tableHeaderLabels: first thead tr th/td labels]
    D --> E{At least two non-empty labels?}
    E -- no --> S
    E -- yes --> F[applyResponsiveTableLabels: add iems-mobile-table; copy labels to tbody/tfoot cell data-label]
    F --> G{Cell is th? / header or colspan cell?}
    G -- header/colspan or no matching label --> H[Skip cell]
    G -- label match --> I[Set data-label on cell within its own table]
    I --> J{Row has one cell spanning colspan?}
    J -- yes --> K[Add iems-mobile-empty for card-style empty row]
    J -- no --> L[Continue rows; nested tables labelled independently via closest table]
    K --> L
    H --> L
    L --> M[syncScrollableRegions: for each wrapper and its nearest table]
    M --> N{scrollWidth > clientWidth + 1?}
    N -- no --> O[Remove tabindex/role/aria-label if previously added]
    N -- yes --> P[Set tabindex=0, role=region and derive aria-label from caption, table aria-label, nearest card header or Scrollable content]
    O --> Q[CSS @media max-width 767.98px: iems-mobile-table rows stack as cards; thead visually hidden for AT; attr data-label shown; tfoot/empty rows/controls handled]
    P --> Q
    Q --> R[Non-JS/opted-out wrappers use touch scrolling, thin scrollbar and :focus-visible outline; real-device visual/keyboard/screen-reader verification manual]
```

Pass 64 implements F-47 in existing `public/assets/app.js` and `public/assets/app.css`:
`enhanceResponsiveTables()`, `applyResponsiveTableLabels()`, `tableHeaderLabels()`,
`scrollRegionLabel()` and `syncScrollableRegions()` run from `initEnhancements()` on load and
debounced resize alongside service-worker registration. The first `thead tr` labels are
copied to `tbody`/`tfoot` cell `data-label` attributes for `.table-responsive` tables without
`data-no-mobile-table` and with at least two non-empty labels; empty/`colspan` cells are
skipped, single-cell `colspan` rows are marked `iems-mobile-empty`, row lookup is scoped to
the cell's own table so nested tables are labelled independently, and only horizontally
overflowing wrappers get `tabindex="0"`/`role="region"` with a derived `aria-label`
(caption, table `aria-label`, nearest card header or `Scrollable content`), removed when
overflow ends. CSS stacks labelled rows as cards at `@media (max-width: 767.98px)`, visually
hides `thead` while keeping assistive-technology semantics, handles `tfoot`/empty rows and
controls, and adds touch scrolling, thin scrollbar and `:focus-visible` outline for
non-JS/opted-out horizontal fallback. `resources/views/academic/index.blade.php` wraps the
grading-scale table, `resources/views/results/student.blade.php` wraps the nested per-exam
detail table and `resources/views/timetable/index.blade.php` opts the weekly grid out with
`data-no-mobile-table`; all non-PDF web Blade tables are wrapped. New `ResponsiveTablesTest`
**4 tests / 302 assertions** checks mobile CSS stack/scroll/focus rules, app-script
label/empty/nested/scroll-region logic, wrapped non-PDF Blade tables with timetable opt-out,
and rendered index-page wrappers/scoped headers. Full suite **388 tests / 12192 assertions**
across 67 classes; 405 routes (347 web + 55 API v1 + 2 callbacks + 1 CSP report); 34
migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 151 Blade
views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no
schema/route/permission/role/schedule/dependency/config/env changes. `node --check
public/assets/app.js`, `pint`, `view:cache`/`view:clear`, strict UTF-8 scan and
`git diff --check` clean. Code commit `eb6ca47` was pushed to `origin/main`; passes 63-66
were verified by CI run `52077830154` on follow-up commit `58be45a` (all four jobs including
MariaDB 10.11). CSS/JS static and rendered-markup tests only: real-device visual, keyboard and
screen-reader verification of stacked tables and scroll regions remains manual.

## 43. Empty-state illustrations and onboarding checklist flow (F-48, pass 65)

```mermaid
flowchart TD
    A[School dashboard GET /dashboard as school_admin/role with school context] --> B[DashboardController::school injects SchoolOnboardingService]
    B --> C[SchoolOnboardingService::checklist: build 7 steps scoped by school_id]
    C --> D[academic_year: current academic year; academic_structure: grade + section; subjects: subject; teachers: active teacher; students: active student; fees: active fee structure; timetable: timetable session]
    D --> E[Filter steps by user->hasPermission: academic.manage / teachers.manage / students.create / finance.manage / timetable.manage]
    E --> F[Compute completed, total, rounded percent and 5%-stepped width]
    F --> G{total > 0 and completed < total?}
    G -- no --> H[visible=false; dashboard renders no onboarding card]
    G -- yes --> I[visible=true; dashboard/school renders School setup checklist card at top]
    I --> J[Accessible progress bar role=progressbar aria-label=School setup progress aria-valuenow/min/max]
    I --> K[Steps show completion icon/label; incomplete steps show safe Open link; completed steps show visually hidden complete text]
    A2[Any Blade view rendering an empty list/state] --> B2[<x-empty-state icon title message variant compact>]
    B2 --> C2[Map icon to decorative variant or use explicit variant]
    C2 --> D2[partials/empty-illustration renders inline SVG: wrapper aria-hidden=true; SVG role=presentation focusable=false aria-hidden=true; no inline styles]
    D2 --> E2[public/assets/app.css styles illustration/title/message/action/compact and onboarding card/steps/progress]
    E2 --> F2[122 migrated usages across 90 Blade views; no legacy div.empty-state markup; static/rendered-markup tests only, real browser/device visual/keyboard/AT verification manual]
```

Pass 65 implements F-48 without schema, route, permission, role, schedule, dependency, config or
env changes. New anonymous `resources/views/components/empty-state.blade.php`
(`icon`, `title`, `message`, `variant`, `compact` props) renders the shared inline SVG partial
`resources/views/partials/empty-illustration.blade.php` with 10 decorative variants
(`students`, `calendar`, `finance`, `exams`, `courses`, `messages`, `platform`, `security`,
`library`, `generic`) and maps common Bootstrap icon names to variants; the wrapper is
`aria-hidden="true"` and the SVG uses `role="presentation"`, `focusable="false"`,
`aria-hidden="true"` and no inline styles. All 122 legacy `<div class="empty-state">` blocks
across 90 Blade views were migrated to `<x-empty-state>`; no raw legacy empty-state markup
remains. `public/assets/app.css` adds empty-state illustration/title/message/action/compact,
compact table/list-group sizing and onboarding checklist card/step/progress styles (no inline
styles; CSP unchanged). New `SchoolOnboardingService::checklist(School $school, User $user)`
returns a school-scoped, permission-filtered 7-step setup checklist (current academic year,
grades and sections, subjects, active teacher, active student, active fee structure, timetable
session) with `visible` (`total > 0 && completed < total`), `completed`, `total`, rounded
`percent`, 5%-stepped progress `width` and safe step data; permission filtering uses existing
`academic.manage`/`teachers.manage`/`students.create`/`finance.manage`/`timetable.manage`.
`DashboardController::school()` passes `$onboardingChecklist` to `dashboard/school.blade.php`,
which renders the card at the top only when visible with a `role="progressbar"` labelled
`School setup progress` (`aria-valuenow`/min/max), completion icons, visually hidden
complete/action labels and `Open` action links only for incomplete steps; roles without
accessible steps (`principal`) or with all visible steps complete see no card. New
`OnboardingAndEmptyStatesTest` **4 tests / 267 assertions** covers service checklist
completion, inactive-record exclusion, cross-school isolation, progress and hiding when
complete, permission-aware school dashboard rendering/hiding (`school_admin` 7 steps,
`finance_officer` fee step only, `principal` none), representative illustrated empty states
with accessible hidden SVG and no inline styles, static all-view `<x-empty-state>` usage with
no legacy markup, and accessible rendering of all 10 SVG variants. Full suite **392 tests /
12467 assertions** across 68 classes; 405 routes (347 web + 55 API v1 + 2 callbacks + 1 CSP
report); 34 migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 153
Blade views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no
schema/route/permission/role/schedule/dependency/config/env changes. `vendor/bin/pint --dirty
--format agent`, `view:cache`/`view:clear`, strict UTF-8 scan and `git diff --check` clean. Code
commit `65ce53e` was pushed to `origin/main`; passes 63-66 were verified by CI run `52077830154`
on follow-up commit `58be45a` (all four jobs including MariaDB 10.11). Static/rendered-markup
tests only: real browser/device visual, keyboard and assistive-technology verification of
empty-state illustrations and the onboarding checklist remains manual.

## 44. Bulk actions for marks, attendance and invoices flow (F-49, pass 66)

```mermaid
flowchart TD
    A[Editable exam marks form or unlocked attendance register] --> B[data-bulk-form + data-bulk-kind; live count/status regions; labelled checkboxes; bulkSelection excludes disabled]
    B --> C{Selected rows?}
    C -- no --> D[Master unchecked; count 0; action/submit disabled]
    C -- yes --> E[Master indeterminate/checked; count text; action/submit enabled]
    E --> F{Bulk kind}
    F -- marks --> G[Set score: validate numeric range with data-bulk-max/setCustomValidity; stage value in checked rows and clear Absent]
    F -- marks --> H[Mark absent: stage absent with blank marks; no separate Clear action]
    G --> I[Existing Save marks POST exams.marks.store persists staged values]
    H --> I
    F -- attendance --> J[Apply status from statusOptions or Clear remarks; stage radios/remarks and dispatch input/change so offline capture tracks edits]
    J --> K[Existing attendance save or attendance.sync/offline queue persists values; data-mark-all scoped to closest form]
    F -- invoices --> L[finance.manage bulk due-date form with confirm; select unpaid/partial invoice_ids[] and today-or-later due_date]
    L --> M[POST /finance/invoices/bulk finance.invoices.bulk can:finance.manage]
    M --> N{Validate 1-200 distinct same-school ids + due_date >= today?}
    N -- no --> O[Validation error; no changes]
    N -- yes --> P{All selected invoices unpaid/partial?}
    P -- no --> O
    P -- yes --> Q[Transactional update of due_date only for selected invoices; balances/statuses untouched]
    Q --> R[Audit finance.invoices_bulk_due_date_updated; redirect back with success]
    S[Published/locked exam or locked attendance register] --> T[Bulk controls hidden; save/persistence remains gated as before]
```

Pass 66 implements F-49 without schema, migration, model, factory, permission, role, schedule,
dependency, config or env changes. Exam marks (`resources/views/exams/show.blade.php`) and
attendance (`resources/views/attendance/mark.blade.php`) wrap their existing save forms with
`data-bulk-form`/`data-bulk-kind`, live selection count/status regions, selection-aware
toolbars and labelled per-student checkboxes only when `$canEditMarks`/`exams.marks` or the
attendance register is unlocked; published/locked registers hide the bulk controls. Marks
stage Set score (helper score input with `step="any"`, range validation via `data-bulk-max` and
`setCustomValidity`; clears Absent) or Mark absent (stages absent with blank marks; blank
marks are already absent on save, so there is no misleading Clear action), and existing
`exams.marks.store` persists. Attendance stages Apply status (`$statusOptions`) or Clear
remarks; `data-mark-all` is scoped to the closest form and dispatches `change` events on
matched status radios so offline capture still tracks edits, and existing save/offline-sync
persistence is unchanged. The invoice register (`resources/views/finance/invoices/index.blade.php`)
adds a `finance.manage` bulk due-date form (`data-confirm`, select-all + `invoice_ids[]`,
required today-or-later date, submit disabled until selection; paid/cancelled checkboxes
disabled) posting to new web route `POST /finance/invoices/bulk` (`finance.invoices.bulk`,
`can:finance.manage`) handled by `Finance\InvoiceController@bulkUpdate`, which validates 1-200
distinct tenant-scoped IDs and a today-or-later `due_date`, rejects any selection containing
a non-`unpaid`/`partial` invoice atomically with a validation error, updates only `due_date`
inside a transaction, audits `finance.invoices_bulk_due_date_updated` with IDs/numbers/new date
and redirects back with success; balances/statuses never change. `public/assets/app.js` adds
`bulkSelection()` (excludes disabled checkboxes), `selectedBulkInputs()`, `selectedBulkRows()`,
`announceBulkStatus()`, `updateBulkFormState()`, `handleBulkAction()` and change/input/click/
init wiring; `public/assets/app.css` adds `.iems-bulk-toolbar` styles (no inline styles; CSP
unchanged). New `BulkActionsTest` **4 tests / 73 assertions** covers invoice bulk due-date
updates/permissions/tenant isolation/validation/audit, rendered controls on editable
marks/unlocked attendance/finance-manage invoice registers, locked/published hiding, disabled
paid-invoice checkbox and static JS/CSS hooks. Full suite **396 tests / 12550 assertions**
across 69 classes; 406 routes (348 web + 55 API v1 + 2 callbacks + 1 CSP report); 34
migrations (31 application + 3 framework), 98 tables, 83 models, 37 factories, 153 Blade
views, 80 controllers, 89 permissions, 17 roles and 9 schedules unchanged; no API v1/OpenAPI/
SDK change (still 55 operations). `vendor/bin/pint --dirty --format agent`, `node --check
public/assets/app.js`, `view:cache`/`view:clear`, strict UTF-8 scan and `git diff --check`
clean. Automated local Chrome (CDP) verification exercised marks staging + save persistence,
attendance staging controls and invoice bulk due-date update + persistence against the local
seeded demo database, restoring the baseline afterward; attendance save persistence was
covered by automated tests because the local demo database had pending pass 63 attendance-sync
migrations; physical-device/touch and actual screen-reader verification remain manual. Code
commit `0238a40`; passes 63-66 are pushed to `origin/main`; follow-up CI fix commit `58be45a`
(explicit `2019/2020` inactive year in `OnboardingAndEmptyStatesTest`) and CI run `52077830154`
on `58be45a` passed all four jobs including MariaDB 10.11, covering pass 66 (prior verified
pass 62 run `51948576654` on commit `6cb7415`).

## 45. Dark mode theme bootstrap, toggle and chart refresh flow (F-50, pass 67)

```mermaid
flowchart TD
    A[Request HTML layout] --> B[Load external assets/theme.js synchronously via partials/theme-init before app.css]
    B --> C{localStorage iems.theme is light or dark?}
    C -- yes --> D[Apply stored theme to html data-bs-theme before paint]
    C -- no --> E[Resolve prefers-color-scheme light/dark]
    E --> D
    D --> F[Sync meta theme-color: dark #0e1621 / light #0f2b46; update data-theme-toggle aria-label/title and data-theme-icon sun/moon]
    F --> G[Load app.css: light/dark custom properties, dark Bootstrap palette, legacy utility overrides, white-panel exceptions]
    G --> H[User activates data-theme-toggle by click, Enter or Space]
    H --> I[window.IemsTheme.toggle/set updates localStorage iems.theme and html data-bs-theme]
    I --> F
    J[System prefers-color-scheme changes or cross-tab storage event] --> K[No stored override follows system; theme re-resolves and syncs meta/toggles]
    K --> F
    F --> L[dispatch iems:themechange]
    L --> M[configureCharts/refreshCharts: Chart.js defaults and existing instances read CSS chart tokens; CHART_COLOR_TOKENS maps dataset literals in all 8 chart views]
    N[Parent results SVG performance chart] --> O[iems-svg-chart-label/track/good/bad CSS classes follow theme tokens]
    P[Offline page public/offline.html script-free] --> Q[color-scheme: light dark + prefers-color-scheme dark fallback variables; stays style-attribute-free]
    R[Print] --> S[Print light token overrides]
    T[public/sw.js CACHE_NAME = CACHE_PREFIX + v2] --> U[Precache offline.html, manifest, app.css, app.js, theme.js, PWA icons, Bootstrap CSS]
```

Pass 67 implements F-50 without schema, migration, model, factory, route, permission, role,
schedule, dependency, config or env changes. `public/assets/theme.js` is an external
CSP-safe script loaded synchronously before CSS through
`resources/views/partials/theme-init.blade.php` in all 7 HTML layouts (`layouts/app`,
`auth/login`, `auth/two-factor`, `public/home`, `public/school`, `public/verify`,
`errors/layout`), resolving stored `localStorage` key `iems.theme` (`light`/`dark`) or system
`prefers-color-scheme` into `html[data-bs-theme]` before paint, following live system-theme
and cross-tab `storage` events, syncing `meta[name="theme-color"]` and accessible
`data-theme-toggle` labels/tooltips/decorative sun-moon icons, dispatching
`iems:themechange` and exposing `window.IemsTheme` (`storageKey`, `get`, `set`, `toggle`,
`chartPalette`, `chartColor`, `configureCharts`, `refreshCharts`).
`resources/views/partials/theme-toggle.blade.php` renders the shared button markup with
no inline handlers/styles; three public/error layouts now load the existing local
`bootstrap-icons.min.css` so toggle icons render. `public/assets/app.css` is refactored
around light/dark custom properties with dark Bootstrap palette variables, legacy utility
overrides (`.bg-white`, `.bg-light`, `.text-bg-light`, `.table-light`, `.btn-light`/
`.btn-dark`, outline buttons, alerts, `.input-group-text`, hero/school-hero variants),
white-panel exceptions (`.qr-panel.bg-white`, `.library-label .bg-white`,
`.school-hero .bg-white`), a system-dark `@media (prefers-color-scheme: dark)` fallback
matching the explicit dark tokens, offline dark fallback and print light overrides. The
parent results SVG performance chart (`resources/views/portal/parent/results.blade.php`) uses
`iems-svg-chart-label`/`track`/`good`/`bad` classes instead of hard-coded fills. Chart.js
defaults and existing instances refresh on theme changes from CSS chart tokens, with
`CHART_COLOR_TOKENS` mapping every chart colour literal in all 8 Chart.js views.
`public/sw.js` bumps the static cache to `CACHE_PREFIX + 'v2'` and precaches
`assets/theme.js`; `public/offline.html` adds `color-scheme: light dark` while remaining
script-free and style-attribute-free. New `DarkModeTest` **5 tests / 229 assertions**;
`AccessibilityTest` **18 tests / 2023 assertions** (dark WCAG AA contrast checks);
`PwaBaselineTest` **5 tests / 99 assertions** (cache v2/precache/theme syntax). Full suite
**402 tests / 12922 assertions** across 70 classes; 406 routes (348 web + 55 API v1 + 2
callbacks + 1 CSP report); 34 migrations (31 application + 3 framework), 98 tables, 83
models, 37 factories, 155 Blade views (was 153), 80 controllers, 89 permissions, 17 roles and
9 schedules unchanged; no API v1/OpenAPI/SDK change (still 55 operations). `vendor/bin/pint
--dirty --format agent`, `node --check public/assets/theme.js`, `public/assets/app.js`,
`public/sw.js`, `view:cache`/`view:clear` and `git diff --check` clean. Automated local Chrome (CDP)
verification covered light/dark tokens, toggle label/icon/meta updates, stored and
system-theme persistence, offline dark CSS, public/auth/error/parent-portal dark pages,
parent SVG chart, synthetic Chart.js defaults/instance refresh round-trip, keyboard
activation, contrast and 375 px overflow against the local demo database, restoring the
pre-verification baseline; physical-device and actual screen-reader verification remain
manual. Pass 67 code commit `bacddfa` is pushed to `origin/main` and CI run `52085426243` on
commit `ffb8cb8` passed all four jobs including MariaDB 10.11 (prior verified CI run
`52077830154` on `58be45a` passed all four jobs for pass 66).

## 46. Queue PDF export generation, download and pruning flow (F-42, pass 68)

```mermaid
flowchart TD
    A[Staff results page or analytics student dashboard] --> B[POST /results/students/{student}/pdf-exports - can:results.view]
    C[Parent results page] --> D[POST /portal/parent/children/{student}/pdf-exports - authorizeChild]
    B --> E{Validate type report_card|transcript and optional school-scoped year/term}
    E -- invalid/mismatched filter --> F[404 / validation failure]
    E -- valid --> G[PdfExportService::queue]
    D --> H[Force type report_card - posted type ignored]
    H --> G
    G --> I[Create pdf_exports row: status=queued, safe filename report-card|transcript-{student_number}.pdf, params JSON]
    I --> J[Audit pdf_export.queued; dispatch GeneratePdfExportJob - tries=1, timeout=300]
    J --> K{Queue worker running}
    K -- no worker --> L[Row remains queued; panel shows refresh/worker note]
    K -- php artisan queue:work or sync in tests --> M[Job handle -> PdfExportService::generate]
    M --> N[Mark processing; build shared reportCardData/transcriptData; DomPDF render A4]
    N --> O{Generation successful}
    O -- yes --> P[Store private local disk pdf-exports/{school_id}/{Ymd}/{uuid}.pdf; status=completed; completed_at; expires_at=+24h; audit pdf_export.completed]
    O -- no or timeout --> Q[Delete partial file; status=failed; path=null; error capped 500 chars; expires_at=+24h; audit pdf_export.failed]
    P --> R[Owner opens GET /pdf-exports/{pdfExport}/download - pdf-exports.download]
    R --> S{Same user + tenant + completed + unexpired + file exists}
    S -- yes --> T[Stream file as application/pdf with stored filename]
    S -- no --> U[404 not downloadable]
    Q --> V[Panel shows failed status and error; no Download link]
    P --> W[Panel lists latest 10 recentFor exports for user/student with status/expiry]
    X[Daily 02:40 pdf-exports:prune --dry-run optional] --> Y[Delete rows where expires_at <= now or stale >24h unfinished; delete stored files; audit system.pdf_exports_pruned]
    Y --> Z[Legacy synchronous results.report-card / results.transcript / portal.parent.report-card and small receipt/label/attendance PDFs remain unchanged]
```

Pass 68 implements F-42 for report cards and transcripts only. Staff route
`POST /results/students/{student}/pdf-exports` (`results.pdf-exports.store`,
`can:results.view`) validates `type` in `PdfExport::TYPES` plus optional year/term filters
(404 on invalid/mismatched school-scoped periods); parent route
`POST /portal/parent/children/{student}/pdf-exports` (`portal.parent.pdf-exports.store`)
authorizes the linked child and always queues `report_card`, ignoring any posted `type` so
parents cannot request transcripts. `PdfExportService::queue()` stores a `pdf_exports` row
with a safe filename (`report-card-{student_number}.pdf` /
`transcript-{student_number}.pdf`, fallback `student-{id}`), audits `pdf_export.queued` and
dispatches `GeneratePdfExportJob` (`$tries = 1`, `$timeout = 300`). `generate()` renders
through the shared `reportCardData()`/`transcriptData()` builders with DomPDF to the private
`local` disk at `pdf-exports/{school_id}/{Ymd}/{uuid}.pdf`, marks `completed` with
`completed_at` and a 24-hour `expires_at` and audits `pdf_export.completed`; failures delete
partial files, store the error (500-char cap), mark `failed`, set a 24-hour expiry and audit
`pdf_export.failed`, while the job's `failed()` handler marks unexpected failures/timeouts
failed. `PdfExportController@download` (`GET /pdf-exports/{pdfExport}/download`,
`pdf-exports.download`) serves only the owning user's same-school completed, unexpired,
existing files; queued/failed/expired records or other users/schools get 404. The PDF
downloads panel (`resources/views/partials/pdf-exports.blade.php`) shows type, requested
time, status badge, error, Download button, 24-hour expiry note and a queued/processing
refresh/worker note on staff results, parent results and the analytics student dashboard;
legacy synchronous `results.report-card`, `results.transcript` and
`portal.parent.report-card` routes remain, as do synchronous finance receipts, library label
sheets and attendance report PDFs. `pdf-exports:prune {--dry-run}` runs daily at 02:40 with
`withoutOverlapping()` (10 schedules), removes expired records/files and stale never-finished
records older than 24 hours, audits `system.pdf_exports_pruned` when records are removed and
reports exact dry-run/real counts (local `--dry-run` reported 0/0). New `PdfExportTest` **7
tests / 106 assertions**; full suite **409 tests / 13033 assertions** across 71 classes;
409 routes (351 web + 55 API v1 + 2 callbacks + 1 CSP report); 35 migrations (32 application
+ 3 framework), 99 tables, 84 models, 38 factories, 156 Blade views, 81 controllers, 89
permissions, 17 roles and 10 schedules; no new permissions/roles/dependencies/config/env keys
and no API v1/OpenAPI/SDK change (still 55 operations). Queued PDFs require a running queue
worker (`php artisan queue:work`); tests use `QUEUE_CONNECTION=sync`/`Queue::fake()` and
`Storage::fake`; no manual real-browser click-through or real database-queue worker
end-to-end generation was performed for pass 68; CI run `52098582400` on commit `9e41cd1`
passed all four jobs including MariaDB 10.11 (latest verified CI run `52085426243` on
`ffb8cb8` passed all four jobs including MariaDB 10.11 for pass 67).

## 47. Second demo school seeding and transcript roster export flow (pass 69)

```mermaid
flowchart TD
    A[Local operator: php artisan db:seed --class=AbadirSecondarySchoolSeeder or AbokerSecondarySchoolSeeder] --> B{app()->isProduction?}
    B -- yes --> C[Refuse: production guard]
    B -- no --> D[updateOrCreate school, platform admin, school users, students/guardians/staff, courses/exams/finance/attendance/timetable/library/announcements]
    D --> E[SeedsAnalyticsDemoData: matching 2025/2026 Terms 1-3 + 2026/2027 Terms 1-3, historical active enrollments, published exams/marks, attendance registers incl. 2026-12-21..23, historical LMS course/quizzes and promotions]
    E --> F[Idempotent local fixture; not in DatabaseSeeder]
    G[Staff GET /results with year/term/grade/section/search filters] --> H[Export Excel / Export PDF links preserve filters]
    H --> I[GET /results/roster/export - results.roster.export, can:results.view, throttle:exports, format=xlsx|pdf default xlsx]
    I --> J{Same-school valid year/term and known format?}
    J -- no --> K[404]
    J -- yes --> L[ResultController@exportRoster shares filteredStudentsQuery with index]
    L --> M[ResultService::rosterRows: all filtered active students, published-result readiness, batched attendance rates]
    M --> N{format}
    N -- xlsx --> O[XlsxWriterService: ZipArchive single-sheet inline-string workbook with bold/frozen header]
    N -- pdf --> P[DomPDF landscape results/pdf/roster: school/filter header, summary cards, readiness badges, empty state]
    O --> Q[Download roster.xlsx]
    P --> R[Download roster.pdf]
```

- Both demo seeders are local-only, production-guarded, idempotent manual fixtures sharing
  `SeedsAnalyticsDemoData`; they are not wired into `DatabaseSeeder` and refuse in production.
  Abadir (`ABADIR`/`Abadir@Demo2026`) and Aboker (`ABOKER`/`Aboker@Demo2026`) have matching
  term names for cross-school comparison, regression and M&E data.
- Roster export reuses every Results-index filter over all matching active students and is
  synchronous (no queue worker). Foreign/invalid year/term IDs and unknown formats return 404;
  users without `results.view` are denied. New `ResultRosterExportTest` **5 tests / 69
  assertions**, `DemoSchoolSeedersTest` **2 tests / 90 assertions**, expanded
  `AttendanceAnalysisTest` **8 tests / 183 assertions** (daily/weekly/monthly/custom PDFs);
  full suite **417 tests / 13231 assertions** across 73 classes; 410 routes (352 web + 55 API
  v1 + 2 callbacks + 1 CSP report); 35 migrations (32 application + 3 framework), 99 tables,
  84 models, 38 factories, 157 Blade views, 81 controllers, 89 permissions, 17 roles and 10
  schedules; no schema/permission/role/dependency/config/env or API v1/OpenAPI/SDK change.
  Local MariaDB seeding ran for both schools; `pint --dirty`, `view:cache`/`view:clear` and
  `git diff --check` clean; no JS/assets changed. Pass 69 CI run `52752073745` on commit
  `5df1723` (code commit `4f96dac`) passed all four jobs including MariaDB 10.11; manual
  Excel/LibreOffice visual review of XLSX workbooks and manual roster PDF
  visual/accessibility review remain outstanding.

## 48. Custom report export formats flow (pass 70)

```mermaid
flowchart TD
    A[Saved custom report preview or /reports/custom index] --> B[Export actions: CSV unchanged + Excel XLSX / PDF / HTML options]
    B --> C[GET /reports/custom/{definition}/export?format=csv|xlsx|pdf|html - reports.custom.export, reports.export + throttle:exports]
    C --> D{Definition in current school and reports.export allowed?}
    D -- no --> E[403 or 404 cross-school]
    D -- yes --> F[ReportDefinitionController@export validates/normalizes format: empty -> csv]
    F --> G{Known format?}
    G -- no --> H[404]
    G -- csv --> I[ReportBuilderService streamed CSV response unchanged]
    G -- xlsx --> J[exportRows lazy generator + XlsxWriterService::build single-sheet inline strings, bold/frozen header]
    G -- pdf --> K[documentData + DomPDF A4 landscape reports/custom/pdf/export.blade.php]
    G -- html --> L[documentData + standalone self-contained text/html charset UTF-8 attachment from same template]
    J --> M[Download slug-date.xlsx]
    K --> N[Download slug-date.pdf]
    L --> O[Download slug-date.html]
    P[Snapshots and scheduled delivery] --> Q[Remain CSV-only]
```

- `ReportBuilderService` adds `EXPORT_FORMATS = ['csv', 'xlsx', 'pdf', 'html']`, injects
  `XlsxWriterService`, makes `download()` format-aware and adds `exportRows()` and
  `documentData()`. Unknown formats, foreign definitions and users without `reports.export`
  are refused (404/403); the existing route, permission and `throttle:exports` are unchanged.
- The shared template provides school/report/filter/row-count metadata, semantic
  `scope="col"`/`scope="row"` headers, an empty state, `@page` margins, page-break
  protection, repeating `thead` and a data-protection footer. XLSX/PDF/HTML outputs are
  structurally/markup tested only; manual Excel/LibreOffice/Google Sheets and PDF/HTML
  visual/accessibility review remains outstanding (K-67).
- `CustomReportBuilderTest` extended to **5 tests / 292
  assertions** (new pass 70 test **1 test / 64 assertions**); full
  suite **418 tests / 13298 assertions** across 73 classes; 410 routes
  unchanged (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 35 migrations, 99 tables, 84
  models, 38 factories, 158 Blade views (was 157), 81 controllers, 89 permissions, 17 roles
  and 10 schedules; no schema/permission/role/dependency/config/env or API v1/OpenAPI/SDK
  change; no JS/assets changed. `pint --dirty`, `view:cache`/`view:clear` and
  `git diff --check` clean; pass 70 CI run `52836667699` on commit `e1666d3` (code commit `cadfbff`) passed all four jobs including MariaDB 10.11.

## 49. Custom report snapshot and scheduled-delivery formats flow (pass 71)

```mermaid
flowchart TD
    A[/reports/custom builder form] --> B[snapshot_format select: csv default, xlsx, pdf, html]
    B --> C[POST/PUT /reports/custom - reports.custom; nullable Rule::in SNAPSHOT_FORMATS]
    C --> D{snapshot_format provided?}
    D -- no/blank --> E[Keep existing definition format; csv on create]
    D -- yes --> F[Validate csv|xlsx|pdf|html else 422]
    E --> G[Persist report_definitions.snapshot_format + audit definition_created/updated]
    F --> G
    G --> H{Type, filters or snapshot format changed?}
    H -- yes --> I[Clear stale snapshot and delivery state + snapshot_cleared audit; old snapshot download 404]
    H -- no --> J[Preserve snapshot; name/schedule-only updates keep it]
    I --> K[POST /reports/custom/{definition}/snapshot - reports.custom.snapshot, reports.export]
    J --> K
    K --> L[ReportDefinitionController::snapshot -> ReportBuilderService::generateSnapshot]
    L --> M{snapshotFormat}
    M -- csv --> N[writeCsv unchanged -> reports/{school_id}/definition-{id}.csv]
    M -- xlsx --> O[exportRows lazy count + XlsxWriterService::build single-sheet inline strings]
    M -- pdf --> P[documentData + DomPDF A4 landscape reports/custom/pdf/export.blade.php]
    M -- html --> Q[documentData + standalone template output]
    N --> R[report.snapshot_generated audit with format]
    O --> R
    P --> R
    Q --> R
    R --> S[GET /reports/custom/{definition}/snapshot - formatMeta extension/MIME/filename]
    R --> T[reports:run-scheduled daily 02:45 withoutOverlapping]
    T --> U{delivery configured?}
    U -- email --> V[ReportDeliveryService attachment name/MIME from formatMeta + body Format label]
    V --> W[SchoolNotificationMail/EmailManager/EmailNotifier/SendEmailJob optional attachmentMime default text/csv, preserved on retry]
    U -- offsite --> X[Upload snapshot file in selected format + .sha256 sidecar to REPORT_OFFSITE_DISK]
    U -- none --> Y[Manual snapshots remain local only]
```

- Migration `2026_12_31_040356_add_snapshot_format_to_report_definitions_table.php` adds
  `report_definitions.snapshot_format` (`string(10)`, default `csv`, after `schedule`; 36
  migrations = 33 application + 3 framework, 99 tables), applied, rolled back with
  `--step=1` and re-applied on local MariaDB. CSV defaults and legacy/unknown values fall
  back to CSV; changing type, filters or snapshot format clears stale snapshot and delivery
  state (delivery-only changes reset delivery state); snapshot downloads and scheduled
  email/off-site artifacts use the configured extension/MIME and `.sha256` sidecar.
- `CustomReportBuilderTest` extended to **6 tests / 370 assertions** (new pass 71 test **1
  test / 78 assertions**) and `ReportDeliveryTest` to **4 tests / 152 assertions** (new pass
  71 test **1 test / 19 assertions**); full suite **420 tests / 13396 assertions** across 73
  classes; 410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report) unchanged, 36
  migrations, 99 tables, 84 models, 38 factories, 158 Blade views, 81 controllers, 89
  permissions, 17 roles and 10 schedules unchanged; no route/permission/role/schedule/
  dependency/config/env or API v1/OpenAPI/SDK change (still 55 operations), no JS/assets
  changed. `pint --dirty --format agent`, `view:cache`/`view:clear` and `git diff --check`
  clean; pass 71 CI run `52901932091` on commit `f1f98b0` (code commit `3e7c943`) passed all four jobs including MariaDB 10.11; manual Excel/LibreOffice/
  Google Sheets/PDF/HTML review and live SMTP/off-site/queue-worker verification of formatted
  snapshot delivery remain outstanding (K-68).

## 50. Additional custom report data sources flow (pass 72)

```mermaid
flowchart TD
    A[/reports/custom builder form] --> B{Report type}
    B -- library --> C[Library title select + Loan status select + shared date range]
    B -- staff_attendance --> D[Staff select + Attendance status select + shared date range]
    B -- staff_leave --> E[Staff select + Leave type select + Leave status select + shared date range]
    B -- students/attendance/finance/results --> F[Existing form controls unchanged]
    C --> G[POST/PUT /reports/custom - reports.custom]
    D --> G
    E --> G
    F --> G
    G --> H{Type-specific filterRules}
    H -- disallowed key --> I[Drop key from stored JSON filters]
    H -- academic_year_id/grade_level_id/section_id --> J[Allowed only for students/attendance/finance/results]
    H -- library ID/status --> K[School-scoped library_titles + loan_status in borrowed|returned|lost]
    H -- staff ID/attendance status --> L[School-scoped staff + present|late|half_day|on_leave|absent]
    H -- staff leave type/status --> M[School-scoped staff + leave type/status values]
    H -- date range --> N{date_from and date_to}
    N -- date_to < date_from --> O[422 validation error]
    N -- valid --> P[Inclusive dates; leave overlaps end_date >= date_from and start_date <= date_to]
    I --> Q[normalizeFilters keeps library_title_id/staff_id as integers]
    K --> Q
    L --> Q
    M --> Q
    J --> Q
    P --> Q
    Q --> R[filterOptions loads school-scoped libraryTitles and staff]
    R --> S[Preview / CSV / XLSX / PDF / HTML export / snapshot / scheduled delivery]
    S --> T{Selected type query}
    T -- library --> U[School-scoped loans + same-school student/copy/title; columns Student number, Student, Title, Barcode, Borrowed, Due, Returned, Status, Fine, Renewals, Accrued fine days]
    T -- staff_attendance --> V[School-scoped records + same-school staff; columns Date, Employee number, Staff, Department, Position, Status, Remarks]
    T -- staff_leave --> W[School-scoped records + same-school staff/approver; columns Employee number, Staff, Department, Leave type, Start date, End date, Days, Status, Reason, Approved by]
```

- `App\Models\ReportDefinition::TYPES` adds `library` (Library circulation),
  `staff_attendance` (Staff attendance) and `staff_leave` (Staff leave) beside the existing
  `students`, `attendance`, `finance` and `results` types with no schema migration.
- `ReportBuilderService` adds `LOAN_STATUSES`, `STAFF_ATTENDANCE_STATUSES`, `LEAVE_TYPES`,
  `LEAVE_STATUSES` and `DATE_RANGE_TYPES`; `FILTER_KEYS` adds the new type-specific keys;
  `filterRules()` applies shared academic-year/grade/section and date-range validation only
  where allowed, validates school-scoped `library_titles`/`staff` IDs and status/type values,
  and enforces `date_to >= date_from`; `normalizeFilters()` keeps the new IDs as integers;
  `filterOptions()` adds school-scoped `libraryTitles` and `staff`; `describeFilters()` adds
  human-readable lines; new school-scoped queries/columns/rows cover loans, staff attendance
  and staff leave (leave days use `days()` and date filtering matches overlapping records).
- `ReportDefinitionController` passes the new option maps; `resources/views/reports/custom/index.blade.php`
  moves date-range inputs into a shared labelled row and adds accessible library/staff
  selectors plus updated subtitle/help text. All existing preview/export/snapshot/delivery
  paths reuse the new rows/columns; cross-school IDs fail validation (422) and foreign
  definitions remain 404.
- `CustomReportBuilderTest` extended to **7 tests / 488 assertions** (new pass 72 test **1
  test / 118 assertions**); full suite **421 tests / 13520 assertions** across 73 classes;
  410 routes (352 web + 55 API v1 + 2 callbacks + 1 CSP report), 36 migrations (33
  application + 3 framework), 99 tables, 84 models, 38 factories, 158 Blade views, 81
  controllers, 89 permissions, 17 roles and 10 schedules unchanged; no route/permission/
  role/schedule/migration/dependency/config/env or API v1/OpenAPI/SDK change (still 55
  operations), no JS/assets changed. `pint --dirty --format agent`, `view:cache`/`view:clear`
  and `git diff --check` clean; pass 72 CI run `52954576878` on commit `f6b9908` (code commit
  `88048bb`) passed all four jobs including MariaDB 10.11;
  manual Excel/LibreOffice/Google Sheets/PDF/HTML review and live SMTP/off-site/queue-worker
  verification remain outstanding (K-67/K-68).

## Promotion certificates, timetable PDFs and exam mark corrections (passes 73-75)

```mermaid
flowchart LR
    subgraph Promotion certificates (pass 73)
        A[Published results + applied promotion decision] --> B[POST /certificates/promotion/{student} or /promotion/bulk]
        B --> C[CertificateService find-or-create promotion certificate with meta snapshot]
        C --> D[GET /certificates/{certificate}/pdf + public verification]
    end
    subgraph Timetable PDFs (pass 74)
        E[Staff or linked parent] --> F[GET /timetable/pdf or /portal/parent/children/{student}/timetable/pdf]
        F --> G[TimetableService::grid + Teacher::titledName]
        G --> H[Landscape A4 PDF with header, grid, student copy and title legend]
    end
    subgraph Exam mark corrections (pass 75)
        I[Authorised user with exams.correct] --> J[POST /exams/{exam}/marks/correct on published/locked exam]
        J --> K{Reason 5-1000 chars, changed value, valid mark/absence}
        K -- invalid --> L[422 validation error]
        K -- valid --> M[Transaction: update mark + exam_mark_corrections row + result_approvals corrected + audit exam.mark_corrected]
    end
```

- Pass 73: `CertificateService` auto-populates promotion certificates from published
  results and an applied promotion decision (average/rank snapshot in JSON `meta`, no
  migration); duplicate requests reuse existing certificates, missing eligibility returns a
  validation error, single/bulk issuance and PDF download are permission/tenant guarded.
  `CertificatePromotionTest` 3/56; CI run `52963182963` on `6ff2202`.
- Pass 74: `teachers.marital_status` (nullable `unmarried|married`, migration
  `2026_12_31_123023_add_marital_status_to_teachers_table.php`) drives `Teacher::titledName()`
  (`Mr.` male, `Mrs.` married female, `Miss` unmarried/unspecified female); shared
  `TimetableService::grid()` feeds staff and linked-parent landscape A4 PDF endpoints with
  school header, academic year, class/section, student-copy metadata, weekly grid and title
  legend. `TimetablePdfTest` 3/32; CI run `53011050779` on `3eec405`.
- Pass 75: migration `2026_12_31_183131_create_exam_mark_corrections_table.php` adds
  `exam_mark_corrections`; new `exams.correct` permission guards `POST /exams/{exam}/marks/correct`
  (`exams.marks.correct`). Corrections are allowed only for published/locked exams, require
  an existing mark, a reason, a changed value and valid bounded mark/absence; normal mark
  editing remains blocked after publication. Transactionally writes correction history,
  updates `exam_marks`, appends a `corrected` `result_approvals` entry and audits
  `exam.mark_corrected` with old/new values; exam detail view renders the correction form
  and history. `ExamMarkCorrectionTest` 4/53; full suite 433/13795 across 76 classes,
  416 routes (358 web + 55 API v1 + 2 callbacks + 1 CSP report), 38 migrations (35
  application + 3 framework), 100 tables, 85 models, 39 factories, 160 Blade views, 81
  controllers, 90 permissions, 17 roles and 10 schedules.

## Student registration forms, transfers and re-admission (pass 76)

```mermaid
flowchart LR
    A[Student profile] --> B[GET /students/{student}/registration-form]
    B --> C[Printable registration form: personal, sociodemographic, guardians, academic, enrolment history, signatures]
    D[Authorised staff with students.edit] --> E[POST /students/{student}/transfer]
    E --> F{Active student and enrolment, valid date, destination, reason}
    F -- invalid --> G[422 validation error]
    F -- valid --> H[Transaction: enrolment transferred/left_on, student transferred, portal account suspended, student_transfers row, audit student.transferred]
    I[Record enrolment for transferred student] --> J[student_readmissions row + status active + portal account reactivated + audit student.readmitted]
```

- Pass 76: migration `2026_12_31_184800_create_student_readmissions_and_extend_transfers.php`
  adds `student_transfers.destination_school` and `student_readmissions`; new
  `StudentTransfer`/`StudentReadmission` models/factories and `Student::transfers()`/
  `readmissions()`. `registrationForm()` renders the printable full registration record;
  `transfer()` closes active enrolment, suspends portal access, records history and audits
  `student.transferred`; `storeEnrollment()` records re-admissions with optional
  `re_admission_reason`, restores active status/account and audits `student.readmitted`.
  Student profile exposes the form link, transfer form, transfer history and re-admission
  history. `StudentRegistrationAndTransferTest` 4/66; full suite 437/13873 across 77
  classes, 418 routes (360 web + 55 API v1 + 2 callbacks + 1 CSP report), 39 migrations
  (36 application + 3 framework), 101 tables, 87 models, 41 factories, 161 Blade views,
  81 controllers, 90 permissions, 17 roles and 10 schedules.

## Certificate lifecycle, reissues and student ID PDFs (pass 77)

```mermaid
flowchart LR
    A[Authorised staff] --> B[Issue admission/enrollment certificate]
    B --> C{Active enrolment exists?}
    C -- no --> D[422 validation error]
    C -- yes --> E[Snapshot year/grade/section/admission data into meta + verification number + QR]
    F[Certificate show/PDF] --> G[Logo + QR + statement + reissue provenance/history]
    H[POST /certificates/{certificate}/reissue] --> I{Original already reissued?}
    I -- yes --> J[422 validation error]
    I -- no --> K[CertificateService::reissue transaction: replacement certificate with new verification number, copied meta, certificate_reissues row, audit certificate.reissued]
    K --> L[Public verification: original shows reissue notice/replacement number; replacement shows origin]
    M[GET /students/{student}/id-card/pdf] --> N[Designed student ID card PDF with photo/logo/validity]
```

- Pass 77: migration `2026_12_31_190248_create_certificate_reissues_table.php` creates
  `certificate_reissues`; new `CertificateReissue` model/factory and `CertificateFactory`;
  `Certificate` adds reissue relations and `verificationQrSvg()` using pure-PHP `QrCode`.
  `CertificateController` adds admission/enrollment certificate types with enrolment
  snapshots and `POST /certificates/{certificate}/reissue`; certificate show/PDF views add
  logo/QR/admission/enrollment statements and reissue notices/history; public verification
  shows reissued/replacement status. New `GET /students/{student}/id-card/pdf` renders the
  printable ID card PDF. `CertificateLifecycleTest` 3/102 and `StudentIdCardPdfTest`
  1/13; full suite 441/14002 across 79 classes, 420 routes (362 web + 55
  API v1 + 2 callbacks + 1 CSP report), 40 migrations (37 application + 3 framework), 102
  tables, 88 models, 43 factories, 162 Blade views, 81 controllers, 90 permissions, 17
  roles and 10 schedules.
