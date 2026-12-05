<?php
/**
 * فهرست پلی‌لیست‌ها.
 *
 * بازطراحی v1.6.0: کارت با پیش‌نمایش محتوا، تب تفکیک تابلو/اتاق،
 * برچسب وضعیت و حذف با دیالوگ نام‌دار.
 *
 * @var array  $playlists
 * @var string $world
 */
include VIEWS_PATH . '/partials/layout.php';

$list  = $playlists['data'] ?? $playlists ?? [];
$world = $world ?? '';
$tabs  = ['' => 'همه', 'signage' => 'تابلو', 'iptv' => 'تلویزیون اتاق'];
$num   = static fn($n) => function_exists('persianNumber') ? persianNumber((int)$n) : (string)(int)$n;
$worldMap = [
    'signage' => ['تابلو', 'is-info'],
    'iptv'    => ['اتاق', 'is-wait'],
    'any'     => ['هر دو', ''],
];
$transitions = ['fade' => 'محو', 'slide' => 'لغزش', 'zoom' => 'بزرگ‌نمایی', 'none' => 'بدون انتقال',
                'dissolve' => 'حل‌شدن', 'wipe' => 'پاک‌کردن'];
?>
<div class="hm-page-h">
  <div>
    <h1>پلی‌لیست‌ها</h1>
    <p><?= e($num(count($list))) ?> پلی‌لیست · فهرست محتوایی که روی تابلو پخش می‌شود</p>
  </div>
  <div class="acts">
    <a class="btn btn-primary" href="/admin/playlists/create"><i class="fas fa-plus"></i> پلی‌لیست جدید</a>
  </div>
</div>

<nav class="tabs" aria-label="نوع پلی‌لیست">
  <?php foreach ($tabs as $k => $label): $on = ($world === $k); ?>
  <a class="tab <?= $on ? 'active' : '' ?>" href="/admin/playlists<?= $k ? '?type=' . $k : '' ?>" <?= $on ? 'aria-current="page"' : '' ?>>
    <?= e($label) ?>
  </a>
  <?php endforeach; ?>
</nav>

<?php if (empty($list)): ?>
  <?php
  $empty = [
    'icon'  => 'fa-film',
    'title' => 'هنوز پلی‌لیستی نساخته‌اید',
    'text'  => 'پلی‌لیست فهرستی از عکس و ویدیو است که تابلو پشت سر هم پخش می‌کند. اول رسانه را در کتابخانه بگذارید، بعد اینجا پلی‌لیست بسازید.',
    'cta'   => ['href' => '/admin/playlists/create', 'label' => 'ساخت اولین پلی‌لیست'],
  ];
  include VIEWS_PATH . '/partials/ui/empty.php';
  ?>
<?php else: ?>
<div class="hm-pl-grid" style="margin-top:var(--space-4);">
  <?php foreach ($list as $p):
    $thumbs = array_slice($p['thumbs'] ?? [], 0, 4);
    $wt = $p['screen_type'] ?? 'signage';
    [$wLabel, $wCls] = $worldMap[$wt] ?? $worldMap['signage'];
    $active = (int)($p['is_active'] ?? 1) === 1;
  ?>
  <article class="hm-pl">
    <div class="hm-pl-head">
      <?php if ($thumbs): ?>
      <div class="hm-pl-thumbs" style="grid-template-columns:repeat(<?= count($thumbs) > 1 ? 2 : 1 ?>,1fr);grid-auto-rows:1fr;">
        <?php foreach ($thumbs as $th): ?>
        <img src="<?= e($th) ?>" alt="" loading="lazy" onerror="this.style.display='none'">
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <div class="hm-pl-icon"><i class="fas fa-film"></i></div>
      <?php endif; ?>
      <div style="min-width:0;flex:1;">
        <div class="hm-pl-title">
          <h3 class="s-truncate"><?= e($p['name']) ?></h3>
          <span class="hm-badge <?= $wCls ?>"><?= e($wLabel) ?></span>
          <span class="hm-badge <?= $active ? 'is-on' : 'is-off' ?>"><?= $active ? 'فعال' : 'غیرفعال' ?></span>
        </div>
        <span class="hm-pl-sub">
          <?= e($num($p['item_count'] ?? 0)) ?> رسانه
          <?php if (!empty($p['default_duration'])): ?>
          · <?= e($num($p['default_duration'])) ?> ثانیه پیش‌فرض
          <?php endif; ?>
        </span>
      </div>
    </div>

    <?php if (!empty($p['description'])): ?>
    <p class="hm-pl-desc s-clamp-2"><?= e($p['description']) ?></p>
    <?php endif; ?>

    <div class="hm-pl-tags">
      <?php if (!empty($p['transition'])): ?>
      <span class="hm-tag"><i class="fas fa-wand-magic-sparkles"></i> <?= e($transitions[$p['transition']] ?? $p['transition']) ?></span>
      <?php endif; ?>
      <?php if (!empty($p['shuffle'])): ?>
      <span class="hm-tag info"><i class="fas fa-shuffle"></i> تصادفی</span>
      <?php endif; ?>
    </div>

    <div class="hm-pl-actions">
      <a class="btn btn-primary btn-sm" href="/admin/playlists/<?= (int)$p['id'] ?>"><i class="fas fa-photo-film"></i> مدیریت رسانه‌ها</a>
      <a class="btn btn-ghost btn-sm" href="/admin/playlists/<?= (int)$p['id'] ?>/edit" aria-label="ویرایش تنظیمات"><i class="fas fa-gear"></i></a>
      <form method="POST" action="/admin/playlists/<?= (int)$p['id'] ?>/delete" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-danger btn-sm"
                data-confirm="حذف شود؟" data-confirm-name="<?= e($p['name']) ?>" data-confirm-ok="حذف"
                aria-label="حذف پلی‌لیست"><i class="fas fa-trash"></i></button>
      </form>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php include VIEWS_PATH . '/partials/layout_footer.php'; ?>
