<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentWebhookService;
use App\Services\Sms\SmsWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Server-to-server provider callbacks.
 *
 * These routes are registered outside the web and API groups so they have no
 * session, CSRF token or Sanctum authentication. Authenticity is established
 * solely through the signed callback payload.
 */
class WebhookController extends Controller
{
    public function sms(Request $request, string $provider, SmsWebhookService $service): JsonResponse
    {
        $rawBody = $request->getContent();

        $result = $service->handle($provider, $request->headers->all(), $rawBody);

        return response()->json($result['payload'], $result['http_status']);
    }

    public function payment(Request $request, string $provider, PaymentWebhookService $service): JsonResponse
    {
        $rawBody = $request->getContent();

        $result = $service->handle($provider, $request->headers->all(), $rawBody);

        return response()->json($result['payload'], $result['http_status']);
    }
}
