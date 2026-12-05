<?php
use App\Core\{Auth, Lang};
use App\Modules\Core\ModuleRegistry;

if (!Auth::check() && !str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/player')) {
    App\Core\Response::redirect('/login');
}

$authUser    = Auth::user() ?? [];
/* view داخل یک تابع include می‌شود، پس این متغیر محلی بود و `global $currentPath`
   در isActive() همیشه خالی می‌دید: صفحهٔ جاری در منو هرگز هایلایت نمی‌شد. */
$currentPath = $GLOBALS['currentPath'] = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$flash       = $_SESSION['_flash'] ?? [];
unset($_SESSION['_flash']);

// ── زبان ──────────────────────────────────────────────────────────────────────
$_uiLang   = Lang::current();
$_uiDir    = Lang::dir();
$_uiFont   = Lang::font();
$_langList = Lang::all();

// ── بارگذاری ماژول‌های فعال ─────────────────────────────────────────────────
$GLOBALS['_activeModules'] = [];
try {
    ModuleRegistry::ensureTable();
    ModuleRegistry::boot(Auth::tenantId());
    $GLOBALS['_activeModules'] = ModuleRegistry::activeIds();
} catch (\Throwable $e) {}

if (!function_exists('isActive')) {
    function isActive(string $path): string {
        global $currentPath;
        return str_starts_with($currentPath, $path) ? 'active' : '';
    }
}
if (!function_exists('modOn')) {
    function modOn(string $id): bool {
        return in_array($id, $GLOBALS['_activeModules'] ?? [], true);
    }
}

/* ── جزیرهٔ قدیمی ──────────────────────────────────────────────────────────
   نماهای مهاجرت‌نکرده رنگ تیره را درون‌خطی هاردکد کرده‌اند. تا وقتی
   بازطراحی نشده‌اند، panel.css روی همین زیردرخت دوباره توکن‌های تیره را
   می‌نشاند تا پوستهٔ روشن متن سفیدشان را ناپدید نکند.
   قاعده: این فهرست فقط بزرگ می‌شود؛ هر فاز مسیر خودش را اضافه می‌کند.
   فاز ۹ فهرست و این بلوک را حذف می‌کند.
   (اسکریپت tools/ds-audit.sh تعدادش را می‌شمارد — رشدش یعنی پیشرفت.) */
$__migrated = [
    '/admin/dashboard',
    '/admin/screens',
    '/admin/screens/create',
    '/admin/screens/monitor',
    're:#^/admin/screens/\d+$#',
    '/admin/playlists',
    '/admin/schedules',
    '/admin/zones',
    '/admin/settings',
];
$__isLegacy = true;
foreach ($__migrated as $__migratedPath) {
    /* '*' یعنی کل زیردرخت؛ 're:' یعنی الگوی regex؛ بدون هیچ‌کدام فقط همان
       مسیر دقیق. صفحهٔ جزئیات دستگاه (`/admin/screens/{id}`) با regex می‌آید
       تا `/admin/screens/monitor` که هنوز بازطراحی نشده با آن قاطی نشود. */
    if (str_starts_with($__migratedPath, 're:')) {
        $__hit = (bool)preg_match(substr($__migratedPath, 3), $currentPath);
    } elseif (str_ends_with($__migratedPath, '*')) {
        $__hit = str_starts_with($currentPath, rtrim($__migratedPath, '*'));
    } else {
        $__hit = $currentPath === $__migratedPath;
    }
    if ($__hit) { $__isLegacy = false; break; }
}

include VIEWS_PATH . '/partials/head.php';
?>
<a class="skip-link" href="#main">رفتن به محتوا</a>

<div class="app-shell">
<!-- ═══ Sidebar ════════════════════════════════════════════════════════════ -->
<nav class="sidebar" id="sidebar" aria-label="منوی اصلی">

  <!-- نشان: یک بلوک واحد. قبلا دو نشان رقیب اینجا بود (کاشی نارنجی + کارت
       سما با رنگ‌های نامربوط)؛ حالا لوگوی واقعی سما نشانِ اصلی است. -->
  <div class="brand">
    <img class="brand-mark" src="/assets/img/sama-logo.svg" alt="سماع رایانه کیش">
    <div class="brand-text">
      <div class="brand-name">Hotel Media</div>
      <a class="brand-sub" href="https://kishwifi.com" target="_blank" rel="noopener">سماع رایانه کیش</a>
    </div>
    <span class="brand-ver" title="نسخهٔ برنامه · نسخهٔ رابط کاربری">v<?= e(config('app.version')) ?> · UI <?= e(dsVersion()) ?></span>
  </div>

  <?php include VIEWS_PATH . '/partials/nav.php'; ?>
</nav>

<div class="menu-backdrop" id="menu-backdrop"></div>

<!-- ═══ Topbar + Main ═══════════════════════════════════════════════════════ -->
<div class="main">
<div class="topbar">
  <div class="topbar-group">
    <button type="button" class="menu-btn" id="menu-btn" aria-label="باز کردن منو" aria-controls="sidebar" aria-expanded="false"><i class="fas fa-bars"></i></button>
    <button type="button" class="cmdp-btn" onclick="openCommandPalette()" title="جست‌وجوی سریع (Ctrl+K)">
      <i class="fas fa-magnifying-glass"></i> <span class="text-xs" style="opacity:.7">Ctrl K</span>
    </button>
    <span class="topbar-title"><?= e($title ?? __('nav.dashboard')) ?></span>
  </div>
  <div class="sp"></div>
  <div class="topbar-group">
    <!-- WS indicator — کلاسش را panel.js عوض می‌کند، رنگ درون‌خطی لازم نیست -->
    <div class="ws-indicator" id="ws-indicator-wrap" title="اتصال زندهٔ سرور">
      <span class="dot" id="ws-indicator"></span>
      <span id="ws-status">—</span>
    </div>

    <!-- Flash messages -->
    <?php if (!empty($flash)): ?>
    <?php foreach ($flash as $type => $msg): ?>
    <div id="flash-msg" class="flash-msg <?= $type === 'success' ? 'success' : 'error' ?>">
      <i class="fas fa-<?= $type === 'success' ? 'check' : 'exclamation' ?>-circle"></i>
      <?= e($msg) ?>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

    <!-- ── شعبه (هتل زنجیره‌ای) ─────────────────────────── -->
    <?php
      $_branchLocked = \App\Core\Branch::locked();
      $_branches = [];
      try { $_branches = \App\Core\Database::getInstance()->rows('SELECT id, name FROM locations WHERE tenant_id=? AND is_active=1 ORDER BY name', [\App\Core\Auth::tenantId()]); } catch (\Throwable $e) {}
      $_branchNow = \App\Core\Branch::current();
    ?>
    <?php if ($_branchLocked !== null): ?>
      <?php foreach ($_branches as $_b) if ((int)$_b['id'] === $_branchLocked): ?>
      <span class="branch-chip" title="حساب شما به این شعبه محدود است">
        <i class="fas fa-building"></i> <?= e($_b['name']) ?>
      </span>
      <?php endif; ?>
    <?php elseif (count($_branches) > 1): ?>
    <form method="POST" action="/admin/branch" style="margin:0;">
      <?= csrf_field() ?>
      <select name="location_id" onchange="this.form.submit()" title="نمایش فقط یک شعبه"
              class="branch-select<?= $_branchNow ? ' is-filtered' : '' ?>">
        <option value="0">همه‌ی شعبه‌ها</option>
        <?php foreach ($_branches as $_b): ?>
        <option value="<?= (int)$_b['id'] ?>" <?= $_branchNow === (int)$_b['id'] ? 'selected' : '' ?>><?= e($_b['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php endif; ?>

    <!-- ── تاریخ شمسی (استاندارد: تاریخ همیشه دیده شود) ── -->
    <?php if (function_exists('jalaliDate')): ?>
    <span class="date-chip" title="تاریخ امروز">
      <i class="fas fa-calendar-day"></i> <?= e(jalaliDate(null, false)) ?>
    </span>
    <?php endif; ?>

    <!-- ── تم ─────────────────────────────────────────── -->
    <button type="button" class="theme-btn" data-theme-toggle aria-label="تغییر تم">
      <i class="fas fa-moon"></i>
    </button>

    <!-- ── Language switcher ─────────────────────────── -->
    <div class="lang-wrap" id="lang-menu-wrap">
      <button type="button" class="lang-btn">
        <?= $_langList[$_uiLang]['flag'] ?? '🌐' ?>
        <span><?= $_langList[$_uiLang]['label'] ?? '' ?></span>
        <i class="fas fa-chevron-down" style="font-size:9px;"></i>
      </button>
      <div id="lang-dropdown" class="lang-menu">
        <?php foreach ($_langList as $code => $info): ?>
        <a href="/lang/<?= $code ?>" class="<?= $code === $_uiLang ? 'is-active' : '' ?>">
          <?= $info['flag'] ?> <?= $info['label'] ?>
          <?php if ($code === $_uiLang): ?><i class="fas fa-check" style="margin-inline-start:auto;"></i><?php endif; ?>
        </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- User menu -->
    <div class="user-menu">
      <div class="avatar"><?= mb_substr($authUser['name'] ?? 'A', 0, 1) ?></div>
      <div class="user-meta">
        <b><?= e($authUser['name'] ?? 'Admin') ?></b>
        <span><?= e($authUser['role'] ?? '') ?></span>
      </div>
      <a href="/logout" class="logout-btn" title="خروج از حساب">
        <i class="fas fa-right-from-bracket"></i>
      </a>
    </div>
  </div>
</div>

<!-- Main content — جزیرهٔ قدیمی در فازهای بعد کوچک می‌شود -->
<main id="main" class="hm-main" tabindex="-1"<?= $__isLegacy ? ' data-legacy-surface' : '' ?>>
