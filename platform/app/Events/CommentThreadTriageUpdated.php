<?php

namespace App\Events;

use App\Models\CommentThread;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CommentThreadTriageUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly CommentThread $thread,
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
            new PresenceChannel('canvas.'.$this->thread->canvas->public_id),
        ];
    }

    public function broadcastWith(): array
    {
        // IDs only: clients fetch the thread through an authorized endpoint, so no comment
        // content reaches a socket whose subscriber may have lost access since subscribing.
        return [
            'thread_id' => $this->thread->public_id,
        ];
    }
}
