<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\GatewayContext;
use App\Libraries\Utc;
use App\Services\GatewayIngestService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * API สำหรับ gateway (Node-RED): ทุก route ต้องผ่าน filter gatewayAuth
 *   GET  /api/gateway/v1/sync-state
 *   GET  /api/gateway/v1/commands
 *   POST /api/gateway/v1/batch
 */
class GatewayController extends BaseController
{
    /** คืนทุก socket ของ gateway พร้อม rental ที่ active (gateway ใช้สร้างแผนที่ entity และ rebuild state) */
    public function syncState(): ResponseInterface
    {
        $gw  = GatewayContext::get();
        $cfg = config('Gateway');
        $db  = db_connect();

        $sockets = $db->table('sockets')->where('gateway_id', $gw['id'])->orderBy('id')->get()->getResultArray();

        $rentals = [];
        if ($sockets !== []) {
            $rows = $db->table('rentals')
                ->whereIn('socket_id', array_column($sockets, 'id'))
                ->where('status', 'active')
                ->where('start_wh IS NOT NULL', null, false)
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $rentals[(int) $r['socket_id']] = $r;
            }
        }

        $out = [];
        foreach ($sockets as $s) {
            $r      = $rentals[(int) $s['id']] ?? null;
            $out[]  = [
                'socket_code'   => $s['socket_code'],
                'entity_energy' => $s['ha_entity_energy'],
                'entity_power'  => $s['ha_entity_power'],
                'entity_switch' => $s['ha_entity_switch'],
                'max_power_w'   => (int) $s['max_power_w'],
                'rental'        => ($r !== null && $s['status'] !== 'maintenance') ? [
                    'rental_id'   => (int) $r['id'],
                    'status'      => $r['status'],
                    'start_wh'    => (int) $r['start_wh'],
                    'credited_wh' => (int) $r['credited_wh'],
                    'expires_at'  => Utc::iso($r['expires_at']),
                ] : null,
            ];
        }

        return $this->response->setJSON([
            'gateway' => [
                'fail_policy'     => $gw['fail_policy'],
                'lookahead_sec'   => $cfg->lookaheadSec,
                'min_margin_wh'   => $cfg->minMarginWh,
                'closed_grace_s'  => $cfg->closedGraceSec,
                'max_cache_age_s' => $cfg->maxCacheAgeSec,
            ],
            'sockets'     => $out,
            'server_time' => Utc::iso(Utc::now()),
        ]);
    }

    /**
     * ส่งคำสั่งที่ค้างอยู่ให้ gateway: pending หรือ sent ที่เกินเวลา redeliver และยังไม่เกินจำนวนครั้ง
     * gateway กันคำสั่งซ้ำด้วย command_id เอง จึงส่งซ้ำได้อย่างปลอดภัย
     */
    public function commands(): ResponseInterface
    {
        $gw    = GatewayContext::get();
        $cfg   = config('Gateway');
        $db    = db_connect();
        $limit = max(1, min(50, (int) ($this->request->getGet('limit') ?? 20)));
        $now   = Utc::now();

        $db->transBegin();

        try {
            $db->query(
                "UPDATE gateway_commands SET status = 'expired'
                 WHERE gateway_id = ? AND status IN ('pending', 'sent') AND expires_at < ?",
                [$gw['id'], $now],
            );

            // ไม่ JOIN เพื่อล็อกเฉพาะแถวคำสั่ง และใช้ SQL ที่ทำงานได้ทั้ง MySQL 8 และ MariaDB (XAMPP)
            $rows = $db->query(
                "SELECT id, command_id, socket_id, type, rental_id, payload
                 FROM gateway_commands
                 WHERE gateway_id = ?
                   AND (status = 'pending' OR (status = 'sent' AND sent_at < ? AND attempts < ?))
                 ORDER BY id
                 LIMIT ?
                 FOR UPDATE",
                [$gw['id'], Utc::plus(-$cfg->commandRedeliverAfterSec), $cfg->commandMaxAttempts, $limit],
            )->getResultArray();

            if ($rows !== []) {
                $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
                $in  = implode(',', array_fill(0, count($ids), '?'));
                $db->query(
                    "UPDATE gateway_commands SET status = 'sent', attempts = attempts + 1, sent_at = ? WHERE id IN ($in)",
                    array_merge([$now], $ids),
                );
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'gateway commands: ' . $e->getMessage());

            return $this->response->setStatusCode(500)->setJSON(['error' => 'server_error']);
        }

        $codes = array_column(
            $db->table('sockets')->select('id, socket_code')->where('gateway_id', $gw['id'])->get()->getResultArray(),
            'socket_code',
            'id',
        );

        return $this->response->setJSON(['commands' => array_map(static fn (array $r): array => [
            'command_id'  => $r['command_id'],
            'type'        => $r['type'],
            'socket_code' => $codes[$r['socket_id']] ?? null,
            'rental_id'   => $r['rental_id'] !== null ? (int) $r['rental_id'] : null,
            'payload'     => json_decode((string) $r['payload'], true) ?? [],
        ], $rows)]);
    }

    /**
     * รับ readings + events + heartbeat เป็นชุดเดียว
     * 2xx = gateway ลบรายการที่ส่งออกจากคิว (รวมรายการที่ถูกปฏิเสธถาวรใน rejected[])
     * 5xx = gateway เก็บไว้ส่งใหม่ (ทุกอย่าง idempotent ด้วย event_id)
     */
    public function batch(): ResponseInterface
    {
        $cfg = config('Gateway');

        try {
            $body = $this->request->getJSON(true);
        } catch (\Throwable) {
            $body = null;
        }
        if (! is_array($body)) {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'invalid_json']);
        }
        if (count((array) ($body['readings'] ?? [])) > $cfg->maxReadingsPerBatch
            || count((array) ($body['events'] ?? [])) > $cfg->maxEventsPerBatch) {
            return $this->response->setStatusCode(413)->setJSON(['error' => 'batch_too_large']);
        }

        try {
            $result = (new GatewayIngestService())->ingest(GatewayContext::get(), $body);
        } catch (\Throwable $e) {
            log_message('error', 'gateway batch: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['error' => 'server_error']);
        }

        return $this->response->setJSON($result);
    }
}
