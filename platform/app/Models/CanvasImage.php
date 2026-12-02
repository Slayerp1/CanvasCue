<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** One image of an image canvas, within one version (ADR-009). */
class CanvasImage extends Model
{
    /** Anchor path of the first image: the same key single-image canvases always used. */
    public const FIRST_PATH = '/';

    public const MAX_PER_CANVAS = 50;

    public const MAX_PER_UPLOAD = 10;

    protected $fillable = ['public_id', 'workspace_id', 'canvas_id', 'canvas_version_id', 'position', 'name', 'source_asset_id', 'anchor_path'];

    protected static function booted(): void
    {
        static::creating(function (CanvasImage $image): void {
            $image->public_id ??= (string) Str::ulid();
            $image->anchor_path ??= '/image/'.$image->public_id;
        });
    }

    public function canvas(): BelongsTo
    {
        return $this->belongsTo(Canvas::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(CanvasVersion::class, 'canvas_version_id');
    }

    public function sourceAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'source_asset_id');
    }
}
