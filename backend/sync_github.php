<?php
// ============================================================
// Sync GitHub endpoint (POST). Permission-checked:
//   student    -> own projects only
//   supervisor -> projects assigned to them only
//   admin      -> any project
// Redirects back to the originating page with ?gh_status=&gh_msg=
// ============================================================
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../account/login.php");
    exit();
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/github_sync.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../account/login.php");
    exit();
}

$project_id = intval($_POST['project_id'] ?? 0);
$return_to  = $_POST['return_to'] ?? '';
$student_id = intval($_POST['student_id'] ?? 0);
$range      = (int)($_POST['range'] ?? 30);
if (!in_array($range, [30, 90], true)) $range = 30;

$redirect = function ($status, $msg) use ($return_to, $project_id, $student_id, $range) {
    switch ($return_to) {
        case 'project_view':       $url = "../projects/view_project.php?id={$project_id}&range={$range}"; break;
        case 'supervisor_view':    $url = "../supervisor/view_project.php?id={$project_id}&range={$range}"; break;
        case 'student_detail':     $url = "../admin/student_detail.php?id={$student_id}&range={$range}"; break;
        case 'student_dashboard':
        default:                   $url = "../student/dashboard.php"; break;
    }
    header("Location: {$url}" . (strpos($url, '?') ? '&' : '?')
        . "gh_status={$status}&gh_msg=" . urlencode($msg));
    exit();
};

if ($project_id <= 0) {
    $redirect('err', 'Invalid project.');
}

// Load project
$stmt = mysqli_prepare($conn, "SELECT * FROM projects WHERE id = ?");
mysqli_stmt_bind_param($stmt, 'i', $project_id);
mysqli_stmt_execute($stmt);
$project = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$project) {
    $redirect('err', 'Project not found.');
}
if (empty($project['git_link'])) {
    $redirect('err', 'This project has no GitHub link to sync.');
}

// Permission check by role
$role = $_SESSION['role'] ?? '';
$allowed = false;
if ($role === 'admin') {
    $allowed = true;
} elseif ($role === 'student') {
    $allowed = (int)$project['student_id'] === (int)$_SESSION['user_id'];
} elseif ($role === 'supervisor') {
    $stmt = mysqli_prepare($conn,
        "SELECT id FROM supervisor_assignments WHERE project_id = ? AND supervisor_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $project_id, $_SESSION['user_id']);
    mysqli_stmt_execute($stmt);
    $allowed = mysqli_fetch_row(mysqli_stmt_get_result($stmt)) !== null;
    mysqli_stmt_close($stmt);
}

if (!$allowed) {
    $redirect('err', 'You do not have permission to sync this project.');
}

$result = github_sync_project($conn, $project);
$redirect($result['ok'] ? 'ok' : 'err', $result['message']);
