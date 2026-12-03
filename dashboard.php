<?php
require __DIR__ . '/bootstrap.php';
require_login();
if (isset($requiredRole) && $_SESSION['role'] !== $requiredRole) { redirect(home()); }
$admin = $_SESSION['role'] === 'admin';
$hostels = query('SELECT COUNT(*) FROM hostels')->fetchColumn();
$rooms = query('SELECT COUNT(*) FROM rooms')->fetchColumn();
$active = query("SELECT COUNT(*) FROM bookings WHERE status IN ('pending','confirmed')" . ($admin ? '' : ' AND user_id = ?'), $admin ? [] : [$_SESSION['user_id']])->fetchColumn();
$paid = query("SELECT COALESCE(SUM(p.amount-COALESCE(f.amount_minor,0)/100),0) FROM payments p JOIN bookings b ON b.booking_id=p.booking_id LEFT JOIN refunds f ON f.payment_id=p.payment_id AND f.status='processed' WHERE p.payment_status='success'" . ($admin ? '' : ' AND b.user_id = ?'), $admin ? [] : [$_SESSION['user_id']])->fetchColumn();
page_start('Welcome, ' . $_SESSION['full_name']);
?>
<p class="muted">Your hostel stay, organised in one place.</p>
<div class="cards stats"><article class="card"><span>Hostels</span><strong><?= escape($hostels) ?></strong></article><article class="card"><span>Rooms</span><strong><?= escape($rooms) ?></strong></article><article class="card"><span><?= $admin ? 'Active bookings' : 'Your active bookings' ?></span><strong><?= escape($active) ?></strong></article><article class="card"><span>Payments after refunds</span><strong><?= escape(money($paid)) ?></strong></article></div>
<div class="cards"><article class="card"><h2><?= $admin ? 'Manage accommodation' : 'Find your room' ?></h2><p>Explore hostels, room prices and available spaces.</p><a class="button" href="rooms.php">Browse rooms</a></article><article class="card"><h2>Bookings and payments</h2><p><?= $admin ? 'Review booking requests and verify submitted payment references.' : 'Track your booking, then submit your payment reference after confirmation.' ?></p><a class="button secondary" href="bookings.php">View bookings</a></article></div>
<?php page_end(); ?>
