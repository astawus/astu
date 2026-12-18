<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\TwoFactorService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorEnrollment
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isActive()) {
            return $next($request);
        }

        if (! $request->session()->get(TwoFactorService::ENROLLMENT_REQUIRED_SESSION_KEY, false)) {
            return $next($request);
        }

        if ($user->hasTwoFactorEnabled() || ! $user->isPrivileged()) {
            $request->session()->forget(TwoFactorService::ENROLLMENT_REQUIRED_SESSION_KEY);

            return $next($request);
        }

        if ($request->routeIs('profile.two-factor.*', 'profile.password.*', 'logout')) {
            return $next($request);
        }

        return redirect()->route('profile.two-factor.edit')
            ->with('warning', 'Two-factor authentication is required for privileged accounts. Set it up to continue.');
    }
}
