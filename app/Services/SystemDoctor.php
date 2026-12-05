<?php declare(strict_types=1);

namespace App\Services;

/**
 * پزشک سیستم — عیب‌یابی سرور از داخل پنل.
 *
 * چرا: تا امروز برای فهمیدن اینکه چرا تابلویی خالی مانده، باید به SSH
 * می‌رفتیم و systemctl/df/free می‌زدیم. اپراتور هتل چنین دسترسی‌ای
 * ندارد و مشکل تا صبح روی تابلو می‌ماند.
 *
 * دو لایه دارد و این تفکیک امنیتی است:
 *   ۱) خواندن وضعیت — بدون root. /proc و disk_free_space و
 *      `systemctl is-active` برای هر کاربری قابل خواندن‌اند.
 *   ۲) کنش (restart/reload) — فقط از راه helper روت
 *      `/usr/local/sbin/hotel-media-driver` با فهرست ثابت سرویس‌ها.
 *      هیچ نام یونیتی از ورودی کاربر به shell نمی‌رسد.
 */
class SystemDoctor
{
    public const HELPER = '/usr/local/sbin/hotel-media-driver';

    /** نام کوتاه → نام نمایشی فارسی */
    public const SERVICES = [
        'nginx' => 'وب‌سرور (nginx)',
        'php'   => 'PHP-FPM',
        'db'    => 'پایگاه داده (MariaDB)',
        'ws'    => 'سرور زنده (WebSocket)',
    ];

    /**
     * تصویر کامل وضعیت.
     *
     * @return array{services:array,disk:array,memory:array,load:float,uptime:int,
     *               php:array,app:array,screens:array,checks:array,helper:bool}
     */
    public function snapshot(): array
    {
        $services = $this->services();
        $disk     = $this->disk();
        $memory   = $this->memory();
        $screens  = $this->screens();

        $logs = $this->logs();

        return [
            'services' => $services,
            'logs'     => $logs,
            'disk'     => $disk,
            'memory'   => $memory,
            'load'     => $this->load(),
            'uptime'   => $this->uptime(),
            'php'      => $this->phpInfo(),
            'app'      => $this->appInfo(),
            'screens'  => $screens,
            'checks'   => $this->checks($services, $disk, $memory, $screens, $logs),
            'helper'   => $this->helperReady(),
        ];
    }

    /** آیا پل روت نصب و sudo برایش تنظیم شده؟ */
    public function helperReady(): bool
    {
        if (PHP_OS_FAMILY !== 'Linux') return false;
        $out = @shell_exec('sudo -n ' . self::HELPER . ' check 2>/dev/null');
        return trim((string)$out) === 'ok';
    }

    /**
     * وضعیت چهار سرویس. اول از helper (یک فراخوانی، چهار جواب)؛ اگر
     * نصب نبود، مستقیم از systemctl — که بدون root هم خواندنی است.
     *
     * @return array<string,array{state:string,ok:bool,label:string}>
     */
    public function services(): array
    {
        $states = [];
        if ($this->helperReady()) {
            $out = (string)@shell_exec('sudo -n ' . self::HELPER . ' service status 2>/dev/null');
            foreach (explode("\n", $out) as $line) {
                if (str_contains($line, '=')) {
                    [$k, $v] = explode('=', $line, 2);
                    $states[trim($k)] = trim($v);
                }
            }
        }
        if (!$states) {
            $states = $this->servicesDirect();
        }

        $out = [];
        foreach (self::SERVICES as $key => $label) {
            $state = $states[$key] ?? 'unknown';
            $out[$key] = [
                'state' => $state,
                'ok'    => $state === 'active',
                'label' => $label,
            ];
        }
        return $out;
    }

    /** خواندن مستقیم، بدون root و بدون helper. */
    private function servicesDirect(): array
    {
        $units = ['nginx' => 'nginx', 'php' => $this->phpUnit(), 'db' => 'mariadb', 'ws' => 'hotel-media-ws'];
        $out = [];
        foreach ($units as $k => $u) {
            $out[$k] = trim((string)@shell_exec('systemctl is-active ' . escapeshellarg($u) . ' 2>/dev/null')) ?: 'unknown';
        }
        return $out;
    }

    /** نام یونیت PHP-FPM نصب‌شده (۸.۳ یا ۸.۵ روی سرورهای مختلف دیده شده). */
    private function phpUnit(): string
    {
        $out = (string)@shell_exec(
            "systemctl list-unit-files --type=service --no-legend 2>/dev/null | awk '{print \$1}' | grep -E '^php[0-9]+\\.[0-9]+-fpm\\.service$' | sort -V | tail -1"
        );
        $out = trim($out);
        return $out !== '' ? $out : 'php8.3-fpm';
    }

    /**
     * restart یا reload یک سرویس از فهرست ثابت.
     *
     * @return array{ok:bool,message:string,state:string}
     */
    public function act(string $action, string $service): array
    {
        if (!in_array($action, ['restart', 'reload'], true)) {
            return ['ok' => false, 'message' => 'کنش نامعتبر است', 'state' => ''];
        }
        if (!isset(self::SERVICES[$service])) {
            return ['ok' => false, 'message' => 'سرویس ناشناخته است', 'state' => ''];
        }
        if (!$this->helperReady()) {
            return [
                'ok'      => false,
                'message' => 'ابزار روت روی سرور نصب نیست — این کنش از پنل ممکن نیست',
                'state'   => '',
            ];
        }

        $out = (string)@shell_exec(
            'sudo -n ' . self::HELPER . ' service ' . escapeshellarg($action) . ' ' . escapeshellarg($service) . ' 2>&1'
        );

        $state = '';
        foreach (explode("\n", $out) as $line) {
            if (str_starts_with(trim($line), 'state=')) {
                $state = trim(substr(trim($line), 6));
            }
        }

        $ok = $state === 'active';
        return [
            'ok'      => $ok,
            'message' => $ok
                ? self::SERVICES[$service] . ' با موفقیت ' . ($action === 'restart' ? 'راه‌اندازی مجدد شد' : 'بارگذاری مجدد شد')
                : self::SERVICES[$service] . ' بالا نیامد — خروجی: ' . trim(mb_substr($out, 0, 300)),
            'state'   => $state,
        ];
    }

    /** فضای دیسک پوشهٔ برنامه. */
    public function disk(): array
    {
        $total = @disk_total_space(PUBLIC_PATH) ?: 0;
        $free  = @disk_free_space(PUBLIC_PATH) ?: 0;
        $used  = max(0, $total - $free);
        return [
            'total'    => (int)$total,
            'free'     => (int)$free,
            'used'     => (int)$used,
            'used_pct' => $total > 0 ? round($used / $total * 100, 1) : 0.0,
        ];
    }

    /** حافظهٔ سرور از /proc/meminfo — برای هر کاربری خواندنی است. */
    public function memory(): array
    {
        $total = $avail = 0;
        $f = @file('/proc/meminfo');
        if (is_array($f)) {
            foreach ($f as $line) {
                if (str_starts_with($line, 'MemTotal:'))     $total = (int)filter_var($line, FILTER_SANITIZE_NUMBER_INT);
                if (str_starts_with($line, 'MemAvailable:')) $avail = (int)filter_var($line, FILTER_SANITIZE_NUMBER_INT);
            }
        }
        $totalB = $total * 1024;
        $availB = $avail * 1024;
        $usedB  = max(0, $totalB - $availB);
        return [
            'total'    => $totalB,
            'free'     => $availB,
            'used'     => $usedB,
            'used_pct' => $totalB > 0 ? round($usedB / $totalB * 100, 1) : 0.0,
        ];
    }

    public function load(): float
    {
        $l = @file_get_contents('/proc/loadavg');
        return $l ? (float)explode(' ', trim($l))[0] : 0.0;
    }

    public function uptime(): int
    {
        $u = @file_get_contents('/proc/uptime');
        return $u ? (int)(float)explode(' ', trim($u))[0] : 0;
    }

    private function phpInfo(): array
    {
        return [
            'version'      => PHP_VERSION,
            'memory_limit' => (string)ini_get('memory_limit'),
            'max_exec'     => (string)ini_get('max_execution_time'),
            'upload_max'   => (string)ini_get('upload_max_filesize'),
            'opcache'      => function_exists('opcache_get_status') ? 'دارد' : 'ندارد',
        ];
    }

    private function appInfo(): array
    {
        /* این کلاس از CLI (آزمون/عیب‌یابی) هم صدا زده می‌شود، جایی که
           `config()` و `env()` که public/index.php تعریف می‌کند وجود
           ندارند. بدون این نگهبان، یک آزمون ساده با «تابع تعریف‌نشده»
           می‌مرد و تشخیص را سخت‌تر می‌کرد. */
        $cfg = static fn(string $k, mixed $d = null): mixed => function_exists('config') ? config($k, $d) : $d;
        $env = static fn(string $k, mixed $d = null): mixed => function_exists('env') ? env($k, $d) : $d;

        return [
            'version' => (string)($cfg('app.version') ?? '—'),
            'ui'      => function_exists('dsVersion') ? dsVersion() : '—',
            'env'     => (string)$env('APP_ENV', 'production'),
            'debug'   => (bool)$env('APP_DEBUG', false),
            'tz'      => (string)$env('APP_TIMEZONE', 'Asia/Tehran'),
        ];
    }

    /**
     * تابلوهایی که مدتی است ضربان نداده‌اند.
     *
     * دقیقا همان چیزی که اپراتور «تابلو خالی شده» می‌بیند: پلیر روی
     * تلویزیون زنده است ولی ضربانش قطع شده. اینجا فهرستشان با مدت
     * سکوت می‌آید تا معلوم شود مشکل شبکه/پلیر است یا محتوا.
     */
    public function screens(): array
    {
        try {
            $db = \App\Core\Database::getInstance();
            $rows = $db->rows(
                "SELECT code, name, last_seen_at,
                        TIMESTAMPDIFF(MINUTE, last_seen_at, NOW()) AS mins_ago
                   FROM screens
                  WHERE tenant_id = ?
                  ORDER BY last_seen_at IS NULL DESC, last_seen_at ASC",
                [\App\Core\Auth::tenantId()]
            ) ?: [];
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $r) {
            $mins = $r['mins_ago'] === null ? null : (int)$r['mins_ago'];
            $out[] = [
                'code'   => (string)$r['code'],
                'name'   => (string)$r['name'],
                'mins'   => $mins,
                'state'  => $mins === null ? 'never' : ($mins <= 5 ? 'ok' : ($mins <= 60 ? 'late' : 'silent')),
            ];
        }
        return $out;
    }

    /**
     * فهرست مشکلات، مهم‌ترین اول. هر مورد یک اقدام پیشنهادی دارد.
     *
     * @return array<int,array{level:string,title:string,text:string,action:?string}>
     */
    private function checks(array $services, array $disk, array $memory, array $screens, array $logs = []): array
    {
        $out = [];

        foreach ($services as $key => $s) {
            if (!$s['ok']) {
                $out[] = [
                    'level'  => 'bad',
                    'title'  => $s['label'] . ' بالا نیست',
                    'text'   => 'وضعیت: ' . $s['state'] . ' — تا راه‌اندازی نشود، بخشی از پنل و پخش کار نمی‌کند.',
                    'action' => $key,
                ];
            }
        }

        if ($disk['used_pct'] >= 90) {
            $out[] = [
                'level'  => 'bad',
                'title'  => 'فضای دیسک تقریبا پر است',
                'text'   => 'فقط ' . $this->bytes($disk['free']) . ' خالی مانده. رسانه‌های قدیمی را پاک کنید.',
                'action' => null,
            ];
        } elseif ($disk['used_pct'] >= 75) {
            $out[] = [
                'level'  => 'warn',
                'title'  => 'فضای دیسک کم می‌شود',
                'text'   => $this->bytes($disk['free']) . ' خالی است (' . $disk['used_pct'] . '٪ مصرف).',
                'action' => null,
            ];
        }

        if ($memory['used_pct'] >= 92) {
            $out[] = [
                'level'  => 'warn',
                'title'  => 'حافظهٔ سرور پرشده',
                'text'   => 'مصرف ' . $memory['used_pct'] . '٪ — اگر پایدار بماند، سرویس‌ها کند می‌شوند.',
                'action' => null,
            ];
        }

        $silent = array_filter($screens, static fn($s) => $s['state'] === 'silent');
        $never  = array_filter($screens, static fn($s) => $s['state'] === 'never');
        if ($silent || $never) {
            $names = array_map(static fn($s) => $s['name'], array_slice(array_merge($never, $silent), 0, 5));
            $out[] = [
                'level'  => 'warn',
                'title'  => (count($silent) + count($never)) . ' تابلو بیش از یک ساعت ضربان نداده',
                'text'   => implode('، ', $names) . (count($silent) + count($never) > 5 ? ' و …' : '')
                            . ' — اگر روی صفحه خالی مانده‌اند، تلویزیون را ریستارت کنید یا فرمان reload بفرستید.',
                'action' => null,
            ];
        }

        /* لاگ متریک: اگر تابلوها زنده‌اند ولی فایل یک ساعت است نوشته
           نشده، یعنی فلگ لاگ خاموش شده یا نوشتن شکست می‌خورد. بدون
           این هشدار، کسی متوجه نمی‌شود و دوباره موقع عیب‌یابی دست‌خالی
           می‌مانیم — همان چیزی که یک بار اتفاق افتاد. */
        $m = $logs['metrics'] ?? null;
        $liveScreens = array_filter($screens, static fn($s) => $s['state'] === 'ok' || $s['state'] === 'late');
        if ($m && $liveScreens && $m['age'] > 3600) {
            $out[] = [
                'level'  => 'warn',
                'title'  => 'لاگ متریک تابلوها تازه نیست',
                'text'   => 'تابلوها ضربان می‌زنند ولی فایل متریک بیش از یک ساعت است نوشته نشده — '
                            . 'PLAYER_METRICS_LOG=0 شده یا مجوز نوشتن در storage/logs از دست رفته.',
                'action' => null,
            ];
        }

        return $out;
    }

    /**
     * وضعیت لاگ‌های خود برنامه.
     *
     * چرا: «لاگ روشن است» را نمی‌شود از روی تنظیمات فهمید — فلگ در
     * .env است و اگر کسی عوضش کند هیچ‌جا دیده نمی‌شود. تنها نشانهٔ
     * واقعی، تازگی نوشتن فایل است.
     *
     * @return array<string,array{label:string,path:string,size:int,mtime:?int,age:int}>
     */
    public function logs(): array
    {
        $spec = [
            'metrics' => ['label' => 'متریک تابلوها', 'file' => 'tv-metrics.log'],
            'cron'    => ['label' => 'کارهای زمان‌بندی‌شده', 'file' => 'cron.log'],
        ];

        $out = [];
        $now = time();
        foreach ($spec as $key => $s) {
            $path = STORAGE_PATH . '/logs/' . $s['file'];
            clearstatcache(true, $path);
            $exists = is_file($path);
            $mtime  = $exists ? (int)@filemtime($path) : null;
            $out[$key] = [
                'label' => $s['label'],
                'path'  => $path,
                'size'  => $exists ? (int)@filesize($path) : 0,
                'mtime' => $mtime,
                'age'   => $mtime ? max(0, $now - $mtime) : -1,
            ];
        }
        return $out;
    }

    /** بایت را به متن خوانا — همان واحدهایی که اپراتور می‌شناسد. */
    public function bytes(int $b): string
    {
        if ($b <= 0) return '۰';
        $units = ['بایت', 'کیلوبایت', 'مگابایت', 'گیگابایت', 'ترابایت'];
        $i = 0;
        $v = (float)$b;
        while ($v >= 1024 && $i < count($units) - 1) { $v /= 1024; $i++; }
        return number_format($v, $v >= 100 ? 0 : 1) . ' ' . $units[$i];
    }
}
