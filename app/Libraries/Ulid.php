<?php

declare(strict_types=1);

namespace App\Libraries;

final class Ulid
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function generate(): string
    {
        $ms   = (int) floor(microtime(true) * 1000);
        $time = '';
        for ($i = 0; $i < 10; $i++) {
            $time = self::ALPHABET[$ms % 32] . $time;
            $ms   = intdiv($ms, 32);
        }
        $bytes = random_bytes(16);
        $rand  = '';
        for ($i = 0; $i < 16; $i++) {
            $rand .= self::ALPHABET[ord($bytes[$i]) % 32];   // 256 หาร 32 ลงตัว จึงไม่เอนเอียง
        }

        return $time . $rand;
    }

    public static function isValid(string $s): bool
    {
        return (bool) preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $s);
    }
}
