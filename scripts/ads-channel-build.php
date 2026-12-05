<?php
declare(strict_types=1);

define('ROOT_PATH',   dirname(__DIR__));
define('APP_PATH',    ROOT_PATH . '/app');
define('CONFIG_PATH', ROOT_PATH . '/config');
define('STORAGE_PATH',ROOT_PATH . '/storage');
define('PUBLIC_PATH', ROOT_PATH . '/public');

spl_autoload_register(function (string $class): void {
    $path = APP_PATH . '/' . str_replace(['App\\', '\\'], ['', '/'], $class) . '.php';
    if (file_exists($path)) require $path;
});
require ROOT_PATH . '/app/Helpers/helpers.php';

$envFile = ROOT_PATH . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $_ENV[trim($k)] = trim($v, " \t\"'");
    }
}
if (!function_exists('env')) {
    function env(string $k, mixed $d = null): mixed {
        $v = $_ENV[$k] ?? getenv($k) ?: $d;
        if ($v === 'true') return true;
        if ($v === 'false') return false;
        return $v;
    }
}
date_default_timezone_set((string)env('APP_TIMEZONE', 'Asia/Tehran'));

$db = \App\Core\Database::getInstance();

$rebuild = in_array('--rebuild', $argv ?? [], true);

$playlistId = 5;
$items = $db->rows(
    "SELECT pi.id, pi.media_id, pi.duration, pi.item_type,
            m.file_path, m.type AS media_type
       FROM playlist_items pi
       LEFT JOIN media m ON m.id = pi.media_id
      WHERE pi.playlist_id = ? AND pi.is_active = 1
      ORDER BY pi.sort_order, pi.id",
    [$playlistId]
);

$mediaItems = [];
foreach ($items as $it) {
    if ($it['item_type'] !== 'media' || empty($it['media_id'])) continue;
    $mediaItems[] = $it;
}
if (!$mediaItems) {
    fwrite(STDERR, "هیچ آیتم media در پلی‌لیست {$playlistId} نیست.\n");
    exit(1);
}

$cacheDir = STORAGE_PATH . '/channel-cache';
$outDir   = PUBLIC_PATH . '/uploads/channels';
foreach ([$cacheDir, $outDir] as $d) if (!is_dir($d)) @mkdir($d, 0775, true);

$ffmpeg = \App\Services\MediaConvertService::locate('ffmpeg');
if ($ffmpeg === '') { fwrite(STDERR, "ffmpeg پیدا نشد.\n"); exit(1); }

$fingerprint = '';
foreach ($mediaItems as $it) {
    $fp = PUBLIC_PATH . $it['file_path'];
    $mt = is_file($fp) ? filemtime($fp) : 0;
    $fingerprint .= $it['media_id'] . ':' . $mt . ':' . (int)$it['duration'] . '|';
}
$fingerprint = md5($fingerprint);
$fpFile = $cacheDir . '/ads.fingerprint';
$oldFp  = is_file($fpFile) ? trim((string)file_get_contents($fpFile)) : '';
$outFile = $outDir . '/ads-channel.mp4';

$needBuild = $rebuild || $oldFp !== $fingerprint || !is_file($outFile);

if ($needBuild) {
    $segments = [];
    foreach ($mediaItems as $it) {
        $src = PUBLIC_PATH . $it['file_path'];
        if (!is_file($src)) { fwrite(STDERR, "فایل نیست: {$src}\n"); continue; }
        $dur = max(1, (int)$it['duration']);
        $seg = $cacheDir . '/seg_' . (int)$it['media_id'] . '_' . filemtime($src) . '_' . $dur . '.mp4';
        if (!is_file($seg)) {
            $cmd = [$ffmpeg, '-y', '-hide_banner', '-loglevel', 'error'];
            $type = strtolower((string)$it['media_type']);
            if ($type === 'image') {
                array_push($cmd, '-loop', '1', '-t', (string)$dur, '-i', $src);
            } else {
                array_push($cmd, '-i', $src);
            }
            $vf = 'scale=1280:720:force_original_aspect_ratio=decrease,pad=1280:720:(ow-iw)/2:(oh-ih)/2,setsar=1,fps=25,format=yuv420p';
            array_push($cmd,
                '-vf', $vf,
                '-c:v', 'libx264', '-preset', 'veryfast', '-tune', 'zerolatency',
                '-b:v', '2500k', '-maxrate', '2500k', '-bufsize', '5000k',
                '-g', '50', '-keyint_min', '50', '-sc_threshold', '0',
                '-c:a', 'aac', '-b:a', '128k', '-ar', '48000', '-ac', '2',
                '-t', (string)$dur,
                '-movflags', '+faststart', $seg
            );
            exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>&1', $out, $rc);
            if ($rc !== 0 || !is_file($seg)) {
                fwrite(STDERR, "خطا در نرمال‌سازی media {$it['media_id']}: " . implode("\n", $out) . "\n");
                continue;
            }
        }
        $segments[] = $seg;
    }

    if (!$segments) { fwrite(STDERR, "هیچ segment ساخته نشد.\n"); exit(1); }

    $listFile = $cacheDir . '/ads.concat.txt';
    $lines = [];
    foreach ($segments as $s) $lines[] = "file '" . str_replace("'", "'\\''", $s) . "'";
    file_put_contents($listFile, implode("\n", $lines) . "\n");

    $tmpOut = $outFile . '.tmp';
    $cmd = [$ffmpeg, '-y', '-hide_banner', '-loglevel', 'error',
            '-f', 'concat', '-safe', '0', '-i', $listFile,
            '-c', 'copy', '-movflags', '+faststart', '-f', 'mp4', $tmpOut];
    exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>&1', $o, $rc);
    if ($rc !== 0 || !is_file($tmpOut)) {
        fwrite(STDERR, "خطا در concat: " . implode("\n", $o) . "\n");
        exit(1);
    }
    @rename($tmpOut, $outFile);
    file_put_contents($fpFile, $fingerprint);
    echo "کانال بازسازی شد: {$outFile}\n";
} else {
    echo "بدون تغییر — ساخت رد شد.\n";
}

$svc = new \App\Services\TranscoderService();
$tenantId = 1;
$existing = null;
foreach ($svc->all($tenantId) as $j) {
    if (($j['slug'] ?? '') === 'ads-channel') { $existing = $j; break; }
}

$settings = [
    'video'       => ['codec'=>'h264','hw'=>'cpu','preset'=>'veryfast','fps'=>25,'gop_seconds'=>2,'deinterlace'=>false,'low_latency'=>true],
    'renditions'  => [['height'=>720,'bitrate'=>2500]],
    'audio'       => ['codec'=>'aac','bitrate'=>128,'channels'=>2,'sample_rate'=>48000,'languages'=>[]],
    'subtitles'   => ['mode'=>'none','languages'=>[]],
    'overlay'     => ['image'=>'','position'=>'tr','scale_pct'=>8,'margin'=>24],
    'input'       => ['rtsp_transport'=>'tcp','loop'=>true,'alsa'=>''],
    'outputs'     => [['type'=>'hls','segment'=>2,'window'=>6]],
];

$payload = [
    'name'        => 'کانال تبلیغات (HLS)',
    'slug'        => 'ads-channel',
    'mode'        => 'live',
    'input_kind'  => 'file',
    'input_url'   => '/uploads/channels/ads-channel.mp4',
    'settings'    => $settings,
];

if ($existing) {
    $res = $svc->save($tenantId, $payload, (int)$existing['id']);
} else {
    $res = $svc->save($tenantId, $payload);
}
echo "save: " . ($res['message'] ?? '') . "\n";
if (empty($res['ok'])) exit(1);

$jobId = (int)($res['id'] ?? $existing['id'] ?? 0);
$db->update('transcoder_jobs', ['desired'=>'running','restarts'=>0,'last_error'=>null], ['id'=>$jobId]);
$start = $svc->start($tenantId, $jobId);
echo "start: " . ($start['message'] ?? '') . "\n";

echo "URL: http://172.16.100.29/hls/tc-ads-channel/index.m3u8\n";
