<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\AdminService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Services;

class RentalController extends BaseController
{
    public function index(): string
    {
        $status = (string) ($this->request->getGet('status') ?? '');
        $db     = db_connect();

        $builder = $db->table('rentals r')
            ->select('r.*, s.socket_code, s.name AS socket_name')
            ->join('sockets s', 's.id = r.socket_id')
            ->orderBy('r.id', 'DESC')
            ->limit(100);

        if ($status !== '') {
            $builder->where('r.status', $status);
        }

        return view('admin/rentals/index', [
            'rentals' => $builder->get()->getResultArray(),
            'status'  => $status,
        ]);
    }

    public function show(int $id): string
    {
        $db     = db_connect();
        $rental = $db->query(
            'SELECT r.*, s.socket_code, s.name AS socket_name, s.price_per_kwh_satang
             FROM rentals r JOIN sockets s ON s.id = r.socket_id WHERE r.id = ?',
            [$id],
        )->getRowArray();

        if ($rental === null) {
            throw PageNotFoundException::forPageNotFound('ไม่พบรอบเช่า');
        }

        $credits = $db->query(
            'SELECT rc.*, p.public_id, p.amount_satang, p.provider
             FROM rental_credits rc LEFT JOIN payments p ON p.id = rc.payment_id
             WHERE rc.rental_id = ? ORDER BY rc.id',
            [$id],
        )->getResultArray();

        $readings = $db->query(
            'SELECT * FROM meter_readings WHERE rental_id = ? ORDER BY id DESC LIMIT 40',
            [$id],
        )->getResultArray();

        $events = $db->query(
            'SELECT * FROM socket_events WHERE rental_id = ? ORDER BY id DESC LIMIT 40',
            [$id],
        )->getResultArray();

        return view('admin/rentals/show', [
            'rental'   => $rental,
            'credits'  => $credits,
            'readings' => $readings,
            'events'   => $events,
        ]);
    }

    public function updateInfo(int $id): RedirectResponse
    {
        $name    = mb_substr(trim((string) $this->request->getPost('renter_name')), 0, 100);
        $contact = mb_substr(trim((string) $this->request->getPost('renter_contact')), 0, 100);

        db_connect()->table('rentals')->where('id', $id)->update([
            'renter_name'    => $name !== '' ? $name : null,
            'renter_contact' => $contact !== '' ? $contact : null,
        ]);

        return redirect()->to(camp_back_url('admin/rentals/' . $id))->with('success', 'บันทึกข้อมูลผู้เข้าพักแล้ว');
    }

    public function resume(int $id): RedirectResponse
    {
        $adminId    = (int) Services::session()->get('admin_id');
        $startWhRaw = trim((string) $this->request->getPost('new_start_wh'));
        $newStartWh = $startWhRaw !== '' ? (int) $startWhRaw : null;

        $res = (new AdminService())->resumeSuspended($id, $adminId, $newStartWh);

        return redirect()->to(camp_back_url('admin/rentals/' . $id))->with($res['ok'] ? 'success' : 'error', $res['ok'] ? 'ปลดล็อกและสั่งเปิดจ่ายไฟต่อแล้ว' : $res['message']);
    }
}
