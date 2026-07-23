import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Dialog, DialogContent, DialogClose, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState, FormEventHandler } from 'react';
import { MoreHorizontal, Settings, Trash2, RefreshCw } from 'lucide-react';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Workspace settings', href: '/settings/workspace' }];

interface WorkspaceProps {
    workspaceName: string;
    planCode?: string;
}

export default function WorkspaceSettings({
    workspaceName,
    planCode = 'free',
}: WorkspaceProps) {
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
            }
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
            }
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
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Workspace settings" />
            <SettingsLayout>
                <div className="space-y-0 text-left font-sans text-[#262626]">
                    
                    {/* Header */}
                    <div className="pb-6">
                        <h2 className="text-[20px] font-semibold text-[#111]">Workspace settings</h2>
                        <p className="text-muted-foreground mt-1 text-[13px]">
                            Manage all your workspaces and switch between them.
                        </p>
                    </div>
                    
                    <Separator />

                    {/* Section: Workspaces list */}
                    <div className="grid gap-6 py-8 md:grid-cols-[minmax(0,1fr)_minmax(360px,1.65fr)] md:items-start md:gap-16">
                        <div>
                            <Label className="settings-section-title">Workspaces</Label>
                            <p className="text-muted-foreground mt-1 text-[13px] leading-relaxed">
                                Manage your workspaces or switch between them.
                            </p>
                            {ownedWorkspacesCount >= 5 && (
                                <p className="text-amber-600 mt-2 text-[12px] font-semibold">
                                    Limit of 5 owned workspaces reached.
                                </p>
                            )}
                        </div>
                        <div className="space-y-4">
                            <div className="flex justify-between items-center">
                                <span className="text-[13px] font-semibold text-[#44403c]">Your workspaces</span>
                                <Dialog open={createWorkspaceOpen} onOpenChange={setCreateWorkspaceOpen}>
                                    <DialogTrigger asChild>
                                        <Button 
                                            variant="outline" 
                                            disabled={ownedWorkspacesCount >= 5}
                                            className="h-8 text-[12px] font-semibold text-[#44403c] border-gray-300 disabled:opacity-50"
                                        >
                                            Create workspace
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent className="max-w-[calc(100dvw-24px)] max-h-[calc(100dvh-24px)] overflow-hidden bg-white rounded-xl border border-gray-200 shadow-xl sm:max-w-[500px] p-0">
                                         <div className="bg-gray-100 sticky top-0 left-0 right-0 h-14 rounded-t-xl flex items-center z-10 border-b border-gray-200 px-6">
                                             <DialogTitle className="text-base !text-gray-800 !font-normal">Create workspace</DialogTitle>
                                         </div>
                                         <form onSubmit={submitCreateWorkspace} className="p-6 grid gap-4 text-left">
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

                            <div className="grid gap-3">
                                 {auth.workspaces?.map((ws) => (
                                     <div 
                                         key={ws.id} 
                                         className={`flex items-center justify-between p-4 rounded-xl border transition-all ${
                                             currentWorkspace?.id === ws.id 
                                                 ? 'border-[#2563ff]/30 bg-[#2563ff]/[0.02] shadow-sm' 
                                                 : 'border-gray-200 bg-white hover:border-gray-300 hover:shadow-sm'
                                         }`}
                                     >
                                         <div className="flex items-center gap-3.5">
                                             <div className={`size-9 rounded-lg flex items-center justify-center font-semibold text-sm shrink-0 border select-none ${
                                                 currentWorkspace?.id === ws.id
                                                     ? 'bg-[#2563ff]/10 border-[#2563ff]/20 text-[#2563ff]'
                                                     : 'bg-gray-50 border-gray-200 text-gray-700'
                                             }`}>
                                                 {ws.name.substring(0, 2).toUpperCase()}
                                             </div>
                                             <div>
                                                 <div className="flex items-center gap-2">
                                                     <span className="text-[14px] font-semibold text-gray-900 leading-tight">{ws.name}</span>
                                                     {currentWorkspace?.id === ws.id && (
                                                         <span className="text-[10px] text-[#2563ff] bg-[#2563ff]/10 px-2 py-0.5 rounded-full font-semibold">Active</span>
                                                     )}
                                                 </div>
                                                 <div className="text-[12px] text-gray-500 capitalize mt-0.5">{ws.role}</div>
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
                                                                     className="size-8 flex items-center justify-center rounded-lg hover:bg-gray-100/80 text-gray-500 hover:text-gray-900 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2563ff] cursor-pointer"
                                                                     aria-label="Workspace options"
                                                                 >
                                                                     <MoreHorizontal className="size-4.5" />
                                                                 </button>
                                                             </DropdownMenuTrigger>
                                                         </TooltipTrigger>
                                                         <DropdownMenuContent align="end" className="w-52 bg-white p-1 text-[#262626] shadow-[0_8px_24px_rgba(0,0,0,0.12)] rounded-lg border border-gray-100">
                                                             {currentWorkspace?.id !== ws.id && (
                                                                 <DropdownMenuItem 
                                                                     onClick={() => router.post(`/workspaces/${ws.id}/switch`)}
                                                                     className="cursor-pointer font-medium text-[13px] py-2 flex items-center gap-2.5"
                                                                 >
                                                                     <RefreshCw className="size-4 text-gray-500" />
                                                                     <span>Switch workspace</span>
                                                                 </DropdownMenuItem>
                                                             )}
                                                             {ws.role === 'owner' && (
                                                                 <>
                                                                     <DropdownMenuItem 
                                                                         onClick={() => triggerRename(ws)}
                                                                         className="cursor-pointer text-[13px] py-2 flex items-center gap-2.5"
                                                                     >
                                                                         <Settings className="size-4 text-gray-500" />
                                                                         <span>Rename workspace</span>
                                                                     </DropdownMenuItem>
                                                                     <DropdownMenuItem 
                                                                         onClick={() => triggerDelete(ws)}
                                                                         className="text-red-600 focus:text-red-600 cursor-pointer text-[13px] py-2 flex items-center gap-2.5"
                                                                     >
                                                                         <Trash2 className="size-4 text-red-500" />
                                                                         <span>Delete workspace</span>
                                                                     </DropdownMenuItem>
                                                                 </>
                                                             )}
                                                         </DropdownMenuContent>
                                                     </DropdownMenu>
                                                     <TooltipContent side="top" className="bg-gray-900 text-white text-[11px] px-2 py-1 rounded shadow-md border-0">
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
                    <Dialog open={renameOpen} onOpenChange={(open) => {
                        setRenameOpen(open);
                        if (!open) {
                            setRenameWorkspace(null);
                            renameForm.reset();
                        }
                    }}>
                        <DialogContent className="max-w-[calc(100dvw-24px)] max-h-[calc(100dvh-24px)] overflow-hidden bg-white rounded-xl border border-gray-200 shadow-xl sm:max-w-[500px] p-0">
                            <div className="bg-gray-100 sticky top-0 left-0 right-0 h-14 rounded-t-xl flex items-center z-10 border-b border-gray-200 px-6">
                                <DialogTitle className="text-base !text-gray-800 !font-normal">Rename workspace</DialogTitle>
                            </div>
                            <form onSubmit={submitRename} className="p-6 grid gap-4 text-left">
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
                                <div className="flex justify-end gap-3 mt-2">
                                    <DialogClose asChild>
                                        <Button type="button" variant="outline" className="h-9 px-4 text-[13px] border-gray-300 font-medium">
                                            Cancel
                                        </Button>
                                    </DialogClose>
                                    <Button type="submit" disabled={renameForm.processing} className="bg-[#2563ff] hover:bg-[#164ff0] text-white h-9 px-4 text-[13px] font-medium">
                                        {renameForm.processing ? 'Saving…' : 'Save changes'}
                                    </Button>
                                </div>
                            </form>
                        </DialogContent>
                    </Dialog>

                    {/* Delete Workspace Dialog */}
                    <Dialog open={deleteOpen} onOpenChange={(open) => {
                        setDeleteOpen(open);
                        if (!open) {
                            setDeleteWorkspace(null);
                        }
                    }}>
                        <DialogContent className="max-w-[calc(100dvw-24px)] max-h-[calc(100dvh-24px)] overflow-hidden bg-white rounded-xl border border-gray-200 shadow-xl sm:max-w-[500px] p-0">
                            <div className="bg-gray-100 sticky top-0 left-0 right-0 h-14 rounded-t-xl flex items-center z-10 border-b border-gray-200 px-6">
                                <DialogTitle className="text-base !text-gray-800 !font-normal">Delete workspace</DialogTitle>
                            </div>
                            <form onSubmit={submitDelete} className="p-6 grid gap-4 text-left">
                                <p className="text-muted-foreground text-[13px] leading-relaxed mb-2">
                                    Are you sure you want to delete <strong className="text-gray-900">{deleteWorkspace?.name}</strong>? All canvases, comments, and members inside this workspace will be permanently deleted. This action cannot be undone.
                                </p>
                                <div className="flex justify-end gap-3 mt-2">
                                    <DialogClose asChild>
                                        <Button type="button" variant="outline" className="h-9 px-4 text-[13px] border-gray-300 font-medium">
                                            Cancel
                                        </Button>
                                    </DialogClose>
                                    <Button type="submit" variant="destructive" disabled={deleteForm.processing} className="h-9 px-4 text-[13px] font-medium">
                                        {deleteForm.processing ? 'Deleting…' : 'Delete workspace'}
                                    </Button>
                                </div>
                            </form>
                        </DialogContent>
                    </Dialog>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
