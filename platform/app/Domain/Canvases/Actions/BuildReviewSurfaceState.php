<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\RenderJob;

class BuildReviewSurfaceState
{
    public function handle(Canvas $canvas, ?RenderJob $latestRenderJob): array
    {
        return [
            'mode' => 'browse',
            'viewport' => 'desktop',
            'target' => [
                'strategy' => 'direct_iframe_pending',
                'status' => $latestRenderJob?->status ?? 'not_checked',
                'message' => $latestRenderJob?->safe_message,
                'finalUrl' => $latestRenderJob?->result['final_url'] ?? null,
                'iframe' => [
                    'state' => 'not_enabled',
                    'canAttempt' => false,
                    'reason' => 'fixture_coverage_required',
                    'safeMessage' => 'Direct iframe loading is disabled until deterministic fixture coverage verifies compatibility detection.',
                    'sandbox' => [
                        'allow-same-origin',
                        'allow-scripts',
                        'allow-forms',
                        'allow-popups',
                    ],
                ],
            ],
            'counts' => [
                'totalThreads' => 0,
                'active' => 0,
                'inProgress' => 0,
                'inReview' => 0,
                'resolved' => 0,
            ],
            'viewportPresets' => [
                ['id' => 'desktop', 'label' => 'Desktop', 'width' => 1440, 'height' => 900],
                ['id' => 'tablet', 'label' => 'Tablet', 'width' => 768, 'height' => 1024],
                ['id' => 'mobile', 'label' => 'Mobile', 'width' => 390, 'height' => 844],
            ],
        ];
    }
}
