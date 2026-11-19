<?php

namespace App\Models;

use Database\Factories\CanvasFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Canvas extends Model
{
    /** @use HasFactory<CanvasFactory> */
    use HasFactory, SoftDeletes;

    public const TYPE_WEBSITE = 'website';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVIEW_FINISHED = 'review_finished';

    public const STATUS_ARCHIVED = 'archived';

    public const GUEST_ACCESS_DISABLED = 'disabled';

    public const GUEST_ACCESS_LINK = 'link';

    public const GUEST_ACCESS_INVITED = 'invited';

    protected $fillable = [
        'public_id',
        'workspace_id',
        'project_id',
        'type',
        'title',
        'source_url',
        'normalized_url',
        'status',
        'created_by_user_id',
        'thumbnail_asset_id',
        'guest_access_mode',
        'guest_commenting_enabled',
        'password_hash',
        'feedback_deadline_at',
        'review_finished_at',
        'archived_at',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'guest_commenting_enabled' => 'boolean',
            'feedback_deadline_at' => 'datetime',
            'review_finished_at' => 'datetime',
            'archived_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Canvas $canvas): void {
            $canvas->public_id ??= (string) Str::ulid();
            $canvas->type ??= self::TYPE_WEBSITE;
            $canvas->status ??= self::STATUS_DRAFT;
            $canvas->guest_access_mode ??= self::GUEST_ACCESS_DISABLED;
            $canvas->guest_commenting_enabled ??= false;
            $canvas->settings ??= [];
        });
    }

    /** @return BelongsTo<Workspace, Canvas> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<Project, Canvas> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, Canvas> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<RenderJob, Canvas> */
    /** Website check / thumbnail jobs. Comment screenshot jobs are internal and excluded. */
    public function renderJobs(): HasMany
    {
        return $this->hasMany(RenderJob::class)->where('type', RenderJob::TYPE_THUMBNAIL);
    }

    /** @return HasMany<CanvasVersion, Canvas> */
    public function versions(): HasMany
    {
        return $this->hasMany(CanvasVersion::class);
    }

    /** @return HasMany<CommentThread, Canvas> */
    public function commentThreads(): HasMany
    {
        return $this->hasMany(CommentThread::class);
    }

    /** @return HasMany<GuestIdentity, Canvas> */
    public function guestIdentities(): HasMany
    {
        return $this->hasMany(GuestIdentity::class);
    }

    /** @return BelongsTo<Asset, Canvas> */
    public function thumbnailAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'thumbnail_asset_id');
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(CanvasUserNotification::class);
    }

    /** @return HasMany<CanvasReminder, Canvas> */
    public function reminders(): HasMany
    {
        return $this->hasMany(CanvasReminder::class);
    }

    /** @return HasMany<CanvasInvitation, Canvas> */
    public function invitations(): HasMany
    {
        return $this->hasMany(CanvasInvitation::class);
    }

    /** @return HasMany<CanvasReviewDecision, Canvas> */
    public function reviewDecisions(): HasMany
    {
        return $this->hasMany(CanvasReviewDecision::class);
    }
}
