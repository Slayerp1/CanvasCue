import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Canvas, type Project, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Archive, LoaderCircle, Plus, RotateCcw, Save } from 'lucide-react';
import { FormEventHandler } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

interface ProjectForm {
    [key: string]: string;
    name: string;
    description: string;
    color: string;
}

interface CanvasForm {
    [key: string]: string;
    title: string;
    source_url: string;
}

export default function Dashboard() {
    const {
        currentWorkspace,
        projects = [],
        projectCount = 0,
        canvasCount = 0,
        canvasFilter = 'active',
        canCreateProjects = false,
    } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors, reset } = useForm<ProjectForm>({
        name: '',
        description: '',
        color: '#4f46e5',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (!currentWorkspace) {
            return;
        }

        post(route('workspaces.projects.store', currentWorkspace.id), {
            preserveScroll: true,
            onSuccess: () => reset('name', 'description'),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="space-y-1">
                    <p className="text-muted-foreground text-sm font-medium">CanvasCue</p>
                    <h1 className="text-2xl font-semibold tracking-normal">Review workspace</h1>
                    <p className="text-muted-foreground max-w-2xl text-sm">
                        Organize projects, create website canvases, and collect visual feedback with clients and teammates.
                    </p>
                </div>

                <div className="grid auto-rows-min gap-4 md:grid-cols-3">
                    <div className="border-sidebar-border/70 dark:border-sidebar-border rounded-lg border p-4">
                        <div className="text-muted-foreground text-sm font-medium">Current workspace</div>
                        <div className="mt-2 truncate text-lg font-semibold">{currentWorkspace?.name ?? 'No workspace selected'}</div>
                        <div className="text-muted-foreground mt-1 text-sm capitalize">
                            {currentWorkspace?.role ?? 'Register again to create a workspace'}
                        </div>
                    </div>
                    <div className="border-sidebar-border/70 dark:border-sidebar-border rounded-lg border p-4">
                        <div className="text-muted-foreground text-sm font-medium">Projects</div>
                        <div className="mt-2 text-lg font-semibold">{projectCount === 0 ? 'Not created yet' : projectCount}</div>
                        <div className="text-muted-foreground mt-1 text-sm">
                            {projectCount === 1 ? '1 project in this workspace.' : `${projectCount} projects in this workspace.`}
                        </div>
                    </div>
                    <div className="border-sidebar-border/70 dark:border-sidebar-border rounded-lg border p-4">
                        <div className="text-muted-foreground text-sm font-medium">Canvases</div>
                        <div className="mt-2 text-lg font-semibold">{canvasCount === 0 ? 'Not created yet' : canvasCount}</div>
                        <div className="text-muted-foreground mt-1 text-sm">
                            {canvasCount === 1 ? '1 website canvas in this workspace.' : `${canvasCount} website canvases in this workspace.`}
                        </div>
                    </div>
                </div>

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                    <div className="border-sidebar-border/70 dark:border-sidebar-border min-h-64 rounded-lg border p-6">
                        <div className="flex items-start justify-between gap-4">
                            <div>
                                <h2 className="text-lg font-semibold">Projects</h2>
                                <p className="text-muted-foreground mt-1 text-sm">Create client or internal website review areas.</p>
                            </div>
                            <div className="flex gap-2 text-sm">
                                {(['active', 'archived', 'all'] as const).map((filter) => (
                                    <Button key={filter} asChild variant={canvasFilter === filter ? 'secondary' : 'outline'} size="sm">
                                        <Link href={route('dashboard', { canvas_filter: filter })} preserveScroll>
                                            {filter}
                                        </Link>
                                    </Button>
                                ))}
                            </div>
                        </div>

                        {projects.length === 0 ? (
                            <div className="border-sidebar-border/70 mt-6 rounded-md border border-dashed p-6 text-sm">
                                <div className="font-medium">No projects yet</div>
                                <p className="text-muted-foreground mt-1">Create the first project before adding website canvases in Phase 2.</p>
                            </div>
                        ) : (
                            <div className="mt-6 grid gap-3">
                                {projects.map((project) => (
                                    <ProjectCard key={project.id} project={project} />
                                ))}
                            </div>
                        )}
                    </div>

                    <form className="border-sidebar-border/70 dark:border-sidebar-border rounded-lg border p-6" onSubmit={submit}>
                        <div className="space-y-1">
                            <h2 className="text-lg font-semibold">New project</h2>
                            <p className="text-muted-foreground text-sm">Projects group canvases, reviewers, and approval work.</p>
                        </div>

                        <div className="mt-5 grid gap-4">
                            <div className="grid gap-2">
                                <Label htmlFor="project-name">Project name</Label>
                                <Input
                                    id="project-name"
                                    value={data.name}
                                    onChange={(event) => setData('name', event.target.value)}
                                    disabled={processing || !canCreateProjects}
                                    required
                                    placeholder="Client website redesign"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="project-description">Description</Label>
                                <Input
                                    id="project-description"
                                    value={data.description}
                                    onChange={(event) => setData('description', event.target.value)}
                                    disabled={processing || !canCreateProjects}
                                    placeholder="Optional context for this project"
                                />
                                <InputError message={errors.description} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="project-color">Color</Label>
                                <Input
                                    id="project-color"
                                    type="color"
                                    value={data.color}
                                    onChange={(event) => setData('color', event.target.value)}
                                    disabled={processing || !canCreateProjects}
                                    className="h-10 w-20 p-1"
                                />
                                <InputError message={errors.color} />
                            </div>

                            {!canCreateProjects && (
                                <p className="text-muted-foreground text-sm">Your current role cannot create projects in this workspace.</p>
                            )}

                            <Button type="submit" disabled={processing || !canCreateProjects || !currentWorkspace}>
                                {processing ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <Plus className="h-4 w-4" />}
                                Create project
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </AppLayout>
    );
}

function ProjectCard({ project }: { project: Project }) {
    const { data, setData, patch, post, processing, errors } = useForm<ProjectForm>({
        name: project.name,
        description: project.description ?? '',
        color: project.color ?? '#4f46e5',
    });

    const updateProject: FormEventHandler = (event) => {
        event.preventDefault();

        patch(route('projects.update', project.id), {
            preserveScroll: true,
        });
    };

    const archiveProject = () => {
        post(route('projects.archive', project.id), {
            preserveScroll: true,
        });
    };

    const restoreProject = () => {
        post(route('projects.restore', project.id), {
            preserveScroll: true,
        });
    };

    const isArchived = project.archivedAt !== null;

    return (
        <div className="border-sidebar-border/70 rounded-md border p-4">
            <div className="mb-4 flex items-center justify-between gap-3">
                <div className="flex min-w-0 items-center gap-3">
                    <span className="h-3 w-3 rounded-full" style={{ backgroundColor: project.color ?? '#4f46e5' }} aria-hidden="true" />
                    <div className="min-w-0">
                        <div className="truncate font-medium">{project.name}</div>
                        <div className="text-muted-foreground mt-1 text-xs tracking-wide uppercase">
                            {project.visibility}
                            {isArchived ? ' · archived' : ''}
                            {` · ${project.canvasCount} ${project.canvasCount === 1 ? 'canvas' : 'canvases'}`}
                        </div>
                    </div>
                </div>

                {isArchived ? (
                    <Button type="button" variant="outline" size="sm" onClick={restoreProject} disabled={processing || !project.canRestore}>
                        <RotateCcw className="h-4 w-4" />
                        Restore
                    </Button>
                ) : (
                    <Button type="button" variant="outline" size="sm" onClick={archiveProject} disabled={processing || !project.canArchive}>
                        <Archive className="h-4 w-4" />
                        Archive
                    </Button>
                )}
            </div>

            <form className="grid gap-3" onSubmit={updateProject}>
                <div className="grid gap-2">
                    <Label htmlFor={`project-${project.id}-name`}>Name</Label>
                    <Input
                        id={`project-${project.id}-name`}
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                        disabled={processing || !project.canUpdate || isArchived}
                        required
                    />
                    <InputError message={errors.name} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor={`project-${project.id}-description`}>Description</Label>
                    <Input
                        id={`project-${project.id}-description`}
                        value={data.description}
                        onChange={(event) => setData('description', event.target.value)}
                        disabled={processing || !project.canUpdate || isArchived}
                        placeholder="Optional context"
                    />
                    <InputError message={errors.description} />
                </div>

                <div className="flex items-end justify-between gap-3">
                    <div className="grid gap-2">
                        <Label htmlFor={`project-${project.id}-color`}>Color</Label>
                        <Input
                            id={`project-${project.id}-color`}
                            type="color"
                            value={data.color}
                            onChange={(event) => setData('color', event.target.value)}
                            disabled={processing || !project.canUpdate || isArchived}
                            className="h-10 w-20 p-1"
                        />
                        <InputError message={errors.color} />
                    </div>

                    <Button type="submit" variant="secondary" disabled={processing || !project.canUpdate || isArchived}>
                        {processing ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                        Save
                    </Button>
                </div>
            </form>

            <div className="border-sidebar-border/70 mt-5 border-t pt-5">
                <h3 className="text-sm font-medium">Website canvases</h3>
                {project.canvases.length === 0 ? (
                    <p className="text-muted-foreground mt-2 text-sm">No canvases in this project yet.</p>
                ) : (
                    <div className="mt-3 grid gap-2">
                        {project.canvases.map((canvas) => (
                            <CanvasRow key={canvas.id} canvas={canvas} />
                        ))}
                    </div>
                )}

                <CanvasFormCard project={project} isArchived={isArchived} />
            </div>
        </div>
    );
}

function CanvasRow({ canvas }: { canvas: Canvas }) {
    const { post, processing } = useForm({});
    const isArchived = canvas.archivedAt !== null;

    const archiveCanvas = () => {
        post(route('canvases.archive', canvas.id), {
            preserveScroll: true,
        });
    };

    const restoreCanvas = () => {
        post(route('canvases.restore', canvas.id), {
            preserveScroll: true,
        });
    };

    return (
        <div className="bg-muted/40 rounded-md p-3 text-sm">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <Link href={route('canvases.show', canvas.id)} className="font-medium underline-offset-4 hover:underline">
                        {canvas.title}
                    </Link>
                    <div className="text-muted-foreground mt-1 truncate">{canvas.normalizedUrl}</div>
                    <div className="text-muted-foreground mt-1 text-xs tracking-wide uppercase">
                        {canvas.status}
                        {isArchived ? ' · archived' : ''}
                    </div>
                </div>

                {isArchived ? (
                    <Button type="button" variant="outline" size="sm" onClick={restoreCanvas} disabled={processing || !canvas.canRestore}>
                        <RotateCcw className="h-4 w-4" />
                        Restore
                    </Button>
                ) : (
                    <Button type="button" variant="outline" size="sm" onClick={archiveCanvas} disabled={processing || !canvas.canArchive}>
                        <Archive className="h-4 w-4" />
                        Archive
                    </Button>
                )}
            </div>
        </div>
    );
}

function CanvasFormCard({ project, isArchived }: { project: Project; isArchived: boolean }) {
    const { data, setData, post, processing, errors, reset } = useForm<CanvasForm>({
        title: '',
        source_url: '',
    });

    const createCanvas: FormEventHandler = (event) => {
        event.preventDefault();

        post(route('projects.canvases.store', project.id), {
            preserveScroll: true,
            onSuccess: () => reset('title', 'source_url'),
        });
    };

    const disabled = processing || !project.canCreateCanvas || isArchived;

    return (
        <form className="mt-4 grid gap-3" onSubmit={createCanvas}>
            <div className="grid gap-2">
                <Label htmlFor={`canvas-${project.id}-source-url`}>Website URL</Label>
                <Input
                    id={`canvas-${project.id}-source-url`}
                    value={data.source_url}
                    onChange={(event) => setData('source_url', event.target.value)}
                    disabled={disabled}
                    required
                    placeholder="https://example.com"
                />
                <InputError message={errors.source_url} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor={`canvas-${project.id}-title`}>Canvas title</Label>
                <Input
                    id={`canvas-${project.id}-title`}
                    value={data.title}
                    onChange={(event) => setData('title', event.target.value)}
                    disabled={disabled}
                    placeholder="Optional; defaults to website host"
                />
                <InputError message={errors.title} />
            </div>

            {!project.canCreateCanvas && <p className="text-muted-foreground text-sm">Your current role cannot create canvases in this project.</p>}

            <Button type="submit" variant="outline" disabled={disabled}>
                {processing ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <Plus className="h-4 w-4" />}
                Create canvas
            </Button>
        </form>
    );
}
