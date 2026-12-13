<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\CommandOutbox;
use App\Libraries\Ulid;
use App\Libraries\Utc;
use CodeIgniter\Database\BaseConnection;
use Config\Gateway as GatewayConfig;

/**
 * ตรรกะจัดการฝั่ง Admin แบบ Transaction-safe (ล็อก socket -> rental -> payment เสมอ)
 */
final class AdminService
{
    private BaseConnection $db;
    private GatewayConfig $cfg;

    public function __construct(?BaseConnection $db = null, ?GatewayConfig $cfg = null)
    {
        $this->db  = $db ?? db_connect();
        $this->cfg = $cfg ?? config('Gateway');
    }

    /** สั่งตัดไฟฉุกเฉินและปิดรอบเช่าที่เปิดอยู่ */
    public function forceCutoff(int $socketId, int $adminId, string $note = ''): array
    {
        $now = Utc::now();
        $this->db->transBegin();

        try {
            $sock = $this->db->query('SELECT * FROM sockets WHERE id = ? FOR UPDATE', [$socketId])->getRowArray();
            if ($sock === null) {
                $this->db->transRollback();

                return ['ok' => false, 'message' => 'ไม่พบจุดจ่ายไฟ'];
            }

            $rental = $this->db->query(
                "SELECT * FROM rentals WHERE socket_id = ? AND status IN ('pending_activation','active','suspended') FOR UPDATE",
                [$socketId],
            )->getRowArray();

            if ($rental !== null) {
                $this->db->query(
                    "UPDATE rentals SET status = 'cutoff', cutoff_reason = 'admin', ended_at = ?, version = version + 1 WHERE id = ?",
                    [$now, $rental['id']],
                );
            }

            $nextStatus = $sock['status'] === 'maintenance' ? 'maintenance' : 'available';
            $this->db->query(
                "UPDATE sockets SET status = ?, relay_desired = 'off' WHERE id = ?",
                [$nextStatus, $socketId],
            );

            $cmdId = CommandOutbox::enqueue(
                $this->db,
                (int) $sock['gateway_id'],
                $socketId,
                $rental ? (int) $rental['id'] : null,
                'relay_off',
                ['reason' => 'admin', 'admin_id' => $adminId],
                $this->cfg->commandTtlSec,
            );

            CommandOutbox::logEvent($this->db, $socketId, $rental ? (int) $rental['id'] : null, 'admin_force_cutoff', 'admin', [
                'admin_id'   => $adminId,
                'note'       => $note,
                'command_id' => $cmdId,
            ]);

            $this->db->transCommit();

            return ['ok' => true, 'command_id' => $cmdId];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /** ปลดล็อกรอบที่ติดสถานะ suspended (เช่น เกิด anomaly มิเตอร์รีเซ็ต) ให้กลับมาจ่ายไฟต่อ */
    public function resumeSuspended(int $rentalId, int $adminId, ?int $newStartWh = null): array
    {
        $now = Utc::now();
        $this->db->transBegin();

        try {
            $peek = $this->db->query('SELECT socket_id FROM rentals WHERE id = ?', [$rentalId])->getRowArray();
            if ($peek === null) {
                $this->db->transRollback();

                return ['ok' => false, 'message' => 'ไม่พบรอบเช่า'];
            }

            $sock   = $this->db->query('SELECT * FROM sockets WHERE id = ? FOR UPDATE', [$peek['socket_id']])->getRowArray();
            $rental = $this->db->query('SELECT * FROM rentals WHERE id = ? FOR UPDATE', [$rentalId])->getRowArray();

            if ($rental === null || $rental['status'] !== 'suspended') {
                $this->db->transRollback();

                return ['ok' => false, 'message' => 'รอบเช่าไม่ได้อยู่ในสถานะพักชั่วคราว (suspended)'];
            }

            $remaining = max(0, (int) $rental['credited_wh'] - (int) $rental['used_wh']);
            if ($remaining <= 0) {
                $this->db->transRollback();

                return ['ok' => false, 'message' => 'หน่วยไฟคงเหลือเป็น 0 ไม่สามารถเปิดต่อได้'];
            }

            $startWh = $newStartWh ?? ($rental['start_wh'] !== null ? (int) $rental['start_wh'] : (int) ($sock['last_reading_wh'] ?? 0));
            $this->db->query(
                "UPDATE rentals SET status = 'active', cutoff_reason = NULL, start_wh = ?, last_reading_at = ?, version = version + 1 WHERE id = ?",
                [$startWh, $now, $rentalId],
            );
            $this->db->query("UPDATE sockets SET status = 'in_use', relay_desired = 'on' WHERE id = ?", [$sock['id']]);

            $cmdId = CommandOutbox::enqueue(
                $this->db,
                (int) $sock['gateway_id'],
                (int) $sock['id'],
                $rentalId,
                'relay_on',
                ['credited_wh' => (int) $rental['credited_wh'], 'expires_at' => Utc::iso($rental['expires_at'])],
                $this->cfg->commandTtlSec,
            );

            CommandOutbox::logEvent($this->db, (int) $sock['id'], $rentalId, 'admin_resume_rental', 'admin', [
                'admin_id'     => $adminId,
                'new_start_wh' => $startWh,
                'command_id'   => $cmdId,
            ]);

            $this->db->transCommit();

            return ['ok' => true, 'command_id' => $cmdId];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /** สลับโหมดปิดปรับปรุง (maintenance) */
    public function setMaintenance(int $socketId, bool $enable, int $adminId): array
    {
        $this->db->transBegin();

        try {
            $sock = $this->db->query('SELECT * FROM sockets WHERE id = ? FOR UPDATE', [$socketId])->getRowArray();
            if ($sock === null) {
                $this->db->transRollback();

                return ['ok' => false, 'message' => 'ไม่พบจุดจ่ายไฟ'];
            }

            $open = $this->db->query(
                "SELECT id FROM rentals WHERE socket_id = ? AND status IN ('pending_activation','active','suspended') FOR UPDATE",
                [$socketId],
            )->getRowArray();

            if ($enable && $open !== null) {
                $this->db->transRollback();

                return ['ok' => false, 'message' => 'กรุณาสั่งตัดไฟ/ปิดรอบเช่าที่ค้างอยู่ก่อนเข้าสู่โหมดปรับปรุง'];
            }

            if ($enable) {
                $this->db->query("UPDATE sockets SET status = 'maintenance', relay_desired = 'off' WHERE id = ?", [$socketId]);
                CommandOutbox::enqueue($this->db, (int) $sock['gateway_id'], $socketId, null, 'relay_off', ['reason' => 'maintenance'], $this->cfg->commandTtlSec);
            } else {
                $this->db->query("UPDATE sockets SET status = 'available' WHERE id = ?", [$socketId]);
            }

            CommandOutbox::logEvent($this->db, $socketId, null, $enable ? 'maintenance_on' : 'maintenance_off', 'admin', ['admin_id' => $adminId]);
            $this->db->transCommit();

            return ['ok' => true];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /** สั่งเปิด/ปิดรีเลย์ด้วยตนเองเฉพาะขณะอยู่ในโหมด maintenance เพื่อทดสอบมิเตอร์ */
    public function manualRelay(int $socketId, string $action, int $adminId): array
    {
        if (! in_array($action, ['on', 'off'], true)) {
            return ['ok' => false, 'message' => 'คำสั่งไม่ถูกต้อง'];
        }

        $this->db->transBegin();

        try {
            $sock = $this->db->query('SELECT * FROM sockets WHERE id = ? FOR UPDATE', [$socketId])->getRowArray();
            if ($sock === null) {
                $this->db->transRollback();

                return ['ok' => false, 'message' => 'ไม่พบจุดจ่ายไฟ'];
            }
            if ($sock['status'] !== 'maintenance') {
                $this->db->transRollback();

                return ['ok' => false, 'message' => 'สั่งเปิด/ปิดรีเลย์ตรงได้เฉพาะจุดที่อยู่ในโหมดปรับปรุง (maintenance) เท่านั้น'];
            }

            $cmdType = $action === 'on' ? 'relay_on' : 'relay_off';
            $payload = $action === 'on'
                ? ['credited_wh' => 999999, 'expires_at' => Utc::iso(Utc::plus(3600)), 'manual_test' => true]
                : ['reason' => 'admin_manual'];

            $this->db->query('UPDATE sockets SET relay_desired = ? WHERE id = ?', [$action, $socketId]);
            $cmdId = CommandOutbox::enqueue($this->db, (int) $sock['gateway_id'], $socketId, null, $cmdType, $payload, $this->cfg->commandTtlSec);
            CommandOutbox::logEvent($this->db, $socketId, null, 'admin_manual_relay_' . $action, 'admin', ['admin_id' => $adminId, 'command_id' => $cmdId]);

            $this->db->transCommit();

            return ['ok' => true, 'command_id' => $cmdId];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /** ยืนยันการคืนเงินให้ลูกค้าเรียบร้อยแล้ว (refund_pending -> refunded) */
    public function markRefunded(int $paymentId, int $adminId, string $note = ''): array
    {
        $now = Utc::now();
        $this->db->transBegin();

        try {
            $p = $this->db->query('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$paymentId])->getRowArray();
            if ($p === null) {
                $this->db->transRollback();

                return ['ok' => false, 'message' => 'ไม่พบรายการชำระเงิน'];
            }
            if ($p['status'] !== 'refund_pending') {
                $this->db->transRollback();

                return ['ok' => false, 'message' => 'รายการนี้ไม่ได้อยู่ในสถานะรอคืนเงิน'];
            }

            $this->db->query(
                "UPDATE payments SET status = 'refunded', refunded_by_admin_id = ?, refunded_at = ?, refund_note = ? WHERE id = ?",
                [$adminId, $now, mb_substr(trim($note), 0, 255), $paymentId],
            );

            CommandOutbox::logEvent($this->db, (int) $p['socket_id'], $p['rental_id'] ? (int) $p['rental_id'] : null, 'payment_refunded', 'admin', [
                'payment_public_id' => $p['public_id'],
                'admin_id'          => $adminId,
                'note'              => $note,
            ]);

            $this->db->transCommit();

            return ['ok' => true];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /** เติมเงินสดหน้างานโดยผู้ประกอบการ (ใช้ได้ทุกโหมดรวมถึง production / ช่วงเน็ตลานหลุด) */
    public function cashTopup(
        int $socketId,
        int $baht,
        int $adminId,
        string $renterName = '',
        string $renterContact = '',
        string $note = '',
    ): array {
        if ($baht < 1 || $baht > 10000) {
            return ['ok' => false, 'message' => 'กรุณาระบุจำนวนเงินระหว่าง 1–10,000 บาท'];
        }

        $socket = $this->db->table('sockets')->where('id', $socketId)->get()->getRowArray();
        if ($socket === null) {
            return ['ok' => false, 'message' => 'ไม่พบจุดจ่ายไฟที่เลือก'];
        }
        if (in_array($socket['status'], ['maintenance', 'offline'], true)) {
            return ['ok' => false, 'message' => 'จุดจ่ายไฟนี้อยู่ในสถานะไม่พร้อมใช้งาน (' . $socket['status'] . ')'];
        }

        $amountSatang = $baht * 100;
        $priceSatang  = (int) $socket['price_per_kwh_satang'];
        $whPurchased  = intdiv($amountSatang * 1000, $priceSatang);
        if ($whPurchased <= 0) {
            return ['ok' => false, 'message' => 'ยอดเงินน้อยเกินไปสำหรับอัตราค่าไฟปัจจุบัน'];
        }

        $publicId = Ulid::generate();
        $now      = Utc::now();
        $meta     = [
            'cash_admin_id' => $adminId,
            'note'          => mb_substr(trim($note), 0, 200),
            'checkout_meta' => [
                'renter_name'    => mb_substr(trim($renterName), 0, 100) ?: null,
                'renter_contact' => mb_substr(trim($renterContact), 0, 100) ?: null,
            ],
        ];

        $this->db->query(
            "INSERT INTO payments (public_id, socket_id, amount_satang, price_per_kwh_satang, wh_purchased, status, provider, idempotency_key, expires_at, created_at, raw_payload)
             VALUES (?, ?, ?, ?, ?, 'pending', 'cash', ?, ?, ?, ?)",
            [
                $publicId,
                $socket['id'],
                $amountSatang,
                $priceSatang,
                $whPurchased,
                Ulid::generate(),
                Utc::plus(900),
                $now,
                json_encode($meta, JSON_UNESCAPED_UNICODE),
            ],
        );

        $apply = (new PaymentService($this->db, $this->cfg))->applyPaid(
            'cash',
            'cash-evt-' . Ulid::generate(),
            $publicId,
            $amountSatang,
            'cash-ref-' . $publicId,
            $meta,
        );

        if (($apply['result'] ?? '') !== 'applied') {
            return ['ok' => false, 'message' => 'เติมเงินไม่สำเร็จ: ' . ($apply['reason'] ?? $apply['result'] ?? 'unknown')];
        }

        if (! empty($apply['rental_id']) && ($meta['checkout_meta']['renter_name'] !== null || $meta['checkout_meta']['renter_contact'] !== null)) {
            $update = [];
            if ($meta['checkout_meta']['renter_name'] !== null) {
                $update['renter_name'] = $meta['checkout_meta']['renter_name'];
            }
            if ($meta['checkout_meta']['renter_contact'] !== null) {
                $update['renter_contact'] = $meta['checkout_meta']['renter_contact'];
            }
            if ($update !== []) {
                $this->db->table('rentals')->where('id', (int) $apply['rental_id'])->update($update);
            }
        }

        return [
            'ok'        => true,
            'wh'        => $whPurchased,
            'mode'      => $apply['mode'] ?? 'new',
            'rental_id' => $apply['rental_id'] ?? null,
        ];
    }
}
