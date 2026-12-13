<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\GatewayContext;
use App\Libraries\Utc;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * ยืนยันตัวตน gateway ด้วย Bearer API key (เก็บเฉพาะ sha256 ใน gateways.api_key_hash)
 * key ต้องสุ่มความยาวสูง (php spark gateway:create) การ lookup ด้วย hash จึงปลอดภัยพอ
 */
final class GatewayAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $header = $request->getHeaderLine('Authorization');
        if (! preg_match('/^Bearer\s+([A-Za-z0-9_\-]{32,128})$/', $header, $m)) {
            return $this->deny($request);
        }

        $hash = hash('sha256', $m[1]);
        $db   = db_connect();
        $gw   = $db->table('gateways')->where('api_key_hash', $hash)->get()->getRowArray();

        if ($gw === null || ! hash_equals((string) $gw['api_key_hash'], $hash)) {
            return $this->deny($request);
        }

        $db->query('UPDATE gateways SET last_seen_at = ? WHERE id = ?', [Utc::now(), $gw['id']]);
        GatewayContext::set($gw);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    private function deny(RequestInterface $request): ResponseInterface
    {
        // ล้มเหลวเกิน 10 ครั้ง/นาที/IP => 429 (นับเฉพาะความล้มเหลว ไม่กระทบ gateway ที่ถูกต้อง)
        $status = Services::throttler()->check('gw-auth-fail-' . md5($request->getIPAddress()), 10, MINUTE) ? 401 : 429;

        return Services::response()
            ->setStatusCode($status)
            ->setHeader('WWW-Authenticate', 'Bearer realm="gateway"')
            ->setJSON(['error' => $status === 401 ? 'unauthorized' : 'too_many_attempts']);
    }
}
