<?php

use App\Domain\Canvases\Services\DirectIframeCompatibility;

/*
 * The fixture compatibility matrix (fixtures/REVIEW_SURFACE_FIXTURES.md), server side: each fixture's
 * response headers (as fixtures/review-surface/bin/server.mjs sends them) through the direct-iframe check.
 * tests/e2e/fixture-compatibility-matrix.spec.ts frames the same pages in a real browser and expects the
 * same verdicts, so the check and real browsers agree.
 */
test('the direct-iframe check agrees with the fixture matrix', function (string $path, array $headers, string $state) {
    $result = (new DirectIframeCompatibility)->evaluate(
        targetUrl: 'http://127.0.0.1:8787'.$path,
        status: 200,
        headers: ['content-type' => 'text/html; charset=utf-8', ...$headers],
        appOrigin: 'http://localhost:8787',
    );

    expect($result->state)->toBe($state)
        ->and($result->canAttempt)->toBe($state === 'candidate');
})->with([
    'static-basic' => ['/static-basic', [], 'candidate'],
    'static-frame-allowed' => ['/static-frame-allowed', [], 'candidate'],
    'slow-page' => ['/slow-page', [], 'candidate'],
    'auth-required' => ['/auth-required', [], 'candidate'],
    'x-frame-deny' => ['/x-frame-deny', ['X-Frame-Options' => 'DENY'], 'blocked'],
    'x-frame-sameorigin' => ['/x-frame-sameorigin', ['X-Frame-Options' => 'SAMEORIGIN'], 'blocked'],
    'csp-frame-deny' => ['/csp-frame-deny', ['Content-Security-Policy' => "frame-ancestors 'none'"], 'blocked'],
    'csp-frame-other-origin' => ['/csp-frame-other-origin', ['Content-Security-Policy' => 'frame-ancestors https://example.invalid'], 'blocked'],
]);
