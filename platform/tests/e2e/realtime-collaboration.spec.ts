import { Browser, BrowserContext, expect, Page, test } from '@playwright/test';

const appBaseUrl = 'http://127.0.0.1:8765';

type RealtimeFixture = {
    canvas_id: string;
    project_id: string;
    owner_id: string;
    reviewer_id: string;
    invitation_id: string;
    guest_token: string;
    guest_password: string;
};

async function connectionStatus(page: Page): Promise<string | null> {
    return page.evaluate(() => window.Echo?.connector.connectionStatus() ?? null);
}

async function presenceSubscribed(page: Page, canvasId: string): Promise<boolean> {
    return page.evaluate((publicId) => {
        const connector = window.Echo?.connector as unknown as {
            channels?: Record<string, { subscription?: { subscribed?: boolean } }>;
        };

        return connector.channels?.['presence-canvas.' + publicId]?.subscription?.subscribed ?? false;
    }, canvasId);
}

async function approveReview(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Finish review' }).click();
    await page.getByRole('dialog', { name: 'Finish review' }).getByRole('button', { name: 'Approve version' }).click();
}

async function cleanupRealtimeFixture(page: Page, canvasId: string): Promise<void> {
    const response = await page.request.delete(appBaseUrl + '/_testing/realtime-canvas/' + canvasId);

    expect(response.status()).toBe(204);

    const verification = await page.request.delete(appBaseUrl + '/_testing/realtime-canvas/' + canvasId);
    expect(verification.status()).toBe(404);
}

async function createRealtimeFixture(browser: Browser): Promise<{
    fixture: RealtimeFixture;
    ownerContext: BrowserContext;
    reviewerContext: BrowserContext;
    ownerPage: Page;
    reviewerPage: Page;
}> {
    const ownerContext = await browser.newContext();
    const reviewerContext = await browser.newContext();
    const ownerPage = await ownerContext.newPage();
    const reviewerPage = await reviewerContext.newPage();
    const setupResponse = await ownerPage.request.post(`${appBaseUrl}/_testing/setup-realtime-canvas`);

    expect(setupResponse.ok()).toBeTruthy();

    const fixture = (await setupResponse.json()) as RealtimeFixture;
    const reviewerLogin = await reviewerPage.request.post(`${appBaseUrl}/_testing/login-user/${fixture.reviewer_id}`);

    expect(reviewerLogin.ok()).toBeTruthy();

    await Promise.all([
        ownerPage.goto(`${appBaseUrl}/canvases/${fixture.canvas_id}/review`),
        reviewerPage.goto(`${appBaseUrl}/canvases/${fixture.canvas_id}/review`),
    ]);
    await Promise.all([
        expect(ownerPage.getByRole('heading', { name: 'Realtime E2E Canvas' })).toBeVisible(),
        expect(reviewerPage.getByRole('heading', { name: 'Realtime E2E Canvas' })).toBeVisible(),
    ]);
    await Promise.all([
        expect.poll(() => connectionStatus(ownerPage)).toBe('connected'),
        expect.poll(() => connectionStatus(reviewerPage)).toBe('connected'),
        expect.poll(() => presenceSubscribed(ownerPage, fixture.canvas_id)).toBe(true),
        expect.poll(() => presenceSubscribed(reviewerPage, fixture.canvas_id)).toBe(true),
    ]);

    return { fixture, ownerContext, reviewerContext, ownerPage, reviewerPage };
}

test.describe('Realtime collaboration', () => {
    test.skip(process.env.CANVASCUE_RUN_REALTIME_E2E !== '1', 'Requires Laravel and Reverb with the realtime E2E credentials.');

    test('delivers comments and review lifecycle changes to a second browser', async ({ browser }) => {
        const session = await createRealtimeFixture(browser);
        const commentBody = `Realtime comment ${Date.now()}`;

        try {
            await session.reviewerPage.getByRole('button', { name: '0 comments' }).click();
            await session.ownerPage.getByRole('button', { name: 'Toggle browse and comment mode' }).click();
            await session.ownerPage.frameLocator('[data-testid="fixture-frame"]').getByRole('heading', { name: 'Bridge Target Fixture' }).click();
            await session.ownerPage.getByPlaceholder('Or type your comment here...').fill(commentBody);
            const commentResponsePromise = session.ownerPage.waitForResponse(
                (response) =>
                    response.url().endsWith(`/canvases/${session.fixture.canvas_id}/review/comment-threads`) &&
                    response.request().method() === 'POST',
            );
            const commentDeliveryStartedAt = Date.now();
            await session.ownerPage.getByTestId('draft-anchor-form').evaluate((form: HTMLFormElement) => form.requestSubmit());
            expect((await commentResponsePromise).status()).toBeLessThan(400);

            await expect(session.reviewerPage.getByText(commentBody, { exact: true })).toBeVisible();
            expect(Date.now() - commentDeliveryStartedAt).toBeLessThan(1_000);

            await approveReview(session.ownerPage);
            const finishDeliveryStartedAt = Date.now();
            await expect(session.reviewerPage.getByRole('button', { name: 'Reopen review' })).toBeVisible();
            expect(Date.now() - finishDeliveryStartedAt).toBeLessThan(1_000);

            await session.ownerPage.getByRole('button', { name: 'Reopen review' }).click();
            await expect(session.reviewerPage.getByRole('button', { name: 'Finish review' })).toBeVisible();
        } finally {
            await cleanupRealtimeFixture(session.ownerPage, session.fixture.canvas_id);
            await session.ownerContext.close();
            await session.reviewerContext.close();
        }
    });

    test('shows who else is viewing the canvas and removes them when they leave', async ({ browser }) => {
        const session = await createRealtimeFixture(browser);

        try {
            await expect(session.ownerPage.getByRole('group', { name: 'Realtime E2E Reviewer is also viewing' })).toBeVisible();
            await expect(session.reviewerPage.getByRole('group', { name: 'Realtime E2E Owner is also viewing' })).toBeVisible();

            await session.reviewerPage.close();

            await expect(session.ownerPage.getByTestId('presence-avatars')).toHaveCount(0);
        } finally {
            await cleanupRealtimeFixture(session.ownerPage, session.fixture.canvas_id);
            await session.ownerContext.close();
            await session.reviewerContext.close();
        }
    });

    test('reloads authoritative state after reconnecting across a missed event', async ({ browser }) => {
        const session = await createRealtimeFixture(browser);

        try {
            await session.reviewerPage.evaluate(() => {
                window.dispatchEvent(new Event('offline'));
                window.Echo?.disconnect();
            });
            await expect.poll(() => connectionStatus(session.reviewerPage)).not.toBe('connected');

            await approveReview(session.ownerPage);
            await expect(session.ownerPage.getByRole('button', { name: 'Reopen review' })).toBeVisible();

            await session.reviewerPage.evaluate(() => window.Echo?.connect());
            await expect.poll(() => connectionStatus(session.reviewerPage)).toBe('connected');
            await session.reviewerPage.evaluate(() => window.dispatchEvent(new Event('online')));
            await expect(session.reviewerPage.getByRole('button', { name: 'Reopen review' })).toBeVisible();
        } finally {
            await cleanupRealtimeFixture(session.ownerPage, session.fixture.canvas_id);
            await session.ownerContext.close();
            await session.reviewerContext.close();
        }
    });

    test('disconnects a revoked reviewer and denies the canvas subscription on reconnect', async ({ browser }) => {
        const session = await createRealtimeFixture(browser);

        try {
            await session.reviewerPage.getByRole('button', { name: '0 comments' }).click();
            const revokeResponse = await session.ownerPage.request.post(
                `${appBaseUrl}/_testing/projects/${session.fixture.project_id}/restrict-to-owner`,
            );

            expect(revokeResponse.ok()).toBeTruthy();

            const commentBody = `Post-revocation comment ${Date.now()}`;
            const commentResponse = await session.ownerPage.request.post(`${appBaseUrl}/_testing/canvases/${session.fixture.canvas_id}/comment`, {
                data: { body: commentBody },
            });
            expect(commentResponse.ok()).toBeTruthy();

            await expect(session.ownerPage.getByRole('button', { name: '1 comment' })).toBeVisible();
            await expect(session.reviewerPage.getByRole('button', { name: '0 comments' })).toBeVisible();
            await expect(session.reviewerPage.getByText(commentBody, { exact: true })).toHaveCount(0);

            const reviewResponse = await session.reviewerPage.request.get(`${appBaseUrl}/canvases/${session.fixture.canvas_id}/review`, {
                headers: { Accept: 'application/json' },
            });
            expect(reviewResponse.status()).toBe(403);
        } finally {
            await cleanupRealtimeFixture(session.ownerPage, session.fixture.canvas_id);
            await session.ownerContext.close();
            await session.reviewerContext.close();
        }
    });

    test('supports an invited guest comment and approval journey, then denies revoked access', async ({ browser }) => {
        const session = await createRealtimeFixture(browser);
        const guestContext = await browser.newContext();
        const guestPage = await guestContext.newPage();
        const commentBody = `Guest review comment ${Date.now()}`;

        try {
            await guestPage.goto(`${appBaseUrl}/guest/c/${session.fixture.guest_token}`);
            await expect(guestPage.getByRole('heading', { name: 'Protected Canvas' })).toBeVisible();
            await guestPage.getByLabel('Password').fill(session.fixture.guest_password);
            await guestPage.getByRole('button', { name: 'Unlock' }).click();
            await expect(guestPage.getByRole('heading', { name: 'Realtime E2E Canvas' })).toBeVisible();

            // Member-only controls must not be offered to guests.
            await expect(guestPage.getByRole('button', { name: 'Share' })).toHaveCount(0);
            await expect(guestPage.getByRole('button', { name: 'Export' })).toHaveCount(0);
            await expect(guestPage.getByRole('link', { name: 'Dashboard' })).toHaveCount(0);
            await expect(guestPage.getByRole('link', { name: 'Canvas details' })).toHaveCount(0);
            await expect(guestPage.getByRole('button', { name: /^Version / })).toHaveCount(0);

            await guestPage.getByRole('button', { name: 'Toggle browse and comment mode' }).click();
            // A guest names themselves before their first comment.
            const nameDialog = guestPage.getByRole('dialog', { name: "Who's leaving feedback?" });
            await expect(nameDialog).toBeVisible();
            await nameDialog.getByLabel('Your name').fill('Realtime E2E Guest');
            await nameDialog.getByRole('button', { name: 'Continue' }).click();
            await expect(nameDialog).toHaveCount(0);
            await expect(guestPage.getByTestId('comment-overlay')).toBeVisible();
            const targetFrame = guestPage.frameLocator('[data-testid="fixture-frame"]');
            await expect(targetFrame.getByTestId('scroll-button')).toBeVisible();
            await targetFrame.getByRole('heading', { name: 'Bridge Target Fixture' }).click();
            await guestPage.getByPlaceholder('Or type your comment here...').fill(commentBody);
            const commentResponsePromise = guestPage.waitForResponse(
                (response) => response.url().endsWith('/threads') && response.request().method() === 'POST',
            );
            await guestPage.getByTestId('draft-anchor-form').evaluate((form: HTMLFormElement) => form.requestSubmit());
            expect((await commentResponsePromise).status()).toBeLessThan(400);

            await expect(session.ownerPage.getByRole('button', { name: '1 comment' })).toBeVisible();
            await session.ownerPage.getByRole('button', { name: '1 comment' }).click();
            await expect(session.ownerPage.getByText(commentBody, { exact: true })).toBeVisible();

            // Posting opens the new comment in the guest's sidebar: they can reply, but status and assignee are read-only.
            const guestSidebar = guestPage.getByRole('complementary', { name: 'Comments' });
            await expect(guestSidebar.getByText(commentBody, { exact: true }).first()).toBeVisible();
            await expect(guestSidebar.getByRole('button', { name: 'Reply' })).toBeVisible();
            await expect(guestSidebar.getByRole('button', { name: /^(Status|Assignee): / })).toHaveCount(0);
            await expect(guestSidebar.getByRole('button', { name: 'Add label' })).toHaveCount(0);
            await guestSidebar.getByRole('button', { name: 'Back' }).click();
            await guestSidebar.getByRole('button', { name: 'Close comments' }).click();

            await approveReview(guestPage);
            await expect(session.ownerPage.getByRole('button', { name: 'Reopen review' })).toBeVisible();

            const revokeResponse = await session.ownerPage.request.post(`${appBaseUrl}/_testing/invitations/${session.fixture.invitation_id}/revoke`);
            expect(revokeResponse.ok()).toBeTruthy();

            const revokedResponse = await guestPage.goto(`${appBaseUrl}/guest/c/${session.fixture.guest_token}`);
            expect(revokedResponse?.status()).toBe(404);
        } finally {
            await cleanupRealtimeFixture(session.ownerPage, session.fixture.canvas_id);
            await guestContext.close();
            await session.ownerContext.close();
            await session.reviewerContext.close();
        }
    });
});
