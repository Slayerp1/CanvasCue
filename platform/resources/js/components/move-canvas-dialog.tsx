import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { type MockCanvas } from '@/data/mock-canvases';
import { router, usePage } from '@inertiajs/react';
import { Folder, FolderMinus, FolderOpen, LoaderCircle, Plus } from 'lucide-react';
import { useState } from 'react';

export function MoveCanvasDialog({
    canvas,
    canvasIds,
    open,
    onClose,
    onBulkDone,
}: {
    canvas: MockCanvas | null;
    /** Bulk mode: move several canvases at once through the workspace bulk endpoint. */
    canvasIds?: string[];
    open: boolean;
    onClose: () => void;
    onBulkDone?: (message: string) => void;
}) {
    const { projects = [], currentWorkspace } = usePage<{
        projects: Array<{ id: string; name: string; archivedAt?: string | null; canvasCount?: number }>;
        currentWorkspace: { id: string } | null;
    }>().props;

    const activeProjects = projects.filter((p) => !p.archivedAt);

    const [isCreatingProject, setIsCreatingProject] = useState(false);
    const [newProjectName, setNewProjectName] = useState('');
    const [selectedProjectId, setSelectedProjectId] = useState<string | null>(canvas?.projectId || null);
    const [isMoving, setIsMoving] = useState(false);
    const [isCreating, setIsCreating] = useState(false);
    const [bulkChoice, setBulkChoice] = useState(false);
    const [bulkError, setBulkError] = useState('');

    const isBulk = (canvasIds?.length ?? 0) > 0;
    if (!canvas && !isBulk) return null;

    const currentProject = canvas ? activeProjects.find((p) => p.id === canvas.projectId) : undefined;
    const choose = (projectId: string | null) => {
        setSelectedProjectId(projectId);
        setBulkChoice(true);
    };

    const handleCreateProject = async () => {
        if (!newProjectName.trim() || !currentWorkspace) {
            setIsCreatingProject(false);
            return;
        }

        setIsCreating(true);
        try {
            const { default: axios } = await import('axios');
            const response = await axios.post(route('workspaces.projects.store', currentWorkspace.id), {
                name: newProjectName.trim(),
            });

            if (response.data && response.data.project) {
                setSelectedProjectId(response.data.project.id);
            }
            router.reload({ only: ['projects'] });
        } catch (error) {
            console.error('Failed to create project', error);
        } finally {
            setIsCreating(false);
            setIsCreatingProject(false);
            setNewProjectName('');
        }
    };

    const handleBulkMove = async () => {
        if (!currentWorkspace || !canvasIds) return;
        setIsMoving(true);
        setBulkError('');
        try {
            const response = await fetch(route('workspaces.canvases.bulk', currentWorkspace.id), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
                },
                body: JSON.stringify({ action: 'move', canvas_ids: canvasIds, project_id: selectedProjectId }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || 'The canvases could not be moved.');
            setBulkChoice(false);
            onBulkDone?.(data.message ?? 'Canvases moved.');
            onClose();
        } catch (error) {
            setBulkError(error instanceof Error ? error.message : 'The canvases could not be moved.');
        } finally {
            setIsMoving(false);
        }
    };

    const handleMove = () => {
        if (isBulk) {
            void handleBulkMove();
            return;
        }
        if (!canvas) return;
        const currentProjectId = canvas.projectId || null;
        if (selectedProjectId === currentProjectId) return;
        setIsMoving(true);

        router.patch(
            route('canvases.move', canvas.id),
            { project_id: selectedProjectId },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setIsMoving(false);
                    onClose();
                },
                onError: (errors) => {
                    console.error('Move error:', errors);
                    setIsMoving(false);
                },
                onFinish: () => {
                    setIsMoving(false);
                },
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-w-[420px] overflow-hidden rounded-2xl border-none p-0 shadow-lg sm:rounded-2xl">
                <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center rounded-tl-xl rounded-tr-xl border-b border-gray-200 bg-gray-100">
                    <DialogTitle className="mt-4 mb-3 ml-6 text-base font-medium text-gray-800">
                        {isBulk
                            ? `Move ${canvasIds!.length} ${canvasIds!.length === 1 ? 'canvas' : 'canvases'} to project`
                            : 'Move Canvas to Project'}
                    </DialogTitle>
                    <DialogDescription className="sr-only">
                        Choose a project to move {isBulk ? 'these canvases' : 'this canvas'} to.
                    </DialogDescription>
                </div>
                <div className="tw-1ixscod p-5">
                    <div className="max-h-[315px] overflow-y-auto">
                        <div className="mb-0.5 flex items-center justify-between">
                            <h3 className="mb-0.5 ml-4 text-left text-xs font-semibold text-gray-700 uppercase">Projects</h3>
                            <button
                                onClick={() => setIsCreatingProject(true)}
                                className="group flex items-center justify-center rounded p-1 hover:bg-gray-100"
                            >
                                <Plus className="size-4 text-gray-500 group-hover:text-gray-700" strokeWidth={2} />
                                <span className="sr-only">New project</span>
                            </button>
                        </div>

                        <div className="mt-1">
                            <div>
                                {activeProjects.map((project) => (
                                    <div key={project.id} className="relative mt-1">
                                        <button
                                            type="button"
                                            onClick={() => choose(project.id)}
                                            className={`w-full rounded px-4 py-2.5 text-left text-[14px] font-medium transition-colors duration-200 ${
                                                selectedProjectId === project.id && (!isBulk || bulkChoice)
                                                    ? 'bg-[#ebf0ff] text-teal-700'
                                                    : 'text-[#4b4642] hover:bg-gray-100'
                                            }`}
                                        >
                                            <span className="mr-3 ml-5 flex max-w-[92%] items-center">
                                                {selectedProjectId === project.id && (!isBulk || bulkChoice) ? (
                                                    <FolderOpen className="mt-0.5 mr-3 size-[18px] text-teal-700" />
                                                ) : (
                                                    <Folder className="mr-3 size-[18px] text-[#86837f]" />
                                                )}
                                                <span className="mr-0.5 inline-block truncate">{project.name}</span>
                                                <span
                                                    className={`whitespace-nowrap ${selectedProjectId === project.id && (!isBulk || bulkChoice) ? 'text-teal-700/80' : 'text-[#86837f]'}`}
                                                >
                                                    ({project.canvasCount ?? 0})
                                                </span>
                                            </span>
                                        </button>
                                    </div>
                                ))}

                                {isCreatingProject && (
                                    <div className="relative mt-1">
                                        <div className="flex w-full items-center gap-3 rounded bg-gray-100 px-4 py-2">
                                            <Folder className="size-4 text-gray-500" />
                                            <input
                                                type="text"
                                                autoFocus
                                                placeholder="Project name..."
                                                value={newProjectName}
                                                onChange={(e) => setNewProjectName(e.target.value)}
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter') {
                                                        e.preventDefault();
                                                        handleCreateProject();
                                                    } else if (e.key === 'Escape') {
                                                        setIsCreatingProject(false);
                                                        setNewProjectName('');
                                                    }
                                                }}
                                                onBlur={() => {
                                                    if (!isCreating) {
                                                        handleCreateProject();
                                                    }
                                                }}
                                                className="flex-1 bg-transparent text-[14px] text-gray-800 placeholder:text-gray-400 focus:outline-none"
                                                disabled={isCreating}
                                            />
                                            {isCreating && <LoaderCircle className="size-4 animate-spin text-teal-700" />}
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>

                    {isBulk && (
                        <div className="mt-4 border-t border-gray-200 pt-2 text-left">
                            <button
                                type="button"
                                onClick={() => choose(null)}
                                className={`flex w-full items-center rounded px-6 py-2 text-left text-sm font-semibold transition-colors ${
                                    bulkChoice && selectedProjectId === null
                                        ? 'bg-[#e7e6e5] text-gray-800'
                                        : 'text-gray-700 hover:bg-gray-100 active:bg-gray-200'
                                }`}
                            >
                                <FolderMinus className="mr-2 size-4 text-gray-500" />
                                <span>Remove from their projects</span>
                            </button>
                        </div>
                    )}

                    {bulkError && (
                        <p role="alert" className="mt-3 text-[13px] text-red-600">
                            {bulkError}
                        </p>
                    )}

                    {currentProject && (
                        <div className="mt-4 border-t border-gray-200 pt-2 text-left">
                            <button
                                type="button"
                                onClick={() => choose(null)}
                                className={`flex w-full items-center rounded px-6 py-2 text-left text-sm font-semibold transition-colors ${
                                    selectedProjectId === null ? 'bg-[#e7e6e5] text-gray-800' : 'text-gray-700 hover:bg-gray-100 active:bg-gray-200'
                                }`}
                            >
                                <FolderMinus className="mr-2 size-4 text-gray-500" />
                                <span>
                                    Remove from <strong className="font-semibold">{currentProject.name}</strong>
                                </span>
                            </button>
                        </div>
                    )}

                    <div className="mt-5 text-right">
                        <button
                            type="button"
                            onClick={handleMove}
                            disabled={(isBulk ? !bulkChoice : selectedProjectId === (canvas?.projectId || null)) || isMoving}
                            className="mt-1 mr-1.5 inline-flex h-9 items-center justify-center rounded-lg bg-[#0F766E] px-4 py-2 text-[14px] font-medium text-white shadow-sm transition hover:bg-[#164ff0] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {isMoving ? 'Moving...' : 'Move'}
                        </button>
                        <button
                            type="button"
                            onClick={onClose}
                            className="mt-1 rounded-lg px-4 py-2 text-[14px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                        >
                            Cancel
                        </button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
