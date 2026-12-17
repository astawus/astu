<?php

namespace App\Http\Controllers;

use App\Models\LeaveRecord;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffAttendanceCorrection;
use App\Models\StaffAttendanceLock;
use App\Services\AccountProvisioner;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffController extends Controller
{
    public const ATTENDANCE_STATUSES = [
        'present' => 'Present',
        'late' => 'Late',
        'half_day' => 'Half day',
        'on_leave' => 'On leave',
        'absent' => 'Absent',
    ];

    public const LEAVE_TYPES = [
        'annual' => 'Annual leave',
        'sick' => 'Sick leave',
        'maternity' => 'Maternity leave',
        'paternity' => 'Paternity leave',
        'unpaid' => 'Unpaid leave',
        'study' => 'Study leave',
        'other' => 'Other',
    ];

    public const LEAVE_STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];

    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();

        $query = Staff::query();

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('employee_no', 'like', "%{$search}%")
                    ->orWhere('position', 'like', "%{$search}%");
            });
        }

        if ($department = $request->string('department')->toString()) {
            $query->where('department', $department);
        }

        return view('staff.index', [
            'staff' => $query->orderBy('first_name')->paginate(20)->withQueryString(),
            'departments' => Staff::query()->whereNotNull('department')->distinct()->orderBy('department')->pluck('department'),
            'stats' => [
                'total' => Staff::query()->count(),
                'active' => Staff::query()->where('status', 'active')->count(),
                'departments' => Staff::query()->whereNotNull('department')->distinct()->count('department'),
            ],
        ]);
    }

    public function store(Request $request, AccountProvisioner $provisioner): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:100'],
            'position' => ['required', 'string', 'max:100'],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time', 'contract', 'volunteer'])],
            'employment_date' => ['nullable', 'date'],
            'salary' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'status' => ['required', Rule::in(['active', 'inactive', 'suspended', 'terminated'])],
            'employee_no' => ['nullable', 'string', 'max:40'],
            'create_account' => ['nullable', 'boolean'],
            'role_slug' => ['nullable', Rule::in(['hr_officer', 'finance_officer', 'librarian', 'registrar', 'ict_admin', 'school_admin'])],
        ]);

        $employeeNo = ($data['employee_no'] ?? null) ?: $this->nextEmployeeNumber($schoolId);

        abort_if(
            Staff::query()->where('school_id', $schoolId)->where('employee_no', $employeeNo)->exists(),
            422,
            'That employee number is already in use.'
        );

        $createAccount = ! empty($data['create_account']);
        $roleSlug = $data['role_slug'] ?? null;

        unset($data['create_account'], $data['role_slug']);

        $staff = Staff::query()->create([
            ...$data,
            'school_id' => $schoolId,
            'employee_no' => $employeeNo,
        ]);

        $message = "Staff member {$staff->fullName()} added.";

        if ($createAccount) {
            if (! $roleSlug) {
                return redirect()->route('staff.index')->with('warning', $message.' Select a role next time to create a login account.');
            }

            $result = $provisioner->create($schoolId, $staff->fullName(), $roleSlug, strtolower($employeeNo), $staff->email, $staff->phone);
            $staff->update(['user_id' => $result['user']->id]);
            $message .= " Account created — username: {$result['user']->username}, temporary password: {$result['password']} (share securely).";
        }

        $this->audit('staff.created', $staff, "Staff member {$staff->fullName()} added");

        return redirect()->route('staff.index')->with('success', $message);
    }

    public function update(Request $request, Staff $staff): RedirectResponse
    {
        $this->ensureTenant($staff);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:100'],
            'position' => ['required', 'string', 'max:100'],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time', 'contract', 'volunteer'])],
            'employment_date' => ['nullable', 'date'],
            'salary' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'status' => ['required', Rule::in(['active', 'inactive', 'suspended', 'terminated'])],
            'employee_no' => ['required', 'string', 'max:40', Rule::unique('staff', 'employee_no')->where('school_id', $schoolId)->ignore($staff->id)],
        ]);

        $staff->update($data);
        $this->audit('staff.updated', $staff, "Staff member {$staff->fullName()} updated");

        return back()->with('success', 'Staff record updated.');
    }

    public function attendance(Request $request): View
    {
        $this->schoolId();

        $date = $this->resolveDate($request->query('date'));

        $staff = Staff::query()
            ->where('status', 'active')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $records = StaffAttendance::query()
            ->whereDate('date', $date)
            ->get()
            ->keyBy('staff_id');

        $lock = StaffAttendanceLock::query()
            ->whereDate('date', $date)
            ->with('lockedBy')
            ->first();

        $corrections = StaffAttendanceCorrection::query()
            ->whereIn('staff_attendance_id', $records->pluck('id'))
            ->with(['requestedBy', 'reviewedBy'])
            ->orderBy('id')
            ->get()
            ->keyBy('staff_attendance_id');

        $statusCounts = $records->countBy('status');

        return view('staff.attendance', [
            'date' => $date,
            'staff' => $staff,
            'records' => $records,
            'lock' => $lock,
            'corrections' => $corrections,
            'statuses' => self::ATTENDANCE_STATUSES,
            'stats' => [
                'active' => $staff->count(),
                'marked' => $records->count(),
                'present' => (int) (($statusCounts['present'] ?? 0) + ($statusCounts['late'] ?? 0)),
                'absent' => (int) ($statusCounts['absent'] ?? 0),
                'on_leave' => (int) ($statusCounts['on_leave'] ?? 0),
            ],
        ]);
    }

    public function storeAttendance(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'statuses' => ['required', 'array', 'min:1'],
            'statuses.*' => ['required', Rule::in(array_keys(self::ATTENDANCE_STATUSES))],
            'remarks' => ['nullable', 'array'],
            'remarks.*' => ['nullable', 'string', 'max:255'],
        ]);

        $date = Carbon::parse($data['date'])->toDateString();

        abort_if(
            StaffAttendanceLock::query()->whereDate('date', $date)->exists(),
            423,
            'This staff attendance register is locked. Submit a correction request instead.'
        );

        $staffIds = array_map('intval', array_keys($data['statuses']));

        $staff = Staff::query()
            ->where('status', 'active')
            ->whereIn('id', $staffIds)
            ->get()
            ->keyBy('id');

        abort_if(
            $staff->count() !== count($staffIds),
            422,
            'One or more selected staff members are invalid or inactive.'
        );

        DB::transaction(function () use ($data, $date, $schoolId) {
            foreach ($data['statuses'] as $staffId => $status) {
                $record = StaffAttendance::query()
                    ->where('staff_id', (int) $staffId)
                    ->whereDate('date', $date)
                    ->first();

                $attributes = [
                    'school_id' => $schoolId,
                    'status' => $status,
                    'remarks' => trim((string) ($data['remarks'][$staffId] ?? '')) ?: null,
                ];

                if ($record) {
                    $record->update($attributes);
                } else {
                    StaffAttendance::query()->create([
                        ...$attributes,
                        'staff_id' => (int) $staffId,
                        'date' => $date,
                    ]);
                }
            }
        });

        $this->audit(
            'staff.attendance_marked',
            null,
            "Staff attendance marked for {$date} ({$staff->count()} staff)"
        );

        return redirect()
            ->route('staff.attendance.index', ['date' => $date])
            ->with('success', "Staff attendance saved for {$date}.");
    }

    public function lockAttendance(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $date = Carbon::parse($data['date'])->toDateString();

        abort_if(
            StaffAttendanceLock::query()->whereDate('date', $date)->exists(),
            422,
            'This staff attendance register is already locked.'
        );

        abort_unless(
            StaffAttendance::query()->whereDate('date', $date)->exists(),
            422,
            'Mark at least one staff member before locking this register.'
        );

        $lock = StaffAttendanceLock::query()->create([
            'school_id' => $schoolId,
            'date' => $date,
            'locked_by' => $request->user()->id,
            'locked_at' => now(),
        ]);

        $this->audit('staff.attendance_locked', $lock, "Staff attendance register locked for {$date}");

        return redirect()
            ->route('staff.attendance.index', ['date' => $date])
            ->with('success', "Staff attendance register locked for {$date}. Further changes require an approved correction.");
    }

    public function attendanceCorrections(Request $request): View
    {
        $this->schoolId();

        $status = $request->string('status')->toString() ?: 'pending';

        $corrections = StaffAttendanceCorrection::query()
            ->with(['record.staff', 'requestedBy', 'reviewedBy'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('staff.attendance-corrections', [
            'corrections' => $corrections,
            'status' => $status,
            'statuses' => self::ATTENDANCE_STATUSES,
        ]);
    }

    public function requestAttendanceCorrection(Request $request, StaffAttendance $record): RedirectResponse
    {
        $this->ensureTenant($record);

        $data = $request->validate([
            'new_status' => ['required', Rule::in(array_keys(self::ATTENDANCE_STATUSES))],
            'new_remarks' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $date = $record->date->toDateString();

        abort_unless(
            StaffAttendanceLock::query()->whereDate('date', $date)->exists(),
            422,
            'Only locked staff attendance registers require correction requests.'
        );

        abort_if(
            StaffAttendanceCorrection::query()
                ->where('staff_attendance_id', $record->id)
                ->where('status', 'pending')
                ->exists(),
            422,
            'A pending correction already exists for this record.'
        );

        $newRemarks = trim((string) ($data['new_remarks'] ?? '')) ?: null;

        abort_if(
            $data['new_status'] === $record->status && $newRemarks === $record->remarks,
            422,
            'Choose a status or remark that differs from the current record.'
        );

        $correction = StaffAttendanceCorrection::query()->create([
            'school_id' => $record->school_id,
            'staff_attendance_id' => $record->id,
            'old_status' => $record->status,
            'new_status' => $data['new_status'],
            'old_remarks' => $record->remarks,
            'new_remarks' => $newRemarks,
            'reason' => $data['reason'],
            'requested_by' => $request->user()->id,
            'status' => 'pending',
        ]);

        $record->loadMissing('staff');
        $this->audit(
            'staff.attendance_correction_requested',
            $correction,
            "Staff attendance correction requested for {$record->staff?->fullName()} on {$date}"
        );

        return back()->with('success', 'Correction request submitted for review.');
    }

    public function reviewAttendanceCorrection(Request $request, StaffAttendanceCorrection $correction): RedirectResponse
    {
        $this->ensureTenant($correction);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_remarks' => ['nullable', 'string', 'max:500'],
        ]);

        abort_unless($correction->status === 'pending', 422, 'This correction has already been reviewed.');

        DB::transaction(function () use ($correction, $data, $request) {
            $correction->update([
                'status' => $data['decision'],
                'reviewed_by' => $request->user()->id,
                'review_remarks' => trim((string) ($data['review_remarks'] ?? '')) ?: null,
                'reviewed_at' => now(),
            ]);

            if ($data['decision'] === 'approved') {
                $record = StaffAttendance::query()->findOrFail($correction->staff_attendance_id);
                $record->update([
                    'status' => $correction->new_status,
                    'remarks' => $correction->new_remarks,
                ]);
            }
        });

        $this->audit('staff.attendance_correction_reviewed', $correction, "Staff attendance correction {$data['decision']}");

        return back()->with('success', 'Correction '.$data['decision'].'.');
    }

    public function leave(Request $request): View
    {
        $this->schoolId();

        $status = $request->string('status')->toString();

        $records = LeaveRecord::query()
            ->with(['staff', 'approver'])
            ->when(
                in_array($status, self::LEAVE_STATUSES, true),
                fn ($q) => $q->where('status', $status)
            )
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('staff.leave', [
            'records' => $records,
            'status' => in_array($status, self::LEAVE_STATUSES, true) ? $status : '',
            'statuses' => self::LEAVE_STATUSES,
            'types' => self::LEAVE_TYPES,
            'staff' => Staff::query()->where('status', 'active')->orderBy('first_name')->get(),
            'stats' => [
                'pending' => LeaveRecord::query()->where('status', 'pending')->count(),
                'approved' => LeaveRecord::query()->where('status', 'approved')->count(),
                'rejected' => LeaveRecord::query()->where('status', 'rejected')->count(),
                'on_leave_today' => LeaveRecord::query()
                    ->where('status', 'approved')
                    ->whereDate('start_date', '<=', today())
                    ->whereDate('end_date', '>=', today())
                    ->count(),
            ],
        ]);
    }

    public function storeLeave(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'staff_id' => ['required', Rule::exists('staff', 'id')->where('school_id', $schoolId)],
            'type' => ['required', Rule::in(array_keys(self::LEAVE_TYPES))],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $leave = LeaveRecord::query()->create([
            ...$data,
            'school_id' => $schoolId,
            'status' => 'pending',
        ]);

        $this->audit(
            'staff.leave_requested',
            $leave,
            "Leave request ({$leave->type}) recorded for {$leave->staff?->fullName()}"
        );

        return redirect()->route('staff.leave.index')->with('success', 'Leave request recorded and awaiting review.');
    }

    public function reviewLeave(Request $request, LeaveRecord $leaveRecord): RedirectResponse
    {
        $this->ensureTenant($leaveRecord);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
        ]);

        abort_unless($leaveRecord->status === 'pending', 422, 'Only pending leave requests can be reviewed.');

        $leaveRecord->load('staff');
        $markResult = ['marked' => 0, 'skipped_locked' => 0];

        DB::transaction(function () use ($data, $leaveRecord, $request, &$markResult) {
            $leaveRecord->update([
                'status' => $data['decision'],
                'approved_by' => $data['decision'] === 'approved' ? $request->user()->id : null,
            ]);

            if ($data['decision'] === 'approved') {
                $markResult = $this->markLeaveAttendance($leaveRecord);
            }
        });

        $markedDays = $markResult['marked'];
        $skippedLockedDays = $markResult['skipped_locked'];
        $description = "Leave request {$data['decision']} for {$leaveRecord->staff?->fullName()}";

        if ($markedDays > 0) {
            $description .= " ({$markedDays} attendance day(s) auto-marked as on leave)";
        }

        if ($skippedLockedDays > 0) {
            $description .= " ({$skippedLockedDays} locked day(s) skipped)";
        }

        $this->audit('staff.leave_reviewed', $leaveRecord, $description);

        $message = $data['decision'] === 'approved'
            ? "Leave request approved. Staff attendance was auto-marked as on leave for {$markedDays} day(s)."
            : 'Leave request rejected.';

        if ($data['decision'] === 'approved' && $skippedLockedDays > 0) {
            $message .= " {$skippedLockedDays} locked date(s) were skipped — request a correction instead.";
        }

        return back()->with('success', $message);
    }

    /**
     * Mark every unlocked date in an approved leave range as on_leave for the staff member,
     * updating any existing register rows for those dates.
     *
     * @return array{marked: int, skipped_locked: int}
     */
    protected function markLeaveAttendance(LeaveRecord $leaveRecord): array
    {
        $remarks = 'Approved '.$leaveRecord->type.' leave (auto-marked)';
        $cursor = $leaveRecord->start_date->copy()->startOfDay();
        $end = $leaveRecord->end_date->copy()->startOfDay();
        $marked = 0;
        $skippedLocked = 0;

        while ($cursor->lte($end)) {
            $date = $cursor->toDateString();

            if (StaffAttendanceLock::withoutGlobalScopes()
                ->where('school_id', $leaveRecord->school_id)
                ->whereDate('date', $date)
                ->exists()) {
                $skippedLocked++;
                $cursor->addDay();

                continue;
            }

            $record = StaffAttendance::query()
                ->where('school_id', $leaveRecord->school_id)
                ->where('staff_id', $leaveRecord->staff_id)
                ->whereDate('date', $date)
                ->first();

            if (! $record) {
                StaffAttendance::query()->create([
                    'school_id' => $leaveRecord->school_id,
                    'staff_id' => $leaveRecord->staff_id,
                    'date' => $date,
                    'status' => 'on_leave',
                    'remarks' => $remarks,
                ]);
            } elseif ($record->status !== 'on_leave' || $record->remarks !== $remarks) {
                $record->update([
                    'status' => 'on_leave',
                    'remarks' => $remarks,
                ]);
            }

            $marked++;
            $cursor->addDay();
        }

        return ['marked' => $marked, 'skipped_locked' => $skippedLocked];
    }

    protected function resolveDate(mixed $value): string
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $parsed = Carbon::createFromFormat('Y-m-d', $value);

            if ($parsed && $parsed->format('Y-m-d') === $value) {
                return $value;
            }
        }

        return today()->toDateString();
    }

    protected function nextEmployeeNumber(int $schoolId): string
    {
        $sequence = Staff::query()->where('school_id', $schoolId)->count() + 1;

        do {
            $candidate = 'STF-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
            $sequence++;
        } while (Staff::query()->where('school_id', $schoolId)->where('employee_no', $candidate)->exists());

        return $candidate;
    }
}
