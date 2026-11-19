import { STATUS_META } from '@/components/review/review-sidebar';
import type { CanvasAssetSource, ReviewDraftAnchor, ReviewThread, ReviewThreadStatus } from '@/types';
import { useEffect, useRef, useState } from 'react';

export type AssetDraft = { anchor: ReviewDraftAnchor; framePoint: { x: number; y: number } };

interface AssetReviewSurfaceProps {
    asset: CanvasAssetSource;
    title: string;
    mode: 'browse' | 'comment';
    threads: ReviewThread[];
    statusFilter: ReviewThreadStatus[];
    activeThreadId: string | null;
    draft: ReviewDraftAnchor | null;
    canComment: boolean;
    onDraft: (draft: AssetDraft) => void;
    onSelectThread: (threadId: string) => void;
}

/** Page key for anchors on an image canvas (PDF pages use "/page/N"). */
export const IMAGE_PAGE_PATH = '/';

/**
 * Review surface for image canvases: the uploaded image, scrollable, with comment pins placed
 * relative to the image itself so they stay put at any zoom or viewport size.
 */
export function AssetReviewSurface({
    asset,
    title,
    mode,
    threads,
    statusFilter,
    activeThreadId,
    draft,
    canComment,
    onDraft,
    onSelectThread,
}: AssetReviewSurfaceProps) {
    const rootRef = useRef<HTMLDivElement>(null);
    const pageRef = useRef<HTMLDivElement>(null);
    const [status, setStatus] = useState<'loading' | 'ready' | 'error'>('loading');
    const [natural, setNatural] = useState<{ width: number; height: number } | null>(
        asset.width && asset.height ? { width: asset.width, height: asset.height } : null,
    );

    // Bring the selected thread's pin into view.
    useEffect(() => {
        if (!activeThreadId) return;
        rootRef.current
            ?.querySelector(`[data-pin-id="${CSS.escape(activeThreadId)}"]`)
            ?.scrollIntoView({ block: 'center', inline: 'center', behavior: 'smooth' });
    }, [activeThreadId]);

    function handleClick(event: React.MouseEvent<HTMLDivElement>) {
        if (mode !== 'comment' || !canComment || status !== 'ready' || !pageRef.current || !rootRef.current) return;
        const rect = pageRef.current.getBoundingClientRect();
        const x = clamp01((event.clientX - rect.left) / Math.max(1, rect.width));
        const y = clamp01((event.clientY - rect.top) / Math.max(1, rect.height));
        const rootRect = rootRef.current.getBoundingClientRect();
        const size = natural ?? { width: Math.round(rect.width), height: Math.round(rect.height) };

        onDraft({
            anchor: {
                normalized: { x: round4(x), y: round4(y) },
                viewport: { width: clampSize(size.width), height: clampSize(size.height) },
                route: { path: IMAGE_PAGE_PATH, title: asset.name ?? title },
                scroll: null,
            },
            framePoint: {
                x: clamp01((event.clientX - rootRect.left) / Math.max(1, rootRect.width)),
                y: clamp01((event.clientY - rootRect.top) / Math.max(1, rootRect.height)),
            },
        });
    }

    return (
        <div ref={rootRef} data-testid="asset-surface" className="absolute inset-0 overflow-auto bg-[#f4f3f1]">
            <div className="flex min-h-full items-start justify-center p-6">
                <div
                    ref={pageRef}
                    className="relative inline-block max-w-full bg-white shadow-sm"
                    style={{ cursor: mode === 'comment' && canComment ? 'crosshair' : 'default' }}
                    onClick={handleClick}
                >
                    <img
                        src={asset.url}
                        alt={asset.name ? `${title} (${asset.name})` : title}
                        draggable={false}
                        onLoad={(event) => {
                            const image = event.currentTarget;
                            setNatural({ width: image.naturalWidth, height: image.naturalHeight });
                            setStatus('ready');
                        }}
                        onError={() => setStatus('error')}
                        className="block h-auto max-w-full select-none"
                    />

                    {status === 'ready' &&
                        threads.map((thread) => {
                            if (!statusFilter.includes(thread.status) && activeThreadId !== thread.id) return null;
                            if ((thread.anchor.route.path ?? IMAGE_PAGE_PATH) !== IMAGE_PAGE_PATH) return null;
                            const isActive = activeThreadId === thread.id;
                            return (
                                <button
                                    key={thread.id}
                                    type="button"
                                    data-pin-id={thread.id}
                                    aria-label={`View thread ${thread.number ?? ''}`.trim()}
                                    aria-pressed={isActive}
                                    title={thread.firstComment?.body ?? thread.title ?? undefined}
                                    onClick={(event) => {
                                        event.stopPropagation();
                                        onSelectThread(thread.id);
                                    }}
                                    className={`absolute z-10 flex size-7 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full text-[11px] font-semibold text-white shadow-md transition-transform hover:scale-110 focus-visible:outline-none ${
                                        isActive ? 'z-20 scale-110 ring-4 ring-white' : 'ring-2 ring-white/90'
                                    } ${thread.status === 'resolved' && !isActive ? 'opacity-75' : ''}`}
                                    style={{
                                        left: `${thread.anchor.normalized.x * 100}%`,
                                        top: `${thread.anchor.normalized.y * 100}%`,
                                        backgroundColor: STATUS_META[thread.status].color,
                                    }}
                                >
                                    {thread.number ?? '•'}
                                </button>
                            );
                        })}

                    {draft && (draft.route.path ?? IMAGE_PAGE_PATH) === IMAGE_PAGE_PATH && (
                        <span
                            aria-hidden="true"
                            className="pointer-events-none absolute z-20 size-5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-[#2563ff] ring-4 ring-white"
                            style={{ left: `${draft.normalized.x * 100}%`, top: `${draft.normalized.y * 100}%` }}
                        />
                    )}
                </div>
            </div>

            {status === 'loading' && (
                <p role="status" className="absolute inset-x-0 top-8 text-center text-[13px] text-[#6b6661]">
                    Loading image…
                </p>
            )}
            {status === 'error' && (
                <p
                    role="alert"
                    className="absolute inset-x-0 top-8 mx-auto max-w-sm rounded-md border bg-white p-3 text-center text-[13px] text-red-700"
                >
                    This image could not be loaded. Try reloading the page.
                </p>
            )}
        </div>
    );
}

function clamp01(value: number) {
    return Math.min(1, Math.max(0, Number.isFinite(value) ? value : 0));
}

function round4(value: number) {
    return Math.round(value * 10000) / 10000;
}

function clampSize(value: number) {
    return Math.min(10000, Math.max(1, Math.round(value)));
}
