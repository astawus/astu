<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Prediction;
use App\Models\PredictiveModel;
use App\Services\Analytics\AnalyticsSummaryService;
use App\Services\RegressionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Throwable;

class AnalyticsController extends Controller
{
    public function index(Request $request, AnalyticsSummaryService $summaries): View
    {
        $schoolId = $this->schoolId();

        $years = AcademicYear::query()->orderByDesc('start_date')->get();
        $year = $request->integer('academic_year_id')
            ? $years->firstWhere('id', $request->integer('academic_year_id'))
            : ($years->firstWhere('is_current', true) ?? $years->first());

        $summary = $summaries->summary($schoolId, $year, $request->boolean('refresh'));

        $models = PredictiveModel::query()->where('school_id', $schoolId)->latest('trained_at')->get();
        $latestModel = $models->first();

        $evaluationCount = 0;
        $evaluationPredictions = collect();
        $forecastPredictions = collect();
        $levelPredictions = collect();

        if ($latestModel) {
            $evaluationQuery = Prediction::query()
                ->where('predictive_model_id', $latestModel->id)
                ->whereIn('split', ['training', 'testing']);

            $evaluationCount = (clone $evaluationQuery)->count();
            $evaluationPredictions = $evaluationQuery
                ->with(['student', 'subject'])
                ->orderBy('split')
                ->orderBy('id')
                ->take(80)
                ->get();

            $forecastPredictions = Prediction::query()
                ->where('predictive_model_id', $latestModel->id)
                ->where('split', 'forecast')
                ->with(['student', 'gradeLevel', 'section'])
                ->orderByDesc('predicted_value')
                ->take(60)
                ->get();

            $levelPredictions = Prediction::query()
                ->where('predictive_model_id', $latestModel->id)
                ->where('split', 'level_forecast')
                ->orderBy('entity_type')
                ->orderByDesc('predicted_value')
                ->get()
                ->groupBy('entity_type');
        }

        $regressionLine = null;

        if ($latestModel) {
            $correlations = is_array($latestModel->correlations) ? $latestModel->correlations : [];
            $simpleRegressions = is_array($latestModel->simple_regressions) ? $latestModel->simple_regressions : [];
            $bestStrength = -1.0;

            foreach ($latestModel->features ?? [] as $feature) {
                $correlation = $correlations[$feature] ?? null;
                $simple = $simpleRegressions[$feature] ?? null;

                if ($correlation === null || ! is_array($simple) || ($simple['slope'] ?? null) === null) {
                    continue;
                }

                $points = $evaluationPredictions
                    ->filter(fn (Prediction $prediction) => $prediction->actual_value !== null
                        && is_numeric(($prediction->features ?? [])[$feature] ?? null))
                    ->map(fn (Prediction $prediction) => [
                        'x' => round((float) $prediction->features[$feature], 2),
                        'y' => round((float) $prediction->actual_value, 2),
                        'label' => $prediction->student?->fullName() ?? $prediction->entity_label,
                    ])
                    ->values();

                if ($points->count() < 2 || abs((float) $correlation) <= $bestStrength) {
                    continue;
                }

                $bestStrength = abs((float) $correlation);
                $minX = (float) $points->min('x');
                $maxX = (float) $points->max('x');

                if (abs($maxX - $minX) < 1e-9) {
                    continue;
                }

                $slope = (float) $simple['slope'];
                $intercept = (float) $simple['intercept'];

                $regressionLine = [
                    'feature' => $feature,
                    'label' => RegressionService::FEATURE_LABELS[$feature] ?? $feature,
                    'slope' => $slope,
                    'intercept' => $intercept,
                    'r' => (float) $correlation,
                    'r_squared' => $simple['r_squared'] ?? null,
                    'points' => $points->all(),
                    'line' => [
                        ['x' => round($minX, 2), 'y' => round(max(0, min(100, $intercept + $slope * $minX)), 2)],
                        ['x' => round($maxX, 2), 'y' => round(max(0, min(100, $intercept + $slope * $maxX)), 2)],
                    ],
                ];
            }
        }

        return view('analytics.index', array_merge($summary['data'], [
            'years' => $years,
            'year' => $year,
            'models' => $models,
            'latestModel' => $latestModel,
            'trend' => $latestModel && is_array($latestModel->trend) ? $latestModel->trend : null,
            'evaluationPredictions' => $evaluationPredictions,
            'evaluationCount' => $evaluationCount,
            'forecastPredictions' => $forecastPredictions,
            'levelPredictions' => $levelPredictions,
            'regressionLine' => $regressionLine,
            'featureLabels' => RegressionService::FEATURE_LABELS,
            'predictions' => $evaluationPredictions,
            'computedAt' => $summary['computed_at'],
            'computedAtDisplay' => Carbon::parse($summary['computed_at'])->format('d M Y H:i:s'),
            'cached' => $summary['cached'],
            'cacheTtl' => $summary['cache_ttl'],
            'cacheFailed' => $summary['cache_failed'],
            'canTrain' => $request->user()->hasPermission('analytics.predict'),
            'isPlatform' => $request->user()->isPlatformAdmin(),
        ]));
    }

    public function train(Request $request, RegressionService $regression): RedirectResponse
    {
        $schoolId = $this->schoolId();

        abort_unless($schoolId, 403, 'Select or switch to a school before training a model.');

        try {
            $result = $regression->train($schoolId, $request->user()->id);
        } catch (Throwable $exception) {
            return back()->with('error', 'Model could not be trained: '.$exception->getMessage());
        }

        $this->audit('analytics.model_trained', $result['model'], 'Regression model trained with '.$result['model']->sample_size.' students');

        return back()->with('success', sprintf(
            'Model trained on %d historical observations (train %d / test %d, %s). R² %.4f, MAE %.2f, RMSE %.2f. Predictions are an advisory screening signal, not a guaranteed result.',
            $result['model']->sample_size,
            $result['diagnostics']['train'],
            $result['diagnostics']['test'],
            str_replace('_', ' ', (string) $result['model']->validation_method),
            (float) $result['model']->r_squared,
            (float) $result['model']->mae,
            (float) $result['model']->rmse,
        ));
    }
}
