<?php

declare(strict_types=1);

namespace App\Services\PaymentGateway;

/**
 * สัญญามาตรฐานสำหรับผู้ให้บริการชำระเงิน PromptPay QR
 */
interface PaymentProviderInterface
{
    public function getName(): string;

    /**
     * สร้างรายการชำระเงิน PromptPay QR
     *
     * @return array{
     *   checkout_id: string|null,
     *   qr_image_url: string|null,
     *   qr_payload: string|null,
     *   expires_at: string|null,
     *   raw: array
     * }
     */
    public function createPromptPayCharge(array $payment, array $socket): array;

    /**
     * ตรวจสอบสถานะรายการชำระเงินจาก API ของผู้ให้บริการ (ใช้เป็น fallback เมื่อ webhook ยังไม่ถึง)
     *
     * @return array{
     *   status: 'pending'|'paid'|'failed'|'expired',
     *   paid_amount_satang: int,
     *   provider_ref: string|null,
     *   event_id: string,
     *   raw: array
     * }
     */
    public function queryChargeStatus(string $checkoutId): array;
}
