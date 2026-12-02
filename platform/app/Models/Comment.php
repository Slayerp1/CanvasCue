<?php

namespace App\Models;

use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory;

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_TEAM = 'team';

    protected $fillable = [
        'public_id',
        'workspace_id',
        'comment_thread_id',
        'author_user_id',
        'guest_identity_id',
        'visibility',
        'body',
        'metadata',
        'edited_at',
        'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'edited_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Comment $comment): void {
            $comment->public_id ??= (string) Str::ulid();
            $comment->visibility ??= self::VISIBILITY_PUBLIC;
            $comment->metadata ??= [];
        });
    }

    /** @return BelongsTo<Workspace, Comment> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<CommentThread, Comment> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(CommentThread::class, 'comment_thread_id');
    }

    /** @return BelongsTo<User, Comment> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /** @return BelongsTo<GuestIdentity, Comment> */
    public function guestIdentity(): BelongsTo
    {
        return $this->belongsTo(GuestIdentity::class);
    }

    /** @return HasMany<CommentMention, Comment> */
    public function attachments(): HasMany
    {
        return $this->hasMany(CommentAttachment::class);
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(CommentReaction::class);
    }

    public function mentions(): HasMany
    {
        return $this->hasMany(CommentMention::class);
    }
}
