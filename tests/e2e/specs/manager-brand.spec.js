import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { version } from '../../../package.json';

const oldStyles = `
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
`;

for (const width of [1440, 390]) {
  test(`the manager logo remains readable when the old stylesheet URL is cached, ${width}px`, async ({
    admin,
    page,
  }) => {
    await page.route(
      (url) =>
        url.pathname.endsWith('/assets/admin/css/manager.min.css') &&
        url.searchParams.get('ver') === version,
      async (route) => {
        const response = await route.fetch();
        await route.fulfill({ response, body: (await response.text()) + oldStyles });
      }
    );
    await page.setViewportSize({ width, height: 900 });
    await admin.visitAdminPage('admin.php', 'page=docspress');

    const logo = page.getByRole('link', { name: 'Go to the Dashboard' });
    const images = logo.locator('img');
    await expect(images).toHaveCount(2);
    await images.evaluateAll((elements) => Promise.all(elements.map((image) => image.decode())));
    const mark = await images.nth(0).boundingBox();
    const wordmark = await images.nth(1).boundingBox();
    const link = await logo.boundingBox();

    expect(mark.x).toBeGreaterThanOrEqual(link.x);
    expect(wordmark.x).toBeGreaterThan(mark.x + mark.width);
    expect([wordmark.width, wordmark.height]).toEqual([78, 20]);
    expect(wordmark.x + wordmark.width).toBeLessThanOrEqual(link.x + link.width);

    // Skip links and an update notice can come first, depending on the WordPress version.
    const focused = () => logo.evaluate((element) => element === document.activeElement);
    for (let i = 0; i < 4 && !(await focused()); i += 1) {
      await page.keyboard.press('Tab');
    }
    await expect(logo).toBeFocused();
    expect(
      await logo.evaluate((element) => {
        const { boxShadow, outlineStyle } = getComputedStyle(element);
        return (
          element.matches(':focus-visible') && (boxShadow !== 'none' || outlineStyle !== 'none')
        );
      })
    ).toBe(true);
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/wp-admin\/$/);
  });
}
