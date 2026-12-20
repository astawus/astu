<?php

namespace App\Http\Controllers;

use App\Services\CspReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CspReportController extends Controller
{
    public function store(Request $request, CspReportService $service): JsonResponse|Response
    {
        $result = $service->handle(
            $request->headers->get('Content-Type'),
            $request->getContent(),
            $request->ip(),
        );

        if ($result['http_status'] === 204) {
            return response()->noContent();
        }

        return response()->json(['message' => $result['message']], $result['http_status']);
    }
}
