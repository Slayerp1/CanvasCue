import { type BreadcrumbItem, type SharedData } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useRef, useState } from 'react';

import { AppSidebarShell } from '@/components/app-sidebar-shell';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import SettingsLayout from '@/layouts/settings/layout';
import { avatarColor, avatarInitials } from '@/lib/avatar';
import { cn } from '@/lib/utils';
import { Camera } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Profile settings',
        href: '/settings/profile',
    },
];

type NotificationPreferences = {
    email_notifications_enabled: boolean;
    email_notification_frequency: string;
    client_email_notifications_enabled: boolean;
    client_email_notification_frequency: string;
};

export default function Profile({
    mustVerifyEmail,
    status,
    notificationPreferences,
    googleSignIn = null,
}: {
    mustVerifyEmail: boolean;
    status?: string;
    notificationPreferences: NotificationPreferences;
    /** Null when Google sign-in is not configured on this server. */
    googleSignIn?: { connected: boolean } | null;
}) {
    const { auth } = usePage<SharedData>().props;

    const { data, setData, patch, errors, processing, recentlySuccessful, isDirty } = useForm({
        name: auth.user.name,
        email: auth.user.email,
        google_sign_in_enabled: Boolean(auth.user.google_sign_in_enabled ?? true),
        ...notificationPreferences,
    });
    const avatarInput = useRef<HTMLInputElement>(null);

    const uploadAvatar = (event: React.ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];
        if (!file) return;

        router.post(
            route('profile.avatar.update'),
            {
                avatar: file,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onFinish: () => {
                    if (avatarInput.current) avatarInput.current.value = '';
                },
            },
        );
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        patch(route('profile.update'));
    };

    return (
        <AppSidebarShell activePage="settings">
            <Head title="Profile settings" />

            <SettingsLayout>
                <div className="space-y-8">
                    <form onSubmit={submit} className="space-y-0 pb-20">
                        <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-center md:gap-16">
                            <div>
                                <Label htmlFor="avatar-upload">Profile picture</Label>
                                <p className="text-muted-foreground mt-1 text-sm">Your avatar is displayed near comments and notifications.</p>
                            </div>
                            <div className="flex items-center gap-4">
                                <TooltipProvider>
                                    <Tooltip>
                                        <TooltipTrigger asChild>
                                            <div className="group relative size-20">
                                                <Avatar className={cn('size-20', !auth.user.avatar && avatarColor(auth.user.name))}>
                                                    {auth.user.avatar && <AvatarImage src={auth.user.avatar} alt={auth.user.name} />}
                                                    <AvatarFallback className="bg-transparent text-2xl font-medium text-white">
                                                        {avatarInitials(auth.user.name)}
                                                    </AvatarFallback>
                                                </Avatar>
                                                <button
                                                    type="button"
                                                    aria-label="Upload new avatar"
                                                    onClick={() => avatarInput.current?.click()}
                                                    className="absolute inset-0 grid place-items-center rounded-full border-2 border-teal-500 bg-white/90 text-teal-700 opacity-0 shadow-sm transition-opacity group-focus-within:opacity-100 group-hover:opacity-100 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-teal-600"
                                                >
                                                    <Camera className="size-7" />
                                                </button>
                                            </div>
                                        </TooltipTrigger>
                                        <TooltipContent>Upload new avatar</TooltipContent>
                                    </Tooltip>
                                </TooltipProvider>
                                <input
                                    id="avatar-upload"
                                    ref={avatarInput}
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    className="sr-only"
                                    onChange={uploadAvatar}
                                />
                            </div>
                        </div>
                        <Separator />

                        <SettingsRow title="Password" description="Your password is used to log in to CanvasCue.">
                            <div className="flex items-center gap-8">
                                <ChangePasswordDialog />
                                <button type="button" className="text-foreground text-sm font-medium hover:underline">
                                    Remove password
                                </button>
                            </div>
                        </SettingsRow>

                        <Separator />

                        <SettingsRow title="Email notifications" description="Control how you receive emails from CanvasCue.">
                            <NotificationControl
                                enabled={data.email_notifications_enabled}
                                onEnabledChange={(enabled) => setData('email_notifications_enabled', enabled)}
                                frequency={data.email_notification_frequency}
                                onFrequencyChange={(frequency) => setData('email_notification_frequency', frequency)}
                                description="You will receive emails on new comments or updates."
                                enabledLabel="Enable email notifications"
                                frequencyLabel="Email notification frequency"
                            />
                        </SettingsRow>

                        <Separator />

                        <SettingsRow title="Client email notifications" description="Control how your clients receive emails from CanvasCue.">
                            <NotificationControl
                                enabled={data.client_email_notifications_enabled}
                                onEnabledChange={(enabled) => setData('client_email_notifications_enabled', enabled)}
                                frequency={data.client_email_notification_frequency}
                                onFrequencyChange={(frequency) => setData('client_email_notification_frequency', frequency)}
                                description="Your clients will receive emails on new comments or updates."
                                enabledLabel="Enable client email notifications"
                                frequencyLabel="Client email notification frequency"
                            />
                        </SettingsRow>

                        <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-center md:gap-16">
                            <div>
                                <Label htmlFor="name">Full name</Label>
                                <p className="text-muted-foreground mt-1 text-sm">This is shown near your comments and notifications.</p>
                            </div>
                            <div>
                                <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required autoComplete="name" />
                                <InputError className="mt-2" message={errors.name} />
                            </div>
                        </div>
                        <Separator />

                        <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-center md:gap-16">
                            <div>
                                <Label htmlFor="email">Email address</Label>
                                <p className="text-muted-foreground mt-1 text-sm">Notification emails are sent here.</p>
                            </div>
                            <div>
                                <Input id="email" type="email" value={data.email} readOnly disabled autoComplete="username" />
                                <p className="text-muted-foreground mt-2 text-xs">Email changes are managed through your sign-in provider.</p>
                            </div>
                        </div>
                        <Separator />

                        {googleSignIn && (
                            <>
                                <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-center md:gap-16">
                                    <div>
                                        <Label htmlFor="google-sign-in">Sign in with Google</Label>
                                        <p className="text-muted-foreground mt-1 text-sm">
                                            {googleSignIn.connected
                                                ? 'Your Google account is linked. Turn this off to require your password.'
                                                : 'Allow signing in with the Google account that uses this email.'}
                                        </p>
                                    </div>
                                    <Switch
                                        id="google-sign-in"
                                        checked={data.google_sign_in_enabled}
                                        onCheckedChange={(checked) => setData('google_sign_in_enabled', checked)}
                                        aria-label="Sign in with Google"
                                    />
                                </div>
                                <Separator />
                            </>
                        )}

                        {mustVerifyEmail && auth.user.email_verified_at === null && (
                            <div>
                                <p className="mt-2 text-sm text-neutral-800">
                                    Your email address is unverified.
                                    <Link
                                        href={route('verification.send')}
                                        method="post"
                                        as="button"
                                        className="rounded-md text-sm text-neutral-600 underline hover:text-neutral-900 focus:ring-2 focus:ring-offset-2 focus:outline-hidden"
                                    >
                                        Click here to re-send the verification email.
                                    </Link>
                                </p>

                                {status === 'verification-link-sent' && (
                                    <div className="mt-2 text-sm font-medium text-green-600">
                                        A new verification link has been sent to your email address.
                                    </div>
                                )}
                            </div>
                        )}

                        {/* Sticky Save changes button */}
                        <div className="fixed right-0 bottom-0 left-0 z-40 flex items-center justify-end gap-4 border-t border-gray-200 bg-white/80 px-6 py-4 shadow-sm backdrop-blur-md">
                            <Transition
                                show={recentlySuccessful}
                                enter="transition ease-in-out"
                                enterFrom="opacity-0"
                                leave="transition ease-in-out"
                                leaveTo="opacity-0"
                            >
                                <p className="text-sm text-neutral-600">Saved</p>
                            </Transition>
                            <Button
                                type="submit"
                                disabled={processing || !isDirty}
                                className={
                                    isDirty
                                        ? 'h-9 bg-[#0F766E] px-5 text-[13px] font-medium text-white transition-all hover:bg-[#164ff0]'
                                        : 'h-9 cursor-not-allowed border border-gray-200 bg-gray-100 px-5 text-[13px] font-medium text-gray-400'
                                }
                            >
                                Save changes
                            </Button>
                        </div>
                    </form>
                </div>
            </SettingsLayout>
        </AppSidebarShell>
    );
}

function SettingsRow({ title, description, children }: { title: string; description: string; children: React.ReactNode }) {
    return (
        <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-center md:gap-16">
            <div>
                <Label className="settings-section-title">{title}</Label>
                <p className="text-muted-foreground mt-1 text-sm">{description}</p>
            </div>
            <div>{children}</div>
        </div>
    );
}

function NotificationControl({
    enabled,
    onEnabledChange,
    frequency,
    onFrequencyChange,
    description,
    enabledLabel,
    frequencyLabel,
}: {
    enabled: boolean;
    onEnabledChange: (value: boolean) => void;
    frequency: string;
    onFrequencyChange: (value: string) => void;
    description: string;
    enabledLabel: string;
    frequencyLabel: string;
}) {
    return (
        <div className="space-y-3">
            <Switch checked={enabled} onCheckedChange={onEnabledChange} aria-label={enabledLabel} />
            <p className="text-muted-foreground text-sm">{description}</p>
            <Select value={frequency} onValueChange={onFrequencyChange}>
                <SelectTrigger className="w-64" aria-label={frequencyLabel}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="instantly">Instantly</SelectItem>
                    <SelectItem value="every_30_minutes">Every 30 minutes</SelectItem>
                    <SelectItem value="once_per_day">Once per day</SelectItem>
                </SelectContent>
            </Select>
        </div>
    );
}

function ChangePasswordDialog() {
    const [open, setOpen] = useState(false);
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);
    const { data, setData, errors, put, reset, processing } = useForm({ current_password: '', password: '', password_confirmation: '' });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('password.update'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setOpen(false);
            },
            onError: (formErrors) => {
                if (formErrors.password) {
                    reset('password', 'password_confirmation');
                    passwordInput.current?.focus();
                }
                if (formErrors.current_password) {
                    reset('current_password');
                    currentPasswordInput.current?.focus();
                }
            },
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(val) => {
                setOpen(val);
                if (!val) reset();
            }}
        >
            <DialogTrigger asChild>
                <Button type="button" variant="outline">
                    Change password
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[calc(100dvh-24px)] max-w-[calc(100dvw-24px)] overflow-hidden rounded-xl border border-gray-200 bg-white p-0 shadow-xl sm:max-w-[500px]">
                <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center rounded-t-xl border-b border-gray-200 bg-gray-100 px-6">
                    <DialogTitle className="text-base !font-normal !text-gray-800">Change your password</DialogTitle>
                </div>
                <form onSubmit={submit} className="grid gap-4 p-6 text-left">
                    <p className="text-muted-foreground mb-2 text-[13px] leading-relaxed">
                        Enter your current password and a new password to update your credentials.
                    </p>
                    <div className="grid gap-2">
                        <Label htmlFor="dialog-current-password">Current password</Label>
                        <Input
                            id="dialog-current-password"
                            ref={currentPasswordInput}
                            type="password"
                            value={data.current_password}
                            onChange={(event) => setData('current_password', event.target.value)}
                            placeholder="Current password"
                            autoComplete="current-password"
                        />
                        <InputError message={errors.current_password} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="dialog-new-password">New password</Label>
                        <Input
                            id="dialog-new-password"
                            ref={passwordInput}
                            type="password"
                            value={data.password}
                            onChange={(event) => setData('password', event.target.value)}
                            placeholder="New password"
                            autoComplete="new-password"
                        />
                        <InputError message={errors.password} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="dialog-password-confirmation">Confirm new password</Label>
                        <Input
                            id="dialog-password-confirmation"
                            type="password"
                            value={data.password_confirmation}
                            onChange={(event) => setData('password_confirmation', event.target.value)}
                            placeholder="Confirm new password"
                            autoComplete="new-password"
                        />
                        <InputError message={errors.password_confirmation} />
                    </div>
                    <div className="mt-2 flex justify-end gap-3">
                        <DialogClose asChild>
                            <Button type="button" variant="outline" className="h-9 border-gray-300 px-4 text-[13px] font-medium">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="h-9 bg-[#0F766E] px-4 text-[13px] font-medium text-white hover:bg-[#164ff0]"
                        >
                            Save changes
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
