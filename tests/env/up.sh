#!/usr/bin/env bash
# Starts and seeds the test site. Honors WP_IMAGE, CLI_IMAGE, PLUGIN_DIR, TS_PORT, TS_SCRIPT_DEBUG.
set -euo pipefail
cd "$(dirname "$0")"
docker compose up -d --wait db web >/dev/null
wp() { docker compose run --rm -T cli wp "$@"; }
for _ in $(seq 60); do wp config path >/dev/null 2>&1 && break; sleep 2; done
wp core is-installed 2>/dev/null || wp core install --url="http://localhost:${TS_PORT:-8080}" \
  --title="Suggest Test" --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
wp rewrite structure '/%postname%/'
wp plugin activate ts-search-suggest
wp theme activate classic-test
wp eval-file /opt/seed.php
