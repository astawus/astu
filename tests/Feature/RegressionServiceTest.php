<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Section;
use App\Models\Subject;
use App\Services\RegressionService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class RegressionServiceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_it_builds_a_model_from_live_attendance_marks_and_lms_data(): void
    {
        $school = School::factory()->create();
        $this->buildDataset($school);

        $service = app(RegressionService::class);

        $this->assertCount(12, $service->dataset($school->id));

        $result = $service->train($school->id);

        $model = $result['model'];

        $this->assertSame($school->id, $model->school_id);
        $this->assertSame(12, $model->sample_size);
        $this->assertSame(9, $model->train_size);
        $this->assertSame(3, $model->test_size);
        $this->assertNotNull($model->r_squared);
        $this->assertNotNull($model->mae);
        $this->assertNotNull($model->rmse);
        $this->assertSame(
            ['attendance_rate', 'prior_average', 'grade_level', 'lms_enrollments'],
            $model->features,
        );
        $this->assertNotEmpty($model->coefficients);

        $this->assertSame(12, $result['predictions']->count());
        $this->assertSame(9, $result['predictions']->where('split', 'training')->count());
        $this->assertSame(3, $result['predictions']->where('split', 'testing')->count());
        $this->assertSame(12, $result['diagnostics']['train'] + $result['diagnostics']['test']);

        $this->assertDatabaseCount('predictive_models', 1);
        $this->assertDatabaseCount('predictions', 12);
    }

    public function test_it_refuses_to_train_without_enough_live_data(): void
    {
        $school = School::factory()->create();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('At least 8 students');

        app(RegressionService::class)->train($school->id);
    }

    protected function buildDataset(School $school): void
    {
        $year = AcademicYear::factory()->create([
            'school_id' => $school->id,
            'is_current' => true,
            'status' => 'active',
        ]);

        $courses = Course::factory()->count(2)->create(['school_id' => $school->id]);

        $grades = [];

        foreach ([9, 10, 11] as $level) {
            $grade = GradeLevel::factory()->grade($level)->create(['school_id' => $school->id]);
            $section = Section::factory()->forGrade($grade)->create();
            $subject = Subject::factory()->forGrade($grade)->create();

            $exam = Exam::factory()->published()->create([
                'school_id' => $school->id,
                'academic_year_id' => $year->id,
                'grade_level_id' => $grade->id,
                'section_id' => $section->id,
                'subject_id' => $subject->id,
                'max_marks' => 100,
            ]);

            $sessions = AttendanceSession::factory()->count(10)->sequence(
                fn ($sequence) => [
                    'school_id' => $school->id,
                    'academic_year_id' => $year->id,
                    'grade_level_id' => $grade->id,
                    'section_id' => $section->id,
                    'date' => now()->subDays($sequence->index)->toDateString(),
                ],
            )->create();

            $grades[$level] = compact('grade', 'section', 'exam', 'sessions');
        }

        $attendanceRates = [100, 80, 60, 40, 90, 70, 50, 100, 60, 80, 40, 90];
        $marks = [50, 55, 60, 65, 70, 75, 80, 85, 90, 72, 58, 88];
        $gradeLevels = [9, 9, 10, 10, 11, 11, 9, 10, 11, 9, 10, 11];
        $lmsCounts = [0, 1, 0, 2, 1, 0, 2, 1, 0, 2, 1, 0];

        foreach ($gradeLevels as $index => $level) {
            $context = $grades[$level];
            $presentCount = intdiv($attendanceRates[$index], 10);

            $student = $this->enrolledStudent($school, $year, $context['grade'], $context['section'], [
                'student_number' => 'REG-'.$level.'-'.$index,
            ]);

            ExamMark::factory()->create([
                'exam_id' => $context['exam']->id,
                'school_id' => $school->id,
                'student_id' => $student->id,
                'marks_obtained' => $marks[$index],
                'is_absent' => false,
            ]);

            foreach ($context['sessions'] as $sessionIndex => $session) {
                AttendanceRecord::factory()->create([
                    'attendance_session_id' => $session->id,
                    'school_id' => $school->id,
                    'student_id' => $student->id,
                    'status' => $sessionIndex < $presentCount ? 'present' : 'absent',
                ]);
            }

            for ($enrolments = 0; $enrolments < $lmsCounts[$index]; $enrolments++) {
                CourseEnrollment::factory()->create([
                    'course_id' => $courses[$enrolments]->id,
                    'school_id' => $school->id,
                    'student_id' => $student->id,
                ]);
            }
        }
    }
}
