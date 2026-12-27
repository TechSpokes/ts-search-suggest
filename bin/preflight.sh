#!/usr/bin/env bash
# Run before asking for a tag. Read-only for GitHub: it creates no tag and no release.
# Usage: bin/preflight.sh vX.Y.Z [commit]
# Before the first release tag, set FROM_REF to the commit that sites run now.
set -euo pipefail
cd "$(dirname "$0")/.."
tag=${1:?Usage: bin/preflight.sh vX.Y.Z [commit]}
commit=$(git rev-parse --verify "${2:-HEAD}^{commit}")
die() { echo "PREFLIGHT FAILED: $*" >&2; exit 1; }
step() { echo; echo "== $*"; }

step "Commit and branch"
[[ $(git rev-parse HEAD) == "$commit" ]] || die "check out $commit first"
[[ -z $(git status --porcelain) ]] || die "the working tree is not clean"
branch=$(git ls-remote --symref origin HEAD | sed -n 's|^ref: refs/heads/\(.*\)\tHEAD$|\1|p')
[[ -n $branch ]] || die "cannot read the default branch"
git fetch --quiet origin "$branch"
git merge-base --is-ancestor "$commit" "origin/$branch" || die "$commit is not on origin/$branch"

step "Version is unused"
! git rev-parse --verify --quiet "refs/tags/$tag" >/dev/null || die "$tag exists locally"
remote=$(git ls-remote --tags origin "refs/tags/$tag") || die "cannot read remote tags"
[[ -z $remote ]] || die "$tag exists on origin"
releases=$(gh api 'repos/{owner}/{repo}/releases?per_page=100' --paginate --jq '.[].tag_name') || die "cannot read releases"
! grep -qxF "$tag" <<<"$releases" || die "a release already uses $tag"

step "Metadata"
php bin/check-metadata.php --tag="$tag"

step "Assets match the sources"
npm ci --no-audit --no-fund --silent
npm run -s build
git diff --exit-code --stat || die "committed .min files are stale"
git ls-files '*.php' | xargs -n1 php -l >/dev/null

step "Release script tests"
for t in tests/release/*.test.sh; do bash "$t"; done

step "Integration tests, both asset modes"
for mode in "" 1; do
  (cd tests/env && docker compose down -v >/dev/null 2>&1)
  TS_SCRIPT_DEBUG=$mode npm run -s test:up >/dev/null
  TS_SCRIPT_DEBUG=$mode npm test -s
done
(cd tests/env && docker compose down -v >/dev/null 2>&1)

step "Package"
zip=$(php bin/build-zip.php)
first=$(sha256sum "$zip")
php bin/build-zip.php >/dev/null
[[ $(sha256sum "$zip") == "$first" ]] || die "two builds differ"
php bin/verify-zip.php "$zip"

step "Install and upgrade rehearsal"
export REQUIRE_PREVIOUS=1
bin/rehearse-upgrade.sh "$zip"
MULTISITE=1 bin/rehearse-upgrade.sh "$zip"

step "Unsupported sites refuse the package"
bin/rehearse-unsupported.sh "$zip"

echo
echo "PREFLIGHT PASSED for $tag at $commit"
cat "$zip.sha256"
