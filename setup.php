<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$config = require __DIR__ . '/config.php';
if (!preg_match('/^[a-zA-Z0-9_]+$/D', $config['name'])) { fwrite(STDERR, "Use only letters, numbers and underscores in DB_NAME.\n"); exit(1); }
try {
    $pdo = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $config['host'], $config['port']), $config['user'], $config['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=?');
    $stmt->execute([$config['name']]);
    if ($stmt->fetchColumn()) { fwrite(STDERR, "Database already contains tables; nothing changed.\n"); exit(1); }
    $sql = file_get_contents(__DIR__ . '/usted_hostel_db.sql');
    $sql = str_replace(['CREATE DATABASE IF NOT EXISTS hostel_db', 'USE hostel_db;'], ['CREATE DATABASE IF NOT EXISTS `' . $config['name'] . '`', 'USE `' . $config['name'] . '`;'], $sql);
    $pdo->exec($sql);
    $pdo->exec(file_get_contents(__DIR__ . '/payment_schema.sql'));
    $password = bin2hex(random_bytes(10));
    $stmt = $pdo->prepare('INSERT INTO users (full_name,email,password,role) VALUES (?,?,?,?)');
    foreach ([['Hostel Administrator','admin@usted.local','admin'],['Demo Student','student@usted.local','student']] as $account) {
        $stmt->execute([$account[0],$account[1],password_hash($password,PASSWORD_DEFAULT),$account[2]]);
    }
    echo "Database initialized.\nAccounts: admin@usted.local and student@usted.local\nInitial password: $password\nChange these passwords from My account after signing in.\n";
} catch (Throwable $e) { fwrite(STDERR, "Setup failed: " . $e->getMessage() . "\n"); exit(1); }

