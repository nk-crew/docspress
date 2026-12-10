import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { ARTICLE, ARTICLE_WITHOUT_HEADINGS } from '../utils/docs';
import { saveArticleTemplate } from '../utils/templates';

test.use({ storageState: { cookies: [], origins: [] } });

test.describe('Article template', () => {
  test('the inline table of contents does not cover the feedback question on phones', async ({
    page,
  }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(ARTICLE);

    await expect(page.locator('.docspress-otp > summary')).toBeVisible();
    const overlap = await page
      .getByRole('heading', { name: 'Was this page helpful?' })
      .evaluate(async (heading) => {
        const summary = document.querySelector('.docspress-otp > summary');
        const questionTop = heading.getBoundingClientRect().top + window.scrollY;
        let maxOverlap = 0;

        for (let offset = 0; offset <= 120; offset += 4) {
          window.scrollTo({ top: questionTop - offset, behavior: 'instant' });
          await new Promise(requestAnimationFrame);
          const question = heading.getBoundingClientRect();
          const toc = summary.getBoundingClientRect();
          maxOverlap = Math.max(
            maxOverlap,
            Math.min(question.bottom, toc.bottom) - Math.max(question.top, toc.top, 0)
          );
        }

        return maxOverlap;
      });
    expect(overlap).toBe(0);
  });

  test('the navigation is pinned to the left edge and the contents to the right edge', async ({
    page,
  }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(ARTICLE);

    const side = await page.locator('.docspress-col-side').boundingBox();
    const toc = await page.locator('.docspress-col-toc').boundingBox();
    const text = await page.locator('.docspress-col-main .wp-block-post-title').boundingBox();
    expect(side.x).toBe(0);
    expect(Math.round(toc.x + toc.width)).toBe(1440);
    expect(Math.abs(text.x + text.width / 2 - 720)).toBeLessThanOrEqual(4);

    const room = await page.evaluate(() => {
      const layout = document.querySelector('.docspress-layout');
      window.scrollTo({
        top: layout.getBoundingClientRect().top + window.scrollY + 300,
        behavior: 'instant',
      });
      return layout.getBoundingClientRect().bottom - window.innerHeight;
    });
    expect(room, 'the article is long enough to show the columns pinned').toBeGreaterThan(0);
    const nav = await page.locator('.docspress-col-side .docspress-side').boundingBox();
    const contents = await page.locator('.docspress-col-toc .docspress-toc').boundingBox();
    for (const { y } of [nav, contents]) {
      expect(y).toBeGreaterThanOrEqual(0);
      expect(y).toBeLessThanOrEqual(1);
    }
    expect(nav.height).toBeLessThanOrEqual(900);
  });

  test('on phones the navigation opens as a menu that Escape closes, and nothing scrolls sideways', async ({
    page,
  }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(ARTICLE);

    expect(
      await page.evaluate(
        () => document.documentElement.scrollWidth - document.documentElement.clientWidth
      )
    ).toBe(0);

    const menu = page.getByRole('button', { name: 'Menu', exact: true });
    const close = page.getByRole('button', { name: 'Close navigation' });
    await menu.focus();
    await page.keyboard.press('Enter');
    await expect(menu).toHaveAttribute('aria-expanded', 'true');
    await expect(close).toBeVisible();
    await expect(page.locator('.docspress-side [aria-current="page"]')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(menu).toHaveAttribute('aria-expanded', 'false');
    await expect(close).toBeHidden();
    await expect(menu).toBeFocused();
  });

  test('large type folds the article rails into compact navigation', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 900 });
    await page.goto(ARTICLE);
    await page.addStyleTag({ content: 'html { font-size: 44px !important; }' });

    const article = await page.locator('.docspress-col-main .docspress-content').boundingBox();
    expect(article.width).toBeGreaterThanOrEqual(850);
    await expect(page.getByRole('button', { name: 'Menu', exact: true })).toBeVisible();
    await expect(page.locator('.docspress-otp > summary')).toBeVisible();
  });
});

test.describe('Article template saved in DocsPress 2.x', () => {
  test.afterAll(({ requestUtils }) => requestUtils.deleteAllTemplates('wp_template'));

  const single = '<!-- wp:docspress/single {"align":"full"} /-->';
  const layouts = [
    ['single', single, true, true],
    ['single without its sidebar', single, false, true],
  ];
  for (const sidebar of [true, false]) {
    for (const toc of [true, false]) {
      layouts.push([
        `help-center, sidebar ${sidebar}, contents ${toc}`,
        `<!-- wp:docspress/help-center ${JSON.stringify({ align: 'full', sidebar, toc })} /-->`,
        sidebar,
        toc,
      ]);
    }
  }

  for (const [name, content, sidebar, toc] of layouts) {
    test(`${name}: the article keeps its width and stays centered`, async ({
      page,
      requestUtils,
    }) => {
      await saveArticleTemplate(requestUtils, content);
      await page.setViewportSize({ width: 1920, height: 900 });
      const mismatches = [];

      for (const route of toc ? [ARTICLE, ARTICLE_WITHOUT_HEADINGS] : [ARTICLE]) {
        await page.goto(route);
        const container = page.locator('.docspress-help-center[data-view="article"][data-width]');
        const contents = toc && route === ARTICLE;
        await expect(container.locator('.docspress-toc')).toHaveCount(contents ? 1 : 0);
        if (content === single && !sidebar) {
          // Single has no sidebar attribute. This is the markup Help Center renders without one.
          await container.evaluate((element) => {
            element.dataset.sidebar = 'off';
            const body = element.querySelector('.docspress-body');
            body.dataset.cols = body.dataset.cols.replace(/^side-/, '');
          });
        }
        await expect(container).toHaveAttribute('data-sidebar', sidebar ? 'on' : 'off');
        await expect(container.locator('.docspress-body')).toHaveAttribute(
          'data-cols',
          `${sidebar ? 'side-' : ''}main${contents ? '-toc' : ''}`
        );
        await page.addStyleTag({
          content: `
            html { font-size: var(--test-font-size) !important; }
            .docspress-help-center[data-width] { width: var(--test-width) !important; max-width: none !important; }
          `,
        });

        for (const fontSize of [16, 28, 44]) {
          for (const width of [600, 900, 920, 1024, 1056, 1280, 1366, 1440, 1752, 1800]) {
            const measured = await container.evaluate(
              (element, size) => {
                document.documentElement.style.setProperty(
                  '--test-font-size',
                  `${size.fontSize}px`
                );
                document.documentElement.style.setProperty('--test-width', `${size.width}px`);
                const outer = element.getBoundingClientRect();
                const article = element
                  .querySelector('.docspress-main .docspress-content')
                  .getBoundingClientRect();
                const shown = (selector) =>
                  Boolean(element.querySelector(selector)?.getClientRects().length);
                return {
                  width: outer.width,
                  articleWidth: article.width,
                  offset: article.x + article.width / 2 - outer.x - outer.width / 2,
                  contents: shown('.docspress-toc'),
                  navigation: shown('.docspress-side'),
                };
              },
              { width, fontSize }
            );
            const label = `${route}, ${width}px container, ${fontSize}px font`;
            expect(measured.width, label).toBe(width);
            if (measured.contents) {
              // Each rail takes 15rem and a gap of up to 64px. Below 19rem the contents must fold instead.
              const rails = sidebar ? 2 : 1;
              const room = Math.min(44 * fontSize, width - rails * (15 * fontSize + 64));
              const expected = Math.max(19 * fontSize, room);
              if (measured.articleWidth < expected - 1) {
                mismatches.push(
                  `${label}: article ${measured.articleWidth}px beside the contents, less than ${expected}px`
                );
              }
            } else {
              // The reading column is 44rem, or the whole container when that is narrower.
              const expected = Math.min(width, 44 * fontSize);
              if (Math.abs(measured.articleWidth - expected) > 1) {
                mismatches.push(
                  `${label}: article ${measured.articleWidth}px wide, not ${expected}px`
                );
              }
              if (Math.abs(measured.offset) > 2) {
                mismatches.push(`${label}: center offset ${measured.offset}px`);
              }
            }
            if (
              sidebar &&
              !measured.contents &&
              width >= 74 * fontSize + 128 &&
              !measured.navigation
            ) {
              mismatches.push(`${label}: the sidebar is hidden despite enough room for both rails`);
            }
          }
        }
      }

      expect(mismatches).toEqual([]);
    });
  }

  test('the Single block shows the phone menu and gives the title room', async ({
    page,
    requestUtils,
  }) => {
    await saveArticleTemplate(requestUtils, single);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(ARTICLE);

    const title = await page.locator('.docspress-main .docspress-title').boundingBox();
    expect(title.width).toBeGreaterThanOrEqual(195);
    await page.getByRole('button', { name: 'Menu' }).click();
    await expect(page.getByRole('button', { name: 'Close navigation' })).toBeVisible();
  });

  test('the article stays centered when the window widens with its menu open', async ({
    page,
    requestUtils,
  }) => {
    await saveArticleTemplate(requestUtils, single);
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto(ARTICLE_WITHOUT_HEADINGS);
    await page.addStyleTag({
      content: `
        html { font-size: 16px !important; }
        .docspress-help-center[data-width] { width: 100vw !important; max-width: none !important; }
      `,
    });

    const container = page.locator('.docspress-help-center[data-width]');
    const menu = container.getByRole('button', { name: 'Menu', exact: true });
    await menu.click();
    await expect(menu).toHaveAttribute('aria-expanded', 'true');

    await page.setViewportSize({ width: 1440, height: 900 });
    const main = await container.locator('.docspress-main .docspress-content').boundingBox();
    const outer = await container.boundingBox();
    expect(Math.abs(main.x + main.width / 2 - outer.x - outer.width / 2)).toBeLessThanOrEqual(2);
  });
});
