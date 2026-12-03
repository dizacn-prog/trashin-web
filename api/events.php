<?php
// POST /api/events.php  - the kiosk sends one finished sort.
require __DIR__ . '/_kiosk_auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    json_out(405, ['status' => 'error', 'error' => 'method_not_allowed']);
}

$kiosk = authenticate_kiosk();               // stops here unless Kiosk ID + key match

$raw = file_get_contents('php://input', false, null, 0, 16385);
if ($raw === false || strlen($raw) > 16384) {
    json_out(413, ['status' => 'error', 'error' => 'payload_too_large']);
}
$in = json_decode($raw, true);
if (!is_array($in)) {
    json_out(400, ['status' => 'error', 'error' => 'invalid_json']);
}

// Optional body kiosk_code must agree with the authenticated kiosk.
if (isset($in['kiosk_code']) && strtoupper(trim((string) $in['kiosk_code'])) !== $kiosk['kiosk_code']) {
    json_out(403, ['status' => 'error', 'error' => 'kiosk_mismatch']);
}

$eventId = isset($in['event_id']) && is_string($in['event_id']) ? trim($in['event_id']) : '';
if ($eventId === '' || strlen($eventId) > 100) {
    json_out(422, ['status' => 'error', 'error' => 'invalid_event_id']);
}

$pdo = db();

// Duplicate? (the kiosk retries until it gets a 2xx)
$st = $pdo->prepare('SELECT transaction_id, kiosk_id FROM waste_transactions WHERE event_id = ?');
$st->execute([$eventId]);
if ($dup = $st->fetch()) {
    if ((int) $dup['kiosk_id'] !== (int) $kiosk['kiosk_id']) {
        json_out(409, ['status' => 'error', 'error' => 'event_id_belongs_to_another_kiosk']);
    }
    json_out(200, ['status' => 'duplicate', 'transaction_id' => (int) $dup['transaction_id']]);
}

// Category
$st = $pdo->prepare('SELECT * FROM waste_categories WHERE category_key = ? AND is_active = 1');
$st->execute([(string) ($in['category_key'] ?? '')]);
$category = $st->fetch();
if (!$category) {
    json_out(422, ['status' => 'error', 'error' => 'invalid_category']);
}

// Confidence
$confidence = null;
if (isset($in['confidence'])) {
    if (!is_numeric($in['confidence']) || (float) $in['confidence'] < 0 || (float) $in['confidence'] > 1) {
        json_out(422, ['status' => 'error', 'error' => 'invalid_confidence']);
    }
    $confidence = (float) $in['confidence'];
}

// When the kiosk finished (UTC). Fall back to now if missing / absurd.
$completedAt = now_utc();
if (!empty($in['completed_at']) && is_string($in['completed_at'])) {
    try {
        $dt = new DateTimeImmutable($in['completed_at']);
        $ts = $dt->getTimestamp();
        if ($ts <= time() + 600 && $ts > time() - 86400 * 365) {
            $completedAt = gmdate('Y-m-d H:i:s', $ts);
        }
    } catch (Throwable $e) {
    }
}

// The OWNER's current rate decides the peso value.
$st = $pdo->prepare(
    'SELECT rate_id, rate_amount, unit FROM junkshop_rates
      WHERE user_id = ? AND category_id = ? AND is_active = 1
      ORDER BY effective_from DESC, rate_id DESC LIMIT 1'
);
$st->execute([$kiosk['user_id'], $category['category_id']]);
$rate = $st->fetch() ?: null;

try {
    $tx = build_transaction($category, $in, $rate);
} catch (InvalidArgumentException $e) {
    json_out(422, ['status' => 'error', 'error' => 'invalid_data', 'detail' => $e->getMessage()]);
}

try {
    $pdo->prepare(
        'INSERT INTO waste_transactions
            (event_id, user_id, kiosk_id, category_id, rate_id, quantity, unit, estimated_value,
             weight_before, weight_after, measured_weight, measurement_status, confidence,
             status_message, completed_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $eventId, $kiosk['user_id'], $kiosk['kiosk_id'], $category['category_id'], $tx['rate_id'],
        $tx['quantity'], $tx['unit'], $tx['estimated_value'],
        $tx['weight_before'], $tx['weight_after'], $tx['measured_weight'], $tx['measurement_status'],
        $confidence, $tx['status_message'], $completedAt,
    ]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {          // lost a race with a retry
        json_out(200, ['status' => 'duplicate']);
    }
    error_log('events insert failed: ' . $e->getMessage());
    json_out(500, ['status' => 'error', 'error' => 'server_error']);
}

json_out(201, [
    'status'             => 'ok',
    'transaction_id'     => (int) $pdo->lastInsertId(),
    'estimated_value'    => $tx['estimated_value'],
    'measurement_status' => $tx['measurement_status'],
]);
