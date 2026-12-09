const assert = require('node:assert/strict');
const { test } = require('node:test');
const { chromium } = require('playwright');
const { expect } = require('playwright/test');

test('Settings keeps one visible form and its draft through tab navigation', async (t) => {
    const url = process.env.DOCSPRESS_MANAGER_URL;
    assert.ok(url, 'Set DOCSPRESS_MANAGER_URL to a disposable, logged-in WordPress Playground site');
    const browser = await chromium.launch();
    t.after(() => browser.close());

    for (const width of [1440, 390]) {
        await t.test(`${width}px`, async (subtest) => {
            const page = await browser.newPage({ viewport: { width, height: 900 } });
            subtest.after(() => page.close());
            const route = new URL(url);
            route.searchParams.set('view', 'feedback');
            await page.goto(route.href);

            const workspace = page.getByRole('region', { name: 'Docs workspace' });
            await workspace.getByRole('button', { name: 'Email notifications' }).click();
            const tabs = workspace.getByRole('navigation', { name: 'Settings sections' });
            const articles = tabs.getByRole('link', { name: 'Article features' });
            const documentation = tabs.getByRole('link', { name: 'Documentation' });
            const visibleForm = workspace.getByRole('button', { name: 'Save changes', exact: true });
            const email = workspace.getByRole('textbox', { name: 'Feedback notification email' });
            await expect(articles).toHaveAttribute('aria-current', 'page');
            await expect(email).toBeFocused();
            await email.fill('docs@example.test');
            await expect(visibleForm).toHaveCount(1);
            await expect(visibleForm).not.toHaveAttribute('aria-disabled', 'true');

            await documentation.focus();
            await page.keyboard.press('Enter');
            await expect(documentation).toBeFocused();
            await expect(documentation).toHaveAttribute('aria-current', 'page');
            await expect(email).toBeHidden();
            await expect(visibleForm).toHaveCount(1);
            await expect(visibleForm).toHaveAttribute('aria-disabled', 'true');

            await page.goBack();
            await expect(articles).toHaveAttribute('aria-current', 'page');
            await expect(email).toHaveValue('docs@example.test');
            await page.goForward();
            await expect(documentation).toHaveAttribute('aria-current', 'page');
            await page.reload();
            await expect(documentation).toHaveAttribute('aria-current', 'page');
        });
    }
});
