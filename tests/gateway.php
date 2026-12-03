<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);
$dbConfig=require $root.'/config.php';
$database='hostel_test_'.bin2hex(random_bytes(8));
$server=new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4',$dbConfig['host'],$dbConfig['port']),$dbConfig['user'],$dbConfig['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$count=0;
function check(bool $ok,string $message):void{global $count;if(!$ok){throw new RuntimeException('FAIL: '.$message);}echo 'PASS: '.$message.PHP_EOL;$count++;}
function denied(callable $action,string $message):void{try{$action();}catch(Throwable $e){action_error($e);check(true,$message);return;}check(false,$message);}
try{
    $schema=str_replace(['CREATE DATABASE IF NOT EXISTS hostel_db','USE hostel_db;'],['CREATE DATABASE IF NOT EXISTS `'.$database.'`','USE `'.$database.'`;'],file_get_contents($root.'/usted_hostel_db.sql'));
    $server->exec($schema);$server->exec(file_get_contents($root.'/payment_schema.sql'));
    putenv('DB_NAME='.$database);
    require $root.'/payment_gateway.php';
    query("INSERT INTO users(full_name,email,password,role) VALUES ('Admin','admin@example.com','test-only','admin'),('Student','student@example.com','test-only','student'),('Other','other@example.com','test-only','student')");
    $_SESSION['user_id']=1;$_SESSION['role']='admin';
    $settings=['mode'=>'test','secret_key'=>'sk_test_fixture_not_a_real_key','app_url'=>'http://localhost/usted_hostel_mgt'];
    check(!(new PaystackClient(array_replace($settings,['secret_key'=>''])))->ready(),'Missing key disables checkout');
    check(!(new PaystackClient(array_replace($settings,['mode'=>'live'])))->ready(),'Test key cannot enable live mode');
    check(!(new PaystackClient(array_replace($settings,['mode'=>'live','secret_key'=>'sk_live_fixture'])))->ready(),'Live mode requires HTTPS');
    check(minor_units('1200.01')===120001 && minor_units('0.05')===5,'Currency conversion uses exact integer subunits');
    check(!checkout_url_valid('https://checkout.paystack.com.evil.example/pay')&&!checkout_url_valid('javascript:alert(1)'),'Invalid checkout destinations rejected');
    reserve_room(2,1);$booking=(int)query('SELECT MAX(booking_id) FROM bookings')->fetchColumn();
    change_booking($booking,1,true,'confirmed');
    $initCalls=0;$initPayload=null;
    $initClient=new PaystackClient($settings,function($method,$path,$payload)use(&$initCalls,&$initPayload){$initCalls++;$initPayload=$payload;return ['authorization_url'=>'https://checkout.paystack.com/fixture'];});
    denied(fn()=>start_checkout($booking,3,$initClient),'Checkout ownership enforced');
    $url=start_checkout($booking,2,$initClient);
    $paymentId=(int)query('SELECT MAX(payment_id) FROM payments')->fetchColumn();
    $payment=online_payment($paymentId);
    check($url==='https://checkout.paystack.com/fixture'&&$initPayload['amount']===120000&&$initPayload['currency']==='GHS'&&$initPayload['email']==='student@example.com','Checkout uses booking price and account email');
    check(start_checkout($booking,2,$initClient)===$url&&$initCalls===1,'Repeated checkout resumes original payment');
    denied(fn()=>review_payment($paymentId,'success'),'Admin cannot manually approve online payment');
    denied(fn()=>change_booking($booking,2,false,'cancelled'),'Pending online payment blocks cancellation');
    $verified=['id'=>10001,'reference'=>$payment['transaction_reference'],'amount'=>120000,'currency'=>'GHS','domain'=>'test','customer'=>['email'=>'student@example.com'],'status'=>'success'];
    foreach(['amount'=>1,'currency'=>'NGN','domain'=>'live','reference'=>'forged','customer'=>['email'=>'other@example.com']]as$key=>$value){
        $bad=new PaystackClient($settings,fn()=>array_replace($verified,[$key=>$value]));
        denied(fn()=>reconcile_payment($paymentId,$bad),'Verification rejects mismatched '.$key);
    }
    check(online_payment($paymentId)['payment_status']==='pending','Mismatched verification never marks paid');
    check(!query('SELECT 1 FROM booking_confirmations WHERE booking_id=?', [$booking])->fetchColumn(), 'Unverified payments do not queue a booking SMS');
    $verifyCalls=0;
    $verifyClient=new PaystackClient($settings,function()use(&$verifyCalls,$verified){$verifyCalls++;return $verified;});
    $body=json_encode(['event'=>'charge.success','data'=>['reference'=>$payment['transaction_reference']]]);
    check(!valid_webhook($body,str_repeat('0',128),$verifyClient),'Forged webhook signature rejected');
    check(valid_webhook($body,hash_hmac('sha512',$body,$settings['secret_key']),$verifyClient),'Valid webhook signature accepted');
    process_paystack_event($body,$verifyClient);process_paystack_event($body,$verifyClient);
    check($verifyCalls===1&&online_payment($paymentId)['payment_status']==='success','Repeated charge webhook is idempotent');
    check((int)query("SELECT COUNT(*) FROM payment_events WHERE event_type='payment.verified'")->fetchColumn()===1,'Verification audited once');
    $mobile = normalize_mobile_number('024 123 4567');
    query('UPDATE users SET mobile_number=? WHERE user_id=2', [$mobile]);
    $smsPayloads = [];
    $smsTransport = function (array $payload) use (&$smsPayloads): array {
        $smsPayloads[] = $payload;
        return [200, ['status' => 0, 'messageId' => 'test-sms']];
    };
    send_booking_sms($booking, $smsTransport);
    send_booking_sms($booking, $smsTransport);
    $room = query('SELECT h.hostel_name, r.room_number FROM rooms r JOIN hostels h ON h.hostel_id=r.hostel_id WHERE r.room_id=1')->fetch();
    check(count($smsPayloads) === 1 && $smsPayloads[0]['To'] === '233241234567'
        && $smsPayloads[0]['Content'] === "You have successfully booked {$room['hostel_name']}, Room {$room['room_number']}. Your payment has been confirmed."
        && query('SELECT provider_message_id FROM booking_confirmations WHERE booking_id=?', [$booking])->fetchColumn() === 'test-sms',
        'Verified Paystack booking sends its hall and room once, including when a mobile number is added later');
    denied(fn()=>request_refund($paymentId,3,false,'Please cancel my booking'),'Refund ownership enforced');
    request_refund($paymentId,2,false,'I no longer need this room.');
    $refundId=(int)query('SELECT MAX(refund_id) FROM refunds')->fetchColumn();
    $refund=refund_record($refundId);
    denied(fn()=>request_refund($paymentId,2,false,'Repeated refund request'),'Duplicate full refund blocked');
    denied(fn()=>decide_refund($refundId,2,'approve','Student bypass',$verifyClient),'Student cannot approve refund');
    check(query('SELECT status FROM bookings WHERE booking_id=?',[$booking])->fetchColumn()==='confirmed','Refund request retains room reservation');
    $refundCalls=0;$refundPayloads=[];
    $refundClient=new PaystackClient($settings,function($method,$path,$payload)use(&$refundCalls,&$refundPayloads,$refund){
        $refundCalls++;$refundPayloads[]=$payload;
        if($refundCalls===1){throw new RuntimeException('Simulated timeout');}
        return ['id'=>20001,'reference'=>$refund['reference'],'transaction'=>10001,'domain'=>'test','currency'=>'GHS','amount'=>120000,'status'=>'pending'];
    });
    denied(fn()=>decide_refund($refundId,1,'approve','Approved cancellation',$refundClient),'Refund timeout reported without pretending failure');
    check(refund_record($refundId)['status']==='unknown','Refund timeout preserves unknown state');
    decide_refund($refundId,1,'approve','Retry original request',$refundClient);
    check($refundPayloads[0]['reference']===$refundPayloads[1]['reference']&&$refundPayloads[1]['amount']===120000,'Refund retry uses same idempotency reference and full amount');
    check(refund_record($refundId)['status']==='pending'&&query('SELECT status FROM bookings WHERE booking_id=?',[$booking])->fetchColumn()==='confirmed','Pending provider refund does not release room');
    $processed=['id'=>20001,'reference'=>$refund['reference'],'transaction'=>10001,'domain'=>'test','currency'=>'GHS','amount'=>120000,'status'=>'processed'];
    denied(fn()=>apply_refund_data($refundId,array_replace($processed,['amount'=>1])),'Refund amount mismatch rejected');
    denied(fn()=>apply_refund_data($refundId,array_replace($processed,['transaction'=>10002])),'Refund transaction mismatch rejected');
    denied(fn()=>apply_refund_data($refundId,array_replace($processed,['domain'=>'live'])),'Refund mode mismatch rejected');
    $processedClient=new PaystackClient($settings,fn()=>$processed);
    $refundBody=json_encode(['event'=>'refund.processed','data'=>['id'=>20001,'reference'=>$refund['reference']]]);
    process_paystack_event($refundBody,$processedClient);process_paystack_event($refundBody,$processedClient);
    check(refund_record($refundId)['status']==='processed'&&query('SELECT status FROM bookings WHERE booking_id=?',[$booking])->fetchColumn()==='cancelled','Confirmed full refund cancels booking and releases space');
    check(online_payment($paymentId)['payment_status']==='success','Refund preserves original payment history');
    apply_refund_data($refundId,array_replace($processed,['status'=>'pending']));
    check(refund_record($refundId)['status']==='processed','Stale refund event cannot undo completion');
    denied(fn()=>decide_refund($refundId,1,'approve','Duplicate approval',$refundClient),'Completed refund cannot be submitted twice');
    reconcile_payment($paymentId,$verifyClient);
    check(query('SELECT status FROM bookings WHERE booking_id=?',[$booking])->fetchColumn()==='cancelled','Late charge verification cannot reopen refunded booking');
    reserve_room(2,1);$nextBooking=(int)query('SELECT MAX(booking_id) FROM bookings')->fetchColumn();
    check($nextBooking!==$booking,'Student can book again after completed refund');
    change_booking($nextBooking,1,true,'confirmed');
    $failureClient=new PaystackClient($settings,fn()=>throw new RuntimeException('Simulated init timeout'));
    denied(fn()=>start_checkout($nextBooking,2,$failureClient),'Checkout initialization timeout is handled');
    $unknownId=(int)query('SELECT MAX(payment_id) FROM payments')->fetchColumn();
    check(online_payment($unknownId)['state']==='unknown'&&online_payment($unknownId)['payment_status']==='pending','Unknown checkout retained for reconciliation');
    denied(fn()=>start_checkout($nextBooking,2,$initClient),'Unknown checkout does not create a second charge');
    check((int)query('SELECT COUNT(*) FROM payments WHERE booking_id=?',[$nextBooking])->fetchColumn()===1,'Only one payment exists after init timeout');
    // A pending charge stays unverified and never frees the room.
    $unknown=online_payment($unknownId);
    $pendingData=array_replace($verified,['id'=>10002,'reference'=>$unknown['transaction_reference'],'status'=>'pending']);
    reconcile_payment($unknownId,new PaystackClient($settings,fn()=>$pendingData));
    check(online_payment($unknownId)['payment_status']==='pending','Pending provider status never grants payment success');
    $pendingEvent=json_encode(['event'=>'charge.success','data'=>['reference'=>$unknown['transaction_reference']]]);
    denied(fn()=>process_paystack_event($pendingEvent,new PaystackClient($settings,fn()=>$pendingData)),'Webhook is retried while verification has not caught up');
    check(!query('SELECT event_key FROM payment_events WHERE event_key=?',[hash('sha256',$pendingEvent)])->fetch(),'Unconfirmed webhook is not marked processed');
    $paidData=array_replace($pendingData,['status'=>'success']);
    reconcile_payment($unknownId,new PaystackClient($settings,fn()=>$paidData));
    request_refund($unknownId,2,false,'Please refund this second booking.');
    $secondRefund=(int)query('SELECT MAX(refund_id) FROM refunds')->fetchColumn();
    denied(fn()=>decide_refund($secondRefund,2,'approve','Forged student approval',$initClient),'Student cannot approve their own refund');
    denied(fn()=>request_refund($unknownId,2,false,'Duplicate refund request'),'Duplicate refund request rejected');
    $second=refund_record($secondRefund);
    $secondData=['id'=>20002,'reference'=>$second['reference'],'transaction'=>10002,'domain'=>'test','currency'=>'GHS','amount'=>120000,'status'=>'processing'];
    decide_refund($secondRefund,1,'approve','Approved second booking',new PaystackClient($settings,fn()=>$secondData));
    apply_refund_data($secondRefund,array_replace($secondData,['status'=>'failed']));
    check(refund_record($secondRefund)['status']==='failed'&&query('SELECT status FROM bookings WHERE booking_id=?',[$nextBooking])->fetchColumn()==='confirmed','Failed refund preserves paid booking');
    apply_refund_data($secondRefund,$secondData);
    check(refund_record($secondRefund)['status']==='failed','Stale processing event cannot undo failed refund');
    denied(fn()=>decide_refund($secondRefund,1,'approve','Retry failed refund',$initClient),'Failed refund cannot create a new duplicate refund');
    // Unknown submissions can be recovered with the provider reference filter.
    query("UPDATE refunds SET status='unknown',provider_refund_id=NULL WHERE refund_id=?",[$secondRefund]);
    $lookupClient=new PaystackClient($settings,function($method,$path)use($secondData){
        if(!str_starts_with($path,'/refund?reference=')){throw new RuntimeException('Unexpected lookup');}
        return [array_replace($secondData,['status'=>'needs-attention'])];
    });
    sync_refund($secondRefund,$lookupClient);
    check(refund_record($secondRefund)['status']==='needs-attention','Unknown refund reconciles by its stable reference');
    check(query('SELECT status FROM bookings WHERE booking_id=?',[$nextBooking])->fetchColumn()==='confirmed','Refund needing attention does not release room');
    reserve_room(3,3);$thirdBooking=(int)query('SELECT MAX(booking_id) FROM bookings')->fetchColumn();
    change_booking($thirdBooking,1,true,'confirmed');
    start_checkout($thirdBooking,3,$initClient);
    $thirdPayment=(int)query('SELECT MAX(payment_id) FROM payments')->fetchColumn();
    $third=online_payment($thirdPayment);
    reconcile_payment($thirdPayment,new PaystackClient($settings,fn()=>array_replace($verified,['id'=>10003,'reference'=>$third['transaction_reference'],'amount'=>(int)$third['amount_minor'],'customer'=>['email'=>'other@example.com']])));
    request_refund($thirdPayment,3,false,'A refund request that will be rejected.');
    $thirdRefund=(int)query('SELECT MAX(refund_id) FROM refunds')->fetchColumn();
    decide_refund($thirdRefund,1,'reject','Booking remains in use',$initClient);
    check(refund_record($thirdRefund)['status']==='rejected','Admin can reject a refund without gateway request');
    check(query('SELECT status FROM bookings WHERE booking_id=?',[$thirdBooking])->fetchColumn()==='confirmed','Rejected refund leaves booking intact');
    echo "\n$count gateway checks passed using simulated responses; no Paystack API calls or money movement.\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);$failed=true;}
finally{
    if(isset($pdo)&&$pdo&&$pdo->inTransaction()){$pdo->rollBack();}
    if(preg_match('/^hostel_test_[a-f0-9]{16}$/D',$database)){$server->exec('DROP DATABASE IF EXISTS `'.$database.'`');}
}
exit(isset($failed)?1:0);
