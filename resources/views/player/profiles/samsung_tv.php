<?php
/**
 * Hotel Media Player — Samsung Tizen Profile
 * Optimized for Samsung Smart TV (Tizen 3.x, 4.x, 5.x, 6.x+)
 * Uses Samsung AVPlay API where available + HTML5 fallback
 */
$s = json_decode($screen['settings'] ?? '{}', true) ?: [];
$ticker  = $s['ticker_text'] ?? '';
$logoUrl = $s['logo_url']    ?? '';
$logoPos = $s['logo_position'] ?? 'bottom-right';
$clk     = !empty($s['show_clock']);
$posMap  = ['bottom-right'=>'bottom:14px;right:14px','bottom-left'=>'bottom:14px;left:14px',
            'top-right'=>'top:14px;right:14px','top-left'=>'top:14px;left:14px'];
?><!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<?php /* width=device-width نه عدد ثابت: این تلویزیون‌ها رزولوشن
        یکسانی گزارش نمی‌کنند و چیدمانِ ثابتِ ۱۹۲۰ روی صفحه‌ی
        کوچک‌تر با overflow:hidden فقط گوشه‌ی بالا-چپ را نشان
        می‌دهد — تصویر بریده به نظر می‌رسد. */ ?>
<meta name="viewport" content="width=device-width">
<title>Hotel Media — Samsung</title>
<!-- Samsung Tizen APIs -->
<script type="text/javascript" src="$WEBAPIS/webapis/webapis.js" onerror=""></script>
<style>
*{margin:0;padding:0;box-sizing:border-box;}
body,html{width:100%;height:100%;overflow:hidden;background:#000;}
#c{position:relative;width:100%;height:100%;}
.slide{position:absolute;top:0;left:0;width:100%;height:100%;opacity:0;-webkit-transition:opacity .5s;transition:opacity .5s;}
.slide.on{opacity:1;}
.slide img{width:100%;height:100%;object-fit:cover;display:block;}
.slide video{width:100%;height:100%;display:block;background:#000;object-fit:contain;}
.slide iframe{width:100%;height:100%;border:0;}
#ticker{position:absolute;bottom:0;left:0;width:100%;height:40px;background:rgba(0,0,0,.8);overflow:hidden;<?= $ticker?'':'display:none;'?>}
#tick{position:absolute;top:0;height:40px;white-space:nowrap;font:600 19px/40px Arial,sans-serif;color:#fff;}
#logo{position:absolute;<?= $posMap[$logoPos]??$posMap['bottom-right'] ?>;opacity:.85;pointer-events:none;<?= $logoUrl?'':'display:none;'?>}
#logo img{width:120px;}
#clock{position:absolute;top:14px;right:14px;padding:7px 16px;background:rgba(0,0,0,.55);border-radius:8px;font:700 28px/1 monospace;color:#fff;<?= $clk?'':'display:none;'?>}
#act{position:absolute;top:0;left:0;width:100%;height:100%;background:#09090f;display:flex;align-items:center;justify-content:center;}
#act-box{background:#111;border-radius:16px;padding:40px;text-align:center;width:380px;}
#act-inp{font:700 28px/1 monospace;letter-spacing:12px;padding:14px;width:100%;background:#0d0d14;border:2px solid rgba(26,122,196,.4);border-radius:12px;color:#fff;text-align:center;text-transform:uppercase;}
#act-btn{width:100%;margin-top:14px;padding:15px;font-size:17px;background:linear-gradient(135deg,#1a7ac4,#12558f);color:#fff;border:0;border-radius:12px;cursor:pointer;}
#act-msg{font-size:13px;margin-top:12px;min-height:20px;color:#ef4444;}
</style>
</head>
<body>
<div id="c">
  <?php if (($screen['status']??'') !== 'active'): ?>
  <div id="act">
    <div id="act-box">
      <div style="font-size:40px;margin-bottom:12px;">📺</div>
      <div style="font-size:20px;font-weight:700;color:#fff;margin-bottom:6px;">Hotel Media</div>
      <div style="font-size:12px;color:#64748b;margin-bottom:20px;">کد فعال‌سازی را وارد کنید</div>
      <div style="font-size:13px;color:#94a3b8;margin-bottom:14px;font-family:monospace;"><?= e($screen['code']??'') ?></div>
      <input id="act-inp" type="text" maxlength="6" placeholder="______">
      <button id="act-btn" onclick="doActivate()">فعال‌سازی</button>
      <div id="act-msg"></div>
    </div>
  </div>
  <?php else: ?>
  <div id="logo"><?= $logoUrl ? '<img src="'.e($logoUrl).'" alt="" onerror="this.parentNode.style.display=\'none\'">' : '' ?></div>
  <div id="clock">--:--</div>
  <div id="ticker"><div id="tick"><?= e($ticker).'&nbsp;&nbsp;&nbsp;&nbsp;'.e($ticker) ?></div></div>
  <?php endif; ?>
</div>

<script>
/* play() تا Chromium 50 چیزی برنمی‌گرداند، پس .catch روی آن TypeError
   می‌دهد و کل تابع پخش نیمه‌کاره رها می‌شود — دقیقا روی همان
   تلویزیون‌های قدیمی که این پروفایل برایشان نوشته شده. */
function tvPlay(el) {
  if (!el || !el.play) return;
  var pr;
  try { pr = el.play(); } catch (e) { return; }
  if (pr && pr.catch) pr.catch(function () {});
}

var SERVER = window.location.origin;
var CODE   = '<?= e($screen['code']??'') ?>';
var __plSig = null;   /* امضای پلی‌لیستِ در حال پخش */
var pl = [], ci = 0, tm = null, curSlide = null;
<?php
/* مقدار اولیه از همین رندر، نه صفر: تا رسیدن اولین پاسخِ /api/v1/time
   ساعتِ خودِ تلویزیون روی تابلو می‌ماند، و اگر آن درخواست شکست بخورد
   ساعتِ غلط برای همیشه می‌ماند. ساعتِ دیواریِ سرور به‌صورت «UTC
   ساختگی» تزریق می‌شود — همان قالبی که updateClock می‌خواند. */
$__wall = (time() + (int)(new \DateTimeImmutable('now'))->getOffset()) * 1000;
?>
var _serverOffset = <?= $__wall ?> - Date.now();
// Samsung Tizen: تشخیص نسخه
var isTizen = (navigator.userAgent.indexOf('Tizen') > -1);
var tizenVer = 0;
if (isTizen) {
  var uaMatch = navigator.userAgent.match(/Tizen (\d+\.?\d*)/i);
  if (uaMatch) tizenVer = parseFloat(uaMatch[1]);
}

// ─── Server time ─────────────────────────────────────────────
function syncTime() {
  var x = new XMLHttpRequest();
  x.open('GET', SERVER + '/api/v1/time', true);
  x.onload = function() {
    try {
      var d = JSON.parse(x.responseText);
      if (d.success) {
        /* offset هم لازم است: timestamp تنها «لحظه» را می‌گوید و
           getHours() بعدا منطقهٔ زمانیِ خودِ تلویزیون را روی آن اعمال
           می‌کرد. روی تابلوی هتل تلویزیون UTC بود و ساعت ۳:۳۰ عقب
           نشان می‌داد. */
        var off = (typeof d.offset === 'number') ? d.offset : 0;
        _serverOffset = (d.timestamp + off) * 1000 - Date.now();
        if (typeof updateClock === 'function') updateClock();
      }
    } catch (e) {}
  };
  x.send();
}
<?php if ($clk): ?>
function updateClock() {
  /* getUTC* عمدی است: مقدار نگه‌داشته‌شده ساعتِ دیواریِ سرور است که در
     قالب UTC جا زده شده. با getHours منطقهٔ زمانیِ دستگاه دوباره روی
     آن اعمال می‌شد و خطای ۳:۳۰ برمی‌گشت. */
  var d = new Date(Date.now() + _serverOffset);
  var h=d.getUTCHours(), m=d.getUTCMinutes(), s=d.getUTCSeconds();
  var el=document.getElementById('clock');
  if(el) el.textContent=(h<10?'0':'')+h+':'+(m<10?'0':'')+m+':'+(s<10?'0':'')+s;
}
syncTime();
setInterval(syncTime, 300000);
setInterval(updateClock, 1000);
updateClock();
<?php endif; ?>

// ─── Ticker ───────────────────────────────────────────────────
<?php if ($ticker): ?>
(function(){
  var t = document.getElementById('tick');
  /* فاصله‌ی پیش از تکرار = یک عرض صفحه، هرچقدر که هست */
  var vw = document.getElementById('c').offsetWidth || 1280;
  t.style.paddingRight = vw + 'px';

  var pos = 0;
  setInterval(function(){
    pos -= 1.5;
    if(pos < -t.offsetWidth/2) pos = 0;
    t.style.left = pos + 'px';
  }, 16);
})();
<?php endif; ?>

// ─── URL fix ─────────────────────────────────────────────────
function fixUrl(u) {
  if (!u) return '';
  return u.replace(/^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?/g, SERVER);
}

// ─── Playlist ─────────────────────────────────────────────────
function loadPlaylist() {
  var x = new XMLHttpRequest();
  x.open('GET', SERVER + '/api/v1/screens/' + CODE + '/playlist', true);
  x.timeout = 10000;
  x.onload = function() {
    try {
      var d = JSON.parse(x.responseText);
      if (d.success && d.data && d.data.items && d.data.items.length) {
        /* overlayهای پنجره‌دار استودیو — هر بار با پلی‌لیست تازه از نو
           بار می‌شوند تا پنجره‌ی حذف‌شده روی تابلو نماند. */
        if (window.TVOV) TVOV.load(d.data.overlays);
        pl = d.data.items; ci = 0; play(0);
      } else { setTimeout(loadPlaylist, 30000); }
    } catch(e) { setTimeout(loadPlaylist, 15000); }
  };
  x.ontimeout = x.onerror = function() { setTimeout(loadPlaylist, 15000); };
  x.send();
}

function makeSlide() {
  var div = document.createElement('div');
  div.className = 'slide';
  return div;
}

/* ترتیب مهم است: نسخهٔ پیشین هر دو را با هم (۵۰ms) شروع می‌کرد، پس
   اسلاید قبلی پیش از ظاهر شدن کاملِ تازه محو می‌شد. جمع دو opacity
   مدتی حدود ۵۰٪ می‌ماند و زیرشان سیاهی دیده می‌شد. حالا قبلی فقط بعد
   از تمام شدن محوشدن تازه کنار می‌رود. */
function swapSlide(newDiv) {
  var c = document.getElementById('c');
  c.appendChild(newDiv);
  setTimeout(function(){ newDiv.classList.add('on'); }, 20);
  if (curSlide) {
    var old = curSlide;
    setTimeout(function(){
      old.classList.remove('on');
      setTimeout(function(){
        /* ویدیویِ رفته باید صریح متوقف شود، وگرنه دیکودر ادامه می‌دهد
           و روی پلن سخت‌افزاری تصویرِ قبلی می‌ماند */
        var vs = old.getElementsByTagName ? old.getElementsByTagName('video') : [];
        for (var k = 0; k < vs.length; k++) {
          try { vs[k].pause(); } catch (e1) {}
          try { vs[k].removeAttribute('src'); vs[k].load(); } catch (e2) {}
        }
        if (old.parentNode) old.parentNode.removeChild(old);
      }, 600);
    }, 520);
  }
  curSlide = newDiv;
}

function play(i) {
  clearTimeout(tm);
  if (!pl.length) return;

  /* ساعت overlay را با شروع هر آیتم هم‌تراز کن. offset از جمع مدت
     آیتم‌های پیشین می‌آید — همان مبنایی که استودیو به‌کار برد. بی این،
     بافر شدن ویدیو کم‌کم ساعت را عقب می‌اندازد و پنجره‌ها جابه‌جا
     می‌شوند. */
  if (window.TVOV) {
    var _off = 0, _k, _d;
    for (_k = 0; _k < i && _k < pl.length; _k++) {
      _d = Number(pl[_k].duration);
      _off += (!_d || isNaN(_d) || _d < 1) ? 10 : _d;
    }
    TVOV.sync(_off);
  }

  var item = pl[i];
  var src  = fixUrl(item.file_url || item.src || item.file_path || item.url || '');
  var type = item.type || 'image';
  var dur  = (item.duration || 10) * 1000;
  var div  = makeSlide();

  /* آیتم بی‌نوع و بی‌آدرس پیش‌تر به شاخهٔ iframe می‌افتاد و یک مستطیل
     سیاه خالی روی تابلو می‌گذاشت تا نوبت آیتم بعد برسد. */
  if (!src && type !== 'dynamic') { setTimeout(nextItem, 50); return; }

  // ─ IMAGE ─
  if (type === 'image' || src.match(/\.(jpg|jpeg|png|gif|webp)(\?|$)/i)) {
    var img = new Image();
    img.style.cssText = 'width:100%;height:100%;object-fit:cover;display:block;';
    img.onerror = function() { setTimeout(nextItem, 500); };
    img.onload  = function() { div.appendChild(img); swapSlide(div); };
    img.src = src;
    tm = setTimeout(nextItem, dur);

  // ─ VIDEO ─
  /* multicast مستقیم اینجا با ویدیو یکی می‌شود: تلویزیون هتلی Tizen
     خودش udp:// را می‌خواند و سرور هیچ باری نمی‌گیرد. تا پیش از این،
     چنین آدرسی به شاخه‌ی iframe می‌افتاد و کانال اصلا پخش نمی‌شد. */
  } else if (type === 'video' || src.match(/\.(mp4|webm|ogv|mov)(\?|$)/i) ||
             src.match(/\.m3u8(\?|$)/i) ||
             src.indexOf('udp://') === 0 || src.indexOf('rtp://') === 0) {

    var vid = document.createElement('video');
    /* subtitle track for this media item. Deliberately not <track>:
       the Orsay profile runs on WebKit 534 which has no TextTrack, so
       cues are rendered from VTT by tv-subtitles.js instead and every
       profile behaves the same way. */
    if (window.TVSUB) TVSUB.attach(vid, item.subtitles);
    vid.style.cssText = 'width:100%;height:100%;display:block;background:#000;';
    // Samsung Tizen critical attributes
    vid.setAttribute('autoplay',       '');
    vid.setAttribute('muted',          '');
    vid.setAttribute('playsinline',    '');
    vid.setAttribute('webkit-playsinline', '');
    vid.setAttribute('preload',        'auto');
    // Samsung: این attribute مهمه
    vid.setAttribute('crossorigin',    'anonymous');
    vid.muted   = true;
    vid.loop    = false;

    // Samsung Tizen video events
    vid.oncanplaythrough = function() {
      tvPlay(vid);
    };
    vid.onended = nextItem;
    vid.onerror = function() {
      // Samsung: retry با delay
      setTimeout(nextItem, 1000);
    };

    // Samsung HLS: اگه native support باشه
    if (src.match(/\.m3u8/i) && vid.canPlayType('application/vnd.apple.mpegurl')) {
      vid.src = src;
    } else if (src.match(/\.m3u8/i)) {
      // برای Samsung قدیمی HLS - skip
      setTimeout(nextItem, 500);
      return;
    } else {
      vid.src = src;
    }

    div.appendChild(vid);
    /* اسلاید فقط با اولین فریم واقعی ظاهر می‌شود — وگرنه سرِ هر ویدیو
       یک مکث سیاه کوتاه دیده می‌شد (قبلی محو شده و تازه هنوز چیزی
       برای نشان دادن ندارد). */
    var swapped = false;
    function revealIt() { if (swapped) return; swapped = true; swapSlide(div); }
    vid.onplaying = revealIt;
    vid.load();
    // Samsung گاهی پخش خودکار را رد می‌کند؛ یک تلاش دوباره با تاخیر
    tvPlay(vid);
    setTimeout(function () { tvPlay(vid); }, 500);
    setTimeout(function () { if (!swapped) { revealIt(); } }, 2500);

    if (dur > 0 && dur < 7200000) tm = setTimeout(nextItem, dur);

  // ─ IFRAME ─
  } else {
    var ifr = document.createElement('iframe');
    ifr.src = src;
    ifr.style.cssText = 'width:100%;height:100%;border:0;background:#000;';
    ifr.setAttribute('sandbox', 'allow-scripts allow-same-origin');
    div.appendChild(ifr);
    swapSlide(div);
    tm = setTimeout(nextItem, dur);
  }
}

function nextItem() { ci = (ci+1) % pl.length; play(ci); }

// ─── Heartbeat ────────────────────────────────────────────────
function heartbeat() {
  var x = new XMLHttpRequest();
  x.open('POST', SERVER+'/api/v1/screens/'+CODE+'/heartbeat', true);
  x.setRequestHeader('Content-Type', 'application/json');
  x.timeout = 8000;
  x.onload = function() {
    try {
      var d = JSON.parse(x.responseText);
      var cmds = (d.data && d.data.commands) ? d.data.commands : [];

      /* پیام و تبلیغ: سرور همیشه می‌فرستاد و این پروفایل دورش می‌ریخت */
      if (window.TVMSG) TVMSG.enqueue(d.data && d.data.messages);

      /* تغییر پلی‌لیست بدون فرمان دستی — توضیح کامل در orsay_tv.php */
      if (d.data && d.data.playlist_id != null) {
        var sig = String(d.data.playlist_id) + ':' + String(d.data.playlist_rev || '');
        if (__plSig === null)   { __plSig = sig; }
        else if (sig !== __plSig) { __plSig = sig; loadPlaylist(); }
      }
      for (var i=0; i<cmds.length; i++) {
        if (cmds[i].command==='reload') loadPlaylist();
        if (cmds[i].command==='reboot') window.location.reload();
        /* اضطراری از همان مسیرِ آزموده پخش فوری می‌رود. تا پیش از این
           فقط پروفایل Orsay این فرمان را می‌شناخت، پس اعلان تخلیه روی
           این تلویزیون‌ها هرگز دیده نمی‌شد. */
        if (cmds[i].command==='instant_media' || cmds[i].command==='emergency') showInstant(cmds[i].data);
        if (cmds[i].command==='clear_instant') clearInstant();
      }
    } catch(e) {}
  };
  x.send(JSON.stringify({version:'samsung-tizen-'+tizenVer, item:ci}));
}
setInterval(heartbeat, 15000);

// ─── Instant broadcast ────────────────────────────────────────
var instTm = null;
function showInstant(data) {
  clearInstant();
  var ov = document.createElement('div');
  ov.id = 'inst-ov';
  ov.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;z-index:9999;background:#000;display:flex;align-items:center;justify-content:center;';
  var c = document.getElementById('c');

  if (data.type==='image') {
    ov.innerHTML = '<img src="'+fixUrl(data.content)+'" style="max-width:100%;max-height:100%;object-fit:contain;">';
  } else if (data.type==='video') {
    ov.innerHTML = '<video src="'+fixUrl(data.content)+'" autoplay muted playsinline style="max-width:100%;max-height:100%;" onended="clearInstant()"></video>';
  } else if (data.type==='text') {
    var t={text:'',color:'#fff',bg:'#000'};
    try { t=JSON.parse(data.content); } catch(e) { t.text=data.content; }
    ov.style.background=t.bg||'#000';
    ov.innerHTML='<div style="font-size:80px;font-weight:900;color:'+(t.color||'#fff')+';text-align:center;padding:60px;">'+(t.text||'')+'</div>';
  }
  c.appendChild(ov);
  var dur=parseInt(data.duration)||30;
  if(dur>0) instTm=setTimeout(clearInstant, dur*1000);
}
function clearInstant() {
  clearTimeout(instTm);
  var el=document.getElementById('inst-ov');
  if(el && el.parentNode) el.parentNode.removeChild(el);
}

// ─── Activation ──────────────────────────────────────────────
function doActivate() {
  var code=(document.getElementById('act-inp').value||'').toUpperCase().trim();
  var msg=document.getElementById('act-msg');
  if(!code||code.length!==6){msg.textContent='کد ۶ کاراکتر وارد کنید';return;}
  msg.style.color='#94a3b8'; msg.textContent='در حال اتصال...';
  var x=new XMLHttpRequest();
  x.open('POST',SERVER+'/player/activate',true);
  x.setRequestHeader('Content-Type','application/json');
  x.timeout=10000;
  x.onload=function(){
    var d={}; try{d=JSON.parse(x.responseText);}catch(e){}
    if(d.success){
      msg.style.color='#22c55e'; msg.textContent='✅ موفق!';
      setTimeout(function(){window.location.reload();},1200);
    } else {
      msg.style.color='#ef4444'; msg.textContent=d.message||'کد نامعتبر';
    }
  };
  x.ontimeout=x.onerror=function(){
    msg.style.color='#f59e0b'; msg.textContent='خطا: '+SERVER;
  };
  x.send(JSON.stringify({activation_code:code, screen_code:CODE}));
}

// Samsung Remote: Enter (keyCode 13) + Return (keyCode 10009)
// وقتی صفحه‌کلید عددیِ tv-activate.js فعال است، کلیدها مال اوست.
document.addEventListener('keydown', function(e) {
  if (window.__tvaOwnsKeys) return;
  if (e.keyCode===13 || e.keyCode===10009) {
    var a=document.getElementById('act');
    if(a) doActivate();
  }
});

// ─── Start ────────────────────────────────────────────────────
<?php if (($screen['status']??'') === 'active'): ?>
syncTime();
loadPlaylist();
heartbeat();
<?php endif; ?>
</script>
<!-- صفحه‌کلید عددی فعال‌سازی با ریموت (همه‌ی مدل‌ها) -->
<script src="/assets/js/tv-activate.js"></script>
<script src="/assets/js/tv-messages.js"></script>
<script src="/assets/js/tv-subtitles.js"></script>
<script src="/assets/js/tv-overlays.js"></script>
</body>
</html>
