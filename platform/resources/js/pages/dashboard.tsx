import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { CanvasCard } from '@/components/canvas-card';
import { NewCanvasDialog } from '@/components/new-canvas-dialog';
import { Head, router, usePage } from '@inertiajs/react';
import { ChevronDown, Globe, HelpCircle, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';

export default function Dashboard() {
    const { projects = [], canvasFilter = 'active' } = usePage<{
        projects: Array<{
            id: string;
            name: string;
            color: string | null;
            archivedAt: string | null;
            canCreateCanvas: boolean;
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
        canvasFilter: string;
    }>().props;
    const canvases = projects.flatMap((project) =>
        project.canvases.map((canvas) => ({
            ...canvas,
            projectId: project.id,
            projectName: project.name,
            projectColor: project.color,
            source_url: canvas.normalizedUrl,
            domain: new URL(canvas.normalizedUrl).hostname,
            commentsCount: 0,
            createdAt: canvas.createdAt ?? '',
        })),
    );
    const [isCanvasesExpanded, setIsCanvasesExpanded] = useState(true);
    const [isNewCanvasOpen, setIsNewCanvasOpen] = useState(false);

    // Smart auto-refresh polling for pending thumbnails
    useEffect(() => {
        const hasPendingThumbnails = canvases.some((canvas) => !canvas.thumbnailUrl);
        if (!hasPendingThumbnails) return;

        const interval = setInterval(() => {
            router.reload({ only: ['projects'] });
        }, 2000);

        return () => clearInterval(interval);
    }, [canvases]);

    return (
        <AppSidebarShell activePage="home" projects={projects}>
            <Head title="Home" />

            <div className="px-6 py-10 lg:px-12">
                {/* Page header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <h1 className="text-[24px] font-semibold tracking-tight text-[#111]">Home</h1>
                    <div className="flex items-center gap-4">
                        {/* Mock quota reached UI */}
                        {false && (
                            <div className="flex items-center gap-2 text-[13px]">
                                <span className="text-[#8c8782]">No canvases left.</span>
                                <a href="#" className="font-medium text-[#2563ff] hover:underline">
                                    Upgrade
                                </a>
                            </div>
                        )}
                        <button
                            type="button"
                            id="new-canvas-btn"
                            onClick={() => setIsNewCanvasOpen(true)}
                            className="inline-flex items-center justify-center gap-2 rounded-lg bg-[#2563ff] px-4 py-2.5 text-[14px] font-medium text-white shadow-sm transition hover:bg-[#164ff0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:ring-offset-2 sm:w-auto"
                        >
                            <Plus className="size-4" strokeWidth={2.5} />
                            New canvas
                        </button>
                    </div>
                </div>

                {/* Canvas section */}
                <section className="mt-12" aria-label="Your canvases">
                    <button
                        onClick={() => setIsCanvasesExpanded(!isCanvasesExpanded)}
                        className="group flex items-center gap-2 rounded text-[12px] font-bold tracking-[0.08em] text-[#8c8782] uppercase transition-colors hover:text-[#111] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff]"
                        aria-expanded={isCanvasesExpanded}
                    >
                        <ChevronDown
                            className="size-3.5 transition-transform group-hover:text-[#111]"
                            style={{ transform: isCanvasesExpanded ? 'rotate(0deg)' : 'rotate(-90deg)' }}
                        />
                        CANVASES ({canvases.length})
                    </button>

                    {isCanvasesExpanded && (
                        <>
                            {canvases.length === 0 ? (
                                <EmptyCanvasState onNewCanvas={() => setIsNewCanvasOpen(true)} />
                            ) : (
                                <div
                                    className="mt-5 grid gap-x-4"
                                    style={{
                                        gridTemplateColumns: 'repeat(auto-fill, minmax(260px, 1fr))',
                                    }}
                                >
                                    {canvases.map((canvas) => (
                                        <CanvasCard
                                            key={canvas.id}
                                            canvas={canvas}
                                            onOpen={(c) => router.visit(route('canvases.review', c.id))}
                                            onCopyLink={(c) => console.log('Copy link:', c.id)}
                                            onShare={(c) => console.log('Share canvas:', c.id)}
                                            onDuplicate={(c) => console.log('Duplicate canvas:', c.id)}
                                            onSettings={(c) => console.log('Settings:', c.id)}
                                            onMove={(c) => console.log('Move canvas:', c.id)}
                                            onArchive={(c) => console.log('Archive canvas:', c.id)}
                                            onDelete={(c) => console.log('Delete canvas:', c.id)}
                                        />
                                    ))}
                                </div>
                            )}
                        </>
                    )}
                </section>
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
