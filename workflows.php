<?php
// All mutations that affect availability lock the student, room, then booking.
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/booking_sms.php';

function lock_student(int $userId): void {
    if (!query('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE', [$userId])->fetch()) { throw new RuntimeException('Student not found.'); }
}
function lock_booking(int $bookingId, int $actorId, bool $admin): array {
    $booking = query('SELECT * FROM bookings WHERE booking_id = ?', [$bookingId])->fetch();
    if (!$booking || (!$admin && (int) $booking['user_id'] !== $actorId)) { throw new RuntimeException('Booking not found.'); }
    lock_student((int) $booking['user_id']);
    query('SELECT room_id FROM rooms WHERE room_id = ? FOR UPDATE', [$booking['room_id']])->fetch();
    return query('SELECT b.*, r.price_per_semester FROM bookings b JOIN rooms r ON r.room_id = b.room_id WHERE b.booking_id = ? FOR UPDATE', [$bookingId])->fetch();
}
function reserve_room(int $userId, int $roomId): void {
    global $pdo;
    $pdo->beginTransaction();
    lock_student($userId);
    $room = query('SELECT * FROM rooms WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
    if (!$room || $room['status'] !== 'available') { throw new RuntimeException('This room is not available for booking.'); }
    if (query("SELECT booking_id FROM bookings WHERE user_id = ? AND status IN ('pending','confirmed') LIMIT 1", [$userId])->fetch()) { throw new RuntimeException('You already have an active booking. Cancel it before choosing another room.'); }
    $occupied = (int) query("SELECT COUNT(*) FROM bookings WHERE room_id = ? AND status IN ('pending','confirmed')", [$roomId])->fetchColumn();
    if ($occupied >= (int) $room['capacity']) { throw new RuntimeException('This room has no spaces remaining. Please choose another room.'); }
    query('INSERT INTO bookings (user_id, room_id) VALUES (?, ?)', [$userId, $roomId]);
    $pdo->commit();
}
function change_booking(int $bookingId, int $actorId, bool $admin, string $status): void {
    global $pdo;
    $pdo->beginTransaction();
    $booking = lock_booking($bookingId, $actorId, $admin);
    if ($status === 'confirmed') {
        if (!$admin || $booking['status'] !== 'pending') { throw new RuntimeException('Only a pending booking can be confirmed by an administrator.'); }
    } elseif ($status === 'cancelled') {
        if ($booking['status'] === 'cancelled') { throw new RuntimeException('This booking is already cancelled.'); }
        if ((int) query("SELECT COUNT(*) FROM payments WHERE booking_id = ? AND payment_status IN ('pending','success')", [$bookingId])->fetchColumn() > 0) { throw new RuntimeException('This booking has a pending or verified payment. Contact the administrator to resolve it before cancellation.'); }
    } else { throw new RuntimeException('Invalid booking status.'); }
    query('UPDATE bookings SET status = ? WHERE booking_id = ?', [$status, $bookingId]);
    $pdo->commit();
}
function submit_payment(int $bookingId, int $userId, string $reference, string $method): void {
    global $pdo;
    if (strlen($reference) < 5 || strlen($reference) > 100) { throw new RuntimeException('Enter a payment reference between 5 and 100 characters.'); }
    if (!in_array($method, ['Mobile Money', 'Bank transfer', 'Cash receipt'], true)) { throw new RuntimeException('Choose a valid payment method.'); }
    $pdo->beginTransaction();
    $booking = lock_booking($bookingId, $userId, false);
    if ($booking['status'] !== 'confirmed') { throw new RuntimeException('Wait for the administrator to confirm your booking before submitting a payment.'); }
    if (query("SELECT payment_id FROM payments WHERE booking_id = ? AND payment_status IN ('pending','success')", [$bookingId])->fetch()) { throw new RuntimeException('A payment is already pending or verified for this booking.'); }
    query('INSERT INTO payments (booking_id, amount, payment_method, transaction_reference) VALUES (?, ?, ?, ?)', [$bookingId, $booking['price_per_semester'], $method, $reference]);
    $pdo->commit();
}
function review_payment(int $paymentId, string $status): void {
    global $pdo;
    if (!in_array($status, ['success', 'failed'], true)) { throw new RuntimeException('Choose a valid payment decision.'); }
    $pdo->beginTransaction();
    $payment = query('SELECT booking_id FROM payments WHERE payment_id = ?', [$paymentId])->fetch();
    if (!$payment) { throw new RuntimeException('Payment not found.'); }
    $booking = lock_booking((int) $payment['booking_id'], (int) $_SESSION['user_id'], true);
    $payment = query('SELECT * FROM payments WHERE payment_id = ? FOR UPDATE', [$paymentId])->fetch();
    if (query('SELECT payment_id FROM gateway_transactions WHERE payment_id=?', [$paymentId])->fetch()) {
        throw new RuntimeException('Online payments must be verified directly with Paystack.');
    }
    if ($payment['payment_status'] !== 'pending' || $booking['status'] !== 'confirmed') { throw new RuntimeException('Only pending payments for confirmed bookings can be reviewed.'); }
    query('UPDATE payments SET payment_status = ? WHERE payment_id = ?', [$status, $paymentId]);
    if ($status === 'success') { queue_booking_sms((int) $booking['booking_id']); }
    $pdo->commit();
    if ($status === 'success') { send_booking_sms((int) $booking['booking_id']); }
}
