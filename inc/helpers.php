<?php
declare(strict_types=1);

// ---------------------------------------------------------------
// Database (always stored in UTC)
// ---------------------------------------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        cfg('db_host', 'localhost'),
        cfg('db_name', 'trashin')
    );

    $pdo = new PDO($dsn, (string) cfg('db_user', ''), (string) cfg('db_pass', ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = '+00:00'");

    return $pdo;
}

// ---------------------------------------------------------------
// Output / URLs
// ---------------------------------------------------------------
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_path(): string
{
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (substr($dir, -4) === '/api') {
        $dir = substr($dir, 0, -4);
    }
    return $dir;
}

function u(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . u($path));
    exit;
}

// ---------------------------------------------------------------
// Flash messages and CSRF
// ---------------------------------------------------------------
function flash(string $category, string $message): void
{
    $_SESSION['flashes'][] = [$category, $message];
}

function take_flashes(): array
{
    $messages = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $messages;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function require_post(string $backTo): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        redirect($backTo);
    }
    $sent = (string) ($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        flash('danger', 'Your session expired. Please try again.');
        redirect($backTo);
    }
}

// ---------------------------------------------------------------
// Formatting (UTC in DB -> configured timezone on screen)
// ---------------------------------------------------------------
function format_datetime(?string $utc): string
{
    if (!$utc) {
        return '—';
    }
    $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $dt->setTimezone(new DateTimeZone((string) cfg('timezone', 'Asia/Manila')))
              ->format('M d, Y • h:i A');
}

function format_quantity(array $row): string
{
    $method = $row['valuation_method'];

    if ($method === 'PerKg') {
        return $row['quantity'] !== null
            ? number_format((float) $row['quantity'], 3) . ' kg'
            : '—';
    }
    if ($method === 'PerPiece') {
        $n = (int) ($row['quantity'] ?? 1);
        return $n === 1 ? '1 piece' : $n . ' pieces';
    }
    return '1 item';
}

function format_value(array $row): string
{
    if ($row['valuation_method'] === 'None') {
        return 'Not applicable';
    }
    if ($row['estimated_value'] === null) {
        return '—';
    }
    return '₱' . number_format((float) $row['estimated_value'], 2);
}

function now_utc(): string
{
    return gmdate('Y-m-d H:i:s');
}

// ---------------------------------------------------------------
// Fallbacks so the app also runs on hosts without the mbstring extension
// ---------------------------------------------------------------
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s): int
    {
        return preg_match_all('/./su', $s) ?: 0;
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $start, ?int $length = null): string
    {
        preg_match_all('/./su', $s, $m);
        return implode('', array_slice($m[0], $start, $length));
    }
}
