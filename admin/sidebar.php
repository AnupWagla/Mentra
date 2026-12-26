<?php
// Detect active page for nav highlighting
$current = basename($_SERVER['PHP_SELF']);
require_once __DIR__ . '/../backend/notifications.php';
?>
<aside class="sidebar">

    <a href="dashboard.php" class="sidebar-logo">
        <span class="sidebar-logo-icon">M</span>
        Mentra
    </a>

    <nav class="sidebar-nav">

        <p class="sidebar-section-label">Main</p>

        <a href="dashboard.php"
           class="sidebar-link <?= $current === 'dashboard.php' ? 'active' : '' ?>">
            <span class="sidebar-icon"><i class="ti ti-layout-dashboard"></i></span> Dashboard
        </a>

        <p class="sidebar-section-label">Manage</p>

        <a href="students.php"
           class="sidebar-link <?= in_array($current, ['students.php','student_detail.php']) ? 'active' : '' ?>">
            <span class="sidebar-icon"><i class="ti ti-user"></i></span> Students
        </a>

        <a href="supervisors.php"
           class="sidebar-link <?= in_array($current, ['supervisors.php','supervisor_detail.php','create_supervisor.php']) ? 'active' : '' ?>">
            <span class="sidebar-icon"><i class="ti ti-school"></i></span> Supervisors
        </a>

        <a href="projects.php"
           class="sidebar-link <?= in_array($current, ['projects.php','assign_supervisor.php']) ? 'active' : '' ?>">
            <span class="sidebar-icon"><i class="ti ti-folder"></i></span> Projects
        </a>

        <?php if (isset($conn) && isset($_SESSION['user_id'])):
            $notif_count = notifications_unread_count($conn, (int)$_SESSION['user_id']); ?>
        <a href="../notifications.php" class="sidebar-link">
            <span class="sidebar-icon"><i class="ti ti-bell"></i></span> Notifications<?= $notif_count > 0 ? ' <span class="notif-badge">' . ($notif_count > 9 ? '9+' : $notif_count) . '</span>' : '' ?>
        </a>
        <?php endif; ?>

    </nav>

    <div class="sidebar-footer">
        <?php include __DIR__ . '/../includes/theme-toggle.php'; ?>
        <a href="logout.php" class="sidebar-logout">
            <span class="sidebar-icon"><i class="ti ti-logout"></i></span> Logout
        </a>
    </div>

</aside>
