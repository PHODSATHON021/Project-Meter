<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** ส่วนต่างจาก schema v2 ที่โค้ดชุดนี้ต้องใช้ (รันหลังสร้างตารางตามเอกสาร v2 แล้ว) */
class GatewayApiV2 extends Migration
{
    public function up(): void
    {
        // เวลาที่ส่งคำสั่งล่าสุด ใช้ตัดสินใจส่งซ้ำ
        $this->db->query('ALTER TABLE gateway_commands ADD COLUMN sent_at DATETIME(3) NULL AFTER attempts');

        // เครดิตที่ยกยอดมาจากรอบเดิม (carry-over) ไม่มี payment
        $this->db->query('ALTER TABLE rental_credits MODIFY payment_id BIGINT UNSIGNED NULL');
        $this->db->query("ALTER TABLE rental_credits
            ADD COLUMN source ENUM('payment','carry_over') NOT NULL DEFAULT 'payment' AFTER payment_id,
            ADD COLUMN carried_from_rental_id BIGINT UNSIGNED NULL AFTER source,
            ADD CONSTRAINT fk_rc_carried_from FOREIGN KEY (carried_from_rental_id) REFERENCES rentals(id)");
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE rental_credits DROP FOREIGN KEY fk_rc_carried_from');
        $this->db->query('ALTER TABLE rental_credits DROP COLUMN carried_from_rental_id, DROP COLUMN source');
        $this->db->query('ALTER TABLE gateway_commands DROP COLUMN sent_at');
    }
}
