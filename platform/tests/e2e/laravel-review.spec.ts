import { expect, test } from '@playwright/test';

// The local dev app by default; CANVASCUE_APP_URL points the suite at another running server.
const appBaseUrl = process.env.CANVASCUE_APP_URL ?? 'http://127.0.0.1:8000';

test.use({ baseURL: appBaseUrl });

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

        await expect(page.getByTestId('bridge-event')).toContainText('/bridge-target');

        await page.getByRole('button', { name: 'Toggle browse and comment mode' }).click();

        const overlay = page.getByTestId('comment-overlay');
        await expect(overlay).toBeVisible();
        await targetFrame.getByRole('heading', { name: 'Bridge Target Fixture' }).click();

        const draftForm = page.getByTestId('draft-anchor-form');
        await expect(draftForm).toBeVisible();
        await expect(page.getByText('Click to draft an anchor')).toBeVisible();

        const commentBody = `Anchored browser comment ${Date.now()}`;
        await page.getByPlaceholder('Or type your comment here...').fill(commentBody);
        const commentResponsePromise = page.waitForResponse(
            (response) => response.url().endsWith(`/canvases/${canvasId}/review/comment-threads`) && response.request().method() === 'POST',
        );
        await draftForm.evaluate((form: HTMLFormElement) => form.requestSubmit());
        expect((await commentResponsePromise).status()).toBeLessThan(400);
        await expect(page.getByRole('button', { name: '1 comment' })).toBeVisible();

        const savedPin = page.getByRole('button', { name: 'View thread 1' });
        await expect(savedPin).toHaveCount(1);
        const pinBeforeScroll = await savedPin.boundingBox();
        expect(pinBeforeScroll).not.toBeNull();
        const scrollBefore = await targetFrame.locator('html').evaluate(() => window.scrollY);

        await targetFrame.getByTestId('scroll-button').click();
        await expect(page.getByTestId('bridge-event')).toContainText('target:scroll');

        const scrollAfter = await targetFrame.locator('html').evaluate(() => window.scrollY);
        const scrollDelta = scrollAfter - scrollBefore;

        expect(scrollDelta).toBeGreaterThan(100);
        await expect.poll(async () => (await savedPin.boundingBox())?.y ?? pinBeforeScroll!.y).toBeLessThan(pinBeforeScroll!.y - 100);

        await targetFrame.locator('html').evaluate(() => window.scrollTo(0, 0));
        await expect.poll(() => targetFrame.locator('html').evaluate(() => window.scrollY)).toBe(0);

        // Opening a pin shows the thread in the sidebar; wheel over the pin still scrolls the page.
        await savedPin.click();
        await expect(page.getByRole('complementary', { name: 'Comments' }).getByRole('button', { name: 'Back' })).toBeVisible();
        await savedPin.hover();
        await page.mouse.wheel(0, 300);
        await expect.poll(() => targetFrame.locator('html').evaluate(() => window.scrollY)).toBeGreaterThan(100);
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
