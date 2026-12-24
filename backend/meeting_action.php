<?php
// ============================================================
// Meetings endpoint (POST):
//   action=request  student owner requests a meeting
//   action=respond  assigned supervisor / admin sets status+note
//   action=cancel   requester cancels a still-Pending request
// Redirects back with ?mt_status=&mt_msg=
// ============================================================
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../account/login.php");
    exit();
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/meetings.php';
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
$role       = $_SESSION['role'] ?? '';

$redirect = function ($status, $msg) use ($return_to, $student_id, $project_id, $range) {
    switch ($return_to) {
        case 'project_view':    $url = "../projects/view_project.php?id={$project_id}&range={$range}"; break;
        case 'supervisor_view': $url = "../supervisor/view_project.php?id={$project_id}&range={$range}"; break;
        case 'student_detail':  $url = "../admin/student_detail.php?id={$student_id}&range={$range}"; break;
        default:                $url = "../student/dashboard.php"; break;
    }
    header("Location: {$url}" . (strpos($url, '?') ? '&' : '?')
        . "mt_status={$status}&mt_msg=" . urlencode($msg));
    exit();
};

if (!meetings_tables_ready($conn)) {
    $redirect('err', 'Meetings are not set up yet. Run database/migration_meetings.sql.');
}
if ($project_id <= 0) {
    $redirect('err', 'Invalid project.');
}

$stmt = mysqli_prepare($conn, "SELECT * FROM projects WHERE id = ?");
mysqli_stmt_bind_param($stmt, 'i', $project_id);
mysqli_stmt_execute($stmt);
$project = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if (!$project) {
    $redirect('err', 'Project not found.');
}

if ($action === 'request') {
    if ($role !== 'student' || (int)$project['student_id'] !== $user_id) {
        $redirect('err', 'Only the project owner student can request a meeting.');
    }
    $title = trim($_POST['title'] ?? '');
    $purpose = trim($_POST['purpose'] ?? '');
    $raw = trim($_POST['proposed_at'] ?? '');
    $dt = DateTimeImmutable::createFromFormat('Y-m-d\\TH:i', $raw)
       ?: DateTimeImmutable::createFromFormat('Y-m-d H:i', str_replace('T', ' ', $raw));
    if ($title === '') {
        $redirect('err', 'Please give the meeting a title.');
    }
    if (!$dt) {
        $redirect('err', 'Please pick a valid proposed date and time.');
    }
    $proposed_at = $dt->format('Y-m-d H:i:s');

    $ok = meeting_request($conn, $project_id, $user_id, $title, $purpose, $proposed_at);
    if ($ok) {
        notify_supervisors_of_project($conn, $project_id,
            "🤝 Meeting requested for “{$project['title']}”: {$title} on " . $dt->format('d M Y, g:i A'), 'meeting');
        // If no supervisor assigned yet, still tell admins
        if (meetings_assigned_supervisor($conn, $project_id) === null) {
            notify_admins($conn, $project_id,
                "🤝 Meeting requested (no supervisor assigned yet) for “{$project['title']}”: {$title}", 'meeting');
        }
    }
    $redirect($ok ? 'ok' : 'err', $ok ? 'Meeting request sent ✓' : 'Could not send the meeting request.');
}

if ($action === 'respond') {
    if (!meeting_can_respond($conn, $project, $role, $user_id)) {
        $redirect('err', 'Only your supervisor or admin can approve or reject a meeting request.');
    }
    $meeting_id = intval($_POST['meeting_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $note = trim($_POST['response_note'] ?? '');
    $ok = $meeting_id > 0 && meeting_respond($conn, $meeting_id, $status, $note);
    if ($ok) {
        notify_project_student($conn, $project_id,
            "🤝 Meeting {$status} for “{$project['title']}”" . ($note !== '' ? " — {$note}" : ''), 'meeting');
    }
    $redirect($ok ? 'ok' : 'err', $ok ? "Meeting marked {$status}." : 'Could not update the meeting.');
}

if ($action === 'cancel') {
    $meeting_id = intval($_POST['meeting_id'] ?? 0);
    $ok = $meeting_id > 0 && meeting_cancel($conn, $meeting_id, $user_id);
    $redirect($ok ? 'ok' : 'err', $ok ? 'Meeting request cancelled.' : 'Only a still-Pending request by you can be cancelled.');
}

$redirect('err', 'Unknown action.');
