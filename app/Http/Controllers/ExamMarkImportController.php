<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Services\ExamMarkImportService;
use App\Services\UploadService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExamMarkImportController extends Controller
{
    public function create(Request $request, Exam $exam, ExamMarkImportService $service): View|RedirectResponse
    {
        $this->ensureTenant($exam);

        if ($blocked = $this->blockedResponse($exam)) {
            return $blocked;
        }

        $schoolId = $this->schoolId();
        $token = trim((string) $request->query('token', ''));
        $state = null;
        $sampleRows = [];

        if ($token !== '') {
            $state = $service->loadState($token, $schoolId, (int) auth()->id(), $exam->id);
            $sampleRows = $service->sampleRows(
                $service->contentsForState($state),
                count($state['headers']),
                3
            );
        }

        return view('exams.marks-import', [
            'exam' => $exam->load(['subject', 'gradeLevel', 'section', 'academicYear']),
            'token' => $token !== '' ? $token : null,
            'stage' => $state['stage'] ?? 'upload',
            'headers' => $state['headers'] ?? [],
            'mapping' => $state['mapping'] ?? [],
            'sampleRows' => $sampleRows,
            'preview' => $state['preview'] ?? null,
            'fields' => ExamMarkImportService::FIELDS,
            'requiredFields' => ExamMarkImportService::REQUIRED_FIELDS,
        ]);
    }

    public function analyze(Request $request, Exam $exam, ExamMarkImportService $service, UploadService $uploads): RedirectResponse
    {
        $this->ensureTenant($exam);

        if ($blocked = $this->blockedResponse($exam)) {
            return $blocked;
        }

        $data = $request->validate([
            'file' => $uploads->rules('student_csv', true),
        ]);

        $file = $request->file('file');

        try {
            $state = $service->createUpload(
                (string) $file->get(),
                $file->getClientOriginalName(),
                $this->schoolId(),
                (int) auth()->id(),
                $exam->id
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('exams.marks.import.form', ['exam' => $exam, 'token' => $state['token']])
            ->with('success', 'CSV uploaded. Map each column to a mark field, then preview the import.');
    }

    public function preview(Request $request, Exam $exam, ExamMarkImportService $service): RedirectResponse
    {
        $this->ensureTenant($exam);

        if ($blocked = $this->blockedResponse($exam)) {
            return $blocked;
        }

        $validated = $request->validate([
            'token' => ['required', 'string', 'max:80'],
            'mapping' => ['nullable', 'array'],
        ]);

        $schoolId = $this->schoolId();
        $state = $service->loadState($validated['token'], $schoolId, (int) auth()->id(), $exam->id);

        $mapping = $service->normalizeMapping((array) $request->input('mapping', []), count($state['headers']));
        $errors = $service->mappingErrors($mapping);

        if ($errors !== []) {
            return redirect()->route('exams.marks.import.form', ['exam' => $exam, 'token' => $state['token']])
                ->withInput()
                ->withErrors(['mapping' => $errors]);
        }

        $result = $service->dryRun(
            $service->contentsForState($state),
            $mapping,
            $exam,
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

        return redirect()->route('exams.marks.import.form', ['exam' => $exam, 'token' => $state['token']])
            ->with('success', 'Preview ready. Review the validation results before importing marks.');
    }

    public function confirm(Request $request, Exam $exam, ExamMarkImportService $service): RedirectResponse
    {
        $this->ensureTenant($exam);

        if ($blocked = $this->blockedResponse($exam)) {
            return $blocked;
        }

        $validated = $request->validate([
            'token' => ['required', 'string', 'max:80'],
        ]);

        $schoolId = $this->schoolId();
        $state = $service->loadState($validated['token'], $schoolId, (int) auth()->id(), $exam->id);

        if (($state['stage'] ?? '') !== 'preview' || empty($state['mapping'])) {
            return redirect()->route('exams.marks.import.form', ['exam' => $exam, 'token' => $state['token']])
                ->with('error', 'Preview the CSV import before confirming.');
        }

        $mapping = $service->normalizeMapping((array) $state['mapping'], count($state['headers']));
        if ($service->mappingErrors($mapping) !== []) {
            return redirect()->route('exams.marks.import.form', ['exam' => $exam, 'token' => $state['token']])
                ->with('error', 'The saved column mapping is incomplete. Upload the CSV again.');
        }

        $result = $service->import(
            $service->contentsForState($state),
            $mapping,
            $exam
        );

        $service->deleteState($state['token'], $schoolId);

        Audit::log('exam.marks_imported', $exam, "Imported {$result['imported']} mark(s) from CSV for {$exam->title}", [], [
            'imported' => $result['imported'],
            'failed' => count($result['errors']),
            'exam_id' => $exam->id,
            'original_name' => $state['original_name'] ?? null,
        ]);

        $message = "{$result['imported']} mark(s) imported.";
        if ($result['errors'] !== []) {
            $message .= ' '.count($result['errors']).' row(s) failed. First issue: '.$result['errors'][0];
        }

        return redirect()->route('exams.show', $exam)->with($result['errors'] === [] ? 'success' : 'warning', $message);
    }

    public function errors(Exam $exam, string $token, ExamMarkImportService $service): StreamedResponse
    {
        $this->ensureTenant($exam);

        if ($this->blockedResponse($exam) !== null) {
            abort(403, 'Marks cannot be changed after results are published or locked.');
        }

        $schoolId = $this->schoolId();
        $state = $service->loadState($token, $schoolId, (int) auth()->id(), $exam->id);
        $mapping = $service->normalizeMapping((array) ($state['mapping'] ?? []), count($state['headers']));
        abort_if($service->mappingErrors($mapping) !== [], 404);

        $result = $service->dryRun(
            $service->contentsForState($state),
            $mapping,
            $exam
        );

        return response()->streamDownload(function () use ($result) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Row', 'Errors', 'Student number', 'Roll number', 'Student', 'Marks obtained', 'Absent', 'Remarks']);

            foreach ($result['errors'] as $row) {
                fputcsv($out, [
                    $row['row'],
                    implode(' | ', $row['messages']),
                    $row['student_number'],
                    $row['roll_number'],
                    $row['student_name'],
                    $row['marks_obtained'],
                    $row['absent'],
                    $row['remarks'],
                ]);
            }

            fclose($out);
        }, 'exam-'.$exam->id.'-mark-import-errors-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function template(Request $request, Exam $exam): StreamedResponse
    {
        $this->ensureTenant($exam);
        $this->schoolId();

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['student_number', 'roll_number', 'marks_obtained', 'absent', 'remarks']);
            fputcsv($out, ['SCH-2026-0001', '01', '85.5', 'no', 'Good work']);
            fputcsv($out, ['SCH-2026-0002', '02', '', 'yes', 'Medical leave']);
            fclose($out);
        }, 'exam-marks-import-template.csv', ['Content-Type' => 'text/csv']);
    }

    private function blockedResponse(Exam $exam): ?RedirectResponse
    {
        if ($exam->isLocked() || $exam->published_at !== null) {
            return redirect()->route('exams.show', $exam)
                ->with('error', 'Marks cannot be changed after results are published or locked.');
        }

        return null;
    }
}
