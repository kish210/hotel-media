#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────────────────
# همگام‌سازی فایل‌های رسمی دیزاین‌سیستم با نسخهٔ تگ‌خورده.
#
#   bash tools/sync-design-system.sh 1.6.0 [مسیر-چک‌اوت-محلی]
#
# بدون مسیر محلی، از GitHub کلون می‌کند (فقط روی ماشینِ متصل به اینترنت).
# چرا tokens.css و نه styles.css؟ در v1.6.0 توکن‌ها داخل styles.css هستند
# و این فایل سه خط @import دارد: فونت گوگل (روی VLAN بستهٔ هتل کار
# نمی‌کند) و دو کامپوننت که ما جداگانه لود می‌کنیم. پس فقط @importها
# حذف می‌شوند و بقیه بایت‌به‌بایت رسمی می‌ماند.
# ─────────────────────────────────────────────────────────────────────────────
set -euo pipefail
cd "$(dirname "$0")/.."

VER="${1:-1.6.0}"
SRC="${2:-}"
DST="public/assets/vendor/sama-design-system"
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

if [ -n "$SRC" ]; then
  cp -r "$SRC/." "$TMP/"
else
  git clone --depth 1 --branch "v$VER" https://github.com/kish210/sama-design-system.git "$TMP" >/dev/null 2>&1 \
    || { echo "کلون نسخهٔ v$VER ممکن نشد؛ مسیر چک‌اوت محلی را بدهید."; exit 1; }
fi

mkdir -p "$DST"
cp "$TMP/components.css" "$DST/components.css"
cp "$TMP/apple-enterprise.css" "$DST/apple-enterprise.css"
cp "$TMP/tokens/tokens.json" "$DST/tokens.json"
printf '%s\n' "$VER" > "$DST/VERSION"
grep -vE "^@import " "$TMP/styles.css" > "$DST/tokens.css.tmp"
mv "$DST/tokens.css.tmp" "$DST/tokens.css"

echo "همگام شد: v$VER"
sha256sum "$DST/tokens.css" "$DST/components.css" "$DST/apple-enterprise.css" "$DST/tokens.json" 2>/dev/null \
  || shasum -a 256 "$DST/tokens.css" "$DST/components.css" "$DST/apple-enterprise.css" "$DST/tokens.json"
