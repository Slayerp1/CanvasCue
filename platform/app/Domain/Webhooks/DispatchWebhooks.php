<?php

namespace App\Domain\Webhooks;

use App\Jobs\SendWebhook;
use App\Models\Activity;
use App\Models\Webhook;
use App\Models\WebhookDelivery;

/**
 * Queues webhook deliveries for an activity, after the surrounding transaction commits.
 * Called from RecordActivity, so every recorded event can reach subscribed webhooks.
 */
class DispatchWebhooks
{
    public function forActivity(Activity $activity): void
    {
        $event = Webhook::ACTIVITY_EVENTS[$activity->event_type] ?? null;
        if ($event === null) {
            return;
        }

        $webhooks = Webhook::query()->where('workspace_id', $activity->workspace_id)->where('active', true)->get()
            ->filter(fn (Webhook $webhook): bool => in_array($event, $webhook->events ?? [], true));

        foreach ($webhooks as $webhook) {
            SendWebhook::dispatch($webhook->id, $event, $activity->id)->afterCommit();
        }
    }

    /** "Send test" from the settings page. */
    public function test(Webhook $webhook): WebhookDelivery
    {
        $delivery = $webhook->deliveries()->create(['event' => 'webhook.test', 'status' => 'pending']);
        SendWebhook::dispatchSync($webhook->id, 'webhook.test', null, $delivery->id, retry: false);

        return $delivery->refresh();
    }
}
