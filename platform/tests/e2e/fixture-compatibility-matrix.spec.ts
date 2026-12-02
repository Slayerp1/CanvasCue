import { expect, test } from '@playwright/test';

/*
 * The fixture compatibility matrix (fixtures/REVIEW_SURFACE_FIXTURES.md): each fixture page is framed
 * from another origin in a real browser, and the browser's verdict must match the expected one. The same
 * fixtures' headers go through DirectIframeCompatibility in tests/Unit/Canvases/FixtureCompatibilityMatrixTest.php,
 * so the server-side check and real browsers agree. Needs only the fixture server.
 */

// The shell is served as localhost and the targets as 127.0.0.1, so every target is another origin.
const shellUrl = 'http://localhost:8787/static-basic';
const targetOrigin = 'http://127.0.0.1:8787';

const matrix: Array<{ path: string; heading: string; frames: boolean; headers: Record<string, string | null> }> = [
    { path: '/static-basic', heading: 'Static Basic Fixture', frames: true, headers: { 'x-frame-options': null } },
    { path: '/static-frame-allowed', heading: 'Frame Allowed Fixture', frames: true, headers: { 'x-frame-options': null } },
    { path: '/slow-page', heading: 'Slow Page Fixture', frames: true, headers: { 'x-frame-options': null } },
    { path: '/auth-required', heading: 'Sign in required', frames: true, headers: { 'x-frame-options': null } },
    { path: '/x-frame-deny', heading: 'X-Frame-Options DENY', frames: false, headers: { 'x-frame-options': 'DENY' } },
    { path: '/x-frame-sameorigin', heading: 'X-Frame-Options SAMEORIGIN', frames: false, headers: { 'x-frame-options': 'SAMEORIGIN' } },
    {
        path: '/csp-frame-deny',
        heading: 'CSP frame-ancestors none',
        frames: false,
        headers: { 'content-security-policy': "frame-ancestors 'none'" },
    },
    {
        path: '/csp-frame-other-origin',
        heading: 'CSP frame-ancestors other origin',
        frames: false,
        headers: { 'content-security-policy': 'frame-ancestors https://example.invalid' },
    },
];

test.describe('Fixture compatibility matrix', () => {
    for (const row of matrix) {
        test(`${row.path} ${row.frames ? 'can' : 'cannot'} be framed from another origin`, async ({ page, request }) => {
            // The fixture really sends the headers the matrix lists.
            const response = await request.get(targetOrigin + row.path);
            expect(response.ok()).toBe(true);
            for (const [name, value] of Object.entries(row.headers)) {
                expect(response.headers()[name] ?? null, `${row.path} ${name}`).toBe(value);
            }

            await page.goto(shellUrl);
            await page.evaluate((src) => {
                const frame = document.createElement('iframe');
                frame.id = 'matrix-frame';
                frame.src = src;
                frame.style.cssText = 'width:800px;height:600px';
                document.body.prepend(frame);
            }, targetOrigin + row.path);

            const heading = page.frameLocator('#matrix-frame').getByRole('heading', { name: row.heading });
            if (row.frames) {
                // slow-page answers after 1.2 s; the frame must still load.
                await expect(heading).toBeVisible({ timeout: 10_000 });
            } else {
                // Give the browser time to load (and refuse) the page, then confirm nothing rendered.
                await expect
                    .poll(() => page.frames().some((frame) => frame !== page.mainFrame() && frame.url() !== 'about:blank'), { timeout: 10_000 })
                    .toBe(true);
                await page.waitForTimeout(500);
                await expect(heading).toHaveCount(0);
            }
        });
    }
});
