<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ProductAnalyticsEvent extends Model
{
    public $timestamps = false;

    protected $hidden = [
        'id',
        'workspace_id',
    ];

    protected $fillable = [
        'public_id',
        'workspace_id',
        'event_name',
        'properties',
        'occurred_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'occurred_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ProductAnalyticsEvent $event): void {
            $event->public_id ??= (string) Str::ulid();
        });
    }

    /** @return BelongsTo<Workspace, ProductAnalyticsEvent> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
