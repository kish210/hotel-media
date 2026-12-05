<?php
/**
 * زمان‌بندی محتوا.
 *
 * بازطراحی v1.6.0: جدول تازه، هشدار هم‌پوشانی به‌شکل کارت، تاریخ شمسی،
 * حذف با دیالوگ نام‌دار و مودال با تلهٔ فوکوس.
 *
 * @var array $schedules
 * @var array $playlists
 * @var array $venues
 * @var array $groups
 * @var array $screens
 * @var array $clashes
 */
include VIEWS_PATH . '/partials/layout.php';

$num = static fn($n) => function_exists('persianNumber') ? persianNumber((int)$n) : (string)(int)$n;
$dayNames = ['شنبه', 'یک‌شنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنج‌شنبه', 'جمعه'];
$typeLabels = ['daily' => 'روزانه', 'weekly' => 'هفتگی', 'once' => 'یک‌بار', 'always' => 'همیشه'];

/** تاریخ Y-m-d را شمسی کوتاه می‌کند. */
$jDate = static function (string $d): string {
    $ts = strtotime($d);
    return ($ts && function_exists('jalaliDate')) ? jalaliDate($ts, false) : $d;
};
?>
<div class="hm-page-h">
  <div>
    <h1>زمان‌بندی محتوا</h1>
    <p><?= e($num(count($schedules ?? []))) ?> زمان‌بندی · کدام پلی‌لیست، کِی و روی کدام صفحه</p>
  </div>
  <div class="acts">
    <button type="button" class="btn btn-primary" data-modal-open="#addScheduleModal"><i class="fas fa-plus"></i> زمان‌بندی جدید</button>
  </div>
</div>

<?php if (!empty($clashes)): ?>
<div class="hm-alert warn" role="alert">
  <i class="fas fa-triangle-exclamation"></i>
  <div class="t">
    <strong>زمان‌بندی‌های هم‌پوشان</strong>
    این‌ها روی یک هدف و با اولویت یکسان فعال‌اند، پس معلوم نیست کدام پخش می‌شود. یکی را خاموش کنید یا اولویتش را عوض کنید.
    <div class="hm-alert-list">
      <?php foreach ($clashes as $c): ?>
      <div><b><?= e($c['target']) ?></b> — اولویت <?= e($num($c['priority'])) ?>: <?= e($num($c['n'])) ?> زمان‌بندی (<?= e($c['names']) ?>)</div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if (empty($schedules)): ?>
  <?php
  $empty = [
    'icon'  => 'fa-calendar',
    'title' => 'زمان‌بندی‌ای تنظیم نشده',
    'text'  => 'برای اینکه پلی‌لیست در ساعت مشخصی روی صفحه پخش شود، یک زمان‌بندی بسازید.',
    'cta'   => ['href' => '#addScheduleModal', 'label' => 'زمان‌بندی جدید', 'attrs' => 'data-modal-open="#addScheduleModal"'],
  ];
  include VIEWS_PATH . '/partials/ui/empty.php';
  ?>
<?php else: ?>
<div class="hm-panel hm-panel--flush">
  <table class="hm-table">
    <thead>
      <tr>
        <th>نام</th>
        <th>پلی‌لیست</th>
        <th>هدف</th>
        <th>نوع</th>
        <th>اولویت</th>
        <th><span class="s-sr-only">کنش‌ها</span></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($schedules as $sc):
      $off = isset($sc['is_active']) && !(int)$sc['is_active'];
      $ty  = (string)($sc['type'] ?? '');

      $bits = [];
      if ($ty === 'always')      $bits[] = 'همیشه';
      elseif ($ty === 'daily')   $bits[] = 'هر روز';
      elseif ($ty === 'weekly') {
          $wd = json_decode((string)($sc['weekdays'] ?? ''), true);
          $bits[] = is_array($wd) && $wd
              ? implode('، ', array_map(fn($d) => $dayNames[(int)$d] ?? '', $wd))
              : 'هفتگی';
      } elseif ($ty === 'once')  $bits[] = 'یک‌بار';

      if (!empty($sc['start_time'])) {
          $bits[] = 'از ' . substr((string)$sc['start_time'], 0, 5)
                  . (!empty($sc['end_time']) ? ' تا ' . substr((string)$sc['end_time'], 0, 5) : '');
      }
      if (!empty($sc['start_date'])) {
          $bits[] = 'از ' . $jDate((string)$sc['start_date'])
                  . (!empty($sc['end_date']) ? ' تا ' . $jDate((string)$sc['end_date']) : '');
      }

      if (!empty($sc['screen_name'])) {
          $tgt = '<i class="fas fa-tv"></i> ' . e($sc['screen_name']);
      } elseif (!empty($sc['venue_name'])) {
          $tgt = '<i class="fas fa-location-dot"></i> ' . e($sc['venue_name'])
               . ' <span class="hm-tag">' . e($num($sc['venue_screens'] ?? 0)) . ' صفحه</span>';
      } elseif (!empty($sc['group_name'])) {
          $tgt = '<i class="fas fa-object-group"></i> ' . e($sc['group_name'])
               . ' <span class="hm-tag">' . e($num($sc['group_screens'] ?? 0)) . ' صفحه</span>';
      } else {
          $tgt = '<i class="fas fa-globe"></i> همه‌ی صفحه‌ها';
      }
    ?>
      <tr<?= $off ? ' class="is-off-row"' : '' ?>>
        <td>
          <b class="hm-strong"><?= e($sc['name']) ?></b>
          <?php if ($off): ?><span class="hm-badge is-wait">خاموش</span><?php endif; ?>
          <div class="hm-sub"><?= e(implode(' · ', $bits)) ?></div>
        </td>
        <td><?= e($sc['playlist_name']) ?></td>
        <td><?= $tgt ?></td>
        <td><span class="hm-badge is-info"><?= e($typeLabels[$ty] ?? $ty) ?></span></td>
        <td class="hm-num"><?= e($num($sc['priority'])) ?></td>
        <td>
          <div class="hm-row-actions">
            <form method="POST" action="/admin/schedules/<?= (int)$sc['id'] ?>/toggle" class="hm-form-inline">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-ghost btn-sm" title="<?= $off ? 'روشن کردن' : 'خاموش کردن' ?>" aria-label="<?= $off ? 'روشن کردن' : 'خاموش کردن' ?>">
                <i class="fas fa-<?= $off ? 'play' : 'pause' ?>"></i>
              </button>
            </form>
            <form method="POST" action="/admin/schedules/<?= (int)$sc['id'] ?>/duplicate" class="hm-form-inline">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-ghost btn-sm" title="کپی (خاموش ساخته می‌شود)" aria-label="کپی"><i class="fas fa-copy"></i></button>
            </form>
            <form method="POST" action="/admin/schedules/<?= (int)$sc['id'] ?>/delete" class="hm-form-inline">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-danger btn-sm"
                      data-confirm="حذف شود؟" data-confirm-name="<?= e($sc['name']) ?>" data-confirm-ok="حذف"
                      aria-label="حذف زمان‌بندی"><i class="fas fa-trash"></i></button>
            </form>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<!-- ─── زمان‌بندی جدید ─────────────────────────────────────── -->
<div id="addScheduleModal" class="modal-overlay hidden" data-modal="addScheduleModal" role="dialog" aria-modal="true" aria-labelledby="addScheduleTitle">
  <div class="modal hm-modal">
    <div class="modal-head">
      <h3 id="addScheduleTitle">زمان‌بندی جدید</h3>
      <button type="button" class="btn btn-ghost btn-sm" data-modal-close aria-label="بستن">&times;</button>
    </div>
    <form method="POST" action="/admin/schedules" class="hm-form">
      <?= csrf_field() ?>
      <div class="field">
        <label class="label" for="sc-name">نام <span class="req">*</span></label>
        <input type="text" id="sc-name" name="name" class="input" required>
      </div>
      <div class="hm-grid-2">
        <div class="field">
          <label class="label" for="sc-pl">پلی‌لیست <span class="req">*</span></label>
          <select name="playlist_id" id="sc-pl" class="select" required>
            <option value="">انتخاب کنید</option>
            <?php foreach ($playlists as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label class="label" for="sc-target">هدف</label>
          <select name="target" id="sc-target" class="select">
            <option value="">همه‌ی صفحه‌ها (همگانی)</option>
            <?php if (!empty($venues)): ?>
            <optgroup label="محل در هتل (Zone)">
              <?php foreach ($venues as $v): ?>
              <option value="venue:<?= (int)$v['id'] ?>"><?= e($v['name']) ?></option>
              <?php endforeach; ?>
            </optgroup>
            <?php endif; ?>
            <?php if (!empty($groups)): ?>
            <optgroup label="گروه صفحه‌ها">
              <?php foreach ($groups as $g): ?>
              <option value="group:<?= (int)$g['id'] ?>"><?= e($g['name']) ?></option>
              <?php endforeach; ?>
            </optgroup>
            <?php endif; ?>
            <optgroup label="یک صفحه">
              <?php foreach ($screens as $s): ?>
              <option value="screen:<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option>
              <?php endforeach; ?>
            </optgroup>
          </select>
          <div class="hint">هدف خاص‌تر مقدم است: صفحه ← محل یا گروه ← همگانی.</div>
        </div>
      </div>
      <div class="hm-grid-2">
        <div class="field">
          <label class="label" for="sc-type">نوع</label>
          <select name="type" id="sc-type" class="select">
            <?php foreach (['always' => 'همیشه', 'daily' => 'روزانه', 'weekly' => 'هفتگی', 'once' => 'یک‌بار'] as $v => $l): ?>
            <option value="<?= $v ?>"><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label class="label" for="sc-priority">اولویت (۱–۱۰)</label>
          <input type="number" id="sc-priority" name="priority" class="input" value="5" min="1" max="10">
        </div>
      </div>
      <div class="hm-grid-2">
        <div class="field"><label class="label" for="sc-sd">تاریخ شروع</label><input type="date" id="sc-sd" name="start_date" class="input"></div>
        <div class="field"><label class="label" for="sc-ed">تاریخ پایان</label><input type="date" id="sc-ed" name="end_date" class="input"></div>
      </div>
      <div class="hm-grid-2">
        <div class="field"><label class="label" for="sc-st">ساعت شروع</label><input type="time" id="sc-st" name="start_time" class="input"></div>
        <div class="field"><label class="label" for="sc-et">ساعت پایان</label><input type="time" id="sc-et" name="end_time" class="input"></div>
      </div>
      <div class="hm-form-actions">
        <button type="submit" class="btn btn-primary hm-flex-1">ایجاد زمان‌بندی</button>
        <button type="button" class="btn btn-ghost" data-modal-close>لغو</button>
      </div>
    </form>
  </div>
</div>

<?php include VIEWS_PATH . '/partials/layout_footer.php'; ?>
