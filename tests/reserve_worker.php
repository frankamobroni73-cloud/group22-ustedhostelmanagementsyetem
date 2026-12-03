<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/workflows.php';
try {
    reserve_room((int) ($argv[1] ?? 0), (int) ($argv[2] ?? 0));
    echo 'reserved';
} catch (Throwable $e) {
    action_error($e);
    echo 'unavailable';
}
