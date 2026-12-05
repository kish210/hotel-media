#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════
#  Hotel Media — نصب production روی Ubuntu Server
#  سماع رایانه کیش | kishwifi.com
#
#  برای هتل تا ۳۰۰ اتاق: nginx + PHP-FPM + MariaDB + systemd
#
#  چرا این و نه نصب‌کننده‌ی ویندوزی:
#    نصب‌کننده‌ی ویندوزی از `php -S` استفاده می‌کند که تک‌نخی است. اندازه‌گیری
#    روی همین پروژه: ۳۷ درخواست در ثانیه. برای ۱۰ تا ۳۰ اتاق کافی است،
#    برای ۳۰۰ اتاق نه. این اسکریپت nginx + PHP-FPM می‌گذارد که چند worker
#    موازی دارد و ویدیو را بدون عبور از PHP سرو می‌کند.
#
#  اجرا:
#    sudo bash deploy/install-production.sh
# ══════════════════════════════════════════════════════════════════════
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/hotel-media}"
DB_NAME="${DB_NAME:-hotel_media}"
DB_USER="${DB_USER:-hotel_media}"
PHP_VER="${PHP_VER:-8.3}"
WS_PORT="${WS_PORT:-8080}"

# صنف نصب (TODO ۵.۱۸): hotel | signage | restaurant | iptv
# خالی باشد می‌پرسد؛ برای نصب بی‌پرسش: HM_PROFILE=restaurant sudo -E bash …
HM_PROFILE="${HM_PROFILE:-}"

# TVHeadend — سر دریافت سیگنال (DVB-S/S2/T/T2/C).
# با INSTALL_TVHEADEND=0 می‌توان از نصبش صرف‌نظر کرد، مثلا وقتی
# TVHeadend روی سرور دیگری است. خالی = از روی صنف (منوبورد لازمش ندارد).
INSTALL_TVHEADEND="${INSTALL_TVHEADEND:-}"
TVH_USER="${TVH_USER:-hotelmedia}"
TVH_PORT="${TVH_PORT:-9981}"

G='\033[0;32m'; Y='\033[1;33m'; R='\033[0;31m'; B='\033[0;34m'; N='\033[0m'
ok()   { echo -e "  ${G}✔${N} $1"; }
info() { echo -e "  ${B}→${N} $1"; }
warn() { echo -e "  ${Y}!${N} $1"; }
die()  { echo -e "  ${R}✘ $1${N}"; exit 1; }

# رشته‌ی تصادفی امن برای رمز و کلید.
#
# الگوی رایج «tr -dc ... < /dev/urandom | head -c N» اینجا کار نمی‌کند:
# head بعد از N بایت لوله را می‌بندد، tr سیگنال SIGPIPE می‌گیرد و با
# کد ۱۴۱ می‌میرد. با set -o pipefail همان کد به کل خط سرایت می‌کند و
# set -e نصب را می‌کشد — دقیقا همین روی سرور واقعی اتفاق افتاد.
#
# ‏head اینجا اول می‌آید تا کسی لوله را زیر پای دیگری نبندد.
randstr() {
    local n="${1:-24}"
    LC_ALL=C tr -dc 'A-Za-z0-9' < <(head -c $(( n * 8 )) /dev/urandom) | head -c "$n"
    echo
}

# با set -e هر فرمانی که کد غیرصفر بدهد نصب را متوقف می‌کند — ولی
# بی‌صدا. در نصب واقعی روی اوبونتو ۲۴.۰۴ همین اتفاق افتاد: یک
# debconf-set-selections کد ۱ برگرداند و کل نصب وسط راه ایستاد بدون
# اینکه هیچ پیامی بدهد. تکنسین فکر می‌کرد نصب تمام شده.
#
# این تله محل دقیق شکست را می‌گوید تا دفعه‌ی بعد دنبالش نگردید.
trap 'rc=$?; [[ $rc -ne 0 ]] && {
    echo -e "\n  ${R}✘ نصب در خط ${LINENO} متوقف شد (کد خروج ${rc})${N}"
    echo -e "  ${Y}فرمان:${N} ${BASH_COMMAND}"
    echo -e "  ${Y}بعد از رفع مشکل، همین اسکریپت را دوباره اجرا کنید —${N}"
    echo -e "  ${Y}مراحلی که انجام شده‌اند دوباره اجرا نمی‌شوند.${N}"
}' EXIT

[[ $EUID -eq 0 ]] || die "این اسکریپت باید با sudo اجرا شود"

echo -e "${B}"
echo "  ╔════════════════════════════════════════════════════╗"
echo "  ║   Hotel Media — نصب production (تا ۳۰۰ اتاق)       ║"
echo "  ╚════════════════════════════════════════════════════╝"
echo -e "${N}"

# ── صنف ─────────────────────────────────────────────────────────────
# اول پرسیده می‌شود تا بقیه‌ی نصب بدون حضور تکنسین جلو برود.
if [[ -z "$HM_PROFILE" ]]; then
    if [[ -t 0 ]]; then
        echo -e "  ${B}این سرور برای کدام کار است؟${N}"
        echo "    1) هتل با تلویزیون اتاق (کامل)"
        echo "    2) هتل — فقط تابلوی لابی، بدون تلویزیون اتاق"
        echo "    3) رستوران / کافه — منوبورد دیجیتال"
        echo "    4) فقط IPTV — بیمارستان، خوابگاه، اقامتگاه"
        read -r -p "  انتخاب [1]: " _p || true
        case "${_p:-1}" in
            2) HM_PROFILE=signage ;;
            3) HM_PROFILE=restaurant ;;
            4) HM_PROFILE=iptv ;;
            *) HM_PROFILE=hotel ;;
        esac
    else
        HM_PROFILE=hotel   # بدون ترمینال (مثلا از ISO خودکار) همان رفتار قبلی
    fi
fi
case "$HM_PROFILE" in
    hotel|iptv)          : "${INSTALL_TVHEADEND:=1}" ;;
    signage|restaurant)  : "${INSTALL_TVHEADEND:=0}" ;;
    *) die "صنف نامعتبر: $HM_PROFILE (hotel | signage | restaurant | iptv)" ;;
esac
ok "صنف: ${HM_PROFILE}$([[ "$INSTALL_TVHEADEND" == "1" ]] || echo ' — بدون TVHeadend')"

# ── ۰) بررسی سیستم ───────────────────────────────────────────────────
echo -e "${G}[1/9] بررسی سیستم${N}"

. /etc/os-release 2>/dev/null || die "سیستم‌عامل تشخیص داده نشد"
[[ "$ID" == "ubuntu" || "$ID" == "debian" ]] || warn "این اسکریپت برای Ubuntu/Debian نوشته شده (یافت شد: $ID)"
ok "$PRETTY_NAME"

CPU=$(nproc)
RAM_MB=$(free -m | awk '/^Mem:/{print $2}')
DISK_GB=$(df -BG --output=avail / | tail -1 | tr -dc '0-9')

ok "پردازنده: ${CPU} هسته · رم: ${RAM_MB}MB · فضای آزاد: ${DISK_GB}GB"

(( CPU     >= 2    )) || warn "برای ۳۰۰ اتاق حداقل ۴ هسته توصیه می‌شود"
(( RAM_MB  >= 3500 )) || warn "برای ۳۰۰ اتاق حداقل ۸ گیگابایت رم توصیه می‌شود"
(( DISK_GB >= 50   )) || warn "فضای دیسک کم است — محتوای VOD و ضبط فضا می‌خواهد"

# اندازه‌ی استخر PHP از روی رم واقعی، نه عدد ثابت
FPM_MAX=$(( RAM_MB / 60 ))
(( FPM_MAX > 64 )) && FPM_MAX=64
(( FPM_MAX < 8  )) && FPM_MAX=8
info "‏PHP-FPM با ${FPM_MAX} worker تنظیم می‌شود"

# ── ۱) بسته‌ها ───────────────────────────────────────────────────────
echo -e "\n${G}[2/9] نصب بسته‌ها${N}"
export DEBIAN_FRONTEND=noninteractive

apt-get update -qq
apt-get install -y -qq software-properties-common curl unzip git ca-certificates >/dev/null

# مخزن ondrej برای نسخه‌های جدید PHP روی Ubuntu قدیمی
if ! apt-cache show "php${PHP_VER}-fpm" >/dev/null 2>&1; then
    info "افزودن مخزن PHP"
    add-apt-repository -y ppa:ondrej/php >/dev/null 2>&1 || true
    apt-get update -qq
fi

apt-get install -y -qq \
    nginx mariadb-server ffmpeg poppler-utils \
    "php${PHP_VER}-fpm" "php${PHP_VER}-cli" "php${PHP_VER}-mysql" \
    "php${PHP_VER}-mbstring" "php${PHP_VER}-xml" "php${PHP_VER}-curl" \
    "php${PHP_VER}-gd" "php${PHP_VER}-zip" "php${PHP_VER}-intl" \
    "php${PHP_VER}-opcache" "php${PHP_VER}-bcmath" >/dev/null 2>&1 || {

    # ‏ISO آفلاین بسته‌های .deb را همراه خودش دارد. سرور هتل ممکن است
    # اصلا به اینترنت وصل نباشد، پس شکست apt پایان کار نیست.
    OFFLINE_POOL="$(dirname "${BASH_SOURCE[0]}")/../offline-pool"
    if [[ -d "$OFFLINE_POOL" ]] && compgen -G "$OFFLINE_POOL/*.deb" >/dev/null; then
        warn "مخزن اینترنتی در دسترس نیست — نصب از بسته‌های داخل ISO"
        # ‏-i بارها اجرا می‌شود چون ترتیب وابستگی‌ها از پیش معلوم نیست
        for _ in 1 2 3; do
            dpkg -i "$OFFLINE_POOL"/*.deb >/dev/null 2>&1 || true
        done
        apt-get install -y -qq -f >/dev/null 2>&1 || true
    else
        die "نصب بسته‌ها ناموفق بود — اتصال اینترنت سرور را بررسی کنید"
    fi
}

# بررسی اینکه واقعا چیزی که لازم داریم نصب شده — apt ممکن است بی‌صدا
# بخشی را جا بیندازد و خطا بعدا در جای نامربوطی ظاهر شود
for BIN in nginx mysqld php; do
    command -v "$BIN" >/dev/null 2>&1 || \
        command -v "php${PHP_VER}" >/dev/null 2>&1 || \
        [[ -x "/usr/sbin/$BIN" ]] || \
        die "بسته‌ی ضروری نصب نشد: $BIN"
done

command -v composer >/dev/null 2>&1 || {
    info "نصب Composer"
    if curl -fsSL --max-time 30 https://getcomposer.org/installer -o /tmp/composer-setup.php; then
        php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
        rm -f /tmp/composer-setup.php
    else
        # ‏ISO با vendor/ از پیش نصب‌شده ساخته می‌شود، پس نبودن composer
        # روی سرور آفلاین لزوما مشکلی نیست
        warn "Composer دانلود نشد — اگر vendor/ همراه برنامه باشد مشکلی نیست"
    fi
}

ok "nginx · PHP ${PHP_VER} · MariaDB · ffmpeg · Composer"

# ── TVHeadend ────────────────────────────────────────────────────────
# نقش «سهند» در استک ما: سیگنال ماهواره و زمینی را می‌گیرد و روی IP می‌دهد.
if [[ "$INSTALL_TVHEADEND" == "1" ]]; then
    if systemctl list-unit-files 2>/dev/null | grep -q '^tvheadend'; then
        ok "TVHeadend از قبل نصب است"
        # رمز نصب قبلی را نمی‌دانیم؛ اگر فایل ما هست از آن بخوان
        [[ -f /etc/hotel-media/tvheadend.cred ]] && . /etc/hotel-media/tvheadend.cred
    else
        # ── مخزن رسمی TVHeadend ──────────────────────────────────────
        # بسته‌ی tvheadend بعد از Ubuntu 22.04 از مخازن اوبونتو برداشته
        # شد؛ روی 24.04 اصلا وجود ندارد:
        #     E: Unable to locate package tvheadend
        #
        # پس مخزن رسمی خود پروژه اضافه می‌شود. این بهتر از کامپایل از
        # سورس است چون با apt به‌روز می‌شود و همان مسیری است که خود
        # TVHeadend توصیه می‌کند. میزبانی روی Cloudsmith است.
        if ! apt-cache show tvheadend >/dev/null 2>&1; then
            info "افزودن مخزن رسمی TVHeadend"

            apt-get install -y -qq apt-transport-https gnupg >/dev/null 2>&1 || true

            TVH_KEYRING=/usr/share/keyrings/tvheadend-archive-keyring.gpg
            TVH_LIST=/etc/apt/sources.list.d/tvheadend.list
            TVH_CODENAME="${VERSION_CODENAME:-noble}"

            # کلید امضا. بدون signed-by، بسته‌های این مخزن روی کل سیستم
            # اعتبار پیدا می‌کنند — که نباید.
            # شبکهٔ اولیه ممکن است هنوز کامل بالا نیامده باشد (systemd
            # firstboot)، پس چند بار تلاش می‌کنیم.
            _tvh_key_ok=0
            for _try in 1 2 3 4 5; do
                if curl -1sLf --max-time 30 --retry 3 --retry-delay 5 \
                     'https://dl.cloudsmith.io/public/tvheadend/tvheadend/gpg.C6CC06BD69B430C6.key' \
                     | gpg --dearmor > "$TVH_KEYRING" 2>/dev/null
                then
                    _tvh_key_ok=1
                    break
                fi
                warn "تلاش $_try برای دانلود کلید TVHeadend ناموفق بود — ۵ ثانیه صبر"
                sleep 5
            done
            if [[ "$_tvh_key_ok" == "1" ]]; then
                printf 'deb [signed-by=%s] https://dl.cloudsmith.io/public/tvheadend/tvheadend/deb/ubuntu %s main\n' \
                    "$TVH_KEYRING" "$TVH_CODENAME" > "$TVH_LIST"

                apt-get update -qq 2>/dev/null || true

                if apt-cache show tvheadend >/dev/null 2>&1; then
                    ok "مخزن رسمی TVHeadend اضافه شد (${TVH_CODENAME})"
                else
                    warn "مخزن اضافه شد ولی بسته‌ای برای «${TVH_CODENAME}» ندارد"
                    rm -f "$TVH_LIST" "$TVH_KEYRING"
                fi
            else
                warn "کلید مخزن TVHeadend دانلود نشد — سرور اینترنت دارد؟"
                rm -f "$TVH_KEYRING"
            fi
        fi
    fi

    # بعد از تلاش برای افزودن مخزن، دوباره بررسی کن
    if [[ "$INSTALL_TVHEADEND" == "1" ]] \
       && ! systemctl list-unit-files 2>/dev/null | grep -q '^tvheadend' \
       && ! apt-cache show tvheadend >/dev/null 2>&1; then
        warn "بسته‌ی TVHeadend در دسترس نیست — بدون آن ادامه می‌دهیم"
        info "بعد از نصب دستی:  sudo -u www-data php ${APP_DIR}/artisan tvheadend:setup"
        INSTALL_TVHEADEND=0
    fi

    if [[ "$INSTALL_TVHEADEND" == "1" ]] \
       && ! systemctl list-unit-files 2>/dev/null | grep -q '^tvheadend'; then
        info "نصب TVHeadend"
        TVH_PASS="$(randstr 20)"

        # پاسخ از پیش به پرسش‌های نصب، وگرنه نصب برای کاربر ادمین سؤال
        # تعاملی می‌پرسد و اسکریپت معلق می‌ماند.
        #
        # «|| true» لازم است: debconf-set-selections روی قالبی که هنوز
        # ثبت نشده هشدار می‌دهد و با کد ۱ برمی‌گردد. با set -e همین یک
        # کد خروج کل نصب را بی‌صدا متوقف می‌کرد.
        debconf-set-selections <<DEBCONF 2>/dev/null || true
tvheadend tvheadend/admin_username string ${TVH_USER}
tvheadend tvheadend/admin_password password ${TVH_PASS}
tvheadend tvheadend/admin_password_again password ${TVH_PASS}
DEBCONF

        if apt-get install -y -qq tvheadend >/dev/null 2>&1; then
            # رمز فقط برای root خواندنی — اسکریپت‌های بعدی از اینجا می‌خوانند
            mkdir -p /etc/hotel-media
            printf 'TVH_USER=%s\nTVH_PASS=%s\n' "$TVH_USER" "$TVH_PASS" \
                > /etc/hotel-media/tvheadend.cred
            chmod 600 /etc/hotel-media/tvheadend.cred

            systemctl enable --now tvheadend >/dev/null 2>&1 || true

            # دسترسی به /dev/dvb: بستهٔ tvheadend کاربر hts را در گروه
            # video نمی‌گذارد؛ بدون این، تیونر USB در سیستم دیده می‌شود
            # ولی TVHeadend (و صفحهٔ «تیونر و اسکن») هیچ آداپتوری نمی‌بیند.
            # در تست VMware: /dev/dvb/adapter0 بود ولی inputs خالی بود.
            usermod -aG video hts >/dev/null 2>&1 || true
            systemctl restart tvheadend >/dev/null 2>&1 || true

            ok "TVHeadend نصب شد (کاربر: ${TVH_USER})"
        else
            warn "نصب TVHeadend ناموفق بود — بدون آن ادامه می‌دهیم"
            warn "می‌توانید بعدا نصب و با 'php artisan tvheadend:setup' وصلش کنید"
            INSTALL_TVHEADEND=0
        fi
    fi
fi

# ── ۲) فایل‌های برنامه ───────────────────────────────────────────────
echo -e "\n${G}[3/9] استقرار فایل‌ها${N}"

SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [[ "$SRC_DIR" != "$APP_DIR" ]]; then
    mkdir -p "$APP_DIR"
    # ‏.git و وابستگی‌های محلی منتقل نمی‌شوند
    tar -C "$SRC_DIR" --exclude='.git' --exclude='node_modules' \
        --exclude='vendor' --exclude='storage/logs/*' --exclude='storage/sessions/*' \
        -cf - . | tar -C "$APP_DIR" -xf -
    ok "فایل‌ها در $APP_DIR"
else
    ok "برنامه از قبل در $APP_DIR است"
fi

cd "$APP_DIR"
mkdir -p storage/{logs,cache,sessions,temp} public/uploads/{media,thumbnails,vod} public/apk

# ── ۳) دیتابیس ───────────────────────────────────────────────────────
echo -e "\n${G}[4/9] دیتابیس${N}"

systemctl enable --now mariadb >/dev/null 2>&1
systemctl is-active --quiet mariadb || die "MariaDB بالا نیامد"

if [[ -f .env ]] && grep -q '^DB_PASSWORD=' .env; then
    DB_PASS="$(grep '^DB_PASSWORD=' .env | head -1 | cut -d= -f2- | tr -d '"'"'"' ')"
    info "رمز دیتابیس از .env موجود خوانده شد"
fi
[[ -n "${DB_PASS:-}" ]] || DB_PASS="$(randstr 24)"

mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL
ok "دیتابیس «${DB_NAME}» و کاربر «${DB_USER}» آماده‌اند"

# تنظیم MariaDB برای بار ۳۰۰ اتاق
cat > /etc/mysql/mariadb.conf.d/99-hotel-media.cnf <<CNF
# Hotel Media — تنظیم برای هتل تا ۳۰۰ اتاق
[mysqld]
# هر تلویزیون یک اتصال کوتاه می‌سازد؛ ۳۰۰ اتاق در اوج به سقف بالاتر نیاز دارد
max_connections          = 300
# داده‌ی داغ در رم بماند تا heartbeat به دیسک نخورد
innodb_buffer_pool_size  = $(( RAM_MB / 4 ))M
innodb_flush_method      = O_DIRECT
# heartbeat نوشتن زیاد دارد و از دست رفتن یک ثانیه‌ی آخر فاجعه نیست
innodb_flush_log_at_trx_commit = 2
# اتصال‌های رهاشده‌ی تلویزیون خاموش‌شده را آزاد کن
wait_timeout             = 300
interactive_timeout      = 300
character-set-server     = utf8mb4
collation-server         = utf8mb4_unicode_ci
CNF
systemctl restart mariadb
ok "MariaDB برای بار هتل تنظیم شد"

# ── ۴) پیکربندی برنامه ───────────────────────────────────────────────
echo -e "\n${G}[5/9] پیکربندی${N}"

if [[ ! -f .env ]]; then
    cp .env.example .env
    APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    JWT="$(randstr 48)"
    SERVER_IP="$(hostname -I | awk '{print $1}')"

    sed -i "s|^APP_ENV=.*|APP_ENV=production|"           .env
    sed -i "s|^APP_DEBUG=.*|APP_DEBUG=false|"            .env
    sed -i "s|^APP_URL=.*|APP_URL=http://${SERVER_IP}|"  .env
    sed -i "s|^APP_KEY=.*|APP_KEY=${APP_KEY}|"           .env
    sed -i "s|^JWT_SECRET=.*|JWT_SECRET=${JWT}|"         .env
    sed -i "s|^DB_HOST=.*|DB_HOST=127.0.0.1|"            .env
    sed -i "s|^DB_DATABASE=.*|DB_DATABASE=${DB_NAME}|"   .env
    sed -i "s|^DB_USERNAME=.*|DB_USERNAME=${DB_USER}|"   .env
    sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=${DB_PASS}|"   .env
    sed -i "s|^WS_PORT=.*|WS_PORT=${WS_PORT}|"           .env

    # فاصله‌ی heartbeat متناسب با اندازه‌ی هتل
    grep -q '^PLAYER_SYNC_INTERVAL=' .env \
        && sed -i "s|^PLAYER_SYNC_INTERVAL=.*|PLAYER_SYNC_INTERVAL=30|" .env \
        || echo "PLAYER_SYNC_INTERVAL=30" >> .env

    ok ".env با کلیدهای تازه ساخته شد"
else
    ok ".env موجود حفظ شد"
fi

# اگر vendor/ همراه بسته آمده باشد (ISO با vendor ساخته شده)، هیچ
# دانلودی لازم نیست. وگرنه composer باید کار کند و اینترنت می‌خواهد.
if [[ -f vendor/autoload.php ]]; then
    ok "وابستگی‌های PHP از قبل همراه برنامه هستند"
elif command -v composer >/dev/null 2>&1; then
    # ‏composer زیر root بدون HOME متوقف می‌شود:
    #   The HOME or COMPOSER_HOME environment variable must be set
    # در تست VMware همین باعث شکست نصب شد.
    HOME="${HOME:-/root}" \
    COMPOSER_HOME="${COMPOSER_HOME:-/root/.composer}" \
    COMPOSER_ALLOW_SUPERUSER=1 \
        composer install --no-dev --optimize-autoloader --quiet --no-interaction \
        && ok "وابستگی‌های PHP نصب شدند" \
        || die "نصب وابستگی‌های PHP ناموفق بود"
else
    die "نه vendor/ موجود است نه composer — برنامه بدون وابستگی‌ها اجرا نمی‌شود"
fi

php artisan db:migrate
[[ -f database/seeds/seed.sql ]] && mysql "${DB_NAME}" < database/seeds/seed.sql 2>/dev/null || true
ok "اسکیما و داده‌ی اولیه اعمال شد"

# فقط ماژول‌های همین صنف در پنل دیده می‌شوند؛ بعداً هم از «ماژول‌ها»
# یا «php artisan modules:profile <صنف>» عوض‌شدنی است، داده پاک نمی‌شود.
php artisan modules:profile "$HM_PROFILE" >/dev/null \
    && ok "ماژول‌های صنف ${HM_PROFILE} روشن شد" \
    || warn "اعمال صنف ناموفق بود — بعداً: php artisan modules:profile ${HM_PROFILE}"

# ── ۵) دسترسی فایل‌ها ────────────────────────────────────────────────
echo -e "\n${G}[6/9] دسترسی‌ها${N}"

chown -R www-data:www-data "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 755 {} \;
find "$APP_DIR" -type f -exec chmod 644 {} \;
chmod -R 775 "$APP_DIR"/storage "$APP_DIR"/public/uploads "$APP_DIR"/public/apk

# ‏.env رمز دیتابیس و کلید JWT دارد
chmod 640 "$APP_DIR/.env"

# ‏install.php بعد از نصب لازم نیست و رمز دیتابیس را نشان می‌دهد
[[ -f public/install.php ]] && mv public/install.php "$APP_DIR/install.php.disabled" && \
    ok "install.php غیرفعال شد (در ریشه نگه داشته شد)"

ok "دسترسی‌ها تنظیم شدند"

# ── ۶) PHP-FPM ───────────────────────────────────────────────────────
echo -e "\n${G}[7/9] PHP-FPM${N}"

mkdir -p /var/log/php-fpm
install -d -o www-data -g www-data /var/log/php-fpm

cp deploy/php-fpm/hotel-media.conf "/etc/php/${PHP_VER}/fpm/pool.d/hotel-media.conf"
sed -i "s|/etc/php/8.3/|/etc/php/${PHP_VER}/|g" "/etc/php/${PHP_VER}/fpm/pool.d/hotel-media.conf"
sed -i "s|^pm.max_children.*|pm.max_children      = ${FPM_MAX}|" "/etc/php/${PHP_VER}/fpm/pool.d/hotel-media.conf"
sed -i "s|/var/www/hotel-media|${APP_DIR}|g" "/etc/php/${PHP_VER}/fpm/pool.d/hotel-media.conf"

# استخر پیش‌فرض حذف می‌شود تا دو استخر همزمان رم نخورند
rm -f "/etc/php/${PHP_VER}/fpm/pool.d/www.conf"

systemctl enable --now "php${PHP_VER}-fpm" >/dev/null 2>&1
systemctl restart "php${PHP_VER}-fpm"
systemctl is-active --quiet "php${PHP_VER}-fpm" || die "PHP-FPM بالا نیامد — journalctl -u php${PHP_VER}-fpm"
ok "‏PHP-FPM با ${FPM_MAX} worker اجرا شد"

# ── ۷) nginx ─────────────────────────────────────────────────────────
echo -e "\n${G}[8/9] nginx${N}"

cp deploy/nginx/hotel-media.conf /etc/nginx/sites-available/hotel-media
sed -i "s|/var/www/hotel-media|${APP_DIR}|g" /etc/nginx/sites-available/hotel-media
sed -i "s|127.0.0.1:8080|127.0.0.1:${WS_PORT}|g" /etc/nginx/sites-available/hotel-media

ln -sf /etc/nginx/sites-available/hotel-media /etc/nginx/sites-enabled/hotel-media
rm -f /etc/nginx/sites-enabled/default

# تعداد اتصال همزمان برای ۳۰۰ تلویزیون
sed -i "s|^worker_connections.*|worker_connections 2048;|" /etc/nginx/nginx.conf || true

nginx -t >/dev/null 2>&1 || { nginx -t; die "پیکربندی nginx معتبر نیست"; }
systemctl enable --now nginx >/dev/null 2>&1
systemctl reload nginx
ok "nginx اجرا شد"

# ── ۸) سرویس‌های پس‌زمینه ────────────────────────────────────────────
echo -e "\n${G}[9/9] سرویس‌های پس‌زمینه${N}"

cat > /etc/systemd/system/hotel-media-ws.service <<UNIT
[Unit]
Description=Hotel Media — WebSocket server
After=network.target mariadb.service

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=${APP_DIR}
Environment=WS_PORT=${WS_PORT}
ExecStart=/usr/bin/php ${APP_DIR}/websocket/server.php
Restart=always
RestartSec=5
StandardOutput=append:/var/log/php-fpm/hotel-media.ws.log
StandardError=append:/var/log/php-fpm/hotel-media.ws.log

[Install]
WantedBy=multi-user.target
UNIT

systemctl daemon-reload
systemctl enable --now hotel-media-ws >/dev/null 2>&1
systemctl is-active --quiet hotel-media-ws \
    && ok "سرویس WebSocket اجرا شد" \
    || warn "سرویس WebSocket بالا نیامد — journalctl -u hotel-media-ws"

# ── راه‌اندازی خودکار پس از ریستارت سرور ─────────────────────────────
# cron جزو enable هایِ بالا نبود چون معمولا از قبل روشن است — ولی «معمولا»
# روی سروری که برق هتل قطع و وصل می‌شود کافی نیست: بدون cron، پایش
# تلویزیون‌ها و دریافت پرواز و EPG هیچ‌کدام اجرا نمی‌شوند و هیچ خطایی
# هم جایی ثبت نمی‌شود.
info "بررسی راه‌اندازی خودکار همه‌ی سرویس‌ها…"
for _svc in cron mariadb "php${PHP_VER}-fpm" nginx hotel-media-ws tvheadend; do
    systemctl list-unit-files "${_svc}.service" >/dev/null 2>&1 || continue
    if systemctl is-enabled --quiet "$_svc" 2>/dev/null; then
        ok "  $_svc — پس از ریستارت بالا می‌آید"
    else
        systemctl enable "$_svc" >/dev/null 2>&1 \
            && ok "  $_svc — راه‌اندازی خودکار فعال شد" \
            || warn "  $_svc — فعال نشد؛ بعد از ریستارت دستی لازم دارد"
    fi
done

# ── اتصال خودکار TVHeadend ───────────────────────────────────────────
# بدون این، اپراتور کانال‌ها را دستی وارد می‌کند و EPG خالی می‌ماند.
if [[ "$INSTALL_TVHEADEND" == "1" ]]; then
    info "اتصال TVHeadend به سیستم"

    # سرویس چند ثانیه طول می‌کشد تا پورت را بگیرد
    for _ in $(seq 1 20); do
        curl -fsS -o /dev/null --max-time 2 "http://127.0.0.1:${TVH_PORT}/" 2>/dev/null && break
        sleep 1
    done

    if sudo -u www-data php "$APP_DIR/artisan" tvheadend:setup \
            "http://127.0.0.1:${TVH_PORT}" "${TVH_USER}" "${TVH_PASS:-}" 1; then
        ok "TVHeadend به سیستم وصل شد"
    else
        # نصب تازه هنوز تیونر و شبکه تنظیم‌نشده دارد؛ این شکست طبیعی است
        warn "TVHeadend وصل نشد — بعد از تنظیم تیونر این را اجرا کنید:"
        warn "  sudo -u www-data php $APP_DIR/artisan tvheadend:setup"
    fi
fi

# ابزار نصب درایور از پنل — تنها فرمانی که www-data بدون رمز با root اجرا می‌کند.
# همه‌ی بررسی‌های امنیتی داخل خود اسکریپت است (deploy/hotel-media-driver.sh).
install -o root -g root -m 0755 "$APP_DIR/deploy/hotel-media-driver.sh" /usr/local/sbin/hotel-media-driver
sed -i "s#__APP_DIR__#${APP_DIR}#" /usr/local/sbin/hotel-media-driver
echo 'www-data ALL=(root) NOPASSWD: /usr/local/sbin/hotel-media-driver' > /etc/sudoers.d/hotel-media-driver
chmod 0440 /etc/sudoers.d/hotel-media-driver
visudo -cf /etc/sudoers.d/hotel-media-driver >/dev/null || { rm -f /etc/sudoers.d/hotel-media-driver; warn "sudoers درایور نامعتبر بود و حذف شد"; }
install -d -o www-data -g www-data "$APP_DIR/storage/drivers"
ok "ابزار نصب درایور آماده شد"

# ── فرمان مدیریت `hotelmedia` ─────────────────────────────────────
# پیوند، نه کپی: `hotelmedia update` خودش فایل‌های مخزن را عوض می‌کند و
# باید نسخهٔ تازهٔ همین اسکریپت اجرا شود، نه کپیِ روز نصب.
if [ -f "$APP_DIR/scripts/hotelmedia" ]; then
    chmod 755 "$APP_DIR/scripts/hotelmedia" "$APP_DIR/scripts/hm-update.sh" 2>/dev/null || true
    ln -sfn "$APP_DIR/scripts/hotelmedia" /usr/local/bin/hotelmedia
    # نام کوتاه؛ روی سرورهای هتل معمولا تایپ با SSH کند است.
    ln -sfn /usr/local/bin/hotelmedia /usr/local/bin/hm
    ok "فرمان hotelmedia آماده شد  (hotelmedia update)"
fi

# کارهای زمان‌بندی‌شده
chmod 755 "$APP_DIR/scripts/cron-run.sh" 2>/dev/null || true

cat > /etc/cron.d/hotel-media <<CRON
# Hotel Media — کارهای زمان‌بندی‌شده
#
# همه از scripts/cron-run.sh رد می‌شوند، نه php مستقیم. پیش از این هر خط
# با \`>/dev/null 2>&1\` تمام می‌شد و شکستِ یک کار هیچ نشانی نمی‌گذاشت:
# ‏epg:sync می‌توانست هر شب شکست بخورد و تنها نشانه‌اش کهنه‌شدن راهنمای
# برنامه‌ها بود. ‏wrapper فقط شکست‌ها را در storage/logs/cron.log می‌نویسد
# و همان‌جا در پنل، صفحه‌ی «لاگ و عیب‌یابی»، دیده می‌شود.
#
# مسیر کامل نوشته شده و از متغیر استفاده نمی‌شود: بسط متغیر در فایل‌های
# cron.d به پوسته و نسخه وابسته است و اگر بسط نشود کار بی‌صدا اجرا نمی‌شود.
SHELL=/bin/bash
PATH=/usr/local/bin:/usr/bin:/bin

# پایش آنلاین بودن تلویزیون‌ها
* * * * * www-data ${APP_DIR}/scripts/cron-run.sh monitor:screens
# ناظر ترنسکدر — کانال افتاده یا گیرکرده را برمی‌گرداند، بعد از قطع برق هم
* * * * * www-data ${APP_DIR}/scripts/cron-run.sh transcoder:supervise
# دریافت راهنمای برنامه‌ها، هر شب ساعت ۳
0 3 * * * www-data ${APP_DIR}/scripts/cron-run.sh epg:sync
# دریافت خبر از منابع RSS
0 * * * * www-data ${APP_DIR}/scripts/cron-run.sh news:sync
# پروازهای فرودگاه کیش و دمای هوا — تابلو از دیتابیس می‌خواند نه اینترنت
*/5 * * * * www-data ${APP_DIR}/scripts/cron-run.sh flights:sync
# ارسال اقلام صورتحساب به PMS — اقلامی که PMS قطع بوده در صف مانده‌اند
*/5 * * * * www-data ${APP_DIR}/scripts/cron-run.sh pms:push
# پاک‌سازی فایل‌های حذف‌شده، یکشنبه‌ها
0 4 * * 0 www-data ${APP_DIR}/scripts/cron-run.sh storage:clean
CRON
ok "کارهای زمان‌بندی‌شده ثبت شدند"

# فایروال
if command -v ufw >/dev/null 2>&1; then
    ufw allow 80/tcp     >/dev/null 2>&1 || true
    ufw allow "${WS_PORT}/tcp" >/dev/null 2>&1 || true
    ok "فایروال: پورت ۸۰ و ${WS_PORT} باز شد"
fi

# ── پایان ────────────────────────────────────────────────────────────
SERVER_IP="$(hostname -I | awk '{print $1}')"

# از اینجا به بعد نصب تمام است؛ تله‌ی شکست برداشته می‌شود وگرنه
# روی خروج موفق هم پیام خطا چاپ می‌کند.
trap - EXIT

echo ""
echo -e "${G}╔══════════════════════════════════════════════════════════╗${N}"
echo -e "${G}║              نصب با موفقیت انجام شد                      ║${N}"
echo -e "${G}╚══════════════════════════════════════════════════════════╝${N}"
echo ""
echo -e "  ${B}پنل مدیریت${N}      http://${SERVER_IP}/admin"
echo -e "  ${B}ایمیل${N}           admin@hotelmedia.com"
echo -e "  ${B}رمز عبور${N}        Admin@123456   ${Y}← فوراً عوض کنید${N}"
echo ""
echo -e "  ${B}آدرس تلویزیون‌ها${N} http://${SERVER_IP}/tv"
echo -e "    همین آدرس را در منوی مخفی همه‌ی تلویزیون‌ها وارد کنید:"
echo -e "      LG      نگه‌داشتن MENU ← 1105 ← Manual Pro:Centric ← HTML/IP"
echo -e "      Samsung MUTE ← 1 ← 1 ← 9 ← ENTER ← URL Launcher"
echo ""
if [[ "$INSTALL_TVHEADEND" == "1" ]]; then
echo -e "  ${B}TVHeadend${N}        http://${SERVER_IP}:${TVH_PORT}"
echo -e "    کاربر: ${TVH_USER}   رمز: ${Y}/etc/hotel-media/tvheadend.cred${N}"
echo -e "    ${Y}گام بعدی:${N} تیونر و شبکه را در Configuration → DVB Inputs تنظیم و اسکن کنید،"
echo -e "    سپس:  sudo -u www-data php ${APP_DIR}/artisan tvheadend:setup"
echo ""
fi
echo -e "  ${B}ظرفیت این سرور${N}  ${FPM_MAX} worker موازی — مناسب تا ۳۰۰ اتاق"
echo ""
echo -e "  ${B}وضعیت سرویس‌ها${N}"
echo -e "    systemctl status nginx php${PHP_VER}-fpm mariadb hotel-media-ws"
echo -e "  ${B}لاگ‌ها${N}"
echo -e "    tail -f /var/log/nginx/hotel-media.error.log"
echo -e "    tail -f /var/log/php-fpm/hotel-media.slow.log   ${Y}# کوئری‌های کند${N}"
echo ""
