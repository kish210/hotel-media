<?php
/**
 * ساخت صفحهٔ نمایش.
 *
 * بازطراحی v1.6.0: فرم تک‌ستونه با بخش‌های مشروط (IPTV / In-Flight / 3D)
 * که با data-when-type نمایش داده می‌شوند، بدون استایل درون‌خطی.
 *
 * @var array $locations
 * @var array $groups
 * @var array $iptvMenus
 */
$title = $title ?? 'صفحه جدید';
include VIEWS_PATH . '/partials/layout.php';

$type = (string)($_GET['type'] ?? 'signage');
$types = [
    'signage'    => ['تابلو — محتوای دیجیتال', 'fa-tv'],
    'iptv'       => ['IPTV — کانال زنده', 'fa-satellite-dish'],
    'inflight'   => ['In-Flight — داخل هواپیما', 'fa-plane'],
    'monitor_3d' => ['Monitor 3D — نمایشگر سه‌بعدی', 'fa-cube'],
];
if (!isset($types[$type])) $type = 'signage';

/* پروازها برای بخش In-Flight — فقط وقتی لازم است خوانده می‌شوند. */
$flights = [];
if ($type === 'inflight') {
    try {
        $flights = \App\Core\Database::getInstance()->rows(
            "SELECT id, flight_number, airline_name, origin_iata, dest_iata
               FROM inflight_flights WHERE tenant_id=? AND is_active=1 ORDER BY flight_number",
            [\App\Core\Auth::tenantId()]
        ) ?: [];
    } catch (\Throwable) {}
}
?>
<div class="hm-page-h">
  <div>
    <h1>صفحهٔ نمایش جدید</h1>
    <p>پس از ساخت، کد فعال‌سازی نمایش داده می‌شود و دستگاه با آن به سرور وصل می‌شود.</p>
  </div>
  <div class="acts">
    <a class="btn btn-ghost" href="/admin/screens"><i class="fas fa-arrow-right"></i> بازگشت</a>
  </div>
</div>

<div class="hm-panel">
  <form method="POST" action="/admin/screens" class="hm-form">
    <?= csrf_field() ?>

    <div class="field">
      <label class="label" for="sc-name">نام صفحه <span class="req">*</span></label>
      <input type="text" id="sc-name" name="name" class="input" required
             placeholder="مثلاً: تابلوی ورودی ساختمان" autofocus>
    </div>

    <div class="field">
      <label class="label" for="sc-desc">توضیحات</label>
      <input type="text" id="sc-desc" name="description" class="input" placeholder="اختیاری">
    </div>

    <div class="hm-grid-2">
      <div class="field">
        <label class="label" for="sc-type">نوع صفحه</label>
        <select name="screen_type" id="sc-type" class="select" data-type-switch>
          <?php foreach ($types as $k => [$label, $icon]): ?>
          <option value="<?= e($k) ?>" <?= $k === $type ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="label" for="sc-loc">موقعیت</label>
        <select name="location_id" id="sc-loc" class="select">
          <option value="">— بدون موقعیت —</option>
          <?php foreach ($locations ?? [] as $loc): ?>
          <option value="<?= (int)$loc['id'] ?>"><?= e($loc['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="hm-grid-2">
      <div class="field">
        <label class="label" for="sc-orient">جهت نمایش</label>
        <select name="orientation" id="sc-orient" class="select">
          <option value="landscape">افقی (Landscape)</option>
          <option value="portrait">عمودی (Portrait)</option>
        </select>
      </div>
      <div class="field">
        <label class="label" for="sc-res">رزولوشن</label>
        <select name="resolution" id="sc-res" class="select">
          <option value="1920x1080">1920×1080 (Full HD)</option>
          <option value="3840x2160">3840×2160 (4K)</option>
          <option value="1280x720">1280×720 (HD)</option>
          <option value="1080x1920">1080×1920 (Portrait FHD)</option>
        </select>
      </div>
    </div>

    <!-- ── IPTV ─────────────────────────────────────────────────── -->
    <div class="hm-section" data-when-type="iptv">
      <div class="hm-section-h"><i class="fas fa-satellite-dish"></i> تنظیمات IPTV</div>
      <div class="hm-grid-2">
        <div class="field">
          <label class="label" for="sc-group">گروه IPTV</label>
          <select name="group_id" id="sc-group" class="select">
            <option value="">— بدون گروه —</option>
            <?php foreach ($groups ?? [] as $g): if (($g['type'] ?? '') !== 'iptv') continue; ?>
            <option value="<?= (int)$g['id'] ?>"><?= e($g['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="hint"><a href="/admin/iptv/screen-groups" target="_blank">مدیریت گروه‌ها</a></div>
        </div>
        <div class="field">
          <label class="label" for="sc-menu">منوی IPTV</label>
          <select name="iptv_menu_id" id="sc-menu" class="select">
            <option value="">— بدون منو (بعداً انتخاب کنید) —</option>
            <?php foreach ($iptvMenus ?? [] as $menu): ?>
            <option value="<?= (int)$menu['id'] ?>"><?= e($menu['name']) ?><?= !empty($menu['group_name']) ? ' (' . e($menu['group_name']) . ')' : '' ?></option>
            <?php endforeach; ?>
          </select>
          <div class="hint"><a href="/admin/iptv/menus" target="_blank">مدیریت منوها</a></div>
        </div>
      </div>
    </div>

    <!-- ── In-Flight ────────────────────────────────────────────── -->
    <div class="hm-section" data-when-type="inflight">
      <div class="hm-section-h"><i class="fas fa-plane"></i> پرواز In-Flight</div>
      <div class="field">
        <label class="label" for="sc-flight">انتخاب پرواز</label>
        <select name="inflight_flight_id" id="sc-flight" class="select">
          <option value="">— بدون پرواز —</option>
          <?php foreach ($flights as $fl): ?>
          <option value="<?= (int)$fl['id'] ?>">
            <?= e($fl['flight_number']) ?><?= $fl['origin_iata'] ? ' (' . e($fl['origin_iata']) . ' → ' . e($fl['dest_iata'] ?? '?') . ')' : '' ?>
          </option>
          <?php endforeach; ?>
        </select>
        <div class="hint">اختیاری — بعد از ساخت هم قابل تغییر است.</div>
      </div>
    </div>

    <!-- ── Monitor 3D ───────────────────────────────────────────── -->
    <div class="hm-section" data-when-type="monitor_3d">
      <div class="hm-section-h"><i class="fas fa-cube"></i> مانیتور سه‌بعدی</div>
      <p class="hint">
        پس از ایجاد صفحه، از منوی «مانیتورهای ۳D» در نوار کناری، تنظیمات عمق،
        فرمت و جلوه‌های بصری را اعمال کنید.
      </p>
    </div>

    <div class="hm-form-actions">
      <a class="btn btn-ghost" href="/admin/screens">لغو</a>
      <button type="submit" class="btn btn-primary"><i class="fas fa-plus"></i> ایجاد صفحه</button>
    </div>
  </form>
</div>

<script>
(function () {
  'use strict';
  var sel = document.querySelector('[data-type-switch]');
  if (!sel) return;
  function apply() {
    var v = sel.value;
    document.querySelectorAll('[data-when-type]').forEach(function (el) {
      el.hidden = el.getAttribute('data-when-type') !== v;
    });
  }
  sel.addEventListener('change', apply);
  apply();
})();
</script>

<?php include VIEWS_PATH . '/partials/layout_footer.php'; ?>
