#!/usr/bin/env node

import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const fixtureRoot = join(__dirname, '..');
const pagesRoot = join(fixtureRoot, 'pages');

const bridgeScriptSource = join(fixtureRoot, '..', '..', 'platform', 'app', 'Domain', 'Canvases', 'Services', 'TargetBridgeScript.php');

/** The <script> CanvasCue injects into proxied pages, read from its PHP source on every request. */
async function targetBridgeScript() {
    const php = await readFile(bridgeScriptSource, 'utf8');
    const match = php.match(/<<<'HTML'\n([\s\S]*?)\nHTML;/);
    if (!match) throw new Error('TargetBridgeScript heredoc not found');
    return match[1];
}

const host = process.env.HOST ?? '127.0.0.1';
const requestedPort = Number(process.env.PORT ?? '8787');

const routes = {
    '/': {
        file: 'index.html',
        headers: {},
    },
    '/static-basic': {
        file: 'static-basic.html',
        headers: {},
    },
    '/static-frame-allowed': {
        file: 'static-frame-allowed.html',
        headers: {},
    },
    '/review-harness': {
        file: 'review-harness.html',
        headers: {},
    },
    '/bridge-target': {
        file: 'bridge-target.html',
        headers: {},
    },
    // The real injected bridge (TargetBridgeScript.php) on a long page, for live-pin tests.
    '/live-bridge-target': {
        file: 'live-bridge-target.html',
        headers: {},
        injectBridge: true,
    },
    '/live-bridge-shell': {
        file: 'live-bridge-shell.html',
        headers: {},
    },
    '/x-frame-deny': {
        file: 'x-frame-deny.html',
        headers: {
            'X-Frame-Options': 'DENY',
        },
    },
    '/x-frame-sameorigin': {
        file: 'x-frame-sameorigin.html',
        headers: {
            'X-Frame-Options': 'SAMEORIGIN',
        },
    },
    '/csp-frame-deny': {
        file: 'csp-frame-deny.html',
        headers: {
            'Content-Security-Policy': "frame-ancestors 'none'",
        },
    },
    '/csp-frame-other-origin': {
        file: 'csp-frame-other-origin.html',
        headers: {
            'Content-Security-Policy': 'frame-ancestors https://example.invalid',
        },
    },
    '/auth-required': {
        file: 'auth-required.html',
        headers: {},
    },
    '/slow-page': {
        file: 'slow-page.html',
        headers: {},
        delayMs: 1200,
    },
};

function createFixtureServer() {
    return createServer(async (request, response) => {
        const url = new URL(request.url ?? '/', `http://${request.headers.host ?? `${host}:${requestedPort}`}`);

        if (url.pathname === '/redirect-chain') {
            response.writeHead(302, {
                Location: '/redirect-step-two',
                'Cache-Control': 'no-store',
            });
            response.end();
            return;
        }

        if (url.pathname === '/redirect-step-two') {
            response.writeHead(302, {
                Location: '/static-frame-allowed',
                'Cache-Control': 'no-store',
            });
            response.end();
            return;
        }

        const route = routes[url.pathname];

        if (!route) {
            response.writeHead(404, {
                'Content-Type': 'text/plain; charset=utf-8',
                'Cache-Control': 'no-store',
            });
            response.end('Fixture not found');
            return;
        }

        if (route.delayMs) {
            await new Promise((resolve) => setTimeout(resolve, route.delayMs));
        }

        let body = await readFile(join(pagesRoot, route.file), 'utf8');
        if (route.injectBridge) {
            const script = await targetBridgeScript();
            // A function replacer: the script contains "$&", which a string replacement would expand.
            body = body.replace('<!-- canvascue-bridge -->', () => script);
        }

        response.writeHead(200, {
            'Content-Type': 'text/html; charset=utf-8',
            'Cache-Control': 'no-store',
            ...route.headers,
        });
        response.end(body);
    });
}

async function selfTest() {
    const server = createFixtureServer();

    await new Promise((resolve) => server.listen(0, host, resolve));

    const address = server.address();
    const port = typeof address === 'object' && address ? address.port : requestedPort;
    const baseUrl = `http://${host}:${port}`;

    try {
        const allowed = await fetch(`${baseUrl}/static-frame-allowed`);
        assertEqual(allowed.status, 200, 'allowed status');
        assertEqual(allowed.headers.get('x-frame-options'), null, 'allowed x-frame-options');

        const harness = await fetch(`${baseUrl}/review-harness`);
        assertEqual(harness.status, 200, 'review harness status');

        const bridgeTarget = await fetch(`${baseUrl}/bridge-target`);
        assertEqual(bridgeTarget.status, 200, 'bridge target status');

        const denied = await fetch(`${baseUrl}/x-frame-deny`);
        assertEqual(denied.headers.get('x-frame-options'), 'DENY', 'deny header');

        const sameOrigin = await fetch(`${baseUrl}/x-frame-sameorigin`);
        assertEqual(sameOrigin.headers.get('x-frame-options'), 'SAMEORIGIN', 'sameorigin header');

        const cspDenied = await fetch(`${baseUrl}/csp-frame-deny`);
        assertEqual(cspDenied.headers.get('content-security-policy'), "frame-ancestors 'none'", 'csp deny header');

        const redirect = await fetch(`${baseUrl}/redirect-chain`, { redirect: 'manual' });
        assertEqual(redirect.status, 302, 'redirect status');
        assertEqual(redirect.headers.get('location'), '/redirect-step-two', 'redirect location');

        console.log(`Review surface fixture self-test passed at ${baseUrl}`);
    } finally {
        await new Promise((resolve, reject) => server.close((error) => (error ? reject(error) : resolve())));
    }
}

function assertEqual(actual, expected, label) {
    if (actual !== expected) {
        throw new Error(`${label}: expected ${JSON.stringify(expected)}, received ${JSON.stringify(actual)}`);
    }
}

if (process.argv.includes('--self-test')) {
    await selfTest();
} else {
    createFixtureServer().listen(requestedPort, host, () => {
        console.log(`CanvasCue review surface fixtures running at http://${host}:${requestedPort}`);
    });
}
