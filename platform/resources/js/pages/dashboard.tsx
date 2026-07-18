import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, Plus } from 'lucide-react';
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

export default function Dashboard() {
    const { currentWorkspace, projects = [], projectCount = 0, canCreateProjects = false } = usePage<SharedData>().props;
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
                        <div className="mt-2 text-lg font-semibold">Coming in Phase 2</div>
                        <div className="text-muted-foreground mt-1 text-sm">Website review canvases start after projects are in place.</div>
                    </div>
                </div>

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                    <div className="border-sidebar-border/70 dark:border-sidebar-border min-h-64 rounded-lg border p-6">
                        <div className="flex items-start justify-between gap-4">
                            <div>
                                <h2 className="text-lg font-semibold">Projects</h2>
                                <p className="text-muted-foreground mt-1 text-sm">Create client or internal website review areas.</p>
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
                                    <div key={project.id} className="border-sidebar-border/70 rounded-md border p-4">
                                        <div className="flex items-center gap-3">
                                            <span
                                                className="h-3 w-3 rounded-full"
                                                style={{ backgroundColor: project.color ?? '#4f46e5' }}
                                                aria-hidden="true"
                                            />
                                            <div className="min-w-0">
                                                <div className="truncate font-medium">{project.name}</div>
                                                <div className="text-muted-foreground mt-1 text-xs tracking-wide uppercase">{project.visibility}</div>
                                            </div>
                                        </div>
                                        {project.description && <p className="text-muted-foreground mt-3 text-sm">{project.description}</p>}
                                    </div>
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
