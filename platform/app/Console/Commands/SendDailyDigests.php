<?php

namespace App\Console\Commands;

use App\Domain\Notifications\Services\ResolveEmailDeliveryPreference;
use App\Jobs\SendUserNotificationDigestJob;
use App\Models\User;
use Illuminate\Console\Command;

class SendDailyDigests extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'canvascue:send-digests';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Dispatch due notification digest jobs for users who have opted in.';

    /**
     * Execute the console command.
     */
    public function handle(ResolveEmailDeliveryPreference $preferences): int
    {
        $now = now();
        $dispatched = 0;

        foreach (User::query()->cursor() as $user) {
            if (! $preferences->digestIsDue($user, $now)) {
                continue;
            }

            SendUserNotificationDigestJob::dispatch($user->id);
            $dispatched++;
        }

        $this->info("Dispatched {$dispatched} notification digest job(s).");

        return self::SUCCESS;
    }
}
