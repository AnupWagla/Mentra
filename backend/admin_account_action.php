<?php
// ============================================================
// Admin account endpoint (POST) — admin only:
//   action=change_email    target_user_id, new_email
//   action=change_password target_user_id, new_password, confirm_password
// Redirects back to the target's detail page with ?ac_status=&ac_msg=
// ============================================================
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../account/login.php");
    exit();
}
if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../student/dashboard.php");
    exit();
}

require_once __DIR__ . '/../db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../admin/dashboard.php");
    exit();
}

$action = $_POST['action'] ?? '';
$target_id = intval($_POST['target_user_id'] ?? 0);

// Load target user (role decides which detail page to return to)
$target = null;
if ($target_id > 0) {
    $stmt = mysqli_prepare($conn, "SELECT id, full_name, email, role FROM users WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $target_id);
    mysqli_stmt_execute($stmt);
    $target = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

$redirect = function ($status, $msg) use ($target, $target_id) {
    $page = 'dashboard.php';
    if ($target) {
        if ($target['role'] === 'student') $page = 'student_detail.php';
        elseif ($target['role'] === 'supervisor') $page = 'supervisor_detail.php';
    }
    $id_qs = $target ? '?id=' . (int)$target['id'] : '?id=' . (int)$target_id;
    header("Location: ../admin/{$page}{$id_qs}" . (strpos($page, '?') ? '&' : '&')
        . "ac_status={$status}&ac_msg=" . urlencode($msg));
    exit();
};

if (!$target) {
    header("Location: ../admin/dashboard.php?ac_status=err&ac_msg=" . urlencode('User not found.'));
    exit();
}

if ($action === 'change_email') {
    $new_email = trim($_POST['new_email'] ?? '');
    if ($new_email === '' || !filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $redirect('err', 'Please enter a valid email address.');
    }
    if (strtolower($new_email) === strtolower($target['email'])) {
        $redirect('err', 'That is already the current email address.');
    }
    // Uniqueness (excluding this user)
    $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? AND id <> ?");
    mysqli_stmt_bind_param($stmt, 'si', $new_email, $target_id);
    mysqli_stmt_execute($stmt);
    $taken = mysqli_fetch_row(mysqli_stmt_get_result($stmt)) !== null;
    mysqli_stmt_close($stmt);
    if ($taken) {
        $redirect('err', 'That email is already used by another account.');
    }

    $stmt = mysqli_prepare($conn, "UPDATE users SET email = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'si', $new_email, $target_id);
    $ok = $stmt && mysqli_stmt_execute($stmt);
    if ($stmt) mysqli_stmt_close($stmt);

    if ($ok && (int)$_SESSION['user_id'] === $target_id) {
        $_SESSION['email'] = $new_email;
    }
    $redirect($ok ? 'ok' : 'err',
        $ok ? "Email changed to {$new_email}. The user now logs in with the new email."
            : 'Could not change the email. Please try again.');
}

if ($action === 'change_password') {
    $new_pass = $_POST['new_password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    if ($new_pass === '' || $new_pass !== $confirm) {
        $redirect('err', 'Passwords do not match. Please type them again.');
    }
    if (strlen($new_pass) < 8) {
        $redirect('err', 'Password must be at least 8 characters.');
    }
    $hash = password_hash($new_pass, PASSWORD_DEFAULT);
    $stmt = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'si', $hash, $target_id);
    $ok = $stmt && mysqli_stmt_execute($stmt);
    if ($stmt) mysqli_stmt_close($stmt);

    $redirect($ok ? 'ok' : 'err',
        $ok ? "Password reset for {$target['full_name']}. The old password no longer works."
            : 'Could not reset the password. Please try again.');
}

$redirect('err', 'Unknown action.');
