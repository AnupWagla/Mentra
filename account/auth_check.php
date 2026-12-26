<?php

session_start();

if (!isset($_SESSION["user_id"])) {

    $root = dirname(__DIR__);
    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
    $rel = $script ? substr($script, strlen($root)) : '';
    $depth = max(0, substr_count(str_replace('\\', '/', (string)$rel), '/') - 1);
    header("Location: " . str_repeat('../', $depth) . "account/login.php");
    exit();
}
?>
