import { expect, test } from '@playwright/test';

/*
 * A canvas in a public project, opened without a guest link: the visitor can read comments but sees no
 * comment, reply, reaction or finish controls, and the page makes no requests that fail for them.
 * Runs with the realtime E2E servers (CANVASCUE_RUN_REALTIME_E2E=1) or CANVASCUE_APP_URL.
 */

const appBaseUrl = process.env.CANVASCUE_APP_URL ?? 'http://127.0.0.1:8765';

test.describe('Public project, no guest link', () => {
    test.skip(
        process.env.CANVASCUE_RUN_REALTIME_E2E !== '1' && !process.env.CANVASCUE_APP_URL,
        'Requires a Laravel app server (realtime E2E configuration or CANVASCUE_APP_URL).',
    );

    test('the review page is view-only and nothing it loads is refused', async ({ browser, page }) => {
        const setup = await page.request.post(`${appBaseUrl}/_testing/setup-realtime-canvas`, { form: { project_visibility: 'public' } });
        expect(setup.ok()).toBeTruthy();
        const { canvas_id: canvasId } = (await setup.json()) as { canvas_id: string };
        const comment = await page.request.post(`${appBaseUrl}/_testing/canvases/${canvasId}/comment`, { data: { body: 'Visible to the public.' } });
        expect(comment.status()).toBe(204);

        const visitorContext = await browser.newContext();
        try {
            const visitor = await visitorContext.newPage();
            const refused: string[] = [];
            visitor.on('response', (response) => {
                if (response.url().startsWith(appBaseUrl) && response.status() >= 400)
                    refused.push(`${response.status()} ${new URL(response.url()).pathname}`);
            });

            await visitor.goto(`${appBaseUrl}/canvases/${canvasId}/review`);
            await expect(visitor.getByRole('heading', { name: 'Realtime E2E Canvas' })).toBeVisible();
            await expect(visitor.getByTestId('view-only-notice')).toBeVisible();
            await expect(visitor.getByRole('button', { name: 'Toggle browse and comment mode' })).toHaveCount(0);
            await expect(visitor.getByRole('button', { name: 'Finish review' })).toHaveCount(0);

            // Alt+C does nothing either.
            await visitor.keyboard.press('Alt+KeyC');
            await expect(visitor.getByTestId('comment-overlay')).toHaveCount(0);

            // The comment can be read, without a reply box or reactions.
            await visitor.getByRole('button', { name: '1 comment' }).click();
            const sidebar = visitor.getByRole('complementary', { name: 'Comments' });
            await sidebar.getByText('Visible to the public.', { exact: true }).first().click();
            await expect(sidebar.getByText('Visible to the public.', { exact: true }).first()).toBeVisible();
            await expect(sidebar.getByRole('textbox', { name: 'Reply' })).toHaveCount(0);
            await expect(sidebar.getByRole('button', { name: 'Add reaction' })).toHaveCount(0);

            await visitor.waitForTimeout(1_000);
            expect(refused).toEqual([]);
        } finally {
            await visitorContext.close();
            await page.request.delete(`${appBaseUrl}/_testing/realtime-canvas/${canvasId}`);
        }
    });
});

test.describe('Guest link while guest commenting is paused', () => {
    test.skip(
        process.env.CANVASCUE_RUN_REALTIME_E2E !== '1' && !process.env.CANVASCUE_APP_URL,
        'Requires a Laravel app server (realtime E2E configuration or CANVASCUE_APP_URL).',
    );

    test('the guest can read and finish, but sees no comment, reply or reaction controls', async ({ browser, page }) => {
        const setup = await page.request.post(`${appBaseUrl}/_testing/setup-realtime-canvas`, { form: { guest_commenting: 'off' } });
        expect(setup.ok()).toBeTruthy();
        const fixture = (await setup.json()) as { canvas_id: string; guest_token: string; guest_password: string };
        const comment = await page.request.post(`${appBaseUrl}/_testing/canvases/${fixture.canvas_id}/comment`, {
            data: { body: 'Feedback from the team.' },
        });
        expect(comment.status()).toBe(204);

        const guestContext = await browser.newContext();
        try {
            const guest = await guestContext.newPage();
            const refused: string[] = [];
            guest.on('response', (response) => {
                if (response.url().startsWith(appBaseUrl) && response.status() >= 400)
                    refused.push(`${response.status()} ${new URL(response.url()).pathname}`);
            });

            await guest.goto(`${appBaseUrl}/guest/c/${fixture.guest_token}`);
            await guest.getByLabel('Password').fill(fixture.guest_password);
            await guest.getByRole('button', { name: 'Unlock' }).click();
            await expect(guest.getByRole('heading', { name: 'Realtime E2E Canvas' })).toBeVisible();

            await expect(guest.getByTestId('view-only-notice')).toHaveText('Commenting is paused for this review');
            await expect(guest.getByRole('button', { name: 'Toggle browse and comment mode' })).toHaveCount(0);
            // Finishing the review is still allowed while commenting is paused.
            await expect(guest.getByRole('button', { name: 'Finish review' })).toBeVisible();

            await guest.keyboard.press('Alt+KeyC');
            await expect(guest.getByTestId('comment-overlay')).toHaveCount(0);

            await guest.getByRole('button', { name: '1 comment' }).click();
            const sidebar = guest.getByRole('complementary', { name: 'Comments' });
            await sidebar.getByText('Feedback from the team.', { exact: true }).first().click();
            await expect(sidebar.getByText('Feedback from the team.', { exact: true }).first()).toBeVisible();
            await expect(sidebar.getByRole('textbox', { name: 'Reply' })).toHaveCount(0);
            await expect(sidebar.getByRole('button', { name: 'Add reaction' })).toHaveCount(0);

            await guest.waitForTimeout(1_000);
            expect(refused).toEqual([]);
        } finally {
            await guestContext.close();
            await page.request.delete(`${appBaseUrl}/_testing/realtime-canvas/${fixture.canvas_id}`);
        }
    });
});
