<?php declare(strict_types=1);
namespace App\Controllers\Api;
use App\Core\{Controller, Response, Request};
use App\Models\Screen;
use App\Services\WebSocketService;

class ScreenController extends Controller
{
    private Screen $screen;

    public function __construct()
    {
        parent::__construct();
        $this->screen = new Screen();
    }

    public function index(Request $req): void
    {
        $result = $this->screen->all($req->get(), (int)$req->get('page', 1));
        Response::paginated($result);
    }

    public function show(Request $req, array $params): void
    {
        $screen = $this->screen->find((int)$params['id']);
        if (!$screen) Response::notFound('صفحه یافت نشد');
        Response::success($screen);
    }

    public function store(Request $req): void
    {
        $errors = $req->validate(['name' => 'required|max:255', 'orientation' => 'in:landscape,portrait']);
        if ($errors) Response::error('داده‌ها نامعتبر', 422, $errors);

        $id = $this->screen->create($req->post());
        $this->log('screen.create', 'Screen', (int)$id);
        Response::success($this->screen->find((int)$id), 'صفحه ایجاد شد', 201);
    }

    public function update(Request $req, array $params): void
    {
        $screen = $this->screen->find((int)$params['id']);
        if (!$screen) Response::notFound();

        $this->screen->update((int)$params['id'], $req->input());
        $this->log('screen.update', 'Screen', (int)$params['id']);
        Response::success($this->screen->find((int)$params['id']), 'صفحه به‌روز شد');
    }

    public function destroy(Request $req, array $params): void
    {
        $this->screen->delete((int)$params['id']);
        $this->log('screen.delete', 'Screen', (int)$params['id']);
        Response::success(null, 'صفحه حذف شد');
    }

    public function generateActivation(Request $req, array $params): void
    {
        $code = $this->screen->generateActivationCode((int)$params['id']);
        Response::success(['activation_code' => $code, 'expires_in' => 600]);
    }

    public function heartbeat(Request $req, array $params): void
    {
        $screen = $this->screen->findByCode($params['code']);
        if (!$screen) Response::notFound('صفحه یافت نشد');

        /* هر پخش‌کننده ضربان را با بدنه‌ی JSON می‌فرستد، ولی post()
           فقط $_POST را می‌خواند که برای Content-Type: application/json
           خالی است. نتیجه: نسخه‌ی پلیر، آیتم جاری و اندازه‌های دستگاه
           هیچ‌وقت ذخیره نمی‌شدند — ستون player_version همیشه NULL بود
           و کسی متوجه نمی‌شد چون خطایی رخ نمی‌داد. */
        $body = $req->post() ?: [];
        if (!$body) $body = $req->json();

        $this->screen->heartbeat($screen['id'], array_merge($body, ['ip' => $req->ip()]));

        /* ── لاگِ اندازه‌های دستگاه ───────────────────────────────────
           پلیر از قبل یک بستهٔ کامل `metrics` می‌فرستاد — اندازهٔ پنل،
           بومِ مرورگر، اندازهٔ واقعیِ عنصر ویدیو — و سرور همه را دور
           می‌ریخت. روی تلویزیونی که کنسول ندارد و از راه دور قابل
           بازرسی نیست، این تنها راهِ دیدنِ اعداد واقعی است؛ بدون آن هر
           تشخیصی حدس می‌ماند.

           حالا **روشن است** و فقط با PLAYER_METRICS_LOG=0 خاموش می‌شود.
           چرا برعکس شد: وقتی خاموش بود، دقیقاً وقتی به آن نیاز داشتیم
           (تابلویی که بعد از چند ساعت خالی می‌شود) هیچ سابقه‌ای نداشتیم
           و باید از صفر منتظر می‌ماندیم تا تکرار شود. حجمش هم مهار
           شده: logrotate روزانه می‌چرخاند و اینجا سقف ۵۰ مگابایتی
           گذاشته شده تا اگر چرخش از کار افتاد، دیسک پر نشود. */
        $logFile = ROOT_PATH . '/storage/logs/tv-metrics.log';
        $logOn   = (string)env('PLAYER_METRICS_LOG', '1') !== '0';
        if ($logOn && !empty($body['metrics']) && is_array($body['metrics'])) {
            /* نگهبان حجم: اگر چرخش لاگ کار نکرد، خودمان جای خالی می‌کنیم */
            clearstatcache(true, $logFile);
            if (is_file($logFile) && @filesize($logFile) > 50 * 1024 * 1024) {
                @rename($logFile, $logFile . '.1');
            }

            $parts = [];
            foreach ($body['metrics'] as $k => $val) {
                if (is_scalar($val)) {
                    $parts[] = $k . '=' . mb_substr((string)$val, 0, 120);
                }
            }
            @file_put_contents(
                $logFile,
                '[' . date('H:i:s') . '] ' . $screen['code'] . ' ' . implode('  ', $parts) . "\n",
                FILE_APPEND | LOCK_EX
            );
        }

        /* هر فرمان با هر دو کلید فرستاده می‌شود.
           سرور cmd می‌دهد ولی پخش‌کننده‌هایی که همین حالا روی
           تلویزیون‌های هتل در حال اجرا هستند دنبال command می‌گردند —
           و چون آن‌ها را نمی‌شود از راه دور به‌روز کرد مگر با همین
           فرمان‌ها، بدون این سازگاری هیچ راهی برای نجاتشان نیست. */
        $cmd = static fn(string $name, mixed $data = null): array => array_filter([
            'cmd'     => $name,
            'command' => $name,
            'data'    => $data,
            'payload' => $data,
        ], static fn($v) => $v !== null);

        $cmds = [];

        /* ── صف فرمان پنل ────────────────────────────────────────────
           ‏`Screen::sendCommand()` فرمان را در ستون `pending_commands`
           می‌نوشت و **هیچ‌کس آن ستون را نمی‌خواند**. یعنی دکمهٔ «ارسال
           فرمان» در صفحهٔ هر تلویزیون، و نقطهٔ API معادلش، پیام «دستور
           ارسال شد» می‌دادند و فرمان هرگز به دستگاه نمی‌رسید.

           ‏heartbeat سه ستون اختصاصی (`reboot_requested`,
           `refresh_requested`, `emergency_broadcast`) را می‌خواند، پس
           تنها فرمان‌هایی کار می‌کردند که یکی از آن سه را ست می‌کردند.
           بقیه — screenshot، restart، و توقف پخش فوری — بی‌صدا گم
           می‌شدند.

           صف اول تخلیه می‌شود تا ترتیب ارسالِ اپراتور حفظ شود. */
        if (!empty($screen['pending_commands'])) {
            $pending = json_decode((string)$screen['pending_commands'], true);
            if (is_array($pending)) {
                foreach ($pending as $pc) {
                    $name = is_array($pc) ? ($pc['command'] ?? '') : (string)$pc;
                    if ($name === '') continue;
                    $cmds[] = $cmd($name, is_array($pc) ? ($pc['data'] ?? null) : null);
                }
            }
            /* یک‌بار تحویل، مثل همان سه ستون. فرمانِ ماندگار یعنی
               تلویزیونی که هر نیم‌دقیقه ریبوت می‌شود. */
            $this->screen->update($screen['id'], ['pending_commands' => null]);
        }

        if ($screen['reboot_requested']) {
            $cmds[] = $cmd('reboot');
            $this->screen->update($screen['id'], ['reboot_requested' => 0]);
        }
        if ($screen['refresh_requested']) {
            /* پخش‌کننده‌های قدیمی فقط reload را می‌شناسند، نه refresh */
            $cmds[] = $cmd('reload');
            $this->screen->update($screen['id'], ['refresh_requested' => 0]);
        }
        if ($screen['emergency_broadcast']) {
            /* ── اعلانِ منقضی تحویل نمی‌شود ──────────────────────────
               ‏`expires_at` از ابتدا در payload نوشته می‌شد و هیچ‌کس
               بررسی‌اش نمی‌کرد. پیامدش این بود: تلویزیونی که در لحظهٔ
               حادثه خاموش یا قطع بود، در اولین ضربانش — شاید چند ساعت
               یا چند روز بعد — «ساختمان را تخلیه کنید» را تمام‌صفحه
               نشان می‌داد. یک اعلان ایمنیِ بی‌موقع، خودش یک حادثه است.

               ‏null بودن expires_at یعنی «تا توقف دستی» و منقضی نمی‌شود. */
            $em  = json_decode((string)$screen['emergency_broadcast'], true);
            $exp = is_array($em) ? ($em['expires_at'] ?? null) : null;

            if ($exp !== null && (int)$exp < time()) {
                $this->screen->update($screen['id'], ['emergency_broadcast' => null]);
            } else {
                $cmds[] = $cmd('emergency', $screen['emergency_broadcast']);
                $this->screen->update($screen['id'], ['emergency_broadcast' => null]);
            }
        }

        $playlist = $this->screen->getCurrentPlaylist($screen['id']);

        // برای صفحات IPTV: شناسه منو رو برمیگردونیم
        $iptvMenuId = null;
        if (($screen['screen_type'] ?? 'signage') === 'iptv' && !empty($screen['iptv_menu_id'])) {
            $iptvMenuId = (int)$screen['iptv_menu_id'];
        }

        // پیام‌های زمان‌بندی‌شده
        $pendingMessages = [];
        try {
            $pendingMessages = \App\Controllers\Web\MessagesController::getPendingForScreen(
                $screen['id'],
                $screen['tenant_id'] ?? 1
            );
        } catch (\Throwable $e) {}

        // تنظیمات 3D
        $cfg3d = null;
        if (($screen['screen_type'] ?? 'signage') === 'monitor_3d') {
            try {
                $cfg3d = $this->db->row(
                    "SELECT format_3d, depth_level, depth_color, bg_color, is_outdoor,
                            auto_rotate, rotate_speed, parallax_intensity, show_depth_badge
                     FROM monitor_3d_configs WHERE screen_id=?",
                    [$screen['id']]
                );
            } catch (\Throwable $e) {}
        }

        // ── صف فرمان جدید (screen_commands) ────────────────────────
        // پرچم‌های بولی بالا برای پلیرهای قدیمی حفظ شده‌اند؛ دستگاه‌های
        // جدید فرمان‌های دارای پارامتر و قابل‌تایید را از این صف می‌گیرند.
        try {
            $svc = new \App\Services\DeviceService($this->db);

            /* از همان بدنه‌ای خوانده می‌شود که بالا حل شد — نه $_POST،
               چون پلیر JSON می‌فرستد. */
            $info = array_filter([
                'platform'    => $body['platform']    ?? null,
                'model'       => $body['model']       ?? null,
                'firmware'    => $body['firmware']    ?? null,
                'serial'      => $body['serial']      ?? null,
                'mac'         => $body['mac']         ?? null,
                'app_version' => $body['app_version'] ?? null,
                'resolution'  => $body['resolution']  ?? null,
                'user_agent'  => $req->userAgent(),
            ], static fn($v) => $v !== null && $v !== '');

            if (count($info) > 1) $svc->updateDeviceInfo((int)$screen['id'], $info);

            /* فرمان‌های صف هم با هر دو کلید، به همان دلیل بالا */
            foreach ($svc->pullCommands((int)$screen['id']) as $queued) {
                if (isset($queued['cmd']) && !isset($queued['command'])) {
                    $queued['command'] = $queued['cmd'];
                }
                if (isset($queued['payload']) && !isset($queued['data'])) {
                    $queued['data'] = $queued['payload'];
                }
                $cmds[] = $queued;
            }
        } catch (\Throwable $e) {
            // heartbeat هرگز نباید به‌خاطر صف فرمان شکست بخورد — پلیر
            // در این صورت کل پخش را از دست می‌دهد.
            error_log('[HEARTBEAT COMMANDS] ' . $e->getMessage());
        }

        /* شناسه‌ی نسخه‌ی پلی‌لیست.
           ‏playlist_id تنها کافی نیست: وقتی اپراتور آیتمی به همان
           پلی‌لیست اضافه می‌کند یا مدت را عوض می‌کند، شناسه ثابت می‌ماند
           و تلویزیون هرگز نمی‌فهمد چیزی عوض شده. پس بزرگ‌ترین زمان
           تغییر بین خود پلی‌لیست، آیتم‌هایش، و رسانه‌های آن‌ها را
           می‌دهیم — رسانه هم لازم است چون پایان تبدیل یک ویدیو آن را
           از حالت processing به قابل‌پخش می‌برد. */
        $playlistRev = null;
        if (!empty($playlist['id'])) {
            try {
                $playlistRev = (int)$this->db->value(
                    "SELECT UNIX_TIMESTAMP(GREATEST(
                        p.updated_at,
                        COALESCE((SELECT MAX(pi.updated_at) FROM playlist_items pi
                                   WHERE pi.playlist_id = p.id), p.updated_at),
                        COALESCE((SELECT MAX(m.updated_at) FROM playlist_items pi2
                                   JOIN media m ON m.id = pi2.media_id
                                  WHERE pi2.playlist_id = p.id), p.updated_at)
                     )) FROM playlists p WHERE p.id = ?",
                    [(int)$playlist['id']]
                );
            } catch (\Throwable $e) {}
        }

        Response::success([
            'commands'         => $cmds,
            'playlist_id'      => $playlist['id'] ?? null,
            'playlist_rev'     => $playlistRev,
            'screen_type'      => $screen['screen_type'] ?? 'signage',
            'iptv_menu_id'     => $iptvMenuId,
            'cfg_3d'           => $cfg3d,
            'messages'         => $pendingMessages,
            // پلیرها این مقدار را می‌خوانند و فاصله‌ی heartbeat خود را با آن
            // تنظیم می‌کنند. در هتل ۳۰۰ اتاقه، هر ثانیه کم‌کردن این عدد
            // مستقیم به بار وب‌سرور اضافه می‌شود، پس از .env قابل تنظیم است.
            'sync_interval'    => max(10, min(300, (int)env('PLAYER_SYNC_INTERVAL', 30))),
        ]);
    }

    /**
     * GET /api/v1/screens/{code}/intro — تیزر شروع این صفحه.
     * بدون احراز هویت مثل خود playlist: تلویزیون با کد صفحه می‌آید.
     */
    public function getIntro(Request $req, array $params): void
    {
        $screen = $this->screen->findByCode($params['code']);
        if (!$screen) Response::notFound();
        $items = (new \App\Services\TvIntroService())->forScreen((int)$screen['tenant_id'], $screen);
        Response::success(['items' => $items]);
    }

    public function getPlaylist(Request $req, array $params): void
    {
        $screen = $this->screen->findByCode($params['code']);
        if (!$screen) Response::notFound();
        $playlist = $this->screen->getCurrentPlaylist($screen['id']);
        if (!$playlist) Response::success(null, 'هیچ پلی‌لیستی تنظیم نشده');

        $model = new \App\Models\Playlist();
        Response::success($model->getForPlayer((int)$playlist['id'], $screen));
    }

    public function command(Request $req, array $params): void
    {
        $cmd = $req->post('command');
        if (!in_array($cmd, ['reboot', 'refresh', 'emergency', 'screenshot'])) {
            Response::error('دستور نامعتبر', 400);
        }
        $this->screen->sendCommand((int)$params['id'], $cmd, $req->post('payload'));
        $this->log("screen.command.$cmd", 'Screen', (int)$params['id']);
        Response::success(null, 'دستور ارسال شد');
    }

    public function stats(Request $req): void
    {
        Response::success($this->screen->getStats());
    }

    public function allStatus(Request $req): void
    {
        $tid = Auth::tenantId();
        $screens = $this->db->rows(
            "SELECT s.id, s.code, s.name, s.is_online, s.status, s.last_seen_at,
                    s.current_playlist_id, p.name AS playlist_name,
                    hb.current_item, hb.cpu_usage, hb.memory_usage,
                    hb.created_at AS last_heartbeat_at,
                    TIMESTAMPDIFF(SECOND, s.last_seen_at, NOW()) AS seconds_ago
             FROM screens s
             LEFT JOIN playlists p ON p.id = s.current_playlist_id
             LEFT JOIN heartbeats hb ON hb.id = (
                 SELECT MAX(id) FROM heartbeats WHERE screen_id = s.id
             )
             WHERE s.tenant_id=? AND s.status != 'inactive'
             ORDER BY s.is_online DESC, s.name ASC",
            [$tid]
        );
        Response::success($screens);
    }

}