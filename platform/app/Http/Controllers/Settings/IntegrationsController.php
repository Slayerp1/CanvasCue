<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Settings → Integrations: personal access tokens for the agent API, MCP server and CLI (ADR-008).
 * Tokens are hashed, shown once, expire after 90 days, and are listed by opaque ids.
 */
class IntegrationsController extends Controller
{
    public const TOKEN_NAME = 'personal-access';

    public const SCOPE_READ = 'comments:read';

    public const SCOPE_WRITE = 'comments:write';

    public const MAX_TOKENS = 20;

    public function edit(Request $request): Response
    {
        return Inertia::render('settings/integrations', [
            'tokens' => $request->user()->tokens()
                ->where('name', 'like', self::TOKEN_NAME.'%')
                ->latest()
                ->get()
                ->map(fn (PersonalAccessToken $token): array => [
                    'id' => BrowserExtensionController::publicId($token),
                    'label' => self::labelOf($token),
                    'canWrite' => $token->can(self::SCOPE_WRITE),
                    'createdAt' => $token->created_at?->toISOString(),
                    'lastUsedAt' => $token->last_used_at?->toISOString(),
                    'expiresAt' => $token->expires_at?->toISOString(),
                ])->all(),
            'appUrl' => rtrim($request->getSchemeAndHttpHost(), '/'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'write' => ['boolean'],
        ]);
        abort_if($request->user()->tokens()->where('name', 'like', self::TOKEN_NAME.'%')->count() >= self::MAX_TOKENS, 422, 'Revoke an old token first.');

        $scopes = $request->boolean('write') ? [self::SCOPE_READ, self::SCOPE_WRITE] : [self::SCOPE_READ];
        // The label is kept in the token name after a fixed prefix, so the prefix identifies the kind.
        $token = $request->user()->createToken(self::TOKEN_NAME.':'.trim($validated['label']), $scopes, now()->addDays(90));

        return response()->json(['token' => $token->plainTextToken, 'id' => BrowserExtensionController::publicId($token->accessToken)], 201);
    }

    public function destroy(Request $request, string $token): JsonResponse
    {
        $match = $request->user()->tokens()
            ->where('name', 'like', self::TOKEN_NAME.'%')
            ->get()
            ->first(fn (PersonalAccessToken $candidate): bool => hash_equals(BrowserExtensionController::publicId($candidate), $token));
        abort_if($match === null, 404);
        $match->delete();

        return response()->json(['revoked' => true]);
    }

    public static function isPersonalToken(PersonalAccessToken $token): bool
    {
        return $token->name === self::TOKEN_NAME || str_starts_with($token->name, self::TOKEN_NAME.':');
    }

    private static function labelOf(PersonalAccessToken $token): string
    {
        return str_starts_with($token->name, self::TOKEN_NAME.':') ? substr($token->name, strlen(self::TOKEN_NAME) + 1) : 'Token';
    }
}
