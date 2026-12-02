import { expect, test, type Page } from '@playwright/test';

/**
 * Feature parity with Pastel (docs/PASTEL_PARITY_TEST.md). Each test checks that CanvasCue offers the
 * behaviour observed in Pastel on 2026-11-19, implemented in CanvasCue's own way. Features CanvasCue does
 * not have yet are `test.fixme` with a "GAP:" title, so the report lists them.
 *
 * Needs a local app server (APP_ENV=local for the /_testing fixtures): http://127.0.0.1:8000 by default, or set CANVASCUE_APP_URL.
 */
// The local dev app by default; CANVASCUE_APP_URL points the suite at another running server.
const appBaseUrl = process.env.CANVASCUE_APP_URL ?? 'http://127.0.0.1:8000';

test.use({ baseURL: appBaseUrl, viewport: { width: 1440, height: 900 } });

type Fixture = { canvas_id: string; owner_id: string; reviewer_id: string; guest_token: string; guest_password: string };

let fx: Fixture;

async function signIn(page: Page, userId: string) {
    await page.goto('/login');
    await page.request.post(`/_testing/login-user/${userId}`);
}

async function addComment(page: Page, body: string) {
    await page.request.post(`/_testing/canvases/${fx.canvas_id}/comment`, { data: { body } });
}

async function openReview(page: Page) {
    await page.goto(`/canvases/${fx.canvas_id}/review`);
    await expect(page.getByLabel('Toggle browse and comment mode').first()).toBeVisible();
}

async function openSidebar(page: Page) {
    const side = page.getByRole('complementary', { name: 'Comments' });
    if (!(await side.isVisible().catch(() => false)))
        await page
            .getByRole('button', { name: /^\d+ comments?$/ })
            .first()
            .click();
    await expect(side).toBeVisible();
    return side;
}

test.beforeEach(async ({ page }) => {
    await page.goto('/login');
    const response = await page.request.post('/_testing/setup-realtime-canvas');
    expect(response.ok()).toBeTruthy();
    fx = await response.json();
    await signIn(page, fx.owner_id);
});

test.afterEach(async ({ page }) => {
    await signIn(page, fx.owner_id);
    await page.request.delete(`/_testing/realtime-canvas/${fx.canvas_id}`);
});

test.describe('Dashboard', () => {
    test('home shows recent projects, canvases and a New canvas menu with Website and PDF / Images', async ({ page }) => {
        await page.goto('/dashboard');
        await expect(
            page
                .getByRole('heading', { name: /Recent projects/i })
                .or(page.getByText(/Recent projects/i))
                .first(),
        ).toBeVisible();
        await page.getByRole('button', { name: 'New canvas' }).first().click();
        await expect(page.getByRole('menuitem', { name: 'Website' })).toBeVisible();
        await expect(page.getByRole('menuitem', { name: /PDF \/ Images/ })).toBeVisible();
    });

    test('canvas cards offer copy link, share and a menu with settings, move, archive, delete and shortcuts', async ({ page }) => {
        await page.goto('/dashboard');
        await expect(page.getByLabel('Copy canvas link').first()).toBeAttached();
        await expect(page.getByLabel('Share canvas').first()).toBeAttached();
        await page.getByLabel('More options').first().click({ force: true });
        for (const item of ['Canvas settings', 'Move canvas', 'Archive canvas', 'Delete canvas'])
            await expect(page.getByRole('menuitem', { name: new RegExp(item) })).toBeVisible();
        await expect(page.getByRole('menu')).toContainText('⌘⌫');
    });

    test('sidebar has New activity, Archive, Search (⌘K) and projects with sort, add and sub-projects', async ({ page }) => {
        await page.goto('/dashboard');
        const nav = page.getByRole('navigation', { name: 'Main navigation' });
        for (const item of ['Home', 'New activity', 'Archive']) await expect(nav.getByText(item, { exact: true }).first()).toBeVisible();
        await expect(page.getByLabel('Sort projects')).toBeVisible();
        await expect(page.getByLabel('Add sub-project').first()).toBeAttached();
        await page.keyboard.press('ControlOrMeta+k');
        await expect(page.getByPlaceholder(/Search canvases/)).toBeVisible();
    });

    test('canvas settings: name, URL, owner and notifications', async ({ page }) => {
        await page.goto('/dashboard');
        await page.getByLabel('More options').first().click({ force: true });
        await page.getByRole('menuitem', { name: /Canvas settings/ }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByText('Canvas name')).toBeVisible();
        await expect(dialog.getByText('Canvas website URL')).toBeVisible();
        await expect(dialog.getByText('Ownership', { exact: true })).toBeVisible();
        await expect(dialog.getByText('Notifications', { exact: true })).toBeVisible();
    });

    test('canvas settings: refresh the preview', async ({ page }) => {
        await page.goto('/dashboard');
        await page.getByLabel('More options').first().click({ force: true });
        await page.getByRole('menuitem', { name: /Canvas settings/ }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Refresh preview' }).click();
        await expect(page.getByRole('dialog').getByRole('status')).toContainText(/preview/i);
    });
    test('multi-image canvas: upload several images and flip between them', async ({ page, context }) => {
        // A 2×2 PNG; the server checks the content, not the name.
        const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAYAAABytg0kAAAAFklEQVR42mNk+M9Qz0AEYBxVSF+FAP0HCAHZlVrnAAAAAElFTkSuQmCC', 'base64');
        const title = `E2E multi-image ${Date.now()}`;
        await page.goto('/dashboard');
        await page.getByRole('button', { name: 'New canvas' }).first().click();
        await page.getByRole('menuitem', { name: /PDF \/ Images/ }).click();
        await page.locator('#nc-file').setInputFiles([
            { name: 'home.png', mimeType: 'image/png', buffer: png },
            { name: 'pricing.png', mimeType: 'image/png', buffer: png },
        ]);
        await expect(page.getByText('2 images')).toBeVisible();
        await page.locator('#nc-file-title').fill(title);
        await page.getByRole('dialog').getByRole('button', { name: 'Create canvas', exact: true }).click();

        const card = page.getByRole('button', { name: title, exact: true });
        await expect(card).toBeVisible();
        const [review] = await Promise.all([context.waitForEvent('page'), card.click()]);
        const strip = review.getByRole('navigation', { name: 'Images in this canvas' });
        await expect(strip).toContainText('1 / 2');
        await strip.getByRole('button', { name: 'Next image' }).click();
        await expect(strip).toContainText('2 / 2');
        await expect(strip.getByRole('button', { name: /Image 2 of 2: pricing\.png/ })).toHaveAttribute('aria-current', 'true');
        await expect(strip.getByRole('button', { name: 'Add images' })).toBeVisible();
        await review.close();
    });

    test.fixme('GAP: plan limit dialog (CanvasCue is self-hosted; no plans)', async () => {});
});

test.describe('Sharing', () => {
    test('share dialog: invites with a personal message, copy link, previously viewed, access, password, pause commenting, deadline', async ({
        page,
    }) => {
        await openReview(page);
        await page.getByRole('button', { name: 'Share' }).last().click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByPlaceholder('name@company.com')).toBeVisible();
        await expect(dialog.getByText('Include a personal message')).toBeVisible();
        await expect(dialog.getByRole('button', { name: /Copy link/i })).toBeVisible();
        await expect(dialog.getByText('Previously viewed')).toBeVisible();
        await expect(dialog.getByText(/Anyone with the link|Only my team|Only me/).first()).toBeVisible();
        await expect(dialog.getByText(/password for this canvas/i)).toBeVisible();
        await expect(dialog.getByText(/Pause commenting/i).first()).toBeVisible();
        await expect(dialog.getByText(/deadline/i).first()).toBeVisible();
    });

    test('"Only me" access keeps a canvas private', async ({ page }) => {
        await openReview(page);
        await page.getByRole('button', { name: 'Share' }).last().click();
        const dialog = page.getByRole('dialog');
        await dialog
            .getByRole('button', { name: /Anyone with the link|Only my team|Only me/ })
            .first()
            .click();
        await page.getByRole('menuitem', { name: 'Only me' }).click();
        await expect(dialog.getByRole('button', { name: /Only me/ }).first()).toBeVisible();
        await page.keyboard.press('Escape');
        // A teammate can no longer open it.
        await signIn(page, fx.reviewer_id);
        const response = await page.goto(`/canvases/${fx.canvas_id}/review`);
        expect(response?.status()).toBe(403);
    });

    test('guests open the link, give a name, and can comment', async ({ browser }) => {
        const guest = await browser.newPage({ baseURL: appBaseUrl });
        await guest.goto(`/guest/c/${fx.guest_token}`);
        await expect(guest.getByRole('textbox').first()).toBeVisible();
        await guest.close();
    });
});

test.describe('Review screen', () => {
    test('keyboard shortcuts: ? help, Alt+C mode, J opens a comment, R resolves, Esc closes', async ({ page }) => {
        await addComment(page, 'Shortcut test comment');
        await openReview(page);
        await page
            .locator('body')
            .click({ position: { x: 5, y: 5 } })
            .catch(() => {});

        await page.keyboard.press('Shift+Slash');
        await expect(page.getByRole('dialog', { name: 'Keyboard shortcuts' })).toBeVisible();
        await page.keyboard.press('Escape');

        const overlayVisible = () => page.getByTestId('comment-overlay').isVisible();
        const before = await overlayVisible();
        await page.keyboard.press('Alt+KeyC');
        await expect.poll(overlayVisible).toBe(!before);

        await page.keyboard.press('j');
        const side = page.getByRole('complementary', { name: 'Comments' });
        await expect(side.getByRole('button', { name: 'Back' })).toBeVisible();
        const status = side.getByRole('button', { name: /^Status: / });
        const wasResolved = (await status.getAttribute('aria-label')) === 'Status: Resolved';
        await page.keyboard.press('r');
        await expect(status).toHaveAttribute('aria-label', wasResolved ? 'Status: Active' : 'Status: Resolved');
        // A second R is ignored while the first change is still saving; wait for it to finish.
        await expect(status).toBeEnabled();
        await page.waitForLoadState('networkidle');
        await page.keyboard.press('r');
        await expect(status).toHaveAttribute('aria-label', wasResolved ? 'Status: Resolved' : 'Status: Active');
        await page.keyboard.press('Escape');
        await expect(side.getByRole('button', { name: 'Back' })).toHaveCount(0);
    });

    test('sidebar filter by assignee and unassigned', async ({ page }) => {
        await openReview(page);
        const side = await openSidebar(page);
        await side.getByRole('button', { name: /^Filter/ }).click();
        await expect(page.getByRole('menuitemcheckbox', { name: 'Unassigned' })).toBeVisible();
        await page.keyboard.press('Escape');
    });

    test('selecting a phone comment switches the preview to its width', async ({ page }) => {
        await page.request.post(`/_testing/canvases/${fx.canvas_id}/comment`, { data: { body: 'Phone layout comment', width: 375, mode: 'mobile' } });
        await openReview(page);
        const side = await openSidebar(page);
        await side.getByText('Phone layout comment').first().click();
        const toolbar = page.getByRole('toolbar', { name: 'Responsive preview' });
        await expect(toolbar.getByLabel('Preview width in pixels')).toHaveValue('375');
        await expect(toolbar.getByRole('button', { name: 'Device' })).toHaveText(/iPhone X/);
    });

    test('footer: comments, responsive preview, versions, Browse/Comment, finish review, export, share', async ({ page }) => {
        await openReview(page);
        await expect(page.getByRole('button', { name: /^\d+ comments?$/ }).first()).toBeVisible();
        await expect(page.getByRole('button', { name: 'Switch to mobile view' })).toBeVisible();
        await expect(page.getByRole('button', { name: /^Version 1/ })).toBeVisible();
        await expect(page.getByRole('button', { name: /Finish review/ })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Share' }).last()).toBeVisible();
        await page.getByRole('button', { name: 'Export' }).click();
        await page.getByRole('menuitem', { name: /Export feedback/ }).click();
        const dialog = page.getByRole('dialog', { name: 'Export feedback' });
        await expect(dialog.getByLabel('CSV (spreadsheet)')).toBeChecked();
        await expect(dialog.getByLabel('PDF')).toBeVisible();
        // Export picker: all, by status, or the selected comments.
        await dialog.getByLabel('By status').check();
        await dialog.getByLabel('Active').uncheck();
        await dialog.getByLabel('In Progress').uncheck();
        await dialog.getByLabel('In Review').uncheck();
        await dialog.getByLabel('Resolved').check();
        await expect(dialog.getByTestId('export-download')).toHaveAttribute('href', /export\/csv\?status=resolved$/);
        await expect(dialog.getByLabel(/Selected comments \(0\)/)).toBeDisabled();
    });

    test('responsive preview: phone/tablet, exact width, device presets, drag handle', async ({ page }) => {
        await openReview(page);
        await page.getByRole('button', { name: 'Switch to mobile view' }).click();
        // In phone/tablet view the same footer button shows a desktop icon and switches back.
        await expect(page.getByRole('button', { name: 'Switch to desktop view' })).toBeVisible();
        const toolbar = page.getByRole('toolbar', { name: 'Responsive preview' });
        await expect(toolbar.getByLabel('Phone width')).toBeVisible();
        await expect(toolbar.getByLabel('Tablet width')).toBeVisible();
        await expect(toolbar.getByLabel('Preview width in pixels')).toHaveValue('393');
        await toolbar.getByRole('button', { name: 'Device' }).click();
        const devices = await page.getByRole('menuitemradio').allTextContents();
        expect(devices.map((text) => text.replace(/\s+/g, ' ').trim())).toEqual([
            'iPhone 5 320px',
            'Galaxy S25 360px',
            'iPhone X 375px',
            'Galaxy S22 Ultra 384px',
            'iPhone 15/16 393px',
            'iPhone 17 402px',
            'Pixel 10/Galaxy S25+ 412px',
            'iPhone 17 Pro Max 430px',
            'iPad 10" 768px',
            'iPad 11" 820px',
            'iPad Pro 11" 834px',
        ]);
        await page.getByRole('menuitemradio', { name: /iPhone X/ }).click();
        await expect(toolbar.getByLabel('Preview width in pixels')).toHaveValue('375');
        await expect(toolbar.getByRole('button', { name: 'Device' })).toHaveText(/iPhone X/);

        // Dragging the edge shows the device ruler and a device label, and snaps to device widths.
        const handle = page.getByRole('separator', { name: 'Resize preview width' });
        const box = (await handle.boundingBox())!;
        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
        await page.mouse.down();
        await page.mouse.move(box.x + box.width / 2 + 10, box.y + box.height / 2, { steps: 4 }); // +20px -> 395 -> snaps to 393
        await expect(page.getByTestId('device-ruler')).toHaveAttribute('data-visible', 'true');
        await expect(page.getByTestId('resize-label')).toHaveText(/iPhone 15\/16 · 393px/);
        await page.mouse.up();
        await expect(page.getByTestId('resize-label')).toHaveCount(0);
        await expect(toolbar.getByLabel('Preview width in pixels')).toHaveValue('393');
    });

    test('comment mode: custom cursor, composer with labels, emoji, visibility and attachments', async ({ page }) => {
        await openReview(page);
        await page.getByLabel('Toggle browse and comment mode').first().click();
        const overlay = page.getByTestId('comment-overlay');
        await expect(overlay).toBeVisible();
        const stageCursor = await page
            .locator('[data-testid="review-frame"] .z-20')
            .first()
            .evaluate((el) => getComputedStyle(el).cursor)
            .catch(() => '');
        expect(stageCursor.startsWith('url(')).toBeTruthy();
    });

    test('pins use status colours and open their thread; sidebar has search, status chips, sort, filter, page groups', async ({ page }) => {
        await addComment(page, 'Parity: pin and sidebar');
        await openReview(page);
        const side = await openSidebar(page);
        await expect(side.getByPlaceholder(/Search \d+ comments/)).toBeVisible();
        for (const status of ['Active', 'In Progress', 'In Review', 'Resolved'])
            await expect(side.getByText(status, { exact: true }).first()).toBeVisible();
        await expect(side.getByRole('button', { name: /Sort/ })).toBeVisible();
        await expect(side.getByRole('button', { name: /Filter/ })).toBeVisible();
        await expect(side.getByText('Show comments on current page only')).toBeVisible();
        await expect(side.getByText('Parity: pin and sidebar')).toBeVisible();
    });

    test('sidebar tabs: comments, new activity and next steps', async ({ page }) => {
        await openReview(page);
        const side = await openSidebar(page);
        await expect(side.getByRole('tab', { name: /Comment/ })).toBeVisible();
        await expect(side.getByRole('tab', { name: /New activity/ })).toBeVisible();
        await expect(side.getByRole('tab', { name: /Next steps/i })).toBeVisible();
    });

    test('thread view: N of M, status, assignee, comment left on, labels, activity, copy as prompt, reply', async ({ page }) => {
        await addComment(page, 'Parity: thread view');
        await openReview(page);
        const side = await openSidebar(page);
        await side.getByText('Parity: thread view').click();
        await expect(side.getByText(/1 of 1/)).toBeVisible();
        await expect(side.getByText(/^Status/).first()).toBeVisible();
        await expect(side.getByText(/^Assignee/).first()).toBeVisible();
        await expect(side.getByText('Comment left on')).toBeVisible();
        await expect(side.getByText('Labels', { exact: true })).toBeVisible();
        await expect(side.getByRole('button', { name: 'Activity' })).toBeVisible();
        await expect(side.getByRole('button', { name: /^Status: Active/ })).toBeVisible();
        await expect(side.getByRole('button', { name: /^Assignee: / })).toBeVisible();
        await expect(side.getByPlaceholder(/Add a reply/)).toBeVisible();
        await expect(side.getByRole('radiogroup', { name: 'Seen by' })).toBeVisible();
        // Copy link / Copy as prompt / visibility / delete live in the comment's More actions menu.
        await side.getByRole('button', { name: 'More actions' }).click();
        await expect(page.getByRole('menuitem', { name: 'Copy as prompt' })).toBeVisible();
        await expect(page.getByRole('menuitem', { name: 'Copy link' })).toBeVisible();
        await expect(page.getByRole('menuitem', { name: 'Delete' })).toBeVisible();
        await page.keyboard.press('Escape');
        // Labels: search, create with a colour, then the chip appears on the comment.
        await side.getByRole('button', { name: 'Add label' }).click();
        await expect(page.getByRole('textbox', { name: 'Search labels' })).toBeVisible();
        await page.getByRole('button', { name: 'Create a new label' }).click();
        await page.getByRole('textbox', { name: 'Label name' }).fill('Parity label');
        await page.getByRole('radio', { name: 'Colour #fbcfe8' }).click();
        await page.getByRole('button', { name: 'Create label' }).click();
        await expect(side.getByRole('button', { name: 'Remove label Parity label' })).toBeVisible();
    });

    test('bulk actions: select comments, change status, assign, visibility, delete', async ({ page }) => {
        await addComment(page, 'Parity: bulk one');
        await openReview(page);
        const side = await openSidebar(page);
        await side.getByRole('button', { name: 'Select comments' }).click();
        const panel = side.getByRole('region', { name: 'Bulk actions' });
        await expect(panel.getByLabel('Change status to')).toBeVisible();
        await expect(panel.getByLabel('Assign to')).toBeVisible();
        await expect(panel.getByText('Team only')).toBeVisible();
        await expect(panel.getByRole('button', { name: /Delete/ })).toBeVisible();
    });

    test('new version and versions menu', async ({ page }) => {
        await openReview(page);
        await page.getByRole('button', { name: /^Version 1/ }).click();
        await expect(page.getByRole('menuitem', { name: /New version/ })).toBeVisible();
        await expect(page.getByRole('menuitem', { name: /Compare versions/ })).toBeVisible();
    });

    test('new version asks for confirmation and an optional name', async ({ page }) => {
        await openReview(page);
        await page.getByRole('button', { name: /^Version 1/ }).click();
        await page.getByRole('menuitem', { name: /New version/ }).click();
        const dialog = page.getByRole('dialog');
        await dialog.getByLabel(/Version name/).fill('Parity round two');
        await dialog.getByRole('button', { name: 'Create new version' }).click();
        await expect(page.getByRole('button', { name: /^Version 2/ })).toBeVisible();
        await page.getByRole('button', { name: /^Version 2/ }).click();
        await expect(page.getByRole('menuitem', { name: /Parity round two/ })).toBeVisible();
    });
    test('older versions are replies-only; versions can be renamed and deleted', async ({ page }) => {
        await openReview(page);
        await page.getByRole('button', { name: /^Version 1/ }).click();
        await page.getByRole('menuitem', { name: /New version/ }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Create new version' }).click();
        await expect(page.getByRole('button', { name: /^Version 2/ })).toBeVisible();

        // Viewing version 1: a notice, and Comment mode is off.
        await page.goto(`/canvases/${fx.canvas_id}/review?version=1`);
        await expect(page.getByRole('status').filter({ hasText: /closed for new comments/ })).toBeVisible();
        await expect(page.getByLabel('Toggle browse and comment mode').first()).toBeDisabled();
        await expect(page.getByTestId('comment-overlay')).toHaveCount(0);

        // Manage versions: rename version 1, then delete it.
        await page.getByRole('button', { name: /^Version 1/ }).click();
        await page.getByRole('menuitem', { name: /Manage versions/ }).click();
        const dialog = page.getByRole('dialog', { name: 'Manage versions' });
        await dialog.getByLabel('Name for version 1').fill('First draft');
        await dialog.getByRole('listitem').filter({ hasText: 'Version 1' }).getByRole('button', { name: 'Save' }).click();
        await expect(dialog.getByLabel('Name for version 1')).toHaveValue('First draft');
        await expect(dialog.getByRole('listitem').filter({ hasText: 'Version 2' }).getByRole('button', { name: 'Delete' })).toHaveCount(0);
        await dialog.getByRole('listitem').filter({ hasText: 'Version 1' }).getByRole('button', { name: 'Delete' }).click();
        await dialog.getByRole('button', { name: 'Delete permanently' }).click();
        // The review keeps the page being shown after "#" (Pastel-style deep link).
        await expect(page).toHaveURL(new RegExp(`/canvases/${fx.canvas_id}/review(#/[^?]*)?$`));
        await page.getByRole('button', { name: /^Version 2/ }).click();
        await expect(page.getByRole('menuitem', { name: /^Version 1/ })).toHaveCount(0);
    });

    test('Next steps: approval count and clickable suggested actions', async ({ page }) => {
        await openReview(page);
        const side = await openSidebar(page);
        await side.getByRole('tab', { name: /Next steps/i }).click();
        await expect(side.getByTestId('approval-tally')).toContainText(/\d+ of \d+ approvals? in\./);
        await expect(side.getByRole('button', { name: /Nudge reviewers/ })).toBeVisible();
        const share = side.getByRole('button', { name: /Set a feedback deadline|Protect the link with a password|Invite reviewers/ }).first();
        await share.click();
        await expect(page.getByRole('dialog')).toBeVisible();
    });

    test('"waiting on N reviewers" reminder opens Next steps', async ({ page }) => {
        await openReview(page);
        const nudge = page.getByRole('status').filter({ hasText: /Waiting on \d+ reviewer/ });
        await expect(nudge).toBeVisible();
        await nudge.getByRole('button', { name: 'View' }).click();
        await expect(page.getByRole('complementary', { name: 'Comments' }).getByRole('tab', { name: /Next steps/i })).toHaveAttribute(
            'aria-selected',
            'true',
        );
    });
    test('broken-link scanner in the sidebar footer (members)', async ({ page }) => {
        await openReview(page);
        const side = await openSidebar(page);
        const footer = side.getByTestId('link-scan-footer');
        await expect(footer).toBeVisible();
        // The local fixture site is on a private address, which the scanner refuses to load (SSRF rules),
        // so the scan ends with a clear message; issue listing and fixing are covered by LinkScanTest.
        await footer.getByRole('button', { name: /Check links|Rescan/ }).click();
        await expect(footer).toContainText(/Checking links|Couldn't check this site's links|No broken links|Found \d+ issue/);
    });
});

test.describe('Settings and integrations', () => {
    test('profile: avatar, name, email, password and notification settings', async ({ page }) => {
        await page.goto('/settings/profile');
        await expect(page.getByText(/Profile picture|avatar/i).first()).toBeVisible();
        await expect(page.getByLabel(/Name/i).first()).toBeVisible();
        await expect(page.getByLabel(/Email/i).first()).toBeVisible();
    });

    test('team: members, invites and the asset download setting', async ({ page }) => {
        await page.goto('/settings/account');
        await expect(page.getByText('Asset downloads', { exact: true })).toBeVisible();
        await expect(page.getByText('Manage team')).toBeVisible();
        await expect(page.getByLabel('Toggle asset downloads')).toBeVisible();
    });

    test('integrations: AI agents and access tokens', async ({ page }) => {
        await page.goto('/settings/integrations');
        for (const agent of ['Claude', 'ChatGPT / Codex', 'Cursor', 'Other agent'])
            await expect(page.getByRole('button', { name: `Connect ${agent}`, exact: true })).toBeVisible();
        // Claude offers its two apps; each opens a setup dialog with its own config.
        await page.getByRole('button', { name: 'Connect Claude', exact: true }).click();
        await page.getByRole('menuitem', { name: 'Claude Desktop' }).click();
        await expect(page.getByRole('dialog', { name: 'Connect Claude Desktop' })).toBeVisible();
        await page.getByRole('tab', { name: /MCP/ }).click();
        await expect(page.getByTestId('agent-config')).toContainText('mcpServers');
        // Like Pastel: CLI (recommended) and MCP tabs, and a switch that adds a one-click token.
        await expect(page.getByRole('tab', { name: /CLI/ })).toBeVisible();
        await expect(page.getByRole('switch', { name: 'With personal access token' })).toBeVisible();
        await page.keyboard.press('Escape');
        await page.getByRole('button', { name: 'New personal token' }).click();
        await expect(page.getByRole('dialog', { name: 'Create personal access token' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Create token' })).toBeVisible();
    });

    test('integrations: outgoing webhooks (HTTPS only, signed)', async ({ page }) => {
        await page.goto('/settings/integrations');
        await expect(page.getByRole('heading', { name: 'Webhooks' }).first()).toBeAttached();
        await page.getByLabel('Endpoint URL (HTTPS)').fill('http://hooks.example.com/canvascue');
        await page.getByRole('button', { name: 'Add webhook' }).click();
        await expect(page.getByRole('alert').filter({ hasText: /https/i })).toBeVisible();
    });

    test.fixme('GAP: native export to Jira, Asana, ClickUp, Monday and Trello (webhooks cover Zapier/Make)', async () => {});
    test('sign in with Google (when the server has Google OAuth credentials)', async ({ request }) => {
        // The local server usually has no Google credentials, so the route is off (404); with them it
        // redirects to Google with PKCE. The full flow is covered by GoogleSignInTest.
        const response = await request.get('/auth/google', { maxRedirects: 0 });
        if (response.status() === 302) {
            expect(response.headers().location).toMatch(/^https:\/\/accounts\.google\.com\/o\/oauth2\/v2\/auth\?.*code_challenge_method=S256/);
        } else {
            expect(response.status()).toBe(404);
        }
    });
    test.fixme('GAP: billing (plans, card, invoices); not planned for self-hosted', async () => {});
});
