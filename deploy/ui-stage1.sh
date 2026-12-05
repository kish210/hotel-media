#!/usr/bin/env bash
# استقرار مرحلهٔ ۱ بازطراحی: فقط لایهٔ ظاهری (CSS/JS/پارشال‌ها + helpers + VERSION).
# صفحه‌ها و کنترلرها دست نمی‌خورند؛ بنابراین نماهای قدیمی همچنان کار می‌کنند.
# اجرا با sudo:  sudo bash /home/sama/deploy-ui.sh
set -euo pipefail

APP=/var/www/hotel-media
BUNDLE=/home/sama/ui-stage1.tar.gz
TS=$(date +%Y%m%d-%H%M%S)
BK=/home/sama/backups/ui-$TS

FILES=(
  VERSION
  app/Helpers/helpers.php
  public/assets/css/sama.css
  public/assets/css/design-system.css
  public/assets/css/panel.css
  public/assets/js/panel.js
  public/assets/js/command-palette.js
  public/assets/vendor/sama-design-system
  resources/views/partials/head.php
  resources/views/partials/layout.php
  resources/views/partials/layout_footer.php
  resources/views/partials/nav.php
  resources/views/partials/tv_health.php
  resources/views/partials/ui
)

echo "== پشتیبان‌گیری در $BK =="
mkdir -p "$BK"
tar -czf "$BK/before.tar.gz" --ignore-failed-read -C "$APP" "${FILES[@]}"
echo "پشتیبان: $BK/before.tar.gz"

echo "== استخراج بسته =="
tar -xzf "$BUNDLE" -C "$APP"

echo "== مالکیت =="
chown -R www-data:www-data \
  "$APP/VERSION" \
  "$APP/app/Helpers" \
  "$APP/public/assets/css" \
  "$APP/public/assets/js" \
  "$APP/public/assets/vendor" \
  "$APP/resources/views/partials"

echo "== بارگذاری مجدد PHP-FPM =="
systemctl reload php8.3-fpm

echo "== بررسی HTTP =="
for u in /login /admin/dashboard /admin/screens; do
  code=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1$u")
  echo "$u -> $code"
done

echo "== نسخه =="
cat "$APP/VERSION"
echo
echo "تمام. برای برگشت:  sudo tar -xzf $BK/before.tar.gz -C $APP && sudo systemctl reload php8.3-fpm"
