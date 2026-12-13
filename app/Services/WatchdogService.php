<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\CommandOutbox;
use App\Libraries\Utc;
use App\Services\PaymentGateway\PaymentProviderFactory;
use CodeIgniter\Database\BaseConnection;
use Config\Gateway as GatewayConfig;
use Config\Payment as PaymentConfig;

/**
 * งานตรวจตราพื้นหลัง (เรียกจาก php spark camp:watchdog ทุก 1 นาที)
 */
final class WatchdogService
{
    private BaseConnection $db;
    private GatewayConfig $gwCfg;
    private PaymentConfig $payCfg;

    public function __construct(?BaseConnection $db = null, ?GatewayConfig $gwCfg = null, ?PaymentConfig $payCfg = null)
    {
        $this->db     = $db ?? db_connect();
        $this->gwCfg  = $gwCfg ?? config('Gateway');
        $this->payCfg = $payCfg ?? config('Payment');
    }

    /**
     * @return array{expired_payments:int, failed_activations:int, expired_rentals:int, offline_sockets:int, synced_payments:int}
     */
    public function run(bool $syncExternalPayments = true): array
    {
        $synced = $syncExternalPayments ? $this->syncPendingExternalPayments() : 0;

        return [
            'synced_payments'    => $synced,
            'expired_payments'   => $this->expirePendingPayments(),
            'failed_activations' => $this->timeoutPendingActivations(),
            'expired_rentals'    => $this->expireOverdueRentals(),
            'offline_sockets'    => $this->markStaleSocketsOffline(),
        ];
    }

    public function expirePendingPayments(): int
    {
        $this->db->query(
            "UPDATE payments SET status = 'expired' WHERE status = 'pending' AND expires_at < ?",
            [Utc::now()],
        );

        return $this->db->affectedRows();
    }

    public function timeoutPendingActivations(): int
    {
        $cutoffTime = Utc::plus(-$this->gwCfg->commandTtlSec);
        $rows       = $this->db->query(
            "SELECT id, socket_id FROM rentals WHERE status = 'pending_activation' AND created_at < ?",
            [$cutoffTime],
        )->getResultArray();

        $count = 0;
        foreach ($rows as $row) {
            $this->db->transBegin();

            try {
                $sock   = $this->db->query('SELECT * FROM sockets WHERE id = ? FOR UPDATE', [$row['socket_id']])->getRowArray();
                $rental = $this->db->query('SELECT * FROM rentals WHERE id = ? FOR UPDATE', [$row['id']])->getRowArray();

                if ($sock === null || $rental === null || $rental['status'] !== 'pending_activation') {
                    $this->db->transRollback();
                    continue;
                }

                $this->db->query(
                    "UPDATE rentals SET status = 'failed', cutoff_reason = 'activation_failed', ended_at = ?, version = version + 1 WHERE id = ?",
                    [Utc::now(), $rental['id']],
                );
                $this->db->query(
                    "UPDATE payments p JOIN rental_credits rc ON rc.payment_id = p.id
                     SET p.status = 'refund_pending' WHERE rc.rental_id = ? AND p.status = 'paid'",
                    [$rental['id']],
                );
                $this->db->query("UPDATE sockets SET status = 'available', relay_desired = 'off' WHERE id = ?", [$sock['id']]);

                CommandOutbox::enqueue(
                    $this->db,
                    (int) $sock['gateway_id'],
                    (int) $sock['id'],
                    (int) $rental['id'],
                    'relay_off',
                    ['reason' => 'activation_timeout'],
                    $this->gwCfg->commandTtlSec,
                );
                CommandOutbox::logEvent($this->db, (int) $sock['id'], (int) $rental['id'], 'activation_timeout', 'system');

                $this->db->transCommit();
                $count++;
            } catch (\Throwable $e) {
                $this->db->transRollback();
                log_message('error', 'watchdog activation timeout: {msg}', ['msg' => $e->getMessage()]);
            }
        }

        return $count;
    }

    public function expireOverdueRentals(): int
    {
        $graceTime = Utc::plus(-60);
        $rows      = $this->db->query(
            "SELECT id, socket_id FROM rentals WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at < ?",
            [$graceTime],
        )->getResultArray();

        $count = 0;
        foreach ($rows as $row) {
            $this->db->transBegin();

            try {
                $sock   = $this->db->query('SELECT * FROM sockets WHERE id = ? FOR UPDATE', [$row['socket_id']])->getRowArray();
                $rental = $this->db->query('SELECT * FROM rentals WHERE id = ? FOR UPDATE', [$row['id']])->getRowArray();

                if ($sock === null || $rental === null || $rental['status'] !== 'active') {
                    $this->db->transRollback();
                    continue;
                }

                $this->db->query(
                    "UPDATE rentals SET status = 'expired', cutoff_reason = 'time', ended_at = ?, version = version + 1 WHERE id = ?",
                    [Utc::now(), $rental['id']],
                );
                $this->db->query("UPDATE sockets SET status = 'available', relay_desired = 'off' WHERE id = ?", [$sock['id']]);

                CommandOutbox::enqueue(
                    $this->db,
                    (int) $sock['gateway_id'],
                    (int) $sock['id'],
                    (int) $rental['id'],
                    'relay_off',
                    ['reason' => 'time'],
                    $this->gwCfg->commandTtlSec,
                );
                CommandOutbox::logEvent($this->db, (int) $sock['id'], (int) $rental['id'], 'server_time_expiry', 'system');

                $this->db->transCommit();
                $count++;
            } catch (\Throwable $e) {
                $this->db->transRollback();
                log_message('error', 'watchdog rental expiry: {msg}', ['msg' => $e->getMessage()]);
            }
        }

        return $count;
    }

    public function markStaleSocketsOffline(): int
    {
        $staleBefore = Utc::plus(-120);
        $this->db->query(
            "UPDATE sockets SET status = 'offline' WHERE status = 'available' AND last_seen_at IS NOT NULL AND last_seen_at < ?",
            [$staleBefore],
        );

        return $this->db->affectedRows();
    }

    private function syncPendingExternalPayments(): int
    {
        if ($this->payCfg->omiseSecretKey === '') {
            return 0;
        }

        $rows = $this->db->query(
            "SELECT public_id, provider, provider_checkout_id FROM payments
             WHERE status = 'pending' AND provider = 'omise' AND provider_checkout_id IS NOT NULL
             ORDER BY id DESC LIMIT 25",
        )->getResultArray();

        $synced = 0;
        foreach ($rows as $p) {
            try {
                $adapter = PaymentProviderFactory::make($p['provider'], $this->payCfg);
                $res     = $adapter->queryChargeStatus((string) $p['provider_checkout_id']);
                if ($res['status'] === 'paid') {
                    (new PaymentService($this->db, $this->gwCfg))->applyPaid(
                        $p['provider'],
                        $res['event_id'],
                        $p['public_id'],
                        $res['paid_amount_satang'],
                        $res['provider_ref'],
                        $res['raw'],
                    );
                    $synced++;
                }
            } catch (\Throwable $e) {
                log_message('error', 'watchdog sync payment {id}: {msg}', ['id' => $p['public_id'], 'msg' => $e->getMessage()]);
            }
        }

        return $synced;
    }
}
