<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Invoice;
use App\Models\School;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AnalyticsAndReportsTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array{school: School, year: mixed, grade: mixed, section: mixed, subject: mixed, student: Student}
     */
    protected function buildSchoolData(): array
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'gender' => 'female',
            'student_number' => 'ANA-001',
        ]);

        $classmate = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'gender' => 'male',
            'student_number' => 'ANA-002',
        ]);

        $sessionDate = $structure['year']->start_date->copy()->addMonth();

        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => $sessionDate->toDateString(),
        ]);

        AttendanceRecord::factory()->create([
            'attendance_session_id' => $session->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        AttendanceRecord::factory()->absent()->create([
            'attendance_session_id' => $session->id,
            'school_id' => $school->id,
            'student_id' => $classmate->id,
        ]);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 100,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 82,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $classmate->id,
            'marks_obtained' => 48,
        ]);

        Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'academic_year_id' => $structure['year']->id,
            'category' => 'school_fees',
            'amount' => 1000,
            'amount_paid' => 400,
            'balance' => 600,
            'status' => 'partial',
        ]);

        $course = Course::factory()->create(['school_id' => $school->id]);

        CourseEnrollment::factory()->create([
            'course_id' => $course->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
        ]);

        Teacher::factory()->forSchool($school)->create();

        return [
            'school' => $school,
            'year' => $structure['year'],
            'grade' => $structure['grade'],
            'section' => $structure['section'],
            'subject' => $structure['subject'],
            'student' => $student,
            'sessionDate' => $sessionDate,
        ];
    }

    public function test_school_analytics_dashboard_renders_live_aggregates_on_the_current_driver(): void
    {
        $this->seedAccessControl();
        $data = $this->buildSchoolData();
        $admin = $this->userWithRole($data['school'], 'school_admin');

        $response = $this->actingAs($admin)->get(route('analytics.index'));

        $response->assertOk()
            ->assertSee('Monitoring, evaluation &amp; analytics', false)
            ->assertSee('Total active enrolment')
            ->assertSee('Mathematics')
            ->assertSee('Train regression model');

        $response->assertViewHas('byGrade', fn ($rows) => $rows->sum('students') === 2);
        $response->assertViewHas('attendanceByMonth', function ($rows) use ($data) {
            $row = $rows->first();

            return $row !== null
                && $row['month'] === $data['sessionDate']->format('Y-m')
                && $row['records'] === 2
                && $row['rate'] === 50.0;
        });
        $response->assertViewHas('subjectPerformance', fn ($rows) => $rows->first()['marks'] === 2);
        $response->assertViewHas('risk', fn ($rows) => $rows->count() === 1);
        $response->assertViewHas('lms', fn ($lms) => $lms['enrollments'] === 1);
    }

    public function test_school_reports_render_and_export_csv_files(): void
    {
        $this->seedAccessControl();
        $data = $this->buildSchoolData();
        $admin = $this->userWithRole($data['school'], 'school_admin');

        $this->actingAs($admin)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Reports &amp; exports', false)
            ->assertSee('Mathematics');

        $students = $this->actingAs($admin)->get(route('reports.export', 'students'));
        $students->assertOk();
        $this->assertStringContainsString('text/csv', (string) $students->headers->get('content-type'));
        $studentCsv = $students->streamedContent();
        $this->assertStringContainsString('ANA-001', $studentCsv);
        $this->assertStringContainsString('ANA-002', $studentCsv);

        $attendance = $this->actingAs($admin)->get(route('reports.export', 'attendance'));
        $attendance->assertOk();
        $this->assertStringContainsString('present', $attendance->streamedContent());

        $finance = $this->actingAs($admin)->get(route('reports.export', 'finance'));
        $finance->assertOk();
        $this->assertStringContainsString('school_fees', $finance->streamedContent());

        $results = $this->actingAs($admin)->get(route('reports.export', 'results'));
        $results->assertOk();
        $resultCsv = $results->streamedContent();
        $this->assertStringContainsString('ANA-001', $resultCsv);
        $this->assertStringContainsString('Mathematics', $resultCsv);
    }

    public function test_reports_require_permission_and_unknown_export_types_return_404(): void
    {
        $this->seedAccessControl();
        $data = $this->buildSchoolData();
        $admin = $this->userWithRole($data['school'], 'school_admin');
        $instructor = $this->userWithRole($data['school'], 'instructor');
        $teacher = $this->userWithRole($data['school'], 'teacher');

        // Instructor has no reports.view at all.
        $this->actingAs($instructor)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($instructor)->get(route('reports.export', 'students'))->assertForbidden();

        // Teacher can open reports but cannot export them.
        $this->actingAs($teacher)->get(route('reports.index'))->assertOk();
        $this->actingAs($teacher)->get(route('reports.export', 'students'))->assertForbidden();

        $this->actingAs($admin)->get(route('reports.export', 'not-a-report'))->assertNotFound();
    }
}
