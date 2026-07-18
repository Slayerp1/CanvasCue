import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

export default function Dashboard() {
    const { currentWorkspace } = usePage<SharedData>().props;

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
                        <div className="mt-2 text-lg font-semibold">Not created yet</div>
                        <div className="text-muted-foreground mt-1 text-sm">Project setup is the next Phase 1 slice.</div>
                    </div>
                    <div className="border-sidebar-border/70 dark:border-sidebar-border rounded-lg border p-4">
                        <div className="text-muted-foreground text-sm font-medium">Canvases</div>
                        <div className="mt-2 text-lg font-semibold">Coming in Phase 2</div>
                        <div className="text-muted-foreground mt-1 text-sm">Website review canvases start after projects are in place.</div>
                    </div>
                </div>

                <div className="border-sidebar-border/70 dark:border-sidebar-border min-h-64 rounded-lg border p-6">
                    <div className="max-w-3xl">
                        <h2 className="text-lg font-semibold">Next implementation steps</h2>
                        <div className="mt-4 grid gap-3 text-sm md:grid-cols-2">
                            <div className="border-sidebar-border/70 rounded-md border p-3">
                                <div className="font-medium">Workspace policies</div>
                                <p className="text-muted-foreground mt-1">Add explicit access checks before project and canvas data exists.</p>
                            </div>
                            <div className="border-sidebar-border/70 rounded-md border p-3">
                                <div className="font-medium">Project model</div>
                                <p className="text-muted-foreground mt-1">Create the first tenant-owned project records and dashboard flow.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
