</main>

<!-- ── Company Footer ──────────────────────────────────────────────────── -->
<footer class="hm-footer">
  <div class="hm-footer-group">
    <a href="https://kishwifi.com" target="_blank" rel="noopener" class="hm-footer-brand">
      <img src="/assets/img/sama-logo.svg" alt="سماع رایانه کیش" class="hm-footer-logo"
           onerror="this.style.display='none'">
      <span>سماع رایانه کیش</span>
    </a>
    <span class="hm-footer-sep">|</span>
    <a href="https://kishwifi.com" target="_blank" rel="noopener" class="hm-footer-gold">kishwifi.com</a>
  </div>
  <div class="hm-footer-group">
    <span class="hm-num">Hotel Media v<?= e(config('app.version')) ?> · رابط v<?= e(dsVersion()) ?></span>
    <a href="https://github.com/kish210/hotel-media" target="_blank" rel="noopener">
      <i class="fab fa-github"></i> GitHub
    </a>
    <a href="/privacy/" target="_blank">Privacy</a>
  </div>
</footer>

</div><!-- /.main -->
</div><!-- /.app-shell -->

<script src="/assets/js/command-palette.js<?= function_exists('v') ? v() : '' ?>"></script>
<script src="/assets/js/panel.js<?= function_exists('v') ? v() : '' ?>"></script>

<!-- WebSocket — مقادیرش سمت سرور ساخته می‌شوند، پس درون‌خطی می‌ماند.
     toast/confirm و بقیهٔ رفتارها در panel.js هستند. -->
<script>
(function () {
  var ws = null, wsTimer = null, wrap = document.getElementById('ws-indicator-wrap');
  var status = document.getElementById('ws-status');
  function state(live) {
    if (!wrap) return;
    wrap.classList.toggle('is-live', live);
    if (status) status.textContent = live ? 'Live' : '—';
  }
  function connectWS() {
    var port = <?= (int)env('WS_PORT', 8080) ?>;
    try {
      ws = new WebSocket('ws://' + location.hostname + ':' + port);
      ws.onopen = function () {
        state(true);
        ws.send(JSON.stringify({ type: 'subscribe', channel: 'admin_<?= (int)\App\Core\Auth::tenantId() ?>' }));
        clearTimeout(wsTimer);
      };
      ws.onmessage = function (e) {
        try {
          var msg = JSON.parse(e.data);
          if (msg.type === 'screen_online')  HM.toast('success', (msg.data && msg.data.name ? msg.data.name : 'صفحه') + ' آنلاین شد');
          if (msg.type === 'screen_offline') HM.toast('error',   (msg.data && msg.data.name ? msg.data.name : 'صفحه') + ' آفلاین شد');
          if (msg.type === 'notification')   HM.toast('error',   (msg.data && msg.data.title) || 'اعلان جدید');
        } catch (err) {}
      };
      ws.onclose = function () {
        state(false);
        wsTimer = setTimeout(connectWS, 5000);
      };
      ws.onerror = function () { ws.close(); };
    } catch (err) {}
  }
  connectWS();
})();
</script>

<?php if (isset($extraScript)): ?>
<script><?= $extraScript ?></script>
<?php endif; ?>

</body>
</html>
