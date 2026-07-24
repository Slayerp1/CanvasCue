<?php

namespace App\Console\Commands;

use App\Jobs\SendCanvasReminderJob;
use App\Models\CanvasReminder;
use Illuminate\Console\Command;

class SendDueRemindersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'canvas:send-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Dispatches emails for due canvas reminders';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Finding due reminders...');

        $reminders = CanvasReminder::whereNull('sent_at')
            ->where('send_at', '<=', now())
            ->with('canvas.project')
            ->get();

        if ($reminders->isEmpty()) {
            $this->info('No due reminders found.');

            return;
        }

        foreach ($reminders as $reminder) {
            SendCanvasReminderJob::dispatch($reminder);
            $this->info("Dispatched reminder to {$reminder->email}");
        }

        $this->info('Done dispatching due reminders.');
    }
}
