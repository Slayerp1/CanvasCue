import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

type Project = {
    id: string;
    name: string;
    description?: string | null;
};

export function ProjectSettingsDialog({ project, open, onClose }: { project: Project | null; open: boolean; onClose: () => void }) {
    const { data, setData, patch, processing, errors, clearErrors } = useForm({
        name: '',
        description: '',
        redirect_back: true,
    });

    useEffect(() => {
        if (project && open) {
            setData({
                name: project.name || '',
                description: project.description || '',
                redirect_back: true,
            });
            clearErrors();
        }
    }, [project, open]);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!project) return;

        patch(route('projects.update', project.id), {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-w-[420px] rounded-2xl border-none p-0 shadow-lg sm:rounded-2xl overflow-hidden">
                <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center rounded-tl-xl rounded-tr-xl border-b border-gray-200 bg-white justify-between">
                    <DialogTitle className="ml-6 text-base font-medium text-gray-800">Project Settings</DialogTitle>
                    <DialogDescription className="sr-only">Edit project settings.</DialogDescription>
                </div>
                <div className="p-5 bg-white">
                    <form onSubmit={handleSubmit} className="flex flex-col gap-4">
                        <div className="flex flex-col gap-1.5">
                            <label htmlFor="name" className="text-xs font-semibold text-gray-700">
                                Project name
                            </label>
                            <input
                                id="name"
                                type="text"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                className={`w-full rounded-md border ${
                                    errors.name ? 'border-red-500 focus:border-red-500 focus:ring-red-200' : 'border-blue-400 focus:border-blue-500 focus:ring-blue-100'
                                } px-3 py-2 text-sm text-gray-800 focus:outline-none focus:ring-2`}
                            />
                            {errors.name && <span className="text-xs text-red-500">{errors.name}</span>}
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <label htmlFor="description" className="text-xs font-semibold text-gray-700">
                                Project description
                            </label>
                            <textarea
                                id="description"
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                rows={4}
                                className={`w-full rounded-md border ${
                                    errors.description ? 'border-red-500 focus:border-red-500 focus:ring-red-200' : 'border-gray-200 focus:border-gray-300 focus:ring-gray-100'
                                } px-3 py-2 text-sm text-gray-800 focus:outline-none focus:ring-2 resize-none`}
                            />
                            {errors.description && <span className="text-xs text-red-500">{errors.description}</span>}
                        </div>

                        <div className="mt-2 flex items-center gap-2">
                            <button
                                type="submit"
                                disabled={processing}
                                className="inline-flex h-9 items-center justify-center rounded-lg bg-[#5376ff] px-4 py-2 text-[14px] font-medium text-white shadow-sm transition hover:bg-[#4364eb] disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {processing ? 'Saving...' : 'Save changes'}
                            </button>
                            <button
                                type="button"
                                onClick={onClose}
                                disabled={processing}
                                className="inline-flex h-9 items-center justify-center rounded-lg border border-gray-200 bg-white px-4 py-2 text-[14px] font-medium text-gray-700 transition hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </DialogContent>
        </Dialog>
    );
}
