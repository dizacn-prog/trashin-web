<?php
require __DIR__ . '/inc/bootstrap.php';
$user = require_login();
require_post('dashboard.php');

$current = (string) ($_POST['current_password'] ?? '');
$new     = (string) ($_POST['new_password'] ?? '');
$confirm = (string) ($_POST['confirm_password'] ?? '');

$st = db()->prepare('SELECT password_hash FROM users WHERE user_id = ?');
$st->execute([$user['user_id']]);
$hash = (string) $st->fetchColumn();

if (!password_verify($current, $hash)) {
    flash('danger', 'Your current password is incorrect.');
} elseif (strlen($new) < 8) {
    flash('danger', 'New password must be at least 8 characters.');
} elseif ($new !== $confirm) {
    flash('danger', 'New password and confirmation do not match.');
} elseif (password_verify($new, $hash)) {
    flash('warning', 'Your new password must be different from the current one.');
} else {
    $up = db()->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
    $up->execute([password_hash($new, PASSWORD_DEFAULT), $user['user_id']]);
    session_regenerate_id(true);
    flash('success', 'Password updated successfully.');
}

$back = $_SERVER['HTTP_REFERER'] ?? '';
redirect(str_contains($back, 'transactions.php') ? 'transactions.php' : (str_contains($back, 'kiosks.php') ? 'kiosks.php' : 'dashboard.php'));
