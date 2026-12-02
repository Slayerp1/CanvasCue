<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Services\ReviewProxyOrigin;
use App\Domain\Canvases\Services\ReviewProxySite;
use App\Domain\Canvases\Sites\SiteFileServer;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Entry point for the separate-origin review proxy (ADR-007). Runs without the web
 * middleware group: no session, cookies or CSRF exist on the proxy origin. The
 * capability hostname is the only authorization.
 */
class ReviewProxySiteController extends Controller
{
    public function __invoke(Request $request, string $proxyHost, ReviewProxyOrigin $proxyOrigin, ReviewProxySite $proxySite): Response
    {
        $verified = $proxyOrigin->verify($proxyHost);

        if ($verified === null) {
            return $proxySite->errorPage(404, 'This review preview link is invalid or has expired. Reload the review page to continue.');
        }

        [$canvasPublicId, $kind] = $verified;

        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $proxySite->errorPage(405, 'Submitting forms is not supported in review previews.');
        }

        $canvas = Canvas::query()->with('project:id,visibility')->where('public_id', $canvasPublicId)->first();

        $isSite = $canvas?->type === Canvas::TYPE_SITE;
        if ($canvas === null || ! ($canvas->serverMayFetch() || $isSite) || ($kind === ReviewProxyOrigin::KIND_GUEST && ! $this->guestAccessStillOpen($canvas))) {
            return $proxySite->errorPage(404, 'This review preview is no longer available.');
        }

        // Uploaded sites (ADR-011) are served from stored files; nothing is fetched.
        if ($isSite) {
            return app(SiteFileServer::class)->respond($canvas, $request->getPathInfo(), $request->header('Sec-Fetch-Dest'));
        }

        return $proxySite->respond(
            $canvas,
            $request->getPathInfo(),
            $request->getQueryString(),
            $request->header('Accept'),
            $request->header('Sec-Fetch-Dest'),
        );
    }

    private function guestAccessStillOpen(Canvas $canvas): bool
    {
        return $canvas->guest_access_mode !== Canvas::GUEST_ACCESS_DISABLED
            || ($canvas->project?->visibility === Project::VISIBILITY_PUBLIC && ! $canvas->is_private);
    }
}
