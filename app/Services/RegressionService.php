<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\CourseEnrollment;
use App\Models\ExamMark;
use App\Models\Prediction;
use App\Models\PredictiveModel;
use App\Models\Student;
use Illuminate\Support\Collection;
use RuntimeException;

class RegressionService
{
    /**
     * Train an ordinary least squares model that predicts a student's average
     * score from attendance, prior average, grade level and LMS activity.
     *
     * @return array{
     *     model: PredictiveModel,
     *     predictions: Collection<int, Prediction>,
     *     diagnostics: array<string, mixed>
     * }
     */
    public function train(int $schoolId, ?int $trainedBy = null, float $testFraction = 0.25): array
    {
        $dataset = $this->dataset($schoolId);

        if ($dataset->count() < 8) {
            throw new RuntimeException('At least 8 students with published results and attendance are needed to fit a regression model. Currently available: '.$dataset->count().'.');
        }

        $featureNames = ['attendance_rate', 'prior_average', 'grade_level', 'lms_enrollments'];

        $rows = $dataset->map(fn (array $row) => [
            'student_id' => $row['student_id'],
            'features' => array_map(fn (string $name) => (float) $row[$name], $featureNames),
            'target' => (float) $row['target'],
        ])->values();

        $shuffled = $rows->shuffle();
        $testCount = max(1, (int) round($shuffled->count() * $testFraction));
        $test = $shuffled->take($testCount)->values();
        $train = $shuffled->slice($testCount)->values();

        [$intercept, $coefficients] = $this->fit($train->all(), count($featureNames));

        $trainPredictions = $this->predictAll($train->all(), $intercept, $coefficients);
        $testPredictions = $this->predictAll($test->all(), $intercept, $coefficients);

        $model = PredictiveModel::query()->create([
            'school_id' => $schoolId,
            'name' => 'Student performance (OLS)',
            'version' => now()->format('Y.m.d.His'),
            'target' => 'average_score',
            'features' => $featureNames,
            'sample_size' => $rows->count(),
            'train_size' => $train->count(),
            'test_size' => $test->count(),
            'r_squared' => $this->rSquared($test->all(), $testPredictions),
            'mae' => $this->meanAbsoluteError($test->all(), $testPredictions),
            'rmse' => $this->rootMeanSquaredError($test->all(), $testPredictions),
            'coefficients' => array_combine($featureNames, array_map(fn (float $value) => round($value, 6), $coefficients)),
            'intercept' => round($intercept, 6),
            'notes' => 'Trained on '.$train->count().' students, tested on '.$test->count().'. Features are derived from published marks, attendance registers and LMS enrolments. Correlation is not causation; treat predictions as a screening signal only.',
            'trained_by' => $trainedBy,
            'trained_at' => now(),
        ]);

        $predictions = collect();

        foreach ($train as $index => $row) {
            $predictions->push(Prediction::query()->create([
                'predictive_model_id' => $model->id,
                'school_id' => $schoolId,
                'student_id' => $row['student_id'],
                'predicted_value' => $trainPredictions[$index],
                'actual_value' => $row['target'],
                'split' => 'training',
                'features' => array_combine($featureNames, $row['features']),
            ]));
        }

        foreach ($test as $index => $row) {
            $predictions->push(Prediction::query()->create([
                'predictive_model_id' => $model->id,
                'school_id' => $schoolId,
                'student_id' => $row['student_id'],
                'predicted_value' => $testPredictions[$index],
                'actual_value' => $row['target'],
                'split' => 'testing',
                'features' => array_combine($featureNames, $row['features']),
            ]));
        }

        return [
            'model' => $model,
            'predictions' => $predictions,
            'diagnostics' => [
                'train' => $train->count(),
                'test' => $test->count(),
                'mean_target' => round($rows->avg('target'), 2),
            ],
        ];
    }

    /**
     * Build the modelling dataset from live records only.
     *
     * @return Collection<int, array<string, float|int>>
     */
    public function dataset(int $schoolId): Collection
    {
        $currentYear = AcademicYear::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('is_current', true)
            ->first();

        $students = Student::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('status', 'active')
            ->with(['enrollments.gradeLevel'])
            ->get();

        $attendance = AttendanceRecord::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->selectRaw('student_id, COUNT(*) as total, SUM(CASE WHEN status IN ("present", "late") THEN 1 ELSE 0 END) as present')
            ->groupBy('student_id')
            ->get()
            ->keyBy('student_id');

        $lms = CourseEnrollment::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->selectRaw('student_id, COUNT(*) as total')
            ->groupBy('student_id')
            ->pluck('total', 'student_id');

        return $students->map(function (Student $student) use ($schoolId, $attendance, $lms) {
            $attendanceRow = $attendance->get($student->id);

            if (! $attendanceRow || (int) $attendanceRow->total === 0) {
                return null;
            }

            $marks = ExamMark::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->where('student_id', $student->id)
                ->whereHas('exam', fn ($query) => $query->whereNotNull('published_at'))
                ->with('exam:id,max_marks')
                ->get();

            if ($marks->isEmpty()) {
                return null;
            }

            $obtained = 0.0;
            $maximum = 0.0;

            foreach ($marks as $mark) {
                if ($mark->is_absent || $mark->exam === null) {
                    continue;
                }

                $obtained += (float) $mark->marks_obtained;
                $maximum += (float) $mark->exam->max_marks;
            }

            if ($maximum <= 0) {
                return null;
            }

            $average = $obtained / $maximum * 100;
            $enrollment = $student->enrollments->firstWhere('status', 'active');
            $gradeLevel = (int) ($enrollment?->gradeLevel?->level ?? 0);

            return [
                'student_id' => $student->id,
                'attendance_rate' => (float) $attendanceRow->present / (float) $attendanceRow->total * 100,
                'prior_average' => $average,
                'grade_level' => $gradeLevel,
                'lms_enrollments' => (int) ($lms[$student->id] ?? 0),
                'target' => $average,
            ];
        })->filter()->values();
    }

    /**
     * Solve the normal equations with Gaussian elimination.
     *
     * @param  array<int, array{features: array<int, float>, target: float}>  $rows
     * @return array{0: float, 1: array<int, float>}
     */
    protected function fit(array $rows, int $featureCount): array
    {
        $n = count($rows);

        if ($n <= $featureCount) {
            throw new RuntimeException('Not enough training rows to fit the model.');
        }

        $dimension = $featureCount + 1;
        $matrix = array_fill(0, $dimension, array_fill(0, $dimension + 1, 0.0));

        foreach ($rows as $row) {
            $values = array_merge([1.0], $row['features']);

            for ($i = 0; $i < $dimension; $i++) {
                for ($j = 0; $j < $dimension; $j++) {
                    $matrix[$i][$j] += $values[$i] * $values[$j];
                }

                $matrix[$i][$dimension] += $values[$i] * $row['target'];
            }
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

        $intercept = array_shift($solution);

        return [$intercept, array_values($solution)];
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
                $value += $coefficient * ($row['features'][$index] ?? 0);
            }

            return round($value, 2);
        }, $rows);
    }

    /**
     * @param  array<int, array{target: float}>  $rows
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
     * @param  array<int, array{target: float}>  $rows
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
     * @param  array<int, array{target: float}>  $rows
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
}
