const assert = require('node:assert/strict');
const { test } = require('node:test');
const { chromium } = require('playwright');
const { expect } = require('playwright/test');

// WordPress 7.3 removes the private component APIs that 7.2 deprecates.
const removePrivateApis = `
( () => {
    const { unlock } = wp.privateApis.__dangerousOptInToUnstableAPIsOnlyForCoreModules( 'I acknowledge private features are not for use in themes or plugins and doing so will break in the next version of WordPress.', '@wordpress/edit-site' );
    delete unlock( wp.components.privateApis ).Menu;
} )();`;

test('the tables open without deprecated or removed WordPress components', async (t) => {
    const { DOCSPRESS_MANAGER_URL: manager, DOCSPRESS_MANAGER_USER: user, DOCSPRESS_MANAGER_PASSWORD: password } = process.env;
    assert.ok(manager, 'Set DOCSPRESS_MANAGER_URL to a disposable WordPress site with docs, a shared article, feedback and a category');

    const browser = await chromium.launch();
    t.after(() => browser.close());

    for (const removed of [false, true]) {
        await t.test(removed ? 'components removed' : 'components as shipped', async (subtest) => {
            const page = await browser.newPage();
            subtest.after(() => page.close());
            await page.goto(manager);
            if (new URL(page.url()).pathname.endsWith('/wp-login.php')) {
                assert.ok(user && password, 'Set DOCSPRESS_MANAGER_USER and DOCSPRESS_MANAGER_PASSWORD for this site');
                await page.locator('#user_login').fill(user);
                await page.locator('#user_pass').fill(password);
                await Promise.all([page.waitForURL(manager), page.locator('#wp-submit').click()]);
            }
            await page.waitForLoadState('networkidle');

            if (removed) {
                await page.route(/\/wp-includes\/js\/dist\/components(\.min)?\.js/, async (route) => {
                    const response = await route.fetch();
                    await route.fulfill({ response, body: `${await response.text()}\n${removePrivateApis}` });
                });
            }
            const problems = [];
            page.on('console', (message) => {
                if (['warning', 'error'].includes(message.type())) {
                    problems.push(message.text());
                }
            });
            page.on('pageerror', (error) => problems.push(error.message));

            for (const query of [{ canvas: 'list' }, { view: 'shared' }, { view: 'feedback' }, { view: 'categories' }]) {
                const url = new URL(manager);
                Object.entries(query).forEach(([key, value]) => url.searchParams.set(key, value));
                await page.goto(url.href);
                await expect(page.locator('.docspress-manager table tbody tr').first()).toBeVisible();
                const viewOptions = page.getByRole('button', { name: 'View options' });
                const appearance = page.getByRole('heading', { name: 'Appearance' });
                await viewOptions.click();
                await expect(appearance).toBeVisible();
                await viewOptions.click();
                await expect(appearance).toBeHidden();

                const rowActions = page.locator('tbody').getByRole('button', { name: 'Actions' }).first();
                if (query.view !== 'feedback') {
                    await rowActions.click();
                    await expect(page.getByRole('menuitem').first()).toBeVisible();
                    await page.keyboard.press('Escape');
                }
            }
            assert.deepEqual(problems, []);
        });
    }
});
