@extends('layouts.app')

@section('title', 'Platform settings')
@section('header', 'Platform settings')
@section('subtitle', 'Platform-wide identity and support details stored in system_settings. Only platform administrators with platform.settings.manage can change these values.')

@section('actions')
    <a href="{{ route('platform.schools.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-buildings me-1" aria-hidden="true"></i>Schools</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><i class="bi bi-globe2 me-1" aria-hidden="true"></i> Platform details</div>
            <div class="card-body">
                @if ($canManage)
                    <form method="POST" action="{{ route('platform.settings.update') }}" class="row g-3">
                        @csrf
                        <div class="col-md-8">
                            <label class="form-label" for="platformName">Platform name *</label>
                            <input id="platformName" name="platform_name" value="{{ old('platform_name', $settings['platform_name']) }}" class="form-control form-control-sm" required maxlength="80">
                            <div class="form-text">Shown in the browser title of every page.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="supportPhone">Support phone</label>
                            <input id="supportPhone" name="support_phone" value="{{ old('support_phone', $settings['support_phone']) }}" class="form-control form-control-sm" maxlength="30">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="supportEmail">Support email</label>
                            <input id="supportEmail" type="email" name="support_email" value="{{ old('support_email', $settings['support_email']) }}" class="form-control form-control-sm" maxlength="150">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="maintenanceNotice">Maintenance notice</label>
                            <textarea id="maintenanceNotice" name="maintenance_notice" rows="3" class="form-control form-control-sm" maxlength="500" placeholder="Leave blank to hide the banner">{{ old('maintenance_notice', $settings['maintenance_notice']) }}</textarea>
                            <div class="form-text">When set, this notice is shown as a warning banner to every signed-in user until cleared. It does not block access or imply a scheduled outage by itself.</div>
                        </div>
                        <div class="col-12 d-flex justify-content-end">
                            <button class="btn btn-sm btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save platform settings</button>
                        </div>
                    </form>
                @else
                    <div class="row g-3 small">
                        <div class="col-md-6"><div class="text-muted">Platform name</div><div class="fw-semibold">{{ $settings['platform_name'] }}</div></div>
                        <div class="col-md-6"><div class="text-muted">Support email</div><div class="fw-semibold">{{ $settings['support_email'] ?: '—' }}</div></div>
                        <div class="col-md-6"><div class="text-muted">Support phone</div><div class="fw-semibold">{{ $settings['support_phone'] ?: '—' }}</div></div>
                        <div class="col-12"><div class="text-muted">Maintenance notice</div><div class="fw-semibold">{{ $settings['maintenance_notice'] ?: '—' }}</div></div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="alert alert-light border small mb-0">
            <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>How these settings are used</div>
            <ul class="mb-0 ps-3">
                <li><strong>Platform name</strong> replaces the application name in the browser title.</li>
                <li><strong>Maintenance notice</strong> renders as a dismissible warning banner on every signed-in page; it never hides data or changes access control.</li>
                <li><strong>Support email / phone</strong> are recorded for administrators and future support screens.</li>
                <li>Values live in the key/value <code>system_settings</code> table and every change is written to the audit log as <code>platform.settings_updated</code>.</li>
            </ul>
        </div>
    </div>
</div>
@endsection
