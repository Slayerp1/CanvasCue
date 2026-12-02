import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { MoreHorizontal, RefreshCw, Settings, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Workspace settings', href: '/settings/workspace' }];

interface WorkspaceProps {
    workspaceName: string;
    planCode?: string;
}

export default function WorkspaceSettings({ workspaceName, planCode = 'free' }: WorkspaceProps) {
    const { auth, currentWorkspace } = usePage<SharedData>().props;
    const ownedWorkspacesCount = auth.workspaces?.filter((ws: any) => ws.role === 'owner').length || 0;
    const [createWorkspaceOpen, setCreateWorkspaceOpen] = useState(false);
    const workspaceForm = useForm({ name: '' });

    const [renameOpen, setRenameOpen] = useState(false);
    const [renameWorkspace, setRenameWorkspace] = useState<any>(null);
    const renameForm = useForm({ name: '' });

    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleteWorkspace, setDeleteWorkspace] = useState<any>(null);
    const deleteForm = useForm({});

    const triggerRename = (ws: any) => {
        setRenameWorkspace(ws);
        renameForm.setData('name', ws.name);
        setRenameOpen(true);
    };

    const submitRename = (e: React.FormEvent) => {
        e.preventDefault();
        if (!renameWorkspace) return;
        renameForm.put(route('workspaces.update', renameWorkspace.id), {
            onSuccess: () => {
                setRenameOpen(false);
                setRenameWorkspace(null);
                renameForm.reset();
            },
        });
    };

    const triggerDelete = (ws: any) => {
        setDeleteWorkspace(ws);
        setDeleteOpen(true);
    };

    const submitDelete = (e: React.FormEvent) => {
        e.preventDefault();
        if (!deleteWorkspace) return;
        deleteForm.delete(route('workspaces.destroy', deleteWorkspace.id), {
            onSuccess: () => {
                setDeleteOpen(false);
                setDeleteWorkspace(null);
            },
        });
    };

    const submitCreateWorkspace: FormEventHandler = (e) => {
        e.preventDefault();
        workspaceForm.post(route('workspaces.store'), {
            onSuccess: () => {
                setCreateWorkspaceOpen(false);
                workspaceForm.reset();
            },
        });
    };

    return (
        <AppSidebarShell activePage="settings">
            <Head title="Workspace settings" />
            <SettingsLayout>
                <div className="space-y-0 text-left font-sans text-[#262626]">
                    {/* Header */}
                    <div className="pb-6">
                        <h2 className="text-[20px] font-semibold text-[#111]">Workspace settings</h2>
                        <p className="text-muted-foreground mt-1 text-[13px]">Manage all your workspaces and switch between them.</p>
                    </div>

                    <Separator />

                    {/* Section: Workspaces list */}
                    <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-start md:gap-16">
                        <div>
                            <Label className="settings-section-title">Workspaces</Label>
                            <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">Manage your workspaces or switch between them.</p>
                            {ownedWorkspacesCount >= 5 && (
                                <p className="mt-2 text-[12px] font-semibold text-amber-600">Limit of 5 owned workspaces reached.</p>
                            )}
                        </div>
                        <div className="space-y-4">
                            <div className="flex items-center justify-between">
                                <span className="text-[13px] font-semibold text-[#44403c]">Your workspaces</span>
                                <Dialog open={createWorkspaceOpen} onOpenChange={setCreateWorkspaceOpen}>
                                    <DialogTrigger asChild>
                                        <Button
                                            variant="outline"
                                            disabled={ownedWorkspacesCount >= 5}
                                            className="h-8 border-gray-300 text-[12px] font-semibold text-[#44403c] disabled:opacity-50"
                                        >
                                            Create workspace
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent className="max-h-[calc(100dvh-24px)] max-w-[calc(100dvw-24px)] overflow-hidden rounded-xl border border-gray-200 bg-white p-0 shadow-xl sm:max-w-[500px]">
                                        <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center rounded-t-xl border-b border-gray-200 bg-gray-100 px-6">
                                            <DialogTitle className="text-base !font-normal !text-gray-800">Create workspace</DialogTitle>
                                        </div>
                                        <form onSubmit={submitCreateWorkspace} className="grid gap-4 p-6 text-left">
                                            <div className="grid gap-2">
                                                <Label htmlFor="create-workspace-name">Workspace name</Label>
                                                <Input
                                                    id="create-workspace-name"
                                                    value={workspaceForm.data.name}
                                                    onChange={(event) => workspaceForm.setData('name', event.target.value)}
                                                    placeholder="My awesome workspace"
                                                    disabled={workspaceForm.processing}
                                                    autoFocus
                                                    required
                                                />
                                                {workspaceForm.errors.name && (
                                                    <div className="text-destructive text-sm">{workspaceForm.errors.name}</div>
                                                )}
                                            </div>
                                            <div className="mt-2 flex justify-end">
                                                <Button
                                                    type="submit"
                                                    disabled={workspaceForm.processing}
                                                    className="bg-[#0F766E] text-white hover:bg-[#164ff0]"
                                                >
                                                    {workspaceForm.processing ? 'Creating…' : 'Create workspace'}
                                                </Button>
                                            </div>
                                        </form>
                                    </DialogContent>
                                </Dialog>
                            </div>

                            <div className="grid gap-3">
                                {auth.workspaces?.map((ws) => (
                                    <div
                                        key={ws.id}
                                        className={`flex items-center justify-between rounded-xl border p-4 transition-all ${
                                            currentWorkspace?.id === ws.id
                                                ? 'border-[#0F766E]/30 bg-[#0F766E]/[0.02] shadow-sm'
                                                : 'border-gray-200 bg-white hover:border-gray-300 hover:shadow-sm'
                                        }`}
                                    >
                                        <div className="flex items-center gap-3.5">
                                            <div
                                                className={`flex size-9 shrink-0 items-center justify-center rounded-lg border text-sm font-semibold select-none ${
                                                    currentWorkspace?.id === ws.id
                                                        ? 'border-[#0F766E]/20 bg-[#0F766E]/10 text-[#0F766E]'
                                                        : 'border-gray-200 bg-gray-50 text-gray-700'
                                                }`}
                                            >
                                                {ws.name.substring(0, 2).toUpperCase()}
                                            </div>
                                            <div>
                                                <div className="flex items-center gap-2">
                                                    <span className="text-[14px] leading-tight font-semibold text-gray-900">{ws.name}</span>
                                                    {currentWorkspace?.id === ws.id && (
                                                        <span className="rounded-full bg-[#0F766E]/10 px-2 py-0.5 text-[10px] font-semibold text-[#0F766E]">
                                                            Active
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="mt-0.5 text-[12px] text-gray-500 capitalize">{ws.role}</div>
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <TooltipProvider delayDuration={150}>
                                                <Tooltip>
                                                    <DropdownMenu>
                                                        <TooltipTrigger asChild>
                                                            <DropdownMenuTrigger asChild>
                                                                <button
                                                                    type="button"
                                                                    className="flex size-8 cursor-pointer items-center justify-center rounded-lg text-gray-500 transition-colors hover:bg-gray-100/80 hover:text-gray-900 focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:outline-none"
                                                                    aria-label="Workspace options"
                                                                >
                                                                    <MoreHorizontal className="size-4.5" />
                                                                </button>
                                                            </DropdownMenuTrigger>
                                                        </TooltipTrigger>
                                                        <DropdownMenuContent
                                                            align="end"
                                                            className="w-52 rounded-lg border border-gray-100 bg-white p-1 text-[#262626] shadow-[0_8px_24px_rgba(0,0,0,0.12)]"
                                                        >
                                                            {currentWorkspace?.id !== ws.id && (
                                                                <DropdownMenuItem
                                                                    onClick={() => router.post(`/workspaces/${ws.id}/switch`)}
                                                                    className="flex cursor-pointer items-center gap-2.5 py-2 text-[13px] font-medium"
                                                                >
                                                                    <RefreshCw className="size-4 text-gray-500" />
                                                                    <span>Switch workspace</span>
                                                                </DropdownMenuItem>
                                                            )}
                                                            {ws.role === 'owner' && (
                                                                <>
                                                                    <DropdownMenuItem
                                                                        onClick={() => triggerRename(ws)}
                                                                        className="flex cursor-pointer items-center gap-2.5 py-2 text-[13px]"
                                                                    >
                                                                        <Settings className="size-4 text-gray-500" />
                                                                        <span>Rename workspace</span>
                                                                    </DropdownMenuItem>
                                                                    <DropdownMenuItem
                                                                        onClick={() => triggerDelete(ws)}
                                                                        className="flex cursor-pointer items-center gap-2.5 py-2 text-[13px] text-red-600 focus:text-red-600"
                                                                    >
                                                                        <Trash2 className="size-4 text-red-500" />
                                                                        <span>Delete workspace</span>
                                                                    </DropdownMenuItem>
                                                                </>
                                                            )}
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                    <TooltipContent
                                                        side="top"
                                                        className="rounded border-0 bg-gray-900 px-2 py-1 text-[11px] text-white shadow-md"
                                                    >
                                                        Workspace options
                                                    </TooltipContent>
                                                </Tooltip>
                                            </TooltipProvider>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>

                    {/* Rename Workspace Dialog */}
                    <Dialog
                        open={renameOpen}
                        onOpenChange={(open) => {
                            setRenameOpen(open);
                            if (!open) {
                                setRenameWorkspace(null);
                                renameForm.reset();
                            }
                        }}
                    >
                        <DialogContent className="max-h-[calc(100dvh-24px)] max-w-[calc(100dvw-24px)] overflow-hidden rounded-xl border border-gray-200 bg-white p-0 shadow-xl sm:max-w-[500px]">
                            <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center rounded-t-xl border-b border-gray-200 bg-gray-100 px-6">
                                <DialogTitle className="text-base !font-normal !text-gray-800">Rename workspace</DialogTitle>
                            </div>
                            <form onSubmit={submitRename} className="grid gap-4 p-6 text-left">
                                <div className="grid gap-2">
                                    <Label htmlFor="rename-workspace-name">Workspace name</Label>
                                    <Input
                                        id="rename-workspace-name"
                                        value={renameForm.data.name}
                                        onChange={(event) => renameForm.setData('name', event.target.value)}
                                        disabled={renameForm.processing}
                                        autoFocus
                                        required
                                    />
                                    {renameForm.errors.name && <div className="text-destructive text-sm">{renameForm.errors.name}</div>}
                                </div>
                                <div className="mt-2 flex justify-end gap-3">
                                    <DialogClose asChild>
                                        <Button type="button" variant="outline" className="h-9 border-gray-300 px-4 text-[13px] font-medium">
                                            Cancel
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        disabled={renameForm.processing}
                                        className="h-9 bg-[#0F766E] px-4 text-[13px] font-medium text-white hover:bg-[#164ff0]"
                                    >
                                        {renameForm.processing ? 'Saving…' : 'Save changes'}
                                    </Button>
                                </div>
                            </form>
                        </DialogContent>
                    </Dialog>

                    {/* Delete Workspace Dialog */}
                    <Dialog
                        open={deleteOpen}
                        onOpenChange={(open) => {
                            setDeleteOpen(open);
                            if (!open) {
                                setDeleteWorkspace(null);
                            }
                        }}
                    >
                        <DialogContent className="max-h-[calc(100dvh-24px)] max-w-[calc(100dvw-24px)] overflow-hidden rounded-xl border border-gray-200 bg-white p-0 shadow-xl sm:max-w-[500px]">
                            <div className="sticky top-0 right-0 left-0 z-10 flex h-14 items-center rounded-t-xl border-b border-gray-200 bg-gray-100 px-6">
                                <DialogTitle className="text-base !font-normal !text-gray-800">Delete workspace</DialogTitle>
                            </div>
                            <form onSubmit={submitDelete} className="grid gap-4 p-6 text-left">
                                <p className="text-muted-foreground mb-2 text-[13px] leading-relaxed">
                                    Are you sure you want to delete <strong className="text-gray-900">{deleteWorkspace?.name}</strong>? All canvases,
                                    comments, and members inside this workspace will be permanently deleted. This action cannot be undone.
                                </p>
                                <div className="mt-2 flex justify-end gap-3">
                                    <DialogClose asChild>
                                        <Button type="button" variant="outline" className="h-9 border-gray-300 px-4 text-[13px] font-medium">
                                            Cancel
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={deleteForm.processing}
                                        className="h-9 px-4 text-[13px] font-medium"
                                    >
                                        {deleteForm.processing ? 'Deleting…' : 'Delete workspace'}
                                    </Button>
                                </div>
                            </form>
                        </DialogContent>
                    </Dialog>
                </div>
            </SettingsLayout>
        </AppSidebarShell>
    );
}
