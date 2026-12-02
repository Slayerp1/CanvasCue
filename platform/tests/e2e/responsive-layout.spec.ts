import { expect, test } from '@playwright/test';

/*
 * Main pages at phone (375px) and tablet (768px) widths: nothing makes the page scroll sideways, nothing
 * is cut off past the right edge (scrolling strips and decorative aria-hidden artwork are excluded) and no console
 * errors. Runs with the realtime E2E servers (CANVASCUE_RUN_REALTIME_E2E=1) or CANVASCUE_APP_URL.
 */

const appBaseUrl = process.env.CANVASCUE_APP_URL ?? 'http://127.0.0.1:8765';

test.describe('Responsive layout', () => {
    test.skip(
        process.env.CANVASCUE_RUN_REALTIME_E2E !== '1' && !process.env.CANVASCUE_APP_URL,
        'Requires a Laravel app server (realtime E2E configuration or CANVASCUE_APP_URL).',
    );

    test('main pages fit phone and tablet widths without errors', async ({ browser, page }) => {
        test.setTimeout(180_000);
        const setup = await page.request.post(`${appBaseUrl}/_testing/setup-realtime-canvas`);
        expect(setup.ok()).toBeTruthy();
        const fx = (await setup.json()) as { canvas_id: string; project_id: string; owner_id: string };
        await page.request.post(`${appBaseUrl}/_testing/canvases/${fx.canvas_id}/comment`, {
            data: { body: 'A comment with a fairly long body, to see how text wraps on narrow screens.' },
        });

        const signedOut = { welcome: '/', login: '/login' };
        const signedIn = {
            dashboard: '/dashboard',
            project: `/projects/${fx.project_id}`,
            canvas: `/canvases/${fx.canvas_id}`,
            review: `/canvases/${fx.canvas_id}/review`,
            activity: '/activity',
            notifications: '/notifications',
            profile: '/settings/profile',
            workspace: '/settings/workspace',
            integrations: '/settings/integrations',
            extension: '/settings/browser-extension',
        };

        const problems: string[] = [];
        try {
            for (const width of [375, 768]) {
                const context = await browser.newContext({ viewport: { width, height: width === 375 ? 812 : 1024 } });
                const view = await context.newPage();
                const errors: string[] = [];
                view.on('console', (message) => message.type() === 'error' && errors.push(message.text()));
                view.on('pageerror', (error) => errors.push(String(error)));

                for (const [name, path] of [...Object.entries(signedOut), ...Object.entries(signedIn)]) {
                    if (name in signedIn) await view.request.post(`${appBaseUrl}/_testing/login-user/${fx.owner_id}`);
                    errors.length = 0;
                    const response = await view.goto(appBaseUrl + path, { waitUntil: 'networkidle' });
                    const result = await view.evaluate(() => {
                        const width = window.innerWidth;
                        // Content past the right edge, unless an ancestor scrolls or clips it on purpose
                        // (carousels, truncated text) or it is a floating layer.
                        const clipped = [...document.querySelectorAll<HTMLElement>('body *')].filter((element) => {
                            const box = element.getBoundingClientRect();
                            if (box.width === 0 || box.right <= width + 1 || getComputedStyle(element).position === 'fixed') return false;
                            for (let parent = element.parentElement; parent; parent = parent.parentElement) {
                                const overflowX = getComputedStyle(parent).overflowX;
                                if (overflowX === 'auto' || overflowX === 'scroll') return false;
                            }
                            // Decorative artwork (aria-hidden) may be cropped on purpose.
                            return !element.closest('[data-radix-popper-content-wrapper], iframe, [aria-hidden="true"]');
                        });
                        // Areas that scroll sideways: content is wider than the box. Carousels (scroll snapping)
                        // and code blocks scroll sideways on purpose.
                        const scrollers = [...document.querySelectorAll<HTMLElement>('body *')].filter((element) => {
                            const style = getComputedStyle(element);
                            return (
                                (style.overflowX === 'auto' || style.overflowX === 'scroll') &&
                                element.scrollWidth > element.clientWidth + 1 &&
                                style.scrollSnapType === 'none' &&
                                !element.closest('pre, code, iframe, [aria-hidden="true"]')
                            );
                        });
                        return {
                            sideways: document.documentElement.scrollWidth - width,
                            clipped: clipped
                                .slice(0, 3)
                                .map((element) => `${element.tagName.toLowerCase()} "${(element.textContent ?? '').trim().slice(0, 30)}"`),
                            scrollers: scrollers
                                .slice(0, 3)
                                .map(
                                    (element) =>
                                        `${element.tagName.toLowerCase()}.${String(element.className).split(' ').slice(0, 2).join('.')} +${element.scrollWidth - element.clientWidth}px`,
                                ),
                        };
                    });
                    if ((response?.status() ?? 0) >= 400) problems.push(`${width}px ${name}: HTTP ${response?.status()}`);
                    if (result.sideways > 0) problems.push(`${width}px ${name}: scrolls sideways by ${result.sideways}px`);
                    if (result.scrollers.length) problems.push(`${width}px ${name}: scrolls sideways inside: ${result.scrollers.join(', ')}`);
                    if (result.clipped.length) problems.push(`${width}px ${name}: cut off at the right edge: ${result.clipped.join(', ')}`);
                    if (errors.length) problems.push(`${width}px ${name}: console errors: ${errors.join(' | ').slice(0, 200)}`);
                }
                await context.close();
            }
        } finally {
            await page.request.delete(`${appBaseUrl}/_testing/realtime-canvas/${fx.canvas_id}`);
        }

        expect(problems).toEqual([]);
    });
});
