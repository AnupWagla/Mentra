<?php
require_once __DIR__ . '/../account/auth_check.php';

if($_SESSION['role'] !== 'admin'){
    header("Location: ../student/dashboard.php");
    exit();
}
?>