<?php

namespace App\Http\Controllers;

use App\Domain\Operations\Actions\RunHealthChecks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /health: 200 when ok or degraded, 503 when a check is down. Only the overall status is public; the
 * per-check details need the configured health token, so the endpoint reveals nothing about internals.
 */
class HealthController extends Controller
{
    public function __invoke(Request $request, RunHealthChecks $runHealthChecks): JsonResponse
    {
        $result = $runHealthChecks->handle();

        $token = (string) config('canvascue.health.token', '');
        $given = (string) ($request->header('X-Health-Token') ?? $request->query('token', ''));
        $detailed = $token !== '' && hash_equals($token, $given);

        return response()
            ->json($detailed ? $result : ['status' => $result['status']], $result['status'] === 'down' ? 503 : 200)
            ->header('Cache-Control', 'no-store');
    }
}
