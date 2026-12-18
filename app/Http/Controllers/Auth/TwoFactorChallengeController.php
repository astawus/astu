<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->pendingUser($request);

        if (! $user || ! $user->hasTwoFactorEnabled() || ! $user->isActive()) {
            $this->clearPending($request);

            return redirect()->route('login')
                ->withErrors(['login' => 'Your sign-in session has expired. Please sign in again.']);
        }

        return view('auth.two-factor');
    }

    public function verify(Request $request, TwoFactorService $service): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30'],
        ]);

        $user = $this->pendingUser($request);

        if (! $user || ! $user->hasTwoFactorEnabled() || ! $user->isActive()) {
            $this->clearPending($request);

            return redirect()->route('login')
                ->withErrors(['login' => 'Your sign-in session has expired. Please sign in again.']);
        }

        $user->loadMissing('school');

        if ($user->school && $user->school->status !== 'active' && ! $user->isPlatformAdmin()) {
            $this->clearPending($request);

            return redirect()->route('login')
                ->withErrors(['login' => "Your school is currently {$user->school->status}. Contact the platform administrator."]);
        }

        $throttleKey = 'two-factor:'.$user->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'code' => "Too many authentication attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        $result = $service->verify($user, trim($data['code']));

        if (! $result['valid']) {
            RateLimiter::hit($throttleKey, 60);
            $this->audit('auth.two_factor_failed', $user, 'Two-factor authentication challenge failed');

            throw ValidationException::withMessages([
                'code' => 'The authentication code is invalid.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        $remember = (bool) $request->session()->pull(TwoFactorService::PENDING_REMEMBER_SESSION_KEY, false);
        $this->clearPending($request);

        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->forget(TwoFactorService::ENROLLMENT_REQUIRED_SESSION_KEY);

        $user->forceFill(['last_login_at' => now()])->save();

        $this->audit('auth.login', $user, 'User signed in');
        $this->audit('auth.two_factor_passed', $user, 'Two-factor authentication passed via '.$result['method']);

        if ($result['method'] === 'recovery') {
            $message = 'Signed in with a recovery code. '.$result['remaining_recovery_codes'].' recovery code(s) remaining.';
        } else {
            $message = 'Two-factor authentication passed.';
        }

        if ($user->must_change_password) {
            return redirect()->route('profile.password.edit')->with('warning', $message);
        }

        return redirect()->intended(route('dashboard'))->with('success', $message);
    }

    private function pendingUser(Request $request): ?User
    {
        $userId = $request->session()->get(TwoFactorService::PENDING_USER_SESSION_KEY);

        return $userId ? User::query()->find($userId) : null;
    }

    private function clearPending(Request $request): void
    {
        $request->session()->forget([
            TwoFactorService::PENDING_USER_SESSION_KEY,
            TwoFactorService::PENDING_REMEMBER_SESSION_KEY,
        ]);
    }
}
