import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { ArrowLeft, Calendar, ChevronRight, Clock, Globe, LoaderCircle, MessageSquare, Send, Trash2, X } from 'lucide-react';
import { useEffect, useState } from 'react';

type Canvas = {
    id: string;
    public_id?: string;
    title: string;
    thumbnailUrl?: string | null;
    normalizedUrl?: string | null;
    guestAccessMode?: string | null;
    guestCommentingEnabled?: boolean | null;
    createdAt?: string | null;
    commentsCount?: number | null;
    feedbackDeadlineAt?: string | null;
};

type Reminder = {
    id: string;
    email: string;
    send_at: string;
    created_at: string;
    created_by: string;
};

type Project = {
    id: string;
    public_id?: string;
    name: string;
    description?: string | null;
    canvases?: Canvas[];
    archivedAt?: string | null;
};

export function ProjectSettingsDialog({ project, open, onClose }: { project: Project | null; open: boolean; onClose: () => void }) {
    const updateForm = useForm({
        name: '',
        description: '',
        redirect_back: true,
    });

    const [settingsTab, setSettingsTab] = useState<'edit' | 'deadlines'>('edit');
    const [canvases, setCanvases] = useState<Canvas[]>([]);
    const [loadingCanvases, setLoadingCanvases] = useState(false);

    const [selectedCanvasIdForDeadline, setSelectedCanvasIdForDeadline] = useState<string | null>(null);
    const [showRemindersSubView, setShowRemindersSubView] = useState(false);
    const [remindersTab, setRemindersTab] = useState<'new' | 'queue'>('new');

    const [deadlineDate, setDeadlineDate] = useState('');
    const [deadlineTime, setDeadlineTime] = useState('');
    const [isSavingDeadline, setIsSavingDeadline] = useState(false);

    const [reminderEmails, setReminderEmails] = useState<string[]>([]);
    const [emailInput, setEmailInput] = useState('');
    const [reminderDate, setReminderDate] = useState('');
    const [reminderTime, setReminderTime] = useState('');
    const [reminderDatesList, setReminderDatesList] = useState<string[]>([]);

    const [canvasReminders, setCanvasReminders] = useState<Reminder[]>([]);
    const [remindersError, setRemindersError] = useState('');
    const [isSendingReminders, setIsSendingReminders] = useState(false);

    // For custom delete confirmation dialog
    const [groupToDelete, setGroupToDelete] = useState<Reminder[] | null>(null);
    const [isDeletingGroup, setIsDeletingGroup] = useState(false);
    const [deleteToast, setDeleteToast] = useState<string | null>(null);

    useEffect(() => {
        if (project && open) {
            updateForm.setData({
                name: project.name || '',
                description: project.description || '',
                redirect_back: true,
            });
            updateForm.clearErrors();
            setSettingsTab('edit');
            setSelectedCanvasIdForDeadline(null);
            setShowRemindersSubView(false);

            // If project is archived, ensure we always stay on 'edit' tab
            if (project.archivedAt) {
                setSettingsTab('edit');
            }

            // Fetch canvases if we open the dialog
            fetchCanvases();
        }
    }, [project, open]);

    const fetchCanvases = async () => {
        if (!project) return;
        setLoadingCanvases(true);
        try {
            const res = await axios.get(route('projects.canvases.index', project.public_id || project.id));
            const data = Array.isArray(res.data) ? res.data : res.data?.canvases || [];
            setCanvases(data);
        } catch (e) {
            console.error(e);
            setCanvases([]);
        } finally {
            setLoadingCanvases(false);
        }
    };

    const handleSettingsProjectSave = (e: React.FormEvent) => {
        e.preventDefault();
        if (!project) return;
        updateForm.patch(route('projects.update', project.public_id || project.id), {
            preserveScroll: true,
            preserveState: true,
        });
    };

    const getTodayDateString = () => {
        const today = new Date();
        return today.toISOString().split('T')[0];
    };

    const getTimezoneName = () => {
        return Intl.DateTimeFormat().resolvedOptions().timeZone;
    };

    const formatDeadlineText = (dateStr: string, timeStr: string) => {
        try {
            const d = new Date(`${dateStr}T${timeStr}`);
            return d.toLocaleString('en-US', {
                weekday: 'long',
                month: 'long',
                day: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
            });
        } catch (e) {
            return '';
        }
    };

    const formatReminderDateTime = (dateTimeStr: string) => {
        try {
            const d = new Date(dateTimeStr);
            return d.toLocaleString('en-US', {
                month: 'short',
                day: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
            });
        } catch (e) {
            return '';
        }
    };

    const formatCreationText = (dateTimeStr: string) => {
        try {
            const d = new Date(dateTimeStr);
            return d.toLocaleString('en-US', {
                month: 'short',
                day: 'numeric',
                year: 'numeric',
            });
        } catch (e) {
            return '';
        }
    };

    const fetchReminders = async (canvasId: string) => {
        try {
            const res = await axios.get(route('canvases.reminders.index', canvasId));
            setCanvasReminders(res.data);
        } catch (e) {
            console.error(e);
        }
    };

    useEffect(() => {
        if (selectedCanvasIdForDeadline) {
            const c = canvases.find((c) => c.id === selectedCanvasIdForDeadline);
            if (c?.feedbackDeadlineAt) {
                const d = new Date(c.feedbackDeadlineAt);
                setDeadlineDate(d.toLocaleDateString('en-CA'));
                setDeadlineTime(d.toTimeString().substring(0, 5));
                fetchReminders(selectedCanvasIdForDeadline);
            } else {
                setDeadlineDate('');
                setDeadlineTime('');
                setCanvasReminders([]);
            }
        }
    }, [selectedCanvasIdForDeadline, canvases]);

    const handleSaveDeadline = (e: React.FormEvent) => {
        e.preventDefault();
        const canvas = canvases.find((c) => c.id === selectedCanvasIdForDeadline);
        if (!canvas || !deadlineDate || !deadlineTime) return;

        const [year, month, day] = deadlineDate.split('-');
        const [hours, minutes] = deadlineTime.split(':');
        const localDate = new Date(Number(year), Number(month) - 1, Number(day), Number(hours), Number(minutes));
        const deadlineAt = localDate.toISOString();

        router.post(
            route('canvases.settings.update', canvas.id),
            {
                guest_access_mode: canvas.guestAccessMode ?? 'disabled',
                guest_commenting_enabled: canvas.guestCommentingEnabled ?? false,
                feedback_deadline_at: deadlineAt,
                timezone_name: getTimezoneName(),
                timezone_identifier: Intl.DateTimeFormat().resolvedOptions().timeZone,
            },
            {
                preserveScroll: true,
                preserveState: () => true,
                onStart: () => setIsSavingDeadline(true),
                onFinish: () => setIsSavingDeadline(false),
                onSuccess: () => {
                    setCanvases(canvases.map((c) => (c.id === selectedCanvasIdForDeadline ? { ...c, feedbackDeadlineAt: deadlineAt } : c)));
                },
            },
        );
    };

    const handleDeleteDeadline = () => {
        const canvas = canvases.find((c) => c.id === selectedCanvasIdForDeadline);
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
                onStart: () => setIsSavingDeadline(true),
                onFinish: () => setIsSavingDeadline(false),
                onSuccess: () => {
                    setCanvases(canvases.map((c) => (c.id === selectedCanvasIdForDeadline ? { ...c, feedbackDeadlineAt: null } : c)));
                    setDeadlineDate('');
                    setDeadlineTime('');
                    setShowRemindersSubView(false);
                },
            },
        );
    };

    const handleAddReminderDate = () => {
        if (reminderDate && reminderTime) {
            const dateTimeStr = new Date(`${reminderDate}T${reminderTime}`).toISOString();
            if (!reminderDatesList.includes(dateTimeStr)) {
                setReminderDatesList([...reminderDatesList, dateTimeStr]);
            }
            setReminderDate('');
            setReminderTime('');
        }
    };

    const handleEmailInputSubmit = (value: string) => {
        const parts = value.split(/[\s,]+/);
        const validEmails: string[] = [];
        const invalidParts: string[] = [];

        parts.forEach((p) => {
            const trimmed = p.trim();
            if (!trimmed) return;
            if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
                if (!reminderEmails.includes(trimmed) && !validEmails.includes(trimmed)) {
                    validEmails.push(trimmed);
                }
            } else {
                invalidParts.push(trimmed);
            }
        });

        if (validEmails.length > 0) {
            setReminderEmails([...reminderEmails, ...validEmails]);
        }
        setEmailInput(invalidParts.join(', '));
    };

    const handleCreateReminders = async () => {
        if (!selectedCanvasIdForDeadline || reminderEmails.length === 0 || reminderDatesList.length === 0) {
            setRemindersError('Please add at least one email and one reminder date.');
            return;
        }
        setRemindersError('');
        setIsSendingReminders(true);
        try {
            await axios.post(route('canvases.reminders.store', selectedCanvasIdForDeadline), {
                emails: reminderEmails,
                send_ats: reminderDatesList,
            });
            await fetchReminders(selectedCanvasIdForDeadline);
            setReminderEmails([]);
            setReminderDatesList([]);
            setRemindersTab('queue');
        } catch (e: any) {
            setRemindersError(e.response?.data?.message || 'Failed to create reminders.');
        } finally {
            setIsSendingReminders(false);
        }
    };

    const handleDeleteReminder = async (reminderId: string) => {
        try {
            await axios.delete(route('canvases.reminders.destroy', reminderId));
            setCanvasReminders(canvasReminders.filter((r) => r.id !== reminderId));
        } catch (e) {
            console.error(e);
        }
    };

    // Helper component for the preview
    const EmailReminderPreview = ({ projectName, canvasTitle, deadlineAt }: any) => {
        const previewDateStr = deadlineAt ? new Date(deadlineAt).toLocaleDateString() : 'Dec 31, 2025';
        return (
            <div className="mt-8 rounded-xl border border-gray-200 bg-white shadow-sm">
                <div className="border-b border-gray-200 bg-gray-50 px-4 py-3">
                    <h4 className="text-sm font-semibold text-gray-700">Email preview</h4>
                    <p className="text-xs text-gray-500">This is how the reminder will appear in reviewers' inboxes</p>
                </div>
                <div className="p-6">
                    <div className="mx-auto max-w-md rounded-lg border border-gray-100 bg-white p-6 shadow-[0_2px_10px_rgba(0,0,0,0.04)]">
                        <div className="flex items-center gap-2">
                            <div className="flex size-8 items-center justify-center rounded-md bg-blue-600 font-bold text-white">C</div>
                            <span className="font-semibold text-gray-900">CanvasCue</span>
                        </div>
                        <h2 className="mt-6 text-lg font-semibold text-gray-900">Reminder to review {canvasTitle}</h2>
                        <p className="mt-3 text-sm text-gray-600">
                            Hi there,
                            <br />
                            <br />
                            This is a friendly reminder to review the canvas <strong>{canvasTitle}</strong> in the project{' '}
                            <strong>{projectName}</strong>.
                            <br />
                            <br />
                            The deadline for providing feedback is <strong>{previewDateStr}</strong>.
                        </p>
                        <div className="mt-6">
                            <span className="inline-block rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white">Open Canvas</span>
                        </div>
                    </div>
                </div>
            </div>
        );
    };

    if (!project) return null;

    return (
        <>
            <Dialog open={open} onOpenChange={(v) => !v && onClose()}>
                <DialogContent className="overflow-hidden rounded-2xl border border-[#ece8e4] p-0 sm:max-w-[540px]">
                    <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center rounded-tl-2xl rounded-tr-2xl border-b border-gray-200 bg-gray-100 px-6">
                        <div className="flex w-full items-center">
                            {showRemindersSubView ? (
                                <>
                                    <DialogTitle className="sr-only">Deadline Reminders</DialogTitle>
                                    <button
                                        type="button"
                                        onClick={() => setShowRemindersSubView(false)}
                                        className="text-grey flex items-center gap-2 text-[13px] font-medium hover:text-[#111] focus:outline-none"
                                    >
                                        <ArrowLeft className="size-4" />
                                        Back to Feedback Deadline
                                    </button>
                                </>
                            ) : selectedCanvasIdForDeadline ? (
                                <>
                                    <DialogTitle className="sr-only">Feedback Deadline</DialogTitle>
                                    <button
                                        type="button"
                                        onClick={() => setSelectedCanvasIdForDeadline(null)}
                                        className="text-grey flex items-center gap-2 text-[13px] font-medium hover:text-[#111] focus:outline-none"
                                    >
                                        <ArrowLeft className="size-4" />
                                        Back to Project Settings
                                    </button>
                                </>
                            ) : (
                                <DialogTitle className="text-base font-medium text-gray-800">Project Settings</DialogTitle>
                            )}
                        </div>
                    </div>

                    {!selectedCanvasIdForDeadline && !project.archivedAt && (
                        <div className="border-b border-[#ece8e4] bg-[#fbfaf9] px-6 py-3">
                            <div className="inline-flex gap-1 rounded-lg bg-[#f0efed] p-1">
                                <button
                                    type="button"
                                    onClick={() => setSettingsTab('edit')}
                                    className={`rounded-md px-3.5 py-1.5 text-[13px] font-medium transition-all ${
                                        settingsTab === 'edit' ? 'bg-white text-[#111] shadow-sm' : 'text-[#6f6964] hover:text-[#111]'
                                    }`}
                                >
                                    Edit project
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setSettingsTab('deadlines')}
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

                                <div className="flex items-center justify-start gap-3 pt-3">
                                    <button type="submit" disabled={updateForm.processing} className="btn-primary disabled:opacity-50">
                                        {updateForm.processing ? 'Saving...' : 'Save changes'}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={onClose}
                                        className="rounded-lg border border-[#dedbd8] bg-white px-4 py-2 text-[14px] font-medium text-[#4b4642] transition-colors hover:bg-[#f0efed]"
                                    >
                                        Cancel
                                    </button>
                                </div>
                            </form>
                        )}

                        {/* Tab Content: Deadlines & Reminders */}
                        {!selectedCanvasIdForDeadline && settingsTab === 'deadlines' && (
                            <div className="space-y-4">
                                {loadingCanvases ? (
                                    <div className="flex flex-col items-center justify-center rounded-xl border border-dashed border-[#dedbd8] bg-[#fbfaf9] py-12 text-center">
                                        <LoaderCircle className="size-5 animate-spin text-[#8c8782]" />
                                        <p className="mt-3 text-[13px] text-[#8c8782]">Loading canvases...</p>
                                    </div>
                                ) : canvases.length === 0 ? (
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
                                            {canvases.map((c) => (
                                                <div
                                                    key={c.id}
                                                    onClick={() => setSelectedCanvasIdForDeadline(c.id)}
                                                    className="group relative flex cursor-pointer items-center gap-3 p-3 transition-colors hover:bg-gray-50"
                                                >
                                                    {c.thumbnailUrl || c.normalizedUrl ? (
                                                        <img
                                                            src={
                                                                c.thumbnailUrl ||
                                                                `https://api.microlink.io?url=${encodeURIComponent(c.normalizedUrl!)}&screenshot=true&embed=screenshot.url`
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
                                                        className="w-full rounded-lg border border-[#dedbd8] bg-white py-2 pr-10 pl-3.5 text-[14px] text-[#111] transition focus:border-[#4f77ff] focus:ring-2 focus:ring-[#4f77ff]/20 focus:outline-none"
                                                        required
                                                    />
                                                    <Calendar className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-[#8c8782]" />
                                                </div>
                                                <div className="relative min-w-[140px] flex-1">
                                                    <input
                                                        type="time"
                                                        value={deadlineTime}
                                                        onChange={(e) => setDeadlineTime(e.target.value)}
                                                        className="w-full rounded-lg border border-[#dedbd8] bg-white py-2 pr-10 pl-3.5 text-[14px] text-[#111] transition focus:border-[#4f77ff] focus:ring-2 focus:ring-[#4f77ff]/20 focus:outline-none"
                                                        required
                                                    />
                                                    <Clock className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-[#8c8782]" />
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
                                                    ) : canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.feedbackDeadlineAt ? (
                                                        'Update deadline'
                                                    ) : (
                                                        'Set deadline'
                                                    )}
                                                </button>

                                                {canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.feedbackDeadlineAt && (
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
                                            {canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.feedbackDeadlineAt ? (
                                                <div className="space-y-2">
                                                    {canvasReminders.length > 0 && (
                                                        <div className="flex items-center gap-2 rounded-lg bg-blue-50 px-3.5 py-2.5 text-[13px] text-blue-600">
                                                            <svg className="size-4 shrink-0" viewBox="0 0 20 20" fill="currentColor">
                                                                <path
                                                                    fillRule="evenodd"
                                                                    d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z"
                                                                    clipRule="evenodd"
                                                                />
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
                                                            setRemindersTab('queue');
                                                        }}
                                                        className="inline-flex items-center gap-1 text-[13px] font-medium text-[#4f77ff] hover:underline focus:outline-none"
                                                    >
                                                        {canvasReminders.length > 0 ? 'View reminders' : 'Schedule reminders'}
                                                        <ChevronRight className="size-3.5" />
                                                    </button>
                                                </div>
                                            ) : (
                                                <p className="text-[12px] text-[#8c8782] italic">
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
                                                                {new Set(canvasReminders.map((r) => new Date(r.send_at).getTime())).size}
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
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter') {
                                                        const target = e.target as HTMLElement;
                                                        if (target.tagName !== 'BUTTON' || target.getAttribute('type') !== 'submit') {
                                                            e.preventDefault();
                                                        }
                                                    }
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
                                                                    handleEmailInputSubmit(emailInput);
                                                                }}
                                                                onKeyDown={(e) => {
                                                                    if (e.key === ',' || e.key === 'Enter') {
                                                                        e.preventDefault();
                                                                        handleEmailInputSubmit(emailInput);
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
                                                                            className="-mt-0.5 -mr-0.5 ml-1.5 opacity-50 hover:opacity-100"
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
                                                            <button type="submit" className="btn-primary" disabled={isSendingReminders}>
                                                                {isSendingReminders ? 'Creating...' : 'Create reminders'}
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
                                                canvasTitle={canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.title ?? 'Homepage Review'}
                                                deadlineAt={canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.feedbackDeadlineAt ?? null}
                                            />
                                        )}

                                        {remindersTab === 'queue' && (
                                            <div className="space-y-3">
                                                <div className="text-xs text-[#6f6964]">
                                                    Commenting has been set to pause on{' '}
                                                    {canvases.find((c) => c.id === selectedCanvasIdForDeadline)?.feedbackDeadlineAt
                                                        ? new Date(
                                                              canvases.find((c) => c.id === selectedCanvasIdForDeadline)!.feedbackDeadlineAt!,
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
                                                        {Object.values(
                                                            canvasReminders.reduce(
                                                                (acc, rem) => {
                                                                    const timeKey = new Date(rem.send_at).getTime().toString();
                                                                    if (!acc[timeKey]) acc[timeKey] = [];
                                                                    acc[timeKey].push(rem);
                                                                    return acc;
                                                                },
                                                                {} as Record<string, typeof canvasReminders>,
                                                            ),
                                                        ).map((group) => {
                                                            const primaryRem = group[0];

                                                            return (
                                                                <div
                                                                    key={primaryRem.id}
                                                                    className="flex items-start justify-between p-4 transition-colors hover:bg-[#fbfaf9]"
                                                                >
                                                                    <div className="flex items-start gap-3.5 pr-2">
                                                                        <div className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-[#eafaf1] text-[#2b8a3e]">
                                                                            <Send className="size-4" />
                                                                        </div>
                                                                        <div className="space-y-1">
                                                                            <p className="text-[13px] leading-relaxed text-[#111]">
                                                                                Reminder scheduled to send to{' '}
                                                                                <strong className="font-medium text-black">
                                                                                    {group.map((r) => r.email).join(', ')}
                                                                                </strong>{' '}
                                                                                on {formatReminderDateTime(primaryRem.send_at)}, {getTimezoneName()}
                                                                            </p>
                                                                            <p className="text-[11px] text-[#8c8782]">
                                                                                Created {formatCreationText(primaryRem.created_at)} by{' '}
                                                                                {primaryRem.created_by}
                                                                            </p>
                                                                        </div>
                                                                    </div>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => setGroupToDelete(group)}
                                                                        className="shrink-0 rounded-lg p-1.5 text-[#8c8782] transition-colors hover:bg-red-50 hover:text-red-600"
                                                                    >
                                                                        <Trash2 className="size-4" />
                                                                    </button>
                                                                </div>
                                                            );
                                                        })}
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

            {/* Delete Confirmation Modal */}
            <Dialog
                open={!!groupToDelete}
                onOpenChange={(open) => {
                    if (!open) setGroupToDelete(null);
                }}
            >
                <DialogContent className="max-w-[400px] overflow-auto rounded-xl border border-gray-100 bg-white p-6 shadow-xl">
                    <DialogHeader>
                        <DialogTitle className="sr-only">Delete Scheduled Reminders</DialogTitle>
                        <DialogDescription className="pt-2 text-[15px] font-medium text-[#111]">
                            Are you sure you want to delete {groupToDelete?.length === 1 ? 'this scheduled reminder' : 'these scheduled reminders'}?
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="mt-8 flex flex-row justify-end gap-3 sm:justify-end">
                        <button
                            type="button"
                            onClick={() => setGroupToDelete(null)}
                            disabled={isDeletingGroup}
                            className="h-9 rounded-md border border-gray-200 bg-white px-4 text-[14px] font-medium text-[#111] hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-blue-600"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            onClick={async () => {
                                if (!groupToDelete) return;
                                setIsDeletingGroup(true);
                                const idsToDelete = groupToDelete.map((r) => r.id);
                                for (const r of groupToDelete) {
                                    await axios
                                        .delete(route('canvases.reminders.destroy', { reminder: r.id }), {
                                            headers: { Accept: 'application/json' },
                                        })
                                        .catch((e) => console.error(e));
                                }
                                setCanvasReminders((prev) => prev.filter((r) => !idsToDelete.includes(r.id)));
                                setIsDeletingGroup(false);
                                setGroupToDelete(null);
                                setDeleteToast('Scheduled reminder deleted successfully.');
                                setTimeout(() => setDeleteToast(null), 3000);
                            }}
                            disabled={isDeletingGroup}
                            className="flex h-9 items-center justify-center rounded-md bg-red-600 px-4 text-[14px] font-medium text-white hover:bg-red-700 focus-visible:ring-2 focus-visible:ring-red-600 disabled:opacity-50"
                        >
                            {isDeletingGroup ? 'Deleting...' : 'Delete'}
                        </button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Local Toast for Deletion Success */}
            {deleteToast && (
                <div className="animate-in fade-in slide-in-from-bottom-4 fixed bottom-4 left-1/2 z-[100] -translate-x-1/2 rounded-full bg-gray-900 px-6 py-2.5 text-[14px] font-medium text-white shadow-lg">
                    {deleteToast}
                </div>
            )}
        </>
    );
}
