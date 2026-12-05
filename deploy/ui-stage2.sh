#!/usr/bin/env bash
# استقرار مرحلهٔ ۲: نماهای بازطراحی‌شده (ورود، خطا، داشبورد، نمایشگرها،
# پلی‌لیست، زمان‌بندی، محل‌ها). کنترلرها و مسیرها دست نمی‌خورند.
# اجرا با sudo:  sudo bash /home/sama/deploy-ui2.sh
set -euo pipefail

APP=/var/www/hotel-media
BUNDLE=/home/sama/ui-stage2.tar.gz
TS=$(date +%Y%m%d-%H%M%S)
BK=/home/sama/backups/ui2-$TS

FILES=(
  resources/views/auth/login.php
  resources/views/errors/404.php
  resources/views/errors/500.php
  resources/views/dashboard/index.php
  resources/views/screens/index.php
  resources/views/screens/create.php
  resources/views/screens/monitor.php
  resources/views/screens/show.php
  resources/views/playlists/index.php
  resources/views/schedules/index.php
  resources/views/admin/zones/index.php
)

echo "== پشتیبان‌گیری در $BK =="
mkdir -p "$BK"
tar -czf "$BK/before.tar.gz" --ignore-failed-read -C "$APP" "${FILES[@]}"

echo "== استخراج بسته =="
tar -xzf "$BUNDLE" -C "$APP"

echo "== مالکیت =="
chown -R www-data:www-data "$APP/resources/views/auth" "$APP/resources/views/errors" \
  "$APP/resources/views/dashboard" "$APP/resources/views/screens" \
  "$APP/resources/views/playlists" "$APP/resources/views/schedules" \
  "$APP/resources/views/admin/zones"

echo "== بررسی نحو PHP =="
for f in "${FILES[@]}"; do
  php -l "$APP/$f" >/dev/null || { echo "خطای نحو: $f"; exit 1; }
done
echo "همهٔ فایل‌ها سالم"

echo "== بارگذاری مجدد PHP-FPM =="
systemctl reload php8.3-fpm

echo "== بررسی HTTP =="
for u in /login /admin/dashboard /admin/screens /admin/playlists /admin/schedules /admin/zones; do
  code=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1$u")
  echo "$u -> $code"
done

echo "== نشانه‌های پوستهٔ تازه در صفحهٔ ورود =="
curl -s http://127.0.0.1/login | grep -o 'panel\.css[^"]*\|hm-login\|data-theme="[a-z]*"' | sort -u | head

echo
echo "تمام. برای برگشت:  sudo tar -xzf $BK/before.tar.gz -C $APP && sudo systemctl reload php8.3-fpm"
