<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Domain\Canvases\Services\QuotaService;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Models\Canvas;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates a website canvas from the browser extension for the page the reviewer is on.
 *
 * Sites that pass CanvasCue's URL safety rules become normal website canvases. Other http(s) sites
 * (intranet, private addresses) become "extension-only" canvases: the server never fetches them,
 * so SSRF protections are unchanged, and they are reviewed only through the extension.
 */
class CreateExtensionCanvas
{
    public function __construct(
        private readonly WebsiteUrlSafety $urlSafety,
        private readonly CreateWebsiteCanvas $createWebsiteCanvas,
        private readonly CreateCanvasVersion $createCanvasVersion,
        private readonly QuotaService $quotaService,
        private readonly RecordActivity $recordActivity,
        private readonly RecordProductAnalyticsEvent $recordAnalytics,
    ) {}

    public function handle(Workspace $workspace, User $creator, string $url, ?string $title = null): Canvas
    {
        $site = $this->siteUrl($url);

        try {
            return $this->createWebsiteCanvas->handle($workspace, $creator, $this->urlSafety->validate($site), $title);
        } catch (UnsafeWebsiteUrlException) {
            // Not reachable for CanvasCue's server: create an extension-only canvas instead.
        }

        $host = (string) parse_url($site, PHP_URL_HOST);
        $canvas = DB::transaction(function () use ($workspace, $creator, $site, $title, $host): Canvas {
            $this->quotaService->reserveCanvas($workspace);
            $canvas = Canvas::create([
                'workspace_id' => $workspace->id,
                'created_by_user_id' => $creator->id,
                'type' => Canvas::TYPE_WEBSITE,
                'title' => Str::limit($title ?: $host, 160, ''),
                'source_url' => $site,
                'normalized_url' => $site,
                'status' => Canvas::STATUS_ACTIVE,
                'guest_access_mode' => Canvas::GUEST_ACCESS_DISABLED,
                'guest_commenting_enabled' => false,
                'settings' => ['extension_only' => true, 'url_host' => $host],
            ]);
            $this->createCanvasVersion->execute($canvas, $creator, recordActivity: false);
            $this->recordActivity->handle($workspace->id, $creator, $canvas, 'canvas.created', ['canvas_public_id' => $canvas->public_id]);

            return $canvas;
        });

        $this->recordAnalytics->recordBestEffort($workspace, $creator, ProductAnalyticsEventName::CanvasCreated, ['canvas_type' => Canvas::TYPE_WEBSITE]);

        return $canvas;
    }

    /**
     * The site's root URL (scheme, host, port). Paths and query strings are not stored: they can hold secrets,
     * and comments record their own page path.
     */
    private function siteUrl(string $url): string
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])
            || strlen($host) > 253 || ! preg_match('/^[a-z0-9.\-\[\]:]+$/', $host)) {
            throw ValidationException::withMessages(['url' => 'Only http and https pages can become canvases.']);
        }

        return $scheme.'://'.$host.(isset($parts['port']) ? ':'.(int) $parts['port'] : '').'/';
    }
}
