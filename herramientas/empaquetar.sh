#!/usr/bin/env bash
# Builds installable zips of both plugins into dist/ (or the folder given as $1).
set -euo pipefail
ROOT=$(cd "$(dirname "$0")/.." && pwd)
OUT=${1:-$ROOT/dist}
mkdir -p "$OUT"
# The security layer ships in both plugins: the two copies must be the same file.
for f in includes/class-magen-security.php includes/class-magen-brand.php assets/brand/magen-fold-mark.webp assets/brand/magen-icon-32.png; do
  cmp -s "$ROOT/magen-portal/$f" "$ROOT/magen-hub/$f" || { echo "$f differs between portal and hub" >&2; exit 1; }
done
for p in magen-portal magen-hub magen-admin magen-mail; do
  v=$(grep -m1 "^ \* Version:" "$ROOT/$p/$p.php" | awk '{print $3}')
  for f in "$ROOT/$p"/*.php "$ROOT/$p"/includes/*.php; do php -l "$f" >/dev/null; done
  rm -f "$OUT/$p.zip" "$OUT/$p-$v.zip"
  (cd "$ROOT" && zip -qr "$OUT/$p.zip" "$p" -x '*.DS_Store')
  echo "$OUT/$p.zip ($v)"
done
