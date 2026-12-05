<?php
// ── Module renderer (برای iframe در پلیر)
$router->get('/player/module/{type}', function(\App\Core\Request $req, array $p) {
    $type     = preg_replace('/[^a-z_]/', '', $p['type'] ?? '');
    $settings = json_decode($req->get('settings', '{}'), true) ?: [];

    /* فقط ماژول‌های هتل. ماژول‌های صنف‌های دیگر به شاخه‌ی
       non-hotel-verticals منتقل شدند؛ اگر اینجا بمانند، روتر کلاسِ
       ناموجود را صدا می‌زند و کل برنامه می‌افتد. */
    $classMap = [
        'hotel' => \App\Modules\Hotel\HotelModule::class,
        'menu'  => \App\Modules\Menu\MenuModule::class,
    ];

    if (!isset($classMap[$type])) {
        echo '<div style="color:#ef4444;padding:20px;font-family:sans-serif;">ماژول نامعتبر: ' . htmlspecialchars($type) . '</div>';
        exit;
    }

    try {
        $module = new $classMap[$type]();
        foreach ($settings as $k => $v) {
            if (method_exists($module, 'setSetting')) {
                $module->setSetting($k, $v);
            }
        }
        // تنظیم tenant
        if (method_exists($module, 'setTenantId')) {
            $module->setTenantId(\App\Core\Auth::tenantId() ?: 1);
        }

        header('Content-Type: text/html; charset=utf-8');
        // Standalone HTML wrapper
        echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head>';
        echo '<meta charset="UTF-8"><meta name="viewport" content="width=device-width">';
        echo '<style>*{margin:0;padding:0;box-sizing:border-box;}body{background:#000;overflow:hidden;width:100vw;height:100vh;}</style>';
        echo '</head><body>';
        $zoneType = $settings['zone_type'] ?? 'default';
        echo $module->renderPlayerWidget($zoneType, $settings);
        echo '</body></html>';
    } catch (\Throwable $e) {
        echo '<div style="color:#ef4444;padding:20px;font-family:sans-serif;">';
        echo 'خطا در ماژول: ' . htmlspecialchars($e->getMessage());
        echo '</div>';
    }
    exit;
});

// ── Serve uploaded files ─────────────────────────────────────
$router->get('/uploads/{path}', function(\App\Core\Request $req, array $p) {
    $path = '/uploads/' . ($p['path'] ?? '');
    $file = PUBLIC_PATH . $path;

    // security: فقط uploads/ مجاز
    $real = realpath($file);
    $base = realpath(PUBLIC_PATH . '/uploads');
    if (!$real || !$base || !str_starts_with($real, $base)) {
        http_response_code(403); exit('Forbidden');
    }
    if (!is_file($real)) {
        http_response_code(404); exit('Not found: ' . $path);
    }

    $ext  = strtolower(pathinfo($real, PATHINFO_EXTENSION));
    $mime = match($ext) {
        'jpg','jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'svg'  => 'image/svg+xml',
        'mp4'  => 'video/mp4',
        'webm' => 'video/webm',
        'ogv'  => 'video/ogg',
        'mov'  => 'video/quicktime',
        default => mime_content_type($real),
    };

    $size  = filesize($real);
    $mtime = filemtime($real);
    $etag  = '"' . md5($real . $size . $mtime) . '"';

    header("Content-Type: $mime");
    header("ETag: $etag");
    header("Cache-Control: public, max-age=86400");
    header("Last-Modified: " . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

    if (($req->header('If-None-Match') === trim($etag)) ||
        ($req->header('If-Modified-Since') === gmdate('D, d M Y H:i:s', $mtime) . ' GMT')) {
        http_response_code(304); exit;
    }

    /* ویدیوی بزرگ از این مسیر (نصب ویندوز و سرور داخلی PHP) بیش از
       max_execution_time طول می‌کشد؛ بدون این، ارسال بعد از ۳۰۰ ثانیه
       قطع می‌شد و تلویزیون وسط فیلم می‌ایستاد. nginx در production این
       مسیر را مستقیم از دیسک سرو می‌کند و به اینجا نمی‌رسد. */
    @set_time_limit(0);
    ignore_user_abort(false);

    // Range support برای ویدیو
    if (isset($_SERVER['HTTP_RANGE'])) {
        preg_match('/bytes=(\d+)-(\d*)/', $_SERVER['HTTP_RANGE'], $m);
        $start = (int)$m[1];
        $end   = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : $size - 1;
        $end   = min($end, $size - 1);
        $len   = $end - $start + 1;
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
        header("Content-Length: $len");
        header("Accept-Ranges: bytes");
        $fp = fopen($real, 'rb');
        fseek($fp, $start);
        $out = 0;
        while ($out < $len && !feof($fp)) {
            $chunk = min(65536, $len - $out);
            echo fread($fp, $chunk);
            $out += $chunk;
            flush();
        }
        fclose($fp);
    } else {
        header("Content-Length: $size");
        header("Accept-Ranges: bytes");
        readfile($real);
    }
    exit;
});

use App\Middleware\{AuthMiddleware, GuestMiddleware, CsrfMiddleware};
use App\Controllers\Web\{AuthController, DashboardController, ScreenController};

// ── Auth (guest only)
$router->group(['prefix' => '', 'middleware' => [GuestMiddleware::class]], function($r) {
    $r->get('/login',  [AuthController::class, 'showLogin']);
    $r->post('/login', [AuthController::class, 'login'], [CsrfMiddleware::class]);
});

$router->get('/logout', [AuthController::class, 'logout']);

// ── Admin Panel (auth required)
/* PermissionMiddleware کنار AuthMiddleware: ورود را Auth بررسی می‌کند و
   اینکه این نقش حق این بخش را دارد یا نه، Permission. نقشهٔ مسیر→مجوز
   در خودِ آن کلاس است، نه پراکنده در ۷۷ کنترلر. */
$router->group(['prefix' => '/admin', 'middleware' => [AuthMiddleware::class, \App\Middleware\PermissionMiddleware::class]], function($r) {
    // Dashboard
    $r->get('/dashboard', [DashboardController::class, 'index']);
    $r->get('/tv/health', [\App\Controllers\Web\TvHealthController::class, 'summary']);
    $r->get('/',          [DashboardController::class, 'index']);

    // Screens
    /* محل‌ها (Zone): روی جدول venues و همان Api\VenueController که از
       قبل CRUD کاملش را داشت — فقط رویهٔ کاربریش نبود. */
    $r->get('/zones',                          [\App\Controllers\Web\ZoneController::class, 'index']);
    $r->get('/screens',                        [ScreenController::class, 'index']);
    $r->get('/screens/monitor',                [ScreenController::class, 'monitor']);
    $r->get('/screens/create',                 [ScreenController::class, 'create']);
    $r->post('/screens',                       [ScreenController::class, 'store']);
    // ── Groups — باید قبل از /screens/{id} باشه تا conflict نشه ──
    $r->post('/screens/groups',                [ScreenController::class, 'storeGroup']);
    $r->post('/screens/groups/{id}/delete',    [ScreenController::class, 'deleteGroup']);
    $r->post('/screens/groups/{id}/theme',     [ScreenController::class, 'setGroupTheme'], [CsrfMiddleware::class]);
    // ── Single screen ──
    $r->get('/screens/{id}',                   [ScreenController::class, 'show']);
    $r->post('/screens/{id}',                  [ScreenController::class, 'update']);
    $r->post('/screens/{id}/delete',           [ScreenController::class, 'destroy']);

    // Playlists
    $r->get('/playlists',             [\App\Controllers\Web\PlaylistController::class, 'index']);
    $r->get('/playlists/create',      [\App\Controllers\Web\PlaylistController::class, 'create']);
    $r->post('/playlists',            [\App\Controllers\Web\PlaylistController::class, 'store']);
    $r->get('/playlists/{id}',        [\App\Controllers\Web\PlaylistController::class, 'show']);
    $r->get('/playlists/{id}/edit',   [\App\Controllers\Web\PlaylistController::class, 'edit']);
    // استودیوی تایم‌لاین چندلایه
    $r->get('/playlists/{id}/studio',          [\App\Controllers\Web\PlaylistController::class, 'studio']);
    $r->post('/playlists/{id}/timeline',       [\App\Controllers\Web\PlaylistController::class, 'timelineSave']);
    $r->post('/playlists/{id}/timeline/publish',[\App\Controllers\Web\PlaylistController::class, 'timelinePublish']);
    $r->post('/playlists/{id}',       [\App\Controllers\Web\PlaylistController::class, 'update']);
    $r->post('/playlists/{id}/logo',        [\App\Controllers\Web\PlaylistController::class, 'uploadLogo']);
    $r->post('/playlists/{id}/backdrop',    [\App\Controllers\Web\PlaylistController::class, 'uploadBackdrop']);
    $r->post('/playlists/{id}/delete',      [\App\Controllers\Web\PlaylistController::class, 'destroy']);
    $r->post('/playlists/{id}/items',       [\App\Controllers\Web\PlaylistController::class, 'addItem']);
    $r->post('/playlists/{id}/items/{iid}/delete', [\App\Controllers\Web\PlaylistController::class, 'removeItem']);
    $r->post('/playlists/{id}/items/reorder',      [\App\Controllers\Web\PlaylistController::class, 'reorderItems']);
    $r->post('/playlists/{id}/items/bulk',         [\App\Controllers\Web\PlaylistController::class, 'addItemsBulk']);
    $r->post('/playlists/{id}/items/{iid}/edit',   [\App\Controllers\Web\PlaylistController::class, 'editItem']);

    // Media
    $r->get('/media',          [\App\Controllers\Web\MediaController::class, 'index']);
    $r->post('/media/upload',  [\App\Controllers\Web\MediaController::class, 'upload']);
    $r->post('/media/url',     [\App\Controllers\Web\MediaController::class, 'addUrl']);
    $r->post('/media/{id}/delete', [\App\Controllers\Web\MediaController::class, 'destroy']);

    // Layouts Designer
    $r->get('/layouts',           [\App\Controllers\Web\LayoutController::class, 'index']);
    $r->get('/layouts/create',    [\App\Controllers\Web\LayoutController::class, 'create']);
    $r->post('/layouts',          [\App\Controllers\Web\LayoutController::class, 'store']);
    $r->get('/layouts/{id}/edit', [\App\Controllers\Web\LayoutController::class, 'edit']);
    $r->post('/layouts/{id}',          [\App\Controllers\Web\LayoutController::class, 'update']);
    $r->post('/layouts/{id}/delete',  [\App\Controllers\Web\LayoutController::class, 'destroy']);

    // Schedules
    $r->get('/schedules',      [\App\Controllers\Web\ScheduleController::class, 'index']);
    $r->post('/schedules',     [\App\Controllers\Web\ScheduleController::class, 'store']);
    $r->post('/schedules/{id}/delete', [\App\Controllers\Web\ScheduleController::class, 'destroy']);
    $r->post('/schedules/{id}/duplicate', [\App\Controllers\Web\ScheduleController::class, 'duplicate'], [CsrfMiddleware::class]);
    $r->post('/schedules/{id}/toggle',    [\App\Controllers\Web\ScheduleController::class, 'toggle'],    [CsrfMiddleware::class]);

    // Menu Board
    $r->get('/menu',                         [\App\Controllers\Web\MenuController::class, 'index']);
    $r->post('/menu/categories',             [\App\Controllers\Web\MenuController::class, 'storeCategory']);
    $r->post('/menu/categories/{id}',        [\App\Controllers\Web\MenuController::class, 'updateCategory']);
    $r->post('/menu/categories/{id}/delete', [\App\Controllers\Web\MenuController::class, 'deleteCategory']);
    $r->post('/menu/items',                  [\App\Controllers\Web\MenuController::class, 'storeItem']);
    $r->post('/menu/items/{id}',             [\App\Controllers\Web\MenuController::class, 'updateItem']);
    $r->post('/menu/items/{id}/delete',      [\App\Controllers\Web\MenuController::class, 'deleteItem']);

    // Users
    // شعبه‌ای که مدیر زنجیره می‌خواهد ببیند (TODO ۵.۱۴)
    $r->post('/branch',       [\App\Controllers\Web\BranchController::class, 'switch'], [CsrfMiddleware::class]);
    $r->get('/users',         [\App\Controllers\Web\UserController::class, 'index']);
    $r->post('/users',        [\App\Controllers\Web\UserController::class, 'store'],  [CsrfMiddleware::class]);
    $r->post('/users/{id}',   [\App\Controllers\Web\UserController::class, 'update'], [CsrfMiddleware::class]);

    // Campaigns / Emergency
    /* ── کمپین‌ها بازنشسته شدند (فاز ۷) ───────────────────────────
       جدول `campaigns` را هیچ صفحه‌ای نمی‌خواند و
       ‏`CampaignController::broadcast()` فقط «دستور پخش ارسال شد» را
       فلش می‌کرد و هیچ کاری نمی‌کرد. همان کار از `/admin/messages`
       واقعا انجام می‌شود، پس مسیر قدیمی به آن هدایت می‌شود تا لینک و
       بوکمارک کسی نشکند. */
    $r->get('/campaigns', function () { \App\Core\Response::redirect('/admin/messages'); });

    /* تعریف ساختار هتل — شعبه، گروه، اتاق. فقط مدیر ارشد (بررسی نقش
       داخل کنترلر). این‌ها یک‌بار موقع راه‌اندازی تعریف می‌شوند؛
       کارمند پذیرش نباید بتواند اتاق را حذف کند یا شماره‌اش را عوض
       کند — حذف یک اتاق یعنی قطع تلویزیونش و ازدست‌رفتن صورتحسابش. */
    $r->get('/property/rooms',                [\App\Controllers\Web\PropertyController::class, 'rooms']);
    $r->post('/property/rooms',               [\App\Controllers\Web\PropertyController::class, 'storeRoom']);
    $r->post('/property/rooms/bulk',          [\App\Controllers\Web\PropertyController::class, 'bulkRooms']);
    $r->post('/property/rooms/{id}',          [\App\Controllers\Web\PropertyController::class, 'updateRoom']);
    $r->post('/property/rooms/{id}/delete',   [\App\Controllers\Web\PropertyController::class, 'deleteRoom']);

    $r->get('/property/groups',               [\App\Controllers\Web\PropertyController::class, 'groups']);
    $r->post('/property/groups',              [\App\Controllers\Web\PropertyController::class, 'storeGroup']);
    $r->post('/property/groups/{id}',         [\App\Controllers\Web\PropertyController::class, 'updateGroup']);
    $r->post('/property/groups/{id}/delete',  [\App\Controllers\Web\PropertyController::class, 'deleteGroup']);

    $r->get('/property/locations',              [\App\Controllers\Web\PropertyController::class, 'locations']);
    $r->post('/property/locations',             [\App\Controllers\Web\PropertyController::class, 'storeLocation']);
    $r->post('/property/locations/{id}',        [\App\Controllers\Web\PropertyController::class, 'updateLocation']);
    $r->post('/property/locations/{id}/delete', [\App\Controllers\Web\PropertyController::class, 'deleteLocation']);

    // Settings
    $r->get('/settings',   [\App\Controllers\Web\SettingsController::class, 'index']);
    $r->post('/settings',  [\App\Controllers\Web\SettingsController::class, 'update']);
    /* پزشک سیستم: راه‌اندازی/بارگذاری مجدد سرویس‌ها. نام سرویس از
       فهرست ثابت SystemDoctor می‌آید، نه از ورودی. */
    $r->post('/settings/doctor', [\App\Controllers\Web\SettingsController::class, 'doctorAction'], [CsrfMiddleware::class]);

    /* به‌روزرسانی سیستم — فقط مدیر ارشد (بررسی نقش داخل کنترلر).
       زنجیره: گیت‌هاب (انتشار پایدار) → سرور هتل → ۳۰۰ تلویزیون */
    // ── لاگ و عیب‌یابی (فقط مدیر ارشد؛ گیت داخل کنترلر) ──────────
    $r->get('/system/logs',           [\App\Controllers\Web\LogViewerController::class, 'index']);
    $r->post('/system/logs/clear',    [\App\Controllers\Web\LogViewerController::class, 'clear'], [CsrfMiddleware::class]);
    $r->get('/system/update',         [\App\Controllers\Web\SystemUpdateController::class, 'index']);
    $r->get('/system/update/check',   [\App\Controllers\Web\SystemUpdateController::class, 'check']);
    $r->get('/system/update/state',   [\App\Controllers\Web\SystemUpdateController::class, 'state']);
    $r->post('/system/update/apply',  [\App\Controllers\Web\SystemUpdateController::class, 'apply']);
    $r->post('/system/update/backup', [\App\Controllers\Web\SystemUpdateController::class, 'backup']);

    // عیب‌یابی سرور و شبکه — فقط خواندنی، فقط مدیر ارشد
    $r->get('/system/diagnostics',      [\App\Controllers\Web\DiagnosticsController::class, 'index']);
    // ── درایورهای ترنسکدر و کارت کپچر (فقط super_admin) ─────────
    $r->get('/system/drivers',               [\App\Controllers\Web\DriverController::class, 'index']);
    $r->get('/system/drivers/status',        [\App\Controllers\Web\DriverController::class, 'status']);
    $r->get('/system/drivers/{id}/log',      [\App\Controllers\Web\DriverController::class, 'jobLog']);
    $r->post('/system/drivers/{id}/install', [\App\Controllers\Web\DriverController::class, 'install'], [CsrfMiddleware::class]);
    $r->post('/system/drivers/{id}/upload',  [\App\Controllers\Web\DriverController::class, 'upload'],  [CsrfMiddleware::class]);
    // ── تیونر و اسکن کانال (فقط super_admin) ───────────────────
    // ── دستیار هوشمند (فقط super_admin) ───────────────────────
    $r->get('/system/ai',              [\App\Controllers\Web\AiController::class, 'index']);
    $r->get('/system/ai/models',       [\App\Controllers\Web\AiController::class, 'models']);
    $r->post('/system/ai/model',       [\App\Controllers\Web\AiController::class, 'setModel'], [CsrfMiddleware::class]);
    $r->post('/system/ai/config',      [\App\Controllers\Web\AiController::class, 'saveConfig'], [CsrfMiddleware::class]);
    $r->post('/system/ai/ask',         [\App\Controllers\Web\AiController::class, 'ask'],      [CsrfMiddleware::class]);
    $r->post('/system/ai/apply',       [\App\Controllers\Web\AiController::class, 'apply'],    [CsrfMiddleware::class]);
    // ── OpenHand — عامل اجرایی (فقط super_admin) ─────────────
    // هر تغییر این بخش در سرویس با پشتیبان و بازگشت خودکار انجام می‌شود
    $r->get('/system/agent',              [\App\Controllers\Web\OpenHandController::class, 'index']);
    $r->post('/system/agent/chat',        [\App\Controllers\Web\OpenHandController::class, 'chat'],     [CsrfMiddleware::class]);
    $r->post('/system/agent/rollback',    [\App\Controllers\Web\OpenHandController::class, 'rollback'], [CsrfMiddleware::class]);
    $r->post('/system/agent/reset',       [\App\Controllers\Web\OpenHandController::class, 'reset'],    [CsrfMiddleware::class]);
    $r->get('/system/agent/changes',      [\App\Controllers\Web\OpenHandController::class, 'changes']);
    $r->get('/system/tuner',          [\App\Controllers\Web\TunerController::class, 'index']);
    $r->get('/system/tuner/status',   [\App\Controllers\Web\TunerController::class, 'status']);
    $r->post('/system/tuner/setup',   [\App\Controllers\Web\TunerController::class, 'setup'],  [CsrfMiddleware::class]);
    $r->post('/system/tuner/autosetup', [\App\Controllers\Web\TunerController::class, 'autoSetup'], [CsrfMiddleware::class]);
    $r->post('/system/tuner/scan',    [\App\Controllers\Web\TunerController::class, 'scan'],   [CsrfMiddleware::class]);
    $r->post('/system/tuner/import',  [\App\Controllers\Web\TunerController::class, 'import'], [CsrfMiddleware::class]);
    $r->get('/system/diagnostics/json', [\App\Controllers\Web\DiagnosticsController::class, 'json']);

    // Reports
    $r->get('/reports', [\App\Controllers\Web\ReportController::class, 'index']);

    // Notifications
    $r->post('/notifications/{id}/read', [\App\Controllers\Web\NotificationController::class, 'markRead']);
    $r->post('/notifications/read-all',  [\App\Controllers\Web\NotificationController::class, 'markAllRead']);
});

// ── Screen Player (public, screen-facing)
// /player          → cookie-based: اگر cookie داره پلیر لود می‌کنه، وگرنه pair page
// /player/{code}   → bind device به این screen از طریق cookie + لود پلیر
// ── TV Bootstrap — یک آدرس ثابت برای همه تلویزیون‌های هتل ─────
// در منوی مخفی LG (MENU نگه‌داشته → 1105) و منوی هتلی سامسونگ
// (MUTE → 1 → 1 → 9 → ENTER) همین آدرس در همه‌ی دستگاه‌ها وارد می‌شود.
// مسیرها کوتاه‌اند چون بعضی منوها فقط IP و پورت می‌پذیرند.
// پخش کانال TVHeadend برای دستگاه‌ها (امضاشده، بدون ورود)
$router->get('/tv/stream-status', [\App\Controllers\Web\StreamProxyController::class, 'status']);
$router->get('/tv/stream/{uuid}', [\App\Controllers\Web\StreamProxyController::class, 'stream']);
// رلهٔ منبع HTTP خارجی برای تلویزیون Orsay (بدون MSE) — امضاشده
$router->get('/tv/relay', [\App\Controllers\Web\StreamProxyController::class, 'relay']);
// عیب‌یابی پخش روی خودِ تلویزیون — بدون ورود (تلویزیون نمی‌تواند وارد پنل شود)،
// فقط می‌خواند و گزارش می‌دهد و چیزی را تغییر نمی‌دهد.
$router->get('/tv/diag/{code}/plane', [\App\Controllers\Web\TvDiagController::class, 'plane']);
$router->get('/tv/diag/{code}',  [\App\Controllers\Web\TvDiagController::class, 'show']);
$router->post('/tv/diag/{code}', [\App\Controllers\Web\TvDiagController::class, 'report']);

$router->get('/tv',              [\App\Controllers\Web\TvBootstrapController::class, 'index']);
// صفحه‌های تعاملی مهمان — پورتال IPTV در iframe بازشان می‌کند
$router->get('/tv/guest/{code}/{view}', [\App\Controllers\Web\TvGuestController::class, 'show']);
// صفحه‌ی تأیید کد تخفیف برای کسب‌وکار طرف قرارداد — بدون ورود، با توکن هر پیشنهاد
$router->get('/partner/offer/{token}',  [\App\Controllers\Web\OfferWebController::class, 'partner']);
$router->post('/partner/offer/{token}', [\App\Controllers\Web\OfferWebController::class, 'partner']);
$router->get('/tv/guest/{code}/book/{id}/{page}', [\App\Controllers\Web\TvGuestController::class, 'bookPage']);

$router->get('/player',          [\App\Controllers\Web\PlayerController::class, 'index']);
$router->get('/player/{code}',   [\App\Controllers\Web\PlayerController::class, 'show']);
$router->post('/player/activate',[\App\Controllers\Web\PlayerController::class, 'activate']);

// ── Language switcher (public, no auth needed)
$router->get('/lang/{lang}', [\App\Controllers\Web\LangController::class, 'switch']);

// Redirect root and /admin to dashboard
$router->get('/', function() { \App\Core\Response::redirect('/admin/dashboard'); });
$router->get('/admin', function() { \App\Core\Response::redirect('/admin/dashboard'); });

// ── Module management routes
$router->group(['prefix' => '/admin', 'middleware' => [\App\Middleware\AuthMiddleware::class, \App\Middleware\PermissionMiddleware::class]], function($r) {
    $r->get('/modules', [\App\Controllers\Web\ModuleWebController::class, 'index']);
    $r->get('/modules/{id}/manage', [\App\Controllers\Web\ModuleWebController::class, 'manage']);
    $r->post('/modules/{id}/settings', [\App\Controllers\Web\ModuleWebController::class, 'saveSettings']);

    // FIDS Admin

    // Hotel Admin
    $r->get('/modules/hotel',                      [\App\Controllers\Web\HotelWebController::class, 'index']);
    $r->post('/modules/hotel/info',                [\App\Controllers\Web\HotelWebController::class, 'saveInfo']);
    $r->post('/modules/hotel/events',              [\App\Controllers\Web\HotelWebController::class, 'storeEvent']);
    $r->post('/modules/hotel/events/{id}/delete',  [\App\Controllers\Web\HotelWebController::class, 'deleteEvent']);
    $r->post('/modules/hotel/amenities',           [\App\Controllers\Web\HotelWebController::class, 'storeAmenity']);

    // Retail Admin

    // Corporate Admin

    // Menu Admin
    $r->get('/modules/menu',                         [\App\Controllers\Web\MenuController::class, 'index']);
    $r->post('/modules/menu/categories',             [\App\Controllers\Web\MenuController::class, 'storeCategory']);
    $r->post('/modules/menu/categories/{id}',        [\App\Controllers\Web\MenuController::class, 'updateCategory']);
    $r->post('/modules/menu/categories/{id}/delete', [\App\Controllers\Web\MenuController::class, 'deleteCategory']);
    $r->post('/modules/menu/items',                  [\App\Controllers\Web\MenuController::class, 'storeItem']);
    $r->post('/modules/menu/items/{id}',             [\App\Controllers\Web\MenuController::class, 'updateItem']);
    $r->post('/modules/menu/items/{id}/delete',      [\App\Controllers\Web\MenuController::class, 'deleteItem']);

    // ── Broadcast Web (session auth) ──────────────────────────────
    $r->get('/screens/{id}/media-list',      [\App\Controllers\Web\BroadcastWebController::class, 'mediaList']);
    $r->post('/screens/{id}/broadcast',      [\App\Controllers\Web\BroadcastWebController::class, 'send']);
    $r->post('/screens/{id}/broadcast/clear',[\App\Controllers\Web\BroadcastWebController::class, 'clear']);

    // ── Transcoder ────────────────────────────────────────────
    $r->get('/transcoder',              [\App\Controllers\Web\TranscoderController::class, 'index']);

    // ── IPTV & Transcoder ──────────────────────────────────────
    $r->get('/iptv',                [\App\Controllers\Web\IPTVController::class, 'index']);
    $r->post('/iptv',               [\App\Controllers\Web\IPTVController::class, 'store']);
    $r->post('/iptv/{id}/delete',   [\App\Controllers\Web\IPTVController::class, 'delete']);
    $r->post('/iptv/import',        [\App\Controllers\Web\IPTVController::class, 'import']);
    // ── گروه کانال (فاز ۴): تنها حلقهٔ گم‌شدهٔ زنجیرهٔ Live TV ──────
    // ── گروه IPTV صفحه/اتاق/منو (screen_groups) ────────────────
    $r->get('/iptv/screen-groups',               [\App\Controllers\Web\IptvScreenGroupController::class, 'index']);
    $r->post('/iptv/screen-groups',              [\App\Controllers\Web\IptvScreenGroupController::class, 'store'], [CsrfMiddleware::class]);
    $r->post('/iptv/screen-groups/{id}',         [\App\Controllers\Web\IptvScreenGroupController::class, 'update'], [CsrfMiddleware::class]);
    $r->post('/iptv/screen-groups/{id}/delete',  [\App\Controllers\Web\IptvScreenGroupController::class, 'delete'], [CsrfMiddleware::class]);
    $r->post('/iptv/groups',             [\App\Controllers\Web\IPTVController::class, 'storeGroup']);
    $r->post('/iptv/groups/{id}/delete', [\App\Controllers\Web\IPTVController::class, 'deleteGroup']);
    $r->post('/iptv/assign-group',       [\App\Controllers\Web\IPTVController::class, 'assignGroup']);
    // ── نمای چندتکه (Mosaic): چند دوربین در یک کانال پخش زنده ─────
    $r->get('/iptv/mosaic',             [\App\Controllers\Web\MosaicController::class, 'index']);
    $r->post('/iptv/mosaic',            [\App\Controllers\Web\MosaicController::class, 'store'], [CsrfMiddleware::class]);
    $r->post('/iptv/mosaic/{id}/start', [\App\Controllers\Web\MosaicController::class, 'start'], [CsrfMiddleware::class]);
    $r->post('/iptv/mosaic/{id}/stop',  [\App\Controllers\Web\MosaicController::class, 'stop'], [CsrfMiddleware::class]);
    $r->post('/iptv/mosaic/{id}/delete',[\App\Controllers\Web\MosaicController::class, 'delete'], [CsrfMiddleware::class]);
    // ── IPTV Menus ─────────────────────────────────────────────
    $r->get('/iptv/menus',          [\App\Controllers\Web\IptvMenuWebController::class, 'index']);
    // ── IPTV Rooms ─────────────────────────────────────────────
    $r->get('/iptv/rooms',          [\App\Controllers\Web\IptvRoomWebController::class, 'index']);
    // ── Guest Services — خدمات مهمان ───────────────────────────
    $r->get('/guest-services',      [\App\Controllers\Web\GuestServiceWebController::class, 'index']);
    $r->get('/guest-services/feed', [\App\Controllers\Web\GuestServiceWebController::class, 'feed']);
    $r->get('/reservations',        [\App\Controllers\Web\ReservationWebController::class, 'index']);
    $r->get('/offers',              [\App\Controllers\Web\OfferWebController::class, 'index']);
    $r->get('/content',             [\App\Controllers\Web\ContentWebController::class, 'index']);

    // ── تله‌تکست — متن ۴۰×۲۳ روی تلویزیون اتاق ─────────────────
    $r->get('/teletext',                    [\App\Controllers\Web\TeletextController::class, 'index']);
    $r->post('/teletext',                   [\App\Controllers\Web\TeletextController::class, 'save'],    [CsrfMiddleware::class]);
    $r->post('/teletext/import',            [\App\Controllers\Web\TeletextController::class, 'import'],  [CsrfMiddleware::class]);
    $r->post('/teletext/{id}/delete',       [\App\Controllers\Web\TeletextController::class, 'delete'],  [CsrfMiddleware::class]);

    // ── مهاجرت از سیستم قدیمی — فقط مدیر ارشد (گیت داخل کنترلر) ──
    $r->get('/legacy',                      [\App\Controllers\Web\LegacyImportController::class, 'index']);
    $r->post('/legacy/preview',             [\App\Controllers\Web\LegacyImportController::class, 'preview'], [CsrfMiddleware::class]);
    $r->post('/legacy/import',              [\App\Controllers\Web\LegacyImportController::class, 'import'],  [CsrfMiddleware::class]);
    // ── Devices — مدیریت تلویزیون‌ها ───────────────────────────
    $r->get('/devices',       [\App\Controllers\Web\DeviceWebController::class, 'index']);
    $r->get('/devices/feed',  [\App\Controllers\Web\DeviceWebController::class, 'feed']);
    // ── EPG — راهنمای برنامه‌ها ────────────────────────────────
    $r->get('/epg',                 [\App\Controllers\Web\EpgWebController::class, 'index']);
    $r->post('/epg/map',            [\App\Controllers\Web\EpgWebController::class, 'mapChannel'], [CsrfMiddleware::class]);
    // ── TVHeadend Live TV ──────────────────────────────────────
    $r->get('/iptv/dvr',                          [\App\Controllers\Web\DvrWebController::class, 'index']);
    $r->get('/cameras',                           [\App\Controllers\Web\CameraWebController::class, 'index']);
    // ── تلویزیون آزمایشی: پخش و آزمایش آدرس استریم ─────────────
    $r->get('/iptv/test',          [\App\Controllers\Web\IptvTestController::class, 'index']);
    $r->post('/iptv/test/probe',   [\App\Controllers\Web\IptvTestController::class, 'probe'], [CsrfMiddleware::class]);
    $r->get('/iptv/tvheadend',                    [\App\Controllers\Web\TvheadendController::class, 'index']);
    $r->post('/iptv/tvheadend',                   [\App\Controllers\Web\TvheadendController::class, 'store']);
    $r->post('/iptv/tvheadend/{id}/delete',       [\App\Controllers\Web\TvheadendController::class, 'delete']);
    $r->get('/iptv/tvheadend/{id}/test',          [\App\Controllers\Web\TvheadendController::class, 'testConnection']);
    $r->get('/iptv/tvheadend/{id}/tuner',        [\App\Controllers\Web\TvheadendController::class, 'tuner']);
    $r->post('/iptv/tvheadend/{id}/sync',         [\App\Controllers\Web\TvheadendController::class, 'syncChannels']);
    $r->post('/iptv/tvheadend/{id}/m3u',          [\App\Controllers\Web\TvheadendController::class, 'importM3u']);
    // ── Messages (scheduled greetings) ────────────────────────
    // ── تیزر شروع (عکس/ویدیوی اول روشن‌شدن تلویزیون) ──────────
    $r->get('/intro',                 [\App\Controllers\Web\TvIntroController::class, 'index']);
    $r->post('/intro',                [\App\Controllers\Web\TvIntroController::class, 'store'],  [CsrfMiddleware::class]);
    $r->post('/intro/{id}/toggle',    [\App\Controllers\Web\TvIntroController::class, 'toggle'], [CsrfMiddleware::class]);
    $r->post('/intro/{id}/delete',    [\App\Controllers\Web\TvIntroController::class, 'delete'], [CsrfMiddleware::class]);
    $r->get('/messages',                      [\App\Controllers\Web\MessagesController::class, 'index']);
    $r->post('/messages',                     [\App\Controllers\Web\MessagesController::class, 'store']);
    $r->post('/messages/{id}/delete',         [\App\Controllers\Web\MessagesController::class, 'delete']);
    $r->post('/messages/{id}/toggle',         [\App\Controllers\Web\MessagesController::class, 'toggle']);
    // ── Monitor 3D ─────────────────────────────────────────────
    $r->get('/monitor3d',                [\App\Controllers\Web\Monitor3dController::class, 'index']);
    $r->get('/monitor3d/stats',          [\App\Controllers\Web\Monitor3dController::class, 'stats']);
    $r->post('/monitor3d/{id}/config',   [\App\Controllers\Web\Monitor3dController::class, 'saveConfig']);
    $r->get('/monitor3d/{id}/preview',   [\App\Controllers\Web\Monitor3dController::class, 'preview']);
    // ── Help ───────────────────────────────────────────────────
    $r->get('/help',                              [\App\Controllers\Web\HelpController::class, 'index']);
    // ── In-Flight Display ──────────────────────────────────────

    // ── VOD ────────────────────────────────────────────────────
    $r->get('/vod', [\App\Controllers\Web\VodWebController::class, 'index']);

    // ── App OTA ────────────────────────────────────────────────
    $r->get('/app',               [\App\Controllers\Web\AppController::class, 'index']);
    $r->post('/app/upload',       [\App\Controllers\Web\AppController::class, 'upload']);
    $r->post('/app/{id}/delete',  [\App\Controllers\Web\AppController::class, 'delete']);

    // ── Dashboard stats ────────────────────────────────────────
    $r->get('/dashboard/stats', [\App\Controllers\Web\DashboardController::class, 'stats']);

    // ── Notifications ──────────────────────────────────────────
    $r->get('/notifications',                [\App\Controllers\Web\NotificationController::class, 'index']);
    $r->post('/notifications/mark-all-read', [\App\Controllers\Web\NotificationController::class, 'markAllRead']);

});
// ── HLS Stream serve (public)
$router->get('/hls/{name}/{file}', [\App\Controllers\Web\TranscoderController::class, 'serveHls']);

// ── Documentation ───────────────────────────────────────────────
$router->get('/docs', function() {
    $file = dirname(__DIR__) . '/docs/index.html';
    if (file_exists($file)) { header('Content-Type: text/html; charset=utf-8'); readfile($file); } 
    else { echo '<h1>Docs not found</h1>'; }
    exit;
});
