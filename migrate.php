<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/db.php';
if (!$pdo) { fwrite(STDERR, "Database unavailable. Check config.php.\n"); exit(1); }
try {
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'mobile_number'")->fetch()) {
        $pdo->exec('ALTER TABLE users ADD COLUMN mobile_number VARCHAR(15) NULL');
    }
    $pdo->exec(file_get_contents(__DIR__ . '/payment_schema.sql'));
    echo "Payment, refund and booking SMS schema is ready. Existing data preserved.\n";
} catch (Throwable $e) { fwrite(STDERR, "Migration failed: " . $e->getMessage() . "\n"); exit(1); }
