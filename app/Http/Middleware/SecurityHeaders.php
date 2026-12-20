<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Apply baseline browser security headers and a per-request CSP nonce.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = self::newNonce();

        // Share the nonce with every view rendered during this request so inline
        // scripts can be allow-listed without weakening script-src.
        $request->attributes->set('csp_nonce', $nonce);
        View::share('cspNonce', $nonce);

        $response = $next($request);

        return self::apply($response, $nonce);
    }

    /**
     * Apply the headers to a response, including responses rendered by the
     * exception handler outside the middleware pipeline.
     */
    public static function apply(Response $response, ?string $nonce = null): Response
    {
        $nonce ??= self::currentNonce();
        $reportUri = self::reportUrl();

        $response->headers->remove('Content-Security-Policy');
        $response->headers->remove('Content-Security-Policy-Report-Only');
        $response->headers->set(
            self::reportOnly() ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy',
            self::policy($nonce, $reportUri),
        );
        $response->headers->set('Reporting-Endpoints', self::reportGroup().'="'.$reportUri.'"');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        if (request()->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    public static function newNonce(): string
    {
        return base64_encode(random_bytes(18));
    }

    public static function currentNonce(): string
    {
        return (string) (request()->attributes->get('csp_nonce') ?: self::newNonce());
    }

    public static function policy(string $nonce, ?string $reportUri = null): string
    {
        $reportUri ??= self::reportUrl();
        $reportGroup = self::reportGroup();

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            // Inline style attributes were replaced by classes in public/assets/app.css;
            // stylesheets are same-origin only (pass 22, K-59).
            "style-src 'self'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
            "media-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "worker-src 'self'",
            "manifest-src 'self'",
            "report-uri {$reportUri}",
            "report-to {$reportGroup}",
        ]);
    }

    public static function reportPath(): string
    {
        return (string) config('security.csp.report_path', '/security/csp-report');
    }

    public static function reportUrl(): string
    {
        return url(self::reportPath());
    }

    public static function reportGroup(): string
    {
        return (string) config('security.csp.report_group', 'csp-endpoint');
    }

    public static function reportOnly(): bool
    {
        return filter_var(config('security.csp.report_only', false), FILTER_VALIDATE_BOOL);
    }
}
