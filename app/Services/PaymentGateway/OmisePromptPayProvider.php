<?php

declare(strict_types=1);

namespace App\Services\PaymentGateway;

use App\Libraries\Utc;
use Config\Payment as PaymentConfig;

/**
 * เชื่อมต่อ Omise PromptPay QR (รองรับทั้ง Test Mode และ Live Mode)
 */
final class OmisePromptPayProvider implements PaymentProviderInterface
{
    private PaymentConfig $cfg;
    /** @var callable|null (string $method, string $url, array $headers, array $formParams): array{status:int, body:array} */
    private $httpClient;

    public function __construct(?PaymentConfig $cfg = null, ?callable $httpClient = null)
    {
        $this->cfg        = $cfg ?? config('Payment');
        $this->httpClient = $httpClient;
    }

    public function getName(): string
    {
        return 'omise';
    }

    public function createPromptPayCharge(array $payment, array $socket): array
    {
        if ($this->cfg->omiseSecretKey === '') {
            throw new \RuntimeException('ยังไม่ได้ตั้งค่า Payment.omiseSecretKey ใน .env');
        }

        $params = [
            'amount'     => (int) $payment['amount_satang'],
            'currency'   => 'THB',
            'source'     => ['type' => 'promptpay'],
            'expires_at' => Utc::iso($payment['expires_at']),
            'metadata'   => [
                'payment_public_id' => $payment['public_id'],
                'socket_code'       => $socket['socket_code'],
            ],
            'description' => sprintf('LoveTreeCamp %s (%d Wh)', $socket['socket_code'], (int) $payment['wh_purchased']),
        ];

        $res = $this->request('POST', rtrim($this->cfg->omiseApiBase, '/') . '/charges', $params);
        if ($res['status'] < 200 || $res['status'] >= 300 || empty($res['body']['id'])) {
            $msg = $res['body']['message'] ?? ('HTTP ' . $res['status']);

            throw new \RuntimeException('Omise create charge ล้มเหลว: ' . $msg);
        }

        $charge     = $res['body'];
        $qrImageUrl = $charge['source']['scannable_code']['image']['download_uri'] ?? null;

        return [
            'checkout_id'  => (string) $charge['id'],
            'qr_image_url' => is_string($qrImageUrl) ? $qrImageUrl : null,
            'qr_payload'   => null,
            'expires_at'   => isset($charge['expires_at']) && is_string($charge['expires_at']) ? $charge['expires_at'] : null,
            'raw'          => $charge,
        ];
    }

    public function queryChargeStatus(string $checkoutId): array
    {
        if ($this->cfg->omiseSecretKey === '') {
            throw new \RuntimeException('ยังไม่ได้ตั้งค่า Payment.omiseSecretKey');
        }

        $res = $this->request('GET', rtrim($this->cfg->omiseApiBase, '/') . '/charges/' . rawurlencode($checkoutId));
        if ($res['status'] < 200 || $res['status'] >= 300 || empty($res['body']['id'])) {
            throw new \RuntimeException('ไม่สามารถตรวจสอบสถานะ Omise charge ได้');
        }

        $charge = $res['body'];
        $status = 'pending';
        if (($charge['status'] ?? '') === 'successful' && ! empty($charge['paid'])) {
            $status = 'paid';
        } elseif (($charge['status'] ?? '') === 'expired') {
            $status = 'expired';
        } elseif (($charge['status'] ?? '') === 'failed') {
            $status = 'failed';
        }

        return [
            'status'             => $status,
            'paid_amount_satang' => (int) ($charge['amount'] ?? 0),
            'provider_ref'       => (string) $charge['id'],
            'event_id'           => 'omise-sync-' . $charge['id'] . '-' . $status,
            'raw'                => $charge,
        ];
    }

    private function request(string $method, string $url, array $formParams = []): array
    {
        $headers = [
            'Authorization' => 'Basic ' . base64_encode($this->cfg->omiseSecretKey . ':'),
            'Accept'        => 'application/json',
        ];
        if ($this->cfg->omiseApiVersion !== '') {
            $headers['Omise-Version'] = $this->cfg->omiseApiVersion;
        }

        if ($this->httpClient !== null) {
            return ($this->httpClient)($method, $url, $headers, $formParams);
        }

        $client  = \Config\Services::curlrequest(['timeout' => 12, 'http_errors' => false]);
        $options = ['headers' => $headers];
        if ($method === 'POST') {
            $options['form_params'] = $formParams;
        }

        $response = $client->request($method, $url, $options);
        $decoded  = json_decode((string) $response->getBody(), true);

        return [
            'status' => $response->getStatusCode(),
            'body'   => is_array($decoded) ? $decoded : [],
        ];
    }
}
