#!/usr/bin/env node
/**
 * بررسی توکن‌ها: هر var(--x) در CSS پنل باید جایی تعریف شده باشد.
 *
 * تعریف‌ها از همهٔ فایل‌های CSS زیر public/assets جمع می‌شوند (شامل
 * فایل‌های vendored رسمی)؛ استفاده‌ها فقط در فایل‌های محصول بررسی
 * می‌شوند، وگرنه توکن‌های عرضه‌شده توسط مرورگر (مثل --safe-*) هم به
 * عنوان خطا شمرده می‌شدند و ابزار بی‌فایده می‌یافت.
 *
 *   node tools/check-tokens.js
 */
'use strict';
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
const CSS_ROOT = path.join(ROOT, 'public', 'assets', 'css');
const VENDOR = path.join(ROOT, 'public', 'assets', 'vendor', 'sama-design-system');
const PRODUCT = ['sama.css', 'panel.css', 'design-system.css'];
const KNOWN_RUNTIME = new Set(['--safe-top', '--safe-right', '--safe-bottom', '--safe-left']);

function walk(dir) {
  if (!fs.existsSync(dir)) return [];
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
    const p = path.join(dir, e.name);
    return e.isDirectory() ? walk(p) : (p.endsWith('.css') ? [p] : []);
  });
}

const cssFiles = [...walk(CSS_ROOT), ...walk(VENDOR)];
const defined = new Set(KNOWN_RUNTIME);
for (const f of cssFiles) {
  const text = fs.readFileSync(f, 'utf8');
  for (const m of text.matchAll(/(--[a-z0-9-]+)\s*:/gi)) defined.add(m[1]);
}

let bad = 0;
for (const name of PRODUCT) {
  const f = path.join(CSS_ROOT, name);
  if (!fs.existsSync(f)) continue;
  const lines = fs.readFileSync(f, 'utf8').split(/\r?\n/);
  lines.forEach((line, i) => {
    for (const m of line.matchAll(/var\((--[a-z0-9-]+)/gi)) {
      if (!defined.has(m[1])) {
        console.log(`${name}:${i + 1}  توکن تعریف‌نشده: ${m[1]}`);
        bad++;
      }
    }
  });
}

if (bad) { console.error(`\n${bad} توکن تعریف‌نشده`); process.exit(1); }
console.log(`✓ همهٔ توکن‌ها تعریف شده‌اند (${defined.size} توکن)`);
