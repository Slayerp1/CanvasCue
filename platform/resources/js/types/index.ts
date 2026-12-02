import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    workspaces?: Workspace[];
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
    activities?: Activity[];
    activityCount?: number;
    notifications?: AppNotification[];
    unreadNotificationCount?: number;
    workspaceMembers?: WorkspaceMember[];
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

export interface WorkspaceMember {
    id: string;
    name: string;
    email: string;
    role: string;
}

export interface Workspace {
    id: string;
    name: string;
    slug: string;
    role: string;
    plan_code?: string;
}

export interface Project {
    id: string;
    name: string;
    description: string | null;
    color: string | null;
    visibility: string;
    members?: { id: string; name: string }[];
    archivedAt: string | null;
    createdAt: string | null;
    canvasCount: number;
    canvases: Canvas[];
    canUpdate: boolean;
    canArchive: boolean;
    canRestore: boolean;
    canDelete: boolean;
    canCreateCanvas: boolean;
}

export interface Canvas {
    id: string;
    title: string;
    normalizedUrl: string;
    canvasType?: string;
    extensionOnly?: boolean;
    status: string;
    archivedAt: string | null;
    createdAt: string | null;
    canArchive: boolean;
    canRestore: boolean;
    guestAccessMode?: string;
    guestCommentingEnabled?: boolean;
    feedbackDeadlineAt?: string | null;
    commentsCount?: number;
    thumbnailUrl?: string | null;
}

export interface Activity {
    id: string;
    eventType: string;
    label: string;
    createdAt: string | null;
    actor: {
        name: string;
        email: string | null;
    } | null;
    context?: {
        canvas_title?: string;
        project_name?: string;
        canvas_public_id?: string;
        thread_public_id?: string;
    } | null;
    properties: Record<string, string | number | boolean | null>;
}

export interface AppNotification {
    id: string;
    label: string;
    eventType: string | null;
    actorName: string | null;
    createdAt: string | null;
    readAt: string | null;
    isRead: boolean;
    canvasId: string | null;
    threadId: string | null;
    properties: Record<string, string | number | boolean | null>;
}

export interface CanvasInProject extends Canvas {
    versionsCount: number;
}

export interface ProjectDetail {
    id: string;
    name: string;
    /** Parent projects (outermost first) for breadcrumbs. */
    ancestors?: Array<{ id: string; name: string }>;
    /** Active sub-projects the viewer can see. */
    children?: Array<{ id: string; name: string; canvasCount: number }>;
    canCreateSubproject?: boolean;
    workspaceId?: string;
    description: string | null;
    color: string | null;
    visibility: string;
    archivedAt: string | null;
    createdAt: string | null;
    canvasCount: number;
    canvases: CanvasInProject[];
    canUpdate: boolean;
    canArchive: boolean;
    canRestore: boolean;
    canDelete: boolean;
    canCreateCanvas: boolean;
}

export interface CanvasDetail {
    id: string;
    title: string;
    type: string;
    status: string;
    sourceUrl: string;
    normalizedUrl: string;
    archivedAt: string | null;
    createdAt: string | null;
    project: {
        id: string;
        name: string;
    } | null;
    workspace: {
        id: string;
        name: string;
    };
    renderJobs: RenderJob[];
}

export interface CanvasAssetSource {
    kind: 'image' | 'pdf' | 'email';
    url: string;
    name: string | null;
    width: number | null;
    height: number | null;
    hasThumbnail?: boolean;
    /** Present when this viewer may download the original file. */
    downloadUrl?: string | null;
    /** Image canvases: every image of the shown version, in order (ADR-009). */
    images?: CanvasImageSource[];
    /** Email canvases (ADR-010): header details; recipients are never included. */
    email?: CanvasEmailDetails | null;
}

export interface CanvasEmailDetails {
    subject: string;
    fromName: string | null;
    fromAddress: string | null;
    date: string | null;
    /** Remote images left out for privacy. */
    blockedImages: number;
    /** The email had no HTML part and is shown as plain text. */
    plainText: boolean;
    /** Layout width the message is rendered at; pins are relative to it. */
    width: number;
}

export interface CanvasImageSource {
    id: string;
    name: string | null;
    /** Comment anchor key (`anchor.route.path`) for pins on this image. */
    path: string;
    url: string;
    downloadUrl?: string | null;
    width: number | null;
    height: number | null;
}

export interface CanvasReview {
    id: string;
    title: string;
    type?: string;
    /** Website canvas for a private/intranet site: reviewed only with the browser extension. */
    extensionOnly?: boolean;
    /** Image/PDF canvases: the uploaded file to review instead of a website. */
    asset?: CanvasAssetSource | null;
    status: string;
    sourceUrl: string;
    normalizedUrl: string;
    project: {
        id: string;
        name: string;
    } | null;
    workspace: {
        id: string;
        name: string;
    };
    versions: Array<{
        id: string;
        versionNumber: number;
        name?: string | null;
        status: string;
        createdAt: string;
        /** Comment threads on this version (members only; used to confirm deletes). */
        threadCount?: number;
    }>;
    currentVersion: {
        id: string;
        versionNumber: number;
        name?: string | null;
        /** False for older versions: replies only, no new threads. */
        isLatest?: boolean;
    };
    review: {
        mode: 'browse' | 'comment';
        viewport: 'desktop' | 'tablet' | 'mobile';
        target: {
            strategy: string;
            status: string;
            message: string | null;
            finalUrl: string | null;
            iframe: {
                state: 'not_enabled' | 'candidate' | 'blocked' | 'unknown';
                canAttempt: boolean;
                src: string | null;
                reason: string;
                safeMessage: string;
                sandbox: string[];
            };
            proxy: {
                state: 'not_available' | 'available';
                canAttempt: boolean;
                src: string | null;
                /** Separate-origin proxy (ADR-007): exact origin for postMessage checks. */
                origin?: string | null;
                /** True when the separate-origin proxy serves both Browse and Comment mode. */
                preferred?: boolean;
                reason: string;
                safeMessage: string;
                sandbox: string[];
            };
        };
        counts: {
            totalThreads: number;
            active: number;
            inProgress: number;
            inReview: number;
            resolved: number;
        };
        threadFilter: ReviewThreadFilter;
        threadSort: ReviewThreadSort;
        highlightedThreadId: string | null;
        threads: ReviewThread[];
        assignees: ReviewAssignee[];
        availableLabels: Array<{ id: string; name: string; color: string | null }>;
        mentionSuggestions: ReviewMentionSuggestion[];
        decisions: Array<{
            id: string;
            outcome: 'approved' | 'changes_requested';
            note: string | null;
            actorName: string;
            actorType: 'member' | 'guest';
            createdAt: string;
        }>;
        capabilities: {
            refreshFixtureIframe: boolean;
            refreshPublicIframe: boolean;
            /** Viewer can manage the canvas (Next steps, settings). */
            manage?: boolean;
        };
        /** Present on guest review pages only. */
        guest?: {
            name: string | null;
            /** The guest has not given a name yet; ask before their first comment. */
            needsName: boolean;
            canComment: boolean;
            /** Public-project visitor without a guest link: can read, not take part. */
            viewOnly?: boolean;
            /** Why a guest cannot comment right now (null when they can). */
            commentBlockReason?: 'paused' | 'deadline' | 'closed' | null;
        };
        viewportPresets: ViewportPreset[];
    };
}

export type ReviewVisibility = 'public' | 'team';

export interface ReviewThread {
    id: string;
    /** Permanent per-canvas comment number (creation order); stable across sorting and filtering. */
    number?: number | null;
    updatedAt?: string | null;
    hasScreenshot?: boolean;
    screenshotVersion?: string | null;
    replyCount: number;
    /** True when someone else commented after the viewer last opened this thread (members only). */
    unread?: boolean;
    /** Public ids of users @mentioned in this thread (members only; empty for guests). */
    mentionedUserIds?: string[];
    title: string | null;
    status: ReviewThreadStatus;
    visibility: ReviewVisibility;
    priority: ReviewThreadPriority;
    labels: string[];
    createdAt: string | null;
    creator: {
        name: string;
    };
    assignee: {
        id: string;
        name: string;
    } | null;
    anchor: ReviewDraftAnchor;
    firstComment: {
        body: string;
        authorName: string;
        createdAt: string | null;
        isDeleted: boolean;
    } | null;
    comments: ReviewThreadComment[];
}

export type ReviewThreadStatus = 'open' | 'in_progress' | 'in_review' | 'resolved';
export type ReviewThreadFilter = ReviewThreadStatus | 'all';
export type ReviewThreadSort = 'latest' | 'oldest' | 'priority';
export type ReviewThreadPriority = 'low' | 'normal' | 'high' | 'urgent';

export interface ReviewAssignee {
    id: string;
    name: string;
    role: string;
}

export interface ReviewMentionSuggestion {
    id: string;
    name: string;
    role: string;
    token: string;
}

export interface ReviewCommentAttachment {
    id: string;
    name: string;
    size: number;
    mime: string | null;
    isImage: boolean;
}

export interface ReviewCommentReaction {
    emoji: string;
    count: number;
    /** True when the current viewer reacted with this emoji. */
    reacted: boolean;
}

export interface ReviewThreadComment {
    id: string;
    body: string;
    authorName: string;
    createdAt: string | null;
    editedAt: string | null;
    deletedAt: string | null;
    isDeleted: boolean;
    kind: string | null;
    /** "Suggest text changes": original page text and the proposed replacement. */
    suggestion?: { original: string; suggested: string } | null;
    visibility: ReviewVisibility;
    reactions?: ReviewCommentReaction[];
    attachments?: ReviewCommentAttachment[];
    canUpdate: boolean;
    canDelete: boolean;
}

export interface ReviewTargetBridgeState {
    status: 'waiting' | 'connected' | 'ignored' | 'unavailable';
    type: 'target:ready' | 'target:viewport' | 'target:scroll' | null;
    path: string | null;
    title: string | null;
    viewport: {
        width: number;
        height: number;
    } | null;
    scroll: {
        x: number;
        y: number;
    } | null;
    message: string;
}

/** Element anchor reported by the target bridge when a reviewer clicks in Comment mode. */
export interface ReviewAnchorSelection {
    selector: string;
    offset: { x: number; y: number } | null;
    document: { x: number; y: number } | null;
    text: string | null;
    /** Full text of a plain text element, for "Suggest text changes" (bridge only). */
    editableText?: string | null;
}

export interface ReviewDraftAnchor {
    normalized: {
        x: number;
        y: number;
    };
    viewport: {
        width: number;
        height: number;
        /** Preview mode the comment was left in (newer comments only). */
        mode?: 'desktop' | 'tablet' | 'mobile';
    };
    route: {
        path: string | null;
        title: string | null;
    };
    scroll: {
        x: number;
        y: number;
    } | null;
    selection?: ReviewAnchorSelection;
    /** Element anchor (selector + click offset within the element); null for older comments. */
    element?: { selector: string; offset: { x: number; y: number } } | null;
    /** Absolute document point of the click. */
    document?: { x: number; y: number } | null;
    /** Reviewer's browser context when the comment was left. */
    client?: { browser: string | null; os: string | null; device: 'desktop' | 'tablet' | 'mobile' | null } | null;
}

export interface ViewportPreset {
    id: 'desktop' | 'tablet' | 'mobile';
    label: string;
    width: number;
    height: number;
}

export interface RenderJob {
    id: string;
    type: string;
    status: string;
    targetUrl: string;
    errorCode: string | null;
    safeMessage: string | null;
    createdAt: string | null;
    startedAt: string | null;
    finishedAt: string | null;
}
