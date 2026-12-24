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
    'feedback'       => '💬',
    'revision'       => '📝',
    'new_project'    => '📁',
    'assignment'     => '🎓',
    'milestone'      => '🎯',
    'github_flatline' => '💓',
    'deadline'       => '⏰',
    'weekly_log'     => '🗓️',
    'meeting'        => '🤝',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications – Mentra</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #101922; color: #c2d5e3; min-height: 100vh; }
        .header { height: 64px; background: rgba(15,26,46,0.97); border-bottom: 1px solid rgba(91,200,245,0.22); display: flex; align-items: center; justify-content: space-between; padding: 0 5%; position: sticky; top: 0; z-index: 100; }
        .header-left { display: flex; align-items: center; gap: 16px; }
        .logo { font-size: 22px; font-weight: 700; color: #5bc8f5; text-decoration: none; }
        .back-btn { color: #8ea6b8; text-decoration: none; font-size: 13px; padding: 6px 12px; border: 1px solid rgba(91,200,245,0.22); border-radius: 7px; }
        .back-btn:hover { color: #5bc8f5; }
        .header-right { display: flex; align-items: center; gap: 20px; font-size: 14px; }
        .logout-link { color: #8ea6b8; text-decoration: none; }
        .logout-link:hover { color: #5bc8f5; }
        .container { width: 90%; max-width: 760px; margin: 36px auto 60px; }
        .page-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; margin-bottom: 22px; }
        .page-top h1 { font-size: 26px; color: #fff; }
        .subtitle { color: #8ea6b8; font-size: 14px; margin-top: 4px; }
        .btn-primary { display: inline-block; padding: 10px 18px; background: #5bc8f5; color: #101922; border: none; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; }
        .btn-primary:hover { box-shadow: 0 0 14px rgba(91,200,245,0.55); }
        .btn-primary:disabled { opacity: 0.45; cursor: default; box-shadow: none; }
        .alert-ok { background: rgba(52,211,153,0.12); border: 1px solid rgba(52,211,153,0.4); color: #34d399; padding: 11px 16px; border-radius: 9px; font-size: 13px; margin-bottom: 16px; }
        .notif-list { display: flex; flex-direction: column; gap: 10px; }
        .notif-item { display: flex; gap: 14px; align-items: flex-start; background: rgba(91,200,245,0.05); border: 1px solid rgba(91,200,245,0.18); border-radius: 12px; padding: 15px 18px; }
        .notif-item.is-unread { background: rgba(91,200,245,0.11); border-color: rgba(91,200,245,0.45); }
        .notif-icon { font-size: 20px; line-height: 1.3; }
        .notif-body { flex: 1; }
        .notif-msg { font-size: 14px; color: #d7e6f2; line-height: 1.5; }
        .notif-item.is-unread .notif-msg { color: #fff; font-weight: 600; }
        .notif-date { font-size: 12px; color: #8ea6b8; margin-top: 3px; display: block; }
        .notif-dot { width: 9px; height: 9px; border-radius: 50%; background: #5bc8f5; margin-top: 6px; flex-shrink: 0; }
        .notif-dot-read { background: transparent; }
        .empty-state { text-align: center; color: #8ea6b8; padding: 48px 20px; background: rgba(91,200,245,0.05); border: 1px solid rgba(91,200,245,0.18); border-radius: 12px; }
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
        <span><?= htmlspecialchars($_SESSION['name'] ?? '') ?></span>
        <a href="account/logout.php" class="logout-link">Logout</a>
    </div>
</header>

<main class="container">
    <div class="page-top">
        <div>
            <h1>🔔 Notifications</h1>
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
        <div class="empty-state"><span class="big">🔔</span>No notifications yet.<br>Feedback, deadlines and GitHub activity alerts will appear here.</div>
    <?php else: ?>
        <div class="notif-list">
            <?php foreach ($items as $n): ?>
                <?php $is_unread = (int)$n['is_read'] === 0; ?>
                <div class="notif-item<?= $is_unread ? ' is-unread' : '' ?>">
                    <span class="notif-icon"><?= $type_icons[$n['type']] ?? '🔔' ?></span>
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
