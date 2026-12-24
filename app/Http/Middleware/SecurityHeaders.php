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
    public static function apply(Response $response, ?string $nonce = null, ?string $profile = null): Response
    {
        $nonce ??= self::currentNonce();
        $reportUri = self::reportUrl();
        $profile ??= (string) request()->attributes->get('security_headers.profile', 'default');
        $packageRuntime = $profile === 'package_runtime';

        $response->headers->remove('Content-Security-Policy');
        $response->headers->remove('Content-Security-Policy-Report-Only');
        $response->headers->set(
            self::reportOnly() ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy',
            $packageRuntime
                ? self::packageRuntimePolicy($nonce, $reportUri)
                : self::policy($nonce, $reportUri),
        );
        $response->headers->set('Reporting-Endpoints', self::reportGroup().'="'.$reportUri.'"');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', $packageRuntime ? 'SAMEORIGIN' : 'DENY');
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

    /**
     * CSP for authenticated SCORM/H5P runtime assets.
     *
     * Package content is untrusted active content served into an iframe with
     * sandbox="allow-scripts" and no allow-same-origin, so it runs in an opaque
     * origin. The profile keeps frame-ancestors limited to the same-origin player
     * while allowing the package's own inline/eval scripts and styles, which the
     * sandbox contains without granting access to IEMS cookies or storage.
     */
    public static function packageRuntimePolicy(string $nonce, ?string $reportUri = null): string
    {
        $reportUri ??= self::reportUrl();
        $reportGroup = self::reportGroup();
        $origin = self::currentOrigin();

        return implode('; ', [
            "default-src 'self' {$origin} data: blob:",
            "script-src 'self' {$origin} 'nonce-{$nonce}' 'unsafe-inline' 'unsafe-eval' blob: data:",
            "style-src 'self' {$origin} 'unsafe-inline' blob:",
            "img-src 'self' {$origin} data: blob:",
            "font-src 'self' {$origin} data:",
            "connect-src 'self' {$origin}",
            "media-src 'self' {$origin} data: blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'none'",
            "frame-ancestors 'self' {$origin}",
            "worker-src 'self' {$origin} blob:",
            "manifest-src 'self' {$origin}",
            "report-uri {$reportUri}",
            "report-to {$reportGroup}",
        ]);
    }

    protected static function currentOrigin(): string
    {
        $request = request();
        $scheme = $request->getScheme();
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $request->getHost()) ?: 'localhost';
        $port = $request->getPort();

        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
            return $scheme.'://'.$host;
        }

        return $scheme.'://'.$host.':'.$port;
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
