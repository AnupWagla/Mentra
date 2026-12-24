<?php
// ============================================================
// Milestones endpoint (POST) — one action per form:
//   action=add      project_id, title, description?, due_date?
//   action=toggle   milestone_id, is_done (target state 0/1)
//   action=delete   milestone_id            (owner/admin only)
//   action=deadline project_id, deadline    (empty clears)
// Permissions: admin=any, student=own project,
// supervisor=assigned project (delete: student-owner/admin only).
// Redirects back with ?ms_status=&ms_msg=
// ============================================================
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../account/login.php");
    exit();
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/milestones.php';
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

$redirect = function ($status, $msg, $project_id = 0) use ($return_to, $student_id, $range) {
    switch ($return_to) {
        case 'project_view':    $url = "../projects/view_project.php?id={$project_id}&range={$range}"; break;
        case 'supervisor_view': $url = "../supervisor/view_project.php?id={$project_id}&range={$range}"; break;
        case 'student_detail':  $url = "../admin/student_detail.php?id={$student_id}&range={$range}"; break;
        case 'student_dashboard':
        default:                $url = "../student/dashboard.php"; break;
    }
    header("Location: {$url}" . (strpos($url, '?') ? '&' : '?')
        . "ms_status={$status}&ms_msg=" . urlencode($msg));
    exit();
};

if (!milestones_tables_ready($conn)) {
    $redirect('err', 'Milestones are not set up yet. Run database/migration_milestones.sql in phpMyAdmin.', intval($_POST['project_id'] ?? 0));
}

$role    = $_SESSION['role'] ?? '';
$user_id = (int)$_SESSION['user_id'];

// Resolve the project for this action
$project = null;
if ($action === 'add' || $action === 'deadline') {
    $project_id = intval($_POST['project_id'] ?? 0);
} else {
    $milestone_id = intval($_POST['milestone_id'] ?? 0);
    if ($milestone_id <= 0) {
        $redirect('err', 'Invalid milestone.');
    }
    $stmt = mysqli_prepare($conn,
        "SELECT p.* FROM milestones m JOIN projects p ON p.id = m.project_id WHERE m.id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $milestone_id);
    mysqli_stmt_execute($stmt);
    $project = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    $project_id = (int)($project['id'] ?? 0);
}

if ($action === 'add' || $action === 'deadline') {
    if ($project_id <= 0) {
        $redirect('err', 'Invalid project.');
    }
    $stmt = mysqli_prepare($conn, "SELECT * FROM projects WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $project_id);
    mysqli_stmt_execute($stmt);
    $project = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

if (!$project) {
    $redirect('err', 'Project not found.');
}
if (!milestone_can_manage($conn, $project, $role, $user_id)) {
    $redirect('err', 'You do not have permission to change milestones for this project.', $project_id);
}

if ($action === 'add') {
    $title       = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $due_date    = milestone_valid_date($_POST['due_date'] ?? '');
    if ($title === '') {
        $redirect('err', 'Milestone title is required.', $project_id);
    }
    if ($due_date === false) {
        $redirect('err', 'Invalid due date. Use the date picker.', $project_id);
    }
    $description = $description !== '' ? mb_substr($description, 0, 1000) : null;

    $stmt = mysqli_prepare($conn,
        "INSERT INTO milestones (project_id, title, description, due_date) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, 'isss', $project_id, $title, $description, $due_date);
    $ok = $stmt && mysqli_stmt_execute($stmt);
    if ($stmt) mysqli_stmt_close($stmt);
    $redirect($ok ? 'ok' : 'err', $ok ? 'Milestone added.' : 'Could not add the milestone. Please try again.', $project_id);
}

if ($action === 'toggle') {
    $target = ($_POST['is_done'] ?? '0') === '1' ? 1 : 0;
    $stmt = mysqli_prepare($conn,
        "UPDATE milestones SET is_done = ?, completed_at = IF(? = 1, NOW(), NULL) WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'iii', $target, $target, $milestone_id);
    $ok = $stmt && mysqli_stmt_execute($stmt);
    if ($stmt) mysqli_stmt_close($stmt);

    // Notify the other side when a milestone is completed (Phase 3)
    if ($ok && $target === 1) {
        $ms_title = 'A milestone';
        $st2 = mysqli_prepare($conn, "SELECT title FROM milestones WHERE id = ?");
        if ($st2) {
            mysqli_stmt_bind_param($st2, 'i', $milestone_id);
            mysqli_stmt_execute($st2);
            $r = mysqli_fetch_assoc(mysqli_stmt_get_result($st2));
            mysqli_stmt_close($st2);
            if ($r) $ms_title = $r['title'];
        }
        $msg = "🎯 Milestone done on “{$project['title']}”: “{$ms_title}”";
        if ($role === 'student') {
            notify_supervisors_of_project($conn, $project_id, $msg, 'milestone');
        } else {
            notify_project_student($conn, $project_id, $msg, 'milestone');
        }
    }

    $redirect($ok ? 'ok' : 'err',
        $ok ? ($target ? 'Milestone marked done 🎉' : 'Milestone reopened.') : 'Could not update the milestone.',
        $project_id);
}

if ($action === 'delete') {
    if (!milestone_can_delete($project, $role, $user_id)) {
        $redirect('err', 'Only the student (owner) or admin can delete milestones.', $project_id);
    }
    $stmt = mysqli_prepare($conn, "DELETE FROM milestones WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $milestone_id);
    $ok = $stmt && mysqli_stmt_execute($stmt);
    if ($stmt) mysqli_stmt_close($stmt);
    $redirect($ok ? 'ok' : 'err', $ok ? 'Milestone deleted.' : 'Could not delete the milestone.', $project_id);
}

if ($action === 'deadline') {
    if ($role === 'student') {
        $redirect('err', 'Only your supervisor or admin can set the deadline.', $project_id);
    }
    $deadline = milestone_valid_date($_POST['deadline'] ?? '');
    if ($deadline === false) {
        $redirect('err', 'Invalid deadline date. Use the date picker or leave empty to clear.', $project_id);
    }
    $stmt = mysqli_prepare($conn, "UPDATE projects SET deadline = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'si', $deadline, $project_id);
    $ok = $stmt && mysqli_stmt_execute($stmt);
    if ($stmt) mysqli_stmt_close($stmt);
    $redirect($ok ? 'ok' : 'err',
        $ok ? ($deadline ? 'Deadline set to ' . date('d M Y', strtotime($deadline)) . '.' : 'Deadline cleared.') : 'Could not save the deadline.',
        $project_id);
}

$redirect('err', 'Unknown action.', $project_id);
