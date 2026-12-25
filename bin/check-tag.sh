#!/usr/bin/env bash
# Validates a release tag in a full checkout. Prints commit= and object= lines.
# Usage: bin/check-tag.sh <tag> [default-branch-ref]
set -euo pipefail
tag=$1
base=${2:-refs/remotes/origin/master}
die() { echo "$*" >&2; exit 1; }
[[ $tag =~ ^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]] || die "The tag must be vX.Y.Z."
object=$(git rev-parse --verify --quiet "refs/tags/$tag") || die "No such tag: $tag"
commit=$(git rev-parse --verify "refs/tags/$tag^{commit}")
[[ $(git rev-parse HEAD) == "$commit" ]] || die "HEAD is not the tagged commit."
git merge-base --is-ancestor "$commit" "$base" || die "The tagged commit is not on the default branch."
printf 'commit=%s\nobject=%s\n' "$commit" "$object"
