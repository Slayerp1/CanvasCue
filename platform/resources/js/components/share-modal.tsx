import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTrigger } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { avatarColor } from '@/lib/avatar';
import { router, useForm } from '@inertiajs/react';
import { CalendarIcon, ChevronDown, ChevronLeft, Clock, Copy, Info, Share2, X } from 'lucide-react';
import { useState } from 'react';

interface ShareModalProps {
    canvas: any;
    children?: React.ReactNode;
}

export function ShareModal({ canvas, children }: ShareModalProps) {
    const [isOpen, setIsOpen] = useState(false);
    const [view, setView] = useState<'main' | 'deadline' | 'reminders' | 'password'>('main');

    const [showPersonalMessage, setShowPersonalMessage] = useState(false);
    const [isLinkCopied, setIsLinkCopied] = useState(false);
    const [showPauseConfirm, setShowPauseConfirm] = useState(false);
    const [showDeleteConfirm, setShowDeleteConfirm] = useState(false);
    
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

    // Use actual viewers if available, otherwise fallback to mock
    const viewers = canvas.viewers || [];

    const { data: settingsData, setData: setSettingsData, post: postSettings } = useForm({
        guest_access_mode: canvas.guestAccessMode || 'Anyone with the link',
        guest_commenting_enabled: canvas.guestCommentingEnabled !== false,
        feedback_deadline_at: canvas.feedbackDeadlineAt || '',
    });

    const { data: inviteData, setData: setInviteData, post: postInvite, reset: resetInvite, processing: isInviting } = useForm({
        email: '',
        message: '',
    });

    const handleCopyLink = () => {
        const url = route('canvases.review', canvas.id);
        const absoluteUrl = url.startsWith('http') ? url : window.location.origin + url;
        navigator.clipboard.writeText(absoluteUrl);
        setIsLinkCopied(true);
        setTimeout(() => setIsLinkCopied(false), 2000);
    };

    const handlePauseToggle = (checked: boolean) => {
        if (!checked) {
            setShowPauseConfirm(true);
        } else {
            setSettingsData('guest_commenting_enabled', true);
            updateSettings({ guest_commenting_enabled: true });
        }
    };

    const confirmPause = () => {
        setSettingsData('guest_commenting_enabled', false);
        setSettingsData('feedback_deadline_at', '');
        setShowPauseConfirm(false);
        updateSettings({ guest_commenting_enabled: false, feedback_deadline_at: '' });
    };

    const cancelPause = () => {
        setShowPauseConfirm(false);
    };

    const handleAccessModeChange = (mode: string) => {
        setSettingsData('guest_access_mode', mode);
        updateSettings({ guest_access_mode: mode });
    };

    const updateSettings = (overrideData: any = {}) => {
        router.post(route('canvases.settings.update', canvas.id), { ...settingsData, ...overrideData }, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                // Settings updated
            }
        });
    };

    const handleUpdateDeadline = () => {
        if (!deadlineDate || !deadlineTime) return;
        try {
            // Ensure time has seconds for stricter browsers
            const timeString = deadlineTime.length === 5 ? `${deadlineTime}:00` : deadlineTime;
            const isoString = new Date(`${deadlineDate}T${timeString}`).toISOString();
            
            const tzIdentifier = Intl.DateTimeFormat().resolvedOptions().timeZone;
            // Best effort for a friendly timezone name (e.g., India Standard Time)
            const tzName = new Date().toLocaleTimeString(undefined, { timeZoneName: 'long' }).split(' ').slice(2).join(' ') || tzIdentifier;

            setSettingsData('feedback_deadline_at', isoString);
            updateSettings({ 
                feedback_deadline_at: isoString,
                timezone_identifier: tzIdentifier,
                timezone_name: tzName
            });
        } catch (e) {
            console.error('Invalid date/time format:', { deadlineDate, deadlineTime, error: e });
        }
    };

    const handleDeleteDeadline = () => {
        setShowDeleteConfirm(true);
    };

    const confirmDeleteDeadline = () => {
        setDeadlineDate('');
        setDeadlineTime('');
        setSettingsData('feedback_deadline_at', '');
        updateSettings({ feedback_deadline_at: '' });
        setShowDeleteConfirm(false);
    };

    const sendInvites = () => {
        if (!inviteData.email) return;
        postInvite(route('canvases.share.invite', canvas.id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                resetInvite();
                setShowPersonalMessage(false);
            }
        });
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
                            className="flex-1 rounded-md border-gray-300 focus-visible:ring-1 focus-visible:ring-blue-500"
                            value={inviteData.email}
                            onChange={(e) => setInviteData('email', e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && sendInvites()}
                        />
                        <Button
                            variant="outline"
                            className="flex items-center gap-2 border-gray-300 px-4 text-[#1a1a1a] shadow-sm hover:bg-gray-50"
                            onClick={handleCopyLink}
                        >
                            <Copy className="h-4 w-4 text-gray-500" />
                            {isLinkCopied ? 'Copied!' : 'Copy link'}
                        </Button>
                    </div>
                </div>

                {!showPersonalMessage ? (
                    <button
                        onClick={() => setShowPersonalMessage(true)}
                        className="w-fit text-left text-[13px] font-medium text-blue-500 hover:text-blue-600"
                    >
                        Include a personal message
                    </button>
                ) : (
                    <Textarea
                        placeholder="Add a personal message..."
                        className="min-h-[80px] rounded-md border-gray-300 text-sm focus-visible:ring-1 focus-visible:ring-blue-500"
                        value={inviteData.message}
                        onChange={(e) => setInviteData('message', e.target.value)}
                    />
                )}

                <Button 
                    className="mt-1 h-10 w-[120px] rounded-md bg-[#4176FA] text-[14px] font-medium text-white shadow-sm hover:bg-blue-600"
                    onClick={sendInvites}
                    disabled={isInviting || !inviteData.email}
                >
                    {isInviting ? 'Sending...' : 'Send invites'}
                </Button>
            </div>

            {viewers.length > 0 && (
                <div className="border-t border-gray-100 px-6 py-5">
                    <h3 className="mb-3 text-[13px] font-medium text-[#1a1a1a]">Previously viewed</h3>
                    <div className="custom-scrollbar max-h-[140px] overflow-y-auto pr-2">
                        <div className="grid grid-cols-2 gap-y-4">
                            {viewers.map((viewer: any) => (
                                <div key={viewer.id} className="flex items-center gap-3">
                                    <div
                                        className="flex h-8 w-8 items-center justify-center rounded-full text-[11px] font-medium text-white"
                                        style={{ backgroundColor: avatarColor(viewer.initials) }}
                                    >
                                        {viewer.initials}
                                    </div>
                                    <div className="flex flex-col">
                                        <span className="w-[120px] truncate text-[13px] leading-tight font-medium text-[#1a1a1a]" title={viewer.email}>{viewer.name}</span>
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

                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="outline"
                                className="h-9 min-w-[170px] justify-between gap-2 rounded-md border-gray-300 px-3 text-[13px] font-medium text-[#1a1a1a] shadow-sm hover:bg-gray-50"
                            >
                                {settingsData.guest_access_mode}
                                <ChevronDown className="h-4 w-4 text-gray-500" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-[170px] rounded-lg border-gray-200 p-1 shadow-md">
                            <DropdownMenuItem
                                onClick={() => handleAccessModeChange('Only me')}
                                className="cursor-pointer rounded-md py-2 text-[13px] text-[#1a1a1a]"
                            >
                                Only me
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onClick={() => handleAccessModeChange('Only my team')}
                                className="cursor-pointer rounded-md py-2 text-[13px] text-[#1a1a1a]"
                            >
                                Only my team
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onClick={() => handleAccessModeChange('Anyone with the link')}
                                className="cursor-pointer rounded-md py-2 text-[13px] text-[#1a1a1a]"
                            >
                                Anyone with the link
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <div className="mt-4">
                    <p className="text-[13px] font-medium text-[#1a1a1a]">Want to make this more secure?</p>
                    <button onClick={() => setView('password')} className="mt-0.5 text-[13px] font-medium text-blue-500 hover:text-blue-600">
                        Set up a password for this canvas &gt;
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
                        <p className="text-[13px] leading-relaxed text-[#4176FA]">
                            Commenting has been paused.
                        </p>
                    </div>
                )}

                <div className="mt-4">
                    <button onClick={() => setView('deadline')} className="text-[13px] font-medium text-blue-500 hover:text-blue-600">
                        Schedule reminders or edit deadline &gt;
                    </button>
                </div>

                {showPauseConfirm && (
                    <div className="absolute inset-0 z-20 flex items-center justify-center rounded-b-xl bg-[#3a3736]/40 backdrop-blur-[1px]">
                        <div className="w-[85%] rounded-[16px] border border-gray-800 bg-[#1a1a1a] p-5 shadow-2xl">
                            <p className="mb-6 text-[14px] leading-relaxed text-[#a1a1aa]">
                                Pausing comments now will delete your existing feedback deadline. Your canvas will be in read-only mode, effective
                                immediately.
                            </p>
                            <div className="flex justify-end gap-3">
                                <Button
                                    onClick={cancelPause}
                                    variant="outline"
                                    className="h-9 rounded-full border-0 bg-transparent px-5 text-[14px] text-white hover:bg-white/10 hover:text-white"
                                >
                                    Cancel
                                </Button>
                                <Button
                                    onClick={confirmPause}
                                    className="h-9 rounded-full border-0 bg-[#4176FA] px-5 text-[14px] text-white hover:bg-blue-600"
                                >
                                    OK
                                </Button>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );

    const renderDeadlineView = () => (
        <div className="relative flex h-full flex-col bg-[#fdfdfd]">
            <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center justify-between rounded-tl-xl rounded-tr-xl border-b border-gray-200 bg-gray-100 px-6">
                <button
                    onClick={() => setView('main')}
                    className="flex items-center text-base font-medium text-gray-800 transition-colors hover:text-gray-600"
                >
                    <ChevronLeft className="mr-1 h-5 w-5 text-gray-500" />
                    Back to Share Canvas Settings
                </button>
            </div>

            <div className="mb-4 bg-white p-6 shadow-sm relative">
                <h3 className="text-[15px] font-semibold text-[#1a1a1a]">Feedback deadline</h3>
                <p className="mt-1 mb-4 text-[13px] text-gray-500">Schedule a deadline in the future to automatically pause commenting.</p>

                <div className="mb-4 flex gap-4">
                    <div className="relative flex-1">
                        <Input 
                            type="date" 
                            value={deadlineDate} 
                            onChange={(e) => setDeadlineDate(e.target.value)} 
                            className="pr-10 text-[14px] focus-visible:ring-blue-500 [&::-webkit-calendar-picker-indicator]:absolute [&::-webkit-calendar-picker-indicator]:right-0 [&::-webkit-calendar-picker-indicator]:h-full [&::-webkit-calendar-picker-indicator]:w-10 [&::-webkit-calendar-picker-indicator]:cursor-pointer [&::-webkit-calendar-picker-indicator]:opacity-0" 
                        />
                        <CalendarIcon className="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    </div>
                    <div className="relative flex-1">
                        <Input 
                            type="time" 
                            value={deadlineTime} 
                            onChange={(e) => setDeadlineTime(e.target.value)} 
                            className="pr-10 text-[14px] focus-visible:ring-blue-500 [&::-webkit-calendar-picker-indicator]:absolute [&::-webkit-calendar-picker-indicator]:right-0 [&::-webkit-calendar-picker-indicator]:h-full [&::-webkit-calendar-picker-indicator]:w-10 [&::-webkit-calendar-picker-indicator]:cursor-pointer [&::-webkit-calendar-picker-indicator]:opacity-0" 
                        />
                        <Clock className="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    </div>
                </div>

                {deadlineDate && deadlineTime && (
                    <p className="mb-6 text-[13px] leading-relaxed text-gray-500 italic">
                        Commenting has been set to pause on {new Date(`${deadlineDate}T${deadlineTime}`).toLocaleString(undefined, {
                            dateStyle: 'long',
                            timeStyle: 'short',
                        })}
                    </p>
                )}

                <div className="flex gap-3">
                    <Button 
                        onClick={handleUpdateDeadline}
                        disabled={!deadlineDate || !deadlineTime}
                        className="h-10 rounded-md bg-[#4176FA] px-4 text-[14px] font-medium text-white hover:bg-blue-600"
                    >
                        Update deadline
                    </Button>
                    <Button
                        onClick={handleDeleteDeadline}
                        variant="outline"
                        className="h-10 rounded-md border-gray-300 px-4 text-[14px] font-medium text-[#1a1a1a] shadow-sm hover:bg-gray-50"
                    >
                        Delete deadline
                    </Button>
                </div>
                
                {showDeleteConfirm && (
                    <div className="absolute inset-0 z-20 flex items-center justify-center bg-[#fdfdfd]/70 backdrop-blur-[1px]">
                        <div className="w-[85%] rounded-[16px] border border-gray-800 bg-[#1a1a1a] p-5 shadow-2xl">
                            <p className="mb-6 text-[14px] leading-relaxed text-[#a1a1aa]">
                                Are you sure you want to delete this future feedback deadline?
                            </p>
                            <div className="flex justify-end gap-3">
                                <Button
                                    onClick={() => setShowDeleteConfirm(false)}
                                    className="h-9 rounded-md bg-[#27272a] px-4 text-[13px] font-medium text-white hover:bg-[#3f3f46]"
                                >
                                    Cancel
                                </Button>
                                <Button
                                    onClick={confirmDeleteDeadline}
                                    className="h-9 rounded-md bg-blue-600 px-4 text-[13px] font-medium text-white hover:bg-blue-700"
                                >
                                    OK
                                </Button>
                            </div>
                        </div>
                    </div>
                )}
            </div>

            <div className="rounded-b-xl bg-white p-6 shadow-sm">
                <h3 className="text-[14px] font-semibold text-[#1a1a1a]">Automated reminders</h3>
                <p className="mt-1 mb-3 text-[13px] text-gray-500">Schedule automated reminders to follow up with anyone for their review.</p>

                <button onClick={() => setView('reminders')} className="text-[13px] font-medium text-blue-500 hover:text-blue-600">
                    Schedule reminders &gt;
                </button>
            </div>
        </div>
    );

    const renderRemindersView = () => (
        <div className="relative flex h-full flex-col bg-[#fdfdfd]">
            <div className="flex items-center border-b border-gray-100 bg-white px-4 py-4">
                <button
                    onClick={() => setView('deadline')}
                    className="flex items-center text-[15px] font-medium text-[#1a1a1a] transition-colors hover:text-gray-700"
                >
                    <ChevronLeft className="mr-1 h-5 w-5 text-gray-500" />
                    Back to Feedback Deadline
                </button>
                <button onClick={() => setIsOpen(false)} className="ml-auto text-gray-400 transition-colors hover:text-gray-600">
                    <X className="h-5 w-5" />
                </button>
            </div>

            <div className="mb-4 bg-white p-6 shadow-sm">
                <h3 className="mb-4 text-[15px] font-semibold text-[#1a1a1a]">Deadline reminders</h3>

                <div className="mb-6 flex border-b border-gray-200">
                    <button className="w-1/2 border-b-2 border-[#4176FA] px-4 py-2 text-center text-[14px] font-medium text-[#4176FA]">
                        New reminder
                    </button>
                    <button className="w-1/2 border-b-2 border-transparent px-4 py-2 text-center text-[14px] font-medium text-gray-500 transition-colors hover:text-gray-700">
                        Reminder queue
                    </button>
                </div>

                <div className="mb-2 flex gap-6">
                    <div className="flex-1">
                        <label className="mb-2 block text-[13px] font-medium text-[#1a1a1a]">Enter emails to send reminders to:</label>
                        <Input placeholder="team.member@company.com" className="text-[14px] focus-visible:ring-blue-500" />
                    </div>

                    <div className="flex-1">
                        <label className="mb-2 block text-[13px] font-medium text-[#1a1a1a]">Select day and time:</label>
                        <div className="space-y-3">
                            <div className="relative">
                                <Input 
                                    type="date"
                                    className="pr-10 text-[14px] focus-visible:ring-blue-500 [&::-webkit-calendar-picker-indicator]:absolute [&::-webkit-calendar-picker-indicator]:right-0 [&::-webkit-calendar-picker-indicator]:h-full [&::-webkit-calendar-picker-indicator]:w-10 [&::-webkit-calendar-picker-indicator]:cursor-pointer [&::-webkit-calendar-picker-indicator]:opacity-0" 
                                />
                                <CalendarIcon className="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-gray-400" />
                            </div>
                            <div className="relative">
                                <Input 
                                    type="time"
                                    className="pr-10 text-[14px] focus-visible:ring-blue-500 [&::-webkit-calendar-picker-indicator]:absolute [&::-webkit-calendar-picker-indicator]:right-0 [&::-webkit-calendar-picker-indicator]:h-full [&::-webkit-calendar-picker-indicator]:w-10 [&::-webkit-calendar-picker-indicator]:cursor-pointer [&::-webkit-calendar-picker-indicator]:opacity-0" 
                                />
                                <Clock className="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-gray-400" />
                            </div>
                            <p className="mt-1 text-right text-[12px] text-gray-500">India Standard Time</p>
                        </div>
                    </div>
                </div>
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
                        <p className="mt-1 text-[14px] leading-tight font-medium text-[#1a1a1a]">Team Pastel</p>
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
                        className="h-10 rounded-md border-gray-300 text-[14px] focus-visible:ring-1 focus-visible:ring-blue-500"
                    />
                </div>

                <div className="mt-4">
                    <Button className="h-9 w-[70px] rounded-md bg-[#4176FA] text-[14px] font-medium text-white shadow-sm hover:bg-blue-600">
                        Save
                    </Button>
                </div>
            </div>
        </div>
    );

    return (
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
            <DialogContent className="!gap-0 overflow-y-auto rounded-xl border-0 bg-transparent p-0 shadow-2xl sm:max-w-[560px] max-h-[90vh] custom-scrollbar">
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
    );
}
