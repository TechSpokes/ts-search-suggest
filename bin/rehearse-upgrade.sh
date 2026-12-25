#!/usr/bin/env bash
# Installs the previous release, upgrades to the candidate, rolls back and upgrades again.
# Usage: bin/rehearse-upgrade.sh <candidate.zip>
# Env: FROM_REF (default 1.0.3 commit), WP_IMAGE, CLI_IMAGE, TS_PORT, MULTISITE=1, EXPECT=refused
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
candidate=$(realpath "$1")
export TS_PORT=${TS_PORT:-8081}
export ZIP_DIR=$(mktemp -d)
chmod 755 "$ZIP_DIR"
version_of() { unzip -p "$1" ts-search-suggest/ts-search-suggest.php | sed -n 's/^ \* Version: *//p'; }
new=$(version_of "$candidate")
# Previous release: the newest release tag below the candidate, else the never-tagged 1.0.3.
from=${FROM_REF:-}
if [[ -z $from ]]; then
  for t in $(git -C "$root" tag -l 'v*' --sort=-v:refname); do
    [[ $t =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ && ${t#v} != "$new" ]] || continue
    if [[ $(printf '%s\n%s\n' "${t#v}" "$new" | sort -V | head -1) == "${t#v}" ]]; then from=$t; break; fi
  done
fi
from=${from:-350ebe2e87653bdb585e8e072aaf6c3bee659c45}
git -C "$root" archive --format=zip --prefix=ts-search-suggest/ -o "$ZIP_DIR/previous.zip" "$from"
cp "$candidate" "$ZIP_DIR/candidate.zip"
chmod 644 "$ZIP_DIR"/*.zip
old=$(version_of "$ZIP_DIR/previous.zip")

dc() { docker compose -f "$root/tests/env/compose.rehearse.yaml" "$@"; }
wp() { dc run --rm -T cli wp "$@"; }
cleanup() { dc down -v >/dev/null 2>&1 || true; rm -rf "$ZIP_DIR"; }
trap cleanup EXIT
die() { echo "REHEARSAL FAILED: $*" >&2; exit 1; }
[[ $old != "$new" ]] || die "previous and candidate are both $new"
installed() { wp plugin get ts-search-suggest --field=version 2>/dev/null; }
home() { curl -fsS "http://localhost:$TS_PORT/"; }
settings() { wp option get ts_search_suggest_excluded_post_types --format=json; wp option get ts_search_suggest_suggest_delay; }

dc down -v >/dev/null 2>&1 || true
dc up -d --wait db web >/dev/null 2>&1
for _ in $(seq 60); do wp config path >/dev/null 2>&1 && break; sleep 2; done
network=()
if [[ ${MULTISITE:-} == 1 ]]; then
  wp core multisite-install --url="http://localhost:$TS_PORT" --title=Rehearsal --admin_user=admin \
    --admin_password=admin --admin_email=admin@example.com --skip-email >/dev/null
  wp theme enable classic-test --network >/dev/null
  network=(--network)
else
  wp core install --url="http://localhost:$TS_PORT" --title=Rehearsal --admin_user=admin \
    --admin_password=admin --admin_email=admin@example.com --skip-email >/dev/null
fi
wp theme activate classic-test >/dev/null
wp rewrite structure "/%postname%/" >/dev/null 2>&1
echo "Environment: WordPress $(wp core version), web PHP $(dc exec -T web php -r 'echo PHP_VERSION;'), multisite=${MULTISITE:-0}"

wp plugin install /opt/zips/previous.zip >/dev/null
wp plugin activate ts-search-suggest "${network[@]}" >/dev/null

if [[ ${EXPECT:-} == refused ]]; then
  # The upload path must refuse the package and leave the old version working.
  if wp plugin install /opt/zips/candidate.zip --force >/dev/null 2>&1; then
    die "an unsupported site accepted $new"
  fi
  [[ $(installed) == "$old" ]] || die "expected $old to remain, found $(installed)"
  home >/dev/null || die "site broke"
  # File replacement bypasses WordPress checks. The guard must keep the site up.
  dc exec -T web sh -c 'cd /var/www/html/wp-content/plugins && rm -rf ts-search-suggest && php -r '"'"'$z=new ZipArchive;$z->open("/opt/zips/candidate.zip");$z->extractTo(".");'"'"'' \
    || die "could not replace files"
  dc restart web >/dev/null 2>&1 # drop opcache, which would still serve the old files
  for _ in $(seq 30); do home >/dev/null 2>&1 && break; sleep 1; done
  page=$(home) || die "site broke after file replacement"
  grep -q 'name="s"' <<<"$page" || die "search form missing"
  ! grep -q searchSuggest <<<"$page" || die "plugin loaded on an unsupported site"
  curl -fsS "http://localhost:$TS_PORT/?s=hello" >/dev/null || die "ordinary search broke"
  echo "PASS: $new refused, $old kept; after file replacement the site and search still work"
  exit 0
fi

wp eval-file /opt/seed.php >/dev/null
wp option update ts_search_suggest_excluded_post_types '{"page":"page"}' --format=json >/dev/null
wp option update ts_search_suggest_suggest_delay 123 >/dev/null
before=$(settings)
home > "$ZIP_DIR/cached.html" # markup printed by the previous version

check() {
  [[ $(installed) == "$1" ]] || die "expected $1, found $(installed)"
  wp plugin is-active ts-search-suggest "${network[@]}" || die "not active after $2"
  [[ $(settings) == "$before" ]] || die "settings changed after $2"
  home >/dev/null || die "site broke after $2"
}
wp plugin install /opt/zips/candidate.zip --force >/dev/null
check "$new" upgrade
wp plugin install /opt/zips/previous.zip --force >/dev/null
check "$old" rollback
wp plugin install /opt/zips/candidate.zip --force >/dev/null
check "$new" re-upgrade

# The old cached page, with expired nonces, must work with the new files.
wp option update ts_test_nonce_life 43200 >/dev/null
CACHED_HTML="$ZIP_DIR/cached.html" "$root/node_modules/.bin/playwright" test --config "$root/tests/playwright.config.ts" upgrade --trace off
echo "PASS: $old -> $new, rollback, re-upgrade; settings kept; old cached page works"
