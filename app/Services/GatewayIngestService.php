<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\CommandOutbox;
use App\Libraries\InvalidGatewayItem;
use App\Libraries\Ulid;
use App\Libraries\Utc;
use CodeIgniter\Database\BaseConnection;
use Config\Gateway as GatewayConfig;

/**
 * ประมวลผล batch จาก gateway
 *
 * หลักการ:
 *  - รวม readings + events แล้วเรียงตาม event_id (ULID = เรียงตามเวลา) เพื่อให้ command_ack(relay_on)
 *    ถูกประมวลผลก่อน reading ของรอบเดียวกัน
 *  - 1 รายการ = 1 transaction; รายการที่ผิดถาวรถูกปฏิเสธ (rejected[]) ส่วนข้อผิดพลาดชั่วคราวโยนต่อให้ตอบ 5xx
 *  - ลำดับการล็อกต้องเป็น socket -> rental -> payment เสมอ (ตรงกับ PaymentService) เพื่อไม่ให้ deadlock
 */
final class GatewayIngestService
{
    private const OPEN = "'pending_activation','active','suspended'";

    private BaseConnection $db;
    private GatewayConfig $cfg;
    private array $gw = [];
    /** @var array<string,array> socket_code => แถว sockets ของ gateway นี้ (กัน gateway แตะ socket ของคนอื่น) */
    private array $sockets = [];

    public function __construct(?BaseConnection $db = null, ?GatewayConfig $cfg = null)
    {
        $this->db  = $db ?? db_connect();
        $this->cfg = $cfg ?? config('Gateway');
    }

    public function ingest(array $gw, array $body): array
    {
        $this->gw = $gw;
        foreach ($this->db->table('sockets')->where('gateway_id', $gw['id'])->get()->getResultArray() as $s) {
            $this->sockets[$s['socket_code']] = $s;
        }

        $items    = [];
        $rejected = [];
        foreach (['readings' => 'reading', 'events' => 'event'] as $key => $kind) {
            foreach ((array) ($body[$key] ?? []) as $d) {
                $id = is_array($d) ? ($d['event_id'] ?? null) : null;
                if (! is_string($id) || ! Ulid::isValid($id)) {
                    $rejected[] = ['event_id' => is_string($id) ? $id : null, 'reason' => 'invalid_event_id'];
                    continue;
                }
                $items[] = ['id' => $id, 'kind' => $kind, 'data' => $d];
            }
        }
        usort($items, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));

        $accepted = 0;
        foreach ($items as $it) {
            $this->db->transBegin();

            try {
                $it['kind'] === 'reading' ? $this->handleReading($it['data']) : $this->handleEvent($it['data']);
                $this->db->transCommit();
                $accepted++;
            } catch (InvalidGatewayItem $e) {
                $this->db->transRollback();
                $rejected[] = ['event_id' => $it['id'], 'reason' => $e->getMessage()];
            } catch (\Throwable $e) {
                $this->db->transRollback();

                throw $e;   // ข้อผิดพลาดชั่วคราว (deadlock, DB ล่ม) => ตอบ 5xx ให้ gateway ส่งใหม่
            }
        }

        $this->applyHeartbeat((array) ($body['heartbeat'] ?? []));

        return ['accepted' => $accepted, 'rejected' => $rejected, 'server_time' => Utc::iso(Utc::now())];
    }

    // ------------------------------------------------------------------ readings

    private function handleReading(array $d): void
    {
        $sock     = $this->socketOf($d);
        $wh       = $this->int($d['reading_wh'] ?? null, 'reading_wh');
        $power    = isset($d['power_w']) && is_numeric($d['power_w']) ? max(0, (int) round((float) $d['power_w'])) : null;
        $measured = $this->measuredAt($d);
        $rentalId = isset($d['rental_id']) ? (int) $d['rental_id'] : null;

        $this->db->query(
            'INSERT IGNORE INTO meter_readings (socket_id, rental_id, event_id, reading_wh, power_w, measured_at, received_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$sock['id'], $rentalId, $d['event_id'], $wh, $power, $measured, Utc::now()],
        );
        if ($this->db->affectedRows() === 0) {
            return;   // เคยรับแล้ว (idempotent)
        }

        $this->db->query(
            'UPDATE sockets SET last_reading_wh = ?, last_power_w = ?, last_seen_at = ?
             WHERE id = ? AND (last_seen_at IS NULL OR last_seen_at <= ?)',
            [$wh, $power, $measured, $sock['id'], $measured],
        );

        if ($rentalId === null) {
            return;
        }

        $sock   = $this->lockSocket((int) $sock['id']);
        $rental = $this->db->query('SELECT * FROM rentals WHERE id = ? AND socket_id = ? FOR UPDATE', [$rentalId, $sock['id']])->getRowArray();
        if ($rental === null || $rental['status'] !== 'active' || $rental['start_wh'] === null) {
            return;
        }
        if ($rental['last_reading_at'] !== null && $measured < $rental['last_reading_at']) {
            return;   // reading มาถึงสลับลำดับ ไม่ย้อนค่า
        }

        $used = $wh - (int) $rental['start_wh'];
        if ($used < -1) {
            $this->suspend($rental, $sock, 'anomaly', $wh);   // ค่ามิเตอร์ย้อนกลับ/รีเซ็ต

            return;
        }
        $used = max(0, $used);

        $this->db->query(
            'UPDATE rentals SET last_reading_wh = ?, used_wh = ?, last_reading_at = ?, version = version + 1 WHERE id = ?',
            [$wh, $used, $measured, $rental['id']],
        );

        if ($used >= (int) $rental['credited_wh']) {
            // ฝั่งเซิร์ฟเวอร์เห็นว่าหมดแล้ว (gateway ปกติจะตัดก่อนด้วย margin) => ปิดรอบ + สั่งตัดซ้ำเพื่อความปลอดภัย
            $this->finishRental($rental, $sock, 'cutoff', 'quota', $wh, $used, false);
            CommandOutbox::enqueue($this->db, (int) $this->gw['id'], (int) $sock['id'], (int) $rental['id'], 'relay_off', ['reason' => 'quota'], $this->cfg->commandTtlSec);
        }
    }

    // ------------------------------------------------------------------ events

    private function handleEvent(array $d): void
    {
        switch ($d['type'] ?? '') {
            case 'command_ack':
                $this->onCommandAck($d);
                break;
            case 'cutoff':
                $this->onCutoff($d);
                break;
            case 'meter_stale':
                $this->onMeterStale($d);
                break;
            default:
                throw new InvalidGatewayItem('unknown_event_type');
        }
    }

    private function onCommandAck(array $d): void
    {
        $cmdId = (string) ($d['command_id'] ?? '');
        $cmd   = $this->db->query('SELECT * FROM gateway_commands WHERE command_id = ? AND gateway_id = ? FOR UPDATE', [$cmdId, $this->gw['id']])->getRowArray();
        if ($cmd === null) {
            throw new InvalidGatewayItem('unknown_command');
        }
        if ($cmd['status'] === 'acked') {
            return;   // ack ซ้ำ
        }

        $sock   = $this->lockSocket((int) $cmd['socket_id']);
        $ok     = ($d['result'] ?? '') === 'ok';
        $relay  = in_array($d['relay_actual'] ?? null, ['on', 'off'], true) ? $d['relay_actual'] : null;
        $rental = $cmd['rental_id'] !== null
            ? $this->db->query('SELECT * FROM rentals WHERE id = ? FOR UPDATE', [$cmd['rental_id']])->getRowArray()
            : null;

        $this->db->query('UPDATE gateway_commands SET status = ?, acked_at = ? WHERE id = ?', [$ok ? 'acked' : 'failed', Utc::now(), $cmd['id']]);
        if ($relay !== null) {
            $this->db->query('UPDATE sockets SET relay_actual = ? WHERE id = ?', [$relay, $sock['id']]);
        }

        if ($cmd['type'] !== 'relay_on') {
            if ($cmd['type'] === 'relay_off' && ! $ok) {
                CommandOutbox::logEvent($this->db, (int) $sock['id'], $rental ? (int) $rental['id'] : null, 'relay_off_failed', 'gateway', [
                    'command_id' => $cmdId,
                    'error'      => $d['error'] ?? 'unknown',
                ]);
            }

            return;   // set_quota / relay_off: จบที่การบันทึก ack
        }

        if ($ok) {
            if ($rental !== null && $rental['status'] === 'pending_activation') {
                $start = $this->int($d['reading_wh'] ?? null, 'reading_wh');
                $this->db->query(
                    "UPDATE rentals SET status = 'active', start_wh = ?, last_reading_wh = ?, last_reading_at = ?, used_wh = 0,
                            activated_at = ?, version = version + 1 WHERE id = ?",
                    [$start, $start, $this->measuredAt($d), Utc::now(), $rental['id']],
                );
                $this->db->query("UPDATE sockets SET status = 'in_use', relay_desired = 'on', relay_actual = 'on' WHERE id = ?", [$sock['id']]);
                CommandOutbox::logEvent($this->db, (int) $sock['id'], (int) $rental['id'], 'rental_active', 'gateway', ['start_wh' => $start]);
            } elseif ($cmd['rental_id'] === null && $sock['status'] === 'maintenance') {
                // Admin ทดสอบเปิดรีเลย์ขณะปิดปรับปรุง: ไม่ต้องสั่งดับกลับอัตโนมัติ
                CommandOutbox::logEvent($this->db, (int) $sock['id'], null, 'admin_manual_relay_on_ack', 'gateway', ['command_id' => $cmdId]);
            } else {
                // เปิดไฟสำเร็จแต่รอบไม่อยู่ในสถานะรอเปิดแล้ว (เช่น timeout ไปก่อน) => สั่งดับเพื่อความปลอดภัย
                CommandOutbox::enqueue($this->db, (int) $this->gw['id'], (int) $sock['id'], null, 'relay_off', ['reason' => 'late_activation'], $this->cfg->commandTtlSec);
                CommandOutbox::logEvent($this->db, (int) $sock['id'], $rental ? (int) $rental['id'] : null, 'late_activation_ack', 'gateway');
            }

            return;
        }

        if ($rental !== null && $rental['status'] === 'pending_activation') {
            $this->failRental($rental, $sock, (string) ($d['error'] ?? 'activation_failed'));
        }
    }

    private function onCutoff(array $d): void
    {
        $sock   = $this->lockSocket((int) $this->socketOf($d)['id']);
        $reason = (string) ($d['reason'] ?? '');
        $rental = $this->db->query('SELECT * FROM rentals WHERE id = ? AND socket_id = ? FOR UPDATE', [(int) ($d['rental_id'] ?? 0), $sock['id']])->getRowArray();
        if ($rental === null) {
            throw new InvalidGatewayItem('unknown_rental');
        }

        // gateway ยืนยันแล้วว่ารีเลย์ดับ
        $this->db->query("UPDATE sockets SET relay_actual = 'off' WHERE id = ?", [$sock['id']]);

        if (! in_array($rental['status'], ['active', 'suspended'], true)) {
            return;   // ปิดรอบไปแล้ว (event ซ้ำหรือถูกปิดโดย admin/เซิร์ฟเวอร์)
        }

        $reading = isset($d['reading_wh']) ? $this->int($d['reading_wh'], 'reading_wh') : null;
        $used    = ($reading !== null && $rental['start_wh'] !== null) ? max(0, $reading - (int) $rental['start_wh']) : null;

        switch ($reason) {
            case 'quota':
                // ถ้ามีเหลือมากกว่า margin ปกติ = top-up เข้ามาก่อน cutoff event => finishRental จะยกยอดเข้ารอบใหม่
                $this->finishRental($rental, $sock, 'cutoff', 'quota', $reading, $used, true);
                break;
            case 'time':
                if ($rental['expires_at'] !== null && $rental['expires_at'] > Utc::plus(120)) {
                    $this->suspend($rental, $sock, 'anomaly', $reading);   // เวลาของ gateway ไม่ตรง (clock skew) => ให้ admin ตรวจ
                } else {
                    $this->finishRental($rental, $sock, 'expired', 'time', $reading, $used, true);
                }
                break;
            case 'anomaly':
                $this->suspend($rental, $sock, 'anomaly', $reading);
                break;
            case 'admin':
                CommandOutbox::logEvent($this->db, (int) $sock['id'], (int) $rental['id'], 'admin_cutoff_confirmed', 'gateway', [
                    'reading_wh' => $reading,
                ]);
                break;   // สถานะรอบถูกจัดการโดยฝั่ง admin แล้ว
            default:
                throw new InvalidGatewayItem('unknown_cutoff_reason');
        }
    }

    private function onMeterStale(array $d): void
    {
        $sock = $this->socketOf($d);
        CommandOutbox::logEvent($this->db, (int) $sock['id'], isset($d['rental_id']) ? (int) $d['rental_id'] : null, 'meter_stale', 'gateway', ['reading_wh' => $d['reading_wh'] ?? null]);

        if ($this->cfg->suspendOnStale && isset($d['rental_id'])) {
            $sock   = $this->lockSocket((int) $sock['id']);
            $rental = $this->db->query('SELECT * FROM rentals WHERE id = ? AND socket_id = ? FOR UPDATE', [(int) $d['rental_id'], $sock['id']])->getRowArray();
            if ($rental !== null && $rental['status'] === 'active') {
                $this->suspend($rental, $sock, 'anomaly', null);
            }
        }
    }

    // ------------------------------------------------------------------ rental transitions

    /** ปิดรอบ (cutoff/expired) แล้วคืน socket หรือยกยอดเข้ารอบใหม่ถ้า top-up ชนกัน */
    private function finishRental(array $rental, array $sock, string $status, string $reason, ?int $readingWh, ?int $usedWh, bool $relayConfirmedOff): void
    {
        $now = Utc::now();
        $this->db->query(
            "UPDATE rentals SET status = ?, cutoff_reason = ?, ended_at = ?, used_wh = COALESCE(?, used_wh),
                    last_reading_wh = COALESCE(?, last_reading_wh), last_reading_at = ?, version = version + 1 WHERE id = ?",
            [$status, $reason, $now, $usedWh, $readingWh, $now, $rental['id']],
        );

        $leftover = $usedWh !== null ? (int) $rental['credited_wh'] - $usedWh : 0;
        if ($reason === 'quota' && $leftover > $this->cfg->carryOverThresholdWh) {
            $this->carryOver($rental, $sock, $leftover);
        } else {
            $this->db->query("UPDATE sockets SET status = 'available', relay_desired = 'off' WHERE id = ?", [$sock['id']]);
        }
        if ($relayConfirmedOff) {
            $this->db->query("UPDATE sockets SET relay_actual = 'off' WHERE id = ?", [$sock['id']]);
        }

        CommandOutbox::logEvent($this->db, (int) $sock['id'], (int) $rental['id'], 'rental_' . $status, 'gateway', [
            'reason' => $reason, 'used_wh' => $usedWh, 'leftover_wh' => $leftover,
        ]);
    }

    /** top-up เข้ามาก่อนที่ cutoff จะถึงเซิร์ฟเวอร์: สร้างรอบใหม่จากหน่วยที่เหลือ ผู้เช่าไม่ต้องจ่ายซ้ำ */
    private function carryOver(array $old, array $sock, int $leftover): void
    {
        $now     = Utc::now();
        $expires = ($old['expires_at'] !== null && $old['expires_at'] > $now) ? $old['expires_at'] : Utc::plus($this->cfg->defaultRentalHours * 3600);

        $this->db->query(
            "INSERT INTO rentals (socket_id, renter_name, renter_contact, status, credited_wh, expires_at)
             VALUES (?, ?, ?, 'pending_activation', ?, ?)",
            [$sock['id'], $old['renter_name'], $old['renter_contact'], $leftover, $expires],
        );
        $newId = (int) $this->db->insertID();

        $this->db->query(
            "INSERT INTO rental_credits (rental_id, payment_id, source, carried_from_rental_id, wh, created_at)
             VALUES (?, NULL, 'carry_over', ?, ?, ?)",
            [$newId, $old['id'], $leftover, $now],
        );
        $this->db->query("UPDATE sockets SET status = 'reserved', relay_desired = 'on' WHERE id = ?", [$sock['id']]);
        CommandOutbox::enqueue($this->db, (int) $this->gw['id'], (int) $sock['id'], $newId, 'relay_on', [
            'credited_wh' => $leftover, 'expires_at' => Utc::iso($expires),
        ], $this->cfg->commandTtlSec);
        CommandOutbox::logEvent($this->db, (int) $sock['id'], $newId, 'carry_over', 'system', ['from_rental_id' => (int) $old['id'], 'wh' => $leftover]);
    }

    /** เปิดไฟรอบใหม่ไม่สำเร็จ: ปิดรอบเป็น failed, ตั้งเงินที่จ่ายมาเป็น refund_pending, คืน socket */
    private function failRental(array $rental, array $sock, string $error): void
    {
        $this->db->query(
            "UPDATE rentals SET status = 'failed', cutoff_reason = 'activation_failed', ended_at = ?, version = version + 1 WHERE id = ?",
            [Utc::now(), $rental['id']],
        );
        $this->db->query(
            "UPDATE payments p JOIN rental_credits rc ON rc.payment_id = p.id
             SET p.status = 'refund_pending' WHERE rc.rental_id = ? AND p.status = 'paid'",
            [$rental['id']],
        );
        $this->db->query("UPDATE sockets SET status = 'available', relay_desired = 'off' WHERE id = ?", [$sock['id']]);
        CommandOutbox::logEvent($this->db, (int) $sock['id'], (int) $rental['id'], 'activation_failed', 'gateway', ['error' => $error]);
    }

    /** พักรอบเพื่อให้ admin ตรวจ: สั่งรีเลย์ดับ (สถานะ suspended ยังจองตำแหน่ง socket ไว้) */
    private function suspend(array $rental, array $sock, string $reason, ?int $readingWh): void
    {
        $this->db->query(
            "UPDATE rentals SET status = 'suspended', cutoff_reason = ?, last_reading_wh = COALESCE(?, last_reading_wh), version = version + 1
             WHERE id = ? AND status = 'active'",
            [$reason, $readingWh, $rental['id']],
        );
        $this->db->query("UPDATE sockets SET relay_desired = 'off' WHERE id = ?", [$sock['id']]);
        CommandOutbox::enqueue($this->db, (int) $this->gw['id'], (int) $sock['id'], (int) $rental['id'], 'relay_off', ['reason' => $reason], $this->cfg->commandTtlSec);
        CommandOutbox::logEvent($this->db, (int) $sock['id'], (int) $rental['id'], 'rental_suspended', 'gateway', ['reason' => $reason]);
    }

    // ------------------------------------------------------------------ heartbeat

    private function applyHeartbeat(array $hb): void
    {
        $now = Utc::now();
        foreach ($hb as $code => $h) {
            if (! isset($this->sockets[$code]) || ! is_array($h)) {
                continue;
            }
            $relay       = in_array($h['relay'] ?? null, ['on', 'off'], true) ? $h['relay'] : 'unknown';
            $unavailable = ! empty($h['unavailable']) ? 1 : 0;

            $this->db->query(
                "UPDATE sockets SET
                    relay_actual = ?,
                    last_seen_at = IF(? = 1, last_seen_at, ?),
                    status = CASE WHEN ? = 1 AND status = 'available' THEN 'offline'
                                  WHEN ? = 0 AND status = 'offline'   THEN 'available'
                                  ELSE status END
                 WHERE id = ?",
                [$relay, $unavailable, $now, $unavailable, $unavailable, $this->sockets[$code]['id']],
            );
        }
    }

    // ------------------------------------------------------------------ helpers

    private function lockSocket(int $id): array
    {
        $row = $this->db->query('SELECT * FROM sockets WHERE id = ? FOR UPDATE', [$id])->getRowArray();
        if ($row === null) {
            throw new InvalidGatewayItem('unknown_socket');
        }

        return $row;
    }

    private function socketOf(array $d): array
    {
        $code = $d['socket_code'] ?? null;
        if (! is_string($code) || ! isset($this->sockets[$code])) {
            throw new InvalidGatewayItem('unknown_socket');
        }

        return $this->sockets[$code];
    }

    private function int(mixed $v, string $field): int
    {
        $i = filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($i === false) {
            throw new InvalidGatewayItem('invalid_' . $field);
        }

        return $i;
    }

    /** เวลาที่ gateway วัดค่า (ถ้าเป็นอนาคตเกิน 5 นาทีให้ใช้เวลาปัจจุบัน กัน last_reading_at ถูกดันไปข้างหน้า) */
    private function measuredAt(array $d): string
    {
        $t = Utc::parse($d['measured_at'] ?? null);
        if ($t === null) {
            throw new InvalidGatewayItem('invalid_measured_at');
        }

        return $t > Utc::plus(300) ? Utc::now() : $t;
    }
}
