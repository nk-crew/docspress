const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const { test } = require('node:test');
const { chromium } = require('playwright');

test('an exported article opened from disk has a working menu and no dead buttons', async (t) => {
    const article = process.env.DOCSPRESS_EXPORTED_ARTICLE;
    assert.ok(article, 'Set the path of an article page unpacked from an HTML export');
    const browser = await chromium.launch({ channel: process.env.DOCSPRESS_BROWSER_CHANNEL });
    t.after(() => browser.close());
    const page = await browser.newPage({ viewport: { width: 390, height: 700 } });
    await page.goto(pathToFileURL(path.resolve(article)).href);
    const menu = page.locator('.docspress-menubtn');
    const side = page.locator('.docspress-side');
    const focused = (selector) => page.evaluate((value) => document.activeElement.matches(value), selector);

    assert.equal(await page.locator('.docspress-copy, .docspress-bar-search').filter({ visible: true }).count(), 0);

    await menu.click();
    assert.equal(await side.isVisible(), true);
    assert.equal(await menu.getAttribute('aria-expanded'), 'true');
    assert.equal(await focused('.docspress-side-close'), true);

    await page.keyboard.press('Shift+Tab');
    assert.equal(await focused('.docspress-side *, body'), true);

    await page.keyboard.press('Escape');
    assert.equal(await side.isVisible(), false);
    assert.equal(await menu.getAttribute('aria-expanded'), 'false');
    assert.equal(await focused('.docspress-menubtn'), true);

    await menu.click();
    await page.mouse.click(380, 350);
    assert.equal(await side.isVisible(), false);

    await menu.click();
    await page.locator('.docspress-side-close').click();
    assert.equal(await side.isVisible(), false);

    await menu.click();
    const link = side.locator('a[href$=".html"]:not([aria-current])').last();
    const target = await link.getAttribute('href');
    await link.click();
    await page.waitForURL(`**/${target}`);
    assert.equal(await side.isVisible(), false);
});
