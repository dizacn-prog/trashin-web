<?php
// GET or POST. Lets the kiosk check that its Kiosk ID + key are accepted.
require __DIR__ . '/_kiosk_auth.php';
$k = authenticate_kiosk();
json_out(200, ['status' => 'ok', 'kiosk_code' => $k['kiosk_code'], 'kiosk_name' => $k['kiosk_name']]);
