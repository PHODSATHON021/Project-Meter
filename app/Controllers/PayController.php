<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Ulid;
use App\Libraries\Utc;
use App\Services\PaymentGateway\PaymentProviderFactory;
use App\Services\PaymentGateway\ThunderSlipProvider;
use App\Services\PaymentService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * หน้าเว็บผู้เช่า: เลือกจุดจ่ายไฟ ดูสถานะการใช้ไฟแบบเรียลไทม์ และสร้างรายการเติมเงิน
 */
class PayController extends BaseController
{
    public function index(): string
    {
        $db      = db_connect();
        $sockets = $db->table('sockets')->orderBy('socket_code')->get()->getResultArray();
        $rentals = [];
        if ($sockets !== []) {
            $rows = $db->table('rentals')
                ->whereIn('socket_id', array_column($sockets, 'id'))
                ->whereIn('status', ['pending_activation', 'active', 'suspended'])
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $rentals[(int) $r['socket_id']] = $r;
            }
        }

        return view('pay/index', [
            'sockets' => $sockets,
            'rentals' => $rentals,
        ]);
    }

    public function show(string $socketCode): string
    {
        $db     = db_connect();
        $socket = $db->table('sockets')->where('socket_code', $socketCode)->get()->getRowArray();
        if ($socket === null) {
            throw PageNotFoundException::forPageNotFound("ไม่พบจุดจ่ายไฟ {$socketCode}");
        }

        return $this->renderSocketPage($db, $socket);
    }

    /** เข้าหน้าจุดจ่ายไฟผ่านรหัสสุ่มบน QR Code (/p/{token}) */
    public function byToken(string $token): string
    {
        $db     = db_connect();
        $socket = $db->table('sockets')->where('qr_token', $token)->get()->getRowArray();
        if ($socket === null) {
            throw PageNotFoundException::forPageNotFound('ไม่พบจุดจ่ายไฟสำหรับ QR Code นี้');
        }

        return $this->renderSocketPage($db, $socket);
    }

    private function renderSocketPage($db, array $socket): string
    {
        $cfg          = config('Payment');
        $rental       = $this->openRental($db, (int) $socket['id']);
        $mockEnabled  = ENVIRONMENT !== 'production' && $cfg->allowMock;
        $omiseReady   = $cfg->omiseSecretKey !== '';
        $thunderReady = trim($cfg->thunderApiKey) !== '' && trim($cfg->thunderPromptPayId) !== '';

        return view('pay/show', [
            'socket'       => $socket,
            'rental'       => $rental,
            'cfg'          => $cfg,
            'mockEnabled'  => $mockEnabled,
            'omiseReady'   => $omiseReady,
            'thunderReady' => $thunderReady,
        ]);
    }

    public function status(string $socketCode): ResponseInterface
    {
        $db     = db_connect();
        $socket = $db->table('sockets')->where('socket_code', $socketCode)->get()->getRowArray();
        if ($socket === null) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'socket_not_found']);
        }

        $rental    = $this->openRental($db, (int) $socket['id']);
        $paymentId = $this->request->getGet('payment');
        $payment   = null;
        if (is_string($paymentId) && $paymentId !== '') {
            $p = $db->table('payments')
                ->select('public_id, status, provider, provider_checkout_id, amount_satang, wh_purchased, expires_at, paid_at, raw_payload')
                ->where('public_id', $paymentId)
                ->where('socket_id', $socket['id'])
                ->get()->getRowArray();
            if ($p !== null) {
                $raw     = json_decode((string) ($p['raw_payload'] ?? ''), true);
                $payment = [
                    'public_id'     => $p['public_id'],
                    'status'        => $p['status'],
                    'provider'      => $p['provider'],
                    'amount_satang' => (int) $p['amount_satang'],
                    'wh_purchased'  => (int) $p['wh_purchased'],
                    'qr_image_url'  => is_array($raw) ? ($raw['qr_image_url'] ?? null) : null,
                    'qr_payload'    => is_array($raw) ? ($raw['qr_payload'] ?? null) : null,
                    'expires_at'    => Utc::iso($p['expires_at']),
                    'paid_at'       => Utc::iso($p['paid_at']),
                ];
            }
        }

        $recentPayments = [];
        if ($rental !== null) {
            $rows = $db->table('payments')
                ->select('public_id, amount_satang, wh_purchased, provider, status, paid_at')
                ->where('rental_id', $rental['id'])
                ->where('status', 'paid')
                ->orderBy('id', 'DESC')
                ->limit(10)
                ->get()->getResultArray();
            foreach ($rows as $row) {
                $recentPayments[] = [
                    'public_id'     => $row['public_id'],
                    'amount_baht'   => ((int) $row['amount_satang']) / 100,
                    'wh_purchased'  => (int) $row['wh_purchased'],
                    'provider'      => $row['provider'],
                    'paid_at'       => Utc::iso($row['paid_at']),
                ];
            }
        }

        return $this->response->setJSON([
            'socket' => [
                'socket_code'  => $socket['socket_code'],
                'name'         => $socket['name'],
                'status'       => $socket['status'],
                'relay_actual' => $socket['relay_actual'],
                'last_power_w' => $socket['last_power_w'] !== null ? (int) $socket['last_power_w'] : null,
                'last_seen_at' => Utc::iso($socket['last_seen_at']),
            ],
            'rental' => $rental !== null ? [
                'rental_id'    => (int) $rental['id'],
                'status'       => $rental['status'],
                'renter_name'  => $rental['renter_name'],
                'credited_wh'  => (int) $rental['credited_wh'],
                'used_wh'      => (int) $rental['used_wh'],
                'remaining_wh' => max(0, (int) $rental['credited_wh'] - (int) $rental['used_wh']),
                'expires_at'   => Utc::iso($rental['expires_at']),
            ] : null,
            'payment'         => $payment,
            'recent_payments' => $recentPayments,
            'server_time'     => Utc::iso(Utc::now()),
        ]);
    }

    public function checkout(string $socketCode): ResponseInterface
    {
        if (! Services::throttler()->check('checkout-' . md5($this->request->getIPAddress()), 20, MINUTE)) {
            return $this->response->setStatusCode(429)->setJSON([
                'error'   => 'too_many_requests',
                'message' => 'สร้างรายการถี่เกินไป กรุณารอสักครู่',
            ]);
        }

        $cfg  = config('Payment');
        $db   = db_connect();
        $body = $this->request->getJSON(true);
        if (! is_array($body)) {
            $body = $this->request->getPost();
        }

        $baht = filter_var($body['amount_baht'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $cfg->minAmountBaht, 'max_range' => $cfg->maxAmountBaht],
        ]);
        if ($baht === false) {
            return $this->response->setStatusCode(422)->setJSON([
                'error'   => 'invalid_amount',
                'message' => "กรุณาระบุจำนวนเงินระหว่าง {$cfg->minAmountBaht}–{$cfg->maxAmountBaht} บาท",
            ]);
        }

        $socket = $db->table('sockets')->where('socket_code', $socketCode)->get()->getRowArray();
        if ($socket === null) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'socket_not_found']);
        }
        if (in_array($socket['status'], ['maintenance', 'offline'], true)) {
            return $this->response->setStatusCode(409)->setJSON([
                'error'   => 'socket_unavailable',
                'message' => 'จุดจ่ายไฟนี้ไม่พร้อมใช้งานในขณะนี้',
            ]);
        }

        $rental = $this->openRental($db, (int) $socket['id']);
        if ($rental !== null && $rental['status'] === 'suspended') {
            return $this->response->setStatusCode(409)->setJSON([
                'error'   => 'socket_suspended',
                'message' => 'จุดจ่ายไฟนี้ถูกพักชั่วคราว กรุณาติดต่อผู้ดูแล',
            ]);
        }

        $amountSatang = $baht * 100;
        $priceSatang  = (int) $socket['price_per_kwh_satang'];
        $whPurchased  = intdiv($amountSatang * 1000, $priceSatang);   // ปัดลงให้ร้าน
        if ($whPurchased <= 0) {
            return $this->response->setStatusCode(422)->setJSON([
                'error'   => 'amount_too_small',
                'message' => 'จำนวนเงินน้อยเกินไปสำหรับราคาไฟปัจจุบัน',
            ]);
        }

        $requestedProvider = is_string($body['provider'] ?? null) ? strtolower(trim($body['provider'])) : $cfg->defaultProvider;
        if (! in_array($requestedProvider, ['mock', 'omise', 'chillpay', 'thunder'], true)) {
            $requestedProvider = $cfg->defaultProvider;
        }
        if ($requestedProvider === 'mock' && (ENVIRONMENT === 'production' || ! $cfg->allowMock)) {
            $requestedProvider = $cfg->defaultProvider !== 'mock' ? $cfg->defaultProvider : 'omise';
        }
        if ($requestedProvider === 'omise' && $baht < 20) {
            return $this->response->setStatusCode(422)->setJSON([
                'error'   => 'amount_below_omise_min',
                'message' => 'ช่องทาง Omise PromptPay กำหนดยอดชำระขั้นต่ำ 20 บาท',
            ]);
        }

        $renterName    = mb_substr(trim((string) ($body['renter_name'] ?? '')), 0, 100);
        $renterContact = mb_substr(trim((string) ($body['renter_contact'] ?? '')), 0, 100);

        $publicId  = Ulid::generate();
        $now       = Utc::now();
        $expiresAt = Utc::plus($cfg->paymentExpiresSec);

        $rawPayload = [
            'checkout_meta' => [
                'renter_name'    => $renterName !== '' ? $renterName : null,
                'renter_contact' => $renterContact !== '' ? $renterContact : null,
            ],
        ];

        $db->query(
            "INSERT INTO payments (public_id, socket_id, amount_satang, price_per_kwh_satang, wh_purchased, status, provider, idempotency_key, expires_at, created_at, raw_payload)
             VALUES (?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?)",
            [
                $publicId,
                $socket['id'],
                $amountSatang,
                $priceSatang,
                $whPurchased,
                $requestedProvider,
                Ulid::generate(),
                $expiresAt,
                $now,
                json_encode($rawPayload, JSON_UNESCAPED_UNICODE),
            ],
        );
        $paymentRowId = (int) $db->insertID();

        try {
            $providerAdapter = PaymentProviderFactory::make($requestedProvider, $cfg);
            $charge          = $providerAdapter->createPromptPayCharge([
                'public_id'     => $publicId,
                'amount_satang' => $amountSatang,
                'wh_purchased'  => $whPurchased,
                'expires_at'    => $expiresAt,
            ], $socket);
        } catch (\Throwable $e) {
            $db->query("UPDATE payments SET status = 'failed' WHERE id = ?", [$paymentRowId]);
            log_message('error', 'checkout provider {p}: {msg}', ['p' => $requestedProvider, 'msg' => $e->getMessage()]);

            return $this->response->setStatusCode(502)->setJSON([
                'error'   => 'provider_error',
                'message' => $e->getMessage(),
            ]);
        }

        $rawPayload['qr_image_url'] = $charge['qr_image_url'];
        $rawPayload['qr_payload']   = $charge['qr_payload'];
        $rawPayload['provider_raw'] = $charge['raw'];

        $db->query(
            'UPDATE payments SET provider_checkout_id = ?, raw_payload = ? WHERE id = ?',
            [$charge['checkout_id'], json_encode($rawPayload, JSON_UNESCAPED_UNICODE), $paymentRowId],
        );

        return $this->response->setJSON([
            'public_id'     => $publicId,
            'socket_code'   => $socket['socket_code'],
            'provider'      => $requestedProvider,
            'amount_baht'   => $baht,
            'amount_satang' => $amountSatang,
            'wh_purchased'  => $whPurchased,
            'qr_image_url'  => $charge['qr_image_url'],
            'qr_payload'    => $charge['qr_payload'],
            'expires_at'    => Utc::iso($expiresAt),
            'mock_enabled'  => $requestedProvider === 'mock' && ENVIRONMENT !== 'production' && $cfg->allowMock,
        ]);
    }

    /** ตรวจสอบสถานะการจ่ายเงินกับ Payment Provider API โดยตรง (Fallback กรณี Webhook มาช้าหรือทดสอบ localhost) */
    public function sync(string $socketCode, string $publicId): ResponseInterface
    {
        $db      = db_connect();
        $socket  = $db->table('sockets')->where('socket_code', $socketCode)->get()->getRowArray();
        $payment = $socket !== null
            ? $db->table('payments')->where('public_id', $publicId)->where('socket_id', $socket['id'])->get()->getRowArray()
            : null;

        if ($payment === null) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'payment_not_found']);
        }

        if ($payment['status'] !== 'pending' || $payment['provider'] === 'mock' || empty($payment['provider_checkout_id'])) {
            return $this->response->setJSON(['status' => $payment['status']]);
        }

        try {
            $adapter = PaymentProviderFactory::make($payment['provider']);
            $res     = $adapter->queryChargeStatus((string) $payment['provider_checkout_id']);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(502)->setJSON(['error' => 'sync_failed', 'message' => $e->getMessage()]);
        }

        if ($res['status'] === 'paid') {
            $apply = (new PaymentService())->applyPaid(
                $payment['provider'],
                $res['event_id'],
                $payment['public_id'],
                $res['paid_amount_satang'],
                $res['provider_ref'],
                $res['raw'],
            );

            return $this->response->setJSON(['status' => 'paid', 'apply' => $apply]);
        }

        if (in_array($res['status'], ['expired', 'failed'], true)) {
            $db->query("UPDATE payments SET status = ? WHERE id = ? AND status = 'pending'", [$res['status'], $payment['id']]);
        }

        return $this->response->setJSON(['status' => $res['status']]);
    }

    /** อัปโหลดรูปสลิปโอนเงินเพื่อตรวจสอบกับ Thunder API และเปิดจ่ายไฟ */
    public function verifySlip(string $socketCode): ResponseInterface
    {
        if (! Services::throttler()->check('verify-slip-' . md5($this->request->getIPAddress()), 20, MINUTE)) {
            return $this->response->setStatusCode(429)->setJSON([
                'error'   => 'too_many_requests',
                'message' => 'ส่งตรวจสอบสลิปถี่เกินไป กรุณารอสักครู่',
            ]);
        }

        $cfg      = config('Payment');
        $db       = db_connect();
        $socket   = $db->table('sockets')->where('socket_code', $socketCode)->get()->getRowArray();
        $publicId = trim((string) $this->request->getPost('payment_public_id'));
        $payment  = ($socket !== null && $publicId !== '')
            ? $db->table('payments')->where('public_id', $publicId)->where('socket_id', $socket['id'])->get()->getRowArray()
            : null;

        if ($payment === null) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'payment_not_found', 'message' => 'ไม่พบรายการชำระเงินนี้']);
        }
        if ($payment['provider'] !== 'thunder') {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'invalid_provider', 'message' => 'รายการนี้ไม่ได้ใช้ช่องทางตรวจสลิป Thunder']);
        }
        if ($payment['status'] === 'paid') {
            return $this->response->setJSON(['ok' => true, 'status' => 'paid', 'apply' => ['result' => 'already_paid']]);
        }
        $gwCfg = config('Gateway');
        if ($payment['status'] !== 'pending' || $payment['expires_at'] < Utc::plus(-$gwCfg->paymentGraceSec)) {
            return $this->response->setStatusCode(409)->setJSON(['error' => 'payment_expired', 'message' => 'รายการชำระเงินนี้หมดอายุแล้ว กรุณาสร้าง QR ใหม่']);
        }

        $file = $this->request->getFile('slip');
        if ($file === null || ! $file->isValid() || $file->hasMoved()) {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'invalid_file', 'message' => 'กรุณาเลือกรูปสลิปที่สมบูรณ์']);
        }
        if ($file->getSize() > 5 * 1024 * 1024) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'file_too_large', 'message' => 'ไฟล์สลิปต้องมีขนาดไม่เกิน 5 MB']);
        }

        $mime = $file->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'unsupported_type', 'message' => 'รองรับเฉพาะไฟล์รูปภาพ JPG, PNG หรือ WebP']);
        }

        try {
            $verified = (new ThunderSlipProvider($cfg))->verifySlipImage(
                $file->getTempName(),
                $mime,
                $file->getClientName() ?: 'slip.jpg',
                $payment,
            );
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'error'   => 'slip_verify_failed',
                'message' => $e->getMessage(),
            ]);
        }

        $apply = (new PaymentService())->applyPaid(
            'thunder',
            $verified['event_id'],
            $payment['public_id'],
            $verified['paid_amount_satang'],
            $verified['trans_ref'],
            $verified['raw'],
        );

        if ($apply['result'] === 'duplicate_ref') {
            return $this->response->setStatusCode(409)->setJSON([
                'error'   => 'duplicate_slip',
                'message' => 'สลิปนี้ถูกใช้งานไปแล้ว ไม่สามารถใช้ซ้ำได้',
            ]);
        }
        if ($apply['result'] === 'refund_pending') {
            return $this->response->setStatusCode(409)->setJSON([
                'error'   => $apply['reason'] ?? 'refund_pending',
                'message' => 'ไม่สามารถเปิดไฟได้ในขณะนี้ (' . ($apply['reason'] ?? 'กรุณาติดต่อผู้ดูแล') . ')',
            ]);
        }

        return $this->response->setJSON([
            'ok'     => true,
            'status' => 'paid',
            'apply'  => $apply,
        ]);
    }

    /** เฉพาะโหมดทดสอบ: จำลองว่าผู้ให้บริการชำระเงินยิงผลสำเร็จเข้ามาที่ PaymentService */
    public function mockConfirm(): ResponseInterface
    {
        $cfg = config('Payment');
        if (ENVIRONMENT === 'production' || ! $cfg->allowMock) {
            return $this->response->setStatusCode(403)->setJSON(['error' => 'mock_disabled']);
        }

        $body = $this->request->getJSON(true);
        if (! is_array($body)) {
            $body = $this->request->getPost();
        }

        $publicId = is_string($body['payment_public_id'] ?? null) ? $body['payment_public_id'] : '';
        if ($publicId === '') {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'missing_payment_id']);
        }

        $db      = db_connect();
        $payment = $db->table('payments')->where('public_id', $publicId)->get()->getRowArray();
        if ($payment === null) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'payment_not_found']);
        }

        $paidSatang = isset($body['paid_satang']) && is_numeric($body['paid_satang'])
            ? (int) $body['paid_satang']
            : (int) $payment['amount_satang'];

        $result = (new PaymentService())->applyPaid(
            'mock',
            'mock-evt-' . Ulid::generate(),
            $publicId,
            $paidSatang,
            'mock-ref-' . Ulid::generate(),
            ['mock' => true, 'confirmed_at' => Utc::iso(Utc::now())],
        );

        return $this->response->setJSON($result);
    }

    private function openRental($db, int $socketId): ?array
    {
        return $db->table('rentals')
            ->where('socket_id', $socketId)
            ->whereIn('status', ['pending_activation', 'active', 'suspended'])
            ->get()->getRowArray();
    }
}
