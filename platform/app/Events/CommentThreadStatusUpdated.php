<?php

namespace App\Events;

use App\Models\CommentThread;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CommentThreadStatusUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly CommentThread $thread,
        public readonly string $canvasPublicId,
        public readonly array $payload
    ) {}

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('canvas.'.$this->canvasPublicId),
        ];
    }

    public function broadcastWith(): array
    {
        return [
            'thread' => $this->payload,
        ];
    }
}
