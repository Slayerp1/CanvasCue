import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { type AppNotification, type Project, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Archive, Bell, ChevronDown, Home, Inbox, Search } from 'lucide-react';

export default function NotificationsPage() {
    const { auth, currentWorkspace, notifications = [], unreadNotificationCount = 0, projects = [] } = usePage<SharedData>().props;

    return (
        <div className="min-h-screen bg-white text-[#262626]">
            <Head title="Notifications" />

            <div className="grid min-h-screen lg:grid-cols-[300px_minmax(0,1fr)]">
                <aside className="flex min-h-screen flex-col border-r border-[#dedbd8] bg-[#f7f6f5] px-5 py-6">
                    <div className="flex items-center justify-between">
                        <Link href={route('dashboard')} className="flex items-center gap-3">
                            <span className="grid size-9 place-items-center rounded-xl bg-white shadow-sm">
                                <AppLogoIcon className="size-6" />
                            </span>
                            <span className="text-xl font-semibold">CanvasCue</span>
                        </Link>
                        <button
                            type="button"
                            className="grid size-8 place-items-center rounded-md border border-[#d7d2ce] bg-white text-[#6f6964]"
                            aria-label="Collapse sidebar"
                        >
                            ‹
                        </button>
                    </div>

                    <nav className="mt-9 grid gap-2 text-[15px]">
                        <SidebarItem icon={Home} label="Home" href={route('dashboard')} />
                        <SidebarItem icon={Bell} label="New activity" href={route('activity')} badge={unreadNotificationCount} active />
                        <SidebarItem icon={Archive} label="Archive" href={route('dashboard', { canvas_filter: 'archived' })} />
                        <SidebarItem icon={Search} label="Search" href={route('dashboard')} />
                    </nav>

                    <ProjectNav projects={projects} />

                    <div className="mt-auto pt-8">
                        <div className="flex items-center justify-between text-sm">
                            <span>Local alpha</span>
                            <Link href="/docs/PASTEL_PLATFORM_DEVELOPMENT_PLAN.md" className="text-[#2563ff]">
                                Plan
                            </Link>
                        </div>
                        <div className="mt-3 h-2 overflow-hidden rounded-full bg-[#dedbd8]">
                            <div className="h-full w-2/5 rounded-full bg-[#2563ff]" />
                        </div>

                        <div className="mt-8 flex items-center gap-3">
                            <div className="grid size-10 place-items-center rounded-full bg-[#2563ff] text-sm font-semibold text-white">
                                {initials(auth.user.name)}
                            </div>
                            <div className="min-w-0">
                                <div className="truncate text-sm font-medium">{auth.user.name}</div>
                                <div className="truncate text-xs text-[#6f6964]">{auth.user.email}</div>
                            </div>
                            <ChevronDown className="ml-auto size-4 text-[#6f6964]" />
                        </div>
                    </div>
                </aside>

                <main className="min-w-0 bg-white">
                    <div className="mx-auto max-w-5xl px-10 py-8">
                        <div>
                            <h1 className="text-2xl font-medium">Notifications</h1>
                            <p className="mt-1 text-sm text-[#7a746f]">
                                {currentWorkspace?.name ?? 'No workspace selected'} · {unreadNotificationCount} unread
                            </p>
                        </div>

                        {notifications.length === 0 ? (
                            <section className="mt-12 rounded-3xl border border-dashed border-[#d7d2ce] bg-[#fbfaf9] p-12 text-center">
                                <div className="mx-auto grid size-12 place-items-center rounded-xl border-2 border-dashed border-[#b8b2ac] text-[#8c8782]">
                                    <Bell className="size-6" />
                                </div>
                                <h2 className="mt-5 text-lg font-medium">No notifications yet</h2>
                                <p className="mt-2 text-sm text-[#6f6964]">
                                    Replies, assignments, priority changes, and status changes will appear here.
                                </p>
                            </section>
                        ) : (
                            <section className="mt-10 overflow-hidden rounded-3xl border border-[#e4e0dc] bg-white">
                                <div className="border-b border-[#ece8e4] px-6 py-4 text-sm font-semibold tracking-wide text-[#6f6964] uppercase">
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
                </main>
            </div>
        </div>
    );
}

function SidebarItem({
    icon: Icon,
    label,
    href,
    badge = 0,
    active = false,
}: {
    icon: typeof Home;
    label: string;
    href: string;
    badge?: number;
    active?: boolean;
}) {
    return (
        <Link href={href} className={`flex items-center gap-3 rounded-lg px-4 py-3 ${active ? 'bg-[#e9e7e5]' : 'text-[#4b4642] hover:bg-white'}`}>
            <Icon className="size-5" />
            <span>{label}</span>
            {badge > 0 && <span className="ml-auto rounded-full bg-[#2563ff] px-2 py-0.5 text-xs font-semibold text-white">{badge}</span>}
        </Link>
    );
}

function ProjectNav({ projects }: { projects: Project[] }) {
    return (
        <div className="mt-8">
            <div className="flex items-center justify-between text-xs font-semibold tracking-wide text-[#6f6964] uppercase">
                <span>Projects</span>
                <Link
                    href={route('dashboard') + '#new-project'}
                    className="grid size-7 place-items-center rounded-md hover:bg-white"
                    aria-label="Create project"
                >
                    +
                </Link>
            </div>

            {projects.length === 0 ? (
                <div className="mt-16 text-center text-[#6f6964]">
                    <div className="mx-auto grid size-10 place-items-center rounded-lg border-2 border-dashed border-[#b8b2ac]">
                        <Inbox className="size-5" />
                    </div>
                    <p className="mt-4 text-sm leading-6">
                        No projects found.
                        <br />
                        Click the + button above to create one.
                    </p>
                </div>
            ) : (
                <div className="mt-4 grid gap-1">
                    {projects.map((project) => (
                        <Link
                            key={project.id}
                            href={route('dashboard') + `#project-${project.id}`}
                            className="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-[#4b4642] hover:bg-white"
                        >
                            <span className="size-2 rounded-full" style={{ backgroundColor: project.color ?? '#2563ff' }} />
                            <span className="truncate">{project.name}</span>
                            <span className="ml-auto text-xs text-[#8c8782]">{project.canvasCount}</span>
                        </Link>
                    ))}
                </div>
            )}
        </div>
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
        <li className={`flex gap-4 px-6 py-5 ${notification.isRead ? 'bg-white' : 'bg-[#f6f9ff]'}`}>
            <div className="mt-0.5 grid size-10 shrink-0 place-items-center rounded-full bg-[#eef3ff] text-sm font-semibold text-[#2563ff]">
                {notification.actorName ? initials(notification.actorName) : 'CC'}
            </div>
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                    <span className="font-medium">{notification.actorName ?? 'System'}</span>
                    <span className="text-[#4b4642]">{notification.label}</span>
                    {notification.createdAt && <time className="text-sm text-[#8c8782]">{formatTime(notification.createdAt)}</time>}
                </div>
                {notificationDetail(notification) && <p className="mt-1 text-sm text-[#6f6964]">{notificationDetail(notification)}</p>}
                <div className="mt-3 flex flex-wrap gap-2">
                    {reviewHref && (
                        <Link href={reviewHref} className="rounded-full bg-[#eef3ff] px-3 py-1 text-xs font-medium text-[#2563ff]">
                            Open thread
                        </Link>
                    )}
                    {Object.entries(notification.properties).map(([key, value]) => (
                        <span key={key} className="rounded-full bg-[#f3f1ef] px-3 py-1 text-xs text-[#6f6964]">
                            {humanizeKey(key)}: {String(value)}
                        </span>
                    ))}
                </div>
            </div>
            {!notification.isRead && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={processing}
                    onClick={() => post(route('notifications.read', notification.id), { preserveScroll: true })}
                >
                    Mark read
                </Button>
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
