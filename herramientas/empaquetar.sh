#!/usr/bin/env bash
# Builds installable zips of both plugins into dist/ (or the folder given as $1).
set -euo pipefail
ROOT=$(cd "$(dirname "$0")/.." && pwd)
OUT=${1:-$ROOT/dist}
mkdir -p "$OUT"
# The security layer ships in both plugins: the two copies must be the same file.
cmp -s "$ROOT/magen-portal/includes/class-magen-security.php" "$ROOT/magen-hub/includes/class-magen-security.php" || { echo "class-magen-security.php differs between portal and hub" >&2; exit 1; }
for p in magen-portal magen-hub magen-admin; do
  v=$(grep -m1 "^ \* Version:" "$ROOT/$p/$p.php" | awk '{print $3}')
  for f in "$ROOT/$p"/*.php "$ROOT/$p"/includes/*.php; do php -l "$f" >/dev/null; done
  rm -f "$OUT/$p.zip" "$OUT/$p-$v.zip"
  (cd "$ROOT" && zip -qr "$OUT/$p.zip" "$p" -x '*.DS_Store')
  echo "$OUT/$p.zip ($v)"
done
