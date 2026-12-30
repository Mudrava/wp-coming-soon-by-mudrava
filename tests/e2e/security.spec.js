/**
 * E2E: security regressions verified against the live stand.
 *
 * Each test reproduces an attack/misconfiguration from the audit and asserts
 * the fixed behavior. State is set via REST (admin) where needed.
 *
 * @package Mudrava\ComingSoon
 */

const { test, expect } = require('@playwright/test');
const {
    withAdminSettings,
    adminContext,
    getRestNonce,
    restPost,
    SETTINGS_PATH,
} = require('./helpers');

test.describe('Security regressions', () => {
    test('REST settings endpoint rejects unauthenticated access (401)', async ({ request }) => {
        const res = await request.get(SETTINGS_PATH);
        expect(res.status()).toBe(401);
        const body = await res.json();
        expect(body.code).toBe('rest_forbidden');
    });

    test('array-typed preview cookie does NOT fatal (SEC-13)', async ({ request }) => {
        const res = await request.get('/', {
            headers: { Cookie: 'mudrava_cs_preview[]=x' },
        });
        /* 503 = coming soon held; anything 5xx would be the TypeError fatal. */
        expect(res.status()).toBe(503);
    });

    test('array-typed preview query param does NOT fatal (SEC-13b)', async ({ request }) => {
        const res = await request.get('/?mudrava_preview[]=x');
        expect(res.status()).toBe(503);
    });

    test('spoofed X-Forwarded-For does not bypass IP whitelist when proxy trust is off (SEC-02)', async ({ browser, request }) => {
        /* Whitelist a specific IP that is NOT the server's view of the client. */
        await withAdminSettings(browser, () => ({
            enabled: true,
            ip_whitelist: ['1.2.3.4'],
            trust_proxy_headers: false,
        }));

        const res = await request.get('/', {
            headers: { 'X-Forwarded-For': '1.2.3.4' },
        });
        /* Trust off → server uses REMOTE_ADDR (not 1.2.3.4) → still coming soon. */
        expect(res.status()).toBe(503);
    });

    test('invalid CIDR masks are rejected by sanitization, frontend keeps working (SEC-03)', async ({ browser, request }) => {
        const ctx = await adminContext(browser);
        let resultWhitelist;
        try {
            const page = await ctx.newPage();
            const nonce = await getRestNonce(page);
            const { res, body } = await restPost(ctx.request, nonce, {
                ip_whitelist: ['10.0.0.0/33', 'abc/99', '999.1.1.1/24', '8.8.8.8', '2001:db8::/200'],
            });
            expect(res.ok()).toBeTruthy();
            resultWhitelist = body.ip_whitelist;
        } finally {
            await ctx.close();
        }

        /* Only the genuinely valid entries survive. */
        expect(resultWhitelist).toContain('8.8.8.8');
        expect(resultWhitelist).not.toContain('10.0.0.0/33');
        expect(resultWhitelist).not.toContain('abc/99');
        expect(resultWhitelist).not.toContain('999.1.1.1/24');
        expect(resultWhitelist).not.toContain('2001:db8::/200');

        /* Frontend must not fatal even if a bad value somehow persisted. */
        const front = await request.get('/');
        expect(front.status()).toBe(503);
    });

    test('valid IPv4 and IPv6 CIDR entries are accepted', async ({ browser }) => {
        const ctx = await adminContext(browser);
        let resultWhitelist;
        try {
            const page = await ctx.newPage();
            const nonce = await getRestNonce(page);
            const { res, body } = await restPost(ctx.request, nonce, {
                ip_whitelist: ['10.0.0.0/8', '2001:db8::/32', '192.168.1.1'],
            });
            expect(res.ok()).toBeTruthy();
            resultWhitelist = body.ip_whitelist;
        } finally {
            await ctx.close();
        }

        expect(resultWhitelist).toContain('10.0.0.0/8');
        expect(resultWhitelist).toContain('2001:db8::/32');
        expect(resultWhitelist).toContain('192.168.1.1');
    });

    test('robots.txt-guide substring does NOT bypass coming soon (SEC-05)', async ({ request }) => {
        /* A URL whose path contains "/robots.txt" as a substring must still be
         * treated as a normal page (coming soon held), not a system request. */
        const res = await request.get('/robots.txt-guide/');
        /* 503 = coming soon held (the fix); 200/404-from-theme would be a bypass.
         * Note: 404 here would mean the theme rendered — also a bypass. We want
         * the coming-soon interception (503) OR a WP 404 that is itself wrapped.
         * With coming soon enabled and this not an exact robots path, the plugin
         * must intercept → 503. */
        expect(res.status()).toBe(503);
    });
});