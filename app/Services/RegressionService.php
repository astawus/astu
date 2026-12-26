<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\ExamMark;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Prediction;
use App\Models\PredictiveModel;
use App\Models\QuizAttempt;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;

class RegressionService
{
    public const MIN_OBSERVATIONS = 8;

    public const PASS_THRESHOLD = 50.0;

    /**
     * Candidate historical predictor variables requested for educational modelling.
     *
     * @var array<string, string>
     */
    public const FEATURE_LABELS = [
        'prior_average' => 'Previous examination average (%)',
        'subject_performance_average' => 'Subject-level performance average (%)',
        'attendance_rate' => 'Attendance rate, present and late (%)',
        'absence_rate' => 'Absence rate (%)',
        'assignment_completion_rate' => 'Assignment completion rate (%)',
        'assignment_average' => 'Graded assignment average (%)',
        'lms_engagement' => 'LMS engagement events',
        'lesson_completion_rate' => 'Lesson completion rate (%)',
        'quiz_performance_average' => 'Quiz performance average (%)',
        'historical_progress' => 'Historical progress (percentage points)',
    ];

    /**
     * Train a leakage-free historical performance model and store its predictions.
     *
     * Historical observations are student-period rows. Every predictor is computed
     * strictly from records dated before the target period starts, and held-out
     * periods or students are never used to fit coefficients or imputation means.
     *
     * @return array{
     *     model: PredictiveModel,
     *     predictions: Collection<int, Prediction>,
     *     diagnostics: array<string, mixed>
     * }
     */
    public function train(int $schoolId, ?int $trainedBy = null, float $testFraction = 0.25): array
    {
        $testFraction = max(0.1, min(0.5, $testFraction));
        $school = School::query()->find($schoolId);
        $context = $this->buildContext($schoolId);
        $dataset = $this->buildDatasetFromContext($context);

        if ($dataset->count() < self::MIN_OBSERVATIONS) {
            throw new RuntimeException(
                'At least '.self::MIN_OBSERVATIONS.' students with published historical examination results in at least two academic periods are needed to fit a regression model. Currently available: '.$dataset->count().'.'
            );
        }

        [$train, $test, $validationMethod] = $this->splitDataset($dataset, $testFraction);

        if ($train->count() < 4 || $test->isEmpty()) {
            throw new RuntimeException('Not enough historical observations remain after the leakage-free train/test split.');
        }

        $selectedFeatures = $this->selectFeatures($train);
        $trainMeans = $this->featureMeans($train, $selectedFeatures);
        $trainingRows = $this->matrixRows($train, $selectedFeatures, $trainMeans);
        $testingRows = $this->matrixRows($test, $selectedFeatures, $trainMeans);

        [$intercept, $coefficients] = $this->fit($trainingRows, count($selectedFeatures));

        $trainPredictions = $this->predictAll($trainingRows, $intercept, $coefficients);
        $testPredictions = $this->predictAll($testingRows, $intercept, $coefficients);

        $testMetrics = [
            'r_squared' => $this->rSquared($testingRows, $testPredictions),
            'mae' => $this->meanAbsoluteError($testingRows, $testPredictions),
            'rmse' => $this->rootMeanSquaredError($testingRows, $testPredictions),
            'max_error' => $this->maxError($testingRows, $testPredictions),
            'median_absolute_error' => $this->medianAbsoluteError($testingRows, $testPredictions),
            'mean_bias' => $this->meanBias($testingRows, $testPredictions),
        ];
        $trainMetrics = [
            'r_squared' => $this->rSquared($trainingRows, $trainPredictions),
            'mae' => $this->meanAbsoluteError($trainingRows, $trainPredictions),
            'rmse' => $this->rootMeanSquaredError($trainingRows, $trainPredictions),
        ];

        $classifier = $this->fitLogistic($trainingRows, self::PASS_THRESHOLD);
        $classificationMetrics = $classifier !== null
            ? $this->classificationMetrics($testingRows, $this->logisticProbabilities($testingRows, $classifier), self::PASS_THRESHOLD)
            : null;
        $trainClassificationMetrics = $classifier !== null
            ? $this->classificationMetrics($trainingRows, $this->logisticProbabilities($trainingRows, $classifier), self::PASS_THRESHOLD)
            : null;

        $trend = $this->trendAnalysisFromContext($context);
        $trainingCorrelations = $this->correlations($train, array_keys(self::FEATURE_LABELS));
        $trainingDescriptive = $this->descriptiveStatistics($train, array_merge(array_keys(self::FEATURE_LABELS), ['target']));
        $simpleRegressions = $this->simpleRegressions($train, array_keys(self::FEATURE_LABELS));

        $limitations = $this->buildLimitations(
            $selectedFeatures,
            $train,
            $test,
            $trend,
            $classifier !== null,
            $validationMethod,
        );

        $model = PredictiveModel::query()->create([
            'school_id' => $schoolId,
            'level' => 'student',
            'name' => 'Student performance (historical OLS)',
            'version' => '2.0.'.now()->format('YmdHis'),
            'model_type' => 'multiple_linear_regression',
            'target' => 'average_score',
            'target_label' => 'Average published examination score (%) in the target period',
            'features' => $selectedFeatures,
            'sample_size' => $dataset->count(),
            'train_size' => $train->count(),
            'test_size' => $test->count(),
            'r_squared' => $testMetrics['r_squared'],
            'mae' => $testMetrics['mae'],
            'rmse' => $testMetrics['rmse'],
            'coefficients' => array_combine(
                $selectedFeatures,
                array_map(fn (float $value): float => round($value, 6), $coefficients),
            ),
            'intercept' => round($intercept, 6),
            'metrics' => [
                'test' => $testMetrics,
                'train' => $trainMetrics,
                'r_squared' => $testMetrics['r_squared'],
                'mae' => $testMetrics['mae'],
                'rmse' => $testMetrics['rmse'],
                'classification' => $classificationMetrics !== null ? [
                    'test' => $classificationMetrics,
                    'train' => $trainClassificationMetrics,
                ] : null,
                'classification_model' => $classifier,
                'pass_threshold' => self::PASS_THRESHOLD,
                'imputation' => [
                    'method' => 'training_mean',
                    'means' => array_map(fn (float $value): float => round($value, 6), $trainMeans),
                ],
            ],
            'correlations' => $trainingCorrelations,
            'descriptive_statistics' => $trainingDescriptive,
            'simple_regressions' => $simpleRegressions,
            'trend' => $trend,
            'metadata' => [
                'candidate_variables' => array_keys(self::FEATURE_LABELS),
                'feature_labels' => array_intersect_key(self::FEATURE_LABELS, array_flip($selectedFeatures)),
                'dropped_variables' => array_values(array_diff(array_keys(self::FEATURE_LABELS), $selectedFeatures)),
                'target_periods' => $this->periodSummary($context['periods'], $train, $test),
                'school_name' => $school?->name,
                'observations' => $dataset->count(),
                'student_count' => $dataset->pluck('student_id')->unique()->count(),
                'correlation_and_descriptive_sample' => 'training',
            ],
            'outcome_threshold' => self::PASS_THRESHOLD,
            'training_period_start' => $train->min('period_start'),
            'training_period_end' => $train->max('period_end'),
            'testing_period_start' => $test->min('period_start'),
            'testing_period_end' => $test->max('period_end'),
            'validation_method' => $validationMethod,
            'limitations' => $limitations,
            'prediction_date' => now(),
            'notes' => sprintf(
                'Model trained on %d historical student-period observations and tested on %d held-out observations using %s. Predictors use only records dated before each target period starts. Predictions are advisory and must not independently determine admission, promotion, retention, punishment or graduation.',
                $train->count(),
                $test->count(),
                $validationMethod,
            ),
            'trained_by' => $trainedBy,
            'trained_at' => now(),
        ]);

        $predictions = collect();

        foreach ($train as $index => $row) {
            $predictions->push($this->storePrediction(
                $model,
                $row,
                $trainPredictions[$index],
                $trainingRows[$index]['features'],
                $selectedFeatures,
                $trainMeans,
                'training',
                $testMetrics['rmse'],
                $classifier,
                (float) $row['target'],
            ));
        }

        foreach ($test as $index => $row) {
            $predictions->push($this->storePrediction(
                $model,
                $row,
                $testPredictions[$index],
                $testingRows[$index]['features'],
                $selectedFeatures,
                $trainMeans,
                'testing',
                $testMetrics['rmse'],
                $classifier,
                (float) $row['target'],
            ));
        }

        $forecastLabel = $this->nextPeriodLabel($context['periods'], $schoolId);
        $forecastRows = $this->forecastRowsFromContext($context, $selectedFeatures, $trainMeans, $intercept, $coefficients);

        $forecast = $forecastRows->map(function (array $row) use ($model, $selectedFeatures, $trainMeans, $testMetrics, $classifier, $forecastLabel) {
            return $this->storePrediction(
                $model,
                array_merge($row, ['target' => null, 'target_period' => $forecastLabel]),
                $row['prediction'],
                $row['feature_values'],
                $selectedFeatures,
                $trainMeans,
                'forecast',
                $testMetrics['rmse'],
                $classifier,
                null,
                $forecastLabel,
            );
        });

        $levelPredictions = $this->storeLevelPredictions(
            $model,
            $school,
            $context,
            $forecastRows,
            $forecastLabel,
            $testMetrics['rmse'],
        );

        return [
            'model' => $model->fresh(),
            'predictions' => $predictions->concat($forecast)->concat($levelPredictions),
            'diagnostics' => [
                'train' => $train->count(),
                'test' => $test->count(),
                'forecast' => $forecast->count(),
                'level_forecasts' => $levelPredictions->count(),
                'mean_target' => round((float) $dataset->avg('target'), 2),
                'features' => $selectedFeatures,
                'validation_method' => $validationMethod,
                'classification' => $classificationMetrics,
            ],
        ];
    }

    /**
     * Build the historical modelling dataset from live records only.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function dataset(int $schoolId): Collection
    {
        return $this->buildDatasetFromContext($this->buildContext($schoolId));
    }

    /**
     * Summarise a trained model's level forecasts grouped by educational level.
     *
     * @return array<string, Collection<int, Prediction>>
     */
    public function levelPredictions(PredictiveModel $model): array
    {
        $predictions = Prediction::query()
            ->where('predictive_model_id', $model->id)
            ->where('split', 'level_forecast')
            ->orderBy('entity_type')
            ->orderByDesc('predicted_value')
            ->get();

        return $predictions->groupBy('entity_type')->all();
    }

    /**
     * Latest observed performance trend for a school, with a linear trend
     * projection only when at least three historical periods exist.
     *
     * @return array<string, mixed>
     */
    public function schoolTrend(int $schoolId): array
    {
        return $this->trendAnalysisFromContext($this->buildContext($schoolId));
    }

    /**
     * Collect the latest stored school-level forecast from each school's
     * most recently trained model for platform-wide comparison.
     *
     * Each school keeps its own model and metadata; forecasts are never trained
     * across school boundaries or presented as observed results.
     *
     * @return array<string, mixed>
     */
    public function multiSchoolForecasts(): array
    {
        $models = PredictiveModel::query()
            ->whereNotNull('school_id')
            ->with('school')
            ->orderByDesc('trained_at')
            ->orderByDesc('id')
            ->get()
            ->unique('school_id')
            ->values();

        $rows = $models->map(function (PredictiveModel $model): ?array {
            if (! $model->school) {
                return null;
            }

            $forecast = Prediction::query()
                ->where('predictive_model_id', $model->id)
                ->where('split', 'level_forecast')
                ->where('entity_type', 'school')
                ->orderByDesc('id')
                ->first();

            if (! $forecast) {
                return null;
            }

            return [
                'school' => $model->school,
                'model' => $model,
                'forecast' => $forecast,
                'student_count' => (int) (($forecast->features ?? [])['student_count'] ?? 0),
                'predicted_value' => (float) $forecast->predicted_value,
                'actual_value' => $forecast->actual_value !== null ? (float) $forecast->actual_value : null,
                'confidence_lower' => $forecast->confidence_lower !== null ? (float) $forecast->confidence_lower : null,
                'confidence_upper' => $forecast->confidence_upper !== null ? (float) $forecast->confidence_upper : null,
            ];
        })->filter()->sortBy(fn (array $row) => $row['school']->name)->values();

        $weightedStudents = max(1, (int) $rows->sum('student_count'));
        $weighted = function (string $key) use ($rows): ?float {
            $valid = $rows->filter(fn (array $row) => $row[$key] !== null);

            if ($valid->isEmpty()) {
                return null;
            }

            $totalWeight = max(1, (int) $valid->sum('student_count'));

            return round((float) $valid->sum(fn (array $row) => (float) $row[$key] * max(1, (int) $row['student_count'])) / $totalWeight, 2);
        };

        return [
            'rows' => $rows,
            'has_data' => $rows->isNotEmpty(),
            'totals' => [
                'schools_with_forecasts' => $rows->count(),
                'students' => (int) $rows->sum('student_count'),
                'average_predicted' => $rows->isNotEmpty()
                    ? round((float) $rows->sum(fn (array $row) => $row['predicted_value'] * max(1, (int) $row['student_count'])) / $weightedStudents, 2)
                    : null,
                'average_actual' => $weighted('actual_value'),
                'confidence_lower' => $weighted('confidence_lower'),
                'confidence_upper' => $weighted('confidence_upper'),
                'lowest_predicted' => $rows->isNotEmpty() ? round((float) $rows->min('predicted_value'), 2) : null,
                'highest_predicted' => $rows->isNotEmpty() ? round((float) $rows->max('predicted_value'), 2) : null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildContext(int $schoolId): array
    {
        $students = Student::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $enrollmentsByStudent = StudentEnrollment::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->with([
                'gradeLevel' => fn ($query) => $query->withoutGlobalScopes(),
                'section' => fn ($query) => $query->withoutGlobalScopes(),
                'academicYear' => fn ($query) => $query->withoutGlobalScopes(),
            ])
            ->get()
            ->toBase()
            ->groupBy('student_id');

        $periods = [];
        $marksByStudent = [];

        $marks = ExamMark::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('is_absent', false)
            ->whereNotNull('marks_obtained')
            ->with(['exam' => function ($query) {
                $query->withoutGlobalScopes()->with([
                    'academicYear' => fn ($inner) => $inner->withoutGlobalScopes(),
                    'academicTerm' => fn ($inner) => $inner->withoutGlobalScopes(),
                    'subject' => fn ($inner) => $inner->withoutGlobalScopes(),
                ]);
            }])
            ->get();

        foreach ($marks as $mark) {
            $exam = $mark->exam;

            if (! $exam || ! $exam->published_at || (int) $exam->school_id !== $schoolId) {
                continue;
            }

            $maxMarks = (float) $exam->max_marks;

            if ($maxMarks <= 0) {
                continue;
            }

            $markDate = $this->parseDate($exam->exam_date)
                ?? $this->parseDate($exam->published_at)
                ?? $this->parseDate($exam->academicTerm?->end_date)
                ?? $this->parseDate($exam->academicYear?->end_date);

            if (! $markDate) {
                continue;
            }

            $period = $this->periodForExam($exam, $markDate);

            if (! $period) {
                continue;
            }

            $periods[$period['key']] = isset($periods[$period['key']])
                ? $this->mergePeriod($periods[$period['key']], $period)
                : $period;

            $marksByStudent[$mark->student_id][] = [
                'student_id' => (int) $mark->student_id,
                'exam_id' => (int) $exam->id,
                'subject_id' => (int) $exam->subject_id,
                'percentage' => round((float) $mark->marks_obtained / $maxMarks * 100, 4),
                'date' => $markDate,
                'period_key' => $period['key'],
                'order' => $period['order'],
            ];
        }

        foreach ($periods as $key => $period) {
            if (! $period['start_date'] || ! $period['end_date']) {
                $periodMarks = collect($marksByStudent)->flatten(1)->where('period_key', $key);
                $dates = $periodMarks->pluck('date')->filter()->sort()->values();
                $periods[$key]['start_date'] = $period['start_date'] ?? $dates->first();
                $periods[$key]['end_date'] = $period['end_date'] ?? $dates->last();
            }
        }

        foreach ($marksByStudent as $studentId => $entries) {
            usort($entries, fn (array $a, array $b) => [$a['order'], $a['date']->timestamp, $a['exam_id']] <=> [$b['order'], $b['date']->timestamp, $b['exam_id']]);
            $marksByStudent[$studentId] = $entries;
        }

        $attendanceByStudent = AttendanceRecord::withoutGlobalScopes()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->where('attendance_records.school_id', $schoolId)
            ->where('attendance_sessions.school_id', $schoolId)
            ->select([
                'attendance_records.student_id',
                'attendance_records.status',
                'attendance_sessions.date as session_date',
            ])
            ->get()
            ->map(fn ($row) => [
                'student_id' => (int) $row->student_id,
                'status' => (string) $row->status,
                'date' => $this->parseDate($row->session_date),
            ])
            ->filter(fn (array $row) => $row['date'] !== null)
            ->toBase()
            ->groupBy('student_id');

        $courseEnrollmentsByStudent = CourseEnrollment::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->get()
            ->map(fn (CourseEnrollment $enrollment) => [
                'student_id' => (int) $enrollment->student_id,
                'course_id' => (int) $enrollment->course_id,
                'status' => (string) $enrollment->status,
                'enrolled_at' => $this->parseDate($enrollment->enrolled_at),
                'completed_at' => $this->parseDate($enrollment->completed_at),
            ])
            ->toBase()
            ->groupBy('student_id');

        $assignmentSubmissionsByStudent = AssignmentSubmission::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->get()
            ->map(fn (AssignmentSubmission $submission) => [
                'student_id' => (int) $submission->student_id,
                'assignment_id' => (int) $submission->assignment_id,
                'marks_obtained' => $submission->marks_obtained !== null ? (float) $submission->marks_obtained : null,
                'date' => $this->parseDate($submission->submitted_at ?? $submission->created_at),
            ])
            ->filter(fn (array $row) => $row['date'] !== null)
            ->toBase()
            ->groupBy('student_id');

        $lessonProgressByStudent = LessonProgress::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('is_completed', true)
            ->get()
            ->map(fn (LessonProgress $progress) => [
                'student_id' => (int) $progress->student_id,
                'lesson_id' => (int) $progress->lesson_id,
                'date' => $this->parseDate($progress->completed_at ?? $progress->updated_at ?? $progress->created_at),
            ])
            ->filter(fn (array $row) => $row['date'] !== null)
            ->toBase()
            ->groupBy('student_id');

        $quizAttemptsByStudent = QuizAttempt::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->whereNotNull('score')
            ->whereNotNull('max_score')
            ->get()
            ->map(fn (QuizAttempt $attempt) => [
                'student_id' => (int) $attempt->student_id,
                'percentage' => (float) $attempt->max_score > 0
                    ? round((float) $attempt->score / (float) $attempt->max_score * 100, 4)
                    : null,
                'date' => $this->parseDate($attempt->submitted_at ?? $attempt->started_at ?? $attempt->created_at),
            ])
            ->filter(fn (array $row) => $row['percentage'] !== null && $row['date'] !== null)
            ->toBase()
            ->groupBy('student_id');

        $assignments = Assignment::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('is_published', true)
            ->get()
            ->keyBy('id');

        $lessons = Lesson::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('is_published', true)
            ->get()
            ->toBase()
            ->groupBy('course_id');

        usort($periods, fn (array $a, array $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);
        $orderedPeriods = [];
        foreach ($periods as $index => $period) {
            $period['sequence'] = $index;
            $orderedPeriods[$period['key']] = $period;
        }

        return [
            'school_id' => $schoolId,
            'students' => $students,
            'enrollmentsByStudent' => $enrollmentsByStudent,
            'periods' => $orderedPeriods,
            'marksByStudent' => $marksByStudent,
            'attendanceByStudent' => $attendanceByStudent,
            'courseEnrollmentsByStudent' => $courseEnrollmentsByStudent,
            'assignmentSubmissionsByStudent' => $assignmentSubmissionsByStudent,
            'lessonProgressByStudent' => $lessonProgressByStudent,
            'quizAttemptsByStudent' => $quizAttemptsByStudent,
            'assignments' => $assignments,
            'lessons' => $lessons,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildDatasetFromContext(array $context): Collection
    {
        $rows = collect();
        $periods = $context['periods'];

        foreach ($context['marksByStudent'] as $studentId => $entries) {
            /** @var Student|null $student */
            $student = $context['students']->get($studentId);

            if (! $student) {
                continue;
            }

            foreach ($periods as $periodKey => $period) {
                if (! $period['start_date']) {
                    continue;
                }

                $cutoff = Carbon::parse($period['start_date'])->startOfDay();
                $targetMarks = collect($entries)
                    ->filter(fn (array $mark) => $mark['period_key'] === $periodKey)
                    ->values();

                if ($targetMarks->isEmpty()) {
                    continue;
                }

                $priorMarks = collect($entries)
                    ->filter(fn (array $mark) => $mark['period_key'] !== $periodKey
                        && $this->isBefore($mark['date'], $cutoff, false))
                    ->values();

                if ($priorMarks->isEmpty()) {
                    continue;
                }

                $features = $this->computeFeatures($studentId, $cutoff, false, $priorMarks, $context);
                $enrollment = $this->enrollmentForPeriod($context['enrollmentsByStudent']->get($studentId, collect()), $period);

                $rows->push(array_merge($features, [
                    'student_id' => (int) $student->id,
                    'student_name' => $student->fullName(),
                    'period_key' => $periodKey,
                    'period_label' => $period['label'],
                    'period_start' => $period['start_date']?->toDateString() ?? '',
                    'period_end' => $period['end_date']?->toDateString() ?? '',
                    'period_order' => (int) $period['order'],
                    'academic_year_id' => $period['academic_year_id'],
                    'academic_term_id' => $period['academic_term_id'],
                    'grade_level_id' => $enrollment?->grade_level_id,
                    'section_id' => $enrollment?->section_id,
                    'grade_level' => $enrollment?->gradeLevel?->name,
                    'section' => $enrollment?->section?->name,
                    'target' => round((float) $targetMarks->avg('percentage'), 4),
                ]));
            }
        }

        return $rows->sortBy(fn (array $row) => [$row['period_order'], $row['student_id']])->values();
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  Collection<int, array<string, mixed>>  $priorMarks
     * @return array<string, float|null>
     */
    protected function computeFeatures(int $studentId, Carbon $cutoff, bool $includeCutoff, Collection $priorMarks, array $context): array
    {
        $priorPercentages = $priorMarks->pluck('percentage')->map(fn ($value) => (float) $value)->all();
        $priorAverage = $priorPercentages !== [] ? array_sum($priorPercentages) / count($priorPercentages) : null;

        $latestBySubject = [];
        foreach ($priorMarks as $mark) {
            $latestBySubject[(int) $mark['subject_id']] = (float) $mark['percentage'];
        }
        $subjectPerformanceAverage = $latestBySubject !== []
            ? array_sum($latestBySubject) / count($latestBySubject)
            : null;

        $periodAverages = [];
        foreach ($priorMarks->groupBy('period_key') as $periodKey => $periodMarks) {
            $periodAverages[$periodKey] = [
                'order' => (int) $periodMarks->first()['order'],
                'average' => (float) $periodMarks->avg('percentage'),
            ];
        }
        $historicalProgress = null;
        if (count($periodAverages) >= 2) {
            uasort($periodAverages, fn (array $a, array $b) => $a['order'] <=> $b['order']);
            $ordered = array_values($periodAverages);
            $historicalProgress = round($ordered[count($ordered) - 1]['average'] - $ordered[count($ordered) - 2]['average'], 4);
        }

        $attendanceRecords = $context['attendanceByStudent']->get($studentId, collect())
            ->filter(fn (array $record) => $this->isBefore($record['date'], $cutoff, $includeCutoff));
        $attendanceTotal = $attendanceRecords->count();
        $attendanceRate = null;
        $absenceRate = null;
        if ($attendanceTotal > 0) {
            $present = $attendanceRecords->whereIn('status', ['present', 'late'])->count();
            $absent = $attendanceRecords->where('status', 'absent')->count();
            $attendanceRate = round($present / $attendanceTotal * 100, 4);
            $absenceRate = round($absent / $attendanceTotal * 100, 4);
        }

        $enrolledCourses = $context['courseEnrollmentsByStudent']->get($studentId, collect())
            ->filter(fn (array $enrollment) => $enrollment['enrolled_at'] === null
                || $this->isBefore($enrollment['enrolled_at'], $cutoff, $includeCutoff));
        $courseIds = $enrolledCourses->pluck('course_id')->unique()->values();

        $submissions = $context['assignmentSubmissionsByStudent']->get($studentId, collect())
            ->filter(fn (array $submission) => $this->isBefore($submission['date'], $cutoff, $includeCutoff))
            ->keyBy('assignment_id');

        $expectedAssignments = $context['assignments']
            ->filter(function (Assignment $assignment) use ($courseIds, $cutoff, $includeCutoff) {
                if (! $courseIds->contains((int) $assignment->course_id)) {
                    return false;
                }

                $availableAt = $this->parseDate($assignment->due_at ?? $assignment->created_at);

                return $availableAt === null || $this->isBefore($availableAt, $cutoff, $includeCutoff);
            });

        $assignmentCompletionRate = null;
        $assignmentAverage = null;
        if ($expectedAssignments->isNotEmpty()) {
            $completed = 0;
            $gradedPercentages = [];

            foreach ($expectedAssignments as $assignment) {
                $submission = $submissions->get($assignment->id);

                if (! $submission) {
                    continue;
                }

                $completed++;

                if ($submission['marks_obtained'] !== null && (float) $assignment->max_marks > 0) {
                    $gradedPercentages[] = (float) $submission['marks_obtained'] / (float) $assignment->max_marks * 100;
                }
            }

            $assignmentCompletionRate = round(min(100, $completed / $expectedAssignments->count() * 100), 4);
            $assignmentAverage = $gradedPercentages !== []
                ? round(array_sum($gradedPercentages) / count($gradedPercentages), 4)
                : null;
        }

        $courseLessons = $context['lessons']->only($courseIds->all())->flatten(1)->keyBy('id');
        $lessonProgress = $context['lessonProgressByStudent']->get($studentId, collect())
            ->filter(fn (array $progress) => $this->isBefore($progress['date'], $cutoff, $includeCutoff));

        $lessonCompletionRate = null;
        if ($courseLessons->isNotEmpty()) {
            $completedLessons = $lessonProgress
                ->whereIn('lesson_id', $courseLessons->keys()->all())
                ->pluck('lesson_id')
                ->unique()
                ->count();
            $lessonCompletionRate = round(min(100, $completedLessons / $courseLessons->count() * 100), 4);
        }

        $quizAttempts = $context['quizAttemptsByStudent']->get($studentId, collect())
            ->filter(fn (array $attempt) => $this->isBefore($attempt['date'], $cutoff, $includeCutoff));
        $quizAverage = $quizAttempts->isNotEmpty()
            ? round((float) $quizAttempts->avg('percentage'), 4)
            : null;

        $lmsEngagementEvents = $enrolledCourses->count()
            + $submissions->count()
            + $lessonProgress->count()
            + $quizAttempts->count();

        return [
            'prior_average' => $priorAverage !== null ? round($priorAverage, 4) : null,
            'subject_performance_average' => $subjectPerformanceAverage !== null ? round($subjectPerformanceAverage, 4) : null,
            'attendance_rate' => $attendanceRate,
            'absence_rate' => $absenceRate,
            'assignment_completion_rate' => $assignmentCompletionRate,
            'assignment_average' => $assignmentAverage,
            'lms_engagement' => $lmsEngagementEvents,
            'lesson_completion_rate' => $lessonCompletionRate,
            'quiz_performance_average' => $quizAverage,
            'historical_progress' => $historicalProgress,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $dataset
     * @return array{0: Collection<int, array<string, mixed>>, 1: Collection<int, array<string, mixed>>, 2: string}
     */
    protected function splitDataset(Collection $dataset, float $testFraction): array
    {
        $periodGroups = $dataset->groupBy('period_key')
            ->sortBy(fn (Collection $group) => (int) $group->first()['period_order']);

        if ($periodGroups->count() >= 2) {
            $periodCount = $periodGroups->count();
            $testPeriodCount = max(1, min($periodCount - 1, (int) floor($periodCount * $testFraction)));
            $testPeriodKeys = $periodGroups->keys()->slice($periodCount - $testPeriodCount)->all();

            $train = $dataset->whereNotIn('period_key', $testPeriodKeys)->values();
            $test = $dataset->whereIn('period_key', $testPeriodKeys)->values();

            if ($train->count() >= 4 && $test->isNotEmpty()) {
                return [$train, $test, 'temporal_holdout'];
            }
        }

        $studentHashes = $dataset->pluck('student_id')->unique()
            ->mapWithKeys(fn ($studentId) => [(int) $studentId => hash('sha256', 'student:'.$studentId)])
            ->sort()
            ->keys()
            ->values();

        $studentCount = $studentHashes->count();
        $testStudentCount = max(1, min($studentCount - 1, (int) round($studentCount * $testFraction)));
        $testStudentIds = $studentHashes->take($testStudentCount)->all();

        $test = $dataset->whereIn('student_id', $testStudentIds)->values();
        $train = $dataset->whereNotIn('student_id', $testStudentIds)->values();

        return [$train, $test, 'student_holdout'];
    }

    /**
     * Select stable, non-collinear variables using training rows only.
     *
     * @param  Collection<int, array<string, mixed>>  $train
     * @return array<int, string>
     */
    protected function selectFeatures(Collection $train): array
    {
        $trainCount = $train->count();
        $maxFeatures = max(1, min(5, intdiv($trainCount, 2)));
        $selected = [];
        $selectedVectors = [];
        $candidates = array_keys(self::FEATURE_LABELS);

        foreach ($candidates as $feature) {
            if (count($selected) >= $maxFeatures) {
                break;
            }

            $values = $train->map(fn (array $row) => $row[$feature])
                ->filter(fn ($value) => $value !== null && is_numeric($value))
                ->map(fn ($value) => (float) $value)
                ->values();

            if ($values->count() < max(3, (int) ceil($trainCount * 0.5))) {
                continue;
            }

            if ($this->standardDeviation($values->all()) <= 1e-9) {
                continue;
            }

            $vector = $this->imputedVector($train, $feature);
            $collinear = false;

            foreach ($selectedVectors as $existing) {
                if (abs($this->pearson($vector, $existing)) >= 0.999) {
                    $collinear = true;
                    break;
                }
            }

            if ($collinear) {
                continue;
            }

            $selected[] = $feature;
            $selectedVectors[] = $vector;
        }

        if ($selected === []) {
            throw new RuntimeException('None of the historical predictor variables shows enough variation in the training data to fit a reliable model.');
        }

        return $selected;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $train
     * @param  array<int, string>  $features
     * @return array<string, float>
     */
    protected function featureMeans(Collection $train, array $features): array
    {
        $means = [];

        foreach ($features as $feature) {
            $values = $train->pluck($feature)
                ->filter(fn ($value) => $value !== null && is_numeric($value))
                ->map(fn ($value) => (float) $value);
            $means[$feature] = $values->isNotEmpty() ? (float) $values->avg() : 0.0;
        }

        return $means;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $dataset
     * @param  array<int, string>  $features
     * @param  array<string, float>  $means
     * @return array<int, array{features: array<int, float>, target: float}>
     */
    protected function matrixRows(Collection $dataset, array $features, array $means): array
    {
        return $dataset->map(function (array $row) use ($features, $means) {
            return [
                'features' => array_map(function (string $feature) use ($row, $means) {
                    $value = $row[$feature] ?? null;

                    return is_numeric($value) ? (float) $value : (float) $means[$feature];
                }, $features),
                'target' => (float) ($row['target'] ?? 0),
            ];
        })->values()->all();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, float>  $featureValues
     * @param  array<int, string>  $features
     * @param  array<string, float>  $means
     */
    protected function storePrediction(
        PredictiveModel $model,
        array $row,
        float $predicted,
        array $featureValues,
        array $features,
        array $means,
        string $split,
        float $rmse,
        ?array $classifier,
        ?float $actualOverride,
        ?string $targetPeriodOverride = null,
    ): Prediction {
        $actual = $actualOverride;
        $predicted = round(max(0, min(100, $predicted)), 2);
        $interval = 1.96 * max(0.0, $rmse);
        $classification = $classifier !== null
            ? $this->classifyFeatureVector($featureValues, $classifier)
            : null;
        $rawFeatures = [];
        foreach ($features as $feature) {
            $value = $row[$feature] ?? null;
            $rawFeatures[$feature] = is_numeric($value) ? round((float) $value, 4) : round((float) $means[$feature], 4);
        }

        return Prediction::query()->create([
            'predictive_model_id' => $model->id,
            'school_id' => $row['school_id'] ?? $model->school_id,
            'student_id' => $row['student_id'] ?? null,
            'subject_id' => $row['subject_id'] ?? null,
            'entity_type' => $row['entity_type'] ?? 'student',
            'entity_id' => $row['entity_id'] ?? ($row['student_id'] ?? null),
            'entity_label' => $row['entity_label'] ?? ($row['student_name'] ?? null),
            'grade_level_id' => $row['grade_level_id'] ?? null,
            'section_id' => $row['section_id'] ?? null,
            'course_id' => $row['course_id'] ?? null,
            'academic_year_id' => $row['academic_year_id'] ?? null,
            'academic_term_id' => $row['academic_term_id'] ?? null,
            'target_period' => $targetPeriodOverride ?? ($row['target_period'] ?? ($row['period_label'] ?? null)),
            'predicted_value' => $predicted,
            'actual_value' => $actual !== null ? round(max(0, min(100, $actual)), 2) : null,
            'confidence_lower' => round(max(0, $predicted - $interval), 2),
            'confidence_upper' => round(min(100, $predicted + $interval), 2),
            'residual' => $actual !== null ? round($actual - $predicted, 2) : null,
            'classification_label' => $classification['label'] ?? null,
            'classification_probability' => $classification['probability'] ?? null,
            'is_estimated' => true,
            'split' => $split,
            'features' => array_merge($rawFeatures, [
                '_raw_feature_count' => count($features),
            ]),
            'prediction_date' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<int, string>  $features
     * @param  array<string, float>  $means
     * @param  array<int, float>  $coefficients
     * @return Collection<int, array<string, mixed>>
     */
    protected function forecastRowsFromContext(
        array $context,
        array $features,
        array $means,
        float $intercept,
        array $coefficients,
    ): Collection {
        $rows = collect();
        $cutoff = Carbon::now()->endOfDay();

        foreach ($context['students'] as $student) {
            if ($student->status !== 'active') {
                continue;
            }

            $priorMarks = collect($context['marksByStudent'][$student->id] ?? [])
                ->filter(fn (array $mark) => $this->isBefore($mark['date'], $cutoff, true))
                ->values();

            if ($priorMarks->isEmpty()) {
                continue;
            }

            $featuresValues = $this->computeFeatures((int) $student->id, $cutoff, true, $priorMarks, $context);
            $rawRow = array_merge($featuresValues, [
                'school_id' => $context['school_id'],
                'student_id' => (int) $student->id,
            ]);
            $matrixRow = $this->matrixRows(collect([$rawRow]), $features, $means)[0];
            $prediction = $this->predictAll([$matrixRow], $intercept, $coefficients)[0] ?? 0.0;

            $enrollment = $this->latestEnrollment($context['enrollmentsByStudent']->get($student->id, collect()));
            $rows->push(array_merge($rawRow, [
                'student_name' => $student->fullName(),
                'academic_year_id' => $enrollment?->academic_year_id,
                'academic_term_id' => null,
                'grade_level_id' => $enrollment?->grade_level_id,
                'section_id' => $enrollment?->section_id,
                'grade_level' => $enrollment?->gradeLevel?->name,
                'section' => $enrollment?->section?->name,
                'prediction' => $prediction,
                'feature_values' => $matrixRow['features'],
            ]));
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function periodForExam(mixed $exam, Carbon $markDate): ?array
    {
        $year = $exam->academicYear;
        $term = $exam->academicTerm;

        if ($term) {
            $start = $this->parseDate($term->start_date) ?? $this->parseDate($year?->start_date) ?? $markDate->copy();
            $end = $this->parseDate($term->end_date) ?? $this->parseDate($year?->end_date) ?? $markDate->copy();
            $label = trim(($year?->name ? $year->name.' · ' : '').$term->name);

            return [
                'key' => 'term:'.$term->id,
                'academic_year_id' => (int) ($year?->id ?? $exam->academic_year_id),
                'academic_term_id' => (int) $term->id,
                'label' => $label,
                'order' => $start->timestamp,
                'start_date' => $start,
                'end_date' => $end,
            ];
        }

        if ($year) {
            $start = $this->parseDate($year->start_date) ?? $markDate->copy();
            $end = $this->parseDate($year->end_date) ?? $markDate->copy();

            return [
                'key' => 'year:'.$year->id,
                'academic_year_id' => (int) $year->id,
                'academic_term_id' => null,
                'label' => $year->name,
                'order' => $start->timestamp,
                'start_date' => $start,
                'end_date' => $end,
            ];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $existing
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    protected function mergePeriod(array $existing, array $incoming): array
    {
        if ($incoming['start_date'] && $incoming['start_date']->lt($existing['start_date'])) {
            $existing['start_date'] = $incoming['start_date'];
            $existing['order'] = $incoming['order'];
        }

        if ($incoming['end_date'] && $incoming['end_date']->gt($existing['end_date'])) {
            $existing['end_date'] = $incoming['end_date'];
        }

        return $existing;
    }

    protected function enrollmentForPeriod(Collection $enrollments, array $period): mixed
    {
        return $enrollments->first(fn ($enrollment) => (int) $enrollment->academic_year_id === (int) $period['academic_year_id'])
            ?? $enrollments->sortByDesc('enrolled_on')->first();
    }

    protected function latestEnrollment(Collection $enrollments): mixed
    {
        return $enrollments->sortByDesc(fn ($enrollment) => [
            (int) $enrollment->academicYear?->is_current,
            $enrollment->academic_year_id,
            optional($enrollment->enrolled_on)->timestamp ?? 0,
        ])->first();
    }

    protected function isBefore(?Carbon $date, Carbon $cutoff, bool $inclusive): bool
    {
        if (! $date) {
            return false;
        }

        return $inclusive
            ? $date->lte($cutoff)
            : $date->lt($cutoff);
    }

    protected function parseDate(mixed $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            if ($value instanceof Carbon) {
                return $value->copy();
            }

            if ($value instanceof \DateTimeInterface) {
                return Carbon::instance($value);
            }

            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $periods
     */
    protected function nextPeriodLabel(array $periods, int $schoolId): string
    {
        $latest = collect($periods)->sortByDesc('order')->first();

        if (! $latest) {
            return 'Next assessment period';
        }

        if (! empty($latest['academic_term_id']) && ! empty($latest['academic_year_id'])) {
            $latestTerm = AcademicTerm::withoutGlobalScopes()->find($latest['academic_term_id']);
            $next = AcademicTerm::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->where('academic_year_id', $latest['academic_year_id'])
                ->where('sequence', '>', $latestTerm?->sequence ?? 0)
                ->orderBy('sequence')
                ->first();

            if ($next) {
                return $next->name;
            }

            return 'Next academic period after '.$latest['label'];
        }

        return 'Next academic year after '.$latest['label'];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function trendAnalysisFromContext(array $context): array
    {
        $series = [];

        foreach ($context['periods'] as $key => $period) {
            $marks = collect($context['marksByStudent'])->flatten(1)->where('period_key', $key);

            if ($marks->isEmpty()) {
                continue;
            }

            $series[] = [
                'key' => $key,
                'label' => $period['label'],
                'order' => (int) $period['order'],
                'average' => round((float) $marks->avg('percentage'), 2),
                'marks' => $marks->count(),
            ];
        }

        usort($series, fn (array $a, array $b) => $a['order'] <=> $b['order']);
        $observed = array_column($series, 'average');
        $labels = array_column($series, 'label');

        if (count($series) < 3) {
            return [
                'sufficient' => false,
                'method' => 'ordinary_least_squares_period_trend',
                'labels' => $labels,
                'observed' => $observed,
                'fitted' => [],
                'residuals' => [],
                'forecast' => null,
                'message' => 'At least three academic periods with published results are needed for a time-series trend forecast.',
            ];
        }

        $n = count($observed);
        $meanX = ($n - 1) / 2;
        $meanY = array_sum($observed) / $n;
        $numerator = 0.0;
        $denominator = 0.0;

        foreach ($observed as $index => $value) {
            $numerator += ($index - $meanX) * ($value - $meanY);
            $denominator += ($index - $meanX) ** 2;
        }

        $slope = $denominator > 0 ? $numerator / $denominator : 0.0;
        $intercept = $meanY - $slope * $meanX;
        $fitted = [];
        $residuals = [];

        foreach ($observed as $index => $value) {
            $fit = round(max(0, min(100, $intercept + $slope * $index)), 2);
            $fitted[] = $fit;
            $residuals[] = round($value - $fit, 2);
        }

        $nextValue = max(0, min(100, $intercept + $slope * $n));

        $rows = array_map(fn (float $value) => ['features' => [], 'target' => $value], $observed);

        return [
            'sufficient' => true,
            'method' => 'ordinary_least_squares_period_trend',
            'labels' => $labels,
            'observed' => $observed,
            'fitted' => $fitted,
            'residuals' => $residuals,
            'forecast' => [
                'label' => 'Next period (trend projection)',
                'value' => round($nextValue, 2),
            ],
            'slope' => round($slope, 4),
            'intercept' => round($intercept, 4),
            'r_squared' => $this->rSquared($rows, $fitted),
            'message' => 'Linear trend projection from '.count($observed).' academic periods.',
        ];
    }

    /**
     * Fit a small deterministic logistic regression classifier on training rows only.
     *
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @return array<string, mixed>|null
     */
    protected function fitLogistic(array $rows, float $threshold): ?array
    {
        $targets = array_map(fn (array $row) => (float) $row['target'], $rows);
        $positive = array_filter($targets, fn ($target) => $target < $threshold);
        $negative = array_filter($targets, fn ($target) => $target >= $threshold);

        if (count($positive) < 3 || count($negative) < 3) {
            return null;
        }

        $featureCount = count($rows[0]['features'] ?? []);

        if ($featureCount === 0) {
            return null;
        }

        $means = [];
        $stds = [];

        for ($i = 0; $i < $featureCount; $i++) {
            $column = array_map(fn (array $row) => (float) $row['features'][$i], $rows);
            $means[$i] = array_sum($column) / max(1, count($column));
            $variance = array_sum(array_map(fn ($value) => ($value - $means[$i]) ** 2, $column)) / max(1, count($column));
            $stds[$i] = sqrt($variance) > 1e-9 ? sqrt($variance) : 1.0;
        }

        $weights = array_fill(0, $featureCount, 0.0);
        $bias = 0.0;
        $n = count($rows);
        $learningRate = 0.3;
        $epochs = 800;
        $l2 = 0.01;

        for ($epoch = 0; $epoch < $epochs; $epoch++) {
            $gradientWeights = array_fill(0, $featureCount, 0.0);
            $gradientBias = 0.0;

            foreach ($rows as $row) {
                $z = $bias;
                $standardised = [];

                for ($i = 0; $i < $featureCount; $i++) {
                    $value = ((float) $row['features'][$i] - $means[$i]) / $stds[$i];
                    $standardised[$i] = $value;
                    $z += $weights[$i] * $value;
                }

                $probability = $this->sigmoid($z);
                $label = (float) $row['target'] < $threshold ? 1.0 : 0.0;
                $error = $probability - $label;
                $gradientBias += $error;

                for ($i = 0; $i < $featureCount; $i++) {
                    $gradientWeights[$i] += $error * $standardised[$i];
                }
            }

            $bias -= $learningRate * $gradientBias / $n;

            for ($i = 0; $i < $featureCount; $i++) {
                $weights[$i] -= $learningRate * (($gradientWeights[$i] / $n) + $l2 * $weights[$i]);
            }
        }

        return [
            'type' => 'logistic_regression',
            'positive_class' => 'needs_support',
            'negative_class' => 'on_track',
            'threshold' => $threshold,
            'weights' => array_map(fn ($value) => round((float) $value, 8), $weights),
            'bias' => round($bias, 8),
            'means' => array_map(fn ($value) => round((float) $value, 6), $means),
            'stds' => array_map(fn ($value) => round((float) $value, 6), $stds),
            'training_positive_count' => count($positive),
            'training_negative_count' => count($negative),
            'epochs' => $epochs,
            'learning_rate' => $learningRate,
            'l2_penalty' => $l2,
        ];
    }

    /**
     * @param  array<int, float>  $featureVector
     * @param  array<string, mixed>  $classifier
     * @return array{label: string, probability: float}
     */
    protected function classifyFeatureVector(array $featureVector, array $classifier): array
    {
        $probability = $this->logisticProbability($featureVector, $classifier);

        return [
            'label' => $probability >= 0.5 ? 'needs_support' : 'on_track',
            'probability' => round($probability, 4),
        ];
    }

    /**
     * @param  array<int, float>  $featureVector
     * @param  array<string, mixed>  $classifier
     */
    protected function logisticProbability(array $featureVector, array $classifier): float
    {
        $z = (float) $classifier['bias'];

        foreach ($featureVector as $index => $value) {
            $mean = (float) ($classifier['means'][$index] ?? 0);
            $std = (float) ($classifier['stds'][$index] ?? 1);
            $z += (float) ($classifier['weights'][$index] ?? 0) * (($value - $mean) / ($std ?: 1));
        }

        return $this->sigmoid($z);
    }

    /**
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @param  array<string, mixed>  $classifier
     * @return array<int, float>
     */
    protected function logisticProbabilities(array $rows, array $classifier): array
    {
        return array_map(fn (array $row) => $this->logisticProbability($row['features'], $classifier), $rows);
    }

    /**
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @param  array<int, float>  $probabilities
     * @return array<string, mixed>
     */
    protected function classificationMetrics(array $rows, array $probabilities, float $threshold): array
    {
        $tp = $fp = $tn = $fn = 0;
        $positiveScores = [];
        $negativeScores = [];

        foreach ($rows as $index => $row) {
            $actual = (float) $row['target'] < $threshold;
            $probability = (float) ($probabilities[$index] ?? 0.0);
            $predicted = $probability >= 0.5;

            if ($actual) {
                $positiveScores[] = $probability;
            } else {
                $negativeScores[] = $probability;
            }

            if ($actual && $predicted) {
                $tp++;
            } elseif (! $actual && $predicted) {
                $fp++;
            } elseif ($actual && ! $predicted) {
                $fn++;
            } else {
                $tn++;
            }
        }

        $precision = ($tp + $fp) > 0 ? $tp / ($tp + $fp) : null;
        $recall = ($tp + $fn) > 0 ? $tp / ($tp + $fn) : null;
        $f1 = $precision !== null && $recall !== null && ($precision + $recall) > 0
            ? 2 * $precision * $recall / ($precision + $recall)
            : null;

        $auc = null;
        if ($positiveScores !== [] && $negativeScores !== []) {
            $wins = 0.0;
            foreach ($positiveScores as $positive) {
                foreach ($negativeScores as $negative) {
                    if ($positive > $negative) {
                        $wins += 1.0;
                    } elseif (abs($positive - $negative) < 1e-12) {
                        $wins += 0.5;
                    }
                }
            }
            $auc = round($wins / (count($positiveScores) * count($negativeScores)), 4);
        }

        return [
            'accuracy' => round(($tp + $tn) / max(1, count($rows)), 4),
            'precision' => $precision !== null ? round($precision, 4) : null,
            'recall' => $recall !== null ? round($recall, 4) : null,
            'f1' => $f1 !== null ? round($f1, 4) : null,
            'roc_auc' => $auc,
            'confusion_matrix' => ['tp' => $tp, 'fp' => $fp, 'tn' => $tn, 'fn' => $fn],
            'positive_class' => 'needs_support (below '.rtrim(rtrim(number_format($threshold, 2, '.', ''), '0'), '.').'%)',
            'sample_size' => count($rows),
        ];
    }

    protected function sigmoid(float $z): float
    {
        $z = max(-30, min(30, $z));

        return 1 / (1 + exp(-$z));
    }

    /**
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @param  array<int, float>  $predictions
     */
    protected function meanAbsoluteError(array $rows, array $predictions): float
    {
        $total = 0.0;

        foreach ($rows as $index => $row) {
            $total += abs($row['target'] - $predictions[$index]);
        }

        return round($total / max(count($rows), 1), 4);
    }

    /**
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @param  array<int, float>  $predictions
     */
    protected function rootMeanSquaredError(array $rows, array $predictions): float
    {
        $total = 0.0;

        foreach ($rows as $index => $row) {
            $total += ($row['target'] - $predictions[$index]) ** 2;
        }

        return round(sqrt($total / max(count($rows), 1)), 4);
    }

    /**
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @param  array<int, float>  $predictions
     */
    protected function maxError(array $rows, array $predictions): float
    {
        $max = 0.0;

        foreach ($rows as $index => $row) {
            $max = max($max, abs($row['target'] - $predictions[$index]));
        }

        return round($max, 4);
    }

    /**
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @param  array<int, float>  $predictions
     */
    protected function medianAbsoluteError(array $rows, array $predictions): float
    {
        if ($rows === []) {
            return 0.0;
        }

        $errors = [];
        foreach ($rows as $index => $row) {
            $errors[] = abs($row['target'] - $predictions[$index]);
        }
        sort($errors);
        $count = count($errors);
        $mid = intdiv($count, 2);

        return round($count % 2 === 0 ? ($errors[$mid - 1] + $errors[$mid]) / 2 : $errors[$mid], 4);
    }

    /**
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @param  array<int, float>  $predictions
     */
    protected function meanBias(array $rows, array $predictions): float
    {
        $total = 0.0;

        foreach ($rows as $index => $row) {
            $total += $predictions[$index] - $row['target'];
        }

        return round($total / max(count($rows), 1), 4);
    }

    /**
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @param  array<int, float>  $predictions
     */
    protected function rSquared(array $rows, array $predictions): float
    {
        $mean = array_sum(array_column($rows, 'target')) / max(count($rows), 1);
        $ssRes = 0.0;
        $ssTot = 0.0;

        foreach ($rows as $index => $row) {
            $ssRes += ($row['target'] - $predictions[$index]) ** 2;
            $ssTot += ($row['target'] - $mean) ** 2;
        }

        if ($ssTot <= 0) {
            return 0.0;
        }

        return round(1 - ($ssRes / $ssTot), 4);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $fields
     * @return array<string, array<string, mixed>>
     */
    protected function descriptiveStatistics(Collection $rows, array $fields): array
    {
        $stats = [];

        foreach ($fields as $field) {
            $values = $rows->pluck($field)
                ->filter(fn ($value) => $value !== null && is_numeric($value))
                ->map(fn ($value) => (float) $value)
                ->values()
                ->all();

            if ($values === []) {
                $stats[$field] = ['count' => 0, 'mean' => null, 'median' => null, 'std_dev' => null, 'min' => null, 'max' => null];

                continue;
            }

            sort($values);
            $count = count($values);
            $mean = array_sum($values) / $count;
            $mid = intdiv($count, 2);
            $median = $count % 2 === 0 ? ($values[$mid - 1] + $values[$mid]) / 2 : $values[$mid];

            $stats[$field] = [
                'count' => $count,
                'mean' => round($mean, 4),
                'median' => round((float) $median, 4),
                'std_dev' => round($this->standardDeviation($values), 4),
                'min' => round((float) min($values), 4),
                'max' => round((float) max($values), 4),
            ];
        }

        return $stats;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $fields
     * @return array<string, float|null>
     */
    protected function correlations(Collection $rows, array $fields): array
    {
        $targetValues = $rows->pluck('target')->map(fn ($value) => (float) $value)->values()->all();
        $correlations = [];

        foreach ($fields as $field) {
            $pairs = [];
            foreach ($rows as $index => $row) {
                if (($row[$field] ?? null) !== null && is_numeric($row[$field])) {
                    $pairs[] = [(float) $row[$field], $targetValues[$index]];
                }
            }

            if (count($pairs) < 3) {
                $correlations[$field] = null;

                continue;
            }

            $correlations[$field] = round($this->pearson(array_column($pairs, 0), array_column($pairs, 1)), 4);
        }

        return $correlations;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $fields
     * @return array<string, array<string, float|null>>
     */
    protected function simpleRegressions(Collection $rows, array $fields): array
    {
        $results = [];
        $targets = $rows->pluck('target')->map(fn ($value) => (float) $value)->all();

        foreach ($fields as $field) {
            $xs = [];
            $ys = [];

            foreach ($rows as $index => $row) {
                if (($row[$field] ?? null) !== null && is_numeric($row[$field])) {
                    $xs[] = (float) $row[$field];
                    $ys[] = $targets[$index];
                }
            }

            if (count($xs) < 4 || $this->standardDeviation($xs) <= 1e-9) {
                $results[$field] = ['slope' => null, 'intercept' => null, 'r' => null, 'r_squared' => null, 'sample_size' => count($xs)];

                continue;
            }

            $meanX = array_sum($xs) / count($xs);
            $meanY = array_sum($ys) / count($ys);
            $numerator = 0.0;
            $denominator = 0.0;

            foreach ($xs as $index => $x) {
                $numerator += ($x - $meanX) * ($ys[$index] - $meanY);
                $denominator += ($x - $meanX) ** 2;
            }

            $slope = $denominator > 0 ? $numerator / $denominator : 0.0;
            $intercept = $meanY - $slope * $meanX;
            $r = $this->pearson($xs, $ys);

            $results[$field] = [
                'slope' => round($slope, 6),
                'intercept' => round($intercept, 6),
                'r' => round($r, 4),
                'r_squared' => round($r ** 2, 4),
                'sample_size' => count($xs),
            ];
        }

        return $results;
    }

    /**
     * @param  array<int, string>  $features
     * @param  Collection<int, array<string, mixed>>  $train
     * @param  Collection<int, array<string, mixed>>  $test
     * @param  array<string, mixed>  $trend
     */
    protected function buildLimitations(
        array $features,
        Collection $train,
        Collection $test,
        array $trend,
        bool $classificationAvailable,
        string $validationMethod,
    ): string {
        $limitations = [
            'Estimates come from historical school records only; correlation does not establish causation.',
            'Predictions are advisory screening signals and must not independently determine admission, promotion, retention, punishment or graduation.',
            'Confidence bounds are approximate intervals based on test RMSE, not formal prediction intervals.',
            'Historical features are computed strictly before each target period starts to avoid train/test leakage.',
            'Validation split: '.$validationMethod.'.',
        ];

        if (count($features) < count(self::FEATURE_LABELS)) {
            $limitations[] = 'Variables without sufficient variation or historical coverage were excluded: '.implode(', ', array_diff(array_keys(self::FEATURE_LABELS), $features)).'.';
        }

        $imputed = 0;
        foreach ($features as $feature) {
            $imputed += $train->filter(fn (array $row) => ($row[$feature] ?? null) === null || ! is_numeric($row[$feature]))->count();
        }
        if ($imputed > 0) {
            $limitations[] = $imputed.' missing predictor value(s) in the training rows were imputed with training-set means.';
        }

        if (! $trend['sufficient']) {
            $limitations[] = $trend['message'];
        }

        if (! $classificationAvailable) {
            $limitations[] = 'The pass/support classification model was not fitted because fewer than three observations were available in one outcome class in the training data.';
        }

        if ($train->count() < 30) {
            $limitations[] = 'The training sample is small ('.$train->count().' observations); evaluation metrics have wide uncertainty.';
        }

        $limitations[] = sprintf(
            'Training observations: %d; testing observations: %d; total sample: %d.',
            $train->count(),
            $test->count(),
            $train->count() + $test->count(),
        );

        return implode(' ', $limitations);
    }

    /**
     * @param  array<string, mixed>  $periods
     * @param  Collection<int, array<string, mixed>>  $train
     * @param  Collection<int, array<string, mixed>>  $test
     * @return array<string, mixed>
     */
    protected function periodSummary(array $periods, Collection $train, Collection $test): array
    {
        $summarize = fn (Collection $rows) => $rows->groupBy('period_key')->map(function (Collection $group, $key) {
            return [
                'key' => $key,
                'label' => $group->first()['period_label'],
                'period_start' => $group->first()['period_start'],
                'period_end' => $group->first()['period_end'],
                'observations' => $group->count(),
                'mean_target' => round((float) $group->avg('target'), 2),
            ];
        })->values()->all();

        return [
            'training' => $summarize($train),
            'testing' => $summarize($test),
            'available_periods' => collect($periods)->map(fn (array $period) => [
                'key' => $period['key'],
                'label' => $period['label'],
                'start' => $period['start_date']?->toDateString(),
                'end' => $period['end_date']?->toDateString(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  Collection<int, array<string, mixed>>  $forecastRows
     * @return Collection<int, Prediction>
     */
    protected function storeLevelPredictions(
        PredictiveModel $model,
        ?School $school,
        array $context,
        Collection $forecastRows,
        string $forecastLabel,
        float $rmse,
    ): Collection {
        $predictions = collect();

        if ($forecastRows->isEmpty()) {
            return $predictions;
        }

        $studentPredictions = $forecastRows->keyBy('student_id');
        $latestPeriod = collect($context['periods'])->sortByDesc('order')->first();
        $latestMarks = $latestPeriod
            ? collect($context['marksByStudent'])->flatten(1)->where('period_key', $latestPeriod['key'])
            : collect();
        $latestPeriodAverageByStudent = $latestMarks->groupBy('student_id')
            ->map(fn (Collection $group) => (float) $group->avg('percentage'));

        $groups = [
            'grade' => [],
            'section' => [],
            'subject' => [],
            'course' => [],
            'school' => [[
                'id' => $school?->id,
                'label' => $school?->name ?? 'School',
                'student_ids' => $studentPredictions->keys()->all(),
                'extra' => [],
                'actual' => $latestPeriodAverageByStudent->isNotEmpty()
                    ? round((float) $latestPeriodAverageByStudent->avg(), 2)
                    : null,
            ]],
        ];

        foreach ($forecastRows as $row) {
            $studentId = (int) $row['student_id'];

            if (! empty($row['grade_level_id'])) {
                $key = (string) $row['grade_level_id'];
                $groups['grade'][$key] ??= [
                    'id' => (int) $row['grade_level_id'],
                    'label' => $row['grade_level'] ?? 'Grade',
                    'student_ids' => [],
                    'extra' => ['grade_level_id' => (int) $row['grade_level_id']],
                    'actual' => null,
                ];
                $groups['grade'][$key]['student_ids'][] = $studentId;
            }

            if (! empty($row['section_id'])) {
                $key = (string) $row['section_id'];
                $groups['section'][$key] ??= [
                    'id' => (int) $row['section_id'],
                    'label' => trim(($row['grade_level'] ?? 'Grade').' · '.($row['section'] ?? 'Section')),
                    'student_ids' => [],
                    'extra' => [
                        'grade_level_id' => $row['grade_level_id'] ?? null,
                        'section_id' => (int) $row['section_id'],
                    ],
                    'actual' => null,
                ];
                $groups['section'][$key]['student_ids'][] = $studentId;
            }
        }

        $subjectNames = Subject::withoutGlobalScopes()->where('school_id', $school?->id)->pluck('name', 'id');
        foreach ($latestMarks->groupBy('subject_id') as $subjectId => $subjectMarks) {
            $studentIds = $subjectMarks->pluck('student_id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn (int $id) => $studentPredictions->has($id))
                ->unique()
                ->values()
                ->all();

            if ($studentIds === []) {
                continue;
            }

            $groups['subject'][(string) $subjectId] = [
                'id' => (int) $subjectId,
                'label' => $subjectNames[$subjectId] ?? 'Subject',
                'student_ids' => $studentIds,
                'extra' => ['subject_id' => (int) $subjectId],
                'actual' => $subjectMarks->isNotEmpty() ? round((float) $subjectMarks->avg('percentage'), 2) : null,
            ];
        }

        $courseNames = Course::withoutGlobalScopes()->where('school_id', $school?->id)->pluck('title', 'id');
        foreach ($context['courseEnrollmentsByStudent'] as $studentId => $enrollments) {
            if (! $studentPredictions->has($studentId)) {
                continue;
            }

            foreach ($enrollments->pluck('course_id')->unique() as $courseId) {
                $groups['course'][(string) $courseId] ??= [
                    'id' => (int) $courseId,
                    'label' => $courseNames[$courseId] ?? 'Course',
                    'student_ids' => [],
                    'extra' => ['course_id' => (int) $courseId],
                    'actual' => null,
                ];
                $groups['course'][(string) $courseId]['student_ids'][] = (int) $studentId;
            }
        }

        $interval = 1.96 * max(0.0, $rmse);

        foreach ($groups as $entityType => $entityGroups) {
            foreach ($entityGroups as $group) {
                $studentIds = array_values(array_unique($group['student_ids']));
                $forecastValues = collect($studentIds)
                    ->map(fn ($studentId) => $studentPredictions->get($studentId)['prediction'] ?? null)
                    ->filter(fn ($value) => $value !== null);

                if ($forecastValues->isEmpty()) {
                    continue;
                }

                $actual = $group['actual'];
                if ($actual === null && $studentIds !== []) {
                    $latestValues = collect($studentIds)
                        ->map(fn ($studentId) => $latestPeriodAverageByStudent->get($studentId))
                        ->filter(fn ($value) => $value !== null);
                    $actual = $latestValues->isNotEmpty() ? round((float) $latestValues->avg(), 2) : null;
                }

                $predicted = round(max(0, min(100, (float) $forecastValues->avg())), 2);

                $predictions->push(Prediction::query()->create([
                    'predictive_model_id' => $model->id,
                    'school_id' => $school?->id,
                    'entity_type' => $entityType,
                    'entity_id' => $group['id'],
                    'entity_label' => $group['label'],
                    'subject_id' => $group['extra']['subject_id'] ?? null,
                    'course_id' => $group['extra']['course_id'] ?? null,
                    'grade_level_id' => $group['extra']['grade_level_id'] ?? ($entityType === 'grade' ? $group['id'] : null),
                    'section_id' => $group['extra']['section_id'] ?? null,
                    'academic_year_id' => $latestPeriod['academic_year_id'] ?? null,
                    'academic_term_id' => $latestPeriod['academic_term_id'] ?? null,
                    'predicted_value' => $predicted,
                    'actual_value' => $actual,
                    'confidence_lower' => round(max(0, $predicted - $interval), 2),
                    'confidence_upper' => round(min(100, $predicted + $interval), 2),
                    'residual' => null,
                    'classification_label' => null,
                    'classification_probability' => null,
                    'is_estimated' => true,
                    'split' => 'level_forecast',
                    'target_period' => $forecastLabel,
                    'features' => [
                        'student_count' => count($studentIds),
                        'latest_observed_average' => $actual,
                    ],
                    'prediction_date' => now(),
                ]));
            }
        }

        return $predictions;
    }

    /**
     * @param  array<int, float>  $values
     */
    protected function standardDeviation(array $values): float
    {
        $count = count($values);

        if ($count <= 1) {
            return 0.0;
        }

        $mean = array_sum($values) / $count;
        $variance = array_sum(array_map(fn ($value) => ($value - $mean) ** 2, $values)) / $count;

        return sqrt($variance);
    }

    /**
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     */
    protected function pearson(array $a, array $b): float
    {
        $count = min(count($a), count($b));

        if ($count < 2) {
            return 0.0;
        }

        $a = array_slice(array_map('floatval', $a), 0, $count);
        $b = array_slice(array_map('floatval', $b), 0, $count);
        $meanA = array_sum($a) / $count;
        $meanB = array_sum($b) / $count;
        $numerator = 0.0;
        $denA = 0.0;
        $denB = 0.0;

        for ($i = 0; $i < $count; $i++) {
            $da = $a[$i] - $meanA;
            $db = $b[$i] - $meanB;
            $numerator += $da * $db;
            $denA += $da ** 2;
            $denB += $db ** 2;
        }

        if ($denA <= 0 || $denB <= 0) {
            return 0.0;
        }

        return $numerator / sqrt($denA * $denB);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, float>
     */
    protected function imputedVector(Collection $rows, string $feature): array
    {
        $values = $rows->pluck($feature)
            ->filter(fn ($value) => $value !== null && is_numeric($value))
            ->map(fn ($value) => (float) $value);
        $mean = $values->isNotEmpty() ? (float) $values->avg() : 0.0;

        return $rows->map(fn (array $row) => is_numeric($row[$feature] ?? null) ? (float) $row[$feature] : $mean)->all();
    }

    /**
     * Solve the normal equations with Gaussian elimination on standardised
     * training features, then convert coefficients back to raw feature units.
     *
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @return array{0: float, 1: array<int, float>}
     */
    protected function fit(array $rows, int $featureCount): array
    {
        $n = count($rows);

        if ($n <= $featureCount + 1) {
            throw new RuntimeException('Not enough training rows to fit the model.');
        }

        $means = [];
        $stds = [];

        for ($j = 0; $j < $featureCount; $j++) {
            $column = array_map(fn (array $row) => (float) $row['features'][$j], $rows);
            $means[$j] = array_sum($column) / $n;
            $variance = array_sum(array_map(fn ($value) => ($value - $means[$j]) ** 2, $column)) / $n;
            $std = sqrt($variance);
            $stds[$j] = $std > 1e-9 ? $std : 1.0;
        }

        $dimension = $featureCount + 1;
        $matrix = array_fill(0, $dimension, array_fill(0, $dimension + 1, 0.0));

        foreach ($rows as $row) {
            $values = [1.0];
            for ($j = 0; $j < $featureCount; $j++) {
                $values[] = ((float) $row['features'][$j] - $means[$j]) / $stds[$j];
            }

            for ($i = 0; $i < $dimension; $i++) {
                for ($j = 0; $j < $dimension; $j++) {
                    $matrix[$i][$j] += $values[$i] * $values[$j];
                }

                $matrix[$i][$dimension] += $values[$i] * $row['target'];
            }
        }

        for ($i = 1; $i < $dimension; $i++) {
            $matrix[$i][$i] += 1e-6;
        }

        for ($pivot = 0; $pivot < $dimension; $pivot++) {
            $maxRow = $pivot;

            for ($row = $pivot + 1; $row < $dimension; $row++) {
                if (abs($matrix[$row][$pivot]) > abs($matrix[$maxRow][$pivot])) {
                    $maxRow = $row;
                }
            }

            if (abs($matrix[$maxRow][$pivot]) < 1e-12) {
                throw new RuntimeException('The feature matrix is singular; reduce redundant features or add more varied data.');
            }

            [$matrix[$pivot], $matrix[$maxRow]] = [$matrix[$maxRow], $matrix[$pivot]];

            for ($row = 0; $row < $dimension; $row++) {
                if ($row === $pivot) {
                    continue;
                }

                $factor = $matrix[$row][$pivot] / $matrix[$pivot][$pivot];

                for ($col = $pivot; $col <= $dimension; $col++) {
                    $matrix[$row][$col] -= $factor * $matrix[$pivot][$col];
                }
            }
        }

        $solution = [];

        for ($i = 0; $i < $dimension; $i++) {
            $solution[$i] = $matrix[$i][$dimension] / $matrix[$i][$i];
        }

        $standardisedIntercept = (float) array_shift($solution);
        $rawCoefficients = [];

        for ($j = 0; $j < $featureCount; $j++) {
            $rawCoefficients[$j] = ((float) $solution[$j]) / $stds[$j];
        }

        $rawIntercept = $standardisedIntercept - array_sum(array_map(
            fn (int $j) => $rawCoefficients[$j] * $means[$j],
            range(0, max(0, $featureCount - 1)),
        ));

        return [(float) $rawIntercept, array_map('floatval', $rawCoefficients)];
    }

    /**
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @param  array<int, float>  $coefficients
     * @return array<int, float>
     */
    protected function predictAll(array $rows, float $intercept, array $coefficients): array
    {
        return array_map(function (array $row) use ($intercept, $coefficients) {
            $value = $intercept;

            foreach ($coefficients as $index => $coefficient) {
                $value += $coefficient * (float) ($row['features'][$index] ?? 0);
            }

            return round(max(0, min(100, $value)), 2);
        }, $rows);
    }
}
