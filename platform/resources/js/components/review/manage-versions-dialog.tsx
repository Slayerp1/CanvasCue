import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { router } from '@inertiajs/react';
import { useState } from 'react';

interface VersionRow {
    id: string;
    versionNumber: number;
    name?: string | null;
    createdAt: string;
    threadCount?: number;
}

/** Rename versions and delete older ones (the latest version is the open review round and stays). */
export function ManageVersionsDialog({
    open,
    onOpenChange,
    canvasId,
    versions,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    canvasId: string;
    versions: VersionRow[];
}) {
    const latestId = versions[0]?.id;
    const [names, setNames] = useState<Record<string, string>>({});
    const [confirming, setConfirming] = useState<string | null>(null);
    const [busy, setBusy] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function rename(version: VersionRow) {
        setBusy(version.id);
        router.patch(
            route('canvases.versions.update', { canvas: canvasId, version: version.id }),
            { name: names[version.id] ?? version.name ?? '' },
            {
                preserveScroll: true,
                onError: (bag) => setErrors((current) => ({ ...current, [version.id]: Object.values(bag)[0] ?? 'Could not rename.' })),
                onSuccess: () => setErrors((current) => ({ ...current, [version.id]: '' })),
                onFinish: () => setBusy(null),
            },
        );
    }

    function remove(version: VersionRow) {
        setBusy(version.id);
        router.delete(route('canvases.versions.destroy', { canvas: canvasId, version: version.id }), {
            onError: (bag) => setErrors((current) => ({ ...current, [version.id]: Object.values(bag)[0] ?? 'Could not delete.' })),
            onSuccess: () => {
                setConfirming(null);
                onOpenChange(false);
            },
            onFinish: () => setBusy(null),
        });
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-lg">
                <DialogTitle>Manage versions</DialogTitle>
                <DialogDescription>
                    Name your review rounds. Older versions can be deleted together with their comments; the latest version always stays.
                </DialogDescription>
                <ul className="grid gap-2">
                    {versions.map((version) => {
                        const isLatest = version.id === latestId;
                        const count = version.threadCount ?? 0;
                        const value = names[version.id] ?? version.name ?? '';
                        return (
                            <li key={version.id} className="grid gap-2 rounded-lg border border-[#e7e5e2] p-3">
                                <div className="flex items-center justify-between gap-2 text-[13px]">
                                    <span className="font-medium text-[#242424]">
                                        Version {version.versionNumber}
                                        {isLatest && (
                                            <span className="ml-2 rounded-full bg-[#ECFDF8] px-2 py-0.5 text-[11px] text-[#115E59]">Latest</span>
                                        )}
                                    </span>
                                    <span className="text-[12px] text-[#6b6661]">
                                        {count} {count === 1 ? 'comment' : 'comments'}
                                    </span>
                                </div>
                                <div className="flex gap-2">
                                    <label className="min-w-0 flex-1">
                                        <span className="sr-only">Name for version {version.versionNumber}</span>
                                        <input
                                            value={value}
                                            maxLength={120}
                                            placeholder="Optional name, e.g. After client feedback"
                                            onChange={(event) => setNames((current) => ({ ...current, [version.id]: event.target.value }))}
                                            className="h-8 w-full rounded-md border border-[#c9c5c0] px-2 text-[13px]"
                                        />
                                    </label>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="h-8"
                                        disabled={busy === version.id || value === (version.name ?? '')}
                                        onClick={() => rename(version)}
                                    >
                                        Save
                                    </Button>
                                    {!isLatest && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            className="h-8 text-red-700 hover:bg-red-50 hover:text-red-800"
                                            disabled={busy === version.id}
                                            onClick={() => setConfirming(version.id)}
                                        >
                                            Delete
                                        </Button>
                                    )}
                                </div>
                                {confirming === version.id && (
                                    <div role="alert" className="grid gap-2 rounded-md bg-red-50 p-2.5 text-[13px] text-red-900">
                                        <p>
                                            Delete Version {version.versionNumber}
                                            {count > 0 ? ` and its ${count} ${count === 1 ? 'comment' : 'comments'}` : ''}? This cannot be undone.
                                        </p>
                                        <div className="flex gap-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                className="h-7 bg-red-700 hover:bg-red-800"
                                                disabled={busy === version.id}
                                                onClick={() => remove(version)}
                                            >
                                                Delete permanently
                                            </Button>
                                            <Button type="button" size="sm" variant="outline" className="h-7" onClick={() => setConfirming(null)}>
                                                Cancel
                                            </Button>
                                        </div>
                                    </div>
                                )}
                                {errors[version.id] && (
                                    <p role="alert" className="text-[12px] text-red-700">
                                        {errors[version.id]}
                                    </p>
                                )}
                            </li>
                        );
                    })}
                </ul>
            </DialogContent>
        </Dialog>
    );
}
