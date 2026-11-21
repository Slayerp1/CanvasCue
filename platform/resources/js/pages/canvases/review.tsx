import AppLogoIcon from '@/components/app-logo-icon';
import { FinishReviewDialog } from '@/components/finish-review-dialog';
import { initials, otherViewers, PresenceAvatars, type PresenceMember } from '@/components/presence-avatars';
import { AssetReviewSurface } from '@/components/review/asset-review-surface';
import { ExportDialog } from '@/components/review/export-dialog';
import { GuestNameGate, useRequireGuestName } from '@/components/review/guest-name-gate';
import { KeyboardShortcutsDialog } from '@/components/review/keyboard-shortcuts';
import { ManageVersionsDialog } from '@/components/review/manage-versions-dialog';
import { NewVersionDialog } from '@/components/review/new-version-dialog';
import { DEFAULT_PHONE, deviceForWidth, DeviceRuler, ResizeHandle, ResponsiveToolbar } from '@/components/review/responsive-preview';
import { isTypingTarget, ReviewSidebar, STATUS_META, statusFilterDefault } from '@/components/review/review-sidebar';
import {
    appendMention,
    AttachmentPicker,
    firstAttachmentError,
    isThreadOnPage,
    MentionSuggestions,
    TeamOnlyToggle,
} from '@/components/review/thread-parts';
import { ShareModal } from '@/components/share-modal';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { COMMENT_CURSOR } from '@/lib/comment-cursor';
import {
    type CanvasReview,
    type ReviewAnchorSelection,
    type ReviewDraftAnchor,
    type ReviewTargetBridgeState,
    type ReviewThread,
    type ReviewThreadStatus,
    type ReviewVisibility,
    type ViewportPreset,
} from '@/types';
import { type FormDataConvertible } from '@inertiajs/core';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronDown,
    Download,
    Eye,
    FilePlus2,
    LoaderCircle,
    MessageSquare,
    MousePointer2,
    Pencil,
    RefreshCw,
    RotateCcw,
    Send,
    Smartphone,
    Smile,
    Tag,
    Type,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

interface CanvasReviewProps {
    canvas: CanvasReview;
    isGuest?: boolean;
    guestToken?: string | null;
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
    visibility: ReviewVisibility;
    attachments: File[];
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
    appliedWheel?: unknown;
    point?: { x: number; y: number };
    selection?: ReviewAnchorSelection;
    positions?: unknown;
};
type BridgeEventType = NonNullable<ReviewTargetBridgeState['type']> | 'target:click' | 'target:anchors';
/** Live on-screen pin positions reported by the target bridge (frame viewport pixels). */
type AnchorPosition = { x: number | null; y: number | null; resolved: boolean };

export default function CanvasReviewPage(props: CanvasReviewProps) {
    return (
        <GuestNameGate guestToken={props.isGuest ? (props.guestToken ?? null) : null} needsName={props.canvas.review.guest?.needsName === true}>
            <CanvasReviewSurface {...props} />
        </GuestNameGate>
    );
}

function CanvasReviewSurface({ canvas, isGuest = false, guestToken = null }: CanvasReviewProps) {
    const requireGuestName = useRequireGuestName();
    const [mode, setMode] = useState<ReviewMode>(canvas.review.mode);
    const [commentsOpen, setCommentsOpen] = useState(false);
    const [shortcutsOpen, setShortcutsOpen] = useState(false);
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
        visibility: 'public',
        attachments: [],
    });
    const [finishDialogOpen, setFinishDialogOpen] = useState(false);
    const reopenForm = useForm();
    const { auth } = usePage<{ auth: { user: { public_id?: string; name?: string } | null } }>().props;
    const currentUserId = auth.user?.public_id ?? null;
    const [presentMembers, setPresentMembers] = useState<PresenceMember[]>([]);
    const otherPresentMembers = useMemo(() => otherViewers(presentMembers, currentUserId), [presentMembers, currentUserId]);
    const latestDecision = canvas.review.decisions[0] ?? null;
    const [bridgeState, setBridgeState] = useState<ReviewTargetBridgeState>(() =>
        canvas.review.target.proxy.preferred && canvas.review.target.proxy.src
            ? { ...initialBridgeState(null), status: 'waiting', message: 'Waiting for the review proxy bridge.' }
            : initialBridgeState(canvas.review.target.iframe.src),
    );
    const targetFrameRef = useRef<HTMLIFrameElement | null>(null);
    const pendingWheelDelta = useRef({ x: 0, y: 0 });
    const connectedFrameSrcRef = useRef<string | null>(null);
    const [draftAnchor, setDraftAnchor] = useState<ReviewDraftAnchor | null>(null);
    // Where the draft popover sits in the review frame when that differs from the anchor (image/PDF canvases).
    const [draftFramePoint, setDraftFramePoint] = useState<{ x: number; y: number } | null>(null);
    const [newVersionOpen, setNewVersionOpen] = useState(false);
    const [manageVersionsOpen, setManageVersionsOpen] = useState(false);
    const [exportOpen, setExportOpen] = useState(false);
    // Older versions take replies only: Comment mode (new threads) is off while viewing one.
    const versionClosed = canvas.currentVersion.isLatest === false;
    // "Waiting on N reviewers" nudge for people who manage the canvas, once per browser session.
    const [nudge, setNudge] = useState<string | null>(null);
    const [sidebarTabRequest, setSidebarTabRequest] = useState<{ tab: 'comments' | 'activity' | 'next'; nonce: number } | null>(null);
    useEffect(() => {
        if (isGuest || canvas.review.capabilities?.manage !== true) return;
        const key = `canvascue:nudge:${canvas.id}`;
        try {
            if (window.sessionStorage.getItem(key)) return;
        } catch {
            // Storage unavailable: show the nudge anyway.
        }
        let cancelled = false;
        fetch(route('canvases.review.next-steps', canvas.id), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : null))
            .then((data) => {
                if (cancelled || !data) return;
                const waiting = (data.reviewers ?? []).filter(
                    (row: { status: string }) => row.status === 'invited' || row.status === 'opened',
                ).length;
                if (waiting > 0) setNudge(`Waiting on ${waiting} ${waiting === 1 ? 'reviewer' : 'reviewers'} to leave feedback`);
            })
            .catch(() => undefined);
        return () => {
            cancelled = true;
        };
    }, [canvas.id, isGuest, canvas.review.capabilities?.manage]);
    const dismissNudge = () => {
        setNudge(null);
        try {
            window.sessionStorage.setItem(`canvascue:nudge:${canvas.id}`, '1');
        } catch {
            // ignore
        }
    };
    // "Suggest text changes": the clicked element's full text (plain text elements only) and the edited version.
    const [suggestText, setSuggestText] = useState<string | null>(null);
    const editableText = (draftAnchor?.selection as { editableText?: string | null } | undefined)?.editableText ?? null;
    const suggestionReady = suggestText !== null && editableText !== null && suggestText.trim() !== '' && suggestText.trim() !== editableText;
    const [anchorPositions, setAnchorPositions] = useState<Record<string, AnchorPosition>>({});
    // True once the frame's bridge has reported live pin positions; older bridges never do.
    const [liveAnchorsSupported, setLiveAnchorsSupported] = useState(false);
    const [previewPinId, setPreviewPinId] = useState<string | null>(null);
    const [statusFilter, setStatusFilter] = useState<ReviewThreadStatus[]>(statusFilterDefault);
    const [activeThreadId, setActiveThreadId] = useState<string | null>(null);
    // Live copies of server state: realtime events update these instantly, and every server response
    // (including the debounced background sync) replaces them with authoritative data.
    const [liveThreads, setLiveThreads] = useState<ReviewThread[]>(canvas.review.threads);
    const [liveStatus, setLiveStatus] = useState<string>(canvas.status);
    useEffect(() => setLiveThreads(canvas.review.threads), [canvas.review.threads]);
    useEffect(() => setLiveStatus(canvas.status), [canvas.status]);
    const markThreadsReadLocally = useCallback((threadIds: string[] | 'all') => {
        setLiveThreads((current) =>
            current.map((thread) => (threadIds === 'all' || threadIds.includes(thread.id) ? { ...thread, unread: false } : thread)),
        );
    }, []);
    const unreadCount = liveThreads.filter((thread) => thread.unread).length;
    const isFinished = liveStatus === 'review_finished';
    // The dialog unmounts when the review finishes (before its own close callback runs), so make sure it
    // is closed whenever the review is finished; otherwise it would pop open again after Reopen.
    useEffect(() => {
        if (isFinished) setFinishDialogOpen(false);
    }, [isFinished]);

    // Responsive preview: phone/tablet widths on a grey stage, resizable by dragging the frame edge.
    const isResponsive = viewport.id !== 'desktop';
    const [lastResponsive, setLastResponsive] = useState<ViewportPreset>(DEFAULT_PHONE);
    // Read by the bridge message handler (registered once per frame) to tag new comments.
    const viewportModeRef = useRef(viewport.id);
    viewportModeRef.current = viewport.id;
    const [resizing, setResizing] = useState(false);
    const changeViewport = (next: ViewportPreset) => {
        setViewport(next);
        if (next.id !== 'desktop') setLastResponsive(next);
    };
    const frameStyle = useMemo(
        () =>
            isResponsive
                ? { width: `${viewport.width + 12}px`, maxWidth: '100%', flex: '1 1 auto', minHeight: 0 }
                : {
                      width: `${viewport.width}px`,
                      height: `${viewport.height}px`,
                      maxWidth: '100%',
                      // Fit above the footer so the review area never gets a second, nested scrollbar.
                      maxHeight: '100%',
                  },
        [viewport, isResponsive],
    );
    const iframeStateLabel = canvas.review.target.iframe.state.replace('_', ' ');
    // ADR-007: the separate-origin proxy is "preferred" and serves both Browse and Comment mode
    // (guests included). The legacy same-origin proxy is member-only and Comment-mode only.
    const proxyPreferred = canvas.review.target.proxy.preferred === true;
    const proxyOrigin = canvas.review.target.proxy.origin ?? null;
    // When a comment on another page is opened, the proxied frame navigates to that page's path.
    // A link like /l/{code}#/about/ opens the site on that page (Pastel-style deep links).
    const [proxyPathOverride, setProxyPathOverride] = useState<string | null>(() =>
        typeof window === 'undefined' ? null : pagePathFromHash(window.location.hash),
    );
    const baseProxyFrameSrc = isGuest && !proxyPreferred ? null : canvas.review.target.proxy.src;
    const proxyFrameSrc = proxyPathOverride && proxyOrigin && baseProxyFrameSrc ? proxyOrigin + proxyPathOverride : baseProxyFrameSrc;
    const useProxyFrame = proxyFrameSrc !== null && (mode === 'comment' || proxyPreferred);
    // Exact origin for postMessage in both directions; the legacy sandboxed proxy has an opaque ("null") origin.
    const proxyMessageOrigin = proxyOrigin ?? 'null';
    const proxyTargetOrigin = proxyOrigin ?? '*';
    // Image/PDF canvases review an uploaded file, never a website frame.
    const assetSource = canvas.asset ?? null;
    const frameSrc = assetSource ? null : useProxyFrame ? proxyFrameSrc : (canvas.review.target.iframe.src ?? proxyFrameSrc);
    const frameUsesProxy = proxyFrameSrc !== null && frameSrc === proxyFrameSrc;
    const frameSandbox = frameUsesProxy ? canvas.review.target.proxy.sandbox : canvas.review.target.iframe.sandbox;
    const canRenderTargetFrame = frameSrc !== null;

    // Live sites can take a while; show a loading state until the frame's load event. The bridge's
    // "ready" alone comes too early (many sites keep the page hidden until their own scripts finish),
    // but the load event waits for every image and tracker, so the overlay also clears a short grace
    // period (8 s) after the bridge connects: long enough for sites that reveal themselves with script, short
    // enough that one slow image or tracker does not hold the whole review hostage.
    const [frameLoading, setFrameLoading] = useState(true);
    useEffect(() => {
        if (!frameSrc) return;
        setFrameLoading(true);
        const fallback = window.setTimeout(() => setFrameLoading(false), 30_000);
        return () => window.clearTimeout(fallback);
    }, [frameSrc]);
    const bridgeConnected = bridgeState.status === 'connected';
    useEffect(() => {
        if (!frameLoading || !bridgeConnected) return;
        const grace = window.setTimeout(() => setFrameLoading(false), 8_000);
        return () => window.clearTimeout(grace);
    }, [frameLoading, bridgeConnected]);

    // Keep the address bar's "#/page/path" in step with the page shown, so a copied or bookmarked URL
    // reopens on the same page. replaceState: browsing the site must not fill the browser history.
    const shownPagePath = useRef<string | null>(null);
    useEffect(() => {
        if (assetSource || bridgeState.status !== 'connected' || !bridgeState.path?.startsWith('/')) return;
        shownPagePath.current = bridgeState.path;
        restorePageHash(bridgeState.path);
    }, [assetSource, bridgeState.status, bridgeState.path]);
    // Inertia rewrites the address without the fragment after every form submit (comment, reply, name),
    // which would make a reload open the site's home page; put the page back once the visit settles.
    // "?thread=" names the open comment, so the address can be copied or reloaded onto it (like the
    // page hash above); the server only honours it for comments this viewer may see.
    const shownThreadId = useRef<string | null>(null);
    useEffect(() => {
        shownThreadId.current = activeThreadId;
        restoreThreadParam(activeThreadId);
    }, [activeThreadId]);
    // Changing the "#/page" fires popstate, and Inertia then puts back the address of its last visit
    // (which may name a comment that has since been closed); re-apply the open comment afterwards.
    useEffect(() => {
        const reapply = () => window.setTimeout(() => restoreThreadParam(shownThreadId.current), 0);
        window.addEventListener('popstate', reapply);
        return () => window.removeEventListener('popstate', reapply);
    }, []);
    useEffect(
        () =>
            router.on('finish', () => {
                window.setTimeout(() => {
                    restoreThreadParam(shownThreadId.current);
                    if (shownPagePath.current) restorePageHash(shownPagePath.current);
                }, 0);
            }),
        [],
    );
    useEffect(() => {
        const onHashChange = () => {
            const path = pagePathFromHash(window.location.hash);
            if (path && path !== bridgeState.path) setProxyPathOverride(path);
        };
        window.addEventListener('hashchange', onHashChange);
        return () => window.removeEventListener('hashchange', onHashChange);
    }, [bridgeState.path]);

    function toggleReviewMode() {
        if (versionClosed && mode === 'browse') return;
        // A guest is asked for their name once, before they can start pinning comments.
        if (mode === 'browse') requireGuestName(switchReviewMode);
        else switchReviewMode();
    }

    function switchReviewMode() {
        pendingWheelDelta.current = { x: 0, y: 0 };
        // With the preferred proxy the same frame serves both modes and stays connected,
        // so only reset the bridge when switching modes reloads the frame.
        if (proxyPreferred) {
            setMode(mode === 'browse' ? 'comment' : 'browse');
            return;
        }
        setBridgeState({
            status: 'waiting',
            type: null,
            path: null,
            title: null,
            viewport: null,
            scroll: null,
            message: 'Waiting for the target bridge.',
        });
        setMode(mode === 'browse' ? 'comment' : 'browse');
    }

    // Selecting a comment shows the page at the width it was left at (phone, tablet or desktop),
    // so the pin lands on the layout the reviewer actually saw. Only when the selection changes.
    const lastFollowedThread = useRef<string | null>(null);
    useEffect(() => {
        if (!activeThreadId || activeThreadId === lastFollowedThread.current || assetSource) {
            lastFollowedThread.current = activeThreadId;
            return;
        }
        lastFollowedThread.current = activeThreadId;
        const commentViewport = liveThreads.find((thread) => thread.id === activeThreadId)?.anchor.viewport;
        const width = commentViewport?.width;
        if (!width || !Number.isFinite(width)) return;
        const next = viewportForComment(width, commentViewport?.mode ?? null, canvas.review.viewportPresets);
        if (!next) return;
        if (next.id === viewport.id && next.width === viewport.width) return;
        changeViewport(next);
        // changeViewport and viewport are read on purpose without re-running for them.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [activeThreadId]);

    useEffect(() => {
        if (versionClosed && mode === 'comment') setMode('browse');
    }, [versionClosed, mode]);

    // Review-wide shortcuts. J/K/R/Esc inside the sidebar are handled by ReviewSidebar.
    useEffect(() => {
        function onKey(event: KeyboardEvent) {
            if (isTypingTarget(event.target as HTMLElement | null) || event.metaKey || event.ctrlKey) return;
            if (event.altKey && event.code === 'KeyC') {
                event.preventDefault();
                toggleReviewMode();
                return;
            }
            if (event.altKey) return;
            if (event.key === '?') {
                event.preventDefault();
                setShortcutsOpen(true);
                return;
            }
            if (!commentsOpen && (event.key === 'j' || event.key === 'k')) {
                const listed = liveThreads.filter((thread) => statusFilter.includes(thread.status));
                const next = event.key === 'j' ? listed[0] : listed[listed.length - 1];
                setCommentsOpen(true);
                if (next) setActiveThreadId(next.id);
            }
        }
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    useEffect(() => {
        if (typeof window === 'undefined' || isGuest) return;

        const echo = window.Echo;
        if (!echo) return;

        const channel = echo.join(`canvas.${canvas.id}`);

        channel
            .here((members: PresenceMember[]) => setPresentMembers(members))
            .joining((member: PresenceMember) => setPresentMembers((current) => [...current.filter((m) => m.id !== member.id), member]))
            .leaving((member: PresenceMember) => setPresentMembers((current) => current.filter((m) => m.id !== member.id)));

        const reloadData = () => {
            router.reload({ only: ['canvas'] });
        };

        // Events carry only IDs. Fetch the changed thread through an authorized endpoint and apply it at
        // once (fast, and nothing is shown to a viewer who lost access), then reconcile with a full sync
        // once events go quiet so counts and decisions stay authoritative.
        let syncTimer: number | undefined;
        const scheduleSync = () => {
            window.clearTimeout(syncTimer);
            syncTimer = window.setTimeout(reloadData, 1500);
        };
        const refreshThread = async (threadId: unknown) => {
            if (typeof threadId !== 'string' || !/^[0-9A-Z]{26}$/.test(threadId)) return;
            try {
                const response = await fetch(route('review.comment-threads.show', threadId), {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                if (response.ok) {
                    const data = (await response.json()) as { thread?: unknown };
                    if (isThreadPayload(data.thread)) {
                        const thread = data.thread;
                        setLiveThreads((current) => upsertThread(current, thread));
                    }
                } else if (response.status === 403 || response.status === 404) {
                    // Deleted, moved out of reach, or access revoked: drop it and let a full reload decide.
                    setLiveThreads((current) => current.filter((thread) => thread.id !== threadId));
                    reloadData();
                    return;
                }
            } catch {
                // Network hiccup: the scheduled sync below still reconciles.
            }
            scheduleSync();
        };
        const onThread = (event: { thread_id?: unknown }) => {
            void refreshThread(event.thread_id);
        };
        const onComment = (event: { thread_id?: unknown }) => {
            void refreshThread(event.thread_id);
        };
        const onReviewStatus = (event: { canvas?: { status?: unknown } }) => {
            if (typeof event.canvas?.status === 'string') setLiveStatus(event.canvas.status);
            scheduleSync();
        };

        channel
            .listen('CommentThreadCreated', onThread)
            .listen('CommentThreadUpdated', onThread)
            .listen('CommentThreadStatusUpdated', onThread)
            .listen('CommentThreadTriageUpdated', onThread)
            .listen('CommentCreated', onComment)
            .listen('CommentUpdated', onComment)
            .listen('CommentDeleted', onComment)
            .listen('ReviewFinished', onReviewStatus)
            .listen('ReviewReopened', onReviewStatus);

        let hasSubscribed = false;
        let needsResync = false;
        const markDisconnected = () => {
            needsResync = true;
        };
        const resyncIfNeeded = () => {
            if (!needsResync) return;

            needsResync = false;
            reloadData();
        };

        channel.subscribed(() => {
            if (hasSubscribed) {
                needsResync = true;
                resyncIfNeeded();
            }

            hasSubscribed = true;
        });
        const clearPresenceOnDisconnect = () => {
            markDisconnected();
            setPresentMembers([]);
        };
        window.addEventListener('offline', clearPresenceOnDisconnect);
        window.addEventListener('online', resyncIfNeeded);

        return () => {
            window.removeEventListener('offline', clearPresenceOnDisconnect);
            setPresentMembers([]);
            window.removeEventListener('online', resyncIfNeeded);
            window.clearTimeout(syncTimer);
            echo.leave(`canvas.${canvas.id}`);
        };
    }, [canvas.id, isGuest]);

    useEffect(() => {
        if (canvas.review.highlightedThreadId) {
            setCommentsOpen(true);
            setActiveThreadId(canvas.review.highlightedThreadId);
        }
    }, [canvas.review.highlightedThreadId]);

    useEffect(() => {
        const expectedOrigin = frameUsesProxy ? proxyMessageOrigin : expectedBridgeOrigin(frameSrc);

        if (!expectedOrigin) {
            setBridgeState(initialBridgeState(frameSrc));
            setDraftAnchor(null);
            return;
        }

        // Reset only when a different document loads; a mode switch on the same frame keeps the connection.
        if (connectedFrameSrcRef.current !== frameSrc) {
            connectedFrameSrcRef.current = frameSrc;
            setBridgeState({
                status: 'waiting',
                type: null,
                path: null,
                title: null,
                viewport: null,
                scroll: null,
                message: 'Waiting for a local fixture bridge message.',
            });
        }
        setDraftAnchor(null);

        function handleMessage(event: MessageEvent<BridgeMessage>) {
            // Live sites post their own messages (analytics, cookie banners, embeds). Anything that is not
            // on the bridge channel is none of our business: drop it without touching the bridge state.
            if (!event.data || typeof event.data !== 'object' || (event.data as { channel?: unknown }).channel !== 'canvascue.target-bridge') {
                return;
            }

            // A rejected bridge message is reported, but never knocks a connected bridge offline.
            const reject = (message: string) =>
                setBridgeState((current) => ({
                    ...current,
                    status: current.status === 'connected' ? 'connected' : 'ignored',
                    message,
                }));

            const iframe = document.querySelector('iframe');

            if (!iframe || event.source !== iframe.contentWindow) {
                reject('Ignored a bridge message from an unexpected frame.');
                return;
            }

            if (event.origin !== expectedOrigin) {
                reject('Ignored a bridge message from an unexpected origin.');
                return;
            }

            const parsed = parseBridgeMessage(event.data);

            if (!parsed) {
                reject('Ignored an invalid bridge message.');
                return;
            }

            if (parsed.type === 'target:click') {
                if (mode !== 'comment' || !canRenderTargetFrame) {
                    return;
                }
                // Current bridges send the exact click point plus an element anchor. Older bridges (e.g. the
                // review fixtures) send only the clicked element's on-screen rect: use its centre instead.
                const legacy = parsed.selection as unknown as
                    | { rect?: { x: number; y: number; width: number; height: number }; text?: string | null; selector?: string }
                    | undefined;
                const point =
                    parsed.point ??
                    (legacy?.rect && isPoint(legacy.rect)
                        ? { x: legacy.rect.x + (legacy.rect.width ?? 0) / 2, y: legacy.rect.y + (legacy.rect.height ?? 0) / 2 }
                        : null);
                if (!point) return;

                // The pin goes exactly where the reviewer clicked (frame viewport pixels -> 0..1).
                const iframeRect = iframe.getBoundingClientRect();
                const x = point.x / Math.max(1, iframeRect.width);
                const y = point.y / Math.max(1, iframeRect.height);
                const clickScroll = parsed.scroll ?? bridgeState.scroll ?? { x: 0, y: 0 };
                const selection: ReviewAnchorSelection | null = parsed.point
                    ? (parsed.selection ?? null)
                    : legacy
                      ? {
                            selector: legacy.selector ?? '',
                            text: legacy.text ?? null,
                            offset: { x: 0.5, y: 0.5 },
                            document: { x: point.x + clickScroll.x, y: point.y + clickScroll.y },
                        }
                      : null;

                const nextDraftAnchor = {
                    normalized: { x: clamp(x, 0, 1), y: clamp(y, 0, 1) },
                    viewport: {
                        width: Math.round(iframeRect.width),
                        height: Math.round(iframeRect.height),
                        mode: viewportModeRef.current,
                    },
                    route: {
                        path: parsed.path ?? bridgeState.path,
                        title: parsed.title ?? bridgeState.title,
                    },
                    scroll: parsed.scroll ?? bridgeState.scroll,
                    selection: selection ?? undefined,
                };

                setDraftAnchor(nextDraftAnchor);
                setDraftFramePoint(null);
                setActiveThreadId(null);
                commentThreadForm.setData('anchor', draftAnchorToFormPayload(nextDraftAnchor));
                return; // don't update general bridge state for a click
            }

            if (parsed.type === 'target:anchors') {
                const next = parseAnchorPositions(parsed.positions);
                setLiveAnchorsSupported(true);
                setAnchorPositions((current) => (sameAnchorPositions(current, next) ? current : next));
                setBridgeState((current) => ({ ...current, viewport: parsed.viewport, scroll: parsed.scroll }));
                return;
            }

            if (parsed.type === 'target:scroll' && parsed.appliedWheel) {
                pendingWheelDelta.current = { x: 0, y: 0 };
            }

            if (parsed.type === 'target:ready' && iframe.contentWindow) {
                iframe.contentWindow.postMessage(
                    {
                        channel: 'canvascue.parent',
                        version: 1,
                        type: 'mode:change',
                        payload: { mode },
                    },
                    frameUsesProxy ? proxyTargetOrigin : expectedOrigin,
                );

                const pendingWheel = pendingWheelDelta.current;
                if (pendingWheel.x !== 0 || pendingWheel.y !== 0) {
                    pendingWheelDelta.current = { x: 0, y: 0 };
                    iframe.contentWindow.postMessage(
                        {
                            channel: 'canvascue.parent',
                            version: 1,
                            type: 'scroll:by',
                            payload: pendingWheel,
                        },
                        frameUsesProxy ? proxyTargetOrigin : expectedOrigin,
                    );
                }
            }

            setBridgeState((current) => {
                // The fixture retries target:ready while the parent listener
                // attaches. Do not let those retries overwrite newer scroll,
                // viewport, or click state.
                if (parsed.type === 'target:click' || parsed.type === 'target:anchors') {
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
                    message: 'Bridge connected; the page is reporting its state.',
                };
            });
        }

        window.addEventListener('message', handleMessage);

        return () => window.removeEventListener('message', handleMessage);
    }, [frameSrc, mode, canRenderTargetFrame, frameUsesProxy, proxyMessageOrigin, proxyTargetOrigin]);

    // Pins on the current page, sent to the bridge so it can report their live on-screen positions.
    const pageAnchors = useMemo(
        () =>
            liveThreads
                .filter((thread) => isThreadOnPage(thread.anchor.route.path, bridgeState.path))
                .map((thread) => ({
                    id: thread.id,
                    selector: thread.anchor.element?.selector ?? '',
                    offset: thread.anchor.element?.offset ?? null,
                    document: thread.anchor.document ?? null,
                })),
        [liveThreads, bridgeState.path],
    );

    useEffect(() => {
        const iframe = targetFrameRef.current;
        if (bridgeState.status !== 'connected' || !iframe?.contentWindow) return;
        const targetOrigin = frameUsesProxy ? proxyTargetOrigin : expectedBridgeOrigin(frameSrc);
        if (!targetOrigin) return;
        iframe.contentWindow.postMessage(
            { channel: 'canvascue.parent', version: 1, type: 'anchors:set', payload: { anchors: pageAnchors } },
            targetOrigin,
        );
    }, [pageAnchors, bridgeState.status, frameSrc, frameUsesProxy, proxyTargetOrigin]);

    useEffect(() => {
        setAnchorPositions({});
    }, [frameSrc, bridgeState.path]);

    useEffect(() => {
        setLiveAnchorsSupported(false);
    }, [frameSrc]);

    // Opening a comment focuses it in the page: navigate to its page if needed, then scroll to and
    // spotlight its element. Closing the comment clears the spotlight.
    useEffect(() => {
        const iframe = targetFrameRef.current;
        if (bridgeState.status !== 'connected' || !iframe?.contentWindow) return;
        const targetOrigin = frameUsesProxy ? proxyTargetOrigin : expectedBridgeOrigin(frameSrc);
        if (!targetOrigin) return;
        const thread = activeThreadId ? liveThreads.find((candidate) => candidate.id === activeThreadId) : null;
        const threadPath = thread?.anchor.route.path ?? null;

        if (thread && threadPath && !isThreadOnPage(threadPath, bridgeState.path) && proxyPreferred && proxyOrigin) {
            setProxyPathOverride(threadPath);
            return;
        }

        iframe.contentWindow.postMessage(
            { channel: 'canvascue.parent', version: 1, type: 'anchor:focus', payload: { id: thread ? thread.id : null } },
            targetOrigin,
        );
    }, [
        activeThreadId,
        bridgeState.status,
        bridgeState.path,
        pageAnchors,
        frameSrc,
        frameUsesProxy,
        proxyTargetOrigin,
        proxyPreferred,
        proxyOrigin,
        liveThreads,
    ]);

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
                frameUsesProxy ? proxyTargetOrigin : '*',
            );
        }
    }, [mode, frameUsesProxy, proxyTargetOrigin]);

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
                mode: viewport.id,
            },
            route: {
                path: bridgeState.path,
                title: bridgeState.title,
            },
            scroll: bridgeState.scroll,
        };

        setDraftAnchor(nextDraftAnchor);
        setDraftFramePoint(null);
        setActiveThreadId(null);
        commentThreadForm.setData('anchor', draftAnchorToFormPayload(nextDraftAnchor));
    }

    function forwardTargetWheel(event: React.WheelEvent<HTMLDivElement>) {
        if (!canRenderTargetFrame || !frameSrc) {
            return;
        }

        const iframe = targetFrameRef.current;
        const targetOrigin = frameUsesProxy ? proxyTargetOrigin : expectedBridgeOrigin(frameSrc);

        if (!(iframe instanceof HTMLIFrameElement) || !iframe.contentWindow) {
            return;
        }

        if (frameUsesProxy && bridgeState.status !== 'connected') {
            event.preventDefault();
            pendingWheelDelta.current = {
                x: clamp(pendingWheelDelta.current.x + event.deltaX, -4000, 4000),
                y: clamp(pendingWheelDelta.current.y + event.deltaY, -4000, 4000),
            };
            iframe.contentWindow.postMessage(
                {
                    channel: 'canvascue.parent',
                    version: 1,
                    type: 'scroll:by',
                    payload: pendingWheelDelta.current,
                },
                frameUsesProxy ? proxyTargetOrigin : '*',
            );
            return;
        }

        if (targetOrigin && bridgeState.status === 'connected') {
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
            return;
        }

        // A cross-origin iframe cannot be scrolled programmatically unless it
        // implements the target bridge. Briefly expose the native iframe so
        // the remaining wheel/trackpad gesture reaches its own scroll area.
        const overlay = event.currentTarget;
        overlay.style.pointerEvents = 'none';
        window.setTimeout(() => {
            if (overlay.isConnected) {
                overlay.style.pointerEvents = 'auto';
            }
        }, 750);
    }

    function initializeTargetBridge(event: React.SyntheticEvent<HTMLIFrameElement>) {
        const iframe = event.currentTarget;
        const targetOrigin = frameUsesProxy ? proxyTargetOrigin : expectedBridgeOrigin(frameSrc);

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
        iframe.contentWindow.postMessage(
            {
                channel: 'canvascue.parent',
                version: 1,
                type: 'mode:change',
                payload: { mode },
            },
            targetOrigin,
        );

        const pendingWheel = pendingWheelDelta.current;
        if (pendingWheel.x !== 0 || pendingWheel.y !== 0) {
            iframe.contentWindow.postMessage(
                {
                    channel: 'canvascue.parent',
                    version: 1,
                    type: 'scroll:by',
                    payload: pendingWheel,
                },
                targetOrigin,
            );
        }
    }

    function postToTargetFrame(type: string, payload: Record<string, unknown> = {}) {
        const frame = targetFrameRef.current;
        if (!(frame instanceof HTMLIFrameElement) || !frame.contentWindow || !frameSrc) return;
        const targetOrigin = frameUsesProxy ? proxyTargetOrigin : expectedBridgeOrigin(frameSrc);
        if (!targetOrigin) return;
        frame.contentWindow.postMessage({ channel: 'canvascue.parent', version: 1, type, payload }, targetOrigin);
    }

    function previewSuggestion(text: string) {
        const selector = draftAnchor?.selection?.selector;
        if (selector) postToTargetFrame('suggest:preview', { selector, text });
    }

    function clearSuggestionPreview() {
        postToTargetFrame('suggest:clear');
    }

    function submitCommentThread(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        commentThreadForm.transform((data) => ({
            ...data,
            suggestion: suggestionReady ? { original: editableText, suggested: suggestText!.trim() } : undefined,
        }));

        if (!draftAnchor) {
            commentThreadForm.setError('anchor', 'Create a draft anchor before saving a comment.');
            return;
        }

        commentThreadForm.setData('anchor', draftAnchorToFormPayload(draftAnchor));
        const storeThreadUrl =
            isGuest && guestToken
                ? route('guest.canvases.comment-threads.store', { token: guestToken })
                : route('canvases.review.comment-threads.store', canvas.id);

        commentThreadForm.post(storeThreadUrl, {
            preserveScroll: true,
            // Keep the review as it is: without this Inertia rebuilds the page, which sends the site back
            // to its home page and closes the sidebar.
            preserveState: true,
            onSuccess: (page) => {
                setDraftAnchor(null);
                commentThreadForm.reset();
                // Open the new comment in the sidebar, like Pastel.
                const createdThreadId = (page.props.flash as { createdThreadId?: string | null } | undefined)?.createdThreadId ?? null;
                if (createdThreadId) setCommentsOpen(true);
                setActiveThreadId(createdThreadId);
            },
        });
    }

    // A new or closed draft ends any text suggestion and restores the page.
    useEffect(() => {
        setSuggestText(null);
        clearSuggestionPreview();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [draftAnchor]);

    return (
        <div className="flex min-h-screen flex-col bg-white text-[#242424]">
            <Head title={`Review ${canvas.title}`} />

            <header className="sr-only">
                <div className="min-w-0">
                    <div className="text-muted-foreground truncate text-xs">
                        {canvas.workspace.name}
                        {canvas.project ? ` / ${canvas.project.name}` : ''}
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
                    {!isGuest && (
                        <>
                            <Button asChild variant="outline" size="sm">
                                <Link href={route('canvases.show', canvas.id)}>Canvas details</Link>
                            </Button>
                            <Button asChild variant="outline" size="sm">
                                <Link href={route('dashboard')}>Dashboard</Link>
                            </Button>
                        </>
                    )}
                </div>
            </header>

            <main className="relative flex h-[calc(100vh-104px)] min-h-0 shrink-0 flex-row xl:h-[calc(100vh-60px)]">
                {commentsOpen && (
                    <ReviewSidebar
                        threads={liveThreads}
                        statusFilter={statusFilter}
                        onStatusFilterChange={setStatusFilter}
                        currentPath={bridgeState.path}
                        activeThreadId={activeThreadId}
                        onSelectThread={(threadId) => {
                            setActiveThreadId(threadId);
                            setDraftAnchor(null);
                        }}
                        onClose={() => {
                            setCommentsOpen(false);
                            setActiveThreadId(null);
                        }}
                        isGuest={isGuest}
                        guestToken={isGuest ? guestToken : null}
                        assignees={canvas.review.assignees}
                        availableLabels={canvas.review.availableLabels}
                        mentionSuggestions={canvas.review.mentionSuggestions}
                        canvasId={canvas.id}
                        canManage={!isGuest && canvas.review.capabilities.manage === true}
                        siteUrl={canvas.asset ? null : canvas.normalizedUrl || null}
                        tabRequest={sidebarTabRequest}
                        onThreadsRead={markThreadsReadLocally}
                    />
                )}
                <section className="flex min-w-0 flex-1 flex-col overflow-hidden bg-white">
                    <div className="hidden">
                        <div className="flex flex-wrap gap-2">
                            {canvas.review.viewportPresets.map((preset) => (
                                <Button
                                    key={preset.id}
                                    type="button"
                                    size="sm"
                                    variant={viewport.id === preset.id ? 'default' : 'outline'}
                                    onClick={() => changeViewport(preset)}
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

                    {versionClosed && (
                        <div
                            role="status"
                            className="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 border-b border-amber-200 bg-amber-50 px-3 py-1.5 text-[13px] text-amber-950"
                        >
                            <span>
                                You are viewing Version {canvas.currentVersion.versionNumber}
                                {canvas.currentVersion.name ? ` · ${canvas.currentVersion.name}` : ''}. It is closed for new comments; replies still
                                work.
                            </span>
                            <Link href={route('canvases.review', canvas.id)} className="font-medium text-[#0F766E] underline underline-offset-2">
                                Go to the latest version
                            </Link>
                        </div>
                    )}
                    <div
                        className={
                            isResponsive
                                ? 'flex min-h-0 flex-1 flex-col items-center overflow-auto bg-[#ebe9e6] px-6 pb-4'
                                : 'flex flex-1 overflow-auto bg-white'
                        }
                        data-testid="review-stage"
                    >
                        {isResponsive && <ResponsiveToolbar viewport={viewport} onChange={changeViewport} />}
                        {isResponsive && <DeviceRuler width={viewport.width} visible={resizing} />}
                        <div
                            className="relative mx-auto border-[6px] border-[#0F766E] bg-white shadow-none"
                            style={frameStyle}
                            data-testid="review-frame"
                        >
                            {isResponsive && (
                                <ResizeHandle viewport={viewport} onChange={changeViewport} resizing={resizing} onResizingChange={setResizing} />
                            )}
                            <div className="flex h-full flex-col">
                                <div className="hidden">
                                    <div className="min-w-0 truncate">
                                        <span className="text-muted-foreground">Target:</span>{' '}
                                        <span className="break-all">{canvas.review.target.finalUrl ?? canvas.normalizedUrl}</span>
                                    </div>
                                    <div className="rounded-full border px-2 py-1 text-xs capitalize">{mode} mode</div>
                                </div>

                                <div className="relative grid flex-1 place-items-center overflow-hidden p-8 text-center">
                                    {assetSource ? (
                                        <AssetReviewSurface
                                            asset={assetSource}
                                            canvasId={canvas.id}
                                            canManage={!isGuest && canvas.review.capabilities?.manage === true}
                                            canEditImages={!isGuest && canvas.review.capabilities?.manage === true && !versionClosed}
                                            title={canvas.title}
                                            mode={mode}
                                            threads={liveThreads}
                                            statusFilter={statusFilter}
                                            activeThreadId={activeThreadId}
                                            draft={draftAnchor}
                                            canComment={!isFinished}
                                            onDraft={({ anchor, framePoint }) => {
                                                setDraftAnchor(anchor);
                                                setDraftFramePoint(framePoint);
                                                setActiveThreadId(null);
                                                commentThreadForm.setData('anchor', draftAnchorToFormPayload(anchor));
                                            }}
                                            onSelectThread={(threadId) => {
                                                setCommentsOpen(true);
                                                setActiveThreadId(threadId);
                                                setDraftAnchor(null);
                                            }}
                                        />
                                    ) : canvas.type === 'site' && !canvas.review.target.proxy.canAttempt ? (
                                        <div role="status" className="grid max-w-md gap-2 text-left text-[14px] text-[#3f3b37]">
                                            <p className="text-[16px] font-semibold text-[#242424]">This uploaded site can't be shown here yet</p>
                                            <p>{canvas.review.target.proxy.safeMessage}</p>
                                        </div>
                                    ) : canvas.extensionOnly ? (
                                        <div role="status" className="grid max-w-md gap-3 text-left text-[14px] text-[#3f3b37]">
                                            <p className="text-[16px] font-semibold text-[#242424]">Review this site with the browser extension</p>
                                            <p>
                                                {canvas.normalizedUrl} is a private site, so CanvasCue doesn't load it. Open it in Chrome with the
                                                CanvasCue extension to view pins and leave comments. Everything you post there shows up in the sidebar
                                                here.
                                            </p>
                                            <div className="flex flex-wrap gap-2">
                                                <a
                                                    href={canvas.normalizedUrl}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="rounded-md bg-[#0F766E] px-3 py-1.5 text-[13px] font-medium text-white hover:bg-[#115E59]"
                                                >
                                                    Open the site
                                                </a>
                                                {!isGuest && (
                                                    <Link
                                                        href={route('browser-extension.edit')}
                                                        className="rounded-md border border-[#e2e0dd] px-3 py-1.5 text-[13px] font-medium text-[#242424] hover:bg-[#f5f4f2]"
                                                    >
                                                        Set up the extension
                                                    </Link>
                                                )}
                                            </div>
                                        </div>
                                    ) : canRenderTargetFrame ? (
                                        <>
                                            <iframe
                                                ref={targetFrameRef}
                                                key={frameUsesProxy ? 'proxy-frame' : 'direct-frame'}
                                                data-testid="fixture-frame"
                                                title={`${canvas.title} review preview`}
                                                src={frameSrc ?? undefined}
                                                sandbox={frameSandbox.join(' ')}
                                                referrerPolicy="no-referrer"
                                                onLoad={(event) => {
                                                    setFrameLoading(false);
                                                    initializeTargetBridge(event);
                                                }}
                                                className="absolute inset-0 h-full w-full border-0 bg-white"
                                            />
                                            {frameLoading && (
                                                <div
                                                    role="status"
                                                    data-testid="frame-loading"
                                                    className="pointer-events-none absolute inset-0 z-10 grid place-items-center bg-white/90"
                                                >
                                                    <span className="flex items-center gap-2 text-[13px] text-[#6b6661]">
                                                        <LoaderCircle className="size-4 animate-spin text-[#0F766E]" aria-hidden="true" />
                                                        Loading{' '}
                                                        {(() => {
                                                            if (canvas.type === 'site') return 'the uploaded site';
                                                            try {
                                                                return new URL(canvas.normalizedUrl ?? '').hostname;
                                                            } catch {
                                                                return 'the website';
                                                            }
                                                        })()}
                                                        …
                                                    </span>
                                                </div>
                                            )}
                                        </>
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
                                                <p className="mt-3 rounded-md border border-teal-200 bg-teal-50 p-3 text-sm text-teal-950">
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
                                            style={{ cursor: mode === 'comment' ? COMMENT_CURSOR : 'auto' }}
                                        >
                                            {liveThreads.map((thread) => {
                                                if (!statusFilter.includes(thread.status) && activeThreadId !== thread.id) return null;
                                                const placement = livePinStyle(
                                                    thread,
                                                    anchorPositions[thread.id],
                                                    bridgeState,
                                                    viewport,
                                                    liveAnchorsSupported,
                                                );
                                                if (!placement) return null;
                                                const { style, edge } = placement;
                                                const isActive = activeThreadId === thread.id || canvas.review.highlightedThreadId === thread.id;
                                                const meta = STATUS_META[thread.status];
                                                return (
                                                    <div
                                                        key={thread.id}
                                                        className="pointer-events-auto absolute"
                                                        onWheel={forwardTargetWheel}
                                                        onMouseEnter={() => setPreviewPinId(thread.id)}
                                                        onMouseLeave={() => setPreviewPinId((current) => (current === thread.id ? null : current))}
                                                        style={style}
                                                    >
                                                        <button
                                                            type="button"
                                                            aria-label={`View thread ${thread.number ?? ''}${thread.visibility === 'team' ? ' (team only)' : ''}${edge ? `, ${EDGE_LABEL[edge]}` : ''}`.trim()}
                                                            data-edge={edge ?? undefined}
                                                            aria-pressed={isActive}
                                                            aria-describedby={previewPinId === thread.id ? `pin-preview-${thread.id}` : undefined}
                                                            onFocus={() => setPreviewPinId(thread.id)}
                                                            onBlur={() => setPreviewPinId((current) => (current === thread.id ? null : current))}
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                setCommentsOpen(true);
                                                                setActiveThreadId(thread.id);
                                                                setDraftAnchor(null);
                                                            }}
                                                            className={`absolute flex size-7 -translate-x-1/2 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full text-[11px] font-semibold text-white shadow-md transition-transform hover:scale-110 focus-visible:outline-none ${
                                                                isActive
                                                                    ? `z-10 scale-110 ring-4 ${thread.visibility === 'team' ? 'ring-[#facc15]' : 'ring-white'}`
                                                                    : thread.visibility === 'team'
                                                                      ? 'ring-2 ring-[#facc15]'
                                                                      : 'ring-2 ring-white/90'
                                                            } ${thread.status === 'resolved' && !isActive ? 'opacity-75' : ''} ${edge ? 'opacity-85' : ''}`}
                                                            style={{ backgroundColor: meta.color }}
                                                        >
                                                            {thread.number ?? '•'}
                                                        </button>
                                                        {edge && (
                                                            <span
                                                                aria-hidden="true"
                                                                className={`pointer-events-none absolute text-[10px] leading-none ${EDGE_ARROW_POSITION[edge]}`}
                                                                style={{ color: meta.color }}
                                                            >
                                                                {EDGE_ARROW[edge]}
                                                            </span>
                                                        )}
                                                        {/* Hover/focus preview, rendered only for the pin in question */}
                                                        {previewPinId === thread.id && !isActive && (
                                                            <div
                                                                role="tooltip"
                                                                id={`pin-preview-${thread.id}`}
                                                                className="pointer-events-none absolute top-4 left-4 z-20 w-60 rounded-lg border border-[#e7e5e2] bg-white p-2.5 text-left shadow-lg"
                                                            >
                                                                <div className="flex items-center gap-1.5 text-[12px]">
                                                                    <span className="font-semibold text-[#242424]">{thread.creator.name}</span>
                                                                    <span className="text-[#8a847e]">
                                                                        {thread.createdAt
                                                                            ? new Date(thread.createdAt).toLocaleDateString(undefined, {
                                                                                  month: 'short',
                                                                                  day: 'numeric',
                                                                              })
                                                                            : ''}
                                                                    </span>
                                                                </div>
                                                                <p className="mt-1 line-clamp-3 text-[12px] leading-snug text-[#3f3b37]">
                                                                    {thread.firstComment?.body || thread.title || ''}
                                                                </p>
                                                            </div>
                                                        )}
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}

                                    {mode === 'comment' && (
                                        <div
                                            data-testid="comment-overlay"
                                            className="absolute inset-0 z-10"
                                            onClick={captureDraftAnchor}
                                            onWheel={forwardTargetWheel}
                                            style={{
                                                cursor: COMMENT_CURSOR,
                                                pointerEvents: bridgeState.status === 'connected' || assetSource ? 'none' : 'auto',
                                            }}
                                        >
                                            <div className="bg-primary text-primary-foreground absolute top-4 left-4 rounded-full px-3 py-1 text-xs font-medium">
                                                Click to draft an anchor
                                            </div>
                                            {draftAnchor && (
                                                <div
                                                    className="pointer-events-auto absolute z-40"
                                                    style={{
                                                        left: `${(draftFramePoint ?? draftAnchor.normalized).x * 100}%`,
                                                        top: `${(draftFramePoint ?? draftAnchor.normalized).y * 100}%`,
                                                    }}
                                                    onClick={(e) => e.stopPropagation()}
                                                >
                                                    <div className="bg-primary ring-background absolute size-5 -translate-x-1/2 -translate-y-1/2 rounded-full ring-4" />
                                                    <div
                                                        className="absolute w-[min(340px,calc(100vw-3rem))] overflow-hidden rounded-[16px] border border-[#eaeaea] bg-white shadow-[0_12px_40px_rgb(0,0,0,0.12)]"
                                                        style={{
                                                            left: (draftFramePoint ?? draftAnchor.normalized).x > 0.72 ? 'auto' : '1.5rem',
                                                            right: (draftFramePoint ?? draftAnchor.normalized).x > 0.72 ? '1.5rem' : 'auto',
                                                            top: (draftFramePoint ?? draftAnchor.normalized).y > 0.65 ? 'auto' : '-20px',
                                                            bottom: (draftFramePoint ?? draftAnchor.normalized).y > 0.65 ? '1.5rem' : 'auto',
                                                        }}
                                                    >
                                                        <form data-testid="draft-anchor-form" onSubmit={submitCommentThread}>
                                                            {editableText !== null && suggestText === null && (
                                                                <div className="border-b border-[#f1f1f1] bg-[#fdfdfd] p-1.5">
                                                                    <Button
                                                                        type="button"
                                                                        variant="default"
                                                                        onClick={() => {
                                                                            setSuggestText(editableText);
                                                                            previewSuggestion(editableText);
                                                                        }}
                                                                        className="h-8 w-full justify-start rounded-xl bg-[#0F766E] text-xs font-medium text-white hover:bg-[#115E59]"
                                                                    >
                                                                        <Type className="mr-2 size-3.5" />
                                                                        Suggest text changes
                                                                    </Button>
                                                                </div>
                                                            )}
                                                            {suggestText !== null && editableText !== null && (
                                                                <div className="border-b border-[#f1f1f1] bg-[#f7fdfb] p-3">
                                                                    <label
                                                                        htmlFor="suggested-text"
                                                                        className="mb-1 block text-[11px] font-semibold tracking-wide text-[#0F766E] uppercase"
                                                                    >
                                                                        Suggested text
                                                                    </label>
                                                                    <textarea
                                                                        id="suggested-text"
                                                                        autoFocus
                                                                        value={suggestText}
                                                                        maxLength={2000}
                                                                        onChange={(event) => {
                                                                            setSuggestText(event.target.value);
                                                                            previewSuggestion(event.target.value);
                                                                        }}
                                                                        className="min-h-[60px] w-full resize-y rounded-md border border-[#9FCFC8] bg-white p-2 text-[13px] leading-relaxed text-gray-800 focus:border-[#0F766E] focus:ring-1 focus:ring-[#0F766E]"
                                                                    />
                                                                    <div className="mt-1 flex items-center justify-between text-[11px] text-gray-500">
                                                                        <span>Previewed on the page while you type.</span>
                                                                        <button
                                                                            type="button"
                                                                            className="font-medium text-[#0F766E] hover:underline"
                                                                            onClick={() => {
                                                                                setSuggestText(null);
                                                                                clearSuggestionPreview();
                                                                            }}
                                                                        >
                                                                            Cancel suggestion
                                                                        </button>
                                                                    </div>
                                                                    {commentThreadForm.errors['suggestion.suggested'] && (
                                                                        <p className="mt-1 text-xs text-red-600">
                                                                            {commentThreadForm.errors['suggestion.suggested']}
                                                                        </p>
                                                                    )}
                                                                </div>
                                                            )}
                                                            <div className="p-3">
                                                                <textarea
                                                                    autoFocus={suggestText === null}
                                                                    value={commentThreadForm.data.body}
                                                                    onChange={(event) => commentThreadForm.setData('body', event.target.value)}
                                                                    className="min-h-[70px] w-full resize-none border-0 p-1 text-[13px] leading-relaxed text-gray-700 placeholder:text-gray-400 focus:ring-0"
                                                                    placeholder={
                                                                        suggestText !== null
                                                                            ? 'Add a note (optional)...'
                                                                            : 'Or type your comment here...'
                                                                    }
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
                                                                {firstAttachmentError(commentThreadForm.errors) && (
                                                                    <p className="mt-1 mb-2 text-xs text-red-600" role="alert">
                                                                        {firstAttachmentError(commentThreadForm.errors)}
                                                                    </p>
                                                                )}
                                                                <div className="mt-2 flex items-center justify-between pt-2 text-[#9ca3af]">
                                                                    <div className="flex gap-4 px-2">
                                                                        <Tag className="size-4 cursor-pointer transition-colors hover:text-gray-600" />
                                                                        <Smile className="size-4 cursor-pointer transition-colors hover:text-gray-600" />
                                                                        {!isGuest && (
                                                                            <TeamOnlyToggle
                                                                                value={commentThreadForm.data.visibility}
                                                                                onChange={(next) => commentThreadForm.setData('visibility', next)}
                                                                            />
                                                                        )}
                                                                        <AttachmentPicker
                                                                            compact
                                                                            files={commentThreadForm.data.attachments}
                                                                            onChange={(files) => commentThreadForm.setData('attachments', files)}
                                                                        />
                                                                    </div>
                                                                    {(commentThreadForm.data.body.trim().length > 0 || suggestionReady) && (
                                                                        <Button
                                                                            type="submit"
                                                                            size="sm"
                                                                            className="h-7 rounded-lg bg-[#0F766E] px-3 text-xs font-medium text-white transition-all hover:bg-[#115E59]"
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
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </main>

            <footer className="fixed right-0 bottom-0 left-0 z-30 grid min-h-[104px] grid-cols-2 items-center gap-2 border-t border-[#dfdcda] bg-white px-2 py-2 shadow-sm sm:px-4 xl:flex xl:h-[60px] xl:min-h-0 xl:justify-between xl:py-0">
                <div className="flex min-w-0 items-center gap-2">
                    <span className="mr-1 hidden size-8 place-items-center rounded-full sm:grid">
                        <AppLogoIcon className="size-6" />
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        className="h-9 rounded-md border-gray-200 bg-white px-3 text-sm text-gray-700 hover:bg-gray-50 hover:text-gray-900"
                        onClick={() => setCommentsOpen((open) => !open)}
                    >
                        <MessageSquare className="mr-2 size-4" />
                        {liveThreads.length} {liveThreads.length === 1 ? 'comment' : 'comments'}
                        {unreadCount > 0 && <span className="ml-1.5 size-2 rounded-full bg-[#ef4444]" aria-label={`${unreadCount} unread`} />}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        className={`hidden h-9 w-9 place-items-center rounded-md border-gray-200 p-0 hover:bg-gray-50 hover:text-gray-900 sm:grid ${
                            isResponsive ? 'border-[#0F766E] bg-[#ECFDF8] text-[#0F766E]' : 'bg-white text-gray-700'
                        }`}
                        aria-label="Responsive preview"
                        title={isResponsive ? 'Back to desktop' : 'Preview on phones and tablets'}
                        aria-pressed={isResponsive}
                        onClick={() => {
                            const desktop =
                                canvas.review.viewportPresets.find((preset) => preset.id === 'desktop') ?? canvas.review.viewportPresets[0];
                            changeViewport(isResponsive ? desktop : lastResponsive);
                        }}
                    >
                        <Smartphone className="size-4" />
                    </Button>
                    {isGuest ? (
                        <span className="hidden h-9 items-center rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-700 sm:inline-flex">
                            Version {canvas.currentVersion.versionNumber}
                        </span>
                    ) : (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="hidden h-9 rounded-md border-gray-200 bg-white px-3 text-sm text-gray-700 hover:bg-gray-50 hover:text-gray-900 sm:inline-flex"
                                >
                                    Version {canvas.currentVersion.versionNumber}
                                    <ChevronDown className="ml-2 size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="start" className="w-[200px]">
                                {canvas.versions.map((v) => (
                                    <DropdownMenuItem asChild key={v.id}>
                                        <Link
                                            href={route('canvases.review', { canvas: canvas.id, version: v.versionNumber })}
                                            className="flex w-full cursor-pointer items-center justify-between"
                                        >
                                            <span className="truncate">
                                                Version {v.versionNumber}
                                                {v.name ? ` · ${v.name}` : ''}
                                            </span>
                                            {v.id === canvas.currentVersion.id && <CheckCircle2 className="size-4 text-[#16b980]" />}
                                        </Link>
                                    </DropdownMenuItem>
                                ))}
                                <div className="my-1 h-px bg-gray-100" />
                                <DropdownMenuItem asChild>
                                    <Link
                                        href={route('canvases.compare', canvas.id)}
                                        className="flex w-full cursor-pointer items-center text-[#0F766E]"
                                    >
                                        <Eye className="mr-2 size-4" />
                                        Compare versions
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem asChild>
                                    <button
                                        type="button"
                                        className="flex w-full cursor-pointer items-center text-[#0F766E]"
                                        onClick={() => setManageVersionsOpen(true)}
                                    >
                                        <Pencil className="mr-2 size-4" />
                                        Manage versions
                                    </button>
                                </DropdownMenuItem>
                                <DropdownMenuItem asChild>
                                    <button
                                        type="button"
                                        className="flex w-full cursor-pointer items-center text-[#0F766E]"
                                        onClick={() => setNewVersionOpen(true)}
                                    >
                                        <FilePlus2 className="mr-2 size-4" />
                                        New version
                                    </button>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </div>

                <div className="order-first col-span-2 flex items-center justify-center gap-3 text-sm font-semibold xl:absolute xl:left-1/2 xl:order-none xl:-translate-x-1/2">
                    <span className={mode === 'browse' ? 'text-[#242424]' : 'text-[#6f6964]'}>Browse</span>
                    <button
                        type="button"
                        onClick={toggleReviewMode}
                        className="relative h-8 w-14 rounded-full bg-[#0F766E] p-1 transition focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:ring-offset-2 focus-visible:outline-none"
                        aria-label="Toggle browse and comment mode"
                        disabled={versionClosed}
                        title={versionClosed ? 'Older versions are closed for new comments' : 'Switch between Browse and Comment (Alt+C)'}
                    >
                        <span
                            className={`block size-6 rounded-full bg-white shadow transition ${
                                mode === 'comment' ? 'translate-x-6' : 'translate-x-0'
                            }`}
                        />
                    </button>
                    <span className={mode === 'comment' ? 'text-[#0F766E]' : 'text-[#6f6964]'}>Comment</span>
                </div>

                <div className="flex min-w-0 items-center justify-end gap-2">
                    {canvas.review.capabilities.refreshFixtureIframe && (
                        <Button
                            type="button"
                            variant="outline"
                            className="hidden h-9 rounded-md border-gray-200 bg-white px-3 text-sm text-gray-700 hover:bg-gray-50 hover:text-gray-900 sm:inline-flex"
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

                    {isFinished && latestDecision && (
                        <span
                            className={
                                latestDecision.outcome === 'approved'
                                    ? 'hidden items-center gap-1.5 rounded-full bg-[#ecfdf5] px-2.5 py-1 text-sm font-medium whitespace-nowrap text-[#087f5b] xl:inline-flex'
                                    : 'hidden items-center gap-1.5 rounded-full bg-[#fffbeb] px-2.5 py-1 text-sm font-medium whitespace-nowrap text-[#b45309] xl:inline-flex'
                            }
                            title={`${latestDecision.outcome === 'approved' ? 'Approved' : 'Changes requested'} by ${latestDecision.actorName}${latestDecision.note ? `: ${latestDecision.note}` : ''}`}
                        >
                            {latestDecision.outcome === 'approved' ? <CheckCircle2 className="size-4" /> : <RotateCcw className="size-4" />}
                            {latestDecision.outcome === 'approved' ? 'Approved' : 'Changes requested'}
                        </span>
                    )}

                    {isFinished ? (
                        isGuest ? (
                            <span className="inline-flex h-9 items-center rounded-md border border-gray-200 bg-gray-50 px-3 text-sm text-[#64748b]">
                                Review finished
                            </span>
                        ) : (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    reopenForm.post(route('canvases.review.reopen', canvas.id));
                                }}
                            >
                                <Button
                                    type="submit"
                                    className="h-9 rounded-md bg-[#0F766E] px-3 text-sm font-medium text-white hover:bg-[#115E59]"
                                    disabled={reopenForm.processing}
                                >
                                    Reopen review
                                </Button>
                            </form>
                        )
                    ) : (
                        <>
                            <Button
                                type="button"
                                onClick={() => requireGuestName(() => setFinishDialogOpen(true))}
                                disabled={liveStatus !== 'active'}
                                title={liveStatus !== 'active' ? 'Only active canvases can be finished.' : undefined}
                                className="h-9 rounded-md bg-[#087f5b] px-3 text-sm font-medium text-white hover:bg-[#066c4d]"
                            >
                                <CheckCircle2 className="mr-2 size-4" />
                                Finish review
                            </Button>
                            <FinishReviewDialog
                                open={finishDialogOpen}
                                onOpenChange={setFinishDialogOpen}
                                finishUrl={
                                    isGuest && guestToken
                                        ? route('guest.canvases.finish-review', { token: guestToken })
                                        : route('canvases.review.finish', canvas.id)
                                }
                                canvasVersionId={canvas.currentVersion.id}
                                versionNumber={canvas.currentVersion.versionNumber}
                            />
                        </>
                    )}

                    {isGuest && assetSource?.downloadUrl && (
                        <Button variant="ghost" size="icon" asChild className="hidden h-9 w-9 text-[#64748b] sm:inline-flex">
                            <a
                                href={assetSource.downloadUrl}
                                title={`Download original ${assetSource.kind === 'pdf' ? 'PDF' : assetSource.kind === 'email' ? 'email' : 'image'}`}
                            >
                                <Download className="size-5" />
                                <span className="sr-only">
                                    Download original {assetSource.kind === 'pdf' ? 'PDF' : assetSource.kind === 'email' ? 'email' : 'image'}
                                </span>
                            </a>
                        </Button>
                    )}

                    {!isGuest && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="ghost" size="icon" className="hidden h-9 w-9 text-[#64748b] sm:inline-flex">
                                    <Download className="size-5" />
                                    <span className="sr-only">Export</span>
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                {assetSource?.downloadUrl && (
                                    <DropdownMenuItem asChild>
                                        <a href={assetSource.downloadUrl} className="w-full cursor-pointer">
                                            Download original {assetSource.kind === 'pdf' ? 'PDF' : assetSource.kind === 'email' ? 'email' : 'image'}
                                        </a>
                                    </DropdownMenuItem>
                                )}
                                <DropdownMenuItem onSelect={() => setExportOpen(true)} className="cursor-pointer">
                                    Export feedback…
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}

                    <PresenceAvatars members={otherPresentMembers} />
                    {!isGuest && (
                        <div className="hidden sm:block">
                            <ShareModal canvas={canvas} />
                            {nudge && (
                                <div
                                    role="status"
                                    className="fixed right-6 bottom-20 z-50 flex max-w-sm items-start gap-3 rounded-lg border border-[#cdeae4] bg-[#f6fbfa] p-3 text-[13px] text-[#1f3f3b] shadow-lg"
                                >
                                    <span>
                                        <span className="block font-medium">{nudge}</span>
                                        <span className="text-[#3f5f5a]">Open Next steps to send a reminder.</span>
                                    </span>
                                    <button
                                        type="button"
                                        className="font-medium text-[#0F766E] hover:underline"
                                        onClick={() => {
                                            setCommentsOpen(true);
                                            setSidebarTabRequest({ tab: 'next', nonce: Date.now() });
                                            dismissNudge();
                                        }}
                                    >
                                        View
                                    </button>
                                    <button
                                        type="button"
                                        aria-label="Dismiss reminder"
                                        className="text-[#6b6661] hover:text-[#242424]"
                                        onClick={dismissNudge}
                                    >
                                        ×
                                    </button>
                                </div>
                            )}
                            {!isGuest && (
                                <NewVersionDialog open={newVersionOpen} onOpenChange={setNewVersionOpen} canvasId={canvas.id} asset={assetSource} />
                            )}
                        </div>
                    )}
                    {auth.user?.name && (
                        <div
                            className="ml-1 hidden size-8 place-items-center rounded-full bg-[#4354c8] text-xs font-semibold text-white sm:grid"
                            title={`Signed in as ${auth.user.name}`}
                        >
                            {initials(auth.user.name)}
                        </div>
                    )}
                </div>
            </footer>
            <KeyboardShortcutsDialog open={shortcutsOpen} onOpenChange={setShortcutsOpen} />
            {!isGuest && (
                <ManageVersionsDialog
                    open={manageVersionsOpen}
                    onOpenChange={setManageVersionsOpen}
                    canvasId={canvas.id}
                    versions={canvas.versions}
                />
            )}
            {!isGuest && <ExportDialog canvasId={canvas.id} open={exportOpen} onOpenChange={setExportOpen} />}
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

function isPoint(value: unknown): value is { x: number; y: number } {
    return (
        typeof value === 'object' && value !== null && Number.isFinite((value as { x: unknown }).x) && Number.isFinite((value as { y: unknown }).y)
    );
}

function parseAnchorPositions(value: unknown): Record<string, AnchorPosition> {
    const result: Record<string, AnchorPosition> = {};
    if (!Array.isArray(value)) return result;
    for (const item of value.slice(0, 500)) {
        if (!item || typeof item !== 'object' || typeof (item as { id: unknown }).id !== 'string') continue;
        const { id, x, y, resolved } = item as { id: string; x: unknown; y: unknown; resolved: unknown };
        result[id] = {
            x: typeof x === 'number' && Number.isFinite(x) ? x : null,
            y: typeof y === 'number' && Number.isFinite(y) ? y : null,
            resolved: resolved === true,
        };
    }
    return result;
}

function sameAnchorPositions(a: Record<string, AnchorPosition>, b: Record<string, AnchorPosition>) {
    const keys = Object.keys(b);
    if (keys.length !== Object.keys(a).length) return false;
    return keys.every(
        (key) =>
            a[key] &&
            Math.round(a[key].x ?? -1) === Math.round(b[key].x ?? -1) &&
            Math.round(a[key].y ?? -1) === Math.round(b[key].y ?? -1) &&
            a[key].resolved === b[key].resolved,
    );
}

/**
 * Where to draw a pin. With a connected bridge the page reports each pin's live position, so pins
 * follow their element through scrolling, resizing and layout shifts; pins on other pages or
 * scrolled out of view are hidden. Without a bridge, fall back to the stored point and current scroll.
 */
type PinEdge = 'top' | 'bottom' | 'left' | 'right';

function livePinStyle(
    thread: ReviewThread,
    live: AnchorPosition | undefined,
    bridge: ReviewTargetBridgeState,
    fallbackViewport: { width: number; height: number },
    liveSupported: boolean,
): { style: React.CSSProperties; edge: PinEdge | null } | null {
    const viewport = bridge.viewport ?? fallbackViewport;

    if (bridge.status === 'connected') {
        if (!isThreadOnPage(thread.anchor.route.path, bridge.path)) return null;
        // Bridges that never report live positions (older scripts) fall back to the stored point.
        if (!liveSupported) return { style: pinPosition(thread, bridge.scroll, viewport), edge: null };
        if (!live || live.x === null || live.y === null) return null;
        const outside = live.x < -12 || live.y < -12 || live.x > viewport.width + 12 || live.y > viewport.height + 12;
        if (outside) {
            // Scrolled out of view: keep the pin on the nearest frame edge, with an arrow toward it.
            const edge: PinEdge = live.y < 0 ? 'top' : live.y > viewport.height ? 'bottom' : live.x < 0 ? 'left' : 'right';
            // Leave room on the edge side for the arrow (it sits between the pin and the edge).
            const insetX = edge === 'left' || edge === 'right' ? 36 : 18;
            const insetY = edge === 'top' || edge === 'bottom' ? 34 : 18;
            const x = Math.min(Math.max(live.x, insetX), viewport.width - insetX);
            const y = Math.min(Math.max(live.y, insetY), viewport.height - insetY);
            return {
                style: { left: `${(x / Math.max(1, viewport.width)) * 100}%`, top: `${(y / Math.max(1, viewport.height)) * 100}%` },
                edge,
            };
        }
        return {
            style: {
                left: `${(live.x / Math.max(1, viewport.width)) * 100}%`,
                top: `${(live.y / Math.max(1, viewport.height)) * 100}%`,
            },
            edge: null,
        };
    }

    return { style: pinPosition(thread, bridge.scroll, viewport), edge: null };
}

const EDGE_LABEL: Record<PinEdge, string> = {
    top: 'above the visible area',
    bottom: 'below the visible area',
    left: 'to the left',
    right: 'to the right',
};
const EDGE_ARROW: Record<PinEdge, string> = { top: '▲', bottom: '▼', left: '◀', right: '▶' };
const EDGE_ARROW_POSITION: Record<PinEdge, string> = {
    top: 'left-1/2 -top-[22px] -translate-x-1/2',
    bottom: 'left-1/2 top-[10px] -translate-x-1/2',
    left: '-left-[24px] top-1/2 -translate-y-1/2',
    right: 'left-[12px] top-1/2 -translate-y-1/2',
};

function pinPosition(thread: ReviewThread, scroll: { x: number; y: number } | null, viewport: { width: number; height: number }) {
    const anchorScroll = thread.anchor.scroll ?? { x: 0, y: 0 };
    const currentScroll = scroll ?? { x: 0, y: 0 };

    return {
        left: `${thread.anchor.normalized.x * 100 - ((currentScroll.x - anchorScroll.x) / Math.max(1, viewport.width)) * 100}%`,
        top: `${thread.anchor.normalized.y * 100 - ((currentScroll.y - anchorScroll.y) / Math.max(1, viewport.height)) * 100}%`,
    };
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
        appliedWheel: payload.appliedWheel === true,
        selection: payload.selection,
        point: isPoint(payload.point) ? payload.point : null,
        positions: payload.positions,
    };
}

function isBridgeEventType(value: unknown): value is BridgeEventType {
    return (
        value === 'target:ready' || value === 'target:viewport' || value === 'target:scroll' || value === 'target:click' || value === 'target:anchors'
    );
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

/** The page path to show after "#", without CanvasCue's own bridge parameters (canvascue_*). */
function shareablePagePath(path: string): string {
    try {
        const url = new URL(path, 'https://page.invalid');
        for (const key of [...url.searchParams.keys()]) {
            if (key.toLowerCase().startsWith('canvascue_')) url.searchParams.delete(key);
        }
        return url.pathname + url.search;
    } catch {
        return path;
    }
}

function restorePageHash(path: string) {
    const hash = `#${shareablePagePath(path)}`;
    if (window.location.hash !== hash) {
        window.history.replaceState(window.history.state, '', `${window.location.pathname}${window.location.search}${hash}`);
    }
}

function restoreThreadParam(threadId: string | null) {
    const url = new URL(window.location.href);
    if ((url.searchParams.get('thread') ?? null) === threadId) return;
    if (threadId) url.searchParams.set('thread', threadId);
    else url.searchParams.delete('thread');
    window.history.replaceState(window.history.state, '', `${url.pathname}${url.search}${url.hash}`);
}

/** The site path in a "#/page/path" fragment, or null when it is missing or could leave the site's origin. */
function pagePathFromHash(hash: string): string | null {
    if (!hash.startsWith('#/')) return null;
    const path = hash.slice(1);
    // "//host" would be protocol-relative; backslashes and control characters are never valid here.
    // eslint-disable-next-line no-control-regex -- rejecting control characters is the point
    if (path.startsWith('//') || path.includes('\\') || path.length > 2048 || /[\u0000-\u001f\u007f]/.test(path)) return null;
    try {
        decodeURI(path);
    } catch {
        return null;
    }
    return path;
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

function isThreadPayload(value: unknown): value is ReviewThread {
    return (
        typeof value === 'object' &&
        value !== null &&
        typeof (value as ReviewThread).id === 'string' &&
        typeof (value as ReviewThread).status === 'string' &&
        Array.isArray((value as ReviewThread).comments)
    );
}

function upsertThread(threads: ReviewThread[], incoming: ReviewThread): ReviewThread[] {
    const index = threads.findIndex((thread) => thread.id === incoming.id);
    if (index === -1) return [incoming, ...threads];
    const previous = threads[index];
    const merged: ReviewThread = { ...previous, ...incoming, number: incoming.number ?? previous.number };
    return threads.map((thread, i) => (i === index ? merged : thread));
}

function describeClient(): { browser: string | null; os: string | null; device: 'desktop' | 'tablet' | 'mobile' } {
    const ua = typeof navigator === 'undefined' ? '' : navigator.userAgent;
    const version = (pattern: RegExp) => ua.match(pattern)?.[1]?.split('.')[0];
    const browser = /Edg\//.test(ua)
        ? `Edge ${version(/Edg\/([\d.]+)/) ?? ''}`
        : /Firefox\//.test(ua)
          ? `Firefox ${version(/Firefox\/([\d.]+)/) ?? ''}`
          : /Chrome\//.test(ua)
            ? `Chrome ${version(/Chrome\/([\d.]+)/) ?? ''}`
            : /Safari\//.test(ua)
              ? `Safari ${version(/Version\/([\d.]+)/) ?? ''}`
              : null;
    const os = /Windows NT 10/.test(ua)
        ? 'Windows 10+'
        : /Mac OS X/.test(ua) && !/Mobile/.test(ua)
          ? 'macOS'
          : /Android/.test(ua)
            ? 'Android'
            : /iPhone|iPad/.test(ua)
              ? 'iOS'
              : /Linux/.test(ua)
                ? 'Linux'
                : null;
    const width = typeof window === 'undefined' ? 1280 : window.innerWidth;
    const device = /Mobi|iPhone/.test(ua) || width < 600 ? 'mobile' : /iPad|Tablet/.test(ua) || width < 1024 ? 'tablet' : 'desktop';
    return { browser: browser?.trim() ?? null, os, device };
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
            mode: anchor.viewport.mode ?? null,
        },
        route: {
            path: anchor.route.path,
            title: anchor.route.title,
        },
        scroll: {
            x: anchor.scroll?.x ?? 0,
            y: anchor.scroll?.y ?? 0,
        },
        client: describeClient(),
        selection: anchor.selection
            ? {
                  selector: anchor.selection.selector || null,
                  text: anchor.selection.text ?? null,
                  offset: anchor.selection.offset ?? null,
                  document: anchor.selection.document ?? null,
              }
            : undefined,
    };
}

/**
 * The preview size for a comment: its recorded mode (newer comments), keeping the exact phone or tablet
 * width. Older comments have no mode; only clearly phone-sized ones (< 768 px) switch the preview.
 */
function viewportForComment(width: number, mode: ViewportPreset['id'] | null, presets: ViewportPreset[]): ViewportPreset | null {
    const desktop = presets.find((preset) => preset.id === 'desktop') ?? presets[0];
    const kind: ViewportPreset['id'] | null = mode ?? (width < 768 ? 'mobile' : null);
    if (kind === null) return null;
    if (kind === 'desktop') return desktop;
    const device = deviceForWidth(Math.round(width));
    return device
        ? { id: device.kind, label: device.name, width: device.width, height: device.height }
        : { id: kind, label: 'Custom', width: Math.round(width), height: kind === 'mobile' ? 844 : 1024 };
}
