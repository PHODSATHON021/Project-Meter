<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * ค่าตั้งของระบบ gateway (override ได้ใน .env เช่น Gateway.defaultRentalHours = 12)
 */
class Gateway extends BaseConfig
{
    // ส่งกลับให้ gateway ผ่าน /sync-state
    public int $lookaheadSec   = 5;
    public int $minMarginWh    = 5;
    public int $closedGraceSec = 120;
    public int $maxCacheAgeSec = 21600;

    // รอบเช่า / คำสั่ง
    public int $defaultRentalHours       = 24;
    public int $commandTtlSec            = 300;   // คำสั่งหมดอายุถ้า gateway ไม่มารับ
    public int $commandRedeliverAfterSec = 20;    // ส่งซ้ำคำสั่งที่ sent แล้วแต่ยังไม่ ack
    public int $commandMaxAttempts       = 5;

    // นโยบาย
    public int  $carryOverThresholdWh = 20;       // เหลือเกินค่านี้หลัง quota cutoff = top-up ชนกัน => ยกยอดเข้ารอบใหม่
    public bool $suspendOnStale       = false;    // true = meter_stale ทำให้ rental เป็น suspended
    public int  $paymentGraceSec      = 300;      // ยอมให้ webhook มาช้ากว่า expires_at ได้เท่านี้

    // ขีดจำกัด batch
    public int $maxReadingsPerBatch = 500;
    public int $maxEventsPerBatch   = 200;
}
