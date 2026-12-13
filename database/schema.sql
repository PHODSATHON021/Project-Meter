-- Campsite Smart Power Prepaid: schema v3 (รวมส่วน Gateway API, Admin, Payment Gateway และระบบคืนเงินแล้ว)
-- ใช้ได้กับ MariaDB 10.4+ (XAMPP) และ MySQL 8.0
-- วิธีใช้: phpMyAdmin > สร้างฐานข้อมูลชื่อ campsite (utf8mb4_unicode_ci) > แท็บ Import > เลือกไฟล์นี้

SET NAMES utf8mb4;

CREATE TABLE admin_users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name  VARCHAR(100) NOT NULL,
  role          ENUM('owner','staff') NOT NULL DEFAULT 'staff',
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at DATETIME(3)  NULL,
  created_at    DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE gateways (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(32)  NOT NULL UNIQUE,
  name          VARCHAR(100) NOT NULL,
  api_key_hash  CHAR(64)     NOT NULL,
  fail_policy   ENUM('closed','cached') NOT NULL DEFAULT 'cached',
  last_seen_at  DATETIME(3)  NULL,
  created_at    DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_gateways_key (api_key_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sockets (
  id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  gateway_id            INT UNSIGNED NOT NULL,
  socket_code           VARCHAR(32)  NOT NULL UNIQUE,
  qr_token              VARCHAR(24)  NOT NULL UNIQUE,
  name                  VARCHAR(100) NOT NULL,
  ha_entity_energy      VARCHAR(128) NOT NULL UNIQUE,
  ha_entity_power       VARCHAR(128) NULL,
  ha_entity_switch      VARCHAR(128) NOT NULL UNIQUE,
  price_per_kwh_satang  INT UNSIGNED NOT NULL,
  max_power_w           INT UNSIGNED NOT NULL DEFAULT 3000,
  status                ENUM('available','reserved','in_use','offline','maintenance') NOT NULL DEFAULT 'available',
  relay_desired         ENUM('on','off') NOT NULL DEFAULT 'off',
  relay_actual          ENUM('on','off','unknown') NOT NULL DEFAULT 'unknown',
  last_reading_wh       BIGINT UNSIGNED NULL,
  last_power_w          INT UNSIGNED NULL,
  last_seen_at          DATETIME(3) NULL,
  created_at            DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at            DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  CONSTRAINT fk_sockets_gateway FOREIGN KEY (gateway_id) REFERENCES gateways(id),
  KEY idx_sockets_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE rentals (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  socket_id        BIGINT UNSIGNED NOT NULL,
  renter_name      VARCHAR(100) NULL,
  renter_contact   VARCHAR(100) NULL,
  status           ENUM('pending_activation','active','suspended','cutoff','expired','closed','failed') NOT NULL,
  start_wh         BIGINT UNSIGNED NULL,
  credited_wh      INT UNSIGNED NOT NULL DEFAULT 0,
  last_reading_wh  BIGINT UNSIGNED NULL,
  used_wh          INT UNSIGNED NOT NULL DEFAULT 0,
  last_reading_at  DATETIME(3) NULL,
  cutoff_reason    ENUM('quota','time','admin','anomaly','activation_failed') NULL,
  activated_at     DATETIME(3) NULL,
  expires_at       DATETIME(3) NULL,
  ended_at         DATETIME(3) NULL,
  version          INT UNSIGNED NOT NULL DEFAULT 0,
  created_at       DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at       DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  active_socket_id BIGINT UNSIGNED GENERATED ALWAYS AS
    (IF(status IN ('pending_activation','active','suspended'), socket_id, NULL)) STORED,
  UNIQUE KEY uq_one_open_rental_per_socket (active_socket_id),
  KEY idx_rentals_socket (socket_id, created_at),
  CONSTRAINT fk_rentals_socket FOREIGN KEY (socket_id) REFERENCES sockets(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE payments (
  id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id            CHAR(26)     NOT NULL UNIQUE,
  socket_id            BIGINT UNSIGNED NOT NULL,
  rental_id            BIGINT UNSIGNED NULL,
  amount_satang        INT UNSIGNED NOT NULL,
  price_per_kwh_satang INT UNSIGNED NOT NULL,
  wh_purchased         INT UNSIGNED NOT NULL,
  status               ENUM('pending','paid','failed','expired','refund_pending','refunded') NOT NULL DEFAULT 'pending',
  provider             VARCHAR(32)  NOT NULL,
  provider_checkout_id VARCHAR(100) NULL,
  provider_ref         VARCHAR(100) NULL UNIQUE,
  idempotency_key      VARCHAR(64)  NOT NULL UNIQUE,
  expires_at           DATETIME(3)  NOT NULL,
  paid_at              DATETIME(3)  NULL,
  refunded_by_admin_id INT UNSIGNED NULL,
  refunded_at          DATETIME(3)  NULL,
  refund_note          VARCHAR(255) NULL,
  raw_payload          JSON NULL,
  created_at           DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at           DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  KEY idx_payments_status_exp (status, expires_at),
  KEY idx_payments_checkout (provider, provider_checkout_id),
  CONSTRAINT fk_pay_socket FOREIGN KEY (socket_id) REFERENCES sockets(id),
  CONSTRAINT fk_pay_rental FOREIGN KEY (rental_id) REFERENCES rentals(id),
  CONSTRAINT fk_pay_refund_admin FOREIGN KEY (refunded_by_admin_id) REFERENCES admin_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE rental_credits (
  id                      BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rental_id               BIGINT UNSIGNED NOT NULL,
  payment_id              BIGINT UNSIGNED NULL UNIQUE,      -- NULL = หน่วยที่ยกยอดมา (carry_over)
  source                  ENUM('payment','carry_over') NOT NULL DEFAULT 'payment',
  carried_from_rental_id  BIGINT UNSIGNED NULL,
  wh                      INT UNSIGNED NOT NULL,
  created_at              DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  CONSTRAINT fk_rc_rental  FOREIGN KEY (rental_id)  REFERENCES rentals(id),
  CONSTRAINT fk_rc_payment FOREIGN KEY (payment_id) REFERENCES payments(id),
  CONSTRAINT fk_rc_carried_from FOREIGN KEY (carried_from_rental_id) REFERENCES rentals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE meter_readings (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  socket_id    BIGINT UNSIGNED NOT NULL,
  rental_id    BIGINT UNSIGNED NULL,
  event_id     CHAR(26) NOT NULL,
  reading_wh   BIGINT UNSIGNED NOT NULL,
  power_w      INT UNSIGNED NULL,
  measured_at  DATETIME(3) NOT NULL,
  received_at  DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_reading_event (socket_id, event_id),
  KEY idx_reading_time (socket_id, measured_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE socket_events (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  socket_id   BIGINT UNSIGNED NOT NULL,
  rental_id   BIGINT UNSIGNED NULL,
  type        VARCHAR(40) NOT NULL,
  source      ENUM('web','gateway','admin','system','provider') NOT NULL,
  detail      JSON NULL,
  created_at  DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  KEY idx_events_socket (socket_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE gateway_commands (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  command_id  CHAR(26) NOT NULL UNIQUE,
  gateway_id  INT UNSIGNED NOT NULL,
  socket_id   BIGINT UNSIGNED NOT NULL,
  rental_id   BIGINT UNSIGNED NULL,
  type        ENUM('relay_on','relay_off','set_quota') NOT NULL,
  payload     JSON NOT NULL,
  status      ENUM('pending','sent','acked','failed','expired') NOT NULL DEFAULT 'pending',
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  sent_at     DATETIME(3) NULL,
  expires_at  DATETIME(3) NOT NULL,
  acked_at    DATETIME(3) NULL,
  created_at  DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  KEY idx_cmd_pull (gateway_id, status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE webhook_events (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider      VARCHAR(32)  NOT NULL,
  event_id      VARCHAR(100) NOT NULL,
  payload       JSON NOT NULL,
  processed_at  DATETIME(3)  NULL,
  created_at    DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_webhook (provider, event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
