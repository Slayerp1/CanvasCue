import { defineConfig, devices } from '@playwright/test';

const fixtureHost = '127.0.0.1';
const fixturePort = Number(process.env.CANVASCUE_FIXTURE_PORT ?? 8787);
const fixtureBaseUrl = `http://${fixtureHost}:${fixturePort}`;

export default defineConfig({
    testDir: './tests/e2e',
    timeout: 30_000,
    expect: {
        timeout: 5_000,
    },
    use: {
        baseURL: fixtureBaseUrl,
        trace: 'on-first-retry',
    },
    webServer: {
        command: `HOST=${fixtureHost} PORT=${fixturePort} node ../fixtures/review-surface/bin/server.mjs`,
        reuseExistingServer: !process.env.CI,
        timeout: 10_000,
        url: fixtureBaseUrl,
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
});
