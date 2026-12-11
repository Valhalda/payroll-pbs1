<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require_once BASE_PATH . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(BASE_PATH);

$appConfig = require BASE_PATH . '/config/app.php';
date_default_timezone_set((string)($appConfig['timezone'] ?? 'Asia/Jakarta'));

// Pengaturan sesi aman
$sessionConfig = $appConfig['session'];
session_name((string)$sessionConfig['name']);
session_set_cookie_params([
    'lifetime' => (int)$sessionConfig['lifetime'],
    'path' => '/',
    'domain' => '',
    'secure' => (bool)$sessionConfig['secure'],
    'httponly' => (bool)$sessionConfig['httponly'],
    'samesite' => (string)$sessionConfig['samesite'],
]);
session_start();

// Header keamanan dasar
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

try {
    $router = new \App\Core\Router();
    $registerRoutes = require BASE_PATH . '/routes/web.php';
    $registerRoutes($router);

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $router->dispatch($method, $uri);
} catch (Throwable $e) {
    error_log('[' . date('Y-m-d H:i:s') . '] Unhandled exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL, 3, BASE_PATH . '/storage/logs/app.log');
    http_response_code(500);
    \App\Core\View::render('errors/500', [
        'pageTitle' => 'Kesalahan Sistem (500)',
        'errorMessage' => !empty($appConfig['debug']) ? $e->getMessage() : 'Terjadi kesalahan internal. Silakan periksa log sistem.',
        'authUser' => $_SESSION['auth_user'] ?? null,
    ], isset($_SESSION['auth_user']) ? 'layouts/main' : 'layouts/auth');
}
