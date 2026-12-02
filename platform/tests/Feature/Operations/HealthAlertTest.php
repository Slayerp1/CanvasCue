<?php

use App\Console\Commands\HealthAlertCommand;
use App\Notifications\OperationsAlertNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake();
    Notification::fake();
    config(['queue.default' => 'database', 'canvascue.ops.alert_email' => 'ops@canvascue.test']);
    Cache::forget(HealthAlertCommand::CACHE_KEY);
});

function backlogJob(): void
{
    DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null,
        'available_at' => now()->subHour()->getTimestamp(), 'created_at' => now()->subHour()->getTimestamp(),
    ]);
}

test('an unchanged ok status sends nothing', function () {
    $this->artisan('canvascue:health-alert')->assertSuccessful();
    $this->artisan('canvascue:health-alert')->assertSuccessful();

    Notification::assertNothingSent();
});

test('a change emails the owner once, and recovery emails again', function () {
    backlogJob();
    $this->artisan('canvascue:health-alert')->assertSuccessful();
    $this->artisan('canvascue:health-alert')->assertSuccessful();

    Notification::assertSentOnDemandTimes(OperationsAlertNotification::class, 1);
    Notification::assertSentOnDemand(OperationsAlertNotification::class, function ($notification, array $channels, AnonymousNotifiable $notifiable) {
        $mail = $notification->toMail($notifiable);

        return $notifiable->routes['mail'] === 'ops@canvascue.test'
            && $notification->subject === 'Health is degraded'
            && str_contains(implode("\n", $mail->introLines), 'queue: degraded');
    });

    DB::table('jobs')->delete();
    $this->artisan('canvascue:health-alert')->assertSuccessful();

    Notification::assertSentOnDemandTimes(OperationsAlertNotification::class, 2);
    Notification::assertSentOnDemand(OperationsAlertNotification::class, fn ($notification) => $notification->subject === 'Recovered: health is ok');
});

test('without OPS_ALERT_EMAIL nothing is sent', function () {
    config(['canvascue.ops.alert_email' => null]);
    backlogJob();

    $this->artisan('canvascue:health-alert')->assertSuccessful();

    Notification::assertNothingSent();
});

test('the alert runs every five minutes', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'canvascue:health-alert'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('*/5 * * * *');
});
