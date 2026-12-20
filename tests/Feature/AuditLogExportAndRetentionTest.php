<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\School;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AuditLogExportAndRetentionTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_audit_export_requires_permission_and_is_tenant_scoped_and_filtered(): void
    {
        $school = School::factory()->create(['name' => 'Alpha School']);
        $otherSchool = School::factory()->create(['name' => 'Beta School']);
        $admin = $this->userWithRole($school, 'school_admin');
        $teacher = $this->userWithRole($school, 'teacher');
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $this->makeLog($school, $admin, 'announcement.created', 'School A notice');
        $this->makeLog($otherSchool, $otherAdmin, 'announcement.created', 'School B secret');
        $this->makeLog($school, $admin, 'student.archived', 'School A archived');

        $this->actingAs($admin)
            ->get(route('audit.index'))
            ->assertOk()
            ->assertSee('Export CSV')
            ->assertSee('system.audit_pruned');

        $this->actingAs($teacher)->get(route('audit.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('audit.export'))->assertForbidden();

        $response = $this->actingAs($admin)->get(route('audit.export'));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));

        $csv = $response->streamedContent();
        $this->assertStringContainsString('When,Actor,"Actor email",Action,Description,"Target type"', $csv);
        $this->assertStringContainsString('School A notice', $csv);
        $this->assertStringContainsString('School A archived', $csv);
        $this->assertStringNotContainsString('School B secret', $csv);

        // The export itself is audited and is not included in its own snapshot.
        $exportAudit = AuditLog::query()
            ->where('action', 'audit.exported')
            ->where('user_id', $admin->id)
            ->firstOrFail();
        $this->assertSame('Audit log exported as CSV', $exportAudit->description);
        $this->assertStringNotContainsString('audit.exported', $csv);

        $filtered = $this->actingAs($admin)
            ->get(route('audit.export', ['action' => 'student.archived']))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('School A archived', $filtered);
        $this->assertStringNotContainsString('School A notice', $filtered);
        $this->assertStringNotContainsString('School B secret', $filtered);

        $searched = $this->actingAs($admin)
            ->get(route('audit.export', ['q' => 'notice']))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('School A notice', $searched);
        $this->assertStringNotContainsString('School A archived', $searched);

        // Platform administrators see every school when a school context is selected.
        $platformAdmin = $this->platformAdmin();
        $platformCsv = $this->actingAs($platformAdmin)
            ->withSession(['active_school_id' => $school->id])
            ->get(route('audit.export'))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('School A notice', $platformCsv);
        $this->assertStringContainsString('School B secret', $platformCsv);
    }

    public function test_audit_export_caps_rows_and_pages_with_after_id_cursor(): void
    {
        config(['audit.export_max_rows' => 2]);

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        foreach (range(1, 5) as $index) {
            $this->makeLog($school, $admin, 'announcement.created', "Cursor row {$index}");
        }

        $first = $this->actingAs($admin)
            ->get(route('audit.export', ['action' => 'announcement.created']))
            ->assertOk()
            ->assertHeader('X-IEMS-Export-Limit', '2')
            ->assertHeader('X-IEMS-Export-Truncated', 'true');
        $firstCsv = $first->streamedContent();
        $firstNext = $first->headers->get('X-IEMS-Export-Next-After-Id');

        $this->assertNotNull($firstNext);
        $this->assertStringContainsString('Cursor row 1', $firstCsv);
        $this->assertStringContainsString('Cursor row 2', $firstCsv);
        $this->assertStringNotContainsString('Cursor row 3', $firstCsv);
        $this->assertCount(3, $this->csvLines($firstCsv));

        $firstAudit = AuditLog::query()
            ->where('action', 'audit.exported')
            ->where('user_id', $admin->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(2, $firstAudit->new_values['limit']);
        $this->assertNull($firstAudit->new_values['after_id']);
        $this->assertTrue($firstAudit->new_values['truncated']);
        $this->assertSame((int) $firstNext, $firstAudit->new_values['next_after_id']);

        $second = $this->actingAs($admin)
            ->get(route('audit.export', ['action' => 'announcement.created', 'after_id' => $firstNext]))
            ->assertOk()
            ->assertHeader('X-IEMS-Export-Limit', '2')
            ->assertHeader('X-IEMS-Export-Truncated', 'true');
        $secondCsv = $second->streamedContent();
        $secondNext = $second->headers->get('X-IEMS-Export-Next-After-Id');

        $this->assertNotNull($secondNext);
        $this->assertNotSame($firstNext, $secondNext);
        $this->assertStringContainsString('Cursor row 3', $secondCsv);
        $this->assertStringContainsString('Cursor row 4', $secondCsv);
        $this->assertStringNotContainsString('Cursor row 1', $secondCsv);
        $this->assertStringNotContainsString('Cursor row 5', $secondCsv);
        $this->assertCount(3, $this->csvLines($secondCsv));

        $third = $this->actingAs($admin)
            ->get(route('audit.export', ['action' => 'announcement.created', 'after_id' => $secondNext]))
            ->assertOk()
            ->assertHeader('X-IEMS-Export-Limit', '2')
            ->assertHeader('X-IEMS-Export-Truncated', 'false');
        $thirdCsv = $third->streamedContent();

        $this->assertNull($third->headers->get('X-IEMS-Export-Next-After-Id'));
        $this->assertStringContainsString('Cursor row 5', $thirdCsv);
        $this->assertStringNotContainsString('Cursor row 4', $thirdCsv);
        $this->assertCount(2, $this->csvLines($thirdCsv));

        $lastAudit = AuditLog::query()
            ->where('action', 'audit.exported')
            ->where('user_id', $admin->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame((int) $secondNext, $lastAudit->new_values['after_id']);
        $this->assertFalse($lastAudit->new_values['truncated']);
        $this->assertNull($lastAudit->new_values['next_after_id']);
    }

    public function test_audit_export_limit_override_validation_and_configuration_floor(): void
    {
        config(['audit.export_max_rows' => 5]);

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        foreach (range(1, 3) as $index) {
            $this->makeLog($school, $admin, 'announcement.created', "Limit row {$index}");
        }

        $this->actingAs($admin)
            ->get(route('audit.export', ['action' => 'announcement.created', 'limit' => 2]))
            ->assertOk()
            ->assertHeader('X-IEMS-Export-Limit', '2')
            ->assertHeader('X-IEMS-Export-Truncated', 'true');

        $this->actingAs($admin)
            ->get(route('audit.export', ['action' => 'announcement.created', 'limit' => 6]))
            ->assertSessionHasErrors('limit');

        $this->actingAs($admin)
            ->get(route('audit.export', ['action' => 'announcement.created', 'limit' => 0]))
            ->assertSessionHasErrors('limit');

        config(['audit.export_max_rows' => 0]);
        $floored = $this->actingAs($admin)
            ->get(route('audit.export', ['action' => 'announcement.created']))
            ->assertOk()
            ->assertHeader('X-IEMS-Export-Limit', '1')
            ->assertHeader('X-IEMS-Export-Truncated', 'true');
        $this->assertCount(2, $this->csvLines($floored->streamedContent()));

        config(['audit.export_max_rows' => 2500]);
        $this->actingAs($admin)
            ->get(route('audit.index'))
            ->assertOk()
            ->assertSee('2,500 matching rows per file')
            ->assertSee('AUDIT_EXPORT_MAX_ROWS');
    }

    public function test_audit_export_neutralises_spreadsheet_formula_cells(): void
    {
        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin', ['name' => '+FormulaActor']);

        $this->makeLog($school, $admin, 'announcement.created', '=HYPERLINK("http://example.test","click")');

        $csv = $this->actingAs($admin)
            ->get(route('audit.export'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString("'+FormulaActor", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('""http://example.test""', $csv);
    }

    public function test_audit_export_permission_is_granted_to_audit_viewer_roles(): void
    {
        $school = School::factory()->create();

        $this->assertTrue($this->userWithRole($school, 'school_admin')->hasPermission('audit.export'));
        $this->assertTrue($this->userWithRole($school, 'principal')->hasPermission('audit.export'));
        $this->assertTrue($this->userWithRole($school, 'ict_admin')->hasPermission('audit.export'));
        $this->assertTrue($this->userWithRole(null, 'multi_school_admin')->hasPermission('audit.export'));
        $this->assertTrue($this->platformAdmin()->hasPermission('audit.export'));
        $this->assertFalse($this->userWithRole($school, 'teacher')->hasPermission('audit.export'));
    }

    public function test_audit_prune_dry_run_and_retention_guards(): void
    {
        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $old = $this->makeLog($school, $admin, 'announcement.created', 'Old entry', now()->subDays(400));
        $recent = $this->makeLog($school, $admin, 'announcement.created', 'Recent entry', now()->subDays(10));

        $this->artisan('audit:prune --dry-run')->assertSuccessful();
        $this->assertModelExists($old);
        $this->assertModelExists($recent);
        $this->assertFalse(AuditLog::query()->where('action', 'system.audit_pruned')->exists());

        $this->artisan('audit:prune --days=7')->assertFailed();
        $this->assertModelExists($old);
        $this->assertFalse(AuditLog::query()->where('action', 'system.audit_pruned')->exists());

        $this->artisan('audit:prune --days=0')->assertFailed();
        $this->assertModelExists($old);
    }

    public function test_audit_prune_deletes_old_entries_and_audits_the_prune(): void
    {
        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $oldOne = $this->makeLog($school, $admin, 'announcement.created', 'Old one', now()->subDays(400));
        $oldTwo = $this->makeLog($school, $admin, 'announcement.created', 'Old two', now()->subDays(399));
        $recent = $this->makeLog($school, $admin, 'announcement.created', 'Recent', now()->subDays(10));

        $this->artisan('audit:prune')->assertSuccessful();

        $this->assertModelMissing($oldOne);
        $this->assertModelMissing($oldTwo);
        $this->assertModelExists($recent);

        $audit = AuditLog::query()->where('action', 'system.audit_pruned')->firstOrFail();
        $this->assertNull($audit->user_id);
        $this->assertSame(2, $audit->new_values['deleted']);
        $this->assertSame(365, $audit->new_values['retention_days']);
        $this->assertArrayHasKey('cutoff', $audit->new_values);

        // A shorter window below the minimum requires --force.
        $this->makeLog($school, $admin, 'announcement.created', 'Seven days old', now()->subDays(8));
        $this->artisan('audit:prune --days=7')->assertFailed();
        $this->assertTrue(AuditLog::query()->where('description', 'Seven days old')->exists());

        $this->artisan('audit:prune --days=7 --force')->assertSuccessful();
        $this->assertFalse(AuditLog::query()->where('description', 'Seven days old')->exists());
        $this->assertSame(2, AuditLog::query()->where('action', 'system.audit_pruned')->count());
    }

    public function test_audit_prune_uses_configured_retention_and_is_scheduled(): void
    {
        config(['audit.retention_days' => 200]);

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $old = $this->makeLog($school, $admin, 'announcement.created', 'Old enough', now()->subDays(250));
        $recent = $this->makeLog($school, $admin, 'announcement.created', 'Within window', now()->subDays(100));

        $this->artisan('audit:prune')->assertSuccessful();
        $this->assertModelMissing($old);
        $this->assertModelExists($recent);

        $audit = AuditLog::query()->where('action', 'system.audit_pruned')->firstOrFail();
        $this->assertSame(200, $audit->new_values['retention_days']);

        $events = collect(app(Schedule::class)->events());
        $this->assertTrue($events->contains(
            fn ($event) => str_contains((string) $event->command, 'audit:prune')
                && $event->expression === '15 2 * * *'
        ));
    }

    /**
     * @return list<string>
     */
    protected function csvLines(string $csv): array
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($csv));

        return array_values(array_filter($lines ?? [], fn ($line) => $line !== ''));
    }

    protected function makeLog(
        School $school,
        ?User $actor,
        string $action,
        string $description,
        ?Carbon $when = null,
    ): AuditLog {
        $log = new AuditLog([
            'school_id' => $school->id,
            'user_id' => $actor?->id,
            'action' => $action,
            'model_type' => null,
            'model_id' => null,
            'description' => $description,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => '127.0.0.1',
        ]);

        $when ??= now();
        $log->created_at = $when;
        $log->updated_at = $when;
        $log->save();

        return $log;
    }
}
