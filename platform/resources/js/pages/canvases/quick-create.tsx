import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, ExternalLink, Globe } from 'lucide-react';
import { type FormEventHandler } from 'react';

type ExistingCanvas = { id: string; title: string; project: string | null; createdAt: string | null };
type ProjectOption = { id: string; name: string; archivedAt: string | null };

function hostOf(url: string): string {
    try {
        return new URL(url).host;
    } catch {
        return url;
    }
}

/** Quick create: confirm making a canvas for an address that came from the bookmarklet or a typed /on link. */
export default function QuickCreate() {
    const {
        requestedUrl,
        normalizedUrl,
        error,
        canCreate,
        existing,
        projects = [],
    } = usePage<{
        requestedUrl: string;
        normalizedUrl: string | null;
        error: string | null;
        canCreate: boolean;
        existing: ExistingCanvas[];
        projects: ProjectOption[];
    }>().props;
    const activeProjects = projects.filter((project) => !project.archivedAt);
    const form = useForm({ source_url: normalizedUrl ?? requestedUrl, title: '', project_id: '' });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        form.post(route('quick-create.store'));
    };

    return (
        <AppSidebarShell projects={projects as never}>
            <Head title="New canvas from link" />
            <main className="mx-auto w-full max-w-[560px] px-4 py-10">
                <h1 className="text-[18px] font-semibold text-[#111]">New canvas from link</h1>

                <div className="mt-4 flex items-center gap-3 rounded-lg border border-[#e7e4e0] bg-white p-4">
                    <Globe className="size-5 shrink-0 text-[#0F766E]" aria-hidden="true" />
                    <div className="min-w-0">
                        <p className="truncate text-[14px] font-medium text-[#111]">{hostOf(normalizedUrl ?? requestedUrl) || 'No address'}</p>
                        <p className="truncate text-[12px] text-[#6b6661]" title={normalizedUrl ?? requestedUrl}>
                            {normalizedUrl ?? (requestedUrl || 'Add ?url= followed by the website address.')}
                        </p>
                    </div>
                </div>

                {error ? (
                    <div role="alert" className="mt-4 flex gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-[13px] text-amber-950">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <div>
                            <p className="font-medium">{error}</p>
                            <p className="mt-1">
                                For private, intranet or local sites, use the CanvasCue browser extension instead. It reviews the page in your own
                                browser.
                            </p>
                            <Link href={route('dashboard')} className="mt-2 inline-block font-medium text-[#0F766E] hover:underline">
                                Back to Home
                            </Link>
                        </div>
                    </div>
                ) : (
                    <>
                        {existing.length > 0 && (
                            <section aria-labelledby="existing-heading" className="mt-6">
                                <h2 id="existing-heading" className="text-[13px] font-semibold text-[#242424]">
                                    Already in your workspace
                                </h2>
                                <ul className="mt-2 divide-y rounded-lg border border-[#e7e4e0] bg-white" data-testid="existing-canvases">
                                    {existing.map((canvas) => (
                                        <li key={canvas.id} className="flex items-center justify-between gap-3 px-4 py-2.5 text-[13px]">
                                            <span className="min-w-0">
                                                <span className="block truncate font-medium text-[#111]">{canvas.title}</span>
                                                <span className="text-[#6b6661]">
                                                    {canvas.project ?? 'No project'}
                                                    {canvas.createdAt ? ` · ${new Date(canvas.createdAt).toLocaleDateString()}` : ''}
                                                </span>
                                            </span>
                                            <a
                                                href={route('canvases.review', canvas.id)}
                                                className="inline-flex shrink-0 items-center gap-1 font-medium text-[#0F766E] hover:underline"
                                            >
                                                Open <ExternalLink className="size-3.5" aria-hidden="true" />
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}

                        {canCreate ? (
                            <form onSubmit={submit} className="mt-6 grid gap-4 rounded-lg border border-[#e7e4e0] bg-white p-4">
                                <h2 className="text-[13px] font-semibold text-[#242424]">
                                    {existing.length > 0 ? 'Or create a new canvas' : 'Create a canvas'}
                                </h2>
                                <label className="grid gap-1 text-[13px] font-medium text-[#242424]">
                                    Canvas name <span className="font-normal text-[#6b6661]">(optional)</span>
                                    <input
                                        value={form.data.title}
                                        maxLength={160}
                                        onChange={(event) => form.setData('title', event.target.value)}
                                        placeholder={hostOf(normalizedUrl ?? requestedUrl)}
                                        className="h-9 rounded-md border border-[#c9c5c0] px-2.5 text-[14px] font-normal"
                                    />
                                </label>
                                <label className="grid gap-1 text-[13px] font-medium text-[#242424]">
                                    Project
                                    <select
                                        value={form.data.project_id}
                                        onChange={(event) => form.setData('project_id', event.target.value)}
                                        className="h-9 rounded-md border border-[#c9c5c0] bg-white px-2 text-[14px] font-normal"
                                    >
                                        <option value="">No project</option>
                                        {activeProjects.map((project) => (
                                            <option key={project.id} value={project.id}>
                                                {project.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                {(form.errors.source_url || form.errors.project_id || form.errors.title) && (
                                    <p role="alert" className="text-[13px] text-red-600">
                                        {form.errors.source_url || form.errors.project_id || form.errors.title}
                                    </p>
                                )}
                                <div className="flex justify-end gap-2">
                                    <Link
                                        href={route('dashboard')}
                                        className="inline-flex h-9 items-center rounded-lg px-4 text-[14px] font-medium text-[#4b4642] hover:bg-[#f0efed]"
                                    >
                                        Cancel
                                    </Link>
                                    <button
                                        type="submit"
                                        disabled={form.processing}
                                        className="inline-flex h-9 items-center rounded-lg bg-[#0F766E] px-4 text-[14px] font-medium text-white hover:bg-[#115E59] disabled:opacity-60"
                                    >
                                        {form.processing ? 'Creating…' : 'Create canvas'}
                                    </button>
                                </div>
                            </form>
                        ) : (
                            <p className="mt-6 text-[13px] text-[#6b6661]">You don't have permission to create canvases in this workspace.</p>
                        )}
                    </>
                )}
            </main>
        </AppSidebarShell>
    );
}
