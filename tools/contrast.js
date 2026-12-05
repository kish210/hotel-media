#!/usr/bin/env node
/**
 * نسبت کنتراست WCAG جفت‌های رنگیِ پرکاربرد را از tokens.json می‌سنجد.
 *
 *   node tools/contrast.js public/assets/vendor/sama-design-system/tokens.json
 *
 * الزام L2: متن ≥ ۴٫۵:۱ و متن بزرگ/آیکون ≥ ۳:۱.
 */
'use strict';
const fs = require('fs');

const file = process.argv[2] || 'public/assets/vendor/sama-design-system/tokens.json';
const t = JSON.parse(fs.readFileSync(file, 'utf8')).color;

function hex(c) {
  const s = c.replace('#', '');
  const n = s.length === 3 ? s.split('').map((x) => x + x).join('') : s;
  return [parseInt(n.slice(0, 2), 16), parseInt(n.slice(2, 4), 16), parseInt(n.slice(4, 6), 16)];
}
function lum(c) {
  const [r, g, b] = hex(c).map((v) => {
    const x = v / 255;
    return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4);
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}
function ratio(a, b) {
  const [hi, lo] = [lum(a), lum(b)].sort((x, y) => y - x);
  return (hi + 0.05) / (lo + 0.05);
}

const pairs = [
  ['متن اصلی / سطح', t.gray[900], t.gray[0], 7],
  ['متن ثانویه / سطح', t.gray[700], t.gray[0], 4.5],
  ['متن کم‌رنگ / سطح', t.gray[600], t.gray[0], 4.5],
  ['متن روی برند', t.gray[0], t.blue[600], 4.5],
  ['برند / سطح', t.blue[600], t.gray[0], 3],
  ['موفقیت (متن) / سطح', t.status.success[700], t.gray[0], 4.5],
  ['هشدار (متن) / سطح', t.status.warning[700], t.gray[0], 4.5],
  ['خطر (متن) / سطح', t.status.danger[700], t.gray[0], 4.5],
  ['موفقیت (نشان) / سطح', t.status.success[500], t.gray[0], 3],
  ['خطر (نشان) / سطح', t.status.danger[500], t.gray[0], 3],
];

let fail = 0;
for (const [label, fg, bg, min] of pairs) {
  const r = ratio(fg, bg);
  const ok = r >= min;
  if (!ok) fail++;
  console.log(`${ok ? '✓' : '✗'} ${label}: ${r.toFixed(2)}:1 (حداقل ${min})`);
}
console.log(fail ? `\n${fail} جفت کنتراست رد شد` : '\n✓ همهٔ جفت‌ها قبول');
process.exit(fail ? 1 : 0);
