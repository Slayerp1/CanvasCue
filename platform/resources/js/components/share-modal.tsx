import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useForm } from '@inertiajs/react';
import { Share2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface ShareModalProps {
    canvas: any;
}

export function ShareModal({ canvas }: ShareModalProps) {
    const [isOpen, setIsOpen] = useState(false);

    // We mock existing settings from the canvas object or default them
    // since `canvas` type might not have all these yet, we will fallback safely
    const existingMode = (canvas as any).guestAccessMode || 'disabled';
    const existingCommenting = (canvas as any).guestCommentingEnabled || false;

    const settingsForm = useForm({
        guest_access_mode: existingMode,
        guest_commenting_enabled: existingCommenting,
        password: '',
        feedback_deadline_at: '',
    });

    const linkForm = useForm({
        expires_in_days: '',
    });

    const inviteForm = useForm({
        email: '',
        message: '',
        expires_in_days: '',
    });

    const updateSettings: FormEventHandler = (e) => {
        e.preventDefault();
        settingsForm.post(route('canvases.settings.update', canvas.id), {
            preserveScroll: true,
            onSuccess: () => alert('Settings updated'),
        });
    };

    const generateLink: FormEventHandler = (e) => {
        e.preventDefault();
        linkForm.post(route('canvases.share-links.generate', canvas.id), {
            preserveScroll: true,
            onSuccess: () => alert('Link generated. In a real app this would display the new link.'),
        });
    };

    const inviteGuest: FormEventHandler = (e) => {
        e.preventDefault();
        inviteForm.post(route('canvases.invitations.store', canvas.id), {
            preserveScroll: true,
            onSuccess: () => {
                inviteForm.reset();
                alert('Invitation sent');
            },
        });
    };

    return (
        <Dialog open={isOpen} onOpenChange={setIsOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm" className="gap-2">
                    <Share2 className="h-4 w-4" />
                    Share
                </Button>
            </DialogTrigger>
            <DialogContent className="!gap-0 overflow-hidden p-0 sm:max-w-[500px]">
                <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center rounded-tl-xl rounded-tr-xl border-b border-gray-200 bg-gray-100">
                    <DialogTitle className="mt-4 mb-3 ml-6 text-base font-medium text-gray-800">Share Canvas</DialogTitle>
                    <DialogDescription className="sr-only">Manage who has access to review this canvas.</DialogDescription>
                </div>

                <div className="p-6">
                    <Tabs defaultValue="settings" className="mt-4">
                        <TabsList className="grid w-full grid-cols-3">
                            <TabsTrigger value="settings">Settings</TabsTrigger>
                            <TabsTrigger value="link">Share Link</TabsTrigger>
                            <TabsTrigger value="invite">Invite</TabsTrigger>
                        </TabsList>

                        <TabsContent value="settings" className="space-y-4 pt-4">
                            <form onSubmit={updateSettings} className="space-y-4">
                                <div className="space-y-2">
                                    <Label>Guest Access Mode</Label>
                                    <Select
                                        value={settingsForm.data.guest_access_mode}
                                        onValueChange={(v) => settingsForm.setData('guest_access_mode', v)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Select mode" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="disabled">Disabled</SelectItem>
                                            <SelectItem value="link">Anyone with the link</SelectItem>
                                            <SelectItem value="invited">Invited guests only</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="flex items-center justify-between rounded-lg border p-3">
                                    <div className="space-y-0.5">
                                        <Label>Guest Commenting</Label>
                                        <p className="text-muted-foreground text-sm">Allow guests to leave comments</p>
                                    </div>
                                    <Switch
                                        checked={settingsForm.data.guest_commenting_enabled}
                                        onCheckedChange={(c: boolean) => settingsForm.setData('guest_commenting_enabled', c)}
                                    />
                                </div>

                                <div className="space-y-2">
                                    <Label>Password Protection (Optional)</Label>
                                    <Input
                                        type="password"
                                        placeholder="Enter a new password to set/change"
                                        value={settingsForm.data.password}
                                        onChange={(e) => settingsForm.setData('password', e.target.value)}
                                    />
                                    {settingsForm.errors.password && <div className="text-destructive text-sm">{settingsForm.errors.password}</div>}
                                </div>

                                <div className="space-y-2">
                                    <Label>Feedback Deadline (Optional)</Label>
                                    <Input
                                        type="date"
                                        value={settingsForm.data.feedback_deadline_at}
                                        onChange={(e) => settingsForm.setData('feedback_deadline_at', e.target.value)}
                                    />
                                </div>

                                <Button type="submit" disabled={settingsForm.processing} className="w-full">
                                    Save Settings
                                </Button>
                            </form>
                        </TabsContent>

                        <TabsContent value="link" className="space-y-4 pt-4">
                            <form onSubmit={generateLink} className="space-y-4">
                                <div className="space-y-2">
                                    <Label>Expires in (days, optional)</Label>
                                    <Input
                                        type="number"
                                        placeholder="e.g. 7"
                                        value={linkForm.data.expires_in_days}
                                        onChange={(e) => linkForm.setData('expires_in_days', e.target.value)}
                                    />
                                </div>
                                <Button type="submit" disabled={linkForm.processing} className="w-full">
                                    Generate New Link
                                </Button>
                            </form>
                        </TabsContent>

                        <TabsContent value="invite" className="space-y-4 pt-4">
                            <form onSubmit={inviteGuest} className="space-y-4">
                                <div className="space-y-2">
                                    <Label>Email address</Label>
                                    <Input
                                        type="email"
                                        required
                                        placeholder="guest@example.com"
                                        value={inviteForm.data.email}
                                        onChange={(e) => inviteForm.setData('email', e.target.value)}
                                    />
                                    {inviteForm.errors.email && <div className="text-destructive text-sm">{inviteForm.errors.email}</div>}
                                </div>
                                <div className="space-y-2">
                                    <Label>Message (Optional)</Label>
                                    <Input value={inviteForm.data.message} onChange={(e) => inviteForm.setData('message', e.target.value)} />
                                </div>
                                <Button type="submit" disabled={inviteForm.processing} className="w-full">
                                    Send Invitation
                                </Button>
                            </form>
                        </TabsContent>
                    </Tabs>
                </div>
            </DialogContent>
        </Dialog>
    );
}
