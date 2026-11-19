<?php

return [
    'quotas' => [
        'canvas_limit' => (int) env('CANVAS_QUOTA_LIMIT', 25),
    ],

    /*
     * Separate-origin review proxy (ADR-007). When `domain` is null the legacy
     * same-origin sandboxed proxy is used. Production must use a domain that is
     * not a subdomain of the application's registrable domain.
     */
    'proxy' => [
        'domain' => env('CANVASCUE_PROXY_DOMAIN'),
        'scheme' => env('CANVASCUE_PROXY_SCHEME', 'http'),
        'port' => env('CANVASCUE_PROXY_PORT'),
        'max_response_bytes' => (int) env('CANVASCUE_PROXY_MAX_RESPONSE_BYTES', 15 * 1024 * 1024),
        // Origins allowed to frame proxied pages (frame-ancestors). Defaults to APP_URL.
        'frame_ancestors' => array_values(array_filter(array_map('trim', explode(',', (string) env('CANVASCUE_PROXY_FRAME_ANCESTORS', ''))))),
    ],

    'analytics' => [
        'enabled' => (bool) env('CANVASCUE_PRODUCT_ANALYTICS_ENABLED', false),
        'retention_days' => (int) env('CANVASCUE_PRODUCT_ANALYTICS_RETENTION_DAYS', 30),
    ],
];
