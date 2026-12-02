import { expect, Page, test } from '@playwright/test';

/*
 * Switching a comment between "Everyone" and "Team only" from the comment's More actions menu: the owner
 * sees the Team only badge, and a guest-link reviewer stops seeing the comment until it is shown to
 * everyone again. Runs with the realtime E2E servers (CANVASCUE_RUN_REALTIME_E2E=1) or CANVASCUE_APP_URL.
 */

const appBaseUrl = process.env.CANVASCUE_APP_URL ?? 'http://127.0.0.1:8765';
const body = 'Spacing feedback for the team.';

async function openGuest(guest: Page, token: string, password: string) {
    await guest.goto(`${appBaseUrl}/guest/c/${token}`);
    const unlock = guest.getByRole('button', { name: 'Unlock' });
    if (await unlock.isVisible()) {
        await guest.getByLabel('Password').fill(password);
        await unlock.click();
    }
    await expect(guest.getByRole('heading', { name: 'Realtime E2E Canvas' })).toBeVisible();
}

test.describe('Team-only comments', () => {
    test.skip(
        process.env.CANVASCUE_RUN_REALTIME_E2E !== '1' && !process.env.CANVASCUE_APP_URL,
        'Requires a Laravel app server (realtime E2E configuration or CANVASCUE_APP_URL).',
    );

    test('a member can hide a comment from guests and show it again', async ({ browser, page }) => {
        const setup = await page.request.post(`${appBaseUrl}/_testing/setup-realtime-canvas`);
        expect(setup.ok()).toBeTruthy();
        const fixture = (await setup.json()) as { canvas_id: string; guest_token: string; guest_password: string };
        expect((await page.request.post(`${appBaseUrl}/_testing/canvases/${fixture.canvas_id}/comment`, { data: { body } })).status()).toBe(204);

        const guestContext = await browser.newContext();
        try {
            const guest = await guestContext.newPage();
            await openGuest(guest, fixture.guest_token, fixture.guest_password);
            await expect(guest.getByRole('button', { name: '1 comment' })).toBeVisible();

            // The owner opens the comment and makes it team-only.
            await page.goto(`${appBaseUrl}/canvases/${fixture.canvas_id}/review`);
            await page.getByRole('button', { name: '1 comment' }).click();
            const sidebar = page.getByRole('complementary', { name: 'Comments' });
            await sidebar.getByText(body, { exact: true }).first().click();
            await sidebar.getByRole('button', { name: 'More actions' }).click();
            await page.getByRole('menuitem', { name: 'Make team-only' }).click();
            await expect(sidebar.getByText('Team only', { exact: true }).first()).toBeVisible();

            // Guests no longer see it.
            await openGuest(guest, fixture.guest_token, fixture.guest_password);
            await expect(guest.getByRole('button', { name: '0 comments' })).toBeVisible();
            await expect(guest.getByText(body)).toHaveCount(0);

            // Shown to everyone again.
            await sidebar.getByRole('button', { name: 'More actions' }).click();
            await page.getByRole('menuitem', { name: 'Show to everyone' }).click();
            await expect(sidebar.getByText('Team only', { exact: true })).toHaveCount(0);

            await openGuest(guest, fixture.guest_token, fixture.guest_password);
            await expect(guest.getByRole('button', { name: '1 comment' })).toBeVisible();
        } finally {
            await guestContext.close();
            await page.request.delete(`${appBaseUrl}/_testing/realtime-canvas/${fixture.canvas_id}`);
        }
    });
});
