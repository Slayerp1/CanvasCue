<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Domain\Canvases\Services\QuotaService;
use App\Domain\Canvases\Sites\StoreSiteBundle;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates an uploaded-site canvas from a .zip or .html (ADR-011). It is only ever served from the proxy origin. */
class CreateSiteCanvas
{
    public function __construct(
        private readonly StoreSiteBundle $storeBundle,
        private readonly CreateCanvasVersion $createCanvasVersion,
        private readonly QuotaService $quotaService,
        private readonly RecordActivity $recordActivity,
        private readonly RecordProductAnalyticsEvent $recordAnalytics,
    ) {}

    public function handle(Workspace $workspace, User $creator, UploadedFile $file, ?string $title = null, ?Project $project = null): Canvas
    {
        $asset = $this->storeBundle->handle($workspace->id, $creator, $file);
        $canvasTitle = $title ?: (pathinfo((string) $asset->original_name, PATHINFO_FILENAME) ?: 'Uploaded site');

        try {
            $canvas = DB::transaction(function () use ($workspace, $creator, $project, $asset, $canvasTitle): Canvas {
                $this->quotaService->reserveCanvas($workspace);

                $canvas = Canvas::create([
                    'workspace_id' => $workspace->id,
                    'project_id' => $project?->id,
                    'created_by_user_id' => $creator->id,
                    'type' => Canvas::TYPE_SITE,
                    'title' => Str::limit($canvasTitle, 160, ''),
                    'source_url' => '',
                    'normalized_url' => '',
                    'source_asset_id' => $asset->id,
                    'status' => Canvas::STATUS_ACTIVE,
                    'guest_access_mode' => Canvas::GUEST_ACCESS_DISABLED,
                    'guest_commenting_enabled' => false,
                    'settings' => [],
                ]);

                $this->createCanvasVersion->execute($canvas, $creator, recordActivity: false);
                $this->recordActivity->handle($workspace->id, $creator, $canvas, 'canvas.created', ['canvas_public_id' => $canvas->public_id]);

                return $canvas;
            });
        } catch (\Throwable $exception) {
            $this->storeBundle->discard($asset);

            throw $exception;
        }

        $this->recordAnalytics->recordBestEffort($workspace, $creator, ProductAnalyticsEventName::CanvasCreated, ['canvas_type' => Canvas::TYPE_SITE]);

        return $canvas;
    }
}
