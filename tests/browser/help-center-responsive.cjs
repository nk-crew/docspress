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

test('saved Single and Help Center articles stay centered without losing width', async (t) => {
    const referenceUrl = process.env.DOCSPRESS_LAYOUT_REFERENCE_URL;
    const candidateUrl = process.env.DOCSPRESS_LAYOUT_URL;
    assert.ok(referenceUrl && candidateUrl, 'Set the reference and candidate URLs for the reader-polish blueprint');
    const viewport = { width: 1920, height: 900 };
    const reference = await browser.newPage({ viewport });
    const candidate = await browser.newPage({ viewport });
    t.after(() => Promise.all([reference.close(), candidate.close()]));

    const widths = [600, 900, 920, 1024, 1056, 1280, 1366, 1440, 1752, 1800];
    const articles = {
        true: '/docs/acme-widget/getting-started/install-the-widget/',
        false: '/docs/acme-widget/getting-started/configure-the-widget/',
    };
    const mismatches = [];
    let points = 0;
    let largestLoss = 0;

    for (const block of ['single', 'help-center']) {
        for (const sidebar of [true, false]) {
            for (const toc of [true, false]) {
                const route = articles[toc] + (block === 'single'
                    ? '?reader_polish_legacy_single=1'
                    : `?reader_polish_legacy_help_center=1&sidebar=${Number(sidebar)}&toc=${Number(toc)}`);

                await Promise.all([[reference, referenceUrl], [candidate, candidateUrl]].map(async ([page, url]) => {
                    await page.goto(new URL(route, url).href);
                    const container = page.locator('.docspress-help-center[data-view="article"][data-width]');
                    const layout = container.locator('.docspress-body');
                    assert.equal(await layout.locator('.docspress-toc').count(), Number(toc));
                    if (block === 'single' && !sidebar) {
                        // Single has no sidebar attribute. Exercise the shared legacy layout with the rail disabled.
                        await container.evaluate((el) => {
                            el.dataset.sidebar = 'off';
                            const body = el.querySelector('.docspress-body');
                            body.dataset.cols = body.dataset.cols.replace(/^side-/, '');
                        });
                    }
                    assert.equal(await container.getAttribute('data-sidebar'), sidebar ? 'on' : 'off');
                    assert.equal(await layout.getAttribute('data-cols'), `${sidebar ? 'side-' : ''}main${toc ? '-toc' : ''}`);
                    await page.addStyleTag({ content: `
                        html { font-size: var(--reader-font-size) !important; }
                        .docspress-help-center[data-width] { width: var(--reader-width) !important; max-width: none !important; }
                    ` });
                }));

                for (const fontSize of [16, 28, 44]) {
                    for (const width of widths) {
                        const [master, actual] = await Promise.all([reference, candidate].map(async (page) => page.evaluate(
                            ({ width, fontSize }) => {
                                document.documentElement.style.setProperty('--reader-font-size', `${fontSize}px`);
                                document.documentElement.style.setProperty('--reader-width', `${width}px`);
                                const container = document.querySelector('.docspress-help-center[data-width]');
                                const outer = container.getBoundingClientRect();
                                const article = container.querySelector('.docspress-main .docspress-content').getBoundingClientRect();
                                const contents = container.querySelector('.docspress-toc');
                                const navigation = container.querySelector('.docspress-side');
                                return {
                                    containerWidth: outer.width,
                                    fontSize: getComputedStyle(document.documentElement).fontSize,
                                    articleWidth: article.width,
                                    centerOffset: article.x + article.width / 2 - outer.x - outer.width / 2,
                                    showsContents: Boolean(contents?.getClientRects().length),
                                    showsNavigation: Boolean(navigation?.getClientRects().length),
                                };
                            },
                            { width, fontSize }
                        )));
                        const label = `${block}, sidebar ${sidebar}, TOC ${toc}, ${width}px container, ${fontSize}px font`;
                        for (const measured of [master, actual]) {
                            assert.equal(measured.containerWidth, width, label);
                            assert.equal(measured.fontSize, `${fontSize}px`, label);
                        }
                        points++;
                        const loss = master.articleWidth - actual.articleWidth;
                        largestLoss = Math.max(largestLoss, loss);
                        if (loss > 1) {
                            mismatches.push(`${label}: reference ${master.articleWidth}px, candidate ${actual.articleWidth}px`);
                        }
                        if (!actual.showsContents && Math.abs(actual.centerOffset) > 2) {
                            mismatches.push(`${label}: center offset ${actual.centerOffset}px`);
                        }
                        if (sidebar && !actual.showsContents && width >= 74 * fontSize + 128 && !actual.showsNavigation) {
                            mismatches.push(`${label}: the sidebar is hidden despite enough room for both rails and the default reading width`);
                        }
                    }
                }
            }
        }
    }

    t.diagnostic(`${points} points checked, greatest width loss ${largestLoss}px`);
    assert.deepEqual(mismatches, []);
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
        const layout = document.querySelector('.docspress-layout');
        scrollTo({ top: layout.getBoundingClientRect().top + scrollY + 300, behavior: 'instant' });
        return layout.getBoundingClientRect().bottom - innerHeight;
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

test('large type folds the article rails into compact navigation', async (t) => {
    assert.ok(composedUrl, 'Set DOCSPRESS_COMPOSED_ARTICLE_URL to an article with headings');
    const page = await browser.newPage({ viewport: { width: 1024, height: 900 } });
    t.after(() => page.close());
    await page.goto(composedUrl);
    await page.addStyleTag({ content: 'html { font-size: 44px !important; }' });

    const article = await page.locator('.docspress-col-main .docspress-content').boundingBox();
    assert.ok(article.width >= 850, `The article has room for large text (${article.width}px)`);
    assert.ok(await page.getByRole('button', { name: 'Menu', exact: true }).isVisible());
    assert.ok(await page.locator('.docspress-otp > summary').isVisible());
});

test('a saved article stays centered when the window widens with its menu open', async (t) => {
    const base = process.env.DOCSPRESS_LAYOUT_URL;
    assert.ok(base, 'Set DOCSPRESS_LAYOUT_URL to the reader-polish blueprint');
    const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    t.after(() => page.close());
    await page.goto(new URL('/docs/acme-widget/getting-started/configure-the-widget/?reader_polish_legacy_single=1', base).href);
    await page.addStyleTag({ content: `
        html { font-size: 16px !important; }
        .docspress-help-center[data-width] { width: 100vw !important; max-width: none !important; }
    ` });

    const container = page.locator('.docspress-help-center[data-width]');
    const menu = container.getByRole('button', { name: 'Menu', exact: true });
    await menu.click();
    assert.equal(await menu.getAttribute('aria-expanded'), 'true');

    await page.setViewportSize({ width: 1440, height: 900 });
    const main = await container.locator('.docspress-main .docspress-content').boundingBox();
    const outer = await container.boundingBox();
    const offset = main.x + main.width / 2 - outer.x - outer.width / 2;
    assert.ok(Math.abs(offset) <= 2, `The article stays centered after resize (offset ${offset}px)`);
});
