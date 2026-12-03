<?php

function normalize_mobile_number(string $input): ?string {
    $number = preg_replace('/[\s()-]+/', '', $input);
    if ($number === '') { return null; }
    if (preg_match('/^0[0-9]{9}$/D', $number)) {
        return '233' . substr($number, 1);
    }
    if (preg_match('/^(?:\+?233[0-9]{9}|\+[1-9][0-9]{7,14})$/D', $number)) {
        return ltrim($number, '+');
    }
    throw new RuntimeException('Enter a Ghanaian mobile number or an international number starting with +.');
}

function queue_booking_sms(int $bookingId): void {
    $room = query('SELECT h.hostel_name, r.room_number FROM bookings b
        JOIN rooms r ON r.room_id = b.room_id JOIN hostels h ON h.hostel_id = r.hostel_id
        WHERE b.booking_id = ?', [$bookingId])->fetch();
    $message = "You have successfully booked {$room['hostel_name']}, Room {$room['room_number']}. Your payment has been confirmed.";
    query('INSERT INTO booking_confirmations (booking_id, message) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE booking_id = booking_confirmations.booking_id', [$bookingId, $message]);
}

function send_booking_sms(int $bookingId, ?callable $transport = null): void {
    $clientId = getenv('HUBTEL_SMS_CLIENT_ID');
    $secret = getenv('HUBTEL_SMS_CLIENT_SECRET');
    $sender = getenv('HUBTEL_SMS_SENDER_ID');
    if (!$transport && (!$clientId || !$secret || !$sender || !function_exists('curl_init'))) { return; }

    try {
        $sms = query("SELECT c.message, u.mobile_number FROM booking_confirmations c
            JOIN bookings b ON b.booking_id = c.booking_id JOIN users u ON u.user_id = b.user_id
            WHERE c.booking_id = ? AND c.status = 'pending' AND b.status = 'confirmed'", [$bookingId])->fetch();
        if (empty($sms['mobile_number'])) { return; }
        // Claim the message before contacting Hubtel so concurrent payment checks cannot send it twice.
        if (!query("UPDATE booking_confirmations SET status = 'sending'
            WHERE booking_id = ? AND status = 'pending'", [$bookingId])->rowCount()) { return; }

        $payload = ['From' => $sender, 'To' => $sms['mobile_number'], 'Content' => $sms['message']];
        if ($transport) {
            [$code, $response] = $transport($payload);
        } else {
            $request = curl_init('https://sms.hubtel.com/v1/messages/send');
            curl_setopt_array($request, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
                CURLOPT_USERPWD => $clientId . ':' . $secret,
                CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 8,
            ]);
            $raw = curl_exec($request);
            $code = curl_getinfo($request, CURLINFO_HTTP_CODE);
            curl_close($request);
            $response = is_string($raw) ? json_decode($raw, true) : null;
        }
        $messageId = $response['messageId'] ?? null;
        $accepted = $code >= 200 && $code < 300 && (string) ($response['status'] ?? '') === '0'
            && is_string($messageId) && $messageId !== '';
        $status = $accepted ? 'accepted' : 'unknown';
        if ($code >= 400 && $code < 500 && $code !== 408) { $status = 'rejected'; }
        query('UPDATE booking_confirmations SET status = ?, provider_message_id = ? WHERE booking_id = ?',
            [$status, $accepted ? $messageId : null, $bookingId]);
        if (!$accepted) { error_log("Booking SMS #{$bookingId}: {$status} (HTTP {$code})."); }
    } catch (Throwable $e) {
        error_log("Booking SMS #{$bookingId}: dispatch could not complete.");
    }
}
