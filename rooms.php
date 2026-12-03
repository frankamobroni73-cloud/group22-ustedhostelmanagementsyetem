<?php
require __DIR__ . '/workflows.php';
require_login();
$admin = $_SESSION['role'] === 'admin';
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        if ($admin) { throw new RuntimeException('Room bookings are available to student accounts.'); }
        reserve_room((int) $_SESSION['user_id'], (int) field('room_id'));
        flash('Your room request was submitted. An administrator will review it.');
        redirect('bookings.php');
    } catch (Throwable $e) { $error = action_error($e); }
}
$hostels = query('SELECT * FROM hostels ORDER BY hostel_name')->fetchAll();
$selected = is_string($_GET['hostel'] ?? null) ? (int) $_GET['hostel'] : 0;
$params = $selected ? [$selected] : [];
$rooms = query("SELECT r.*, h.hostel_name, h.location, h.description, (SELECT COUNT(*) FROM bookings b WHERE b.room_id=r.room_id AND b.status IN ('pending','confirmed')) AS occupied FROM rooms r JOIN hostels h ON h.hostel_id=r.hostel_id" . ($selected ? ' WHERE h.hostel_id=?' : '') . ' ORDER BY h.hostel_name,r.room_number', $params)->fetchAll();
page_start('Find your room');
?>
<p class="muted">Prices are per student, per semester. Pending and confirmed bookings both reserve a space.</p>
<?php if ($error): ?><div class="alert" role="alert"><?= escape($error) ?></div><?php endif; ?>
<form method="get" class="filters"><div><label for="hostel">Hostel</label><select id="hostel" name="hostel"><option value="0">All hostels</option><?php foreach ($hostels as $hostel): ?><option value="<?= (int) $hostel['hostel_id'] ?>" <?= $selected === (int) $hostel['hostel_id'] ? 'selected' : '' ?>><?= escape($hostel['hostel_name']) ?></option><?php endforeach; ?></select></div><button>Filter rooms</button></form>
<div class="cards"><?php foreach ($rooms as $room): $spaces = max(0, (int) $room['capacity'] - (int) $room['occupied']); ?><article class="card"><?php hall_logo($room['hostel_name']); ?><p class="eyebrow"><?= escape($room['hostel_name']) ?></p><h2>Room <?= escape($room['room_number']) ?></h2><p><?= escape($room['location']) ?></p><p><?= escape($room['description']) ?></p><p class="price"><?= escape(money($room['price_per_semester'])) ?><small> / semester</small></p><p><?= (int) $room['capacity'] ?> students per room &middot; <?= $spaces ?> spaces left</p><span class="badge"><?= escape($room['status'] === 'available' && !$spaces ? 'full' : $room['status']) ?></span><?php if (!$admin && $room['status'] === 'available' && $spaces): ?><form method="post"><?php csrf(); ?><input type="hidden" name="room_id" value="<?= (int) $room['room_id'] ?>"><button>Request this room</button></form><?php endif; ?></article><?php endforeach; ?></div>
<?php if (!$rooms): ?><div class="empty">No rooms match this hostel. Try another hostel or contact the administrator.</div><?php endif; page_end(); ?>
