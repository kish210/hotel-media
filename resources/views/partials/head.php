<?php
/**
 * سر مشترک همهٔ صفحه‌ها — پنل، ورود، ۴۰۴ و ۵۰۰.
 *
 * چرا فایل جدا: پیش از این سه صفحهٔ مستقل، زنجیرهٔ CSS خودشان را داشتند و
 * sama.css را لود نمی‌کردند؛ نتیجه اینکه تم روشن روی آن‌ها اصلاً کار
 * نمی‌کرد و برند آبی قدیمی می‌ماند.
 *
 * ترتیب لود (سند DESIGN-SYSTEM.md):
 *   توکن‌های رسمی → پل (sama.css) → کامپوننت‌های رسمی → لایهٔ Apple
 *   → لایهٔ قدیمی (سازگاری) → لایهٔ تازه (برنده)
 *
 * @var string|null $title
 */
$_hmTheme = (($_COOKIE['hm_theme'] ?? 'light') === 'dark') ? 'dark' : 'light';
$_hmLang  = class_exists('App\\Core\\Lang') ? \App\Core\Lang::current() : 'fa';
$_hmDir   = class_exists('App\\Core\\Lang') ? \App\Core\Lang::dir() : 'rtl';
$_hmFont  = class_exists('App\\Core\\Lang') ? \App\Core\Lang::font() : 'Vazirmatn';
$_hmBust  = function_exists('v') ? v() : '';
$_hmDsVer = '1.6.0';
?>
<!DOCTYPE html>
<html lang="<?= e($_hmLang) ?>" dir="<?= e($_hmDir) ?>"
      data-theme="<?= $_hmTheme ?>" class="<?= $_hmTheme === 'dark' ? 'dark' : '' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light dark">
<meta name="csrf-token" content="<?= csrf_token() ?>">
<title><?= e($title ?? 'Hotel Media') ?> — Hotel Media</title>
<?php /* همهٔ دارایی‌ها محلی‌اند: سرور هتل روی VLAN بسته است و CDN
         یعنی پنل بدون استایل. */ ?>
<link rel="stylesheet" href="/assets/vendor/vazirmatn/vazirmatn.css">
<link rel="stylesheet" href="/assets/vendor/inter/inter.css">
<link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">

<link rel="stylesheet" href="/assets/vendor/sama-design-system/tokens.css?v=<?= $_hmDsVer ?>">
<link rel="stylesheet" href="/assets/css/sama.css<?= $_hmBust ?>">
<link rel="stylesheet" href="/assets/vendor/sama-design-system/components.css?v=<?= $_hmDsVer ?>">
<link rel="stylesheet" href="/assets/vendor/sama-design-system/apple-enterprise.css?v=<?= $_hmDsVer ?>">
<link rel="stylesheet" href="/assets/css/design-system.css<?= $_hmBust ?>">
<link rel="stylesheet" href="/assets/css/panel.css<?= $_hmBust ?>">
<style>
  /* زبان فعال فونت خودش را دارد — عربی و انگلیسی با وزیرمتن خوب نیستند */
  :root { --font-ui: '<?= $_hmFont ?>', 'Vazirmatn', 'Inter', sans-serif; }
</style>
<script src="/assets/vendor/tailwind/tailwind.min.js"></script>
<script>
  /* Tailwind برای کلاس‌های کمکی در نماهای موجود می‌ماند؛ رنگ‌ها و
     کنترل‌ها از توکن‌های دیزاین‌سیستم می‌آیند تا یک منبع حقیقت باشد. */
  tailwind.config = {
    darkMode: ['class', '[data-theme="dark"]'],
    theme: {
      extend: {
        fontFamily: { sans: ['Vazirmatn', 'Inter', 'sans-serif'], mono: ['Inter', 'monospace'] },
        colors: {
          brand: {
            50:'#EEF1F7', 100:'#DCE2EE', 200:'#BAC5DD', 300:'#94A4C7', 400:'#6E83AE',
            500:'#5A6FA2', 600:'#4B5F97', 700:'#324A7A', 800:'#283A60', 900:'#1B2843',
          },
        },
      },
    },
  };
</script>
</head>
<body class="<?= $_hmTheme === 'dark' ? 'dark' : '' ?>">
