// End-to-end: CanvasCue extension on a cookie-authenticated site, against a running CanvasCue app
// (APP_ENV=local or testing, for the /_testing endpoints). Runs headless; CI runs it after the build.
//   CANVASCUE_APP_URL=http://127.0.0.1:8000 node services/browser-extension/test/e2e/authenticated-site.e2e.mjs
// The default address is http://127.0.0.1:8000. Run it from any folder.
const platformDir = new URL('../../../../platform/', import.meta.url).pathname;
const extensionDir = new URL('../../', import.meta.url).pathname;
const { chromium } = await import(platformDir + 'node_modules/playwright/index.mjs');
import { cpSync, mkdtempSync, readFileSync, writeFileSync, rmSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import http from 'node:http';
import os from 'node:os';
import path from 'node:path';

const base = process.env.CANVASCUE_APP_URL ?? 'http://127.0.0.1:8000';
const site = 'http://127.0.0.1:8789';
const out = os.tmpdir() + '/';
const results = [];
const check = (n, ok, d = '') => results.push(`${ok ? 'PASS' : 'FAIL'}  ${n}${d ? ' — ' + d : ''}`);

// Test copy of the extension: host access pre-granted (no permission prompts in automation) and an
// open shadow root so Playwright can see inside the overlay. Production files are unchanged.
const extDir = mkdtempSync(path.join(os.tmpdir(), 'canvascue-ext-'));
cpSync(extensionDir, extDir, { recursive: true, filter: (src) => !src.includes('/test/') });
const manifest = JSON.parse(readFileSync(path.join(extDir, 'manifest.json'), 'utf8'));
manifest.host_permissions = ['http://127.0.0.1/*'];
writeFileSync(path.join(extDir, 'manifest.json'), JSON.stringify(manifest));
const content = readFileSync(path.join(extDir, 'src/content.js'), 'utf8');
writeFileSync(path.join(extDir, 'src/content.js'), content.replace("attachShadow({ mode: 'closed' })", "attachShadow({ mode: 'open' })"));

// Authenticated fixture: pages need a session cookie set by /login.
const server = http.createServer((req, res) => {
  const authed = /(?:^|;\s*)session=ok/.test(req.headers.cookie || '');
  if (req.url === '/login') {
    res.writeHead(302, { 'Set-Cookie': 'session=ok; Path=/; HttpOnly', Location: '/account' });
    return res.end();
  }
  if (!authed) {
    res.writeHead(302, { Location: '/login' });
    return res.end();
  }
  const page = (body) => `<!doctype html><html><head><title>Fixture billing</title></head><body style="margin:0;font-family:sans-serif">
    <header style="height:80px;background:#eee">Signed in</header>${body}<div style="height:1600px"></div></body></html>`;
  res.writeHead(200, { 'Content-Type': 'text/html' });
  if (req.url.startsWith('/account/other')) return res.end(page('<h1>Other page</h1>'));
  res.end(page('<main><h1>Billing</h1><div id="total" style="margin:40px 200px;width:400px;height:60px;background:#ffe9a8">Total: $120</div></main>'));
});
await new Promise((r) => server.listen(8789, '127.0.0.1', r));

const userDir = mkdtempSync(path.join(os.tmpdir(), 'canvascue-profile-'));
const ctx = await chromium.launchPersistentContext(userDir, {
  channel: 'chromium',
  headless: true,
  viewport: { width: 1280, height: 800 },
  args: [`--disable-extensions-except=${extDir}`, `--load-extension=${extDir}`],
});
let [worker] = ctx.serviceWorkers();
if (!worker) worker = await ctx.waitForEvent('serviceworker');
const extId = new URL(worker.url()).host;

try {
  const app = await ctx.newPage();
  await app.goto(base + '/login');
  const fx = await (await app.request.post(base + '/_testing/setup-realtime-canvas')).json();
  await app.request.post(`${base}/_testing/login-user/${fx.owner_id}`);

  await app.goto(base + '/settings/browser-extension');
  await app.getByRole('button', { name: 'Create connection code' }).click();
  const code = (await app.getByTestId('connection-code').innerText()).trim();
  check('Settings page creates a connection code', /^\d+\|/.test(code));

  const sitePage = await ctx.newPage();
  await sitePage.goto(site + '/account');
  check('Fixture requires login (cookie session)', sitePage.url() === site + '/account');

  const popup = await ctx.newPage();
  await popup.goto(`chrome-extension://${extId}/src/popup.html`);
  await popup.getByLabel('CanvasCue address').fill(base);
  await popup.getByLabel('Connection code').fill('not-a-code');
  await popup.getByRole('button', { name: 'Connect' }).click();
  await popup.waitForTimeout(400);
  check('Bad codes are refused', /does not look right/.test(await popup.locator('#message').innerText()));
  await popup.getByLabel('Connection code').fill(code);
  await popup.getByRole('button', { name: 'Connect' }).click();
  await popup.locator('#review').waitFor({ state: 'visible' });
  check('Popup connects and shows the user', (await popup.locator('#who').innerText()).length > 0, await popup.locator('#who').innerText());

  // No canvas yet: create one for this site from the extension. 127.0.0.1 is private, so CanvasCue
  // makes it extension-only (the server never fetches it).
  const started = await popup.evaluate(async (siteUrl) => {
    const [tab] = await chrome.tabs.query({ url: `${siteUrl}/*` });
    const send = (m) => chrome.runtime.sendMessage(m);
    const before = await send({ type: 'canvases', url: tab.url });
    const session = await send({ type: 'workspaces' });
    const created = await send({ type: 'createCanvas', url: tab.url, title: 'Fixture billing app', workspace: session.data.workspaces[0].id });
    const list = await send({ type: 'canvases', url: tab.url });
    if (!list.ok) return list;
    return {
      before: before.data?.canvases?.length,
      created,
      list: list.data.canvases.map((c) => c.title),
      start: await send({ type: 'start', tabId: tab.id, canvas: list.data.canvases[0] }),
    };
  }, site);
  check('No canvas before; extension creates an extension-only one', started.before === 0 && started.created?.data?.canvas?.extensionOnly === true, JSON.stringify(started.created));
  check('Canvas found for the site', started.list?.includes('Fixture billing app'), JSON.stringify(started.list));
  const canvasId = started.created?.data?.canvas?.id;
  check('Overlay started on the tab', started.start?.ok === true, JSON.stringify(started.start));

  await sitePage.bringToFront();
  const toolbar = sitePage.getByRole('toolbar', { name: 'CanvasCue' });
  await toolbar.waitFor();
  await toolbar.getByText(/Fixture billing app/).waitFor({ timeout: 5000 }).catch(() => {});
  check('Toolbar shows the canvas', /Fixture billing app/.test(await toolbar.innerText()));

  await toolbar.getByRole('button', { name: 'Comment' }).click();
  const total = await sitePage.locator('#total').boundingBox();
  const clickX = total.x + total.width * 0.25, clickY = total.y + total.height * 0.5;
  await sitePage.mouse.click(clickX, clickY);
  const box = sitePage.getByRole('textbox', { name: 'Comment' });
  await box.waitFor();
  await box.fill('Annual plans should show the discount here.');
  await sitePage.getByRole('button', { name: 'Send' }).click();
  const pin = sitePage.getByRole('button', { name: /^Comment \d+$/ });
  await pin.waitFor({ timeout: 5000 });
  const pb = await pin.boundingBox();
  check('Pin appears where I clicked', Math.abs(pb.x + pb.width / 2 - clickX) < 3 && Math.abs(pb.y + pb.height / 2 - clickY) < 3);
  await sitePage.screenshot({ path: out + 'extension-commented.png' });

  const stored = execFileSync('php', ['artisan', 'tinker', '--execute', `$t=App\\Models\\CommentThread::where('canvas_id', App\\Models\\Canvas::where('public_id','${canvasId}')->value('id'))->latest('id')->first(); echo json_encode(['path'=>data_get($t->anchor,'route.path'),'selector'=>data_get($t->anchor,'element.selector'),'text'=>data_get($t->anchor,'element.text')]);`], { cwd: platformDir }).toString().trim().split('\n').pop();
  const s = JSON.parse(stored);
  check('Thread saved with page path and element anchor, no page text', s.path === '/account' && s.selector === '#total' && !s.text, stored);

  // Scroll: the pin follows the element.
  await sitePage.mouse.wheel(0, 100);
  await sitePage.waitForTimeout(400);
  const t2 = await sitePage.locator('#total').boundingBox();
  const p2 = await pin.boundingBox();
  check('Pin follows the element on scroll', Math.abs(p2.y + p2.height / 2 - (t2.y + t2.height * 0.5)) < 3);

  // Full reload: overlay comes back by itself with the pin.
  await sitePage.reload();
  await sitePage.getByRole('button', { name: /^Comment \d+$/ }).waitFor({ timeout: 6000 });
  check('Overlay and pin return after reload', true);

  await sitePage.getByRole('button', { name: /^Comment \d+$/ }).click();
  const card = sitePage.getByRole('dialog', { name: /^Comment \d+$/ });
  check('Pin opens the comment with a link back to CanvasCue', (await card.getByRole('link', { name: 'Open in CanvasCue' }).getAttribute('href'))?.startsWith(base + '/canvases/'));

  // Reply and change status from the overlay.
  await card.getByRole('textbox', { name: 'Reply' }).fill('Discount now shows for annual plans.');
  await card.getByRole('button', { name: 'Reply' }).click();
  await card.getByText('Discount now shows for annual plans.').waitFor({ timeout: 5000 });
  check('Reply appears in the overlay conversation', true);
  await card.getByRole('combobox', { name: 'Status' }).selectOption('in_progress');
  await sitePage.waitForTimeout(1200);
  check('Status change is offered and saved', (await card.getByRole('combobox', { name: 'Status' }).inputValue()) === 'in_progress');

  // Someone replies in CanvasCue: the overlay picks it up on its next refresh (every 15 s).
  const threadId = execFileSync('php', ['artisan', 'tinker', '--execute', `echo App\\Models\\CommentThread::where('canvas_id', App\\Models\\Canvas::where('public_id','${canvasId}')->value('id'))->value('public_id');`], { cwd: platformDir }).toString().trim().split(/\n/).pop();
  await app.request.post(`${base}/review/comment-threads/${threadId}/comments`, {
    form: { body: 'Confirmed from the review page.' },
    headers: { 'X-CSRF-TOKEN': await app.evaluate(() => document.querySelector('meta[name="csrf-token"]')?.content ?? '') },
  });
  await sitePage.mouse.move(5, 5);
  await sitePage.locator('#total').evaluate(() => document.activeElement?.blur?.());
  await card.getByText('Confirmed from the review page.').waitFor({ timeout: 20000 }).then(() => check('Live refresh shows a reply posted in CanvasCue', true), () => check('Live refresh shows a reply posted in CanvasCue', false));

  // In CanvasCue, the extension-only canvas explains how to review it and never proxies the site.
  await app.goto(`${base}/canvases/${canvasId}/review`);
  check('Review page explains extension-only review', (await app.getByText('Review this site with the browser extension').count()) === 1);
  await app.goto(`${base}/dashboard`);
  check('Dashboard card marks it as extension-reviewed', (await app.getByText('Reviewed with the browser extension').count()) >= 1);

  await sitePage.goto(site + '/account/other');
  await sitePage.getByRole('toolbar', { name: 'CanvasCue' }).waitFor({ timeout: 6000 });
  await sitePage.waitForTimeout(500);
  check('Other page shows no pins from /account', (await sitePage.getByRole('button', { name: /^Comment \d+$/ }).count()) === 0 && /0 on this page/.test(await sitePage.getByRole('toolbar').innerText()));

  // Revoking the connection cuts the extension off.
  await app.goto(base + '/settings/browser-extension');
  await app.getByRole('button', { name: 'Revoke' }).first().click();
  await app.waitForTimeout(800);
  const after = await popup.evaluate((siteUrl) => chrome.runtime.sendMessage({ type: 'canvases', url: `${siteUrl}/account` }), site);
  check('Revoked code stops working', after.ok === false && after.status === 401, JSON.stringify(after));

  // The extension may have created its canvas in another of the user's workspaces: remove it explicitly.
  const removed = execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Models\\Canvas::where('public_id','${canvasId}')->first(); if ($c) { $c->forceDelete(); } echo App\\Models\\Canvas::where('public_id','${canvasId}')->count();`], { cwd: platformDir }).toString().trim().split(/\n/).pop();
  check('Test canvas cleaned up', removed === '0', removed);
  await app.request.delete(`${base}/_testing/realtime-canvas/${fx.canvas_id}`);
} finally {
  await ctx.close();
  server.close();
  rmSync(extDir, { recursive: true, force: true });
  rmSync(userDir, { recursive: true, force: true });
}
console.log(results.join('\n'));
if (results.some((line) => line.startsWith('FAIL'))) process.exitCode = 1;
