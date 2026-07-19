import { expect, test } from '@playwright/test';

test('local review harness supports Browse and Comment mode behavior', async ({ page }) => {
    await page.goto('/review-harness');

    await expect(page.getByRole('heading', { name: 'Review Fixture Harness' })).toBeVisible();

    const targetFrame = page.frameLocator('[data-testid="fixture-frame"]');
    await expect(targetFrame.getByRole('heading', { name: 'Frame Allowed Fixture' })).toBeVisible();

    const overlay = page.getByTestId('comment-overlay');
    await expect(overlay).not.toBeVisible();

    await page.getByRole('button', { name: 'Comment' }).click();
    await expect(overlay).toBeVisible();

    await overlay.click({ position: { x: 24, y: 32 } });
    await expect(page.getByTestId('last-comment-click')).toContainText('Draft anchor at 24, 32');

    await page.getByRole('button', { name: 'Browse' }).click();
    await expect(overlay).not.toBeVisible();
});

test('local fixture server exposes deterministic iframe blocking headers', async ({ request }) => {
    const denied = await request.get('/x-frame-deny');
    expect(denied.status()).toBe(200);
    expect(denied.headers()['x-frame-options']).toBe('DENY');

    const cspDenied = await request.get('/csp-frame-deny');
    expect(cspDenied.status()).toBe(200);
    expect(cspDenied.headers()['content-security-policy']).toBe("frame-ancestors 'none'");
});
