#!/usr/bin/env bash
# Vydání nové verze: bin/release.sh <verze> "<popis>"
set -euo pipefail
cd "$(dirname "$0")/.."
VER="${1:?verze, např. 1.0.1}"; NOTE="${2:?krátký popis změny}"
SLUG="stormeo-mhb-mainwp"; REPO="koonda/$SLUG"

[ -z "$(git status --porcelain)" ] || { echo "Nejdřív commitni změny."; exit 1; }
grep -q "^ \* Version: *$VER$" "$SLUG.php" || { echo "Verze v hlavičce $SLUG.php není $VER."; exit 1; }
grep -q "^## $VER " CHANGELOG.md || { echo "V CHANGELOG.md chybí sekce ## $VER."; exit 1; }
git rev-parse "v$VER" >/dev/null 2>&1 && { echo "Tag v$VER už existuje."; exit 1; }
php -l "$SLUG.php" >/dev/null

TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
git archive --format=zip --prefix="$SLUG/" -o "$TMP/$SLUG.zip" HEAD
git tag -a "v$VER" -m "v$VER — $NOTE"
git push origin HEAD "v$VER"
gh release create "v$VER" "$TMP/$SLUG.zip" -R "$REPO" --title "v$VER — $NOTE" --notes "$NOTE"
echo "Hotovo: v$VER"
