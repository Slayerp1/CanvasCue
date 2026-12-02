<?php

namespace App\Models;

use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'public_id',
        'owner_user_id',
        'name',
        'slug',
        'default_timezone',
        'settings',
        'plan_code',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Workspace $workspace): void {
            $workspace->public_id ??= (string) Str::ulid();
            $workspace->slug ??= Str::slug($workspace->name);
            $workspace->default_timezone ??= 'UTC';
            $workspace->settings ??= [];
            $workspace->plan_code ??= 'free';
        });
    }

    /** @return BelongsTo<User, Workspace> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** @return HasMany<WorkspaceMember, Workspace> */
    public function members(): HasMany
    {
        return $this->hasMany(WorkspaceMember::class);
    }

    /** @return HasMany<WorkspaceInvitation, Workspace> */
    public function invitations(): HasMany
    {
        return $this->hasMany(WorkspaceInvitation::class);
    }

    /** @return HasMany<Project, Workspace> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** @return HasMany<Canvas, Workspace> */
    public function canvases(): HasMany
    {
        return $this->hasMany(Canvas::class);
    }

    /** @return HasMany<RenderJob, Workspace> */
    public function renderJobs(): HasMany
    {
        return $this->hasMany(RenderJob::class);
    }

    /** @return HasMany<CommentThread, Workspace> */
    public function commentThreads(): HasMany
    {
        return $this->hasMany(CommentThread::class);
    }

    /** @return HasMany<Comment, Workspace> */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /** @return HasMany<CommentMention, Workspace> */
    public function commentMentions(): HasMany
    {
        return $this->hasMany(CommentMention::class);
    }

    /** @return HasMany<Activity, Workspace> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** @return HasMany<ProductAnalyticsEvent, Workspace> */
    public function productAnalyticsEvents(): HasMany
    {
        return $this->hasMany(ProductAnalyticsEvent::class);
    }

    public function hasMember(User $user): bool
    {
        return $this->members()
            ->where('user_id', $user->id)
            ->exists();
    }

    public function roleFor(User $user): ?string
    {
        return $this->members()
            ->where('user_id', $user->id)
            ->value('role');
    }

    /** Whether clients and guests may download original image/PDF canvas files (Settings → Account). */
    public function guestAssetDownloadsEnabled(): bool
    {
        return filter_var(data_get($this->settings, 'asset_downloads_enabled', true), FILTER_VALIDATE_BOOLEAN);
    }

    public function webhooks(): HasMany
    {
        return $this->hasMany(Webhook::class);
    }
}
