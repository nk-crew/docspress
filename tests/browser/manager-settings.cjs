const assert = require('node:assert/strict');
const { test } = require('node:test');
const { chromium } = require('playwright');
const { expect } = require('playwright/test');

test('Settings keeps one visible form and its draft through tab navigation', async (t) => {
    const { DOCSPRESS_MANAGER_URL: url, DOCSPRESS_MANAGER_USER: user, DOCSPRESS_MANAGER_PASSWORD: password } = process.env;
    assert.ok(url, 'Set DOCSPRESS_MANAGER_URL to a disposable WordPress site');
    const browser = await chromium.launch();
    t.after(() => browser.close());

    for (const width of [1440, 390]) {
        await t.test(`${width}px`, async (subtest) => {
            const page = await browser.newPage({ viewport: { width, height: 900 } });
            subtest.after(() => page.close());
            const route = new URL(url);
            route.searchParams.set('view', 'feedback');
            await page.goto(route.href);
            if (new URL(page.url()).pathname.endsWith('/wp-login.php')) {
                assert.ok(user && password, 'Set DOCSPRESS_MANAGER_USER and DOCSPRESS_MANAGER_PASSWORD for this site');
                await page.locator('#user_login').fill(user);
                await page.locator('#user_pass').fill(password);
                await Promise.all([page.waitForURL(route.href), page.locator('#wp-submit').click()]);
            }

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
            const misaligned = await workspace.locator('.docspress-manager-settings__row').evaluateAll((rows) => {
                const left = (element) => {
                    const range = document.createRange();
                    range.selectNodeContents(element);
                    return range.getBoundingClientRect().left;
                };
                return rows
                    .filter((row) => row.offsetParent && row.querySelector('.components-base-control__help'))
                    .filter((row) => Math.abs(left(row.querySelector('label')) - left(row.querySelector('.components-base-control__help'))) > 1)
                    .map((row) => row.querySelector('label').textContent);
            });
            assert.deepEqual(misaligned, [], 'Help text starts where its label starts');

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
            await expect(email).toBeFocused();
            await page.goForward();
            await expect(documentation).toHaveAttribute('aria-current', 'page');
            await page.reload();
            await expect(documentation).toHaveAttribute('aria-current', 'page');

            route.searchParams.set('view', 'settings');
            await page.goto(route.href);
            await articles.click();
            await email.focus();
            await page.goBack();
            await expect(documentation).toBeFocused();

            route.searchParams.set('setting', 'articles');
            route.hash = '#docspress-settings-unregistered';
            await page.goto(route.href);
            await expect(articles).toHaveAttribute('aria-current', 'page');
            assert.equal(new URL(page.url()).hash, route.hash);

            route.hash = '#docspress-settings-export';
            await page.goto(route.href);
            await expect(tabs.getByRole('link', { name: 'HTML export' })).toHaveAttribute('aria-current', 'page');
            assert.equal(new URL(page.url()).searchParams.get('setting'), 'export');
            assert.equal(new URL(page.url()).hash, '');
        });
    }
});
