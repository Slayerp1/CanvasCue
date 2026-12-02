import { DropdownMenuItem, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { type User } from '@/types';
import { Link } from '@inertiajs/react';
import { Bot, Briefcase, CircleHelp, LogOut, Puzzle, Settings, UserRound } from 'lucide-react';

interface UserMenuContentProps {
    user: User;
}

export function UserMenuContent({ user: _user }: UserMenuContentProps) {
    const cleanup = useMobileNavigation();

    return (
        <>
            <DropdownMenuItem
                asChild
                className="h-9 rounded-md px-2.5 text-[13px] text-[#262626] hover:bg-[#f3f3f3] hover:text-[#262626] focus:bg-[#f3f3f3] focus:text-[#262626] data-[highlighted]:bg-[#f3f3f3] data-[highlighted]:text-[#262626]"
            >
                <Link className="w-full" href={route('profile.edit')} as="button" prefetch onClick={cleanup}>
                    <UserRound className="mr-2.5 size-4 text-[#5f5b57]" />
                    Profile settings
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem
                asChild
                className="h-9 rounded-md px-2.5 text-[13px] text-[#262626] hover:bg-[#f3f3f3] hover:text-[#262626] focus:bg-[#f3f3f3] focus:text-[#262626] data-[highlighted]:bg-[#f3f3f3] data-[highlighted]:text-[#262626]"
            >
                <Link className="w-full" href={route('workspace.settings.edit')} as="button" prefetch onClick={cleanup}>
                    <Briefcase className="mr-2.5 size-4 text-[#5f5b57]" />
                    Workspace settings
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem
                asChild
                className="h-9 rounded-md px-2.5 text-[13px] text-[#262626] hover:bg-[#f3f3f3] hover:text-[#262626] focus:bg-[#f3f3f3] focus:text-[#262626] data-[highlighted]:bg-[#f3f3f3] data-[highlighted]:text-[#262626]"
            >
                <Link className="w-full" href={route('account.edit')} as="button" prefetch onClick={cleanup}>
                    <Settings className="mr-2.5 size-4 text-[#5f5b57]" />
                    Account settings
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem
                asChild
                className="h-9 rounded-md px-2.5 text-[13px] text-[#262626] hover:bg-[#f3f3f3] hover:text-[#262626] focus:bg-[#f3f3f3] focus:text-[#262626] data-[highlighted]:bg-[#f3f3f3] data-[highlighted]:text-[#262626]"
            >
                <Link className="w-full" href={route('integrations.edit')} as="button" prefetch onClick={cleanup}>
                    <Bot className="mr-2.5 size-4 text-[#5f5b57]" />
                    Integrations
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem
                asChild
                className="h-9 rounded-md px-2.5 text-[13px] text-[#262626] hover:bg-[#f3f3f3] hover:text-[#262626] focus:bg-[#f3f3f3] focus:text-[#262626] data-[highlighted]:bg-[#f3f3f3] data-[highlighted]:text-[#262626]"
            >
                <Link className="w-full" href={route('browser-extension.edit')} as="button" prefetch onClick={cleanup}>
                    <Puzzle className="mr-2.5 size-4 text-[#5f5b57]" />
                    Browser extension
                </Link>
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem
                asChild
                className="h-9 rounded-md px-2.5 text-[13px] text-[#262626] hover:bg-[#f3f3f3] hover:text-[#262626] focus:bg-[#f3f3f3] focus:text-[#262626] data-[highlighted]:bg-[#f3f3f3] data-[highlighted]:text-[#262626]"
            >
                <a className="w-full" href="https://github.com/chetan3460/CanvasCue" target="_blank" rel="noreferrer" onClick={cleanup}>
                    <CircleHelp className="mr-2.5 size-4 text-[#5f5b57]" />
                    Help
                </a>
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem
                asChild
                className="h-9 rounded-md px-2.5 text-[13px] text-[#262626] hover:bg-[#f3f3f3] hover:text-[#262626] focus:bg-[#f3f3f3] focus:text-[#262626] data-[highlighted]:bg-[#f3f3f3] data-[highlighted]:text-[#262626]"
            >
                <Link className="w-full" method="post" href={route('logout')} as="button" onClick={cleanup}>
                    <LogOut className="mr-2.5 size-4 text-[#5f5b57]" />
                    Log out
                </Link>
            </DropdownMenuItem>
        </>
    );
}
