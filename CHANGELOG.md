# Changelog

All notable changes to this project will be documented in this file.

= 3.1.0 - Dec 26, 2026 =

* added the number of private, pending, and scheduled articles left out of the ZIP to the HTML export dialog
* changed pages with Algolia DocSearch to load its script only when a reader opens search
* changed docs search for AI agents to return the closest articles when none has every word of the question
* changed creating an article or collection to require the right to edit the documentation it goes into
* changed the message after moving an article to trash to name the other docs that showed it
* fixed feedback votes and suggestions failing on pages that a cache kept for more than a day
* fixed readers being able to vote for the same article again after voting for another one
* fixed updates giving editors and DocsPress Managers back the rights that a site owner took away
* fixed copies of articles losing their categories
* fixed a failed copy leaving some of its articles behind
* fixed backslashes disappearing from titles in the Docs manager
* fixed links to articles with non-Latin addresses not opening in an exported ZIP; the files of these pages have new names
* fixed background images of some styles missing from an exported ZIP
* fixed HTML export stopping on themes that add a class with the letters "amp" to the page
* fixed HTML export adding files other than styles, scripts, images, and fonts to the ZIP when a page linked to them
* **Pro:**
* fixed Planned requests missing from the open list of the feedback board on sites where the New status was added twice

= 3.0.4 - Dec 24, 2026 =

* fixed the Algolia DocSearch button being wider than the sidebar in the 2.x templates
* fixed the text in the Algolia DocSearch window not being centered on themes that add padding to form fields

= 3.0.3 - Dec 24, 2026 =

* changed the 2.x templates to load articles, documentation pages, and the docs home faster on sites with many articles
* changed search inside a documentation to use fewer database queries
* changed opening an article without a page load to skip images outside the article on classic themes and in the 2.x templates
* changed Algolia DocSearch to version 4
* **Pro:**
* changed DocsPress Pro to use fewer database queries on every page of the site, and on feedback requests with many comments
* fixed support email links in the Help widget leading to a missing page on sites behind Cloudflare

= 3.0.2 - Dec 19, 2026 =

* changed docs search to rank articles by how well they match: an article no longer needs every word of the question, and matches in headings and titles come first
* added a Show all results link under the results in the search window
* **Pro:**
* changed the Help widget to rank articles and requests with the same formula as the docs search window
* added search terms suggested by AI to the docs search window, so Ctrl K finds an article by the same words as the Help widget
* changed DocsPress Pro to show the Update DocsPress notice when the free plugin installed on its own is older than 3.0.2

= 3.0.1 - Dec 11, 2026 =

* changed opening an article with an image lightbox, accordion, tabs, or another interactive block to a normal page load on sites with a classic theme, 2.x PHP templates, or AJAX custom JavaScript
* fixed image lightboxes, accordions, tabs, and other interactive blocks not working after a reader switched to another article on sites updated from 2.x and on classic themes
* fixed an accordion opened in one article staying open in the next one
* fixed the next article opening scrolled below the top of the page
* fixed the page sliding to its position after a reader switched articles on themes with smooth scrolling
* fixed the Back and Forward buttons losing the place where the reader left a long article
* **Pro:**
* changed the feedback board and Help widget to keep working without an active license: visitors can still post requests, vote, follow, comment, and get AI answers
* changed Docs > Requests to let you approve, edit, trash, and answer requests without an active license; only Progress and Merge are read-only
* changed Pause AI answers and turning off suggested search terms to work without an active license, so you can always stop the use of your AI provider
* changed DocsPress Pro blocks to leave the block inserter without an active license; the blocks already on your pages keep working, and their settings are read-only
* added a notice with a link to activate or renew the license on top of the Docs screens from the first day without an active license

= 3.0.0 - Dec 11, 2026 =

Read [what to check before updating from 2.x](https://docspress.org/docs/upgrade/move-from-docspress-2/) and try the update on a staging copy first. Articles, their addresses, and settings stay in place, and the original 2.x settings are kept in case you roll back. If a page cache or a CDN serves your docs, clear it after the update, because pages saved by the earlier version load without their styles.

* changed required WordPress version to 6.9
* added a new help center design: a home page with collection cards, a sidebar, a table of contents, and previous and next links
* added help center templates for the Site Editor, built from separate blocks you can rearrange
* added a search window that opens with Cmd+K, Ctrl+K, or `/`, shows results as you type, and opens articles at the matching heading
* added a new full-screen Docs manager where you drag articles and collections, move or trash several at once, and undo it
* added showing one article in several collections, and custom links in the sidebar
* added icons for collections on WordPress 7.1 and later
* added Single documentation setting, which gives shorter article addresses to sites with one set of docs
* added a feedback inbox that stores readers' notes, with assignees, statuses, and comments for your team
* added support for the WordPress tools that export and erase personal data for reader feedback
* added a Markdown version of every public article and a Copy page button
* added tools for AI agents to search docs, read articles, and create drafts through the WordPress MCP Adapter plugin
* added Tools > DocsPress legacy exports, where you can delete public copies left by earlier HTML exports
* changed the DocsPress admin menu to Docs, with settings on the same screen as your articles
* changed HTML export to send you the ZIP file without leaving a public copy on the site
* changed the Editor role to create, publish, and manage all docs
* changed search to leave out password-protected docs for readers who cannot edit them
* changed Algolia DocSearch to load its files from your site instead of the jsDelivr CDN
* removed the reader's IP address from feedback emails
* fixed blocks and shortcodes not working in the content of the documentation page
* fixed missing styles when a reader switched to another article without a page reload
* fixed the Back button leaving the wrong article on the page with 2.x PHP templates
* fixed DocSearch disappearing when a reader switched to another article with 2.x PHP templates
* fixed search not finding nested articles on block themes
* fixed documentation not fitting narrow screens
* fixed most of the Docs menu missing on the first page after the plugin is activated
* fixed the DocsPress options in the article editor staying in English on sites in other languages
* fixed HTML export leaving WebP and AVIF images, theme fonts, and some scripts out of the ZIP
* deprecated PHP templates in `your-theme/docspress/` and the `docspress_template_loader_files` filter; they still work, but will be removed in the next major version
* deprecated the settings for top articles, parent documentation links, and always expanded child links; the new help center does not use them, except that the parent links setting still controls where the basic search looks
* changed the `docspress_breadcrumbs_array` filter: in the new help center, breadcrumbs start at the documentation, without Home and Docs
* deprecated `DocsPress_Suggestion::get_ip_address()`, which now returns an empty string, and `DocsPress_Ajax::suggestion_allowed()`; both will be removed in the next major version
* **Pro:**
* added DocsPress Pro, the first release. It includes DocsPress 3.0.0, so the free plugin does not have to be active, and requires WordPress 7.0 and PHP 8.3 or later
* added a feedback board where customers post ideas, feature requests, and bugs, then vote and comment on them
* added filters, sorting, and search to the feedback board
* added a public roadmap with Planned, In Progress, and Completed columns
* added Docs > Requests, where you approve new requests, change their status, reply to comments, and merge duplicates together with their votes
* added emails to people who follow a request when its status changes, with a link to unsubscribe
* added templates for the board, the roadmap, and request pages to the Site Editor
* added a Help widget, a chat that answers visitors from your published docs and feedback board and links to the sources
* added Help widget settings for the pages it appears on, who can ask, daily answer limits, and a support link or email
* added a Help widget block, where you choose the docs and requests it answers from
* added a choice of AI model for answers from the providers connected in WordPress; without a provider, the widget searches your docs
* added search terms suggested by AI, so the Help widget finds an article when a visitor uses different words
* added license activation and automatic updates in Docs > Settings > License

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
