<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * สร้างรหัสสุ่มสำหรับลิงก์ QR ประจำจุด (เช่น /p/k7Qx2mP9)
 * ตัดอักขระที่สับสนง่าย (0, O, I, l, 1) ออก
 */
final class QrToken
{
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    public static function generate(int $length = 8): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }
}
