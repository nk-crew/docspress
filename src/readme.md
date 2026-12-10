# DocsPress - Online Documentation

* Contributors: nko
* Tags: documentation, document, help, knowledge base, export
* Requires at least: 6.9
* Tested up to: 7.2
* Requires PHP: 8.3
* Stable tag: @@plugin_version
* License: GPLv2 or later
* License URI: <http://www.gnu.org/licenses/gpl-2.0.html>

Build a help center in WordPress with searchable articles, collections, and reader feedback.

## Description

DocsPress turns your WordPress site into a help center. Write articles in the block editor, group them into collections, and manage them from the Docs menu. Use one help center for a single product or publish separate documentation sets on the same site.

Readers can search the help center, follow links between articles, and jump to a section from the table of contents. On block themes, customize the help center templates with the Site Editor.

### Links

* [Documentation and live demo](https://docspress.org/docs/)
* [Upgrade from DocsPress 2.x](https://docspress.org/docs/upgrade/move-from-docspress-2/)
* [GitHub](https://github.com/nk-crew/docspress/)

## Features

* Organize and reorder articles and collections in the Docs manager.
* Give readers searchable docs, article navigation, and linked headings.
* Collect helpfulness votes and feedback. Enable article comments when you want a public discussion.
* Expose public articles as Markdown, or export documentation as static HTML.
* Customize the layout with DocsPress blocks and block templates.

DocsPress was originally based on weDocs.

Collection icons include [Hugeicons Free](https://hugeicons.com/) under the MIT license. The full notice is bundled in `assets/collection-icons/LICENSE.md`.

## Installation

### Automatic installation

Automatic installation is the easiest option as WordPress handles the file transfers itself and you don’t need to leave your web browser. To do an automatic install of DocsPress, log in to your WordPress dashboard, navigate to the Plugins menu and click Add New.

In the search field type `DocsPress` and click Search Plugins. Once you’ve found our plugin you can view details about it such as the point release, rating and description. Most importantly of course, you can install it by simply clicking “Install Now”.

### Manual installation

The manual installation method involves downloading our DocsPress plugin and uploading it to your webserver via your favourite FTP application. The WordPress codex contains [instructions on how to do this here](https://codex.wordpress.org/Managing_Plugins#Manual_Plugin_Installation).

## Frequently Asked Questions

### Run JavaScript after AJAX navigation

If you need to run JavaScript after AJAX navigation, use **Docs > Settings > Article features > AJAX custom JavaScript** or listen for the `docspress_ajax_loaded` event:

    document.addEventListener( 'docspress_ajax_loaded', () => {
        // Initialize scripts for the loaded article.
    } );

## Screenshots

1. The help center home with search, popular articles, and an icon card for each collection.
2. Search opens in a dialog and lists matching articles as you type.
3. An article with collection navigation, a table of contents, and Copy page.
4. The Docs manager in WordPress, where editors organize collections and articles.
5. The help center article template in the Site Editor, built from DocsPress blocks such as Feedback.

## Changelog

**[See the full, up-to-date changelog](https://github.com/nk-crew/docspress/blob/master/CHANGELOG.md)**

= 3.0.0 =

* Requires WordPress 6.9 or later.
* Redesigned the help center around block templates, with collection cards, a documentation switcher, and a table of contents on articles.
* Updated the Docs manager for organizing documentation sets, collections, and articles. Added a single-documentation mode for sites that need one set of docs.
* Added Markdown versions of public articles and a feedback inbox in the Docs menu.
* Copies DocsPress 2.x settings on first load. The original options remain available if you roll back to 2.x.
* Deprecated PHP template overrides in `your-theme/docspress/` and the `docspress_template_loader_files` filter. They still work in 3.0 and will be removed in the next major version. Use DocsPress blocks and block templates for new layouts.
* Deprecated the top articles, parent documentation links, and always-expand-child-links settings for the block help center. The parent links setting still controls the basic search scope.
* Article breadcrumbs passed to `docspress_breadcrumbs_array` in the block help center now start at the documentation. They no longer include Home or Docs.
* Deprecated `DocsPress_Suggestion::get_ip_address()` and `DocsPress_Ajax::suggestion_allowed()`. Both will be removed in the next major version. The IP method now returns an empty string.

= 2.6.0 - Oct 24, 2026 =

* added WordPress 7.2 compatibility
* changed required PHP version to 8.3
* changed removing a doc in the DocsPress admin to move it and its child docs to the trash instead of deleting them permanently
* changed custom JS and export custom CSS settings to be saved only by users allowed to post unfiltered HTML
* security fix: the DocsPress admin menu and its actions did not check the user's docs permissions
* security fix: feedback votes from visitors could change other data stored on a post
* limited suggestion emails to 3 per visitor every 10 minutes and 50 per site a day
* fixed HTML in a doc's navigation title being printed on the page
* fixed admin dialogs closing without a message when an action is refused
* fixed 'undefined' shown after a feedback vote or suggestion on a page left open for a long time; a reload message is shown instead

= 2.5.5 - Aug 26, 2026 =

* added WordPress 7.1 compatibility
* fixed a fatal error on PHP 8 when a settings section added by another plugin carried a description
* fixed a PHP notice logged on every HTML export

= 2.5.4 - Jun 10, 2026 =

* tested up to WordPress 7.0
* changed required PHP version to 7.4
* migrated admin DocsPress app to Vue 3
* updated SweetAlert2, anchor-js, and build toolchain dependencies
* minor changes

= 2.5.3 - May 21, 2025 =

* fixed XSS vulnerability - subscribers could previously execute AJAX functions to export docs

= 2.5.2 - Mar 13, 2025 =

* fixed export function in PHP 8+

= 2.5.1 - Nov 28, 2024 =

* fixed PHP 8 warnings
* fixed warning from comments output in block themes
* fixed text domain loading - move to init action
* check compatibility with WordPress 6.7

= 2.5.0 - May 25, 2024 =

* added post meta for documentation articles to set a custom title displayed in the sidebar navigation
* fixed sidebar scroll to active item wrong calculation
* fixed first loading DocSearch jump
* fixed FSE templates editing and saving JS errors
* fixed FSE templates in WordPress 6.4 new block hooks
* changed the initSidebarScroll method to run earlier without waiting for the document 'ready' event

= 2.4.4 - Feb 7, 2024 =

* added support for custom ordered categories (using 3rd-party plugin for custom taxonomies order)
* fixed AJAX stuck when clicking on Documentation archive link
* fixed docs archive page displaying next and prev links in meta tags in Yoast plugin

= 2.4.3 - Dec 26, 2023 =

* added automatic sidebar scroll to active item when sidebar is scrollable

= 2.4.2 - Nov 28, 2023 =

* changed tested WP version to 6.4
* changed minimal WP version to 6.2
* fixed `docspress_ajax_loaded` usage error because of jQuery used

= 2.4.0 - Nov 28, 2023 =

* added blocks version to v3 - allows to enable blocks iframe editor
* added output attributes with useBlockProps and get_block_wrapper_attributes in blocks
* hide FSE blocks from standard editor
* changed block templates align to wide
* changed Helpfulness old metabox to use Gutenberg API
* remove possibility to add FSE blocks multiple times
* removed jQuery dependency on frontend

= 2.3.1 - May 6, 2023 =

* added support for DocSearch
* added support for navigation category titles when enabled "Display Parent Links" setting

= 2.3.0 - Jul 1, 2022 =

* added support for FSE themes
* added CSS variables support
* improved styles for Twenty themes
* simplified styles
* changed required PHP version to 7.2
* removed IE support

= 2.2.7 - Dec 24, 2021 =

* improved feedback email template
* improved feedback mailing function (better reply to and subject lines)

= 2.2.6 - Dec 24, 2021 =

* fixed docs suggestion email Reply-To field (should refer to feedback sender email)

= 2.2.5 - Aug 20, 2021 =

* fixed private docs displaying for admins

= 2.2.4 - Jul 16, 2021 =

* tested up to WP 5.8

= 2.2.3 - Mar 4, 2021 =

* removed usage of deprecated jQuery ready event
* tested up to WordPress 5.7
* changed GitHub repo url

= 2.2.2 - Oct 19, 2020 =

* improved admin UI
* improved thumbnail size for admin documentation
* updated vendor scripts
* fixed bug when trying to delete documentation, but deleted another documentation

= 2.2.1 - Aug 10, 2020 =

* added RTL support
* fixed email template long words break

= 2.2.0 - Mar 23, 2020 =

* improved feedback suggestion email template
* enqueue assets on DocsPress pages only
* fixed breadcrumbs structured data error

= 2.1.2 =

* changed position of anchor link to right (fixes Ghost Kit numbered headings conflict)

= 2.1.1 =

* fixed DocsPress archive page title

= 2.1.0 =

* added Suggestion form option (show after user added feedback)
* added categories in admin docs list
* added possibility to change helpfulness in post metabox
* fixed anchors initialization after ajax load
* prevent cloning helpfulness meta

= 2.0.1 =

* fixed feedback click action js error
* fixed search result in the end of the excerpt text showed "1"

= 2.0.0 =

* updated overall styles
* added ajax search field in sidebar
* added 3rd-level docs support
* added categories support
* added option to hide feedback count
* added support for anchor links in content headings
* added helper styles for default wp themes
* added option to show all parent documentations in sidebar (if you don't need multiple documentations)
* added label in breadcrumbs archive page from selected archive page title
* added option to disable comments on single doc
* added scroll to top when ajax loading doc
* changed archive docs titles to h2
* rename permalink 'docs' to the selected archive page slug
* fixed [] array usage
* fixed archive articles number -1
* a lot of minor changed and fixes

= 1.0.0 =

* Initial Release

The full history is in the [CHANGELOG.md](https://github.com/nk-crew/docspress/blob/master/CHANGELOG.md) file.

## Upgrade Notice

= 3.0.0 =

Requires WordPress 6.9+ and PHP 8.3+. Back up and test the update on staging, including any legacy PHP template overrides.
