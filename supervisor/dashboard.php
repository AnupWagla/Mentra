<?php
require_once __DIR__ . "/supervisor_check.php";
require_once __DIR__ . "/../db.php";
require_once __DIR__ . "/../backend/github_ui.php";
require_once __DIR__ . "/../backend/milestone_ui.php";
require_once __DIR__ . "/../backend/notifications.php";
require_once __DIR__ . "/../backend/weekly_log.php";
require_once __DIR__ . "/../backend/meetings.php";

$supervisor_id = $_SESSION["user_id"];

// Stats
function sv_count($conn, $sql, $id) {
    $s = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($s, "i", $id);
    mysqli_stmt_execute($s);
    $r = mysqli_fetch_row(mysqli_stmt_get_result($s));
    mysqli_stmt_close($s);
    return $r ? (int)$r[0] : 0;
}

$total_assigned  = sv_count($conn, "SELECT COUNT(DISTINCT projects.student_id) FROM projects JOIN supervisor_assignments sa ON projects.id = sa.project_id WHERE sa.supervisor_id = ?", $supervisor_id);
$pending_review  = sv_count($conn, "SELECT COUNT(*) FROM projects JOIN supervisor_assignments sa ON projects.id = sa.project_id WHERE sa.supervisor_id = ? AND projects.status IN ('Submitted','Under Review')", $supervisor_id);
$revision_req    = sv_count($conn, "SELECT COUNT(*) FROM projects JOIN supervisor_assignments sa ON projects.id = sa.project_id WHERE sa.supervisor_id = ? AND projects.status = 'Revision Required'", $supervisor_id);
$approved        = sv_count($conn, "SELECT COUNT(*) FROM projects JOIN supervisor_assignments sa ON projects.id = sa.project_id WHERE sa.supervisor_id = ? AND projects.status = 'Approved'", $supervisor_id);

// My assigned projects with student info + version count (+ optional columns when migrated)
$dlCol = milestones_tables_ready($conn) ? "p.deadline," : "NULL AS deadline,";
$ghCols = github_tables_ready($conn)
    ? "p.github_last_commit_at, p.github_last_commit_message, p.git_link,"
    : "NULL AS github_last_commit_at, NULL AS github_last_commit_message, NULL AS git_link,";
$sql = "SELECT
            {$dlCol}
            {$ghCols}
            p.id, p.title, p.category, p.status, p.updated_at,
            u.full_name AS student_name, u.email AS student_email,
            u.roll_number, u.department, u.batch, u.semester,
            (SELECT COUNT(*) FROM project_versions pv WHERE pv.project_id = p.id) AS versions,
            (SELECT COUNT(*) FROM feedback f WHERE f.project_id = p.id AND f.supervisor_id = ?) AS feedback_count
        FROM projects p
        JOIN users u ON p.student_id = u.id
        JOIN supervisor_assignments sa ON p.id = sa.project_id
        WHERE sa.supervisor_id = ?
        ORDER BY p.updated_at DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "ii", $supervisor_id, $supervisor_id);
mysqli_stmt_execute($stmt);
$projects = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

/* Search + status filter (applied in PHP over the assigned list) */
$all_statuses = ['Submitted', 'Under Review', 'Revision Required', 'Approved', 'Rejected'];
$status_filter = $_GET['status'] ?? 'All';
if ($status_filter !== 'All' && !in_array($status_filter, $all_statuses, true)) {
    $status_filter = 'All';
}
$q = trim($_GET['q'] ?? '');
$status_counts = array_fill_keys($all_statuses, 0);
foreach ($projects as $p) {
    if (isset($status_counts[$p['status']])) $status_counts[$p['status']]++;
}
$visible_projects = array_values(array_filter($projects, function ($p) use ($status_filter, $q) {
    if ($status_filter !== 'All' && $p['status'] !== $status_filter) return false;
    if ($q !== '' && stripos($p['student_name'] . ' ' . $p['student_email'] . ' ' . $p['title'], $q) === false) return false;
    return true;
}));
$filter_active = $status_filter !== 'All' || $q !== '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php require_once __DIR__ . '/../includes/theme-head.php'; ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supervisor Dashboard - Mentra</title>
    <link rel="stylesheet" href="supervisor.css">
</head>
<body>

<header class="header">
    <a href="dashboard.php" class="logo">Mentra</a>
    <div class="header-right">
        <?php include __DIR__ . '/../includes/theme-toggle.php'; ?>
        <?php echo mentra_notification_bell($conn, $supervisor_id); ?>
        <span class="username"><?= htmlspecialchars($_SESSION['name']) ?></span>
        <a href="../account/logout.php" class="logout-link">Logout</a>
    </div>
</header>

<main class="container">

    <h1 class="page-title">Supervisor Dashboard</h1>
    <p class="subtitle">Review and manage your assigned student projects.</p>

    <!-- Stats -->
    <div class="stats">
        <div class="stat-card">
            <div class="stat-num"><?= $total_assigned ?></div>
            <div class="stat-label">Assigned Students</div>
        </div>
        <div class="stat-card">
            <div class="stat-num"><?= $pending_review ?></div>
            <div class="stat-label">Pending Review</div>
        </div>
        <div class="stat-card">
            <div class="stat-num"><?= $revision_req ?></div>
            <div class="stat-label">Needs Revision</div>
        </div>
        <div class="stat-card">
            <div class="stat-num"><?= $approved ?></div>
            <div class="stat-label">Approved</div>
        </div>
    </div>

    <!-- My Students: rich cards (no wide table / horizontal scroll) -->
    <div class="section-card">
        <h2 class="section-heading">My Assigned Students
            <span style="font-size:13px;color:var(--text-muted);font-weight:400;">
                · showing <?= count($visible_projects) ?> of <?= count($projects) ?>
            </span>
        </h2>

        <div class="sv-toolbar">
            <div class="sv-filter">
                <a href="?status=All<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="<?= $status_filter === 'All' ? 'active' : '' ?>">All (<?= count($projects) ?>)</a>
                <?php foreach ($all_statuses as $st): ?>
                <a href="?status=<?= urlencode($st) ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="<?= $status_filter === $st ? 'active' : '' ?>"><?= htmlspecialchars($st) ?> (<?= $status_counts[$st] ?>)</a>
                <?php endforeach; ?>
            </div>
            <form method="GET" class="sv-search">
                <?php if ($status_filter !== 'All'): ?>
                <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
                <?php endif; ?>
                <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search name, email, project…">
                <button type="submit" class="sv-search-btn">Search</button>
                <?php if ($filter_active): ?>
                <a href="dashboard.php" class="sv-clear">Clear ✕</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (empty($projects)): ?>
            <p class="empty-msg">No students have been assigned to you yet. Ask the admin to assign a project to you (Admin → Projects → Manage Assignment).</p>
        <?php elseif (empty($visible_projects)): ?>
            <p class="empty-msg">No students match this filter/search. <a href="dashboard.php">Show all</a></p>
        <?php else: ?>
        <div class="sv-grid">
            <?php foreach ($visible_projects as $p): ?>
                <?php
                $gh_act = github_get_activity($conn, (int)$p['id'], GITHUB_SYNC_DAYS);
                $gh_stats = github_compute_stats($gh_act['commits'], $gh_act['submissions']);
                if ($gh_stats['health'] === 'flatline') {
                    // One flatline notification per day (Phase 3)
                    notify_once_per_day($conn, $supervisor_id, (int)$p['id'], 'github_flatline',
                        "💓 Flatline: {$p['student_name']} has no GitHub activity for "
                        . (int)$gh_stats['days_since_active'] . " days on “{$p['title']}”.");
                }
                $ms_prog = milestones_progress($conn, (int)$p['id']);
                $wl_latest = weekly_log_latest($conn, (int)$p['id']);
                $mt_pending = meetings_pending_count($conn, (int)$p['id']);
                // Latest feedback preview
                $latest_fb = null;
                $fb_stmt = mysqli_prepare($conn, "SELECT feedback, status, created_at FROM feedback WHERE project_id = ? ORDER BY created_at DESC LIMIT 1");
                if ($fb_stmt) {
                    $pid = (int)$p['id'];
                    mysqli_stmt_bind_param($fb_stmt, 'i', $pid);
                    mysqli_stmt_execute($fb_stmt);
                    $latest_fb = mysqli_fetch_assoc(mysqli_stmt_get_result($fb_stmt));
                    mysqli_stmt_close($fb_stmt);
                }
                ?>
                <article class="sv-card">
                    <div class="sv-top">
                        <div class="sv-avatar"><?= strtoupper(substr($p['student_name'], 0, 1)) ?></div>
                        <div class="sv-who">
                            <div class="sv-name"><?= htmlspecialchars($p['student_name']) ?></div>
                            <div class="sv-email"><?= htmlspecialchars($p['student_email']) ?></div>
                            <div class="sv-roll">
                                <?= htmlspecialchars($p['roll_number'] ?: '—') ?> ·
                                <?= htmlspecialchars($p['department'] ?? '—') ?><?= $p['batch'] ? ' · ' . htmlspecialchars($p['batch']) . ' · Sem ' . htmlspecialchars($p['semester'] ?? '?') : '' ?>
                            </div>
                        </div>
                        <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $p['status'])) ?>"><?= htmlspecialchars($p['status']) ?></span>
                    </div>

                    <div class="sv-project">
                        <strong><?= htmlspecialchars($p['title']) ?></strong>
                        <?php if ($p['category']): ?><span class="sv-cat"><?= htmlspecialchars($p['category']) ?></span><?php endif; ?>
                    </div>

                    <?php echo mentra_progress_bar($ms_prog['percent']); ?>
                    <div class="sv-progress-row">
                        <span><i class="ti ti-target"></i> <strong style="color:var(--accent);"><?= (int)$ms_prog['percent'] ?>%</strong> · <?= (int)$ms_prog['done'] ?>/<?= (int)$ms_prog['total'] ?> milestones</span>
                        <?= mentra_deadline_badge($p, $ms_prog['percent']) ?>
                    </div>

                    <div class="sv-chips">
                        <?= mentra_health_badge($gh_stats) ?>
                        <span class="sv-chip"><i class="ti ti-folder"></i> <?= (int)$p['versions'] ?> submission<?= (int)$p['versions'] !== 1 ? 's' : '' ?></span>
                        <span class="sv-chip"><i class="ti ti-clock"></i> Updated <?= date('d M Y', strtotime($p['updated_at'])) ?></span>
                        <span class="sv-chip"><i class="ti ti-calendar"></i> Weekly log: <?= $wl_latest ? 'week of ' . date('d M', strtotime($wl_latest['week_start'])) : 'none yet' ?></span>
                        <?php if ($mt_pending > 0): ?>
                        <span class="sv-chip sv-chip-warn"><i class="ti ti-users"></i> <?= $mt_pending ?> meeting<?= $mt_pending !== 1 ? 's' : '' ?> pending</span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($p['git_link'])): ?>
                    <p class="sv-lastcommit">
                        <strong>GitHub:</strong>
                        <?php if (!empty($p['github_last_commit_at'])): ?>
                            <?= htmlspecialchars($p['github_last_commit_message'] ?: '—') ?> · <?= date('d M Y', strtotime($p['github_last_commit_at'])) ?>
                        <?php else: ?>
                            linked, not synced yet — open the project and press Sync GitHub
                        <?php endif; ?>
                    </p>
                    <?php endif; ?>

                    <?php if ($latest_fb): ?>
                    <div class="sv-feedback">
                        <strong><i class="ti ti-message"></i> Latest feedback:</strong>
                        <?= htmlspecialchars(mb_strimwidth($latest_fb['feedback'], 0, 160, '…')) ?>
                        <span style="color:var(--text-faint);">· <?= date('d M Y', strtotime($latest_fb['created_at'])) ?></span>
                    </div>
                    <?php endif; ?>

                    <div class="sv-actions">
                        <a href="view_project.php?id=<?= $p['id'] ?>" class="btn-review">Review Project →</a>
                        <a href="mailto:<?= htmlspecialchars($p['student_email']) ?>" class="sv-mail"><i class="ti ti-mail"></i> Email student</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

</main>

</body>
</html>
