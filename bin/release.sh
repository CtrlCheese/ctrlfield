#!/usr/bin/env bash
# Prepares a release: sets the version everywhere, checks the changelog,
# commits and tags. Pushing the tag does the rest (see .github/workflows):
#   - private repo: Pro zip on the GitHub Release (the store delivers it,
#     licensed sites update from it)
#   - public repo (via mirror-public.yml): Free zip on the GitHub Release
#     and the same build sent to wordpress.org
#
# Usage, on an up-to-date main with a clean tree:
#   bin/release.sh 1.0.6          # prepare commit and tag locally
#   bin/release.sh 1.0.6 --push   # and push them
set -euo pipefail

version="${1:-}"
push="${2:-}"
cd "$(dirname "$0")/.."

fail() { echo "error: $*" >&2; exit 1; }

[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || fail "give a version like 1.0.6"
[[ -z "$push" || "$push" == "--push" ]] || fail "unknown option $push"
[ "$(git rev-parse --abbrev-ref HEAD)" = main ] || fail "switch to main first"
[ -z "$(git status --porcelain)" ] || fail "commit or stash your changes first"
git fetch -q origin main
[ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ] || fail "main is not equal to origin/main: pull or push first"
git rev-parse -q --verify "refs/tags/v$version" >/dev/null && fail "tag v$version already exists"

current="$(sed -n 's/.*Version:[[:space:]]*//p' ctrlfield.php | head -1 | tr -d '[:space:]')"
[ "$(printf '%s\n%s\n' "$current" "$version" | sort -V | tail -1)" = "$version" ] && [ "$current" != "$version" ] \
    || fail "$version is not newer than $current"

# wordpress.org shows this section; an update without notes looks abandoned.
grep -q "^= $version =" readme.txt || fail "add a '= $version =' entry under == Changelog == in readme.txt first"

sed -i -E "s/^( \* Version:[[:space:]]*).*/\1$version/" ctrlfield.php
sed -i -E "s/(define\('CTRLFIELD_VERSION',[[:space:]]*')[^']*'/\1$version'/" ctrlfield.php
sed -i -E "s/^(Stable tag:[[:space:]]*).*/\1$version/" readme.txt

# The same checks the release workflow makes, so a bad tag never leaves this machine.
header="$(sed -n 's/.*Version:[[:space:]]*//p' ctrlfield.php | head -1 | tr -d '[:space:]')"
const="$(sed -n "s/.*CTRLFIELD_VERSION'[, ]*'\([^']*\)'.*/\1/p" ctrlfield.php | head -1)"
stable="$(sed -n 's/^Stable tag:[[:space:]]*//p' readme.txt | tr -d '[:space:]')"
[ "$header" = "$version" ] && [ "$const" = "$version" ] && [ "$stable" = "$version" ] \
    || fail "could not set the version (header=$header const=$const stable=$stable)"

git add ctrlfield.php readme.txt
git commit -q -m "Release $version"
git tag -a "v$version" -m "CtrlField $version"
echo "Ready: commit 'Release $version' and tag v$version."

if [ "$push" = "--push" ]; then
    git push -q origin main "v$version"
    echo "Pushed. Follow it under Actions in CtrlCheese/ctrlfield-pro and CtrlCheese/ctrlfield."
else
    echo "Check it, then: git push origin main v$version"
fi
