<?php
/**
 * کارت شاخص (KPI).
 *
 * @var array $kpi ['label','value','hint'=>?,'tone'=>'up|down|muted'=>?,'icon'=>?]
 */
$tone = $kpi['tone'] ?? null;
$value = $kpi['value'] ?? 0;
$shown = is_numeric($value) && function_exists('persianNumber') ? persianNumber($value) : (string)$value;
?>
<div class="hm-kpi">
  <span><?= e($kpi['label'] ?? '') ?></span>
  <b><?= e($shown) ?></b>
  <?php if (!empty($kpi['hint'])): ?>
  <small class="<?= $tone === 'up' ? 'up' : ($tone === 'down' ? 'down' : '') ?>"><?= e($kpi['hint']) ?></small>
  <?php endif; ?>
</div>
