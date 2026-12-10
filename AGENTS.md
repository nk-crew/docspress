# AGENTS

Minimal context for coding agents working on DocsPress.

## Product

WordPress plugin for documentation sites (GPL-2.0). PHP + bundled JS/CSS in `src/`.

## Stack

- PHP (Composer), linted with the full `WordPress` phpcs ruleset
- JavaScript and JSON linted and formatted with Biome, SCSS with stylelint, both configured by `@nk-crew/plugin-toolkit`
- JavaScript and SCSS under `src/`, compiled into `build/` by `@wordpress/scripts` with `webpack.config.js`

## Build

`npm run build` compiles `src/` into `build/`, then `wpeg` copies `src/`, `build/` and a few npm packages into
`dist/docspress` and replaces the `@@` placeholders. `dist/docspress` is the plugin that ships.

- A new script, style or script module needs an entry in `webpack.config.js`. PHP takes its dependencies and version from
  `docspress()->build_asset()`. Import WordPress packages (`@wordpress/i18n`) instead of reading `wp.i18n`.
- WordPress.org collects the translatable strings from the built plugin. It skips `*.min.js` and needs the names `__`,
  `_x`, `_n` and `_nx` in the code. `tests/js/build.cjs` fails when a string from `src/` is missing in the build, or when a
  line is longer than 500,000 characters.

## Rules

- Keep changes scoped; follow existing structure under `src/`.
- WordPress: sanitize/escape and appropriate capability checks for admin flows.
- Do not embed secrets or perform destructive operations unless explicitly requested.

## Commands

Use **`package.json`** as the source of truth: `npm run build`, `npm run dev`, `npm run lint`, `npm run format:js`, `npm run format:css`, `npm run format:php`. Do not assume script names without checking the file.

`npm run ci:local` is the gate before a pull request: linters, JavaScript tests, PHPUnit, Playwright.

## Git blame

`.git-blame-ignore-revs` lists commits that only change formatting. Run
`git config blame.ignoreRevsFile .git-blame-ignore-revs` once to skip them. GitHub reads the file by itself.

## Tests and local WordPress

`src/` is not a working plugin until it is built, so wp-env and Playground both load `dist/docspress`.
`npm test`, `npm run test:unit:php` and `npm run test:e2e` build it first.

- `npm run test:unit:php` runs `tests/phpunit` in wp-env (Docker): once on a single site, then
  `tests/phpunit/multisite` on a network with permanent trash. `npm run test:unit:php -- --filter SearchTest` runs one
  class. It stops WordPress again unless `npm run env:start` started it before.
- `npm run test:e2e` runs `tests/e2e` in Playwright against the wp-env tests site. Its global setup deletes every doc
  on that site and creates the fixtures from `tests/e2e/utils/docs.js`.
- Run the two in sequence. PHPUnit reinstalls the database that Playwright uses.
- A test must pass alone and in any order. `DocsPress_TestCase` gives each one a clean database, pretty permalinks
  and the fixtures (`doc()`, `item()`, `user()`, `rest()`). Give sibling docs a `menu_order` when the test reads their
  order, because the fallback is the creation time.
- For another WordPress version, stop the environment and set the core for every command after that:
  `WP_ENV_CORE=https://wordpress.org/wordpress-6.9.zip npm run test:unit:php`. The plugin supports 6.9, so a change
  that uses a newer WordPress function has to pass there too. GitHub runs 6.9, 7.1 and the latest release.
- Linked worktrees get their own ports. Read them from `npm run env:ports`, and stop the environment with
  `npm run env:stop` when you are done.

For a quick look without Docker, `npm run build && npm run play` opens the built plugin in WordPress Playground, logged
in as an administrator. `npm run play -- --wp=6.9 --port=9500` picks the WordPress version and the port.

## WordPress.org changelog

Keep full release notes in `CHANGELOG.md`, and add the same entry to the Changelog section of
`src/readme.md`. Then run `npm run changelog:trim`. It keeps whole recent releases under the
4,950-word target and preserves the archive link. The newest release can use the full 5,000-word
WordPress.org limit, including the link. `npm run lint:readme` checks the section.

## Release

A pushed `v*` tag runs the tests and the changelog check, then publishes to WordPress.org. The tag has to match the
version in `package.json`. Starting `deploy.yml` by hand runs the same steps on any branch and stops before the SVN
commit, so use it to rehearse a release.
