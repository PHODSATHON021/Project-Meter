<?php

declare(strict_types=1);

namespace App\Libraries;

/** เก็บ gateway ที่ผ่านการยืนยันตัวตนในรอบ request นี้ (ตั้งค่าโดย Filter GatewayAuth) */
final class GatewayContext
{
    private static ?array $gateway = null;

    public static function set(array $gateway): void
    {
        self::$gateway = $gateway;
    }

    public static function get(): array
    {
        if (self::$gateway === null) {
            throw new \LogicException('GatewayContext ว่าง: route นี้ต้องผ่าน filter gatewayAuth');
        }

        return self::$gateway;
    }
}
