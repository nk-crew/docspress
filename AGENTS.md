# AGENTS

Minimal context for coding agents working on DocsPress.

## Product

WordPress plugin for documentation sites (GPL-2.0). The repository root is the plugin: PHP in `includes/`,
`gutenberg/` and `templates/`, JavaScript and SCSS next to it.

## Stack

- PHP (Composer), linted with the full `WordPress` phpcs ruleset and PHPStan level 5
- JavaScript and JSON linted and formatted with Biome, SCSS with stylelint, both configured by `@nk-crew/plugin-toolkit`
- JavaScript and SCSS in `assets/`, `feedback/`, `gutenberg/` and `manager/`, compiled into `build/` by `@wordpress/scripts` with `webpack.config.js`

## Build

`pnpm run build` compiles the scripts and styles into `build/` and copies a few npm packages into `assets/vendor/`. After
it the checkout runs as a plugin. `pnpm install` writes the Markdown library into `includes/ai/vendor/`. Git ignores all three.

`pnpm run build:prod` also copies the plugin into `dist-zip/docspress`, adds the translation template and packs
`dist-zip/docspress.zip`. The directory is what ships. `pnpm run build:zip` makes the same package with webpack's filesystem cache, which
`build:prod` leaves out. A new file that changes what a loader writes, as `.browserslistrc` does, goes into
`cache.version` in `webpack.config.js` and into the cache key in `.github/setup/action.yml` and `cache.yml`.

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

Use **`package.json`** as the source of truth: `pnpm run build`, `pnpm run dev`, `pnpm run lint`, `pnpm run format:js`, `pnpm run format:css`, `pnpm run format:php`. Do not assume script names without checking the file.

`pnpm run ci:local` is the gate before a pull request. It runs the linters, JavaScript and release ZIP checks, then every PHPUnit suite and Playwright on the packaged plugin.

Pass arguments right after the script name, as in `pnpm run check:phpunit --filter SearchTest`: pnpm hands a `--` on to the command, so PHPUnit looks for a file named `--filter` and Playwright runs every spec.

How long each command takes in a prepared orb, so a quiet one is not taken for a hung one. PHPUnit prints nothing until
a suite is done.

| Command | Takes |
| --- | --- |
| `pnpm install` | 5 s, or a few minutes with an empty pnpm store |
| `pnpm run build` | 2 s, or 4–8 s without webpack's cache |
| `pnpm run lint` | 1 s, or 6 s without the caches of phpcs and PHPStan |
| `pnpm test` | 8–20 s, with the release ZIP it builds first |
| `pnpm run check:phpcs` | 1 s |
| `pnpm run check:phpunit` | 15–25 s |
| `pnpm run check:phpunit --filter SearchTest` | 10 s |
| `pnpm run check:playwright` | 30–60 s |
| `pnpm run check:playwright editor.spec.js` | 15–20 s |
| `pnpm run ci:local` | 1–2 min |

The first WordPress check in a new orb also downloads 400 MB of Docker images and WordPress, which can take minutes on a slow network.

## Git blame

`.git-blame-ignore-revs` lists commits that only change formatting. Run
`git config blame.ignoreRevsFile .git-blame-ignore-revs` once to skip them. GitHub reads the file by itself.

## Tests and local WordPress

Use Node 26. In a prepared Amp orb, go straight to the focused check. Run `pnpm install` on a fresh checkout or after a change to `package.json`, and `composer install` after a change to `composer.lock`: pnpm skips the `postinstall` script, which runs Composer, when its own packages are up to date. The checks and `play` build the plugin first, with webpack's filesystem cache.

The orb installs Chromium Headless Shell for both plugins. For headed Playwright runs, install the full browser with `pnpm exec playwright install chromium` in the plugin checkout.

Never delete DocsPress in the admin of a local test site. WordPress would
delete the files of the checkout.

- `tests/wordpress/run.mjs` runs PHPUnit and Playwright in the official WordPress and MariaDB images, with the database in
  memory. Every run gets new sites and removes them at the end. It does not use wp-env: building the wp-env images takes longer than the tests.
- `pnpm run check:phpunit` runs three suites at the same time: `roles`, `docspress` and, on multisite, `docspress-multisite`.
  `--filter` applies to all three, and a suite without a match says "No tests executed!".
- `pnpm run check:playwright editor.spec.js` runs browser tests. Each worker has its own site, so tests of one file run
  at the same time. A test must not need another one to run first. The global setup seeds docs from `tests/e2e/utils/docs.js`.
- A test that holds a lock itself calls `self::skip_lock_waits()`. Otherwise it waits the whole timeout for nothing.
- `pnpm run lint:phpstan` finds calls and types that do not match. `phpstan-baseline.neon` holds the errors that were there
  when it was introduced: fix a new one instead of adding it, and delete an entry with the code it was about.
- `ProApiTest` lists what DocsPress Pro calls here. When it fails, change Pro first.
- `pnpm run check:phpcs` uses compatible host PHP and the locked Composer dependencies when available, with Docker
  as a fallback.
- On a shared Mac, these checks wait for one of two machine-wide slots and the Oner memory gate.
- GitHub runs the same script with `DOCSPRESS_ZIP=dist-zip/docspress.zip`, so every WordPress test there runs the packaged
  plugin. A pull request restores webpack's cache, which `cache.yml` fills after a merge. A release builds without it.
- A test must pass alone and in any order. `DocsPress_TestCase` gives each one a clean database, pretty permalinks
  and the fixtures (`doc()`, `item()`, `user()`, `rest()`). Give sibling docs a `menu_order` when the test reads their
  order, because the fallback is the creation time.
- `WP_VERSION=6.9 pnpm run check:phpunit` picks the WordPress version. The plugin supports 6.9, so a change
  that uses a newer WordPress function has to pass there too. GitHub runs 6.9, 7.1 and the latest release.
- In a fresh worktree, `pnpm install` is all the checks need. `pnpm --package=@nk-crew/plugin-toolkit dlx nk-worktree-setup`
  also starts a wp-env site to work on, on the worktree's own ports.
  Read the ports with `pnpm run env:ports` and stop WordPress with `pnpm run env:stop` when you are done.

For visual checks without Docker, `pnpm run play` builds and activates DocsPress in WordPress Playground, logged
in as an administrator. `pnpm run play --port 9500 -- --wp 6.9` picks the port and WordPress version. Press Ctrl-C
to stop the server. Playground uses SQLite. Run the Docker checks for MariaDB behavior.

## WordPress.org changelog

Keep full release notes in `CHANGELOG.md`, and add the same entry to the Changelog section of
`readme.txt`. Then run `pnpm run changelog:trim`. It keeps whole recent releases under the
4,950-word target and preserves the archive link. The newest release can use the full 5,000-word
WordPress.org limit, including the link. `pnpm run lint:readme` checks the section.

Each entry also holds the DocsPress Pro changes of that version, after a `* **Pro:**` line. The
update details of DocsPress Pro in WordPress show this changelog from WordPress.org, so a Pro
change missing here stays hidden from buyers. DocsPress Pro's own `CHANGELOG.md` repeats the
Pro lines for its GitHub release.

To change only `readme.txt` or the pictures in `.wordpress-org/` between releases, merge them to
`master` and run `gh workflow run wporg-readme.yml`. It refuses a readme whose stable tag differs
from WordPress.org.

## Release

`pnpm run bump:patch`, `bump:minor` or `bump:major` writes the new version into every file that names it.

A pushed `v*` tag runs the tests and the changelog check, then publishes to WordPress.org. The tag has to match the
version in `package.json`, and a prerelease version is refused. Starting `deploy.yml` by hand runs the same steps on any
branch and stops before the SVN commit, so use it to rehearse a release.
