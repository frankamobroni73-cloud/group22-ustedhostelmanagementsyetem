<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/booking_sms.php';
require_login();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $user = query('SELECT * FROM users WHERE user_id=?', [$_SESSION['user_id']])->fetch();
        $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        if (!password_verify($current,$user['password'])) { throw new RuntimeException('Your current password is incorrect.'); }
        $name = field('full_name'); $email = strtolower(field('email'));
        if ($name === '' || strlen($name)>100 || strlen($email)>100 || !filter_var($email,FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Enter a full name (up to 100 characters) and valid email address.'); }
        $new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        if ($new !== '' && (strlen($new)<12 || strlen($new)>72)) { throw new RuntimeException('The new password must be between 12 and 72 bytes.'); }
        if ($new !== ($_POST['confirm_password'] ?? '')) { throw new RuntimeException('The new passwords do not match.'); }
        $mobile = isset($_POST['mobile_number']) ? normalize_mobile_number(field('mobile_number')) : $user['mobile_number'];
        query('UPDATE users SET full_name=?,email=?,password=?,mobile_number=? WHERE user_id=?', [$name,$email,$new !== '' ? password_hash($new,PASSWORD_DEFAULT) : $user['password'],$mobile,$_SESSION['user_id']]);
        $_SESSION['full_name']=$name;
        session_regenerate_id(true);
        $_SESSION['csrf']=bin2hex(random_bytes(32));
        flash('Your account details have been updated.'); redirect('profile.php');
    } catch (Throwable $e) { $error = action_error($e); }
}
$user = query('SELECT full_name,email,mobile_number FROM users WHERE user_id=?', [$_SESSION['user_id']])->fetch();
page_start('My account');
?>
<section class="card narrow"><?php if ($error): ?><div class="alert" role="alert"><?= escape($error) ?></div><?php endif; ?><form method="post"><?php csrf(); ?><label for="full_name">Full name</label><input id="full_name" name="full_name" autocomplete="name" maxlength="100" required value="<?= escape($user['full_name']) ?>"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" maxlength="100" required value="<?= escape($user['email']) ?>"><label for="mobile_number">Mobile number (for booking confirmation SMS)</label><input id="mobile_number" name="mobile_number" type="tel" autocomplete="tel" maxlength="30" placeholder="024 123 4567" value="<?= escape($user['mobile_number'] ? '+' . $user['mobile_number'] : '') ?>"><label for="current_password">Current password</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required><label for="new_password">New password (optional)</label><input id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="12" maxlength="72" aria-describedby="password-help"><p id="password-help" class="help">Leave blank to keep your password. New passwords must contain at least 12 characters (maximum 72 bytes).</p><label for="confirm_password">Confirm new password</label><input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password"><button>Save account details</button></form></section>
<?php page_end(); ?>
