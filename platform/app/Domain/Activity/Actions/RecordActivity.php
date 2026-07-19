<?php

namespace App\Domain\Activity\Actions;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RecordActivity
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function handle(int $workspaceId, ?User $actor, Model $subject, string $eventType, array $properties = []): Activity
    {
        return Activity::query()->create([
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actor?->id,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'event_type' => $eventType,
            'properties' => $properties,
        ]);
    }
}
