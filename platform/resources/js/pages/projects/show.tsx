import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { CanvasCard } from '@/components/canvas-card';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { EmptyState } from '@/components/empty-state';
import { MoveCanvasDialog } from '@/components/move-canvas-dialog';
import { NewCanvasDialog } from '@/components/new-canvas-dialog';
import { ProjectSettingsDialog } from '@/components/project-settings-dialog';
import { SkeletonCardGrid } from '@/components/skeleton-card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { type MockCanvas } from '@/data/mock-canvases';
import { canvasDomain } from '@/lib/canvas-type';
import { type ProjectDetail } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Archive,
    ChevronRight,
    FolderLock,
    FolderPlus,
    Globe,
    ImageIcon,
    Mail,
    MoreHorizontal,
    Plus,
    RotateCcw,
    Settings,
    Trash2,
    TriangleAlert,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';

interface ProjectShowProps {
    project: ProjectDetail;
    canvasFilter: 'active' | 'archived' | 'all';
}

// ---------------------------------------------------------------------------
// ---------------------------------------------------------------------------

export default function ProjectShow({ project, canvasFilter }: ProjectShowProps) {
    const [isNewCanvasOpen, setIsNewCanvasOpen] = useState(false);
    const [newCanvasKind, setNewCanvasKind] = useState<'website' | 'file'>('website');
    const openNewCanvas = (kind: 'website' | 'file') => {
        setNewCanvasKind(kind);
        setIsNewCanvasOpen(true);
    };
    const [selectedCanvasForMove, setSelectedCanvasForMove] = useState<MockCanvas | null>(null);
    const [localCanvasFilter, setLocalCanvasFilter] = useState(canvasFilter);
    const [isLoadingCanvases, setIsLoadingCanvases] = useState(false);

    useEffect(() => {
        setIsLoadingCanvases(false);
    }, [project.canvases]);
    const [canvasToDelete, setCanvasToDelete] = useState<MockCanvas | null>(null);
    const [isShareModalOpen, setIsShareModalOpen] = useState(false);
    const [selectedEmails, setSelectedEmails] = useState<string[]>([]);
    const [shareEmailInput, setShareEmailInput] = useState('');
    const [showShareMessage, setShowShareMessage] = useState(false);
    const [shareMessage, setShareMessage] = useState('');
    const [shareAccess, setShareAccess] = useState(
        project.visibility === 'public' ? 'Anyone with a link' : project.visibility === 'restricted' ? 'Only me' : 'Only my team',
    );
    const [showOnlyMeAlert, setShowOnlyMeAlert] = useState(false);

    const handleShareAccessChange = (val: string) => {
        if (val === 'Only me') {
            setShowOnlyMeAlert(true);
            return;
        }

        setShowOnlyMeAlert(false);
        setShareAccess(val);
        let visibilityValue = 'workspace';
        if (val === 'Only me') visibilityValue = 'restricted';
        if (val === 'Anyone with a link') visibilityValue = 'public';

        const textMap: Record<string, string> = {
            'Only my team': 'your team',
            'Only me': 'only you',
            'Anyone with a link': 'anyone with the secure link',
        };
        const flashMessage = `Successfully updated project to be viewable by ${textMap[val] || 'your team'}.`;

        router.patch(
            `/projects/${project.id}`,
            { name: project.name, visibility: visibilityValue, redirect_back: true, flash_message: flashMessage },
            {
                preserveScroll: true,
                preserveState: true,
            },
        );
    };

    const handleEmailKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'Enter' && shareEmailInput.trim()) {
            e.preventDefault();
            addEmail(shareEmailInput.trim());
        } else if (e.key === 'Backspace' && !shareEmailInput && selectedEmails.length > 0) {
            setSelectedEmails(selectedEmails.slice(0, -1));
        }
    };

    const addEmail = (email: string) => {
        if (!selectedEmails.includes(email)) {
            setSelectedEmails([...selectedEmails, email]);
        }
        setShareEmailInput('');
    };

    const removeEmail = (emailToRemove: string) => {
        setSelectedEmails(selectedEmails.filter((e) => e !== emailToRemove));
    };

    const [copyToast, setCopyToast] = useState<string | null>(null);

    const handleCopyLink = () => {
        let urlStr = route('projects.show', project.id) as string;

        // Share link goes directly to the review UI of the newest canvas
        if (project.canvases && project.canvases.length > 0) {
            urlStr = route('canvases.review', project.canvases[0].id) as string;
        }

        const finalUrl = urlStr.startsWith('http') ? urlStr : window.location.origin + urlStr;

        navigator.clipboard.writeText(finalUrl).then(() => {
            setCopyToast('Link copied to clipboard.');
            setTimeout(() => setCopyToast(null), 3000);
        });
    };

    const [inviteToast, setInviteToast] = useState<string | null>(null);

    const handleSendInvites = () => {
        if (selectedEmails.length === 0) return;
        setInviteToast(`Invites sent to ${selectedEmails.join(', ')}.`);
        setSelectedEmails([]);
        setShareMessage('');
        setShowShareMessage(false);
        setIsShareModalOpen(false);
        setTimeout(() => setInviteToast(null), 4000);
    };

    const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);
    const [isArchiveDialogOpen, setIsArchiveDialogOpen] = useState(false);
    const deleteForm = useForm({});

    const [isEditingName, setIsEditingName] = useState(false);
    const [isEditingDescription, setIsEditingDescription] = useState(false);

    const getQueryParam = (key: string) => {
        if (typeof window === 'undefined') return null;
        return new URLSearchParams(window.location.search).get(key);
    };

    const [isProjectSettingsOpen, setIsProjectSettingsOpen] = useState(() => getQueryParam('settings') === 'open');
    const [settingsTab, setSettingsTab] = useState<'edit' | 'deadlines'>(() => {
        const t = getQueryParam('tab');
        return t === 'deadlines' || t === 'edit' ? t : 'edit';
    });
    const [selectedCanvasIdForDeadline, setSelectedCanvasIdForDeadline] = useState<string | null>(() => getQueryParam('canvas_id'));
    const updateUrlParams = (open: boolean, canvasId: string | null, tab: string) => {
        if (typeof window === 'undefined') return;
        const url = new URL(window.location.href);
        if (open) {
            url.searchParams.set('settings', 'open');
            url.searchParams.set('tab', tab);
        } else {
            url.searchParams.delete('settings');
            url.searchParams.delete('tab');
            url.searchParams.delete('canvas_id');
        }
        if (open && canvasId) {
            url.searchParams.set('canvas_id', canvasId);
        } else {
            url.searchParams.delete('canvas_id');
        }
        window.history.replaceState({}, '', url.toString());
    };

    const handleSetSettingsOpen = (open: boolean) => {
        setIsProjectSettingsOpen(open);
        updateUrlParams(open, selectedCanvasIdForDeadline, settingsTab);
    };

    const handleSetSettingsTab = (tab: 'edit' | 'deadlines') => {
        setSettingsTab(tab);
        updateUrlParams(isProjectSettingsOpen, selectedCanvasIdForDeadline, tab);
    };

    const handleSetSelectedCanvasId = (canvasId: string | null) => {
        setSelectedCanvasIdForDeadline(canvasId);
        updateUrlParams(isProjectSettingsOpen, canvasId, settingsTab);
    };

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const handlePopState = () => {
            const open = getQueryParam('settings') === 'open';
            const tab = getQueryParam('tab') === 'deadlines' ? 'deadlines' : 'edit';
            const canvasId = getQueryParam('canvas_id');
            setIsProjectSettingsOpen(open);
            setSettingsTab(tab);
            setSelectedCanvasIdForDeadline(canvasId);
        };
        window.addEventListener('popstate', handlePopState);
        return () => window.removeEventListener('popstate', handlePopState);
    }, []);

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
        // Sync the form when the saved project changes; updateForm is a new object every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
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
                {isArchived && (
                    <div className="mb-6 flex items-center justify-center rounded-lg bg-[#ebf2fc] px-4 py-3 text-[14px] text-[#4b4642]">
                        This project has been archived.
                    </div>
                )}

                {/* Breadcrumb */}
                <nav className="flex items-center gap-2 text-[13px] text-[#6b6661]" aria-label="Breadcrumb">
                    {isArchived ? (
                        <>
                            <div className="flex items-center gap-1">
                                <Archive className="size-3.5" />
                                <span>Archive</span>
                            </div>
                            <span>›</span>
                            <span className="max-w-xs truncate font-medium text-[#111]">{project.name}</span>
                        </>
                    ) : (
                        <>
                            <Link href={route('dashboard')} className="transition-colors hover:text-[#111]">
                                Home
                            </Link>
                            {(project.ancestors ?? []).map((ancestor) => (
                                <span key={ancestor.id} className="contents">
                                    <span>›</span>
                                    <Link
                                        href={route('projects.show', ancestor.id)}
                                        className="max-w-[10rem] truncate transition-colors hover:text-[#111]"
                                    >
                                        {ancestor.name}
                                    </Link>
                                </span>
                            ))}
                            <span>›</span>
                            <span className="max-w-xs truncate font-medium text-[#111]">{project.name}</span>
                        </>
                    )}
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
                                    className="rounded border border-[#0F766E] bg-white px-2 py-0.5 text-[22px] font-semibold text-[#111] outline-none focus:ring-1 focus:ring-[#0F766E]"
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
                            <input
                                type="text"
                                value={updateForm.data.description}
                                onChange={(e) => updateForm.setData('description', e.target.value)}
                                onBlur={handleDescriptionSave}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') handleDescriptionSave();
                                    if (e.key === 'Escape') {
                                        updateForm.setData('description', project.description ?? '');
                                        setIsEditingDescription(false);
                                    }
                                }}
                                autoFocus
                                className="mt-2 w-full max-w-2xl rounded border border-[#0F766E] bg-white px-2.5 py-1 text-[14px] text-[#6f6964] outline-none focus:ring-1 focus:ring-[#0F766E]"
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
                        <div className="mt-3 flex items-center gap-1.5 text-[14px] text-[#6f6964]">
                            <FolderLock className="size-4 text-[#6b6661]" strokeWidth={1.5} />
                            <span>
                                Viewable to{' '}
                                {shareAccess === 'Only my team' ? 'your team' : shareAccess === 'Only me' ? 'only you' : 'anyone with a secure link'}.
                            </span>
                        </div>
                    </div>

                    {/* Action cluster */}
                    <div className="flex flex-wrap items-center gap-2">
                        {project.canUpdate && !isArchived && (
                            <button
                                type="button"
                                onClick={() => {
                                    handleSetSettingsTab('edit');
                                    handleSetSelectedCanvasId(null);
                                    handleSetSettingsOpen(true);
                                }}
                                className="inline-flex items-center gap-2 rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2 text-[13px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                            >
                                <Settings className="size-4" strokeWidth={1.75} />
                                Settings
                            </button>
                        )}
                        {!isArchived && (
                            <button
                                type="button"
                                onClick={() => setIsShareModalOpen(true)}
                                className="inline-flex items-center gap-2 rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2 text-[13px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                            >
                                <Users className="size-4" strokeWidth={1.75} />
                                Share
                            </button>
                        )}
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button
                                    type="button"
                                    className="inline-flex h-[38px] w-[38px] items-center justify-center rounded-lg border border-[#dedbd8] bg-white text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                                >
                                    <MoreHorizontal className="size-4" strokeWidth={1.75} />
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-[180px]">
                                {project.canCreateSubproject && (
                                    <DropdownMenuItem
                                        onSelect={() => {
                                            router.post(route('workspaces.projects.store', project.workspaceId), {
                                                name: 'New sub-project',
                                                description: '',
                                                parent_project_id: project.id,
                                            });
                                        }}
                                        className="cursor-pointer gap-2 text-[13px]"
                                    >
                                        <FolderPlus className="size-4" />
                                        New sub-project
                                    </DropdownMenuItem>
                                )}
                                {!isArchived && project.canArchive && (
                                    <DropdownMenuItem
                                        onSelect={(e) => {
                                            e.preventDefault();
                                            setIsArchiveDialogOpen(true);
                                        }}
                                        className="cursor-pointer gap-2 text-[13px]"
                                    >
                                        <Archive className="size-4" />
                                        Archive project
                                    </DropdownMenuItem>
                                )}
                                {isArchived && project.canRestore && (
                                    <DropdownMenuItem
                                        onSelect={(e) => {
                                            e.preventDefault();
                                            restoreForm.post(route('projects.restore', project.id), { preserveScroll: true });
                                        }}
                                        className="cursor-pointer gap-2 text-[13px]"
                                    >
                                        <RotateCcw className="size-4" />
                                        Restore project
                                    </DropdownMenuItem>
                                )}
                                {project.canDelete && (
                                    <DropdownMenuItem
                                        onSelect={(e) => {
                                            e.preventDefault();
                                            setIsDeleteDialogOpen(true);
                                        }}
                                        className="cursor-pointer gap-2 text-[13px] text-red-600 focus:bg-red-50 focus:text-red-600"
                                    >
                                        <Trash2 className="size-4" />
                                        Delete project
                                    </DropdownMenuItem>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                        {project.canCreateCanvas && !isArchived && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button type="button" id="new-canvas-btn" className="btn-primary gap-2">
                                        <Plus className="size-4" strokeWidth={2.5} />
                                        New canvas
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-[180px] p-2" sideOffset={8}>
                                    <DropdownMenuItem
                                        onClick={() => openNewCanvas('website')}
                                        className="cursor-pointer gap-3 py-2 text-[14px] text-[#262626] focus:bg-[#f5f4f2] focus:text-[#111]"
                                    >
                                        <Globe className="size-4 text-[#6b6661]" />
                                        Website
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onClick={() => openNewCanvas('file')}
                                        className="cursor-pointer gap-3 py-2 text-[14px] text-[#262626] focus:bg-[#f5f4f2] focus:text-[#111]"
                                    >
                                        <ImageIcon className="size-4 text-[#6b6661]" />
                                        PDF / Images
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onClick={() => openNewCanvas('file')}
                                        className="cursor-pointer gap-3 py-2 text-[14px] text-[#262626] focus:bg-[#f5f4f2] focus:text-[#111]"
                                    >
                                        <Mail className="size-4 text-[#6b6661]" />
                                        Email (.eml)
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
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
                                onClick={() => {
                                    setLocalCanvasFilter(tab.value);
                                    if (localCanvasFilter !== tab.value) setIsLoadingCanvases(true);
                                }}
                                preserveScroll
                            >
                                {tab.label}
                            </Link>
                        ))}
                    </div>
                    <span className="text-[13px] text-[#6b6661]">
                        {project.canvases.length} result{project.canvases.length !== 1 ? 's' : ''}
                    </span>
                </div>

                {/* Sub-projects */}
                {(project.children ?? []).length > 0 && (
                    <section className="mt-6" aria-labelledby="subprojects-heading">
                        <h2 id="subprojects-heading" className="mb-2 text-[12px] font-semibold tracking-wide text-[#6b6661] uppercase">
                            Sub-projects ({project.children!.length})
                        </h2>
                        <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {project.children!.map((child) => (
                                <li key={child.id}>
                                    <Link
                                        href={route('projects.show', child.id)}
                                        className="flex items-center gap-2 rounded-lg border border-[#ece8e4] bg-white px-3.5 py-3 text-sm text-[#262626] transition-colors hover:bg-[#f7f6f4] focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:outline-none"
                                    >
                                        <FolderPlus className="size-4 text-[#6f6964]" aria-hidden="true" />
                                        <span className="truncate font-medium">{child.name}</span>
                                        <span className="text-[#6b6661]">({child.canvasCount})</span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {/* Canvas grid */}
                <section className="mt-6" aria-label="Project canvases">
                    {isLoadingCanvases ? (
                        <div className="mt-6">
                            <SkeletonCardGrid count={Math.max(1, project.canvases.length)} />
                        </div>
                    ) : project.canvases.length === 0 ? (
                        isArchived ? (
                            <EmptyState
                                icon={FolderLock}
                                title="Project is archived"
                                description="Restore this project to add new canvases and continue collecting feedback."
                            />
                        ) : (
                            <EmptyState
                                icon={Globe}
                                title="No canvases yet"
                                description="Create a canvas from any safe public URL to start collecting feedback."
                                action={
                                    project.canCreateCanvas ? { label: 'New canvas', onClick: () => openNewCanvas('website'), icon: Plus } : undefined
                                }
                            />
                        )
                    ) : (
                        <div className="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                            {project.canvases.map((canvas) => (
                                <CanvasCard
                                    key={canvas.id}
                                    canvas={{
                                        ...canvas,
                                        projectId: project.id,
                                        projectName: project.name,
                                        projectColor: project.color,
                                        source_url: canvas.normalizedUrl,
                                        thumbnailUrl: canvas.thumbnailUrl ?? undefined,
                                        domain: canvasDomain(canvas),
                                        commentsCount: canvas.commentsCount ?? 0,
                                        createdAt: canvas.createdAt ?? '',
                                    }}
                                    onOpen={() => router.visit(route('canvases.review', canvas.id))}
                                    onMove={(c) => setSelectedCanvasForMove(c)}
                                    onArchive={(c) => router.post(route('canvases.archive', c.id))}
                                    onUnarchive={(c) => router.post(route('canvases.restore', c.id))}
                                    onDelete={(c) => setCanvasToDelete(c)}
                                />
                            ))}
                        </div>
                    )}
                </section>
            </div>

            {/* New Canvas Modal */}
            <NewCanvasDialog
                open={isNewCanvasOpen}
                initialKind={newCanvasKind}
                onClose={() => setIsNewCanvasOpen(false)}
                projects={[]}
                project={{ id: project.id, name: project.name }}
            />

            <MoveCanvasDialog open={!!selectedCanvasForMove} onClose={() => setSelectedCanvasForMove(null)} canvas={selectedCanvasForMove} />

            {/* Canvas Delete Confirmation */}
            <ConfirmationDialog
                open={!!canvasToDelete}
                onOpenChange={(v) => !v && setCanvasToDelete(null)}
                title="Delete canvas?"
                description="This will permanently delete the canvas and all its comments. This action cannot be undone."
                confirmLabel="Delete canvas"
                variant="danger"
                onConfirm={() => {
                    if (canvasToDelete) router.delete(route('canvases.destroy', canvasToDelete.id));
                    setCanvasToDelete(null);
                }}
            />

            {/* Share Project Modal */}
            <Dialog open={isShareModalOpen} onOpenChange={setIsShareModalOpen}>
                <DialogContent className="overflow-hidden rounded-2xl border border-[#ece8e4] p-0 sm:max-w-[480px]">
                    <DialogHeader className="border-b border-[#ece8e4] bg-white px-6 py-4">
                        <DialogTitle className="text-[16px] font-semibold text-[#111]">Share Project</DialogTitle>
                    </DialogHeader>
                    <div className="px-6 py-5">
                        {showOnlyMeAlert && (
                            <div className="mb-5 flex items-start gap-2.5 rounded-md bg-[#fff9eb] px-4 py-3 text-[13px] text-[#d97706]">
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-[#f59e0b]" strokeWidth={2.5} />
                                <span className="leading-relaxed">
                                    This project contains canvases with more permissive visibility settings. Please update all canvases to "Only me"
                                    before making the project private.
                                </span>
                            </div>
                        )}
                        <div className="space-y-4">
                            <div>
                                <label className="mb-1.5 block text-[13px] font-medium text-[#111]">Enter email addresses</label>
                                <div className="relative flex gap-2">
                                    <div className="flex min-h-[38px] flex-1 flex-wrap items-center gap-1.5 rounded-lg border border-[#dedbd8] bg-white px-2 py-1 focus-within:border-[#0F766E] focus-within:ring-1 focus-within:ring-[#0F766E]">
                                        {selectedEmails.map((email, idx) => (
                                            <span
                                                key={idx}
                                                className="flex items-center gap-1 rounded bg-[#f0efed] px-2 py-0.5 text-[13px] text-[#111]"
                                            >
                                                {email}
                                                <button type="button" onClick={() => removeEmail(email)} className="text-[#6b6661] hover:text-[#111]">
                                                    <X className="size-3" />
                                                </button>
                                            </span>
                                        ))}
                                        <input
                                            type="text"
                                            placeholder={selectedEmails.length === 0 ? 'name@company.com' : ''}
                                            value={shareEmailInput}
                                            onChange={(e) => setShareEmailInput(e.target.value)}
                                            onKeyDown={handleEmailKeyDown}
                                            className="min-w-[120px] flex-1 border-none bg-transparent px-1.5 py-1 text-[14px] text-[#111] placeholder:text-[#6b6661] focus:ring-0 focus:outline-none"
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        onClick={handleCopyLink}
                                        className="inline-flex h-[38px] items-center gap-2 rounded-lg border border-[#dedbd8] bg-white px-3.5 text-[13px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                                    >
                                        <svg
                                            className="size-4"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="2"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                        >
                                            <rect width="14" height="14" x="8" y="8" rx="2" ry="2" />
                                            <path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2" />
                                        </svg>
                                        Copy link
                                    </button>

                                    {shareEmailInput.trim().length > 0 && (
                                        <div className="absolute top-[100%] left-0 z-10 mt-1 w-[calc(100%-110px)] overflow-hidden rounded-md border border-[#dedbd8] bg-white shadow-lg">
                                            <button
                                                type="button"
                                                onClick={() => addEmail(shareEmailInput.trim())}
                                                className="w-full bg-[#ECFDF8] px-4 py-2.5 text-left text-[13px] text-[#111] transition-colors hover:bg-[#e4ebfc]"
                                            >
                                                Add email "{shareEmailInput}"
                                            </button>
                                        </div>
                                    )}
                                </div>
                            </div>

                            {!showShareMessage ? (
                                <div>
                                    <button
                                        type="button"
                                        onClick={() => setShowShareMessage(true)}
                                        className="text-[13px] font-medium text-[#0F766E] hover:underline"
                                    >
                                        Include a personal message
                                    </button>
                                </div>
                            ) : (
                                <div>
                                    <textarea
                                        placeholder="Add a personal message (optional)"
                                        value={shareMessage}
                                        onChange={(e) => setShareMessage(e.target.value)}
                                        rows={3}
                                        className="w-full rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2.5 text-[14px] text-[#111] placeholder:text-[#6b6661] focus:border-[#0F766E] focus:ring-1 focus:ring-[#0F766E] focus:outline-none"
                                    />
                                </div>
                            )}

                            <div>
                                <button
                                    type="button"
                                    onClick={handleSendInvites}
                                    disabled={selectedEmails.length === 0}
                                    className="rounded-lg bg-[#0F766E] px-4 py-2 text-[13px] font-medium text-white transition-colors hover:bg-[#0F766E]/90 disabled:opacity-50"
                                >
                                    Send invites
                                </button>
                            </div>
                        </div>

                        <div className="mt-8 border-t border-[#ece8e4] pt-5">
                            <div className="flex items-start justify-between gap-4">
                                <div>
                                    <h4 className="text-[13px] font-medium text-[#111]">Control access</h4>
                                    <p className="mt-0.5 text-[13px] text-[#6f6964]">Set who can access this project and its contents.</p>
                                </div>
                                <div className="w-[180px]">
                                    <Select value={shareAccess} onValueChange={handleShareAccessChange}>
                                        <SelectTrigger className="h-9 w-full bg-white text-[13px]">
                                            <SelectValue placeholder="Select access" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="Only me">Only me</SelectItem>
                                            <SelectItem value="Only my team">Only my team</SelectItem>
                                            <SelectItem value="Anyone with a link">Anyone with a link</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>

                            {shareAccess === 'Anyone with a link' && (
                                <div className="mt-5">
                                    <h4 className="text-[13px] font-medium text-[#111]">Want to make this more secure?</h4>
                                    <button type="button" className="mt-0.5 text-[13px] text-[#0F766E] hover:underline">
                                        Set up secure password <ChevronRight className="inline-block size-3.5" />
                                    </button>
                                </div>
                            )}
                        </div>
                    </div>
                </DialogContent>
            </Dialog>

            {/* Project Settings Dialog */}
            <ProjectSettingsDialog project={project} open={isProjectSettingsOpen} onClose={() => handleSetSettingsOpen(false)} />

            {/* Delete Project Confirmation Dialog */}
            <Dialog open={isDeleteDialogOpen} onOpenChange={setIsDeleteDialogOpen}>
                <DialogContent className="overflow-hidden rounded-2xl border border-[#ece8e4] p-0 sm:max-w-[400px]">
                    <div className="p-6">
                        <DialogTitle className="text-[16px] font-semibold text-[#111]">Delete project</DialogTitle>
                        <p className="mt-2 text-[14px] text-[#4b4642]">
                            Are you sure you want to delete this project? All canvases and comments will be permanently removed. This action cannot be
                            undone.
                        </p>
                    </div>
                    <div className="flex items-center justify-end gap-3 border-t border-[#ece8e4] bg-[#fbfaf9] px-6 py-4">
                        <button
                            type="button"
                            onClick={() => setIsDeleteDialogOpen(false)}
                            className="rounded-lg px-4 py-2 text-[14px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={deleteForm.processing}
                            onClick={() => {
                                deleteForm.delete(route('projects.destroy', project.id), {
                                    onSuccess: () => setIsDeleteDialogOpen(false),
                                });
                            }}
                            className="rounded-lg bg-red-600 px-4 py-2 text-[14px] font-medium text-white transition-colors hover:bg-red-700 disabled:opacity-50"
                        >
                            {deleteForm.processing ? 'Deleting...' : 'Delete project'}
                        </button>
                    </div>
                </DialogContent>
            </Dialog>

            {/* Archive Project Confirmation Dialog */}
            <Dialog open={isArchiveDialogOpen} onOpenChange={setIsArchiveDialogOpen}>
                <DialogContent className="overflow-hidden rounded-2xl border border-[#ece8e4] p-0 sm:max-w-[400px]">
                    <div className="p-6">
                        <DialogTitle className="text-[16px] font-semibold text-[#111]">Archive project</DialogTitle>
                        <p className="mt-2 text-[14px] text-[#4b4642]">
                            Are you sure you want to archive this project? It will be hidden from the active projects list, but you can restore it
                            later.
                        </p>
                    </div>
                    <div className="flex items-center justify-end gap-3 border-t border-[#ece8e4] bg-[#fbfaf9] px-6 py-4">
                        <button
                            type="button"
                            onClick={() => setIsArchiveDialogOpen(false)}
                            className="rounded-lg px-4 py-2 text-[14px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={archiveForm.processing}
                            onClick={() => {
                                archiveForm.post(route('projects.archive', project.id), {
                                    preserveScroll: true,
                                    onSuccess: () => setIsArchiveDialogOpen(false),
                                });
                            }}
                            className="btn-primary disabled:opacity-50"
                        >
                            {archiveForm.processing ? 'Archiving...' : 'Archive project'}
                        </button>
                    </div>
                </DialogContent>
            </Dialog>

            {/* Local Toast for Copy Link */}
            {copyToast && (
                <div className="animate-in fade-in slide-in-from-top-5 fixed top-6 right-6 z-[100] rounded-md bg-[#111] px-4 py-3 text-[13px] font-medium text-white shadow-lg">
                    {copyToast}
                </div>
            )}
            {/* Local Toast for Invites Sent */}
            {inviteToast && (
                <div className="animate-in fade-in slide-in-from-top-5 fixed top-20 right-6 z-[100] max-w-sm rounded-md bg-[#03b875] px-4 py-3 text-[13px] leading-relaxed font-medium text-white shadow-lg">
                    {inviteToast}
                </div>
            )}
        </AppSidebarShell>
    );
}

// ── Empty state ──────────────────────────────────────────────────────────────
