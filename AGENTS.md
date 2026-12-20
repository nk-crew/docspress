# AGENTS

Minimal context for coding agents working on DocsPress.

## Product

WordPress plugin for documentation sites (GPL-2.0). The repository root is the plugin: PHP in `includes/`,
`gutenberg/` and `templates/`, JavaScript and SCSS next to it.

## Stack

- PHP (Composer), linted with the full `WordPress` phpcs ruleset
- JavaScript and JSON linted and formatted with Biome, SCSS with stylelint, both configured by `@nk-crew/plugin-toolkit`
- JavaScript and SCSS in `assets/`, `feedback/`, `gutenberg/` and `manager/`, compiled into `build/` by `@wordpress/scripts` with `webpack.config.js`

## Build

`npm run build` compiles the scripts and styles into `build/` and copies a few npm packages into `assets/vendor/`. After
it the checkout runs as a plugin. `npm ci` writes the Markdown library into `includes/ai/vendor/`. Git ignores all three.

`npm run build:prod` also copies the plugin into `dist-zip/docspress`, adds the translation template and packs
`dist-zip/docspress.zip`. The directory is what ships.

- A new file in the repository root, or a new directory, ships only when `zipFiles` in `gulpfile.js` lists it.
- A new script, style or script module needs an entry in `webpack.config.js`. PHP takes its dependencies and version from
  `docspress()->build_asset()`. Import WordPress packages (`@wordpress/i18n`) instead of reading `wp.i18n`.
- WordPress.org collects the translatable strings from the released plugin. It skips `*.min.js` and needs the names `__`,
  `_x`, `_n` and `_nx` in the code. `tests/js/build.cjs` fails when a string of the sources is missing in the package, or when
  a line is longer than 500,000 characters.

## Rules

- Keep changes scoped; follow the existing structure.
- WordPress: sanitize/escape and appropriate capability checks for admin flows.
- Do not embed secrets or perform destructive operations unless explicitly requested.

## Commands

Use **`package.json`** as the source of truth: `npm run build`, `npm run dev`, `npm run lint`, `npm run format:js`, `npm run format:css`, `npm run format:php`. Do not assume script names without checking the file.

`npm run ci:local` is the gate before a pull request. It runs the linters, JavaScript and release ZIP checks, both PHPUnit suites, and Playwright.

## Git blame

`.git-blame-ignore-revs` lists commits that only change formatting. Run
`git config blame.ignoreRevsFile .git-blame-ignore-revs` once to skip them. GitHub reads the file by itself.

## Tests and local WordPress

Use Node 24. In a prepared Amp orb, go straight to the focused check. Run `npm ci` on a fresh checkout or after dependency changes. The focused checks and `play` run `build:if-needed` with webpack's filesystem cache.

The orb installs Chromium Headless Shell for both plugins. For headed Playwright runs, install the full browser with `npx playwright install chromium` in the plugin checkout.

Never delete DocsPress in the admin of a local test site. WordPress would
delete the files of the checkout.

- Use `npm run check:phpunit -- --filter SearchTest` for single-site tests. In Linux Amp orbs, focused PHPUnit and Playwright checks restore a clean WordPress site between runs. Prefix either command with `NK_CHECK_FRESH=1` to rebuild it once.
- For multisite, network activation or permanent deletion, run `npm run check:phpunit:all` (optionally with `-- --filter SingleDocumentationLifecycleTest`). It runs both configurations, as do `ci:local` and GitHub CI.
- Use `npm run check:playwright -- --project=chromium editor.spec.js` for browser tests. The global setup seeds docs from `tests/e2e/utils/docs.js`.
- `npm run check:phpcs` uses compatible host PHP and the locked Composer dependencies when available, with Docker
  as a fallback.
- The full local check runs PHPUnit and Playwright in sequence on one disposable site. Toolkit cleans up its own
  sites on exit. On a shared Mac, these checks wait for one of two machine-wide slots and the Oner memory gate.
- GitHub uses `npm run test:unit:php` and `npm run test:e2e` for its WordPress version matrix and its ZIP checks.
  These commands use the manual wp-env test site. Run them in sequence because PHPUnit reinstalls the database.
- A test must pass alone and in any order. `DocsPress_TestCase` gives each one a clean database, pretty permalinks
  and the fixtures (`doc()`, `item()`, `user()`, `rest()`). Give sibling docs a `menu_order` when the test reads their
  order, because the fallback is the creation time.
- Use `WP_ENV_CORE=https://wordpress.org/wordpress-6.9.zip npm run check:phpunit` to select the core for that check.
  Stop the manual environment before switching its WordPress version. The plugin supports 6.9, so a change
  that uses a newer WordPress function has to pass there too. GitHub runs 6.9, 7.1 and the latest release.
- Linked worktrees get their own ports. Read them from `npm run env:ports`, and stop the environment with
  `npm run env:stop` when you are done.

For visual checks without Docker, `npm run play` builds and activates DocsPress in WordPress Playground, logged
in as an administrator. `npm run play -- --port 9500 -- --wp 6.9` picks the port and WordPress version. Press Ctrl-C
to stop the server. Playground uses SQLite. Run the Docker checks for MariaDB behavior.

## WordPress.org changelog

Keep full release notes in `CHANGELOG.md`, and add the same entry to the Changelog section of
`readme.txt`. Then run `npm run changelog:trim`. It keeps whole recent releases under the
4,950-word target and preserves the archive link. The newest release can use the full 5,000-word
WordPress.org limit, including the link. `npm run lint:readme` checks the section.

Each entry also holds the DocsPress Pro changes of that version, after a `* **Pro:**` line. The
update details of DocsPress Pro in WordPress show this changelog from WordPress.org, so a Pro
change missing here stays hidden from buyers. DocsPress Pro's own `CHANGELOG.md` repeats the
Pro lines for its GitHub release.

To change only `readme.txt` or the pictures in `.wordpress-org/` between releases, merge them to
`master` and run `gh workflow run wporg-readme.yml`. It refuses a readme whose stable tag differs
from WordPress.org.

## Release

`npm run bump:patch`, `bump:minor` or `bump:major` writes the new version into every file that names it.

A pushed `v*` tag runs the tests and the changelog check, then publishes to WordPress.org. The tag has to match the
version in `package.json`, and a prerelease version is refused. Starting `deploy.yml` by hand runs the same steps on any
branch and stops before the SVN commit, so use it to rehearse a release.
