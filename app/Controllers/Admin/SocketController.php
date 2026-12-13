<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\QrToken;
use App\Services\AdminService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Services;

class SocketController extends BaseController
{
    public function index(): string
    {
        $db      = db_connect();
        $sockets = $db->query(
            'SELECT s.*, g.code AS gateway_code, g.last_seen_at AS gateway_seen_at
             FROM sockets s JOIN gateways g ON g.id = s.gateway_id
             ORDER BY s.socket_code',
        )->getResultArray();

        $rentals = [];
        foreach ($db->table('rentals')->whereIn('status', ['pending_activation', 'active', 'suspended'])->get()->getResultArray() as $r) {
            $rentals[(int) $r['socket_id']] = $r;
        }

        return view('admin/sockets/index', [
            'sockets' => $sockets,
            'rentals' => $rentals,
        ]);
    }

    public function create(): string
    {
        $gateways = db_connect()->table('gateways')->orderBy('id')->get()->getResultArray();

        return view('admin/sockets/form', [
            'socket'   => null,
            'gateways' => $gateways,
        ]);
    }

    public function store(): RedirectResponse
    {
        $data = $this->validatedPayload();
        if (is_string($data)) {
            return redirect()->to(camp_abs_url('admin/sockets/create'))->withInput()->with('error', $data);
        }

        $db               = db_connect();
        $data['qr_token'] = $this->uniqueQrToken($db);
        try {
            $db->table('sockets')->insert($data);
        } catch (\Throwable $e) {
            return redirect()->to(camp_abs_url('admin/sockets/create'))->withInput()->with('error', 'บันทึกไม่สำเร็จ (รหัสจุดหรือ entity อาจซ้ำ): ' . $e->getMessage());
        }

        return redirect()->to(camp_abs_url('admin/sockets'))->with('success', 'เพิ่มจุดจ่ายไฟ ' . $data['socket_code'] . ' แล้ว');
    }

    public function edit(int $id): string
    {
        $db     = db_connect();
        $socket = $db->table('sockets')->where('id', $id)->get()->getRowArray();
        if ($socket === null) {
            throw PageNotFoundException::forPageNotFound('ไม่พบจุดจ่ายไฟ');
        }
        $gateways = $db->table('gateways')->orderBy('id')->get()->getResultArray();

        return view('admin/sockets/form', [
            'socket'   => $socket,
            'gateways' => $gateways,
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $db     = db_connect();
        $socket = $db->table('sockets')->where('id', $id)->get()->getRowArray();
        if ($socket === null) {
            throw PageNotFoundException::forPageNotFound('ไม่พบจุดจ่ายไฟ');
        }

        $data = $this->validatedPayload();
        if (is_string($data)) {
            return redirect()->to(camp_abs_url('admin/sockets/' . $id . '/edit'))->withInput()->with('error', $data);
        }

        try {
            $db->table('sockets')->where('id', $id)->update($data);
        } catch (\Throwable $e) {
            return redirect()->to(camp_abs_url('admin/sockets/' . $id . '/edit'))->withInput()->with('error', 'อัปเดตไม่สำเร็จ: ' . $e->getMessage());
        }

        return redirect()->to(camp_abs_url('admin/sockets'))->with('success', 'อัปเดตจุดจ่ายไฟ ' . $data['socket_code'] . ' แล้ว');
    }

    public function cutoff(int $id): RedirectResponse
    {
        $adminId = (int) Services::session()->get('admin_id');
        $note    = (string) $this->request->getPost('note');
        $res     = (new AdminService())->forceCutoff($id, $adminId, $note);

        return redirect()->to(camp_back_url('admin/sockets'))->with($res['ok'] ? 'success' : 'error', $res['ok'] ? 'ส่งคำสั่งตัดไฟแล้ว' : $res['message']);
    }

    public function maintenance(int $id): RedirectResponse
    {
        $adminId = (int) Services::session()->get('admin_id');
        $enable  = (string) $this->request->getPost('enable') === '1';
        $res     = (new AdminService())->setMaintenance($id, $enable, $adminId);

        return redirect()->to(camp_back_url('admin/sockets'))->with($res['ok'] ? 'success' : 'error', $res['ok'] ? 'อัปเดตสถานะปรับปรุงแล้ว' : $res['message']);
    }

    public function manualRelay(int $id): RedirectResponse
    {
        $adminId = (int) Services::session()->get('admin_id');
        $action  = (string) $this->request->getPost('action');
        $res     = (new AdminService())->manualRelay($id, $action, $adminId);

        return redirect()->to(camp_back_url('admin/sockets'))->with($res['ok'] ? 'success' : 'error', $res['ok'] ? 'ส่งคำสั่งทดสอบรีเลย์แล้ว' : $res['message']);
    }

    public function qrPrint(string $socketCode): string
    {
        $db     = db_connect();
        $socket = $db->table('sockets')->where('socket_code', $socketCode)->get()->getRowArray();
        if ($socket === null) {
            throw PageNotFoundException::forPageNotFound('ไม่พบจุดจ่ายไฟ');
        }

        if (empty($socket['qr_token'])) {
            $socket['qr_token'] = $this->uniqueQrToken($db);
            $db->table('sockets')->where('id', $socket['id'])->update(['qr_token' => $socket['qr_token']]);
        }

        return view('admin/sockets/qr_print', [
            'socket' => $socket,
            'payUrl' => site_url('p/' . rawurlencode((string) $socket['qr_token'])),
        ]);
    }

    public function regenerateQr(int $id): RedirectResponse
    {
        $db     = db_connect();
        $socket = $db->table('sockets')->where('id', $id)->get()->getRowArray();
        if ($socket === null) {
            throw PageNotFoundException::forPageNotFound('ไม่พบจุดจ่ายไฟ');
        }

        $token = $this->uniqueQrToken($db);
        $db->table('sockets')->where('id', $id)->update(['qr_token' => $token]);

        return redirect()->to(camp_back_url('admin/sockets'))->with('success', 'สร้างรหัส QR ใหม่สำหรับ ' . $socket['socket_code'] . ' แล้ว (/p/' . $token . ')');
    }

    private function uniqueQrToken($db): string
    {
        do {
            $token  = QrToken::generate();
            $exists = $db->table('sockets')->select('id')->where('qr_token', $token)->get()->getRowArray();
        } while ($exists !== null);

        return $token;
    }

    private function validatedPayload(): array|string
    {
        $gatewayId    = (int) $this->request->getPost('gateway_id');
        $socketCode   = strtoupper(trim((string) $this->request->getPost('socket_code')));
        $name         = trim((string) $this->request->getPost('name'));
        $entityEnergy = trim((string) $this->request->getPost('ha_entity_energy'));
        $entityPower  = trim((string) $this->request->getPost('ha_entity_power'));
        $entitySwitch = trim((string) $this->request->getPost('ha_entity_switch'));
        $priceBaht    = (float) $this->request->getPost('price_baht');
        $maxPowerW    = (int) $this->request->getPost('max_power_w');

        if ($gatewayId <= 0 || ! preg_match('/^[A-Z0-9\-_]{2,32}$/', $socketCode)) {
            return 'รหัสจุดจ่ายไฟต้องเป็น A-Z, 0-9, -, _ ความยาว 2–32 ตัวอักษร';
        }
        if ($name === '' || $entityEnergy === '' || $entitySwitch === '') {
            return 'กรุณากรอกชื่อจุดและ Home Assistant entity_energy / entity_switch ให้ครบ';
        }
        if ($priceBaht <= 0) {
            return 'ราคาค่าไฟต่อหน่วยต้องมากกว่า 0 บาท';
        }

        return [
            'gateway_id'           => $gatewayId,
            'socket_code'          => $socketCode,
            'name'                 => mb_substr($name, 0, 100),
            'ha_entity_energy'     => $entityEnergy,
            'ha_entity_power'      => $entityPower !== '' ? $entityPower : null,
            'ha_entity_switch'     => $entitySwitch,
            'price_per_kwh_satang' => (int) round($priceBaht * 100),
            'max_power_w'          => max(500, $maxPowerW > 0 ? $maxPowerW : 3000),
        ];
    }
}
