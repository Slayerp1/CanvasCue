<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Domain\Canvases\Services\QuotaService;
use App\Domain\Canvases\Services\SafeWebsiteUrl;
use App\Domain\LinkScanner\QueueAutomaticLinkScan;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

class CreateWebsiteCanvas
{
    public function __construct(
        private readonly QueueThumbnailRender $queueThumbnailRender,
        private readonly CreateCanvasVersion $createCanvasVersion,
        private readonly QuotaService $quotaService,
        private readonly RecordActivity $recordActivity,
        private readonly RecordProductAnalyticsEvent $recordAnalytics,
    ) {}

    public function handle(Workspace $workspace, User $creator, SafeWebsiteUrl $url, ?string $title = null, ?Project $project = null): Canvas
    {
        $canvas = DB::transaction(function () use ($workspace, $creator, $url, $title, $project): Canvas {
            $this->quotaService->reserveCanvas($workspace);
            $canvas = Canvas::create([
                'workspace_id' => $workspace->id,
                'project_id' => $project?->id,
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

            $this->createCanvasVersion->execute($canvas, $creator, recordActivity: false);
            $this->queueThumbnailRender->handle($canvas);

            $this->recordActivity->handle(
                $workspace->id,
                $creator,
                $canvas,
                'canvas.created',
                ['canvas_public_id' => $canvas->public_id]
            );

            return $canvas;
        });

        $this->recordAnalytics->recordBestEffort(
            $workspace,
            $creator,
            ProductAnalyticsEventName::CanvasCreated,
            ['canvas_type' => Canvas::TYPE_WEBSITE],
        );

        rescue(fn () => app(QueueAutomaticLinkScan::class)->handle($canvas), report: true);

        return $canvas;
    }
}
