<?php

namespace App\Http\Controllers;

use App\Services\MonitoringEvaluationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonitoringEvaluationController extends Controller
{
    public function index(Request $request, MonitoringEvaluationService $service): View
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $evaluation = $service->evaluate($school, $request->only([
            'academic_year_id',
            'academic_term_id',
            'grade_level_id',
            'section_id',
            'subject_id',
        ]), true);

        return view('analytics.monitoring', [
            'evaluation' => $evaluation,
            'canPlatform' => $request->user()->isPlatformAdmin(),
            'canManageDefinitions' => $request->user()->hasPermission('indicators.manage'),
        ]);
    }

    public function platform(Request $request, MonitoringEvaluationService $service): View
    {
        return view('platform.reports.monitoring', $service->platformOverview($request->only([
            'school_id',
            'academic_year_name',
            'academic_term_name',
        ])));
    }
}
