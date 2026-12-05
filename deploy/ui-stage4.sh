#!/usr/bin/env bash
# مرحلهٔ ۴: لاگ متریک دائمی + چرخش روزانه + نمایش لاگ‌ها در پزشک
#
# اجرا با sudo:  sudo bash /home/sama/deploy-ui4.sh
set -euo pipefail

APP=/var/www/hotel-media
BUNDLE=/home/sama/ui-stage4.tar.gz
TS=$(date +%Y%m%d-%H%M%S)
BK=/home/sama/backups/ui4-$TS

FILES=(
  VERSION
  app/Controllers/Api/ScreenController.php
  app/Services/SystemDoctor.php
  resources/views/settings/index.php
)

echo "== پشتیبان‌گیری در $BK =="
mkdir -p "$BK"
tar -czf "$BK/before.tar.gz" -C "$APP" "${FILES[@]}"
cp -a /etc/logrotate.d/hotel-media "$BK/logrotate-hotel-media" 2>/dev/null || true
cp -a "$APP/.env" "$BK/env" 2>/dev/null || true

echo "== استخراج بسته =="
tar -xzf "$BUNDLE" -C "$APP"

echo "== لاگ متریک: روشن کردن در .env =="
if grep -q '^PLAYER_METRICS_LOG=' "$APP/.env" 2>/dev/null; then
    sed -i 's/^PLAYER_METRICS_LOG=.*/PLAYER_METRICS_LOG=1/' "$APP/.env"
    echo "مقدار موجود به 1 تغییر کرد"
else
    printf '\n# لاگ متریک تابلوها — برای عیب‌یابی خالی‌شدن صفحه پس از چند ساعت\nPLAYER_METRICS_LOG=1\n' >> "$APP/.env"
    echo "کلید اضافه شد"
fi
grep '^PLAYER_METRICS_LOG=' "$APP/.env"

echo "== چرخش لاگ =="
install -o root -g root -m 0644 "$APP/deploy/logrotate-hotel-media" /etc/logrotate.d/hotel-media
logrotate -d /etc/logrotate.d/hotel-media >/dev/null 2>&1 && echo "تنظیم چرخش معتبر است"

echo "== مالکیت =="
chown -R www-data:www-data "$APP/VERSION" "$APP/app/Controllers/Api" \
  "$APP/app/Services" "$APP/resources/views/settings"
chown www-data:www-data "$APP/.env"
chmod 0640 "$APP/.env"

echo "== بررسی نحو =="
for f in "${FILES[@]}"; do
  case "$f" in *.php) php -l "$APP/$f" >/dev/null || { echo "خطای نحو: $f"; exit 1; } ;; esac
done
echo "سالم"

echo "== بارگذاری مجدد PHP-FPM =="
systemctl reload php8.3-fpm

echo "== چرخش دستی لاگ بزرگ فعلی =="
if [[ -f "$APP/storage/logs/tv-metrics.log" ]]; then
    sz=$(stat -c %s "$APP/storage/logs/tv-metrics.log")
    echo "حجم فعلی: $((sz/1024/1024)) مگابایت"
fi
logrotate -f /etc/logrotate.d/hotel-media >/dev/null 2>&1 || true
ls -lh "$APP/storage/logs/" | head -6

echo "== نسخه =="
cat "$APP/VERSION"
echo
echo "برای برگشت:  sudo tar -xzf $BK/before.tar.gz -C $APP && sudo cp -a $BK/env $APP/.env && sudo systemctl reload php8.3-fpm"
