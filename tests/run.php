<?php
// Integration tests use a temporary database, never the configured application DB.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
$config=require $root.'/config.php';
$database='hostel_test_'.bin2hex(random_bytes(8));
$server=new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4',$config['host'],$config['port']),$config['user'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$process=null; $cookies=[]; $count=0;
$sessionDirectory=sys_get_temp_dir().DIRECTORY_SEPARATOR.$database;
$sessionSetting='session.save_path="'.$sessionDirectory.'"';
function check(bool $ok,string $label):void { global $count; if (!$ok) { throw new RuntimeException('FAIL: '.$label); } echo 'PASS: '.$label.PHP_EOL; $count++; }
function request(string $path,string $account='guest',?array $data=null):array {
    global $cookies;
    $cookies[$account]??=tempnam(sys_get_temp_dir(),'hostel_cookie_');
    $ch=curl_init('http://127.0.0.1:18089/'.$path);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$cookies[$account],CURLOPT_COOKIEJAR=>$cookies[$account],CURLOPT_FOLLOWLOCATION=>true,CURLOPT_TIMEOUT=>15]);
    if ($data!==null) { curl_setopt($ch,CURLOPT_POST,true); curl_setopt($ch,CURLOPT_POSTFIELDS,http_build_query($data)); }
    $body=curl_exec($ch);
    if ($body===false) { throw new RuntimeException(curl_error($ch)); }
    $result=['body'=>$body,'status'=>curl_getinfo($ch,CURLINFO_HTTP_CODE),'url'=>curl_getinfo($ch,CURLINFO_EFFECTIVE_URL)]; curl_close($ch); return $result;
}
function post(string $path,string $account,array $data):array {
    $page=request($path,$account);
    if (!preg_match('/name="csrf" value="([^"]+)"/',$page['body'],$m)) { throw new RuntimeException('No token on '.$path); }
    return request($path,$account,['csrf'=>$m[1]]+$data);
}
function has(array $page,string $text):bool { return stripos($page['body'],$text)!==false; }
try {
    $sql=str_replace(['CREATE DATABASE IF NOT EXISTS hostel_db','USE hostel_db;'],['CREATE DATABASE IF NOT EXISTS `'.$database.'`','USE `'.$database.'`;'],file_get_contents($root.'/usted_hostel_db.sql'));
    $server->exec($sql);
    $server->exec(file_get_contents($root.'/payment_schema.sql'));
    $password='TestPassword!2026';
    $stmt=$server->prepare('INSERT INTO users (full_name,email,password,role) VALUES (?,?,?,?)');
    $stmt->execute(['Test Administrator','testadmin@example.com',password_hash($password,PASSWORD_DEFAULT),'admin']);
    putenv('DB_NAME='.$database);
    if (!mkdir($sessionDirectory)) { throw new RuntimeException('Could not create the test session directory.'); }
    $process=proc_open([PHP_BINARY,'-d',$sessionSetting,'-S','127.0.0.1:18089','-t',$root],[0=>['pipe','r'],1=>['file',__DIR__.'/server.log','a'],2=>['file',__DIR__.'/server.log','a']],$pipes,$root);
    if (!is_resource($process)) { throw new RuntimeException('Could not start test server.'); } fclose($pipes[0]);
    for($i=0;$i<30;$i++) { $sock=@fsockopen('127.0.0.1',18089,$errno,$errstr,0.1); if($sock){fclose($sock);break;} usleep(100000); }
    check(str_ends_with(request('rooms.php')['url'],'login.php'),'Anonymous visitors must sign in');
    check(has(request('register.php','guest',['csrf'=>'bad']),'session expired'),'Invalid CSRF rejected');
    foreach(['alice','bob','carol'] as $name) {
        check(has(post('register.php',$name,['full_name'=>$name==='alice'?'<script>alert(1)</script>':ucfirst($name),'email'=>$name.'@example.com','password'=>$password,'confirm_password'=>$password,'role'=>'admin']),'Your account is ready'),$name.' registration');
        check(has(post('login.php',$name,['email'=>$name.'@example.com','password'=>$password]),'Find your room'),$name.' login');
    }
    check($server->query("SELECT role FROM users WHERE email='alice@example.com'")->fetchColumn()==='student','Registration cannot assign admin role');
    check(has(request('student_dashboard.php','alice'),'&lt;script&gt;alert(1)&lt;/script&gt;'),'User names are escaped');
    check(request('manage.php','alice')['status']===403,'Student cannot manage rooms');
    check(request('users.php','alice')['status']===403,'Student cannot access directory');
    check(has(post('login.php','admin',['email'=>'testadmin@example.com','password'=>$password]),'Manage accommodation'),'Admin login');
    foreach(['admin_dashboard.php','rooms.php','bookings.php','payments.php','refunds.php','profile.php','manage.php','users.php'] as $path) { check(request($path,'admin')['status']===200,'Admin page '.$path); }
    $server->exec("UPDATE rooms SET capacity=1 WHERE room_id=1; UPDATE rooms SET status='maintenance' WHERE room_id=2");
    check(has(post('rooms.php','alice',['room_id'=>2]),'not available'),'Maintenance room unavailable');
    check(has(post('rooms.php','alice',['room_id'=>1]),'room request was submitted'),'Student requests room');
    $booking=(int)$server->query('SELECT MAX(booking_id) FROM bookings')->fetchColumn();
    check(has(post('rooms.php','alice',['room_id'=>3]),'already have an active booking'),'Duplicate active booking blocked');
    check(has(post('rooms.php','bob',['room_id'=>1]),'no spaces remaining'),'Overbooking blocked');
    check(has(post('bookings.php','bob',['booking_id'=>$booking,'status'=>'cancelled']),'Booking not found'),'Cannot cancel another student booking');
    check(has(post('bookings.php','alice',['booking_id'=>$booking,'status'=>'confirmed']),'administrator'),'Student cannot confirm booking');
    check(has(post('payments.php','alice',['booking_id'=>$booking,'reference'=>'TEST-EARLY','method'=>'Bank transfer']),'Wait for the administrator'),'Payment requires confirmed booking');
    check(has(post('bookings.php','admin',['booking_id'=>$booking,'status'=>'confirmed']),'Booking updated'),'Admin confirms booking');
    check(has(post('payments.php','bob',['booking_id'=>$booking,'reference'=>'TEST-OTHER','method'=>'Bank transfer']),'Booking not found'),'Cannot pay another student booking');
    check(has(post('payments.php','alice',['booking_id'=>$booking,'reference'=>'TEST-REFERENCE-ONE','method'=>'Bank transfer','amount'=>'0.01','payment_status'=>'success']),'submitted for verification'),'Student submits payment');
    $payment=(int)$server->query('SELECT MAX(payment_id) FROM payments')->fetchColumn();
    $record=$server->query('SELECT * FROM payments WHERE payment_id='.$payment)->fetch(PDO::FETCH_ASSOC);
    check($record['payment_status']==='pending'&&(float)$record['amount']===1200.0,'Payment amount and status cannot be forged');
    check(!has(request('payments.php','bob'),'TEST-REFERENCE-ONE'),'Payment history is private');
    check(has(post('payments.php','alice',['booking_id'=>$booking,'reference'=>'TEST-REFERENCE-TWO','method'=>'Bank transfer']),'already pending or verified'),'Duplicate payment blocked');
    check(has(post('bookings.php','alice',['booking_id'=>$booking,'status'=>'cancelled']),'pending or verified payment'),'Pending payment protects booking');
    check(has(post('payments.php','admin',['payment_id'=>$payment,'status'=>'failed']),'review saved'),'Admin rejects reference');
    check(!$server->query("SELECT 1 FROM booking_confirmations WHERE booking_id=".$booking)->fetchColumn(),'Rejected offline payment does not queue SMS');
    check(has(post('payments.php','alice',['booking_id'=>$booking,'reference'=>'TEST-REFERENCE-THREE','method'=>'Mobile Money']),'submitted for verification'),'Rejected payment can be resubmitted');
    $payment=(int)$server->query('SELECT MAX(payment_id) FROM payments')->fetchColumn();
    check(has(post('payments.php','admin',['payment_id'=>$payment,'status'=>'success']),'review saved'),'Admin verifies payment');
    check($server->query("SELECT status FROM booking_confirmations WHERE booking_id=".$booking)->fetchColumn()==='pending','Verified offline payment queues SMS');
    check(has(post('payments.php','admin',['payment_id'=>$payment,'status'=>'failed']),'Only pending payments'),'Verified payment immutable');
    check(has(post('bookings.php','admin',['booking_id'=>$booking,'status'=>'cancelled']),'pending or verified payment'),'Verified payment protects booking');
    check(has(post('rooms.php','bob',['room_id'=>3]),'room request was submitted'),'Another student books separate room');
    $bobBooking=(int)$server->query('SELECT MAX(booking_id) FROM bookings')->fetchColumn();
    check(has(post('bookings.php','bob',['booking_id'=>$bobBooking,'status'=>'cancelled']),'Booking updated'),'Unpaid booking can be cancelled');
    check(has(post('rooms.php','bob',['room_id'=>3]),'room request was submitted'),'Cancellation permits new booking');
    check(has(post('manage.php','admin',['type'=>'room','id'=>1,'hostel_id'=>1,'room_number'=>'OP-001','capacity'=>1,'price'=>'100','status'=>'available']),'Price is locked'),'Booked price cannot change');
    check(has(post('manage.php','admin',['type'=>'room','id'=>1,'hostel_id'=>1,'room_number'=>'OP-001','capacity'=>1,'price'=>'1200','status'=>'maintenance']),'Resolve active bookings'),'Occupied room cannot enter maintenance');
    check(has(post('manage.php','admin',['type'=>'hostel','hostel_name'=>'Test Hall','location'=>'Campus','total_rooms'=>2,'description'=>'Integration test']),'details saved'),'Admin creates hostel');
    $hostel=(int)$server->query('SELECT MAX(hostel_id) FROM hostels')->fetchColumn();
    check(has(post('manage.php','admin',['type'=>'room','hostel_id'=>$hostel,'room_number'=>'T-01','capacity'=>1,'price'=>'1000','status'=>'available']),'details saved'),'Admin creates room');
    check(has(post('manage.php','admin',['type'=>'room','hostel_id'=>$hostel,'room_number'=>'T-01','capacity'=>1,'price'=>'1000','status'=>'available']),'already exists'),'Duplicate room number blocked');
    // Hold the last space while two independent PHP processes start booking it.
    $raceRoom=(int)$server->query('SELECT MAX(room_id) FROM rooms')->fetchColumn();
    $stmt->execute(['Dave','dave@example.com',password_hash($password,PASSWORD_DEFAULT),'student']);
    $dave=(int)$server->lastInsertId();
    $carol=(int)$server->query("SELECT user_id FROM users WHERE email='carol@example.com'")->fetchColumn();
    $server->beginTransaction();
    $server->query('SELECT room_id FROM rooms WHERE room_id='.$raceRoom.' FOR UPDATE')->fetch();
    $workers=[];
    foreach([$carol,$dave] as $studentId) {
        $worker=proc_open([PHP_BINARY,__DIR__.'/reserve_worker.php',(string)$studentId,(string)$raceRoom],[0=>['pipe','r'],1=>['pipe','w'],2=>['file',__DIR__.'/server.log','a']],$workerPipes,$root);
        if(!is_resource($worker)){throw new RuntimeException('Could not start concurrency worker.');}
        fclose($workerPipes[0]);$workers[]=[$worker,$workerPipes[1]];
    }
    usleep(300000);
    $server->commit();
    $results=[];
    foreach($workers as [$worker,$output]){$results[]=stream_get_contents($output);fclose($output);proc_close($worker);}
    sort($results);
    check($results===['reserved','unavailable'],'Concurrent requests reserve only the last available space');
    check((int)$server->query('SELECT COUNT(*) FROM bookings WHERE room_id='.$raceRoom)->fetchColumn()===1,'Concurrent booking capacity remains correct');
    check(has(post('profile.php','alice',['full_name'=>'Alice Updated','email'=>'alice@example.com','current_password'=>'incorrect']),'current password is incorrect'),'Wrong current password rejected');
    check(has(post('profile.php','alice',['full_name'=>'Alice Updated','email'=>'alice@example.com','current_password'=>$password,'new_password'=>'ChangedPassword!2026','confirm_password'=>'ChangedPassword!2026']),'account details have been updated'),'Profile and password updated');
    // Sign-out token is available on any authenticated page.
    $page=request('profile.php','alice');preg_match('/name="csrf" value="([^"]+)"/',$page['body'],$m);
    check(has(request('logout.php','alice',['csrf'=>$m[1]]),'Sign in to your account'),'Sign-out returns login');
    check(has(post('login.php','alice',['email'=>'alice@example.com','password'=>'ChangedPassword!2026']),'Alice Updated'),'New password signs in');
    check(has(request('bookings.php','bob',['csrf'=>'forged','booking_id'=>$booking,'status'=>'cancelled']),'session expired'),'Forged mutation token rejected');
    check(has(post('register.php','guest',['full_name'=>'Duplicate','email'=>'alice@example.com','password'=>$password,'confirm_password'=>$password]),'already in use'),'Duplicate email handled');
    echo "\n$count integration checks passed.\n";
} catch(Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL);$failed=true; }
finally {
    if($server->inTransaction()){$server->rollBack();}
    if(is_resource($process)){proc_terminate($process);proc_close($process);}
    foreach($cookies as $file){if(is_file($file)){unlink($file);}}
    if (is_dir($sessionDirectory)) {
        foreach (glob($sessionDirectory.DIRECTORY_SEPARATOR.'sess_*') ?: [] as $file) { unlink($file); }
        rmdir($sessionDirectory);
    }
    if(preg_match('/^hostel_test_[a-f0-9]{16}$/D',$database)){$server->exec('DROP DATABASE IF EXISTS `'.$database.'`');}
}
exit(isset($failed)?1:0);

