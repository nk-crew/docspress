# Upgrade DocsPress from 2.x to 3.0

DocsPress 3.0 requires WordPress 6.9 or later and PHP 8.3 or later. Update WordPress first. Before replacing the plugin, back up your site and try the update on a staging or local copy.

1. On the copy, open the documentation archive, the home page of one set of docs, and an article with a nested URL. Note the categories, article order, and any theme customizations you rely on.
2. Update DocsPress and clear your page cache and CDN. Pages cached under 2.x ask for a stylesheet address that no longer exists. Then open the same URLs. DocsPress keeps your posts, categories, and URLs in place. If you selected a custom documentation archive page, verify that it still opens at the same address.
3. Open **Docs → Settings** and check the **Documentation**, **Article features** and **HTML export** tabs. The first run copies your 2.x settings. Later page loads leave your 3.0 settings in place.
4. Check your documentation homepage and an article on desktop and mobile. Test search and links between articles, and check any CSS or theme code that customizes the documentation. On block themes, use **Appearance → Editor → Templates** to edit the DocsPress layouts.

## Theme customizations

- PHP files in your theme's `docspress/` directory and the `docspress_template_loader_files` filter still work in 3.0. WordPress reports their use as deprecated. Replace them with DocsPress blocks and block templates before the next major version, when the PHP override support will be removed.
- CSS that targets the old archive and sidebar markup can need changes for the block help center. Check any styling for the archive, sidebar, content width, and headings on the upgraded copy.
- The block help center uses a documentation switcher and two levels of sidebar navigation. Its layout ignores the legacy top-article list, parent documentation links, and always-expand-child-links settings. The parent links setting still controls the scope of basic search.
- If you filter `docspress_breadcrumbs_array`, check any code that removes the first two items. The block help center now passes article breadcrumbs starting at the documentation title, without Home and Docs.
- `DocsPress_Suggestion::get_ip_address()` returns an empty string. `DocsPress_Ajax::suggestion_allowed()` is deprecated. Both methods will be removed in the next major version. Use `DocsPress_Feedback::submit()` to submit feedback from plugin code.

## Roll back

If you turned on **Single documentation**, choose **Keep documentation in URLs** in **Docs → Settings** and save first. 2.x does not know this layout. Then reinstall the 2.x version you backed up. It will read the original settings. When you return to 3.0, DocsPress uses the settings it saved in 3.0 before the rollback. If you changed settings while back on 2.x, reapply those changes in 3.0. Any feedback stored in the 3.0 inbox is accessible again after you return to 3.0.
