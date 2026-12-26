<?php

namespace Tests\Feature;

use App\Jobs\SendSmsJob;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceSyncSubmission;
use App\Models\AuditLog;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\NotificationOutbox;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceOfflineSyncTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @param  array{year: AcademicYear, grade: GradeLevel, section: Section, subject: Subject, term: AcademicTerm}  $structure
     * @return array{0: User, 1: Teacher}
     */
    private function assignedTeacher(School $school, array $structure): array
    {
        $user = $this->userWithRole($school, 'teacher');
        $teacher = Teacher::factory()->create([
            'school_id' => $school->id,
            'user_id' => $user->id,
        ]);

        TeacherAssignment::query()->create([
            'school_id' => $school->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $structure['subject']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'academic_year_id' => $structure['year']->id,
        ]);

        return [$user, $teacher];
    }

    public function test_offline_sync_creates_register_once_and_replays_idempotently(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        [$user, $teacher] = $this->assignedTeacher($school, $structure);

        Sanctum::actingAs($user, ['api']);

        $payload = [
            'idempotency_key' => 'offline-create-001',
            'base_revision' => 0,
            'base_session_id' => null,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'remarks' => [$student->id => 'Arrived on time'],
            'statuses' => [$student->id => 'present'],
        ];

        $first = $this->postJson('/api/v1/attendance/sync', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'applied')
            ->assertJsonPath('data.replayed', false)
            ->assertJsonPath('data.created', true)
            ->assertJsonPath('data.idempotency_key', 'offline-create-001')
            ->assertJsonPath('data.alerts.queued', 0)
            ->assertJsonPath('data.session.revision', 1)
            ->assertJsonPath('data.session.teacher.id', $teacher->id)
            ->assertJsonPath('data.session.records.0.status', 'present')
            ->assertJsonPath('data.session.records.0.remarks', 'Arrived on time');

        $sessionId = (int) $first->json('data.session.id');
        $session = AttendanceSession::query()->findOrFail($sessionId);

        $this->assertSame(1, $session->revision);
        $this->assertSame($teacher->id, $session->teacher_id);

        $record = AttendanceRecord::query()->where('attendance_session_id', $sessionId)->firstOrFail();
        $this->assertSame('present', $record->status);
        $this->assertSame($user->id, $record->recorded_by);

        $this->assertSame(1, AttendanceSyncSubmission::withoutGlobalScopes()->count());
        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'attendance.synced')
                ->where('model_id', $sessionId)
                ->exists()
        );

        $this->postJson('/api/v1/attendance/sync', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'replayed')
            ->assertJsonPath('data.replayed', true)
            ->assertJsonPath('data.session.id', $sessionId)
            ->assertJsonPath('data.session.revision', 1);

        $this->assertSame(1, AttendanceSession::query()->count());
        $this->assertSame(1, AttendanceRecord::query()->count());
        $this->assertSame(1, AttendanceSyncSubmission::withoutGlobalScopes()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'attendance.synced')->count());

        $changed = $payload;
        $changed['statuses'] = [$student->id => 'absent'];

        $this->postJson('/api/v1/attendance/sync', $changed)
            ->assertStatus(409)
            ->assertJsonPath('code', 'idempotency_conflict');

        $this->assertSame('present', $record->fresh()->status);
    }

    public function test_offline_sync_returns_conflict_for_stale_revision_and_preserves_server_register(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        [$user, $teacher] = $this->assignedTeacher($school, $structure);

        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'teacher_id' => $teacher->id,
            'date' => today()->toDateString(),
            'revision' => 1,
        ]);

        $record = AttendanceRecord::factory()->create([
            'attendance_session_id' => $session->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        Sanctum::actingAs($user, ['api']);

        $basePayload = [
            'idempotency_key' => 'offline-stale-conflict',
            'base_revision' => 0,
            'base_session_id' => $session->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$student->id => 'absent'],
        ];

        $this->postJson('/api/v1/attendance/sync', $basePayload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'session_changed')
            ->assertJsonPath('base_revision', 0)
            ->assertJsonPath('server_revision', 1)
            ->assertJsonPath('server_session.id', $session->id)
            ->assertJsonPath('server_session.records.0.status', 'present');

        $this->assertSame('present', $record->fresh()->status);
        $this->assertSame(1, $session->fresh()->revision);

        $conflictLog = AuditLog::query()
            ->where('action', 'attendance.sync_conflict')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('session_changed', $conflictLog->new_values['code']);

        $this->postJson('/api/v1/attendance/sync', array_merge($basePayload, [
            'idempotency_key' => 'offline-stale-fixed',
            'base_revision' => 1,
        ]))
            ->assertOk()
            ->assertJsonPath('data.status', 'applied')
            ->assertJsonPath('data.created', false)
            ->assertJsonPath('data.session.revision', 2)
            ->assertJsonPath('data.session.records.0.status', 'absent');

        $this->assertSame(2, $session->fresh()->revision);
        $this->assertSame('absent', $record->fresh()->status);
    }

    public function test_offline_sync_rejects_locked_register_with_conflict_response(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        [$user, $teacher] = $this->assignedTeacher($school, $structure);

        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'teacher_id' => $teacher->id,
            'date' => today()->toDateString(),
            'revision' => 2,
            'locked_by' => $user->id,
            'locked_at' => now(),
        ]);

        $record = AttendanceRecord::factory()->create([
            'attendance_session_id' => $session->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        Sanctum::actingAs($user, ['api']);

        $response = $this->postJson('/api/v1/attendance/sync', [
            'idempotency_key' => 'offline-locked-001',
            'base_revision' => 2,
            'base_session_id' => $session->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$student->id => 'absent'],
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'session_locked')
            ->assertJsonPath('server_revision', 2)
            ->assertJsonPath('server_session.id', $session->id);

        $this->assertNotNull($response->json('server_session.locked_at'));
        $this->assertSame('present', $record->fresh()->status);
        $this->assertSame(2, $session->fresh()->revision);

        $submission = AttendanceSyncSubmission::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame(AttendanceSyncSubmission::STATUS_CONFLICT, $submission->result_status);
        $this->assertSame('session_locked', $submission->conflict_code);
        $this->assertSame(409, $submission->http_status);
    }

    public function test_offline_sync_rejects_roster_changes_and_students_from_other_schools(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $unplaced = Student::factory()->forSchool($school)->create(['status' => 'active']);
        [$user] = $this->assignedTeacher($school, $structure);

        $otherSchool = School::factory()->create();
        $foreign = Student::factory()->forSchool($otherSchool)->create(['status' => 'active']);

        Sanctum::actingAs($user, ['api']);

        $payload = [
            'idempotency_key' => 'offline-roster-001',
            'base_revision' => 0,
            'base_session_id' => null,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [
                $student->id => 'present',
                $unplaced->id => 'present',
            ],
        ];

        $this->postJson('/api/v1/attendance/sync', $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'roster_changed')
            ->assertJsonPath('server_session', null);

        $this->assertSame(0, AttendanceSession::query()->count());
        $this->assertSame(0, AttendanceRecord::query()->count());

        $this->postJson('/api/v1/attendance/sync', [
            'idempotency_key' => 'offline-foreign-001',
            'base_revision' => 0,
            'base_session_id' => null,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$foreign->id => 'present'],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('statuses');

        $this->assertSame(0, AttendanceSession::query()->count());
    }

    public function test_offline_sync_queues_absence_alert_and_cancels_it_when_corrected_to_present(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        [$user] = $this->assignedTeacher($school, $structure);

        $guardian = Guardian::factory()->verified()->create(['phone' => '+251911000009']);
        $student->guardians()->attach($guardian->id, [
            'relationship' => 'mother',
            'is_primary' => true,
            'is_emergency' => false,
        ]);

        Sanctum::actingAs($user, ['api']);

        $created = $this->postJson('/api/v1/attendance/sync', [
            'idempotency_key' => 'offline-absence-001',
            'base_revision' => 0,
            'base_session_id' => null,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$student->id => 'absent'],
        ])
            ->assertOk()
            ->assertJsonPath('data.alerts.queued', 1)
            ->assertJsonPath('data.alerts.skipped', 0);

        $sessionId = (int) $created->json('data.session.id');
        $outbox = NotificationOutbox::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(NotificationOutbox::STATUS_QUEUED, $outbox->status);
        Queue::assertPushed(SendSmsJob::class, 1);

        $this->postJson('/api/v1/attendance/sync', [
            'idempotency_key' => 'offline-absence-corrected',
            'base_revision' => 1,
            'base_session_id' => $sessionId,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$student->id => 'present'],
        ])
            ->assertOk()
            ->assertJsonPath('data.alerts.queued', 0)
            ->assertJsonPath('data.session.revision', 2)
            ->assertJsonPath('data.session.records.0.status', 'present');

        $this->assertSame(NotificationOutbox::STATUS_CANCELLED, $outbox->fresh()->status);
        $this->assertSame('present', AttendanceRecord::query()->where('attendance_session_id', $sessionId)->firstOrFail()->status);
        Queue::assertPushed(SendSmsJob::class, 1);
    }

    public function test_offline_sync_requires_permission_and_teacher_assignment(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $unassigned = $this->userWithRole($school, 'teacher');
        Teacher::factory()->create([
            'school_id' => $school->id,
            'user_id' => $unassigned->id,
        ]);

        $parent = $this->userWithRole($school, 'parent');

        $payload = [
            'idempotency_key' => 'offline-auth-001',
            'base_revision' => 0,
            'base_session_id' => null,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$student->id => 'present'],
        ];

        Sanctum::actingAs($unassigned, ['api']);
        $this->postJson('/api/v1/attendance/sync', $payload)
            ->assertForbidden();

        Sanctum::actingAs($parent, ['api']);
        $this->postJson('/api/v1/attendance/sync', $payload)
            ->assertForbidden();

        Auth::forgetGuards();
        $this->postJson('/api/v1/attendance/sync', $payload)
            ->assertUnauthorized();

        $this->assertSame(0, AttendanceSession::query()->count());
    }

    public function test_offline_sync_validates_payload_and_requires_a_current_academic_year(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        [$user] = $this->assignedTeacher($school, $structure);

        Sanctum::actingAs($user, ['api']);

        $valid = [
            'idempotency_key' => 'offline-validation-001',
            'base_revision' => 0,
            'base_session_id' => null,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$student->id => 'present'],
        ];

        $this->postJson('/api/v1/attendance/sync', array_merge($valid, ['idempotency_key' => '']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('idempotency_key');

        $this->postJson('/api/v1/attendance/sync', array_merge($valid, [
            'idempotency_key' => 'offline-validation-status',
            'statuses' => [$student->id => 'holiday'],
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('statuses.'.$student->id);

        $this->postJson('/api/v1/attendance/sync', array_merge($valid, [
            'idempotency_key' => 'offline-validation-date',
            'date' => today()->addDay()->toDateString(),
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('date');

        $structure['year']->update(['is_current' => false]);

        $this->postJson('/api/v1/attendance/sync', array_merge($valid, [
            'idempotency_key' => 'offline-validation-year',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('academic_year');

        $this->assertSame(0, AttendanceSession::query()->count());
    }

    public function test_web_mark_page_exposes_offline_queue_cues_and_web_sync_route_applies_capture(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        [$user] = $this->assignedTeacher($school, $structure);

        $mark = $this->actingAs($user)->get(route('attendance.mark', [
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
        ]))->assertOk();

        $mark->assertSee('assets/attendance-offline.js', false);
        $mark->assertSee('data-attendance-form', false);
        $mark->assertSee('data-attendance-queue-list', false);
        $mark->assertSee('data-attendance-conflict-notice', false);
        $mark->assertSee('data-attendance-connection-status', false);
        $mark->assertSee('data-queue-scope="'.$school->id.'-'.$user->id.'"', false);
        $mark->assertSee('name="base_revision" value="0"', false);
        $mark->assertSee('role="alert"', false);
        $mark->assertSee('aria-live="polite"', false);

        $this->postJson(route('attendance.sync'), [
            'idempotency_key' => 'web-offline-001',
            'base_revision' => 0,
            'base_session_id' => null,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$student->id => 'present'],
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'applied')
            ->assertJsonPath('data.session.revision', 1)
            ->assertJsonPath('data.session.records.0.status', 'present');

        $this->assertSame(1, AttendanceSession::query()->count());
    }
}
