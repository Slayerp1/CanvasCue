<?php

namespace App\Models;

use App\Domain\Canvases\Enums\ReviewDecisionOutcome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CanvasReviewDecision extends Model
{
    protected $fillable = [
        'public_id',
        'workspace_id',
        'canvas_id',
        'canvas_version_id',
        'actor_user_id',
        'guest_identity_id',
        'outcome',
        'note',
    ];

    protected function casts(): array
    {
        return ['outcome' => ReviewDecisionOutcome::class];
    }

    protected static function booted(): void
    {
        static::creating(function (CanvasReviewDecision $decision): void {
            $decision->public_id ??= (string) Str::ulid();
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function canvas(): BelongsTo
    {
        return $this->belongsTo(Canvas::class);
    }

    public function canvasVersion(): BelongsTo
    {
        return $this->belongsTo(CanvasVersion::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function guestIdentity(): BelongsTo
    {
        return $this->belongsTo(GuestIdentity::class);
    }
}
