<?php

declare(strict_types=1);

namespace App\Libraries;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * ทุกเวลาใน DB เป็น UTC รูปแบบ 'Y-m-d H:i:s.v' (DATETIME(3))
 * และเราส่งเวลาเข้า SQL เองเสมอ ไม่พึ่ง time zone ของ MySQL session
 */
final class Utc
{
    public static function now(): string
    {
        return self::fmt(new DateTimeImmutable('now', new DateTimeZone('UTC')));
    }

    public static function plus(int $seconds): string
    {
        return self::fmt((new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify(sprintf('%+d seconds', $seconds)));
    }

    public static function fmt(DateTimeInterface $d): string
    {
        return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    /** ISO-8601 (ต้องมี time zone เช่น ...Z) => สตริง UTC สำหรับ DB, null ถ้าไม่ถูกต้อง */
    public static function parse(mixed $iso): ?string
    {
        if (! is_string($iso) || ! preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $iso)) {
            return null;
        }

        try {
            return self::fmt(new DateTimeImmutable($iso));
        } catch (\Throwable) {
            return null;
        }
    }

    /** สตริง UTC จาก DB => ISO-8601 ลงท้าย Z */
    public static function iso(?string $db): ?string
    {
        if ($db === null || $db === '') {
            return null;
        }

        return (new DateTimeImmutable($db, new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }
}
