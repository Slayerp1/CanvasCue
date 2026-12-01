import { STATUS_META } from '@/components/review/review-sidebar';
import { isThreadOnPage } from '@/components/review/thread-parts';
import { type ReviewThread, type ReviewThreadStatus } from '@/types';
import { memo, useEffect, useLayoutEffect, useRef, useState, type RefObject } from 'react';

/** Live on-screen position the target bridge reports for a pin (frame viewport pixels). */
export type AnchorPosition = { x: number | null; y: number | null; resolved: boolean };
type Size = { width: number; height: number };
type PinEdge = 'top' | 'bottom' | 'left' | 'right';

/** Id the bridge uses for the comment being written (see TargetBridgeScript). */
export const DRAFT_ANCHOR_ID = '__draft';

/**
 * Pin positions from the target bridge, kept outside React state. The bridge posts at most once per
 * frame and only for pins that moved; subscribers write those moves straight to the DOM, so scrolling
 * the reviewed page never re-renders the review page (docs/research/PASTEL_COMMENTING_PERFORMANCE_ANALYSIS.md).
 */
export class PinPositionStore {
    readonly positions = new Map<string, AnchorPosition>();
    viewport: Size | null = null;
    private readonly listeners = new Set<(changed: string[] | null) => void>();

    /** `full` replaces every position (pins not listed are gone); otherwise only the listed pins moved. */
    update(positions: Record<string, AnchorPosition>, full: boolean, viewport: Size | null) {
        const viewportChanged = viewport !== null && (viewport.width !== this.viewport?.width || viewport.height !== this.viewport?.height);
        if (viewport) this.viewport = viewport;
        if (full) this.positions.clear();
        for (const [id, position] of Object.entries(positions)) this.positions.set(id, position);
        const changed = full || viewportChanged ? null : Object.keys(positions);
        this.listeners.forEach((listener) => listener(changed));
    }

    clear() {
        this.positions.clear();
        this.listeners.forEach((listener) => listener(null));
    }

    subscribe(listener: (changed: string[] | null) => void) {
        this.listeners.add(listener);
        return () => {
            this.listeners.delete(listener);
        };
    }
}

/** Tracks an element's size without reading layout on every pin move. */
function useElementSize(ref: RefObject<HTMLElement | null>): RefObject<Size | null> {
    const size = useRef<Size | null>(null);
    useLayoutEffect(() => {
        const element = ref.current;
        if (!element) return;
        const rect = element.getBoundingClientRect();
        size.current = { width: rect.width, height: rect.height };
        if (typeof ResizeObserver === 'undefined') return;
        const observer = new ResizeObserver((entries) => {
            const box = entries[0]?.contentRect;
            if (box) size.current = { width: box.width, height: box.height };
        });
        observer.observe(element);
        return () => observer.disconnect();
    }, [ref]);
    return size;
}

/**
 * Where a pin goes on the overlay, in overlay pixels: the bridge reports frame-viewport pixels, scaled
 * to the overlay in case the frame is drawn at another size. Pins scrolled out of view stay on the
 * nearest edge with an arrow toward their element.
 */
function placePin(position: AnchorPosition | undefined, viewport: Size | null, overlay: Size | null) {
    if (!position || position.x === null || position.y === null || !viewport) return null;
    const scaleX = overlay && viewport.width > 0 ? overlay.width / viewport.width : 1;
    const scaleY = overlay && viewport.height > 0 ? overlay.height / viewport.height : 1;
    const { x, y } = position;
    const outside = x < -12 || y < -12 || x > viewport.width + 12 || y > viewport.height + 12;
    if (!outside) return { x: x * scaleX, y: y * scaleY, edge: null };
    const edge: PinEdge = y < 0 ? 'top' : y > viewport.height ? 'bottom' : x < 0 ? 'left' : 'right';
    // Leave room on the edge side for the arrow (it sits between the pin and the edge).
    const insetX = edge === 'left' || edge === 'right' ? 36 : 18;
    const insetY = edge === 'top' || edge === 'bottom' ? 34 : 18;
    return {
        x: Math.min(Math.max(x, insetX), viewport.width - insetX) * scaleX,
        y: Math.min(Math.max(y, insetY), viewport.height - insetY) * scaleY,
        edge,
    };
}

const EDGE_LABEL: Record<PinEdge, string> = {
    top: 'above the visible area',
    bottom: 'below the visible area',
    left: 'to the left',
    right: 'to the right',
};

interface ReviewPinLayerProps {
    threads: ReviewThread[];
    statusFilter: ReviewThreadStatus[];
    activeThreadId: string | null;
    highlightedThreadId: string | null;
    /** Page shown in the frame; only that page's pins are drawn once the bridge is connected. */
    currentPath: string | null;
    connected: boolean;
    /** The bridge reports live positions (current bridge). Older bridges fall back to stored points. */
    liveSupported: boolean;
    /** Scroll and viewport from older bridges, for the stored-point fallback only. */
    legacyScroll: { x: number; y: number } | null;
    legacyViewport: Size;
    store: PinPositionStore;
    onOpenThread: (threadId: string) => void;
    onWheel: (event: React.WheelEvent<HTMLDivElement>) => void;
    cursor: string;
}

/**
 * The comment pins over the review frame. React renders the pins when the set of pins or their look
 * changes; their positions are written directly (compositor-only transforms) as the bridge reports moves.
 */
export const ReviewPinLayer = memo(function ReviewPinLayer({
    threads,
    statusFilter,
    activeThreadId,
    highlightedThreadId,
    currentPath,
    connected,
    liveSupported,
    legacyScroll,
    legacyViewport,
    store,
    onOpenThread,
    onWheel,
    cursor,
}: ReviewPinLayerProps) {
    const [previewPinId, setPreviewPinId] = useState<string | null>(null);
    const containerRef = useRef<HTMLDivElement | null>(null);
    const overlaySize = useElementSize(containerRef);
    const pinElements = useRef(new Map<string, HTMLDivElement>());
    const live = connected && liveSupported;

    const visible = threads.filter((thread) => {
        if (!statusFilter.includes(thread.status) && activeThreadId !== thread.id) return false;
        return !connected || isThreadOnPage(thread.anchor.route.path, currentPath);
    });

    const applyRef = useRef<(ids: string[] | null) => void>(() => undefined);
    applyRef.current = (ids) => {
        if (!live) {
            // Stored-point fallback: React owns left/top; drop anything a live phase left behind.
            pinElements.current.forEach((element) => {
                element.style.transform = '';
                element.style.display = '';
                delete element.dataset.edge;
            });
            return;
        }
        const targets = ids ?? [...pinElements.current.keys()];
        for (const id of targets) {
            const element = pinElements.current.get(id);
            if (!element) continue;
            const placed = placePin(store.positions.get(id), store.viewport, overlaySize.current);
            if (!placed) {
                element.style.display = 'none';
                continue;
            }
            element.style.display = '';
            element.style.transform = `translate3d(${placed.x}px, ${placed.y}px, 0)`;
            if (placed.edge) element.dataset.edge = placed.edge;
            else delete element.dataset.edge;
            const button = element.firstElementChild as HTMLElement | null;
            const base = button?.dataset.label;
            if (button && base) button.setAttribute('aria-label', placed.edge ? `${base}, ${EDGE_LABEL[placed.edge]}` : base);
        }
    };

    useEffect(() => store.subscribe((ids) => applyRef.current(ids)), [store]);
    // Newly drawn pins (and every look change) get their current position before the browser paints.
    useLayoutEffect(() => applyRef.current(null));

    return (
        <div ref={containerRef} className="pointer-events-none absolute inset-0 z-20" style={{ cursor }}>
            {visible.map((thread) => {
                const isActive = activeThreadId === thread.id || highlightedThreadId === thread.id;
                const meta = STATUS_META[thread.status];
                const label = `View thread ${thread.number ?? ''}${thread.visibility === 'team' ? ' (team only)' : ''}`.trim();
                const fallback = live ? null : pinPosition(thread, legacyScroll, legacyViewport);
                return (
                    <div
                        key={thread.id}
                        ref={(element) => {
                            if (element) pinElements.current.set(thread.id, element);
                            else pinElements.current.delete(thread.id);
                        }}
                        data-testid="review-pin"
                        data-thread-id={thread.id}
                        className="group pointer-events-auto absolute will-change-transform"
                        onWheel={onWheel}
                        onMouseEnter={() => setPreviewPinId(thread.id)}
                        onMouseLeave={() => setPreviewPinId((current) => (current === thread.id ? null : current))}
                        // Live pins start hidden at the origin; the layout effect places them before paint.
                        style={fallback ?? { left: 0, top: 0, display: 'none' }}
                    >
                        <button
                            type="button"
                            aria-label={label}
                            data-label={label}
                            aria-pressed={isActive}
                            aria-describedby={previewPinId === thread.id ? `pin-preview-${thread.id}` : undefined}
                            onFocus={() => setPreviewPinId(thread.id)}
                            onBlur={() => setPreviewPinId((current) => (current === thread.id ? null : current))}
                            onClick={(event) => {
                                event.stopPropagation();
                                onOpenThread(thread.id);
                            }}
                            className={`absolute flex size-7 -translate-x-1/2 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full text-[11px] font-semibold text-white shadow-md transition-transform group-data-[edge]:opacity-85 hover:scale-110 focus-visible:outline-none ${
                                isActive
                                    ? `z-10 scale-110 ring-4 ${thread.visibility === 'team' ? 'ring-[#facc15]' : 'ring-white'}`
                                    : thread.visibility === 'team'
                                      ? 'ring-2 ring-[#facc15]'
                                      : 'ring-2 ring-white/90'
                            } ${thread.status === 'resolved' && !isActive ? 'opacity-75' : ''}`}
                            style={{ backgroundColor: meta.color }}
                        >
                            {thread.number ?? '•'}
                        </button>
                        {/* One arrow per edge; CSS shows the one for the edge the pin is parked on. */}
                        <span
                            aria-hidden="true"
                            className="pointer-events-none absolute -top-[22px] left-1/2 hidden -translate-x-1/2 text-[10px] leading-none group-data-[edge=top]:block"
                            style={{ color: meta.color }}
                        >
                            ▲
                        </span>
                        <span
                            aria-hidden="true"
                            className="pointer-events-none absolute top-[10px] left-1/2 hidden -translate-x-1/2 text-[10px] leading-none group-data-[edge=bottom]:block"
                            style={{ color: meta.color }}
                        >
                            ▼
                        </span>
                        <span
                            aria-hidden="true"
                            className="pointer-events-none absolute top-1/2 -left-[24px] hidden -translate-y-1/2 text-[10px] leading-none group-data-[edge=left]:block"
                            style={{ color: meta.color }}
                        >
                            ◀
                        </span>
                        <span
                            aria-hidden="true"
                            className="pointer-events-none absolute top-1/2 left-[12px] hidden -translate-y-1/2 text-[10px] leading-none group-data-[edge=right]:block"
                            style={{ color: meta.color }}
                        >
                            ▶
                        </span>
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
                                            ? new Date(thread.createdAt).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })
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
    );
});

/** Stored-point placement for bridges that never report live positions. */
function pinPosition(thread: ReviewThread, scroll: { x: number; y: number } | null, viewport: Size): React.CSSProperties {
    const anchorScroll = thread.anchor.scroll ?? { x: 0, y: 0 };
    const currentScroll = scroll ?? { x: 0, y: 0 };
    return {
        left: `${thread.anchor.normalized.x * 100 - ((currentScroll.x - anchorScroll.x) / Math.max(1, viewport.width)) * 100}%`,
        top: `${thread.anchor.normalized.y * 100 - ((currentScroll.y - anchorScroll.y) / Math.max(1, viewport.height)) * 100}%`,
    };
}

/**
 * Keeps an element (the draft pin and its composer) on the bridge-reported point for `id`, clamped
 * inside the overlay so the composer stays reachable when its element scrolls away. Returns false
 * while there is no live position yet, so the caller can use its own fallback placement.
 */
export function useLiveFollower(
    store: PinPositionStore,
    id: string,
    elementRef: RefObject<HTMLElement | null>,
    overlayRef: RefObject<HTMLElement | null>,
    enabled: boolean,
) {
    const apply = useRef<() => void>(() => undefined);
    apply.current = () => {
        const element = elementRef.current;
        if (!element || !enabled) return;
        const position = store.positions.get(id);
        const viewport = store.viewport;
        if (!position || position.x === null || position.y === null || !viewport) return;
        // One element, so reading the overlay's size here is cheap (and it may mount after this hook).
        const overlayElement = overlayRef.current;
        const overlay = overlayElement ? { width: overlayElement.clientWidth, height: overlayElement.clientHeight } : viewport;
        const scaleX = viewport.width > 0 ? overlay.width / viewport.width : 1;
        const scaleY = viewport.height > 0 ? overlay.height / viewport.height : 1;
        const x = Math.min(Math.max(position.x * scaleX, 12), overlay.width - 12);
        const y = Math.min(Math.max(position.y * scaleY, 12), overlay.height - 12);
        element.style.left = '0px';
        element.style.top = '0px';
        element.style.transform = `translate3d(${x}px, ${y}px, 0)`;
    };
    useEffect(
        () =>
            store.subscribe((ids) => {
                if (ids === null || ids.includes(id)) apply.current();
            }),
        [store, id],
    );
    useLayoutEffect(() => apply.current());
}
