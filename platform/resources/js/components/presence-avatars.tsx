import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';

export type PresenceMember = {
    id: string;
    name: string;
};

const MAX_VISIBLE = 3;
const PALETTE = ['#2563ff', '#087f5b', '#b45309', '#7c3aed', '#be185d', '#0e7490'];

export function initials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return '?';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();

    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

/** Stable color per member so the same person keeps the same avatar color across reloads. */
export function colorFor(id: string): string {
    let hash = 0;
    for (let index = 0; index < id.length; index++) {
        hash = (hash * 31 + id.charCodeAt(index)) | 0;
    }

    return PALETTE[Math.abs(hash) % PALETTE.length];
}

/** Members currently on the canvas, excluding the viewer, deduplicated and in a stable order. */
export function otherViewers(members: PresenceMember[], currentUserId: string | null): PresenceMember[] {
    const seen = new Set<string>();

    return members
        .filter((member) => {
            if (member.id === currentUserId || seen.has(member.id)) return false;
            seen.add(member.id);
            return true;
        })
        .sort((a, b) => a.name.localeCompare(b.name));
}

export function PresenceAvatars({ members }: { members: PresenceMember[] }) {
    if (members.length === 0) return null;

    const visible = members.slice(0, MAX_VISIBLE);
    const overflow = members.length - visible.length;
    const summary =
        members.length === 1 ? `${members[0].name} is also viewing` : `${members.length} others viewing: ${members.map((m) => m.name).join(', ')}`;

    return (
        <TooltipProvider delayDuration={150}>
            <div role="group" aria-label={summary} data-testid="presence-avatars" className="hidden items-center sm:flex">
                <div className="flex -space-x-2">
                    {visible.map((member) => (
                        <Tooltip key={member.id}>
                            <TooltipTrigger asChild>
                                <Avatar
                                    tabIndex={0}
                                    className="size-8 rounded-full ring-2 ring-white focus-visible:ring-[#2563ff] focus-visible:outline-none"
                                >
                                    <AvatarFallback
                                        className="rounded-full text-xs font-semibold text-white"
                                        style={{ backgroundColor: colorFor(member.id) }}
                                    >
                                        {initials(member.name)}
                                    </AvatarFallback>
                                </Avatar>
                            </TooltipTrigger>
                            <TooltipContent side="top">{member.name} is viewing</TooltipContent>
                        </Tooltip>
                    ))}
                    {overflow > 0 && (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <span
                                    tabIndex={0}
                                    className="grid size-8 place-items-center rounded-full bg-gray-100 text-xs font-semibold text-gray-600 ring-2 ring-white focus-visible:ring-[#2563ff] focus-visible:outline-none"
                                >
                                    +{overflow}
                                </span>
                            </TooltipTrigger>
                            <TooltipContent side="top">
                                {members
                                    .slice(MAX_VISIBLE)
                                    .map((member) => member.name)
                                    .join(', ')}
                            </TooltipContent>
                        </Tooltip>
                    )}
                </div>
            </div>
        </TooltipProvider>
    );
}
