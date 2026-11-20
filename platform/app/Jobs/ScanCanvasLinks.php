<?php

namespace App\Jobs;

use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\LinkScanner\ExtractPageLinks;
use App\Domain\Notifications\Enums\EmailDeliveryMode;
use App\Domain\Notifications\Services\ResolveEmailDeliveryPreference;
use App\Mail\LinkIssuesFoundMail;
use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\LinkIssue;
use App\Models\LinkScan;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Broken-link scan of a website canvas: the canvas's page plus every page that has comments.
 * Every request goes through TargetHttpClient (SSRF-validated, IP-pinned, redirects re-validated);
 * links to private or unsafe hosts are skipped, never requested.
 */
class ScanCanvasLinks implements ShouldQueue
{
    use Queueable;

    public const MAX_PAGES = 10;

    public const MAX_LINKS = 150;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $linkScanId) {}

    public function handle(TargetHttpClient $client, ExtractPageLinks $extract): void
    {
        $scan = LinkScan::query()->with('canvas')->find($this->linkScanId);
        $canvas = $scan?->canvas;
        if ($scan === null || $scan->status !== 'queued') {
            return;
        }
        if ($canvas === null || ! $canvas->serverMayFetch()) {
            $scan->update(['status' => 'failed', 'error' => 'not_scannable', 'finished_at' => now()]);

            return;
        }

        $scan->update(['status' => 'running', 'started_at' => now()]);
        $origin = $this->origin((string) $canvas->normalized_url);

        // Issues from the previous finished scan: handled ones (fixed or ignored) stay handled.
        $previousScanId = LinkScan::query()->where('canvas_id', $canvas->id)->where('status', 'done')->where('id', '<', $scan->id)->latest('id')->value('id');
        $previous = $previousScanId
            ? LinkIssue::query()->where('link_scan_id', $previousScanId)->get(['page_path', 'url', 'fixed_at', 'comment_thread_id'])
                ->keyBy(fn (LinkIssue $issue): string => $issue->page_path.'|'.$issue->url)
            : collect();

        try {
            $pages = $this->pages($canvas->id, (string) $canvas->normalized_url, $origin);
            $checked = [];
            $pagesScanned = 0;

            foreach ($pages as $pageUrl) {
                try {
                    $page = $client->fetch($pageUrl, ['Accept' => 'text/html,application/xhtml+xml']);
                } catch (Throwable) {
                    continue; // unsafe or unreachable page: nothing to scan
                }
                if ($page->status >= 400) {
                    continue;
                }
                $pagesScanned++;
                $path = $this->pathOf($page->finalUrl->normalized);

                foreach ($extract->handle($page->body, $page->finalUrl->normalized) as $link) {
                    if (! array_key_exists($link['url'], $checked)) {
                        if (count($checked) >= self::MAX_LINKS) {
                            break 2;
                        }
                        $checked[$link['url']] = $this->check($client, $link['url']);
                    }
                    $result = $checked[$link['url']];
                    if ($result === null) {
                        continue;
                    }
                    $earlier = $previous->get($path.'|'.$link['url']);
                    LinkIssue::query()->firstOrCreate(
                        ['link_scan_id' => $scan->id, 'page_path' => $path, 'url' => $link['url']],
                        [
                            'canvas_id' => $canvas->id, 'text' => $link['text'], 'selector' => $link['selector'], 'status_code' => $result['status'], 'error' => $result['error'],
                            'fixed_at' => $earlier?->fixed_at, 'comment_thread_id' => $earlier?->comment_thread_id,
                        ],
                    );
                }
            }

            $scan->update(['status' => 'done', 'pages_scanned' => $pagesScanned, 'links_checked' => count($checked), 'finished_at' => now()]);

            // Automatic scans tell the owner about links that are newly broken.
            if ($scan->requested_by_user_id === null) {
                $new = LinkIssue::query()->where('link_scan_id', $scan->id)->whereNull('fixed_at')->get(['page_path', 'url'])
                    ->reject(fn (LinkIssue $issue): bool => $previous->has($issue->page_path.'|'.$issue->url))
                    ->count();
                if ($new > 0) {
                    rescue(fn () => $this->notifyOwner($canvas, $new), report: true);
                }
            }
        } catch (Throwable $exception) {
            Log::warning('Link scan failed', ['link_scan_id' => $scan->id, 'exception' => $exception::class]);
            $scan->update(['status' => 'failed', 'error' => 'scan_failed', 'finished_at' => now()]);
        }
    }

    private function notifyOwner(Canvas $canvas, int $newIssues): void
    {
        $owner = $canvas->creator;
        if ($owner === null || ! $owner->can('view', $canvas)
            || app(ResolveEmailDeliveryPreference::class)->mode($owner) === EmailDeliveryMode::Muted) {
            return;
        }

        Mail::to($owner->email)->send(new LinkIssuesFoundMail($canvas, $newIssues));
    }

    public function failed(?Throwable $exception): void
    {
        LinkScan::query()->whereKey($this->linkScanId)->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'failed', 'error' => 'scan_failed', 'finished_at' => now()]);
    }

    /**
     * Broken: 404/410, server errors, or unreachable. 401/403/429 usually mean "blocks bots", so they
     * are not reported. Null = fine, or skipped because the target is not a safe public address.
     *
     * @return array{status: int|null, error: string|null}|null
     */
    private function check(TargetHttpClient $client, string $url): ?array
    {
        try {
            $status = $client->linkStatus($url);
        } catch (UnsafeWebsiteUrlException $exception) {
            return $exception->reason === 'too_many_redirects' ? ['status' => null, 'error' => 'Too many redirects'] : null;
        } catch (Throwable) {
            return ['status' => null, 'error' => 'Could not connect'];
        }

        return in_array($status, [404, 410], true) || $status >= 500 ? ['status' => $status, 'error' => null] : null;
    }

    /** @return list<string> */
    private function pages(int $canvasId, string $rootUrl, ?string $origin): array
    {
        $pages = [$rootUrl];
        if ($origin === null) {
            return $pages;
        }
        $paths = CommentThread::query()->where('canvas_id', $canvasId)->latest('id')->limit(200)->pluck('anchor')
            ->map(fn ($anchor) => data_get($anchor, 'route.path'))
            ->filter(fn ($path) => is_string($path) && str_starts_with($path, '/'))
            ->unique();
        foreach ($paths as $path) {
            $url = $origin.$path;
            if (! in_array($url, $pages, true)) {
                $pages[] = $url;
            }
            if (count($pages) >= self::MAX_PAGES) {
                break;
            }
        }

        return $pages;
    }

    private function origin(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    private function pathOf(string $url): string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/');
        $query = parse_url($url, PHP_URL_QUERY);

        return mb_substr($path.(is_string($query) && $query !== '' ? '?'.$query : ''), 0, 2048);
    }
}
