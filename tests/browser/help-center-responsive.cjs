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
