#!/usr/bin/env bash
# Installs the previous release, upgrades to the candidate, rolls back and upgrades again.
# Usage: bin/rehearse-upgrade.sh <candidate.zip>
# The previous release is the newest release tag below the candidate. Without one the run is
# skipped, or fails when REQUIRE_PREVIOUS=1. FROM_REF names another tag or commit.
# Env: FROM_REF, REQUIRE_PREVIOUS=1, EXPECT=refused, WP_IMAGE, CLI_IMAGE, TS_PORT, MULTISITE=1
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
candidate=$(realpath "$1")
export TS_PORT=${TS_PORT:-8081}
export ZIP_DIR=$(mktemp -d)
chmod 755 "$ZIP_DIR"
version_of() { unzip -p "$1" ts-search-suggest/ts-search-suggest.php | sed -n 's/^ \* Version: *//p'; }
new=$(version_of "$candidate")
cp "$candidate" "$ZIP_DIR/candidate.zip"
if [[ ${EXPECT:-} != refused ]]; then
  from=${FROM_REF:-}
  if [[ -z $from ]]; then
    for t in $(git -C "$root" tag -l 'v*' --sort=-v:refname); do
      [[ $t =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ && ${t#v} != "$new" ]] || continue
      if [[ $(printf '%s\n%s\n' "${t#v}" "$new" | sort -V | head -1) == "${t#v}" ]]; then from=$t; break; fi
    done
  fi
  if [[ -z $from ]]; then
    rm -rf "$ZIP_DIR"
    [[ ${REQUIRE_PREVIOUS:-} != 1 ]] || { echo "REHEARSAL FAILED: no release tag below $new; set FROM_REF" >&2; exit 1; }
    echo "SKIPPED: no release tag below $new, so there is nothing to upgrade from"
    exit 0
  fi
  git -C "$root" archive --format=zip --prefix=ts-search-suggest/ -o "$ZIP_DIR/previous.zip" "$from"
  old=$(version_of "$ZIP_DIR/previous.zip")
fi
chmod 644 "$ZIP_DIR"/*.zip

dc() { docker compose -f "$root/tests/env/compose.rehearse.yaml" "$@"; }
wp() { dc run --rm -T cli wp "$@"; }
cleanup() { dc down -v >/dev/null 2>&1 || true; rm -rf "$ZIP_DIR"; }
trap cleanup EXIT
die() { echo "REHEARSAL FAILED: $*" >&2; exit 1; }
[[ ${old:-} != "$new" ]] || die "previous and candidate are both $new"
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

if [[ ${EXPECT:-} == refused ]]; then
  # The upload path must refuse the package.
  if wp plugin install /opt/zips/candidate.zip >/dev/null 2>&1; then
    die "an unsupported site accepted $new"
  fi
  [[ -z $(installed) ]] || die "the refused package was left behind"
  # Copied files bypass WordPress checks. The guard must keep the site up.
  dc exec -T web php -r '$z=new ZipArchive;exit($z->open("/opt/zips/candidate.zip")===true&&$z->extractTo("/var/www/html/wp-content/plugins")?0:1);' \
    || die "could not copy files"
  wp option update active_plugins '["ts-search-suggest/ts-search-suggest.php"]' --format=json >/dev/null
  page=$(home) || die "site broke after file replacement"
  grep -q 'name="s"' <<<"$page" || die "search form missing"
  ! grep -q searchSuggest <<<"$page" || die "plugin loaded on an unsupported site"
  curl -fsS "http://localhost:$TS_PORT/?s=hello" >/dev/null || die "ordinary search broke"
  echo "PASS: $new refused; with its files copied in anyway, the site and search still work"
  exit 0
fi

wp plugin install /opt/zips/previous.zip >/dev/null
wp plugin activate ts-search-suggest "${network[@]}" >/dev/null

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
