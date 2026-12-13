<?php

declare(strict_types=1);

use App\Libraries\ThaiTime;

if (! function_exists('camp_base_prefix')) {
    function camp_base_prefix(): string
    {
        if (is_cli()) {
            return '';
        }

        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));

        return ($scriptDir === '/' || $scriptDir === '.' || $scriptDir === '') ? '' : rtrim($scriptDir, '/');
    }
}

if (! function_exists('camp_url')) {
    /**
     * คืนค่า path สัมพัทธ์ของ route ที่ทำงานได้ทั้งบน php spark serve, Tunnel และ XAMPP Apache (/project-app/)
     */
    function camp_url(string $path = ''): string
    {
        $prefix    = camp_base_prefix();
        $indexPage = trim((string) config('App')->indexPage, '/');
        $cleanPath = ltrim($path, '/');

        if ($cleanPath === '') {
            return $prefix === '' ? '/' : $prefix . '/';
        }

        $segments = array_filter([$prefix, $indexPage, $cleanPath], static fn (string $s): bool => $s !== '');

        return '/' . ltrim(implode('/', $segments), '/');
    }
}

if (! function_exists('camp_abs_url')) {
    /**
     * คืนค่า URL เต็มตาม Host/Protocol ของ request ปัจจุบัน (ใช้กับ redirect()->to(...) เพื่อไม่ให้หลุดไปโดเมนอื่น)
     */
    function camp_abs_url(string $path = ''): string
    {
        if (is_cli() || empty($_SERVER['HTTP_HOST'])) {
            return camp_url($path);
        }

        $isHttps = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $scheme  = $isHttps ? 'https' : 'http';

        return $scheme . '://' . $_SERVER['HTTP_HOST'] . camp_url($path);
    }
}

if (! function_exists('camp_back_url')) {
    /**
     * กลับไปยังหน้าเดิมใน Host เดียวกัน (ป้องกัน redirect()->back() กระโดดไปโดเมนใน app.baseURL)
     */
    function camp_back_url(string $fallbackPath = 'admin'): string
    {
        $referer  = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $host     = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $refHost  = $referer !== '' ? parse_url($referer, PHP_URL_HOST) : null;
        $currHost = $host !== '' ? parse_url('http://' . $host, PHP_URL_HOST) : null;

        if ($refHost !== null && $currHost !== null && strcasecmp((string) $refHost, (string) $currHost) === 0) {
            return $referer;
        }

        return camp_abs_url($fallbackPath);
    }
}

if (! function_exists('camp_asset')) {
    function camp_asset(string $path): string
    {
        $clean  = ltrim($path, '/');
        $prefix = camp_base_prefix();

        if (defined('FCPATH') && ! is_file(FCPATH . $clean) && is_file(FCPATH . 'public/' . $clean)) {
            $clean = 'public/' . $clean;
        }

        return $prefix . '/' . $clean;
    }
}

if (! function_exists('th_time')) {
    function th_time(?string $utcDb, string $format = 'd/m/Y H:i:s'): string
    {
        return ThaiTime::format($utcDb, $format);
    }
}

if (! function_exists('socket_status_th')) {
    /** @return array{0:string, 1:string} [label, badgeClass] */
    function socket_status_th(string $status): array
    {
        return match ($status) {
            'available'   => ['ว่าง พร้อมใช้งาน', 'camp-badge-success'],
            'in_use'      => ['กำลังจ่ายไฟ', 'camp-badge-info'],
            'reserved'    => ['รอเปิดรีเลย์', 'camp-badge-warn'],
            'offline'     => ['ออฟไลน์', 'camp-badge-danger'],
            'maintenance' => ['ปิดปรับปรุง', 'camp-badge-muted'],
            default       => [$status, 'camp-badge-muted'],
        };
    }
}

if (! function_exists('rental_status_th')) {
    /** @return array{0:string, 1:string} [label, badgeClass] */
    function rental_status_th(string $status): array
    {
        return match ($status) {
            'pending_activation' => ['รอเปิดรีเลย์', 'camp-badge-warn'],
            'active'             => ['กำลังจ่ายไฟ', 'camp-badge-info'],
            'suspended'          => ['พักชั่วคราว', 'camp-badge-warn'],
            'cutoff'             => ['ตัดไฟแล้ว', 'camp-badge-success'],
            'expired'            => ['หมดเวลา', 'camp-badge-muted'],
            'closed'             => ['ปิดรอบ', 'camp-badge-muted'],
            'failed'             => ['เปิดไฟไม่สำเร็จ', 'camp-badge-danger'],
            default              => [$status, 'camp-badge-muted'],
        };
    }
}
