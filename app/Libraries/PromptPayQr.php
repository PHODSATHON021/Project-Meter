<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * สร้าง EMVCo PromptPay QR Payload มาตรฐานธนาคารแห่งประเทศไทย (BOT)
 * รองรับเบอร์โทรศัพท์ 10 หลัก, เลขบัตรประชาชน/นิติบุคคล 13 หลัก และ e-Wallet 15 หลัก
 */
final class PromptPayQr
{
    public static function generate(string $target, ?float $amountBaht = null): string
    {
        $clean = preg_replace('/[^0-9]/', '', $target) ?? '';
        if (strlen($clean) === 10 && str_starts_with($clean, '0')) {
            $subTag = '01';
            $accVal = '0066' . substr($clean, 1);
        } elseif (strlen($clean) === 13) {
            $subTag = '02';
            $accVal = $clean;
        } elseif (strlen($clean) === 15) {
            $subTag = '03';
            $accVal = $clean;
        } else {
            throw new \InvalidArgumentException('รหัสพร้อมเพย์ต้องเป็นเบอร์โทร 10 หลัก, เลขบัตร/ผู้เสียภาษี 13 หลัก หรือ e-Wallet 15 หลัก');
        }

        $merchantInfo = self::tlv('00', 'A000000677010111') . self::tlv($subTag, $accVal);
        $isDynamic    = $amountBaht !== null && $amountBaht > 0;

        $payload = self::tlv('00', '01')
            . self::tlv('01', $isDynamic ? '12' : '11')
            . self::tlv('29', $merchantInfo)
            . self::tlv('53', '764');

        if ($isDynamic) {
            $payload .= self::tlv('54', number_format($amountBaht, 2, '.', ''));
        }

        $payload .= self::tlv('58', 'TH') . '6304';

        return $payload . self::crc16($payload);
    }

    private static function tlv(string $tag, string $value): string
    {
        return $tag . str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }

    private static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 0x8000) !== 0 ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
