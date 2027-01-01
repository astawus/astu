<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceSyncRequest;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\GradeLevel;
use App\Models\NotificationOutbox;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Services\AttendanceAlertService;
use App\Services\AttendanceAnalysisService;
use App\Services\AttendanceSyncService;
use App\Services\StudentRosterService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function mark(Request $request, StudentRosterService $rosterService): View
    {
        $schoolId = $this->schoolId();
        $teacher = $this->teacherProfile($request);
        $canMarkAny = $this->canMarkAnySection($request);

        $assignments = $teacher
            ? TeacherAssignment::query()->with(['subject', 'gradeLevel', 'section'])->where('teacher_id', $teacher->id)->get()
            : collect();

        $sections = $canMarkAny || ! $teacher
            ? Section::query()->with('gradeLevel')->orderBy('name')->get()
            : $assignments->pluck('section')->filter()->unique('id')->sortBy('name')->values();

        $subjects = $canMarkAny || ! $teacher
            ? Subject::query()->where('status', 'active')->orderBy('name')->get()
            : $assignments->pluck('subject')->filter()->unique('id')->sortBy('name')->values();

        $selectedSection = $request->integer('section_id');
        $selectedSubject = $request->integer('subject_id');
        $date = $request->date('date')?->toDateString() ?? today()->toDateString();

        $roster = collect();
        $session = null;

        if ($selectedSection) {
            $section = Section::query()->with('gradeLevel')->findOrFail($selectedSection);

            if (! $canMarkAny) {
                abort_unless($assignments->contains(fn ($a) => (int) $a->section_id === $section->id), 403);
            }

            if ($selectedSubject && ! $canMarkAny) {
                abort_unless($assignments->contains(fn ($a) => (int) $a->section_id === $section->id && (int) $a->subject_id === $selectedSubject), 403);
            }

            $currentYearId = AcademicYear::query()
                ->where('school_id', $schoolId)
                ->where('is_current', true)
                ->value('id');

            $roster = $currentYearId
                ? $rosterService->enrollments([
                    'academic_year_id' => $currentYearId,
                    'grade_level_id' => $section->grade_level_id,
                    'section_id' => $section->id,
                    'enrollment_status' => 'active',
                    'student_status' => 'active',
                ], $schoolId)
                : collect();

            $session = AttendanceSession::query()
                ->where('section_id', $section->id)
                ->whereDate('date', $date)
                ->when($selectedSubject, fn ($q) => $q->where('subject_id', $selectedSubject), fn ($q) => $q->whereNull('subject_id'))
                ->when($teacher, fn ($q) => $q->where('teacher_id', $teacher->id))
                ->with('records')
                ->latest('id')
                ->first();
        }

        $statuses = $session?->records->pluck('status', 'student_id') ?? collect();

        return view('attendance.mark', [
            'assignments' => $assignments,
            'sections' => $sections,
            'subjects' => $subjects,
            'selectedSection' => $selectedSection,
            'selectedSubject' => $selectedSubject,
            'section' => $selectedSection ? Section::query()->with('gradeLevel')->find($selectedSection) : null,
            'date' => $date,
            'roster' => $roster,
            'session' => $session,
            'statuses' => $statuses,
            'statusOptions' => AttendanceRecord::STATUSES,
            'canMarkAny' => $canMarkAny,
            'teacher' => $teacher,
            'schoolId' => $schoolId,
        ]);
    }

    public function store(Request $request, AttendanceAlertService $alerts, StudentRosterService $rosterService): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $teacher = $this->teacherProfile($request);
        $canMarkAny = $this->canMarkAnySection($request);

        $data = $request->validate([
            'section_id' => ['required', Rule::exists('sections', 'id')->where('school_id', $schoolId)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'session_label' => ['nullable', 'string', 'max:40'],
            'remarks' => ['nullable', 'array'],
            'remarks.*' => ['nullable', 'string', 'max:255'],
            'statuses' => ['required', 'array', 'min:1'],
            'statuses.*' => ['required', Rule::in(AttendanceRecord::STATUSES)],
        ]);

        if (! $canMarkAny) {
            abort_unless($teacher, 403, 'Only assigned teachers can record attendance for a section.');

            $assigned = TeacherAssignment::query()
                ->where('teacher_id', $teacher->id)
                ->where('section_id', $data['section_id'])
                ->when($data['subject_id'] ?? null, fn ($q, $subjectId) => $q->where('subject_id', $subjectId))
                ->exists();

            abort_unless($assigned, 403, 'You are not assigned to this section/subject.');
        }

        $section = Section::query()->findOrFail($data['section_id']);
        $year = AcademicYear::query()->where('is_current', true)->first();

        abort_unless($year, 422, 'Set a current academic year before recording attendance.');
        abort_if($section->grade_level_id === null, 422, 'The selected section has no grade.');

        $existing = AttendanceSession::query()
            ->where('section_id', $section->id)
            ->whereDate('date', $data['date'])
            ->when($data['subject_id'] ?? null, fn ($q, $subjectId) => $q->where('subject_id', $subjectId), fn ($q) => $q->whereNull('subject_id'))
            ->when($teacher && ! $canMarkAny, fn ($q) => $q->where('teacher_id', $teacher->id))
            ->first();

        abort_if($existing?->isLocked(), 423, 'This attendance register is locked.');

        $validStudentIds = $rosterService->studentIds([
            'academic_year_id' => $year->id,
            'grade_level_id' => $section->grade_level_id,
            'section_id' => $section->id,
            'enrollment_status' => 'active',
            'student_status' => 'active',
        ], $schoolId)->all();

        $submittedStudentIds = array_map('intval', array_keys($data['statuses']));
        abort_if(
            array_intersect($submittedStudentIds, $validStudentIds) === [],
            422,
            'No submitted students are actively enrolled in this section.'
        );

        $session = DB::transaction(function () use ($data, $schoolId, $section, $year, $teacher, $existing, $validStudentIds) {
            if ($existing) {
                $session = $existing;
                $session->forceFill([
                    'revision' => ((int) $session->revision) + 1,
                    'session_label' => $data['session_label'] ?? $session->session_label,
                    'status' => 'submitted',
                    'submitted_by' => auth()->id(),
                    'submitted_at' => now(),
                ])->save();
            } else {
                $session = AttendanceSession::query()->create([
                    'school_id' => $schoolId,
                    'academic_year_id' => $year->id,
                    'academic_term_id' => AcademicTerm::query()->where('is_current', true)->value('id'),
                    'grade_level_id' => $section->grade_level_id,
                    'section_id' => $section->id,
                    'subject_id' => $data['subject_id'] ?? null,
                    'teacher_id' => $teacher?->id,
                    'date' => $data['date'],
                    'session_label' => $data['session_label'] ?? null,
                    'status' => 'submitted',
                    'revision' => 1,
                    'submitted_by' => auth()->id(),
                    'submitted_at' => now(),
                ]);
            }

            foreach ($data['statuses'] as $studentId => $status) {
                if (! in_array((int) $studentId, $validStudentIds, true)) {
                    continue;
                }

                AttendanceRecord::withoutGlobalScopes()->updateOrCreate(
                    ['attendance_session_id' => $session->id, 'student_id' => $studentId],
                    [
                        'school_id' => $schoolId,
                        'status' => $status,
                        'remarks' => $data['remarks'][$studentId] ?? null,
                        'recorded_by' => auth()->id(),
                    ],
                );
            }

            return $session;
        });

        $result = $alerts->queueForSession($session);

        $this->audit('attendance.submitted', $session, "Attendance submitted for {$section->name} on {$session->date->toDateString()}");

        $message = 'Attendance saved. '.$result['queued'].' absence alert(s) queued.';

        if ($result['in_app'] > 0) {
            $message .= ' '.$result['in_app'].' in-app notification(s) created.';
        }

        if ($result['skipped'] > 0) {
            $message .= ' '.$result['skipped'].' absent student(s) skipped because no verified guardian phone is on file.';
        }

        return redirect()->route('attendance.sessions.show', $session)->with('success', $message);
    }

    public function sync(AttendanceSyncRequest $request, AttendanceSyncService $sync): JsonResponse
    {
        $result = $sync->sync($this->schoolId(), $request->user(), $request->validated());

        return response()->json($result['payload'], $result['status']);
    }

    public function sessions(Request $request): View
    {
        $teacher = $this->teacherProfile($request);
        $canViewAll = $request->user()->hasPermission('attendance.reports') || $request->user()->hasPermission('attendance.approve');

        $query = AttendanceSession::query()
            ->with(['gradeLevel', 'section', 'subject', 'teacher'])
            ->withCount([
                'records as present_count' => fn ($q) => $q->whereIn('status', ['present', 'late']),
                'records as absent_count' => fn ($q) => $q->where('status', 'absent'),
                'records',
            ])
            ->when(! $canViewAll && $teacher, fn ($q) => $q->where('teacher_id', $teacher->id))
            ->when(! $canViewAll && ! $teacher, fn ($q) => $q->whereRaw('1 = 0'));

        if ($request->filled('from')) {
            $query->whereDate('date', '>=', $request->date('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('date', '<=', $request->date('to'));
        }

        if ($request->filled('section_id')) {
            $query->where('section_id', $request->integer('section_id'));
        }

        if ($request->filled('grade_level_id')) {
            $query->where('grade_level_id', $request->integer('grade_level_id'));
        }

        return view('attendance.sessions', [
            'sessions' => $query->latest('date')->latest('id')->paginate(20)->withQueryString(),
            'sections' => Section::query()->with('gradeLevel')->orderBy('name')->get(),
            'grades' => GradeLevel::query()->orderBy('level')->get(),
            'canViewAll' => $canViewAll,
        ]);
    }

    public function show(Request $request, AttendanceSession $session): View
    {
        $this->ensureTenant($session);
        $this->authorizeSession($request, $session);

        $session->load(['gradeLevel', 'section', 'subject', 'teacher', 'records.student'])
            ->loadCount([
                'records as present_count' => fn ($q) => $q->whereIn('status', ['present', 'late']),
                'records as absent_count' => fn ($q) => $q->where('status', 'absent'),
            ]);

        $alerts = NotificationOutbox::query()
            ->where('notifiable_type', AttendanceRecord::class)
            ->whereIn('notifiable_id', $session->records->pluck('id'))
            ->get()
            ->keyBy('notifiable_id');

        return view('attendance.show', compact('session', 'alerts'));
    }

    public function lock(Request $request, AttendanceSession $session): RedirectResponse
    {
        $this->ensureTenant($session);

        abort_if($session->isLocked(), 422, 'This register is already locked.');

        $session->update([
            'locked_by' => $request->user()->id,
            'locked_at' => now(),
            'revision' => ((int) $session->revision) + 1,
        ]);
        $this->audit('attendance.locked', $session, 'Attendance register locked');

        return back()->with('success', 'Attendance register locked. Further changes require an approved correction.');
    }

    public function corrections(Request $request): View
    {
        $status = $request->string('status')->toString() ?: 'pending';

        $corrections = AttendanceCorrection::query()
            ->with(['record.student', 'record.session.section', 'requestedBy', 'reviewedBy'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('attendance.corrections', [
            'corrections' => $corrections,
            'status' => $status,
            'statusOptions' => AttendanceRecord::STATUSES,
        ]);
    }

    public function requestCorrection(Request $request, AttendanceRecord $record): RedirectResponse
    {
        $this->ensureTenant($record);

        $data = $request->validate([
            'new_status' => ['required', Rule::in(AttendanceRecord::STATUSES)],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        abort_if($data['new_status'] === $record->status, 422, 'Choose a status that differs from the current status.');

        $correction = AttendanceCorrection::query()->create([
            'attendance_record_id' => $record->id,
            'school_id' => $record->school_id,
            'old_status' => $record->status,
            'new_status' => $data['new_status'],
            'reason' => $data['reason'],
            'requested_by' => $request->user()->id,
            'status' => 'pending',
        ]);

        $this->audit('attendance.correction_requested', $correction, 'Attendance correction requested');

        return back()->with('success', 'Correction request submitted for review.');
    }

    public function reviewCorrection(Request $request, AttendanceCorrection $correction, AttendanceAlertService $alerts): RedirectResponse
    {
        $this->ensureTenant($correction);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_remarks' => ['nullable', 'string', 'max:500'],
        ]);

        abort_unless($correction->status === 'pending', 422, 'This correction has already been reviewed.');

        DB::transaction(function () use ($correction, $data, $request, $alerts) {
            $correction->update([
                'status' => $data['decision'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            if ($data['decision'] === 'approved') {
                $record = $correction->record;
                $record->update(['status' => $correction->new_status]);
                $record->session?->increment('revision');

                if ($correction->new_status !== 'absent') {
                    $alerts->cancelForRecord($record);
                } else {
                    $alerts->queueForSession($record->session);
                }
            }
        });

        $this->audit('attendance.correction_reviewed', $correction, "Correction {$data['decision']}");

        return back()->with('success', 'Correction '.$data['decision'].'.');
    }

    public function reports(Request $request, AttendanceAnalysisService $analysis): View
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $context = $this->reportContext($request, $analysis, $school);
        $data = $context['data'];

        return view('attendance.reports', [
            'from' => $context['period']['from'],
            'to' => $context['period']['to'],
            'period' => $context['period']['period'],
            'periodLabel' => $context['period']['period_label'],
            'anchor' => $context['period']['anchor'],
            'summary' => $data['summary'],
            'byStudent' => $data['byStudent'],
            'bySubject' => $data['bySubject'],
            'bySection' => $data['bySection'],
            'byGrade' => $data['byGrade'],
            'byDate' => $data['byDate'],
            'followups' => $data['followups'],
            'trend' => $data['trend'],
            'thresholds' => $data['thresholds'],
            'grades' => GradeLevel::query()->where('school_id', $school->id)->orderBy('level')->get(),
            'sections' => Section::query()->where('school_id', $school->id)->with('gradeLevel')->orderBy('name')->get(),
            'subjects' => Subject::query()->where('school_id', $school->id)->orderBy('name')->get(),
            'students' => Student::query()->where('school_id', $school->id)->orderBy('last_name')->orderBy('first_name')->get(['id', 'school_id', 'student_number', 'first_name', 'middle_name', 'last_name']),
            'academicYears' => AcademicYear::query()->where('school_id', $school->id)->orderByDesc('start_date')->get(),
            'academicTerms' => AcademicTerm::query()->where('school_id', $school->id)->orderByDesc('start_date')->get(),
            'filters' => $context['filters'],
            'periods' => AttendanceAnalysisService::PERIODS,
        ]);
    }

    public function exportReports(Request $request, AttendanceAnalysisService $analysis): Response|StreamedResponse
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $context = $this->reportContext($request, $analysis, $school);
        $data = $context['data'];
        $format = strtolower((string) $request->query('format', 'csv'));
        abort_unless(in_array($format, ['csv', 'pdf'], true), 404);

        $from = $context['period']['from'];
        $to = $context['period']['to'];
        $baseName = 'attendance-report-'.$from.'-to-'.$to;

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('attendance.pdf.reports', [
                'school' => $school,
                'period' => $context['period'],
                'summary' => $data['summary'],
                'byStudent' => $data['byStudent'],
                'bySubject' => $data['bySubject'],
                'bySection' => $data['bySection'],
                'byGrade' => $data['byGrade'],
                'followups' => $data['followups'],
                'thresholds' => $data['thresholds'],
                'filters' => $context['filters'],
                'generatedAt' => now(),
            ])->setPaper('a4');

            return $pdf->download($baseName.'.pdf');
        }

        return response()->streamDownload(function () use ($school, $context, $data): void {
            $out = fopen('php://output', 'w');
            $period = $context['period'];

            fputcsv($out, ['Attendance report', $school->name, $period['period_label'], 'From', $period['from'], 'To', $period['to']]);
            fputcsv($out, ['Present', 'Late', 'Absent', 'Excused', 'Total', 'Attendance rate (%)', 'Absence rate (%)']);
            fputcsv($out, [
                $data['summary']['present'],
                $data['summary']['late'],
                $data['summary']['absent'],
                $data['summary']['excused'],
                $data['summary']['total'],
                $data['summary']['rate'] ?? '',
                $data['summary']['absence_rate'] ?? '',
            ]);

            fputcsv($out, []);
            fputcsv($out, ['Students requiring follow-up']);
            fputcsv($out, ['Student number', 'Student', 'Attendance rate (%)', 'Absence rate (%)', 'Longest absence streak', 'Reasons']);

            foreach ($data['followups'] as $row) {
                fputcsv($out, [
                    $row['student']->student_number,
                    $row['student']->fullName(),
                    $row['rate'] ?? '',
                    $row['absence_rate'] ?? '',
                    $row['consecutive_absences'],
                    implode('; ', $row['followup_reasons']),
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['Per-student attendance']);
            fputcsv($out, ['Student number', 'Student', 'Total', 'Present', 'Late', 'Absent', 'Excused', 'Attendance rate (%)', 'Absence rate (%)', 'Longest absence streak', 'Requires follow-up']);

            foreach ($data['byStudent'] as $row) {
                fputcsv($out, [
                    $row['student']->student_number,
                    $row['student']->fullName(),
                    $row['total'],
                    $row['present'],
                    $row['late'],
                    $row['absent'],
                    $row['excused'],
                    $row['rate'] ?? '',
                    $row['absence_rate'] ?? '',
                    $row['consecutive_absences'],
                    $row['requires_followup'] ? 'yes' : 'no',
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['Absenteeism by subject']);
            fputcsv($out, ['Subject', 'Total', 'Present', 'Late', 'Absent', 'Excused', 'Attendance rate (%)', 'Absence rate (%)']);

            foreach ($data['bySubject'] as $row) {
                fputcsv($out, [
                    $row['subject'], $row['total'], $row['present'], $row['late'], $row['absent'], $row['excused'],
                    $row['rate'] ?? '', $row['absence_rate'] ?? '',
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['Absenteeism by section']);
            fputcsv($out, ['Grade', 'Section', 'Total', 'Present', 'Late', 'Absent', 'Excused', 'Attendance rate (%)', 'Absence rate (%)']);

            foreach ($data['bySection'] as $row) {
                fputcsv($out, [
                    $row['grade'], $row['section'], $row['total'], $row['present'], $row['late'], $row['absent'], $row['excused'],
                    $row['rate'] ?? '', $row['absence_rate'] ?? '',
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['Absenteeism by grade']);
            fputcsv($out, ['Grade', 'Total', 'Present', 'Late', 'Absent', 'Excused', 'Attendance rate (%)', 'Absence rate (%)']);

            foreach ($data['byGrade'] as $row) {
                fputcsv($out, [
                    $row['grade'], $row['total'], $row['present'], $row['late'], $row['absent'], $row['excused'],
                    $row['rate'] ?? '', $row['absence_rate'] ?? '',
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['Attendance trend']);
            fputcsv($out, ['Period', 'Total records', 'Attendance rate (%)', 'Absence rate (%)']);

            foreach ($data['trend']['rows'] as $row) {
                fputcsv($out, [$row['label'], $row['total'], $row['rate'] ?? '', $row['absence_rate'] ?? '']);
            }

            fclose($out);
        }, $baseName.'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Resolve report period filters and run attendance analysis for the current school.
     *
     * @return array{period: array{period: string, from: string, to: string, period_label: string, anchor: string}, data: array<string, mixed>, filters: array<string, mixed>}
     */
    protected function reportContext(Request $request, AttendanceAnalysisService $analysis, School $school): array
    {
        $input = $request->only([
            'period', 'date', 'month', 'from', 'to',
            'academic_year_id', 'academic_term_id',
            'grade_level_id', 'section_id', 'subject_id', 'student_id',
        ]);

        $period = $analysis->resolvePeriod($input, $school);
        $filters = array_merge($input, [
            'period' => $period['period'],
            'from' => $period['from'],
            'to' => $period['to'],
        ]);
        $data = $analysis->analyze($school, $filters);

        return [
            'period' => $period,
            'data' => $data,
            'filters' => $filters,
        ];
    }

    protected function teacherProfile(Request $request): ?Teacher
    {
        return Teacher::query()->where('user_id', $request->user()->id)->first();
    }

    protected function canMarkAnySection(Request $request): bool
    {
        return $request->user()->hasPermission('attendance.approve')
            || $request->user()->hasPermission('attendance.lock')
            || $request->user()->hasPermission('school.settings.manage');
    }

    protected function authorizeSession(Request $request, AttendanceSession $session): void
    {
        $teacher = $this->teacherProfile($request);

        if (! $this->canMarkAnySection($request)
            && ! $request->user()->hasPermission('attendance.reports')
            && $session->teacher_id !== $teacher?->id) {
            abort(403, 'You can only view attendance registers you recorded.');
        }
    }
}
