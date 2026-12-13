<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/** เขียนคำสั่ง/เหตุการณ์ลง DB (ต้องเรียกภายใน transaction ของผู้เรียกเสมอ) */
final class CommandOutbox
{
    public static function enqueue(
        BaseConnection $db,
        int $gatewayId,
        int $socketId,
        ?int $rentalId,
        string $type,
        array $payload,
        int $ttlSec,
    ): string {
        $commandId = Ulid::generate();
        $db->query(
            'INSERT INTO gateway_commands (command_id, gateway_id, socket_id, rental_id, type, payload, status, attempts, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, \'pending\', 0, ?, ?)',
            [$commandId, $gatewayId, $socketId, $rentalId, $type, json_encode($payload, JSON_UNESCAPED_UNICODE), Utc::plus($ttlSec), Utc::now()],
        );

        return $commandId;
    }

    public static function logEvent(BaseConnection $db, int $socketId, ?int $rentalId, string $type, string $source, array $detail = []): void
    {
        $db->query(
            'INSERT INTO socket_events (socket_id, rental_id, type, source, detail, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$socketId, $rentalId, $type, $source, json_encode($detail, JSON_UNESCAPED_UNICODE), Utc::now()],
        );
    }
}
