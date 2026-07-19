<?php

namespace App\Providers;

use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\Workspace;
use App\Policies\CanvasPolicy;
use App\Policies\CommentPolicy;
use App\Policies\CommentThreadPolicy;
use App\Policies\ProjectPolicy;
use App\Policies\WorkspacePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Canvas::class, CanvasPolicy::class);
        Gate::policy(Comment::class, CommentPolicy::class);
        Gate::policy(CommentThread::class, CommentThreadPolicy::class);
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(Workspace::class, WorkspacePolicy::class);
    }
}
