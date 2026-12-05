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
