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

        // Return the body with the appropriate content type
        $contentType = $fetchResult->headers['Content-Type'][0] ?? 'application/octet-stream';

        // Block proxying HTML documents through this generic resource proxy to avoid phishing/XSS risks
        if (str_contains(strtolower($contentType), 'text/html')) {
            return response('HTML proxying not allowed here', 403);
        }

        $body = str_contains(strtolower($contentType), 'text/css')
            ? $stylesheetRewriter->rewrite($fetchResult->body, $fetchResult->finalUrl->normalized)
            : $fetchResult->body;

        return response($body, $fetchResult->status)
            ->header('Content-Type', $contentType)
            ->header('Cache-Control', 'public, max-age=3600')
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Cross-Origin-Resource-Policy', 'cross-origin')
            // Drop dangerous headers like Set-Cookie
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
