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
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        // Browser extension API: separate counters for reads, writes and canvas creation, per user.
        RateLimiter::for('extension-read', fn (Request $request) => Limit::perMinute(300)->by('ext-read:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('extension-write', fn (Request $request) => Limit::perMinute(60)->by('ext-write:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('agent-read', fn (Request $request) => Limit::perMinute(300)->by('agent-read:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('agent-write', fn (Request $request) => Limit::perMinute(60)->by('agent-write:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('link-scan', fn (Request $request) => Limit::perHour(20)->by('link-scan:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('extension-create-canvas', fn (Request $request) => Limit::perMinute(10)->by('ext-canvas:'.$request->user()?->getAuthIdentifier()));

        // Security review 2026-12-02: guessable or abusable endpoints. Guests are keyed by link token and IP.
        $guestKey = fn (Request $request): string => hash('sha256', (string) $request->route('token')).'|'.$request->ip();
        RateLimiter::for('guest-unlock', fn (Request $request) => [
            Limit::perMinute(5)->by('guest-unlock:'.$guestKey($request)),
            // Per link across all IPs, so spreading guesses over many addresses does not help.
            Limit::perHour(50)->by('guest-unlock-link:'.hash('sha256', (string) $request->route('token'))),
        ]);
        RateLimiter::for('guest-identify', fn (Request $request) => Limit::perMinute(10)->by('guest-identify:'.$guestKey($request)));
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by('register:'.$request->ip()));
        RateLimiter::for('confirm-password', fn (Request $request) => Limit::perMinute(5)->by('confirm-password:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // These send email: limits stop invitation spam and mail-bombing.
        RateLimiter::for('invitations', fn (Request $request) => [
            Limit::perMinute(20)->by('invitations:'.$request->user()?->getAuthIdentifier()),
            Limit::perDay(300)->by('invitations-day:'.$request->user()?->getAuthIdentifier()),
        ]);
        RateLimiter::for('share-links', fn (Request $request) => Limit::perMinute(30)->by('share-links:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('member-comments', fn (Request $request) => Limit::perMinute(60)->by('member-comments:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(60)->by('search:'.$request->user()?->getAuthIdentifier()));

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
