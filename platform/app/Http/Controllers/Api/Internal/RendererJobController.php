<?php

namespace App\Http\Controllers\Api\Internal;

use App\Domain\Canvases\Actions\MarkRenderJobFailed;
use App\Domain\Canvases\Actions\MarkRenderJobRunning;
use App\Domain\Canvases\Actions\MarkRenderJobSucceeded;
use App\Domain\Comments\Actions\StoreCommentScreenshot;
use App\Http\Controllers\Controller;
use App\Models\RenderJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RendererJobController extends Controller
{
    public function next(MarkRenderJobRunning $markRunning): JsonResponse
    {
        // Claim one ready job atomically: retry delays respected, website checks (user-facing) before
        // comment screenshots, then oldest first. The row lock stops two workers taking the same job.
        $job = DB::transaction(function () use ($markRunning): ?RenderJob {
            $job = RenderJob::query()
                ->readyToRun()
                ->orderByRaw('CASE WHEN type = ? THEN 0 ELSE 1 END', [RenderJob::TYPE_THUMBNAIL])
                ->orderBy('available_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            return $job ? $markRunning->handle($job) : null;
        });

        if (! $job) {
            return response()->json(null, 204);
        }

        return response()->json([
            'job_id' => $job->public_id,
            'workspace_id' => $job->workspace->public_id,
            'canvas_id' => $job->canvas->public_id,
            'type' => $job->type,
            'url' => $job->target_url,
            'payload' => $job->payload,
        ]);
    }

    public function uploadAsset(Request $request, RenderJob $job, StoreCommentScreenshot $storeScreenshot): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg', 'max:10240'], // 10MB max
        ]);

        $file = $request->file('file');

        if ($job->type === RenderJob::TYPE_COMMENT_SCREENSHOT) {
            abort_if($job->status !== RenderJob::STATUS_RUNNING, 409);
            $asset = $storeScreenshot->handle($job, $file);

            return response()->json(['asset' => ['id' => $asset->public_id, 'linked' => true]]);
        }

        $path = $file->storeAs(
            "thumbnails/{$job->workspace->public_id}",
            "{$job->canvas->public_id}.jpg",
            'public'
        );

        return response()->json([
            'asset' => [
                'disk' => 'public',
                'path' => $path,
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
                'checksum' => md5_file($file->getRealPath()),
            ],
        ]);
    }

    public function success(Request $request, RenderJob $job, MarkRenderJobSucceeded $markSucceeded): JsonResponse
    {
        $validated = $request->validate([
            'final_url' => ['required', 'string', 'url'],
            'title' => ['nullable', 'string', 'max:255'],
            'timing_ms' => ['nullable', 'integer'],
            'asset' => ['nullable', 'array'],
        ]);

        $markSucceeded->handle($job, $validated);

        return response()->json(['status' => 'ok']);
    }

    public function fail(Request $request, RenderJob $job, MarkRenderJobFailed $markFailed): JsonResponse
    {
        $validated = $request->validate([
            'error_code' => ['required', 'string', 'max:255'],
            'safe_message' => ['required', 'string', 'max:255'],
            'retryable' => ['required', 'boolean'],
        ]);

        $markFailed->handle(
            $job,
            $validated['error_code'],
            $validated['safe_message'],
            $validated['retryable']
        );

        return response()->json(['status' => 'ok']);
    }
}
