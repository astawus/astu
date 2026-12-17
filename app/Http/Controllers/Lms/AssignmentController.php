<?php

namespace App\Http\Controllers\Lms;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class AssignmentController extends Controller
{
    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->ensureTenant($course);

        abort_unless($this->canManage($request, $course), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'due_at' => ['nullable', 'date'],
            'max_marks' => ['required', 'numeric', 'min:1', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,ppt,pptx,zip,jpg,jpeg,png', 'max:20480'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $path = $request->hasFile('attachment')
            ? $request->file('attachment')->store('lms/assignments', 'local')
            : null;

        $assignment = Assignment::query()->create([
            'school_id' => $course->school_id,
            'course_id' => $course->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'attachment_path' => $path,
            'due_at' => $data['due_at'] ?? null,
            'max_marks' => $data['max_marks'],
            'is_published' => $request->boolean('is_published', true),
            'created_by' => $request->user()->id,
        ]);

        $this->audit('lms.assignment_created', $assignment, "Assignment {$assignment->title} created");

        return back()->with('success', 'Assignment created.');
    }

    public function show(Request $request, Assignment $assignment): View
    {
        $this->ensureTenant($assignment);

        $assignment->load(['course', 'submissions.student', 'submissions.grader']);
        $user = $request->user();
        $student = Student::query()->where('user_id', $user->id)->first();
        $canManage = $this->canManage($request, $assignment->course);

        $enrollment = $student
            ? CourseEnrollment::query()->where('course_id', $assignment->course_id)->where('student_id', $student->id)->first()
            : null;

        abort_unless($canManage || $enrollment, 403, 'You must be enrolled to view this assignment.');

        $submission = $student
            ? $assignment->submissions->firstWhere('student_id', $student->id)
            : null;

        return view('lms.assignments.show', [
            'assignment' => $assignment,
            'canManage' => $canManage,
            'student' => $student,
            'submission' => $submission,
            'enrolled' => (bool) $enrollment,
        ]);
    }

    public function submit(Request $request, Assignment $assignment): RedirectResponse
    {
        $this->ensureTenant($assignment);

        $student = Student::query()->where('user_id', $request->user()->id)->first();
        abort_unless($student, 403, 'Only students can submit assignments.');

        $enrolled = CourseEnrollment::query()
            ->where('course_id', $assignment->course_id)->where('student_id', $student->id)->where('status', 'active')->exists();
        abort_unless($enrolled, 403, 'You are not enrolled in this course.');

        $data = $request->validate([
            'content' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,ppt,pptx,zip,jpg,jpeg,png', 'max:20480'],
        ]);

        if (($data['content'] ?? null) === null && ! $request->hasFile('file')) {
            return back()->withErrors(['content' => 'Provide an answer or attach a file.'])->withInput();
        }

        $existing = AssignmentSubmission::query()
            ->where('assignment_id', $assignment->id)->where('student_id', $student->id)->first();

        abort_if($existing?->status === 'graded', 422, 'This submission has already been graded and cannot be replaced.');

        $path = $existing?->file_path;

        if ($request->hasFile('file')) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            $path = $request->file('file')->store('lms/submissions', 'local');
        }

        $late = $assignment->due_at !== null && now()->greaterThan($assignment->due_at);

        $submission = AssignmentSubmission::query()->updateOrCreate(
            ['assignment_id' => $assignment->id, 'student_id' => $student->id],
            [
                'school_id' => $assignment->school_id,
                'content' => $data['content'] ?? $existing?->content,
                'file_path' => $path,
                'original_name' => $request->hasFile('file') ? $request->file('file')->getClientOriginalName() : $existing?->original_name,
                'submitted_at' => now(),
                'status' => $late ? 'late' : 'submitted',
            ],
        );

        $this->audit('lms.assignment_submitted', $submission, "Assignment {$assignment->title} submitted by {$student->fullName()}");

        return back()->with('success', $late
            ? 'Submission saved and flagged as late because the due date has passed.'
            : 'Submission saved.');
    }

    public function grade(Request $request, AssignmentSubmission $submission): RedirectResponse
    {
        $this->ensureTenant($submission);

        $submission->load('assignment');
        abort_unless($this->canManage($request, $submission->assignment->course), 403);

        $data = $request->validate([
            'marks_obtained' => ['required', 'numeric', 'min:0', 'lte:'.$submission->assignment->max_marks],
            'feedback' => ['nullable', 'string', 'max:3000'],
        ]);

        $submission->update([
            'marks_obtained' => $data['marks_obtained'],
            'feedback' => $data['feedback'] ?? null,
            'status' => 'graded',
            'graded_by' => $request->user()->id,
            'graded_at' => now(),
        ]);

        $this->audit('lms.submission_graded', $submission, 'Assignment submission graded');

        return back()->with('success', 'Submission graded.');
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
