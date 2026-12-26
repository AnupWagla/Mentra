<?php
// ============================================================
// Notifications — SIMPLE version (Phase 3).
// How it works: one row in the `notifications` DB table per
// notification. Something happens (feedback, revision, deadline…)
// -> PHP inserts a row for the right user. The 🔔 bell shows the
// count of unread rows. Opening notifications.php lists them;
// "Mark all as read" sets is_read = 1. No email, no real-time
// push — new notifications appear when the page reloads.
// See database/migration_notifications.sql (run once).
// Functions-only file: safe to include from any page / CLI.
// ============================================================

/** Has the notifications migration been run? (cached per-request) */
function notifications_tables_ready($conn)
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications'");
    if (!$stmt) {
        return $ready = false;
    }
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $ready = $row && (int)$row[0] > 0;
}

/** Insert one notification for one user. Returns true on success. */
function notify_user($conn, $user_id, $project_id, $message, $type = 'general')
{
    if (!notifications_tables_ready($conn) || (int)$user_id <= 0 || trim((string)$message) === '') {
        return false;
    }
    $project_id = $project_id ? (int)$project_id : null;
    $message = mb_substr(trim((string)$message), 0, 500);
    $stmt = mysqli_prepare($conn,
        "INSERT INTO notifications (user_id, project_id, type, message) VALUES (?, ?, ?, ?)");
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'iiss', $user_id, $project_id, $type, $message);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

/** Notify all supervisors assigned to a project. */
function notify_supervisors_of_project($conn, $project_id, $message, $type = 'general')
{
    if (!notifications_tables_ready($conn)) {
        return 0;
    }
    $stmt = mysqli_prepare($conn,
        "SELECT supervisor_id FROM supervisor_assignments WHERE project_id = ?");
    if (!$stmt) {
        return 0;
    }
    $pid = (int)$project_id;
    mysqli_stmt_bind_param($stmt, 'i', $pid);
    mysqli_stmt_execute($stmt);
    $ids = [];
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $ids[] = (int)$row['supervisor_id'];
    }
    mysqli_stmt_close($stmt);

    $sent = 0;
    foreach ($ids as $sup_id) {
        if (notify_user($conn, $sup_id, $pid, $message, $type)) {
            $sent++;
        }
    }
    return $sent;
}

/** Notify the student who owns a project. */
function notify_project_student($conn, $project_id, $message, $type = 'general')
{
    if (!notifications_tables_ready($conn)) {
        return false;
    }
    $stmt = mysqli_prepare($conn, "SELECT student_id FROM projects WHERE id = ?");
    if (!$stmt) {
        return false;
    }
    $pid = (int)$project_id;
    mysqli_stmt_bind_param($stmt, 'i', $pid);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$row) {
        return false;
    }
    return notify_user($conn, (int)$row['student_id'], $pid, $message, $type);
}

/** Notify every admin user (e.g. new project submitted). */
function notify_admins($conn, $project_id, $message, $type = 'general')
{
    if (!notifications_tables_ready($conn)) {
        return 0;
    }
    $res = mysqli_query($conn, "SELECT id FROM users WHERE role = 'admin'");
    if (!$res) {
        return 0;
    }
    $sent = 0;
    while ($row = mysqli_fetch_assoc($res)) {
        if (notify_user($conn, (int)$row['id'], $project_id ? (int)$project_id : null, $message, $type)) {
            $sent++;
        }
    }
    return $sent;
}

/**
 * Like notify_user, but at most one per user+project+type per day.
 * Used for repeat warnings (GitHub flatline, deadline) so opening
 * the dashboard 20 times does not create 20 notifications.
 */
function notify_once_per_day($conn, $user_id, $project_id, $type, $message)
{
    if (!notifications_tables_ready($conn)) {
        return false;
    }
    $stmt = mysqli_prepare($conn,
        "SELECT id FROM notifications
         WHERE user_id = ? AND type = ? AND DATE(created_at) = CURDATE()
           AND ((project_id IS NULL AND ? IS NULL) OR project_id = ?)
         LIMIT 1");
    if (!$stmt) {
        return false;
    }
    $uid = (int)$user_id;
    $pid = $project_id ? (int)$project_id : null;
    mysqli_stmt_bind_param($stmt, 'isii', $uid, $type, $pid, $pid);
    mysqli_stmt_execute($stmt);
    $exists = mysqli_fetch_row(mysqli_stmt_get_result($stmt)) !== null;
    mysqli_stmt_close($stmt);
    if ($exists) {
        return false;
    }
    return notify_user($conn, $uid, $pid, $message, $type);
}

function notifications_unread_count($conn, $user_id)
{
    if (!notifications_tables_ready($conn)) {
        return 0;
    }
    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    if (!$stmt) {
        return 0;
    }
    $uid = (int)$user_id;
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ? (int)$row[0] : 0;
}

function notifications_list($conn, $user_id, $limit = 50)
{
    if (!notifications_tables_ready($conn)) {
        return [];
    }
    $stmt = mysqli_prepare($conn,
        "SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ?");
    if (!$stmt) {
        return [];
    }
    $uid = (int)$user_id;
    $limit = max(1, (int)$limit);
    mysqli_stmt_bind_param($stmt, 'ii', $uid, $limit);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    return $rows;
}

function notifications_mark_all_read($conn, $user_id)
{
    if (!notifications_tables_ready($conn)) {
        return false;
    }
    $stmt = mysqli_prepare($conn,
        "UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
    if (!$stmt) {
        return false;
    }
    $uid = (int)$user_id;
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

/** 🔔 bell link with unread-count badge. Path assumes page is one folder deep (../notifications.php). */
function mentra_notification_bell($conn, $user_id)
{
    $count = notifications_unread_count($conn, $user_id);
    $badge = $count > 0
        ? ' <span class="notif-badge">' . ($count > 9 ? '9+' : $count) . '</span>'
        : '';
    return '<a href="../notifications.php" class="notif-bell" title="Notifications"><i class="ti ti-bell"></i> Notifications' . $badge . '</a>';
}
