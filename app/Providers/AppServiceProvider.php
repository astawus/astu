<?php

namespace App\Providers;

use App\Services\Analytics\AnalyticsCacheInvalidator;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        $this->app->make(AnalyticsCacheInvalidator::class)->register();

        Blade::directive('cspNonce', fn (): string => '<?php echo e(\\App\\Http\\Middleware\\SecurityHeaders::currentNonce()); ?>');

        Gate::before(function ($user, string $ability) {
            if ($user->hasPermission($ability)) {
                return true;
            }

            return null;
        });

        Gate::define('viewAuditLog', fn ($user) => $user->hasPermission('audit.view'));

        RateLimiter::for('exports', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        RateLimiter::for('analytics', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        RateLimiter::for('reports', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        RateLimiter::for('api-auth', function (Request $request) {
            $login = strtolower((string) ($request->input('login') ?? $request->input('email') ?? $request->input('username') ?? ''));

            return Limit::perMinute(5)->by($login.'|'.$request->ip());
        });

        RateLimiter::for('csp-reports', function (Request $request) {
            return Limit::perMinute(max(1, (int) config('security.csp.reports_per_minute', 60)))
                ->by('csp-report|'.$request->ip());
        });
    }
}
