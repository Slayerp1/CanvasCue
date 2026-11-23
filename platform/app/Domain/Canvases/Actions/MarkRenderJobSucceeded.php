<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Asset;
use App\Models\RenderJob;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class MarkRenderJobSucceeded
{
    public function handle(RenderJob $renderJob, array $result): RenderJob
    {
        if ($renderJob->status !== RenderJob::STATUS_RUNNING) {
            throw InvalidRenderJobTransition::for($renderJob, RenderJob::STATUS_SUCCEEDED);
        }

        $renderJob->forceFill([
            'status' => RenderJob::STATUS_SUCCEEDED,
            'result' => $this->sanitizeResult($result),
            'error_code' => null,
            'safe_message' => null,
            'retryable' => false,
            'finished_at' => now(),
        ])->save();

        // Comment screenshots are stored and linked server-side at upload; nothing else to apply.
        if ($renderJob->type !== RenderJob::TYPE_THUMBNAIL) {
            return $renderJob;
        }

        if ($assetData = Arr::get($result, 'asset')) {
            $asset = Asset::create([
                'workspace_id' => $renderJob->workspace_id,
                'uploaded_by_user_id' => null, // renderer system user
                'disk' => Arr::get($assetData, 'disk'),
                'path' => Arr::get($assetData, 'path'),
                'original_name' => 'thumbnail.jpg',
                'mime_type' => Arr::get($assetData, 'mime_type'),
                'size_bytes' => Arr::get($assetData, 'size_bytes'),
                'checksum' => Arr::get($assetData, 'checksum'),
            ]);

            $renderJob->canvas->update([
                'thumbnail_asset_id' => $asset->id,
            ]);
        }

        if ($title = Arr::get($result, 'title')) {
            // Replace only a title nobody chose: empty, the URL, or the domain new canvases start with.
            $canvas = $renderJob->canvas;
            $defaults = [$canvas->source_url, parse_url((string) $canvas->source_url, PHP_URL_HOST)];
            if (empty($canvas->title) || in_array($canvas->title, $defaults, true)) {
                $renderJob->canvas->update(['title' => $this->limitedString($title, 255)]);
            }
        }

        return $renderJob;
    }

    private function sanitizeResult(array $result): array
    {
        return array_filter([
            'final_url' => $this->limitedString(Arr::get($result, 'final_url'), 2048),
            'title' => $this->limitedString(Arr::get($result, 'title'), 255),
            'asset' => $this->sanitizeAsset(Arr::get($result, 'asset')),
            'timing_ms' => $this->positiveIntegerOrNull(Arr::get($result, 'timing_ms')),
        ], fn (mixed $value): bool => $value !== null);
    }

    private function sanitizeAsset(mixed $asset): ?array
    {
        if (! is_array($asset)) {
            return null;
        }

        return array_filter([
            'disk' => $this->limitedString(Arr::get($asset, 'disk'), 64),
            'path' => $this->limitedString(Arr::get($asset, 'path'), 2048),
            'mime_type' => $this->limitedString(Arr::get($asset, 'mime_type'), 128),
            'size_bytes' => $this->positiveIntegerOrNull(Arr::get($asset, 'size_bytes')),
            'checksum' => $this->limitedString(Arr::get($asset, 'checksum'), 255),
        ], fn (mixed $value): bool => $value !== null);
    }

    private function limitedString(mixed $value, int $limit): ?string
    {
        if ($value === null) {
            return null;
        }

        return Str::limit(trim((string) $value), $limit, '');
    }

    private function positiveIntegerOrNull(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        return max(0, (int) $value);
    }
}
