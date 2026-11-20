import { AppSidebarShell } from '@/components/app-sidebar-shell';
import HeadingSmall from '@/components/heading-small';
import { WebhooksSection, type WebhookItem } from '@/components/settings/webhooks-section';
import { Button } from '@/components/ui/button';
import SettingsLayout from '@/layouts/settings/layout';
import { Head, Link, router } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface AccessToken {
    id: string;
    label: string;
    canWrite: boolean;
    use?: TokenUse;
    createdAt: string | null;
    lastUsedAt: string | null;
    expiresAt: string | null;
}

type Agent = 'claude' | 'cursor' | 'codex' | 'other';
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

function csrfToken() {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

function formatDate(value: string | null) {
    return value ? new Date(value).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) : 'Never';
}

function snippet(agent: Agent, appUrl: string, token: string): string {
    switch (agent) {
        case 'claude':
            return `claude mcp add canvascue \\\n  --env 'CANVASCUE_URL=${appUrl}' \\\n  --env 'CANVASCUE_TOKEN=${token}' \\\n  -- node '${MCP_PATH}'`;
        case 'cursor':
            return JSON.stringify(
                { mcpServers: { canvascue: { command: 'node', args: [MCP_PATH], env: { CANVASCUE_URL: appUrl, CANVASCUE_TOKEN: token } } } },
                null,
                2,
            );
        case 'codex':
            return `[mcp_servers.canvascue]\ncommand = "node"\nargs = ["${MCP_PATH}"]\nenv = { CANVASCUE_URL = "${appUrl}", CANVASCUE_TOKEN = "${token}" }`;
        default:
            return `Command: node ${MCP_PATH}\nEnvironment:\n  CANVASCUE_URL=${appUrl}\n  CANVASCUE_TOKEN=${token}`;
    }
}

const AGENT_HINT: Record<Agent, string> = {
    claude: 'Run this in your terminal (Claude Code).',
    cursor: 'Add this to .cursor/mcp.json in your project (or ~/.cursor/mcp.json).',
    codex: 'Add this to ~/.codex/config.toml (ChatGPT / Codex).',
    other: 'Any agent that supports MCP over stdio can use these settings.',
};

function CopyButton({ text, label }: { text: string; label: string }) {
    const [copied, setCopied] = useState(false);
    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            aria-label={label}
            onClick={() => navigator.clipboard?.writeText(text).then(() => setCopied(true))}
        >
            {copied ? <Check className="size-4" /> : <Copy className="size-4" />}
        </Button>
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
    const [agent, setAgent] = useState<Agent>('claude');
    const [label, setLabel] = useState('My AI agent');
    const [write, setWrite] = useState(true);
    const [tokenUse, setTokenUse] = useState<TokenUse>('mcp');
    const [expiresInDays, setExpiresInDays] = useState(90);
    const [newToken, setNewToken] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    async function request(url: string, method: 'POST' | 'DELETE', body?: unknown) {
        setBusy(true);
        setError(null);
        try {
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
        } finally {
            setBusy(false);
        }
    }

    async function createToken() {
        try {
            const data = await request(route('integrations.tokens.store'), 'POST', {
                label: label.trim() || 'AI agent',
                write,
                use: tokenUse,
                expires_in_days: expiresInDays,
            });
            setNewToken(data.token);
            router.reload({ only: ['tokens'] });
        } catch (exception) {
            setError((exception as Error).message);
        }
    }

    async function revoke(id: string) {
        try {
            await request(route('integrations.tokens.destroy', id), 'DELETE');
            router.reload({ only: ['tokens'] });
        } catch (exception) {
            setError((exception as Error).message);
        }
    }

    const config = snippet(agent, appUrl, newToken ?? '<your access token>');

    return (
        <AppSidebarShell activePage="settings">
            <Head title="Integrations" />
            <SettingsLayout>
                <div className="max-w-3xl space-y-10">
                    <section className="space-y-4">
                        <HeadingSmall
                            title="AI agents"
                            description="Let your AI coding agent read open feedback (page, element, screenshot), fix it in your code, then reply and resolve. It only acts when you run it."
                        />
                        <div
                            role="radiogroup"
                            aria-label="Agent"
                            className="inline-flex flex-wrap gap-1 rounded-lg border border-[#e2e0dd] bg-white p-0.5"
                        >
                            {(
                                [
                                    ['claude', 'Claude Code'],
                                    ['cursor', 'Cursor'],
                                    ['codex', 'ChatGPT / Codex'],
                                    ['other', 'Other agent'],
                                ] as const
                            ).map(([value, name]) => (
                                <button
                                    key={value}
                                    type="button"
                                    role="radio"
                                    aria-checked={agent === value}
                                    onClick={() => setAgent(value)}
                                    className={`rounded-md px-3 py-1 text-[13px] font-medium ${agent === value ? 'bg-[#0F766E] text-white' : 'text-[#6b6661] hover:text-[#242424]'}`}
                                >
                                    {name}
                                </button>
                            ))}
                        </div>
                        <ol className="list-decimal space-y-2 pl-5 text-[14px] text-[#3f3b37]">
                            <li>Create an access token below (allow replying and changing status if the agent should resolve comments).</li>
                            <li>
                                {AGENT_HINT[agent]} Replace <code className="rounded bg-[#f3f2f0] px-1">/path/to/CanvasCue</code> with where this
                                repository lives on your machine (Node 18 or newer).
                            </li>
                            <li>
                                Ask your agent, for example: “Fix the open CanvasCue comments on the Pricing canvas, then reply and resolve them.”
                            </li>
                        </ol>
                        <div className="relative">
                            <pre
                                className="overflow-x-auto rounded-lg border bg-[#1f1f1f] p-3 pr-12 text-[12px] leading-relaxed text-[#f5f5f4]"
                                data-testid="agent-config"
                            >
                                {config}
                            </pre>
                            <div className="absolute top-2 right-2">
                                <CopyButton text={config} label="Copy setup" />
                            </div>
                        </div>
                        <p className="text-[12px] text-[#6b6661]">
                            Without an agent you can also use the command line:{' '}
                            <code className="rounded bg-[#f3f2f0] px-1">node {MCP_PATH} comments</code>. Or use “Copy as prompt” on any comment.
                        </p>
                    </section>

                    <section className="space-y-4" aria-labelledby="tokens-heading">
                        <HeadingSmall
                            title="Access tokens"
                            description="Tokens let the CanvasCue API, MCP server and CLI act as you. Make one per use, and choose when it expires."
                        />
                        <h3 id="tokens-heading" className="sr-only">
                            Access tokens
                        </h3>
                        <div className="grid gap-3 rounded-lg border p-4">
                            <label className="grid gap-1 text-[13px] font-medium text-[#242424]">
                                Token name
                                <input
                                    value={label}
                                    maxLength={60}
                                    onChange={(event) => setLabel(event.target.value)}
                                    className="h-9 rounded-md border border-[#c9c5c0] px-2.5 text-[14px] font-normal"
                                />
                            </label>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="grid gap-1 text-[13px] font-medium text-[#242424]">
                                    Used for
                                    <select
                                        value={tokenUse}
                                        onChange={(event) => setTokenUse(event.target.value as TokenUse)}
                                        data-testid="token-use"
                                        className="h-9 rounded-md border border-[#c9c5c0] bg-white px-2 text-[14px] font-normal"
                                    >
                                        {Object.entries(TOKEN_USES).map(([value, text]) => (
                                            <option key={value} value={value}>
                                                {text}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="grid gap-1 text-[13px] font-medium text-[#242424]">
                                    Expires after
                                    <select
                                        value={expiresInDays}
                                        onChange={(event) => setExpiresInDays(Number(event.target.value))}
                                        data-testid="token-expiry"
                                        className="h-9 rounded-md border border-[#c9c5c0] bg-white px-2 text-[14px] font-normal"
                                    >
                                        {EXPIRY_OPTIONS.map(([days, text]) => (
                                            <option key={days} value={days}>
                                                {text}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            </div>
                            <label className="flex items-center gap-2 text-[13px] text-[#3f3b37]">
                                <input
                                    type="checkbox"
                                    checked={write}
                                    onChange={(event) => setWrite(event.target.checked)}
                                    className="size-4 accent-[#0F766E]"
                                />
                                Allow replying and changing comment status (otherwise read-only)
                            </label>
                            <div>
                                <Button type="button" onClick={createToken} disabled={busy} className="bg-[#0F766E] hover:bg-[#115E59]">
                                    Create access token
                                </Button>
                            </div>
                            {newToken && (
                                <div role="status" className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-[13px] text-amber-950">
                                    <p className="mb-2 font-medium">
                                        Copy this token now. You won't be able to see it again. It is already filled into the setup above.
                                    </p>
                                    <div className="flex items-center gap-2">
                                        <code data-testid="new-token" className="flex-1 truncate rounded bg-white px-2 py-1.5 font-mono text-[12px]">
                                            {newToken}
                                        </code>
                                        <CopyButton text={newToken} label="Copy access token" />
                                    </div>
                                </div>
                            )}
                            {error && (
                                <p role="alert" className="text-[13px] text-red-600">
                                    {error}
                                </p>
                            )}
                        </div>

                        {tokens.length === 0 ? (
                            <p className="text-[13px] text-[#6b6661]">No access tokens yet.</p>
                        ) : (
                            <ul className="divide-y rounded-lg border">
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
                    </section>

                    {webhooks && (
                        <WebhooksSection
                            workspaceId={webhooks.workspaceId}
                            workspaceName={webhooks.workspaceName}
                            items={webhooks.items}
                            events={webhookEvents}
                        />
                    )}

                    <QuickCreateSection appUrl={appUrl} />

                    <section className="space-y-2">
                        <HeadingSmall title="Browser extension" description="Review pages behind a login from your own browser." />
                        <Link href={route('browser-extension.edit')} className="text-[13px] font-medium text-[#0F766E] hover:underline">
                            Set up the browser extension
                        </Link>
                    </section>
                </div>
            </SettingsLayout>
        </AppSidebarShell>
    );
}

/**
 * "New canvas from this page": a bookmarklet that opens CanvasCue's quick-create page for the current tab.
 * The link only opens a confirmation page; nothing is created until you press Create canvas.
 */
function QuickCreateSection({ appUrl }: { appUrl: string }) {
    const linkRef = useRef<HTMLAnchorElement>(null);
    const bookmarklet = `javascript:(function(){window.open(${JSON.stringify(`${appUrl}/on?url=`)}+encodeURIComponent(location.href),'_blank','noopener')})();`;

    // React refuses javascript: links in JSX, so the bookmarklet address is set on the element directly.
    useEffect(() => {
        linkRef.current?.setAttribute('href', bookmarklet);
    }, [bookmarklet]);

    return (
        <section className="space-y-3" aria-labelledby="quick-create-heading">
            <HeadingSmall title="Quick create" description="Start a canvas for any public page in one click. Nothing is created until you confirm." />
            <h3 id="quick-create-heading" className="sr-only">
                Quick create
            </h3>
            <div className="grid gap-3 rounded-lg border p-4 text-[13px] text-[#3f3b37]">
                <p>Drag this button to your bookmarks bar. On any page, click it to open a new canvas for that page:</p>
                <div>
                    <a
                        ref={linkRef}
                        data-testid="quick-create-bookmarklet"
                        onClick={(event) => event.preventDefault()}
                        className="inline-flex h-9 cursor-grab items-center rounded-lg border border-[#0F766E] bg-teal-50 px-3 font-medium text-[#0F766E]"
                    >
                        + CanvasCue
                    </a>
                </div>
                <p>
                    Or type <code className="rounded bg-[#f4f3f1] px-1 py-0.5 font-mono text-[12px]">{appUrl}/on/</code> in front of any address, for
                    example <code className="rounded bg-[#f4f3f1] px-1 py-0.5 font-mono text-[12px]">{appUrl}/on/example.com/pricing</code>.
                </p>
                <div className="flex items-center gap-2">
                    <code className="flex-1 truncate rounded bg-[#f4f3f1] px-2 py-1.5 font-mono text-[12px]">{bookmarklet}</code>
                    <CopyButton text={bookmarklet} label="Copy bookmarklet" />
                </div>
            </div>
        </section>
    );
}
