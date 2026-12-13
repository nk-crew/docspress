# DocsPress design

The reader styles live in `assets/css/help-center.scss`, with markup in
`includes/class-help-center-view.php` and block templates in `templates/block-templates/`.
The Docs admin styles live in `assets/admin/css/manager.scss`.

## Docs admin

- Follow Appearance → Editor for the dark navigation and framed workspace. Group sidebar links
  under Content, Inbox and Configuration. Omit empty groups, give each screen a recognizable icon
  and reserve the external arrow for links that leave Docs.
- The WordPress Docs submenu lists the same app screens in the same groups, with a hairline between
  groups and no group names. The line is white at 18%, or black at 12% in the Light admin color
  scheme. Links that leave Docs, such as Templates, and single Settings tabs stay out of it.
- Give Settings one sidebar entry and keep it highlighted on all its tabs. Show accessible core
  and extension sections as URL-backed tabs in the white header. Tabs wrap on narrow screens.
- Follow Visual Portfolio's settings hierarchy. Group related WordPress controls into white,
  bordered cards on the light workspace. Use sentence case for labels and keep help text with
  its field, aligned with the start of its label. Controls sit on the right: a toggle in line with
  its label, a text or select field centered on the label and help together. A long value, such as
  a license key, takes its own row under the label with its button beside it. Let text and select
  fields stack when the workspace gets narrow.
- Show one Save changes action per editable tab and keep it reachable on narrow screens. Keep
  drafts when switching tabs, including values in temporarily hidden fields. Give independent
  actions, such as a widget test, their own card, label and status.

Use `@wordpress/icons` in `#0B7A75` for DocsPress blocks, matching the 24px grid and line weight when extending the set.
Use the DocsPress letter mark without a background for the shared DocsPress category.

## Direction

- The reference is a modern documentation site, such as the Polar docs
  (polar.sh/docs): navigation pinned to the left edge of the screen, the table of contents pinned
  to the right edge, one centered column of text between them, quiet one-pixel lines, and
  restraint everywhere else. Study its layout, spacing and type scale, never its brand.
- The help center must fit any theme. The font family, the link color and the accent come from
  the active theme. Layout, spacing, radii and the default type scale belong to the help center. Saved Global Styles
  and block typography take precedence over the default sizes.
- Cards are the pattern for lists of documentation sets and collections. Lists of articles stay plain
  rows of links.
- At most two navigation levels: a collection heading and its articles.

## Color

Every color derives from the theme's text color, so light, dark and tinted themes all work.

| Token | Value | Use |
| --- | --- | --- |
| `--dp-strong` | theme `contrast` preset, else the text color | headings, the current item, titles |
| `--dp-body` | text color at 88% | article text |
| `--dp-muted` | text color at 72% | secondary text, inactive navigation, meta |
| `--dp-line` | text color at 11% | every divider and card border |
| `--dp-line-strong` | text color at 22% | control borders, hover borders |
| `--dp-surface` | text color at 4% | quiet fills: code blocks, callouts, the home band, the pager tray |
| `--dp-surface-strong` | text color at 7% | inline code, pressed and hovered controls |
| `--dp-base` | theme `base` preset, else `canvas` | only for things that float: menus, windows, the phone menu, the next-page card |
| `--dp-accent` | theme `primary` preset, else `--dp-strong` | current navigation and contents markers, collection icons |

Never use the accent for text: themes ship accents (yellow, lime) that fail contrast as text.
Muted text never goes below 72%, because some themes already use a translucent text color.

## Type

At the default 16px article size, use the following scale. Saved text sizes scale the title
and lead. Post Content sets the base for article headings, code, tables, quotes and captions.
A size set on a heading takes precedence. Navigation and contents follow their own blocks.

- Article title: 30 to 36px, weight 600, line height 1.15, letter spacing -0.025em.
- Lead (the written summary): 18px, line height 1.6, muted.
- Article text: 16px, line height 1.75. Paragraph gap 20px.
- H2 1.5em, 40px above; H3 1.25em, 32px above; 12px between a heading and what follows. Headings
  600 with -0.02em letter spacing.
- Navigation, contents, breadcrumbs, buttons and meta: 14px; small meta 13px.
- Inline code 0.875em on `--dp-surface-strong`, radius 6px. Code blocks 14px, line height 1.7,
  no wrapping (they scroll sideways inside their box).

## Layout

- Docs templates default to full width. Columns: navigation `--dp-side` (19rem) on the left edge with a
  line on its right, the text column centered with a maximum of `--dp-text` (44rem) and
  `--dp-gutter` (20 to 64px) on each side, contents on the right edge. Granular article
  templates reserve equal space on both sides of the text, including without a table of contents.
  Removing a column frees its space. Removing the right column leaves the collapsible
  contents block available. The editor and reader use the same flexible columns. Explicit
  column widths, constrained or wide alignment, gaps and block margins take precedence.
  In the bundled article and documentation templates the main Column sets both widths.
  Post Content spans the column and inherits its normal (44rem) and wide (100%) sizes.
  Saved templates without this layout retain their original content width.
  Templates saved before spacing moved into the blocks keep their previous defaults.
  A line above and below the columns separates them from the theme's header and footer.
- Both side columns are sticky, start at the top of the screen (below the admin bar) and scroll
  on their own.
- A scrollbar never changes the width of the content. The navigation, the search results and the
  Markdown text use `docspress-quiet-scrollbar`: the place of the bar is always reserved and taken
  from the padding, and the thumb is `--dp-line-strong` without a track. In the navigation it shows on
  hover and keyboard focus, in a window always. The Docs admin has the same bar in `quiet-scrollbar`.
  Touch screens keep their own.
- Breakpoints follow the Columns block. Below 1201px or 62rem the collapsible "On this page" box above the
  text replaces the right-hand contents when both exist. Below 1024px or 62rem, navigation becomes a row with Menu, the documentation title and
  search, and opens as a menu from the left. Escape closes it and returns focus to Menu.
  This row always takes the full width. Other columns follow Stack on mobile.
- The docs home is a full-width band (`--dp-surface`, lines above and below) with the centered
  title and a large search, then the cards at the theme's wide width.
- In classic themes the same block templates render between the theme's header and footer. The
  theme's rules on `.entry-content`, inner containers and column children are overridden where
  they would cap the width or add spacing; check every change on Twenty Twenty-One.
- Themes that override the 2.x PHP templates keep the 2.x look; the 2.x Help center block keeps
  its narrower grid (`--dp-side` 15rem, `--dp-toc` 13rem).

## Components

- Navigation: collection heading 14px/600 strong; articles 14px muted in a list with a one-pixel
  rail on the left, 16px indent, 32px rows; the current article strong, 500, with the rail
  segment in the accent.
- Contents: "On this page" with a lines icon; the same rail; H3 entries indented 28px; the
  section in view is marked like the current article.
- Cards: 1px `--dp-line` border, radius 14px (`--dp-radius-l`), padding 20 by 22px, no fill.
  Index blocks use a 16px gap and a minimum width of 17rem for collections or 20rem for
  documentation sets. The block settings override both values. A card fits its column even
  when the available space is narrower than its minimum.
  Linked cards gain `--dp-line-strong` and `--dp-shadow`, two light layers, on hover. Documentation cards show the
  title, the summary and the article count. Their arrow moves 2px on hover. Collection cards use a 16px radius.
  Their title link covers the card, and the article links below the divider remain separate.
  An optional 24px collection icon uses the accent on a 48px tile with a 12px radius and a 12%
  accent tint above the title. On phones, the icon is 22px and its 44px tile sits beside the title.
- Floating surfaces: the search, Markdown and DocSearch windows, the Copy page and documentation
  menus and the phone menu share one rule. An outline first, light shadows second (`--dp-float`):
  a 1px outline from the text color, then 4px at 4% and 16px at 7% black. The outline is a part of the
  shadow, never a border: a translucent border mixes with the surface and looks dirty. On dark
  surfaces the outline gets stronger, because the shadow disappears there. Never use one wide dark
  shadow. The help widget of DocsPress Pro has the same look, so change both together.
- Windows have a 20px radius (`--dp-radius-xl`), a 56px header and 18px from the edge to the text.
  Menus have a 14px radius, 6px padding and rows with an 8px radius. Windows and the phone menu dim the
  page with `--dp-scrim`. They appear in 200ms from 4px above, menus from the corner of their button,
  and disappear at once. With reduced motion nothing moves.
- Escape and the backdrop dismiss a window and return focus. The actions of a window are 36px icon
  buttons with accessible names, Close last. Markdown has Copy and Close, its title is 14px/600, and it
  shows a skeleton while it loads. Search starts with the input and shows keyboard hints with results.
- Copying: the copy icon becomes a check, or a warning sign when the copy failed, in the same place
  for 1.6 seconds, with a 200ms fade and scale. The label and the size of the button stay. A status for
  screen readers says Copied or Copy failed, and the Markdown window shows it beside the icon. When
  the browser refuses to copy, Copy page opens the Markdown window with the text.
- Controls: radius 10px (`--dp-radius`), 1px `--dp-line-strong` border, no fill; 32px tall, 36px
  for the feedback votes, 38px for the sidebar search, 52px for the home search.
- A search block outside the help center, such as in a theme header, has no fill and no margin of
  its own, so it reads on the header's colors and stays centered in its row.
- Callouts: a quote block in an article reads as a callout: `--dp-surface` fill, 1px line,
  radius 14px, 16 by 20px padding. A details block is a bordered box with the same radius.
- Tables: 14px, no outer border, a line under the header row and under every row.
- Previous and next: a `--dp-surface` tray, radius 18px, with two halves; the next half is a
  `--dp-base` card. Both show the label with a chevron and the article title. They stack on
  phones.
- Feedback: "Was this page helpful?" in muted 14px beside Yes and No buttons with thumb icons.
- Focus: a 2px solid outline in `--dp-strong`, 2px offset.

## Avoid

- Theme preset sizes or spacing inside the help center: they change the rhythm per theme.
- Fills on list items in the navigation or contents; the rail and the text weight mark state.
- A second accent color, gradients, or shadows on anything that does not float or respond to
  hover.
