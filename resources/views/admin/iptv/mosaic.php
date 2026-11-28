<?php include VIEWS_PATH . '/partials/layout.php'; ?>
<?php
/**
 * @var array $mosaics  @var array $cameras  @var array $layouts  @var bool $ffmpegOk
 */
?>
<style>
  .ms-card{background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.07);border-radius:14px;padding:16px;margin-bottom:14px;}
  .ms-h{font-size:13px;font-weight:700;color:#fff;margin-bottom:10px;}
  .ms-in{width:100%;background:rgba(0,0,0,.35);border:1px solid rgba(255,255,255,.12);border-radius:9px;
         padding:8px 10px;color:#e2e8f0;font-size:12px;}
  .ms-lbl{font-size:11px;color:#94a3b8;margin-bottom:4px;display:block;}
  .ms-mono{font-family:ui-monospace,monospace;direction:ltr;font-size:11px;color:#60a5fa;word-break:break-all;}
  .ms-tag{font-size:11px;border-radius:999px;padding:2px 9px;}
  .ms-on{background:rgba(34,197,94,.15);color:#4ade80;}
  .ms-off{background:rgba(148,163,184,.15);color:#94a3b8;}
  .ms-btn{border-radius:9px;padding:6px 12px;font-size:12px;border:1px solid rgba(255,255,255,.14);color:#e2e8f0;background:rgba(255,255,255,.05);cursor:pointer;}
  .ms-btn:hover{background:rgba(255,255,255,.1);}
  .ms-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:8px;}
  .ms-cam{display:flex;gap:7px;align-items:center;font-size:12px;color:#cbd5e1;background:rgba(0,0,0,.25);
          border-radius:9px;padding:7px 9px;}
</style>

<div style="margin-bottom:18px;">
  <h1 style="font-size:20px;font-weight:800;color:#fff;">
    <i class="fas fa-table-cells-large" style="color:#a855f7;margin-left:10px;"></i>نمای چندتکه (Mosaic)
  </h1>
  <p style="font-size:12px;color:#64748b;margin-top:4px;line-height:1.9;">
    چند دوربین را در یک تصویر می‌چیند (مثلا ورودی واحد و لابی) و مثل یک کانال پخش زنده در فهرست
    کانال‌ها می‌گذارد؛ همان کانال در تلویزیون اتاق‌ها و هر دستگاه دیگری که HLS می‌خواند پخش می‌شود.
  </p>
</div>

<?php if (!$ffmpegOk): ?>
  <div class="ms-card" style="border-color:rgba(245,158,11,.4);color:#fbbf24;">
    ffmpeg روی سرور پیدا نشد؛ بدون آن ساخت تصویر چندتکه ممکن نیست.
  </div>
<?php endif; ?>

<div class="ms-card">
  <div class="ms-h"><i class="fas fa-plus ml-1" style="color:#22c55e;"></i>چیدمان جدید</div>
  <form method="post" action="/admin/iptv/mosaic">
    <?= csrf_field() ?>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
      <div>
        <label class="ms-lbl">نام چیدمان</label>
        <input class="ms-in" name="name" required placeholder="مثلا لابی و ورودی واحد">
      </div>
      <div>
        <label class="ms-lbl">چیدمان</label>
        <select class="ms-in" name="layout">
          <?php foreach ($layouts as $key => $l): ?>
            <option value="<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($l['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div style="margin-top:12px;">
      <label class="ms-lbl">دوربین‌های ثبت‌شده (اختیاری)</label>
      <?php if (!$cameras): ?>
        <div style="font-size:12px;color:#64748b;">هنوز دوربینی در «دوربین مداربسته» ثبت نشده؛ از آدرس دستی پایین استفاده کنید.</div>
      <?php else: ?>
        <div class="ms-grid">
          <?php foreach ($cameras as $c): ?>
            <label class="ms-cam">
              <input type="checkbox" name="camera_ids[]" value="<?= (int)$c['id'] ?>">
              <span><?= htmlspecialchars((string)$c['name']) ?><?= $c['location'] ? ' — ' . htmlspecialchars((string)$c['location']) : '' ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div style="margin-top:12px;">
      <label class="ms-lbl">آدرس دستی تصاویر — هر خط یک آدرس (rtsp:// یا http:// با HLS/TS)</label>
      <textarea class="ms-in" name="sources_text" rows="3" placeholder="rtsp://user:pass@192.168.1.50:554/Streaming/Channels/101"></textarea>
    </div>

    <div style="margin-top:12px;display:flex;gap:10px;align-items:center;">
      <button type="submit" class="ms-btn" style="background:rgba(34,197,94,.18);border-color:rgba(34,197,94,.4);color:#4ade80;">
        <i class="fas fa-play ml-1"></i>ساخت و شروع پخش
      </button>
      <span style="font-size:11px;color:#64748b;">پس از شروع، کانال «نمای چندتکه — نام» خودکار به فهرست کانال‌ها اضافه می‌شود.</span>
    </div>
  </form>
</div>

<script src="/assets/vendor/hls/hls.min.js<?= v() ?>"></script>

<div class="ms-card">
  <div class="ms-h"><i class="fas fa-layer-group ml-1" style="color:#60a5fa;"></i>چیدمان‌ها</div>
  <?php if (!$mosaics): ?>
    <div style="font-size:12px;color:#64748b;">هنوز چیدمانی ساخته نشده.</div>
  <?php endif; ?>

  <?php foreach ($mosaics as $m): ?>
    <?php $live = $m['status']['running'] && $m['status']['fresh']; ?>
    <div style="border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:12px;margin-bottom:10px;">
      <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center;">
        <div>
          <div style="font-size:13px;font-weight:700;color:#fff;">
            <?= htmlspecialchars((string)$m['name']) ?>
            <span class="ms-tag <?= $live ? 'ms-on' : 'ms-off' ?>"><?= $live ? 'در حال پخش' : 'متوقف' ?></span>
          </div>
          <div style="font-size:11px;color:#64748b;margin-top:3px;">
            <?= htmlspecialchars((string)($layouts[$m['layout']]['label'] ?? $m['layout'])) ?>
            — <?= count($m['sources_list']) ?> منبع
            <?php if ($m['status']['age'] >= 0): ?> — آخرین قطعه <?= (int)$m['status']['age'] ?> ثانیه پیش<?php endif; ?>
          </div>
          <div class="ms-mono" style="margin-top:5px;"><?= htmlspecialchars((string)$m['hls']) ?></div>
        </div>
        <div style="display:flex;gap:6px;">
          <form method="post" action="/admin/iptv/mosaic/<?= (int)$m['id'] ?>/start"><?= csrf_field() ?>
            <button class="ms-btn" type="submit"><i class="fas fa-play ml-1" style="color:#4ade80;"></i>شروع</button>
          </form>
          <form method="post" action="/admin/iptv/mosaic/<?= (int)$m['id'] ?>/stop"><?= csrf_field() ?>
            <button class="ms-btn" type="submit"><i class="fas fa-stop ml-1" style="color:#f87171;"></i>توقف</button>
          </form>
          <form method="post" action="/admin/iptv/mosaic/<?= (int)$m['id'] ?>/delete" onsubmit="return confirm('چیدمان و کانالش حذف شود؟')"><?= csrf_field() ?>
            <button class="ms-btn" type="submit"><i class="fas fa-trash ml-1" style="color:#f87171;"></i></button>
          </form>
        </div>
      </div>

      <?php if ($live): ?>
        <video id="pv<?= (int)$m['id'] ?>" controls muted playsinline
               style="width:100%;max-width:520px;margin-top:10px;border-radius:10px;background:#000;"></video>
        <script>
          (function () {
            var v = document.getElementById('pv<?= (int)$m['id'] ?>');
            var src = '<?= $m['hls'] ?>';
            if (v.canPlayType('application/vnd.apple.mpegurl')) { v.src = src; return; }
            var make = function () {
              if (!window.Hls || !Hls.isSupported()) return;
              var h = new Hls({ liveSyncDuration: 3 });
              h.loadSource(src); h.attachMedia(v);
            };
            if (window.Hls) make(); else window.addEventListener('load', make);
          })();
        </script>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
