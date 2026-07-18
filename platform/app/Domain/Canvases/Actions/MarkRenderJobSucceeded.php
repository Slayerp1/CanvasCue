<?php

namespace App\Domain\Canvases\Actions;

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
