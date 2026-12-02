<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\CanvasReminder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteCanvasReminder
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(CanvasReminder $reminder, User $actor): void
    {
        DB::transaction(function () use ($reminder, $actor): void {
            $lockedReminder = CanvasReminder::query()
                ->with('canvas')
                ->lockForUpdate()
                ->findOrFail($reminder->getKey());

            $this->recordActivity->handle(
                $lockedReminder->canvas->workspace_id,
                $actor,
                $lockedReminder->canvas,
                'canvas.reminder_deleted',
                [
                    'canvas_public_id' => $lockedReminder->canvas->public_id,
                    'reminder_public_id' => $lockedReminder->public_id,
                ],
            );

            $lockedReminder->delete();
        });
    }
}
