<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class Activity extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'public_id',
        'workspace_id',
        'actor_user_id',
        'guest_identity_id',
        'subject_type',
        'subject_id',
        'event_type',
        'properties',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Activity $activity): void {
            $activity->public_id ??= (string) Str::ulid();
            $activity->created_at ??= now();
        });
    }

    /** @return BelongsTo<Workspace, Activity> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<User, Activity> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** @return BelongsTo<GuestIdentity, Activity> */
    public function guestActor(): BelongsTo
    {
        return $this->belongsTo(GuestIdentity::class, 'guest_identity_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
