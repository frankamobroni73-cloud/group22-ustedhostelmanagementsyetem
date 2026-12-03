<?php
require_once __DIR__ . '/workflows.php';

final class PaystackClient {
    public array $settings;
    private $transport;
    public function __construct(?array $settings = null, ?callable $transport = null) {
        $this->settings = $settings ?? require __DIR__ . '/payment_config.php';
        $this->transport = $transport;
    }
    public function ready(): bool {
        $mode = $this->settings['mode'];
        $url = parse_url($this->settings['app_url']);
        return in_array($mode, ['test','live'], true)
            && str_starts_with($this->settings['secret_key'], 'sk_' . $mode . '_')
            && !empty($url['host']) && empty($url['user']) && empty($url['pass']) && empty($url['query']) && empty($url['fragment'])
            && (($url['scheme'] ?? '') === 'https' || ($mode === 'test' && ($url['scheme'] ?? '') === 'http'));
    }
    public function assertMode(string $mode): void {
        if (!$this->ready()) { throw new RuntimeException('Online payments are not configured. Please contact the hostel administrator.'); }
        if ($mode !== $this->settings['mode']) { throw new RuntimeException('This transaction belongs to a different Paystack environment.'); }
    }
    public function request(string $method, string $path, ?array $payload = null): array {
        $this->assertMode($this->settings['mode']);
        if ($this->transport) { return ($this->transport)($method, $path, $payload); }
        $ch = curl_init('https://api.paystack.co' . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_HTTPHEADER=>['Authorization: Bearer ' . $this->settings['secret_key'],'Content-Type: application/json','Accept: application/json'], CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>25, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2]);
        if ($payload !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR)); }
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $response = is_string($raw) ? json_decode($raw, true) : null;
        if ($code < 200 || $code >= 300 || !is_array($response) || ($response['status'] ?? false) !== true || !is_array($response['data'] ?? null)) {
            // A timeout or duplicate reference does not prove a money operation failed.
            throw new RuntimeException('Paystack has not confirmed this request. Use Check status before trying again.');
        }
        return $response['data'];
    }
}
function payment_audit(int $paymentId, string $type, ?string $key = null): void {
    query('INSERT IGNORE INTO payment_events (event_key,payment_id,event_type,actor_id) VALUES (?,?,?,?)', [$key ?? bin2hex(random_bytes(24)), $paymentId, $type, $_SESSION['user_id'] ?? null]);
}
function minor_units(string $amount): int {
    if (!preg_match('/^(\d{1,8})(?:\.(\d{1,2}))?$/D', $amount, $m)) { throw new RuntimeException('Invalid payment amount.'); }
    return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
}
function checkout_url_valid(string $url): bool {
    $parts = parse_url($url);
    return ($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') === 'checkout.paystack.com' && empty($parts['user']) && empty($parts['pass']) && empty($parts['port']);
}
function online_payment(int $paymentId): array {
    $row = query('SELECT p.*,g.amount_minor,g.currency,g.mode,g.customer_email,g.checkout_url,g.provider_id,g.state,g.verified_at FROM payments p JOIN gateway_transactions g ON g.payment_id=p.payment_id WHERE p.payment_id=?', [$paymentId])->fetch();
    if (!$row) { throw new RuntimeException('Online payment not found.'); }
    return $row;
}
function start_checkout(int $bookingId, int $userId, PaystackClient $client): string {
    global $pdo;
    $client->assertMode($client->settings['mode']);
    $pdo->beginTransaction();
    $booking = lock_booking($bookingId, $userId, false);
    if ($booking['status'] !== 'confirmed') { throw new RuntimeException('Only confirmed bookings can be paid online.'); }
    $existing = query("SELECT payment_id FROM payments WHERE booking_id=? AND payment_status IN ('pending','success')", [$bookingId])->fetch();
    if ($existing) {
        $pdo->commit();
        $payment = online_payment((int) $existing['payment_id']);
        $client->assertMode($payment['mode']);
        if ($payment['payment_status'] === 'pending' && $payment['checkout_url'] && checkout_url_valid($payment['checkout_url'])) { return $payment['checkout_url']; }
        throw new RuntimeException('A payment already exists for this booking. Check its status on the Payments page.');
    }
    $email = query('SELECT email FROM users WHERE user_id=?', [$userId])->fetchColumn();
    $amount = minor_units((string) $booking['price_per_semester']);
    $reference = 'usted-' . bin2hex(random_bytes(20));
    query("INSERT INTO payments (booking_id,amount,payment_method,transaction_reference) VALUES (?,?,'Paystack',?)", [$bookingId,$booking['price_per_semester'],$reference]);
    $paymentId = (int) $pdo->lastInsertId();
    query('INSERT INTO gateway_transactions (payment_id,amount_minor,mode,customer_email) VALUES (?,?,?,?)', [$paymentId,$amount,$client->settings['mode'],$email]);
    payment_audit($paymentId, 'checkout.created');
    $pdo->commit();
    try {
        $result = $client->request('POST','/transaction/initialize', ['email'=>$email,'amount'=>$amount,'currency'=>'GHS','reference'=>$reference,'callback_url'=>rtrim($client->settings['app_url'],'/') . '/payment_callback.php']);
        $url = $result['authorization_url'] ?? '';
        if (!is_string($url) || !checkout_url_valid($url)) { throw new RuntimeException('Paystack returned an invalid checkout link. Check payment status or contact support.'); }
        query("UPDATE gateway_transactions SET checkout_url=?,state=IF(state='initializing','ready',state) WHERE payment_id=?", [$url,$paymentId]);
        return $url;
    } catch (Throwable $e) {
        query("UPDATE gateway_transactions SET state='unknown' WHERE payment_id=? AND state='initializing'", [$paymentId]);
        throw $e;
    }
}
function reconcile_payment(int $paymentId, PaystackClient $client): string {
    global $pdo;
    $payment = online_payment($paymentId);
    $client->assertMode($payment['mode']);
    $data = $client->request('GET','/transaction/verify/' . rawurlencode($payment['transaction_reference']));
    // Compare immutable server-side snapshots, never values from the browser.
    if (($data['reference'] ?? '') !== $payment['transaction_reference'] || (string) ($data['amount'] ?? '') !== (string) $payment['amount_minor'] || ($data['currency'] ?? '') !== $payment['currency'] || ($data['domain'] ?? '') !== $payment['mode'] || strcasecmp($data['customer']['email'] ?? '',$payment['customer_email']) !== 0) {
        throw new RuntimeException('Payment verification did not match this booking. Contact the administrator.');
    }
    if (($data['status'] ?? '') !== 'success') {
        // Keep the reservation blocked: a failed/abandoned checkout may still be retried.
        if ($payment['payment_status'] === 'success') { throw new RuntimeException('The provider reports a changed payment state. Contact the administrator.'); }
        return 'Paystack has not confirmed a successful payment. You can resume the same checkout or check again later.';
    }
    if (empty($data['id'])) { throw new RuntimeException('Paystack did not return a transaction identifier.'); }
    $pdo->beginTransaction();
    $booking = lock_booking((int) $payment['booking_id'], 0, true);
    $current = query('SELECT * FROM payments WHERE payment_id=? FOR UPDATE', [$paymentId])->fetch();
    if ($current['payment_status'] !== 'success') {
        if ($booking['status'] !== 'confirmed') { throw new RuntimeException('This booking is not confirmed. Contact the administrator to reconcile the payment.'); }
        query("UPDATE payments SET payment_status='success' WHERE payment_id=?", [$paymentId]);
        query("UPDATE gateway_transactions SET provider_id=?,state='complete',verified_at=NOW() WHERE payment_id=?", [(string) $data['id'],$paymentId]);
        payment_audit($paymentId,'payment.verified');
        queue_booking_sms((int) $payment['booking_id']);
    }
    $pdo->commit();
    send_booking_sms((int) $payment['booking_id']);
    return 'Your payment has been verified by Paystack.';
}
function request_refund(int $paymentId, int $userId, bool $admin, string $reason): void {
    global $pdo;
    if (strlen($reason)<10 || strlen($reason)>1000) { throw new RuntimeException('Explain the refund request in 10-1000 characters.'); }
    $payment = online_payment($paymentId);
    $pdo->beginTransaction();
    lock_booking((int) $payment['booking_id'],$userId,$admin);
    $current = query('SELECT * FROM payments WHERE payment_id=? FOR UPDATE',[$paymentId])->fetch();
    if ($current['payment_status'] !== 'success' || !$payment['provider_id']) { throw new RuntimeException('Only verified online payments can be refunded through Paystack.'); }
    if (query('SELECT refund_id FROM refunds WHERE payment_id=?',[$paymentId])->fetch()) { throw new RuntimeException('A refund request already exists for this payment.'); }
    query('INSERT INTO refunds (payment_id,reference,amount_minor,requested_by,reason) VALUES (?,?,?,?,?)',[$paymentId,'usted-refund-'.bin2hex(random_bytes(16)),$payment['amount_minor'],$userId,$reason]);
    payment_audit($paymentId,'refund.requested');
    $pdo->commit();
}
function refund_record(int $refundId): array {
    $row = query('SELECT f.*,p.booking_id,p.transaction_reference,g.provider_id AS transaction_id,g.mode,g.currency FROM refunds f JOIN payments p ON p.payment_id=f.payment_id JOIN gateway_transactions g ON g.payment_id=p.payment_id WHERE f.refund_id=?',[$refundId])->fetch();
    if (!$row) { throw new RuntimeException('Refund not found.'); }
    return $row;
}
function apply_refund_data(int $refundId, array $data): string {
    global $pdo;
    $refund = refund_record($refundId);
    $transaction = $data['transaction'] ?? null;
    $transactionId = is_array($transaction) ? ($transaction['id'] ?? null) : $transaction;
    if (($data['domain'] ?? '') !== $refund['mode'] || (isset($data['reference']) && $data['reference'] !== $refund['reference'])) {
        throw new RuntimeException('Refund verification did not match this environment or reference.');
    }
    if ((string) ($data['amount'] ?? '') !== (string) $refund['amount_minor'] || ($data['currency'] ?? '') !== $refund['currency'] || ($data['domain'] ?? '') !== $refund['mode'] || (string) $transactionId !== (string) $refund['transaction_id'] || ($data['reference'] ?? '') !== $refund['reference'] || empty($data['id'])) {
        throw new RuntimeException('Refund verification did not match the original payment. Contact support.');
    }
    $status = $data['status'] ?? '';
    if (!in_array($status,['pending','processing','needs-attention','failed','processed'],true)) { throw new RuntimeException('Paystack returned an unknown refund status.'); }
    $pdo->beginTransaction();
    lock_booking((int) $refund['booking_id'],0,true);
    $current = query('SELECT * FROM refunds WHERE refund_id=? FOR UPDATE',[$refundId])->fetch();
    if (!$current['approved_by'] || in_array($current['status'],['requested','rejected'],true)) { throw new RuntimeException('This refund has not been approved.'); }
    if ($current['provider_refund_id'] && (string) $current['provider_refund_id'] !== (string) $data['id']) { throw new RuntimeException('Refund identifier mismatch.'); }
    if ($current['status'] !== 'processed') {
        // Ignore stale in-flight events after a final failure; a processed result still wins.
        if ($current['status'] !== 'failed' || $status === 'processed') {
            query('UPDATE refunds SET status=?,provider_refund_id=?,updated_at=NOW() WHERE refund_id=?',[$status,(string)$data['id'],$refundId]);
            if ($status === 'processed') {
                query("UPDATE bookings SET status='cancelled' WHERE booking_id=?",[$refund['booking_id']]);
            }
            if ($current['status'] !== $status) { payment_audit((int)$refund['payment_id'],'refund.'.$status); }
        }
    }
    $pdo->commit();
    return $status;
}
function sync_refund(int $refundId, PaystackClient $client): string {
    $refund = refund_record($refundId);
    $client->assertMode($refund['mode']);
    if (!$refund['approved_by']) { throw new RuntimeException('The refund is awaiting an administrator decision.'); }
    if ($refund['provider_refund_id']) { $data=$client->request('GET','/refund/' . rawurlencode($refund['provider_refund_id'])); }
    else {
        $rows=$client->request('GET','/refund?reference=' . rawurlencode($refund['reference']) . '&perPage=100');
        $data=null;
        foreach($rows as $row) { if(is_array($row) && ($row['reference'] ?? '') === $refund['reference']) { $data=$row; break; } }
        if (!$data) { throw new RuntimeException('No refund has been confirmed yet. An administrator can retry approval using the same refund reference.'); }
    }
    return apply_refund_data($refundId,$data);
}
function decide_refund(int $refundId, int $adminId, string $decision, string $note, PaystackClient $client): void {
    global $pdo;
    if (query('SELECT role FROM users WHERE user_id=?',[$adminId])->fetchColumn() !== 'admin') { throw new RuntimeException('Only administrators can approve or reject refunds.'); }
    if (strlen($note)<5 || strlen($note)>1000) { throw new RuntimeException('Add an administrator note of 5-1000 characters.'); }
    if (!in_array($decision,['approve','reject'],true)) { throw new RuntimeException('Choose a valid refund decision.'); }
    $refund = refund_record($refundId);
    if ($decision === 'approve') { $client->assertMode($refund['mode']); }
    $pdo->beginTransaction();
    lock_booking((int)$refund['booking_id'],0,true);
    $current=query('SELECT * FROM refunds WHERE refund_id=? FOR UPDATE',[$refundId])->fetch();
    if ($decision === 'reject') {
        if ($current['status'] !== 'requested') { throw new RuntimeException('Only a new refund request can be rejected.'); }
        query("UPDATE refunds SET status='rejected',approved_by=?,admin_note=?,updated_at=NOW() WHERE refund_id=?",[$adminId,$note,$refundId]);
        payment_audit((int)$refund['payment_id'],'refund.rejected');
        $pdo->commit(); return;
    }
    if (!in_array($current['status'],['requested','unknown','submitting'],true)) { throw new RuntimeException('This refund is already being processed or has a final decision. Use Check status.'); }
    query("UPDATE refunds SET status='submitting',approved_by=?,admin_note=?,updated_at=NOW() WHERE refund_id=?",[$adminId,$note,$refundId]);
    payment_audit((int)$refund['payment_id'],'refund.approved');
    $pdo->commit();
    try {
        $data=$client->request('POST','/refund',['transaction'=>$refund['transaction_reference'],'amount'=>(int)$refund['amount_minor'],'currency'=>$refund['currency'],'reference'=>$refund['reference'],'merchant_note'=>$note]);
        apply_refund_data($refundId,$data);
    } catch(Throwable $e) {
        if($pdo->inTransaction()){$pdo->rollBack();}
        query("UPDATE refunds SET status='unknown',updated_at=NOW() WHERE refund_id=? AND status='submitting'",[$refundId]);
        throw $e;
    }
}
function valid_webhook(string $body, string $signature, PaystackClient $client): bool {
    return $client->ready() && strlen($signature)===128 && hash_equals(hash_hmac('sha512',$body,$client->settings['secret_key']),$signature);
}
function process_paystack_event(string $body, PaystackClient $client): void {
    $event=json_decode($body,true,32,JSON_THROW_ON_ERROR);
    $eventKey=hash('sha256',$body);
    if(query('SELECT event_key FROM payment_events WHERE event_key=?',[$eventKey])->fetch()){return;}
    $data=$event['data'] ?? [];
    $paymentId=null;
    if(($event['event'] ?? '')==='charge.success') {
        $paymentId=query('SELECT g.payment_id FROM gateway_transactions g JOIN payments p ON p.payment_id=g.payment_id WHERE p.transaction_reference=?',[$data['reference'] ?? ''])->fetchColumn();
        if(!$paymentId){return;}
        reconcile_payment((int)$paymentId,$client);
        if(online_payment((int)$paymentId)['payment_status'] !== 'success') {
            throw new RuntimeException('The provider has not confirmed the successful webhook yet. Retry reconciliation.');
        }
    } elseif(str_starts_with($event['event'] ?? '', 'refund.')) {
        $refund=query('SELECT refund_id,payment_id FROM refunds WHERE reference=? OR provider_refund_id=?',[$data['reference'] ?? '', (string)($data['id'] ?? '')])->fetch();
        if(!$refund){return;}
        $paymentId=$refund['payment_id'];
        $status=sync_refund((int)$refund['refund_id'],$client);
        if(($event['event'] ?? '')==='refund.processed' && $status !== 'processed') {
            throw new RuntimeException('The provider has not confirmed refund completion yet. Retry reconciliation.');
        }
    } else {return;}
    payment_audit((int)$paymentId,substr($event['event'],0,80),$eventKey);
}
