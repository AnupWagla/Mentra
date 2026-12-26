<?php
require_once __DIR__ . "/../account/auth_check.php";
require_once __DIR__ . "/../db.php";
require_once __DIR__ . "/../backend/github_ui.php";
require_once __DIR__ . "/../backend/milestone_ui.php";
require_once __DIR__ . "/../backend/notifications.php";
require_once __DIR__ . "/../backend/weekly_log.php";
require_once __DIR__ . "/../backend/meetings.php";
/** @var mysqli $conn */

if (!isset($_GET['id'])) {
    header("Location: ../student/dashboard.php");
    exit();
}

$project_id = intval($_GET['id']);
$student_id = $_SESSION['user_id'];

// Get project — allow admin/supervisor to view too
if ($_SESSION['role'] === 'student') {
    $sql  = "SELECT * FROM projects WHERE id = ? AND student_id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $project_id, $student_id);
} else {
    $sql  = "SELECT * FROM projects WHERE id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $project_id);
}
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
if (mysqli_num_rows($result) !== 1) {
    die("Project not found.");
}
$project = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

// Get feedback
$feedback_sql  = "SELECT f.*, u.full_name FROM feedback f JOIN users u ON f.supervisor_id = u.id WHERE f.project_id = ? ORDER BY f.created_at DESC";
$feedback_stmt = mysqli_prepare($conn, $feedback_sql);
mysqli_stmt_bind_param($feedback_stmt, "i", $project_id);
mysqli_stmt_execute($feedback_stmt);
$feedback_result = mysqli_stmt_get_result($feedback_stmt);
$feedbacks = mysqli_fetch_all($feedback_result, MYSQLI_ASSOC);
mysqli_stmt_close($feedback_stmt);

// Get versions
$version_sql  = "SELECT * FROM project_versions WHERE project_id = ? ORDER BY version_number DESC";
$version_stmt = mysqli_prepare($conn, $version_sql);
mysqli_stmt_bind_param($version_stmt, "i", $project_id);
mysqli_stmt_execute($version_stmt);
$version_result = mysqli_stmt_get_result($version_stmt);
$versions = mysqli_fetch_all($version_result, MYSQLI_ASSOC);
mysqli_stmt_close($version_stmt);

// Back URL
$back_url = "../student/dashboard.php";
if ($_SESSION['role'] === 'supervisor') $back_url = "../supervisor/dashboard.php";
if ($_SESSION['role'] === 'admin')      $back_url = "../admin/projects.php";

// Logo home URL — always the role's dashboard
$home_url = "../student/dashboard.php";
if ($_SESSION['role'] === 'supervisor') $home_url = "../supervisor/dashboard.php";
if ($_SESSION['role'] === 'admin')      $home_url = "../admin/dashboard.php";

// Status colour mapping
$status_colors = [
    'Submitted'         => 'var(--st-pending)',
    'Under Review'      => 'var(--st-progress)',
    'Revision Required' => 'var(--st-revision)',
    'Approved'          => 'var(--st-ok)',
    'Rejected'          => 'var(--st-danger)',
];
$status_color = $status_colors[$project['status']] ?? 'var(--st-neutral)';
$gh_range = (int)($_GET['range'] ?? 30);
if (!in_array($gh_range, [30, 90], true)) $gh_range = 30;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php require_once __DIR__ . '/../includes/theme-head.php'; ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($project['title']); ?> – Mentra</title>
    <link rel="stylesheet" href="project.css?v=20261226">
</head>
<body>

<header class="header">
    <div class="header-left">
        <a href="<?php echo $back_url; ?>" class="back-btn">← Back</a>
        <a href="<?php echo $home_url; ?>" class="logo-wrap">
            <span class="logo-dot"></span>
            <span class="logo-text">Mentra</span>
        </a>
    </div>
    <div class="header-right">
        <?php include __DIR__ . '/../includes/theme-toggle.php'; ?>
        <?php echo mentra_notification_bell($conn, $_SESSION['user_id']); ?>
        <span class="user-name"><?php echo htmlspecialchars($_SESSION['name']); ?></span>
        <a href="../account/logout.php" class="logout-btn">Logout</a>
    </div>
</header>

<main class="container">

    <?php echo mentra_github_flash(); ?>
    <?php echo mentra_milestone_flash(); ?>
    <?php echo mentra_weekly_log_flash(); ?>
    <?php echo mentra_meeting_flash(); ?>

    <!-- Title + status -->
    <div class="page-title-row">
        <div>
            <h1><?php echo htmlspecialchars($project['title']); ?></h1>
            <p class="meta">
                Submitted on <?php echo date('d M Y', strtotime($project['created_at'])); ?>
                &nbsp;·&nbsp; Category: <?php echo htmlspecialchars($project['category'] ?? '—'); ?>
            </p>
        </div>
        <span class="status-badge" style="color:<?php echo $status_color; ?>; border-color:<?php echo $status_color; ?>;">
            <span class="status-dot" style="background:<?php echo $status_color; ?>;"></span>
            <?php echo htmlspecialchars($project['status']); ?>
        </span>
    </div>

    <!-- Revision required/rejected? Show edit + resubmit form first -->
    <?php if (in_array($project['status'], ['Revision Required', 'Rejected'], true) && $_SESSION['role'] === 'student'): ?>
    <div class="revision-banner">
        <h2><?php echo $project['status'] === 'Rejected' ? '❌ Project Rejected — Revise & Resubmit' : '⚠ Revision Required'; ?></h2>
        <p>Your supervisor has requested changes (see feedback below). Edit anything needed — title, category, description, GitHub link, or upload a new file — then resubmit. Your supervisor will review the new version.</p>
        <form action="submit_revision.php" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="project_id" value="<?php echo $project['id']; ?>">

            <label for="rev-title">Project Title</label>
            <input type="text" id="rev-title" name="title" required value="<?php echo htmlspecialchars($project['title']); ?>">

            <label for="rev-category">Category</label>
            <select id="rev-category" name="category" required>
                <?php foreach (['Web Development', 'Mobile Application', 'Desktop Application', 'AI / Machine Learning', 'Cybersecurity', 'Database System', 'Networking', 'Other'] as $cat): ?>
                <option value="<?php echo htmlspecialchars($cat); ?>"<?php echo ($project['category'] ?? '') === $cat ? ' selected' : ''; ?>><?php echo htmlspecialchars($cat); ?></option>
                <?php endforeach; ?>
            </select>

            <label for="rev-description">Description</label>
            <textarea id="rev-description" name="description" rows="6" required placeholder="Update your project description here..."><?php echo htmlspecialchars($project['description']); ?></textarea>

            <label for="rev-git">Repository / Git Link (optional)</label>
            <input type="url" id="rev-git" name="git_link" placeholder="https://github.com/your-username/your-repo" value="<?php echo htmlspecialchars($project['git_link'] ?? ''); ?>">

            <label for="rev-file">New File (optional — upload a revised document)</label>
            <input type="file" id="rev-file" name="project_file" accept=".pdf,.doc,.docx,.zip,.rar,.txt,.ppt,.pptx">
            <p style="margin-top:6px;">PDF, DOC, DOCX, ZIP, PPT — max 10 MB. Leave empty if you are not uploading a new file.</p>

            <button type="submit" class="btn-revision">Submit Revision ↻</button>
        </form>
    </div>
    <?php endif; ?>

    <!-- Project info -->
    <div class="card">
        <p class="card-title">Project Details</p>
        <div class="info-grid">
            <div class="info-item">
                <label>Category</label>
                <span><?php echo htmlspecialchars($project['category'] ?? '—'); ?></span>
            </div>
            <div class="info-item">
                <label>Status</label>
                <span style="color:<?php echo $status_color; ?>; font-weight:600;"><?php echo htmlspecialchars($project['status']); ?></span>
            </div>
            <div class="info-item">
                <label>Submitted</label>
                <span><?php echo date('d M Y, g:i A', strtotime($project['created_at'])); ?></span>
            </div>
            <div class="info-item">
                <label>Last Updated</label>
                <span><?php echo date('d M Y, g:i A', strtotime($project['updated_at'])); ?></span>
            </div>

            <?php if (!empty($project['git_link'])): ?>
            <div class="info-item info-full">
                <label>Repository / Git Link</label>
                <a href="<?php echo htmlspecialchars($project['git_link']); ?>" target="_blank" rel="noopener">
                    🔗 <?php echo htmlspecialchars($project['git_link']); ?>
                </a>
            </div>
            <?php endif; ?>

            <div class="info-item info-full" style="margin-top:8px;">
                <label>Description</label>
                <p class="description-text"><?php echo htmlspecialchars($project['description']); ?></p>
            </div>
        </div>
    </div>

    <!-- GitHub activity (Level 1) -->
    <?php echo mentra_render_github_card($conn, $project, [
        'range'     => $gh_range,
        'return_to' => 'project_view',
        'can_sync'  => true,
        'auto_sync' => true,
    ]); ?>

    <!-- Milestones & progress (Phase 1) -->
    <?php echo mentra_render_milestones_card($conn, $project, [
        'range'      => $gh_range,
        'return_to'  => 'project_view',
        'can_manage' => milestone_can_manage($conn, $project, $_SESSION['role'], $_SESSION['user_id']),
        'can_delete' => milestone_can_delete($project, $_SESSION['role'], $_SESSION['user_id']),
        'can_deadline' => milestone_can_set_deadline($conn, $project, $_SESSION['role'], $_SESSION['user_id']),
    ]); ?>

    <!-- Weekly log (Phase 4) -->
    <?php echo mentra_render_weekly_log_card($conn, $project, [
        'range'     => $gh_range,
        'return_to' => 'project_view',
        'can_write' => $_SESSION['role'] === 'student',
    ]); ?>

    <!-- Meetings (Phase 4) -->
    <?php echo mentra_render_meetings_card($conn, $project, [
        'range'       => $gh_range,
        'return_to'   => 'project_view',
        'can_request' => $_SESSION['role'] === 'student',
        'can_respond' => meeting_can_respond($conn, $project, $_SESSION['role'], $_SESSION['user_id']),
        'user_id'     => (int)$_SESSION['user_id'],
    ]); ?>

    <!-- Feedback -->
    <div class="card">
        <p class="card-title">Supervisor Feedback (<?php echo count($feedbacks); ?>)</p>
        <?php if (empty($feedbacks)): ?>
            <p class="empty-state">No feedback received yet.</p>
        <?php else: ?>
            <?php foreach ($feedbacks as $fb): ?>
            <div class="feedback-item">
                <div class="feedback-header">
                    <span class="feedback-author"><i class="ti ti-user"></i> <?php echo htmlspecialchars($fb['full_name']); ?></span>
                    <span class="feedback-date"><?php echo date('d M Y', strtotime($fb['created_at'])); ?></span>
                </div>
                <p class="feedback-text"><?php echo nl2br(htmlspecialchars($fb['feedback'])); ?></p>
                <?php if (!empty($fb['status'])): ?>
                    <span class="feedback-status"><?php echo htmlspecialchars($fb['status']); ?></span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Version history -->
    <div class="card">
        <p class="card-title">Submission History (<?php echo count($versions); ?> version<?php echo count($versions) !== 1 ? 's' : ''; ?>)</p>
        <?php if (empty($versions)): ?>
            <p class="empty-state">No versions recorded.</p>
        <?php else: ?>
        <table class="vtable">
            <thead>
                <tr>
                    <th>Ver.</th>
                    <th>Status</th>
                    <th>File</th>
                    <th>Git Link</th>
                    <th>Submitted</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($versions as $v): ?>
                <tr>
                    <td><span class="ver-badge"><?php echo $v['version_number']; ?></span></td>
                    <td style="color:<?php echo $status_colors[$v['status']] ?? 'var(--st-neutral)'; ?>; font-weight:600;">
                        <?php echo htmlspecialchars($v['status']); ?>
                    </td>
                    <td>
                        <?php if (!empty($v['file_name'])): ?>
                            <a href="../uploads/projects/<?php echo htmlspecialchars($v['file_name']); ?>"
                               class="attach-pill" download style="font-size:12px; padding:5px 10px;">
                                <i class="ti ti-paperclip"></i> Download
                            </a>
                        <?php else: ?>
                            <span style="color:var(--text-faint); font-size:12px;">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!empty($v['git_link'])): ?>
                            <a href="<?php echo htmlspecialchars($v['git_link']); ?>" target="_blank"
                               rel="noopener" style="color:var(--accent); font-size:12px;"><i class="ti ti-link"></i> View Repo</a>
                        <?php else: ?>
                            <span style="color:var(--text-faint); font-size:12px;">—</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo date('d M Y', strtotime($v['submitted_at'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

</main>
</body>
</html>
