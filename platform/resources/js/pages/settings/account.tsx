import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState, FormEventHandler } from 'react';
import { avatarColor, avatarInitials } from '@/lib/avatar';
import { AlertCircle } from 'lucide-react';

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
    const { currentWorkspace } = usePage<SharedData>().props;
    const [downloadsEnabled, setDownloadsEnabled] = useState(assetDownloadsEnabled);
    const [inviteOpen, setInviteOpen] = useState(false);
    const invitationForm = useForm({ email: '', role: 'member' });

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

    const toggleAssetDownloads = (checked: boolean) => {
        setDownloadsEnabled(checked);
        router.post(route('account.settings.update'), {
            asset_downloads_enabled: checked,
        }, {
            preserveScroll: true,
        });
    };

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
                    <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-start md:gap-16">
                        <div>
                            <Label className="text-[14px] font-semibold text-gray-900">Asset downloads</Label>
                            <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">
                                Allow clients and guests to download original asset files from the canvas.
                            </p>
                        </div>
                        <div className="flex flex-col items-start gap-2.5">
                            <Switch 
                                checked={downloadsEnabled} 
                                onCheckedChange={toggleAssetDownloads} 
                                aria-label="Toggle asset downloads"
                            />
                            <span className="text-[13px] text-gray-500 font-medium">
                                Asset downloads are turned {downloadsEnabled ? 'on' : 'off'}.
                            </span>
                        </div>
                    </div>

                    <Separator />

                    {/* Section 2: Invite team members */}
                    <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-start md:gap-16">
                        <div>
                            <Label className="text-[14px] font-semibold text-gray-900">Invite team members</Label>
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
                                    <DialogContent className="bg-white">
                                        <DialogHeader>
                                            <DialogTitle>Invite workspace member</DialogTitle>
                                        </DialogHeader>
                                        <form onSubmit={invite} className="mt-4 grid gap-4">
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
                                            <Button type="submit" disabled={invitationForm.processing} className="bg-[#2563ff] hover:bg-[#164ff0] text-white">
                                                Send invitation
                                            </Button>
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
                            <Label className="text-[14px] font-semibold text-gray-900">Manage team</Label>
                            <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">
                                There is {members.length} active member{members.length === 1 ? '' : 's'} and {invitationsCount} pending invitation{invitationsCount === 1 ? '' : 's'}.
                            </p>
                        </div>
                        <div className="w-full space-y-4">
                            {members.map((member) => (
                                <div key={member.id} className="flex items-center justify-between py-2 border-b border-gray-50">
                                    <div className="flex items-center">
                                        <Avatar className={`size-8 overflow-hidden rounded-full ${!member.avatar && avatarColor(member.name)}`}>
                                            <AvatarImage src={member.avatar} alt={member.name} />
                                            <AvatarFallback className="rounded-lg bg-transparent text-white font-semibold text-xs">
                                                {avatarInitials(member.name)}
                                            </AvatarFallback>
                                        </Avatar>
                                        <div className="ml-3">
                                            <p className="text-[13px] font-semibold text-gray-900 leading-tight">{member.name}</p>
                                            <p className="text-[12px] text-gray-500 leading-tight">{member.email}</p>
                                        </div>
                                    </div>
                                    <span className="text-[12px] font-semibold text-gray-500 capitalize">{member.role}</span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <Separator />

                    {/* Section 4: Manage payment method */}
                    <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-start md:gap-16">
                        <div>
                            <Label className="text-[14px] font-semibold text-gray-900">Manage payment method</Label>
                            <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">
                                Set up or change your credit card details.
                            </p>
                        </div>
                        <div className="w-full flex items-center justify-between">
                            <span className="text-[13px] text-gray-500 font-medium">No card on file.</span>
                            <Button type="button" variant="outline" className="h-9 px-4 text-[13px] border-gray-300 font-medium">
                                Add a card
                            </Button>
                        </div>
                    </div>

                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
