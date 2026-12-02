<?php

namespace App\Domain\Comments\Actions;

use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * Applies one action to many threads of a canvas. Each thread is authorized on its own (the same
 * "update" rule as single-thread edits); threads the user may not change, or whose status can't
 * move to the target directly, are skipped and reported rather than failing the whole batch.
 */
class BulkUpdateCommentThreads
{
    public const MAX_THREADS = 200;

    public function __construct(
        private readonly UpdateCommentThreadStatus $updateStatus,
        private readonly UpdateCommentThreadTriage $updateTriage,
        private readonly UpdateCommentThreadVisibility $updateVisibility,
        private readonly ArchiveCommentThread $archiveThread,
    ) {}

    /**
     * @param  list<string>  $threadIds  public ids
     * @param  array{status?: string|null, assignee?: User|null, visibility?: string|null}  $values
     * @return array{updated: int, skipped: int, notAllowed: int, invalidTransition: int}
     */
    public function handle(Canvas $canvas, User $actor, array $threadIds, string $action, array $values = []): array
    {
        $threads = CommentThread::query()
            ->where('canvas_id', $canvas->id)
            ->whereIn('public_id', array_slice(array_values(array_unique($threadIds)), 0, self::MAX_THREADS))
            ->with('canvas.project')
            ->get();

        $result = ['updated' => 0, 'skipped' => count(array_unique($threadIds)) - $threads->count(), 'notAllowed' => 0, 'invalidTransition' => 0];

        foreach ($threads as $thread) {
            // Status changes stay possible on an archived canvas; every other action needs a live one.
            if (! Gate::forUser($actor)->allows($action === 'status' ? 'changeStatus' : 'update', $thread)) {
                $result['notAllowed']++;
                $result['skipped']++;

                continue;
            }

            try {
                match ($action) {
                    'status' => $this->updateStatus->handle($thread, $actor, (string) $values['status']),
                    'assign' => $this->updateTriage->handle($thread, $actor, $values['assignee'] ?? null, $thread->priority ?? 'normal', $thread->labels ?? []),
                    'visibility' => $this->updateVisibility->handle($thread, $actor, (string) $values['visibility']),
                    'delete' => $this->archiveThread->handle($thread, $actor),
                };
                $result['updated']++;
            } catch (InvalidArgumentException) {
                $result['invalidTransition']++;
                $result['skipped']++;
            }
        }

        return $result;
    }
}
