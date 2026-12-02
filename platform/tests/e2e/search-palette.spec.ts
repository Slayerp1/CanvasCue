import { expect, test } from '@playwright/test';

/*
 * The ⌘K search palette: a hint for short queries, real results, and an honest message when search
 * fails (it used to say "No results found."). Runs with the realtime E2E servers or CANVASCUE_APP_URL.
 */

const appBaseUrl = process.env.CANVASCUE_APP_URL ?? 'http://127.0.0.1:8765';

test.describe('Search palette', () => {
    test.skip(
        process.env.CANVASCUE_RUN_REALTIME_E2E !== '1' && !process.env.CANVASCUE_APP_URL,
        'Requires a Laravel app server (realtime E2E configuration or CANVASCUE_APP_URL).',
    );

    test('shows a hint, finds a canvas, and says so when search fails', async ({ page }) => {
        const setup = await page.request.post(`${appBaseUrl}/_testing/setup-realtime-canvas`);
        expect(setup.ok()).toBeTruthy();
        const fixture = (await setup.json()) as { canvas_id: string };
        try {
            await page.goto(`${appBaseUrl}/dashboard`);
            await expect(page.getByRole('heading', { name: 'Home' })).toBeVisible();
            const input = page.getByPlaceholder('Search canvases, projects, comments, and people...');
            // The shortcut listener attaches after hydration; press again until the palette opens.
            await expect(async () => {
                await page.keyboard.press('ControlOrMeta+KeyK');
                await expect(input).toBeVisible({ timeout: 1_000 });
            }).toPass({ timeout: 10_000 });

            await input.fill('R');
            await expect(page.getByText('Type at least 2 characters to search.')).toBeVisible();

            await input.fill('Realtime E2E Canvas');
            await expect(page.getByRole('option', { name: /Realtime E2E Canvas/ }).first()).toBeVisible();

            await page.route('**/search?**', (route) => route.fulfill({ status: 500, body: 'error' }));
            await input.fill('Realtime E2E Canva');
            await expect(page.getByRole('alert').filter({ hasText: 'Search is unavailable right now' })).toBeVisible();
            await expect(page.getByText('No results found.')).toHaveCount(0);
        } finally {
            await page.request.delete(`${appBaseUrl}/_testing/realtime-canvas/${fixture.canvas_id}`);
        }
    });
});
