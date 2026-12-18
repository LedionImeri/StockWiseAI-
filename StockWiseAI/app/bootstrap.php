<?php
/**
 * Loaded first by every page and API endpoint.
 * Reads config, registers the autoloader, hardens the session and sets security headers.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_START', microtime(true));

$GLOBALS['__config'] = require __DIR__ . '/config/config.php';

require __DIR__ . '/core/helpers.php';

spl_autoload_register(static function (string $class): void {
    foreach (['core', 'services'] as $dir) {
        $file = __DIR__ . "/$dir/$class.php";
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

date_default_timezone_set((string) config('app.timezone', 'UTC'));

$isProd = config('app.env') === 'production';
error_reporting(E_ALL);
ini_set('display_errors', $isProd ? '0' : '1');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/logs/php-error.log');

if (PHP_SAPI !== 'cli') {
    // Security headers
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'");
    Session::start();
}

set_exception_handler(static function (Throwable $e): void {
    app_log('error', $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, (string) $e . PHP_EOL);
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    $msg = config('app.env') === 'production' ? 'An unexpected error occurred.' : $e->getMessage();
    if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $msg]);
    } else {
        echo '<!DOCTYPE html><meta charset="utf-8"><title>Error</title><div style="font-family:system-ui;padding:40px">'
            . '<h2>Something went wrong</h2><p>' . e($msg) . '</p><p><a href="' . e(url('dashboard.php')) . '">Back to dashboard</a></p></div>';
    }
});
