<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\TimetableSession;
use App\Models\TimetableSubstitution;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TimetableSubstitutionController extends Controller
{
    public function index(Request $request): View
    {
        $this->schoolId();

        $year = AcademicYear::query()->where('is_current', true)->first()
            ?? AcademicYear::query()->orderByDesc('start_date')->first();

        $dateString = $this->resolveDate($request->query('date'));
        $date = Carbon::createFromFormat('Y-m-d', $dateString)->startOfDay();

        $sections = Section::query()->with('gradeLevel')->orderBy('name')->get();
        $sectionId = $sections->firstWhere('id', $request->integer('section_id'))?->id;

        $sessions = collect();
        $substitutions = collect();

        if ($year) {
            $sessions = TimetableSession::query()
                ->where('academic_year_id', $year->id)
                ->where('day_of_week', $date->dayOfWeekIso)
                ->when($sectionId, fn ($query) => $query->where('section_id', $sectionId))
                ->with(['subject', 'teacher', 'classroom', 'section.gradeLevel'])
                ->orderBy('start_time')
                ->get();

            $substitutions = TimetableSubstitution::query()
                ->whereDate('date', $dateString)
                ->whereIn('timetable_session_id', $sessions->pluck('id'))
                ->with(['session.subject', 'session.section.gradeLevel', 'absentTeacher', 'substituteTeacher'])
                ->get()
                ->sortBy(fn (TimetableSubstitution $substitution) => sprintf(
                    '%s-%s',
                    $substitution->session?->start_time ?? '99:99',
                    $substitution->timetable_session_id
                ))
                ->values();

            $substitutions = $substitutions->keyBy('timetable_session_id');
        }

        return view('timetable.substitutions', [
            'year' => $year,
            'date' => $date,
            'dateString' => $dateString,
            'sections' => $sections,
            'sectionId' => $sectionId,
            'sessions' => $sessions,
            'substitutions' => $substitutions,
            'teachers' => Teacher::query()->where('status', 'active')->orderBy('first_name')->orderBy('last_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'timetable_session_id' => ['required', Rule::exists('timetable_sessions', 'id')->where('school_id', $schoolId)],
            'date' => ['required', 'date_format:Y-m-d'],
            'substitute_teacher_id' => ['nullable', Rule::exists('teachers', 'id')->where('school_id', $schoolId)],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $session = TimetableSession::query()
            ->with(['academicYear', 'subject', 'section.gradeLevel'])
            ->findOrFail($data['timetable_session_id']);

        if ($session->teacher_id === null) {
            return back()->withInput()->withErrors([
                'timetable_session_id' => 'Assign a teacher to this timetable period before requesting a substitution.',
            ]);
        }

        $date = Carbon::createFromFormat('Y-m-d', $data['date'])->startOfDay();
        $year = $session->academicYear;

        if (! $year || $date->lt($year->start_date) || $date->gt($year->end_date)) {
            return back()->withInput()->withErrors([
                'date' => 'The substitution date must fall within the '.($year?->name ?? 'academic').' academic year.',
            ]);
        }

        $days = TimetableController::DAYS;
        if ($date->dayOfWeekIso !== (int) $session->day_of_week) {
            return back()->withInput()->withErrors([
                'date' => 'The selected date falls on '.$date->format('l').', but this period is scheduled for '.($days[(int) $session->day_of_week] ?? 'another day').'.',
            ]);
        }

        $alreadyExists = TimetableSubstitution::query()
            ->where('timetable_session_id', $session->id)
            ->whereDate('date', $data['date'])
            ->exists();

        if ($alreadyExists) {
            return back()->withInput()->withErrors([
                'timetable_session_id' => 'A substitution already exists for this period on '.$date->format('d M Y').'.',
            ]);
        }

        $substituteId = isset($data['substitute_teacher_id']) ? (int) $data['substitute_teacher_id'] : null;

        if ($substituteId !== null) {
            $conflict = $this->findSubstituteConflict($session, $substituteId, $data['date']);

            if ($conflict !== null) {
                return back()->withInput()->withErrors(['substitute_teacher_id' => $conflict]);
            }
        }

        $substitution = TimetableSubstitution::query()->create([
            'school_id' => $schoolId,
            'timetable_session_id' => $session->id,
            'date' => $data['date'],
            'absent_teacher_id' => $session->teacher_id,
            'substitute_teacher_id' => $substituteId,
            'status' => $substituteId !== null ? TimetableSubstitution::STATUS_ASSIGNED : TimetableSubstitution::STATUS_PENDING,
            'reason' => trim((string) ($data['reason'] ?? '')) ?: null,
            'created_by' => $request->user()->id,
        ]);

        $this->audit('timetable.substitution.created', $substitution, 'Timetable substitution recorded for '.$data['date']);

        return redirect()
            ->route('timetable.substitutions.index', ['date' => $data['date'], 'section_id' => $session->section_id])
            ->with('success', $substituteId !== null ? 'Substitute teacher assigned.' : 'Substitution request recorded as pending.');
    }

    public function assign(Request $request, TimetableSubstitution $substitution): RedirectResponse
    {
        $this->ensureTenant($substitution);

        $data = $request->validate([
            'substitute_teacher_id' => ['required', Rule::exists('teachers', 'id')->where('school_id', $substitution->school_id)],
        ]);

        $substitution->load('session');
        abort_if($substitution->session === null, 404);

        $dateString = $substitution->date->toDateString();
        $conflict = $this->findSubstituteConflict($substitution->session, (int) $data['substitute_teacher_id'], $dateString, $substitution->id);

        if ($conflict !== null) {
            return back()->withInput()->withErrors(['substitute_teacher_id' => $conflict]);
        }

        $substitution->update([
            'substitute_teacher_id' => (int) $data['substitute_teacher_id'],
            'status' => TimetableSubstitution::STATUS_ASSIGNED,
        ]);

        $this->audit('timetable.substitution.assigned', $substitution, 'Substitute teacher assigned for '.$dateString);

        return back()->with('success', 'Substitute teacher assigned.');
    }

    public function destroy(TimetableSubstitution $substitution): RedirectResponse
    {
        $this->ensureTenant($substitution);

        $date = $substitution->date->toDateString();
        $substitution->delete();

        $this->audit('timetable.substitution.deleted', $substitution, 'Timetable substitution removed for '.$date);

        return back()->with('success', 'Substitution removed.');
    }

    protected function findSubstituteConflict(TimetableSession $session, int $teacherId, string $date, ?int $ignoreSubstitutionId = null): ?string
    {
        $teacher = Teacher::query()->find($teacherId);

        if (! $teacher || $teacher->status !== 'active') {
            return 'Select an active teacher from this school as the substitute.';
        }

        if ((int) $teacherId === (int) $session->teacher_id) {
            return 'The absent teacher cannot be assigned as their own substitute.';
        }

        $regularConflict = TimetableSession::query()
            ->where('academic_year_id', $session->academic_year_id)
            ->where('day_of_week', $session->day_of_week)
            ->where('teacher_id', $teacherId)
            ->where('start_time', '<', $session->end_time)
            ->where('end_time', '>', $session->start_time)
            ->with(['subject', 'section.gradeLevel'])
            ->first();

        if ($regularConflict) {
            return 'Teacher conflict: '.$teacher->fullName().' is already teaching '
                .($regularConflict->subject?->name ?? 'another class').' to '
                .trim(($regularConflict->section?->gradeLevel?->name ?? '').' '.($regularConflict->section?->name ?? ''))
                .' at that time.';
        }

        $substitutionConflict = TimetableSubstitution::query()
            ->whereDate('date', $date)
            ->where('substitute_teacher_id', $teacherId)
            ->when($ignoreSubstitutionId, fn ($query) => $query->whereKeyNot($ignoreSubstitutionId))
            ->whereHas('session', function ($query) use ($session) {
                $query->where('start_time', '<', $session->end_time)
                    ->where('end_time', '>', $session->start_time);
            })
            ->with(['session.subject'])
            ->first();

        if ($substitutionConflict) {
            return 'Teacher conflict: '.$teacher->fullName().' is already covering '
                .($substitutionConflict->session?->subject?->name ?? 'another class').' at that time.';
        }

        return null;
    }

    protected function resolveDate(mixed $value): string
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $parsed = Carbon::createFromFormat('Y-m-d', $value);

            if ($parsed && $parsed->format('Y-m-d') === $value) {
                return $value;
            }
        }

        return today()->toDateString();
    }
}
