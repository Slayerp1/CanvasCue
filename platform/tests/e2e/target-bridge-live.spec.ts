import { expect, Page, test } from '@playwright/test';

/*
 * The injected target bridge (TargetBridgeScript.php), served by the fixture server on a long page and
 * framed by a stand-in review shell on another origin. Covers the performance model in
 * docs/research/PASTEL_COMMENTING_PERFORMANCE_ANALYSIS.md: per-frame diffed positions, transform-moved
 * elements, the draft anchor, comment-mode input capture and in-frame shortcuts.
 */

// Served by the fixture server as localhost, so the framed target (127.0.0.1) is another origin.
const shellUrl = 'http://localhost:8787/live-bridge-shell';
const targetOrigin = 'http://127.0.0.1:8787';
const targetUrl = `${targetOrigin}/live-bridge-target`;

type Position = { id: string; x: number | null; y: number | null; resolved: boolean };
type BridgeMessage = {
    type: string;
    at: number;
    payload: { positions?: Position[]; full?: boolean; key?: string; selection?: { selector: string } };
};

async function openShell(page: Page) {
    await page.goto(shellUrl);
    const frame = page.frameLocator('#frame');
    await expect(frame.getByRole('heading', { name: 'Live Bridge Target Fixture' })).toBeVisible();
    await expect.poll(() => messages(page).then((list) => list.some((m) => m.type === 'target:ready'))).toBe(true);
    return frame;
}

function messages(page: Page): Promise<BridgeMessage[]> {
    return page.evaluate(() => (window as unknown as { __messages: BridgeMessage[] }).__messages);
}

function send(page: Page, type: string, payload: Record<string, unknown> = {}) {
    return page.evaluate(([t, p]) => (window as unknown as { __send: (t: string, p: unknown) => void }).__send(t as string, p), [
        type,
        payload,
    ] as const);
}

/** Latest reported position per pin id, replaying full and partial updates the way the review page does. */
async function latestPositions(page: Page): Promise<Map<string, Position>> {
    const current = new Map<string, Position>();
    for (const message of await messages(page)) {
        if (message.type !== 'target:anchors') continue;
        if (message.payload.full !== false) current.clear();
        for (const position of message.payload.positions ?? []) current.set(position.id, position);
    }
    return current;
}

function frameEval<T>(page: Page, fn: () => T): Promise<T> {
    const frame = page.frames().find((candidate) => candidate.url().startsWith(targetUrl));
    if (!frame) throw new Error('target frame not found');
    return frame.evaluate(fn);
}

const anchors = [
    { id: 'hero', selector: '#hero-title', offset: { x: 0, y: 0 }, document: null },
    { id: 'deep', selector: '#deep', offset: { x: 0, y: 0 }, document: null },
    { id: 'slider', selector: '#slider', offset: { x: 0, y: 0 }, document: null },
];

test.describe('injected target bridge: live pins', () => {
    test('reports every pin at once, follows scrolling frame by frame, and stays silent when nothing moves', async ({ page }) => {
        await openShell(page);
        await send(page, 'anchors:set', { anchors });

        await expect.poll(async () => (await latestPositions(page)).size).toBe(3);
        const heroRect = await frameEval(page, () => document.getElementById('hero-title')!.getBoundingClientRect().toJSON());
        const first = await latestPositions(page);
        expect(first.get('hero')).toMatchObject({ resolved: true });
        expect(Math.abs((first.get('hero')!.x ?? 0) - heroRect.left)).toBeLessThanOrEqual(0.5);
        expect(Math.abs((first.get('hero')!.y ?? 0) - heroRect.top)).toBeLessThanOrEqual(0.5);

        // A smooth scroll is reported frame by frame (no scroll-event batching or throttling).
        const before = (await messages(page)).length;
        await frameEval(page, () => window.scrollTo({ top: 700, behavior: 'smooth' }));
        await expect.poll(() => frameEval(page, () => window.scrollY), { timeout: 5_000 }).toBe(700);
        await page.waitForTimeout(150);
        const during = (await messages(page)).slice(before).filter((m) => m.type === 'target:anchors');
        expect(during.length).toBeGreaterThanOrEqual(5);
        // Only the pins that moved are sent; a scroll moves all three.
        expect(during.every((m) => m.payload.full === false)).toBe(true);

        const deepRect = await frameEval(page, () => document.getElementById('deep')!.getBoundingClientRect().toJSON());
        const settled = await latestPositions(page);
        expect(Math.abs((settled.get('deep')!.y ?? 0) - deepRect.top)).toBeLessThanOrEqual(0.5);
        expect(Math.abs((settled.get('hero')!.y ?? 0) - (heroRect.top - 700))).toBeLessThanOrEqual(0.5);

        // Idle page: the per-frame loop posts nothing.
        const idleStart = (await messages(page)).length;
        await page.waitForTimeout(600);
        const idle = (await messages(page)).slice(idleStart).filter((m) => m.type === 'target:anchors');
        expect(idle).toHaveLength(0);
    });

    test('follows elements moved by transforms and re-finds elements the page replaced', async ({ page }) => {
        await openShell(page);
        await send(page, 'anchors:set', { anchors });
        await expect.poll(async () => (await latestPositions(page)).size).toBe(3);
        const startX = (await latestPositions(page)).get('slider')!.x!;

        // No scroll, resize or DOM mutation: only a transform. Event-driven bridges miss this.
        await frameEval(page, () => {
            document.getElementById('slider')!.style.transform = 'translateX(200px)';
        });
        await expect.poll(async () => (await latestPositions(page)).get('slider')!.x).toBe(startX + 200);
        const moved = (await messages(page)).filter((m) => m.type === 'target:anchors').at(-1)!;
        expect(moved.payload.positions!.map((p) => p.id)).toEqual(['slider']);

        // The page re-renders the element (same selector, new node): the pin finds it again.
        await frameEval(page, () => {
            const old = document.getElementById('slider')!;
            const replacement = document.createElement('div');
            replacement.id = 'slider';
            replacement.textContent = 'New slide';
            replacement.style.cssText = 'width:220px;height:80px;margin-left:40px';
            old.replaceWith(replacement);
        });
        await expect.poll(async () => (await latestPositions(page)).get('slider')!.x, { timeout: 2_000 }).toBe(startX + 40);
        expect((await latestPositions(page)).get('slider')!.resolved).toBe(true);
    });

    test('tracks the draft anchor like a pin until it is cleared', async ({ page }) => {
        await openShell(page);
        await send(page, 'draft:set', { draft: { selector: '#intro', offset: { x: 0.5, y: 0.5 }, document: null } });
        await expect.poll(async () => (await latestPositions(page)).get('__draft')?.resolved).toBe(true);

        await frameEval(page, () => window.scrollTo(0, 120));
        const introRect = await frameEval(page, () => document.getElementById('intro')!.getBoundingClientRect().toJSON());
        await expect
            .poll(async () => (await latestPositions(page)).get('__draft')!.y)
            .toBe(Math.round((introRect.top + introRect.height / 2) * 2) / 2);

        await send(page, 'draft:set', { draft: null });
        await expect.poll(async () => (await latestPositions(page)).has('__draft')).toBe(false);
    });

    test('comment mode keeps clicks away from the page and ignores scripted clicks', async ({ page }) => {
        const frame = await openShell(page);
        await send(page, 'mode:change', { mode: 'comment' });
        await expect.poll(() => frameEval(page, () => !!document.getElementById('canvascue-comment-cursor'))).toBe(true);

        await frame.locator('#menu-button').click();
        await expect.poll(async () => (await messages(page)).filter((m) => m.type === 'target:click').length).toBe(1);
        const click = (await messages(page)).find((m) => m.type === 'target:click')!;
        expect(click.payload.selection?.selector).toBe('#menu-button');
        expect(await frameEval(page, () => (window as unknown as { __site: { mousedown: number; click: number } }).__site)).toEqual({
            mousedown: 0,
            click: 0,
        });

        // The page's own scripted click is not a reviewer's click.
        await frameEval(page, () => document.getElementById('intro')!.click());
        await page.waitForTimeout(200);
        expect((await messages(page)).filter((m) => m.type === 'target:click')).toHaveLength(1);

        // Browse mode hands the page back.
        await send(page, 'mode:change', { mode: 'browse' });
        await expect.poll(() => frameEval(page, () => !document.getElementById('canvascue-comment-cursor'))).toBe(true);
        await frame.locator('#menu-button').click();
        expect(await frameEval(page, () => (window as unknown as { __site: { mousedown: number; click: number } }).__site)).toEqual({
            mousedown: 1,
            click: 1,
        });
    });

    test('the hover box sits on the hovered element in the same frame, without easing', async ({ page }) => {
        const frame = await openShell(page);
        await send(page, 'mode:change', { mode: 'comment' });
        await frame.locator('#slider').hover({ position: { x: 200, y: 70 } });
        await expect.poll(() => frameEval(page, () => document.getElementById('canvascue-hover-overlay')?.style.display)).toBe('block');
        const hover = await frameEval(page, () => {
            const box = document.getElementById('canvascue-hover-overlay')!;
            const target = document.getElementById('slider')!.getBoundingClientRect();
            return { transition: getComputedStyle(box).transitionDuration, box: box.getBoundingClientRect().toJSON(), target: target.toJSON() };
        });
        expect(hover.transition).toBe('0s');
        expect(Math.abs(hover.box.left - hover.target.left)).toBeLessThanOrEqual(1);
        expect(Math.abs(hover.box.top - hover.target.top)).toBeLessThanOrEqual(1);
    });

    test('Alt+C and Escape inside the page reach the review shell', async ({ page }) => {
        const frame = await openShell(page);
        // Give the framed page keyboard focus the way a reviewer would: by clicking in it.
        await frame.locator('#intro').click();
        await send(page, 'mode:change', { mode: 'comment' });
        await expect.poll(() => frameEval(page, () => !!document.getElementById('canvascue-comment-cursor'))).toBe(true);
        await page.keyboard.press('Alt+KeyC');
        await page.keyboard.press('Escape');
        await expect
            .poll(async () => (await messages(page)).filter((m) => m.type === 'target:key').map((m) => m.payload.key))
            .toEqual(['toggle-mode', 'escape']);
    });
});
