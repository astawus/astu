<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\GradingRule;
use App\Models\GradingScale;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PromotionRecord;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StudentPerformanceMonitoringTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    protected function buildMonitoringFixture(?School $school = null): array
    {
        $school ??= School::factory()->create(['name' => 'Monitoring Academy']);
        $structure = $this->academicSetup($school);
        $year = $structure['year'];
        $grade = $structure['grade'];
        $section = $structure['section'];
        $subject = $structure['subject'];
        $term = $structure['term'];

        $year->update([
            'name' => '2025/2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
            'is_current' => true,
            'status' => 'active',
        ]);
        $term->update([
            'name' => 'Term 1',
            'sequence' => 1,
            'start_date' => '2025-09-15',
            'end_date' => '2026-01-30',
            'is_current' => true,
        ]);

        $english = Subject::factory()->forGrade($grade)->create([
            'name' => 'English',
            'code' => 'ENG-MON',
        ]);

        $scale = GradingScale::query()->create([
            'school_id' => $school->id,
            'name' => 'Default Scale',
            'is_default' => true,
        ]);
        GradingRule::query()->create([
            'grading_scale_id' => $scale->id,
            'min_score' => 0,
            'max_score' => 49.99,
            'grade' => 'F',
            'grade_point' => 0,
            'remark' => 'Needs improvement',
        ]);
        GradingRule::query()->create([
            'grading_scale_id' => $scale->id,
            'min_score' => 50,
            'max_score' => 100,
            'grade' => 'A',
            'grade_point' => 4,
            'remark' => 'Excellent',
        ]);

        $student = $this->enrolledStudent($school, $year, $grade, $section, [
            'first_name' => 'Hana',
            'last_name' => 'Tesfaye',
            'student_number' => 'MON-001',
        ]);

        $mathExam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'title' => 'Mathematics Mid-term',
            'type' => 'mid_term',
            'exam_date' => '2025-10-15',
            'max_marks' => 100,
        ]);
        ExamMark::factory()->create([
            'exam_id' => $mathExam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 82,
        ]);

        $englishExam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'subject_id' => $english->id,
            'title' => 'English Mid-term',
            'type' => 'mid_term',
            'exam_date' => '2025-10-20',
            'max_marks' => 100,
        ]);
        ExamMark::factory()->create([
            'exam_id' => $englishExam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 68,
        ]);

        // Unpublished marks must never appear in monitoring averages, exams or trends.
        $unpublishedExam = Exam::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'title' => 'Unpublished Quiz',
            'type' => 'class_test',
            'exam_date' => '2025-11-05',
            'max_marks' => 100,
        ]);
        ExamMark::factory()->create([
            'exam_id' => $unpublishedExam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 20,
        ]);

        $previousYear = AcademicYear::factory()->create([
            'school_id' => $school->id,
            'name' => '2024/2025',
            'start_date' => '2024-09-01',
            'end_date' => '2025-06-30',
            'is_current' => false,
            'status' => 'archived',
        ]);
        $previousTerm = AcademicTerm::factory()->forYear($previousYear)->create([
            'name' => 'Term 1',
            'sequence' => 1,
            'start_date' => '2024-09-15',
            'end_date' => '2025-01-30',
            'is_current' => false,
        ]);
        StudentEnrollment::factory()->create([
            'student_id' => $student->id,
            'school_id' => $school->id,
            'academic_year_id' => $previousYear->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'status' => 'completed',
            'enrolled_on' => '2024-09-01',
            'left_on' => '2025-06-30',
        ]);

        $previousExam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $previousYear->id,
            'academic_term_id' => $previousTerm->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'title' => 'Previous Final',
            'type' => 'final',
            'exam_date' => '2024-12-10',
            'max_marks' => 100,
        ]);
        ExamMark::factory()->create([
            'exam_id' => $previousExam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 70,
        ]);

        $previousSession = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $previousYear->id,
            'academic_term_id' => $previousTerm->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'date' => '2024-10-05',
        ]);
        AttendanceRecord::factory()->create([
            'attendance_session_id' => $previousSession->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        $currentStatuses = [
            '2025-10-01' => 'present',
            '2025-10-02' => 'late',
            '2025-10-03' => 'absent',
            '2025-10-04' => 'absent',
        ];

        foreach ($currentStatuses as $date => $status) {
            $session = AttendanceSession::factory()->create([
                'school_id' => $school->id,
                'academic_year_id' => $year->id,
                'academic_term_id' => $term->id,
                'grade_level_id' => $grade->id,
                'section_id' => $section->id,
                'subject_id' => $subject->id,
                'date' => $date,
            ]);
            AttendanceRecord::factory()->create([
                'attendance_session_id' => $session->id,
                'school_id' => $school->id,
                'student_id' => $student->id,
                'status' => $status,
            ]);
        }

        $course = Course::factory()->create([
            'school_id' => $school->id,
            'title' => 'Advanced Physics',
            'code' => 'PHY-MON',
            'status' => 'published',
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
            'is_published' => true,
        ]);
        AssignmentSubmission::factory()->create([
            'school_id' => $school->id,
            'assignment_id' => $assignment->id,
            'student_id' => $student->id,
            'status' => 'submitted',
            'submitted_at' => now()->subDay(),
        ]);

        $promotion = PromotionRecord::query()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'from_grade_level_id' => $grade->id,
            'to_grade_level_id' => $grade->id,
            'decision' => 'promote',
            'average' => 75.0,
            'attendance_rate' => 50.0,
            'decided_at' => now(),
            'remarks' => 'Meets promotion criteria.',
        ]);

        return [
            'school' => $school,
            'year' => $year,
            'grade' => $grade,
            'section' => $section,
            'subject' => $subject,
            'term' => $term,
            'english' => $english,
            'student' => $student,
            'previousYear' => $previousYear,
            'previousTerm' => $previousTerm,
            'course' => $course,
            'assignment' => $assignment,
            'promotion' => $promotion,
        ];
    }

    public function test_student_monitoring_dashboard_integrates_academic_attendance_lms_and_progression_data(): void
    {
        $this->seedAccessControl();
        $fixture = $this->buildMonitoringFixture();
        $admin = $this->userWithRole($fixture['school'], 'school_admin');

        $response = $this->actingAs($admin)->get(route('analytics.students.show', [
            'student' => $fixture['student'],
            'academic_year_id' => $fixture['year']->id,
        ]));

        $response->assertOk()
            ->assertSee('Hana')
            ->assertSee('MON-001')
            ->assertSee('Student monitoring')
            ->assertSee('Attendance follow-up required')
            ->assertSee('Subject results')
            ->assertSee('Mathematics')
            ->assertSee('English')
            ->assertSee('Mathematics Mid-term')
            ->assertSee('English Mid-term')
            ->assertDontSee('Unpublished Quiz')
            ->assertSee('Term averages')
            ->assertSee('Examination scores')
            ->assertSee('Historical comparison across academic years')
            ->assertSee('2024/2025')
            ->assertSee('2025/2026')
            ->assertSee('Advanced Physics')
            ->assertSee('Motion Worksheet')
            ->assertSee('Assignment completion')
            ->assertSee('LMS activity and course progress')
            ->assertSee('Enrolment history')
            ->assertSee('Academic progression and promotion decisions')
            ->assertSee('Promote')
            ->assertSee('studentPerformanceChart', false)
            ->assertSee('studentTrendData', false)
            ->assertSee('role="img"', false)
            ->assertSee('aria-describedby="studentTrendData"', false)
            ->assertSee('Student performance and attendance trend', false)
            ->assertSee('Student performance and attendance trend data')
            ->assertSee('View chart data');

        $response->assertViewHas('year', fn (?AcademicYear $year) => $year?->id === $fixture['year']->id);

        $response->assertViewHas('annualSummary', function (array $summary): bool {
            return $summary['average'] === 75.0
                && count($summary['rows']) === 2
                && $summary['grade'] !== null
                && $summary['grade']['grade'] === 'A'
                && $summary['total_obtained'] === 150.0
                && $summary['total_maximum'] === 200.0;
        });

        $response->assertViewHas('examRows', function (array $rows): bool {
            $titles = collect($rows)->pluck('title')->sort()->values()->all();

            return count($rows) === 2
                && $titles === ['English Mid-term', 'Mathematics Mid-term']
                && collect($rows)->firstWhere('title', 'English Mid-term')['percentage'] === 68.0;
        });

        $response->assertViewHas('termRows', function ($rows) use ($fixture): bool {
            $row = $rows->first();

            return $rows->count() === 1
                && $row !== null
                && $row['term']->id === $fixture['term']->id
                && $row['summary']['average'] === 75.0
                && $row['attendance'] !== null
                && $row['attendance']['rate'] === 50.0
                && $row['attendance']['absence_rate'] === 50.0;
        });

        $response->assertViewHas('attendanceYear', function (array $attendance) use ($fixture): bool {
            $summary = $attendance['summary'];

            return $summary['present'] === 1
                && $summary['late'] === 1
                && $summary['absent'] === 2
                && $summary['excused'] === 0
                && $summary['total'] === 4
                && $summary['rate'] === 50.0
                && $summary['absence_rate'] === 50.0
                && $attendance['consecutive_absences'] === 2
                && $attendance['requires_followup'] === true
                && collect($attendance['followup_reasons'])->contains(fn (string $reason) => str_contains($reason, 'Attendance rate below 75%'))
                && ($attendance['by_term'][$fixture['term']->id]['total'] ?? null) === 4;
        });

        $response->assertViewHas('assignments', function (array $assignments): bool {
            $row = $assignments['rows']->first();

            return $assignments['total'] === 1
                && $assignments['submitted'] === 1
                && $assignments['overdue'] === 0
                && $assignments['completion_rate'] === 100.0
                && $row !== null
                && $row['assignment']->title === 'Motion Worksheet'
                && $row['status'] === 'submitted';
        });

        $response->assertViewHas('learning', function (array $learning): bool {
            $totals = $learning['totals'];

            return $totals['courses'] === 1
                && $totals['lessons_total'] === 1
                && $totals['lessons_completed'] === 1
                && $totals['lesson_rate'] === 100.0
                && $totals['assignments_total'] === 1
                && $totals['assignments_submitted'] === 1
                && $totals['assignment_rate'] === 100.0
                && $learning['rows']->first()['course']->title === 'Advanced Physics';
        });

        $response->assertViewHas('history', function ($history) use ($fixture): bool {
            $previous = $history->firstWhere('year.id', $fixture['previousYear']->id);
            $current = $history->firstWhere('year.id', $fixture['year']->id);

            return $history->count() === 2
                && $previous !== null
                && $previous['average'] === 70.0
                && $previous['attendance_rate'] === 100.0
                && $previous['absence_rate'] === 0.0
                && $previous['promotion_decision'] === null
                && $previous['terms']->first()['average'] === 70.0
                && $current !== null
                && $current['average'] === 75.0
                && $current['attendance_rate'] === 50.0
                && $current['requires_followup'] === true
                && $current['promotion_decision'] === 'promote'
                && $current['terms']->first()['attendance_rate'] === 50.0;
        });

        $response->assertViewHas('trend', function (array $trend): bool {
            return $trend['labels'] === ['2024/2025 - Term 1', '2025/2026 - Term 1']
                && $trend['averages'] === [70.0, 75.0]
                && $trend['attendance_rates'] === [100.0, 50.0]
                && $trend['absence_rates'] === [0.0, 50.0]
                && count($trend['rows']) === 2;
        });

        $response->assertViewHas('progression', function (array $progression) use ($fixture): bool {
            $promotion = $progression['promotions']->first();

            return $progression['enrollments']->count() === 2
                && $progression['promotions']->count() === 1
                && $promotion['record']->decision === 'promote'
                && $promotion['record']->average === '75.00'
                && $promotion['year']?->id === $fixture['year']->id;
        });

        // Selecting a previous academic year scopes the current-year figures to that year.
        $previous = $this->actingAs($admin)->get(route('analytics.students.show', [
            'student' => $fixture['student'],
            'academic_year_id' => $fixture['previousYear']->id,
        ]));

        $previous->assertOk()
            ->assertSee('Previous Final')
            ->assertSee('2024/2025');

        $previous->assertViewHas('year', fn (?AcademicYear $year) => $year?->id === $fixture['previousYear']->id);
        $previous->assertViewHas('annualSummary', fn (array $summary): bool => $summary['average'] === 70.0
            && count($summary['rows']) === 1
            && $summary['grade']['grade'] === 'A');
        $previous->assertViewHas('attendanceYear', fn (array $attendance): bool => $attendance['summary']['rate'] === 100.0
            && $attendance['summary']['total'] === 1
            && $attendance['requires_followup'] === false);
    }

    public function test_student_monitoring_list_filters_students_and_uses_selected_year_data(): void
    {
        $this->seedAccessControl();
        $fixture = $this->buildMonitoringFixture();
        $admin = $this->userWithRole($fixture['school'], 'school_admin');

        $inactive = Student::factory()->forSchool($fixture['school'])->create([
            'first_name' => 'Inactive',
            'last_name' => 'Learner',
            'student_number' => 'MON-002',
            'status' => 'inactive',
        ]);

        $otherSchool = School::factory()->create(['name' => 'Other Monitoring School']);
        Student::factory()->forSchool($otherSchool)->create([
            'first_name' => 'Foreign',
            'last_name' => 'Student',
            'student_number' => 'OTH-123',
        ]);

        $all = $this->actingAs($admin)->get(route('analytics.students.index', [
            'academic_year_id' => $fixture['year']->id,
        ]));

        $all->assertOk()
            ->assertSee('Student performance monitoring')
            ->assertSee('MON-001')
            ->assertSee('MON-002')
            ->assertSee('Open dashboard')
            ->assertDontSee('OTH-123');

        $all->assertViewHas('students', fn ($students): bool => $students->total() === 2);
        $all->assertViewHas('averages', fn (array $averages): bool => ($averages[$fixture['student']->id] ?? null) === 75.0);
        $all->assertViewHas('attendanceRates', fn (array $rates): bool => ($rates[$fixture['student']->id] ?? null) === 50.0);

        // Text search narrows to one student and links to the dashboard for the selected year.
        $search = $this->actingAs($admin)->get(route('analytics.students.index', [
            'q' => 'Hana',
            'academic_year_id' => $fixture['year']->id,
        ]));

        $search->assertOk()
            ->assertSee('MON-001')
            ->assertDontSee('MON-002')
            ->assertSee(route('analytics.students.show', [
                'student' => $fixture['student'],
                'academic_year_id' => $fixture['year']->id,
            ]), false);
        $search->assertViewHas('students', fn ($students): bool => $students->total() === 1);

        $noMatch = $this->actingAs($admin)->get(route('analytics.students.index', ['q' => 'No Such Student']));
        $noMatch->assertOk()
            ->assertSee('No students match the selected filters.');
        $noMatch->assertViewHas('students', fn ($students): bool => $students->total() === 0);

        // Status and grade filters use explicit school scoping.
        $statusFilter = $this->actingAs($admin)->get(route('analytics.students.index', ['status' => 'inactive']));
        $statusFilter->assertOk()
            ->assertSee('MON-002')
            ->assertDontSee('MON-001');
        $statusFilter->assertViewHas('students', fn ($students): bool => $students->total() === 1
            && $students->first()->id === $inactive->id);

        $gradeFilter = $this->actingAs($admin)->get(route('analytics.students.index', [
            'grade_level_id' => $fixture['grade']->id,
        ]));
        $gradeFilter->assertOk();
        $gradeFilter->assertViewHas('students', fn ($students): bool => $students->total() === 1
            && $students->first()->id === $fixture['student']->id);

        $sectionFilter = $this->actingAs($admin)->get(route('analytics.students.index', [
            'section_id' => $fixture['section']->id,
        ]));
        $sectionFilter->assertOk();
        $sectionFilter->assertViewHas('students', fn ($students): bool => $students->total() === 1
            && $students->first()->id === $fixture['student']->id);

        // Selecting a previous year recalculates both averages and attendance rates.
        $previousYear = $this->actingAs($admin)->get(route('analytics.students.index', [
            'q' => 'Hana',
            'academic_year_id' => $fixture['previousYear']->id,
        ]));

        $previousYear->assertOk();
        $previousYear->assertViewHas('averages', fn (array $averages): bool => ($averages[$fixture['student']->id] ?? null) === 70.0);
        $previousYear->assertViewHas('attendanceRates', fn (array $rates): bool => ($rates[$fixture['student']->id] ?? null) === 100.0);
    }

    public function test_student_monitoring_requires_permission_and_blocks_cross_school_access(): void
    {
        $this->seedAccessControl();
        $fixture = $this->buildMonitoringFixture();
        $admin = $this->userWithRole($fixture['school'], 'school_admin');

        $studentUser = $this->userWithRole($fixture['school'], 'student');
        $teacher = $this->userWithRole($fixture['school'], 'teacher');
        $principal = $this->userWithRole($fixture['school'], 'principal');

        $this->actingAs($studentUser)->get(route('analytics.students.index'))->assertForbidden();
        $this->actingAs($studentUser)->get(route('analytics.students.show', $fixture['student']))->assertForbidden();
        $this->actingAs($teacher)->get(route('analytics.students.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('analytics.students.show', $fixture['student']))->assertForbidden();
        $this->actingAs($principal)->get(route('analytics.students.index'))->assertOk();

        auth()->logout();
        $this->get(route('analytics.students.index'))->assertRedirect(route('login'));

        // School-scoped admins cannot inspect students or years belonging to another school.
        $otherSchool = School::factory()->create(['name' => 'Unrelated Academy']);
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');
        $otherStructure = $this->academicSetup($otherSchool);
        $otherStudent = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section'], [
            'first_name' => 'Unrelated',
            'last_name' => 'Pupil',
            'student_number' => 'OTH-777',
        ]);

        $this->actingAs($otherAdmin)
            ->get(route('analytics.students.show', $fixture['student']))
            ->assertNotFound();
        $this->actingAs($otherAdmin)
            ->get(route('analytics.students.index'))
            ->assertOk()
            ->assertSee('OTH-777')
            ->assertDontSee('MON-001');

        $this->actingAs($admin)
            ->get(route('analytics.students.show', [
                'student' => $fixture['student'],
                'academic_year_id' => $otherStructure['year']->id,
            ]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('analytics.students.show', [
                'student' => $fixture['student'],
                'academic_year_id' => 999999,
            ]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('analytics.students.show', $otherStudent))
            ->assertNotFound();
    }

    public function test_student_monitoring_handles_students_without_academic_records(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create(['name' => 'Empty Monitoring School']);
        $student = Student::factory()->forSchool($school)->create([
            'first_name' => 'New',
            'middle_name' => null,
            'last_name' => 'Arrival',
            'student_number' => 'MON-EMPTY',
        ]);
        $admin = $this->userWithRole($school, 'school_admin');

        $response = $this->actingAs($admin)->get(route('analytics.students.show', $student));

        $response->assertOk()
            ->assertSee('New Arrival')
            ->assertSee('No published results for this academic year.')
            ->assertSee('No terms configured for this academic year.')
            ->assertSee('No published examination scores.')
            ->assertSee('No published assignments for enrolled courses yet.')
            ->assertSee('No LMS course enrolment recorded.')
            ->assertSee('No promotion decisions recorded.')
            ->assertDontSee('studentPerformanceChart', false)
            ->assertDontSee('Attendance follow-up required');

        $response->assertViewHas('year', null);
        $response->assertViewHas('annualSummary', fn (array $summary): bool => $summary['average'] === null
            && $summary['grade'] === null
            && $summary['rows'] === []);
        $response->assertViewHas('attendanceYear', fn (array $attendance): bool => $attendance['summary']['total'] === 0
            && $attendance['summary']['rate'] === null
            && $attendance['summary']['absence_rate'] === null
            && $attendance['requires_followup'] === false);
        $response->assertViewHas('history', fn ($history): bool => $history->isEmpty());
        $response->assertViewHas('trend', fn (array $trend): bool => $trend['rows'] === [] && $trend['labels'] === []);

        // With an academic year configured but no terms or records, the page still renders cleanly.
        AcademicYear::factory()->create([
            'school_id' => $school->id,
            'name' => '2026/2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
            'status' => 'active',
        ]);

        $withYear = $this->actingAs($admin)->get(route('analytics.students.show', $student));

        $withYear->assertOk()
            ->assertSee('2026/2027')
            ->assertSee('No terms configured for this academic year.')
            ->assertDontSee('studentPerformanceChart', false);

        $withYear->assertViewHas('year', fn (?AcademicYear $year) => $year?->name === '2026/2027');
        $withYear->assertViewHas('terms', fn ($terms): bool => $terms->isEmpty());
    }
}
