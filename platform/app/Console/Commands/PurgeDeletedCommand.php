<?php

namespace App\Console\Commands;

use App\Models\Canvas;
use App\Models\Comment;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Permanently removes workspaces, projects and canvases deleted more than the retention period ago
 * (default 30 days). The database cascades to their projects, canvases, versions, threads, comments and
 * asset rows; the files they used become unreferenced and canvascue:prune-storage deletes them.
 *
 * Deleted comments keep their row (thread numbering and replies stay intact) but their text is erased
 * and their attachments are detached, so the files are pruned too. Logs counts only.
 */
class PurgeDeletedCommand extends Command
{
    protected $signature = 'canvascue:purge-deleted {--dry-run : Count what would be purged without changing anything}';

    protected $description = 'Permanently purge workspaces, projects, canvases and comment text deleted past the retention period';

    public function handle(): int
    {
        $days = max(1, (int) config('canvascue.retention.deleted_days', 30));
        $cutoff = now()->subDays($days);
        $dryRun = (bool) $this->option('dry-run');

        $workspaces = Workspace::onlyTrashed()->where('deleted_at', '<', $cutoff);
        $projects = Project::onlyTrashed()->where('deleted_at', '<', $cutoff);
        $canvases = Canvas::onlyTrashed()->where('deleted_at', '<', $cutoff);
        $comments = Comment::query()->whereNotNull('deleted_at')->where('deleted_at', '<', $cutoff)
            ->where(fn ($query) => $query->where('body', '!=', '')
                ->orWhereExists(fn ($q) => $q->from('comment_attachments')->whereColumn('comment_attachments.comment_id', 'comments.id')));

        $report = [
            'workspaces' => (clone $workspaces)->count(),
            'projects' => (clone $projects)->count(),
            'canvases' => (clone $canvases)->count(),
            'comments' => (clone $comments)->count(),
        ];

        if (! $dryRun) {
            // Largest first: purging a workspace already removes its projects and canvases.
            $workspaces->chunkById(50, fn ($rows) => $rows->each->forceDelete());
            Project::onlyTrashed()->where('deleted_at', '<', $cutoff)->chunkById(100, fn ($rows) => $rows->each->forceDelete());
            Canvas::onlyTrashed()->where('deleted_at', '<', $cutoff)->chunkById(100, fn ($rows) => $rows->each->forceDelete());
            $comments->chunkById(500, function ($rows): void {
                $ids = $rows->pluck('id');
                DB::transaction(function () use ($ids): void {
                    DB::table('comment_attachments')->whereIn('comment_id', $ids)->delete();
                    Comment::query()->whereIn('id', $ids)->update(['body' => '']);
                });
            });
            Log::info('retention.purged', ['retention_days' => $days, ...$report]);
        }

        $this->info(($dryRun ? 'Would purge' : 'Purged')." (deleted more than {$days} days ago): "
            ."{$report['workspaces']} workspace(s), {$report['projects']} project(s), {$report['canvases']} canvas(es), "
            ."{$report['comments']} deleted comment(s) erased.");

        return self::SUCCESS;
    }
}
