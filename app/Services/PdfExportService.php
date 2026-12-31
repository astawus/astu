<?php

namespace App\Services;

use App\Jobs\GeneratePdfExportJob;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\PdfExport;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PdfExportService
{
    public const EXPIRY_HOURS = 24;

    public const STALE_HOURS = 24;

    /**
     * Create a tracked PDF export and dispatch the generation job.
     *
     * @param  array<string, mixed>  $params
     */
    public function queue(Student $student, string $type, User $user, array $params = []): PdfExport
    {
        if (! in_array($type, PdfExport::TYPES, true)) {
            throw new RuntimeException("Unsupported PDF export type [{$type}].");
        }

        $export = PdfExport::withoutGlobalScopes()->create([
            'school_id' => $student->school_id,
            'user_id' => $user->id,
            'student_id' => $student->id,
            'type' => $type,
            'params' => $params,
            'status' => PdfExport::STATUS_QUEUED,
            'filename' => $this->filenameFor($student, $type),
        ]);

        Audit::log(
            'pdf_export.queued',
            $export,
            "Queued {$export->typeLabel()} PDF for {$student->fullName()} ({$student->student_number})",
            [],
            [
                'type' => $type,
                'student_id' => $student->id,
                'user_id' => $user->id,
                'params' => $params,
            ],
            (int) $student->school_id,
        );

        GeneratePdfExportJob::dispatch((int) $export->id);

        return $export;
    }

    /**
     * Resolve report card year and term filters for the student's school.
     *
     * @return array{year: ?AcademicYear, term: ?AcademicTerm}
     */
    public function resolveReportParameters(Student $student, ?int $academicYearId, ?int $academicTermId): array
    {
        $years = AcademicYear::withoutGlobalScopes()
            ->where('school_id', $student->school_id)
            ->orderByDesc('start_date')
            ->get();

        if ($academicYearId !== null) {
            $year = $years->firstWhere('id', $academicYearId);
            abort_if($year === null, 404, 'The requested academic year was not found.');
        } else {
            $year = $years->firstWhere('is_current', true) ?? $years->first();
        }

        $term = null;

        if ($academicTermId !== null) {
            abort_if($year === null, 404, 'The requested academic term was not found for this academic year.');

            $term = AcademicTerm::withoutGlobalScopes()
                ->where('school_id', $student->school_id)
                ->where('academic_year_id', $year->id)
                ->find($academicTermId);

            abort_if($term === null, 404, 'The requested academic term was not found for this academic year.');
        }

        return ['year' => $year, 'term' => $term];
    }

    /**
     * Data passed to the report card PDF template.
     *
     * @return array<string, mixed>
     */
    public function reportCardData(Student $student, ?AcademicYear $year, ?AcademicTerm $term, ResultService $results): array
    {
        return [
            'student' => $student,
            'school' => $student->school,
            'year' => $year,
            'term' => $term,
            'summary' => $results->summary($student, $year?->id, $term?->id),
            'rank' => $results->studentRank($student, $year?->id, $term?->id),
            'attendanceRate' => $results->attendanceRate($student, $year),
            'generatedAt' => now(),
        ];
    }

    /**
     * Data passed to the transcript PDF template.
     *
     * @return array<string, mixed>
     */
    public function transcriptData(Student $student, ResultService $results): array
    {
        $years = AcademicYear::withoutGlobalScopes()
            ->where('school_id', $student->school_id)
            ->orderBy('start_date')
            ->get();

        $annual = $years->map(fn (AcademicYear $year) => [
            'year' => $year,
            'summary' => $results->summary($student, $year->id),
            'rank' => $results->studentRank($student, $year->id),
        ])->filter(fn ($row) => $row['summary']['rows'] !== [])->values();

        $scale = $results->gradingScale((int) $student->school_id);
        $totalObtained = (float) $annual->sum(fn (array $row) => (float) $row['summary']['total_obtained']);
        $totalMaximum = (float) $annual->sum(fn (array $row) => (float) $row['summary']['total_maximum']);
        $overallAverage = $totalMaximum > 0 ? round($totalObtained / $totalMaximum * 100, 2) : null;
        $overallRank = $results->studentRank($student);

        return [
            'student' => $student,
            'school' => $student->school,
            'annual' => $annual,
            'overall' => [
                'total_obtained' => round($totalObtained, 2),
                'total_maximum' => round($totalMaximum, 2),
                'average' => $overallAverage,
                'grade' => $overallAverage !== null ? $scale?->gradeFor($overallAverage) : null,
                'rank' => $overallRank['rank'],
                'rank_total' => $overallRank['total'],
            ],
            'generatedAt' => now(),
        ];
    }

    /**
     * Recent PDF exports requested by this user for the given student.
     *
     * @return Collection<int, PdfExport>
     */
    public function recentFor(Student $student, User $user, int $limit = 10): Collection
    {
        return PdfExport::withoutGlobalScopes()
            ->where('school_id', $student->school_id)
            ->where('user_id', $user->id)
            ->where('student_id', $student->id)
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Generate a queued PDF export and store it on the private local disk.
     */
    public function generate(int $exportId): void
    {
        $export = PdfExport::withoutGlobalScopes()->find($exportId);

        if (! $export) {
            return;
        }

        if ($export->status === PdfExport::STATUS_COMPLETED && $export->isDownloadable()) {
            return;
        }

        $storedPath = null;

        try {
            $export->forceFill([
                'status' => PdfExport::STATUS_PROCESSING,
                'path' => null,
                'error' => null,
                'completed_at' => null,
                'expires_at' => null,
            ])->save();

            $student = Student::withoutGlobalScopes()
                ->with([
                    'school',
                    'activeEnrollment.gradeLevel',
                    'activeEnrollment.section',
                    'enrollments.gradeLevel',
                    'enrollments.academicYear',
                ])
                ->find($export->student_id);

            if (! $student || (int) $student->school_id !== (int) $export->school_id) {
                throw new RuntimeException('The student for this PDF export no longer exists.');
            }

            $results = app(ResultService::class);

            [$view, $data] = match ($export->type) {
                PdfExport::TYPE_REPORT_CARD => $this->renderReportCard($export, $student, $results),
                PdfExport::TYPE_TRANSCRIPT => $this->renderTranscript($student, $results),
                default => throw new RuntimeException("Unsupported PDF export type [{$export->type}]."),
            };

            $contents = Pdf::loadView($view, $data)->setPaper('a4')->output();
            $storedPath = $this->storagePath($export);
            $written = Storage::disk('local')->put($storedPath, $contents);

            if ($written !== true) {
                throw new RuntimeException('The PDF export could not be written to local storage.');
            }

            $export->forceFill([
                'status' => PdfExport::STATUS_COMPLETED,
                'path' => $storedPath,
                'error' => null,
                'completed_at' => now(),
                'expires_at' => now()->addHours(self::EXPIRY_HOURS),
            ])->save();

            Audit::log(
                'pdf_export.completed',
                $export,
                "Generated {$export->typeLabel()} PDF for {$student->fullName()} ({$student->student_number})",
                [],
                [
                    'type' => $export->type,
                    'student_id' => $student->id,
                    'user_id' => $export->user_id,
                    'bytes' => strlen($contents),
                ],
                (int) $export->school_id,
            );
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }

            $this->markFailed($exportId, $exception);
        }
    }

    /**
     * Record a failed PDF generation attempt without leaving a partial file behind.
     */
    public function markFailed(int $exportId, ?Throwable $exception = null, string $fallback = 'The PDF export job failed unexpectedly.'): void
    {
        $export = PdfExport::withoutGlobalScopes()->find($exportId);

        if (! $export) {
            return;
        }

        if ($export->path !== null) {
            Storage::disk('local')->delete($export->path);
        }

        $message = trim((string) ($exception?->getMessage() ?? '')) ?: $fallback;

        $export->forceFill([
            'status' => PdfExport::STATUS_FAILED,
            'path' => null,
            'error' => mb_substr($message, 0, 500),
            'completed_at' => null,
            'expires_at' => now()->addHours(self::EXPIRY_HOURS),
        ])->save();

        Audit::log(
            'pdf_export.failed',
            $export,
            "PDF export failed for {$export->typeLabel()} export #{$export->id}",
            [],
            [
                'type' => $export->type,
                'student_id' => $export->student_id,
                'user_id' => $export->user_id,
                'error' => mb_substr($message, 0, 200),
            ],
            (int) $export->school_id,
        );
    }

    /**
     * Delete expired exports and stale never-finished records with their files.
     *
     * @return array{records: int, files: int}
     */
    public function prune(bool $dryRun = false): array
    {
        $cutoff = now();
        $staleCutoff = now()->subHours(self::STALE_HOURS);

        $query = PdfExport::withoutGlobalScopes()
            ->where(function ($query) use ($cutoff, $staleCutoff) {
                $query->where('expires_at', '<=', $cutoff)
                    ->orWhere(function ($query) use ($staleCutoff) {
                        $query->whereNull('expires_at')
                            ->where('created_at', '<=', $staleCutoff);
                    });
            });

        $exports = (clone $query)->get();

        if ($dryRun) {
            $files = $exports->filter(fn (PdfExport $export) => $export->path !== null
                && Storage::disk('local')->exists($export->path))->count();

            return ['records' => $exports->count(), 'files' => $files];
        }

        $records = 0;
        $files = 0;

        foreach ($exports as $export) {
            if ($export->path !== null && Storage::disk('local')->exists($export->path)) {
                Storage::disk('local')->delete($export->path);
                $files++;
            }

            $export->delete();
            $records++;
        }

        if ($records > 0) {
            Audit::log(
                'system.pdf_exports_pruned',
                null,
                "Pruned {$records} expired PDF export record(s) and {$files} file(s)",
                [],
                [
                    'records' => $records,
                    'files' => $files,
                    'cutoff' => $cutoff->toIso8601String(),
                ],
            );
        }

        return ['records' => $records, 'files' => $files];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    protected function renderReportCard(PdfExport $export, Student $student, ResultService $results): array
    {
        $params = is_array($export->params) ? $export->params : [];
        $year = null;
        $term = null;

        if (! empty($params['academic_year_id'])) {
            $year = AcademicYear::withoutGlobalScopes()
                ->where('school_id', $student->school_id)
                ->find((int) $params['academic_year_id']);

            if (! $year) {
                throw new RuntimeException('The academic year for this PDF export no longer exists.');
            }
        }

        if (! empty($params['academic_term_id'])) {
            if (! $year) {
                throw new RuntimeException('The academic term for this PDF export no longer exists.');
            }

            $term = AcademicTerm::withoutGlobalScopes()
                ->where('school_id', $student->school_id)
                ->where('academic_year_id', $year->id)
                ->find((int) $params['academic_term_id']);

            if (! $term) {
                throw new RuntimeException('The academic term for this PDF export no longer exists.');
            }
        }

        return ['results.pdf.report-card', $this->reportCardData($student, $year, $term, $results)];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    protected function renderTranscript(Student $student, ResultService $results): array
    {
        return ['results.pdf.transcript', $this->transcriptData($student, $results)];
    }

    protected function filenameFor(Student $student, string $type): string
    {
        $number = trim((string) $student->student_number) ?: 'student-'.$student->id;

        return match ($type) {
            PdfExport::TYPE_TRANSCRIPT => 'transcript-'.$number.'.pdf',
            default => 'report-card-'.$number.'.pdf',
        };
    }

    protected function storagePath(PdfExport $export): string
    {
        return 'pdf-exports/'.$export->school_id.'/'.now()->format('Ymd').'/'.Str::uuid().'.pdf';
    }
}
