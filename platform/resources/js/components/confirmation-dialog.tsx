import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { LoaderCircle, OctagonAlert, TriangleAlert } from 'lucide-react';

type ConfirmationDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Dialog title shown to screen readers and visually */
    title: string;
    /** Descriptive sentence explaining what will happen */
    description: string;
    /** Label for the confirm button. Defaults to "Confirm" */
    confirmLabel?: string;
    /** Label for the cancel button. Defaults to "Cancel" */
    cancelLabel?: string;
    /** Visual variant. "danger" = red confirm button, "warning" = amber */
    variant?: 'danger' | 'warning';
    /** Whether the confirm action is in progress */
    loading?: boolean;
    onConfirm: () => void;
    onCancel?: () => void;
};

export function ConfirmationDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel = 'Confirm',
    cancelLabel = 'Cancel',
    variant = 'danger',
    loading = false,
    onConfirm,
    onCancel,
}: ConfirmationDialogProps) {
    const handleCancel = () => {
        onCancel?.();
        onOpenChange(false);
    };

    const isDanger = variant === 'danger';

    return (
        <Dialog open={open} onOpenChange={(v) => !v && handleCancel()}>
            <DialogContent className="max-w-[420px] overflow-hidden rounded-xl border border-gray-100 bg-white p-0 shadow-xl">
                <div className="p-6">
                    {/* Icon */}
                    <div className={`mb-4 flex size-10 items-center justify-center rounded-full ${isDanger ? 'bg-red-50' : 'bg-amber-50'}`}>
                        {isDanger ? <OctagonAlert className="size-5 text-red-600" /> : <TriangleAlert className="size-5 text-amber-500" />}
                    </div>

                    <DialogHeader className="text-left">
                        <DialogTitle className="text-[15px] font-semibold text-[#111]">{title}</DialogTitle>
                        <DialogDescription className="mt-1.5 text-[13px] leading-relaxed text-[#6f6964]">{description}</DialogDescription>
                    </DialogHeader>
                </div>

                <DialogFooter className="flex flex-row items-center justify-end gap-2 border-t border-gray-100 px-6 py-4">
                    <button
                        type="button"
                        onClick={handleCancel}
                        disabled={loading}
                        className="h-9 rounded-md border border-gray-200 bg-white px-4 text-[13px] font-medium text-[#111] transition-colors hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 disabled:opacity-50"
                    >
                        {cancelLabel}
                    </button>
                    <button
                        type="button"
                        onClick={onConfirm}
                        disabled={loading}
                        className={`flex h-9 items-center gap-2 rounded-md px-4 text-[13px] font-medium text-white transition-colors focus:outline-none focus-visible:ring-2 disabled:opacity-50 ${
                            isDanger
                                ? 'bg-red-600 hover:bg-red-700 focus-visible:ring-red-600'
                                : 'bg-amber-500 hover:bg-amber-600 focus-visible:ring-amber-500'
                        }`}
                    >
                        {loading && <LoaderCircle className="size-3.5 animate-spin" />}
                        {confirmLabel}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
