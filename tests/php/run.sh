#!/usr/bin/env bash
# Runs the PHP tests in disposable WordPress Playground sites with the plugin sources mounted.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
php "$ROOT/tests/php/minimum-wordpress.php"
(
  fixture="$(mktemp -d)"
  trap 'rm -rf "$fixture"' EXIT
  mkdir -p "$fixture/docspress" "$fixture/docspress-pro/core-plugin"
  cp "$ROOT/src/docspress.php" "$ROOT/src/class-docspress.php" "$fixture/docspress/"
  cp "$fixture/docspress/"*.php "$fixture/docspress-pro/core-plugin/"
  cat > "$fixture/docspress-pro/docspress-pro.php" <<'PHP'
<?php
define( 'DOCSPRESS_PRO', true );
require __DIR__ . '/core-plugin/docspress.php';
PHP
  for scenario in inactive-pro free-first pro-first network-pro activate-free activate-pro paused-pro unsupported-pro; do
    php "$ROOT/tests/php/pro-bootstrap.php" "$fixture" "$scenario"
  done
  rm "$fixture/docspress-pro/docspress-pro.php"
  php "$ROOT/tests/php/pro-bootstrap.php" "$fixture" missing-pro
)
npx -y @wp-playground/cli@3.1.65 php --wp=6.9 --php=8.3 --verbosity=quiet \
  --mount="$ROOT/src:/wordpress/wp-content/plugins/docspress" \
  --mount="$ROOT/tests/php:/docspress-tests" \
  --blueprint="$ROOT/tests/php/blueprint.json" \
  -- /docspress-tests/run.php
npx -y @wp-playground/cli@3.1.65 php --wp=6.9 --php=8.3 --verbosity=quiet --site-url=http://example.com \
  --mount="$ROOT/src:/wordpress/wp-content/plugins/docspress" \
  --mount="$ROOT/tests/php:/docspress-tests" \
  --blueprint="$ROOT/tests/php/blueprint-single-docs-lifecycle.json" \
  -- /docspress-tests/run.php single-docs-lifecycle.php
npx -y @wp-playground/cli@3.1.65 php --wp=6.9 --php=8.3 --verbosity=quiet \
  --mount="$ROOT/src:/wordpress/wp-content/plugins/docspress" \
  --mount="$ROOT/tests/php:/docspress-tests" \
  --blueprint="$ROOT/tests/php/blueprint.json" \
  -- /docspress-tests/run.php markdown-alternate.php
npx -y @wp-playground/cli@3.1.65 php --wp=7.1 --php=8.3 --verbosity=quiet \
  --mount="$ROOT/src:/wordpress/wp-content/plugins/docspress" \
  --mount="$ROOT/tests/php:/docspress-tests" \
  --blueprint="$ROOT/tests/php/blueprint.json" \
  -- /docspress-tests/run.php test-collection-icons.php wp-7.1

# Playground 3.1.65 resolves the 7.2 release candidate selector to the latest stable release.
wp72="$(mktemp -d "${TMPDIR:-/tmp}/docspress-collection-icons.XXXXXX")"
trap 'rm -rf "$wp72"' EXIT
curl -fsSL https://wordpress.org/wordpress-7.2-RC5.zip -o "$wp72/wordpress.zip"
unzip -q "$wp72/wordpress.zip" -d "$wp72"
npx -y @wp-playground/cli@3.1.65 php --php=8.3 --verbosity=quiet \
  --wordpress-install-mode=install-from-existing-files \
  --mount-before-install="$wp72/wordpress:/wordpress" \
  --mount="$ROOT/src:/wordpress/wp-content/plugins/docspress" \
  --mount="$ROOT/tests/php:/docspress-tests" \
  --blueprint="$ROOT/tests/php/blueprint.json" \
  -- /docspress-tests/run.php test-collection-icons.php wp-7.2-RC5
