<?php

namespace App\Http\Controllers;

use App\Models\Classroom;
use App\Models\Exam;
use App\Models\ExamInvigilation;
use App\Models\Teacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExamInvigilationController extends Controller
{
    public function index(Request $request, Exam $exam): View
    {
        $this->ensureTenant($exam);

        $exam->load(['subject', 'gradeLevel', 'section.gradeLevel', 'academicYear', 'academicTerm']);

        $invigilations = ExamInvigilation::query()
            ->where('exam_id', $exam->id)
            ->with(['teacher', 'classroom', 'creator'])
            ->orderBy('id')
            ->get();

        $otherInvigilations = collect();

        if ($exam->exam_date && $invigilations->isNotEmpty()) {
            $otherInvigilations = ExamInvigilation::query()
                ->whereIn('teacher_id', $invigilations->pluck('teacher_id'))
                ->where('exam_id', '!=', $exam->id)
                ->whereHas('exam', fn ($query) => $query->whereDate('exam_date', $exam->exam_date->toDateString()))
                ->with('exam')
                ->get()
                ->groupBy('teacher_id');
        }

        return view('exams.invigilation', [
            'exam' => $exam,
            'invigilations' => $invigilations,
            'otherInvigilations' => $otherInvigilations,
            'teachers' => Teacher::query()->where('status', 'active')->orderBy('first_name')->orderBy('last_name')->get(),
            'classrooms' => Classroom::query()->orderBy('name')->get(),
            'roles' => ExamInvigilation::ROLES,
            'canManage' => $request->user()->hasPermission('exams.invigilation'),
        ]);
    }

    public function store(Request $request, Exam $exam): RedirectResponse
    {
        $this->ensureTenant($exam);

        $data = $request->validate([
            'teacher_id' => ['required', Rule::exists('teachers', 'id')->where('school_id', $exam->school_id)],
            'role' => ['required', Rule::in(array_keys(ExamInvigilation::ROLES))],
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', $exam->school_id)],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $teacher = Teacher::query()->findOrFail($data['teacher_id']);

        if ($teacher->status !== 'active') {
            return back()->withInput()->withErrors([
                'teacher_id' => 'Only active teachers can be assigned as invigilators.',
            ]);
        }

        $alreadyAssigned = ExamInvigilation::query()
            ->where('exam_id', $exam->id)
            ->where('teacher_id', $teacher->id)
            ->exists();

        if ($alreadyAssigned) {
            return back()->withInput()->withErrors([
                'teacher_id' => 'This teacher is already assigned to this examination.',
            ]);
        }

        if ($data['role'] === 'lead_invigilator') {
            $hasLead = ExamInvigilation::query()
                ->where('exam_id', $exam->id)
                ->where('role', 'lead_invigilator')
                ->exists();

            if ($hasLead) {
                return back()->withInput()->withErrors([
                    'role' => 'This examination already has a lead invigilator. Remove or change the current lead first.',
                ]);
            }
        }

        $invigilation = ExamInvigilation::query()->create([
            'school_id' => $exam->school_id,
            'exam_id' => $exam->id,
            'teacher_id' => $teacher->id,
            'role' => $data['role'],
            'classroom_id' => $data['classroom_id'] ?? null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'created_by' => $request->user()->id,
        ]);

        $this->audit(
            'exam.invigilation_assigned',
            $invigilation,
            $teacher->fullName().' assigned as '.$invigilation->roleLabel().' for '.$exam->title
        );

        return redirect()->route('exams.invigilation.index', $exam)->with('success', 'Invigilator assigned.');
    }

    public function destroy(Exam $exam, ExamInvigilation $invigilation): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->ensureTenant($invigilation);

        abort_unless((int) $invigilation->exam_id === (int) $exam->id, 404);

        $teacherName = $invigilation->teacher?->fullName() ?? 'Invigilator';
        $invigilation->delete();

        $this->audit('exam.invigilation_removed', $exam, $teacherName.' removed from invigilation roster for '.$exam->title);

        return back()->with('success', 'Invigilator removed.');
    }
}
