import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { BookOpen, FolderKanban, LayoutGrid } from 'lucide-react';
import AppLogo from './app-logo';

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
    const { currentWorkspace } = usePage<SharedData>().props;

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
                    <div className="text-muted-foreground text-xs font-medium">Workspace</div>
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
