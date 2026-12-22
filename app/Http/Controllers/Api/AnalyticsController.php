<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Services\Analytics\AnalyticsSummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnalyticsController extends Controller
{
    public function overview(Request $request, AnalyticsSummaryService $analytics): JsonResponse
    {
        $schoolId = $this->schoolId();
        $year = AcademicYear::query()->where('is_current', true)->first();
        $overview = $analytics->overview($schoolId, $year, $request->boolean('refresh'));

        return response()->json([
            'data' => array_merge($overview['data'], [
                'generated_at' => $overview['computed_at'],
                'cached' => $overview['cached'],
            ]),
        ]);
    }
}
