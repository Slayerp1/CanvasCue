import { defineConfig, devices } from '@playwright/test';

const fixtureHost = '127.0.0.1';
const fixturePort = Number(process.env.CANVASCUE_FIXTURE_PORT ?? 8787);
const fixtureBaseUrl = `http://${fixtureHost}:${fixturePort}`;
const runRealtimeE2E = process.env.CANVASCUE_RUN_REALTIME_E2E === '1';
const runAccessibilityE2E = process.env.CANVASCUE_RUN_ACCESSIBILITY_E2E === '1';
const applicationPort = Number(process.env.CANVASCUE_APPLICATION_PORT ?? (runRealtimeE2E ? 8765 : 8766));
const applicationBaseUrl = `http://${fixtureHost}:${applicationPort}`;

const webServers = [
    {
        command: `HOST=${fixtureHost} PORT=${fixturePort} node ../fixtures/review-surface/bin/server.mjs`,
        reuseExistingServer: !process.env.CI,
        timeout: 10_000,
        url: fixtureBaseUrl,
    },
];

if (runRealtimeE2E) {
    const realtimeEnvironment =
        'BROADCAST_CONNECTION=reverb REVERB_APP_ID=canvascue-e2e REVERB_APP_KEY=canvascue-e2e-key REVERB_APP_SECRET=canvascue-e2e-secret REVERB_HOST=127.0.0.1 REVERB_PORT=8080 REVERB_SCHEME=http';

    webServers.push(
        {
            command: `${realtimeEnvironment} APP_URL=http://127.0.0.1:8765 php artisan serve --host=127.0.0.1 --port=8765`,
            reuseExistingServer: false,
            timeout: 15_000,
            url: 'http://127.0.0.1:8765/up',
        },
        {
            command: `${realtimeEnvironment} php artisan reverb:start --host=127.0.0.1 --port=8080`,
            reuseExistingServer: false,
            timeout: 15_000,
            url: 'http://127.0.0.1:8080/up',
        },
    );
} else if (runAccessibilityE2E) {
    webServers.push({
        command: `APP_URL=${applicationBaseUrl} php artisan serve --host=${fixtureHost} --port=${applicationPort}`,
        reuseExistingServer: false,
        timeout: 15_000,
        url: `${applicationBaseUrl}/up`,
    });
}

export default defineConfig({
    testDir: './tests/e2e',
    timeout: 60_000,
    expect: {
        timeout: 5_000,
    },
    use: {
        baseURL: runRealtimeE2E || runAccessibilityE2E ? applicationBaseUrl : fixtureBaseUrl,
        trace: 'on-first-retry',
    },
    webServer: webServers,
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
});
