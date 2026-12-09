# DocsPress - online documentation engine

- WordPress Plugin https://wordpress.org/plugins/docspress/

## Development

### Requirements

| Prerequisite              | How to check  | How to install                                  |
| ------------------------- | ------------- | ----------------------------------------------- |
| PHP >= 8.3                | `php -v`      | [php.net](https://php.net/manual/en/install.php) |
| Node.js >= 20.x           | `node -v`     | [nodejs.org](https://nodejs.org/)                |
| Composer >= 1.0.0	        | `composer -V` | [getcomposer.org](https://getcomposer.org)       |

### Installation

- Run `npm install` in the command line. Or if you need to update some dependencies, run `npm update`

### Building

- `npm run dev` to run build and start files watcher
- `npm run build` to run build
- `npm run build:prod` to run build and prepare zip files for production

To regenerate the bundled collection icons, install the pinned asset tools into an ignored directory and run the converter.

```sh
npm install --prefix .oner/icon-tools --save-exact @hugeicons/core-free-icons@4.4.0 @napi-rs/canvas@1.2.1
node scripts/build-collection-icons.cjs .oner/icon-tools
```

### Linting

We use `pre-commit` and `pre-push` hooks for Git to lint sources with `phpcs`, `eslint` and `stylelint` tasks.

NPM commands to work with linting:

- `npm run lint` to show `all` lint errors (described below)
- `npm run lint-fix` to automatically fix some of `all` linters errors (described below)
- `npm run php-lint` to show `phpcs` errors
- `npm run php-lint-fix` to automatically fix some of the `phpcs` errors
- `npm run js-lint` to show `eslint` errors
- `npm run js-lint-fix` to automatically fix some of the `eslint` errors
- `npm run css-lint` to show `stylelint` errors
- `npm run css-lint-fix` to automatically fix some of the `stylelint` errors

All linters compatible with the modern IDE and code editors.

### Extending the Docs admin

Use the `docspress_manager_screens` filter to add a screen to both the Docs sidebar and
the WordPress Docs submenu. Key each entry by a unique slug starting with a lowercase
letter. Use lowercase letters, digits, hyphens, and underscores. Extensions are ordered
by their numeric `position` after the built-in entries.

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

Use `docspress_manager_settings_sections` to add sections to Settings. The filter
receives an array keyed by section slug, using the same slug format as screens.
The slugs `documentation`, `articles`, and `export` are reserved. Use a slug other than
`feedback` for a shortcut because that address opens the built-in feedback email field.
Register the filter when your plugin loads or on `init` so DocsPress has the
sections when WordPress builds its admin menu and REST routes.

| Key | Contract |
| --- | --- |
| `permission_callback` | Receives a `WP_REST_Request`. Return `true` to grant access, `false` to deny it, or a `WP_Error`. Settings also requires `manage_options`. The callback is used to list, load, and save the section. |
| `read_callback` | Receives the request and returns `array( 'label' => $label, 'fields' => $fields )`. Each field includes `name`, `label`, `type`, and the saved `value`. Built-in controls support `toggle`, `select` with `options`, `textarea`, and text input types such as `text` and `email`. |
| `sanitize_callback` | Receives the submitted partial `$values` array and the request. Validate field names and values. Return the sanitized array or a `WP_Error` with a REST status. |
| `save_callback` | Receives the sanitized partial `$values` and the request. Store the submitted keys and preserve other values. Return a `WP_Error` on failure. DocsPress calls `read_callback` again after a successful save. |
| `script` | Optional registered footer script handle for a custom section. Use `docspress-manager` as a dependency. DocsPress checks the section permission with a Settings list request before enqueuing it on the app page. |
| `menu_title` | Optional localized label for a shortcut to this section in the Docs sidebar and WordPress submenu. A shortcut appears only for users who can access the section. |
| `position` | Optional numeric order for the shortcut among extension items. Defaults to `10`. |

The default form uses `GET /docspress/v1/manager/settings` and
`PATCH /docspress/v1/manager/settings/<slug>` with a `values` object containing changed
fields. A script can call
`window.docspress.manager.registerSettingsSection(slug, Component)` to replace the
default form for its section. The custom component receives `{ name, section }` and can
use `wp.apiFetch` with the same PATCH contract.

Use `wp-admin/admin.php?page=docspress&view=settings&setting=<slug>` to open a
registered section directly, for example when redirecting from an older admin page.
