#!/usr/bin/env bash
# جایگزین php -l در محیطی که PHP نصب نیست: هر include نسبی به VIEWS_PATH
# یا ROOT_PATH باید به فایل واقعی اشاره کند. خطای سینتکس را نمی‌گیرد؛
# فقط مسیرهای شکسته را — که شایع‌ترین خطای جابه‌جایی فایل است.
#
#   bash tools/check-includes.sh
set -uo pipefail
cd "$(dirname "$0")/.."

fail=0
while IFS= read -r hit; do
  file="${hit%%:*}"
  rel=$(printf '%s' "$hit" | sed -E "s#.*(VIEWS_PATH|ROOT_PATH) *\. *'([^']+)'.*#\2#")
  case "$rel" in *'*'*) continue ;; esac
  case "$hit" in
    *VIEWS_PATH*) target="resources/views$rel" ;;
    *ROOT_PATH*)  target=".$rel" ;;
    *) continue ;;
  esac
  if [ ! -e "$target" ]; then
    echo "✗ $file → $target (وجود ندارد)"
    fail=1
  fi
done < <(grep -rnE "(include|require)[^;]*(VIEWS_PATH|ROOT_PATH)[^;]*'[^']+'" resources/views app routes 2>/dev/null)

if [ "$fail" -eq 0 ]; then echo "✓ همهٔ includeها به فایل واقعی می‌رسند"; fi
exit "$fail"
