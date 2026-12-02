import AxeBuilder from '@axe-core/playwright';
import { expect, Page, test } from '@playwright/test';

/*
 * WCAG 2.2 AA text contrast (axe color-contrast) on every main page and dialog, signed out and signed in.
 * Decorative artwork (aria-hidden, such as the homepage product mock-ups) is excluded: text that is part
 * of a picture is exempt. Runs with the realtime E2E servers (CANVASCUE_RUN_REALTIME_E2E=1) or
 * CANVASCUE_APP_URL.
 */

const appBaseUrl = process.env.CANVASCUE_APP_URL ?? 'http://127.0.0.1:8765';

async function contrastFailures(page: Page, name: string): Promise<string[]> {
    // Measure finished colours: dialogs and menus fade in, and mid-fade text reads lighter than it is.
    // Spinners and pulses repeat forever, so wait only for animations with an end.
    await page.evaluate(() =>
        Promise.all(
            document
                .getAnimations()
                .filter((animation) => animation.effect?.getComputedTiming().iterations !== Infinity)
                .map((animation) => animation.finished.catch(() => undefined)),
        ),
    );
    const results = await new AxeBuilder({ page }).withRules(['color-contrast']).exclude('[aria-hidden="true"]').analyze();
    return results.violations.flatMap((violation) =>
        violation.nodes.map((node) => {
            const data = (node.any[0]?.data ?? {}) as { fgColor?: string; bgColor?: string; contrastRatio?: number };
            const text = node.html
                .replace(/<[^>]+>/g, '')
                .trim()
                .slice(0, 40);
            return `${name}: "${text}" ${data.fgColor} on ${data.bgColor} (${data.contrastRatio}:1)`;
        }),
    );
}

test.describe('Colour contrast', () => {
    test.skip(
        process.env.CANVASCUE_RUN_REALTIME_E2E !== '1' && !process.env.CANVASCUE_APP_URL,
        'Requires a Laravel app server (realtime E2E configuration or CANVASCUE_APP_URL).',
    );

    test('text meets WCAG AA contrast on every main page and dialog', async ({ browser, page }) => {
        test.setTimeout(180_000);
        const setup = await page.request.post(`${appBaseUrl}/_testing/setup-realtime-canvas`);
        expect(setup.ok()).toBeTruthy();
        const fx = (await setup.json()) as { canvas_id: string; project_id: string; owner_id: string };
        await page.request.post(`${appBaseUrl}/_testing/canvases/${fx.canvas_id}/comment`, { data: { body: 'Contrast check comment.' } });

        const failures: string[] = [];
        try {
            const visitor = await (await browser.newContext()).newPage();
            for (const [name, path] of [
                ['homepage', '/'],
                ['login', '/login'],
                ['register', '/register'],
                ['forgot password', '/forgot-password'],
            ]) {
                await visitor.goto(appBaseUrl + path, { waitUntil: 'networkidle' });
                failures.push(...(await contrastFailures(visitor, name)));
            }
            await visitor.context().close();

            await page.request.post(`${appBaseUrl}/_testing/login-user/${fx.owner_id}`);
            const pages: Record<string, string> = {
                dashboard: '/dashboard',
                archive: '/dashboard?canvas_filter=archived',
                project: `/projects/${fx.project_id}`,
                'canvas details': `/canvases/${fx.canvas_id}`,
                review: `/canvases/${fx.canvas_id}/review`,
                activity: '/activity',
                notifications: '/notifications',
                profile: '/settings/profile',
                password: '/settings/password',
                account: '/settings/account',
                workspace: '/settings/workspace',
                integrations: '/settings/integrations',
                extension: '/settings/browser-extension',
            };
            for (const [name, path] of Object.entries(pages)) {
                await page.goto(appBaseUrl + path, { waitUntil: 'networkidle' });
                failures.push(...(await contrastFailures(page, name)));
            }

            await page.goto(`${appBaseUrl}/canvases/${fx.canvas_id}/review`, { waitUntil: 'networkidle' });
            await page.getByRole('button', { name: '1 comment' }).click();
            const sidebar = page.getByRole('complementary', { name: 'Comments' });
            await expect(sidebar).toBeVisible();
            failures.push(...(await contrastFailures(page, 'comment list')));
            await sidebar.getByText('Contrast check comment.').first().click();
            await expect(sidebar.getByRole('button', { name: 'More actions' })).toBeVisible();
            failures.push(...(await contrastFailures(page, 'comment')));

            await page.goto(`${appBaseUrl}/canvases/${fx.canvas_id}/review`, { waitUntil: 'networkidle' });
            await page.getByRole('button', { name: 'Share' }).first().click();
            await expect(page.getByRole('dialog')).toBeVisible();
            failures.push(...(await contrastFailures(page, 'share dialog')));

            await page.goto(`${appBaseUrl}/dashboard`, { waitUntil: 'networkidle' });
            await page.getByRole('button', { name: 'New canvas' }).first().click();
            await expect(page.getByRole('menuitem', { name: 'Website' })).toBeVisible();
            failures.push(...(await contrastFailures(page, 'new canvas menu')));
            await page.getByRole('menuitem', { name: 'Website' }).click();
            await expect(page.getByRole('dialog')).toBeVisible();
            failures.push(...(await contrastFailures(page, 'new canvas dialog')));
        } finally {
            await page.request.delete(`${appBaseUrl}/_testing/realtime-canvas/${fx.canvas_id}`);
        }

        expect(failures).toEqual([]);
    });
});
