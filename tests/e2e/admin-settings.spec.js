/**
 * E2E: admin settings UI (React app).
 *
 * Verifies the app mounts, the Save round-trip works (proving the nonce
 * wiring), the show_admin_bar toggle round-trips (BUG-01), and token
 * regeneration is server-side (SEC-04).
 *
 * Selectors target @wordpress/components structure:
 *  - tabs:        role=tab (General / Access / Advanced)
 *  - panel header: role=button with the panel title (collapsed panels)
 *  - toggle:      .components-form-toggle wrapping input.components-form-toggle__input
 *
 * @package Mudrava\ComingSoon
 */

const { test, expect } = require('@playwright/test');
const { AUTH_FILE, SETTINGS_ADMIN_URL, adminContext, getRestNonce, restGet } = require('./helpers');

test.use({ storageState: AUTH_FILE });

/** Click a tab (role=tab, with a button fallback). */
async function clickTab(page, name) {
    const tab = page.getByRole('tab', { name });
    if (await tab.count()) {
        await tab.first().click();
        return;
    }
    await page.getByRole('button', { name, exact: true }).first().click();
}

/** Click a collapsed PanelBody header to expand it. */
async function openPanel(page, title) {
    await page.getByRole('button', { name: title, exact: true }).first().click();
}

/** The single visible toggle input in the current view. */
function firstToggleInput(page) {
    return page.locator('input.components-form-toggle__input').first();
}

/** Click the visible toggle track and return the input's new checked state. */
async function clickToggle(page) {
    const toggle = page.locator('.components-form-toggle').first();
    await toggle.waitFor({ state: 'visible', timeout: 8000 });
    await toggle.click();
    return firstToggleInput(page).isChecked();
}

test('settings app mounts and loads settings (no eternal Loading…)', async ({ page }) => {
    await page.goto(SETTINGS_ADMIN_URL);
    await expect(page.getByRole('heading', { name: /Coming Soon by Mudrava/i })).toBeVisible({ timeout: 15000 });
    await expect(page.getByRole('button', { name: /Save Settings/i })).toBeVisible();
    await expect(page.getByText('Loading…')).toHaveCount(0);
});

test('Save Settings succeeds — nonce + REST round-trip work', async ({ page }) => {
    await page.goto(SETTINGS_ADMIN_URL);
    await expect(page.getByRole('button', { name: /Save Settings/i })).toBeVisible({ timeout: 15000 });
    await page.getByRole('button', { name: /Save Settings/i }).click();
    await expect(page.locator('.components-snackbar__content').filter({ hasText: 'Settings saved' })).toBeVisible({ timeout: 10000 });
});

test('show_admin_bar toggle persists across reload (BUG-01)', async ({ page }) => {
    await page.goto(SETTINGS_ADMIN_URL);
    await expect(page.getByRole('heading', { name: /Coming Soon by Mudrava/i })).toBeVisible({ timeout: 15000 });

    /* Advanced tab → open the collapsed "Admin Bar" panel. */
    await clickTab(page, 'Advanced');
    await openPanel(page, 'Admin Bar');

    const input = firstToggleInput(page);
    await input.waitFor({ state: 'visible', timeout: 8000 });
    const before = await input.isChecked();

    const after = await clickToggle(page);
    expect(after).not.toBe(before);

    await page.getByRole('button', { name: /Save Settings/i }).click();
    await expect(page.locator('.components-snackbar__content').filter({ hasText: 'Settings saved' })).toBeVisible({ timeout: 10000 });

    await page.reload();
    await expect(page.getByRole('heading', { name: /Coming Soon by Mudrava/i })).toBeVisible({ timeout: 15000 });
    await clickTab(page, 'Advanced');
    await openPanel(page, 'Admin Bar');
    await expect(firstToggleInput(page)).toBeChecked({ checked: after });

    /* Restore original state so other tests/stand are unaffected. */
    await clickToggle(page);
    await page.getByRole('button', { name: /Save Settings/i }).click();
    await expect(page.locator('.components-snackbar__content').filter({ hasText: 'Settings saved' })).toBeVisible({ timeout: 10000 });
});

test('Regenerate produces a NEW server-side token (SEC-04)', async ({ page, browser }) => {
    await page.goto(SETTINGS_ADMIN_URL);
    await expect(page.getByRole('heading', { name: /Coming Soon by Mudrava/i })).toBeVisible({ timeout: 15000 });

    await clickTab(page, 'Access');
    await openPanel(page, 'Preview Link');

    const urlField = page.locator('input[readonly]').first();
    await urlField.waitFor({ state: 'visible', timeout: 8000 });

    const tokenOf = async () => {
        const v = await urlField.inputValue();
        try {
            return new URL(v).searchParams.get('mudrava_preview');
        } catch {
            return null;
        }
    };

    const beforeToken = await tokenOf();
    expect(beforeToken).toBeTruthy();

    await page.getByRole('button', { name: /^Regenerate$/ }).click();

    await expect(async () => {
        const afterToken = await tokenOf();
        expect(afterToken).toBeTruthy();
        expect(afterToken).not.toBe(beforeToken);
    }).toPass({ timeout: 10000 });

    /* The new token must be what the SERVER stored (not client-made). */
    const afterToken = await tokenOf();
    const ctx = await adminContext(browser);
    try {
        const p = await ctx.newPage();
        const nonce = await getRestNonce(p);
        const settings = await restGet(ctx.request, nonce);
        expect(settings.preview_token).toBe(afterToken);
    } finally {
        await ctx.close();
    }
});