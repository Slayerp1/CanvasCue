import { expect, test } from '@playwright/test';

/*
 * Canvas cards show the same comment count on the dashboard and on the project page (the project page
 * used to override the server's count with 0). Runs with the realtime E2E servers or CANVASCUE_APP_URL.
 */

const appBaseUrl = process.env.CANVASCUE_APP_URL ?? 'http://127.0.0.1:8765';

test.describe('Canvas card comment counts', () => {
    test.skip(
        process.env.CANVASCUE_RUN_REALTIME_E2E !== '1' && !process.env.CANVASCUE_APP_URL,
        'Requires a Laravel app server (realtime E2E configuration or CANVASCUE_APP_URL).',
    );

    test('dashboard and project page agree on the number of comments', async ({ page }) => {
        const setup = await page.request.post(`${appBaseUrl}/_testing/setup-realtime-canvas`);
        expect(setup.ok()).toBeTruthy();
        const fixture = (await setup.json()) as { canvas_id: string; project_id: string };
        try {
            for (const body of ['First note.', 'Second note.']) {
                expect((await page.request.post(`${appBaseUrl}/_testing/canvases/${fixture.canvas_id}/comment`, { data: { body } })).status()).toBe(
                    204,
                );
            }

            await page.goto(`${appBaseUrl}/dashboard`);
            await expect(page.getByLabel('2 comments').first()).toBeVisible();

            await page.goto(`${appBaseUrl}/projects/${fixture.project_id}`);
            await expect(page.getByLabel('2 comments').first()).toBeVisible();
            await expect(page.getByLabel('0 comments')).toHaveCount(0);
        } finally {
            await page.request.delete(`${appBaseUrl}/_testing/realtime-canvas/${fixture.canvas_id}`);
        }
    });
});
