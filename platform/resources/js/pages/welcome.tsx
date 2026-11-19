import AppLogoIcon from '@/components/app-logo-icon';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2, Globe, Link2, Lock, MessageSquare, MousePointerClick, Server, Users } from 'lucide-react';

const STEPS = [
    {
        icon: Globe,
        title: 'Paste a URL',
        body: 'Turn any live or staging website into a review canvas. Every page of the site stays browsable.',
    },
    {
        icon: MousePointerClick,
        title: 'Click to comment',
        body: 'Switch to Comment mode and pin feedback to the exact element, with viewport and route captured for you.',
    },
    {
        icon: CheckCircle2,
        title: 'Resolve and approve',
        body: 'Move each thread from open to resolved, then approve the version or request another round.',
    },
];

const FEATURES = [
    {
        icon: Link2,
        title: 'Guest links without sign-up',
        body: 'Clients review from a link. Add a password, a deadline, or revoke access at any time.',
    },
    {
        icon: Users,
        title: 'Real-time collaboration',
        body: 'New comments, replies, and status changes appear for everyone on the canvas as they happen.',
    },
    {
        icon: Lock,
        title: 'Team-only discussion',
        body: 'Keep internal notes next to client feedback. Team-only threads and replies never reach guests.',
    },
    {
        icon: Server,
        title: 'Self-hosted',
        body: 'Run CanvasCue on your own infrastructure and keep feedback, assets, and audit history under your control.',
    },
];

export default function Welcome() {
    const { auth } = usePage<SharedData>().props;
    const primaryHref = auth.user ? route('dashboard') : route('register');
    const primaryLabel = auth.user ? 'Open dashboard' : 'Create a workspace';

    return (
        <>
            <Head title="Visual website feedback" />
            <div className="min-h-screen bg-[#fbfaf8] text-[#191816] dark:bg-[#0f0f0e] dark:text-[#ededec]">
                <header className="mx-auto flex w-full max-w-6xl items-center justify-between px-4 py-5 sm:px-6">
                    <Link href={route('home')} className="flex items-center gap-2 font-semibold">
                        <span className="grid size-8 place-items-center rounded-md bg-[#2563ff] text-white">
                            <AppLogoIcon className="size-5 fill-current" />
                        </span>
                        CanvasCue
                    </Link>
                    <nav className="flex items-center gap-2 text-sm">
                        {auth.user ? (
                            <Link
                                href={route('dashboard')}
                                className="rounded-md bg-[#191816] px-3.5 py-2 font-medium text-white hover:bg-black dark:bg-white dark:text-black"
                            >
                                Dashboard
                            </Link>
                        ) : (
                            <>
                                <Link
                                    href={route('login')}
                                    className="rounded-md px-3.5 py-2 font-medium text-[#55524d] hover:text-[#191816] dark:text-[#a1a09a] dark:hover:text-white"
                                >
                                    Log in
                                </Link>
                                <Link
                                    href={route('register')}
                                    className="rounded-md bg-[#191816] px-3.5 py-2 font-medium text-white hover:bg-black dark:bg-white dark:text-black"
                                >
                                    Sign up
                                </Link>
                            </>
                        )}
                    </nav>
                </header>

                <main>
                    <section className="mx-auto grid w-full max-w-6xl items-center gap-12 px-4 pt-10 pb-20 sm:px-6 lg:grid-cols-[1fr_1.1fr] lg:pt-16">
                        <div>
                            <p className="mb-4 inline-flex items-center gap-2 rounded-full border border-[#e4e1db] bg-white px-3 py-1 text-xs font-medium text-[#55524d] dark:border-[#2a2a28] dark:bg-[#171716] dark:text-[#a1a09a]">
                                <span className="size-1.5 rounded-full bg-[#10b981]" />
                                Website feedback and approvals
                            </p>
                            <h1 className="text-4xl leading-[1.1] font-semibold tracking-tight text-balance sm:text-5xl">
                                Feedback that lands on the exact pixel.
                            </h1>
                            <p className="mt-5 max-w-lg text-base leading-relaxed text-[#55524d] dark:text-[#a1a09a]">
                                Share a website with your team and clients. They click where something needs to change, you get a pinned, threaded
                                comment with full context, and the review ends with a clear approval.
                            </p>
                            <div className="mt-8 flex flex-wrap items-center gap-3">
                                <Link
                                    href={primaryHref}
                                    className="rounded-md bg-[#2563ff] px-5 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-[#1a4bce]"
                                >
                                    {primaryLabel}
                                </Link>
                                {!auth.user && (
                                    <Link
                                        href={route('login')}
                                        className="rounded-md border border-[#e4e1db] bg-white px-5 py-2.5 text-sm font-medium hover:bg-[#f4f2ee] dark:border-[#2a2a28] dark:bg-[#171716] dark:hover:bg-[#1f1f1d]"
                                    >
                                        I already have an account
                                    </Link>
                                )}
                            </div>
                        </div>

                        <ReviewIllustration />
                    </section>

                    <section className="border-y border-[#ebe8e2] bg-white py-16 dark:border-[#232321] dark:bg-[#131312]">
                        <div className="mx-auto w-full max-w-6xl px-4 sm:px-6">
                            <h2 className="text-2xl font-semibold tracking-tight">How a review works</h2>
                            <ol className="mt-8 grid gap-6 md:grid-cols-3">
                                {STEPS.map((step, index) => (
                                    <li key={step.title} className="rounded-xl border border-[#ebe8e2] p-5 dark:border-[#2a2a28]">
                                        <div className="flex items-center gap-3">
                                            <span className="grid size-8 place-items-center rounded-full bg-[#eef3ff] text-sm font-semibold text-[#2563ff] dark:bg-[#1a2340]">
                                                {index + 1}
                                            </span>
                                            <step.icon className="size-4 text-[#55524d] dark:text-[#a1a09a]" aria-hidden="true" />
                                        </div>
                                        <h3 className="mt-4 font-semibold">{step.title}</h3>
                                        <p className="mt-1.5 text-sm leading-relaxed text-[#55524d] dark:text-[#a1a09a]">{step.body}</p>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </section>

                    <section className="mx-auto w-full max-w-6xl px-4 py-16 sm:px-6">
                        <h2 className="text-2xl font-semibold tracking-tight">Built for agencies and product teams</h2>
                        <div className="mt-8 grid gap-x-8 gap-y-8 sm:grid-cols-2">
                            {FEATURES.map((feature) => (
                                <div key={feature.title} className="flex gap-4">
                                    <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-[#f4f2ee] dark:bg-[#1f1f1d]">
                                        <feature.icon className="size-4" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <h3 className="font-semibold">{feature.title}</h3>
                                        <p className="mt-1 text-sm leading-relaxed text-[#55524d] dark:text-[#a1a09a]">{feature.body}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </section>
                </main>

                <footer className="border-t border-[#ebe8e2] py-8 text-sm text-[#77736c] dark:border-[#232321]">
                    <div className="mx-auto flex w-full max-w-6xl items-center justify-between px-4 sm:px-6">
                        <span>CanvasCue</span>
                        <span>Self-hosted visual feedback</span>
                    </div>
                </footer>
            </div>
        </>
    );
}

function ReviewIllustration() {
    return (
        <div aria-hidden="true" className="relative">
            <div className="overflow-hidden rounded-xl border border-[#e4e1db] bg-white shadow-[0_20px_60px_-20px_rgba(25,24,22,0.25)] dark:border-[#2a2a28] dark:bg-[#171716]">
                <div className="flex items-center gap-2 border-b border-[#ebe8e2] px-3 py-2.5 dark:border-[#2a2a28]">
                    <span className="size-2.5 rounded-full bg-[#ff5f57]" />
                    <span className="size-2.5 rounded-full bg-[#febc2e]" />
                    <span className="size-2.5 rounded-full bg-[#28c840]" />
                    <span className="ml-3 h-5 flex-1 rounded bg-[#f4f2ee] dark:bg-[#232321]" />
                    <span className="rounded bg-[#2563ff] px-2 py-0.5 text-[11px] font-medium text-white">Comment</span>
                </div>
                <div className="relative grid gap-4 p-6">
                    <div className="h-4 w-2/5 rounded bg-[#ebe8e2] dark:bg-[#2a2a28]" />
                    <div className="h-8 w-4/5 rounded bg-[#d9d5ce] dark:bg-[#33332f]" />
                    <div className="h-3 w-3/5 rounded bg-[#ebe8e2] dark:bg-[#2a2a28]" />
                    <div className="mt-2 grid grid-cols-3 gap-3">
                        <div className="h-20 rounded-lg bg-[#f4f2ee] dark:bg-[#232321]" />
                        <div className="h-20 rounded-lg bg-[#f4f2ee] dark:bg-[#232321]" />
                        <div className="h-20 rounded-lg bg-[#f4f2ee] dark:bg-[#232321]" />
                    </div>
                    <div className="h-9 w-32 rounded-md bg-[#191816] dark:bg-[#ededec]" />

                    <span className="absolute top-[30%] left-[72%] grid size-7 place-items-center rounded-full rounded-bl-none bg-[#2563ff] text-xs font-bold text-white shadow-md">
                        1
                    </span>
                    <span className="absolute top-[50%] left-[52%] grid size-7 place-items-center rounded-full rounded-bl-none bg-[#10b981] text-xs font-bold text-white shadow-md">
                        2
                    </span>
                </div>
            </div>

            <div className="absolute -bottom-6 left-4 w-64 rounded-xl border border-[#e4e1db] bg-white p-3 shadow-lg sm:-left-6 dark:border-[#2a2a28] dark:bg-[#1b1b1a]">
                <div className="flex items-center gap-2 text-xs">
                    <MessageSquare className="size-3.5 text-[#2563ff]" />
                    <span className="font-medium">Client reviewer</span>
                    <span className="ml-auto rounded-full bg-[#eef3ff] px-1.5 py-0.5 text-[10px] font-medium text-[#2563ff] dark:bg-[#1a2340]">
                        In review
                    </span>
                </div>
                <p className="mt-2 text-xs leading-relaxed text-[#55524d] dark:text-[#a1a09a]">Can the headline fit on one line on tablet?</p>
            </div>
        </div>
    );
}
