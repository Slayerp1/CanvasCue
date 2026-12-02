<?php

namespace App\Models;

use Database\Factories\CommentThreadFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class CommentThread extends Model
{
    /** @use HasFactory<CommentThreadFactory> */
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_ARCHIVED = 'archived';

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_TEAM = 'team';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_IN_REVIEW,
        self::STATUS_RESOLVED,
    ];

    protected $fillable = [
        'screenshot_asset_id',
        'public_id',
        'workspace_id',
        'project_id',
        'canvas_id',
        'canvas_version_id',
        'created_by_user_id',
        'guest_identity_id',
        'assigned_to_user_id',
        'visibility',
        'status',
        'priority',
        'labels',
        'title',
        'labels',
        'anchor',
        'resolved_at',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'anchor' => 'array',
            'labels' => 'array',
            'resolved_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /** Name of the global scope that hides archived ("deleted") threads everywhere. */
    public const SCOPE_ACTIVE = 'active';

    protected static function booted(): void
    {
        // Archived threads ("Delete" in bulk actions) are hidden from every query, route binding included.
        // Their rows stay for audit history; use withoutGlobalScope(SCOPE_ACTIVE) to reach them.
        static::addGlobalScope(self::SCOPE_ACTIVE, fn ($query) => $query->whereNull($query->qualifyColumn('archived_at')));

        static::creating(function (CommentThread $commentThread): void {
            $commentThread->public_id ??= (string) Str::ulid();
            $commentThread->status ??= self::STATUS_OPEN;
            $commentThread->visibility ??= self::VISIBILITY_PUBLIC;
            $commentThread->anchor ??= [];
        });
    }

    /** @return BelongsTo<Workspace, CommentThread> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<Project, CommentThread> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Canvas, CommentThread> */
    public function canvas(): BelongsTo
    {
        return $this->belongsTo(Canvas::class);
    }

    /** @return BelongsTo<CanvasVersion, CommentThread> */
    public function canvasVersion(): BelongsTo
    {
        return $this->belongsTo(CanvasVersion::class);
    }

    /** @return BelongsTo<User, CommentThread> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<GuestIdentity, CommentThread> */
    public function guestIdentity(): BelongsTo
    {
        return $this->belongsTo(GuestIdentity::class);
    }

    /** @return BelongsTo<User, CommentThread> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    /** @return HasMany<Comment, CommentThread> */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /** @return HasOne<Comment, CommentThread> */
    public function firstComment(): HasOne
    {
        return $this->hasOne(Comment::class)->oldestOfMany();
    }

    /** "Comment left on" screenshot captured by the renderer (private disk). */
    public function screenshotAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'screenshot_asset_id');
    }
}
