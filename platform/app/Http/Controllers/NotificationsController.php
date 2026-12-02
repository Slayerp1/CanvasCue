<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

class NotificationsController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('notifications', [
            'notifications' => fn () => $this->notifications($request),
            'unreadNotificationCount' => fn () => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function markRead(Request $request, DatabaseNotification $notification): RedirectResponse
    {
        abort_unless($notification->notifiable()->is($request->user()), 403);

        $notification->markAsRead();

        return back()->with('status', 'notification-marked-read');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'notifications-all-read');
    }

    /**
     * @return array<int, array{id: string, label: string, eventType: string|null, actorName: string|null, createdAt: string|null, readAt: string|null, isRead: bool, canvasId: string|null, threadId: string|null, properties: array<string, mixed>}>
     */
    private function notifications(Request $request): array
    {
        return $request->user()
            ->notifications()
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (DatabaseNotification $notification): array => [
                'id' => $notification->id,
                'label' => (string) data_get($notification->data, 'label', 'Notification'),
                'eventType' => data_get($notification->data, 'event_type'),
                'actorName' => data_get($notification->data, 'actor_name'),
                'createdAt' => $notification->created_at?->toISOString(),
                'readAt' => $notification->read_at?->toISOString(),
                'isRead' => $notification->read_at !== null,
                'canvasId' => data_get($notification->data, 'canvas_public_id'),
                'threadId' => data_get($notification->data, 'thread_public_id'),
                'properties' => $this->safeProperties((array) data_get($notification->data, 'properties', [])),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function safeProperties(array $properties): array
    {
        $allowedKeys = [
            'comment_public_id',
            'previous_status',
            'status',
            'previous_assignee_public_id',
            'assignee_public_id',
            'previous_priority',
            'priority',
            'canvas_version_public_id',
            'outcome',
            'feedback_deadline_at',
        ];

        return collect($properties)
            ->only($allowedKeys)
            ->all();
    }
}
