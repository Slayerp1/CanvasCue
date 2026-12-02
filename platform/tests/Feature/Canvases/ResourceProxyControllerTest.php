<?php

namespace Tests\Feature\Canvases;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ResourceProxyControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unsigned_requests_cannot_access_proxy(): void
    {
        $response = $this->get(route('proxy.resource', ['url' => 'http://example.com/style.css']));

        $response->assertForbidden();
    }

    public function test_missing_url_returns_bad_request(): void
    {
        $response = $this->get($this->signedResourceUrl());

        $response->assertStatus(400);
    }

    public function test_unsafe_url_returns_forbidden(): void
    {
        $response = $this->get($this->signedResourceUrl('http://169.254.169.254/latest/meta-data'));

        $response->assertStatus(403);
    }

    public function test_proxy_fetches_and_returns_safe_resource(): void
    {
        Http::fake([
            'example.com/style.css' => Http::response('body { color: red; }', 200, ['Content-Type' => 'text/css']),
        ]);

        $response = $this->get($this->signedResourceUrl('http://example.com/style.css'));

        $response->assertStatus(200);
        $response->assertHeader('Access-Control-Allow-Origin', '*');
        $response->assertHeader('Cross-Origin-Resource-Policy', 'cross-origin');
        $this->assertStringStartsWith('text/css', $response->headers->get('Content-Type'));
        $this->assertEquals('body { color: red; }', $response->getContent());
    }

    public function test_proxy_rewrites_relative_stylesheet_resources_to_signed_urls(): void
    {
        Http::fake([
            'example.com/css/app.css' => Http::response(
                '@font-face { src: url("../fonts/site.woff2") } .icon { background: url(data:image/png;base64,abc) }',
                200,
                ['Content-Type' => 'text/css'],
            ),
        ]);

        $response = $this->get($this->signedResourceUrl('http://example.com/css/app.css'));

        $response->assertOk();
        $response->assertSee('/_proxy/resource?', false);
        $response->assertSee(urlencode('http://example.com/fonts/site.woff2'), false);
        $response->assertSee('signature=', false);
        $response->assertSee('url(data:image/png;base64,abc)', false);
    }

    public function test_proxy_blocks_html_responses(): void
    {
        Http::fake([
            'example.com/page' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']),
        ]);

        $response = $this->get($this->signedResourceUrl('http://example.com/page'));

        $response->assertStatus(403);
        $this->assertEquals('HTML proxying not allowed here', $response->getContent());
    }

    public function test_script_capable_documents_are_sandboxed_and_downloaded(): void
    {
        Http::fake([
            'example.com/x.svg' => Http::response('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.cookie)</script></svg>', 200, ['Content-Type' => 'image/svg+xml']),
            'example.com/x.xml' => Http::response('<x:script xmlns:x="http://www.w3.org/1999/xhtml">alert(1)</x:script>', 200, ['Content-Type' => 'text/xml']),
            'example.com/x.xhtml' => Http::response('<html xmlns="http://www.w3.org/1999/xhtml"><script>alert(1)</script></html>', 200, ['Content-Type' => 'application/xhtml+xml']),
        ]);

        foreach (['http://example.com/x.svg', 'http://example.com/x.xml'] as $url) {
            $response = $this->get($this->signedResourceUrl($url));

            $response->assertOk();
            $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
            $this->assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
            $response->assertHeader('Content-Disposition', 'attachment');
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
        }

        // XHTML is an HTML document: refused outright, like text/html.
        $this->get($this->signedResourceUrl('http://example.com/x.xhtml'))->assertStatus(403);
    }

    public function test_every_resource_is_sandboxed_but_images_and_styles_stay_inline(): void
    {
        Http::fake([
            'example.com/a.png' => Http::response('png-bytes', 200, ['Content-Type' => 'image/png']),
            'example.com/a.css' => Http::response('a{}', 200, ['Content-Type' => 'text/css']),
        ]);

        foreach (['http://example.com/a.png', 'http://example.com/a.css'] as $url) {
            $response = $this->get($this->signedResourceUrl($url));

            $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
            $this->assertNull($response->headers->get('Content-Disposition'));
        }
    }

    public function test_content_type_is_read_case_insensitively_so_html_stays_blocked(): void
    {
        Http::fake([
            'example.com/page' => Http::response('<html><script>alert(1)</script></html>', 200, ['CONTENT-TYPE' => 'TEXT/HTML']),
        ]);

        $this->get($this->signedResourceUrl('http://example.com/page'))->assertStatus(403);
    }

    private function signedResourceUrl(?string $url = null): string
    {
        return URL::temporarySignedRoute(
            'proxy.resource',
            now()->addMinutes(10),
            array_filter(['url' => $url], fn (?string $value): bool => $value !== null),
        );
    }
}
