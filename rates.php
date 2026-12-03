<?php
require __DIR__ . '/inc/bootstrap.php';
$user = require_login();
require_post('dashboard.php');

const RATE_UNITS = ['plastic_bottle' => 'kg', 'tin_can' => 'kg', 'glass_bottle' => 'piece'];
$back = 'dashboard.php?open_rates=1';
$uid = (int) $user['user_id'];

$key   = trim((string) ($_POST['category_key'] ?? ''));
$input = trim((string) ($_POST['rate_amount'] ?? ''));

if (!isset(RATE_UNITS[$key])) {
    flash('rate-danger', 'Invalid waste category selected.');
    redirect($back);
}

$st = db()->prepare('SELECT category_id, category_name FROM waste_categories WHERE category_key = ? AND is_active = 1');
$st->execute([$key]);
$cat = $st->fetch();
if (!$cat) {
    flash('rate-danger', 'The selected waste category is unavailable.');
    redirect($back);
}

if (!preg_match('/^\d{1,8}(\.\d{1,4})?$/', $input) || (float) $input <= 0) {
    flash('rate-danger', 'Please enter a valid rate greater than zero.');
    redirect($back);
}
$amount = round((float) $input, 2);
if ($amount <= 0 || $amount > 99999999.99) {
    flash('rate-danger', 'Please enter a valid rate greater than zero.');
    redirect($back);
}

$unit = RATE_UNITS[$key];
$pdo = db();

$st = $pdo->prepare('SELECT rate_id, rate_amount, unit FROM junkshop_rates WHERE user_id = ? AND category_id = ? AND is_active = 1');
$st->execute([$uid, $cat['category_id']]);
$active = $st->fetchAll();

if (count($active) === 1 && abs((float) $active[0]['rate_amount'] - $amount) < 0.005 && $active[0]['unit'] === $unit) {
    flash('rate-warning', 'The entered rate is already the current rate.');
    redirect($back);
}

try {
    $pdo->beginTransaction();
    $now = now_utc();
    $pdo->prepare('UPDATE junkshop_rates SET is_active = 0, effective_to = ? WHERE user_id = ? AND category_id = ? AND is_active = 1')
        ->execute([$now, $uid, $cat['category_id']]);
    $pdo->prepare('INSERT INTO junkshop_rates (user_id, category_id, rate_amount, unit, effective_from, is_active) VALUES (?, ?, ?, ?, ?, 1)')
        ->execute([$uid, $cat['category_id'], $amount, $unit, $now]);
    $pdo->commit();
    flash('rate-success', $cat['category_name'] . ' rate updated successfully.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('rate update failed: ' . $e->getMessage());
    flash('rate-danger', 'Unable to save the new rate. Please try again.');
}
redirect($back);
