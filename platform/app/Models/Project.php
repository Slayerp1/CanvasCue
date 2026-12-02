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
        'parent_project_id',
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
            // A permanent purge removes the canvases through the database cascade; nothing to release.
            if ($project->isForceDeleting()) {
                return;
            }

            // Use the DeleteCanvas action to ensure quotas are released properly. It used to be called
            // without the actor it requires, so deleting a project with canvases failed with a 500.
            $action = app(DeleteCanvas::class);
            $actor = auth()->user();
            foreach ($project->canvases()->get() as $canvas) {
                $action->handle($canvas, $actor instanceof User ? $actor : null);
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

    /** Deepest allowed nesting: a top-level project is level 1. */
    public const MAX_DEPTH = 3;

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_project_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_project_id');
    }

    /** Nesting level of this project (1 = top level). Bounded walk, so bad data can't loop forever. */
    public function depth(): int
    {
        $depth = 1;
        $current = $this;
        while ($current->parent_project_id !== null && $depth <= self::MAX_DEPTH + 1) {
            $current = $current->parent()->withTrashed()->first();
            if ($current === null) {
                break;
            }
            $depth++;
        }

        return $depth;
    }
}
