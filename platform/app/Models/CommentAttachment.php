<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CommentAttachment extends Model
{
    /** Allowed upload types, verified from file contents. SVG/HTML are excluded (script injection). */
    public const ALLOWED_MIME_TYPES = [
        'image/png',
        'image/jpeg',
        'image/gif',
        'image/webp',
        'application/pdf',
        'text/plain',
        'text/csv',
    ];

    public const MAX_FILES = 5;

    public const MAX_KILOBYTES = 10240;

    protected $fillable = ['public_id', 'workspace_id', 'comment_id', 'asset_id'];

    protected static function booted(): void
    {
        static::creating(function (CommentAttachment $attachment): void {
            $attachment->public_id ??= (string) Str::ulid();
        });
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(Comment::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
