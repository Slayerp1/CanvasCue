<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Domain\Webhooks\DispatchWebhooks;
use App\Http\Controllers\Controller;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Outgoing webhooks for a workspace (Settings → Integrations). Owners and admins only.
 * Endpoints must be public HTTPS addresses; the signing secret is shown once and stored encrypted.
 */
class WebhookController extends Controller
{
    public const MAX_WEBHOOKS = 10;

    /** @return array<string, mixed> */
    public static function payload(Webhook $webhook): array
    {
        return [
            'id' => $webhook->public_id,
            'url' => $webhook->url,
            'events' => array_values($webhook->events ?? []),
            'includeTeamOnly' => $webhook->include_team_only,
            'active' => $webhook->active,
            'consecutiveFailures' => $webhook->consecutive_failures,
            'lastDeliveryAt' => $webhook->last_delivery_at?->toISOString(),
            'createdAt' => $webhook->created_at?->toISOString(),
        ];
    }

    public function store(Request $request, Workspace $workspace, WebsiteUrlSafety $urlSafety): JsonResponse
    {
        abort_unless($request->user()->canManageWorkspace($workspace), 403);
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(array_keys(Webhook::EVENTS))],
            'include_team_only' => ['boolean'],
        ]);
        abort_if($workspace->webhooks()->count() >= self::MAX_WEBHOOKS, 422, 'Remove a webhook first (limit '.self::MAX_WEBHOOKS.').');
        $url = $this->safeUrl($validated['url'], $urlSafety);

        $secret = 'whsec_'.Str::random(40);
        $webhook = $workspace->webhooks()->create([
            'created_by_user_id' => $request->user()->id,
            'url' => $url,
            'secret' => $secret,
            'events' => array_values(array_unique($validated['events'])),
            'include_team_only' => $request->boolean('include_team_only'),
            'active' => true,
        ]);

        return response()->json(['webhook' => self::payload($webhook), 'secret' => $secret], 201);
    }

    public function update(Request $request, Webhook $webhook): JsonResponse
    {
        $this->authorizeManage($request, $webhook);
        $validated = $request->validate([
            'active' => ['sometimes', 'boolean'],
            'events' => ['sometimes', 'array', 'min:1'],
            'events.*' => [Rule::in(array_keys(Webhook::EVENTS))],
            'include_team_only' => ['sometimes', 'boolean'],
        ]);
        $webhook->fill($validated);
        if (($validated['active'] ?? false) === true) {
            $webhook->consecutive_failures = 0;
        }
        $webhook->save();

        return response()->json(['webhook' => self::payload($webhook)]);
    }

    public function destroy(Request $request, Webhook $webhook): JsonResponse
    {
        $this->authorizeManage($request, $webhook);
        $webhook->delete();

        return response()->json(['deleted' => true]);
    }

    public function test(Request $request, Webhook $webhook, DispatchWebhooks $dispatch): JsonResponse
    {
        $this->authorizeManage($request, $webhook);
        $delivery = $dispatch->test($webhook);

        return response()->json(['delivery' => self::deliveryPayload($delivery)]);
    }

    public function deliveries(Request $request, Webhook $webhook): JsonResponse
    {
        $this->authorizeManage($request, $webhook);

        return response()->json([
            'deliveries' => $webhook->deliveries()->orderByDesc('id')->limit(20)->get()
                ->map(fn (WebhookDelivery $delivery): array => self::deliveryPayload($delivery))->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function deliveryPayload(WebhookDelivery $delivery): array
    {
        return [
            'id' => $delivery->public_id,
            'event' => $delivery->event,
            'status' => $delivery->status,
            'responseStatus' => $delivery->response_status,
            'error' => $delivery->error,
            'attempts' => $delivery->attempts,
            'durationMs' => $delivery->duration_ms,
            'createdAt' => $delivery->created_at?->toISOString(),
        ];
    }

    private function authorizeManage(Request $request, Webhook $webhook): void
    {
        $webhook->loadMissing('workspace');
        abort_unless($webhook->workspace !== null && $request->user()->canManageWorkspace($webhook->workspace), 403);
    }

    private function safeUrl(string $url, WebsiteUrlSafety $urlSafety): string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            throw ValidationException::withMessages(['url' => 'Enter a valid HTTPS address without a username or password in it.']);
        }
        if (! str_starts_with(strtolower(trim($url)), 'https://')) {
            throw ValidationException::withMessages(['url' => 'Webhook addresses must start with https://.']);
        }
        try {
            $safe = $urlSafety->validate($url);
        } catch (UnsafeWebsiteUrlException) {
            throw ValidationException::withMessages(['url' => 'Use a public HTTPS address. Private, local and internal addresses are not allowed.']);
        }

        // Keep the path and query (endpoints often need them); validation used the host only.
        return trim($url) === '' ? $safe->normalized : trim($url);
    }
}
