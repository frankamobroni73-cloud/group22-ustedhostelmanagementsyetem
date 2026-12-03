<?php
require __DIR__ . '/payment_gateway.php';
require_login();
$admin = $_SESSION['role'] === 'admin';
$client = new PaystackClient();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $action = field('action');
        if ($action === 'checkout') {
            if ($admin) { throw new RuntimeException('Use a student account to pay a booking.'); }
            $url = start_checkout((int)field('booking_id'),(int)$_SESSION['user_id'],$client);
            redirect($url);
        } elseif ($action === 'check') {
            $payment = online_payment((int)field('payment_id'));
            $owner = query('SELECT user_id FROM bookings WHERE booking_id=?',[$payment['booking_id']])->fetchColumn();
            if (!$admin && (int)$owner !== (int)$_SESSION['user_id']) { throw new RuntimeException('Payment not found.'); }
            flash(reconcile_payment((int)$payment['payment_id'],$client));
        } elseif ($action === 'refund') {
            request_refund((int)field('payment_id'),(int)$_SESSION['user_id'],$admin,field('reason'));
            flash('Your full-refund request was submitted for administrator approval.');
        } elseif ($admin) {
            review_payment((int)field('payment_id'),field('status'));
            flash('Payment review saved.');
        } else {
            submit_payment((int)field('booking_id'),(int)$_SESSION['user_id'],field('reference'),field('method'));
            flash('Payment reference submitted for verification.');
        }
        redirect('payments.php');
    } catch (Throwable $e) { $error = action_error($e); }
}
$payments = query('SELECT p.*,u.full_name,h.hostel_name,r.room_number,g.state AS gateway_state,g.mode AS gateway_mode,g.checkout_url,f.status AS refund_status FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN users u ON u.user_id=b.user_id JOIN rooms r ON r.room_id=b.room_id JOIN hostels h ON h.hostel_id=r.hostel_id LEFT JOIN gateway_transactions g ON g.payment_id=p.payment_id LEFT JOIN refunds f ON f.payment_id=p.payment_id' . ($admin ? '' : ' WHERE b.user_id=?') . ' ORDER BY p.payment_id DESC', $admin ? [] : [$_SESSION['user_id']])->fetchAll();
$eligible = $admin ? [] : query("SELECT b.booking_id,h.hostel_name,r.room_number,r.price_per_semester FROM bookings b JOIN rooms r ON r.room_id=b.room_id JOIN hostels h ON h.hostel_id=r.hostel_id WHERE b.user_id=? AND b.status='confirmed' AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.booking_id=b.booking_id AND p.payment_status IN ('pending','success'))", [$_SESSION['user_id']])->fetchAll();
page_start($admin ? 'Manage payments' : 'Your payments');
?>
<div class="notice"><?= $client->settings['mode'] === 'test' ? '<strong>Paystack test mode.</strong> Test checkout does not move real money. ' : '<strong>Live payments.</strong> ' ?><?= $admin ? 'Online payments are verified directly with Paystack. Verify offline references against your financial records.' : 'Pay securely through Paystack, or submit a reference for a payment made separately.' ?> <a href="refunds.php">View refund requests</a>.</div>
<?php if (!$client->ready()): ?><div class="alert"><?= $admin ? 'Online checkout is awaiting Paystack configuration. Configure the test secret key and application URL using PAYMENTS.md.' : 'Online payments are currently unavailable. Contact your hostel administrator or submit a reference for a payment made separately.' ?></div><?php endif; ?>
<?php show_error($error); ?>
<?php if ($eligible): ?><div class="cards"><section class="card"><h2>Pay online</h2><p class="muted">Continue to Paystack to choose an available payment method. The full semester amount is set by your booking.</p><form method="post"><?php csrf(); ?><input type="hidden" name="action" value="checkout"><label for="online_booking">Confirmed booking</label><select id="online_booking" name="booking_id" required><?php foreach($eligible as $booking): ?><option value="<?= (int)$booking['booking_id'] ?>">#<?= (int)$booking['booking_id'] ?> &middot; <?= escape($booking['hostel_name'].' / '.$booking['room_number'].' / '.money($booking['price_per_semester'])) ?></option><?php endforeach; ?></select><button <?= !$client->ready() ? 'disabled' : '' ?>>Continue to Paystack</button></form></section>
<section class="card"><h2>Submit an offline payment</h2><p class="muted">Only use this after paying separately, following your hostel administrator's instructions.</p><form method="post"><?php csrf(); ?><input type="hidden" name="action" value="manual"><label for="booking_id">Confirmed booking</label><select id="booking_id" name="booking_id" required><?php foreach ($eligible as $booking): ?><option value="<?= (int)$booking['booking_id'] ?>">#<?= (int)$booking['booking_id'] ?> &middot; <?= escape($booking['hostel_name'].' / '.$booking['room_number'].' / '.money($booking['price_per_semester'])) ?></option><?php endforeach; ?></select><label for="method">Payment method</label><select id="method" name="method"><option>Mobile Money</option><option>Bank transfer</option><option>Cash receipt</option></select><label for="reference">Transaction or receipt reference</label><input id="reference" name="reference" minlength="5" maxlength="100" required value="<?= escape(field('reference')) ?>"><p class="help">Submit the full semester amount shown above. Your administrator will verify it.</p><button>Submit for verification</button></form></section></div><?php elseif (!$admin): ?><p class="muted">A confirmed booking without a pending or verified payment is required to start a payment.</p><?php endif; ?>
<h2>Payment history</h2><?php if (!$payments): ?><div class="empty">No payments yet.</div><?php endif; ?>
<div class="cards"><?php foreach($payments as $payment): $online=$payment['gateway_state'] !== null; $id=(int)$payment['payment_id']; ?><article class="card"><p class="eyebrow">PAYMENT #<?= $id ?> <?= $online ? '&middot; '.escape($payment['gateway_mode']).' MODE' : '' ?></p><h2><?= escape(money($payment['amount'])) ?></h2><p><?= escape($payment['hostel_name'].' / '.$payment['room_number']) ?> &middot; Booking #<?= (int)$payment['booking_id'] ?></p><?php if($admin): ?><p><?= escape($payment['full_name']) ?></p><?php endif; ?><p>Reference: <?= escape($payment['transaction_reference']) ?><br><?= escape($payment['payment_method']) ?> &middot; Submitted <?= escape($payment['paid_at']) ?></p><span class="badge"><?= escape($payment['refund_status']==='processed' ? 'refunded' : ['success'=>'verified','failed'=>'rejected','pending'=>'pending'][$payment['payment_status']]) ?></span>
<?php if($online && $payment['payment_status']==='pending'): ?><div class="actions"><?php if(!$admin && $payment['checkout_url'] && checkout_url_valid($payment['checkout_url'])): ?><a class="button" href="<?= escape($payment['checkout_url']) ?>">Resume checkout</a><?php endif; ?><form method="post"><?php csrf(); ?><input type="hidden" name="action" value="check"><input type="hidden" name="payment_id" value="<?= $id ?>"><button class="secondary">Check payment status</button></form></div><?php if(in_array($payment['gateway_state'],['unknown','initializing'],true)): ?><p class="help">The checkout outcome is uncertain. Check its status or contact the administrator. Do not make another payment for this booking.</p><?php endif; ?>
<?php elseif(!$online && $admin && $payment['payment_status']==='pending'): ?><form method="post" class="actions"><?php csrf(); ?><input type="hidden" name="payment_id" value="<?= $id ?>"><button name="status" value="success">Verify</button><button class="secondary" name="status" value="failed">Reject</button></form><?php endif; ?>
<?php if($online && $payment['payment_status']==='success' && !$payment['refund_status']): ?><details class="refund-form"><summary>Request a full refund</summary><p class="help">Approval is required. A completed full refund cancels this booking and releases your room space.</p><form method="post"><?php csrf(); ?><input type="hidden" name="action" value="refund"><input type="hidden" name="payment_id" value="<?= $id ?>"><label for="refund-reason-<?= $id ?>">Reason for refund</label><textarea id="refund-reason-<?= $id ?>" name="reason" minlength="10" maxlength="1000" required rows="3"></textarea><button class="secondary">Request full refund</button></form></details><?php elseif($payment['refund_status']): ?><p class="help">Refund: <?= escape($payment['refund_status']) ?>. <a href="refunds.php">View details</a>.</p><?php elseif(!$online && $payment['payment_status']==='success'): ?><p class="help">This was paid outside Paystack. Contact the administrator to arrange an offline refund.</p><?php endif; ?>
</article><?php endforeach; ?></div>
<?php page_end(); ?>
