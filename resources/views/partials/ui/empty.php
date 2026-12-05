<?php
/**
 * حالت خالی — یک خط دلیل + یک اقدام.
 *
 * @var array $empty ['icon'=>?, 'title', 'text'=>?, 'cta'=>['href','label','attrs'=>?]?, 'help'=>['href','label']?]
 */
$icon = $empty['icon'] ?? 'fa-inbox';
?>
<div class="hm-empty">
  <div class="icon"><i class="fas <?= e($icon) ?>"></i></div>
  <h4><?= e($empty['title'] ?? 'هنوز چیزی نیست') ?></h4>
  <?php if (!empty($empty['text'])): ?><p><?= e($empty['text']) ?></p><?php endif; ?>
  <?php if (!empty($empty['cta'])): ?>
  <?php /* attrs برای اقدام‌هایی که لینک نیستند، مثل باز کردن مودال. */ ?>
  <a class="btn btn-primary" href="<?= e($empty['cta']['href']) ?>"<?= !empty($empty['cta']['attrs']) ? ' ' . $empty['cta']['attrs'] : '' ?>><?= e($empty['cta']['label']) ?></a>
  <?php endif; ?>
  <?php if (!empty($empty['help'])): ?>
  <a class="text-xs" href="<?= e($empty['help']['href']) ?>"><?= e($empty['help']['label']) ?></a>
  <?php endif; ?>
</div>
