import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTrigger } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { avatarColor } from '@/lib/avatar';
import { router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { CalendarIcon, ChevronDown, ChevronLeft, ChevronRight, Clock, Copy, Info, Send, Share2, Trash2, X } from 'lucide-react';
import { useEffect, useState } from 'react';

function timeAgo(iso: string): string {
    const seconds = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000);
    const units: Array<[number, Intl.RelativeTimeFormatUnit]> = [
        [60, 'second'],
        [60, 'minute'],
        [24, 'hour'],
        [30, 'day'],
        [12, 'month'],
        [Number.POSITIVE_INFINITY, 'year'],
    ];
    let value = seconds;
    for (const [size, unit] of units) {
        if (value < size) return new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' }).format(-Math.floor(value), unit);
        value /= size;
    }
    return '';
}

/** The canvas fields the share dialog reads; callers may pass a fuller canvas. */
interface ShareModalCanvas {
    id: string;
    guestAccessMode?: string | null;
    guestCommentingEnabled?: boolean;
    feedbackDeadlineAt?: string | null;
    isPrivate?: boolean;
}

/** One scheduled reminder, as CanvasReminderController::index returns it. */
interface ScheduledReminder {
    id: string;
    canvas_id: string;
    email: string;
    send_at: string;
    status: 'pending' | 'sent' | 'cancelled';
    sent_at: string | null;
    cancelled_at: string | null;
    created_by: string | null;
    created_at: string;
}

interface ShareModalProps {
    canvas: ShareModalCanvas;
    children?: React.ReactNode;
}

export function ShareModal({ canvas, children }: ShareModalProps) {
    const [isOpen, setIsOpen] = useState(false);
    // Next steps' suggested actions open Share with this window event.
    useEffect(() => {
        const open = () => setIsOpen(true);
        window.addEventListener('canvascue:open-share', open);
        return () => window.removeEventListener('canvascue:open-share', open);
    }, []);
    const [view, setView] = useState<'main' | 'deadline' | 'reminders' | 'password'>('main');
    const [isDropdownOpen, setIsDropdownOpen] = useState(false);

    const formatReminderDateTime = (dateTimeStr: string) => {
        try {
            const d = new Date(dateTimeStr);
            const datePart = d.toLocaleString('en-US', {
                month: 'short',
                day: 'numeric',
                year: 'numeric',
            });
            const timePart = d
                .toLocaleString('en-US', {
                    hour: 'numeric',
                    minute: '2-digit',
                    hour12: true,
                })
                .toLowerCase()
                .replace(/\s+/g, '');
            return `${datePart} at ${timePart}`;
        } catch {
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
        } catch {
            return '';
        }
    };

    const getTimezoneName = () => {
        try {
            return (
                new Date().toLocaleTimeString(undefined, { timeZoneName: 'long' }).split(' ').slice(2).join(' ') ||
                Intl.DateTimeFormat().resolvedOptions().timeZone
            );
        } catch {
            return Intl.DateTimeFormat().resolvedOptions().timeZone;
        }
    };

    const formatDeadlineText = (dateStr: string, timeStr: string) => {
        try {
            const d = new Date(`${dateStr}T${timeStr}`);
            return d.toLocaleString('en-US', {
                weekday: 'long',
                month: 'long',
                day: 'numeric',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
            });
        } catch {
            return '';
        }
    };

    const [showPersonalMessage, setShowPersonalMessage] = useState(false);
    const [isLinkCopied, setIsLinkCopied] = useState(false);
    const [confirmConfig, setConfirmConfig] = useState<{
        title: string;
        description: string;
        confirmLabel?: string;
        variant?: 'danger' | 'warning';
        onConfirm: () => void;
    } | null>(null);

    const [reminderTab, setReminderTab] = useState<'new' | 'queue'>('new');
    const [reminderEmails, setReminderEmails] = useState<string[]>([]);
    const [emailInput, setEmailInput] = useState('');
    const [reminderDate, setReminderDate] = useState('');
    const [reminderTime, setReminderTime] = useState('');
    const [reminderDatesList, setReminderDatesList] = useState<string[]>([]);
    const [isSendingReminders, setIsSendingReminders] = useState(false);
    const [reminders, setReminders] = useState<ScheduledReminder[]>([]);
    const [isLoadingReminders, setIsLoadingReminders] = useState(false);
    const [remindersError, setRemindersError] = useState('');

    const handleEmailInputSubmit = (val: string) => {
        const cleaned = val.trim();
        if (!cleaned) return;

        const parts = cleaned.split(/[\s,]+/).filter(Boolean);
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        const validEmails: string[] = [];
        const invalidParts: string[] = [];

        parts.forEach((p) => {
            if (emailRegex.test(p)) {
                if (!reminderEmails.includes(p)) {
                    validEmails.push(p);
                }
            } else {
                invalidParts.push(p);
            }
        });

        if (validEmails.length > 0) {
            setReminderEmails([...reminderEmails, ...validEmails]);
        }
        setEmailInput(invalidParts.join(', '));
    };

    const [deadlineDate, setDeadlineDate] = useState(() => {
        if (!canvas.feedbackDeadlineAt) return '';
        const d = new Date(canvas.feedbackDeadlineAt);
        if (isNaN(d.getTime())) return '';
        return d.toISOString().split('T')[0];
    });

    const [deadlineTime, setDeadlineTime] = useState(() => {
        if (!canvas.feedbackDeadlineAt) return '';
        const d = new Date(canvas.feedbackDeadlineAt);
        if (isNaN(d.getTime())) return '';
        return d.toISOString().split('T')[1].substring(0, 5);
    });

    // "private" is CanvasCue's "Only me": hidden from teammates, no guest access. "Only my team" covers
    // both no-guest modes (disabled / invited-only); "Anyone with the link" is the shared link.
    const accessModeLabels: Record<string, string> = {
        private: 'Only me',
        disabled: 'Only my team',
        invited: 'Only my team',
        link: 'Anyone with the link',
    };

    const initialAccessMode = (() => {
        if (canvas.isPrivate) return 'private';
        const mode = canvas.guestAccessMode || 'link';
        if (mode === 'Only me') return 'private';
        if (mode === 'Only my team') return 'invited';
        if (mode === 'Anyone with the link') return 'link';
        return mode;
    })();

    // "Previously viewed": loaded when the dialog opens (only people who manage the canvas get a list).
    const [viewers, setViewers] = useState<Array<{ id: string; name: string; email: string | null; initials: string; time: string }>>([]);
    useEffect(() => {
        if (!isOpen || !canvas?.id) return;
        let cancelled = false;
        axios
            .get(route('canvases.viewers', canvas.id))
            .then(({ data }) => {
                if (cancelled) return;
                setViewers(
                    (data.viewers ?? []).map(
                        (viewer: { id: string; name: string; email: string | null; initials: string; lastViewedAt: string }) => ({
                            ...viewer,
                            time: timeAgo(viewer.lastViewedAt),
                        }),
                    ),
                );
            })
            .catch(() => !cancelled && setViewers([]));
        return () => {
            cancelled = true;
        };
    }, [isOpen, canvas?.id]);

    const { data: settingsData, setData: setSettingsData } = useForm({
        guest_access_mode: initialAccessMode,
        guest_commenting_enabled: canvas.guestCommentingEnabled !== false,
        feedback_deadline_at: canvas.feedbackDeadlineAt || '',
    });

    const {
        data: inviteData,
        setData: setInviteData,
        post: postInvite,
        reset: resetInvite,
        processing: isInviting,
    } = useForm({
        email: '',
        message: '',
    });

    // Copy link gives the canvas's short link (/l/{code}), the same for team and guests, plus the page
    // currently open in the review ("#/page/path"). People who cannot manage sharing get the review URL.
    const [copyMessage, setCopyMessage] = useState<string | null>(null);
    const [isCopying, setIsCopying] = useState(false);
    const handleCopyLink = async () => {
        setCopyMessage(null);
        const pageHash = window.location.pathname.includes(canvas.id) && window.location.hash.startsWith('#/') ? window.location.hash : '';
        const reviewUrl = route('canvases.review', canvas.id);
        let absoluteUrl = (reviewUrl.startsWith('http') ? reviewUrl : window.location.origin + reviewUrl) + pageHash;
        setIsCopying(true);
        try {
            const response = await fetch(route('canvases.share-links.current', canvas.id), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
                },
            });
            const body = (await response.json().catch(() => ({}))) as { url?: string };
            if (response.ok && body.url) {
                absoluteUrl = body.url + pageHash;
            } else if (response.status !== 403) {
                setCopyMessage('The share link could not be created. Try again.');
                return;
            }
        } catch {
            setCopyMessage('The share link could not be created. Check your connection and try again.');
            return;
        } finally {
            setIsCopying(false);
        }
        try {
            await navigator.clipboard.writeText(absoluteUrl);
        } catch {
            // Clipboard blocked (e.g. permissions): show the link so it can be copied by hand.
            setCopyMessage(absoluteUrl);
            return;
        }
        setIsLinkCopied(true);
        setTimeout(() => setIsLinkCopied(false), 2000);
    };

    const handlePauseToggle = (checked: boolean) => {
        if (!checked) {
            setConfirmConfig({
                title: 'Pause Commenting',
                description:
                    'Pausing comments now will delete your existing feedback deadline. Your canvas will be in read-only mode, effective immediately.',
                confirmLabel: 'OK',
                variant: 'warning',
                onConfirm: () => {
                    setSettingsData('guest_commenting_enabled', false);
                    setSettingsData('feedback_deadline_at', '');
                    updateSettings({ guest_commenting_enabled: false, feedback_deadline_at: '' });
                },
            });
        } else {
            setSettingsData('guest_commenting_enabled', true);
            updateSettings({ guest_commenting_enabled: true });
        }
    };

    const handleAccessModeChange = (mode: string) => {
        setSettingsData('guest_access_mode', mode);
        updateSettings({ guest_access_mode: mode });
        setIsDropdownOpen(false);
    };

    // The server stores "Only me" as a private flag with guest access off.
    const toServerSettings = (data: Record<string, unknown>) =>
        data.guest_access_mode === 'private' ? { ...data, guest_access_mode: 'disabled', private: true } : { ...data, private: false };

    const updateSettings = (overrideData: Record<string, unknown> = {}, onSuccessCallback?: () => void) => {
        router.post(route('canvases.settings.update', canvas.id), toServerSettings({ ...settingsData, ...overrideData }), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                if (onSuccessCallback) {
                    onSuccessCallback();
                }
            },
        });
    };

    const handleUpdateDeadline = (e: React.MouseEvent) => {
        e.preventDefault();
        if (!deadlineDate || !deadlineTime) return;
        try {
            // Ensure time has seconds for stricter browsers
            const timeString = deadlineTime.length === 5 ? `${deadlineTime}:00` : deadlineTime;
            const isoString = new Date(`${deadlineDate}T${timeString}`).toISOString();

            const tzIdentifier = Intl.DateTimeFormat().resolvedOptions().timeZone;
            const tzName = new Date().toLocaleTimeString(undefined, { timeZoneName: 'long' }).split(' ').slice(2).join(' ') || tzIdentifier;

            setSettingsData('feedback_deadline_at', isoString);
            updateSettings({
                feedback_deadline_at: isoString,
                timezone_identifier: tzIdentifier,
                timezone_name: tzName,
            });
        } catch (e) {
            console.error(e);
        }
    };

    const handleDeleteDeadline = (e?: React.MouseEvent) => {
        e?.preventDefault();
        setConfirmConfig({
            title: 'Delete feedback deadline?',
            description: 'Are you sure you want to delete this future feedback deadline?',
            confirmLabel: 'Delete deadline',
            variant: 'danger',
            onConfirm: () => {
                setDeadlineDate('');
                setDeadlineTime('');
                setSettingsData('feedback_deadline_at', '');
                updateSettings({ feedback_deadline_at: '' });
            },
        });
    };

    const sendInvites = () => {
        if (!inviteData.email.trim()) return;

        postInvite(route('canvases.invitations.store', canvas.id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                resetInvite();
                setShowPersonalMessage(false);
            },
        });
    };

    const fetchReminders = async () => {
        setIsLoadingReminders(true);
        try {
            const response = await axios.get(route('canvases.reminders.index', canvas.id));
            setReminders(response.data);
        } catch (error) {
            console.error('Failed to load reminders:', error);
        } finally {
            setIsLoadingReminders(false);
        }
    };

    useEffect(() => {
        if (isOpen) {
            fetchReminders();
        }
        // Refetch when the dialog, view or tab changes; fetchReminders is recreated every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [isOpen, view, reminderTab]);

    const handleAddReminderDate = () => {
        if (reminderDate && reminderTime) {
            try {
                const dateTimeStr = new Date(`${reminderDate}T${reminderTime}`).toISOString();
                if (!reminderDatesList.includes(dateTimeStr)) {
                    setReminderDatesList([...reminderDatesList, dateTimeStr]);
                }
                setReminderDate('');
                setReminderTime('');
            } catch (err) {
                console.error(err);
            }
        }
    };

    const handleScheduleReminder = async () => {
        setRemindersError('');
        const finalEmails = [...reminderEmails];
        if (emailInput.trim()) {
            const cleaned = emailInput.trim();
            const parts = cleaned.split(/[\s,]+/).filter(Boolean);
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            parts.forEach((p) => {
                if (emailRegex.test(p) && !finalEmails.includes(p)) {
                    finalEmails.push(p);
                }
            });
        }

        // Auto-add current date/time values to list if not yet added
        const finalDates = [...reminderDatesList];
        if (reminderDate && reminderTime) {
            try {
                const dateTimeStr = new Date(`${reminderDate}T${reminderTime}`).toISOString();
                if (!finalDates.includes(dateTimeStr)) {
                    finalDates.push(dateTimeStr);
                }
            } catch {
                // A date that cannot be parsed is skipped.
            }
        }

        if (finalEmails.length === 0 || finalDates.length === 0) {
            setRemindersError('Please add at least one email and one reminder date.');
            return;
        }

        setIsSendingReminders(true);
        try {
            await axios.post(route('canvases.reminders.store', canvas.id), {
                emails: finalEmails,
                send_ats: finalDates,
            });
            setReminderEmails([]);
            setEmailInput('');
            setReminderDatesList([]);
            setReminderDate('');
            setReminderTime('');
            await fetchReminders();
            setReminderTab('queue');
        } catch (e) {
            console.error('Failed to schedule reminder:', e);
            const errorMsg = (axios.isAxiosError<{ message?: string }>(e) ? e.response?.data?.message : undefined) || 'Failed to schedule reminder.';
            setRemindersError(errorMsg);
        } finally {
            setIsSendingReminders(false);
        }
    };

    const renderMainView = () => (
        <div className="relative flex h-full flex-col bg-white">
            <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center justify-between rounded-tl-xl rounded-tr-xl border-b border-gray-200 bg-gray-100 px-6">
                <h2 className="text-base font-medium text-gray-800">Share Canvas</h2>
            </div>

            <div className="flex flex-col gap-4 px-6 py-5">
                <div>
                    <label className="mb-2 block text-[13px] font-medium text-[#1a1a1a]">Enter email addresses</label>
                    <div className="flex gap-2">
                        <Input
                            placeholder="name@company.com"
                            className="flex-1 rounded-md border-gray-300 focus-visible:ring-1 focus-visible:ring-teal-500"
                            value={inviteData.email}
                            onChange={(e) => setInviteData('email', e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && sendInvites()}
                        />
                        <Button
                            variant="outline"
                            className="flex items-center gap-2 border-gray-300 px-4 text-[#1a1a1a] shadow-sm hover:bg-gray-50"
                            onClick={() => void handleCopyLink()}
                            disabled={isCopying}
                        >
                            <Copy className="h-4 w-4 text-gray-500" />
                            {isLinkCopied ? 'Copied!' : 'Copy link'}
                        </Button>
                    </div>
                    <p className="mt-2 text-[12px] text-gray-500" aria-live="polite">
                        {copyMessage ??
                            (settingsData.guest_access_mode === 'link'
                                ? 'Anyone with the link can view and comment. No account needed.'
                                : settingsData.guest_access_mode === 'private'
                                  ? 'Only you can open this link.'
                                  : 'Only people in your workspace can open this link.')}
                    </p>
                </div>

                {!showPersonalMessage ? (
                    <button
                        onClick={() => setShowPersonalMessage(true)}
                        className="w-fit text-left text-[13px] font-medium text-teal-700 hover:text-teal-700"
                    >
                        Include a personal message
                    </button>
                ) : (
                    <Textarea
                        placeholder="Add a personal message..."
                        className="min-h-[80px] rounded-md border-gray-300 text-sm focus-visible:ring-1 focus-visible:ring-teal-500"
                        value={inviteData.message}
                        onChange={(e) => setInviteData('message', e.target.value)}
                    />
                )}

                <Button className="btn-primary mt-1 w-[120px]" onClick={sendInvites} disabled={isInviting || !inviteData.email}>
                    {isInviting ? 'Sending...' : 'Send invites'}
                </Button>
            </div>

            {viewers.length > 0 && (
                <div className="border-t border-gray-100 px-6 py-5">
                    <h3 className="mb-3 text-[13px] font-medium text-[#1a1a1a]">Previously viewed</h3>
                    <div className="custom-scrollbar max-h-[140px] overflow-y-auto pr-2">
                        <div className="grid grid-cols-2 gap-y-4">
                            {viewers.map((viewer) => (
                                <div key={viewer.id} className="flex items-center gap-3">
                                    <div
                                        className="flex h-8 w-8 items-center justify-center rounded-full text-[11px] font-medium text-white"
                                        style={{ backgroundColor: avatarColor(viewer.initials) }}
                                    >
                                        {viewer.initials}
                                    </div>
                                    <div className="flex flex-col">
                                        <span
                                            className="w-[120px] truncate text-[13px] leading-tight font-medium text-[#1a1a1a]"
                                            title={viewer.email ?? undefined}
                                        >
                                            {viewer.name}
                                        </span>
                                        <span className="text-[12px] text-gray-500">{viewer.time}</span>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            <div className="border-t border-gray-100 px-6 py-5">
                <div className="flex items-start justify-between">
                    <div>
                        <h3 className="text-[14px] font-medium text-[#1a1a1a]">Control access</h3>
                        <p className="mt-0.5 text-[13px] text-gray-500">Set who can access this canvas.</p>
                    </div>

                    <DropdownMenu open={isDropdownOpen} onOpenChange={setIsDropdownOpen}>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="outline"
                                className="h-9 min-w-[170px] justify-between gap-2 rounded-md border-gray-300 px-3 text-[13px] font-medium text-[#1a1a1a] shadow-sm hover:bg-gray-50"
                            >
                                {accessModeLabels[settingsData.guest_access_mode] || settingsData.guest_access_mode}
                                <ChevronDown className="h-4 w-4 text-gray-500" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-[170px] rounded-lg border-gray-200 p-1 shadow-md">
                            <DropdownMenuItem
                                onSelect={(e) => {
                                    e.preventDefault();
                                    handleAccessModeChange('private');
                                }}
                                className="cursor-pointer rounded-md py-2 text-[13px] text-[#1a1a1a]"
                            >
                                Only me
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onSelect={(e) => {
                                    e.preventDefault();
                                    handleAccessModeChange('invited');
                                }}
                                className="cursor-pointer rounded-md py-2 text-[13px] text-[#1a1a1a]"
                            >
                                Only my team
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onSelect={(e) => {
                                    e.preventDefault();
                                    handleAccessModeChange('link');
                                }}
                                className="cursor-pointer rounded-md py-2 text-[13px] text-[#1a1a1a]"
                            >
                                Anyone with the link
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <div className="mt-4">
                    <p className="text-[13px] font-medium text-[#1a1a1a]">Want to make this more secure?</p>
                    <button
                        onClick={() => setView('password')}
                        className="mt-0.5 inline-flex items-center text-[13px] font-medium text-teal-700 hover:text-teal-700"
                    >
                        <span>Set up a password for this canvas</span>
                        <ChevronRight className="ml-0.5 h-4 w-4" />
                    </button>
                </div>
            </div>

            <div className="relative rounded-b-xl border-t border-gray-100 bg-[#fcfcfc] px-6 py-5">
                <div className="flex items-start justify-between">
                    <div className="pr-8">
                        <h3 className="text-[14px] font-medium text-[#1a1a1a]">Pause commenting</h3>
                        <p className="mt-1 text-[13px] leading-snug text-gray-500">
                            Disable guest commenting now. Your team members can still leave comments and replies.
                        </p>
                    </div>
                    <Switch
                        checked={!settingsData.guest_commenting_enabled}
                        onCheckedChange={(checked) => handlePauseToggle(!checked)}
                        className="mt-1 data-[state=checked]:bg-[#4176FA]"
                    />
                </div>

                {!settingsData.guest_commenting_enabled && (
                    <div className="mt-4 flex items-start gap-3 rounded-lg border border-[#E0E9FF] bg-[#F2F6FF] p-3">
                        <div className="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-[#4176FA] text-white">
                            <Info className="h-3 w-3" />
                        </div>
                        <p className="text-[13px] leading-relaxed text-[#4176FA]">Commenting has been paused.</p>
                    </div>
                )}

                <div className="mt-4">
                    <button
                        onClick={() => setView('deadline')}
                        className="inline-flex items-center text-[13px] font-medium text-teal-700 hover:text-teal-700"
                    >
                        <span>Schedule reminders or edit deadline</span>
                        <ChevronRight className="ml-0.5 h-4 w-4" />
                    </button>
                </div>
            </div>
        </div>
    );

    const renderDeadlineView = () => (
        <div className="relative flex h-full flex-col">
            <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center justify-between rounded-tl-xl rounded-tr-xl border-b border-gray-200 bg-gray-100 px-6">
                <button
                    onClick={() => setView('main')}
                    className="flex items-center text-base font-medium text-gray-800 transition-colors hover:text-gray-600"
                >
                    <ChevronLeft className="mr-1 h-5 w-5 text-gray-500" />
                    Back to Share Canvas Settings
                </button>
            </div>

            <div className="relative mb-4 bg-white p-6 shadow-sm">
                <h3 className="text-[15px] font-semibold text-[#1a1a1a]">Feedback deadline</h3>
                <p className="mt-1 mb-4 text-[13px] text-gray-500">Schedule a deadline in the future to automatically pause commenting.</p>

                <div className="mb-4 flex gap-4">
                    <div className="relative flex-1">
                        <input
                            type={deadlineDate ? 'date' : 'text'}
                            placeholder="Select day"
                            value={deadlineDate}
                            onChange={(e) => setDeadlineDate(e.target.value)}
                            onFocus={(e) => {
                                e.target.type = 'date';
                                try {
                                    e.target.showPicker();
                                } catch {
                                    // showPicker() is not supported everywhere; the date field still opens normally.
                                }
                            }}
                            onBlur={(e) => {
                                if (!e.target.value) e.target.type = 'text';
                            }}
                            className="w-full rounded-lg border border-gray-300 bg-white py-2 pr-10 pl-3.5 text-[14px] text-[#1a1a1a] transition focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 focus:outline-none"
                        />
                        <CalendarIcon className="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    </div>
                    <div className="relative flex-1">
                        <input
                            type={deadlineTime ? 'time' : 'text'}
                            placeholder="Select time"
                            value={deadlineTime}
                            onChange={(e) => setDeadlineTime(e.target.value)}
                            onFocus={(e) => {
                                e.target.type = 'time';
                                try {
                                    e.target.showPicker();
                                } catch {
                                    // showPicker() is not supported everywhere; the date field still opens normally.
                                }
                            }}
                            onBlur={(e) => {
                                if (!e.target.value) e.target.type = 'text';
                            }}
                            className="w-full rounded-lg border border-gray-300 bg-white py-2 pr-10 pl-3.5 text-[14px] text-[#1a1a1a] transition focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 focus:outline-none"
                        />
                        <Clock className="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    </div>
                </div>

                <p className="mt-1 mb-4 text-[12px] text-gray-500">{getTimezoneName()}</p>

                {deadlineDate && deadlineTime && (
                    <p className="mb-4 rounded-lg border border-[#d1e7dd] bg-[#f8fffb] px-3.5 py-2.5 text-[12px] leading-relaxed text-[#0f5132]">
                        Commenting has been set to pause on <strong>{formatDeadlineText(deadlineDate, deadlineTime)}</strong>, {getTimezoneName()}
                    </p>
                )}

                <div className="flex gap-3">
                    <Button onClick={handleUpdateDeadline} disabled={!deadlineDate || !deadlineTime} className="btn-primary">
                        Update deadline
                    </Button>
                    {canvas.feedbackDeadlineAt && (
                        <Button
                            onClick={handleDeleteDeadline}
                            variant="outline"
                            className="h-10 rounded-md border-gray-300 px-4 text-[14px] font-medium text-[#c92a2a] hover:bg-[#fff5f5]"
                        >
                            Delete deadline
                        </Button>
                    )}
                </div>
            </div>

            <div className="rounded-b-xl border-t border-gray-100 bg-white p-6 shadow-sm">
                <h3 className="text-[14px] font-semibold text-[#1a1a1a]">Automated reminders</h3>
                <p className="mt-1 mb-3 text-[13px] text-gray-500">Schedule automated reminders to follow up with anyone for their review.</p>

                {canvas.feedbackDeadlineAt ? (
                    <div className="space-y-3">
                        {reminders.length > 0 && (
                            <div className="flex items-center gap-2 rounded-lg bg-teal-50 px-3.5 py-2.5 text-[13px] text-teal-700">
                                <svg className="h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor">
                                    <path
                                        fillRule="evenodd"
                                        d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z"
                                        clipRule="evenodd"
                                    />
                                </svg>
                                <span>
                                    There {reminders.length === 1 ? 'is' : 'are'} <strong className="font-semibold">{reminders.length}</strong>{' '}
                                    {reminders.length === 1 ? 'reminder' : 'reminders'} in the reminder queue.
                                </span>
                            </div>
                        )}
                        <button
                            onClick={() => {
                                setView('reminders');
                                setReminderTab(reminders.length > 0 ? 'queue' : 'new');
                            }}
                            className="inline-flex items-center gap-1 text-[13px] font-medium text-teal-700 hover:underline"
                        >
                            <span>{reminders.length > 0 ? 'View reminders' : 'Schedule reminders'}</span>
                            <ChevronRight className="h-4 w-4" />
                        </button>
                    </div>
                ) : (
                    <p className="text-[12px] text-gray-400 italic">You can add a reminder once a feedback deadline has been set above.</p>
                )}
            </div>
        </div>
    );

    const renderRemindersView = () => (
        <div className="relative flex h-full flex-col">
            <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center justify-between rounded-tl-xl rounded-tr-xl border-b border-gray-200 bg-gray-100 px-6">
                <button
                    onClick={() => setView('deadline')}
                    className="flex items-center text-base font-medium text-gray-800 transition-colors hover:text-gray-600"
                >
                    <ChevronLeft className="mr-1 h-5 w-5 text-gray-500" />
                    Back to Feedback Deadline
                </button>
            </div>

            <div className="mb-4 bg-white p-6 shadow-sm">
                <h3 className="mb-4 text-[15px] font-semibold text-[#1a1a1a]">Deadline reminders</h3>

                <div className="mb-6 flex border-b border-gray-200">
                    <button
                        onClick={() => setReminderTab('new')}
                        className={`w-1/2 border-b-2 px-4 py-2 text-center text-[14px] font-medium transition-colors ${
                            reminderTab === 'new' ? 'border-[#4176FA] text-[#4176FA]' : 'border-transparent text-gray-500 hover:text-gray-700'
                        }`}
                    >
                        New reminder
                    </button>
                    <button
                        onClick={() => setReminderTab('queue')}
                        className={`flex w-1/2 items-center justify-center gap-1.5 border-b-2 px-4 py-2 text-center text-[14px] font-medium transition-colors ${
                            reminderTab === 'queue' ? 'border-[#4176FA] text-[#4176FA]' : 'border-transparent text-gray-500 hover:text-gray-700'
                        }`}
                    >
                        <span>Reminder queue</span>
                        <span className="rounded-full bg-[#f0efed] px-1.5 py-0.5 text-xs text-[#6f6964]">{reminders.length}</span>
                    </button>
                </div>

                {canvas.feedbackDeadlineAt && (
                    <div className="mb-4 text-xs text-gray-500">
                        Commenting has been set to pause on{' '}
                        {new Date(canvas.feedbackDeadlineAt).toLocaleString('en-US', {
                            weekday: 'long',
                            month: 'long',
                            day: 'numeric',
                            year: 'numeric',
                            hour: '2-digit',
                            minute: '2-digit',
                        })}
                        , {getTimezoneName()}
                    </div>
                )}

                {remindersError && (
                    <div className="mb-4 flex items-start gap-2 rounded-lg border border-[#f8d7da] bg-[#f8d7da]/30 p-3 text-[13px] text-[#842029]">
                        <span className="font-semibold">⚠️</span>
                        <div>{remindersError}</div>
                    </div>
                )}

                {reminderTab === 'new' ? (
                    <div className="mb-2">
                        <div className="flex gap-6">
                            <div className="flex-1">
                                <label className="mb-2 block text-[13px] font-medium text-[#1a1a1a]">Enter emails to send reminders to:</label>
                                <div className="flex min-h-[38px] flex-wrap gap-1.5 rounded-lg border border-gray-300 bg-white p-2 focus-within:border-teal-500 focus-within:ring-2 focus-within:ring-teal-500/20">
                                    {reminderEmails.map((email) => (
                                        <span
                                            key={email}
                                            className="inline-flex items-center gap-1 rounded border border-teal-100 bg-teal-50 px-2 py-1 text-xs font-medium text-teal-700 select-none"
                                        >
                                            {email}
                                            <button
                                                type="button"
                                                onClick={() => setReminderEmails(reminderEmails.filter((e) => e !== email))}
                                                className="text-teal-700 hover:text-teal-800 focus:outline-none"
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
                                        className="min-w-[120px] flex-1 bg-transparent text-sm text-[#1a1a1a] focus:outline-none"
                                    />
                                </div>
                            </div>

                            <div className="flex-1">
                                <label className="mb-2 block text-[13px] font-medium text-[#1a1a1a]">Select day and time:</label>
                                <div className="space-y-3">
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
                                                } catch {
                                                    // showPicker() is not supported everywhere; the date field still opens normally.
                                                }
                                            }}
                                            onBlur={(e) => {
                                                if (!e.target.value) e.target.type = 'text';
                                            }}
                                            className="w-full rounded-lg border border-gray-300 bg-white py-2 pr-10 pl-3.5 text-[14px] text-[#1a1a1a] transition focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 focus:outline-none"
                                        />
                                        <CalendarIcon className="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-gray-400" />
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
                                                } catch {
                                                    // showPicker() is not supported everywhere; the date field still opens normally.
                                                }
                                            }}
                                            onBlur={(e) => {
                                                if (!e.target.value) e.target.type = 'text';
                                            }}
                                            className="w-full rounded-lg border border-gray-300 bg-white py-2 pr-10 pl-3.5 text-[14px] text-[#1a1a1a] transition focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 focus:outline-none"
                                        />
                                        <Clock className="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-gray-400" />
                                    </div>

                                    <div className="flex flex-col gap-3 pt-2">
                                        {reminderDate && reminderTime ? (
                                            <button
                                                type="button"
                                                onClick={handleAddReminderDate}
                                                className="inline-flex w-fit items-center gap-1 text-left text-[13px] font-medium text-[#0F766E] hover:text-[#164ff0]"
                                            >
                                                Add reminder date
                                            </button>
                                        ) : (
                                            <span className="cursor-not-allowed text-[13px] font-medium text-gray-300 select-none">
                                                Add reminder date
                                            </span>
                                        )}

                                        {reminderDatesList.length > 0 && (
                                            <div className="flex flex-col gap-2">
                                                {reminderDatesList.map((dStr) => (
                                                    <span
                                                        key={dStr}
                                                        className="mr-1 mb-1 inline-block rounded-md border border-teal-200 bg-teal-50 px-2 py-1 text-sm text-teal-700"
                                                    >
                                                        <span>{formatReminderDateTime(dStr)}</span>
                                                        <button
                                                            type="button"
                                                            onClick={() => setReminderDatesList(reminderDatesList.filter((d) => d !== dStr))}
                                                            className="ml-2 shrink-0 text-teal-700 hover:text-teal-800 focus:outline-none"
                                                        >
                                                            <X className="size-4" />
                                                        </button>
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                    </div>

                                    <div className="pt-2">
                                        <button
                                            type="button"
                                            onClick={handleScheduleReminder}
                                            disabled={
                                                isSendingReminders ||
                                                (reminderEmails.length === 0 && !emailInput.trim()) ||
                                                (reminderDatesList.length === 0 && (!reminderDate || !reminderTime))
                                            }
                                            className="btn-primary"
                                        >
                                            {isSendingReminders ? 'Creating...' : 'Create reminders'}
                                        </button>
                                        <p className="mt-3 text-left text-[13px] font-normal text-gray-500">{getTimezoneName()}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                ) : (
                    <div className="min-h-[150px]">
                        {isLoadingReminders ? (
                            <div className="flex h-full items-center justify-center pt-8 text-gray-500">
                                <p className="text-[13px]">Loading reminders...</p>
                            </div>
                        ) : reminders.length === 0 ? (
                            <div className="flex flex-col items-center justify-center pt-8 text-gray-500">
                                <Clock className="mb-2 h-8 w-8 text-gray-300" />
                                <p className="text-[13px]">No reminders in queue.</p>
                            </div>
                        ) : (
                            <div className="space-y-3 pt-2">
                                {(
                                    Object.values(
                                        reminders.reduce(
                                            (acc, rem) => {
                                                const timeKey = `${new Date(rem.send_at).getTime()}-${rem.status ?? 'pending'}`;
                                                if (!acc[timeKey]) acc[timeKey] = [];
                                                acc[timeKey].push(rem);
                                                return acc;
                                            },
                                            {} as Record<string, typeof reminders>,
                                        ),
                                    ) as ScheduledReminder[][]
                                ).map((group) => {
                                    const primaryRem = group[0];
                                    const status: 'pending' | 'sent' | 'cancelled' = primaryRem.status ?? 'pending';
                                    const heading =
                                        status === 'sent'
                                            ? 'Reminder sent to'
                                            : status === 'cancelled'
                                              ? 'Reminder cancelled for'
                                              : 'Reminder scheduled to send to';
                                    return (
                                        <div
                                            key={primaryRem.id}
                                            className="flex items-start justify-between rounded-xl border border-gray-200 bg-white p-4 shadow-sm"
                                        >
                                            <div className="flex items-start gap-3.5 pr-2">
                                                <div className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#eafaf1] text-[#2b8a3e]">
                                                    <Send className="h-4 w-4" />
                                                </div>
                                                <div className="space-y-1">
                                                    <p className="flex items-center gap-2 text-[13px] leading-relaxed text-[#1a1a1a]">
                                                        {heading}
                                                        <span
                                                            data-testid="reminder-status"
                                                            className={`rounded-full px-2 py-0.5 text-[11px] font-medium ${
                                                                status === 'sent'
                                                                    ? 'bg-[#ecfdf5] text-[#047857]'
                                                                    : status === 'cancelled'
                                                                      ? 'bg-[#f1f0ee] text-[#6b6661]'
                                                                      : 'bg-[#fff7ed] text-[#b45309]'
                                                            }`}
                                                        >
                                                            {status === 'sent' ? 'Sent' : status === 'cancelled' ? 'Cancelled' : 'Pending'}
                                                        </span>
                                                    </p>
                                                    <div className="mt-1 flex flex-wrap gap-1">
                                                        {group.map((r) => (
                                                            <span
                                                                key={r.email}
                                                                className="inline-flex items-center rounded-full bg-[#eef2ff] px-2 py-0.5 text-[11px] font-medium text-[#3730a3]"
                                                            >
                                                                {r.email}
                                                            </span>
                                                        ))}
                                                    </div>
                                                    <p className="mt-1 text-[13px] leading-relaxed text-[#1a1a1a]">
                                                        on {formatReminderDateTime(primaryRem.send_at)}, {getTimezoneName()}
                                                    </p>
                                                    <p className="text-[11px] text-gray-400">
                                                        Created {formatCreationText(primaryRem.created_at)} by {primaryRem.created_by || 'a teammate'}
                                                    </p>
                                                </div>
                                            </div>
                                            {status === 'pending' && (
                                                <button
                                                    type="button"
                                                    aria-label="Delete scheduled reminder"
                                                    onClick={() => {
                                                        setConfirmConfig({
                                                            title: 'Delete scheduled reminder?',
                                                            description: `This will delete ${group.length === 1 ? 'this scheduled reminder' : `these ${group.length} scheduled reminders`}. The recipients will no longer receive this email.`,
                                                            confirmLabel: 'Delete reminder',
                                                            variant: 'danger',
                                                            onConfirm: async () => {
                                                                for (const r of group) {
                                                                    await axios
                                                                        .delete(route('canvases.reminders.destroy', r.id))
                                                                        .catch(console.error);
                                                                }
                                                                fetchReminders();
                                                            },
                                                        });
                                                    }}
                                                    className="shrink-0 rounded-lg p-1.5 text-gray-400 transition-colors hover:bg-red-50 hover:text-red-600"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                )}
            </div>

            <div className="flex-1 rounded-b-xl bg-white p-6 shadow-sm">
                <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-[0_2px_10px_rgba(0,0,0,0.04)]">
                    <div className="border-b border-gray-100 bg-gray-50 py-2 text-center">
                        <span className="text-[12px] font-medium tracking-widest text-gray-500 uppercase">Example email reminder</span>
                    </div>

                    <div className="p-6 pt-5">
                        <p className="mb-4 text-[14px] font-medium text-[#1a1a1a]">Hey there,</p>
                        <p className="mb-6 text-[14px] leading-relaxed text-[#1a1a1a]">
                            Just a quick reminder! <span className="font-bold">Valentin</span> is waiting for your feedback on{' '}
                            <span className="border-b border-gray-300 pb-[1px] font-bold">Homepage Review</span>. You have{' '}
                            <span className="font-bold">15 days left</span> before commenting is paused on Dec 10, 2024 at 6:52am.
                        </p>

                        <Button className="mb-6 h-9 rounded-md bg-[#1a1a1a] px-5 text-[13px] font-medium text-white hover:bg-black">
                            Leave feedback
                        </Button>

                        <p className="text-[14px] leading-tight font-medium text-[#1a1a1a]">Cheers,</p>
                        <p className="mt-1 text-[14px] leading-tight font-medium text-[#1a1a1a]">Team CanvasCue</p>
                    </div>
                </div>
            </div>
        </div>
    );

    const renderPasswordView = () => (
        <div className="relative flex h-full flex-col bg-white">
            <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center justify-between rounded-tl-xl rounded-tr-xl border-b border-gray-200 bg-gray-100 px-6">
                <button
                    onClick={() => setView('main')}
                    className="flex items-center text-base font-medium text-gray-800 transition-colors hover:text-gray-600"
                >
                    <ChevronLeft className="mr-1 h-5 w-5 text-gray-500" />
                    Back to Share Canvas Settings
                </button>
            </div>

            <div className="flex flex-col gap-4 px-6 py-6 pb-8">
                <div>
                    <h3 className="text-[14px] font-medium text-[#1a1a1a]">Set Up Secure Password</h3>
                    <p className="mt-1 text-[13px] text-gray-500">Only those with the password will be able to access it.</p>
                </div>

                <div className="mt-2">
                    <label className="mb-1.5 block text-[13px] font-medium text-[#1a1a1a]">Password</label>
                    <Input
                        type="password"
                        placeholder="••••••••"
                        className="h-10 rounded-md border-gray-300 text-[14px] focus-visible:ring-1 focus-visible:ring-teal-500"
                    />
                </div>
                <div className="mt-4">
                    <Button className="btn-primary w-[70px]">Save</Button>
                </div>
            </div>
        </div>
    );

    return (
        <>
            <Dialog open={isOpen} onOpenChange={setIsOpen}>
                <DialogTrigger asChild>
                    {children ? (
                        children
                    ) : (
                        <Button variant="outline" size="sm" className="gap-2">
                            <Share2 className="h-4 w-4" />
                            Share
                        </Button>
                    )}
                </DialogTrigger>
                <DialogContent
                    onInteractOutside={(e) => {
                        e.preventDefault();
                    }}
                    className="custom-scrollbar max-h-[90vh] !gap-0 overflow-y-auto rounded-xl border-0 bg-transparent p-0 shadow-2xl sm:max-w-[560px]"
                >
                    <style
                        dangerouslySetInnerHTML={{
                            __html: `
                        .custom-scrollbar::-webkit-scrollbar {
                            width: 6px;
                        }
                        .custom-scrollbar::-webkit-scrollbar-track {
                            background: transparent; 
                        }
                        .custom-scrollbar::-webkit-scrollbar-thumb {
                            background: #d1d5db; 
                            border-radius: 10px;
                        }
                        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
                            background: #9ca3af; 
                        }
                    `,
                        }}
                    />

                    {view === 'main' && renderMainView()}
                    {view === 'deadline' && renderDeadlineView()}
                    {view === 'reminders' && renderRemindersView()}
                    {view === 'password' && renderPasswordView()}
                </DialogContent>
            </Dialog>

            {confirmConfig && (
                <ConfirmationDialog
                    open={!!confirmConfig}
                    onOpenChange={(open) => !open && setConfirmConfig(null)}
                    title={confirmConfig.title}
                    description={confirmConfig.description}
                    confirmLabel={confirmConfig.confirmLabel}
                    variant={confirmConfig.variant || 'danger'}
                    onConfirm={() => {
                        confirmConfig.onConfirm();
                        setConfirmConfig(null);
                    }}
                />
            )}
        </>
    );
}
