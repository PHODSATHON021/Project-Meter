<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\WatchdogService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** php spark camp:watchdog  => ตรวจสอบรอบหมดอายุ, รายการจ่ายเงินค้าง, และจุดออฟไลน์ (รันทุก 1 นาทีผ่าน Cron/Task Scheduler) */
class CampWatchdog extends BaseCommand
{
    protected $group       = 'Gateway';
    protected $name        = 'camp:watchdog';
    protected $description = 'ปิดรายการชำระเงิน/รอบเช่าที่หมดอายุ และจัดการคำสั่งเปิดไฟที่ค้าง';
    protected $usage       = 'camp:watchdog [--no-sync]';

    public function run(array $params)
    {
        $sync   = ! in_array('--no-sync', $params, true);
        $result = (new WatchdogService())->run($sync);

        CLI::write(json_encode($result, JSON_UNESCAPED_UNICODE), 'green');
    }
}
