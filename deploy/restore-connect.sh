#!/usr/bin/env bash
# بازگرداندن فایل‌های فقط-سروری که در `hotelmedia update --connect` پاک شدند.
#
#   sudo bash /home/sama/restore-connect.sh
#
# چه شد: در نسخهٔ اول --connect، `git rm --cached` با یک مسیر ناموجود
# شکست خورد و `git checkout -f` فایل‌های فقط-سرور را پاک کرد (ماژول‌های
# محلی، نماهای inflight/retail و فایل‌های .bak). رفرنس master هنوز همان
# کامیت پیش از اتصال است، پس همه‌شان قابل بازگشت‌اند.
#
# این اسکریپت فقط فایل‌هایی را برمی‌گرداند که:
#   • در فهرست .git/info/exclude هستند (یعنی فقط-سرور شناخته شده‌اند)
#   • الان روی دیسک نیستند
#   • در رفرنس master وجود دارند
# هیچ فایل موجودی را بازنویسی نمی‌کند و به .env دست نمی‌زند.
set -euo pipefail

APP=/var/www/hotel-media
EX="$APP/.git/info/exclude"

[[ $EUID -eq 0 ]] || { echo "با sudo اجرا کنید: sudo bash $0"; exit 1; }
[[ -d "$APP/.git" ]] || { echo "مخزن پیدا نشد: $APP/.git"; exit 1; }
[[ -f "$EX" ]] || { echo "فهرست exclude پیدا نشد: $EX"; exit 1; }

G() { git -c safe.directory="$APP" -C "$APP" "$@"; }

echo "== بررسی رفرنس master =="
G rev-parse --verify master >/dev/null 2>&1 \
  || { echo "رفرنس master نیست — بازگردانی خودکار ممکن نیست"; exit 1; }
echo "master: $(G log --oneline -1 master)"

echo "== فایل‌های غایب =="
MISSING=()
while IFS= read -r p; do
  [ -n "$p" ] || continue
  case "$p" in \#*) continue ;; esac
  [ "$p" = ".env" ] && continue
  [ -e "$APP/$p" ] && continue          # موجود است — دست نمی‌زنیم
  G cat-file -e "master:$p" 2>/dev/null || continue
  MISSING+=("$p")
done < "$EX"

if [ "${#MISSING[@]}" -eq 0 ]; then
  echo "هیچ فایلی غایب نیست — کاری لازم نبود."
  exit 0
fi
printf '  %s\n' "${MISSING[@]}"

echo "== بازگرداندن از master =="
G checkout master -- "${MISSING[@]}"

# از فهرست گیت خارج شوند تا pull بعدی با آن‌ها کاری نداشته باشد
G reset -q

echo "== مالکیت =="
chown -R www-data:www-data "$APP/app" "$APP/resources" 2>/dev/null || true

echo "== بررسی نحو =="
bad=0
for p in "${MISSING[@]}"; do
  case "$p" in
    *.php)
      php -l "$APP/$p" >/dev/null 2>&1 || { echo "  خطای نحو: $p"; bad=1; } ;;
  esac
done
[ "$bad" -eq 0 ] && echo "سالم" || echo "بعضی فایل‌ها خطای نحو دارند — بررسی کنید"

echo "== وضعیت =="
echo "  تعداد بازگردانده‌شده: ${#MISSING[@]}"
G status --porcelain 2>/dev/null | grep -v '^??' | head -5 || true

echo "== سلامت وب =="
code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 8 http://127.0.0.1/login 2>/dev/null || echo 000)
[ "$code" = "200" ] && echo "  login: 200" || echo "  login: $code — بررسی کنید"
