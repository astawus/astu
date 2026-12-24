<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OpenApiSpecification;
use Illuminate\Http\JsonResponse;

class OpenApiController extends Controller
{
    public function show(OpenApiSpecification $specification): JsonResponse
    {
        return response()->json($specification->build());
    }
}
