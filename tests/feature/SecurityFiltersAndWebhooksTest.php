<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * ทดสอบ Filter ความปลอดภัยและ Webhook Signature (ไม่ต้องใช้ DB)
 *
 * @internal
 */
final class SecurityFiltersAndWebhooksTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testAdminRouteRedirectsWhenNotLoggedIn(): void
    {
        $res = $this->get('admin');
        $res->assertRedirectTo(site_url('admin/login'));
    }

    public function testAdminApiReturns401WhenAcceptJsonAndNotLoggedIn(): void
    {
        $res = $this->withHeaders(['Accept' => 'application/json'])->get('admin');
        $res->assertStatus(401);
        $res->assertJSONFragment(['error' => 'unauthenticated']);
    }

    public function testGatewayApiRejectsMissingBearerToken(): void
    {
        $res = $this->get('api/gateway/v1/sync-state');
        $res->assertStatus(401);
        $res->assertJSONFragment(['error' => 'unauthorized']);
    }

    public function testGenericWebhookRejectsInvalidSignature(): void
    {
        $res = $this->withHeaders(['X-Webhook-Signature' => 'sha256=wrong'])
            ->withBody(json_encode(['event_id' => 'e1']))
            ->post('webhook/payment');

        $res->assertStatus(401);
        $res->assertJSONFragment(['error' => 'invalid_signature']);
    }

    public function testGenericWebhookRejectsInvalidPayloadWithValidSignature(): void
    {
        $cfg  = config('Payment');
        $body = json_encode(['bad' => 'payload']);
        $sig  = 'sha256=' . hash_hmac('sha256', (string) $body, $cfg->webhookSecret);

        $res = $this->withHeaders(['X-Webhook-Signature' => $sig])
            ->withBody((string) $body)
            ->post('webhook/payment');

        $res->assertStatus(400);
        $res->assertJSONFragment(['error' => 'invalid_payload']);
    }

    public function testChillPayWebhookRejectsInvalidChecksum(): void
    {
        $res = $this->post('webhook/chillpay', [
            'TransactionId' => 'TX1',
            'Amount'        => '50.00',
            'CheckSum'      => 'badchecksum',
        ]);

        $res->assertStatus(401);
        $res->assertJSONFragment(['error' => 'invalid_checksum']);
    }
}
