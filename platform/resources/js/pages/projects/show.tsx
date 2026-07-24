import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { CanvasCard } from '@/components/canvas-card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { type ProjectDetail } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { Archive, Globe, Plus, RotateCcw, Settings, Users, X } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface ProjectShowProps {
    project: ProjectDetail;
    canvasFilter: 'active' | 'archived' | 'all';
}

export default function ProjectShow({ project, canvasFilter }: ProjectShowProps) {
    const [isNewCanvasOpen, setIsNewCanvasOpen] = useState(false);
    const [localCanvasFilter, setLocalCanvasFilter] = useState(canvasFilter);

    const [isEditingName, setIsEditingName] = useState(false);
    const [isEditingDescription, setIsEditingDescription] = useState(false);

    const updateForm = useForm({
        name: project.name,
        description: project.description ?? '',
        redirect_back: true,
    });

    useEffect(() => {
        updateForm.setData({
            name: project.name,
            description: project.description ?? '',
            redirect_back: true,
        });
    }, [project.name, project.description]);

    const handleNameSave = () => {
        setIsEditingName(false);
        const nameVal = updateForm.data.name.trim();
        if (!nameVal) {
            updateForm.setData('name', project.name);
            return;
        }
        if (nameVal === project.name) return;

        updateForm.patch(route('projects.update', project.id), {
            preserveScroll: true,
        });
    };

    const handleDescriptionSave = () => {
        setIsEditingDescription(false);
        const descVal = updateForm.data.description.trim();
        if (descVal === (project.description ?? '')) return;

        updateForm.patch(route('projects.update', project.id), {
            preserveScroll: true,
        });
    };

    const archiveForm = useForm({});
    const restoreForm = useForm({});

    const isArchived = project.archivedAt !== null;

    const filterTabs: { label: string; value: 'active' | 'archived' | 'all' }[] = [
        { label: 'Active', value: 'active' },
        { label: 'Archived', value: 'archived' },
        { label: 'All', value: 'all' },
    ];

    return (
        <AppSidebarShell activePage="project">
            <Head title={project.name} />

            <div className="mx-auto max-w-[1200px] px-8 py-8">
                {/* Breadcrumb */}
                <nav className="flex items-center gap-2 text-[13px] text-[#8c8782]" aria-label="Breadcrumb">
                    <Link href={route('dashboard')} className="transition-colors hover:text-[#111]">
                        Home
                    </Link>
                    <span>›</span>
                    <span className="max-w-xs truncate font-medium text-[#111]">{project.name}</span>
                </nav>

                {/* Project header */}
                <div className="mt-6 flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-3">
                            {project.color && <div className="size-4 shrink-0 rounded-full" style={{ backgroundColor: project.color }} />}
                            {isEditingName ? (
                                <input
                                    type="text"
                                    value={updateForm.data.name}
                                    onChange={(e) => updateForm.setData('name', e.target.value)}
                                    onBlur={handleNameSave}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') handleNameSave();
                                        if (e.key === 'Escape') {
                                            updateForm.setData('name', project.name);
                                            setIsEditingName(false);
                                        }
                                    }}
                                    autoFocus
                                    className="rounded border border-[#2563ff] bg-white px-2 py-0.5 text-[22px] font-semibold text-[#111] outline-none focus:ring-1 focus:ring-[#2563ff]"
                                />
                            ) : (
                                <h1
                                    onClick={() => project.canUpdate && !isArchived && setIsEditingName(true)}
                                    className={`truncate text-[22px] font-semibold text-[#111] ${
                                        project.canUpdate && !isArchived ? '-ml-1 cursor-pointer rounded px-1 transition hover:bg-gray-50' : ''
                                    }`}
                                >
                                    {project.name}
                                </h1>
                            )}
                            {isArchived && (
                                <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-medium text-amber-800">Archived</span>
                            )}
                        </div>
                        {isEditingDescription ? (
                            <textarea
                                value={updateForm.data.description}
                                onChange={(e) => updateForm.setData('description', e.target.value)}
                                onBlur={handleDescriptionSave}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter' && !e.shiftKey) {
                                        e.preventDefault();
                                        handleDescriptionSave();
                                    }
                                    if (e.key === 'Escape') {
                                        updateForm.setData('description', project.description ?? '');
                                        setIsEditingDescription(false);
                                    }
                                }}
                                autoFocus
                                rows={2}
                                className="mt-2 w-full max-w-2xl rounded border border-[#2563ff] bg-white px-2.5 py-1.5 text-[14px] text-[#6f6964] outline-none focus:ring-1 focus:ring-[#2563ff]"
                            />
                        ) : (
                            <p
                                onClick={() => project.canUpdate && !isArchived && setIsEditingDescription(true)}
                                className={`mt-2 max-w-2xl text-[14px] text-[#6f6964] ${
                                    project.canUpdate && !isArchived ? '-ml-1 cursor-pointer rounded px-1 transition hover:bg-gray-50' : ''
                                }`}
                            >
                                {project.description || (project.canUpdate && !isArchived ? 'No description. Click to add one.' : '')}
                            </p>
                        )}
                        <div className="mt-3 flex items-center gap-3 text-[13px] text-[#8c8782]">
                            <div className="flex items-center gap-1.5">
                                {project.visibility === 'restricted' ? (
                                    <Users className="size-3.5" strokeWidth={1.75} />
                                ) : (
                                    <Globe className="size-3.5" strokeWidth={1.75} />
                                )}
                                <span className="capitalize">{project.visibility} access</span>
                            </div>
                            <span>·</span>
                            <span>
                                {project.canvasCount} canvas{project.canvasCount !== 1 ? 'es' : ''}
                            </span>
                        </div>
                    </div>

                    {/* Action cluster */}
                    <div className="flex flex-wrap items-center gap-2">
                        {project.canUpdate && (
                            <button
                                type="button"
                                title="Project settings (coming soon)"
                                className="inline-flex items-center gap-2 rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2 text-[13px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                            >
                                <Settings className="size-4" strokeWidth={1.75} />
                                Settings
                            </button>
                        )}
                        {!isArchived && project.canArchive && (
                            <button
                                type="button"
                                disabled={archiveForm.processing}
                                onClick={() => archiveForm.post(route('projects.archive', project.id), { preserveScroll: true })}
                                className="inline-flex items-center gap-2 rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2 text-[13px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed] disabled:opacity-50"
                            >
                                <Archive className="size-4" strokeWidth={1.75} />
                                Archive project
                            </button>
                        )}
                        {isArchived && project.canRestore && (
                            <button
                                type="button"
                                disabled={restoreForm.processing}
                                onClick={() => restoreForm.post(route('projects.restore', project.id), { preserveScroll: true })}
                                className="inline-flex items-center gap-2 rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2 text-[13px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed] disabled:opacity-50"
                            >
                                <RotateCcw className="size-4" strokeWidth={1.75} />
                                Restore project
                            </button>
                        )}
                        {project.canCreateCanvas && !isArchived && (
                            <button
                                type="button"
                                id="new-canvas-btn"
                                onClick={() => setIsNewCanvasOpen(true)}
                                className="inline-flex items-center gap-2 rounded-lg bg-[#2563ff] px-4 py-2 text-[13px] font-medium text-white transition-colors hover:bg-[#164ff0]"
                            >
                                <Plus className="size-4" strokeWidth={2.5} />
                                New canvas
                            </button>
                        )}
                    </div>
                </div>

                {/* Divider */}
                <div className="mt-8 border-t border-[#ece8e4]" />

                {/* Canvas filter tabs + count */}
                <div className="mt-6 flex items-center justify-between gap-4">
                    <div className="flex items-center gap-1 rounded-lg bg-[#f3f1ef] p-1">
                        {filterTabs.map((tab) => (
                            <Link
                                key={tab.value}
                                href={route('projects.show', { project: project.id, canvas_filter: tab.value })}
                                className={`rounded-md px-3 py-1.5 text-[13px] font-medium transition-colors ${
                                    localCanvasFilter === tab.value ? 'bg-white text-[#111] shadow-sm' : 'text-[#6f6964] hover:text-[#111]'
                                }`}
                                onClick={() => setLocalCanvasFilter(tab.value)}
                                preserveScroll
                            >
                                {tab.label}
                            </Link>
                        ))}
                    </div>
                    <span className="text-[13px] text-[#8c8782]">
                        {project.canvases.length} result{project.canvases.length !== 1 ? 's' : ''}
                    </span>
                </div>

                {/* Canvas grid */}
                <section className="mt-6" aria-label="Project canvases">
                    {project.canvases.length === 0 ? (
                        <EmptyCanvasState isArchived={isArchived} canCreate={project.canCreateCanvas} onNewCanvas={() => setIsNewCanvasOpen(true)} />
                    ) : (
                        <div className="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            {project.canvases.map((canvas) => (
                                <CanvasCard
                                    key={canvas.id}
                                    canvas={
                                        {
                                            ...canvas,
                                            projectName: project.name,
                                            projectColor: project.color,
                                            projectId: project.id,
                                        } as any
                                    }
                                />
                            ))}
                        </div>
                    )}
                </section>
            </div>

            {/* New Canvas Modal */}
            <NewCanvasModal open={isNewCanvasOpen} onClose={() => setIsNewCanvasOpen(false)} projectId={project.id} projectName={project.name} />
        </AppSidebarShell>
    );
}

// ── Empty state ──────────────────────────────────────────────────────────────

function EmptyCanvasState({ isArchived, canCreate, onNewCanvas }: { isArchived: boolean; canCreate: boolean; onNewCanvas: () => void }) {
    if (isArchived) {
        return (
            <div className="rounded-2xl border border-dashed border-[#dedbd8] bg-[#fbfaf9] p-12 text-center">
                <p className="text-[14px] text-[#8c8782]">This project is archived. Restore it to add new canvases.</p>
            </div>
        );
    }

    return (
        <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-[#dedbd8] bg-[#fbfaf9] py-16 text-center">
            <div className="mx-auto grid size-12 place-items-center rounded-xl border-2 border-dashed border-[#c4c0bb] text-[#8c8782]">
                <Globe className="size-6" strokeWidth={1.5} />
            </div>
            <h2 className="mt-5 text-[16px] font-medium text-[#111]">No canvases in this project</h2>
            <p className="mt-2 max-w-xs text-[14px] text-[#8c8782]">Create a canvas from any safe public URL to start collecting feedback.</p>
        </div>
    );
}

// ── New Canvas Modal ─────────────────────────────────────────────────────────

interface NewCanvasModalProps {
    open: boolean;
    onClose: () => void;
    projectId: string;
    projectName: string;
}

type NewCanvasForm = {
    [key: string]: string;
    title: string;
    source_url: string;
};

function NewCanvasModal({ open, onClose, projectId, projectName }: NewCanvasModalProps) {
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
        post(route('projects.canvases.store', projectId), {
            onSuccess: handleClose,
            preserveScroll: true,
        });
    };

    if (!open) return null;

    return (
        <Dialog open={open} onOpenChange={(v) => !v && handleClose()}>
            <DialogContent className="overflow-hidden rounded-2xl border border-[#ece8e4] p-0 sm:max-w-[480px]">
                <DialogHeader className="flex flex-row items-center justify-between border-b border-[#ece8e4] px-6 py-5">
                    <DialogTitle className="text-[16px] font-semibold text-[#111]">New canvas in {projectName}</DialogTitle>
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

                    <p className="rounded-lg border border-[#ece8e4] bg-[#fbfaf9] px-3 py-2.5 text-[12px] text-[#8c8782]">
                        CanvasCue validates the URL for safety before saving. Private IPs, loopback addresses, and credential-embedded URLs are
                        rejected.
                    </p>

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
