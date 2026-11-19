import { AppSidebarShell } from '@/components/app-sidebar-shell';
import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import SettingsLayout from '@/layouts/settings/layout';
import { Head, router } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useState } from 'react';

interface Connection {
    id: string;
    createdAt: string | null;
    lastUsedAt: string | null;
    expiresAt: string | null;
}

function csrfToken() {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

function formatDate(value: string | null) {
    return value ? new Date(value).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) : 'Never';
}

export default function BrowserExtension({ connections, appUrl }: { connections: Connection[]; appUrl: string }) {
    const [code, setCode] = useState<string | null>(null);
    const [copied, setCopied] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    async function request(url: string, method: 'POST' | 'DELETE') {
        setBusy(true);
        setError(null);
        try {
            const response = await fetch(url, {
                method,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || 'Something went wrong. Try again.');
            return data;
        } finally {
            setBusy(false);
        }
    }

    async function createCode() {
        try {
            const data = await request(route('browser-extension.connections.store'), 'POST');
            setCode(data.code);
            setCopied(false);
            router.reload({ only: ['connections'] });
        } catch (exception) {
            setError((exception as Error).message);
        }
    }

    async function revoke(id: string) {
        try {
            await request(route('browser-extension.connections.destroy', id), 'DELETE');
            router.reload({ only: ['connections'] });
        } catch (exception) {
            setError((exception as Error).message);
        }
    }

    return (
        <AppSidebarShell activePage="settings">
            <Head title="Browser extension" />
            <SettingsLayout>
                <div className="max-w-2xl space-y-8">
                    <HeadingSmall
                        title="Browser extension"
                        description="Leave feedback on sites that can't be opened inside CanvasCue, such as pages behind a login, using your own browser."
                    />

                    <ol className="list-decimal space-y-2 pl-5 text-[14px] text-[#3f3b37]">
                        <li>
                            In Chrome, open <code className="rounded bg-[#f3f2f0] px-1">chrome://extensions</code>, turn on Developer mode, choose
                            “Load unpacked” and select the <code className="rounded bg-[#f3f2f0] px-1">services/browser-extension</code> folder.
                        </li>
                        <li>Create a connection code below. It is shown once.</li>
                        <li>
                            Open the CanvasCue extension, enter <code className="rounded bg-[#f3f2f0] px-1">{appUrl}</code> and paste the code.
                        </li>
                    </ol>

                    <div className="space-y-3">
                        <Button type="button" onClick={createCode} disabled={busy} className="bg-[#2563ff] hover:bg-[#1a4bce]">
                            Create connection code
                        </Button>
                        {code && (
                            <div role="status" className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-[13px] text-amber-950">
                                <p className="mb-2 font-medium">Copy this code now. You won't be able to see it again.</p>
                                <div className="flex items-center gap-2">
                                    <code
                                        data-testid="connection-code"
                                        className="flex-1 truncate rounded bg-white px-2 py-1.5 font-mono text-[12px]"
                                    >
                                        {code}
                                    </code>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => navigator.clipboard?.writeText(code).then(() => setCopied(true))}
                                        aria-label="Copy connection code"
                                    >
                                        {copied ? <Check className="size-4" /> : <Copy className="size-4" />}
                                    </Button>
                                </div>
                            </div>
                        )}
                        {error && (
                            <p role="alert" className="text-[13px] text-red-600">
                                {error}
                            </p>
                        )}
                    </div>

                    <section aria-labelledby="connections-heading" className="space-y-2">
                        <h3 id="connections-heading" className="text-[14px] font-medium text-[#242424]">
                            Connected extensions
                        </h3>
                        {connections.length === 0 ? (
                            <p className="text-[13px] text-[#6b6661]">No connections yet.</p>
                        ) : (
                            <ul className="divide-y rounded-lg border">
                                {connections.map((connection) => (
                                    <li key={connection.id} className="flex items-center justify-between gap-3 px-3 py-2.5 text-[13px]">
                                        <span className="text-[#3f3b37]">
                                            Created {formatDate(connection.createdAt)} · Last used {formatDate(connection.lastUsedAt)} · Expires{' '}
                                            {formatDate(connection.expiresAt)}
                                        </span>
                                        <Button type="button" variant="outline" size="sm" disabled={busy} onClick={() => revoke(connection.id)}>
                                            Revoke
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </SettingsLayout>
        </AppSidebarShell>
    );
}
