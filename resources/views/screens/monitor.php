<?php
/**
 * مانیتورینگ صفحه‌ها.
 *
 * بازطراحی v1.6.0: KPI مشترک، کارت با پیش‌نمایش، جدول رسمی، اعلان
 * اضطراری با مودال و دیالوگ تأیید سفارشی. بروزرسانی خودکار هر ۱۵ ثانیه.
 *
 * @var array $screens
 * @var array $stats
 */
$title = $title ?? 'مانیتورینگ صفحه‌ها';
include VIEWS_PATH . '/partials/layout.php';

$num = static fn($n) => function_exists('persianNumber') ? persianNumber((int)$n) : (string)(int)$n;
$statusOf = static function (array $s): array {
    $live   = (bool)($s['is_online'] ?? false) && (int)($s['seconds_ago'] ?? 9999) < 120;
    $active = ($s['status'] ?? '') === 'active';
    if ($live)          return ['آنلاین',  'is-on',   'live'];
    if ($active)        return ['آفلاین',  'is-off',  'off'];
    return ['غیرفعال', 'is-wait', 'idle'];
};
?>
<div class="hm-page-h">
  <div>
    <h1>مانیتورینگ صفحه‌ها</h1>
    <p>بروزرسانی خودکار هر ۱۵ ثانیه<span id="last-update"></span></p>
  </div>
  <div class="acts">
    <div class="hm-bc-types" role="group" aria-label="نوع نمایش">
      <button type="button" class="hm-bc-type is-on" data-view="grid"><i class="fas fa-grip"></i> گرید</button>
      <button type="button" class="hm-bc-type" data-view="table"><i class="fas fa-table"></i> جدول</button>
    </div>
    <?php if (\App\Core\Auth::can('emergency.send')): ?>
    <?php /* دکمه‌ای که با ۴۰۳ برمی‌گردد نباید دیده شود. گیت واقعی سمت سرور است. */ ?>
    <button type="button" class="btn btn-danger" data-modal-open="#emgModal">
      <i class="fas fa-triangle-exclamation"></i> اعلان اضطراری
    </button>
    <?php endif; ?>
    <a href="/admin/screens" class="btn btn-secondary"><i class="fas fa-tv"></i> مدیریت صفحه‌ها</a>
  </div>
</div>

<div class="hm-kpis" id="stats-bar">
  <div class="hm-kpi">
    <div class="hm-kpi-label">کل صفحه‌ها</div>
    <div class="hm-kpi-value" id="kpi-total"><?= e($num($stats['total'] ?? 0)) ?></div>
  </div>
  <div class="hm-kpi">
    <div class="hm-kpi-label">آنلاین</div>
    <div class="hm-kpi-value" id="kpi-online"><?= e($num($stats['online'] ?? 0)) ?></div>
  </div>
  <div class="hm-kpi">
    <div class="hm-kpi-label">آفلاین</div>
    <div class="hm-kpi-value" id="kpi-offline"><?= e($num($stats['offline'] ?? 0)) ?></div>
  </div>
  <div class="hm-kpi">
    <div class="hm-kpi-label">در انتظار</div>
    <div class="hm-kpi-value" id="kpi-pending"><?= e($num($stats['pending'] ?? 0)) ?></div>
  </div>
</div>

<!-- ─── گرید ─────────────────────────────────────────────────────── -->
<div id="grid-view">
<?php if (empty($screens)): ?>
  <?php
  $empty = [
    'icon'  => 'fa-display',
    'title' => 'هیچ صفحه‌ای اضافه نشده',
    'text'  => 'اول یک صفحهٔ نمایش بسازید تا اینجا وضعیت زنده‌اش را ببینید.',
    'cta'   => ['href' => '/admin/screens/create', 'label' => 'افزودن صفحه'],
  ];
  include VIEWS_PATH . '/partials/ui/empty.php';
  ?>
<?php else: ?>
<div class="hm-mon-grid" id="screens-grid">
  <?php foreach ($screens as $s):
    [$label, $tone, $state] = $statusOf($s);
    $cpu = $s['cpu_usage'] !== null ? (int)round((float)$s['cpu_usage']) : null;
    $mem = $s['memory_usage'] !== null ? (int)round((float)$s['memory_usage']) : null;
  ?>
  <article class="hm-mon" data-id="<?= (int)$s['id'] ?>" data-state="<?= $state ?>">
    <a class="hm-mon-preview" href="/player/<?= e($s['code']) ?>" target="_blank" rel="noopener" aria-label="باز کردن پلیر <?= e($s['name']) ?>">
      <span class="hm-mon-badge <?= $tone ?>"><span class="dot"></span><?= e($label) ?></span>

      <span class="hm-mon-screen">
        <?php if ($state === 'live' && !empty($s['current_item'])): ?>
          <i class="fas fa-play-circle"></i>
          <span data-preview-item><?= e($s['current_item']) ?></span>
        <?php elseif ($state === 'live'): ?>
          <i class="fas fa-tv"></i>
          <span>متصل · بدون محتوا</span>
        <?php elseif ($state === 'off'): ?>
          <i class="fas fa-moon"></i>
          <span>آفلاین</span>
        <?php else: ?>
          <i class="fas fa-hourglass-half"></i>
          <span>در انتظار فعال‌سازی</span>
        <?php endif; ?>
      </span>

      <?php if ($cpu !== null || $mem !== null): ?>
      <span class="hm-mon-bars">
        <?php if ($cpu !== null): ?>
        <span class="hm-meter" title="CPU <?= e($num($cpu)) ?>%">
          <span class="hm-meter-fill <?= $cpu > 80 ? 'bad' : ($cpu > 60 ? 'warn' : 'ok') ?>" style="width:<?= $cpu ?>%"></span>
        </span>
        <?php endif; ?>
        <?php if ($mem !== null): ?>
        <span class="hm-meter" title="RAM <?= e($num($mem)) ?>%">
          <span class="hm-meter-fill <?= $mem > 85 ? 'bad' : ($mem > 70 ? 'warn' : 'info') ?>" style="width:<?= $mem ?>%"></span>
        </span>
        <?php endif; ?>
      </span>
      <?php endif; ?>
    </a>

    <div class="hm-mon-body">
      <div class="hm-mon-title">
        <h3 class="s-truncate"><?= e($s['name']) ?></h3>
        <div class="hm-row-actions">
          <a class="btn btn-ghost btn-sm" href="/admin/screens/<?= (int)$s['id'] ?>" aria-label="مدیریت"><i class="fas fa-gear"></i></a>
          <a class="btn btn-ghost btn-sm" href="/player/<?= e($s['code']) ?>" target="_blank" rel="noopener" aria-label="پلیر"><i class="fas fa-play"></i></a>
        </div>
      </div>
      <div class="hm-mon-meta">
        <span><i class="fas fa-list"></i> <?= e($s['playlist_name'] ?? '—') ?></span>
        <span><i class="fas fa-clock"></i> <?= $s['last_seen_at'] ? e(timeAgo($s['last_seen_at'])) : '—' ?></span>
        <?php if (!empty($s['location_name'])): ?>
        <span class="hm-mon-wide"><i class="fas fa-location-dot"></i> <?= e($s['location_name']) ?></span>
        <?php endif; ?>
        <?php if ($cpu !== null): ?><span>CPU <?= e($num($cpu)) ?>%</span><?php endif; ?>
        <?php if ($mem !== null): ?><span>RAM <?= e($num($mem)) ?>%</span><?php endif; ?>
      </div>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>
</div>

<!-- ─── جدول ─────────────────────────────────────────────────────── -->
<div id="table-view" hidden>
  <div class="hm-panel hm-panel--flush">
    <table class="hm-table">
      <thead>
        <tr>
          <th>صفحه</th>
          <th>وضعیت</th>
          <th>در حال پخش</th>
          <th>پلی‌لیست</th>
          <th>آخرین ارتباط</th>
          <th>CPU</th>
          <th>RAM</th>
          <th><span class="s-sr-only">کنش‌ها</span></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($screens as $s):
          [$label, $tone, $state] = $statusOf($s);
          $cpu = $s['cpu_usage'] !== null ? (int)round((float)$s['cpu_usage']) : null;
          $mem = $s['memory_usage'] !== null ? (int)round((float)$s['memory_usage']) : null;
        ?>
        <tr data-id="<?= (int)$s['id'] ?>" data-state="<?= $state ?>">
          <td>
            <b class="hm-strong"><?= e($s['name']) ?></b>
            <div class="hm-sub" dir="ltr"><?= e($s['code']) ?></div>
          </td>
          <td><span class="hm-badge <?= $tone ?>"><?= e($label) ?></span></td>
          <td data-preview-item><?= e($s['current_item'] ?? '—') ?></td>
          <td><?= e($s['playlist_name'] ?? '—') ?></td>
          <td><?= $s['last_seen_at'] ? e(timeAgo($s['last_seen_at'])) : '—' ?></td>
          <td>
            <?php if ($cpu !== null): ?>
            <div class="hm-meter-inline">
              <span class="hm-meter"><span class="hm-meter-fill <?= $cpu > 80 ? 'bad' : ($cpu > 60 ? 'warn' : 'ok') ?>" style="width:<?= $cpu ?>%"></span></span>
              <span class="hm-num"><?= e($num($cpu)) ?>%</span>
            </div>
            <?php else: ?><span class="hm-muted">—</span><?php endif; ?>
          </td>
          <td>
            <?php if ($mem !== null): ?>
            <div class="hm-meter-inline">
              <span class="hm-meter"><span class="hm-meter-fill <?= $mem > 85 ? 'bad' : ($mem > 70 ? 'warn' : 'info') ?>" style="width:<?= $mem ?>%"></span></span>
              <span class="hm-num"><?= $num($mem) ?>%</span>
            </div>
            <?php else: ?><span class="hm-muted">—</span><?php endif; ?>
          </td>
          <td>
            <div class="hm-row-actions">
              <a class="btn btn-ghost btn-sm" href="/admin/screens/<?= (int)$s['id'] ?>" aria-label="مدیریت"><i class="fas fa-gear"></i></a>
              <a class="btn btn-ghost btn-sm" href="/player/<?= e($s['code']) ?>" target="_blank" rel="noopener" aria-label="پلیر"><i class="fas fa-play"></i></a>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ─── اعلان اضطراری سراسری ─────────────────────────────────────── -->
<?php if (\App\Core\Auth::can('emergency.send')): ?>
<div id="emgModal" class="modal-overlay hidden" data-modal="emgModal" role="dialog" aria-modal="true" aria-labelledby="emgTitle">
  <div class="modal hm-modal">
    <div class="modal-head">
      <h3 id="emgTitle"><i class="fas fa-triangle-exclamation"></i> اعلان اضطراری — همهٔ صفحه‌ها</h3>
      <button type="button" class="btn btn-ghost btn-sm" data-modal-close aria-label="بستن">&times;</button>
    </div>
    <div class="hm-form">
      <div class="field">
        <label class="label" for="emg-text">متن اعلان <span class="req">*</span></label>
        <textarea id="emg-text" class="textarea" rows="3" placeholder="لطفاً از نزدیک‌ترین راه خروج ساختمان را ترک کنید."></textarea>
      </div>
      <div class="field">
        <label class="label" for="emg-dur">مدت نمایش</label>
        <select id="emg-dur" class="select">
          <?php /* صفر یعنی تا توقف دستی. برای اعلان تخلیه، ناپدیدشدن خودکار
                   بعد از نیم دقیقه از نبودنش بدتر است. */ ?>
          <option value="0">تا زمانی که خودم متوقف کنم</option>
          <option value="60">۱ دقیقه</option>
          <option value="300" selected>۵ دقیقه</option>
          <option value="900">۱۵ دقیقه</option>
        </select>
      </div>
      <div class="hm-alert bad">
        <i class="fas fa-triangle-exclamation"></i>
        <div class="t">
          این اعلان روی <b>همهٔ صفحه‌ها و تلویزیون‌های اتاق</b> تمام‌صفحه نمایش داده می‌شود
          و میهمان نمی‌تواند آن را ببندد. هر صفحه در ضربان بعدی‌اش (حداکثر ۳۰ ثانیه) آن را می‌گیرد.
        </div>
      </div>
      <div class="hm-form-actions">
        <button type="button" class="btn btn-ghost" data-modal-close>انصراف</button>
        <button type="button" class="btn btn-ghost" id="emg-stop">توقف اعلان فعلی</button>
        <button type="button" class="btn btn-danger" id="emg-send">ارسال به همه</button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
(function () {
  'use strict';

  /* ── جابه‌جایی گرید/جدول ────────────────────────────────────────── */
  var grid  = document.getElementById('grid-view');
  var table = document.getElementById('table-view');

  document.querySelectorAll('[data-view]').forEach(function (b) {
    b.addEventListener('click', function () {
      var v = b.getAttribute('data-view');
      grid.hidden  = v !== 'grid';
      table.hidden = v !== 'table';
      document.querySelectorAll('[data-view]').forEach(function (x) {
        x.classList.toggle('is-on', x === b);
      });
    });
  });

  /* ── بروزرسانی زنده ────────────────────────────────────────────── */
  var TONE = { live: ['آنلاین', 'is-on'], off: ['آفلاین', 'is-off'], idle: ['غیرفعال', 'is-wait'] };

  function paint(el, state, item) {
    if (!el) return;
    el.setAttribute('data-state', state);
    var badge = el.querySelector('.hm-badge, .hm-mon-badge');
    if (badge) {
      badge.className = (badge.classList.contains('hm-mon-badge') ? 'hm-mon-badge ' : 'hm-badge ') + TONE[state][1];
      if (badge.classList.contains('hm-mon-badge')) {
        badge.innerHTML = '<span class="dot"></span>' + TONE[state][0];
      } else {
        badge.textContent = TONE[state][0];
      }
    }
    var prev = el.querySelector('[data-preview-item]');
    if (prev && item) prev.textContent = item;
  }

  function refreshStatus() {
    fetch('/api/v1/screens/status', { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.success || !Array.isArray(d.data)) return;

        var st = { total: 0, online: 0, offline: 0, pending: 0 };
        d.data.forEach(function (s) {
          st.total++;
          var live = s.is_online && (s.seconds_ago ?? 9999) < 120;
          if (live) st.online++;
          else if (s.status === 'active') st.offline++;
          else if (s.status === 'pending') st.pending++;
        });

        var map = { 'kpi-total': st.total, 'kpi-online': st.online, 'kpi-offline': st.offline, 'kpi-pending': st.pending };
        Object.keys(map).forEach(function (id) {
          var el = document.getElementById(id);
          if (el) el.textContent = HM.fa(map[id]);
        });

        d.data.forEach(function (s) {
          var state = (s.is_online && (s.seconds_ago ?? 9999) < 120) ? 'live'
                    : (s.status === 'active' ? 'off' : 'idle');
          document.querySelectorAll('[data-id="' + s.id + '"]').forEach(function (el) {
            paint(el, state, s.current_item);
          });
        });

        var lu = document.getElementById('last-update');
        if (lu) lu.textContent = ' · آخرین بروزرسانی: ' + new Date().toLocaleTimeString('fa-IR');
      })
      .catch(function () {});
  }

  setInterval(refreshStatus, 15000);
  setTimeout(refreshStatus, 2000);

  /* ── اعلان اضطراری ─────────────────────────────────────────────── */
  var sendBtn = document.getElementById('emg-send');
  if (!sendBtn) return;

  sendBtn.addEventListener('click', function () {
    var text = document.getElementById('emg-text').value.trim();
    if (!text) { HM.toast('warning', 'متن اعلان الزامی است.'); document.getElementById('emg-text').focus(); return; }

    /* تأیید صریح: این دکمه روی تلویزیون هر اتاق هتل تمام‌صفحه می‌رود و
       میهمان نمی‌تواند ببنددش — زدن تصادفی‌اش گران است. */
    HM.confirm({
      title: 'ارسال اعلان اضطراری',
      text: 'این اعلان روی همهٔ صفحه‌ها و تلویزیون اتاق‌ها نمایش داده می‌شود. ادامه می‌دهید؟',
      ok: 'ارسال',
      danger: true
    }).then(function (yes) {
      if (!yes) return;
      sendBtn.disabled = true;
      HM.fetch('/api/v1/broadcast/all', {
        method: 'POST',
        body: {
          type: 'text',
          content: text,
          duration: parseInt(document.getElementById('emg-dur').value, 10)
        }
      }).then(function (r) {
        sendBtn.disabled = false;
        HM.toast('success', (r && r.message) || 'ارسال شد.');
        HM.modal.close('#emgModal');
      }).catch(function () { sendBtn.disabled = false; });
    });
  });

  document.getElementById('emg-stop').addEventListener('click', function () {
    HM.confirm({
      title: 'توقف اعلان',
      text: 'اعلان اضطراری روی همهٔ صفحه‌ها متوقف شود؟',
      ok: 'توقف',
      danger: true
    }).then(function (yes) {
      if (!yes) return;
      HM.fetch('/api/v1/broadcast/all', { method: 'POST', body: { clear: 1 } })
        .then(function (r) {
          HM.toast('success', (r && r.message) || 'توقف ارسال شد.');
          HM.modal.close('#emgModal');
        })
        .catch(function () {});
    });
  });
})();
</script>

<?php include VIEWS_PATH . '/partials/layout_footer.php'; ?>
