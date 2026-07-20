import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { type Canvas, type Project, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Archive, Bell, ChevronDown, Download, Folder, Home, MessageSquare, MoreHorizontal, Plus, RotateCcw, Search } from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';

export default function Dashboard() {
    const {
        auth,
        projects = [],
        canvasFilter = 'active',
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

    const [isCanvasesExpanded, setIsCanvasesExpanded] = useState(true);
    const [isSidebarOpen, setIsSidebarOpen] = useState(true);

    return (
        <div className="min-h-screen bg-white text-[#262626] font-sans">
            <Head title="Home" />

            <div className={`grid min-h-screen ${isSidebarOpen ? 'lg:grid-cols-[240px_minmax(0,1fr)]' : 'lg:grid-cols-[64px_minmax(0,1fr)]'} transition-all duration-300`}>
                <aside className="flex min-h-screen flex-col border-r border-[#eaeaea] bg-white pt-6 pb-4 overflow-hidden">
                    <div className={`flex items-center ${isSidebarOpen ? 'justify-between px-5' : 'justify-center'} transition-all`}>
                        {isSidebarOpen && (
                            <Link href={route('dashboard')} className="flex items-center gap-2 overflow-hidden">
                                <AppLogoIcon className="size-6 shrink-0 text-[#111]" />
                                <span className="text-xl font-bold tracking-tight text-[#111] whitespace-nowrap">CanvasCue</span>
                            </Link>
                        )}
                        <button
                            type="button"
                            onClick={() => setIsSidebarOpen(!isSidebarOpen)}
                            className="grid size-7 shrink-0 place-items-center rounded-md border border-[#e2e2e2] bg-white text-[#888] hover:bg-gray-50"
                            aria-label="Toggle sidebar"
                        >
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="9" y1="3" x2="9" y2="21"></line></svg>
                        </button>
                    </div>

                    <nav className={`mt-6 grid gap-0.5 text-[14px] font-medium text-[#4b4b4b] ${isSidebarOpen ? 'px-3' : 'px-2'}`}>
                        <SidebarItem icon={Home} label="Home" href={route('dashboard')} active isSidebarOpen={isSidebarOpen} />
                        <SidebarItem icon={Bell} label="New activity" href={route('notifications.index')} badge={unreadNotificationCount} isSidebarOpen={isSidebarOpen} />
                        <SidebarItem icon={Archive} label="Archive" href={route('dashboard', { canvas_filter: 'archived' })} isSidebarOpen={isSidebarOpen} />
                        <SidebarItem icon={Search} label="Search" href={route('dashboard')} isSidebarOpen={isSidebarOpen} />
                    </nav>

                    {isSidebarOpen && (
                        <div className="mt-8 px-5">
                            <div className="flex items-center justify-between text-[11px] font-bold tracking-widest text-[#888] uppercase">
                                <span>Projects</span>
                                <button className="grid size-5 place-items-center text-[#888] hover:text-black" aria-label="Create project">
                                    <Plus className="size-3.5" />
                                </button>
                            </div>

                            <div className="mt-3 grid gap-0.5 -mx-2">
                                {projects.map((project) => (
                                    <a
                                        key={project.id}
                                        href={`#project-${project.id}`}
                                        className="flex items-center gap-2.5 rounded-md px-2 py-1.5 text-[14px] font-medium text-[#4b4b4b] hover:bg-[#f4f4f4]"
                                    >
                                        <Folder className="size-4 shrink-0 text-[#888]" strokeWidth={2} />
                                        <span className="truncate">{project.name} <span className="text-[#888] font-normal">({project.canvasCount})</span></span>
                                    </a>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className={`mt-auto pt-8 ${isSidebarOpen ? 'px-5' : 'px-2 flex justify-center'}`}>
                        <div className={`flex items-center gap-3 border-t border-[#eaeaea] pt-4 cursor-pointer hover:opacity-80 ${!isSidebarOpen && 'border-t-0'}`}>
                            <div className="grid size-9 shrink-0 place-items-center rounded-full bg-[#2563ff] text-sm font-semibold text-white">
                                {initials(auth.user.name)}
                            </div>
                            {isSidebarOpen && (
                                <>
                                    <div className="min-w-0 flex-1">
                                        <div className="truncate text-[14px] font-medium leading-snug">{auth.user.name}</div>
                                        <div className="truncate text-[12px] text-[#888] leading-snug">{auth.user.email}</div>
                                    </div>
                                    <ChevronDown className="size-4 shrink-0 text-[#888]" />
                                </>
                            )}
                        </div>
                    </div>
                </aside>

                <main className="min-w-0 bg-white relative w-full flex-1 max-w-full pt-2 pb-6 sm:pt-6 overflow-y-auto overflow-hidden">
                    <div className="mx-auto container px-4 sm:px-10 lg:px-12">
                        <div className="flex items-center justify-between gap-6">
                            <h1 className="text-[22px] font-semibold text-[#111]">Home</h1>
                            
                            <form onSubmit={(e) => {
                                e.preventDefault();
                                // Normally this would open a modal or direct to project 1
                                if (projects[0]) {
                                    useForm({ title: '', source_url: 'https://example.com' }).post(route('projects.canvases.store', projects[0].id));
                                }
                            }}>
                                <button
                                    type="submit"
                                    className="inline-flex items-center gap-2 rounded-md bg-[#2563ff] px-4 py-2 text-[14px] font-medium text-white shadow-sm transition hover:bg-[#164ff0]"
                                >
                                    <Plus className="size-4" strokeWidth={2.5} />
                                    New canvas
                                </button>
                            </form>
                        </div>

                        <section className="mt-12">
                            <button 
                                onClick={() => setIsCanvasesExpanded(!isCanvasesExpanded)}
                                className="flex items-center gap-1.5 text-[11px] font-bold tracking-widest text-[#888] uppercase hover:text-black"
                            >
                                <span className="transform transition-transform text-[14px] leading-none" style={{ transform: isCanvasesExpanded ? 'rotate(0deg)' : 'rotate(-90deg)' }}>▾</span>
                                Canvases
                            </button>

                            {isCanvasesExpanded && (
                                <>
                                    {allCanvases.length === 0 ? (
                                        <div className="mt-6 text-[14px] text-[#888]">
                                            No canvases found. Create a new canvas to get started.
                                        </div>
                                    ) : (
                                        <div className="mt-6 grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                                            {allCanvases.map((canvas) => (
                                                <CanvasCard key={canvas.id} canvas={canvas} />
                                            ))}
                                        </div>
                                    )}
                                </>
                            )}
                        </section>
                    </div>

                    {/* Floating chat icon bottom right */}
                    <button className="absolute bottom-8 right-8 grid size-12 place-items-center rounded-full bg-[#2563ff] text-white shadow-lg hover:bg-[#164ff0]">
                        <MessageSquare className="size-5" fill="currentColor" />
                    </button>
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
    isSidebarOpen = true,
}: {
    icon: typeof Home;
    label: string;
    href: string;
    badge?: number;
    active?: boolean;
    isSidebarOpen?: boolean;
}) {
    return (
        <Link href={href} className={`flex items-center gap-3 rounded-md px-2.5 py-2 ${active ? 'bg-[#f4f4f4] text-black font-semibold' : 'text-[#4b4b4b] hover:bg-[#f4f4f4]'} ${!isSidebarOpen && 'justify-center'}`} title={!isSidebarOpen ? label : undefined}>
            <Icon className={`size-4.5 shrink-0 ${active ? 'text-black' : 'text-[#888]'}`} strokeWidth={active ? 2.5 : 2} />
            {isSidebarOpen && <span>{label}</span>}
            {isSidebarOpen && badge > 0 && <span className="ml-auto rounded-full bg-[#ff4b55] px-1.5 py-0.5 text-[10px] font-bold text-white">{badge}</span>}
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
        versionsCount: number;
    };
}) {
    const { post, processing } = useForm({});
    const isArchived = canvas.archivedAt !== null;

    const archiveCanvas = () => {
        post(route('canvases.archive', canvas.id), { preserveScroll: true });
    };

    const restoreCanvas = () => {
        post(route('canvases.restore', canvas.id), { preserveScroll: true });
    };

    // Format date like "Jul 19"
    const date = new Date(canvas.createdAt).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });

    return (
        <article className="group relative flex flex-col">
            <Link href={route('canvases.review', canvas.id)} className="block aspect-[4/3] w-full overflow-hidden rounded-md bg-[#f4f4f4] border border-[#eaeaea] transition hover:shadow-md relative">
                {/* Simulated Thumbnail */}
                <div className="absolute inset-x-2 top-2 bottom-0 rounded-t-md bg-white border border-[#eaeaea] border-b-0 shadow-sm overflow-hidden flex flex-col">
                    <div className="h-4 bg-[#f4f4f4] border-b border-[#eaeaea] flex items-center px-2 gap-1">
                        <div className="size-1.5 rounded-full bg-[#ff5f56]"></div>
                        <div className="size-1.5 rounded-full bg-[#ffbd2e]"></div>
                        <div className="size-1.5 rounded-full bg-[#27c93f]"></div>
                    </div>
                    <div className="flex-1 bg-cover bg-center bg-no-repeat" style={{ backgroundImage: `url('https://picsum.photos/seed/${canvas.id}/400/300')` }}>
                        <div className="w-full h-full bg-black/10 flex items-center justify-center p-4">
                            <span className="text-white font-bold text-lg drop-shadow-md text-center leading-tight line-clamp-3">{canvas.title}</span>
                        </div>
                    </div>
                </div>
            </Link>

            <div className="mt-3 flex items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                    <Link href={route('canvases.review', canvas.id)} className="block truncate text-[14px] font-medium text-[#111] hover:underline">
                        {canvas.title}
                    </Link>
                    <div className="mt-0.5 flex items-center gap-1.5 text-[12px] text-[#888]">
                        <span>{date}</span>
                        <span>·</span>
                        <span>Website</span>
                        <span>·</span>
                        <div className="flex items-center gap-0.5">
                            <MessageSquare className="size-3" />
                            <span>0</span>
                        </div>
                    </div>
                </div>

                {!isArchived && (
                    <div className="opacity-0 group-hover:opacity-100 transition-opacity">
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button type="button" className="grid size-6 place-items-center rounded-sm text-[#888] hover:bg-[#f4f4f4] hover:text-black">
                                    <MoreHorizontal className="size-4" />
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem asChild>
                                    <a href={route('canvases.export.csv', canvas.id)} className="w-full cursor-pointer">
                                        <Download className="mr-2 size-4" />
                                        Export CSV
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuItem asChild>
                                    <a href={route('canvases.export.pdf', canvas.id)} className="w-full cursor-pointer">
                                        <Download className="mr-2 size-4" />
                                        Export PDF
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                    onSelect={archiveCanvas}
                                    disabled={processing || !canvas.canArchive}
                                    className="text-red-600 focus:bg-red-50 focus:text-red-700"
                                >
                                    <Archive className="mr-2 size-4" />
                                    Archive canvas
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                )}
            </div>
        </article>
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

