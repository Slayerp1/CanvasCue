import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { AttachmentList, CommentReactions, TeamOnlyBadge, TextSuggestion, type CommentEditForm } from '@/components/review/thread-parts';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import { type ReviewAssignee, type ReviewThreadComment, type ReviewThreadStatus } from '@/types';
import { useForm } from '@inertiajs/react';
import { Check, ChevronDown, ChevronLeft, Ellipsis, LoaderCircle, Pencil, Search, Smile, Trash2, X } from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';

/*
 * Building blocks of the single-comment view in the review sidebar: avatars, the Status / Assignee
 * dropdowns, the label picker, comment entries and the composer's emoji button.
 */

/** Label swatches; must match UpdateCommentThreadTriage::LABEL_COLORS on the server. */
export const LABEL_SWATCHES = [
    '#fecaca',
    '#fed7aa',
    '#fef08a',
    '#d9f99d',
    '#a7f3d0',
    '#a5f3fc',
    '#bae6fd',
    '#c7d2fe',
    '#ddd6fe',
    '#f5d0fe',
    '#fbcfe8',
    '#e7e5e4',
] as const;

const DEFAULT_LABEL_COLOR = '#e7e5e4';

// Dark enough for white initials (WCAG AA, at least 4.5:1).
const AVATAR_COLORS = ['#c2410c', '#0369a1', '#7c3aed', '#db2777', '#0f766e', '#a16207', '#4f46e5', '#dc2626'];

export function initialsOf(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return '?';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

function avatarColor(name: string): string {
    let hash = 0;
    for (const char of name) hash = (hash * 31 + char.charCodeAt(0)) | 0;
    return AVATAR_COLORS[Math.abs(hash) % AVATAR_COLORS.length];
}

export function InitialsAvatar({ name, size = 32, className }: { name: string; size?: number; className?: string }) {
    return (
        <span
            aria-hidden="true"
            className={cn('grid shrink-0 place-items-center rounded-full font-semibold text-white', className)}
            style={{ width: size, height: size, backgroundColor: avatarColor(name), fontSize: Math.max(8, Math.round(size * 0.4)) }}
        >
            {initialsOf(name)}
        </span>
    );
}

/** "4:06 PM" today, "Oct 28" this year, "Oct 28, 2025" otherwise. */
export function commentTime(iso: string | null): string {
    if (!iso) return '';
    const date = new Date(iso);
    const now = new Date();
    if (date.toDateString() === now.toDateString()) return date.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
    return date.toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        ...(date.getFullYear() === now.getFullYear() ? {} : { year: 'numeric' }),
    });
}

/** Section heading inside the comment card: icon + bold title, optional action on the right. */
export function SectionHeading({ icon: Icon, children, action }: { icon: React.ElementType; children: ReactNode; action?: ReactNode }) {
    return (
        <div className="flex min-h-5 items-center gap-1.5">
            <Icon className="size-4 shrink-0 text-[#78716c]" aria-hidden="true" />
            <p className="text-[14px] font-semibold text-[#44403c]">{children}</p>
            {action && <div className="ml-auto">{action}</div>}
        </div>
    );
}

const selectTriggerClass =
    'flex h-[38px] w-full min-w-0 items-center justify-between gap-1 rounded-lg border border-[#d6d3d1] bg-white py-2 pr-1 pl-2 text-[14px] text-[#44403c] hover:bg-[#fafaf9] focus-visible:ring-2 focus-visible:ring-[#0F766E]/30 focus-visible:outline-none disabled:opacity-60 data-[state=open]:border-[#a8a29e]';

export function StatusSelect({
    value,
    meta,
    allowed,
    disabled,
    onChange,
}: {
    value: ReviewThreadStatus;
    meta: Record<ReviewThreadStatus, { label: string; color: string }>;
    allowed: ReviewThreadStatus[];
    disabled?: boolean;
    onChange: (status: ReviewThreadStatus) => void;
}) {
    const order: ReviewThreadStatus[] = ['open', 'in_progress', 'in_review', 'resolved'];
    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild disabled={disabled}>
                <button type="button" className={selectTriggerClass} aria-label={`Status: ${meta[value].label}`}>
                    <span className="flex min-w-0 items-center gap-1.5">
                        <span className="size-2 shrink-0 rounded-full" style={{ backgroundColor: meta[value].color }} />
                        <span className="truncate">{meta[value].label}</span>
                    </span>
                    <ChevronDown className="size-4 shrink-0 text-[#78716c]" aria-hidden="true" />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="min-w-[var(--radix-dropdown-menu-trigger-width)] rounded-lg border-[#e7e5e4] p-1">
                {order.map((status) => {
                    const canMove = status === value || allowed.includes(status);
                    return (
                        <DropdownMenuItem
                            key={status}
                            disabled={!canMove}
                            onSelect={() => onChange(status)}
                            title={canMove ? undefined : `Move this comment through the earlier statuses before ${meta[status].label}`}
                            className="gap-2 rounded-md text-[14px] text-[#44403c]"
                        >
                            <span className="size-2 shrink-0 rounded-full" style={{ backgroundColor: meta[status].color }} />
                            {meta[status].label}
                            {status === value && <Check className="ml-auto text-[#0F766E]" aria-hidden="true" />}
                        </DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function AssigneeSelect({
    value,
    assignees,
    disabled,
    onChange,
}: {
    value: { id: string; name: string } | null;
    assignees: ReviewAssignee[];
    disabled?: boolean;
    onChange: (assigneeId: string) => void;
}) {
    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild disabled={disabled}>
                <button type="button" className={selectTriggerClass} aria-label={`Assignee: ${value?.name ?? 'Unassigned'}`}>
                    <span className="flex min-w-0 items-center gap-1.5">
                        {value ? <InitialsAvatar name={value.name} size={16} /> : <span className="size-4 shrink-0 rounded-full bg-[#d6d3d1]" />}
                        <span className="truncate">{value?.name ?? 'Unassigned'}</span>
                    </span>
                    <ChevronDown className="size-4 shrink-0 text-[#78716c]" aria-hidden="true" />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="start"
                className="max-h-72 min-w-[var(--radix-dropdown-menu-trigger-width)] overflow-y-auto rounded-lg border-[#e7e5e4] p-1"
            >
                <DropdownMenuItem onSelect={() => onChange('')} className="gap-2 rounded-md text-[14px] text-[#44403c]">
                    <span className="size-4 shrink-0 rounded-full bg-[#d6d3d1]" />
                    Unassigned
                    {!value && <Check className="ml-auto text-[#0F766E]" aria-hidden="true" />}
                </DropdownMenuItem>
                {assignees.map((assignee) => (
                    <DropdownMenuItem
                        key={assignee.id}
                        onSelect={() => onChange(String(assignee.id))}
                        className="gap-2 rounded-md text-[14px] text-[#44403c]"
                    >
                        <InitialsAvatar name={assignee.name} size={16} />
                        <span className="truncate">{assignee.name}</span>
                        {value && String(value.id) === String(assignee.id) && <Check className="ml-auto text-[#0F766E]" aria-hidden="true" />}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function LabelChip({ name, color, onRemove }: { name: string; color: string | null; onRemove?: () => void }) {
    return (
        <span
            className="inline-flex max-w-full items-center gap-1 rounded-md px-1.5 py-0.5 text-[12px] font-medium text-[#292524]"
            style={{ backgroundColor: color ?? DEFAULT_LABEL_COLOR }}
        >
            <span className="truncate">{name}</span>
            {onRemove && (
                <button
                    type="button"
                    aria-label={`Remove label ${name}`}
                    onClick={onRemove}
                    className="rounded-sm text-[#57534e] hover:text-[#1c1917]"
                >
                    <X className="size-3" aria-hidden="true" />
                </button>
            )}
        </span>
    );
}

/**
 * "+" next to Labels: search the workspace's labels, toggle them on this comment, or create a new
 * label with a name and colour.
 */
export function LabelPicker({
    selected,
    available,
    disabled,
    onChange,
}: {
    selected: string[];
    available: Array<{ id: string; name: string; color: string | null }>;
    disabled?: boolean;
    onChange: (labels: string[], colors?: Record<string, string>) => void;
}) {
    const [open, setOpen] = useState(false);
    const [view, setView] = useState<'list' | 'create'>('list');
    const [query, setQuery] = useState('');
    const [name, setName] = useState('');
    const [color, setColor] = useState<string>(LABEL_SWATCHES[0]);
    const matches = useMemo(() => {
        const needle = query.trim().toLowerCase();
        return available.filter((label) => label.name.toLowerCase().includes(needle));
    }, [available, query]);
    const trimmedName = name.trim();
    const nameTaken = available.some((label) => label.name.toLowerCase() === trimmedName.toLowerCase());
    const atLimit = selected.length >= 10;

    function toggle(label: string) {
        onChange(selected.includes(label) ? selected.filter((item) => item !== label) : [...selected, label]);
    }

    function create() {
        if (!trimmedName || nameTaken || atLimit) return;
        onChange([...selected, trimmedName], { [trimmedName]: color });
        setOpen(false);
    }

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (next) {
                    setView('list');
                    setQuery('');
                }
            }}
        >
            <PopoverTrigger asChild disabled={disabled}>
                <Button type="button" variant="ghost" size="icon" className="size-8 rounded-lg text-[#44403c]" aria-label="Add label">
                    <span aria-hidden="true" className="text-[20px] leading-none font-light">
                        +
                    </span>
                </Button>
            </PopoverTrigger>
            <PopoverContent align="end" side="right" className="w-[300px] p-2.5">
                {view === 'list' ? (
                    <div className="grid gap-2">
                        <label className="flex h-10 items-center gap-2 rounded-lg border border-[#d6d3d1] px-2.5 focus-within:border-[#0F766E] focus-within:ring-2 focus-within:ring-[#0F766E]/20">
                            <Search className="size-4 shrink-0 text-[#78716c]" aria-hidden="true" />
                            <input
                                autoFocus
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                placeholder="Search labels..."
                                aria-label="Search labels"
                                className="min-w-0 flex-1 bg-transparent text-[14px] outline-none placeholder:text-[#a8a29e]"
                            />
                        </label>
                        <ul className="grid max-h-56 gap-0.5 overflow-y-auto" aria-label="Labels">
                            {matches.map((label) => {
                                const isOn = selected.includes(label.name);
                                return (
                                    <li key={label.id}>
                                        <button
                                            type="button"
                                            role="menuitemcheckbox"
                                            aria-checked={isOn}
                                            disabled={!isOn && atLimit}
                                            onClick={() => toggle(label.name)}
                                            className="flex w-full items-center gap-2.5 rounded-md px-1.5 py-1.5 text-left text-[14px] text-[#292524] hover:bg-[#f5f5f4] disabled:opacity-50"
                                        >
                                            <span
                                                className="size-4 shrink-0 rounded-full"
                                                style={{ backgroundColor: label.color ?? DEFAULT_LABEL_COLOR }}
                                            />
                                            <span className="min-w-0 flex-1 truncate">{label.name}</span>
                                            {isOn && <Check className="size-4 shrink-0 text-[#0F766E]" aria-hidden="true" />}
                                        </button>
                                    </li>
                                );
                            })}
                            {matches.length === 0 && (
                                <li className="px-1.5 py-1.5 text-[13px] text-[#78716c]">
                                    {available.length === 0 ? 'No labels yet.' : 'No labels match.'}
                                </li>
                            )}
                        </ul>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-10 rounded-lg border-[#d6d3d1] text-[14px] font-normal"
                            onClick={() => {
                                setName(query.trim().slice(0, 40));
                                setColor(LABEL_SWATCHES[0]);
                                setView('create');
                            }}
                        >
                            Create a new label
                        </Button>
                    </div>
                ) : (
                    <form
                        className="grid gap-2.5"
                        onSubmit={(event) => {
                            event.preventDefault();
                            create();
                        }}
                    >
                        <button
                            type="button"
                            onClick={() => setView('list')}
                            className="flex w-fit items-center gap-0.5 text-[13px] text-[#44403c] hover:text-[#1c1917]"
                        >
                            <ChevronLeft className="size-4" aria-hidden="true" /> Back
                        </button>
                        <input
                            autoFocus
                            value={name}
                            maxLength={40}
                            onChange={(event) => setName(event.target.value)}
                            placeholder="Label name"
                            aria-label="Label name"
                            className="h-9 rounded-lg border border-[#d6d3d1] px-2.5 text-[14px] outline-none placeholder:text-[#a8a29e] focus:border-[#0F766E] focus:ring-2 focus:ring-[#0F766E]/20"
                        />
                        <div role="radiogroup" aria-label="Label colour" className="grid grid-cols-6 gap-1.5">
                            {LABEL_SWATCHES.map((swatch) => (
                                <button
                                    key={swatch}
                                    type="button"
                                    role="radio"
                                    aria-checked={color === swatch}
                                    aria-label={`Colour ${swatch}`}
                                    onClick={() => setColor(swatch)}
                                    className={cn(
                                        'size-8 rounded-full border-2 transition-shadow focus-visible:ring-2 focus-visible:ring-[#0F766E]/40 focus-visible:outline-none',
                                        color === swatch ? 'border-[#57534e]' : 'border-transparent',
                                    )}
                                    style={{ backgroundColor: swatch }}
                                />
                            ))}
                        </div>
                        {nameTaken && <p className="text-[12px] text-red-600">A label with this name already exists.</p>}
                        {atLimit && <p className="text-[12px] text-red-600">A comment can have up to 10 labels.</p>}
                        <Button type="submit" className="h-9 rounded-lg" disabled={!trimmedName || nameTaken || atLimit}>
                            Create label
                        </Button>
                    </form>
                )}
            </PopoverContent>
        </Popover>
    );
}

const EMOJI_CHOICES = ['👍', '👎', '❤️', '🎉', '😄', '😅', '🤔', '👀', '🙏', '🔥', '✅', '❌', '⚠️', '💡', '🚀', '👏'];

/** Smiley button in the composer: inserts an emoji into the reply. */
export function EmojiInsertButton({ onPick }: { onPick: (emoji: string) => void }) {
    const [open, setOpen] = useState(false);
    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button type="button" variant="ghost" size="icon" className="size-[26px] rounded-lg text-[#44403c]" aria-label="Add emoji">
                    <Smile className="size-3.5" aria-hidden="true" />
                </Button>
            </PopoverTrigger>
            <PopoverContent align="end" side="top" className="grid w-auto grid-cols-8 gap-0.5 p-1.5">
                {EMOJI_CHOICES.map((emoji) => (
                    <button
                        key={emoji}
                        type="button"
                        aria-label={`Insert ${emoji}`}
                        onClick={() => {
                            onPick(emoji);
                            setOpen(false);
                        }}
                        className="grid size-8 place-items-center rounded-md text-[18px] hover:bg-[#f5f5f4]"
                    >
                        {emoji}
                    </button>
                ))}
            </PopoverContent>
        </Popover>
    );
}

/** Edit / delete state for one comment (the initial comment or a reply). */
export function useCommentActions(comment: ReviewThreadComment, guestToken: string | null) {
    const [editing, setEditing] = useState(false);
    const [confirmingDelete, setConfirmingDelete] = useState(false);
    const editForm = useForm<CommentEditForm>({ body: comment.isDeleted ? '' : comment.body });
    const deleteForm = useForm({});

    function save() {
        editForm.patch(
            guestToken
                ? route('guest.canvases.comments.update', { token: guestToken, comment: comment.id })
                : route('review.comments.update', comment.id),
            { preserveScroll: true, onSuccess: () => setEditing(false) },
        );
    }

    function remove() {
        deleteForm.delete(
            guestToken
                ? route('guest.canvases.comments.destroy', { token: guestToken, comment: comment.id })
                : route('review.comments.delete', comment.id),
            { preserveScroll: true, onFinish: () => setConfirmingDelete(false) },
        );
    }

    const deleteDialog = (
        <ConfirmationDialog
            open={confirmingDelete}
            onOpenChange={setConfirmingDelete}
            title="Delete this reply?"
            description="The text is removed for everyone. The conversation keeps a placeholder so it still makes sense."
            confirmLabel="Delete reply"
            loading={deleteForm.processing}
            onConfirm={remove}
        />
    );

    return { editing, setEditing, editForm, save, setConfirmingDelete, deleteDialog };
}

/** Body of a comment: text (or the edit box), suggested text change, attachments and reactions. */
export function CommentContent({
    comment,
    guestToken,
    actions,
}: {
    comment: ReviewThreadComment;
    guestToken: string | null;
    actions: ReturnType<typeof useCommentActions>;
}) {
    const { editing, setEditing, editForm, save } = actions;

    if (editing) {
        return (
            <form
                className="grid gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    save();
                }}
            >
                <textarea
                    autoFocus
                    value={editForm.data.body}
                    onChange={(event) => editForm.setData('body', event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Escape') {
                            event.stopPropagation();
                            setEditing(false);
                        }
                        if ((event.metaKey || event.ctrlKey) && event.key === 'Enter') event.currentTarget.form?.requestSubmit();
                    }}
                    aria-label="Edit comment"
                    className="min-h-20 w-full resize-y rounded-lg border border-[#d6d3d1] px-2.5 py-2 text-[14px] outline-none focus:border-[#0F766E] focus:ring-2 focus:ring-[#0F766E]/20"
                />
                {editForm.errors.body && <p className="text-[12px] text-red-600">{editForm.errors.body}</p>}
                <div className="flex justify-end gap-1.5">
                    <Button type="button" variant="ghost" size="sm" className="h-8" onClick={() => setEditing(false)}>
                        Cancel
                    </Button>
                    <Button type="submit" size="sm" className="h-8" disabled={editForm.processing || editForm.data.body.trim() === ''}>
                        {editForm.processing && <LoaderCircle className="size-3.5 animate-spin" />}
                        Save
                    </Button>
                </div>
            </form>
        );
    }

    return (
        <div className="min-w-0">
            <p className={cn('text-[14px] leading-5 break-words whitespace-pre-wrap text-[#1c1917]', comment.isDeleted && 'text-[#78716c] italic')}>
                {comment.isDeleted ? 'This comment was deleted.' : comment.body}
            </p>
            {!comment.isDeleted && comment.suggestion && <TextSuggestion suggestion={comment.suggestion} />}
            {!comment.isDeleted && (comment.attachments?.length ?? 0) > 0 && (
                <AttachmentList attachments={comment.attachments ?? []} guestToken={guestToken} />
            )}
            {!comment.isDeleted && <CommentReactions comment={comment} guestToken={guestToken} />}
        </div>
    );
}

/** A reply inside the comment card: avatar, name, time, its own ⋯ menu, then the content. */
export function ReplyEntry({ comment, guestToken }: { comment: ReviewThreadComment; guestToken: string | null }) {
    const actions = useCommentActions(comment, guestToken);
    const canAct = !comment.isDeleted && (comment.canUpdate || comment.canDelete);

    return (
        <article className="grid gap-1.5 border-t border-[#e7e5e4] px-2.5 pt-2.5 pb-2" aria-label={`Reply from ${comment.authorName}`}>
            {actions.deleteDialog}
            <div className="flex min-w-0 items-center gap-2">
                <InitialsAvatar name={comment.authorName} size={24} />
                <span className="truncate text-[14px] font-semibold text-[#44403c]">{comment.authorName}</span>
                <span className="shrink-0 text-[13px] text-[#78716c]">{commentTime(comment.createdAt)}</span>
                {comment.editedAt && !comment.isDeleted && <span className="shrink-0 text-[12px] text-[#a8a29e]">(edited)</span>}
                {comment.visibility === 'team' && <TeamOnlyBadge />}
                {canAct && (
                    <DropdownMenu modal={false}>
                        <DropdownMenuTrigger asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="ml-auto size-7 rounded-lg text-[#44403c]"
                                aria-label="Reply actions"
                            >
                                <Ellipsis className="size-4" aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="rounded-lg border-[#e7e5e4]">
                            {comment.canUpdate && (
                                <DropdownMenuItem onSelect={() => actions.setEditing(true)} className="text-[14px]">
                                    <Pencil aria-hidden="true" /> Edit
                                </DropdownMenuItem>
                            )}
                            {comment.canDelete && (
                                <DropdownMenuItem
                                    onSelect={() => actions.setConfirmingDelete(true)}
                                    className="text-[14px] text-red-600 focus:text-red-700"
                                >
                                    <Trash2 aria-hidden="true" /> Delete
                                </DropdownMenuItem>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>
            <CommentContent comment={comment} guestToken={guestToken} actions={actions} />
        </article>
    );
}
