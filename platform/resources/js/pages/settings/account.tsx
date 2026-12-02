import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';
import SettingsLayout from '@/layouts/settings/layout';
import { avatarColor, avatarInitials } from '@/lib/avatar';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { FormEventHandler } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Account settings', href: '/settings/account' }];

interface Member {
    id: string;
    name: string;
    email: string;
    role: string;
    avatar?: string;
}

interface Invitation {
    id: string;
    email: string;
    role: string;
}

interface AccountProps {
    assetDownloadsEnabled?: boolean;
    members?: Member[];
    invitationsCount?: number;
    invitations?: Invitation[];
}

export default function Account({ assetDownloadsEnabled = true, members = [], invitationsCount = 0, invitations = [] }: AccountProps) {
    const { currentWorkspace } = usePage<SharedData>().props;
    const invitationForm = useForm({ email: '', role: 'member' });

    const { data, setData, post, processing, recentlySuccessful, isDirty } = useForm({
        asset_downloads_enabled: assetDownloadsEnabled,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('account.settings.update'), {
            preserveScroll: true,
        });
    };

    const invite: FormEventHandler = (event) => {
        event.preventDefault();
        if (!currentWorkspace) return;
        invitationForm.post(`/workspaces/${currentWorkspace.id}/invitations`, {
            onSuccess: () => {
                invitationForm.reset();
            },
        });
    };

    const canManageInvitations = currentWorkspace?.role === 'owner' || currentWorkspace?.role === 'admin';

    // Check if free plan limit reached (max 10 users)
    const isFreePlan = !currentWorkspace?.plan_code || currentWorkspace.plan_code === 'free';
    const noInvitesLeft = isFreePlan && members.length + invitationsCount >= 10;

    return (
        <AppSidebarShell activePage="settings">
            <Head title="Account settings" />
            <SettingsLayout>
                <div className="space-y-0 text-left font-sans text-[#262626]">
                    {/* Header */}
                    <div className="pb-6">
                        <h2 className="text-[20px] font-semibold text-[#111]">Account settings</h2>
                        <p className="text-muted-foreground mt-1 text-[13px]">Manage your general account settings, preferences, and team.</p>
                    </div>

                    <Separator />

                    {/* Section 1: Asset downloads */}
                    <form id="account-settings-form" onSubmit={submit} className="space-y-0">
                        <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-start md:gap-16">
                            <div>
                                <Label className="settings-section-title">Asset downloads</Label>
                                <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">
                                    Allow clients and guests to download original asset files from the canvas.
                                </p>
                            </div>
                            <div className="flex flex-col items-start gap-2.5">
                                <Switch
                                    checked={data.asset_downloads_enabled}
                                    onCheckedChange={(checked) => setData('asset_downloads_enabled', checked)}
                                    aria-label="Toggle asset downloads"
                                    disabled={!canManageInvitations}
                                />
                                <span className="text-[13px] font-medium text-gray-500">
                                    Asset downloads are turned {data.asset_downloads_enabled ? 'on' : 'off'}.
                                </span>
                                {!canManageInvitations && (
                                    <span className="text-[12px] text-gray-500">Only workspace owners and admins can change this.</span>
                                )}
                            </div>
                        </div>
                    </form>

                    <Separator />

                    {/* Section 2: Invite team members */}
                    <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-start md:gap-16">
                        <div>
                            <Label className="settings-section-title">Invite team members</Label>
                            <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">
                                Send an invitation email to join your team. Your Free plan includes 10 users.
                            </p>
                        </div>
                        <div className="space-y-4">
                            {noInvitesLeft ? (
                                <div className="flex items-center gap-3 rounded-lg border border-amber-200 bg-amber-50/50 px-4 py-3 text-amber-800">
                                    <AlertTriangle className="size-5 shrink-0 text-amber-600" />
                                    <span className="text-[13px] leading-normal font-medium">
                                        No invites left, upgrade your plan to add more team members.
                                    </span>
                                </div>
                            ) : (
                                canManageInvitations && (
                                    <form onSubmit={invite} className="grid w-full max-w-[400px] gap-4 text-left">
                                        <div className="grid gap-2">
                                            <Label htmlFor="invite-email" className="text-[13px] font-semibold text-[#44403c]">
                                                Email address
                                            </Label>
                                            <Input
                                                id="invite-email"
                                                type="email"
                                                value={invitationForm.data.email}
                                                onChange={(event) => invitationForm.setData('email', event.target.value)}
                                                placeholder="name@example.com"
                                                disabled={invitationForm.processing}
                                                required
                                            />
                                            {invitationForm.errors.email && (
                                                <div className="text-destructive text-sm">{invitationForm.errors.email}</div>
                                            )}
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="invite-role" className="text-[13px] font-semibold text-[#44403c]">
                                                Role
                                            </Label>
                                            <Select
                                                value={invitationForm.data.role}
                                                onValueChange={(value) => invitationForm.setData('role', value)}
                                                disabled={invitationForm.processing}
                                            >
                                                <SelectTrigger id="invite-role" className="w-full border-gray-300 bg-white text-left">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent className="border-gray-200 bg-white shadow-lg">
                                                    <SelectItem value="admin">Admin</SelectItem>
                                                    <SelectItem value="member">Member</SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        <div className="mt-2 flex justify-end">
                                            <Button
                                                type="submit"
                                                disabled={invitationForm.processing}
                                                className="h-9 bg-[#0F766E] px-5 text-[13px] font-semibold text-white hover:bg-[#164ff0]"
                                            >
                                                {invitationForm.processing ? 'Sending…' : 'Send invitation'}
                                            </Button>
                                        </div>
                                    </form>
                                )
                            )}
                        </div>
                    </div>

                    <Separator />

                    {/* Section 3: Manage team */}
                    <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-start md:gap-16">
                        <div>
                            <Label className="settings-section-title">Manage team</Label>
                            <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">
                                There is {members.length} active {members.length === 1 ? 'member' : 'members'}
                                {invitationsCount > 0
                                    ? ` and ${invitationsCount} pending ${invitationsCount === 1 ? 'invitation' : 'invitations'}`
                                    : ' and no pending invitations'}
                                .
                            </p>
                        </div>
                        <div className="space-y-4">
                            <div className="divide-y divide-gray-100">
                                {members.map((member) => (
                                    <div key={member.id} className="flex items-center justify-between py-3 first:pt-0 last:pb-0">
                                        <div className="flex items-center gap-3">
                                            <Avatar className={`size-[50px] rounded-full ${!member.avatar && avatarColor(member.name)}`}>
                                                <AvatarImage src={member.avatar} alt={member.name} />
                                                <AvatarFallback className="text-sm font-semibold text-white">
                                                    {avatarInitials(member.name)}
                                                </AvatarFallback>
                                            </Avatar>
                                            <div className="text-left leading-none">
                                                <div className="text-sm font-semibold text-gray-900">{member.name}</div>
                                                <div className="mt-1 text-sm text-gray-500">{member.email}</div>
                                            </div>
                                        </div>
                                        <span className="text-sm text-gray-500 capitalize">{member.role}</span>
                                    </div>
                                ))}
                                {invitations.map((inv) => (
                                    <div key={inv.id} className="flex items-center justify-between py-3">
                                        <div className="flex items-center gap-3">
                                            <Avatar className="flex size-[50px] items-center justify-center rounded-full border border-gray-100 bg-gray-200 text-gray-500">
                                                <AvatarFallback className="bg-gray-100 text-sm font-semibold text-gray-500 capitalize">
                                                    {inv.email.substring(0, 2).toUpperCase()}
                                                </AvatarFallback>
                                            </Avatar>
                                            <div className="text-left leading-none">
                                                <div className="text-sm font-semibold text-gray-900">{inv.email}</div>
                                                <div className="mt-1 text-sm font-semibold text-amber-600">Pending invitation</div>
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-4">
                                            <span className="text-sm text-gray-500 capitalize">{inv.role}</span>
                                            {canManageInvitations && (
                                                <button
                                                    onClick={() =>
                                                        router.delete(
                                                            route('workspaces.invitations.destroy', {
                                                                workspace: currentWorkspace?.id,
                                                                invitation: inv.id,
                                                            }),
                                                        )
                                                    }
                                                    className="cursor-pointer text-sm font-medium text-red-500 hover:text-red-700"
                                                >
                                                    Revoke
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>

                    <div className="h-20" />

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
                            form="account-settings-form"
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
                </div>
            </SettingsLayout>
        </AppSidebarShell>
    );
}
