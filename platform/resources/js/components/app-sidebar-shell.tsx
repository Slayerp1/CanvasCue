import AppLogoIcon from '@/components/app-logo-icon';
import { CommandPalette } from '@/components/command-palette';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Archive, Bell, ChevronDown, Home, Plus, Search } from 'lucide-react';
import { ReactNode, useState } from 'react';

export type AppSidebarActivePage = 'home' | 'activity' | 'notifications' | 'archive' | 'project';

interface AppSidebarShellProps {
    activePage: AppSidebarActivePage;
    children: ReactNode;
    /** Optional: fill whole viewport height (default true) */
    fullHeight?: boolean;
}

export function AppSidebarShell({ activePage, children, fullHeight = true }: AppSidebarShellProps) {
    const { auth, unreadNotificationCount = 0 } = usePage<SharedData>().props;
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
                    isSidebarOpen ? 'w-[280px]' : 'w-[64px]'
                } ${fullHeight ? 'min-h-screen' : 'self-stretch'}`}
            >
                {/* Header */}
                <div className={`flex items-center py-5 ${isSidebarOpen ? 'justify-between px-5' : 'justify-center'}`}>
                    {isSidebarOpen && (
                        <Link
                            href={route('dashboard')}
                            className="flex items-center gap-2.5 overflow-hidden rounded focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none"
                        >
                            <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-white shadow-sm">
                                <AppLogoIcon className="size-5" />
                            </span>
                            <span className="text-[18px] font-semibold tracking-tight whitespace-nowrap text-[#111]">CanvasCue</span>
                        </Link>
                    )}
                    <button
                        type="button"
                        onClick={() => setIsSidebarOpen((v) => !v)}
                        className="grid size-8 shrink-0 place-items-center rounded-md border border-[#d7d2ce] bg-white text-[#6f6964] transition-colors hover:bg-[#f0efed] focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none"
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
                        className={`flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-[#4b4642] transition-colors hover:bg-white focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none ${!isSidebarOpen ? 'justify-center' : ''}`}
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
                            <button
                                type="button"
                                className="grid size-6 place-items-center rounded-md transition-colors hover:bg-white focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none"
                                aria-label="Create project"
                            >
                                <Plus className="size-3.5" />
                            </button>
                        </div>

                        <div className="mt-10 text-center text-[#6f6964]">
                            <div className="mx-auto grid size-9 place-items-center rounded-lg border-2 border-dashed border-[#b8b2ac]">
                                <svg
                                    width="18"
                                    height="18"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    className="opacity-70"
                                >
                                    <path d="M4 20h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.93a2 2 0 0 1-1.66-.9l-.82-1.2A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13c0 1.1.9 2 2 2Z" />
                                </svg>
                            </div>
                            <p className="mt-3 text-[13px] leading-5">
                                No projects found.
                                <br />
                                Click the + button above to create one.
                            </p>
                        </div>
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
            <main className="relative min-w-0 flex-1 overflow-y-auto bg-white">{children}</main>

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
            className={`relative flex items-center gap-3 rounded-lg px-3 py-2.5 transition-colors focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none ${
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

function initials(name: string) {
    return name
        .split(' ')
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}
