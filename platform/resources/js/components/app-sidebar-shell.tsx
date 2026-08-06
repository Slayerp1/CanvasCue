import { CommandPalette } from '@/components/command-palette';
import { FlashToast } from '@/components/flash-toast';
import { ProjectSettingsDialog } from '@/components/project-settings-dialog';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { UserMenuContent } from '@/components/user-menu-content';
import { avatarColor, avatarInitials } from '@/lib/avatar';
import { type SharedData } from '@/types';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Sheet, SheetContent, SheetTrigger } from "@/components/ui/sheet";
import { Archive, ArrowUpDown, Menu, Bell, ChevronDown, Folder, Home, Plus, Search, X } from 'lucide-react';
import { FormEventHandler, ReactNode, useState, useEffect } from 'react';

export type AppSidebarActivePage = 'home' | 'activity' | 'notifications' | 'archive' | 'project';

interface AppSidebarShellProps {
    activePage?: AppSidebarActivePage | 'settings';
    children: ReactNode;
    projects?: Array<{
        id: string;
        name: string;
        color: string | null;
        archivedAt: string | null;
        visibility?: string;
        createdAt?: string | null;
        canvasCount?: number;
    }>;
    /** Optional: fill whole viewport height (default true) */
    fullHeight?: boolean;
}

export function AppSidebarShell({ activePage, children, projects = [], fullHeight = true }: AppSidebarShellProps) {
    const sharedData = usePage<SharedData>().props;
    const { auth, currentWorkspace, unreadNotificationCount = 0 } = sharedData;
    const [isSidebarOpen, setIsSidebarOpen] = useState(true);
        const [localUnreadCount, setLocalUnreadCount] = useState(unreadNotificationCount);

    useEffect(() => {
        setLocalUnreadCount(unreadNotificationCount);
    }, [unreadNotificationCount]);

    useEffect(() => {
        if (!auth?.user || typeof window === 'undefined' || !window.Echo) return;

        const channelName = `App.Models.User.${auth.user.id}`;
        const channel = window.Echo.private(channelName);
        
        channel.notification(() => {
            setLocalUnreadCount((prev) => prev + 1);
        });

        return () => {
            channel.stopListening('.Illuminate\\Notifications\\Events\\BroadcastNotificationCreated');
        };
    }, [auth?.user]);

    const [commandPaletteOpen, setCommandPaletteOpen] = useState(false);
    const [createProjectOpen, setCreateProjectOpen] = useState(false);
    const [sortBy, setSortBy] = useState<'name' | 'visibility' | 'newest' | 'oldest'>('name');
    const [isCreatingProjectInline, setIsCreatingProjectInline] = useState(false);
    const [newProjectName, setNewProjectName] = useState('New project');
    const [isInlineSubmitting, setIsInlineSubmitting] = useState(false);
    const [projectToDelete, setProjectToDelete] = useState<any | null>(null);
    const [projectToEdit, setProjectToEdit] = useState<any | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);
    const projectForm = useForm({ name: '', description: '' });

    const handleInlineSubmit = () => {
        if (!currentWorkspace || isInlineSubmitting) return;

        const trimmedName = newProjectName.trim();
        if (!trimmedName) {
            setIsCreatingProjectInline(false);
            return;
        }

        setIsInlineSubmitting(true);

        router.post(
            route('workspaces.projects.store', currentWorkspace.id),
            { name: trimmedName, description: '' },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setIsCreatingProjectInline(false);
                    setIsInlineSubmitting(false);
                    setNewProjectName('New project');
                },
                onError: () => {
                    setIsInlineSubmitting(false);
                },
            },
        );
    };

    const projectsList = projects.length > 0 ? projects : sharedData.projects || [];
    const activeProjects = projectsList.filter((p) => !p.archivedAt);

    const sortedProjects = [...activeProjects].sort((a, b) => {
        if (sortBy === 'name') {
            return a.name.localeCompare(b.name);
        }
        if (sortBy === 'visibility') {
            return (a.visibility || '').localeCompare(b.visibility || '');
        }
        if (sortBy === 'newest') {
            const timeA = a.createdAt ? new Date(a.createdAt).getTime() : 0;
            const timeB = b.createdAt ? new Date(b.createdAt).getTime() : 0;
            return timeB - timeA;
        }
        if (sortBy === 'oldest') {
            const timeA = a.createdAt ? new Date(a.createdAt).getTime() : 0;
            const timeB = b.createdAt ? new Date(b.createdAt).getTime() : 0;
            return timeA - timeB;
        }
        return 0;
    });

    const createProject: FormEventHandler = (event) => {
        event.preventDefault();

        if (!currentWorkspace) return;

        projectForm.post(route('workspaces.projects.store', currentWorkspace.id), {
            preserveScroll: true,
            onSuccess: () => {
                setCreateProjectOpen(false);
                projectForm.reset();
            },
        });
    };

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
            badge: localUnreadCount,
        },
        {
            icon: Archive,
            label: 'Archive',
            id: 'archive',
            href: route('dashboard', { canvas_filter: 'archived' }),
        },
    ];

    
    const renderSidebarContent = () => (
        <>

                {/* Header */}
                <div className={`flex items-center py-5 ${isSidebarOpen ? 'justify-between pr-[22px] pl-[26px]' : 'justify-center'}`}>
                    {isSidebarOpen && (
                        <Link
                            href={route('dashboard')}
                            className="flex items-center gap-2.5 overflow-hidden rounded focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none"
                        >
                            <img src="/canvascue-logo.svg" alt="CanvasCue" className="tw-1yg2r0y mt-1.5 h-[26px] w-auto outline-none select-none" />
                        </Link>
                    )}
                    <button
                        type="button"
                        onClick={() => setIsSidebarOpen((v) => !v)}
                        className="grid size-8 shrink-0 place-items-center"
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
                <nav className={`mt-2 grid gap-0.5 text-sm ${isSidebarOpen ? 'px-3' : 'px-2'}`} aria-label="Main navigation">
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
                        className="hover:bg-gray-150 relative flex w-full cursor-pointer items-center rounded border-none px-3.5 py-2 text-left text-sm font-medium break-words text-gray-700 transition duration-100 ease-in-out hover:text-gray-800 hover:no-underline focus:bg-gray-200 focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-1 active:bg-gray-200"
                        title={!isSidebarOpen ? 'Search (⌘K)' : undefined}
                        aria-label="Open search"
                    >
                        <Search className="mr-3 size-[18px] shrink-0 text-gray-500" />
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
                    <div className="mt-2 flex-1 overflow-y-auto px-3">
                        <div className="mb-0.5 flex items-center justify-between pr-1 pl-3.5 text-xs font-semibold text-gray-700 uppercase">
                            <span>Projects</span>
                            <div className="flex items-center gap-1 normal-case">
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <button
                                            type="button"
                                            className="grid size-6 place-items-center rounded-md text-gray-500 transition-colors hover:bg-white hover:text-gray-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:ring-offset-1"
                                            aria-label="Sort projects"
                                        >
                                            <ArrowUpDown className="size-3.5" />
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="z-[99] w-40 border border-gray-200 bg-white p-1 text-[#262626] shadow-md"
                                    >
                                        <DropdownMenuItem
                                            onSelect={() => setSortBy('name')}
                                            className="flex cursor-pointer items-center justify-between rounded px-2.5 py-1.5 text-xs font-medium focus:bg-gray-100"
                                        >
                                            <span>By name</span>
                                            {sortBy === 'name' && <span className="font-bold text-blue-600">✓</span>}
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            onSelect={() => setSortBy('visibility')}
                                            className="flex cursor-pointer items-center justify-between rounded px-2.5 py-1.5 text-xs font-medium focus:bg-gray-100"
                                        >
                                            <span>By visibility</span>
                                            {sortBy === 'visibility' && <span className="font-bold text-blue-600">✓</span>}
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            onSelect={() => setSortBy('newest')}
                                            className="flex cursor-pointer items-center justify-between rounded px-2.5 py-1.5 text-xs font-medium focus:bg-gray-100"
                                        >
                                            <span>Newest first</span>
                                            {sortBy === 'newest' && <span className="font-bold text-blue-600">✓</span>}
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            onSelect={() => setSortBy('oldest')}
                                            className="flex cursor-pointer items-center justify-between rounded px-2.5 py-1.5 text-xs font-medium focus:bg-gray-100"
                                        >
                                            <span>Oldest first</span>
                                            {sortBy === 'oldest' && <span className="font-bold text-blue-600">✓</span>}
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>

                                <button
                                    type="button"
                                    data-testid="create-project-button"
                                    onMouseDown={(event) => {
                                        event.preventDefault();
                                        setIsCreatingProjectInline(true);
                                    }}
                                    onClick={(event) => {
                                        event.preventDefault();
                                        event.stopPropagation();
                                        setIsCreatingProjectInline(true);
                                    }}
                                    className="grid size-6 place-items-center rounded-md text-gray-500 transition-colors hover:bg-white hover:text-gray-800 focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none"
                                    aria-label="Create project"
                                >
                                    <Plus className="size-3.5" />
                                </button>
                            </div>
                        </div>

                        {sortedProjects.length > 0 || isCreatingProjectInline ? (
                            <nav className="mt-3 grid gap-1" aria-label="Projects">
                                {isCreatingProjectInline && (
                                    <div className="flex items-center gap-2 rounded-md px-1.5 py-1.5 text-xs">
                                        <Folder className="mr-1 size-4 shrink-0 text-gray-500" />
                                        <input
                                            type="text"
                                            value={newProjectName}
                                            onChange={(e) => setNewProjectName(e.target.value)}
                                            autoFocus
                                            onFocus={(e) => e.target.select()}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter') {
                                                    handleInlineSubmit();
                                                } else if (e.key === 'Escape') {
                                                    setIsCreatingProjectInline(false);
                                                }
                                            }}
                                            onBlur={handleInlineSubmit}
                                            disabled={isInlineSubmitting}
                                            className="w-full rounded border border-[#2563ff] bg-white px-2 py-1 text-sm outline-none focus:ring-1 focus:ring-[#2563ff]"
                                        />
                                    </div>
                                )}
                                {sortedProjects.map((project) => {
                                    const isProjectActive = route().current('projects.show') && route().params.project === project.id;
                                    return (
                                        <div
                                            key={project.id}
                                            className={`group relative flex w-full items-center justify-between rounded transition duration-100 ease-in-out ${
                                                isProjectActive
                                                    ? 'bg-gray-200 font-semibold text-gray-800'
                                                    : 'hover:bg-gray-150 text-gray-700 hover:text-gray-800'
                                            }`}
                                        >
                                            <Link
                                                href={route('projects.show', project.id)}
                                                className="flex min-w-0 flex-1 items-center px-3.5 py-2 text-left text-sm"
                                            >
                                                <svg
                                                    stroke="currentColor"
                                                    fill="currentColor"
                                                    strokeWidth="2"
                                                    viewBox="0 0 256 256"
                                                    aria-hidden="true"
                                                    className={`mr-2 size-4 shrink-0 ${isProjectActive ? 'text-gray-800' : 'text-gray-500'}`}
                                                    xmlns="http://www.w3.org/2000/svg"
                                                >
                                                    <path d="M214.61,198.62a32,32,0,1,0-45.23,0,40,40,0,0,0-17.11,23.32,8,8,0,0,0,5.67,9.79A8.15,8.15,0,0,0,160,232a8,8,0,0,0,7.73-5.95C170.56,215.42,180.54,208,192,208s21.44,7.42,24.27,18.05a8,8,0,1,0,15.46-4.11A40,40,0,0,0,214.61,198.62ZM192,160a16,16,0,1,1-16,16A16,16,0,0,1,192,160Zm40-72v32a8,8,0,0,1-16,0V88H130.67a16.12,16.12,0,0,1-9.6-3.2L93.33,64H40V200h80a8,8,0,0,1,0,16H40a16,16,0,0,1-16-16V64A16,16,0,0,1,40,48H93.33a16.12,16.12,0,0,1,9.6,3.2L130.67,72H216A16,16,0,0,1,232,88Z" />
                                                </svg>
                                                <span className="mr-1 inline-block truncate">{project.name}</span>
                                                <span className="text-xs font-normal whitespace-nowrap text-gray-500">
                                                    ({project.canvasCount ?? 0})
                                                </span>
                                            </Link>

                                            {/* Actions: visible on hover */}
                                            <div className="flex items-center gap-0.5 pr-2 opacity-0 transition-opacity group-hover:opacity-100 focus-within:opacity-100">
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <button
                                                            type="button"
                                                            className="grid size-6 place-items-center rounded text-gray-500 hover:bg-gray-300 hover:text-gray-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:ring-offset-1"
                                                            aria-label="More actions"
                                                        >
                                                            <svg
                                                                stroke="currentColor"
                                                                fill="none"
                                                                strokeWidth="2"
                                                                viewBox="0 0 24 24"
                                                                strokeLinecap="round"
                                                                strokeLinejoin="round"
                                                                className="size-3.5"
                                                                xmlns="http://www.w3.org/2000/svg"
                                                                aria-hidden="true"
                                                            >
                                                                <circle cx="12" cy="12" r="1"></circle>
                                                                <circle cx="19" cy="12" r="1"></circle>
                                                                <circle cx="5" cy="12" r="1"></circle>
                                                            </svg>
                                                        </button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent
                                                        align="end"
                                                        className="z-[99] w-48 border border-gray-200 bg-white p-1 text-[#262626] shadow-md"
                                                    >
                                                        <DropdownMenuItem
                                                            onSelect={() => {
                                                                setProjectToEdit(project);
                                                            }}
                                                            className="flex cursor-pointer items-center justify-between rounded px-2.5 py-1.5 text-xs font-medium focus:bg-gray-100"
                                                        >
                                                            <span className="flex items-center gap-2">
                                                                <svg
                                                                    stroke="currentColor"
                                                                    fill="none"
                                                                    strokeWidth="2"
                                                                    viewBox="0 0 24 24"
                                                                    strokeLinecap="round"
                                                                    strokeLinejoin="round"
                                                                    className="size-3.5 text-gray-500"
                                                                    xmlns="http://www.w3.org/2000/svg"
                                                                >
                                                                    <path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.1a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" />
                                                                    <circle cx="12" cy="12" r="3" />
                                                                </svg>
                                                                Project settings
                                                            </span>
                                                            <span className="rounded border border-gray-300 bg-gray-50 px-1.5 py-0.5 font-sans text-[10px] font-medium text-gray-600 shadow-[inset_0_-1px_0_rgba(0,0,0,0.15)]">
                                                                S
                                                            </span>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem
                                                            onSelect={() => {
                                                                router.post(route('projects.archive', project.id), {}, { preserveScroll: true });
                                                            }}
                                                            className="flex cursor-pointer items-center justify-between rounded px-2.5 py-1.5 text-xs font-medium focus:bg-gray-100"
                                                        >
                                                            <span className="flex items-center gap-2">
                                                                <svg
                                                                    stroke="currentColor"
                                                                    fill="none"
                                                                    strokeWidth="2"
                                                                    viewBox="0 0 24 24"
                                                                    strokeLinecap="round"
                                                                    strokeLinejoin="round"
                                                                    className="size-3.5 text-gray-500"
                                                                    xmlns="http://www.w3.org/2000/svg"
                                                                >
                                                                    <rect width="20" height="5" x="2" y="3" rx="1" />
                                                                    <path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8" />
                                                                    <path d="M10 12h4" />
                                                                </svg>
                                                                Archive project
                                                            </span>
                                                            <span className="rounded border border-gray-300 bg-gray-50 px-1.5 py-0.5 font-sans text-[10px] font-medium text-gray-600 shadow-[inset_0_-1px_0_rgba(0,0,0,0.15)]">
                                                                A
                                                            </span>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem
                                                            onSelect={() => {
                                                                setProjectToDelete(project);
                                                            }}
                                                            className="flex cursor-pointer items-center justify-between rounded px-2.5 py-1.5 text-xs font-medium text-red-600 focus:bg-red-50 focus:text-red-600"
                                                        >
                                                            <span className="flex items-center gap-2">
                                                                <svg
                                                                    stroke="currentColor"
                                                                    fill="none"
                                                                    strokeWidth="2"
                                                                    viewBox="0 0 24 24"
                                                                    strokeLinecap="round"
                                                                    strokeLinejoin="round"
                                                                    className="size-3.5 text-red-600"
                                                                    xmlns="http://www.w3.org/2000/svg"
                                                                >
                                                                    <path d="M3 6h18" />
                                                                    <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6" />
                                                                    <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2" />
                                                                </svg>
                                                                Delete project
                                                            </span>
                                                            <span className="rounded border border-gray-300 bg-gray-50 px-1.5 py-0.5 font-sans text-[10px] font-medium text-gray-600 shadow-[inset_0_-1px_0_rgba(0,0,0,0.15)]">
                                                                ⌘⌫
                                                            </span>
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>

                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        router.visit(route('projects.show', project.id));
                                                    }}
                                                    className="grid size-6 place-items-center rounded text-gray-500 hover:bg-gray-300 hover:text-gray-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:ring-offset-1"
                                                    aria-label="Add sub-project"
                                                >
                                                    <Plus className="size-3" />
                                                </button>
                                            </div>
                                        </div>
                                    );
                                })}
                            </nav>
                        ) : (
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

                    {auth.user ? (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button
                                    type="button"
                                    aria-label="Open user menu"
                                    className={`flex w-full items-center gap-3 border-t border-[#dedbd8] pt-4 text-left focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none ${!isSidebarOpen ? 'justify-center border-t-0 pt-0' : ''}`}
                                >
                                    <Avatar className={`size-9 overflow-hidden rounded-full ${!auth.user.avatar && avatarColor(auth.user.name)}`}>
                                        <AvatarImage src={auth.user.avatar} alt={auth.user.name} />
                                        <AvatarFallback className="rounded-lg bg-transparent font-semibold text-white">
                                            {avatarInitials(auth.user.name)}
                                        </AvatarFallback>
                                    </Avatar>
                                    {isSidebarOpen && (
                                        <>
                                            <div className="min-w-0 flex-1">
                                                <div className="truncate text-[14px] leading-snug font-medium text-[#111]">{auth.user.name}</div>
                                                <div className="truncate text-[12px] leading-snug text-[#8c8782]">{auth.user.email}</div>
                                            </div>
                                            <ChevronDown className="size-4 shrink-0 text-[#8c8782]" />
                                        </>
                                    )}
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                side="top"
                                className="w-52 bg-white p-1 text-[#262626] shadow-[0_8px_24px_rgba(0,0,0,0.12)]"
                            >
                                <UserMenuContent user={auth.user} />
                            </DropdownMenuContent>
                        </DropdownMenu>
                    ) : (
                        <div
                            className={`flex w-full items-center gap-3 border-t border-[#dedbd8] pt-4 ${!isSidebarOpen ? 'justify-center border-t-0 pt-0' : ''}`}
                        >
                            <Link href={route('login')} className="w-full">
                                <Button variant="outline" className="w-full justify-center">
                                    {isSidebarOpen ? 'Log in' : 'L'}
                                </Button>
                            </Link>
                        </div>
                    )}
                </div>
            
        </>
    );

return (
        <div className={`flex flex-col md:flex-row bg-white font-sans text-[#262626] ${fullHeight ? 'h-[100dvh] w-screen overflow-hidden' : ''}`}>

            {/* Mobile Header */}
            <div className="flex md:hidden items-center justify-between border-b border-[#dedbd8] bg-[#f7f6f5] px-4 py-3 shrink-0">
                <Link
                    href={route('dashboard')}
                    className="flex items-center gap-2.5 overflow-hidden rounded focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none"
                >
                    <img src="/canvascue-logo.svg" alt="CanvasCue" className="mt-1 h-[22px] w-auto outline-none select-none" />
                </Link>
                <Sheet>
                    <SheetTrigger asChild>
                        <Button variant="ghost" size="icon" className="h-8 w-8 text-gray-600 hover:bg-gray-200" aria-label="Open menu">
                            <Menu className="h-5 w-5" />
                        </Button>
                    </SheetTrigger>
                    <SheetContent side="left" className="w-[280px] p-0 border-r-0">
                        <div className="flex h-full flex-col bg-[#f7f6f5]">
                            {renderSidebarContent()}
                        </div>
                    </SheetContent>
                </Sheet>
            </div>

            {/* Sidebar */}
            <aside
                className={`hidden md:flex relative z-50 shrink-0 flex-col border-r border-[#dedbd8] bg-[#f7f6f5] transition-all duration-300 ${
                    isSidebarOpen ? 'w-[280px]' : 'w-[64px]'
                } ${fullHeight ? 'h-screen' : 'self-stretch'}`}
            >
                {renderSidebarContent()}
            </aside>

            {/* Main content */}
            <main className="relative min-w-0 flex-1 overflow-y-auto bg-white">{children}</main>

            {/* Command palette */}
            <CommandPalette open={commandPaletteOpen} setOpen={setCommandPaletteOpen} />
            <FlashToast />

            {createProjectOpen && (
                <div
                    className="fixed inset-0 z-[100] grid place-items-center bg-black/40 p-4"
                    role="presentation"
                    onMouseDown={(event) => {
                        if (event.target === event.currentTarget) setCreateProjectOpen(false);
                    }}
                >
                    <section
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="create-project-title"
                        className="relative w-full max-w-lg overflow-hidden rounded-xl border bg-white shadow-xl"
                    >
                        <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center justify-between rounded-t-xl border-b border-gray-200 bg-gray-100 px-6">
                            <h2 id="create-project-title" className="text-base font-normal text-gray-800">
                                Create project
                            </h2>
                            <button
                                type="button"
                                onClick={() => setCreateProjectOpen(false)}
                                className="absolute top-[18px] right-4 z-10 text-gray-800 hover:text-gray-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:ring-offset-1"
                                aria-label="Close dialog"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                        <form onSubmit={createProject} className="grid gap-4 p-6 text-left">
                            <div className="grid gap-2">
                                <Label htmlFor="project-name">Project name</Label>
                                <Input
                                    id="project-name"
                                    value={projectForm.data.name}
                                    onChange={(event) => projectForm.setData('name', event.target.value)}
                                    disabled={projectForm.processing}
                                    autoFocus
                                    required
                                />
                                {projectForm.errors.name && <div className="text-destructive text-sm">{projectForm.errors.name}</div>}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="project-description">Description (optional)</Label>
                                <Input
                                    id="project-description"
                                    value={projectForm.data.description}
                                    onChange={(event) => projectForm.setData('description', event.target.value)}
                                    disabled={projectForm.processing}
                                />
                                {projectForm.errors.description && <div className="text-destructive text-sm">{projectForm.errors.description}</div>}
                            </div>
                            <div className="mt-2 flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={projectForm.processing || !currentWorkspace}
                                    className="bg-[#2563ff] text-white hover:bg-[#164ff0]"
                                >
                                    {projectForm.processing ? 'Creating…' : 'Create project'}
                                </Button>
                            </div>
                        </form>
                    </section>
                </div>
            )}

            <Dialog open={!!projectToDelete} onOpenChange={(open) => !open && setProjectToDelete(null)}>
                <DialogContent className="max-w-[420px] overflow-hidden rounded-xl border border-gray-200 bg-white p-0 shadow-xl">
                    <DialogHeader className="flex flex-row items-center justify-between border-b border-[#ece8e4] px-6 py-4">
                        <DialogTitle className="text-[16px] font-semibold text-[#111]">Delete project</DialogTitle>
                    </DialogHeader>
                    <div className="border-b border-[#ece8e4] px-5 pt-2.5 pb-5 text-sm text-[#444]">
                        Do you really want to delete <span className="font-semibold text-gray-900">{projectToDelete?.name}</span>?
                    </div>
                    <div className="flex justify-end gap-2 bg-gray-50/50 px-6 pb-3">
                        <DialogClose asChild>
                            <button
                                type="button"
                                className="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:ring-offset-1"
                            >
                                Cancel
                            </button>
                        </DialogClose>
                        <button
                            type="button"
                            disabled={isDeleting}
                            onClick={() => {
                                if (projectToDelete) {
                                    setIsDeleting(true);
                                    router.delete(route('projects.destroy', projectToDelete.id), {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            setProjectToDelete(null);
                                            setIsDeleting(false);
                                        },
                                        onError: () => {
                                            setIsDeleting(false);
                                        },
                                    });
                                }
                            }}
                            className="rounded-md bg-[#2563ff] px-4 py-2 text-sm font-medium text-white hover:bg-[#1d4ed8] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {isDeleting ? 'Deleting...' : 'Delete'}
                        </button>
                    </div>
                </DialogContent>
            </Dialog>

            <ProjectSettingsDialog project={projectToEdit} open={!!projectToEdit} onClose={() => setProjectToEdit(null)} />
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
            className={`hover:bg-gray-150 relative flex w-full cursor-pointer items-center rounded border-none px-3.5 py-2 text-left text-sm font-medium break-words transition duration-100 ease-in-out hover:text-gray-800 hover:no-underline focus:bg-gray-200 focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-1 active:bg-gray-200 ${
                active ? 'bg-gray-200 font-semibold text-gray-800' : 'text-gray-700'
            }`}
            title={!isSidebarOpen ? label : undefined}
        >
            <Icon className={`mr-3 size-[18px] shrink-0 ${active ? 'text-gray-800' : 'text-gray-500'}`} />
            {isSidebarOpen && <span>{label}</span>}
            {isSidebarOpen && badge > 0 && (
                <span className="ml-auto rounded-full bg-[#2563ff] px-2 py-0.5 text-[10px] font-bold text-white">{badge}</span>
            )}
            {!isSidebarOpen && badge > 0 && (
                <span className="absolute top-2 right-2 flex size-2">
                    <span className="absolute inline-flex size-full animate-ping rounded-full bg-[#2563ff] opacity-60" />
                    <span className="relative inline-flex size-2 rounded-full bg-[#2563ff]" />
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
