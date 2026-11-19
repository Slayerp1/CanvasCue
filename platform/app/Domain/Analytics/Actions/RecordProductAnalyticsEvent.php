<?php

namespace App\Domain\Analytics\Actions;

use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Models\Canvas;
use App\Models\GuestIdentity;
use App\Models\ProductAnalyticsEvent;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

class RecordProductAnalyticsEvent
{
    /** @param array<string, mixed> $properties */
    public function recordBestEffort(
        Workspace $workspace,
        User|GuestIdentity $actor,
        ProductAnalyticsEventName $event,
        array $properties,
    ): ?ProductAnalyticsEvent {
        try {
            return $this->handle($workspace, $actor, $event, $properties);
        } catch (Throwable $exception) {
            $this->reportFailure($workspace, $event, $exception);

            return null;
        }
    }

    /** @param array<string, mixed> $properties */
    public function handle(
        Workspace $workspace,
        User|GuestIdentity $actor,
        ProductAnalyticsEventName $event,
        array $properties,
    ): ?ProductAnalyticsEvent {
        $authorized = $actor instanceof User
            ? $actor->belongsToWorkspace($workspace)
            : Canvas::query()
                ->whereKey($actor->canvas_id)
                ->where('workspace_id', $workspace->id)
                ->exists();

        if (! $authorized) {
            throw new AuthorizationException('You are not authorized to record analytics for this workspace.');
        }

        $rules = $event->rules();
        if (array_diff(array_keys($properties), array_keys($rules)) !== []) {
            throw new InvalidArgumentException('Unsupported analytics properties.');
        }

        $validated = Validator::make($properties, $rules)->validate();

        if (! config('canvascue.analytics.enabled', false)
            || data_get($workspace->settings, 'privacy.product_analytics_enabled', true) === false) {
            return null;
        }

        $retentionDays = min(max((int) config('canvascue.analytics.retention_days', 30), 1), 365);

        try {
            return ProductAnalyticsEvent::query()->create([
                'workspace_id' => $workspace->id,
                'event_name' => $event->value,
                'properties' => $validated,
                'occurred_at' => now(),
                'expires_at' => now()->addDays($retentionDays),
            ]);
        } catch (Throwable $exception) {
            $this->reportFailure($workspace, $event, $exception);

            return null;
        }
    }

    public function reportFailure(
        Workspace $workspace,
        ProductAnalyticsEventName $event,
        Throwable $exception,
    ): void {
        Log::warning('product_analytics.record_failed', [
            'workspace_public_id' => $workspace->public_id,
            'event_name' => $event->value,
            'exception_class' => $exception::class,
        ]);
    }
}
