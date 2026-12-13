<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\AdminService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;

class PaymentController extends BaseController
{
    public function index(): string
    {
        $status = (string) ($this->request->getGet('status') ?? '');
        $db     = db_connect();

        $builder = $db->table('payments p')
            ->select('p.*, s.socket_code, a.display_name AS refunded_by_name')
            ->join('sockets s', 's.id = p.socket_id')
            ->join('admin_users a', 'a.id = p.refunded_by_admin_id', 'left')
            ->orderBy('p.id', 'DESC')
            ->limit(150);

        if ($status !== '') {
            $builder->where('p.status', $status);
        }

        $sockets = $db->table('sockets')->orderBy('socket_code')->get()->getResultArray();

        return view('admin/payments/index', [
            'payments' => $builder->get()->getResultArray(),
            'sockets'  => $sockets,
            'status'   => $status,
        ]);
    }

    public function cashTopup(): RedirectResponse
    {
        $adminId       = (int) Services::session()->get('admin_id');
        $socketId      = (int) $this->request->getPost('socket_id');
        $baht          = (int) $this->request->getPost('amount_baht');
        $renterName    = (string) $this->request->getPost('renter_name');
        $renterContact = (string) $this->request->getPost('renter_contact');
        $note          = (string) $this->request->getPost('note');

        $res = (new AdminService())->cashTopup($socketId, $baht, $adminId, $renterName, $renterContact, $note);

        if (! $res['ok']) {
            return redirect()->to(camp_back_url('admin/payments'))->withInput()->with('error', $res['message']);
        }

        return redirect()->to(camp_back_url('admin/payments'))->with('success', sprintf(
            'เติมเงินสด %d บาท (+%d Wh) สำเร็จ และส่งคำสั่งเปิด/เพิ่มหน่วยไฟแล้ว',
            $baht,
            $res['wh'],
        ));
    }

    public function refund(int $id): RedirectResponse
    {
        $adminId = (int) Services::session()->get('admin_id');
        $note    = (string) $this->request->getPost('refund_note');
        $res     = (new AdminService())->markRefunded($id, $adminId, $note);

        return redirect()->to(camp_back_url('admin/payments'))->with($res['ok'] ? 'success' : 'error', $res['ok'] ? 'บันทึกการคืนเงินเรียบร้อยแล้ว' : $res['message']);
    }

    public function reports(): string
    {
        [$fromDate, $toDate, $fromUtc, $toUtc] = $this->dateRange();
        $db                                    = db_connect();

        $bySocket = $db->query(
            "SELECT s.socket_code, s.name,
                    COUNT(p.id) AS tx_count,
                    COALESCE(SUM(p.amount_satang), 0) AS total_satang,
                    COALESCE(SUM(p.wh_purchased), 0) AS total_wh
             FROM sockets s
             LEFT JOIN payments p ON p.socket_id = s.id AND p.status = 'paid' AND p.paid_at >= ? AND p.paid_at <= ?
             GROUP BY s.id, s.socket_code, s.name
             ORDER BY s.socket_code",
            [$fromUtc, $toUtc],
        )->getResultArray();

        $byDay = $db->query(
            "SELECT DATE(CONVERT_TZ(paid_at, '+00:00', '+07:00')) AS day_th,
                    COUNT(*) AS tx_count,
                    SUM(amount_satang) AS total_satang,
                    SUM(wh_purchased) AS total_wh
             FROM payments
             WHERE status = 'paid' AND paid_at >= ? AND paid_at <= ?
             GROUP BY day_th
             ORDER BY day_th DESC",
            [$fromUtc, $toUtc],
        )->getResultArray();

        return view('admin/reports/index', [
            'fromDate' => $fromDate,
            'toDate'   => $toDate,
            'bySocket' => $bySocket,
            'byDay'    => $byDay,
        ]);
    }

    public function exportCsv(): ResponseInterface
    {
        [$fromDate, $toDate, $fromUtc, $toUtc] = $this->dateRange();
        $rows                                  = db_connect()->query(
            "SELECT p.public_id, s.socket_code, p.status, p.provider, p.amount_satang, p.wh_purchased, p.paid_at, p.created_at
             FROM payments p JOIN sockets s ON s.id = p.socket_id
             WHERE p.created_at >= ? AND p.created_at <= ?
             ORDER BY p.id DESC",
            [$fromUtc, $toUtc],
        )->getResultArray();

        $fh = fopen('php://temp', 'r+b');
        fwrite($fh, "\xEF\xBB\xBF"); // UTF-8 BOM สำหรับเปิดใน Excel ภาษาไทยไม่เพี้ยน
        fputcsv($fh, ['Public ID', 'Socket', 'Status', 'Provider', 'Amount (THB)', 'Energy (Wh)', 'Paid At (UTC)', 'Created At (UTC)']);
        foreach ($rows as $r) {
            fputcsv($fh, [
                $r['public_id'],
                $r['socket_code'],
                $r['status'],
                $r['provider'],
                number_format(((int) $r['amount_satang']) / 100, 2, '.', ''),
                (int) $r['wh_purchased'],
                $r['paid_at'] ?? '',
                $r['created_at'],
            ]);
        }
        rewind($fh);
        $csv = (string) stream_get_contents($fh);
        fclose($fh);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', "attachment; filename=\"lovetreecamp-payments-{$fromDate}-to-{$toDate}.csv\"")
            ->setBody($csv);
    }

    /** @return array{0:string,1:string,2:string,3:string} */
    private function dateRange(): array
    {
        $tz       = new DateTimeZone('Asia/Bangkok');
        $today    = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $month1st = (new DateTimeImmutable('first day of this month', $tz))->format('Y-m-d');

        $fromDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->request->getGet('from'))
            ? (string) $this->request->getGet('from')
            : $month1st;
        $toDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->request->getGet('to'))
            ? (string) $this->request->getGet('to')
            : $today;

        $fromUtc = (new DateTimeImmutable($fromDate . ' 00:00:00', $tz))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
        $toUtc   = (new DateTimeImmutable($toDate . ' 23:59:59', $tz))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');

        return [$fromDate, $toDate, $fromUtc, $toUtc];
    }
}
