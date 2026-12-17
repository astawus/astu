<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Exam;
use App\Models\ExamInvigilation;
use App\Models\GradeLevel;
use App\Models\Role;
use App\Models\School;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableSession;
use App\Models\TimetableSubstitution;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class TimetableSubstitutionsAndInvigilationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_timetable_substitutions_enforce_permissions_dates_and_conflicts(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $director = $this->userWithRole($school, 'academic_director');
        $principal = $this->userWithRole($school, 'principal');
        $teacherUser = $this->userWithRole($school, 'teacher');
        $structure = $this->academicSetup($school);

        $this->assertTrue(Role::query()->where('slug', 'academic_director')->firstOrFail()->permissions->contains('slug', 'timetable.substitutions'));
        $this->assertFalse(Role::query()->where('slug', 'principal')->firstOrFail()->permissions->contains('slug', 'timetable.substitutions'));

        $teacher = $this->namedTeacher($school, 'Abebe', 'Kassa');
        $busyTeacher = $this->namedTeacher($school, 'Getachew', 'Tadesse');
        $freeTeacher = $this->namedTeacher($school, 'Hana', 'Mekonnen');
        $replacementTeacher = $this->namedTeacher($school, 'Kalkidan', 'Bekele');
        $secondRegularTeacher = $this->namedTeacher($school, 'Mesfin', 'Haile');
        $inactive = $this->namedTeacher($school, 'Inactive', 'Teacher', ['status' => 'inactive']);

        $otherSection = Section::factory()->forGrade($structure['grade'])->create([
            'name' => $structure['section']->name === 'B' ? 'C' : 'B',
        ]);

        $session = $this->timetableSession($school, $structure, $teacher);

        $otherSchool = School::factory()->create();
        $otherStructure = $this->academicSetup($otherSchool);
        $otherTeacher = Teacher::factory()->forSchool($otherSchool)->create();
        $otherSession = $this->timetableSession($otherSchool, $otherStructure, $otherTeacher);

        $monday = $this->mondayInYear($structure);
        $mondayString = $monday->toDateString();

        $this->actingAs($teacherUser)
            ->get(route('timetable.substitutions.index'))
            ->assertOk()
            ->assertSee('Timetable substitutions');

        $this->actingAs($teacherUser)->post(route('timetable.substitutions.store'), [
            'timetable_session_id' => $session->id,
            'date' => $mondayString,
        ])->assertForbidden();

        $this->actingAs($principal)
            ->get(route('timetable.substitutions.index'))
            ->assertOk();

        $this->actingAs($principal)->post(route('timetable.substitutions.store'), [
            'timetable_session_id' => $session->id,
            'date' => $mondayString,
        ])->assertForbidden();

        $this->actingAs($admin)
            ->get(route('timetable.index'))
            ->assertOk()
            ->assertSee(route('timetable.substitutions.index'));

        $store = fn (array $payload) => $this->actingAs($director)->post(route('timetable.substitutions.store'), array_merge([
            'timetable_session_id' => $session->id,
            'date' => $mondayString,
        ], $payload));

        // Date must fall inside the session's academic year and on the session weekday.
        $store(['date' => $structure['year']->end_date->copy()->addDay()->toDateString()])
            ->assertSessionHasErrors('date');

        $store(['date' => $monday->copy()->addDay()->toDateString()])
            ->assertSessionHasErrors('date');

        // Periods without a teacher are not eligible.
        $untethered = $this->timetableSession($school, $structure, null, [
            'day_of_week' => 2,
            'start_time' => '09:00:00',
            'end_time' => '09:45:00',
        ]);

        $store(['timetable_session_id' => $untethered->id])
            ->assertSessionHasErrors('timetable_session_id');

        // Cross-school sessions and teachers are rejected by validation.
        $store(['timetable_session_id' => $otherSession->id])
            ->assertSessionHasErrors('timetable_session_id');

        $store(['substitute_teacher_id' => $otherTeacher->id])
            ->assertSessionHasErrors('substitute_teacher_id');

        // Absent, inactive and busy regular teachers cannot be assigned.
        $store(['substitute_teacher_id' => $teacher->id])
            ->assertSessionHasErrors('substitute_teacher_id');

        $store(['substitute_teacher_id' => $inactive->id])
            ->assertSessionHasErrors('substitute_teacher_id');

        $this->timetableSession($school, $structure, $busyTeacher, [
            'section_id' => $otherSection->id,
            'day_of_week' => 1,
            'start_time' => '08:30:00',
            'end_time' => '09:15:00',
        ]);

        $store(['substitute_teacher_id' => $busyTeacher->id])
            ->assertSessionHasErrors('substitute_teacher_id');

        // Record a pending request (no substitute yet).
        $store(['reason' => 'Medical leave'])
            ->assertRedirect(route('timetable.substitutions.index', [
                'date' => $mondayString,
                'section_id' => $structure['section']->id,
            ]))
            ->assertSessionHas('success');

        $substitution = TimetableSubstitution::query()->firstOrFail();
        $this->assertSame($school->id, $substitution->school_id);
        $this->assertSame($session->id, $substitution->timetable_session_id);
        $this->assertSame($teacher->id, $substitution->absent_teacher_id);
        $this->assertNull($substitution->substitute_teacher_id);
        $this->assertSame('pending', $substitution->status);
        $this->assertSame('Medical leave', $substitution->reason);
        $this->assertSame($director->id, $substitution->created_by);

        $this->assertDatabaseHas('audit_logs', ['action' => 'timetable.substitution.created']);

        // Duplicate record for the same period/date is rejected.
        $store([])->assertSessionHasErrors('timetable_session_id');
        $this->assertSame(1, TimetableSubstitution::query()->count());

        // A free substitute can be assigned in the same request as the substitution record.
        $directSession = $this->timetableSession($school, $structure, $secondRegularTeacher, [
            'section_id' => $otherSection->id,
            'day_of_week' => 1,
            'start_time' => '10:00:00',
            'end_time' => '10:45:00',
        ]);

        $this->actingAs($director)->post(route('timetable.substitutions.store'), [
            'timetable_session_id' => $directSession->id,
            'date' => $mondayString,
            'substitute_teacher_id' => $freeTeacher->id,
            'reason' => 'Official duty',
        ])->assertRedirect()->assertSessionHas('success');

        $directSubstitution = TimetableSubstitution::query()
            ->where('timetable_session_id', $directSession->id)
            ->firstOrFail();

        $this->assertSame('assigned', $directSubstitution->status);
        $this->assertSame($freeTeacher->id, $directSubstitution->substitute_teacher_id);
        $this->assertSame(2, TimetableSubstitution::query()->count());

        $assign = fn (TimetableSubstitution $item, array $payload) => $this->actingAs($director)
            ->post(route('timetable.substitutions.assign', $item), $payload);

        $this->actingAs($teacherUser)
            ->post(route('timetable.substitutions.assign', $substitution), ['substitute_teacher_id' => $freeTeacher->id])
            ->assertForbidden();

        $assign($substitution, ['substitute_teacher_id' => $teacher->id])->assertSessionHasErrors('substitute_teacher_id');
        $assign($substitution, ['substitute_teacher_id' => $busyTeacher->id])->assertSessionHasErrors('substitute_teacher_id');
        $assign($substitution, ['substitute_teacher_id' => $inactive->id])->assertSessionHasErrors('substitute_teacher_id');

        $assign($substitution, ['substitute_teacher_id' => $freeTeacher->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        $substitution->refresh();
        $this->assertSame('assigned', $substitution->status);
        $this->assertSame($freeTeacher->id, $substitution->substitute_teacher_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'timetable.substitution.assigned']);

        // Another period overlapping the same date cannot use the same substitute.
        $secondSession = $this->timetableSession($school, $structure, $secondRegularTeacher, [
            'section_id' => $otherSection->id,
            'day_of_week' => 1,
            'start_time' => '08:15:00',
            'end_time' => '09:00:00',
        ]);

        $this->actingAs($director)->post(route('timetable.substitutions.store'), [
            'timetable_session_id' => $secondSession->id,
            'date' => $mondayString,
            'reason' => 'Training',
        ])->assertRedirect();

        $secondSubstitution = TimetableSubstitution::query()
            ->where('timetable_session_id', $secondSession->id)
            ->firstOrFail();

        $assign($secondSubstitution, ['substitute_teacher_id' => $freeTeacher->id])
            ->assertSessionHasErrors('substitute_teacher_id');

        // Replacing the substitute on the first period is allowed with a free teacher.
        $assign($substitution, ['substitute_teacher_id' => $replacementTeacher->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($replacementTeacher->id, $substitution->fresh()->substitute_teacher_id);
        $this->assertSame(2, AuditLog::query()->where('action', 'timetable.substitution.assigned')->count());

        // Index filters and invalid date fallback.
        $this->actingAs($teacherUser)
            ->get(route('timetable.substitutions.index', [
                'date' => $mondayString,
                'section_id' => $structure['section']->id,
            ]))
            ->assertOk()
            ->assertSee('Abebe Kassa')
            ->assertSee($replacementTeacher->fullName())
            ->assertDontSee($secondRegularTeacher->fullName());

        $this->actingAs($teacherUser)
            ->get(route('timetable.substitutions.index', ['date' => 'not-a-date']))
            ->assertOk();

        // Cross-school substitutions cannot be assigned or deleted.
        $otherSubstitution = TimetableSubstitution::query()->create([
            'school_id' => $otherSchool->id,
            'timetable_session_id' => $otherSession->id,
            'date' => $mondayString,
            'absent_teacher_id' => $otherTeacher->id,
            'substitute_teacher_id' => null,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('timetable.substitutions.assign', $otherSubstitution), ['substitute_teacher_id' => $freeTeacher->id])
            ->assertNotFound();

        $this->actingAs($admin)
            ->delete(route('timetable.substitutions.destroy', $otherSubstitution))
            ->assertNotFound();

        $this->assertDatabaseHas('timetable_substitutions', ['id' => $otherSubstitution->id]);

        // Removal permissions and audit.
        $this->actingAs($teacherUser)
            ->delete(route('timetable.substitutions.destroy', $substitution))
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete(route('timetable.substitutions.destroy', $substitution))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('timetable_substitutions', ['id' => $substitution->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'timetable.substitution.deleted']);
    }

    public function test_exam_invigilation_roster_enforces_roles_uniqueness_and_tenant_scope(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $examOfficer = $this->userWithRole($school, 'exam_officer');
        $director = $this->userWithRole($school, 'academic_director');
        $teacherUser = $this->userWithRole($school, 'teacher');
        $principal = $this->userWithRole($school, 'principal');
        $structure = $this->academicSetup($school);

        $this->assertTrue(Role::query()->where('slug', 'exam_officer')->firstOrFail()->permissions->contains('slug', 'exams.invigilation'));
        $this->assertTrue(Role::query()->where('slug', 'academic_director')->firstOrFail()->permissions->contains('slug', 'exams.invigilation'));
        $this->assertFalse(Role::query()->where('slug', 'teacher')->firstOrFail()->permissions->contains('slug', 'exams.invigilation'));

        $teacherA = $this->namedTeacher($school, 'Lulit', 'Girma');
        $teacherB = $this->namedTeacher($school, 'Meron', 'Desta');
        $teacherC = $this->namedTeacher($school, 'Nahom', 'Tesfaye');
        $inactive = $this->namedTeacher($school, 'Inactive', 'Teacher', ['status' => 'inactive']);
        $classroom = Classroom::query()->create([
            'school_id' => $school->id,
            'name' => 'Hall A',
            'capacity' => 60,
        ]);

        $otherSchool = School::factory()->create();
        $otherStructure = $this->academicSetup($otherSchool);
        $otherTeacher = Teacher::factory()->forSchool($otherSchool)->create();
        $otherClassroom = Classroom::query()->create([
            'school_id' => $otherSchool->id,
            'name' => 'Hall B',
            'capacity' => 60,
        ]);
        $otherExam = $this->examFor($otherSchool, $otherStructure, [
            'title' => 'Other school examination',
            'exam_date' => today()->toDateString(),
        ]);

        $exam = $this->examFor($school, $structure, [
            'title' => 'Grade 9 Mathematics Final',
            'exam_date' => today()->toDateString(),
        ]);

        $this->actingAs($teacherUser)
            ->get(route('exams.invigilation.index', $exam))
            ->assertOk()
            ->assertSee('No invigilators assigned');

        $this->actingAs($teacherUser)->post(route('exams.invigilation.store', $exam), [
            'teacher_id' => $teacherA->id,
            'role' => 'invigilator',
        ])->assertForbidden();

        $this->actingAs($principal)->post(route('exams.invigilation.store', $exam), [
            'teacher_id' => $teacherA->id,
            'role' => 'invigilator',
        ])->assertForbidden();

        $this->actingAs($admin)
            ->get(route('exams.show', $exam))
            ->assertOk()
            ->assertSee('Invigilation roster')
            ->assertSee(route('exams.invigilation.index', $exam));

        $this->actingAs($admin)
            ->get(route('exams.invigilation.index', $otherExam))
            ->assertNotFound();

        $store = fn (array $payload) => $this->actingAs($examOfficer)->post(route('exams.invigilation.store', $exam), array_merge([
            'teacher_id' => $teacherA->id,
            'role' => 'invigilator',
        ], $payload));

        $store(['teacher_id' => $inactive->id])->assertSessionHasErrors('teacher_id');
        $store(['teacher_id' => $otherTeacher->id])->assertSessionHasErrors('teacher_id');
        $store(['classroom_id' => $otherClassroom->id])->assertSessionHasErrors('classroom_id');
        $store(['role' => 'observer'])->assertSessionHasErrors('role');

        $this->actingAs($examOfficer)->post(route('exams.invigilation.store', $exam), [
            'teacher_id' => $teacherA->id,
            'role' => 'invigilator',
            'classroom_id' => $classroom->id,
            'notes' => 'Front row',
        ])->assertRedirect(route('exams.invigilation.index', $exam))->assertSessionHas('success');

        $first = ExamInvigilation::query()
            ->where('exam_id', $exam->id)
            ->where('teacher_id', $teacherA->id)
            ->firstOrFail();

        $this->assertSame($school->id, $first->school_id);
        $this->assertSame('invigilator', $first->role);
        $this->assertSame($classroom->id, $first->classroom_id);
        $this->assertSame('Front row', $first->notes);
        $this->assertSame($examOfficer->id, $first->created_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'exam.invigilation_assigned']);

        // Duplicate teacher on the same examination is rejected.
        $store([])->assertSessionHasErrors('teacher_id');
        $this->assertSame(1, ExamInvigilation::query()->where('exam_id', $exam->id)->count());

        // A second lead invigilator is rejected, while the first lead is allowed.
        $this->actingAs($director)->post(route('exams.invigilation.store', $exam), [
            'teacher_id' => $teacherB->id,
            'role' => 'lead_invigilator',
        ])->assertRedirect(route('exams.invigilation.index', $exam))->assertSessionHas('success');

        $store(['teacher_id' => $teacherC->id, 'role' => 'lead_invigilator'])
            ->assertSessionHasErrors('role');

        $this->assertSame(2, ExamInvigilation::query()->where('exam_id', $exam->id)->count());

        $this->actingAs($teacherUser)
            ->get(route('exams.invigilation.index', $exam))
            ->assertOk()
            ->assertSee('Lulit Girma')
            ->assertSee('Meron Desta')
            ->assertSee('Lead invigilator')
            ->assertSee('Hall A')
            ->assertSee('Front row')
            ->assertSee('but not change it');

        $this->actingAs($examOfficer)
            ->get(route('exams.invigilation.index', $exam))
            ->assertOk()
            ->assertSee('Assign invigilator');

        // Same teacher can be assigned to a different exam on the same date (warning only).
        $secondExam = $this->examFor($school, $structure, [
            'title' => 'Grade 9 Mathematics Midterm',
            'exam_date' => today()->toDateString(),
        ]);

        $this->actingAs($examOfficer)->post(route('exams.invigilation.store', $secondExam), [
            'teacher_id' => $teacherA->id,
            'role' => 'invigilator',
        ])->assertRedirect(route('exams.invigilation.index', $secondExam))->assertSessionHas('success');

        $otherInvigilation = ExamInvigilation::query()
            ->where('exam_id', $secondExam->id)
            ->where('teacher_id', $teacherA->id)
            ->firstOrFail();

        $this->actingAs($examOfficer)
            ->get(route('exams.invigilation.index', $exam))
            ->assertOk()
            ->assertSee('Also assigned on')
            ->assertSee('Grade 9 Mathematics Midterm');

        // Deleting a record under the wrong exam returns 404.
        $this->actingAs($examOfficer)
            ->delete(route('exams.invigilation.destroy', [$exam, $otherInvigilation]))
            ->assertNotFound();

        $this->assertDatabaseHas('exam_invigilations', ['id' => $otherInvigilation->id]);

        // Cross-school records are isolated.
        $crossSchoolRecord = ExamInvigilation::query()->create([
            'school_id' => $otherSchool->id,
            'exam_id' => $otherExam->id,
            'teacher_id' => $otherTeacher->id,
            'role' => 'invigilator',
        ]);

        $this->actingAs($admin)
            ->delete(route('exams.invigilation.destroy', [$otherExam, $crossSchoolRecord]))
            ->assertNotFound();

        $this->assertDatabaseHas('exam_invigilations', ['id' => $crossSchoolRecord->id]);

        $this->actingAs($teacherUser)
            ->delete(route('exams.invigilation.destroy', [$exam, $first]))
            ->assertForbidden();

        $this->actingAs($examOfficer)
            ->delete(route('exams.invigilation.destroy', [$exam, $first]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('exam_invigilations', ['id' => $first->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'exam.invigilation_removed']);
    }

    protected function namedTeacher(School $school, string $firstName, string $lastName, array $attributes = []): Teacher
    {
        return Teacher::factory()->forSchool($school)->create(array_merge([
            'first_name' => $firstName,
            'middle_name' => null,
            'last_name' => $lastName,
        ], $attributes));
    }

    /**
     * @param  array{year: AcademicYear, grade: GradeLevel, section: Section, subject: Subject, term: AcademicTerm}  $structure
     */
    protected function timetableSession(School $school, array $structure, ?Teacher $teacher, array $attributes = []): TimetableSession
    {
        return TimetableSession::query()->create(array_merge([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'teacher_id' => $teacher?->id,
            'day_of_week' => 1,
            'start_time' => '08:00:00',
            'end_time' => '08:45:00',
        ], $attributes));
    }

    /**
     * @param  array{year: AcademicYear, grade: GradeLevel, section: Section, subject: Subject, term: AcademicTerm}  $structure
     */
    protected function examFor(School $school, array $structure, array $attributes = []): Exam
    {
        return Exam::query()->create(array_merge([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'title' => 'Examination',
            'type' => 'final',
            'exam_date' => today()->toDateString(),
            'max_marks' => 100,
            'pass_marks' => 50,
            'weight' => 100,
            'status' => 'draft',
        ], $attributes));
    }

    /**
     * @param  array{year: AcademicYear, grade: GradeLevel, section: Section, subject: Subject, term: AcademicTerm}  $structure
     */
    protected function mondayInYear(array $structure): Carbon
    {
        $date = $structure['year']->start_date->copy()->startOfDay();

        while ($date->dayOfWeekIso !== 1) {
            $date->addDay();
        }

        return $date;
    }
}
