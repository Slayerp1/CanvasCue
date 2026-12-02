import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { CanvasBulkBar } from '@/components/canvas-bulk-bar';
import { CanvasCard } from '@/components/canvas-card';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { EmptyState } from '@/components/empty-state';
import { MoveCanvasDialog } from '@/components/move-canvas-dialog';
import { NewCanvasDialog } from '@/components/new-canvas-dialog';
import { ProjectSettingsDialog, type ProjectSettingsProject } from '@/components/project-settings-dialog';
import { SkeletonCardGrid } from '@/components/skeleton-card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { type MockCanvas } from '@/data/mock-canvases';
import { canvasDomain } from '@/lib/canvas-type';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    CalendarDays,
    ChevronDown,
    Folder,
    Globe,
    HelpCircle,
    Image as ImageIcon,
    Mail,
    MoreHorizontal,
    Plus,
    Settings,
    Shapes,
    Trash2,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

const TYPE_LABELS: Record<string, string> = {
    all: 'All types',
    website: 'Websites',
    image: 'Images',
    pdf: 'PDFs',
    email: 'Emails',
    site: 'Uploaded sites',
};
const CREATED_LABELS: Record<string, string> = { any: 'Created any time', '7d': 'Last 7 days', '30d': 'Last 30 days', '90d': 'Last 90 days' };

export default function Dashboard() {
    const {
        projects = [],
        unassignedCanvases = [],
        canvasFilter = 'active',
        canvasTypeFilter = 'all',
        createdFilter = 'any',
        currentWorkspace = null,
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
                canvasType?: string;
                extensionOnly?: boolean;
                thumbnailUrl?: string;
                status: string;
                archivedAt: string | null;
                createdAt: string | null;
                canArchive: boolean;
                canRestore: boolean;
                canDelete?: boolean;
                createdBy?: string | null;
                commentsCount?: number;
                unreadCount?: number;
                statuses?: { resolved: number; active: number; inProgress: number; inReview: number };
            }>;
        }>;
        unassignedCanvases: Array<{
            id: string;
            title: string;
            normalizedUrl: string;
            canvasType?: string;
            extensionOnly?: boolean;
            thumbnailUrl?: string;
            status: string;
            archivedAt: string | null;
            createdAt: string | null;
            canArchive: boolean;
            canRestore: boolean;
            canDelete?: boolean;
            createdBy?: string | null;
            commentsCount?: number;
            unreadCount?: number;
            statuses?: { resolved: number; active: number; inProgress: number; inReview: number };
        }>;
        canvasFilter?: string;
        canvasTypeFilter?: string;
        createdFilter?: string;
        currentWorkspace?: { id: string } | null;
    }>().props;
    const isArchiveView = canvasFilter === 'archived';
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
                    domain: canvasDomain(canvas),
                    commentsCount: canvas.commentsCount ?? 0,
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
                domain: canvasDomain(canvas),
                commentsCount: canvas.commentsCount ?? 0,
                createdAt: canvas.createdAt ?? '',
            })),
        ],
        [displayProjects, unassignedCanvases],
    );
    // Only canvases currently on screen.
    const selectableIds = useMemo(() => allCanvases.map((canvas) => canvas.id), [allCanvases]);
    const [isCanvasesExpanded, setIsCanvasesExpanded] = useState(true);
    const [isUnassignedCanvasesExpanded, setIsUnassignedCanvasesExpanded] = useState(true);
    const [isProjectsExpanded, setIsProjectsExpanded] = useState(true);
    const [isNewCanvasOpen, setIsNewCanvasOpen] = useState(false);
    const [newCanvasKind, setNewCanvasKind] = useState<'website' | 'file'>('website');

    const [selectedCanvasForMove, setSelectedCanvasForMove] = useState<MockCanvas | null>(null);
    const [selectedIds, setSelectedIds] = useState<string[]>([]);
    const [isBulkMoveOpen, setIsBulkMoveOpen] = useState(false);
    const [bulkMessage, setBulkMessage] = useState('');
    const toggleSelected = (id: string, value: boolean) =>
        setSelectedIds((current) => (value ? (current.includes(id) ? current : [...current, id]) : current.filter((item) => item !== id)));

    // Selection belongs to the list on screen: switching Home/Archive or a filter clears it.
    useEffect(() => setSelectedIds([]), [canvasFilter, canvasTypeFilter, createdFilter]);

    const finishBulk = (message: string) => {
        setSelectedIds([]);
        setBulkMessage(message);
        router.reload({ only: ['projects', 'unassignedCanvases', 'projectCount', 'canvasCount'] });
        window.setTimeout(() => setBulkMessage(''), 5000);
    };

    const applyFilters = (next: { canvas_type?: string; created?: string }) => {
        const query: Record<string, string> = {};
        if (canvasFilter !== 'active') query.canvas_filter = canvasFilter;
        const type = next.canvas_type ?? canvasTypeFilter;
        const created = next.created ?? createdFilter;
        if (type !== 'all') query.canvas_type = type;
        if (created !== 'any') query.created = created;
        router.get(route('dashboard'), query, { preserveState: true, preserveScroll: true, replace: true });
    };
    const filtersActive = canvasTypeFilter !== 'all' || createdFilter !== 'any';
    const [projectToEdit, setProjectToEdit] = useState<ProjectSettingsProject | null>(null);
    const [projectToDelete, setProjectToDelete] = useState<ProjectSettingsProject | null>(null);

    const archivedProjects = projects
        .filter((p) => p.archivedAt !== null)
        .sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }));

    // Refresh while new canvases wait for their preview: only canvases created in the last 10 minutes,
    // every 4 s, at most 45 times per page view (about 3 minutes). Old canvases without a preview
    // (renderer down, site blocks screenshots) no longer keep the dashboard polling forever.
    const thumbnailPolls = useRef(0);
    useEffect(() => {
        const recentlyCreated = (canvas: { createdAt?: string | null }) =>
            Boolean(canvas.createdAt) && Date.now() - new Date(canvas.createdAt as string).getTime() < 10 * 60_000;
        const waiting = allCanvases.some(
            (canvas) => !canvas.thumbnailUrl && !(canvas as { previewFailed?: boolean }).previewFailed && recentlyCreated(canvas),
        );
        if (!waiting || thumbnailPolls.current >= 45) return;

        const timer = setTimeout(() => {
            thumbnailPolls.current += 1;
            router.reload({ only: ['projects', 'unassignedCanvases'] });
        }, 4000);

        return () => clearTimeout(timer);
    }, [allCanvases]);

    // Inertia navigation loading state
    const [isLoading, setIsLoading] = useState(false);
    useEffect(() => {
        const startHandler = router.on('start', (event) => {
            // Ignore background reloads or partial updates (like thumbnail updates)
            if (event.detail.visit.only && event.detail.visit.only.length > 0) {
                return;
            }
            setIsLoading(true);
        });
        const finishHandler = router.on('finish', () => setIsLoading(false));
        return () => {
            startHandler();
            finishHandler();
        };
    }, []);

    return (
        <AppSidebarShell activePage={canvasFilter === 'archived' ? 'archive' : 'home'} projects={projects}>
            <Head title={canvasFilter === 'archived' ? 'Archive' : 'Home'} />

            <div className="px-6 py-5 md:py-8 lg:px-12" role="main">
                {/* Page header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <h1 className="text-grey text-base font-medium tracking-tight">{canvasFilter === 'archived' ? 'Archive' : 'Home'}</h1>
                    {/* Archive has no New canvas button, like Pastel. */}
                    {!isArchiveView && (
                        <div className="flex items-center gap-4">
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        id="new-canvas-btn"
                                        className="inline-flex items-center justify-center gap-2 rounded-lg bg-[#0F766E] px-4 py-2.5 text-[14px] font-medium text-white shadow-sm transition hover:bg-[#164ff0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:ring-offset-2 sm:w-auto"
                                    >
                                        <Plus className="size-4" strokeWidth={2.5} />
                                        New canvas
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-[180px] p-2" sideOffset={8}>
                                    <DropdownMenuItem
                                        onClick={() => {
                                            setNewCanvasKind('website');
                                            setIsNewCanvasOpen(true);
                                        }}
                                        className="cursor-pointer gap-3 py-2 text-[14px] text-[#262626] focus:bg-[#f5f4f2] focus:text-[#111]"
                                    >
                                        <Globe className="size-4 text-[#6f6964]" />
                                        Website
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onClick={() => {
                                            setNewCanvasKind('file');
                                            setIsNewCanvasOpen(true);
                                        }}
                                        className="cursor-pointer gap-3 py-2 text-[14px] text-[#262626] focus:bg-[#f5f4f2] focus:text-[#111]"
                                    >
                                        <ImageIcon className="size-4 text-[#6f6964]" />
                                        PDF / Images
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onClick={() => {
                                            setNewCanvasKind('file');
                                            setIsNewCanvasOpen(true);
                                        }}
                                        className="cursor-pointer gap-3 py-2 text-[14px] text-[#262626] focus:bg-[#f5f4f2] focus:text-[#111]"
                                    >
                                        <Mail className="size-4 text-[#6f6964]" />
                                        Email (.eml)
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    )}
                </div>

                {/* Filters: canvas type and creation date (server-side, kept in the URL). Archive has none, like Pastel. */}
                {(!isArchiveView || selectedIds.length > 0 || bulkMessage) && (
                    <div className="mt-6 flex flex-wrap items-center gap-2" data-testid="dashboard-filters">
                        {!isArchiveView && (
                            <>
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <button
                                            type="button"
                                            className={`inline-flex h-8 items-center gap-1.5 rounded-md border px-3 text-[13px] font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E] ${canvasTypeFilter !== 'all' ? 'border-[#0F766E] bg-teal-50 text-teal-800' : 'border-gray-200 text-[#4b4642] hover:bg-gray-100'}`}
                                        >
                                            <Shapes className="size-3.5" />
                                            {TYPE_LABELS[canvasTypeFilter] ?? 'All types'}
                                            <ChevronDown className="size-3.5 opacity-60" />
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="start" className="w-[180px] p-1">
                                        <DropdownMenuRadioGroup
                                            value={canvasTypeFilter}
                                            onValueChange={(value) => applyFilters({ canvas_type: value })}
                                        >
                                            {Object.entries(TYPE_LABELS).map(([value, label]) => (
                                                <DropdownMenuRadioItem key={value} value={value} className="cursor-pointer text-[14px]">
                                                    {label}
                                                </DropdownMenuRadioItem>
                                            ))}
                                        </DropdownMenuRadioGroup>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <button
                                            type="button"
                                            className={`inline-flex h-8 items-center gap-1.5 rounded-md border px-3 text-[13px] font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E] ${createdFilter !== 'any' ? 'border-[#0F766E] bg-teal-50 text-teal-800' : 'border-gray-200 text-[#4b4642] hover:bg-gray-100'}`}
                                        >
                                            <CalendarDays className="size-3.5" />
                                            {CREATED_LABELS[createdFilter] ?? 'Created any time'}
                                            <ChevronDown className="size-3.5 opacity-60" />
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="start" className="w-[200px] p-1">
                                        <DropdownMenuRadioGroup value={createdFilter} onValueChange={(value) => applyFilters({ created: value })}>
                                            {Object.entries(CREATED_LABELS).map(([value, label]) => (
                                                <DropdownMenuRadioItem key={value} value={value} className="cursor-pointer text-[14px]">
                                                    {label}
                                                </DropdownMenuRadioItem>
                                            ))}
                                        </DropdownMenuRadioGroup>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                                {filtersActive && (
                                    <button
                                        type="button"
                                        onClick={() => applyFilters({ canvas_type: 'all', created: 'any' })}
                                        className="h-8 rounded-md px-2 text-[13px] font-medium text-[#6f6964] hover:bg-gray-100 hover:text-[#111]"
                                    >
                                        Clear filters
                                    </button>
                                )}
                            </>
                        )}
                        {selectedIds.length > 0 && (
                            <button
                                type="button"
                                onClick={() => setSelectedIds(selectableIds)}
                                className="ml-auto h-8 rounded-md px-2 text-[13px] font-medium text-[#0F766E] hover:bg-teal-50"
                            >
                                Select all ({selectableIds.length})
                            </button>
                        )}
                        {bulkMessage && (
                            <p role="status" className="w-full text-[13px] text-emerald-700" data-testid="bulk-message">
                                {bulkMessage}
                            </p>
                        )}
                    </div>
                )}

                {/* Archived Projects Section (Only visible in Archive view and when there are archived projects) */}
                {canvasFilter === 'archived' && archivedProjects.length > 0 && (
                    <section className="mt-12" aria-label="Archived Projects">
                        <button
                            onClick={() => setIsProjectsExpanded(!isProjectsExpanded)}
                            className="group flex items-center gap-2 rounded text-[12px] font-bold tracking-[0.08em] text-[#6f6964] uppercase transition-colors hover:text-[#111] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E]"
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
                                                        <button
                                                            type="button"
                                                            className="hidden h-8 w-8 items-center justify-center rounded-md text-gray-500 transition-colors outline-none group-hover:flex hover:bg-gray-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:ring-offset-1 data-[state=open]:flex"
                                                        >
                                                            <MoreHorizontal className="size-4" />
                                                            <span className="sr-only">More options</span>
                                                        </button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-[180px] p-2">
                                                        <DropdownMenuItem
                                                            onClick={() => setProjectToEdit(project)}
                                                            className="cursor-pointer gap-3 py-2 text-[14px] text-[#262626] focus:bg-gray-100"
                                                        >
                                                            <Settings className="size-4 text-gray-500" />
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
                                                            onClick={() => setProjectToDelete(project)}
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
                                            <span className="ml-1 flex-shrink-0 text-[14px] text-[#6f6964]">({project.canvasCount || 0})</span>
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
                            className="group flex items-center gap-2 rounded text-[12px] font-bold tracking-[0.08em] text-[#6f6964] uppercase transition-colors hover:text-[#111] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E]"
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
                                    {isLoading ? (
                                        <SkeletonCardGrid count={unassignedCanvases.length || 3} />
                                    ) : (
                                        <div
                                            className="grid gap-x-4 gap-y-6"
                                            style={{
                                                gridTemplateColumns: 'repeat(auto-fill, minmax(min(260px, 100%), 1fr))',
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
                                                    domain: canvasDomain(canvas),
                                                    commentsCount: canvas.commentsCount ?? 0,
                                                    createdAt: canvas.createdAt ?? '',
                                                };
                                                return (
                                                    <CanvasCard
                                                        key={canvas.id}
                                                        canvas={augmentedCanvas}
                                                        onOpen={(c) => window.open(route('canvases.review', c.id), '_blank')}
                                                        onMove={(c) => setSelectedCanvasForMove(c)}
                                                        onArchive={(c) => router.post(route('canvases.archive', c.id))}
                                                        onUnarchive={(c) => router.post(route('canvases.restore', c.id))}
                                                        onDelete={(c) => router.delete(route('canvases.destroy', c.id))}
                                                        selected={selectedIds.includes(canvas.id)}
                                                        selectionActive={selectedIds.length > 0}
                                                        onSelectChange={(c, value) => toggleSelected(c.id, value)}
                                                    />
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}
                    </section>
                )}

                {/* Canvas section (Projects) */}
                {displayProjects.filter((p) => p.canvases.length > 0).length > 0 && (
                    <section className="mt-12" aria-label="Recent projects">
                        <button
                            onClick={() => setIsCanvasesExpanded(!isCanvasesExpanded)}
                            className="group flex items-center gap-2 rounded text-[12px] font-bold tracking-[0.08em] text-[#6f6964] uppercase transition-colors hover:text-[#111] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E]"
                            aria-expanded={isCanvasesExpanded}
                        >
                            <ChevronDown
                                className="size-3.5 transition-transform group-hover:text-[#111]"
                                style={{ transform: isCanvasesExpanded ? 'rotate(0deg)' : 'rotate(-90deg)' }}
                            />
                            {canvasFilter === 'archived' ? 'ARCHIVED IN PROJECTS' : 'RECENT PROJECTS'}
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
                                                <Folder className="size-4 text-[#6f6964]" strokeWidth={2} />
                                                {project.name}{' '}
                                                <span className="font-normal text-[#6f6964] no-underline hover:no-underline">
                                                    ({project.canvases.length} {project.canvases.length === 1 ? 'canvas' : 'canvases'})
                                                </span>
                                            </Link>
                                            <div
                                                className="grid gap-x-4 gap-y-6"
                                                style={{
                                                    gridTemplateColumns: 'repeat(auto-fill, minmax(min(260px, 100%), 1fr))',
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
                                                        domain: canvasDomain(canvas),
                                                        commentsCount: canvas.commentsCount ?? 0,
                                                        createdAt: canvas.createdAt ?? '',
                                                    };
                                                    return (
                                                        <CanvasCard
                                                            key={canvas.id}
                                                            canvas={augmentedCanvas}
                                                            onOpen={(c) => window.open(route('canvases.review', c.id), '_blank')}
                                                            onMove={(c) => setSelectedCanvasForMove(c)}
                                                            onArchive={(c) => router.post(route('canvases.archive', c.id))}
                                                            onUnarchive={(c) => router.post(route('canvases.restore', c.id))}
                                                            onDelete={(c) => router.delete(route('canvases.destroy', c.id))}
                                                            selected={selectedIds.includes(canvas.id)}
                                                            selectionActive={selectedIds.length > 0}
                                                            onSelectChange={(c, value) => toggleSelected(c.id, value)}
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
                        <button className="group flex items-center gap-2 rounded text-[12px] font-bold tracking-[0.08em] text-[#6f6964] uppercase transition-colors hover:text-[#111] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E]">
                            <ChevronDown className="size-3.5 transition-transform group-hover:text-[#111]" style={{ transform: 'rotate(0deg)' }} />
                            CANVASES (0)
                        </button>
                        {filtersActive ? (
                            <EmptyState
                                icon={Shapes}
                                title="No canvases match these filters"
                                description="Try another type or date range."
                                action={{ label: 'Clear filters', onClick: () => applyFilters({ canvas_type: 'all', created: 'any' }) }}
                            />
                        ) : isArchiveView ? (
                            <EmptyState icon={Archive} title="Nothing archived" description="Canvases and projects you archive appear here." />
                        ) : (
                            <EmptyState
                                icon={Globe}
                                title="No canvases yet"
                                description="Create a website canvas from any safe public URL to start gathering feedback."
                                action={{ label: 'New canvas', onClick: () => setIsNewCanvasOpen(true), icon: Plus }}
                            />
                        )}
                    </section>
                )}
            </div>

            {/* Floating Support Button */}
            <button
                type="button"
                className="fixed right-6 bottom-6 flex size-12 items-center justify-center rounded-full bg-[#111] text-white shadow-lg transition-transform hover:scale-105 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:ring-offset-2"
                aria-label="Support & Help"
                title="Help"
            >
                <HelpCircle className="size-6" strokeWidth={2} />
            </button>

            {/* New Canvas Modal */}
            <NewCanvasDialog open={isNewCanvasOpen} initialKind={newCanvasKind} onClose={() => setIsNewCanvasOpen(false)} projects={projects} />

            {currentWorkspace && (
                <CanvasBulkBar
                    workspaceId={currentWorkspace.id}
                    selectedIds={selectedIds}
                    archivedView={canvasFilter === 'archived'}
                    onMove={() => setIsBulkMoveOpen(true)}
                    onClear={() => setSelectedIds([])}
                    onDone={finishBulk}
                />
            )}
            <MoveCanvasDialog
                open={isBulkMoveOpen}
                canvas={null}
                canvasIds={isBulkMoveOpen ? selectedIds : []}
                onClose={() => setIsBulkMoveOpen(false)}
                onBulkDone={finishBulk}
            />

            {/* Move Canvas Modal */}
            <MoveCanvasDialog open={!!selectedCanvasForMove} onClose={() => setSelectedCanvasForMove(null)} canvas={selectedCanvasForMove} />

            {/* Project Settings Dialog */}
            <ProjectSettingsDialog project={projectToEdit} open={!!projectToEdit} onClose={() => setProjectToEdit(null)} />

            {/* Project Delete Confirmation */}
            <ConfirmationDialog
                open={!!projectToDelete}
                onOpenChange={(v) => !v && setProjectToDelete(null)}
                title="Delete project?"
                description={`"${projectToDelete?.name}" and all its canvases will be permanently deleted. This cannot be undone.`}
                confirmLabel="Delete project"
                variant="danger"
                onConfirm={() => {
                    if (projectToDelete) router.delete(route('projects.destroy', projectToDelete.id));
                    setProjectToDelete(null);
                }}
            />
        </AppSidebarShell>
    );
}
