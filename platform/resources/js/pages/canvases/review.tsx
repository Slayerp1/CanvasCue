import { Button } from '@/components/ui/button';
import { type CanvasReview, type ReviewTargetBridgeState, type ViewportPreset } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, MessageSquare, MousePointer2, RefreshCw } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

interface CanvasReviewProps {
    canvas: CanvasReview;
}

type ReviewMode = 'browse' | 'comment';
type FixtureRefreshForm = {
    target_url?: string;
};
type BridgeMessage = {
    channel?: unknown;
    version?: unknown;
    type?: unknown;
    payload?: unknown;
};
type BridgePayload = {
    href?: unknown;
    path?: unknown;
    title?: unknown;
    viewport?: unknown;
    scroll?: unknown;
};
type BridgeEventType = NonNullable<ReviewTargetBridgeState['type']>;

export default function CanvasReviewPage({ canvas }: CanvasReviewProps) {
    const [mode, setMode] = useState<ReviewMode>(canvas.review.mode);
    const [viewport, setViewport] = useState<ViewportPreset>(
        canvas.review.viewportPresets.find((preset) => preset.id === canvas.review.viewport) ?? canvas.review.viewportPresets[0],
    );
    const fixtureRefreshForm = useForm<FixtureRefreshForm>({});
    const [bridgeState, setBridgeState] = useState<ReviewTargetBridgeState>(() => initialBridgeState(canvas.review.target.iframe.src));

    const frameStyle = useMemo(
        () => ({
            width: `${viewport.width}px`,
            height: `${viewport.height}px`,
            maxWidth: '100%',
        }),
        [viewport],
    );
    const iframeStateLabel = canvas.review.target.iframe.state.replace('_', ' ');
    const canShowFixtureIframe = mode === 'browse' && canvas.review.target.iframe.canAttempt && canvas.review.target.iframe.src !== null;

    useEffect(() => {
        const expectedOrigin = expectedFixtureOrigin(canvas.review.target.iframe.src);

        if (!expectedOrigin) {
            setBridgeState(initialBridgeState(canvas.review.target.iframe.src));
            return;
        }

        setBridgeState({
            status: 'waiting',
            type: null,
            path: null,
            title: null,
            viewport: null,
            scroll: null,
            message: 'Waiting for a local fixture bridge message.',
        });

        function handleMessage(event: MessageEvent<BridgeMessage>) {
            if (event.origin !== expectedOrigin) {
                setBridgeState((current) => ({
                    ...current,
                    status: 'ignored',
                    message: 'Ignored a bridge message from an unexpected origin.',
                }));
                return;
            }

            const parsed = parseBridgeMessage(event.data);

            if (!parsed) {
                setBridgeState((current) => ({
                    ...current,
                    status: 'ignored',
                    message: 'Ignored an invalid bridge message.',
                }));
                return;
            }

            setBridgeState({
                status: 'connected',
                type: parsed.type,
                path: parsed.path,
                title: parsed.title,
                viewport: parsed.viewport,
                scroll: parsed.scroll,
                message: 'Local fixture bridge is reporting target state.',
            });
        }

        window.addEventListener('message', handleMessage);

        return () => window.removeEventListener('message', handleMessage);
    }, [canvas.review.target.iframe.src]);

    return (
        <div className="bg-background text-foreground flex min-h-screen flex-col">
            <Head title={`Review ${canvas.title}`} />

            <header className="border-sidebar-border/70 flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
                <div className="min-w-0">
                    <div className="text-muted-foreground truncate text-xs">
                        {canvas.workspace.name} / {canvas.project.name}
                    </div>
                    <h1 className="truncate text-base font-semibold">{canvas.title}</h1>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {canvas.review.capabilities.refreshFixtureIframe && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={fixtureRefreshForm.processing}
                            onClick={() =>
                                fixtureRefreshForm.post(route('canvases.review.fixture-iframe.refresh', canvas.id), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            {fixtureRefreshForm.processing ? <LoaderCircle className="size-4 animate-spin" /> : <RefreshCw className="size-4" />}
                            Refresh fixture iframe
                        </Button>
                    )}
                    <Button asChild variant="outline" size="sm">
                        <Link href={route('canvases.show', canvas.id)}>Canvas details</Link>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <Link href={route('dashboard')}>Dashboard</Link>
                    </Button>
                </div>
            </header>

            <main className="grid min-h-0 flex-1 lg:grid-cols-[minmax(0,1fr)_360px]">
                <section className="bg-muted/30 flex min-w-0 flex-col">
                    <div className="border-sidebar-border/70 bg-background flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
                        <div className="flex flex-wrap gap-2">
                            {canvas.review.viewportPresets.map((preset) => (
                                <Button
                                    key={preset.id}
                                    type="button"
                                    size="sm"
                                    variant={viewport.id === preset.id ? 'default' : 'outline'}
                                    onClick={() => setViewport(preset)}
                                >
                                    {preset.label}
                                    <span className="text-xs opacity-70">
                                        {preset.width}×{preset.height}
                                    </span>
                                </Button>
                            ))}
                        </div>
                        <div className="text-muted-foreground text-sm">
                            Target status: <span className="font-medium uppercase">{canvas.review.target.status}</span>
                        </div>
                    </div>

                    <div className="flex flex-1 overflow-auto p-4">
                        <div className="bg-background mx-auto rounded-xl border shadow-sm" style={frameStyle}>
                            <div className="flex h-full flex-col">
                                <div className="border-sidebar-border/70 flex items-center justify-between gap-3 border-b px-4 py-2 text-sm">
                                    <div className="min-w-0 truncate">
                                        <span className="text-muted-foreground">Target:</span>{' '}
                                        <span className="break-all">{canvas.review.target.finalUrl ?? canvas.normalizedUrl}</span>
                                    </div>
                                    <div className="rounded-full border px-2 py-1 text-xs capitalize">{mode} mode</div>
                                </div>

                                <div className="relative grid flex-1 place-items-center overflow-hidden p-8 text-center">
                                    {canShowFixtureIframe ? (
                                        <iframe
                                            title={`${canvas.title} fixture preview`}
                                            src={canvas.review.target.iframe.src ?? undefined}
                                            sandbox={canvas.review.target.iframe.sandbox.join(' ')}
                                            referrerPolicy="no-referrer"
                                            className="absolute inset-0 h-full w-full border-0 bg-white"
                                        />
                                    ) : (
                                        <div className="max-w-lg">
                                            <div className="mx-auto grid size-12 place-items-center rounded-full border">
                                                {mode === 'browse' ? <MousePointer2 className="size-5" /> : <MessageSquare className="size-5" />}
                                            </div>
                                            <h2 className="mt-4 text-xl font-semibold">Review surface shell</h2>
                                            <p className="text-muted-foreground mt-2 text-sm">
                                                Direct iframe/proxy loading is intentionally disabled in this slice. The next Phase 3 work will add
                                                compatibility detection and a target bridge after fixture coverage is in place.
                                            </p>
                                            <div className="mt-4 rounded-lg border p-4 text-left text-sm">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <div className="font-medium">Direct iframe compatibility</div>
                                                    <span className={iframeBadgeClass(canvas.review.target.iframe.state)}>{iframeStateLabel}</span>
                                                </div>
                                                <p className="text-muted-foreground mt-1">{canvas.review.target.iframe.safeMessage}</p>
                                                <div className="text-muted-foreground mt-3 grid gap-1 text-xs">
                                                    <div>
                                                        Can attempt:{' '}
                                                        <span className="font-medium">
                                                            {canvas.review.target.iframe.canAttempt ? 'Yes, local fixture only' : 'No'}
                                                        </span>
                                                    </div>
                                                    <div>
                                                        Reason: <span className="font-medium">{canvas.review.target.iframe.reason}</span>
                                                    </div>
                                                    <div>
                                                        Sandbox draft:{' '}
                                                        <span className="font-medium">{canvas.review.target.iframe.sandbox.join(' ')}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            {fixtureRefreshForm.errors.target_url && (
                                                <p className="mt-3 rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-800 dark:bg-red-950/30 dark:text-red-100">
                                                    {fixtureRefreshForm.errors.target_url}
                                                </p>
                                            )}
                                            {canvas.review.target.iframe.state === 'candidate' && (
                                                <p className="text-muted-foreground mt-3 rounded-md border border-amber-300/70 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100">
                                                    Candidate means response headers do not block iframe loading. Browser-level iframe loading remains
                                                    gated to local fixtures until route observation and bridge tests exist.
                                                </p>
                                            )}
                                            {canvas.review.target.message && (
                                                <p className="text-muted-foreground mt-3 rounded-md border p-3 text-sm">
                                                    {canvas.review.target.message}
                                                </p>
                                            )}
                                        </div>
                                    )}

                                    {mode === 'comment' && (
                                        <div className="border-primary/50 bg-primary/5 pointer-events-none absolute inset-0 rounded-b-xl border-2 border-dashed">
                                            <div className="bg-primary text-primary-foreground absolute top-4 left-4 rounded-full px-3 py-1 text-xs font-medium">
                                                Comment overlay intercepting clicks
                                            </div>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <aside className="border-sidebar-border/70 bg-background border-t p-4 lg:border-t-0 lg:border-l">
                    <div className="flex items-center justify-between gap-3">
                        <div>
                            <h2 className="font-semibold">Comments</h2>
                            <p className="text-muted-foreground text-sm">{canvas.review.counts.totalThreads} threads</p>
                        </div>
                        <div className="flex rounded-lg border p-1">
                            <Button type="button" size="sm" variant={mode === 'browse' ? 'default' : 'ghost'} onClick={() => setMode('browse')}>
                                Browse
                            </Button>
                            <Button type="button" size="sm" variant={mode === 'comment' ? 'default' : 'ghost'} onClick={() => setMode('comment')}>
                                Comment
                            </Button>
                        </div>
                    </div>

                    <div className="mt-4 grid grid-cols-2 gap-2 text-sm">
                        <CountCard label="Active" value={canvas.review.counts.active} />
                        <CountCard label="In progress" value={canvas.review.counts.inProgress} />
                        <CountCard label="In review" value={canvas.review.counts.inReview} />
                        <CountCard label="Resolved" value={canvas.review.counts.resolved} />
                    </div>

                    <div className="border-sidebar-border/70 mt-6 rounded-lg border border-dashed p-4">
                        <h3 className="font-medium">No comment threads yet</h3>
                        <p className="text-muted-foreground mt-2 text-sm">
                            Phase 4 will add anchored threads, replies, statuses, assignment, and deep links. This shell keeps the layout and mode
                            controls ready for that work.
                        </p>
                    </div>

                    <div className="border-sidebar-border/70 mt-4 rounded-lg border p-4">
                        <div className="flex items-center justify-between gap-3">
                            <h3 className="font-medium">Target bridge</h3>
                            <span className={bridgeBadgeClass(bridgeState.status)}>{bridgeState.status}</span>
                        </div>
                        <p className="text-muted-foreground mt-2 text-sm">{bridgeState.message}</p>
                        <div className="text-muted-foreground mt-3 grid gap-1 text-xs">
                            <div>
                                Event: <span className="font-medium">{bridgeState.type ?? 'none'}</span>
                            </div>
                            <div>
                                Path: <span className="font-medium">{bridgeState.path ?? 'none'}</span>
                            </div>
                            <div>
                                Viewport:{' '}
                                <span className="font-medium">
                                    {bridgeState.viewport ? `${bridgeState.viewport.width}×${bridgeState.viewport.height}` : 'none'}
                                </span>
                            </div>
                            <div>
                                Scroll:{' '}
                                <span className="font-medium">
                                    {bridgeState.scroll ? `${bridgeState.scroll.x}, ${bridgeState.scroll.y}` : 'none'}
                                </span>
                            </div>
                        </div>
                    </div>
                </aside>
            </main>
        </div>
    );
}

function iframeBadgeClass(state: string) {
    const base = 'rounded-full border px-2 py-1 text-xs font-medium capitalize';

    if (state === 'candidate') {
        return `${base} border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-100`;
    }

    if (state === 'blocked') {
        return `${base} border-red-300 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950/30 dark:text-red-100`;
    }

    return `${base} text-muted-foreground`;
}

function bridgeBadgeClass(status: ReviewTargetBridgeState['status']) {
    const base = 'rounded-full border px-2 py-1 text-xs font-medium capitalize';

    if (status === 'connected') {
        return `${base} border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-100`;
    }

    if (status === 'ignored') {
        return `${base} border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100`;
    }

    return `${base} text-muted-foreground`;
}

function initialBridgeState(src: string | null): ReviewTargetBridgeState {
    if (!src || !expectedFixtureOrigin(src)) {
        return {
            status: 'unavailable',
            type: null,
            path: null,
            title: null,
            viewport: null,
            scroll: null,
            message: 'Bridge diagnostics are available only for local fixture iframe previews.',
        };
    }

    return {
        status: 'waiting',
        type: null,
        path: null,
        title: null,
        viewport: null,
        scroll: null,
        message: 'Waiting for a local fixture bridge message.',
    };
}

function expectedFixtureOrigin(src: string | null) {
    if (!src) {
        return null;
    }

    try {
        const url = new URL(src);
        const isFixtureHost = url.hostname === '127.0.0.1' || url.hostname === 'localhost';
        const isFixturePort = url.port === '8787' || url.port === '8788';

        return url.protocol === 'http:' && isFixtureHost && isFixturePort ? url.origin : null;
    } catch {
        return null;
    }
}

function parseBridgeMessage(data: BridgeMessage) {
    if (!data || data.channel !== 'canvascue.target-bridge' || data.version !== 1) {
        return null;
    }

    if (!isBridgeEventType(data.type)) {
        return null;
    }

    const payload = data.payload as BridgePayload;

    if (!payload || typeof payload.path !== 'string' || typeof payload.title !== 'string') {
        return null;
    }

    if (!isViewport(payload.viewport) || !isScroll(payload.scroll)) {
        return null;
    }

    return {
        type: data.type,
        path: payload.path,
        title: payload.title,
        viewport: payload.viewport,
        scroll: payload.scroll,
    };
}

function isBridgeEventType(value: unknown): value is BridgeEventType {
    return value === 'target:ready' || value === 'target:viewport' || value === 'target:scroll';
}

function isViewport(value: unknown): value is { width: number; height: number } {
    return (
        typeof value === 'object' &&
        value !== null &&
        typeof (value as { width?: unknown }).width === 'number' &&
        typeof (value as { height?: unknown }).height === 'number'
    );
}

function isScroll(value: unknown): value is { x: number; y: number } {
    return (
        typeof value === 'object' &&
        value !== null &&
        typeof (value as { x?: unknown }).x === 'number' &&
        typeof (value as { y?: unknown }).y === 'number'
    );
}

function CountCard({ label, value }: { label: string; value: number }) {
    return (
        <div className="border-sidebar-border/70 rounded-lg border p-3">
            <div className="text-muted-foreground text-xs">{label}</div>
            <div className="mt-1 text-lg font-semibold">{value}</div>
        </div>
    );
}
