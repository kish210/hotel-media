<?php
/**
 * حالت بارگذاری — اسکلتون هم‌شکل محتوا (L2).
 *
 * @var int    $rows
 * @var string $kind  'list' | 'card' | 'table'
 */
$rows = max(1, (int)($rows ?? 3));
$kind = $kind ?? 'list';
?>
<div class="hm-skeleton-wrap" aria-busy="true" aria-live="polite">
  <?php for ($i = 0; $i < $rows; $i++): ?>
    <?php if ($kind === 'card'): ?>
      <div class="hm-skeleton" style="height:96px;border-radius:var(--radius-md);margin-bottom:var(--space-3);"></div>
    <?php else: ?>
      <div class="hm-skeleton" style="height:18px;width:<?= 60 + ($i % 3) * 12 ?>%;margin-bottom:var(--space-3);"></div>
    <?php endif; ?>
  <?php endfor; ?>
</div>
