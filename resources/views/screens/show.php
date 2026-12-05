<?php
/**
 * جزئیات صفحهٔ نمایش.
 *
 * بازطراحی v1.6.0: تب‌های رسمی، کارت‌های توکن‌محور، ارقام فارسی،
 * حذف رنگ‌های هاردکد و alert/confirm بومی. نام فیلدها و مسیرهای API
 * عیناً حفظ شده‌اند.
 *
 * @var array $screen
 * @var array $locations
 * @var array $venues
 * @var array $playlists
 * @var array $allGroups
 * @var array $iptvMenus
 * @var array $iptvRooms
 * @var array $inflightFlights
 * @var array $heartbeats
 */
use App\Core\Auth;

$settings   = json_decode($screen['settings'] ?? '{}', true) ?: [];
$isOnline   = (bool)($screen['is_online'] ?? false);
$isActive   = ($screen['status'] ?? '') === 'active';
$actCode    = $screen['activation_code'] ?? null;
$actExpiry  = $screen['activation_expires_at'] ?? null;
$actValid   = $actCode && $actExpiry && strtotime($actExpiry) > time();
$locations  = $locations ?? [];
$heartbeats = $heartbeats ?? [];

$profiles = [
  'modern'     => ['fa-tv',           'مدرن',          'Chrome / کامپیوتر'],
  'android_tv' => ['fa-mobile-screen','Android TV',    'TV Box / Android'],
  'lg_tv'      => ['fa-tv',           'LG WebOS',      'تلویزیون LG'],
  'samsung_tv' => ['fa-tv',           'Samsung Tizen', 'تلویزیون Samsung ۲۰۱۵+'],
  'orsay_tv'   => ['fa-tv',           'Samsung Orsay', 'تلویزیون Samsung ۲۰۱۳'],
  'legacy'     => ['fa-desktop',      'سازگار',        'مرورگر قدیمی'],
  'minimal'    => ['fa-bolt',         'حداقل',         'Raspberry Pi'],
  'kiosk'      => ['fa-hand-pointer', 'کیوسک',         'صفحه لمسی'],
];
$currentProfile = $settings['player_profile'] ?? 'modern';
$screenType     = $screen['screen_type'] ?? 'signage';
$num = static fn($n) => function_exists('persianNumber') ? persianNumber((int)$n) : (string)(int)$n;

$title = $title ?? $screen['name'];
include VIEWS_PATH . '/partials/layout.php';

$statusLabel = $isActive ? ($isOnline ? 'آنلاین' : 'فعال') : ($actValid ? 'منتظر کد' : 'غیرفعال');
$statusTone  = $isActive ? ($isOnline ? 'is-on' : 'is-wait') : ($actValid ? 'is-wait' : 'is-off');
?>
<div class="hm-page-h">
  <div>
    <div class="hm-page-back"><a href="/admin/screens" class="btn btn-ghost btn-sm" aria-label="بازگشت"><i class="fas fa-arrow-right"></i></a></div>
    <h1><?= e($screen['name']) ?></h1>
    <p>
      <code class="hm-code-inline"><?= e($screen['code']) ?></code>
      <span class="hm-badge <?= $statusTone ?>"><?= e($statusLabel) ?></span>
      <span class="hm-tag"><i class="fas fa-clock"></i> <?= $screen['last_seen_at'] ? e(timeAgo($screen['last_seen_at'])) : 'بدون ارتباط' ?></span>
    </p>
  </div>
  <div class="acts">
    <a class="btn btn-secondary" href="/player/" target="_blank" rel="noopener"><i class="fas fa-up-right-from-square"></i> پلیر</a>
    <form method="POST" action="/admin/screens/<?= (int)$screen['id'] ?>/delete" class="hm-form-inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-danger" data-confirm="حذف شود؟" data-confirm-name="<?= e($screen['name']) ?>" data-confirm-ok="حذف">
        <i class="fas fa-trash"></i> حذف
      </button>
    </form>
  </div>
</div>

<nav class="tabs hm-tabs" role="tablist" aria-label="بخش‌های صفحه">
  <button type="button" class="tab active" role="tab" id="stab-info"       data-tab="info"       aria-selected="true"><i class="fas fa-sliders"></i> اطلاعات</button>
  <button type="button" class="tab"        role="tab" id="stab-activation" data-tab="activation" aria-selected="false"><i class="fas fa-qrcode"></i> فعال‌سازی</button>
  <button type="button" class="tab"        role="tab" id="stab-player"     data-tab="player"     aria-selected="false"><i class="fas fa-tv"></i> پلیر</button>
  <button type="button" class="tab"        role="tab" id="stab-broadcast"  data-tab="broadcast"  aria-selected="false"><i class="fas fa-bolt"></i> پخش فوری</button>
  <button type="button" class="tab"        role="tab" id="stab-status"     data-tab="status"     aria-selected="false"><i class="fas fa-signal"></i> وضعیت</button>
</nav>

<div class="hm-detail">
<div class="hm-stack">

<!-- ═══ اطلاعات ═══════════════════════════════════════════════════════ -->
<section id="sec-info" data-panel="info" role="tabpanel" aria-labelledby="stab-info">
  <div class="hm-panel">
    <div class="hm-panel-h"><i class="fas fa-sliders"></i> تنظیمات صفحه</div>
    <form method="POST" action="/admin/screens/<?= (int)$screen['id'] ?>" class="hm-form">
      <?= csrf_field() ?>

      <div class="hm-grid-2">
        <div class="field">
          <label class="label" for="s-name">نام صفحه <span class="req">*</span></label>
          <input type="text" id="s-name" name="name" class="input" required value="<?= e($screen['name']) ?>">
        </div>
        <div class="field">
          <label class="label" for="s-desc">توضیحات</label>
          <input type="text" id="s-desc" name="description" class="input" value="<?= e($screen['description'] ?? '') ?>">
        </div>
        <div class="field">
          <label class="label" for="s-orient">جهت نمایش</label>
          <select name="orientation" id="s-orient" class="select">
            <option value="landscape" <?= ($screen['orientation'] ?? '') !== 'portrait' ? 'selected' : '' ?>>افقی (Landscape)</option>
            <option value="portrait"  <?= ($screen['orientation'] ?? '') === 'portrait' ? 'selected' : '' ?>>عمودی (Portrait)</option>
          </select>
        </div>
        <div class="field">
          <label class="label" for="s-res">رزولوشن</label>
          <select name="resolution" id="s-res" class="select">
            <?php foreach (['1920x1080' => '1920×1080 (Full HD)', '3840x2160' => '3840×2160 (4K)', '1280x720' => '1280×720 (HD)', '1080x1920' => '1080×1920 (Portrait)'] as $v => $l): ?>
            <option value="<?= $v ?>" <?= ($screen['resolution'] ?? '1920x1080') === $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label class="label" for="s-loc">موقعیت / شعبه</label>
          <select name="location_id" id="s-loc" class="select">
            <option value="">— بدون موقعیت —</option>
            <?php foreach ($locations as $loc): ?>
            <option value="<?= (int)$loc['id'] ?>" <?= (int)$screen['location_id'] === (int)$loc['id'] ? 'selected' : '' ?>><?= e($loc['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label class="label" for="screen_type_sel">نوع صفحه</label>
          <select name="screen_type" id="screen_type_sel" class="select">
            <option value="signage"    <?= $screenType === 'signage' ? 'selected' : '' ?>>تابلو (محتوای دیجیتال)</option>
            <option value="iptv"       <?= $screenType === 'iptv' ? 'selected' : '' ?>>IPTV (کانال زنده)</option>
            <option value="inflight"   <?= $screenType === 'inflight' ? 'selected' : '' ?>>In-Flight (داخل هواپیما)</option>
            <option value="monitor_3d" <?= $screenType === 'monitor_3d' ? 'selected' : '' ?>>Monitor 3D (نمایشگر سه‌بعدی)</option>
          </select>
        </div>
        <div class="field">
          <label class="label" for="group_id_sel">گروه</label>
          <select name="group_id" id="group_id_sel" class="select">
            <option value="">— بدون گروه —</option>
            <?php foreach ($allGroups ?? [] as $g): ?>
            <option value="<?= (int)$g['id'] ?>" data-type="<?= e($g['type'] ?? '') ?>"
                    <?= (int)$screen['group_id'] === (int)$g['id'] ? 'selected' : '' ?>>
              <?= e($g['name']) ?> (<?= e($g['type'] ?? '') ?>)
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php /* محل (Zone): پلی‌لیست می‌تواند روی کل یک محل منتشر شود، پس این
                 فیلد تنها راه رسیدن برنامهٔ «همهٔ صفحه‌های لابی» به این صفحه
                 است. برای تلویزیون اتاق پنهان است چون پلی‌لیست پخش نمی‌کند. */ ?>
        <div class="field" id="venue-section">
          <label class="label" for="s-venue">محل در هتل (Zone)</label>
          <select name="venue_id" id="s-venue" class="select">
            <option value="">— تعیین نشده —</option>
            <?php foreach ($venues ?? [] as $v): ?>
            <option value="<?= (int)$v['id'] ?>" <?= (int)($screen['venue_id'] ?? 0) === (int)$v['id'] ? 'selected' : '' ?>>
              <?= e($v['name']) ?><?= !empty($v['floor']) ? ' — طبقهٔ ' . e($v['floor']) : '' ?>
            </option>
            <?php endforeach; ?>
          </select>
          <?php if (empty($venues)): ?>
          <div class="hint">هنوز محلی ثبت نشده — <a href="/admin/zones">ساخت محل</a></div>
          <?php endif; ?>
        </div>
        <div class="field">
          <label class="label" for="s-tags">برچسب‌ها</label>
          <input type="text" id="s-tags" name="tags" class="input" value="<?= e($screen['tags'] ?? '') ?>" placeholder="tv-lobby, floor-1, …">
        </div>
      </div>

      <?php /* برای تلویزیون اتاق پنهان است: پروفایل پلیر اتاق هیچ ارجاعی به
               پلی‌لیست ندارد، پس انتخابش بی‌صدا بی‌اثر می‌ماند. */ ?>
      <div class="field" id="playlist-section">
        <label class="label" for="s-playlist">پلی‌لیستی که روی این صفحه پخش شود</label>
        <select name="current_playlist_id" id="s-playlist" class="select">
          <option value="">— هیچ‌کدام —</option>
          <?php foreach ($playlists ?? [] as $pl):
            $plw = $pl['screen_type'] ?? 'any';
            $tag = $plw === 'any' ? ' (هر دو)' : ''; ?>
          <option value="<?= (int)$pl['id'] ?>" <?= (int)($screen['current_playlist_id'] ?? 0) === (int)$pl['id'] ? 'selected' : '' ?>>
            <?= e((string)$pl['name'] . $tag) ?>
          </option>
          <?php endforeach; ?>
        </select>
        <div class="hint">
          یک <b>برنامهٔ زمان‌بندی‌شدهٔ مخصوص همین صفحه</b> بر این انتخاب مقدم است؛
          در عوض این انتخاب بر برنامه‌های «همهٔ صفحه‌ها» مقدم می‌شود.
        </div>
        <?php $curPl = (int)($screen['current_playlist_id'] ?? 0); ?>
        <div class="hm-note">
          <i class="fas fa-circle-info"></i>
          <div>
            <b>لوگو، دمای هوا، نوار متحرک و پس‌زمینه</b> روی خودِ پلی‌لیست تنظیم می‌شوند،
            نه اینجا — تا هر تابلو برند خودش را داشته باشد.
            <?php if ($curPl > 0): ?>
            <a href="/admin/playlists/<?= $curPl ?>/edit">تنظیم برندینگ همین پلی‌لیست ←</a>
            <?php else: ?>
            ابتدا یک پلی‌لیست انتخاب و ذخیره کنید.
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- IPTV -->
      <div class="hm-section" id="iptv-menu-section" data-when-type="iptv" hidden>
        <div class="hm-section-h"><i class="fas fa-bars"></i> منوی IPTV — محتوای قابل انتخاب توسط کاربر</div>
        <div class="field">
          <label class="label" for="iptv_menu_sel">انتخاب منو</label>
          <select name="iptv_menu_id" id="iptv_menu_sel" class="select">
            <option value="">— بدون منو —</option>
            <?php foreach ($iptvMenus ?? [] as $menu): ?>
            <option value="<?= (int)$menu['id'] ?>" data-group="<?= (int)($menu['group_id'] ?? 0) ?>"
                    <?= (int)($screen['iptv_menu_id'] ?? 0) === (int)$menu['id'] ? 'selected' : '' ?>>
              <?= e($menu['name']) ?><?= !empty($menu['group_name']) ? ' (' . e($menu['group_name']) . ')' : '' ?> (<?= e($num($menu['item_count'] ?? 0)) ?> آیتم)
            </option>
            <?php endforeach; ?>
          </select>
          <div class="hint"><a href="/admin/iptv/menus" target="_blank">مدیریت منوها</a></div>
        </div>
        <div id="menu-items-preview" hidden>
          <div class="hint">آیتم‌های این منو:</div>
          <div id="menu-items-chips" class="hm-tag-row"></div>
        </div>
        <div class="field">
          <label class="label" for="iptv_room_sel"><i class="fas fa-door-open"></i> اتاق / واحد <span class="hm-muted">(اختیاری)</span></label>
          <select name="iptv_room_id" id="iptv_room_sel" class="select">
            <option value="">— بدون اتاق —</option>
            <?php foreach ($iptvRooms ?? [] as $room): ?>
            <option value="<?= (int)$room['id'] ?>" <?= (string)($screen['iptv_room_id'] ?? '') === (string)$room['id'] ? 'selected' : '' ?>>
              <?= e($room['room_number']) ?><?= !empty($room['room_name']) ? ' — ' . e($room['room_name']) : '' ?><?= $room['floor'] !== null ? ' (طبقه ' . e($num($room['floor'])) . ')' : '' ?>
            </option>
            <?php endforeach; ?>
          </select>
          <div class="hint">
            با انتخاب اتاق، شماره اتاق روی TV نمایش می‌یابد و می‌توانید از طریق PMS پیام بفرستید.
            <a href="/admin/iptv/rooms" target="_blank">اتاق‌ها</a>
          </div>
        </div>
      </div>

      <!-- In-Flight -->
      <div class="hm-section" id="inflight-section" data-when-type="inflight" hidden>
        <div class="hm-section-h"><i class="fas fa-plane"></i> پرواز — اطلاعات نمایش داده می‌شود</div>
        <div class="field">
          <label class="label" for="inflight_flight_sel">انتخاب پرواز</label>
          <select name="inflight_flight_id" id="inflight_flight_sel" class="select">
            <option value="">— بدون پرواز —</option>
            <?php foreach ($inflightFlights ?? [] as $fl): ?>
            <option value="<?= (int)$fl['id'] ?>" <?= (string)($screen['inflight_flight_id'] ?? '') === (string)$fl['id'] ? 'selected' : '' ?>>
              <?= e($fl['flight_number']) ?><?= $fl['origin_iata'] ? ' (' . e($fl['origin_iata']) . ' → ' . e($fl['dest_iata'] ?? '?') . ')' : '' ?><?= !empty($fl['airline_name']) ? ' — ' . e($fl['airline_name']) : '' ?>
            </option>
            <?php endforeach; ?>
          </select>
          <div class="hint">
            نمایشگر اطلاعات پرواز (نقشه، ارتفاع، سرعت، ETA) را برای مسافران نشان می‌دهد.
            <a href="/admin/inflight" target="_blank">مدیریت پروازها</a>
          </div>
        </div>
      </div>

      <!-- Monitor 3D -->
      <div class="hm-section" id="monitor3d-section" data-when-type="monitor_3d" hidden>
        <div class="hm-section-h"><i class="fas fa-cube"></i> مانیتور سه‌بعدی — تنظیمات عمق و جلوه</div>
        <p class="hint">برای تنظیمات پیشرفته (فرمت، عمق، رنگ هولوگرام، parallax) به صفحهٔ اختصاصی بروید.</p>
        <div class="hm-inline-actions">
          <a class="btn btn-secondary btn-sm" href="/admin/monitor3d"><i class="fas fa-sliders"></i> تنظیمات پیشرفته</a>
          <a class="btn btn-ghost btn-sm" href="/admin/monitor3d/<?= (int)$screen['id'] ?>/preview" target="_blank"><i class="fas fa-eye"></i> پیش‌نمایش پلیر</a>
        </div>
      </div>

      <div class="hm-form-actions">
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> ذخیره اطلاعات</button>
      </div>
    </form>
  </div>
</section>

<!-- ═══ فعال‌سازی ══════════════════════════════════════════════════════ -->
<section id="sec-activation" data-panel="activation" role="tabpanel" aria-labelledby="stab-activation" hidden>
  <div class="hm-panel">
    <div class="hm-panel-h"><i class="fas fa-qrcode"></i> فعال‌سازی صفحهٔ نمایش</div>

    <?php
    $steps = [
      ['کد جدید',        'بازتولید کد ۶ رقمی',            $actCode || $isActive],
      ['باز کردن پلیر',  'آدرس را در TV باز کنید',        $isActive || $actValid],
      ['وارد کردن کد',   'کد را در صفحهٔ TV وارد کنید',    $isActive],
      ['پلی‌لیست',        'از زمان‌بندی وصل کنید',          $isActive],
    ];
    ?>
    <ol class="hm-steps">
      <?php foreach ($steps as $i => [$t, $desc, $done]): ?>
      <li class="hm-step<?= $done ? ' is-done' : '' ?>">
        <span class="hm-step-num"><?= $done ? '<i class="fas fa-check"></i>' : e($num($i + 1)) ?></span>
        <span class="hm-step-title"><?= e($t) ?></span>
        <span class="hm-step-desc"><?= e($desc) ?></span>
      </li>
      <?php endforeach; ?>
    </ol>

    <div class="hm-activation">
      <div class="hm-activation-code<?= $actValid ? ' is-live' : '' ?>" aria-live="polite">
        <?= $actValid ? e($actCode) : '──────' ?>
      </div>
      <form method="POST" action="/admin/screens/<?= (int)$screen['id'] ?>" class="hm-form-inline">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="regenerate_code">
        <button type="submit" class="btn btn-secondary"><i class="fas fa-rotate"></i> کد جدید</button>
      </form>
    </div>
    <?php if ($actValid): ?>
    <p class="hint hm-center">
      اعتبار تا <b><?= e(date('H:i:s', strtotime($actExpiry))) ?></b> —
      <?= e($num(max(0, (int)((strtotime($actExpiry) - time()) / 60)))) ?> دقیقه مانده
    </p>
    <?php endif; ?>

    <div class="hm-url-box">
      <p class="hint"><i class="fas fa-tv"></i> آدرس پلیر (یکسان برای همهٔ صفحه‌ها):</p>
      <div class="hm-url-row">
        <code id="player-url"><?= e(env('APP_URL', 'http://localhost')) ?>/player/</code>
        <button type="button" class="btn btn-secondary btn-sm" id="copy-player-url"><i class="fas fa-copy"></i> کپی</button>
        <a class="btn btn-ghost btn-sm" href="/player/" target="_blank" rel="noopener"><i class="fas fa-up-right-from-square"></i> باز کن</a>
      </div>
      <p class="hint">
        مرورگر/TV را به این آدرس ببرید، سپس کد فعال‌سازی بالا را وارد کنید تا این صفحه متصل شود.
      </p>
    </div>
  </div>
</section>

<!-- ═══ پلیر ══════════════════════════════════════════════════════════ -->
<section id="sec-player" data-panel="player" role="tabpanel" aria-labelledby="stab-player" hidden>
  <form method="POST" action="/admin/screens/<?= (int)$screen['id'] ?>" class="hm-form">
    <?= csrf_field() ?>
    <input type="hidden" name="section" value="overlay">

    <div class="hm-panel">
      <div class="hm-panel-h"><i class="fas fa-tv"></i> پروفایل پلیر</div>
      <div class="hm-profile-grid" id="profile-grid">
        <?php foreach ($profiles as $pk => [$ico, $name, $desc]): $on = $currentProfile === $pk; ?>
        <button type="button" class="hm-profile<?= $on ? ' is-on' : '' ?>" data-profile="<?= e($pk) ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>">
          <i class="fas <?= $ico ?>"></i>
          <b><?= e($name) ?></b>
          <span><?= e($desc) ?></span>
        </button>
        <?php endforeach; ?>
      </div>
      <input type="hidden" name="settings[player_profile]" id="pp-input" value="<?= e($currentProfile) ?>">
    </div>

    <div class="hm-panel">
      <div class="hm-panel-h"><i class="fas fa-layer-group"></i> تنظیمات نمایش</div>
      <div class="hm-grid-2">

        <div class="hm-subcard">
          <div class="hm-subcard-h"><i class="fas fa-image"></i> لوگو</div>
          <div class="field">
            <label class="label" for="p-logo">آدرس لوگو (URL)</label>
            <input type="url" id="p-logo" name="settings[logo_url]" class="input" placeholder="https://example.com/logo.png" value="<?= e($settings['logo_url'] ?? '') ?>">
          </div>
          <div class="hm-grid-2">
            <div class="field">
              <label class="label" for="p-logo-pos">موقعیت</label>
              <select name="settings[logo_position]" id="p-logo-pos" class="select">
                <?php foreach (['bottom-right' => 'پایین راست', 'bottom-left' => 'پایین چپ', 'top-right' => 'بالا راست', 'top-left' => 'بالا چپ'] as $v => $l): ?>
                <option value="<?= $v ?>" <?= ($settings['logo_position'] ?? 'bottom-right') === $v ? 'selected' : '' ?>><?= $l ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label class="label" for="p-logo-size">اندازه (px)</label>
              <input type="number" id="p-logo-size" name="settings[logo_size]" class="input" value="<?= e($settings['logo_size'] ?? 120) ?>" min="40" max="400">
            </div>
          </div>
          <div class="field">
            <label class="label" for="p-logo-op">شفافیت <output id="logo-op-val"><?= e($settings['logo_opacity'] ?? .8) ?></output></label>
            <input type="range" id="p-logo-op" name="settings[logo_opacity]" min=".1" max="1" step=".05" value="<?= e($settings['logo_opacity'] ?? .8) ?>">
          </div>
        </div>

        <div class="hm-subcard">
          <div class="hm-subcard-h"><i class="fas fa-scroll"></i> نوار متحرک</div>
          <div class="field">
            <label class="label" for="p-ticker">متن نوار</label>
            <textarea id="p-ticker" name="settings[ticker_text]" class="textarea" rows="2" placeholder="آخرین اخبار · اطلاعیه …"><?= e($settings['ticker_text'] ?? '') ?></textarea>
          </div>
          <div class="hm-grid-2">
            <div class="field">
              <label class="label" for="p-ticker-color">رنگ متن</label>
              <input type="color" id="p-ticker-color" name="settings[ticker_color]" class="input hm-color" value="<?= e($settings['ticker_color'] ?? '#ffffff') ?>">
            </div>
            <div class="field">
              <label class="label" for="p-ticker-speed">سرعت</label>
              <input type="number" id="p-ticker-speed" name="settings[ticker_speed]" class="input" value="<?= e($settings['ticker_speed'] ?? 40) ?>" min="5" max="200">
            </div>
          </div>
        </div>

        <div class="hm-subcard">
          <div class="hm-subcard-h"><i class="fas fa-clock"></i> ساعت</div>
          <div class="hm-grid-2">
            <div class="field">
              <label class="label" for="p-clock">نمایش ساعت</label>
              <select name="settings[show_clock]" id="p-clock" class="select">
                <option value="0" <?= empty($settings['show_clock']) ? 'selected' : '' ?>>خاموش</option>
                <option value="1" <?= !empty($settings['show_clock']) ? 'selected' : '' ?>>روشن</option>
              </select>
            </div>
            <div class="field">
              <label class="label" for="p-clock-pos">موقعیت</label>
              <select name="settings[clock_position]" id="p-clock-pos" class="select">
                <?php foreach (['top-right' => 'بالا راست', 'top-left' => 'بالا چپ', 'bottom-right' => 'پایین راست', 'bottom-left' => 'پایین چپ'] as $v => $l): ?>
                <option value="<?= $v ?>" <?= ($settings['clock_position'] ?? 'top-right') === $v ? 'selected' : '' ?>><?= $l ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>

        <div class="hm-subcard">
          <div class="hm-subcard-h"><i class="fas fa-sun"></i> روشنایی و صدا</div>
          <div class="field">
            <label class="label" for="p-bright">روشنایی (%) <output id="br-val"><?= e($settings['brightness'] ?? 100) ?>%</output></label>
            <input type="range" id="p-bright" name="settings[brightness]" min="10" max="100" step="5" value="<?= e($settings['brightness'] ?? 100) ?>">
          </div>
          <div class="field">
            <label class="label" for="p-vol">صدای پیش‌فرض (%) <output id="vol-val"><?= e($settings['volume'] ?? 100) ?>%</output></label>
            <input type="range" id="p-vol" name="settings[volume]" min="0" max="100" step="5" value="<?= e($settings['volume'] ?? 100) ?>">
          </div>
        </div>

      </div>
    </div>

    <!-- ظاهر IPTV -->
    <div class="hm-panel" id="iptv-appearance-card" data-when-type="iptv" hidden>
      <div class="hm-panel-h"><i class="fas fa-satellite-dish"></i> ظاهر پلیر IPTV <span class="hm-muted">ویژهٔ صفحه‌های IPTV</span></div>
      <div class="hm-grid-2">

        <div class="hm-subcard">
          <div class="hm-subcard-h"><i class="fas fa-image"></i> پس‌زمینه</div>
          <div class="field">
            <label class="label" for="p-iptv-bg">آدرس تصویر (URL)</label>
            <input type="url" id="p-iptv-bg" name="settings[iptv_bg_image]" class="input" placeholder="https://example.com/bg.jpg" value="<?= e($settings['iptv_bg_image'] ?? '') ?>">
          </div>
          <div class="field">
            <label class="label" for="p-iptv-dim">تاریکی پس‌زمینه <output id="bg-dim-v"><?= e($num(round(($settings['iptv_bg_dim'] ?? .55) * 100))) ?>%</output></label>
            <input type="range" id="p-iptv-dim" name="settings[iptv_bg_dim]" min="0" max="1" step=".05" value="<?= e($settings['iptv_bg_dim'] ?? .55) ?>">
          </div>
          <div class="field">
            <label class="label" for="p-iptv-blur">بلور (blur) <output id="bg-blur-v"><?= e($num($settings['iptv_bg_blur'] ?? 0)) ?>px</output></label>
            <input type="range" id="p-iptv-blur" name="settings[iptv_bg_blur]" min="0" max="20" step="1" value="<?= e($settings['iptv_bg_blur'] ?? 0) ?>">
          </div>
          <div class="field">
            <label class="label" for="p-iptv-accent">رنگ accent (کارت‌ها، فوکوس)</label>
            <div class="hm-color-row">
              <input type="color" id="p-iptv-accent" name="settings[iptv_accent]" class="input hm-color" value="<?= e($settings['iptv_accent'] ?? '#ef4444') ?>">
              <input type="text" id="accent-hex-input" class="input" dir="ltr" value="<?= e($settings['iptv_accent'] ?? '#ef4444') ?>" placeholder="#ef4444">
            </div>
          </div>
        </div>

        <div class="hm-subcard">
          <div class="hm-subcard-h"><i class="fas fa-hand-wave"></i> پیام خوش‌آمدگویی</div>
          <div class="field">
            <label class="label" for="p-iptv-logo">آدرس لوگو (URL)</label>
            <input type="url" id="p-iptv-logo" name="settings[iptv_logo_url]" class="input" placeholder="https://example.com/logo.png" value="<?= e($settings['iptv_logo_url'] ?? $settings['logo_url'] ?? '') ?>">
          </div>
          <div class="field">
            <label class="label" for="p-iptv-title">عنوان اصلی</label>
            <input type="text" id="p-iptv-title" name="settings[iptv_welcome_title]" class="input" placeholder="مثلاً: خوش آمدید · Welcome" value="<?= e($settings['iptv_welcome_title'] ?? '') ?>">
          </div>
          <div class="field">
            <label class="label" for="p-iptv-sub">زیرعنوان</label>
            <input type="text" id="p-iptv-sub" name="settings[iptv_welcome_sub]" class="input" placeholder="مثلاً: لطفاً گزینهٔ مورد نظر را انتخاب کنید" value="<?= e($settings['iptv_welcome_sub'] ?? '') ?>">
          </div>
        </div>

        <div class="hm-subcard">
          <div class="hm-subcard-h"><i class="fas fa-scroll"></i> تیزر / نوار متحرک</div>
          <div class="field">
            <label class="label" for="p-iptv-ticker">متن نوار</label>
            <textarea id="p-iptv-ticker" name="settings[ticker_text]" class="textarea" rows="2" placeholder="آخرین اخبار · اطلاعیه · Welcome…"><?= e($settings['ticker_text'] ?? '') ?></textarea>
          </div>
          <div class="hm-grid-2">
            <div class="field">
              <label class="label" for="p-iptv-tc">رنگ متن</label>
              <input type="color" id="p-iptv-tc" name="settings[ticker_color]" class="input hm-color" value="<?= e($settings['ticker_color'] ?? '#ffffff') ?>">
            </div>
            <div class="field">
              <label class="label" for="p-iptv-tbg">رنگ پس‌زمینه</label>
              <input type="color" id="p-iptv-tbg" name="settings[ticker_bg_color]" class="input hm-color" value="<?= e($settings['ticker_bg_color'] ?? '#000000') ?>">
            </div>
          </div>
          <div class="field">
            <label class="label" for="p-iptv-speed">سرعت</label>
            <input type="number" id="p-iptv-speed" name="settings[ticker_speed]" class="input" value="<?= e($settings['ticker_speed'] ?? 40) ?>" min="5" max="200">
          </div>
        </div>

        <div class="hm-subcard">
          <div class="hm-subcard-h"><i class="fas fa-eye"></i> پیش‌نمایش پلیر</div>
          <div class="hm-preview-box">
            <i class="fas fa-satellite-dish"></i>
            <span>بعد از ذخیره، روی «پلیر» کلیک کنید</span>
          </div>
          <a class="btn btn-secondary btn-sm" href="/player/" target="_blank" rel="noopener"><i class="fas fa-up-right-from-square"></i> باز کردن پلیر IPTV</a>
        </div>

      </div>
    </div>

    <div class="hm-form-actions">
      <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> ذخیره تنظیمات پلیر</button>
    </div>
  </form>
</section>

<!-- ═══ پخش فوری ══════════════════════════════════════════════════════ -->
<section id="sec-broadcast" data-panel="broadcast" role="tabpanel" aria-labelledby="stab-broadcast" hidden>
  <div class="hm-panel">
    <div class="hm-panel-h"><i class="fas fa-bolt"></i> پخش فوری روی صفحه</div>

    <div class="hm-bc-types" id="bc-types">
      <button type="button" class="hm-bc-type is-on" data-bc-type="image"><i class="fas fa-image"></i> تصویر</button>
      <button type="button" class="hm-bc-type" data-bc-type="video"><i class="fas fa-film"></i> ویدیو</button>
      <button type="button" class="hm-bc-type" data-bc-type="url"><i class="fas fa-globe"></i> وب</button>
      <button type="button" class="hm-bc-type" data-bc-type="text"><i class="fas fa-font"></i> متن</button>
    </div>

    <div id="bc-media-wrap">
      <div id="bc-grid" class="hm-media-grid">
        <div class="hm-media-empty"><i class="fas fa-spinner fa-spin"></i> بارگذاری…</div>
      </div>
      <div class="field">
        <label class="label" for="bc-direct">یا URL مستقیم</label>
        <input id="bc-direct" type="url" class="input" dir="ltr" placeholder="https://…">
      </div>
    </div>

    <div id="bc-url-wrap" hidden>
      <div class="field">
        <label class="label" for="bc-webpage">آدرس صفحه</label>
        <input id="bc-webpage" type="url" class="input" dir="ltr" placeholder="https://example.com">
      </div>
    </div>

    <div id="bc-text-wrap" hidden>
      <div class="field">
        <label class="label" for="bc-txt">متن پیام</label>
        <textarea id="bc-txt" class="textarea" rows="3" placeholder="پیام اضطراری…"></textarea>
      </div>
      <div class="hm-grid-2">
        <div class="field">
          <label class="label" for="bc-tc">رنگ متن</label>
          <input id="bc-tc" type="color" class="input hm-color" value="#ffffff">
        </div>
        <div class="field">
          <label class="label" for="bc-bg">رنگ زمینه</label>
          <input id="bc-bg" type="color" class="input hm-color" value="#000000">
        </div>
      </div>
    </div>

    <div class="hm-grid-2">
      <div class="field">
        <label class="label" for="bc-dur">مدت نمایش</label>
        <select id="bc-dur" class="select">
          <option value="15">۱۵ ثانیه</option>
          <option value="30" selected>۳۰ ثانیه</option>
          <option value="60">۱ دقیقه</option>
          <option value="300">۵ دقیقه</option>
          <option value="0">تا توقف</option>
        </select>
      </div>
      <div class="field">
        <label class="label" for="bc-tgt">هدف</label>
        <select id="bc-tgt" class="select">
          <option value="this">این صفحه</option>
          <option value="all">همهٔ صفحه‌ها</option>
        </select>
      </div>
    </div>

    <div class="hm-inline-actions">
      <button type="button" class="btn btn-primary" id="bc-send"><i class="fas fa-bolt"></i> پخش فوری</button>
      <button type="button" class="btn btn-danger" id="bc-stop-btn" hidden><i class="fas fa-stop"></i> توقف</button>
    </div>

    <div id="bc-preview" class="hm-preview" hidden>
      <div class="hm-preview-h"><i class="fas fa-eye"></i> در حال پخش</div>
      <div id="bc-preview-inner" class="hm-preview-body"></div>
    </div>
  </div>
</section>

<!-- ═══ وضعیت ═════════════════════════════════════════════════════════ -->
<section id="sec-status" data-panel="status" role="tabpanel" aria-labelledby="stab-status" hidden>
  <div class="hm-panel">
    <div class="hm-panel-h"><i class="fas fa-chart-line"></i> اطلاعات وضعیت</div>
    <?php foreach ([
      'کد صفحه'     => $screen['code'],
      'وضعیت'       => $screen['status'] ?? '—',
      'آنلاین'      => $isOnline ? 'بله' : 'خیر',
      'رزولوشن'     => $screen['resolution'] ?? '—',
      'جهت'         => $screen['orientation'] ?? '—',
      'آخرین ارتباط'=> $screen['last_seen_at'] ? timeAgo($screen['last_seen_at']) : '—',
      'آخرین IP'    => $screen['last_ip'] ?? '—',
      'پروفایل پلیر'=> $profiles[$currentProfile][1] ?? $currentProfile,
    ] as $k => $v): ?>
    <div class="hm-kv-row">
      <span><?= e($k) ?></span>
      <b dir="auto"><?= e((string)$v) ?></b>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="hm-panel">
    <div class="hm-panel-h"><i class="fas fa-terminal"></i> دستورات از راه دور</div>
    <div class="hm-cmd-grid">
      <?php foreach (['reload' => ['fa-rotate', 'بارگذاری'], 'reboot' => ['fa-power-off', 'ریستارت'], 'screenshot' => ['fa-camera', 'اسکرین‌شات']] as $cmd => [$ico, $lbl]): ?>
      <form method="POST" action="/admin/screens/<?= (int)$screen['id'] ?>" class="hm-form-inline">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="command">
        <input type="hidden" name="command" value="<?= e($cmd) ?>">
        <button type="submit" class="btn btn-secondary btn-block"><i class="fas <?= $ico ?>"></i> <?= e($lbl) ?></button>
      </form>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="hm-panel">
    <div class="hm-panel-h"><i class="fas fa-heartbeat"></i> Heartbeatهای اخیر</div>
    <?php if (empty($heartbeats)): ?>
      <?php $empty = ['icon' => 'fa-heart-crack', 'title' => 'هنوز heartbeatی دریافت نشده', 'text' => 'وقتی دستگاه وصل شود، هر چند دقیقه یک بار اینجا ثبت می‌شود.']; include VIEWS_PATH . '/partials/ui/empty.php'; ?>
    <?php else: ?>
      <?php foreach (array_slice($heartbeats, 0, 10) as $hb): ?>
      <div class="hm-hb-row">
        <span class="dot"></span>
        <span><?= e($hb['app_version'] ?? '—') ?></span>
        <span class="hm-muted" dir="ltr"><?= e(timeAgo($hb['created_at'])) ?></span>
      </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</section>

</div><!-- /main column -->

<!-- ═══ ستون کناری ═════════════════════════════════════════════════════ -->
<aside class="hm-stack">
  <div class="hm-panel">
    <div class="hm-panel-h">خلاصه</div>
    <div class="hm-kv-row"><span>وضعیت</span><b><span class="hm-badge <?= $statusTone ?>"><?= e($statusLabel) ?></span></b></div>
    <div class="hm-kv-row"><span>آنلاین</span><b><?= $isOnline ? 'بله' : 'خیر' ?></b></div>
    <div class="hm-kv-row"><span>پروفایل</span><b><?= e($profiles[$currentProfile][1] ?? $currentProfile) ?></b></div>
    <div class="hm-kv-row"><span>آخرین ارتباط</span><b><?= $screen['last_seen_at'] ? e(timeAgo($screen['last_seen_at'])) : '—' ?></b></div>
  </div>

  <div class="hm-panel">
    <div class="hm-panel-h"><i class="fas fa-calendar"></i> زمان‌بندی</div>
    <a href="/admin/schedules" class="btn btn-secondary btn-block"><i class="fas fa-plus"></i> افزودن زمان‌بندی</a>
  </div>
</aside>
</div><!-- /hm-detail -->

<script>
(function () {
  'use strict';
  var SID = <?= (int)$screen['id'] ?>;

  /* ── تب‌ها ─────────────────────────────────────────────────────── */
  function showTab(t) {
    document.querySelectorAll('[data-panel]').forEach(function (p) {
      p.hidden = p.getAttribute('data-panel') !== t;
    });
    document.querySelectorAll('[data-tab]').forEach(function (b) {
      var on = b.getAttribute('data-tab') === t;
      b.classList.toggle('active', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    if (t === 'broadcast') { try { bcType(_bcType); } catch (e) {} }
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-tab]');
    if (b) showTab(b.getAttribute('data-tab'));
  });

  /* ── نوع صفحه: بخش‌های مشروط ───────────────────────────────────── */
  function applyType(type) {
    document.querySelectorAll('[data-when-type]').forEach(function (el) {
      el.hidden = el.getAttribute('data-when-type') !== type;
    });
    var plSec = document.getElementById('playlist-section');
    var vnSec = document.getElementById('venue-section');
    if (plSec) plSec.hidden = type === 'iptv';
    if (vnSec) vnSec.hidden = type === 'iptv';
    var grp = document.getElementById('group_id_sel');
    if (grp) {
      Array.prototype.forEach.call(grp.options, function (opt) {
        if (!opt.value) return;
        var gt = opt.getAttribute('data-type') || '';
        opt.hidden = !(gt === type || gt === '');
      });
    }
  }
  var typeSel = document.getElementById('screen_type_sel');
  if (typeSel) {
    typeSel.addEventListener('change', function () { applyType(this.value); });
    applyType(typeSel.value);
  }

  /* ── منوهای IPTV: فیلتر بر اساس گروه + پیش‌نمایش ────────────────── */
  var menuSel = document.getElementById('iptv_menu_sel');
  var grpSel  = document.getElementById('group_id_sel');

  function filterMenus() {
    if (!menuSel) return;
    var gid = grpSel && grpSel.value ? parseInt(grpSel.value, 10) : null;
    Array.prototype.forEach.call(menuSel.options, function (opt) {
      if (!opt.value) return;
      var og = opt.getAttribute('data-group') ? parseInt(opt.getAttribute('data-group'), 10) : null;
      opt.hidden = !(!gid || og === gid);
    });
    var cur = menuSel.options[menuSel.selectedIndex];
    if (cur && cur.hidden) menuSel.value = '';
    showMenuPreview(menuSel.value);
  }

  function showMenuPreview(menuId) {
    var preview = document.getElementById('menu-items-preview');
    var chips   = document.getElementById('menu-items-chips');
    if (!preview || !chips) return;
    if (!menuId) { preview.hidden = true; return; }
    fetch('/api/v1/iptv/menus/' + encodeURIComponent(menuId))
      .then(function (r) { return r.json(); })
      .then(function (d) {
        var items = (d.data && d.data.items) || [];
        if (!items.length) { preview.hidden = true; return; }
        chips.innerHTML = items.map(function (it) {
          return '<span class="hm-tag"><i class="' + (it.icon || 'fas fa-circle') + '"></i> ' + it.label + '</span>';
        }).join('');
        preview.hidden = false;
      })
      .catch(function () { preview.hidden = true; });
  }
  if (menuSel) menuSel.addEventListener('change', function () { showMenuPreview(this.value); });
  if (grpSel)  grpSel.addEventListener('change', filterMenus);
  filterMenus();

  /* ── پروفایل پلیر ──────────────────────────────────────────────── */
  var ppInput = document.getElementById('pp-input');
  document.querySelectorAll('[data-profile]').forEach(function (b) {
    b.addEventListener('click', function () {
      var p = b.getAttribute('data-profile');
      if (ppInput) ppInput.value = p;
      document.querySelectorAll('[data-profile]').forEach(function (x) {
        var on = x === b;
        x.classList.toggle('is-on', on);
        x.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    });
  });

  /* ── خروجی زندهٔ اسلایدرها ─────────────────────────────────────── */
  function bindRange(id, outId, fmt) {
    var r = document.getElementById(id), o = document.getElementById(outId);
    if (!r || !o) return;
    r.addEventListener('input', function () { o.textContent = fmt ? fmt(this.value) : this.value; });
  }
  bindRange('p-logo-op', 'logo-op-val');
  bindRange('p-bright', 'br-val', function (v) { return v + '%'; });
  bindRange('p-vol', 'vol-val', function (v) { return v + '%'; });
  bindRange('p-iptv-dim', 'bg-dim-v', function (v) { return Math.round(v * 100) + '%'; });
  bindRange('p-iptv-blur', 'bg-blur-v', function (v) { return v + 'px'; });

  var accentColor = document.getElementById('p-iptv-accent');
  var accentHex   = document.getElementById('accent-hex-input');
  if (accentColor && accentHex) {
    accentColor.addEventListener('input', function () { accentHex.value = this.value; });
    accentHex.addEventListener('input', function () { if (/^#[0-9a-f]{6}$/i.test(this.value)) accentColor.value = this.value; });
  }

  /* ── کپی آدرس پلیر ─────────────────────────────────────────────── */
  var copyBtn = document.getElementById('copy-player-url');
  if (copyBtn) copyBtn.addEventListener('click', function () {
    var url = (document.getElementById('player-url') || {}).textContent || '';
    (navigator.clipboard ? navigator.clipboard.writeText(url.trim()) : Promise.reject())
      .then(function () { HM.toast('success', 'آدرس کپی شد.'); })
      .catch(function () { HM.toast('error', 'کپی نشد — دستی انتخاب کنید.'); });
  });

  /* ── پخش فوری ──────────────────────────────────────────────────── */
  var _bcType = 'image', _bcMediaId = null;

  function bcType(t) {
    _bcType = t; _bcMediaId = null;
    document.querySelectorAll('[data-bc-type]').forEach(function (b) {
      b.classList.toggle('is-on', b.getAttribute('data-bc-type') === t);
    });
    var media = document.getElementById('bc-media-wrap');
    var url   = document.getElementById('bc-url-wrap');
    var text  = document.getElementById('bc-text-wrap');
    if (media) media.hidden = !(t === 'image' || t === 'video');
    if (url)   url.hidden   = t !== 'url';
    if (text)  text.hidden  = t !== 'text';
    if (t === 'image' || t === 'video') loadBcMedia(t);
  }

  function loadBcMedia(type) {
    var g = document.getElementById('bc-grid');
    if (!g) return;
    fetch('/admin/screens/' + SID + '/media-list?type=' + encodeURIComponent(type))
      .then(function (r) { return r.json(); })
      .then(function (d) {
        var items = d.data || [];
        if (!items.length) {
          g.innerHTML = '<div class="hm-media-empty">رسانه‌ای نیست</div>';
          return;
        }
        var base = window.location.origin;
        g.innerHTML = items.map(function (m) {
          var thumb = m.thumbnail_path
            ? '<img src="' + base + m.thumbnail_path + '" alt="">'
            : '<div class="hm-media-ph"><i class="fas fa-play-circle"></i></div>';
          return '<button type="button" class="hm-media-item" data-media-id="' + m.id + '" data-media-url="' + (m.file_path || '').replace(/"/g, '&quot;') + '">'
            + thumb + '<span>' + m.name + '</span></button>';
        }).join('');
      })
      .catch(function () {});
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-bc-type]');
    if (b) { bcType(b.getAttribute('data-bc-type')); return; }
    var m = e.target.closest && e.target.closest('.hm-media-item');
    if (m) {
      _bcMediaId = parseInt(m.getAttribute('data-media-id'), 10);
      document.querySelectorAll('.hm-media-item').forEach(function (x) {
        x.classList.toggle('is-on', x === m);
      });
    }
  });

  function bcSend() {
    var fd = new FormData();
    fd.append('duration', document.getElementById('bc-dur').value);
    fd.append('target', document.getElementById('bc-tgt').value);

    if (_bcType === 'text') {
      var txt = document.getElementById('bc-txt').value.trim();
      if (!txt) { HM.toast('warning', 'متن الزامی است.'); return; }
      fd.append('type', 'text');
      fd.append('content', JSON.stringify({
        text: txt,
        color: document.getElementById('bc-tc').value,
        bg: document.getElementById('bc-bg').value
      }));
    } else if (_bcType === 'url') {
      var u = document.getElementById('bc-webpage').value.trim();
      if (!u) { HM.toast('warning', 'آدرس الزامی است.'); return; }
      fd.append('type', 'url');
      fd.append('content', u);
    } else {
      fd.append('type', _bcType);
      var direct = document.getElementById('bc-direct').value.trim();
      if (_bcMediaId) fd.append('media_id', _bcMediaId);
      else if (direct) fd.append('content', direct);
      else { HM.toast('warning', 'رسانه انتخاب کنید یا URL وارد کنید.'); return; }
    }

    fetch('/admin/screens/' + SID + '/broadcast', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        HM.toast(d.success ? 'success' : 'error', d.message || '');
        if (!d.success) return;
        document.getElementById('bc-stop-btn').hidden = false;
        var prev = document.getElementById('bc-preview');
        prev.hidden = false;
        document.getElementById('bc-preview-inner').textContent = d.message || 'ارسال شد';
        var dur = parseInt(document.getElementById('bc-dur').value, 10);
        if (dur > 0) setTimeout(function () { bcStop(true); }, dur * 1000);
      })
      .catch(function () {});
  }

  function bcStop(auto) {
    fetch('/admin/screens/' + SID + '/broadcast/clear', { method: 'POST', body: new FormData() })
      .then(function () {
        document.getElementById('bc-stop-btn').hidden = true;
        document.getElementById('bc-preview').hidden = true;
        if (!auto) HM.toast('success', 'پخش متوقف شد.');
      })
      .catch(function () {});
  }

  var sendBtn = document.getElementById('bc-send');
  if (sendBtn) sendBtn.addEventListener('click', bcSend);
  var stopBtn = document.getElementById('bc-stop-btn');
  if (stopBtn) stopBtn.addEventListener('click', function () { bcStop(false); });

  /* ── تب اولیه ──────────────────────────────────────────────────── */
  showTab('info');
})();
</script>

<?php include VIEWS_PATH . '/partials/layout_footer.php'; ?>
