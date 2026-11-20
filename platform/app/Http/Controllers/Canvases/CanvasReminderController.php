<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\BuildNextSteps;
use App\Domain\Canvases\Actions\DeleteCanvasReminder;
use App\Domain\Canvases\Actions\ScheduleCanvasReminders;
use App\Domain\Canvases\Services\ClientEmailPreferences;
use App\Http\Controllers\Controller;
use App\Jobs\SendCanvasReminderJob;
use App\Models\Canvas;
use App\Models\CanvasReminder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

class CanvasReminderController extends Controller
{
    public function index(Request $request, Canvas $canvas): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $canvas);

        $reminders = $canvas->reminders()
            ->with('creator')
            ->orderBy('send_at', 'asc')
            ->get()
            ->map(function (CanvasReminder $reminder) use ($canvas) {
                return [
                    'id' => $reminder->public_id,
                    'canvas_id' => $canvas->public_id,
                    'email' => $reminder->email,
                    'send_at' => $reminder->send_at->toIso8601String(),
                    'status' => $reminder->cancelled_at !== null ? 'cancelled' : ($reminder->sent_at !== null ? 'sent' : 'pending'),
                    'sent_at' => $reminder->sent_at?->toIso8601String(),
                    'cancelled_at' => $reminder->cancelled_at?->toIso8601String(),
                    'created_by' => $reminder->creator->name,
                    'created_at' => $reminder->created_at->toIso8601String(),
                ];
            });

        return response()->json($reminders);
    }

    public function store(
        Request $request,
        Canvas $canvas,
        ScheduleCanvasReminders $scheduleCanvasReminders,
    ): RedirectResponse|JsonResponse {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $validated = $request->validate([
            'emails' => ['required', 'array', 'min:1'],
            'emails.*' => ['required', 'email'],
            'send_ats' => ['required', 'array', 'min:1'],
            'send_ats.*' => ['required', 'date', 'after:now'],
        ]);

        $createdCount = $scheduleCanvasReminders->handle(
            $canvas,
            $request->user(),
            $validated['emails'],
            $validated['send_ats'],
        );

        $emailsCount = count($validated['emails']);
        $datesCount = count($validated['send_ats']);

        $remLabel = $createdCount === 1 ? 'reminder' : 'reminders';
        $recLabel = $emailsCount === 1 ? 'recipient' : 'recipients';

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Successfully scheduled {$createdCount} {$remLabel} to send to {$emailsCount} {$recLabel}.",
            ]);
        }

        return back()->with('success', "Successfully scheduled {$createdCount} {$remLabel} to send to {$emailsCount} {$recLabel}.");
    }

    public function destroy(
        Request $request,
        CanvasReminder $reminder,
        DeleteCanvasReminder $deleteCanvasReminder,
    ): RedirectResponse|JsonResponse {
        Gate::forUser($request->user())->authorize('update', $reminder->canvas);

        $deleteCanvasReminder->handle($reminder, $request->user());

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Successfully deleted the scheduled reminder.',
            ]);
        }

        return back()->with('success', 'Successfully deleted the scheduled reminder.');
    }

    /**
     * Email every reviewer who has not left feedback yet ("Leave feedback" link), right now.
     * At most once an hour per canvas; each email is logged in the reminder queue as sent or cancelled.
     */
    public function nudge(Request $request, Canvas $canvas, BuildNextSteps $buildNextSteps): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $pending = collect($buildNextSteps->handle($canvas)['reviewers'])
            ->filter(fn (array $row): bool => in_array($row['status'], ['invited', 'opened'], true) && filled($row['email']))
            ->pluck('email')
            ->map(fn (string $email): string => strtolower(trim($email)))
            ->unique()
            // Skip people outside the workspace when client emails are off or they unsubscribed.
            ->reject(fn (string $email): bool => $this->isExternal($canvas, $email)
                && app(ClientEmailPreferences::class)->blockReason($canvas, $email) !== null)
            ->take(50)
            ->values();

        if ($pending->isEmpty()) {
            return response()->json(['code' => 'nobody_to_nudge', 'message' => 'Nobody is waiting for a reminder: everyone has left feedback or opted out of emails.'], 422);
        }
        if (! Cache::add('canvas-nudge:'.$canvas->id, true, now()->addHour())) {
            return response()->json(['code' => 'nudge_cooldown', 'message' => 'Reviewers were reminded less than an hour ago.'], 429);
        }

        foreach ($pending as $email) {
            $reminder = $canvas->reminders()->create([
                'email' => $email,
                'send_at' => now(),
                'created_by_user_id' => $request->user()->id,
            ]);
            SendCanvasReminderJob::dispatch($reminder);
        }

        return response()->json(['sent' => $pending->count(), 'message' => 'Reminder sent to '.$pending->count().' '.($pending->count() === 1 ? 'reviewer' : 'reviewers').'.']);
    }

    private function isExternal(Canvas $canvas, string $email): bool
    {
        $user = User::query()->where('email', $email)->first();

        return ! ($user && $user->can('view', $canvas));
    }
}
