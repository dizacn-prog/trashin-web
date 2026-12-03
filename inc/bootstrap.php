<?php
declare(strict_types=1);

/**
 * Settings come from environment variables first (Docker), then inc/config.php.
 * Env names: DB_HOST, DB_NAME, DB_USER, DB_PASS, APP_TIMEZONE, ALLOW_REGISTRATION
 */
function cfg(string $key, $default = null)
{
    static $file = null;
    if ($file === null) {
        $path = __DIR__ . '/config.php';
        $file = is_file($path) ? (require $path) : [];
    }

    $env = getenv(match ($key) {
        'timezone'           => 'APP_TIMEZONE',
        'allow_registration' => 'ALLOW_REGISTRATION',
        default              => strtoupper($key),   // db_host -> DB_HOST
    });

    if ($env !== false && $env !== '') {
        return $key === 'allow_registration'
            ? in_array(strtolower($env), ['1', 'true', 'yes', 'on'], true)
            : $env;
    }
    return $file[$key] ?? $default;
}

if (cfg('db_name') === null) {
    http_response_code(500);
    exit('Not configured. Set DB_* environment variables or create inc/config.php.');
}

date_default_timezone_set('UTC');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

if (!defined('NO_SESSION')) {
    session_name((string) cfg('session_name', 'trashin_sid'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/valuation.php';
