<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\NotificationOutbox;
use App\Models\School;
use App\Services\AttendanceAnalysisService;
use App\Services\ComparativeAnalysisService;
use App\Services\RegressionService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Throwable;

class PlatformReportController extends Controller
{
    public function index(Request $request, AttendanceAnalysisService $analysis): View
    {
        $from = $this->parseDate($request->query('from')) ?? now()->subDays(29)->toDateString();
        $to = $this->parseDate($request->query('to')) ?? now()->toDateString();

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $schools = School::query()
            ->withCount([
                'students' => fn ($q) => $q->where('status', 'active'),
                'teachers' => fn ($q) => $q->where('status', 'active'),
            ])
            ->orderBy('name')
            ->get();

        $attendance = $analysis->compareSchools($from, $to)->keyBy(fn (array $row) => $row['school']->id);

        $finance = Invoice::withoutGlobalScopes()
            ->selectRaw('school_id, SUM(amount) as billed, SUM(amount_paid) as collected, SUM(balance) as outstanding')
            ->groupBy('school_id')
            ->get()
            ->keyBy('school_id');

        $sms = NotificationOutbox::withoutGlobalScopes()
            ->selectRaw('school_id, status, COUNT(*) as total')
            ->groupBy('school_id', 'status')
            ->get()
            ->groupBy('school_id');

        $rows = $schools->map(function (School $school) use ($attendance, $finance, $sms) {
            $attendanceRow = $attendance->get($school->id);

            $schoolSms = $sms->get($school->id, collect());
            $queued = (int) $schoolSms->whereIn('status', ['queued', 'processing', 'pending_configuration'])->sum('total');
            $failed = (int) $schoolSms->where('status', 'failed')->sum('total');

            return [
                'school' => $school,
                'students' => $school->students_count,
                'teachers' => $school->teachers_count,
                'attendance_records' => (int) ($attendanceRow['records'] ?? 0),
                'attendance_present' => (int) (($attendanceRow['present'] ?? 0) + ($attendanceRow['late'] ?? 0)),
                'attendance_rate' => $attendanceRow['rate'] ?? null,
                'absence_rate' => $attendanceRow['absence_rate'] ?? null,
                'students_flagged' => (int) ($attendanceRow['students_flagged'] ?? 0),
                'billed' => (float) ($finance->get($school->id)?->billed ?? 0),
                'collected' => (float) ($finance->get($school->id)?->collected ?? 0),
                'outstanding' => (float) ($finance->get($school->id)?->outstanding ?? 0),
                'sms_queued' => $queued,
                'sms_failed' => $failed,
            ];
        });

        $attendanceRecords = (int) $rows->sum('attendance_records');
        $attendancePresent = (int) $rows->sum('attendance_present');

        return view('platform.reports.index', [
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'totals' => [
                'schools' => $rows->count(),
                'active' => $schools->where('status', 'active')->count(),
                'students' => $rows->sum('students'),
                'teachers' => $rows->sum('teachers'),
                'attendance_records' => $attendanceRecords,
                'attendance_rate' => $attendanceRecords > 0
                    ? round($attendancePresent / $attendanceRecords * 100, 1)
                    : null,
                'students_flagged' => (int) $rows->sum('students_flagged'),
                'billed' => $rows->sum('billed'),
                'collected' => $rows->sum('collected'),
                'outstanding' => $rows->sum('outstanding'),
                'sms_queued' => $rows->sum('sms_queued'),
                'sms_failed' => $rows->sum('sms_failed'),
            ],
        ]);
    }

    public function comparison(Request $request, ComparativeAnalysisService $analysis): View
    {
        $data = $analysis->compareSchools($request->only([
            'school_id',
            'academic_year_name',
            'academic_term_name',
        ]));

        return view('platform.reports.comparison', $data);
    }

    public function predictions(RegressionService $regression): View
    {
        return view('platform.reports.predictions', $regression->multiSchoolForecasts());
    }

    protected function parseDate(mixed $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
