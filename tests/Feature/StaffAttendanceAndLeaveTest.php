<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\LeaveRecord;
use App\Models\Permission;
use App\Models\Role;
use App\Models\School;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffAttendanceCorrection;
use App\Models\StaffAttendanceLock;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StaffAttendanceAndLeaveTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function makeStaff(School $school, array $attributes = []): Staff
    {
        return Staff::query()->create(array_merge([
            'school_id' => $school->id,
            'employee_no' => 'STF-'.fake()->unique()->numerify('####'),
            'first_name' => fake()->firstName(),
            'middle_name' => null,
            'last_name' => fake()->lastName(),
            'position' => 'Accountant',
            'employment_type' => 'full_time',
            'status' => 'active',
        ], $attributes));
    }

    public function test_hr_officer_marks_and_updates_daily_staff_attendance(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $hr = $this->userWithRole($school, 'hr_officer');
        $mathematics = $this->makeStaff($school, [
            'first_name' => 'Dawit',
            'last_name' => 'Bekele',
            'department' => 'Finance',
        ]);
        $librarian = $this->makeStaff($school, [
            'first_name' => 'Marta',
            'last_name' => 'Alemu',
            'department' => 'Library',
        ]);
        $former = $this->makeStaff($school, [
            'first_name' => 'Former',
            'last_name' => 'Employee',
            'status' => 'terminated',
        ]);

        $this->actingAs($hr)
            ->get(route('staff.attendance.index'))
            ->assertOk()
            ->assertSee('Dawit Bekele')
            ->assertSee('Marta Alemu')
            ->assertDontSee('Former Employee');

        $this->actingAs($hr)
            ->post(route('staff.attendance.store'), [
                'date' => today()->toDateString(),
                'statuses' => [
                    $mathematics->id => 'present',
                    $librarian->id => 'on_leave',
                ],
                'remarks' => [
                    $mathematics->id => 'Arrived early',
                    $librarian->id => 'Approved leave',
                ],
            ])
            ->assertRedirect(route('staff.attendance.index', ['date' => today()->toDateString()]))
            ->assertSessionHas('success');

        $this->assertSame(2, StaffAttendance::query()->count());
        $this->assertDatabaseHas('staff_attendance', [
            'staff_id' => $mathematics->id,
            'status' => 'present',
            'remarks' => 'Arrived early',
        ]);

        // Re-saving the same date updates existing rows instead of duplicating them.
        $this->actingAs($hr)
            ->post(route('staff.attendance.store'), [
                'date' => today()->toDateString(),
                'statuses' => [
                    $mathematics->id => 'late',
                    $librarian->id => 'present',
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, StaffAttendance::query()->count());
        $this->assertDatabaseHas('staff_attendance', [
            'staff_id' => $mathematics->id,
            'status' => 'late',
            'remarks' => null,
        ]);

        $this->actingAs($hr)
            ->get(route('staff.attendance.index', ['date' => today()->toDateString()]))
            ->assertOk()
            ->assertSee('Late');

        // Inactive staff cannot be marked.
        $this->actingAs($hr)
            ->post(route('staff.attendance.store'), [
                'date' => today()->toDateString(),
                'statuses' => [$former->id => 'present'],
            ])
            ->assertStatus(422);

        // Future dates are rejected.
        $this->actingAs($hr)
            ->post(route('staff.attendance.store'), [
                'date' => today()->addDay()->toDateString(),
                'statuses' => [$mathematics->id => 'present'],
            ])
            ->assertSessionHasErrors('date');

        // Another school's staff cannot be marked.
        $otherSchool = School::factory()->create();
        $otherStaff = $this->makeStaff($otherSchool);
        $this->actingAs($hr)
            ->post(route('staff.attendance.store'), [
                'date' => today()->toDateString(),
                'statuses' => [$otherStaff->id => 'present'],
            ])
            ->assertStatus(422);

        // Invalid calendar query dates fall back to today.
        $this->actingAs($hr)
            ->get(route('staff.attendance.index', ['date' => 'not-a-date']))
            ->assertOk();
    }

    public function test_leave_requests_are_recorded_reviewed_and_scoped_to_the_school(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $hr = $this->userWithRole($school, 'hr_officer');
        $staff = $this->makeStaff($school, ['first_name' => 'Selam', 'last_name' => 'Kebede']);

        $this->actingAs($hr)
            ->get(route('staff.leave.index'))
            ->assertOk()
            ->assertSee('No leave records found');

        $this->actingAs($hr)
            ->post(route('staff.leave.store'), [
                'staff_id' => $staff->id,
                'type' => 'annual',
                'start_date' => today()->toDateString(),
                'end_date' => today()->addDays(2)->toDateString(),
                'reason' => 'Family event',
            ])
            ->assertRedirect(route('staff.leave.index'))
            ->assertSessionHas('success');

        $leave = LeaveRecord::query()->firstOrFail();
        $this->assertSame('pending', $leave->status);
        $this->assertSame($school->id, $leave->school_id);
        $this->assertNull($leave->approved_by);
        $this->assertSame(3, $leave->days());

        // End date must not precede start date.
        $this->actingAs($hr)
            ->post(route('staff.leave.store'), [
                'staff_id' => $staff->id,
                'type' => 'sick',
                'start_date' => today()->addDays(2)->toDateString(),
                'end_date' => today()->toDateString(),
            ])
            ->assertSessionHasErrors('end_date');

        // Staff from another school are rejected by validation.
        $otherSchool = School::factory()->create();
        $otherStaff = $this->makeStaff($otherSchool);
        $this->actingAs($hr)
            ->post(route('staff.leave.store'), [
                'staff_id' => $otherStaff->id,
                'type' => 'sick',
                'start_date' => today()->toDateString(),
                'end_date' => today()->toDateString(),
            ])
            ->assertSessionHasErrors('staff_id');

        $this->actingAs($hr)
            ->get(route('staff.leave.index'))
            ->assertOk()
            ->assertSee('Selam Kebede')
            ->assertSee('Pending');

        $this->actingAs($hr)
            ->post(route('staff.leave.review', $leave), ['decision' => 'approved'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $leave->refresh();
        $this->assertSame('approved', $leave->status);
        $this->assertSame($hr->id, $leave->approved_by);

        // Decided requests cannot be reviewed again.
        $this->actingAs($hr)
            ->post(route('staff.leave.review', $leave), ['decision' => 'rejected'])
            ->assertStatus(422);

        // Second request rejected by another reviewer.
        $second = LeaveRecord::query()->create([
            'school_id' => $school->id,
            'staff_id' => $staff->id,
            'type' => 'unpaid',
            'start_date' => today()->addDays(10)->toDateString(),
            'end_date' => today()->addDays(11)->toDateString(),
            'status' => 'pending',
        ]);

        $this->actingAs($hr)
            ->post(route('staff.leave.review', $second), ['decision' => 'rejected'])
            ->assertRedirect();

        $second->refresh();
        $this->assertSame('rejected', $second->status);
        $this->assertNull($second->approved_by);

        // A staff member from another school cannot see or review this request.
        $otherHr = $this->userWithRole($otherSchool, 'hr_officer');
        $this->actingAs($otherHr)
            ->get(route('staff.leave.index'))
            ->assertOk()
            ->assertDontSee('Selam Kebede');

        $this->actingAs($otherHr)
            ->post(route('staff.leave.review', $second), ['decision' => 'approved'])
            ->assertNotFound();

        $this->actingAs($hr)
            ->get(route('staff.leave.index', ['status' => 'rejected']))
            ->assertOk()
            ->assertSee('Rejected');

        $this->actingAs($hr)
            ->get(route('staff.leave.index', ['status' => 'approved']))
            ->assertOk()
            ->assertSee('Selam Kebede');
    }

    public function test_staff_attendance_and_leave_require_staff_permissions(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher');

        $this->actingAs($teacher)->get(route('staff.attendance.index'))->assertForbidden();
        $this->actingAs($teacher)->post(route('staff.attendance.store'), [
            'date' => today()->toDateString(),
            'statuses' => [1 => 'present'],
        ])->assertForbidden();
        $this->actingAs($teacher)->get(route('staff.leave.index'))->assertForbidden();
        $this->actingAs($teacher)->post(route('staff.leave.store'), [])->assertForbidden();

        // A view-only role can open the pages but cannot mutate records.
        $viewerRole = Role::query()->create([
            'name' => 'Staff Viewer',
            'slug' => 'staff_viewer',
            'scope' => 'school',
            'is_system' => false,
        ]);
        $viewerRole->permissions()->sync(
            Permission::query()->whereIn('slug', ['staff.view'])->pluck('id')
        );

        $viewer = User::factory()->forSchool($school)->create();
        $viewer->roles()->attach($viewerRole->id, ['school_id' => $school->id]);

        $this->makeStaff($school, ['first_name' => 'Viewer', 'last_name' => 'Visible']);

        $this->actingAs($viewer)
            ->get(route('staff.attendance.index'))
            ->assertOk()
            ->assertSee('Viewer Visible');

        $this->actingAs($viewer)
            ->post(route('staff.attendance.store'), [
                'date' => today()->toDateString(),
                'statuses' => [1 => 'present'],
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->get(route('staff.leave.index'))
            ->assertOk();

        $this->actingAs($viewer)
            ->post(route('staff.leave.store'), [])
            ->assertForbidden();
    }

    public function test_approved_leave_auto_marks_staff_attendance_for_the_range_without_touching_other_records(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $hr = $this->userWithRole($school, 'hr_officer');

        $onLeave = $this->makeStaff($school, ['first_name' => 'Hana', 'last_name' => 'Tesfaye']);
        $colleague = $this->makeStaff($school, ['first_name' => 'Yonas', 'last_name' => 'Abebe']);
        $otherStaff = $this->makeStaff($otherSchool, ['first_name' => 'Other', 'last_name' => 'School']);

        $start = today()->toDateString();
        $second = today()->addDay()->toDateString();
        $third = today()->addDays(2)->toDateString();

        StaffAttendance::query()->create([
            'school_id' => $school->id,
            'staff_id' => $onLeave->id,
            'date' => $start,
            'status' => 'present',
            'remarks' => 'Marked before leave approval',
        ]);
        StaffAttendance::query()->create([
            'school_id' => $school->id,
            'staff_id' => $colleague->id,
            'date' => $start,
            'status' => 'present',
        ]);
        StaffAttendance::query()->create([
            'school_id' => $otherSchool->id,
            'staff_id' => $otherStaff->id,
            'date' => $start,
            'status' => 'present',
        ]);

        $leave = LeaveRecord::query()->create([
            'school_id' => $school->id,
            'staff_id' => $onLeave->id,
            'type' => 'sick',
            'start_date' => $start,
            'end_date' => $third,
            'reason' => 'Medical recovery',
            'status' => 'pending',
        ]);

        // Pending leave does not affect attendance.
        $this->assertSame(3, StaffAttendance::query()->withoutGlobalScopes()->count());

        $this->actingAs($hr)
            ->post(route('staff.leave.review', $leave), ['decision' => 'approved'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Leave request approved. Staff attendance was auto-marked as on leave for 3 day(s).');

        $leave->refresh();
        $this->assertSame('approved', $leave->status);
        $this->assertSame($hr->id, $leave->approved_by);

        $rows = StaffAttendance::query()
            ->withoutGlobalScopes()
            ->where('staff_id', $onLeave->id)
            ->orderBy('date')
            ->get();

        $this->assertCount(3, $rows);
        $this->assertSame([$start, $second, $third], $rows->map(fn ($row) => $row->date->toDateString())->all());
        $this->assertSame(['on_leave', 'on_leave', 'on_leave'], $rows->pluck('status')->all());
        $this->assertSame([
            'Approved sick leave (auto-marked)',
            'Approved sick leave (auto-marked)',
            'Approved sick leave (auto-marked)',
        ], $rows->pluck('remarks')->all());
        $this->assertSame(
            1,
            StaffAttendance::query()
                ->withoutGlobalScopes()
                ->where('staff_id', $onLeave->id)
                ->whereDate('date', $start)
                ->count()
        );

        // Colleague and other-school rows are unchanged.
        $colleagueRow = StaffAttendance::query()
            ->withoutGlobalScopes()
            ->where('staff_id', $colleague->id)
            ->firstOrFail();
        $this->assertSame('present', $colleagueRow->status);
        $this->assertNull($colleagueRow->remarks);
        $otherRow = StaffAttendance::query()
            ->withoutGlobalScopes()
            ->where('staff_id', $otherStaff->id)
            ->firstOrFail();
        $this->assertSame('present', $otherRow->status);

        $this->actingAs($hr)
            ->get(route('staff.attendance.index', ['date' => $second]))
            ->assertOk()
            ->assertSee('Approved sick leave (auto-marked)');

        // Overlapping approved leave updates the same date instead of duplicating rows.
        $overlap = LeaveRecord::query()->create([
            'school_id' => $school->id,
            'staff_id' => $onLeave->id,
            'type' => 'annual',
            'start_date' => $second,
            'end_date' => $second,
            'status' => 'pending',
        ]);

        $this->actingAs($hr)
            ->post(route('staff.leave.review', $overlap), ['decision' => 'approved'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(
            3,
            StaffAttendance::query()->withoutGlobalScopes()->where('staff_id', $onLeave->id)->count()
        );
        $overlapRow = StaffAttendance::query()
            ->withoutGlobalScopes()
            ->where('staff_id', $onLeave->id)
            ->whereDate('date', $second)
            ->firstOrFail();
        $this->assertSame('on_leave', $overlapRow->status);
        $this->assertSame('Approved annual leave (auto-marked)', $overlapRow->remarks);

        // Rejected leave creates no attendance rows.
        $rejected = LeaveRecord::query()->create([
            'school_id' => $school->id,
            'staff_id' => $colleague->id,
            'type' => 'unpaid',
            'start_date' => today()->addDays(5)->toDateString(),
            'end_date' => today()->addDays(6)->toDateString(),
            'status' => 'pending',
        ]);

        $this->actingAs($hr)
            ->post(route('staff.leave.review', $rejected), ['decision' => 'rejected'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Leave request rejected.');

        $this->assertSame(
            0,
            StaffAttendance::query()
                ->withoutGlobalScopes()
                ->where('staff_id', $colleague->id)
                ->whereDate('date', '>=', today()->addDays(5)->toDateString())
                ->count()
        );

        $audit = AuditLog::query()
            ->where('action', 'staff.leave_reviewed')
            ->where('description', 'like', '%auto-marked%')
            ->latest('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('attendance day(s) auto-marked as on leave', $audit->description);
    }

    public function test_locked_staff_attendance_register_blocks_edits_and_supports_reviewed_corrections(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $hr = $this->userWithRole($school, 'hr_officer');
        $principal = $this->userWithRole($school, 'principal');
        $teacher = $this->userWithRole($school, 'teacher');
        $lecturer = $this->makeStaff($school, ['first_name' => 'Liya', 'last_name' => 'Mekonnen']);
        $accountant = $this->makeStaff($school, ['first_name' => 'Tariku', 'last_name' => 'Desta']);
        $date = today()->toDateString();

        // A register with no marked staff cannot be locked.
        $this->actingAs($hr)
            ->post(route('staff.attendance.lock'), ['date' => $date])
            ->assertStatus(422);

        $this->actingAs($hr)
            ->post(route('staff.attendance.store'), [
                'date' => $date,
                'statuses' => [
                    $lecturer->id => 'present',
                    $accountant->id => 'late',
                ],
                'remarks' => [$lecturer->id => 'On time'],
            ])
            ->assertRedirect();

        // Teachers cannot lock or correct staff attendance.
        $this->actingAs($teacher)->post(route('staff.attendance.lock'), ['date' => $date])->assertForbidden();
        $this->actingAs($teacher)->get(route('staff.attendance.corrections'))->assertForbidden();

        $this->actingAs($hr)
            ->post(route('staff.attendance.lock'), ['date' => $date])
            ->assertRedirect(route('staff.attendance.index', ['date' => $date]))
            ->assertSessionHas('success');

        $lock = StaffAttendanceLock::query()->whereDate('date', $date)->firstOrFail();
        $this->assertSame($hr->id, $lock->locked_by);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'staff.attendance_locked',
            'school_id' => $school->id,
            'model_id' => $lock->id,
        ]);

        // Re-locking and direct edits are rejected once the register is locked.
        $this->actingAs($hr)
            ->post(route('staff.attendance.lock'), ['date' => $date])
            ->assertStatus(422);

        $this->actingAs($hr)
            ->post(route('staff.attendance.store'), [
                'date' => $date,
                'statuses' => [$lecturer->id => 'absent'],
            ])
            ->assertStatus(423);

        $this->actingAs($hr)
            ->get(route('staff.attendance.index', ['date' => $date]))
            ->assertOk()
            ->assertSee('is locked')
            ->assertSee('Locked');

        $record = StaffAttendance::query()->where('staff_id', $lecturer->id)->firstOrFail();
        $this->assertSame('present', $record->status);

        // Correction requests on an unlocked date are not accepted.
        $unlockedRecord = StaffAttendance::query()->create([
            'school_id' => $school->id,
            'staff_id' => $lecturer->id,
            'date' => today()->subDay()->toDateString(),
            'status' => 'present',
        ]);
        $this->actingAs($hr)
            ->post(route('staff.attendance.corrections.store', $unlockedRecord), [
                'new_status' => 'absent',
                'reason' => 'Not locked yet',
            ])
            ->assertStatus(422);

        // A correction request must actually change the status or remarks.
        $this->actingAs($hr)
            ->post(route('staff.attendance.corrections.store', $record), [
                'new_status' => 'present',
                'new_remarks' => 'On time',
                'reason' => 'No change',
            ])
            ->assertStatus(422);

        $this->actingAs($hr)
            ->post(route('staff.attendance.corrections.store', $record), [
                'new_status' => 'absent',
                'new_remarks' => 'Did not report',
                'reason' => 'Sign-in sheet shows no arrival',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $correction = StaffAttendanceCorrection::query()->firstOrFail();
        $this->assertSame('pending', $correction->status);
        $this->assertSame('present', $correction->old_status);
        $this->assertSame('absent', $correction->new_status);
        $this->assertSame($hr->id, $correction->requested_by);

        // Duplicate pending correction is rejected.
        $this->actingAs($hr)
            ->post(route('staff.attendance.corrections.store', $record), [
                'new_status' => 'late',
                'reason' => 'Second request',
            ])
            ->assertStatus(422);

        // The requester cannot approve their own correction without the approval permission.
        $this->actingAs($hr)
            ->post(route('staff.attendance.corrections.review', $correction), ['decision' => 'approved'])
            ->assertForbidden();

        // Another school cannot see or review this correction.
        $otherPrincipal = $this->userWithRole($otherSchool, 'principal');
        $this->actingAs($otherPrincipal)
            ->get(route('staff.attendance.corrections'))
            ->assertOk()
            ->assertDontSee('Liya Mekonnen');
        $this->actingAs($otherPrincipal)
            ->post(route('staff.attendance.corrections.review', $correction), ['decision' => 'approved'])
            ->assertNotFound();

        $this->actingAs($principal)
            ->get(route('staff.attendance.corrections'))
            ->assertOk()
            ->assertSee('Liya Mekonnen')
            ->assertSee('Pending');

        $this->actingAs($principal)
            ->post(route('staff.attendance.corrections.review', $correction), [
                'decision' => 'approved',
                'review_remarks' => 'Verified with attendance sheet',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $correction->refresh();
        $record->refresh();
        $this->assertSame('approved', $correction->status);
        $this->assertSame($principal->id, $correction->reviewed_by);
        $this->assertNotNull($correction->reviewed_at);
        $this->assertSame('Verified with attendance sheet', $correction->review_remarks);
        $this->assertSame('absent', $record->status);
        $this->assertSame('Did not report', $record->remarks);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'staff.attendance_correction_requested',
            'school_id' => $school->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'staff.attendance_correction_reviewed',
            'school_id' => $school->id,
            'model_id' => $correction->id,
        ]);

        // Reviewed corrections cannot be reviewed again.
        $this->actingAs($principal)
            ->post(route('staff.attendance.corrections.review', $correction), ['decision' => 'rejected'])
            ->assertStatus(422);

        // A rejected correction leaves the recorded attendance unchanged.
        $secondRecord = StaffAttendance::query()->where('staff_id', $accountant->id)->firstOrFail();
        $this->actingAs($hr)
            ->post(route('staff.attendance.corrections.store', $secondRecord), [
                'new_status' => 'present',
                'reason' => 'Claimed he arrived on time',
            ])
            ->assertRedirect();
        $rejected = StaffAttendanceCorrection::query()->where('id', '!=', $correction->id)->firstOrFail();

        $this->actingAs($principal)
            ->post(route('staff.attendance.corrections.review', $rejected), [
                'decision' => 'rejected',
                'review_remarks' => 'Insufficient evidence',
            ])
            ->assertRedirect();

        $rejected->refresh();
        $secondRecord->refresh();
        $this->assertSame('rejected', $rejected->status);
        $this->assertSame('late', $secondRecord->status);
    }

    public function test_approved_leave_skips_locked_staff_attendance_dates(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $hr = $this->userWithRole($school, 'hr_officer');
        $staff = $this->makeStaff($school, ['first_name' => 'Meron', 'last_name' => 'Hailu']);
        $today = today()->toDateString();
        $tomorrow = today()->addDay()->toDateString();

        $existing = StaffAttendance::query()->create([
            'school_id' => $school->id,
            'staff_id' => $staff->id,
            'date' => $today,
            'status' => 'present',
            'remarks' => 'Already signed in',
        ]);

        $this->actingAs($hr)
            ->post(route('staff.attendance.lock'), ['date' => $today])
            ->assertRedirect();

        $leave = LeaveRecord::query()->create([
            'school_id' => $school->id,
            'staff_id' => $staff->id,
            'type' => 'sick',
            'start_date' => $today,
            'end_date' => $tomorrow,
            'status' => 'pending',
        ]);

        $this->actingAs($hr)
            ->post(route('staff.leave.review', $leave), ['decision' => 'approved'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $existing->refresh();
        $this->assertSame('present', $existing->status);
        $this->assertSame('Already signed in', $existing->remarks);

        $tomorrowRow = StaffAttendance::query()
            ->where('staff_id', $staff->id)
            ->whereDate('date', $tomorrow)
            ->firstOrFail();
        $this->assertSame('on_leave', $tomorrowRow->status);

        $audit = AuditLog::query()
            ->where('action', 'staff.leave_reviewed')
            ->where('model_id', $leave->id)
            ->firstOrFail();
        $this->assertStringContainsString('locked day(s) skipped', $audit->description);
    }
}
