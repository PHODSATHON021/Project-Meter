<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// ฝั่งผู้เช่า (สแกน QR จ่ายไฟ)
$routes->get('p/(:segment)', 'PayController::byToken/$1');
$routes->get('pay', 'PayController::index');
$routes->post('pay/mock-confirm', 'PayController::mockConfirm');
$routes->get('pay/(:segment)/status', 'PayController::status/$1');
$routes->post('pay/(:segment)/checkout', 'PayController::checkout/$1');
$routes->post('pay/(:segment)/sync/(:segment)', 'PayController::sync/$1/$2');
$routes->post('pay/(:segment)/verify-slip', 'PayController::verifySlip/$1');
$routes->get('pay/(:segment)', 'PayController::show/$1');

// Webhooks จาก Payment Providers
$routes->post('webhook/payment', 'WebhookController::payment');
$routes->post('webhook/omise', 'WebhookController::omise');
$routes->post('webhook/chillpay', 'WebhookController::chillpay');

// ฝั่งผู้ดูแลระบบ (Admin)
$routes->get('admin/login', 'Admin\AuthController::login');
$routes->post('admin/login', 'Admin\AuthController::attemptLogin');
$routes->post('admin/logout', 'Admin\AuthController::logout');

$routes->group('admin', ['filter' => 'adminAuth'], static function ($routes) {
    $routes->get('/', 'Admin\DashboardController::index');
    $routes->get('status.json', 'Admin\DashboardController::statusJson');

    $routes->get('sockets', 'Admin\SocketController::index');
    $routes->get('sockets/create', 'Admin\SocketController::create');
    $routes->post('sockets', 'Admin\SocketController::store');
    $routes->get('sockets/(:num)/edit', 'Admin\SocketController::edit/$1');
    $routes->post('sockets/(:num)', 'Admin\SocketController::update/$1');
    $routes->post('sockets/(:num)/cutoff', 'Admin\SocketController::cutoff/$1');
    $routes->post('sockets/(:num)/maintenance', 'Admin\SocketController::maintenance/$1');
    $routes->post('sockets/(:num)/manual-relay', 'Admin\SocketController::manualRelay/$1');
    $routes->get('sockets/(:segment)/qr-print', 'Admin\SocketController::qrPrint/$1');
    $routes->post('sockets/(:num)/regenerate-qr', 'Admin\SocketController::regenerateQr/$1');

    $routes->get('rentals', 'Admin\RentalController::index');
    $routes->get('rentals/(:num)', 'Admin\RentalController::show/$1');
    $routes->post('rentals/(:num)/info', 'Admin\RentalController::updateInfo/$1');
    $routes->post('rentals/(:num)/resume', 'Admin\RentalController::resume/$1');

    $routes->get('payments', 'Admin\PaymentController::index');
    $routes->post('payments/cash-topup', 'Admin\PaymentController::cashTopup');
    $routes->post('payments/(:num)/refund', 'Admin\PaymentController::refund/$1');
    $routes->get('reports', 'Admin\PaymentController::reports');
    $routes->get('reports/export.csv', 'Admin\PaymentController::exportCsv');
});

// API สำหรับ Gateway (Node-RED บน Home Assistant)
$routes->group('api/gateway/v1', ['filter' => 'gatewayAuth'], static function ($routes) {
    $routes->get('sync-state', 'Api\GatewayController::syncState');
    $routes->get('commands', 'Api\GatewayController::commands');
    $routes->post('batch', 'Api\GatewayController::batch');
});
