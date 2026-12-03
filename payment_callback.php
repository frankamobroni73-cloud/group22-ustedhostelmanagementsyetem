<?php
require __DIR__ . '/payment_gateway.php';
require_login();
$reference=is_string($_GET['reference'] ?? null)?$_GET['reference']:'';
try {
    $payment=query('SELECT p.payment_id,b.user_id FROM payments p JOIN gateway_transactions g ON g.payment_id=p.payment_id JOIN bookings b ON b.booking_id=p.booking_id WHERE p.transaction_reference=?',[$reference])->fetch();
    if(!$payment || (int)$payment['user_id'] !== (int)$_SESSION['user_id']){throw new RuntimeException('Payment not found.');}
    flash(reconcile_payment((int)$payment['payment_id'],new PaystackClient()));
} catch(Throwable $e){flash(action_error($e));}
redirect('payments.php');
