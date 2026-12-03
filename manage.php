<?php
require __DIR__ . '/bootstrap.php';
require_login(true);
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $type = field('type');
        $id = (int) field('id');
        if ($type === 'hostel') {
            $name = field('hostel_name'); $location = field('location'); $description = field('description');
            $total = filter_var(field('total_rooms'), FILTER_VALIDATE_INT, ['options' => ['min_range'=>1, 'max_range'=>10000]]);
            if ($name === '' || strlen($name)>100 || $location === '' || strlen($location)>150 || strlen($description)>5000 || !$total) { throw new RuntimeException('Provide a hostel name, location, room limit (1–10000), and description up to 5000 characters.'); }
            $pdo->beginTransaction();
            if ($id) {
                if (!query('SELECT hostel_id FROM hostels WHERE hostel_id=? FOR UPDATE', [$id])->fetch()) { throw new RuntimeException('Hostel not found.'); }
                $actual = (int) query('SELECT COUNT(*) FROM rooms WHERE hostel_id=?', [$id])->fetchColumn();
                if ($total < $actual) { throw new RuntimeException('The room limit cannot be lower than the number of rooms already listed.'); }
                query('UPDATE hostels SET hostel_name=?,location=?,total_rooms=?,description=? WHERE hostel_id=?', [$name,$location,$total,$description,$id]);
            } else { query('INSERT INTO hostels (hostel_name,location,total_rooms,description) VALUES (?,?,?,?)', [$name,$location,$total,$description]); }
            $pdo->commit();
        } elseif ($type === 'room') {
            $hostelId = (int) field('hostel_id'); $number = field('room_number');
            $capacity = filter_var(field('capacity'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>100]]);
            $price = field('price'); $status = field('status');
            if ($number === '' || strlen($number)>20 || !$capacity || !preg_match('/^\d{1,7}(\.\d{1,2})?$/D', $price) || (float) $price<=0 || !in_array($status,['available','full','maintenance'],true)) { throw new RuntimeException('Provide a room number, capacity (1–100), positive price (up to two decimals) and valid status.'); }
            $pdo->beginTransaction();
            $hostel = query('SELECT * FROM hostels WHERE hostel_id=? FOR UPDATE', [$hostelId])->fetch();
            if (!$hostel) { throw new RuntimeException('Choose an existing hostel.'); }
            if (query('SELECT room_id FROM rooms WHERE hostel_id=? AND room_number=? AND room_id<>?', [$hostelId,$number,$id])->fetch()) { throw new RuntimeException('That room number already exists in this hostel.'); }
            if ($id) {
                $room = query('SELECT * FROM rooms WHERE room_id=? FOR UPDATE', [$id])->fetch();
                if (!$room || (int) $room['hostel_id'] !== $hostelId) { throw new RuntimeException('Room not found. A room cannot be moved to another hostel.'); }
                $occupied = (int) query("SELECT COUNT(*) FROM bookings WHERE room_id=? AND status IN ('pending','confirmed')", [$id])->fetchColumn();
                if ($capacity<$occupied) { throw new RuntimeException('Capacity cannot be lower than existing reservations.'); }
                $hasBookings = (int) query('SELECT COUNT(*) FROM bookings WHERE room_id=?', [$id])->fetchColumn();
                if ($hasBookings && number_format((float) $price,2,'.','') !== number_format((float) $room['price_per_semester'],2,'.','')) { throw new RuntimeException('Price is locked once a room has booking history. Add a separate room listing to offer a different price.'); }
                if ($occupied && $status === 'maintenance') { throw new RuntimeException('Resolve active bookings before marking this room for maintenance.'); }
                query('UPDATE rooms SET room_number=?,capacity=?,price_per_semester=?,status=? WHERE room_id=?', [$number,$capacity,$price,$status,$id]);
            } else {
                $count = (int) query('SELECT COUNT(*) FROM rooms WHERE hostel_id=?', [$hostelId])->fetchColumn();
                if ($count >= (int) $hostel['total_rooms']) { throw new RuntimeException('Increase the hostel room limit before adding another room.'); }
                query('INSERT INTO rooms (hostel_id,room_number,capacity,price_per_semester,status) VALUES (?,?,?,?,?)', [$hostelId,$number,$capacity,$price,$status]);
            }
            $pdo->commit();
        } else { throw new RuntimeException('Invalid management request.'); }
        flash('Accommodation details saved.'); redirect('manage.php');
    } catch (Throwable $e) { $error = action_error($e); }
}
$hostels = query('SELECT * FROM hostels ORDER BY hostel_name')->fetchAll();
$rooms = query('SELECT r.*,h.hostel_name FROM rooms r JOIN hostels h ON h.hostel_id=r.hostel_id ORDER BY h.hostel_name,r.room_number')->fetchAll();
page_start('Manage accommodation');
?>
<p class="muted">Add and update hostels and rooms. Booking and payment history is retained.</p><?php if ($error): ?><div class="alert" role="alert"><?= escape($error) ?></div><?php endif; ?>
<div class="cards"><section class="card"><h2>Add a hostel</h2><form method="post"><?php csrf(); ?><input type="hidden" name="type" value="hostel"><label for="new-hostel-name">Hostel name</label><input id="new-hostel-name" name="hostel_name" maxlength="100" required><label for="new-location">Location</label><input id="new-location" name="location" maxlength="150" required><label for="new-total">Room limit</label><input id="new-total" name="total_rooms" type="number" min="1" max="10000" required><label for="new-description">Description</label><textarea id="new-description" name="description" maxlength="5000" rows="3"></textarea><button>Add hostel</button></form></section>
<section class="card"><h2>Add a room</h2><?php if (!$hostels): ?><p>Add a hostel first.</p><?php else: ?><form method="post"><?php csrf(); ?><input type="hidden" name="type" value="room"><label for="new-hostel">Hostel</label><select id="new-hostel" name="hostel_id"><?php foreach ($hostels as $hostel): ?><option value="<?= (int) $hostel['hostel_id'] ?>"><?= escape($hostel['hostel_name']) ?></option><?php endforeach; ?></select><label for="new-number">Room number</label><input id="new-number" name="room_number" maxlength="20" required><label for="new-capacity">Student capacity</label><input id="new-capacity" name="capacity" type="number" min="1" max="100" value="4" required><label for="new-price">Semester price per student (GHS)</label><input id="new-price" name="price" type="number" min="0.01" max="9999999.99" step="0.01" required><label for="new-status">Status</label><select id="new-status" name="status"><option value="available">Available</option><option value="full">Closed to new bookings</option><option value="maintenance">Maintenance</option></select><button>Add room</button></form><?php endif; ?></section></div>
<h2>Existing hostels</h2><div class="cards"><?php foreach ($hostels as $hostel): $id=(int) $hostel['hostel_id']; ?><details class="card"><summary><?= escape($hostel['hostel_name']) ?> <span class="muted">Edit</span></summary><form method="post"><?php csrf(); ?><input type="hidden" name="type" value="hostel"><input type="hidden" name="id" value="<?= $id ?>"><label for="h-name-<?= $id ?>">Hostel name</label><input id="h-name-<?= $id ?>" name="hostel_name" maxlength="100" required value="<?= escape($hostel['hostel_name']) ?>"><label for="h-location-<?= $id ?>">Location</label><input id="h-location-<?= $id ?>" name="location" maxlength="150" required value="<?= escape($hostel['location']) ?>"><label for="h-total-<?= $id ?>">Room limit</label><input id="h-total-<?= $id ?>" name="total_rooms" type="number" min="1" max="10000" required value="<?= (int) $hostel['total_rooms'] ?>"><label for="h-desc-<?= $id ?>">Description</label><textarea id="h-desc-<?= $id ?>" name="description" maxlength="5000" rows="3"><?= escape($hostel['description']) ?></textarea><button>Save hostel</button></form></details><?php endforeach; ?></div>
<h2>Existing rooms</h2><div class="cards"><?php foreach ($rooms as $room): $id=(int) $room['room_id']; ?><details class="card"><summary><?= escape($room['hostel_name'] . ' / ' . $room['room_number']) ?> <span class="muted">Edit</span></summary><form method="post"><?php csrf(); ?><input type="hidden" name="type" value="room"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="hostel_id" value="<?= (int) $room['hostel_id'] ?>"><label for="r-number-<?= $id ?>">Room number</label><input id="r-number-<?= $id ?>" name="room_number" maxlength="20" required value="<?= escape($room['room_number']) ?>"><label for="r-capacity-<?= $id ?>">Student capacity</label><input id="r-capacity-<?= $id ?>" name="capacity" type="number" min="1" max="100" required value="<?= (int) $room['capacity'] ?>"><label for="r-price-<?= $id ?>">Semester price per student (GHS)</label><input id="r-price-<?= $id ?>" name="price" type="number" min="0.01" max="9999999.99" step="0.01" required value="<?= escape($room['price_per_semester']) ?>"><label for="r-status-<?= $id ?>">Status</label><select id="r-status-<?= $id ?>" name="status"><?php foreach (['available'=>'Available','full'=>'Closed to new bookings','maintenance'=>'Maintenance'] as $value=>$label): ?><option value="<?= $value ?>" <?= $room['status']===$value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select><button>Save room</button></form></details><?php endforeach; ?></div>
<?php page_end(); ?>
