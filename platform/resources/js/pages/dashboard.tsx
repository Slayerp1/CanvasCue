import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { CanvasCard } from '@/components/canvas-card';
import { MoveCanvasDialog } from '@/components/move-canvas-dialog';
import { NewCanvasDialog } from '@/components/new-canvas-dialog';
import { ProjectSettingsDialog } from '@/components/project-settings-dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArchiveRestore,
    ChevronDown,
    Folder,
    Globe,
    HelpCircle,
    Image as ImageIcon,
    Mail,
    MoreHorizontal,
    Plus,
    Settings,
    Trash2,
    Video,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

export default function Dashboard() {
    const {
        projects = [],
        unassignedCanvases = [],
        canvasFilter = 'active',
    } = usePage<{
        projects: Array<{
            id: string;
            name: string;
            color: string | null;
            archivedAt: string | null;
            canCreateCanvas: boolean;
            canvasCount?: number;
            canvases: Array<{
                id: string;
                title: string;
                normalizedUrl: string;
                thumbnailUrl?: string;
                status: string;
                archivedAt: string | null;
                createdAt: string | null;
                canArchive: boolean;
                canRestore: boolean;
            }>;
        }>;
        unassignedCanvases: Array<{
            id: string;
            title: string;
            normalizedUrl: string;
            thumbnailUrl?: string;
            status: string;
            archivedAt: string | null;
            createdAt: string | null;
            canArchive: boolean;
            canRestore: boolean;
        }>;
        canvasFilter?: string;
    }>().props;
    const displayProjects = useMemo(() => {
        return projects.filter((p) => p.archivedAt === null).sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }));
    }, [projects]);

    const allCanvases = useMemo(
        () => [
            ...displayProjects.flatMap((project) =>
                project.canvases.map((canvas) => ({
                    ...canvas,
                    projectId: project.id,
                    projectName: project.name,
                    projectColor: project.color,
                    source_url: canvas.normalizedUrl,
                    thumbnailUrl: canvas.thumbnailUrl ?? undefined,
                    domain: new URL(canvas.normalizedUrl).hostname,
                    commentsCount: 0,
                    createdAt: canvas.createdAt ?? '',
                })),
            ),
            ...unassignedCanvases.map((canvas) => ({
                ...canvas,
                projectId: undefined,
                projectName: undefined,
                projectColor: undefined,
                source_url: canvas.normalizedUrl,
                thumbnailUrl: canvas.thumbnailUrl ?? undefined,
                domain: new URL(canvas.normalizedUrl).hostname,
                commentsCount: 0,
                createdAt: canvas.createdAt ?? '',
            })),
        ],
        [displayProjects, unassignedCanvases],
    );
    const [isCanvasesExpanded, setIsCanvasesExpanded] = useState(true);
    const [isUnassignedCanvasesExpanded, setIsUnassignedCanvasesExpanded] = useState(true);
    const [isProjectsExpanded, setIsProjectsExpanded] = useState(true);
    const [isNewCanvasOpen, setIsNewCanvasOpen] = useState(false);

    const [selectedCanvasForMove, setSelectedCanvasForMove] = useState<any | null>(null);
    const [projectToEdit, setProjectToEdit] = useState<any | null>(null);

    const archivedProjects = projects
        .filter((p) => p.archivedAt !== null)
        .sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }));

    // Smart auto-refresh polling for pending thumbnails
    useEffect(() => {
        const hasPendingThumbnails = allCanvases.some((canvas) => !canvas.thumbnailUrl);
        if (!hasPendingThumbnails) return;

        const interval = setInterval(() => {
            router.reload({ only: ['projects', 'unassignedCanvases'] });
        }, 2000);

        return () => clearInterval(interval);
    }, [allCanvases]);

    return (
        <AppSidebarShell activePage={canvasFilter === 'archived' ? 'archive' : 'home'} projects={projects}>
            <Head title={canvasFilter === 'archived' ? 'Archive' : 'Home'} />

            <div className="px-6 py-5 md:py-8 lg:px-12">
                {/* Page header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <h1 className="text-grey text-base font-medium tracking-tight">{canvasFilter === 'archived' ? 'Archive' : 'Home'}</h1>
                    <div className="flex items-center gap-4">
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button
                                    type="button"
                                    id="new-canvas-btn"
                                    className="inline-flex items-center justify-center gap-2 rounded-lg bg-[#2563ff] px-4 py-2.5 text-[14px] font-medium text-white shadow-sm transition hover:bg-[#164ff0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:ring-offset-2 sm:w-auto"
                                >
                                    <Plus className="size-4" strokeWidth={2.5} />
                                    New canvas
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-[180px] p-2" sideOffset={8}>
                                <DropdownMenuItem
                                    onClick={() => setIsNewCanvasOpen(true)}
                                    className="cursor-pointer gap-3 py-2 text-[14px] text-[#262626] focus:bg-[#f5f4f2] focus:text-[#111]"
                                >
                                    <Globe className="size-4 text-[#8c8782]" />
                                    Website
                                </DropdownMenuItem>
                                <DropdownMenuItem disabled className="gap-3 py-2 text-[14px] text-[#262626] data-[disabled]:opacity-50">
                                    <ImageIcon className="size-4 text-[#8c8782]" />
                                    PDF / Images
                                </DropdownMenuItem>
                                <DropdownMenuItem disabled className="gap-3 py-2 text-[14px] text-[#262626] data-[disabled]:opacity-50">
                                    <Mail className="size-4 text-[#8c8782]" />
                                    Email
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    disabled
                                    className="flex items-center justify-between gap-3 py-2 text-[14px] text-[#262626] data-[disabled]:opacity-50"
                                >
                                    <div className="flex items-center gap-3">
                                        <Video className="size-4 text-[#8c8782]" />
                                        Videos
                                    </div>
                                    <span className="rounded-full bg-[#f93c65] px-1.5 py-0.5 text-[10px] leading-none font-bold text-white uppercase">
                                        New
                                    </span>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                {/* Archived Projects Section (Only visible in Archive view and when there are archived projects) */}
                {canvasFilter === 'archived' && archivedProjects.length > 0 && (
                    <section className="mt-12" aria-label="Archived Projects">
                        <button
                            onClick={() => setIsProjectsExpanded(!isProjectsExpanded)}
                            className="group flex items-center gap-2 rounded text-[12px] font-bold tracking-[0.08em] text-[#8c8782] uppercase transition-colors hover:text-[#111] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff]"
                            aria-expanded={isProjectsExpanded}
                        >
                            <ChevronDown
                                className="size-3.5 transition-transform group-hover:text-[#111]"
                                style={{ transform: isProjectsExpanded ? 'rotate(0deg)' : 'rotate(-90deg)' }}
                            />
                            ARCHIVED PROJECTS ({archivedProjects.length})
                        </button>

                        {isProjectsExpanded && (
                            <div className="mt-5 mb-3 grid auto-rows-auto grid-cols-[repeat(auto-fill,minmax(310px,1fr))] gap-x-5 gap-y-2">
                                {archivedProjects.map((project) => (
                                    <div key={project.id} className="group relative">
                                        <div className="absolute top-1/2 right-2 z-10 -translate-y-1/2">
                                            <span>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <div className="hidden cursor-pointer outline-none group-hover:inline-block data-[state=open]:inline-block">
                                                            <TooltipProvider delayDuration={100}>
                                                                <Tooltip>
                                                                    <TooltipTrigger asChild>
                                                                        <button
                                                                            type="button"
                                                                            className="flex h-8 w-8 items-center justify-center rounded-md text-gray-500 transition-colors hover:bg-gray-200 focus:outline-none"
                                                                        >
                                                                            <MoreHorizontal className="size-4" />
                                                                            <span className="sr-only">More options</span>
                                                                        </button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent
                                                                        side="top"
                                                                        className="border border-gray-200 bg-white px-2.5 py-1 text-xs text-gray-900 shadow-sm"
                                                                    >
                                                                        More options
                                                                    </TooltipContent>
                                                                </Tooltip>
                                                            </TooltipProvider>
                                                        </div>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-[180px] p-2">
                                                        <DropdownMenuItem
                                                            onClick={() => setProjectToEdit(project)}
                                                            className="cursor-pointer gap-3 py-2 text-[14px] text-[#262626] data-[disabled]:opacity-50"
                                                        >
                                                            <Settings className="size-4 text-gray-600" />
                                                            Project settings
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem
                                                            onClick={() => router.post(route('projects.restore', project.id))}
                                                            className="cursor-pointer gap-3 py-2 text-[14px] text-[#262626] data-[disabled]:opacity-50"
                                                        >
                                                            <ArchiveRestore className="size-4 text-gray-600" />
                                                            Unarchive project
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem
                                                            onClick={() => router.delete(route('projects.destroy', project.id))}
                                                            className="cursor-pointer gap-3 py-2 text-[14px] text-red-500 focus:bg-red-50 focus:text-red-600 data-[disabled]:opacity-50"
                                                        >
                                                            <Trash2 className="size-4 text-red-500" />
                                                            Delete project
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </span>
                                        </div>
                                        <button
                                            onClick={() => router.visit(route('projects.show', [project.id]))}
                                            className="flex w-full items-center rounded-lg border border-gray-200 px-4 py-3 transition-colors duration-150 ease-in-out hover:bg-gray-100 focus:bg-gray-100 active:bg-gray-100"
                                        >
                                            <Folder className="mr-2.5 size-4 text-gray-500" strokeWidth={2} />
                                            <span className="truncate text-[14px] font-medium text-[#111]">{project.name}</span>
                                            <span className="ml-1 flex-shrink-0 text-[14px] text-[#8c8782]">({project.canvasCount || 0})</span>
                                            <div className="ml-1.5 inline-flex h-4 min-w-[18px] shrink-0 items-center justify-center rounded-full bg-gray-100 px-1.5 text-xs font-bold text-gray-500">
                                                Archived
                                            </div>
                                        </button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                )}

                {/* Unassigned Canvas section */}
                {unassignedCanvases.length > 0 && (
                    <section className="mt-12" aria-label="Canvases">
                        <button
                            onClick={() => setIsUnassignedCanvasesExpanded(!isUnassignedCanvasesExpanded)}
                            className="group flex items-center gap-2 rounded text-[12px] font-bold tracking-[0.08em] text-[#8c8782] uppercase transition-colors hover:text-[#111] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff]"
                            aria-expanded={isUnassignedCanvasesExpanded}
                        >
                            <ChevronDown
                                className="size-3.5 transition-transform group-hover:text-[#111]"
                                style={{ transform: isUnassignedCanvasesExpanded ? 'rotate(0deg)' : 'rotate(-90deg)' }}
                            />
                            {canvasFilter === 'archived' ? 'ARCHIVED CANVASES' : 'CANVASES'} ({unassignedCanvases.length})
                        </button>

                        {isUnassignedCanvasesExpanded && (
                            <div className="mt-6 flex flex-col gap-10">
                                <div>
                                    <div
                                        className="grid gap-x-4 gap-y-6"
                                        style={{
                                            gridTemplateColumns: 'repeat(auto-fill, minmax(260px, 1fr))',
                                        }}
                                    >
                                        {unassignedCanvases.map((canvas) => {
                                            const augmentedCanvas = {
                                                ...canvas,
                                                projectId: undefined,
                                                projectName: undefined,
                                                projectColor: undefined,
                                                source_url: canvas.normalizedUrl,
                                                thumbnailUrl: canvas.thumbnailUrl ?? undefined,
                                                domain: new URL(canvas.normalizedUrl).hostname,
                                                commentsCount: 0,
                                                createdAt: canvas.createdAt ?? '',
                                            };
                                            return (
                                                <CanvasCard
                                                    key={canvas.id}
                                                    canvas={augmentedCanvas as any}
                                                    onOpen={(c) => router.visit(route('canvases.review', c.id))}
                                                    onMove={(c) => setSelectedCanvasForMove(c)}
                                                    onArchive={(c) => router.post(route('canvases.archive', c.id))}
                                                    onUnarchive={(c) => router.post(route('canvases.restore', c.id))}
                                                    onDelete={(c) => router.delete(route('canvases.destroy', c.id))}
                                                />
                                            );
                                        })}
                                    </div>
                                </div>
                            </div>
                        )}
                    </section>
                )}

                {/* Canvas section (Projects) */}
                {canvasFilter !== 'archived' && displayProjects.filter((p) => p.canvases.length > 0).length > 0 && (
                    <section className="mt-12" aria-label="Recent projects">
                        <button
                            onClick={() => setIsCanvasesExpanded(!isCanvasesExpanded)}
                            className="group flex items-center gap-2 rounded text-[12px] font-bold tracking-[0.08em] text-[#8c8782] uppercase transition-colors hover:text-[#111] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff]"
                            aria-expanded={isCanvasesExpanded}
                        >
                            <ChevronDown
                                className="size-3.5 transition-transform group-hover:text-[#111]"
                                style={{ transform: isCanvasesExpanded ? 'rotate(0deg)' : 'rotate(-90deg)' }}
                            />
                            RECENT PROJECTS
                        </button>

                        {isCanvasesExpanded && (
                            <div className="mt-6 flex flex-col gap-10">
                                {displayProjects
                                    .filter((p) => p.canvases.length > 0)
                                    .map((project) => (
                                        <div key={project.id}>
                                            <Link
                                                href={route('projects.show', project.id)}
                                                className="mb-4 flex w-fit items-center gap-2 text-sm font-medium text-black hover:underline"
                                            >
                                                <Folder className="size-4 text-[#8c8782]" strokeWidth={2} />
                                                {project.name}{' '}
                                                <span className="font-normal text-[#8c8782] no-underline hover:no-underline">
                                                    ({project.canvases.length} {project.canvases.length === 1 ? 'canvas' : 'canvases'})
                                                </span>
                                            </Link>
                                            <div
                                                className="grid gap-x-4 gap-y-6"
                                                style={{
                                                    gridTemplateColumns: 'repeat(auto-fill, minmax(260px, 1fr))',
                                                }}
                                            >
                                                {project.canvases.map((canvas) => {
                                                    // Augment canvas with project details as expected by CanvasCard
                                                    const augmentedCanvas = {
                                                        ...canvas,
                                                        projectId: project.id,
                                                        projectName: project.name,
                                                        projectColor: project.color,
                                                        source_url: canvas.normalizedUrl,
                                                        thumbnailUrl: canvas.thumbnailUrl ?? undefined,
                                                        domain: new URL(canvas.normalizedUrl).hostname,
                                                        commentsCount: 0,
                                                        createdAt: canvas.createdAt ?? '',
                                                    };
                                                    return (
                                                        <CanvasCard
                                                            key={canvas.id}
                                                            canvas={augmentedCanvas as any}
                                                            onOpen={(c) => router.visit(route('canvases.review', c.id))}
                                                            onMove={(c) => setSelectedCanvasForMove(c)}
                                                            onArchive={(c) => router.post(route('canvases.archive', c.id))}
                                                            onUnarchive={(c) => router.post(route('canvases.restore', c.id))}
                                                            onDelete={(c) => router.delete(route('canvases.destroy', c.id))}
                                                        />
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    ))}
                            </div>
                        )}
                    </section>
                )}

                {/* Empty State if absolutely no canvases */}
                {allCanvases.length === 0 && (
                    <section className="mt-12" aria-label="Canvases">
                        <button className="group flex items-center gap-2 rounded text-[12px] font-bold tracking-[0.08em] text-[#8c8782] uppercase transition-colors hover:text-[#111] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff]">
                            <ChevronDown className="size-3.5 transition-transform group-hover:text-[#111]" style={{ transform: 'rotate(0deg)' }} />
                            CANVASES (0)
                        </button>
                        <EmptyCanvasState onNewCanvas={() => setIsNewCanvasOpen(true)} />
                    </section>
                )}
            </div>

            {/* Floating Support Button */}
            <button
                type="button"
                className="fixed right-6 bottom-6 flex size-12 items-center justify-center rounded-full bg-[#111] text-white shadow-lg transition-transform hover:scale-105 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:ring-offset-2"
                aria-label="Support & Help"
                title="Help"
            >
                <HelpCircle className="size-6" strokeWidth={2} />
            </button>

            {/* New Canvas Modal */}
            <NewCanvasDialog open={isNewCanvasOpen} onClose={() => setIsNewCanvasOpen(false)} projects={projects} />

            {/* Move Canvas Modal */}
            <MoveCanvasDialog open={!!selectedCanvasForMove} onClose={() => setSelectedCanvasForMove(null)} canvas={selectedCanvasForMove} />

            {/* Project Settings Dialog */}
            <ProjectSettingsDialog project={projectToEdit} open={!!projectToEdit} onClose={() => setProjectToEdit(null)} />
        </AppSidebarShell>
    );
}

// ── Empty state ──────────────────────────────────────────────────────────────

function EmptyCanvasState({ onNewCanvas }: { onNewCanvas: () => void }) {
    return (
        <div className="mt-6 flex flex-col items-center justify-center rounded-2xl border border-dashed border-[#dedbd8] bg-[#fbfaf9] py-20 text-center">
            <div className="mx-auto grid size-14 place-items-center rounded-2xl border-2 border-dashed border-[#c4c0bb] bg-white text-[#8c8782] shadow-sm">
                <Globe className="size-6" strokeWidth={1.5} />
            </div>
            <h2 className="mt-5 text-[18px] font-medium text-[#111]">No canvases yet</h2>
            <p className="mt-2.5 max-w-sm text-sm leading-relaxed text-[#8c8782]">
                Create a website canvas from any safe public URL to start gathering feedback.
            </p>
            <button
                type="button"
                onClick={onNewCanvas}
                className="mt-8 inline-flex items-center gap-2 rounded-lg bg-[#2563ff] px-5 py-2.5 text-[14px] font-medium text-white shadow-sm transition-colors hover:bg-[#164ff0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:ring-offset-2"
            >
                <Plus className="size-4" strokeWidth={2.5} />
                New canvas
            </button>
        </div>
    );
}
