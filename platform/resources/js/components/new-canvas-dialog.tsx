import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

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
    const currentWorkspace = usePage().props.currentWorkspace as { id: string } | null;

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
        if (!currentWorkspace?.id) {
            setErrors({ source_url: 'Workspace context is missing.' });
            return;
        }

        post(route('workspaces.canvases.store', currentWorkspace.id), {
            preserveScroll: true,
            onSuccess: handleClose,
        });
    };

    if (!open) return null;

    return (
        <Dialog open={open} onOpenChange={(v) => !v && handleClose()}>
            <DialogContent className="overflow-hidden rounded-2xl border border-[#ece8e4] bg-[#fbfaf9] p-0 shadow-xl sm:max-w-[480px]">
                <form onSubmit={handleSubmit} className="px-10 pt-12 pb-10 text-center">
                    <DialogTitle className="mb-6 text-base font-medium text-black">Create a website canvas</DialogTitle>
                    <div className="space-y-1.5 text-left">
                        <Label htmlFor="nc-source-url" className="mb-1.5 block text-left text-base font-medium text-gray-900">
                            Enter a website URL
                        </Label>
                        <div className="relative">
                            <input
                                id="nc-source-url"
                                type="url"
                                placeholder="example-website.com"
                                value={data.source_url}
                                onChange={(e) => {
                                    setData('source_url', e.target.value);
                                    if (errors.source_url) setErrors((prev) => ({ ...prev, source_url: '' }));
                                }}
                                className={`w-full rounded-lg border ${errors.source_url ? 'border-red-500' : 'border-[#a8b1db]'} bg-white py-3 pr-12 pl-3.5 text-[14px] text-[#111] transition placeholder:text-[#b8b2ac] focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20 focus:outline-none`}
                                required
                                autoFocus
                            />
                            <button
                                type="submit"
                                disabled={processing || !data.source_url.trim()}
                                className={`absolute top-1/2 right-2 -translate-y-1/2 p-1 transition-colors focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 ${data.source_url.trim() ? 'text-[#2563ff] hover:text-[#2563ff]/80 focus:text-[#2563ff]' : 'text-[#a8b1db]'}`}
                            >
                                <svg
                                    xmlns="http://www.w3.org/2000/svg"
                                    width="24"
                                    height="24"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="1.5"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    className="size-6"
                                >
                                    <circle cx="12" cy="12" r="10" />
                                    <path d="M8 12h8" />
                                    <path d="m12 16 4-4-4-4" />
                                </svg>
                            </button>
                        </div>
                        {(errors.source_url || serverErrors.source_url) && (
                            <p className="mt-2 text-[12px] text-red-600">{errors.source_url || serverErrors.source_url}</p>
                        )}
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
