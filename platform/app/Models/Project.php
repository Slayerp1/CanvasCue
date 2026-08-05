<?php

namespace App\Models;

use App\Domain\Canvases\Actions\DeleteCanvas;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, SoftDeletes;

    public const VISIBILITY_WORKSPACE = 'workspace';

    public const VISIBILITY_RESTRICTED = 'restricted';

    public const VISIBILITY_PUBLIC = 'public';

    protected $fillable = [
        'public_id',
        'workspace_id',
        'created_by_user_id',
        'name',
        'description',
        'color',
        'visibility',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Project $project): void {
            $project->public_id ??= (string) Str::ulid();
            $project->visibility ??= self::VISIBILITY_WORKSPACE;
        });

        static::deleted(function (Project $project): void {
            // Use the DeleteCanvas action to ensure quotas are released properly
            $action = app(DeleteCanvas::class);
            foreach ($project->canvases()->get() as $canvas) {
                $action->handle($canvas);
            }
        });

        static::restored(function (Project $project): void {
            // Currently no restore action for canvases, simple restore
            // The quota is not reclaimed here automatically, but it will be incremented
            // if we had a RestoreCanvas action. For now, simple restore without quota increment.
            // In a real app we should implement RestoreCanvas to manage quota.
            $project->canvases()->onlyTrashed()->restore();
        });
    }

    /** @return BelongsTo<Workspace, Project> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<User, Project> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsToMany<User, Project> */
    public function members()
    {
        return $this->belongsToMany(User::class, 'project_members', 'project_id', 'user_id')
            ->withTimestamps();
    }

    /** @return HasMany<Canvas, Project> */
    public function canvases(): HasMany
    {
        return $this->hasMany(Canvas::class);
    }

    /** @return HasMany<CommentThread, Project> */
    public function commentThreads(): HasMany
    {
        return $this->hasMany(CommentThread::class);
    }
}
