<?php

use App\Support\SentryScrubber;

test('sentry is off unless a DSN is configured, and never sends default personal data', function () {
    // Unset or empty (`SENTRY_LARAVEL_DSN=` in .env.example) both leave Sentry off.
    expect(config('sentry.dsn'))->toBeEmpty()
        ->and(config('sentry.send_default_pii'))->toBeFalse()
        ->and(config('sentry.before_send'))->toBe([SentryScrubber::class, 'beforeSend'])
        ->and(config('sentry.breadcrumbs.sql_bindings'))->toBeFalse();
});
