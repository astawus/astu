<?php

namespace App\Http\Controllers\Lms;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\LmsAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QuizController extends Controller
{
    public const QUESTION_TYPES = ['mcq', 'true_false', 'short_answer'];

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->ensureTenant($course);
        abort_unless($this->canManage($request, $course), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'pass_mark_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'attempts_allowed' => ['required', 'integer', 'min:1', 'max:10'],
            'available_from' => ['nullable', 'date'],
            'available_until' => ['nullable', 'date', 'after:available_from'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $quiz = Quiz::query()->create([
            ...$data,
            'school_id' => $course->school_id,
            'course_id' => $course->id,
            'is_published' => $request->boolean('is_published'),
            'created_by' => $request->user()->id,
        ]);

        $this->audit('lms.quiz_created', $quiz, "Quiz {$quiz->title} created");

        return redirect()->route('lms.quizzes.show', $quiz)->with('success', 'Quiz created. Add questions below.');
    }

    public function storeQuestion(Request $request, Quiz $quiz): RedirectResponse
    {
        $this->ensureTenant($quiz);
        abort_unless($this->canManage($request, $quiz->course), 403);

        $data = $request->validate([
            'question_type' => ['required', Rule::in(self::QUESTION_TYPES)],
            'question_text' => ['required', 'string', 'max:2000'],
            'marks' => ['required', 'numeric', 'min:0.5', 'max:100'],
            'options_text' => ['nullable', 'string', 'max:2000'],
            'correct_index' => ['nullable', 'integer', 'min:0', 'max:9'],
            'correct_text' => ['nullable', 'string', 'max:500'],
        ]);

        $options = null;
        $correctAnswer = null;

        if ($data['question_type'] === 'mcq') {
            $lines = collect(preg_split('/\r\n|\r|\n/', (string) ($data['options_text'] ?? '')))
                ->map(fn ($line) => trim($line))->filter()->values();

            if ($lines->count() < 2) {
                return back()->withInput()->withErrors(['options_text' => 'Provide at least two options, one per line.']);
            }

            if (! isset($data['correct_index']) || ! $lines->has((int) $data['correct_index'])) {
                return back()->withInput()->withErrors(['correct_index' => 'Select the correct option index (0 = first line).']);
            }

            $options = $lines->all();
            $correctAnswer = [(int) $data['correct_index']];
        } elseif ($data['question_type'] === 'true_false') {
            $correctAnswer = [($data['correct_text'] ?? 'true') === 'false' ? 'false' : 'true'];
        } else {
            if (trim((string) ($data['correct_text'] ?? '')) === '') {
                return back()->withInput()->withErrors(['correct_text' => 'Provide the expected answer for automatic grading.']);
            }
            $correctAnswer = [trim((string) $data['correct_text'])];
        }

        QuizQuestion::query()->create([
            'quiz_id' => $quiz->id,
            'question_type' => $data['question_type'],
            'question_text' => $data['question_text'],
            'options' => $options,
            'correct_answer' => $correctAnswer,
            'marks' => $data['marks'],
            'position' => (int) QuizQuestion::query()->where('quiz_id', $quiz->id)->max('position') + 1,
        ]);

        return back()->with('success', 'Question added.');
    }

    public function show(Request $request, Quiz $quiz, LmsAccessService $access): View
    {
        $this->ensureTenant($quiz);

        $quiz->load(['course', 'questions']);
        $user = $request->user();
        $student = Student::query()->where('user_id', $user->id)->first();
        $canManage = $this->canManage($request, $quiz->course);

        $enrollment = $student
            ? CourseEnrollment::query()->where('course_id', $quiz->course_id)->where('student_id', $student->id)->first()
            : null;

        abort_unless($canManage || $quiz->is_published, 403, 'This quiz is not published yet.');
        abort_unless($canManage || $enrollment, 403, 'You must be enrolled in the course to take this quiz.');

        if (! $canManage && $student) {
            $decision = $access->accessDecision($student, $quiz->course, $enrollment);
            abort_unless($decision['allowed'], 403, $decision['reason']);
        }

        $attempts = $student
            ? QuizAttempt::query()->where('quiz_id', $quiz->id)->where('student_id', $student->id)->latest()->get()
            : collect();

        $activeAttempt = null;

        if ($request->filled('attempt') && $student) {
            $activeAttempt = $attempts->firstWhere('id', $request->integer('attempt'));
        }

        $allAttempts = $canManage
            ? QuizAttempt::query()->where('quiz_id', $quiz->id)->with(['answers', 'quiz'])->latest()->get()
            : collect();

        $students = $canManage
            ? Student::query()->whereIn('id', $allAttempts->pluck('student_id'))->get()->keyBy('id')
            : collect();

        return view('lms.quizzes.show', [
            'quiz' => $quiz,
            'canManage' => $canManage,
            'student' => $student,
            'enrollment' => $enrollment,
            'attempts' => $attempts,
            'activeAttempt' => $activeAttempt && $activeAttempt->status === 'in_progress' ? $activeAttempt : null,
            'allAttempts' => $allAttempts,
            'students' => $students,
            'questionTypes' => self::QUESTION_TYPES,
            'totalMarks' => (float) $quiz->questions->sum('marks'),
        ]);
    }

    public function startAttempt(Request $request, Quiz $quiz, LmsAccessService $access): RedirectResponse
    {
        $this->ensureTenant($quiz);

        $student = Student::query()->where('user_id', $request->user()->id)->first();
        abort_unless($student, 403, 'Only students can take quizzes.');
        abort_unless($quiz->is_published, 403, 'This quiz is not published.');

        $enrollment = CourseEnrollment::query()
            ->where('course_id', $quiz->course_id)
            ->where('student_id', $student->id)
            ->first();

        abort_unless($enrollment, 403, 'You are not enrolled in this course.');

        $quiz->loadMissing('course');
        $decision = $access->accessDecision($student, $quiz->course, $enrollment);
        abort_unless($decision['allowed'], 403, $decision['reason']);

        if ($quiz->questions()->count() === 0) {
            return back()->with('error', 'This quiz has no questions yet.');
        }

        if ($quiz->available_from && now()->lessThan($quiz->available_from)) {
            return back()->with('error', 'This quiz is not available yet.');
        }

        if ($quiz->available_until && now()->greaterThan($quiz->available_until)) {
            return back()->with('error', 'This quiz is no longer available.');
        }

        $existing = QuizAttempt::query()
            ->where('quiz_id', $quiz->id)->where('student_id', $student->id)->where('status', 'in_progress')->first();

        if ($existing) {
            return redirect()->route('lms.quizzes.show', ['quiz' => $quiz, 'attempt' => $existing->id]);
        }

        $used = QuizAttempt::query()->where('quiz_id', $quiz->id)->where('student_id', $student->id)->whereIn('status', ['submitted', 'graded'])->count();

        if ($used >= $quiz->attempts_allowed) {
            return back()->with('error', 'You have used all allowed attempts for this quiz.');
        }

        $attempt = QuizAttempt::query()->create([
            'school_id' => $quiz->school_id,
            'quiz_id' => $quiz->id,
            'student_id' => $student->id,
            'started_at' => now(),
            'status' => 'in_progress',
            'score' => 0,
            'max_score' => $quiz->totalMarks(),
        ]);

        return redirect()->route('lms.quizzes.show', ['quiz' => $quiz, 'attempt' => $attempt->id]);
    }

    public function submitAttempt(Request $request, QuizAttempt $attempt, LmsAccessService $access): RedirectResponse
    {
        $this->ensureTenant($attempt);

        $attempt->load(['quiz.questions', 'quiz.course', 'answers']);

        $student = Student::query()->where('user_id', $request->user()->id)->first();
        abort_unless($student && (int) $attempt->student_id === (int) $student->id, 403);
        abort_unless($attempt->status === 'in_progress', 422, 'This attempt has already been submitted.');

        $quiz = $attempt->quiz;
        $enrollment = CourseEnrollment::query()
            ->where('course_id', $quiz->course_id)
            ->where('student_id', $student->id)
            ->first();
        $decision = $access->accessDecision($student, $quiz->course, $enrollment);
        abort_unless($decision['allowed'], 403, $decision['reason']);

        $data = $request->validate([
            'answers' => ['nullable', 'array'],
        ]);

        $quiz = $attempt->quiz;
        $score = 0.0;
        $maxScore = 0.0;
        $needsManual = false;

        DB::transaction(function () use ($attempt, $quiz, $data, &$score, &$maxScore, &$needsManual) {
            foreach ($quiz->questions as $question) {
                $given = $data['answers'][$question->id] ?? null;
                $maxScore += (float) $question->marks;

                if ($given === null || (is_string($given) && trim($given) === '')) {
                    QuizAnswer::query()->updateOrCreate(
                        ['quiz_attempt_id' => $attempt->id, 'quiz_question_id' => $question->id],
                        ['answer' => [], 'is_correct' => false, 'marks_awarded' => 0],
                    );

                    continue;
                }

                $answerArray = is_array($given) ? array_values($given) : [$given];
                $isCorrect = $this->isCorrect($question, $answerArray);

                if ($isCorrect === null) {
                    $needsManual = true;
                    $marksAwarded = null;
                } else {
                    $marksAwarded = $isCorrect ? (float) $question->marks : 0.0;
                    $score += $marksAwarded;
                }

                QuizAnswer::query()->updateOrCreate(
                    ['quiz_attempt_id' => $attempt->id, 'quiz_question_id' => $question->id],
                    ['answer' => $answerArray, 'is_correct' => $isCorrect, 'marks_awarded' => $marksAwarded],
                );
            }

            $attempt->update([
                'submitted_at' => now(),
                'status' => $needsManual ? 'submitted' : 'graded',
                'score' => $score,
                'max_score' => $maxScore,
            ]);
        });

        return redirect()->route('lms.quizzes.show', $quiz)
            ->with('success', $needsManual
                ? 'Quiz submitted. Some answers require manual grading by your instructor.'
                : 'Quiz submitted and graded automatically.');
    }

    /**
     * @param  array<int, string>  $given
     */
    protected function isCorrect(QuizQuestion $question, array $given): ?bool
    {
        $expected = $question->correct_answer ?? [];

        if ($question->question_type === 'mcq') {
            return (string) ($given[0] ?? '') === (string) ($expected[0] ?? '');
        }

        if ($question->question_type === 'true_false') {
            return strtolower(trim((string) ($given[0] ?? ''))) === strtolower(trim((string) ($expected[0] ?? '')));
        }

        if (in_array($question->question_type, ['short_answer', 'fill_blank'], true)) {
            return $this->normalise((string) ($given[0] ?? '')) === $this->normalise((string) ($expected[0] ?? ''));
        }

        return null;
    }

    protected function normalise(string $value): string
    {
        $value = strtolower(trim($value));

        return trim((string) preg_replace('/\s+/', ' ', preg_replace('/[^\p{L}\p{N}\s]/u', '', $value)));
    }

    protected function canManage(Request $request, Course $course): bool
    {
        if ($request->user()->hasPermission('lms.grade') && ! $request->user()->hasRole('student')) {
            return true;
        }

        return $request->user()->hasPermission('lms.courses.create')
            && (int) $course->instructor_id === (int) Teacher::query()->where('user_id', $request->user()->id)->value('id');
    }
}
