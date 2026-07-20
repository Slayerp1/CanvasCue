"use strict";
Object.defineProperty(exports, "__esModule", { value: true });
const config_1 = require("./config");
const api_1 = require("./api");
const playwright_1 = require("playwright");
let browser = null;
async function getBrowser() {
    if (!browser) {
        browser = await playwright_1.chromium.launch({
            headless: true,
            args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage'],
        });
    }
    return browser;
}
async function processJob(job) {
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
            waitUntil: 'networkidle',
            timeout: 30000
        });
        if (!response) {
            throw new Error('Failed to load page: No response received');
        }
        if (!response.ok()) {
            throw new Error(`Failed to load page: HTTP ${response.status()} ${response.statusText()}`);
        }
        const finalUrl = page.url();
        const title = await page.title();
        console.log(`[Job ${job.job_id}] Taking screenshot...`);
        const screenshotBuffer = await page.screenshot({
            type: 'jpeg',
            quality: 80,
            fullPage: false
        });
        console.log(`[Job ${job.job_id}] Uploading asset...`);
        const assetMetadata = await (0, api_1.uploadAsset)(job.job_id, screenshotBuffer);
        console.log(`[Job ${job.job_id}] Marking success...`);
        await (0, api_1.markJobSuccess)(job.job_id, {
            final_url: finalUrl,
            title: title,
            timing_ms: Date.now() - startTime,
            asset: assetMetadata,
        });
        await context.close();
        console.log(`[Job ${job.job_id}] ✅ Success`);
    }
    catch (error) {
        console.error(`[Job ${job.job_id}] ❌ Failed:`, error.message);
        await (0, api_1.markJobFailed)(job.job_id, {
            error_code: 'RENDER_ERROR',
            safe_message: error.message || 'An error occurred during rendering',
            retryable: true,
        });
    }
}
async function loop() {
    console.log(`Starting renderer loop... (Polling every ${config_1.config.POLL_INTERVAL_MS}ms)`);
    while (true) {
        try {
            const job = await (0, api_1.getNextJob)();
            if (job) {
                await processJob(job);
            }
        }
        catch (error) {
            console.error('Error fetching next job:', error.message);
        }
        await new Promise(r => setTimeout(r, config_1.config.POLL_INTERVAL_MS));
    }
}
loop().catch(console.error);
