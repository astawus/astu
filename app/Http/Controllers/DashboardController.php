<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\NotificationOutbox;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\SchoolOnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->dashboardRoute());
    }

    public function platform(Request $request): View
    {
        abort_unless($request->user()->hasPermission('platform.dashboard.view'), 403);

        $schools = School::query()->orderBy('name')->get();

        $stats = [
            'schools' => $schools->count(),
            'active_schools' => $schools->where('status', 'active')->count(),
            'students' => Student::withoutGlobalScopes()->whereNull('deleted_at')->count(),
            'teachers' => Teacher::withoutGlobalScopes()->count(),
            'accounts' => User::query()->count(),
            'pending_sms' => NotificationOutbox::withoutGlobalScopes()
                ->whereIn('status', ['queued', 'processing', 'pending_configuration'])->count(),
        ];

        $perSchool = School::query()
            ->withCount([
                'students' => fn ($q) => $q->whereNull('deleted_at'),
                'teachers',
            ])
            ->orderByDesc('students_count')
            ->take(8)
            ->get();

        $finance = [
            'billed' => (float) Invoice::withoutGlobalScopes()->sum('amount'),
            'collected' => (float) Invoice::withoutGlobalScopes()->sum('amount_paid'),
        ];

        $recentAudit = AuditLog::query()->latest()->take(8)->get();

        return view('dashboard.platform', compact('stats', 'perSchool', 'finance', 'recentAudit'));
    }

    public function school(Request $request, SchoolOnboardingService $onboarding): View
    {
        $school = $this->currentSchool();
        abort_unless($school, 403, 'Select a school first.');

        $year = AcademicYear::query()->where('is_current', true)->first();
        $onboardingChecklist = $onboarding->checklist($school, $request->user());

        $students = Student::query()->where('status', 'active')->count();
        $teachers = Teacher::query()->where('status', 'active')->count();

        $todaySessions = AttendanceSession::query()->whereDate('date', today());
        $todayRecords = AttendanceRecord::query()->whereIn(
            'attendance_session_id',
            (clone $todaySessions)->select('id'),
        );
        $todayTotal = (clone $todayRecords)->count();
        $todayPresent = (clone $todayRecords)->whereIn('status', ['present', 'late'])->count();

        $stats = [
            'students' => $students,
            'teachers' => $teachers,
            'attendance_rate' => $todayTotal > 0 ? round($todayPresent / $todayTotal * 100, 1) : null,
            'attendance_marked' => $todayTotal,
            'outstanding' => (float) Invoice::query()->whereIn('status', ['unpaid', 'partial'])->sum('balance'),
            'invoices_unpaid' => Invoice::query()->whereIn('status', ['unpaid', 'partial'])->count(),
            'pending_sms' => NotificationOutbox::query()->whereIn('status', ['queued', 'processing', 'pending_configuration'])->count(),
            'failed_sms' => NotificationOutbox::query()->where('status', 'failed')->count(),
            'published_results' => Exam::query()->whereNotNull('published_at')->count(),
            'active_courses' => Course::query()->where('status', 'published')->count(),
            'pending_marks' => Exam::query()->whereIn('status', ['draft', 'submitted'])->count(),
        ];

        $recentSessions = AttendanceSession::query()
            ->with(['gradeLevel', 'section', 'subject'])
            ->withCount('records')
            ->latest('date')->latest('id')->take(6)->get();

        $upcomingExams = Exam::query()
            ->with(['subject', 'gradeLevel', 'section'])
            ->whereDate('exam_date', '>=', today())
            ->orderBy('exam_date')->take(6)->get();

        $announcements = Announcement::query()
            ->where('is_published', true)
            ->latest('publish_at')->take(5)->get();

        $feeByGrade = StudentEnrollment::query()
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'student_enrollments.grade_level_id')
            ->leftJoin('invoices', function ($join) {
                $join->on('invoices.student_id', '=', 'students.id')
                    ->whereIn('invoices.status', ['unpaid', 'partial']);
            })
            ->where('student_enrollments.status', 'active')
            ->groupBy('grade_levels.name')
            ->selectRaw('grade_levels.name as grade, COALESCE(SUM(invoices.balance), 0) as outstanding')
            ->orderBy('grade_levels.name')
            ->get();

        return view('dashboard.school', compact(
            'school', 'year', 'stats', 'recentSessions', 'upcomingExams', 'announcements', 'feeByGrade', 'onboardingChecklist'
        ));
    }

    public function teacher(Request $request): View
    {
        $teacher = Teacher::query()->where('user_id', $request->user()->id)->first();

        abort_unless($teacher, 403, 'No teacher profile is linked to this account. Contact your school administrator.');

        $assignments = TeacherAssignment::query()
            ->with(['subject', 'gradeLevel', 'section'])
            ->where('teacher_id', $teacher->id)
            ->get();

        $sectionIds = $assignments->pluck('section_id')->unique();

        $students = StudentEnrollment::query()
            ->whereIn('section_id', $sectionIds)
            ->where('status', 'active')
            ->count();

        $exams = Exam::query()
            ->whereIn('section_id', $sectionIds)
            ->with(['subject', 'gradeLevel', 'section'])
            ->latest()->take(8)->get();

        $courses = Course::query()
            ->where('instructor_id', $teacher->id)
            ->withCount('enrollments')
            ->latest()->take(6)->get();

        $attendanceToday = AttendanceSession::query()
            ->where('teacher_id', $teacher->id)
            ->whereDate('date', today())
            ->count();

        return view('dashboard.teacher', compact('teacher', 'assignments', 'students', 'exams', 'courses', 'attendanceToday'));
    }

    public function student(Request $request): View
    {
        $student = Student::query()->where('user_id', $request->user()->id)->first();

        abort_unless($student, 403, 'No student profile is linked to this account.');

        $student->load(['activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        $courses = CourseEnrollment::query()
            ->where('student_id', $student->id)
            ->with('course')
            ->get();

        $attendance = $student->attendanceRecords()
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $total = (int) $attendance->sum();
        $present = (int) ($attendance['present'] ?? 0) + (int) ($attendance['late'] ?? 0);

        $results = ExamMark::query()
            ->where('student_id', $student->id)
            ->whereHas('exam', fn ($q) => $q->whereNotNull('published_at'))
            ->with('exam.subject')
            ->latest()->take(6)->get();

        $invoices = Invoice::query()->where('student_id', $student->id)->latest()->get();

        return view('dashboard.student', [
            'student' => $student,
            'courses' => $courses,
            'attendanceRate' => $total > 0 ? round($present / $total * 100, 1) : null,
            'present' => $present,
            'total' => $total,
            'results' => $results,
            'invoices' => $invoices,
            'balance' => $invoices->sum('balance'),
        ]);
    }

    public function parent(Request $request): View
    {
        $guardian = Guardian::query()->where('user_id', $request->user()->id)->first();

        abort_unless($guardian, 403, 'No guardian profile is linked to this account.');

        $children = $guardian->students()
            ->with(['activeEnrollment.gradeLevel', 'activeEnrollment.section'])
            ->get();

        $childData = $children->map(function (Student $child) {
            $attendance = $child->attendanceRecords()
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

            $total = (int) $attendance->sum();
            $present = (int) ($attendance['present'] ?? 0) + (int) ($attendance['late'] ?? 0);

            return [
                'student' => $child,
                'rate' => $total > 0 ? round($present / $total * 100, 1) : null,
                'balance' => (float) Invoice::query()->where('student_id', $child->id)->sum('balance'),
                'results' => ExamMark::query()
                    ->where('student_id', $child->id)
                    ->whereHas('exam', fn ($q) => $q->whereNotNull('published_at'))
                    ->with('exam.subject')->latest()->take(5)->get(),
            ];
        });

        return view('dashboard.parent', [
            'guardian' => $guardian,
            'children' => $childData,
            'unread' => DB::table('notifications')->where('notifiable_id', $request->user()->id)->whereNull('read_at')->count(),
        ]);
    }
}
