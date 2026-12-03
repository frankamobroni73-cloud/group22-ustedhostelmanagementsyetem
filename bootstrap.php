<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('GATEWAY_WEBHOOK_REQUEST') && session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(['httponly' => true, 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite' => 'Lax', 'path' => '/']);
    session_start();
}
$_SESSION ??= [];
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; base-uri 'self'; form-action 'self' https://checkout.paystack.com; frame-ancestors 'none'");
require_once __DIR__ . '/db.php';
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
set_exception_handler(function (Throwable $e): void {
    global $pdo;
    if ($pdo && $pdo->inTransaction()) { $pdo->rollBack(); }
    error_log((string) $e);
    http_response_code(503);
    page_start('Service unavailable');
    echo '<div class="alert" role="alert">We could not load this page. Please try again later or contact your hostel administrator.</div>';
    page_end();
});

function escape($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function hall_logo(string $hallName): void {
    $logos = [
        'atwima hall' => ['Atwima logo.jpeg', 'Atwima Hall logo', 338, 220],
        'autonomy hall' => ['Autonomy logo.jpeg', 'Autonomy Hall logo', 220, 220],
        'villa hall' => ['Villa Hostel.jpeg', 'Villa Hall logo', 1024, 559],
        'villa hostel' => ['Villa Hostel.jpeg', 'Villa Hall logo', 1024, 559],
        'opoku ware ii' => ['Opoku Ware II.jpeg', 'Opoku Ware II Hall logo', 220, 220],
        'opoku ware ii hall' => ['Opoku Ware II.jpeg', 'Opoku Ware II Hall logo', 220, 220],
    ];
    $key = strtolower(preg_replace('/\s+/', ' ', trim($hallName)));
    if (!isset($logos[$key])) { return; }
    [$filename, $alt, $width, $height] = $logos[$key];
    echo '<img class="hall-logo" src="images/' . rawurlencode($filename) . '" alt="' . escape($alt) . '" width="' . $width . '" height="' . $height . '" loading="lazy">';
}
function field(string $key): string { return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : ''; }
function query(string $sql, array $params = []): PDOStatement {
    global $pdo;
    if (!$pdo) { throw new RuntimeException('The database is unavailable. Please try again later.'); }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}
function redirect(string $path): void { header('Location: ' . $path, true, 303); exit; }
function home(): string { return ($_SESSION['role'] ?? '') === 'admin' ? 'admin_dashboard.php' : 'student_dashboard.php'; }
function csrf(): void { echo '<input type="hidden" name="csrf" value="' . escape($_SESSION['csrf']) . '">'; }
function verify_csrf(): void {
    if (!hash_equals($_SESSION['csrf'], field('csrf'))) { throw new RuntimeException('Your session expired. Refresh the page and try again.'); }
}
function logged_in(): bool { return !empty($_SESSION['user_id']); }
function require_login(bool $admin = false): void {
    if (!logged_in()) { redirect('login.php'); }
    try {
        $user = query('SELECT full_name, role FROM users WHERE user_id = ?', [$_SESSION['user_id']])->fetch();
    } catch (Throwable $e) {
        error_log($e->getMessage());
        http_response_code(503);
        page_start('Service unavailable');
        echo '<div class="alert" role="alert">The hostel service is temporarily unavailable. Please try again later.</div>';
        page_end(); exit;
    }
    if (!$user) { $_SESSION = []; redirect('login.php'); }
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['role'] = $user['role'];
    if ($admin && $user['role'] !== 'admin') { http_response_code(403); page_start('Access denied'); echo '<p>This page is available to administrators only.</p>'; page_end(); exit; }
}
function flash(string $message): void { $_SESSION['flash'] = $message; }
function money($amount): string { return 'GHS ' . number_format((float) $amount, 2); }
function page_start(string $title): void {
    $admin = ($_SESSION['role'] ?? '') === 'admin';
    $current = basename($_SERVER['SCRIPT_NAME']);
    $showAdminLogo = $admin && in_array($current, ['admin_dashboard.php', 'dashboard.php'], true);
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= escape($title) ?> | USTED Hostels</title><link rel="stylesheet" href="styles.css"><link rel="stylesheet" href="theme.css"></head><body class="workspace-page"><a class="skip-link" href="#content">Skip to content</a><div class="dashboard"><header class="topbar"><a class="brand<?= $showAdminLogo ? ' brand-with-logo' : '' ?>" href="<?= escape(home()) ?>"><?php if ($showAdminLogo): ?><img class="admin-logo" src="images/usted%20logo.jpeg" alt="AMMUSTED logo" width="108" height="72"><div>USTED <span>HOSTEL MANAGEMENT</span></div><?php else: ?>USTED <span>HOSTEL MANAGEMENT</span><?php endif; ?></a><?php if (logged_in()): ?><form method="post" action="logout.php"><?php csrf(); ?><button class="secondary">Sign out</button></form><?php else: ?><a href="login.php">Sign in</a><?php endif; ?></header><?php if (logged_in()): ?><nav class="nav" aria-label="Main navigation"><?php
    $links = [home() => 'Overview', 'rooms.php' => 'Rooms', 'bookings.php' => 'Bookings', 'payments.php' => 'Payments', 'refunds.php' => 'Refunds', 'profile.php' => 'My account'];
    if ($admin) { $links['manage.php'] = 'Manage hostels'; $links['users.php'] = 'Students'; }
    foreach ($links as $url => $label) { ?><a href="<?= escape($url) ?>" <?= $current === $url ? 'aria-current="page"' : '' ?>><?= escape($label) ?></a><?php } ?></nav><?php endif; ?><main id="content"><p class="eyebrow"><?= $admin ? 'ADMINISTRATOR' : 'STUDENT' ?> PORTAL</p><h1><?= escape($title) ?></h1><?php
    if (isset($_SESSION['flash'])) { echo '<div class="notice" role="status">' . escape($_SESSION['flash']) . '</div>'; unset($_SESSION['flash']); }
}
function page_end(): void { echo '</main><footer class="site-footer">USTED Hostel Management &middot; Need help? Contact your hostel administrator.</footer></div></body></html>'; }
function show_error(?string $error): void { if ($error) { echo '<div class="alert" role="alert">' . escape($error) . '</div>'; } }
function action_error(Throwable $e): string {
    global $pdo;
    if ($pdo && $pdo->inTransaction()) { $pdo->rollBack(); }
    if ($e instanceof PDOException) { error_log($e->getMessage()); return $e->getCode() === '23000' ? 'That email, room number or payment reference is already in use.' : 'The request could not be completed. Please try again.'; }
    return $e->getMessage();
}
