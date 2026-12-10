import { expect, test } from '@wordpress/e2e-test-utils-playwright';

// WordPress 7.3 removes the private component APIs that 7.2 deprecates.
const removePrivateApis = `
( () => {
  const { unlock } = wp.privateApis.__dangerousOptInToUnstableAPIsOnlyForCoreModules( 'I acknowledge private features are not for use in themes or plugins and doing so will break in the next version of WordPress.', '@wordpress/edit-site' );
  delete unlock( wp.components.privateApis ).Menu;
} )();`;

for (const removed of [false, true]) {
	test(`the tables open without deprecated or removed WordPress components, ${
		removed ? 'components removed' : 'components as shipped'
	}`, async ({ admin, page }) => {
		if (removed) {
			await page.route(
				/\/wp-includes\/js\/dist\/components(\.min)?\.js/,
				async (route) => {
					const response = await route.fetch();
					await route.fulfill({
						response,
						body: `${await response.text()}\n${removePrivateApis}`,
					});
				}
			);
		}
		const problems = [];
		page.on('console', (message) => {
			if (['warning', 'error'].includes(message.type())) {
				problems.push(message.text());
			}
		});
		page.on('pageerror', (error) => problems.push(error.message));

		for (const query of [
			'canvas=list',
			'view=shared',
			'view=feedback',
			'view=categories',
		]) {
			await admin.visitAdminPage('admin.php', `page=docspress&${query}`);
			await expect(
				page.locator('.docspress-manager table tbody tr').first()
			).toBeVisible();
			const viewOptions = page.getByRole('button', {
				name: 'View options',
			});
			const appearance = page.getByRole('heading', {
				name: 'Appearance',
			});
			await viewOptions.click();
			await expect(appearance).toBeVisible();
			await viewOptions.click();
			await expect(appearance).toBeHidden();

			if (query !== 'view=feedback') {
				await page
					.locator('tbody')
					.getByRole('button', { name: 'Actions' })
					.first()
					.click();
				await expect(page.getByRole('menuitem').first()).toBeVisible();
				await page.keyboard.press('Escape');
			}
		}
		expect(problems).toEqual([]);
	});
}
