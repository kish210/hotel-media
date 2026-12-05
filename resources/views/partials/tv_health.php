<?php
/**
 * نوار «تلویزیون کار می‌کند؟» + چک‌لیست راه‌اندازی. فقط برای نقش فنی و وقتی ماژول IPTV روشن است.
 * داده از GET /admin/tv/health می‌آید (۸ ثانیه کش سرور).
 *
 * بازطراحی v1.6.0: رنگ‌ها کلاس شدند تا در تم روشن هم خوانا باشند و
 * حالت خطا/بازیابی دارد.
 */
$__role = \App\Core\Auth::user()['role'] ?? '';
if (!in_array($__role, ['super_admin', 'admin'], true)) return;
?>
<div id="tvh" class="hm-panel tvh" aria-live="polite">
  <div class="tvh-head">
    <span id="tvh-dot" class="tvh-dot"></span>
    <strong id="tvh-title">تلویزیون زنده</strong>
    <span id="tvh-sub" class="tvh-sub">در حال بررسی…</span>
    <a class="more" href="/admin/system/tuner">تیونر و اسکن ←</a>
  </div>
  <div id="tvh-problems" class="tvh-problems"></div>
  <div id="tvh-checks" class="tvh-checks"></div>
</div>
<script>
(function () {
  var $ = function (id) { return document.getElementById(id); };
  function esc(s) {
    return String(s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }
  var VERDICT = { ok: 'همه‌چیز سالم است', warn: 'نیاز به توجه', down: 'کار نمی‌کند', none: 'هنوز راه‌اندازی نشده' };
  var LEVEL_CLASS = { down: 'is-bad', warn: 'is-warn', info: 'is-info' };

  function setDot(verdict) {
    var dot = $('tvh-dot');
    if (dot) dot.className = 'tvh-dot ' + (LEVEL_CLASS[verdict] || 'is-none');
  }

  function renderProblems(list) {
    var box = $('tvh-problems');
    if (!box) return;
    box.innerHTML = (list || []).map(function (p) {
      return '<div class="tvh-problem ' + (LEVEL_CLASS[p.level] || 'is-info') + '">' +
        '<span class="tvh-bullet">●</span><span class="tvh-text">' + esc(p.text) + '</span>' +
        (p.url ? '<a class="tvh-link" href="' + esc(p.url) + '">' + esc(p.label) + '</a>' : '') +
        '</div>';
    }).join('');
  }

  function renderChecks(list) {
    var box = $('tvh-checks');
    if (!box) return;
    var all = (list || []).length;
    var done = (list || []).filter(function (c) { return c.ok; }).length;
    box.style.display = done === all ? 'none' : 'flex';
    box.innerHTML = '<span class="tvh-count">راه‌اندازی ' + done + '/' + all + '</span>' +
      (list || []).map(function (c) {
        return '<a class="tvh-chip ' + (c.ok ? 'is-ok' : 'is-warn') + '" href="' + esc(c.url) + '">' +
          (c.ok ? '✓ ' : '○ ') + esc(c.label) + '</a>';
      }).join('');
  }

  async function load() {
    if (document.hidden) return;
    try {
      var r = await fetch('/admin/tv/health', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
      if (!r.ok) throw new Error('http ' + r.status);
      var d = (await r.json()).data;
      if (!d) throw new Error('empty');
      setDot(d.verdict);
      var sub = VERDICT[d.verdict] || '';
      if (d.tuner) sub += ' · ' + HM.fa(d.channels) + ' کانال · ' + HM.fa(d.tuner.viewers) + ' بیننده';
      $('tvh-sub').textContent = sub;
      renderProblems(d.problems);
      renderChecks(d.checks);
    } catch (e) {
      /* L2: خطا باید دیده شود و راه بازیابی داشته باشد، نه اینکه بی‌صدا بماند. */
      setDot('none');
      $('tvh-sub').textContent = 'وضعیت در دسترس نیست — دوباره تلاش کنید';
    }
  }

  load();
  setInterval(load, 15000);
})();
</script>
