const assert = require('node:assert/strict');
const { test } = require('node:test');
const { chromium } = require('playwright');
const { version } = require('../../package.json');

test('the manager logo remains readable when the old stylesheet URL is cached', async (t) => {
    const { DOCSPRESS_MANAGER_URL, DOCSPRESS_MANAGER_USER, DOCSPRESS_MANAGER_PASSWORD } = process.env;
    assert.ok(DOCSPRESS_MANAGER_URL && DOCSPRESS_MANAGER_USER && DOCSPRESS_MANAGER_PASSWORD,
        'Set the manager URL and login for a disposable WordPress site');

    const browser = await chromium.launch();
    t.after(() => browser.close());
    const page = await browser.newPage();
    await page.goto(DOCSPRESS_MANAGER_URL);
    await page.locator('#user_login').fill(DOCSPRESS_MANAGER_USER);
    await page.locator('#user_pass').fill(DOCSPRESS_MANAGER_PASSWORD);
    await Promise.all([
        page.waitForURL(DOCSPRESS_MANAGER_URL),
        page.locator('#wp-submit').click(),
    ]);

    await page.route((url) => url.pathname.endsWith('/assets/admin/css/manager.min.css')
        && url.searchParams.get('ver') === version, async (route) => {
        const response = await route.fetch();
        await route.fulfill({
            response,
            body: `${await response.text()}
                .docspress-manager-site-hub .docspress-manager-site-hub__dashboard {
                    gap: 0;
                    justify-content: center;
                    width: 40px;
                }
                .docspress-manager-site-hub .docspress-manager-site-hub__dashboard img {
                    width: 32px;
                    height: 32px;
                    object-fit: cover;
                }
            `,
        });
    });

    for (const width of [1440, 390]) {
        await t.test(`${width}px`, async () => {
            await page.setViewportSize({ width, height: 900 });
            await page.goto(DOCSPRESS_MANAGER_URL);
            const dashboardUrl = new URL('./', DOCSPRESS_MANAGER_URL).href;
            const logo = page.getByRole('link', { name: 'Go to the Dashboard' });
            await logo.waitFor();
            const images = logo.locator('img');
            await images.evaluateAll((elements) => Promise.all(elements.map((image) => image.decode())));
            const [mark, wordmark] = await Promise.all([images.nth(0).boundingBox(), images.nth(1).boundingBox()]);
            const link = await logo.boundingBox();
            t.diagnostic(`${width}px: mark x=${mark.x}, wordmark ${wordmark.width}×${wordmark.height}px, link ${link.width}px wide`);
            assert.ok(mark.x >= link.x && wordmark.x > mark.x + mark.width, 'The mark and wordmark fit side by side');
            assert.deepEqual([wordmark.width, wordmark.height], [78, 20], 'The wordmark keeps its natural aspect ratio');
            assert.ok(wordmark.x + wordmark.width <= link.x + link.width, 'The dashboard link contains the wordmark');
            assert.equal(await logo.getAttribute('href'), dashboardUrl);

            await page.keyboard.press('Tab');
            if (await page.locator('.screen-reader-shortcut:focus').count()) {
                await page.keyboard.press('Tab');
            }
            assert.ok(await logo.evaluate((element) => {
                const { boxShadow, outlineStyle } = getComputedStyle(element);
                return element.matches(':focus-visible') && (boxShadow !== 'none' || outlineStyle !== 'none');
            }), 'Tab shows the dashboard link focus indicator');
            await Promise.all([page.waitForURL(dashboardUrl), page.keyboard.press('Enter')]);
        });
    }
});
