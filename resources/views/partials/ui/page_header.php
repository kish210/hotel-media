<?php
/**
 * سرصفحهٔ صفحه — یک هدف اصلی، حداکثر یک دکمهٔ primary.
 *
 * @var string      $heading
 * @var string|null $sub
 * @var string|null $actionsHtml  HTML آمادهٔ دکمه‌ها (همان‌جا escape شود)
 */
$sub = $sub ?? null;
$actionsHtml = $actionsHtml ?? null;
?>
<div class="hm-page-h">
  <div>
    <h1><?= e($heading ?? '') ?></h1>
    <?php if ($sub): ?><p><?= e($sub) ?></p><?php endif; ?>
  </div>
  <?php if ($actionsHtml): ?><div class="acts"><?= $actionsHtml ?></div><?php endif; ?>
</div>
