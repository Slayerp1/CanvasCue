import { type ViewportPreset } from '@/types';
import { Smartphone, Tablet } from 'lucide-react';
import { useRef } from 'react';

/** Common screen sizes (CSS pixels) for responsive review. Width is what matters for layout. */
export const DEVICE_PRESETS: Array<{ name: string; kind: 'mobile' | 'tablet'; width: number; height: number }> = [
    { name: 'Small phone', kind: 'mobile', width: 320, height: 568 },
    { name: 'Galaxy S24', kind: 'mobile', width: 360, height: 780 },
    { name: 'iPhone SE', kind: 'mobile', width: 375, height: 667 },
    { name: 'iPhone 15 / 16', kind: 'mobile', width: 393, height: 852 },
    { name: 'Pixel 9', kind: 'mobile', width: 412, height: 915 },
    { name: 'iPhone 16 Pro Max', kind: 'mobile', width: 440, height: 956 },
    { name: 'iPad mini', kind: 'tablet', width: 768, height: 1024 },
    { name: 'iPad Air 11"', kind: 'tablet', width: 820, height: 1180 },
    { name: 'iPad Pro 13"', kind: 'tablet', width: 1024, height: 1366 },
];

export const MIN_PREVIEW_WIDTH = 240;
export const MAX_PREVIEW_WIDTH = 1600;

export const DEFAULT_PHONE: ViewportPreset = { id: 'mobile', label: 'iPhone 15 / 16', width: 393, height: 852 };
export const DEFAULT_TABLET: ViewportPreset = { id: 'tablet', label: 'iPad mini', width: 768, height: 1024 };

const clampWidth = (width: number) => Math.round(Math.min(MAX_PREVIEW_WIDTH, Math.max(MIN_PREVIEW_WIDTH, width)));

/** Phone/tablet toggle, exact width in px, and device presets, shown above the frame in responsive mode. */
export function ResponsiveToolbar({ viewport, onChange }: { viewport: ViewportPreset; onChange: (next: ViewportPreset) => void }) {
    const matching = DEVICE_PRESETS.find((device) => device.width === viewport.width);
    return (
        <div role="toolbar" aria-label="Responsive preview" className="flex items-center justify-center gap-2 py-2 text-[13px] text-[#3f3b37]">
            {(
                [
                    ['tablet', 'Tablet', Tablet, DEFAULT_TABLET],
                    ['mobile', 'Phone', Smartphone, DEFAULT_PHONE],
                ] as const
            ).map(([id, label, Icon, preset]) => (
                <button
                    key={id}
                    type="button"
                    aria-label={`${label} width`}
                    aria-pressed={viewport.id === id}
                    onClick={() => onChange(preset)}
                    className={`grid size-7 place-items-center rounded-md border ${
                        viewport.id === id ? 'border-[#0F766E] bg-[#ECFDF8] text-[#0F766E]' : 'border-transparent text-[#6b6661] hover:bg-white'
                    }`}
                >
                    <Icon className="size-4" />
                </button>
            ))}
            <span className="mx-1 h-4 w-px bg-[#d6d3cf]" aria-hidden="true" />
            <label className="flex items-center gap-1">
                <span className="sr-only">Preview width in pixels</span>
                <input
                    type="number"
                    inputMode="numeric"
                    min={MIN_PREVIEW_WIDTH}
                    max={MAX_PREVIEW_WIDTH}
                    value={viewport.width}
                    onChange={(event) => {
                        const width = Number(event.target.value);
                        if (Number.isFinite(width) && width > 0) onChange({ ...viewport, width: clampWidth(width), label: 'Custom' });
                    }}
                    className="h-7 w-16 rounded-md border border-[#d6d3cf] bg-white px-1.5 text-center tabular-nums"
                />
                <span className="text-[#8a847e]">px</span>
            </label>
            <label>
                <span className="sr-only">Device</span>
                <select
                    value={matching ? matching.name : ''}
                    onChange={(event) => {
                        const device = DEVICE_PRESETS.find((candidate) => candidate.name === event.target.value);
                        if (device) onChange({ id: device.kind, label: device.name, width: device.width, height: device.height });
                    }}
                    className="h-7 rounded-md border border-[#d6d3cf] bg-white px-1.5"
                >
                    {!matching && <option value="">Custom width</option>}
                    <optgroup label="Phones">
                        {DEVICE_PRESETS.filter((device) => device.kind === 'mobile').map((device) => (
                            <option key={device.name} value={device.name}>
                                {device.name} ({device.width}px)
                            </option>
                        ))}
                    </optgroup>
                    <optgroup label="Tablets">
                        {DEVICE_PRESETS.filter((device) => device.kind === 'tablet').map((device) => (
                            <option key={device.name} value={device.name}>
                                {device.name} ({device.width}px)
                            </option>
                        ))}
                    </optgroup>
                </select>
            </label>
        </div>
    );
}

/**
 * Drag handle on the frame's right edge. The frame is centred, so the width changes by twice the
 * pointer movement. Pointer capture keeps the drag working while the pointer is over the iframe.
 */
export function ResizeHandle({ viewport, onChange }: { viewport: ViewportPreset; onChange: (next: ViewportPreset) => void }) {
    const start = useRef<{ x: number; width: number } | null>(null);
    return (
        <div
            role="separator"
            aria-orientation="vertical"
            aria-label="Resize preview width"
            aria-valuemin={MIN_PREVIEW_WIDTH}
            aria-valuemax={MAX_PREVIEW_WIDTH}
            aria-valuenow={viewport.width}
            tabIndex={0}
            onKeyDown={(event) => {
                const step = event.shiftKey ? 50 : 10;
                if (event.key === 'ArrowRight') onChange({ ...viewport, width: clampWidth(viewport.width + step), label: 'Custom' });
                if (event.key === 'ArrowLeft') onChange({ ...viewport, width: clampWidth(viewport.width - step), label: 'Custom' });
            }}
            onPointerDown={(event) => {
                event.currentTarget.setPointerCapture(event.pointerId);
                start.current = { x: event.clientX, width: viewport.width };
            }}
            onPointerMove={(event) => {
                if (!start.current) return;
                onChange({ ...viewport, width: clampWidth(start.current.width + (event.clientX - start.current.x) * 2), label: 'Custom' });
            }}
            onPointerUp={() => (start.current = null)}
            onPointerCancel={() => (start.current = null)}
            className="absolute top-1/2 -right-4 z-30 grid h-16 w-3 -translate-y-1/2 cursor-col-resize place-items-center rounded-full bg-[#c9c5c0] hover:bg-[#0F766E] focus-visible:bg-[#0F766E] focus-visible:outline-none"
        >
            <span className="h-8 w-0.5 rounded bg-white/80" aria-hidden="true" />
        </div>
    );
}
