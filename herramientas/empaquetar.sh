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
# MAGEN Fit and MAGEN Fit Hub share the Informe FIT, plan engine and print files (identical copies),
# and the Fit hub carries the same security/brand layer as the NGS hub.
for f in "$ROOT"/magen-fit/includes/shared/*.php; do
  cmp -s "$f" "$ROOT/magen-fit-hub/includes/shared/$(basename "$f")" || { echo "shared/$(basename "$f") differs between magen-fit and magen-fit-hub" >&2; exit 1; }
done
for f in includes/class-magen-security.php includes/class-magen-brand.php assets/brand/magen-fold-mark.webp; do
  cmp -s "$ROOT/magen-hub/$f" "$ROOT/magen-fit-hub/$f" || { echo "$f differs between magen-hub and magen-fit-hub" >&2; exit 1; }
done
# The «Analizadores» page of magenfold.com (MAGEN Cloud) uses the same look, script and MAGEN Fit demo as the hub's.
for f in assets/analyzers.css assets/analyzers.js assets/analyzers-cloud.css assets/analyzers-cloud.js assets/brand/magen-fold-mark.webp; do
  cmp -s "$ROOT/magen-hub/$f" "$ROOT/magen-cloud/$f" || { echo "$f differs between magen-hub and magen-cloud" >&2; exit 1; }
done
diff -rq "$ROOT/magen-hub/assets/demo-fit" "$ROOT/magen-cloud/assets/demo-fit" >/dev/null || { echo "assets/demo-fit differs between magen-hub and magen-cloud" >&2; exit 1; }
for p in magen-portal magen-hub magen-admin magen-mail magen-fit magen-fit-hub magen-cloud magen-conector; do
  v=$(grep -m1 "^ \* Version:" "$ROOT/$p/$p.php" | awk '{print $3}')
  for f in "$ROOT/$p"/*.php "$ROOT/$p"/includes/*.php "$ROOT/$p"/includes/shared/*.php "$ROOT/$p"/includes/gateways/*.php; do [ -f "$f" ] && php -l "$f" >/dev/null; done
  rm -f "$OUT/$p.zip" "$OUT/$p-$v.zip"
  (cd "$ROOT" && zip -qr "$OUT/$p.zip" "$p" -x '*.DS_Store')
  echo "$OUT/$p.zip ($v)"
done
