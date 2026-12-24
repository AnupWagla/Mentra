<?php
require_once __DIR__ . '/../account/auth_check.php';
if (($_SESSION['role'] ?? '') !== 'supervisor') {
    // Redirect depth-aware: works from supervisor/* and from root feedback.php
    $root = dirname(__DIR__);
    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
    $rel = $script ? substr($script, strlen($root)) : '';
    $depth = max(0, substr_count(str_replace('\\', '/', (string)$rel), '/') - 1);
    header("Location: " . str_repeat('../', $depth) . "student/dashboard.php");
    exit();
}
?>
