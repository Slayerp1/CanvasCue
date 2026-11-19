<?php

namespace App\Providers;

use App\Domain\Realtime\Contracts\TerminatesRealtimeConnections;
use App\Domain\Realtime\Services\ReverbConnectionTerminator;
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
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(TerminatesRealtimeConnections::class, ReverbConnectionTerminator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('local') && env('CANVASCUE_RUN_REALTIME_E2E') === '1') {
            Vite::useHotFile(storage_path('framework/realtime-e2e.hot'));
        }

        Gate::policy(Canvas::class, CanvasPolicy::class);
        Gate::policy(Comment::class, CommentPolicy::class);
        Gate::policy(CommentThread::class, CommentThreadPolicy::class);
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(Workspace::class, WorkspacePolicy::class);
    }
}
