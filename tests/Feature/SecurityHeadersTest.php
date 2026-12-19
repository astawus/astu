<?php

namespace Tests\Feature;

use App\Models\School;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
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
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $response->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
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
            DIRECTORY_SEPARATOR.'finance'.DIRECTORY_SEPARATOR.'payments'.DIRECTORY_SEPARATOR.'receipt-pdf.blade.php',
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
}
