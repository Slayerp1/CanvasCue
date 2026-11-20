import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { router } from '@inertiajs/react';
import { ExternalLink, Link2Off, LoaderCircle, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

interface LinkIssue {
    id: string;
    pagePath: string;
    url: string;
    text: string | null;
    selector: string | null;
    statusCode: number | null;
    error: string | null;
}

interface LinkScanState {
    canManage: boolean;
    scan: {
        id: string;
        status: 'queued' | 'running' | 'done' | 'failed';
        error: string | null;
        pagesScanned: number;
        linksChecked: number;
        finishedAt: string | null;
    } | null;
    lastCompletedAt: string | null;
    issues: LinkIssue[];
}

async function request(url: string, method: 'GET' | 'POST', body?: unknown): Promise<LinkScanState & { threadId?: string }> {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const first = data.errors ? (Object.values(data.errors)[0] as string[])[0] : null;
        const fallback = response.status === 404 ? 'This link issue no longer exists. Rescan to refresh the list.' : 'Something went wrong.';
        const error = new Error(first || (response.status === 404 ? fallback : data.message) || fallback) as Error & { status?: number };
        error.status = response.status;
        throw error;
    }
    return data;
}

const problem = (issue: LinkIssue) =>
    issue.statusCode ? `HTTP ${issue.statusCode}${issue.statusCode === 404 ? ' · Not found' : ''}` : (issue.error ?? 'Unreachable');

/**
 * Sidebar footer of the broken-link scanner (members only, website canvases the server may load):
 * "Found N issues · Fix N broken links", a dialog to turn each into a pinned comment, and Rescan.
 */
export function LinkScanFooter({
    canvasId,
    onCommentCreated,
    openRequest = 0,
}: {
    canvasId: string;
    onCommentCreated: (threadId: string) => void;
    /** Changing this number opens the issues dialog (e.g. from Next steps). */
    openRequest?: number;
}) {
    const [state, setState] = useState<LinkScanState | null>(null);
    const [hidden, setHidden] = useState(false);
    const [open, setOpen] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const load = useCallback(async () => {
        try {
            setState(await request(route('canvases.link-scan.show', canvasId), 'GET'));
        } catch (exception) {
            if ((exception as { status?: number }).status === 404 || (exception as { status?: number }).status === 403) setHidden(true);
        }
    }, [canvasId]);

    useEffect(() => {
        void load();
    }, [load]);

    useEffect(() => {
        if (openRequest > 0) setOpen(true);
    }, [openRequest]);

    const running = state?.scan?.status === 'queued' || state?.scan?.status === 'running';
    useEffect(() => {
        if (!running) return;
        const timer = window.setInterval(() => void load(), 2500);
        return () => window.clearInterval(timer);
    }, [running, load]);

    async function scan() {
        setError(null);
        try {
            setState(await request(route('canvases.link-scan.store', canvasId), 'POST'));
        } catch (exception) {
            setError((exception as Error).message);
        }
    }

    if (hidden || state === null) return null;

    const count = state.issues.length;
    const failed = state.scan?.status === 'failed';

    return (
        <div
            className="flex min-h-10 items-center justify-between gap-2 border-t border-[#e7e5e2] bg-white px-3 py-2 text-[13px]"
            data-testid="link-scan-footer"
        >
            {running ? (
                <span className="flex items-center gap-2 text-[#6b6661]" role="status">
                    <LoaderCircle className="size-3.5 animate-spin" aria-hidden="true" /> Checking links…
                </span>
            ) : count > 0 ? (
                <>
                    <span className="flex items-center gap-1.5 text-[#b42318]">
                        <Link2Off className="size-3.5" aria-hidden="true" />
                        Found {count} {count === 1 ? 'issue' : 'issues'}
                    </span>
                    <Button type="button" size="sm" className="h-7 bg-[#0F766E] px-2.5 text-[13px] hover:bg-[#115E59]" onClick={() => setOpen(true)}>
                        Fix {count} broken {count === 1 ? 'link' : 'links'}
                    </Button>
                </>
            ) : (
                <>
                    <span className="text-[#6b6661]">
                        {failed
                            ? "Couldn't check this site's links."
                            : state.lastCompletedAt
                              ? `No broken links (${state.scan?.linksChecked ?? 0} checked)`
                              : 'Broken links'}
                    </span>
                    {state.canManage && (
                        <Button type="button" size="sm" variant="ghost" className="h-7 gap-1 px-2 text-[13px]" onClick={scan}>
                            <RefreshCw className="size-3.5" aria-hidden="true" />
                            {state.lastCompletedAt || failed ? 'Rescan' : 'Check links'}
                        </Button>
                    )}
                </>
            )}
            {error && (
                <span role="alert" className="sr-only">
                    {error}
                </span>
            )}
            <LinkIssuesDialog
                open={open}
                onOpenChange={setOpen}
                state={state}
                onState={setState}
                onRescan={scan}
                onCommentCreated={(threadId) => {
                    setOpen(false);
                    onCommentCreated(threadId);
                }}
            />
        </div>
    );
}

function LinkIssuesDialog({
    open,
    onOpenChange,
    state,
    onState,
    onRescan,
    onCommentCreated,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    state: LinkScanState;
    onState: (state: LinkScanState) => void;
    onRescan: () => void;
    onCommentCreated: (threadId: string) => void;
}) {
    const [drafts, setDrafts] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});

    async function act(issue: LinkIssue, kind: 'fix' | 'dismiss') {
        setBusy(issue.id);
        setErrors((current) => ({ ...current, [issue.id]: '' }));
        try {
            const suggested = (drafts[issue.id] ?? '').trim();
            const data = await request(
                route(kind === 'fix' ? 'link-issues.fix' : 'link-issues.dismiss', issue.id),
                'POST',
                kind === 'fix' ? { suggested_url: suggested || null } : undefined,
            );
            onState(data);
            if (kind === 'fix' && data.threadId) {
                const threadId = data.threadId;
                router.reload({ only: ['canvas'], onSuccess: () => onCommentCreated(threadId) });
            }
        } catch (exception) {
            setErrors((current) => ({ ...current, [issue.id]: (exception as Error).message }));
        } finally {
            setBusy(null);
        }
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Broken links</DialogTitle>
                    <DialogDescription>
                        Each fix adds a comment pinned to the link, so whoever updates the site sees what to change.
                    </DialogDescription>
                </DialogHeader>
                {state.issues.length === 0 ? (
                    <p className="text-[14px] text-[#4b4642]">All broken links are handled.</p>
                ) : (
                    <ul className="grid gap-3">
                        {state.issues.map((issue) => (
                            <li key={issue.id} className="grid gap-2 rounded-lg border border-[#e7e5e2] p-3 text-[13px]">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="font-medium text-[#242424]">{issue.text ?? 'Untitled link'}</p>
                                        <p className="truncate text-[#6b6661]" title={issue.url}>
                                            {issue.url}
                                        </p>
                                        <p className="text-[12px] text-[#6b6661]">
                                            On page <code>{issue.pagePath}</code>
                                        </p>
                                    </div>
                                    <span className="shrink-0 rounded-full bg-[#fdecea] px-2 py-0.5 text-[11px] font-medium text-[#b42318]">
                                        {problem(issue)}
                                    </span>
                                </div>
                                <label className="grid gap-1 text-[12px] font-medium text-[#3f3b37]">
                                    Correct URL (optional)
                                    <input
                                        type="url"
                                        value={drafts[issue.id] ?? ''}
                                        onChange={(event) => setDrafts((current) => ({ ...current, [issue.id]: event.target.value }))}
                                        placeholder="https://"
                                        className="h-8 rounded-md border border-[#c9c5c0] px-2 text-[13px] font-normal"
                                    />
                                </label>
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="h-7 bg-[#0F766E] text-[13px] hover:bg-[#115E59]"
                                        disabled={busy === issue.id}
                                        onClick={() => act(issue, 'fix')}
                                    >
                                        Add comment
                                    </Button>
                                    <Button type="button" size="sm" variant="outline" className="h-7 text-[13px]" asChild>
                                        <a href={issue.url} target="_blank" rel="noopener noreferrer">
                                            Visit link <ExternalLink className="size-3" aria-hidden="true" />
                                        </a>
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        className="h-7 text-[13px]"
                                        disabled={busy === issue.id}
                                        onClick={() => act(issue, 'dismiss')}
                                    >
                                        Ignore
                                    </Button>
                                </div>
                                {errors[issue.id] && (
                                    <p role="alert" className="text-[12px] text-red-700">
                                        {errors[issue.id]}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                {state.canManage && (
                    <div className="flex items-center justify-between text-[12px] text-[#6b6661]">
                        <span>
                            {state.lastCompletedAt
                                ? `Last checked ${new Date(state.lastCompletedAt).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })}`
                                : ''}
                        </span>
                        <Button type="button" size="sm" variant="ghost" className="h-7 gap-1 text-[13px]" onClick={onRescan}>
                            <RefreshCw className="size-3.5" aria-hidden="true" /> Rescan
                        </Button>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
