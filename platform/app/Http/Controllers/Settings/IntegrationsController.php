<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Webhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Settings → Integrations: personal access tokens for the agent API, MCP server and CLI (ADR-008).
 * Tokens are hashed, shown once, expire after 7 days to 1 year (the creator's choice), and are listed by
 * opaque ids. Each token is labelled with its use (API, MCP or CLI) through a `use:*` ability.
 */
class IntegrationsController extends Controller
{
    public const TOKEN_NAME = 'personal-access';

    public const SCOPE_READ = 'comments:read';

    public const SCOPE_WRITE = 'comments:write';

    public const MAX_TOKENS = 20;

    public const USES = ['api', 'mcp', 'cli'];

    public const EXPIRY_DAYS = [7, 30, 60, 90, 180, 365];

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
                    'use' => self::useOf($token),
                    'createdAt' => $token->created_at?->toISOString(),
                    'lastUsedAt' => $token->last_used_at?->toISOString(),
                    'expiresAt' => $token->expires_at?->toISOString(),
                ])->all(),
            'appUrl' => rtrim($request->getSchemeAndHttpHost(), '/'),
            'webhooks' => $this->webhooksFor($request),
            'webhookEvents' => Webhook::EVENTS,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'write' => ['boolean'],
            'use' => ['sometimes', 'string', 'in:'.implode(',', self::USES)],
            'expires_in_days' => ['sometimes', 'integer', 'in:'.implode(',', self::EXPIRY_DAYS)],
        ]);
        abort_if($request->user()->tokens()->where('name', 'like', self::TOKEN_NAME.'%')->count() >= self::MAX_TOKENS, 422, 'Revoke an old token first.');

        $scopes = $request->boolean('write') ? [self::SCOPE_READ, self::SCOPE_WRITE] : [self::SCOPE_READ];
        $scopes[] = 'use:'.($validated['use'] ?? 'api');
        $days = (int) ($validated['expires_in_days'] ?? 90);
        // The label is kept in the token name after a fixed prefix, so the prefix identifies the kind.
        $token = $request->user()->createToken(self::TOKEN_NAME.':'.trim($validated['label']), $scopes, now()->addDays($days));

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

    /** What the token was made for; tokens from before this choice existed count as API tokens. */
    private static function useOf(PersonalAccessToken $token): string
    {
        foreach (self::USES as $use) {
            if (in_array('use:'.$use, $token->abilities ?? [], true)) {
                return $use;
            }
        }

        return 'api';
    }

    private static function labelOf(PersonalAccessToken $token): string
    {
        return str_starts_with($token->name, self::TOKEN_NAME.':') ? substr($token->name, strlen(self::TOKEN_NAME) + 1) : 'Token';
    }

    /**
     * The current workspace's webhooks, for owners and admins (null hides the section).
     *
     * @return array{workspaceId: string, workspaceName: string, items: list<array<string, mixed>>}|null
     */
    private function webhooksFor(Request $request): ?array
    {
        $membership = $request->user()->workspaceMemberships()
            ->when($request->session()->get('active_workspace_id'), fn ($query, $id) => $query->where('workspace_id', $id))
            ->with('workspace')
            ->first();
        $workspace = $membership?->workspace;
        if ($workspace === null || ! $request->user()->canManageWorkspace($workspace)) {
            return null;
        }

        return [
            'workspaceId' => $workspace->public_id,
            'workspaceName' => $workspace->name,
            'items' => $workspace->webhooks()->latest()->get()->map(fn (Webhook $webhook): array => WebhookController::payload($webhook))->all(),
        ];
    }
}
