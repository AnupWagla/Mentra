<?php
// ============================================================
// Notifications page — simple list of DB notification rows for
// the logged-in user. "Mark all as read" sets is_read = 1.
// ============================================================
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: account/login.php");
    exit();
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/backend/notifications.php';
/** @var mysqli $conn */

$user_id = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'student';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all_read') {
    notifications_mark_all_read($conn, $user_id);
    header("Location: notifications.php?done=1");
    exit();
}

$items = notifications_list($conn, $user_id, 50);
$unread = notifications_unread_count($conn, $user_id);

$back_url = $role === 'supervisor' ? 'supervisor/dashboard.php'
          : ($role === 'admin' ? 'admin/dashboard.php' : 'student/dashboard.php');

$type_icons = [
    'feedback'       => '<i class="ti ti-message"></i>',
    'revision'       => '<i class="ti ti-pencil"></i>',
    'new_project'    => '<i class="ti ti-folder"></i>',
    'assignment'     => '<i class="ti ti-school"></i>',
    'milestone'      => '<i class="ti ti-target"></i>',
    'github_flatline' => '<i class="ti ti-activity"></i>',
    'deadline'       => '<i class="ti ti-clock"></i>',
    'weekly_log'     => '<i class="ti ti-calendar"></i>',
    'meeting'        => '<i class="ti ti-users"></i>',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php require_once __DIR__ . '/includes/theme-head.php'; ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications – Mentra</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: var(--font-sans); background: var(--bg); color: var(--text); min-height: 100vh; }
        .header { height: 64px; background: var(--navbar); border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; padding: 0 5%; position: sticky; top: 0; z-index: 100; }
        .header-left { display: flex; align-items: center; gap: 16px; }
        .logo { font-size: 22px; font-weight: 700; color: var(--accent); text-decoration: none; }
        .back-btn { color: var(--text-muted); text-decoration: none; font-size: 13px; padding: 6px 12px; border: 1px solid var(--border); border-radius: 7px; }
        .back-btn:hover { color: var(--accent); }
        .header-right { display: flex; align-items: center; gap: 20px; font-size: 14px; }
        .logout-link { color: var(--text-muted); text-decoration: none; }
        .logout-link:hover { color: var(--accent); }
        .container { width: 90%; max-width: 760px; margin: 36px auto 60px; }
        .page-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; margin-bottom: 22px; }
        .page-top h1 { font-size: 26px; color: var(--text); }
        .subtitle { color: var(--text-muted); font-size: 14px; margin-top: 4px; }
        .btn-primary { display: inline-block; padding: 10px 18px; background: var(--accent); color: var(--accent-contrast); border: none; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; }
        .btn-primary:hover { box-shadow: 0 0 14px var(--acc-a55); }
        .btn-primary:disabled { opacity: 0.45; cursor: default; box-shadow: none; }
        .alert-ok { background: var(--ok-a12); border: 1px solid var(--ok-a40); color: var(--st-ok); padding: 11px 16px; border-radius: 9px; font-size: 13px; margin-bottom: 16px; }
        .notif-list { display: flex; flex-direction: column; gap: 10px; }
        .notif-item { display: flex; gap: 14px; align-items: flex-start; background: var(--acc-a05); border: 1px solid var(--border); border-radius: 12px; padding: 15px 18px; }
        .notif-item.is-unread { background: var(--acc-a11); border-color: var(--border); }
        .notif-icon { font-size: 20px; line-height: 1.3; }
        .notif-body { flex: 1; }
        .notif-msg { font-size: 14px; color: var(--text); line-height: 1.5; }
        .notif-item.is-unread .notif-msg { color: var(--text); font-weight: 600; }
        .notif-date { font-size: 12px; color: var(--text-muted); margin-top: 3px; display: block; }
        .notif-dot { width: 9px; height: 9px; border-radius: 50%; background: var(--accent); margin-top: 6px; flex-shrink: 0; }
        .notif-dot-read { background: transparent; }
        .empty-state { text-align: center; color: var(--text-muted); padding: 48px 20px; background: var(--acc-a05); border: 1px solid var(--border); border-radius: 12px; }
        .empty-state .big { font-size: 40px; display: block; margin-bottom: 10px; }
    </style>
</head>
<body>
<header class="header">
    <div class="header-left">
        <a href="<?= htmlspecialchars($back_url) ?>" class="back-btn">← Back</a>
        <a href="<?= htmlspecialchars($back_url) ?>" class="logo">Mentra</a>
    </div>
    <div class="header-right">
        <?php include __DIR__ . '/includes/theme-toggle.php'; ?>
        <span><?= htmlspecialchars($_SESSION['name'] ?? '') ?></span>
        <a href="account/logout.php" class="logout-link">Logout</a>
    </div>
</header>

<main class="container">
    <div class="page-top">
        <div>
            <h1><i class="ti ti-bell"></i> Notifications</h1>
            <p class="subtitle"><?= $unread > 0 ? $unread . ' unread' : 'You are all caught up' ?> · latest 50 shown</p>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn-primary" <?= $unread === 0 ? 'disabled' : '' ?>>Mark all as read</button>
        </form>
    </div>

    <?php if (!empty($_GET['done'])): ?>
        <div class="alert-ok">All notifications marked as read ✓</div>
    <?php endif; ?>

    <?php if (!notifications_tables_ready($conn)): ?>
        <div class="empty-state"><span class="big">⚠</span>Notifications are not set up yet. Run <code>database/migration_notifications.sql</code> in phpMyAdmin.</div>
    <?php elseif (empty($items)): ?>
        <div class="empty-state"><span class="big"><i class="ti ti-bell"></i></span>No notifications yet.<br>Feedback, deadlines and GitHub activity alerts will appear here.</div>
    <?php else: ?>
        <div class="notif-list">
            <?php foreach ($items as $n): ?>
                <?php $is_unread = (int)$n['is_read'] === 0; ?>
                <div class="notif-item<?= $is_unread ? ' is-unread' : '' ?>">
                    <span class="notif-icon"><?= $type_icons[$n['type']] ?? '<i class="ti ti-bell"></i>' ?></span>
                    <div class="notif-body">
                        <p class="notif-msg"><?= htmlspecialchars($n['message']) ?></p>
                        <span class="notif-date"><?= date('d M Y, g:i A', strtotime($n['created_at'])) ?></span>
                    </div>
                    <span class="notif-dot<?= $is_unread ? '' : ' notif-dot-read' ?>"></span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
