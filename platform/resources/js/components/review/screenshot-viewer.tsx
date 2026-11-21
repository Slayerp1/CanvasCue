import * as DialogPrimitive from '@radix-ui/react-dialog';
import { ChevronLeft, ChevronRight, ExternalLink, ImageOff } from 'lucide-react';
import { useEffect, useState } from 'react';

/**
 * Full-window view of the screenshot taken where a comment was left. Back closes it; the arrows
 * (and ←/→ keys) step through the same comments as the sidebar, keeping the viewer open.
 */
export function ScreenshotViewer({
    open,
    onOpenChange,
    src,
    alt,
    position,
    total,
    onStep,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    src: string | null;
    alt: string;
    position: number;
    total: number;
    onStep: (direction: -1 | 1) => void;
}) {
    const [failedSrc, setFailedSrc] = useState<string | null>(null);
    const failed = src !== null && failedSrc === src;
    const canGoBack = position > 0;
    const canGoForward = position < total - 1;

    useEffect(() => {
        if (!open) return;
        function onKeyDown(event: KeyboardEvent) {
            if (event.key === 'ArrowLeft' && canGoBack) onStep(-1);
            if (event.key === 'ArrowRight' && canGoForward) onStep(1);
        }
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [open, canGoBack, canGoForward, onStep]);

    return (
        <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-[#1c1917]/70" />
                <DialogPrimitive.Content
                    aria-describedby={undefined}
                    className="fixed inset-0 z-50 flex flex-col focus:outline-none"
                    onClick={(event) => {
                        if (event.target === event.currentTarget) onOpenChange(false);
                    }}
                >
                    <DialogPrimitive.Title className="sr-only">Screenshot of where this comment was left</DialogPrimitive.Title>
                    <div className="flex h-10 shrink-0 items-center justify-between gap-3 px-2 text-[14px] text-white/85">
                        <DialogPrimitive.Close className="inline-flex items-center gap-1 rounded px-2 py-1 hover:bg-white/10 focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:outline-none">
                            <ChevronLeft className="size-4" aria-hidden="true" />
                            Back
                        </DialogPrimitive.Close>
                        <div className="mr-auto flex items-center gap-1 sm:ml-[150px]">
                            <button
                                type="button"
                                onClick={() => onStep(-1)}
                                disabled={!canGoBack}
                                aria-label="Previous comment"
                                className="rounded p-1 hover:bg-white/10 focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:outline-none disabled:opacity-40"
                            >
                                <ChevronLeft className="size-4" aria-hidden="true" />
                            </button>
                            <span aria-live="polite" className="min-w-14 text-center tabular-nums">
                                {position + 1} of {total}
                            </span>
                            <button
                                type="button"
                                onClick={() => onStep(1)}
                                disabled={!canGoForward}
                                aria-label="Next comment"
                                className="rounded p-1 hover:bg-white/10 focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:outline-none disabled:opacity-40"
                            >
                                <ChevronRight className="size-4" aria-hidden="true" />
                            </button>
                        </div>
                        {src ? (
                            <a
                                href={src}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1 rounded px-2 py-1 hover:bg-white/10 focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:outline-none"
                            >
                                <ExternalLink className="size-4" aria-hidden="true" />
                                Open image
                            </a>
                        ) : (
                            <span className="w-[108px]" />
                        )}
                    </div>
                    <div
                        className="flex min-h-0 flex-1 items-start justify-center px-3 pb-3 sm:px-5 sm:pb-5"
                        onClick={(event) => {
                            if (event.target === event.currentTarget) onOpenChange(false);
                        }}
                    >
                        {src && !failed ? (
                            <img
                                key={src}
                                src={src}
                                alt={alt}
                                onError={() => setFailedSrc(src)}
                                className="max-h-full w-full max-w-full rounded-sm bg-white object-contain object-top shadow-2xl"
                            />
                        ) : (
                            <div className="flex flex-col items-center gap-2 rounded-md bg-white px-6 py-8 text-center text-[14px] text-[#57534e] shadow-2xl">
                                <ImageOff className="size-6 text-[#a8a29e]" aria-hidden="true" />
                                {failed ? 'This screenshot could not be loaded.' : 'No screenshot for this comment yet.'}
                            </div>
                        )}
                    </div>
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
