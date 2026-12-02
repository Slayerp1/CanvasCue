import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { ShareModal } from '@/components/share-modal';
import { Button } from '@/components/ui/button';
import { type BreadcrumbItem, type CanvasDetail } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

interface CanvasShowProps {
    canvas: CanvasDetail;
}

export default function CanvasShow({ canvas }: CanvasShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: canvas.title,
            href: route('canvases.show', canvas.id),
        },
    ];

    const finishForm = useForm();
    const reopenForm = useForm();

    const isFinished = canvas.status === 'review_finished';

    return (
        <AppSidebarShell activePage="home">
            <Head title={canvas.title} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-1">
                        <p className="text-muted-foreground text-sm font-medium">{canvas.project?.name ?? 'No project'}</p>
                        <h1 className="text-2xl font-semibold tracking-normal">{canvas.title}</h1>
                        <p className="text-muted-foreground max-w-3xl text-sm">
                            Canvas details, sharing and preview jobs. Open the review to browse the site and leave pinned comments.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <ShareModal canvas={canvas} />
                        {isFinished ? (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    reopenForm.post(route('canvases.review.reopen', canvas.id));
                                }}
                            >
                                <Button type="submit" variant="secondary" disabled={reopenForm.processing}>
                                    Reopen review
                                </Button>
                            </form>
                        ) : (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    finishForm.post(route('canvases.review.finish', canvas.id));
                                }}
                            >
                                <Button type="submit" variant="secondary" disabled={finishForm.processing}>
                                    Finish review
                                </Button>
                            </form>
                        )}
                        <Button asChild>
                            <Link href={route('canvases.review', canvas.id)}>Open review</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('dashboard')}>Back to dashboard</Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    <div className="border-sidebar-border/70 dark:border-sidebar-border rounded-lg border p-4">
                        <div className="text-muted-foreground text-sm font-medium">Status</div>
                        <div className="mt-2 text-lg font-semibold capitalize">{canvas.status.replace('_', ' ')}</div>
                    </div>
                    <div className="border-sidebar-border/70 dark:border-sidebar-border rounded-lg border p-4">
                        <div className="text-muted-foreground text-sm font-medium">Type</div>
                        <div className="mt-2 text-lg font-semibold capitalize">{canvas.type}</div>
                    </div>
                    <div className="border-sidebar-border/70 dark:border-sidebar-border rounded-lg border p-4">
                        <div className="text-muted-foreground text-sm font-medium">Workspace</div>
                        <div className="mt-2 truncate text-lg font-semibold">{canvas.workspace.name}</div>
                    </div>
                </div>

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                    <section className="border-sidebar-border/70 dark:border-sidebar-border rounded-lg border p-6">
                        <h2 className="text-lg font-semibold">Target website</h2>
                        <div className="mt-4 grid gap-3 text-sm">
                            <div>
                                <div className="text-muted-foreground font-medium">Review address</div>
                                <div className="mt-1 break-all">{canvas.normalizedUrl}</div>
                            </div>
                            <div>
                                <div className="text-muted-foreground font-medium">Address as entered</div>
                                <div className="mt-1 break-all">{canvas.sourceUrl}</div>
                            </div>
                        </div>

                        <div className="border-sidebar-border/70 mt-6 flex flex-wrap items-center justify-between gap-3 rounded-md border p-4 text-sm">
                            <p className="text-muted-foreground">Browse this website and pin comments to the exact spot.</p>
                            <Button asChild size="sm">
                                <Link href={route('canvases.review', canvas.id)}>Open review</Link>
                            </Button>
                        </div>
                    </section>

                    <section className="border-sidebar-border/70 dark:border-sidebar-border rounded-lg border p-6">
                        <h2 className="text-lg font-semibold">Render jobs</h2>
                        {canvas.renderJobs.length === 0 ? (
                            <p className="text-muted-foreground mt-4 text-sm">No render jobs queued yet.</p>
                        ) : (
                            <div className="mt-4 grid gap-3">
                                {canvas.renderJobs.map((job) => (
                                    <div key={job.id} className="border-sidebar-border/70 rounded-md border p-3 text-sm">
                                        <div className="font-medium capitalize">{job.type}</div>
                                        <div className="text-muted-foreground mt-1 tracking-wide uppercase">{job.status}</div>
                                        {job.safeMessage && <div className="text-muted-foreground mt-2">{job.safeMessage}</div>}
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </AppSidebarShell>
    );
}
