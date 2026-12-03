<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/booking_sms.php';

$pending = query("SELECT c.booking_id FROM booking_confirmations c
    JOIN bookings b ON b.booking_id = c.booking_id JOIN users u ON u.user_id = b.user_id
    WHERE c.status = 'pending' AND b.status = 'confirmed' AND u.mobile_number IS NOT NULL
    ORDER BY c.booking_id LIMIT 100")->fetchAll();
foreach ($pending as $message) {
    send_booking_sms((int) $message['booking_id']);
}
