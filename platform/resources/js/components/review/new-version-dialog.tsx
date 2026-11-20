import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { type CanvasAssetSource } from '@/types';
import { router } from '@inertiajs/react';
import { useState } from 'react';

const MAX_BYTES = 25 * 1024 * 1024;

/**
 * Starts the next review round: optional name, and for image/PDF canvases a replacement file.
 * Older versions stay available in the versions menu.
 */
export function NewVersionDialog({
    open,
    onOpenChange,
    canvasId,
    asset,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    canvasId: string;
    asset: CanvasAssetSource | null;
}) {
    const [name, setName] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const kind = asset?.kind === 'pdf' ? 'PDF' : asset?.kind === 'email' ? 'email (.eml)' : 'image';

    function close(next: boolean) {
        if (!next) {
            setName('');
            setFile(null);
            setError(null);
        }
        onOpenChange(next);
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();
        if (file && file.size > MAX_BYTES) return setError('Files can be up to 25 MB.');
        setBusy(true);
        router.post(
            route('canvases.versions.store', canvasId),
            { name: name.trim(), ...(file ? { file } : {}) },
            {
                forceFormData: Boolean(file),
                onError: (errors) => setError(errors.file ?? errors.name ?? 'The new version could not be created.'),
                onSuccess: () => {
                    close(false);
                    router.visit(route('canvases.review', canvasId));
                },
                onFinish: () => setBusy(false),
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={close}>
            <DialogContent className="sm:max-w-[440px]">
                <form onSubmit={submit} className="grid gap-4">
                    <div>
                        <DialogTitle>New version</DialogTitle>
                        <DialogDescription className="mt-1">
                            Start the next round of feedback. Older versions and their comments stay available in the versions menu.
                        </DialogDescription>
                    </div>
                    <label className="grid gap-1 text-[13px] font-medium text-[#242424]">
                        Version name <span className="font-normal text-[#8a847e]">(optional)</span>
                        <input
                            value={name}
                            maxLength={120}
                            onChange={(event) => setName(event.target.value)}
                            placeholder="e.g. Homepage redesign"
                            className="h-9 rounded-md border border-[#c9c5c0] px-2.5 text-[14px] font-normal"
                            autoFocus
                        />
                    </label>
                    {asset && (
                        <label className="grid gap-1 text-[13px] font-medium text-[#242424]">
                            Replacement {kind} <span className="font-normal text-[#8a847e]">(optional; keeps the current file if empty)</span>
                            <input
                                type="file"
                                accept={
                                    asset.kind === 'pdf'
                                        ? 'application/pdf'
                                        : asset.kind === 'email'
                                          ? '.eml,message/rfc822'
                                          : 'image/png,image/jpeg,image/gif,image/webp'
                                }
                                onChange={(event) => setFile(event.target.files?.[0] ?? null)}
                                className="text-[13px] font-normal"
                            />
                        </label>
                    )}
                    {error && (
                        <p role="alert" className="text-[13px] text-red-600">
                            {error}
                        </p>
                    )}
                    <div className="flex gap-2">
                        <Button type="submit" disabled={busy} className="bg-[#0F766E] hover:bg-[#115E59]">
                            {busy ? 'Creating…' : 'Create new version'}
                        </Button>
                        <Button type="button" variant="outline" onClick={() => close(false)}>
                            Never mind
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
