import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export interface WebhookItem {
    id: string;
    url: string;
    events: string[];
    includeTeamOnly: boolean;
    active: boolean;
    consecutiveFailures: number;
    lastDeliveryAt: string | null;
}

interface Delivery {
    id: string;
    event: string;
    status: 'pending' | 'succeeded' | 'failed';
    responseStatus: number | null;
    error: string | null;
    attempts: number;
    durationMs: number | null;
    createdAt: string | null;
}

function csrf() {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

async function call(url: string, method: string, body?: unknown) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const first = data.errors ? (Object.values(data.errors)[0] as string[])[0] : null;
        throw new Error(first || data.message || 'Something went wrong.');
    }
    return data;
}

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : 'Never');

/** Outgoing webhooks for the current workspace (owners and admins). */
export function WebhooksSection({
    workspaceId,
    workspaceName,
    items,
    events,
    hideHeading = false,
}: {
    workspaceId: string;
    workspaceName: string;
    items: WebhookItem[];
    events: Record<string, string>;
    /** The Integrations page shows the title and description in its left column instead. */
    hideHeading?: boolean;
}) {
    const [url, setUrl] = useState('');
    const [selected, setSelected] = useState<string[]>(['comment.created', 'comment.status_changed']);
    const [teamOnly, setTeamOnly] = useState(false);
    const [secret, setSecret] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [log, setLog] = useState<Record<string, Delivery[] | undefined>>({});
    const [notice, setNotice] = useState<Record<string, string>>({});

    async function create(event: React.FormEvent) {
        event.preventDefault();
        setBusy(true);
        setError(null);
        try {
            const data = await call(route('webhooks.store', workspaceId), 'POST', { url: url.trim(), events: selected, include_team_only: teamOnly });
            setSecret(data.secret);
            setUrl('');
            router.reload({ only: ['webhooks'] });
        } catch (exception) {
            setError((exception as Error).message);
        } finally {
            setBusy(false);
        }
    }

    async function act(id: string, run: () => Promise<unknown>) {
        try {
            await run();
            router.reload({ only: ['webhooks'] });
        } catch (exception) {
            setNotice((current) => ({ ...current, [id]: (exception as Error).message }));
        }
    }

    async function loadLog(id: string) {
        const { deliveries } = await call(route('webhooks.deliveries', id), 'GET');
        setLog((current) => ({ ...current, [id]: deliveries }));
    }

    async function test(id: string) {
        setNotice((current) => ({ ...current, [id]: 'Sending…' }));
        try {
            const { delivery } = await call(route('webhooks.test', id), 'POST');
            setNotice((current) => ({
                ...current,
                [id]: delivery.status === 'succeeded' ? `Test delivered (HTTP ${delivery.responseStatus}).` : `Test failed: ${delivery.error}`,
            }));
            await loadLog(id);
        } catch (exception) {
            setNotice((current) => ({ ...current, [id]: (exception as Error).message }));
        }
    }

    return (
        <section className="space-y-4" aria-labelledby="webhooks-heading">
            <h3 id="webhooks-heading" className="sr-only">
                Webhooks
            </h3>
            {!hideHeading && (
                <HeadingSmall
                    title="Webhooks"
                    description={`Send ${workspaceName} events (new comments, replies, status changes, approvals) to your own tools, Zapier, Make or Slack workflows.`}
                />
            )}

            <form onSubmit={create} className="grid min-w-0 gap-3 rounded-lg border p-4">
                <label className="grid gap-1 text-[13px] font-medium text-[#242424]">
                    Endpoint URL (HTTPS)
                    <input
                        value={url}
                        onChange={(event) => setUrl(event.target.value)}
                        placeholder="https://hooks.example.com/canvascue"
                        className="h-9 w-full min-w-0 rounded-md border border-[#c9c5c0] px-2.5 text-[14px] font-normal"
                        required
                    />
                </label>
                <fieldset className="grid gap-1.5">
                    <legend className="mb-1 text-[13px] font-medium text-[#242424]">Events</legend>
                    <div className="grid gap-1.5 2xl:grid-cols-2">
                        {Object.entries(events).map(([value, label]) => (
                            <label key={value} className="flex items-start gap-2 text-[13px] text-[#3f3b37]">
                                <input
                                    type="checkbox"
                                    className="mt-0.5 size-4 shrink-0 accent-[#0F766E]"
                                    checked={selected.includes(value)}
                                    onChange={(event) =>
                                        setSelected((current) =>
                                            event.target.checked ? [...current, value] : current.filter((item) => item !== value),
                                        )
                                    }
                                />
                                <span className="flex min-w-0 flex-wrap items-baseline gap-x-1.5">
                                    <span>{label}</span>
                                    <code className="text-[11px] break-all text-[#6b6661]">{value}</code>
                                </span>
                            </label>
                        ))}
                    </div>
                </fieldset>
                <label className="flex items-center gap-2 text-[13px] text-[#3f3b37]">
                    <input
                        type="checkbox"
                        className="size-4 accent-[#0F766E]"
                        checked={teamOnly}
                        onChange={(event) => setTeamOnly(event.target.checked)}
                    />
                    Include team-only comments (off by default)
                </label>
                <div>
                    <Button type="submit" disabled={busy || selected.length === 0} className="bg-[#0F766E] hover:bg-[#115E59]">
                        Add webhook
                    </Button>
                </div>
                {error && (
                    <p role="alert" className="text-[13px] text-red-600">
                        {error}
                    </p>
                )}
                {secret && (
                    <div role="status" className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-[13px] text-amber-950">
                        <p className="font-medium">Signing secret (shown once):</p>
                        <code data-testid="webhook-secret" className="mt-1 block truncate rounded bg-white px-2 py-1.5 font-mono text-[12px]">
                            {secret}
                        </code>
                        <p className="mt-2">
                            Each request carries <code>X-CanvasCue-Signature: t=…,v1=…</code>. Verify it with HMAC-SHA256 of{' '}
                            <code>t + "." + raw body</code> using this secret.
                        </p>
                    </div>
                )}
            </form>

            {items.length === 0 ? (
                <p className="text-[13px] text-[#6b6661]">No webhooks yet.</p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {items.map((hook) => (
                        <li key={hook.id} className="grid gap-2 px-3 py-3 text-[13px]">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="min-w-0">
                                    <span className="block truncate font-medium text-[#242424]">{hook.url}</span>
                                    <span className="text-[#6b6661]">
                                        {hook.active ? 'Active' : hook.consecutiveFailures > 0 ? 'Paused after repeated failures' : 'Paused'} · Last
                                        delivery {when(hook.lastDeliveryAt)}
                                        {hook.includeTeamOnly ? ' · includes team-only comments' : ''}
                                    </span>
                                </span>
                                <span className="flex flex-wrap gap-1.5">
                                    <Button type="button" size="sm" variant="outline" onClick={() => test(hook.id)}>
                                        Send test
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            log[hook.id] ? setLog((current) => ({ ...current, [hook.id]: undefined })) : loadLog(hook.id)
                                        }
                                    >
                                        {log[hook.id] ? 'Hide deliveries' : 'Deliveries'}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => act(hook.id, () => call(route('webhooks.update', hook.id), 'PATCH', { active: !hook.active }))}
                                    >
                                        {hook.active ? 'Pause' : 'Resume'}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => act(hook.id, () => call(route('webhooks.destroy', hook.id), 'DELETE'))}
                                    >
                                        Delete
                                    </Button>
                                </span>
                            </div>
                            <div className="flex flex-wrap gap-1">
                                {hook.events.map((name) => (
                                    <span key={name} className="rounded-full bg-[#f3f2f0] px-2 py-0.5 text-[11px] text-[#3f3b37]">
                                        {events[name] ?? name}
                                    </span>
                                ))}
                            </div>
                            {notice[hook.id] && (
                                <p role="status" className="text-[12px] text-[#3f3b37]">
                                    {notice[hook.id]}
                                </p>
                            )}
                            {log[hook.id] && (
                                <ol className="grid gap-1 rounded-md bg-[#fafaf9] p-2 text-[12px]" aria-label="Recent deliveries">
                                    {log[hook.id]!.length === 0 && <li className="text-[#8a847e]">No deliveries yet.</li>}
                                    {log[hook.id]!.map((delivery) => (
                                        <li key={delivery.id} className="flex flex-wrap justify-between gap-2">
                                            <span>
                                                <span
                                                    className={
                                                        delivery.status === 'succeeded'
                                                            ? 'text-emerald-700'
                                                            : delivery.status === 'failed'
                                                              ? 'text-red-700'
                                                              : 'text-[#6b6661]'
                                                    }
                                                >
                                                    {delivery.status}
                                                </span>{' '}
                                                {delivery.event}
                                                {delivery.responseStatus ? ` · HTTP ${delivery.responseStatus}` : ''}
                                                {delivery.error ? ` · ${delivery.error}` : ''}
                                            </span>
                                            <span className="text-[#8a847e]">{when(delivery.createdAt)}</span>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
