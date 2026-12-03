<?php
require __DIR__ . '/workflows.php';
require_login();
$admin = $_SESSION['role'] === 'admin';
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        change_booking((int) field('booking_id'), (int) $_SESSION['user_id'], $admin, field('status'));
        flash('Booking updated.'); redirect('bookings.php');
    } catch (Throwable $e) { $error = action_error($e); }
}
$bookings = query('SELECT b.*, u.full_name, u.email, h.hostel_name, r.room_number, r.price_per_semester FROM bookings b JOIN users u ON u.user_id=b.user_id JOIN rooms r ON r.room_id=b.room_id JOIN hostels h ON h.hostel_id=r.hostel_id' . ($admin ? '' : ' WHERE b.user_id=?') . ' ORDER BY b.booking_id DESC', $admin ? [] : [$_SESSION['user_id']])->fetchAll();
page_start($admin ? 'Manage bookings' : 'Your bookings');
?>
<p class="muted"><?= $admin ? 'Confirm requests or cancel unpaid bookings. Pending requests reserve room capacity.' : 'Once your booking is confirmed, submit your payment reference from the Payments page.' ?></p><?php if ($error): ?><div class="alert" role="alert"><?= escape($error) ?></div><?php endif; ?>
<?php if (!$bookings): ?><div class="empty">No bookings yet. <a href="rooms.php">Browse available rooms</a>.</div><?php endif; ?>
<div class="cards"><?php foreach ($bookings as $booking): ?><article class="card"><p class="eyebrow">BOOKING #<?= (int) $booking['booking_id'] ?></p><?php hall_logo($booking['hostel_name']); ?><h2><?= escape($booking['hostel_name']) ?></h2><p>Room <?= escape($booking['room_number']) ?> &middot; <?= escape(money($booking['price_per_semester'])) ?></p><?php if ($admin): ?><p><?= escape($booking['full_name']) ?><br><?= escape($booking['email']) ?></p><?php endif; ?><p>Requested <?= escape($booking['booking_date']) ?></p><span class="badge"><?= escape($booking['status']) ?></span><?php if ($booking['status'] !== 'cancelled'): ?><form method="post" class="actions"><?php csrf(); ?><input type="hidden" name="booking_id" value="<?= (int) $booking['booking_id'] ?>"><?php if ($admin && $booking['status'] === 'pending'): ?><button name="status" value="confirmed">Confirm</button><?php endif; ?><button class="secondary" name="status" value="cancelled">Cancel booking</button></form><?php endif; ?></article><?php endforeach; ?></div>
<?php page_end(); ?>
