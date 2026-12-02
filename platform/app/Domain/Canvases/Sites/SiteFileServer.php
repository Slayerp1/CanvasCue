<?php

namespace App\Domain\Canvases\Sites;

use App\Domain\Canvases\Services\ReviewProxySite;
use App\Models\Canvas;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Serves an uploaded site's files on its capability proxy origin (ADR-011). Paths mirror the bundle,
 * HTML pages get the comment bridge, and pages may only be opened inside the review frame.
 */
class SiteFileServer
{
    public function __construct(
        private readonly SiteBundleImporter $importer,
        private readonly ReviewProxySite $proxySite,
    ) {}

    public function respond(Canvas $canvas, string $pathInfo, ?string $fetchDest): Response
    {
        $canvas->loadMissing('sourceAsset');
        $site = data_get($canvas->sourceAsset?->metadata, 'site');
        $root = is_array($site) ? (string) ($site['root'] ?? '') : '';
        $entry = is_array($site) ? (string) ($site['entry'] ?? 'index.html') : 'index.html';
        if ($root === '') {
            return $this->proxySite->errorPage(404, 'This canvas has no uploaded site.');
        }

        $fetchDest = $fetchDest !== null ? strtolower(trim($fetchDest)) : null;
        // Uploaded pages only render inside CanvasCue's review frame, never as a standalone page.
        if ($fetchDest === 'document') {
            return $this->proxySite->errorPage(403, 'Open this canvas in CanvasCue to view the uploaded site.');
        }

        $requested = rawurldecode(ltrim($pathInfo, '/'));
        $file = $this->resolve($root, $requested, $entry, in_array($fetchDest, ['iframe', 'frame'], true));
        if ($file === null) {
            return $this->proxySite->errorPage(404, 'This file is not part of the uploaded site.');
        }

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $contentType = SiteBundleImporter::TYPES[$extension] ?? 'application/octet-stream';
        $isHtml = in_array($extension, ['html', 'htm'], true);
        $body = (string) Storage::disk(SiteBundleImporter::DISK)->get($root.'/'.$file);
        if ($isHtml) {
            $body = $this->proxySite->injectBridge($body);
        }

        $response = response($body, 200)
            ->header('Content-Type', $contentType)
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', $isHtml ? 'no-store' : 'private, max-age=300');

        if ($isHtml) {
            // No service workers: nothing from a bundle outlives its review pass.
            $response->header('Content-Security-Policy', 'frame-ancestors '.$this->proxySite->frameAncestorList()."; worker-src 'none'");
        }

        return $response;
    }

    /** The stored file for a request path, or null. Unknown extension-less pages fall back to the entry (SPA routing). */
    private function resolve(string $root, string $requested, string $entry, bool $isFrameDocument): ?string
    {
        if ($requested === '') {
            return $this->exists($root, $entry) ? $entry : null;
        }

        $clean = $this->importer->cleanPath(rtrim($requested, '/'));
        if ($clean === null) {
            return null;
        }

        $candidates = str_ends_with($requested, '/')
            ? [$clean.'/index.html', $clean.'/index.htm']
            : [$clean, $clean.'.html', $clean.'/index.html'];

        foreach ($candidates as $candidate) {
            if (array_key_exists(strtolower(pathinfo($candidate, PATHINFO_EXTENSION)), SiteBundleImporter::TYPES) && $this->exists($root, $candidate)) {
                return $candidate;
            }
        }

        if ($isFrameDocument && pathinfo($clean, PATHINFO_EXTENSION) === '' && $this->exists($root, $entry)) {
            return $entry;
        }

        return null;
    }

    private function exists(string $root, string $file): bool
    {
        return Storage::disk(SiteBundleImporter::DISK)->fileExists($root.'/'.$file);
    }
}
