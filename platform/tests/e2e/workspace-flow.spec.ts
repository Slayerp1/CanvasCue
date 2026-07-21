import { expect, Page, test } from '@playwright/test';

const appBaseUrl = process.env.CANVASCUE_APP_URL ?? 'http://127.0.0.1:8000';
const mailpitUrl = process.env.CANVASCUE_MAILPIT_URL ?? 'http://127.0.0.1:8025';

async function register(page: Page, name: string, email: string) {
    await page.goto(`${appBaseUrl}/register`);
    await page.getByPlaceholder('Full name').fill(name);
    await page.getByPlaceholder('email@example.com').fill(email);
    await page.getByPlaceholder('Password', { exact: true }).fill('Password123!');
    await page.getByPlaceholder('Confirm password').fill('Password123!');
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).toHaveURL(/dashboard/);
}

test('workspace onboarding, invitations, permissions, and isolation work end to end', async ({ browser, request }) => {
    test.skip(process.env.CANVASCUE_RUN_WORKSPACE_E2E !== '1', 'Requires the Laravel app, MySQL, Mailpit, and queue worker to be running.');
    const suffix = Date.now();
    const ownerEmail = `e2e.owner+${suffix}@example.test`;
    const memberEmail = `e2e.member+${suffix}@example.test`;
    const ownerContext = await browser.newContext();
    const memberContext = await browser.newContext();
    const ownerPage = await ownerContext.newPage();
    const memberPage = await memberContext.newPage();

    try {
        await register(ownerPage, 'E2E Owner', ownerEmail);
        await ownerPage.getByRole('button', { name: 'Select workspace' }).click();
        await ownerPage.getByText('Create new workspace', { exact: true }).click();
        const workspaceName = `E2E Workspace ${suffix}`;
        await ownerPage.getByLabel('Workspace name').fill(workspaceName);
        await ownerPage.getByRole('dialog').getByRole('button', { name: 'Create workspace' }).click();
        await expect(ownerPage.getByText(workspaceName, { exact: true })).toBeVisible();

        const ownerWorkspaceId = await ownerPage.evaluate(() => {
            const page = document.querySelector('#app')?.getAttribute('data-page');
            const props = page ? JSON.parse(page).props : null;
            return props?.auth?.workspaces?.[0]?.id ?? null;
        });
        expect(ownerWorkspaceId).toBeTruthy();

        await ownerPage.getByRole('button', { name: 'Invite member' }).click();
        await ownerPage.getByLabel('Email address').fill(memberEmail);
        await ownerPage.getByRole('dialog').getByRole('button', { name: 'Send invitation' }).click();

        let invitationUrl = '';
        for (let attempt = 0; attempt < 20 && !invitationUrl; attempt += 1) {
            const response = await request.get(`${mailpitUrl}/api/v1/messages`);
            const messages = (await response.json()).messages ?? [];
            const message = messages.find((item: { To: { Address: string }[] }) => item.To.some((recipient) => recipient.Address === memberEmail));
            if (message) {
                const detail = await (await request.get(`${mailpitUrl}/api/v1/message/${message.ID}`)).json();
                invitationUrl = detail.Text.match(/\( (http[^)]+)\)/)?.[1] ?? '';
            }
            if (!invitationUrl) await new Promise((resolve) => setTimeout(resolve, 250));
        }
        expect(invitationUrl, 'Mailpit invitation URL').toBeTruthy();

        await register(memberPage, 'E2E Member', memberEmail);
        await memberPage.goto(invitationUrl);
        await expect(memberPage).toHaveURL(/dashboard/);
        await expect(memberPage.getByText(workspaceName, { exact: true })).toBeVisible();
        await expect(memberPage.getByText('Member', { exact: true })).toBeVisible();
        await expect(memberPage.getByRole('button', { name: 'Invite member' })).toHaveCount(0);

        const switchResponse = await memberPage.request.post(`${appBaseUrl}/workspaces/${ownerWorkspaceId}/switch`);
        expect(switchResponse.status()).toBe(403);
    } finally {
        await ownerContext.close();
        await memberContext.close();
    }
});
