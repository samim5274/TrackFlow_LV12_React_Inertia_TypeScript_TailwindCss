<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Operations\HealthChecks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** For uptime monitors. Unlike /up, it also checks the parts that work in the background. */
class HealthController extends Controller
{
    public function __invoke(Request $request, HealthChecks $checks): JsonResponse
    {
        $token = (string) config('tracking.health.token');
        // Looks like any unknown address until a token is configured.
        abort_if($token === '', 404);
        $given = (string) ($request->bearerToken() ?: $request->header('X-Health-Token'));
        if (! hash_equals($token, $given)) {
            return response()->json(['message' => 'Invalid token.'], 401);
        }

        $database = $checks->database();
        try {
            $backlog = $database ? $checks->backlogMinutes() : null;
        } catch (Throwable) {
            $backlog = null;
        }
        $results = [
            'database' => $database,
            'cache' => $checks->cache(),
            'worker' => $checks->workerRunning(),
            'scheduler' => $checks->schedulerRunning(),
            'backlog' => $backlog !== null && $backlog < config('tracking.health.backlog_minutes'),
        ];
        $ok = ! in_array(false, $results, true);

        return response()->json(['status' => $ok ? 'ok' : 'failing', 'checks' => $results, 'oldest_waiting_minutes' => $backlog], $ok ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }
}
