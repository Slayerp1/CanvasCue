import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { useForm } from '@inertiajs/react';
import { CheckCircle2, LoaderCircle, RotateCcw } from 'lucide-react';
import { type FormEvent } from 'react';

export type ReviewDecisionOutcome = 'approved' | 'changes_requested';

type FinishReviewForm = {
    decision: ReviewDecisionOutcome;
    note: string;
    canvas_version_id: string;
};

type FinishReviewDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    finishUrl: string;
    canvasVersionId: string;
    versionNumber: number;
};

const NOTE_LIMIT = 2000;

const OUTCOMES: Array<{ value: ReviewDecisionOutcome; label: string; description: string }> = [
    {
        value: 'approved',
        label: 'Approve',
        description: 'This version is ready. Reviewers can still reopen it later.',
    },
    {
        value: 'changes_requested',
        label: 'Request changes',
        description: 'This version needs another round before it can be approved.',
    },
];

export function FinishReviewDialog({ open, onOpenChange, finishUrl, canvasVersionId, versionNumber }: FinishReviewDialogProps) {
    const form = useForm<FinishReviewForm>({
        decision: 'approved',
        note: '',
        canvas_version_id: canvasVersionId,
    });

    function close(next: boolean) {
        if (form.processing) return;
        if (!next) {
            form.reset();
            form.clearErrors();
        }
        onOpenChange(next);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({ ...data, canvas_version_id: canvasVersionId }));
        form.post(finishUrl, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    }

    const isApproval = form.data.decision === 'approved';

    return (
        <Dialog open={open} onOpenChange={close}>
            <DialogContent className="max-w-[460px] gap-0 overflow-hidden rounded-xl border border-gray-100 bg-white p-0 shadow-xl">
                <form onSubmit={submit}>
                    <DialogHeader className="px-6 pt-6 text-left">
                        <DialogTitle className="text-base font-semibold text-[#111]">Finish review</DialogTitle>
                        <DialogDescription className="mt-1 text-sm text-[#6f6964]">
                            Record your decision for version {versionNumber}. New comments close once the review is finished.
                        </DialogDescription>
                    </DialogHeader>

                    <fieldset className="grid gap-2 px-6 pt-5">
                        <legend className="sr-only">Decision</legend>
                        {OUTCOMES.map((outcome) => {
                            const selected = form.data.decision === outcome.value;
                            return (
                                <label
                                    key={outcome.value}
                                    className={cn(
                                        'flex cursor-pointer items-start gap-3 rounded-lg border px-3 py-2.5 transition-colors focus-within:ring-2 focus-within:ring-[#2563ff]/40',
                                        selected
                                            ? outcome.value === 'approved'
                                                ? 'border-[#087f5b] bg-[#ecfdf5]'
                                                : 'border-[#d97706] bg-[#fffbeb]'
                                            : 'border-gray-200 hover:bg-gray-50',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="decision"
                                        value={outcome.value}
                                        checked={selected}
                                        onChange={() => form.setData('decision', outcome.value)}
                                        className="mt-0.5 accent-[#2563ff]"
                                    />
                                    <span className="grid gap-0.5">
                                        <span className="text-sm font-medium text-[#111]">{outcome.label}</span>
                                        <span className="text-sm text-[#6f6964]">{outcome.description}</span>
                                    </span>
                                </label>
                            );
                        })}
                        <InputError message={form.errors.decision} />
                    </fieldset>

                    <div className="grid gap-1.5 px-6 pt-4 pb-6">
                        <div className="flex items-baseline justify-between">
                            <Label htmlFor="finish-review-note" className="text-sm text-[#111]">
                                Note {isApproval ? <span className="font-normal text-[#6f6964]">(optional)</span> : null}
                            </Label>
                            <span className="text-xs text-[#6f6964]" aria-live="polite">
                                {form.data.note.length}/{NOTE_LIMIT}
                            </span>
                        </div>
                        <textarea
                            id="finish-review-note"
                            value={form.data.note}
                            maxLength={NOTE_LIMIT}
                            rows={4}
                            onChange={(event) => form.setData('note', event.target.value)}
                            placeholder={isApproval ? 'Anything the team should know?' : 'What needs to change before approval?'}
                            className="w-full resize-none rounded-md border border-gray-200 px-3 py-2 text-sm text-[#111] outline-none placeholder:text-[#9ca3af] focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20"
                        />
                        <InputError message={form.errors.note} />
                        <InputError message={form.errors.canvas_version_id} />
                    </div>

                    <DialogFooter className="flex flex-row items-center justify-end gap-2 border-t border-gray-100 px-6 py-4">
                        <Button type="button" variant="outline" className="h-9" onClick={() => close(false)} disabled={form.processing}>
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing}
                            className={cn('h-9 text-white', isApproval ? 'bg-[#087f5b] hover:bg-[#066c4d]' : 'bg-[#b45309] hover:bg-[#92400e]')}
                        >
                            {form.processing ? (
                                <LoaderCircle className="mr-2 size-4 animate-spin" />
                            ) : isApproval ? (
                                <CheckCircle2 className="mr-2 size-4" />
                            ) : (
                                <RotateCcw className="mr-2 size-4" />
                            )}
                            {isApproval ? 'Approve version' : 'Request changes'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
