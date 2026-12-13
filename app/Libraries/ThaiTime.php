<?php

declare(strict_types=1);

namespace App\Libraries;

use DateTimeImmutable;
use DateTimeZone;

/**
 * แปลงเวลา UTC (DATETIME(3)) จากฐานข้อมูลเป็นเวลาประเทศไทย (+07:00) สำหรับแสดงผล
 */
final class ThaiTime
{
    public static function format(?string $utcDb, string $format = 'd/m/Y H:i:s'): string
    {
        if ($utcDb === null || trim($utcDb) === '') {
            return '-';
        }

        try {
            $dt = new DateTimeImmutable($utcDb, new DateTimeZone('UTC'));

            return $dt->setTimezone(new DateTimeZone('Asia/Bangkok'))->format($format);
        } catch (\Throwable) {
            return $utcDb;
        }
    }
}
