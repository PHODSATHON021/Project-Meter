<?php

declare(strict_types=1);

use App\Services\PaymentGateway\ChillPayPromptPayProvider;
use App\Services\PaymentGateway\MockPaymentProvider;
use App\Services\PaymentGateway\OmisePromptPayProvider;
use App\Services\PaymentGateway\PaymentProviderFactory;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Payment as PaymentConfig;

/**
 * @internal
 */
final class PaymentProvidersTest extends CIUnitTestCase
{
    public function testFactoryResolvesProviders(): void
    {
        $cfg                  = new PaymentConfig();
        $cfg->defaultProvider = 'mock';
        $cfg->allowMock       = true;

        $this->assertInstanceOf(MockPaymentProvider::class, PaymentProviderFactory::make('mock', $cfg));
        $this->assertInstanceOf(OmisePromptPayProvider::class, PaymentProviderFactory::make('omise', $cfg));
        $this->assertInstanceOf(ChillPayPromptPayProvider::class, PaymentProviderFactory::make('chillpay', $cfg));
    }

    public function testOmiseCreateChargeAndQueryStatus(): void
    {
        $cfg                 = new PaymentConfig();
        $cfg->omiseSecretKey = 'skey_test_123456';

        $captured = [];
        $client   = static function (string $method, string $url, array $headers, array $params) use (&$captured): array {
            $captured = compact('method', 'url', 'headers', 'params');

            if ($method === 'POST') {
                return [
                    'status' => 200,
                    'body'   => [
                        'id'         => 'chrg_test_abc',
                        'expires_at' => '2026-12-06T12:00:00Z',
                        'source'     => [
                            'scannable_code' => [
                                'image' => ['download_uri' => 'https://api.omise.co/charges/chrg_test_abc/qr.svg'],
                            ],
                        ],
                    ],
                ];
            }

            return [
                'status' => 200,
                'body'   => [
                    'id'     => 'chrg_test_abc',
                    'status' => 'successful',
                    'paid'   => true,
                    'amount' => 5000,
                ],
            ];
        };

        $provider = new OmisePromptPayProvider($cfg, $client);
        $charge   = $provider->createPromptPayCharge([
            'public_id'     => '01JTESTPUBLICID00000000001',
            'amount_satang' => 5000,
            'wh_purchased'  => 6250,
            'expires_at'    => '2026-12-06 12:00:00.000',
        ], ['socket_code' => 'CAMP-01']);

        $this->assertSame('POST', $captured['method']);
        $this->assertSame(5000, $captured['params']['amount']);
        $this->assertSame('promptpay', $captured['params']['source']['type']);
        $this->assertSame('chrg_test_abc', $charge['checkout_id']);
        $this->assertSame('https://api.omise.co/charges/chrg_test_abc/qr.svg', $charge['qr_image_url']);

        $status = $provider->queryChargeStatus('chrg_test_abc');
        $this->assertSame('paid', $status['status']);
        $this->assertSame(5000, $status['paid_amount_satang']);
        $this->assertSame('chrg_test_abc', $status['provider_ref']);
    }

    public function testChillPayChecksumVerification(): void
    {
        $cfg                    = new PaymentConfig();
        $cfg->chillpayMd5Secret = 'secret-key-xyz';

        $payload = [
            'TransactionId'      => 'TX100',
            'Amount'             => '50.00',
            'OrderNo'            => 'ORD001',
            'CustomerId'         => 'CAMP-01',
            'BankCode'           => 'PROMPTPAY',
            'PaymentDate'        => '20261206',
            'PaymentStatus'      => '0',
            'BankRefCode'        => 'REF1',
            'CurrentDate'        => '20261206',
            'CurrentTime'        => '190000',
            'PaymentDescription' => 'Top-up',
            'CreditCardToken'    => '',
            'Currency'           => '764',
            'CustomerName'       => 'Camper',
        ];
        $payload['CheckSum'] = md5(implode('', $payload) . urlencode($cfg->chillpayMd5Secret));

        $provider = new ChillPayPromptPayProvider($cfg);
        $this->assertTrue($provider->verifyCallbackChecksum($payload));

        $tampered           = $payload;
        $tampered['Amount'] = '1.00';
        $this->assertFalse($provider->verifyCallbackChecksum($tampered));
    }
}
