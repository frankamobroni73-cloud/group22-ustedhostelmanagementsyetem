<?php
// Provider endpoint: signature authentication replaces browser sessions/CSRF.
define('GATEWAY_WEBHOOK_REQUEST', true);
require __DIR__ . '/payment_gateway.php';
header('Content-Type: application/json');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit('{"error":"Method not allowed"}');}
$body=file_get_contents('php://input',false,null,0,262145);
if(strlen($body)>262144){http_response_code(413);exit('{"error":"Payload too large"}');}
$client=new PaystackClient();
if(!valid_webhook($body,$_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '',$client)){http_response_code(401);exit('{"error":"Invalid signature"}');}
// A webhook must not be tied to an administrator's browser session.
try{process_paystack_event($body,$client);echo '{"received":true}';}
catch(Throwable $e){action_error($e);error_log('Paystack webhook reconciliation failed.');http_response_code(503);echo '{"error":"Please retry"}';}
