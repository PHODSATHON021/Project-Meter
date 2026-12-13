<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Utc;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** php spark admin:create admin "ผู้ดูแลระบบ" owner  => สร้างบัญชีผู้ดูแลระบบ */
class AdminCreate extends BaseCommand
{
    protected $group       = 'Gateway';
    protected $name        = 'admin:create';
    protected $description = 'สร้างบัญชีผู้ดูแลระบบสำหรับเข้าหน้า /admin';
    protected $usage       = 'admin:create <username> <display_name> [role=owner|staff] [password]';
    protected $arguments   = [
        'username'     => 'ชื่อผู้ใช้ (a-z, 0-9, _)',
        'display_name' => 'ชื่อที่แสดงในระบบ',
        'role'         => 'สิทธิ์: owner หรือ staff (ค่าเริ่มต้น owner)',
        'password'     => 'รหัสผ่าน (ถ้าไม่ระบุจะถามแบบโต้ตอบ)',
    ];

    public function run(array $params)
    {
        $username = trim((string) ($params[0] ?? CLI::prompt('username')));
        if (! preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username)) {
            CLI::error('username ต้องเป็นตัวอักษร/ตัวเลข/_ ความยาว 3–50 ตัวอักษร');

            return;
        }

        $displayName = trim((string) ($params[1] ?? CLI::prompt('display_name', $username)));
        $role        = strtolower(trim((string) ($params[2] ?? 'owner')));
        if (! in_array($role, ['owner', 'staff'], true)) {
            CLI::error('role ต้องเป็น owner หรือ staff');

            return;
        }

        $password = (string) ($params[3] ?? '');
        if ($password === '') {
            $password = CLI::prompt('password (อย่างน้อย 8 ตัวอักษร)');
        }
        if (strlen($password) < 8) {
            CLI::error('รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร');

            return;
        }

        $db     = db_connect();
        $exists = $db->table('admin_users')->where('username', $username)->get()->getRowArray();
        if ($exists !== null) {
            CLI::error("มีบัญชี {$username} อยู่แล้ว");

            return;
        }

        $db->query(
            'INSERT INTO admin_users (username, password_hash, display_name, role, is_active, created_at)
             VALUES (?, ?, ?, ?, 1, ?)',
            [$username, password_hash($password, PASSWORD_DEFAULT), $displayName, $role, Utc::now()],
        );

        CLI::write("สร้างบัญชีผู้ดูแล {$username} ({$role}) เรียบร้อยแล้ว", 'green');
    }
}
