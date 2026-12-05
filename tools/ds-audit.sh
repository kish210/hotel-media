#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────────────────
# بازرسی انطباق با دیزاین‌سیستم سماع.
#
# شمارش نشانگرهای «بدهی طراحی» را در نماها می‌گیرد تا هر فاز بازطراحی
# فقط کم کند و هیچ‌کس ناخواسته اضافه نکند.
#
#   bash tools/ds-audit.sh                 # چاپ جدول
#   bash tools/ds-audit.sh --check         # مقایسه با خط پایه؛ رشد = خطا
#   bash tools/ds-audit.sh --write-baseline # ثبت خط پایهٔ تازه
#   bash tools/ds-audit.sh --list-legacy    # فهرست مسیرهای جزیرهٔ قدیمی
# ─────────────────────────────────────────────────────────────────────────────
set -uo pipefail
cd "$(dirname "$0")/.."

VIEWS="resources/views"
BASE="tools/ds-baseline.txt"
MODE="${1:-}"

count() { # count <label> <grep-args...>
  local n
  n=$(eval "grep -rhoE $2 $3 2>/dev/null | wc -l" | tr -d ' ')
  echo "$1=${n:-0}"
}

LEGACY_COUNT='in_array($path, $__legacySurface, true)'

metrics() {
  echo "raw_hex=$(grep -rhoE '#[0-9a-fA-F]{3,8}\b' "$VIEWS" 2>/dev/null | wc -l | tr -d ' ')"
  echo "inline_style=$(grep -rho 'style=\"' "$VIEWS" 2>/dev/null | wc -l | tr -d ' ')"
  echo "style_blocks=$(grep -rlE '<style' "$VIEWS" 2>/dev/null | wc -l | tr -d ' ')"
  echo "native_confirm=$(grep -rhoE 'confirm\(' "$VIEWS" 2>/dev/null | wc -l | tr -d ' ')"
  echo "local_showtoast=$(grep -rhoE 'function[[:space:]]+showToast' "$VIEWS" 2>/dev/null | wc -l | tr -d ' ')"
  echo "migrated_pages=$(sed -n '/\$__migrated *= *\[/,/^\];/p' resources/views/partials/layout.php 2>/dev/null | grep -cE "^\s*'/admin")"
}

case "$MODE" in
  --write-baseline)
    metrics > "$BASE"
    echo "خط پایه در $BASE نوشته شد:"
    cat "$BASE"
    ;;
  --check)
    [ -f "$BASE" ] || { echo "خط پایه نیست؛ اول --write-baseline"; exit 1; }
    fail=0
    while IFS='=' read -r k v; do
      # migrated_pages تنها شاخصی است که رشدش خوب است؛ بررسی نمی‌شود.
      [ "$k" = "migrated_pages" ] && continue
      cur=$(metrics | grep "^$k=" | cut -d= -f2)
      if [ "${cur:-0}" -gt "${v:-0}" ]; then
        echo "✗ $k از $v به $cur افزایش یافت"
        fail=1
      else
        echo "✓ $k: $cur (خط پایه $v)"
      fi
    done < "$BASE"
    exit $fail
    ;;
  --list-legacy)
    sed -n "/legacySurface *= *\[/,/];/p" resources/views/partials/layout.php
    ;;
  *)
    printf '%-18s %s\n' "شاخص" "مقدار"
    metrics | while IFS='=' read -r k v; do printf '%-18s %s\n' "$k" "$v"; done
    ;;
esac
