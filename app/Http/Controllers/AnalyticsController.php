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

        $predictions = $latestModel
            ? Prediction::query()
                ->where('predictive_model_id', $latestModel->id)
                ->with('student')
                ->orderByRaw('ABS(predicted_value - actual_value) DESC')
                ->take(15)
                ->get()
            : collect();

        return view('analytics.index', array_merge($summary['data'], [
            'years' => $years,
            'year' => $year,
            'models' => $models,
            'latestModel' => $latestModel,
            'predictions' => $predictions,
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
            'Model trained on %d students (train %d / test %d). R² %.4f, MAE %.2f, RMSE %.2f. Predictions are a screening signal, not a grade forecast.',
            $result['model']->sample_size,
            $result['diagnostics']['train'],
            $result['diagnostics']['test'],
            (float) $result['model']->r_squared,
            (float) $result['model']->mae,
            (float) $result['model']->rmse,
        ));
    }
}
