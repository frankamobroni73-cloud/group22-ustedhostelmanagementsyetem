<?php
// Schedule this CLI command periodically to recover callbacks/webhooks missed during downtime.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/payment_gateway.php';
$client=new PaystackClient();
try{$client->assertMode($client->settings['mode']);}
catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
$failed=0;
$payments=query("SELECT p.payment_id FROM payments p JOIN gateway_transactions g ON g.payment_id=p.payment_id WHERE p.payment_status='pending' AND g.mode=? ORDER BY p.payment_id LIMIT 100",[$client->settings['mode']])->fetchAll();
foreach($payments as $payment){
    try{reconcile_payment((int)$payment['payment_id'],$client);echo 'Checked payment #'.$payment['payment_id'].PHP_EOL;}
    catch(Throwable $e){action_error($e);fwrite(STDERR,'Payment #'.$payment['payment_id'].': '.$e->getMessage().PHP_EOL);$failed++;}
}
$refunds=query("SELECT f.refund_id FROM refunds f JOIN gateway_transactions g ON g.payment_id=f.payment_id WHERE f.approved_by IS NOT NULL AND f.status NOT IN ('requested','rejected','processed') AND g.mode=? ORDER BY f.refund_id LIMIT 100",[$client->settings['mode']])->fetchAll();
foreach($refunds as $refund){
    try{echo 'Refund #'.$refund['refund_id'].': '.sync_refund((int)$refund['refund_id'],$client).PHP_EOL;}
    catch(Throwable $e){action_error($e);fwrite(STDERR,'Refund #'.$refund['refund_id'].': '.$e->getMessage().PHP_EOL);$failed++;}
}
exit($failed?1:0);
