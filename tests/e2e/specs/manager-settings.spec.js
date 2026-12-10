import { expect, test } from '@wordpress/e2e-test-utils-playwright';

for (const width of [1440, 390]) {
  test(`settings keep one visible form and its draft through tab navigation, ${width}px`, async ({
    admin,
    page,
  }) => {
    await page.setViewportSize({ width, height: 900 });
    await admin.visitAdminPage('admin.php', 'page=docspress&view=feedback');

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

    const misaligned = await workspace
      .locator('.docspress-manager-settings__row')
      .evaluateAll((rows) => {
        const left = (element) => {
          const range = document.createRange();
          range.selectNodeContents(element);
          return range.getBoundingClientRect().left;
        };
        return rows
          .filter((row) => row.offsetParent && row.querySelector('.components-base-control__help'))
          .filter(
            (row) =>
              Math.abs(
                left(row.querySelector('label')) -
                  left(row.querySelector('.components-base-control__help'))
              ) > 1
          )
          .map((row) => row.querySelector('label').textContent);
      });
    expect(misaligned).toEqual([]);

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

    await admin.visitAdminPage('admin.php', 'page=docspress&view=settings');
    await articles.click();
    await email.focus();
    await page.goBack();
    await expect(documentation).toBeFocused();

    const unknown = '#docspress-settings-unregistered';
    await page.goto(`/wp-admin/admin.php?page=docspress&view=settings&setting=articles${unknown}`);
    await expect(articles).toHaveAttribute('aria-current', 'page');
    expect(new URL(page.url()).hash).toBe(unknown);

    await page.goto(
      '/wp-admin/admin.php?page=docspress&view=settings&setting=articles#docspress-settings-export'
    );
    await expect(tabs.getByRole('link', { name: 'HTML export' })).toHaveAttribute(
      'aria-current',
      'page'
    );
    expect(new URL(page.url()).searchParams.get('setting')).toBe('export');
    expect(new URL(page.url()).hash).toBe('');
  });
}
