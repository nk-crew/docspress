# Upgrade DocsPress from 2.x to 3.0

DocsPress 3.0 requires WordPress 6.9 or later and PHP 8.3 or later. Update WordPress first. Before replacing the plugin, back up your site and try the update on a staging or local copy.

1. Open your documentation home, a product, and an article with a nested URL on the copy. Note the product groups, article order, and any theme customizations you rely on.
2. Update DocsPress, then open the same URLs. DocsPress keeps your posts, products, product groups, and URLs in place. If you selected a custom documentation archive page, verify that it still opens at the same address.
3. Open **DocsPress → Settings** and verify your archive page, search, feedback, AJAX navigation, and export settings. The first run copies your 2.x settings. Later page loads leave your 3.0 settings in place.
4. Check your documentation homepage and an article on desktop and mobile. Test search and links between articles, and check any CSS or theme code that customizes the documentation. On block themes, use **Appearance → Editor → Templates** to edit the DocsPress layouts.

## Theme customizations

- PHP files in your theme's `docspress/` directory and the `docspress_template_loader_files` filter still work in 3.0. WordPress reports their use as deprecated. Replace them with DocsPress blocks and block templates before the next major version, when the PHP override support will be removed.
- CSS that targets the old archive and sidebar markup can need changes for the block help center. Check any styling for the archive, sidebar, content width, and headings on the upgraded copy.
- The block help center uses a product switcher and two levels of sidebar navigation. Its layout ignores the legacy top-article list, parent product links, and always-expand-child-links settings. The parent links setting still controls the scope of basic search.
- If you filter `docspress_breadcrumbs_array`, check any code that removes the first two items. The block help center now passes article breadcrumbs starting at the product, without Home and Docs.
- `DocsPress_Suggestion::get_ip_address()` returns an empty string. `DocsPress_Ajax::suggestion_allowed()` is deprecated. Both methods will be removed in the next major version. Use `DocsPress_Feedback::submit()` to submit feedback from plugin code.

## Roll back

Reinstall the 2.x version you backed up. It will read the original settings. When you return to 3.0, DocsPress uses the settings it saved in 3.0 before the rollback. If you changed settings while back on 2.x, reapply those changes in 3.0. Any feedback stored in the 3.0 inbox is accessible again after you return to 3.0.
