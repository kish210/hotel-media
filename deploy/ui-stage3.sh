#!/usr/bin/env bash
# استقرار مرحلهٔ ۳: پزشک سیستم + نگهبان پلیر Orsay
#
#   - helper روت با کنش‌های service/diag به‌روز می‌شود
#   - SystemDoctor.php، SettingsController، routes/web.php، صفحهٔ تنظیمات
#   - پلیر Orsay: نسخهٔ سرور + نگهبان ضد خالی‌شدن
#
# اجرا با sudo:  sudo bash /home/sama/deploy-ui3.sh
set -euo pipefail

APP=/var/www/hotel-media
BUNDLE=/home/sama/ui-stage3.tar.gz
DRIVER=/home/sama/hotel-media-driver.sh
TS=$(date +%Y%m%d-%H%M%S)
BK=/home/sama/backups/ui3-$TS

FILES=(
  VERSION
  app/Services/SystemDoctor.php
  app/Controllers/Web/SettingsController.php
  app/Middleware/PermissionMiddleware.php
  routes/web.php
  resources/views/settings/index.php
  resources/views/player/profiles/orsay_tv.php
  public/assets/css/panel.css
)

echo "== پشتیبان‌گیری در $BK =="
mkdir -p "$BK"
tar -czf "$BK/before.tar.gz" --ignore-failed-read -C "$APP" "${FILES[@]}"
cp -a /usr/local/sbin/hotel-media-driver "$BK/hotel-media-driver" 2>/dev/null || true

echo "== استخراج بسته =="
tar -xzf "$BUNDLE" -C "$APP"

echo "== helper روت =="
install -o root -g root -m 0755 "$DRIVER" /usr/local/sbin/hotel-media-driver
sed -i "s#__APP_DIR__#${APP}#" /usr/local/sbin/hotel-media-driver

# sudoers: اگر نبود بساز؛ اگر بود دست نزن (ممکن است قبلا درست باشد)
if [[ ! -f /etc/sudoers.d/hotel-media-driver ]]; then
    echo 'www-data ALL=(root) NOPASSWD: /usr/local/sbin/hotel-media-driver' > /etc/sudoers.d/hotel-media-driver
    chmod 0440 /etc/sudoers.d/hotel-media-driver
    if ! visudo -cf /etc/sudoers.d/hotel-media-driver >/dev/null 2>&1; then
        rm -f /etc/sudoers.d/hotel-media-driver
        echo "هشدار: sudoers نامعتبر بود و حذف شد"
    fi
fi

echo "== مالکیت =="
chown -R www-data:www-data \
  "$APP/VERSION" "$APP/app/Services" "$APP/app/Controllers/Web" \
  "$APP/routes" "$APP/resources/views/settings" \
  "$APP/resources/views/player/profiles" "$APP/public/assets/css"

echo "== بررسی نحو PHP =="
for f in "${FILES[@]}"; do
  case "$f" in
    *.php) php -l "$APP/$f" >/dev/null || { echo "خطای نحو: $f"; exit 1; } ;;
  esac
done
echo "همهٔ فایل‌ها سالم"

echo "== بارگذاری مجدد PHP-FPM =="
systemctl reload php8.3-fpm

echo "== آزمون helper با کاربر www-data =="
sudo -u www-data sudo -n /usr/local/sbin/hotel-media-driver check || echo "helper پاسخ نداد"
sudo -u www-data sudo -n /usr/local/sbin/hotel-media-driver service status || echo "وضعیت سرویس‌ها خوانده نشد"

echo "== بررسی HTTP =="
for u in /login /admin/settings /admin/dashboard /admin/screens; do
  printf "%s -> " "$u"; curl -s -o /dev/null -w "%{http_code}\n" "http://127.0.0.1$u"
done

echo "== نسخه =="
cat "$APP/VERSION"
echo
echo "برای برگشت:  sudo tar -xzf $BK/before.tar.gz -C $APP && sudo cp -a $BK/hotel-media-driver /usr/local/sbin/hotel-media-driver && sudo systemctl reload php8.3-fpm"
