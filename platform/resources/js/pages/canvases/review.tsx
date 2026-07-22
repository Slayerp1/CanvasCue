import AppLogoIcon from '@/components/app-logo-icon';
import { ShareModal } from '@/components/share-modal';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import {
    type CanvasReview,
    type ReviewAssignee,
    type ReviewDraftAnchor,
    type ReviewMentionSuggestion,
    type ReviewTargetBridgeState,
    type ReviewThread,
    type ReviewThreadComment,
    type ReviewThreadFilter,
    type ReviewThreadPriority,
    type ReviewThreadSort,
    type ReviewThreadStatus,
    type ViewportPreset,
} from '@/types';
import { type FormDataConvertible } from '@inertiajs/core';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronDown,
    Download,
    Eye,
    FilePlus2,
    LoaderCircle,
    MessageSquare,
    MousePointer2,
    Paperclip,
    RefreshCw,
    Send,
    Smartphone,
    Smile,
    Tag,
    Type,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

interface CanvasReviewProps {
    canvas: CanvasReview;
}

type ReviewMode = 'browse' | 'comment';
type FixtureRefreshForm = {
    target_url?: string;
};
type CommentThreadForm = {
    [key: string]: FormDataConvertible;
    body: string;
    title: string;
    anchor: FormDataConvertible;
    canvas_version_id: string;
};
type ReplyForm = {
    [key: string]: FormDataConvertible;
    body: string;
};
type CommentEditForm = {
    [key: string]: FormDataConvertible;
    body: string;
};
type ThreadStatusForm = {
    [key: string]: FormDataConvertible;
    status: ReviewThreadStatus;
};
type ThreadTriageForm = {
    [key: string]: FormDataConvertible;
    assigned_to_user_id: string;
    priority: ReviewThreadPriority;
    labels: string;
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
    selection?: {
        rect: { x: number; y: number; width: number; height: number };
        text: string | null;
        selector: string;
    };
};
type BridgeEventType = NonNullable<ReviewTargetBridgeState['type']> | 'target:click';

export default function CanvasReviewPage({ canvas }: CanvasReviewProps) {
    const [mode, setMode] = useState<ReviewMode>(canvas.review.mode);
    const [commentsOpen, setCommentsOpen] = useState(false);
    const [viewport, setViewport] = useState<ViewportPreset>(
        canvas.review.viewportPresets.find((preset) => preset.id === canvas.review.viewport) ?? canvas.review.viewportPresets[0],
    );
    const fixtureRefreshForm = useForm<FixtureRefreshForm>({});
    const publicIframeRefreshForm = useForm<FixtureRefreshForm>({});
    const commentThreadForm = useForm<CommentThreadForm>({
        body: '',
        title: '',
        anchor: null,
        canvas_version_id: canvas.currentVersion.id,
    });
    const finishForm = useForm();
    const reopenForm = useForm();
    const [bridgeState, setBridgeState] = useState<ReviewTargetBridgeState>(() => initialBridgeState(canvas.review.target.iframe.src));
    const [draftAnchor, setDraftAnchor] = useState<ReviewDraftAnchor | null>(null);
    const [activeThreadId, setActiveThreadId] = useState<string | null>(null);
    const isFinished = canvas.status === 'review_finished';

    const frameStyle = useMemo(
        () => ({
            width: `${viewport.width}px`,
            height: `${viewport.height}px`,
            maxWidth: '100%',
        }),
        [viewport],
    );
    const iframeStateLabel = canvas.review.target.iframe.state.replace('_', ' ');
    const frameSrc = canvas.review.target.iframe.src ?? canvas.review.target.proxy.src;
    const frameSandbox = canvas.review.target.iframe.src ? canvas.review.target.iframe.sandbox : canvas.review.target.proxy.sandbox;
    const canRenderTargetFrame = frameSrc !== null;

    useEffect(() => {
        if (typeof window === 'undefined') return;

        const echo = window.Echo;
        if (!echo) return;

        const channel = echo.private(`canvas.${canvas.id}`);

        const reloadData = () => {
            router.reload({ only: ['canvas'] });
        };

        channel
            .listen('CommentThreadCreated', reloadData)
            .listen('CommentThreadUpdated', reloadData)
            .listen('CommentThreadStatusUpdated', reloadData)
            .listen('CommentThreadTriageUpdated', reloadData)
            .listen('CommentCreated', reloadData)
            .listen('CommentUpdated', reloadData)
            .listen('CommentDeleted', reloadData);

        return () => {
            echo.leave(`canvas.${canvas.id}`);
        };
    }, [canvas.id]);

    useEffect(() => {
        if (canvas.review.highlightedThreadId) {
            setCommentsOpen(true);
            setActiveThreadId(canvas.review.highlightedThreadId);
        }
    }, [canvas.review.highlightedThreadId]);

    useEffect(() => {
        const expectedOrigin = expectedBridgeOrigin(frameSrc);

        if (!expectedOrigin) {
            setBridgeState(initialBridgeState(frameSrc));
            setDraftAnchor(null);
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
        setDraftAnchor(null);

        function handleMessage(event: MessageEvent<BridgeMessage>) {
            const iframe = document.querySelector('iframe');

            if (!iframe || event.source !== iframe.contentWindow) {
                setBridgeState((current) => ({
                    ...current,
                    status: 'ignored',
                    message: 'Ignored a bridge message from an unexpected frame.',
                }));
                return;
            }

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

            if (parsed.type === 'target:click') {
                if (mode !== 'comment' || !canRenderTargetFrame) {
                    return;
                }
                const selection = parsed.selection;
                if (!selection) return;

                const iframeRect = iframe.getBoundingClientRect();

                // If we didn't get a valid rect from bridge (fallback), use raw coords roughly, or just center of iframe
                const rect = selection.rect;
                let x = rect.width ? (rect.x + rect.width / 2) / iframeRect.width : 0.5;
                let y = rect.height ? (rect.y + rect.height / 2) / iframeRect.height : 0.5;

                const nextDraftAnchor = {
                    normalized: { x: clamp(x, 0, 1), y: clamp(y, 0, 1) },
                    viewport: {
                        width: Math.round(iframeRect.width),
                        height: Math.round(iframeRect.height),
                    },
                    route: {
                        path: parsed.path ?? bridgeState.path,
                        title: parsed.title ?? bridgeState.title,
                    },
                    scroll: parsed.scroll ?? bridgeState.scroll,
                    selection: selection,
                };

                setDraftAnchor(nextDraftAnchor);
                setActiveThreadId(null);
                setCommentsOpen(true);
                setActiveThreadId(canvas.review.highlightedThreadId);
                commentThreadForm.setData('anchor', draftAnchorToFormPayload(nextDraftAnchor));
                return; // don't update general bridge state for a click
            }

            setBridgeState((current) => {
                // The fixture retries target:ready while the parent listener
                // attaches. Do not let those retries overwrite newer scroll,
                // viewport, or click state.
                if (parsed.type === 'target:click') {
                    return current;
                }

                if (parsed.type === 'target:ready' && current.type && current.type !== 'target:ready') {
                    return current;
                }

                return {
                    status: 'connected',
                    type: parsed.type,
                    path: parsed.path,
                    title: parsed.title,
                    viewport: parsed.viewport,
                    scroll: parsed.scroll,
                    message: 'Local fixture bridge is reporting target state.',
                };
            });
        }

        window.addEventListener('message', handleMessage);

        return () => window.removeEventListener('message', handleMessage);
    }, [frameSrc, mode, canRenderTargetFrame]);

    // Sync mode with iframe
    useEffect(() => {
        const iframe = document.querySelector('iframe');
        if (iframe && iframe.contentWindow) {
            iframe.contentWindow.postMessage(
                {
                    channel: 'canvascue.parent',
                    type: 'mode:change',
                    payload: { mode },
                },
                '*',
            );
        }
    }, [mode]);

    function captureDraftAnchor(event: React.MouseEvent<HTMLDivElement>) {
        if (mode !== 'comment' || !canRenderTargetFrame) {
            return;
        }

        // Only used as a fallback if iframe doesn't intercept
        const rect = event.currentTarget.getBoundingClientRect();
        const rawX = (event.clientX - rect.left) / rect.width;
        const rawY = (event.clientY - rect.top) / rect.height;
        const x = clamp(normalizeCoordinate(rawX), 0, 1);
        const y = clamp(normalizeCoordinate(rawY), 0, 1);

        const nextDraftAnchor = {
            normalized: { x, y },
            viewport: {
                width: Math.round(rect.width),
                height: Math.round(rect.height),
            },
            route: {
                path: bridgeState.path,
                title: bridgeState.title,
            },
            scroll: bridgeState.scroll,
        };

        setDraftAnchor(nextDraftAnchor);
        setActiveThreadId(null);
        setCommentsOpen(true);
        setActiveThreadId(canvas.review.highlightedThreadId);
        commentThreadForm.setData('anchor', draftAnchorToFormPayload(nextDraftAnchor));
    }

    function forwardTargetWheel(event: React.WheelEvent<HTMLDivElement>) {
        if (!canRenderTargetFrame || !frameSrc) {
            return;
        }

        const iframe = event.currentTarget.parentElement?.querySelector('iframe');
        const targetOrigin = expectedBridgeOrigin(frameSrc);

        if (!(iframe instanceof HTMLIFrameElement) || !iframe.contentWindow || !targetOrigin) {
            return;
        }

        event.preventDefault();
        iframe.contentWindow.postMessage(
            {
                channel: 'canvascue.parent',
                version: 1,
                type: 'scroll:by',
                payload: { x: event.deltaX, y: event.deltaY },
            },
            targetOrigin,
        );
    }

    function initializeTargetBridge(event: React.SyntheticEvent<HTMLIFrameElement>) {
        const iframe = event.currentTarget;
        const targetOrigin = expectedBridgeOrigin(frameSrc);

        if (!targetOrigin || !iframe.contentWindow) {
            return;
        }

        iframe.contentWindow.postMessage(
            {
                channel: 'canvascue.parent',
                version: 1,
                type: 'bridge:init',
                payload: {},
            },
            targetOrigin,
        );
    }

    function submitCommentThread(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!draftAnchor) {
            commentThreadForm.setError('anchor', 'Create a draft anchor before saving a comment.');
            return;
        }

        commentThreadForm.setData('anchor', draftAnchorToFormPayload(draftAnchor));
        commentThreadForm.post(route('canvases.review.comment-threads.store', canvas.id), {
            preserveScroll: true,
            onSuccess: () => {
                setDraftAnchor(null);
                setActiveThreadId(null);
                commentThreadForm.reset();
            },
        });
    }

    return (
        <div className="flex min-h-screen flex-col bg-white text-[#242424]">
            <Head title={`Review ${canvas.title}`} />

            <header className="sr-only">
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

            <main className="flex min-h-0 flex-1 flex-col pb-20">
                <section className="flex min-w-0 flex-1 flex-col bg-white">
                    <div className="hidden">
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
                        <div data-testid="bridge-event" className="sr-only" aria-live="polite">
                            {bridgeState.type ?? bridgeState.status} {bridgeState.path ?? ''} {bridgeState.message}
                        </div>
                    </div>

                    <div className="flex flex-1 overflow-auto bg-white">
                        <div className="mx-auto border-[6px] border-[#2563ff] bg-white shadow-none" style={frameStyle}>
                            <div className="flex h-full flex-col">
                                <div className="hidden">
                                    <div className="min-w-0 truncate">
                                        <span className="text-muted-foreground">Target:</span>{' '}
                                        <span className="break-all">{canvas.review.target.finalUrl ?? canvas.normalizedUrl}</span>
                                    </div>
                                    <div className="rounded-full border px-2 py-1 text-xs capitalize">{mode} mode</div>
                                </div>

                                <div className="relative grid flex-1 place-items-center overflow-hidden p-8 text-center">
                                    {canRenderTargetFrame ? (
                                        <iframe
                                            data-testid="fixture-frame"
                                            title={`${canvas.title} review preview`}
                                            src={frameSrc ?? undefined}
                                            sandbox={frameSandbox.join(' ')}
                                            referrerPolicy="no-referrer"
                                            onLoad={initializeTargetBridge}
                                            className="absolute inset-0 h-full w-full border-0 bg-white"
                                        />
                                    ) : (
                                        <div className="max-w-lg">
                                            <div className="mx-auto grid size-12 place-items-center rounded-full border">
                                                {mode === 'browse' ? <MousePointer2 className="size-5" /> : <MessageSquare className="size-5" />}
                                            </div>
                                            <h2 className="mt-4 text-xl font-semibold">External website preview is not enabled yet</h2>
                                            <p className="text-muted-foreground mt-2 text-sm">
                                                This canvas saved the target URL, but CanvasCue is currently only allowed to render local review
                                                fixtures inside the review frame. Public websites need iframe compatibility checks, a hardened proxy,
                                                or the browser-extension fallback before they can appear here safely.
                                            </p>
                                            {canvas.review.target.proxy.canAttempt && (
                                                <p className="mt-3 rounded-md border border-blue-200 bg-blue-50 p-3 text-sm text-blue-950">
                                                    Direct iframe is blocked. CanvasCue can attempt a controlled proxy preview for this target.
                                                </p>
                                            )}
                                            <Button asChild variant="outline" className="mt-4">
                                                <a href={canvas.normalizedUrl} target="_blank" rel="noreferrer">
                                                    Open target site in new tab
                                                </a>
                                            </Button>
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
                                            {publicIframeRefreshForm.errors.target_url && (
                                                <p className="mt-3 rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-800 dark:bg-red-950/30 dark:text-red-100">
                                                    {publicIframeRefreshForm.errors.target_url}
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

                                    {/* Thread Pins */}
                                    {canRenderTargetFrame && (
                                        <div
                                            className="pointer-events-none absolute inset-0 z-20"
                                            style={{ cursor: mode === 'comment' ? 'crosshair' : 'auto' }}
                                        >
                                            {canvas.review.threads.map((thread, i) => (
                                                <div
                                                    key={thread.id}
                                                    className="pointer-events-auto absolute"
                                                    style={{
                                                        ...pinPosition(
                                                            thread,
                                                            mode === 'comment' ? thread.anchor.scroll : bridgeState.scroll,
                                                            viewport,
                                                        ),
                                                    }}
                                                >
                                                    <button
                                                        type="button"
                                                        aria-label={`View thread ${i + 1}`}
                                                        aria-expanded={activeThreadId === thread.id}
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            setActiveThreadId(activeThreadId === thread.id ? null : thread.id);
                                                            setDraftAnchor(null);
                                                        }}
                                                        className={`absolute flex size-6 -translate-x-1/2 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full text-[11px] font-semibold text-white shadow-sm transition-transform hover:scale-110 ${
                                                            activeThreadId === thread.id || canvas.review.highlightedThreadId === thread.id
                                                                ? 'bg-[#2563ff] ring-4 ring-white'
                                                                : thread.status === 'resolved'
                                                                  ? 'bg-[#10b981] opacity-80 ring-2 ring-white/50'
                                                                  : 'bg-[#2563ff] ring-2 ring-white/80'
                                                        }`}
                                                    >
                                                        {i + 1}
                                                    </button>

                                                    {activeThreadId === thread.id && (
                                                        <div className="animate-in fade-in zoom-in-95 absolute top-[16px] left-[-170px] z-50 w-[340px] duration-100">
                                                            <div className="overflow-hidden rounded-[16px] border border-[#eaeaea] bg-white text-left shadow-[0_12px_40px_rgb(0,0,0,0.12)]">
                                                                <ReviewThreadCard
                                                                    thread={thread}
                                                                    assignees={canvas.review.assignees}
                                                                    availableLabels={canvas.review.availableLabels}
                                                                    currentPath={bridgeState.path}
                                                                    mentionSuggestions={canvas.review.mentionSuggestions}
                                                                    canvasId={canvas.id}
                                                                />
                                                            </div>
                                                        </div>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    {mode === 'comment' && (
                                        <div
                                            data-testid="comment-overlay"
                                            className="absolute inset-0 z-10"
                                            onClick={captureDraftAnchor}
                                            onWheel={forwardTargetWheel}
                                            style={{
                                                cursor: 'auto',
                                                // Native target scrolling must never be blocked by the comment layer.
                                                pointerEvents: 'none',
                                            }}
                                        >
                                            <div className="bg-primary text-primary-foreground absolute top-4 left-4 rounded-full px-3 py-1 text-xs font-medium">
                                                Click to draft an anchor
                                            </div>
                                            {draftAnchor && (
                                                <div
                                                    className="absolute z-40"
                                                    style={{
                                                        left: `${draftAnchor.normalized.x * 100}%`,
                                                        top: `${draftAnchor.normalized.y * 100}%`,
                                                    }}
                                                    onClick={(e) => e.stopPropagation()}
                                                >
                                                    <div className="bg-primary ring-background absolute size-5 -translate-x-1/2 -translate-y-1/2 rounded-full ring-4" />
                                                    <div className="absolute top-[-20px] left-6 w-[340px] overflow-hidden rounded-[16px] border border-[#eaeaea] bg-white shadow-[0_12px_40px_rgb(0,0,0,0.12)]">
                                                        <form data-testid="draft-anchor-form" onSubmit={submitCommentThread}>
                                                            <div className="border-b border-[#f1f1f1] bg-[#fdfdfd] p-1.5">
                                                                <Button
                                                                    type="submit"
                                                                    variant="default"
                                                                    className="h-8 w-full justify-start rounded-xl bg-[#2563ff] text-xs font-medium text-white hover:bg-[#1a4bce]"
                                                                >
                                                                    <Type className="mr-2 size-3.5" />
                                                                    Suggest text changes
                                                                </Button>
                                                            </div>
                                                            <div className="p-3">
                                                                <textarea
                                                                    autoFocus
                                                                    value={commentThreadForm.data.body}
                                                                    onChange={(event) => commentThreadForm.setData('body', event.target.value)}
                                                                    className="min-h-[70px] w-full resize-none border-0 p-1 text-[13px] leading-relaxed text-gray-700 placeholder:text-gray-400 focus:ring-0"
                                                                    placeholder="Or type your comment here..."
                                                                    onKeyDown={(event) => {
                                                                        if ((event.metaKey || event.ctrlKey) && event.key === 'Enter') {
                                                                            // Trigger manual form submission if needed, handled by onSubmit
                                                                        }
                                                                    }}
                                                                />
                                                                <MentionSuggestions
                                                                    suggestions={canvas.review.mentionSuggestions}
                                                                    onSelect={(token) =>
                                                                        commentThreadForm.setData(
                                                                            'body',
                                                                            appendMention(commentThreadForm.data.body, token),
                                                                        )
                                                                    }
                                                                />
                                                                {commentThreadForm.errors.body && (
                                                                    <p className="mt-1 mb-2 text-xs text-red-600">{commentThreadForm.errors.body}</p>
                                                                )}
                                                                <div className="mt-2 flex items-center justify-between pt-2 text-[#9ca3af]">
                                                                    <div className="flex gap-4 px-2">
                                                                        <Tag className="size-4 cursor-pointer transition-colors hover:text-gray-600" />
                                                                        <Smile className="size-4 cursor-pointer transition-colors hover:text-gray-600" />
                                                                        <Eye className="size-4 cursor-pointer transition-colors hover:text-gray-600" />
                                                                        <Paperclip className="size-4 cursor-pointer transition-colors hover:text-gray-600" />
                                                                    </div>
                                                                    {commentThreadForm.data.body.trim().length > 0 && (
                                                                        <Button
                                                                            type="submit"
                                                                            size="sm"
                                                                            className="h-7 rounded-lg bg-[#2563ff] px-3 text-xs font-medium text-white transition-all hover:bg-[#1a4bce]"
                                                                            disabled={commentThreadForm.processing}
                                                                        >
                                                                            {commentThreadForm.processing ? (
                                                                                <LoaderCircle className="mr-1 size-3 animate-spin" />
                                                                            ) : (
                                                                                <Send className="mr-1 size-3" />
                                                                            )}
                                                                            Send
                                                                        </Button>
                                                                    )}
                                                                </div>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    )}

                                    {/* Thread Pins */}
                                    {canRenderTargetFrame && (
                                        <div
                                            className="pointer-events-none absolute inset-0 z-20"
                                            style={{ cursor: mode === 'comment' ? 'crosshair' : 'auto' }}
                                        >
                                            {canvas.review.threads.map((thread, i) => (
                                                <div
                                                    key={thread.id}
                                                    className="pointer-events-auto absolute"
                                                    style={{
                                                        ...pinPosition(
                                                            thread,
                                                            mode === 'comment' ? thread.anchor.scroll : bridgeState.scroll,
                                                            viewport,
                                                        ),
                                                    }}
                                                >
                                                    <button
                                                        type="button"
                                                        aria-label={`View thread ${i + 1}`}
                                                        aria-expanded={activeThreadId === thread.id}
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            setActiveThreadId(activeThreadId === thread.id ? null : thread.id);
                                                            setDraftAnchor(null);
                                                        }}
                                                        className={`absolute flex size-6 -translate-x-1/2 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full text-[11px] font-semibold text-white shadow-sm transition-transform hover:scale-110 ${
                                                            activeThreadId === thread.id || canvas.review.highlightedThreadId === thread.id
                                                                ? 'bg-[#2563ff] ring-4 ring-white'
                                                                : thread.status === 'resolved'
                                                                  ? 'bg-[#10b981] opacity-80 ring-2 ring-white/50'
                                                                  : 'bg-[#2563ff] ring-2 ring-white/80'
                                                        }`}
                                                    >
                                                        {i + 1}
                                                    </button>

                                                    {activeThreadId === thread.id && (
                                                        <div className="animate-in fade-in zoom-in-95 absolute top-[16px] left-[-170px] z-50 w-[340px] duration-100">
                                                            <div className="overflow-hidden rounded-[16px] border border-[#eaeaea] bg-white text-left shadow-[0_12px_40px_rgb(0,0,0,0.12)]">
                                                                <ReviewThreadCard
                                                                    thread={thread}
                                                                    assignees={canvas.review.assignees}
                                                                    availableLabels={canvas.review.availableLabels}
                                                                    currentPath={bridgeState.path}
                                                                    mentionSuggestions={canvas.review.mentionSuggestions}
                                                                    canvasId={canvas.id}
                                                                />
                                                            </div>
                                                        </div>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <aside
                    className={`absolute bottom-20 left-4 z-30 flex max-h-[400px] w-[320px] flex-col overflow-hidden rounded-xl border border-[#dedbd5] bg-white shadow-xl transition-all ${
                        commentsOpen ? 'scale-100 opacity-100' : 'pointer-events-none scale-95 opacity-0'
                    }`}
                >
                    <div className="flex flex-1 flex-col overflow-y-auto p-4">
                        <div className="mb-3 flex items-center justify-between">
                            <h2 className="text-sm font-semibold">Comments ({canvas.review.counts.totalThreads})</h2>
                            <Button type="button" size="icon" variant="ghost" className="size-6 rounded-full" onClick={() => setCommentsOpen(false)}>
                                <span className="sr-only">Close</span>
                                <span className="text-lg leading-none">&times;</span>
                            </Button>
                        </div>
                        <ThreadFilterBar
                            canvasId={canvas.id}
                            activeFilter={canvas.review.threadFilter}
                            activeSort={canvas.review.threadSort}
                            counts={canvas.review.counts}
                        />
                        <div className="mt-4 grid gap-2">
                            {canvas.review.threads.length === 0 ? (
                                <div className="flex flex-col items-center py-8 text-center">
                                    <MessageSquare className="mb-3 size-8 text-[#d1ccc8]" strokeWidth={1.5} />
                                    <p className="text-[13px] font-medium text-[#4b4642]">No comments yet</p>
                                    <p className="mt-1 max-w-[200px] text-[12px] text-[#8c8782]">
                                        Switch to Comment mode and click anywhere on the page to start.
                                    </p>
                                </div>
                            ) : (
                                canvas.review.threads.map((thread, i) => (
                                    <button
                                        key={thread.id}
                                        type="button"
                                        className={`flex items-start gap-3 rounded-lg border p-2.5 text-left text-sm transition-colors ${
                                            activeThreadId === thread.id ? 'border-[#2563ff] bg-blue-50/50' : 'border-transparent hover:bg-gray-50'
                                        }`}
                                        onClick={() => {
                                            setActiveThreadId(thread.id);
                                            setDraftAnchor(null);
                                        }}
                                    >
                                        <div
                                            className={`mt-0.5 grid size-5 shrink-0 place-items-center rounded-full text-[10px] font-bold text-white ${thread.status === 'resolved' ? 'bg-[#10b981]' : 'bg-[#2563ff]'}`}
                                        >
                                            {i + 1}
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <div className="truncate font-medium text-[#242424]">{thread.title || 'Untitled thread'}</div>
                                            <div className="text-muted-foreground mt-0.5 truncate text-xs">
                                                {thread.firstComment?.body || 'No comments'}
                                            </div>
                                        </div>
                                    </button>
                                ))
                            )}
                        </div>
                    </div>
                </aside>
            </main>

            <footer className="fixed right-0 bottom-0 left-0 z-30 flex h-[60px] items-center justify-between border-t border-[#dfdcda] bg-white px-4 shadow-sm">
                <div className="flex items-center gap-2">
                    <span className="mr-1 grid size-8 place-items-center rounded-full">
                        <AppLogoIcon className="size-6" />
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        className="h-9 rounded-md border-gray-200 bg-white px-3 text-sm text-gray-700 hover:bg-gray-50 hover:text-gray-900"
                        onClick={() => setCommentsOpen((open) => !open)}
                    >
                        <MessageSquare className="mr-2 size-4" />
                        {canvas.review.counts.totalThreads} comments
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        className="grid h-9 w-9 place-items-center rounded-md border-gray-200 bg-white p-0 text-gray-700 hover:bg-gray-50 hover:text-gray-900"
                        aria-label="Mobile preview"
                    >
                        <Smartphone className="size-4" />
                    </Button>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                type="button"
                                variant="outline"
                                className="h-9 rounded-md border-gray-200 bg-white px-3 text-sm text-gray-700 hover:bg-gray-50 hover:text-gray-900"
                            >
                                Version {canvas.currentVersion.versionNumber}
                                <ChevronDown className="ml-2 size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start" className="w-[200px]">
                            {canvas.versions.map((v) => (
                                <DropdownMenuItem asChild key={v.id}>
                                    <Link
                                        href={route('canvases.review', { canvas: canvas.id, version_id: v.id })}
                                        className="flex w-full cursor-pointer items-center justify-between"
                                    >
                                        <span>Version {v.versionNumber}</span>
                                        {v.id === canvas.currentVersion.id && <CheckCircle2 className="size-4 text-[#16b980]" />}
                                    </Link>
                                </DropdownMenuItem>
                            ))}
                            <div className="my-1 h-px bg-gray-100" />
                            <DropdownMenuItem asChild>
                                <Link href={route('canvases.compare', canvas.id)} className="flex w-full cursor-pointer items-center text-[#2563ff]">
                                    <Eye className="mr-2 size-4" />
                                    Compare versions
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <button
                                    type="button"
                                    className="flex w-full cursor-pointer items-center text-[#2563ff]"
                                    onClick={() => router.post(route('canvases.versions.store', canvas.id))}
                                >
                                    <FilePlus2 className="mr-2 size-4" />
                                    New version
                                </button>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <div className="absolute left-1/2 flex -translate-x-1/2 items-center gap-3 text-sm font-semibold">
                    <span className={mode === 'browse' ? 'text-[#242424]' : 'text-[#7b7671]'}>Browse</span>
                    <button
                        type="button"
                        onClick={() => setMode(mode === 'browse' ? 'comment' : 'browse')}
                        className="relative h-8 w-14 rounded-full bg-[#2563ff] p-1 transition"
                        aria-label="Toggle browse and comment mode"
                    >
                        <span
                            className={`block size-6 rounded-full bg-white shadow transition ${
                                mode === 'comment' ? 'translate-x-6' : 'translate-x-0'
                            }`}
                        />
                    </button>
                    <span className={mode === 'comment' ? 'text-[#2563ff]' : 'text-[#7b7671]'}>Comment</span>
                </div>

                <div className="flex items-center gap-2">
                    {canvas.review.capabilities.refreshFixtureIframe && (
                        <Button
                            type="button"
                            variant="outline"
                            className="h-9 rounded-md border-gray-200 bg-white px-3 text-sm text-gray-700 hover:bg-gray-50 hover:text-gray-900"
                            disabled={fixtureRefreshForm.processing}
                            onClick={() =>
                                fixtureRefreshForm.post(route('canvases.review.fixture-iframe.refresh', canvas.id), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            {fixtureRefreshForm.processing ? (
                                <LoaderCircle className="mr-2 size-4 animate-spin" />
                            ) : (
                                <RefreshCw className="mr-2 size-4" />
                            )}
                            Refresh fixture iframe
                        </Button>
                    )}
                    {canvas.review.capabilities.refreshPublicIframe && (
                        <Button
                            type="button"
                            variant="outline"
                            className="h-9 rounded-md border-gray-200 bg-white px-3 text-sm text-gray-700 hover:bg-gray-50 hover:text-gray-900"
                            disabled={publicIframeRefreshForm.processing}
                            onClick={() =>
                                publicIframeRefreshForm.post(route('canvases.review.public-iframe.refresh', canvas.id), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            {publicIframeRefreshForm.processing ? (
                                <LoaderCircle className="mr-2 size-4 animate-spin" />
                            ) : (
                                <RefreshCw className="mr-2 size-4" />
                            )}
                            Check preview
                        </Button>
                    )}
                    {isFinished ? (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                reopenForm.post(route('canvases.review.reopen', canvas.id));
                            }}
                        >
                            <Button
                                type="submit"
                                className="h-9 rounded-md bg-[#2563ff] px-3 text-sm font-medium text-white hover:bg-[#1a4bce]"
                                disabled={reopenForm.processing}
                            >
                                Reopen review
                            </Button>
                        </form>
                    ) : (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                finishForm.post(route('canvases.review.finish', canvas.id));
                            }}
                        >
                            <Button
                                type="submit"
                                className="h-9 rounded-md bg-[#16b980] px-3 text-sm font-medium text-white hover:bg-[#10a773]"
                                disabled={finishForm.processing}
                            >
                                <CheckCircle2 className="mr-2 size-4" />
                                Finish review
                            </Button>
                        </form>
                    )}

                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="ghost" size="icon" className="h-9 w-9 text-[#64748b]">
                                <Download className="size-5" />
                                <span className="sr-only">Export</span>
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem asChild>
                                <a href={route('canvases.export.csv', canvas.id)} className="w-full cursor-pointer">
                                    Export to CSV
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <a href={route('canvases.export.pdf', canvas.id)} className="w-full cursor-pointer">
                                    Export to PDF
                                </a>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>

                    <ShareModal canvas={canvas} />
                    <div className="ml-1 grid size-8 place-items-center rounded-full bg-[#4354c8] text-xs font-semibold text-white">CA</div>
                </div>
            </footer>
        </div>
    );
}

function ThreadFilterBar({
    canvasId,
    activeFilter,
    activeSort,
    counts,
}: {
    canvasId: string;
    activeFilter: ReviewThreadFilter;
    activeSort: ReviewThreadSort;
    counts: CanvasReview['review']['counts'];
}) {
    const filters: Array<{ id: ReviewThreadFilter; label: string; count: number }> = [
        { id: 'all', label: 'All', count: counts.totalThreads },
        { id: 'open', label: 'Active', count: counts.active },
        { id: 'in_progress', label: 'In progress', count: counts.inProgress },
        { id: 'in_review', label: 'In review', count: counts.inReview },
        { id: 'resolved', label: 'Resolved', count: counts.resolved },
    ];
    const sorts: Array<{ id: ReviewThreadSort; label: string }> = [
        { id: 'latest', label: 'Latest' },
        { id: 'oldest', label: 'Oldest' },
        { id: 'priority', label: 'Priority' },
    ];

    return (
        <div className="mt-3 grid gap-3">
            <div className="flex flex-wrap gap-2">
                {filters.map((filter) => (
                    <Link
                        key={filter.id}
                        href={route('canvases.review', canvasId)}
                        data={{
                            ...(filter.id === 'all' ? {} : { thread_filter: filter.id }),
                            ...(activeSort === 'latest' ? {} : { thread_sort: activeSort }),
                        }}
                        preserveScroll
                        className={`rounded-full border px-3 py-1 text-xs font-medium ${
                            activeFilter === filter.id
                                ? 'border-[#2563ff] bg-[#2563ff] text-white'
                                : 'border-[#dedbd5] bg-white text-[#5f5a55] hover:border-[#2563ff]'
                        }`}
                    >
                        {filter.label} · {filter.count}
                    </Link>
                ))}
            </div>
            <div className="flex flex-wrap items-center gap-2 text-xs">
                <span className="text-muted-foreground font-medium">Sort</span>
                {sorts.map((sort) => (
                    <Link
                        key={sort.id}
                        href={route('canvases.review', canvasId)}
                        data={{
                            ...(activeFilter === 'all' ? {} : { thread_filter: activeFilter }),
                            ...(sort.id === 'latest' ? {} : { thread_sort: sort.id }),
                        }}
                        preserveScroll
                        className={`rounded-full border px-3 py-1 font-medium ${
                            activeSort === sort.id
                                ? 'border-[#242424] bg-[#242424] text-white'
                                : 'border-[#dedbd5] bg-white text-[#5f5a55] hover:border-[#242424]'
                        }`}
                    >
                        {sort.label}
                    </Link>
                ))}
            </div>
        </div>
    );
}

function ReviewThreadCard({
    thread,
    assignees,
    availableLabels,
    currentPath,
    mentionSuggestions,
    canvasId,
}: {
    thread: ReviewThread;
    assignees: ReviewAssignee[];
    availableLabels: Array<{ id: string; name: string; color: string | null }>;
    currentPath: string | null;
    mentionSuggestions: ReviewMentionSuggestion[];
    canvasId: string;
}) {
    const replyForm = useForm<ReplyForm>({ body: '' });
    const statusForm = useForm<ThreadStatusForm>({ status: thread.status });
    const triageForm = useForm<ThreadTriageForm>({
        assigned_to_user_id: thread.assignee ? String(thread.assignee.id) : '',
        priority: thread.priority,
        labels: thread.labels.join(', '),
    });
    const nextStatuses = nextThreadStatuses(thread.status);

    function submitReply(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();

        replyForm.post(route('review.comment-threads.comments.store', thread.id), {
            preserveScroll: true,
            onSuccess: () => replyForm.reset(),
        });
    }

    function updateStatus(status: ReviewThreadStatus) {
        statusForm.setData('status', status);
        statusForm.transform(() => ({ status }));
        statusForm.post(route('review.comment-threads.status.update', thread.id), {
            preserveScroll: true,
        });
    }

    function submitTriage(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();

        triageForm.transform((data) => ({
            ...data,
            labels: data.labels
                .split(',')
                .map((label) => label.trim())
                .filter(Boolean),
        }));
        triageForm.post(route('review.comment-threads.triage.update', thread.id), {
            preserveScroll: true,
        });
    }

    return (
        <article id={`thread-${thread.id}`} className="flex flex-col bg-white p-4">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h4 className="text-sm font-medium">{thread.title ?? 'Untitled thread'}</h4>
                    <p className="text-muted-foreground mt-1 text-xs">
                        {thread.creator.name} · {threadStatusLabel(thread.status)} · {priorityLabel(thread.priority)}
                    </p>
                </div>
                <div className="flex flex-col items-end gap-2">
                    <span className={threadStatusBadgeClass(thread.status)}>{threadStatusLabel(thread.status)}</span>
                    <Link
                        href={route('canvases.review', canvasId)}
                        data={{ thread: thread.id }}
                        preserveScroll
                        className="text-xs font-medium text-[#2563ff] hover:underline"
                    >
                        Deep link
                    </Link>
                </div>
            </div>

            <div className="text-muted-foreground mt-3 grid gap-1 text-xs">
                {thread.anchor.route.path && currentPath && thread.anchor.route.path !== currentPath && (
                    <div className="rounded border border-amber-200 bg-amber-50 p-2 text-amber-800">
                        Orphaned anchor: this thread belongs to {thread.anchor.route.path}.
                    </div>
                )}
                <div>
                    Assigned: <span className="font-medium">{thread.assignee ? thread.assignee.name : 'Unassigned'}</span>
                </div>
                <div>
                    Priority: <span className="font-medium">{priorityLabel(thread.priority)}</span>
                </div>
                <div>
                    Anchor:{' '}
                    <span className="font-medium">
                        {thread.anchor.normalized.x.toFixed(4)}, {thread.anchor.normalized.y.toFixed(4)}
                    </span>
                </div>
                <div>
                    Route: <span className="font-medium">{thread.anchor.route.path ?? 'unknown'}</span>
                </div>
                <div>
                    Scroll:{' '}
                    <span className="font-medium">{thread.anchor.scroll ? `${thread.anchor.scroll.x}, ${thread.anchor.scroll.y}` : 'unknown'}</span>
                </div>
            </div>

            <div className="mt-4 grid gap-3">
                {thread.comments.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No visible comments yet.</p>
                ) : (
                    thread.comments.map((comment) => <ReviewCommentItem key={comment.id} comment={comment} />)
                )}
            </div>

            {nextStatuses.length > 0 && (
                <div className="mt-4">
                    <div className="text-muted-foreground text-xs font-medium">Move status</div>
                    <div className="mt-2 flex flex-wrap gap-2">
                        {nextStatuses.map((status) => (
                            <Button
                                key={status}
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={statusForm.processing}
                                onClick={() => updateStatus(status)}
                            >
                                {statusForm.processing && statusForm.data.status === status && <LoaderCircle className="size-4 animate-spin" />}
                                {threadStatusLabel(status)}
                            </Button>
                        ))}
                    </div>
                    {statusForm.errors.status && <p className="mt-1 text-xs text-red-600">{statusForm.errors.status}</p>}
                </div>
            )}

            <form className="mt-4 grid gap-2" onSubmit={submitTriage}>
                <div className="grid gap-2 sm:grid-cols-2">
                    <label className="grid gap-1 text-xs font-medium">
                        Assignee
                        <select
                            value={triageForm.data.assigned_to_user_id}
                            onChange={(event) => triageForm.setData('assigned_to_user_id', event.target.value)}
                            className="border-input bg-background rounded-md border px-2 py-2 text-sm"
                        >
                            <option value="">Unassigned</option>
                            {assignees.map((assignee) => (
                                <option key={assignee.id} value={String(assignee.id)}>
                                    {assignee.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="grid gap-1 text-xs font-medium">
                        Priority
                        <select
                            value={triageForm.data.priority}
                            onChange={(event) => triageForm.setData('priority', event.target.value as ReviewThreadPriority)}
                            className="border-input bg-background rounded-md border px-2 py-2 text-sm"
                        >
                            {(['low', 'normal', 'high', 'urgent'] satisfies ReviewThreadPriority[]).map((priority) => (
                                <option key={priority} value={priority}>
                                    {priorityLabel(priority)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="grid gap-1 text-xs font-medium sm:col-span-2">
                        Labels
                        <input
                            value={triageForm.data.labels}
                            onChange={(event) => triageForm.setData('labels', event.target.value)}
                            placeholder="design, copy, bug"
                            list={'labels-' + thread.id}
                            className="border-input bg-background rounded-md border px-2 py-2 text-sm"
                            aria-label="Thread labels"
                        />
                        <datalist id={'labels-' + thread.id}>
                            {availableLabels.map((label) => (
                                <option key={label.id} value={label.name} />
                            ))}
                        </datalist>
                    </label>
                </div>
                {thread.labels.length > 0 && (
                    <div className="flex flex-wrap gap-1" aria-label="Current labels">
                        {thread.labels.map((label) => (
                            <span key={label} className="rounded-full bg-blue-50 px-2 py-1 text-xs text-blue-700">
                                {label}
                            </span>
                        ))}
                    </div>
                )}
                {(triageForm.errors.assigned_to_user_id || triageForm.errors.priority) && (
                    <p className="text-xs text-red-600">{triageForm.errors.assigned_to_user_id ?? triageForm.errors.priority}</p>
                )}
                <div>
                    <Button type="submit" size="sm" variant="outline" disabled={triageForm.processing}>
                        {triageForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                        Save triage
                    </Button>
                </div>
            </form>

            <form className="mt-4 grid gap-2" onSubmit={submitReply}>
                <label htmlFor={`reply-${thread.id}`} className="text-xs font-medium">
                    Reply
                </label>
                <textarea
                    id={`reply-${thread.id}`}
                    value={replyForm.data.body}
                    onChange={(event) => replyForm.setData('body', event.target.value)}
                    className="border-input bg-background min-h-20 w-full rounded-md border px-3 py-2 text-sm"
                    placeholder="Add a reply to this thread."
                />
                <MentionSuggestions
                    suggestions={mentionSuggestions}
                    onSelect={(token) => replyForm.setData('body', appendMention(replyForm.data.body, token))}
                />
                {replyForm.errors.body && <p className="text-xs text-red-600">{replyForm.errors.body}</p>}
                <div>
                    <Button type="submit" size="sm" disabled={replyForm.processing}>
                        {replyForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                        Save reply
                    </Button>
                </div>
            </form>
        </article>
    );
}

function ReviewCommentItem({ comment }: { comment: ReviewThreadComment }) {
    const [editing, setEditing] = useState(false);
    const editForm = useForm<CommentEditForm>({ body: comment.isDeleted ? '' : comment.body });
    const deleteForm = useForm({});

    function submitEdit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();

        editForm.patch(route('review.comments.update', comment.id), {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    }

    function deleteComment() {
        deleteForm.delete(route('review.comments.delete', comment.id), {
            preserveScroll: true,
        });
    }

    return (
        <div className={`rounded-md p-3 ${comment.isDeleted ? 'bg-muted/20 border border-dashed' : 'bg-muted/40'}`}>
            <div className="text-muted-foreground flex items-center justify-between gap-2 text-xs">
                <span>
                    {comment.authorName} · {comment.kind === 'thread_initial_comment' ? 'Initial comment' : 'Reply'}
                    {comment.editedAt && !comment.isDeleted ? ' · edited' : ''}
                    {comment.isDeleted ? ' · deleted' : ''}
                </span>
                {!comment.isDeleted && (comment.canUpdate || comment.canDelete) && (
                    <span className="flex gap-2">
                        {comment.canUpdate && (
                            <button type="button" className="font-medium text-[#2563ff]" onClick={() => setEditing((value) => !value)}>
                                {editing ? 'Cancel' : 'Edit'}
                            </button>
                        )}
                        {comment.canDelete && (
                            <button type="button" className="font-medium text-red-600" disabled={deleteForm.processing} onClick={deleteComment}>
                                Delete
                            </button>
                        )}
                    </span>
                )}
            </div>
            {editing ? (
                <form className="mt-2 grid gap-2" onSubmit={submitEdit}>
                    <textarea
                        value={editForm.data.body}
                        onChange={(event) => editForm.setData('body', event.target.value)}
                        className="border-input bg-background min-h-20 w-full rounded-md border px-3 py-2 text-sm"
                    />
                    {editForm.errors.body && <p className="text-xs text-red-600">{editForm.errors.body}</p>}
                    <div>
                        <Button type="submit" size="sm" disabled={editForm.processing}>
                            {editForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                            Save edit
                        </Button>
                    </div>
                </form>
            ) : (
                <p className={`mt-1 text-sm ${comment.isDeleted ? 'text-muted-foreground italic' : ''}`}>{comment.body}</p>
            )}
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

function threadStatusBadgeClass(status: ReviewThreadStatus) {
    const base = 'rounded-full border px-2 py-1 text-xs font-medium capitalize';

    if (status === 'resolved') {
        return `${base} border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-100`;
    }

    if (status === 'in_progress' || status === 'in_review') {
        return `${base} border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-800 dark:bg-sky-950/30 dark:text-sky-100`;
    }

    return `${base} text-muted-foreground`;
}

function threadStatusLabel(status: ReviewThreadStatus) {
    if (status === 'open') {
        return 'Active';
    }

    return status.replace('_', ' ');
}

function priorityLabel(priority: ReviewThreadPriority) {
    return priority.charAt(0).toUpperCase() + priority.slice(1);
}

function pinPosition(thread: ReviewThread, scroll: { x: number; y: number } | null, viewport: ViewportPreset) {
    const anchorScroll = thread.anchor.scroll ?? { x: 0, y: 0 };
    const currentScroll = scroll ?? { x: 0, y: 0 };

    return {
        left: `${thread.anchor.normalized.x * 100 - ((currentScroll.x - anchorScroll.x) / Math.max(1, viewport.width)) * 100}%`,
        top: `${thread.anchor.normalized.y * 100 - ((currentScroll.y - anchorScroll.y) / Math.max(1, viewport.height)) * 100}%`,
    };
}

function nextThreadStatuses(status: ReviewThreadStatus): ReviewThreadStatus[] {
    if (status === 'open') {
        return ['in_progress', 'resolved'];
    }

    if (status === 'in_progress') {
        return ['in_review', 'resolved'];
    }

    if (status === 'in_review') {
        return ['resolved'];
    }

    if (status === 'resolved') {
        return ['open'];
    }

    return [];
}

function initialBridgeState(src: string | null): ReviewTargetBridgeState {
    if (!src || !expectedBridgeOrigin(src)) {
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

function expectedBridgeOrigin(src: string | null) {
    if (!src) {
        return null;
    }

    try {
        const url = new URL(src);

        if (url.origin === window.location.origin) {
            return url.origin;
        }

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
        selection: payload.selection,
    };
}

function isBridgeEventType(value: unknown): value is BridgeEventType {
    return value === 'target:ready' || value === 'target:viewport' || value === 'target:scroll' || value === 'target:click';
}

function isViewport(value: unknown): value is { width: number; height: number } {
    return (
        typeof value === 'object' &&
        value !== null &&
        typeof (value as { width?: unknown }).width === 'number' &&
        typeof (value as { height?: unknown }).height === 'number' &&
        Number.isFinite((value as { width: number }).width) &&
        Number.isFinite((value as { height: number }).height) &&
        (value as { width: number }).width > 0 &&
        (value as { height: number }).height > 0 &&
        (value as { width: number }).width <= 10000 &&
        (value as { height: number }).height <= 10000
    );
}

function isScroll(value: unknown): value is { x: number; y: number } {
    return (
        typeof value === 'object' &&
        value !== null &&
        typeof (value as { x?: unknown }).x === 'number' &&
        typeof (value as { y?: unknown }).y === 'number' &&
        Number.isFinite((value as { x: number }).x) &&
        Number.isFinite((value as { y: number }).y) &&
        Math.abs((value as { x: number }).x) <= 100000 &&
        Math.abs((value as { y: number }).y) <= 100000
    );
}

function normalizeCoordinate(value: number) {
    return Math.round(value * 10_000) / 10_000;
}

function clamp(value: number, minimum: number, maximum: number) {
    return Math.min(Math.max(value, minimum), maximum);
}

function draftAnchorToFormPayload(anchor: ReviewDraftAnchor): FormDataConvertible {
    return {
        normalized: {
            x: anchor.normalized.x,
            y: anchor.normalized.y,
        },
        viewport: {
            width: anchor.viewport.width,
            height: anchor.viewport.height,
        },
        route: {
            path: anchor.route.path,
            title: anchor.route.title,
        },
        scroll: {
            x: anchor.scroll?.x ?? 0,
            y: anchor.scroll?.y ?? 0,
        },
        selection: anchor.selection
            ? {
                  rect: anchor.selection.rect,
                  text: anchor.selection.text,
                  selector: anchor.selection.selector,
              }
            : undefined,
    };
}

function MentionSuggestions({ suggestions, onSelect }: { suggestions: ReviewMentionSuggestion[]; onSelect: (token: string) => void }) {
    if (suggestions.length === 0) {
        return null;
    }

    return (
        <div className="mt-2">
            <div className="text-muted-foreground text-[11px] font-medium">Mention teammates</div>
            <div className="mt-1 flex flex-wrap gap-1.5">
                {suggestions.slice(0, 8).map((suggestion) => (
                    <button
                        key={suggestion.id}
                        type="button"
                        className="rounded-full bg-[#eef3ff] px-2.5 py-1 text-xs font-medium text-[#2563ff] hover:bg-[#dce7ff]"
                        onClick={() => onSelect(suggestion.token)}
                        title={`${suggestion.name} · ${suggestion.role}`}
                    >
                        @{suggestion.token}
                    </button>
                ))}
            </div>
        </div>
    );
}

function appendMention(currentBody: string, token: string) {
    const trimmedEnd = currentBody.replace(/\s+$/, '');
    const mention = `@${token}`;

    if (new RegExp(`(^|\\s)${escapeRegExp(mention)}($|\\s)`).test(currentBody)) {
        return currentBody;
    }

    return `${trimmedEnd}${trimmedEnd === '' ? '' : ' '}${mention} `;
}

function escapeRegExp(value: string) {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}
