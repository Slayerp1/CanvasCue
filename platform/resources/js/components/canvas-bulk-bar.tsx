import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Archive, ArchiveRestore, FolderInput, LoaderCircle, Trash2, X } from 'lucide-react';
import { useState } from 'react';

export type CanvasBulkAction = 'archive' | 'restore' | 'delete';

type Props = {
    workspaceId: string;
    selectedIds: string[];
    /** Archive view offers Unarchive; the home view offers Move and Archive. */
    archivedView: boolean;
    onMove: () => void;
    onClear: () => void;
    onDone: (message: string) => void;
};

/** Sticky bar shown while canvases are selected on the dashboard. */
export function CanvasBulkBar({ workspaceId, selectedIds, archivedView, onMove, onClear, onDone }: Props) {
    const [pending, setPending] = useState<CanvasBulkAction | null>(null);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [error, setError] = useState('');
    const count = selectedIds.length;

    if (count === 0) return null;

    const run = async (action: CanvasBulkAction) => {
        setPending(action);
        setError('');
        try {
            const response = await fetch(route('workspaces.canvases.bulk', workspaceId), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
                },
                body: JSON.stringify({ action, canvas_ids: selectedIds }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || 'The change could not be saved.');
            onDone(data.message ?? 'Done.');
        } catch (caught) {
            setError(caught instanceof Error ? caught.message : 'The change could not be saved.');
        } finally {
            setPending(null);
        }
    };

    const buttonClass =
        'inline-flex h-8 items-center gap-1.5 rounded-md px-3 text-[13px] font-medium text-white transition-colors hover:bg-white/15 focus:outline-none focus-visible:ring-2 focus-visible:ring-white disabled:opacity-50';

    return (
        <>
            <div
                role="toolbar"
                aria-label="Selected canvases"
                data-testid="canvas-bulk-bar"
                className="fixed bottom-6 left-1/2 z-40 flex max-w-[calc(100vw-32px)] -translate-x-1/2 flex-wrap items-center gap-1 rounded-xl bg-[#1f1d1b] px-3 py-2 text-white shadow-xl"
            >
                <span className="px-2 text-[13px] font-medium" aria-live="polite">
                    {count} selected
                </span>
                <span className="mx-1 h-5 w-px bg-white/20" aria-hidden="true" />
                {archivedView ? (
                    <button type="button" className={buttonClass} disabled={pending !== null} onClick={() => run('restore')}>
                        {pending === 'restore' ? <LoaderCircle className="size-4 animate-spin" /> : <ArchiveRestore className="size-4" />}
                        Unarchive
                    </button>
                ) : (
                    <>
                        <button type="button" className={buttonClass} disabled={pending !== null} onClick={onMove}>
                            <FolderInput className="size-4" />
                            Move
                        </button>
                        <button type="button" className={buttonClass} disabled={pending !== null} onClick={() => run('archive')}>
                            {pending === 'archive' ? <LoaderCircle className="size-4 animate-spin" /> : <Archive className="size-4" />}
                            Archive
                        </button>
                    </>
                )}
                <button
                    type="button"
                    className={`${buttonClass} text-red-300 hover:text-red-200`}
                    disabled={pending !== null}
                    onClick={() => setConfirmDelete(true)}
                >
                    {pending === 'delete' ? <LoaderCircle className="size-4 animate-spin" /> : <Trash2 className="size-4" />}
                    Delete
                </button>
                <span className="mx-1 h-5 w-px bg-white/20" aria-hidden="true" />
                <button type="button" className={buttonClass} onClick={onClear} aria-label="Clear selection">
                    <X className="size-4" />
                </button>
                {error && (
                    <p role="alert" className="w-full px-2 pb-1 text-[12px] text-red-300">
                        {error}
                    </p>
                )}
            </div>

            <ConfirmationDialog
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
                title={`Delete ${count} ${count === 1 ? 'canvas' : 'canvases'}?`}
                description="The selected canvases and all their comments will be permanently deleted. This cannot be undone."
                confirmLabel="Delete"
                variant="danger"
                onConfirm={() => {
                    setConfirmDelete(false);
                    void run('delete');
                }}
            />
        </>
    );
}
