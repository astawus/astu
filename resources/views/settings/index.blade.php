@extends('layouts.app')

@section('title', 'Settings')
@section('header', 'Settings')
@section('subtitle', 'School profile, operational rules, SMS template and integration adapters.')

@section('actions')
    @if ($canViewAudit)
        <a href="{{ route('audit.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-shield-check me-1" aria-hidden="true"></i>Audit trail</a>
    @endif
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-building me-1" aria-hidden="true"></i> School profile</div>
            <div class="card-body">
                @if ($canManageSchool)
                    <form method="POST" action="{{ route('settings.school.update') }}" enctype="multipart/form-data" class="row g-3">
                        @csrf
                        <div class="col-md-8"><label class="form-label">School name *</label><input name="name" value="{{ $school->name }}" class="form-control form-control-sm" required maxlength="150" aria-label="School name"></div>
                        <div class="col-md-4">
                            <label class="form-label">Currency</label>
                            <select name="currency" class="form-select form-select-sm" aria-label="Currency">
                                <option value="ETB" selected>ETB — Ethiopian Birr</option>
                            </select>
                        </div>
                        <div class="col-12"><label class="form-label">Description</label><textarea name="description" rows="2" class="form-control form-control-sm" maxlength="2000" aria-label="Description">{{ $school->description }}</textarea></div>
                        <div class="col-md-6"><label class="form-label">Telephone</label><input name="telephone" value="{{ $school->telephone }}" class="form-control form-control-sm" maxlength="30" aria-label="Telephone"></div>
                        <div class="col-md-6"><label class="form-label">Official email</label><input type="email" name="official_email" value="{{ $school->official_email }}" class="form-control form-control-sm" maxlength="150" aria-label="Official email"></div>
                        <div class="col-md-6"><label class="form-label">Website</label><input type="url" name="website" value="{{ $school->website }}" class="form-control form-control-sm" maxlength="150" aria-label="Website"></div>
                        <div class="col-md-6"><label class="form-label">Principal name</label><input name="principal_name" value="{{ $school->principal_name }}" class="form-control form-control-sm" maxlength="120" aria-label="Principal name"></div>
                        <div class="col-12"><label class="form-label">Address *</label><input name="address" value="{{ $school->address }}" class="form-control form-control-sm" required maxlength="255" aria-label="Address"></div>
                        <div class="col-md-6"><label class="form-label">City</label><input name="city" value="{{ $school->city }}" class="form-control form-control-sm" maxlength="100" aria-label="City"></div>
                        <div class="col-md-6"><label class="form-label">Region</label><input name="region" value="{{ $school->region }}" class="form-control form-control-sm" maxlength="100" aria-label="Region"></div>
                        <div class="col-md-6"><label class="form-label">Logo</label><input type="file" name="logo" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp" aria-label="Logo"></div>
                        <div class="col-md-6 small text-muted d-flex align-items-end">@if ($school->logo_path)<span><i class="bi bi-image me-1" aria-hidden="true"></i>Logo uploaded</span>@else No logo uploaded.@endif</div>

                        <div class="col-12"><hr class="my-1"></div>
                        <div class="col-md-7">
                            <label class="form-label" for="studentNumberFormat">Student number format *</label>
                            <input id="studentNumberFormat" name="student_number_format" value="{{ old('student_number_format', $studentNumberFormat) }}" class="form-control form-control-sm" required maxlength="60" @disabled($studentNumbersLocked)>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Next number preview</label>
                            <div class="form-control form-control-sm bg-body-tertiary" id="studentNumberPreview">{{ $studentNumberPreview }}</div>
                        </div>
                        <div class="col-12">
                            <div class="form-text">
                                Placeholders: <code>{CODE}</code> school code, <code>{YEAR}</code> current year, <code>{SEQ:N}</code> zero-padded sequence (a SEQ placeholder is required).
                                @if ($studentNumbersLocked)
                                    <span class="text-warning-emphasis">Locked: student numbers have already been issued using the current format.</span>
                                @else
                                    The format may only be changed before the first student number is issued.
                                @endif
                            </div>
                        </div>
                        <div class="col-md-4"><label class="form-label">Promotion minimum average (%) *</label><input type="number" step="0.01" min="0" max="100" name="promotion_min_average" value="{{ $school->setting('promotion_min_average', 50) }}" class="form-control form-control-sm" required aria-label="Promotion minimum average (%)"></div>
                        <div class="col-md-4"><label class="form-label">Promotion minimum attendance (%) *</label><input type="number" step="0.01" min="0" max="100" name="promotion_min_attendance" value="{{ $school->setting('promotion_min_attendance', 75) }}" class="form-control form-control-sm" required aria-label="Promotion minimum attendance (%)"></div>
                        <div class="col-md-4"><label class="form-label">LMS access fee (ETB) *</label><input type="number" step="0.01" min="0" max="100000" name="lms_access_fee" value="{{ $school->setting('lms_access_fee', 500) }}" class="form-control form-control-sm" required aria-label="LMS access fee (ETB)"></div>
                        <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="lms_fee_required_for_paid_courses" value="1" id="lmsFeeRequired" @checked($school->setting('lms_fee_required_for_paid_courses', true))><label class="form-check-label small" for="lmsFeeRequired">Require verified LMS fee before paid-course enrolment</label></div></div>
                        <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="lms_access_enabled" value="1" id="lmsAccessEnabled" @checked($school->setting('lms_access_enabled', true))><label class="form-check-label small" for="lmsAccessEnabled">Enable LMS access fee billing</label></div></div>
                        <div class="col-md-4">
                            <label class="form-label" for="lmsBillingPeriod">LMS billing period</label>
                            <select id="lmsBillingPeriod" name="lms_billing_period" class="form-select form-select-sm">
                                @foreach ($lmsBillingPeriods as $value => $label)
                                    <option value="{{ $value }}" @selected($school->setting('lms_billing_period', 'annual') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label" for="lmsEffectiveDate">LMS fee effective date</label><input type="date" id="lmsEffectiveDate" name="lms_effective_date" value="{{ $school->setting('lms_effective_date') }}" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label" for="lmsDueDate">LMS fee due date</label><input type="date" id="lmsDueDate" name="lms_due_date" value="{{ $school->setting('lms_due_date') }}" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label" for="lmsDueDays">Due days from invoice</label><input type="number" id="lmsDueDays" name="lms_due_days" min="0" max="365" value="{{ $school->setting('lms_due_days', 14) }}" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label" for="lmsGraceDays">Grace period (days)</label><input type="number" id="lmsGraceDays" name="lms_grace_period_days" min="0" max="365" value="{{ $school->setting('lms_grace_period_days', 0) }}" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label" for="lmsValidityDays">Access validity (days)</label><input type="number" id="lmsValidityDays" name="lms_validity_days" min="0" max="3650" value="{{ $school->setting('lms_validity_days', 0) }}" class="form-control form-control-sm"><div class="form-text">0 follows the billing period.</div></div>
                        <div class="col-md-4">
                            <label class="form-label" for="lmsSuspensionRule">Overdue suspension rule</label>
                            <select id="lmsSuspensionRule" name="lms_suspension_rule" class="form-select form-select-sm">
                                @foreach ($suspensionRules as $value => $label)
                                    <option value="{{ $value }}" @selected($school->setting('lms_suspension_rule', 'suspend_after_grace') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="lmsRefundPolicy">LMS refund policy</label>
                            <select id="lmsRefundPolicy" name="lms_refund_policy" class="form-select form-select-sm">
                                @foreach ($refundPolicies as $value => $label)
                                    <option value="{{ $value }}" @selected($school->setting('lms_refund_policy', 'administrative_review') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label" for="lmsDiscountPercent">LMS fee discount (%)</label><input type="number" id="lmsDiscountPercent" name="lms_discount_percent" min="0" max="100" step="0.01" value="{{ $school->setting('lms_discount_percent', 0) }}" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label" for="schoolFeeDiscountPercent">School fees discount (%)</label><input type="number" id="schoolFeeDiscountPercent" name="school_fee_discount_percent" min="0" max="100" step="0.01" value="{{ $school->setting('school_fee_discount_percent', 0) }}" class="form-control form-control-sm"></div>
                        <div class="col-md-4">
                            <label class="form-label" for="optionalBillingPeriod">Optional course billing period</label>
                            <select id="optionalBillingPeriod" name="optional_course_billing_period" class="form-select form-select-sm">
                                @foreach ($lmsBillingPeriods as $value => $label)
                                    <option value="{{ $value }}" @selected($school->setting('optional_course_billing_period', 'one_time') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 d-flex align-items-end"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="lms_renewal_enabled" value="1" id="lmsRenewalEnabled" @checked($school->setting('lms_renewal_enabled', true))><label class="form-check-label small" for="lmsRenewalEnabled">Enable LMS renewal billing</label></div></div>
                        <div class="col-md-4 d-flex align-items-end"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="lms_compulsory_materials_exempt" value="1" id="lmsCompulsoryMaterials" @checked($school->setting('lms_compulsory_materials_exempt', true))><label class="form-check-label small" for="lmsCompulsoryMaterials">Keep compulsory materials available without optional LMS fee</label></div></div>
                        <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="attendance_absence_alert" value="1" id="absenceAlert" @checked($school->setting('attendance_absence_alert', true))><label class="form-check-label small" for="absenceAlert">Queue SMS absence alerts when a student is marked absent</label></div></div>
                        <div class="col-12"><div class="fw-semibold small">Attendance follow-up thresholds</div></div>
                        <div class="col-md-4">
                            <label class="form-label" for="attendanceFollowupMinRate">Minimum attendance rate (%)</label>
                            <input type="number" id="attendanceFollowupMinRate" name="attendance_followup_min_rate" min="0" max="100" step="0.1" value="{{ old('attendance_followup_min_rate', $school->setting('attendance_followup_min_rate', 75)) }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="attendanceFollowupAbsenceRate">Maximum absence rate (%)</label>
                            <input type="number" id="attendanceFollowupAbsenceRate" name="attendance_followup_absence_rate" min="0" max="100" step="0.1" value="{{ old('attendance_followup_absence_rate', $school->setting('attendance_followup_absence_rate', 20)) }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="attendanceFollowupConsecutive">Consecutive absence days</label>
                            <input type="number" id="attendanceFollowupConsecutive" name="attendance_followup_consecutive_absences" min="0" max="365" step="1" value="{{ old('attendance_followup_consecutive_absences', $school->setting('attendance_followup_consecutive_absences', 3)) }}" class="form-control form-control-sm">
                            <div class="form-text">Use 0 to disable the consecutive-day trigger.</div>
                        </div>
                        <div class="col-12"><hr class="my-1"></div>
                        <div class="col-12"><div class="fw-semibold small">Bulk SMS campaign controls</div></div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="sms_campaigns_enabled" value="1" id="smsCampaignsEnabled" @checked($school->setting('sms_campaigns_enabled', true))>
                                <label class="form-check-label small" for="smsCampaignsEnabled">Allow bulk SMS campaigns to be queued for this school</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="smsCampaignMaxRecipients">Max recipients per campaign *</label>
                            <input type="number" min="1" max="100000" id="smsCampaignMaxRecipients" name="sms_campaign_max_recipients" value="{{ old('sms_campaign_max_recipients', $school->setting('sms_campaign_max_recipients', 2000)) }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="smsCampaignDailyLimit">Daily campaign recipient limit *</label>
                            <input type="number" min="1" max="1000000" id="smsCampaignDailyLimit" name="sms_campaign_daily_limit" value="{{ old('sms_campaign_daily_limit', $school->setting('sms_campaign_daily_limit', 5000)) }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-12">
                            <div class="form-text">
                                Limits are enforced when a campaign is sent, scheduled, or dispatched from a draft. Today this school has queued {{ $campaignLimits['queued_today'] }} of {{ $campaignLimits['daily_limit'] }} campaign recipient message(s) ({{ $campaignLimits['remaining_today'] }} remaining).
                            </div>
                        </div>
                        <div class="col-12 d-flex justify-content-end"><button class="btn btn-sm btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save school settings</button></div>
                    </form>
                @else
                    <div class="row g-3 small">
                        <div class="col-md-6"><div class="text-muted">Name</div><div class="fw-semibold">{{ $school->name }}</div></div>
                        <div class="col-md-6"><div class="text-muted">Address</div><div class="fw-semibold">{{ $school->address }}</div></div>
                        <div class="col-md-6"><div class="text-muted">Student number format</div><div class="fw-semibold"><code>{{ $studentNumberFormat }}</code> (next: {{ $studentNumberPreview }})</div></div>
                        <div class="col-md-4"><div class="text-muted">Promotion average</div><div class="fw-semibold">{{ $school->setting('promotion_min_average', 50) }}%</div></div>
                        <div class="col-md-4"><div class="text-muted">Promotion attendance</div><div class="fw-semibold">{{ $school->setting('promotion_min_attendance', 75) }}%</div></div>
                        <div class="col-md-4"><div class="text-muted">LMS fee</div><div class="fw-semibold">{{ number_format((float) $school->setting('lms_access_fee', 500), 2) }} ETB</div></div>
                        <div class="col-12"><div class="text-muted">LMS billing policy</div><div class="fw-semibold">{{ ucfirst(str_replace('_', ' ', (string) $school->setting('lms_billing_period', 'annual'))) }} &middot; grace {{ (int) $school->setting('lms_grace_period_days', 0) }} day(s) &middot; suspension: {{ str_replace('_', ' ', (string) $school->setting('lms_suspension_rule', 'suspend_after_grace')) }} &middot; refunds: {{ str_replace('_', ' ', (string) $school->setting('lms_refund_policy', 'administrative_review')) }}</div></div>
                        <div class="col-12"><div class="text-muted">Attendance follow-up thresholds</div><div class="fw-semibold">Below {{ (float) $school->setting('attendance_followup_min_rate', 75) }}% attendance &middot; above {{ (float) $school->setting('attendance_followup_absence_rate', 20) }}% absence &middot; {{ (int) $school->setting('attendance_followup_consecutive_absences', 3) }} consecutive absence day(s)</div></div>
                        <div class="col-12"><div class="text-muted">Bulk SMS campaigns</div><div class="fw-semibold">{{ $campaignLimits['enabled'] ? 'Enabled' : 'Disabled' }} · max {{ $campaignLimits['max_recipients'] }} recipient(s) per campaign · {{ $campaignLimits['daily_limit'] }} recipient message(s) per day ({{ $campaignLimits['queued_today'] }} queued today)</div></div>
                    </div>
                @endif
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-chat-left-text me-1" aria-hidden="true"></i> SMS absence template</div>
            <div class="card-body">
                @php($template = $templates->firstWhere('slug', 'attendance_absence'))
                @if ($canManageSms)
                    <form method="POST" action="{{ route('settings.sms.update') }}" class="row g-2">
                        @csrf
                        <input type="hidden" name="slug" value="attendance_absence">
                        <div class="col-md-5"><label class="form-label">Template name *</label><input name="name" value="{{ old('name', $template?->name ?? 'Attendance absence alert') }}" class="form-control form-control-sm" required maxlength="120" aria-label="Template name"></div>
                        <div class="col-md-7 d-flex align-items-end"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="templateActive" @checked($template?->is_active ?? true)><label class="form-check-label small" for="templateActive">Template is active</label></div></div>
                        <div class="col-12"><label class="form-label">Message body *</label><textarea name="body" rows="3" class="form-control form-control-sm" required maxlength="1000" aria-label="Message body">{{ old('body', $template?->body ?? 'Dear {guardian_name}, {student_name} was marked absent on {date}. Please contact {school_name}.') }}</textarea></div>
                        <div class="col-12"><div class="alert alert-light border small mb-0">Placeholders: <code>{guardian_name}</code>, <code>{student_name}</code>, <code>{student_number}</code>, <code>{date}</code>, <code>{session}</code>, <code>{subject}</code>, <code>{school_name}</code>. Alerts are queued only for guardians with a verified phone number.</div></div>
                        <div class="col-12 d-flex justify-content-end"><button class="btn btn-sm btn-primary">Save template</button></div>
                    </form>
                @else
                    <p class="small text-muted mb-0">{{ $template?->body ?? 'No template configured.' }}</p>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-envelope me-1" aria-hidden="true"></i> Email absence template</div>
            <div class="card-body">
                @php($emailTemplate = $emailTemplates->firstWhere('slug', 'attendance_absence'))
                @if ($canManageSchool)
                    <form method="POST" action="{{ route('settings.email.update') }}" class="row g-2">
                        @csrf
                        <input type="hidden" name="slug" value="attendance_absence">
                        <div class="col-md-6"><label class="form-label">Template name *</label><input name="name" value="{{ old('name', $emailTemplate?->name ?? 'Absence alert email') }}" class="form-control form-control-sm" required maxlength="120" aria-label="Template name"></div>
                        <div class="col-md-6"><label class="form-label">Subject *</label><input name="subject" value="{{ old('subject', $emailTemplate?->subject ?? 'Absence notice for {student_name}') }}" class="form-control form-control-sm" required maxlength="150" aria-label="Subject"></div>
                        <div class="col-12"><label class="form-label">Message body *</label><textarea name="body" rows="3" class="form-control form-control-sm" required maxlength="2000" aria-label="Message body">{{ old('body', $emailTemplate?->body ?? 'Dear {guardian_name}, {student_name} was marked absent on {date}. Please contact {school_name}.') }}</textarea></div>
                        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="emailTemplateActive" @checked($emailTemplate?->is_active ?? true)><label class="form-check-label small" for="emailTemplateActive">Template is active</label></div></div>
                        <div class="col-12"><div class="alert alert-light border small mb-0">Templates are stored per school for the <code>email</code> channel. Placeholders use the same <code>{name}</code> tokens as SMS.</div></div>
                        <div class="col-12 d-flex justify-content-end"><button class="btn btn-sm btn-primary">Save email template</button></div>
                    </form>
                @else
                    <p class="small text-muted mb-0">{{ $emailTemplate?->subject ? $emailTemplate->subject.' — '.$emailTemplate->body : 'No email template configured.' }}</p>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-phone me-1" aria-hidden="true"></i> SMS delivery</span>
                <span class="badge-soft {{ $smsConfigured ? 'green' : 'amber' }}">{{ $smsConfigured ? 'Provider ready' : 'Not ready' }}</span>
            </div>
            <div class="card-body small">
                @if ($smsConfigured)
                    <p class="mb-2">An SMS provider (live or sandbox) is configured for this school. Live messages are submitted to the provider by the queue worker; sandbox messages are stored as <code>sandbox_accepted</code> and never sent.</p>
                @else
                    <p class="mb-2 text-muted">{{ $smsReason ?? 'No enabled live or sandbox provider is configured. Attendance alerts will be queued as pending configuration, never reported as delivered.' }}</p>
                @endif

                @if ($canManageSms)
                    <form method="POST" action="{{ route('settings.sms.test') }}" class="row g-2 mb-3">
                        @csrf
                        <div class="col-8"><label class="form-label" for="testSmsPhone">Send test SMS to</label><input id="testSmsPhone" name="to_phone" value="{{ old('to_phone') }}" class="form-control form-control-sm" required maxlength="30" placeholder="+251911234567"></div>
                        <div class="col-4 d-flex align-items-end"><button class="btn btn-sm btn-outline-primary w-100">Send test</button></div>
                        <div class="col-12"><label class="form-label" for="testSmsBody">Message (optional)</label><input id="testSmsBody" name="message" value="{{ old('message') }}" class="form-control form-control-sm" maxlength="320" placeholder="Defaults to a short test message"></div>
                    </form>
                @endif

                @if ($smsLogs->isNotEmpty())
                    <div class="fw-semibold mb-1">Recent SMS log</div>
                    <ul class="list-unstyled mb-3">
                        @foreach ($smsLogs as $log)
                            <li class="border-top py-1">
                                <div class="d-flex justify-content-between gap-2">
                                    <span class="text-truncate">{{ $log->phone }} <span class="text-muted">({{ $log->provider }})</span></span>
                                    <span class="badge-soft {{ in_array($log->status, ['delivered'], true) ? 'green' : (in_array($log->status, ['failed', 'pending_configuration'], true) ? 'amber' : 'blue') }}">{{ $log->status }}</span>
                                </div>
                                @if ($log->error)
                                    <div class="text-muted">{{ \Illuminate\Support\Str::limit($log->error, 120) }}</div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-muted mb-3">No SMS attempts have been recorded for this school yet.</p>
                @endif

                <div class="small text-muted mb-3">
                    Bulk campaigns: {{ $campaignLimits['enabled'] ? 'enabled' : 'disabled' }} · max {{ $campaignLimits['max_recipients'] }} recipient(s) per campaign · {{ $campaignLimits['queued_today'] }} / {{ $campaignLimits['daily_limit'] }} campaign message(s) queued today. Scheduled campaigns are queued by the scheduler (<code>php artisan sms:dispatch-scheduled</code>, every minute) when due.
                </div>

                <div class="alert alert-light border mb-0"><i class="bi bi-queue me-1" aria-hidden="true"></i>Run <code>php artisan queue:work</code> so queued messages are processed. Signed delivery callbacks are recorded at <code>/sms/callback/{provider}</code>; in sandbox mode run <code>php artisan sms:simulate-delivery</code> to simulate a receipt. Statuses stay honest about what was actually confirmed.</div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-envelope me-1" aria-hidden="true"></i> Email delivery</span>
                <span class="badge-soft {{ $emailConfigured ? 'green' : 'amber' }}">{{ $emailConfigured ? 'Transport ready' : 'Not ready' }}</span>
            </div>
            <div class="card-body small">
                @if ($emailConfigured)
                    <p class="mb-2">A mail transport is configured. Queued emails are sent by the queue worker; failures retry up to 3 attempts before being logged as failed.</p>
                @else
                    <p class="mb-2 text-muted">{{ $emailReason }}</p>
                @endif

                @if ($canManageSchool)
                    <form method="POST" action="{{ route('settings.email.test') }}" class="row g-2 mb-3">
                        @csrf
                        <div class="col-8"><label class="form-label" for="testEmailTo">Send test email to</label><input id="testEmailTo" type="email" name="to_email" value="{{ old('to_email', $school->official_email) }}" class="form-control form-control-sm" required maxlength="150"></div>
                        <div class="col-4 d-flex align-items-end"><button class="btn btn-sm btn-outline-primary w-100">Queue test</button></div>
                    </form>
                @endif

                @if ($emailLogs->isNotEmpty())
                    <div class="fw-semibold mb-1">Recent email log</div>
                    <ul class="list-unstyled mb-0">
                        @foreach ($emailLogs as $log)
                            <li class="border-top py-1">
                                <div class="d-flex justify-content-between gap-2">
                                    <span class="text-truncate">{{ $log->to_email }}</span>
                                    <span class="badge-soft {{ $log->status === 'sent' ? 'green' : ($log->status === 'failed' || $log->status === 'unconfigured' ? 'amber' : 'gray') }}">{{ $log->status }}</span>
                                </div>
                                @if ($log->error)
                                    <div class="text-muted">{{ \Illuminate\Support\Str::limit($log->error, 120) }}</div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-muted mb-0">No emails have been queued for this school yet.</p>
                @endif
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-plug me-1" aria-hidden="true"></i> Integrations</div>
            <div class="card-body">
                @forelse ($integrations as $integration)
                    <div class="d-flex justify-content-between align-items-center border-bottom py-2 small">
                        <div>
                            <div class="fw-semibold">{{ $integration->provider }}</div>
                            <div class="text-muted text-capitalize">{{ $integration->type }} · {{ $integration->mode }} mode</div>
                        </div>
                        <span class="badge-soft {{ $integration->is_enabled ? 'green' : 'gray' }}">{{ $integration->is_enabled ? 'Enabled' : 'Disabled' }}</span>
                    </div>
                @empty
                    <p class="small text-muted">No integrations configured yet.</p>
                @endforelse
            </div>
        </div>

        @if ($canManageIntegrations)
            <div class="card">
                <div class="card-header"><i class="bi bi-sliders me-1" aria-hidden="true"></i> Configure adapter</div>
                <div class="card-body">
                    <p class="small text-muted">Credentials are stored in the integration config. Leave a secret blank to keep the existing value. Live mode requires real credentials; without them messages and payments will fail honestly. Sandbox mode is a local simulation and never contacts a real gateway.</p>
                    <form method="POST" action="{{ route('settings.integration.update') }}" class="row g-2">
                        @csrf
                        <div class="col-6">
                            <label class="form-label">Type *</label>
                            <select name="type" class="form-select form-select-sm" required aria-label="Type">
                                <option value="sms">SMS</option>
                                <option value="payment">Payment</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Mode *</label>
                            <select name="mode" class="form-select form-select-sm" required aria-label="Mode">
                                <option value="test">Test</option>
                                <option value="sandbox">Sandbox (local simulation)</option>
                                <option value="live">Live</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">SMS provider</label>
                            <select name="provider" class="form-select form-select-sm" required aria-label="SMS provider">
                                <optgroup label="SMS">
                                    @foreach ($smsProviders as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </optgroup>
                                <optgroup label="Payment">
                                    @foreach ($paymentProviders as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </optgroup>
                            </select>
                            <div class="form-text">Provider must belong to the selected integration type.</div>
                        </div>
                        <div class="col-12"><label class="form-label">API key / secret</label><input name="api_key" class="form-control form-control-sm" maxlength="255" autocomplete="off" placeholder="Leave blank to keep existing" aria-label="API key / secret"></div>
                        <div class="col-6"><label class="form-label">Sender ID</label><input name="sender_id" class="form-control form-control-sm" maxlength="60" aria-label="Sender ID"></div>
                        <div class="col-6"><label class="form-label">Short code</label><input name="short_code" class="form-control form-control-sm" maxlength="60" aria-label="Short code"></div>
                        <div class="col-12"><label class="form-label">Endpoint URL</label><input type="url" name="endpoint" class="form-control form-control-sm" maxlength="255" aria-label="Endpoint URL"></div>
                        <div class="col-6"><label class="form-label">HTTP method</label><select name="method" class="form-select form-select-sm" aria-label="HTTP method"><option value="POST">POST</option><option value="GET">GET</option></select></div>
                        <div class="col-6"><label class="form-label">Auth header</label><input name="auth_header" class="form-control form-control-sm" maxlength="60" placeholder="Authorization" aria-label="Auth header"></div>
                        <div class="col-6"><label class="form-label">Auth scheme</label><input name="auth_scheme" class="form-control form-control-sm" maxlength="30" placeholder="Bearer" aria-label="Auth scheme"></div>
                        <div class="col-6"><label class="form-label">Message ID path</label><input name="message_id_path" class="form-control form-control-sm" maxlength="120" placeholder="data.id" aria-label="Message ID path"></div>
                        <div class="col-6"><label class="form-label">Merchant ID</label><input name="merchant_id" class="form-control form-control-sm" maxlength="120" aria-label="Merchant ID"></div>
                        <div class="col-6"><label class="form-label">Webhook secret</label><input name="webhook_secret" class="form-control form-control-sm" maxlength="255" autocomplete="off" aria-label="Webhook secret"></div>
                        <div class="col-12"><label class="form-label">Base URL</label><input type="url" name="base_url" class="form-control form-control-sm" maxlength="255" aria-label="Base URL"></div>
                        <div class="col-6"><label class="form-label">Initiate path</label><input name="initiate_path" class="form-control form-control-sm" maxlength="120" placeholder="payments/initiate" aria-label="Initiate path"></div>
                        <div class="col-6"><label class="form-label">Reconciliation path</label><input name="verify_path" class="form-control form-control-sm" maxlength="120" placeholder="payments/verify" aria-label="Reconciliation path"></div>
                        <div class="col-12"><div class="form-text">Sandbox mode never contacts a real gateway; it signs simulated callbacks with the webhook secret. Live adapters use the base URL plus these paths and require provider credentials.</div></div>
                        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_enabled" value="1" id="integrationEnabled"><label class="form-check-label small" for="integrationEnabled">Enable this integration</label></div></div>
                        <div class="col-12 d-grid"><button class="btn btn-sm btn-primary">Save integration</button></div>
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script nonce="@cspNonce">
(function () {
    const input = document.getElementById('studentNumberFormat');
    const preview = document.getElementById('studentNumberPreview');
    if (!input || !preview || input.disabled) return;

    const code = @json(strtoupper($school->code));
    const year = String(new Date().getFullYear());

    const render = function () {
        let value = input.value.trim().toUpperCase();
        value = value.replace(/\{CODE\}/g, code).replace(/\{YEAR\}/g, year);
        value = value.replace(/\{SEQ:(\d+)\}/g, function (_, digits) {
            const pad = Math.min(10, Math.max(1, parseInt(digits, 10) || 4));
            return '1'.padStart(pad, '0');
        });
        value = value.replace(/\{SEQ\}/g, '0001');
        preview.textContent = value || 'Enter a format to preview';
    };

    input.addEventListener('input', render);
    render();
})();
</script>
@endpush
