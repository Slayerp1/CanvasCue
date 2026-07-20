import AppLogoIcon from '@/components/app-logo-icon';
import { CommandPalette } from '@/components/command-palette';
import { type Project, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Archive, Bell, ChevronDown, Folder, Home, Inbox, Plus, Search } from 'lucide-react';
import { ReactNode, useState } from 'react';

export type AppSidebarActivePage = 'home' | 'activity' | 'notifications' | 'archive' | 'project';

interface AppSidebarShellProps {
    activePage: AppSidebarActivePage;
    children: ReactNode;
    /** Optional: fill whole viewport height (default true) */
    fullHeight?: boolean;
}

export function AppSidebarShell({ activePage, children, fullHeight = true }: AppSidebarShellProps) {
    const { auth, projects = [], unreadNotificationCount = 0 } = usePage<SharedData>().props;
    const [isSidebarOpen, setIsSidebarOpen] = useState(true);
    const [commandPaletteOpen, setCommandPaletteOpen] = useState(false);

    const navItems: NavItemDef[] = [
        {
            icon: Home,
            label: 'Home',
            id: 'home',
            href: route('dashboard'),
        },
        {
            icon: Bell,
            label: 'New activity',
            id: 'activity',
            href: route('activity'),
            badge: unreadNotificationCount,
        },
        {
            icon: Archive,
            label: 'Archive',
            id: 'archive',
            href: route('dashboard', { canvas_filter: 'archived' }),
        },
    ];

    return (
        <div className={`flex bg-white font-sans text-[#262626] ${fullHeight ? 'min-h-screen' : ''}`}>
            {/* Sidebar */}
            <aside
                className={`flex shrink-0 flex-col border-r border-[#dedbd8] bg-[#f7f6f5] transition-all duration-300 ${
                    isSidebarOpen ? 'w-[300px]' : 'w-[64px]'
                } ${fullHeight ? 'min-h-screen' : 'self-stretch'}`}
            >
                {/* Header */}
                <div className={`flex items-center py-5 ${isSidebarOpen ? 'justify-between px-5' : 'justify-center'}`}>
                    {isSidebarOpen && (
                        <Link href={route('dashboard')} className="flex items-center gap-2.5 overflow-hidden">
                            <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-white shadow-sm">
                                <AppLogoIcon className="size-5" />
                            </span>
                            <span className="text-[18px] font-semibold tracking-tight whitespace-nowrap text-[#111]">CanvasCue</span>
                        </Link>
                    )}
                    <button
                        type="button"
                        onClick={() => setIsSidebarOpen((v) => !v)}
                        className="grid size-8 shrink-0 place-items-center rounded-md border border-[#d7d2ce] bg-white text-[#6f6964] transition-colors hover:bg-[#f0efed]"
                        aria-label={isSidebarOpen ? 'Collapse sidebar' : 'Expand sidebar'}
                    >
                        <svg
                            width="14"
                            height="14"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="2"
                            strokeLinecap="round"
                            strokeLinejoin="round"
                        >
                            <rect x="3" y="3" width="18" height="18" rx="2" ry="2" />
                            <line x1="9" y1="3" x2="9" y2="21" />
                        </svg>
                    </button>
                </div>

                {/* Main Nav */}
                <nav className={`mt-2 grid gap-0.5 text-[15px] ${isSidebarOpen ? 'px-3' : 'px-2'}`} aria-label="Main navigation">
                    {navItems.map((item) => (
                        <SidebarNavItem
                            key={item.id}
                            icon={item.icon}
                            label={item.label}
                            href={item.href}
                            badge={item.badge}
                            active={activePage === item.id}
                            isSidebarOpen={isSidebarOpen}
                        />
                    ))}
                    {/* Search — opens command palette */}
                    <button
                        type="button"
                        onClick={() => setCommandPaletteOpen(true)}
                        className={`flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-[#4b4642] transition-colors hover:bg-white ${!isSidebarOpen ? 'justify-center' : ''}`}
                        title={!isSidebarOpen ? 'Search (⌘K)' : undefined}
                        aria-label="Open search"
                    >
                        <Search className="size-5 shrink-0" />
                        {isSidebarOpen && (
                            <>
                                <span>Search</span>
                                <span className="ml-auto rounded border border-[#d7d2ce] bg-white px-1.5 py-0.5 font-mono text-xs leading-none text-[#9c9690]">
                                    ⌘K
                                </span>
                            </>
                        )}
                    </button>
                </nav>

                {/* Projects */}
                {isSidebarOpen && (
                    <div className="mt-8 flex-1 overflow-y-auto px-5">
                        <div className="flex items-center justify-between text-[11px] font-bold tracking-widest text-[#8c8782] uppercase">
                            <span>Projects</span>
                            <Link
                                href={route('dashboard') + '#new-project'}
                                className="grid size-6 place-items-center rounded-md transition-colors hover:bg-white"
                                aria-label="Create project"
                            >
                                <Plus className="size-3.5" />
                            </Link>
                        </div>

                        {projects.length === 0 ? (
                            <div className="mt-10 text-center text-[#6f6964]">
                                <div className="mx-auto grid size-9 place-items-center rounded-lg border-2 border-dashed border-[#b8b2ac]">
                                    <Inbox className="size-4" />
                                </div>
                                <p className="mt-3 text-xs leading-5">
                                    No projects yet.
                                    <br />
                                    Click + to create one.
                                </p>
                            </div>
                        ) : (
                            <div className="-mx-2 mt-3 grid gap-0.5">
                                {projects.map((project) => (
                                    <ProjectNavItem key={project.id} project={project} active={activePage === 'project'} />
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {/* Bottom: Alpha progress + user identity */}
                <div className={`mt-auto pt-4 pb-5 ${isSidebarOpen ? 'px-5' : 'flex flex-col items-center px-2'}`}>
                    {isSidebarOpen && (
                        <div className="mb-4">
                            <div className="flex items-center justify-between text-xs text-[#8c8782]">
                                <span>Local alpha</span>
                                <span className="text-xs font-medium text-[#2563ff]">Phase 9+</span>
                            </div>
                            <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-[#dedbd8]">
                                <div className="h-full w-[80%] rounded-full bg-[#2563ff]" />
                            </div>
                        </div>
                    )}

                    <div
                        className={`flex cursor-default items-center gap-3 border-t border-[#dedbd8] pt-4 ${!isSidebarOpen ? 'border-t-0 pt-0' : ''}`}
                    >
                        <div className="grid size-9 shrink-0 place-items-center rounded-full bg-[#2563ff] text-sm font-semibold text-white">
                            {initials(auth.user.name)}
                        </div>
                        {isSidebarOpen && (
                            <>
                                <div className="min-w-0 flex-1">
                                    <div className="truncate text-[14px] leading-snug font-medium text-[#111]">{auth.user.name}</div>
                                    <div className="truncate text-[12px] leading-snug text-[#8c8782]">{auth.user.email}</div>
                                </div>
                                <ChevronDown className="size-4 shrink-0 text-[#8c8782]" />
                            </>
                        )}
                    </div>
                </div>
            </aside>

            {/* Main content */}
            <main className="min-w-0 flex-1 overflow-y-auto bg-white">{children}</main>

            {/* Command palette */}
            <CommandPalette open={commandPaletteOpen} setOpen={setCommandPaletteOpen} />
        </div>
    );
}

// ── Internal sub-components ──────────────────────────────────────────────────

interface NavItemDef {
    icon: typeof Home;
    label: string;
    id: AppSidebarActivePage;
    href: string;
    badge?: number;
}

function SidebarNavItem({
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
        <Link
            href={href}
            className={`relative flex items-center gap-3 rounded-lg px-3 py-2.5 transition-colors ${
                active ? 'bg-[#e9e7e5] font-semibold text-[#111]' : 'text-[#4b4642] hover:bg-white'
            } ${!isSidebarOpen ? 'justify-center' : ''}`}
            title={!isSidebarOpen ? label : undefined}
        >
            <Icon className={`size-5 shrink-0 ${active ? 'text-[#111]' : 'text-[#6f6964]'}`} />
            {isSidebarOpen && <span>{label}</span>}
            {isSidebarOpen && badge > 0 && (
                <span className="ml-auto rounded-full bg-[#2563ff] px-2 py-0.5 text-[10px] font-bold text-white">{badge}</span>
            )}
            {!isSidebarOpen && badge > 0 && (
                <span className="absolute top-2 right-2 flex size-2 rounded-full bg-[#2563ff]">
                    <span className="sr-only">{badge} unread</span>
                </span>
            )}
        </Link>
    );
}

function ProjectNavItem({ project, active }: { project: Project; active: boolean }) {
    const href = routeExists('projects.show') ? route('projects.show', project.id) : route('dashboard') + `#project-${project.id}`;
    return (
        <Link
            href={href}
            className={`flex items-center gap-2.5 rounded-md px-2 py-1.5 text-[13px] text-[#4b4642] transition-colors hover:bg-white ${
                active ? 'bg-white font-medium' : ''
            }`}
        >
            <Folder className="size-4 shrink-0 text-[#8c8782]" strokeWidth={1.75} />
            <span className="truncate">{project.name}</span>
            <span className="ml-auto text-xs text-[#9c9690]">{project.canvasCount}</span>
        </Link>
    );
}

/** Safe route helper — returns false if the named route doesn't exist in ziggy */
function routeExists(name: string): boolean {
    try {
        route(name, '__check__');
        return true;
    } catch {
        return false;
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
