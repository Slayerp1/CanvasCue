import { ImageStrip } from '@/components/review/image-strip';
import { STATUS_META } from '@/components/review/review-sidebar';
import { COMMENT_CURSOR } from '@/lib/comment-cursor';
import { openPdf, renderPdfThumbnail } from '@/lib/pdf';
import type { CanvasAssetSource, CanvasImageSource, ReviewDraftAnchor, ReviewThread, ReviewThreadStatus } from '@/types';
import type { PDFDocumentProxy } from 'pdfjs-dist';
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
    /** Canvas id and whether the viewer may edit it: lets a manager's browser backfill a PDF thumbnail. */
    canvasId?: string;
    canManage?: boolean;
    /** Image canvases: whether this viewer may add, replace, reorder or delete images (latest version only). */
    canEditImages?: boolean;
}

/** Page key for anchors on an image canvas. */
export const IMAGE_PAGE_PATH = '/';
/** Page key for anchors on page N of a PDF canvas. */
export const pdfPagePath = (pageNumber: number) => `/page/${pageNumber}`;

type PageSize = { width: number; height: number };

/**
 * Review surface for image and PDF canvases. Comment pins are placed relative to the image or the
 * PDF page they were left on, so they stay put at any zoom or window size.
 */
export function AssetReviewSurface(props: AssetReviewSurfaceProps) {
    const { asset, activeThreadId } = props;
    const rootRef = useRef<HTMLDivElement>(null);
    const [rootWidth, setRootWidth] = useState(0);

    useEffect(() => {
        const element = rootRef.current;
        if (!element) return;
        const observer = new ResizeObserver(([entry]) => setRootWidth(entry.contentRect.width));
        observer.observe(element);
        return () => observer.disconnect();
    }, []);

    // Bring the selected thread's pin into view.
    useEffect(() => {
        if (!activeThreadId) return;
        rootRef.current
            ?.querySelector(`[data-pin-id="${CSS.escape(activeThreadId)}"]`)
            ?.scrollIntoView({ block: 'center', inline: 'center', behavior: 'smooth' });
    }, [activeThreadId]);

    return (
        <div ref={rootRef} data-testid="asset-surface" className="absolute inset-0 overflow-auto bg-[#f4f3f1]">
            {asset.kind === 'pdf' ? (
                <PdfPages {...props} rootRef={rootRef} rootWidth={rootWidth} />
            ) : asset.kind === 'email' ? (
                <EmailPage {...props} rootRef={rootRef} />
            ) : (
                <ImagePage {...props} rootRef={rootRef} />
            )}
        </div>
    );
}

type InnerProps = AssetReviewSurfaceProps & { rootRef: React.RefObject<HTMLDivElement | null> };

function ImagePage(props: InnerProps) {
    const { asset, title, threads, activeThreadId, canvasId, canEditImages = false } = props;
    // Single-image canvases from before ADR-009 (or a payload without images) fall back to the canvas file.
    const images: CanvasImageSource[] = asset.images?.length
        ? asset.images
        : [{ id: 'main', name: asset.name, path: IMAGE_PAGE_PATH, url: asset.url, width: asset.width, height: asset.height }];
    const [currentId, setCurrentId] = useState(images[0].id);
    const current = images.find((image) => image.id === currentId) ?? images[0];

    // Selecting a comment opens the image it was left on.
    useEffect(() => {
        if (!activeThreadId) return;
        const thread = threads.find((item) => item.id === activeThreadId);
        const target = images.find((image) => image.path === (thread?.anchor.route.path ?? IMAGE_PAGE_PATH));
        if (target && target.id !== currentId) setCurrentId(target.id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [activeThreadId]);

    const showStrip = images.length > 1 || canEditImages;
    const commentCounts = Object.fromEntries(
        images.map((image) => [image.id, threads.filter((thread) => (thread.anchor.route.path ?? IMAGE_PAGE_PATH) === image.path).length]),
    );

    return (
        <>
            {showStrip && canvasId && (
                <ImageStrip
                    canvasId={canvasId}
                    images={images}
                    currentId={current.id}
                    commentCounts={commentCounts}
                    canEdit={canEditImages && asset.images !== undefined && asset.images.length > 0}
                    onSelect={setCurrentId}
                />
            )}
            <SingleImage key={current.id + current.url} {...props} image={current} title={title} />
        </>
    );
}

function SingleImage(props: InnerProps & { image: CanvasImageSource }) {
    const { image, title } = props;
    const [status, setStatus] = useState<'loading' | 'ready' | 'error'>('loading');
    const [natural, setNatural] = useState<PageSize | null>(image.width && image.height ? { width: image.width, height: image.height } : null);
    const label = image.name ?? title;

    return (
        <>
            <div className="flex min-h-full items-start justify-center p-6">
                <AnnotatedPage {...props} path={image.path} pageTitle={label} size={natural} ready={status === 'ready'}>
                    <img
                        src={image.url}
                        alt={image.name ? `${title} (${image.name})` : title}
                        draggable={false}
                        onLoad={(event) => {
                            const element = event.currentTarget;
                            setNatural({ width: element.naturalWidth, height: element.naturalHeight });
                            setStatus('ready');
                        }}
                        onError={() => setStatus('error')}
                        className="block h-auto max-w-full select-none"
                    />
                </AnnotatedPage>
            </div>
            {status === 'loading' && <Notice>Loading image…</Notice>}
            {status === 'error' && <Notice error>This image could not be loaded. Try reloading the page.</Notice>}
        </>
    );
}

/**
 * An email canvas (ADR-010). The sanitized message is framed in a sandbox with no scripts, at a fixed
 * width; same-origin access is only used to read its height. Pins sit on a layer over the frame.
 */
function EmailPage(props: InnerProps) {
    const { asset, title, mode, canComment } = props;
    const email = asset.email;
    const width = email?.width ?? 760;
    const frameRef = useRef<HTMLIFrameElement>(null);
    const [height, setHeight] = useState<number | null>(null);
    const [status, setStatus] = useState<'loading' | 'ready' | 'error'>('loading');
    const subject = email?.subject || title;

    function measure() {
        try {
            const doc = frameRef.current?.contentDocument;
            const measured = doc ? Math.max(doc.documentElement.scrollHeight, doc.body?.scrollHeight ?? 0) : 0;
            setHeight(Math.max(240, measured || 1200));
            setStatus('ready');
        } catch {
            setHeight(1200);
            setStatus('ready');
        }
    }

    return (
        <div className="flex min-h-full flex-col items-center gap-3 p-6">
            <header
                className="w-full rounded-lg border border-[#e7e4e0] bg-white px-4 py-3 text-[13px]"
                style={{ maxWidth: width }}
                data-testid="email-header"
            >
                <p className="text-[15px] font-semibold text-[#111]">{subject || '(No subject)'}</p>
                <p className="mt-0.5 text-[#4b4642]">
                    {email?.fromName ?? email?.fromAddress ?? 'Unknown sender'}
                    {email?.fromName && email?.fromAddress && <span className="text-[#6b6661]"> &lt;{email.fromAddress}&gt;</span>}
                    {email?.date && <span className="text-[#6b6661]"> · {new Date(email.date).toLocaleString()}</span>}
                </p>
                {(email?.blockedImages ?? 0) > 0 && (
                    <p className="mt-1.5 text-[12px] text-[#6b6661]" role="note">
                        {email!.blockedImages} remote {email!.blockedImages === 1 ? 'image is' : 'images are'} not loaded, so opening this email never
                        contacts the sender's servers.
                    </p>
                )}
                {email?.plainText && (
                    <p className="mt-1.5 text-[12px] text-[#6b6661]">This email has no HTML version, so it is shown as plain text.</p>
                )}
            </header>
            <AnnotatedPage
                {...props}
                path={IMAGE_PAGE_PATH}
                pageTitle={subject}
                size={height ? { width, height } : null}
                ready={status === 'ready'}
                style={{ width, maxWidth: 'none' }}
            >
                <iframe
                    ref={frameRef}
                    src={asset.url}
                    title={`Email: ${subject}`}
                    // No allow-scripts: nothing in the email can run. allow-same-origin lets this page read the height.
                    sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
                    referrerPolicy="no-referrer"
                    onLoad={measure}
                    onError={() => setStatus('error')}
                    style={{ width, height: height ?? 600, border: 0, display: 'block' }}
                />
                {/* While commenting, clicks land on this layer (not on links inside the email). */}
                {mode === 'comment' && canComment && <div className="absolute inset-0" aria-hidden="true" data-testid="email-comment-layer" />}
            </AnnotatedPage>
            {status === 'loading' && <Notice>Loading email…</Notice>}
            {status === 'error' && <Notice error>This email could not be shown. Try reloading the page.</Notice>}
        </div>
    );
}

function PdfPages(props: InnerProps & { rootWidth: number }) {
    const { asset, title, rootWidth } = props;
    const [doc, setDoc] = useState<PDFDocumentProxy | null>(null);
    const [sizes, setSizes] = useState<PageSize[]>([]);
    const [error, setError] = useState(false);

    useEffect(() => {
        let cancelled = false;
        let loaded: PDFDocumentProxy | null = null;
        (async () => {
            try {
                loaded = await openPdf(asset.url);
                const doc = loaded;
                const sizeOf = async (number: number): Promise<PageSize> => {
                    const viewport = (await doc.getPage(number)).getViewport({ scale: 1 });
                    return { width: Math.round(viewport.width), height: Math.round(viewport.height) };
                };
                // Lay every page out at page 1's size straight away, then correct sizes in batches.
                const first = await sizeOf(1);
                if (cancelled) return;
                setSizes(Array.from({ length: doc.numPages }, () => first));
                setDoc(doc);
                for (let start = 2; start <= doc.numPages && !cancelled; start += 25) {
                    const numbers = Array.from({ length: Math.min(25, doc.numPages - start + 1) }, (_, i) => start + i);
                    const batch = await Promise.all(numbers.map(sizeOf));
                    if (cancelled) return;
                    setSizes((current) => {
                        const next = [...current];
                        numbers.forEach((number, i) => (next[number - 1] = batch[i]));
                        return next;
                    });
                }
                // First time a manager opens a PDF without a dashboard thumbnail, make one from page 1.
                if (props.canManage && props.canvasId && !asset.hasThumbnail && !cancelled) {
                    uploadPdfThumbnail(props.canvasId, await renderPdfThumbnail(doc)).catch(() => undefined);
                }
            } catch {
                if (!cancelled) setError(true);
            }
        })();
        return () => {
            cancelled = true;
            loaded?.destroy();
        };
        // Reload the PDF only when its file changes; the thumbnail flags are read when it loads.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [asset.url]);

    if (error) return <Notice error>This PDF could not be opened. Try reloading the page.</Notice>;
    if (!doc) return <Notice>Loading PDF…</Notice>;

    return (
        <div className="flex flex-col items-center gap-6 p-6">
            {sizes.map((size, index) => {
                const number = index + 1;
                // Fit the frame, but never upscale past 1.5× the page's natural size.
                const displayWidth = Math.max(200, Math.min(size.width * 1.5, (rootWidth || size.width) - 48));
                return (
                    <div key={number} className="grid justify-items-center gap-1.5">
                        <AnnotatedPage
                            {...props}
                            path={pdfPagePath(number)}
                            pageTitle={`${asset.name ?? title} · page ${number}`}
                            size={size}
                            ready
                            style={{ width: displayWidth, aspectRatio: `${size.width} / ${size.height}` }}
                        >
                            <PdfCanvas doc={doc} pageNumber={number} displayWidth={displayWidth} label={`Page ${number} of ${asset.name ?? title}`} />
                        </AnnotatedPage>
                        <span className="text-[12px] text-[#6b6661]">
                            Page {number} of {doc.numPages}
                        </span>
                    </div>
                );
            })}
        </div>
    );
}

/** Renders one PDF page into a canvas once it comes near the viewport, re-rendering when the width changes. */
function PdfCanvas({ doc, pageNumber, displayWidth, label }: { doc: PDFDocumentProxy; pageNumber: number; displayWidth: number; label: string }) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas) return;
        const observer = new IntersectionObserver(([entry]) => entry.isIntersecting && setVisible(true), { rootMargin: '800px 0px' });
        observer.observe(canvas);
        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        if (!visible) return;
        let task: { cancel: () => void; promise: Promise<void> } | null = null;
        let cancelled = false;
        (async () => {
            const page = await doc.getPage(pageNumber);
            if (cancelled || !canvasRef.current) return;
            const scale = (displayWidth / page.getViewport({ scale: 1 }).width) * Math.min(2, window.devicePixelRatio || 1);
            const viewport = page.getViewport({ scale });
            const canvas = canvasRef.current;
            canvas.width = Math.floor(viewport.width);
            canvas.height = Math.floor(viewport.height);
            const context = canvas.getContext('2d');
            if (!context) return;
            task = page.render({ canvasContext: context, viewport });
            await task.promise.catch(() => undefined);
        })();
        return () => {
            cancelled = true;
            task?.cancel();
        };
    }, [doc, pageNumber, displayWidth, visible]);

    return <canvas ref={canvasRef} role="img" aria-label={label} data-page={pageNumber} className="block h-full w-full" />;
}

/** One image or PDF page with its pins, draft marker and click-to-comment handling. */
function AnnotatedPage({
    children,
    path,
    pageTitle,
    size,
    ready,
    style,
    mode,
    canComment,
    threads,
    statusFilter,
    activeThreadId,
    draft,
    onDraft,
    onSelectThread,
    rootRef,
}: InnerProps & {
    children: React.ReactNode;
    path: string;
    pageTitle: string;
    size: PageSize | null;
    ready: boolean;
    style?: React.CSSProperties;
}) {
    const pageRef = useRef<HTMLDivElement>(null);

    function handleClick(event: React.MouseEvent<HTMLDivElement>) {
        if (mode !== 'comment' || !canComment || !ready || !pageRef.current || !rootRef.current) return;
        const rect = pageRef.current.getBoundingClientRect();
        const x = clamp01((event.clientX - rect.left) / Math.max(1, rect.width));
        const y = clamp01((event.clientY - rect.top) / Math.max(1, rect.height));
        const rootRect = rootRef.current.getBoundingClientRect();
        const natural = size ?? { width: Math.round(rect.width), height: Math.round(rect.height) };

        onDraft({
            anchor: {
                normalized: { x: round4(x), y: round4(y) },
                viewport: { width: clampSize(natural.width), height: clampSize(natural.height) },
                route: { path, title: pageTitle.slice(0, 255) },
                scroll: null,
            },
            framePoint: {
                x: clamp01((event.clientX - rootRect.left) / Math.max(1, rootRect.width)),
                y: clamp01((event.clientY - rootRect.top) / Math.max(1, rootRect.height)),
            },
        });
    }

    return (
        <div
            ref={pageRef}
            className="relative inline-block max-w-full bg-white shadow-sm"
            style={{ ...style, cursor: mode === 'comment' && canComment ? COMMENT_CURSOR : 'default' }}
            onClick={handleClick}
        >
            {children}

            {ready &&
                threads.map((thread) => {
                    if (!statusFilter.includes(thread.status) && activeThreadId !== thread.id) return null;
                    if ((thread.anchor.route.path ?? IMAGE_PAGE_PATH) !== path) return null;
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

            {draft && (draft.route.path ?? IMAGE_PAGE_PATH) === path && (
                <span
                    aria-hidden="true"
                    className="pointer-events-none absolute z-20 size-5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-[#0F766E] ring-4 ring-white"
                    style={{ left: `${draft.normalized.x * 100}%`, top: `${draft.normalized.y * 100}%` }}
                />
            )}
        </div>
    );
}

async function uploadPdfThumbnail(canvasId: string, blob: Blob) {
    const body = new FormData();
    body.append('thumbnail', blob, 'thumbnail.jpg');
    await fetch(route('canvases.thumbnail.store', canvasId), {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
        },
    });
}

function Notice({ children, error = false }: { children: React.ReactNode; error?: boolean }) {
    return error ? (
        <p role="alert" className="absolute inset-x-0 top-8 mx-auto max-w-sm rounded-md border bg-white p-3 text-center text-[13px] text-red-700">
            {children}
        </p>
    ) : (
        <p role="status" className="absolute inset-x-0 top-8 text-center text-[13px] text-[#6b6661]">
            {children}
        </p>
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
