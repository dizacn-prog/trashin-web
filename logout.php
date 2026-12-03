<?php
require __DIR__ . '/inc/bootstrap.php';
require_post('login.php');
logout_user();
header('Location: ' . u('login.php'));
exit;
