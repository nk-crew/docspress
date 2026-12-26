# DocsPress - Documentation, Knowledge Base & Help Center

* Contributors: nko
* Tags: documentation, knowledge base, help center, docs, wiki
* Requires at least: 6.9
* Tested up to: 7.2
* Requires PHP: 8.3
* Stable tag: 3.1.0
* License: GPLv2 or later
* License URI: <http://www.gnu.org/licenses/gpl-2.0.html>

Create documentation or a knowledge base with fast search and reader feedback. Pro adds a feedback board, roadmap, and AI chat widget.

## Description

DocsPress is a documentation plugin that turns a WordPress site into a help center. You write articles in the block editor and group them into collections. Readers search for an answer, open the right heading, and can tell you when something is missing.

Use it for product documentation, a customer knowledge base, user guides, an FAQ, or a team wiki. Your articles are WordPress posts and reader feedback is stored next to them, so both stay in your own database.

The [DocsPress documentation](https://docspress.org/docs/) runs on the plugin, so you can try the help center there before you install anything.

### Write and organize your docs

* Write in the block editor with the blocks you already use, including images, tables, code, and lists.
* Drag articles and collections into reading order in the Docs manager, a full-screen list of all your docs.
* Publish one set of docs, or keep separate docs for each plugin, app, or team on the same site.
* Write an article once and show it in several collections.
* Edit the help center templates in the Site Editor. Fonts and colors come from your theme, and classic themes work too.

### Help readers find the answer

* Readers press Cmd+K or Ctrl+K to search. Results appear as you type, and when a heading matches, the article opens at that heading.
* They move around with the sidebar, the table of contents, breadcrumbs, and previous and next links.
* Use Algolia DocSearch instead of the built-in search if you already have an index.

### Find out what your docs are missing

* Readers answer "Was this page helpful?" below each article. Turn on the suggestion form to let them leave a note.
* Notes arrive in a feedback inbox, where you can assign them, add a comment for your team, and mark them as resolved.
* DocsPress can email you about each new note. It does not store the reader's IP address.

### Let AI agents read your docs

* Every public article has a Markdown version at its own address and a Copy page button.
* Agents such as Claude Code and Cursor can search your docs, read articles, and write drafts through the WordPress MCP Adapter, a separate plugin. An editor still publishes every draft.
* This plugin does not send your docs to an AI service.

### Export and move your docs

* Save a set of docs as static HTML for an offline copy or an archive. Shared articles that the set shows are included.
* Move docs to another site with the WordPress export and import tools. Collections and their order move too, also when Single documentation is on. Settings and reader notes do not.

### DocsPress Pro: feedback board, roadmap, and AI chat widget

[DocsPress Pro](https://docspress.org/pricing/) is a separate paid plugin for WordPress 7.0 or later. It has everything listed above and adds:

* **Feedback board.** Customers post ideas, feature requests, and bugs, then vote and comment on them. [See our board](https://docspress.org/feedback/).
* **Public roadmap.** Requests move through Planned, In Progress, and Completed, and people who follow one get an email when its status changes.
* **Requests screen.** New requests wait for your approval. You can reply to comments and merge duplicates together with their votes.
* **AI help widget.** Visitors ask in a chat and get an answer from your published docs and feedback board, with links to the sources. You choose the pages it appears on and whether visitors need to sign in. [Try it on our site](https://docspress.org/features/ai-help-widget/).

AI answers use the provider you connect in WordPress, such as OpenAI, Anthropic, or Google, and that provider bills you separately. It receives the question, the last messages of the same chat, and matching passages from your public articles and board requests. If you also let AI suggest search terms, it receives your public articles and requests. The board and the roadmap work without AI.

### Links

* [Documentation](https://docspress.org/docs/)
* [All features](https://docspress.org/features/)
* [Update an existing DocsPress site](https://docspress.org/docs/upgrade/move-from-docspress-2/)
* [GitHub](https://github.com/nk-crew/docspress/)

### External services

DocsPress connects to an outside service only if you choose Algolia DocSearch in the settings. Readers' browsers then send the words they search for to Algolia ([terms](https://www.algolia.com/policies/terms), [privacy policy](https://www.algolia.com/policies/privacy)). The built-in search runs on your site.

### Credits

DocsPress was originally based on weDocs.

Collection icons include [Hugeicons Free](https://hugeicons.com/) under the MIT license. The full notice is bundled in `assets/collection-icons/LICENSE.md`.

## Installation

1. In WordPress, open **Plugins > Add Plugin** and search for `DocsPress`.
2. Click **Install Now**, then **Activate**. DocsPress creates a Documentation page, which becomes the home of your help center.
3. Open **Docs** in the WordPress menu and click **Create your first documentation**.
4. Add a collection and a new article, write it in the block editor, and publish.

To install from a ZIP file, use **Plugins > Add Plugin > Upload Plugin**.

## Frequently Asked Questions

### How do I create a knowledge base in WordPress?

Install DocsPress, open **Docs**, and create your first documentation. Add a collection for each topic, then write articles in it. The help center with search and navigation is published on your Documentation page. The guide to [your first article](https://docspress.org/docs/get-started/write-your-first-article/) shows each step.

### Is DocsPress free?

Yes. The plugin on WordPress.org is free and has no limit on docs or articles. It does not include the feedback board, the roadmap, or the AI help widget. Those come with [DocsPress Pro](https://docspress.org/pricing/).

### Is DocsPress a help desk?

It covers the self-service side of a help desk, where customers find answers without writing to you. It has no support tickets or live chat with agents, so you can run it next to the helpdesk plugin or service you already use.

### Can customers send feature requests and vote on them?

Yes, with the feedback board in DocsPress Pro. Visitors read the board without an account and sign in to your site to post or vote. The free plugin collects private feedback about each article.

### Can I add an AI chatbot that answers from my documentation?

Yes, with the AI help widget in DocsPress Pro. It searches your published articles and the feedback board, then answers with links to the pages it used. When the docs have no answer, it shows the closest pages and, if you add one, a link to your support. Connect an AI provider under **Settings > Connectors** in WordPress, then turn on AI answers in the DocsPress settings. Only signed-in users can ask until you open it to everyone.

### Can AI tools such as Claude or Cursor work with my docs?

Yes, in the free plugin. To read a public article as Markdown, replace the slash at the end of its address with `.md`, or use the Copy page button. To let an agent search your docs and write drafts, install the WordPress MCP Adapter plugin and [connect the agent](https://docspress.org/docs/ai-agents/connect-an-ai-agent/).

### Will it work with my theme?

DocsPress works with block themes and classic themes. It uses the fonts and colors of the theme, and on a block theme you can rearrange the help center in the Site Editor.

### Can I publish documentation for several plugins or apps on one site?

Yes. Each documentation has its own home and sidebar, and readers can switch between them. If you need only one, the Single documentation setting gives articles shorter addresses.

### Can I use it as an internal wiki?

Yes, on a site that only your team can open. DocsPress has no setting for which roles can read an article, so on a public site published articles are visible to everyone.

### Can I add an FAQ page?

Yes. Write the questions in one article and put each answer in a Details block, which opens on click. You can also give each question its own article, so each one is a separate search result.

### What happens when I update from an earlier DocsPress?

Your articles and their addresses stay, and DocsPress copies your settings. The help center and the admin screens look different, and a few older sidebar settings no longer apply. Try the update on a staging copy first and read [what to check](https://docspress.org/docs/upgrade/move-from-docspress-2/).

### How do I run JavaScript after AJAX navigation?

If you need to run JavaScript after AJAX navigation, use **Docs > Settings > Article features > AJAX custom JavaScript** or listen for the `docspress_ajax_loaded` event:

    document.addEventListener( 'docspress_ajax_loaded', () => {
        // Initialize scripts for the loaded article.
    } );

## Screenshots

1. The help center home with search and a card for each collection of articles.
2. A documentation article with the sidebar, the table of contents, and Copy page.
3. Search opens with Cmd+K or Ctrl+K and shows matching articles as you type.
4. The Docs manager in WordPress, where you arrange collections and articles.
5. The feedback inbox with a reader's note about an article.
6. Article settings for comments, heading anchors, and reader feedback.

## Changelog

**[See the full, up-to-date changelog](https://github.com/nk-crew/docspress/blob/master/CHANGELOG.md)**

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

The full history is in the [CHANGELOG.md](https://github.com/nk-crew/docspress/blob/master/CHANGELOG.md) file.

## Upgrade Notice

= 3.0.4 =

Updating from 2.x requires WordPress 6.9+ and PHP 8.3+. Back up and test the update on staging, including any legacy PHP template overrides. If you use a page cache or a CDN, clear it after the update, or cached docs load without their styles.

= 3.0.1 =

Updating from 2.x requires WordPress 6.9+ and PHP 8.3+. Back up and test the update on staging, including any legacy PHP template overrides. If you use a page cache or a CDN, clear it after the update, or cached docs load without their styles.

= 3.0.0 =

Requires WordPress 6.9+ and PHP 8.3+. Back up and test the update on staging, including any legacy PHP template overrides. If you use a page cache or a CDN, clear it after the update, or cached docs load without their styles.
