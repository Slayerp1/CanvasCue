import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { type Activity, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ExternalLink, SquareDashed } from 'lucide-react';

export default function ActivityPage() {
    const { currentWorkspace, activities = [], activityCount = 0 } = usePage<SharedData>().props;

    return (
        <AppSidebarShell activePage="activity">
            <Head title="New activity" />

            <div className="mx-auto max-w-5xl px-8 py-8">
                <div>
                    <h1 className="text-[22px] font-semibold text-[#111]">{activities.length === 0 ? 'No new activity' : 'New activity'}</h1>
                    {activities.length > 0 && (
                        <p className="mt-1 text-[14px] text-[#8c8782]">
                            {currentWorkspace?.name ?? 'No workspace selected'} · {activityCount} recorded events
                        </p>
                    )}
                </div>

                {activities.length === 0 ? (
                    <section className="flex min-h-[58vh] items-center justify-center text-center">
                        <div className="flex flex-col items-center">
                            <SquareDashed className="size-10 text-[#c2bcba]" strokeWidth={1.25} />
                            <p className="mt-4 text-[15px] font-medium text-[#4b4642]">No canvases found.</p>
                        </div>
                    </section>
                ) : (
                    <section className="mt-8 overflow-hidden rounded-2xl border border-[#e4e0dc] bg-white">
                        <div className="border-b border-[#ece8e4] px-6 py-4 text-[11px] font-bold tracking-widest text-[#8c8782] uppercase">
                            Latest workspace activity
                        </div>
                        <ol className="divide-y divide-[#ece8e4]">
                            {activities.map((activity) => (
                                <ActivityRow key={activity.id} activity={activity} />
                            ))}
                        </ol>
                    </section>
                )}
            </div>
        </AppSidebarShell>
    );
}

function ActivityRow({ activity }: { activity: Activity }) {
    const detail = activityDetails(activity);
    const actorName = activity.actor?.name ?? 'System';
    const hasContext = !!activity.context;

    let targetLink = null;
    if (hasContext && activity.context?.canvas_public_id) {
        const url = route('canvases.review', activity.context.canvas_public_id);
        const threadQs = activity.context.thread_public_id ? `?thread=${activity.context.thread_public_id}` : '';
        targetLink = `${url}${threadQs}`;
    }

    return (
        <li className="flex gap-4 px-6 py-4 transition-colors hover:bg-[#fbfaf9]">
            <div className="mt-0.5 grid size-10 shrink-0 place-items-center rounded-full bg-[#eef3ff] text-sm font-semibold text-[#2563ff]">
                {activity.actor ? initials(activity.actor.name) : 'CC'}
            </div>
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-baseline gap-x-1.5 gap-y-1 text-[14px]">
                    <span className="font-semibold text-[#111]">{actorName}</span>
                    <span className="text-[#4b4642]">{activity.label.toLowerCase()}</span>

                    {hasContext && (
                        <span className="text-[#4b4642]">
                            on <span className="font-medium text-[#111]">{activity.context?.canvas_title}</span>
                        </span>
                    )}

                    {hasContext && activity.context?.project_name && <span className="text-[#6f6964]">in {activity.context.project_name}</span>}

                    {activity.createdAt && <time className="ml-1 text-[13px] text-[#8c8782]">{formatTime(activity.createdAt)}</time>}
                </div>

                {detail && <p className="mt-1 text-[13px] text-[#6f6964]">{detail}</p>}

                {targetLink && (
                    <div className="mt-2.5">
                        <Link
                            href={targetLink}
                            className="inline-flex items-center gap-1.5 rounded-md border border-[#e4e0dc] bg-white px-2.5 py-1 text-[12px] font-medium text-[#4b4642] shadow-sm transition-colors hover:border-[#d7d2ce] hover:bg-[#fbfaf9] hover:text-[#111]"
                        >
                            <ExternalLink className="size-3.5" />
                            View thread
                        </Link>
                    </div>
                )}
            </div>
        </li>
    );
}

function activityDetails(activity: Activity) {
    if (activity.eventType === 'comment_thread.status_updated') {
        return `Status changed from ${activity.properties.previous_status ?? 'unknown'} to ${activity.properties.status ?? 'unknown'}.`;
    }

    if (activity.eventType === 'comment_thread.triage_updated') {
        return `Priority changed from ${activity.properties.previous_priority ?? 'unknown'} to ${activity.properties.priority ?? 'unknown'}.`;
    }

    return null;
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
