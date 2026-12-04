<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Mosaic Service — تصویر چندتکه (Video Wall).
 *
 * چند دوربین/کانال را با ffmpeg و فیلتر xstack روی یک بوم می‌چیند و خروجی
 * را مثل دوربین رله‌شده به HLS می‌دهد؛ همان قرارداد ماژول دوربین:
 * خروجی در /tmp/signage_hls/{stream} و سرو از /hls/{stream}/index.m3u8.
 * نتیجه یک کانال پخش زندهٔ معمولی است و در هر دستگاهی که HLS می‌خواند
 * (تلویزیون مهمان، پخش‌کنندهٔ بیرونی، VLC) کار می‌کند.
 *
 * چرا xstack و نه hstack/vstack: با xstack چیدمان دلخواه (۲×۲، ۳×۳، …)
 * با یک عبارت layout ساخته می‌شود و برای هر تعداد ورودی یک مسیر است.
 */
class MosaicService
{
    /** چیدمان‌های پشتیبانی‌شده: سطر×ستون */
    public const LAYOUTS = [
        '2x2' => ['label' => '۲×۲ — چهار تصویر', 'cols' => 2, 'rows' => 2],
        '3x3' => ['label' => '۳×۳ — نه تصویر',   'cols' => 3, 'rows' => 3],
        '2x3' => ['label' => '۲×۳ — شش تصویر',   'cols' => 3, 'rows' => 2],
        '1x2' => ['label' => '۱×۲ — دو تصویر افقی', 'cols' => 2, 'rows' => 1],
        '1x4' => ['label' => '۱×۴ — چهار تصویر افقی', 'cols' => 4, 'rows' => 1],
        '4x1' => ['label' => '۴×۱ — چهار تصویر عمودی', 'cols' => 1, 'rows' => 4],
    ];

    public const MAX_SOURCES = 9;
    private const STALE_SECONDS = 30;

    private Database $db;
    private string $hlsDir = '/tmp/signage_hls';
    private string $ffmpeg = '';

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->ffmpeg = MediaConvertService::locate('ffmpeg');
        if (!is_dir($this->hlsDir)) @mkdir($this->hlsDir, 0777, true);
    }

    public function ffmpegAvailable(): bool { return $this->ffmpeg !== ''; }

    public static function slug(string $s): string
    {
        $s = strtolower(trim($s));
        $s = preg_replace('/[^a-z0-9_\-]/', '', $s) ?? '';
        return $s !== '' ? mb_substr($s, 0, 50) : ('mosaic' . time());
    }

    // ── جدول ─────────────────────────────────────────────────────────

    public function ensureTable(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS `mosaics` (
            `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `tenant_id`  INT UNSIGNED NOT NULL DEFAULT 1,
            `name`       VARCHAR(120) NOT NULL,
            `slug`       VARCHAR(60) NOT NULL,
            `layout`     VARCHAR(10) NOT NULL DEFAULT '2x2',
            `sources`    TEXT NULL,
            `channel_id` INT UNSIGNED NULL,
            `is_active`  TINYINT(1) NOT NULL DEFAULT 1,
            `last_started_at` TIMESTAMP NULL DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_slug` (`tenant_id`, `slug`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function all(int $tenantId): array
    {
        $this->ensureTable();
        return $this->db->rows("SELECT * FROM mosaics WHERE tenant_id=? ORDER BY id DESC", [$tenantId]);
    }

    public function find(int $tenantId, int $id): ?array
    {
        $this->ensureTable();
        return $this->db->row("SELECT * FROM mosaics WHERE id=? AND tenant_id=?", [$id, $tenantId]);
    }

    /** فهرست منابع (آدرس‌ها) یک چیدمان */
    public function sourcesOf(array $m): array
    {
        $a = json_decode((string)($m['sources'] ?? '[]'), true);
        return is_array($a) ? array_values(array_filter(array_map('strval', $a))) : [];
    }

    /**
     * ذخیرهٔ چیدمان (ساخت یا ویرایش).
     * @return array{ok:bool,message:string,id?:int}
     */
    public function save(int $tenantId, array $d): array
    {
        $this->ensureTable();

        $name = trim((string)($d['name'] ?? ''));
        if ($name === '') return ['ok' => false, 'message' => 'نام چیدمان لازم است'];

        $layout = (string)($d['layout'] ?? '2x2');
        if (!isset(self::LAYOUTS[$layout])) $layout = '2x2';

        $srcs = [];
        foreach ((array)($d['sources'] ?? []) as $u) {
            $u = trim((string)$u);
            if ($u === '') continue;
            if (!preg_match('#^(rtsp(s)?|https?|rtmp)://#i', $u)) continue;
            $srcs[] = mb_substr($u, 0, 500);
            if (count($srcs) >= self::MAX_SOURCES) break;
        }

        $cap = self::LAYOUTS[$layout]['cols'] * self::LAYOUTS[$layout]['rows'];
        $srcs = array_slice(array_values(array_unique($srcs)), 0, $cap);
        if (count($srcs) < 1) return ['ok' => false, 'message' => 'حداقل یک منبع تصویر لازم است'];

        $id = (int)($d['id'] ?? 0);
        $row = ['name' => mb_substr($name, 0, 120), 'layout' => $layout, 'sources' => json_encode($srcs, JSON_UNESCAPED_SLASHES)];

        if ($id > 0 && $this->find($tenantId, $id)) {
            $this->db->update('mosaics', $row, ['id' => $id, 'tenant_id' => $tenantId]);
            return ['ok' => true, 'message' => 'چیدمان ذخیره شد', 'id' => $id];
        }

        $slug = self::slug($name);
        $base = $slug; $i = 0;
        while ($this->db->exists('mosaics', ['tenant_id' => $tenantId, 'slug' => $slug])) {
            $slug = $base . '-' . (++$i);
        }
        $row['tenant_id'] = $tenantId;
        $row['slug'] = $slug;
        $id = (int)$this->db->insert('mosaics', $row);
        return ['ok' => true, 'message' => 'چیدمان ساخته شد', 'id' => $id];
    }

    public function delete(int $tenantId, int $id): array
    {
        $m = $this->find($tenantId, $id);
        if (!$m) return ['ok' => false, 'message' => 'چیدمان یافت نشد'];
        $this->stop($m);
        if (!empty($m['channel_id'])) {
            $this->db->delete('iptv_channels', ['id' => (int)$m['channel_id'], 'tenant_id' => $tenantId]);
        }
        $this->db->delete('mosaics', ['id' => $id, 'tenant_id' => $tenantId]);
        return ['ok' => true, 'message' => 'چیدمان و کانالش حذف شد'];
    }

    // ── رله ──────────────────────────────────────────────────────────

    public function streamName(array $m): string { return 'mosaic-' . $m['slug']; }
    public function hlsUrl(array $m): string { return '/hls/' . $this->streamName($m) . '/index.m3u8'; }
    private function dir(array $m): string { return $this->hlsDir . '/' . $this->streamName($m); }
    private function pidFile(array $m): string { return $this->dir($m) . '/ffmpeg.pid'; }

    /** @return array{running:bool,pid:int,fresh:bool,age:int} */
    public function status(array $m): array
    {
        $pid = 0;
        $pf = $this->pidFile($m);
        if (is_file($pf)) $pid = (int)trim((string)@file_get_contents($pf));

        // همان دلیل CameraService: open_basedir اجازهٔ خواندن /proc نمی‌دهد
        $alive = $pid > 0 && str_contains(
            (string)shell_exec('ps -o args= -p ' . $pid . ' 2>/dev/null'),
            $this->streamName($m) . '/'
        );

        $m3u8 = $this->dir($m) . '/index.m3u8';
        $age = is_file($m3u8) ? (time() - (int)filemtime($m3u8)) : -1;
        return ['running' => $alive, 'pid' => $pid, 'fresh' => ($age >= 0 && $age <= self::STALE_SECONDS), 'age' => $age];
    }

    /** @return array{ok:bool,message:string,pid?:int,url?:string} */
    public function start(array $m): array
    {
        if (!$this->ffmpegAvailable()) return ['ok' => false, 'message' => 'ffmpeg روی سرور نصب نیست'];

        $srcs = $this->sourcesOf($m);
        if (!$srcs) return ['ok' => false, 'message' => 'منبعی برای این چیدمان ثبت نشده'];

        $st = $this->status($m);
        if ($st['running'] && $st['fresh']) {
            return ['ok' => true, 'message' => 'از قبل در حال پخش است', 'pid' => $st['pid'], 'url' => $this->hlsUrl($m)];
        }
        $this->stop($m);

        $outDir = $this->dir($m);
        if (!is_dir($outDir)) @mkdir($outDir, 0777, true);

        $layout = self::LAYOUTS[$m['layout']] ?? self::LAYOUTS['2x2'];
        $cols = $layout['cols']; $rows = $layout['rows'];

        // بوم ۱۹۲۰×۱۰۸۰، هر خانه یک‌دهم… هر مقدار باید زوج باشد (yuv420p)
        $cw = (int)(intdiv(1920, $cols) / 2) * 2;
        $ch = (int)(intdiv(1080, $rows) / 2) * 2;

        $cmd = [$this->ffmpeg, '-nostdin', '-loglevel', 'error'];
        $filter = [];
        $cells = [];
        foreach (array_values($srcs) as $i => $src) {
            if (preg_match('#^rtsp(s)?://#i', $src)) {
                $cmd[] = '-rtsp_transport'; $cmd[] = 'tcp';
                $opt = MediaConvertService::rtspTimeoutOption($this->ffmpeg);
                if ($opt !== '') { $cmd[] = $opt; $cmd[] = '5000000'; }
            } elseif (preg_match('#^https?://#i', $src)) {
                $cmd[] = '-reconnect'; $cmd[] = '1';
                $cmd[] = '-reconnect_streamed'; $cmd[] = '1';
                $cmd[] = '-reconnect_delay_max'; $cmd[] = '5';
            }
            $cmd[] = '-i'; $cmd[] = $src;
            $filter[] = "[$i:v]scale={$cw}:{$ch}:force_original_aspect_ratio=decrease,"
                      . "pad={$cw}:{$ch}:(ow-iw)/2:(oh-ih)/2,setsar=1,fps=15[v$i]";
            $col = $i % $cols; $rowI = intdiv($i, $cols);
            $cells[] = ($col * $cw) . '_' . ($rowI * $ch);
        }

        $n = count($srcs);
        $inputs = implode('', array_map(static fn($i) => "[v$i]", range(0, $n - 1)));

        /* خانه‌های خالی چیدمان با یک رنگ تیره پر می‌شوند تا بوم کامل باشد.
           یک ورودی رنگ ساخته می‌شود و با split به تعداد خانه‌های خالی
           شکسته می‌شود؛ برای یک خانه split لازم نیست (split با یک خروجی
           خطای «unconnected output» می‌دهد و کل ffmpeg می‌میرد — روی نصب
           واقعی با ۱ منبع و چیدمان ۱×۲ همین اتفاق افتاد). */
        $slots  = $cols * $rows;
        $blanks = max(0, $slots - $n);
        if ($blanks > 0) {
            $cmd[] = '-f'; $cmd[] = 'lavfi';
            $cmd[] = '-i'; $cmd[] = "color=c=0x0f172a:s={$cw}x{$ch}:r=15";
            if ($blanks === 1) {
                $filter[] = "[$n:v]format=yuv420p[blank0]";
            } else {
                $outs = '';
                for ($b = 0; $b < $blanks; $b++) { $outs .= "[blank$b]"; }
                $filter[] = "[$n:v]format=yuv420p,split={$blanks}" . $outs;
            }
            for ($k = 0; $k < $blanks; $k++) {
                $inputs .= "[blank$k]";
                $idx = $n + $k;
                $col = $idx % $cols; $rowI = intdiv($idx, $cols);
                $cells[] = ($col * $cw) . '_' . ($rowI * $ch);
            }
        }
        $filter[] = $inputs . "xstack=inputs=" . count($cells) . ":layout=" . implode('|', $cells)
                  . ":fill=0x0f172a[out]";

        $cmdStr = array_merge($cmd, [
            '-filter_complex', implode(';', $filter),
            '-map', '[out]',
            '-c:v', 'libx264', '-preset', 'veryfast', '-tune', 'zerolatency',
            '-g', '40', '-sc_threshold', '0', '-pix_fmt', 'yuv420p',
            '-b:v', '3000k', '-maxrate', '3500k', '-bufsize', '6000k',
            '-an',
            '-f', 'hls', '-hls_time', '2', '-hls_list_size', '8',
            '-hls_flags', 'delete_segments',
            '-hls_segment_filename', $outDir . '/seg%04d.ts',
            $outDir . '/index.m3u8',
        ]);

        $log = $outDir . '/ffmpeg.log';
        @file_put_contents($log, '');
        $shell = implode(' ', array_map('escapeshellarg', $cmdStr));
        $pid = (int)shell_exec('nohup ' . $shell . ' > ' . escapeshellarg($log) . ' 2>&1 & echo $!');
        if ($pid <= 0) return ['ok' => false, 'message' => 'ffmpeg اجرا نشد — لاگ را ببینید'];

        @file_put_contents($this->pidFile($m), (string)$pid);
        $this->db->update('mosaics', ['last_started_at' => date('Y-m-d H:i:s')], ['id' => (int)$m['id']]);

        return ['ok' => true, 'message' => 'نمای چندتکه شروع شد', 'pid' => $pid, 'url' => $this->hlsUrl($m)];
    }

    public function stop(array $m): array
    {
        $pf = $this->pidFile($m);
        if (is_file($pf)) {
            $pid = (int)trim((string)@file_get_contents($pf));
            if ($pid > 0) @shell_exec('kill ' . $pid . ' 2>/dev/null');
            @unlink($pf);
        }
        $dir = $this->dir($m);
        foreach ((array)glob($dir . '/*.ts') as $f) @unlink((string)$f);
        @unlink($dir . '/index.m3u8');
        return ['ok' => true, 'message' => 'نمای چندتکه متوقف شد'];
    }

    public function log(array $m, int $lines = 40): string
    {
        $f = $this->dir($m) . '/ffmpeg.log';
        if (!is_file($f)) return '';
        $all = array_values(array_filter(
            preg_split('/\r?\n/', (string)@file_get_contents($f)) ?: [],
            static fn($l) => trim($l) !== ''
        ));
        return implode("\n", array_slice($all, -$lines));
    }

    /**
     * کانال IPTV متناظر با این چیدمان را می‌سازد یا آدرسش را به‌روز می‌کند.
     * تا مهمان آن را در فهرست کانال‌ها ببیند و در هر دستگاه دیگری هم قابل استفاده باشد.
     */
    public function publishChannel(int $tenantId, array $m): int
    {
        $name = 'نمای چندتکه — ' . $m['name'];
        $url  = $this->hlsUrl($m);

        $existing = null;
        try {
            $existing = $this->db->row(
                "SELECT id FROM iptv_channels WHERE tenant_id=? AND source_type='mosaic' AND source_id=?",
                [$tenantId, (int)$m['id']]
            );
        } catch (\Throwable) {}

        if ($existing) {
            $this->db->update('iptv_channels', ['name' => $name, 'stream_url' => $url, 'is_active' => 1], ['id' => (int)$existing['id']]);
            return (int)$existing['id'];
        }

        $gid = (new ChannelGroupService($this->db))->resolve($tenantId, 'livetv');
        $id = (int)$this->db->insert('iptv_channels', [
            'tenant_id'   => $tenantId,
            'name'        => $name,
            'stream_url'  => $url,
            'category'    => 'livetv',
            'group_id'    => $gid,
            'protocol'    => 'hls',
            'is_active'   => 1,
            'source_type' => 'mosaic',
            'source_id'   => (int)$m['id'],
        ]);
        return $id;
    }
}
