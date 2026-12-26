<?php

$cfg = [];
$cfg_file = __DIR__ . '/../config.local.php';
if (is_file($cfg_file)) {
    $cfg = require $cfg_file;
}

$host = $cfg['db_host'] ?? (getenv('MENTRA_DB_HOST') ?: 'localhost');
$username = $cfg['db_user'] ?? (getenv('MENTRA_DB_USER') ?: 'mentra_user');
$password = $cfg['db_pass'] ?? getenv('MENTRA_DB_PASS');
$database = $cfg['db_name'] ?? (getenv('MENTRA_DB_NAME') ?: 'mentra');

if ($password === false || $password === null || $password === 'CHANGE_ME') {
    die("Database password is not configured. Copy config.example.php to config.local.php and set db_pass.");
}

mysqli_report(MYSQLI_REPORT_OFF);

$conn = mysqli_connect($host, $username, $password, $database);

if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");

?>
