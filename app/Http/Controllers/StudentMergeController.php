<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\StudentMerge;
use App\Services\StudentMergeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentMergeController extends Controller
{
    public function index(Request $request, StudentMergeService $service): View
    {
        $schoolId = $this->schoolId();
        $focusStudent = null;
        $focusId = $request->integer('student_id') ?: null;

        if ($focusId !== null) {
            $focusStudent = Student::query()->where('school_id', $schoolId)->find($focusId);
            abort_if($focusStudent === null, 404);
        }

        $pairs = $service->candidatePairs($schoolId, $focusId);

        foreach ($pairs as $index => $pair) {
            $pairs[$index]['signals'] = $service->sharedSignals($pair['students'][0], $pair['students'][1]);
        }

        return view('students.duplicates', [
            'pairs' => $pairs,
            'focusStudent' => $focusStudent,
            'recentMerges' => StudentMerge::query()
                ->where('school_id', $schoolId)
                ->with(['sourceStudent', 'targetStudent', 'mergedBy'])
                ->orderByDesc('merged_at')
                ->orderByDesc('id')
                ->limit(10)
                ->get(),
        ]);
    }

    public function preview(Request $request, StudentMergeService $service): View
    {
        $schoolId = $this->schoolId();
        $data = $request->validate([
            'source_student_id' => ['required', 'integer'],
            'target_student_id' => ['required', 'integer', 'different:source_student_id'],
        ]);

        $source = Student::query()->where('school_id', $schoolId)->find($data['source_student_id']);
        $target = Student::query()->where('school_id', $schoolId)->find($data['target_student_id']);
        abort_if($source === null || $target === null, 404);

        $summary = $service->preview($source, $target, $schoolId);

        return view('students.merge-preview', [
            'source' => $source,
            'target' => $target,
            'summary' => $summary,
        ]);
    }

    public function merge(Request $request, StudentMergeService $service): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $data = $request->validate([
            'source_student_id' => ['required', 'integer'],
            'target_student_id' => ['required', 'integer', 'different:source_student_id'],
            'reason' => ['nullable', 'string', 'max:500'],
            'confirm_merge' => ['accepted'],
        ], [
            'confirm_merge.accepted' => 'Confirm that you have verified both records belong to the same student before merging.',
        ]);

        $source = Student::query()->where('school_id', $schoolId)->find($data['source_student_id']);
        $target = Student::query()->where('school_id', $schoolId)->find($data['target_student_id']);
        abort_if($source === null || $target === null, 404);

        try {
            $merge = $service->merge($source, $target, $schoolId, $data['reason'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['merge' => $e->getMessage()]);
        }

        $moved = array_sum(array_map(fn (array $row): int => (int) $row['moved'], $merge->record_counts ?? []));
        $conflicts = array_sum(array_map(fn (array $row): int => (int) $row['preserved_conflicts'], $merge->record_counts ?? []));
        $conflicts += isset($merge->conflicts['portal_account']) ? 1 : 0;

        $message = "Duplicate record {$source->student_number} merged into {$target->student_number}. {$moved} related record(s) transferred.";
        if ($conflicts > 0) {
            $message .= " {$conflicts} conflicting record(s) were preserved on the archived duplicate.";
        }

        return redirect()->route('students.show', $target)->with('success', $message);
    }
}
