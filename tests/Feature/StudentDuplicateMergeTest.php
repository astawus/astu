<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentMerge;
use App\Services\StudentMergeService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentDuplicateMergeTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_duplicate_candidates_detect_identity_signals_with_permissions_tenant_scope_and_preview(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Signal Secondary']);
        $otherSchool = School::factory()->create(['name' => 'Other Signal Secondary']);
        $registrar = $this->userWithRole($school, 'registrar');
        $teacher = $this->userWithRole($school, 'teacher');
        $otherRegistrar = $this->userWithRole($otherSchool, 'registrar');

        $nameOne = Student::factory()->forSchool($school)->create([
            'first_name' => 'Selam', 'middle_name' => 'A', 'last_name' => 'Bekele',
            'date_of_birth' => '2010-03-04', 'gender' => 'female',
        ]);
        $nameTwo = Student::factory()->forSchool($school)->create([
            'first_name' => 'Selam', 'middle_name' => 'B', 'last_name' => 'Bekele',
            'date_of_birth' => '2010-03-04', 'gender' => 'female',
        ]);

        $guardian = Guardian::factory()->create(['phone' => '+251911000222']);
        $guardianOne = Student::factory()->forSchool($school)->create([
            'first_name' => 'Dawit', 'last_name' => 'Alemu', 'date_of_birth' => '2010-05-05',
        ]);
        $guardianTwo = Student::factory()->forSchool($school)->create([
            'first_name' => 'Dawit', 'last_name' => 'Tesema', 'date_of_birth' => '2010-06-06',
        ]);
        $guardianOne->guardians()->attach($guardian->id, ['relationship' => 'father', 'is_primary' => true]);
        $guardianTwo->guardians()->attach($guardian->id, ['relationship' => 'father', 'is_primary' => true]);

        $nationalOne = Student::factory()->forSchool($school)->create([
            'first_name' => 'Hana', 'last_name' => 'Girma', 'national_id' => 'NID-778899', 'date_of_birth' => '2011-01-01',
        ]);
        $nationalTwo = Student::factory()->forSchool($school)->create([
            'first_name' => 'Hanna', 'last_name' => 'Girma', 'national_id' => 'nid-778899', 'date_of_birth' => '2011-02-02',
        ]);

        $transferred = Student::factory()->forSchool($school)->create([
            'first_name' => 'Transferred', 'last_name' => 'Away', 'date_of_birth' => '2010-07-07',
        ]);
        $archived = Student::factory()->forSchool($school)->create([
            'first_name' => 'Transferred', 'last_name' => 'Away', 'date_of_birth' => '2010-07-07',
        ]);
        $archived->delete();

        $otherOne = Student::factory()->forSchool($otherSchool)->create([
            'first_name' => 'Cross', 'last_name' => 'School', 'date_of_birth' => '2010-08-08',
        ]);
        Student::factory()->forSchool($otherSchool)->create([
            'first_name' => 'Cross', 'last_name' => 'School', 'date_of_birth' => '2010-08-08',
        ]);

        // Viewing duplicates requires both students.view and students.merge.
        $this->actingAs($teacher)->get(route('students.duplicates'))->assertForbidden();
        $this->actingAs($teacher)->get(route('students.merge.preview', [
            'source_student_id' => $nameTwo->id,
            'target_student_id' => $nameOne->id,
        ]))->assertForbidden();

        $page = $this->actingAs($registrar)->get(route('students.duplicates'));
        $page->assertOk()
            ->assertSee('Candidate duplicate pairs')
            ->assertSee('Same first and last name and date of birth')
            ->assertSee('Shared guardian phone number')
            ->assertSee('Same national ID')
            ->assertSee($nameOne->student_number)
            ->assertSee($nameTwo->student_number)
            ->assertSee($guardianOne->student_number)
            ->assertSee($guardianTwo->student_number)
            ->assertSee($nationalOne->student_number)
            ->assertSee($nationalTwo->student_number)
            ->assertDontSee($transferred->student_number)
            ->assertDontSee($archived->student_number)
            ->assertDontSee($otherOne->student_number);

        // Archived profiles are review-only: mutating actions are not rendered.
        $this->actingAs($registrar)->get(route('students.show', $archived->id))
            ->assertOk()
            ->assertSee('read-only')
            ->assertDontSee('Link guardian')
            ->assertDontSee('Record enrolment')
            ->assertDontSee('Record transfer')
            ->assertDontSee('Create student account');

        // Cross-school users cannot see another school's duplicate candidates or focused student.
        $this->actingAs($otherRegistrar)->get(route('students.duplicates'))
            ->assertOk()
            ->assertDontSee($nameOne->student_number);
        $this->actingAs($otherRegistrar)
            ->get(route('students.duplicates', ['student_id' => $nameOne->id]))
            ->assertNotFound();

        // Focus filter only shows pairs involving the selected student.
        $focused = $this->actingAs($registrar)->get(route('students.duplicates', ['student_id' => $nameOne->id]));
        $focused->assertOk()
            ->assertSee('Showing candidates for')
            ->assertSee($nameTwo->student_number)
            ->assertDontSee($guardianOne->student_number);

        $preview = $this->actingAs($registrar)->get(route('students.merge.preview', [
            'source_student_id' => $nameTwo->id,
            'target_student_id' => $nameOne->id,
        ]));
        $preview->assertOk()
            ->assertSee('Preview student merge')
            ->assertSee('Same first and last name and date of birth')
            ->assertSee('Duplicate to archive (source)')
            ->assertSee('Surviving master record (target)')
            ->assertSee($nameTwo->student_number)
            ->assertSee($nameOne->student_number)
            ->assertSee('Confirm controlled merge');

        $this->actingAs($otherRegistrar)->get(route('students.merge.preview', [
            'source_student_id' => $nameTwo->id,
            'target_student_id' => $nameOne->id,
        ]))->assertNotFound();
    }

    public function test_controlled_merge_transfers_records_fills_blank_fields_archives_source_and_audits(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Merge Secondary']);
        $registrar = $this->userWithRole($school, 'registrar');
        $structure = $this->academicSetup($school);
        $year = $structure['year'];
        $grade = $structure['grade'];
        $section = $structure['section'];
        $secondYear = AcademicYear::factory()->create([
            'school_id' => $school->id,
            'name' => '2099/2100',
            'is_current' => false,
            'status' => 'active',
        ]);

        $target = $this->enrolledStudent($school, $year, $grade, $section, [
            'first_name' => 'Primary', 'last_name' => 'Learner', 'gender' => 'male',
            'middle_name' => null, 'national_id' => null, 'city' => null,
            'date_of_birth' => '2010-09-09',
            'sociodemographic' => ['living_with' => 'mother'],
        ]);
        $source = Student::factory()->forSchool($school)->create([
            'first_name' => 'Duplicate', 'last_name' => 'Learner', 'gender' => 'male',
            'middle_name' => 'Kebede', 'national_id' => 'NAT-4455', 'city' => 'Addis Ababa',
            'date_of_birth' => '2010-09-09',
            'sociodemographic' => ['living_with' => 'father', 'household_size' => 5],
            'support_needs' => ['notes' => 'Seat near the front'],
        ]);

        // Enrolments: same-year conflict is preserved on source; another year moves to target.
        StudentEnrollment::factory()->create([
            'student_id' => $source->id, 'school_id' => $school->id,
            'academic_year_id' => $year->id, 'grade_level_id' => $grade->id, 'section_id' => $section->id,
        ]);
        $sourceOtherYearEnrollment = StudentEnrollment::factory()->create([
            'student_id' => $source->id, 'school_id' => $school->id,
            'academic_year_id' => $secondYear->id, 'grade_level_id' => $grade->id, 'section_id' => $section->id,
        ]);

        // Attendance: same-session conflict preserved; other session record moves.
        $sessionOne = AttendanceSession::factory()->create([
            'school_id' => $school->id, 'academic_year_id' => $year->id,
            'grade_level_id' => $grade->id, 'section_id' => $section->id,
        ]);
        $sessionTwo = AttendanceSession::factory()->create([
            'school_id' => $school->id, 'academic_year_id' => $year->id,
            'grade_level_id' => $grade->id, 'section_id' => $section->id,
            'date' => now()->addDay()->toDateString(),
        ]);
        $targetAttendance = AttendanceRecord::factory()->create([
            'attendance_session_id' => $sessionOne->id, 'school_id' => $school->id,
            'student_id' => $target->id, 'status' => 'present',
        ]);
        $sourceConflictAttendance = AttendanceRecord::factory()->create([
            'attendance_session_id' => $sessionOne->id, 'school_id' => $school->id,
            'student_id' => $source->id, 'status' => 'absent',
        ]);
        $sourceMovedAttendance = AttendanceRecord::factory()->create([
            'attendance_session_id' => $sessionTwo->id, 'school_id' => $school->id,
            'student_id' => $source->id, 'status' => 'present',
        ]);

        // Exams: same-exam mark conflict preserved; second exam mark moves.
        $examOne = Exam::factory()->create([
            'school_id' => $school->id, 'academic_year_id' => $year->id,
            'grade_level_id' => $grade->id, 'section_id' => $section->id,
            'subject_id' => $structure['subject']->id,
        ]);
        $examTwo = Exam::factory()->create([
            'school_id' => $school->id, 'academic_year_id' => $year->id,
            'grade_level_id' => $grade->id, 'section_id' => $section->id,
            'subject_id' => $structure['subject']->id,
        ]);
        $targetMark = ExamMark::factory()->create([
            'exam_id' => $examOne->id, 'school_id' => $school->id,
            'student_id' => $target->id, 'marks_obtained' => 80,
        ]);
        $sourceConflictMark = ExamMark::factory()->create([
            'exam_id' => $examOne->id, 'school_id' => $school->id,
            'student_id' => $source->id, 'marks_obtained' => 91,
        ]);
        $sourceMovedMark = ExamMark::factory()->create([
            'exam_id' => $examTwo->id, 'school_id' => $school->id,
            'student_id' => $source->id, 'marks_obtained' => 77,
        ]);

        // LMS: course enrolment and assignment submission conflicts preserved; second ones move.
        $courseOne = Course::factory()->create(['school_id' => $school->id]);
        $courseTwo = Course::factory()->create(['school_id' => $school->id]);
        CourseEnrollment::factory()->create([
            'course_id' => $courseOne->id, 'school_id' => $school->id, 'student_id' => $target->id,
        ]);
        $sourceConflictEnrollment = CourseEnrollment::factory()->create([
            'course_id' => $courseOne->id, 'school_id' => $school->id, 'student_id' => $source->id,
        ]);
        $sourceMovedEnrollment = CourseEnrollment::factory()->create([
            'course_id' => $courseTwo->id, 'school_id' => $school->id, 'student_id' => $source->id,
        ]);

        $assignmentOne = Assignment::factory()->create([
            'course_id' => $courseOne->id, 'school_id' => $school->id,
        ]);
        $assignmentTwo = Assignment::factory()->create([
            'course_id' => $courseTwo->id, 'school_id' => $school->id,
        ]);
        AssignmentSubmission::factory()->create([
            'assignment_id' => $assignmentOne->id, 'school_id' => $school->id, 'student_id' => $target->id,
        ]);
        $sourceConflictSubmission = AssignmentSubmission::factory()->create([
            'assignment_id' => $assignmentOne->id, 'school_id' => $school->id, 'student_id' => $source->id,
        ]);
        $sourceMovedSubmission = AssignmentSubmission::factory()->create([
            'assignment_id' => $assignmentTwo->id, 'school_id' => $school->id, 'student_id' => $source->id,
        ]);

        // Finance: invoices and payments all move with the student identity.
        $sourceInvoice = Invoice::factory()->create([
            'school_id' => $school->id, 'student_id' => $source->id,
        ]);
        $sourcePayment = Payment::factory()->create([
            'invoice_id' => $sourceInvoice->id, 'school_id' => $school->id, 'student_id' => $source->id,
        ]);

        // Promotion history: same-year conflict preserved; another year moves.
        DB::table('promotion_records')->insert([
            [
                'school_id' => $school->id, 'student_id' => $target->id, 'academic_year_id' => $year->id,
                'from_grade_level_id' => $grade->id, 'to_grade_level_id' => $grade->id,
                'decision' => 'promoted', 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'school_id' => $school->id, 'student_id' => $source->id, 'academic_year_id' => $year->id,
                'from_grade_level_id' => $grade->id, 'to_grade_level_id' => $grade->id,
                'decision' => 'promoted', 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'school_id' => $school->id, 'student_id' => $source->id, 'academic_year_id' => $secondYear->id,
                'from_grade_level_id' => $grade->id, 'to_grade_level_id' => $grade->id,
                'decision' => 'promoted', 'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        // Guardians: one unique link attaches; one shared link merges emergency flags.
        $sourceOnlyGuardian = Guardian::factory()->create(['full_name' => 'Mother Source', 'phone' => '+251911000301']);
        $sharedGuardian = Guardian::factory()->verified()->create(['full_name' => 'Father Shared', 'phone' => '+251911000302']);
        $source->guardians()->attach($sourceOnlyGuardian->id, [
            'relationship' => 'mother', 'is_primary' => true, 'is_emergency' => true,
        ]);
        $source->guardians()->attach($sharedGuardian->id, [
            'relationship' => 'father', 'is_primary' => false, 'is_emergency' => true,
        ]);
        $target->guardians()->attach($sharedGuardian->id, [
            'relationship' => 'father', 'is_primary' => true, 'is_emergency' => false,
        ]);

        // Portal account: moved to the surviving record when target has none.
        $portalUser = $this->studentUser($school, $source);

        $preview = $this->actingAs($registrar)->get(route('students.merge.preview', [
            'source_student_id' => $source->id, 'target_student_id' => $target->id,
        ]));
        $preview->assertOk()
            ->assertSee('Matched identity signals')
            ->assertSee('Linked to the same guardian record')
            ->assertSee('Attendance records')
            ->assertSee('Preserved conflicts')
            ->assertSee('will be moved to the surviving record');

        $this->actingAs($registrar)
            ->post(route('students.merge'), [
                'source_student_id' => $source->id,
                'target_student_id' => $target->id,
                'reason' => 'Verified duplicate admission with guardian confirmation.',
                'confirm_merge' => '1',
            ])
            ->assertRedirect(route('students.show', $target))
            ->assertSessionHas('success');

        $target->refresh();
        $sourceArchived = Student::withoutGlobalScopes()->withTrashed()->findOrFail($source->id);

        // Source archived with merge pointer; target survives and fills blank profile fields.
        $this->assertTrue($sourceArchived->trashed());
        $this->assertSame($target->id, $sourceArchived->merged_into_student_id);
        $this->assertSame('Kebede', $target->middle_name);
        $this->assertSame('NAT-4455', $target->national_id);
        $this->assertSame('Addis Ababa', $target->city);
        $this->assertSame('mother', $target->sociodemographic['living_with'] ?? null);
        $this->assertSame(5, $target->sociodemographic['household_size'] ?? null);
        $this->assertSame('Seat near the front', $target->support_needs['notes'] ?? null);

        // Portal account moved, and source cleared its account link.
        $this->assertSame($portalUser->id, $target->user_id);
        $this->assertNull($sourceArchived->user_id);
        $this->assertSame('active', $portalUser->fresh()->status);

        // Enrolments: target owns its original plus moved year; conflicting year stays on source.
        $this->assertDatabaseHas('student_enrollments', ['id' => $sourceOtherYearEnrollment->id, 'student_id' => $target->id]);
        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $source->id, 'academic_year_id' => $year->id,
        ]);
        $this->assertSame(2, StudentEnrollment::withoutGlobalScopes()->where('student_id', $target->id)->count());

        // Attendance records: conflicting session stays on source; other session moved.
        $this->assertDatabaseHas('attendance_records', ['id' => $targetAttendance->id, 'student_id' => $target->id]);
        $this->assertDatabaseHas('attendance_records', ['id' => $sourceConflictAttendance->id, 'student_id' => $source->id]);
        $this->assertDatabaseHas('attendance_records', ['id' => $sourceMovedAttendance->id, 'student_id' => $target->id]);

        // Exam marks: conflict kept on source; second mark moves.
        $this->assertDatabaseHas('exam_marks', ['id' => $targetMark->id, 'student_id' => $target->id]);
        $this->assertDatabaseHas('exam_marks', ['id' => $sourceConflictMark->id, 'student_id' => $source->id]);
        $this->assertDatabaseHas('exam_marks', ['id' => $sourceMovedMark->id, 'student_id' => $target->id]);

        // LMS course enrolment and assignment submission conflicts preserved; other records move.
        $this->assertDatabaseHas('course_enrollments', ['id' => $sourceConflictEnrollment->id, 'student_id' => $source->id]);
        $this->assertDatabaseHas('course_enrollments', ['id' => $sourceMovedEnrollment->id, 'student_id' => $target->id]);
        $this->assertDatabaseHas('assignment_submissions', ['id' => $sourceConflictSubmission->id, 'student_id' => $source->id]);
        $this->assertDatabaseHas('assignment_submissions', ['id' => $sourceMovedSubmission->id, 'student_id' => $target->id]);

        // Finance identity moved.
        $this->assertDatabaseHas('invoices', ['id' => $sourceInvoice->id, 'student_id' => $target->id]);
        $this->assertDatabaseHas('payments', ['id' => $sourcePayment->id, 'student_id' => $target->id]);

        // Promotion conflict preserved; second-year promotion moved.
        $this->assertSame(2, DB::table('promotion_records')->where('student_id', $target->id)->count());
        $this->assertSame(1, DB::table('promotion_records')->where('student_id', $source->id)->count());

        // Guardians merged and unique guardian attached; source pivot rows gone.
        $this->assertTrue($target->guardians()->where('guardian_id', $sourceOnlyGuardian->id)->exists());
        $this->assertTrue($target->guardians()->where('guardian_id', $sharedGuardian->id)->wherePivot('is_emergency', true)->wherePivot('is_primary', true)->exists());
        $this->assertFalse($target->guardians()->where('guardian_id', $sourceOnlyGuardian->id)->wherePivot('is_primary', true)->exists());
        $this->assertSame(0, DB::table('student_guardians')->where('student_id', $source->id)->count());

        // Merge record and audit trail were stored.
        $merge = StudentMerge::query()->where('source_student_id', $source->id)->firstOrFail();
        $this->assertSame($school->id, $merge->school_id);
        $this->assertSame($target->id, $merge->target_student_id);
        $this->assertSame($registrar->id, $merge->merged_by);
        $this->assertSame('Verified duplicate admission with guardian confirmation.', $merge->reason);
        $this->assertSame('Duplicate', $merge->source_snapshot['attributes']['first_name']);
        $this->assertSame('NAT-4455', $merge->moved_fields['national_id']);
        $this->assertGreaterThan(0, $merge->record_counts['exam_marks']['moved']);
        $this->assertGreaterThan(0, $merge->conflicts['exam_marks']['count']);
        $audit = AuditLog::query()->where('action', 'student.merged')->where('model_id', $target->id)->firstOrFail();
        $this->assertSame('moved', $audit->new_values['portal']['action']);
        $this->assertSame('Kebede', $merge->moved_fields['middle_name']);

        // Archived source redirects to surviving profile; target profile shows merge history.
        $this->actingAs($registrar)
            ->get(route('students.show', $source->id))
            ->assertRedirect(route('students.show', $target))
            ->assertSessionHas('info');
        $this->actingAs($registrar)
            ->get(route('students.show', $target))
            ->assertOk()
            ->assertSee('Merged duplicate records')
            ->assertSee('Duplicate Kebede Learner')
            ->assertSee('Verified duplicate admission with guardian confirmation.');

        // Merged source is excluded from roster and default student queries; archived history row stays.
        $this->actingAs($registrar)
            ->get(route('students.roster'))
            ->assertOk()
            ->assertSee('Primary Kebede Learner')
            ->assertDontSee('Duplicate Kebede Learner');

        $service = app(StudentMergeService::class);
        $this->assertCount(1, Student::query()->where('school_id', $school->id)->get());
        $this->assertCount(0, $service->candidatePairs($school->id));
    }

    public function test_merge_suspends_duplicate_portal_account_when_both_students_have_accounts(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $registrar = $this->userWithRole($school, 'registrar');
        $source = Student::factory()->forSchool($school)->create(['first_name' => 'Portal', 'last_name' => 'Duplicate', 'national_id' => 'DUP-1']);
        $target = Student::factory()->forSchool($school)->create(['first_name' => 'Portal', 'last_name' => 'Primary', 'national_id' => 'DUP-1']);
        $sourceUser = $this->studentUser($school, $source);
        $targetUser = $this->studentUser($school, $target);

        $preview = $this->actingAs($registrar)->get(route('students.merge.preview', [
            'source_student_id' => $source->id, 'target_student_id' => $target->id,
        ]));
        $preview->assertOk()
            ->assertSee('Same national ID')
            ->assertSee('Both records have portal accounts')
            ->assertSee($sourceUser->username)
            ->assertSee($targetUser->username);

        $this->actingAs($registrar)
            ->post(route('students.merge'), [
                'source_student_id' => $source->id,
                'target_student_id' => $target->id,
                'confirm_merge' => '1',
            ])
            ->assertRedirect(route('students.show', $target));

        $this->assertSame($targetUser->id, $target->fresh()->user_id);
        $this->assertSame('active', $targetUser->fresh()->status);
        $this->assertSame($sourceUser->id, Student::withoutGlobalScopes()->withTrashed()->findOrFail($source->id)->user_id);
        $this->assertSame('suspended', $sourceUser->fresh()->status);

        $merge = StudentMerge::query()->where('source_student_id', $source->id)->firstOrFail();
        $this->assertSame(1, $merge->conflicts['portal_account']['count']);
    }

    public function test_merge_endpoint_enforces_confirmation_permissions_and_tenant_boundaries(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $registrar = $this->userWithRole($school, 'registrar');
        $teacher = $this->userWithRole($school, 'teacher');
        $source = Student::factory()->forSchool($school)->create(['first_name' => 'Guard', 'last_name' => 'Source']);
        $target = Student::factory()->forSchool($school)->create(['first_name' => 'Guard', 'last_name' => 'Target']);
        $otherStudent = Student::factory()->forSchool($otherSchool)->create();

        // Teacher cannot merge without students.merge.
        $payload = [
            'source_student_id' => $source->id,
            'target_student_id' => $target->id,
            'confirm_merge' => '1',
        ];
        $this->actingAs($teacher)->post(route('students.merge'), $payload)->assertForbidden();

        // Confirmation checkbox is required.
        $this->actingAs($registrar)
            ->post(route('students.merge'), [
                'source_student_id' => $source->id,
                'target_student_id' => $target->id,
            ])
            ->assertSessionHasErrors('confirm_merge');
        $this->assertDatabaseCount('student_merges', 0);

        // Cannot merge a record into itself.
        $this->actingAs($registrar)
            ->post(route('students.merge'), [
                'source_student_id' => $source->id,
                'target_student_id' => $source->id,
                'confirm_merge' => '1',
            ])
            ->assertSessionHasErrors('target_student_id');

        // Cross-school target/source is not resolvable.
        $this->actingAs($registrar)
            ->post(route('students.merge'), [
                'source_student_id' => $source->id,
                'target_student_id' => $otherStudent->id,
                'confirm_merge' => '1',
            ])
            ->assertNotFound();
        $this->actingAs($registrar)
            ->post(route('students.merge'), [
                'source_student_id' => $otherStudent->id,
                'target_student_id' => $target->id,
                'confirm_merge' => '1',
            ])
            ->assertNotFound();
        $this->assertDatabaseCount('student_merges', 0);

        // Service refuses archived records and self merges.
        $service = app(StudentMergeService::class);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('cannot be merged into itself');
        $service->merge($source, $source, $school->id);
    }
}
