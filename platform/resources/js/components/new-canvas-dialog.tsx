import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { renderPdfThumbnail } from '@/lib/pdf';
import { useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useEffect, useRef, useState } from 'react';

interface NewCanvasDialogProps {
    open: boolean;
    onClose: () => void;
    projects: Array<{ id: string; name: string; canCreateCanvas: boolean }>;
    /** Which tab the dialog opens on. */
    initialKind?: 'website' | 'file';
    /** Create inside this project (project page) instead of the workspace's loose canvases. */
    project?: { id: string; name: string } | null;
}

type NewCanvasForm = {
    title: string;
    source_url: string;
};

const ACCEPTED_FILES = 'image/png,image/jpeg,image/gif,image/webp,application/pdf,.eml,message/rfc822,.zip,application/zip,.html,.htm,text/html';
const MAX_FILE_BYTES = 25 * 1024 * 1024;

export function NewCanvasDialog({ open, onClose, projects, initialKind = 'website', project = null }: NewCanvasDialogProps) {
    const currentWorkspace = usePage().props.currentWorkspace as { id: string } | null;
    const [kind, setKind] = useState<'website' | 'file'>(initialKind);
    useEffect(() => {
        if (open) setKind(initialKind);
    }, [open, initialKind]);

    const {
        data,
        setData,
        reset,
        clearErrors,
        post,
        transform,
        processing,
        errors: serverErrors,
    } = useForm<NewCanvasForm>({
        title: '',
        source_url: '',
    });

    const [errors, setErrors] = useState<Record<string, string>>({});

    const uploadForm = useForm<{ title: string; file: File | null; more_images: File[]; thumbnail: File | null }>({
        title: '',
        file: null,
        more_images: [],
        thumbnail: null,
    });

    const handleClose = () => {
        reset();
        clearErrors();
        uploadForm.reset();
        uploadForm.clearErrors();
        setErrors({});
        setKind('website');
        onClose();
    };

    // Page 1 of a PDF becomes its dashboard thumbnail. Best effort: the upload works without it.
    const pendingThumbnail = useRef<{ file: File; promise: Promise<File | null> } | null>(null);
    const [preparing, setPreparing] = useState(false);

    const attachPdfThumbnail = (file: File) => {
        const promise = renderPdfThumbnail(file.arrayBuffer())
            .then((blob) => new File([blob], 'thumbnail.jpg', { type: 'image/jpeg' }))
            // Unreadable or encrypted PDFs simply get no thumbnail.
            .catch(() => null);
        pendingThumbnail.current = { file, promise };
    };

    const submitUpload: FormEventHandler = (e) => {
        e.preventDefault();
        const file = uploadForm.data.file;
        if (!file) {
            setErrors({ file: 'Choose an image or PDF to upload.' });
            return;
        }
        if ([file, ...uploadForm.data.more_images].some((item) => item.size > MAX_FILE_BYTES)) {
            setErrors({ file: 'Files can be up to 25 MB each.' });
            return;
        }
        if (!currentWorkspace?.id) {
            setErrors({ file: 'Workspace context is missing.' });
            return;
        }
        setErrors({});
        const workspaceId = currentWorkspace.id;
        const pending = pendingThumbnail.current?.file === file ? pendingThumbnail.current.promise : null;
        setPreparing(pending !== null);
        // Wait up to 5 seconds for the page-1 preview; the upload never depends on it.
        const timeout = new Promise<null>((resolve) => setTimeout(() => resolve(null), 5000));
        void Promise.race([pending ?? Promise.resolve(null), timeout]).then((thumbnail) => {
            setPreparing(false);
            uploadForm.transform((data) => ({ ...data, thumbnail }));
            uploadForm.post(project ? route('projects.canvases.upload', project.id) : route('workspaces.canvases.upload', workspaceId), {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: handleClose,
            });
        });
    };

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();

        // People type "example.com" (as the placeholder suggests); add https:// when no scheme is given.
        const raw = data.source_url.trim();
        if (!raw) {
            setErrors({ source_url: 'Enter a website address.' });
            return;
        }
        const withScheme = /^[a-z][a-z0-9+.-]*:\/\//i.test(raw) ? raw : `https://${raw}`;
        let parsed: URL;
        try {
            parsed = new URL(withScheme);
        } catch {
            setErrors({ source_url: 'Enter a valid website address, like example.com.' });
            return;
        }
        if (!['http:', 'https:'].includes(parsed.protocol) || !parsed.hostname.includes('.')) {
            setErrors({ source_url: 'Enter a valid website address, like example.com.' });
            return;
        }

        setErrors({});
        if (!currentWorkspace?.id) {
            setErrors({ source_url: 'Workspace context is missing.' });
            return;
        }

        transform((form) => ({ ...form, source_url: withScheme }));
        post(project ? route('projects.canvases.store', project.id) : route('workspaces.canvases.store', currentWorkspace.id), {
            preserveScroll: true,
            onSuccess: handleClose,
        });
    };

    if (!open) return null;

    return (
        <Dialog open={open} onOpenChange={(v) => !v && handleClose()}>
            <DialogContent className="overflow-hidden rounded-2xl border border-[#ece8e4] bg-[#fbfaf9] p-0 shadow-xl sm:max-w-[480px]">
                <div className="px-10 pt-10 text-center">
                    <DialogTitle className="mb-4 text-base font-medium text-black">
                        {kind === 'website' ? 'Create a website canvas' : 'Create a canvas from files'}
                        {project && <span className="block text-[13px] font-normal text-[#6b6661]">in {project.name}</span>}
                    </DialogTitle>
                    <div
                        role="radiogroup"
                        aria-label="Canvas type"
                        className="mx-auto mb-2 inline-flex rounded-lg border border-[#e2e0dd] bg-white p-0.5"
                    >
                        {(
                            [
                                ['website', 'Website'],
                                ['file', 'Files'],
                            ] as const
                        ).map(([value, label]) => (
                            <button
                                key={value}
                                type="button"
                                role="radio"
                                aria-checked={kind === value}
                                onClick={() => {
                                    setKind(value);
                                    setErrors({});
                                }}
                                className={`rounded-md px-3 py-1 text-[13px] font-medium transition-colors ${
                                    kind === value ? 'bg-[#0F766E] text-white' : 'text-[#6b6661] hover:text-[#242424]'
                                }`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                </div>
                {kind === 'file' ? (
                    <form onSubmit={submitUpload} className="px-10 pt-4 pb-10 text-left">
                        <Label htmlFor="nc-file" className="mb-1.5 block text-base font-medium text-gray-900">
                            Upload images, a PDF, an email or a site
                        </Label>
                        <label
                            htmlFor="nc-file"
                            className="flex cursor-pointer flex-col items-center justify-center rounded-lg border border-dashed border-[#9FCFC8] bg-white px-4 py-6 text-center text-[13px] text-[#6b6661] focus-within:ring-2 focus-within:ring-[#0F766E]/30 hover:border-[#0F766E]"
                        >
                            <span className="font-medium text-[#242424]">
                                {uploadForm.data.file
                                    ? uploadForm.data.more_images.length > 0
                                        ? `${uploadForm.data.more_images.length + 1} images`
                                        : uploadForm.data.file.name
                                    : 'Choose files'}
                            </span>
                            <span className="mt-1 text-[12px]">
                                Up to 10 images, one PDF, one saved email (.eml), or a site (.zip or .html) · up to 25 MB each
                            </span>
                            <input
                                id="nc-file"
                                type="file"
                                multiple
                                accept={ACCEPTED_FILES}
                                className="sr-only"
                                onChange={(e) => {
                                    const files = Array.from(e.target.files ?? []);
                                    const file = files[0] ?? null;
                                    const rest = files.slice(1);
                                    // Several files make a multi-image canvas; PDFs go one per canvas.
                                    const isSingleFileKind = (item: File) => item.type === 'application/pdf' || /\.(eml|zip|html?)$/i.test(item.name);
                                    if (rest.length > 0 && files.some(isSingleFileKind)) {
                                        uploadForm.setData((data) => ({ ...data, file: null, more_images: [], thumbnail: null }));
                                        setErrors({ file: 'Choose one PDF, email or site, or up to 10 images.' });
                                        return;
                                    }
                                    if (files.length > 10) {
                                        uploadForm.setData((data) => ({ ...data, file: null, more_images: [], thumbnail: null }));
                                        setErrors({ file: 'Choose up to 10 images at a time. You can add more from the canvas.' });
                                        return;
                                    }
                                    uploadForm.setData((data) => ({ ...data, file, more_images: rest, thumbnail: null }));
                                    pendingThumbnail.current = null;
                                    if (file?.type === 'application/pdf') attachPdfThumbnail(file);
                                    setErrors({});
                                }}
                            />
                        </label>
                        <Label htmlFor="nc-file-title" className="mt-4 mb-1.5 block text-[13px] font-medium text-gray-900">
                            Canvas name <span className="font-normal text-[#8a847e]">(optional)</span>
                        </Label>
                        <input
                            id="nc-file-title"
                            type="text"
                            maxLength={160}
                            value={uploadForm.data.title}
                            onChange={(e) => uploadForm.setData('title', e.target.value)}
                            placeholder="Uses the file name if left empty"
                            className="w-full rounded-lg border border-[#9FCFC8] bg-white px-3.5 py-2.5 text-[14px] text-[#111] placeholder:text-[#b8b2ac] focus:border-[#0F766E] focus:ring-2 focus:ring-[#0F766E]/20 focus:outline-none"
                        />
                        {(() => {
                            const moreImagesError = Object.entries(uploadForm.errors as Record<string, string>).find(([key]) =>
                                key.startsWith('more_images'),
                            )?.[1];
                            const message = errors.file || uploadForm.errors.file || moreImagesError || uploadForm.errors.title;
                            return message ? (
                                <p role="alert" className="mt-2 text-[12px] text-red-600">
                                    {message}
                                </p>
                            ) : null;
                        })()}
                        {uploadForm.progress && (
                            <progress
                                className="mt-3 h-1.5 w-full"
                                max={100}
                                value={uploadForm.progress.percentage ?? 0}
                                aria-label="Upload progress"
                            />
                        )}
                        <button
                            type="submit"
                            disabled={preparing || uploadForm.processing || !uploadForm.data.file}
                            className="mt-4 h-10 w-full rounded-lg bg-[#0F766E] text-[14px] font-medium text-white hover:bg-[#115E59] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {preparing ? 'Preparing preview…' : uploadForm.processing ? 'Uploading…' : 'Create canvas'}
                        </button>
                    </form>
                ) : (
                    <form onSubmit={handleSubmit} className="px-10 pt-4 pb-10 text-center">
                        <div className="space-y-1.5 text-left">
                            <Label htmlFor="nc-source-url" className="mb-1.5 block text-left text-base font-medium text-gray-900">
                                Enter a website URL
                            </Label>
                            <div className="relative">
                                <input
                                    id="nc-source-url"
                                    type="text"
                                    inputMode="url"
                                    autoCapitalize="none"
                                    autoCorrect="off"
                                    spellCheck={false}
                                    aria-invalid={Boolean(errors.source_url || serverErrors.source_url)}
                                    aria-describedby={errors.source_url || serverErrors.source_url ? 'nc-source-url-error' : undefined}
                                    placeholder="example-website.com"
                                    value={data.source_url}
                                    onChange={(e) => {
                                        setData('source_url', e.target.value);
                                        if (errors.source_url) setErrors((prev) => ({ ...prev, source_url: '' }));
                                    }}
                                    className={`w-full rounded-lg border ${errors.source_url ? 'border-red-500' : 'border-[#9FCFC8]'} bg-white py-3 pr-12 pl-3.5 text-[14px] text-[#111] transition placeholder:text-[#b8b2ac] focus:border-[#0F766E] focus:ring-2 focus:ring-[#0F766E]/20 focus:outline-none`}
                                    required
                                    autoFocus
                                />
                                <button
                                    type="submit"
                                    aria-label="Create canvas"
                                    disabled={processing || !data.source_url.trim()}
                                    className={`absolute top-1/2 right-2 -translate-y-1/2 p-1 transition-colors focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 ${data.source_url.trim() ? 'text-[#0F766E] hover:text-[#0F766E]/80 focus:text-[#0F766E]' : 'text-[#9FCFC8]'}`}
                                >
                                    <svg
                                        xmlns="http://www.w3.org/2000/svg"
                                        width="24"
                                        height="24"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="1.5"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        className="size-6"
                                    >
                                        <circle cx="12" cy="12" r="10" />
                                        <path d="M8 12h8" />
                                        <path d="m12 16 4-4-4-4" />
                                    </svg>
                                </button>
                            </div>
                            {(errors.source_url || serverErrors.source_url) && (
                                <p id="nc-source-url-error" role="alert" className="mt-2 text-[12px] text-red-600">
                                    {errors.source_url || serverErrors.source_url}
                                </p>
                            )}
                        </div>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
