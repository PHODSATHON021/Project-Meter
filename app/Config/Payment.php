<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * ค่าตั้งระบบชำระเงินและ Webhook (override ได้ใน .env เช่น Payment.defaultProvider = "omise")
 */
class Payment extends BaseConfig
{
    /** ช่องทางเริ่มต้น: 'mock' | 'omise' | 'chillpay' | 'thunder' (production ห้ามใช้ mock) */
    public string $defaultProvider = 'mock';

    /** เปิดโหมดจำลองชำระเงิน (จะถูกปิดอัตโนมัติเมื่อ CI_ENVIRONMENT = production) */
    public bool $allowMock = true;

    /** Secret สำหรับตรวจ HMAC-SHA256 signature ของ Generic Webhook (header: X-Webhook-Signature: sha256=...) */
    public string $webhookSecret = 'dev-webhook-secret-change-in-production';

    /** อายุรายการรอชำระเงิน (วินาที) */
    public int $paymentExpiresSec = 900;

    /** ยอดเติมขั้นต่ำ/สูงสุด (บาท) */
    public int $minAmountBaht = 5;
    public int $maxAmountBaht = 2000;

    /** ปุ่มลัดจำนวนเงินบนหน้าเว็บผู้เช่า (บาท) */
    public array $presetAmountsBaht = [20, 50, 100, 200];

    // ------------------------------------------------------------------ Omise PromptPay
    public string $omisePublicKey     = 'pkey_test_69y0te3fwbg67x6fsh4';
    public string $omiseSecretKey     = 'skey_test_69y0te44kiv2ed77ven';
    public string $omiseApiVersion    = '2019-05-29';
    public string $omiseWebhookSecret = '';
    public string $omiseApiBase       = 'https://api.omise.co';

    // ------------------------------------------------------------------ ChillPay PromptPay
    public string $chillpayMerchantCode = '';
    public string $chillpayApiKey       = '';
    public string $chillpayMd5Secret    = '';
    public string $chillpayApiBase      = 'https://sandbox-appsrv2.chillpay.co';

    // ------------------------------------------------------------------ Thunder Slip Verification (thunder.in.th)
    public string $thunderApiKey          = '';
    public string $thunderPromptPayId     = '';
    public string $thunderReceiverAccount = '';
    public string $thunderReceiverName    = '';
    public string $thunderApiBase         = 'https://api.thunder.in.th';
    public bool   $thunderCheckDuplicate  = true;
}
