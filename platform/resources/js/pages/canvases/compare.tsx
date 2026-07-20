import { Button } from '@/components/ui/button';
import { type CanvasReview, type ViewportPreset } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, MessageSquare, MousePointer2, Smartphone } from 'lucide-react';
import { useState } from 'react';

interface CanvasCompareProps {
    canvas: CanvasReview;
    baseVersion: {
        id: string;
        versionNumber: number;
        review: CanvasReview['review'];
    };
    compareVersion: {
        id: string;
        versionNumber: number;
        review: CanvasReview['review'];
    };
}

function PreviewIframe({ state, title }: { state: CanvasReview['review']; title: string }) {
    const canRenderTargetFrame =
        state.target.iframe.state === 'available' ||
        state.target.proxy.state === 'available' ||
        (state.target.iframe.state === 'candidate' && state.target.iframe.canAttempt) ||
        (state.target.proxy.state === 'candidate' && state.target.proxy.canAttempt);

    const frameSrc =
        state.target.iframe.state === 'available' || (state.target.iframe.state === 'candidate' && state.target.iframe.canAttempt)
            ? state.target.iframe.src
            : state.target.proxy.src;

    const frameSandbox =
        state.target.iframe.state === 'available' || (state.target.iframe.state === 'candidate' && state.target.iframe.canAttempt)
            ? state.target.iframe.sandbox
            : state.target.proxy.sandbox;

    if (!canRenderTargetFrame) {
        return (
            <div className="flex h-full items-center justify-center p-8 text-center bg-white border-2 border-dashed border-gray-200 m-4 rounded-xl">
                <div className="max-w-lg">
                    <div className="mx-auto grid size-12 place-items-center rounded-full border">
                        <MousePointer2 className="size-5" />
                    </div>
                    <h2 className="mt-4 text-xl font-semibold">External website preview is not enabled yet</h2>
                    <p className="text-muted-foreground mt-2 text-sm">
                        This version cannot be previewed in an iframe yet.
                    </p>
                </div>
            </div>
        );
    }

    return (
        <iframe
            title={title}
            src={frameSrc ?? undefined}
            sandbox={frameSandbox.join(' ')}
            referrerPolicy="no-referrer"
            className="h-full w-full border-0 bg-white"
        />
    );
}

export default function CanvasCompare({ canvas, baseVersion, compareVersion }: CanvasCompareProps) {
    const [viewport, setViewport] = useState<ViewportPreset['id']>('desktop');

    const handleVersionChange = (side: 'base' | 'compare', versionId: string) => {
        router.get(
            route('canvases.compare', canvas.id),
            {
                base_version_id: side === 'base' ? versionId : baseVersion.id,
                compare_version_id: side === 'compare' ? versionId : compareVersion.id,
            },
            { preserveState: true }
        );
    };

    // Calculate dimensions based on preset
    const viewportWidths = {
        desktop: '100%',
        tablet: '768px',
        mobile: '390px',
    };

    return (
        <div className="flex h-screen flex-col bg-[#faf9f8] overflow-hidden font-sans">
            <Head title={`Compare - ${canvas.title}`} />

            <header className="fixed right-0 top-0 left-0 z-30 flex h-[60px] items-center justify-between border-b border-[#dfdcda] bg-white px-4 shadow-sm">
                <div className="flex items-center gap-4">
                    <Link href={route('canvases.review', canvas.id)} className="text-gray-500 hover:text-gray-900">
                        <ArrowLeft className="size-5" />
                    </Link>
                    <span className="font-semibold text-gray-900 truncate max-w-[200px]">{canvas.title}</span>
                </div>

                <div className="flex items-center gap-8">
                    <div className="flex items-center gap-2">
                        <span className="text-sm font-semibold text-gray-700">Base:</span>
                        <select
                            value={baseVersion.id}
                            onChange={(e) => handleVersionChange('base', e.target.value)}
                            className="h-8 rounded-md border-gray-200 text-sm focus:border-blue-500 focus:ring-blue-500 font-medium bg-gray-50"
                        >
                            {canvas.versions.map((v) => (
                                <option key={v.id} value={v.id}>
                                    Version {v.versionNumber}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="rounded-full bg-gray-100 px-3 py-1 text-xs font-bold text-gray-500 tracking-wider">VS</div>
                    <div className="flex items-center gap-2">
                        <span className="text-sm font-semibold text-gray-700">Compare:</span>
                        <select
                            value={compareVersion.id}
                            onChange={(e) => handleVersionChange('compare', e.target.value)}
                            className="h-8 rounded-md border-gray-200 text-sm focus:border-blue-500 focus:ring-blue-500 font-medium bg-gray-50"
                        >
                            {canvas.versions.map((v) => (
                                <option key={v.id} value={v.id}>
                                    Version {v.versionNumber}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        className={`grid h-9 w-9 place-items-center rounded-md border-gray-200 p-0 ${
                            viewport === 'mobile' ? 'bg-gray-100 text-gray-900' : 'bg-white text-gray-700'
                        }`}
                        onClick={() => setViewport(viewport === 'mobile' ? 'desktop' : 'mobile')}
                        aria-label="Mobile preview"
                    >
                        <Smartphone className="size-4" />
                    </Button>
                </div>
            </header>

            <main className="mt-[60px] flex h-[calc(100vh-60px)] w-full flex-row divide-x divide-gray-200 bg-[#e8e6e3]">
                {/* Base Version Panel */}
                <div className="relative flex-1 flex flex-col items-center overflow-auto p-8">
                    <div className="absolute top-4 left-4 z-10 rounded-lg bg-white/90 px-3 py-1.5 text-sm font-bold text-gray-700 shadow-sm backdrop-blur border border-gray-200">
                        Version {baseVersion.versionNumber}
                    </div>
                    <div 
                        className="bg-white shadow-xl rounded-md overflow-hidden transition-all duration-300 ring-1 ring-gray-900/5"
                        style={{ 
                            width: viewportWidths[viewport],
                            height: '100%',
                            minHeight: '800px'
                        }}
                    >
                        <PreviewIframe state={baseVersion.review} title={`Version ${baseVersion.versionNumber} preview`} />
                    </div>
                </div>

                {/* Compare Version Panel */}
                <div className="relative flex-1 flex flex-col items-center overflow-auto p-8">
                    <div className="absolute top-4 left-4 z-10 rounded-lg bg-white/90 px-3 py-1.5 text-sm font-bold text-gray-700 shadow-sm backdrop-blur border border-gray-200">
                        Version {compareVersion.versionNumber}
                    </div>
                    <div 
                        className="bg-white shadow-xl rounded-md overflow-hidden transition-all duration-300 ring-1 ring-gray-900/5"
                        style={{ 
                            width: viewportWidths[viewport],
                            height: '100%',
                            minHeight: '800px'
                        }}
                    >
                        <PreviewIframe state={compareVersion.review} title={`Version ${compareVersion.versionNumber} preview`} />
                    </div>
                </div>
            </main>
        </div>
    );
}
