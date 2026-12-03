<?php
require __DIR__ . '/bootstrap.php';
require_login(true);
$search = is_string($_GET['q'] ?? null) ? substr(trim($_GET['q']),0,100) : '';
$users = query("SELECT u.user_id,u.full_name,u.email,u.created_at,(SELECT COUNT(*) FROM bookings b WHERE b.user_id=u.user_id AND b.status IN ('pending','confirmed')) AS active FROM users u WHERE u.role='student' AND (u.full_name LIKE ? OR u.email LIKE ?) ORDER BY u.full_name", ['%'.$search.'%','%'.$search.'%'])->fetchAll();
page_start('Student directory');
?>
<form method="get" class="filters"><div><label for="q">Search by name or email</label><input id="q" name="q" maxlength="100" value="<?= escape($search) ?>"></div><button>Search students</button></form>
<?php if (!$users): ?><div class="empty">No students found.</div><?php else: ?><div class="table-wrap" tabindex="0" role="region" aria-label="Student directory"><table><caption>Registered students</caption><thead><tr><th>Name</th><th>Email</th><th>Active bookings</th><th>Joined</th></tr></thead><tbody><?php foreach ($users as $user): ?><tr><td><?= escape($user['full_name']) ?></td><td><?= escape($user['email']) ?></td><td><?= (int) $user['active'] ?></td><td><?= escape($user['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; page_end(); ?>
