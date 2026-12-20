<?php

use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\CspReportController;
use App\Http\Middleware\EnsurePasswordIsCurrent;
use App\Http\Middleware\EnsureTwoFactorEnrollment;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Provider callbacks are server-to-server: no session, no CSRF and no tenant context.
            Route::post('/sms/callback/{provider}', [WebhookController::class, 'sms'])->name('sms.callback');
            Route::post('/payments/callback/{provider}', [WebhookController::class, 'payment'])->name('payments.callback');

            // Browser CSP reports carry no session or CSRF token; the payload is
            // validated, capped and rate limited before sanitized logging.
            Route::post(SecurityHeaders::reportPath(), [CspReportController::class, 'store'])
                ->middleware('throttle:csp-reports')
                ->name('security.csp-report');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Browser hardening applies to every response, including API and provider callbacks.
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            ResolveTenant::class,
            EnsurePasswordIsCurrent::class,
            EnsureTwoFactorEnrollment::class,
        ]);

        // Resolve the tenant before route model binding so implicit bindings are
        // scoped to the active school, not only guarded inside controllers.
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            ResolveTenant::class,
        );

        $middleware->alias([
            'password.current' => EnsurePasswordIsCurrent::class,
            'abilities' => CheckAbilities::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Error responses are rendered outside the middleware pipeline, so apply
        // the same hardening headers here.
        $exceptions->respond(
            fn (Response $response) => SecurityHeaders::apply($response),
        );
    })->create();
