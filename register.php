<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/booking_sms.php';
if (logged_in()) { redirect(home()); }
$error = $databaseError;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $name = field('full_name');
        $email = strtolower(field('email'));
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if ($name === '' || strlen($name) > 100) { throw new RuntimeException('Enter your full name (up to 100 characters).'); }
        if (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Enter a valid email address.'); }
        if (strlen($password) < 12 || strlen($password) > 72) { throw new RuntimeException('Use a password between 12 and 72 bytes.'); }
        if ($password !== ($_POST['confirm_password'] ?? null)) { throw new RuntimeException('The passwords do not match.'); }
        $mobile = normalize_mobile_number(field('mobile_number'));
        query("INSERT INTO users (full_name,email,password,mobile_number,role) VALUES (?,?,?,?,'student')", [$name, $email, password_hash($password, PASSWORD_DEFAULT), $mobile]);
        flash('Your account is ready. Sign in to choose a room.');
        redirect('login.php');
    } catch (Throwable $e) { $error = action_error($e); }
}
page_start('Create your student account');
?>
<section class="card narrow"><p class="muted">Use your own email address. Student accounts can browse rooms and manage their own bookings.</p><?php if ($error): ?><div class="alert" role="alert"><?= escape($error) ?></div><?php endif; ?>
<form method="post"><?php csrf(); ?><label for="full_name">Full name</label><input id="full_name" name="full_name" autocomplete="name" maxlength="100" required value="<?= escape(field('full_name')) ?>"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="email" maxlength="100" required value="<?= escape(field('email')) ?>"><label for="mobile_number">Mobile number (for booking confirmation SMS)</label><input id="mobile_number" name="mobile_number" type="tel" autocomplete="tel" maxlength="30" placeholder="024 123 4567" value="<?= escape(field('mobile_number')) ?>"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required aria-describedby="password-help"><p id="password-help" class="help">Use at least 12 characters. Maximum 72 bytes.</p><label for="confirm_password">Confirm password</label><input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" required><button>Create account</button></form><p><a href="login.php">Already registered? Sign in</a></p></section>
<?php page_end(); ?>
