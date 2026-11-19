<?php

namespace App\Domain\Activity\Actions;

use App\Models\Activity;
use App\Models\GuestIdentity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RecordActivity
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function handle(int $workspaceId, User|GuestIdentity|null $actor, Model $subject, string $eventType, array $properties = []): Activity
    {
        return Activity::query()->create([
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actor instanceof User ? $actor->id : null,
            'guest_identity_id' => $actor instanceof GuestIdentity ? $actor->id : null,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'event_type' => $eventType,
            'properties' => $properties,
        ]);
    }
}
