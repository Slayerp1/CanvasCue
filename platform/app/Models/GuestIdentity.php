<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class GuestIdentity extends Model
{
    protected $fillable = [
        'public_id',
        'canvas_id',
        'display_name',
        'email',
        'browser_token_hash',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (GuestIdentity $identity): void {
            $identity->public_id ??= (string) Str::ulid();
        });
    }

    public function canvas(): BelongsTo
    {
        return $this->belongsTo(Canvas::class);
    }

    public function commentThreads(): HasMany
    {
        return $this->hasMany(CommentThread::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function reviewDecisions(): HasMany
    {
        return $this->hasMany(CanvasReviewDecision::class);
    }
}
