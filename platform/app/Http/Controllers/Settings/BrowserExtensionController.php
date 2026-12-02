<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Connection codes for the CanvasCue browser extension: Sanctum tokens limited to the
 * "extension" ability, stored hashed, expiring after 90 days, and revocable here.
 */
class BrowserExtensionController extends Controller
{
    public const TOKEN_NAME = 'browser-extension';

    public const ABILITY = 'extension';

    public function edit(Request $request): Response
    {
        return Inertia::render('settings/browser-extension', [
            'connections' => $request->user()->tokens()
                ->where('name', self::TOKEN_NAME)
                ->latest()
                ->get()
                ->map(fn (PersonalAccessToken $token): array => [
                    'id' => self::publicId($token),
                    'createdAt' => $token->created_at?->toISOString(),
                    'lastUsedAt' => $token->last_used_at?->toISOString(),
                    'expiresAt' => $token->expires_at?->toISOString(),
                ])->all(),
            'appUrl' => rtrim($request->getSchemeAndHttpHost(), '/'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        // Keep the list short: at most 10 live connections per person.
        abort_if($request->user()->tokens()->where('name', self::TOKEN_NAME)->count() >= 10, 422, 'Revoke an old connection first.');

        $token = $request->user()->createToken(self::TOKEN_NAME, [self::ABILITY], now()->addDays(90));

        // The plain code is shown once; only its hash is stored.
        return response()->json(['code' => $token->plainTextToken, 'id' => self::publicId($token->accessToken)], 201);
    }

    public function destroy(Request $request, string $connection): JsonResponse
    {
        $token = $request->user()->tokens()
            ->where('name', self::TOKEN_NAME)
            ->get()
            ->first(fn (PersonalAccessToken $token): bool => hash_equals(self::publicId($token), $connection));
        abort_if($token === null, 404);
        $token->delete();

        return response()->json(['revoked' => true]);
    }

    /** Opaque identifier for a connection, so the token's sequential database id is never exposed. */
    public static function publicId(PersonalAccessToken $token): string
    {
        return substr(hash_hmac('sha256', 'extension-token:'.$token->getKey(), (string) config('app.key')), 0, 24);
    }
}
