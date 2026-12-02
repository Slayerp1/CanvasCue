import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { ShareModal } from '@/components/share-modal';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuShortcut, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { type MockCanvas } from '@/data/mock-canvases';
import { avatarColor, avatarInitials } from '@/lib/avatar';
import { canvasDomain, isAssetCanvasType } from '@/lib/canvas-type';
import {
    Archive,
    ArchiveRestore,
    Bell,
    Check,
    Copy,
    ExternalLink,
    FileCode2,
    FileText,
    FolderInput,
    Globe,
    LoaderCircle,
    Mail,
    MessageSquare,
    Monitor,
    MoreHorizontal,
    Puzzle,
    RefreshCw,
    Settings,
    Share,
    Trash2,
    UserRoundCheck,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';

export interface CanvasCardProps {
    canvas: MockCanvas;
    onOpen?: (canvas: MockCanvas) => void;
    onCopyLink?: (canvas: MockCanvas) => void;
    onShare?: (canvas: MockCanvas) => void;
    onSettings?: (canvas: MockCanvas) => void;
    onMove?: (canvas: MockCanvas) => void;
    onArchive?: (canvas: MockCanvas) => void;
    onUnarchive?: (canvas: MockCanvas) => void;
    onDelete?: (canvas: MockCanvas) => void;
    /** Bulk selection on the dashboard: shows a checkbox on the card when provided. */
    selected?: boolean;
    selectionActive?: boolean;
    onSelectChange?: (canvas: MockCanvas, selected: boolean) => void;
}

export function CanvasCard({
    canvas,
    onOpen,
    onCopyLink,
    onMove,
    onArchive,
    onUnarchive,
    onDelete,
    selected = false,
    selectionActive = false,
    onSelectChange,
}: CanvasCardProps) {
    const [, setIsCopied] = useState(false);
    const [isDropdownOpen, setIsDropdownOpen] = useState(false);
    const [isSettingsOpen, setIsSettingsOpen] = useState(false);
    const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);

    // settings form state
    const [title, setTitle] = useState(canvas.title);
    const [sourceUrl] = useState(canvas.normalizedUrl || canvas.source_url || '');
    const [ownerId, setOwnerId] = useState('');
    const [notificationPreference, setNotificationPreference] = useState('all');

    // initial settings state tracking for change detection
    const [initialTitle, setInitialTitle] = useState(canvas.title);
    const [initialSourceUrl, setInitialSourceUrl] = useState(canvas.normalizedUrl || canvas.source_url || '');
    const [initialOwnerId, setInitialOwnerId] = useState('');
    const [initialNotificationPreference, setInitialNotificationPreference] = useState('all');
    const [clientEmailsEnabled, setClientEmailsEnabled] = useState(true);
    const [initialClientEmailsEnabled, setInitialClientEmailsEnabled] = useState(true);

    // locally displayed state to prevent page reloads from unmounting the dialog
    const [displayedTitle, setDisplayedTitle] = useState(canvas.title);
    const [displayedDomain, setDisplayedDomain] = useState(canvas.domain || '');

    const [members, setMembers] = useState<Array<{ id: string; name: string; email: string; role: string; avatar?: string }>>([]);
    const [isLoadingDetails, setIsLoadingDetails] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');
    const [successMsg, setSuccessMsg] = useState('');
    const [isImageLoaded, setIsImageLoaded] = useState(false);

    const isArchived = canvas.archivedAt !== null;

    const date = canvas.createdAt
        ? new Date(canvas.createdAt).toLocaleDateString('en-US', {
              month: 'short',
              day: 'numeric',
          })
        : '';

    const handleCopy = (e: React.MouseEvent) => {
        e.stopPropagation();

        // Prefer explicit onCopyLink if provided, otherwise fallback to copying the review route directly
        if (onCopyLink) {
            onCopyLink(canvas);
        } else {
            const url = route('canvases.review', canvas.id);
            // route() returns a relative path sometimes depending on Ziggy setup, ensure it's absolute
            const absoluteUrl = url.startsWith('http') ? url : window.location.origin + url;
            navigator.clipboard.writeText(absoluteUrl);
        }

        setIsCopied(true);
        setTimeout(() => setIsCopied(false), 2000);
    };

    useEffect(() => {
        if (isSettingsOpen) {
            setIsLoadingDetails(true);
            setErrorMsg('');
            setSuccessMsg('');
            fetch(route('canvases.settings-details.get', canvas.id))
                .then((res) => res.json())
                .then((data) => {
                    setMembers(data.members || []);
                    setOwnerId(data.owner_id || '');
                    setNotificationPreference(data.notification_preference || 'all');
                    setInitialOwnerId(data.owner_id || '');
                    setInitialNotificationPreference(data.notification_preference || 'all');
                    setClientEmailsEnabled(data.client_emails_enabled !== false);
                    setInitialClientEmailsEnabled(data.client_emails_enabled !== false);
                    setInitialTitle(canvas.title);
                    setInitialSourceUrl(canvas.normalizedUrl || canvas.source_url || '');
                })
                .catch(() => setErrorMsg('Failed to load canvas details.'))
                .finally(() => setIsLoadingDetails(false));
        }
        // Load the settings once per opening; the title and URL are read at that moment on purpose.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [isSettingsOpen, canvas.id]);

    const handleSaveSettings = async (e: React.FormEvent) => {
        e.preventDefault();
        setIsSaving(true);
        setErrorMsg('');
        setSuccessMsg('');

        try {
            const response = await fetch(route('canvases.settings-details.update', canvas.id), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
                },
                body: JSON.stringify({
                    title,
                    source_url: sourceUrl,
                    owner_id: ownerId,
                    notification_preference: notificationPreference,
                    client_emails_enabled: clientEmailsEnabled,
                }),
            });

            const data = await response.json();
            if (response.ok && data.success) {
                setInitialTitle(title);
                setInitialSourceUrl(sourceUrl);
                setInitialOwnerId(ownerId);
                setInitialNotificationPreference(notificationPreference);
                setInitialClientEmailsEnabled(clientEmailsEnabled);
                setDisplayedTitle(title);
                setDisplayedDomain(canvasDomain({ normalizedUrl: sourceUrl, canvasType: canvas.canvasType }));
                setSuccessMsg('Canvas settings saved successfully!');
                setTimeout(() => {
                    setIsSaving(false);
                }, 1000);
                setTimeout(() => {
                    setSuccessMsg('');
                }, 4000);
            } else {
                setErrorMsg(data.message || 'Failed to save settings.');
                setIsSaving(false);
            }
        } catch {
            setErrorMsg('An error occurred while saving.');
            setIsSaving(false);
        }
    };

    const [refreshState, setRefreshState] = useState<'idle' | 'busy'>('idle');
    const [refreshMessage, setRefreshMessage] = useState<string | null>(null);
    const refreshThumbnail = async () => {
        setRefreshState('busy');
        try {
            const response = await fetch(route('canvases.thumbnail.refresh', canvas.id), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
                },
            });
            const data = await response.json().catch(() => ({}));
            setRefreshMessage(data.message ?? (response.ok ? 'Refreshing…' : 'The preview could not be refreshed.'));
        } catch {
            setRefreshMessage('The preview could not be refreshed.');
        } finally {
            setRefreshState('idle');
        }
    };

    // Only CanvasCue's own thumbnails: canvas addresses are never sent to third-party screenshot services.
    const previewUrl = canvas.thumbnailUrl || null;

    return (
        <article className="flex h-full w-full flex-col justify-between pb-4">
            <div className="draggable-card-wrapper can-drag flex flex-1 flex-col" draggable="true">
                <div
                    className={`canvas-image group relative h-52 w-full max-w-full overflow-hidden rounded-lg bg-[#f4f4f4] focus-within:ring-2 focus-within:ring-[#0F766E] focus-within:ring-offset-2 ${isDropdownOpen || selected ? 'ring-2 ring-[#0F766E] ring-offset-2' : ''}`}
                >
                    {onSelectChange && (
                        <div
                            className={`absolute top-3 left-3 z-30 transition-opacity ${selectionActive || selected ? 'opacity-100' : 'opacity-0 group-hover:opacity-100 focus-within:opacity-100'}`}
                        >
                            <Checkbox
                                checked={selected}
                                onCheckedChange={(value) => onSelectChange(canvas, value === true)}
                                aria-label={`Select ${canvas.title}`}
                                data-testid="canvas-select"
                                className="border-gray-400 bg-white shadow-sm data-[state=checked]:border-[#0F766E] data-[state=checked]:bg-[#0F766E] data-[state=checked]:text-white"
                            />
                        </div>
                    )}
                    {/* Inner Image Frame */}
                    <div className="absolute top-1/2 left-1/2 flex h-[calc(100%-20px)] w-[calc(100%-20px)] -translate-x-[50%] -translate-y-[50%] items-center justify-center rounded bg-white object-cover shadow-sm">
                        {previewUrl ? (
                            <>
                                {!isImageLoaded && (
                                    <div className="absolute inset-0 flex items-center justify-center">
                                        <LoaderCircle className="h-6 w-6 animate-spin text-gray-300" />
                                    </div>
                                )}
                                <img
                                    src={previewUrl}
                                    alt={`Thumbnail for ${canvas.title}`}
                                    onLoad={() => setIsImageLoaded(true)}
                                    className={`absolute top-1/2 left-1/2 block h-full w-full -translate-x-[50%] -translate-y-[50%] cursor-pointer rounded object-cover transition-opacity duration-300 ${isImageLoaded ? 'opacity-100' : 'opacity-0'}`}
                                />
                            </>
                        ) : canvas.extensionOnly ? (
                            <div className="flex h-full w-full flex-col items-center justify-center gap-1 rounded bg-slate-50 px-4 text-center text-slate-500">
                                <Puzzle className="mb-1 size-7 text-[#0F766E]" strokeWidth={1.5} aria-hidden="true" />
                                <span className="text-[12px] font-medium text-slate-600 select-none">Reviewed with the browser extension</span>
                                <span className="text-[11px] text-slate-500 select-none">{canvasDomain(canvas)}</span>
                            </div>
                        ) : canvas.canvasType === 'site' ? (
                            <div className="flex h-full w-full flex-col items-center justify-center rounded bg-slate-50 px-4 text-center text-slate-500">
                                <FileCode2 className="mb-2 size-8 text-[#0F766E]" strokeWidth={1.5} aria-hidden="true" />
                                <span className="max-w-full truncate text-[12px] font-medium text-slate-600 select-none">Uploaded site</span>
                            </div>
                        ) : canvas.canvasType === 'email' ? (
                            <div className="flex h-full w-full flex-col items-center justify-center rounded bg-slate-50 px-4 text-center text-slate-500">
                                <Mail className="mb-2 size-8 text-[#0F766E]" strokeWidth={1.5} aria-hidden="true" />
                                <span className="max-w-full truncate text-[12px] font-medium text-slate-600 select-none">Email</span>
                            </div>
                        ) : canvas.canvasType === 'pdf' ? (
                            <div className="flex h-full w-full flex-col items-center justify-center rounded bg-slate-50 text-slate-500">
                                <FileText className="mb-2 size-8 text-[#0F766E]" strokeWidth={1.5} aria-hidden="true" />
                                <span className="text-[12px] font-medium text-slate-500 select-none">PDF document</span>
                            </div>
                        ) : (
                            <div className="flex h-full w-full flex-col items-center justify-center gap-1 rounded bg-slate-50 px-4 text-center text-slate-500">
                                <Globe className="mb-1 size-7 text-slate-400" strokeWidth={1.5} aria-hidden="true" />
                                <span className="max-w-full truncate text-[12px] font-medium text-slate-600 select-none">{canvasDomain(canvas)}</span>
                                <span
                                    className="text-[11px] text-slate-500 select-none"
                                    title={
                                        canvas.previewFailed
                                            ? 'The site blocked the automatic screenshot or showed a blank page. You can still open and review it.'
                                            : undefined
                                    }
                                >
                                    {canvas.previewFailed ? 'Preview unavailable' : 'Preview on its way'}
                                </span>
                            </div>
                        )}
                    </div>
                    <TooltipProvider>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <span className="absolute right-4 bottom-4 z-20 flex flex-col">
                                    <span className="mb-1.5 flex size-6 items-center justify-center overflow-hidden rounded-full border border-emerald-500 bg-emerald-50 text-teal-500 focus-within:ring-2 focus-within:ring-teal-500">
                                        <UserRoundCheck size={15} strokeWidth={2} />
                                    </span>
                                </span>
                            </TooltipTrigger>
                            {canvas.approvalCount ? (
                                <TooltipContent
                                    side="left"
                                    align="center"
                                    sideOffset={8}
                                    className="flex items-center gap-1.5 rounded-md border-gray-200 bg-white px-2 py-1 text-[12px] text-[#292625] shadow-[0_3px_10px_rgba(0,0,0,0.12)]"
                                >
                                    <Check className="size-3.5 text-emerald-500" strokeWidth={2.5} />
                                    {canvas.approvalCount} approval{canvas.approvalCount === 1 ? '' : 's'}
                                </TooltipContent>
                            ) : null}
                        </Tooltip>
                    </TooltipProvider>

                    {/* Hover Overlay */}
                    <div
                        className={`pointer-events-none absolute inset-0 h-full w-full text-center opacity-0 transition-opacity duration-200 ease-in-out group-focus-within:pointer-events-auto group-focus-within:z-10 group-focus-within:bg-[rgba(68,64,60,0.8)] group-focus-within:opacity-100 group-hover:pointer-events-auto group-hover:z-10 group-hover:bg-[rgba(68,64,60,0.8)] group-hover:opacity-100 ${isDropdownOpen ? 'pointer-events-auto z-10 bg-[rgba(68,64,60,0.8)] opacity-100' : ''}`}
                    >
                        <button
                            type="button"
                            onClick={() => onOpen?.(canvas)}
                            className="absolute top-1/2 left-1/2 inline-flex h-[36px] -translate-x-1/2 -translate-y-1/2 items-center gap-2 rounded bg-white px-4 text-[14px] font-semibold text-[#111] shadow transition-transform hover:scale-105 focus:outline-none focus-visible:ring-2 focus-visible:ring-white motion-reduce:transition-none"
                        >
                            <ExternalLink className="-mt-0.5 size-4" strokeWidth={2.5} />
                            Open canvas
                        </button>

                        {/* Quick Action Buttons (Top Right) */}
                        <div className="absolute top-3 right-3 flex items-center gap-1">
                            <TooltipProvider>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <button
                                            type="button"
                                            onClick={handleCopy}
                                            className="grid size-7 place-items-center rounded text-white transition-colors hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                                            aria-label="Copy canvas link"
                                        >
                                            <Copy className="-mt-0.5 size-[1.2em]" strokeWidth={2} />
                                        </button>
                                    </TooltipTrigger>
                                    <TooltipContent side="bottom" className="border-0 bg-[#1a1a1a] px-2 py-1 text-[12px] text-white">
                                        Copy link
                                    </TooltipContent>
                                </Tooltip>
                                <Tooltip>
                                    <ShareModal canvas={canvas}>
                                        <TooltipTrigger asChild>
                                            <button
                                                type="button"
                                                onClick={(e) => e.stopPropagation()}
                                                className="grid size-7 place-items-center rounded text-white transition-colors hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                                                aria-label="Share canvas"
                                            >
                                                <Share className="-mt-0.5 size-[1.2em]" strokeWidth={2} />
                                            </button>
                                        </TooltipTrigger>
                                    </ShareModal>
                                    <TooltipContent side="bottom" className="border-0 bg-[#1a1a1a] px-2 py-1 text-[12px] text-white">
                                        Share canvas
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>

                            <DropdownMenu open={isDropdownOpen} onOpenChange={setIsDropdownOpen}>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        className="grid size-7 place-items-center rounded text-white transition-colors hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                                        aria-label="More options"
                                    >
                                        <MoreHorizontal className="-mt-0.5 size-[1.2em]" strokeWidth={2} />
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-48 border border-[#e5e5e5] bg-white p-1 text-[#111] shadow-lg">
                                    {canvas.canUpdate !== false && (
                                        <>
                                            <DropdownMenuItem
                                                onClick={() => setIsSettingsOpen(true)}
                                                className="cursor-pointer rounded-md px-2 py-1.5 text-sm font-medium text-[#111] focus:bg-gray-100 focus:text-[#111]"
                                            >
                                                <Settings className="mr-2 size-4 text-[#6f6964]" /> Canvas settings{' '}
                                                <DropdownMenuShortcut>S</DropdownMenuShortcut>
                                            </DropdownMenuItem>
                                            {!isArchived && (
                                                <DropdownMenuItem
                                                    onClick={() => onMove?.(canvas)}
                                                    className="cursor-pointer rounded-md px-2 py-1.5 text-sm font-medium text-[#111] focus:bg-gray-100 focus:text-[#111]"
                                                >
                                                    <FolderInput className="mr-2 size-4 text-[#6f6964]" /> Move canvas{' '}
                                                    <DropdownMenuShortcut>M</DropdownMenuShortcut>
                                                </DropdownMenuItem>
                                            )}
                                        </>
                                    )}
                                    {isArchived
                                        ? canvas.canRestore !== false && (
                                              <DropdownMenuItem
                                                  onClick={() => onUnarchive?.(canvas)}
                                                  className="cursor-pointer rounded-md px-2 py-1.5 text-sm font-medium text-[#111] focus:bg-gray-100 focus:text-[#111]"
                                              >
                                                  <ArchiveRestore className="mr-2 size-4 text-[#6f6964]" /> Unarchive canvas{' '}
                                                  <DropdownMenuShortcut>U</DropdownMenuShortcut>
                                              </DropdownMenuItem>
                                          )
                                        : canvas.canArchive !== false && (
                                              <DropdownMenuItem
                                                  onClick={() => onArchive?.(canvas)}
                                                  className="cursor-pointer rounded-md px-2 py-1.5 text-sm font-medium text-[#111] focus:bg-gray-100 focus:text-[#111]"
                                              >
                                                  <Archive className="mr-2 size-4 text-[#6f6964]" /> Archive canvas{' '}
                                                  <DropdownMenuShortcut>A</DropdownMenuShortcut>
                                              </DropdownMenuItem>
                                          )}
                                    {canvas.canUpdate !== false && (
                                        <DropdownMenuItem
                                            onClick={() => setIsDeleteDialogOpen(true)}
                                            className="cursor-pointer rounded-md px-2 py-1.5 text-sm font-medium text-red-600 focus:bg-red-50 focus:text-red-700"
                                        >
                                            <Trash2 className="mr-2 size-4" /> Delete canvas <DropdownMenuShortcut>⌘⌫</DropdownMenuShortcut>
                                        </DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>

                        {/* URL bottom center */}
                        <span className="absolute right-0 bottom-4 left-0 mx-auto text-sm font-medium text-white">{displayedDomain}</span>
                    </div>
                </div>
            </div>

            {/* Details Below */}
            <div className="flex justify-between pt-2" data-testid="canvas-card-details">
                <div className="flex flex-col">
                    <div className="flex items-center text-left">
                        <h3 className="text-left text-sm font-medium text-gray-800">
                            <button
                                type="button"
                                className="hover:bg-gray-150 focus:bg-gray-150 active:bg-gray-150 max-w-[240px] truncate rounded-sm py-1 transition-colors duration-100 ease-in-out focus:outline-none focus-visible:ring-teal-600 focus-visible:ring-offset-2"
                                onClick={() => onOpen?.(canvas)}
                                title={displayedTitle}
                            >
                                {displayedTitle}
                            </button>
                        </h3>
                    </div>
                    <div className="flex items-center text-left">
                        <div className="flex items-center text-sm leading-5 whitespace-nowrap text-[#6f6964]">
                            <span>{date}</span>
                            <span className="mx-1.5" aria-hidden="true">
                                ·
                            </span>
                            {({ image: 'Image', pdf: 'PDF', email: 'Email', site: 'Uploaded site' } as Record<string, string>)[
                                canvas.canvasType ?? ''
                            ] ?? 'Website'}
                            <span className="mx-1.5" aria-hidden="true">
                                ·
                            </span>
                            <TooltipProvider>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <span
                                            className="flex cursor-help items-center rounded-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2"
                                            role="img"
                                            tabIndex={0}
                                            aria-label={`${canvas.commentsCount} comments`}
                                        >
                                            <MessageSquare className="mr-1 size-3.5 shrink-0" strokeWidth={2} />
                                            {canvas.commentsCount}
                                        </span>
                                    </TooltipTrigger>
                                    <TooltipContent
                                        side="top"
                                        align="center"
                                        sideOffset={6}
                                        className="w-[190px] rounded-lg border-gray-200 bg-white px-2.5 py-1 text-[12px] text-[#292625] shadow-[0_6px_18px_rgba(0,0,0,0.14)]"
                                    >
                                        <div className="flex items-center justify-between py-0.5">
                                            <span className="flex items-center gap-2">
                                                <span className="size-2.5 rounded-full bg-emerald-500" />
                                                Resolved
                                            </span>
                                            <span className="text-gray-500">{canvas.statuses?.resolved ?? 0}</span>
                                        </div>
                                        <div className="flex items-center justify-between py-0.5">
                                            <span className="flex items-center gap-2">
                                                <span className="size-2.5 rounded-full bg-[#2563ff]" />
                                                Active
                                            </span>
                                            <span className="text-gray-500">{canvas.statuses?.active ?? 0}</span>
                                        </div>
                                        <div className="flex items-center justify-between py-0.5">
                                            <span className="flex items-center gap-2">
                                                <span className="size-2.5 rounded-full bg-orange-500" />
                                                In Progress
                                            </span>
                                            <span className="text-gray-500">{canvas.statuses?.inProgress ?? 0}</span>
                                        </div>
                                        <div className="flex items-center justify-between py-0.5">
                                            <span className="flex items-center gap-2">
                                                <span className="size-2.5 rounded-full bg-purple-500" />
                                                In Review
                                            </span>
                                            <span className="text-gray-500">{canvas.statuses?.inReview ?? 0}</span>
                                        </div>
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                            {(canvas.unreadCount ?? 0) > 0 && (
                                <>
                                    <span className="mx-1.5" aria-hidden="true">
                                        ·
                                    </span>
                                    <span
                                        className="flex items-center font-medium text-[#e11d74]"
                                        title={`${canvas.unreadCount} unread ${canvas.unreadCount === 1 ? 'update' : 'updates'} for you`}
                                    >
                                        <Bell className="mr-1 size-3.5 shrink-0" strokeWidth={2} aria-hidden="true" />
                                        {canvas.unreadCount}
                                        <span className="sr-only"> unread updates</span>
                                    </span>
                                </>
                            )}
                            {isArchived && (
                                <span className="ml-2 inline-flex items-center rounded-sm bg-[#f2f2f2] px-1.5 py-0.5 text-[11px] font-medium text-[#6f6964]">
                                    Archived
                                </span>
                            )}
                        </div>
                    </div>
                </div>
            </div>

            {/* Radix UI Dialog Settings Modal */}
            <Dialog open={isSettingsOpen} onOpenChange={setIsSettingsOpen}>
                <DialogContent
                    onInteractOutside={(e) => e.preventDefault()}
                    className="max-h-[calc(100dvh-24px)] max-w-[calc(100dvw-24px)] !gap-0 overflow-hidden rounded-xl border border-gray-100 bg-white p-0 shadow-xl sm:max-w-[550px]"
                >
                    <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center rounded-tl-xl rounded-tr-xl border-b border-gray-200 bg-gray-100">
                        <DialogTitle className="mt-4 mb-3 ml-6 text-base font-medium text-gray-800">Canvas Settings</DialogTitle>
                        <DialogDescription className="sr-only">
                            Configure project settings, transfer ownership, or manage notifications.
                        </DialogDescription>
                    </div>

                    <div className="max-h-[calc(100dvh-80px)] overflow-y-auto p-6">
                        {isLoadingDetails ? (
                            <div className="flex h-48 items-center justify-center">
                                <LoaderCircle className="size-6 animate-spin text-[#0F766E]" />
                            </div>
                        ) : (
                            <Tabs defaultValue="edit" className="mt-0">
                                <TabsList className="grid w-full grid-cols-3 rounded-lg bg-gray-100 p-1">
                                    <TabsTrigger value="edit" className="rounded-md py-1.5 text-sm font-medium">
                                        Edit canvas
                                    </TabsTrigger>
                                    <TabsTrigger value="ownership" className="rounded-md py-1.5 text-sm font-medium">
                                        Ownership
                                    </TabsTrigger>
                                    <TabsTrigger value="notifications" className="rounded-md py-1.5 text-sm font-medium">
                                        Notifications
                                    </TabsTrigger>
                                </TabsList>

                                {/* Edit Canvas Tab */}
                                <TabsContent value="edit" className="min-h-[320px] space-y-4 pt-4 text-left">
                                    {(previewUrl || canvas.canvasType !== 'image') && (
                                        <div className="relative mb-5 h-[140px] overflow-hidden rounded-lg border border-gray-300 bg-gray-50">
                                            {previewUrl ? (
                                                <img src={previewUrl} alt="Canvas preview" className="h-full w-full object-cover" />
                                            ) : (
                                                <div className="grid h-full place-items-center text-[12px] text-slate-500">No preview yet</div>
                                            )}
                                            {canvas.canvasType !== 'image' && !canvas.extensionOnly && canvas.canUpdate !== false && (
                                                <button
                                                    type="button"
                                                    onClick={refreshThumbnail}
                                                    disabled={refreshState === 'busy'}
                                                    aria-label="Refresh preview"
                                                    title="Refresh preview"
                                                    className="absolute top-2 right-2 grid size-8 place-items-center rounded-md border border-gray-200 bg-white/90 text-gray-700 shadow-sm hover:bg-white disabled:opacity-50"
                                                >
                                                    <RefreshCw className={`size-4 ${refreshState === 'busy' ? 'animate-spin' : ''}`} />
                                                </button>
                                            )}
                                            {refreshMessage && (
                                                <p
                                                    role="status"
                                                    className="absolute inset-x-2 bottom-2 rounded bg-white/90 px-2 py-1 text-[11px] text-gray-700"
                                                >
                                                    {refreshMessage}
                                                </p>
                                            )}
                                        </div>
                                    )}
                                    <div className="space-y-4">
                                        <div>
                                            <Label className="mb-1.5 block text-left text-sm font-medium text-gray-900">Canvas name</Label>
                                            <Input
                                                value={title}
                                                onChange={(e) => setTitle(e.target.value)}
                                                className="h-10 text-sm focus-visible:ring-[#0F766E]"
                                            />
                                        </div>
                                        <div hidden={isAssetCanvasType(canvas.canvasType) || canvas.canvasType === 'site'}>
                                            <Label className="mb-1.5 block text-left text-sm font-medium text-gray-900">Canvas website URL</Label>
                                            <Input
                                                value={sourceUrl}
                                                disabled
                                                className="h-10 cursor-not-allowed bg-gray-50 text-sm text-gray-500 focus-visible:ring-0"
                                            />
                                            <p className="mt-1.5 text-left text-[11px] text-gray-400">
                                                Edit this field to change the canvas' website URL. This will also move all comments associated with
                                                the previous website URL to the new URL.
                                            </p>
                                        </div>
                                    </div>
                                </TabsContent>

                                {/* Ownership Tab */}
                                <TabsContent value="ownership" className="min-h-[320px] pt-4 text-left">
                                    <p className="text-sm leading-relaxed text-[#4a4a4a]">
                                        Transfer canvas ownership of <strong className="font-semibold text-gray-900">{title}</strong> to another
                                        member of your team.
                                    </p>

                                    <div className="mt-6 max-h-[300px] space-y-4 overflow-y-auto">
                                        {/* Current Owner Info */}
                                        {members
                                            .filter((m) => m.id === ownerId)
                                            .map((owner) => (
                                                <div key={owner.id} className="flex w-full items-center justify-between border-b border-gray-50 py-2">
                                                    <div className="flex items-center">
                                                        <div
                                                            className={`flex h-8 w-8 items-center justify-center overflow-hidden rounded-full text-sm font-medium text-white select-none ${avatarColor(owner.name)}`}
                                                        >
                                                            {owner.avatar ? (
                                                                <img src={owner.avatar} alt={owner.name} className="h-full w-full object-cover" />
                                                            ) : (
                                                                avatarInitials(owner.name)
                                                            )}
                                                        </div>
                                                        <div className="ml-3">
                                                            <p className="text-sm font-semibold text-gray-900">{owner.name}</p>
                                                            <p className="text-xs text-gray-500">{owner.email}</p>
                                                        </div>
                                                    </div>
                                                    <span className="rounded bg-gray-100 px-2 py-0.5 text-[12px] font-semibold text-gray-400">
                                                        Owner
                                                    </span>
                                                </div>
                                            ))}

                                        {/* List other team members to transfer ownership to */}
                                        {members
                                            .filter((m) => m.id !== ownerId)
                                            .map((member) => (
                                                <div
                                                    key={member.id}
                                                    className="flex w-full items-center justify-between border-b border-gray-50 py-2"
                                                >
                                                    <div className="flex items-center">
                                                        <div
                                                            className={`flex h-8 w-8 items-center justify-center overflow-hidden rounded-full text-sm font-medium text-white select-none ${avatarColor(member.name)}`}
                                                        >
                                                            {member.avatar ? (
                                                                <img src={member.avatar} alt={member.name} className="h-full w-full object-cover" />
                                                            ) : (
                                                                avatarInitials(member.name)
                                                            )}
                                                        </div>
                                                        <div className="ml-3">
                                                            <p className="text-sm font-semibold text-gray-900">{member.name}</p>
                                                            <p className="text-xs text-gray-500">{member.email}</p>
                                                        </div>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={() => setOwnerId(member.id)}
                                                        className="text-[12px] font-semibold text-[#0F766E] hover:underline"
                                                    >
                                                        Make owner
                                                    </button>
                                                </div>
                                            ))}

                                        {/* Invite trigger if no other members are found */}
                                        {members.length <= 1 && (
                                            <p className="mt-6 rounded-lg bg-gray-50 py-4 text-center text-sm text-gray-500">
                                                You do not have anyone on your team.{' '}
                                                <a href="/settings/account" className="font-semibold text-[#0F766E] hover:underline">
                                                    Invite people to join.
                                                </a>
                                            </p>
                                        )}
                                    </div>
                                </TabsContent>

                                {/* Notifications Tab */}
                                <TabsContent value="notifications" className="min-h-[320px] space-y-5 pt-4 text-left">
                                    <p className="text-sm text-gray-600">
                                        Adjust canvas notifications for <strong className="font-semibold text-gray-900">{canvas.title}</strong>.
                                    </p>

                                    {/* Mock Notification Illustration Card */}
                                    <div className="flex max-w-sm items-center justify-between gap-4 rounded-xl border border-gray-100 bg-white p-4 shadow-sm">
                                        <div className="flex items-center gap-3">
                                            <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-[#0F766E] text-xs font-bold text-white">
                                                1
                                            </div>
                                            <div className="space-y-1.5">
                                                <div className="flex items-baseline gap-1.5">
                                                    <span className="text-sm font-semibold text-gray-900">Mia</span>
                                                    <span className="text-[10px] font-medium text-gray-400">June 11</span>
                                                </div>
                                                <div className="space-y-1">
                                                    <div className="h-2 w-32 rounded bg-gray-100" />
                                                    <div className="h-2 w-24 rounded bg-gray-100" />
                                                </div>
                                            </div>
                                        </div>
                                        <div className="flex flex-col items-center gap-2">
                                            <Monitor className="size-5 text-gray-400" />
                                            <span className="flex size-5 items-center justify-center rounded-full bg-[#f93c65] text-[10px] leading-none font-bold text-white">
                                                5
                                            </span>
                                        </div>
                                    </div>

                                    <div className="space-y-4 pt-2">
                                        <Label className="mb-2 text-sm font-medium text-gray-700">Show in-app notifications for</Label>
                                        <div className="space-y-2.5">
                                            <label className="flex cursor-pointer items-center gap-3">
                                                <input
                                                    type="radio"
                                                    name="notifications"
                                                    value="all"
                                                    checked={notificationPreference === 'all'}
                                                    onChange={() => setNotificationPreference('all')}
                                                    className="size-4 border-gray-300 text-[#0F766E] focus:ring-[#0F766E]"
                                                />
                                                <span className="text-sm text-gray-700">All activity and comments</span>
                                            </label>
                                            <label className="flex cursor-pointer items-center gap-3">
                                                <input
                                                    type="radio"
                                                    name="notifications"
                                                    value="replies"
                                                    checked={notificationPreference === 'replies'}
                                                    onChange={() => setNotificationPreference('replies')}
                                                    className="size-4 border-gray-300 text-[#0F766E] focus:ring-[#0F766E]"
                                                />
                                                <span className="text-sm text-gray-700">Only replies or activity on my comments</span>
                                            </label>
                                        </div>
                                    </div>

                                    <div className="space-y-2 border-t border-gray-100 pt-4">
                                        <Label className="text-sm font-medium text-gray-700">Clients</Label>
                                        <label className="flex cursor-pointer items-start gap-3">
                                            <Checkbox
                                                checked={clientEmailsEnabled}
                                                onCheckedChange={(value) => setClientEmailsEnabled(value === true)}
                                                data-testid="client-emails-toggle"
                                                className="mt-0.5 size-4 border-gray-300 data-[state=checked]:border-[#0F766E] data-[state=checked]:bg-[#0F766E] data-[state=checked]:text-white"
                                            />
                                            <span>
                                                <span className="block text-sm text-gray-700">Email clients about this canvas</span>
                                                <span className="block text-[12px] text-gray-500">
                                                    Reminders and nudges to people outside your team. Each email has an unsubscribe link.
                                                </span>
                                            </span>
                                        </label>
                                    </div>
                                </TabsContent>

                                {errorMsg && <p className="mt-3 text-[12px] font-medium text-red-600">{errorMsg}</p>}

                                <div className="mt-6 flex justify-end gap-3 border-t border-gray-100 pt-4">
                                    <Button type="button" variant="outline" onClick={() => setIsSettingsOpen(false)} className="h-9 px-4 text-sm">
                                        Cancel
                                    </Button>
                                    <Button
                                        onClick={handleSaveSettings}
                                        disabled={
                                            isSaving ||
                                            (title === initialTitle &&
                                                sourceUrl === initialSourceUrl &&
                                                ownerId === initialOwnerId &&
                                                notificationPreference === initialNotificationPreference &&
                                                clientEmailsEnabled === initialClientEmailsEnabled)
                                        }
                                        className="h-9 bg-[#0F766E] px-4 text-sm text-white transition-colors hover:bg-[#164ff0] disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-400"
                                    >
                                        {isSaving ? 'Saving...' : 'Save changes'}
                                    </Button>
                                </div>
                            </Tabs>
                        )}
                    </div>
                </DialogContent>
            </Dialog>

            {/* Delete Confirmation Modal */}
            <ConfirmationDialog
                open={isDeleteDialogOpen}
                onOpenChange={setIsDeleteDialogOpen}
                title="Delete canvas?"
                description="This will permanently delete the canvas and all its comments. This action cannot be undone. You can archive it instead to keep the data."
                confirmLabel="Delete canvas"
                cancelLabel="Archive instead"
                variant="danger"
                onConfirm={() => {
                    setIsDeleteDialogOpen(false);
                    onDelete?.(canvas);
                }}
                onCancel={() => {
                    setIsDeleteDialogOpen(false);
                    onArchive?.(canvas);
                }}
            />

            {/* Floating Top Right Toast for Settings Save Success */}
            {successMsg && (
                <div className="animate-in fade-in slide-in-from-top-5 fixed top-6 right-6 z-[200] flex max-w-sm min-w-[280px] items-center justify-between gap-3 rounded-md bg-emerald-600 px-4 py-3 text-sm font-medium text-white shadow-lg transition-all duration-300">
                    <span className="leading-snug">{successMsg}</span>
                    <button
                        type="button"
                        onClick={() => setSuccessMsg('')}
                        className="ml-4 cursor-pointer opacity-85 transition-opacity hover:opacity-100"
                        aria-label="Close alert"
                    >
                        <X className="size-3.5" />
                    </button>
                </div>
            )}
        </article>
    );
}
