<?php
/**
 * فهرست صفحه‌ها (Signage / IPTV / Monitor 3D) با گروه‌ها.
 *
 * بازطراحی v1.6.0: سرصفحهٔ یک‌دکمه‌ای، KPI، تب رسمی، فیلتر چیپی و
 * کارت دستگاه با حالت آفلاینِ صریح. داده‌ها و مسیرها همان قبلی‌اند.
 *
 * @var array $screens
 * @var array $groups
 */

// ─── داده‌ها ───────────────────────────────────────────────────
$tab     = $_GET['tab'] ?? 'signage';
$tab     = in_array($tab, ['signage', 'iptv', 'monitor_3d']) ? $tab : 'signage';
$screens = array_values(array_filter(is_array($screens ?? []) ? $screens : [], 'is_array'));
$groups  = is_array($groups ?? []) ? $groups : [];

$filtered = array_values(array_filter(
    $screens,
    fn($s) => ($s['screen_type'] ?? 'signage') === $tab
));

/* فیلتر محل (Zone) — سمت مرورگر روی همان دادهٔ آمده. */
$venueList = [];
foreach ($filtered as $s) {
    $vn = trim((string)($s['venue_name'] ?? ''));
    if ($vn !== '' && !in_array($vn, $venueList, true)) $venueList[] = $vn;
}
sort($venueList);

$venueSel = trim((string)($_GET['venue'] ?? ''));
if ($venueSel !== '') {
    $filtered = array_values(array_filter($filtered, function ($s) use ($venueSel) {
        return $venueSel === '__none__'
            ? trim((string)($s['venue_name'] ?? '')) === ''
            : trim((string)($s['venue_name'] ?? '')) === $venueSel;
    }));
}

$tabGroups = array_values(array_filter($groups, fn($g) => ($g['type'] ?? 'signage') === $tab));

$cntOnline  = count(array_filter($filtered, fn($s) => (int)($s['is_online'] ?? 0) === 1));
$cntOffline = count(array_filter($filtered, fn($s) => (int)($s['is_online'] ?? 0) === 0 && ($s['status'] ?? '') === 'active'));
$cntPending = count(array_filter($filtered, fn($s) => ($s['status'] ?? '') === 'pending'));

$allSig = count(array_filter($screens, fn($s) => ($s['screen_type'] ?? 'signage') === 'signage'));
$allIpt = count(array_filter($screens, fn($s) => ($s['screen_type'] ?? 'signage') === 'iptv'));
$all3d  = count(array_filter($screens, fn($s) => ($s['screen_type'] ?? 'signage') === 'monitor_3d'));

$num = static fn($n) => function_exists('persianNumber') ? persianNumber((int)$n) : (string)(int)$n;

// ─── کارت دستگاه ───────────────────────────────────────────────
function renderScreenCard(array $s, string $tab): void {
    $online = (int)($s['is_online'] ?? 0) === 1;
    $active = ($s['status'] ?? '') === 'active';
    $stKey  = $online ? 'online' : ($active ? 'offline' : 'wait');
    $stCls  = $online ? 'is-on' : ($active ? 'is-off' : 'is-wait');
    $stLbl  = $online ? 'آنلاین' : ($active ? 'آفلاین' : 'در انتظار');
    $live   = $online ? 'LIVE' : ($active ? 'بدون سیگنال' : 'در انتظار');

    $id   = (int)($s['id'] ?? 0);
    $name = e($s['name'] ?? '');
    $code = e($s['code'] ?? '');
    $loc  = e($s['location_name'] ?? '');
    $raw  = htmlspecialchars(($s['name'] ?? '') . ' ' . ($s['code'] ?? '') . ' ' . ($s['location_name'] ?? ''), ENT_QUOTES);

    $num  = static fn($n) => function_exists('persianNumber') ? persianNumber((int)$n) : (string)(int)$n;

    /* محل در هتل (Zone) — صفحهٔ بی‌محل از انتشار روی Zone جا می‌ماند. */
    $venue = trim((string)($s['venue_name'] ?? ''));
    if ($tab === 'iptv') {
        $venueTag = '';
    } elseif ($venue !== '') {
        $venueTag = '<span class="hm-tag info"><i class="fas fa-location-dot"></i> ' . e($venue) . '</span>';
    } else {
        $venueTag = '<span class="hm-tag warn" title="بدون محل — انتشار روی Zone به این صفحه نمی‌رسد"><i class="fas fa-location-dot"></i> بی‌محل</span>';
    }

    /* ردیف پلی‌لیست / اتاق: نبودش هشدار است، نه خط خالی. */
    if ($tab === 'iptv') {
        $room = trim((string)($s['room_number'] ?? ''));
        $plTag = $room === ''
            ? '<span class="hm-tag warn"><i class="fas fa-triangle-exclamation"></i> به اتاقی وصل نیست</span>'
            : '<span class="hm-tag"><i class="fas fa-door-open"></i> اتاق ' . e($room) . '</span>';
    } else {
        $plName  = trim((string)($s['playlist_name'] ?? ''));
        $plCount = (int)($s['playlist_items'] ?? 0);
        $curItem = $s['current_item'];
        if ($plName === '') {
            $plTag = '<span class="hm-tag warn"><i class="fas fa-triangle-exclamation"></i> پلی‌لیست ندارد</span>';
        } else {
            $pos = ($curItem !== null && $plCount > 0)
                ? ' · آیتم ' . $num((int)$curItem + 1) . ' از ' . $num($plCount)
                : ($plCount > 0 ? ' · ' . $num($plCount) . ' آیتم' : '');
            $plTag = '<span class="hm-tag" title="' . e($plName) . '"><i class="fas fa-list"></i> ' . e($plName) . $pos . '</span>';
        }
    }

    $secs = $s['seconds_ago'];
    if ($secs === null) {
        $seen = 'هیچ‌وقت وصل نشده';
    } elseif ((int)$secs < 120) {
        $seen = 'همین الان';
    } elseif ((int)$secs < 3600) {
        $seen = $num(floor((int)$secs / 60)) . ' دقیقه پیش';
    } elseif ((int)$secs < 86400) {
        $seen = $num(floor((int)$secs / 3600)) . ' ساعت پیش';
    } else {
        $seen = $num(floor((int)$secs / 86400)) . ' روز پیش';
    }

    $plat = (string)($s['platform'] ?? '');
    $platLbl = ['orsay' => 'Orsay', 'tizen' => 'Tizen', 'webos' => 'webOS',
                'android' => 'Android', 'windows' => 'Windows', 'rpi' => 'Raspberry Pi',
                'browser' => 'مرورگر'][$plat] ?? '';
    $platTag = $platLbl !== '' ? '<span class="hm-tag">' . e($platLbl) . '</span>' : '';
    $ico = $online ? ($tab === 'iptv' ? 'fa-satellite-dish' : 'fa-play-circle') : 'fa-moon';
    ?>
<article class="hm-dev<?= $online ? '' : ' is-off' ?>" data-scr data-st="<?= $stKey ?>" data-s="<?= $raw ?>">
  <a class="hm-dev-thumb" href="/player/<?= $code ?>" target="_blank" rel="noopener" aria-label="پیش‌نمایش <?= $name ?>">
    <i class="fas <?= $ico ?>"></i>
    <span class="hm-dev-live"><?= e($live) ?></span>
  </a>
  <div class="hm-dev-body">
    <h4 class="s-truncate"><?= $name ?></h4>
    <div class="hm-dev-meta">
      <code dir="ltr"><?= $code ?></code>
      <span class="s-truncate"><?= $loc ?></span>
    </div>
    <div class="hm-dev-tags">
      <span class="hm-badge <?= $stCls ?>"><?= e($stLbl) ?></span>
      <?= $venueTag ?>
      <?= $plTag ?>
    </div>
    <div class="hm-dev-foot">
      <span><i class="fas fa-clock"></i> <?= e($seen) ?></span>
      <?= $platTag ?>
    </div>
    <div class="hm-dev-actions">
      <a class="btn btn-ghost btn-sm" href="/admin/screens/<?= $id ?>"><i class="fas fa-gear"></i> مدیریت</a>
      <a class="btn btn-ghost btn-sm" href="/player/<?= $code ?>" target="_blank" rel="noopener" aria-label="پخش"><i class="fas fa-play"></i></a>
    </div>
  </div>
</article>
    <?php
}

include VIEWS_PATH . '/partials/layout.php';
?>
<div class="hm-page-h">
  <div>
    <h1>صفحه‌ها و نمایشگرها</h1>
    <p><?= e($num(count($filtered))) ?> دستگاه در این بخش · <?= e($num($cntOnline)) ?> آنلاین</p>
  </div>
  <div class="acts">
    <a class="btn btn-secondary" href="/admin/screens/monitor"><i class="fas fa-display"></i> مانیتورینگ</a>
    <button type="button" class="btn btn-secondary" data-modal-open="#groupModal"><i class="fas fa-folder"></i> گروه‌ها</button>
    <a class="btn btn-primary" href="/admin/screens/create?type=<?= e($tab) ?>"><i class="fas fa-plus"></i> صفحهٔ جدید</a>
  </div>
</div>

<div class="hm-kpis">
  <?php
  $kpi = ['label' => 'کل', 'value' => count($filtered), 'hint' => 'در این بخش'];
  include VIEWS_PATH . '/partials/ui/kpi.php';
  $kpi = ['label' => 'آنلاین', 'value' => $cntOnline, 'tone' => 'up', 'hint' => 'ضربان زیر ۲ دقیقه'];
  include VIEWS_PATH . '/partials/ui/kpi.php';
  $kpi = ['label' => 'آفلاین', 'value' => $cntOffline, 'tone' => $cntOffline > 0 ? 'down' : null, 'hint' => $cntOffline > 0 ? 'نیاز به بررسی' : 'همه وصل‌اند'];
  include VIEWS_PATH . '/partials/ui/kpi.php';
  $kpi = ['label' => 'در انتظار', 'value' => $cntPending, 'hint' => 'فعال‌سازی نشده'];
  include VIEWS_PATH . '/partials/ui/kpi.php';
  ?>
</div>

<nav class="tabs" aria-label="نوع صفحه">
  <a class="tab <?= $tab === 'signage' ? 'active' : '' ?>" href="?tab=signage" <?= $tab === 'signage' ? 'aria-current="page"' : '' ?>>
    <i class="fas fa-tv"></i> Signage <span class="hm-tag"><?= e($num($allSig)) ?></span>
  </a>
  <a class="tab <?= $tab === 'iptv' ? 'active' : '' ?>" href="?tab=iptv" <?= $tab === 'iptv' ? 'aria-current="page"' : '' ?>>
    <i class="fas fa-satellite-dish"></i> IPTV <span class="hm-tag"><?= e($num($allIpt)) ?></span>
  </a>
  <a class="tab <?= $tab === 'monitor_3d' ? 'active' : '' ?>" href="?tab=monitor_3d" <?= $tab === 'monitor_3d' ? 'aria-current="page"' : '' ?>>
    <i class="fas fa-cube"></i> Monitor 3D <span class="hm-tag"><?= e($num($all3d)) ?></span>
  </a>
</nav>

<div class="hm-toolbar" style="margin-top:var(--space-4);">
  <input id="scr-q" type="search" class="input grow" placeholder="جست‌وجوی نام، کد یا محل…" aria-label="جست‌وجوی صفحه">
  <?php if (!empty($venueList) || $venueSel !== ''): ?>
  <select class="select" aria-label="فیلتر محل"
          onchange="location.href='/admin/screens?tab=<?= e($tab) ?>' + (this.value ? '&venue=' + encodeURIComponent(this.value) : '')">
    <option value="">همه‌ی محل‌ها</option>
    <?php foreach ($venueList as $vn): ?>
    <option value="<?= e($vn) ?>" <?= $venueSel === $vn ? 'selected' : '' ?>><?= e($vn) ?></option>
    <?php endforeach; ?>
    <option value="__none__" <?= $venueSel === '__none__' ? 'selected' : '' ?>>— بی‌محل —</option>
  </select>
  <?php endif; ?>
  <button type="button" class="chip active" data-scr-chip="" aria-pressed="true">همه</button>
  <button type="button" class="chip" data-scr-chip="offline" aria-pressed="false">فقط آفلاین</button>
  <button type="button" class="chip" data-scr-chip="wait" aria-pressed="false">در انتظار</button>
  <span id="scr-count" class="text-xs" style="color:var(--text-muted);"></span>
</div>

<?php if (empty($filtered)): ?>
  <?php
  $empty = [
    'icon'  => $tab === 'iptv' ? 'fa-satellite-dish' : 'fa-tv',
    'title' => $tab === 'iptv' ? 'هیچ تلویزیون IPTV ثبت نشده' : 'هیچ نمایشگری ثبت نشده',
    'text'  => 'اولین دستگاه را ثبت کنید تا اینجا وضعیتش را ببینید.',
    'cta'   => ['href' => '/admin/screens/create?type=' . $tab, 'label' => 'افزودن صفحه'],
  ];
  include VIEWS_PATH . '/partials/ui/empty.php';
  ?>
<?php endif; ?>

<?php foreach ($tabGroups as $group):
  $gid = (int)$group['id'];
  $groupScreens = array_values(array_filter($filtered, fn($s) => (int)($s['group_id'] ?? 0) === $gid));
?>
<section class="hm-panel" style="margin-bottom:var(--space-4);" aria-labelledby="grp-<?= $gid ?>">
  <div class="hm-panel-h">
    <span style="width:12px;height:12px;border-radius:3px;background:<?= e($group['color'] ?? '#4B5F97') ?>;"></span>
    <span id="grp-<?= $gid ?>"><?= e($group['name'] ?? '') ?></span>
    <span class="hm-tag"><?= e($num(count($groupScreens))) ?> صفحه</span>
    <form method="POST" action="/admin/screens/groups/<?= $gid ?>/theme" style="margin-inline-start:auto;">
      <?= csrf_field() ?>
      <?php $gt = (string)($group['theme'] ?? ''); $opts = ($group['type'] ?? 'signage') === 'iptv'
          ? ['' => 'تم: پیش‌فرض', 'classic' => 'کلاسیک', 'hero' => 'هیرو', 'sidebar' => 'ستونی', 'luxe' => 'لوکس']
          : ['' => 'تم: پیش‌فرض', 'classic' => 'کلاسیک', 'light' => 'روشن', 'luxe' => 'لوکس', 'bold' => 'پررنگ']; ?>
      <select name="theme" onchange="this.form.submit()" class="select" aria-label="تم گروه">
        <?php foreach ($opts as $k => $v): ?><option value="<?= e($k) ?>"<?= $gt === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select>
    </form>
    <form method="POST" action="/admin/screens/groups/<?= $gid ?>/delete" style="margin:0;">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-ghost btn-sm"
              data-confirm="حذف شود؟" data-confirm-name="<?= e($group['name'] ?? '') ?>" data-confirm-ok="حذف"
              aria-label="حذف گروه"><i class="fas fa-trash"></i></button>
    </form>
  </div>
  <?php if (!empty($groupScreens)): ?>
  <div class="hm-dev-grid">
    <?php foreach ($groupScreens as $s): renderScreenCard($s, $tab); endforeach; ?>
  </div>
  <?php else: ?>
  <p class="text-sm" style="color:var(--text-muted);">هنوز صفحه‌ای در این گروه نیست — از صفحهٔ مدیریت هر دستگاه، گروهش را تنظیم کنید.</p>
  <?php endif; ?>
</section>
<?php endforeach; ?>

<?php
$ungrouped = array_values(array_filter($filtered, fn($s) => empty($s['group_id'])));
if (!empty($ungrouped)):
?>
<section class="hm-panel" style="margin-bottom:var(--space-4);">
  <div class="hm-panel-h">
    <span style="width:12px;height:12px;border-radius:3px;background:var(--gray-400);"></span>
    <span>بدون گروه</span>
    <span class="hm-tag"><?= e($num(count($ungrouped))) ?> صفحه</span>
  </div>
  <div class="hm-dev-grid">
    <?php foreach ($ungrouped as $s): renderScreenCard($s, $tab); endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- ─── مدیریت گروه‌ها ─────────────────────────────────────── -->
<div id="groupModal" class="modal-overlay hidden" data-modal="groupModal" role="dialog" aria-modal="true" aria-labelledby="groupModalTitle">
  <div class="modal" style="max-width:520px;">
    <div class="modal-head">
      <h3 id="groupModalTitle"><i class="fas fa-folder"></i> مدیریت گروه‌ها</h3>
      <button type="button" class="btn btn-ghost btn-sm" data-modal-close aria-label="بستن">&times;</button>
    </div>

    <?php if (!empty($groups)): ?>
    <div style="margin-bottom:var(--space-4);border:1px solid var(--border);border-radius:var(--radius-md);overflow:hidden;">
      <?php foreach ($groups as $g): ?>
      <div class="hm-list-row" style="padding:var(--space-2) var(--space-3);">
        <span style="width:14px;height:14px;border-radius:3px;background:<?= e($g['color'] ?? '#4B5F97') ?>;"></span>
        <span style="flex:1;color:var(--text-strong);"><?= e($g['name'] ?? '') ?></span>
        <span class="hm-badge <?= ($g['type'] ?? '') === 'iptv' ? 'is-info' : 'is-on' ?>"><?= ($g['type'] ?? '') === 'iptv' ? 'IPTV' : 'Signage' ?></span>
        <form method="POST" action="/admin/screens/groups/<?= (int)$g['id'] ?>/delete" style="margin:0;">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ghost btn-sm"
                  data-confirm="حذف شود؟" data-confirm-name="<?= e($g['name'] ?? '') ?>" data-confirm-ok="حذف"
                  aria-label="حذف گروه"><i class="fas fa-trash"></i></button>
        </form>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <p class="text-sm" style="color:var(--text-muted);margin-bottom:var(--space-4);">هنوز گروهی تعریف نشده.</p>
    <?php endif; ?>

    <form method="POST" action="/admin/screens/groups" style="display:flex;flex-direction:column;gap:var(--space-3);">
      <?= csrf_field() ?>
      <div class="field">
        <label class="label" for="grp-name">نام گروه <span class="req">*</span></label>
        <input type="text" id="grp-name" name="name" class="input" required placeholder="مثال: لابی طبقه اول">
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-3);">
        <div class="field">
          <label class="label" for="grp-type">نوع</label>
          <select name="type" id="grp-type" class="select">
            <option value="signage" <?= $tab === 'signage' ? 'selected' : '' ?>>Signage</option>
            <option value="iptv" <?= $tab === 'iptv' ? 'selected' : '' ?>>IPTV</option>
          </select>
        </div>
        <div class="field">
          <label class="label" for="grp-color">رنگ</label>
          <input type="color" id="grp-color" name="color" class="input" value="#4B5F97" style="padding:4px;cursor:pointer;">
        </div>
      </div>
      <button type="submit" class="btn btn-primary"><i class="fas fa-plus"></i> افزودن گروه</button>
    </form>
  </div>
</div>

<script>
(function () {
  var q = document.getElementById('scr-q'), cnt = document.getElementById('scr-count');
  if (!q) return;
  var chip = '';
  function fa(v) { return String(v).replace(/[0-9]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); }
  function norm(s) { return String(s).toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک'); }
  function apply() {
    var t = norm(q.value.trim()), shown = 0, all = 0;
    document.querySelectorAll('[data-scr]').forEach(function (el) {
      all++;
      var ok = (!chip || el.dataset.st === chip) && (!t || norm(el.dataset.s).indexOf(t) >= 0);
      el.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    cnt.textContent = (t || chip) ? fa(shown) + ' از ' + fa(all) : '';
  }
  q.addEventListener('input', apply);
  document.querySelectorAll('[data-scr-chip]').forEach(function (b) {
    b.addEventListener('click', function () {
      chip = b.dataset.scrChip;
      document.querySelectorAll('[data-scr-chip]').forEach(function (x) {
        var on = x === b;
        x.setAttribute('aria-pressed', on ? 'true' : 'false');
        x.classList.toggle('active', on);
      });
      apply();
    });
  });
})();
</script>

<?php include VIEWS_PATH . '/partials/layout_footer.php'; ?>
