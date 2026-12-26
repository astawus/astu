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
use App\Models\GradeLevel;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PromotionRecord;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Services\ComparativeAnalysisService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ComparativeAnalysisTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    protected function buildComparativeFixture(?School $school = null): array
    {
        $school ??= School::factory()->create([
            'name' => 'Alpha Comparative Academy',
            'status' => 'active',
        ]);

        $structure = $this->academicSetup($school);
        $year = $structure['year']->fresh();
        $year->update([
            'name' => '2025/2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
            'is_current' => true,
            'status' => 'active',
        ]);

        $term1 = $structure['term']->fresh();
        $term1->update([
            'name' => 'Term 1',
            'sequence' => 1,
            'start_date' => '2025-09-01',
            'end_date' => '2025-12-15',
            'is_current' => false,
        ]);

        $term2 = AcademicTerm::factory()->forYear($year)->create([
            'name' => 'Term 2',
            'sequence' => 2,
            'start_date' => '2026-01-05',
            'end_date' => '2026-04-03',
            'is_current' => true,
        ]);

        $grade9 = $structure['grade'];
        $section9a = $structure['section'];
        $section9a->update(['name' => 'A']);
        $section9b = Section::factory()->forGrade($grade9)->create(['name' => 'B']);
        $grade10 = GradeLevel::factory()->grade(10)->create(['school_id' => $school->id]);
        $section10a = Section::factory()->forGrade($grade10)->create(['name' => 'A']);

        $mathematics = $structure['subject'];
        $mathematics->update(['name' => 'Mathematics', 'code' => 'MAT-CMP']);
        $english = Subject::factory()->forGrade($grade9)->create([
            'name' => 'English',
            'code' => 'ENG-CMP',
        ]);

        $s1 = $this->enrolledStudent($school, $year, $grade9, $section9a, [
            'first_name' => 'Selam',
            'last_name' => 'Alpha',
            'student_number' => 'CMP-001',
        ]);
        $s2 = $this->enrolledStudent($school, $year, $grade9, $section9a, [
            'first_name' => 'Dawit',
            'last_name' => 'Alpha',
            'student_number' => 'CMP-002',
        ]);
        $s3 = $this->enrolledStudent($school, $year, $grade9, $section9b, [
            'first_name' => 'Hanna',
            'last_name' => 'Alpha',
            'student_number' => 'CMP-003',
        ]);
        $s4 = $this->enrolledStudent($school, $year, $grade10, $section10a, [
            'first_name' => 'Yonas',
            'last_name' => 'Alpha',
            'student_number' => 'CMP-004',
        ]);

        // Term 1 attendance: two records, one present and one absent.
        $this->seedSession($school, $year, $term1, $grade9, $section9a, $mathematics, '2025-10-10', [
            $s1->id => 'present',
            $s2->id => 'absent',
        ]);

        // Term 2 attendance across grades, sections and subjects.
        $this->seedSession($school, $year, $term2, $grade9, $section9a, $mathematics, '2026-02-02', [
            $s1->id => 'present',
            $s2->id => 'absent',
        ]);
        $this->seedSession($school, $year, $term2, $grade9, $section9a, $english, '2026-02-03', [
            $s1->id => 'late',
            $s2->id => 'present',
        ]);
        $this->seedSession($school, $year, $term2, $grade9, $section9b, $mathematics, '2026-02-02', [
            $s3->id => 'absent',
        ]);
        $this->seedSession($school, $year, $term2, $grade10, $section10a, $mathematics, '2026-02-02', [
            $s4->id => 'present',
        ]);

        // Published term 2 examinations.
        $mathExamTerm2 = $this->createExam($school, $year, $term2, $grade9, $section9a, $mathematics);
        $this->seedMark($school, $mathExamTerm2, $s1, 80);
        $this->seedMark($school, $mathExamTerm2, $s2, 40);

        $englishExamTerm2 = $this->createExam($school, $year, $term2, $grade9, $section9a, $english);
        $this->seedMark($school, $englishExamTerm2, $s1, 60);
        $this->seedMark($school, $englishExamTerm2, $s2, 70);

        $mathExamGrade10 = $this->createExam($school, $year, $term2, $grade10, $section10a, $mathematics);
        $this->seedMark($school, $mathExamGrade10, $s4, 90);

        // Term 1 published examination.
        $mathExamTerm1 = $this->createExam($school, $year, $term1, $grade9, $section9a, $mathematics);
        $this->seedMark($school, $mathExamTerm1, $s1, 50);
        $this->seedMark($school, $mathExamTerm1, $s2, 60);

        // A draft examination with a mark must not influence published results.
        $draftExam = Exam::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term2->id,
            'grade_level_id' => $grade9->id,
            'section_id' => $section9a->id,
            'subject_id' => $mathematics->id,
            'title' => 'Draft assessment',
            'max_marks' => 100,
            'pass_marks' => 50,
            'status' => 'draft',
            'published_at' => null,
        ]);
        $this->seedMark($school, $draftExam, $s1, 10);

        PromotionRecord::query()->create([
            'school_id' => $school->id,
            'student_id' => $s1->id,
            'academic_year_id' => $year->id,
            'from_grade_level_id' => $grade9->id,
            'decision' => 'promote',
        ]);
        PromotionRecord::query()->create([
            'school_id' => $school->id,
            'student_id' => $s2->id,
            'academic_year_id' => $year->id,
            'from_grade_level_id' => $grade9->id,
            'decision' => 'repeat',
        ]);
        PromotionRecord::query()->create([
            'school_id' => $school->id,
            'student_id' => $s3->id,
            'academic_year_id' => $year->id,
            'from_grade_level_id' => $grade9->id,
            'decision' => 'promote',
        ]);
        PromotionRecord::query()->create([
            'school_id' => $school->id,
            'student_id' => $s4->id,
            'academic_year_id' => $year->id,
            'from_grade_level_id' => $grade10->id,
            'decision' => 'graduate',
        ]);

        // LMS activity recorded during term 2.
        $algebra = Course::factory()->published()->create([
            'school_id' => $school->id,
            'subject_id' => $mathematics->id,
            'title' => 'Algebra Foundations',
            'code' => 'ALG-CMP',
        ]);
        $reading = Course::factory()->published()->create([
            'school_id' => $school->id,
            'subject_id' => $english->id,
            'title' => 'Reading Skills',
            'code' => 'READ-CMP',
        ]);

        CourseEnrollment::factory()->create([
            'course_id' => $algebra->id,
            'school_id' => $school->id,
            'student_id' => $s1->id,
            'status' => 'completed',
            'enrolled_at' => '2026-01-10 09:00:00',
            'completed_at' => '2026-02-10 09:00:00',
        ]);
        CourseEnrollment::factory()->create([
            'course_id' => $algebra->id,
            'school_id' => $school->id,
            'student_id' => $s2->id,
            'status' => 'active',
            'enrolled_at' => '2026-01-12 09:00:00',
            'completed_at' => null,
        ]);
        CourseEnrollment::factory()->create([
            'course_id' => $algebra->id,
            'school_id' => $school->id,
            'student_id' => $s3->id,
            'status' => 'active',
            'enrolled_at' => '2026-01-15 09:00:00',
            'completed_at' => null,
        ]);
        CourseEnrollment::factory()->create([
            'course_id' => $reading->id,
            'school_id' => $school->id,
            'student_id' => $s1->id,
            'status' => 'active',
            'enrolled_at' => '2026-01-20 09:00:00',
            'completed_at' => null,
        ]);

        $lessonOne = Lesson::factory()->create([
            'school_id' => $school->id,
            'course_id' => $algebra->id,
            'title' => 'Variables',
        ]);
        $lessonTwo = Lesson::factory()->create([
            'school_id' => $school->id,
            'course_id' => $reading->id,
            'title' => 'Comprehension',
        ]);

        LessonProgress::query()->create([
            'school_id' => $school->id,
            'lesson_id' => $lessonOne->id,
            'student_id' => $s1->id,
            'is_completed' => true,
            'completed_at' => '2026-02-12 10:00:00',
        ]);
        LessonProgress::query()->create([
            'school_id' => $school->id,
            'lesson_id' => $lessonOne->id,
            'student_id' => $s2->id,
            'is_completed' => true,
            'completed_at' => '2026-02-13 10:00:00',
        ]);
        LessonProgress::query()->create([
            'school_id' => $school->id,
            'lesson_id' => $lessonTwo->id,
            'student_id' => $s1->id,
            'is_completed' => false,
            'completed_at' => null,
        ]);

        $quiz = Quiz::query()->create([
            'school_id' => $school->id,
            'course_id' => $algebra->id,
            'title' => 'Algebra check',
            'pass_mark_percent' => 50,
            'attempts_allowed' => 2,
            'is_published' => true,
        ]);

        QuizAttempt::query()->create([
            'school_id' => $school->id,
            'quiz_id' => $quiz->id,
            'student_id' => $s1->id,
            'status' => 'submitted',
            'score' => 80,
            'max_score' => 100,
            'submitted_at' => '2026-02-15 10:00:00',
        ]);
        QuizAttempt::query()->create([
            'school_id' => $school->id,
            'quiz_id' => $quiz->id,
            'student_id' => $s2->id,
            'status' => 'submitted',
            'score' => 40,
            'max_score' => 100,
            'submitted_at' => '2026-02-16 10:00:00',
        ]);
        QuizAttempt::query()->create([
            'school_id' => $school->id,
            'quiz_id' => $quiz->id,
            'student_id' => $s3->id,
            'status' => 'in_progress',
            'score' => null,
            'max_score' => 100,
            'started_at' => '2026-02-10 10:00:00',
            'submitted_at' => null,
        ]);

        $assignment = Assignment::factory()->create([
            'school_id' => $school->id,
            'course_id' => $algebra->id,
            'title' => 'Homework one',
            'max_marks' => 20,
        ]);

        AssignmentSubmission::query()->create([
            'school_id' => $school->id,
            'assignment_id' => $assignment->id,
            'student_id' => $s1->id,
            'status' => 'submitted',
            'submitted_at' => '2026-02-14 09:00:00',
        ]);
        AssignmentSubmission::query()->create([
            'school_id' => $school->id,
            'assignment_id' => $assignment->id,
            'student_id' => $s2->id,
            'status' => 'submitted',
            'submitted_at' => '2026-02-15 09:00:00',
        ]);

        return [
            'school' => $school,
            'year' => $year,
            'term1' => $term1,
            'term2' => $term2,
            'grade9' => $grade9,
            'grade10' => $grade10,
            'section9a' => $section9a,
            'section9b' => $section9b,
            'section10a' => $section10a,
            'mathematics' => $mathematics,
            'english' => $english,
            's1' => $s1,
            's2' => $s2,
            's3' => $s3,
            's4' => $s4,
            'algebra' => $algebra,
            'reading' => $reading,
            'draftExam' => $draftExam,
        ];
    }

    protected function seedSession(
        School $school,
        AcademicYear $year,
        AcademicTerm $term,
        GradeLevel $grade,
        Section $section,
        Subject $subject,
        string $date,
        array $statuses,
    ): AttendanceSession {
        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'date' => $date,
        ]);

        foreach ($statuses as $studentId => $status) {
            AttendanceRecord::factory()->create([
                'attendance_session_id' => $session->id,
                'school_id' => $school->id,
                'student_id' => $studentId,
                'status' => $status,
            ]);
        }

        return $session;
    }

    protected function createExam(
        School $school,
        AcademicYear $year,
        AcademicTerm $term,
        GradeLevel $grade,
        Section $section,
        Subject $subject,
    ): Exam {
        return Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'max_marks' => 100,
            'pass_marks' => 50,
        ]);
    }

    protected function seedMark(School $school, Exam $exam, Student $student, float $marks): ExamMark
    {
        return ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => $marks,
            'is_absent' => false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildBetaSchool(): array
    {
        $school = School::factory()->create([
            'name' => 'Beta Comparative Academy',
            'status' => 'active',
        ]);

        $structure = $this->academicSetup($school);
        $year = $structure['year']->fresh();
        $year->update([
            'name' => '2025/2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
            'is_current' => true,
            'status' => 'active',
        ]);

        $term = $structure['term']->fresh();
        $term->update([
            'name' => 'Term 2',
            'sequence' => 2,
            'start_date' => '2026-01-05',
            'end_date' => '2026-04-03',
            'is_current' => true,
        ]);

        $grade = $structure['grade'];
        $section = $structure['section'];
        $subject = $structure['subject'];
        $subject->update(['name' => 'Mathematics', 'code' => 'MAT-BETA']);

        $b1 = $this->enrolledStudent($school, $year, $grade, $section, [
            'first_name' => 'Beta',
            'last_name' => 'Learner',
            'student_number' => 'BETA-001',
        ]);
        $b2 = $this->enrolledStudent($school, $year, $grade, $section, [
            'first_name' => 'Beta',
            'last_name' => 'Peer',
            'student_number' => 'BETA-002',
        ]);

        $this->seedSession($school, $year, $term, $grade, $section, $subject, '2026-02-05', [
            $b1->id => 'present',
            $b2->id => 'absent',
        ]);

        $exam = $this->createExam($school, $year, $term, $grade, $section, $subject);
        $this->seedMark($school, $exam, $b1, 70);
        $this->seedMark($school, $exam, $b2, 90);

        PromotionRecord::query()->create([
            'school_id' => $school->id,
            'student_id' => $b1->id,
            'academic_year_id' => $year->id,
            'from_grade_level_id' => $grade->id,
            'decision' => 'promote',
        ]);

        $course = Course::factory()->published()->create([
            'school_id' => $school->id,
            'subject_id' => $subject->id,
            'title' => 'Beta Mathematics',
            'code' => 'BETA-MATH',
        ]);

        CourseEnrollment::factory()->create([
            'course_id' => $course->id,
            'school_id' => $school->id,
            'student_id' => $b1->id,
            'status' => 'completed',
            'enrolled_at' => '2026-01-10 09:00:00',
            'completed_at' => '2026-02-20 09:00:00',
        ]);

        return [
            'school' => $school,
            'year' => $year,
            'term' => $term,
            'b1' => $b1,
            'b2' => $b2,
        ];
    }

    public function test_school_comparison_service_and_dashboard_expose_observed_indicators_and_accessible_charts(): void
    {
        $this->seedAccessControl();
        $fixture = $this->buildComparativeFixture();
        $admin = $this->userWithRole($fixture['school'], 'school_admin');
        $service = app(ComparativeAnalysisService::class);

        $analysis = $service->analyze($fixture['school'], [
            'academic_year_id' => $fixture['year']->id,
            'academic_term_id' => $fixture['term2']->id,
        ]);

        $this->assertTrue($analysis['has_data']);
        $this->assertSame($fixture['year']->name.' · '.$fixture['term2']->name, $analysis['period_label']);

        $summary = $analysis['summary'];
        $this->assertSame(4, $summary['students']);
        $this->assertSame(6, $summary['attendance_records']);
        $this->assertSame(3, $summary['present']);
        $this->assertSame(1, $summary['late']);
        $this->assertSame(2, $summary['absent']);
        $this->assertSame(66.7, $summary['attendance_rate']);
        $this->assertSame(33.3, $summary['absence_rate']);
        $this->assertSame(3, $summary['exams']);
        $this->assertSame(5, $summary['exam_marks']);
        $this->assertSame(68.0, $summary['exam_average']);
        $this->assertSame(80.0, $summary['exam_pass_rate']);
        $this->assertSame(0, $summary['promotion_records']);
        $this->assertNull($summary['promotion_rate']);
        $this->assertSame(4, $summary['lms_enrollments']);
        $this->assertSame(1, $summary['course_completions']);
        $this->assertSame(25.0, $summary['course_completion_rate']);
        $this->assertSame(2, $summary['lessons_completed']);
        $this->assertSame(2, $summary['quiz_attempts']);
        $this->assertSame(60.0, $summary['quiz_average']);
        $this->assertSame(2, $summary['assignment_submissions']);
        $this->assertSame(10, $summary['lms_engagement']);

        $this->assertCount(2, $analysis['byGrade']);
        $grade9 = $analysis['byGrade']->firstWhere('label', 'Grade 9');
        $grade10 = $analysis['byGrade']->firstWhere('label', 'Grade 10');
        $this->assertNotNull($grade9);
        $this->assertNotNull($grade10);
        $this->assertSame(3, $grade9['students']);
        $this->assertSame(5, $grade9['attendance_records']);
        $this->assertSame(60.0, $grade9['attendance_rate']);
        $this->assertSame(40.0, $grade9['absence_rate']);
        $this->assertSame(4, $grade9['exam_marks']);
        $this->assertSame(62.5, $grade9['exam_average']);
        $this->assertSame(75.0, $grade9['exam_pass_rate']);
        $this->assertSame(4, $grade9['lms_enrollments']);
        $this->assertSame(1, $grade9['course_completions']);
        $this->assertSame(10, $grade9['lms_engagement']);
        $this->assertSame(1, $grade10['students']);
        $this->assertSame(100.0, $grade10['attendance_rate']);
        $this->assertSame(1, $grade10['exam_marks']);
        $this->assertSame(90.0, $grade10['exam_average']);
        $this->assertSame(0, $grade10['lms_engagement']);

        $this->assertCount(3, $analysis['bySection']);
        $section9a = $analysis['bySection']->firstWhere('section', 'A');
        $this->assertNotNull($section9a);
        $this->assertSame('Grade 9', $section9a['grade']);
        $this->assertSame(2, $section9a['students']);
        $this->assertSame(4, $section9a['attendance_records']);
        $this->assertSame(75.0, $section9a['attendance_rate']);
        $this->assertSame(25.0, $section9a['absence_rate']);
        $this->assertSame(62.5, $section9a['exam_average']);
        $this->assertSame(75.0, $section9a['exam_pass_rate']);
        $this->assertSame(0, $section9a['promotion_records']);

        $this->assertCount(2, $analysis['bySubject']);
        $mathRow = $analysis['bySubject']->firstWhere('label', 'Mathematics');
        $englishRow = $analysis['bySubject']->firstWhere('label', 'English');
        $this->assertNotNull($mathRow);
        $this->assertNotNull($englishRow);
        $this->assertSame(4, $mathRow['attendance_records']);
        $this->assertSame(50.0, $mathRow['attendance_rate']);
        $this->assertSame(3, $mathRow['exam_marks']);
        $this->assertSame(70.0, $mathRow['exam_average']);
        $this->assertSame(66.7, $mathRow['exam_pass_rate']);
        $this->assertSame(3, $mathRow['lms_enrollments']);
        $this->assertSame(33.3, $mathRow['course_completion_rate']);
        $this->assertSame(2, $mathRow['lessons_completed']);
        $this->assertSame(2, $mathRow['quiz_attempts']);
        $this->assertSame(2, $mathRow['assignment_submissions']);
        $this->assertSame(9, $mathRow['lms_engagement']);
        $this->assertSame(2, $englishRow['attendance_records']);
        $this->assertSame(100.0, $englishRow['attendance_rate']);
        $this->assertSame(2, $englishRow['exam_marks']);
        $this->assertSame(65.0, $englishRow['exam_average']);
        $this->assertSame(100.0, $englishRow['exam_pass_rate']);
        $this->assertSame(1, $englishRow['lms_enrollments']);
        $this->assertSame(0.0, $englishRow['course_completion_rate']);
        $this->assertSame(1, $englishRow['lms_engagement']);

        $this->assertCount(1, $analysis['byPeriod']);
        $this->assertSame(6, $analysis['byPeriod']->first()['attendance_records']);
        $this->assertSame(0, $analysis['byPeriod']->first()['promotion_records']);
        $this->assertNull($analysis['byPeriod']->first()['promotion_rate']);

        $this->assertCount(2, $analysis['byCourse']);
        $algebraRow = $analysis['byCourse']->firstWhere('course', 'Algebra Foundations');
        $readingRow = $analysis['byCourse']->firstWhere('course', 'Reading Skills');
        $this->assertNotNull($algebraRow);
        $this->assertNotNull($readingRow);
        $this->assertSame(3, $algebraRow['enrollments']);
        $this->assertSame(1, $algebraRow['completions']);
        $this->assertSame(33.3, $algebraRow['course_completion_rate']);
        $this->assertSame(2, $algebraRow['lessons_completed']);
        $this->assertSame(2, $algebraRow['quiz_attempts']);
        $this->assertSame(60.0, $algebraRow['quiz_average']);
        $this->assertSame(2, $algebraRow['assignment_submissions']);
        $this->assertSame(9, $algebraRow['lms_engagement']);
        $this->assertSame(1, $readingRow['enrollments']);
        $this->assertSame(0, $readingRow['completions']);
        $this->assertSame(0.0, $readingRow['course_completion_rate']);
        $this->assertSame(1, $readingRow['lms_engagement']);

        $response = $this->actingAs($admin)->get(route('analytics.comparison', [
            'academic_year_id' => $fixture['year']->id,
            'academic_term_id' => $fixture['term2']->id,
        ]));

        $response->assertOk()
            ->assertSee('School performance &amp; comparative analysis', false)
            ->assertSee('Alpha Comparative Academy')
            ->assertSee('Grade comparison')
            ->assertSee('Section comparison')
            ->assertSee('Subject comparison')
            ->assertSee('Academic year and term comparison')
            ->assertSee('LMS engagement and course completion')
            ->assertSee('Mathematics')
            ->assertSee('English')
            ->assertSee('View chart data')
            ->assertSee('id="comparisonGradeChart"', false)
            ->assertSee('id="gradeChartData"', false)
            ->assertSee('role="img"', false)
            ->assertSee('aria-describedby="gradeChartData"', false)
            ->assertSee('id="comparisonSectionChart"', false)
            ->assertSee('id="sectionChartData"', false)
            ->assertSee('aria-describedby="sectionChartData"', false)
            ->assertSee('id="comparisonSubjectChart"', false)
            ->assertSee('id="subjectChartData"', false)
            ->assertSee('aria-describedby="subjectChartData"', false)
            ->assertSee('id="comparisonPeriodChart"', false)
            ->assertSee('id="periodChartData"', false)
            ->assertSee('aria-describedby="periodChartData"', false)
            ->assertSee('id="comparisonCourseChart"', false)
            ->assertSee('id="courseChartData"', false)
            ->assertSee('aria-describedby="courseChartData"', false)
            ->assertSee('All figures are observed counts and rates')
            ->assertSee('not predictions');

        $response->assertViewHas('has_data', true);
        $response->assertViewHas('summary', fn (array $summary): bool => $summary['students'] === 4
            && $summary['attendance_rate'] === 66.7
            && $summary['exam_average'] === 68.0
            && $summary['lms_engagement'] === 10);
    }

    public function test_school_comparison_filters_limit_grade_section_subject_and_period_comparisons(): void
    {
        $this->seedAccessControl();
        $fixture = $this->buildComparativeFixture();
        $admin = $this->userWithRole($fixture['school'], 'school_admin');

        // No query defaults to the current academic year (all terms) and includes yearly progression outcomes.
        $default = $this->actingAs($admin)->get(route('analytics.comparison'));
        $default->assertOk();
        $default->assertViewHas('period_label', '2025/2026');
        $default->assertViewHas('summary', function (array $summary): bool {
            return $summary['students'] === 4
                && $summary['attendance_records'] === 8
                && $summary['attendance_rate'] === 62.5
                && $summary['absence_rate'] === 37.5
                && $summary['exam_marks'] === 7
                && $summary['exam_average'] === 64.3
                && $summary['exam_pass_rate'] === 85.7
                && $summary['promotion_records'] === 4
                && $summary['promotions'] === 2
                && $summary['repeats'] === 1
                && $summary['graduates'] === 1
                && $summary['promotion_rate'] === 75.0;
        });
        $default->assertViewHas('byPeriod', fn ($rows): bool => $rows->count() === 2
            && $rows->first()['label'] === '2025/2026 · Term 1'
            && $rows->first()['attendance_rate'] === 50.0
            && $rows->first()['promotion_rate'] === null
            && $rows->last()['label'] === '2025/2026 · Term 2'
            && $rows->last()['promotion_records'] === 4
            && $rows->last()['promotion_rate'] === 75.0);
        $default->assertViewHas('byGrade', function ($rows): bool {
            $grade9 = $rows->firstWhere('label', 'Grade 9');
            $grade10 = $rows->firstWhere('label', 'Grade 10');

            return $rows->count() === 2
                && $grade9 !== null
                && $grade9['promotion_records'] === 3
                && $grade9['promotion_rate'] === 66.7
                && $grade10 !== null
                && $grade10['promotion_records'] === 1
                && $grade10['graduates'] === 1
                && $grade10['promotion_rate'] === 100.0;
        });

        // All academic years option keeps term comparisons across configured years.
        $allYears = $this->actingAs($admin)->get(route('analytics.comparison', [
            'academic_year_id' => 'all',
        ]));
        $allYears->assertOk();
        $allYears->assertViewHas('selected', fn (array $selected): bool => $selected['academic_year_id'] === 'all');
        $allYears->assertViewHas('byPeriod', fn ($rows): bool => $rows->count() === 2);

        // Grade filter.
        $gradeFiltered = $this->actingAs($admin)->get(route('analytics.comparison', [
            'academic_year_id' => $fixture['year']->id,
            'academic_term_id' => $fixture['term2']->id,
            'grade_level_id' => $fixture['grade9']->id,
        ]));
        $gradeFiltered->assertOk();
        $gradeFiltered->assertViewHas('summary', fn (array $summary): bool => $summary['students'] === 3
            && $summary['attendance_records'] === 5
            && $summary['exam_marks'] === 4
            && $summary['promotion_records'] === 0);
        $gradeFiltered->assertViewHas('byGrade', fn ($rows): bool => $rows->count() === 1
            && $rows->first()['label'] === 'Grade 9');
        $gradeFiltered->assertViewHas('bySection', fn ($rows): bool => $rows->count() === 2);

        // Section filter.
        $sectionFiltered = $this->actingAs($admin)->get(route('analytics.comparison', [
            'academic_year_id' => $fixture['year']->id,
            'academic_term_id' => $fixture['term2']->id,
            'section_id' => $fixture['section9a']->id,
        ]));
        $sectionFiltered->assertOk();
        $sectionFiltered->assertViewHas('summary', fn (array $summary): bool => $summary['students'] === 2
            && $summary['attendance_records'] === 4
            && $summary['attendance_rate'] === 75.0
            && $summary['absence_rate'] === 25.0
            && $summary['exam_marks'] === 4
            && $summary['exam_average'] === 62.5
            && $summary['exam_pass_rate'] === 75.0);
        $sectionFiltered->assertViewHas('bySection', fn ($rows): bool => $rows->count() === 1
            && $rows->first()['section'] === 'A');

        // Subject filter.
        $subjectFiltered = $this->actingAs($admin)->get(route('analytics.comparison', [
            'academic_year_id' => $fixture['year']->id,
            'academic_term_id' => $fixture['term2']->id,
            'subject_id' => $fixture['english']->id,
        ]));
        $subjectFiltered->assertOk();
        $subjectFiltered->assertViewHas('summary', function (array $summary): bool {
            return $summary['attendance_records'] === 2
                && $summary['attendance_rate'] === 100.0
                && $summary['absence_rate'] === 0.0
                && $summary['exam_marks'] === 2
                && $summary['exam_average'] === 65.0
                && $summary['exam_pass_rate'] === 100.0
                && $summary['lms_enrollments'] === 1
                && $summary['course_completions'] === 0
                && $summary['course_completion_rate'] === 0.0;
        });
        $subjectFiltered->assertViewHas('bySubject', fn ($rows): bool => $rows->count() === 1
            && $rows->first()['label'] === 'English');
    }

    public function test_school_comparison_tenant_isolation_insufficient_data_and_permissions(): void
    {
        $this->seedAccessControl();
        $fixture = $this->buildComparativeFixture();
        $beta = $this->buildBetaSchool();
        $admin = $this->userWithRole($fixture['school'], 'school_admin');

        // A school cannot inspect another school's data or select its academic structure IDs.
        $response = $this->actingAs($admin)->get(route('analytics.comparison', [
            'academic_year_id' => $fixture['year']->id,
            'academic_term_id' => $fixture['term2']->id,
        ]));
        $response->assertOk()
            ->assertDontSee('Beta Comparative Academy')
            ->assertDontSee('BETA-001');

        $this->actingAs($admin)
            ->get(route('analytics.comparison', ['academic_year_id' => $beta['year']->id]))
            ->assertNotFound();

        $betaGrade = GradeLevel::withoutGlobalScopes()->where('school_id', $beta['school']->id)->firstOrFail();
        $this->actingAs($admin)
            ->get(route('analytics.comparison', ['grade_level_id' => $betaGrade->id]))
            ->assertNotFound();

        // Empty school shows an honest no-data state without charts or estimated values.
        $emptySchool = School::factory()->create(['name' => 'Empty Comparative School']);
        $emptyAdmin = $this->userWithRole($emptySchool, 'school_admin');
        $empty = $this->actingAs($emptyAdmin)->get(route('analytics.comparison'));

        $empty->assertOk()
            ->assertSee('Empty Comparative School')
            ->assertSee('No recorded enrolment, attendance, published examination, progression or LMS activity matches the selected filters')
            ->assertSee('Nothing has been estimated')
            ->assertSee('No academic years are configured for this school yet')
            ->assertDontSee('id="comparisonGradeChart"', false);
        $empty->assertViewHas('has_data', false);
        $empty->assertViewHas('summary', fn (array $summary): bool => $summary['students'] === 0
            && $summary['attendance_rate'] === null
            && $summary['exam_average'] === null
            && $summary['promotion_rate'] === null
            && $summary['course_completion_rate'] === null);
        $empty->assertViewHas('byPeriod', fn ($rows): bool => $rows->isEmpty());

        // Roles without analytics.view cannot open the comparison view.
        $teacher = $this->userWithRole($fixture['school'], 'teacher');
        $studentUser = $this->userWithRole($fixture['school'], 'student');
        $registrar = $this->userWithRole($fixture['school'], 'registrar');

        $this->actingAs($teacher)->get(route('analytics.comparison'))->assertForbidden();
        $this->actingAs($studentUser)->get(route('analytics.comparison'))->assertForbidden();
        $this->actingAs($registrar)->get(route('analytics.comparison'))->assertForbidden();

        // Principal has analytics.view and can open the view.
        $principal = $this->userWithRole($fixture['school'], 'principal');
        $this->actingAs($principal)->get(route('analytics.comparison'))->assertOk();
    }

    public function test_platform_school_comparison_matches_shared_period_names_and_aggregates_schools(): void
    {
        $this->seedAccessControl();
        $alpha = $this->buildComparativeFixture();
        $beta = $this->buildBetaSchool();
        $platformAdmin = $this->platformAdmin();

        $response = $this->actingAs($platformAdmin)->get(route('platform.reports.comparison', [
            'academic_year_name' => '2025/2026',
            'academic_term_name' => 'Term 2',
        ]));

        $response->assertOk()
            ->assertSee('Multi-school performance comparison')
            ->assertSee('Alpha Comparative Academy')
            ->assertSee('Beta Comparative Academy')
            ->assertSee('School performance comparison')
            ->assertSee('School population and LMS engagement')
            ->assertSee('Cross-school summary')
            ->assertSee('Matching shared period: 2025/2026, Term 2')
            ->assertSee('View chart data')
            ->assertSee('id="schoolPerformanceChart"', false)
            ->assertSee('id="schoolPerformanceData"', false)
            ->assertSee('role="img"', false)
            ->assertSee('aria-describedby="schoolPerformanceData"', false)
            ->assertSee('id="schoolEngagementChart"', false)
            ->assertSee('id="schoolEngagementData"', false)
            ->assertSee('aria-describedby="schoolEngagementData"', false)
            ->assertSee('not predictions');

        $response->assertViewHas('rows', function ($rows) use ($alpha, $beta): bool {
            $alphaRow = $rows->firstWhere('school.id', $alpha['school']->id);
            $betaRow = $rows->firstWhere('school.id', $beta['school']->id);

            return $rows->count() === 2
                && $alphaRow !== null
                && $alphaRow['has_data'] === true
                && $alphaRow['students'] === 4
                && $alphaRow['attendance_records'] === 6
                && $alphaRow['attendance_rate'] === 66.7
                && $alphaRow['absence_rate'] === 33.3
                && $alphaRow['exam_marks'] === 5
                && $alphaRow['exam_average'] === 68.0
                && $alphaRow['exam_pass_rate'] === 80.0
                && $alphaRow['promotion_records'] === 0
                && $alphaRow['promotion_rate'] === null
                && $alphaRow['lms_enrollments'] === 4
                && $alphaRow['course_completions'] === 1
                && $alphaRow['course_completion_rate'] === 25.0
                && $alphaRow['lms_engagement'] === 10
                && $betaRow !== null
                && $betaRow['has_data'] === true
                && $betaRow['students'] === 2
                && $betaRow['attendance_records'] === 2
                && $betaRow['attendance_rate'] === 50.0
                && $betaRow['absence_rate'] === 50.0
                && $betaRow['exam_marks'] === 2
                && $betaRow['exam_average'] === 80.0
                && $betaRow['exam_pass_rate'] === 100.0
                && $betaRow['promotion_records'] === 0
                && $betaRow['promotion_rate'] === null
                && $betaRow['lms_enrollments'] === 1
                && $betaRow['course_completions'] === 1
                && $betaRow['course_completion_rate'] === 100.0
                && $betaRow['lms_engagement'] === 1;
        });

        $response->assertViewHas('totals', function (array $totals): bool {
            return $totals['schools'] === 2
                && $totals['active_schools'] === 2
                && $totals['students'] === 6
                && $totals['attendance_records'] === 8
                && $totals['attendance_rate'] === 62.5
                && $totals['absence_rate'] === 37.5
                && $totals['exam_marks'] === 7
                && $totals['exam_average'] === 71.4
                && $totals['exam_pass_rate'] === 85.7
                && $totals['promotion_records'] === 0
                && $totals['promotion_rate'] === null
                && $totals['lms_enrollments'] === 5
                && $totals['course_completions'] === 2
                && $totals['course_completion_rate'] === 40.0
                && $totals['lms_engagement'] === 11;
        });

        // Filtering to one school narrows both rows and combined totals.
        $betaOnly = $this->actingAs($platformAdmin)->get(route('platform.reports.comparison', [
            'school_id' => $beta['school']->id,
            'academic_year_name' => '2025/2026',
            'academic_term_name' => 'Term 2',
        ]));
        $betaOnly->assertOk();
        $betaOnly->assertSee('Beta Comparative Academy');
        $betaOnly->assertViewHas('rows', fn ($rows): bool => $rows->count() === 1
            && $rows->first()['school']->id === $beta['school']->id
            && $rows->first()['students'] === 2);
        $betaOnly->assertViewHas('totals', fn (array $totals): bool => $totals['schools'] === 1
            && $totals['students'] === 2
            && $totals['attendance_rate'] === 50.0
            && $totals['promotion_records'] === 0
            && $totals['promotion_rate'] === null);

        // Shared period names that do not exist produce honest no-data rows.
        $missingPeriod = $this->actingAs($platformAdmin)->get(route('platform.reports.comparison', [
            'academic_year_name' => '2099/2100',
        ]));
        $missingPeriod->assertOk()
            ->assertSee('No recorded school data matches the selected shared period names. Nothing has been estimated.')
            ->assertSee('No matching academic period or filters')
            ->assertDontSee('id="schoolPerformanceChart"', false);
        $missingPeriod->assertViewHas('rows', fn ($rows): bool => $rows->count() === 2
            && $rows->every(fn (array $row): bool => $row['has_data'] === false));
        $missingPeriod->assertViewHas('totals', fn (array $totals): bool => $totals['schools'] === 2
            && $totals['students'] === 0
            && $totals['attendance_rate'] === null
            && $totals['exam_average'] === null
            && $totals['promotion_rate'] === null
            && $totals['course_completion_rate'] === null);

        // School-scoped administrators cannot access the platform comparison.
        $schoolAdmin = $this->userWithRole($alpha['school'], 'school_admin');
        $this->actingAs($schoolAdmin)
            ->get(route('platform.reports.comparison'))
            ->assertForbidden();
    }
}
