<?php

namespace App\Domain\LinkScanner;

use App\Jobs\ScanCanvasLinks;
use App\Models\Canvas;
use App\Models\LinkScan;
use Illuminate\Support\Facades\Cache;

/**
 * Starts a background broken-link scan without anyone asking: when a website canvas is created and
 * when a page gets its first comment. Throttled per canvas; never for canvases the server must not load.
 * Automatic scans have no requesting user (requested_by_user_id is null).
 */
class QueueAutomaticLinkScan
{
    public function handle(Canvas $canvas): ?LinkScan
    {
        if (! config('canvascue.link_scanner.auto') || ! $canvas->serverMayFetch() || $canvas->archived_at !== null) {
            return null;
        }

        $cooldown = max(1, (int) config('canvascue.link_scanner.auto_cooldown_minutes', 30));
        if (! Cache::add('auto-link-scan:'.$canvas->id, true, now()->addMinutes($cooldown))) {
            return null;
        }

        $running = LinkScan::query()->where('canvas_id', $canvas->id)->whereIn('status', ['queued', 'running'])
            ->where('created_at', '>', now()->subMinutes(20))->exists();
        if ($running) {
            return null;
        }

        $scan = LinkScan::query()->create([
            'workspace_id' => $canvas->workspace_id,
            'canvas_id' => $canvas->id,
            'requested_by_user_id' => null,
            'status' => 'queued',
        ]);
        LinkScan::query()->where('canvas_id', $canvas->id)->where('id', '<', $scan->id)
            ->whereNotIn('id', LinkScan::query()->where('canvas_id', $canvas->id)->where('id', '<', $scan->id)->latest('id')->limit(4)->pluck('id'))
            ->delete();
        // Give a new canvas a moment (thumbnail, first page load) before scanning.
        ScanCanvasLinks::dispatch($scan->id)->delay(now()->addMinute())->afterCommit();

        return $scan;
    }
}
