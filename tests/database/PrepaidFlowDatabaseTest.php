<?php

declare(strict_types=1);

use App\Libraries\Ulid;
use App\Libraries\Utc;
use App\Services\AdminService;
use App\Services\GatewayIngestService;
use App\Services\PaymentService;
use App\Services\WatchdogService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * ทดสอบ Flow ครบวงจรกับฐานข้อมูล MariaDB/MySQL (ข้ามอัตโนมัติถ้ายังไม่ได้เปิด MySQL)
 *
 * @internal
 */
final class PrepaidFlowDatabaseTest extends CIUnitTestCase
{
    private ?BaseConnection $conn = null;
    private int $gatewayId      = 0;
    private int $socketId       = 0;
    private string $socketCode  = '';
    private array $gwRow        = [];

    protected function setUp(): void
    {
        parent::setUp();

        try {
            $db = \Config\Database::connect('default');
            $db->initialize();
            if (! $db->tableExists('admin_users')) {
                $this->markTestSkipped('กรุณานำเข้า database/schema.sql v3 หรือรัน php spark migrate ก่อนรัน DB test');
            }
            $this->conn = $db;
        } catch (\Throwable $e) {
            $this->markTestSkipped('ไม่พบฐานข้อมูล MySQL/MariaDB ในสภาพแวดล้อมนี้: ' . $e->getMessage());
        }

        $suffix           = substr(Ulid::generate(), -6);
        $this->socketCode = 'TST-' . $suffix;

        $this->conn->query(
            'INSERT INTO gateways (code, name, api_key_hash, created_at) VALUES (?, ?, ?, ?)',
            ['GW-' . $suffix, 'Test GW', hash('sha256', 'test-key-' . $suffix), Utc::now()],
        );
        $this->gatewayId = (int) $this->conn->insertID();
        $this->gwRow     = $this->conn->table('gateways')->where('id', $this->gatewayId)->get()->getRowArray();

        $this->conn->query(
            'INSERT INTO sockets (gateway_id, socket_code, name, ha_entity_energy, ha_entity_power, ha_entity_switch, price_per_kwh_satang, max_power_w)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $this->gatewayId,
                $this->socketCode,
                'Test Spot',
                'sensor.test_' . strtolower($suffix) . '_energy',
                'sensor.test_' . strtolower($suffix) . '_power',
                'switch.test_' . strtolower($suffix),
                1000, // 10 บาท/kWh => 10 บาท = 1000 Wh
                3000,
            ],
        );
        $this->socketId = (int) $this->conn->insertID();
    }

    protected function tearDown(): void
    {
        if ($this->conn !== null && $this->socketId > 0) {
            $this->conn->query('DELETE FROM socket_events WHERE socket_id = ?', [$this->socketId]);
            $this->conn->query('DELETE FROM meter_readings WHERE socket_id = ?', [$this->socketId]);
            $this->conn->query('DELETE FROM gateway_commands WHERE socket_id = ?', [$this->socketId]);
            $this->conn->query('DELETE rc FROM rental_credits rc JOIN rentals r ON r.id = rc.rental_id WHERE r.socket_id = ?', [$this->socketId]);
            $this->conn->query('DELETE FROM payments WHERE socket_id = ?', [$this->socketId]);
            $this->conn->query('DELETE FROM rentals WHERE socket_id = ?', [$this->socketId]);
            $this->conn->query('DELETE FROM sockets WHERE id = ?', [$this->socketId]);
            $this->conn->query('DELETE FROM gateways WHERE id = ?', [$this->gatewayId]);
        }

        parent::tearDown();
    }

    public function testFullPrepaidLifecycleWithPaymentIngestAndAdminCutoff(): void
    {
        $publicId = Ulid::generate();
        $this->conn->query(
            "INSERT INTO payments (public_id, socket_id, amount_satang, price_per_kwh_satang, wh_purchased, status, provider, idempotency_key, expires_at)
             VALUES (?, ?, 1000, 1000, 1000, 'pending', 'mock', ?, ?)",
            [$publicId, $this->socketId, Ulid::generate(), Utc::plus(900)],
        );

        $paySvc = new PaymentService($this->conn);
        $res    = $paySvc->applyPaid('mock', 'evt-' . $publicId, $publicId, 1000, 'ref-' . $publicId, []);

        $this->assertSame('applied', $res['result']);
        $this->assertSame('new', $res['mode']);
        $rentalId = (int) $res['rental_id'];

        // ส่ง event ซ้ำต้องได้ duplicate
        $dup = $paySvc->applyPaid('mock', 'evt-' . $publicId, $publicId, 1000, 'ref-' . $publicId, []);
        $this->assertSame('duplicate', $dup['result']);

        $cmd = $this->conn->table('gateway_commands')->where('rental_id', $rentalId)->where('type', 'relay_on')->get()->getRowArray();
        $this->assertNotNull($cmd);

        // Gateway ส่ง command_ack + reading ใน batch เดียวกัน
        $ingest = new GatewayIngestService($this->conn);
        $ackId  = Ulid::generate();
        $readId = Ulid::generate();

        $batchRes = $ingest->ingest($this->gwRow, [
            'events' => [[
                'event_id'    => $ackId,
                'type'        => 'command_ack',
                'command_id'  => $cmd['command_id'],
                'socket_code' => $this->socketCode,
                'rental_id'   => $rentalId,
                'result'      => 'ok',
                'relay_actual'=> 'on',
                'reading_wh'  => 5000,
                'measured_at' => Utc::iso(Utc::now()),
            ]],
            'readings' => [[
                'event_id'    => $readId,
                'socket_code' => $this->socketCode,
                'rental_id'   => $rentalId,
                'reading_wh'  => 5250,
                'power_w'     => 1200,
                'measured_at' => Utc::iso(Utc::now()),
            ]],
        ]);

        $this->assertSame(2, $batchRes['accepted']);
        $this->assertSame([], $batchRes['rejected']);

        $rental = $this->conn->table('rentals')->where('id', $rentalId)->get()->getRowArray();
        $this->assertSame('active', $rental['status']);
        $this->assertSame('250', (string) $rental['used_wh']);

        // ทดสอบ Admin สั่งตัดไฟฉุกเฉิน
        $adminSvc  = new AdminService($this->conn);
        $cutoffRes = $adminSvc->forceCutoff($this->socketId, 1, 'ทดสอบตัดไฟ');
        $this->assertTrue($cutoffRes['ok']);

        $rentalAfter = $this->conn->table('rentals')->where('id', $rentalId)->get()->getRowArray();
        $this->assertSame('cutoff', $rentalAfter['status']);
        $this->assertSame('admin', $rentalAfter['cutoff_reason']);
    }

    public function testWatchdogExpiresPendingPayments(): void
    {
        $publicId = Ulid::generate();
        $this->conn->query(
            "INSERT INTO payments (public_id, socket_id, amount_satang, price_per_kwh_satang, wh_purchased, status, provider, idempotency_key, expires_at)
             VALUES (?, ?, 2000, 1000, 2000, 'pending', 'mock', ?, ?)",
            [$publicId, $this->socketId, Ulid::generate(), Utc::plus(-60)],
        );

        $stats = (new WatchdogService($this->conn))->run(false);
        $this->assertGreaterThanOrEqual(1, $stats['expired_payments']);

        $row = $this->conn->table('payments')->where('public_id', $publicId)->get()->getRowArray();
        $this->assertSame('expired', $row['status']);
    }
}
