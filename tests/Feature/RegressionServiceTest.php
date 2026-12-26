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
use App\Models\Prediction;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Services\RegressionService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

class RegressionServiceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_it_builds_a_leakage_free_historical_model_from_live_school_records(): void
    {
        $school = School::factory()->create();
        $this->buildDataset($school);

        $service = app(RegressionService::class);
        $dataset = $service->dataset($school->id);

        $this->assertCount(24, $dataset);
        $first = $dataset->first();
        foreach ([...array_keys(RegressionService::FEATURE_LABELS), 'target', 'period_start', 'period_end', 'student_id'] as $key) {
            $this->assertArrayHasKey($key, $first, 'Dataset row is missing key '.$key);
        }

        $result = $service->train($school->id);
        $model = $result['model'];

        $this->assertSame($school->id, $model->school_id);
        $this->assertSame('student', $model->level);
        $this->assertSame('multiple_linear_regression', $model->model_type);
        $this->assertSame(24, $model->sample_size);
        $this->assertSame(12, $model->train_size);
        $this->assertSame(12, $model->test_size);
        $this->assertSame('temporal_holdout', $model->validation_method);
        $this->assertNotNull($model->r_squared);
        $this->assertNotNull($model->mae);
        $this->assertNotNull($model->rmse);
        $this->assertNotEmpty($model->features);
        $this->assertContains('prior_average', $model->features);
        $this->assertNotEmpty($model->coefficients);
        $this->assertNotNull($model->training_period_start);
        $this->assertNotNull($model->training_period_end);
        $this->assertNotNull($model->testing_period_start);
        $this->assertNotNull($model->testing_period_end);
        $this->assertNotNull($model->limitations);
        $this->assertStringContainsString('advisory', (string) $model->limitations);
        $this->assertStringContainsString('leakage', (string) $model->limitations);
        $this->assertArrayHasKey('test', $model->metrics);
        $this->assertArrayHasKey('train', $model->metrics);
        $this->assertArrayHasKey('r_squared', $model->metrics['test']);
        $this->assertArrayHasKey('mae', $model->metrics['test']);
        $this->assertArrayHasKey('rmse', $model->metrics['test']);
        $this->assertNotNull($model->correlations);
        $this->assertNotNull($model->descriptive_statistics);
        $this->assertNotNull($model->simple_regressions);
        $this->assertIsArray($model->trend);
        $this->assertTrue($model->trend['sufficient']);
        $this->assertCount(3, $model->trend['observed']);

        $classification = $model->metrics['classification'] ?? null;
        $classificationModel = $model->metrics['classification_model'] ?? null;
        $this->assertIsArray($classification);
        $this->assertIsArray($classificationModel);
        $this->assertSame('logistic_regression', $classificationModel['type']);
        $this->assertSame('needs_support', $classificationModel['positive_class']);
        $this->assertSame('on_track', $classificationModel['negative_class']);
        $this->assertSame(4, $classificationModel['training_positive_count']);
        $this->assertSame(8, $classificationModel['training_negative_count']);
        $this->assertArrayHasKey('test', $classification);
        $this->assertArrayHasKey('train', $classification);

        foreach (['accuracy', 'precision', 'recall', 'f1', 'roc_auc', 'confusion_matrix', 'positive_class', 'sample_size'] as $key) {
            $this->assertArrayHasKey($key, $classification['test'], 'Classification test metrics are missing '.$key);
        }

        $confusion = $classification['test']['confusion_matrix'];
        $this->assertSame(12, $confusion['tp'] + $confusion['fp'] + $confusion['tn'] + $confusion['fn']);
        $this->assertSame(3, $confusion['tp'] + $confusion['fn']);
        $this->assertGreaterThanOrEqual(0.0, (float) $classification['test']['accuracy']);
        $this->assertLessThanOrEqual(1.0, (float) $classification['test']['accuracy']);
        $this->assertStringContainsString('needs_support', (string) $classification['test']['positive_class']);

        $this->assertSame(12, $result['predictions']->where('split', 'training')->count());
        $this->assertSame(12, $result['predictions']->where('split', 'testing')->count());
        $this->assertSame(12, $result['predictions']->where('split', 'forecast')->count());
        $this->assertGreaterThan(0, $result['predictions']->where('split', 'level_forecast')->count());
        $this->assertSame(24, $result['diagnostics']['train'] + $result['diagnostics']['test']);

        $classifiedPredictions = $result['predictions']->whereIn('split', ['training', 'testing', 'forecast']);
        $this->assertTrue($classifiedPredictions->every(fn (Prediction $prediction): bool => in_array($prediction->classification_label, ['needs_support', 'on_track'], true)
            && $prediction->classification_probability !== null
            && (float) $prediction->classification_probability >= 0.0
            && (float) $prediction->classification_probability <= 1.0));

        $trainingPrediction = $result['predictions']->firstWhere('split', 'training');
        $this->assertNotNull($trainingPrediction->actual_value);
        $this->assertNotNull($trainingPrediction->residual);
        $this->assertTrue($trainingPrediction->is_estimated);
        $this->assertNotNull($trainingPrediction->confidence_lower);
        $this->assertNotNull($trainingPrediction->confidence_upper);

        $forecast = $result['predictions']->firstWhere('split', 'forecast');
        $this->assertNotNull($forecast);
        $this->assertNull($forecast->actual_value);
        $this->assertNull($forecast->residual);
        $this->assertSame('student', $forecast->entity_type);
        $this->assertNotNull($forecast->target_period);
        $this->assertNotNull($forecast->classification_label);

        $levelForecasts = $result['predictions']->where('split', 'level_forecast')->values();
        $levelPrediction = $levelForecasts->first();
        $this->assertNotNull($levelPrediction);
        $this->assertEqualsCanonicalizing(
            ['grade', 'section', 'subject', 'course', 'school'],
            $levelForecasts->pluck('entity_type')->unique()->values()->all(),
        );
        $this->assertCount(3, $levelForecasts->where('entity_type', 'grade'));
        $this->assertCount(3, $levelForecasts->where('entity_type', 'section'));
        $this->assertCount(3, $levelForecasts->where('entity_type', 'subject'));
        $this->assertCount(2, $levelForecasts->where('entity_type', 'course'));
        $this->assertTrue($levelForecasts->every(fn (Prediction $prediction): bool => $prediction->classification_label === null
            && (float) $prediction->confidence_lower <= (float) $prediction->predicted_value
            && (float) $prediction->confidence_upper >= (float) $prediction->predicted_value));

        $schoolForecast = $levelForecasts->firstWhere('entity_type', 'school');
        $this->assertNotNull($schoolForecast);
        $this->assertSame($school->id, (int) $schoolForecast->entity_id);
        $this->assertSame(12, (int) $schoolForecast->features['student_count']);
        $forecastAverage = round((float) $result['predictions']->where('split', 'forecast')->avg('predicted_value'), 2);
        $this->assertEqualsWithDelta($forecastAverage, (float) $schoolForecast->predicted_value, 0.02);
        $this->assertEqualsWithDelta(60.75, (float) $schoolForecast->actual_value, 0.01);
        $this->assertSame(12, $levelForecasts->where('entity_type', 'grade')->sum(fn (Prediction $prediction): int => (int) $prediction->features['student_count']));
        $this->assertSame(12, $levelForecasts->where('entity_type', 'section')->sum(fn (Prediction $prediction): int => (int) $prediction->features['student_count']));
        $this->assertSame(12, $levelForecasts->where('entity_type', 'subject')->sum(fn (Prediction $prediction): int => (int) $prediction->features['student_count']));
        $this->assertSame(10, $levelForecasts->where('entity_type', 'course')->sum(fn (Prediction $prediction): int => (int) $prediction->features['student_count']));

        $groupedLevels = $service->levelPredictions($model);
        $this->assertEqualsCanonicalizing(['grade', 'section', 'subject', 'course', 'school'], array_keys($groupedLevels));
        $this->assertCount(3, $groupedLevels['grade']);

        $this->assertDatabaseCount('predictive_models', 1);
        $this->assertDatabaseCount('predictions', $result['predictions']->count());
    }

    public function test_it_skips_the_support_classifier_when_training_classes_are_insufficient(): void
    {
        $school = School::factory()->create();
        $this->buildDataset($school);
        $term2 = AcademicTerm::query()
            ->where('school_id', $school->id)
            ->where('name', 'Term 2')
            ->firstOrFail();
        $marks = ExamMark::query()
            ->withoutGlobalScopes()
            ->whereHas('exam', fn ($query) => $query->withoutGlobalScopes()->where('academic_term_id', $term2->id))
            ->orderBy('id')
            ->get();

        foreach ($marks->values() as $index => $mark) {
            $mark->update(['marks_obtained' => 65 + ($index % 15)]);
        }

        $result = app(RegressionService::class)->train($school->id);
        $model = $result['model'];

        $this->assertNull($model->metrics['classification']);
        $this->assertNull($model->metrics['classification_model']);
        $this->assertStringContainsString('classification model was not fitted', (string) $model->limitations);
        $this->assertTrue($result['predictions']->whereIn('split', ['training', 'testing', 'forecast'])->every(
            fn (Prediction $prediction): bool => $prediction->classification_label === null
                && $prediction->classification_probability === null,
        ));
        $this->assertSame(24, $model->sample_size);
    }

    public function test_analytics_dashboard_shows_model_metadata_charts_and_advisory_sections(): void
    {
        $this->seedAccessControl();
        $school = School::factory()->create();
        $this->buildDataset($school);
        app(RegressionService::class)->train($school->id);
        $admin = $this->userWithRole($school, 'school_admin');

        $response = $this->actingAs($admin)->get(route('analytics.index'));

        $response->assertOk()
            ->assertSee('Regression model')
            ->assertSee('Model limitations and data quality')
            ->assertSee('Historical and projected performance trend')
            ->assertSee('Actual vs estimated and residuals')
            ->assertSee('Simple regression line')
            ->assertSee('Next-period student estimates')
            ->assertSee('id="trendChart"', false)
            ->assertSee('id="actualPredictedChart"', false)
            ->assertSee('id="residualChart"', false)
            ->assertSee('id="regressionLineChart"', false)
            ->assertSee('id="confidenceIntervalChart"', false)
            ->assertSee('aria-describedby="forecastEstimatesTable"', false)
            ->assertSee('role="img"', false)
            ->assertSee('Level estimates (grades, sections, subjects, courses, school)')
            ->assertSee('Support classifier')
            ->assertSee('Advisory estimates, not decisions')
            ->assertSee('must never independently determine admission, promotion, retention, punishment or graduation');

        $response->assertViewHas('evaluationPredictions', fn ($rows): bool => $rows->count() === 24);
        $response->assertViewHas('forecastPredictions', fn ($rows): bool => $rows->count() === 12);
        $response->assertViewHas('levelPredictions', fn ($rows): bool => $rows->has('school') && $rows->has('grade'));
        $response->assertViewHas('regressionLine', fn ($line): bool => is_array($line)
            && isset($line['feature'], $line['slope'], $line['intercept'], $line['points']));
    }

    public function test_platform_predictions_combine_each_schools_latest_model_and_respect_platform_access(): void
    {
        $this->seedAccessControl();
        $platformAdmin = $this->platformAdmin();
        $alpha = School::factory()->create(['name' => 'Alpha Regression Academy', 'status' => 'active']);
        $beta = School::factory()->create(['name' => 'Beta Regression Academy', 'status' => 'active']);
        $schoolAdmin = $this->userWithRole($alpha, 'school_admin');

        $this->actingAs($platformAdmin)->get(route('platform.reports.predictions'))
            ->assertOk()
            ->assertSee('No school-level forecasts have been stored yet.')
            ->assertDontSee('id="multiSchoolForecastChart"', false);

        $this->buildDataset($alpha);
        $this->buildDataset($beta);
        $service = app(RegressionService::class);
        $service->train($alpha->id);
        $latestAlpha = $service->train($alpha->id);
        $latestBeta = $service->train($beta->id);

        $forecasts = $service->multiSchoolForecasts();
        $alphaRow = $forecasts['rows']->firstWhere('school.id', $alpha->id);
        $betaRow = $forecasts['rows']->firstWhere('school.id', $beta->id);

        $this->assertTrue($forecasts['has_data']);
        $this->assertCount(2, $forecasts['rows']);
        $this->assertNotNull($alphaRow);
        $this->assertNotNull($betaRow);
        $this->assertSame($latestAlpha['model']->id, $alphaRow['model']->id);
        $this->assertSame($latestBeta['model']->id, $betaRow['model']->id);
        $this->assertSame(12, $alphaRow['student_count']);
        $this->assertSame(12, $betaRow['student_count']);
        $this->assertEqualsWithDelta(60.75, $alphaRow['actual_value'], 0.01);
        $this->assertSame(2, $forecasts['totals']['schools_with_forecasts']);
        $this->assertSame(24, $forecasts['totals']['students']);
        $this->assertEqualsWithDelta(
            ($alphaRow['predicted_value'] + $betaRow['predicted_value']) / 2,
            $forecasts['totals']['average_predicted'],
            0.02,
        );
        $this->assertEqualsWithDelta(60.75, $forecasts['totals']['average_actual'], 0.01);
        $this->assertEqualsWithDelta(
            min($alphaRow['predicted_value'], $betaRow['predicted_value']),
            $forecasts['totals']['lowest_predicted'],
            0.01,
        );
        $this->assertEqualsWithDelta(
            max($alphaRow['predicted_value'], $betaRow['predicted_value']),
            $forecasts['totals']['highest_predicted'],
            0.01,
        );

        $response = $this->actingAs($platformAdmin)->get(route('platform.reports.predictions'));
        $response->assertOk()
            ->assertSee('Multi-school performance predictions')
            ->assertSee('Estimated results')
            ->assertSee('Alpha Regression Academy')
            ->assertSee('Beta Regression Academy')
            ->assertSee('Weighted estimated average (next period)')
            ->assertSee('Stored school forecast models')
            ->assertSee('View chart data')
            ->assertSee('id="multiSchoolForecastChart"', false)
            ->assertSee('role="img"', false)
            ->assertSee('aria-describedby="multiSchoolForecastData"', false)
            ->assertSee('must not independently determine admission, promotion, retention, punishment or graduation');
        $response->assertViewHas('rows', fn ($rows): bool => $rows->count() === 2);
        $response->assertViewHas('totals', fn (array $totals): bool => $totals['schools_with_forecasts'] === 2 && $totals['students'] === 24);

        $this->actingAs($schoolAdmin)->get(route('platform.reports.predictions'))->assertForbidden();
    }

    public function test_it_refuses_to_train_without_enough_historical_data(): void
    {
        $school = School::factory()->create();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('At least 8 students');

        app(RegressionService::class)->train($school->id);
    }

    public function test_it_refuses_to_train_when_only_one_period_of_published_results_exists(): void
    {
        $school = School::factory()->create();
        $year = AcademicYear::factory()->create([
            'school_id' => $school->id,
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
        ]);
        $term = AcademicTerm::factory()->forYear($year)->create([
            'name' => 'Term 1',
            'sequence' => 1,
            'start_date' => '2025-09-01',
            'end_date' => '2025-12-15',
        ]);
        $grade = GradeLevel::factory()->grade(9)->create(['school_id' => $school->id]);
        $section = Section::factory()->forGrade($grade)->create();
        $subject = Subject::factory()->forGrade($grade)->create();
        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'grade_level_id' => $grade->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'exam_date' => '2025-10-15',
        ]);

        for ($i = 0; $i < 10; $i++) {
            $student = $this->enrolledStudent($school, $year, $grade, $section);
            ExamMark::factory()->create([
                'exam_id' => $exam->id,
                'school_id' => $school->id,
                'student_id' => $student->id,
                'marks_obtained' => 50 + $i,
                'is_absent' => false,
            ]);
        }

        $service = app(RegressionService::class);
        $this->assertCount(0, $service->dataset($school->id));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('At least 8 students');

        $service->train($school->id);
    }

    public function test_it_does_not_use_attendance_from_after_the_target_period_starts(): void
    {
        $school = School::factory()->create();
        $this->buildDataset($school);

        $rows = app(RegressionService::class)->dataset($school->id);
        $studentId = Student::query()->where('student_number', 'REG-'.$school->id.'-9-0')->value('id');
        $term2Row = $rows->first(fn (array $row) => $row['student_id'] === (int) $studentId && $row['period_start'] === '2026-01-05');
        $term3Row = $rows->first(fn (array $row) => $row['student_id'] === (int) $studentId && $row['period_start'] === '2026-04-06');

        $this->assertNotNull($term2Row);
        $this->assertNotNull($term3Row);
        // Term 2 features use only Term 1 registers (cutoff 2026-01-05); Term 2 registers start on 2026-01-10.
        $this->assertSame(100.0, (float) $term2Row['attendance_rate']);
        // Term 3 features include Term 1 and Term 2 registers (90% attendance in Term 2).
        $this->assertSame(95.0, (float) $term3Row['attendance_rate']);
    }

    protected function buildDataset(School $school): void
    {
        $year = AcademicYear::factory()->create([
            'school_id' => $school->id,
            'name' => '2025/2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
            'is_current' => true,
            'status' => 'active',
        ]);

        $terms = [
            1 => AcademicTerm::factory()->forYear($year)->create([
                'name' => 'Term 1',
                'sequence' => 1,
                'start_date' => '2025-09-01',
                'end_date' => '2025-12-15',
                'is_current' => false,
            ]),
            2 => AcademicTerm::factory()->forYear($year)->create([
                'name' => 'Term 2',
                'sequence' => 2,
                'start_date' => '2026-01-05',
                'end_date' => '2026-03-31',
                'is_current' => true,
            ]),
            3 => AcademicTerm::factory()->forYear($year)->create([
                'name' => 'Term 3',
                'sequence' => 3,
                'start_date' => '2026-04-06',
                'end_date' => '2026-06-30',
                'is_current' => false,
            ]),
        ];

        $courses = Course::factory()->count(2)->create(['school_id' => $school->id]);
        $assignments = [];
        $quizzes = [];
        $lessons = [];

        foreach ($courses as $course) {
            $assignments[$course->id] = Assignment::factory()->create([
                'course_id' => $course->id,
                'school_id' => $school->id,
                'due_at' => '2025-11-01',
                'max_marks' => 20,
                'is_published' => true,
            ]);

            $lessons[$course->id] = Lesson::factory()->count(2)->create([
                'course_id' => $course->id,
                'school_id' => $school->id,
                'is_published' => true,
            ]);

            $quizzes[$course->id] = Quiz::query()->create([
                'school_id' => $school->id,
                'course_id' => $course->id,
                'title' => 'Quiz for '.$course->code,
                'pass_mark_percent' => 50,
                'attempts_allowed' => 1,
                'is_published' => true,
            ]);
        }

        $grades = [];

        foreach ([9, 10, 11] as $level) {
            $grade = GradeLevel::factory()->grade($level)->create(['school_id' => $school->id]);
            $section = Section::factory()->forGrade($grade)->create();
            $subject = Subject::factory()->forGrade($grade)->create();

            $sessions = [];

            foreach ([1 => '2025-09-10', 2 => '2026-01-10'] as $termNumber => $baseDate) {
                $sessions[$termNumber] = [];

                for ($sessionIndex = 0; $sessionIndex < 10; $sessionIndex++) {
                    $sessions[$termNumber][] = AttendanceSession::factory()->create([
                        'school_id' => $school->id,
                        'academic_year_id' => $year->id,
                        'academic_term_id' => $terms[$termNumber]->id,
                        'grade_level_id' => $grade->id,
                        'section_id' => $section->id,
                        'date' => Carbon::parse($baseDate)->addDays($sessionIndex)->toDateString(),
                    ]);
                }
            }

            $exams = [];
            foreach ([1 => '2025-10-20', 2 => '2026-02-15', 3 => '2026-05-20'] as $termNumber => $examDate) {
                $exams[$termNumber] = Exam::factory()->published()->create([
                    'school_id' => $school->id,
                    'academic_year_id' => $year->id,
                    'academic_term_id' => $terms[$termNumber]->id,
                    'grade_level_id' => $grade->id,
                    'section_id' => $section->id,
                    'subject_id' => $subject->id,
                    'title' => 'Term '.$termNumber.' assessment',
                    'exam_date' => $examDate,
                    'published_at' => Carbon::parse($examDate)->addDay(),
                    'approved_at' => Carbon::parse($examDate)->addDay(),
                    'max_marks' => 100,
                    'pass_marks' => 50,
                ]);
            }

            $grades[$level] = compact('grade', 'section', 'subject', 'sessions', 'exams');
        }

        $attendanceRates = [
            [100, 80, 60, 40, 90, 70, 50, 100, 60, 80, 40, 90],
            [90, 70, 80, 50, 100, 60, 40, 90, 70, 80, 60, 100],
        ];
        $termMarks = [
            1 => [35, 41, 45, 49, 55, 59, 65, 71, 77, 43, 52, 82],
            2 => [38, 44, 48, 52, 58, 62, 68, 74, 80, 46, 55, 85],
            3 => [36, 47, 49, 56, 57, 64, 73, 75, 77, 52, 57, 86],
        ];
        $gradeLevels = [9, 9, 10, 10, 11, 11, 9, 10, 11, 9, 10, 11];
        $lmsCounts = [0, 1, 0, 2, 1, 0, 2, 1, 0, 2, 1, 0];

        foreach ($gradeLevels as $index => $level) {
            $context = $grades[$level];
            $student = $this->enrolledStudent($school, $year, $context['grade'], $context['section'], [
                'student_number' => 'REG-'.$school->id.'-'.$level.'-'.$index,
            ]);

            foreach ([1, 2, 3] as $termNumber) {
                ExamMark::factory()->create([
                    'exam_id' => $context['exams'][$termNumber]->id,
                    'school_id' => $school->id,
                    'student_id' => $student->id,
                    'marks_obtained' => $termMarks[$termNumber][$index],
                    'is_absent' => false,
                ]);
            }

            foreach ([1, 2] as $termNumber) {
                $presentCount = intdiv($attendanceRates[$termNumber - 1][$index], 10);

                foreach ($context['sessions'][$termNumber] as $sessionIndex => $session) {
                    AttendanceRecord::factory()->create([
                        'attendance_session_id' => $session->id,
                        'school_id' => $school->id,
                        'student_id' => $student->id,
                        'status' => $sessionIndex < $presentCount ? 'present' : 'absent',
                    ]);
                }
            }

            for ($enrolment = 0; $enrolment < $lmsCounts[$index]; $enrolment++) {
                $course = $courses[$enrolment];

                CourseEnrollment::factory()->create([
                    'course_id' => $course->id,
                    'school_id' => $school->id,
                    'student_id' => $student->id,
                    'enrolled_at' => '2025-09-15 09:00:00',
                ]);

                if ($enrolment === 0 || $index % 2 === 0) {
                    AssignmentSubmission::factory()->graded(12 + ($index % 6))->create([
                        'assignment_id' => $assignments[$course->id]->id,
                        'school_id' => $school->id,
                        'student_id' => $student->id,
                        'submitted_at' => '2025-10-25 10:00:00',
                    ]);
                }

                LessonProgress::query()->create([
                    'school_id' => $school->id,
                    'lesson_id' => $lessons[$course->id]->first()->id,
                    'student_id' => $student->id,
                    'is_completed' => true,
                    'completed_at' => '2025-11-10 10:00:00',
                ]);

                if ($index % 3 === 0) {
                    LessonProgress::query()->create([
                        'school_id' => $school->id,
                        'lesson_id' => $lessons[$course->id]->last()->id,
                        'student_id' => $student->id,
                        'is_completed' => true,
                        'completed_at' => '2025-11-12 10:00:00',
                    ]);
                }

                QuizAttempt::query()->create([
                    'school_id' => $school->id,
                    'quiz_id' => $quizzes[$course->id]->id,
                    'student_id' => $student->id,
                    'started_at' => '2025-11-18 09:00:00',
                    'submitted_at' => '2025-11-18 09:30:00',
                    'status' => 'completed',
                    'score' => 50 + ($index % 5) * 8,
                    'max_score' => 100,
                ]);
            }
        }
    }
}
