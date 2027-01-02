<?php

namespace Tests\Feature;

use App\Models\School;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ResponsiveTablesTest extends TestCase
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

    public function test_mobile_table_styles_stack_labelled_rows_and_expose_scroll_focus_fallback(): void
    {
        $css = File::get(public_path('assets/app.css'));

        $this->assertStringContainsString('.table-responsive {', $css);
        $this->assertStringContainsString('-webkit-overflow-scrolling: touch', $css);
        $this->assertStringContainsString('.table-responsive:focus-visible', $css);
        $this->assertStringContainsString('@media (max-width: 767.98px)', $css);
        $this->assertStringContainsString('.iems-mobile-table thead', $css);
        $this->assertStringContainsString('clip-path: inset(50%)', $css);
        $this->assertStringContainsString('content: attr(data-label)', $css);
        $this->assertStringContainsString('.iems-mobile-table tbody tr', $css);
        $this->assertStringContainsString('.iems-mobile-table tbody td[data-label]::before', $css);
        $this->assertStringContainsString('.iems-mobile-table td.iems-mobile-empty', $css);
        $this->assertStringContainsString('.iems-mobile-table td .btn-group', $css);
        $this->assertStringContainsString('flex-wrap: wrap', $css);
        $this->assertStringContainsString('.iems-mobile-table td .form-control', $css);
    }

    public function test_app_script_enhances_tables_with_header_labels_and_responsive_scroll_regions(): void
    {
        $js = File::get(public_path('assets/app.js'));

        $this->assertStringContainsString('function enhanceResponsiveTables()', $js);
        $this->assertStringContainsString('function applyResponsiveTableLabels(table)', $js);
        $this->assertStringContainsString('function tableHeaderLabels(table)', $js);
        $this->assertStringContainsString('function syncScrollableRegions()', $js);
        $this->assertStringContainsString("table.querySelector('thead tr')", $js);
        $this->assertStringContainsString('data-no-mobile-table', $js);
        $this->assertStringContainsString("table.classList.add('iems-mobile-table')", $js);
        $this->assertStringContainsString("cell.setAttribute('data-label', labels[index])", $js);
        $this->assertStringContainsString("cells[0].classList.add('iems-mobile-empty')", $js);
        $this->assertStringContainsString("row.closest('table') === table", $js);
        $this->assertStringContainsString('wrapper.scrollWidth > wrapper.clientWidth + 1', $js);
        $this->assertStringContainsString("wrapper.setAttribute('tabindex', '0')", $js);
        $this->assertStringContainsString("wrapper.setAttribute('role', 'region')", $js);
        $this->assertStringContainsString("wrapper.setAttribute('aria-label', scrollRegionLabel(wrapper))", $js);
        $this->assertStringContainsString("wrapper.removeAttribute('tabindex')", $js);
        $this->assertStringContainsString('window.addEventListener(\'resize\'', $js);
        $this->assertStringContainsString('function initEnhancements()', $js);
        $this->assertStringContainsString('enhanceResponsiveTables();', $js);
    }

    public function test_web_blade_tables_are_wrapped_for_horizontal_scroll_with_timetable_grid_opted_out(): void
    {
        $nonPdfViews = 0;

        foreach (File::allFiles(resource_path('views')) as $file) {
            $relativePath = str_replace('\\', '/', $file->getRelativePathname());

            if (str_contains($relativePath, '/pdf/') || str_contains($relativePath, 'receipt-pdf')) {
                continue;
            }

            $contents = $file->getContents();
            $tableCount = preg_match_all('/<table\b/i', $contents);

            if ($tableCount === 0) {
                continue;
            }

            $nonPdfViews++;
            $wrapperCount = substr_count($contents, 'table-responsive');

            $this->assertGreaterThanOrEqual(
                $tableCount,
                $wrapperCount,
                $relativePath.' renders '.$tableCount.' table(s) but only '.$wrapperCount.' table-responsive wrapper reference(s).'
            );
        }

        $this->assertGreaterThan(80, $nonPdfViews);

        $timetable = File::get(resource_path('views/timetable/index.blade.php'));
        $this->assertMatchesRegularExpression('/<table\b[^>]*\bdata-no-mobile-table\b/', $timetable);

        $attendanceMark = File::get(resource_path('views/attendance/mark.blade.php'));
        $this->assertStringContainsString('<div class="table-responsive">', $attendanceMark);
        $this->assertStringNotContainsString('data-no-mobile-table', $attendanceMark);
    }

    public function test_rendered_index_pages_wrap_data_tables_and_keep_scoped_headers(): void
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
            'attendance sessions' => route('attendance.sessions'),
            'results' => route('results.index'),
            'sms' => route('sms.index'),
        ];

        foreach ($urls as $context => $url) {
            $response = $this->actingAs($admin)->get($url)->assertOk();
            $xpath = $this->xpath((string) $response->getContent());

            $tables = $xpath->query('//main//table[contains(concat(" ", normalize-space(@class), " "), " table ")]');
            $this->assertGreaterThan(0, $tables->length, $context.': expected at least one data table.');

            $unwrapped = $xpath->query(
                '//main//table[contains(concat(" ", normalize-space(@class), " "), " table ")]'
                .'[not(ancestor::div[contains(concat(" ", normalize-space(@class), " "), " table-responsive ")])]'
            );
            $this->assertSame(0, $unwrapped->length, $context.': data table is not wrapped in .table-responsive.');

            $headers = $xpath->query(
                '//main//div[contains(concat(" ", normalize-space(@class), " "), " table-responsive ")]'
                .'//table[contains(concat(" ", normalize-space(@class), " "), " table ")]//thead//th'
            );
            $this->assertGreaterThan(0, $headers->length, $context.': data table has no scoped header cells.');

            foreach ($headers as $header) {
                $this->assertSame('col', $header->getAttribute('scope'), $context.': table header must use scope="col".');
            }
        }
    }
}
