<?php
// ============================================================
// Weekly log endpoint (POST): action=save | delete.
// Only the student owner of the project may write/delete.
// Redirects back with ?wl_status=&wl_msg=
// ============================================================
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../account/login.php");
    exit();
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/weekly_log.php';
require_once __DIR__ . '/notifications.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../account/login.php");
    exit();
}

$action     = $_POST['action'] ?? '';
$return_to  = $_POST['return_to'] ?? '';
$student_id = intval($_POST['student_id'] ?? 0);
$range      = (int)($_POST['range'] ?? 30);
if (!in_array($range, [30, 90], true)) $range = 30;
$project_id = intval($_POST['project_id'] ?? 0);
$user_id    = (int)$_SESSION['user_id'];

$redirect = function ($status, $msg) use ($return_to, $student_id, $project_id, $range) {
    switch ($return_to) {
        case 'project_view':    $url = "../projects/view_project.php?id={$project_id}&range={$range}"; break;
        case 'supervisor_view': $url = "../supervisor/view_project.php?id={$project_id}&range={$range}"; break;
        case 'student_detail':  $url = "../admin/student_detail.php?id={$student_id}&range={$range}"; break;
        default:                $url = "../student/dashboard.php"; break;
    }
    header("Location: {$url}" . (strpos($url, '?') ? '&' : '?')
        . "wl_status={$status}&wl_msg=" . urlencode($msg));
    exit();
};

if (!weekly_log_tables_ready($conn)) {
    $redirect('err', 'Weekly log is not set up yet. Run database/migration_weekly_log.sql.');
}
if ($project_id <= 0) {
    $redirect('err', 'Invalid project.');
}

// Project must belong to the logged-in student
$stmt = mysqli_prepare($conn, "SELECT * FROM projects WHERE id = ?");
mysqli_stmt_bind_param($stmt, 'i', $project_id);
mysqli_stmt_execute($stmt);
$project = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$project) {
    $redirect('err', 'Project not found.');
}
if (($_SESSION['role'] ?? '') !== 'student' || (int)$project['student_id'] !== $user_id) {
    $redirect('err', 'Only the project owner student can edit the weekly log.');
}

if ($action === 'save') {
    $week_start = milestone_valid_date($_POST['week_start'] ?? '');
    $work_done  = trim($_POST['work_done'] ?? '');
    $problems   = trim($_POST['problems'] ?? '');
    $next_week  = trim($_POST['next_week'] ?? '');

    if ($week_start === null || $week_start === false) {
        $redirect('err', 'Please pick a valid week starting date.');
    }
    if ($work_done === '') {
        $redirect('err', 'Please write what work you did this week.');
    }

    $ok = weekly_log_save($conn, $project_id, $user_id, $week_start, $work_done, $problems, $next_week);
    if ($ok) {
        notify_supervisors_of_project($conn, $project_id,
            "🗓️ Weekly log updated for “{$project['title']}” (week of " . date('d M Y', strtotime($week_start)) . ").", 'weekly_log');
    }
    $redirect($ok ? 'ok' : 'err', $ok ? 'Weekly log saved ✓' : 'Could not save the weekly log.', );
}

if ($action === 'delete') {
    $log_id = intval($_POST['log_id'] ?? 0);
    $ok = $log_id > 0 && weekly_log_delete($conn, $log_id, $user_id);
    $redirect($ok ? 'ok' : 'err', $ok ? 'Weekly log entry deleted.' : 'Could not delete that entry.');
}

$redirect('err', 'Unknown action.');
