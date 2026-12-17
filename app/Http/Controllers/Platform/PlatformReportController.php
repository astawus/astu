<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Invoice;
use App\Models\NotificationOutbox;
use App\Models\School;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlatformReportController extends Controller
{
    public function index(Request $request): View
    {
        $schools = School::query()
            ->withCount([
                'students' => fn ($q) => $q->where('status', 'active'),
                'teachers' => fn ($q) => $q->where('status', 'active'),
            ])
            ->orderBy('name')
            ->get();

        $attendance = AttendanceRecord::withoutGlobalScopes()
            ->selectRaw('school_id, status, COUNT(*) as total')
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('school_id', 'status')
            ->get()
            ->groupBy('school_id');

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
            $records = $attendance->get($school->id, collect());
            $total = (int) $records->sum('total');
            $present = (int) $records->whereIn('status', ['present', 'late'])->sum('total');

            $schoolSms = $sms->get($school->id, collect());
            $queued = (int) $schoolSms->whereIn('status', ['queued', 'processing', 'pending_configuration'])->sum('total');
            $failed = (int) $schoolSms->where('status', 'failed')->sum('total');

            return [
                'school' => $school,
                'students' => $school->students_count,
                'teachers' => $school->teachers_count,
                'attendance_rate' => $total > 0 ? round($present / $total * 100, 1) : null,
                'billed' => (float) ($finance->get($school->id)?->billed ?? 0),
                'collected' => (float) ($finance->get($school->id)?->collected ?? 0),
                'outstanding' => (float) ($finance->get($school->id)?->outstanding ?? 0),
                'sms_queued' => $queued,
                'sms_failed' => $failed,
            ];
        });

        return view('platform.reports.index', [
            'rows' => $rows,
            'totals' => [
                'schools' => $rows->count(),
                'active' => $schools->where('status', 'active')->count(),
                'students' => $rows->sum('students'),
                'teachers' => $rows->sum('teachers'),
                'billed' => $rows->sum('billed'),
                'collected' => $rows->sum('collected'),
                'outstanding' => $rows->sum('outstanding'),
                'sms_queued' => $rows->sum('sms_queued'),
                'sms_failed' => $rows->sum('sms_failed'),
            ],
        ]);
    }
}
