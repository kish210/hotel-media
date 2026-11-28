<?php
declare(strict_types=1);
namespace App\Controllers\Web;

use App\Core\{Controller, Request, Auth};
use App\Services\MosaicService;

/**
 * Mosaic Controller — تصویر چندتکه (چند دوربین در یک تصویر).
 * هر چیدمان یک کانال IPTV می‌شود تا در تلویزیون مهمان و هر دستگاه دیگری پخش شود.
 */
class MosaicController extends Controller
{
    private MosaicService $svc;

    public function __construct()
    {
        parent::__construct();
        $this->svc = new MosaicService($this->db);
    }

    public function index(Request $req): void
    {
        $tid = Auth::tenantId();
        $rows = [];
        foreach ($this->svc->all($tid) as $m) {
            $m['status'] = $this->svc->status($m);
            $m['hls'] = $this->svc->hlsUrl($m);
            $m['sources_list'] = $this->svc->sourcesOf($m);
            $rows[] = $m;
        }

        $cams = [];
        try {
            $cams = $this->db->rows(
                "SELECT id, name, location FROM cameras WHERE tenant_id=? AND is_active=1 ORDER BY name",
                [$tid]
            );
        } catch (\Throwable) {}

        $this->view('admin.iptv.mosaic', [
            'mosaics'  => $rows,
            'cameras'  => $cams,
            'layouts'  => MosaicService::LAYOUTS,
            'ffmpegOk' => $this->svc->ffmpegAvailable(),
            'title'    => 'نمای چندتکه (Mosaic)',
        ]);
    }

    public function store(Request $req): void
    {
        $tid = Auth::tenantId();

        // آدرس‌های دستی — هر خط یک آدرس
        $sources = [];
        $text = (string)($req->post('sources_text') ?? '');
        foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') $sources[] = $line;
        }

        // دوربین‌های انتخابی: آدرس اصلی (RTSP) خودشان استفاده می‌شود
        $ids = array_filter(array_map('intval', (array)($req->post('camera_ids') ?? [])));
        if ($ids) {
            try {
                $in = implode(',', array_fill(0, count($ids), '?'));
                $rows = $this->db->rows(
                    "SELECT rtsp_url FROM cameras WHERE tenant_id=? AND id IN ($in)",
                    array_merge([$tid], array_values($ids))
                );
                foreach ($rows as $r) {
                    if (!empty($r['rtsp_url'])) $sources[] = (string)$r['rtsp_url'];
                }
            } catch (\Throwable) {}
        }

        $res = $this->svc->save($tid, [
            'id'      => (int)($req->post('id') ?? 0),
            'name'    => $req->post('name', ''),
            'layout'  => $req->post('layout', '2x2'),
            'sources' => $sources,
        ]);

        if (!$res['ok']) {
            $this->flash('error', $res['message']);
            $this->redirect('/admin/iptv/mosaic');
            return;
        }

        $m = $this->svc->find($tid, (int)$res['id']);
        if ($m) {
            $st = $this->svc->start($m);
            if ($st['ok']) {
                $cid = $this->svc->publishChannel($tid, $m);
                $this->db->update('mosaics', ['channel_id' => $cid], ['id' => (int)$m['id']]);
                $this->flash('success', 'نمای چندتکه شروع شد و به فهرست کانال‌ها اضافه شد');
            } else {
                $this->flash('error', 'چیدمان ذخیره شد ولی پخش شروع نشد: ' . ($st['message'] ?? ''));
            }
        }
        $this->redirect('/admin/iptv/mosaic');
    }

    public function start(Request $req, array $p): void
    {
        $tid = Auth::tenantId();
        $m = $this->svc->find($tid, (int)($p['id'] ?? 0));
        if (!$m) { $this->flash('error', 'چیدمان یافت نشد'); $this->redirect('/admin/iptv/mosaic'); return; }

        $st = $this->svc->start($m);
        if ($st['ok']) {
            $cid = $this->svc->publishChannel($tid, $m);
            $this->db->update('mosaics', ['channel_id' => $cid], ['id' => (int)$m['id']]);
        }
        $this->flash($st['ok'] ? 'success' : 'error', $st['message']);
        $this->redirect('/admin/iptv/mosaic');
    }

    public function stop(Request $req, array $p): void
    {
        $m = $this->svc->find(Auth::tenantId(), (int)($p['id'] ?? 0));
        if ($m) {
            $r = $this->svc->stop($m);
            $this->flash('success', $r['message']);
        }
        $this->redirect('/admin/iptv/mosaic');
    }

    public function delete(Request $req, array $p): void
    {
        $r = $this->svc->delete(Auth::tenantId(), (int)($p['id'] ?? 0));
        $this->flash($r['ok'] ? 'success' : 'error', $r['message']);
        $this->redirect('/admin/iptv/mosaic');
    }
}
