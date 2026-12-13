<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;
use DateTimeZone;

class DashboardController extends BaseController
{
    public function index(): string
    {
        return view('admin/dashboard', $this->collectData());
    }

    public function statusJson(): ResponseInterface
    {
        $data = $this->collectData();

        return $this->response->setJSON([
            'todayStats'         => $data['todayStats'],
            'monthStats'         => $data['monthStats'],
            'totalPowerW'        => $data['totalPowerW'],
            'statusCount'        => $data['statusCount'],
            'refundPendingCount' => $data['refundPendingCount'],
            'suspendedCount'     => $data['suspendedCount'],
            'sockets'            => array_map(static function (array $s) use ($data): array {
                $r = $data['openRentals'][(int) $s['id']] ?? null;

                return [
                    'id'           => (int) $s['id'],
                    'socket_code'  => $s['socket_code'],
                    'status'       => $s['status'],
                    'relay_actual' => $s['relay_actual'],
                    'last_power_w' => $s['last_power_w'] !== null ? (int) $s['last_power_w'] : null,
                    'rental'       => $r !== null ? [
                        'id'           => (int) $r['id'],
                        'renter_name'  => $r['renter_name'],
                        'status'       => $r['status'],
                        'credited_wh'  => (int) $r['credited_wh'],
                        'used_wh'      => (int) $r['used_wh'],
                        'remaining_wh' => max(0, (int) $r['credited_wh'] - (int) $r['used_wh']),
                    ] : null,
                ];
            }, $data['sockets']),
        ]);
    }

    private function collectData(): array
    {
        $db = db_connect();

        $sockets  = $db->table('sockets')->orderBy('socket_code')->get()->getResultArray();
        $gateways = $db->table('gateways')->orderBy('id')->get()->getResultArray();

        $openRentals = [];
        if ($sockets !== []) {
            $rows = $db->table('rentals')
                ->whereIn('status', ['pending_activation', 'active', 'suspended'])
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $openRentals[(int) $r['socket_id']] = $r;
            }
        }

        $tz          = new DateTimeZone('Asia/Bangkok');
        $todayStart  = (new DateTimeImmutable('today 00:00:00', $tz))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
        $monthStart  = (new DateTimeImmutable('first day of this month 00:00:00', $tz))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');

        $todayStats = $db->query(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(amount_satang), 0) AS satang, COALESCE(SUM(wh_purchased), 0) AS wh
             FROM payments WHERE status = 'paid' AND paid_at >= ?",
            [$todayStart],
        )->getRowArray();

        $monthStats = $db->query(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(amount_satang), 0) AS satang, COALESCE(SUM(wh_purchased), 0) AS wh
             FROM payments WHERE status = 'paid' AND paid_at >= ?",
            [$monthStart],
        )->getRowArray();

        $refundPendingCount = (int) ($db->query("SELECT COUNT(*) AS c FROM payments WHERE status = 'refund_pending'")->getRowArray()['c'] ?? 0);
        $suspendedCount     = (int) ($db->query("SELECT COUNT(*) AS c FROM rentals WHERE status = 'suspended'")->getRowArray()['c'] ?? 0);

        $recentEvents = $db->query(
            'SELECT se.*, s.socket_code FROM socket_events se JOIN sockets s ON s.id = se.socket_id ORDER BY se.id DESC LIMIT 15',
        )->getResultArray();

        $totalPowerW = 0;
        $statusCount = ['available' => 0, 'in_use' => 0, 'reserved' => 0, 'offline' => 0, 'maintenance' => 0];
        foreach ($sockets as $s) {
            if (isset($statusCount[$s['status']])) {
                $statusCount[$s['status']]++;
            }
            if ($s['status'] === 'in_use' && $s['last_power_w'] !== null) {
                $totalPowerW += (int) $s['last_power_w'];
            }
        }

        return [
            'sockets'            => $sockets,
            'gateways'           => $gateways,
            'openRentals'        => $openRentals,
            'todayStats'         => $todayStats,
            'monthStats'         => $monthStats,
            'refundPendingCount' => $refundPendingCount,
            'suspendedCount'     => $suspendedCount,
            'recentEvents'       => $recentEvents,
            'totalPowerW'        => $totalPowerW,
            'statusCount'        => $statusCount,
        ];
    }
}
