<?php

namespace App\Domain\Canvases\Services;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\URL;

class ProxyResourceUrl
{
    public function resolve(string $url, string $baseUrl): string
    {
        return (string) UriResolver::resolve(new Uri($baseUrl), new Uri($url));
    }

    public function signed(string $absoluteUrl): string
    {
        return URL::temporarySignedRoute(
            'proxy.resource',
            now()->addHour(),
            ['url' => $absoluteUrl],
        );
    }
}
