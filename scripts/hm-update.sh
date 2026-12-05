#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════
#  Hotel Media — به‌روزرسانی کامل (زیرفرمان `hotelmedia update`)
#
#  کاری که می‌کند، به همین ترتیب:
#    ۱) پشتیبان .env و دیتابیس
#    ۲) دریافت کد تازه از گیت (به‌عنوان مالک مخزن، نه root)
#    ۳) مهاجرت دیتابیس
#    ۴) بازنشانی رمز مدیر کل  (با --no-reset-admin رد می‌شود)
#    ۵) بارگذاری سرویس‌ها + بازیابی خودکار اگر وب پاسخ نداد
#    ۶) فرمان reload برای تابلوها
#
#  چرا pull با کاربر www-data انجام می‌شود: اگر root اجرا کند، فایل‌های
#  تازهٔ .git مال root می‌شوند و pull بعدی با خطای «dubious ownership»
#  می‌میرد. همان تله‌ای که در SamaLine یک بار خوردیم.
# ══════════════════════════════════════════════════════════════════════
set -euo pipefail

SELF="$(readlink -f "${BASH_SOURCE[0]}")"
APP="$(cd "$(dirname "$SELF")/.." && pwd)"

REMOTE_URL_DEFAULT="https://github.com/kish210/hotel-media.git"
BRANCH="main"
DO_RESET_ADMIN=1
DO_CONNECT=0
DO_FORCE_CONNECT=0
DO_PULL=1
LOG="/var/log/hotel-media-update.log"

for a in "$@"; do
  case "$a" in
    --reset-admin)     DO_RESET_ADMIN=1 ;;
    --no-reset-admin)  DO_RESET_ADMIN=0 ;;
    --connect)         DO_CONNECT=1 ;;
    --force-connect)   DO_CONNECT=1; DO_FORCE_CONNECT=1 ;;
    --no-pull)         DO_PULL=0 ;;
    --branch=*)        BRANCH="${a#--branch=}" ;;
    --remote=*)        REMOTE_URL_DEFAULT="${a#--remote=}" ;;
    -h|--help)
      cat <<HELP
hotelmedia update [گزینه‌ها]

  --reset-admin      رمز تازه برای مدیر کل (پیش‌فرض: روشن)
  --no-reset-admin   رمز مدیر را دست نزن
  --no-pull          فقط مهاجرت و سرویس‌ها؛ کد را از گیت نگیر
  --branch=main      شاخهٔ مبدأ
  --connect          اگر این نصب به گیت وصل نیست، وصلش کن (فایل‌های فقط-سرور حفظ می‌شوند)
  --force-connect    همان --connect، حتی اگر درخت کاری تغییرات ذخیره‌نشده دارد
                     (پیش از هر کاری نسخهٔ کد پشتیبان می‌شود)
HELP
      exit 0 ;;
  esac
done

[[ $EUID -eq 0 ]] || { echo "این اسکریپت با sudo اجرا می‌شود."; exit 1; }
[[ -d "$APP" ]]   || { echo "پوشهٔ برنامه پیدا نشد: $APP"; exit 1; }

c_cyan='\033[36m'; c_green='\033[32m'; c_red='\033[31m'; c_yellow='\033[33m'; c_off='\033[0m'
say()  { printf "\n${c_cyan}==> %s${c_off}\n" "$*"; }
ok()   { printf "${c_green}✓ %s${c_off}\n" "$*"; }
warn() { printf "${c_yellow}! %s${c_off}\n" "$*"; }
bad()  { printf "${c_red}✗ %s${c_off}\n" "$*"; }

# لاگ بدون رمز و بدون خروجی حساس
mkdir -p "$(dirname "$LOG")" 2>/dev/null || true
note() { printf '%s  %s\n' "$(date '+%F %T')" "$*" >> "$LOG" 2>/dev/null || true; }

php_unit() {
  local u
  u=$(systemctl list-unit-files --type=service --no-legend 2>/dev/null \
      | awk '{print $1}' | grep -E '^php[0-9]+\.[0-9]+-fpm\.service$' | sort -V | tail -1)
  echo "${u:-php8.3-fpm.service}"
}
PHP_UNIT="$(php_unit)"

# ── مالک فایل‌های برنامه ────────────────────────────────────────────
# مالک از خودِ .git خوانده می‌شود، نه پوشهٔ برنامه: git مالکیت مخزن را
# چک می‌کند و اگر با کاربر دیگری اجرا شود «dubious ownership» می‌دهد.
# هیچ‌وقت root — دلیلش در سرصفحه آمده.
OWNER="$(stat -c '%U' "$APP/.git" 2>/dev/null || stat -c '%U' "$APP" 2>/dev/null || echo www-data)"
[[ -z "$OWNER" || "$OWNER" == "root" ]] && OWNER="www-data"

as_owner() { sudo -u "$OWNER" env HOME=/var/www GIT_TERMINAL_PROMPT=0 "$@"; }
git_app()  { as_owner git -C "$APP" "$@"; }

say "وضعیت فعلی"
BEFORE="$(cat "$APP/VERSION" 2>/dev/null || echo '?')"
printf "  مسیر:   %s\n  مالک:   %s\n  نسخه:   %s\n" "$APP" "$OWNER" "$BEFORE"

# ── ۱) پشتیبان ──────────────────────────────────────────────────────
say "پشتیبان"
BK="/var/backups/hotel-media"
mkdir -p "$BK"
STAMP="$(date +%Y%m%d-%H%M%S)"
cp -a "$APP/.env" "$BK/env-$STAMP" 2>/dev/null && chmod 600 "$BK/env-$STAMP" 2>/dev/null || true
ok "‎.env → $BK/env-$STAMP"

if command -v mariadb-dump >/dev/null 2>&1 || command -v mysqldump >/dev/null 2>&1; then
  # .env با `source` خوانده نمی‌شود: مقداری با فاصله (مثل نام سازمان) یا
  # کاراکتر شل باعث خطای نحوی و توقف نصب می‌شد. هر کلید جدا خوانده می‌شود.
  env_get() { grep -m1 "^$1=" "$APP/.env" 2>/dev/null | cut -d= -f2- | tr -d '"'; }
  DBH="$(env_get DB_HOST)"; DBP="$(env_get DB_PORT)"; DBN="$(env_get DB_DATABASE)"
  DBU="$(env_get DB_USERNAME)"; DBW="$(env_get DB_PASSWORD)"
  DUMP="$BK/db-$STAMP.sql.gz"
  TMPDUMP="$(mktemp)"
  DUMPER=""
  # با `set -e` فرم `a && b` که a رد شود کل اسکریپت را می‌بندد؛ پس if.
  if command -v mariadb-dump >/dev/null 2>&1; then DUMPER="mariadb-dump"
  elif command -v mysqldump >/dev/null 2>&1; then DUMPER="mysqldump"; fi

  if MYSQL_PWD="$DBW" "$DUMPER" --single-transaction --routines --no-tablespaces \
        -h "${DBH:-127.0.0.1}" -P "${DBP:-3306}" \
        -u "${DBU:-root}" "${DBN:-signage_cms}" > "$TMPDUMP" 2>/dev/null \
     && [ -s "$TMPDUMP" ] && gzip -c "$TMPDUMP" > "$DUMP" && gzip -t "$DUMP" 2>/dev/null; then
    ok "دیتابیس → $DUMP ($(du -h "$DUMP" | cut -f1))"
  else
    rm -f "$DUMP"
    warn "پشتیبان دیتابیس گرفته نشد — ادامه می‌دهیم"
  fi
  rm -f "$TMPDUMP"
else
  warn "mariadb-dump نیست — بدون پشتیبان دیتابیس ادامه می‌دهیم"
fi
note "update start: $BEFORE (owner=$OWNER)"

# ── ۲) دریافت کد ────────────────────────────────────────────────────
if [ "$DO_PULL" -eq 1 ]; then
  say "دریافت کد از گیت"
  if [[ ! -d "$APP/.git" ]]; then
    warn "این نصب مخزن گیت نیست — مرحلهٔ دریافت رد شد"
    note "skip pull: not a git repo"
  else
    if ! git_app remote get-url origin >/dev/null 2>&1; then
      if [ "$DO_CONNECT" -eq 1 ]; then
        say "اتصال به مخزن ($REMOTE_URL_DEFAULT)"

        # چرا merge نمی‌کنیم: تاریخچهٔ این سرور از مخزن جدا افتاده و
        # --allow-unrelated-histories روی همهٔ فایل‌های مشترک تعارض
        # می‌سازد. به‌جایش «پذیرش نسخهٔ مخزن» انجام می‌دهیم:
        #   ۱) فایل‌هایی که فقط روی سرور هستند از گیت خارج می‌شوند
        #      ولی روی دیسک می‌مانند (ماژول‌های محلی، فایل‌های .bak)
        #   ۲) درخت کاری به origin/<branch> می‌رود
        #   ۳) از این پس pull --ff-only ساده کار می‌کند
        if [[ -n "$(git_app status --porcelain 2>/dev/null)" ]]; then
          if [ "$DO_FORCE_CONNECT" -eq 1 ]; then
            # این تغییرات همان فایل‌هایی هستند که با بسته‌های استقرار روی
            # دیسک نوشته‌ایم و در origin/main هم هستند؛ ولی «احتمالاً»
            # کافی نیست — یک نسخهٔ کامل کد کنار می‌گذاریم.
            CONNECT_BK="$BK/code-before-connect-$STAMP.tar.gz"
            warn "درخت کاری تغییرات دارد — با --force-connect ادامه می‌دهیم"
            echo "  پشتیبان کد: $CONNECT_BK"
            tar -czf "$CONNECT_BK" -C "$APP" \
                --exclude='./public/uploads' --exclude='./storage' --exclude='./.git' . \
              || { bad "پشتیبان کد گرفته نشد — متوقف شد"; exit 1; }
            ok "پشتیبان کد گرفته شد"
          else
            bad "درخت کاری تغییرات ذخیره‌نشده دارد — اول آن‌ها را کامیت یا برگردانید"
            git_app status --short | head -20 || true
            echo "  اگر مطمئنید این تغییرات همان کد مخزن است:  sudo hotelmedia update --force-connect"
            exit 1
          fi
        fi

        git_app remote add origin "$REMOTE_URL_DEFAULT" 2>/dev/null || true
        if ! git_app fetch --tags --prune origin; then
          bad "دریافت از مخزن ناموفق بود (شبکه یا دسترسی)"; exit 1
        fi
        git_app rev-parse --verify "origin/$BRANCH" >/dev/null 2>&1 \
          || { bad "شاخهٔ origin/$BRANCH پیدا نشد"; exit 1; }

        TMPD="$(mktemp -d)"
        git_app ls-files | sort > "$TMPD/local"
        git_app ls-tree -r --name-only "origin/$BRANCH" | sort > "$TMPD/upstream"
        comm -23 "$TMPD/local" "$TMPD/upstream" > "$TMPD/only-local"
        N_ONLY="$(wc -l < "$TMPD/only-local")"

        # چرا tar و نه `git rm --cached`: در نسخهٔ اول همین کار را با
        # rm --cached می‌کردیم؛ یک مسیر ناموجود در فهرست باعث می‌شد کل
        # فرمان شکست بخورد و بعد `checkout -f` فایل‌های فقط-سرور را پاک
        # کند (روی سرور پالاس واقع شد و ماژول‌های محلی رفتند). حالا پیش
        # از هر کاری نسخهٔ فیزیکی‌شان کنار گذاشته و بعد برگردانده می‌شود.
        if [ "$N_ONLY" -gt 0 ]; then
          warn "$N_ONLY فایل فقط روی این سرور است — پاک نمی‌شود"
          sed 's/^/    /' "$TMPD/only-local" | head -10
          if ! tar -czf "$TMPD/preserve.tar.gz" -C "$APP" --ignore-failed-read \
                 -T "$TMPD/only-local" 2>/dev/null; then
            warn "پشتیبان‌گیری از فایل‌های فقط-سرور ناقص بود — با احتیاط ادامه می‌دهیم"
          fi
          mkdir -p "$APP/.git/info"
          cat "$TMPD/only-local" >> "$APP/.git/info/exclude"
        fi

        # .env هرگز نباید از گیت بیاید یا برود
        grep -qx '.env' "$APP/.git/info/exclude" 2>/dev/null || echo '.env' >> "$APP/.git/info/exclude"

        if git_app checkout -f -B "$BRANCH" "origin/$BRANCH"; then
          ok "درخت کاری با origin/$BRANCH هم‌تراز شد"
        else
          bad "جابه‌جایی به origin/$BRANCH ناموفق بود — کد دست‌نخورده ماند"
          rm -rf "$TMPD"; exit 1
        fi

        # برگرداندن فایل‌های فقط-سرور — حتی اگر checkout آن‌ها را برداشته باشد
        if [ -s "$TMPD/preserve.tar.gz" ]; then
          if tar -xzf "$TMPD/preserve.tar.gz" -C "$APP" 2>/dev/null; then
            ok "فایل‌های فقط-سرور سر جایشان برگشتند"
          else
            bad "برگرداندن فایل‌های فقط-سرور ناموفق بود — نسخهٔ دستی: $TMPD/preserve.tar.gz"
            cp -a "$TMPD/preserve.tar.gz" "$BK/preserve-$STAMP.tar.gz" 2>/dev/null || true
            rm -rf "$TMPD"; exit 1
          fi
        fi
        rm -rf "$TMPD"
        ok "این نصب به گیت وصل شد"
      else
        warn "این نصب remote ندارد — دریافت رد شد"
        echo "  برای وصل‌کردن یک‌باره:  sudo hotelmedia update --connect"
        note "skip pull: no remote"
      fi
    else
      CUR_BRANCH="$(git_app rev-parse --abbrev-ref HEAD 2>/dev/null || echo '')"
      if ! git_app fetch --tags --prune origin; then
        bad "دریافت از مخزن ناموفق بود (شبکه یا دسترسی)"
        note "fetch failed"
        exit 1
      fi

      # بسته‌های استقرار فایل‌هایی مثل VERSION و همین اسکریپت را روی دیسک
      # می‌نویسند و همان‌ها تحت گیت‌اند. نتیجه: دقیقا وقتی نسخهٔ تازه نصب
      # شده، pull با «local changes would be overwritten» می‌میرد.
      # stash راه‌حل است نه `checkout --`: اگر اپراتور فایل دیگری را
      # دست‌کاری کرده باشد، از بین نمی‌رود و در فهرست stash می‌ماند.
      STASHED=""
      if [ -n "$(git_app status --porcelain --untracked-files=no 2>/dev/null)" ]; then
        STASH_MSG="hotelmedia-update-$(date +%Y%m%d-%H%M%S)"
        if git_app stash push -q -m "$STASH_MSG" >/dev/null 2>&1; then
          STASHED="$STASH_MSG"
          warn "تغییرات محلی موقتا در stash ذخیره شد ($STASH_MSG)"
          note "stashed: $STASH_MSG"
        else
          bad "تغییرات محلی ذخیره نشد — به‌روزرسانی متوقف شد"; exit 1
        fi
      fi

      if git_app merge-base --is-ancestor HEAD "origin/$BRANCH" 2>/dev/null; then
        if git_app merge --ff-only "origin/$BRANCH"; then
          ok "کد به‌روز شد ($CUR_BRANCH → origin/$BRANCH)"
          note "pulled origin/$BRANCH"
        else
          [ -n "$STASHED" ] && git_app stash pop >/dev/null 2>&1 || true
          bad "merge سریع ممکن نشد — کد دست‌نخورده ماند"; exit 1
        fi
      else
        [ -n "$STASHED" ] && git_app stash pop >/dev/null 2>&1 || true
        warn "شاخهٔ محلی از origin/$BRANCH جلوتر یا جدا افتاده — pull انجام نشد"
        echo "  بررسی:  sudo -u $OWNER git -C $APP log --oneline HEAD..origin/$BRANCH"
        note "skip pull: diverged"
      fi

      if [ -n "$STASHED" ]; then
        if git_app stash pop >/dev/null 2>&1; then
          ok "تغییرات محلی برگشت"
          note "stash popped"
        else
          warn "برگرداندن تغییرات محلی تعارض داشت — در stash ماند"
          echo "  فهرست:  sudo -u $OWNER git -C $APP stash list"
          note "stash pop conflicted"
        fi
      fi
    fi
  fi
else
  say "دریافت کد"; warn "با --no-pull رد شد"
fi

# ── مالکیت فایل‌های تازه ────────────────────────────────────────────
# pull با همان مالک انجام شد، ولی هر فایل تازه باید مال www-data بماند
# تا PHP-FPM بتواند بخواند و کش بنویسد. فقط پوشه‌های کد — نه uploads:
# chown روی هزاران فایل رسانه، به‌روزرسانی چنددقیقه‌ای می‌کرد.
chown -R www-data:www-data "$APP/.git" 2>/dev/null || true
for d in app config routes resources scripts deploy database storage public/assets; do
  [ -e "$APP/$d" ] && chown -R www-data:www-data "$APP/$d" 2>/dev/null || true
done
chown www-data:www-data "$APP/artisan" "$APP/VERSION" "$APP/public/index.php" 2>/dev/null || true

# ── ۳) مهاجرت دیتابیس ───────────────────────────────────────────────
say "مهاجرت دیتابیس"
if sudo -u www-data php "$APP/artisan" db:migrate; then
  ok "مهاجرت انجام شد"
  note "migrate ok"
else
  bad "مهاجرت شکست خورد — سرویس‌ها را دست نمی‌زنیم"
  note "migrate failed"
  exit 1
fi

# کش برنامه ممکن است نسخهٔ قدیمی را نگه دارد؛ بی این، VERSION تازه تا
# ری‌استارت بعدی در پنل دیده نمی‌شود.
sudo -u www-data php "$APP/artisan" cache:clear >/dev/null 2>&1 || true

# ── ۴) بازنشانی رمز مدیر کل ─────────────────────────────────────────
# این کار پیش از سرویس‌ها انجام می‌شود چون اگر رمز مدیر گم شده باشد،
# تنها راه ورود همین است و اپراتور باید پیش از هر چیز آن را ببیند.
if [ "$DO_RESET_ADMIN" -eq 1 ]; then
  say "بازنشانی رمز مدیر کل"
  if sudo -u www-data php "$APP/artisan" user:reset-password --super; then
    note "super admin password reset"
  else
    warn "مدیر کل فعالی پیدا نشد — رمزی عوض نشد"
    note "admin reset: no super_admin"
  fi
fi

# ── ۵) سرویس‌ها + بازیابی خودکار ────────────────────────────────────
say "بارگذاری سرویس‌ها"
systemctl reload "$PHP_UNIT" >/dev/null 2>&1 || systemctl restart "$PHP_UNIT" >/dev/null 2>&1 || true
systemctl reload nginx    >/dev/null 2>&1 || systemctl restart nginx    >/dev/null 2>&1 || true
systemctl restart hotel-media-ws >/dev/null 2>&1 || true

health() {
  local code
  code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 http://127.0.0.1/login 2>/dev/null || true)"
  echo "${code:-000}"
}

sleep 2
CODE="$(health)"
if [ "$CODE" = "200" ]; then
  ok "وب سالم است (HTTP 200)"
  note "health ok"
else
  bad "وب پاسخ نداد (HTTP $CODE) — بازیابی خودکار"
  for s in "$PHP_UNIT" nginx mariadb hotel-media-ws; do
    systemctl reset-failed "$s" >/dev/null 2>&1 || true
    systemctl restart "$s" >/dev/null 2>&1 || true
  done
  sleep 4
  CODE="$(health)"
  if [ "$CODE" = "200" ]; then
    ok "بازیابی شد"
    note "health recovered"
  else
    bad "هنوز پاسخ نمی‌دهد (HTTP $CODE)"
    echo "  لاگ PHP:  journalctl -u $PHP_UNIT -n 40 --no-pager"
    echo "  لاگ nginx: journalctl -u nginx -n 20 --no-pager"
    note "health failed: $CODE"
    exit 1
  fi
fi

# ── ۶) فرمان reload برای تابلوها ────────────────────────────────────
# تلویزیون‌ها نسخهٔ قدیمی پلیر را تا رفرش نگه می‌دارند؛ بدون این،
# به‌روزرسانی روی صفحه‌ها دیده نمی‌شود.
say "فرمان بارگذاری برای تابلوها"
if sudo -u www-data php "$APP/artisan" screens:refresh; then
  note "screens:refresh ok"
else
  warn "فرمان بارگذاری صف نشد"
  note "screens:refresh failed"
fi

AFTER="$(cat "$APP/VERSION" 2>/dev/null || echo '?')"
say "پایان"
printf "  نسخه: %s → %s\n" "$BEFORE" "$AFTER"
ok "به‌روزرسانی کامل شد"
note "update end: $BEFORE -> $AFTER"
