import { expect, test } from '@wordpress/e2e-test-utils-playwright';

test.describe('Docs app', () => {
  test('opens from the WordPress menu, lists a documentation and adds an article to it', async ({
    admin,
    page,
  }) => {
    const problems = [];
    page.on('pageerror', (error) => problems.push(error.message));

    await admin.visitAdminPage('index.php');
    await page.locator('#toplevel_page_docspress > a').click();

    const workspace = page.getByRole('region', { name: 'Docs workspace' });
    await workspace.getByRole('link', { name: 'Acme Widget' }).click();
    await expect(workspace.getByRole('link', { name: 'Getting Started' })).toBeVisible();
    await expect(workspace.getByRole('link', { name: 'Install the widget' })).toBeVisible();

    await workspace.getByRole('button', { name: 'New article' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('textbox', { name: 'Name' }).fill('Remove the widget');
    await dialog.getByRole('button', { name: 'Add draft' }).click();
    await expect(workspace.getByRole('link', { name: 'Remove the widget' })).toBeVisible();

    await page.reload();
    await expect(workspace.getByRole('link', { name: 'Remove the widget' })).toBeVisible();
    expect(problems).toEqual([]);
  });
});
