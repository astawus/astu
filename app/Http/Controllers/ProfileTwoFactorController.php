<?php

namespace App\Http\Controllers;

use App\Services\CredentialRevocationService;
use App\Services\TwoFactorService;
use App\Support\QrCode;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileTwoFactorController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();
        $secret = $user->two_factor_secret;
        $provisioningUri = null;
        $qrSvg = null;

        if (is_string($secret) && $secret !== '' && ! $user->hasTwoFactorEnabled()) {
            $provisioningUri = Totp::provisioningUri($secret);
            $qrSvg = new HtmlString(QrCode::svg($provisioningUri));
        }

        return view('profile.two-factor', [
            'user' => $user,
            'secret' => is_string($secret) && $secret !== '' ? $secret : null,
            'provisioningUri' => $provisioningUri,
            'qrSvg' => $qrSvg,
            'enabled' => $user->hasTwoFactorEnabled(),
            'privileged' => $user->isPrivileged(),
        ]);
    }

    public function setup(Request $request, TwoFactorService $service): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return back()->with('error', 'Two-factor authentication is already enabled for this account.');
        }

        $service->prepare($user);

        $this->audit('auth.two_factor_setup_started', $user, 'Two-factor authentication setup started');

        return redirect()->route('profile.two-factor.edit')
            ->with('success', 'Scan the QR code or enter the secret key in your authenticator app, then confirm with the current 6-digit code.');
    }

    public function confirm(Request $request, TwoFactorService $service): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return back()->with('error', 'Two-factor authentication is already enabled for this account.');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:30'],
        ]);

        $codes = $service->confirm($user, trim($data['code']));

        if ($codes === null) {
            $this->audit('auth.two_factor_confirm_failed', $user, 'Two-factor authentication confirmation failed');

            throw ValidationException::withMessages([
                'code' => 'The authentication code is invalid. Generate a new code and try again.',
            ]);
        }

        $request->session()->forget(TwoFactorService::ENROLLMENT_REQUIRED_SESSION_KEY);

        $this->audit('auth.two_factor_enabled', $user, 'Two-factor authentication enabled');

        return redirect()->route('profile.two-factor.edit')
            ->with('success', 'Two-factor authentication is now enabled. Store these recovery codes securely; they will not be shown again.')
            ->with('recovery_codes', $codes);
    }

    public function disable(Request $request, TwoFactorService $service, CredentialRevocationService $revocation): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return back()->with('error', 'Two-factor authentication is not enabled for this account.');
        }

        if ($user->isPrivileged()) {
            throw ValidationException::withMessages([
                'current_password' => 'Two-factor authentication is required for privileged accounts and cannot be disabled.',
            ]);
        }

        $service->disable($user);
        $tokens = $revocation->revokeTokens($user);

        $this->audit('auth.two_factor_disabled', $user, "User disabled two-factor authentication; revoked {$tokens} API token(s)");

        return redirect()->route('profile.two-factor.edit')
            ->with('success', 'Two-factor authentication disabled. Existing API tokens were revoked.');
    }

    public function regenerateRecoveryCodes(Request $request, TwoFactorService $service): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'code' => ['required', 'string', 'max:30'],
        ]);

        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return back()->with('error', 'Two-factor authentication is not enabled for this account.');
        }

        $throttleKey = 'two-factor-regenerate:'.$user->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'code' => "Too many authentication attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        $result = $service->verify($user, trim($data['code']));

        if (! $result['valid']) {
            RateLimiter::hit($throttleKey, 60);
            $this->audit('auth.two_factor_recovery_codes_regenerate_failed', $user, 'Two-factor recovery code regeneration failed');

            throw ValidationException::withMessages([
                'code' => 'The authentication code is invalid.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        $codes = $service->regenerateRecoveryCodes($user);

        $this->audit('auth.two_factor_recovery_codes_regenerated', $user, 'Two-factor authentication recovery codes regenerated; previous codes invalidated');

        return redirect()->route('profile.two-factor.edit')
            ->with('success', 'Recovery codes regenerated. Previous recovery codes no longer work.')
            ->with('recovery_codes', $codes);
    }
}
