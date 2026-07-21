<?php

use App\Domain\Canvases\Actions\StoreLocalFixtureIframeCompatibility;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Models\Canvas;
use Illuminate\Support\Facades\Http;

test('it stores local fixture iframe candidate compatibility on canvas settings', function () {
    Http::fake([
        'http://127.0.0.1:8787/static-frame-allowed' => Http::response('<html>not stored</html>', 200),
    ]);

    $canvas = Canvas::factory()->create([
        'normalized_url' => 'http://127.0.0.1:8787/static-frame-allowed',
        'settings' => [],
    ]);

    app(StoreLocalFixtureIframeCompatibility::class)->handle($canvas, 'http://127.0.0.1:8000');

    $iframe = $canvas->refresh()->settings['review_surface']['iframe'];

    expect($iframe['state'])->toBe('candidate')
        ->and($iframe['canAttempt'])->toBeTrue()
        ->and($iframe['reason'])->toBe('headers_allow_direct_iframe_candidate')
        ->and($iframe['checkedUrl'])->toBe('http://127.0.0.1:8787/static-frame-allowed')
        ->and($iframe)->toHaveKey('checkedAt');
});

test('it stores local fixture iframe blocked compatibility on canvas settings', function () {
    Http::fake([
        'http://localhost:8787/x-frame-deny' => Http::response('', 200, ['X-Frame-Options' => 'DENY']),
    ]);

    $canvas = Canvas::factory()->create([
        'normalized_url' => 'http://localhost:8787/x-frame-deny',
        'settings' => [],
    ]);

    app(StoreLocalFixtureIframeCompatibility::class)->handle($canvas, 'http://127.0.0.1:8000');

    $iframe = $canvas->refresh()->settings['review_surface']['iframe'];

    expect($iframe['state'])->toBe('blocked')
        ->and($iframe['canAttempt'])->toBeFalse()
        ->and($iframe['reason'])->toBe('x_frame_options_deny')
        ->and($iframe['checkedUrl'])->toBe('http://localhost:8787/x-frame-deny');
});

test('it refuses to store compatibility for non fixture targets', function () {
    $canvas = Canvas::factory()->create([
        'normalized_url' => 'https://example.com/',
        'settings' => [],
    ]);

    app(StoreLocalFixtureIframeCompatibility::class)->handle($canvas, 'http://127.0.0.1:8000');
})->throws(UnsafeWebsiteUrlException::class, 'unsupported_scheme');
