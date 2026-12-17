<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\JsonResponse;

class AnalyticsController extends Controller
{
    public function overview(): JsonResponse
    {
        $schoolId = $this->schoolId();

        $year = AcademicYear::query()->where('is_current', true)->first();

        $attendanceQuery = AttendanceRecord::query()->when($year, function ($query) use ($year) {
            $query->whereHas('session', fn ($session) => $session->whereBetween('date', [
                $year->start_date->toDateString(),
                $year->end_date->toDateString(),
            ]));
        });

        $attendanceTotal = (clone $attendanceQuery)->count();
        $attendancePresent = (clone $attendanceQuery)->whereIn('status', ['present', 'late'])->count();

        $finance = Invoice::query()
            ->selectRaw('category, SUM(amount) as billed, SUM(amount_paid) as collected, SUM(balance) as outstanding')
            ->groupBy('category')
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'billed' => round((float) $row->billed, 2),
                'collected' => round((float) $row->collected, 2),
                'outstanding' => round((float) $row->outstanding, 2),
            ])->values();

        return response()->json([
            'data' => [
                'school_id' => $schoolId,
                'academic_year' => $year ? [
                    'id' => $year->id,
                    'name' => $year->name,
                ] : null,
                'students' => [
                    'active' => Student::query()->where('status', 'active')->count(),
                    'total' => Student::query()->count(),
                ],
                'teachers' => [
                    'active' => Teacher::query()->where('status', 'active')->count(),
                ],
                'attendance' => [
                    'records' => $attendanceTotal,
                    'present_or_late' => $attendancePresent,
                    'rate' => $attendanceTotal > 0
                        ? round($attendancePresent / $attendanceTotal * 100, 2)
                        : null,
                ],
                'finance' => [
                    'by_category' => $finance,
                    'pending_payments' => [
                        'count' => Payment::query()->where('status', 'pending')->count(),
                        'amount' => round((float) Payment::query()->where('status', 'pending')->sum('amount'), 2),
                    ],
                    'verified_payments' => [
                        'count' => Payment::query()->where('status', 'verified')->count(),
                        'amount' => round((float) Payment::query()->where('status', 'verified')->sum('amount'), 2),
                    ],
                ],
                'lms' => [
                    'published_courses' => Course::query()->where('status', 'published')->count(),
                    'enrollments' => CourseEnrollment::query()->count(),
                ],
                'exams' => [
                    'total' => Exam::query()->count(),
                    'published' => Exam::query()->whereNotNull('published_at')->count(),
                ],
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }
}
