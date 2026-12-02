import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import type { CanvasImageSource } from '@/types';
import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, LoaderCircle, MoreHorizontal, Plus } from 'lucide-react';
import { useRef, useState } from 'react';

function csrf() {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

async function send(url: string, method: string, body?: FormData | Record<string, unknown>) {
    const isForm = body instanceof FormData;
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrf(),
            ...(isForm || body === undefined ? {} : { 'Content-Type': 'application/json' }),
        },
        body: isForm ? body : body !== undefined ? JSON.stringify(body) : undefined,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const first = data.errors ? (Object.values(data.errors)[0] as string[] | undefined)?.[0] : null;
        throw new Error(first || data.message || 'The change could not be saved.');
    }
    return data;
}

/**
 * Thumbnails of a multi-image canvas (ADR-009). Everyone can switch images; editors can also add,
 * rename, replace, reorder and delete them. Comments stay on their image when it is replaced.
 */
export function ImageStrip({
    canvasId,
    images,
    currentId,
    commentCounts,
    canEdit,
    onSelect,
}: {
    canvasId: string;
    images: CanvasImageSource[];
    currentId: string;
    commentCounts: Record<string, number>;
    canEdit: boolean;
    onSelect: (id: string) => void;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [toDelete, setToDelete] = useState<CanvasImageSource | null>(null);
    const addInput = useRef<HTMLInputElement>(null);
    const replaceInput = useRef<HTMLInputElement>(null);
    const replaceTarget = useRef<CanvasImageSource | null>(null);
    const index = Math.max(
        0,
        images.findIndex((image) => image.id === currentId),
    );

    async function run(action: () => Promise<unknown>) {
        setBusy(true);
        setError(null);
        try {
            await action();
            router.reload({ only: ['canvas'] });
        } catch (caught) {
            setError((caught as Error).message);
        } finally {
            setBusy(false);
        }
    }

    function add(files: FileList | null) {
        if (!files?.length) return;
        const body = new FormData();
        Array.from(files).forEach((file) => body.append('files[]', file));
        void run(() => send(route('canvases.images.store', canvasId), 'POST', body));
    }

    function replace(files: FileList | null) {
        const target = replaceTarget.current;
        if (!files?.length || !target) return;
        const body = new FormData();
        body.append('file', files[0]);
        void run(() => send(route('canvases.images.replace', [canvasId, target.id]), 'POST', body));
    }

    function move(image: CanvasImageSource, offset: number) {
        const order = images.map((item) => item.id);
        const from = order.indexOf(image.id);
        const to = from + offset;
        if (to < 0 || to >= order.length) return;
        [order[from], order[to]] = [order[to], order[from]];
        void run(() => send(route('canvases.images.reorder', canvasId), 'POST', { order }));
    }

    function rename(image: CanvasImageSource) {
        const name = window.prompt('Image name', image.name ?? '');
        if (name === null || name.trim() === '') return;
        void run(() => send(route('canvases.images.update', [canvasId, image.id]), 'PATCH', { name: name.trim() }));
    }

    return (
        <nav
            aria-label="Images in this canvas"
            data-testid="image-strip"
            className="sticky top-0 z-30 flex items-center gap-2 border-b border-[#e7e4e0] bg-white/95 px-3 py-2 backdrop-blur"
        >
            <button
                type="button"
                aria-label="Previous image"
                disabled={index === 0}
                onClick={() => onSelect(images[index - 1].id)}
                className="grid size-8 shrink-0 place-items-center rounded-md text-[#4b4642] hover:bg-[#f2f0ed] disabled:opacity-30"
            >
                <ChevronLeft className="size-4" />
            </button>
            <ol className="flex min-w-0 flex-1 gap-2 overflow-x-auto py-1">
                {images.map((image, position) => {
                    const active = image.id === currentId;
                    return (
                        <li key={image.id} className="group relative shrink-0">
                            <button
                                type="button"
                                onClick={() => onSelect(image.id)}
                                aria-current={active ? 'true' : undefined}
                                aria-label={`Image ${position + 1} of ${images.length}: ${image.name ?? 'Untitled'}${commentCounts[image.id] ? `, ${commentCounts[image.id]} ${commentCounts[image.id] === 1 ? 'comment' : 'comments'}` : ''}`}
                                className={`relative block h-12 w-[72px] overflow-hidden rounded-md border-2 bg-[#f4f3f1] ${active ? 'border-[#0F766E]' : 'border-transparent hover:border-[#cfcac4]'}`}
                            >
                                <img src={image.url} alt="" className="h-full w-full object-cover" draggable={false} />
                                {commentCounts[image.id] > 0 && (
                                    <span className="absolute right-0.5 bottom-0.5 rounded-full bg-[#0F766E] px-1.5 text-[10px] leading-4 font-semibold text-white">
                                        {commentCounts[image.id]}
                                    </span>
                                )}
                            </button>
                            {canEdit && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <button
                                            type="button"
                                            aria-label={`Options for ${image.name ?? `image ${position + 1}`}`}
                                            className="absolute top-0.5 right-0.5 grid size-5 place-items-center rounded bg-white/90 text-[#4b4642] opacity-0 shadow group-hover:opacity-100 focus:opacity-100 data-[state=open]:opacity-100"
                                        >
                                            <MoreHorizontal className="size-3.5" />
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="start" className="w-44">
                                        <DropdownMenuItem onSelect={() => rename(image)}>Rename</DropdownMenuItem>
                                        <DropdownMenuItem
                                            onSelect={() => {
                                                replaceTarget.current = image;
                                                replaceInput.current?.click();
                                            }}
                                        >
                                            Replace image…
                                        </DropdownMenuItem>
                                        <DropdownMenuItem disabled={position === 0} onSelect={() => move(image, -1)}>
                                            Move left
                                        </DropdownMenuItem>
                                        <DropdownMenuItem disabled={position === images.length - 1} onSelect={() => move(image, 1)}>
                                            Move right
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            disabled={images.length <= 1}
                                            onSelect={() => setToDelete(image)}
                                            className="text-red-600 focus:text-red-700"
                                        >
                                            Delete image
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </li>
                    );
                })}
            </ol>
            <span className="shrink-0 text-[12px] text-[#6b6661]" aria-live="polite">
                {index + 1} / {images.length}
            </span>
            <button
                type="button"
                aria-label="Next image"
                disabled={index >= images.length - 1}
                onClick={() => onSelect(images[index + 1].id)}
                className="grid size-8 shrink-0 place-items-center rounded-md text-[#4b4642] hover:bg-[#f2f0ed] disabled:opacity-30"
            >
                <ChevronRight className="size-4" />
            </button>
            {canEdit && (
                <>
                    <button
                        type="button"
                        disabled={busy}
                        onClick={() => addInput.current?.click()}
                        className="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-md bg-[#0F766E] px-3 text-[13px] font-medium text-white hover:bg-[#115E59] disabled:opacity-60"
                    >
                        {busy ? <LoaderCircle className="size-4 animate-spin" /> : <Plus className="size-4" />}
                        Add images
                    </button>
                    <input
                        ref={addInput}
                        type="file"
                        multiple
                        accept="image/png,image/jpeg,image/gif,image/webp"
                        className="sr-only"
                        aria-label="Choose images to add"
                        tabIndex={-1}
                        data-testid="add-images-input"
                        onChange={(event) => {
                            add(event.target.files);
                            event.target.value = '';
                        }}
                    />
                    <input
                        ref={replaceInput}
                        type="file"
                        accept="image/png,image/jpeg,image/gif,image/webp"
                        className="sr-only"
                        aria-label="Replacement image"
                        tabIndex={-1}
                        onChange={(event) => {
                            replace(event.target.files);
                            event.target.value = '';
                        }}
                    />
                </>
            )}
            {error && (
                <p
                    role="alert"
                    className="absolute top-full left-3 mt-1 rounded-md border border-red-200 bg-white px-2 py-1 text-[12px] text-red-700 shadow"
                >
                    {error}
                </p>
            )}
            <ConfirmationDialog
                open={toDelete !== null}
                onOpenChange={(open) => !open && setToDelete(null)}
                title="Delete this image?"
                description="The image is removed from this version. Images with comments can't be deleted until their comments are resolved and deleted."
                confirmLabel="Delete image"
                variant="danger"
                onConfirm={() => {
                    const image = toDelete;
                    setToDelete(null);
                    if (image) void run(() => send(route('canvases.images.destroy', [canvasId, image.id]), 'DELETE'));
                }}
            />
        </nav>
    );
}
