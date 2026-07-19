import AppLogoIcon from '@/components/app-logo-icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type Canvas, type Project, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Archive, Bell, ChevronDown, Home, Inbox, LoaderCircle, Plus, RotateCcw, Search } from 'lucide-react';
import { FormEventHandler, useMemo } from 'react';

interface ProjectForm {
    [key: string]: string | string[];
    name: string;
    description: string;
    color: string;
    visibility: string;
    member_ids: string[];
}

interface CanvasForm {
    [key: string]: string;
    title: string;
    source_url: string;
}

export default function Dashboard() {
    const {
        auth,
        currentWorkspace,
        projects = [],
        projectCount = 0,
        canvasCount = 0,
        canvasFilter = 'active',
        canCreateProjects = false,
        unreadNotificationCount = 0,
    } = usePage<SharedData>().props;
    const allCanvases = useMemo(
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

    return (
        <div className="min-h-screen bg-white text-[#262626]">
            <Head title="Home" />

            <div className="grid min-h-screen lg:grid-cols-[300px_minmax(0,1fr)]">
                <aside className="flex min-h-screen flex-col border-r border-[#dedbd8] bg-[#f7f6f5] px-5 py-6">
                    <div className="flex items-center justify-between">
                        <Link href={route('dashboard')} className="flex items-center gap-3">
                            <span className="grid size-9 place-items-center rounded-xl bg-white shadow-sm">
                                <AppLogoIcon className="size-6" />
                            </span>
                            <span className="text-xl font-semibold">CanvasCue</span>
                        </Link>
                        <button
                            type="button"
                            className="grid size-8 place-items-center rounded-md border border-[#d7d2ce] bg-white text-[#6f6964]"
                            aria-label="Collapse sidebar"
                        >
                            ‹
                        </button>
                    </div>

                    <nav className="mt-9 grid gap-2 text-[15px]">
                        <SidebarItem icon={Home} label="Home" href={route('dashboard')} active />
                        <SidebarItem icon={Bell} label="New activity" href={route('notifications.index')} badge={unreadNotificationCount} />
                        <SidebarItem icon={Archive} label="Archive" href={route('dashboard', { canvas_filter: 'archived' })} />
                        <SidebarItem icon={Search} label="Search" href={route('dashboard')} />
                    </nav>

                    <div className="mt-8">
                        <div className="flex items-center justify-between text-xs font-semibold tracking-wide text-[#6f6964] uppercase">
                            <span>Projects</span>
                            <a href="#new-project" className="grid size-7 place-items-center rounded-md hover:bg-white" aria-label="Create project">
                                +
                            </a>
                        </div>

                        {projects.length === 0 ? (
                            <div className="mt-16 text-center text-[#6f6964]">
                                <div className="mx-auto grid size-10 place-items-center rounded-lg border-2 border-dashed border-[#b8b2ac]">
                                    <Inbox className="size-5" />
                                </div>
                                <p className="mt-4 text-sm leading-6">
                                    No projects found.
                                    <br />
                                    Click the + button above to create one.
                                </p>
                            </div>
                        ) : (
                            <div className="mt-4 grid gap-1">
                                {projects.map((project) => (
                                    <a
                                        key={project.id}
                                        href={`#project-${project.id}`}
                                        className="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-[#4b4642] hover:bg-white"
                                    >
                                        <span className="size-2 rounded-full" style={{ backgroundColor: project.color ?? '#2563ff' }} />
                                        <span className="truncate">{project.name}</span>
                                        <span className="ml-auto text-xs text-[#8c8782]">{project.canvasCount}</span>
                                    </a>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="mt-auto pt-8">
                        <div className="flex items-center justify-between text-sm">
                            <span>Local alpha</span>
                            <Link href="/docs/PASTEL_PLATFORM_DEVELOPMENT_PLAN.md" className="text-[#2563ff]">
                                Plan
                            </Link>
                        </div>
                        <div className="mt-3 h-2 overflow-hidden rounded-full bg-[#dedbd8]">
                            <div className="h-full w-2/5 rounded-full bg-[#2563ff]" />
                        </div>

                        <div className="mt-8 flex items-center gap-3">
                            <div className="grid size-10 place-items-center rounded-full bg-[#2563ff] text-sm font-semibold text-white">
                                {initials(auth.user.name)}
                            </div>
                            <div className="min-w-0">
                                <div className="truncate text-sm font-medium">{auth.user.name}</div>
                                <div className="truncate text-xs text-[#6f6964]">{auth.user.email}</div>
                            </div>
                            <ChevronDown className="ml-auto size-4 text-[#6f6964]" />
                        </div>
                    </div>
                </aside>

                <main className="min-w-0 bg-white">
                    <div className="mx-auto max-w-7xl px-10 py-8">
                        <div className="flex items-center justify-between gap-6">
                            <div>
                                <h1 className="text-2xl font-medium">Home</h1>
                                <p className="mt-1 text-sm text-[#7a746f]">
                                    {currentWorkspace?.name ?? 'No workspace selected'} · {projectCount} projects · {canvasCount} canvases
                                </p>
                            </div>
                            <a
                                href="#new-canvas"
                                className="inline-flex items-center gap-2 rounded-xl bg-[#2563ff] px-5 py-3 text-sm font-medium text-white shadow-sm transition hover:bg-[#164ff0]"
                            >
                                <Plus className="size-5" />
                                New canvas
                            </a>
                        </div>

                        <section className="mt-14">
                            <div className="flex items-center gap-2 text-sm font-semibold tracking-wide text-[#6f6964] uppercase">
                                <span className="text-[#9a948e]">▾</span>
                                Canvases ({allCanvases.length})
                            </div>

                            {allCanvases.length === 0 ? (
                                <div className="mt-8 rounded-3xl border border-dashed border-[#d7d2ce] bg-[#fbfaf9] p-12 text-center">
                                    <div className="mx-auto grid size-12 place-items-center rounded-xl border-2 border-dashed border-[#b8b2ac] text-[#8c8782]">
                                        <Inbox className="size-6" />
                                    </div>
                                    <h2 className="mt-5 text-lg font-medium">No canvases yet</h2>
                                    <p className="mt-2 text-sm text-[#6f6964]">Create a website canvas from any safe public URL.</p>
                                </div>
                            ) : (
                                <div className="mt-7 grid gap-x-8 gap-y-10 sm:grid-cols-2 xl:grid-cols-3">
                                    {allCanvases.map((canvas) => (
                                        <CanvasCard key={canvas.id} canvas={canvas} />
                                    ))}
                                </div>
                            )}
                        </section>

                        <section className="mt-16 grid gap-8 xl:grid-cols-[minmax(0,1fr)_380px]">
                            <div>
                                <div className="flex items-center justify-between gap-4">
                                    <h2 className="text-xl font-medium">Projects</h2>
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

                                <div className="mt-5 grid gap-5">
                                    {projects.map((project) => (
                                        <ProjectPanel key={project.id} project={project} />
                                    ))}
                                </div>
                            </div>

                            <div className="grid content-start gap-6">
                                <NewProjectCard currentWorkspaceId={currentWorkspace?.id} canCreateProjects={canCreateProjects} />
                                {projects[0] && <NewCanvasCard project={projects[0]} />}
                            </div>
                        </section>
                    </div>
                </main>
            </div>
        </div>
    );
}

function SidebarItem({
    icon: Icon,
    label,
    href,
    badge = 0,
    active = false,
}: {
    icon: typeof Home;
    label: string;
    href: string;
    badge?: number;
    active?: boolean;
}) {
    return (
        <Link href={href} className={`flex items-center gap-3 rounded-lg px-4 py-3 ${active ? 'bg-[#e9e7e5]' : 'text-[#4b4642] hover:bg-white'}`}>
            <Icon className="size-5" />
            <span>{label}</span>
            {badge > 0 && <span className="ml-auto rounded-full bg-[#2563ff] px-2 py-0.5 text-xs font-semibold text-white">{badge}</span>}
        </Link>
    );
}

function CanvasCard({
    canvas,
}: {
    canvas: Canvas & {
        projectName: string;
        projectColor: string | null;
        projectArchived: boolean;
    };
}) {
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
        <article className="group max-w-[360px]">
            <Link href={route('canvases.review', canvas.id)} className="block overflow-hidden rounded-sm bg-[#eeecea] p-4 transition hover:shadow-lg">
                <div className="overflow-hidden rounded-sm bg-white shadow-sm">
                    <div className="h-44 bg-gradient-to-br from-[#e7f0ff] via-white to-[#f5efe8] p-5">
                        <div className="flex items-center justify-between text-[10px] font-semibold tracking-wide text-[#8c8782] uppercase">
                            <span>{hostFromUrl(canvas.normalizedUrl)}</span>
                            <span className="rounded-full bg-[#ff4b55] px-2 py-1 text-white">Review</span>
                        </div>
                        <div className="mt-8 rounded-2xl bg-[#2563ff] p-5 text-white shadow-md">
                            <div className="text-xs opacity-80">Website canvas</div>
                            <div className="mt-2 line-clamp-2 text-xl font-semibold">{canvas.title}</div>
                        </div>
                        <div className="mt-5 h-10 rounded-xl bg-white/80 shadow-sm" />
                    </div>
                </div>
            </Link>
            <div className="mt-4 flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <Link href={route('canvases.review', canvas.id)} className="line-clamp-1 text-[15px] font-medium hover:underline">
                        {canvas.title}
                    </Link>
                    <div className="mt-1 flex items-center gap-2 text-sm text-[#7a746f]">
                        <span>{canvas.projectName}</span>
                        <span>·</span>
                        <span>Website</span>
                        <span>·</span>
                        <span>0</span>
                    </div>
                </div>
                {isArchived ? (
                    <Button type="button" variant="outline" size="sm" onClick={restoreCanvas} disabled={processing || !canvas.canRestore}>
                        <RotateCcw className="size-4" />
                    </Button>
                ) : (
                    <Button type="button" variant="ghost" size="sm" onClick={archiveCanvas} disabled={processing || !canvas.canArchive}>
                        <Archive className="size-4" />
                    </Button>
                )}
            </div>
        </article>
    );
}

function ProjectPanel({ project }: { project: Project }) {
    const { workspaceMembers = [] } = usePage<SharedData>().props;
    const { data, setData, patch, post, processing, errors } = useForm<ProjectForm>({
        name: project.name,
        description: project.description ?? '',
        color: project.color ?? '#2563ff',
        visibility: project.visibility,
        member_ids: project.members?.map((m) => m.id) ?? [],
    });
    const isArchived = project.archivedAt !== null;

    const updateProject: FormEventHandler = (event) => {
        event.preventDefault();

        patch(route('projects.update', project.id), {
            preserveScroll: true,
        });
    };

    return (
        <section id={`project-${project.id}`} className="rounded-2xl border border-[#e4e0dc] bg-white p-5">
            <div className="flex items-center justify-between gap-4">
                <div className="flex items-center gap-3">
                    <span className="size-3 rounded-full" style={{ backgroundColor: project.color ?? '#2563ff' }} />
                    <div>
                        <h3 className="font-medium">{project.name}</h3>
                        <p className="text-xs tracking-wide text-[#7a746f] uppercase">
                            {project.visibility} · {project.canvasCount} {project.canvasCount === 1 ? 'canvas' : 'canvases'}
                        </p>
                    </div>
                </div>

                {isArchived ? (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => post(route('projects.restore', project.id), { preserveScroll: true })}
                        disabled={processing || !project.canRestore}
                    >
                        <RotateCcw className="size-4" />
                        Restore
                    </Button>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => post(route('projects.archive', project.id), { preserveScroll: true })}
                        disabled={processing || !project.canArchive}
                    >
                        <Archive className="size-4" />
                        Archive
                    </Button>
                )}
            </div>

            <form className="mt-5 grid gap-3 md:grid-cols-[1fr_1fr_auto]" onSubmit={updateProject}>
                <div>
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
                <div>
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
                <div>
                    <Label htmlFor={`project-${project.id}-color`}>Color</Label>
                    <Input
                        id={`project-${project.id}-color`}
                        type="color"
                        value={data.color}
                        onChange={(event) => setData('color', event.target.value)}
                        disabled={processing || !project.canUpdate || isArchived}
                        className="h-10 w-20 p-1"
                    />
                    <InputError message={errors.color as string} />
                </div>
                <div className="md:col-span-3">
                    <Label>Visibility</Label>
                    <div className="mt-2 flex gap-4">
                        <label className="flex items-center gap-2">
                            <input
                                type="radio"
                                name={`project-${project.id}-visibility`}
                                value="workspace"
                                checked={data.visibility === 'workspace'}
                                onChange={(e) => setData('visibility', e.target.value)}
                                disabled={processing || !project.canUpdate || isArchived}
                            />
                            <span className="text-sm">Workspace (All members)</span>
                        </label>
                        <label className="flex items-center gap-2">
                            <input
                                type="radio"
                                name={`project-${project.id}-visibility`}
                                value="restricted"
                                checked={data.visibility === 'restricted'}
                                onChange={(e) => setData('visibility', e.target.value)}
                                disabled={processing || !project.canUpdate || isArchived}
                            />
                            <span className="text-sm">Restricted (Specific members)</span>
                        </label>
                    </div>
                </div>
                {data.visibility === 'restricted' && (
                    <div className="mt-2 md:col-span-3">
                        <Label>Select Members</Label>
                        <div className="mt-2 grid max-h-40 grid-cols-2 gap-2 overflow-y-auto rounded-md border border-[#e4e0dc] p-2">
                            {workspaceMembers.map((member) => (
                                <label key={member.id} className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={data.member_ids.includes(member.id)}
                                        onChange={(e) => {
                                            if (e.target.checked) {
                                                setData('member_ids', [...data.member_ids, member.id]);
                                            } else {
                                                setData(
                                                    'member_ids',
                                                    data.member_ids.filter((id) => id !== member.id),
                                                );
                                            }
                                        }}
                                        disabled={processing || !project.canUpdate || isArchived}
                                    />
                                    <span>{member.name}</span>
                                </label>
                            ))}
                        </div>
                    </div>
                )}
                <div className="md:col-span-3">
                    <Button type="submit" variant="secondary" disabled={processing || !project.canUpdate || isArchived}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Save project
                    </Button>
                </div>
            </form>
        </section>
    );
}

function NewProjectCard({ currentWorkspaceId, canCreateProjects }: { currentWorkspaceId?: string; canCreateProjects: boolean }) {
    const { workspaceMembers = [] } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors, reset } = useForm<ProjectForm>({
        name: '',
        description: '',
        color: '#2563ff',
        visibility: 'workspace',
        member_ids: [],
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (!currentWorkspaceId) {
            return;
        }

        post(route('workspaces.projects.store', currentWorkspaceId), {
            preserveScroll: true,
            onSuccess: () => reset('name', 'description'),
        });
    };

    return (
        <form id="new-project" className="rounded-2xl border border-[#e4e0dc] bg-[#fbfaf9] p-5" onSubmit={submit}>
            <h2 className="text-lg font-medium">New project</h2>
            <p className="mt-1 text-sm text-[#7a746f]">Group canvases by client, campaign, or product.</p>

            <div className="mt-5 grid gap-4">
                <div>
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
                <div>
                    <Label htmlFor="project-description">Description</Label>
                    <Input
                        id="project-description"
                        value={data.description}
                        onChange={(event) => setData('description', event.target.value)}
                        disabled={processing || !canCreateProjects}
                        placeholder="Optional context"
                    />
                    <InputError message={errors.description as string} />
                </div>
                <div>
                    <Label>Visibility</Label>
                    <div className="mt-2 flex flex-col gap-2">
                        <label className="flex items-center gap-2">
                            <input
                                type="radio"
                                name="new-project-visibility"
                                value="workspace"
                                checked={data.visibility === 'workspace'}
                                onChange={(e) => setData('visibility', e.target.value)}
                                disabled={processing || !canCreateProjects}
                            />
                            <span className="text-sm">Workspace (All members)</span>
                        </label>
                        <label className="flex items-center gap-2">
                            <input
                                type="radio"
                                name="new-project-visibility"
                                value="restricted"
                                checked={data.visibility === 'restricted'}
                                onChange={(e) => setData('visibility', e.target.value)}
                                disabled={processing || !canCreateProjects}
                            />
                            <span className="text-sm">Restricted (Specific members)</span>
                        </label>
                    </div>
                </div>
                {data.visibility === 'restricted' && (
                    <div>
                        <Label>Select Members</Label>
                        <div className="mt-2 grid max-h-40 grid-cols-1 gap-2 overflow-y-auto rounded-md border border-[#e4e0dc] p-2 sm:grid-cols-2">
                            {workspaceMembers.map((member) => (
                                <label key={member.id} className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={data.member_ids.includes(member.id)}
                                        onChange={(e) => {
                                            if (e.target.checked) {
                                                setData('member_ids', [...data.member_ids, member.id]);
                                            } else {
                                                setData(
                                                    'member_ids',
                                                    data.member_ids.filter((id) => id !== member.id),
                                                );
                                            }
                                        }}
                                        disabled={processing || !canCreateProjects}
                                    />
                                    <span className="truncate">{member.name}</span>
                                </label>
                            ))}
                        </div>
                    </div>
                )}
                <Button type="submit" disabled={processing || !canCreateProjects || !currentWorkspaceId}>
                    {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Plus className="size-4" />}
                    Create project
                </Button>
            </div>
        </form>
    );
}

function NewCanvasCard({ project }: { project: Project }) {
    const { data, setData, post, processing, errors, reset } = useForm<CanvasForm>({
        title: '',
        source_url: '',
    });
    const disabled = processing || !project.canCreateCanvas || project.archivedAt !== null;

    const createCanvas: FormEventHandler = (event) => {
        event.preventDefault();

        post(route('projects.canvases.store', project.id), {
            preserveScroll: true,
            onSuccess: () => reset('title', 'source_url'),
        });
    };

    return (
        <form id="new-canvas" className="rounded-2xl border border-[#e4e0dc] bg-white p-5 shadow-sm" onSubmit={createCanvas}>
            <h2 className="text-lg font-medium">New canvas</h2>
            <p className="mt-1 text-sm text-[#7a746f]">Create the next website review in {project.name}.</p>

            <div className="mt-5 grid gap-4">
                <div>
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
                <div>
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
                <Button type="submit" disabled={disabled}>
                    {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Plus className="size-4" />}
                    Create canvas
                </Button>
            </div>
        </form>
    );
}

function hostFromUrl(url: string) {
    try {
        return new URL(url).host;
    } catch {
        return url;
    }
}

function initials(name: string) {
    return name
        .split(' ')
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}
