import { Copy, ExternalLink, MessageCircle, MoreHorizontal, Share2, UserRound } from 'lucide-react';
import { useState } from 'react';

type CanvasCardProps = {
    title?: string;
    url?: string;
    date?: string;
    comments?: number;
    thumbnailUrl?: string;
    onDuplicate?: () => void;
};

const statuses = [
    ['Resolved', 0, 'bg-emerald-500'],
    ['Active', 1, 'bg-blue-500'],
    ['In Progress', 0, 'bg-orange-500'],
    ['In Review', 0, 'bg-purple-500'],
] as const;

export function CanvasCard({
    title = 'Homepage - Bhailal',
    url = 'staging.screenroot.com/bhailal',
    date = 'Jul 8',
    comments = 1,
    thumbnailUrl = 'https://user-assets.usepastel.com/screenshot/xfRhEMqoANlGTiq7.jpg',
    onDuplicate,
}: CanvasCardProps) {
    const [menuOpen, setMenuOpen] = useState(false);
    const [statusOpen, setStatusOpen] = useState(false);

    return (
        <article className="mb-7 inline-block w-full max-w-[380px] align-top">
            <div className="group relative h-60 w-full overflow-hidden bg-[#eee]" data-testid="canvas-card-image">
                <div className="absolute top-1/2 left-1/2 h-[calc(100%-20px)] w-[calc(100%-20px)] -translate-x-1/2 -translate-y-1/2 bg-transparent">
                    <img src={thumbnailUrl} alt="Canvas thumbnail" className="absolute inset-0 h-full w-full cursor-pointer object-cover" />
                </div>
                <div className="absolute inset-0 z-10 bg-[rgba(68,64,60,0.8)] opacity-0 transition-opacity duration-200 ease-in-out group-focus-within:opacity-100 group-hover:opacity-100">
                    <a href="#open-canvas" className="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2">
                        <button
                            type="button"
                            className="flex items-center rounded-xl bg-white px-7 py-5 text-xl font-medium text-[#292625] shadow-lg"
                        >
                            <ExternalLink className="mr-2" size={25} />
                            Open canvas
                        </button>
                    </a>
                    <div className="absolute top-3 right-3 flex gap-1">
                        <button
                            type="button"
                            aria-label="Copy canvas link"
                            onClick={onDuplicate}
                            className="grid size-14 place-items-center rounded-2xl bg-[#282625] text-white shadow transition hover:bg-[#3d3a38] focus-visible:ring-2 focus-visible:ring-blue-500"
                        >
                            <Copy size={26} />
                        </button>
                        <button
                            type="button"
                            aria-label="Share canvas"
                            className="grid size-14 place-items-center rounded-2xl bg-[#282625] text-white shadow transition hover:bg-[#3d3a38] focus-visible:ring-2 focus-visible:ring-blue-500"
                        >
                            <Share2 size={26} />
                        </button>
                        <button
                            type="button"
                            aria-label="More options"
                            onClick={() => setMenuOpen(!menuOpen)}
                            className="grid size-14 place-items-center rounded-2xl bg-[#282625] text-white shadow transition hover:bg-[#3d3a38] focus-visible:ring-2 focus-visible:ring-blue-500"
                        >
                            <MoreHorizontal size={27} />
                        </button>
                    </div>
                    {menuOpen && (
                        <div className="absolute top-20 right-3 z-20 w-40 rounded-lg bg-white p-2 text-sm text-[#292625] shadow-xl">
                            <button type="button" className="w-full rounded px-3 py-2 text-left hover:bg-gray-100">
                                Rename
                            </button>
                            <button type="button" className="w-full rounded px-3 py-2 text-left hover:bg-gray-100">
                                Archive
                            </button>
                        </div>
                    )}
                    <span className="absolute right-0 bottom-4 left-0 text-center text-base text-white">{url}...</span>
                </div>
                <div className="absolute right-4 bottom-4 z-20 flex items-center gap-2">
                    <button
                        type="button"
                        aria-label="Show review statuses"
                        onClick={() => setStatusOpen(!statusOpen)}
                        onMouseEnter={() => setStatusOpen(true)}
                        className="grid size-7 place-items-center rounded-full border border-emerald-500 bg-emerald-50 text-teal-500 focus-visible:ring-2 focus-visible:ring-blue-500"
                    >
                        <UserRound size={17} />
                    </button>
                    {statusOpen && (
                        <div
                            onMouseLeave={() => setStatusOpen(false)}
                            className="absolute right-0 bottom-10 z-30 w-[250px] rounded-2xl border border-gray-200 bg-white px-5 py-3 text-[18px] text-[#292625] shadow-[0_12px_30px_rgba(0,0,0,0.16)]"
                        >
                            {statuses.map(([label, count, color]) => (
                                <div key={label} className="flex items-center gap-3 py-1.5">
                                    <span className={`size-3.5 rounded-full ${color}`} /> <span>{label}</span>
                                    <span className="ml-auto text-gray-500">{count}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
                <div className="absolute bottom-4 left-1/2 z-20 -translate-x-1/2 rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm text-[#292625] shadow">
                    <span className="mr-2 text-pink-500">↻</span>1 change request
                </div>
            </div>
            <div className="flex justify-between pt-2">
                <div className="flex flex-col">
                    <h3 className="max-w-[360px] truncate text-left text-lg font-medium text-gray-800">{title}</h3>
                    <p className="flex items-center text-left text-base text-gray-500">
                        <span>{date}</span>&nbsp;·&nbsp;Website&nbsp;·&nbsp;
                        <MessageCircle size={20} className="mr-1" aria-label="comments" />
                        {comments}
                    </p>
                </div>
            </div>
        </article>
    );
}
