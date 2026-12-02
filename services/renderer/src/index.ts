import { config } from './config';
import { getNextJob, markJobSuccess, markJobFailed, uploadAsset, RenderJob } from './api';
import { chromium, Browser, BrowserContext, Page } from 'playwright';
import { commentScreenshotFrame } from './clip';
import { desktopUserAgent, looksBlank } from './capture';
import { EgressProxy, startEgressProxy } from './egress';

let browser: Browser | null = null;
let egress: EgressProxy | null = null;

async function getBrowser(): Promise<Browser> {
  if (!browser) {
    // Every connection the browser makes goes through the egress proxy, which refuses private,
    // loopback, link-local and metadata addresses (also after redirects) and pins DNS.
    egress ??= await startEgressProxy({ onBlocked: (host) => console.warn(`Blocked a request to a non-public address (${host})`) });
    browser = await chromium.launch({
      headless: true,
      args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage', ...egress.args],
    });
  }
  return browser;
}

/** Removes query strings from URLs inside a message (browser errors include the failing URL). */
function withoutQueries(message: string): string {
  return String(message).replace(/(https?:\/\/[^\s?#'"]+)[?#][^\s'"]*/g, '$1');
}

/** Host and path only: query strings can carry tokens or other sensitive parameters. */
function forLog(url: string): string {
  try {
    const parsed = new URL(url);
    return `${parsed.host}${parsed.pathname}`;
  } catch {
    return '(invalid url)';
  }
}

/** Thrown for pages that load but never show anything; retrying would not help. */
class BlankPageError extends Error {}

async function processJob(job: RenderJob) {
  console.log(`[Job ${job.job_id}] Processing ${job.type} for ${forLog(job.url)}`);
  const startTime = Date.now();
  let context: BrowserContext | null = null;

  try {
    const b = await getBrowser();
    context = await b.newContext({
      viewport: {
        width: job.payload?.width || 1280,
        height: job.payload?.height || 800,
      },
      ignoreHTTPSErrors: true,
      // A normal browser identity: many sites refuse "HeadlessChrome" with an error page.
      userAgent: desktopUserAgent(b.version()),
      locale: 'en-US',
      // Sites that respect it skip intro and fade-in animations, so content is visible sooner.
      reducedMotion: 'reduce',
    });
    const page = await context.newPage();

    console.log(`[Job ${job.job_id}] Navigating to ${forLog(job.url)}...`);
    const response = await page.goto(job.url, {
      waitUntil: 'domcontentloaded',
      timeout: 30000,
    });

    if (!response) {
      throw new Error('Failed to load page: No response received');
    }

    if (!response.ok()) {
      throw new Error(`Failed to load page: HTTP ${response.status()} ${response.statusText()}`);
    }

    await settle(page);

    const finalUrl = page.url();
    const title = await page.title();

    console.log(`[Job ${job.job_id}] Taking screenshot...`);
    const screenshotBuffer = job.type === 'comment_screenshot'
      ? await commentScreenshot(page, job)
      : await thumbnailScreenshot(context, page);

    console.log(`[Job ${job.job_id}] Uploading asset...`);
    const assetMetadata = await uploadAsset(job.job_id, screenshotBuffer);

    console.log(`[Job ${job.job_id}] Marking success...`);
    await markJobSuccess(job.job_id, {
      final_url: finalUrl,
      title: title,
      timing_ms: Date.now() - startTime,
      // Comment screenshots are stored and linked by the server at upload time.
      asset: job.type === 'comment_screenshot' ? undefined : assetMetadata,
    });

    console.log(`[Job ${job.job_id}] ✅ Success`);
  } catch (error: any) {
    console.error(`[Job ${job.job_id}] ❌ Failed:`, withoutQueries(error.message));
    await markJobFailed(job.job_id, {
      error_code: error instanceof BlankPageError ? 'BLANK_PAGE' : 'RENDER_ERROR',
      safe_message: withoutQueries(error.message || 'An error occurred during rendering'),
      retryable: !(error instanceof BlankPageError),
    });
  } finally {
    // Always release the tab, including after failures.
    await context?.close().catch(() => undefined);
  }
}

/**
 * Waits for the page to finish drawing, each step bounded so pages with endless analytics or
 * polling requests still get captured: load event, a quiet network, web fonts, then a short pause.
 */
async function settle(page: Page): Promise<void> {
  await page.waitForLoadState('load', { timeout: 10000 }).catch(() => undefined);
  await page.waitForLoadState('networkidle', { timeout: 4000 }).catch(() => undefined);
  await page.evaluate(() => (document as any).fonts?.ready).catch(() => undefined);
  await page.waitForTimeout(800);
}

/**
 * Viewport screenshot for the dashboard. If it is still a flat colour (content not drawn yet),
 * waits and tries again; a page that stays blank fails instead of saving an empty preview.
 */
async function thumbnailScreenshot(context: BrowserContext, page: Page): Promise<Buffer> {
  for (let attempt = 0; attempt < 4; attempt++) {
    const shot = await page.screenshot({ type: 'jpeg', quality: 80, fullPage: false });
    if (!(await isBlank(context, shot))) {
      return shot;
    }
    // Nudge lazy-loading content, then give scripts and animations more time.
    await page.mouse.wheel(0, 400).catch(() => undefined);
    await page.waitForTimeout(400);
    await page.evaluate(() => window.scrollTo(0, 0)).catch(() => undefined);
    await page.waitForTimeout(2500);
  }

  throw new BlankPageError('The page still looked blank after it loaded, so no preview was saved.');
}

/** Downscales the screenshot in a separate blank tab (not the target page) and checks it for content. */
async function isBlank(context: BrowserContext, shot: Buffer): Promise<boolean> {
  const scratch = await context.newPage();
  try {
    const pixels = await scratch.evaluate(async (base64: string) => {
      const img = new Image();
      img.src = `data:image/jpeg;base64,${base64}`;
      await img.decode();
      const canvas = document.createElement('canvas');
      canvas.width = 160;
      canvas.height = 100;
      const ctx = canvas.getContext('2d');
      if (!ctx) return [];
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      return Array.from(ctx.getImageData(0, 0, canvas.width, canvas.height).data);
    }, shot.toString('base64'));

    return looksBlank(pixels);
  } catch {
    // If the check itself fails, keep the screenshot rather than lose it.
    return false;
  } finally {
    await scratch.close().catch(() => undefined);
  }
}

/**
 * Scrolls the comment's document point into the middle of the viewport, draws a pin marker
 * there, and captures the whole viewport, as the reviewer saw it, for "Comment left on".
 */
async function commentScreenshot(page: Page, job: RenderJob): Promise<Buffer> {
  const point = {
    x: Math.max(0, Number(job.payload?.point?.x) || 0),
    y: Math.max(0, Number(job.payload?.point?.y) || 0),
  };
  const viewport = page.viewportSize() ?? { width: 1280, height: 800 };
  const documentSize = await page.evaluate(() => ({
    width: document.documentElement.scrollWidth,
    height: document.documentElement.scrollHeight,
  }));
  const frame = commentScreenshotFrame(point, viewport, documentSize);

  await page.evaluate(({ scroll, marker }) => {
    window.scrollTo(scroll.x, scroll.y);
    // Recompute against the real scroll position (pages may refuse to scroll fully).
    const x = marker.x + (scroll.x - window.scrollX);
    const y = marker.y + (scroll.y - window.scrollY);
    const pin = document.createElement('div');
    pin.setAttribute('aria-hidden', 'true');
    pin.style.cssText = [
      'position:fixed', `left:${x - 14}px`, `top:${y - 28}px`, 'width:28px', 'height:28px',
      'border-radius:50% 50% 50% 0', 'transform:rotate(-45deg)', 'background:#2563ff',
      'border:3px solid #fff', 'box-shadow:0 2px 8px rgba(0,0,0,.35)', 'z-index:2147483647',
      'pointer-events:none',
    ].join(';');
    document.documentElement.appendChild(pin);
  }, { scroll: frame.scroll, marker: frame.marker });
  await page.waitForTimeout(300);

  return page.screenshot({ type: 'jpeg', quality: 80, clip: frame.clip });
}

async function loop() {
  console.log(`Starting renderer loop... (Polling every ${config.POLL_INTERVAL_MS}ms)`);
  while (true) {
    try {
      const job = await getNextJob();
      if (job) {
        await processJob(job);
      }
    } catch (error: any) {
      console.error('Error fetching next job:', error.message);
    }
    await new Promise(r => setTimeout(r, config.POLL_INTERVAL_MS));
  }
}

loop().catch(console.error);
