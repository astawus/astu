<?php

namespace Tests\Feature;

use App\Models\School;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DarkModeTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    private function xpath(string $html): DOMXPath
    {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    public function test_all_html_layouts_load_theme_bootstrap_early_and_expose_accessible_toggles(): void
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
            $themeInitPosition = strpos($contents, "@include('partials.theme-init')");
            $stylesheetPosition = strpos($contents, "asset('assets/app.css')");

            $this->assertNotFalse($themeInitPosition, $layout.' does not bootstrap the theme before paint.');
            $this->assertNotFalse($stylesheetPosition, $layout.' does not load app.css.');
            $this->assertLessThan($stylesheetPosition, $themeInitPosition, $layout.' must bootstrap the theme before app.css.');
            $this->assertStringContainsString("@include('partials.theme-toggle'", $contents, $layout.' is missing the theme toggle.');

            preg_match_all("/asset\\('([^']+)'\\)/", $contents, $assetMatches);

            foreach ($assetMatches[1] as $asset) {
                $this->assertFileExists(public_path($asset), $layout.' references a missing local asset: '.$asset);
            }
        }

        $init = File::get(resource_path('views/partials/theme-init.blade.php'));
        $this->assertStringContainsString("<script src=\"{{ asset('assets/theme.js') }}\"></script>", $init);
        $this->assertStringNotContainsString('onload=', $init);
        $this->assertStringNotContainsString('style=', $init);

        $toggle = File::get(resource_path('views/partials/theme-toggle.blade.php'));
        $this->assertStringContainsString('type="button"', $toggle);
        $this->assertStringContainsString('data-theme-toggle', $toggle);
        $this->assertStringContainsString('aria-label="Switch to dark theme"', $toggle);
        $this->assertStringContainsString('title="Switch to dark theme"', $toggle);
        $this->assertStringContainsString('data-theme-icon', $toggle);
        $this->assertStringContainsString('aria-hidden="true"', $toggle);
        $this->assertStringNotContainsString('onclick=', $toggle);

        $script = File::get(public_path('assets/theme.js'));
        $this->assertStringContainsString("const STORAGE_KEY = 'iems.theme';", $script);
        $this->assertStringContainsString('root.setAttribute(\'data-bs-theme\', resolvedTheme());', $script);
        $this->assertStringContainsString('window.localStorage.getItem(STORAGE_KEY)', $script);
        $this->assertStringContainsString('window.localStorage.setItem(STORAGE_KEY, current)', $script);
        $this->assertStringContainsString("window.matchMedia('(prefers-color-scheme: dark)')", $script);
        $this->assertStringContainsString("document.querySelectorAll('[data-theme-toggle]')", $script);
        $this->assertStringContainsString("document.querySelectorAll('meta[name=\"theme-color\"]')", $script);
        $this->assertStringContainsString("window.addEventListener('storage'", $script);
        $this->assertStringContainsString('Chart.defaults.color = palette.text;', $script);
        $this->assertStringContainsString('Chart.defaults.borderColor = palette.grid;', $script);
        $this->assertStringContainsString('function refreshCharts()', $script);
        $this->assertStringContainsString('function themedChartColor(value, palette)', $script);
        $this->assertStringContainsString('window.IemsTheme = {', $script);
        $this->assertStringContainsString("document.dispatchEvent(new CustomEvent('iems:themechange'", $script);
    }

    public function test_rendered_pages_include_external_theme_script_and_labelled_toggle(): void
    {
        $school = School::factory()->create(['name' => 'Theme Test Academy']);
        $admin = $this->userWithRole($school, 'school_admin');

        $responses = [
            'login' => $this->get(route('login'))->assertOk(),
            'public home' => $this->get(route('public.home'))->assertOk(),
            'public school' => $this->get(route('public.school', $school))->assertOk(),
            'public verify' => $this->get(route('public.verify', 'VER-UNKNOWN'))->assertOk(),
            'error page' => $this->get('/definitely-not-a-real-theme-route')->assertNotFound(),
            'authenticated settings' => $this->actingAs($admin)->get(route('settings.index'))->assertOk(),
        ];

        foreach ($responses as $context => $response) {
            $xpath = $this->xpath((string) $response->getContent());

            $this->assertSame(1, $xpath->query('//script[@src and contains(@src, "assets/theme.js")]')->length, $context.': theme.js is not loaded.');
            $this->assertSame(0, $xpath->query('//script[not(@src) and not(@nonce)]')->length, $context.': inline script lacks a CSP nonce.');

            $toggles = $xpath->query('//button[@data-theme-toggle][@type="button"]');
            $this->assertSame(1, $toggles->length, $context.': expected one theme toggle.');

            $toggle = $toggles->item(0);
            $this->assertSame('Switch to dark theme', $toggle->getAttribute('aria-label'), $context.': theme toggle lacks an accessible action label.');
            $this->assertSame('Switch to dark theme', $toggle->getAttribute('title'), $context.': theme toggle lacks a tooltip label.');
            $this->assertSame(1, $xpath->query('.//i[@data-theme-icon][@aria-hidden="true"]', $toggle)->length, $context.': theme toggle icon must be decorative and marked for updates.');
        }
    }

    public function test_stylesheet_provides_dark_theme_variables_and_overrides_legacy_light_utilities(): void
    {
        $css = File::get(public_path('assets/app.css'));

        $this->assertStringContainsString('[data-bs-theme="dark"] {', $css);
        $this->assertStringContainsString('@media (prefers-color-scheme: dark)', $css);
        $this->assertStringContainsString(':root:not([data-bs-theme="light"])', $css);
        $this->assertStringContainsString('--iems-chart-primary: #8fb8ff;', $css);

        foreach ([
            '[data-bs-theme="dark"] .bg-white',
            '[data-bs-theme="dark"] .bg-light',
            '[data-bs-theme="dark"] .text-bg-light',
            '[data-bs-theme="dark"] .table-light',
            '[data-bs-theme="dark"] .btn-light',
            '[data-bs-theme="dark"] .btn-dark',
            '[data-bs-theme="dark"] .btn-outline-primary',
            '[data-bs-theme="dark"] .btn-outline-secondary',
            '[data-bs-theme="dark"] .text-bg-primary',
            '[data-bs-theme="dark"] .alert-light',
            '[data-bs-theme="dark"] .input-group-text',
            '[data-bs-theme="dark"] .hero .btn-light',
            '[data-bs-theme="dark"] .hero .text-bg-light',
            '[data-bs-theme="dark"] .qr-panel.bg-white',
            '[data-bs-theme="dark"] .library-label .bg-white',
            '[data-bs-theme="dark"] .school-hero .bg-white',
        ] as $selector) {
            $this->assertStringContainsString($selector, $css, 'Missing dark-mode override for '.$selector.'.');
        }

        foreach ([
            '.iems-svg-chart-label { fill: var(--iems-text); }',
            '.iems-svg-chart-track { fill: var(--iems-border-subtle); }',
            '.iems-svg-chart-good { fill: var(--iems-success-text); }',
            '.iems-svg-chart-bad { fill: var(--iems-red-text); }',
            'html[data-bs-theme="dark"] {',
        ] as $declaration) {
            $this->assertStringContainsString($declaration, $css);
        }

        $portalChart = File::get(resource_path('views/portal/parent/results.blade.php'));
        $this->assertStringContainsString('class="iems-svg-chart-label"', $portalChart);
        $this->assertStringContainsString('class="iems-svg-chart-track"', $portalChart);
        $this->assertStringContainsString("'iems-svg-chart-good' : 'iems-svg-chart-bad'", $portalChart);
        $this->assertStringNotContainsString('fill="#1f2d3d"', $portalChart);
        $this->assertStringNotContainsString('fill="#e9eef5"', $portalChart);
        $this->assertStringNotContainsString("'#1f6f5c'", $portalChart);
        $this->assertStringNotContainsString("'#b42318'", $portalChart);

        $offline = File::get(public_path('offline.html'));
        $this->assertStringContainsString('name="color-scheme" content="light dark"', $offline);
        $this->assertStringNotContainsString('<script', $offline);
        $this->assertStringContainsString(':root:not([data-bs-theme="light"]) .login-page .bg-white', $css);
    }

    public function test_system_dark_fallback_and_print_tokens_match_the_explicit_dark_theme(): void
    {
        $css = File::get(public_path('assets/app.css'));

        $this->assertSame(1, preg_match('/\[data-bs-theme="dark"\]\s*\{([^}]*)\}/', $css, $darkMatches));
        $this->assertSame(1, preg_match('/:root:not\(\[data-bs-theme="light"\]\)\s*\{([^}]*)\}/', $css, $systemMatches));
        $this->assertSame(1, preg_match('/html\[data-bs-theme="dark"\]\s*\{([^}]*)\}\s*\}\s*$/', $css, $printMatches));

        $tokens = function (string $block): array {
            preg_match_all('/--([a-z0-9-]+)\s*:\s*([^;]+);/i', $block, $matches, PREG_SET_ORDER);

            $values = [];

            foreach ($matches as $match) {
                $values[$match[1]] = trim($match[2]);
            }

            ksort($values);

            return $values;
        };

        $darkTokens = $tokens($darkMatches[1]);
        $systemTokens = $tokens($systemMatches[1]);
        $printTokens = $tokens($printMatches[1]);

        $this->assertNotEmpty($darkTokens);
        $this->assertSame($darkTokens, $systemTokens, 'The prefers-color-scheme fallback must stay in sync with the explicit dark theme.');
        $this->assertSame('#0f2b46', $printTokens['iems-heading'] ?? null);
        $this->assertSame('#ffffff', $printTokens['iems-bg'] ?? null);
        $this->assertSame('#1f2d3d', $printTokens['iems-text'] ?? null);
    }

    public function test_chart_theme_tokens_cover_every_chart_color_literal(): void
    {
        $script = File::get(public_path('assets/theme.js'));

        $this->assertSame(1, preg_match('/const CHART_COLOR_TOKENS = \{(.*?)\};/s', $script, $matches));

        preg_match_all("/'([^']+)'\s*:/", $matches[1], $tokenMatches);
        $tokens = [];

        foreach ($tokenMatches[1] as $token) {
            $tokens[preg_replace('/\s+/', '', strtolower($token))] = true;
        }

        $chartViews = [
            'analytics/index.blade.php',
            'analytics/students/show.blade.php',
            'analytics/partials/monitoring-evaluation.blade.php',
            'analytics/comparison.blade.php',
            'attendance/reports.blade.php',
            'platform/reports/comparison.blade.php',
            'platform/reports/monitoring.blade.php',
            'platform/reports/predictions.blade.php',
        ];

        foreach ($chartViews as $view) {
            $contents = File::get(resource_path('views/'.$view));
            preg_match_all('/(?:rgba?\([0-9,\s.]+\)|#[0-9a-fA-F]{6}\b)/i', $contents, $colorMatches);

            foreach ($colorMatches[0] as $color) {
                $normalized = preg_replace('/\s+/', '', strtolower($color));
                $this->assertArrayHasKey($normalized, $tokens, $view.' uses a chart color not covered by theme tokens: '.$color);
            }
        }
    }
}
