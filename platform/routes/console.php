<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('canvas:send-reminders')->everyMinute();
Schedule::command('canvascue:send-digests')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('canvascue:analytics-prune')->daily()->withoutOverlapping();
// Unused files (deleted versions, replaced images, unpacked sites, abandoned uploads); deleted canvases keep theirs.
Schedule::command('canvascue:prune-storage')->dailyAt('03:30')->withoutOverlapping();
// Emails OPS_ALERT_EMAIL when the /health status changes.
Schedule::command('canvascue:health-alert')->everyFiveMinutes()->withoutOverlapping();
