import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuShortcut,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { type MockCanvas } from '@/data/mock-canvases';
import {
    Archive,
    Check,
    Copy,
    ExternalLink,
    FolderInput,
    MessageSquare,
    MoreHorizontal,
    Settings,
    Share,
    Trash2,
    UserRoundCheck,
    LoaderCircle,
} from 'lucide-react';
import { useState } from 'react';

export interface CanvasCardProps {
    canvas: MockCanvas;
    onOpen?: (canvas: MockCanvas) => void;
    onCopyLink?: (canvas: MockCanvas) => void;
    onShare?: (canvas: MockCanvas) => void;
    onSettings?: (canvas: MockCanvas) => void;
    onMove?: (canvas: MockCanvas) => void;
    onArchive?: (canvas: MockCanvas) => void;
    onDelete?: (canvas: MockCanvas) => void;
    onDuplicate?: (canvas: MockCanvas) => void;
}

export function CanvasCard({ canvas, onOpen, onCopyLink, onShare, onSettings, onMove, onArchive, onDelete, onDuplicate }: CanvasCardProps) {
    const [isCopied, setIsCopied] = useState(false);

    const date = canvas.createdAt
        ? new Date(canvas.createdAt).toLocaleDateString('en-US', {
              month: 'short',
              day: 'numeric',
          })
        : '';

    const handleCopy = (e: React.MouseEvent) => {
        e.stopPropagation();
        onCopyLink?.(canvas);
        setIsCopied(true);
        setTimeout(() => setIsCopied(false), 2000);
    };

    const previewUrl = canvas.thumbnailUrl;

    return (
        <article className="mb-5 inline-block w-full max-w-[320px] align-top">
            <div className="draggable-card-wrapper can-drag" draggable="true">
                <div className="canvas-image group relative h-44 w-full max-w-full overflow-hidden rounded-lg bg-[#f4f4f4] focus-within:ring-2 focus-within:ring-[#2563ff] focus-within:ring-offset-2">
                    {/* Inner Image Frame */}
                    <div className="absolute top-1/2 left-1/2 flex h-[calc(100%-20px)] w-[calc(100%-20px)] -translate-x-[50%] -translate-y-[50%] items-center justify-center rounded bg-white object-cover shadow-sm">
                        {previewUrl ? (
                            <img
                                src={previewUrl}
                                alt={`Thumbnail for ${canvas.title}`}
                                className="absolute top-1/2 left-1/2 block h-full w-full -translate-x-[50%] -translate-y-[50%] cursor-pointer rounded object-cover opacity-100 transition-opacity"
                            />
                        ) : (
                            <div className="flex flex-col items-center justify-center h-full w-full rounded bg-slate-50 text-sm text-slate-500">
                                <LoaderCircle className="size-6 animate-spin text-slate-400 mb-2" strokeWidth={2.5} />
                                <span className="text-[12px] font-medium text-slate-400 select-none">Generating preview...</span>
                            </div>
                        )}
                    </div>
                    <TooltipProvider>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <span className="absolute right-4 bottom-4 z-20 flex flex-col">
                                    <span className="mb-1.5 flex size-6 items-center justify-center overflow-hidden rounded-full border border-emerald-500 bg-emerald-50 text-teal-500 focus-within:ring-2 focus-within:ring-blue-500">
                                        <UserRoundCheck size={15} strokeWidth={2} />
                                    </span>
                                </span>
                            </TooltipTrigger>
                            {canvas.approvalCount ? (
                                <TooltipContent
                                    side="left"
                                    align="center"
                                    sideOffset={8}
                                    className="flex items-center gap-1.5 rounded-md border-gray-200 bg-white px-2 py-1 text-[12px] text-[#292625] shadow-[0_3px_10px_rgba(0,0,0,0.12)]"
                                >
                                    <Check className="size-3.5 text-emerald-500" strokeWidth={2.5} />
                                    {canvas.approvalCount} approval{canvas.approvalCount === 1 ? '' : 's'}
                                </TooltipContent>
                            ) : null}
                        </Tooltip>
                    </TooltipProvider>

                    {/* Hover Overlay */}
                    <div className="pointer-events-none absolute inset-0 h-full w-full text-center opacity-0 transition-opacity duration-200 ease-in-out group-focus-within:pointer-events-auto group-focus-within:z-10 group-focus-within:bg-[rgba(68,64,60,0.8)] group-focus-within:opacity-100 group-hover:pointer-events-auto group-hover:z-10 group-hover:bg-[rgba(68,64,60,0.8)] group-hover:opacity-100">
                        <button
                            type="button"
                            onClick={() => onOpen?.(canvas)}
                            className="absolute top-1/2 left-1/2 inline-flex h-[36px] -translate-x-1/2 -translate-y-1/2 items-center gap-2 rounded bg-white px-4 text-[14px] font-semibold text-[#111] shadow transition-transform hover:scale-105 focus:outline-none focus-visible:ring-2 focus-visible:ring-white motion-reduce:transition-none"
                        >
                            <ExternalLink className="-mt-0.5 size-4" strokeWidth={2.5} />
                            Open canvas
                        </button>

                        {/* Quick Action Buttons (Top Right) */}
                        <div className="absolute top-3 right-3 flex items-center gap-1">
                            <TooltipProvider>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <button
                                            type="button"
                                            onClick={handleCopy}
                                            className="grid size-7 place-items-center rounded text-white transition-colors hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                                            aria-label="Copy canvas link"
                                        >
                                            <Copy className="-mt-0.5 size-[1.2em]" strokeWidth={2} />
                                        </button>
                                    </TooltipTrigger>
                                    <TooltipContent side="bottom" className="border-0 bg-[#1a1a1a] px-2 py-1 text-[12px] text-white">
                                        Copy link
                                    </TooltipContent>
                                </Tooltip>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <button
                                            type="button"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                onShare?.(canvas);
                                            }}
                                            className="grid size-7 place-items-center rounded text-white transition-colors hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                                            aria-label="Share canvas"
                                        >
                                            <Share className="-mt-0.5 size-[1.2em]" strokeWidth={2} />
                                        </button>
                                    </TooltipTrigger>
                                    <TooltipContent side="bottom" className="border-0 bg-[#1a1a1a] px-2 py-1 text-[12px] text-white">
                                        Share canvas
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>

                            <TooltipProvider>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <button
                                                    type="button"
                                                    className="grid size-7 place-items-center rounded text-white transition-colors hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                                                    aria-label="More options"
                                                >
                                                    <MoreHorizontal className="-mt-0.5 size-[1.2em]" strokeWidth={2} />
                                                </button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent
                                                align="end"
                                                className="w-48 rounded-xl border border-[#e5e5e5] bg-white p-1 text-[#111] shadow-lg"
                                            >
                                                <DropdownMenuItem
                                                    onClick={() => onSettings?.(canvas)}
                                                    className="cursor-pointer rounded-md px-2 py-1.5 text-[13px] font-medium text-[#111] focus:bg-gray-100 focus:text-[#111]"
                                                >
                                                    <Settings className="mr-2 size-4 text-[#6f6964]" /> Canvas settings{' '}
                                                    <DropdownMenuShortcut>S</DropdownMenuShortcut>
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    onClick={() => onMove?.(canvas)}
                                                    className="cursor-pointer rounded-md px-2 py-1.5 text-[13px] font-medium text-[#111] focus:bg-gray-100 focus:text-[#111]"
                                                >
                                                    <FolderInput className="mr-2 size-4 text-[#6f6964]" /> Move canvas{' '}
                                                    <DropdownMenuShortcut>M</DropdownMenuShortcut>
                                                </DropdownMenuItem>
                                                <DropdownMenuSeparator className="my-1 bg-[#e5e5e5]" />
                                                <DropdownMenuItem
                                                    onClick={() => onArchive?.(canvas)}
                                                    className="cursor-pointer rounded-md px-2 py-1.5 text-[13px] font-medium text-[#111] focus:bg-gray-100 focus:text-[#111]"
                                                >
                                                    <Archive className="mr-2 size-4 text-[#6f6964]" /> Archive canvas{' '}
                                                    <DropdownMenuShortcut>A</DropdownMenuShortcut>
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    onClick={() => onDelete?.(canvas)}
                                                    className="cursor-pointer rounded-md px-2 py-1.5 text-[13px] font-medium text-red-600 focus:bg-red-50 focus:text-red-700"
                                                >
                                                    <Trash2 className="mr-2 size-4" /> Delete canvas <DropdownMenuShortcut>⌘⌫</DropdownMenuShortcut>
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </TooltipTrigger>
                                    <TooltipContent side="bottom" className="border-0 bg-[#1a1a1a] px-2 py-1 text-[12px] text-white">
                                        More options
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                        </div>

                        {/* URL bottom center */}
                        <span className="absolute right-0 bottom-4 left-0 mx-auto text-[13px] font-medium text-white">{canvas.domain}</span>
                    </div>
                </div>
            </div>

            {/* Details Below */}
            <div className="flex justify-between pt-2" data-testid="canvas-card-details">
                <div className="flex flex-col">
                    <div className="flex items-center text-left">
                        <h3 className="text-left text-sm font-medium text-gray-800">
                            <button
                                type="button"
                                className="max-w-[240px] truncate rounded-sm py-1 transition-colors duration-100 ease-in-out hover:bg-gray-100 focus:bg-gray-100 focus:outline-none focus-visible:ring-blue-600 focus-visible:ring-offset-2 active:bg-gray-100"
                                onClick={() => onOpen?.(canvas)}
                                title={canvas.title}
                            >
                                {canvas.title}
                            </button>
                        </h3>
                    </div>
                    <div className="flex items-center text-left">
                        <div className="flex items-center text-[13px] text-[#8c8782]">
                            <span>{date}</span>
                            &nbsp;·&nbsp;Website&nbsp;·&nbsp;
                            <TooltipProvider>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <span
                                            className="flex cursor-help items-center rounded-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2"
                                            role="img"
                                            tabIndex={0}
                                            aria-label={`${canvas.commentsCount} comments`}
                                        >
                                            <MessageSquare className="-mt-0.5 mr-0.5 size-3" strokeWidth={2} />
                                            {canvas.commentsCount}
                                        </span>
                                    </TooltipTrigger>
                                    <TooltipContent
                                        side="top"
                                        align="center"
                                        sideOffset={6}
                                        className="w-[190px] rounded-lg border-gray-200 bg-white px-2.5 py-1 text-[12px] text-[#292625] shadow-[0_6px_18px_rgba(0,0,0,0.14)]"
                                    >
                                        <div className="flex items-center justify-between py-0.5">
                                            <span className="flex items-center gap-2">
                                                <span className="size-2.5 rounded-full bg-emerald-500" />
                                                Resolved
                                            </span>
                                            <span className="text-gray-500">{canvas.statuses?.resolved ?? 0}</span>
                                        </div>
                                        <div className="flex items-center justify-between py-0.5">
                                            <span className="flex items-center gap-2">
                                                <span className="size-2.5 rounded-full bg-blue-500" />
                                                Active
                                            </span>
                                            <span className="text-gray-500">{canvas.statuses?.active ?? 0}</span>
                                        </div>
                                        <div className="flex items-center justify-between py-0.5">
                                            <span className="flex items-center gap-2">
                                                <span className="size-2.5 rounded-full bg-orange-500" />
                                                In Progress
                                            </span>
                                            <span className="text-gray-500">{canvas.statuses?.inProgress ?? 0}</span>
                                        </div>
                                        <div className="flex items-center justify-between py-0.5">
                                            <span className="flex items-center gap-2">
                                                <span className="size-2.5 rounded-full bg-purple-500" />
                                                In Review
                                            </span>
                                            <span className="text-gray-500">{canvas.statuses?.inReview ?? 0}</span>
                                        </div>
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                        </div>
                    </div>
                </div>
            </div>
        </article>
    );
}
