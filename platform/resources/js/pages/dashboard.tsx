import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { CanvasCard, type CanvasCardData } from '@/components/canvas-card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { type Project, type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, Globe, Plus, X } from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';

export default function Dashboard() {
    const { projects = [], canvasFilter = 'active' } = usePage<SharedData>().props;

    const allCanvases = useMemo<CanvasCardData[]>(
        () =>
            projects.flatMap((project) =>
                project.canvases.map((canvas) => ({
                    ...canvas,
                    projectName: project.name,
                    projectColor: project.color,
                    canCreateCanvas: project.canCreateCanvas,
                    projectId: project.id,
                    projectArchived: project.archivedAt !== null,
                })),
            ),
        [projects],
    );

    const [isCanvasesExpanded, setIsCanvasesExpanded] = useState(true);
    const [isNewCanvasOpen, setIsNewCanvasOpen] = useState(false);

    const activeProjects = projects.filter((p) => p.archivedAt === null);
    const canCreateCanvas = activeProjects.some((p) => p.canCreateCanvas);

    return (
        <AppSidebarShell activePage="home">
            <Head title="Home" />

            <div className="mx-auto max-w-[1200px] px-8 py-8">
                {/* Page header */}
                <div className="flex items-center justify-between gap-4">
                    <h1 className="text-[22px] font-semibold text-[#111]">Home</h1>
                    {canCreateCanvas && (
                        <button
                            type="button"
                            id="new-canvas-btn"
                            onClick={() => setIsNewCanvasOpen(true)}
                            className="inline-flex items-center gap-2 rounded-lg bg-[#2563ff] px-4 py-2 text-[14px] font-medium text-white shadow-sm transition hover:bg-[#164ff0]"
                        >
                            <Plus className="size-4" strokeWidth={2.5} />
                            New canvas
                        </button>
                    )}
                </div>

                {/* Canvas section */}
                <section className="mt-10" aria-label="Your canvases">
                    <button
                        onClick={() => setIsCanvasesExpanded(!isCanvasesExpanded)}
                        className="flex items-center gap-1.5 text-[11px] font-bold tracking-widest text-[#8c8782] uppercase transition-colors hover:text-[#111]"
                        aria-expanded={isCanvasesExpanded}
                    >
                        <ChevronDown
                            className="size-3.5 transition-transform"
                            style={{ transform: isCanvasesExpanded ? 'rotate(0deg)' : 'rotate(-90deg)' }}
                        />
                        Canvases ({allCanvases.length})
                    </button>

                    {isCanvasesExpanded && (
                        <>
                            {allCanvases.length === 0 ? (
                                <EmptyCanvasState
                                    hasProjects={activeProjects.length > 0}
                                    canCreateCanvas={canCreateCanvas}
                                    onNewCanvas={() => setIsNewCanvasOpen(true)}
                                />
                            ) : (
                                <div className="mt-6 grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                                    {allCanvases.map((canvas) => (
                                        <CanvasCard key={canvas.id} canvas={canvas} />
                                    ))}
                                </div>
                            )}
                        </>
                    )}
                </section>
            </div>

            {/* New Canvas Modal */}
            <NewCanvasModal open={isNewCanvasOpen} onClose={() => setIsNewCanvasOpen(false)} projects={activeProjects} />
        </AppSidebarShell>
    );
}

// ── Empty state ──────────────────────────────────────────────────────────────

function EmptyCanvasState({
    hasProjects,
    canCreateCanvas,
    onNewCanvas,
}: {
    hasProjects: boolean;
    canCreateCanvas: boolean;
    onNewCanvas: () => void;
}) {
    return (
        <div className="mt-12 flex flex-col items-center justify-center rounded-2xl border border-dashed border-[#dedbd8] bg-[#fbfaf9] py-16 text-center">
            <div className="mx-auto grid size-12 place-items-center rounded-xl border-2 border-dashed border-[#c4c0bb] text-[#8c8782]">
                <Globe className="size-6" strokeWidth={1.5} />
            </div>
            <h2 className="mt-5 text-[16px] font-medium text-[#111]">No canvases yet</h2>
            <p className="mt-2 max-w-xs text-[14px] text-[#8c8782]">
                {!hasProjects
                    ? 'Create a project first, then add a canvas from any safe public URL.'
                    : 'Create a website canvas from any safe public URL.'}
            </p>
            {canCreateCanvas && (
                <button
                    type="button"
                    onClick={onNewCanvas}
                    className="mt-6 inline-flex items-center gap-2 rounded-lg bg-[#2563ff] px-4 py-2 text-[14px] font-medium text-white transition-colors hover:bg-[#164ff0]"
                >
                    <Plus className="size-4" strokeWidth={2.5} />
                    New canvas
                </button>
            )}
        </div>
    );
}

// ── New Canvas Modal ─────────────────────────────────────────────────────────

interface NewCanvasModalProps {
    open: boolean;
    onClose: () => void;
    projects: Project[];
}

type NewCanvasForm = {
    [key: string]: string;
    title: string;
    source_url: string;
};

function NewCanvasModal({ open, onClose, projects }: NewCanvasModalProps) {
    const [selectedProjectId, setSelectedProjectId] = useState<string>(projects[0]?.id ?? '');

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm<NewCanvasForm>({
        title: '',
        source_url: '',
    });

    const handleClose = () => {
        reset();
        clearErrors();
        onClose();
    };

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        const projectId = selectedProjectId || projects[0]?.id;
        if (!projectId) return;

        post(route('projects.canvases.store', projectId), {
            onSuccess: handleClose,
            preserveScroll: true,
        });
    };

    if (!open) return null;

    return (
        <Dialog open={open} onOpenChange={(v) => !v && handleClose()}>
            <DialogContent className="overflow-hidden rounded-2xl border border-[#ece8e4] p-0 sm:max-w-[480px]">
                {/* Modal header */}
                <DialogHeader className="flex flex-row items-center justify-between border-b border-[#ece8e4] px-6 py-5">
                    <DialogTitle className="text-[16px] font-semibold text-[#111]">New canvas</DialogTitle>
                    <button
                        type="button"
                        onClick={handleClose}
                        className="grid size-7 place-items-center rounded-md text-[#8c8782] transition-colors hover:bg-[#f0efed]"
                        aria-label="Close"
                    >
                        <X className="size-4" />
                    </button>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-4 px-6 py-5">
                    {/* URL */}
                    <div>
                        <label className="mb-1.5 block text-[13px] font-medium text-[#262626]" htmlFor="nc-source-url">
                            Website URL <span className="text-red-500">*</span>
                        </label>
                        <input
                            id="nc-source-url"
                            type="url"
                            placeholder="https://example.com"
                            value={data.source_url}
                            onChange={(e) => setData('source_url', e.target.value)}
                            className="w-full rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2.5 text-[14px] text-[#111] transition placeholder:text-[#b8b2ac] focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20 focus:outline-none"
                            required
                            autoFocus
                        />
                        {errors.source_url && <p className="mt-1.5 text-[12px] text-red-600">{errors.source_url}</p>}
                    </div>

                    {/* Title (optional) */}
                    <div>
                        <label className="mb-1.5 block text-[13px] font-medium text-[#262626]" htmlFor="nc-title">
                            Title <span className="font-normal text-[#8c8782]">(optional — defaults to page title)</span>
                        </label>
                        <input
                            id="nc-title"
                            type="text"
                            placeholder="My canvas"
                            value={data.title}
                            onChange={(e) => setData('title', e.target.value)}
                            className="w-full rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2.5 text-[14px] text-[#111] transition placeholder:text-[#b8b2ac] focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20 focus:outline-none"
                        />
                        {errors.title && <p className="mt-1.5 text-[12px] text-red-600">{errors.title}</p>}
                    </div>

                    {/* Project selector (if multiple) */}
                    {projects.length > 1 && (
                        <div>
                            <label className="mb-1.5 block text-[13px] font-medium text-[#262626]" htmlFor="nc-project">
                                Project
                            </label>
                            <select
                                id="nc-project"
                                value={selectedProjectId}
                                onChange={(e) => setSelectedProjectId(e.target.value)}
                                className="w-full rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2.5 text-[14px] text-[#111] transition focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20 focus:outline-none"
                            >
                                {projects
                                    .filter((p) => p.canCreateCanvas)
                                    .map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                            </select>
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
                            className="rounded-lg px-4 py-2 text-[14px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={processing || !data.source_url.trim()}
                            className="rounded-lg bg-[#2563ff] px-4 py-2 text-[14px] font-medium text-white transition-colors hover:bg-[#164ff0] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {processing ? 'Creating…' : 'Create canvas'}
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
