<?php

declare(strict_types=1);

namespace App\Services\PaymentGateway;

use Config\Payment as PaymentConfig;

/**
 * โครงสร้าง Adapter สำหรับ ChillPay PromptPay QR (สร้าง QR และตรวจสอบ MD5 CheckSum)
 */
final class ChillPayPromptPayProvider implements PaymentProviderInterface
{
    private PaymentConfig $cfg;
    /** @var callable|null */
    private $httpClient;

    public function __construct(?PaymentConfig $cfg = null, ?callable $httpClient = null)
    {
        $this->cfg        = $cfg ?? config('Payment');
        $this->httpClient = $httpClient;
    }

    public function getName(): string
    {
        return 'chillpay';
    }

    public function createPromptPayCharge(array $payment, array $socket): array
    {
        if ($this->cfg->chillpayMerchantCode === '' || $this->cfg->chillpayApiKey === '' || $this->cfg->chillpayMd5Secret === '') {
            throw new \RuntimeException('ยังไม่ได้ตั้งค่าข้อมูลร้านค้า ChillPay ใน .env');
        }

        $amountBaht = number_format(((int) $payment['amount_satang']) / 100, 2, '.', '');
        $orderNo    = substr($payment['public_id'], 0, 20);
        $customerId = $socket['socket_code'];
        $currency   = '764'; // THB
        $channel    = 'billpayment_promptpay';
        $ipAddress  = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $custEmail  = '';
        $langCode   = 'TH';
        $routeNo    = '1';

        $checkSum = md5(
            $this->cfg->chillpayMerchantCode .
            $orderNo .
            $customerId .
            $amountBaht .
            '' . // PhoneNumber
            sprintf('Top-up %s', $socket['socket_code']) .
            $channel .
            $currency .
            $langCode .
            $routeNo .
            $ipAddress .
            $this->cfg->chillpayApiKey .
            $custEmail .
            urlencode($this->cfg->chillpayMd5Secret)
        );

        $payload = [
            'MerchantCode' => $this->cfg->chillpayMerchantCode,
            'OrderNo'      => $orderNo,
            'CustomerId'   => $customerId,
            'Amount'       => $amountBaht,
            'Description'  => sprintf('Top-up %s', $socket['socket_code']),
            'ChannelCode'  => $channel,
            'Currency'     => $currency,
            'LangCode'     => $langCode,
            'RouteNo'      => $routeNo,
            'IPAddress'    => $ipAddress,
            'ApiKey'       => $this->cfg->chillpayApiKey,
            'CustEmail'    => $custEmail,
            'CheckSum'     => $checkSum,
        ];

        $res = $this->request('POST', rtrim($this->cfg->chillpayApiBase, '/') . '/api/v2/Payment/', $payload);
        if ($res['status'] < 200 || $res['status'] >= 300 || empty($res['body']['TransactionId'])) {
            $msg = $res['body']['Message'] ?? ('HTTP ' . $res['status']);

            throw new \RuntimeException('ChillPay create payment ล้มเหลว: ' . $msg);
        }

        $body = $res['body'];

        return [
            'checkout_id'  => (string) $body['TransactionId'],
            'qr_image_url' => isset($body['QrImage']) && is_string($body['QrImage']) ? $body['QrImage'] : null,
            'qr_payload'   => isset($body['PaymentUrl']) && is_string($body['PaymentUrl']) ? $body['PaymentUrl'] : null,
            'expires_at'   => $payment['expires_at'] ?? null,
            'raw'          => $body,
        ];
    }

    public function queryChargeStatus(string $checkoutId): array
    {
        return [
            'status'             => 'pending',
            'paid_amount_satang' => 0,
            'provider_ref'       => $checkoutId,
            'event_id'           => 'chillpay-sync-' . $checkoutId,
            'raw'                => [],
        ];
    }

    /** ตรวจสอบ CheckSum ของ Background Callback จาก ChillPay */
    public function verifyCallbackChecksum(array $data): bool
    {
        if ($this->cfg->chillpayMd5Secret === '' || empty($data['CheckSum'])) {
            return false;
        }

        $concat =
            (string) ($data['TransactionId'] ?? '') .
            (string) ($data['Amount'] ?? '') .
            (string) ($data['OrderNo'] ?? '') .
            (string) ($data['CustomerId'] ?? '') .
            (string) ($data['BankCode'] ?? '') .
            (string) ($data['PaymentDate'] ?? '') .
            (string) ($data['PaymentStatus'] ?? '') .
            (string) ($data['BankRefCode'] ?? '') .
            (string) ($data['CurrentDate'] ?? '') .
            (string) ($data['CurrentTime'] ?? '') .
            (string) ($data['PaymentDescription'] ?? '') .
            (string) ($data['CreditCardToken'] ?? '') .
            (string) ($data['Currency'] ?? '') .
            (string) ($data['CustomerName'] ?? '') .
            urlencode($this->cfg->chillpayMd5Secret);

        return hash_equals(md5($concat), (string) $data['CheckSum']);
    }

    private function request(string $method, string $url, array $formParams): array
    {
        if ($this->httpClient !== null) {
            return ($this->httpClient)($method, $url, [], $formParams);
        }

        $client   = \Config\Services::curlrequest(['timeout' => 12, 'http_errors' => false]);
        $response = $client->request($method, $url, ['form_params' => $formParams]);
        $decoded  = json_decode((string) $response->getBody(), true);

        return [
            'status' => $response->getStatusCode(),
            'body'   => is_array($decoded) ? $decoded : [],
        ];
    }
}
