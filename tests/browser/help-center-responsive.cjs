const assert = require('node:assert/strict');
const { after, before, test } = require('node:test');
const { chromium } = require('playwright');

const legacyUrl = process.env.DOCSPRESS_LEGACY_ARTICLE_URL;
const composedUrl = process.env.DOCSPRESS_COMPOSED_ARTICLE_URL;

let browser;

before(async () => {
    browser = await chromium.launch();
});

after(async () => {
    await browser?.close();
});

test('a saved Single block shows the phone menu and gives the title room', async (t) => {
    assert.ok(legacyUrl, 'Set DOCSPRESS_LEGACY_ARTICLE_URL to a GeneratePress article using a saved Single block');
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    t.after(() => page.close());
    await page.goto(legacyUrl, { waitUntil: 'load' });

    const title = await page.locator('.docspress-main .docspress-title').boundingBox();
    assert.ok(title?.width >= 195, `The article title is ${title?.width ?? 0}px wide`);
    const menu = page.getByRole('button', { name: 'Menu' });
    assert.ok(await menu.isVisible(), 'The phone menu button is visible');
    await menu.click();
    assert.ok(await page.getByRole('button', { name: 'Close navigation' }).isVisible());
});

test('the inline table of contents does not cover the feedback question on phones', async (t) => {
    assert.ok(composedUrl, 'Set DOCSPRESS_COMPOSED_ARTICLE_URL to a Twenty Twenty-Five article with headings and feedback');
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    t.after(() => page.close());
    await page.goto(composedUrl, { waitUntil: 'load' });

    const toc = page.locator('.docspress-otp > summary');
    assert.ok(await toc.isVisible(), 'The inline table of contents is visible');
    const feedback = page.getByRole('heading', { name: 'Was this page helpful?' });
    const overlap = await feedback.evaluate(async (heading) => {
        const summary = document.querySelector('.docspress-otp > summary');
        let maxOverlap = 0;
        const questionTop = heading.getBoundingClientRect().top + scrollY;

        for (let offset = 0; offset <= 120; offset += 4) {
            scrollTo({ top: questionTop - offset, behavior: 'instant' });
            await new Promise(requestAnimationFrame);
            const question = heading.getBoundingClientRect();
            const toc = summary.getBoundingClientRect();
            maxOverlap = Math.max(maxOverlap, Math.min(question.bottom, toc.bottom) - Math.max(question.top, toc.top, 0));
        }

        return maxOverlap;
    });
    assert.equal(overlap, 0, `The inline table of contents covers ${overlap}px of the question`);
});

test('the article template pins the navigation to the left edge and the contents to the right edge', async (t) => {
    assert.ok(composedUrl, 'Set DOCSPRESS_COMPOSED_ARTICLE_URL to a Twenty Twenty-Five article with headings and feedback');
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    t.after(() => page.close());
    await page.goto(composedUrl, { waitUntil: 'load' });

    const side = await page.locator('.docspress-col-side').boundingBox();
    const toc = await page.locator('.docspress-col-toc').boundingBox();
    const text = await page.locator('.docspress-col-main .wp-block-post-title').boundingBox();
    assert.equal(side.x, 0, `The navigation column starts ${side.x}px from the left edge`);
    assert.equal(Math.round(toc.x + toc.width), 1440, `The contents column ends ${toc.x + toc.width}px from the left`);
    assert.ok(Math.abs(text.x + text.width / 2 - 720) <= 4, `The text column is centered: ${text.x}..${text.x + text.width}`);

    const room = await page.evaluate(() => {
        const layout = document.querySelector('.docspress-layout').getBoundingClientRect();
        const pinned = layout.top + scrollY + 300;
        scrollTo({ top: pinned, behavior: 'instant' });
        return layout.bottom + scrollY - pinned - innerHeight;
    });
    assert.ok(room > 0, `The article is too short to show the columns pinned (${room}px of room)`);
    const nav = await page.locator('.docspress-col-side .docspress-side').boundingBox();
    const contents = await page.locator('.docspress-col-toc .docspress-toc').boundingBox();
    assert.ok(nav.y >= 0 && nav.y <= 1, `The navigation stays at the top while the article scrolls (y=${nav.y})`);
    assert.ok(contents.y >= 0 && contents.y <= 1, `The contents stay at the top while the article scrolls (y=${contents.y})`);
    assert.ok(nav.height <= 900, `The navigation scrolls on its own instead of growing past the screen (${nav.height}px)`);
});

test('on phones the navigation opens as a menu that Escape closes, and nothing scrolls sideways', async (t) => {
    assert.ok(composedUrl, 'Set DOCSPRESS_COMPOSED_ARTICLE_URL to a Twenty Twenty-Five article with headings and feedback');
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    t.after(() => page.close());
    await page.goto(composedUrl, { waitUntil: 'load' });

    const sideways = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    assert.equal(sideways, 0, `The page scrolls ${sideways}px sideways`);

    const menu = page.getByRole('button', { name: 'Menu', exact: true });
    await menu.focus();
    await page.keyboard.press('Enter');
    assert.equal(await menu.getAttribute('aria-expanded'), 'true');
    const close = page.getByRole('button', { name: 'Close navigation' });
    assert.ok(await close.isVisible(), 'The menu shows its close button');
    assert.ok(await page.locator('.docspress-side [aria-current="page"]').isVisible(), 'The menu shows the open article');
    await page.keyboard.press('Escape');
    assert.equal(await menu.getAttribute('aria-expanded'), 'false');
    assert.ok(!(await close.isVisible()), 'Escape closes the menu');
    assert.ok(await menu.evaluate((el) => el === document.activeElement), 'Focus returns to the Menu button');
});
