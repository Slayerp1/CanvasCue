export interface MockCanvas {
    id: string;
    title: string;
    source_url: string;
    domain: string;
    createdAt: string;
    archivedAt: string | null;
    commentsCount: number;
    /** The viewer's unread activity on this canvas (the bell on the card). */
    unreadCount?: number;
    changeRequestsCount?: number;
    approvalCount?: number;
    thumbnailUrl?: string;
    /** The automatic website screenshot failed (site blocked it, or it stayed blank). */
    previewFailed?: boolean;
    normalizedUrl?: string;
    canvasType?: string;
    extensionOnly?: boolean;
    statuses?: {
        resolved: number;
        active: number;
        inProgress: number;
        inReview: number;
    };
    /** Empty for canvases that are not in a project. */
    projectId?: string;
    projectName?: string;
    projectColor?: string | null;
    canArchive?: boolean;
    canRestore?: boolean;
    canUpdate?: boolean;
    viewers?: Array<{
        id: string;
        name: string;
        email: string;
        initials: string;
        time: string;
    }>;
}

export interface MockProject {
    id: string;
    name: string;
    color: string | null;
    archivedAt: string | null;
    canCreateCanvas: boolean;
    canvases: MockCanvas[];
}

export const mockProjects: MockProject[] = [
    {
        id: 'proj_1',
        name: 'Marketing Website',
        color: '#ffbd2e',
        archivedAt: null,
        canCreateCanvas: true,
        canvases: [
            {
                id: 'canvas_1',
                title: 'Landing Page Redesign',
                source_url: 'https://example.com/landing',
                domain: 'example.com',
                createdAt: new Date(Date.now() - 1000 * 60 * 60 * 24 * 2).toISOString(),
                archivedAt: null,
                commentsCount: 12,
                changeRequestsCount: 1,
                approvalCount: 1,
                thumbnailUrl: undefined,
                statuses: { resolved: 0, active: 1, inProgress: 0, inReview: 0 },
                projectId: 'proj_1',
                projectName: 'Marketing Website',
                projectColor: '#ffbd2e',
            },
            {
                id: 'canvas_2',
                title: 'Pricing Page with extremely long title that should truncate elegantly',
                source_url: 'https://example.com/pricing',
                domain: 'example.com',
                createdAt: new Date(Date.now() - 1000 * 60 * 60 * 24 * 5).toISOString(),
                archivedAt: null,
                commentsCount: 3,
                changeRequestsCount: 0,
                thumbnailUrl: undefined,
                statuses: { resolved: 2, active: 0, inProgress: 1, inReview: 0 },
                projectId: 'proj_1',
                projectName: 'Marketing Website',
                projectColor: '#ffbd2e',
            },
            {
                id: 'canvas_3',
                title: 'Old Homepage',
                source_url: 'https://example.com/old-home',
                domain: 'example.com',
                createdAt: new Date(Date.now() - 1000 * 60 * 60 * 24 * 30).toISOString(),
                archivedAt: new Date().toISOString(),
                commentsCount: 45,
                changeRequestsCount: 5,
                thumbnailUrl: undefined,
                statuses: { resolved: 40, active: 2, inProgress: 1, inReview: 2 },
                projectId: 'proj_1',
                projectName: 'Marketing Website',
                projectColor: '#ffbd2e',
            },
        ],
    },
    {
        id: 'proj_2',
        name: 'Dashboard App',
        color: '#27c93f',
        archivedAt: null,
        canCreateCanvas: true,
        canvases: [
            {
                id: 'canvas_4',
                title: 'User Settings',
                source_url: 'https://app.example.com/settings',
                domain: 'app.example.com',
                createdAt: new Date(Date.now() - 1000 * 60 * 60 * 4).toISOString(),
                archivedAt: null,
                commentsCount: 0,
                changeRequestsCount: 0,
                thumbnailUrl: undefined,
                statuses: { resolved: 0, active: 0, inProgress: 0, inReview: 0 },
                projectId: 'proj_2',
                projectName: 'Dashboard App',
                projectColor: '#27c93f',
            },
        ],
    },
];

export const mockCanvases: MockCanvas[] = mockProjects.flatMap((p) => p.canvases);
