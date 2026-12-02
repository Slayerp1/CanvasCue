<?php

namespace App\Domain\Realtime\Contracts;

use App\Models\User;

interface TerminatesRealtimeConnections
{
    public function terminate(User $user): void;
}
