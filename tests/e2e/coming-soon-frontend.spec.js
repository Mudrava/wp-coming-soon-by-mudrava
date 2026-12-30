/**
 * E2E: Coming Soon frontend (anonymous visitor).
 *
 * Verifies the core user-facing behavior: 503 + headers + content, countdown
 * hydration/ticking, expiry, and the XSS-safety of the expired message.
 *
 * @package Mudrava\ComingSoon
 */

const { test, expect } = require('@playwright/test');
const {
    withAdminSettings,
    adminContext,
    getRestNonce,
    restGet,
    setCountdownBlock,
} = require('./helpers');

const futureTarget = () => new Date(Date.now() + 3 * 24 * 3600 * 1000).toISOString();
const pastTarget = () => new Date(Date.now() - 3600 * 1000).toISOString();

test.describe('Coming Soon frontend (anonymous)', () => {
    test.beforeAll(async ({ browser }) => {
        /* Base state: enabled, default countdown content with a future target. */
        await withAdminSettings(browser, () => ({ enabled: true }));
        const ctx = await adminContext(browser);
        try {
            const page = await ctx.newPage();
            const nonce = await getRestNonce(page);
            await setCountdownBlock(ctx.request, nonce, {
                targetDate: futureTarget(),
                showDays: true,
                showHours: true,
                showMinutes: true,
                showSeconds: true,
                labelDays: 'Days',
                labelHours: 'Hours',
                labelMinutes: 'Minutes',
                labelSeconds: 'Seconds',
                expiredMessage: 'We have launched!',
            });
        } finally {
            await ctx.close();
        }
    });

    test('returns 503 with correct headers and coming-soon markup', async ({ page }) => {
        const resp = await page.goto('/');
        expect(resp.status()).toBe(503);

        const headers = resp.headers();
        expect(headers['retry-after']).toBeTruthy();
        expect(headers['x-robots-tag']).toContain('noindex');
        expect(headers['cache-control']).toContain('no-store');
        expect(headers['x-frame-options']).toBe('SAMEORIGIN');

        await expect(page.locator('body.mudrava-coming-soon-body')).toBeVisible();
        await expect(page.locator('.mudrava-coming-soon-content')).toBeVisible();
        await expect(page).toHaveTitle(/Coming Soon/);
    });

    test('countdown hydrates via view.js and ticks', async ({ page }) => {
        await page.goto('/');

        const grid = page.locator('.wp-block-mudrava-countdown__grid');
        await expect(grid).toBeVisible();

        /* Server renders '00' placeholders; view.js hydration sets the real
         * days value (target is 3 days out, so it must become non-'00'). */
        const daysNumber = page.locator(
            '.wp-block-mudrava-countdown__unit[data-unit="days"] .wp-block-mudrava-countdown__number'
        );
        await expect(daysNumber).not.toHaveText('00', { timeout: 8000 });

        /* Seconds tick every second. */
        const secondsNumber = page.locator(
            '.wp-block-mudrava-countdown__unit[data-unit="seconds"] .wp-block-mudrava-countdown__number'
        );
        const before = await secondsNumber.textContent();
        await page.waitForTimeout(1600);
        const after = await secondsNumber.textContent();
        expect(after).not.toBe(before);
    });

    test('shows the expired message once the target has passed', async ({ page, browser }) => {
        const ctx = await adminContext(browser);
        try {
            const p = await ctx.newPage();
            const nonce = await getRestNonce(p);
            await setCountdownBlock(ctx.request, nonce, {
                targetDate: pastTarget(),
                expiredMessage: 'We have launched!',
            });
        } finally {
            await ctx.close();
        }

        await page.goto('/');
        const expired = page.locator('.wp-block-mudrava-countdown__expired');
        await expect(expired).toBeVisible();
        await expect(expired).toHaveText('We have launched!');
    });

    test('expired message is rendered as text, never parsed as HTML (XSS-safe)', async ({ page, browser }) => {
        const payload = '<img src=x onerror="window.__mcsXss=1">';
        const ctx = await adminContext(browser);
        try {
            const p = await ctx.newPage();
            const nonce = await getRestNonce(p);
            await setCountdownBlock(ctx.request, nonce, {
                targetDate: pastTarget(),
                expiredMessage: payload,
            });
        } finally {
            await ctx.close();
        }

        await page.goto('/');
        const expired = page.locator('.wp-block-mudrava-countdown__expired');
        await expect(expired).toBeVisible();

        /* The payload must appear literally as text. */
        await expect(expired).toHaveText(payload);

        /* No <img> was injected, and the onerror handler never ran. */
        const imgCount = await page.locator('.wp-block-mudrava-countdown img').count();
        expect(imgCount).toBe(0);
        const xssFired = await page.evaluate(() => window.__mcsXss);
        expect(xssFired).toBeUndefined();
    });

    test('preview token bypasses coming soon and persists via cookie', async ({ page, browser }) => {
        const ctx = await adminContext(browser);
        let token;
        try {
            const p = await ctx.newPage();
            const nonce = await getRestNonce(p);
            const settings = await restGet(ctx.request, nonce);
            token = settings.preview_token;
        } finally {
            await ctx.close();
        }
        expect(token).toBeTruthy();

        /* Valid token → real site (200), not the coming-soon page. */
        const resp = await page.goto(`/?mudrava_preview=${encodeURIComponent(token)}`);
        expect(resp.status()).toBe(200);
        await expect(page.locator('body.mudrava-coming-soon-body')).toHaveCount(0);

        /* The preview cookie was set; a follow-up request without the token
         * still bypasses via the cookie. */
        const cookies = await page.context().cookies();
        expect(cookies.some((c) => c.name === 'mudrava_cs_preview')).toBe(true);

        const resp2 = await page.goto('/');
        expect(resp2.status()).toBe(200);
        await expect(page.locator('body.mudrava-coming-soon-body')).toHaveCount(0);
    });

    test('invalid preview token does NOT bypass', async ({ page }) => {
        const resp = await page.goto('/?mudrava_preview=definitely-not-the-token');
        expect(resp.status()).toBe(503);
        await expect(page.locator('body.mudrava-coming-soon-body')).toBeVisible();
    });
});