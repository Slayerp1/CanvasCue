<?php

use App\Domain\Canvases\Services\DirectIframeCompatibility;

function iframeCompatibility(): DirectIframeCompatibility
{
    return new DirectIframeCompatibility;
}

test('it marks response headers without frame blockers as an iframe candidate', function () {
    $result = iframeCompatibility()->evaluate(
        targetUrl: 'https://target.example/page',
        status: 200,
        headers: [
            'content-type' => 'text/html; charset=utf-8',
        ],
        appOrigin: 'http://127.0.0.1:8000',
    );

    expect($result->state)->toBe('candidate')
        ->and($result->canAttempt)->toBeTrue()
        ->and($result->reason)->toBe('headers_allow_direct_iframe_candidate');
});

test('it blocks x frame options deny', function () {
    $result = iframeCompatibility()->evaluate(
        targetUrl: 'https://target.example/page',
        status: 200,
        headers: ['X-Frame-Options' => 'DENY'],
        appOrigin: 'http://127.0.0.1:8000',
    );

    expect($result->state)->toBe('blocked')
        ->and($result->canAttempt)->toBeFalse()
        ->and($result->reason)->toBe('x_frame_options_deny');
});

test('it blocks x frame options sameorigin from a different app origin', function () {
    $result = iframeCompatibility()->evaluate(
        targetUrl: 'https://target.example/page',
        status: 200,
        headers: ['x-frame-options' => 'SAMEORIGIN'],
        appOrigin: 'http://127.0.0.1:8000',
    );

    expect($result->state)->toBe('blocked')
        ->and($result->reason)->toBe('x_frame_options_sameorigin');
});

test('it allows x frame options sameorigin when app and target origin match', function () {
    $result = iframeCompatibility()->evaluate(
        targetUrl: 'https://target.example/page',
        status: 200,
        headers: ['x-frame-options' => 'SAMEORIGIN'],
        appOrigin: 'https://target.example',
    );

    expect($result->state)->toBe('candidate')
        ->and($result->canAttempt)->toBeTrue();
});

test('it blocks csp frame ancestors none', function () {
    $result = iframeCompatibility()->evaluate(
        targetUrl: 'https://target.example/page',
        status: 200,
        headers: ['Content-Security-Policy' => "default-src 'self'; frame-ancestors 'none'"],
        appOrigin: 'http://127.0.0.1:8000',
    );

    expect($result->state)->toBe('blocked')
        ->and($result->reason)->toBe('csp_frame_ancestors');
});

test('it blocks csp frame ancestors that exclude the app origin', function () {
    $result = iframeCompatibility()->evaluate(
        targetUrl: 'https://target.example/page',
        status: 200,
        headers: ['Content-Security-Policy' => 'frame-ancestors https://other.example'],
        appOrigin: 'http://127.0.0.1:8000',
    );

    expect($result->state)->toBe('blocked')
        ->and($result->reason)->toBe('csp_frame_ancestors');
});

test('it allows csp frame ancestors that include the app origin', function () {
    $result = iframeCompatibility()->evaluate(
        targetUrl: 'https://target.example/page',
        status: 200,
        headers: ['Content-Security-Policy' => 'frame-ancestors http://127.0.0.1:8000 https://other.example'],
        appOrigin: 'http://127.0.0.1:8000',
    );

    expect($result->state)->toBe('candidate')
        ->and($result->canAttempt)->toBeTrue();
});

test('it blocks unsuccessful target responses', function () {
    $result = iframeCompatibility()->evaluate(
        targetUrl: 'https://target.example/page',
        status: 503,
        headers: [],
        appOrigin: 'http://127.0.0.1:8000',
    );

    expect($result->state)->toBe('blocked')
        ->and($result->reason)->toBe('target_http_status')
        ->and($result->safeMessage)->toBe('The target page returned HTTP 503.');
});
