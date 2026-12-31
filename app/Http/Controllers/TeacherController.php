<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\TimetableSession;
use App\Services\AccountProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherController extends Controller
{
    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();

        $query = Teacher::query()->withCount('assignments');

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('employee_no', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return view('teachers.index', [
            'teachers' => $query->orderBy('first_name')->paginate(20)->withQueryString(),
            'stats' => [
                'total' => Teacher::query()->count(),
                'active' => Teacher::query()->where('status', 'active')->count(),
                'unassigned' => Teacher::query()->doesntHave('assignments')->count(),
                'with_accounts' => Teacher::query()->whereNotNull('user_id')->count(),
            ],
            'school' => $this->currentSchool(),
        ]);
    }

    public function create(): View
    {
        $this->schoolId();

        return view('teachers.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $school = $this->currentSchool();

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'marital_status' => ['nullable', Rule::in(['unmarried', 'married'])],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'qualification' => ['nullable', 'string', 'max:120'],
            'specialization' => ['nullable', 'string', 'max:120'],
            'employment_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in(['active', 'inactive', 'suspended'])],
            'employee_no' => ['nullable', 'string', 'max:40'],
        ]);

        $employeeNo = ($data['employee_no'] ?? null) ?: $this->nextEmployeeNumber($schoolId, $school?->code ?? 'SCH');

        abort_if(
            Teacher::query()->where('school_id', $schoolId)->where('employee_no', $employeeNo)->exists(),
            422,
            'That employee number is already in use at this school.'
        );

        $teacher = Teacher::query()->create([
            ...$data,
            'school_id' => $schoolId,
            'employee_no' => $employeeNo,
        ]);

        $this->audit('teacher.created', $teacher, "Teacher {$teacher->fullName()} added");

        return redirect()->route('teachers.show', $teacher)
            ->with('success', "Teacher {$teacher->fullName()} added with employee number {$employeeNo}.");
    }

    public function show(Teacher $teacher): View
    {
        $this->ensureTenant($teacher);

        $teacher->load(['assignments.subject', 'assignments.gradeLevel', 'assignments.section', 'assignments.academicYear', 'user']);

        $sections = Section::query()->with('gradeLevel')->orderBy('name')->get();
        $subjects = Subject::query()->where('status', 'active')->orderBy('name')->get();
        $years = AcademicYear::query()->orderByDesc('start_date')->get();

        $timetable = TimetableSession::query()
            ->where('teacher_id', $teacher->id)
            ->with(['section.gradeLevel', 'subject', 'classroom'])
            ->orderBy('day_of_week')->orderBy('start_time')
            ->get();

        return view('teachers.show', compact('teacher', 'sections', 'subjects', 'years', 'timetable'));
    }

    public function update(Request $request, Teacher $teacher): RedirectResponse
    {
        $this->ensureTenant($teacher);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'marital_status' => ['nullable', Rule::in(['unmarried', 'married'])],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'qualification' => ['nullable', 'string', 'max:120'],
            'specialization' => ['nullable', 'string', 'max:120'],
            'employment_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in(['active', 'inactive', 'suspended'])],
            'employee_no' => ['required', 'string', 'max:40', Rule::unique('teachers', 'employee_no')->where('school_id', $schoolId)->ignore($teacher->id)],
        ]);

        $teacher->update($data);
        $this->audit('teacher.updated', $teacher, "Teacher {$teacher->fullName()} updated");

        return back()->with('success', 'Teacher record updated.');
    }

    public function storeAssignment(Request $request, Teacher $teacher): RedirectResponse
    {
        $this->ensureTenant($teacher);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
            'section_id' => ['required', Rule::exists('sections', 'id')->where('school_id', $schoolId)],
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
        ]);

        $section = Section::query()->findOrFail($data['section_id']);
        $subject = Subject::query()->findOrFail($data['subject_id']);

        if ($subject->grade_level_id && (int) $subject->grade_level_id !== (int) $section->grade_level_id) {
            return back()->withErrors(['subject_id' => 'This subject belongs to a different grade level.']);
        }

        $exists = TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->where('subject_id', $subject->id)
            ->where('section_id', $section->id)
            ->where('academic_year_id', $data['academic_year_id'])
            ->exists();

        if ($exists) {
            return back()->withErrors(['section_id' => 'This teacher is already assigned to that subject and section for the academic year.']);
        }

        $assignment = TeacherAssignment::query()->create([
            'school_id' => $schoolId,
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'grade_level_id' => $section->grade_level_id,
            'section_id' => $section->id,
            'academic_year_id' => $data['academic_year_id'],
        ]);

        $this->audit('teacher.assignment_created', $assignment, "{$teacher->fullName()} assigned to {$subject->name} ({$section->name})");

        return back()->with('success', 'Teaching assignment added.');
    }

    public function destroyAssignment(TeacherAssignment $assignment): RedirectResponse
    {
        $this->ensureTenant($assignment);

        $assignment->delete();
        $this->audit('teacher.assignment_removed', $assignment, 'Teaching assignment removed');

        return back()->with('success', 'Teaching assignment removed.');
    }

    public function createAccount(Request $request, Teacher $teacher, AccountProvisioner $provisioner): RedirectResponse
    {
        $this->ensureTenant($teacher);

        if ($teacher->user_id) {
            return back()->with('error', 'This teacher already has a user account.');
        }

        $result = $provisioner->create(
            $teacher->school_id,
            $teacher->fullName(),
            'teacher',
            $teacher->employee_no ? strtolower($teacher->employee_no) : null,
            $teacher->email,
            $teacher->phone,
        );

        $teacher->update(['user_id' => $result['user']->id]);
        $this->audit('teacher.account_created', $teacher, "Account created for {$teacher->fullName()}");

        return back()->with('success', "Teacher account created. Username: {$result['user']->username}. Temporary password: {$result['password']} — share securely.");
    }

    protected function nextEmployeeNumber(int $schoolId, string $code): string
    {
        $prefix = 'TCH-'.strtoupper($code).'-';
        $sequence = Teacher::query()->where('school_id', $schoolId)->count() + 1;

        do {
            $candidate = $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
            $sequence++;
        } while (Teacher::query()->where('school_id', $schoolId)->where('employee_no', $candidate)->exists());

        return $candidate;
    }
}
