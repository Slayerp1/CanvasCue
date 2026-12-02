<?php

use App\Notifications\OperationsAlertNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->backups = sys_get_temp_dir().'/canvascue-backup-test-'.uniqid();
    File::ensureDirectoryExists($this->backups);
    config([
        'canvascue.backups.enabled' => true,
        'canvascue.backups.path' => $this->backups,
        'canvascue.backups.retention_days' => 30,
        'canvascue.backups.disk' => null,
        'canvascue.ops.alert_email' => 'ops@canvascue.test',
    ]);
    Notification::fake();
});

afterEach(fn () => File::deleteDirectory($this->backups));

/** A backup folder like backup.sh writes, optionally aged. */
function fakeBackupFolder(string $root, string $name, int $ageDays = 0): string
{
    $folder = "{$root}/{$name}";
    File::ensureDirectoryExists($folder);
    File::put("{$folder}/database.sql.gz", 'db');
    File::put("{$folder}/MANIFEST.txt", 'manifest');
    if ($ageDays > 0) {
        touch($folder, now()->subDays($ageDays)->getTimestamp());
    }

    return $folder;
}

test('disabled backups do nothing', function () {
    config(['canvascue.backups.enabled' => false]);
    Process::fake();

    $this->artisan('canvascue:backup')->assertSuccessful();

    Process::assertNothingRan();
});

test('a backup runs the script, copies off-site and applies 30-day retention', function () {
    Storage::fake('offsite');
    config(['canvascue.backups.disk' => 'offsite']);
    $new = fakeBackupFolder($this->backups, 'canvascue-new');
    fakeBackupFolder($this->backups, 'canvascue-old', ageDays: 31);
    fakeBackupFolder($this->backups, 'canvascue-recent', ageDays: 29);
    Storage::disk('offsite')->put('backups/canvascue-ancient/database.sql.gz', 'old');
    touch(Storage::disk('offsite')->path('backups/canvascue-ancient/database.sql.gz'), now()->subDays(40)->getTimestamp());
    Process::fake(['*' => Process::result(output: "Backup written to {$new}\n{$new}\n")]);

    $this->artisan('canvascue:backup --reason=pre-deploy')->assertSuccessful();

    Process::assertRan(fn ($process) => str_ends_with($process->command[0], 'scripts/ops/backup.sh') && in_array($this->backups, $process->command, true));
    Storage::disk('offsite')->assertExists('backups/canvascue-new/database.sql.gz');
    Storage::disk('offsite')->assertExists('backups/canvascue-new/MANIFEST.txt');
    Storage::disk('offsite')->assertMissing('backups/canvascue-ancient/database.sql.gz');
    expect(is_dir("{$this->backups}/canvascue-old"))->toBeFalse()
        ->and(is_dir("{$this->backups}/canvascue-recent"))->toBeTrue()
        ->and(is_dir($new))->toBeTrue();
    Notification::assertNothingSent();
});

test('a failed backup exits non-zero and emails the owner', function () {
    Process::fake(['*' => Process::result(output: '', errorOutput: 'mysqldump: access denied', exitCode: 2)]);

    $this->artisan('canvascue:backup --reason=pre-deploy')->assertFailed();

    Notification::assertSentOnDemand(OperationsAlertNotification::class, fn ($notification, $channels, $notifiable) => $notification->subject === 'Backup failed'
        && $notifiable->routes['mail'] === 'ops@canvascue.test'
        && str_contains($notification->lines[0], 'pre-deploy backup failed'));
});

test('a backup path inside storage/app is refused', function () {
    config(['canvascue.backups.path' => storage_path('app/backups')]);
    Process::fake();

    $this->artisan('canvascue:backup')->assertFailed();

    Process::assertNothingRan();
});

test('the backup runs nightly at 02:30', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'canvascue:backup'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('30 2 * * *');
});
