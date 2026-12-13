<?php

declare(strict_types=1);

namespace App\Services\PaymentGateway;

use App\Libraries\PromptPayQr;
use App\Libraries\Utc;
use Config\Payment as PaymentConfig;

/**
 * ช่องทางพร้อมเพย์ตรงเข้าบัญชีร้าน + ตรวจสอบสลิปผ่าน Thunder Solution API (thunder.in.th)
 */
final class ThunderSlipProvider implements PaymentProviderInterface
{
    private PaymentConfig $cfg;
    /** @var callable|null (string $url, array $headers, array $postFields): array{status:int, body:array} */
    private $httpClient;

    public function __construct(?PaymentConfig $cfg = null, ?callable $httpClient = null)
    {
        $this->cfg        = $cfg ?? config('Payment');
        $this->httpClient = $httpClient;
    }

    public function getName(): string
    {
        return 'thunder';
    }

    public function createPromptPayCharge(array $payment, array $socket): array
    {
        if (trim($this->cfg->thunderPromptPayId) === '') {
            throw new \RuntimeException('ยังไม่ได้ตั้งค่า Payment.thunderPromptPayId ใน .env');
        }

        $baht    = ((int) $payment['amount_satang']) / 100;
        $payload = PromptPayQr::generate($this->cfg->thunderPromptPayId, $baht);

        return [
            'checkout_id'  => 'thunder-' . $payment['public_id'],
            'qr_image_url' => null,
            'qr_payload'   => $payload,
            'expires_at'   => Utc::iso($payment['expires_at'] ?? null),
            'raw'          => [
                'promptpay_target' => $this->maskTarget($this->cfg->thunderPromptPayId),
                'socket_code'      => $socket['socket_code'],
            ],
        ];
    }

    public function queryChargeStatus(string $checkoutId): array
    {
        return [
            'status'             => 'pending',
            'paid_amount_satang' => 0,
            'provider_ref'       => null,
            'event_id'           => 'thunder-poll-' . $checkoutId,
            'raw'                => [],
        ];
    }

    /**
     * ส่งรูปภาพสลิปไปตรวจกับ Thunder API (/v1/verify) และตรวจความถูกต้องทั้งหมด
     *
     * @return array{
     *   trans_ref: string,
     *   paid_amount_satang: int,
     *   event_id: string,
     *   raw: array
     * }
     */
    public function verifySlipImage(string $filePath, string $mimeType, string $origName, array $payment): array
    {
        if (trim($this->cfg->thunderApiKey) === '') {
            throw new \RuntimeException('ยังไม่ได้ตั้งค่า Payment.thunderApiKey ใน .env');
        }
        if (! is_file($filePath)) {
            throw new \RuntimeException('ไม่พบไฟล์รูปสลิปที่อัปโหลด');
        }

        $url     = rtrim($this->cfg->thunderApiBase, '/') . '/v1/verify';
        $headers = [
            'Authorization: Bearer ' . trim($this->cfg->thunderApiKey),
            'Accept: application/json',
        ];
        $postFields = [
            'file'           => new \CURLFile($filePath, $mimeType, $origName),
            'checkDuplicate' => $this->cfg->thunderCheckDuplicate ? 'true' : 'false',
        ];

        $res = $this->postMultipart($url, $headers, $postFields);
        $raw = $res['body'];

        if ($res['status'] < 200 || $res['status'] >= 300 || (($raw['status'] ?? 0) !== 200) || empty($raw['data'])) {
            $msg = (string) ($raw['message'] ?? $raw['error']['message'] ?? ('HTTP ' . $res['status']));
            if (str_contains(strtolower($msg), 'duplicate')) {
                throw new \RuntimeException('สลิปนี้ถูกใช้งานไปแล้ว ไม่สามารถใช้ซ้ำได้');
            }

            throw new \RuntimeException('ตรวจสอบสลิปไม่ผ่าน: ' . $msg);
        }

        $slip     = is_array($raw['data']) ? $raw['data'] : [];
        $transRef = trim((string) ($slip['transRef'] ?? ''));
        if ($transRef === '') {
            throw new \RuntimeException('ไม่พบรหัสอ้างอิงธุรกรรม (transRef) ในสลิป');
        }

        $slipAmountBaht   = (float) ($slip['amount']['amount'] ?? $slip['amount']['local']['amount'] ?? 0);
        $paidAmountSatang = (int) round($slipAmountBaht * 100);
        $expectedSatang   = (int) $payment['amount_satang'];
        if ($paidAmountSatang !== $expectedSatang) {
            throw new \RuntimeException(sprintf(
                'ยอดเงินในสลิป (%.2f บาท) ไม่ตรงกับยอดที่สั่งชำระ (%.2f บาท)',
                $paidAmountSatang / 100,
                $expectedSatang / 100,
            ));
        }

        $this->assertSlipDateValid($slip['date'] ?? null, $payment);
        $this->assertReceiverMatches($slip['receiver'] ?? []);

        return [
            'trans_ref'          => $transRef,
            'paid_amount_satang' => $paidAmountSatang,
            'event_id'           => 'thunder-' . $transRef,
            'raw'                => $raw,
        ];
    }

    private function assertSlipDateValid(mixed $slipDate, array $payment): void
    {
        if (! is_string($slipDate) || $slipDate === '') {
            return;
        }

        $parsed = Utc::parse($slipDate);
        if ($parsed === null) {
            return;
        }

        // คำนวณเวลาสร้างบิลเป็น UTC จาก expires_at - paymentExpiresSec (ไม่พึ่ง created_at ที่อาจเป็นเวลาท้องถิ่นของ MySQL)
        $expiresAt = (string) ($payment['expires_at'] ?? '');
        $createdTs = $expiresAt !== ''
            ? (strtotime($expiresAt . ' UTC') ?: 0) - $this->cfg->paymentExpiresSec
            : (strtotime((string) ($payment['created_at'] ?? '') . ' UTC') ?: 0);

        $slipTs = strtotime($parsed . ' UTC');
        if ($createdTs > 0 && $slipTs !== false && $slipTs < ($createdTs - 180)) {
            throw new \RuntimeException('สลิปนี้เป็นรายการโอนเก่าก่อนเวลาสร้างบิล กรุณาใช้สลิปที่โอนใหม่');
        }
    }

    private function assertReceiverMatches(array $receiver): void
    {
        $expectedAcc = preg_replace('/[^0-9]/', '', $this->cfg->thunderReceiverAccount) ?? '';
        if ($expectedAcc !== '') {
            $candidates = [
                (string) ($receiver['account']['bank']['account'] ?? ''),
                (string) ($receiver['account']['proxy']['account'] ?? ''),
            ];
            $matched = false;
            foreach ($candidates as $cand) {
                if ($this->maskedAccountMatches($cand, $expectedAcc)) {
                    $matched = true;
                    break;
                }
            }
            if (! $matched) {
                throw new \RuntimeException('บัญชีผู้รับในสลิปไม่ตรงกับบัญชีของลานกางเต็นท์');
            }
        }

        $expectedName = trim($this->cfg->thunderReceiverName);
        if ($expectedName !== '') {
            $nameTh = (string) ($receiver['account']['name']['th'] ?? '');
            $nameEn = (string) ($receiver['account']['name']['en'] ?? '');
            if (! str_contains(mb_strtolower($nameTh), mb_strtolower($expectedName))
                && ! str_contains(mb_strtolower($nameEn), mb_strtolower($expectedName))) {
                throw new \RuntimeException('ชื่อผู้รับในสลิปไม่ตรงกับบัญชีของลานกางเต็นท์');
            }
        }
    }

    /** เทียบเลขบัญชีที่อาจถูกบังด้วย x เช่น xxx-x-x6789-0 กับเลขจริง 1234567890 */
    private function maskedAccountMatches(string $masked, string $expectedDigits): bool
    {
        $norm = strtolower(preg_replace('/[^0-9xX]/', '', $masked) ?? '');
        if ($norm === '' || ! preg_match('/[0-9]/', $norm)) {
            return false;
        }

        $pattern = '/^' . str_replace('x', '\d', preg_quote($norm, '/')) . '$/';
        if (preg_match($pattern, $expectedDigits) === 1) {
            return true;
        }

        $plainDigits = preg_replace('/[^0-9]/', '', $norm) ?? '';

        return strlen($plainDigits) >= 4 && str_contains($expectedDigits, $plainDigits);
    }

    private function maskTarget(string $target): string
    {
        $len = strlen($target);

        return $len > 4 ? str_repeat('*', $len - 4) . substr($target, -4) : $target;
    }

    private function postMultipart(string $url, array $headers, array $postFields): array
    {
        if ($this->httpClient !== null) {
            return ($this->httpClient)($url, $headers, $postFields);
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException('ไม่สามารถเริ่มต้น cURL ได้');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
        ]);

        $body   = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err    = curl_error($ch);

        if ($body === false) {
            throw new \RuntimeException('เชื่อมต่อ Thunder API ไม่สำเร็จ: ' . $err);
        }

        $decoded = json_decode((string) $body, true);

        return [
            'status' => $status,
            'body'   => is_array($decoded) ? $decoded : ['message' => substr((string) $body, 0, 200)],
        ];
    }
}
