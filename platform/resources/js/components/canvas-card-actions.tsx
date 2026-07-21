import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { type MockCanvas } from '@/data/mock-canvases';
import { Archive, Copy, FolderInput, MoreHorizontal, Pencil, RotateCcw, Trash2 } from 'lucide-react';

interface CanvasCardActionsProps {
    canvas: MockCanvas;
    onArchive?: (id: string) => void;
    onRestore?: (id: string) => void;
    onDelete?: (id: string) => void;
}

export function CanvasCardActions({ canvas, onArchive, onRestore, onDelete }: CanvasCardActionsProps) {
    const isArchived = canvas.archivedAt !== null;

    return (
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
            <DropdownMenuContent align="end" className="w-48">
                <DropdownMenuItem onClick={() => console.log('Rename', canvas.id)}>
                    <Pencil className="mr-2 size-4" />
                    Rename
                </DropdownMenuItem>
                <DropdownMenuItem onClick={() => console.log('Move to project', canvas.id)}>
                    <FolderInput className="mr-2 size-4" />
                    Move to project
                </DropdownMenuItem>
                <DropdownMenuItem onClick={() => console.log('Duplicate', canvas.id)}>
                    <Copy className="mr-2 size-4" />
                    Duplicate
                </DropdownMenuItem>

                <DropdownMenuSeparator />

                {isArchived ? (
                    <DropdownMenuItem onClick={() => onRestore?.(canvas.id)}>
                        <RotateCcw className="mr-2 size-4" />
                        Restore canvas
                    </DropdownMenuItem>
                ) : (
                    <DropdownMenuItem onClick={() => onArchive?.(canvas.id)}>
                        <Archive className="mr-2 size-4" />
                        Archive canvas
                    </DropdownMenuItem>
                )}

                <DropdownMenuItem onClick={() => onDelete?.(canvas.id)} className="text-red-600 focus:bg-red-50 focus:text-red-700">
                    <Trash2 className="mr-2 size-4" />
                    Delete canvas
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
