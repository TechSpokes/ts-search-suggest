#!/usr/bin/env bash
# Creates the annotated release tag at HEAD on GitHub, then fetches it. Never moves a tag.
# A tag already at HEAD is kept, so an interrupted run can be repeated.
# Usage: bin/create-tag.sh <tag>. Env: GH_TOKEN, GH_REPO
set -euo pipefail
tag=$1
: "${GH_REPO:?}"
die() { echo "$*" >&2; exit 1; }
commit=$(git rev-parse HEAD)
# A failed lookup stops the script: it must never read as "no tag yet".
existing=$(gh api "repos/$GH_REPO/git/matching-refs/tags/$tag" --jq ".[] | select(.ref == \"refs/tags/$tag\") | .object.sha")
if [[ -z $existing ]]; then
  object=$(gh api "repos/$GH_REPO/git/tags" -f tag="$tag" -f message="$tag" -f object="$commit" -f type=commit --jq .sha)
  gh api "repos/$GH_REPO/git/refs" -f ref="refs/tags/$tag" -f sha="$object" --silent
fi
git fetch --quiet --force origin "refs/tags/$tag:refs/tags/$tag"
[[ $(git rev-parse "refs/tags/$tag^{commit}") == "$commit" ]] \
  || die "$tag was already released from another commit. Set the next version and date its changelog entry first."
