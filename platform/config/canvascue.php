<?php

return [
    'quotas' => [
        'canvas_limit' => (int) env('CANVAS_QUOTA_LIMIT', 25),
    ],

    /*
     * Broken-link scanner: scan automatically when a website canvas is created and when a page gets its
     * first comment (at most once per `auto_cooldown_minutes` per canvas), and email the owner new issues.
     */
    /*
     * GET /health readiness check for uptime monitors. Without the token it returns only the overall status;
     * with `?token=` (or the X-Health-Token header) matching CANVASCUE_HEALTH_TOKEN it lists each check.
     */
    'health' => [
        'token' => env('CANVASCUE_HEALTH_TOKEN'),
        // A queued job still waiting after this many minutes means the workers are not keeping up.
        'queue_backlog_minutes' => (int) env('CANVASCUE_HEALTH_QUEUE_BACKLOG_MINUTES', 10),
        // Jobs failing within this window mark the queue as degraded.
        'failed_jobs_window_minutes' => (int) env('CANVASCUE_HEALTH_FAILED_JOBS_WINDOW', 60),
    ],

    /*
     * Operations alerts: the owner who is emailed when production health changes or a backup fails.
     * Unset, no alert email is sent.
     */
    'ops' => [
        'alert_email' => env('OPS_ALERT_EMAIL'),
    ],

    /*
     * Backups (scripts/ops/backup.sh, docs/BACKUP_AND_RESTORE.md). Off by default so development machines
     * do not back up on a schedule. `path` must be outside storage/app, which the backup itself archives.
     * `disk` names a filesystem disk (for example an encrypted S3 bucket) that receives an off-site copy.
     */
    /*
     * Deleted workspaces, projects and canvases stay restorable for this many days, then
     * canvascue:purge-deleted removes them permanently (their files follow in canvascue:prune-storage).
     * Deleted comments keep their row for numbering but lose their text and attachments.
     */
    'retention' => [
        'deleted_days' => (int) env('CANVASCUE_DELETED_RETENTION_DAYS', 30),
    ],

    'backups' => [
        'enabled' => filter_var(env('CANVASCUE_BACKUPS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'path' => env('CANVASCUE_BACKUPS_PATH', dirname(base_path()).'/backups'),
        'retention_days' => (int) env('CANVASCUE_BACKUPS_RETENTION_DAYS', 30),
        'disk' => env('CANVASCUE_BACKUPS_DISK'),
    ],

    'link_scanner' => [
        'auto' => filter_var(env('CANVASCUE_LINK_SCAN_AUTO', true), FILTER_VALIDATE_BOOL),
        'auto_cooldown_minutes' => (int) env('CANVASCUE_LINK_SCAN_COOLDOWN', 30),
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
