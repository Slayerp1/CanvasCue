import AppLogoIcon from '@/components/app-logo-icon';
import {
    AfterMockup,
    AgentsArt,
    BeforeMockup,
    CommentBubbleMockup,
    DeadlineArt,
    FinalShareMockup,
    GuestsArt,
    HeroMockup,
    InboxZeroArt,
    IntegrationsArt,
    LabelsArt,
    LinkArt,
    MultiUserArt,
    PauseArt,
    ProductPreview,
    ResponsiveArt,
    ShareDialogMockup,
    TeamOnlyArt,
    UseCaseCard,
} from '@/components/marketing/mockups';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2, FilePlus2, Globe, History, Images, Pin, Server, ShieldCheck, UserRoundCheck, Zap, type LucideIcon } from 'lucide-react';
import { type ElementType, type ReactNode } from 'react';

/*
 * Marketing homepage. Section order, type scale and spacing follow usepastel.com's
 * homepage (values measured from its stylesheet and re-implemented here in
 * Tailwind; no Pastel code, images or copy). Brand colour and drawings are ours.
 *
 * Type scale (Figtree):
 * - h1: 42 / 48 / 54px, then 4.5vw capped at 60px; line-height 1.1; tracking -0.8px.
 * - h2: 24 / 28 / 38 / 45px; line-height 1.25; tracking -0.72px; colour #222.
 * - card titles: 24 / 28 / 30 / 35px, line-height 1.
 * - body copy: 18px, 21px from 768px; line-height 1.5.
 * Layout: content up to 1400px with 30px side margins on phones and 70px on desktop.
 */

const FONT = { fontFamily: 'Figtree, "Instrument Sans", ui-sans-serif, system-ui, sans-serif' };

const NAV = [
    { href: '#features', label: 'Features' },
    { href: '#how-it-works', label: 'How it works' },
    { href: '#integrations', label: 'Integrations' },
    { href: '#why', label: 'Why CanvasCue' },
];

const USE_CASES = [
    { kind: 'website', label: 'Live website' },
    { kind: 'staging', label: 'Staging build' },
    { kind: 'images', label: 'Social media images' },
    { kind: 'pdf', label: 'PDF proposal' },
    { kind: 'email', label: 'Email campaign' },
    { kind: 'site', label: 'Uploaded static site' },
] as const;

const PLATFORMS = ['WordPress', 'Webflow', 'Shopify', 'Framer', 'Squarespace', 'Next.js'];

const FEATURES: { title: string; body: string; art: ReactNode }[] = [
    { title: 'Pause comments', body: 'Keep the team focused on one round at a time.', art: <PauseArt /> },
    { title: 'Set feedback deadlines', body: 'Everyone knows when the round ends.', art: <DeadlineArt /> },
    { title: 'Organise with labels', body: 'Colour-coded labels and owners show who handles what.', art: <LabelsArt /> },
    { title: 'Check every screen size', body: 'Switch between phone, tablet and desktop in one click.', art: <ResponsiveArt /> },
    { title: 'Team-only comments', body: 'Talk internally next to client feedback. Guests never see it.', art: <TeamOnlyArt /> },
    { title: 'Ready for AI agents', body: 'Copy any comment as a prompt for Claude, Cursor or ChatGPT.', art: <AgentsArt /> },
];

const REASONS: { icon: LucideIcon; title: string; body: string }[] = [
    {
        icon: Server,
        title: 'Your servers, your data',
        body: 'CanvasCue is self-hosted. Comments, screenshots and approval history stay in your own database and storage.',
    },
    {
        icon: UserRoundCheck,
        title: 'Clients don’t need an account',
        body: 'Guests open the link, type their name and start commenting. Add a password or expiry date if you need one.',
    },
    {
        icon: Pin,
        title: 'Comments never get lost',
        body: 'Each pin remembers the element, nearby text, position and page. If the page changes, the comment stays in the sidebar.',
    },
    {
        icon: ShieldCheck,
        title: 'Safe by default',
        body: 'Every URL is checked before it loads, private networks are blocked, and share links are stored only as hashes.',
    },
    {
        icon: History,
        title: 'Every round on record',
        body: 'Versions, statuses and approvals are kept, so you can show exactly what was agreed and when.',
    },
    {
        icon: Zap,
        title: 'Works in real time',
        body: 'New comments, replies and status changes appear for everyone on the canvas as they happen.',
    },
];

const H2 = 'text-[24px] leading-[1.25] font-normal tracking-[-0.72px] text-[#222] text-balance min-[480px]:text-[28px] md:text-[38px] lg:text-[45px]';
const CARD_TITLE = 'text-[24px] leading-none font-normal text-[#222] min-[480px]:text-[28px] md:text-[30px] xl:text-[35px]';
const COPY = 'text-[18px] leading-[1.5] text-[#222] md:text-[21px]';

export default function Welcome() {
    const { auth } = usePage<SharedData>().props;
    const primaryHref = auth.user ? route('dashboard') : route('register');
    const primaryLabel = auth.user ? 'Open dashboard' : 'Create a workspace';

    return (
        <>
            <Head title="Visual website feedback" />
            <div style={FONT} className="min-h-screen bg-white text-[14px] leading-5 text-[#111] antialiased">
                {/* Announcement bar */}
                <a href="#features" className="block bg-[#0F766E] px-5 py-2.5 text-center text-[15px] font-medium text-white">
                    New: copy any comment as a prompt for your AI agent.
                    <span className="ml-1.5 whitespace-nowrap underline underline-offset-2">See how it works</span>
                </a>

                <header className="sticky top-0 z-30 bg-white/95 backdrop-blur-md">
                    <Container className="flex items-center justify-between gap-6 pt-[25px] pb-4 max-md:pt-5">
                        <Link href={route('home')} className="flex items-center gap-2 text-[20px] font-semibold tracking-tight text-[#111]">
                            <AppLogoIcon className="size-8 shrink-0" />
                            CanvasCue
                        </Link>
                        <nav aria-label="Sections" className="hidden items-center whitespace-nowrap lg:flex">
                            {NAV.map((item) => (
                                <a
                                    key={item.href}
                                    href={item.href}
                                    className="mx-[11px] rounded px-3 py-1.5 text-base font-medium text-[#111] transition-colors hover:bg-[#f5f5f4] xl:mx-3"
                                >
                                    {item.label}
                                </a>
                            ))}
                        </nav>
                        <div className="flex items-center gap-[15px] whitespace-nowrap">
                            {!auth.user && (
                                <Link
                                    href={route('login')}
                                    className="hidden rounded-[10px] border border-[#98989873] px-[22px] py-2.5 text-base leading-5 font-medium text-[#111] transition-colors hover:bg-[#f5f5f4] sm:inline-block"
                                >
                                    Log in
                                </Link>
                            )}
                            <Link
                                href={primaryHref}
                                className="inline-block rounded-[10px] bg-[#454745] px-4 py-[11px] text-base leading-5 font-medium text-white transition-colors hover:bg-[#2f302f]"
                            >
                                {auth.user ? 'Dashboard' : 'Sign up'}
                            </Link>
                        </div>
                    </Container>
                </header>

                <main>
                    {/* Hero */}
                    <Container
                        as="section"
                        className="grid items-center gap-14 pt-12 pb-16 md:pt-16 lg:grid-cols-[1fr_1.1fr] lg:gap-16 lg:pt-20 lg:pb-24"
                    >
                        <div className="max-lg:mx-auto max-lg:max-w-[600px] max-lg:text-center">
                            <h1 className="mb-[30px] text-[42px] leading-[1.1] font-normal tracking-[-0.8px] min-[480px]:text-[48px] md:text-[54px] lg:text-[clamp(42px,4.5vw,60px)]">
                                Get client approval on your websites without the email chains
                            </h1>
                            <p className="text-[18px] leading-[1.33] md:text-[21px]">
                                Clients click on the page and leave a comment right where it belongs. You get every note in one place, ready to act
                                on.
                            </p>
                            <div className="mt-[30px] flex flex-wrap items-center gap-[15px] max-lg:justify-center">
                                <PrimaryButton href={primaryHref}>{primaryLabel}</PrimaryButton>
                                {!auth.user && <SecondaryButton href={route('login')}>I have an account</SecondaryButton>}
                            </div>
                            <ul className="mt-[30px] flex flex-wrap gap-x-6 gap-y-2 text-[14px] text-[#222222b3] max-lg:justify-center">
                                {['No sign-up for reviewers', 'Runs on your own servers'].map((item) => (
                                    <li key={item} className="flex items-center gap-1.5">
                                        <CheckCircle2 className="size-4" aria-hidden="true" />
                                        {item}
                                    </li>
                                ))}
                            </ul>
                        </div>
                        <HeroMockup />
                    </Container>

                    {/* Works on anything + platforms */}
                    <Section tone="grey">
                        <div className="text-center">
                            <h2 className={cn(H2, 'leading-[1.07]')}>Review websites, files and designs in one place</h2>
                            <p className="mx-auto mt-5 max-w-[550px] text-[18px] leading-[1.25] text-[#111] md:text-[20px] lg:text-[21px]">
                                Landing pages, staging builds, social posts, PDFs, email campaigns and static sites.
                            </p>
                        </div>
                        <ul className="-mx-[30px] mt-10 flex snap-x scroll-px-[30px] gap-6 overflow-x-auto px-[30px] pb-3 lg:mx-0 lg:mt-14 lg:grid lg:grid-cols-6 lg:overflow-visible lg:px-0">
                            {USE_CASES.map((useCase) => (
                                <li key={useCase.kind} className="w-44 shrink-0 snap-start lg:w-auto">
                                    <UseCaseCard kind={useCase.kind} />
                                    <p className="mt-3 text-[16px] leading-[1.7] font-medium text-[#504b46] xl:text-[18px]">{useCase.label}</p>
                                </li>
                            ))}
                        </ul>

                        <div className="mt-20 grid items-center gap-10 lg:mt-24 lg:grid-cols-2 lg:gap-16">
                            <div className="max-lg:text-center">
                                <h2 className={cn(H2, 'leading-[1.07] lg:max-w-[420px]')}>Built for agencies and marketing teams</h2>
                                <p className="mt-5 text-[18px] leading-[1.33] text-[#111] max-lg:mx-auto max-lg:max-w-[500px] md:text-[21px] lg:max-w-[420px]">
                                    Most public and staging sites load straight into the review, whatever they were built with.
                                </p>
                            </div>
                            <ul className="grid grid-cols-2 gap-5 sm:grid-cols-3">
                                {PLATFORMS.map((name) => (
                                    <li
                                        key={name}
                                        className="grid h-20 place-items-center rounded-[15px] bg-white text-lg font-semibold tracking-tight text-[#504b46] md:text-xl"
                                    >
                                        {name}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </Section>

                    {/* Product preview + Problem */}
                    <Section>
                        <Narrow>
                            <ProductPreview />
                        </Narrow>

                        <div className="mt-20 lg:mt-28">
                            <SectionHeading pill="Problem" title="Collecting and sorting feedback eats the time you should spend on the work." />
                        </div>

                        <Narrow className="mt-12 grid gap-[30px] md:grid-cols-2 md:gap-[45px] lg:mt-[70px] lg:gap-[60px]">
                            <div>
                                <BeforeMockup />
                                <p className={cn(COPY, 'mt-[35px] leading-[1.33]')}>
                                    Screenshots, chat messages and vague emails lead to rework and missed changes. With CanvasCue, feedback is clear,
                                    direct and organised.
                                </p>
                            </div>
                            <div>
                                <div className="rounded-[10px] bg-[#f5f5f4]">
                                    <AfterMockup />
                                </div>
                                <p className="mt-[35px] text-[24px] leading-none text-[#222] min-[480px]:text-[26px] xl:text-[33px] 2xl:text-[35px]">
                                    Everything in one place.
                                </p>
                                <p className={cn(COPY, 'mt-5 leading-[1.25] md:leading-[1.52]')}>
                                    Keep every comment, revision and approval on one canvas.
                                </p>
                            </div>
                        </Narrow>
                    </Section>

                    {/* How it works */}
                    <Section id="how-it-works" className="pt-0 md:pt-0 lg:pt-0">
                        <SectionHeading pill="How it works" title="Send one link, and the feedback comes to you." />

                        <Narrow className="mt-12 grid gap-10 md:grid-cols-2 lg:mt-20">
                            <div className="flex flex-col rounded-[9px] bg-[#f5f5f4] px-[10%] pt-[60px] pb-12 md:px-[50px] xl:px-[70px]">
                                <div className="grid h-52 place-items-center">
                                    <ShareDialogMockup />
                                </div>
                                <h3 className={cn(CARD_TITLE, 'mt-[45px] lg:max-w-[260px]')}>As simple as sharing a link</h3>
                                <p className={cn(COPY, 'mt-5')}>Share a link and start collaborating straight away. The most popular uses:</p>
                                <ul className="mt-[30px] space-y-5">
                                    <UseRow icon={Globe} title="Share a live website" body="Collect feedback on your live or staging site." />
                                    <UseRow icon={Images} title="Upload images" body="Social posts, screenshots, brand boards and more." />
                                    <UseRow icon={FilePlus2} title="Mark up PDFs" body="Proposals, decks and print proofs, pinned to the page." />
                                </ul>
                            </div>
                            <div className="flex flex-col rounded-[9px] bg-[#f5f5f4] px-[10%] pt-[60px] pb-12 md:px-[50px] xl:px-[70px]">
                                <div className="h-52">
                                    <CommentBubbleMockup />
                                </div>
                                <h3 className={cn(CARD_TITLE, 'mt-[45px] lg:max-w-[300px]')}>Make feedback visual and clear</h3>
                                <p className={cn(COPY, 'mt-5')}>Skip the back-and-forth. Mark up pages with clear in-line comments.</p>
                                <p className={cn(COPY, 'mt-[30px] leading-[1.33]')}>
                                    Each comment records the page, browser and screen size, so there’s no guessing what they saw.
                                </p>
                                <div className="mt-auto pt-10">
                                    <PrimaryButton href={primaryHref}>{primaryLabel}</PrimaryButton>
                                </div>
                            </div>
                        </Narrow>

                        <Narrow className="mt-[26px] grid gap-[26px] sm:grid-cols-3">
                            <SmallCard title="Unlimited guests" body="Invite as many colleagues and clients as you like." art={<GuestsArt />} />
                            <SmallCard title="No login needed" body="Just open the canvas and start sharing feedback." art={<LinkArt />} />
                            <SmallCard
                                title="Supports many people"
                                body="See real-time updates, comments and private team-only notes."
                                art={<MultiUserArt />}
                            />
                        </Narrow>
                    </Section>

                    {/* Features */}
                    <Section id="features">
                        <SectionHeading title="6 ways CanvasCue makes approvals easier" narrow />
                        <Narrow as="ul" className="mt-12 grid gap-5 md:grid-cols-2 md:gap-10 lg:mt-20">
                            {FEATURES.map((feature) => (
                                <li key={feature.title} className="flex min-h-[390px] flex-col rounded-lg bg-[#f5f5f4] md:min-h-[540px]">
                                    <div className="grid flex-1 place-items-center px-8 pt-10">{feature.art}</div>
                                    <div className="mx-[10%] mb-[50px] flex min-h-[155px] flex-col justify-end md:mx-[50px]">
                                        <h3 className={CARD_TITLE}>{feature.title}</h3>
                                        <p className={cn(COPY, 'mt-5 max-w-[400px]')}>{feature.body}</p>
                                    </div>
                                </li>
                            ))}
                        </Narrow>
                    </Section>

                    {/* Integrations + inbox zero */}
                    <Section id="integrations" className="pt-0 md:pt-0 lg:pt-0">
                        <Narrow className="grid items-center gap-12 md:grid-cols-2 lg:gap-20">
                            <div className="grid min-h-72 place-items-center">
                                <IntegrationsArt />
                            </div>
                            <SplitCopy
                                title="Turn comments into tasks with your project tool"
                                body="Connect CanvasCue to your workflow with webhooks, Zapier or Make, export to CSV or PDF, or hand comments to an AI agent."
                                href={primaryHref}
                            />
                        </Narrow>

                        <Narrow className="mt-20 grid items-center gap-12 md:grid-cols-2 lg:mt-28 lg:gap-20">
                            <SplitCopy
                                title="Resolve comments until you reach “inbox zero”"
                                body="Resolve, review and finalise feedback with zero confusion."
                                href={primaryHref}
                            />
                            <div className="grid min-h-72 place-items-center">
                                <InboxZeroArt />
                            </div>
                        </Narrow>
                    </Section>

                    {/* Why CanvasCue (in place of a testimonial wall) */}
                    <Section id="why" tone="grey">
                        <SectionHeading title="Why teams choose CanvasCue" />
                        <ul className="mt-12 grid gap-5 sm:grid-cols-2 lg:mt-16 lg:grid-cols-3 lg:gap-6">
                            {REASONS.map((reason) => (
                                <li key={reason.title} className="rounded-[15px] border border-[#e7e5e4] bg-white p-7">
                                    <span className="grid size-10 place-items-center rounded-lg bg-[#ecfdf5] text-[#0F766E]">
                                        <reason.icon className="size-5" aria-hidden="true" />
                                    </span>
                                    <h3 className="mt-5 text-[18px] leading-6 font-semibold text-[#222]">{reason.title}</h3>
                                    <p className="mt-2 text-[16px] leading-6 text-[#222222b3]">{reason.body}</p>
                                </li>
                            ))}
                        </ul>
                    </Section>

                    {/* Final CTA */}
                    <Section>
                        <Narrow>
                            <FinalShareMockup />
                        </Narrow>
                        <div className="mt-16 lg:mt-24">
                            <SectionHeading title="You’re two clicks away from feedback on your projects" />
                        </div>
                        <Narrow as="ul" className="mx-auto mt-12 grid max-w-[800px] gap-6 text-center sm:grid-cols-3 sm:gap-10">
                            {[
                                'No login needed. Start collaborating instantly.',
                                'No training or demo calls needed for your team.',
                                'Works on websites, images, PDFs and more.',
                            ].map((item) => (
                                <li
                                    key={item}
                                    className="mx-auto max-w-[250px] text-[16px] leading-[1.1] text-[#222] min-[480px]:text-[18px] md:max-w-none md:text-[21px]"
                                >
                                    {item}
                                </li>
                            ))}
                        </Narrow>
                        <div className="mt-12 flex flex-wrap justify-center gap-[15px]">
                            <PrimaryButton href={primaryHref}>{primaryLabel}</PrimaryButton>
                            {!auth.user && <SecondaryButton href={route('login')}>Log in</SecondaryButton>}
                        </div>
                    </Section>
                </main>

                <footer className="mt-10 border-t border-[#ecebea] bg-[#fafaf9]">
                    <Container className="pt-14 pb-8 md:pt-16">
                        <div className="grid grid-cols-2 gap-x-6 gap-y-10 sm:grid-cols-3 lg:grid-cols-[minmax(0,1.6fr)_repeat(3,minmax(0,1fr))] lg:gap-x-10">
                            <div className="col-span-2 sm:col-span-3 lg:col-span-1">
                                <a href="/" className="inline-flex items-center gap-2 text-[17px] font-semibold tracking-tight text-[#111]">
                                    <AppLogoIcon className="size-7 shrink-0" />
                                    CanvasCue
                                </a>
                                <p className="mt-4 max-w-[280px] text-[14px] leading-6 text-[#6b6661]">
                                    Making client feedback simpler. Pin comments on live websites, images, PDFs and emails.
                                </p>
                            </div>
                            <FooterColumn title="Product" links={NAV} />
                            <FooterColumn
                                title="Use cases"
                                links={[
                                    { href: '#how-it-works', label: 'Website feedback' },
                                    { href: '#how-it-works', label: 'Image feedback' },
                                    { href: '#how-it-works', label: 'PDF feedback' },
                                    { href: '#how-it-works', label: 'Email feedback' },
                                ]}
                            />
                            <FooterColumn
                                title="Account"
                                links={
                                    auth.user
                                        ? [{ href: route('dashboard'), label: 'Dashboard' }]
                                        : [
                                              { href: route('login'), label: 'Log in' },
                                              { href: route('register'), label: 'Sign up' },
                                          ]
                                }
                            />
                        </div>
                        <div className="mt-12 flex flex-col-reverse gap-3 border-t border-[#ecebea] pt-6 text-[13px] text-[#6b6661] sm:flex-row sm:items-center sm:justify-between">
                            <p>© {new Date().getFullYear()} CanvasCue</p>
                            <a href="#top" className="w-fit transition-colors hover:text-[#111]">
                                Back to top ↑
                            </a>
                        </div>
                    </Container>
                </footer>
            </div>
        </>
    );
}

/** Page container: up to 1400px wide with 30px (phone) to 70px (desktop) side margins. */
function Container({ as: Tag = 'div', className, children }: { as?: ElementType; className?: string; children: ReactNode }) {
    return <Tag className={cn('mx-auto w-full max-w-[1540px] px-[30px] lg:px-[70px]', className)}>{children}</Tag>;
}

/** Inner content block: 80% of the container on desktop (Pastel's 10% side margins), capped at 1080px. */
function Narrow({ as: Tag = 'div', className, children }: { as?: ElementType; className?: string; children: ReactNode }) {
    return <Tag className={cn('mx-auto w-full max-w-[1080px] lg:w-4/5', className)}>{children}</Tag>;
}

function Section({ id, tone = 'white', className, children }: { id?: string; tone?: 'white' | 'grey'; className?: string; children: ReactNode }) {
    return (
        <section id={id} className={cn('scroll-mt-20', tone === 'grey' && 'bg-[#f5f5f4]')}>
            <Container className={cn('py-[60px] md:py-20 lg:py-[100px]', className)}>{children}</Container>
        </section>
    );
}

function SectionHeading({ pill, title, narrow = false }: { pill?: string; title: string; narrow?: boolean }) {
    return (
        <div className="flex flex-col items-center text-center">
            {pill && <Pill>{pill}</Pill>}
            <h2 className={cn(H2, 'mx-auto max-w-[900px]', pill && 'mt-[30px]', narrow && 'max-w-[520px]')}>{title}</h2>
        </div>
    );
}

function SplitCopy({ title, body, href }: { title: string; body: string; href: string }) {
    return (
        <div className="max-md:text-center">
            <h2 className={cn(CARD_TITLE, 'mb-5 max-md:mx-auto md:max-w-[420px]')}>{title}</h2>
            <p className={cn(COPY, 'mb-5 max-md:mx-auto md:max-w-[420px]')}>{body}</p>
            <PrimaryButton href={href}>Get started now</PrimaryButton>
        </div>
    );
}

function PrimaryButton({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Link
            href={href}
            className="inline-block rounded-[10px] bg-[#0F766E] px-[22px] py-[11px] text-center text-base leading-6 font-medium text-white transition-colors hover:bg-[#115E59] focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:ring-offset-2 focus-visible:outline-none"
        >
            {children}
        </Link>
    );
}

function SecondaryButton({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Link
            href={href}
            className="inline-block rounded-[10px] border border-[#d7d3d1] bg-transparent px-[22px] py-[11px] text-center text-base leading-6 font-medium text-[#45403c] transition-colors hover:bg-[#f5f5f4] focus-visible:ring-2 focus-visible:ring-[#0F766E] focus-visible:ring-offset-2 focus-visible:outline-none"
        >
            {children}
        </Link>
    );
}

function Pill({ children }: { children: ReactNode }) {
    return <span className="inline-block rounded-[120px] bg-[#f4f4f4] px-[18px] py-[7px] text-base text-[#505050]">{children}</span>;
}

function UseRow({ icon: Icon, title, body }: { icon: LucideIcon; title: string; body: string }) {
    return (
        <li className="flex items-start gap-[30px] max-md:gap-5">
            <span className="grid size-8 shrink-0 place-items-center rounded-md border border-[#d7d3d1] bg-white">
                <Icon className="size-4" aria-hidden="true" />
            </span>
            <div className="text-[14px] leading-5 text-[#111]">
                <p className="font-semibold">{title}</p>
                <p className="mt-1">{body}</p>
            </div>
        </li>
    );
}

function SmallCard({ title, body, art }: { title: string; body: string; art: ReactNode }) {
    return (
        <div className="rounded-[15px] bg-[#f5f5f4] px-[14%] pt-[14%] pb-[10%] sm:px-[10%] sm:pt-[12%] sm:pb-[8%]">
            <div className="flex h-14 items-center justify-center">{art}</div>
            <p className="mt-8 mb-[7px] text-[14px] leading-5 font-medium text-[#111]">{title}</p>
            <p className="text-[14px] leading-5 text-[#222222b3]">{body}</p>
        </div>
    );
}

function FooterColumn({ title, links }: { title: string; links: { href: string; label: string }[] }) {
    return (
        <nav aria-label={title}>
            <h3 className="text-[13px] font-semibold text-[#111]">{title}</h3>
            <ul className="mt-4 space-y-3 text-[14px] leading-5">
                {links.map((link) => (
                    <li key={link.label}>
                        <a href={link.href} className="text-[#6b6661] transition-colors hover:text-[#111]">
                            {link.label}
                        </a>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
