<?php
require __DIR__ . '/bootstrap.php';
if (logged_in()) { redirect(home()); }
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$error = $databaseError;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (($_SESSION['login_blocked_until'] ?? 0) > time()) {
        $error = 'Too many sign-in attempts. Please wait five minutes before trying again.';
    } elseif (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        $error = 'Your session expired. Please try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter a valid email address and password.';
    } elseif ($pdo) {
        try {
            $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            if ($user && password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                unset($_SESSION['login_failures'], $_SESSION['login_blocked_until']);
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];
                header('Location: ' . ($user['role'] === 'admin' ? 'admin_dashboard.php' : 'student_dashboard.php'));
                exit;
            }
            $error = 'Invalid email or password.';
            $_SESSION['login_failures'] = ($_SESSION['login_failures'] ?? 0) + 1;
            if ($_SESSION['login_failures'] >= 8) { $_SESSION['login_blocked_until'] = time() + 300; $_SESSION['login_failures'] = 0; }
        } catch (PDOException $e) {
            error_log('Hostel login: ' . $e->getMessage());
            $error = 'Unable to sign in. Please check that the database tables have been imported.';
        }
    }
}

?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Sign in | USTED Hostels</title><link rel="stylesheet" href="styles.css"></head>
<body class="login-page"><main class="login-layout">
<section class="intro"><a class="brand" href="login.php">USTED <span>HOSTEL MANAGEMENT</span></a><div><p class="eyebrow">YOUR CAMPUS. YOUR HOME.</p><h1>A place to settle.<br>A space to thrive.</h1><p>Manage your hostel stay, room bookings and payments in one place.</p></div><p class="intro-footer">A better stay starts here.</p></section>
<section class="form-panel" aria-labelledby="login-heading"><div><p class="eyebrow">WELCOME BACK</p><h2 id="login-heading">Sign in to your account</h2><p class="muted">Enter your details to access your hostel portal.</p>
<?php if (isset($_SESSION['flash'])): ?><div class="notice" role="status"><?= escape($_SESSION['flash']) ?></div><?php unset($_SESSION['flash']); endif; ?>
<?php if ($error): ?><div class="alert" role="alert"><?= escape($error) ?></div><?php endif; ?>
<form method="post" action="login.php"><input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="username" placeholder="you@example.com" required maxlength="100" value="<?= escape($email) ?>"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required><button type="submit">Sign in &rarr;</button></form><p class="help">New student? <a href="register.php">Create an account</a>. For other help, contact your hostel administrator.</p></div></section>
</main></body></html>

