import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogClose, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, useForm, usePage } from '@inertiajs/react';
import { BookOpen, FolderKanban, LayoutGrid, LoaderCircle, Plus } from 'lucide-react';
import { FormEventHandler, useState } from 'react';
import AppLogo from './app-logo';

function CreateWorkspaceDialog({ disabled = false }: { disabled?: boolean }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('workspaces.store'), {
            onSuccess: () => {
                setOpen(false);
                reset();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <button 
                    disabled={disabled}
                    className="hover:bg-accent hover:text-accent-foreground flex w-full cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                >
                    <Plus className="h-4 w-4" />
                    Create new workspace
                </button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Create new workspace</DialogTitle>
                </DialogHeader>
                <form onSubmit={submit} className="mt-4 flex flex-col gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="name">Workspace Name</Label>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} disabled={processing} autoFocus />
                        {errors.name && <div className="text-destructive mt-1 text-sm">{errors.name}</div>}
                    </div>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={() => setOpen(false)} disabled={processing}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />}
                            Create Workspace
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        url: '/dashboard',
        icon: LayoutGrid,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Product plan',
        url: 'https://github.com/chetan3460/CanvasCue/blob/main/docs/PHASE_WISE_DEVELOPMENT_PLAN.md',
        icon: BookOpen,
    },
    {
        title: 'GitHub',
        url: 'https://github.com/chetan3460/CanvasCue',
        icon: FolderKanban,
    },
];

export function AppSidebar() {
    const { currentWorkspace, auth } = usePage<SharedData>().props;
    const workspaces = auth.workspaces || [];
    const ownedWorkspacesCount = workspaces.filter((ws: any) => ws.role === 'owner').length;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <div className="border-sidebar-border/70 mx-3 my-2 rounded-md border px-3 py-2 text-sm group-data-[collapsible=icon]:hidden">
                    <div className="text-muted-foreground mb-1 flex items-center justify-between text-xs font-medium">
                        Workspace
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button className="hover:text-foreground text-xs">Switch</button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="start" className="w-48">
                                {workspaces.map((ws: any) => (
                                    <DropdownMenuItem key={ws.id} asChild>
                                        <Link href={`/workspaces/${ws.id}/switch`} method="post" as="button" className="w-full text-left">
                                            {ws.name} {currentWorkspace?.id === ws.id ? ' (Current)' : ''}
                                        </Link>
                                    </DropdownMenuItem>
                                ))}
                                <DropdownMenuItem asChild>
                                    <CreateWorkspaceDialog disabled={ownedWorkspacesCount >= 5} />
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                    <div className="mt-1 truncate font-medium">{currentWorkspace?.name ?? 'No workspace selected'}</div>
                    {currentWorkspace && <div className="text-muted-foreground mt-0.5 text-xs capitalize">{currentWorkspace.role}</div>}
                </div>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
