@extends('layouts.app')

@section('title', 'Two-factor authentication')
@section('header', 'Two-factor authentication')
@section('subtitle', 'Protect your account with a time-based code from an authenticator app.')

@section('actions')
    <a href="{{ route('profile.edit') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to profile</a>
@endsection

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        @if (session('recovery_codes'))
            <div class="alert alert-warning">
                <div class="fw-semibold mb-2"><i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Save these recovery codes now</div>
                <p class="small mb-2">Each code can be used once if you lose access to your authenticator app. They will not be shown again.</p>
                <div class="row g-2">
                    @foreach (session('recovery_codes') as $recoveryCode)
                        <div class="col-sm-6 col-md-4"><code class="d-block bg-white border rounded px-2 py-1 text-center">{{ $recoveryCode }}</code></div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-shield-check me-1" aria-hidden="true"></i>Account protection</span>
                @if ($enabled)
                    <span class="badge-soft green">Enabled</span>
                @elseif ($privileged)
                    <span class="badge-soft amber">Required for your role</span>
                @else
                    <span class="badge-soft gray">Optional</span>
                @endif
            </div>
            <div class="card-body">
                @if ($enabled)
                    <div class="d-flex align-items-start gap-3 mb-4">
                        <div class="stat-icon green"><i class="bi bi-shield-check" aria-hidden="true"></i></div>
                        <div>
                            <div class="fw-semibold">Two-factor authentication is active</div>
                            <div class="small text-muted">
                                Enabled {{ $user->two_factor_confirmed_at?->format('d M Y H:i') ?? 'recently' }}.
                                {{ count($user->two_factor_recovery_codes ?? []) }} recovery code(s) remaining.
                            </div>
                        </div>
                    </div>

                    @if ($privileged)
                        <div class="alert alert-light border small mb-0">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                            Two-factor authentication is required for privileged accounts and cannot be disabled here. Contact a platform administrator if you need help.
                        </div>
                    @else
                        <form method="POST" action="{{ route('profile.two-factor.disable') }}" class="row g-2 align-items-end" data-confirm="Disable two-factor authentication for your account?">
                            @csrf
                            @method('DELETE')
                            <div class="col-md-8">
                                <label class="form-label" for="disable_current_password">Confirm your current password to disable</label>
                                <input type="password" class="form-control @error('current_password') is-invalid @enderror" id="disable_current_password" name="current_password" required autocomplete="current-password">
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-outline-danger w-100"><i class="bi bi-shield-x me-1" aria-hidden="true"></i>Disable 2FA</button>
                            </div>
                        </form>
                    @endif

                    <hr class="my-4">
                    <div class="small text-muted mb-2">
                        <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>
                        Regenerate recovery codes if they were lost or exposed. This invalidates all existing recovery codes and shows the new set once.
                    </div>
                    <form method="POST" action="{{ route('profile.two-factor.recovery-codes') }}" class="row g-2 align-items-end" data-confirm="Regenerate recovery codes? All existing recovery codes will stop working immediately.">
                        @csrf
                        <div class="col-md-4">
                            <label class="form-label" for="regenerate_current_password">Current password</label>
                            <input type="password" class="form-control @error('current_password') is-invalid @enderror" id="regenerate_current_password" name="current_password" required autocomplete="current-password">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="regenerate_code">Authenticator or recovery code</label>
                            <input type="text" class="form-control @error('code') is-invalid @enderror" id="regenerate_code" name="code" required maxlength="30" autocomplete="one-time-code" placeholder="123456 or XXXX-XXXX">
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Regenerate codes</button>
                        </div>
                    </form>
                @elseif ($secret)
                    <div class="alert alert-info small">
                        <i class="bi bi-phone me-1" aria-hidden="true"></i>
                        Scan this QR code with Microsoft Authenticator, Google Authenticator, Authy or another TOTP-compatible app, then enter the current 6-digit code to finish setup.
                    </div>

                    <div class="row g-4 align-items-center">
                        <div class="col-md-5 text-center">
                            <div class="border rounded p-3 bg-white d-inline-block qr-panel">
                                {!! $qrSvg !!}
                            </div>
                        </div>
                        <div class="col-md-7">
                            <div class="small text-muted mb-1">Manual entry key</div>
                            <div class="input-group mb-3">
                                <input type="text" class="form-control font-monospace" value="{{ $secret }}" readonly aria-label="Two-factor secret key">
                            </div>
                            <div class="small text-muted mb-1">Provisioning URI (for manual app setup)</div>
                            <textarea class="form-control form-control-sm font-monospace mb-3" rows="2" readonly aria-label="Two-factor provisioning URI">{{ $provisioningUri }}</textarea>

                            <form method="POST" action="{{ route('profile.two-factor.confirm') }}" class="row g-2">
                                @csrf
                                <div class="col-12">
                                    <label class="form-label" for="confirm_code">Current 6-digit code</label>
                                    <input type="text" class="form-control @error('code') is-invalid @enderror" id="confirm_code" name="code" required maxlength="30" inputmode="numeric" autocomplete="one-time-code" placeholder="123456">
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Confirm and enable 2FA</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <hr>
                    <form method="POST" action="{{ route('profile.two-factor.setup') }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-8">
                            <label class="form-label" for="restart_current_password">Need a new QR code? Confirm your current password</label>
                            <input type="password" class="form-control" id="restart_current_password" name="current_password" required autocomplete="current-password">
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-outline-secondary w-100">Generate new secret</button>
                        </div>
                    </form>
                @else
                    <div class="d-flex align-items-start gap-3 mb-3">
                        <div class="stat-icon {{ $privileged ? 'amber' : 'blue' }}"><i class="bi bi-shield-plus" aria-hidden="true"></i></div>
                        <div>
                            <div class="fw-semibold">
                                {{ $privileged ? 'Your role requires two-factor authentication' : 'Add a second sign-in step' }}
                            </div>
                            <div class="small text-muted">
                                @if ($privileged)
                                    You must set up an authenticator app before continuing to other pages.
                                @else
                                    After setup, signing in will require your password and a code from your authenticator app.
                                @endif
                            </div>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('profile.two-factor.setup') }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-8">
                            <label class="form-label" for="setup_current_password">Confirm your current password</label>
                            <input type="password" class="form-control @error('current_password') is-invalid @enderror" id="setup_current_password" name="current_password" required autocomplete="current-password">
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-qr-code me-1" aria-hidden="true"></i>Start 2FA setup</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
