#!/usr/bin/env bash
# Creates or completes the unpublished GitHub draft for an existing tag. Never publishes,
# never replaces an asset, never creates or moves a tag.
# Env: GH_TOKEN, GH_REPO, RELEASE_TAG, RELEASE_OBJECT, ZIP_PATH
# No --target: the tag exists, and naming a commit can require workflow permission
# that the job token cannot have. The tag object check covers commit identity.
set -euo pipefail
: "${GH_REPO:?}" "${RELEASE_TAG:?}" "${RELEASE_OBJECT:?}" "${ZIP_PATH:?}"
zip_name=$(basename "$ZIP_PATH")
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
die() { echo "$*" >&2; exit 1; }

verify_remote_tag() {
  local object
  object=$(gh api "repos/$GH_REPO/git/ref/tags/$RELEASE_TAG" --jq .object.sha)
  [[ $object == "$RELEASE_OBJECT" ]] || die "The remote tag no longer matches the pushed object."
}

# A failed lookup stops the script: it must never read as "no release yet".
lookup() {
  gh api "repos/$GH_REPO/releases?per_page=100" --paginate --jq ".[] | select(.tag_name == \"$RELEASE_TAG\") | .url"
}

read_draft() {
  gh release view "$RELEASE_TAG" --repo "$GH_REPO" --json isDraft,assets,tagName >"$work/release.json"
  jq -e --arg tag "$RELEASE_TAG" '.tagName == $tag' "$work/release.json" >/dev/null || die "The release does not match this tag."
  jq -e '.isDraft == true' "$work/release.json" >/dev/null || die "Refusing to modify the published $RELEASE_TAG release."
  assets=$(jq -r '[.assets[].name] | join(",")' "$work/release.json")
  [[ -z $assets || $assets == "$zip_name" ]] || die "The draft holds an unexpected asset: $assets"
}

verify_remote_tag
url=$(lookup)
if [[ -z $url ]]; then
  gh release create "$RELEASE_TAG" "$ZIP_PATH" --repo "$GH_REPO" --draft --verify-tag \
    --generate-notes --title "$RELEASE_TAG"
else
  [[ $url != *$'\n'* ]] || die "More than one release uses $RELEASE_TAG."
  read_draft
  if [[ -z $assets ]]; then
    gh release upload "$RELEASE_TAG" "$ZIP_PATH" --repo "$GH_REPO"
  fi
fi

verify_remote_tag
read_draft
[[ $assets == "$zip_name" ]] || die "The draft must hold exactly $zip_name."
gh release download "$RELEASE_TAG" --repo "$GH_REPO" --pattern "$zip_name" --dir "$work/download"
cmp --silent "$ZIP_PATH" "$work/download/$zip_name" || die "The downloaded asset differs from the built ZIP."
echo "Draft $RELEASE_TAG holds a verified $zip_name. It is not published."
