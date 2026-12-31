<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableSession;
use App\Services\TimetableService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TimetableController extends Controller
{
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();
        $year = AcademicYear::query()->where('is_current', true)->first() ?? AcademicYear::query()->orderByDesc('start_date')->first();

        $sections = Section::query()->with('gradeLevel')->orderBy('name')->get();
        $sectionId = $request->integer('section_id') ?: $sections->first()?->id;
        $section = $sectionId ? $sections->firstWhere('id', $sectionId) : null;

        $sessions = collect();

        if ($section && $year) {
            $sessions = TimetableSession::query()
                ->where('section_id', $section->id)
                ->where('academic_year_id', $year->id)
                ->with(['subject', 'teacher', 'classroom'])
                ->orderBy('start_time')
                ->get();
        }

        return view('timetable.index', [
            'sections' => $sections,
            'section' => $section,
            'year' => $year,
            'days' => self::DAYS,
            'sessions' => $sessions,
            'subjects' => Subject::query()->where('status', 'active')->orderBy('name')->get(),
            'teachers' => Teacher::query()->where('status', 'active')->orderBy('first_name')->get(),
            'classrooms' => Classroom::query()->orderBy('name')->get(),
        ]);
    }

    public function pdf(Request $request, TimetableService $timetable): Response
    {
        $this->schoolId();
        $school = $this->currentSchool();
        $year = AcademicYear::query()->where('is_current', true)->first()
            ?? AcademicYear::query()->orderByDesc('start_date')->first();

        $sections = Section::query()->with('gradeLevel')->orderBy('name')->get();
        $sectionId = $request->integer('section_id') ?: $sections->first()?->id;
        $section = $sectionId ? $sections->firstWhere('id', $sectionId) : null;

        abort_unless($section && $year, 404, 'Select a section and academic year before downloading the timetable.');

        $sessions = TimetableSession::query()
            ->where('section_id', $section->id)
            ->where('academic_year_id', $year->id)
            ->with(['subject', 'teacher', 'classroom'])
            ->orderBy('start_time')
            ->orderBy('end_time')
            ->get();

        $pdf = Pdf::loadView('timetable.pdf.timetable', [
            'school' => $school,
            'year' => $year,
            'section' => $section,
            'days' => self::DAYS,
            'slots' => $timetable->grid($sessions),
            'sessionCount' => $sessions->count(),
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        $filename = 'timetable-'.(Str::slug(($section->gradeLevel?->name ?? 'grade').'-'.$section->name.'-'.($year->name ?? 'year')) ?: 'section').'.pdf';

        return $pdf->download($filename);
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'section_id' => ['required', Rule::exists('sections', 'id')->where('school_id', $schoolId)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
            'teacher_id' => ['nullable', Rule::exists('teachers', 'id')->where('school_id', $schoolId)],
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', $schoolId)],
            'day_of_week' => ['required', 'integer', 'min:1', 'max:7'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ]);

        $start = Carbon::createFromFormat('H:i', $data['start_time'])->format('H:i:s');
        $end = Carbon::createFromFormat('H:i', $data['end_time'])->format('H:i:s');

        $overlaps = TimetableSession::query()
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('day_of_week', $data['day_of_week'])
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->where(function ($query) use ($data) {
                $query->where('section_id', $data['section_id']);

                if (! empty($data['teacher_id'])) {
                    $query->orWhere('teacher_id', $data['teacher_id']);
                }

                if (! empty($data['classroom_id'])) {
                    $query->orWhere('classroom_id', $data['classroom_id']);
                }
            })
            ->with(['section.gradeLevel', 'subject', 'teacher'])
            ->get();

        if ($overlaps->isNotEmpty()) {
            $first = $overlaps->first();
            $reason = (int) $first->section_id === (int) $data['section_id']
                ? "Section conflict: {$first->section?->gradeLevel?->name} {$first->section?->name} already has {$first->subject?->name} at that time."
                : (! empty($data['teacher_id']) && (int) $first->teacher_id === (int) $data['teacher_id']
                    ? "Teacher conflict: {$first->teacher?->fullName()} is already teaching {$first->subject?->name} then."
                    : 'Classroom conflict: the selected room is already in use at that time.');

            return back()->withInput()->withErrors(['start_time' => $reason]);
        }

        $session = TimetableSession::query()->create([
            ...$data,
            'school_id' => $schoolId,
            'start_time' => $start,
            'end_time' => $end,
        ]);

        $this->audit('timetable.created', $session, 'Timetable period added');

        return redirect()->route('timetable.index', ['section_id' => $data['section_id']])
            ->with('success', 'Timetable period added.');
    }

    public function destroy(TimetableSession $session): RedirectResponse
    {
        $this->ensureTenant($session);

        $sectionId = $session->section_id;
        $session->delete();
        $this->audit('timetable.deleted', $session, 'Timetable period removed');

        return redirect()->route('timetable.index', ['section_id' => $sectionId])->with('success', 'Timetable period removed.');
    }
}
