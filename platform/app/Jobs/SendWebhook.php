<?php

namespace App\Jobs;

use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Webhooks\WebhookPayload;
use App\Models\Activity;
use App\Models\Canvas;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;

/**
 * Delivers one webhook event: signed JSON POST, retried with backoff, SSRF-safe (TargetHttpClient).
 * Signature header: X-CanvasCue-Signature: t=<unix>,v1=<hex HMAC-SHA256 of "<t>.<body>" with the secret>.
 */
class SendWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly int $webhookId,
        public readonly string $event,
        public readonly ?int $activityId,
        public ?int $deliveryId = null,
        public readonly bool $retry = true,
        /** "Send to webhook": ['canvas_id' => int, 'thread_ids' => list<int>, 'actor' => ?string]. */
        public readonly ?array $manual = null,
    ) {}

    public function handle(TargetHttpClient $client, WebhookPayload $payloads): void
    {
        $webhook = Webhook::query()->find($this->webhookId);
        if ($webhook === null || (! $webhook->active && $this->event !== 'webhook.test')) {
            return;
        }

        if ($this->event === 'webhook.test') {
            $data = $payloads->sample();
        } elseif ($this->event === Webhook::MANUAL_EVENT) {
            $canvas = Canvas::query()->where('workspace_id', $webhook->workspace_id)->find($this->manual['canvas_id'] ?? null);
            $data = $canvas ? $payloads->forThreads($canvas, $this->manual['thread_ids'] ?? [], $this->manual['actor'] ?? null, $webhook->include_team_only) : null;
            if ($data === null) {
                return;
            }
        } else {
            $activity = Activity::query()->find($this->activityId);
            $data = $activity ? $payloads->forActivity($activity, $this->event, $webhook->include_team_only) : null;
            if ($data === null) {
                return;
            }
        }

        $delivery = $this->deliveryId ? WebhookDelivery::query()->find($this->deliveryId) : null;
        $delivery ??= $webhook->deliveries()->create(['event' => $this->event, 'status' => 'pending']);
        $this->deliveryId = $delivery->id;

        $body = json_encode(['id' => $delivery->public_id, ...$data, 'workspace' => ['id' => $webhook->workspace->public_id, 'name' => $webhook->workspace->name]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, (string) $webhook->secret);
        $started = microtime(true);
        $status = null;
        $error = null;

        try {
            $response = $client->postJson($webhook->url, (string) $body, [
                'X-CanvasCue-Event' => $this->event,
                'X-CanvasCue-Delivery' => $delivery->public_id,
                'X-CanvasCue-Signature' => "t={$timestamp},v1={$signature}",
            ]);
            $status = $response->status();
            if (! $response->successful()) {
                $error = "HTTP {$status}";
            }
        } catch (UnsafeWebsiteUrlException $exception) {
            $error = 'Blocked: the address is not a public website ('.$exception->reason.').';
        } catch (\Throwable $exception) {
            $error = Str::limit('Could not connect: '.$exception->getMessage(), 250);
        }

        $ok = $error === null;
        $delivery->forceFill([
            'status' => $ok ? 'succeeded' : 'failed',
            'response_status' => $status,
            'error' => $error,
            'attempts' => $delivery->attempts + 1,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'delivered_at' => $ok ? now() : null,
        ])->save();

        $failures = $ok ? 0 : $webhook->consecutive_failures + 1;
        $webhook->forceFill([
            'last_delivery_at' => now(),
            'consecutive_failures' => $failures,
            'active' => $webhook->active && $failures < Webhook::MAX_CONSECUTIVE_FAILURES,
        ])->save();
        $this->prune($webhook);

        // Retry later (with backoff) unless this was a test or blocked by URL safety.
        if (! $ok && $this->retry && ! str_starts_with((string) $error, 'Blocked') && $this->attempts() < $this->tries) {
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);
        }
    }

    /** Keep the delivery log short: the latest 50 per webhook. */
    private function prune(Webhook $webhook): void
    {
        $keep = $webhook->deliveries()->orderByDesc('id')->limit(50)->pluck('id');
        $webhook->deliveries()->whereNotIn('id', $keep)->delete();
    }
}
