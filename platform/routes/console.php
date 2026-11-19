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
