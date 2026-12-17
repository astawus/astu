<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\School;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\TimetableSession;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AcademicOperationsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_locked_attendance_register_refuses_further_submissions(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $payload = [
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$student->id => 'present'],
        ];

        $this->actingAs($admin)->post(route('attendance.store'), $payload)->assertRedirect();

        $session = AttendanceSession::query()->latest('id')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('attendance.sessions.lock', $session))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($session->fresh()->locked_at);

        // Re-submitting a locked register is refused with 423 Locked.
        $this->actingAs($admin)->post(route('attendance.store'), $payload)->assertStatus(423);

        // Locking twice is refused with 422.
        $this->actingAs($admin)->post(route('attendance.sessions.lock', $session))->assertStatus(422);

        $this->actingAs($admin)
            ->get(route('attendance.sessions.show', $session))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('attendance.reports', [
                'from' => today()->toDateString(),
                'to' => today()->toDateString(),
            ]))
            ->assertOk();
    }

    public function test_timetable_rejects_clashes_and_supports_removal(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);

        $teacher = Teacher::factory()->forSchool($school)->create();
        $classroom = Classroom::query()->create([
            'school_id' => $school->id,
            'name' => 'Room A',
            'capacity' => 40,
        ]);
        $existingName = $structure['section']->name;
        $otherSection = Section::factory()->forGrade($structure['grade'])->create([
            'name' => collect(['A', 'B', 'C', 'D'])->first(fn (string $name) => $name !== $existingName),
        ]);

        $base = [
            'academic_year_id' => $structure['year']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'teacher_id' => $teacher->id,
            'classroom_id' => $classroom->id,
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '08:45',
        ];

        $this->actingAs($admin)
            ->post(route('timetable.store'), $base)
            ->assertRedirect(route('timetable.index', ['section_id' => $structure['section']->id]))
            ->assertSessionHas('success');

        $session = TimetableSession::query()->firstOrFail();
        $this->assertSame('08:00:00', $session->start_time);

        // Same section overlapping time.
        $this->actingAs($admin)
            ->post(route('timetable.store'), array_merge($base, ['start_time' => '08:30', 'end_time' => '09:15']))
            ->assertSessionHasErrors('start_time');

        // Different section but the same teacher at an overlapping time.
        $this->actingAs($admin)
            ->post(route('timetable.store'), array_merge($base, [
                'section_id' => $otherSection->id,
                'start_time' => '08:30',
                'end_time' => '09:15',
            ]))
            ->assertSessionHasErrors('start_time');

        // Different section and different teacher but the same room.
        $secondTeacher = Teacher::factory()->forSchool($school)->create();

        $this->actingAs($admin)
            ->post(route('timetable.store'), array_merge($base, [
                'section_id' => $otherSection->id,
                'teacher_id' => $secondTeacher->id,
                'start_time' => '08:30',
                'end_time' => '09:15',
            ]))
            ->assertSessionHasErrors('start_time');

        $this->assertSame(1, TimetableSession::query()->count());

        // A non-overlapping slot succeeds.
        $this->actingAs($admin)
            ->post(route('timetable.store'), array_merge($base, [
                'start_time' => '09:00',
                'end_time' => '09:45',
            ]))
            ->assertSessionHas('success');

        $this->assertSame(2, TimetableSession::query()->count());

        $this->actingAs($admin)
            ->get(route('timetable.index', ['section_id' => $structure['section']->id]))
            ->assertOk();

        $this->actingAs($admin)
            ->delete(route('timetable.destroy', $session))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('timetable_sessions', ['id' => $session->id]);
    }
}
