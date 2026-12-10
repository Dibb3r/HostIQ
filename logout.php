<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
$_SESSION = [];
session_destroy();
header('Location: ' . accAppUrl('login.php'));
exit;
