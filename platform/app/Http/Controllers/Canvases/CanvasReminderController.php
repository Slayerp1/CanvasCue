<?php

namespace App\Http\Controllers\Canvases;

use App\Http\Controllers\Controller;
use App\Models\Canvas;
use App\Models\CanvasReminder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            ->map(function (CanvasReminder $reminder) {
                return [
                    'id' => $reminder->id,
                    'canvas_id' => $reminder->canvas_id,
                    'email' => $reminder->email,
                    'send_at' => $reminder->send_at->toIso8601String(),
                    'created_by' => $reminder->creator->name,
                    'created_at' => $reminder->created_at->toIso8601String(),
                ];
            });

        return response()->json($reminders);
    }

    public function store(Request $request, Canvas $canvas): RedirectResponse|JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $validated = $request->validate([
            'emails' => ['required', 'array', 'min:1'],
            'emails.*' => ['required', 'email'],
            'send_ats' => ['required', 'array', 'min:1'],
            'send_ats.*' => ['required', 'date', 'after:now'],
        ]);

        $createdCount = 0;
        foreach ($validated['emails'] as $email) {
            foreach ($validated['send_ats'] as $sendAt) {
                $canvas->reminders()->create([
                    'email' => $email,
                    'send_at' => new \DateTimeImmutable($sendAt),
                    'created_by_user_id' => $request->user()->id,
                ]);
                $createdCount++;
            }
        }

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

    public function destroy(Request $request, CanvasReminder $reminder): RedirectResponse|JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $reminder->canvas);

        $reminder->delete();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Successfully deleted the scheduled reminder.',
            ]);
        }

        return back()->with('success', 'Successfully deleted the scheduled reminder.');
    }
}
