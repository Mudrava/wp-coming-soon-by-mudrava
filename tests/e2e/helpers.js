/**
 * Shared E2E helpers: admin auth state, REST state setup, common locators.
 *
 * State is manipulated through the WordPress REST API (using the localized
 * X-WP-Nonce) for reliability; the React settings UI is exercised separately
 * in the admin spec where the point IS the UI.
 *
 * @package Mudrava\ComingSoon
 */

const { expect } = require('@playwright/test');
const path = require('path');

const AUTH_FILE = path.join(__dirname, '.auth', 'admin.json');
const SETTINGS_PATH = '/wp-json/mudrava/coming-soon/v1/settings';
const SETTINGS_ADMIN_URL = '/wp-admin/admin.php?page=mudrava-coming-soon';

/**
 * Read the REST nonce from the localized settings app object.
 *
 * @param {import('@playwright/test').Page} page Logged-in admin page.
 * @return {Promise<string>} nonce
 */
async function getRestNonce(page) {
    await page.goto(SETTINGS_ADMIN_URL, { waitUntil: 'domcontentloaded' });
    await page.waitForFunction(
        () => window.mudravaComingSoon && window.mudravaComingSoon.nonce,
        null,
        { timeout: 15000 }
    );
    return page.evaluate(() => window.mudravaComingSoon.nonce);
}

/**
 * Fetch current settings via REST using an authenticated request context.
 *
 * @param {import('@playwright/test').APIRequestContext} request
 * @param {string} nonce
 * @return {Promise<object>}
 */
async function restGet(request, nonce) {
    const res = await request.get(SETTINGS_PATH, {
        headers: { 'X-WP-Nonce': nonce },
    });
    expect(res.ok(), `REST GET failed: ${res.status()}`).toBeTruthy();
    return res.json();
}

/**
 * POST a partial settings update via REST.
 *
 * @param {import('@playwright/test').APIRequestContext} request
 * @param {string} nonce
 * @param {object} partial
 * @return {Promise<object>} server response
 */
async function restPost(request, nonce, partial) {
    const res = await request.post(SETTINGS_PATH, {
        data: partial,
        headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' },
    });
    return { res, body: await res.json() };
}

/**
 * Set arbitrary settings via REST (GET-merge-POST).
 *
 * @param {import('@playwright/test').APIRequestContext} request
 * @param {string} nonce
 * @param {object} partial
 * @return {Promise<object>} resulting settings
 */
async function setSettings(request, nonce, partial) {
    const current = await restGet(request, nonce);
    const { res, body } = await restPost(request, nonce, { ...current, ...partial });
    expect(res.ok(), `REST POST failed: ${res.status()} ${JSON.stringify(body)}`).toBeTruthy();
    return body;
}

/**
 * Create a fresh admin browser context from the saved storageState.
 *
 * @param {import('@playwright/test').Browser} browser
 * @return {Promise<import('@playwright/test').BrowserContext>}
 */
async function adminContext(browser) {
    return browser.newContext({ storageState: AUTH_FILE });
}

/**
 * Apply a settings mutation using an ephemeral admin context.
 *
 * @param {import('@playwright/test').Browser} browser
 * @param {function(object):object} mutate Receives current settings, returns partial.
 * @return {Promise<object>} resulting settings
 */
async function withAdminSettings(browser, mutate) {
    const ctx = await adminContext(browser);
    try {
        const page = await ctx.newPage();
        const nonce = await getRestNonce(page);
        const current = await restGet(ctx.request, nonce);
        const partial = mutate(current);
        return await setSettings(ctx.request, nonce, partial);
    } finally {
        await ctx.close();
    }
}

module.exports = {
    AUTH_FILE,
    SETTINGS_PATH,
    SETTINGS_ADMIN_URL,
    getRestNonce,
    restGet,
    restPost,
    setSettings,
    adminContext,
    withAdminSettings,
    getComingSoonPostId,
    setCountdownBlock,
    getPageContent,
};

/**
 * The CPT REST base for the Coming Soon page.
 */
const CPT_REST_BASE = '/wp-json/wp/v2/mudrava-cs-pages';

/**
 * Find the Coming Soon CPT post id.
 *
 * @param {import('@playwright/test').APIRequestContext} request
 * @param {string} nonce
 * @return {Promise<number>}
 */
async function getComingSoonPostId(request, nonce) {
    const res = await request.get(`${CPT_REST_BASE}?per_page=1&orderby=id&order=asc`, {
        headers: { 'X-WP-Nonce': nonce },
    });
    expect(res.ok(), `CPT list failed: ${res.status()}`).toBeTruthy();
    const posts = await res.json();
    expect(posts.length, 'Coming Soon page should exist').toBeGreaterThan(0);
    return posts[0].id;
}

/**
 * Read the raw post content of the Coming Soon page.
 *
 * @param {import('@playwright/test').APIRequestContext} request
 * @param {string} nonce
 * @return {Promise<string>}
 */
async function getPageContent(request, nonce) {
    const id = await getComingSoonPostId(request, nonce);
    const res = await request.get(`${CPT_REST_BASE}/${id}?context=edit`, {
        headers: { 'X-WP-Nonce': nonce },
    });
    expect(res.ok()).toBeTruthy();
    const post = await res.json();
    return post.content.raw;
}

/**
 * Replace the Coming Soon page content with a single countdown block carrying
 * the given attributes. Used to drive countdown expiry / XSS scenarios.
 *
 * @param {import('@playwright/test').APIRequestContext} request
 * @param {string} nonce
 * @param {object} attrs Block attributes (targetDate, expiredMessage, ...).
 * @return {Promise<void>}
 */
async function setCountdownBlock(request, nonce, attrs) {
    const id = await getComingSoonPostId(request, nonce);
    const markup = `<!-- wp:mudrava/countdown ${JSON.stringify(attrs)} /-->`;
    const res = await request.put(`${CPT_REST_BASE}/${id}`, {
        data: { content: markup },
        headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' },
    });
    expect(res.ok(), `CPT update failed: ${res.status()}`).toBeTruthy();
}