import { CommandPalette } from '@/components/command-palette';
import { FlashToast } from '@/components/flash-toast';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogClose, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { UserMenuContent } from '@/components/user-menu-content';
import { type SharedData } from '@/types';
import { Link, useForm, usePage } from '@inertiajs/react';
import { Archive, Bell, ChevronDown, Home, Plus, Search, X } from 'lucide-react';
import { FormEventHandler, ReactNode, useState } from 'react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { avatarColor, avatarInitials } from '@/lib/avatar';

export type AppSidebarActivePage = 'home' | 'activity' | 'notifications' | 'archive' | 'project';

interface AppSidebarShellProps {
    activePage: AppSidebarActivePage;
    children: ReactNode;
    projects?: Array<{ id: string; name: string; color: string | null; archivedAt: string | null }>;
    /** Optional: fill whole viewport height (default true) */
    fullHeight?: boolean;
}

export function AppSidebarShell({ activePage, children, projects = [], fullHeight = true }: AppSidebarShellProps) {
    const { auth, currentWorkspace, unreadNotificationCount = 0 } = usePage<SharedData>().props;
    const [isSidebarOpen, setIsSidebarOpen] = useState(true);
    const [commandPaletteOpen, setCommandPaletteOpen] = useState(false);
    const [createProjectOpen, setCreateProjectOpen] = useState(false);
    const projectForm = useForm({ name: '', description: '' });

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
                            <img src="/canvascue-logo.svg" alt="CanvasCue" className="tw-1yg2r0y mt-1.5 h-[26px] w-auto outline-none select-none" />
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

                {/* Active workspace */}
                {isSidebarOpen && <WorkspaceSwitcher currentWorkspace={currentWorkspace} workspaces={auth.workspaces ?? []} />}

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
                                data-testid="create-project-button"
                                onMouseDown={(event) => {
                                    event.preventDefault();
                                    setCreateProjectOpen(true);
                                }}
                                onClick={(event) => {
                                    event.preventDefault();
                                    event.stopPropagation();
                                    setCreateProjectOpen(true);
                                }}
                                className="grid size-6 place-items-center rounded-md transition-colors hover:bg-white focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none"
                                aria-label="Create project"
                            >
                                <Plus className="size-3.5" />
                            </button>
                        </div>

                        {projects.length > 0 ? (
                            <nav className="mt-3 grid gap-1" aria-label="Projects">
                                {projects.map((project) => (
                                    <Link
                                        key={project.id}
                                        href={route('projects.show', project.id)}
                                        className="flex items-center gap-2 rounded-md px-2 py-2 text-[13px] text-[#4b4642] transition-colors hover:bg-white focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none"
                                    >
                                        <span
                                            className="size-2 shrink-0 rounded-full"
                                            style={{ backgroundColor: project.color ?? '#2563ff' }}
                                            aria-hidden="true"
                                        />
                                        <span className="truncate">{project.name}</span>
                                    </Link>
                                ))}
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

                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <button
                                type="button"
                                aria-label="Open user menu"
                                className={`flex w-full items-center gap-3 border-t border-[#dedbd8] pt-4 text-left focus-visible:ring-2 focus-visible:ring-[#2563ff] focus-visible:outline-none ${!isSidebarOpen ? 'justify-center border-t-0 pt-0' : ''}`}
                            >
                                <Avatar className={`size-9 overflow-hidden rounded-full ${!auth.user.avatar && avatarColor(auth.user.name)}`}>
                                    <AvatarImage src={auth.user.avatar} alt={auth.user.name} />
                                    <AvatarFallback className="rounded-lg bg-transparent text-white font-semibold">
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
                            className="w-52 rounded-lg bg-white p-1 text-[#262626] shadow-[0_8px_24px_rgba(0,0,0,0.12)]"
                        >
                            <UserMenuContent user={auth.user} />
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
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
                        className="w-full max-w-lg rounded-xl border bg-white shadow-xl overflow-hidden relative"
                    >
                        <div className="bg-gray-100 sticky top-0 left-0 right-0 h-14 rounded-t-xl flex items-center z-10 border-b border-gray-200 px-6 justify-between">
                            <h2 id="create-project-title" className="text-base text-gray-800 font-normal">
                                Create project
                            </h2>
                            <button
                                type="button"
                                onClick={() => setCreateProjectOpen(false)}
                                className="text-gray-800 hover:text-gray-950 focus:outline-none absolute top-[18px] right-4 z-10"
                                aria-label="Close dialog"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                        <form onSubmit={createProject} className="p-6 grid gap-4 text-left">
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
                            <div className="flex justify-end mt-2">
                                <Button type="submit" disabled={projectForm.processing || !currentWorkspace} className="bg-[#2563ff] hover:bg-[#164ff0] text-white">
                                    {projectForm.processing ? 'Creating…' : 'Create project'}
                                </Button>
                            </div>
                        </form>
                    </section>
                </div>
            )}
        </div>
    );
}

function WorkspaceSwitcher({
    currentWorkspace,
    workspaces,
}: {
    currentWorkspace: SharedData['currentWorkspace'];
    workspaces: NonNullable<SharedData['auth']['workspaces']>;
}) {
    const [createOpen, setCreateOpen] = useState(false);
    const [inviteOpen, setInviteOpen] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({ name: '' });
    const invitationForm = useForm({ email: '', role: 'member' });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('workspaces.store'), {
            onSuccess: () => {
                setCreateOpen(false);
                reset();
            },
        });
    };

    const invite: FormEventHandler = (event) => {
        event.preventDefault();
        if (!currentWorkspace) return;
        invitationForm.post(`/workspaces/${currentWorkspace.id}/invitations`, {
            onSuccess: () => {
                setInviteOpen(false);
                invitationForm.reset();
            },
        });
    };

    const canManageInvitations = currentWorkspace?.role === 'owner' || currentWorkspace?.role === 'admin';

    return (
        <div className="mx-4 mt-2 rounded-lg border border-[#dedbd8] bg-white p-3">
            <div className="mb-1 text-[11px] font-bold tracking-widest text-[#8c8782] uppercase">Workspace</div>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className="flex w-full items-center justify-between gap-2 rounded-md px-1 py-1 text-left text-sm font-medium hover:bg-[#f7f6f5]"
                        aria-label="Select workspace"
                    >
                        <span className="min-w-0 truncate">{currentWorkspace?.name ?? 'Select workspace'}</span>
                        <ChevronDown className="size-4 shrink-0 text-[#8c8782]" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="w-64 rounded-xl border border-[#e5e5e5] bg-white p-1 text-[#111] shadow-lg">
                    {workspaces.map((workspace) => (
                        <DropdownMenuItem key={workspace.id} asChild className="cursor-pointer rounded-md px-2.5 py-2 text-[13px] font-medium text-[#111] focus:bg-gray-100">
                            <Link href={`/workspaces/${workspace.id}/switch`} method="post" as="button" className="w-full text-left flex items-center justify-between">
                                <span className="truncate">{workspace.name}</span>
                                {currentWorkspace?.id === workspace.id && (
                                    <span className="text-xs text-gray-400 bg-gray-100 px-1.5 py-0.5 rounded font-normal shrink-0">Current</span>
                                )}
                            </Link>
                        </DropdownMenuItem>
                    ))}
                    <DropdownMenuSeparator className="my-1 bg-gray-100" />
                    <DropdownMenuItem 
                        onSelect={() => setCreateOpen(true)}
                        className="cursor-pointer rounded-md px-2.5 py-2 text-[13px] font-semibold text-[#2563ff] focus:bg-blue-50 focus:text-[#164ff0] flex items-center gap-2"
                    >
                        <Plus className="size-4" /> Create new workspace
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            {currentWorkspace && <div className="mt-1.5 text-xs text-[#8c8782] capitalize font-medium">{currentWorkspace.role}</div>}

            {canManageInvitations && (
                <Dialog open={inviteOpen} onOpenChange={setInviteOpen}>
                    <DialogTrigger asChild>
                        <button
                            type="button"
                            className="mt-3 w-full rounded-md border border-[#d7d2ce] px-2 py-1.5 text-left text-xs font-medium hover:bg-[#f7f6f5]"
                        >
                            Invite member
                        </button>
                    </DialogTrigger>
                    <DialogContent className="max-w-[calc(100dvw-24px)] max-h-[calc(100dvh-24px)] overflow-hidden bg-white rounded-xl border border-gray-200 shadow-xl sm:max-w-[500px] p-0">
                        <div className="bg-gray-100 sticky top-0 left-0 right-0 h-14 rounded-t-xl flex items-center z-10 border-b border-gray-200 px-6">
                            <DialogTitle className="text-base !text-gray-800 !font-normal">Invite workspace member</DialogTitle>
                        </div>
                        <form onSubmit={invite} className="p-6 grid gap-4 text-left">
                            <div className="grid gap-2">
                                <Label htmlFor="invitation-email">Email address</Label>
                                <Input
                                    id="invitation-email"
                                    type="email"
                                    value={invitationForm.data.email}
                                    onChange={(event) => invitationForm.setData('email', event.target.value)}
                                    disabled={invitationForm.processing}
                                    required
                                />
                                {invitationForm.errors.email && <div className="text-destructive text-sm">{invitationForm.errors.email}</div>}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="invitation-role">Role</Label>
                                <Select value={invitationForm.data.role} onValueChange={(role) => invitationForm.setData('role', role)}>
                                    <SelectTrigger id="invitation-role">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent className="bg-white">
                                        <SelectItem value="member">Member</SelectItem>
                                        <SelectItem value="admin">Admin</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="flex justify-end mt-2">
                                <Button type="submit" disabled={invitationForm.processing} className="bg-[#2563ff] hover:bg-[#164ff0] text-white">
                                    Send invitation
                                </Button>
                            </div>
                        </form>
                    </DialogContent>
                </Dialog>
            )}

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="max-w-[calc(100dvw-24px)] max-h-[calc(100dvh-24px)] overflow-hidden bg-white rounded-xl border border-gray-200 shadow-xl sm:max-w-[500px] p-0">
                    <div className="bg-gray-100 sticky top-0 left-0 right-0 h-14 rounded-t-xl flex items-center z-10 border-b border-gray-200 px-6">
                        <DialogTitle className="text-base !text-gray-800 !font-normal">Create new workspace</DialogTitle>
                    </div>
                    <form onSubmit={submit} className="p-6 grid gap-4 text-left">
                        <div className="grid gap-2">
                            <Label htmlFor="workspace-name">Workspace name</Label>
                            <Input
                                id="workspace-name"
                                value={data.name}
                                onChange={(event) => setData('name', event.target.value)}
                                disabled={processing}
                                autoFocus
                            />
                            {errors.name && <div className="text-destructive text-sm">{errors.name}</div>}
                        </div>
                        <div className="flex justify-end mt-2">
                            <Button type="submit" disabled={processing} className="bg-[#2563ff] hover:bg-[#164ff0] text-white">
                                Create workspace
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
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
