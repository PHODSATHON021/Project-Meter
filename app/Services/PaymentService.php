<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\CommandOutbox;
use App\Libraries\Utc;
use CodeIgniter\Database\BaseConnection;
use Config\Gateway as GatewayConfig;

/**
 * Apply Payment: เรียกจาก webhook ของผู้ให้บริการชำระเงิน "หลังตรวจ signature แล้ว" เท่านั้น
 *
 * ความปลอดภัยของข้อมูล:
 *  - webhook_events (unique provider+event_id) กันประมวลผลซ้ำ
 *  - ล็อก socket ก่อน แล้วค่อย rental/payment (ลำดับเดียวกับ GatewayIngestService)
 *  - 1 payment ให้เครดิตได้ครั้งเดียว (rental_credits.payment_id UNIQUE)
 *  - เงินเข้าแต่ใช้ไม่ได้ (ยอดไม่ตรง/มาช้า/จุดปิด/รอบ suspended) => refund_pending ไม่เปิดไฟ
 */
final class PaymentService
{
    private BaseConnection $db;
    private GatewayConfig $cfg;

    public function __construct(?BaseConnection $db = null, ?GatewayConfig $cfg = null)
    {
        $this->db  = $db ?? db_connect();
        $this->cfg = $cfg ?? config('Gateway');
    }

    /**
     * @return array{result:string, rental_id?:int|null, mode?:string, reason?:string}
     *   result: applied | duplicate | duplicate_ref | unknown_payment | already_<status> | refund_pending
     */
    public function applyPaid(
        string $provider,
        string $webhookEventId,
        string $paymentPublicId,
        int $paidAmountSatang,
        ?string $providerRef,
        array $rawPayload,
    ): array {
        $db  = $this->db;
        $now = Utc::now();
        $db->transBegin();

        try {
            // 1) inbox: ซ้ำ = เคยรับแล้ว
            $db->query(
                'INSERT IGNORE INTO webhook_events (provider, event_id, payload, created_at) VALUES (?, ?, ?, ?)',
                [$provider, $webhookEventId, json_encode($rawPayload, JSON_UNESCAPED_UNICODE), $now],
            );
            if ($db->affectedRows() === 0) {
                $db->transRollback();

                return ['result' => 'duplicate'];
            }

            // 2) ล็อก socket ก่อน (ต้องรู้ socket_id จากการอ่านแบบไม่ล็อก) แล้วค่อยล็อก payment
            $peek = $db->query('SELECT socket_id FROM payments WHERE public_id = ?', [$paymentPublicId])->getRowArray();
            if ($peek === null) {
                $this->markProcessed($provider, $webhookEventId);
                $db->transCommit();
                log_message('error', 'payment webhook: unknown payment {id}', ['id' => $paymentPublicId]);

                return ['result' => 'unknown_payment'];
            }

            $sock = $db->query('SELECT * FROM sockets WHERE id = ? FOR UPDATE', [$peek['socket_id']])->getRowArray();
            $p    = $db->query('SELECT * FROM payments WHERE public_id = ? FOR UPDATE', [$paymentPublicId])->getRowArray();

            if (in_array($p['status'], ['paid', 'refund_pending', 'refunded'], true)) {
                $this->markProcessed($provider, $webhookEventId);
                $db->transCommit();

                return ['result' => 'already_' . $p['status'], 'rental_id' => $p['rental_id'] !== null ? (int) $p['rental_id'] : null];
            }

            // 3) ประเมินว่าใช้เงินก้อนนี้เปิดไฟได้หรือไม่
            $rental = $db->query(
                "SELECT * FROM rentals WHERE socket_id = ? AND status IN ('pending_activation','active','suspended') FOR UPDATE",
                [$sock['id']],
            )->getRowArray();

            $reason = null;
            if ($p['status'] !== 'pending') {
                $reason = 'late_payment';                       // เรา expire/ปิดรายการไปแล้ว แต่เงินเข้าจริง
            } elseif ($paidAmountSatang !== (int) $p['amount_satang']) {
                $reason = 'amount_mismatch';
            } elseif ($p['expires_at'] < Utc::plus(-$this->cfg->paymentGraceSec)) {
                $reason = 'expired_before_payment';
            } elseif (in_array($sock['status'], ['maintenance', 'offline'], true)) {
                $reason = 'socket_unavailable';
            } elseif ($rental !== null && $rental['status'] === 'suspended') {
                $reason = 'socket_suspended';
            }

            if ($reason !== null) {
                $db->query(
                    "UPDATE payments SET status = 'refund_pending', paid_at = ?, provider_ref = ?, raw_payload = ? WHERE id = ?",
                    [$now, $providerRef, json_encode(['webhook' => $rawPayload, 'refund_reason' => $reason], JSON_UNESCAPED_UNICODE), $p['id']],
                );
                CommandOutbox::logEvent($db, (int) $sock['id'], null, 'payment_refund_pending', 'provider', ['payment' => $paymentPublicId, 'reason' => $reason]);
                $this->markProcessed($provider, $webhookEventId);
                $db->transCommit();

                return ['result' => 'refund_pending', 'reason' => $reason];
            }

            // 4) ให้เครดิต
            $wh        = (int) $p['wh_purchased'];
            $gatewayId = (int) $sock['gateway_id'];
            $existingRaw = json_decode((string) ($p['raw_payload'] ?? ''), true);
            if (! is_array($existingRaw)) {
                $existingRaw = [];
            }
            $checkoutMeta  = is_array($existingRaw['checkout_meta'] ?? null) ? $existingRaw['checkout_meta'] : [];
            $renterName    = is_string($checkoutMeta['renter_name'] ?? null) && $checkoutMeta['renter_name'] !== '' ? $checkoutMeta['renter_name'] : null;
            $renterContact = is_string($checkoutMeta['renter_contact'] ?? null) && $checkoutMeta['renter_contact'] !== '' ? $checkoutMeta['renter_contact'] : null;

            if ($rental !== null) {                                 // top-up (รอบ active หรือกำลังรอเปิดไฟ)
                $total = (int) $rental['credited_wh'] + $wh;
                $db->query(
                    "INSERT INTO rental_credits (rental_id, payment_id, source, wh, created_at) VALUES (?, ?, 'payment', ?, ?)",
                    [$rental['id'], $p['id'], $wh, $now],
                );
                $db->query(
                    'UPDATE rentals SET credited_wh = ?, renter_name = COALESCE(renter_name, ?), renter_contact = COALESCE(renter_contact, ?), version = version + 1 WHERE id = ?',
                    [$total, $renterName, $renterContact, $rental['id']],
                );
                CommandOutbox::enqueue($db, $gatewayId, (int) $sock['id'], (int) $rental['id'], 'set_quota', [
                    'credited_wh' => $total, 'expires_at' => Utc::iso($rental['expires_at']),
                ], $this->cfg->commandTtlSec);

                $rentalId = (int) $rental['id'];
                $mode     = $rental['status'] === 'active' ? 'topup' : 'topup_pending';
            } else {                                                // รอบใหม่
                $expires = Utc::plus($this->cfg->defaultRentalHours * 3600);
                $db->query(
                    "INSERT INTO rentals (socket_id, renter_name, renter_contact, status, credited_wh, expires_at) VALUES (?, ?, ?, 'pending_activation', ?, ?)",
                    [$sock['id'], $renterName, $renterContact, $wh, $expires],
                );
                $rentalId = (int) $db->insertID();
                $db->query(
                    "INSERT INTO rental_credits (rental_id, payment_id, source, wh, created_at) VALUES (?, ?, 'payment', ?, ?)",
                    [$rentalId, $p['id'], $wh, $now],
                );
                $db->query("UPDATE sockets SET status = 'reserved', relay_desired = 'on' WHERE id = ?", [$sock['id']]);
                CommandOutbox::enqueue($db, $gatewayId, (int) $sock['id'], $rentalId, 'relay_on', [
                    'credited_wh' => $wh, 'expires_at' => Utc::iso($expires),
                ], $this->cfg->commandTtlSec);
                $mode = 'new';
            }

            $mergedPayload = $existingRaw;
            $mergedPayload['webhook'] = $rawPayload;

            $db->query(
                "UPDATE payments SET status = 'paid', paid_at = ?, rental_id = ?, provider_ref = ?, raw_payload = ? WHERE id = ?",
                [$now, $rentalId, $providerRef, json_encode($mergedPayload, JSON_UNESCAPED_UNICODE), $p['id']],
            );
            CommandOutbox::logEvent($db, (int) $sock['id'], $rentalId, 'payment_applied', 'provider', [
                'payment' => $paymentPublicId, 'wh' => $wh, 'mode' => $mode,
            ]);
            $this->markProcessed($provider, $webhookEventId);
            $db->transCommit();

            return ['result' => 'applied', 'rental_id' => $rentalId, 'mode' => $mode];
        } catch (\Throwable $e) {
            $db->transRollback();

            // provider_ref ซ้ำ = ใช้เลขอ้างอิง/สลิปเดิมซ้ำ (UNIQUE) => ไม่ให้เครดิต ให้ผู้เรียกบันทึกและแจ้ง admin
            if (str_contains($e->getMessage(), 'Duplicate entry') && str_contains($e->getMessage(), 'provider_ref')) {
                log_message('error', 'payment webhook: duplicate provider_ref {ref}', ['ref' => $providerRef]);

                return ['result' => 'duplicate_ref'];
            }

            throw $e;   // ข้อผิดพลาดชั่วคราว: ผู้เรียกตอบ 5xx ให้ผู้ให้บริการส่ง webhook ซ้ำ (inbox ถูก rollback แล้ว)
        }
    }

    private function markProcessed(string $provider, string $eventId): void
    {
        $this->db->query('UPDATE webhook_events SET processed_at = ? WHERE provider = ? AND event_id = ?', [Utc::now(), $provider, $eventId]);
    }
}
