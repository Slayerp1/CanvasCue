<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Domain\Canvases\Email\EmailRenderer;
use App\Domain\Canvases\Services\QuotaService;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates an image or PDF canvas from an upload. The file lives on the private disk and is only
 * served through authorized routes.
 */
class CreateAssetCanvas
{
    public function __construct(
        private readonly StoreCanvasSourceFile $storeSourceFile,
        private readonly CreateCanvasVersion $createCanvasVersion,
        private readonly QuotaService $quotaService,
        private readonly RecordActivity $recordActivity,
        private readonly RecordProductAnalyticsEvent $recordAnalytics,
        private readonly ManageCanvasImages $images,
        private readonly EmailRenderer $emailRenderer,
    ) {}

    /**
     * @param  list<UploadedFile>  $moreImages  further images for a multi-image canvas (ADR-009)
     */
    public function handle(Workspace $workspace, User $creator, UploadedFile $file, ?string $title = null, ?Project $project = null, array $moreImages = []): Canvas
    {
        ['asset' => $asset, 'type' => $type] = $this->storeSourceFile->handle($workspace->id, $creator, $file);
        // Emails are named after their subject.
        $subject = $type === Canvas::TYPE_EMAIL ? $this->emailRenderer->render($asset)['subject'] : '';
        $canvasTitle = $title ?: ($subject !== '' ? $subject : (pathinfo((string) $asset->original_name, PATHINFO_FILENAME) ?: Str::upper($type)));

        try {
            $canvas = DB::transaction(function () use ($workspace, $creator, $project, $type, $asset, $canvasTitle): Canvas {
                $this->quotaService->reserveCanvas($workspace);

                $canvas = Canvas::create([
                    'workspace_id' => $workspace->id,
                    'project_id' => $project?->id,
                    'created_by_user_id' => $creator->id,
                    'type' => $type,
                    'title' => Str::limit($canvasTitle, 160, ''),
                    // Asset canvases have no website; URL columns stay empty.
                    'source_url' => '',
                    'normalized_url' => '',
                    'source_asset_id' => $asset->id,
                    // Images double as their own dashboard thumbnail.
                    'thumbnail_asset_id' => $type === Canvas::TYPE_IMAGE ? $asset->id : null,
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
            $this->storeSourceFile->discard($asset);

            throw $exception;
        }

        if ($moreImages !== [] && $type === Canvas::TYPE_IMAGE) {
            $this->images->add($canvas, $creator, $moreImages);
        }

        $this->recordAnalytics->recordBestEffort($workspace, $creator, ProductAnalyticsEventName::CanvasCreated, ['canvas_type' => $type]);

        return $canvas;
    }
}
