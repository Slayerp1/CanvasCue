import { config } from './config';
import { getNextJob, markJobSuccess, markJobFailed, uploadAsset, RenderJob } from './api';
import { chromium, Browser, Page } from 'playwright';
import { commentScreenshotFrame } from './clip';

let browser: Browser | null = null;

async function getBrowser(): Promise<Browser> {
  if (!browser) {
    browser = await chromium.launch({
      headless: true,
      args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage'],
    });
  }
  return browser;
}

async function processJob(job: RenderJob) {
  console.log(`[Job ${job.job_id}] Processing ${job.type} for ${job.url}`);
  const startTime = Date.now();
  
  try {
    const b = await getBrowser();
    const context = await b.newContext({
      viewport: {
        width: job.payload?.width || 1280,
        height: job.payload?.height || 800,
      },
      ignoreHTTPSErrors: true,
    });
    const page = await context.newPage();

    console.log(`[Job ${job.job_id}] Navigating to ${job.url}...`);
    const response = await page.goto(job.url, {
      waitUntil: 'domcontentloaded',
      timeout: 30000,
    });

    // Many production sites keep analytics, chat, or polling requests open
    // indefinitely. DOM readiness is sufficient for a useful thumbnail.
    await page.waitForTimeout(1500);

    if (!response) {
      throw new Error('Failed to load page: No response received');
    }

    if (!response.ok()) {
      throw new Error(`Failed to load page: HTTP ${response.status()} ${response.statusText()}`);
    }

    const finalUrl = page.url();
    const title = await page.title();

    console.log(`[Job ${job.job_id}] Taking screenshot...`);
    const screenshotBuffer = job.type === 'comment_screenshot'
      ? await commentScreenshot(page, job)
      : await page.screenshot({ type: 'jpeg', quality: 80, fullPage: false });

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
    
    await context.close();
    console.log(`[Job ${job.job_id}] ✅ Success`);
  } catch (error: any) {
    console.error(`[Job ${job.job_id}] ❌ Failed:`, error.message);
    await markJobFailed(job.job_id, {
      error_code: 'RENDER_ERROR',
      safe_message: error.message || 'An error occurred during rendering',
      retryable: true,
    });
  }
}

/**
 * Scrolls the comment's document point into the middle of the viewport, draws a pin marker
 * there, and captures a clip around it for the sidebar's "Comment left on" card.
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
