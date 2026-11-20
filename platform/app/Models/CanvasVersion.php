<?php

namespace App\Models;

use Database\Factories\CanvasVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CanvasVersion extends Model
{
    /** @use HasFactory<CanvasVersionFactory> */
    use HasFactory;

    protected $fillable = [
        'public_id',
        'workspace_id',
        'project_id',
        'canvas_id',
        'version_number',
        'name',
        'created_by_user_id',
        'source_url',
        'normalized_url',
        'source_asset_id',
        'status',
        'review_finished_at',
    ];

    protected function casts(): array
    {
        return [
            'review_finished_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CanvasVersion $version): void {
            $version->public_id ??= (string) Str::ulid();
            $version->status ??= Canvas::STATUS_ACTIVE;
        });
    }

    /** @return BelongsTo<Workspace, CanvasVersion> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<Project, CanvasVersion> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Canvas, CanvasVersion> */
    public function canvas(): BelongsTo
    {
        return $this->belongsTo(Canvas::class);
    }

    /** @return BelongsTo<User, CanvasVersion> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<CanvasImage, CanvasVersion> Images of an image canvas in this version (ADR-009). */
    public function images(): HasMany
    {
        return $this->hasMany(CanvasImage::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<CommentThread, CanvasVersion> */
    public function commentThreads(): HasMany
    {
        return $this->hasMany(CommentThread::class);
    }

    /** @return HasMany<CanvasReviewDecision, CanvasVersion> */
    public function reviewDecisions(): HasMany
    {
        return $this->hasMany(CanvasReviewDecision::class);
    }

    /** The file this version reviews (image/PDF canvases). */
    public function sourceAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'source_asset_id');
    }
}
