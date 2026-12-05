<?php
/**
 * حالت خطا — چه شد + چه باید کرد + تلاش دوباره (L2).
 *
 * @var array $error ['title'=>?, 'text', 'retry'=>url?, 'retryLabel'=>?]
 */
?>
<div class="hm-error" role="alert">
  <i class="fas fa-circle-exclamation"></i>
  <div>
    <strong><?= e($error['title'] ?? 'بارگذاری نشد') ?></strong>
    <div><?= e($error['text'] ?? '') ?></div>
  </div>
  <?php if (!empty($error['retry'])): ?>
  <a class="btn btn-ghost" href="<?= e($error['retry']) ?>"><?= e($error['retryLabel'] ?? 'تلاش دوباره') ?></a>
  <?php endif; ?>
</div>
