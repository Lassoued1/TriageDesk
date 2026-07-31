<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Intake\Contracts\InboundMailDriver;
use App\Jobs\ProcessInboundEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * POST /webhooks/inbound-email (FR-1.1 / FR-1.7).
 *
 * Fast-ack contract (§6.5): verify the signature, enqueue the parse/persist,
 * return 200 immediately. Invalid signatures are rejected with 403 and logged;
 * nothing is persisted. The route is rate-limited (FR-1.7).
 */
final class InboundEmailController extends Controller
{
    public function __invoke(Request $request, InboundMailDriver $driver): JsonResponse
    {
        if (! $driver->verify($request)) {
            Log::warning('Rejected inbound-email webhook: invalid signature.', [
                'ip' => $request->ip(),
            ]);

            abort(403);
        }

        ProcessInboundEmail::dispatch($request->json()->all());

        return response()->json(['status' => 'accepted']);
    }
}
