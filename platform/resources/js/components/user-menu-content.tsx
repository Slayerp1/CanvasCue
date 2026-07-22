import { DropdownMenuItem, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { type User } from '@/types';
import { Link } from '@inertiajs/react';
import { CircleHelp, LogOut, Settings, UserRound } from 'lucide-react';

interface UserMenuContentProps {
    user: User;
}

export function UserMenuContent({ user: _user }: UserMenuContentProps) {
    const cleanup = useMobileNavigation();

    return (
        <>
            <DropdownMenuItem asChild className="h-10 rounded-md px-3 text-sm">
                <Link href={route('profile.edit')} as="button" prefetch onClick={cleanup}>
                    <UserRound className="mr-2.5 size-4 text-[#5f5b57]" />
                    Profile settings
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem asChild className="h-10 rounded-md px-3 text-sm">
                <Link href={route('password.edit')} as="button" prefetch onClick={cleanup}>
                    <Settings className="mr-2.5 size-4 text-[#5f5b57]" />
                    Account settings
                </Link>
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild className="h-10 rounded-md px-3 text-sm">
                <a href="https://github.com/chetan3460/CanvasCue" target="_blank" rel="noreferrer" onClick={cleanup}>
                    <CircleHelp className="mr-2.5 size-4 text-[#5f5b57]" />
                    Help
                </a>
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild className="h-10 rounded-md px-3 text-sm">
                <Link method="post" href={route('logout')} as="button" onClick={cleanup}>
                    <LogOut className="mr-2.5 size-4 text-[#5f5b57]" />
                    Log out
                </Link>
            </DropdownMenuItem>
        </>
    );
}
