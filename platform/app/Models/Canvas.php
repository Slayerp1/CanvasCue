<?php

namespace App\Models;

use Database\Factories\CanvasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Canvas extends Model
{
    /** @use HasFactory<CanvasFactory> */
    use HasFactory, SoftDeletes;

    public const TYPE_WEBSITE = 'website';

    public const TYPE_IMAGE = 'image';

    public const TYPE_PDF = 'pdf';

    /** An uploaded static site (.zip/.html), served only from the proxy origin (ADR-011). */
    public const TYPE_SITE = 'site';

    /** A saved email (.eml), rendered sanitized (ADR-010). */
    public const TYPE_EMAIL = 'email';

    /** Uploaded-file canvas types, keyed by the sniffed MIME type of the upload. */
    public const ASSET_MIME_TYPES = [
        'image/png' => self::TYPE_IMAGE,
        'image/jpeg' => self::TYPE_IMAGE,
        'image/gif' => self::TYPE_IMAGE,
        'image/webp' => self::TYPE_IMAGE,
        'application/pdf' => self::TYPE_PDF,
        'message/rfc822' => self::TYPE_EMAIL,
    ];

    public const ASSET_MAX_KILOBYTES = 25600;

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
        'source_asset_id',
        'guest_access_mode',
        'guest_commenting_enabled',
        'is_private',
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
            'is_private' => 'boolean',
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

    /** The most recent website thumbnail job, to tell "preview coming" from "preview failed". */
    public function latestThumbnailJob(): HasOne
    {
        // The type filter sits inside the "latest" subquery, so comment-screenshot jobs never hide it.
        return $this->hasOne(RenderJob::class)->ofMany(['id' => 'max'], fn ($query) => $query->where('render_jobs.type', RenderJob::TYPE_THUMBNAIL));
    }

    /** True when a website has no preview and its last capture attempt failed. */
    public function previewFailed(): bool
    {
        return $this->thumbnail_asset_id === null
            && $this->type === self::TYPE_WEBSITE
            && $this->latestThumbnailJob?->status === RenderJob::STATUS_FAILED;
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
    /** Every image of an image canvas, across versions (ADR-009); also scopes `{image}` route bindings. */
    public function images(): HasMany
    {
        return $this->hasMany(CanvasImage::class);
    }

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

    /** The uploaded image or PDF reviewed by an image/PDF canvas (private disk). */
    public function sourceAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'source_asset_id');
    }

    /**
     * Website canvases created from the browser extension for sites CanvasCue must never fetch
     * (intranet/private hosts). They are reviewed only in the reviewer's own browser.
     */
    public function isExtensionOnly(): bool
    {
        return $this->type === self::TYPE_WEBSITE && data_get($this->settings, 'extension_only') === true;
    }

    /** Whether CanvasCue's server may load this canvas's website (preview, proxy, screenshots). */
    public function serverMayFetch(): bool
    {
        return $this->type === self::TYPE_WEBSITE && ! $this->isExtensionOnly();
    }

    public function isAssetCanvas(): bool
    {
        return in_array($this->type, [self::TYPE_IMAGE, self::TYPE_PDF, self::TYPE_EMAIL], true);
    }

    /** Dashboard thumbnail URL: public renderer thumbnails directly, private assets via the authorized route. */
    public function thumbnailUrl(): ?string
    {
        $asset = $this->thumbnailAsset;
        if ($asset === null) {
            return null;
        }

        $url = $asset->disk === 'public'
            ? "/storage/{$asset->path}"
            : route('canvases.thumbnail', $this->public_id, false);

        return $url.'?v='.$asset->updated_at?->timestamp;
    }

    /**
     * Whether this user may see a private ("Only me") canvas: its owner, or a workspace owner/admin.
     * Non-private canvases are governed by the normal project/workspace rules.
     */
    public function privateVisibleTo(User $user): bool
    {
        return ! $this->is_private
            || $this->created_by_user_id === $user->id
            || ($this->workspace !== null && $user->canManageWorkspace($this->workspace));
    }

    /** Hide other people's private canvases from listings (owners and workspace owners/admins still see them). */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user === null) {
            return $query->where($query->qualifyColumn('is_private'), false);
        }

        return $query->where(fn (Builder $inner) => $inner
            ->where($inner->qualifyColumn('is_private'), false)
            ->orWhere($inner->qualifyColumn('created_by_user_id'), $user->id)
            ->orWhereExists(fn ($members) => $members
                ->selectRaw('1')
                ->from('workspace_members')
                ->whereColumn('workspace_members.workspace_id', $inner->qualifyColumn('workspace_id'))
                ->where('workspace_members.user_id', $user->id)
                ->whereIn('workspace_members.role', [WorkspaceMember::ROLE_OWNER, WorkspaceMember::ROLE_ADMIN])));
    }
}
