const { chromium } = require('playwright');

async function runSmokeTest() {
    console.log('Starting Playwright smoke test...');
    const browser = await chromium.launch({ headless: true });
    
    try {
        const page = await browser.newPage();
        await page.goto('about:blank');
        console.log('Successfully navigated to about:blank');
        console.log('Smoke test passed. Playwright is configured correctly.');
    } catch (error) {
        console.error('Smoke test failed:', error);
        process.exit(1);
    } finally {
        await browser.close();
    }
}

runSmokeTest();
