import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { ExportDialog } from '@/components/review/export-dialog';
import { Button } from '@/components/ui/button';
import { type ReviewAssignee, type ReviewThreadStatus } from '@/types';
import { router } from '@inertiajs/react';
import { Download, Send, X } from 'lucide-react';
import { createContext, useContext, useEffect, useState } from 'react';

/** Selection mode for the comment list: cards show checkboxes and clicking toggles instead of opening. */
type BulkSelection = { active: boolean; selected: ReadonlySet<string>; toggle: (id: string) => void };

export const BulkSelectionContext = createContext<BulkSelection>({ active: false, selected: new Set(), toggle: () => undefined });

export function useBulkSelection() {
    return useContext(BulkSelectionContext);
}

const STATUS_LABELS: Record<ReviewThreadStatus, string> = {
    open: 'Active',
    in_progress: 'In Progress',
    in_review: 'In Review',
    resolved: 'Resolved',
};

type BulkResult = { updated: number; skipped: number; notAllowed: number; invalidTransition: number };

async function sendBulk(canvasId: string, body: Record<string, unknown>): Promise<BulkResult> {
    const response = await fetch(route('canvases.review.comment-threads.bulk', canvasId), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
        },
        body: JSON.stringify(body),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const firstError = data.errors ? (Object.values(data.errors)[0] as string[] | undefined)?.[0] : null;
        throw new Error(firstError || data.message || 'The changes could not be saved.');
    }
    return data as BulkResult;
}

function describe(result: BulkResult): string {
    const parts = [`${result.updated} updated`];
    if (result.notAllowed) parts.push(`${result.notAllowed} you can't edit`);
    if (result.invalidTransition) parts.push(`${result.invalidTransition} can't move to that status directly`);
    const other = result.skipped - result.notAllowed - result.invalidTransition;
    if (other > 0) parts.push(`${other} not found`);
    return parts.join(' · ');
}

/**
 * Bulk actions for the selected comments: change status, assign, change visibility, or delete.
 * Status, assignee and visibility apply together on "Apply"; delete asks for confirmation.
 */
export function BulkActionsPanel({
    canvasId,
    selectedIds,
    visibleIds,
    assignees,
    onSelectAll,
    onClear,
    onClose,
}: {
    canvasId: string;
    selectedIds: string[];
    visibleIds: string[];
    assignees: ReviewAssignee[];
    onSelectAll: () => void;
    onClear: () => void;
    onClose: () => void;
}) {
    const [status, setStatus] = useState<ReviewThreadStatus | ''>('');
    const [assignee, setAssignee] = useState<string>('');
    const [visibility, setVisibility] = useState<'' | 'public' | 'team'>('');
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<{ text: string; error: boolean } | null>(null);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [exportOpen, setExportOpen] = useState(false);

    const count = selectedIds.length;
    const hasChanges = status !== '' || assignee !== '' || visibility !== '';

    async function run(steps: Array<Record<string, unknown>>) {
        setBusy(true);
        setMessage(null);
        try {
            const results: BulkResult[] = [];
            for (const step of steps) results.push(await sendBulk(canvasId, { thread_ids: selectedIds, ...step }));
            // With several changes, report the step that touched the fewest comments (the most informative).
            const worst = results.reduce((a, b) => (b.updated < a.updated ? b : a));
            setMessage({ text: describe(worst), error: false });
            setStatus('');
            setAssignee('');
            setVisibility('');
            onClear();
            router.reload({ only: ['canvas'] });
        } catch (error) {
            setMessage({ text: (error as Error).message, error: true });
        } finally {
            setBusy(false);
        }
    }

    function apply() {
        const steps: Array<Record<string, unknown>> = [];
        if (status) steps.push({ action: 'status', status });
        if (assignee) steps.push({ action: 'assign', assignee_id: assignee === 'none' ? null : assignee });
        if (visibility) steps.push({ action: 'visibility', visibility });
        if (steps.length) void run(steps);
    }

    return (
        <section aria-label="Bulk actions" className="mx-2 mt-2 rounded-lg border border-[#d9e9e5] bg-[#f6fbfa] p-3 text-[13px]">
            <div className="flex items-center justify-between gap-2">
                <span className="font-semibold text-[#242424]" aria-live="polite">
                    {count} {count === 1 ? 'comment' : 'comments'} selected
                </span>
                <button type="button" onClick={onClose} aria-label="Exit selection mode" className="rounded p-0.5 text-[#6b6661] hover:bg-[#e9f3f1]">
                    <X className="size-4" />
                </button>
            </div>
            <div className="mt-1 flex gap-3 text-[12px]">
                <button
                    type="button"
                    className="font-medium text-[#0F766E] hover:underline disabled:opacity-50"
                    disabled={visibleIds.length === 0}
                    onClick={onSelectAll}
                >
                    Select all ({visibleIds.length})
                </button>
                {count > 0 && (
                    <button type="button" className="font-medium text-[#6b6661] hover:underline" onClick={onClear}>
                        Clear
                    </button>
                )}
            </div>

            <div className="mt-3 grid gap-2">
                <label className="grid gap-1 text-[11px] font-semibold tracking-wide text-[#6b6661] uppercase">
                    Change status to
                    <select
                        value={status}
                        onChange={(event) => setStatus(event.target.value as ReviewThreadStatus | '')}
                        className="h-8 rounded-md border border-[#e2e0dd] bg-white px-1.5 text-[13px] font-normal tracking-normal text-[#242424] normal-case"
                    >
                        <option value="">Keep current status</option>
                        {(Object.keys(STATUS_LABELS) as ReviewThreadStatus[]).map((value) => (
                            <option key={value} value={value}>
                                {STATUS_LABELS[value]}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="grid gap-1 text-[11px] font-semibold tracking-wide text-[#6b6661] uppercase">
                    Assign to
                    <select
                        value={assignee}
                        onChange={(event) => setAssignee(event.target.value)}
                        className="h-8 rounded-md border border-[#e2e0dd] bg-white px-1.5 text-[13px] font-normal tracking-normal text-[#242424] normal-case"
                    >
                        <option value="">Keep current assignee</option>
                        <option value="none">Unassigned</option>
                        {assignees.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.name}
                            </option>
                        ))}
                    </select>
                </label>
                <fieldset className="grid gap-1">
                    <legend className="mb-1 text-[11px] font-semibold tracking-wide text-[#6b6661] uppercase">Visibility</legend>
                    <div className="flex flex-wrap gap-3">
                        {(
                            [
                                ['', 'Keep'],
                                ['public', 'Everyone'],
                                ['team', 'Team only'],
                            ] as const
                        ).map(([value, label]) => (
                            <label key={label} className="flex items-center gap-1.5 text-[13px] text-[#3f3b37]">
                                <input type="radio" name="bulk-visibility" checked={visibility === value} onChange={() => setVisibility(value)} />
                                {label}
                            </label>
                        ))}
                    </div>
                </fieldset>
            </div>

            <div className="mt-3 flex items-center justify-between gap-2">
                <Button
                    type="button"
                    size="sm"
                    disabled={busy || count === 0 || !hasChanges}
                    onClick={apply}
                    className="h-8 bg-[#0F766E] px-3 text-white hover:bg-[#115E59]"
                >
                    {busy ? 'Saving…' : 'Apply'}
                </Button>
                <button
                    type="button"
                    disabled={busy || count === 0}
                    onClick={() => setConfirmDelete(true)}
                    className="text-[12px] font-medium text-red-700 hover:underline disabled:opacity-40"
                >
                    Delete {count > 0 ? count : ''} {count === 1 ? 'comment' : 'comments'}
                </button>
            </div>

            <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-[#d9e9e5] pt-3">
                <button
                    type="button"
                    disabled={count === 0}
                    onClick={() => setExportOpen(true)}
                    className="inline-flex h-8 items-center gap-1.5 rounded-md border border-[#e2e0dd] bg-white px-2.5 text-[12px] font-medium text-[#242424] hover:bg-[#f5f4f2] disabled:opacity-40"
                >
                    <Download className="size-3.5" /> Export…
                </button>
                <SendToWebhook canvasId={canvasId} selectedIds={selectedIds} onResult={setMessage} />
            </div>

            {message && (
                <p role={message.error ? 'alert' : 'status'} className={`mt-2 text-[12px] ${message.error ? 'text-red-700' : 'text-[#3f3b37]'}`}>
                    {message.text}
                </p>
            )}

            <ExportDialog canvasId={canvasId} open={exportOpen} onOpenChange={setExportOpen} selectedIds={selectedIds} />

            <ConfirmationDialog
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
                title={`Delete ${count} ${count === 1 ? 'comment' : 'comments'}?`}
                description="They disappear from this canvas for everyone, including their replies. CanvasCue keeps them in the activity history."
                confirmLabel="Delete"
                loading={busy}
                onConfirm={() => {
                    setConfirmDelete(false);
                    void run([{ action: 'delete' }]);
                }}
            />
        </section>
    );
}

type WebhookTarget = { id: string; host: string; includesTeamOnly: boolean };

/** Posts the selected comments to one of the workspace's webhooks (a `comments.exported` event). */
function SendToWebhook({
    canvasId,
    selectedIds,
    onResult,
}: {
    canvasId: string;
    selectedIds: string[];
    onResult: (message: { text: string; error: boolean }) => void;
}) {
    const [targets, setTargets] = useState<WebhookTarget[] | null>(null);
    const [open, setOpen] = useState(false);
    const [target, setTarget] = useState('');
    const [sending, setSending] = useState(false);

    useEffect(() => {
        if (!open || targets !== null) return;
        fetch(route('canvases.webhook-targets.index', canvasId), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : { webhooks: [] }))
            .then((data) => {
                const list: WebhookTarget[] = data.webhooks ?? [];
                setTargets(list);
                setTarget(list[0]?.id ?? '');
            })
            .catch(() => setTargets([]));
    }, [open, targets, canvasId]);

    async function send() {
        setSending(true);
        try {
            const response = await fetch(route('canvases.review.comment-threads.send-to-webhook', canvasId), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
                },
                body: JSON.stringify({ webhook_id: target, thread_ids: selectedIds }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || 'The comments could not be sent.');
            onResult({ text: data.message ?? 'Sent.', error: false });
            setOpen(false);
        } catch (error) {
            onResult({ text: (error as Error).message, error: true });
        } finally {
            setSending(false);
        }
    }

    if (!open) {
        return (
            <button
                type="button"
                disabled={selectedIds.length === 0}
                onClick={() => setOpen(true)}
                className="inline-flex h-8 items-center gap-1.5 rounded-md border border-[#e2e0dd] bg-white px-2.5 text-[12px] font-medium text-[#242424] hover:bg-[#f5f4f2] disabled:opacity-40"
            >
                <Send className="size-3.5" /> Send to webhook
            </button>
        );
    }

    return (
        <div className="grid w-full gap-1.5" data-testid="send-to-webhook">
            {targets === null ? (
                <p className="text-[12px] text-[#6b6661]">Loading webhooks…</p>
            ) : targets.length === 0 ? (
                <p className="text-[12px] text-[#6b6661]">No webhooks yet. A workspace admin can add one in Settings → Integrations.</p>
            ) : (
                <div className="flex items-center gap-2">
                    <select
                        aria-label="Webhook"
                        value={target}
                        onChange={(event) => setTarget(event.target.value)}
                        className="h-8 min-w-0 flex-1 rounded-md border border-[#e2e0dd] bg-white px-1.5 text-[13px]"
                    >
                        {targets.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.host}
                                {item.includesTeamOnly ? '' : ' (public comments only)'}
                            </option>
                        ))}
                    </select>
                    <Button
                        type="button"
                        size="sm"
                        disabled={sending || !target || selectedIds.length === 0}
                        onClick={send}
                        className="h-8 bg-[#0F766E] px-3 text-white hover:bg-[#115E59]"
                    >
                        {sending ? 'Sending…' : `Send ${selectedIds.length}`}
                    </Button>
                </div>
            )}
            <button type="button" onClick={() => setOpen(false)} className="justify-self-start text-[12px] text-[#6b6661] hover:underline">
                Cancel
            </button>
        </div>
    );
}
