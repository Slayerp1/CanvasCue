import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page, type TestInfo } from '@playwright/test';

type AccessibilityFixture = {
    canvas_id: string;
};

const auditedJourneys = [
    { name: 'dashboard', path: '/dashboard' },
    { name: 'activity', path: '/activity' },
    { name: 'notifications', path: '/notifications' },
    { name: 'profile settings', path: '/settings/profile' },
] as const;

async function setupFixture(page: Page): Promise<AccessibilityFixture> {
    const response = await page.request.post('/_testing/setup-realtime-canvas');
    expect(response.ok()).toBeTruthy();

    return (await response.json()) as AccessibilityFixture;
}

async function cleanupFixture(page: Page, canvasId: string): Promise<void> {
    const response = await page.request.delete(`/_testing/realtime-canvas/${canvasId}`);
    expect(response.ok()).toBeTruthy();
}

async function auditPage(page: Page, name: string, testInfo: TestInfo) {
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .exclude('[data-testid="fixture-frame"]')
        .analyze();

    await testInfo.attach(`axe-${name.replaceAll(' ', '-')}.json`, {
        body: JSON.stringify(results.violations, null, 2),
        contentType: 'application/json',
    });

    return results.violations.filter((violation) => violation.impact === 'critical' || violation.impact === 'serious');
}

async function expectNoHorizontalPageOverflow(page: Page, path: string) {
    const dimensions = await page.evaluate(() => ({
        viewport: document.documentElement.clientWidth,
        content: document.documentElement.scrollWidth,
        overflowing: Array.from(document.querySelectorAll<HTMLElement>('body *'))
            .filter((element) => {
                const rect = element.getBoundingClientRect();
                return rect.right > document.documentElement.clientWidth + 1 || rect.left < -1;
            })
            .slice(0, 5)
            .map((element) => ({
                tag: element.tagName.toLowerCase(),
                className: element.className,
                left: element.getBoundingClientRect().left,
                right: element.getBoundingClientRect().right,
            })),
    }));

    expect(dimensions.content, `${path}: ${JSON.stringify(dimensions.overflowing)}`).toBeLessThanOrEqual(dimensions.viewport + 1);
}

async function expectVisibleFocusIndicator(page: Page) {
    const focusStyle = await page.evaluate(() => {
        const element = document.activeElement;
        if (!(element instanceof HTMLElement)) return null;

        const style = window.getComputedStyle(element);
        return {
            outlineStyle: style.outlineStyle,
            outlineWidth: Number.parseFloat(style.outlineWidth),
            boxShadow: style.boxShadow,
        };
    });

    expect(focusStyle).not.toBeNull();
    expect(
        (focusStyle?.outlineStyle !== 'none' && (focusStyle?.outlineWidth ?? 0) >= 2) ||
            (focusStyle?.boxShadow !== 'none' && focusStyle?.boxShadow !== ''),
    ).toBeTruthy();
}

test.describe('WCAG 2.2 AA accessibility baseline', () => {
    test.skip(process.env.CANVASCUE_RUN_ACCESSIBILITY_E2E !== '1', 'Requires the Laravel accessibility E2E server.');

    let fixture: AccessibilityFixture;

    test.beforeEach(async ({ page }) => {
        fixture = await setupFixture(page);
    });

    test.afterEach(async ({ page }) => {
        await cleanupFixture(page, fixture.canvas_id);
    });

    test('has no critical or serious automated violations in key journeys', async ({ browser, page }, testInfo) => {
        const failures: Array<{ journey: string; violations: Awaited<ReturnType<typeof auditPage>> }> = [];
        const anonymousContext = await browser.newContext({ baseURL: String(testInfo.project.use.baseURL) });
        const anonymousPage = await anonymousContext.newPage();

        await anonymousPage.goto('/login');
        await anonymousPage.waitForLoadState('networkidle');
        const loginViolations = await auditPage(anonymousPage, 'login', testInfo);
        if (loginViolations.length > 0) {
            failures.push({ journey: 'login', violations: loginViolations });
        }
        await anonymousContext.close();

        for (const journey of [...auditedJourneys, { name: 'review surface', path: `/canvases/${fixture.canvas_id}/review` }]) {
            await page.goto(journey.path);
            await page.waitForLoadState('networkidle');

            const violations = await auditPage(page, journey.name, testInfo);
            if (violations.length > 0) {
                failures.push({ journey: journey.name, violations });
            }
        }

        expect(
            failures.flatMap(({ journey, violations }) =>
                violations.map((violation) => ({
                    journey,
                    rule: violation.id,
                    impact: violation.impact,
                    nodes: violation.nodes.length,
                    targets: violation.nodes.map((node) => node.target.join(' > ')),
                })),
            ),
        ).toEqual([]);
    });

    test('supports keyboard access to search and review mode controls', async ({ page }) => {
        await page.goto('/dashboard');
        await page.keyboard.press('Control+k');

        const searchDialog = page.getByRole('dialog');
        const searchInput = page.getByPlaceholder('Search canvases, projects, comments, and people...');
        await expect(searchDialog).toBeVisible();
        await expect(searchInput).toBeFocused();

        await page.keyboard.press('Escape');
        await expect(searchDialog).toBeHidden();

        await page.goto(`/canvases/${fixture.canvas_id}/review`);
        const modeToggle = page.getByRole('button', { name: 'Toggle browse and comment mode' });
        await modeToggle.focus();
        await expect(modeToggle).toBeFocused();

        await page.keyboard.press('Enter');
        await expect(page.getByTestId('comment-overlay')).toBeVisible();

        await modeToggle.focus();
        await page.keyboard.press('Space');
        await expect(page.getByTestId('comment-overlay')).toBeHidden();
    });

    test('provides names for profile upload and notification controls', async ({ page }) => {
        await page.goto('/settings/profile');

        await expect(page.getByLabel('Profile picture')).toHaveAttribute('type', 'file');
        await expect(page.getByRole('switch', { name: 'Enable email notifications' })).toBeVisible();
        await expect(page.getByRole('switch', { name: 'Enable client email notifications' })).toBeVisible();
        await expect(page.getByRole('combobox', { name: 'Email notification frequency', exact: true })).toBeVisible();
        await expect(page.getByRole('combobox', { name: 'Client email notification frequency', exact: true })).toBeVisible();
    });

    test('reflows key pages without horizontal page scrolling at 320 CSS pixels', async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 800 });

        for (const path of ['/dashboard', '/activity', '/notifications', '/settings/profile', `/canvases/${fixture.canvas_id}/review`]) {
            await page.goto(path);
            await expectNoHorizontalPageOverflow(page, path);
        }
    });

    test('retains content and controls when text is resized to 200 percent', async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 800 });

        for (const path of ['/dashboard', '/settings/profile']) {
            await page.goto(path);
            await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
            await expectNoHorizontalPageOverflow(page, path);
        }

        await expect(page.getByRole('button', { name: 'Save changes' })).toBeVisible();
    });

    test('shows focus indicators on primary keyboard controls', async ({ page }) => {
        await page.goto('/dashboard');
        const searchButton = page.getByRole('button', { name: 'Search (⌘K)' });
        await searchButton.focus();
        await expect(searchButton).toBeFocused();
        await expectVisibleFocusIndicator(page);

        await page.goto(`/canvases/${fixture.canvas_id}/review`);
        const modeToggle = page.getByRole('button', { name: 'Toggle browse and comment mode' });
        await modeToggle.focus();
        await expect(modeToggle).toBeFocused();
        await expectVisibleFocusIndicator(page);
    });

    test('honors the reduced-motion preference for interface transitions', async ({ page }) => {
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.goto('/dashboard');

        const transitionDuration = await page.getByRole('button', { name: 'New canvas' }).evaluate((element) => {
            return window.getComputedStyle(element).transitionDuration;
        });

        expect(transitionDuration.split(',').every((duration) => Number.parseFloat(duration) <= 0.01)).toBeTruthy();
    });
});
