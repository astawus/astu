<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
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

    private function readBladeTag(string $contents, int $start): array
    {
        $length = strlen($contents);
        $index = $start;
        $quote = null;
        $parentheses = 0;
        $braces = 0;

        while ($index < $length) {
            $character = $contents[$index];

            if ($quote !== null) {
                if ($character === $quote) {
                    $quote = null;
                }
                $index++;

                continue;
            }

            if ($character === '"' || $character === "'") {
                $quote = $character;
                $index++;

                continue;
            }

            if ($character === '(') {
                $parentheses++;
                $index++;

                continue;
            }

            if ($character === ')') {
                $parentheses = max(0, $parentheses - 1);
                $index++;

                continue;
            }

            if ($character === '{') {
                $braces++;
                $index++;

                continue;
            }

            if ($character === '}') {
                $braces = max(0, $braces - 1);
                $index++;

                continue;
            }

            if ($character === '>' && $parentheses === 0 && $braces === 0) {
                $previous = $index > 0 ? $contents[$index - 1] : '';

                if ($previous === '-' || $previous === '=') {
                    $index++;

                    continue;
                }

                return [substr($contents, $start, $index - $start + 1), $index + 1];
            }

            $index++;
        }

        return [substr($contents, $start), $length];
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
        $controls = $xpath->query('//form//input[not(@type="hidden") and not(@type="submit") and not(@type="button") and not(@type="reset") and not(@type="image")] | //form//select | //form//textarea');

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

    private function assertFilterControlsLabelled(DOMXPath $xpath, string $context): void
    {
        $getForm = '//form[contains(concat(" ", translate(normalize-space(@method), "get", "GET"), " "), " GET ")]';
        $controls = $xpath->query(
            $getForm.'//input[not(@type="hidden") and not(@type="submit") and not(@type="button")] | '
            .$getForm.'//select | '
            .$getForm.'//textarea'
        );

        $this->assertGreaterThan(0, $controls->length, $context.': expected at least one GET filter control.');

        foreach ($controls as $control) {
            if (! $control instanceof DOMElement) {
                continue;
            }

            $id = $control->getAttribute('id');
            $hasLabel = $control->getAttribute('aria-label') !== ''
                || $control->getAttribute('aria-labelledby') !== ''
                || ($id !== '' && $xpath->query('//label[@for="'.$id.'"]')->length > 0)
                || $xpath->query('ancestor::label', $control)->length > 0;

            $this->assertTrue($hasLabel, $context.': GET filter control '.($id ?: $control->nodeName).' has no accessible label.');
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

    public function test_get_filter_forms_have_programmatic_labels_in_blade_views(): void
    {
        $controlCount = 0;

        foreach (File::allFiles(resource_path('views')) as $file) {
            $contents = $file->getContents();
            preg_match_all('/<form\b[^>]*\bmethod="GET"[^>]*>([\s\S]*?)<\/form>/i', $contents, $forms);

            foreach ($forms[1] as $form) {
                $form = preg_replace('/\{\{.*?\}\}|\{!!.*?\}!!\}/s', '', $form);
                preg_match_all('/<(?:input|select|textarea)\b[^>]*>/i', $form, $controls);

                foreach ($controls[0] as $control) {
                    if (preg_match('/\btype="(?:hidden|submit|button|reset|image)"/i', $control)) {
                        continue;
                    }

                    $controlCount++;
                    $hasLabel = (bool) preg_match('/\baria-label(?:ledby)?\s*=/i', $control);

                    if (! $hasLabel && preg_match('/\bid="([^"]+)"/i', $control, $idMatch)) {
                        $hasLabel = (bool) preg_match('/<label\b[^>]*\bfor="'.preg_quote($idMatch[1], '/').'"/i', $form);
                    }

                    $this->assertTrue(
                        $hasLabel,
                        $file->getPathname().' GET filter control lacks a programmatic label: '.$control
                    );
                }
            }
        }

        $this->assertGreaterThan(80, $controlCount);
    }

    public function test_non_get_forms_have_programmatic_labels_in_blade_views(): void
    {
        $controlCount = 0;

        foreach (File::allFiles(resource_path('views')) as $file) {
            $contents = $file->getContents();
            $length = strlen($contents);
            $offset = 0;

            while (($formStart = stripos($contents, '<form', $offset)) !== false) {
                $afterForm = $contents[$formStart + 5] ?? '';

                if (! ctype_space($afterForm) && $afterForm !== '>') {
                    $offset = $formStart + 5;

                    continue;
                }

                [$formOpen, $formContentStart] = $this->readBladeTag($contents, $formStart);
                $formClose = stripos($contents, '</form>', $formContentStart);

                if ($formClose === false) {
                    $this->fail($file->getPathname().' contains an unclosed form.');
                }

                $form = substr($contents, $formContentStart, $formClose - $formContentStart);
                $offset = $formClose + 7;

                if (preg_match('/\bmethod\s*=\s*["\']?GET\b/i', $formOpen)) {
                    continue;
                }

                $forIds = [];
                preg_match_all('/<label\b/i', $form, $labelMatches, PREG_OFFSET_CAPTURE);

                foreach ($labelMatches[0] as [, $labelStart]) {
                    [$labelOpen] = $this->readBladeTag($form, $labelStart);

                    if (preg_match('/\bfor\s*=\s*"([^"]+)"/i', $labelOpen, $forMatch)) {
                        $forIds[$forMatch[1]] = true;
                    }
                }

                $labelEnd = -1;
                $formLength = strlen($form);
                $tokenOffset = 0;

                while ($tokenOffset < $formLength
                    && preg_match('/<(?:label|input|select|textarea)\b/i', $form, $tokenMatch, PREG_OFFSET_CAPTURE, $tokenOffset)) {
                    $tagStart = $tokenMatch[0][1];
                    $tagName = strtolower(substr($tokenMatch[0][0], 1));
                    [$tag, $nextOffset] = $this->readBladeTag($form, $tagStart);
                    $tokenOffset = $nextOffset;

                    if ($tagName === 'label') {
                        $labelClose = stripos($form, '</label>', $nextOffset);
                        $labelEnd = $labelClose === false ? $formLength : $labelClose;

                        continue;
                    }

                    if (preg_match('/\btype\s*=\s*"(?:hidden|submit|button|reset|image)"/i', $tag)) {
                        continue;
                    }

                    $controlCount++;
                    $hasAriaLabel = (bool) preg_match('/\baria-label(?:ledby)?\s*=\s*"[^"]+"/i', $tag);
                    $controlId = preg_match('/\bid\s*=\s*"([^"]+)"/i', $tag, $idMatch) ? $idMatch[1] : '';
                    $hasAssociatedLabel = $hasAriaLabel
                        || ($controlId !== '' && isset($forIds[$controlId]))
                        || $tagStart < $labelEnd;

                    $this->assertTrue(
                        $hasAssociatedLabel,
                        $file->getPathname().' non-GET form control lacks a programmatic label: '.$tag
                    );
                }
            }
        }

        $this->assertGreaterThan(400, $controlCount);
    }

    public function test_rendered_index_filter_forms_have_programmatic_labels(): void
    {
        $school = School::factory()->create();
        $this->academicSetup($school);
        $admin = $this->userWithRole($school, 'school_admin');

        $urls = [
            'users' => route('users.index'),
            'students' => route('students.index'),
            'guardians' => route('guardians.index'),
            'staff' => route('staff.index'),
            'teachers' => route('teachers.index'),
            'finance invoices' => route('finance.invoices.index'),
            'analytics' => route('analytics.index'),
            'sms campaigns' => route('sms.campaigns.index'),
        ];

        foreach ($urls as $context => $url) {
            $response = $this->actingAs($admin)->get($url)->assertOk();
            $this->assertFilterControlsLabelled($this->xpath((string) $response->getContent()), $context);
        }
    }

    public function test_rendered_non_get_forms_have_programmatic_labels_on_key_screens(): void
    {
        $school = School::factory()->create();
        $this->academicSetup($school);
        $admin = $this->userWithRole($school, 'school_admin');

        $urls = [
            'settings' => route('settings.index'),
            'academic' => route('academic.index'),
            'students create' => route('students.create'),
            'guardians create' => route('guardians.create'),
            'staff' => route('staff.index'),
            'teachers create' => route('teachers.create'),
            'users' => route('users.index'),
            'exams create' => route('exams.create'),
            'announcements' => route('announcements.index'),
            'indicators' => route('indicators.index'),
            'finance fees' => route('finance.fees.index'),
            'lms courses create' => route('lms.courses.create'),
        ];

        foreach ($urls as $context => $url) {
            $response = $this->actingAs($admin)->get($url)->assertOk();
            $this->assertFormControlsLabelled($this->xpath((string) $response->getContent()), $context);
        }
    }

    public function test_charts_expose_accessible_names_and_data_alternatives(): void
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $admin = $this->userWithRole($school, 'school_admin');

        $sessionDate = $structure['year']->start_date->copy()->addMonth();
        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => $sessionDate->toDateString(),
        ]);
        AttendanceRecord::factory()->create([
            'attendance_session_id' => $session->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        $analytics = $this->actingAs($admin)->get(route('analytics.index'))->assertOk();
        $analyticsXpath = $this->xpath((string) $analytics->getContent());

        $monthChart = $analyticsXpath->query('//canvas[@id="monthChart"][@role="img"][@aria-describedby="monthChartData"][@aria-label]');
        $this->assertSame(1, $monthChart->length);
        $this->assertStringContainsString('Attendance rate by month:', $monthChart->item(0)->getAttribute('aria-label'));
        $this->assertSame(1, $analyticsXpath->query('//table[@id="monthChartData"]//caption[contains(., "Attendance rate by month data")]')->length);
        $this->assertSame(1, $analyticsXpath->query('//details/summary[contains(., "View chart data")]')->length);
        $this->assertGreaterThan(0, $analyticsXpath->query('//table[@id="monthChartData"]//tbody/tr')->length);

        $range = ['from' => $sessionDate->toDateString(), 'to' => $sessionDate->toDateString()];
        $reports = $this->actingAs($admin)->get(route('attendance.reports', $range))->assertOk();
        $reportsXpath = $this->xpath((string) $reports->getContent());

        $attendanceChart = $reportsXpath->query('//canvas[@id="attendanceChart"][@role="img"][@aria-describedby="dailyBreakdown"][@aria-label]');
        $this->assertSame(1, $attendanceChart->length);
        $this->assertStringContainsString('Daily attendance rate chart', $attendanceChart->item(0)->getAttribute('aria-label'));
        $this->assertSame(1, $reportsXpath->query('//table[@id="dailyBreakdown"]//caption[contains(., "Daily attendance rate breakdown")]')->length);
        $this->assertGreaterThan(0, $reportsXpath->query('//table[@id="dailyBreakdown"]//tbody/tr/td')->length);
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

            $canvasSource = preg_replace('/\{\{.*?\}\}|\{!!.*?\}!!\}/s', 'BLADE', $contents);
            preg_match_all('/<canvas\b[^>]*>/i', $canvasSource, $canvases);

            foreach ($canvases[0] as $canvas) {
                $this->assertMatchesRegularExpression('/\brole="img"/', $canvas, $path.' contains a canvas without role="img".');
                $this->assertMatchesRegularExpression('/\baria-label="[^"]+"/', $canvas, $path.' contains a canvas without an accessible name.');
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
        $this->assertStringContainsString('function sidebarFocusableElements', $js);
        $this->assertStringContainsString("setAttribute('aria-expanded'", $js);
        $this->assertStringContainsString("setAttribute('role', 'dialog')", $js);
        $this->assertStringContainsString("setAttribute('aria-modal', 'true')", $js);
        $this->assertStringContainsString("removeAttribute('aria-modal')", $js);
        $this->assertStringContainsString("event.key === 'Escape'", $js);
        $this->assertStringContainsString("event.key !== 'Tab'", $js);
        $this->assertStringContainsString('first.focus()', $js);
        $this->assertStringContainsString('last.focus()', $js);
    }

    public function test_app_css_text_palette_meets_wcag_aa_contrast_ratios(): void
    {
        $css = File::get(public_path('assets/app.css'));
        $text = $this->cssVariable($css, 'iems-text');
        $muted = $this->cssVariable($css, 'iems-muted');
        $accent = $this->cssVariable($css, 'iems-accent');
        $navy = $this->cssVariable($css, 'iems-navy');
        $background = $this->cssVariable($css, 'iems-bg');
        $white = '#ffffff';
        $tableHead = '#f8fafc';
        $sidebarEnd = '#0b2136';

        $this->assertContrastAtLeast($text, $white, 4.5, 'Body text on white');
        $this->assertContrastAtLeast($text, $background, 4.5, 'Body text on page background');
        $this->assertContrastAtLeast($muted, $white, 4.5, 'Muted text on white');
        $this->assertContrastAtLeast($muted, $background, 4.5, 'Muted text on page background');
        $this->assertContrastAtLeast($muted, $tableHead, 4.5, 'Table header text on table head background');
        $this->assertContrastAtLeast($accent, $white, 4.5, 'Accent text on white');
        $this->assertContrastAtLeast($accent, $background, 4.5, 'Accent text on page background');
        $this->assertContrastAtLeast($white, $accent, 4.5, 'Primary button text on accent');
        $this->assertContrastAtLeast($white, $this->cssRuleColor($css, '.btn-primary:hover, .btn-primary:focus', 'background'), 4.5, 'Primary button hover text');
        $this->assertContrastAtLeast($navy, $white, 4.5, 'Page title on white');
        $this->assertContrastAtLeast($navy, $background, 4.5, 'Page title on page background');
        $this->assertContrastAtLeast($this->cssRuleColor($css, '.form-label', 'color'), $white, 4.5, 'Form label on white');
        $this->assertContrastAtLeast($this->cssRuleColor($css, '.avatar-circle', 'color'), $this->cssRuleColor($css, '.avatar-circle', 'background'), 4.5, 'Avatar text');
        $this->assertContrastAtLeast($this->cssRuleColor($css, '.login-brand .logo', 'color'), $this->cssRuleColor($css, '.login-brand .logo', 'background'), 4.5, 'Login brand text');

        $sidebarText = [
            '.sidebar' => 'Sidebar body text',
            '.sidebar-brand .brand-text small' => 'Sidebar brand subtitle',
            '.nav-section' => 'Sidebar section label',
            '.sidebar-nav .nav-link' => 'Sidebar navigation link',
        ];

        foreach ($sidebarText as $selector => $label) {
            $foreground = $this->cssRuleColor($css, $selector, 'color');
            $this->assertContrastAtLeast($foreground, $navy, 4.5, $label.' on sidebar top');
            $this->assertContrastAtLeast($foreground, $sidebarEnd, 4.5, $label.' on sidebar bottom');
        }
    }

    public function test_app_css_status_and_control_colors_meet_wcag_aa_contrast_ratios(): void
    {
        $css = File::get(public_path('assets/app.css'));
        $white = '#ffffff';
        $background = $this->cssVariable($css, 'iems-bg');

        $badges = [
            '.badge-soft.green' => 'Green badge',
            '.badge-soft.blue' => 'Blue badge',
            '.badge-soft.amber' => 'Amber badge',
            '.badge-soft.red' => 'Red badge',
            '.badge-soft.gray' => 'Gray badge',
            '.badge-soft.purple' => 'Purple badge',
        ];

        foreach ($badges as $selector => $label) {
            $this->assertContrastAtLeast(
                $this->cssRuleColor($css, $selector, 'color'),
                $this->cssRuleColor($css, $selector, 'background'),
                4.5,
                $label
            );
        }

        $statIcons = [
            '.stat-icon.blue' => 'Blue stat icon',
            '.stat-icon.green' => 'Green stat icon',
            '.stat-icon.amber' => 'Amber stat icon',
            '.stat-icon.red' => 'Red stat icon',
            '.stat-icon.purple' => 'Purple stat icon',
        ];

        foreach ($statIcons as $selector => $label) {
            $this->assertContrastAtLeast(
                $this->cssRuleColor($css, $selector, 'color'),
                $this->cssRuleColor($css, $selector, 'background'),
                4.5,
                $label
            );
        }

        $formBorder = $this->cssRuleColor($css, '.form-control, .form-select', 'border-color');
        $this->assertContrastAtLeast($formBorder, $white, 3.0, 'Form control border on white');
        $this->assertContrastAtLeast($formBorder, $background, 3.0, 'Form control border on page background');
    }

    public function test_dark_theme_palette_meets_wcag_aa_contrast_ratios(): void
    {
        $css = File::get(public_path('assets/app.css'));
        $dark = $this->cssBlock($css, '[data-bs-theme="dark"]');
        $white = '#ffffff';

        $text = $this->cssVariableFromBlock($dark, 'iems-text');
        $heading = $this->cssVariableFromBlock($dark, 'iems-heading');
        $muted = $this->cssVariableFromBlock($dark, 'iems-muted');
        $link = $this->cssVariableFromBlock($dark, 'iems-link');
        $background = $this->cssVariableFromBlock($dark, 'iems-bg');
        $surface = $this->cssVariableFromBlock($dark, 'iems-surface');
        $surfaceAlt = $this->cssVariableFromBlock($dark, 'iems-surface-alt');
        $tableHead = $this->cssVariableFromBlock($dark, 'iems-table-head-bg');
        $formLabel = $this->cssVariableFromBlock($dark, 'iems-form-label');
        $inputBorder = $this->cssVariableFromBlock($dark, 'iems-input-border');
        $accent = $this->cssVariableFromBlock($dark, 'iems-accent');
        $accentHover = $this->cssVariableFromBlock($dark, 'iems-accent-hover');

        $this->assertContrastAtLeast($text, $surface, 4.5, 'Dark body text on surface');
        $this->assertContrastAtLeast($text, $background, 4.5, 'Dark body text on page background');
        $this->assertContrastAtLeast($heading, $surface, 4.5, 'Dark page title on surface');
        $this->assertContrastAtLeast($heading, $background, 4.5, 'Dark page title on page background');
        $this->assertContrastAtLeast($muted, $surface, 4.5, 'Dark muted text on surface');
        $this->assertContrastAtLeast($muted, $surfaceAlt, 4.5, 'Dark muted text on alt surface');
        $this->assertContrastAtLeast($muted, $background, 4.5, 'Dark muted text on page background');
        $this->assertContrastAtLeast($muted, $tableHead, 4.5, 'Dark table header text');
        $this->assertContrastAtLeast($link, $surface, 4.5, 'Dark link text on surface');
        $this->assertContrastAtLeast($link, $surfaceAlt, 4.5, 'Dark link text on alt surface');
        $this->assertContrastAtLeast($link, $background, 4.5, 'Dark link text on page background');
        $this->assertContrastAtLeast($white, $accent, 4.5, 'Dark primary button text');
        $this->assertContrastAtLeast($white, $accentHover, 4.5, 'Dark primary button hover text');
        $this->assertContrastAtLeast($formLabel, $surface, 4.5, 'Dark form label on surface');
        $this->assertContrastAtLeast($formLabel, $background, 4.5, 'Dark form label on page background');
        $this->assertContrastAtLeast($inputBorder, $surface, 3.0, 'Dark form control border on surface');
        $this->assertContrastAtLeast($inputBorder, $background, 3.0, 'Dark form control border on page background');
        $this->assertContrastAtLeast(
            $this->cssVariableFromBlock($dark, 'iems-avatar-color'),
            $this->cssVariableFromBlock($dark, 'iems-avatar-bg'),
            4.5,
            'Dark avatar text'
        );
        $this->assertContrastAtLeast(
            $this->cssVariableFromBlock($dark, 'iems-school-pill-color'),
            $this->cssVariableFromBlock($dark, 'iems-school-pill-bg'),
            4.5,
            'Dark school pill text'
        );
        $this->assertContrastAtLeast(
            $heading,
            $this->cssVariableFromBlock($dark, 'iems-skip-bg'),
            4.5,
            'Dark skip link text'
        );

        $badges = [
            'success' => 'Green badge',
            'blue' => 'Blue badge',
            'amber' => 'Amber badge',
            'red' => 'Red badge',
            'gray' => 'Gray badge',
            'purple' => 'Purple badge',
        ];

        foreach ($badges as $name => $label) {
            $this->assertContrastAtLeast(
                $this->cssVariableFromBlock($dark, 'iems-'.$name.'-text'),
                $this->cssVariableFromBlock($dark, 'iems-'.$name.'-bg'),
                4.5,
                'Dark '.$label
            );
        }

        foreach (['primary', 'success', 'danger', 'warning', 'purple', 'muted'] as $chartColor) {
            $this->assertContrastAtLeast(
                $this->cssVariableFromBlock($dark, 'iems-chart-'.$chartColor),
                $surface,
                3.0,
                'Dark chart '.$chartColor.' series'
            );
        }
    }

    public function test_blade_views_label_modal_close_controls(): void
    {
        $closeButtons = 0;

        foreach (File::allFiles(resource_path('views')) as $file) {
            $contents = $file->getContents();
            preg_match_all('/<button\b[^>]*\bclass="[^"]*\bbtn-close\b[^"]*"[^>]*>/i', $contents, $matches);

            foreach ($matches[0] as $button) {
                $closeButtons++;
                $this->assertMatchesRegularExpression(
                    '/\baria-label(?:ledby)?\s*=\s*"[^"]+"/i',
                    $button,
                    $file->getPathname().' modal close button lacks an accessible name: '.$button
                );
            }
        }

        $this->assertGreaterThanOrEqual(20, $closeButtons);
    }

    public function test_pdf_templates_use_semantic_tables_and_print_layout_rules(): void
    {
        $templates = [
            'results/pdf/report-card.blade.php' => true,
            'results/pdf/transcript.blade.php' => true,
            'certificates/pdf/certificate.blade.php' => true,
            'timetable/pdf/timetable.blade.php' => true,
            'finance/payments/receipt-pdf.blade.php' => false,
            'library/pdf/labels.blade.php' => false,
            'students/pdf/id-card.blade.php' => false,
            'students/pdf/roster.blade.php' => true,
        ];

        foreach ($templates as $template => $hasDataTable) {
            $contents = File::get(resource_path('views/'.$template));

            $this->assertStringContainsString('<html lang="en">', $contents, $template.' is missing the document language.');
            $this->assertMatchesRegularExpression('/<title>[^<]+<\/title>/', $contents, $template.' is missing a document title.');
            $this->assertStringContainsString('@page {', $contents, $template.' is missing print page margins.');
            $this->assertStringContainsString('page-break-inside: avoid', $contents, $template.' is missing page-break protection.');
            $this->assertStringContainsString('tr { page-break-inside: avoid; }', $contents, $template.' is missing row page-break protection.');
            $this->assertStringNotContainsString('style="', $contents, $template.' should keep print styles in its style block.');

            if ($hasDataTable) {
                $this->assertStringContainsString('thead { display: table-header-group; }', $contents, $template.' is missing repeating table headers.');
                $this->assertStringContainsString('scope="col"', $contents, $template.' is missing column header scope.');
                $this->assertStringContainsString('scope="row"', $contents, $template.' is missing row header scope.');
            }
        }
    }

    public function test_pdf_template_colors_meet_wcag_aa_contrast_ratios(): void
    {
        $templates = [
            'results/pdf/report-card.blade.php',
            'results/pdf/transcript.blade.php',
            'certificates/pdf/certificate.blade.php',
            'timetable/pdf/timetable.blade.php',
            'finance/payments/receipt-pdf.blade.php',
            'library/pdf/labels.blade.php',
            'students/pdf/roster.blade.php',
        ];

        foreach ($templates as $template) {
            $contents = File::get(resource_path('views/'.$template));
            $this->assertSame(1, preg_match('/<style>(.*?)<\/style>/s', $contents, $styleMatch), $template.' is missing a style block.');

            preg_match_all('/([^{}]+)\{([^{}]+)\}/', $styleMatch[1], $rules, PREG_SET_ORDER);
            $checked = 0;

            foreach ($rules as $rule) {
                $selector = trim($rule[1]);

                if (str_starts_with($selector, '@page')) {
                    continue;
                }

                if (! preg_match('/(?<![a-z-])color\s*:\s*(#[0-9a-fA-F]{3,6})/', $rule[2], $colorMatch)) {
                    continue;
                }

                $background = preg_match('/(?<![a-z-])background(?:-color)?\s*:\s*(#[0-9a-fA-F]{3,6})/', $rule[2], $backgroundMatch)
                    ? $backgroundMatch[1]
                    : '#ffffff';

                $this->assertContrastAtLeast(
                    $colorMatch[1],
                    $background,
                    4.5,
                    $template.' '.$selector
                );
                $checked++;
            }

            $this->assertGreaterThan(0, $checked, $template.' has no color declarations to check.');
        }
    }

    private function cssVariable(string $css, string $name): string
    {
        $pattern = '/--'.preg_quote($name, '/').'\s*:\s*(#[0-9a-fA-F]{3,6})\s*;/';
        $this->assertSame(1, preg_match($pattern, $css, $matches), 'Missing CSS variable --'.$name.'.');

        return $matches[1];
    }

    private function cssBlock(string $css, string $selector): string
    {
        $pattern = '/(?:^|\})\s*'.preg_quote($selector, '/').'\s*\{([^}]*)\}/s';
        $this->assertSame(1, preg_match($pattern, $css, $matches), 'Missing CSS block '.$selector.'.');

        return $matches[1];
    }

    private function cssVariableFromBlock(string $block, string $name): string
    {
        $pattern = '/--'.preg_quote($name, '/').'\s*:\s*(#[0-9a-fA-F]{3,6})\s*;/';
        $this->assertSame(1, preg_match($pattern, $block, $matches), 'Missing CSS variable --'.$name.' in block.');

        return $matches[1];
    }

    private function cssRuleColor(string $css, string $selector, string $property): string
    {
        $quotedSelector = str_replace(', ', ',\s*', preg_quote($selector, '/'));
        $pattern = '/(?:^|[}\s])'.$quotedSelector.'\s*\{([^}]*)\}/m';
        $this->assertSame(1, preg_match($pattern, $css, $rule), 'Missing CSS rule '.$selector.'.');

        $propertyPattern = '/(?<![a-z-])'.preg_quote($property, '/').'\s*:\s*(var\((--[a-z0-9-]+)\)|#[0-9a-fA-F]{3,6})/';
        $this->assertSame(1, preg_match($propertyPattern, $rule[1], $declaration), 'Missing '.$property.' in '.$selector.'.');

        if (str_starts_with($declaration[1], 'var(')) {
            return $this->cssVariable($css, substr($declaration[2], 2));
        }

        return $declaration[1];
    }

    private function assertContrastAtLeast(string $foreground, string $background, float $minimum, string $label): void
    {
        $ratio = $this->relativeLuminance($foreground, $background);
        $this->assertGreaterThanOrEqual(
            $minimum,
            round($ratio, 2),
            sprintf('%s contrast %.2f:1 is below %.2f:1 (%s on %s).', $label, $ratio, $minimum, $foreground, $background)
        );
    }

    private function relativeLuminance(string $foreground, string $background): float
    {
        $first = $this->luminance($foreground);
        $second = $this->luminance($background);

        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }

    private function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        $channels = [];

        foreach ([0, 2, 4] as $offset) {
            $value = hexdec(substr($hex, $offset, 2)) / 255;
            $channels[] = $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
