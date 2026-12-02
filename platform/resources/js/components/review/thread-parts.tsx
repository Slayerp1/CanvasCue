import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { useRequireGuestName } from '@/components/review/guest-name-gate';
import { useViewOnly } from '@/components/review/view-only';
import { Button } from '@/components/ui/button';
import {
    type ReviewCommentAttachment,
    type ReviewCommentReaction,
    type ReviewMentionSuggestion,
    type ReviewThreadComment,
    type ReviewThreadPriority,
    type ReviewThreadStatus,
    type ReviewVisibility,
} from '@/types';
import { type FormDataConvertible } from '@inertiajs/core';
import { useForm } from '@inertiajs/react';
import { Eye, EyeOff, FileText, LoaderCircle, Lock, Paperclip, SmilePlus } from 'lucide-react';
import { useEffect, useId, useState } from 'react';

/*
 * Comment pieces shared by the review page and the review sidebar.
 */

export type ReplyForm = {
    [key: string]: FormDataConvertible;
    body: string;
    visibility: ReviewVisibility;
    attachments: File[];
};

export type CommentEditForm = {
    [key: string]: FormDataConvertible;
    body: string;
};

export type ThreadStatusForm = {
    [key: string]: FormDataConvertible;
    status: ReviewThreadStatus;
};

export type ThreadTriageForm = {
    [key: string]: FormDataConvertible;
    assigned_to_user_id: string;
    priority: ReviewThreadPriority;
    labels: string;
};

export function ReviewCommentItem({ comment, guestToken }: { comment: ReviewThreadComment; guestToken: string | null }) {
    const [editing, setEditing] = useState(false);
    const editForm = useForm<CommentEditForm>({ body: comment.isDeleted ? '' : comment.body });
    const deleteForm = useForm({});
    const [confirmingDelete, setConfirmingDelete] = useState(false);

    function submitEdit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();

        editForm.patch(
            guestToken
                ? route('guest.canvases.comments.update', { token: guestToken, comment: comment.id })
                : route('review.comments.update', comment.id),
            {
                preserveScroll: true,
                onSuccess: () => setEditing(false),
            },
        );
    }

    function deleteComment() {
        deleteForm.delete(
            guestToken
                ? route('guest.canvases.comments.destroy', { token: guestToken, comment: comment.id })
                : route('review.comments.delete', comment.id),
            {
                preserveScroll: true,
                onFinish: () => setConfirmingDelete(false),
            },
        );
    }

    return (
        <div className={`rounded-md p-3 ${comment.isDeleted ? 'bg-muted/20 border border-dashed' : 'bg-muted/40'}`}>
            <ConfirmationDialog
                open={confirmingDelete}
                onOpenChange={setConfirmingDelete}
                title="Delete this comment?"
                description="The comment text will be removed for everyone. The thread keeps a placeholder so the conversation still makes sense."
                confirmLabel="Delete comment"
                loading={deleteForm.processing}
                onConfirm={deleteComment}
            />
            <div className="text-muted-foreground flex items-center justify-between gap-2 text-xs">
                <span>
                    {comment.authorName} · {comment.kind === 'thread_initial_comment' ? 'Initial comment' : 'Reply'}
                    {comment.editedAt && !comment.isDeleted ? ' · edited' : ''}
                    {comment.isDeleted ? ' · deleted' : ''}
                    {comment.visibility === 'team' && comment.kind !== 'thread_initial_comment' && (
                        <span className="ml-1.5 align-middle">
                            <TeamOnlyBadge />
                        </span>
                    )}
                </span>
                {!comment.isDeleted && (comment.canUpdate || comment.canDelete) && (
                    <span className="flex gap-2">
                        {comment.canUpdate && (
                            <button type="button" className="font-medium text-[#0F766E]" onClick={() => setEditing((value) => !value)}>
                                {editing ? 'Cancel' : 'Edit'}
                            </button>
                        )}
                        {comment.canDelete && (
                            <button
                                type="button"
                                className="font-medium text-red-600"
                                disabled={deleteForm.processing}
                                onClick={() => setConfirmingDelete(true)}
                            >
                                Delete
                            </button>
                        )}
                    </span>
                )}
            </div>
            {editing ? (
                <form className="mt-2 grid gap-2" onSubmit={submitEdit}>
                    <textarea
                        value={editForm.data.body}
                        onChange={(event) => editForm.setData('body', event.target.value)}
                        className="border-input bg-background min-h-20 w-full rounded-md border px-3 py-2 text-sm"
                    />
                    {editForm.errors.body && <p className="text-xs text-red-600">{editForm.errors.body}</p>}
                    <div>
                        <Button type="submit" size="sm" disabled={editForm.processing}>
                            {editForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                            Save edit
                        </Button>
                    </div>
                </form>
            ) : (
                <p className={`mt-1 text-sm ${comment.isDeleted ? 'text-muted-foreground italic' : ''}`}>{comment.body}</p>
            )}
            {!comment.isDeleted && comment.suggestion && <TextSuggestion suggestion={comment.suggestion} />}
            {!comment.isDeleted && (comment.attachments?.length ?? 0) > 0 && (
                <AttachmentList attachments={comment.attachments ?? []} guestToken={guestToken} />
            )}
            {!comment.isDeleted && <CommentReactions comment={comment} guestToken={guestToken} />}
        </div>
    );
}

const REACTION_CHOICES = ['👍', '❤️', '🎉', '😄', '👀', '✅'] as const;

/**
 * Reaction pills (count, highlighted when you reacted) and a small picker. Updates optimistically, then
 * confirms with the server; realtime refreshes reconcile counts from other people.
 */
export function CommentReactions({ comment, guestToken }: { comment: ReviewThreadComment; guestToken: string | null }) {
    const [reactions, setReactions] = useState<ReviewCommentReaction[]>(comment.reactions ?? []);
    const [pickerOpen, setPickerOpen] = useState(false);
    const requireGuestName = useRequireGuestName();
    // View-only visitors see the counts but cannot react.
    const viewOnly = useViewOnly();
    useEffect(() => setReactions(comment.reactions ?? []), [comment.reactions]);

    function toggle(emoji: string) {
        if (viewOnly) return;
        setPickerOpen(false);
        requireGuestName(() => void sendToggle(emoji));
    }

    async function sendToggle(emoji: string) {
        const previous = reactions;
        setReactions((current) => applyToggle(current, emoji));
        const url = guestToken
            ? route('guest.canvases.comments.reactions.toggle', { token: guestToken, comment: comment.id })
            : route('review.comments.reactions.toggle', comment.id);
        try {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
                },
                body: JSON.stringify({ emoji }),
            });
            if (!response.ok) setReactions(previous);
        } catch {
            setReactions(previous);
        }
    }

    return (
        <div className="mt-2 flex flex-wrap items-center gap-1">
            {reactions.map((reaction) => (
                <button
                    key={reaction.emoji}
                    type="button"
                    aria-pressed={reaction.reacted}
                    aria-label={`${reaction.emoji} ${reaction.count}${reaction.reacted ? ', you reacted' : ''}`}
                    onClick={() => void toggle(reaction.emoji)}
                    disabled={viewOnly}
                    className={`inline-flex h-6 items-center gap-1 rounded-full border px-1.5 text-[12px] ${
                        reaction.reacted
                            ? 'border-[#0F766E] bg-[#ECFDF8] text-[#115E59]'
                            : 'border-[#e7e5e2] bg-white text-[#4b4642] hover:bg-[#f6f5f3]'
                    }`}
                >
                    <span aria-hidden="true">{reaction.emoji}</span>
                    <span aria-hidden="true">{reaction.count}</span>
                </button>
            ))}
            {!viewOnly && (
                <div className="relative">
                    <button
                        type="button"
                        aria-label="Add reaction"
                        aria-expanded={pickerOpen}
                        onClick={() => setPickerOpen((open) => !open)}
                        className="inline-flex h-6 items-center rounded-full border border-transparent px-1.5 text-[#6b6661] hover:border-[#e7e5e2] hover:bg-white"
                    >
                        <SmilePlus className="size-3.5" aria-hidden="true" />
                    </button>
                    {pickerOpen && (
                        <div
                            role="menu"
                            aria-label="Choose a reaction"
                            className="absolute bottom-7 left-0 z-20 flex gap-0.5 rounded-lg border border-[#e7e5e2] bg-white p-1 shadow-lg"
                            onKeyDown={(event) => event.key === 'Escape' && setPickerOpen(false)}
                        >
                            {REACTION_CHOICES.map((emoji) => (
                                <button
                                    key={emoji}
                                    type="button"
                                    role="menuitem"
                                    aria-label={`React with ${emoji}`}
                                    onClick={() => void toggle(emoji)}
                                    className="grid size-7 place-items-center rounded text-base hover:bg-[#f1f0ee]"
                                >
                                    {emoji}
                                </button>
                            ))}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}

function applyToggle(current: ReviewCommentReaction[], emoji: string): ReviewCommentReaction[] {
    const existing = current.find((reaction) => reaction.emoji === emoji);
    if (!existing) {
        const next = [...current, { emoji, count: 1, reacted: true }];
        return next.sort((a, b) => REACTION_CHOICES.indexOf(a.emoji as never) - REACTION_CHOICES.indexOf(b.emoji as never));
    }
    if (existing.reacted) {
        return existing.count <= 1
            ? current.filter((reaction) => reaction.emoji !== emoji)
            : current.map((reaction) => (reaction.emoji === emoji ? { ...reaction, count: reaction.count - 1, reacted: false } : reaction));
    }
    return current.map((reaction) => (reaction.emoji === emoji ? { ...reaction, count: reaction.count + 1, reacted: true } : reaction));
}

export function TeamOnlyBadge() {
    return (
        <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-[#f3f0ff] px-1.5 py-0.5 text-[11px] font-medium text-[#6d28d9]">
            <Lock className="size-3" aria-hidden="true" />
            Team only
        </span>
    );
}

export function TeamOnlyToggle({
    value,
    onChange,
    showLabel = false,
}: {
    value: ReviewVisibility;
    onChange: (next: ReviewVisibility) => void;
    showLabel?: boolean;
}) {
    const teamOnly = value === 'team';
    const label = teamOnly ? 'Visible to your team only' : 'Visible to everyone with access, including guests';

    return (
        <button
            type="button"
            role="switch"
            aria-checked={teamOnly}
            aria-label="Team only"
            title={label}
            onClick={() => onChange(teamOnly ? 'public' : 'team')}
            className={`inline-flex items-center gap-1 rounded-md px-1 py-0.5 text-xs transition-colors focus-visible:ring-2 focus-visible:ring-[#0F766E]/40 focus-visible:outline-none ${
                teamOnly ? 'bg-[#f3f0ff] text-[#6d28d9]' : 'text-[#9ca3af] hover:text-gray-600'
            }`}
        >
            {teamOnly ? <EyeOff className="size-4" aria-hidden="true" /> : <Eye className="size-4" aria-hidden="true" />}
            {(showLabel || teamOnly) && <span>{teamOnly ? 'Team only' : 'Everyone'}</span>}
        </button>
    );
}

export function threadStatusBadgeClass(status: ReviewThreadStatus) {
    const base = 'rounded-full border px-2 py-1 text-xs font-medium capitalize';

    if (status === 'resolved') {
        return `${base} border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-100`;
    }

    if (status === 'in_progress' || status === 'in_review') {
        return `${base} border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-800 dark:bg-sky-950/30 dark:text-sky-100`;
    }

    return `${base} text-muted-foreground`;
}

export function threadStatusLabel(status: ReviewThreadStatus) {
    if (status === 'open') {
        return 'Active';
    }

    return status.replace('_', ' ');
}

export function priorityLabel(priority: ReviewThreadPriority) {
    return priority.charAt(0).toUpperCase() + priority.slice(1);
}

export function isThreadOnPage(threadPath: string | null, currentPath: string | null) {
    if (!threadPath || !currentPath) return true;
    const strip = (path: string) => path.split('#')[0].replace(/\/+$/, '') || '/';
    return strip(threadPath) === strip(currentPath);
}

export function nextThreadStatuses(status: ReviewThreadStatus): ReviewThreadStatus[] {
    if (status === 'open') {
        return ['in_progress', 'resolved'];
    }

    if (status === 'in_progress') {
        return ['in_review', 'resolved'];
    }

    if (status === 'in_review') {
        return ['resolved'];
    }

    if (status === 'resolved') {
        return ['open'];
    }

    return [];
}

export function MentionSuggestions({ suggestions, onSelect }: { suggestions: ReviewMentionSuggestion[]; onSelect: (token: string) => void }) {
    if (suggestions.length === 0) {
        return null;
    }

    return (
        <div className="mt-2">
            <div className="text-muted-foreground text-[11px] font-medium">Mention teammates</div>
            <div className="mt-1 flex flex-wrap gap-1.5">
                {suggestions.slice(0, 8).map((suggestion) => (
                    <button
                        key={suggestion.id}
                        type="button"
                        className="rounded-full bg-[#ECFDF8] px-2.5 py-1 text-xs font-medium text-[#0F766E] hover:bg-[#dce7ff]"
                        onClick={() => onSelect(suggestion.token)}
                        title={`${suggestion.name} · ${suggestion.role}`}
                    >
                        @{suggestion.token}
                    </button>
                ))}
            </div>
        </div>
    );
}

export function appendMention(currentBody: string, token: string) {
    const trimmedEnd = currentBody.replace(/\s+$/, '');
    const mention = `@${token}`;

    if (new RegExp(`(^|\\s)${escapeRegExp(mention)}($|\\s)`).test(currentBody)) {
        return currentBody;
    }

    return `${trimmedEnd}${trimmedEnd === '' ? '' : ' '}${mention} `;
}

export function escapeRegExp(value: string) {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

export const ATTACHMENT_ACCEPT = 'image/png,image/jpeg,image/gif,image/webp,application/pdf,text/plain,text/csv';
export const ATTACHMENT_MAX_FILES = 5;
const ATTACHMENT_MAX_BYTES = 10 * 1024 * 1024;

export function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function attachmentUrl(attachmentId: string, guestToken: string | null) {
    return guestToken
        ? route('guest.canvases.attachments.show', { token: guestToken, attachment: attachmentId })
        : route('review.attachments.show', attachmentId);
}

/** Files on a posted comment: image thumbnails open full size; other files download. */
export function AttachmentList({ attachments, guestToken }: { attachments: ReviewCommentAttachment[]; guestToken: string | null }) {
    return (
        <ul className="mt-2 flex flex-wrap gap-1.5" aria-label="Attachments">
            {attachments.map((attachment) => {
                const url = attachmentUrl(attachment.id, guestToken);
                return (
                    <li key={attachment.id}>
                        {attachment.isImage ? (
                            <a
                                href={url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="block overflow-hidden rounded-md border border-[#e7e5e2]"
                            >
                                <img src={url} alt={attachment.name} loading="lazy" className="h-16 w-24 object-cover" />
                            </a>
                        ) : (
                            <a
                                href={url}
                                className="flex max-w-[220px] items-center gap-1.5 rounded-md border border-[#e7e5e2] bg-white px-2 py-1 text-[12px] text-[#3f3b37] hover:bg-[#f6f5f3]"
                            >
                                <FileText className="size-3.5 shrink-0" aria-hidden="true" />
                                <span className="truncate">{attachment.name}</span>
                                <span className="shrink-0 text-[#6b6661]">{formatBytes(attachment.size)}</span>
                            </a>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

/**
 * Paperclip button plus chips for files chosen before posting. Validates type/size/count client-side for fast
 * feedback; the server re-validates everything from file contents.
 */
export function AttachmentPicker({ files, onChange, compact = false }: { files: File[]; onChange: (files: File[]) => void; compact?: boolean }) {
    const inputId = useId();
    const [error, setError] = useState<string | null>(null);

    function add(list: FileList | null) {
        if (!list) return;
        const allowed = ATTACHMENT_ACCEPT.split(',');
        const next = [...files];
        for (const file of Array.from(list)) {
            if (!allowed.includes(file.type)) {
                setError(`${file.name}: only images, PDF, text and CSV files are allowed.`);
                continue;
            }
            if (file.size > ATTACHMENT_MAX_BYTES) {
                setError(`${file.name} is larger than 10 MB.`);
                continue;
            }
            if (next.length >= ATTACHMENT_MAX_FILES) {
                setError(`Up to ${ATTACHMENT_MAX_FILES} files per comment.`);
                break;
            }
            next.push(file);
        }
        onChange(next);
    }

    return (
        <div className={compact ? 'contents' : 'grid gap-1'}>
            <label
                htmlFor={inputId}
                title="Attach files"
                className="inline-flex cursor-pointer items-center rounded p-0.5 text-[#9ca3af] focus-within:ring-2 focus-within:ring-[#0F766E]/40 hover:text-gray-600"
            >
                <Paperclip className="size-4" aria-hidden="true" />
                <span className="sr-only">Attach files</span>
                <input
                    id={inputId}
                    type="file"
                    multiple
                    accept={ATTACHMENT_ACCEPT}
                    className="sr-only"
                    onChange={(event) => {
                        setError(null);
                        add(event.target.files);
                        event.target.value = '';
                    }}
                />
            </label>
            {(files.length > 0 || error) && (
                <div className="col-span-full grid gap-1">
                    {files.length > 0 && (
                        <ul className="flex flex-wrap gap-1" aria-label="Files to attach">
                            {files.map((file, index) => (
                                <li
                                    key={`${file.name}-${index}`}
                                    className="flex max-w-[200px] items-center gap-1 rounded border border-[#e7e5e2] bg-white px-1.5 py-0.5 text-[11px] text-[#3f3b37]"
                                >
                                    <span className="truncate">{file.name}</span>
                                    <button
                                        type="button"
                                        aria-label={`Remove ${file.name}`}
                                        onClick={() => onChange(files.filter((_, i) => i !== index))}
                                        className="text-[#6b6661] hover:text-[#242424]"
                                    >
                                        ×
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    {error && (
                        <p className="text-[11px] text-red-600" role="alert">
                            {error}
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}

/** First server validation message for attachments (keys like "attachments" or "attachments.0"). */
export function firstAttachmentError(errors: Record<string, string | undefined>): string | null {
    const key = Object.keys(errors).find((name) => name === 'attachments' || name.startsWith('attachments.'));
    return key ? (errors[key] ?? null) : null;
}

/** A "Suggest text changes" proposal: the page's text struck through, the new text highlighted. */
export function TextSuggestion({ suggestion }: { suggestion: { original: string; suggested: string } }) {
    const [copied, setCopied] = useState(false);
    return (
        <div className="mt-2 rounded-md border border-[#cdeae4] bg-white p-2.5 text-[13px]" aria-label="Suggested text change">
            <div className="mb-1 text-[11px] font-semibold tracking-wide text-[#0F766E] uppercase">Suggested text change</div>
            <p className="text-gray-500 line-through decoration-red-400">
                <span className="sr-only">Current text: </span>
                {suggestion.original}
            </p>
            <p className="mt-1 rounded bg-[#ECFDF8] px-1 text-gray-900">
                <span className="sr-only">Suggested text: </span>
                {suggestion.suggested}
            </p>
            <button
                type="button"
                className="mt-1.5 text-[12px] font-medium text-[#0F766E] hover:underline"
                onClick={() => navigator.clipboard?.writeText(suggestion.suggested).then(() => setCopied(true))}
            >
                {copied ? 'Copied' : 'Copy new text'}
            </button>
        </div>
    );
}
