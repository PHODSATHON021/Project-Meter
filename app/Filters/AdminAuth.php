<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * ตรวจสอบสิทธิ์ผู้ดูแลระบบจาก Session ก่อนเข้าถึงหน้า /admin/*
 */
final class AdminAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = Services::session();
        if (! $session->get('admin_id')) {
            if (str_contains($request->getHeaderLine('Accept'), 'application/json')) {
                return Services::response()->setStatusCode(401)->setJSON(['error' => 'unauthenticated']);
            }

            helper('camp');

            return redirect()->to(camp_abs_url('admin/login'));
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
