<?php

namespace Tests\Feature;

use App\Models\School;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AccessibilityTest extends TestCase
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

    private function assertDocumentShell(TestResponse $response, string $context): void
    {
        $xpath = $this->xpath((string) $response->getContent());

        $lang = $xpath->query('//html/@lang');
        $this->assertSame(1, $lang->length, $context.': html lang attribute is missing.');
        $this->assertNotSame('', trim((string) $lang->item(0)->nodeValue), $context.': html lang is empty.');

        $skipLink = $xpath->query('//a[contains(concat(" ", normalize-space(@class), " "), " skip-link ") and @href="#main-content"]');
        $this->assertSame(1, $skipLink->length, $context.': skip link to #main-content is missing.');

        $main = $xpath->query('//main[@id="main-content"]');
        $this->assertSame(1, $main->length, $context.': main landmark with id main-content is missing.');
        $this->assertSame('-1', $main->item(0)->getAttribute('tabindex'), $context.': main landmark must be programmatically focusable.');

        $unhiddenIcons = $xpath->query("//i[contains(concat(' ', normalize-space(@class), ' '), ' bi ') and @aria-hidden != 'true']");
        $this->assertSame(0, $unhiddenIcons->length, $context.': decorative icons must have aria-hidden="true".');

        $imagesWithoutAlt = $xpath->query('//img[not(@alt)]');
        $this->assertSame(0, $imagesWithoutAlt->length, $context.': images must have alt attributes.');
    }

    private function assertFormControlsLabelled(DOMXPath $xpath, string $context): void
    {
        $controls = $xpath->query('//form//input[not(@type="hidden") and not(@type="submit") and not(@type="button")] | //form//select | //form//textarea');

        foreach ($controls as $control) {
            if (! $control instanceof DOMElement) {
                continue;
            }

            $id = $control->getAttribute('id');
            $hasLabel = $control->getAttribute('aria-label') !== ''
                || $control->getAttribute('aria-labelledby') !== ''
                || ($id !== '' && $xpath->query('//label[@for="'.$id.'"]')->length > 0)
                || $xpath->query('ancestor::label', $control)->length > 0;

            $this->assertTrue($hasLabel, $context.': form control '.($id ?: $control->nodeName).' has no accessible label.');
        }
    }

    public function test_public_and_auth_pages_share_accessible_document_structure(): void
    {
        $school = School::factory()->create(['name' => 'Accessible Academy']);

        $responses = [
            'login' => $this->get(route('login'))->assertOk(),
            'public home' => $this->get(route('public.home'))->assertOk(),
            'public school' => $this->get(route('public.school', $school))->assertOk(),
            'public verify' => $this->get(route('public.verify', 'VER-UNKNOWN'))->assertOk(),
        ];

        foreach ($responses as $context => $response) {
            $this->assertDocumentShell($response, $context);

            $xpath = $this->xpath((string) $response->getContent());
            $this->assertFormControlsLabelled($xpath, $context);

            if ($context !== 'login') {
                $this->assertSame(
                    1,
                    $xpath->query('//nav[@aria-label="Primary navigation"]')->length,
                    $context.': labeled primary navigation landmark is missing.'
                );
            }
        }

        $home = $this->xpath((string) $responses['public home']->getContent());
        $verifyLabel = $home->query('//label[@for="verify-number"]');
        $this->assertSame(1, $verifyLabel->length);
        $this->assertSame('Certificate verification number', trim((string) $verifyLabel->item(0)->nodeValue));
        $this->assertSame(1, $home->query('//input[@id="verify-number"]')->length);

        $login = $this->xpath((string) $responses['login']->getContent());
        foreach (['login', 'password', 'remember'] as $fieldId) {
            $this->assertSame(1, $login->query('//label[@for="'.$fieldId.'"]')->length, 'Login field '.$fieldId.' is missing a label.');
        }

        $invalidVerify = $this->xpath((string) $responses['public verify']->getContent());
        $this->assertSame(1, $invalidVerify->query('//*[@role="alert"][contains(., "No certificate matches")]')->length);
    }

    public function test_authenticated_shell_exposes_landmarks_navigation_state_and_table_headers(): void
    {
        $school = School::factory()->create(['name' => 'Accessible Shell Academy']);
        $admin = $this->userWithRole($school, 'school_admin');

        $response = $this->actingAs($admin)->get(route('settings.index'))->assertOk();
        $this->assertDocumentShell($response, 'authenticated settings');

        $xpath = $this->xpath((string) $response->getContent());

        $this->assertSame(1, $xpath->query('//aside[@id="app-sidebar"][@aria-label="Sidebar"]')->length);
        $this->assertSame(1, $xpath->query('//nav[@aria-label="Main navigation"]')->length);
        $this->assertSame(1, $xpath->query('//button[@aria-label and starts-with(@aria-label, "Account menu for")]')->length);

        $toggle = $xpath->query('//button[@data-sidebar-toggle]');
        $this->assertSame(1, $toggle->length);
        $this->assertSame('app-sidebar', $toggle->item(0)->getAttribute('aria-controls'));
        $this->assertSame('false', $toggle->item(0)->getAttribute('aria-expanded'));
        $this->assertSame('Toggle navigation', $toggle->item(0)->getAttribute('aria-label'));

        $this->assertSame(
            1,
            $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " sidebar-overlay ") and @aria-hidden="true"]')->length
        );

        $activeLinks = $xpath->query('//nav[@aria-label="Main navigation"]//a[contains(concat(" ", normalize-space(@class), " "), " active ")]');
        $this->assertGreaterThan(0, $activeLinks->length);

        foreach ($activeLinks as $activeLink) {
            $this->assertSame('page', $activeLink->getAttribute('aria-current'));
        }

        $settingsLink = $xpath->query('//nav[@aria-label="Main navigation"]//a[@href="'.route('settings.index').'"]');
        $this->assertSame(1, $settingsLink->length);
        $this->assertSame('page', $settingsLink->item(0)->getAttribute('aria-current'));

        $users = $this->actingAs($admin)->get(route('users.index'))->assertOk();
        $usersXpath = $this->xpath((string) $users->getContent());
        $headers = $usersXpath->query('//table//th');

        $this->assertGreaterThan(0, $headers->length);

        foreach ($headers as $header) {
            $this->assertSame('col', $header->getAttribute('scope'));
        }
    }

    public function test_flash_messages_expose_status_and_alert_live_regions(): void
    {
        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        $response = $this->actingAs($admin)
            ->withSession([
                'success' => 'Saved successfully',
                'warning' => 'Please review this warning',
                'error' => 'Something failed',
            ])
            ->get(route('settings.index'))
            ->assertOk();

        $xpath = $this->xpath((string) $response->getContent());

        $this->assertSame(1, $xpath->query('//*[@role="status"][contains(., "Saved successfully")]')->length);
        $this->assertSame(1, $xpath->query('//*[@role="status"][contains(., "Please review this warning")]')->length);
        $this->assertSame(1, $xpath->query('//*[@role="alert"][contains(., "Something failed")]')->length);
        $this->assertSame(0, $xpath->query('//*[contains(@class, "alert-success") and @role="alert"]')->length);
    }

    public function test_error_page_has_skip_link_focus_target_and_hidden_icons(): void
    {
        $response = $this->get('/definitely-not-a-real-route')->assertNotFound();

        $this->assertDocumentShell($response, 'error page');
    }

    public function test_blade_views_mark_icons_decorative_and_scope_table_headers(): void
    {
        foreach (File::allFiles(resource_path('views')) as $file) {
            $path = $file->getPathname();
            $contents = $file->getContents();

            $this->assertDoesNotMatchRegularExpression(
                '/<i class="bi[^"]*"(?![^>]*aria-hidden)/',
                $contents,
                $path.' contains a decorative icon without aria-hidden.'
            );
            $this->assertDoesNotMatchRegularExpression(
                '/<th(?=[\s>])(?![^>]*\bscope=)/',
                $contents,
                $path.' contains a table header without scope.'
            );

            preg_match_all('/<(a|button)\b([^>]*)>\s*<i\b[^>]*><\/i>\s*<\/\1>/i', $contents, $iconOnlyControls, PREG_SET_ORDER);

            foreach ($iconOnlyControls as $control) {
                $attributes = $control[2];
                $this->assertMatchesRegularExpression(
                    '/\b(aria-label|aria-labelledby|title)=/',
                    $attributes,
                    $path.' contains an icon-only control without an accessible name.'
                );
            }
        }
    }

    public function test_html_layouts_include_skip_link_and_main_target(): void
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

            $this->assertStringContainsString('class="skip-link" href="#main-content"', $contents, $layout.' is missing the skip link.');
            $this->assertStringContainsString('id="main-content"', $contents, $layout.' is missing the main content target.');
            $this->assertStringContainsString('tabindex="-1"', $contents, $layout.' main target is not focusable.');
        }
    }

    public function test_styles_and_scripts_support_skip_link_focus_and_sidebar_state(): void
    {
        $css = File::get(public_path('assets/app.css'));
        $this->assertStringContainsString('.skip-link', $css);
        $this->assertStringContainsString('.skip-link:focus', $css);
        $this->assertStringContainsString(':focus-visible', $css);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $css);

        $js = File::get(public_path('assets/app.js'));
        $this->assertStringContainsString('function setSidebarOpen', $js);
        $this->assertStringContainsString("setAttribute('aria-expanded'", $js);
        $this->assertStringContainsString("event.key === 'Escape'", $js);
    }
}
