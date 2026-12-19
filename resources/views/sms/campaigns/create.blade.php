@extends('layouts.app')

@section('title', 'New SMS campaign')
@section('header', 'New SMS campaign')
@section('subtitle', 'Choose an audience and filters, review the recipients, and compose the SMS. Messages are queued through the school SMS gateway or local sandbox driver.')

@section('actions')
    <a href="{{ route('sms.campaigns.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Campaign history</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

@unless ($providerConfigured)
    <div class="alert alert-warning">
        <div class="d-flex gap-2">
            <i class="bi bi-exclamation-triangle fs-5" aria-hidden="true"></i>
            <div>
                <strong>No live or sandbox SMS gateway is configured.</strong>
                <div class="small">{{ $providerReason ?: 'Enable a provider with live credentials or sandbox mode in Settings to send SMS.' }}</div>
                <div class="small mt-1">You can still save a draft. If you send now, queued messages are stored with status <code>pending_configuration</code> and are never marked delivered without a gateway response. Ensure <code>php artisan queue:work</code> is running.</div>
            </div>
        </div>
    </div>
@endunless

@if (! ($campaignLimits['enabled'] ?? true))
    <div class="alert alert-warning">
        <i class="bi bi-slash-circle me-1" aria-hidden="true"></i>
        <strong>Bulk SMS campaigns are disabled for this school.</strong>
        You can still save a draft, but sending, scheduling and dispatching drafts are blocked until a school administrator enables campaigns in Settings.
    </div>
@endif

@php
    $selectedAudience = old('audience', $audience);
    $selectedGrade = (string) old('grade_level_id', $initialFilters['grade_level_id'] ?? '');
    $selectedSection = (string) old('section_id', $initialFilters['section_id'] ?? '');
    $selectedGuardianScope = old('guardian_scope', $initialFilters['guardian_scope'] ?? 'primary');
    $verifiedOnly = (bool) old('verified_only', $initialFilters['verified_only'] ?? false);
    $selectedStudentStatus = old('student_status', $initialFilters['student_status'] ?? 'active');
    $selectedStaffStatus = old('staff_status', $initialFilters['staff_status'] ?? 'active');
@endphp

<form method="POST" action="{{ route('sms.campaigns.store') }}" id="campaignForm">
    @csrf
    <div class="row g-4">
        <div class="col-xl-7">
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Campaign composer</div>
                <div class="card-body row g-3">
                    <div class="col-12">
                        <label class="form-label" for="campaignName">Campaign name *</label>
                        <input type="text" name="name" id="campaignName" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" maxlength="150" required placeholder="e.g. Parent-teacher meeting reminder">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-12">
                        <label class="form-label" for="audienceSelect">Audience *</label>
                        <select name="audience" id="audienceSelect" class="form-select @error('audience') is-invalid @enderror" required>
                            @foreach ($audiences as $value => $label)
                                <option value="{{ $value }}" @selected($selectedAudience === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('audience')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6 {{ in_array($selectedAudience, ['parents', 'students'], true) ? '' : 'd-none' }}" data-audience-group="parents,students">
                        <label class="form-label" for="gradeLevelSelect">Grade level</label>
                        <select name="grade_level_id" id="gradeLevelSelect" class="form-select form-select-sm @error('grade_level_id') is-invalid @enderror" data-filter>
                            <option value="">All grades</option>
                            @foreach ($grades as $grade)
                                <option value="{{ $grade->id }}" data-grade="{{ $grade->id }}" @selected($selectedGrade === (string) $grade->id)>{{ $grade->name }}</option>
                            @endforeach
                        </select>
                        @error('grade_level_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6 {{ in_array($selectedAudience, ['parents', 'students'], true) ? '' : 'd-none' }}" data-audience-group="parents,students">
                        <label class="form-label" for="sectionSelect">Section</label>
                        <select name="section_id" id="sectionSelect" class="form-select form-select-sm @error('section_id') is-invalid @enderror" data-filter>
                            <option value="">All sections</option>
                            @foreach ($sections as $section)
                                <option value="{{ $section->id }}" data-grade="{{ $section->grade_level_id }}" @selected($selectedSection === (string) $section->id)>
                                    {{ $section->gradeLevel?->name }} — {{ $section->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('section_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6 {{ $selectedAudience === 'parents' ? '' : 'd-none' }}" data-audience-group="parents">
                        <label class="form-label" for="guardianScope">Guardian scope</label>
                        <select name="guardian_scope" id="guardianScope" class="form-select form-select-sm" data-filter>
                            <option value="primary" @selected($selectedGuardianScope === 'primary')>Primary guardians only</option>
                            <option value="all" @selected($selectedGuardianScope === 'all')>All linked guardians</option>
                        </select>
                    </div>

                    <div class="col-md-6 {{ in_array($selectedAudience, ['parents', 'students'], true) ? '' : 'd-none' }}" data-audience-group="parents,students">
                        <label class="form-label" for="studentStatus">Student status</label>
                        <select name="student_status" id="studentStatus" class="form-select form-select-sm" data-filter>
                            <option value="active" @selected($selectedStudentStatus === 'active')>Active students only</option>
                            <option value="all" @selected($selectedStudentStatus === 'all')>All student statuses</option>
                        </select>
                    </div>

                    <div class="col-12 {{ $selectedAudience === 'parents' ? '' : 'd-none' }}" data-audience-group="parents">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="verified_only" value="1" id="verifiedOnly" data-filter @checked($verifiedOnly)>
                            <label class="form-check-label small" for="verifiedOnly">Only guardians with a verified phone number</label>
                        </div>
                    </div>

                    <div class="col-md-6 {{ in_array($selectedAudience, ['teachers', 'staff'], true) ? '' : 'd-none' }}" data-audience-group="teachers,staff">
                        <label class="form-label" for="staffStatus">Teacher / staff status</label>
                        <select name="staff_status" id="staffStatus" class="form-select form-select-sm" data-filter>
                            <option value="active" @selected($selectedStaffStatus === 'active')>Active only</option>
                            <option value="all" @selected($selectedStaffStatus === 'all')>All statuses</option>
                        </select>
                    </div>

                    <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center">
                            <label class="form-label mb-1" for="messageBody">SMS message *</label>
                            <span class="small text-muted" id="smsCounter">0 characters · GSM-7 · 0 segments</span>
                        </div>
                        <textarea name="body" id="messageBody" rows="6" class="form-control @error('body') is-invalid @enderror" maxlength="1000" required placeholder="Type the message to send. Each recipient receives the same text.">{{ old('body') }}</textarea>
                        @error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">
                            GSM-7 messages use 160 characters for one segment or 153 per additional segment. Any character outside GSM-7 switches the message to UCS-2 (70 / 67 per segment). Maximum 1000 characters.
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="scheduledAt">Schedule for later (optional, UTC)</label>
                        <input type="datetime-local" name="scheduled_at" id="scheduledAt" value="{{ old('scheduled_at') }}" class="form-control form-control-sm @error('scheduled_at') is-invalid @enderror">
                        @error('scheduled_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Required when using “Schedule campaign”; ignored by “Send campaign” and “Save as draft”.</div>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-text mb-2">
                            Scheduling uses the application timezone (UTC). Messages are not queued until the scheduled time, and you can dispatch a scheduled campaign manually before it is due.
                        </div>
                    </div>
                </div>
                <div class="card-footer d-flex flex-wrap gap-2 justify-content-end">
                    <button type="submit" name="action" value="draft" class="btn btn-outline-secondary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save as draft</button>
                    @can('sms.campaigns')
                        <button type="submit" name="action" value="schedule" id="scheduleCampaignBtn" class="btn btn-outline-primary"><i class="bi bi-calendar-event me-1" aria-hidden="true"></i>Schedule campaign</button>
                        <button type="submit" name="action" value="send" id="sendCampaignBtn" class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Send campaign</button>
                    @endcan
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-people me-1" aria-hidden="true"></i> Recipient preview</span>
                    <span class="badge-soft blue" id="previewCount">{{ $initialPreview['total'] }} recipient(s)</span>
                </div>
                <div class="card-body pb-2">
                    <div class="small text-muted mb-2" id="previewMeta">
                        @if (($initialPreview['duplicates_skipped'] + $initialPreview['missing_phone'] + $initialPreview['invalid_phone']) > 0)
                            Skipped {{ $initialPreview['duplicates_skipped'] }} duplicate phone(s), {{ $initialPreview['missing_phone'] }} missing phone(s), {{ $initialPreview['invalid_phone'] }} invalid phone(s).
                        @else
                            Recipients are deduplicated by phone number. Preview updates when audience filters change.
                        @endif
                    </div>
                    <div class="alert alert-danger small d-none" id="previewError">The recipient preview could not be loaded. Check your filter selection and try again.</div>
                    <div class="table-responsive iems-scroll-420">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th scope="col">Name</th><th scope="col">Phone</th><th scope="col">Details</th></tr></thead>
                            <tbody id="previewBody">
                                @forelse ($initialPreview['recipients'] as $recipient)
                                    <tr>
                                        <td class="fw-semibold">{{ $recipient['name'] }}</td>
                                        <td class="small text-nowrap">{{ $recipient['phone'] }}</td>
                                        <td class="small text-muted">{{ ucfirst($recipient['type']) }} · {{ $recipient['context'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted small py-4">No recipients match the selected audience and filters yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-2 d-none" id="previewTruncated"></div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="bi bi-info-circle me-1" aria-hidden="true"></i> How dispatch works</div>
                <div class="card-body small text-muted">
                    <p class="mb-2">Sending resolves the recipient list at dispatch time, creates one outbox row per unique phone number, and queues a background job that submits the batch through the provider <code>sendBulk()</code> contract. In sandbox mode the driver records <code>sandbox_accepted</code> locally without contacting any gateway.</p>
                    <p class="mb-2">School limits: max {{ $campaignLimits['max_recipients'] }} recipient(s) per campaign and {{ $campaignLimits['daily_limit'] }} recipient message(s) per day ({{ $campaignLimits['queued_today'] }} queued today, {{ $campaignLimits['remaining_today'] }} remaining). Scheduled campaigns are queued by the scheduler when due and stay <code>scheduled</code> if a disabled switch or daily limit defers them.</p>
                    <p class="mb-0">Delivery is only marked <code>delivered</code> after a valid signed delivery-receipt callback. Saving a draft does not queue or send any message.</p>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script nonce="@cspNonce">
(function () {
    const form = document.getElementById('campaignForm');
    if (!form) return;

    const previewUrl = @json($previewUrl);
    const bodyField = document.getElementById('messageBody');
    const audienceSelect = document.getElementById('audienceSelect');
    const gradeSelect = document.getElementById('gradeLevelSelect');
    const sectionSelect = document.getElementById('sectionSelect');
    const counter = document.getElementById('smsCounter');
    const previewBody = document.getElementById('previewBody');
    const previewCount = document.getElementById('previewCount');
    const previewMeta = document.getElementById('previewMeta');
    const previewTruncated = document.getElementById('previewTruncated');
    const previewError = document.getElementById('previewError');
    const sendBtn = document.getElementById('sendCampaignBtn');
    const scheduleBtn = document.getElementById('scheduleCampaignBtn');
    const scheduledAtField = document.getElementById('scheduledAt');
    let latestTotal = @json((int) $initialPreview['total']);
    let latestLimits = @json($campaignLimits);
    let previewTimer = null;

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function updateAudienceVisibility() {
        const selected = audienceSelect.value;
        form.querySelectorAll('[data-audience-group]').forEach(function (group) {
            const audiences = (group.dataset.audienceGroup || '').split(',');
            const relevant = audiences.includes(selected);
            group.classList.toggle('d-none', !relevant);
            group.querySelectorAll('select, input').forEach(function (control) {
                control.disabled = !relevant;
            });
        });
        filterSections();
    }

    function filterSections() {
        if (!gradeSelect || !sectionSelect) return;
        const grade = gradeSelect.value;
        Array.from(sectionSelect.querySelectorAll('option[data-grade]')).forEach(function (option) {
            const match = !grade || option.dataset.grade === grade;
            option.hidden = !match;
            option.disabled = !match;
            if (!match && option.selected) sectionSelect.value = '';
        });
    }

    const GSM_BASIC = '\x40£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
    const GSM_EXTENDED = '^{}\\[~]|€';
    const basicSet = new Set(Array.from(GSM_BASIC));
    const extendedSet = new Set(Array.from(GSM_EXTENDED));

    function analyzeMessage(text) {
        const characters = Array.from(text);
        let encoding = 'GSM-7';
        let units = 0;
        for (const character of characters) {
            if (basicSet.has(character)) {
                units += 1;
            } else if (extendedSet.has(character)) {
                units += 2;
            } else {
                encoding = 'UCS-2';
                break;
            }
        }
        let singleLimit = 160;
        let multiLimit = 153;
        if (encoding === 'UCS-2') {
            units = characters.length;
            singleLimit = 70;
            multiLimit = 67;
        }
        if (units === 0) {
            return { characters: 0, encoding: encoding, segments: 0, remaining: singleLimit };
        }
        let segments = 1;
        let segmentSize = singleLimit;
        if (units > singleLimit) {
            segments = Math.ceil(units / multiLimit);
            segmentSize = multiLimit;
        }
        return {
            characters: characters.length,
            encoding: encoding,
            segments: segments,
            remaining: (segments * segmentSize) - units
        };
    }

    function renderCounter() {
        if (!bodyField || !counter) return;
        const analysis = analyzeMessage(bodyField.value);
        if (analysis.segments === 0) {
            counter.textContent = '0 characters · ' + analysis.encoding + ' · 0 segments';
            return;
        }
        counter.textContent = analysis.characters + ' characters · ' + analysis.encoding + ' · ' + analysis.segments + ' segment' + (analysis.segments === 1 ? '' : 's') + ' (' + analysis.remaining + ' left in last segment)';
    }

    function previewParams() {
        const params = new URLSearchParams();
        params.set('audience', audienceSelect.value);
        form.querySelectorAll('[data-filter]').forEach(function (control) {
            const group = control.closest('[data-audience-group]');
            if (group && group.classList.contains('d-none')) return;
            if (control.type === 'checkbox') {
                if (control.checked) params.set(control.name, '1');
                return;
            }
            if (control.value !== '') params.set(control.name, control.value);
        });
        return params;
    }

    function renderPreview(data) {
        latestTotal = Number(data.total || 0);
        previewCount.textContent = latestTotal + ' recipient(s)';
        previewError.classList.add('d-none');

        const skipped = [];
        if (data.duplicates_skipped > 0) skipped.push(data.duplicates_skipped + ' duplicate phone(s)');
        if (data.missing_phone > 0) skipped.push(data.missing_phone + ' missing phone(s)');
        if (data.invalid_phone > 0) skipped.push(data.invalid_phone + ' invalid phone(s)');
        previewMeta.textContent = skipped.length
            ? 'Skipped ' + skipped.join(', ') + '. Recipients are deduplicated by phone number.'
            : 'Recipients are deduplicated by phone number. Preview updates when audience filters change.';

        if (!data.recipients || data.recipients.length === 0) {
            previewBody.innerHTML = '<tr><td colspan="3" class="text-center text-muted small py-4">No recipients match the selected audience and filters yet.</td></tr>';
        } else {
            previewBody.innerHTML = data.recipients.map(function (recipient) {
                return '<tr>'
                    + '<td class="fw-semibold">' + escapeHtml(recipient.name) + '</td>'
                    + '<td class="small text-nowrap">' + escapeHtml(recipient.phone) + '</td>'
                    + '<td class="small text-muted">' + escapeHtml(recipient.type.charAt(0).toUpperCase() + recipient.type.slice(1)) + ' · ' + escapeHtml(recipient.context) + '</td>'
                    + '</tr>';
            }).join('');
        }

        if (data.truncated) {
            previewTruncated.textContent = 'Showing the first ' + data.recipients.length + ' of ' + latestTotal + ' recipient(s). All matching recipients will be queued on dispatch.';
            previewTruncated.classList.remove('d-none');
        } else {
            previewTruncated.classList.add('d-none');
        }

        if (data.limits) {
            latestLimits = data.limits;
        }

        updateActionButtons();
    }

    function limitBlockReason(isSchedule) {
        if (!latestLimits) return '';
        if (!latestLimits.enabled) return 'Bulk SMS campaigns are disabled for this school.';
        if (latestTotal > latestLimits.max_recipients) {
            return 'Recipient count exceeds the per-campaign limit of ' + latestLimits.max_recipients + '.';
        }
        if (!isSchedule && latestTotal > latestLimits.remaining_today) {
            return 'Recipient count exceeds today\'s remaining campaign quota of ' + latestLimits.remaining_today + '.';
        }
        return '';
    }

    function updateActionButtons() {
        if (sendBtn) {
            const blocked = latestTotal === 0 ? 'No recipients match the current filters.' : limitBlockReason(false);
            sendBtn.disabled = blocked !== '';
            sendBtn.title = blocked;
        }
        if (scheduleBtn) {
            const blocked = latestTotal === 0 ? 'No recipients match the current filters.' : limitBlockReason(true);
            scheduleBtn.disabled = blocked !== '';
            scheduleBtn.title = blocked;
        }
    }

    function loadPreview() {
        const params = previewParams();
        fetch(previewUrl + '?' + params.toString(), { headers: { 'Accept': 'application/json' } })
            .then(function (response) {
                if (!response.ok) throw new Error('Preview failed');
                return response.json();
            })
            .then(renderPreview)
            .catch(function () {
                previewError.classList.remove('d-none');
            });
    }

    function schedulePreview() {
        if (previewTimer) window.clearTimeout(previewTimer);
        previewTimer = window.setTimeout(loadPreview, 250);
    }

    audienceSelect.addEventListener('change', function () {
        updateAudienceVisibility();
        schedulePreview();
    });
    if (gradeSelect) {
        gradeSelect.addEventListener('change', function () {
            filterSections();
            schedulePreview();
        });
    }
    form.querySelectorAll('[data-filter]').forEach(function (control) {
        if (control === audienceSelect || control === gradeSelect) return;
        control.addEventListener('change', schedulePreview);
    });
    if (bodyField) bodyField.addEventListener('input', renderCounter);

    form.addEventListener('submit', function (event) {
        const action = event.submitter ? event.submitter.value : 'send';
        if (action === 'schedule') {
            if (!scheduledAtField || !scheduledAtField.value) {
                window.alert('Choose a date and time before scheduling the campaign.');
                event.preventDefault();
                return;
            }
            if (!window.confirm('Schedule this SMS campaign for ' + scheduledAtField.value.replace('T', ' ') + ' UTC for ' + latestTotal + ' recipient(s)?')) {
                event.preventDefault();
            }
            return;
        }
        if (action === 'send' && !window.confirm('Send this SMS campaign to ' + latestTotal + ' recipient(s)? Messages will be queued through the configured SMS gateway or sandbox driver.')) {
            event.preventDefault();
        }
    });

    updateActionButtons();
    updateAudienceVisibility();
    renderCounter();
})();
</script>
@endpush
