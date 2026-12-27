<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PwaBaselineTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function requireNode(): void
    {
        static $available = null;

        if ($available === null) {
            $process = new Process(['node', '--version']);
            $process->run();
            $available = $process->isSuccessful();
        }

        if (! $available) {
            $this->markTestSkipped('Node.js is required to syntax-check browser scripts.');
        }
    }

    public function test_manifest_declares_an_installable_pwa_with_existing_png_icons(): void
    {
        $manifest = json_decode(
            File::get(public_path('manifest.webmanifest')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertSame('IEMS — Integrated Education Management System', $manifest['name']);
        $this->assertSame('IEMS', $manifest['short_name']);
        $this->assertSame('./', $manifest['start_url']);
        $this->assertSame('./', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('#f4f6fb', $manifest['background_color']);
        $this->assertSame('#0f2b46', $manifest['theme_color']);
        $this->assertSame('en', $manifest['lang']);
        $this->assertNotEmpty($manifest['description']);

        $icons = collect($manifest['icons'])->keyBy(fn (array $icon) => $icon['sizes'].' '.$icon['purpose']);

        $this->assertTrue($icons->has('192x192 any'));
        $this->assertTrue($icons->has('512x512 any'));
        $this->assertTrue($icons->has('512x512 maskable'));

        foreach ($manifest['icons'] as $icon) {
            $path = public_path($icon['src']);
            $this->assertFileExists($path);
            [$width, $height] = getimagesize($path);
            $this->assertSame($icon['sizes'], $width.'x'.$height);
            $this->assertSame('image/png', $icon['type']);
            $this->assertSame('image/png', getimagesize($path)['mime']);
        }
    }

    public function test_service_worker_precaches_static_files_and_never_caches_api_or_authenticated_pages(): void
    {
        $worker = File::get(public_path('sw.js'));

        $this->assertStringContainsString('CACHE_PREFIX', $worker);
        $this->assertStringContainsString("const CACHE_NAME = CACHE_PREFIX + 'v2';", $worker);
        $this->assertStringContainsString('self.skipWaiting()', $worker);
        $this->assertStringContainsString('self.clients.claim()', $worker);
        $this->assertStringContainsString("request.method !== 'GET'", $worker);
        $this->assertStringContainsString("request.mode === 'navigate'", $worker);
        $this->assertStringContainsString("url.pathname.indexOf('/api/') !== -1", $worker);
        $this->assertStringContainsString("scopedUrl('offline.html')", $worker);
        $this->assertStringContainsString("cacheablePrefixes = [scopePath + 'assets/', scopePath + 'vendor/']", $worker);
        $this->assertStringContainsString('cache.put(request, response.clone())', $worker);
        $this->assertStringContainsString("response.type === 'basic'", $worker);

        $this->assertSame(1, preg_match('/const PRECACHE_PATHS = \[(.*?)\];/s', $worker, $matches));
        $this->assertGreaterThan(0, preg_match_all("/'([^']+)'/", $matches[1], $precacheMatches));

        $precache = $precacheMatches[1];

        $this->assertContains('offline.html', $precache);
        $this->assertContains('manifest.webmanifest', $precache);
        $this->assertContains('assets/app.css', $precache);
        $this->assertContains('assets/app.js', $precache);
        $this->assertContains('assets/theme.js', $precache);
        $this->assertContains('vendor/bootstrap/bootstrap.min.css', $precache);

        foreach ($precache as $path) {
            $this->assertFileExists(public_path($path), 'Service worker precache file is missing: '.$path);
        }

        // Navigation fallback is network-first and returns the static offline page,
        // never an authenticated response cached for another user.
        $navigateHandler = substr(
            $worker,
            (int) strpos($worker, "if (request.mode === 'navigate')"),
            (int) strpos($worker, 'const cacheablePrefixes') - (int) strpos($worker, "if (request.mode === 'navigate')")
        );

        $this->assertStringContainsString('fetch(request)', $navigateHandler);
        $this->assertStringContainsString("caches.match(scopedUrl('offline.html'))", $navigateHandler);
        $this->assertStringNotContainsString('cache.put', $navigateHandler);
        $this->assertStringNotContainsString('caches.open', $navigateHandler);
    }

    public function test_all_html_layouts_load_pwa_metadata_and_register_the_service_worker(): void
    {
        $layouts = [
            'layouts/app.blade.php',
            'auth/login.blade.php',
            'auth/two-factor.blade.php',
            'public/home.blade.php',
            'public/school.blade.php',
            'public/verify.blade.php',
            'errors/layout.blade.php',
        ];

        foreach ($layouts as $layout) {
            $contents = File::get(resource_path('views/'.$layout));

            $this->assertStringContainsString("@include('partials.pwa')", $contents, $layout.' does not include the PWA metadata partial.');
        }

        $partial = File::get(resource_path('views/partials/pwa.blade.php'));

        foreach ([
            'rel="manifest"',
            'name="theme-color"',
            'name="mobile-web-app-capable"',
            'name="apple-mobile-web-app-capable"',
            'rel="apple-touch-icon"',
            'rel="icon"',
            'assets/pwa/apple-touch-icon.png',
            'assets/pwa/icon-192.png',
        ] as $snippet) {
            $this->assertStringContainsString($snippet, $partial);
        }

        $appJs = File::get(public_path('assets/app.js'));

        $this->assertStringContainsString('function registerServiceWorker()', $appJs);
        $this->assertStringContainsString("new URL('sw.js', manifestLink.href)", $appJs);
        $this->assertStringContainsString("new URL('./', manifestLink.href)", $appJs);
        $this->assertStringContainsString('navigator.serviceWorker.register(', $appJs);
        $this->assertStringContainsString("document.readyState === 'loading'", $appJs);

        $response = $this->get(route('login'))->assertOk();
        $html = (string) $response->getContent();

        $this->assertStringContainsString('manifest.webmanifest', $html);
        $this->assertStringContainsString('name="theme-color" content="#0f2b46"', $html);
        $this->assertStringContainsString('assets/pwa/apple-touch-icon.png', $html);

        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("manifest-src 'self'", $policy);
        $this->assertStringContainsString("worker-src 'self'", $policy);
    }

    public function test_offline_page_is_accessible_and_states_that_data_is_not_cached(): void
    {
        $html = File::get(public_path('offline.html'));
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);

        $this->assertSame(1, $xpath->query('//html[@lang="en"]')->length);
        $this->assertSame(1, $xpath->query('//title[contains(., "Offline")]')->length);
        $this->assertSame(1, $xpath->query('//a[contains(concat(" ", normalize-space(@class), " "), " skip-link ") and @href="#main-content"]')->length);
        $this->assertSame(1, $xpath->query('//main[@id="main-content"][@tabindex="-1"]')->length);
        $this->assertSame(1, $xpath->query('//p[contains(., "not cached for offline use")]')->length);
        $this->assertSame(0, $xpath->query('//script')->length);
        $this->assertSame(0, $xpath->query('//*[@style]')->length);
        $this->assertGreaterThan(0, $xpath->query('//a[@href="./"]')->length);

        foreach ($xpath->query('//link[@rel="stylesheet"]/@href | //link[@rel="manifest"]/@href') as $attribute) {
            $href = trim((string) $attribute->nodeValue);

            if ($href === '' || str_starts_with($href, 'http://') || str_starts_with($href, 'https://')) {
                continue;
            }

            $this->assertFileExists(public_path(ltrim($href, '/')));
        }
    }

    public function test_pwa_and_sdk_scripts_have_valid_javascript_syntax(): void
    {
        $this->requireNode();

        foreach ([
            public_path('sw.js'),
            public_path('assets/app.js'),
            public_path('assets/theme.js'),
            public_path('assets/iems-api-client.js'),
            public_path('assets/attendance-offline.js'),
        ] as $script) {
            $process = new Process(['node', '--check', $script]);
            $process->run();

            $this->assertTrue(
                $process->isSuccessful(),
                'JavaScript syntax check failed for '.$script.': '.trim($process->getErrorOutput())
            );
        }
    }
}
