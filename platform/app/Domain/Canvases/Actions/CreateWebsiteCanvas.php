<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Canvases\Services\QuotaService;
use App\Domain\Canvases\Services\SafeWebsiteUrl;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateWebsiteCanvas
{
    public function __construct(
        private readonly QueueThumbnailRender $queueThumbnailRender,
        private readonly CreateCanvasVersion $createCanvasVersion,
        private readonly QuotaService $quotaService,
    ) {}

    public function handle(Project $project, User $creator, SafeWebsiteUrl $url, ?string $title = null): Canvas
    {
        return DB::transaction(function () use ($project, $creator, $url, $title): Canvas {
            $this->quotaService->reserveCanvas($project->workspace);
            $canvas = Canvas::create([
                'workspace_id' => $project->workspace_id,
                'project_id' => $project->id,
                'created_by_user_id' => $creator->id,
                'type' => Canvas::TYPE_WEBSITE,
                'title' => $title ?: $url->host,
                'source_url' => $url->original,
                'normalized_url' => $url->normalized,
                'status' => Canvas::STATUS_ACTIVE,
                'guest_access_mode' => Canvas::GUEST_ACCESS_DISABLED,
                'guest_commenting_enabled' => false,
                'settings' => [
                    'url_host' => $url->host,
                    'url_scheme' => $url->scheme,
                    'url_port' => $url->port,
                ],
            ]);

            $this->createCanvasVersion->execute($canvas);
            $this->queueThumbnailRender->handle($canvas);

            return $canvas;
        });
    }
}
