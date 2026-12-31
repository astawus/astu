<?php

namespace Tests\Feature;

use App\Jobs\GeneratePdfExportJob;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Guardian;
use App\Models\PdfExport;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\PdfExportService;
use App\Services\ResultService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PdfExportTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /**
     * @return array{school: School, admin: User, year: AcademicYear, term: AcademicTerm, student: Student}
     */
    protected function schoolWithStudent(): array
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'PDF Export Academy']);
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Hanna',
            'last_name' => 'Tesfaye',
            'student_number' => 'PDF-001',
        ]);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 100,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 87,
        ]);

        return [
            'school' => $school,
            'admin' => $admin,
            'year' => $structure['year'],
            'term' => $structure['term'],
            'student' => $student,
        ];
    }

    protected function parentFor(School $school, Student $student): User
    {
        $parentUser = $this->userWithRole($school, 'parent');
        $guardian = Guardian::factory()->verified()->create([
            'user_id' => $parentUser->id,
            'phone' => '+251911110001',
        ]);

        $student->guardians()->attach($guardian->id, [
            'relationship' => 'Mother',
            'is_primary' => true,
            'is_emergency' => false,
        ]);

        return $parentUser;
    }

    public function test_staff_can_queue_report_card_and_transcript_exports_and_download_them(): void
    {
        $data = $this->schoolWithStudent();
        $admin = $data['admin'];
        $student = $data['student'];
        $school = $data['school'];

        Queue::fake();

        $this->actingAs($admin)
            ->post(route('results.pdf-exports.store', $student), [
                'type' => PdfExport::TYPE_REPORT_CARD,
                'academic_year_id' => $data['year']->id,
                'academic_term_id' => $data['term']->id,
            ])
            ->assertRedirect(route('results.student', ['student' => $student, 'academic_year_id' => $data['year']->id]))
            ->assertSessionHas('success');

        $reportCard = PdfExport::withoutGlobalScopes()->where('type', PdfExport::TYPE_REPORT_CARD)->firstOrFail();
        $this->assertSame($school->id, $reportCard->school_id);
        $this->assertSame($admin->id, $reportCard->user_id);
        $this->assertSame($student->id, $reportCard->student_id);
        $this->assertSame(PdfExport::STATUS_QUEUED, $reportCard->status);
        $this->assertSame('report-card-PDF-001.pdf', $reportCard->filename);
        $this->assertSame($data['year']->id, $reportCard->params['academic_year_id']);
        $this->assertSame($data['term']->id, $reportCard->params['academic_term_id']);
        $this->assertTrue(AuditLog::query()->where('action', 'pdf_export.queued')->exists());

        Queue::assertPushed(GeneratePdfExportJob::class, fn (GeneratePdfExportJob $job) => $job->exportId === $reportCard->id);

        (new GeneratePdfExportJob($reportCard->id))->handle(app(PdfExportService::class));
        $reportCard->refresh();

        $this->assertSame(PdfExport::STATUS_COMPLETED, $reportCard->status);
        $this->assertNotNull($reportCard->path);
        $this->assertNotNull($reportCard->completed_at);
        $this->assertTrue($reportCard->expires_at->isFuture());
        $this->assertTrue(Storage::disk('local')->exists($reportCard->path));
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($reportCard->path));
        $this->assertTrue(AuditLog::query()->where('action', 'pdf_export.completed')->exists());

        $download = $this->actingAs($admin)->get(route('pdf-exports.download', $reportCard));
        $download->assertOk();
        $download->assertDownload('report-card-PDF-001.pdf');
        $this->assertStringStartsWith('%PDF-', file_get_contents($download->baseResponse->getFile()->getPathname()));

        Queue::fake();

        $this->actingAs($admin)
            ->post(route('results.pdf-exports.store', $student), [
                'type' => PdfExport::TYPE_TRANSCRIPT,
            ])
            ->assertRedirect(route('results.student', ['student' => $student]))
            ->assertSessionHas('success');

        $transcript = PdfExport::withoutGlobalScopes()->where('type', PdfExport::TYPE_TRANSCRIPT)->firstOrFail();
        $this->assertSame('transcript-PDF-001.pdf', $transcript->filename);
        $this->assertSame([], $transcript->params);
        Queue::assertPushed(GeneratePdfExportJob::class, fn (GeneratePdfExportJob $job) => $job->exportId === $transcript->id);

        (new GeneratePdfExportJob($transcript->id))->handle(app(PdfExportService::class));
        $transcript->refresh();
        $this->assertSame(PdfExport::STATUS_COMPLETED, $transcript->status);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($transcript->path));

        $this->actingAs($admin)
            ->get(route('pdf-exports.download', $transcript))
            ->assertOk()
            ->assertDownload('transcript-PDF-001.pdf');
    }

    public function test_report_card_and_transcript_data_include_rank_and_cumulative_average(): void
    {
        $data = $this->schoolWithStudent();
        $student = $data['student'];
        $results = app(ResultService::class);
        $exports = app(PdfExportService::class);

        $reportCard = $exports->reportCardData($student, $data['year'], $data['term'], $results);
        $this->assertSame(1, $reportCard['rank']['rank']);
        $this->assertSame(1, $reportCard['rank']['total']);
        $this->assertSame(87.0, $reportCard['summary']['average']);

        $transcript = $exports->transcriptData($student, $results);
        $this->assertSame(1, $transcript['overall']['rank']);
        $this->assertSame(1, $transcript['overall']['rank_total']);
        $this->assertSame(87.0, $transcript['overall']['average']);
        $this->assertSame(1, $transcript['annual']->first()['rank']['rank']);
    }

    public function test_staff_pdf_export_requests_require_results_permission_and_valid_type(): void
    {
        $data = $this->schoolWithStudent();
        $student = $data['student'];
        $librarian = $this->userWithRole($data['school'], 'librarian');

        $this->actingAs($librarian)
            ->post(route('results.pdf-exports.store', $student), [
                'type' => PdfExport::TYPE_REPORT_CARD,
            ])
            ->assertForbidden();

        $this->assertSame(0, PdfExport::withoutGlobalScopes()->count());

        $this->actingAs($data['admin'])
            ->post(route('results.pdf-exports.store', $student), [
                'type' => 'receipt',
            ])
            ->assertSessionHasErrors('type');

        $this->assertSame(0, PdfExport::withoutGlobalScopes()->count());

        $this->actingAs($data['admin'])
            ->post(route('results.pdf-exports.store', $student), [
                'type' => PdfExport::TYPE_REPORT_CARD,
                'academic_year_id' => 999999,
            ])
            ->assertNotFound();
    }

    public function test_parent_can_queue_report_card_only_for_linked_child_with_valid_period(): void
    {
        $data = $this->schoolWithStudent();
        $student = $data['student'];
        $school = $data['school'];
        $parentUser = $this->parentFor($school, $student);
        $unrelated = Student::factory()->forSchool($school)->create();

        $this->actingAs($parentUser)
            ->post(route('portal.parent.pdf-exports.store', $student), [
                'academic_year_id' => $data['year']->id,
                'academic_term_id' => $data['term']->id,
            ])
            ->assertRedirect(route('portal.parent.results', ['student' => $student, 'academic_year_id' => $data['year']->id]))
            ->assertSessionHas('success');

        $export = PdfExport::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(PdfExport::TYPE_REPORT_CARD, $export->type);
        $this->assertSame($parentUser->id, $export->user_id);
        $this->assertSame(PdfExport::STATUS_COMPLETED, $export->status);
        $this->assertSame($data['year']->id, $export->params['academic_year_id']);
        $this->assertSame($data['term']->id, $export->params['academic_term_id']);

        $this->actingAs($parentUser)
            ->get(route('pdf-exports.download', $export))
            ->assertOk()
            ->assertDownload('report-card-PDF-001.pdf');

        // A parent cannot request a transcript, even by posting a type field.
        $this->actingAs($parentUser)
            ->post(route('portal.parent.pdf-exports.store', $student), [
                'type' => PdfExport::TYPE_TRANSCRIPT,
                'academic_year_id' => $data['year']->id,
            ])
            ->assertRedirect();

        $latest = PdfExport::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame(PdfExport::TYPE_REPORT_CARD, $latest->type);

        // Unlinked children are rejected.
        $this->actingAs($parentUser)
            ->post(route('portal.parent.pdf-exports.store', $unrelated), [
                'academic_year_id' => $data['year']->id,
            ])
            ->assertForbidden();

        // Invalid year and mismatched term are rejected as not found.
        $this->actingAs($parentUser)
            ->post(route('portal.parent.pdf-exports.store', $student), [
                'academic_year_id' => 999999,
            ])
            ->assertNotFound();

        $otherTerm = AcademicTerm::factory()->forYear(AcademicYear::factory()->create([
            'school_id' => $school->id,
            'name' => '2031/2032',
        ]))->create();

        $this->actingAs($parentUser)
            ->post(route('portal.parent.pdf-exports.store', $student), [
                'academic_year_id' => $data['year']->id,
                'academic_term_id' => $otherTerm->id,
            ])
            ->assertNotFound();

        $this->assertSame(2, PdfExport::withoutGlobalScopes()->count());
    }

    public function test_pdf_export_download_is_owner_tenant_completed_and_unexpired_only(): void
    {
        $data = $this->schoolWithStudent();
        $admin = $data['admin'];
        $student = $data['student'];
        $school = $data['school'];
        $sameSchoolAdmin = $this->userWithRole($school, 'school_admin');

        $otherSchool = School::factory()->create();
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $path = 'pdf-exports/'.$school->id.'/test.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 test');

        $export = PdfExport::factory()->completed($path)->create([
            'school_id' => $school->id,
            'user_id' => $admin->id,
            'student_id' => $student->id,
        ]);

        $this->actingAs($admin)
            ->get(route('pdf-exports.download', $export))
            ->assertOk()
            ->assertDownload($export->filename);

        $this->actingAs($sameSchoolAdmin)
            ->get(route('pdf-exports.download', $export))
            ->assertNotFound();

        $this->actingAs($otherAdmin)
            ->get(route('pdf-exports.download', $export))
            ->assertNotFound();

        auth()->logout();
        $this->get(route('pdf-exports.download', $export))->assertRedirect(route('login'));

        $queued = PdfExport::factory()->create([
            'school_id' => $school->id,
            'user_id' => $admin->id,
            'student_id' => $student->id,
        ]);
        $this->actingAs($admin)->get(route('pdf-exports.download', $queued))->assertNotFound();

        $failed = PdfExport::factory()->failed()->create([
            'school_id' => $school->id,
            'user_id' => $admin->id,
            'student_id' => $student->id,
        ]);
        $this->actingAs($admin)->get(route('pdf-exports.download', $failed))->assertNotFound();

        $expiredPath = 'pdf-exports/'.$school->id.'/expired.pdf';
        Storage::disk('local')->put($expiredPath, '%PDF-1.4 expired');
        $expired = PdfExport::factory()->completed($expiredPath)->create([
            'school_id' => $school->id,
            'user_id' => $admin->id,
            'student_id' => $student->id,
            'expires_at' => now()->subMinute(),
        ]);
        $this->actingAs($admin)->get(route('pdf-exports.download', $expired))->assertNotFound();

        Storage::disk('local')->delete($path);
        $this->actingAs($admin)->get(route('pdf-exports.download', $export))->assertNotFound();
    }

    public function test_failed_pdf_export_records_error_audit_and_removes_partial_files(): void
    {
        $data = $this->schoolWithStudent();
        $admin = $data['admin'];
        $student = $data['student'];
        $school = $data['school'];

        $export = PdfExport::factory()->create([
            'school_id' => $school->id,
            'user_id' => $admin->id,
            'student_id' => $student->id,
            'type' => PdfExport::TYPE_REPORT_CARD,
            'params' => ['academic_year_id' => 999999, 'academic_term_id' => null],
        ]);

        (new GeneratePdfExportJob($export->id))->handle(app(PdfExportService::class));
        $export->refresh();

        $this->assertSame(PdfExport::STATUS_FAILED, $export->status);
        $this->assertNull($export->path);
        $this->assertStringContainsString('no longer exists', (string) $export->error);
        $this->assertTrue($export->expires_at->isFuture());
        $this->assertTrue(AuditLog::query()->where('action', 'pdf_export.failed')->exists());
        $this->assertSame([], Storage::disk('local')->allFiles('pdf-exports'));

        $queued = PdfExport::factory()->create([
            'school_id' => $school->id,
            'user_id' => $admin->id,
            'student_id' => $student->id,
        ]);

        (new GeneratePdfExportJob($queued->id))->failed(new RuntimeException('Worker timed out.'));

        $queued->refresh();
        $this->assertSame(PdfExport::STATUS_FAILED, $queued->status);
        $this->assertSame('Worker timed out.', $queued->error);
    }

    public function test_pdf_exports_prune_command_removes_expired_records_and_files_with_dry_run(): void
    {
        $data = $this->schoolWithStudent();
        $admin = $data['admin'];
        $student = $data['student'];
        $school = $data['school'];

        $expiredPath = 'pdf-exports/'.$school->id.'/expired.pdf';
        Storage::disk('local')->put($expiredPath, '%PDF-1.4 expired');
        $expired = PdfExport::factory()->completed($expiredPath)->create([
            'school_id' => $school->id,
            'user_id' => $admin->id,
            'student_id' => $student->id,
            'expires_at' => now()->subHour(),
        ]);

        $keepPath = 'pdf-exports/'.$school->id.'/keep.pdf';
        Storage::disk('local')->put($keepPath, '%PDF-1.4 keep');
        $keep = PdfExport::factory()->completed($keepPath)->create([
            'school_id' => $school->id,
            'user_id' => $admin->id,
            'student_id' => $student->id,
            'expires_at' => now()->addHour(),
        ]);

        $stale = PdfExport::factory()->create([
            'school_id' => $school->id,
            'user_id' => $admin->id,
            'student_id' => $student->id,
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);

        $this->artisan('pdf-exports:prune', ['--dry-run' => true])
            ->expectsOutputToContain('Dry run: 2 expired PDF export record(s) and 1 stored file(s) would be pruned.')
            ->assertSuccessful();

        $this->assertNotNull(PdfExport::withoutGlobalScopes()->find($expired->id));
        $this->assertTrue(Storage::disk('local')->exists($expiredPath));

        $this->artisan('pdf-exports:prune')
            ->expectsOutputToContain('Pruned 2 expired PDF export record(s) and 1 stored file(s).')
            ->assertSuccessful();

        $this->assertNull(PdfExport::withoutGlobalScopes()->find($expired->id));
        $this->assertNull(PdfExport::withoutGlobalScopes()->find($stale->id));
        $this->assertNotNull(PdfExport::withoutGlobalScopes()->find($keep->id));
        $this->assertFalse(Storage::disk('local')->exists($expiredPath));
        $this->assertTrue(Storage::disk('local')->exists($keepPath));
        $this->assertTrue(AuditLog::query()->where('action', 'system.pdf_exports_pruned')->exists());

        $events = collect(app(Schedule::class)->events());
        $this->assertTrue(
            $events->contains(fn ($event) => str_contains((string) $event->command, 'pdf-exports:prune'))
        );
    }

    public function test_results_pages_show_direct_pdf_downloads_and_queued_panel(): void
    {
        $data = $this->schoolWithStudent();
        $admin = $data['admin'];
        $student = $data['student'];
        $school = $data['school'];
        $parentUser = $this->parentFor($school, $student);

        $this->actingAs($admin)
            ->get(route('results.student', $student))
            ->assertOk()
            ->assertSee('Report card PDF')
            ->assertSee('Transcript PDF')
            ->assertSee(route('results.report-card', ['student' => $student, 'academic_year_id' => $data['year']->id]), false)
            ->assertSee(route('results.transcript', $student), false)
            ->assertDontSee('PDF downloads');

        Queue::fake();

        $this->actingAs($admin)
            ->post(route('results.pdf-exports.store', $student), [
                'type' => PdfExport::TYPE_REPORT_CARD,
            ]);

        $this->actingAs($admin)
            ->get(route('results.student', $student))
            ->assertOk()
            ->assertSee('PDF downloads')
            ->assertSee('Queued')
            ->assertSee('Refresh this page');

        $export = PdfExport::withoutGlobalScopes()->firstOrFail();
        (new GeneratePdfExportJob($export->id))->handle(app(PdfExportService::class));

        $this->actingAs($admin)
            ->get(route('results.student', $student))
            ->assertOk()
            ->assertSee('Completed')
            ->assertSee(route('pdf-exports.download', $export->fresh()), false);

        $this->actingAs($parentUser)
            ->get(route('portal.parent.results', $student))
            ->assertOk()
            ->assertSee('Download report card (PDF)')
            ->assertSee(route('portal.parent.report-card', ['student' => $student, 'academic_year_id' => $data['year']->id]), false)
            ->assertDontSee('PDF downloads');

        $this->actingAs($parentUser)
            ->post(route('portal.parent.pdf-exports.store', $student), [
                'academic_year_id' => $data['year']->id,
            ])
            ->assertRedirect();

        $parentExport = PdfExport::withoutGlobalScopes()
            ->where('user_id', $parentUser->id)
            ->latest('id')
            ->firstOrFail();
        (new GeneratePdfExportJob($parentExport->id))->handle(app(PdfExportService::class));
        $parentExport->refresh();

        $this->actingAs($parentUser)
            ->get(route('portal.parent.results', $student))
            ->assertOk()
            ->assertSee('PDF downloads')
            ->assertSee('Completed')
            ->assertSee(route('pdf-exports.download', $parentExport), false);
    }
}
