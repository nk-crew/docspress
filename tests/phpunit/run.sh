#!/usr/bin/env bash
# Runs PHPUnit in wp-env. An environment this script starts, it also stops.
set -euo pipefail
cd "$(dirname "$0")/../.."

phpunit() {
  nk-wp-env run --env-cwd=wp-content/docspress-repository tests-wordpress -- vendor/bin/phpunit "$@"
}

if [[ -z "${NK_CHECK_WP_CONFIG:-}" && "$(wp-env status --json)" != *'"status":"running"'* ]]; then
  trap 'pnpm run env:stop' EXIT
  pnpm run env:start
fi

phpunit -c phpunit.xml.dist "$@"
phpunit -c phpunit-multisite.xml.dist "$@"
