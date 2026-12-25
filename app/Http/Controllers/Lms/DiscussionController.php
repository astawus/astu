<?php

namespace App\Http\Controllers\Lms;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Discussion;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\LmsAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DiscussionController extends Controller
{
    public function index(Request $request, Course $course): View
    {
        $access = $this->authorizeCourse($course, $request);

        $query = Discussion::query()
            ->where('course_id', $course->id)
            ->whereNull('parent_id')
            ->with(['user']);

        if (! $access['canModerate']) {
            $query->where('status', 'visible');
        }

        $discussions = $query->latest()->paginate(20)->withQueryString();

        $discussions->getCollection()->load([
            'replies' => fn ($q) => $access['canModerate'] ? $q : $q->where('status', 'visible'),
            'replies.user',
        ]);

        return view('lms.discussions.index', [
            'course' => $course,
            'discussions' => $discussions,
            'canModerate' => $access['canModerate'],
            'canManage' => $access['canManage'],
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $access = $this->authorizeCourse($course, $request);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'is_announcement' => ['nullable', 'boolean'],
        ]);

        $discussion = Discussion::query()->create([
            'school_id' => $course->school_id,
            'course_id' => $course->id,
            'user_id' => $request->user()->id,
            'parent_id' => null,
            'title' => $data['title'],
            'body' => $data['body'],
            'is_announcement' => $access['canModerate'] && $request->boolean('is_announcement'),
            'status' => 'visible',
        ]);

        $this->audit('lms.discussion_created', $discussion, "Discussion {$discussion->title} started in {$course->title}");

        return redirect()->route('lms.discussions.index', $course)->with('success', 'Discussion posted.');
    }

    public function reply(Request $request, Discussion $discussion): RedirectResponse
    {
        $this->ensureTenant($discussion);

        $course = $discussion->course;
        abort_unless($course !== null, 404);

        $access = $this->authorizeCourse($course, $request);

        abort_if($discussion->status !== 'visible' && ! $access['canModerate'], 403, 'This discussion has been hidden.');

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $reply = Discussion::query()->create([
            'school_id' => $discussion->school_id,
            'course_id' => $discussion->course_id,
            'user_id' => $request->user()->id,
            'parent_id' => $discussion->parent_id ?? $discussion->id,
            'title' => null,
            'body' => $data['body'],
            'is_announcement' => false,
            'status' => 'visible',
        ]);

        $this->audit('lms.discussion_reply', $reply, "Reply posted in discussion #{$reply->parent_id}");

        return back()->with('success', 'Reply posted.');
    }

    public function moderate(Request $request, Discussion $discussion): RedirectResponse
    {
        $this->ensureTenant($discussion);

        $discussion->update([
            'status' => $discussion->status === 'hidden' ? 'visible' : 'hidden',
        ]);

        $message = $discussion->status === 'hidden' ? 'Discussion hidden from participants.' : 'Discussion restored.';
        $this->audit('lms.discussion_moderated', $discussion, $message);

        return back()->with('success', $message);
    }

    /**
     * @return array{canManage: bool, canModerate: bool, enrolled: bool}
     */
    protected function authorizeCourse(Course $course, Request $request): array
    {
        $this->ensureTenant($course);

        $user = $request->user();
        $canManage = $this->canManageCourse($user->id, $course, $user);
        $canModerate = $canManage || $user->hasPermission('discussions.moderate');

        abort_unless($course->status === 'published' || $canManage, 403, 'This course is not published yet.');

        $student = Student::query()->where('user_id', $user->id)->first();
        $enrollment = $student !== null
            ? CourseEnrollment::query()
                ->where('course_id', $course->id)
                ->where('student_id', $student->id)
                ->first()
            : null;

        $enrolled = $student !== null
            && $enrollment !== null
            && app(LmsAccessService::class)->canAccessCourse($student, $course, $enrollment);

        $staffParticipant = $user->hasPermission('lms.courses.create') || $user->hasPermission('lms.manage');

        abort_unless(
            $canModerate || $enrolled || $staffParticipant,
            403,
            'Only enrolled students and course staff can join this discussion.'
        );

        return compact('canManage', 'canModerate', 'enrolled');
    }

    protected function canManageCourse(int $userId, Course $course, $user): bool
    {
        if ($user->hasPermission('lms.manage') || $user->hasPermission('lms.courses.publish')) {
            return true;
        }

        $teacher = Teacher::query()->where('user_id', $userId)->first();

        return $teacher !== null
            && (int) $course->instructor_id === (int) $teacher->id
            && $user->hasPermission('lms.courses.create');
    }
}
