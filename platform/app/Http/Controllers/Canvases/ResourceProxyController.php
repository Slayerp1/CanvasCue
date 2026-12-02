<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Services\ProxyStylesheetRewriter;
use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ResourceProxyController extends Controller
{
    public function show(Request $request, TargetHttpClient $targetHttpClient, ProxyStylesheetRewriter $stylesheetRewriter)
    {
        $url = $request->query('url');

        if (! is_string($url) || trim($url) === '') {
            return response('Missing URL', 400);
        }

        try {
            $fetchResult = $targetHttpClient->fetch($url);
        } catch (UnsafeWebsiteUrlException $exception) {
            Log::warning('ResourceProxy blocked unsafe URL', [
                'reason' => $exception->reason,
                'host' => parse_url($url, PHP_URL_HOST),
            ]);

            return response('Unsafe URL', 403);
        } catch (\Exception $exception) {
            return response('Proxy fetch failed', 502);
        }

        // Header names are case-insensitive; upstream servers send any casing.
        $contentType = 'application/octet-stream';
        foreach ($fetchResult->headers as $name => $values) {
            if (strtolower((string) $name) === 'content-type') {
                $contentType = (string) (is_array($values) ? ($values[0] ?? $contentType) : $values);
            }
        }
        $mediaType = strtolower(trim(explode(';', $contentType)[0]));

        // Block proxying HTML documents through this generic resource proxy to avoid phishing/XSS risks
        if (str_contains($mediaType, 'html')) {
            return response('HTML proxying not allowed here', 403);
        }

        $body = $mediaType === 'text/css'
            ? $stylesheetRewriter->rewrite($fetchResult->body, $fetchResult->finalUrl->normalized)
            : $fetchResult->body;

        $response = response($body, $fetchResult->status)
            ->header('Content-Type', $contentType)
            ->header('Cache-Control', 'public, max-age=3600')
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Cross-Origin-Resource-Policy', 'cross-origin')
            ->header('X-Content-Type-Options', 'nosniff')
            // This route serves third-party files from the app's own origin. Opened on its own (not as an
            // image, stylesheet, font or script inside a page), a file must not run script here: an SVG or
            // XML file with <script> would otherwise run with the viewer's CanvasCue session.
            ->header('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox");

        // Types that can carry script as documents are also sent as downloads, never shown inline.
        if (preg_match('#(svg|xml|xhtml|javascript)#', $mediaType) === 1 && $mediaType !== 'application/javascript' && $mediaType !== 'text/javascript') {
            $response->header('Content-Disposition', 'attachment');
        }

        return $response;
    }
}
