export const avatarColors = ['bg-blue-600', 'bg-cyan-600', 'bg-indigo-600', 'bg-violet-600', 'bg-sky-600'] as const;

export function avatarInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    return (parts.length > 1 ? `${parts[0][0]}${parts.at(-1)?.[0]}` : name.trim().slice(0, 2)).toUpperCase() || 'CC';
}

export function avatarColor(name: string): string {
    const hash = [...name].reduce((total, character) => total + character.charCodeAt(0), 0);
    return avatarColors[hash % avatarColors.length];
}
