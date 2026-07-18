import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    currentWorkspace: Workspace | null;
    projects?: Project[];
    projectCount?: number;
    canvasCount?: number;
    canvasFilter?: 'active' | 'archived' | 'all';
    canCreateProjects?: boolean;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

export interface Workspace {
    id: string;
    name: string;
    slug: string;
    role: string;
}

export interface Project {
    id: string;
    name: string;
    description: string | null;
    color: string | null;
    visibility: string;
    archivedAt: string | null;
    createdAt: string | null;
    canvasCount: number;
    canvases: Canvas[];
    canUpdate: boolean;
    canArchive: boolean;
    canRestore: boolean;
    canCreateCanvas: boolean;
}

export interface Canvas {
    id: string;
    title: string;
    normalizedUrl: string;
    status: string;
    archivedAt: string | null;
    createdAt: string | null;
    canArchive: boolean;
    canRestore: boolean;
}
