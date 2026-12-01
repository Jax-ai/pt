<?php

namespace App\Http\Controllers;

use App\Services\Strava\StravaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

use function Illuminate\Support\defer;

/**
 * Strava push subscription callback (developers.strava.com/docs/webhooks). Strava needs an answer within two
 * seconds, so events are handled after the response is sent.
 */
class StravaWebhookController extends Controller
{
    /** Subscription handshake. PHP turns the "hub.*" query keys into "hub_*". */
    public function verify(Request $request): JsonResponse
    {
        $expected = (string) config('services.strava.webhook_verify_token');
        abort_if($expected === '' || $request->query('hub_mode') !== 'subscribe'
            || ! hash_equals($expected, (string) $request->query('hub_verify_token')), 403);

        return response()->json(['hub.challenge' => (string) $request->query('hub_challenge')]);
    }

    public function handle(Request $request, StravaService $strava): Response
    {
        $event = $request->validate([
            'object_type' => 'required|string|in:activity,athlete',
            'object_id' => 'required|integer',
            'aspect_type' => 'required|string|in:create,update,delete',
            'owner_id' => 'required|integer',
            'updates' => 'nullable|array',
            'upload_id' => 'nullable|integer',
        ]);

        defer(fn () => $strava->handleWebhookEvent($event));

        return response()->noContent(200);
    }
}
