import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);

export const REVIEW_SHORTCUTS: Array<{ keys: string[]; label: string }> = [
    { keys: [isMac ? '⌥' : 'Alt', 'C'], label: 'Switch between Browse and Comment' },
    { keys: ['J'], label: 'Next comment' },
    { keys: ['K'], label: 'Previous comment' },
    { keys: ['R'], label: 'Resolve or reopen the open comment' },
    { keys: ['Esc'], label: 'Close the open comment' },
    { keys: [isMac ? '⌘' : 'Ctrl', 'K'], label: 'Search the workspace' },
    { keys: ['?'], label: 'Show these shortcuts' },
];

/** Keyboard shortcut reference for the review screen (opened with "?"). */
export function KeyboardShortcutsDialog({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Keyboard shortcuts</DialogTitle>
                    <DialogDescription>Shortcuts work anywhere on the review screen, except while you are typing.</DialogDescription>
                </DialogHeader>
                <dl className="grid gap-2 text-[14px]">
                    {REVIEW_SHORTCUTS.map((shortcut) => (
                        <div key={shortcut.label} className="flex items-center justify-between gap-4">
                            <dt className="text-[#3f3b37]">{shortcut.label}</dt>
                            <dd className="flex gap-1">
                                {shortcut.keys.map((key) => (
                                    <kbd
                                        key={key}
                                        className="min-w-6 rounded border border-[#d6d3cf] bg-[#fafaf9] px-1.5 py-0.5 text-center font-sans text-[12px] text-[#242424] shadow-[0_1px_0_#d6d3cf]"
                                    >
                                        {key}
                                    </kbd>
                                ))}
                            </dd>
                        </div>
                    ))}
                </dl>
            </DialogContent>
        </Dialog>
    );
}
