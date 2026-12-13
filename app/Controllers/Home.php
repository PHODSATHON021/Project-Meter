<?php

declare(strict_types=1);

namespace App\Controllers;

class Home extends BaseController
{
    public function index(): string
    {
        $db      = db_connect();
        $sockets = $db->table('sockets')->orderBy('socket_code')->get()->getResultArray();

        $counts = [
            'total'     => count($sockets),
            'available' => 0,
            'in_use'    => 0,
            'offline'   => 0,
        ];
        foreach ($sockets as $s) {
            if ($s['status'] === 'available') {
                $counts['available']++;
            } elseif (in_array($s['status'], ['in_use', 'reserved'], true)) {
                $counts['in_use']++;
            } elseif ($s['status'] === 'offline') {
                $counts['offline']++;
            }
        }

        return view('home/index', ['counts' => $counts]);
    }
}
