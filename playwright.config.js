/**
 * Playwright E2E configuration for the Coming Soon plugin.
 *
 * Runs against the Docker stand at http://localhost:8080. The stand must be
 * up first (`npm run stand:up`). Admin flows reuse a logged-in storageState
 * produced by the `setup` project.
 *
 * @package Mudrava\ComingSoon
 */

const { defineConfig, devices } = require('@playwright/test');

const BASE_URL = process.env.E2E_BASE_URL || 'http://localhost:8080';
const ADMIN_USER = process.env.E2E_ADMIN_USER || 'admin';
const ADMIN_PASS = process.env.E2E_ADMIN_PASS || 'password';

module.exports = defineConfig({
    testDir: './tests/e2e',
    timeout: 30000,
    expect: { timeout: 7000 },
    /* Stand is shared state; run serially to avoid cross-test interference. */
    fullyParallel: false,
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: [['list'], ['html', { open: 'never', outputFolder: 'playwright-report' }]],
    use: {
        baseURL: BASE_URL,
        /* Headless by default; pass --headed (or HEADED=1) to watch. */
        headless: process.env.HEADED === '1' ? false : true,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure',
        viewport: { width: 1280, height: 800 },
        ignoreHTTPSErrors: true,
    },
    projects: [
        {
            name: 'setup',
            testMatch: /auth\.setup\.js/,
        },
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
            dependencies: ['setup'],
        },
    ],
    metadata: {
        adminUser: ADMIN_USER,
        adminPass: ADMIN_PASS,
    },
});