<?php

namespace App\Http\Controllers;

use App\Services\GuardianImportService;
use App\Services\UploadService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GuardianImportController extends Controller
{
    public function create(Request $request, GuardianImportService $service): View
    {
        $schoolId = $this->schoolId();
        $token = trim((string) $request->query('token', ''));
        $state = null;
        $sampleRows = [];

        if ($token !== '') {
            $state = $service->loadState($token, $schoolId, (int) auth()->id());
            $sampleRows = $service->sampleRows(
                $service->contentsForState($state),
                count($state['headers']),
                3
            );
        }

        return view('students.guardians-import', [
            'token' => $token !== '' ? $token : null,
            'stage' => $state['stage'] ?? 'upload',
            'headers' => $state['headers'] ?? [],
            'mapping' => $state['mapping'] ?? [],
            'sampleRows' => $sampleRows,
            'preview' => $state['preview'] ?? null,
            'fields' => GuardianImportService::FIELDS,
            'requiredFields' => GuardianImportService::REQUIRED_FIELDS,
        ]);
    }

    public function analyze(Request $request, GuardianImportService $service, UploadService $uploads): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $request->validate([
            'file' => $uploads->rules('student_csv', true),
        ]);

        $file = $request->file('file');

        try {
            $state = $service->createUpload(
                (string) $file->get(),
                $file->getClientOriginalName(),
                $schoolId,
                (int) auth()->id()
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('students.guardians.import.form', ['token' => $state['token']])
            ->with('success', 'CSV uploaded. Map each column to a guardian field, then preview the import.');
    }

    public function preview(Request $request, GuardianImportService $service): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:80'],
            'mapping' => ['nullable', 'array'],
        ]);

        $schoolId = $this->schoolId();
        $state = $service->loadState($validated['token'], $schoolId, (int) auth()->id());

        $mapping = $service->normalizeMapping((array) $request->input('mapping', []), count($state['headers']));
        $errors = $service->mappingErrors($mapping);

        if ($errors !== []) {
            return redirect()->route('students.guardians.import.form', ['token' => $state['token']])
                ->withInput()
                ->withErrors(['mapping' => $errors]);
        }

        $result = $service->dryRun(
            $service->contentsForState($state),
            $mapping,
            $schoolId,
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

        return redirect()->route('students.guardians.import.form', ['token' => $state['token']])
            ->with('success', 'Preview ready. Review the validation results before importing guardians.');
    }

    public function confirm(Request $request, GuardianImportService $service): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:80'],
        ]);

        $schoolId = $this->schoolId();
        $state = $service->loadState($validated['token'], $schoolId, (int) auth()->id());

        if (($state['stage'] ?? '') !== 'preview' || empty($state['mapping'])) {
            return redirect()->route('students.guardians.import.form', ['token' => $state['token']])
                ->with('error', 'Preview the CSV import before confirming.');
        }

        $mapping = $service->normalizeMapping((array) $state['mapping'], count($state['headers']));
        if ($service->mappingErrors($mapping) !== []) {
            return redirect()->route('students.guardians.import.form', ['token' => $state['token']])
                ->with('error', 'The saved column mapping is incomplete. Upload the CSV again.');
        }

        $result = $service->import(
            $service->contentsForState($state),
            $mapping,
            $schoolId
        );

        $service->deleteState($state['token'], $schoolId);

        Audit::log('guardian.imported', null, "Imported {$result['imported']} guardian link(s) from CSV", [], [
            'imported' => $result['imported'],
            'failed' => count($result['errors']),
            'original_name' => $state['original_name'] ?? null,
        ], $schoolId);

        $message = "{$result['imported']} guardian link(s) imported.";
        if ($result['errors'] !== []) {
            $message .= ' '.count($result['errors']).' row(s) failed. First issue: '.$result['errors'][0];
        }

        return redirect()->route('students.index')->with($result['errors'] === [] ? 'success' : 'warning', $message);
    }

    public function errors(string $token, GuardianImportService $service): StreamedResponse
    {
        $schoolId = $this->schoolId();
        $state = $service->loadState($token, $schoolId, (int) auth()->id());

        $mapping = $service->normalizeMapping((array) ($state['mapping'] ?? []), count($state['headers']));
        abort_if($service->mappingErrors($mapping) !== [], 404);

        $result = $service->dryRun(
            $service->contentsForState($state),
            $mapping,
            $schoolId
        );

        return response()->streamDownload(function () use ($result) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Row', 'Errors', 'Student number', 'Student', 'Guardian', 'Phone', 'Relationship', 'Alternate phone', 'Email', 'Address', 'Language', 'Preferred channel', 'Primary', 'Emergency']);

            foreach ($result['errors'] as $row) {
                fputcsv($out, [
                    $row['row'],
                    implode(' | ', $row['messages']),
                    $row['student_number'],
                    $row['student_name'],
                    $row['full_name'],
                    $row['phone'],
                    $row['relationship'],
                    $row['alt_phone'],
                    $row['email'],
                    $row['address'],
                    $row['language'],
                    $row['preferred_channel'],
                    $row['is_primary'],
                    $row['is_emergency'],
                ]);
            }

            fclose($out);
        }, 'guardian-import-errors-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function template(): StreamedResponse
    {
        $this->schoolId();

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['student_number', 'full_name', 'phone', 'relationship', 'alt_phone', 'email', 'address', 'language', 'preferred_channel', 'is_primary', 'is_emergency']);
            fputcsv($out, ['SCH-2026-0001', 'Almaz Tesfaye', '+251911000000', 'mother', '+251922000000', 'almaz@example.com', 'Addis Ababa', 'am', 'sms', 'yes', 'no']);
            fclose($out);
        }, 'guardians-import-template.csv', ['Content-Type' => 'text/csv']);
    }
}
