<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Webhook extends Model
{
    use HasUlids;

    /** Event names sent to webhooks (stable, documented in docs/WEBHOOKS.md). */
    public const EVENTS = [
        'comment.created' => 'New comment',
        'comment.replied' => 'New reply',
        'comment.status_changed' => 'Comment status changed',
        'review.approved' => 'Review approved',
        'review.changes_requested' => 'Changes requested',
        'canvas.created' => 'Canvas created',
    ];

    /** Sent on demand ("Send to webhook" in the review sidebar), not a subscription. */
    public const MANUAL_EVENT = 'comments.exported';

    /** Activity event type → webhook event name. */
    public const ACTIVITY_EVENTS = [
        'comment_thread.created' => 'comment.created',
        'comment.created' => 'comment.replied',
        'comment_thread.status_updated' => 'comment.status_changed',
        'review.approved' => 'review.approved',
        'review.changes_requested' => 'review.changes_requested',
        'canvas.created' => 'canvas.created',
    ];

    /** Turned off automatically after this many failed deliveries in a row. */
    public const MAX_CONSECUTIVE_FAILURES = 20;

    protected $fillable = ['workspace_id', 'created_by_user_id', 'url', 'secret', 'events', 'include_team_only', 'active', 'consecutive_failures', 'last_delivery_at'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'events' => 'array',
            'include_team_only' => 'boolean',
            'active' => 'boolean',
            'last_delivery_at' => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }
}
