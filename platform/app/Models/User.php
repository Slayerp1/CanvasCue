<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'public_id',
        'name',
        'email',
        'password',
        'timezone',
        'locale',
        'google_sign_in_enabled',
        'avatar',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'google_sub',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'google_sign_in_enabled' => 'boolean',
            'notification_preferences' => 'array',
            'notification_digest_sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->public_id ??= (string) Str::ulid();
        });
    }

    /** @return HasMany<Workspace, User> */
    public function ownedWorkspaces(): HasMany
    {
        return $this->hasMany(Workspace::class, 'owner_user_id');
    }

    /** @return HasMany<WorkspaceMember, User> */
    public function workspaceMemberships(): HasMany
    {
        return $this->hasMany(WorkspaceMember::class);
    }

    /** @return HasMany<Project, User> */
    public function createdProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'created_by_user_id');
    }

    /** @return HasMany<Canvas, User> */
    public function createdCanvases(): HasMany
    {
        return $this->hasMany(Canvas::class, 'created_by_user_id');
    }

    /** @return HasMany<CommentThread, User> */
    public function createdCommentThreads(): HasMany
    {
        return $this->hasMany(CommentThread::class, 'created_by_user_id');
    }

    /** @return HasMany<CommentThread, User> */
    public function assignedCommentThreads(): HasMany
    {
        return $this->hasMany(CommentThread::class, 'assigned_to_user_id');
    }

    /** @return HasMany<Comment, User> */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'author_user_id');
    }

    public function belongsToWorkspace(Workspace $workspace): bool
    {
        return $this->workspaceMemberships()
            ->where('workspace_id', $workspace->id)
            ->exists();
    }

    public function workspaceRole(Workspace $workspace): ?string
    {
        return $this->workspaceMemberships()
            ->where('workspace_id', $workspace->id)
            ->value('role');
    }

    public function canManageWorkspace(Workspace $workspace): bool
    {
        return in_array($this->workspaceRole($workspace), [
            WorkspaceMember::ROLE_OWNER,
            WorkspaceMember::ROLE_ADMIN,
        ], true);
    }

    public function canCreateWorkspaceContent(Workspace $workspace): bool
    {
        return in_array($this->workspaceRole($workspace), [
            WorkspaceMember::ROLE_OWNER,
            WorkspaceMember::ROLE_ADMIN,
            WorkspaceMember::ROLE_MEMBER,
        ], true);
    }
}
