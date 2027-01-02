<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Services\StudentImportService;
use App\Services\UploadService;
use App\Services\XlsxWriterService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentImportController extends Controller
{
    /**
     * @var list<string>
     */
    private const TEMPLATE_HEADERS = [
        'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'grade', 'section',
        'admission_category', 'roll_number', 'guardian_name', 'guardian_phone',
        'guardian_relationship', 'registration_number',
    ];

    /**
     * @var list<string>
     */
    private const TEMPLATE_EXAMPLE = [
        'Abebe', 'Kebede', 'Tesfaye', 'male', '2011-04-12', '9', 'A', 'regular', '001',
        'Almaz Tesfaye', '+251911000000', 'mother', 'REG-0001',
    ];

    public function create(Request $request, StudentImportService $service): View
    {
        $schoolId = $this->schoolId();
        $years = AcademicYear::query()
            ->where('school_id', $schoolId)
            ->orderByDesc('is_current')
            ->orderByDesc('start_date')
            ->get();

        $token = trim((string) $request->query('token', ''));
        $state = null;
        $academicYear = null;
        $sampleRows = [];

        if ($token !== '') {
            $state = $service->loadState($token, $schoolId, (int) auth()->id());
            $academicYear = AcademicYear::query()->where('school_id', $schoolId)->find($state['academic_year_id']);
            abort_if($academicYear === null, 404);
            $sampleRows = $service->sampleRows(
                $service->contentsForState($state),
                count($state['headers']),
                3
            );
        }

        return view('students.import', [
            'years' => $years,
            'token' => $token !== '' ? $token : null,
            'stage' => $state['stage'] ?? 'upload',
            'academicYear' => $academicYear,
            'headers' => $state['headers'] ?? [],
            'mapping' => $state['mapping'] ?? [],
            'sampleRows' => $sampleRows,
            'preview' => $state['preview'] ?? null,
            'fields' => StudentImportService::FIELDS,
            'requiredFields' => StudentImportService::REQUIRED_FIELDS,
            'sourceFormat' => $state['source_format'] ?? null,
        ]);
    }

    public function analyze(Request $request, StudentImportService $service, UploadService $uploads): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'file' => $uploads->rules('student_csv', true),
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
        ]);

        $file = $request->file('file');

        try {
            $state = $service->createUpload(
                (string) $file->get(),
                $file->getClientOriginalName(),
                $schoolId,
                (int) auth()->id(),
                (int) $data['academic_year_id']
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }

        $formatLabel = ($state['source_format'] ?? 'csv') === 'xlsx' ? 'Excel' : 'CSV';

        return redirect()->route('students.import.form', ['token' => $state['token']])
            ->with('success', "{$formatLabel} uploaded. Map each column to a student field, then preview the import.");
    }

    public function preview(Request $request, StudentImportService $service): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:80'],
            'mapping' => ['nullable', 'array'],
        ]);

        $schoolId = $this->schoolId();
        $state = $service->loadState($validated['token'], $schoolId, (int) auth()->id());
        abort_if(AcademicYear::query()->where('school_id', $schoolId)->find($state['academic_year_id']) === null, 404);

        $mapping = $service->normalizeMapping((array) $request->input('mapping', []), count($state['headers']));
        $errors = $service->mappingErrors($mapping);

        if ($errors !== []) {
            return redirect()->route('students.import.form', ['token' => $state['token']])
                ->withInput()
                ->withErrors(['mapping' => $errors]);
        }

        $result = $service->dryRun(
            $service->contentsForState($state),
            $mapping,
            $schoolId,
            (int) $state['academic_year_id'],
            25
        );

        $state['mapping'] = $mapping;
        $state['stage'] = 'preview';
        $state['preview'] = [
            'total' => $result['total'],
            'valid' => $result['valid'],
            'invalid' => $result['invalid'],
            'sample' => $result['rows'],
            'previewed_at' => now()->toIso8601String(),
        ];
        $service->saveState($state['token'], $state);

        return redirect()->route('students.import.form', ['token' => $state['token']])
            ->with('success', 'Preview ready. Review the validation results before importing.');
    }

    public function confirm(Request $request, StudentImportService $service): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:80'],
        ]);

        $schoolId = $this->schoolId();
        $state = $service->loadState($validated['token'], $schoolId, (int) auth()->id());
        abort_if(AcademicYear::query()->where('school_id', $schoolId)->find($state['academic_year_id']) === null, 404);

        if (($state['stage'] ?? '') !== 'preview' || empty($state['mapping'])) {
            return redirect()->route('students.import.form', ['token' => $state['token']])
                ->with('error', 'Preview the import before confirming.');
        }

        $mapping = $service->normalizeMapping((array) $state['mapping'], count($state['headers']));
        if ($service->mappingErrors($mapping) !== []) {
            return redirect()->route('students.import.form', ['token' => $state['token']])
                ->with('error', 'The saved column mapping is incomplete. Upload the file again.');
        }

        $result = $service->import(
            $service->contentsForState($state),
            $mapping,
            $schoolId,
            (int) $state['academic_year_id']
        );

        $service->deleteState($state['token'], $schoolId);

        $format = ($state['source_format'] ?? 'csv') === 'xlsx' ? 'Excel' : 'CSV';

        Audit::log('student.imported', null, "Imported {$result['imported']} student(s) from {$format}", [], [
            'imported' => $result['imported'],
            'failed' => count($result['errors']),
            'academic_year_id' => (int) $state['academic_year_id'],
            'original_name' => $state['original_name'] ?? null,
            'source_format' => $state['source_format'] ?? 'csv',
        ], $schoolId);

        $message = "{$result['imported']} student(s) imported.";
        if ($result['errors'] !== []) {
            $message .= ' '.count($result['errors']).' row(s) failed. First issue: '.$result['errors'][0];
        }

        return redirect()->route('students.index')->with($result['errors'] === [] ? 'success' : 'warning', $message);
    }

    public function errors(string $token, StudentImportService $service): StreamedResponse
    {
        $schoolId = $this->schoolId();
        $state = $service->loadState($token, $schoolId, (int) auth()->id());
        abort_if(AcademicYear::query()->where('school_id', $schoolId)->find($state['academic_year_id']) === null, 404);

        $mapping = $service->normalizeMapping((array) ($state['mapping'] ?? []), count($state['headers']));
        abort_if($service->mappingErrors($mapping) !== [], 404);

        $result = $service->dryRun(
            $service->contentsForState($state),
            $mapping,
            $schoolId,
            (int) $state['academic_year_id']
        );

        return response()->streamDownload(function () use ($result) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Row', 'Errors', 'First name', 'Middle name', 'Last name', 'Gender', 'Date of birth', 'Grade', 'Section', 'Guardian', 'Guardian phone']);

            foreach ($result['errors'] as $row) {
                fputcsv($out, [
                    $row['row'],
                    implode(' | ', $row['messages']),
                    $row['first_name'],
                    $row['middle_name'],
                    $row['last_name'],
                    $row['gender'],
                    $row['date_of_birth'],
                    $row['grade'],
                    $row['section'],
                    $row['guardian_name'],
                    $row['guardian_phone'],
                ]);
            }

            fclose($out);
        }, 'student-import-errors-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function template(Request $request, XlsxWriterService $xlsx): Response
    {
        $this->schoolId();

        if (strtolower(trim((string) $request->query('format', 'csv'))) === 'xlsx') {
            $contents = $xlsx->build(self::TEMPLATE_HEADERS, [self::TEMPLATE_EXAMPLE], 'Students');

            return response($contents, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="students-import-template.xlsx"',
            ]);
        }

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::TEMPLATE_HEADERS);
            fputcsv($out, self::TEMPLATE_EXAMPLE);
            fclose($out);
        }, 'students-import-template.csv', ['Content-Type' => 'text/csv']);
    }
}
