import { Button } from '@/components/ui/button';
import { CheckCircle2, Circle, LoaderCircle } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

type Reviewer = { key: string; name: string; email: string | null; status: string; lastSeenAt: string | null };
type Suggestion = { key: string; label: string; done: boolean; action: 'share' | 'links' | 'nudge' };
type ActivityItem = { id: string; label: string; actor: string; at: string | null };
type NextSteps = {
    summary: string;
    approvals?: { approved: number; total: number };
    reviewers: Reviewer[];
    suggestions: Suggestion[];
    activity: ActivityItem[];
};

/** Ask the review page to open the Share dialog (it listens for this event). */
export const OPEN_SHARE_EVENT = 'canvascue:open-share';

const STATUS_STYLE: Record<string, { label: string; className: string }> = {
    invited: { label: 'Invited', className: 'bg-[#f1f0ee] text-[#6b6661]' },
    opened: { label: 'Opened', className: 'bg-[#ECFDF8] text-[#115E59]' },
    commented: { label: 'Commented', className: 'bg-[#fff7ed] text-[#b45309]' },
    approved: { label: 'Approved', className: 'bg-[#ecfdf5] text-[#047857]' },
    changes_requested: { label: 'Changes requested', className: 'bg-[#fef2f2] text-[#b91c1c]' },
};

function relativeTime(iso: string | null): string {
    if (!iso) return '';
    const minutes = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${minutes}m ago`;
    const hours = Math.round(minutes / 60);
    if (hours < 24) return `${hours}h ago`;
    return new Date(iso).toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
}

/** Owner-facing summary of review progress, setup suggestions and recent activity for one canvas. */
export function NextStepsPanel({ canvasId, onShowLinkIssues }: { canvasId: string; onShowLinkIssues?: () => void }) {
    const [data, setData] = useState<NextSteps | null>(null);
    const [state, setState] = useState<'loading' | 'ready' | 'error'>('loading');
    const [nudge, setNudge] = useState<{ busy: boolean; message: string | null }>({ busy: false, message: null });

    async function sendNudge() {
        setNudge({ busy: true, message: null });
        try {
            const response = await fetch(route('canvases.review.nudge', canvasId), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
                },
            });
            const body = await response.json().catch(() => ({}));
            setNudge({ busy: false, message: body.message ?? (response.ok ? 'Reminder sent.' : 'The reminder could not be sent.') });
            if (response.ok) void load();
        } catch {
            setNudge({ busy: false, message: 'The reminder could not be sent.' });
        }
    }

    function runSuggestion(suggestion: Suggestion) {
        if (suggestion.action === 'nudge') void sendNudge();
        else if (suggestion.action === 'links') onShowLinkIssues?.();
        else window.dispatchEvent(new CustomEvent(OPEN_SHARE_EVENT));
    }

    const load = useCallback(async () => {
        setState('loading');
        try {
            const response = await fetch(route('canvases.review.next-steps', canvasId), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) throw new Error(String(response.status));
            setData((await response.json()) as NextSteps);
            setState('ready');
        } catch {
            setState('error');
        }
    }, [canvasId]);

    useEffect(() => {
        void load();
    }, [load]);

    if (state === 'loading' && !data) {
        return (
            <div className="flex flex-1 items-center justify-center gap-2 text-[13px] text-[#6b6661]" role="status">
                <LoaderCircle className="size-4 animate-spin" aria-hidden="true" /> Loading next steps…
            </div>
        );
    }

    if (state === 'error' || !data) {
        return (
            <div className="flex flex-1 flex-col items-center justify-center gap-2 px-6 text-center text-[13px] text-[#6b6661]" role="alert">
                Next steps could not be loaded.
                <Button type="button" size="sm" variant="outline" onClick={() => void load()}>
                    Try again
                </Button>
            </div>
        );
    }

    return (
        <div className="min-w-0 flex-1 overflow-y-auto">
            <div className="border-b border-[#e7e5e2] bg-white px-3 py-3">
                <p className="text-[13px] font-medium text-[#242424]">{data.summary}</p>
                {data.approvals && data.approvals.total > 0 && (
                    <p className="mt-0.5 text-[12px] text-[#6b6661]" data-testid="approval-tally">
                        {data.approvals.approved} of {data.approvals.total} {data.approvals.total === 1 ? 'approval' : 'approvals'} in.
                    </p>
                )}
            </div>

            <section className="border-b border-[#e7e5e2] px-3 py-3" aria-labelledby="next-steps-reviewers">
                <h3 id="next-steps-reviewers" className="mb-2 text-[11px] font-semibold tracking-wide text-[#6b6661] uppercase">
                    Reviewers
                </h3>
                {data.reviewers.length === 0 ? (
                    <p className="text-[13px] text-[#8a847e]">No reviewers yet. Use Share to invite people or create a link.</p>
                ) : (
                    <ul className="grid gap-2">
                        {data.reviewers.map((reviewer) => {
                            const style = STATUS_STYLE[reviewer.status] ?? STATUS_STYLE.invited;
                            return (
                                <li key={reviewer.key} className="flex min-w-0 items-center gap-2">
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-[13px] text-[#242424]">{reviewer.name}</span>
                                        {reviewer.email && reviewer.email !== reviewer.name && (
                                            <span className="block truncate text-[11px] text-[#8a847e]">{reviewer.email}</span>
                                        )}
                                    </span>
                                    <span className="shrink-0 text-right">
                                        <span className={`inline-block rounded-full px-2 py-0.5 text-[11px] font-medium ${style.className}`}>
                                            {style.label}
                                        </span>
                                        {reviewer.lastSeenAt && (
                                            <span className="block text-[11px] text-[#8a847e]">{relativeTime(reviewer.lastSeenAt)}</span>
                                        )}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </section>

            <section className="border-b border-[#e7e5e2] px-3 py-3" aria-labelledby="next-steps-suggestions">
                <h3 id="next-steps-suggestions" className="mb-2 text-[11px] font-semibold tracking-wide text-[#6b6661] uppercase">
                    Suggested actions
                </h3>
                <ul className="grid gap-1.5">
                    {data.suggestions.map((suggestion) => (
                        <li key={suggestion.key} className="flex items-center gap-2 text-[13px]">
                            {suggestion.done ? (
                                <CheckCircle2 className="size-4 shrink-0 text-[#10b981]" aria-label="Done" />
                            ) : (
                                <Circle className="size-4 shrink-0 text-[#c4bfba]" aria-label="Not done" />
                            )}
                            {suggestion.done ? (
                                <span className="text-[#8a847e] line-through">{suggestion.label}</span>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => runSuggestion(suggestion)}
                                    disabled={suggestion.action === 'nudge' && nudge.busy}
                                    className="text-left text-[#0F766E] underline-offset-2 hover:underline disabled:opacity-60"
                                >
                                    {suggestion.label}
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
                {nudge.message && (
                    <p role="status" className="mt-2 text-[12px] text-[#242424]">
                        {nudge.message}
                    </p>
                )}
                <p className="mt-2 text-[11px] text-[#8a847e]">Deadlines, reminders and passwords are set from Share.</p>
            </section>

            <section className="px-3 py-3" aria-labelledby="next-steps-activity">
                <h3 id="next-steps-activity" className="mb-2 text-[11px] font-semibold tracking-wide text-[#6b6661] uppercase">
                    Activity
                </h3>
                {data.activity.length === 0 ? (
                    <p className="text-[13px] text-[#8a847e]">No activity yet.</p>
                ) : (
                    <ol className="grid gap-2">
                        {data.activity.map((item) => (
                            <li key={item.id} className="text-[12px] leading-snug">
                                <span className="font-medium text-[#242424]">{item.actor}</span>{' '}
                                <span className="text-[#4b4642]">{item.label.charAt(0).toLowerCase() + item.label.slice(1)}</span>
                                <span className="block text-[11px] text-[#8a847e]">{relativeTime(item.at)}</span>
                            </li>
                        ))}
                    </ol>
                )}
            </section>
        </div>
    );
}
