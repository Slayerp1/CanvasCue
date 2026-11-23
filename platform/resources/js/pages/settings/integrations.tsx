import { AppSidebarShell } from '@/components/app-sidebar-shell';
import { WebhooksSection, type WebhookItem } from '@/components/settings/webhooks-section';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import SettingsLayout from '@/layouts/settings/layout';
import { Head, Link, router } from '@inertiajs/react';
import {
    Asterisk,
    Bot,
    Check,
    ChevronDown,
    CircleHelp,
    Copy,
    Globe,
    Info,
    KeyRound,
    LayoutGrid,
    MousePointer2,
    Plug,
    Puzzle,
    SquareTerminal,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';

interface AccessToken {
    id: string;
    label: string;
    canWrite: boolean;
    use?: TokenUse;
    createdAt: string | null;
    lastUsedAt: string | null;
    expiresAt: string | null;
}

type Setup = 'claude-ai' | 'claude-code' | 'claude-desktop' | 'cursor' | 'codex' | 'other';
type TokenUse = 'api' | 'mcp' | 'cli';

const TOKEN_USES: Record<TokenUse, string> = { api: 'API', mcp: 'MCP server', cli: 'CLI' };
const EXPIRY_OPTIONS: Array<[number, string]> = [
    [7, '7 days'],
    [30, '30 days'],
    [60, '60 days'],
    [90, '90 days'],
    [180, '6 months'],
    [365, '1 year'],
];

const MCP_PATH = '/path/to/CanvasCue/services/mcp/canvascue-mcp.mjs';

/** Agents CanvasCue's MCP server and CLI work with. Claude has three apps, like Pastel's menu. */
const AGENTS: Array<{ id: string; name: string; icon: LucideIcon; tint: string; setups: Array<{ id: Setup; name: string }> }> = [
    {
        id: 'claude',
        name: 'Claude',
        icon: Asterisk,
        tint: 'bg-orange-50 text-orange-600',
        setups: [
            { id: 'claude-ai', name: 'Claude.ai' },
            { id: 'claude-desktop', name: 'Claude Desktop' },
            { id: 'claude-code', name: 'Claude Code' },
        ],
    },
    { id: 'codex', name: 'ChatGPT / Codex', icon: Bot, tint: 'bg-gray-100 text-gray-800', setups: [{ id: 'codex', name: 'ChatGPT / Codex' }] },
    { id: 'cursor', name: 'Cursor', icon: MousePointer2, tint: 'bg-gray-100 text-gray-800', setups: [{ id: 'cursor', name: 'Cursor' }] },
    { id: 'other', name: 'Other agent', icon: Globe, tint: 'bg-gray-100 text-gray-700', setups: [{ id: 'other', name: 'Other agent' }] },
];

const SETUP_NAME: Record<Setup, string> = {
    'claude-ai': 'Claude.ai',
    'claude-code': 'Claude Code',
    'claude-desktop': 'Claude Desktop',
    cursor: 'Cursor',
    codex: 'ChatGPT / Codex',
    other: 'your agent',
};

/** Where each agent's MCP settings go (the MCP tab). */
const SETUP_HINT: Record<Setup, ReactNode> = {
    'claude-ai': null,
    'claude-code': 'Run this in your terminal:',
    'claude-desktop': (
        <>
            In Claude Desktop go to <b>Settings → Developer → Edit Config</b>, paste this into <b>claude_desktop_config.json</b>, then restart Claude
            Desktop:
        </>
    ),
    cursor: (
        <>
            Go to <b>Cursor Settings → MCP</b>, click <b>Add new MCP server</b>, and paste this into <b>mcp.json</b>:
        </>
    ),
    codex: (
        <>
            Paste this into <b>~/.codex/config.toml</b>:
        </>
    ),
    other: 'Any agent that supports MCP over stdio can use these settings:',
};

const SETUP_ICON: Record<Setup, LucideIcon> = {
    'claude-ai': Globe,
    'claude-desktop': LayoutGrid,
    'claude-code': SquareTerminal,
    cursor: MousePointer2,
    codex: Bot,
    other: Globe,
};

const HELP_URL = 'https://github.com/chetan3460/CanvasCue/blob/main/services/mcp/README.md';
const TOKEN_PLACEHOLDER = '<your token here>';

function snippet(setup: Setup, appUrl: string, token: string): string {
    const json = { mcpServers: { canvascue: { command: 'node', args: [MCP_PATH], env: { CANVASCUE_URL: appUrl, CANVASCUE_TOKEN: token } } } };
    switch (setup) {
        case 'claude-code':
            return `claude mcp add canvascue \\\n  --env 'CANVASCUE_URL=${appUrl}' \\\n  --env 'CANVASCUE_TOKEN=${token}' \\\n  -- node '${MCP_PATH}'`;
        case 'claude-desktop':
        case 'cursor':
            return JSON.stringify(json, null, 2);
        case 'codex':
            return `[mcp_servers.canvascue]\ncommand = "node"\nargs = ["${MCP_PATH}"]\nenv = { CANVASCUE_URL = "${appUrl}", CANVASCUE_TOKEN = "${token}" }`;
        case 'claude-ai':
            return '';
        default:
            return `Command: node ${MCP_PATH}\nEnvironment:\n  CANVASCUE_URL=${appUrl}\n  CANVASCUE_TOKEN=${token}`;
    }
}

function csrfToken() {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

function formatDate(value: string | null) {
    return value ? new Date(value).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) : 'Never';
}

async function request(url: string, method: 'POST' | 'DELETE', body?: unknown) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || 'Something went wrong. Try again.');
    return data;
}

function CopyButton({ text, label }: { text: string; label: string }) {
    const [copied, setCopied] = useState(false);
    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            aria-label={label}
            onClick={() =>
                navigator.clipboard?.writeText(text).then(() => {
                    setCopied(true);
                    window.setTimeout(() => setCopied(false), 2000);
                })
            }
        >
            {copied ? <Check className="size-4" /> : <Copy className="size-4" />}
        </Button>
    );
}

/** One settings section: title and description on the left, its contents on the right (like Pastel). */
function SettingsRow({ id, title, description, children }: { id: string; title: string; description: ReactNode; children: ReactNode }) {
    return (
        <section
            aria-labelledby={id}
            className="grid gap-6 border-t border-[#e7e5e2] py-8 first-of-type:border-t-0 first-of-type:pt-0 md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] md:gap-10"
        >
            <div>
                <h2 id={id} className="text-[14px] font-medium text-[#242424]">
                    {title}
                </h2>
                <div className="mt-0.5 text-[14px] leading-relaxed text-[#6b6661]">{description}</div>
            </div>
            <div className="min-w-0">{children}</div>
        </section>
    );
}

function Step({ number, children }: { number: number; children: ReactNode }) {
    return (
        <li className="flex min-w-0 gap-3">
            <span className="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-[#f3f2f0] text-[11px] font-semibold text-[#6b6661]">
                {number}
            </span>
            <div className="min-w-0 flex-1 text-[14px] text-[#3f3b37]">{children}</div>
        </li>
    );
}

function CodeBlock({ text, label, testId }: { text: string; label: string; testId?: string }) {
    return (
        <div className="relative mt-2 min-w-0">
            <pre
                data-testid={testId}
                className="overflow-x-auto rounded-lg border border-[#e7e5e2] bg-[#faf9f8] p-3 pr-14 font-mono text-[12px] leading-relaxed break-all whitespace-pre-wrap text-[#242424]"
            >
                {text}
            </pre>
            <div className="absolute top-2 right-2">
                <CopyButton text={text} label={label} />
            </div>
        </div>
    );
}

/** The note and switch at the bottom of every Connect dialog, like Pastel's. */
function TokenFooter({ withToken, onWithTokenChange }: { withToken: boolean; onWithTokenChange: (value: boolean) => void }) {
    return (
        <div className="mt-1 grid gap-3">
            <p className="flex items-center gap-2 rounded-lg bg-blue-50 px-3 py-2 text-[13px] text-blue-800">
                <Info className="size-4 shrink-0" aria-hidden="true" />
                Personal access tokens can authorize your agent automatically.
            </p>
            <div className="flex items-center justify-between gap-3">
                <label className="flex cursor-pointer items-center gap-2 text-[13px] text-[#3f3b37]">
                    <Switch checked={withToken} onCheckedChange={onWithTokenChange} aria-label="With personal access token" />
                    With personal access token
                </label>
                <a href={HELP_URL} target="_blank" rel="noreferrer" className="flex items-center gap-1 text-[13px] text-[#0F766E] hover:underline">
                    <CircleHelp className="size-4" aria-hidden="true" /> Help
                </a>
            </div>
        </div>
    );
}

/** One-click token for an agent: shown once, then filled into the setup. */
function CreateTokenStep({ name, token, onToken }: { name: string; token: string | null; onToken: (token: string) => void }) {
    const [write, setWrite] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    async function create() {
        setBusy(true);
        setError(null);
        try {
            const data = await request(route('integrations.tokens.store'), 'POST', { label: name, write, use: 'mcp', expires_in_days: 90 });
            onToken(data.token);
            router.reload({ only: ['tokens'] });
        } catch (exception) {
            setError((exception as Error).message);
        } finally {
            setBusy(false);
        }
    }

    return (
        <>
            <p>Create a personal access token for {name}. It is shown once and filled in below.</p>
            {token ? (
                <div role="status" className="mt-2 flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 p-2">
                    <code data-testid="new-token" className="flex-1 truncate font-mono text-[12px] text-amber-950">
                        {token}
                    </code>
                    <CopyButton text={token} label="Copy access token" />
                </div>
            ) : (
                <div className="mt-2 flex flex-wrap items-center gap-3">
                    <Button type="button" size="sm" onClick={create} disabled={busy} className="bg-[#0F766E] hover:bg-[#115E59]">
                        <KeyRound className="size-4" /> Create token
                    </Button>
                    <label className="flex items-center gap-2 text-[13px] text-[#6b6661]">
                        <input
                            type="checkbox"
                            checked={write}
                            onChange={(event) => setWrite(event.target.checked)}
                            className="size-4 accent-[#0F766E]"
                        />
                        Allow replying and resolving
                    </label>
                </div>
            )}
            {error && (
                <p role="alert" className="mt-2 text-[13px] text-red-600">
                    {error}
                </p>
            )}
        </>
    );
}

/**
 * "Connect" for one agent, laid out like Pastel's: a CLI tab (recommended) and an MCP tab with numbered
 * steps, and a "With personal access token" switch that adds a one-click token to the steps.
 */
function ConnectAgentDialog({
    setup,
    appUrl,
    onClose,
    onSwitch,
}: {
    setup: Setup | null;
    appUrl: string;
    onClose: () => void;
    onSwitch: (setup: Setup) => void;
}) {
    const [token, setToken] = useState<string | null>(null);
    const [withToken, setWithToken] = useState(false);
    const [tab, setTab] = useState<'cli' | 'mcp'>('cli');

    useEffect(() => {
        // Each time the dialog opens it starts fresh; a token is only ever shown once.
        setToken(null);
        setWithToken(false);
        setTab('cli');
    }, [setup]);

    const name = setup ? SETUP_NAME[setup] : '';
    const shownToken = token ?? TOKEN_PLACEHOLDER;
    const tokenStep = (number: number) =>
        withToken ? (
            <Step number={number}>
                <CreateTokenStep name={name} token={token} onToken={setToken} />
            </Step>
        ) : (
            <Step number={number}>
                Have a personal access token ready (see <b>Access tokens</b> below), or turn on <b>With personal access token</b> to create one here.
            </Step>
        );

    function cliSteps() {
        return (
            <ol className="grid min-w-0 gap-4">
                <Step number={1}>
                    Open your terminal. Make sure you have{' '}
                    <a href="https://nodejs.org" target="_blank" rel="noreferrer" className="text-[#0F766E] hover:underline">
                        Node.js
                    </a>{' '}
                    18 or newer installed.
                </Step>
                {tokenStep(2)}
                <Step number={3}>
                    Set these environment variables:
                    <CodeBlock text={`export CANVASCUE_URL=${appUrl}\nexport CANVASCUE_TOKEN=${shownToken}`} label="Copy environment variables" />
                </Step>
                <Step number={4}>
                    Check it works. Replace <code className="rounded bg-[#f3f2f0] px-1">/path/to/CanvasCue</code> with where this repository lives:
                    <CodeBlock text={`node ${MCP_PATH} list-canvases`} label="Copy command" testId="agent-cli" />
                </Step>
                <Step number={5}>
                    <span className="font-medium">Try it:</span> paste a canvas link and tell {name} to fix the open comments using this command line.
                </Step>
            </ol>
        );
    }

    function mcpSteps(current: Setup) {
        return (
            <ol className="grid min-w-0 gap-4">
                {tokenStep(1)}
                <Step number={2}>
                    {SETUP_HINT[current]}
                    <CodeBlock text={snippet(current, appUrl, shownToken)} label="Copy setup" testId="agent-config" />
                    <p className="mt-2 text-[12px] text-[#6b6661]">
                        Replace <code className="rounded bg-[#f3f2f0] px-1">/path/to/CanvasCue</code> with where this repository lives (Node.js 18 or
                        newer).
                    </p>
                </Step>
                <Step number={3}>
                    <span className="font-medium">Try it:</span> paste a canvas link and tell {name} to fix the open comments.
                </Step>
            </ol>
        );
    }

    const tabClass =
        'flex-1 gap-1.5 rounded-none border-b-2 border-transparent pb-2 text-[13px] text-[#6b6661] shadow-none data-[state=active]:border-[#0F766E] data-[state=active]:bg-transparent data-[state=active]:text-[#0F766E] data-[state=active]:shadow-none';

    return (
        <Dialog open={setup !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                className="max-h-[90vh] overflow-y-auto sm:max-w-[560px] [&>*]:min-w-0"
                onOpenAutoFocus={(event) => event.preventDefault()}
            >
                <DialogTitle className="text-[16px] font-medium">
                    {setup === 'claude-ai' ? (
                        <span className="flex items-center gap-1.5">
                            Connect Claude.ai via <Plug className="size-4" aria-hidden="true" /> MCP
                        </span>
                    ) : (
                        `Connect ${name}`
                    )}
                </DialogTitle>
                <DialogDescription className="sr-only">Steps to let {name} read and resolve CanvasCue feedback.</DialogDescription>

                {setup === 'claude-ai' ? (
                    <ol className="mt-2 grid min-w-0 gap-4">
                        <Step number={1}>
                            Claude.ai can only add MCP servers that are on the internet. CanvasCue's MCP server runs on your own computer, so
                            Claude.ai can't reach it yet.
                        </Step>
                        <Step number={2}>
                            Use Claude Desktop or Claude Code instead. They run the same server locally:
                            <div className="mt-2 flex flex-wrap gap-2">
                                <Button type="button" variant="outline" size="sm" onClick={() => onSwitch('claude-desktop')}>
                                    Connect Claude Desktop
                                </Button>
                                <Button type="button" variant="outline" size="sm" onClick={() => onSwitch('claude-code')}>
                                    Connect Claude Code
                                </Button>
                            </div>
                        </Step>
                    </ol>
                ) : (
                    setup && (
                        <Tabs value={tab} onValueChange={(value) => setTab(value as 'cli' | 'mcp')} className="mt-1 min-w-0">
                            <TabsList className="mb-4 flex h-auto w-full rounded-none border-b border-[#e7e5e2] bg-transparent p-0">
                                <TabsTrigger value="cli" className={tabClass}>
                                    <SquareTerminal className="size-4" aria-hidden="true" /> CLI (Recommended)
                                </TabsTrigger>
                                <TabsTrigger value="mcp" className={tabClass}>
                                    <Plug className="size-4" aria-hidden="true" /> MCP
                                </TabsTrigger>
                            </TabsList>
                            <TabsContent value="cli" className="mt-0">
                                {cliSteps()}
                            </TabsContent>
                            <TabsContent value="mcp" className="mt-0">
                                {mcpSteps(setup)}
                            </TabsContent>
                        </Tabs>
                    )
                )}

                {setup !== 'claude-ai' && <TokenFooter withToken={withToken} onWithTokenChange={setWithToken} />}
            </DialogContent>
        </Dialog>
    );
}

/** "Create personal access token", laid out like Pastel's: Name, Access, Expires in, Create token / Cancel. */
function NewTokenDialog({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
    const [label, setLabel] = useState('');
    const [access, setAccess] = useState<'' | 'read' | 'write'>('');
    const [tokenUse, setTokenUse] = useState<TokenUse>('mcp');
    const [expiresInDays, setExpiresInDays] = useState<number | ''>('');
    const [token, setToken] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        if (open) {
            setLabel('');
            setAccess('');
            setTokenUse('mcp');
            setExpiresInDays('');
            setToken(null);
            setError(null);
        }
    }, [open]);

    async function create(event: React.FormEvent) {
        event.preventDefault();
        if (!label.trim() || !access || !expiresInDays) {
            setError('Fill in the name, access and expiry.');
            return;
        }
        setBusy(true);
        setError(null);
        try {
            const data = await request(route('integrations.tokens.store'), 'POST', {
                label: label.trim(),
                write: access === 'write',
                use: tokenUse,
                expires_in_days: expiresInDays,
            });
            setToken(data.token);
            router.reload({ only: ['tokens'] });
        } catch (exception) {
            setError((exception as Error).message);
        } finally {
            setBusy(false);
        }
    }

    const field = 'h-9 w-full rounded-md border border-[#c9c5c0] bg-white px-2.5 text-[14px] font-normal';
    const labelClass = 'grid gap-1.5 text-[13px] font-medium text-[#242424]';

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-[440px]">
                <div className="border-b border-[#e7e5e2] bg-[#faf9f8] px-5 py-3.5">
                    <DialogTitle className="text-[15px] font-medium">Create personal access token</DialogTitle>
                    <DialogDescription className="sr-only">Lets the CanvasCue API, MCP server or CLI act as you.</DialogDescription>
                </div>
                {token ? (
                    <div className="grid gap-4 p-5">
                        <div role="status" className="grid gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-[13px] text-amber-950">
                            <p className="font-medium">Copy this token now. You won't be able to see it again.</p>
                            <div className="flex items-center gap-2">
                                <code data-testid="new-token" className="flex-1 truncate rounded bg-white px-2 py-1.5 font-mono text-[12px]">
                                    {token}
                                </code>
                                <CopyButton text={token} label="Copy access token" />
                            </div>
                        </div>
                        <div>
                            <Button type="button" onClick={() => onOpenChange(false)} className="bg-[#0F766E] hover:bg-[#115E59]">
                                Done
                            </Button>
                        </div>
                    </div>
                ) : (
                    <form onSubmit={create} className="grid gap-4 p-5">
                        <label className={labelClass}>
                            Name
                            <input
                                value={label}
                                maxLength={60}
                                placeholder="e.g. GitHub Actions"
                                onChange={(event) => setLabel(event.target.value)}
                                className={field}
                            />
                        </label>
                        <label className={labelClass}>
                            Access
                            <select
                                value={access}
                                onChange={(event) => setAccess(event.target.value as 'read' | 'write')}
                                data-testid="token-access"
                                className={field}
                            >
                                <option value="" disabled>
                                    Select access
                                </option>
                                <option value="read">Read only</option>
                                <option value="write">Read and write (reply and change status)</option>
                            </select>
                        </label>
                        <label className={labelClass}>
                            Used for
                            <select
                                value={tokenUse}
                                onChange={(event) => setTokenUse(event.target.value as TokenUse)}
                                data-testid="token-use"
                                className={field}
                            >
                                {Object.entries(TOKEN_USES).map(([value, text]) => (
                                    <option key={value} value={value}>
                                        {text}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className={labelClass}>
                            Expires in
                            <select
                                value={expiresInDays}
                                onChange={(event) => setExpiresInDays(Number(event.target.value))}
                                data-testid="token-expiry"
                                className={field}
                            >
                                <option value="" disabled>
                                    Select expiration
                                </option>
                                {EXPIRY_OPTIONS.map(([days, text]) => (
                                    <option key={days} value={days}>
                                        {text}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {error && (
                            <p role="alert" className="text-[13px] text-red-600">
                                {error}
                            </p>
                        )}
                        <div className="flex gap-2">
                            <Button type="submit" disabled={busy} className="bg-[#0F766E] hover:bg-[#115E59]">
                                Create token
                            </Button>
                            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                                Cancel
                            </Button>
                        </div>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}

function IconTile({ icon: Icon, tint }: { icon: LucideIcon; tint: string }) {
    return (
        <span className={`flex size-9 shrink-0 items-center justify-center rounded-lg ${tint}`} aria-hidden="true">
            <Icon className="size-5" strokeWidth={2} />
        </span>
    );
}

export default function Integrations({
    tokens,
    appUrl,
    webhooks,
    webhookEvents,
}: {
    tokens: AccessToken[];
    appUrl: string;
    webhooks: { workspaceId: string; workspaceName: string; items: WebhookItem[] } | null;
    webhookEvents: Record<string, string>;
}) {
    const [setup, setSetup] = useState<Setup | null>(null);
    const [tokenDialogOpen, setTokenDialogOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    async function revoke(id: string) {
        setBusy(true);
        setError(null);
        try {
            await request(route('integrations.tokens.destroy', id), 'DELETE');
            router.reload({ only: ['tokens'] });
        } catch (exception) {
            setError((exception as Error).message);
        } finally {
            setBusy(false);
        }
    }

    const connectClass = 'h-9 border-[#dedbd8] px-4 text-[14px] font-medium';

    return (
        <AppSidebarShell activePage="settings">
            <Head title="Integrations" />
            <SettingsLayout>
                <div className="max-w-[1040px]">
                    <h1 className="mb-8 text-base font-medium tracking-tight text-[#242424]">Integrations settings</h1>

                    <SettingsRow id="agents-heading" title="AI agents" description="Manage your canvases with your favourite AI agent.">
                        <ul className="divide-y divide-[#e7e5e2]">
                            {AGENTS.map((agent) => (
                                <li key={agent.id} className="flex items-center justify-between gap-3 py-3 first:pt-0">
                                    <span className="flex items-center gap-3 text-[14px] font-medium text-[#242424]">
                                        <IconTile icon={agent.icon} tint={agent.tint} />
                                        {agent.name}
                                    </span>
                                    {agent.setups.length > 1 ? (
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button type="button" variant="outline" className={connectClass} aria-label={`Connect ${agent.name}`}>
                                                    Connect <ChevronDown className="size-4 text-[#6b6661]" />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" className="w-48">
                                                {agent.setups.map((option) => (
                                                    <DropdownMenuItem
                                                        key={option.id}
                                                        onClick={() => setSetup(option.id)}
                                                        className="gap-2 text-[14px]"
                                                    >
                                                        {(() => {
                                                            const OptionIcon = SETUP_ICON[option.id];
                                                            return <OptionIcon className="size-4 text-[#6b6661]" />;
                                                        })()}
                                                        {option.name}
                                                    </DropdownMenuItem>
                                                ))}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    ) : (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className={connectClass}
                                            aria-label={`Connect ${agent.name}`}
                                            onClick={() => setSetup(agent.setups[0].id)}
                                        >
                                            Connect
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </SettingsRow>

                    {webhooks && (
                        <SettingsRow
                            id="webhooks-row-heading"
                            title="Webhooks"
                            description={`Send ${webhooks.workspaceName} events (new comments, replies, status changes, approvals) to your own tools, Zapier, Make or Slack workflows.`}
                        >
                            <WebhooksSection
                                workspaceId={webhooks.workspaceId}
                                workspaceName={webhooks.workspaceName}
                                items={webhooks.items}
                                events={webhookEvents}
                                hideHeading
                            />
                        </SettingsRow>
                    )}

                    <SettingsRow
                        id="tokens-heading"
                        title="Access tokens"
                        description="Tokens authorizing use of the CanvasCue API, MCP server or CLI. Make one per use, and choose when it expires."
                    >
                        <div className="flex justify-end">
                            <Button type="button" variant="outline" className={connectClass} onClick={() => setTokenDialogOpen(true)}>
                                <KeyRound className="size-4" /> New personal token
                            </Button>
                        </div>
                        {tokens.length > 0 && (
                            <ul className="mt-4 divide-y divide-[#e7e5e2] rounded-lg border border-[#e7e5e2]">
                                {tokens.map((token) => (
                                    <li key={token.id} className="flex items-center justify-between gap-3 px-3 py-2.5 text-[13px]">
                                        <span className="min-w-0">
                                            <span className="block truncate font-medium text-[#242424]">
                                                {token.label}{' '}
                                                <span className="font-normal text-[#6b6661]">
                                                    · {TOKEN_USES[token.use ?? 'api']} · {token.canWrite ? 'Read and write' : 'Read only'}
                                                </span>
                                            </span>
                                            <span className="text-[#6b6661]">
                                                Created {formatDate(token.createdAt)} · Last used {formatDate(token.lastUsedAt)} · Expires{' '}
                                                {formatDate(token.expiresAt)}
                                            </span>
                                        </span>
                                        <Button type="button" variant="outline" size="sm" disabled={busy} onClick={() => revoke(token.id)}>
                                            Revoke
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {error && (
                            <p role="alert" className="mt-2 text-[13px] text-red-600">
                                {error}
                            </p>
                        )}
                    </SettingsRow>

                    <QuickCreateRow appUrl={appUrl} />

                    <SettingsRow id="extension-heading" title="Browser extension" description="Review pages behind a login from your own browser.">
                        <div className="flex items-center justify-between gap-3">
                            <span className="flex items-center gap-3 text-[14px] font-medium text-[#242424]">
                                <IconTile icon={Puzzle} tint="bg-teal-50 text-[#0F766E]" />
                                CanvasCue for Chrome
                            </span>
                            <Button asChild variant="outline" className={connectClass}>
                                <Link href={route('browser-extension.edit')}>Set up</Link>
                            </Button>
                        </div>
                    </SettingsRow>
                </div>

                <ConnectAgentDialog setup={setup} appUrl={appUrl} onClose={() => setSetup(null)} onSwitch={setSetup} />
                <NewTokenDialog open={tokenDialogOpen} onOpenChange={setTokenDialogOpen} />
            </SettingsLayout>
        </AppSidebarShell>
    );
}

/**
 * "New canvas from this page": a bookmarklet that opens CanvasCue's quick-create page for the current tab.
 * The link only opens a confirmation page; nothing is created until you press Create canvas.
 */
function QuickCreateRow({ appUrl }: { appUrl: string }) {
    const linkRef = useRef<HTMLAnchorElement>(null);
    const bookmarklet = `javascript:(function(){window.open(${JSON.stringify(`${appUrl}/on?url=`)}+encodeURIComponent(location.href),'_blank','noopener')})();`;

    // React refuses javascript: links in JSX, so the bookmarklet address is set on the element directly.
    useEffect(() => {
        linkRef.current?.setAttribute('href', bookmarklet);
    }, [bookmarklet]);

    return (
        <SettingsRow
            id="quick-create-heading"
            title="Quick create"
            description="Start a canvas for any public page in one click. Nothing is created until you confirm."
        >
            <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-3 text-[13px] text-[#3f3b37]">
                <div className="flex flex-wrap items-center gap-3">
                    <a
                        ref={linkRef}
                        data-testid="quick-create-bookmarklet"
                        onClick={(event) => event.preventDefault()}
                        className="inline-flex h-9 cursor-grab items-center rounded-lg border border-[#0F766E] bg-teal-50 px-3 font-medium text-[#0F766E]"
                    >
                        + CanvasCue
                    </a>
                    <span>Drag this to your bookmarks bar, then click it on any page.</span>
                </div>
                <p>
                    Or type <code className="rounded bg-[#f4f3f1] px-1 py-0.5 font-mono text-[12px] break-all">{appUrl}/on/</code> in front of any
                    address, for example{' '}
                    <code className="rounded bg-[#f4f3f1] px-1 py-0.5 font-mono text-[12px] break-all">{appUrl}/on/example.com/pricing</code>.
                </p>
                <div className="flex min-w-0 items-center gap-2">
                    <code className="min-w-0 flex-1 truncate rounded bg-[#f4f3f1] px-2 py-1.5 font-mono text-[12px]">{bookmarklet}</code>
                    <CopyButton text={bookmarklet} label="Copy bookmarklet" />
                </div>
            </div>
        </SettingsRow>
    );
}
