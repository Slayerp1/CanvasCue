<?php

namespace App\Domain\Notifications\Services;

use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationDeliveryTelemetry
{
    /**
     * @param  array<string, bool|int|string|null>  $identifiers
     */
    public function succeeded(string $deliveryType, array $identifiers, int $itemCount = 1): void
    {
        $this->write('succeeded', $deliveryType, $identifiers, ['item_count' => $itemCount]);
    }

    /**
     * @param  array<string, bool|int|string|null>  $identifiers
     */
    public function cancelled(string $deliveryType, array $identifiers, string $reasonCode): void
    {
        $this->write('cancelled', $deliveryType, $identifiers, ['reason_code' => $reasonCode]);
    }

    /**
     * @param  array<string, bool|int|string|null>  $identifiers
     */
    public function failed(string $deliveryType, array $identifiers, Throwable $exception): void
    {
        $this->write('failed', $deliveryType, $identifiers, ['exception_class' => $exception::class]);
    }

    /**
     * @param  array<string, bool|int|string|null>  $identifiers
     * @param  array<string, bool|int|string|null>  $details
     */
    private function write(string $outcome, string $deliveryType, array $identifiers, array $details): void
    {
        $allowedIdentifiers = collect($identifiers)->only([
            'user_public_id',
            'canvas_public_id',
            'reminder_public_id',
            'recipient_type',
        ])->all();

        Log::info('notification.delivery.metric', [
            'delivery_type' => $deliveryType,
            'outcome' => $outcome,
            ...$allowedIdentifiers,
            ...$details,
        ]);
    }
}
