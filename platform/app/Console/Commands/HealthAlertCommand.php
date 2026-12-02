<?php

namespace App\Console\Commands;

use App\Domain\Operations\Actions\RunHealthChecks;
use App\Notifications\OperationsAlertNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Runs the /health checks and emails OPS_ALERT_EMAIL when the overall status changes (ok, degraded,
 * down), including recovery. An unchanged status sends nothing, so a long outage is one email.
 */
class HealthAlertCommand extends Command
{
    public const CACHE_KEY = 'canvascue:health-alert:last-status';

    protected $signature = 'canvascue:health-alert';

    protected $description = 'Email the operations owner when the health status changes';

    public function handle(RunHealthChecks $runHealthChecks): int
    {
        $result = $runHealthChecks->handle();
        $status = $result['status'];
        // The first run counts as "ok" before it, so a broken first deploy still alerts.
        $previous = (string) Cache::get(self::CACHE_KEY, 'ok');
        Cache::forever(self::CACHE_KEY, $status);

        $this->line("Health: {$status} (was {$previous}).");

        $email = (string) config('canvascue.ops.alert_email', '');
        if ($status === $previous || $email === '') {
            return self::SUCCESS;
        }

        $lines = ["Health changed from {$previous} to {$status}."];
        foreach ($result['checks'] as $name => $check) {
            $lines[] = "{$name}: {$check['status']} - {$check['message']}";
        }

        Notification::route('mail', $email)->notify(new OperationsAlertNotification(
            subject: $status === 'ok' ? 'Recovered: health is ok' : "Health is {$status}",
            lines: $lines,
        ));
        $this->info("Alert sent for {$status}.");

        return self::SUCCESS;
    }
}
