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
    });

    test('renders local fixture iframe, bridge status, and allows draft anchor capture', async ({ page }) => {
        await expect(page.getByRole('heading', { name: 'E2E Target Bridge Canvas' })).toBeVisible();

        // Wait for the buttons to potentially appear instead of immediate isVisible which might fail on hydration
        const checkPreview = page.getByRole('button', { name: 'Check preview' });
        const refreshFixture = page.getByRole('button', { name: 'Refresh fixture iframe' });
        
        // Wait for one of them to be attached (they are conditionally rendered)
        await Promise.any([
            checkPreview.waitFor({ state: 'visible' }).catch(() => {}),
            refreshFixture.waitFor({ state: 'visible' }).catch(() => {})
        ]);

        if (await checkPreview.isVisible()) {
            await checkPreview.click();
        } else if (await refreshFixture.isVisible()) {
            await refreshFixture.click();
        }


        const targetFrame = page.frameLocator('[data-testid="fixture-frame"]');
        try {
            await expect(targetFrame.getByTestId('scroll-button')).toBeVisible({ timeout: 2000 });
        } catch (e) {
            await page.screenshot({ path: 'screenshot.png' });
            throw e;
        }

        await expect(page.getByTestId('bridge-event')).toContainText('target:ready /bridge-target');

        await page.getByRole('button', { name: 'Comment' }).click();

        const overlay = page.getByTestId('comment-overlay');
        await expect(overlay).toBeVisible();
        await overlay.click({ position: { x: 50, y: 50 } });

        const draftForm = page.getByTestId('draft-anchor-form');
        await expect(draftForm).toBeVisible();

        await page.getByPlaceholder('Write a comment...').fill('This is a test comment from E2E');
        await page.getByRole('button', { name: 'Save' }).click();

        await expect(draftForm).not.toBeVisible();
        await expect(page.getByText('This is a test comment from E2E')).toBeVisible();

        await page.getByPlaceholder('Reply...').fill('This is a reply');
        await page.getByRole('button', { name: 'Post' }).click();
        await expect(page.getByText('This is a reply')).toBeVisible();
    });
});
