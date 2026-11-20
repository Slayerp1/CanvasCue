import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { type ViewportPreset } from '@/types';
import { ChevronDown, Smartphone, Tablet } from 'lucide-react';
import { useRef } from 'react';

/** Common screen sizes (CSS pixels) for responsive review. Width is what matters for layout. */
export const DEVICE_PRESETS: Array<{ name: string; kind: 'mobile' | 'tablet'; width: number; height: number }> = [
    { name: 'iPhone 5', kind: 'mobile', width: 320, height: 568 },
    { name: 'Galaxy S25', kind: 'mobile', width: 360, height: 780 },
    { name: 'iPhone X', kind: 'mobile', width: 375, height: 812 },
    { name: 'Galaxy S22 Ultra', kind: 'mobile', width: 384, height: 824 },
    { name: 'iPhone 15/16', kind: 'mobile', width: 393, height: 852 },
    { name: 'iPhone 17', kind: 'mobile', width: 402, height: 874 },
    { name: 'Pixel 10/Galaxy S25+', kind: 'mobile', width: 412, height: 915 },
    { name: 'iPhone 17 Pro Max', kind: 'mobile', width: 430, height: 932 },
    { name: 'iPad 10"', kind: 'tablet', width: 768, height: 1024 },
    { name: 'iPad 11"', kind: 'tablet', width: 820, height: 1180 },
    { name: 'iPad Pro 11"', kind: 'tablet', width: 834, height: 1194 },
];

export const MIN_PREVIEW_WIDTH = 240;
export const MAX_PREVIEW_WIDTH = 1600;

export const DEFAULT_PHONE: ViewportPreset = { id: 'mobile', label: 'iPhone 15/16', width: 393, height: 852 };
export const DEFAULT_TABLET: ViewportPreset = { id: 'tablet', label: 'iPad 10"', width: 768, height: 1024 };

/** Dragging snaps to a device width within this many pixels. */
const SNAP_PX = 4;

const clampWidth = (width: number) => Math.round(Math.min(MAX_PREVIEW_WIDTH, Math.max(MIN_PREVIEW_WIDTH, width)));

export const deviceForWidth = (width: number) => DEVICE_PRESETS.find((device) => device.width === width) ?? null;

function snapWidth(width: number): number {
    const near = DEVICE_PRESETS.find((device) => Math.abs(device.width - width) <= SNAP_PX);
    return near ? near.width : clampWidth(width);
}

function presetFor(width: number, viewport: ViewportPreset): ViewportPreset {
    const device = deviceForWidth(width);
    return device ? { id: device.kind, label: device.name, width: device.width, height: device.height } : { ...viewport, width, label: 'Custom' };
}

/** Phone/tablet toggle, exact width in px, and device presets, shown above the frame in responsive mode. */
export function ResponsiveToolbar({ viewport, onChange }: { viewport: ViewportPreset; onChange: (next: ViewportPreset) => void }) {
    const matching = deviceForWidth(viewport.width);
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
                        if (Number.isFinite(width) && width > 0) onChange(presetFor(clampWidth(width), viewport));
                    }}
                    className="h-7 w-16 rounded-md border border-[#d6d3cf] bg-white px-1.5 text-center tabular-nums"
                />
                <span className="text-[#8a847e]">px</span>
            </label>
            <span className="text-[#c9c5c0]" aria-hidden="true">
                –
            </span>
            <DropdownMenu>
                <DropdownMenuTrigger
                    aria-label="Device"
                    className="flex h-7 items-center gap-1 rounded-md border border-[#d6d3cf] bg-white pr-1.5 pl-2 hover:border-[#a8a29e] focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:outline-none"
                >
                    {matching ? matching.name : 'Custom width'}
                    <ChevronDown className="size-3.5 text-[#8a847e]" aria-hidden="true" />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="center" className="w-60">
                    <DropdownMenuRadioGroup
                        value={matching?.name ?? ''}
                        onValueChange={(name) => {
                            const device = DEVICE_PRESETS.find((candidate) => candidate.name === name);
                            if (device) onChange({ id: device.kind, label: device.name, width: device.width, height: device.height });
                        }}
                    >
                        <DropdownMenuLabel className="text-[12px] text-[#6b6661]">Phones</DropdownMenuLabel>
                        {DEVICE_PRESETS.filter((device) => device.kind === 'mobile').map((device) => (
                            <DropdownMenuRadioItem key={device.name} value={device.name} className="text-[13px]">
                                {device.name} <span className="ml-auto pl-3 text-[#8a847e] tabular-nums">{device.width}px</span>
                            </DropdownMenuRadioItem>
                        ))}
                        <DropdownMenuSeparator />
                        <DropdownMenuLabel className="text-[12px] text-[#6b6661]">Tablets</DropdownMenuLabel>
                        {DEVICE_PRESETS.filter((device) => device.kind === 'tablet').map((device) => (
                            <DropdownMenuRadioItem key={device.name} value={device.name} className="text-[13px]">
                                {device.name} <span className="ml-auto pl-3 text-[#8a847e] tabular-nums">{device.width}px</span>
                            </DropdownMenuRadioItem>
                        ))}
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}

/**
 * Markers at each device width, shown on the stage while the frame is being resized. The frame is
 * centred, so a device's right edge sits at 50% + width / 2 of the stage.
 */
export function DeviceRuler({ width, visible }: { width: number; visible: boolean }) {
    return (
        <div
            className={`pointer-events-none relative -mt-1 mb-1 h-3 w-full shrink-0 overflow-hidden transition-opacity duration-150 ${visible ? 'opacity-100' : 'opacity-0'}`}
            data-testid="device-ruler"
            data-visible={visible}
            aria-hidden="true"
        >
            <div className="absolute inset-x-0 top-1/2 h-px bg-[#d6d3cf]" />
            {DEVICE_PRESETS.map((device) => (
                <span
                    key={device.name}
                    title={`${device.name} (${device.width}px)`}
                    className={`absolute top-1/2 size-1.5 -translate-x-1/2 -translate-y-1/2 rotate-45 rounded-[1px] ${
                        device.width === width ? 'size-2 bg-[#0F766E]' : 'bg-[#a8a29e]'
                    }`}
                    style={{ left: `calc(50% + ${device.width / 2}px)` }}
                />
            ))}
        </div>
    );
}

/**
 * Drag handle on the frame's right edge. The frame is centred, so the width changes by twice the
 * pointer movement. Pointer capture keeps the drag working while the pointer is over the iframe.
 * While dragging, the width snaps to nearby device sizes and a label names the device.
 */
export function ResizeHandle({
    viewport,
    onChange,
    resizing = false,
    onResizingChange,
}: {
    viewport: ViewportPreset;
    onChange: (next: ViewportPreset) => void;
    resizing?: boolean;
    onResizingChange?: (resizing: boolean) => void;
}) {
    const start = useRef<{ x: number; width: number } | null>(null);
    const device = deviceForWidth(viewport.width);
    const stop = () => {
        start.current = null;
        onResizingChange?.(false);
    };
    return (
        <div
            role="separator"
            aria-orientation="vertical"
            aria-label="Resize preview width"
            aria-valuemin={MIN_PREVIEW_WIDTH}
            aria-valuemax={MAX_PREVIEW_WIDTH}
            aria-valuenow={viewport.width}
            aria-valuetext={device ? `${device.name}, ${viewport.width} pixels` : `${viewport.width} pixels`}
            tabIndex={0}
            onKeyDown={(event) => {
                const step = event.shiftKey ? 50 : 10;
                if (event.key === 'ArrowRight') onChange(presetFor(clampWidth(viewport.width + step), viewport));
                if (event.key === 'ArrowLeft') onChange(presetFor(clampWidth(viewport.width - step), viewport));
            }}
            onPointerDown={(event) => {
                try {
                    event.currentTarget.setPointerCapture(event.pointerId);
                } catch {
                    // Not an active pointer (e.g. synthetic events); dragging still works without capture.
                }
                start.current = { x: event.clientX, width: viewport.width };
                onResizingChange?.(true);
            }}
            onPointerMove={(event) => {
                if (!start.current) return;
                onChange(presetFor(snapWidth(start.current.width + (event.clientX - start.current.x) * 2), viewport));
            }}
            onPointerUp={stop}
            onPointerCancel={stop}
            className="absolute top-1/2 -right-4 z-30 grid h-16 w-3 -translate-y-1/2 cursor-col-resize place-items-center rounded-full bg-[#c9c5c0] hover:bg-[#0F766E] focus-visible:bg-[#0F766E] focus-visible:outline-none"
        >
            <span className="h-8 w-0.5 rounded bg-white/80" aria-hidden="true" />
            {resizing && (
                <span
                    data-testid="resize-label"
                    className="pointer-events-none absolute top-1/2 left-5 flex -translate-y-1/2 items-center gap-1.5 rounded-md bg-[#242424] px-2 py-1 text-[12px] whitespace-nowrap text-white shadow-md"
                >
                    <span className={`size-1.5 rounded-full ${device ? 'bg-[#5eead4]' : 'bg-[#a8a29e]'}`} aria-hidden="true" />
                    {device ? device.name : 'Custom'} · {viewport.width}px
                </span>
            )}
        </div>
    );
}
