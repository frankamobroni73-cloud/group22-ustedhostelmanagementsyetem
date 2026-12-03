<?php
$pdo = null;
$databaseError = null;
$config = require __DIR__ . '/config.php';
try {
    $pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $config['host'], $config['port'], $config['name']), $config['user'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    // Availability decisions must see commits made while waiting for room locks.
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
} catch (PDOException $e) {
    error_log('Hostel database: ' . $e->getMessage());
    $databaseError = 'Database unavailable. Check that MySQL is running on the configured port and import usted_hostel_db.sql for a new installation.';
}
