<?php
$settings = [
    'mode' => getenv('PAYSTACK_MODE') ?: 'test',
    'secret_key' => getenv('PAYSTACK_SECRET_KEY') ?: '',
    'app_url' => getenv('APP_URL') ?: 'http://localhost/usted_hostel_mgt',
];
// This optional file is ignored by git and blocked by Apache.
if (is_file(__DIR__ . '/payment.local.php')) {
    $local = require __DIR__ . '/payment.local.php';
    if (is_array($local)) { $settings = array_replace($settings, $local); }
}
return $settings;
