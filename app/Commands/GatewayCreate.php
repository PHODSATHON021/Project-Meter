<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Utc;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** php spark gateway:create CAMP-GW1 "Gateway ลาน A"  => สร้าง gateway และพิมพ์ API key ให้เห็นครั้งเดียว */
class GatewayCreate extends BaseCommand
{
    protected $group       = 'Gateway';
    protected $name        = 'gateway:create';
    protected $description = 'สร้าง gateway ใหม่และออก API key (เก็บเฉพาะ sha256 ใน DB)';
    protected $usage       = 'gateway:create <code> <name>';
    protected $arguments   = ['code' => 'รหัส gateway (unique)', 'name' => 'ชื่อที่แสดง'];

    public function run(array $params)
    {
        $code = $params[0] ?? CLI::prompt('code');
        $name = $params[1] ?? CLI::prompt('name');

        $key = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');   // 43 ตัวอักษร [A-Za-z0-9_-]

        db_connect()->query(
            'INSERT INTO gateways (code, name, api_key_hash, created_at) VALUES (?, ?, ?, ?)',
            [$code, $name, hash('sha256', $key), Utc::now()],
        );

        CLI::write('สร้าง gateway ' . $code . ' แล้ว', 'green');
        CLI::write('GATEWAY_KEY (แสดงครั้งเดียว เก็บใน env ของ Node-RED): ' . $key, 'yellow');
    }
}
