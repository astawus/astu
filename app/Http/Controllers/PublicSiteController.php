<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\School;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\View\View;

class PublicSiteController extends Controller
{
    public function home(): View
    {
        $schools = School::query()
            ->where('status', 'active')
            ->withCount([
                'students' => fn ($q) => $q->where('status', 'active'),
                'teachers' => fn ($q) => $q->where('status', 'active'),
            ])
            ->orderBy('name')
            ->get();

        $announcements = Announcement::withoutGlobalScopes()
            ->where('is_published', true)
            ->whereIn('audience', ['public', 'all'])
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->whereIn('school_id', $schools->pluck('id'))
            ->with('school')
            ->latest('publish_at')
            ->take(6)
            ->get();

        return view('public.home', [
            'schools' => $schools,
            'announcements' => $announcements,
            'totals' => [
                'schools' => $schools->count(),
                'students' => $schools->sum('students_count'),
                'teachers' => $schools->sum('teachers_count'),
            ],
        ]);
    }

    public function school(School $school): View
    {
        abort_unless($school->status === 'active', 404);

        $announcements = Announcement::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('is_published', true)
            ->whereIn('audience', ['public', 'all'])
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->latest('publish_at')
            ->take(10)
            ->get();

        $courses = Course::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('status', 'published')
            ->where('course_type', 'public')
            ->take(6)
            ->get();

        return view('public.school', [
            'school' => $school,
            'announcements' => $announcements,
            'courses' => $courses,
            'counts' => [
                'students' => Student::withoutGlobalScopes()->where('school_id', $school->id)->where('status', 'active')->count(),
                'teachers' => Teacher::withoutGlobalScopes()->where('school_id', $school->id)->where('status', 'active')->count(),
            ],
        ]);
    }

    public function verify(string $number): View
    {
        $certificate = Certificate::withoutGlobalScopes()
            ->where('verification_number', $number)
            ->with(['student', 'school', 'academicYear', 'reissues.replacement', 'originReissue.certificate'])
            ->first();

        $courseCertificate = null;

        if ($certificate === null) {
            $courseCertificate = CourseCertificate::withoutGlobalScopes()
                ->where(function ($query) use ($number) {
                    $query->where('certificate_number', $number)
                        ->orWhere('verification_code', $number);
                })
                ->with(['student', 'school', 'course'])
                ->first();
        }

        return view('public.verify', [
            'number' => $number,
            'certificate' => $certificate,
            'courseCertificate' => $courseCertificate,
            'valid' => $certificate !== null || $courseCertificate !== null,
        ]);
    }
}
