<?php

namespace App\Domain\Realtime\Services;

use App\Domain\Realtime\Contracts\TerminatesRealtimeConnections;
use App\Models\User;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Throwable;

class ReverbConnectionTerminator implements TerminatesRealtimeConnections
{
    public function __construct(private readonly BroadcastManager $broadcasts) {}

    public function terminate(User $user): void
    {
        $connection = config('broadcasting.default');

        if (! in_array($connection, ['reverb', 'pusher'], true)) {
            return;
        }

        try {
            $broadcaster = $this->broadcasts->connection($connection);

            if (! $broadcaster instanceof PusherBroadcaster) {
                return;
            }

            $broadcaster->getPusher()->terminateUserConnections($user->public_id);
        } catch (Throwable $exception) {
            // Membership revocation remains authoritative in MySQL even if the
            // realtime server is unavailable. Reconnect authorization will deny access.
            report($exception);
        }
    }
}
