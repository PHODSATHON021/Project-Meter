<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\Utc;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Services;

class AuthController extends BaseController
{
    public function login()
    {
        if (Services::session()->get('admin_id')) {
            return redirect()->to(camp_abs_url('admin'));
        }

        return view('admin/login', ['error' => Services::session()->getFlashdata('error')]);
    }

    public function attemptLogin(): RedirectResponse
    {
        if (! Services::throttler()->check('admin-login-' . md5($this->request->getIPAddress()), 10, MINUTE)) {
            return redirect()->to(camp_abs_url('admin/login'))->with('error', 'ลองเข้าสู่ระบบผิดพลาดบ่อยเกินไป กรุณารอ 1 นาที');
        }

        $username = trim((string) $this->request->getPost('username'));
        $password = (string) $this->request->getPost('password');

        $db   = db_connect();
        $user = $db->table('admin_users')->where('username', $username)->where('is_active', 1)->get()->getRowArray();

        if ($user === null || ! password_verify($password, (string) $user['password_hash'])) {
            return redirect()->to(camp_abs_url('admin/login'))->with('error', 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง');
        }

        $db->query('UPDATE admin_users SET last_login_at = ? WHERE id = ?', [Utc::now(), $user['id']]);

        $session = Services::session();
        $session->regenerate();
        $session->set([
            'admin_id'   => (int) $user['id'],
            'admin_user' => $user['username'],
            'admin_name' => $user['display_name'],
            'admin_role' => $user['role'],
        ]);

        return redirect()->to(camp_abs_url('admin'));
    }

    public function logout(): RedirectResponse
    {
        Services::session()->destroy();

        return redirect()->to(camp_abs_url('admin/login'));
    }
}
