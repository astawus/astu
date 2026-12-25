<?php

namespace App\Http\Controllers\Lms;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseEnrollment;
use App\Models\CourseModule;
use App\Models\GradeLevel;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LmsCategory;
use App\Models\LmsPackageAttempt;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\LmsAccessService;
use App\Services\LmsPackageService;
use App\Services\UploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CourseController extends Controller
{
    public function index(Request $request): View
    {
        $this->schoolId();
        $user = $request->user();
        $student = $this->studentRecord($user->id);
        $canAdminister = $user->hasPermission('lms.manage') || $user->hasPermission('lms.courses.publish');
        $teacher = $this->teacherRecord($user->id);

        $query = Course::query()
            ->with(['category', 'subject', 'gradeLevel', 'instructor'])
            ->withCount(['lessons', 'enrollments', 'assignments', 'quizzes']);

        if ($student && ! $canAdminister) {
            $query->where('status', 'published');
        } elseif ($teacher && ! $canAdminister) {
            $query->where(function ($q) use ($teacher) {
                $q->where('status', 'published')->orWhere('instructor_id', $teacher->id);
            });
        }

        if ($categoryId = $request->integer('category_id')) {
            $query->where('category_id', $categoryId);
        }

        if ($type = $request->string('type')->toString()) {
            $query->where('course_type', $type);
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $enrollments = $student
            ? CourseEnrollment::query()->where('student_id', $student->id)->pluck('status', 'course_id')
            : collect();

        return view('lms.courses.index', [
            'courses' => $query->latest()->paginate(12)->withQueryString(),
            'categories' => LmsCategory::query()->where('status', 'active')->orderBy('title')->get(),
            'types' => Course::TYPES,
            'statuses' => Course::STATUSES,
            'student' => $student,
            'enrollments' => $enrollments,
            'canCreate' => $user->hasPermission('lms.courses.create'),
            'hasPaidLmsFee' => $student ? app(LmsAccessService::class)->hasPaidFee($student) : null,
        ]);
    }

    public function create(): View
    {
        $this->schoolId();

        return view('lms.courses.create', [
            'categories' => LmsCategory::query()->where('status', 'active')->orderBy('title')->get(),
            'subjects' => Subject::query()->orderBy('name')->get(),
            'grades' => GradeLevel::query()->orderBy('level')->get(),
            'teachers' => Teacher::query()->where('status', 'active')->orderBy('first_name')->get(),
            'types' => Course::TYPES,
            'defaultFee' => (float) $this->currentSchool()?->setting('lms_access_fee', 500),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:40', Rule::unique('courses', 'code')->where('school_id', $schoolId)],
            'category_id' => ['nullable', Rule::exists('lms_categories', 'id')->where('school_id', $schoolId)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
            'grade_level_id' => ['nullable', Rule::exists('grade_levels', 'id')->where('school_id', $schoolId)],
            'instructor_id' => ['nullable', Rule::exists('teachers', 'id')->where('school_id', $schoolId)],
            'description' => ['nullable', 'string', 'max:5000'],
            'objectives' => ['nullable', 'string', 'max:3000'],
            'prerequisites' => ['nullable', 'string', 'max:2000'],
            'is_free' => ['nullable', 'boolean'],
            'optional_pricing_enabled' => ['nullable', 'boolean'],
            'optional_course_pricing' => ['nullable', 'boolean'],
            'billing_mode' => ['nullable', Rule::in(['lms_access', 'optional_course'])],
            'price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'course_type' => ['required', Rule::in(Course::TYPES)],
            'duration_hours' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $isFree = $request->boolean('is_free');
        $optionalPricing = $request->boolean('optional_pricing_enabled')
            || $request->boolean('optional_course_pricing')
            || $request->input('billing_mode') === 'optional_course';

        $course = Course::query()->create([
            ...$data,
            'school_id' => $schoolId,
            'is_free' => $isFree,
            'optional_pricing_enabled' => ! $isFree && $optionalPricing,
            'price' => $isFree ? 0 : ($data['price'] ?? 0),
            'currency' => 'ETB',
            'status' => 'draft',
            'created_by' => $request->user()->id,
            'instructor_id' => $data['instructor_id'] ?? $this->teacherRecord($request->user()->id)?->id,
        ]);

        $this->audit('lms.course_created', $course, "Course {$course->title} created");

        return redirect()->route('lms.courses.show', $course)->with('success', 'Course created as a draft. Add modules, lessons and assessments, then submit it for publication approval.');
    }

    public function show(Request $request, Course $course, LmsAccessService $access): View
    {
        $this->ensureTenant($course);

        $user = $request->user();
        $student = $this->studentRecord($user->id);
        $canManage = $this->canManageCourse($user->id, $course, $user);

        abort_unless($course->status === 'published' || $canManage, 403, 'This course is not published yet.');

        $course->load([
            'category', 'subject', 'gradeLevel', 'instructor', 'submitter', 'approver',
            'modules.lessons.package', 'lessons.package',
            'assignments' => fn ($q) => $q->where('is_published', true),
            'quizzes' => fn ($q) => $q->where('is_published', true),
        ]);

        $enrollment = $student
            ? CourseEnrollment::query()->where('course_id', $course->id)->where('student_id', $student->id)->first()
            : null;

        $progress = ($student && $enrollment)
            ? LessonProgress::query()->where('student_id', $student->id)->whereIn('lesson_id', $course->lessons->pluck('id'))->get()->keyBy('lesson_id')
            : collect();

        $enrolmentDecision = $student ? $access->enrolmentDecision($student, $course) : null;
        $canEnrol = $enrolmentDecision['allowed'] ?? false;
        $feeInvoice = ($student && ! $canEnrol && ($enrolmentDecision['payment_required'] ?? false))
            ? $access->ensureInvoiceForCourse($student, $course)
            : null;

        return view('lms.courses.show', [
            'course' => $course,
            'student' => $student,
            'enrollment' => $enrollment,
            'enrollments' => $canManage
                ? CourseEnrollment::query()->where('course_id', $course->id)->with('student')->get()
                : collect(),
            'progress' => $progress,
            'canManage' => $canManage,
            'canEnrol' => $canEnrol,
            'feeInvoice' => $feeInvoice,
            'enrolmentDecision' => $enrolmentDecision,
            'feeAmount' => $course->usesOptionalCoursePricing()
                ? (float) $course->price
                : $this->currentSchool()?->setting('lms_access_fee', 500),
            'students' => $canManage
                ? Student::query()->where('status', 'active')->orderBy('first_name')->get()
                : collect(),
            'categories' => $canManage
                ? LmsCategory::query()->where('status', 'active')->orderBy('title')->get()
                : collect(),
            'subjects' => $canManage ? Subject::query()->orderBy('name')->get() : collect(),
            'grades' => $canManage ? GradeLevel::query()->orderBy('level')->get() : collect(),
            'teachers' => $canManage
                ? Teacher::query()->where('status', 'active')->orderBy('first_name')->get()
                : collect(),
            'types' => Course::TYPES,
            'modules' => $course->modules,
            'lessonsWithoutModule' => $course->lessons->whereNull('course_module_id'),
            'certificate' => ($student && $enrollment)
                ? CourseCertificate::query()->where('course_id', $course->id)->where('student_id', $student->id)->first()
                : null,
        ]);
    }

    public function destroy(Request $request, Course $course, LmsPackageService $packages): RedirectResponse
    {
        $this->ensureTenant($course);
        abort_unless($request->user()->hasPermission('lms.manage'), 403);

        if ($course->enrollments()->exists()) {
            return back()->with('error', 'Courses with enrolled students cannot be deleted. Unpublish the course instead so learning history is preserved.');
        }

        $title = $course->title;

        $course->loadMissing(['lessons.package', 'assignments.submissions']);

        foreach ($course->lessons as $lesson) {
            if ($lesson->file_path) {
                Storage::disk('local')->delete($lesson->file_path);
            }

            if ($lesson->package) {
                $packages->deleteFiles($lesson->package);
            }
        }

        foreach ($course->assignments as $assignment) {
            if ($assignment->attachment_path) {
                Storage::disk('local')->delete($assignment->attachment_path);
            }

            foreach ($assignment->submissions as $submission) {
                if ($submission->file_path) {
                    Storage::disk('local')->delete($submission->file_path);
                }
            }
        }

        $course->delete();

        $this->audit('lms.course_deleted', $course, "Course {$title} deleted");

        return redirect()->route('lms.courses.index')->with('success', "Course {$title} deleted.");
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        $this->ensureTenant($course);
        abort_unless($this->canManageCourse($request->user()->id, $course, $request->user()), 403);

        $schoolId = $this->schoolId();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:40', Rule::unique('courses', 'code')->where('school_id', $schoolId)->ignore($course->id)],
            'category_id' => ['nullable', Rule::exists('lms_categories', 'id')->where('school_id', $schoolId)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
            'grade_level_id' => ['nullable', Rule::exists('grade_levels', 'id')->where('school_id', $schoolId)],
            'instructor_id' => ['nullable', Rule::exists('teachers', 'id')->where('school_id', $schoolId)],
            'description' => ['nullable', 'string', 'max:5000'],
            'objectives' => ['nullable', 'string', 'max:3000'],
            'prerequisites' => ['nullable', 'string', 'max:2000'],
            'is_free' => ['nullable', 'boolean'],
            'optional_pricing_enabled' => ['nullable', 'boolean'],
            'optional_course_pricing' => ['nullable', 'boolean'],
            'billing_mode' => ['nullable', Rule::in(['lms_access', 'optional_course'])],
            'price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'course_type' => ['required', Rule::in(Course::TYPES)],
            'duration_hours' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $isFree = $request->boolean('is_free');
        $optionalPricing = $request->boolean('optional_pricing_enabled')
            || $request->boolean('optional_course_pricing')
            || $request->input('billing_mode') === 'optional_course';

        $course->update([
            ...$data,
            'is_free' => $isFree,
            'optional_pricing_enabled' => ! $isFree && $optionalPricing,
            'price' => $isFree ? 0 : ($data['price'] ?? 0),
        ]);

        $this->audit('lms.course_updated', $course, "Course {$course->title} updated");

        return back()->with('success', 'Course details updated.');
    }

    public function submitForPublication(Request $request, Course $course): RedirectResponse
    {
        $this->ensureTenant($course);

        abort_unless($this->canManageCourse($request->user()->id, $course, $request->user()), 403);

        if (! in_array($course->status, ['draft', 'archived'], true)) {
            return back()->with('error', 'Only draft or archived courses can be submitted for publication approval.');
        }

        $course->update([
            'status' => 'pending',
            'submitted_by' => $request->user()->id,
            'submitted_at' => now(),
            'approved_by' => null,
            'approved_at' => null,
            'publication_note' => null,
            'published_at' => null,
        ]);

        $this->audit('lms.course_submitted_for_publication', $course, "Course {$course->title} submitted for publication approval");

        return back()->with('success', 'Course submitted for publication approval.');
    }

    public function approvePublication(Request $request, Course $course): RedirectResponse
    {
        $this->ensureTenant($course);
        abort_unless($request->user()->hasPermission('lms.courses.publish'), 403);

        if ($course->status !== 'pending') {
            return back()->with('error', 'Only courses pending approval can be published.');
        }

        $course->update([
            'status' => 'published',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'published_at' => now(),
            'publication_note' => null,
        ]);

        $this->audit('lms.course_publication_approved', $course, "Course {$course->title} approved and published");

        return back()->with('success', 'Course approved and published. Enrolled students can now access it.');
    }

    public function rejectPublication(Request $request, Course $course): RedirectResponse
    {
        $this->ensureTenant($course);
        abort_unless($request->user()->hasPermission('lms.courses.publish'), 403);

        if ($course->status !== 'pending') {
            return back()->with('error', 'Only courses pending approval can be returned to draft.');
        }

        $data = $request->validate([
            'note' => ['required', 'string', 'max:1000'],
        ]);

        $course->update([
            'status' => 'draft',
            'approved_by' => null,
            'approved_at' => null,
            'published_at' => null,
            'publication_note' => $data['note'],
        ]);

        $this->audit('lms.course_publication_rejected', $course, "Course {$course->title} returned to draft: {$data['note']}");

        return back()->with('success', 'Course returned to draft with review notes.');
    }

    public function unpublish(Request $request, Course $course): RedirectResponse
    {
        $this->ensureTenant($course);
        abort_unless($request->user()->hasPermission('lms.courses.publish'), 403);

        if ($course->status !== 'published') {
            return back()->with('error', 'Only published courses can be unpublished.');
        }

        $course->update(['status' => 'archived', 'published_at' => null]);

        $this->audit('lms.course_unpublished', $course, "Course {$course->title} unpublished and archived");

        return back()->with('success', 'Course unpublished and archived. Existing enrollments keep their access records.');
    }

    public function enrollSelf(Request $request, Course $course, LmsAccessService $access): RedirectResponse
    {
        $this->ensureTenant($course);

        $student = $this->studentRecord($request->user()->id);
        abort_unless($student, 403, 'Only student accounts can self-enrol in courses.');
        abort_unless($course->status === 'published', 403, 'This course is not published.');

        $decision = $access->enrolmentDecision($student, $course);

        if (! $decision['allowed']) {
            if ($decision['payment_required']) {
                $invoice = $access->ensureInvoiceForCourse($student, $course);

                return redirect()->route('portal.student.invoices.show', $invoice)
                    ->with('warning', 'A verified payment is required before enrolling in this course. Your invoice is ready.');
            }

            return back()->with('error', $decision['reason']);
        }

        $enrollment = $access->enrol($student, $course, $request->user()->id);

        $this->audit('lms.enrolled', $enrollment, "Student {$student->fullName()} enrolled in {$course->title}");

        return redirect()->route('lms.courses.learn', $course)
            ->with('success', $enrollment->wasRecentlyCreated ? 'You are enrolled. Start learning below.' : 'You are already enrolled.');
    }

    public function enrollStudent(Request $request, Course $course, LmsAccessService $access): RedirectResponse
    {
        $this->ensureTenant($course);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', $schoolId)],
        ]);

        $student = Student::query()->findOrFail($data['student_id']);

        $decision = $access->enrolmentDecision($student, $course);

        if (! $decision['allowed']) {
            if (! $decision['payment_required']) {
                return back()->with('error', $decision['reason']);
            }

            $invoice = $access->ensureInvoiceForCourse($student, $course);

            return back()->with('warning', "{$student->fullName()} must have a verified payment first. Invoice {$invoice->invoice_number} is ready.");
        }

        $enrollment = $access->enrol($student, $course, $request->user()->id);

        $this->audit('lms.enrolled', $enrollment, "Staff enrolled {$student->fullName()} in {$course->title}");

        return back()->with('success', "{$student->fullName()} enrolled.");
    }

    public function learn(Request $request, Course $course, LmsAccessService $access): View
    {
        $this->ensureTenant($course);

        $user = $request->user();
        $student = $this->studentRecord($user->id);
        $canManage = $this->canManageCourse($user->id, $course, $user);

        $enrollment = $student
            ? CourseEnrollment::query()->where('course_id', $course->id)->where('student_id', $student->id)->first()
            : null;

        abort_unless($enrollment || $canManage, 403, 'Enrol in this course before accessing the lessons.');

        if (! $canManage) {
            $decision = $access->accessDecision($student, $course, $enrollment);
            abort_unless($decision['allowed'], 403, $decision['reason']);
        }

        $course->load(['modules.lessons.package', 'lessons.package', 'assignments', 'quizzes']);

        $progress = $student
            ? LessonProgress::query()->where('student_id', $student->id)->whereIn('lesson_id', $course->lessons->pluck('id'))->get()->keyBy('lesson_id')
            : collect();

        $packageIds = $course->lessons->pluck('package.id')->filter()->values();
        $packageAttempts = ($student && $packageIds->isNotEmpty())
            ? LmsPackageAttempt::query()
                ->where('student_id', $student->id)
                ->whereIn('lms_package_id', $packageIds)
                ->get()
                ->keyBy('lms_package_id')
            : collect();

        return view('lms.courses.learn', [
            'course' => $course,
            'enrollment' => $enrollment,
            'progress' => $progress,
            'packageAttempts' => $packageAttempts,
            'isStudent' => $student !== null,
            'completedCount' => $progress->where('is_completed', true)->count(),
            'lessonCount' => $course->lessons->count(),
        ]);
    }

    public function storeModule(Request $request, Course $course): RedirectResponse
    {
        $this->ensureTenant($course);
        abort_unless($this->canManageCourse($request->user()->id, $course, $request->user()), 403);

        $data = $request->validate(['title' => ['required', 'string', 'max:150']]);

        CourseModule::query()->create([
            'school_id' => $course->school_id,
            'course_id' => $course->id,
            'title' => $data['title'],
            'position' => (int) CourseModule::query()->where('course_id', $course->id)->max('position') + 1,
        ]);

        return back()->with('success', 'Module added.');
    }

    public function storeLesson(Request $request, Course $course, UploadService $uploads): RedirectResponse
    {
        $this->ensureTenant($course);
        abort_unless($this->canManageCourse($request->user()->id, $course, $request->user()), 403);

        $data = $request->validate([
            'course_module_id' => ['nullable', Rule::exists('course_modules', 'id')->where('course_id', $course->id)],
            'title' => ['required', 'string', 'max:150'],
            'lesson_type' => ['required', Rule::in(['text', 'video', 'document', 'link'])],
            'content' => ['nullable', 'string', 'max:20000'],
            'video_url' => ['nullable', 'url', 'max:255'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'file' => $uploads->rules('lesson_material'),
            'is_published' => ['nullable', 'boolean'],
        ]);

        $filePath = null;

        if ($request->hasFile('file')) {
            $filePath = $uploads->store($request->file('file'), 'lesson_material', 'lms/lessons')['path'];
        }

        Lesson::query()->create([
            'school_id' => $course->school_id,
            'course_id' => $course->id,
            'course_module_id' => $data['course_module_id'] ?? null,
            'title' => $data['title'],
            'content' => $data['content'] ?? null,
            'lesson_type' => $data['lesson_type'],
            'video_url' => $data['video_url'] ?? null,
            'file_path' => $filePath,
            'position' => (int) Lesson::query()->where('course_id', $course->id)->max('position') + 1,
            'duration_minutes' => $data['duration_minutes'] ?? null,
            'is_published' => $request->boolean('is_published', true),
        ]);

        return back()->with('success', 'Lesson added.');
    }

    public function destroyLesson(Lesson $lesson, LmsPackageService $packages): RedirectResponse
    {
        $this->ensureTenant($lesson);
        $course = $lesson->course;

        abort_unless($course && $this->canManageCourse(auth()->id(), $course, auth()->user()), 403);

        if ($lesson->file_path) {
            Storage::disk('local')->delete($lesson->file_path);
        }

        if ($lesson->package) {
            $packages->deleteFiles($lesson->package);
        }

        $lesson->delete();

        return back()->with('success', 'Lesson removed.');
    }

    public function completeLesson(Request $request, Lesson $lesson, LmsAccessService $access): RedirectResponse
    {
        $this->ensureTenant($lesson);

        $student = $this->studentRecord($request->user()->id);
        abort_unless($student, 403);

        $course = $lesson->course;
        abort_unless($course, 404);
        $enrollment = CourseEnrollment::query()->where('course_id', $lesson->course_id)->where('student_id', $student->id)->first();
        abort_unless($enrollment, 403, 'You are not enrolled in this course.');
        $decision = $access->accessDecision($student, $course, $enrollment);
        abort_unless($decision['allowed'], 403, $decision['reason']);

        LessonProgress::query()->updateOrCreate(
            ['lesson_id' => $lesson->id, 'student_id' => $student->id],
            [
                'school_id' => $lesson->school_id,
                'is_completed' => true,
                'completed_at' => now(),
            ],
        );

        $lessonIds = Lesson::query()->where('course_id', $course->id)->where('is_published', true)->pluck('id');
        $completed = LessonProgress::query()->where('student_id', $student->id)->whereIn('lesson_id', $lessonIds)->where('is_completed', true)->count();

        $message = 'Lesson marked complete.';

        if ($lessonIds->count() > 0 && $completed >= $lessonIds->count()) {
            CourseCertificate::query()->firstOrCreate(
                ['course_id' => $course->id, 'student_id' => $student->id],
                [
                    'school_id' => $course->school_id,
                    'certificate_number' => $this->uniqueCourseCertificateNumber($course),
                    'verification_code' => strtoupper(Str::random(10)),
                    'issued_at' => now(),
                ],
            );

            $message .= ' You completed every published lesson — your course certificate has been issued.';
        }

        return back()->with('success', $message);
    }

    protected function canManageCourse(int $userId, Course $course, $user): bool
    {
        if ($user->hasPermission('lms.manage') || $user->hasPermission('lms.courses.publish')) {
            return true;
        }

        if (! $user->hasPermission('lms.courses.create')) {
            return false;
        }

        if ((int) $course->created_by === $userId) {
            return true;
        }

        $teacher = Teacher::query()->where('user_id', $userId)->first();

        return $teacher !== null && (int) $course->instructor_id === (int) $teacher->id;
    }

    protected function teacherRecord(int $userId): ?Teacher
    {
        return Teacher::query()->where('user_id', $userId)->first();
    }

    protected function studentRecord(int $userId): ?Student
    {
        return Student::query()->where('user_id', $userId)->first();
    }

    protected function uniqueCourseCertificateNumber(Course $course): string
    {
        do {
            $number = 'CRS-'.strtoupper(Str::random(8));
        } while (CourseCertificate::withoutGlobalScopes()->where('certificate_number', $number)->exists());

        return $number;
    }
}
