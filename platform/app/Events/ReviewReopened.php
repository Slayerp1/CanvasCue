<?php

namespace App\Events;

use App\Models\Canvas;
use App\Models\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ReviewReopened implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Canvas $canvas,
        public readonly User $actor
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new PresenceChannel('canvas.'.$this->canvas->public_id)];
    }

    public function broadcastWith(): array
    {
        return [
            'canvas' => [
                'id' => $this->canvas->public_id,
                'status' => $this->canvas->status,
                'reviewFinishedAt' => $this->canvas->review_finished_at?->toISOString(),
            ],
            'actor' => [
                'id' => $this->actor->public_id,
                'name' => $this->actor->name,
            ],
        ];
    }
}
