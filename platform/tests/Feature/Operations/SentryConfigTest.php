<?php

use App\Support\SentryScrubber;

test('sentry is off unless a DSN is configured, and never sends default personal data', function () {
    expect(config('sentry.dsn'))->toBeNull()
        ->and(config('sentry.send_default_pii'))->toBeFalse()
        ->and(config('sentry.before_send'))->toBe([SentryScrubber::class, 'beforeSend'])
        ->and(config('sentry.breadcrumbs.sql_bindings'))->toBeFalse();
});
