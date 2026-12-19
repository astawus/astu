@extends('layouts.app')

@section('title', 'My profile')
@section('header', 'My profile')

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="avatar-circle iems-avatar-56">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                    <div>
                        <div class="fw-bold fs-5">{{ $user->name }}</div>
                        <div class="text-muted small">{{ $user->email }}</div>
                    </div>
                </div>
                <dl class="row mb-0 small">
                    <dt class="col-5 text-muted">Username</dt><dd class="col-7">{{ $user->username ?? '-' }}</dd>
                    <dt class="col-5 text-muted">Phone</dt><dd class="col-7">{{ $user->phone ?? '-' }}</dd>
                    <dt class="col-5 text-muted">School</dt><dd class="col-7">{{ $user->school?->name ?? 'Platform' }}</dd>
                    <dt class="col-5 text-muted">Roles</dt><dd class="col-7">{{ $user->applicableRoles()->pluck('name')->implode(', ') ?: '-' }}</dd>
                    <dt class="col-5 text-muted">Last login</dt><dd class="col-7">{{ $user->last_login_at?->format('d M Y H:i') ?? '-' }}</dd>
                </dl>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <a href="{{ route('profile.password.edit') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-key me-1" aria-hidden="true"></i> Change password</a>
                    <a href="{{ route('profile.two-factor.edit') }}" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-shield-lock me-1" aria-hidden="true"></i> Two-factor authentication
                        @if ($user->hasTwoFactorEnabled())
                            <span class="badge-soft green ms-1">On</span>
                        @elseif ($user->isPrivileged())
                            <span class="badge-soft amber ms-1">Required</span>
                        @endif
                    </a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-person-lines-fill me-1" aria-hidden="true"></i> Edit profile details</div>
            <div class="card-body">
                <form method="POST" action="{{ route('profile.update') }}" class="row g-2">
                    @csrf @method('PUT')
                    <div class="col-12">
                        <label class="form-label">Full name *</label>
                        <input name="name" value="{{ old('name', $user->name) }}" class="form-control form-control-sm" required maxlength="120" aria-label="Full name">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" value="{{ old('email', $user->email) }}" class="form-control form-control-sm" required maxlength="150" aria-label="Email">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Phone</label>
                        <input name="phone" value="{{ old('phone', $user->phone) }}" class="form-control form-control-sm" maxlength="30" placeholder="+2519..." aria-label="Phone">
                    </div>
                    <div class="col-12 small text-muted">
                        Your username and role are managed by your school administrator. Changes to your profile are recorded in the audit log.
                    </div>
                    <div class="col-12 d-flex justify-content-end">
                        <button class="btn btn-sm btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save profile</button>
                    </div>
                </form>
            </div>
        </div>
        <div class="card">
            <div class="card-header">Session security</div>
            <div class="card-body">
                <p class="text-muted mb-2">For security, always sign out when using a shared computer. Sessions expire after a period of inactivity.</p>
                <ul class="small text-muted mb-0">
                    <li>Passwords are stored using strong one-way hashing.</li>
                    <li>Two-factor authentication is required for privileged roles and optional for other accounts.</li>
                    <li>Five failed sign-in attempts temporarily lock the sign-in form for that account.</li>
                    <li>Contact your school administrator to change your username or role.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection
