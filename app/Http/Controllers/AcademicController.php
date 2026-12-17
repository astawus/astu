<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Exam;
use App\Models\GradeLevel;
use App\Models\GradingScale;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\SchoolProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AcademicController extends Controller
{
    public function index(): View
    {
        $schoolId = $this->schoolId();

        $years = AcademicYear::query()
            ->with(['terms' => fn ($q) => $q->orderBy('sequence')])
            ->orderByDesc('start_date')
            ->get();

        $grades = GradeLevel::query()
            ->with(['sections' => fn ($q) => $q->with('classTeacher')->orderBy('name')])
            ->orderBy('level')
            ->get();

        $subjects = Subject::query()
            ->with('gradeLevel')
            ->orderBy('name')
            ->get();

        $classrooms = Classroom::query()->orderBy('name')->get();

        $gradingScale = GradingScale::query()
            ->where('is_default', true)
            ->with('rules')
            ->first()
            ?? GradingScale::query()->with('rules')->first();

        $teachers = Teacher::query()->where('status', 'active')->orderBy('first_name')->get();

        $currentYear = $years->firstWhere('is_current', true);

        return view('academic.index', compact(
            'years', 'grades', 'subjects', 'classrooms', 'gradingScale', 'teachers', 'currentYear'
        ));
    }

    public function storeYear(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('academic_years', 'name')->where('school_id', $schoolId)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'is_current' => ['nullable', 'boolean'],
        ]);

        $year = DB::transaction(function () use ($data, $schoolId) {
            if (! empty($data['is_current'])) {
                AcademicYear::query()->where('school_id', $schoolId)->update(['is_current' => false]);
            }

            $year = AcademicYear::query()->create([
                'school_id' => $schoolId,
                'name' => $data['name'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'is_current' => ! empty($data['is_current']),
            ]);

            $this->audit('academic_year.created', $year, "Academic year {$year->name} created", [], $year->only(['name', 'start_date', 'end_date']));

            return $year;
        });

        return back()->with('success', "Academic year {$year->name} created.");
    }

    public function updateYear(Request $request, AcademicYear $academicYear): RedirectResponse
    {
        $this->ensureTenant($academicYear);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('academic_years', 'name')->where('school_id', $schoolId)->ignore($academicYear->id)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        $academicYear->update($data);
        $this->audit('academic_year.updated', $academicYear, "Academic year {$academicYear->name} updated");

        return back()->with('success', 'Academic year updated.');
    }

    public function activateYear(AcademicYear $academicYear): RedirectResponse
    {
        $this->ensureTenant($academicYear);
        abort_if($academicYear->status === 'archived', 422, 'Archived academic years cannot be activated.');

        DB::transaction(function () use ($academicYear) {
            AcademicYear::query()->where('school_id', $academicYear->school_id)->update(['is_current' => false]);
            $academicYear->update(['is_current' => true]);
        });

        $this->audit('academic_year.activated', $academicYear, "Academic year {$academicYear->name} set as current");

        return back()->with('success', "{$academicYear->name} is now the current academic year.");
    }

    public function destroyYear(AcademicYear $academicYear): RedirectResponse
    {
        $this->ensureTenant($academicYear);

        if ($academicYear->is_current) {
            return back()->with('error', 'The current academic year cannot be deleted. Activate another year first.');
        }

        if ($academicYear->terms()->exists()) {
            return back()->with('error', 'Delete the terms of this academic year before deleting it.');
        }

        if ($academicYear->status !== 'archived') {
            $academicYear->update(['status' => 'archived']);

            return back()->with('success', 'Academic year archived. Historical records remain available.');
        }

        $academicYear->delete();

        return back()->with('success', 'Academic year deleted.');
    }

    public function storeTerm(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'name' => ['required', 'string', 'max:60'],
            'sequence' => ['required', 'integer', 'min:1', 'max:10'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'is_current' => ['nullable', 'boolean'],
        ]);

        $term = DB::transaction(function () use ($data, $schoolId) {
            $year = AcademicYear::query()->findOrFail($data['academic_year_id']);

            $term = AcademicTerm::query()->create([
                'school_id' => $schoolId,
                'academic_year_id' => $year->id,
                'name' => $data['name'],
                'sequence' => $data['sequence'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'is_current' => ! empty($data['is_current']),
            ]);

            if ($term->is_current) {
                AcademicTerm::query()->where('academic_year_id', $year->id)->whereKeyNot($term->id)->update(['is_current' => false]);
            }

            $this->audit('academic_term.created', $term, "Term {$term->name} created");

            return $term;
        });

        return back()->with('success', "Term {$term->name} created.");
    }

    public function updateTerm(Request $request, AcademicTerm $academicTerm): RedirectResponse
    {
        $this->ensureTenant($academicTerm);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'is_current' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($academicTerm, $data) {
            $academicTerm->update([
                'name' => $data['name'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'is_current' => ! empty($data['is_current']),
            ]);

            if ($academicTerm->is_current) {
                AcademicTerm::query()->where('academic_year_id', $academicTerm->academic_year_id)
                    ->whereKeyNot($academicTerm->id)->update(['is_current' => false]);
            }
        });

        return back()->with('success', 'Term updated.');
    }

    public function destroyTerm(AcademicTerm $academicTerm): RedirectResponse
    {
        $this->ensureTenant($academicTerm);

        if ($academicTerm->is_current) {
            return back()->with('error', 'The current term cannot be deleted.');
        }

        $academicTerm->delete();

        return back()->with('success', 'Term deleted.');
    }

    public function storeGrade(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'level' => ['required', 'integer', 'min:7', 'max:12', Rule::unique('grade_levels', 'level')->where('school_id', $schoolId)],
        ]);

        $grade = GradeLevel::query()->create([
            'school_id' => $schoolId,
            'name' => $data['name'],
            'level' => $data['level'],
        ]);

        $this->audit('grade.created', $grade, "Grade {$grade->name} created");

        return back()->with('success', "Grade {$grade->name} created.");
    }

    public function updateGrade(Request $request, GradeLevel $gradeLevel): RedirectResponse
    {
        $this->ensureTenant($gradeLevel);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'level' => ['required', 'integer', 'min:7', 'max:12', Rule::unique('grade_levels', 'level')->where('school_id', $schoolId)->ignore($gradeLevel->id)],
        ]);

        $gradeLevel->update($data);

        return back()->with('success', 'Grade updated.');
    }

    public function quickSetup(): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $created = 0;

        foreach (range(7, 12) as $level) {
            $grade = GradeLevel::query()->firstOrCreate(
                ['school_id' => $schoolId, 'level' => $level],
                ['name' => "Grade {$level}"],
            );

            if ($grade->wasRecentlyCreated) {
                $created++;
            }
        }

        $this->audit('grade.quick_setup', null, "Quick setup created {$created} grade levels");

        return back()->with('success', "{$created} grade levels created (Grades 7–12). Add sections next.");
    }

    public function destroyGrade(GradeLevel $gradeLevel): RedirectResponse
    {
        $this->ensureTenant($gradeLevel);

        if ($gradeLevel->sections()->exists()) {
            return back()->with('error', 'Delete or move the sections of this grade first.');
        }

        if (Subject::query()->where('grade_level_id', $gradeLevel->id)->exists()) {
            return back()->with('error', 'Delete the subjects linked to this grade first.');
        }

        $gradeLevel->delete();

        return back()->with('success', 'Grade deleted.');
    }

    public function storeSection(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'grade_level_id' => ['required', Rule::exists('grade_levels', 'id')->where('school_id', $schoolId)],
            'name' => ['required', 'string', 'max:30'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:200'],
            'class_teacher_id' => ['nullable', Rule::exists('teachers', 'id')->where('school_id', $schoolId)],
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', $schoolId)],
        ]);

        $section = Section::query()->create([
            'school_id' => $schoolId,
            'grade_level_id' => $data['grade_level_id'],
            'name' => $data['name'],
            'capacity' => $data['capacity'] ?? null,
            'class_teacher_id' => $data['class_teacher_id'] ?? null,
            'classroom_id' => $data['classroom_id'] ?? null,
        ]);

        $this->audit('section.created', $section, "Section {$section->name} created");

        return back()->with('success', 'Section created.');
    }

    public function updateSection(Request $request, Section $section): RedirectResponse
    {
        $this->ensureTenant($section);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:30'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:200'],
            'class_teacher_id' => ['nullable', Rule::exists('teachers', 'id')->where('school_id', $schoolId)],
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', $schoolId)],
        ]);

        $section->update($data);

        return back()->with('success', 'Section updated.');
    }

    public function destroySection(Section $section): RedirectResponse
    {
        $this->ensureTenant($section);

        if ($section->enrollments()->where('status', 'active')->exists()) {
            return back()->with('error', 'This section still has active students. Transfer them first.');
        }

        $section->delete();

        return back()->with('success', 'Section deleted.');
    }

    public function storeSubject(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:30', Rule::unique('subjects', 'code')->where('school_id', $schoolId)],
            'grade_level_id' => ['nullable', Rule::exists('grade_levels', 'id')->where('school_id', $schoolId)],
            'category' => ['nullable', 'string', 'max:40'],
            'credit' => ['nullable', 'integer', 'min:1', 'max:10'],
            'max_marks' => ['required', 'numeric', 'min:1', 'max:1000'],
            'pass_marks' => ['required', 'numeric', 'min:0', 'max:1000', 'lte:max_marks'],
        ]);

        $subject = Subject::query()->create([
            'school_id' => $schoolId,
            'grade_level_id' => $data['grade_level_id'] ?? null,
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'category' => $data['category'] ?? null,
            'credit' => $data['credit'] ?? null,
            'max_marks' => $data['max_marks'],
            'pass_marks' => $data['pass_marks'],
        ]);

        $this->audit('subject.created', $subject, "Subject {$subject->name} created");

        return back()->with('success', "Subject {$subject->name} created.");
    }

    public function updateSubject(Request $request, Subject $subject): RedirectResponse
    {
        $this->ensureTenant($subject);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:30', Rule::unique('subjects', 'code')->where('school_id', $schoolId)->ignore($subject->id)],
            'grade_level_id' => ['nullable', Rule::exists('grade_levels', 'id')->where('school_id', $schoolId)],
            'category' => ['nullable', 'string', 'max:40'],
            'credit' => ['nullable', 'integer', 'min:1', 'max:10'],
            'max_marks' => ['required', 'numeric', 'min:1', 'max:1000'],
            'pass_marks' => ['required', 'numeric', 'min:0', 'max:1000', 'lte:max_marks'],
            'status' => ['required', Rule::in(['active', 'archived'])],
        ]);

        $subject->update([
            ...$data,
            'code' => strtoupper($data['code']),
        ]);

        return back()->with('success', 'Subject updated.');
    }

    public function destroySubject(Subject $subject): RedirectResponse
    {
        $this->ensureTenant($subject);

        if ($subject->courses()->exists()) {
            return back()->with('error', 'This subject is linked to LMS courses and cannot be deleted.');
        }

        if (Exam::withoutGlobalScopes()->where('subject_id', $subject->id)->exists()) {
            $subject->update(['status' => 'archived']);

            return back()->with('success', 'Subject archived because examination records exist.');
        }

        $subject->delete();

        return back()->with('success', 'Subject deleted.');
    }

    public function storeClassroom(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('classrooms', 'name')->where('school_id', $schoolId)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'location' => ['nullable', 'string', 'max:100'],
        ]);

        $classroom = Classroom::query()->create(['school_id' => $schoolId, ...$data]);
        $this->audit('classroom.created', $classroom, "Classroom {$classroom->name} created");

        return back()->with('success', 'Classroom created.');
    }

    public function destroyClassroom(Classroom $classroom): RedirectResponse
    {
        $this->ensureTenant($classroom);

        if (Section::query()->where('classroom_id', $classroom->id)->exists()) {
            return back()->with('error', 'This classroom is assigned to a section.');
        }

        $classroom->delete();

        return back()->with('success', 'Classroom deleted.');
    }

    public function updateGrading(Request $request, SchoolProvisioner $provisioner): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'rules' => ['required', 'array', 'min:1'],
            'rules.*.min' => ['required', 'numeric', 'min:0', 'max:100'],
            'rules.*.max' => ['required', 'numeric', 'min:0', 'max:100'],
            'rules.*.grade' => ['required', 'string', 'max:10'],
            'rules.*.point' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'rules.*.remark' => ['nullable', 'string', 'max:60'],
        ]);

        $sorted = collect($data['rules'])->sortByDesc(fn ($rule) => (float) $rule['min'])->values();

        foreach ($sorted as $index => $rule) {
            if ((float) $rule['min'] > (float) $rule['max']) {
                return back()->withErrors(['rules' => 'Each grade rule must have a minimum lower than its maximum.'])->withInput();
            }

            $next = $sorted->get($index + 1);

            if ($next && (float) $rule['min'] <= (float) $next['max']) {
                return back()->withErrors(['rules' => 'Grade ranges must not overlap.'])->withInput();
            }
        }

        $scale = GradingScale::query()->firstOrCreate(
            ['school_id' => $schoolId, 'is_default' => true],
            ['name' => $data['name']],
        );

        $scale->update(['name' => $data['name']]);
        $provisioner->replaceRules($scale, $sorted->all());

        $this->audit('grading.updated', $scale, 'Grading scale updated');

        return back()->with('success', 'Grading scale updated.');
    }
}
