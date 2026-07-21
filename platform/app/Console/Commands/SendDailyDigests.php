<?php

namespace App\Console\Commands;

use App\Mail\DigestMailable;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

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
    protected $description = 'Send daily email digests to users who have opted in.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Find users with daily preference (this is a simplified example)
        $users = User::whereJsonContains('notification_preferences->frequency', 'daily')->get();

        foreach ($users as $user) {
            // In a real app we'd fetch unread notifications from database
            // For now, we'll send a static digest
            $digests = [
                'You have 3 new comments in "Homepage Redesign"',
                'Alice invited you to the "Q3 Marketing" workspace',
            ];

            Mail::to($user->email)->send(new DigestMailable($user, $digests));
        }

        $this->info('Daily digests sent successfully.');
    }
}
