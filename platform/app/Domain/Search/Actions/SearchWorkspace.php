<?php

namespace App\Domain\Search\Actions;

use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SearchWorkspace
{
    public function __construct(private readonly RecordProductAnalyticsEvent $recordAnalytics) {}

    /**
     * @return array{
     *   projects: array<int, array<string, string>>,
     *   canvases: array<int, array<string, string>>,
     *   comment_threads: array<int, array<string, string>>,
     *   members: array<int, array<string, string>>,
     *   meta: array{query: string, page: int, per_page: int, has_more: array<string, bool>}
     * }
     */
    public function handle(Workspace $workspace, User $viewer, string $term, int $page, int $perPage): array
    {
        $term = Str::lower(trim($term));

        if (mb_strlen($term) < 2) {
            return $this->emptyResult($term, $page, $perPage);
        }

        $pattern = '%'.$this->escapeLike($term).'%';
        $prefix = $this->escapeLike($term).'%';
        $offset = ($page - 1) * $perPage;

        [$projects, $moreProjects] = $this->page(
            Project::query()
                ->where('workspace_id', $workspace->id)
                ->where(fn (Builder $query) => $this->whereProjectVisible($query, $viewer))
                ->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                ->orderByRaw("CASE WHEN LOWER(name) = ? THEN 0 WHEN LOWER(name) LIKE ? ESCAPE '!' THEN 1 ELSE 2 END", [$term, $prefix])
                ->orderBy('name')
                ->orderBy('id'),
            $offset,
            $perPage,
        );

        [$canvases, $moreCanvases] = $this->page(
            Canvas::query()
                ->where('workspace_id', $workspace->id)
                ->where(fn (Builder $query) => $this->whereCanvasVisible($query, $viewer))
                ->where(function (Builder $query) use ($pattern): void {
                    $query->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("LOWER(normalized_url) LIKE ? ESCAPE '!'", [$pattern])
                        // "Canvases Sam made": the creator's name also matches.
                        ->orWhereHas('creator', fn (Builder $creator) => $creator->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern]));
                })
                ->orderByRaw("CASE WHEN LOWER(title) = ? THEN 0 WHEN LOWER(title) LIKE ? ESCAPE '!' THEN 1 ELSE 2 END", [$term, $prefix])
                ->orderBy('title')
                ->orderBy('id')
                ->with('creator:id,name'),
            $offset,
            $perPage,
        );

        [$threads, $moreThreads] = $this->page(
            CommentThread::query()
                ->where('workspace_id', $workspace->id)
                ->where(fn (Builder $query) => $this->whereThreadVisible($query, $viewer))
                ->whereHas('comments', fn (Builder $query) => $query
                    ->whereRaw("LOWER(body) LIKE ? ESCAPE '!'", [$pattern])
                    ->whereNull('deleted_at'))
                ->with([
                    'canvas:id,public_id,title',
                    'comments' => fn ($query) => $query
                        ->whereRaw("LOWER(body) LIKE ? ESCAPE '!'", [$pattern])
                        ->whereNull('deleted_at')
                        ->oldest('created_at')
                        ->limit(1),
                ])
                ->orderByDesc('updated_at')
                ->orderBy('id'),
            $offset,
            $perPage,
        );

        [$members, $moreMembers] = $this->page(
            WorkspaceMember::query()
                ->where('workspace_id', $workspace->id)
                ->whereHas('user', fn (Builder $query) => $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern]))
                ->with('user:id,public_id,name')
                ->join('users', 'users.id', '=', 'workspace_members.user_id')
                ->select('workspace_members.*')
                ->orderByRaw("CASE WHEN LOWER(users.name) = ? THEN 0 WHEN LOWER(users.name) LIKE ? ESCAPE '!' THEN 1 ELSE 2 END", [$term, $prefix])
                ->orderBy('users.name')
                ->orderBy('workspace_members.id'),
            $offset,
            $perPage,
        );

        $result = [
            'projects' => $projects->map(fn (Project $project): array => [
                'type' => 'project',
                'id' => $project->public_id,
                'name' => $project->name,
                'url' => route('dashboard', ['project' => $project->public_id]),
            ])->all(),
            'canvases' => $canvases->map(fn (Canvas $canvas): array => [
                'type' => 'canvas',
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'created_by' => $canvas->creator?->name,
                'url' => route('canvases.show', $canvas->public_id),
            ])->all(),
            'comment_threads' => $threads->map(fn (CommentThread $thread): array => [
                'type' => 'thread',
                'id' => $thread->public_id,
                'title' => $thread->title ?? Str::limit($thread->comments->first()?->body ?? 'Untitled', 50),
                'canvas_title' => $thread->canvas->title,
                'url' => route('canvases.review', ['canvas' => $thread->canvas->public_id, 'thread' => $thread->public_id]),
            ])->all(),
            'members' => $members->map(fn (WorkspaceMember $membership): array => [
                'type' => 'member',
                'id' => $membership->user->public_id,
                'name' => $membership->user->name,
                'url' => route('workspace.settings.edit'),
            ])->all(),
            'meta' => [
                'query' => $term,
                'page' => $page,
                'per_page' => $perPage,
                'has_more' => [
                    'projects' => $moreProjects,
                    'canvases' => $moreCanvases,
                    'comment_threads' => $moreThreads,
                    'members' => $moreMembers,
                ],
            ],
        ];

        $this->recordAnalytics->recordBestEffort(
            $workspace,
            $viewer,
            ProductAnalyticsEventName::WorkspaceSearchPerformed,
            [
                'result_count' => count($result['projects'])
                    + count($result['canvases'])
                    + count($result['comment_threads'])
                    + count($result['members']),
                'page' => $page,
                'per_page' => $perPage,
                'has_more' => in_array(true, $result['meta']['has_more'], true),
            ],
        );

        return $result;
    }

    private function whereProjectVisible(Builder $query, User $viewer): void
    {
        $query->where('visibility', '!=', Project::VISIBILITY_RESTRICTED)
            ->orWhereHas('members', fn (Builder $members) => $members->whereKey($viewer->id));
    }

    private function whereCanvasVisible(Builder $query, User $viewer): void
    {
        $query->where(fn (Builder $inner) => $inner->whereNull('project_id')
            ->orWhereHas('project', fn (Builder $project) => $this->whereProjectVisible($project, $viewer)))
            // Other people's private ("Only me") canvases never appear in search.
            ->visibleTo($viewer);
    }

    private function whereThreadVisible(Builder $query, User $viewer): void
    {
        $query->whereHas('canvas', fn (Builder $canvas) => $this->whereCanvasVisible($canvas, $viewer));
    }

    /** @return array{0: Collection<int, mixed>, 1: bool} */
    private function page(Builder $query, int $offset, int $perPage): array
    {
        $results = $query->offset($offset)->limit($perPage + 1)->get();

        return [$results->take($perPage)->values(), $results->count() > $perPage];
    }

    /**
     * @return array{
     *   projects: array{}, canvases: array{}, comment_threads: array{}, members: array{},
     *   meta: array{query: string, page: int, per_page: int, has_more: array<string, bool>}
     * }
     */
    private function emptyResult(string $term, int $page, int $perPage): array
    {
        return [
            'projects' => [],
            'canvases' => [],
            'comment_threads' => [],
            'members' => [],
            'meta' => [
                'query' => $term,
                'page' => $page,
                'per_page' => $perPage,
                'has_more' => [
                    'projects' => false,
                    'canvases' => false,
                    'comment_threads' => false,
                    'members' => false,
                ],
            ],
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
