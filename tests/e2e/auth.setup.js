/**
 * Playwright global setup: authenticate as admin, persist storageState, and
 * seed a known base state (Coming Soon ENABLED) so frontend specs have a
 * predictable starting point.
 *
 * @package Mudrava\ComingSoon
 */

const { test: setup, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { getRestNonce, restGet, setSettings, AUTH_FILE } = require('./helpers');

const ADMIN_USER = process.env.E2E_ADMIN_USER || 'admin';
const ADMIN_PASS = process.env.E2E_ADMIN_PASS || 'password';

setup('authenticate as admin and seed base state', async ({ page, context }) => {
    fs.mkdirSync(path.dirname(AUTH_FILE), { recursive: true });

    /* Log in through the real wp-login flow. */
    await page.goto('/wp-login.php', { waitUntil: 'domcontentloaded' });
    await page.fill('#user_login', ADMIN_USER);
    await page.fill('#user_pass', ADMIN_PASS);
    await page.click('#wp-submit');
    await page.waitForLoadState('domcontentloaded');

    /* Confirm we are authenticated (not bounced back to the login screen). */
    await page.goto('/wp-admin/', { waitUntil: 'domcontentloaded' });
    expect(page.url(), 'login should not redirect back to wp-login.php').not.toContain('wp-login.php');

    /* Persist cookies/localStorage for admin-dependent specs. */
    await context.storageState({ path: AUTH_FILE });

    /* Seed base state: Coming Soon enabled (frontend specs rely on it). */
    const nonce = await getRestNonce(page);
    const current = await restGet(context.request, nonce);
    await setSettings(context.request, nonce, { ...current, enabled: true });
});