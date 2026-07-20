import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { type Canvas } from '@/types';
import { Link, useForm } from '@inertiajs/react';
import { Archive, Download, MessageSquare, MoreHorizontal, RotateCcw } from 'lucide-react';

export interface CanvasCardData extends Canvas {
    projectName: string;
    projectColor: string | null;
    projectArchived: boolean;
    versionsCount?: number;
    canCreateCanvas?: boolean;
    projectId?: string;
}

export function CanvasCard({ canvas }: { canvas: CanvasCardData }) {
    const { post, processing } = useForm({});
    const isArchived = canvas.archivedAt !== null;

    const archiveCanvas = () => {
        post(route('canvases.archive', canvas.id), { preserveScroll: true });
    };

    const restoreCanvas = () => {
        post(route('canvases.restore', canvas.id), { preserveScroll: true });
    };

    const date = canvas.createdAt
        ? new Date(canvas.createdAt).toLocaleDateString('en-US', {
              month: 'short',
              day: 'numeric',
          })
        : '';

    return (
        <article className="group relative flex flex-col">
            {/* Thumbnail */}
            <Link
                href={route('canvases.review', canvas.id)}
                className="relative block aspect-[4/3] w-full overflow-hidden rounded-xl border border-[#ece8e4] bg-[#f4f4f4] transition hover:shadow-[0_12px_30px_rgb(0,0,0,0.08)]"
            >
                {/* Simulated browser chrome thumbnail */}
                <div className="absolute inset-x-2 top-2 bottom-0 flex flex-col overflow-hidden rounded-t-lg border border-b-0 border-[#ece8e4] bg-white shadow-sm">
                    <div className="flex h-5 shrink-0 items-center gap-1.5 border-b border-[#ece8e4] bg-[#f7f6f5] px-2.5">
                        <div className="size-2 rounded-full bg-[#ff5f56]" />
                        <div className="size-2 rounded-full bg-[#ffbd2e]" />
                        <div className="size-2 rounded-full bg-[#27c93f]" />
                        <div className="ml-2 h-3 flex-1 rounded-sm bg-[#eceae8]" />
                    </div>
                    <div
                        className="flex-1 bg-cover bg-center bg-no-repeat"
                        style={{
                            backgroundImage: `url('https://picsum.photos/seed/${canvas.id}/400/300')`,
                        }}
                    >
                        <div className="flex h-full w-full items-end bg-black/10 p-3">
                            <span className="line-clamp-2 text-xs leading-snug font-medium text-white drop-shadow-sm">{canvas.title}</span>
                        </div>
                    </div>
                </div>
            </Link>

            {/* Card info */}
            <div className="mt-3 flex items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                    <Link
                        href={route('canvases.review', canvas.id)}
                        className="block truncate text-[14px] font-medium text-[#111] underline-offset-2 hover:underline"
                    >
                        {canvas.title}
                    </Link>
                    <div className="mt-0.5 flex items-center gap-1.5 text-[12px] text-[#8c8782]">
                        <span>{date}</span>
                        <span>·</span>
                        <span>{canvas.projectName}</span>
                        <span>·</span>
                        <div className="flex items-center gap-0.5">
                            <MessageSquare className="size-3" strokeWidth={1.75} />
                            <span>0</span>
                        </div>
                    </div>
                </div>

                <div className="shrink-0 opacity-0 transition-opacity group-hover:opacity-100">
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <button
                                type="button"
                                className="grid size-7 place-items-center rounded-md text-[#8c8782] transition-colors hover:bg-[#f0efed] hover:text-[#111]"
                                aria-label="Canvas options"
                            >
                                <MoreHorizontal className="size-4" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-44">
                            <DropdownMenuItem asChild>
                                <a href={route('canvases.export.csv', canvas.id)} className="w-full cursor-pointer">
                                    <Download className="mr-2 size-4" />
                                    Export CSV
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <a href={route('canvases.export.pdf', canvas.id)} className="w-full cursor-pointer">
                                    <Download className="mr-2 size-4" />
                                    Export PDF
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            {isArchived ? (
                                <DropdownMenuItem onSelect={restoreCanvas} disabled={processing || !canvas.canRestore}>
                                    <RotateCcw className="mr-2 size-4" />
                                    Restore canvas
                                </DropdownMenuItem>
                            ) : (
                                <DropdownMenuItem
                                    onSelect={archiveCanvas}
                                    disabled={processing || !canvas.canArchive}
                                    className="text-red-600 focus:bg-red-50 focus:text-red-700"
                                >
                                    <Archive className="mr-2 size-4" />
                                    Archive canvas
                                </DropdownMenuItem>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </article>
    );
}
