<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Libraries\QrToken;
use CodeIgniter\Database\Migration;

/** เพิ่มคอลัมน์ qr_token แบบสุ่มในตาราง sockets สำหรับลิงก์ /p/{token} */
class SocketQrToken extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('qr_token', 'sockets')) {
            $this->db->query('ALTER TABLE sockets ADD COLUMN qr_token VARCHAR(24) NULL AFTER socket_code');
        }

        $rows = $this->db->query("SELECT id FROM sockets WHERE qr_token IS NULL OR qr_token = ''")->getResultArray();
        foreach ($rows as $row) {
            do {
                $token  = QrToken::generate();
                $exists = $this->db->query('SELECT 1 FROM sockets WHERE qr_token = ?', [$token])->getRowArray();
            } while ($exists !== null);

            $this->db->query('UPDATE sockets SET qr_token = ? WHERE id = ?', [$token, $row['id']]);
        }

        $this->db->query('ALTER TABLE sockets MODIFY COLUMN qr_token VARCHAR(24) NOT NULL');

        $indexes = $this->db->query("SHOW INDEX FROM sockets WHERE Key_name = 'uq_sockets_qr_token'")->getResultArray();
        if ($indexes === []) {
            $this->db->query('ALTER TABLE sockets ADD UNIQUE KEY uq_sockets_qr_token (qr_token)');
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('qr_token', 'sockets')) {
            $indexes = $this->db->query("SHOW INDEX FROM sockets WHERE Key_name = 'uq_sockets_qr_token'")->getResultArray();
            if ($indexes !== []) {
                $this->db->query('ALTER TABLE sockets DROP INDEX uq_sockets_qr_token');
            }
            $this->db->query('ALTER TABLE sockets DROP COLUMN qr_token');
        }
    }
}
