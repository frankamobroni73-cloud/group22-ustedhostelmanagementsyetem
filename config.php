<?php
return [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3307',
    'name' => getenv('DB_NAME') ?: 'hostel_db',
    'user' => getenv('DB_USER') ?: 'root',
    'password' => getenv('DB_PASS') === false ? '' : getenv('DB_PASS'),
];
