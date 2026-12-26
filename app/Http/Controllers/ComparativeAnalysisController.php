<?php

namespace App\Http\Controllers;

use App\Services\ComparativeAnalysisService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ComparativeAnalysisController extends Controller
{
    public function index(Request $request, ComparativeAnalysisService $analysis): View
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $data = $analysis->analyze(
            $school,
            $request->only([
                'academic_year_id',
                'academic_term_id',
                'grade_level_id',
                'section_id',
                'subject_id',
            ]),
            true,
            true,
        );

        return view('analytics.comparison', array_merge($data, [
            'canPlatform' => $request->user()->isPlatformAdmin(),
        ]));
    }
}
