<?php
/**
 * محل‌های هتل (Zone).
 *
 * بازطراحی v1.6.0: کارت توکن‌محور، اعداد فارسی، مودال با تلهٔ فوکوس،
 * حذف با دیالوگ نام‌دار و toast به‌جای alert. منطق API دست‌نخورده است.
 *
 * @var array $zones
 * @var array $unassigned
 * @var array $playlists
 * @var array $kinds
 */
$title = $title ?? 'محل‌ها و Zone';
include VIEWS_PATH . '/partials/layout.php';

$num = static fn($n) => function_exists('persianNumber') ? persianNumber((int)$n) : (string)(int)$n;
$online = 0;
foreach ($zones as $z) { $online += (int)($z['online_count'] ?? 0); }
?>
<div class="hm-page-h">
  <div>
    <h1>محل‌ها و Zone</h1>
    <p>
      <?= e($num(count($zones))) ?> محل · هر محل در هتل یک Zone است، پس پلی‌لیست را می‌شود
      یک‌جا روی کل محل منتشر کرد، نه تک‌تک صفحه‌ها.
    </p>
  </div>
  <div class="acts">
    <button type="button" class="btn btn-primary" data-modal-open="#zoneModal"><i class="fas fa-plus"></i> محل جدید</button>
  </div>
</div>

<?php if (!empty($unassigned)): ?>
<?php /* صفحهٔ بی‌محل از انتشار روی Zone جا می‌ماند و کسی نمی‌فهمد چرا — پس همان‌جا که Zone مدیریت می‌شود هشدار می‌دهیم. */ ?>
<div class="hm-alert warn" role="alert">
  <i class="fas fa-circle-exclamation"></i>
  <div class="t">
    <strong><?= e($num(count($unassigned))) ?> صفحه هنوز به هیچ محلی وصل نیست</strong>
    <div class="hm-tag-row">
      <?php foreach ($unassigned as $u): ?>
      <a class="hm-tag" href="/admin/screens/<?= (int)$u['id'] ?>"><?= e($u['name']) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="hm-sub">انتشار روی Zone به این صفحه‌ها نمی‌رسد تا محلشان تعیین شود.</div>
  </div>
</div>
<?php endif; ?>

<?php if (empty($zones)): ?>
  <?php
  $empty = [
    'icon'  => 'fa-location-dot',
    'title' => 'هنوز محلی ثبت نشده است',
    'text'  => 'لابی، رستوران، استخر، آسانسور… هر جایی که صفحه دارد یک محل است. با ساخت محل، انتشار روی گروهی از صفحه‌ها ممکن می‌شود.',
    'cta'   => ['href' => '#zoneModal', 'label' => 'ساخت اولین محل', 'attrs' => 'data-modal-open="#zoneModal"'],
  ];
  include VIEWS_PATH . '/partials/ui/empty.php';
  ?>
<?php else: ?>
<div class="hm-zone-grid">
  <?php foreach ($zones as $z):
    $active  = (int)($z['is_active'] ?? 1) === 1;
    $onCount = (int)($z['online_count'] ?? 0);
  ?>
  <article class="hm-zone">
    <div class="hm-zone-head">
      <div>
        <div class="hm-zone-name"><?= e($z['name']) ?></div>
        <div class="hm-zone-kind">
          <?= e($kinds[$z['kind']] ?? $z['kind']) ?><?= $z['floor'] ? ' · طبقهٔ ' . e($z['floor']) : '' ?>
        </div>
      </div>
      <?php if (!$active): ?><span class="hm-badge is-off">غیرفعال</span><?php endif; ?>
    </div>

    <div class="hm-zone-stats">
      <div><b><?= e($num($z['screen_count'])) ?></b> صفحه</div>
      <div><b><?= e($num($onCount)) ?></b> روشن</div>
      <div><b><?= e($num($z['schedule_count'])) ?></b> برنامه</div>
    </div>

    <div class="hm-zone-actions">
      <button type="button" class="btn btn-secondary btn-sm"
              data-zone-publish="<?= (int)$z['id'] ?>" data-zone-name="<?= e($z['name']) ?>">
        <i class="fas fa-paper-plane"></i> انتشار پلی‌لیست
      </button>
      <button type="button" class="btn btn-ghost btn-sm"
              data-zone-edit="<?= e(json_encode($z, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>"
              aria-label="ویرایش محل"><i class="fas fa-pen"></i></button>
      <button type="button" class="btn btn-danger btn-sm"
              data-zone-delete="<?= (int)$z['id'] ?>"
              data-zone-screens="<?= (int)$z['screen_count'] ?>"
              data-zone-name="<?= e($z['name']) ?>"
              aria-label="حذف محل"><i class="fas fa-trash"></i></button>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ── ساخت/ویرایش محل ──────────────────────────────────────────── -->
<div id="zoneModal" class="modal-overlay hidden" data-modal="zoneModal" role="dialog" aria-modal="true" aria-labelledby="zoneModalTitle">
  <div class="modal hm-modal hm-modal-sm">
    <div class="modal-head">
      <h3 id="zoneModalTitle">محل جدید</h3>
      <button type="button" class="btn btn-ghost btn-sm" data-modal-close aria-label="بستن">&times;</button>
    </div>
    <div class="hm-form">
      <input type="hidden" id="z_id">
      <div class="hm-grid-2">
        <div class="field">
          <label class="label" for="z_name">نام محل <span class="req">*</span></label>
          <input class="input" id="z_name" placeholder="لابی اصلی">
        </div>
        <div class="field">
          <label class="label" for="z_kind">نوع</label>
          <select class="select" id="z_kind">
            <?php foreach ($kinds as $k => $fa): ?>
            <option value="<?= e($k) ?>"><?= e($fa) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="hm-grid-2">
        <div class="field">
          <label class="label" for="z_floor">طبقه</label>
          <input class="input" id="z_floor" placeholder="۱">
        </div>
        <div class="field">
          <label class="label" for="z_sort">ترتیب نمایش</label>
          <input class="input" id="z_sort" type="number" value="0">
        </div>
      </div>
      <div class="field">
        <label class="label" for="z_desc">توضیح</label>
        <input class="input" id="z_desc" placeholder="اختیاری">
      </div>
      <div class="hm-form-actions">
        <button type="button" class="btn btn-ghost" data-modal-close>انصراف</button>
        <button type="button" class="btn btn-primary" id="z_save">ذخیره</button>
      </div>
    </div>
  </div>
</div>

<!-- ── انتشار پلی‌لیست روی محل ───────────────────────────────────── -->
<div id="pubModal" class="modal-overlay hidden" data-modal="pubModal" role="dialog" aria-modal="true" aria-labelledby="pubModalTitle">
  <div class="modal hm-modal hm-modal-sm">
    <div class="modal-head">
      <h3 id="pubModalTitle">انتشار روی <span id="pubZoneName"></span></h3>
      <button type="button" class="btn btn-ghost btn-sm" data-modal-close aria-label="بستن">&times;</button>
    </div>
    <div class="hm-form">
      <input type="hidden" id="p_zone">
      <div class="field">
        <label class="label" for="p_playlist">پلی‌لیست <span class="req">*</span></label>
        <select class="select" id="p_playlist">
          <option value="">— انتخاب کنید —</option>
          <?php foreach ($playlists as $pl): ?>
          <option value="<?= (int)$pl['id'] ?>"><?= e($pl['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="hm-grid-2">
        <div class="field">
          <label class="label" for="p_from">از ساعت</label>
          <input class="input" id="p_from" type="time">
        </div>
        <div class="field">
          <label class="label" for="p_to">تا ساعت</label>
          <input class="input" id="p_to" type="time">
        </div>
      </div>
      <p class="hint">
        ساعت را خالی بگذارید تا تمام شبانه‌روز پخش شود. این برنامه روی همهٔ صفحه‌های این محل
        اعمال می‌شود، ولی پلی‌لیستی که روی یک صفحهٔ خاص دستی انتخاب شده را کنار نمی‌زند.
      </p>
      <div class="hm-form-actions">
        <button type="button" class="btn btn-ghost" data-modal-close>انصراف</button>
        <button type="button" class="btn btn-primary" id="p_save">انتشار</button>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };

  /* ── محل ────────────────────────────────────────────────────────── */
  function openZone(z) {
    $('zoneModalTitle').textContent = z ? 'ویرایش محل' : 'محل جدید';
    $('z_id').value    = z ? z.id : '';
    $('z_name').value  = z ? (z.name || '') : '';
    $('z_kind').value  = z ? (z.kind || 'other') : 'lobby';
    $('z_floor').value = z ? (z.floor || '') : '';
    $('z_sort').value  = z ? (z.sort_order || 0) : 0;
    $('z_desc').value  = z ? (z.description || '') : '';
    HM.modal.open('#zoneModal');
  }

  function saveZone() {
    var id   = $('z_id').value;
    var name = $('z_name').value.trim();
    if (!name) { HM.toast('warning', 'نام محل الزامی است.'); $('z_name').focus(); return; }

    var body = {
      name:        name,
      kind:        $('z_kind').value,
      floor:       $('z_floor').value.trim(),
      sort_order:  parseInt($('z_sort').value || '0', 10),
      description: $('z_desc').value.trim()
    };

    var btn = $('z_save');
    btn.disabled = true;
    HM.fetch(id ? '/api/v1/venues/' + id : '/api/v1/venues', {
      method: id ? 'PUT' : 'POST',
      body: body
    }).then(function () {
      HM.toast('success', id ? 'محل ذخیره شد.' : 'محل ساخته شد.');
      setTimeout(function () { location.reload(); }, 500);
    }).catch(function () {
      btn.disabled = false;
    });
  }

  function delZone(id, screens, name) {
    HM.confirm({
      title: 'حذف محل',
      text: screens > 0
        ? 'محل «' + name + '» ' + HM.fa(screens) + ' صفحه دارد. با حذف محل، آن صفحه‌ها بی‌محل می‌شوند و انتشار روی Zone به آن‌ها نمی‌رسد.'
        : 'محل «' + name + '» حذف شود؟',
      ok: 'حذف'
    }).then(function (yes) {
      if (!yes) return;
      HM.fetch('/api/v1/venues/' + id, { method: 'DELETE' }).then(function () {
        HM.toast('success', 'محل حذف شد.');
        setTimeout(function () { location.reload(); }, 500);
      }).catch(function () {});
    });
  }

  /* ── انتشار ─────────────────────────────────────────────────────── */
  function publishTo(id, name) {
    $('p_zone').value = id;
    $('pubZoneName').textContent = name;
    HM.modal.open('#pubModal');
  }

  function savePub() {
    var pl = $('p_playlist').value;
    if (!pl) { HM.toast('warning', 'پلی‌لیست را انتخاب کنید.'); $('p_playlist').focus(); return; }

    var btn    = $('p_save');
    var zName  = $('pubZoneName').textContent;
    var plName = $('p_playlist').selectedOptions[0].textContent.trim();

    btn.disabled = true;
    HM.fetch('/api/v1/schedules', {
      method: 'POST',
      body: {
        /* نام اجباری است؛ نام خودکار از محل و پلی‌لیست ساخته می‌شود تا در
           فهرست برنامه‌ها قابل‌تشخیص باشد. */
        name:        plName + ' — ' + zName,
        venue_id:    parseInt($('p_zone').value, 10),
        playlist_id: parseInt(pl, 10),
        /* ENUM ستون type مقدار recurring ندارد؛ always با معنای این فرم
           (بدون تاریخ شروع/پایان) می‌خواند. */
        type:        'always',
        start_time:  $('p_from').value || null,
        end_time:    $('p_to').value || null
      }
    }).then(function () {
      HM.toast('success', 'پلی‌لیست روی محل منتشر شد.');
      setTimeout(function () { location.reload(); }, 500);
    }).catch(function () {
      btn.disabled = false;
    });
  }

  /* ── اتصال دکمه‌ها (بدون onclick درون‌خطی) ──────────────────────── */
  document.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('[data-zone-publish],[data-zone-edit],[data-zone-delete]');
    if (!t) return;
    if (t.hasAttribute('data-zone-publish')) {
      publishTo(t.getAttribute('data-zone-publish'), t.getAttribute('data-zone-name'));
    } else if (t.hasAttribute('data-zone-edit')) {
      openZone(JSON.parse(t.getAttribute('data-zone-edit')));
    } else {
      delZone(t.getAttribute('data-zone-delete'),
              parseInt(t.getAttribute('data-zone-screens') || '0', 10),
              t.getAttribute('data-zone-name'));
    }
  });

  document.addEventListener('click', function (e) {
    if (e.target && e.target.id === 'z_save') saveZone();
    if (e.target && e.target.id === 'p_save') savePub();
  });
})();
</script>

<?php include VIEWS_PATH . '/partials/layout_footer.php'; ?>
