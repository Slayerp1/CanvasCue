import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { CanvasCard } from '@/components/canvas-card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { type ProjectDetail } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Archive,
    ArrowLeft,
    Calendar,
    ChevronRight,
    Clock,
    Globe,
    LoaderCircle,
    MessageSquare,
    Plus,
    RotateCcw,
    Send,
    Settings,
    Trash2,
    Users,
    X,
} from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface ProjectShowProps {
    project: ProjectDetail;
    canvasFilter: 'active' | 'archived' | 'all';
}

// ---------------------------------------------------------------------------
// EmailReminderPreview – shows a static preview of the reminder email
// ---------------------------------------------------------------------------
function EmailReminderPreview({ projectName, canvasTitle, deadlineAt }: { projectName: string; canvasTitle: string; deadlineAt: string | null }) {
    const deadline = deadlineAt ? new Date(deadlineAt) : null;
    const daysLeft = deadline ? Math.max(0, Math.ceil((deadline.getTime() - Date.now()) / (1000 * 60 * 60 * 24))) : 15;
    const deadlineDateStr = deadline
        ? deadline.toLocaleDateString('en-US', {
              month: 'short',
              day: 'numeric',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          })
        : 'Dec 10, 2024 at 6:52 am';

    return (
        <div className="mt-6">
            <p className="mb-3 text-center text-[11px] font-medium tracking-wider text-[#8c8782] uppercase">Example email reminder</p>
            <div className="rounded-xl border border-[#ece8e4] bg-white p-5 text-[13px] leading-relaxed text-[#4b4642] shadow-sm">
                <p className="mb-3">Hey there,</p>
                <p className="mb-4">
                    Just a quick reminder! <strong className="font-medium text-[#111]">{projectName}</strong> is waiting for your feedback on{' '}
                    <span className="underline">{canvasTitle}</span>. You have{' '}
                    <strong className="font-medium text-[#111]">
                        {daysLeft} {daysLeft === 1 ? 'day' : 'days'} left
                    </strong>{' '}
                    before commenting is paused on {deadlineDateStr}.
                </p>
                <div className="mb-5">
                    <span className="inline-block rounded bg-[#111] px-4 py-2 text-[13px] font-medium text-white">Leave feedback</span>
                </div>
                <p className="mb-0.5 text-[#4b4642]">Cheers,</p>
                <p className="mb-4 text-[#4b4642]">Team CanvasCue</p>
                <div className="flex items-center gap-2 border-t border-[#ece8e4] pt-4">
                    <div className="flex size-6 items-center justify-center rounded-full bg-[#4f77ff] text-[10px] font-bold text-white">C</div>
                    <span className="text-[13px] font-medium text-[#111]">CanvasCue</span>
                </div>
            </div>
        </div>
    );
}

export default function ProjectShow({ project, canvasFilter }: ProjectShowProps) {
    const { auth } = usePage().props as any;
    const [isNewCanvasOpen, setIsNewCanvasOpen] = useState(false);
    const [localCanvasFilter, setLocalCanvasFilter] = useState(canvasFilter);

    const [isEditingName, setIsEditingName] = useState(false);
    const [isEditingDescription, setIsEditingDescription] = useState(false);

    const getQueryParam = (key: string) => {
        if (typeof window === 'undefined') return null;
        return new URLSearchParams(window.location.search).get(key);
    };

    const [isProjectSettingsOpen, setIsProjectSettingsOpen] = useState(() => getQueryParam('settings') === 'open');
    const [settingsTab, setSettingsTab] = useState<'edit' | 'deadlines'>(() => {
        const t = getQueryParam('tab');
        return t === 'deadlines' || t === 'edit' ? t : 'edit';
    });
    const [selectedCanvasIdForDeadline, setSelectedCanvasIdForDeadline] = useState<string | null>(() => getQueryParam('canvas_id'));
    const [deadlineDate, setDeadlineDate] = useState('');
    const [deadlineTime, setDeadlineTime] = useState('');
    const [isSavingDeadline, setIsSavingDeadline] = useState(false);
    const [isRemindersExpanded, setIsRemindersExpanded] = useState(false);
    const [reminder24h, setReminder24h] = useState(true);
    const [reminder1h, setReminder1h] = useState(false);

    // Reminders Sub-view States
    const [showRemindersSubView, setShowRemindersSubView] = useState(false);
    const [remindersTab, setRemindersTab] = useState<'new' | 'queue'>('new');
    const [reminderEmails, setReminderEmails] = useState<string[]>([]);
    const [emailInput, setEmailInput] = useState('');
    const [reminderDate, setReminderDate] = useState('');
    const [reminderTime, setReminderTime] = useState('');
    const [reminderDatesList, setReminderDatesList] = useState<string[]>([]);
    const [canvasReminders, setCanvasReminders] = useState<any[]>([]);
    const [remindersError, setRemindersError] = useState<string | null>(null);

    const fetchReminders = (canvasId: string) => {
        fetch(`/canvases/${canvasId}/reminders`)
            .then((res) => res.json())
            .then((data) => {
                setCanvasReminders(data);
            })
            .catch((err) => console.error('Failed to fetch reminders', err));
    };

    useEffect(() => {
        if (selectedCanvasIdForDeadline) {
            fetchReminders(selectedCanvasIdForDeadline);
        }
    }, [selectedCanvasIdForDeadline]);

    const handleDeleteReminder = (reminderId: number) => {
        router.delete(`/canvases/reminders/${reminderId}`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                if (selectedCanvasIdForDeadline) {
                    fetchReminders(selectedCanvasIdForDeadline);
                }
            },
        });
    };

    const handleCreateReminders = () => {
        if (reminderEmails.length === 0) {
            setRemindersError('Please enter at least one recipient email.');
            return;
        }
        if (reminderDatesList.length === 0) {
            setRemindersError('Please select and add at least one reminder date.');
            return;
        }

        router.post(
            `/canvases/${selectedCanvasIdForDeadline}/reminders`,
            {
                emails: reminderEmails,
                send_ats: reminderDatesList,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setReminderEmails([]);
                    setReminderDatesList([]);
                    setRemindersError(null);
                    setRemindersTab('queue');
                    if (selectedCanvasIdForDeadline) {
                        fetchReminders(selectedCanvasIdForDeadline);
                    }
                },
                onError: (errors) => {
                    const firstErr = Object.values(errors)[0];
                    setRemindersError(typeof firstErr === 'string' ? firstErr : 'Failed to schedule reminders.');
                },
            },
        );
    };

    const handleAddReminderDate = () => {
        if (!reminderDate || !reminderTime) {
            setRemindersError('Please select both day and time.');
            return;
        }

        const [year, month, day] = reminderDate.split('-');
        const [hours, minutes] = reminderTime.split(':');
        const localDate = new Date(Number(year), Number(month) - 1, Number(day), Number(hours), Number(minutes));

        if (localDate.getTime() <= Date.now()) {
            setRemindersError('Reminder dates should be in the future.');
            return;
        }

        const isoStr = localDate.toISOString();
        if (reminderDatesList.includes(isoStr)) {
            setRemindersError('This date/time has already been added.');
            return;
        }

        setReminderDatesList([...reminderDatesList, isoStr]);
        setReminderDate('');
        setReminderTime('');
        setRemindersError(null);
    };

    const getDaysLeft = (reminderDateStr?: string) => {
        const canvas = project.canvases.find((c) => c.id === selectedCanvasIdForDeadline);
        if (!canvas?.feedbackDeadlineAt) return 'X';

        const deadline = new Date(canvas.feedbackDeadlineAt);
        const baseline = reminderDateStr ? new Date(reminderDateStr) : new Date();
        const diffTime = deadline.getTime() - baseline.getTime();
        const diffDays = Math.max(0, Math.ceil(diffTime / (1000 * 60 * 60 * 24)));
        return diffDays;
    };

    const formatEmailPreviewDeadline = () => {
        const canvas = project.canvases.find((c) => c.id === selectedCanvasIdForDeadline);
        if (!canvas?.feedbackDeadlineAt) return 'Dec 10, 2024 at 6:52am';
        const d = new Date(canvas.feedbackDeadlineAt);
        const month = d.toLocaleDateString('en-US', { month: 'short' });
        const day = d.getDate();
        const year = d.getFullYear();
        const hours12 = d.getHours() % 12 || 12;
        const ampm = d.getHours() >= 12 ? 'pm' : 'am';
        const minutes = String(d.getMinutes()).padStart(2, '0');
        return `${month} ${day}, ${year} at ${hours12}:${minutes}${ampm}`;
    };

    const formatReminderDateTime = (dateStr: string) => {
        try {
            const d = new Date(dateStr);
            const month = d.toLocaleDateString('en-US', { month: 'short' });
            const day = d.getDate();
            const year = d.getFullYear();
            const hours12 = d.getHours() % 12 || 12;
            const ampm = d.getHours() >= 12 ? 'pm' : 'am';
            const minutes = String(d.getMinutes()).padStart(2, '0');
            return `${month} ${day}, ${year} at ${hours12}:${minutes}${ampm}`;
        } catch (e) {
            return dateStr;
        }
    };

    const formatCreationText = (createdAtStr: string) => {
        try {
            const d = new Date(createdAtStr);
            const hours12 = d.getHours() % 12 || 12;
            const ampm = d.getHours() >= 12 ? 'pm' : 'am';
            const minutes = String(d.getMinutes()).padStart(2, '0');
            return `on ${hours12}:${minutes} ${ampm.toUpperCase()}`;
        } catch (e) {
            return '';
        }
    };

    const updateUrlParams = (open: boolean, canvasId: string | null, tab: string) => {
        if (typeof window === 'undefined') return;
        const url = new URL(window.location.href);
        if (open) {
            url.searchParams.set('settings', 'open');
            url.searchParams.set('tab', tab);
        } else {
            url.searchParams.delete('settings');
            url.searchParams.delete('tab');
            url.searchParams.delete('canvas_id');
        }
        if (open && canvasId) {
            url.searchParams.set('canvas_id', canvasId);
        } else {
            url.searchParams.delete('canvas_id');
        }
        window.history.replaceState({}, '', url.toString());
    };

    const handleSetSettingsOpen = (open: boolean) => {
        setIsProjectSettingsOpen(open);
        updateUrlParams(open, selectedCanvasIdForDeadline, settingsTab);
    };

    const handleSetSettingsTab = (tab: 'edit' | 'deadlines') => {
        setSettingsTab(tab);
        updateUrlParams(isProjectSettingsOpen, selectedCanvasIdForDeadline, tab);
    };

    const handleSetSelectedCanvasId = (canvasId: string | null) => {
        setSelectedCanvasIdForDeadline(canvasId);
        updateUrlParams(isProjectSettingsOpen, canvasId, settingsTab);
    };

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const handlePopState = () => {
            const open = getQueryParam('settings') === 'open';
            const tab = getQueryParam('tab') === 'deadlines' ? 'deadlines' : 'edit';
            const canvasId = getQueryParam('canvas_id');
            setIsProjectSettingsOpen(open);
            setSettingsTab(tab);
            setSelectedCanvasIdForDeadline(canvasId);
        };
        window.addEventListener('popstate', handlePopState);
        return () => window.removeEventListener('popstate', handlePopState);
    }, []);

    const getTimezoneName = () => {
        try {
            return (
                new Intl.DateTimeFormat('en-US', { timeZoneName: 'long' }).formatToParts(new Date()).find((part) => part.type === 'timeZoneName')
                    ?.value ?? 'Local Time'
            );
        } catch (e) {
            return 'Local Time';
        }
    };

    const getTodayDateString = () => {
        const today = new Date();
        const yyyy = today.getFullYear();
        const mm = String(today.getMonth() + 1).padStart(2, '0');
        const dd = String(today.getDate()).padStart(2, '0');
        return `${yyyy}-${mm}-${dd}`;
    };

    const formatDeadlineText = (dateStr: string, timeStr: string) => {
        if (!dateStr || !timeStr) return '';
        try {
            const [year, month, day] = dateStr.split('-');
            const [hours, minutes] = timeStr.split(':');
            const d = new Date(Number(year), Number(month) - 1, Number(day), Number(hours), Number(minutes));
            const monthName = d.toLocaleDateString('en-US', { month: 'long' });
            const dayNum = d.getDate();
            const yearNum = d.getFullYear();
            let suffix = 'th';
            if (dayNum === 1 || dayNum === 21 || dayNum === 31) suffix = 'st';
            else if (dayNum === 2 || dayNum === 22) suffix = 'nd';
            else if (dayNum === 3 || dayNum === 23) suffix = 'rd';
            const hours12 = d.getHours() % 12 || 12;
            const ampm = d.getHours() >= 12 ? 'pm' : 'am';
            const minutesStr = String(d.getMinutes()).padStart(2, '0');
            return `${monthName} ${dayNum}${suffix} ${yearNum} at ${hours12}:${minutesStr}${ampm}`;
        } catch (e) {
            return '';
        }
    };

    const formatToastText = (dateStr: string, timeStr: string) => {
        if (!dateStr || !timeStr) return '';
        try {
            const [year, month, day] = dateStr.split('-');
            const [hours, minutes] = timeStr.split(':');
            const d = new Date(Number(year), Number(month) - 1, Number(day), Number(hours), Number(minutes));
            const weekday = d.toLocaleDateString('en-US', { weekday: 'long' });
            const monthName = d.toLocaleDateString('en-US', { month: 'long' });
            const dayNum = d.getDate();
            const yearNum = d.getFullYear();
            let suffix = 'th';
            if (dayNum === 1 || dayNum === 21 || dayNum === 31) suffix = 'st';
            else if (dayNum === 2 || dayNum === 22) suffix = 'nd';
            else if (dayNum === 3 || dayNum === 23) suffix = 'rd';
            const hours12 = d.getHours() % 12 || 12;
            const ampm = d.getHours() >= 12 ? 'pm' : 'am';
            const minutesStr = String(d.getMinutes()).padStart(2, '0');
            return `${weekday}, ${monthName} ${dayNum}${suffix} ${yearNum}, at ${hours12}:${minutesStr}${ampm}`;
        } catch (e) {
            return '';
        }
    };

    const updateForm = useForm({
        name: project.name,
        description: project.description ?? '',
        redirect_back: true,
    });

    useEffect(() => {
        if (selectedCanvasIdForDeadline) {
            const canvas = project.canvases.find((c) => c.id === selectedCanvasIdForDeadline);
            if (canvas) {
                if (canvas.feedbackDeadlineAt) {
                    const d = new Date(canvas.feedbackDeadlineAt);
                    const dateStr = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
                    const timeStr = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
                    setDeadlineDate(dateStr);
                    setDeadlineTime(timeStr);
                } else {
                    setDeadlineDate('');
                    setDeadlineTime('');
                }
            }
        }
    }, [selectedCanvasIdForDeadline, project.canvases]);

    useEffect(() => {
        updateForm.setData({
            name: project.name,
            description: project.description ?? '',
            redirect_back: true,
        });
    }, [project.name, project.description]);

    const handleNameSave = () => {
        setIsEditingName(false);
        const nameVal = updateForm.data.name.trim();
        if (!nameVal) {
            updateForm.setData('name', project.name);
            return;
        }
        if (nameVal === project.name) return;

        updateForm.patch(route('projects.update', project.id), {
            preserveScroll: true,
        });
    };

    const handleDescriptionSave = () => {
        setIsEditingDescription(false);
        const descVal = updateForm.data.description.trim();
        if (descVal === (project.description ?? '')) return;

        updateForm.patch(route('projects.update', project.id), {
            preserveScroll: true,
        });
    };

    const handleSettingsProjectSave = (e: React.FormEvent) => {
        e.preventDefault();
        updateForm.patch(route('projects.update', project.id), {
            preserveScroll: true,
            onSuccess: () => {
                handleSetSettingsOpen(false);
            },
        });
    };

    const handleSaveDeadline = (e: React.FormEvent) => {
        e.preventDefault();
        const canvas = project.canvases.find((c) => c.id === selectedCanvasIdForDeadline);
        if (!canvas) return;

        let combinedIso: string | null = null;
        if (deadlineDate && deadlineTime) {
            const [year, month, day] = deadlineDate.split('-');
            const [hours, minutes] = deadlineTime.split(':');
            const localDate = new Date(Number(year), Number(month) - 1, Number(day), Number(hours), Number(minutes));
            combinedIso = localDate.toISOString();
        }

        router.post(
            route('canvases.settings.update', canvas.id),
            {
                guest_access_mode: canvas.guestAccessMode ?? 'disabled',
                guest_commenting_enabled: canvas.guestCommentingEnabled ?? false,
                feedback_deadline_at: combinedIso,
                timezone_name: getTimezoneName(),
                timezone_identifier: Intl.DateTimeFormat().resolvedOptions().timeZone,
            },
            {
                preserveScroll: true,
                preserveState: () => true,
                onStart: () => setIsSavingDeadline(true),
                onFinish: () => setIsSavingDeadline(false),
            },
        );
    };

    const handleDeleteDeadline = () => {
        const canvas = project.canvases.find((c) => c.id === selectedCanvasIdForDeadline);
        if (!canvas) return;

        router.post(
            route('canvases.settings.update', canvas.id),
            {
                guest_access_mode: canvas.guestAccessMode ?? 'disabled',
                guest_commenting_enabled: canvas.guestCommentingEnabled ?? false,
                feedback_deadline_at: null,
                timezone_name: getTimezoneName(),
                timezone_identifier: Intl.DateTimeFormat().resolvedOptions().timeZone,
            },
            {
                preserveScroll: true,
                preserveState: () => true,
                onSuccess: () => {
                    setDeadlineDate('');
                    setDeadlineTime('');
                },
            },
        );
    };

    const handleSaveReminders = () => {
        const canvas = project.canvases.find((c) => c.id === selectedCanvasIdForDeadline);
        if (!canvas) return;

        router.post(
            route('canvases.settings.update', canvas.id),
            {
                guest_access_mode: canvas.guestAccessMode ?? 'disabled',
                guest_commenting_enabled: canvas.guestCommentingEnabled ?? false,
                feedback_deadline_at: canvas.feedbackDeadlineAt,
                reminders_updated: true,
            },
            {
                preserveScroll: true,
                preserveState: () => true,
                onSuccess: () => {
                    setIsRemindersExpanded(false);
                },
            },
        );
    };

    const archiveForm = useForm({});
    const restoreForm = useForm({});

    const isArchived = project.archivedAt !== null;

    const filterTabs: { label: string; value: 'active' | 'archived' | 'all' }[] = [
        { label: 'Active', value: 'active' },
        { label: 'Archived', value: 'archived' },
        { label: 'All', value: 'all' },
    ];

    return (
        <AppSidebarShell activePage="project">
            <Head title={project.name} />

            <div className="mx-auto max-w-[1200px] px-8 py-8">
                {/* Breadcrumb */}
                <nav className="flex items-center gap-2 text-[13px] text-[#8c8782]" aria-label="Breadcrumb">
                    <Link href={route('dashboard')} className="transition-colors hover:text-[#111]">
                        Home
                    </Link>
                    <span>›</span>
                    <span className="max-w-xs truncate font-medium text-[#111]">{project.name}</span>
                </nav>

                {/* Project header */}
                <div className="mt-6 flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-3">
                            {project.color && <div className="size-4 shrink-0 rounded-full" style={{ backgroundColor: project.color }} />}
                            {isEditingName ? (
                                <input
                                    type="text"
                                    value={updateForm.data.name}
                                    onChange={(e) => updateForm.setData('name', e.target.value)}
                                    onBlur={handleNameSave}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') handleNameSave();
                                        if (e.key === 'Escape') {
                                            updateForm.setData('name', project.name);
                                            setIsEditingName(false);
                                        }
                                    }}
                                    autoFocus
                                    className="rounded border border-[#2563ff] bg-white px-2 py-0.5 text-[22px] font-semibold text-[#111] outline-none focus:ring-1 focus:ring-[#2563ff]"
                                />
                            ) : (
                                <h1
                                    onClick={() => project.canUpdate && !isArchived && setIsEditingName(true)}
                                    className={`truncate text-[22px] font-semibold text-[#111] ${
                                        project.canUpdate && !isArchived ? '-ml-1 cursor-pointer rounded px-1 transition hover:bg-gray-50' : ''
                                    }`}
                                >
                                    {project.name}
                                </h1>
                            )}
                            {isArchived && (
                                <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-medium text-amber-800">Archived</span>
                            )}
                        </div>
                        {isEditingDescription ? (
                            <input
                                type="text"
                                value={updateForm.data.description}
                                onChange={(e) => updateForm.setData('description', e.target.value)}
                                onBlur={handleDescriptionSave}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') handleDescriptionSave();
                                    if (e.key === 'Escape') {
                                        updateForm.setData('description', project.description ?? '');
                                        setIsEditingDescription(false);
                                    }
                                }}
                                autoFocus
                                className="mt-2 w-full max-w-2xl rounded border border-[#2563ff] bg-white px-2.5 py-1 text-[14px] text-[#6f6964] outline-none focus:ring-1 focus:ring-[#2563ff]"
                            />
                        ) : (
                            <p
                                onClick={() => project.canUpdate && !isArchived && setIsEditingDescription(true)}
                                className={`mt-2 max-w-2xl text-[14px] text-[#6f6964] ${
                                    project.canUpdate && !isArchived ? '-ml-1 cursor-pointer rounded px-1 transition hover:bg-gray-50' : ''
                                }`}
                            >
                                {project.description || (project.canUpdate && !isArchived ? 'No description. Click to add one.' : '')}
                            </p>
                        )}
                        <div className="mt-3 flex items-center gap-3 text-[13px] text-[#8c8782]">
                            <div className="flex items-center gap-1.5">
                                {project.visibility === 'restricted' ? (
                                    <Users className="size-3.5" strokeWidth={1.75} />
                                ) : (
                                    <Globe className="size-3.5" strokeWidth={1.75} />
                                )}
                                <span className="capitalize">{project.visibility} access</span>
                            </div>
                            <span>·</span>
                            <span>
                                {project.canvasCount} canvas{project.canvasCount !== 1 ? 'es' : ''}
                            </span>
                        </div>
                    </div>

                    {/* Action cluster */}
                    <div className="flex flex-wrap items-center gap-2">
                        {project.canUpdate && (
                            <button
                                type="button"
                                onClick={() => {
                                    handleSetSettingsTab('edit');
                                    handleSetSelectedCanvasId(null);
                                    handleSetSettingsOpen(true);
                                }}
                                className="inline-flex items-center gap-2 rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2 text-[13px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                            >
                                <Settings className="size-4" strokeWidth={1.75} />
                                Settings
                            </button>
                        )}
                        {!isArchived && project.canArchive && (
                            <button
                                type="button"
                                disabled={archiveForm.processing}
                                onClick={() => archiveForm.post(route('projects.archive', project.id), { preserveScroll: true })}
                                className="inline-flex items-center gap-2 rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2 text-[13px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed] disabled:opacity-50"
                            >
                                <Archive className="size-4" strokeWidth={1.75} />
                                Archive project
                            </button>
                        )}
                        {isArchived && project.canRestore && (
                            <button
                                type="button"
                                disabled={restoreForm.processing}
                                onClick={() => restoreForm.post(route('projects.restore', project.id), { preserveScroll: true })}
                                className="inline-flex items-center gap-2 rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2 text-[13px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed] disabled:opacity-50"
                            >
                                <RotateCcw className="size-4" strokeWidth={1.75} />
                                Restore project
                            </button>
                        )}
                        {project.canCreateCanvas && !isArchived && (
                            <button type="button" id="new-canvas-btn" onClick={() => setIsNewCanvasOpen(true)} className="btn-primary gap-2">
                                <Plus className="size-4" strokeWidth={2.5} />
                                New canvas
                            </button>
                        )}
                    </div>
                </div>

                {/* Divider */}
                <div className="mt-8 border-t border-[#ece8e4]" />

                {/* Canvas filter tabs + count */}
                <div className="mt-6 flex items-center justify-between gap-4">
                    <div className="flex items-center gap-1 rounded-lg bg-[#f3f1ef] p-1">
                        {filterTabs.map((tab) => (
                            <Link
                                key={tab.value}
                                href={route('projects.show', { project: project.id, canvas_filter: tab.value })}
                                className={`rounded-md px-3 py-1.5 text-[13px] font-medium transition-colors ${
                                    localCanvasFilter === tab.value ? 'bg-white text-[#111] shadow-sm' : 'text-[#6f6964] hover:text-[#111]'
                                }`}
                                onClick={() => setLocalCanvasFilter(tab.value)}
                                preserveScroll
                            >
                                {tab.label}
                            </Link>
                        ))}
                    </div>
                    <span className="text-[13px] text-[#8c8782]">
                        {project.canvases.length} result{project.canvases.length !== 1 ? 's' : ''}
                    </span>
                </div>

                {/* Canvas grid */}
                <section className="mt-6" aria-label="Project canvases">
                    {project.canvases.length === 0 ? (
                        <EmptyCanvasState isArchived={isArchived} canCreate={project.canCreateCanvas} onNewCanvas={() => setIsNewCanvasOpen(true)} />
                    ) : (
                        <div className="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                            {project.canvases.map((canvas) => (
                                <CanvasCard
                                    key={canvas.id}
                                    canvas={
                                        {
                                            ...canvas,
                                            projectName: project.name,
                                            projectColor: project.color,
                                            projectId: project.id,
                                        } as any
                                    }
                                />
                            ))}
                        </div>
                    )}
                </section>
            </div>

            {/* New Canvas Modal */}
            <NewCanvasModal open={isNewCanvasOpen} onClose={() => setIsNewCanvasOpen(false)} projectId={project.id} projectName={project.name} />

            {/* Project Settings Modal */}
            <Dialog open={isProjectSettingsOpen} onOpenChange={handleSetSettingsOpen}>
                <DialogContent className="overflow-hidden rounded-2xl border border-[#ece8e4] p-0 sm:max-w-[540px]">
                    <DialogHeader
                        className={`flex flex-row items-center justify-between border-b border-[#ece8e4] px-6 py-5 transition-colors duration-150 ${selectedCanvasIdForDeadline || showRemindersSubView ? 'bg-[#fbfaf9]' : 'bg-white'}`}
                    >
                        <div className="flex flex-col gap-1">
                            {showRemindersSubView ? (
                                <>
                                    <DialogTitle className="sr-only">Deadline Reminders</DialogTitle>
                                    <button type="button" onClick={() => setShowRemindersSubView(false)} className="settings-back-button">
                                        <ArrowLeft className="size-4" />
                                        Back to Feedback Deadline
                                    </button>
                                </>
                            ) : selectedCanvasIdForDeadline ? (
                                <>
                                    <DialogTitle className="sr-only">Feedback Deadline</DialogTitle>
                                    <button type="button" onClick={() => handleSetSelectedCanvasId(null)} className="settings-back-button">
                                        <ArrowLeft className="size-4" />
                                        Back to Project Settings
                                    </button>
                                </>
                            ) : (
                                <DialogTitle className="text-[16px] font-semibold text-[#111]">Project Settings</DialogTitle>
                            )}
                        </div>
                    </DialogHeader>

                    {!selectedCanvasIdForDeadline && (
                        <div className="border-b border-[#ece8e4] bg-[#fbfaf9] px-6 py-3">
                            <div className="inline-flex gap-1 rounded-lg bg-[#f0efed] p-1">
                                <button
                                    type="button"
                                    onClick={() => handleSetSettingsTab('edit')}
                                    className={`rounded-md px-3.5 py-1.5 text-[13px] font-medium transition-all ${
                                        settingsTab === 'edit' ? 'bg-white text-[#111] shadow-sm' : 'text-[#6f6964] hover:text-[#111]'
                                    }`}
                                >
                                    Edit project
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleSetSettingsTab('deadlines')}
                                    className={`rounded-md px-3.5 py-1.5 text-[13px] font-medium transition-all ${
                                        settingsTab === 'deadlines' ? 'bg-white text-[#111] shadow-sm' : 'text-[#6f6964] hover:text-[#111]'
                                    }`}
                                >
                                    Deadlines & Reminders
                                </button>
                            </div>
                        </div>
                    )}

                    <div className="max-h-[calc(100vh-180px)] overflow-y-auto px-6 py-5 md:max-h-[620px]">
                        {/* Tab Content: Edit Project */}
                        {!selectedCanvasIdForDeadline && settingsTab === 'edit' && (
                            <form onSubmit={handleSettingsProjectSave} className="space-y-4">
                                <div>
                                    <label className="mb-1.5 block text-[13px] font-medium text-[#262626]" htmlFor="proj-name">
                                        Project name
                                    </label>
                                    <input
                                        id="proj-name"
                                        type="text"
                                        value={updateForm.data.name}
                                        onChange={(e) => updateForm.setData('name', e.target.value)}
                                        className="w-full rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2.5 text-[14px] text-[#111] transition focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20 focus:outline-none"
                                        required
                                    />
                                </div>

                                <div>
                                    <label className="mb-1.5 block text-[13px] font-medium text-[#262626]" htmlFor="proj-desc">
                                        Project description
                                    </label>
                                    <textarea
                                        id="proj-desc"
                                        value={updateForm.data.description}
                                        onChange={(e) => updateForm.setData('description', e.target.value)}
                                        rows={4}
                                        className="w-full rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2.5 text-[14px] text-[#111] transition focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20 focus:outline-none"
                                    />
                                </div>

                                <div className="flex items-center justify-end gap-3 pt-3">
                                    <button
                                        type="button"
                                        onClick={() => handleSetSettingsOpen(false)}
                                        className="rounded-lg border border-[#dedbd8] bg-white px-4 py-2 text-[14px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                                    >
                                        Cancel
                                    </button>
                                    <button type="submit" disabled={updateForm.processing} className="btn-primary disabled:opacity-50">
                                        Save changes
                                    </button>
                                </div>
                            </form>
                        )}

                        {/* Tab Content: Deadlines & Reminders */}
                        {!selectedCanvasIdForDeadline && settingsTab === 'deadlines' && (
                            <div className="space-y-4">
                                {project.canvases.length === 0 ? (
                                    <div className="flex flex-col items-center justify-center rounded-xl border border-dashed border-[#dedbd8] bg-[#fbfaf9] py-12 text-center">
                                        <div className="grid size-10 place-items-center rounded-lg border border-dashed border-[#c4c0bb] text-[#8c8782]">
                                            <Calendar className="size-5" />
                                        </div>
                                        <p className="mt-3 text-[13px] text-[#8c8782]">No canvases in this project.</p>
                                    </div>
                                ) : (
                                    <div>
                                        <p className="mb-3 text-[13px] text-[#6f6964]">
                                            Select a canvas to set a feedback deadline and schedule reminders.
                                        </p>
                                        <div className="max-h-[300px] divide-y divide-[#ece8e4] overflow-y-auto rounded-lg border border-[#ece8e4]">
                                            {project.canvases.map((c) => (
                                                <div
                                                    key={c.id}
                                                    onClick={() => handleSetSelectedCanvasId(c.id)}
                                                    className="group relative flex cursor-pointer items-center gap-3 p-3 transition-colors hover:bg-gray-50"
                                                >
                                                    {c.thumbnailUrl || c.normalizedUrl ? (
                                                        <img
                                                            src={
                                                                c.thumbnailUrl ||
                                                                `https://api.microlink.io?url=${encodeURIComponent(c.normalizedUrl)}&screenshot=true&embed=screenshot.url`
                                                            }
                                                            alt={c.title}
                                                            className="h-10 w-16 rounded border border-[#ece8e4] object-cover"
                                                        />
                                                    ) : (
                                                        <div className="grid h-10 w-16 place-items-center rounded border border-[#ece8e4] bg-[#fbfaf9] text-[#8c8782]">
                                                            <Globe className="size-5" />
                                                        </div>
                                                    )}
                                                    <div className="min-w-0 flex-1">
                                                        <h4 className="truncate text-sm font-medium text-[#111]">{c.title}</h4>
                                                        <p className="mt-0.5 flex items-center gap-1 text-sm text-[#8c8782]">
                                                            <span>
                                                                {c.createdAt
                                                                    ? new Date(c.createdAt).toLocaleDateString('en-US', {
                                                                          month: 'short',
                                                                          day: 'numeric',
                                                                          year: 'numeric',
                                                                      })
                                                                    : ''}
                                                            </span>
                                                            <span>·</span>
                                                            <span>Website</span>
                                                            <span>·</span>
                                                            <span className="flex items-center gap-1">
                                                                <MessageSquare className="size-3.5" />
                                                                {c.commentsCount ?? 0}
                                                            </span>
                                                        </p>
                                                    </div>

                                                    {/* Hover Overlay */}
                                                    <div className="absolute inset-0 flex items-center justify-center bg-[rgba(68,64,60,0.8)] opacity-0 transition-opacity duration-200 group-hover:opacity-100">
                                                        <span className="inline-flex h-[36px] items-center rounded-lg bg-white px-4 text-[13px] font-semibold text-[#111] shadow transition-transform select-none hover:scale-105">
                                                            Select this canvas
                                                        </span>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}

                        {/* Selected Canvas Deadline Form */}
                        {selectedCanvasIdForDeadline && (
                            <div className="space-y-6">
                                {!showRemindersSubView ? (
                                    <form onSubmit={handleSaveDeadline} className="space-y-6">
                                        <div className="space-y-3">
                                            <h3 className="text-[15px] font-semibold text-[#111]">Feedback deadline</h3>
                                            <p className="text-[13px] text-[#6f6964]">
                                                Schedule a deadline in the future to automatically pause commenting.
                                            </p>

                                            <div className="flex flex-wrap gap-3">
                                                <div className="relative min-w-[180px] flex-1">
                                                    <input
                                                        type="date"
                                                        value={deadlineDate}
                                                        onChange={(e) => setDeadlineDate(e.target.value)}
                                                        min={getTodayDateString()}
                                                        className="w-full rounded-lg border border-[#dedbd8] bg-white py-2 pl-3.5 pr-10 text-[14px] text-[#111] transition focus:border-[#4f77ff] focus:ring-2 focus:ring-[#4f77ff]/20 focus:outline-none"
                                                        required
                                                    />
                                                    <Calendar className="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-[#8c8782]" />
                                                </div>
                                                <div className="relative min-w-[140px] flex-1">
                                                    <input
                                                        type="time"
                                                        value={deadlineTime}
                                                        onChange={(e) => setDeadlineTime(e.target.value)}
                                                        className="w-full rounded-lg border border-[#dedbd8] bg-white py-2 pl-3.5 pr-10 text-[14px] text-[#111] transition focus:border-[#4f77ff] focus:ring-2 focus:ring-[#4f77ff]/20 focus:outline-none"
                                                        required
                                                    />
                                                    <Clock className="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-[#8c8782]" />
                                                </div>
                                            </div>

                                            <p className="text-[12px] text-[#8c8782]">{getTimezoneName()}</p>

                                            {deadlineDate && deadlineTime && (
                                                <p className="rounded-lg border border-[#d1e7dd] bg-[#f8fffb] px-3.5 py-2.5 text-[12px] leading-relaxed text-[#0f5132]">
                                                    Commenting has been set to pause on{' '}
                                                    <strong>{formatDeadlineText(deadlineDate, deadlineTime)}</strong>, {getTimezoneName()}
                                                </p>
                                            )}

                                            <div className="flex items-center gap-3 pt-2">
                                                <button type="submit" className="btn-primary disabled:opacity-50" disabled={isSavingDeadline}>
                                                    {isSavingDeadline ? (
                                                        <span className="flex items-center gap-2">
                                                            <LoaderCircle className="size-4 animate-spin" />
                                                            Saving...
                                                        </span>
                                                    ) : project.canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.feedbackDeadlineAt ? (
                                                        'Update deadline'
                                                    ) : (
                                                        'Set deadline'
                                                    )}
                                                </button>

                                                {project.canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.feedbackDeadlineAt && (
                                                    <button
                                                        type="button"
                                                        onClick={handleDeleteDeadline}
                                                        disabled={isSavingDeadline}
                                                        className="rounded-lg border border-[#dedbd8] bg-white px-4 py-2 text-[13px] font-medium text-[#c92a2a] transition-colors hover:bg-[#fff5f5] disabled:opacity-50"
                                                    >
                                                        Delete deadline
                                                    </button>
                                                )}
                                            </div>
                                        </div>

                                        <div className="space-y-3 border-t border-[#ece8e4] pt-4">
                                            <h4 className="text-[13px] font-medium text-[#111]">Automated reminders</h4>
                                            <p className="text-[13px] text-[#6f6964]">
                                                Schedule automated reminders to follow up with anyone for their review.
                                            </p>
                                            {project.canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.feedbackDeadlineAt ? (
                                                <div className="space-y-2">
                                                    {canvasReminders.length > 0 && (
                                                        <div className="flex items-center gap-2 rounded-lg bg-blue-50 px-3.5 py-2.5 text-[13px] text-blue-600">
                                                            <svg className="size-4 shrink-0" viewBox="0 0 20 20" fill="currentColor">
                                                                <path fillRule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z" clipRule="evenodd" />
                                                            </svg>
                                                            <span>
                                                                There {canvasReminders.length === 1 ? 'is' : 'are'}{' '}
                                                                <strong className="font-medium">{canvasReminders.length}</strong>{' '}
                                                                {canvasReminders.length === 1 ? 'reminder' : 'reminders'} in the reminder queue.
                                                            </span>
                                                        </div>
                                                    )}
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setShowRemindersSubView(true);
                                                            if (canvasReminders.length > 0) {
                                                                setRemindersTab('queue');
                                                            } else {
                                                                setRemindersTab('new');
                                                            }
                                                        }}
                                                        className="inline-flex items-center gap-1 text-[13px] font-medium text-[#4f77ff] hover:underline focus:outline-none"
                                                    >
                                                        {canvasReminders.length > 0 ? 'View reminders' : 'Schedule reminders'}
                                                        <ChevronRight className="size-3.5" />
                                                    </button>
                                                </div>
                                            ) : (
                                                <p className="text-[12px] italic text-[#8c8782]">
                                                    You can add a reminder once a feedback deadline has been set above.
                                                </p>
                                            )}
                                        </div>
                                    </form>
                                ) : (
                                    <div className="space-y-4">
                                        <div>
                                            <h3 className="text-gray text-base font-medium">Deadline reminders</h3>
                                            <nav className="-mb-px flex w-full" aria-label="Tabs">
                                                <button
                                                    type="button"
                                                    onClick={() => setRemindersTab('new')}
                                                    className={`w-1/2 border-b-2 px-1 py-4 text-center text-sm font-medium focus:outline-none ${
                                                        remindersTab === 'new'
                                                            ? 'border-blue-500 text-blue-600'
                                                            : 'border-gray-200 text-gray-600 hover:border-gray-300 hover:text-gray-700'
                                                    }`}
                                                >
                                                    New reminder
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => setRemindersTab('queue')}
                                                    className={`flex w-1/2 items-center justify-center border-b-2 px-1 py-4 text-center text-sm font-medium focus:outline-none ${
                                                        remindersTab === 'queue'
                                                            ? 'border-blue-500 text-blue-600'
                                                            : 'border-gray-200 text-gray-600 hover:border-gray-300 hover:text-gray-700'
                                                    }`}
                                                >
                                                    <span>Reminder queue</span>
                                                    {canvasReminders.length > 0 && (
                                                        <span className="ml-2">
                                                            <div className="inline-flex h-4 min-w-[18px] items-center justify-center rounded-full bg-gray-100 px-1.5 text-xs font-bold text-gray-500">
                                                                {canvasReminders.length}
                                                            </div>
                                                        </span>
                                                    )}
                                                </button>
                                            </nav>
                                        </div>

                                        {remindersError && (
                                            <div className="flex items-start gap-2 rounded-lg border border-[#f8d7da] bg-[#f8d7da]/30 p-3 text-[13px] text-[#842029]">
                                                <span className="font-semibold">⚠️</span>
                                                <div>{remindersError}</div>
                                            </div>
                                        )}

                                        {remindersTab === 'new' && (
                                            <form
                                                className="mt-8 flex w-full flex-wrap"
                                                onSubmit={(e) => {
                                                    e.preventDefault();
                                                    handleCreateReminders();
                                                }}
                                            >
                                                <div className="w-full pr-12 sm:w-3/5">
                                                    <div className="mb-4">
                                                        <span className="mb-2 block text-left font-sans text-sm font-medium text-gray-600">
                                                            Enter emails to send reminders to:
                                                        </span>
                                                        <div className="flex min-h-[38px] flex-wrap gap-1.5 rounded-lg border border-[#dedbd8] bg-white p-2 focus-within:border-blue-500 focus-within:ring-2 focus-within:ring-blue-500/20">
                                                            {reminderEmails.map((email) => (
                                                                <span
                                                                    key={email}
                                                                    className="inline-flex items-center gap-1 rounded border border-blue-100 bg-blue-50 px-2 py-1 text-xs font-medium text-blue-700 select-none"
                                                                >
                                                                    {email}
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => setReminderEmails(reminderEmails.filter((e) => e !== email))}
                                                                        className="text-blue-500 hover:text-blue-700 focus:outline-none"
                                                                    >
                                                                        <X className="size-3" />
                                                                    </button>
                                                                </span>
                                                            ))}
                                                            <input
                                                                type="text"
                                                                placeholder={reminderEmails.length === 0 ? 'team.member@company.com' : ''}
                                                                value={emailInput}
                                                                onChange={(e) => setEmailInput(e.target.value)}
                                                                onBlur={() => {
                                                                    const trimmed = emailInput.trim();
                                                                    if (trimmed && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
                                                                        if (!reminderEmails.includes(trimmed)) {
                                                                            setReminderEmails([...reminderEmails, trimmed]);
                                                                        }
                                                                        setEmailInput('');
                                                                    }
                                                                }}
                                                                onKeyDown={(e) => {
                                                                    if (e.key === ',' || e.key === 'Enter') {
                                                                        e.preventDefault();
                                                                        const trimmed = emailInput.trim();
                                                                        if (trimmed && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
                                                                            if (!reminderEmails.includes(trimmed)) {
                                                                                setReminderEmails([...reminderEmails, trimmed]);
                                                                            }
                                                                            setEmailInput('');
                                                                        }
                                                                    }
                                                                }}
                                                                className="min-w-[120px] flex-1 bg-transparent text-sm text-[#111] focus:outline-none"
                                                            />
                                                        </div>
                                                    </div>
                                                </div>

                                                <div className="w-full sm:w-2/5">
                                                    <p className="text-sm font-medium text-gray-600">Select day and time:</p>
                                                    <div className="mt-2 space-y-3">
                                                        <div className="relative">
                                                            <input
                                                                type={reminderDate ? 'date' : 'text'}
                                                                placeholder="Select day"
                                                                value={reminderDate}
                                                                onChange={(e) => setReminderDate(e.target.value)}
                                                                onFocus={(e) => {
                                                                    e.target.type = 'date';
                                                                    try {
                                                                        e.target.showPicker();
                                                                    } catch (err) {}
                                                                }}
                                                                onBlur={(e) => {
                                                                    if (!e.target.value) e.target.type = 'text';
                                                                }}
                                                                min={getTodayDateString()}
                                                                className="w-full rounded-lg border border-[#dedbd8] bg-white py-2.5 pr-10 pl-3 text-sm text-[#111] focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                                                            />
                                                            <Calendar className="pointer-events-none absolute top-3.5 right-3 size-4 text-gray-400" />
                                                        </div>
                                                        <div className="relative">
                                                            <input
                                                                type={reminderTime ? 'time' : 'text'}
                                                                placeholder="Select time"
                                                                value={reminderTime}
                                                                onChange={(e) => setReminderTime(e.target.value)}
                                                                onFocus={(e) => {
                                                                    e.target.type = 'time';
                                                                    try {
                                                                        e.target.showPicker();
                                                                    } catch (err) {}
                                                                }}
                                                                onBlur={(e) => {
                                                                    if (!e.target.value) e.target.type = 'text';
                                                                }}
                                                                className="w-full rounded-lg border border-[#dedbd8] bg-white py-2.5 pr-10 pl-3 text-sm text-[#111] focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                                                            />
                                                            <Clock className="pointer-events-none absolute top-3.5 right-3 size-4 text-gray-400" />
                                                        </div>
                                                    </div>

                                                    <div className="flex flex-col gap-2 pt-2">
                                                        {reminderDate && reminderTime && (
                                                            <button
                                                                type="button"
                                                                onClick={handleAddReminderDate}
                                                                className="inline-flex items-center gap-1 text-[13px] font-medium text-[#2563ff] hover:text-[#164ff0]"
                                                            >
                                                                + Add reminder date
                                                            </button>
                                                        )}

                                                        {reminderDatesList.length > 0 && (
                                                            <div className="mt-2 flex flex-wrap gap-2">
                                                                {reminderDatesList.map((dStr) => (
                                                                    <span
                                                                        key={dStr}
                                                                        className="flex inline-flex items-center rounded-md border border-blue-200 bg-blue-50 px-2 py-1 text-sm text-blue-600"
                                                                    >
                                                                        <span>{formatReminderDateTime(dStr)}</span>
                                                                        <button
                                                                            type="button"
                                                                            onClick={() =>
                                                                                setReminderDatesList(reminderDatesList.filter((d) => d !== dStr))
                                                                            }
                                                                            className="tw-mlwv10 -mt-0.5 -mr-0.5 ml-1.5 opacity-50 hover:opacity-100"
                                                                        >
                                                                            <X className="size-4" />
                                                                        </button>
                                                                    </span>
                                                                ))}
                                                            </div>
                                                        )}
                                                    </div>

                                                    <div className="pt-4">
                                                        {reminderDatesList.length > 0 && (
                                                            <button type="submit" className="btn-primary">
                                                                Create reminders
                                                            </button>
                                                        )}
                                                        <p className="mt-2 text-xs text-gray-400">{getTimezoneName()}</p>
                                                    </div>
                                                </div>
                                            </form>
                                        )}

                                        {/* Example email reminder preview — always visible on new tab */}
                                        {remindersTab === 'new' && (
                                            <EmailReminderPreview
                                                projectName={project.name}
                                                canvasTitle={
                                                    project.canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.title ?? 'Homepage Review'
                                                }
                                                deadlineAt={
                                                    project.canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.feedbackDeadlineAt ?? null
                                                }
                                            />
                                        )}

                                        {remindersTab === 'queue' && (
                                            <div className="space-y-3">
                                                <div className="text-xs text-[#6f6964]">
                                                    Commenting has been set to pause on{' '}
                                                    {project.canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.feedbackDeadlineAt
                                                        ? new Date(
                                                              project.canvases.find((c) => c.id === selectedCanvasIdForDeadline)!.feedbackDeadlineAt!,
                                                          ).toLocaleDateString('en-US', {
                                                              weekday: 'long',
                                                              month: 'long',
                                                              day: 'numeric',
                                                              year: 'numeric',
                                                              hour: '2-digit',
                                                              minute: '2-digit',
                                                          })
                                                        : ''}
                                                    , {getTimezoneName()}
                                                </div>

                                                {canvasReminders.length === 0 ? (
                                                    <p className="py-4 text-center text-[13px] text-[#8c8782]">No active reminders in the queue.</p>
                                                ) : (
                                                    <div className="max-h-[300px] divide-y divide-[#ece8e4] overflow-y-auto rounded-xl border border-[#ece8e4] bg-white pr-1">
                                                        {canvasReminders.map((rem) => (
                                                            <div
                                                                key={rem.id}
                                                                className="flex items-start justify-between p-4 transition-colors hover:bg-[#fbfaf9]"
                                                            >
                                                                <div className="flex items-start gap-3.5 pr-2">
                                                                    <div className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-[#eafaf1] text-[#2b8a3e]">
                                                                        <Send className="size-4" />
                                                                    </div>
                                                                    <div className="space-y-1">
                                                                        <p className="text-[13px] leading-relaxed text-[#111]">
                                                                            Reminder scheduled to send to{' '}
                                                                            <strong className="font-medium text-black">{rem.email}</strong> on{' '}
                                                                            {formatReminderDateTime(rem.send_at)}, {getTimezoneName()}
                                                                        </p>
                                                                        <p className="text-[11px] text-[#8c8782]">
                                                                            Created {formatCreationText(rem.created_at)} by {rem.created_by}
                                                                        </p>
                                                                    </div>
                                                                </div>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleDeleteReminder(rem.id)}
                                                                    className="shrink-0 rounded-lg p-1.5 text-[#8c8782] transition-colors hover:bg-red-50 hover:text-red-600"
                                                                >
                                                                    <Trash2 className="size-4" />
                                                                </button>
                                                            </div>
                                                        ))}
                                                    </div>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                </DialogContent>
            </Dialog>
        </AppSidebarShell>
    );
}

// ── Empty state ──────────────────────────────────────────────────────────────

function EmptyCanvasState({ isArchived, canCreate, onNewCanvas }: { isArchived: boolean; canCreate: boolean; onNewCanvas: () => void }) {
    if (isArchived) {
        return (
            <div className="rounded-2xl border border-dashed border-[#dedbd8] bg-[#fbfaf9] p-12 text-center">
                <p className="text-[14px] text-[#8c8782]">This project is archived. Restore it to add new canvases.</p>
            </div>
        );
    }

    return (
        <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-[#dedbd8] bg-[#fbfaf9] py-16 text-center">
            <div className="mx-auto grid size-12 place-items-center rounded-xl border-2 border-dashed border-[#c4c0bb] text-[#8c8782]">
                <Globe className="size-6" strokeWidth={1.5} />
            </div>
            <h2 className="mt-5 text-[16px] font-medium text-[#111]">No canvases in this project</h2>
            <p className="mt-2 max-w-xs text-[14px] text-[#8c8782]">Create a canvas from any safe public URL to start collecting feedback.</p>
        </div>
    );
}

// ── New Canvas Modal ─────────────────────────────────────────────────────────

interface NewCanvasModalProps {
    open: boolean;
    onClose: () => void;
    projectId: string;
    projectName: string;
}

type NewCanvasForm = {
    [key: string]: string;
    title: string;
    source_url: string;
};

function NewCanvasModal({ open, onClose, projectId, projectName }: NewCanvasModalProps) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm<NewCanvasForm>({
        title: '',
        source_url: '',
    });

    const handleClose = () => {
        reset();
        clearErrors();
        onClose();
    };

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('projects.canvases.store', projectId), {
            onSuccess: handleClose,
            preserveScroll: true,
        });
    };

    if (!open) return null;

    return (
        <Dialog open={open} onOpenChange={(v) => !v && handleClose()}>
            <DialogContent className="overflow-hidden rounded-2xl border border-[#ece8e4] p-0 sm:max-w-[480px]">
                <DialogHeader className="flex flex-row items-center justify-between border-b border-[#ece8e4] px-6 py-5">
                    <DialogTitle className="text-[16px] font-semibold text-[#111]">New canvas in {projectName}</DialogTitle>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-4 px-6 py-5">
                    <div>
                        <label className="mb-1.5 block text-[13px] font-medium text-[#262626]" htmlFor="nc-source-url">
                            Website URL <span className="text-red-500">*</span>
                        </label>
                        <input
                            id="nc-source-url"
                            type="url"
                            placeholder="https://example.com"
                            value={data.source_url}
                            onChange={(e) => setData('source_url', e.target.value)}
                            className="w-full rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2.5 text-[14px] text-[#111] transition placeholder:text-[#b8b2ac] focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20 focus:outline-none"
                            required
                            autoFocus
                        />
                        {errors.source_url && <p className="mt-1.5 text-[12px] text-red-600">{errors.source_url}</p>}
                    </div>

                    <div>
                        <label className="mb-1.5 block text-[13px] font-medium text-[#262626]" htmlFor="nc-title">
                            Title <span className="font-normal text-[#8c8782]">(optional — defaults to page title)</span>
                        </label>
                        <input
                            id="nc-title"
                            type="text"
                            placeholder="My canvas"
                            value={data.title}
                            onChange={(e) => setData('title', e.target.value)}
                            className="w-full rounded-lg border border-[#dedbd8] bg-white px-3.5 py-2.5 text-[14px] text-[#111] transition placeholder:text-[#b8b2ac] focus:border-[#2563ff] focus:ring-2 focus:ring-[#2563ff]/20 focus:outline-none"
                        />
                        {errors.title && <p className="mt-1.5 text-[12px] text-red-600">{errors.title}</p>}
                    </div>

                    <p className="rounded-lg border border-[#ece8e4] bg-[#fbfaf9] px-3 py-2.5 text-[12px] text-[#8c8782]">
                        CanvasCue validates the URL for safety before saving. Private IPs, loopback addresses, and credential-embedded URLs are
                        rejected.
                    </p>

                    <div className="flex items-center justify-end gap-3 pt-1">
                        <button
                            type="button"
                            onClick={handleClose}
                            className="rounded-lg px-4 py-2 text-[14px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={processing || !data.source_url.trim()}
                            className="btn-primary disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {processing ? 'Creating…' : 'Create canvas'}
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
