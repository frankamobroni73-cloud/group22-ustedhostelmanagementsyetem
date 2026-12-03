<?php
require __DIR__ . '/bootstrap.php';
redirect(logged_in() ? home() : 'login.php');
