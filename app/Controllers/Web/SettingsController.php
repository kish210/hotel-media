<?php declare(strict_types=1);
namespace App\Controllers\Web;
use App\Core\{Controller, Request, Auth};
use App\Services\SystemDoctor;

class SettingsController extends Controller
{
    public function index(Request $req): void
    {
        $tenant = $this->db->row("SELECT * FROM tenants WHERE id=?", [Auth::tenantId()]);
        $locations = $this->db->rows("SELECT * FROM locations WHERE tenant_id=? ORDER BY name", [Auth::tenantId()]);
        $apiKeys = [];
        try {
            $apiKeys = $this->db->rows("SELECT * FROM api_keys WHERE tenant_id=? AND is_active=1 ORDER BY created_at DESC", [Auth::tenantId()]);
        } catch (\Throwable) {}

        /* پزشک سیستم — عیب‌یابی از داخل پنل، بدون SSH.
           اگر خواندن وضعیت شکست بخورد، صفحه نباید کامل از کار بیفتد. */
        $doctor = [];
        try {
            $doctor = (new SystemDoctor())->snapshot();
        } catch (\Throwable $e) {
            $doctor = ['error' => $e->getMessage()];
        }

        $this->view('settings.index', compact('tenant','locations','apiKeys','doctor') + ['title' => 'تنظیمات سیستم']);
    }

    /**
     * POST /admin/settings/doctor — راه‌اندازی/بارگذاری مجدد یک سرویس.
     *
     * فقط دو کنش و چهار سرویس. نام یونیت هرگز از ورودی نمی‌آید؛
     * SystemDoctor فهرست ثابت دارد و helper روت هم خودش دوباره
     * بررسی می‌کند. دسترسی: همان `settings.view` صفحهٔ تنظیمات.
     */
    public function doctorAction(Request $req): void
    {
        $action  = (string)$req->post('action', '');
        $service = (string)$req->post('service', '');

        $result = (new SystemDoctor())->act($action, $service);

        $this->log('settings.service.' . ($result['ok'] ? 'ok' : 'fail'), 'System', null, [],
                   ['action' => $action, 'service' => $service, 'state' => $result['state']]);
        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);
        $this->redirect('/admin/settings#doctor');
    }

    public function update(Request $req): void
    {
        $section = $req->post('section', 'general');
        if ($section === 'tenant') {
            $this->db->update('tenants', ['name' => $req->post('name')], ['id' => Auth::tenantId()]);
            $this->flash('success', 'تنظیمات ذخیره شد');
        } elseif ($section === 'location') {
            $this->db->insert('locations', ['tenant_id'=>Auth::tenantId(),'name'=>$req->post('name'),'address'=>$req->post('address'),'city'=>$req->post('city'),'country'=>$req->post('country','ایران'),'timezone'=>$req->post('timezone','Asia/Tehran')]);
            $this->flash('success','شعبه اضافه شد');
        } elseif ($section === 'apikey') {
            $key = 'sgn_' . bin2hex(random_bytes(24));
            $this->db->insert('api_keys', ['tenant_id'=>Auth::tenantId(),'user_id'=>Auth::id(),'name'=>$req->post('name','API Key'),'key_hash'=>hash('sha256',$key),'key_prefix'=>substr($key,0,8),'is_active'=>1]);
            $this->flash('success','کلید API: ' . $key . ' — این کلید را ذخیره کنید');
        }
        $this->redirect('/admin/settings');
    }
}
