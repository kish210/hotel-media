<?php
$title = 'داشبورد';
include VIEWS_PATH . '/partials/layout.php';
include VIEWS_PATH . '/partials/tv_health.php'; /* فقط برای نقش فنی (داخل خود partial) */

$total    = (int)($stats['total'] ?? 0);
$online   = (int)($stats['online'] ?? 0);
$offline  = (int)($stats['offline'] ?? 0);
$media    = (int)($stats['media'] ?? 0);
$notifCount = is_array($notifications ?? null) ? count($notifications) : 0;

$usedPct = $storage_limit > 0 ? round($storage_used / $storage_limit * 100, 1) : 0;
$barTone = $usedPct > 90 ? ' is-bad' : ($usedPct > 70 ? ' is-warn' : '');

/* «نیاز به توجه»: فقط چیزهایی که واقعاً اقدام لازم دارند. */
$attention = [];
if ($offline > 0) {
    $attention[] = ['tone' => 'warn', 'icon' => 'fa-tv', 'title' => persianNumber($offline) . ' صفحه آفلاین',
                    'text' => 'بیش از ده دقیقه بی‌خبر', 'href' => '/admin/screens?status=offline', 'label' => 'بررسی'];
}
if ($usedPct > 80) {
    $attention[] = ['tone' => 'warn', 'icon' => 'fa-hard-drive', 'title' => 'فضای ذخیره‌سازی ' . persianNumber((int)$usedPct) . '٪ پر است',
                    'text' => 'رسانه‌های قدیمی را پاک کنید', 'href' => '/admin/media', 'label' => 'رسانه‌ها'];
}
if ($notifCount > 0) {
    $attention[] = ['tone' => 'info', 'icon' => 'fa-bell', 'title' => persianNumber($notifCount) . ' اعلان خوانده‌نشده',
                    'text' => 'از زمان آخرین بازدید', 'href' => '/admin/notifications', 'label' => 'دیدن'];
}
if ($offline === 0 && $usedPct <= 80) {
    $attention[] = ['tone' => 'ok', 'icon' => 'fa-circle-check', 'title' => 'همه‌چیز مرتب است',
                    'text' => 'صفحه‌ای آفلاین نیست و فضا کافی است'];
}
?>
<div class="hm-page-h">
  <div>
    <h1>داشبورد</h1>
    <p>وضعیت لحظه‌ای صفحه‌ها، محتوا و فضای ذخیره‌سازی</p>
  </div>
  <div class="acts">
    <a class="btn btn-secondary" href="/admin/media"><i class="fas fa-folder-open"></i> کتابخانهٔ رسانه</a>
    <a class="btn btn-primary" href="/admin/screens/create"><i class="fas fa-plus"></i> افزودن صفحه</a>
  </div>
</div>

<div class="hm-kpis">
  <?php
  $kpi = ['label' => 'کل صفحه‌ها', 'value' => $total, 'hint' => 'ثبت‌شده در سامانه'];
  include VIEWS_PATH . '/partials/ui/kpi.php';
  $kpi = ['label' => 'آنلاین', 'value' => $online, 'hint' => $total > 0 ? persianNumber((int)round($online / $total * 100)) . '٪ در دسترس' : null, 'tone' => 'up'];
  include VIEWS_PATH . '/partials/ui/kpi.php';
  $kpi = ['label' => 'آفلاین', 'value' => $offline, 'hint' => $offline > 0 ? 'نیاز به بررسی' : 'همه وصل‌اند', 'tone' => $offline > 0 ? 'down' : null];
  include VIEWS_PATH . '/partials/ui/kpi.php';
  $kpi = ['label' => 'رسانه‌ها', 'value' => $media, 'hint' => formatBytes($storage_used) . ' از ' . formatBytes($storage_limit)];
  include VIEWS_PATH . '/partials/ui/kpi.php';
  ?>
</div>

<div class="hm-cols c-1-1" style="margin-bottom:var(--space-4);">
  <!-- نیاز به توجه -->
  <section class="hm-panel">
    <div class="hm-panel-h"><i class="fas fa-triangle-exclamation"></i> نیاز به توجه</div>
    <?php foreach ($attention as $a): ?>
    <div class="hm-list-row">
      <span class="hm-ic <?= e($a['tone']) ?>"><i class="fas <?= e($a['icon']) ?>"></i></span>
      <div class="t">
        <b><?= e($a['title']) ?></b>
        <span><?= e($a['text']) ?></span>
      </div>
      <?php if (!empty($a['href'])): ?>
      <a class="btn btn-ghost btn-sm" href="<?= e($a['href']) ?>"><?= e($a['label']) ?></a>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </section>

  <!-- فضای ذخیره‌سازی -->
  <section class="hm-panel">
    <div class="hm-panel-h">
      <i class="fas fa-hard-drive"></i> فضای ذخیره‌سازی
      <span class="more hm-num"><?= e(formatBytes($storage_used)) ?> از <?= e(formatBytes($storage_limit)) ?></span>
    </div>
    <div class="hm-bar<?= $barTone ?>"><i style="width:<?= (float)$usedPct ?>%"></i></div>
    <p class="text-sm" style="color:var(--text-muted);margin-top:var(--space-2);">
      <?= e(persianNumber((int)$usedPct)) ?>٪ استفاده شده
    </p>
  </section>
</div>

<div class="hm-cols c-1-1">
  <!-- صفحه‌های آنلاین -->
  <section class="hm-panel">
    <div class="hm-panel-h">
      <i class="fas fa-satellite-dish"></i> صفحه‌های آنلاین
      <a class="more" href="/admin/screens">همهٔ صفحه‌ها ←</a>
    </div>
    <?php if (empty($online_screens)): ?>
      <?php
      $empty = [
        'icon'  => 'fa-tv',
        'title' => 'هیچ صفحه‌ای آنلاین نیست',
        'text'  => 'اگر تازه نصب کرده‌اید، از «افزودن صفحه» شروع کنید.',
        'cta'   => ['href' => '/admin/screens/create', 'label' => 'افزودن صفحه'],
      ];
      include VIEWS_PATH . '/partials/ui/empty.php';
      ?>
    <?php else: ?>
      <?php foreach ($online_screens as $s): ?>
      <div class="hm-list-row">
        <span class="hm-ic ok"><i class="fas fa-tv"></i></span>
        <div class="t">
          <b><?= e($s['name'] ?? '') ?></b>
          <span class="hm-num" dir="ltr"><?= e($s['code'] ?? '') ?></span>
        </div>
        <span class="text-xs" style="color:var(--text-muted);"><?= e(faNum(timeAgo($s['last_seen_at'] ?? date('Y-m-d H:i:s')))) ?></span>
      </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>

  <!-- فعالیت اخیر -->
  <section class="hm-panel">
    <div class="hm-panel-h"><i class="fas fa-clock-rotate-left"></i> فعالیت اخیر</div>
    <?php if (empty($recent_logs)): ?>
      <?php
      $empty = ['icon' => 'fa-list', 'title' => 'فعالیتی ثبت نشده', 'text' => 'تغییرها و فرمان‌ها اینجا ثبت می‌شوند.'];
      include VIEWS_PATH . '/partials/ui/empty.php';
      ?>
    <?php else: ?>
      <?php foreach ($recent_logs as $log): ?>
      <div class="hm-list-row">
        <span class="hm-ic info"><i class="fas fa-bolt"></i></span>
        <div class="t">
          <b><?= e($log['action'] ?? '') ?></b>
          <span><?= e($log['user_name'] ?? 'سیستم') ?> · <?= e(faNum(timeAgo($log['created_at'] ?? ''))) ?></span>
        </div>
      </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>
</div>

<?php include VIEWS_PATH . '/partials/layout_footer.php'; ?>
