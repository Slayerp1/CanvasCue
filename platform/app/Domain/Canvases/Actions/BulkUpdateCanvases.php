<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Gate;

/**
 * Applies one dashboard action to several canvases of a workspace. Every canvas is authorized on its
 * own with the same rule as the single-canvas action; canvases the user may not change are skipped and
 * counted rather than failing the whole batch. Ids from other workspaces are never loaded.
 */
class BulkUpdateCanvases
{
    public const MAX_CANVASES = 100;

    public const ACTIONS = ['move', 'archive', 'restore', 'delete'];

    public function __construct(
        private readonly MoveCanvas $moveCanvas,
        private readonly ArchiveCanvas $archiveCanvas,
        private readonly RestoreCanvas $restoreCanvas,
        private readonly DeleteCanvas $deleteCanvas,
    ) {}

    /**
     * @param  list<string>  $canvasIds  public ids
     * @return array{updated: int, skipped: int, notAllowed: int}
     */
    public function handle(Workspace $workspace, User $actor, array $canvasIds, string $action, ?Project $targetProject = null): array
    {
        $ids = array_slice(array_values(array_unique($canvasIds)), 0, self::MAX_CANVASES);
        $canvases = Canvas::query()
            ->where('workspace_id', $workspace->id)
            ->whereIn('public_id', $ids)
            ->with(['project', 'workspace'])
            ->get();

        $result = ['updated' => 0, 'skipped' => count($ids) - $canvases->count(), 'notAllowed' => 0];
        $ability = match ($action) {
            'move' => 'update',
            'archive' => 'archive',
            'restore' => 'restore',
            'delete' => 'delete',
        };

        foreach ($canvases as $canvas) {
            if (! Gate::forUser($actor)->allows($ability, $canvas)) {
                $result['notAllowed']++;
                $result['skipped']++;

                continue;
            }

            match ($action) {
                'move' => $this->moveCanvas->handle($canvas, $targetProject, $actor),
                'archive' => $this->archiveCanvas->handle($canvas, $actor),
                'restore' => $this->restoreCanvas->handle($canvas, $actor),
                'delete' => $this->deleteCanvas->handle($canvas, $actor),
            };
            $result['updated']++;
        }

        return $result;
    }
}
