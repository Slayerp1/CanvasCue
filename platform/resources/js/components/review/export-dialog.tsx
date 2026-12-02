import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { type ReviewThreadStatus } from '@/types';
import { Download } from 'lucide-react';
import { useEffect, useState } from 'react';

const STATUS_OPTIONS: Array<[ReviewThreadStatus, string]> = [
    ['open', 'Active'],
    ['in_progress', 'In Progress'],
    ['in_review', 'In Review'],
    ['resolved', 'Resolved'],
];

type Scope = 'all' | 'status' | 'selected';

/** Builds the export address: everything, some statuses, or the selected comments. */
export function exportUrl(canvasId: string, format: 'csv' | 'pdf', scope: Scope, statuses: ReviewThreadStatus[], selectedIds: string[]): string {
    const query: Record<string, string> = {};
    if (scope === 'status' && statuses.length > 0) query.status = statuses.join(',');
    if (scope === 'selected' && selectedIds.length > 0) query.threads = selectedIds.join(',');

    return route(format === 'csv' ? 'canvases.export.csv' : 'canvases.export.pdf', { canvas: canvasId, ...query });
}

/** "Export feedback": pick which comments (all, by status, or the selected ones) and the format. */
export function ExportDialog({
    canvasId,
    open,
    onOpenChange,
    selectedIds = [],
}: {
    canvasId: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    selectedIds?: string[];
}) {
    const [scope, setScope] = useState<Scope>('all');
    const [statuses, setStatuses] = useState<ReviewThreadStatus[]>(['open', 'in_progress', 'in_review']);
    const [format, setFormat] = useState<'csv' | 'pdf'>('csv');

    useEffect(() => {
        if (open) setScope(selectedIds.length > 0 ? 'selected' : 'all');
    }, [open, selectedIds.length]);

    const invalid = (scope === 'status' && statuses.length === 0) || (scope === 'selected' && selectedIds.length === 0);
    const toggleStatus = (status: ReviewThreadStatus, checked: boolean) =>
        setStatuses((current) => (checked ? [...current, status] : current.filter((item) => item !== status)));

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-w-[420px]">
                <DialogTitle>Export feedback</DialogTitle>
                <DialogDescription>Download comments with their status, assignee, page and a link back to each one.</DialogDescription>

                <fieldset className="grid gap-2 text-[14px]">
                    <legend className="mb-1 text-[12px] font-semibold tracking-wide text-[#6b6661] uppercase">Comments</legend>
                    <label className="flex items-center gap-2">
                        <input type="radio" name="export-scope" checked={scope === 'all'} onChange={() => setScope('all')} />
                        All comments
                    </label>
                    <label className="flex items-center gap-2">
                        <input type="radio" name="export-scope" checked={scope === 'status'} onChange={() => setScope('status')} />
                        By status
                    </label>
                    {scope === 'status' && (
                        <div className="ml-6 grid grid-cols-2 gap-1.5" data-testid="export-statuses">
                            {STATUS_OPTIONS.map(([value, label]) => (
                                <label key={value} className="flex items-center gap-2 text-[13px] text-[#3f3b37]">
                                    <input
                                        type="checkbox"
                                        checked={statuses.includes(value)}
                                        onChange={(event) => toggleStatus(value, event.target.checked)}
                                    />
                                    {label}
                                </label>
                            ))}
                        </div>
                    )}
                    <label className={`flex items-center gap-2 ${selectedIds.length === 0 ? 'text-[#a19c97]' : ''}`}>
                        <input
                            type="radio"
                            name="export-scope"
                            disabled={selectedIds.length === 0}
                            checked={scope === 'selected'}
                            onChange={() => setScope('selected')}
                        />
                        Selected comments ({selectedIds.length})
                    </label>
                    {selectedIds.length === 0 && (
                        <p className="ml-6 text-[12px] text-[#6b6661]">Use "Select" in the comment list to pick comments first.</p>
                    )}
                </fieldset>

                <fieldset className="grid gap-2 text-[14px]">
                    <legend className="mb-1 text-[12px] font-semibold tracking-wide text-[#6b6661] uppercase">Format</legend>
                    <div className="flex gap-4">
                        <label className="flex items-center gap-2">
                            <input type="radio" name="export-format" checked={format === 'csv'} onChange={() => setFormat('csv')} />
                            CSV (spreadsheet)
                        </label>
                        <label className="flex items-center gap-2">
                            <input type="radio" name="export-format" checked={format === 'pdf'} onChange={() => setFormat('pdf')} />
                            PDF
                        </label>
                    </div>
                </fieldset>

                <div className="flex justify-end gap-2 pt-2">
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                        Cancel
                    </Button>
                    <Button asChild={!invalid} disabled={invalid} className="bg-[#0F766E] text-white hover:bg-[#115E59]">
                        {invalid ? (
                            <span>
                                <Download className="size-4" /> Download
                            </span>
                        ) : (
                            <a
                                href={exportUrl(canvasId, format, scope, statuses, selectedIds)}
                                data-testid="export-download"
                                onClick={() => onOpenChange(false)}
                            >
                                <Download className="size-4" /> Download
                            </a>
                        )}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
