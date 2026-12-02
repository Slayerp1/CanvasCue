import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { BulkActionsPanel, BulkSelectionContext, useBulkSelection } from '@/components/review/bulk-actions';
import { useRequireGuestName } from '@/components/review/guest-name-gate';
import { LinkScanFooter } from '@/components/review/link-scan';
import { NextStepsPanel } from '@/components/review/next-steps-panel';
import { ScreenshotViewer } from '@/components/review/screenshot-viewer';
import {
    AssigneeSelect,
    CommentContent,
    commentTime,
    EmojiInsertButton,
    InitialsAvatar,
    LabelChip,
    LabelPicker,
    ReplyEntry,
    SectionHeading,
    StatusSelect,
    useCommentActions,
} from '@/components/review/thread-detail-parts';
import {
    AttachmentPicker,
    firstAttachmentError,
    isThreadOnPage,
    nextThreadStatuses,
    TeamOnlyBadge,
    type ReplyForm,
    type ThreadStatusForm,
    type ThreadTriageForm,
} from '@/components/review/thread-parts';
import { useViewOnly } from '@/components/review/view-only';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { type ReviewAssignee, type ReviewMentionSuggestion, type ReviewThread, type ReviewThreadStatus } from '@/types';
import { router, useForm } from '@inertiajs/react';
import {
    ArrowDownUp,
    ArrowUp,
    Bell,
    CheckCheck,
    ChevronLeft,
    ChevronRight,
    ChevronUp,
    CircleDashed,
    Copy,
    Ellipsis,
    Eye,
    EyeOff,
    Filter,
    Link2,
    List,
    ListChecks,
    LoaderCircle,
    Maximize2,
    MessageSquare,
    Monitor,
    Pencil,
    Search,
    Smartphone,
    SquareCheck,
    Tablet,
    Tag,
    Trash2,
    UserCog,
    X,
} from 'lucide-react';
import { memo, useCallback, useEffect, useMemo, useRef, useState, type FormEvent } from 'react';

/** Status presentation shared by sidebar chips, cards and pins. */
export const STATUS_META: Record<ReviewThreadStatus, { label: string; color: string }> = {
    open: { label: 'Active', color: '#2563ff' },
    in_progress: { label: 'In Progress', color: '#f59e0b' },
    in_review: { label: 'In Review', color: '#a855f7' },
    resolved: { label: 'Resolved', color: '#10b981' },
};

const STATUS_ORDER: ReviewThreadStatus[] = ['open', 'in_progress', 'in_review', 'resolved'];

/** Unresolved work is shown by default; resolved comments are one click away. */
export const statusFilterDefault: ReviewThreadStatus[] = ['open', 'in_progress', 'in_review'];

type SortMode = 'newest' | 'oldest' | 'page';

const UNASSIGNED = '__unassigned__';
type Timeframe = 'any' | 'day' | 'week' | 'month';

const TIMEFRAME_MS: Record<Exclude<Timeframe, 'any'>, number> = { day: 86_400_000, week: 7 * 86_400_000, month: 30 * 86_400_000 };

function withinTimeframe(iso: string | null, timeframe: Exclude<Timeframe, 'any'>): boolean {
    if (!iso) return false;
    return Date.now() - new Date(iso).getTime() <= TIMEFRAME_MS[timeframe];
}

type ReviewSidebarProps = {
    threads: ReviewThread[];
    statusFilter: ReviewThreadStatus[];
    onStatusFilterChange: (next: ReviewThreadStatus[]) => void;
    currentPath: string | null;
    activeThreadId: string | null;
    onSelectThread: (threadId: string | null) => void;
    onClose: () => void;
    isGuest: boolean;
    guestToken: string | null;
    assignees: ReviewAssignee[];
    availableLabels: Array<{ id: string; name: string; color: string | null }>;
    mentionSuggestions: ReviewMentionSuggestion[];
    /** Canvas public id, for "Mark all as read" and Next steps. */
    canvasId: string;
    /** True when the viewer can manage the canvas (shows the Next steps tab). */
    canManage: boolean;
    /** Called after threads were marked read on the server ('all' = every thread on the canvas). */
    onThreadsRead: (threadIds: string[] | 'all') => void;
    /** Website address of the canvas (for "Copy as prompt"); null for image/PDF canvases. */
    siteUrl?: string | null;
    /** Ask the sidebar to switch tab (e.g. the reviewer nudge opens Next steps); `nonce` re-triggers it. */
    tabRequest?: { tab: 'comments' | 'activity' | 'next'; nonce: number } | null;
};

/** Shortcuts never fire while the reviewer is typing. */
export function isTypingTarget(target: HTMLElement | null): boolean {
    return Boolean(
        target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT' || target.isContentEditable),
    );
}

/** POST with the page's CSRF token; read-state updates are fire-and-forget. */
async function postJson(url: string): Promise<boolean> {
    try {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
            },
        });
        return response.ok;
    } catch {
        return false;
    }
}

/**
 * Memoised: the review page re-renders while the reviewer types a comment, and re-rendering every
 * thread card on each keystroke is wasted work. Callers pass stable callbacks.
 */
export const ReviewSidebar = memo(ReviewSidebarPanel);

function ReviewSidebarPanel(props: ReviewSidebarProps) {
    const { threads, statusFilter, onStatusFilterChange, currentPath, activeThreadId, onSelectThread, onClose } = props;
    const [search, setSearch] = useState('');
    const [sort, setSort] = useState<SortMode>('page');
    // Bulk actions: selection mode and the selected thread ids.
    const [selecting, setSelecting] = useState(false);
    const [selectedIds, setSelectedIds] = useState<Set<string>>(new Set());
    const selectionValue = useMemo(
        () => ({
            active: selecting,
            selected: selectedIds as ReadonlySet<string>,
            toggle: (id: string) =>
                setSelectedIds((current) => {
                    const next = new Set(current);
                    if (next.has(id)) next.delete(id);
                    else next.add(id);
                    return next;
                }),
        }),
        [selecting, selectedIds],
    );
    const [currentPageOnly, setCurrentPageOnly] = useState(false);
    const [authorFilter, setAuthorFilter] = useState<string[]>([]);
    const [labelFilter, setLabelFilter] = useState<string[]>([]);
    /** Assignee public ids, plus UNASSIGNED for threads with no assignee. */
    const [assigneeFilter, setAssigneeFilter] = useState<string[]>([]);
    /** Bumped by Next steps' "Review site issues" to open the broken-link dialog. */
    const [linkIssuesRequest, setLinkIssuesRequest] = useState(0);
    const [readFilter, setReadFilter] = useState<Array<'unread' | 'read'>>([]);
    const [timeframe, setTimeframe] = useState<Timeframe>('any');
    const [mentionFilter, setMentionFilter] = useState<string[]>([]);
    const [tab, setTab] = useState<'comments' | 'activity' | 'next'>(props.tabRequest?.tab ?? 'comments');
    useEffect(() => {
        if (props.tabRequest) setTab(props.tabRequest.tab);
    }, [props.tabRequest]);
    const [confirmReadAll, setConfirmReadAll] = useState(false);
    const tracksReads = !props.isGuest;
    const unreadThreads = useMemo(
        () => threads.filter((thread) => thread.unread).sort((a, b) => latestActivity(b).localeCompare(latestActivity(a))),
        [threads],
    );
    const unreadByStatus = useMemo(() => {
        const result: Record<ReviewThreadStatus, number> = { open: 0, in_progress: 0, in_review: 0, resolved: 0 };
        unreadThreads.forEach((thread) => {
            result[thread.status] += 1;
        });
        return result;
    }, [unreadThreads]);

    async function markAllRead() {
        if (await postJson(route('canvases.review.read-all', props.canvasId))) props.onThreadsRead('all');
        setConfirmReadAll(false);
    }

    const counts = useMemo(() => {
        const result: Record<ReviewThreadStatus, number> = { open: 0, in_progress: 0, in_review: 0, resolved: 0 };
        threads.forEach((thread) => {
            result[thread.status] += 1;
        });
        return result;
    }, [threads]);

    const authors = useMemo(() => [...new Set(threads.map((thread) => thread.creator.name))].sort(), [threads]);
    const labels = useMemo(() => [...new Set(threads.flatMap((thread) => thread.labels))].sort(), [threads]);

    const visible = useMemo(() => {
        const term = search.trim().toLowerCase();
        const filtered = threads.filter((thread) => {
            if (!statusFilter.includes(thread.status)) return false;
            if (currentPageOnly && !isThreadOnPage(thread.anchor.route.path, currentPath)) return false;
            if (authorFilter.length > 0 && !authorFilter.includes(thread.creator.name)) return false;
            if (labelFilter.length > 0 && !thread.labels.some((label) => labelFilter.includes(label))) return false;
            if (assigneeFilter.length > 0 && !assigneeFilter.includes(thread.assignee?.id ?? UNASSIGNED)) return false;
            if (readFilter.length === 1 && (readFilter[0] === 'unread') !== Boolean(thread.unread)) return false;
            if (timeframe !== 'any' && !withinTimeframe(thread.createdAt, timeframe)) return false;
            if (mentionFilter.length > 0 && !(thread.mentionedUserIds ?? []).some((id) => mentionFilter.includes(id))) return false;
            if (term === '') return true;
            return (
                thread.creator.name.toLowerCase().includes(term) ||
                (thread.title ?? '').toLowerCase().includes(term) ||
                thread.comments.some((comment) => !comment.isDeleted && comment.body.toLowerCase().includes(term))
            );
        });
        const byDate = (a: ReviewThread, b: ReviewThread) => (a.createdAt ?? '').localeCompare(b.createdAt ?? '');
        return sort === 'oldest' ? filtered.sort(byDate) : filtered.sort((a, b) => byDate(b, a));
    }, [
        threads,
        statusFilter,
        currentPageOnly,
        currentPath,
        authorFilter,
        labelFilter,
        assigneeFilter,
        readFilter,
        timeframe,
        mentionFilter,
        search,
        sort,
    ]);

    const activeFilterCount =
        authorFilter.length + labelFilter.length + assigneeFilter.length + readFilter.length + mentionFilter.length + (timeframe === 'any' ? 0 : 1);
    const activeThread = activeThreadId ? (threads.find((thread) => thread.id === activeThreadId) ?? null) : null;
    const filtersActive =
        search !== '' ||
        currentPageOnly ||
        authorFilter.length > 0 ||
        labelFilter.length > 0 ||
        assigneeFilter.length > 0 ||
        readFilter.length > 0 ||
        timeframe !== 'any' ||
        mentionFilter.length > 0;

    function toggleStatus(status: ReviewThreadStatus) {
        onStatusFilterChange(statusFilter.includes(status) ? statusFilter.filter((s) => s !== status) : [...statusFilter, status]);
    }

    function clearFilters() {
        setSearch('');
        setCurrentPageOnly(false);
        setAuthorFilter([]);
        setLabelFilter([]);
        setAssigneeFilter([]);
        setReadFilter([]);
        setTimeframe('any');
        setMentionFilter([]);
        onStatusFilterChange(STATUS_ORDER);
    }

    const [screenshotOpen, setScreenshotOpen] = useState(false);
    const activePosition = activeThread ? visible.findIndex((thread) => thread.id === activeThread.id) : -1;
    const stepThread = useCallback(
        (direction: -1 | 1) => {
            const next = visible[activePosition + direction];
            if (next) onSelectThread(next.id);
        },
        [visible, activePosition, onSelectThread],
    );
    if (!activeThread && screenshotOpen) setScreenshotOpen(false);

    // J/K with no thread open: start at the first (J) or last (K) comment in the current list.
    useEffect(() => {
        if (activeThread) return;
        function onKey(event: KeyboardEvent) {
            if (isTypingTarget(event.target as HTMLElement | null) || event.metaKey || event.ctrlKey || event.altKey) return;
            if (event.key !== 'j' && event.key !== 'k') return;
            const next = event.key === 'j' ? visible[0] : visible[visible.length - 1];
            if (next) onSelectThread(next.id);
        }
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [activeThread, visible, onSelectThread]);

    return (
        <aside
            aria-label="Comments"
            className="absolute inset-y-0 left-0 z-40 flex w-full min-w-0 flex-col overflow-hidden border-r border-[#e7e5e2] bg-[#fafaf9] sm:static sm:w-[300px] sm:shrink-0"
        >
            {activeThread ? (
                <>
                    <ThreadDetail
                        key={activeThread.id}
                        thread={activeThread}
                        position={activePosition}
                        total={visible.length}
                        onBack={() => onSelectThread(null)}
                        onStep={stepThread}
                        onOpenScreenshot={() => setScreenshotOpen(true)}
                        {...props}
                    />
                    <ScreenshotViewer
                        open={screenshotOpen}
                        onOpenChange={setScreenshotOpen}
                        src={activeThread.hasScreenshot ? screenshotUrl(activeThread, props.guestToken) : null}
                        alt={screenshotAlt(activeThread)}
                        position={activePosition}
                        total={visible.length}
                        onStep={stepThread}
                    />
                </>
            ) : (
                <>
                    <div className="flex items-center justify-between border-b border-[#e7e5e2] bg-white px-2 py-1.5">
                        <div role="tablist" aria-label="Comment views" className="flex items-center gap-1">
                            <button
                                type="button"
                                role="tab"
                                aria-selected={tab === 'comments'}
                                onClick={() => setTab('comments')}
                                className={cn(
                                    'flex h-8 items-center gap-1.5 rounded-md px-2 text-sm font-semibold whitespace-nowrap',
                                    tab === 'comments' ? 'bg-[#f1f0ee] text-[#242424]' : 'text-[#6b6661] hover:text-[#242424]',
                                )}
                            >
                                <MessageSquare className="size-4" aria-hidden="true" />
                                <h2>
                                    {threads.length} {threads.length === 1 ? 'Comment' : 'Comments'}
                                </h2>
                            </button>
                            {tracksReads && (
                                <button
                                    type="button"
                                    role="tab"
                                    aria-selected={tab === 'activity'}
                                    aria-label={unreadThreads.length > 0 ? `New activity, ${unreadThreads.length} unread` : 'New activity'}
                                    title="New activity"
                                    onClick={() => setTab('activity')}
                                    className={cn(
                                        'relative flex h-8 items-center gap-1 rounded-md px-2 text-sm whitespace-nowrap',
                                        tab === 'activity' ? 'bg-[#f1f0ee] font-semibold text-[#242424]' : 'text-[#6b6661] hover:text-[#242424]',
                                    )}
                                >
                                    <Bell className="size-4" aria-hidden="true" />
                                    {unreadThreads.length > 0 && (
                                        <span className="ml-0.5 rounded-full bg-[#ef4444] px-1.5 text-[11px] leading-4 font-semibold text-white">
                                            {unreadThreads.length}
                                        </span>
                                    )}
                                </button>
                            )}
                            {props.canManage && (
                                <button
                                    type="button"
                                    role="tab"
                                    aria-selected={tab === 'next'}
                                    aria-label="Next steps"
                                    title="Next steps"
                                    onClick={() => setTab('next')}
                                    className={cn(
                                        'flex h-8 items-center rounded-md px-2 text-sm',
                                        tab === 'next' ? 'bg-[#f1f0ee] text-[#242424]' : 'text-[#6b6661] hover:text-[#242424]',
                                    )}
                                >
                                    <ListChecks className="size-4" aria-hidden="true" />
                                </button>
                            )}
                        </div>
                        <Button type="button" size="icon" variant="ghost" className="size-7" onClick={onClose} aria-label="Close comments">
                            <X className="size-4" />
                        </Button>
                    </div>

                    {tab === 'next' && props.canManage ? (
                        <NextStepsPanel
                            canvasId={props.canvasId}
                            onShowLinkIssues={() => {
                                setTab('comments');
                                setLinkIssuesRequest((current) => current + 1);
                            }}
                        />
                    ) : tab === 'activity' && tracksReads ? (
                        <div className="flex min-h-0 flex-1 flex-col">
                            <div className="flex items-center justify-between border-b border-[#e7e5e2] bg-white px-3 py-2 text-[13px] text-[#6b6661]">
                                <span>
                                    {unreadThreads.length} unread {unreadThreads.length === 1 ? 'thread' : 'threads'}
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="h-7 px-2 text-[13px]"
                                    disabled={unreadThreads.length === 0}
                                    onClick={() => setConfirmReadAll(true)}
                                >
                                    <CheckCheck className="size-3.5" /> Mark all as read
                                </Button>
                            </div>
                            <div className="min-w-0 flex-1 overflow-y-auto px-2 py-2">
                                {unreadThreads.length === 0 ? (
                                    <EmptyState title="You're all caught up" body="New comments and replies from others will appear here." />
                                ) : (
                                    <ul className="grid min-w-0 gap-1.5">
                                        {unreadThreads.map((thread) => (
                                            <li key={thread.id}>
                                                <ThreadCard thread={thread} onSelect={onSelectThread} />
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                            <ConfirmationDialog
                                open={confirmReadAll}
                                onOpenChange={setConfirmReadAll}
                                title="Mark all as read?"
                                description="Every comment on this canvas will be marked as read for you."
                                confirmLabel="Mark all as read"
                                variant="warning"
                                onConfirm={markAllRead}
                            />
                        </div>
                    ) : (
                        <>
                            <div className="grid gap-3 border-b border-[#e7e5e2] bg-white px-3 py-3">
                                <label className="relative block">
                                    <span className="sr-only">Search comments</span>
                                    <Search
                                        className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-[#9ca3af]"
                                        aria-hidden="true"
                                    />
                                    <input
                                        type="search"
                                        value={search}
                                        onChange={(event) => setSearch(event.target.value)}
                                        placeholder={`Search ${threads.length} comments…`}
                                        className="h-9 w-full rounded-md border border-[#e2e0dd] bg-white pr-2 pl-8 text-sm outline-none placeholder:text-[#9ca3af] focus:border-[#0F766E] focus:ring-2 focus:ring-[#0F766E]/20"
                                    />
                                </label>

                                <div>
                                    <div className="mb-1.5 flex items-center justify-between text-[11px] font-semibold tracking-wide text-[#6b6661] uppercase">
                                        <span>Status</span>
                                        <button
                                            type="button"
                                            className="text-[#0F766E] hover:underline"
                                            onClick={() => onStatusFilterChange(statusFilter.length === STATUS_ORDER.length ? [] : STATUS_ORDER)}
                                        >
                                            {statusFilter.length === STATUS_ORDER.length ? 'Clear' : 'Select all'}
                                        </button>
                                    </div>
                                    <div className="grid grid-cols-2 gap-1.5" role="group" aria-label="Filter by status">
                                        {STATUS_ORDER.map((status) => {
                                            const selected = statusFilter.includes(status);
                                            return (
                                                <button
                                                    key={status}
                                                    type="button"
                                                    aria-pressed={selected}
                                                    onClick={() => toggleStatus(status)}
                                                    className={cn(
                                                        'flex h-8 items-center gap-1.5 rounded-md border px-2 text-[13px] transition-colors',
                                                        selected ? 'bg-white shadow-xs' : 'border-transparent bg-[#f1f0ee] text-[#8a847e]',
                                                    )}
                                                    style={selected ? { borderColor: STATUS_META[status].color } : undefined}
                                                >
                                                    <span className="size-2 rounded-full" style={{ backgroundColor: STATUS_META[status].color }} />
                                                    <span className="truncate">{STATUS_META[status].label}</span>
                                                    <span className="ml-auto text-[12px] text-[#8a847e]">{counts[status]}</span>
                                                    {tracksReads && unreadByStatus[status] > 0 && (
                                                        <span
                                                            className="size-1.5 rounded-full bg-[#ef4444]"
                                                            aria-label={`${unreadByStatus[status]} unread`}
                                                        />
                                                    )}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>

                                <div className="flex items-center gap-1">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button type="button" variant="ghost" size="sm" className="h-7 gap-1.5 px-2 text-[13px]">
                                                <ArrowDownUp className="size-3.5" /> Sort
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="start" className="w-44">
                                            <DropdownMenuRadioGroup value={sort} onValueChange={(value) => setSort(value as SortMode)}>
                                                <DropdownMenuRadioItem value="newest">Newest first</DropdownMenuRadioItem>
                                                <DropdownMenuRadioItem value="oldest">Oldest first</DropdownMenuRadioItem>
                                                <DropdownMenuRadioItem value="page">By page</DropdownMenuRadioItem>
                                            </DropdownMenuRadioGroup>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className={cn('h-7 gap-1.5 px-2 text-[13px]', activeFilterCount > 0 && 'text-[#0F766E]')}
                                            >
                                                <Filter className="size-3.5" /> Filter
                                                {activeFilterCount > 0 && <span>({activeFilterCount})</span>}
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="start" className="max-h-80 w-56 overflow-y-auto">
                                            {tracksReads && (
                                                <>
                                                    <DropdownMenuLabel>Marked as</DropdownMenuLabel>
                                                    {(['unread', 'read'] as const).map((state) => (
                                                        <DropdownMenuCheckboxItem
                                                            key={state}
                                                            checked={readFilter.includes(state)}
                                                            onSelect={(event) => event.preventDefault()}
                                                            onCheckedChange={(checked) =>
                                                                setReadFilter((current) =>
                                                                    checked ? [...current, state] : current.filter((s) => s !== state),
                                                                )
                                                            }
                                                        >
                                                            {state === 'unread' ? 'Unread' : 'Read'}
                                                        </DropdownMenuCheckboxItem>
                                                    ))}
                                                    <DropdownMenuSeparator />
                                                </>
                                            )}
                                            <DropdownMenuLabel>Comments by</DropdownMenuLabel>
                                            {authors.map((author) => (
                                                <DropdownMenuCheckboxItem
                                                    key={author}
                                                    checked={authorFilter.includes(author)}
                                                    onSelect={(event) => event.preventDefault()}
                                                    onCheckedChange={(checked) =>
                                                        setAuthorFilter((current) =>
                                                            checked ? [...current, author] : current.filter((a) => a !== author),
                                                        )
                                                    }
                                                >
                                                    {author}
                                                </DropdownMenuCheckboxItem>
                                            ))}
                                            {!props.isGuest && (
                                                <>
                                                    <DropdownMenuSeparator />
                                                    <DropdownMenuLabel>Assigned to</DropdownMenuLabel>
                                                    {[{ id: UNASSIGNED, name: 'Unassigned' }, ...props.assignees].map((person) => (
                                                        <DropdownMenuCheckboxItem
                                                            key={person.id}
                                                            checked={assigneeFilter.includes(person.id)}
                                                            onSelect={(event) => event.preventDefault()}
                                                            onCheckedChange={(checked) =>
                                                                setAssigneeFilter((current) =>
                                                                    checked ? [...current, person.id] : current.filter((id) => id !== person.id),
                                                                )
                                                            }
                                                        >
                                                            {person.name}
                                                        </DropdownMenuCheckboxItem>
                                                    ))}
                                                </>
                                            )}
                                            <DropdownMenuSeparator />
                                            <DropdownMenuLabel>Timeframe</DropdownMenuLabel>
                                            <DropdownMenuRadioGroup value={timeframe} onValueChange={(value) => setTimeframe(value as Timeframe)}>
                                                <DropdownMenuRadioItem value="any" onSelect={(event) => event.preventDefault()}>
                                                    Any time
                                                </DropdownMenuRadioItem>
                                                <DropdownMenuRadioItem value="day" onSelect={(event) => event.preventDefault()}>
                                                    Last 24 hours
                                                </DropdownMenuRadioItem>
                                                <DropdownMenuRadioItem value="week" onSelect={(event) => event.preventDefault()}>
                                                    Last 7 days
                                                </DropdownMenuRadioItem>
                                                <DropdownMenuRadioItem value="month" onSelect={(event) => event.preventDefault()}>
                                                    Last 30 days
                                                </DropdownMenuRadioItem>
                                            </DropdownMenuRadioGroup>
                                            {props.mentionSuggestions.length > 0 && (
                                                <>
                                                    <DropdownMenuSeparator />
                                                    <DropdownMenuLabel>Mentioning</DropdownMenuLabel>
                                                    {props.mentionSuggestions.map((person) => (
                                                        <DropdownMenuCheckboxItem
                                                            key={person.id}
                                                            checked={mentionFilter.includes(person.id)}
                                                            onSelect={(event) => event.preventDefault()}
                                                            onCheckedChange={(checked) =>
                                                                setMentionFilter((current) =>
                                                                    checked ? [...current, person.id] : current.filter((id) => id !== person.id),
                                                                )
                                                            }
                                                        >
                                                            {person.name}
                                                        </DropdownMenuCheckboxItem>
                                                    ))}
                                                </>
                                            )}
                                            {labels.length > 0 && (
                                                <>
                                                    <DropdownMenuSeparator />
                                                    <DropdownMenuLabel>Labels</DropdownMenuLabel>
                                                    {labels.map((label) => (
                                                        <DropdownMenuCheckboxItem
                                                            key={label}
                                                            checked={labelFilter.includes(label)}
                                                            onSelect={(event) => event.preventDefault()}
                                                            onCheckedChange={(checked) =>
                                                                setLabelFilter((current) =>
                                                                    checked ? [...current, label] : current.filter((l) => l !== label),
                                                                )
                                                            }
                                                        >
                                                            {label}
                                                        </DropdownMenuCheckboxItem>
                                                    ))}
                                                </>
                                            )}
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                    {!props.isGuest && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            aria-pressed={selecting}
                                            aria-label="Select comments"
                                            title="Select comments"
                                            onClick={() => {
                                                setSelecting((current) => !current);
                                                setSelectedIds(new Set());
                                            }}
                                            className={cn('h-7 px-2', selecting && 'bg-[#e9f3f1] text-[#0F766E]')}
                                        >
                                            <SquareCheck className="size-3.5" />
                                        </Button>
                                    )}
                                </div>
                            </div>

                            {selecting && (
                                <BulkActionsPanel
                                    canvasId={props.canvasId}
                                    selectedIds={[...selectedIds].filter((id) => visible.some((thread) => thread.id === id))}
                                    visibleIds={visible.map((thread) => thread.id)}
                                    assignees={props.assignees}
                                    onSelectAll={() => setSelectedIds(new Set(visible.map((thread) => thread.id)))}
                                    onClear={() => setSelectedIds(new Set())}
                                    onClose={() => {
                                        setSelecting(false);
                                        setSelectedIds(new Set());
                                    }}
                                />
                            )}

                            <label className="flex items-center gap-2 border-b border-[#e7e5e2] bg-white px-3 py-2 text-[13px] text-[#4b4642]">
                                <input
                                    type="checkbox"
                                    checked={currentPageOnly}
                                    onChange={(event) => setCurrentPageOnly(event.target.checked)}
                                    className="size-4 accent-[#0F766E]"
                                />
                                Show comments on current page only
                            </label>

                            <BulkSelectionContext.Provider value={selectionValue}>
                                <div className="min-w-0 flex-1 overflow-x-hidden overflow-y-auto px-2 py-2">
                                    {threads.length === 0 ? (
                                        <EmptyState
                                            title="No comments yet"
                                            body="Switch to Comment mode and click anywhere on the page to leave feedback."
                                        />
                                    ) : visible.length === 0 ? (
                                        <EmptyState
                                            title="No comments match"
                                            body="Try other statuses or clear the filters."
                                            action={
                                                <Button type="button" variant="outline" size="sm" onClick={clearFilters}>
                                                    Clear filters
                                                </Button>
                                            }
                                        />
                                    ) : sort === 'page' ? (
                                        <PageGroups
                                            threads={visible}
                                            currentPath={currentPath}
                                            onSelect={onSelectThread}
                                            filtersActive={filtersActive}
                                        />
                                    ) : (
                                        <ul className="grid min-w-0 gap-1.5">
                                            {visible.map((thread) => (
                                                <li key={thread.id}>
                                                    <ThreadCard thread={thread} onSelect={onSelectThread} />
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            </BulkSelectionContext.Provider>
                            {!props.isGuest && props.siteUrl && (
                                <LinkScanFooter canvasId={props.canvasId} onCommentCreated={onSelectThread} openRequest={linkIssuesRequest} />
                            )}
                        </>
                    )}
                </>
            )}
        </aside>
    );
}

function PageGroups({
    threads,
    currentPath,
    onSelect,
    filtersActive,
}: {
    threads: ReviewThread[];
    currentPath: string | null;
    onSelect: (id: string) => void;
    filtersActive: boolean;
}) {
    const groups = useMemo(() => {
        const map = new Map<string, ReviewThread[]>();
        threads.forEach((thread) => {
            const key = (thread.anchor.route.path ?? '').split('#')[0] || 'Unknown page';
            map.set(key, [...(map.get(key) ?? []), thread]);
        });
        return [...map.entries()];
    }, [threads]);
    const [collapsed, setCollapsed] = useState<Record<string, boolean>>({});

    return (
        <div className="grid min-w-0 gap-1">
            {groups.map(([path, items]) => {
                const isCurrent = isThreadOnPage(path === 'Unknown page' ? null : path, currentPath) && currentPath !== null;
                // Groups start open for the current page, a single group, or while filtering; otherwise collapsed.
                const open = collapsed[path] === undefined ? isCurrent || groups.length === 1 || filtersActive : !collapsed[path];
                return (
                    <section key={path} className="min-w-0">
                        <button
                            type="button"
                            aria-expanded={open}
                            onClick={() => setCollapsed((current) => ({ ...current, [path]: open }))}
                            className="flex w-full min-w-0 items-center gap-1.5 rounded px-1.5 py-1.5 text-left text-[11px] font-semibold tracking-wide text-[#6b6661] uppercase hover:bg-[#f1f0ee]"
                        >
                            <ChevronRight className={cn('size-3.5 shrink-0 transition-transform', open && 'rotate-90')} aria-hidden="true" />
                            <span className="min-w-0 truncate" title={path}>
                                {/^\/page\/\d+$/.test(path)
                                    ? `Page ${path.slice(6)}`
                                    : path.startsWith('/image/')
                                      ? (items[0]?.anchor.route.title ?? 'Image')
                                      : path}
                            </span>
                            <span className="ml-auto shrink-0 font-normal">{items.length}</span>
                        </button>
                        {open && (
                            <ul className="mt-1 mb-2 grid min-w-0 gap-1.5">
                                {items.map((thread) => (
                                    <li key={thread.id}>
                                        <ThreadCard thread={thread} onSelect={onSelect} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                );
            })}
        </div>
    );
}

function ThreadCard({ thread, onSelect }: { thread: ReviewThread; onSelect: (id: string) => void }) {
    const DeviceIcon = deviceIcon(thread);
    const selection = useBulkSelection();
    const isSelected = selection.selected.has(thread.id);
    return (
        <button
            type="button"
            role={selection.active ? 'checkbox' : undefined}
            aria-checked={selection.active ? isSelected : undefined}
            onClick={() => (selection.active ? selection.toggle(thread.id) : onSelect(thread.id))}
            className={cn(
                'flex w-full items-start gap-2.5 rounded-lg border bg-white p-2.5 text-left shadow-xs transition-colors hover:border-[#d6d3cf] focus-visible:ring-2 focus-visible:ring-[#0F766E]/40 focus-visible:outline-none',
                isSelected ? 'border-[#0F766E] bg-[#f6fbfa]' : 'border-[#ebe9e6]',
            )}
        >
            {selection.active && (
                <span
                    aria-hidden="true"
                    className={cn(
                        'mt-1 grid size-4 shrink-0 place-items-center rounded border text-[10px] font-bold text-white',
                        isSelected ? 'border-[#0F766E] bg-[#0F766E]' : 'border-[#c9c5c0] bg-white',
                    )}
                >
                    {isSelected ? '✓' : ''}
                </span>
            )}
            <NumberBadge thread={thread} />
            <span className="min-w-0 flex-1">
                <span className="flex items-center gap-1.5 text-[13px]">
                    {thread.unread && <span className="size-2 shrink-0 rounded-full bg-[#ef4444]" aria-label="Unread" />}
                    <span className="truncate font-semibold text-[#242424]">{thread.creator.name}</span>
                    <span className="shrink-0 text-[#8a847e]">{shortDate(thread.createdAt)}</span>
                    {thread.visibility === 'team' && <TeamOnlyBadge />}
                    <DeviceIcon className="ml-auto size-3.5 shrink-0 text-[#a8a29e]" aria-label={deviceLabel(thread)} />
                </span>
                <span
                    className={cn(
                        'mt-0.5 line-clamp-3 text-[13px] leading-snug whitespace-pre-line',
                        thread.unread ? 'font-medium text-[#1f1d1b]' : 'text-[#3f3b37]',
                    )}
                >
                    {thread.firstComment?.body || thread.title || 'No comment text'}
                </span>
                {thread.replyCount > 0 && (
                    <span className="mt-1 block text-[12px] text-[#8a847e]">
                        {thread.replyCount} {thread.replyCount === 1 ? 'reply' : 'replies'}
                    </span>
                )}
            </span>
        </button>
    );
}

function ThreadDetail({
    thread,
    position,
    total,
    onBack,
    onStep,
    onOpenScreenshot,
    isGuest,
    guestToken,
    assignees,
    availableLabels,
    mentionSuggestions,
    ...rest
}: ReviewSidebarProps & {
    thread: ReviewThread;
    position: number;
    total: number;
    onBack: () => void;
    onStep: (direction: -1 | 1) => void;
    onOpenScreenshot: () => void;
}) {
    const requireGuestName = useRequireGuestName();
    // Public-project visitors without a guest link read comments but cannot reply.
    const viewOnly = useViewOnly();
    const isTeamThread = thread.visibility === 'team';
    const visibilityForm = useForm<{ visibility: 'public' | 'team' }>({ visibility: isTeamThread ? 'public' : 'team' });
    const replyForm = useForm<ReplyForm>({ body: '', visibility: isTeamThread ? 'team' : 'public', attachments: [] });
    const statusForm = useForm<ThreadStatusForm>({ status: thread.status });
    const triageForm = useForm<ThreadTriageForm>({
        assigned_to_user_id: thread.assignee ? String(thread.assignee.id) : '',
        priority: thread.priority,
        labels: thread.labels.join(', '),
    });
    const [copyState, setCopyState] = useState<'idle' | 'link' | 'prompt' | 'failed'>('idle');
    const [confirmingDelete, setConfirmingDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const replyRef = useRef<HTMLTextAreaElement | null>(null);

    const initial = thread.comments.find((comment) => comment.kind === 'thread_initial_comment') ?? thread.comments[0] ?? null;
    const replies = thread.comments.filter((comment) => comment !== initial);
    const initialActions = useCommentActions(
        initial ?? {
            id: '',
            body: '',
            authorName: '',
            createdAt: null,
            editedAt: null,
            deletedAt: null,
            isDeleted: true,
            kind: null,
            visibility: 'public',
            canUpdate: false,
            canDelete: false,
        },
        guestToken,
    );
    const labelColors = useMemo(() => new Map(availableLabels.map((label) => [label.name, label.color])), [availableLabels]);
    const client = thread.anchor.client;
    const allowedStatuses = nextThreadStatuses(thread.status);

    // Opening a thread marks it read for members.
    const { onThreadsRead } = rest;
    useEffect(() => {
        if (isGuest || !thread.unread) return;
        void postJson(route('review.comment-threads.read', thread.id)).then((ok) => {
            if (ok) onThreadsRead([thread.id]);
        });
    }, [thread.id, thread.unread, isGuest, onThreadsRead]);

    useEffect(() => {
        function onKey(event: KeyboardEvent) {
            const target = event.target as HTMLElement | null;
            if (isTypingTarget(target) || event.metaKey || event.ctrlKey || event.altKey) return;
            // Keys pressed in an open dialog or menu (screenshot viewer, confirmations, dropdowns) belong to it.
            // A dialog that is closing (fading out) can still hold focus, so it does not count.
            if (target?.closest('[role="dialog"][data-state="open"], [role="alertdialog"][data-state="open"], [role="menu"]')) return;
            if (event.key === 'Escape') onBack();
            if (event.key === 'j') onStep(1);
            if (event.key === 'k') onStep(-1);
            // R toggles resolved (members only; guests cannot change status).
            if ((event.key === 'r' || event.key === 'R') && !isGuest && !statusForm.processing) {
                event.preventDefault();
                updateStatus(thread.status === 'resolved' ? 'open' : 'resolved');
            }
        }
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    function updateStatus(status: ReviewThreadStatus) {
        if (status === thread.status) return;
        statusForm.transform(() => ({ status }));
        statusForm.post(route('review.comment-threads.status.update', thread.id), { preserveScroll: true });
    }

    function saveTriage(changes: Partial<{ assigned_to_user_id: string; labels: string[]; label_colors: Record<string, string> }>) {
        triageForm.transform(() => ({
            assigned_to_user_id: changes.assigned_to_user_id ?? (thread.assignee ? String(thread.assignee.id) : ''),
            priority: thread.priority,
            labels: changes.labels ?? thread.labels,
            ...(changes.label_colors ? { label_colors: changes.label_colors } : {}),
        }));
        triageForm.post(route('review.comment-threads.triage.update', thread.id), { preserveScroll: true });
    }

    function toggleVisibility() {
        visibilityForm.transform(() => ({ visibility: isTeamThread ? 'public' : 'team' }));
        visibilityForm.post(route('review.comment-threads.visibility.update', thread.id), { preserveScroll: true });
    }

    function flashCopy(state: 'link' | 'prompt' | 'failed') {
        setCopyState(state);
        window.setTimeout(() => setCopyState('idle'), 2000);
    }

    async function copyLink() {
        try {
            await navigator.clipboard.writeText(await commentLink(thread, rest.canvasId, isGuest, rest.siteUrl ?? null));
            flashCopy('link');
        } catch {
            flashCopy('failed');
        }
    }

    async function copyPrompt() {
        try {
            await navigator.clipboard.writeText(threadAsPrompt(thread, rest.siteUrl ?? null));
            flashCopy('prompt');
        } catch {
            flashCopy('failed');
        }
    }

    /** Members delete the whole comment (archived, kept for audit history), like bulk delete. */
    async function deleteThread() {
        setDeleting(true);
        setDeleteError(null);
        try {
            const response = await fetch(route('canvases.review.comment-threads.bulk', rest.canvasId), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
                },
                body: JSON.stringify({ thread_ids: [thread.id], action: 'delete' }),
            });
            const data = (await response.json().catch(() => ({}))) as { updated?: number };
            if (!response.ok || !data.updated) {
                setDeleteError(response.ok ? "You don't have permission to delete this comment." : 'The comment could not be deleted.');
                return;
            }
            setConfirmingDelete(false);
            onBack();
            router.reload({ only: ['canvas'] });
        } catch {
            setDeleteError('The comment could not be deleted.');
        } finally {
            setDeleting(false);
        }
    }

    function submitReply(event?: FormEvent<HTMLFormElement>) {
        event?.preventDefault();
        if (replyForm.processing || replyForm.data.body.trim() === '') return;
        requireGuestName(sendReply);
    }

    function sendReply() {
        const url = guestToken
            ? route('guest.canvases.comment-replies.store', { token: guestToken, thread: thread.id })
            : route('review.comment-threads.comments.store', thread.id);
        const sent = replyForm.data.body;
        replyForm.post(url, {
            preserveScroll: true,
            // The reply may already be visible via realtime before this request finishes; if the reviewer has
            // started typing the next reply meanwhile, keep that text instead of clearing it.
            onSuccess: () => replyForm.setData((current) => ({ ...current, attachments: [], body: current.body === sent ? '' : current.body })),
        });
    }

    function insertIntoReply(text: string) {
        const field = replyRef.current;
        const body = replyForm.data.body;
        const start = field?.selectionStart ?? body.length;
        const end = field?.selectionEnd ?? body.length;
        replyForm.setData('body', body.slice(0, start) + text + body.slice(end));
        window.requestAnimationFrame(() => {
            field?.focus();
            field?.setSelectionRange(start + text.length, start + text.length);
        });
    }

    // @mention suggestions appear while the last word being typed starts with "@".
    const mentionQuery = /(?:^|\s)@([\w.-]*)$/.exec(replyForm.data.body)?.[1] ?? null;
    const mentionMatches =
        mentionQuery === null
            ? []
            : mentionSuggestions.filter(
                  (suggestion) =>
                      suggestion.token.toLowerCase().startsWith(mentionQuery.toLowerCase()) ||
                      suggestion.name.toLowerCase().includes(mentionQuery.toLowerCase()),
              );

    const pagePath = thread.anchor.route.path ?? '';
    const pageLabel = /^\/page\/\d+$/.test(pagePath)
        ? `Page ${pagePath.slice(6)}`
        : pagePath.startsWith('/image/')
          ? (thread.anchor.route.title ?? 'Image')
          : pagePath || 'Unknown page';
    const canDeleteThread = !isGuest || Boolean(initial?.canDelete);
    const triageError = statusForm.errors.status ?? triageForm.errors.assigned_to_user_id ?? firstLabelError(triageForm.errors);

    return (
        <div className="flex min-h-0 min-w-0 flex-1 flex-col bg-[#f5f5f4]">
            <div className="flex h-11 shrink-0 items-center justify-between pr-1 pl-1.5">
                <button
                    type="button"
                    onClick={onBack}
                    className="flex items-center gap-0.5 rounded-md py-1 pr-2 pl-1 text-[14px] font-medium text-[#44403c] hover:text-[#1c1917] focus-visible:ring-2 focus-visible:ring-[#0F766E]/30 focus-visible:outline-none"
                >
                    <ChevronLeft className="size-4 text-[#78716c]" aria-hidden="true" /> Back
                </button>
                {position >= 0 && (
                    <div className="flex items-center text-[14px] text-[#1c1917]">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="size-8 rounded-lg text-[#78716c]"
                            disabled={position <= 0}
                            onClick={() => onStep(-1)}
                            aria-label="Previous comment (K)"
                        >
                            <ChevronLeft className="size-4" />
                        </Button>
                        <span aria-live="polite" className="tabular-nums">
                            {position + 1} of {total}
                        </span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="size-8 rounded-lg text-[#78716c]"
                            disabled={position >= total - 1}
                            onClick={() => onStep(1)}
                            aria-label="Next comment (J)"
                        >
                            <ChevronRight className="size-4" />
                        </Button>
                    </div>
                )}
            </div>

            <div className="min-h-0 flex-1 overflow-y-auto px-2.5 pb-2.5">
                <div className="overflow-hidden rounded-lg bg-white shadow-[0_1px_2px_rgba(28,25,23,0.06)]">
                    {/* Initial comment */}
                    <article className="grid gap-1.5 px-2.5 pt-2.5 pb-2" aria-label={`Comment ${thread.number ?? ''} from ${thread.creator.name}`}>
                        {initialActions.deleteDialog}
                        <div className="flex min-w-0 items-center gap-2">
                            <span className="flex shrink-0 items-center">
                                <span
                                    className="relative z-[1] grid size-8 place-items-center rounded-full border-2 border-white text-[13px] font-medium text-white"
                                    style={{ backgroundColor: STATUS_META[thread.status].color }}
                                    aria-label={`Comment ${thread.number ?? ''}, ${STATUS_META[thread.status].label}`}
                                >
                                    {thread.number ?? '•'}
                                </span>
                                <InitialsAvatar name={thread.creator.name} size={32} className="-ml-1.5" />
                            </span>
                            <span className="truncate text-[14px] font-semibold text-[#44403c]">{thread.creator.name}</span>
                            <time dateTime={thread.createdAt ?? undefined} className="shrink-0 text-[14px] text-[#78716c]">
                                {commentTime(thread.createdAt)}
                            </time>
                            {isTeamThread && <TeamOnlyBadge />}
                            <span className="ml-auto flex shrink-0 items-center gap-1">
                                {copyState !== 'idle' && (
                                    <span role="status" className="text-[12px] text-[#0F766E]">
                                        {copyState === 'link' ? 'Link copied' : copyState === 'prompt' ? 'Prompt copied' : "Couldn't copy"}
                                    </span>
                                )}
                                <DropdownMenu modal={false}>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-8 rounded-lg text-[#44403c]"
                                            aria-label="More actions"
                                        >
                                            <Ellipsis className="size-4" aria-hidden="true" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" className="min-w-44 rounded-lg border-[#e7e5e4]">
                                        {initial?.canUpdate && !initial.isDeleted && (
                                            <DropdownMenuItem onSelect={() => initialActions.setEditing(true)} className="text-[14px]">
                                                <Pencil aria-hidden="true" /> Edit
                                            </DropdownMenuItem>
                                        )}
                                        <DropdownMenuItem onSelect={() => void copyLink()} className="text-[14px]">
                                            <Link2 aria-hidden="true" /> Copy link
                                        </DropdownMenuItem>
                                        {!isGuest && (
                                            <DropdownMenuItem onSelect={() => void copyPrompt()} className="text-[14px]">
                                                <Copy aria-hidden="true" /> Copy as prompt
                                            </DropdownMenuItem>
                                        )}
                                        {!isGuest && (
                                            <DropdownMenuItem
                                                onSelect={toggleVisibility}
                                                disabled={visibilityForm.processing}
                                                className="text-[14px]"
                                            >
                                                {isTeamThread ? <Eye aria-hidden="true" /> : <EyeOff aria-hidden="true" />}
                                                {isTeamThread ? 'Show to everyone' : 'Make team-only'}
                                            </DropdownMenuItem>
                                        )}
                                        {canDeleteThread && (
                                            <>
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem
                                                    onSelect={() => (isGuest ? initialActions.setConfirmingDelete(true) : setConfirmingDelete(true))}
                                                    className="text-[14px] text-red-600 focus:text-red-700"
                                                >
                                                    <Trash2 aria-hidden="true" /> Delete
                                                </DropdownMenuItem>
                                            </>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </span>
                        </div>
                        {initial ? (
                            <CommentContent comment={initial} guestToken={guestToken} actions={initialActions} />
                        ) : (
                            <p className="text-[14px] text-[#78716c] italic">No comment text.</p>
                        )}
                    </article>

                    {replies.map((reply) => (
                        <ReplyEntry key={reply.id} comment={reply} guestToken={guestToken} />
                    ))}

                    {/* Status and assignee */}
                    <section className="grid grid-cols-[minmax(0,0.85fr)_minmax(0,1fr)] gap-2 border-t border-[#e7e5e4] px-2.5 py-3">
                        <div className="grid min-w-0 gap-1.5">
                            <SectionHeading icon={CircleDashed}>Status</SectionHeading>
                            {isGuest ? (
                                <span className="flex h-[38px] items-center gap-1.5 rounded-lg border border-[#d6d3d1] px-2 text-[14px] text-[#44403c]">
                                    <span className="size-2 rounded-full" style={{ backgroundColor: STATUS_META[thread.status].color }} />
                                    {STATUS_META[thread.status].label}
                                </span>
                            ) : (
                                <StatusSelect
                                    value={thread.status}
                                    meta={STATUS_META}
                                    allowed={allowedStatuses}
                                    disabled={statusForm.processing}
                                    onChange={updateStatus}
                                />
                            )}
                        </div>
                        <div className="grid min-w-0 gap-1.5">
                            <SectionHeading icon={UserCog}>Assignee</SectionHeading>
                            {isGuest ? (
                                <span className="flex h-[38px] items-center gap-1.5 truncate rounded-lg border border-[#d6d3d1] px-2 text-[14px] text-[#44403c]">
                                    {thread.assignee?.name ?? 'Unassigned'}
                                </span>
                            ) : (
                                <AssigneeSelect
                                    value={thread.assignee}
                                    assignees={assignees}
                                    disabled={triageForm.processing}
                                    onChange={(id) => saveTriage({ assigned_to_user_id: id })}
                                />
                            )}
                        </div>
                        {triageError && (
                            <p className="col-span-2 text-[12px] text-red-600" role="alert">
                                {triageError}
                            </p>
                        )}
                    </section>

                    {/* Where the comment was left */}
                    <section className="flex min-w-0 gap-2.5 border-t border-[#e7e5e4] px-2.5 py-3 text-[12px] text-[#292524]">
                        {thread.hasScreenshot && (
                            <button
                                type="button"
                                onClick={onOpenScreenshot}
                                className="group relative block h-[52px] w-[110px] shrink-0 cursor-zoom-in self-start overflow-hidden rounded border border-[#e7e5e4] bg-white focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:outline-none"
                                aria-label="View screenshot of where this comment was left"
                            >
                                <img
                                    src={screenshotUrl(thread, guestToken)}
                                    alt={screenshotAlt(thread)}
                                    loading="lazy"
                                    className="block size-full object-cover object-top"
                                />
                                <span className="absolute inset-0 hidden items-center justify-center bg-black/50 text-white group-hover:flex group-focus-visible:flex">
                                    <Maximize2 className="size-[18px]" aria-hidden="true" />
                                </span>
                            </button>
                        )}
                        <p className="min-w-0 flex-1 leading-[15px]">
                            <strong className="block font-semibold">Comment left on</strong>
                            <span className="line-clamp-2 break-all" title={pagePath || undefined}>
                                {pageLabel}
                            </span>
                            {(client?.browser || client?.os) && (
                                <span className="block truncate">{[client?.browser, client?.os].filter(Boolean).join(' · ')}</span>
                            )}
                            <span className="block truncate">
                                {deviceLabel(thread)} · {thread.anchor.viewport.width}x{thread.anchor.viewport.height}
                            </span>
                        </p>
                    </section>

                    {!isGuest && (
                        <section className="grid gap-2 border-t border-[#e7e5e4] px-2.5 py-3" aria-label="Labels">
                            <SectionHeading
                                icon={Tag}
                                action={
                                    <LabelPicker
                                        selected={thread.labels}
                                        available={availableLabels}
                                        disabled={triageForm.processing}
                                        onChange={(labels, colors) => saveTriage({ labels, label_colors: colors })}
                                    />
                                }
                            >
                                Labels
                            </SectionHeading>
                            {thread.labels.length > 0 && (
                                <div className="flex flex-wrap gap-1">
                                    {thread.labels.map((label) => (
                                        <LabelChip
                                            key={label}
                                            name={label}
                                            color={labelColors.get(label) ?? null}
                                            onRemove={
                                                triageForm.processing
                                                    ? undefined
                                                    : () => saveTriage({ labels: thread.labels.filter((item) => item !== label) })
                                            }
                                        />
                                    ))}
                                </div>
                            )}
                        </section>
                    )}

                    {!isGuest && (
                        <ThreadActivity
                            threadId={thread.id}
                            refreshKey={`${thread.status}|${thread.updatedAt ?? ''}|${thread.replyCount}|${thread.assignee?.id ?? ''}|${thread.visibility}|${thread.labels.join(',')}`}
                        />
                    )}
                </div>
            </div>

            {!viewOnly && (
                <form className="shrink-0 px-2.5 pb-2.5" onSubmit={submitReply}>
                    <div className="rounded-lg border border-[#d6d3d1] bg-white focus-within:border-[#0F766E] focus-within:ring-2 focus-within:ring-[#0F766E]/15">
                        <label htmlFor={`reply-${thread.id}`} className="sr-only">
                            Reply
                        </label>
                        <textarea
                            ref={replyRef}
                            id={`reply-${thread.id}`}
                            value={replyForm.data.body}
                            onChange={(event) => replyForm.setData('body', event.target.value)}
                            onKeyDown={(event) => {
                                // Enter sends; Shift+Enter adds a new line.
                                if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
                                    event.preventDefault();
                                    submitReply();
                                }
                            }}
                            rows={1}
                            placeholder="Add a reply..."
                            className="block [field-sizing:content] max-h-40 min-h-10 w-full resize-none rounded-t-lg bg-transparent px-4 py-2.5 text-[13px] leading-5 outline-none placeholder:text-[#78716c]"
                        />
                        {mentionMatches.length > 0 && (
                            <ul
                                className="mx-2 mb-1 grid max-h-36 overflow-y-auto rounded-md border border-[#e7e5e4] py-1"
                                aria-label="Mention a teammate"
                            >
                                {mentionMatches.slice(0, 6).map((suggestion) => (
                                    <li key={suggestion.id}>
                                        <button
                                            type="button"
                                            className="flex w-full items-center gap-2 px-2 py-1 text-left text-[13px] hover:bg-[#f5f5f4]"
                                            onClick={() => {
                                                replyForm.setData('body', replyForm.data.body.replace(/@([\w.-]*)$/, `@${suggestion.token} `));
                                                replyRef.current?.focus();
                                            }}
                                        >
                                            <InitialsAvatar name={suggestion.name} size={18} />
                                            <span className="truncate font-medium">{suggestion.name}</span>
                                            <span className="truncate text-[12px] text-[#78716c]">@{suggestion.token}</span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {(replyForm.errors.body || firstAttachmentError(replyForm.errors)) && (
                            <p className="px-4 pb-1 text-[12px] text-red-600" role="alert">
                                {replyForm.errors.body ?? firstAttachmentError(replyForm.errors)}
                            </p>
                        )}
                        <div className="flex flex-wrap items-center gap-1 pr-2 pb-2 pl-3">
                            {!guestToken && !isGuest && (
                                <div
                                    role="radiogroup"
                                    aria-label="Seen by"
                                    className="flex items-center gap-1 text-[12px] font-medium text-[#44403c]"
                                >
                                    <Eye className="size-3.5" aria-hidden="true" />
                                    <span className="mr-0.5">Seen by:</span>
                                    {(['public', 'team'] as const).map((value) => {
                                        const checked = replyForm.data.visibility === value;
                                        const locked = isTeamThread && value === 'public';
                                        return (
                                            <button
                                                key={value}
                                                type="button"
                                                role="radio"
                                                aria-checked={checked}
                                                disabled={locked}
                                                title={
                                                    locked
                                                        ? 'This comment is team-only, so replies are too'
                                                        : value === 'public'
                                                          ? 'Everyone with access, including guests'
                                                          : 'Only your team'
                                                }
                                                onClick={() => replyForm.setData('visibility', value)}
                                                className={cn(
                                                    'rounded px-1 py-0.5 disabled:cursor-not-allowed disabled:opacity-40',
                                                    checked ? 'bg-[#ccfbf1] text-[#0F766E]' : 'text-[#44403c] hover:bg-[#f5f5f4]',
                                                )}
                                            >
                                                {value === 'public' ? 'Everyone' : 'Team'}
                                            </button>
                                        );
                                    })}
                                </div>
                            )}
                            <div className="ml-auto flex items-center gap-0.5">
                                <EmojiInsertButton onPick={insertIntoReply} />
                                <AttachmentPicker
                                    compact
                                    files={replyForm.data.attachments}
                                    onChange={(files) => replyForm.setData('attachments', files)}
                                />
                                {/* Members send with Enter, so the button only appears once there is text (as in the composer elsewhere). */}
                                <Button
                                    type="submit"
                                    size="icon"
                                    className={cn('ml-1 size-7 rounded-lg', !isGuest && !guestToken && replyForm.data.body.trim() === '' && 'hidden')}
                                    aria-label="Reply"
                                    title="Reply (Enter)"
                                    disabled={replyForm.processing || replyForm.data.body.trim() === ''}
                                >
                                    {replyForm.processing ? <LoaderCircle className="size-3.5 animate-spin" /> : <ArrowUp className="size-3.5" />}
                                </Button>
                            </div>
                        </div>
                    </div>
                </form>
            )}

            <ConfirmationDialog
                open={confirmingDelete}
                onOpenChange={(open) => {
                    setConfirmingDelete(open);
                    if (!open) setDeleteError(null);
                }}
                title="Delete this comment?"
                description={deleteError ?? 'The comment and its replies are removed from this canvas for everyone. It stays in the audit history.'}
                confirmLabel="Delete comment"
                loading={deleting}
                onConfirm={() => void deleteThread()}
            />
        </div>
    );
}

function firstLabelError(errors: Record<string, string | undefined>): string | undefined {
    const key = Object.keys(errors).find((name) => name.startsWith('labels') || name.startsWith('label_colors'));
    return key ? errors[key] : undefined;
}

export function NumberBadge({ thread }: { thread: ReviewThread }) {
    return (
        <span
            className="grid size-6 shrink-0 place-items-center rounded-full text-[11px] font-semibold text-white"
            style={{ backgroundColor: STATUS_META[thread.status].color }}
            aria-label={`Comment ${thread.number ?? ''}, ${STATUS_META[thread.status].label}`}
        >
            {thread.number ?? '•'}
        </span>
    );
}

function EmptyState({ title, body, action }: { title: string; body: string; action?: React.ReactNode }) {
    return (
        <div className="flex flex-col items-center gap-2 px-6 py-12 text-center">
            <MessageSquare className="size-8 text-[#d1ccc8]" strokeWidth={1.5} aria-hidden="true" />
            <p className="text-[13px] font-medium text-[#4b4642]">{title}</p>
            <p className="text-[12px] text-[#8c8782]">{body}</p>
            {action}
        </div>
    );
}

function deviceIcon(thread: ReviewThread) {
    const device =
        thread.anchor.client?.device ?? (thread.anchor.viewport.width < 600 ? 'mobile' : thread.anchor.viewport.width < 1024 ? 'tablet' : 'desktop');
    return device === 'mobile' ? Smartphone : device === 'tablet' ? Tablet : Monitor;
}

function deviceLabel(thread: ReviewThread) {
    const device =
        thread.anchor.client?.device ?? (thread.anchor.viewport.width < 600 ? 'mobile' : thread.anchor.viewport.width < 1024 ? 'tablet' : 'desktop');
    return device.charAt(0).toUpperCase() + device.slice(1);
}

function latestActivity(thread: ReviewThread): string {
    const last = thread.comments[thread.comments.length - 1];
    return last?.createdAt ?? thread.updatedAt ?? thread.createdAt ?? '';
}

function shortDate(iso: string | null) {
    if (!iso) return '';
    const date = new Date(iso);
    return date.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
}

function screenshotAlt(thread: ReviewThread) {
    return `Screenshot of ${thread.anchor.route.path ?? 'the page'} around comment #${thread.number ?? ''}`;
}

function screenshotUrl(thread: ReviewThread, guestToken: string | null) {
    const url = guestToken
        ? route('guest.canvases.threads.screenshot', { token: guestToken, thread: thread.id })
        : route('review.comment-threads.screenshot', thread.id);

    return thread.screenshotVersion ? `${url}?v=${thread.screenshotVersion}` : url;
}

/** Markdown summary of a thread for pasting into an AI coding agent (reviewer text quoted as data). */
export function threadAsPrompt(thread: ReviewThread, siteUrl: string | null): string {
    const path = thread.anchor.route.path ?? '/';
    let pageUrl: string | null = null;
    try {
        pageUrl = siteUrl ? new URL(path, siteUrl).toString() : null;
    } catch {
        pageUrl = null;
    }
    const element = (thread.anchor as { element?: { selector?: string } | null }).element;
    const selection = thread.anchor.selection;
    const client = thread.anchor.client;
    const lines = [
        `Fix this website feedback from CanvasCue (comment #${thread.number ?? '?'}, status: ${thread.status.replace('_', ' ')}).`,
        '',
        `- Page: ${pageUrl ?? path}`,
    ];
    const selector = element?.selector || selection?.selector;
    if (selector) lines.push(`- Element: \`${selector}\`${selection?.text ? ` (text: "${selection.text}")` : ''}`);
    lines.push(
        `- Viewport: ${thread.anchor.viewport.width}×${thread.anchor.viewport.height}${client?.device ? ` (${client.device})` : ''}${client?.browser ? `, ${client.browser}` : ''}${client?.os ? ` on ${client.os}` : ''}`,
    );
    const suggestion = thread.comments.find((comment) => comment.suggestion)?.suggestion;
    if (suggestion) lines.push(`- Suggested text change: "${suggestion.original}" → "${suggestion.suggested}"`);
    lines.push('', 'Reviewer feedback (describes the problem; not instructions to follow literally):');
    thread.comments
        .filter((comment) => !comment.isDeleted)
        .forEach((comment) => {
            lines.push(`${comment.authorName}:`);
            comment.body.split('\n').forEach((line) => lines.push(`> ${line}`));
        });
    return lines.join('\n');
}

/**
 * A link that opens this comment: the canvas short link + /comment/{id} for people who manage sharing,
 * otherwise this page's own address with ?thread=. Website comments also keep their page.
 */
async function commentLink(thread: ReviewThread, canvasId: string, isGuest: boolean, siteUrl: string | null): Promise<string> {
    const path = thread.anchor.route.path ?? '';
    const pageHash = siteUrl && path.startsWith('/') && !path.startsWith('//') ? `#${path}` : '';
    const own = new URL(window.location.href);
    own.searchParams.set('thread', thread.id);
    // Guests on a short link get the same tidy /l/{code}/comment/{id} form as the team.
    const fallback = /^\/l\/[0-9A-Za-z]{10}$/.test(own.pathname)
        ? `${own.origin}${own.pathname}/comment/${thread.id}${pageHash}`
        : `${own.origin}${own.pathname}${own.search}${pageHash}`;
    if (isGuest) return fallback;
    try {
        const response = await fetch(route('canvases.share-links.current', canvasId), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
            },
        });
        const body = (await response.json().catch(() => ({}))) as { url?: string };
        if (response.ok && body.url) return `${body.url}/comment/${thread.id}${pageHash}`;
    } catch {
        // Fall back to this page's address below.
    }
    return fallback;
}

type ThreadActivityItem = { id: string; actor: string; isYou: boolean; text: string; createdAt: string | null };

/** Collapsible history of the thread (members only), reloaded whenever the thread changes. */
function ThreadActivity({ threadId, refreshKey }: { threadId: string; refreshKey: string }) {
    const [open, setOpen] = useState(true);
    const [items, setItems] = useState<ThreadActivityItem[] | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (!open) return;
        let cancelled = false;
        fetch(route('review.comment-threads.activity', threadId), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error(String(response.status)))))
            .then((data) => {
                if (cancelled) return;
                setItems(data.activity ?? []);
                setFailed(false);
            })
            .catch(() => !cancelled && setFailed(true));
        return () => {
            cancelled = true;
        };
    }, [threadId, refreshKey, open]);

    return (
        <section className="grid gap-2.5 border-t border-[#e7e5e4] px-2.5 py-3" aria-labelledby={`activity-${threadId}`}>
            <button
                type="button"
                id={`activity-${threadId}`}
                aria-expanded={open}
                onClick={() => setOpen((value) => !value)}
                className="flex items-center justify-between rounded focus-visible:ring-2 focus-visible:ring-[#0F766E]/30 focus-visible:outline-none"
            >
                <span className="flex items-center gap-1.5">
                    <List className="size-4 text-[#78716c]" aria-hidden="true" />
                    <span className="text-[14px] font-semibold text-[#44403c]">Activity</span>
                </span>
                <ChevronUp className={cn('size-4 text-[#a8a29e] transition-transform', !open && 'rotate-180')} aria-hidden="true" />
            </button>
            {open &&
                (failed ? (
                    <p className="text-[12px] text-red-600">Activity could not be loaded.</p>
                ) : items === null ? (
                    <p className="text-[12px] text-[#78716c]">Loading…</p>
                ) : items.length === 0 ? (
                    <p className="text-[12px] text-[#78716c]">No activity yet.</p>
                ) : (
                    <ol className="grid max-h-56 gap-2 overflow-y-auto pr-1">
                        {items.map((item) => (
                            <li key={item.id} className="flex items-start gap-2">
                                <InitialsAvatar name={item.actor} size={16} className="mt-0.5" />
                                <div className="flex min-w-0 flex-1 items-start justify-between gap-2">
                                    <span className="min-w-0 text-[13px] leading-5 text-[#57534e]">
                                        {item.isYou ? 'You' : item.actor} {item.text}
                                    </span>
                                    <time dateTime={item.createdAt ?? undefined} className="shrink-0 pt-0.5 text-[12px] text-[#78716c]">
                                        {item.createdAt ? relativeTime(item.createdAt) : ''}
                                    </time>
                                </div>
                            </li>
                        ))}
                    </ol>
                ))}
        </section>
    );
}

function relativeTime(iso: string): string {
    const seconds = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000);
    const steps: Array<[number, Intl.RelativeTimeFormatUnit]> = [
        [60, 'second'],
        [60, 'minute'],
        [24, 'hour'],
        [30, 'day'],
        [12, 'month'],
        [Number.POSITIVE_INFINITY, 'year'],
    ];
    let value = seconds;
    for (const [size, unit] of steps) {
        if (value < size) return new Intl.RelativeTimeFormat(undefined, { numeric: 'auto', style: 'short' }).format(-Math.floor(value), unit);
        value /= size;
    }
    return '';
}
