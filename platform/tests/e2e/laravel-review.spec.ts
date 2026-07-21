import { expect, test } from '@playwright/test';

test.use({ baseURL: 'http://127.0.0.1:8000' });

test.describe('Laravel Review Surface', () => {
    let canvasId: string;

    test.beforeEach(async ({ page }) => {
        const response = await page.request.post('/_testing/setup-canvas');
        expect(response.ok()).toBeTruthy();

        const data = await response.json();
        canvasId = data.canvas_id;

        await page.goto(`/canvases/${canvasId}/review`);
        const refreshFixture = page.getByRole('button', { name: 'Refresh fixture iframe' }).last();
        await expect(refreshFixture).toBeVisible();
        await refreshFixture.click({ force: true });
        await expect(page.getByTestId('fixture-frame')).toBeVisible();
    });

    test('renders local fixture iframe, bridge status, and allows draft anchor capture', async ({ page }) => {
        await expect(page.getByRole('heading', { name: 'E2E Target Bridge Canvas' })).toBeVisible();

        const targetFrame = page.frameLocator('[data-testid="fixture-frame"]');
        try {
            await expect(targetFrame.getByTestId('scroll-button')).toBeVisible({ timeout: 2000 });
        } catch (e) {
            await page.screenshot({ path: 'screenshot.png' });
            throw e;
        }

        await expect(page.getByTestId('bridge-event')).toContainText('target:ready /bridge-target');

        await page.getByRole('button', { name: 'Toggle browse and comment mode' }).click();

        const overlay = page.getByTestId('comment-overlay');
        await expect(overlay).toBeVisible();
        await overlay.click({ position: { x: 50, y: 50 } });

        const draftForm = page.getByTestId('draft-anchor-form');
        await expect(draftForm).toBeVisible();
        await expect(page.getByText('Click to draft an anchor')).toBeVisible();
    });

    test('ignores bridge messages from an unexpected frame', async ({ page }) => {
        await expect(page.getByTestId('bridge-event')).toContainText('target:ready /bridge-target');

        await page.evaluate(() => {
            window.dispatchEvent(
                new MessageEvent('message', {
                    origin: 'http://127.0.0.1:8787',
                    data: {
                        channel: 'canvascue.target-bridge',
                        version: 1,
                        type: 'target:ready',
                        payload: { path: '/spoofed', title: 'Spoofed', viewport: { width: 1440, height: 900 }, scroll: { x: 0, y: 0 } },
                    },
                }),
            );
        });

        await expect(page.getByTestId('bridge-event')).toContainText('unexpected frame');
    });
});
