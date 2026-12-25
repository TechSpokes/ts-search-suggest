#!/usr/bin/env bash
# Runs bin/draft-release.sh against a fake gh. Nothing reaches GitHub.
set -uo pipefail
root=$(cd "$(dirname "$0")/../.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/bin"
cat >"$tmp/bin/gh" <<'GH'
#!/usr/bin/env bash
# State lives in $STATE: draft (true|false, absent = no release), asset (the uploaded file).
case "$1 $2" in
  "api repos/o/r/git/ref/tags/v1.0.0") echo "${REMOTE_OBJECT:-obj}" ;;
  "api repos/o/r/releases?per_page=100")
    [[ ${LOOKUP_FAILS:-} ]] && exit 1
    [[ -f $STATE/draft ]] && echo url; true ;;
  "release create") echo true >"$STATE/draft"; cp "$4" "$STATE/asset"; echo created >>"$STATE/log" ;;
  "release upload") cp "$4" "$STATE/asset"; echo uploaded >>"$STATE/log" ;;
  "release view")
    assets='[]'
    [[ -f $STATE/asset ]] && assets="[{\"name\":\"${ASSET_NAME:-p-1.0.0.zip}\"}]"
    echo "{\"isDraft\":$(cat "$STATE/draft"),\"assets\":$assets,\"tagName\":\"v1.0.0\",\"targetCommitish\":\"abc\"}" ;;
  "release download") while [[ $1 != --dir ]]; do shift; done; mkdir -p "$2"; cp "$STATE/asset" "$2/p-1.0.0.zip" ;;
  *) echo "unexpected: $*" >&2; exit 1 ;;
esac
GH
chmod +x "$tmp/bin/gh"
echo built >"$tmp/p-1.0.0.zip"
failed=0

# case <name> <expected exit: ok|fail> <expected writes> [setup] [env...]
run() {
  local name=$1 expect=$2 writes=$3 setup=$4
  shift 4
  local state="$tmp/state"
  rm -rf "$state"; mkdir "$state"; : >"$state/log"
  (cd "$state" && eval "$setup")
  env PATH="$tmp/bin:$PATH" STATE="$state" GH_REPO=o/r RELEASE_TAG=v1.0.0 RELEASE_COMMIT=abc RELEASE_OBJECT=obj \
    ZIP_PATH="$tmp/p-1.0.0.zip" "$@" bash "$root/bin/draft-release.sh" >/dev/null 2>&1
  local got=$?
  local outcome=fail; [[ $got == 0 ]] && outcome=ok
  if [[ $outcome == "$expect" && $(paste -sd, "$state/log") == "$writes" ]]; then
    echo "ok   $name"
  else
    echo "FAIL $name (exit $got, writes: $(paste -sd, "$state/log"))"; failed=1
  fi
}

run "creates a draft" ok created ""
run "rerun with the same asset changes nothing" ok "" "echo true >draft; echo built >asset"
run "rerun fills an empty draft" ok uploaded "echo true >draft"
run "different bytes are not replaced" fail "" "echo true >draft; echo other >asset"
run "published release is left alone" fail "" "echo false >draft; echo built >asset"
run "unexpected asset blocks" fail "" "echo true >draft; echo built >asset" ASSET_NAME=extra.zip
run "moved tag blocks" fail "" "" REMOTE_OBJECT=other
run "failed lookup creates nothing" fail "" "" LOOKUP_FAILS=1
exit $failed
