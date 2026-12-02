import { expect, Frame, Page, test } from '@playwright/test';

/*
 * The review page with the real injected bridge (fixture /live-bridge-target): pins and the draft follow
 * the page without re-rendering React, and a new comment shows its pin at once and costs one request.
 * See docs/research/PASTEL_COMMENTING_PERFORMANCE_ANALYSIS.md. Runs with the realtime E2E servers:
 *   VITE_REVERB_APP_KEY=canvascue-e2e-key ... CANVASCUE_RUN_REALTIME_E2E=1 playwright test tests/e2e/review-live-pins.spec.ts
 */

// The realtime E2E app server by default; CANVASCUE_APP_URL points it at a running dev server instead.
const appBaseUrl = process.env.CANVASCUE_APP_URL ?? 'http://127.0.0.1:8765';

function targetFrame(page: Page): Frame {
    const frame = page.frames().find((candidate) => candidate.url().startsWith('http://127.0.0.1:8787/live-bridge-target'));
    if (!frame) throw new Error('live bridge frame not found');
    return frame;
}

async function openLiveReview(page: Page): Promise<{ canvasId: string; reviewerId: string }> {
    // Count React commits through the DevTools hook React calls in production builds too.
    await page.addInitScript(() => {
        const w = window as unknown as { __commits: number; __REACT_DEVTOOLS_GLOBAL_HOOK__: unknown };
        w.__commits = 0;
        w.__REACT_DEVTOOLS_GLOBAL_HOOK__ = {
            supportsFiber: true,
            isDisabled: false,
            renderers: new Map(),
            inject: () => 1,
            onCommitFiberRoot: () => {
                w.__commits++;
            },
            onCommitFiberUnmount: () => undefined,
            onPostCommitFiberRoot: () => undefined,
            onScheduleFiberRoot: () => undefined,
            checkDCE: () => undefined,
        };
    });
    const setup = await page.request.post(`${appBaseUrl}/_testing/setup-realtime-canvas`, { form: { target: 'live-bridge' } });
    expect(setup.ok()).toBeTruthy();
    const { canvas_id: canvasId, reviewer_id: reviewerId } = (await setup.json()) as { canvas_id: string; reviewer_id: string };
    await page.goto(`${appBaseUrl}/canvases/${canvasId}/review`);
    await expect(page.frameLocator('[data-testid="fixture-frame"]').getByRole('heading', { name: 'Live Bridge Target Fixture' })).toBeVisible();
    await expect(page.getByTestId('bridge-event')).toContainText('/live-bridge-target');
    return { canvasId, reviewerId };
}

async function echoReady(page: Page, canvasId: string) {
    await expect.poll(() => page.evaluate(() => window.Echo?.connector.connectionStatus() ?? null), { timeout: 10_000 }).toBe('connected');
    await expect
        .poll(() =>
            page.evaluate((publicId) => {
                const connector = window.Echo?.connector as unknown as { channels?: Record<string, { subscription?: { subscribed?: boolean } }> };
                return connector.channels?.['presence-canvas.' + publicId]?.subscription?.subscribed ?? false;
            }, canvasId),
        )
        .toBe(true);
}

const commits = (page: Page) => page.evaluate(() => (window as unknown as { __commits: number }).__commits);
const boxOf = async (page: Page, testId: string) => (await page.getByTestId(testId).first().boundingBox())!;

/** The element's box once it has stopped moving (same position on consecutive checks 150 ms apart). */
async function settledBox(page: Page, testId: string) {
    const locator = page.getByTestId(testId).first();
    let previous = await locator.boundingBox();
    await expect
        .poll(
            async () => {
                await page.waitForTimeout(150);
                const current = await locator.boundingBox();
                const still = !!current && !!previous && Math.abs(current.x - previous.x) < 0.5 && Math.abs(current.y - previous.y) < 0.5;
                previous = current;
                return still;
            },
            { timeout: 5_000 },
        )
        .toBe(true);
    return previous!;
}

test.describe('Review page with the live bridge', () => {
    test.skip(
        process.env.CANVASCUE_RUN_REALTIME_E2E !== '1' && !process.env.CANVASCUE_APP_URL,
        'Requires a Laravel app server (realtime E2E configuration or CANVASCUE_APP_URL).',
    );

    test('draft and pins follow the page, saving is instant, and scrolling never re-renders React', async ({ page }) => {
        const { canvasId } = await openLiveReview(page);
        const frame = targetFrame(page);

        // 1. Draft a comment on an element further down the page.
        await frame.evaluate(() => window.scrollTo(0, 900));
        await page.getByRole('button', { name: 'Toggle browse and comment mode' }).click();
        await page.frameLocator('[data-testid="fixture-frame"]').locator('#middle').click();
        await expect(page.getByTestId('draft-anchor-form')).toBeVisible();

        // 2. The draft stays on its element while the reviewer scrolls.
        const draftBefore = await boxOf(page, 'draft-pin');
        await frame.evaluate(() => window.scrollBy(0, 150));
        await expect.poll(async () => Math.round((await boxOf(page, 'draft-pin')).y)).toBe(Math.round(draftBefore.y - 150));

        // 3. Sending shows the pin before the server answers, and the save is one request.
        await page.route('**/review/comment-threads', async (route) => {
            await new Promise((resolve) => setTimeout(resolve, 1_200));
            await route.continue();
        });
        const requests: string[] = [];
        page.on('request', (request) => {
            if (request.url().startsWith(appBaseUrl) && request.resourceType() !== 'image')
                requests.push(`${request.method()} ${new URL(request.url()).pathname}`);
        });
        await page.getByPlaceholder('Or type your comment here...').fill('Tighten the spacing here.');
        const saved = page.waitForResponse((response) => response.url().endsWith(`/canvases/${canvasId}/review/comment-threads`));
        const sentAt = Date.now();
        await page.getByTestId('draft-anchor-form').evaluate((form: HTMLFormElement) => form.requestSubmit());
        await expect(page.getByRole('button', { name: 'View thread', exact: true })).toBeVisible();
        expect(Date.now() - sentAt).toBeLessThan(1_000);
        await expect(page.getByTestId('draft-anchor-form')).toHaveCount(0);

        expect((await saved).status()).toBe(201);
        await expect(page.getByRole('button', { name: 'View thread 1' })).toBeVisible();
        await expect(page.getByRole('complementary', { name: 'Comments' })).toBeVisible();
        await page.waitForTimeout(2_500); // longer than the old 1.5 s follow-up reload
        // One create request; no review-page reload and no refetch of the new thread (opening it in the
        // sidebar still loads its activity history, which is expected).
        const saveTraffic = requests.filter(
            (entry) => entry.startsWith('POST') || entry.endsWith('/review') || /^GET \/review\/comment-threads\/[^/]+$/.test(entry),
        );
        expect(saveTraffic).toEqual([`POST /canvases/${canvasId}/review/comment-threads`]);

        // 4. Scrolling the page moves the pin frame by frame, with no React commit and no long task.
        await page.getByRole('button', { name: 'Toggle browse and comment mode' }).click();
        const pin = page.getByTestId('review-pin').first();
        // Opening the new comment scrolls the page to it; measure once that scroll has settled.
        const pinBefore = await settledBox(page, 'review-pin');
        await page.evaluate(() => {
            const w = window as unknown as { __longTasks: number; __pinMoves: number };
            w.__longTasks = 0;
            w.__pinMoves = 0;
            new PerformanceObserver((list) => {
                w.__longTasks += list.getEntries().length;
            }).observe({ type: 'longtask' });
            new MutationObserver((records) => {
                w.__pinMoves += records.length;
            }).observe(document.querySelector('[data-testid="review-pin"]')!, { attributes: true, attributeFilter: ['style'] });
        });
        const commitsBefore = await commits(page);
        // Down by 150 px keeps the pin inside the frame (further, and it parks on the frame's edge).
        await frame.evaluate(() => window.scrollBy({ top: 150, behavior: 'smooth' }));
        await expect.poll(async () => Math.round((await pin.boundingBox())!.y), { timeout: 5_000 }).toBe(Math.round(pinBefore.y - 150));
        await page.waitForTimeout(200);

        const stats = await page.evaluate(() => {
            const w = window as unknown as { __longTasks: number; __pinMoves: number };
            return { __longTasks: w.__longTasks, __pinMoves: w.__pinMoves };
        });
        expect(stats.__pinMoves).toBeGreaterThanOrEqual(5);
        expect(stats.__longTasks).toBe(0);
        expect((await commits(page)) - commitsBefore).toBe(0);
    });

    test('Alt+C pressed inside the framed page switches the review mode', async ({ page }) => {
        await openLiveReview(page);
        await page.frameLocator('[data-testid="fixture-frame"]').locator('#intro').click();
        await expect(page.getByTestId('comment-overlay')).toHaveCount(0);
        await page.keyboard.press('Alt+KeyC');
        await expect(page.getByTestId('comment-overlay')).toBeVisible();
        await page.keyboard.press('Escape');
        await page.keyboard.press('Alt+KeyC');
        await expect(page.getByTestId('comment-overlay')).toHaveCount(0);
    });

    test('other viewers get a new comment live, and the author is left out of its own broadcast', async ({ browser }) => {
        const ownerContext = await browser.newContext();
        const reviewerContext = await browser.newContext();
        try {
            const owner = await ownerContext.newPage();
            const reviewer = await reviewerContext.newPage();
            const { canvasId, reviewerId } = await openLiveReview(owner);
            expect((await reviewer.request.post(`${appBaseUrl}/_testing/login-user/${reviewerId}`)).ok()).toBeTruthy();
            await reviewer.goto(`${appBaseUrl}/canvases/${canvasId}/review`);
            await expect(reviewer.getByRole('button', { name: '0 comments' })).toBeVisible();
            await Promise.all([echoReady(owner, canvasId), echoReady(reviewer, canvasId)]);

            const ownerRequests: string[] = [];
            owner.on('request', (request) => ownerRequests.push(`${request.method()} ${new URL(request.url()).pathname}`));

            await owner.getByRole('button', { name: 'Toggle browse and comment mode' }).click();
            await owner.frameLocator('[data-testid="fixture-frame"]').locator('#intro').click();
            await owner.getByPlaceholder('Or type your comment here...').fill('Live for everyone else.');
            const sentAt = Date.now();
            await owner.getByTestId('draft-anchor-form').evaluate((form: HTMLFormElement) => form.requestSubmit());

            await expect(reviewer.getByRole('button', { name: '1 comment' })).toBeVisible();
            expect(Date.now() - sentAt).toBeLessThan(3_000);
            await expect(owner.getByRole('button', { name: 'View thread 1' })).toBeVisible();

            // The author's tab sent its socket id, so it neither refetches the thread nor reloads the page.
            await owner.waitForTimeout(2_500);
            expect(ownerRequests.filter((entry) => /^GET \/review\/comment-threads\/[^/]+$/.test(entry) || entry.endsWith('/review'))).toEqual([]);
        } finally {
            await ownerContext.close();
            await reviewerContext.close();
        }
    });
});
