<?php
/**
 * Hotel Media Player — Samsung Orsay/Maple Profile (نسل ۲۰۱۳، پیش از Tizen)
 *
 * چرا جدا از samsung_tv.php:
 *   تلویزیون‌های هتلیِ خانواده‌ی HG..AE690 (ProductCap = Y2013) موتور Maple
 *   روی WebKit ~۵۳۴ دارند، نه Tizen WebEngine. سه فرقِ مرگبار با پروفایل Tizen:
 *     • object-fit از WebKit 537 آمده — اینجا نیست. برای همین تصویر با
 *       background-size:cover (که از WebKit 527 هست) نمایش داده می‌شود، نه <img object-fit>.
 *     • HLS/m3u8 و udp/rtp و AVPlay نیست — فقط تصویر و MP4/WebM مستقیم.
 *     • webapis.js/AVPlay وجود ندارد — حذف شد.
 *   ES5 خالص و بدون classList (برای اطمینان opacity مستقیم ست می‌شود).
 *   مرجع تفکیک دو خانواده: docs/TV-COMPAT-SIGNAGE.md
 */
$s = json_decode($screen['settings'] ?? '{}', true) ?: [];
$ticker  = $s['ticker_text'] ?? '';
$logoUrl = $s['logo_url']    ?? '';
$logoPos = $s['logo_position'] ?? 'bottom-right';
/* پیش‌فرض روشن: کلید نبودن یعنی «تنظیم نشده»، نه «خاموش». روی
   صفحه‌های واقعی این هتل ستون settings خالی بود و با !empty هیچ
   تلویزیونی ساعت نداشت بدون اینکه کسی آن را خاموش کرده باشد. */
/* ساعت به درخواستِ اپراتور از نمایش حذف شد: مقدار ثابت false است و
   کلیدِ show_clock در تنظیماتِ صفحه هم دیگر آن را روشن نمی‌کند. */
$clk     = false;
$posMap  = ['bottom-right'=>'bottom:14px;right:14px','bottom-left'=>'bottom:14px;left:14px',
            'top-right'=>'top:14px;right:14px','top-left'=>'top:14px;left:14px'];
/* صفحهٔ آماده: وقتی هیچ برنامهٔ فعالی برای این صفحه نیست (مثلاً بیرون از
   بازهٔ ساعت‌های پخش تبلیغات)، به‌جای رهاکردنِ آخرین فریم — که روی تلویزیون
   «خاموش/سیاه» دیده می‌شود — یک صفحهٔ روشن نشان داده می‌شود. متنش از
   تنظیمات صفحه (idle_title / idle_sub) قابل تغییر است. */
$idleTitle = trim((string)($s['idle_title'] ?? '')) ?: 'به هتل خوش آمدید';
$idleSub   = trim((string)($s['idle_sub'] ?? ''));
?><!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<?php /* width=device-width نه یک عدد ثابت.
        این تلویزیون‌ها رزولوشن یکسانی ندارند: همین مدل در سایت واقعی
        screen.width را ۱۲۸۰ گزارش می‌کند، نه ۱۹۲۰. با چیدمان ثابتِ
        ۱۹۲۰ روی صفحه‌ی ۱۲۸۰ و overflow:hidden، فقط گوشه‌ی بالا-چپِ
        تصویر دیده می‌شود و ویدیو بریده به نظر می‌رسد. */ ?>
<meta name="viewport" content="width=device-width">
<title>Hotel Media — Samsung Orsay</title>
<style>
*{margin:0;padding:0;box-sizing:border-box;}
/* درصد به‌جای پیکسل ثابت — چیدمان با هر رزولوشنی که تلویزیون
   گزارش کند جور درمی‌آید. درصد از WebKit خیلی قدیمی هم کار می‌کند. */
<?php /* ── چرا یک کلاس جدا برای «ویدیو روی صفحه است» ──────────────────
        روی Orsay/Maple ویدیو را خودِ سخت‌افزار روی یک «پلنِ ویدیو»
        رمزگشایی می‌کند که *زیرِ* تمام لایهٔ HTML می‌نشیند. مرورگر
        صفحه را روی آن سوار می‌کند. پس هر پیکسلِ ماتی که روی ناحیهٔ
        ویدیو کشیده شود — از جمله پس‌زمینهٔ خودِ body — تصویر را
        می‌پوشاند و فقط صدا می‌ماند. دقیقا همان «صدا می‌آمد ولی تصویر
        سیاه بود».
        پس تا وقتی ویدیو پخش می‌شود body شفاف می‌شود تا پلن دیده شود،
        و به محض رفتن به تصویر یا متن دوباره سیاه می‌شود (وگرنه سر
        تعویض اسلاید سفیدی دیده می‌شود). */ ?>
body,html{width:100%;height:100%;overflow:hidden;background:#000;}
html.on-video,html.on-video body,html.on-video #c{background:transparent;}
#c{position:relative;width:100%;height:100%;}
/* opacity مستقیم ست می‌شود؛ transition خودش انیمیت می‌کند (بدون classList) */
<?php /* overflow پنهان لازم است: در حالت «پر کردن صفحه» ویدیو عمدا
        بزرگ‌تر از صحنه می‌شود و باید همین‌جا بریده شود، نه اینکه روی
        تیکر و لوگو بیفتد. */ ?>
/* پس‌زمینه عمدا شفاف است، نه مشکی. اسلاید تازه روی قبلی محو می‌شود؛
   اگر خودش هم مشکی باشد، در میانهٔ انیمیشن نیمی از تصویر قبلی را
   می‌پوشاند و سر هر تعویض یک تیرگیِ کوتاه دیده می‌شود. سیاهی از body
   می‌آید که همیشه زیر همه است. */
.slide{position:absolute;top:0;left:0;width:100%;height:100%;opacity:0;background:transparent;overflow:hidden;
       -webkit-transition:opacity .5s;transition:opacity .5s;}
/* تصویر با background-size:cover — چون object-fit روی Maple نیست */
.slide-img{width:100%;height:100%;background-repeat:no-repeat;background-position:center center;
           -webkit-background-size:cover;background-size:cover;}
<?php /* `position` و `z-index` عمدا اینجا نیست. دادنِ z-index به ویدیو
        روی این نسل یک «لایهٔ ترکیب‌شدهٔ HTML» می‌سازد و مرورگر تلاش
        می‌کند قاب‌ها را خودش بکشد؛ نتیجه تصویرِ سیاه با صدای سالم
        است. ویدیو باید در جریان عادی بماند تا پلنِ سخت‌افزاری کار
        خودش را بکند. به همین دلیل هم `.slide-bg` دیگر زیر ویدیو
        گذاشته نمی‌شود — روی پلنِ سخت‌افزاری «زیر» وجود ندارد. */ ?>
.slide video{width:100%;height:100%;display:block;background:transparent;}
.slide iframe{width:100%;height:100%;border:0;}
<?php /* اگر تنظیماتِ صفحه متنی نداشته باشد پنهان شروع می‌شود، ولی متنِ
        پلی‌لیست که رسید startTicker خودش نمایانش می‌کند.

        z-index صریح لازم است: زیرنویس و ساعت و لوگو داخل #c و *قبل از*
        اسلایدها در DOM هستند، پس اسلایدِ ویدیو که position دارد رویشان
        می‌افتاد و زیرنویس زیر ویدیو گم می‌شد. */ ?>
#ticker{position:absolute;z-index:60;bottom:0;left:0;width:100%;height:40px;background:rgba(0,0,0,.8);overflow:hidden;<?= $ticker?'':'display:none;'?>}
<?php /* فاصله‌ی پیش از تکرار متن تیکر را JS از عرض واقعی صفحه ست
        می‌کند؛ عدد ثابت روی صفحه‌ی باریک‌تر شکاف بی‌جا می‌ساخت. */ ?>
#tick{position:absolute;top:0;height:40px;white-space:nowrap;font:600 19px/40px Arial,sans-serif;color:#fff;}
#logo{position:absolute;z-index:60;<?= $posMap[$logoPos]??$posMap['bottom-right'] ?>;opacity:.85;<?= $logoUrl?'':'display:none;'?>}
#logo img{width:120px;}
<?php /* لوگوی پلی‌لیست همیشه بالا-چپ می‌نشیند و پس‌زمینه ندارد؛
        روی تصویر روشن هم باید خوانا بماند، پس یک سایه‌ی نرم دارد.
        z-index بالاتر از اسلایدهاست تا با عوض شدن تصویر نپرد. */ ?>
#brand{position:absolute;top:14px;left:14px;z-index:60;display:none;}
#brand img{width:110px;display:block;
           -webkit-filter:drop-shadow(0 2px 6px rgba(0,0,0,.55));}
<?php /* دمای هوا: بالا-راست، شفاف. عمدا بدون کادر توپر — روی تیزر
        تبلیغاتی یک مستطیل مشکی مثل خرابی دیده می‌شود. */ ?>
#wx{position:absolute;top:14px;right:14px;z-index:60;display:none;
    color:#fff;font-family:Tahoma,Arial,sans-serif;
    text-shadow:0 2px 6px rgba(0,0,0,.8),0 0 2px rgba(0,0,0,.9);
    -webkit-transition:opacity .6s;transition:opacity .6s;opacity:0;}
#wx-t{font-size:34px;font-weight:700;line-height:1;}
#wx-s{font-size:15px;margin-top:4px;opacity:.9;}
<?php /* ساعت از بالا-راست به پایین-راست رفت: جای بالا-چپ حالا لوگوی
        همیشگی است و دو عنصر روی هم می‌افتادند. بالای نوار تیکر
        می‌نشیند تا وقتی تیکر روشن است پشتش پنهان نشود. */ ?>
<?php /* عنصر #clock همیشه با display:none رندر می‌شود — حذفِ نمایشِ
        ساعت به درخواستِ اپراتور. */ ?>
#clock{position:absolute;z-index:60;bottom:54px;right:14px;padding:7px 16px;background:rgba(0,0,0,.55);border-radius:8px;font:700 28px/1 monospace;color:#fff;<?= $clk?'':'display:none;'?>}
<?php /* تابلوی پرواز — با table نه flex: روی WebKit ماپل flex نسخه‌ی
        قدیمی است و ستون‌ها جابه‌جا می‌شوند. واحدها درصدی‌اند تا روی
        ۱۲۸۰ و ۱۹۲۰ هر دو درست بنشیند. */ ?>
<?php /* اندازه‌ها em هستند و font-size پایه را JS از عرض واقعی صحنه ست
        می‌کند. عمدا vw استفاده نشده: واحد viewport روی این نسل ماپل
        تضمین‌شده نیست و اگر پشتیبانی نشود، متن به اندازه‌ی پیش‌فرض
        مرورگر می‌افتد و جدول روی تلویزیون ریز و ناخوانا می‌شود. */ ?>
.fb{width:100%;height:100%;background:#071018;padding:3% 4%;color:#e2e8f0;
    font-family:Tahoma,Arial,sans-serif;font-size:20px;}
.fb-h{font-size:1.7em;font-weight:700;color:#fff;margin-bottom:2%;
      border-bottom:2px solid rgba(255,255,255,.18);padding-bottom:1.2%;}
.fb-tb{width:100%;border-collapse:collapse;font-size:1.05em;}
.fb-tb td{padding:1.1% 0.6%;border-bottom:1px solid rgba(255,255,255,.08);
          white-space:nowrap;overflow:hidden;}
.fb-t{font-weight:700;color:#fff;width:16%;}
.fb-new{color:#f59e0b;margin-right:8px;font-size:.8em;}
.fb-n{width:14%;color:#93c5fd;}
.fb-a{width:28%;}
.fb-lg{width:1em;height:1em;vertical-align:middle;margin-left:8px;}
.fb-c{width:18%;color:#fff;}
.fb-s{width:24%;text-align:left;}
#act{position:absolute;top:0;left:0;width:100%;height:100%;background:#09090f;text-align:center;}
#act-box{position:absolute;top:50%;left:50%;margin:-160px 0 0 -190px;width:380px;background:#111;border-radius:16px;padding:40px;}
#act-inp{font:700 28px/1 monospace;letter-spacing:12px;padding:14px;width:100%;background:#0d0d14;border:2px solid rgba(26,122,196,.4);border-radius:12px;color:#fff;text-align:center;text-transform:uppercase;}
#act-btn{width:100%;margin-top:14px;padding:15px;font-size:17px;background:#1a7ac4;color:#fff;border:0;border-radius:12px;cursor:pointer;}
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
  <?php /* لوگوی پلی‌لیست — منبعش از /playlist می‌آید، پس اینجا خالی
           ساخته می‌شود و JS پرش می‌کند. onerror مخفی‌اش می‌کند تا یک
           آدرس خراب، آیکن شکسته‌ی گوشه‌ی تابلو نشود. */ ?>
  <div id="brand"><img id="brand-img" src="" alt=""></div>
  <div id="wx"><div id="wx-t">--°</div><div id="wx-s"></div></div>
  <div id="clock">--:--</div>
  <div id="ticker"><div id="tick"><span class="tk"><?= e($ticker) ?>&nbsp;&nbsp;&nbsp;&nbsp;</span><span class="tk"><?= e($ticker) ?>&nbsp;&nbsp;&nbsp;&nbsp;</span></div></div>
  <?php endif; ?>
</div>

<script>
/* ES5 خالص — Maple/WebKit 534. نه const/let، نه arrow، نه template literal،
   نه fetch/Promise، نه classList. */
/* reload() روی مرورگر این تلویزیون‌ها می‌تواند همان صفحه را از کش
   داخلی خودش بردارد — سرور هم no-store می‌فرستد ولی مرورگرِ ماپل
   همیشه رعایتش نمی‌کند. با یک پارامتر یکتا، آدرس دیگری می‌شود و
   ناچار از سرور می‌گیرد. */
function hardReload() {
  var u = window.location.pathname + '?_bound=1&r=' +
          (new Date().getTime()) + '' + Math.floor(Math.random() * 1000);
  window.location.href = u;
}

function tvPlay(el) {
  if (!el || !el.play) return;
  try { el.play(); } catch (e) {}
}

/* overlayها (لوگو، آب‌وهوا، ساعت، تیکر) را دوباره نمایان می‌کند.
   وقتی پلن سخت‌افزاری ویدیو تمام‌صفحه می‌شود و برمی‌گردد، بعضی
   مدل‌های Orsay استایل عناصر را دست‌نخورده نگه می‌دارند ولی بعضی
   ری‌پینت لازم دارند؛ این یک no-op بی‌ضرر روی مدل‌های سالم است. */
function reassertOverlays() {
  var ids = ['brand', 'wx', 'clock', 'ticker'];
  for (var i = 0; i < ids.length; i++) {
    var e = document.getElementById(ids[i]);
    if (!e) continue;
    /* فقط آن‌هایی که محتوا دارند دوباره نشان داده می‌شوند — ساعت و
       تیکر خودشان با display:none شروع می‌شوند اگر خاموش باشند. */
    if (e.getAttribute('data-off') === '1') continue;
    if (e.style.display === 'none' && e.getAttribute('data-shown') !== '1') continue;
    var z = e.style.zIndex;
    e.style.zIndex = '';
    e.style.zIndex = z || '60';
  }
}

/* جلوگیری از تمام‌صفحهٔ بومیِ پلیر سخت‌افزاری. علت باگِ گزارش‌شده:
   دوبار EXIT روی ریموت، ویدیو را روی پلنِ سخت‌افزاری تمام‌صفحه
   می‌کرد و overlayهای HTML زیرش گم می‌شدند. */
function guardFullscreen(v) {
  if (!v) return;
  /* ── چرا سقف تلاش ────────────────────────────────────────────────
     پلیر سخت‌افزاری سامسونگ گاهی بعد از هر بار بافر شدن دوباره وارد
     تمام‌صفحه می‌شود. نسخهٔ قبل بی‌قیدوشرط هر بار بیرونش می‌آورد، و
     روی تابلوی واقعی این تبدیل به یک کشمکش می‌شد: ورود، خروج، ورود…
     و هر خروج یک پرش سیاه روی تصویر می‌گذاشت («هر چند ثانیه صفحه
     سیاه می‌شود»). حالا حداکثر سه بار و با فاصلهٔ دست‌کم دو ثانیه
     تلاش می‌شود؛ اگر تلویزیون اصرار داشت، تصویر تمام‌صفحه بماند
     بهتر از چشمک‌زدن دائمی است (فقط overlayها زیر آن پنهان می‌شوند). */
  var tries = 0, lastTry = 0;
  function exitFs() {
    var now = (new Date()).getTime();
    if (tries >= 3 || (now - lastTry) < 2000) { reassertOverlays(); return; }
    tries++; lastTry = now;
    try { if (v.webkitExitFullscreen)      v.webkitExitFullscreen(); } catch (e) {}
    try { if (v.webkitExitFullScreen)      v.webkitExitFullScreen(); } catch (e) {}
    try { if (document.webkitExitFullscreen) document.webkitExitFullscreen(); } catch (e) {}
    reassertOverlays();
  }
  /* نام رویداد روی وبکیت تلویزیون‌ها فرق می‌کند؛ به همه گوش می‌دهیم */
  if (v.addEventListener) {
    v.addEventListener('webkitbeginfullscreen', function(){ __fs++; exitFs(); }, false);
    v.addEventListener('webkitfullscreenchange', reassertOverlays, false);
    v.addEventListener('fullscreenchange', reassertOverlays, false);
  }
  /* صفت‌هایی که ورود خودکار به تمام‌صفحه را مهار می‌کنند */
  try { v.setAttribute('webkit-playsinline', ''); } catch (e) {}
  try { v.setAttribute('playsinline', ''); } catch (e) {}
  try { v.controls = false; } catch (e) {}
  try { v.removeAttribute('controls'); } catch (e) {}
}

/* WebKit 537.42 روی Maple ویدیو را با عرض/ارتفاع درصدی مقیاس نمی‌دهد؛
   آن را در اندازه‌ی ذاتی فایل می‌کشد. یک کلیپ 848×480 روی صحنه‌ی
   1280×720 حدود یک‌سومِ صفحه را خالی می‌گذاشت. پس اندازه را همیشه
   به پیکسل و از خودِ صحنه می‌دهیم، هم روی style هم روی attribute
   (این نسخه attribute را ترجیح می‌دهد). */
function sizeVideo(v, item) {
  if (!v) return;
  var c = document.getElementById('c');
  var w = (c && c.offsetWidth)  || screen.width  || 1280;
  var h = (c && c.offsetHeight) || screen.height || 720;

  /* ── پر کردن صفحه ───────────────────────────────────────────
     ویدیو را بزرگ‌تر از صحنه می‌کنیم تا کوچک‌ترین بُعدش صحنه را
     بپوشاند، و با حاشیه‌ی منفی وسط‌چین می‌کنیم؛ اسلاید overflow
     پنهان دارد پس اضافه بریده می‌شود.

     ابعاد از سرور می‌آید نه از خود ویدیو: `videoWidth` روی موتور
     ماپل غلط است (برای فایل ۸۴۸×۴۸۰ مقدار ۸۴۸×۸۴۸ داد). اگر سرور
     هم ابعاد نداشته باشد — رسانه‌ی قدیمی که probe نشده — به حالت
     «جا شدن کامل» برمی‌گردیم. بدون این بازگشت، با نسبت حدسی تصویر
     بد بریده می‌شد و کسی نمی‌فهمید چرا. */
  var mw = item ? parseInt(item.media_width  || 0, 10) : 0;
  var mh = item ? parseInt(item.media_height || 0, 10) : 0;
  /* ── چرا پیش‌فرض دیگر contain نیست ───────────────────────────────
     تابلوی تبلیغاتی باید پر شود؛ نوار سیاه دور ویدیو روی تابلوی هتل
     مثل خرابی دیده می‌شود. روی سرور واقعی هیچ آیتمی `fit_mode` را
     صریح ست نکرده بود و ابعاد رسانه هم به پلیر نمی‌رسید، پس هر
     ویدیو letterbox می‌شد — همان «تمام‌صفحه نیست» که گزارش شد.
     حالا پیش‌فرض پر کردن است و اپراتور می‌تواند برای یک آیتم خاص
     (مثلا پوستری که نباید بریده شود) `contain` را انتخاب کند. */
  var fit = item && item.fit_mode ? item.fit_mode : 'cover';

  /* ── چیدنِ ویدیو، همیشه وسط‌چین و با مقیاسِ پلن ────────────────────
     هر دو حالت (پر کردن و جا شدن) از یک جا می‌گذرند تا PLANE_SCALE
     جایی از قلم نیفتد. قبلا حالت بازگشتی اصلا وسط‌چین نمی‌شد و فقط
     عرض و ارتفاع می‌گرفت؛ با مقیاس، همان یعنی ویدیوی چسبیده به
     گوشهٔ بالا-چپ. */
  function place(tw, th) {
    var ps = planeScale();
    tw = Math.ceil(tw * ps);
    th = Math.ceil(th * ps);
    v.setAttribute('width',  tw);
    v.setAttribute('height', th);
    v.style.width      = tw + 'px';
    v.style.height     = th + 'px';
    v.style.position   = 'absolute';
    v.style.left       = '50%';
    v.style.top        = '50%';
    v.style.marginLeft = (-Math.round(tw / 2)) + 'px';
    v.style.marginTop  = (-Math.round(th / 2)) + 'px';
  }

  if (fit === 'cover' && mw > 0 && mh > 0) {
    var scale = Math.max(w / mw, h / mh);
    place(mw * scale, mh * scale);
    return;
  }

  place(w, h);
}

/* ── پس‌زمینهٔ پشت ویدیو: روی این نسل ممکن نیست ───────────────────
   اینجا تا امروز لایه‌ای ساخته می‌شد تا نوارهای خالیِ کنارِ ویدیویی
   که نسبتش با صفحه یکی نیست پر شود. روی Orsay/Maple اصلا شدنی نیست:
   ویدیو روی پلنِ سخت‌افزاری *زیرِ* کل لایهٔ HTML رمزگشایی می‌شود، پس
   چنین لایه‌ای زیر ویدیو نمی‌رود بلکه رویش می‌افتد و تصویر را
   می‌خورد — همان تابلوی سیاه با صدای سالم. نوار خالی حالا سیاهِ خودِ
   تلویزیون است. مقدارها نگه داشته می‌شوند چون /playlist می‌فرستدشان
   و پروفایل‌های دیگر (مرورگرهای تازه) از آن‌ها استفاده می‌کنند. */
var BACKDROP = null;   // از /playlist می‌آید
var VIDEO_FIT = 'fit';

/* هر بار که این صفحه عوض می‌شود این عدد هم باید عوض شود — در ضربان
   گزارش می‌شود و تنها راه فهمیدن اینکه تلویزیون کد تازه را گرفته یا
   نسخه‌ی کش‌شده‌ی خودش را اجرا می‌کند. */
<?php
/* ── شناسهٔ نسخهٔ کدی که روی دستگاه اجرا می‌شود ────────────────────
   این مقدار دست‌نویس بود و با هر اصلاح به‌روز نمی‌شد. نتیجه: دستگاه
   در ضربان نسخهٔ ماه‌ها پیش را گزارش می‌کرد و من یک بار نزدیک بود
   اشتباه نتیجه بگیرم که تلویزیون کد تازه را نگرفته. حالا به فایل
   VERSION گره خورده، پس هر استقرار خودش عوضش می‌کند. */
$__build = @file_get_contents(ROOT_PATH . '/VERSION');
$__build = $__build !== false && trim($__build) !== '' ? trim($__build) : '0';

/* ── مقیاس پلنِ ویدیو ─────────────────────────────────────────────
   روی بعضی Orsayها بومِ مرورگر ۱۲۸۰×۷۲۰ است ولی پنل ۱۹۲۰×۱۰۸۰؛
   لایهٔ HTML را خودِ تلویزیون بزرگ می‌کند (پس تصویرها درست پر
   می‌شوند) ولی پلنِ سخت‌افزاریِ ویدیو مختصات را پیکسلِ فیزیکی
   می‌گیرد. حاصل: ویدیو وسطِ صفحه با نوار سیاه دور تا دور — همان
   «از هر طرف ۲۰ سانت مشکی».
   جاوااسکریپت اندازهٔ واقعی پنل را نمی‌بیند (screen.width هم ۱۲۸۰
   می‌گوید)، پس نسبت را از فیلد resolution خود صفحه می‌گیریم و
   خودکار حساب می‌کنیم (پنل Full HD با بومِ ۷۲۰p ← ۱٫۵). اگر
   اپراتور `plane_scale` را دستی داده باشد همان اولویت دارد. */
$__pscale = isset($settings['plane_scale']) ? (float)$settings['plane_scale'] : 0.0;
if ($__pscale < 0 || $__pscale > 3) $__pscale = 0.0;

/* پنلِ فیزیکی از فیلد resolution؛ اگر خالی/نامعتبر باشد خودکار خاموش
   می‌ماند و همان ۱ (دست‌نزن) استفاده می‌شود. */
$__panelW = 0; $__panelH = 0;
if (preg_match('/(\d{3,4})\s*[x×]\s*(\d{3,4})/u', (string)($screen['resolution'] ?? ''), $__pm)) {
    $__panelW = (int)$__pm[1];
    $__panelH = (int)$__pm[2];
}
?>
var PAGE_BUILD  = <?= json_encode($__build) ?>;
var PLANE_SCALE = <?= json_encode($__pscale) ?>;   /* ۰ = خودکار */
var PANEL_W = <?= (int)$__panelW ?>, PANEL_H = <?= (int)$__panelH ?>;

/* نسبتِ پنل به بوم — فقط وقتی پنل هم‌نسبت و بزرگ‌تر است
   (۱۲۸۰×۷۲۰ روی پنل Full HD ← ۱٫۵). ناهم‌نسبت‌ها دست‌نخورده. */
function planeScale() {
  if (PLANE_SCALE > 0) return PLANE_SCALE;
  var c = document.getElementById('c');
  var cw = (c && c.offsetWidth) || 0;
  var ch = (c && c.offsetHeight) || 0;
  if (!cw || !ch || !PANEL_W || !PANEL_H) return 1;
  var sx = PANEL_W / cw, sy = PANEL_H / ch;
  if (sx < 1.05 || sy < 1.05) return 1;
  if (Math.abs(sx - sy) > 0.1) return 1;
  var s = (sx + sy) / 2;
  if (s < 1) s = 1;
  if (s > 3) s = 3;
  return Math.round(s * 100) / 100;
}

var SERVER = window.location.origin;
var CODE   = '<?= e($screen['code']??'') ?>';
var __plSig = null;   /* امضای پلی‌لیستِ در حال پخش */
var pl = [], ci = 0, tm = null, curSlide = null;
/* عيب‌يابيِ پرشِ ويديو — در ضربان گزارش مي‌شود */
var __adv = '', __ev = '', __t1 = -1, __t3 = -1, __pw = 0, __fs = 0, __hist = '';
function _sec(v) { v = Number(v) || 0; return Math.round(v * 10) / 10; }
/* نگهبانِ پیشرفتِ ویدیو. بیرون از play() است تا با عوض‌شدن آیتم حتما
   خاموش شود؛ نگهبانِ آیتمِ رفته اگر زنده بماند آیتمِ تازه را رد می‌کند. */
var progTimer = null;
function stopProg() { if (progTimer) { clearInterval(progTimer); progTimer = null; } }
<?php
/* مقدار اولیه از همین رندر، نه صفر.
   با صفر، تا رسیدن اولین پاسخِ /api/v1/time ساعتِ خودِ تلویزیون روی
   تابلو بود — و اگر آن درخواست شکست می‌خورد (شبکهٔ بسته، سرور بالا
   نیامده) ساعتِ غلط برای همیشه می‌ماند، بی‌هیچ نشانه‌ای. اینجا ساعتِ
   دیواریِ سرور به‌صورت «UTC ساختگی» تزریق می‌شود، همان قالبی که
   updateClock می‌خواند. */
$__wall = (time() + (int)(new \DateTimeImmutable('now'))->getOffset()) * 1000;
?>
var _serverOffset = <?= $__wall ?> - Date.now();

// ─── Server time ─────────────────────────────────────────────
/* ── ساعت کاملا از سرور ───────────────────────────────────────────
   اشکالی که روی تابلوی هتل دیده شد: ساعت ۳:۳۰ عقب بود. زمان درست از
   سرور می‌آمد، ولی فقط به‌صورت «لحظه» (unix timestamp)؛ بعد برای
   نوشتنش getHours() صدا زده می‌شد و آن تابع منطقهٔ زمانیِ *خودِ
   تلویزیون* را به‌کار می‌برد. تلویزیون روی UTC بود، پس ساعتِ UTC
   نمایش داده می‌شد.

   حالا اختلاف منطقهٔ زمانیِ سرور هم گرفته می‌شود و ساعتِ دیواریِ سرور
   به‌شکل «UTC ساختگی» نگه داشته می‌شود؛ خواندنش با getUTC* است، پس
   منطقهٔ زمانیِ دستگاه هیچ اثری ندارد. تلویزیون می‌تواند تاریخش
   ۲۰۱۲ باشد و ساعت باز درست بماند. */
var _clockReady = false;

function syncTime() {
  var x = new XMLHttpRequest();
  x.open('GET', SERVER + '/api/v1/time', true);
  x.onload = function() {
    try {
      var d = JSON.parse(x.responseText);
      if (d.success) {
        var off = (typeof d.offset === 'number') ? d.offset : 0;
        _serverOffset = (d.timestamp + off) * 1000 - Date.now();
        _clockReady = true;
        updateClock();
      }
    } catch (e) {}
  };
  x.send();
}
<?php /* این بلوک دیگر پشت شرط PHP نیست. قبلا اگر تنظیماتِ صفحه در
        لحظه‌ی رندر خالی بود، خودِ تابعِ ساعت داخل صفحه چاپ نمی‌شد و
        هیچ کدی در زمان اجرا نمی‌توانست ساعت را روشن کند — روشن‌کردنش
        نیاز به ویرایش دیتابیس و بارگذاری دوباره‌ی صفحه داشت. */ ?>
function updateClock() {
  var el = document.getElementById('clock');
  if (!el) return;
  /* getUTC* عمدی است، نه getHours: مقدار نگه‌داشته‌شده ساعتِ دیواریِ
     سرور است که در قالب UTC جا زده شده. با getHours، منطقهٔ زمانیِ
     تلویزیون دوباره روی آن اعمال می‌شد و همان خطای ۳:۳۰ برمی‌گشت. */
  var d = new Date(Date.now() + _serverOffset);
  var h = d.getUTCHours(), m = d.getUTCMinutes(), s = d.getUTCSeconds();
  el.textContent = (h<10?'0':'')+h+':'+(m<10?'0':'')+m+':'+(s<10?'0':'')+s;
}
setInterval(syncTime, 300000);
setInterval(updateClock, 1000);
updateClock();

// ─── Ticker ───────────────────────────────────────────────────
/* نوار زیرنویس: پیوسته، بدون «برگشت به اول».
   نسخهٔ قبل به اندازهٔ *نصفِ عرض کل* جلو می‌رفت که با عرضِ یک تکرارِ
   متن برابر نیست؛ پایانِ هر چرخه یک پرش و «شروع از اول» دیده می‌شد.
   حالا چند نسخهٔ یکسان از متن روی نوار است و حرکت دقیقا به اندازهٔ
   *یک نسخه* می‌چرخد، پس لحظهٔ چرخش همان تصویرِ قبلی است.
   جهت: چپ به راست — از «منهای یک دوره» شروع و به صفر می‌رسد. */
var _tickTimer = null;
var _tickText  = null;   /* متنی که همین حالا روی نوار است */
var _tickOne   = '';     /* یک نسخهٔ آماده: متنِ ایمن‌شده + فاصلهٔ تکرار */
var _tickOn    = false;  /* حرکت در جریان است؟ */

/* نوار را با n نسخه از متن می‌سازد */
function tvTickerBuild(txt, n) {
  var t = document.getElementById('tick');
  if (!t) return;
  _tickOne = TV_esc(txt) + '&nbsp;&nbsp;&nbsp;&nbsp;';
  var html = '', i;
  for (i = 0; i < n; i++) html += '<span class="tk">' + _tickOne + '</span>';
  t.innerHTML = html;
  _tickText = txt;
}

function tvTickerStop() {
  if (_tickTimer) { clearInterval(_tickTimer); _tickTimer = null; }
  var t = document.getElementById('tick');
  if (t) {
    t.style.webkitAnimation = 'none';
    t.style.animation = 'none';
  }
  _tickOn = false;
}

function startTicker(txt) {
  var t = document.getElementById('tick');
  var w = document.getElementById('ticker');
  if (!t || !w) return;

  /* متنِ تازه از پلی‌لیست: فقط اگر واقعا عوض شده باشد نوار از نو
     ساخته می‌شود و انیمیشن از صفر شروع می‌شود. پیش‌تر هر بار که
     پلی‌لیست خوانده می‌شد این کار تکرار می‌شد و همان «ریست هر چند
     ثانیه» دیده می‌شد. */
  if (typeof txt === 'string') {
    if (txt === _tickText && _tickOn) return;
    if (txt !== _tickText) tvTickerBuild(txt, 2);
  }

  if (!t.innerHTML) { w.style.display = 'none'; return; }

  /* نمایان کردن باید قبل از اندازه‌گیری باشد: فرزندِ عنصر پنهان
     همیشه عرض صفر دارد. */
  w.style.display = 'block';

  var spans = t.getElementsByTagName('span');
  if (!spans.length) { w.style.display = 'none'; return; }
  if (!_tickOne) _tickOne = spans[0].innerHTML;

  /* عرضِ یک تکرار = متن + فاصلهٔ پیش از تکرارِ بعدی */
  var period = spans[0].offsetWidth;
  if (!period) { w.style.display = 'none'; return; }

  /* به‌قدرِ کافی نسخه تا در تمام مدتِ چرخه عرضِ صفحه پر بماند:
     حرکت یک دوره است، پس (تعداد - ۱) دوره باید از صفحه بیشتر باشد. */
  var vw = document.getElementById('c').offsetWidth || 1280;
  var need = Math.ceil(vw / period) + 1;
  if (spans.length < need) {
    var add = '', i;
    for (i = spans.length; i < need; i++) add += '<span class="tk">' + _tickOne + '</span>';
    t.innerHTML += add;
  }

  tvTickerStop();

  var secs  = Math.max(1, Math.round(period / 90 * 100) / 100);  /* ~۹۰ پیکسل بر ثانیه */
  var st    = t.style;
  var canCss = ('webkitAnimationName' in st) || ('animationName' in st);

  st.left = '0px';

  if (canCss) {
    var kf = document.getElementById('tick-kf');
    if (!kf) {
      kf = document.createElement('style');
      kf.id = 'tick-kf';
      (document.head || document.getElementsByTagName('head')[0]).appendChild(kf);
    }
    /* عرضِ تکرار با هر متنِ تازه عوض می‌شود، پس هر بار بازنویسی می‌شود */
    kf.innerHTML =
      '@-webkit-keyframes tickmove{from{-webkit-transform:translateX(-' + period + 'px)}to{-webkit-transform:translateX(0)}}' +
      '@keyframes tickmove{from{transform:translateX(-' + period + 'px)}to{transform:translateX(0)}}';
    st.webkitAnimation = 'tickmove ' + secs + 's linear infinite';
    st.animation       = 'tickmove ' + secs + 's linear infinite';
    _tickOn = true;

    /* نگهبان: اگر موتورِ تلویزیون انیمیشنِ تزریقی را اجرا نکند، نوار
       ساکن می‌ماند. سه‌بار در دو ثانیه چک می‌شود؛ اگر transform هیچ
       وقت عوض نشده باشد، با تایمرِ جاوااسکریپت ادامه می‌دهیم. */
    var probeN = 0;
    var probe = setInterval(function () {
      probeN++;
      if (!_tickOn) { clearInterval(probe); return; }
      if (tvTickerMoved(t) !== null) { clearInterval(probe); return; }
      if (probeN >= 3) { clearInterval(probe); tvTickerTimer(period, secs); }
    }, 700);
    return;
  }

  tvTickerTimer(period, secs);
}

/* مسیرِ جایگزین: حرکت با تایمر، روی transform.
   transform چیدمان را دوباره حساب نمی‌کند، برخلاف left — همان دلیلی
   که نسخهٔ قبل از setInterval روی left کنار گذاشته شد. */
function tvTickerTimer(period, secs) {
  var t = document.getElementById('tick');
  if (!t) return;
  t.style.webkitAnimation = 'none';
  t.style.animation = 'none';
  if (_tickTimer) { clearInterval(_tickTimer); _tickTimer = null; }
  var step = period / (secs * 30);     /* ۳۰ فریم در ثانیه */
  var pos  = -period;
  _tickOn  = true;
  var paint = function () {
    pos += step;
    if (pos >= 0) pos -= period;
    t.style.webkitTransform = 'translateX(' + pos.toFixed(1) + 'px)';
    t.style.transform       = 'translateX(' + pos.toFixed(1) + 'px)';
  };
  paint();
  _tickTimer = setInterval(paint, 33);
}

/* transform واقعیِ روی عنصر؛ null یعنی هنوز هیچ انیمیشنی اعمال نشده */
function tvTickerMoved(el) {
  var cs = window.getComputedStyle ? window.getComputedStyle(el, null) : null;
  if (!cs) return null;
  var v = cs.webkitTransform || cs.transform ||
          (cs.getPropertyValue ? cs.getPropertyValue('-webkit-transform') : '');
  if (!v || v === 'none') return null;
  return v;
}

startTicker();

// ─── URL fix ─────────────────────────────────────────────────
function fixUrl(u) {
  if (!u) return '';
  return u.replace(/^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?/g, SERVER);
}

// ─── Playlist ─────────────────────────────────────────────────
/* ── صفحهٔ آماده (بیرون از بازهٔ پخش) ──────────────────────────
   تا امروز وقتی برنامهٔ فعالی نبود، پلیر فقط هر ۳۰ ثانیه دوباره
   می‌پرسید و همان آخرین فریم روی صفحه می‌ماند؛ نتیجه «تلویزیون
   خاموش/سیاه» بود. حالا یک صفحهٔ برندشده می‌ماند تا تابلو روشن به
   نظر برسد، و ضربان هر ۱۵ ثانیه بازه را دوباره بررسی می‌کند. */
var IDLE_TITLE = <?= json_encode($idleTitle, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var IDLE_SUB   = <?= json_encode($idleSub,   JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var __idle = false;
function showIdle() {
  if (__idle) return;
  __idle = true;
  clearTimeout(tm);
  stopProg();
  releaseVideos(null);
  var c = document.getElementById('c');
  if (!c) return;
  var old = c.getElementsByClassName ? c.getElementsByClassName('slide') : [];
  for (var i = old.length - 1; i >= 0; i--) {
    if (old[i].parentNode) old[i].parentNode.removeChild(old[i]);
  }
  curSlide = null;
  pl = []; ci = 0;
  document.documentElement.className = '';
  var d = makeSlide();
  d.style.background = '#0b1a24';
  d.innerHTML = '<div style="position:absolute;top:50%;left:0;width:100%;margin-top:-80px;'
    + 'text-align:center;font-family:Tahoma,Arial,sans-serif;color:#e8f1f8;">'
    + '<div style="font-size:56px;font-weight:700;line-height:1.5;">' + IDLE_TITLE + '</div>'
    + (IDLE_SUB ? '<div style="font-size:24px;opacity:.75;margin-top:16px;">' + IDLE_SUB + '</div>' : '')
    + '</div>';
  c.appendChild(d);
  setTimeout(function(){ d.style.opacity = '1'; }, 20);
  curSlide = d;
}

function loadPlaylist() {
  var x = new XMLHttpRequest();
  x.open('GET', SERVER + '/api/v1/screens/' + CODE + '/playlist', true);
  x.timeout = 10000;
  x.onload = function() {
    try {
      var d = JSON.parse(x.responseText);
      if (d.success && d.data && d.data.items && d.data.items.length) {
        __idle = false;
        _markAdvance();   /* پلی‌لیست تازه = شروع تازهٔ شمارش نگهبان */
        /* overlayهای پنجره‌دار استودیو — هر بار با پلی‌لیست تازه از نو
           بار می‌شوند تا پنجره‌ی حذف‌شده روی تابلو نماند. */
        if (window.TVOV) TVOV.load(d.data.overlays);
        pl = d.data.items; ci = 0;
        applyBrand(d.data.brand);
        play(0);
      } else { showIdle(); setTimeout(loadPlaylist, 30000); }
    } catch(e) { setTimeout(loadPlaylist, 15000); }
  };
  x.ontimeout = x.onerror = function() { setTimeout(loadPlaylist, 15000); };
  x.send();
}

/* ── برند تابلو: لوگو، زیرنویس، دما ─────────────────────────────
   هر سه از پلی‌لیست می‌آیند نه از تنظیمات صفحه، چون هتل بیش از یک
   تابلو دارد و متن یا لوگوی هرکدام می‌تواند فرق کند. اگر پلی‌لیست
   چیزی نداده باشد، همان مقدارِ تنظیماتِ صفحه که PHP رندر کرده سر
   جایش می‌ماند. */
function applyBrand(b) {
  if (!b) return;

  if (b.backdrop) BACKDROP = b.backdrop;
  if (b.video_fit) VIDEO_FIT = b.video_fit;

  if (b.logo) {
    var bi = document.getElementById('brand-img');
    var bx = document.getElementById('brand');
    if (bi && bx) {
      bi.onerror = function() { bx.style.display = 'none'; };
      bi.onload  = function() { bx.style.display = 'block'; };
      bi.src = b.logo;
    }
  }

  /* متنِ یکسان نوار را از نو راه نمی‌اندازد؛ فقط وقتی عوض شد
     بازسازی می‌شود. */
  if (b.ticker_text) startTicker(b.ticker_text);

  if (b.weather && b.weather.enabled && b.weather.data) startWeather(b.weather);
}

/* ES5 و بدون وابستگی: سه کاراکتر خطرناک HTML کافی است چون متن فقط
   داخل یک div متنی می‌نشیند. */
function TV_esc(s) {
  return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

/* دما هر «every» ثانیه ظاهر و «show» ثانیه دیده می‌شود.
   محوشدن با opacity است نه display، تا روی تیزر ناگهانی نپرد. */
function startWeather(w) {
  var box = document.getElementById('wx');
  if (!box) return;

  var d = w.data;
  document.getElementById('wx-t').innerHTML = Math.round(d.temp) + '°';
  document.getElementById('wx-s').innerHTML =
    TV_esc((d.label ? d.label + ' · ' : '') + (d.city || ''));

  box.style.display = 'block';

  var showMs  = Math.max(10, w.show  || 60)  * 1000;
  var everyMs = Math.max(30, w.every || 240) * 1000;
  /* «هر ۴ دقیقه، ۱ دقیقه» یعنی فاصله‌ی بین دو ظهور ۴ دقیقه است،
     پس خوابِ بین آن‌ها everyMs منهای مدت نمایش است. */
  var gapMs   = Math.max(5000, everyMs - showMs);

  function hide() { box.style.opacity = 0; setTimeout(show, gapMs); }
  function show() { box.style.opacity = 1; setTimeout(hide, showMs); }

  show();
}

function makeSlide() {
  var div = document.createElement('div');
  div.className = 'slide';
  return div;
}

/* بدون classList: opacity را مستقیم ست می‌کنیم و transition انیمیت می‌کند.
 *
 * ترتیب مهم است. نسخهٔ پیشین هر دو را با فاصلهٔ ۵۰ms شروع می‌کرد، یعنی
 * اسلاید قبلی پیش از آن‌که تازه کاملا ظاهر شود محو می‌شد. حاصلش این بود
 * که جمعِ دو opacity مدتی حدود ۵۰٪ می‌ماند و زیرشان سیاهیِ صفحه دیده
 * می‌شد: دقیقا همان «چند ثانیه یک بار صفحه مشکی می‌شود» که گزارش شد.
 * حالا اول تازه ظاهر می‌شود، و تنها پس از پایان محوشدنش قبلی کنار
 * می‌رود. انیمیشن ۰٫۵ ثانیه است، پس ۵۰۰ms صبر می‌کنیم. */
/* ── آزادکردنِ کاملِ دیکودرِ سخت‌افزاری ───────────────────────────
   روی Maple یک پلنِ ویدیویی بیشتر نیست. اگر عنصرِ کليپِ قبلي هنوز
   در DOM باشد و پخش/دیکود کند، پلن به کليپِ تازه نمی‌رسد: یک-دو
   ثانیه تصویر، بعد ایستادنِ ساعت (readyState=4 و هیچ رویدادی)، بعد
   رد شدن به کلیپ بعد. پیش‌تر برداشتنِ src فقط بعد از شروعِ کليپِ
   تازه انجام می‌شد و همان‌جا خطِ لولهٔ رسانهٔ تازه را قطع می‌کرد؛
   حالا پیش از ساختنِ عنصرِ تازه آزاد می‌شود. */
var __rv = 0;
function releaseVideos(keepSlide) {
  var c = document.getElementById('c');
  if (!c || !c.getElementsByTagName) return;
  var vs = c.getElementsByTagName('video');
  for (var k = vs.length - 1; k >= 0; k--) {
    var v = vs[k];
    if (keepSlide && keepSlide.contains && keepSlide.contains(v)) continue;
    /* دست‌گیرها اول خالی می‌شوند؛ وگرنه عنصرِ در حالِ مرگ با ended خودش
       آیتمِ تازه را هم رد می‌کند. */
    try { v.onended = null; v.onerror = null; v.onplaying = null; v.oncanplay = null; } catch (e0) {}
    try { v.pause(); } catch (e1) {}
    try { v.removeAttribute('src'); v.load(); } catch (e2) {}
    __rv++;
  }
}

function swapSlide(newDiv) {
  var c = document.getElementById('c');
  c.appendChild(newDiv);
  setTimeout(function(){ newDiv.style.opacity = '1'; }, 20);
  if (curSlide) {
    var old = curSlide;
    /* ── ویدیو روی ویدیو: بدون کراس‌فید ────────────────────────────
       دو عنصرِ ویدیوییِ هم‌زمان روی یک پلن یعنی دیکودرِ قبلی هنوز
       مشغول است وقتی تازه شروع می‌کند؛ همین باعث می‌شد تصویر پس از
       چند ثانیه بایستد. اسلایدِ قبلی فورا برداشته می‌شود. */
    var hasVideo = newDiv.getElementsByTagName && newDiv.getElementsByTagName('video').length > 0;
    if (hasVideo) {
      releaseVideos(newDiv);
      if (old.parentNode) old.parentNode.removeChild(old);
    } else {
      setTimeout(function(){
      old.style.opacity = '0';
      setTimeout(function(){
        /* ویدیوی اسلایدِ رفته باید صریحا متوقف شود. اگر فقط از DOM
           برداشته شود، روی این نسل دیکودر گاهی ادامه می‌دهد و روی پلن
           سخت‌افزاری تصویرِ قبلی را نگه می‌دارد — همان چیزی که به‌شکل
           «صفحه سیاه / تصویر گیرکرده» دیده می‌شد. */
        var vs = old.getElementsByTagName ? old.getElementsByTagName('video') : [];
        for (var k = 0; k < vs.length; k++) {
          /* فقط pause. removeAttribute('src') + load() روي اين نسل خطِ
             لولهٔ رسانه را از صفر مي‌کند و دانلودِ ويدیوي تازه را که
             هم‌زمان در جريان است قطع مي‌کند: يک ثانيه تصوير، بعد فريز،
             بعد کليپ بعد. */
          try { vs[k].pause(); } catch (e1) {}
        }
        if (old.parentNode) old.parentNode.removeChild(old);
      }, 600);
      }, 520);
    }
  }
  curSlide = newDiv;
}

function play(i) {
  clearTimeout(tm);
  stopProg();
  if (!pl.length) return;

  /* ساعت overlay را با شروع هر آیتم هم‌تراز کن. offset از جمع مدت
     آیتم‌های پیشین می‌آید — همان مبنایی که استودیو به‌کار برد. بی این،
     بافر شدن ویدیو کم‌کم ساعت را عقب می‌اندازد. */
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

  /* آیتمی که نه نوع دارد نه آدرس، پیش‌تر به شاخهٔ iframe می‌افتاد و یک
     مستطیل سیاهِ خالی روی تابلو می‌گذاشت — تا نوبت آیتم بعد برسد. روی
     پلی‌لیست واقعی همین هتل، آیتم شمارهٔ ۳۳ دقیقا این‌طور بود (type و
     file_path هر دو خالی). مستقیم رد می‌شود. */
  if (!src && type !== 'dynamic') { setTimeout(nextItem, 50); return; }

  /* پیش‌فرض هر آیتم: صفحهٔ مات و سیاه. فقط شاخهٔ ویدیو پایین‌تر آن را
     شفاف می‌کند تا پلنِ سخت‌افزاری دیده شود. اگر اینجا پاک نشود، روی
     تصویر و متن هم شفاف می‌ماند و حاشیه‌ها سفید دیده می‌شود. */
  document.documentElement.className = '';

  // ─ IMAGE ─ (background-size:cover به‌جای object-fit)
  if (type === 'image' || src.match(/\.(jpg|jpeg|png|gif|webp)(\?|$)/i)) {
    // پیش‌بارگذاری تا موقع سوییچ، فریمِ خالی دیده نشود
    var pre = new Image();
    pre.onerror = function() { setTimeout(nextItem, 500); };
    pre.onload  = function() {
      var box = document.createElement('div');
      box.className = 'slide-img';
      box.style.backgroundImage = 'url("' + src + '")';
      div.appendChild(box);
      swapSlide(div);
    };
    pre.src = src;
    tm = setTimeout(nextItem, dur);

  // ─ VIDEO ─ فقط MP4/WebM مستقیم. HLS/udp/rtp روی Maple پخش نمی‌شود.
  } else if (type === 'video' || src.match(/\.(mp4|webm|ogv|mov)(\?|$)/i)) {
    // پروتکل‌ها/فرمت‌های ناسازگار را رد کن تا صفحه سیاه نماند
    if (src.match(/\.m3u8(\?|$)/i) || src.indexOf('udp://') === 0 || src.indexOf('rtp://') === 0) {
      setTimeout(nextItem, 500);
      return;
    }
    var vid = document.createElement('video');
    /* subtitle track for this media item. Deliberately not <track>:
       the Orsay profile runs on WebKit 534 which has no TextTrack, so
       cues are rendered from VTT by tv-subtitles.js instead and every
       profile behaves the same way. */
    if (window.TVSUB) TVSUB.attach(vid, item.subtitles);
    vid.setAttribute('autoplay', '');
    vid.setAttribute('playsinline', '');
    vid.setAttribute('webkit-playsinline', '');
    vid.setAttribute('preload', 'auto');

    /* ── صدا ─────────────────────────────────────────────────────
       تا امروز `muted = true` ثابت در کد بود، پس هیچ تابلویی صدا
       نداشت و راهی هم برای روشن کردنش نبود. حالا از آیتم می‌آید و
       پیش‌فرضش همان بی‌صدا است تا تابلوهای در حال کار یک‌باره صدادار
       نشوند.

       اگر مرورگر تلویزیون پخش خودکارِ صدادار را رد کند، ویدیو اصلا
       شروع نمی‌شود و تابلو سیاه می‌ماند — که از بی‌صدا بودن خیلی
       بدتر است. پس چند لحظه بعد بررسی می‌شود و در صورت نخواندن،
       بی‌صدا دوباره تلاش می‌کند. */
    var wantSound = item && (item.muted === 0 || item.muted === '0' || item.muted === false);
    vid.muted = !wantSound;
    if (!wantSound) vid.setAttribute('muted', '');

    var vol = item ? parseInt(item.volume, 10) : 100;
    if (!isNaN(vol) && vol >= 0 && vol <= 100) {
      try { vid.volume = vol / 100; } catch (e) {}
    }

    if (wantSound) {
      setTimeout(function () {
        /* هنوز تکان نخورده یعنی پخش خودکارِ صدادار رد شده */
        if (vid.paused || vid.currentTime === 0) {
          vid.muted = true;
          tvPlay(vid);
        }
      }, 1500);
    }

    vid.loop  = false;
    vid.onended = function() { stopProg(); __adv = 'ended@' + _sec(vid.currentTime) + '/' + _sec(vid.duration); nextItem(); };
    vid.onerror = function() { stopProg(); __adv = 'error' + ((vid.error && vid.error.code) || 0) + '@' + _sec(vid.currentTime); setTimeout(nextItem, 1000); };
    /* ── تمام‌صفحه: جلوگیری، نه بیرون‌کشیدن ─────────────────────
       تا امروز فقط «اگر وارد شد بیرونش بیاور» بود. روی Orsay آن‌قدر
       دیر جواب می‌داد که تلویزیون یک قاب کامل سیاه نشان می‌داد و صدای
       پخش هم قطع می‌شد؛ چون کاربر «ویدیو تمام‌صفحه نمی‌شود» می‌دید در
       حالی که پلیر سخت‌افزاری واقعا وارد شده بود و بعد بیرون آمده بود.
       راه درست این است که اصلا وارد نشود: ویدیو با `playsinline` و
       بی‌کنترل می‌ماند و پلیر خودِ اپ (پلن HTML) همان است که دیده
       می‌شود. guardFullscreen فقط تور ایمنی برای وقتی است که پلیر
       سخت‌افزاری به‌هرحال بالا بیاید.

       مهم: `controls` و پخش خودکار تمام‌صفحه را هم خاموش می‌کنیم؛ روی
       این نسل، ویدیوی دارای صدا اغلب همین دو را بهانه می‌کند. */
    vid.setAttribute('controls', 'false');
    try { vid.controls = false; } catch (e) {}
    vid.setAttribute('disablePictureInPicture', '');
    vid.setAttribute('x-webkit-airplay', 'deny');
    guardFullscreen(vid);
    /* پس‌زمینه قبل از ویدیو به اسلاید اضافه می‌شود تا در همان فریم
       اول زیرش باشد — اگر بعد اضافه شود، لحظه‌ی اول نوار سیاه دیده
       می‌شود و روی تابلو همان لحظه به چشم می‌آید. */
    /* ── هیچ لایه‌ای زیر ویدیو کشیده نمی‌شود ────────────────────
       پیش‌تر اینجا یک پس‌زمینه (رنگ/تصویر/لوگو) ساخته می‌شد تا نوارهای
       خالیِ بالا و پایین را پر کند. روی Orsay این کار خودِ تصویر را
       می‌کشت: پس‌زمینه در لایهٔ HTML است و لایهٔ HTML *روی* پلنِ
       سخت‌افزاری می‌نشیند، پس نه «زیرِ» ویدیو می‌رفت، بلکه رویش. نتیجه
       همان تابلوی سیاه با صدای سالم بود. نوارهای خالی حالا سیاهِ خودِ
       تلویزیون‌اند — که درست و بی‌هزینه است. */
    document.documentElement.className = 'on-video';

    /* ── تعویض با اولین فریم واقعی ──────────────────────────────
       تا امروز اسلاید ویدیو بلافاصله swap می‌شد، پیش از آن‌که حتی یک
       فریم رمزگشایی شده باشد. روی Maple این یعنی مکث سیاهِ کوتاه سرِ
       هر ویدیو: اسلاید قبلی محو شده و پلن سخت‌افزاری هنوز چیزی برای
       نشان دادن ندارد. حالا اسلاید تازه تا `playing` اول به‌صورت
       نامرئی بالای قبلی می‌نشیند و فقط با اولین فریم ظاهر می‌شود؛ اگر
       ویدیو پخش نشد، همان قبلی روی صفحه می‌ماند.

       بررسی ۲٫۵ ثانیه‌ای برای فایل خراب است: اگر `playing` نیامد،
       بی‌صدا یک بار دیگر تلاش می‌شود و در نهایت رد می‌شود. */
    var swapped = false;
    function revealIt() {
      if (swapped) return;
      swapped = true;
      swapSlide(div);
    }
    /* اندازه فقط پيش از پخش ست مي‌شود. تغيير ابعادِ عنصر ويديويي که
       همين حالا پخش مي‌شود، پلن سخت‌افزاري را ري‌ست مي‌کند. */
    vid.onplaying = function() { revealIt(); };
    vid.oncanplay = function() { tvPlay(vid); };
    /* No resize here: on Maple loadedmetadata often arrives after
       playback has begun, and resizing a playing element resets the
       hardware video plane - the clock stops at ~2s and the watchdog
       skips the clip. Size is set before src, from item dims. */
    vid.onpause     = function() { __pw++; };
    vid.onwaiting   = function() { __ev = 'waiting'; };
    vid.onstalled   = function() { __ev = 'stalled'; };
    vid.onsuspend   = function() { __ev = 'suspend'; };
    vid.onabort     = function() { __ev = 'abort'; };
    vid.onemptied   = function() { __ev = 'emptied'; };
    sizeVideo(vid, item);
    vid.src = src;

    /* نمونه‌گيري از زمان پخش — اگر پس از ۱٫۵ ثانيه هنوز صفر است،
       تام‌لاين HTML تکان نمي‌خورد. در ضربان گزارش مي‌شود. */
    __t1 = __t3 = -1;
    setTimeout(function(){ __t1 = _sec(vid.currentTime); }, 1500);
    setTimeout(function(){ __t3 = _sec(vid.currentTime); }, 4000);

    div.appendChild(vid);
    sizeVideo(vid, item);
    /* ── چرا load() صدا زده نمی‌شود ───────────────────────────────
       `src` همین چند خط بالاتر ست شده و مرورگر خودش بارگذاری را شروع
       کرده است. صدا زدن `load()` بعد از آن، عنصر را **ریست** می‌کند و
       هرچه بافر شده دور ریخته می‌شود — شروعِ کندتر و یک بافر دورریخته
       در هر اسلاید. نمایش اسلاید را `revealIt()` بالاتر، وقتی پخش
       واقعا شروع شد، انجام می‌دهد؛ پس اینجا فقط نباید بارگذاری را از
       صفر دوباره شروع کنیم. */
    tvPlay(vid);

    /* ── نگهبان: بر پایهٔ پیشرفتِ واقعی، نه رویداد ──────────────────
       نسخهٔ پیشین بعد از ۲٫۵ ثانیه، اگر رویداد `playing` نیامده بود،
       ویدیو را «خراب» می‌شمرد: بی‌صدا می‌کرد و ۱٫۵ ثانیه بعد می‌پرید
       به کلیپ بعدی. ولی این نسل سامسونگ آن رویداد را عملا نمی‌فرستد،
       پس نگهبان روی ویدیوهای کاملا سالم هم شلیک می‌کرد. روی تابلو
       همان «۲ ثانیه تصویر، بعد سیاه، بعد کلیپ بعدی» دیده می‌شد.

       تنها سیگنالِ قابل‌اعتماد روی ماپل خودِ `currentTime` است: اگر
       جلو می‌رود، ویدیو واقعا پخش می‌شود — هر رویدادی هم که نیاید.
       پس نگهبان فقط وقتی دست به کار می‌شود که زمان **هیچ** تکانی
       نخورده باشد. */
    var lastT = -1, stuck = 0;
    progTimer = setInterval(function () {
      var t = 0;
      try { t = vid.currentTime || 0; } catch (e) {}

      /* اولین کسری از ثانیه یعنی فریم واقعی روی پلن نشسته است */
      if (t > 0.05) revealIt();

      if (t > lastT + 0.02) { lastT = t; stuck = 0; return; }

      stuck++;
      /* ۵ ثانیه بی‌حرکت: شاید پخشِ خودکارِ صدادار رد شده — بی‌صدا یک
         تلاش دیگر. */
      if (stuck === 10) {
        try { vid.muted = true; } catch (e) {}
        if (vid.paused) tvPlay(vid);
      }
      /* ۱۲ ثانیه بی‌حرکت: فایل واقعا باز نمی‌شود، رد کن. این آستانه
         عمدا بلند است؛ کوتاهش همان باگی بود که اصلاح شد. */
      if (stuck >= 24) { stopProg(); revealIt();
        __adv = 'stuck#' + (item && item.id) + '@' + _sec(t) + ' p' + (vid.paused ? 1 : 0) +
                ' df' + (vid.webkitDecodedFrameCount === undefined ? -1 : vid.webkitDecodedFrameCount) +
                ' dr' + (vid.webkitDroppedFrameCount === undefined ? -1 : vid.webkitDroppedFrameCount) +
                ' in' + (document.documentElement.contains(vid) ? 1 : 0) +
                ' hid' + (document.webkitHidden ? 1 : 0) +
                ' rs' + vid.readyState + ' bt' + _sec((vid.buffered && vid.buffered.length) ? vid.buffered.end(vid.buffered.length - 1) : -1);
        nextItem(); }
    }, 500);

    if (dur > 0 && dur < 7200000) tm = setTimeout(nextItem, dur);

  // ─ محتوای پویا (تابلوی پرواز و مانند آن) ─
  } else if (type === 'dynamic' && item.content) {
    var html = renderDynamic(item.content);
    if (!html) { setTimeout(nextItem, 300); return; }
    div.innerHTML = html;
    sizeBoard(div);
    swapSlide(div);
    tm = setTimeout(nextItem, dur);

  // ─ IFRAME (صفحه وب) ─ best-effort روی Maple
  } else {
    var ifr = document.createElement('iframe');
    ifr.src = src;
    div.appendChild(ifr);
    swapSlide(div);
    tm = setTimeout(nextItem, dur);
  }
}

function nextItem() {
  _markAdvance();   /* نگهبان: پلیر واقعاً جلو رفته، پس گیر نیست */
  if (!__adv) __adv = 'timer#' + (pl[ci] && pl[ci].id);
  __hist = (__hist ? __hist + ' | ' : '') + __adv;
  if (__hist.length > 150) __hist = __hist.slice(__hist.length - 150);
  __adv = '';
  stopProg();
  /* اگر آیتمِ بعد ویدیوست، دیکودر همین حالا آزاد می‌شود — پیش از آن
     که عنصرِ تازه ساخته شود، نه بعد از شروعِ آن. */
  var nxt = pl[(ci + 1) % pl.length] || {};
  var nSrc = nxt.file_url || nxt.src || nxt.file_path || nxt.url || '';
  if ((nxt.type === 'video' || /\.(mp4|webm|ogv|mov)(\?|$)/i.test(nSrc))) {
    releaseVideos(null);
  }
  ci = (ci+1) % pl.length;
  /* یک تیک صبر تا ری‌ستِ خطِ لوله کامل شود، بعد کليپِ تازه. */
  setTimeout(function(){ play(ci); }, 40);
}

/* ── محتوای پویا ────────────────────────────────────────────────
   فعلا فقط تابلوی پرواز. بقیه‌ی انواع (تابلوی رویداد، منو، اخبار)
   روی این نسل تلویزیون هنوز رندر ندارند و رد می‌شوند تا پخش روی یک
   صفحه‌ی خالی گیر نکند. */
/* font-size پایه‌ی تابلو از عرض واقعی صحنه — همان کاری که برای ویدیو
   هم می‌کنیم، و به همان دلیل: این تلویزیون‌ها ۱۲۸۰ گزارش می‌کنند نه
   ۱۹۲۰، و عدد ثابت روی یکی‌شان غلط است. */
function sizeBoard(div) {
  var c = document.getElementById('c');
  var w = (c && c.offsetWidth) || screen.width || 1280;
  var box = div.getElementsByTagName('div')[0];
  if (box) box.style.fontSize = Math.max(14, Math.round(w / 45)) + 'px';
}

function renderDynamic(c) {
  if (c.kind === 'flight_board') return renderFlights(c);
  return '';
}

/* جدول با table چیده می‌شود نه flex: روی WebKit ماپل flex-box نسخه‌ی
   قدیمی و ناپایدار است و ستون‌ها جابه‌جا می‌شوند. */
function renderFlights(c) {
  var list = c.flights || [], i, f, rows = '', color;
  if (!list.length) return '';

  for (i = 0; i < list.length; i++) {
    f = list[i];

    if (f.status === 'cancelled')                       color = '#ef4444';
    else if (f.status === 'delayed' || f.delay_minutes) color = '#f59e0b';
    else if (f.status === 'boarding')                   color = '#22c55e';
    else if (f.status === 'departed' || f.status === 'arrived') color = '#94a3b8';
    else                                                color = '#e2e8f0';

    rows +=
      '<tr>' +
        '<td class="fb-t">' + TV_esc(hhmm(f.scheduled_at)) +
          (f.delay_minutes
            ? '<span class="fb-new">' + TV_esc(hhmm(f.estimated_at)) + '</span>' : '') +
        '</td>' +
        '<td class="fb-n">' + TV_esc(f.flight_number) + '</td>' +
        '<td class="fb-a">' +
          (f.airline_logo
            ? '<img src="' + TV_esc(f.airline_logo) + '" class="fb-lg" onerror="this.style.display=\'none\'">'
            : '') +
          TV_esc(f.airline) +
        '</td>' +
        '<td class="fb-c">' + TV_esc(f.city) + '</td>' +
        '<td class="fb-s" style="color:' + color + '">' +
          TV_esc(f.status_text || f.status_label) +
        '</td>' +
      '</tr>';
  }

  return '<div class="fb">' +
           '<div class="fb-h">' + TV_esc(c.title) + '</div>' +
           '<table class="fb-tb">' + rows + '</table>' +
         '</div>';
}

/* «2026-09-28 18:15:00» → «18:15». عمدا با برش رشته نه Date: سازنده‌ی
   Date روی این موتور برای رشته‌ی با فاصله نتیجه‌ی NaN می‌دهد. */
function hhmm(s) {
  if (!s) return '';
  var m = String(s).match(/(\d{2}):(\d{2})/);
  return m ? m[1] + ':' + m[2] : '';
}

/* ── آزمون پلنِ ویدیو، از راه دور ─────────────────────────────────
   «صدا می‌آید ولی تصویر سیاه است» دو علتِ کاملا متفاوت دارد و از
   بیرون قابل تفکیک نیستند:
     ۱) لایهٔ HTML روی پلنِ سخت‌افزاری ویدیو افتاده و تصویر را پوشانده
     ۲) پروفایل H.264 فایل برای دیکودرِ این نسل سنگین است
   این تابع یک ویدیوی واقعیِ همین پلی‌لیست را چهار حالت پخش می‌کند و
   شمارهٔ حالت را درشت می‌نویسد. اپراتور فقط نگاه می‌کند و می‌گوید در
   کدام شماره‌ها تصویر داشت — همین جواب را قطعی می‌کند.

   از صف فرمان می‌آید، نه از آدرس: تلویزیون روی صفحهٔ پیش‌فرض خودش
   می‌ماند و کسی لازم نیست سرِ دستگاه برود و URL عوض کند. */
function runPlaneTest() {
  var src = '';
  for (var i = 0; i < pl.length; i++) {
    var s = pl[i].file_url || pl[i].src || pl[i].file_path || pl[i].url || '';
    if ((pl[i].type === 'video') || String(s).match(/\.(mp4|webm|ogv|mov)(\?|$)/i)) { src = fixUrl(s); break; }
  }

  /* پخش عادی باید کامل بخوابد، وگرنه اسلایدِ بعدی وسط آزمون می‌آید و
     پس‌زمینه‌اش دوباره پلن را می‌پوشاند و نتیجه بی‌معنا می‌شود. */
  clearTimeout(tm);
  stopProg();
  var c = document.getElementById('c');
  if (c) {
    var vs = c.getElementsByTagName('video');
    for (var k = 0; k < vs.length; k++) { try { vs[k].pause(); } catch (e) {} }
    c.style.display = 'none';
  }

  var ov = document.createElement('div');
  /* خودِ این لایه باید شفاف بماند؛ ماتی هر حالت از پس‌زمینهٔ html
     می‌آید. اگر اینجا رنگ بگذاریم، هر چهار حالت سیاه می‌شود. */
  ov.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:100%;z-index:9998;background:transparent;';
  var lbl = document.createElement('div');
  lbl.style.cssText = 'position:absolute;top:0;right:0;z-index:9999;background:rgba(0,0,0,.72);'
    + 'color:#fff;font:700 30px/1.5 Tahoma,Arial,sans-serif;padding:10px 22px;';
  var vid = document.createElement('video');
  vid.setAttribute('muted', ''); vid.muted = true;
  vid.setAttribute('playsinline', ''); vid.setAttribute('webkit-playsinline', '');
  vid.setAttribute('autoplay', ''); vid.loop = true;
  vid.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:100%;display:block;';
  ov.appendChild(vid); ov.appendChild(lbl);
  document.body.appendChild(ov);

  if (!src) { lbl.innerHTML = 'در پلی‌لیست این صفحه هیچ ویدیویی نیست'; setTimeout(hardReload, 20000); return; }

  var MODES = [
    { n: '۱', cls: '',                   layer: true,  t: 'مثل قبل: پس‌زمینه مات + لایه روی ویدیو' },
    { n: '۲', cls: 'on-video',           layer: true,  t: 'پس‌زمینه شفاف، ویدیو لایه‌دار' },
    { n: '۳', cls: '',                   layer: false, t: 'پس‌زمینه مات، ویدیو بدون لایه' },
    { n: '۴', cls: 'on-video',           layer: false, t: 'پس‌زمینه شفاف، بدون لایه ← اصلاحیه' }
  ];
  var m = -1;
  function step() {
    m++;
    if (m >= MODES.length) {
      lbl.innerHTML = 'پایان آزمون — تا چند لحظه به پخش عادی برمی‌گردد';
      setTimeout(hardReload, 4000);
      return;
    }
    var M = MODES[m];
    document.documentElement.className = M.cls;
    /* همان z-index که علت احتمالی است: در حالت‌های «لایه‌دار» گذاشته
       می‌شود تا با نبودش مقایسه شود. */
    vid.style.position = M.layer ? 'relative' : 'absolute';
    vid.style.zIndex   = M.layer ? '2' : '';
    lbl.innerHTML = 'حالت ' + M.n + ' — ' + M.t;
    /* سورس هر بار از نو ست می‌شود: عوض‌کردن استایلِ ویدیویی که در حال
       پخش است روی این نسل هیچ اثری ندارد. */
    try { vid.pause(); } catch (e) {}
    vid.src = src;
    try { vid.load(); } catch (e) {}
    tvPlay(vid);
    setTimeout(step, 9000);
  }
  setTimeout(step, 600);
}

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

      /* تغییر پلی‌لیست را خودِ تلویزیون تشخیص می‌دهد.
         سرور از قبل playlist_id را می‌فرستاد و هیچ پلیری نگاهش
         نمی‌کرد: اپراتور پلی‌لیست صفحه را عوض می‌کرد و تا وقتی دستی
         فرمان refresh نمی‌داد یا تلویزیون ریبوت نمی‌شد هیچ اتفاقی
         نمی‌افتاد. rev هم لازم است تا ویرایشِ آیتم‌های همان پلی‌لیست
         دیده شود، نه فقط عوض‌شدن خودش. */
      if (d.data && typeof d.data.playlist_id !== 'undefined') {
        if (d.data.playlist_id == null) {
          /* بیرون از بازهٔ پخش: صفحهٔ آماده، نه سیاهیِ گیرکرده */
          __plSig = null;
          showIdle();
        } else {
          var sig = String(d.data.playlist_id) + ':' + String(d.data.playlist_rev || '');
          if (__plSig !== sig) {
            /* had=۱ یعنی تغییر پلی‌لیست وسط کار؛ had=۰ و idle یعنی
               بازهٔ پخش تازه باز شده و باید از سر گرفته شود. */
            var had = (__plSig !== null);
            __plSig = sig;
            if (had || __idle) loadPlaylist();
          }
        }
      }
      for (var i=0; i<cmds.length; i++) {
        /* سرور کلید cmd می‌فرستد (ScreenController)، ولی صف قدیمی
           command داشت. هر دو را می‌پذیریم — تا امروز فقط command
           خوانده می‌شد و هیچ فرمانی از پنل روی این تلویزیون اجرا
           نمی‌شد، بدون اینکه جایی خطایی ثبت شود. */
        var n = cmds[i].cmd || cmds[i].command;
        var p = cmds[i].payload || cmds[i].data;

        if (n==='reload' || n==='refresh') loadPlaylist();
        if (n==='reboot') hardReload();
        if (n==='instant_media' || n==='emergency') showInstant(p);
        if (n==='clear_instant') clearInstant();
        /* عیب‌یابی از راه دور: تلویزیون روی آدرس پیش‌فرضش می‌ماند و
           آزمون از همین‌جا اجرا می‌شود. */
        if (n==='diag_plane') runPlaneTest();
      }
    } catch(e) {}
  };
  /* اندازه‌ی واقعی را گزارش می‌کنیم، نه فقط screen.width.
     این دو روی تلویزیون یکی نیستند: screen اندازه‌ی پنل است و
     clientWidth اندازه‌ی بومِ چیدمان مرورگر. وقتی فرق کنند، چیدمانِ
     تمام‌عرض روی بومِ کوچک‌تر رسم می‌شود و بقیه‌ی پنل سیاه می‌ماند. */
  var c = document.getElementById('c');
  x.send(JSON.stringify({
    version: 'samsung-orsay',
    item: ci,
    metrics: {
      /* شناسه‌ی نسخه‌ی صفحه. بدون این نمی‌شود فهمید تلویزیون کد جدید را
         اجرا می‌کند یا نسخه‌ی قدیمی را از کش خودش — و همه‌ی تشخیص‌های
         بعدی روی همین حدس بنا می‌شود. */
      build:   PAGE_BUILD,
      /* چرا آيتم رد شد و پخش چقدر جلو رفت */
      adv:     __adv || '-',
      hist:    __hist || '-',
      vn:      document.getElementsByTagName('video').length,
      rv:      __rv,
      sn:      document.getElementsByClassName('slide').length,
      pw:      __pw,
      fs:      __fs,
      ev:      __ev || '-',
      t1:      __t1,
      t3:      __t3,
      /* وضعیت واقعیِ سه عنصری که دیده نمی‌شوند */
      wx:      (function(){ var e = document.getElementById('wx');
                  return e ? ((e.style.display || 'css') + '/' + (e.style.opacity === '' ? '-' : e.style.opacity)) : 'نیست'; })(),
      logo:    (function(){ var e = document.getElementById('brand-img');
                  return e ? (e.src ? 'دارد' : 'خالی') : 'نیست'; })(),
      clock:   (function(){ var e = document.getElementById('clock');
                  return e ? ((e.style.display || 'css') + '/' + (e.textContent || '-')) : 'نیست'; })(),
      /* نوار ساکن و نوار متحرک از بیرون یک‌شکل‌اند؛ left تنها چیزی است
         که فرقشان را نشان می‌دهد. */
      tick:    (function(){ var e = document.getElementById('tick');
                  var w = document.getElementById('ticker');
                  if (!e || !w) return 'نیست';
                  return (w.style.display || 'css') + '/left=' + (e.style.left || '-') +
                         '/' + (_tickTimer ? 'متحرک' : 'ساکن'); })(),
      items:   pl.length,
      types:   (function(){ var a = [], i;
                  for (i = 0; i < pl.length; i++) a.push(pl[i].type || '?');
                  return a.join(','); })(),
      screen:  screen.width + 'x' + screen.height,
      avail:   (screen.availWidth||0) + 'x' + (screen.availHeight||0),
      client:  document.documentElement.clientWidth + 'x' + document.documentElement.clientHeight,
      inner:   (window.innerWidth||0) + 'x' + (window.innerHeight||0),
      body:    document.body.offsetWidth + 'x' + document.body.offsetHeight,
      stage:   c ? (c.offsetWidth + 'x' + c.offsetHeight) : '-',
      dpr:     window.devicePixelRatio || 1,
      plane:   planeScale(),
      /* اندازه‌ی واقعیِ عنصر ویدیو در برابر اندازه‌ی ذاتی فایل — تنها
         راهِ دیدنِ اینکه sizeVideo روی خود دستگاه اثر کرده یا نه. */
      vid:     (function(){
                 var vs = document.getElementsByTagName('video');
                 var v = vs.length ? vs[vs.length-1] : null;
                 if (!v) return '-';
                 return v.offsetWidth + 'x' + v.offsetHeight +
                        ' (ذاتی ' + (v.videoWidth||0) + 'x' + (v.videoHeight||0) + ')';
               })()
    }
  }));
}
setInterval(heartbeat, 15000);

/* ── نگهبان (watchdog) ─────────────────────────────────────────────
   تجربهٔ سایت پالاس: بعد از چند ساعت کار، تلویزیون Orsay صفحهٔ خالی
   نشان می‌دهد در حالی که پلیر هنوز زنده است. مرورگر Maple 2013 بعد از
   هزاران تعویض اسلاید حافظه‌اش را از دست می‌دهد و دیگر چیزی رسم
   نمی‌کند؛ تا امروز تنها راه، ریستارت دستی تلویزیون بود.

   سه لایه، از سبک به سنگین:
     ۱) آیتم عوض نشده و محتوا هم روی صفحه نیست → پلی‌لیست از نو.
     ۲) دو بار پشت سر هم همین حال → ری‌لود کامل صفحه.
     ۳) ری‌لود پیشگیرانه در ساعتی که کسی تماشا نمی‌کند، و سقف
        روشن‌بودن، تا حافظه هرگز به نقطهٔ مرگ نرسد.

   صفحهٔ آماده (`__idle`) عمداً است و گیر محسوب نمی‌شود. */
var __lastAdvance = new Date().getTime();
var __lastDraw    = new Date().getTime();
var __expectAt    = 0;          /* وقتی آیتم جاری باید عوض شود */
var __lastVideoT  = -1;
var __bootAt      = new Date().getTime();
var __stallStrikes = 0;
var __nightDone    = false;
var WATCHDOG_STALL_MS = 6 * 60 * 1000;        /* ۶ دقیقه بدون هیچ نشانهٔ زندگی */
var WATCHDOG_GRACE_MS = 3 * 60 * 1000;        /* مهلت بعد از پایان مورد انتظار */
var WATCHDOG_NIGHT_H  = 4;                    /* ۴ صبح */
var WATCHDOG_MAX_UP   = 12 * 3600 * 1000;     /* ۱۲ ساعت روشن */

/* شمارندهٔ تعویض اسلاید — nextItem هر بار این را جلو می‌برد */
function _markAdvance() { __lastAdvance = new Date().getTime(); __stallStrikes = 0; }

/* زمان واقعیِ ویدیوی فعال. تنها نشانهٔ زندگی روی ویدیوی بلند که
   تایمر ندارد و فقط با `ended` جلو می‌رود. */
function _videoClock() {
  var vs = document.getElementsByTagName('video');
  for (var i = vs.length - 1; i >= 0; i--) {
    var v = vs[i];
    if (!v.paused || v.currentTime > 0) return v.currentTime;
  }
  return -1;
}

/* آیا چیزی روی صحنه رسم شده؟ اگر همهٔ اسلایدها حذف شده باشند،
   صفحه خالی است حتی اگر تایمرها هنوز بچرخند. */
function _stageEmpty() {
  var c = document.getElementById('c');
  if (!c) return true;
  var kids = c.getElementsByTagName('div');
  for (var i = 0; i < kids.length; i++) {
    if (kids[i].className && String(kids[i].className).indexOf('slide') >= 0) return false;
  }
  return true;
}

function watchdog() {
  /* صفحهٔ آماده یا پلی‌لیستِ هنوز بارنشده، گیر نیست */
  if (__idle) return;
  if (!pl.length) return;

  var now = new Date().getTime();

  /* ویدیو خودش جلو می‌رود؟ اگر بله، پلیر سالم است حتی اگر تایمری نباشد */
  var vt = _videoClock();
  var videoMoving = (vt > 0 && vt !== __lastVideoT);
  __lastVideoT = vt;
  if (videoMoving) { __lastAdvance = now; __stallStrikes = 0; return; }

  /* آیتم جاری هنوز در مهلت خودش است؟ */
  if (__expectAt > 0 && now < __expectAt + WATCHDOG_GRACE_MS) return;

  var quiet = now - Math.max(__lastAdvance, __lastDraw);
  if (quiet < WATCHDOG_STALL_MS) return;

  /* از اینجا به بعد: گیر کرده */
  __stallStrikes++;
  __lastAdvance = now;   /* تا ۶ دقیقهٔ بعد دوباره شمرده نشود */

  if (__stallStrikes >= 2 || _stageEmpty()) {
    hardReload();
    return;
  }
  loadPlaylist();

  /* ری‌لود شبانه: یک بار در همان ساعت، فقط اگر مدتی روشن بوده */
  var d = new Date();
  if (!__nightDone && d.getHours() === WATCHDOG_NIGHT_H && (now - __bootAt) > 3600 * 1000) {
    __nightDone = true;
    hardReload();
    return;
  }
  /* اگر شبانه از دست رفت، سقف روشن‌بودن جایگزینش است */
  if ((now - __bootAt) > WATCHDOG_MAX_UP && d.getHours() >= WATCHDOG_NIGHT_H && d.getHours() < 8) {
    hardReload();
  }
}
setInterval(watchdog, 60000);

// ─── Instant broadcast ────────────────────────────────────────
var instTm = null;
function showInstant(data) {
  clearInstant();
  var ov = document.createElement('div');
  ov.id = 'inst-ov';
  ov.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:100%;z-index:9999;background:#000;';
  var c = document.getElementById('c');

  if (data.type==='image') {
    var box = document.createElement('div');
    box.style.cssText = 'width:100%;height:100%;background-repeat:no-repeat;background-position:center center;-webkit-background-size:contain;background-size:contain;';
    box.style.backgroundImage = 'url("' + fixUrl(data.content) + '")';
    ov.appendChild(box);
  } else if (data.type==='video') {
    ov.innerHTML = '<video src="'+fixUrl(data.content)+'" autoplay muted playsinline style="background:#000;" onended="clearInstant()"></video>';
    sizeVideo(ov.getElementsByTagName('video')[0]);
  } else if (data.type==='text') {
    var t={text:'',color:'#fff',bg:'#000'};
    try { t=JSON.parse(data.content); } catch(e) { t.text=data.content; }
    ov.style.background=t.bg||'#000';
    ov.innerHTML='<div style="position:absolute;top:50%;left:0;width:100%;margin-top:-60px;font-size:80px;font-weight:900;color:'+(t.color||'#fff')+';text-align:center;padding:0 60px;">'+(t.text||'')+'</div>';
  }
  c.appendChild(ov);
  var dur=parseInt(data.duration,10)||30;
  if(dur>0) instTm=setTimeout(clearInstant, dur*1000);
}
function clearInstant() {
  clearTimeout(instTm);
  var el=document.getElementById('inst-ov');
  if(el && el.parentNode) el.parentNode.removeChild(el);
}

// ─── Activation ──────────────────────────────────────────────
function doActivate() {
  var code=(document.getElementById('act-inp').value||'').toUpperCase();
  code = code.replace(/^\s+|\s+$/g,'');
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
      // بعد از فعال‌سازی هم از سرور بگیرد، نه از کش
      setTimeout(hardReload,1200);
    } else {
      msg.style.color='#ef4444'; msg.textContent=d.message||'کد نامعتبر';
    }
  };
  x.ontimeout=x.onerror=function(){
    msg.style.color='#f59e0b'; msg.textContent='خطا: '+SERVER;
  };
  x.send(JSON.stringify({activation_code:code, screen_code:CODE}));
}

// Samsung ریموت: Enter (13) + Return (10009 روی مدل‌های جدیدتر، 88/461 روی Orsay)
document.addEventListener('keydown', function(e) {
  if (window.__tvaOwnsKeys) return;
  if (e.keyCode===13 || e.keyCode===10009) {
    var a=document.getElementById('act');
    if(a) doActivate();
  }
  /* EXIT / RETURN / BACK — روی Orsay همین کلیدها بودند که با دوبار
     زدن، پلیرِ سخت‌افزاری را تمام‌صفحه می‌کردند و لوگو و آب‌وهوا را
     می‌پوشاندند. جلوی رفتار پیش‌فرض گرفته می‌شود و به‌جایش overlayها
     دوباره نمایان و از تمام‌صفحه خارج می‌شویم. فعال‌سازی (صفحهٔ act)
     دست‌نخورده می‌ماند. */
  if (e.keyCode===10009 || e.keyCode===88 || e.keyCode===461 || e.keyCode===27 || e.keyCode===8) {
    if (!document.getElementById('act')) {
      if (e.preventDefault)  e.preventDefault();
      if (e.stopPropagation) e.stopPropagation();
      var vids = document.getElementsByTagName('video');
      for (var i = 0; i < vids.length; i++) {
        try { if (vids[i].webkitExitFullscreen) vids[i].webkitExitFullscreen(); } catch (ex) {}
      }
      reassertOverlays();
      return false;
    }
  }
});

/* اگر با هر مسیری — کلید دیگر، منوی تلویزیون — باز هم تمام‌صفحه شد،
   به‌محض برگشت overlayها را بازمی‌گردانیم. */
if (document.addEventListener) {
  document.addEventListener('webkitfullscreenchange', reassertOverlays, false);
  document.addEventListener('fullscreenchange', reassertOverlays, false);
}

// ─── Start ────────────────────────────────────────────────────
<?php if (($screen['status']??'') === 'active'): ?>
syncTime();
loadPlaylist();
heartbeat();
<?php else: ?>
syncTime();
<?php endif; ?>
</script>
<!-- صفحه‌کلید عددی فعال‌سازی با ریموت (همه‌ی مدل‌ها) -->
<script src="/assets/js/tv-activate.js"></script>
<script src="/assets/js/tv-messages.js"></script>
<script src="/assets/js/tv-subtitles.js"></script>
<script src="/assets/js/tv-overlays.js"></script>
</body>
</html>
