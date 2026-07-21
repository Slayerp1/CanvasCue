import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface NewCanvasDialogProps {
    open: boolean;
    onClose: () => void;
    projects: Array<{ id: string; name: string; canCreateCanvas: boolean }>;
}

type NewCanvasForm = {
    title: string;
    source_url: string;
};

export function NewCanvasDialog({ open, onClose, projects }: NewCanvasDialogProps) {
    const creatableProjects = projects.filter((project) => project.canCreateCanvas);
    const [selectedProjectId, setSelectedProjectId] = useState<string>(creatableProjects[0]?.id ?? '');

    useEffect(() => {
        if (!creatableProjects.some((project) => project.id === selectedProjectId)) {
            setSelectedProjectId(creatableProjects[0]?.id ?? '');
        }
    }, [creatableProjects, selectedProjectId]);

    const {
        data,
        setData,
        reset,
        clearErrors,
        post,
        processing,
        errors: serverErrors,
    } = useForm<NewCanvasForm>({
        title: '',
        source_url: '',
    });

    const [errors, setErrors] = useState<Record<string, string>>({});

    const handleClose = () => {
        reset();
        clearErrors();
        setErrors({});
        onClose();
    };

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();

        // Simple client side validation for the mock
        if (!data.source_url) {
            setErrors({ source_url: 'The URL field is required.' });
            return;
        }

        try {
            new URL(data.source_url);
        } catch {
            setErrors({ source_url: 'Please enter a valid URL.' });
            return;
        }

        setErrors({});
        if (!selectedProjectId) {
            setErrors({ source_url: 'Choose a project before creating a canvas.' });
            return;
        }

        post(route('projects.canvases.store', selectedProjectId), {
            preserveScroll: true,
            onSuccess: handleClose,
        });
    };

    if (!open) return null;

    return (
        <Dialog open={open} onOpenChange={(v) => !v && handleClose()}>
            <DialogContent className="overflow-hidden rounded-2xl border border-[#ece8e4] bg-white p-0 shadow-xl sm:max-w-[480px]">
                {/* Modal header */}
                <DialogHeader className="flex flex-row items-center justify-between border-b border-[#ece8e4] px-6 py-5">
                    <DialogTitle className="text-[16px] font-semibold text-[#111]">New canvas</DialogTitle>
                    <button
                        type="button"
                        onClick={handleClose}
                        className="grid size-7 place-items-center rounded-md text-[#8c8782] transition-colors hover:bg-[#f0efed] focus:ring-2 focus:ring-[#2563ff] focus:outline-none"
                        aria-label="Close"
                    >
                        <X className="size-4" />
                    </button>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-4 px-6 py-5">
                    {/* URL */}
                    <div className="space-y-1.5">
                        <Label htmlFor="nc-source-url" className="text-[13px] font-medium text-[#262626]">
                            Website URL <span className="text-red-500">*</span>
                        </Label>
                        <input
                            id="nc-source-url"
                            type="url"
                            placeholder="https://example.com"
                            value={data.source_url}
                            onChange={(e) => {
                                setData('source_url', e.target.value);
                                if (errors.source_url) setErrors((prev) => ({ ...prev, source_url: '' }));
                            }}
                            className={`w-full rounded-lg border ${errors.source_url ? 'border-red-500' : 'border-[#dedbd8]'} bg-white px-3.5 py-2.5 text-[14px] text-[#111] transition placeholder:text-[#b8b2ac] focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20 focus:outline-none`}
                            required
                            autoFocus
                        />
                        {(errors.source_url || serverErrors.source_url) && (
                            <p className="text-[12px] text-red-600">{errors.source_url || serverErrors.source_url}</p>
                        )}
                    </div>

                    {/* Title (optional) */}
                    <div className="space-y-1.5">
                        <Label htmlFor="nc-title" className="text-[13px] font-medium text-[#262626]">
                            Title <span className="font-normal text-[#8c8782]">(optional — defaults to page title)</span>
                        </Label>
                        <input
                            id="nc-title"
                            type="text"
                            placeholder="My canvas"
                            value={data.title}
                            onChange={(e) => setData('title', e.target.value)}
                            className="w-full rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2.5 text-[14px] text-[#111] transition placeholder:text-[#b8b2ac] focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20 focus:outline-none"
                        />
                    </div>

                    {/* Project selector (if multiple) */}
                    {projects.length > 1 && (
                        <div className="space-y-1.5">
                            <Label htmlFor="nc-project" className="text-[13px] font-medium text-[#262626]">
                                Project
                            </Label>
                            <Select value={selectedProjectId} onValueChange={setSelectedProjectId}>
                                <SelectTrigger
                                    id="nc-project"
                                    className="h-auto w-full rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2.5 text-[14px] text-[#111] transition focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20 focus:outline-none data-[state=open]:border-[#2563ff] data-[state=open]:ring-2 data-[state=open]:ring-[#2563ff]/20"
                                >
                                    <SelectValue placeholder="Select project" />
                                </SelectTrigger>
                                <SelectContent className="border-[#dedbd8] bg-white">
                                    {projects
                                        .filter((p) => p.canCreateCanvas)
                                        .map((p) => (
                                            <SelectItem
                                                key={p.id}
                                                value={p.id}
                                                className="cursor-pointer text-[#111] focus:bg-[#f0efed] focus:text-[#111]"
                                            >
                                                {p.name}
                                            </SelectItem>
                                        ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}

                    {/* Safety notice */}
                    <p className="rounded-lg border border-[#ece8e4] bg-[#fbfaf9] px-3 py-2.5 text-[12px] text-[#8c8782]">
                        CanvasCue validates the URL for safety before saving. Private IPs, loopback addresses, and credential-embedded URLs are
                        rejected.
                    </p>

                    {/* Actions */}
                    <div className="flex items-center justify-end gap-3 pt-1">
                        <button
                            type="button"
                            onClick={handleClose}
                            className="rounded-lg px-4 py-2 text-[14px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed] focus:ring-2 focus:ring-[#2563ff] focus:outline-none"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={processing || !data.source_url.trim()}
                            className="rounded-lg bg-[#2563ff] px-4 py-2 text-[14px] font-medium text-white transition-colors hover:bg-[#164ff0] focus:ring-2 focus:ring-[#2563ff] focus:ring-offset-2 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {processing ? 'Creating…' : 'Create canvas'}
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
