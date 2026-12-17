<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class SystemController extends Controller
{
    public function health(): JsonResponse
    {
        $database = true;

        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            $database = false;
        }

        return response()->json([
            'status' => $database ? 'ok' : 'degraded',
            'api_version' => 'v1',
            'database' => $database ? 'connected' : 'unavailable',
            'timestamp' => now()->toIso8601String(),
        ], $database ? 200 : 503);
    }
}
