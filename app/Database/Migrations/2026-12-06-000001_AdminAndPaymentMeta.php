<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** เพิ่มตาราง admin_users และคอลัมน์ติดตาม checkout / การคืนเงินใน payments */
class AdminAndPaymentMeta extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('admin_users')) {
            $this->db->query("
                CREATE TABLE admin_users (
                    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    username      VARCHAR(50)  NOT NULL UNIQUE,
                    password_hash VARCHAR(255) NOT NULL,
                    display_name  VARCHAR(100) NOT NULL,
                    role          ENUM('owner','staff') NOT NULL DEFAULT 'staff',
                    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
                    last_login_at DATETIME(3)  NULL,
                    created_at    DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        if (! $this->db->fieldExists('provider_checkout_id', 'payments')) {
            $this->db->query('ALTER TABLE payments ADD COLUMN provider_checkout_id VARCHAR(100) NULL AFTER provider');
            $this->db->query('ALTER TABLE payments ADD KEY idx_payments_checkout (provider, provider_checkout_id)');
        }

        if (! $this->db->fieldExists('refunded_by_admin_id', 'payments')) {
            $this->db->query('
                ALTER TABLE payments
                    ADD COLUMN refunded_by_admin_id INT UNSIGNED NULL AFTER paid_at,
                    ADD COLUMN refunded_at          DATETIME(3) NULL AFTER refunded_by_admin_id,
                    ADD COLUMN refund_note          VARCHAR(255) NULL AFTER refunded_at,
                    ADD CONSTRAINT fk_pay_refund_admin FOREIGN KEY (refunded_by_admin_id) REFERENCES admin_users(id)
            ');
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('refunded_by_admin_id', 'payments')) {
            $this->db->query('ALTER TABLE payments DROP FOREIGN KEY fk_pay_refund_admin');
            $this->db->query('ALTER TABLE payments DROP COLUMN refund_note, DROP COLUMN refunded_at, DROP COLUMN refunded_by_admin_id');
        }

        if ($this->db->fieldExists('provider_checkout_id', 'payments')) {
            $this->db->query('ALTER TABLE payments DROP INDEX idx_payments_checkout');
            $this->db->query('ALTER TABLE payments DROP COLUMN provider_checkout_id');
        }

        if ($this->db->tableExists('admin_users')) {
            $this->db->query('DROP TABLE admin_users');
        }
    }
}
