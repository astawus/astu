<?php

namespace Tests\Feature;

use App\Models\School;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    protected function nonceFromCsp(string $header): string
    {
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([^']+)'/", $header);

        preg_match("/script-src 'self' 'nonce-([^']+)'/", $header, $matches);

        return $matches[1];
    }

    protected function assertBaselineHeaders($response): void
    {
        $reportUrl = url('/security/csp-report');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $response->assertHeader('Reporting-Endpoints', 'csp-endpoint="'.$reportUrl.'"');
        $response->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
    }

    /**
     * Run a callback with CSP reports written to a temporary log channel and
     * return the log contents.
     */
    protected function captureCspLog(callable $callback): string
    {
        $path = storage_path('logs/csp-test-'.bin2hex(random_bytes(6)).'.log');

        config()->set('logging.channels.csp_test', [
            'driver' => 'single',
            'path' => $path,
            'level' => 'warning',
            'replace_placeholders' => true,
        ]);
        config()->set('security.csp.log_channel', 'csp_test');
        Log::forgetChannel('csp_test');

        try {
            $callback();

            return is_file($path) ? (string) file_get_contents($path) : '';
        } finally {
            Log::forgetChannel('csp_test');
            @unlink($path);
        }
    }

    public function test_public_pages_send_baseline_headers_and_nonce_csp(): void
    {
        $response = $this->get(route('login'))->assertOk();

        $this->assertBaselineHeaders($response);
        $response->assertHeaderMissing('Strict-Transport-Security');

        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("base-uri 'self'", $policy);
        $this->assertStringContainsString("form-action 'self'", $policy);
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertStringContainsString("img-src 'self' data:", $policy);
        $this->assertStringContainsString("connect-src 'self'", $policy);
        $this->assertStringContainsString("style-src 'self'", $policy);
        $this->assertStringNotContainsString("style-src 'self' 'unsafe-inline'", $policy);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
        $this->assertStringNotContainsString('unsafe-eval', $policy);
        $this->assertStringContainsString('report-uri '.url('/security/csp-report'), $policy);
        $this->assertStringContainsString('report-to csp-endpoint', $policy);

        $nonce = $this->nonceFromCsp($policy);
        $this->assertNotSame('', $nonce);

        $response->assertSee('assets/app.js', false);
        $response->assertSee('assets/app.css', false);
    }

    public function test_rendered_app_pages_reference_external_js_with_consistent_nonce_and_no_inline_handlers(): void
    {
        $school = School::factory()->create(['name' => 'CSP Academy']);
        $admin = $this->userWithRole($school, 'school_admin');

        $response = $this->actingAs($admin)->get(route('settings.index'))->assertOk();

        $this->assertBaselineHeaders($response);
        $policy = (string) $response->headers->get('Content-Security-Policy');
        $nonce = $this->nonceFromCsp($policy);

        $html = $response->getContent();
        $this->assertStringContainsString('assets/app.js', $html);
        $this->assertStringContainsString('<script nonce="'.$nonce.'">', $html);
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)(?![^>]*\bnonce=)[^>]*>/i', $html);
        $this->assertDoesNotMatchRegularExpression('/\son(?:click|submit|change|input|load|error|keyup|keydown)="/i', $html);
        $this->assertDoesNotMatchRegularExpression('/\sstyle="/i', $html);
        $this->assertStringNotContainsString('<style', $html);

        // Confirmation and auto-submit behaviour is carried by data attributes.
        $users = $this->actingAs($admin)->get(route('users.index'))->assertOk();
        $usersHtml = $users->getContent();
        $this->assertStringContainsString('data-confirm="', $usersHtml);
        $this->assertDoesNotMatchRegularExpression('/\son(?:click|submit|change|input|load|error|keyup|keydown)="/i', $usersHtml);
    }

    public function test_csp_covered_views_contain_no_inline_style_attributes_or_style_blocks(): void
    {
        $excluded = [
            DIRECTORY_SEPARATOR.'emails'.DIRECTORY_SEPARATOR,
            DIRECTORY_SEPARATOR.'results'.DIRECTORY_SEPARATOR.'pdf'.DIRECTORY_SEPARATOR,
            DIRECTORY_SEPARATOR.'certificates'.DIRECTORY_SEPARATOR.'pdf'.DIRECTORY_SEPARATOR,
            DIRECTORY_SEPARATOR.'timetable'.DIRECTORY_SEPARATOR.'pdf'.DIRECTORY_SEPARATOR,
            DIRECTORY_SEPARATOR.'finance'.DIRECTORY_SEPARATOR.'payments'.DIRECTORY_SEPARATOR.'receipt-pdf.blade.php',
            DIRECTORY_SEPARATOR.'library'.DIRECTORY_SEPARATOR.'pdf'.DIRECTORY_SEPARATOR,
            DIRECTORY_SEPARATOR.'attendance'.DIRECTORY_SEPARATOR.'pdf'.DIRECTORY_SEPARATOR,
            DIRECTORY_SEPARATOR.'reports'.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'pdf'.DIRECTORY_SEPARATOR,
            DIRECTORY_SEPARATOR.'students'.DIRECTORY_SEPARATOR.'pdf'.DIRECTORY_SEPARATOR,
        ];

        foreach (File::allFiles(resource_path('views')) as $file) {
            $path = $file->getPathname();

            foreach ($excluded as $excludedPath) {
                if (str_contains($path, $excludedPath)) {
                    continue 2;
                }
            }

            $contents = $file->getContents();
            $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $contents, $path.' contains an inline style attribute.');
            $this->assertDoesNotMatchRegularExpression('/<style[\s>]/i', $contents, $path.' contains a style block.');
        }
    }

    public function test_public_pages_render_without_inline_styles(): void
    {
        $school = School::factory()->create(['name' => 'CSP Public Academy']);

        $responses = [
            $this->get(route('login'))->assertOk(),
            $this->get(route('public.home'))->assertOk(),
            $this->get(route('public.school', $school))->assertOk(),
        ];

        foreach ($responses as $response) {
            $html = $response->getContent();
            $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $html);
            $this->assertStringNotContainsString('<style', $html);
        }
    }

    public function test_nonce_is_unique_per_request_and_matches_header(): void
    {
        $first = $this->get(route('login'))->assertOk();
        $second = $this->get(route('login'))->assertOk();

        $firstNonce = $this->nonceFromCsp((string) $first->headers->get('Content-Security-Policy'));
        $secondNonce = $this->nonceFromCsp((string) $second->headers->get('Content-Security-Policy'));

        $this->assertNotSame($firstNonce, $secondNonce);
    }

    public function test_api_and_error_responses_also_receive_security_headers(): void
    {
        $api = $this->getJson('/api/v1/students')->assertUnauthorized();
        $this->assertBaselineHeaders($api);
        $this->assertStringContainsString("default-src 'self'", (string) $api->headers->get('Content-Security-Policy'));

        $missing = $this->get('/definitely-not-a-real-route')->assertNotFound();
        $this->assertBaselineHeaders($missing);
        $policy = (string) $missing->headers->get('Content-Security-Policy');
        $this->assertNotSame('', $this->nonceFromCsp($policy));
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
    }

    public function test_hsts_is_added_only_for_secure_requests(): void
    {
        $this->get('https://localhost/login')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_trusted_proxy_https_forwarding_enables_hsts_and_untrusted_forwarding_is_ignored(): void
    {
        config()->set('trustedproxy.proxies', '203.0.113.10');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->withHeader('X-Forwarded-Proto', 'https')
            ->get('http://localhost/login')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->withHeader('X-Forwarded-Proto', 'https')
            ->get('http://localhost/login')
            ->assertOk()
            ->assertHeaderMissing('Strict-Transport-Security');

        config()->set('trustedproxy.proxies', null);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->withHeader('X-Forwarded-Proto', 'https')
            ->get('http://localhost/login')
            ->assertOk()
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_csp_report_only_mode_uses_report_only_header_for_app_and_error_responses(): void
    {
        config()->set('security.csp.report_only', true);

        $login = $this->get(route('login'))->assertOk();

        $this->assertBaselineHeaders($login);
        $login->assertHeaderMissing('Content-Security-Policy');

        $policy = (string) $login->headers->get('Content-Security-Policy-Report-Only');
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("style-src 'self'", $policy);
        $this->assertStringContainsString('report-uri '.url('/security/csp-report'), $policy);
        $this->assertNotSame('', $this->nonceFromCsp($policy));

        $missing = $this->get('/definitely-not-a-real-route')->assertNotFound();
        $missing->assertHeaderMissing('Content-Security-Policy');
        $this->assertStringContainsString(
            "frame-ancestors 'none'",
            (string) $missing->headers->get('Content-Security-Policy-Report-Only'),
        );
    }

    public function test_legacy_csp_report_is_sanitized_and_logged(): void
    {
        $raw = json_encode([
            'csp-report' => [
                'document-uri' => 'https://localhost/settings?tab=security',
                'referrer' => 'https://localhost/',
                'violated-directive' => 'script-src-elem',
                'blocked-uri' => 'inline',
                'source-file' => 'https://localhost/assets/app.js',
                'line-number' => 12,
                'column-number' => 34,
                'status-code' => 200,
                'script-sample' => "alert(1)\nsecond line",
                'original-policy' => "default-src 'self'; script-src 'self'",
                'disposition' => 'enforce',
            ],
        ], JSON_THROW_ON_ERROR);

        $log = $this->captureCspLog(function () use ($raw): void {
            $response = $this->call('POST', route('security.csp-report'), [], [], [], [
                'CONTENT_TYPE' => 'application/csp-report',
            ], $raw);

            $response->assertNoContent();
            $this->assertBaselineHeaders($response);
        });

        $this->assertStringContainsString('csp.violation', $log);
        $this->assertStringContainsString('"effective_directive":"script-src-elem"', $log);
        $this->assertStringContainsString('"blocked_uri":"inline"', $log);
        $this->assertStringContainsString('"document_uri":"https://localhost/settings?tab=security"', $log);
        $this->assertStringContainsString('"line_number":12', $log);
        $this->assertStringContainsString('"status_code":200', $log);
        $this->assertStringContainsString('alert(1) second line', $log);
        $this->assertStringNotContainsString("alert(1)\nsecond line", $log);
        $this->assertSame(1, substr_count($log, 'csp.violation'));
    }

    public function test_reporting_api_batch_logs_only_csp_violations_with_camel_case_fields(): void
    {
        $raw = json_encode([
            [
                'type' => 'csp-violation',
                'age' => 10,
                'url' => 'https://localhost/settings',
                'body' => [
                    'documentURL' => 'https://localhost/settings',
                    'blockedURL' => 'https://evil.example/x.js',
                    'effectiveDirective' => 'script-src-elem',
                    'sourceFile' => 'https://localhost/settings',
                    'lineNumber' => 5,
                    'columnNumber' => 9,
                    'statusCode' => 200,
                    'sample' => 'bad()',
                    'originalPolicy' => "script-src 'self'",
                    'disposition' => 'enforce',
                ],
            ],
            [
                'type' => 'deprecation',
                'body' => ['id' => 'ignored-report'],
            ],
            [
                'type' => 'csp-violation',
                'body' => [
                    'documentURL' => 'https://localhost/settings',
                    'blockedURL' => 'inline',
                    'effectiveDirective' => 'style-src-elem',
                    'lineNumber' => 2,
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $log = $this->captureCspLog(function () use ($raw): void {
            $this->call('POST', route('security.csp-report'), [], [], [], [
                'CONTENT_TYPE' => 'application/reports+json; charset=utf-8',
            ], $raw)->assertNoContent();
        });

        $this->assertStringContainsString('"count":2', $log);
        $this->assertStringContainsString('"blocked_uri":"https://evil.example/x.js"', $log);
        $this->assertStringContainsString('"effective_directive":"script-src-elem"', $log);
        $this->assertStringContainsString('"effective_directive":"style-src-elem"', $log);
        $this->assertStringContainsString('"line_number":5', $log);
        $this->assertStringNotContainsString('ignored-report', $log);
        $this->assertSame(1, substr_count($log, 'csp.violation'));
    }

    public function test_csp_report_endpoint_rejects_unsupported_malformed_oversized_and_excessive_payloads(): void
    {
        $log = $this->captureCspLog(function (): void {
            $this->call('POST', route('security.csp-report'), [], [], [], [
                'CONTENT_TYPE' => 'text/plain',
            ], 'report')->assertStatus(415)->assertJson(['message' => 'Unsupported CSP report content type.']);

            $this->call('POST', route('security.csp-report'), [], [], [], [
                'CONTENT_TYPE' => 'application/csp-report',
            ], '{not-json')->assertStatus(400)->assertJson(['message' => 'Invalid CSP report payload.']);

            $this->call('POST', route('security.csp-report'), [], [], [], [
                'CONTENT_TYPE' => 'application/csp-report',
            ], json_encode(['csp-report' => []], JSON_THROW_ON_ERROR))
                ->assertStatus(400)
                ->assertJson(['message' => 'Invalid CSP report payload.']);

            $this->call('POST', route('security.csp-report'), [], [], [], [
                'CONTENT_TYPE' => 'application/reports+json',
            ], json_encode(['not-a-list' => true], JSON_THROW_ON_ERROR))
                ->assertStatus(400)
                ->assertJson(['message' => 'Invalid CSP report payload.']);

            $this->call('POST', route('security.csp-report'), [], [], [], [
                'CONTENT_TYPE' => 'application/reports+json',
            ], json_encode([['type' => 'csp-violation', 'body' => 'wrong']], JSON_THROW_ON_ERROR))
                ->assertStatus(400)
                ->assertJson(['message' => 'Invalid CSP report payload.']);

            config()->set('security.csp.max_body_bytes', 64);
            $this->call('POST', route('security.csp-report'), [], [], [], [
                'CONTENT_TYPE' => 'application/csp-report',
            ], str_repeat('x', 65))->assertStatus(413)->assertJson(['message' => 'CSP report payload is too large.']);

            config()->set('security.csp.max_body_bytes', 65536);
            config()->set('security.csp.max_reports_per_payload', 1);
            $payload = json_encode([
                ['type' => 'csp-violation', 'body' => ['effectiveDirective' => 'script-src-elem']],
                ['type' => 'csp-violation', 'body' => ['effectiveDirective' => 'style-src-elem']],
            ], JSON_THROW_ON_ERROR);
            $this->call('POST', route('security.csp-report'), [], [], [], [
                'CONTENT_TYPE' => 'application/reports+json',
            ], $payload)
                ->assertStatus(413)
                ->assertJson(['message' => 'CSP report payload contains too many entries.']);
        });

        $this->assertSame('', $log);
    }

    public function test_csp_report_endpoint_is_rate_limited_per_ip(): void
    {
        config()->set('security.csp.reports_per_minute', 2);

        $raw = json_encode([
            'csp-report' => [
                'effective-directive' => 'script-src-elem',
                'blocked-uri' => 'inline',
            ],
        ], JSON_THROW_ON_ERROR);

        $log = $this->captureCspLog(function () use ($raw): void {
            $send = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->call('POST', route('security.csp-report'), [], [], [], [
                    'CONTENT_TYPE' => 'application/csp-report',
                ], $raw);

            $send('198.51.100.10')->assertNoContent();
            $send('198.51.100.10')->assertNoContent();
            $send('198.51.100.10')->assertStatus(429);
            $send('198.51.100.11')->assertNoContent();
        });

        $this->assertSame(3, substr_count($log, 'csp.violation'));
    }
}
