<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\LibraryTitle;
use App\Models\LmsMaterial;
use App\Models\LmsPackage;
use App\Models\LmsPackageAttempt;
use App\Models\NotificationOutbox;
use App\Models\Payment;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\School;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\TimetableSession;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ParentPortalExperienceTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array{0: User, 1: Guardian}
     */
    protected function parentAccount(School $school, Student $student, array $guardianAttributes = [], array $pivot = []): array
    {
        $parentUser = $this->userWithRole($school, 'parent');
        $guardian = Guardian::factory()->verified()->create(array_merge([
            'user_id' => $parentUser->id,
            'phone' => '+251911110001',
        ], $guardianAttributes));

        $student->guardians()->attach($guardian->id, array_merge([
            'relationship' => 'Mother',
            'is_primary' => true,
            'is_emergency' => false,
        ], $pivot));

        return [$parentUser, $guardian];
    }

    protected function outbox(School $school, array $attributes): NotificationOutbox
    {
        return NotificationOutbox::withoutGlobalScopes()->create(array_merge([
            'school_id' => $school->id,
            'channel' => 'sms',
            'status' => NotificationOutbox::STATUS_QUEUED,
            'attempts' => 0,
            'max_attempts' => 3,
            'available_at' => now(),
        ], $attributes));
    }

    public function test_parent_can_browse_linked_child_academic_attendance_lms_financial_and_communication_views(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create([
            'name' => 'Cover Academy',
            'address' => 'Bole Road',
            'city' => 'Addis Ababa',
            'telephone' => '+251111000555',
            'official_email' => 'office@cover.test',
            'website' => 'https://cover.test',
            'principal_name' => 'Dr. Lead',
        ]);
        $otherSchool = School::factory()->create(['name' => 'Other School Academy']);
        $structure = $this->academicSetup($school);
        $otherStructure = $this->academicSetup($otherSchool);

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Abebe',
            'middle_name' => null,
            'last_name' => 'Kebede',
        ]);
        $otherStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Hidden',
            'last_name' => 'Sibling',
        ]);
        $otherSchoolStudent = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section']);

        [$parentUser, $guardian] = $this->parentAccount($school, $student, [
            'full_name' => 'Mekdes Kebede',
            'phone' => '+251911110001',
        ]);
        $otherGuardian = Guardian::factory()->verified()->create(['phone' => '+251911119999']);

        $teacherUser = $this->userWithRole($school, 'teacher', ['name' => 'Teacher Account']);
        $teacher = Teacher::factory()->forSchool($school)->create([
            'user_id' => $teacherUser->id,
            'first_name' => 'Tadesse',
            'middle_name' => null,
            'last_name' => 'Instructor',
            'email' => 'tadesse@cover.test',
            'status' => 'active',
        ]);
        $structure['section']->update(['class_teacher_id' => $teacher->id]);

        TeacherAssignment::query()->create([
            'school_id' => $school->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $structure['subject']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'academic_year_id' => $structure['year']->id,
        ]);

        $this->userWithRole($school, 'principal', ['name' => 'Principal Cover']);

        $course = Course::factory()->published()->create([
            'school_id' => $school->id,
            'instructor_id' => $teacher->id,
            'subject_id' => $structure['subject']->id,
            'grade_level_id' => $structure['grade']->id,
            'title' => 'Advanced Physics',
            'code' => 'PHY-58',
        ]);

        CourseEnrollment::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'student_id' => $student->id,
            'status' => 'active',
            'enrolled_at' => now()->subMonth(),
        ]);

        $lesson = Lesson::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Kinematics Lesson',
            'is_published' => true,
        ]);
        LessonProgress::query()->create([
            'school_id' => $school->id,
            'lesson_id' => $lesson->id,
            'student_id' => $student->id,
            'is_completed' => true,
            'completed_at' => now()->subDays(2),
        ]);

        $assignment = Assignment::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Motion Worksheet',
            'due_at' => now()->addDays(2),
            'max_marks' => 20,
            'is_published' => true,
        ]);
        AssignmentSubmission::factory()->graded(18)->create([
            'school_id' => $school->id,
            'assignment_id' => $assignment->id,
            'student_id' => $student->id,
            'feedback' => 'Well reasoned',
            'submitted_at' => now()->subDay(),
        ]);
        Assignment::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Overdue Lab Report',
            'due_at' => now()->subDays(2),
            'is_published' => true,
        ]);
        Assignment::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Hidden Draft Assignment',
            'due_at' => now()->addDay(),
            'is_published' => false,
        ]);

        $quiz = Quiz::query()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Forces Quiz',
            'is_published' => true,
        ]);
        QuizAttempt::query()->create([
            'school_id' => $school->id,
            'quiz_id' => $quiz->id,
            'student_id' => $student->id,
            'status' => 'submitted',
            'score' => 8,
            'max_score' => 10,
            'started_at' => now()->subHour(),
            'submitted_at' => now()->subMinutes(30),
        ]);

        $package = LmsPackage::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'lesson_id' => $lesson->id,
        ]);
        LmsPackageAttempt::factory()->create([
            'school_id' => $school->id,
            'lms_package_id' => $package->id,
            'student_id' => $student->id,
            'completion_status' => 'completed',
            'attempt_count' => 1,
            'started_at' => now()->subDay(),
            'last_committed_at' => now()->subDay(),
            'completed_at' => now()->subDay(),
        ]);

        LmsMaterial::query()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'subject_id' => $structure['subject']->id,
            'grade_level_id' => $structure['grade']->id,
            'uploaded_by' => $teacherUser->id,
            'title' => 'Physics Notes PDF',
            'description' => 'Kinematics summary',
            'category' => 'notes',
            'file_path' => 'lms/materials/physics-notes.pdf',
            'original_name' => 'physics-notes.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 2048,
            'download_count' => 7,
            'status' => 'active',
        ]);

        $otherGrade = GradeLevel::factory()->create([
            'school_id' => $school->id,
            'name' => 'Grade 10',
            'level' => 10,
        ]);
        LmsMaterial::query()->create([
            'school_id' => $school->id,
            'grade_level_id' => $otherGrade->id,
            'title' => 'Other Grade Secret Material',
            'category' => 'notes',
            'file_path' => 'lms/materials/other-grade.pdf',
            'original_name' => 'other-grade.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'download_count' => 1,
            'status' => 'active',
        ]);

        $title = LibraryTitle::factory()->forSchool($school)->create([
            'title' => 'Physics Reference',
            'loan_days' => 14,
            'fine_per_day' => 5,
        ]);
        $copy = LibraryCopy::factory()->forTitle($title)->create([
            'barcode' => 'LIB-58-001',
            'status' => LibraryCopy::STATUS_ON_LOAN,
        ]);
        LibraryLoan::factory()->create([
            'school_id' => $school->id,
            'library_copy_id' => $copy->id,
            'student_id' => $student->id,
            'issued_by' => $teacherUser->id,
            'borrowed_at' => now()->subDays(17),
            'due_date' => today()->subDays(3)->toDateString(),
            'status' => LibraryLoan::STATUS_BORROWED,
        ]);

        TimetableSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'start_time' => '08:00:00',
            'end_time' => '08:45:00',
        ]);

        Announcement::factory()->create([
            'school_id' => $school->id,
            'title' => 'Parents Meeting Notice',
            'audience' => 'parents',
            'publish_at' => now()->subHour(),
            'expires_at' => now()->addDay(),
            'is_published' => true,
        ]);
        Announcement::factory()->create([
            'school_id' => $school->id,
            'title' => 'School Sports Day',
            'audience' => 'all',
            'publish_at' => now()->subHour(),
            'is_published' => true,
        ]);
        Announcement::factory()->create([
            'school_id' => $school->id,
            'title' => 'Community Open Day',
            'audience' => 'public',
            'publish_at' => now()->subHour(),
            'is_published' => true,
        ]);
        Announcement::factory()->create([
            'school_id' => $school->id,
            'title' => 'Staff Only Draft',
            'audience' => 'staff',
            'publish_at' => now()->subHour(),
            'is_published' => true,
        ]);
        Announcement::factory()->create([
            'school_id' => $school->id,
            'title' => 'Unpublished Parent Draft',
            'audience' => 'parents',
            'publish_at' => now()->subHour(),
            'is_published' => false,
        ]);
        Announcement::factory()->create([
            'school_id' => $school->id,
            'title' => 'Future Parent Notice',
            'audience' => 'parents',
            'publish_at' => now()->addDay(),
            'is_published' => true,
        ]);
        Announcement::factory()->create([
            'school_id' => $school->id,
            'title' => 'Expired Parent Notice',
            'audience' => 'parents',
            'publish_at' => now()->subDays(2),
            'expires_at' => now()->subHour(),
            'is_published' => true,
        ]);
        Announcement::factory()->create([
            'school_id' => $otherSchool->id,
            'title' => 'Other School Parent Notice',
            'audience' => 'parents',
            'publish_at' => now()->subHour(),
            'is_published' => true,
        ]);

        $schoolInvoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'invoice_number' => 'INV-COVER-001',
            'category' => 'school',
            'description' => 'Term fee',
            'amount' => 1000,
            'amount_paid' => 0,
            'balance' => 1000,
            'due_date' => now()->addDays(5)->toDateString(),
            'status' => 'unpaid',
        ]);
        $lmsInvoice = Invoice::factory()->lms(500)->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'invoice_number' => 'INV-COVER-002',
            'amount_paid' => 300,
            'balance' => 200,
            'status' => 'partial',
        ]);
        Payment::factory()->verified()->create([
            'school_id' => $school->id,
            'invoice_id' => $schoolInvoice->id,
            'student_id' => $student->id,
            'amount' => 250,
            'method' => 'manual',
            'reference' => 'REF-COVER-VERIFIED',
            'paid_at' => now()->subDays(2),
            'verified_by' => $teacherUser->id,
            'verified_at' => now()->subDay(),
        ]);
        Payment::factory()->create([
            'school_id' => $school->id,
            'invoice_id' => $lmsInvoice->id,
            'student_id' => $student->id,
            'amount' => 100,
            'method' => 'manual',
            'reference' => 'REF-COVER-PENDING',
            'paid_at' => now(),
            'status' => 'pending',
        ]);
        Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $otherStudent->id,
            'invoice_number' => 'INV-OTHER-999',
            'description' => 'Other child fee',
        ]);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'title' => 'Midterm Physics',
            'type' => 'midterm',
            'exam_date' => now()->subDays(10)->toDateString(),
            'max_marks' => 100,
        ]);
        ExamMark::factory()->create([
            'school_id' => $school->id,
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'marks_obtained' => 78,
            'is_absent' => false,
        ]);

        $attendanceSession = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => $structure['year']->start_date->copy()->addDays(4)->toDateString(),
            'session_label' => 'Period 1',
        ]);
        AttendanceRecord::factory()->create([
            'attendance_session_id' => $attendanceSession->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        $this->outbox($school, [
            'event_type' => 'attendance.absence',
            'idempotency_key' => 'absence:cover:1',
            'recipient_name' => $guardian->full_name,
            'recipient_phone' => $guardian->phone,
            'body' => 'Absence alert for Abebe Kebede on Monday',
            'status' => NotificationOutbox::STATUS_DELIVERED,
            'provider' => 'sandbox',
            'payload' => [
                'student_id' => $student->id,
                'guardian_id' => $guardian->id,
            ],
        ]);
        $this->outbox($school, [
            'event_type' => 'sms.campaign',
            'idempotency_key' => 'campaign:cover:1',
            'recipient_name' => $guardian->full_name,
            'recipient_phone' => $guardian->phone,
            'body' => 'School broadcast for parents',
            'status' => NotificationOutbox::STATUS_QUEUED,
            'payload' => [
                'campaign_id' => 1,
                'campaign_name' => 'Term Notice',
                'recipient_type' => 'parent',
            ],
        ]);
        $this->outbox($school, [
            'event_type' => 'attendance.absence',
            'idempotency_key' => 'absence:cover:other-guardian',
            'recipient_name' => $otherGuardian->full_name,
            'recipient_phone' => $otherGuardian->phone,
            'body' => 'Absence alert for other guardian phone',
            'status' => NotificationOutbox::STATUS_QUEUED,
            'payload' => [
                'student_id' => $student->id,
                'guardian_id' => $otherGuardian->id,
            ],
        ]);
        $this->outbox($school, [
            'event_type' => 'sms.campaign',
            'idempotency_key' => 'campaign:cover:other-phone',
            'recipient_name' => 'Other Parent',
            'recipient_phone' => $otherGuardian->phone,
            'body' => 'Other phone parent campaign',
            'status' => NotificationOutbox::STATUS_QUEUED,
            'payload' => ['recipient_type' => 'parent'],
        ]);

        $this->actingAs($parentUser)
            ->get(route('portal.parent.index'))
            ->assertOk()
            ->assertSee('Cover Academy')
            ->assertSee('Abebe Kebede')
            ->assertSee('Mekdes Kebede')
            ->assertDontSee('Hidden Sibling');

        $this->actingAs($parentUser)
            ->get(route('portal.parent.show', $student))
            ->assertOk()
            ->assertSee('Abebe Kebede')
            ->assertSee('Dr. Lead')
            ->assertSee('Bole Road')
            ->assertSee('Parents Meeting Notice')
            ->assertSee('Advanced Physics')
            ->assertSee('SMS notification history (2)')
            ->assertDontSee('Hidden Sibling')
            ->assertDontSee('Other School Parent Notice');

        $this->actingAs($parentUser)
            ->get(route('portal.parent.results', $student))
            ->assertOk()
            ->assertSee('Mathematics')
            ->assertSee('Midterm Physics')
            ->assertSee('Performance graph')
            ->assertSee('aria-label="Subject performance chart:', false)
            ->assertSee('Examination results breakdown')
            ->assertSee('Download report card (PDF)')
            ->assertDontSee('Other School');

        $reportCard = $this->actingAs($parentUser)
            ->get(route('portal.parent.report-card', ['student' => $student, 'academic_year_id' => $structure['year']->id]))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $reportCard->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $reportCard->getContent());

        $this->actingAs($parentUser)
            ->get(route('portal.parent.timetable', $student))
            ->assertOk()
            ->assertSee('Monday')
            ->assertSee('Mathematics')
            ->assertSee('08:00–08:45')
            ->assertSee('Tadesse Instructor');

        $this->actingAs($parentUser)
            ->get(route('portal.parent.assignments', $student))
            ->assertOk()
            ->assertSee('Motion Worksheet')
            ->assertSee('Overdue Lab Report')
            ->assertSee('Graded')
            ->assertSee('Well reasoned')
            ->assertSee('Overdue — not submitted')
            ->assertDontSee('Hidden Draft Assignment');

        $this->actingAs($parentUser)
            ->get(route('portal.parent.learning', $student))
            ->assertOk()
            ->assertSee('Advanced Physics')
            ->assertSee('Tadesse Instructor')
            ->assertSee('1 / 1 lessons')
            ->assertSee('1 / 2 submitted')
            ->assertSee('1 / 1 attempted')
            ->assertSee('Average 80.0%')
            ->assertSee('1 / 1 completed');

        $this->actingAs($parentUser)
            ->get(route('portal.parent.resources', $student))
            ->assertOk()
            ->assertSee('Physics Notes PDF')
            ->assertSee('Physics Reference')
            ->assertSee('LIB-58-001')
            ->assertSee('Estimated overdue fine 15.00 ETB')
            ->assertDontSee('Other Grade Secret Material');

        $this->actingAs($parentUser)
            ->get(route('portal.parent.payments', $student))
            ->assertOk()
            ->assertSee('INV-COVER-001')
            ->assertSee('INV-COVER-002')
            ->assertSee('REF-COVER-VERIFIED')
            ->assertSee('REF-COVER-PENDING')
            ->assertSee('250.00')
            ->assertSee('100.00')
            ->assertDontSee('INV-OTHER-999');

        $this->actingAs($parentUser)
            ->get(route('portal.parent.announcements', $student))
            ->assertOk()
            ->assertSee('Parents Meeting Notice')
            ->assertSee('School Sports Day')
            ->assertSee('Community Open Day')
            ->assertDontSee('Staff Only Draft')
            ->assertDontSee('Unpublished Parent Draft')
            ->assertDontSee('Future Parent Notice')
            ->assertDontSee('Expired Parent Notice')
            ->assertDontSee('Other School Parent Notice');

        $this->actingAs($parentUser)
            ->get(route('portal.parent.teachers', $student))
            ->assertOk()
            ->assertSee('Tadesse Instructor')
            ->assertSee('Class teacher')
            ->assertSee('Subject teacher')
            ->assertSee('Course instructor')
            ->assertSee('Advanced Physics')
            ->assertSee('Principal Cover')
            ->assertSee('tadesse@cover.test')
            ->assertSee('office@cover.test')
            ->assertSee('to='.$teacherUser->id, false);

        $this->actingAs($parentUser)
            ->get(route('portal.parent.notifications', $student))
            ->assertOk()
            ->assertSee('Absence alert for Abebe Kebede on Monday')
            ->assertSee('School broadcast for parents')
            ->assertSee('Delivered')
            ->assertSee('Queued')
            ->assertDontSee('Absence alert for other guardian phone')
            ->assertDontSee('Other phone parent campaign');

        $this->actingAs($parentUser)
            ->get(route('portal.parent.attendance', $student))
            ->assertOk()
            ->assertSee('Attendance history')
            ->assertSee('Period 1')
            ->assertSee('Present');

        $this->assertGreaterThanOrEqual(
            12,
            AuditLog::query()
                ->where('action', 'portal.parent.child_accessed')
                ->where('model_id', $student->id)
                ->count()
        );
        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'portal.parent.child_accessed')
                ->where('model_id', $student->id)
                ->where('description', 'like', '%report-card%')
                ->exists()
        );
    }

    public function test_parent_can_filter_attendance_history_and_select_report_card_periods(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        [$parentUser] = $this->parentAccount($school, $student);

        $presentDate = $structure['year']->start_date->copy()->addDays(2);
        $absentDate = $structure['year']->start_date->copy()->addDays(5);

        $presentSession = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => $presentDate->toDateString(),
            'session_label' => 'Period 1',
        ]);
        AttendanceRecord::factory()->create([
            'attendance_session_id' => $presentSession->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        $absentSession = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => $absentDate->toDateString(),
            'session_label' => 'Period 3',
        ]);
        AttendanceRecord::factory()->create([
            'attendance_session_id' => $absentSession->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'absent',
            'remarks' => 'Medical appointment',
        ]);

        $this->actingAs($parentUser)
            ->get(route('portal.parent.attendance', ['student' => $student, 'status' => 'absent']))
            ->assertOk()
            ->assertSee('Medical appointment')
            ->assertSee('Period 3')
            ->assertDontSee('Period 1')
            ->assertViewHas('records', fn ($records) => $records->total() === 1);

        $this->actingAs($parentUser)
            ->get(route('portal.parent.attendance', [
                'student' => $student,
                'from' => $presentDate->toDateString(),
                'to' => $presentDate->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Period 1')
            ->assertDontSee('Period 3')
            ->assertViewHas('records', fn ($records) => $records->total() === 1);

        $this->actingAs($parentUser)
            ->get(route('portal.parent.attendance', [
                'student' => $student,
                'from' => $absentDate->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Period 3')
            ->assertDontSee('Period 1');

        $this->actingAs($parentUser)
            ->get(route('portal.parent.attendance', ['student' => $student, 'status' => 'unknown-status']))
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $yearPdf = $this->actingAs($parentUser)
            ->get(route('portal.parent.report-card', [
                'student' => $student,
                'academic_year_id' => $structure['year']->id,
                'academic_term_id' => $structure['term']->id,
            ]))
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $yearPdf->getContent());

        $this->actingAs($parentUser)
            ->get(route('portal.parent.report-card', ['student' => $student, 'academic_year_id' => 999999]))
            ->assertNotFound();

        $otherTerm = AcademicTerm::factory()->forYear(AcademicYear::factory()->create([
            'school_id' => $school->id,
            'name' => '2031/2032',
        ]))->create();
        $this->actingAs($parentUser)
            ->get(route('portal.parent.report-card', [
                'student' => $student,
                'academic_year_id' => $structure['year']->id,
                'academic_term_id' => $otherTerm->id,
            ]))
            ->assertNotFound();
    }

    public function test_parent_portal_enforces_linked_child_and_school_boundaries(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $otherStructure = $this->academicSetup($otherSchool);

        $child = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $unrelatedSameSchool = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $secondChild = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $otherSchoolChild = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section']);

        [$parentUser] = $this->parentAccount($school, $child);
        Guardian::query()->where('user_id', $parentUser->id)->firstOrFail()->students()->attach($secondChild->id, [
            'relationship' => 'Mother',
            'is_primary' => true,
            'is_emergency' => false,
        ]);

        $childScopedRoutes = [
            'portal.parent.show',
            'portal.parent.results',
            'portal.parent.report-card',
            'portal.parent.timetable',
            'portal.parent.timetable.pdf',
            'portal.parent.assignments',
            'portal.parent.learning',
            'portal.parent.resources',
            'portal.parent.payments',
            'portal.parent.announcements',
            'portal.parent.teachers',
            'portal.parent.notifications',
            'portal.parent.attendance',
        ];

        foreach ($childScopedRoutes as $routeName) {
            $this->actingAs($parentUser)
                ->get(route($routeName, $unrelatedSameSchool))
                ->assertForbidden();
        }

        foreach ($childScopedRoutes as $routeName) {
            $this->actingAs($parentUser)
                ->get(route($routeName, $otherSchoolChild))
                ->assertNotFound();
        }

        $otherChildInvoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $unrelatedSameSchool->id,
            'invoice_number' => 'INV-BOUNDARY-001',
        ]);

        $this->actingAs($parentUser)
            ->get(route('portal.parent.invoices.show', [$child, $otherChildInvoice]))
            ->assertForbidden();

        $secondChildInvoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $secondChild->id,
            'invoice_number' => 'INV-BOUNDARY-002',
        ]);

        $this->actingAs($parentUser)
            ->get(route('portal.parent.invoices.show', [$child, $secondChildInvoice]))
            ->assertForbidden();

        // A parent role without a guardian profile cannot open the portal.
        $parentWithoutGuardian = $this->userWithRole($school, 'parent');
        $this->actingAs($parentWithoutGuardian)->get(route('portal.parent.index'))->assertForbidden();
        $this->actingAs($parentWithoutGuardian)->get(route('portal.parent.show', $child))->assertForbidden();

        // Student credentials cannot open guardian routes.
        $studentUser = $this->studentUser($school, $child);
        $this->actingAs($studentUser)->get(route('portal.parent.index'))->assertForbidden();
        $this->actingAs($studentUser)->get(route('portal.parent.results', $child))->assertForbidden();
    }

    public function test_message_compose_prefills_only_authorized_parent_recipients(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        [$parentUser] = $this->parentAccount($school, $student);

        $teacherUser = $this->userWithRole($school, 'teacher', ['name' => 'Linked Teacher']);
        $teacher = Teacher::factory()->forSchool($school)->create(['user_id' => $teacherUser->id, 'status' => 'active']);
        TeacherAssignment::query()->create([
            'school_id' => $school->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $structure['subject']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'academic_year_id' => $structure['year']->id,
        ]);
        $principal = $this->userWithRole($school, 'principal', ['name' => 'School Principal']);
        $unassignedTeacher = $this->userWithRole($school, 'teacher', ['name' => 'Unassigned Teacher']);
        $foreignTeacher = $this->userWithRole($otherSchool, 'teacher', ['name' => 'Foreign Teacher']);

        $response = $this->actingAs($parentUser)
            ->get(route('messages.create', ['to' => [$teacherUser->id, $principal->id]]))
            ->assertOk()
            ->assertSee('Linked Teacher')
            ->assertSee('School Principal')
            ->assertDontSee('Unassigned Teacher')
            ->assertDontSee('Foreign Teacher');

        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML((string) $response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($document);

        foreach ([$teacherUser->id, $principal->id] as $recipientId) {
            $checkbox = $xpath->query('//input[@name="recipients[]" and @value="'.$recipientId.'"]');
            $this->assertSame(1, $checkbox->length);
            $this->assertTrue($checkbox->item(0)->hasAttribute('checked'));
        }

        $this->assertSame(0, $xpath->query('//input[@name="recipients[]" and @value="'.$unassignedTeacher->id.'"]')->length);
        $this->assertSame(0, $xpath->query('//input[@name="recipients[]" and @value="'.$foreignTeacher->id.'"]')->length);

        $filteredResponse = $this->actingAs($parentUser)
            ->get(route('messages.create', ['to' => $unassignedTeacher->id]))
            ->assertOk();

        $filteredDocument = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $filteredDocument->loadHTML((string) $filteredResponse->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($filteredDocument);

        $this->assertSame(0, $xpath->query('//input[@name="recipients[]" and @value="'.$unassignedTeacher->id.'"]')->length);
        $this->assertSame(0, $xpath->query('//input[@name="recipients[]" and @checked]')->length);
    }

    public function test_parent_portal_pages_render_clean_empty_states_without_linked_data(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Blank Academy']);
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        [$parentUser] = $this->parentAccount($school, $student);

        $expectedEmptyText = [
            'portal.parent.show' => 'No published results yet.',
            'portal.parent.results' => 'No published results for this academic year.',
            'portal.parent.timetable' => 'No timetable periods have been published',
            'portal.parent.assignments' => 'No published assignments',
            'portal.parent.learning' => 'not enrolled in any LMS course yet',
            'portal.parent.resources' => 'No active e-library materials match',
            'portal.parent.payments' => 'No invoices have been issued for this child.',
            'portal.parent.announcements' => 'No current announcements for parents from this school.',
            'portal.parent.teachers' => 'No teachers are linked to this child yet.',
            'portal.parent.notifications' => 'No SMS messages have been recorded',
            'portal.parent.attendance' => 'No attendance has been recorded yet.',
        ];

        foreach ($expectedEmptyText as $routeName => $text) {
            $this->actingAs($parentUser)
                ->get(route($routeName, $student))
                ->assertOk()
                ->assertSee($text);
        }

        // The report card still generates for a child with no published results.
        $pdf = $this->actingAs($parentUser)
            ->get(route('portal.parent.report-card', $student))
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
    }
}
