<?php

namespace Tests\Feature;

use App\Mail\SchoolNotificationMail;
use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\Permission;
use App\Models\ReportDefinition;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Services\Email\EmailManager;
use App\Services\ReportDeliveryService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ReportDeliveryTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /**
     * Create an active student so the students report has one row to deliver.
     *
     * @return array<string, mixed>
     */
    protected function buildDeliveryData(School $school, string $prefix): array
    {
        $structure = $this->academicSetup($school);

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'student_number' => $prefix.'-001',
            'first_name' => 'Ada',
            'middle_name' => null,
            'last_name' => 'Lovelace',
            'gender' => 'female',
        ]);

        return array_merge($structure, ['student' => $student]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Delivery report',
            'type' => 'students',
            'schedule' => 'daily',
            'filters' => ['student_status' => 'active'],
        ], $overrides);
    }

    protected function configureMail(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.test',
            'mail.mailers.smtp.port' => 2525,
            'mail.mailers.smtp.username' => null,
            'mail.mailers.smtp.password' => null,
            'mail.from.address' => 'school@example.test',
        ]);
    }

    public function test_report_delivery_configuration_is_permission_scoped_and_validated(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'DLV-CFG', 'name' => 'Delivery Config Academy']);
        $otherSchool = School::factory()->create(['code' => 'DLV-OTH', 'name' => 'Other Delivery Academy']);
        $this->buildDeliveryData($school, 'CFG');
        $this->buildDeliveryData($otherSchool, 'OTH');

        $registrar = $this->userWithRole($school, 'registrar');
        $otherRegistrar = $this->userWithRole($otherSchool, 'registrar');

        $this->actingAs($registrar)
            ->get(route('reports.custom.index'))
            ->assertOk()
            ->assertSee('Scheduled delivery')
            ->assertSee('Email snapshot to')
            ->assertSee('No off-site report disk is configured');

        // Invalid email addresses are rejected.
        $this->actingAs($registrar)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Invalid delivery email',
                'delivery_email' => 'not-an-email',
            ]))
            ->assertSessionHasErrors(['delivery_email']);

        // Delivery settings are trimmed, saved and audited.
        $this->actingAs($registrar)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Daily delivery report',
                'delivery_email' => '  reports@example.test  ',
                'deliver_offsite' => '1',
            ]))
            ->assertRedirect(route('reports.custom.index'))
            ->assertSessionHasNoErrors();

        $definition = ReportDefinition::withoutGlobalScopes()->where('name', 'Daily delivery report')->firstOrFail();
        $this->assertSame('reports@example.test', $definition->delivery_email);
        $this->assertTrue($definition->delivery_offsite);
        $this->assertSame('Email: reports@example.test; Off-site upload', $definition->deliveryLabel());

        $createdAudit = AuditLog::query()->where('action', 'report.definition_created')->latest('id')->firstOrFail();
        $this->assertSame('reports@example.test', $createdAudit->new_values['delivery_email'] ?? null);
        $this->assertTrue((bool) ($createdAudit->new_values['delivery_offsite'] ?? false));

        $this->actingAs($registrar)
            ->get(route('reports.custom.index'))
            ->assertOk()
            ->assertSee('Email: reports@example.test')
            ->assertSee('Off-site upload');

        $this->actingAs($registrar)
            ->get(route('reports.custom.preview', $definition))
            ->assertOk()
            ->assertSee('Delivery')
            ->assertSee('Email: reports@example.test; Off-site upload');

        // Configuring delivery requires reports.export even when reports.custom is granted.
        $customRole = Role::query()->create([
            'name' => 'Report Builder Only',
            'slug' => 'report_builder_only',
            'scope' => 'school',
            'description' => 'Custom report builder without report export.',
            'is_system' => false,
        ]);
        $customRole->permissions()->sync(
            Permission::query()->whereIn('slug', ['reports.view', 'reports.custom'])->pluck('id')
        );

        $builderOnly = User::factory()->create(['school_id' => $school->id]);
        $builderOnly->roles()->attach($customRole->id, ['school_id' => $school->id]);
        $builderOnly = $builderOnly->fresh();

        $this->actingAs($builderOnly)
            ->get(route('reports.custom.index'))
            ->assertOk()
            ->assertSee('Configuring report delivery requires the')
            ->assertDontSee('Email snapshot to');

        $this->actingAs($builderOnly)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Blocked delivery settings',
                'delivery_email' => 'leak@example.test',
            ]))
            ->assertForbidden();

        $this->actingAs($builderOnly)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Builder only report',
                'filters' => ['student_status' => 'active'],
            ]))
            ->assertRedirect(route('reports.custom.index'))
            ->assertSessionHasNoErrors();

        $builderReport = ReportDefinition::withoutGlobalScopes()->where('name', 'Builder only report')->firstOrFail();
        $this->assertNull($builderReport->delivery_email);
        $this->assertFalse($builderReport->delivery_offsite);

        // A user without reports.export cannot change or clear existing delivery settings.
        $this->actingAs($builderOnly)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Blocked offsite setting',
                'deliver_offsite' => '1',
            ]))
            ->assertForbidden();

        $this->actingAs($builderOnly)
            ->put(route('reports.custom.update', $definition), $this->payload([
                'name' => 'Daily delivery report',
                'schedule' => 'daily',
                'filters' => ['student_status' => 'active'],
            ]))
            ->assertRedirect(route('reports.custom.index'))
            ->assertSessionHasNoErrors();

        $definition->refresh();
        $this->assertSame('reports@example.test', $definition->delivery_email);
        $this->assertTrue($definition->delivery_offsite);

        // Changing delivery settings resets the previous delivery outcome without clearing a valid snapshot.
        $definition->forceFill([
            'last_run_at' => now(),
            'last_status' => 'generated',
            'last_row_count' => 1,
            'last_delivery_at' => now(),
            'last_delivery_status' => 'accepted',
            'last_delivery_error' => null,
        ])->save();
        Storage::disk('local')->put("reports/{$school->id}/definition-{$definition->id}.csv", "Student number\nCFG-001\n");

        $this->actingAs($registrar)
            ->put(route('reports.custom.update', $definition), $this->payload([
                'name' => 'Daily delivery report',
                'schedule' => 'daily',
                'delivery_email' => 'finance@example.test',
                'deliver_offsite' => '0',
                'filters' => ['student_status' => 'active'],
            ]))
            ->assertRedirect(route('reports.custom.index'));

        $definition->refresh();
        $this->assertSame('finance@example.test', $definition->delivery_email);
        $this->assertFalse($definition->delivery_offsite);
        $this->assertNull($definition->last_delivery_at);
        $this->assertNull($definition->last_delivery_status);
        $this->assertNull($definition->last_delivery_error);
        $this->assertTrue(Storage::disk('local')->exists("reports/{$school->id}/definition-{$definition->id}.csv"));

        $updatedAudit = AuditLog::query()->where('action', 'report.definition_updated')->latest('id')->firstOrFail();
        $this->assertTrue((bool) ($updatedAudit->new_values['delivery_reset'] ?? false));
        $this->assertSame('reports@example.test', $updatedAudit->old_values['delivery_email'] ?? null);

        // Other schools cannot see or alter this school's delivery configuration.
        $this->actingAs($otherRegistrar)
            ->get(route('reports.custom.index'))
            ->assertOk()
            ->assertDontSee('finance@example.test');
        $this->actingAs($otherRegistrar)
            ->put(route('reports.custom.update', $definition), $this->payload([
                'name' => 'Hijacked',
                'delivery_email' => 'hijack@example.test',
            ]))
            ->assertNotFound();
    }

    public function test_scheduled_report_delivers_snapshot_email_and_offsite_with_audits(): void
    {
        $this->seedAccessControl();
        $this->configureMail();
        config([
            'reports.offsite.disk' => 'offsite',
            'reports.offsite.path' => 'reports',
        ]);
        Storage::fake('offsite');
        Mail::fake();

        $school = School::factory()->create(['code' => 'DLV-SEND', 'name' => 'Delivery Send Academy']);
        $this->buildDeliveryData($school, 'SND');
        $registrar = $this->userWithRole($school, 'registrar');

        $expectedAttachment = 'daily-delivery-report-snapshot-';

        $this->actingAs($registrar)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Daily delivery report',
                'delivery_email' => 'reports@example.test',
                'deliver_offsite' => '1',
            ]))
            ->assertRedirect(route('reports.custom.index'));

        $this->actingAs($registrar)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Email only report',
                'delivery_email' => 'only@example.test',
                'deliver_offsite' => '0',
            ]))
            ->assertRedirect(route('reports.custom.index'));

        $this->actingAs($registrar)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Offsite only report',
                'deliver_offsite' => '1',
            ]))
            ->assertRedirect(route('reports.custom.index'));

        $both = ReportDefinition::withoutGlobalScopes()->where('name', 'Daily delivery report')->firstOrFail();
        $emailOnly = ReportDefinition::withoutGlobalScopes()->where('name', 'Email only report')->firstOrFail();
        $offsiteOnly = ReportDefinition::withoutGlobalScopes()->where('name', 'Offsite only report')->firstOrFail();

        $this->artisan('reports:run-scheduled', ['--school' => $school->code])
            ->expectsOutputToContain('delivery(ies) accepted')
            ->assertSuccessful();

        $both->refresh();
        $emailOnly->refresh();
        $offsiteOnly->refresh();

        $this->assertSame('generated', $both->last_status);
        $this->assertSame('accepted', $both->last_delivery_status);
        $this->assertNull($both->last_delivery_error);
        $this->assertNotNull($both->last_delivery_at);
        $this->assertSame('sent', $emailOnly->last_delivery_status);
        $this->assertSame('uploaded', $offsiteOnly->last_delivery_status);

        $this->assertSame(2, EmailLog::query()->where('school_id', $school->id)->count());
        $emailLog = EmailLog::query()->where('to_email', 'reports@example.test')->firstOrFail();
        $this->assertSame(EmailLog::STATUS_SENT, $emailLog->status);
        $this->assertNull($emailLog->error);
        $this->assertStringContainsString('Daily delivery report', (string) $emailLog->subject);
        $this->assertSame(EmailLog::STATUS_SENT, EmailLog::query()->where('to_email', 'only@example.test')->firstOrFail()->status);

        $localPath = Storage::disk('local')->path("reports/{$school->id}/definition-{$both->id}.csv");
        $attachmentName = str($both->name)->slug()->limit(60, '')->toString()
            .'-snapshot-'.$both->last_run_at->format('Ymd-His').'.csv';
        $this->assertStringStartsWith($expectedAttachment, $attachmentName);
        $this->assertStringContainsString('SND-001', (string) file_get_contents($localPath));

        Mail::assertSent(SchoolNotificationMail::class, 2);
        Mail::assertSent(SchoolNotificationMail::class, function (SchoolNotificationMail $mail) use ($localPath, $attachmentName, $both, $school) {
            if (! $mail->hasTo('reports@example.test')) {
                return false;
            }

            $mail->assertHasAttachment(
                Attachment::fromPath($localPath)->as($attachmentName)->withMime('text/csv')
            );

            return $mail->schoolName === $school->name
                && $mail->mailSubject === 'Scheduled report: '.$both->name.' ('.$both->last_run_at->format('Y-m-d H:i').')'
                && str_contains($mail->mailBody, 'Rows: 1')
                && str_contains($mail->mailBody, 'CSV snapshot is attached');
        });

        $remote = "reports/{$school->id}/definition-{$both->id}/{$attachmentName}";
        Storage::disk('offsite')->assertExists($remote);
        Storage::disk('offsite')->assertExists($remote.'.sha256');

        $localContents = (string) file_get_contents($localPath);
        $this->assertSame($localContents, Storage::disk('offsite')->get($remote));
        $this->assertSame(
            hash('sha256', $localContents).'  '.$attachmentName.PHP_EOL,
            Storage::disk('offsite')->get($remote.'.sha256')
        );

        $offsiteOnlyName = str($offsiteOnly->name)->slug()->limit(60, '')->toString()
            .'-snapshot-'.$offsiteOnly->last_run_at->format('Ymd-His').'.csv';
        $offsiteOnlyRemote = "reports/{$school->id}/definition-{$offsiteOnly->id}/{$offsiteOnlyName}";
        Storage::disk('offsite')->assertExists($offsiteOnlyRemote);
        Storage::disk('offsite')->assertExists($offsiteOnlyRemote.'.sha256');

        $completedAudits = AuditLog::query()
            ->where('action', 'report.delivery_completed')
            ->where('school_id', $school->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(3, $completedAudits);

        $bothAudit = $completedAudits->firstWhere('model_id', $both->id);
        $this->assertNotNull($bothAudit);
        $this->assertSame('accepted', $bothAudit->new_values['status'] ?? null);
        $this->assertSame($emailLog->id, $bothAudit->new_values['email_log_id'] ?? null);
        $this->assertSame('sent', $bothAudit->new_values['email_status'] ?? null);
        $this->assertSame('offsite', $bothAudit->new_values['offsite_disk'] ?? null);
        $this->assertSame($remote, $bothAudit->new_values['offsite_path'] ?? null);

        // Manual snapshots stay local only even when delivery is configured.
        $this->actingAs($registrar)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Manual only snapshot',
                'schedule' => 'none',
                'delivery_email' => 'manual@example.test',
                'deliver_offsite' => '1',
            ]))
            ->assertRedirect(route('reports.custom.index'));

        $manual = ReportDefinition::withoutGlobalScopes()->where('name', 'Manual only snapshot')->firstOrFail();
        $manual->forceFill(['last_run_at' => null])->save();
        $filesBefore = Storage::disk('offsite')->allFiles();

        $this->actingAs($registrar)
            ->post(route('reports.custom.snapshot', $manual))
            ->assertRedirect(route('reports.custom.preview', $manual))
            ->assertSessionHas('success');

        $manual->refresh();
        $this->assertSame('generated', $manual->last_status);
        $this->assertNull($manual->last_delivery_at);
        $this->assertNull($manual->last_delivery_status);
        $this->assertSame(2, EmailLog::query()->where('school_id', $school->id)->count());
        $this->assertSame($filesBefore, Storage::disk('offsite')->allFiles());
        Mail::assertSent(SchoolNotificationMail::class, 2);

        // A second scheduled run is not due and sends nothing new.
        $this->artisan('reports:run-scheduled', ['--school' => $school->code])->assertSuccessful();
        $this->assertSame(2, EmailLog::query()->where('school_id', $school->id)->count());
        Mail::assertSent(SchoolNotificationMail::class, 2);
    }

    public function test_report_delivery_failures_are_recorded_honestly(): void
    {
        $this->seedAccessControl();
        Mail::fake();

        config([
            'mail.default' => 'log',
            'mail.from.address' => 'school@example.test',
            'reports.offsite.disk' => '',
            'reports.offsite.path' => 'reports',
        ]);

        $school = School::factory()->create(['code' => 'DLV-FAIL', 'name' => 'Delivery Fail Academy']);
        $this->buildDeliveryData($school, 'FIL');
        $registrar = $this->userWithRole($school, 'registrar');

        $this->actingAs($registrar)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Unconfigured delivery report',
                'delivery_email' => 'reports@example.test',
                'deliver_offsite' => '1',
            ]))
            ->assertRedirect(route('reports.custom.index'));

        $unconfigured = ReportDefinition::withoutGlobalScopes()->where('name', 'Unconfigured delivery report')->firstOrFail();

        $this->artisan('reports:run-scheduled', ['--school' => $school->code])
            ->expectsOutputToContain('delivery failure(s)')
            ->assertExitCode(1);

        $unconfigured->refresh();
        $this->assertSame('generated', $unconfigured->last_status);
        $this->assertTrue(Storage::disk('local')->exists("reports/{$school->id}/definition-{$unconfigured->id}.csv"));
        $this->assertSame('failed', $unconfigured->last_delivery_status);
        $this->assertStringContainsString('Email unconfigured', (string) $unconfigured->last_delivery_error);
        $this->assertStringContainsString('No off-site report disk is configured', (string) $unconfigured->last_delivery_error);
        $this->assertNotNull($unconfigured->last_delivery_at);

        $unconfiguredLog = EmailLog::query()->where('to_email', 'reports@example.test')->firstOrFail();
        $this->assertSame(EmailLog::STATUS_UNCONFIGURED, $unconfiguredLog->status);
        $this->assertStringContainsString('not configured for delivery', (string) $unconfiguredLog->error);
        $this->assertNotSame(EmailLog::STATUS_SENT, $unconfiguredLog->status);
        Mail::assertNothingSent();

        $failedAudit = AuditLog::query()->where('action', 'report.delivery_failed')->where('model_id', $unconfigured->id)->latest('id')->firstOrFail();
        $this->assertSame('failed', $failedAudit->new_values['status'] ?? null);
        $this->assertNotEmpty($failedAudit->new_values['errors'] ?? []);

        // Partial failure: email is sent but off-site upload fails because no disk is configured.
        $this->configureMail();
        config(['reports.offsite.disk' => '']);

        $this->actingAs($registrar)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Partial delivery report',
                'delivery_email' => 'partial@example.test',
                'deliver_offsite' => '1',
            ]))
            ->assertRedirect(route('reports.custom.index'));

        $partial = ReportDefinition::withoutGlobalScopes()->where('name', 'Partial delivery report')->firstOrFail();

        $this->artisan('reports:run-scheduled', ['--school' => $school->code])->assertExitCode(1);

        $partial->refresh();
        $this->assertSame('generated', $partial->last_status);
        $this->assertSame('partial', $partial->last_delivery_status);
        $this->assertStringContainsString('No off-site report disk is configured', (string) $partial->last_delivery_error);
        $this->assertSame(EmailLog::STATUS_SENT, EmailLog::query()->where('to_email', 'partial@example.test')->firstOrFail()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'report.delivery_partial')->where('model_id', $partial->id)->exists());

        // A configured disk that cannot be resolved fails honestly and leaves no partial upload.
        config(['reports.offsite.disk' => 'missing-report-disk']);

        $offsiteOnly = ReportDefinition::factory()->forSchool($school)->create([
            'name' => 'Offsite failure report',
            'type' => 'students',
            'schedule' => 'daily',
            'delivery_email' => null,
            'delivery_offsite' => true,
            'filters' => ['student_status' => 'active'],
        ]);

        $this->artisan('reports:run-scheduled', ['--school' => $school->code])->assertExitCode(1);

        $offsiteOnly->refresh();
        $this->assertSame('generated', $offsiteOnly->last_status);
        $this->assertSame('failed', $offsiteOnly->last_delivery_status);
        $this->assertNotEmpty($offsiteOnly->last_delivery_error);

        // Missing attachment files are rejected before the mailer sends anything.
        $log = EmailLog::query()->create([
            'school_id' => $school->id,
            'to_email' => 'missing@example.test',
            'subject' => 'Missing attachment',
            'status' => EmailLog::STATUS_QUEUED,
        ]);

        try {
            app(EmailManager::class)->send($log, 'Body', $school->name, storage_path('missing-report-attachment.csv'));
            $this->fail('Expected a missing attachment to throw.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Email attachment not found', $exception->getMessage());
        }
        $this->assertSame(EmailLog::STATUS_QUEUED, $log->fresh()->status);

        // Delivering without a local snapshot fails and is audited instead of silently succeeding.
        $missing = ReportDefinition::factory()->forSchool($school)->create([
            'name' => 'Missing snapshot report',
            'type' => 'students',
            'schedule' => 'none',
            'delivery_email' => 'missing-snapshot@example.test',
            'delivery_offsite' => false,
            'filters' => ['student_status' => 'active'],
        ]);

        $result = app(ReportDeliveryService::class)->deliver($missing);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('Local snapshot file is missing', $result['errors'][0]);
        $missing->refresh();
        $this->assertSame('failed', $missing->last_delivery_status);
        $this->assertTrue(AuditLog::query()->where('action', 'report.delivery_failed')->where('model_id', $missing->id)->exists());
    }

    public function test_scheduled_report_delivers_non_csv_snapshot_with_matching_name_mime_and_audit(): void
    {
        $this->seedAccessControl();
        $this->configureMail();
        config([
            'reports.offsite.disk' => 'offsite',
            'reports.offsite.path' => 'reports',
        ]);
        Storage::fake('offsite');
        Mail::fake();

        $school = School::factory()->create(['code' => 'DLV-XLSX', 'name' => 'Delivery XLSX Academy']);
        $this->buildDeliveryData($school, 'XLX');
        $registrar = $this->userWithRole($school, 'registrar');

        $this->actingAs($registrar)
            ->post(route('reports.custom.store'), $this->payload([
                'name' => 'Workbook delivery report',
                'snapshot_format' => 'xlsx',
                'delivery_email' => 'workbook@example.test',
                'deliver_offsite' => '1',
            ]))
            ->assertRedirect(route('reports.custom.index'))
            ->assertSessionHasNoErrors();

        $definition = ReportDefinition::withoutGlobalScopes()->where('name', 'Workbook delivery report')->firstOrFail();
        $this->assertSame('xlsx', $definition->snapshotFormat());

        $this->artisan('reports:run-scheduled', ['--school' => $school->code])->assertSuccessful();

        $definition->refresh();
        $this->assertSame('generated', $definition->last_status);
        $this->assertSame('accepted', $definition->last_delivery_status);
        $this->assertSame(1, (int) $definition->last_row_count);

        $localPath = Storage::disk('local')->path("reports/{$school->id}/definition-{$definition->id}.xlsx");
        $this->assertFileExists($localPath);
        $localContents = (string) file_get_contents($localPath);
        $this->assertStringStartsWith('PK', $localContents);

        $attachmentName = str($definition->name)->slug()->limit(60, '')->toString()
            .'-snapshot-'.$definition->last_run_at->format('Ymd-His').'.xlsx';

        Mail::assertSent(SchoolNotificationMail::class, 1);
        Mail::assertSent(SchoolNotificationMail::class, function (SchoolNotificationMail $mail) use ($localPath, $attachmentName) {
            if (! $mail->hasTo('workbook@example.test')) {
                return false;
            }

            $mail->assertHasAttachment(
                Attachment::fromPath($localPath)
                    ->as($attachmentName)
                    ->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            );

            return str_contains($mail->mailBody, 'Format: Excel (XLSX)')
                && str_contains($mail->mailBody, 'Rows: 1')
                && str_contains($mail->mailBody, 'The Excel (XLSX) snapshot is attached');
        });

        $remote = "reports/{$school->id}/definition-{$definition->id}/{$attachmentName}";
        Storage::disk('offsite')->assertExists($remote);
        Storage::disk('offsite')->assertExists($remote.'.sha256');
        $this->assertSame($localContents, Storage::disk('offsite')->get($remote));
        $this->assertSame(
            hash('sha256', $localContents).'  '.$attachmentName.PHP_EOL,
            Storage::disk('offsite')->get($remote.'.sha256')
        );

        $completedAudit = AuditLog::query()
            ->where('action', 'report.delivery_completed')
            ->where('model_id', $definition->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('accepted', $completedAudit->new_values['status'] ?? null);
        $this->assertSame($remote, $completedAudit->new_values['offsite_path'] ?? null);
    }
}
