#!/usr/bin/env bash
# مرحلهٔ ۵: نصب فرمان `hotelmedia` روی سرور
#
#   sudo bash /home/sama/deploy-cli.sh
#
# چه می‌کند:
#   • از artisan و VERSION پشتیبان می‌گیرد
#   • scripts/hotelmedia، scripts/hm-update.sh، artisan و VERSION را می‌گذارد
#   • نحو PHP و Bash را می‌سنجد (بدون این، فرمان خراب نصب می‌شود)
#   • پیوند /usr/local/bin/hotelmedia و /usr/local/bin/hm را می‌سازد
#   • `hotelmedia version` را اجرا می‌کند تا مطمئن شویم کار می‌کند
#
# از این پس:
#   hotelmedia update              به‌روزرسانی از گیت + مهاجرت + بازنشانی مدیر + بازیابی
#   hotelmedia update --no-reset-admin
#   hotelmedia status | doctor | restart | screens | version
set -euo pipefail

APP=/var/www/hotel-media
BUNDLE=/home/sama/hotelmedia-cli.tar.gz
TS=$(date +%Y%m%d-%H%M%S)
BK=/home/sama/backups/cli-$TS

[[ $EUID -eq 0 ]] || { echo "با sudo اجرا کنید: sudo bash $0"; exit 1; }
[[ -f "$BUNDLE" ]] || { echo "بسته پیدا نشد: $BUNDLE"; exit 1; }

echo "== پشتیبان در $BK =="
mkdir -p "$BK"
tar -czf "$BK/before.tar.gz" -C "$APP" artisan VERSION 2>/dev/null || true
cp -a /usr/local/bin/hotel-media "$BK/hotel-media.old" 2>/dev/null || true
cp -a /usr/local/bin/hotelmedia "$BK/hotelmedia.old" 2>/dev/null || true
cp -a /usr/local/bin/hm        "$BK/hm.old"        2>/dev/null || true

echo "== استخراج بسته =="
tar -xzf "$BUNDLE" -C "$APP"

echo "== مجوز و مالکیت =="
chmod 755 "$APP/scripts/hotelmedia" "$APP/scripts/hm-update.sh"
chown www-data:www-data "$APP/artisan" "$APP/VERSION" \
      "$APP/scripts/hotelmedia" "$APP/scripts/hm-update.sh"

echo "== بررسی نحو =="
php -l "$APP/artisan" >/dev/null || { echo "خطای نحو در artisan — هیچ پیوندی ساخته نشد"; exit 1; }
bash -n "$APP/scripts/hotelmedia" || { echo "خطای نحو در hotelmedia"; exit 1; }
bash -n "$APP/scripts/hm-update.sh" || { echo "خطای نحو در hm-update.sh"; exit 1; }
echo "سالم"

echo "== آزمون فرمان کاربرِ وب (همان چیزی که پنل اجرا می‌کند) =="
sudo -u www-data php "$APP/artisan" 2>/dev/null | grep -q 'user:reset-password' \
  && echo "user:reset-password ثبت شده" \
  || echo "هشدار: user:reset-password در فهرست فرمان‌ها دیده نشد"

echo "== ساخت پیوند =="
ln -sfn "$APP/scripts/hotelmedia" /usr/local/bin/hotelmedia
ln -sfn /usr/local/bin/hotelmedia /usr/local/bin/hm
ls -l /usr/local/bin/hotelmedia /usr/local/bin/hm

echo "== آزمون =="
/usr/local/bin/hotelmedia version

echo
echo "== نسخه =="
cat "$APP/VERSION"; echo
echo
echo "از این پس:  sudo hotelmedia update"
echo "برای برگشت: sudo rm -f /usr/local/bin/hotelmedia /usr/local/bin/hm && sudo tar -xzf $BK/before.tar.gz -C $APP"
