#!/usr/bin/env bash
# Runs bin/create-tag.sh against a local repository and a fake gh. Nothing reaches GitHub.
set -uo pipefail
root=$(cd "$(dirname "$0")/../.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export GIT_CONFIG_GLOBAL="$tmp/gitconfig" ORIGIN="$tmp/origin.git"
git config --global user.name test; git config --global user.email test@example.com
mkdir "$tmp/bin"
cat >"$tmp/bin/gh" <<'GH'
#!/usr/bin/env bash
arg() { local a; for a in "${args[@]}"; do [[ $a == "$1="* ]] && echo "${a#*=}"; done; }
args=("$@")
case "$2" in
  repos/o/r/git/matching-refs/tags/v1.0.0)
    [[ ${LOOKUP_FAILS:-} ]] && exit 1
    git -C "$ORIGIN" for-each-ref --format='%(objectname)' refs/tags/v1.0.0 ;;
  repos/o/r/git/tags) git -C "$ORIGIN" mktag <<<"object $(arg object)
type commit
tag $(arg tag)
tagger t <t@example.com> 0 +0000

$(arg message)" ;;
  repos/o/r/git/refs) git -C "$ORIGIN" update-ref "$(arg ref)" "$(arg sha)" ;;
  *) echo "unexpected: $*" >&2; exit 1 ;;
esac
GH
chmod +x "$tmp/bin/gh"
failed=0

# run <name> <ok|fail> <expected tagged commit: first|second|none> [setup] [env...]
run() {
  local name=$1 expect=$2 at=$3 setup=$4 outcome=fail want=''
  shift 4
  rm -rf "$ORIGIN" "$tmp/work"
  git init -q --bare "$ORIGIN"; git clone -q "$ORIGIN" "$tmp/work" 2>/dev/null
  cd "$tmp/work" || exit 1
  git commit -q --allow-empty -m first; first=$(git rev-parse HEAD)
  git commit -q --allow-empty -m second; second=$(git rev-parse HEAD)
  git push -q origin HEAD 2>/dev/null
  eval "$setup"
  env PATH="$tmp/bin:$PATH" GH_REPO=o/r "$@" bash "$root/bin/create-tag.sh" v1.0.0 >/dev/null 2>&1 && outcome=ok
  [[ $at == none ]] || want=${!at}
  local got; got=$(git -C "$ORIGIN" rev-parse --verify --quiet 'refs/tags/v1.0.0^{commit}')
  if [[ $outcome == "$expect" && $got == "$want" ]]; then echo "ok   $name"; else echo "FAIL $name ($outcome, tag at ${got:-none})"; failed=1; fi
}
tag_at() { git tag -a v1.0.0 -m v1.0.0 "$1"; git push -q origin v1.0.0; git tag -d v1.0.0 >/dev/null; }

run "creates the tag at HEAD" ok second ""
run "a tag already at HEAD is kept" ok second 'tag_at "$second"'
run "a tag on another commit is not moved" fail first 'tag_at "$first"'
run "failed lookup creates nothing" fail none "" LOOKUP_FAILS=1
exit $failed
