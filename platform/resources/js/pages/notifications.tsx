import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { Button } from '@/components/ui/button';
import { type AppNotification, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';

export default function NotificationsPage() {
    const { currentWorkspace, notifications = [], unreadNotificationCount = 0 } = usePage<SharedData>().props;

    return (
        <AppSidebarShell activePage="notifications">
            <Head title="Notifications" />

            <div className="mx-auto max-w-5xl px-8 py-8">
                <div>
                    <h1 className="text-2xl font-semibold text-[#111]">Notifications</h1>
                    <p className="mt-1 text-[14px] text-[#8c8782]">
                        {currentWorkspace?.name ?? 'No workspace selected'} · {unreadNotificationCount} unread
                    </p>
                </div>

                {notifications.length === 0 ? (
                    <section className="mt-12 rounded-2xl border border-dashed border-[#d7d2ce] bg-[#fbfaf9] p-12 text-center">
                        <div className="mx-auto grid size-12 place-items-center rounded-xl border-2 border-dashed border-[#b8b2ac] text-[#8c8782]">
                            <Bell className="size-6" strokeWidth={1.5} />
                        </div>
                        <h2 className="mt-5 text-[16px] font-medium text-[#111]">No notifications yet</h2>
                        <p className="mt-2 text-[14px] text-[#8c8782]">
                            Replies, assignments, priority changes, and status changes will appear here.
                        </p>
                    </section>
                ) : (
                    <section className="mt-8 overflow-hidden rounded-2xl border border-[#e4e0dc] bg-white">
                        <div className="border-b border-[#ece8e4] px-6 py-4 text-[11px] font-bold tracking-widest text-[#8c8782] uppercase">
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
            <div className="mt-0.5 grid size-10 shrink-0 place-items-center rounded-full bg-[#eef3ff] text-sm font-semibold text-[#2563ff]">
                {notification.actorName ? initials(notification.actorName) : 'CC'}
            </div>
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                    <span className="font-medium text-[#111]">{notification.actorName ?? 'System'}</span>
                    <span className="text-[14px] text-[#4b4642]">{notification.label}</span>
                    {notification.createdAt && <time className="text-[13px] text-[#8c8782]">{formatTime(notification.createdAt)}</time>}
                </div>
                {notificationDetail(notification) && <p className="mt-1 text-[13px] text-[#6f6964]">{notificationDetail(notification)}</p>}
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
