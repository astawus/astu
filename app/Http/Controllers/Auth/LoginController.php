<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = Str::lower($credentials['login']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'login' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        $login = trim($credentials['login']);
        $column = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        if (! Auth::attempt([$column => $login, 'password' => $credentials['password']], $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'login' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        /** @var User $user */
        $user = Auth::user();

        if (! $user->isActive()) {
            Auth::logout();
            $request->session()->invalidate();

            throw ValidationException::withMessages([
                'login' => 'Your account has been suspended. Contact your school administrator.',
            ]);
        }

        $user->loadMissing('school');

        if ($user->school && $user->school->status !== 'active' && ! $user->isPlatformAdmin()) {
            Auth::logout();
            $request->session()->invalidate();

            throw ValidationException::withMessages([
                'login' => "Your school is currently {$user->school->status}. Contact the platform administrator.",
            ]);
        }

        if ($user->hasTwoFactorEnabled()) {
            $remember = $request->boolean('remember');

            $this->audit('auth.two_factor_challenge_issued', $user, 'Two-factor authentication challenge issued');

            Auth::logout();
            $request->session()->regenerate();
            $request->session()->forget(TwoFactorService::ENROLLMENT_REQUIRED_SESSION_KEY);
            $request->session()->put(TwoFactorService::PENDING_USER_SESSION_KEY, $user->id);
            $request->session()->put(TwoFactorService::PENDING_REMEMBER_SESSION_KEY, $remember);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();

        if ($user->isPrivileged()) {
            $request->session()->put(TwoFactorService::ENROLLMENT_REQUIRED_SESSION_KEY, true);
        } else {
            $request->session()->forget(TwoFactorService::ENROLLMENT_REQUIRED_SESSION_KEY);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $this->audit('auth.login', $user, 'User signed in');

        if ($user->must_change_password) {
            return redirect()->route('profile.password.edit');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->audit('auth.logout', $request->user(), 'User signed out');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
