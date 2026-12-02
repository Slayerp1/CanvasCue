import { cn } from '@/lib/utils';
import {
    Bot,
    Check,
    CheckCircle2,
    FileSpreadsheet,
    FileText,
    Image as ImageIcon,
    Link2,
    Mail,
    MessageCircle,
    Monitor,
    MousePointer2,
    Paperclip,
    Phone,
    Smartphone,
    Tablet,
    Webhook,
    Zap,
} from 'lucide-react';
import { type ReactNode } from 'react';

/*
 * Decorative product illustrations for the marketing homepage, drawn with plain
 * elements so they need no image assets. All are aria-hidden.
 */

const TEAL = 'bg-[#0F766E]';

export function Pin({ n, className, tone = 'teal' }: { n: number | string; className?: string; tone?: 'teal' | 'green' | 'amber' }) {
    const toneClass = { teal: TEAL, green: 'bg-[#10b981]', amber: 'bg-[#d97706]' }[tone];

    return (
        <span
            className={cn(
                'absolute grid size-7 place-items-center rounded-full rounded-bl-none text-xs font-semibold text-white shadow-md ring-2 ring-white',
                toneClass,
                className,
            )}
        >
            {n}
        </span>
    );
}

export function Cursor({ className, label, color = '#111' }: { className?: string; label?: string; color?: string }) {
    return (
        <span className={cn('pointer-events-none absolute flex items-start', className)}>
            <MousePointer2 className="size-6 drop-shadow" style={{ color, fill: color }} strokeWidth={1.5} stroke="#fff" />
            {label && (
                <span className="mt-4 -ml-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-white" style={{ backgroundColor: color }}>
                    {label}
                </span>
            )}
        </span>
    );
}

function BrowserChrome({ url, children, className }: { url: string; children: ReactNode; className?: string }) {
    return (
        <div className={cn('overflow-hidden rounded-lg border border-[#e7e5e4] bg-white shadow-[0_18px_50px_-20px_rgba(17,17,17,0.35)]', className)}>
            <div className="flex items-center gap-1.5 border-b border-[#ececeb] bg-[#fafaf9] px-3 py-2">
                <span className="size-2 rounded-full bg-[#ff5f57]" />
                <span className="size-2 rounded-full bg-[#febc2e]" />
                <span className="size-2 rounded-full bg-[#28c840]" />
                <span className="ml-2 flex h-5 min-w-0 flex-1 items-center truncate rounded bg-[#f0efed] px-2 text-[10px] text-[#78716c]">{url}</span>
            </div>
            {children}
        </div>
    );
}

/** A small "website" drawn in warm tones, used inside several mockups. */
function SampleSite({ compact = false }: { compact?: boolean }) {
    return (
        <div className="relative grid h-full grid-cols-[1fr_1.1fr]">
            <div className={cn('flex flex-col justify-center bg-[#f6efe6]', compact ? 'p-3' : 'p-5')}>
                <span className="text-[9px] font-semibold tracking-[0.2em] text-[#8a6f55]">NORTHWIND</span>
                <p className={cn('mt-3 leading-tight text-[#3b2a1d]', compact ? 'text-sm' : 'text-xl')} style={{ fontFamily: 'Georgia, serif' }}>
                    Coffee roasted
                    <br />
                    by the coast
                </p>
                <span className="mt-3 h-1.5 w-3/4 rounded bg-[#e3d3c0]" />
                <span className="mt-1 h-1.5 w-1/2 rounded bg-[#e3d3c0]" />
                <span className="mt-4 h-6 w-20 rounded-full bg-[#c2410c]" />
            </div>
            <div className="relative overflow-hidden bg-gradient-to-br from-[#7cb4c9] via-[#3e7f8f] to-[#1f4d4a]">
                <span className="absolute top-[14%] right-[16%] aspect-square w-[14%] rounded-full bg-[#fde9c4]" />
                <span className="absolute right-0 bottom-[14%] left-0 h-[18%] bg-[#5f9fae]/60" />
                <span className="absolute bottom-[12%] left-[18%] h-[40%] w-[22%] rounded-t-full bg-[#2f3b2f]/70" />
                <span className="absolute bottom-[12%] left-[44%] h-[55%] w-[16%] rounded-t-full bg-[#2f3b2f]/60" />
                <span className="absolute right-0 bottom-0 left-0 h-[14%] bg-[#e7d3b4]" />
            </div>
        </div>
    );
}

export function HeroMockup() {
    return (
        <div aria-hidden="true" className="relative">
            <BrowserChrome url="staging.northwind-coffee.com">
                <div className="relative aspect-[16/10]">
                    <SampleSite />
                    <Pin n={1} className="top-[30%] left-[36%]" />
                    <Pin n={2} className="top-[62%] left-[72%]" tone="green" />
                    <div className="absolute top-[40%] left-[38%] w-44 rounded-lg border border-[#e7e5e4] bg-white p-2.5 shadow-lg">
                        <div className="flex items-center gap-1.5 text-[10px]">
                            <span className="grid size-4 place-items-center rounded-full bg-[#fde68a] text-[8px] font-semibold text-[#78350f]">
                                P
                            </span>
                            <span className="font-medium text-[#111]">Priya</span>
                            <span className="text-[#a8a29e]">now</span>
                        </div>
                        <p className="mt-1 text-[11px] leading-snug text-[#44403c]">Can this headline sit on one line on tablet?</p>
                    </div>
                    <Cursor className="top-[24%] left-[30%]" />
                </div>
                <div className="flex items-center gap-2 border-t border-[#ececeb] px-3 py-1.5 text-[10px] text-[#78716c]">
                    <span className="rounded bg-[#f0efed] px-1.5 py-0.5">Browse</span>
                    <span className={cn('rounded px-1.5 py-0.5 text-white', TEAL)}>Comment</span>
                    <span className="ml-auto flex items-center gap-1.5">
                        <Monitor className="size-3" />
                        <Tablet className="size-3" />
                        <Smartphone className="size-3" />
                    </span>
                    <span className="rounded bg-[#ecfdf5] px-1.5 py-0.5 font-medium text-[#0F766E]">Approve</span>
                </div>
            </BrowserChrome>
        </div>
    );
}

type ThumbKind = 'website' | 'staging' | 'images' | 'pdf' | 'email' | 'site';

export function UseCaseCard({ kind }: { kind: ThumbKind }) {
    const art: Record<ThumbKind, ReactNode> = {
        website: (
            <div className="relative h-full">
                <SampleSite compact />
                <Pin n={1} className="top-[22%] left-[66%] size-5 text-[9px]" />
            </div>
        ),
        staging: (
            <div className="relative flex h-full flex-col bg-[#eef2f7] p-3">
                <span className="w-fit rounded bg-[#fef3c7] px-1.5 py-0.5 text-[8px] font-semibold text-[#92400e]">STAGING</span>
                <span className="mt-3 h-2 w-3/4 rounded bg-[#c7d2e0]" />
                <span className="mt-1.5 h-2 w-1/2 rounded bg-[#dbe3ee]" />
                <div className="mt-auto grid grid-cols-3 gap-1.5">
                    <span className="h-8 rounded bg-white" />
                    <span className="h-8 rounded bg-white" />
                    <span className="h-8 rounded bg-white" />
                </div>
                <span className="absolute top-8 right-3 rounded bg-white px-1.5 py-0.5 text-[8px] text-[#0F766E] shadow">Approved ✓</span>
            </div>
        ),
        images: (
            <div className="grid h-full grid-cols-2 gap-1 bg-[#fdf6ee] p-2">
                {['#f4c9a8', '#d6e4d3', '#c9d6ef', '#f1d7e4'].map((c) => (
                    <span key={c} className="grid place-items-center rounded" style={{ backgroundColor: c }}>
                        <ImageIcon className="size-4 text-white" />
                    </span>
                ))}
            </div>
        ),
        pdf: (
            <div className="grid h-full place-items-center bg-[#f3f1ee]">
                <div className="relative w-20 rounded bg-white p-2 shadow">
                    <span className="rounded bg-[#fee2e2] px-1 text-[8px] font-bold text-[#b91c1c]">PDF</span>
                    {[100, 80, 95, 60, 85].map((w, i) => (
                        <span key={i} className="mt-1.5 block h-1 rounded bg-[#e7e5e4]" style={{ width: `${w}%` }} />
                    ))}
                    <Pin n={2} className="-top-2 -right-2 size-5 text-[9px]" tone="green" />
                </div>
            </div>
        ),
        email: (
            <div className="flex h-full flex-col bg-[#f5f3ff] p-3">
                <div className="flex items-center gap-1 text-[9px] text-[#6d28d9]">
                    <Mail className="size-3" /> Spring launch
                </div>
                <span className="mt-2 h-10 rounded bg-[#ddd6fe]" />
                <span className="mt-2 h-1.5 w-3/4 rounded bg-[#e9e5f9]" />
                <span className="mt-1 h-1.5 w-1/2 rounded bg-[#e9e5f9]" />
                <span className="mt-auto h-4 w-14 rounded bg-[#7c3aed]" />
            </div>
        ),
        site: (
            <div className="flex h-full flex-col justify-center bg-[#1c1917] p-3 font-mono text-[9px] leading-relaxed text-[#a8a29e]">
                <p className="text-[#5eead4]">site.zip</p>
                <p className="pl-2">index.html</p>
                <p className="pl-2">about.html</p>
                <p className="pl-2">styles.css</p>
            </div>
        ),
    };

    return (
        <div
            aria-hidden="true"
            className="aspect-[4/3.4] overflow-hidden rounded-[8.8px] bg-white shadow-[0_11px_16.5px_-3.3px_#0000001a,0_4.4px_6.6px_-4.4px_#0000001a]"
        >
            {art[kind]}
        </div>
    );
}

export function ProductPreview() {
    return (
        <div aria-hidden="true" className="relative">
            <BrowserChrome url="feedback.youragency.com / Northwind / Homepage v3">
                <div className="grid grid-cols-1 md:grid-cols-[1fr_15rem]">
                    <div className="relative aspect-[16/10] md:aspect-auto md:h-[26rem]">
                        <SampleSite />
                        <Pin n={1} className="top-[22%] left-[14%]" />
                        <Pin n={2} className="top-[56%] left-[30%]" tone="green" />
                        <Pin n={3} className="top-[40%] left-[70%]" tone="amber" />
                        <Cursor className="top-[64%] left-[52%]" label="Sam" color="#0F766E" />
                        <Cursor className="top-[18%] left-[60%]" label="Priya" color="#c2410c" />
                    </div>
                    <div className="hidden border-l border-[#ececeb] bg-white p-3 md:block">
                        <p className="text-xs font-semibold text-[#111]">Comments</p>
                        <div className="mt-2 flex gap-1 text-[10px]">
                            <span className="rounded-full bg-[#111] px-2 py-0.5 text-white">Open 2</span>
                            <span className="rounded-full bg-[#f0efed] px-2 py-0.5 text-[#57534e]">Resolved 1</span>
                        </div>
                        {[
                            ['1', 'Priya', 'Logo feels small next to the nav.', 'teal'],
                            ['2', 'Jon', 'Swap the button to “Order online”.', 'green'],
                            ['3', 'Lee', 'Hero photo looks soft on retina.', 'amber'],
                        ].map(([n, who, text, tone]) => (
                            <div key={n} className="mt-2.5 rounded-lg border border-[#ececeb] p-2.5">
                                <div className="flex items-center gap-1.5 text-[11px]">
                                    <span
                                        className={cn(
                                            'grid size-4 place-items-center rounded-full text-[9px] font-semibold text-white',
                                            { teal: TEAL, green: 'bg-[#10b981]', amber: 'bg-[#d97706]' }[tone],
                                        )}
                                    >
                                        {n}
                                    </span>
                                    <span className="font-medium text-[#111]">{who}</span>
                                </div>
                                <p className="mt-1 text-[11px] leading-snug text-[#57534e]">{text}</p>
                            </div>
                        ))}
                    </div>
                </div>
            </BrowserChrome>
        </div>
    );
}

export function BeforeMockup() {
    const bubble = 'absolute flex items-center gap-2 rounded-xl bg-[#2a2a2a] px-3 py-2 text-[11px] text-[#e7e5e4] shadow-lg';

    return (
        <div aria-hidden="true" className="relative h-72 overflow-hidden rounded-[10px] bg-[#161616]">
            <p className="pt-4 text-center text-xs text-[#a8a29e]">Before</p>
            <div className={cn(bubble, 'top-12 left-6')}>
                <MessageCircle className="size-4 text-[#a78bfa]" /> did you get my feedback?
            </div>
            <div className={cn(bubble, 'top-10 right-6')}>
                <Phone className="size-4 text-[#f87171]" /> Client is calling…
            </div>
            <div className={cn(bubble, 'top-28 right-10')}>
                <Mail className="size-4 text-[#fbbf24]" /> Re: Re: Fwd: homepage v4
            </div>
            <div className={cn(bubble, 'top-32 left-10 bg-[#0F766E] text-white')}>Got a sec?</div>
            <div className={cn(bubble, 'bottom-16 left-8')}>
                <Paperclip className="size-4" /> screenshot (7).png
            </div>
            <div className={cn(bubble, 'right-8 bottom-10')}>
                <FileText className="size-4" /> notes-final-v2.docx
            </div>
        </div>
    );
}

export function AfterMockup() {
    const rows = [
        ['Can we change the text here?', 'Resolved'],
        ['Is this the approved copy?', 'Resolved'],
        ['Looks good to me!', 'Approved'],
    ];

    return (
        <div aria-hidden="true" className="relative h-72 overflow-hidden rounded-[10px] bg-white">
            <p className="pt-4 text-center text-xs text-[#a8a29e]">After</p>
            <div className="mx-auto mt-6 w-[80%] space-y-3">
                {rows.map(([text, status], i) => (
                    <div key={text} className="flex items-center gap-3">
                        <div className="flex flex-1 items-center gap-2 rounded-lg border border-[#ececeb] bg-white px-3 py-2 shadow-sm">
                            <span className={cn('grid size-5 shrink-0 place-items-center rounded text-[10px] font-semibold text-white', TEAL)}>
                                {i + 1}
                            </span>
                            <div className="min-w-0">
                                <p className="text-[10px] text-[#a8a29e]">Client</p>
                                <p className="truncate text-[11px] text-[#292524]">{text}</p>
                            </div>
                        </div>
                        <span className="flex items-center gap-1 text-[10px] font-medium text-[#0F766E]">
                            <CheckCircle2 className="size-4" />
                            <span className="hidden sm:inline">{status}</span>
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );
}

export function ShareDialogMockup() {
    return (
        <div aria-hidden="true" className="mx-auto w-[85%] rounded-lg bg-white p-4 shadow-[0_18px_50px_-20px_rgba(17,17,17,0.35)]">
            <p className="text-xs font-semibold text-[#111]">Share this canvas</p>
            <p className="mt-3 text-[10px] text-[#78716c]">Invite by email</p>
            <div className="mt-1 h-7 rounded-md border border-[#e7e5e4] px-2 text-[10px] leading-7 text-[#a8a29e]">client@example.com</div>
            <span className={cn('mt-2 inline-block rounded-md px-2.5 py-1 text-[10px] font-medium text-white', TEAL)}>Send invite</span>
            <div className="mt-3 flex items-center gap-2 rounded-md border border-[#e7e5e4] px-2 py-1.5 text-[10px]">
                <Link2 className="size-3 text-[#78716c]" />
                <span className="truncate text-[#57534e]">feedback.youragency.com/l/Xh7q2m</span>
                <span className="ml-auto shrink-0 font-medium text-[#0F766E]">Copy link</span>
            </div>
        </div>
    );
}

export function CommentBubbleMockup() {
    return (
        <div aria-hidden="true" className="relative h-full overflow-hidden">
            <p
                className="absolute -top-2 left-0 text-7xl leading-none whitespace-nowrap text-[#e7e5e4] italic select-none"
                style={{ fontFamily: 'Georgia, serif' }}
            >
                Your Brand.
            </p>
            <span className={cn('absolute top-12 left-8 size-3 rounded-full ring-4 ring-white', TEAL)} />
            <div className="absolute top-16 left-12 w-56 rounded-lg border border-[#e7e5e4] bg-white p-3 shadow-lg">
                <p className="text-sm text-[#111]">
                    Let’s use the darker logo here. Attached.
                    <span className="ml-0.5 inline-block h-4 w-px translate-y-0.5 bg-[#111]" />
                </p>
                <span className="mt-2 inline-flex items-center gap-1 rounded bg-[#f5f5f4] px-1.5 py-0.5 text-[10px] text-[#57534e]">
                    <Paperclip className="size-3" /> logo-dark.svg
                </span>
            </div>
        </div>
    );
}

export function GuestsArt() {
    const people: [string, string, string][] = [
        ['#fde68a', '#78350f', 'P'],
        ['#bfdbfe', '#1e3a8a', 'J'],
        ['#fecaca', '#7f1d1d', 'A'],
    ];

    return (
        <div aria-hidden="true" className="inline-flex items-center rounded-full bg-white py-1 pr-3 pl-1 shadow-sm">
            {people.map(([bg, fg, initial], index) => (
                <span
                    key={initial}
                    style={{ backgroundColor: bg, color: fg }}
                    className={cn('grid size-6 place-items-center rounded-full text-[10px] font-semibold ring-2 ring-white', index > 0 && '-ml-1.5')}
                >
                    {initial}
                </span>
            ))}
            <span className="ml-2 text-xs text-[#57534e]">30+ Guests</span>
        </div>
    );
}

export function LinkArt() {
    return (
        <div aria-hidden="true" className="relative inline-flex items-center rounded-md bg-white px-3 py-1.5 text-xs text-[#57534e] shadow-sm">
            youragency.com/l/Xh7q2m
            <Cursor className="-right-3 -bottom-4 scale-75" />
        </div>
    );
}

export function MultiUserArt() {
    return (
        <div aria-hidden="true" className="relative h-10 w-40">
            <Cursor className="top-0 left-2" label="Client" color="#0F766E" />
            <Cursor className="top-2 left-20" label="Team" color="#111" />
        </div>
    );
}

/* Feature card art */

export function PauseArt() {
    return (
        <div aria-hidden="true" className="relative inline-flex items-center gap-3 rounded-lg bg-white px-4 py-3 shadow-md">
            <span className="text-sm text-[#292524]">Guest comments</span>
            <span className="relative h-5 w-9 rounded-full bg-[#d6d3d1]">
                <span className="absolute top-0.5 left-0.5 size-4 rounded-full bg-white shadow" />
            </span>
            <span className="text-xs text-[#78716c]">Paused</span>
            <Cursor className="-right-4 -bottom-5" />
        </div>
    );
}

export function DeadlineArt() {
    return (
        <div aria-hidden="true" className="relative w-52 rounded-lg bg-white p-3 shadow-md">
            <p className="text-xs font-medium text-[#292524]">Feedback due</p>
            <div className="mt-2 grid grid-cols-7 gap-1 text-center text-[10px] text-[#78716c]">
                {Array.from({ length: 14 }, (_, i) => (
                    <span key={i} className={cn('rounded py-0.5', i === 10 && 'bg-[#0F766E] font-semibold text-white')}>
                        {i + 8}
                    </span>
                ))}
            </div>
            <Cursor className="right-6 -bottom-4" />
        </div>
    );
}

export function LabelsArt() {
    return (
        <div aria-hidden="true" className="relative w-56">
            <div className="flex items-center gap-2 rounded-lg bg-white p-2.5 shadow-md">
                <span className={cn('grid size-5 place-items-center rounded text-[10px] font-semibold text-white', TEAL)}>12</span>
                <div className="min-w-0 text-[11px]">
                    <p className="text-[#a8a29e]">Jon · 2d</p>
                    <p className="truncate text-[#292524]">Let’s tighten the spacing here.</p>
                </div>
            </div>
            <div className="mt-2 flex items-center gap-1.5 text-[10px]">
                <span className="rounded bg-[#dbeafe] px-1.5 py-0.5 text-[#1d4ed8]">High priority</span>
                <span className="rounded bg-[#fce7f3] px-1.5 py-0.5 text-[#be185d]">Design</span>
                <span className="text-[#a8a29e]">+</span>
            </div>
            <Cursor className="right-14 -bottom-6" />
        </div>
    );
}

export function ResponsiveArt() {
    return (
        <div aria-hidden="true" className="relative w-44 rounded-lg bg-white px-4 py-3 text-sm shadow-md">
            <p className="text-[#d6d3d1]">390px · Phone</p>
            <p className="mt-1.5 text-[#a8a29e]">768px · Tablet</p>
            <p className="mt-1.5 text-[#292524]">1440px · Desktop</p>
            <Cursor className="-right-4 bottom-1" />
        </div>
    );
}

export function TeamOnlyArt() {
    return (
        <div aria-hidden="true" className="relative w-56 rounded-lg bg-white p-3 shadow-md">
            <div className="flex items-center justify-between text-[11px]">
                <span className="font-medium text-[#292524]">Seen by</span>
                <span className="flex rounded-md bg-[#f5f5f4] p-0.5">
                    <span className="px-1.5 py-0.5 text-[#78716c]">Everyone</span>
                    <span className="rounded bg-white px-1.5 py-0.5 font-medium text-[#0F766E] shadow-sm">Team</span>
                </span>
            </div>
            <p className="mt-2 text-[11px] text-[#57534e]">Client wants this by Friday. Can we?</p>
            <Cursor className="right-2 -bottom-5" />
        </div>
    );
}

export function AgentsArt() {
    return (
        <div aria-hidden="true" className="flex items-center gap-4">
            <span className="grid size-12 place-items-center rounded-xl bg-white shadow-md">
                <Bot className="size-6 text-[#292524]" />
            </span>
            <span className="rounded-lg bg-white px-3 py-2 font-mono text-[10px] text-[#57534e] shadow-md">
                Fix comment #12 on /menu:
                <br />
                “tighten the spacing”
            </span>
        </div>
    );
}

export function IntegrationsArt() {
    const icons = [Webhook, Zap, FileSpreadsheet, FileText, Bot, Link2];

    return (
        <div aria-hidden="true" className="relative">
            <div className="flex items-center gap-2 rounded-lg border border-[#e7e5e4] bg-white p-2.5 shadow-sm">
                <span className={cn('grid size-5 place-items-center rounded text-[10px] font-semibold text-white', TEAL)}>14</span>
                <span className="text-[11px] text-[#a8a29e]">Tina · Jan 10</span>
                <span className="truncate text-xs text-[#292524]">Can you add the new thumbnail?</span>
            </div>
            <div className="mt-6 grid w-fit grid-cols-3 gap-4 pl-14">
                {icons.map((Icon, i) => (
                    <span key={i} className="grid size-11 place-items-center rounded-full bg-white shadow-md">
                        <Icon className="size-5 text-[#0F766E]" />
                    </span>
                ))}
            </div>
            <svg className="absolute top-12 left-3 h-20 w-10 text-[#a8a29e]" viewBox="0 0 40 80" fill="none">
                <path d="M6 2 C 2 40, 10 60, 34 70" stroke="currentColor" strokeWidth="1.5" />
                <path d="M28 64 L 35 70 L 27 74" stroke="currentColor" strokeWidth="1.5" />
            </svg>
        </div>
    );
}

export function InboxZeroArt() {
    return (
        <div
            aria-hidden="true"
            className="flex items-center gap-5 rounded-lg border border-[#e7e5e4] bg-white px-6 py-8 whitespace-nowrap shadow-sm sm:px-8 sm:py-10"
        >
            <span className="relative grid size-16 place-items-center rounded-2xl bg-[#ecfdf5]">
                <Check className="size-8 text-[#0F766E]" strokeWidth={2.5} />
                <span className="absolute -top-2 -right-1 size-2 rounded-full bg-[#fbbf24]" />
                <span className="absolute -top-3 left-3 size-1.5 rounded-full bg-[#f472b6]" />
                <span className="absolute top-1 -left-2 size-1.5 rounded-full bg-[#60a5fa]" />
            </span>
            <p className="text-2xl leading-tight text-[#57534e]">
                You have no
                <br />
                new feedback.
            </p>
        </div>
    );
}

export function FinalShareMockup() {
    return (
        <div aria-hidden="true" className="relative overflow-hidden rounded-lg">
            <BrowserChrome url="feedback.youragency.com / Northwind / Homepage v3">
                <div className="relative aspect-[16/9]">
                    <SampleSite />
                    <div className="absolute inset-0 bg-black/30" />
                    <div className="absolute inset-0 grid place-items-center">
                        <div className="w-[70%] max-w-sm">
                            <ShareDialogMockup />
                        </div>
                    </div>
                    <Cursor className="right-[18%] bottom-[14%]" />
                </div>
            </BrowserChrome>
        </div>
    );
}
