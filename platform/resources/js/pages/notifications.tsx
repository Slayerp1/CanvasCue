import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { type AppNotification, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';

export default function NotificationsPage() {
    const { currentWorkspace, notifications = [], unreadNotificationCount = 0 } = usePage<SharedData>().props;

    const hasUnread = unreadNotificationCount > 0;

    return (
        <AppSidebarShell activePage="notifications">
            <Head title="Notifications" />

            <div className="mx-auto max-w-5xl px-4 py-8 sm:px-8">
                {/* Header */}
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold text-[#111]">Notifications</h1>
                        <p className="mt-1 text-[14px] text-[#6f6964]">
                            {currentWorkspace?.name ?? 'No workspace selected'}
                            {hasUnread && (
                                <>
                                    {' '}
                                    · <span className="font-medium text-[#2563ff]">{unreadNotificationCount} unread</span>
                                </>
                            )}
                        </p>
                    </div>

                    {hasUnread && (
                        <button
                            type="button"
                            onClick={() => router.post(route('notifications.read-all'), {}, { preserveScroll: true })}
                            className="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3.5 py-2 text-[13px] font-medium text-[#111] transition-colors hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff]"
                        >
                            <CheckCheck className="size-4 text-[#2563ff]" />
                            Mark all read
                        </button>
                    )}
                </div>

                {notifications.length === 0 ? (
                    <EmptyState
                        icon={Bell}
                        title="No notifications yet"
                        description="Replies, assignments, priority changes, and status changes will appear here."
                        className="mt-12"
                    />
                ) : (
                    <section className="mt-8 overflow-hidden rounded-2xl border border-[#e4e0dc] bg-white">
                        <div className="border-b border-[#ece8e4] px-6 py-4 text-[11px] font-bold tracking-widest text-[#6f6964] uppercase">
                            Latest notifications
                        </div>
                        <ol className="divide-y divide-[#ece8e4]">
                            {notifications.map((notification) => (
                                <NotificationRow key={notification.id} notification={notification} />
                            ))}
                        </ol>
                    </section>
                )}
            </div>
        </AppSidebarShell>
    );
}

function NotificationRow({ notification }: { notification: AppNotification }) {
    const { post, processing } = useForm({});
    const reviewHref =
        notification.canvasId && notification.threadId
            ? route('canvases.review', notification.canvasId) + `?thread=${notification.threadId}`
            : notification.canvasId
              ? route('canvases.review', notification.canvasId)
              : null;

    return (
        <li className={`flex gap-4 px-6 py-5 transition-colors ${notification.isRead ? 'bg-white' : 'bg-[#f5f8ff]'}`}>
            {/* Unread indicator */}
            {!notification.isRead && <span className="mt-3 size-2 shrink-0 rounded-full bg-[#2563ff]" aria-hidden="true" />}
            {notification.isRead && <span className="mt-3 size-2 shrink-0" aria-hidden="true" />}

            <div
                className="mt-0.5 grid size-10 shrink-0 place-items-center rounded-full bg-[#eef3ff] text-sm font-semibold text-[#2563ff]"
                aria-hidden="true"
            >
                {notification.actorName ? initials(notification.actorName) : 'CC'}
            </div>
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                    <span className="font-medium text-[#111]">{notification.actorName ?? 'System'}</span>
                    <span className="text-[14px] text-[#4b4642]">{notification.label}</span>
                    {notification.createdAt && <time className="text-[13px] text-[#6f6964]">{formatTime(notification.createdAt)}</time>}
                </div>
                {notificationDetail(notification) && <p className="mt-1 text-[13px] text-[#6f6964]">{notificationDetail(notification)}</p>}
                <p className="mt-2 text-[12px] text-[#6f6964] italic">{notificationReason(notification)}</p>
                <div className="mt-3 flex flex-wrap gap-2">
                    {reviewHref && (
                        <Link
                            href={reviewHref}
                            className="rounded-full bg-[#eef3ff] px-3 py-1 text-[12px] font-medium text-[#2563ff] transition-colors hover:bg-[#dde8ff]"
                        >
                            Open thread
                        </Link>
                    )}
                    {Object.entries(notification.properties).map(([key, value]) => (
                        <span key={key} className="rounded-full bg-[#f3f1ef] px-3 py-1 text-[12px] text-[#6f6964]">
                            {humanizeKey(key)}: {String(value)}
                        </span>
                    ))}
                </div>
            </div>
            {!notification.isRead && (
                <div className="flex shrink-0 items-start pt-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={processing}
                        onClick={() => post(route('notifications.read', notification.id), { preserveScroll: true })}
                        className="h-7 text-[12px]"
                    >
                        Mark read
                    </Button>
                </div>
            )}
        </li>
    );
}

function notificationDetail(notification: AppNotification) {
    if (notification.eventType === 'comment_thread.status_updated') {
        return `Status changed from ${notification.properties.previous_status ?? 'unknown'} to ${notification.properties.status ?? 'unknown'}.`;
    }

    if (notification.eventType === 'comment_thread.triage_updated') {
        return `Priority changed from ${notification.properties.previous_priority ?? 'unknown'} to ${notification.properties.priority ?? 'unknown'}.`;
    }

    return null;
}

function notificationReason(notification: AppNotification) {
    switch (notification.eventType) {
        case 'comment.mentioned':
            return 'You are receiving this because you were mentioned.';
        case 'comment.created':
            return 'You are receiving this because you are participating in this thread.';
        case 'comment_thread.status_updated':
            return 'You are receiving this because you are participating in or assigned to this thread.';
        case 'comment_thread.triage_updated':
            return 'You are receiving this because you are assigned to this thread.';
        default:
            return 'You are receiving this because of your activity on this canvas.';
    }
}

function humanizeKey(key: string) {
    return key.replaceAll('_', ' ');
}

function formatTime(value: string) {
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function initials(name: string) {
    return name
        .split(' ')
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}
