<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Ulid;
use App\Libraries\Utc;
use App\Services\PaymentService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** เฉพาะทดสอบ: จำลองการเติมเงินสำเร็จโดยไม่ต้องมีผู้ให้บริการชำระเงิน  php spark dev:pay CAMP-01 50 */
class DevPay extends BaseCommand
{
    protected $group       = 'Gateway';
    protected $name        = 'dev:pay';
    protected $description = 'ทดสอบ: สร้างรายการชำระเงินแล้ว Apply Payment ทันที (ปิดใช้งานเมื่อ production)';
    protected $usage       = 'dev:pay <socket_code> <baht> [paid_baht] [event_id]';
    protected $arguments   = [
        'socket_code' => 'เช่น CAMP-01',
        'baht'        => 'จำนวนเงินที่ผู้เช่าสั่งเติม (บาท)',
        'paid_baht'   => 'ทดสอบยอดไม่ตรง: จำนวนที่ "จ่ายจริง" (ค่าเริ่มต้น = baht)',
        'event_id'    => 'ทดสอบ webhook ซ้ำ: ใช้ event id เดิมซ้ำ',
    ];

    public function run(array $params)
    {
        if (ENVIRONMENT === 'production') {
            CLI::error('dev:pay ใช้ไม่ได้เมื่อ CI_ENVIRONMENT=production');

            return;
        }

        $code   = $params[0] ?? CLI::prompt('socket_code');
        $baht   = (float) ($params[1] ?? CLI::prompt('baht', '50'));
        $db     = db_connect();
        $socket = $db->table('sockets')->where('socket_code', $code)->get()->getRowArray();
        if ($socket === null) {
            CLI::error("ไม่พบ socket {$code}");

            return;
        }

        $paid     = isset($params[2]) && $params[2] !== '' ? (float) $params[2] : $baht;
        $eventId  = isset($params[3]) && $params[3] !== '' ? $params[3] : 'dev-' . Ulid::generate();
        $amount   = (int) round($baht * 100);
        $price    = (int) $socket['price_per_kwh_satang'];
        $wh       = intdiv($amount * 1000, $price);          // ปัดลงให้ร้าน
        $publicId = Ulid::generate();

        $db->query(
            "INSERT INTO payments (public_id, socket_id, amount_satang, price_per_kwh_satang, wh_purchased, status, provider, idempotency_key, expires_at)
             VALUES (?, ?, ?, ?, ?, 'pending', 'dev', ?, ?)",
            [$publicId, $socket['id'], $amount, $price, $wh, Ulid::generate(), Utc::plus(900)],
        );

        $result = (new PaymentService())->applyPaid('dev', $eventId, $publicId, (int) round($paid * 100), 'dev-ref-' . $publicId, ['simulated' => true]);

        CLI::write("เติม {$baht} บาท => {$wh} Wh", 'green');
        CLI::write(json_encode($result, JSON_UNESCAPED_UNICODE));
    }
}
