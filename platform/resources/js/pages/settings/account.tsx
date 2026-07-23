import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Dialog, DialogContent, DialogClose, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState, FormEventHandler } from 'react';
import { avatarColor, avatarInitials } from '@/lib/avatar';
import { AlertCircle, X } from 'lucide-react';
import { Transition } from '@headlessui/react';
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Account settings', href: '/settings/account' }];

interface Member {
    id: string;
    name: string;
    email: string;
    role: string;
    avatar?: string;
}

interface AccountProps {
    workspaceName: string;
    members: Member[];
    invitationsCount: number;
    assetDownloadsEnabled: boolean;
    planCode: string;
}

export default function Account({
    workspaceName,
    members = [],
    invitationsCount = 0,
    assetDownloadsEnabled = true,
    planCode = 'free',
}: AccountProps) {
    const { auth, currentWorkspace } = usePage<SharedData>().props;
    const [inviteOpen, setInviteOpen] = useState(false);
    const [createWorkspaceOpen, setCreateWorkspaceOpen] = useState(false);
    const invitationForm = useForm({ email: '', role: 'member' });
    const workspaceForm = useForm({ name: '' });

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
                setInviteOpen(false);
                invitationForm.reset();
            },
        });
    };

    const canManageInvitations = currentWorkspace?.role === 'owner' || currentWorkspace?.role === 'admin';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Account settings" />
            <SettingsLayout>
                <div className="space-y-0 text-left font-sans text-[#262626]">
                    
                    {/* Header */}
                    <div className="pb-6">
                        <h2 className="text-[20px] font-semibold text-[#111]">Account settings</h2>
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
                                />
                                <span className="text-[13px] text-gray-500 font-medium">
                                    Asset downloads are turned {data.asset_downloads_enabled ? 'on' : 'off'}.
                                </span>
                            </div>
                        </div>
                    </form>

                    <Separator />

                    {/* Section 2: Invite team members */}
                    <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-start md:gap-16">
                        <div>
                            <Label className="settings-section-title">Invite team members</Label>
                            <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">
                                Send an invitation email to join your team. Your Free plan includes 1 user.
                            </p>
                        </div>
                        <div className="w-full space-y-4">
                            {canManageInvitations && (
                                <Dialog open={inviteOpen} onOpenChange={setInviteOpen}>
                                    <DialogTrigger asChild>
                                        <Button type="button" variant="outline" className="h-9 px-4 text-[13px] border-gray-300 font-medium">
                                            Invite member
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent className="max-w-[calc(100dvw-24px)] max-h-[calc(100dvh-24px)] overflow-hidden bg-white rounded-xl border border-gray-200 shadow-xl sm:max-w-[500px] p-0">
                                         <div className="bg-gray-100 sticky top-0 left-0 right-0 h-14 rounded-t-xl flex items-center z-10 border-b border-gray-200 px-6">
                                             <DialogTitle className="text-base !text-gray-800 !font-normal">Invite workspace member</DialogTitle>
                                         </div>
                                        <form onSubmit={invite} className="p-6 grid gap-4 text-left">
                                            <div className="grid gap-2">
                                                <Label htmlFor="invitation-email">Email address</Label>
                                                <Input
                                                    id="invitation-email"
                                                    type="email"
                                                    value={invitationForm.data.email}
                                                    onChange={(event) => invitationForm.setData('email', event.target.value)}
                                                    disabled={invitationForm.processing}
                                                    required
                                                />
                                                {invitationForm.errors.email && <div className="text-destructive text-sm">{invitationForm.errors.email}</div>}
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="invitation-role">Role</Label>
                                                <Select value={invitationForm.data.role} onValueChange={(role) => invitationForm.setData('role', role)}>
                                                    <SelectTrigger id="invitation-role">
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent className="bg-white">
                                                        <SelectItem value="member">Member</SelectItem>
                                                        <SelectItem value="admin">Admin</SelectItem>
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                             <div className="flex justify-end mt-2">
                                                 <Button type="submit" disabled={invitationForm.processing} className="bg-[#2563ff] hover:bg-[#164ff0] text-white">
                                                     Send invitation
                                                 </Button>
                                             </div>
                                        </form>
                                    </DialogContent>
                                </Dialog>
                            )}
                            <div className="flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50/50 p-4 text-amber-800">
                                <AlertCircle className="size-5 shrink-0 text-amber-600 mt-0.5" />
                                <span className="text-[13px] font-medium leading-normal">
                                    No invites left, upgrade your plan to add more team members.
                                </span>
                            </div>
                        </div>
                    </div>

                    <Separator />

                    {/* Section 3: Manage team */}
                    <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-start md:gap-16">
                        <div>
                            <Label className="settings-section-title">Manage team</Label>
                            <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">
                                There is {members.length} active member{members.length === 1 ? '' : 's'} and {invitationsCount} pending invitation{invitationsCount === 1 ? '' : 's'}.
                            </p>
                        </div>
                        <div className="w-full space-y-4">
                            {members.map((member) => (
                                <div key={member.id} className="flex items-center justify-between py-2 ">
                                    <div className="flex items-center">
                                        <Avatar className={`size-8 overflow-hidden rounded-full ${!member.avatar && avatarColor(member.name)}`}>
                                            <AvatarImage src={member.avatar} alt={member.name} />
                                            <AvatarFallback className="rounded-lg bg-transparent text-white font-normal text-xs">
                                                {avatarInitials(member.name)}
                                            </AvatarFallback>
                                        </Avatar>
                                        <div className="ml-3">
                                            <p className="text-[13px] font-normal text-gray-900 leading-tight">{member.name}</p>
                                            <p className="text-[12px] text-gray-500 leading-tight">{member.email}</p>
                                        </div>
                                    </div>
                                    <span className="text-[12px] font-normal text-gray-500 capitalize">{member.role}</span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <Separator />

                    {/* Section 4: Workspaces */}
                    <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-start md:gap-16">
                        <div>
                            <Label className="settings-section-title">Workspaces</Label>
                            <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">
                                Manage your workspaces or switch between them.
                            </p>
                        </div>
                        <div className="w-full space-y-4">
                            <div className="flex justify-between items-center pb-2">
                                <span className="text-[13px] text-gray-500 font-medium">Your workspaces</span>
                                 <Dialog open={createWorkspaceOpen} onOpenChange={(open) => {
                                     setCreateWorkspaceOpen(open);
                                     if (!open) workspaceForm.reset();
                                 }}>
                                     <DialogTrigger asChild>
                                         <Button type="button" variant="outline" className="h-9 px-4 text-[13px] border-gray-300 font-medium">
                                             Create workspace
                                         </Button>
                                     </DialogTrigger>
                                     <DialogContent className="max-w-[calc(100dvw-24px)] max-h-[calc(100dvh-24px)] overflow-hidden bg-white rounded-xl border border-gray-200 shadow-xl sm:max-w-[500px] p-0">
                                         <div className="bg-gray-100 sticky top-0 left-0 right-0 h-14 rounded-t-xl flex items-center z-10 border-b border-gray-200 px-6">
                                             <DialogTitle className="text-base !text-gray-800 !font-normal">Create new workspace</DialogTitle>
                                         </div>
                                         <form onSubmit={(e) => {
                                             e.preventDefault();
                                             workspaceForm.post(route('workspaces.store'), {
                                                 onSuccess: () => {
                                                     workspaceForm.reset();
                                                     setCreateWorkspaceOpen(false);
                                                 }
                                             });
                                         }} className="p-6 grid gap-4 text-left">
                                             <div className="grid gap-2">
                                                 <Label htmlFor="new-workspace-name">Workspace name</Label>
                                                 <Input
                                                     id="new-workspace-name"
                                                     value={workspaceForm.data.name}
                                                     onChange={(event) => workspaceForm.setData('name', event.target.value)}
                                                     disabled={workspaceForm.processing}
                                                     autoFocus
                                                     required
                                                 />
                                                 {workspaceForm.errors.name && <div className="text-destructive text-sm">{workspaceForm.errors.name}</div>}
                                             </div>
                                              <div className="flex justify-end mt-2">
                                                  <Button type="submit" disabled={workspaceForm.processing} className="bg-[#2563ff] hover:bg-[#164ff0] text-white">
                                                      {workspaceForm.processing ? 'Creating…' : 'Create workspace'}
                                                  </Button>
                                              </div>
                                         </form>
                                     </DialogContent>
                                 </Dialog>
                            </div>

                            <div className="space-y-3">
                                {auth.workspaces?.map((ws) => (
                                    <div key={ws.id} className="flex items-center justify-between py-2.5 border-b border-gray-50">
                                        <div>
                                            <span className="text-[13px] font-semibold text-gray-900">{ws.name}</span>
                                            {currentWorkspace?.id === ws.id && (
                                                <span className="ml-2 text-[11px] text-gray-400 bg-gray-100 px-1.5 py-0.5 rounded font-normal">Active</span>
                                            )}
                                        </div>
                                        <div className="flex items-center gap-3">
                                            <span className="text-[12px] text-gray-500 capitalize">{ws.role}</span>
                                            {currentWorkspace?.id !== ws.id && (
                                                <Link 
                                                    href={`/workspaces/${ws.id}/switch`} 
                                                    method="post" 
                                                    as="button" 
                                                    className="text-[12px] font-semibold text-[#2563ff] hover:underline"
                                                >
                                                    Switch
                                                </Link>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>

                    {/* Sticky Save changes button */}
                    <div className="fixed bottom-0 right-0 left-0 md:left-64 bg-white/80 backdrop-blur-md border-t border-gray-200 py-4 px-6 md:px-8 flex justify-end items-center gap-4 z-40 shadow-sm">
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
                            className={isDirty 
                                ? "bg-[#2563ff] hover:bg-[#164ff0] text-white h-9 px-5 text-[13px] font-medium transition-all" 
                                : "bg-gray-100 text-gray-400 border border-gray-200 h-9 px-5 text-[13px] font-medium cursor-not-allowed"}
                        >
                            Save changes
                        </Button>
                    </div>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
