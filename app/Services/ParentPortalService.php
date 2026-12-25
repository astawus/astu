<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\LessonProgress;
use App\Models\LibraryLoan;
use App\Models\LmsMaterial;
use App\Models\LmsPackageAttempt;
use App\Models\NotificationOutbox;
use App\Models\Payment;
use App\Models\QuizAttempt;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\TimetableSession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ParentPortalService
{
    /**
     * Published assignments for the courses the child is enrolled in.
     *
     * @return array{
     *     rows: Collection<int, array{assignment: Assignment, submission: AssignmentSubmission|null, status: string, status_label: string}>,
     *     total: int,
     *     submitted: int,
     *     graded: int,
     *     overdue: int,
     *     completion_rate: float|null
     * }
     */
    public function assignments(Student $student): array
    {
        $courseIds = CourseEnrollment::query()
            ->where('student_id', $student->id)
            ->pluck('course_id')
            ->unique()
            ->values();

        $assignments = $courseIds->isEmpty()
            ? collect()
            : Assignment::query()
                ->whereIn('course_id', $courseIds->all())
                ->where('is_published', true)
                ->with('course')
                ->get()
                ->sortBy(fn (Assignment $assignment) => $assignment->due_at?->getTimestamp() ?? PHP_INT_MAX)
                ->values();

        $submissions = $assignments->isEmpty()
            ? collect()
            : AssignmentSubmission::query()
                ->where('student_id', $student->id)
                ->whereIn('assignment_id', $assignments->pluck('id')->all())
                ->get()
                ->keyBy('assignment_id');

        $now = now();

        $labels = [
            'graded' => 'Graded',
            'submitted' => 'Submitted',
            'late' => 'Submitted late',
            'overdue' => 'Not submitted — overdue',
            'not_submitted' => 'Not submitted',
        ];

        $rows = $assignments->map(function (Assignment $assignment) use ($submissions, $now, $labels): array {
            /** @var AssignmentSubmission|null $submission */
            $submission = $submissions->get($assignment->id);

            if ($submission !== null) {
                $status = in_array($submission->status, ['graded', 'submitted', 'late'], true)
                    ? $submission->status
                    : 'submitted';
            } elseif ($assignment->due_at !== null && $assignment->due_at->lt($now)) {
                $status = 'overdue';
            } else {
                $status = 'not_submitted';
            }

            return [
                'assignment' => $assignment,
                'submission' => $submission,
                'status' => $status,
                'status_label' => $labels[$status],
            ];
        });

        $total = $rows->count();
        $submitted = $rows->whereIn('status', ['submitted', 'late', 'graded'])->count();

        return [
            'rows' => $rows,
            'total' => $total,
            'submitted' => $submitted,
            'graded' => $rows->where('status', 'graded')->count(),
            'overdue' => $rows->where('status', 'overdue')->count(),
            'completion_rate' => $total > 0 ? round($submitted / $total * 100, 1) : null,
        ];
    }

    /**
     * LMS engagement summaries per enrolled course and in total.
     *
     * @return array{rows: Collection<int, array<string, mixed>>, totals: array<string, int|float|null>}
     */
    public function learning(Student $student): array
    {
        $enrollments = CourseEnrollment::query()
            ->where('student_id', $student->id)
            ->with([
                'course.instructor',
                'course.lessons',
                'course.assignments',
                'course.quizzes',
                'course.packages',
            ])
            ->latest('enrolled_at')
            ->get();

        $courses = $enrollments
            ->pluck('course')
            ->filter(fn ($course) => $course instanceof Course)
            ->unique('id')
            ->values();

        $lessonIds = $courses->flatMap(fn (Course $course) => $course->lessons->pluck('id'))->unique()->values();
        $assignmentIds = $courses->flatMap(fn (Course $course) => $course->assignments->pluck('id'))->unique()->values();
        $quizIds = $courses->flatMap(fn (Course $course) => $course->quizzes->pluck('id'))->unique()->values();
        $packageIds = $courses->flatMap(fn (Course $course) => $course->packages->pluck('id'))->unique()->values();

        $lessonProgress = $lessonIds->isEmpty()
            ? collect()
            : LessonProgress::query()
                ->where('student_id', $student->id)
                ->whereIn('lesson_id', $lessonIds->all())
                ->where('is_completed', true)
                ->get()
                ->keyBy('lesson_id');

        $submissions = $assignmentIds->isEmpty()
            ? collect()
            : AssignmentSubmission::query()
                ->where('student_id', $student->id)
                ->whereIn('assignment_id', $assignmentIds->all())
                ->get()
                ->keyBy('assignment_id');

        $quizAttempts = $quizIds->isEmpty()
            ? collect()
            : QuizAttempt::query()
                ->where('student_id', $student->id)
                ->whereIn('quiz_id', $quizIds->all())
                ->whereNotNull('submitted_at')
                ->get();

        $packageAttempts = $packageIds->isEmpty()
            ? collect()
            : LmsPackageAttempt::query()
                ->where('student_id', $student->id)
                ->whereIn('lms_package_id', $packageIds->all())
                ->get()
                ->keyBy('lms_package_id');

        $rows = $enrollments
            ->map(function (CourseEnrollment $enrollment) use ($lessonProgress, $submissions, $quizAttempts, $packageAttempts): ?array {
                $course = $enrollment->course;

                if (! $course instanceof Course) {
                    return null;
                }

                $lessons = $course->lessons->where('is_published', true)->values();
                $lessonsCompleted = $lessons->filter(fn ($lesson) => $lessonProgress->has($lesson->id))->count();
                $lessonRate = $lessons->isNotEmpty() ? round($lessonsCompleted / $lessons->count() * 100, 1) : null;

                $assignments = $course->assignments->where('is_published', true)->values();
                $assignmentsSubmitted = $assignments->filter(fn ($assignment) => $submissions->has($assignment->id))->count();
                $assignmentRate = $assignments->isNotEmpty() ? round($assignmentsSubmitted / $assignments->count() * 100, 1) : null;

                $quizzes = $course->quizzes->where('is_published', true)->values();
                $attempts = $quizzes->isEmpty()
                    ? collect()
                    : $quizAttempts->whereIn('quiz_id', $quizzes->pluck('id')->all())->values();
                $quizzesAttempted = $attempts->pluck('quiz_id')->unique()->count();
                $scoredAttempts = $attempts->filter(fn (QuizAttempt $attempt) => (float) $attempt->max_score > 0);
                $quizAverage = $scoredAttempts->isNotEmpty()
                    ? round($scoredAttempts->avg(fn (QuizAttempt $attempt) => (float) $attempt->score / (float) $attempt->max_score * 100), 1)
                    : null;

                $packages = $course->packages->values();
                $packagesCompleted = $packages->filter(fn ($package) => $packageAttempts->get($package->id)?->isCompleted() ?? false)->count();

                $activityDates = collect()
                    ->merge($lessons->map(fn ($lesson) => $lessonProgress->get($lesson->id)?->completed_at))
                    ->merge($assignments->map(fn ($assignment) => $submissions->get($assignment->id)?->submitted_at))
                    ->merge($quizzes->map(fn ($quiz) => $attempts->where('quiz_id', $quiz->id)->max('submitted_at')))
                    ->merge($packages->map(fn ($package) => $packageAttempts->get($package->id)?->last_committed_at))
                    ->filter()
                    ->map(fn ($date) => $date instanceof CarbonInterface ? $date : Carbon::parse($date))
                    ->sortByDesc(fn (CarbonInterface $date) => $date->getTimestamp());

                return [
                    'enrollment' => $enrollment,
                    'course' => $course,
                    'lessons_total' => $lessons->count(),
                    'lessons_completed' => $lessonsCompleted,
                    'lesson_rate' => $lessonRate,
                    'assignments_total' => $assignments->count(),
                    'assignments_submitted' => $assignmentsSubmitted,
                    'assignment_rate' => $assignmentRate,
                    'quizzes_total' => $quizzes->count(),
                    'quizzes_attempted' => $quizzesAttempted,
                    'quiz_average' => $quizAverage,
                    'packages_total' => $packages->count(),
                    'packages_completed' => $packagesCompleted,
                    'last_activity_at' => $activityDates->first(),
                ];
            })
            ->filter()
            ->values();

        $lessonsTotal = (int) $rows->sum('lessons_total');
        $lessonsCompleted = (int) $rows->sum('lessons_completed');
        $assignmentsTotal = (int) $rows->sum('assignments_total');
        $assignmentsSubmitted = (int) $rows->sum('assignments_submitted');
        $quizzesTotal = (int) $rows->sum('quizzes_total');
        $quizzesAttempted = (int) $rows->sum('quizzes_attempted');
        $packagesTotal = (int) $rows->sum('packages_total');
        $packagesCompleted = (int) $rows->sum('packages_completed');

        return [
            'rows' => $rows,
            'totals' => [
                'courses' => $rows->count(),
                'lessons_total' => $lessonsTotal,
                'lessons_completed' => $lessonsCompleted,
                'lesson_rate' => $lessonsTotal > 0 ? round($lessonsCompleted / $lessonsTotal * 100, 1) : null,
                'assignments_total' => $assignmentsTotal,
                'assignments_submitted' => $assignmentsSubmitted,
                'assignment_rate' => $assignmentsTotal > 0 ? round($assignmentsSubmitted / $assignmentsTotal * 100, 1) : null,
                'quizzes_total' => $quizzesTotal,
                'quizzes_attempted' => $quizzesAttempted,
                'packages_total' => $packagesTotal,
                'packages_completed' => $packagesCompleted,
            ],
        ];
    }

    /**
     * Available e-library materials and physical library loan summaries for a child.
     *
     * @return array{
     *     materials: LengthAwarePaginator,
     *     loans: Collection<int, LibraryLoan>,
     *     summary: array<string, int|float>
     * }
     */
    public function resources(Student $student): array
    {
        $student->loadMissing(['activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        $courseIds = CourseEnrollment::query()
            ->where('student_id', $student->id)
            ->pluck('course_id')
            ->unique()
            ->values();

        $subjectIds = $courseIds->isEmpty()
            ? collect()
            : Course::query()
                ->whereIn('id', $courseIds->all())
                ->whereNotNull('subject_id')
                ->pluck('subject_id')
                ->unique()
                ->values();

        $gradeLevelId = $student->activeEnrollment?->grade_level_id;

        $materialConditions = collect();

        if ($courseIds->isNotEmpty()) {
            $materialConditions->push(fn (Builder $query) => $query->whereIn('course_id', $courseIds->all()));
        }

        if ($subjectIds->isNotEmpty()) {
            $materialConditions->push(fn (Builder $query) => $query->whereIn('subject_id', $subjectIds->all()));
        }

        if ($gradeLevelId) {
            $materialConditions->push(fn (Builder $query) => $query->where('grade_level_id', $gradeLevelId));
        }

        $materialConditions->push(function (Builder $global): void {
            $global->whereNull('course_id')
                ->whereNull('subject_id')
                ->whereNull('grade_level_id');
        });

        $materials = LmsMaterial::query()
            ->where('status', 'active')
            ->with(['course', 'subject', 'gradeLevel'])
            ->where(function (Builder $query) use ($materialConditions): void {
                foreach ($materialConditions as $index => $condition) {
                    if ($index === 0) {
                        $condition($query);

                        continue;
                    }

                    $query->orWhere($condition);
                }
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $activeLoans = LibraryLoan::query()
            ->where('student_id', $student->id)
            ->where('status', LibraryLoan::STATUS_BORROWED)
            ->with(['copy.title'])
            ->get();

        $overdueLoans = $activeLoans->filter(fn (LibraryLoan $loan) => $loan->isOverdue());

        $loans = LibraryLoan::query()
            ->where('student_id', $student->id)
            ->with(['copy.title'])
            ->latest('id')
            ->limit(20)
            ->get();

        return [
            'materials' => $materials,
            'loans' => $loans,
            'summary' => [
                'materials_total' => $materials->total(),
                'active_loans' => $activeLoans->count(),
                'overdue_loans' => $overdueLoans->count(),
                'returned_loans' => LibraryLoan::query()
                    ->where('student_id', $student->id)
                    ->where('status', LibraryLoan::STATUS_RETURNED)
                    ->count(),
                'estimated_fine' => round($overdueLoans->sum(fn (LibraryLoan $loan) => $loan->estimatedFine()), 2),
            ],
        ];
    }

    /**
     * Published, in-date announcements addressed to parents, all school users or the public.
     */
    public function announcements(Student $student, int $perPage = 15): LengthAwarePaginator
    {
        return $this->announcementQuery($student)
            ->latest('publish_at')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return Collection<int, Announcement>
     */
    public function latestAnnouncements(Student $student, int $limit = 3): Collection
    {
        return $this->announcementQuery($student)
            ->latest('publish_at')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * SMS messages addressed to this guardian about this child, plus guardian-level school broadcasts.
     */
    public function smsHistory(Guardian $guardian, Student $student, int $perPage = 20): LengthAwarePaginator
    {
        return $this->smsHistoryQuery($guardian, $student)
            ->latest('created_at')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function smsHistoryCount(Guardian $guardian, Student $student): int
    {
        return $this->smsHistoryQuery($guardian, $student)->count();
    }

    /**
     * Payment obligations and payment history for a child.
     *
     * @return array{
     *     invoices: Collection<int, Invoice>,
     *     obligations: Collection<int, Invoice>,
     *     payments: Collection<int, Payment>,
     *     outstanding: float,
     *     verified_total: float,
     *     pending_total: float
     * }
     */
    public function payments(Student $student): array
    {
        $invoices = Invoice::query()
            ->where('student_id', $student->id)
            ->with(['payments' => fn ($query) => $query->latest('id')])
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->get();

        $payments = Payment::query()
            ->where('student_id', $student->id)
            ->with('invoice')
            ->latest('id')
            ->get();

        $obligations = $invoices
            ->filter(fn (Invoice $invoice) => (float) $invoice->balance > 0 || $invoice->status !== 'paid')
            ->values();

        return [
            'invoices' => $invoices,
            'obligations' => $obligations,
            'payments' => $payments,
            'outstanding' => round((float) $invoices->sum('balance'), 2),
            'verified_total' => round((float) $payments->where('status', 'verified')->sum('amount'), 2),
            'pending_total' => round((float) $payments->where('status', 'pending')->sum('amount'), 2),
        ];
    }

    /**
     * Weekly timetable sessions for a child's active section and academic year.
     *
     * @return array{year: AcademicYear|null, section: Section|null, sessions: Collection<int, TimetableSession>, sessionsByDay: Collection<int, Collection<int, TimetableSession>>}
     */
    public function timetable(Student $student): array
    {
        $student->loadMissing(['activeEnrollment.section.gradeLevel', 'activeEnrollment.academicYear']);

        $enrollment = $student->activeEnrollment;
        $year = $enrollment?->academicYear
            ?? AcademicYear::query()->where('is_current', true)->first()
            ?? AcademicYear::query()->orderByDesc('start_date')->first();

        $sessions = collect();

        if ($enrollment?->section_id && $year) {
            $sessions = TimetableSession::query()
                ->where('section_id', $enrollment->section_id)
                ->where('academic_year_id', $year->id)
                ->with(['subject', 'teacher', 'classroom'])
                ->orderBy('start_time')
                ->orderBy('id')
                ->get();
        }

        return [
            'year' => $year,
            'section' => $enrollment?->section,
            'sessions' => $sessions,
            'sessionsByDay' => $sessions->groupBy('day_of_week'),
        ];
    }

    /**
     * Teachers linked to the child through class teaching, subject assignments and course instructors.
     *
     * @return array{entries: Collection<int, array<string, mixed>>, officeRecipients: Collection<int, User>}
     */
    public function teachers(Student $student, User $user, int $schoolId): array
    {
        $student->loadMissing(['activeEnrollment.section.classTeacher.user', 'activeEnrollment.academicYear']);

        $enrollment = $student->activeEnrollment;
        $section = $enrollment?->section;
        $year = $enrollment?->academicYear;

        $teacherRows = [];

        $addTeacher = function (?Teacher $teacher, string $role, ?string $detail = null) use (&$teacherRows): void {
            if (! $teacher instanceof Teacher) {
                return;
            }

            $key = (int) $teacher->id;

            if (! isset($teacherRows[$key])) {
                $teacherRows[$key] = [
                    'teacher' => $teacher,
                    'roles' => [],
                    'details' => [],
                ];
            }

            $teacherRows[$key]['roles'][] = $role;

            if (filled($detail)) {
                $teacherRows[$key]['details'][] = $detail;
            }
        };

        if ($section?->classTeacher) {
            $addTeacher($section->classTeacher, 'Class teacher');
        }

        if ($section) {
            $assignmentQuery = TeacherAssignment::query()
                ->where('section_id', $section->id)
                ->with(['teacher.user', 'subject']);

            if ($year) {
                $assignmentQuery->where(function (Builder $query) use ($year): void {
                    $query->whereNull('academic_year_id')
                        ->orWhere('academic_year_id', $year->id);
                });
            }

            foreach ($assignmentQuery->get() as $assignment) {
                $addTeacher($assignment->teacher, 'Subject teacher', $assignment->subject?->name);
            }
        }

        $courseEnrollments = CourseEnrollment::query()
            ->where('student_id', $student->id)
            ->with(['course.instructor.user'])
            ->get();

        foreach ($courseEnrollments as $courseEnrollment) {
            $course = $courseEnrollment->course;

            if ($course?->instructor) {
                $addTeacher($course->instructor, 'Course instructor', $course->title);
            }
        }

        $allowedRecipients = app(MessageRecipientService::class)->allowedRecipients($user, $schoolId);
        $allowedIds = $allowedRecipients->pluck('id')->map(fn ($id) => (int) $id)->all();

        $entries = collect($teacherRows)
            ->map(function (array $row) use ($allowedIds): array {
                /** @var Teacher $teacher */
                $teacher = $row['teacher'];
                $userId = $teacher->user?->id ? (int) $teacher->user->id : null;

                return [
                    'teacher' => $teacher,
                    'name' => $teacher->fullName(),
                    'roles' => array_values(array_unique($row['roles'])),
                    'details' => array_values(array_unique(array_filter($row['details']))),
                    'user_id' => $userId,
                    'can_message' => $userId !== null && in_array($userId, $allowedIds, true),
                ];
            })
            ->sortBy('name')
            ->values();

        $officeRecipients = $allowedRecipients
            ->filter(fn (User $candidate) => $candidate->hasPermission('messages.oversight'))
            ->values();

        return [
            'entries' => $entries,
            'officeRecipients' => $officeRecipients,
        ];
    }

    /**
     * @return Builder<Announcement>
     */
    protected function announcementQuery(Student $student): Builder
    {
        $now = now();

        return Announcement::query()
            ->where('school_id', $student->school_id)
            ->where('is_published', true)
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('publish_at')
                    ->orWhere('publish_at', '<=', $now);
            })
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', $now);
            })
            ->whereIn('audience', ['all', 'parents', 'public']);
    }

    /**
     * @return Builder<NotificationOutbox>
     */
    protected function smsHistoryQuery(Guardian $guardian, Student $student): Builder
    {
        $phones = collect([$guardian->phone, $guardian->alt_phone])
            ->map(fn ($phone) => trim((string) $phone))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return NotificationOutbox::withoutGlobalScopes()
            ->where('school_id', $student->school_id)
            ->where('channel', 'sms')
            ->where(function (Builder $query) use ($guardian, $student, $phones): void {
                $query->where(function (Builder $childAlert) use ($guardian, $student, $phones): void {
                    $childAlert->where('event_type', 'attendance.absence')
                        ->where('payload->student_id', $student->id)
                        ->where(function (Builder $owner) use ($guardian, $phones): void {
                            $owner->where('payload->guardian_id', $guardian->id);

                            if ($phones !== []) {
                                $owner->orWhereIn('recipient_phone', $phones);
                            }
                        });
                });

                if ($phones !== []) {
                    $query->orWhere(function (Builder $campaign) use ($phones): void {
                        $campaign->where('event_type', 'sms.campaign')
                            ->whereIn('recipient_phone', $phones)
                            ->where('payload->recipient_type', 'parent');
                    });
                }
            });
    }

    /**
     * Human-readable label for an outbox delivery status.
     */
    public static function notificationStatusLabel(string $status): string
    {
        return match ($status) {
            NotificationOutbox::STATUS_QUEUED => 'Queued',
            NotificationOutbox::STATUS_PROCESSING => 'Processing',
            NotificationOutbox::STATUS_SUBMITTED => 'Submitted to gateway',
            NotificationOutbox::STATUS_ACCEPTED => 'Accepted by gateway',
            NotificationOutbox::STATUS_SANDBOX_ACCEPTED => 'Accepted (sandbox)',
            NotificationOutbox::STATUS_DELIVERED => 'Delivered',
            NotificationOutbox::STATUS_FAILED => 'Failed',
            NotificationOutbox::STATUS_CANCELLED => 'Cancelled',
            NotificationOutbox::STATUS_PENDING_CONFIGURATION => 'Pending gateway configuration',
            default => Str::title(str_replace('_', ' ', $status)),
        };
    }
}
