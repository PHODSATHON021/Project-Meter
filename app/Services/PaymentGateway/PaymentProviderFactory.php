<?php

declare(strict_types=1);

namespace App\Services\PaymentGateway;

use Config\Payment as PaymentConfig;

final class PaymentProviderFactory
{
    public static function make(?string $name = null, ?PaymentConfig $cfg = null): PaymentProviderInterface
    {
        $cfg      = $cfg ?? config('Payment');
        $provider = strtolower(trim($name ?? $cfg->defaultProvider));

        if ($provider === 'mock') {
            if (ENVIRONMENT === 'production' || ! $cfg->allowMock) {
                throw new \RuntimeException('ไม่อนุญาตให้ใช้โหมดชำระเงินจำลองในโหมด production');
            }

            return new MockPaymentProvider();
        }

        return match ($provider) {
            'omise'    => new OmisePromptPayProvider($cfg),
            'chillpay' => new ChillPayPromptPayProvider($cfg),
            'thunder'  => new ThunderSlipProvider($cfg),
            default    => throw new \InvalidArgumentException("ไม่รองรับช่องทางชำระเงิน {$provider}"),
        };
    }
}
