# DocsPress - online documentation engine

- WordPress Plugin https://wordpress.org/plugins/docspress/

## Development

### Requirements

| Prerequisite              | How to check  | How to install                                  |
| ------------------------- | ------------- | ----------------------------------------------- |
| PHP >= 8.3                | `php -v`      | [php.net](https://php.net/manual/en/install.php) |
| Node.js 26                | `node -v`     | [nodejs.org](https://nodejs.org/)                |
| pnpm 12                   | `pnpm -v`     | [pnpm.io](https://pnpm.io/installation)          |
| Composer 2                | `composer -V` | [getcomposer.org](https://getcomposer.org)       |
| Docker, for the tests     | `docker -v`   | [docker.com](https://www.docker.com/)            |

### Installation

- Run `pnpm install` in the command line. It also installs the Composer packages. `pnpm run update:packages` raises every dependency to its latest version

### Building

The repository root is the plugin. It works in WordPress once the scripts and styles are built.

- `pnpm run dev` to build the scripts and styles and rebuild them on every change
- `pnpm run build` to compile the scripts and styles into `build/`
- `pnpm run build:prod` to run build, then write the plugin with its translation template to `dist-zip/docspress` and `dist-zip/docspress.zip`
- `pnpm run bump:patch`, `pnpm run bump:minor` or `pnpm run bump:major` to raise the version in every file that names it
- `pnpm run play` to open the plugin in [WordPress Playground](https://wordpress.github.io/wordpress-playground/), without Docker

To regenerate the bundled collection icons, install the pinned asset tools into an ignored directory and run the converter.

```sh
npm install --prefix .oner/icon-tools --save-exact @hugeicons/core-free-icons@4.4.0 @napi-rs/canvas@1.2.1
node scripts/build-collection-icons.cjs .oner/icon-tools
```

### Testing

- `pnpm test` to run the JavaScript tests and check the package, its strings and its versions
- `pnpm run check:phpunit` to run PHPUnit
- `pnpm run check:playwright` to run the Playwright tests. Run `pnpm exec playwright install --only-shell chromium` once before the first run
- `pnpm run ci:local` to run the linters and all tests

These commands build the plugin first. PHPUnit and Playwright start their own WordPress in Docker and remove it at the end. `WP_VERSION=6.9` in front of a command picks the WordPress version.

`pnpm run env:start` and `pnpm run env:stop` control a site to work on, in [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/), and `pnpm run env:ports` prints its addresses.

### Linting

A `pre-commit` hook for Git lints the staged files with `phpcs`, [Biome](https://biomejs.dev/) and `stylelint`. Biome also formats the staged files and sorts their imports.

Commands to work with linting:

- `pnpm run lint` to show `all` lint errors (described below)
- `pnpm run lint:php` to show `phpcs` errors
- `pnpm run lint:js` to show Biome errors in JavaScript and JSON
- `pnpm run lint:css` to show `stylelint` errors
- `pnpm run lint:readme` to check the length of the WordPress.org changelog
- `pnpm run format:php`, `pnpm run format:js` and `pnpm run format:css` to format the files and fix what the linter can fix

All linters compatible with the modern IDE and code editors.

### Extending the Docs admin

Use the `docspress_manager_screens` filter to add a screen to both the Docs sidebar and
the WordPress Docs submenu. Key each entry by a unique slug starting with a lowercase
letter. Use lowercase letters, digits, hyphens, and underscores. Set `group` to `content`,
`inbox`, or `configuration` (the default). Both menus list extensions after the built-in
entries of their group, ordered by their numeric `position`.

```php
add_action( 'init', static function () {
    wp_register_script(
        'example-docs-requests',
        plugins_url( 'requests.js', __FILE__ ),
        array( 'docspress-manager', 'wp-element', 'wp-components' ),
        '1.0.0',
        true
    );
} );

add_filter( 'docspress_manager_screens', static function ( $screens ) {
    $screens['example-requests'] = array(
        'title'      => __( 'Requests', 'example' ),
        'capability' => 'edit_others_docs',
        'group'      => 'inbox',
        'position'   => 10,
        'script'     => 'example-docs-requests',
    );
    return $screens;
} );
```

Register the script as a footer script with `docspress-manager` as a dependency.
DocsPress enqueues it only on the Docs app page and only for users who can open the
screen. Register the component when the script runs.

```js
function Requests({ title }) {
  return wp.element.createElement(wp.components.PanelBody, { title, initialOpen: true });
}

window.docspress.manager.registerScreen('example-requests', { component: Requests });
```

The optional `icon` is a WordPress icon element. The component receives the localized
`title` and the current `view` slug. In this example the direct link is
`wp-admin/admin.php?page=docspress&view=example-requests`. Apply equivalent permission
checks to any REST routes or actions the screen uses.

For a table, use `window.docspress.manager.DataViews`. It is the
[DataViews](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-dataviews/)
component of the Docs app, so your screen always matches the stylesheet DocsPress loads.

Use `docspress_manager_settings_sections` to add sections to Settings. The filter
receives an array keyed by section slug, using the same slug format as screens.
The slugs `documentation`, `articles`, and `export` are reserved.
Register the filter when your plugin loads or on `init` so DocsPress has the
sections when WordPress builds its REST routes.

| Key | Contract |
| --- | --- |
| `permission_callback` | Receives a `WP_REST_Request`. Return `true` to grant access, `false` to deny it, or a `WP_Error`. Settings also requires `manage_options`. The callback is used to list, load, and save the section. |
| `read_callback` | Receives the request and returns `array( 'label' => $label, 'fields' => $fields )`. Each field includes `name`, `label`, `type`, and the saved `value`. Built-in controls support `toggle`, `select` with `options`, `textarea`, and text input types such as `text` and `email`. |
| `sanitize_callback` | Receives the submitted partial `$values` array and the request. Validate field names and values. Return the sanitized array or a `WP_Error` with a REST status. |
| `save_callback` | Receives the sanitized partial `$values` and the request. Store the submitted keys and preserve other values. Return a `WP_Error` on failure. DocsPress calls `read_callback` again after a successful save. |
| `script` | Optional registered footer script handle for a custom section. Use `docspress-manager` as a dependency. DocsPress checks the section permission with a Settings list request before enqueuing it on the app page. |

The default form uses `GET /docspress/v1/manager/settings` and
`PATCH /docspress/v1/manager/settings/<slug>` with a `values` object containing changed
fields. A script can call
`window.docspress.manager.registerSettingsSection(slug, Component)` to replace the
default form for its section. The custom component receives `{ name, section }` and can
use `wp.apiFetch` with the same PATCH contract.

Use `wp-admin/admin.php?page=docspress&view=settings&setting=<slug>` to open a
registered section directly, for example when redirecting from an older admin page.
