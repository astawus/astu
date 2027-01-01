<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamMarkCorrection;
use App\Models\ExamQuestion;
use App\Models\QuestionOption;
use App\Models\ResultApproval;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentResponse;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Rules\ValidUpload;
use App\Services\AikenExamImporter;
use App\Services\ItemAnalysisService;
use App\Services\StudentRosterService;
use App\Services\UploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExamController extends Controller
{
    public const TYPES = ['continuous_assessment', 'class_test', 'quiz', 'assignment', 'midterm', 'final', 'practical', 'oral', 'other'];

    public function index(Request $request): View
    {
        $teacher = $this->teacherProfile($request);
        $canSeeAll = $request->user()->hasPermission('exams.approve')
            || $request->user()->hasPermission('exams.lock')
            || $request->user()->hasPermission('exams.publish');

        $query = Exam::query()
            ->with(['subject', 'gradeLevel', 'section', 'academicTerm', 'academicYear'])
            ->withCount(['marks', 'questions']);

        if (! $canSeeAll) {
            $sectionIds = $teacher
                ? TeacherAssignment::query()->where('teacher_id', $teacher->id)->pluck('section_id')->unique()
                : collect();

            $query->whereIn('section_id', $sectionIds);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('type')) {
            $query->where('type', $request->string('type')->toString());
        }

        if ($request->filled('section_id')) {
            $query->where('section_id', $request->integer('section_id'));
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->integer('subject_id'));
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where('title', 'like', "%{$search}%");
        }

        $base = Exam::query();
        if (! $canSeeAll) {
            $base->whereIn('section_id', $teacher ? TeacherAssignment::query()->where('teacher_id', $teacher->id)->pluck('section_id') : [-1]);
        }

        $stats = [
            'total' => (clone $base)->count(),
            'draft' => (clone $base)->where('status', 'draft')->count(),
            'awaiting_approval' => (clone $base)->where('status', 'submitted')->count(),
            'published' => (clone $base)->whereNotNull('published_at')->count(),
        ];

        return view('exams.index', [
            'exams' => $query->latest()->paginate(15)->withQueryString(),
            'stats' => $stats,
            'sections' => Section::query()->with('gradeLevel')->orderBy('name')->get(),
            'subjects' => Subject::query()->orderBy('name')->get(),
            'types' => self::TYPES,
        ]);
    }

    public function create(Request $request): View
    {
        $teacher = $this->teacherProfile($request);
        $canSeeAll = $this->canManageAll($request);

        $sectionIds = $canSeeAll
            ? Section::query()->pluck('id')->all()
            : TeacherAssignment::query()->where('teacher_id', $teacher?->id ?? 0)->pluck('section_id')->unique()->all();

        $sections = Section::query()->with('gradeLevel')->whereIn('id', $sectionIds)->orderBy('name')->get();

        return view('exams.create', [
            'sections' => $sections,
            'subjects' => Subject::query()->where('status', 'active')->orderBy('name')->get(),
            'years' => AcademicYear::query()->orderByDesc('start_date')->get(),
            'terms' => AcademicTerm::query()->with('academicYear')->orderByDesc('start_date')->get(),
            'types' => self::TYPES,
            'currentYear' => AcademicYear::query()->where('is_current', true)->first(),
            'currentTerm' => AcademicTerm::query()->where('is_current', true)->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'academic_term_id' => ['nullable', Rule::exists('academic_terms', 'id')->where('school_id', $schoolId)],
            'section_id' => ['required', Rule::exists('sections', 'id')->where('school_id', $schoolId)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
            'title' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(self::TYPES)],
            'exam_date' => ['nullable', 'date'],
            'max_marks' => ['required', 'numeric', 'min:1', 'max:1000'],
            'pass_marks' => ['required', 'numeric', 'min:0', 'max:1000', 'lte:max_marks'],
            'weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'instructions' => ['nullable', 'string', 'max:3000'],
        ]);

        $section = Section::query()->findOrFail($data['section_id']);
        $this->authorizeSection($request, $section->id);

        $exam = Exam::query()->create([
            ...$data,
            'school_id' => $schoolId,
            'grade_level_id' => $section->grade_level_id,
            'status' => 'draft',
            'created_by' => $request->user()->id,
        ]);

        $this->audit('exam.created', $exam, "Exam {$exam->title} created");

        return redirect()->route('exams.show', $exam)->with('success', 'Examination created. Enter marks for the class roster below.');
    }

    public function show(Request $request, Exam $exam): View
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        $exam->load(['subject', 'gradeLevel', 'section', 'academicTerm', 'academicYear', 'questions.options']);

        $roster = app(StudentRosterService::class)
            ->enrollments($this->examRosterFilters($exam), (int) $exam->school_id)
            ->pluck('student')
            ->filter()
            ->values();

        $marks = ExamMark::query()->where('exam_id', $exam->id)->get()->keyBy('student_id');

        $approvals = ResultApproval::query()->where('exam_id', $exam->id)->with('user')->latest()->get();

        $corrections = ExamMarkCorrection::query()
            ->where('exam_id', $exam->id)
            ->with(['student', 'correctedBy'])
            ->latest()
            ->get();

        $markedStudents = Student::query()
            ->whereIn('id', $marks->keys()->all())
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return view('exams.show', [
            'exam' => $exam,
            'roster' => $roster,
            'marks' => $marks,
            'markedStudents' => $markedStudents,
            'corrections' => $corrections,
            'approvals' => $approvals,
            'types' => self::TYPES,
            'canEditMarks' => ! $exam->isLocked() && $exam->published_at === null,
        ]);
    }

    public function storeMarks(Request $request, Exam $exam): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        if ($exam->isLocked() || $exam->published_at !== null) {
            return back()->with('error', 'Marks cannot be changed after results are published or locked.');
        }

        $data = $request->validate([
            'marks' => ['required', 'array'],
            'marks.*.marks' => ['nullable', 'numeric', 'min:0', 'lte:'.$exam->max_marks],
            'marks.*.absent' => ['nullable', 'boolean'],
        ], [
            'marks.*.marks.lte' => 'Marks cannot exceed the exam maximum of '.$exam->max_marks.'.',
        ]);

        $validStudents = app(StudentRosterService::class)
            ->studentIds($this->examRosterFilters($exam), (int) $exam->school_id)
            ->all();

        DB::transaction(function () use ($data, $exam, $validStudents) {
            foreach ($data['marks'] as $studentId => $entry) {
                if (! in_array((int) $studentId, array_map('intval', $validStudents), true)) {
                    continue;
                }

                $absent = ! empty($entry['absent']) || ! isset($entry['marks']) || $entry['marks'] === '';
                $existing = ExamMark::withoutGlobalScopes()
                    ->where('exam_id', $exam->id)->where('student_id', $studentId)->first();

                ExamMark::withoutGlobalScopes()->updateOrCreate(
                    ['exam_id' => $exam->id, 'student_id' => $studentId],
                    [
                        'school_id' => $exam->school_id,
                        'marks_obtained' => $absent ? null : $entry['marks'],
                        'is_absent' => $absent,
                        'entered_by' => $existing?->entered_by ?? auth()->id(),
                        'updated_by' => auth()->id(),
                    ],
                );
            }

            if ($exam->status === 'draft') {
                $exam->update(['status' => 'draft']);
            }
        });

        $this->audit('exam.marks_saved', $exam, "Marks saved for {$exam->title}");

        return back()->with('success', 'Marks saved. Submit the results when entry is complete.');
    }

    public function correctMark(Request $request, Exam $exam): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        if ($exam->published_at === null) {
            return back()->with('error', 'Results must be published before an audited correction can be made.');
        }

        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'marks' => ['nullable', 'numeric', 'min:0', 'lte:'.$exam->max_marks],
            'absent' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'marks.lte' => 'Marks cannot exceed the exam maximum of '.$exam->max_marks.'.',
            'reason.min' => 'Provide a reason for correcting a published result.',
        ]);

        $mark = ExamMark::query()
            ->where('exam_id', $exam->id)
            ->where('student_id', (int) $data['student_id'])
            ->firstOrFail();

        $student = Student::query()->findOrFail($mark->student_id);
        $submittedMarks = $data['marks'] ?? null;
        $newAbsent = $request->boolean('absent') || $submittedMarks === null || $submittedMarks === '';
        $newMarks = $newAbsent ? null : round((float) $submittedMarks, 2);
        $oldAbsent = (bool) $mark->is_absent;
        $oldMarks = $mark->marks_obtained !== null ? round((float) $mark->marks_obtained, 2) : null;

        if ($oldAbsent === $newAbsent && ($newAbsent || ($oldMarks !== null && $newMarks !== null && abs($oldMarks - $newMarks) < 0.01))) {
            throw ValidationException::withMessages([
                'marks' => 'The corrected value must differ from the current published mark.',
            ]);
        }

        DB::transaction(function () use ($data, $exam, $mark, $newAbsent, $newMarks, $oldAbsent, $oldMarks, $student) {
            ExamMarkCorrection::query()->create([
                'school_id' => $exam->school_id,
                'exam_id' => $exam->id,
                'student_id' => $student->id,
                'exam_mark_id' => $mark->id,
                'old_marks_obtained' => $oldMarks,
                'old_is_absent' => $oldAbsent,
                'new_marks_obtained' => $newMarks,
                'new_is_absent' => $newAbsent,
                'reason' => $data['reason'],
                'corrected_by' => auth()->id(),
            ]);

            $mark->update([
                'marks_obtained' => $newMarks,
                'is_absent' => $newAbsent,
                'updated_by' => auth()->id(),
            ]);

            ResultApproval::query()->create([
                'school_id' => $exam->school_id,
                'exam_id' => $exam->id,
                'user_id' => auth()->id(),
                'action' => 'corrected',
                'remarks' => Str::limit($student->fullName().': '.$data['reason'], 250),
            ]);
        });

        $this->audit(
            'exam.mark_corrected',
            $exam,
            "Published mark corrected for {$student->fullName()}: {$data['reason']}",
            [
                'student_id' => $student->id,
                'marks_obtained' => $oldMarks,
                'is_absent' => $oldAbsent,
            ],
            [
                'student_id' => $student->id,
                'marks_obtained' => $newMarks,
                'is_absent' => $newAbsent,
                'reason' => $data['reason'],
            ],
        );

        return back()->with('success', "Mark corrected for {$student->fullName()}. The correction was recorded in the audit trail.");
    }

    public function submit(Request $request, Exam $exam): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        if (! in_array($exam->status, ['draft'], true)) {
            return back()->with('error', 'Only draft examinations can be submitted for approval.');
        }

        $rosterIds = app(StudentRosterService::class)
            ->studentIds($this->examRosterFilters($exam), (int) $exam->school_id);

        if ($rosterIds->isEmpty()) {
            return back()->with('error', 'This section has no active students to grade.');
        }

        $marked = ExamMark::query()->where('exam_id', $exam->id)->whereIn('student_id', $rosterIds)->count();

        if ($marked < $rosterIds->count()) {
            return back()->with('error', 'Enter marks (or mark absent) for every active student before submitting. '.($rosterIds->count() - $marked).' student(s) missing.');
        }

        $exam->update([
            'status' => 'submitted',
            'submitted_by' => $request->user()->id,
            'submitted_at' => now(),
        ]);

        ResultApproval::query()->create([
            'school_id' => $exam->school_id,
            'exam_id' => $exam->id,
            'user_id' => $request->user()->id,
            'action' => 'submitted',
        ]);

        $this->audit('exam.submitted', $exam, "Exam {$exam->title} submitted for approval");

        return back()->with('success', 'Results submitted for approval.');
    }

    public function approve(Request $request, Exam $exam): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        if ($exam->status !== 'submitted') {
            return back()->with('error', 'Only submitted examinations can be approved.');
        }

        $data = $request->validate(['remarks' => ['nullable', 'string', 'max:500']]);

        $exam->update([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        ResultApproval::query()->create([
            'school_id' => $exam->school_id,
            'exam_id' => $exam->id,
            'user_id' => $request->user()->id,
            'action' => 'approved',
            'remarks' => $data['remarks'] ?? null,
        ]);

        $this->audit('exam.approved', $exam, "Exam {$exam->title} approved");

        return back()->with('success', 'Results approved and ready for publication.');
    }

    public function publish(Request $request, Exam $exam): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        if ($exam->status !== 'approved') {
            return back()->with('error', 'Results must be approved before they can be published.');
        }

        $exam->update([
            'status' => 'published',
            'published_at' => now(),
        ]);

        ResultApproval::query()->create([
            'school_id' => $exam->school_id,
            'exam_id' => $exam->id,
            'user_id' => $request->user()->id,
            'action' => 'published',
        ]);

        $this->audit('exam.published', $exam, "Exam {$exam->title} published");

        return back()->with('success', 'Results published. Students and parents can now view them.');
    }

    public function lock(Request $request, Exam $exam): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        if ($exam->published_at === null) {
            return back()->with('error', 'Publish the results before locking them.');
        }

        $exam->update(['locked_at' => now(), 'status' => 'locked']);

        ResultApproval::query()->create([
            'school_id' => $exam->school_id,
            'exam_id' => $exam->id,
            'user_id' => $request->user()->id,
            'action' => 'locked',
        ]);

        $this->audit('exam.locked', $exam, "Exam {$exam->title} locked");

        return back()->with('success', 'Results locked against further changes.');
    }

    public function storeQuestion(Request $request, Exam $exam): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        $data = $request->validate([
            'question_type' => ['required', Rule::in(['mcq', 'true_false', 'short_answer', 'essay', 'fill_blank'])],
            'question_text' => ['required', 'string', 'max:3000'],
            'marks' => ['required', 'numeric', 'min:0.5', 'max:100'],
            'topic' => ['nullable', 'string', 'max:120'],
            'difficulty_level' => ['nullable', Rule::in(['easy', 'medium', 'hard'])],
            'options' => ['nullable', 'array', 'min:2', 'max:6'],
            'options.*.text' => ['nullable', 'string', 'max:500'],
            'correct_option' => ['nullable', 'integer', 'min:0', 'max:5'],
        ]);

        if ($data['question_type'] === 'mcq') {
            $filled = collect($data['options'] ?? [])->filter(fn ($option) => trim((string) ($option['text'] ?? '')) !== '');
            if ($filled->count() < 2) {
                return back()->withInput()->withErrors(['options' => 'A multiple-choice question needs at least two options.']);
            }
            if (! isset($data['correct_option']) || ! $filled->has((int) $data['correct_option'])) {
                return back()->withInput()->withErrors(['correct_option' => 'Select the correct option.']);
            }
        }

        DB::transaction(function () use ($exam, $data) {
            $number = (int) ExamQuestion::query()->where('exam_id', $exam->id)->max('question_no') + 1;

            $question = ExamQuestion::query()->create([
                'exam_id' => $exam->id,
                'school_id' => $exam->school_id,
                'question_no' => $number,
                'question_type' => $data['question_type'],
                'question_text' => $data['question_text'],
                'marks' => $data['marks'],
                'topic' => $data['topic'] ?? null,
                'difficulty_level' => $data['difficulty_level'] ?? null,
                'correct_answer' => $data['question_type'] === 'true_false'
                    ? (($data['correct_option'] ?? 0) == 0 ? 'True' : 'False')
                    : null,
            ]);

            if ($data['question_type'] === 'mcq') {
                $labels = ['A', 'B', 'C', 'D', 'E', 'F'];
                $index = 0;

                foreach ($data['options'] as $position => $option) {
                    $text = trim((string) ($option['text'] ?? ''));
                    if ($text === '') {
                        continue;
                    }

                    QuestionOption::query()->create([
                        'exam_question_id' => $question->id,
                        'label' => $labels[$index] ?? chr(65 + $index),
                        'option_text' => $text,
                        'is_correct' => (int) $position === (int) $data['correct_option'],
                    ]);
                    $index++;
                }
            }

            if ($data['question_type'] === 'true_false') {
                QuestionOption::query()->create(['exam_question_id' => $question->id, 'label' => 'A', 'option_text' => 'True', 'is_correct' => ($data['correct_option'] ?? 0) == 0]);
                QuestionOption::query()->create(['exam_question_id' => $question->id, 'label' => 'B', 'option_text' => 'False', 'is_correct' => ($data['correct_option'] ?? 0) == 1]);
            }
        });

        return back()->with('success', 'Question added to the item bank.');
    }

    public function destroyQuestion(Request $request, Exam $exam, ExamQuestion $question): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);
        abort_unless((int) $question->exam_id === (int) $exam->id, 404);

        $question->delete();

        return back()->with('success', 'Question removed.');
    }

    public function uploadPaper(Request $request, Exam $exam, UploadService $uploads): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        $validated = $request->validate([
            'paper' => $uploads->rules('exam_paper', true),
        ]);

        $stored = $uploads->store($validated['paper'], 'exam_paper', 'exams/papers');
        $oldPath = $exam->paper_path;

        $exam->update([
            'paper_path' => $stored['path'],
            'paper_original_name' => $stored['original_name'],
            'paper_mime_type' => $stored['mime_type'],
            'paper_size_bytes' => $stored['size_bytes'],
            'paper_uploaded_by' => $request->user()->id,
            'paper_uploaded_at' => now(),
        ]);

        if ($oldPath && $oldPath !== $stored['path']) {
            Storage::disk('local')->delete($oldPath);
        }

        $this->audit('exam.paper_uploaded', $exam, "Paper uploaded for {$exam->title}", [
            'paper_path' => $oldPath,
        ], [
            'paper_path' => $stored['path'],
            'original_name' => $stored['original_name'],
            'mime_type' => $stored['mime_type'],
            'size_bytes' => $stored['size_bytes'],
        ]);

        return back()->with('success', 'Exam paper uploaded.');
    }

    public function downloadPaper(Request $request, Exam $exam): StreamedResponse|RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        abort_unless($exam->paper_path && Storage::disk('local')->exists($exam->paper_path), 404);

        $filename = $exam->paper_original_name ?: basename($exam->paper_path);

        return Storage::disk('local')->download($exam->paper_path, $filename, [
            'Content-Type' => $exam->paper_mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function deletePaper(Request $request, Exam $exam): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        if (! $exam->paper_path) {
            return back()->with('error', 'No exam paper is attached.');
        }

        $oldPath = $exam->paper_path;
        Storage::disk('local')->delete($oldPath);

        $exam->update([
            'paper_path' => null,
            'paper_original_name' => null,
            'paper_mime_type' => null,
            'paper_size_bytes' => null,
            'paper_uploaded_by' => null,
            'paper_uploaded_at' => null,
        ]);

        $this->audit('exam.paper_deleted', $exam, "Paper removed from {$exam->title}", [
            'paper_path' => $oldPath,
        ]);

        return back()->with('success', 'Exam paper removed.');
    }

    public function importQuestions(Request $request, Exam $exam, AikenExamImporter $importer): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        $data = $request->validate([
            'text' => ['nullable', 'string', 'max:500000'],
            'file' => ['nullable', 'file', new ValidUpload('exam_aiken')],
            'marks' => ['nullable', 'numeric', 'min:0.5', 'max:100'],
        ]);

        $text = trim((string) ($data['text'] ?? ''));

        if ($request->hasFile('file')) {
            $contents = @file_get_contents($request->file('file')->getRealPath() ?: '');

            if ($contents === false) {
                throw ValidationException::withMessages(['file' => 'The Aiken text file could not be read.']);
            }

            if (! mb_check_encoding($contents, 'UTF-8')) {
                throw ValidationException::withMessages(['file' => 'The Aiken text file must be valid UTF-8.']);
            }

            $text = trim($contents);
        }

        if ($text === '') {
            throw ValidationException::withMessages(['text' => 'Paste Aiken questions or upload a .txt file.']);
        }

        $marks = isset($data['marks']) && $data['marks'] !== '' ? (float) $data['marks'] : 1.0;
        $result = $importer->import($exam, $text, $marks);

        if ($result['errors'] !== []) {
            $messages = array_map(
                fn (array $error): string => ($error['question'] !== null ? "Question {$error['question']}" : 'Import')
                    .($error['line'] !== null ? " (line {$error['line']})" : '')
                    .': '.$error['message'],
                $result['errors'],
            );

            return back()
                ->withInput($request->only(['text', 'marks']))
                ->with('aiken_errors', $result['errors'])
                ->withErrors(['aiken' => $messages]);
        }

        $this->audit('exam.questions_imported', $exam, "Imported {$result['imported']} Aiken question(s) into {$exam->title}", new: [
            'count' => $result['imported'],
            'marks' => $marks,
            'source' => $request->hasFile('file') ? $request->file('file')->getClientOriginalName() : 'pasted text',
        ]);

        return back()->with('success', 'Imported '.$result['imported'].' multiple-choice question(s) from Aiken text.');
    }

    public function responses(Request $request, Exam $exam): View
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        $exam->load(['questions.options', 'section.gradeLevel', 'subject']);
        $studentId = $request->integer('student_id');

        $roster = app(StudentRosterService::class)
            ->enrollments($this->examRosterFilters($exam), (int) $exam->school_id)
            ->pluck('student')
            ->filter()
            ->sortBy('first_name')
            ->values();

        $student = $studentId ? $roster->firstWhere('id', $studentId) : null;

        $existing = $student
            ? StudentResponse::query()->where('exam_id', $exam->id)->where('student_id', $student->id)->get()->keyBy('exam_question_id')
            : collect();

        return view('exams.responses', compact('exam', 'roster', 'student', 'existing'));
    }

    public function storeResponses(Request $request, Exam $exam): RedirectResponse
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'answers' => ['required', 'array'],
        ]);

        $exam->load('questions.options');

        $this->validateResponseMarks($exam, $data['answers']);

        $enrolled = app(StudentRosterService::class)
            ->studentIds($this->examRosterFilters($exam), (int) $exam->school_id)
            ->contains((int) $data['student_id']);
        abort_unless($enrolled, 422, 'The student is not actively enrolled in the examination section.');

        DB::transaction(function () use ($exam, $data) {
            foreach ($exam->questions as $question) {
                $answer = $data['answers'][$question->id] ?? [];
                $selectedOptionId = $answer['option_id'] ?? null;
                $responseText = $answer['text'] ?? null;

                if (! $selectedOptionId && ($responseText === null || trim((string) $responseText) === '')) {
                    StudentResponse::query()->where('exam_id', $exam->id)
                        ->where('exam_question_id', $question->id)
                        ->where('student_id', $data['student_id'])->delete();

                    continue;
                }

                $option = $selectedOptionId
                    ? $question->options->firstWhere('id', (int) $selectedOptionId)
                    : null;

                $isCorrect = null;
                $marksAwarded = null;

                if ($question->isObjective()) {
                    $isCorrect = $option?->is_correct ?? false;
                    $marksAwarded = $isCorrect ? (float) $question->marks : 0;
                } else {
                    $marksAwarded = isset($answer['marks']) && $answer['marks'] !== '' ? (float) $answer['marks'] : null;
                    $isCorrect = $marksAwarded !== null ? $marksAwarded >= (float) $question->marks : null;
                }

                StudentResponse::query()->updateOrCreate(
                    ['exam_question_id' => $question->id, 'student_id' => $data['student_id']],
                    [
                        'exam_id' => $exam->id,
                        'selected_option_id' => $option?->id,
                        'response_text' => $responseText,
                        'is_correct' => $isCorrect,
                        'marks_awarded' => $marksAwarded,
                    ],
                );
            }
        });

        return redirect()->route('exams.responses', ['exam' => $exam, 'student_id' => $data['student_id']])
            ->with('success', 'Responses recorded. Objective items were scored automatically.');
    }

    public function analysis(Request $request, Exam $exam, ItemAnalysisService $service): View
    {
        $this->ensureTenant($exam);
        $this->authorizeSection($request, (int) $exam->section_id);

        return view('exams.analysis', [
            'exam' => $exam->load(['subject', 'gradeLevel', 'section']),
            'analysis' => $service->analyse($exam),
        ]);
    }

    /**
     * @param  array<int|string, mixed>  $answers
     */
    protected function validateResponseMarks(Exam $exam, array $answers): void
    {
        $errors = [];

        foreach ($exam->questions as $question) {
            if ($question->isObjective()) {
                continue;
            }

            $answer = $answers[$question->id] ?? [];
            $marks = is_array($answer) ? ($answer['marks'] ?? null) : null;

            if ($marks === null || $marks === '') {
                continue;
            }

            if (! is_numeric($marks) || (float) $marks < 0 || (float) $marks > (float) $question->marks) {
                $errors["answers.{$question->id}.marks"] = "Marks for question {$question->question_no} must be between 0 and ".(float) $question->marks.'.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    protected function canManageAll(Request $request): bool
    {
        return $request->user()->hasPermission('exams.approve')
            || $request->user()->hasPermission('exams.lock')
            || $request->user()->hasPermission('exams.publish')
            || $request->user()->hasPermission('exams.create') && ! $request->user()->hasRole('teacher');
    }

    protected function teacherProfile(Request $request): ?Teacher
    {
        return Teacher::query()->where('user_id', $request->user()->id)->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function examRosterFilters(Exam $exam): array
    {
        return [
            'academic_year_id' => $exam->academic_year_id,
            'grade_level_id' => $exam->grade_level_id,
            'section_id' => $exam->section_id,
            'enrollment_status' => 'active',
            'student_status' => 'active',
        ];
    }

    protected function authorizeSection(Request $request, int $sectionId): void
    {
        if ($this->canManageAll($request)) {
            return;
        }

        $teacher = $this->teacherProfile($request);
        abort_unless($teacher && TeacherAssignment::query()->where('teacher_id', $teacher->id)->where('section_id', $sectionId)->exists(), 403, 'You are not assigned to this section.');
    }
}
