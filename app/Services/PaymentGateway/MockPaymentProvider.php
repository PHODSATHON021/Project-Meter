<?php

declare(strict_types=1);

namespace App\Services\PaymentGateway;

/**
 * โหมดจำลองชำระเงินสำหรับการพัฒนาและทดสอบออฟไลน์
 */
final class MockPaymentProvider implements PaymentProviderInterface
{
    public function getName(): string
    {
        return 'mock';
    }

    public function createPromptPayCharge(array $payment, array $socket): array
    {
        return [
            'checkout_id'  => 'mock-chk-' . $payment['public_id'],
            'qr_image_url' => null,
            'qr_payload'   => null,
            'expires_at'   => $payment['expires_at'] ?? null,
            'raw'          => [
                'mock'        => true,
                'socket_code' => $socket['socket_code'],
            ],
        ];
    }

    public function queryChargeStatus(string $checkoutId): array
    {
        return [
            'status'             => 'pending',
            'paid_amount_satang' => 0,
            'provider_ref'       => null,
            'event_id'           => 'mock-sync-' . $checkoutId,
            'raw'                => ['mock' => true],
        ];
    }
}
