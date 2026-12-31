<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\LeaveRecord;
use App\Models\LibraryLoan;
use App\Models\LibraryTitle;
use App\Models\ReportDefinition;
use App\Models\School;
use App\Models\Section;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Support\Audit;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportBuilderService
{
    /**
     * Supported live export formats.
     *
     * @var list<string>
     */
    public const EXPORT_FORMATS = ['csv', 'xlsx', 'pdf', 'html'];

    public function __construct(protected XlsxWriterService $xlsx) {}

    /**
     * Content type and filename extension metadata for an export format.
     *
     * @return array{content_type: string, extension: string}
     */
    public function formatMeta(string $format): array
    {
        return match ($format) {
            'xlsx' => [
                'content_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'extension' => 'xlsx',
            ],
            'pdf' => [
                'content_type' => 'application/pdf',
                'extension' => 'pdf',
            ],
            'html' => [
                'content_type' => 'text/html; charset=UTF-8',
                'extension' => 'html',
            ],
            default => [
                'content_type' => 'text/csv',
                'extension' => 'csv',
            ],
        };
    }

    /**
     * @var list<string>
     */
    public const STUDENT_STATUSES = ['active', 'completed', 'transferred', 'withdrawn', 'all'];

    /**
     * @var list<string>
     */
    public const INVOICE_CATEGORIES = ['school_fees', 'lms', 'library_fine', 'other'];

    /**
     * @var list<string>
     */
    public const INVOICE_STATUSES = ['unpaid', 'partial', 'paid'];

    /**
     * @var list<string>
     */
    public const PUBLISHED_FILTERS = ['all', 'published', 'unpublished'];

    /**
     * Supported library loan statuses and their human labels.
     *
     * @var array<string, string>
     */
    public const LOAN_STATUSES = [
        'borrowed' => 'Borrowed',
        'returned' => 'Returned',
        'lost' => 'Lost',
    ];

    /**
     * Supported staff attendance statuses and their human labels.
     *
     * @var array<string, string>
     */
    public const STAFF_ATTENDANCE_STATUSES = [
        'present' => 'Present',
        'late' => 'Late',
        'half_day' => 'Half day',
        'on_leave' => 'On leave',
        'absent' => 'Absent',
    ];

    /**
     * Supported staff leave types and their human labels.
     *
     * @var array<string, string>
     */
    public const LEAVE_TYPES = [
        'annual' => 'Annual leave',
        'sick' => 'Sick leave',
        'maternity' => 'Maternity leave',
        'paternity' => 'Paternity leave',
        'unpaid' => 'Unpaid leave',
        'study' => 'Study leave',
        'other' => 'Other',
    ];

    /**
     * Supported staff leave statuses and their human labels.
     *
     * @var array<string, string>
     */
    public const LEAVE_STATUSES = [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
    ];

    /**
     * Report types that accept an inclusive date range filter.
     *
     * @var list<string>
     */
    public const DATE_RANGE_TYPES = ['attendance', 'library', 'staff_attendance', 'staff_leave'];

    /**
     * Allowed filter keys per report type.
     *
     * @var array<string, list<string>>
     */
    public const FILTER_KEYS = [
        'students' => ['academic_year_id', 'grade_level_id', 'section_id', 'student_status'],
        'attendance' => ['academic_year_id', 'grade_level_id', 'section_id', 'attendance_status', 'date_from', 'date_to'],
        'finance' => ['academic_year_id', 'category', 'invoice_status'],
        'results' => ['academic_year_id', 'grade_level_id', 'section_id', 'subject_id', 'exam_id', 'published'],
        'library' => ['library_title_id', 'loan_status', 'date_from', 'date_to'],
        'staff_attendance' => ['staff_id', 'staff_attendance_status', 'date_from', 'date_to'],
        'staff_leave' => ['staff_id', 'leave_type', 'leave_status', 'date_from', 'date_to'],
    ];

    /**
     * Validation rules for the type-specific filter fields.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function filterRules(string $type, int $schoolId, array $input = [], string $prefix = ''): array
    {
        $exists = fn (string $table) => Rule::exists($table, 'id')->where('school_id', $schoolId);
        $rules = [];

        if (! array_key_exists($type, ReportDefinition::TYPES)) {
            return $rules;
        }

        $keys = self::FILTER_KEYS[$type] ?? [];

        if (in_array('academic_year_id', $keys, true)) {
            $rules['academic_year_id'] = ['nullable', 'integer', $exists('academic_years')];
        }

        if (in_array('grade_level_id', $keys, true)) {
            $rules['grade_level_id'] = ['nullable', 'integer', $exists('grade_levels')];
        }

        if (in_array('section_id', $keys, true)) {
            $rules['section_id'] = ['nullable', 'integer', $exists('sections')];
        }

        if ($type === 'students') {
            $rules['student_status'] = ['nullable', Rule::in(self::STUDENT_STATUSES)];
        }

        if ($type === 'attendance') {
            $rules['attendance_status'] = ['nullable', Rule::in(AttendanceRecord::STATUSES)];
        }

        if ($type === 'finance') {
            $rules['category'] = ['nullable', Rule::in(self::INVOICE_CATEGORIES)];
            $rules['invoice_status'] = ['nullable', Rule::in(self::INVOICE_STATUSES)];
        }

        if ($type === 'results') {
            $rules['subject_id'] = ['nullable', 'integer', $exists('subjects')];
            $rules['exam_id'] = ['nullable', 'integer', $exists('exams')];
            $rules['published'] = ['nullable', Rule::in(self::PUBLISHED_FILTERS)];
        }

        if ($type === 'library') {
            $rules['library_title_id'] = ['nullable', 'integer', $exists('library_titles')];
            $rules['loan_status'] = ['nullable', Rule::in(array_keys(self::LOAN_STATUSES))];
        }

        if ($type === 'staff_attendance') {
            $rules['staff_id'] = ['nullable', 'integer', $exists('staff')];
            $rules['staff_attendance_status'] = ['nullable', Rule::in(array_keys(self::STAFF_ATTENDANCE_STATUSES))];
        }

        if ($type === 'staff_leave') {
            $rules['staff_id'] = ['nullable', 'integer', $exists('staff')];
            $rules['leave_type'] = ['nullable', Rule::in(array_keys(self::LEAVE_TYPES))];
            $rules['leave_status'] = ['nullable', Rule::in(array_keys(self::LEAVE_STATUSES))];
        }

        if (in_array($type, self::DATE_RANGE_TYPES, true)) {
            $rules['date_from'] = ['nullable', 'date_format:Y-m-d'];
            $rules['date_to'] = ['nullable', 'date_format:Y-m-d'];

            if (filled($input['date_from'] ?? null)) {
                $rules['date_to'][] = 'after_or_equal:'.$prefix.'date_from';
            }
        }

        return $rules;
    }

    /**
     * Keep only non-empty allowed filter values for the report type.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, int|string>
     */
    public function normalizeFilters(string $type, array $data): array
    {
        $filters = [];

        foreach (self::FILTER_KEYS[$type] ?? [] as $key) {
            $value = $data[$key] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            if (in_array($key, ['academic_year_id', 'grade_level_id', 'section_id', 'subject_id', 'exam_id', 'library_title_id', 'staff_id'], true)) {
                $filters[$key] = (int) $value;
            } else {
                $filters[$key] = trim((string) $value);
            }
        }

        return $filters;
    }

    /**
     * Filter select options for the builder form, limited to one school.
     *
     * @return array<string, mixed>
     */
    public function filterOptions(int $schoolId): array
    {
        return [
            'years' => AcademicYear::query()->where('school_id', $schoolId)->orderByDesc('start_date')->get(),
            'grades' => GradeLevel::query()->where('school_id', $schoolId)->orderBy('level')->get(),
            'sections' => Section::query()->where('school_id', $schoolId)->with('gradeLevel')->orderBy('name')->get(),
            'subjects' => Subject::query()->where('school_id', $schoolId)->orderBy('name')->get(),
            'exams' => Exam::query()->where('school_id', $schoolId)->with(['subject', 'section.gradeLevel'])->orderByDesc('exam_date')->orderByDesc('id')->get(),
            'libraryTitles' => LibraryTitle::query()->where('school_id', $schoolId)->orderBy('title')->get(),
            'staff' => Staff::query()->where('school_id', $schoolId)->orderBy('first_name')->orderBy('last_name')->get(),
        ];
    }

    /**
     * CSV column labels for the report type.
     *
     * @return list<string>
     */
    public function columns(string $type): array
    {
        return match ($type) {
            'students' => ['Student number', 'Full name', 'Gender', 'Grade', 'Section', 'Guardian', 'Guardian phone', 'Verified', 'Status'],
            'attendance' => ['Date', 'Grade', 'Section', 'Student number', 'Student', 'Status', 'Remarks'],
            'finance' => ['Invoice', 'Student number', 'Student', 'Category', 'Description', 'Amount', 'Paid', 'Balance', 'Status', 'Due date'],
            'results' => ['Student number', 'Student', 'Grade', 'Subject', 'Exam', 'Type', 'Marks', 'Maximum', 'Percent', 'Absent', 'Published'],
            'library' => ['Student number', 'Student', 'Title', 'Barcode', 'Borrowed', 'Due', 'Returned', 'Status', 'Fine', 'Renewals', 'Accrued fine days'],
            'staff_attendance' => ['Date', 'Employee number', 'Staff', 'Department', 'Position', 'Status', 'Remarks'],
            'staff_leave' => ['Employee number', 'Staff', 'Department', 'Leave type', 'Start date', 'End date', 'Days', 'Status', 'Reason', 'Approved by'],
            default => [],
        };
    }

    /**
     * Query the matching records for a saved report definition.
     *
     * @return Builder<Model>
     */
    public function query(ReportDefinition $definition): Builder
    {
        $filters = $definition->filters ?? [];
        $schoolId = (int) $definition->school_id;

        return match ($definition->type) {
            'students' => $this->studentsQuery($schoolId, $filters),
            'attendance' => $this->attendanceQuery($schoolId, $filters),
            'finance' => $this->financeQuery($schoolId, $filters),
            'results' => $this->resultsQuery($schoolId, $filters),
            'library' => $this->libraryQuery($schoolId, $filters),
            'staff_attendance' => $this->staffAttendanceQuery($schoolId, $filters),
            'staff_leave' => $this->staffLeaveQuery($schoolId, $filters),
            default => abort(404, 'Unsupported report type for saved report definition.'),
        };
    }

    /**
     * Dry-run preview: first rows plus the total count, never writing anything.
     *
     * @return array{columns: list<string>, rows: list<list<string|int|float>>, total: int}
     */
    public function preview(ReportDefinition $definition, int $limit = 25): array
    {
        $query = $this->query($definition);
        $total = (clone $query)->count();
        $columns = $this->columns($definition->type);
        $rows = $query->limit($limit)->get()
            ->map(fn (Model $record) => $this->formatRow($definition->type, $record))
            ->all();

        return ['columns' => $columns, 'rows' => $rows, 'total' => $total];
    }

    /**
     * Export all matching rows as CSV, XLSX, PDF or standalone HTML.
     */
    public function download(ReportDefinition $definition, string $format = 'csv'): Response|StreamedResponse
    {
        $format = strtolower(trim($format));

        if ($format === '') {
            $format = 'csv';
        }

        abort_unless(in_array($format, self::EXPORT_FORMATS, true), 404);

        $baseName = str($definition->name)->slug()->limit(60, '')->toString() ?: 'report';
        $baseName .= '-'.now()->format('Ymd-His');

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($definition) {
                $out = fopen('php://output', 'w');
                $this->writeCsv($definition, $out);
                fclose($out);
            }, $baseName.'.csv', ['Content-Type' => 'text/csv']);
        }

        if ($format === 'xlsx') {
            $contents = $this->xlsx->build(
                $this->columns($definition->type),
                $this->exportRows($definition),
                $definition->name,
            );
            $meta = $this->formatMeta('xlsx');

            return response($contents, 200, [
                'Content-Type' => $meta['content_type'],
                'Content-Disposition' => 'attachment; filename="'.$baseName.'.'.$meta['extension'].'"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        }

        $data = $this->documentData($definition);

        if ($format === 'pdf') {
            return Pdf::loadView('reports.custom.pdf.export', $data)
                ->setPaper('a4', 'landscape')
                ->download($baseName.'.pdf');
        }

        $html = view('reports.custom.pdf.export', $data)->render();
        $meta = $this->formatMeta('html');

        return response($html, 200, [
            'Content-Type' => $meta['content_type'],
            'Content-Disposition' => 'attachment; filename="'.$baseName.'.'.$meta['extension'].'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Yield formatted report rows for non-streaming exports.
     *
     * @return \Generator<int, list<string|int|float>>
     */
    protected function exportRows(ReportDefinition $definition): \Generator
    {
        foreach ($this->query($definition)->lazy(500) as $record) {
            yield $this->formatRow($definition->type, $record);
        }
    }

    /**
     * Build the shared data set for the PDF and standalone HTML report templates.
     *
     * @return array<string, mixed>
     */
    protected function documentData(ReportDefinition $definition): array
    {
        $rows = $this->query($definition)
            ->lazy(500)
            ->map(fn (Model $record): array => $this->formatRow($definition->type, $record))
            ->all();

        return [
            'definition' => $definition,
            'school' => School::query()->find((int) $definition->school_id),
            'columns' => $this->columns($definition->type),
            'rows' => $rows,
            'filters' => $this->describeFilters($definition),
            'rowCount' => count($rows),
            'generatedAt' => now(),
        ];
    }

    /**
     * Write the report as CSV to an open stream and return the row count.
     *
     * @param  resource  $out
     */
    public function writeCsv(ReportDefinition $definition, $out): int
    {
        fputcsv($out, $this->columns($definition->type));
        $count = 0;

        foreach ($this->query($definition)->lazy(500) as $record) {
            fputcsv($out, $this->formatRow($definition->type, $record));
            $count++;
        }

        return $count;
    }

    /**
     * Generate or replace the local snapshot in the definition's configured format.
     */
    public function generateSnapshot(ReportDefinition $definition): int
    {
        $format = $definition->snapshotFormat();
        $path = $this->snapshotPath($definition);
        $disk = Storage::disk('local');
        $disk->makeDirectory(dirname($path));
        $fullPath = $disk->path($path);

        if ($format === 'csv') {
            $out = fopen($fullPath, 'w');

            if ($out === false) {
                throw new \RuntimeException('Could not open the report snapshot file for writing.');
            }

            try {
                $count = $this->writeCsv($definition, $out);
            } catch (\Throwable $exception) {
                fclose($out);
                @unlink($fullPath);

                throw $exception;
            }

            fclose($out);
        } else {
            try {
                $count = $this->writeSnapshotDocument($definition, $format, $fullPath);
            } catch (\Throwable $exception) {
                @unlink($fullPath);

                throw $exception;
            }
        }

        $definition->forceFill([
            'last_run_at' => now(),
            'last_status' => 'generated',
            'last_row_count' => $count,
            'last_error' => null,
        ])->save();

        Audit::log('report.snapshot_generated', $definition, "Snapshot generated for report {$definition->name}", [], [
            'rows' => $count,
            'schedule' => $definition->schedule,
            'format' => $format,
        ], (int) $definition->school_id);

        return $count;
    }

    /**
     * Render a non-CSV snapshot to its final local path and return the row count.
     */
    protected function writeSnapshotDocument(ReportDefinition $definition, string $format, string $fullPath): int
    {
        if ($format === 'xlsx') {
            $count = 0;
            $rows = (function () use ($definition, &$count): \Generator {
                foreach ($this->exportRows($definition) as $row) {
                    $count++;
                    yield $row;
                }
            })();
            $contents = $this->xlsx->build($this->columns($definition->type), $rows, $definition->name);

            if (file_put_contents($fullPath, $contents) === false) {
                throw new \RuntimeException('Could not write the XLSX report snapshot file.');
            }

            return $count;
        }

        $data = $this->documentData($definition);
        $contents = $format === 'pdf'
            ? Pdf::loadView('reports.custom.pdf.export', $data)->setPaper('a4', 'landscape')->output()
            : view('reports.custom.pdf.export', $data)->render();

        if (file_put_contents($fullPath, $contents) === false) {
            throw new \RuntimeException('Could not write the '.strtoupper($format).' report snapshot file.');
        }

        return (int) $data['rowCount'];
    }

    /**
     * Record a failed snapshot attempt without leaving a partial status hidden.
     */
    public function markSnapshotFailed(ReportDefinition $definition, \Throwable $exception): void
    {
        Storage::disk('local')->delete($this->snapshotPath($definition));
        $message = trim($exception->getMessage()) ?: $exception::class;

        $definition->forceFill([
            'last_run_at' => now(),
            'last_status' => 'failed',
            'last_row_count' => 0,
            'last_error' => mb_substr($message, 0, 500),
            'last_delivery_at' => null,
            'last_delivery_status' => null,
            'last_delivery_error' => null,
        ])->save();

        Audit::log('report.snapshot_failed', $definition, "Snapshot generation failed for report {$definition->name}", [], [
            'error' => mb_substr($message, 0, 200),
        ], (int) $definition->school_id);
    }

    public function hasSnapshot(ReportDefinition $definition): bool
    {
        return $definition->last_status === 'generated'
            && $definition->last_run_at !== null
            && Storage::disk('local')->exists($this->snapshotPath($definition));
    }

    public function downloadSnapshot(ReportDefinition $definition): BinaryFileResponse
    {
        abort_unless($this->hasSnapshot($definition), 404);

        $meta = $this->formatMeta($definition->snapshotFormat());
        $name = (str($definition->name)->slug()->limit(60, '')->toString() ?: 'report')
            .'-snapshot-'.$definition->last_run_at->format('Ymd-His').'.'.$meta['extension'];

        return response()->download(
            Storage::disk('local')->path($this->snapshotPath($definition)),
            $name,
            ['Content-Type' => $meta['content_type']]
        );
    }

    public function clearSnapshot(ReportDefinition $definition): void
    {
        Storage::disk('local')->delete($this->snapshotPath($definition));
        $definition->forceFill([
            'last_run_at' => null,
            'last_status' => null,
            'last_row_count' => null,
            'last_error' => null,
            'last_delivery_at' => null,
            'last_delivery_status' => null,
            'last_delivery_error' => null,
        ])->save();
    }

    public function clearDeliveryState(ReportDefinition $definition): void
    {
        $definition->forceFill([
            'last_delivery_at' => null,
            'last_delivery_status' => null,
            'last_delivery_error' => null,
        ])->save();
    }

    public function snapshotPath(ReportDefinition $definition): string
    {
        return "reports/{$definition->school_id}/definition-{$definition->id}.{$definition->snapshotFormat()}";
    }

    /**
     * Human-readable description of a definition's stored filters.
     *
     * @return list<string>
     */
    public function describeFilters(ReportDefinition $definition): array
    {
        $filters = $definition->filters ?? [];
        $schoolId = (int) $definition->school_id;
        $lines = [];

        if (! empty($filters['academic_year_id'])) {
            $year = AcademicYear::query()->where('school_id', $schoolId)->find($filters['academic_year_id']);
            $lines[] = 'Academic year: '.($year?->name ?? '#'.$filters['academic_year_id']);
        }

        if (! empty($filters['grade_level_id'])) {
            $grade = GradeLevel::query()->where('school_id', $schoolId)->find($filters['grade_level_id']);
            $lines[] = 'Grade: '.($grade?->name ?? '#'.$filters['grade_level_id']);
        }

        if (! empty($filters['section_id'])) {
            $section = Section::query()->where('school_id', $schoolId)->with('gradeLevel')->find($filters['section_id']);
            $lines[] = 'Section: '.($section ? trim(($section->gradeLevel?->name ?? '').' '.$section->name) : '#'.$filters['section_id']);
        }

        if (! empty($filters['student_status'])) {
            $lines[] = 'Enrolment status: '.ucfirst((string) $filters['student_status']);
        } elseif ($definition->type === 'students') {
            $lines[] = 'Enrolment status: Active (default)';
        }

        if (! empty($filters['attendance_status'])) {
            $lines[] = 'Attendance status: '.ucfirst((string) $filters['attendance_status']);
        }

        if (! empty($filters['date_from'])) {
            $lines[] = 'From: '.$filters['date_from'];
        }

        if (! empty($filters['date_to'])) {
            $lines[] = 'To: '.$filters['date_to'];
        }

        if (! empty($filters['category'])) {
            $lines[] = 'Category: '.ucfirst(str_replace('_', ' ', (string) $filters['category']));
        }

        if (! empty($filters['invoice_status'])) {
            $lines[] = 'Invoice status: '.ucfirst((string) $filters['invoice_status']);
        }

        if (! empty($filters['subject_id'])) {
            $subject = Subject::query()->where('school_id', $schoolId)->find($filters['subject_id']);
            $lines[] = 'Subject: '.($subject?->name ?? '#'.$filters['subject_id']);
        }

        if (! empty($filters['exam_id'])) {
            $exam = Exam::query()->where('school_id', $schoolId)->find($filters['exam_id']);
            $lines[] = 'Exam: '.($exam?->title ?? '#'.$filters['exam_id']);
        }

        if (! empty($filters['published'])) {
            $lines[] = 'Publication: '.ucfirst((string) $filters['published']);
        }

        if (! empty($filters['library_title_id'])) {
            $title = LibraryTitle::query()->where('school_id', $schoolId)->find($filters['library_title_id']);
            $lines[] = 'Library title: '.($title?->title ?? '#'.$filters['library_title_id']);
        }

        if (! empty($filters['loan_status'])) {
            $lines[] = 'Loan status: '.(self::LOAN_STATUSES[$filters['loan_status']] ?? ucfirst((string) $filters['loan_status']));
        }

        if (! empty($filters['staff_id'])) {
            $staff = Staff::query()->where('school_id', $schoolId)->find($filters['staff_id']);
            $lines[] = 'Staff member: '.($staff?->fullName() ?? '#'.$filters['staff_id']);
        }

        if (! empty($filters['staff_attendance_status'])) {
            $lines[] = 'Staff attendance status: '.(self::STAFF_ATTENDANCE_STATUSES[$filters['staff_attendance_status']]
                ?? ucfirst(str_replace('_', ' ', (string) $filters['staff_attendance_status'])));
        }

        if (! empty($filters['leave_type'])) {
            $lines[] = 'Leave type: '.(self::LEAVE_TYPES[$filters['leave_type']] ?? ucfirst((string) $filters['leave_type']));
        }

        if (! empty($filters['leave_status'])) {
            $lines[] = 'Leave status: '.(self::LEAVE_STATUSES[$filters['leave_status']] ?? ucfirst((string) $filters['leave_status']));
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<StudentEnrollment>
     */
    protected function studentsQuery(int $schoolId, array $filters): Builder
    {
        $status = (string) ($filters['student_status'] ?? 'active');

        return StudentEnrollment::query()
            ->where('student_enrollments.school_id', $schoolId)
            ->whereHas('student', fn (Builder $student) => $student->where('students.school_id', $schoolId))
            ->when($filters['academic_year_id'] ?? null, fn (Builder $q, $value) => $q->where('academic_year_id', (int) $value))
            ->when($filters['grade_level_id'] ?? null, fn (Builder $q, $value) => $q->where('grade_level_id', (int) $value))
            ->when($filters['section_id'] ?? null, fn (Builder $q, $value) => $q->where('section_id', (int) $value))
            ->when($status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->with(['student.guardians', 'gradeLevel', 'section'])
            ->orderBy('id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<AttendanceRecord>
     */
    protected function attendanceQuery(int $schoolId, array $filters): Builder
    {
        return AttendanceRecord::query()
            ->where('attendance_records.school_id', $schoolId)
            ->whereHas('session', function (Builder $session) use ($schoolId, $filters) {
                $session->where('attendance_sessions.school_id', $schoolId)
                    ->when($filters['academic_year_id'] ?? null, fn (Builder $q, $value) => $q->where('academic_year_id', (int) $value))
                    ->when($filters['grade_level_id'] ?? null, fn (Builder $q, $value) => $q->where('grade_level_id', (int) $value))
                    ->when($filters['section_id'] ?? null, fn (Builder $q, $value) => $q->where('section_id', (int) $value))
                    ->when($filters['date_from'] ?? null, fn (Builder $q, $value) => $q->whereDate('date', '>=', (string) $value))
                    ->when($filters['date_to'] ?? null, fn (Builder $q, $value) => $q->whereDate('date', '<=', (string) $value));
            })
            ->when($filters['attendance_status'] ?? null, fn (Builder $q, $value) => $q->where('status', (string) $value))
            ->with(['student', 'session.section.gradeLevel'])
            ->orderByDesc('id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Invoice>
     */
    protected function financeQuery(int $schoolId, array $filters): Builder
    {
        return Invoice::query()
            ->where('invoices.school_id', $schoolId)
            ->when($filters['academic_year_id'] ?? null, fn (Builder $q, $value) => $q->where('academic_year_id', (int) $value))
            ->when($filters['category'] ?? null, fn (Builder $q, $value) => $q->where('category', (string) $value))
            ->when($filters['invoice_status'] ?? null, fn (Builder $q, $value) => $q->where('status', (string) $value))
            ->with('student')
            ->orderBy('invoice_number');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<ExamMark>
     */
    protected function resultsQuery(int $schoolId, array $filters): Builder
    {
        $published = (string) ($filters['published'] ?? 'all');

        return ExamMark::query()
            ->where('exam_marks.school_id', $schoolId)
            ->whereHas('exam', function (Builder $exam) use ($schoolId, $filters, $published) {
                $exam->where('exams.school_id', $schoolId)
                    ->when($filters['academic_year_id'] ?? null, fn (Builder $q, $value) => $q->where('academic_year_id', (int) $value))
                    ->when($filters['grade_level_id'] ?? null, fn (Builder $q, $value) => $q->where('grade_level_id', (int) $value))
                    ->when($filters['section_id'] ?? null, fn (Builder $q, $value) => $q->where('section_id', (int) $value))
                    ->when($filters['subject_id'] ?? null, fn (Builder $q, $value) => $q->where('subject_id', (int) $value))
                    ->when($filters['exam_id'] ?? null, fn (Builder $q, $value) => $q->where('id', (int) $value));

                if ($published === 'published') {
                    $exam->whereNotNull('published_at');
                } elseif ($published === 'unpublished') {
                    $exam->whereNull('published_at');
                }
            })
            ->with(['student', 'exam.subject', 'exam.section.gradeLevel'])
            ->orderByDesc('id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<LibraryLoan>
     */
    protected function libraryQuery(int $schoolId, array $filters): Builder
    {
        return LibraryLoan::query()
            ->where('library_loans.school_id', $schoolId)
            ->whereHas('student', fn (Builder $student) => $student->where('students.school_id', $schoolId))
            ->whereHas('copy', fn (Builder $copy) => $copy->where('library_copies.school_id', $schoolId))
            ->when($filters['loan_status'] ?? null, fn (Builder $q, $value) => $q->where('status', (string) $value))
            ->when($filters['library_title_id'] ?? null, fn (Builder $q, $value) => $q->whereHas(
                'copy',
                fn (Builder $copy) => $copy->where('library_title_id', (int) $value)
            ))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $value) => $q->whereDate('borrowed_at', '>=', (string) $value))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $value) => $q->whereDate('borrowed_at', '<=', (string) $value))
            ->with(['student', 'copy.title'])
            ->orderByDesc('borrowed_at')
            ->orderByDesc('id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<StaffAttendance>
     */
    protected function staffAttendanceQuery(int $schoolId, array $filters): Builder
    {
        return StaffAttendance::query()
            ->where('staff_attendance.school_id', $schoolId)
            ->whereHas('staff', fn (Builder $staff) => $staff->where('staff.school_id', $schoolId))
            ->when($filters['staff_id'] ?? null, fn (Builder $q, $value) => $q->where('staff_id', (int) $value))
            ->when($filters['staff_attendance_status'] ?? null, fn (Builder $q, $value) => $q->where('status', (string) $value))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $value) => $q->whereDate('date', '>=', (string) $value))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $value) => $q->whereDate('date', '<=', (string) $value))
            ->with('staff')
            ->orderByDesc('date')
            ->orderByDesc('id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<LeaveRecord>
     */
    protected function staffLeaveQuery(int $schoolId, array $filters): Builder
    {
        return LeaveRecord::query()
            ->where('leave_records.school_id', $schoolId)
            ->whereHas('staff', fn (Builder $staff) => $staff->where('staff.school_id', $schoolId))
            ->when($filters['staff_id'] ?? null, fn (Builder $q, $value) => $q->where('staff_id', (int) $value))
            ->when($filters['leave_type'] ?? null, fn (Builder $q, $value) => $q->where('type', (string) $value))
            ->when($filters['leave_status'] ?? null, fn (Builder $q, $value) => $q->where('status', (string) $value))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $value) => $q->whereDate('end_date', '>=', (string) $value))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $value) => $q->whereDate('start_date', '<=', (string) $value))
            ->with(['staff', 'approver'])
            ->orderByDesc('start_date')
            ->orderByDesc('id');
    }

    /**
     * Format one model as a CSV/preview row.
     *
     * @return list<string|int|float>
     */
    protected function formatRow(string $type, Model $record): array
    {
        return match ($type) {
            'students' => $this->studentRow($record),
            'attendance' => $this->attendanceRow($record),
            'finance' => $this->financeRow($record),
            'results' => $this->resultRow($record),
            'library' => $this->libraryRow($record),
            'staff_attendance' => $this->staffAttendanceRow($record),
            'staff_leave' => $this->staffLeaveRow($record),
            default => [],
        };
    }

    /**
     * @return list<string|int|float>
     */
    protected function studentRow(StudentEnrollment $enrollment): array
    {
        $student = $enrollment->student;
        $guardian = $student?->primaryGuardian();

        return [
            (string) ($student?->student_number ?? ''),
            (string) ($student?->fullName() ?? ''),
            (string) ($student?->gender ?? ''),
            (string) ($enrollment->gradeLevel?->name ?? ''),
            (string) ($enrollment->section?->name ?? ''),
            (string) ($guardian?->full_name ?? ''),
            (string) ($guardian?->phone ?? ''),
            $guardian?->isVerified() ? 'yes' : 'no',
            (string) $enrollment->status,
        ];
    }

    /**
     * @return list<string|int|float>
     */
    protected function attendanceRow(AttendanceRecord $record): array
    {
        return [
            (string) ($record->session?->date?->format('Y-m-d') ?? ''),
            (string) ($record->session?->section?->gradeLevel?->name ?? ''),
            (string) ($record->session?->section?->name ?? ''),
            (string) ($record->student?->student_number ?? ''),
            (string) ($record->student?->fullName() ?? ''),
            (string) $record->status,
            (string) ($record->remarks ?? ''),
        ];
    }

    /**
     * @return list<string|int|float>
     */
    protected function financeRow(Invoice $invoice): array
    {
        return [
            (string) $invoice->invoice_number,
            (string) ($invoice->student?->student_number ?? ''),
            (string) ($invoice->student?->fullName() ?? ''),
            (string) $invoice->category,
            (string) $invoice->description,
            (float) $invoice->amount,
            (float) $invoice->amount_paid,
            (float) $invoice->balance,
            (string) $invoice->status,
            (string) ($invoice->due_date?->format('Y-m-d') ?? ''),
        ];
    }

    /**
     * @return list<string|int|float>
     */
    protected function resultRow(ExamMark $mark): array
    {
        $exam = $mark->exam;

        return [
            (string) ($mark->student?->student_number ?? ''),
            (string) ($mark->student?->fullName() ?? ''),
            (string) ($exam?->section?->gradeLevel?->name ?? ''),
            (string) ($exam?->subject?->name ?? ''),
            (string) ($exam?->title ?? ''),
            (string) ($exam?->type ?? ''),
            $mark->is_absent ? '' : (float) $mark->marks_obtained,
            $exam ? (float) $exam->max_marks : '',
            ! $mark->is_absent && $exam && (float) $exam->max_marks > 0
                ? round((float) $mark->marks_obtained / (float) $exam->max_marks * 100, 1)
                : '',
            $mark->is_absent ? 'yes' : 'no',
            (string) ($exam?->published_at?->format('Y-m-d H:i') ?? ''),
        ];
    }

    /**
     * @return list<string|int|float>
     */
    protected function libraryRow(LibraryLoan $loan): array
    {
        return [
            (string) ($loan->student?->student_number ?? ''),
            (string) ($loan->student?->fullName() ?? ''),
            (string) ($loan->copy?->title?->title ?? ''),
            (string) ($loan->copy?->barcode ?? ''),
            (string) ($loan->borrowed_at?->format('Y-m-d') ?? ''),
            (string) ($loan->due_date?->format('Y-m-d') ?? ''),
            (string) ($loan->returned_at?->format('Y-m-d') ?? ''),
            (string) $loan->status,
            (float) $loan->fine_amount,
            (int) $loan->renewal_count,
            (int) $loan->accrued_fine_days,
        ];
    }

    /**
     * @return list<string|int|float>
     */
    protected function staffAttendanceRow(StaffAttendance $record): array
    {
        $staff = $record->staff;

        return [
            (string) ($record->date?->format('Y-m-d') ?? ''),
            (string) ($staff?->employee_no ?? ''),
            (string) ($staff?->fullName() ?? ''),
            (string) ($staff?->department ?? ''),
            (string) ($staff?->position ?? ''),
            (string) $record->status,
            (string) ($record->remarks ?? ''),
        ];
    }

    /**
     * @return list<string|int|float>
     */
    protected function staffLeaveRow(LeaveRecord $leave): array
    {
        $staff = $leave->staff;

        return [
            (string) ($staff?->employee_no ?? ''),
            (string) ($staff?->fullName() ?? ''),
            (string) ($staff?->department ?? ''),
            (string) $leave->type,
            (string) ($leave->start_date?->format('Y-m-d') ?? ''),
            (string) ($leave->end_date?->format('Y-m-d') ?? ''),
            (int) $leave->days(),
            (string) $leave->status,
            (string) ($leave->reason ?? ''),
            (string) ($leave->approver?->name ?? ''),
        ];
    }
}
