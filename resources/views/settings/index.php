<?php
/**
 * تنظیمات + پزشک سیستم.
 *
 * بازطراحی v1.6.0: بخش «پزشک سیستم» اول صفحه است چون کار روزمرهٔ
 * اپراتور همین است — دیدن اینکه چرا پخش قطع شده و راه‌اندازی دوبارهٔ
 * سرویس، بدون SSH. تنظیمات سازمان و شعبه‌ها پایین‌تر.
 *
 * @var array $tenant
 * @var array $locations
 * @var array $doctor
 */
$title = $title ?? 'تنظیمات سیستم';
include VIEWS_PATH . '/partials/layout.php';

$num = static fn($n) => function_exists('persianNumber') ? persianNumber((int)$n) : (string)(int)$n;
$bytes = static function (int $b): string {
    if ($b <= 0) return '۰';
    $u = ['بایت', 'کیلوبایت', 'مگابایت', 'گیگابایت', 'ترابایت'];
    $i = 0; $v = (float)$b;
    while ($v >= 1024 && $i < 3) { $v /= 1024; $i++; }
    return $num((int)round($v)) . ' ' . $u[$i];
};

$stateFa = static function (string $s): string {
    return match ($s) {
        'active'     => 'فعال',
        'inactive'   => 'خاموش',
        'failed'     => 'خطا',
        'activating' => 'در حال شروع',
        'deactivating' => 'در حال خاموشی',
        default      => 'نامعلوم',
    };
};
$stateTone = static function (string $s): string {
    return match ($s) {
        'active'   => 'ok',
        'failed'   => 'bad',
        'inactive' => 'warn',
        default    => '',
    };
};

$doctorBroken = isset($doctor['error']) || empty($doctor);
$checks  = $doctor['checks']  ?? [];
$svcs    = $doctor['services'] ?? [];
$disk    = $doctor['disk']    ?? ['total' => 0, 'free' => 0, 'used_pct' => 0];
$mem     = $doctor['memory']  ?? ['total' => 0, 'free' => 0, 'used_pct' => 0];
$screens = $doctor['screens'] ?? [];
$helper  = (bool)($doctor['helper'] ?? false);

$silent = array_values(array_filter($screens, static fn($s) => in_array($s['state'], ['silent', 'never'], true)));
?>
<div class="hm-page-h">
  <div>
    <h1>تنظیمات سیستم</h1>
    <p>وضعیت سرویس‌ها، منابع سرور و تابلوها — و تنظیمات سازمان و شعبه‌ها</p>
  </div>
  <div class="acts">
    <a class="btn btn-secondary" href="/admin/settings"><i class="fas fa-rotate"></i> بروزرسانی وضعیت</a>
  </div>
</div>

<!-- ═══ پزشک سیستم ═══════════════════════════════════════════════════ -->
<section id="doctor">
  <div class="hm-panel hm-mb-4">
    <div class="hm-panel-h"><i class="fas fa-stethoscope"></i> پزشک سیستم</div>

    <?php if ($doctorBroken): ?>
      <div class="hm-alert bad" role="alert">
        <i class="fas fa-triangle-exclamation"></i>
        <div class="t">
          <strong>خواندن وضعیت ممکن نشد</strong>
          <?= e($doctor['error'] ?? 'خطای نامشخص') ?>
        </div>
      </div>
    <?php else: ?>

      <?php if (empty($checks)): ?>
      <div class="hm-alert ok" role="status">
        <i class="fas fa-circle-check"></i>
        <div class="t"><strong>همه‌چیز سالم است</strong> سرویس‌ها بالا هستند و منبعی در آستانهٔ بحران نیست.</div>
      </div>
      <?php else: ?>
        <?php foreach ($checks as $c): ?>
        <div class="hm-alert <?= $c['level'] === 'bad' ? 'bad' : 'warn' ?>" role="alert">
          <i class="fas fa-<?= $c['level'] === 'bad' ? 'circle-xmark' : 'triangle-exclamation' ?>"></i>
          <div class="t">
            <strong><?= e($c['title']) ?></strong>
            <?= e($c['text']) ?>
          </div>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>

      <div class="hm-svc-grid hm-mt-4">
        <?php foreach ($svcs as $key => $s): ?>
        <div class="hm-svc<?= $s['ok'] ? '' : ' is-bad' ?>">
          <div class="hm-svc-head">
            <span class="dot <?= e($stateTone($s['state'])) ?>"></span>
            <span><?= e($s['label']) ?></span>
            <span class="hm-svc-state"><?= e($stateFa($s['state'])) ?></span>
          </div>
          <?php if ($helper): ?>
          <div class="hm-svc-actions">
            <form method="POST" action="/admin/settings/doctor">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="restart">
              <input type="hidden" name="service" value="<?= e($key) ?>">
              <button type="submit" class="btn btn-secondary btn-sm"
                      data-confirm="راه‌اندازی مجدد شود؟" data-confirm-name="<?= e($s['label']) ?>" data-confirm-ok="راه‌اندازی مجدد">
                <i class="fas fa-power-off"></i> راه‌اندازی مجدد
              </button>
            </form>
            <form method="POST" action="/admin/settings/doctor">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="reload">
              <input type="hidden" name="service" value="<?= e($key) ?>">
              <button type="submit" class="btn btn-ghost btn-sm">
                <i class="fas fa-arrows-rotate"></i> بارگذاری
              </button>
            </form>
          </div>
          <?php else: ?>
          <div class="hm-doctor-hint">
            <i class="fas fa-lock"></i>
            <span>کنش از پنل ممکن نیست — ابزار روت روی سرور نصب نشده.</span>
          </div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>

      <div class="hm-res-grid hm-mt-5">
        <div class="hm-res">
          <div class="hm-res-label"><span>فضای دیسک</span><span><?= e($num($disk['used_pct'])) ?>٪</span></div>
          <div class="hm-bar <?= $disk['used_pct'] >= 90 ? 'is-bad' : ($disk['used_pct'] >= 75 ? 'is-warn' : '') ?>">
            <i style="width:<?= min(100, (float)$disk['used_pct']) ?>%"></i>
          </div>
          <div class="hm-res-value"><?= e($bytes((int)$disk['free'])) ?> خالی</div>
        </div>
        <div class="hm-res">
          <div class="hm-res-label"><span>حافظه</span><span><?= e($num($mem['used_pct'])) ?>٪</span></div>
          <div class="hm-bar <?= $mem['used_pct'] >= 92 ? 'is-warn' : '' ?>">
            <i style="width:<?= min(100, (float)$mem['used_pct']) ?>%"></i>
          </div>
          <div class="hm-res-value"><?= e($bytes((int)$mem['free'])) ?> آزاد</div>
        </div>
        <div class="hm-res">
          <div class="hm-res-label"><span>بار پردازنده (۱ دقیقه)</span></div>
          <div class="hm-res-value"><?= e($num((int)round((float)($doctor['load'] ?? 0) * 100) / 100)) ?></div>
        </div>
        <div class="hm-res">
          <div class="hm-res-label"><span>روشن‌بودن سرور</span></div>
          <?php $up = (int)($doctor['uptime'] ?? 0); ?>
          <div class="hm-res-value"><?= e($num(intdiv($up, 86400))) ?> روز و <?= e($num(intdiv($up % 86400, 3600))) ?> ساعت</div>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- تابلوهای ساکت -->
  <div class="hm-panel hm-mb-4">
    <div class="hm-panel-h"><i class="fas fa-tv"></i> وضعیت تابلوها</div>
    <?php if (empty($screens)): ?>
      <?php $empty = ['icon' => 'fa-tv', 'title' => 'تابلویی ثبت نشده', 'text' => 'وقتی صفحه‌ای بسازید، اینجا وضعیت ضربانش دیده می‌شود.']; include VIEWS_PATH . '/partials/ui/empty.php'; ?>
    <?php else: ?>
    <table class="hm-table">
      <thead><tr><th>تابلو</th><th>کد</th><th>آخرین ضربان</th><th>وضعیت</th></tr></thead>
      <tbody>
        <?php foreach (array_slice($screens, 0, 12) as $s):
          [$label, $tone] = match ($s['state']) {
            'ok'    => ['زنده', 'is-on'],
            'late'  => ['کمی دیر', 'is-wait'],
            'never' => ['هرگز وصل نشده', 'is-off'],
            default => ['ساکت', 'is-off'],
          };
          $when = $s['mins'] === null ? '—' : ($s['mins'] < 60 ? $num($s['mins']) . ' دقیقه پیش' : $num(intdiv((int)$s['mins'], 60)) . ' ساعت پیش');
        ?>
        <tr>
          <td><b class="hm-strong"><?= e($s['name']) ?></b></td>
          <td dir="ltr" class="hm-muted"><?= e($s['code']) ?></td>
          <td><?= e($when) ?></td>
          <td><span class="hm-badge <?= $tone ?>"><?= e($label) ?></span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php if (count($screens) > 12): ?>
    <p class="hint hm-mt-3">
      <?= e($num(count($screens) - 12)) ?> تابلؤ دیگر — برای فهرست کامل به
      <a href="/admin/screens">صفحه‌های نمایش</a> بروید.
    </p>
    <?php endif; ?>
    <?php endif; ?>
  </div>

  <!-- لاگ‌ها -->
  <?php $logs = $doctor['logs'] ?? []; ?>
  <?php if (!empty($logs)): ?>
  <div class="hm-panel hm-mb-4">
    <div class="hm-panel-h"><i class="fas fa-file-lines"></i> لاگ‌ها</div>
    <?php
    $ageFa = static function (int $age) use ($num): string {
        if ($age < 0) return 'نوشته نشده';
        if ($age < 120) return 'همین حالا';
        if ($age < 3600) return $num(intdiv($age, 60)) . ' دقیقه پیش';
        if ($age < 86400) return $num(intdiv($age, 3600)) . ' ساعت پیش';
        return $num(intdiv($age, 86400)) . ' روز پیش';
    };
    foreach ($logs as $lg): ?>
    <div class="hm-kv-row">
      <span><?= e($lg['label']) ?></span>
      <b><?= e($bytes((int)$lg['size'])) ?> · <?= e($ageFa((int)$lg['age'])) ?></b>
    </div>
    <?php endforeach; ?>
    <p class="hint hm-mt-3">
      لاگ متریک تابلوها روشن است و هر روز چرخش می‌کند (۷ نسخه نگه داشته می‌شود).
      برای خاموش‌کردنش در <code dir="ltr">.env</code> مقدار <code dir="ltr">PLAYER_METRICS_LOG=0</code> را بگذارید.
    </p>
  </div>
  <?php endif; ?>

  <!-- اطلاعات فنی -->
  <div class="hm-panel hm-mb-4">
    <div class="hm-panel-h"><i class="fas fa-circle-info"></i> اطلاعات سیستم</div>
    <?php
    $app = $doctor['app'] ?? [];
    $php = $doctor['php'] ?? [];
    foreach ([
      'نسخه Hotel Media'        => 'v' . config('app.version'),
      'نسخه رابط (دیزاین‌سیستم)' => 'v' . dsVersion(),
      'PHP'                     => $php['version'] ?? PHP_VERSION,
      'حافظهٔ مجاز PHP'          => $php['memory_limit'] ?? '—',
      'اپ‌کش'                    => $php['opcache'] ?? '—',
      'محیط'                    => $app['env'] ?? env('APP_ENV', 'production'),
      'دیباگ'                   => !empty($app['debug']) ? 'فعال ⚠' : 'غیرفعال ✅',
      'منطقهٔ زمانی'             => $app['tz'] ?? env('APP_TIMEZONE', 'Asia/Tehran'),
    ] as $k => $v): ?>
    <div class="hm-kv-row">
      <span><?= e($k) ?></span>
      <b dir="auto"><?= e((string)$v) ?></b>
    </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ═══ تنظیمات سازمان و شعبه ═════════════════════════════════════════ -->
<div class="hm-detail hm-mt-5">
  <div class="hm-stack">
    <div class="hm-panel">
      <div class="hm-panel-h"><i class="fas fa-building"></i> اطلاعات سازمان</div>
      <form method="POST" action="/admin/settings" class="hm-form">
        <?= csrf_field() ?>
        <input type="hidden" name="section" value="tenant">
        <div class="field">
          <label class="label" for="org-name">نام سازمان</label>
          <input type="text" id="org-name" name="name" class="input" value="<?= e($tenant['name'] ?? '') ?>">
        </div>
        <div class="hm-form-actions">
          <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> ذخیره</button>
        </div>
      </form>
    </div>

    <div class="hm-panel">
      <div class="hm-panel-h"><i class="fas fa-location-dot"></i> شعبه‌ها</div>
      <?php if (empty($locations)): ?>
        <?php $empty = ['icon' => 'fa-location-dot', 'title' => 'شعبه‌ای ثبت نشده', 'text' => 'با فرم روبه‌رو اولین شعبه را اضافه کنید.']; include VIEWS_PATH . '/partials/ui/empty.php'; ?>
      <?php else: ?>
      <table class="hm-table">
        <thead><tr><th>نام</th><th>شهر</th><th>آدرس</th></tr></thead>
        <tbody>
          <?php foreach ($locations as $loc): ?>
          <tr>
            <td><b class="hm-strong"><?= e($loc['name']) ?></b></td>
            <td><?= e($loc['city'] ?? '—') ?></td>
            <td class="hm-muted"><?= e($loc['address'] ?? '—') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>

  <aside class="hm-stack">
    <div class="hm-panel">
      <div class="hm-panel-h"><i class="fas fa-plus"></i> شعبه جدید</div>
      <form method="POST" action="/admin/settings" class="hm-form">
        <?= csrf_field() ?>
        <input type="hidden" name="section" value="location">
        <div class="field">
          <label class="label" for="loc-name">نام شعبه <span class="req">*</span></label>
          <input type="text" id="loc-name" name="name" class="input" required>
        </div>
        <div class="field">
          <label class="label" for="loc-addr">آدرس</label>
          <input type="text" id="loc-addr" name="address" class="input">
        </div>
        <div class="hm-grid-2">
          <div class="field">
            <label class="label" for="loc-city">شهر</label>
            <input type="text" id="loc-city" name="city" class="input" value="تهران">
          </div>
          <div class="field">
            <label class="label" for="loc-country">کشور</label>
            <input type="text" id="loc-country" name="country" class="input" value="ایران">
          </div>
        </div>
        <div class="hm-form-actions">
          <button type="submit" class="btn btn-primary"><i class="fas fa-plus"></i> افزودن</button>
        </div>
      </form>
    </div>

    <?php if (!empty($apiKeys)): ?>
    <div class="hm-panel">
      <div class="hm-panel-h"><i class="fas fa-key"></i> کلیدهای API</div>
      <?php foreach ($apiKeys as $k): ?>
      <div class="hm-kv-row">
        <span><?= e($k['name']) ?></span>
        <b dir="ltr"><?= e($k['key_prefix'] ?? '') ?>…</b>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </aside>
</div>

<?php include VIEWS_PATH . '/partials/layout_footer.php'; ?>
