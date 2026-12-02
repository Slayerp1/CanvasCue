<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Canvas;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ScheduleCanvasReminders
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    /**
     * @param  array<int, string>  $emails
     * @param  array<int, string>  $sendAts
     */
    public function handle(Canvas $canvas, User $actor, array $emails, array $sendAts): int
    {
        return DB::transaction(function () use ($canvas, $actor, $emails, $sendAts): int {
            $createdCount = 0;

            foreach ($emails as $email) {
                foreach ($sendAts as $sendAt) {
                    $canvas->reminders()->create([
                        'email' => strtolower($email),
                        'send_at' => new \DateTimeImmutable($sendAt),
                        'created_by_user_id' => $actor->id,
                    ]);
                    $createdCount++;
                }
            }

            $this->recordActivity->handle(
                $canvas->workspace_id,
                $actor,
                $canvas,
                'canvas.reminders_scheduled',
                [
                    'canvas_public_id' => $canvas->public_id,
                    'reminder_count' => $createdCount,
                    'recipient_count' => count($emails),
                    'schedule_count' => count($sendAts),
                ],
            );

            return $createdCount;
        });
    }
}
