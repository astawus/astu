<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function __construct(protected TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $isApi = $request->is('api/*');

        if (! $user || ! $user->isActive()) {
            if ($user && ! $user->isActive()) {
                if ($isApi) {
                    abort(401, 'Your account has been suspended. Contact your school administrator.');
                }

                auth()->logout();
                $request->session()->invalidate();

                return redirect()->route('login')->withErrors([
                    'email' => 'Your account has been suspended. Contact your school administrator.',
                ]);
            }

            return $next($request);
        }

        if ($isApi && $user->must_change_password) {
            abort(403, 'Your password must be changed before using the API.');
        }

        if ($user->isPlatformAdmin()) {
            $activeSchoolId = $isApi
                ? $request->header('X-School-Id')
                : $request->session()->get('active_school_id');

            if ($activeSchoolId) {
                if (! ctype_digit((string) $activeSchoolId) || ! School::query()->whereKey((int) $activeSchoolId)->exists()) {
                    abort(404, 'The requested school does not exist.');
                }

                $this->tenant->set((int) $activeSchoolId, true, true);
            } else {
                $this->tenant->set(null, false, true);
            }
        } else {
            $schoolId = $user->school_id;

            if (! $schoolId) {
                $schoolId = $user->roles->pluck('pivot.school_id')->filter()->first();
            }

            $this->tenant->set($schoolId ? (int) $schoolId : null, true, false);

            if (! $schoolId && ! $user->hasRole('student') && ! $user->hasRole('parent')) {
                abort(403, 'Your account is not linked to a school.');
            }
        }

        if (! $isApi) {
            view()->share('tenantSchool', $this->tenant->id() ? School::query()->find($this->tenant->id()) : null);
            view()->share('isPlatformAdmin', $this->tenant->isPlatformAdmin());
        }

        return $next($request);
    }
}
