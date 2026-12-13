<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\PaymentGateway\ChillPayPromptPayProvider;
use App\Services\PaymentGateway\OmisePromptPayProvider;
use App\Services\PaymentService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * รับ Webhook จากผู้ให้บริการชำระเงิน
 *   POST /webhook/payment   (Generic HMAC-SHA256)
 *   POST /webhook/omise     (Omise charge.complete)
 *   POST /webhook/chillpay  (ChillPay background callback)
 */
class WebhookController extends BaseController
{
    public function payment(): ResponseInterface
    {
        $cfg     = config('Payment');
        $rawBody = (string) $this->request->getBody();
        $sig     = trim($this->request->getHeaderLine('X-Webhook-Signature'));

        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $cfg->webhookSecret);
        if ($sig === '' || ! hash_equals($expected, $sig)) {
            return $this->response->setStatusCode(401)->setJSON(['error' => 'invalid_signature']);
        }

        $data = json_decode($rawBody, true);
        if (! is_array($data)) {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'invalid_json']);
        }

        $eventId  = $data['event_id'] ?? null;
        $publicId = $data['payment_public_id'] ?? null;
        $amount   = filter_var($data['amount_satang'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $provider = is_string($data['provider'] ?? null) && $data['provider'] !== '' ? $data['provider'] : 'mock';
        $provRef  = is_string($data['provider_ref'] ?? null) && $data['provider_ref'] !== '' ? $data['provider_ref'] : null;

        if (! is_string($eventId) || $eventId === '' || ! is_string($publicId) || $publicId === '' || $amount === false) {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'invalid_payload']);
        }

        try {
            $result = (new PaymentService())->applyPaid(
                $provider,
                $eventId,
                $publicId,
                $amount,
                $provRef,
                $data,
            );
        } catch (\Throwable $e) {
            log_message('error', 'webhook payment: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['error' => 'server_error']);
        }

        return $this->response->setJSON($result);
    }

    public function omise(): ResponseInterface
    {
        $cfg     = config('Payment');
        $rawBody = (string) $this->request->getBody();

        if ($cfg->omiseWebhookSecret !== '') {
            $sig      = trim($this->request->getHeaderLine('Omise-Signature'));
            $expected = hash_hmac('sha256', $rawBody, $cfg->omiseWebhookSecret);
            if ($sig === '' || ! hash_equals($expected, $sig)) {
                return $this->response->setStatusCode(401)->setJSON(['error' => 'invalid_signature']);
            }
        }

        $event = json_decode($rawBody, true);
        if (! is_array($event)) {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'invalid_json']);
        }

        if (($event['key'] ?? '') !== 'charge.complete') {
            return $this->response->setJSON(['result' => 'ignored']);
        }

        $charge   = is_array($event['data'] ?? null) ? $event['data'] : [];
        $chargeId = is_string($charge['id'] ?? null) ? $charge['id'] : '';
        if ($chargeId === '') {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'missing_charge_id']);
        }

        // ยืนยันสถานะจริงกับ Omise API อีกชั้นเมื่อตั้งค่า secret key ไว้ (กันปลอม webhook)
        if ($cfg->omiseSecretKey !== '') {
            try {
                $verified = (new OmisePromptPayProvider($cfg))->queryChargeStatus($chargeId);
                if ($verified['status'] !== 'paid') {
                    return $this->response->setJSON(['result' => 'ignored', 'status' => $verified['status']]);
                }
                $charge = $verified['raw'];
            } catch (\Throwable $e) {
                log_message('error', 'omise verify charge: {message}', ['message' => $e->getMessage()]);

                return $this->response->setStatusCode(502)->setJSON(['error' => 'verification_failed']);
            }
        } elseif (($charge['status'] ?? '') !== 'successful' || empty($charge['paid'])) {
            return $this->response->setJSON(['result' => 'ignored']);
        }

        $publicId = $charge['metadata']['payment_public_id'] ?? null;
        if (! is_string($publicId) || $publicId === '') {
            $row      = db_connect()->table('payments')->select('public_id')->where('provider', 'omise')->where('provider_checkout_id', $chargeId)->get()->getRowArray();
            $publicId = $row['public_id'] ?? null;
        }
        if (! is_string($publicId) || $publicId === '') {
            return $this->response->setJSON(['result' => 'unknown_payment']);
        }

        $eventId = is_string($event['id'] ?? null) && $event['id'] !== '' ? $event['id'] : 'omise-evt-' . $chargeId;
        $amount  = (int) ($charge['amount'] ?? 0);

        try {
            $result = (new PaymentService())->applyPaid('omise', $eventId, $publicId, $amount, $chargeId, $event);
        } catch (\Throwable $e) {
            log_message('error', 'omise webhook: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['error' => 'server_error']);
        }

        return $this->response->setJSON($result);
    }

    public function chillpay(): ResponseInterface
    {
        $cfg  = config('Payment');
        $data = $this->request->getPost();
        if ($data === []) {
            $json = json_decode((string) $this->request->getBody(), true);
            $data = is_array($json) ? $json : [];
        }

        $provider = new ChillPayPromptPayProvider($cfg);
        if (! $provider->verifyCallbackChecksum($data)) {
            return $this->response->setStatusCode(401)->setJSON(['error' => 'invalid_checksum']);
        }

        $status = (string) ($data['PaymentStatus'] ?? '');
        if (! in_array($status, ['0', '1', 'complete', 'Complete'], true)) {
            return $this->response->setJSON(['result' => 'ignored', 'status' => $status]);
        }

        $txId    = (string) ($data['TransactionId'] ?? '');
        $orderNo = (string) ($data['OrderNo'] ?? '');
        $db      = db_connect();
        $row     = $db->table('payments')
            ->select('public_id')
            ->where('provider', 'chillpay')
            ->groupStart()
                ->where('provider_checkout_id', $txId)
                ->orLike('public_id', $orderNo, 'after')
            ->groupEnd()
            ->get()->getRowArray();

        if ($row === null) {
            return $this->response->setJSON(['result' => 'unknown_payment']);
        }

        $amountSatang = (int) round(((float) ($data['Amount'] ?? 0)) * 100);
        $eventId      = 'chillpay-' . $txId . '-' . $status;

        try {
            $result = (new PaymentService())->applyPaid('chillpay', $eventId, $row['public_id'], $amountSatang, $txId, $data);
        } catch (\Throwable $e) {
            log_message('error', 'chillpay webhook: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['error' => 'server_error']);
        }

        return $this->response->setJSON($result);
    }
}
