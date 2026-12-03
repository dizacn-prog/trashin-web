<?php
declare(strict_types=1);
define('NO_SESSION', true);
require __DIR__ . '/../inc/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function json_out(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * The kiosk must send:   X-Kiosk-Code: TRASH-IN-001
 *                        X-Kiosk-Key:  tk_...
 * Unknown code and wrong key give the SAME answer (no probing).
 * Returns the kiosk row (with its owner's user_id).
 */
function authenticate_kiosk(): array
{
    $code = strtoupper(trim((string) ($_SERVER['HTTP_X_KIOSK_CODE'] ?? '')));
    $key  = trim((string) ($_SERVER['HTTP_X_KIOSK_KEY'] ?? ''));

    if ($code === '' || $key === '') {
        json_out(401, ['status' => 'error', 'error' => 'invalid_credentials']);
    }

    $st = db()->prepare(
        'SELECT k.kiosk_id, k.user_id, k.kiosk_code, k.kiosk_name, k.api_key_hash, k.is_active, u.is_active AS owner_active
           FROM kiosks k JOIN users u ON u.user_id = k.user_id
          WHERE k.kiosk_code = ?'
    );
    $st->execute([$code]);
    $k = $st->fetch();

    $expected = $k['api_key_hash'] ?? str_repeat('0', 64);
    $valid = hash_equals($expected, hash('sha256', $key)) && $k;

    if (!$valid) {
        usleep(300000);
        json_out(401, ['status' => 'error', 'error' => 'invalid_credentials']);
    }
    if (!(int) $k['is_active'] || !(int) $k['owner_active']) {
        json_out(403, ['status' => 'error', 'error' => 'kiosk_disabled']);
    }

    db()->prepare('UPDATE kiosks SET last_seen_at = ? WHERE kiosk_id = ?')->execute([now_utc(), $k['kiosk_id']]);
    return $k;
}
