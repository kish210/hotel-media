#!/usr/bin/env bash
# مرحلهٔ ۳ب: فرمان دسته‌جمعی بارگذاری تابلوها + اصلاح مقاوم‌سازی SystemDoctor
#
# چرا لازم است: صفحهٔ پلیر Orsay عوض شد (نگهبان ضد خالی‌شدن)، ولی
# تلویزیون تا وقتی صفحه را از نو نگیرد همان کد قدیمی را اجرا می‌کند.
#
# اجرا با sudo:  sudo bash /home/sama/deploy-ui3b.sh
set -euo pipefail

APP=/var/www/hotel-media
BUNDLE=/home/sama/ui-stage3b.tar.gz
TS=$(date +%Y%m%d-%H%M%S)
BK=/home/sama/backups/ui3b-$TS

echo "== پشتیبان‌گیری در $BK =="
mkdir -p "$BK"
tar -czf "$BK/before.tar.gz" -C "$APP" artisan app/Services/SystemDoctor.php

echo "== استخراج بسته =="
tar -xzf "$BUNDLE" -C "$APP"

echo "== مالکیت =="
chown -R www-data:www-data "$APP/artisan" "$APP/app/Services/SystemDoctor.php"
chmod 0755 "$APP/artisan"

echo "== بررسی نحو =="
php -l "$APP/artisan" >/dev/null && php -l "$APP/app/Services/SystemDoctor.php" >/dev/null
echo "سالم"

echo "== فرمان بارگذاری برای همهٔ تابلوها =="
sudo -u www-data php "$APP/artisan" screens:refresh

echo "== نسخه =="
cat "$APP/VERSION"
echo
echo "برای برگشت:  sudo tar -xzf $BK/before.tar.gz -C $APP"
